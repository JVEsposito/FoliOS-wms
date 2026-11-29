import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { extname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import test from 'node:test';
import { chromium } from 'playwright';

const root = fileURLToPath(new URL('../../', import.meta.url));
const identity = (extra = {}) => ({ nombre: 'Supervisión Frío', rol: 'supervisor_frio', puede_consultar_control_despacho: true, puede_reabrir_control_despacho: true, modulos_acceso: ['frigorifico.control-despacho'], ...extra });
const catalogo = {
    codigo: 'POEMP R-24', posicion_maxima: 60,
    encabezado: [
        { clave: 'tipo_camion', etiqueta: 'Tipo de camión', tipo: 'opcion', opciones: ['contenedor', 'thermo'], grupo: 'operacion' },
        { clave: 'exportadora', etiqueta: 'Exportadora', tipo: 'texto', grupo: 'operacion' },
        { clave: 'fecha_carga', etiqueta: 'Fecha de carga (real)', tipo: 'fecha', grupo: 'operacion' },
        { clave: 'contenedor', etiqueta: 'N° contenedor', tipo: 'texto', grupo: 'unidad' },
        { clave: 'conductor', etiqueta: 'Nombre conductor', tipo: 'texto', grupo: 'transporte' },
        ...['1', '2', '3', 'control'].flatMap((key) => [
            { clave: `termografo_${key}`, etiqueta: key === 'control' ? 'Termógrafo control a puerto (interno)' : `Termógrafo viaje ${key}`, tipo: 'texto', grupo: 'termografos' },
            { clave: `termografo_${key}_pallet`, etiqueta: 'En pallet N°', tipo: 'texto', grupo: 'termografos' },
        ]),
    ],
    inspeccion: [
        { clave: 'puertas', etiqueta: 'Puertas en buen estado', aplica: null },
        { clave: 'danos_visuales', etiqueta: 'Unidad presenta daños aparentes visuales', aplica: null },
        { clave: 'horometro', etiqueta: 'Horómetro en buen estado (thermos)', aplica: 'thermo' },
        { clave: 'trinca', etiqueta: 'Trinca instalada', aplica: null },
    ],
    cierre: [
        { clave: 'cajas_guia', etiqueta: 'Cajas totales guía de despacho', tipo: 'entero' },
        { clave: 'responsable', etiqueta: 'Responsable', tipo: 'texto' },
    ],
    tipos_foto: [
        { clave: 'patente', nombre: 'Placa patente', obligatoria: true, condicion: null, maximo: 3 },
        { clave: 'general', nombre: 'Otras fotos del despacho', obligatoria: false, condicion: null, maximo: 20 },
    ],
    orientaciones: [{ clave: 'P', nombre: 'Punta' }, { clave: 'E', nombre: 'Espejo' }],
    exige_fotos: false,
};
const pallet = (folio, posicion, temperatura, estado = 'cargado') => ({
    asignacion_id: `a-${folio}`, folio_id: `f-${folio}`, numero_folio: folio, estado_carga: estado, especie: 'Cereza', variedad: 'Santina', cajas_folio: 80,
    posicion: posicion ? { id: `p-${folio}`, posicion, codigo_pe: 'P', cajas: 80, temperatura, registrado_at: '2026-11-11T17:10:00Z', registrado_por: 'Consolidador' } : null,
});
const control = (extra = {}) => ({
    id: 'c1', estado: 'cerrado', version: 4, referencia_embarque: 'F025', archivos: { planilla: 'R-24_F025.xlsx', fotos: 'R-24_fotos_F025.pdf' },
    carga: { id: 'g1', codigo: 'CAR-0042', estado: 'cerrada', embarque: 'EMB-0099', anden: 'AND-2', patente: 'ABCD12' },
    encabezado: { tipo_camion: 'contenedor', exportadora: 'Subsole', fecha_carga: '2026-11-11', contenedor: 'MSCU1234567', conductor: null,
        termografo_1: '00TG-1', termografo_1_pallet: '0011', termografo_2: '00TG-2', termografo_2_pallet: '0019',
        termografo_3: null, termografo_3_pallet: null, termografo_control: 'CTRL-01', termografo_control_pallet: '0004' },
    sugerido: { encabezado: {}, cierre: {} },
    inspeccion: { puertas: 'si', danos_visuales: 'si', horometro: 'na', trinca: null },
    cierre: { cajas_guia: 160, responsable: 'Consolidador' },
    pallets: [pallet('A000002', 2, -0.4), pallet('A000001', 1, 0.5), pallet('A000003', null, null, 'en_anden')],
    totales: { pallets: 3, cargados: 2, en_anden: 1, en_camara: 0, posicionados: 2, con_temperatura: 2, cajas_pcd: 160, cajas_carga: 240 },
    iniciado_at: '2026-11-11T16:50:00Z', iniciado_por: 'Consolidador', cerrado_at: '2026-11-11T17:40:00Z', cerrado_por: 'Consolidador',
    reaperturas: [], fotos: [{ id: 'ph1', tipo: 'patente', orden: 1, url: '/api/control-despacho/controles/c1/fotos/ph1/original', miniatura_url: '/api/control-despacho/controles/c1/fotos/ph1/miniatura', subida_at: '2026-11-11T17:20:00Z' }],
    faltantes_cierre: [], faltantes_impresion: [], fotos_pendientes: [], ...extra,
});
const pixel = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==', 'base64');

async function open(browser, { width = 1280, user = identity(), detail = control(), serverIdentity = user } = {}) {
    const context = await browser.newContext({ viewport: { width, height: 900 }, acceptDownloads: true });
    await context.addInitScript((value) => {
        localStorage.setItem('estiba_wms_office_token', 'fixture');
        localStorage.setItem('estiba_wms_office_identity', JSON.stringify(value));
    }, user);
    const html = readFileSync(resolve(root, 'storage/app/ui/oficina/control-despacho.html'), 'utf8');
    const requests = []; let current = detail;
    await context.route('http://localhost/**', async (route) => {
        const request = route.request(); const url = new URL(request.url()); const path = url.pathname;
        if (path === '/oficina/frigorifico/control-despacho') return route.fulfill({ body: html, contentType: 'text/html' });
        if (path.startsWith('/build/') || path.startsWith('/brand/')) {
            try { return route.fulfill({ body: readFileSync(resolve(root, `public${path}`)), contentType: ({ '.js': 'text/javascript', '.css': 'text/css', '.svg': 'image/svg+xml', '.woff2': 'font/woff2' })[extname(path)] || 'application/octet-stream' }); } catch { return route.fulfill({ status: 404 }); }
        }
        const multipart = request.headers()['content-type']?.startsWith('multipart/form-data');
        const body = multipart ? request.postData() : (request.postData() ? request.postDataJSON() : null);
        requests.push({ path, search: url.search, method: request.method(), body, auth: request.headers().authorization });
        if (path === '/api/acceso-oficina' && request.method() === 'GET') return route.fulfill({ json: { usuario: serverIdentity } });
        if (path === '/api/control-despacho/catalogo') return route.fulfill({ json: { data: catalogo } });
        if (path === '/api/control-despacho/controles') {
            const rows = url.searchParams.get('estado') === 'borrador' ? [] : [{ id: 'c1', estado: current.estado, referencia_embarque: current.referencia_embarque, carga: { id: 'g1', codigo: 'CAR-0042', estado: 'cerrada' }, embarque: 'EMB-0099', exportadora: 'Subsole', contenedor: 'MSCU1234567', tipo_camion: 'contenedor', pallets: 2, iniciado_at: current.iniciado_at, iniciado_por: 'Consolidador', cerrado_at: current.cerrado_at, cerrado_por: current.cerrado_por }];
            return route.fulfill({ json: { data: rows, meta: { current_page: 1, last_page: 1, total: rows.length } } });
        }
        if (path === '/api/control-despacho/controles/c1') {
            if (request.method() === 'PUT') {
                current = { ...current, version: current.version + 1, encabezado: { ...current.encabezado, ...body.encabezado }, faltantes_cierre: [] };
            }
            return route.fulfill({ json: { data: current } });
        }
        if (path === '/api/control-despacho/controles/c1/fotos' && request.method() === 'POST') {
            const foto = { ...current.fotos[0], id: `subida-${current.fotos.length}`, tipo: 'general' };
            current = { ...current, fotos: [...current.fotos, foto] };
            return route.fulfill({ status: 201, json: { data: foto } });
        }
        if (path === '/api/control-despacho/controles/c1/cerrar') {
            current = { ...current, version: current.version + 1, estado: 'cerrado', cerrado_at: '2026-11-11T20:00:00Z' };
            return route.fulfill({ json: { data: current } });
        }
        if (path.endsWith('/miniatura') || path.endsWith('/original')) return route.fulfill({ body: pixel, contentType: 'image/png' });
        if (path === '/api/control-despacho/controles/c1/fotos.pdf') return route.fulfill({ body: Buffer.from('%PDF-1.4 fixture'), contentType: 'application/pdf' });
        if (path === '/api/control-despacho/controles/c1/planilla.xlsx') return route.fulfill({ body: Buffer.from('PK\u0003\u0004fixture'), contentType: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' });
        if (path === '/api/control-despacho/controles/c1/temperaturas') {
            const values = Object.fromEntries(request.postDataJSON().temperaturas.map((t) => [t.posicion_id, t.temperatura]));
            current = { ...current, faltantes_impresion: [], pallets: current.pallets.map((p) => (p.posicion && values[p.posicion.id] !== undefined ? { ...p, posicion: { ...p.posicion, temperatura: values[p.posicion.id] } } : p)) };
            return route.fulfill({ json: { data: current } });
        }
        if (path === '/api/control-despacho/controles/c1/reabrir') {
            current = control({ estado: 'borrador', version: 5, cerrado_at: null, cerrado_por: null, faltantes_cierre: ['Responde la inspección visual: faltan 1 puntos.'],
                reaperturas: [{ motivo: request.postDataJSON().motivo, nombre: 'Supervisión Frío', reabierto_at: '2026-11-11T18:00:00Z' }] });
            return route.fulfill({ json: { data: current } });
        }
        return route.fulfill({ json: { data: {} } });
    });
    const page = await context.newPage(); const errors = [];
    page.on('pageerror', (error) => errors.push(error.message));
    await page.goto('http://localhost/oficina/frigorifico/control-despacho');
    return { context, page, requests, errors };
}

const launch = () => chromium.launch({ executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH || undefined, args: ['--no-sandbox', '--disable-gpu'] });
const capture = async (page, name) => {
    if (process.env.FOLIOS_UI_CAPTURE_DIR) await page.screenshot({ path: resolve(process.env.FOLIOS_UI_CAPTURE_DIR, `${name}.png`), fullPage: true });
};

test('completa y cierra una R-24 pendiente en Oficina con fotos guardadas', async () => {
    const browser = await launch();
    try {
        const { context, page, requests, errors } = await open(browser, {
            user: identity({ puede_registrar_control_despacho: true }),
            detail: control({ estado: 'borrador', cerrado_at: null, faltantes_cierre: ['Indica posiciones.'],
                pallets: [pallet('A000001', null, null, 'despachado'), pallet('A000003', null, null, 'en_anden')] }),
        });
        await page.locator('#dcxRows tr[data-id="c1"]').click();
        await page.getByRole('button', { name: 'Completar planilla' }).click();
        const editor = page.getByRole('dialog', { name: 'Completar planilla R-24' });
        await editor.getByLabel('Nombre conductor').fill('Conductor confirmado');
        await editor.getByText('Pallets cargados o despachados (1)').click();
        assert.equal(await editor.getByLabel('Posición de A000003').count(), 0);
        await editor.getByLabel('Posición de A000001').fill('3');
        await editor.getByLabel('P/E de A000001').selectOption('E');
        await editor.getByLabel('Temperatura de A000001').fill('0.4');
        await editor.getByRole('button', { name: 'Guardar planilla' }).click();
        await editor.waitFor({ state: 'hidden' });
        const guardado = requests.find((request) => request.method === 'PUT');
        assert.deepEqual(guardado.body.encabezado, { conductor: 'Conductor confirmado' });
        assert.equal(guardado.body.posiciones[0].asignacion_id, 'a-A000001');
        assert.equal(guardado.body.posiciones[0].posicion, '3');
        assert.equal(guardado.body.posiciones[0].temperatura, '0.4');

        await page.getByLabel('Categoría de las fotos').selectOption('general');
        await page.getByLabel('Fotos guardadas').setInputFiles(['galeria-a.png', 'galeria-b.png'].map((name) => ({ name, mimeType: 'image/png', buffer: pixel })));
        await page.getByRole('button', { name: 'Subir fotos' }).click();
        await page.getByText('Fotos guardadas.', { exact: true }).waitFor();
        const uploads = requests.filter((request) => request.path.endsWith('/fotos') && request.method === 'POST');
        assert.equal(uploads.length, 2);
        assert.match(uploads[0].body, /filename="galeria-a.png"/);
        assert.match(uploads[1].body, /filename="galeria-b.png"/);
        page.once('dialog', (dialog) => dialog.accept());
        await page.getByRole('button', { name: 'Cerrar planilla', exact: true }).click();
        await page.locator('#dcxDetailState', { hasText: 'CERRADA' }).waitFor();
        assert.equal(await page.locator('#dcxPhotoForm').isHidden(), true);
        assert.equal(await page.locator('#dcxEdit').isHidden(), true);
        assert.deepEqual(errors, []);
        await context.close();
    } finally { await browser.close(); }
});

for (const width of [1280, 390]) test(`lista las planillas y abre el detalle con inspección, pallets y fotos (${width}px)`, async () => {
    const browser = await launch();
    try {
        const { context, page, requests, errors } = await open(browser, { width });
        await page.locator('#dcxRows tr[data-id="c1"]').waitFor();
        assert.match(await page.locator('#dcxCount').innerText(), /1 planilla/);
        assert.match(await page.locator('#dcxRows tr[data-id="c1"] strong').innerText(), /F025/);
        await page.locator('#dcxRows tr[data-id="c1"]').click();
        await page.locator('#dcxDetailTitle', { hasText: 'Embarque F025' }).waitFor();
        assert.match(await page.locator('#dcxDetailState').innerText(), /CERRADA/);
        assert.match(await page.locator('#dcxHeader').innerText(), /Tipo de camión\s*Contenedor/);
        assert.match(await page.locator('#dcxHeader').innerText(), /11-11-2026/);
        assert.doesNotMatch(await page.locator('#dcxHeader').innerText(), /Nombre conductor/);
        assert.doesNotMatch(await page.locator('#dcxHeader').innerText(), /Termógrafo/);
        assert.equal(await page.locator('.dcx-thermograph').count(), 3);
        for (const [key, code, pallet] of [['1', '00TG-1', '0011'], ['2', '00TG-2', '0019'], ['control', 'CTRL-01', '0004']]) {
            const card = page.locator(`[data-equipo="termografo_${key}"]`);
            assert.deepEqual(await card.locator('dt').allTextContents(), ['Código del termógrafo', 'N° de pallet']);
            assert.deepEqual(await card.locator('dd').allTextContents(), [code, pallet]);
            const bounds = await card.boundingBox();
            assert.ok(bounds.x >= 0 && bounds.x + bounds.width <= width, `El equipo ${key} cabe a ${width}px`);
        }
        assert.match(await page.locator('[data-equipo="termografo_control"]').innerText(), /Uso interno · control a puerto/);
        // «Daños visuales: sí» es un hallazgo, no una conformidad.
        assert.equal(await page.locator('#dcxInspection li', { hasText: 'daños aparentes' }).getAttribute('data-tone'), 'alerta');
        assert.equal(await page.locator('#dcxInspection li', { hasText: 'Puertas' }).getAttribute('data-tone'), 'ok');
        assert.match(await page.locator('#dcxInspection li', { hasText: 'Trinca' }).innerText(), /Sin respuesta/);
        const folios = await page.locator('#dcxPallets tr td:nth-child(3)').allInnerTexts();
        assert.deepEqual(folios, ['A000001', 'A000002', 'A000003']);
        assert.match(await page.locator('#dcxPallets tr').first().innerText(), /0,5 °C/);
        assert.match(await page.locator('#dcxPallets tr').first().innerText(), /Punta/);
        await page.waitForFunction(() => document.querySelector('#dcxPhotos img')?.src.startsWith('blob:'));
        assert.match(await page.locator('#dcxPhotos').innerText(), /Placa patente/);
        assert.ok(requests.filter((r) => r.path.endsWith('/miniatura')).every((r) => r.auth === 'Bearer fixture'));
        assert.equal(await page.locator('#dcxReopen').isVisible(), true);
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth), true, `desborde a ${width}px`);
        await capture(page, `control-despacho-${width}`);

        const download = page.waitForEvent('download');
        await page.locator('#dcxDownload').click();
        assert.equal((await download).suggestedFilename(), 'R-24_F025.xlsx');
        assert.deepEqual(errors, []);
        await context.close();
    } finally { await browser.close(); }
});

test('un pallet sin código se mantiene en su equipo y los termógrafos vacíos no dejan bloques sueltos', async () => {
    const browser = await launch();
    try {
        const { context, page, errors } = await open(browser, { detail: control({ encabezado: { termografo_2_pallet: '0007' } }) });
        await page.locator('#dcxRows tr[data-id="c1"]').click();
        const card = page.locator('[data-equipo="termografo_2"]');
        await card.waitFor();
        assert.equal(await page.locator('.dcx-thermograph').count(), 1);
        assert.match(await card.locator('h4').innerText(), /viaje 2/);
        assert.deepEqual(await card.locator('dd').allTextContents(), ['Sin registrar', '0007']);
        assert.deepEqual(errors, []);
        await context.close();
    } finally { await browser.close(); }
});

test('reabre una planilla cerrada con motivo y filtra por estado', async () => {
    const browser = await launch();
    try {
        const { context, page, requests, errors } = await open(browser);
        await page.locator('#dcxRows tr[data-id="c1"]').click();
        await page.locator('#dcxReopenForm [name="motivo"]').fill('corto');
        await page.locator('#dcxReopenForm button').click();
        assert.match(await page.locator('#dcxReopenError').innerText(), /mínimo 10/);
        await page.locator('#dcxReopenForm [name="motivo"]').fill('Faltó registrar el termógrafo de control.');
        await page.locator('#dcxReopenForm button').click();
        await page.locator('#dcxDetailState', { hasText: 'EN CURSO' }).waitFor();
        const write = requests.find((r) => r.path.endsWith('/reabrir'));
        assert.equal(write.body.version, 4);
        assert.match(write.body.operacion_id, /^[0-9a-f-]{36}$/);
        assert.match(await page.locator('#dcxMissing').innerText(), /faltan 1 puntos/);
        assert.match(await page.locator('#dcxHistoryList').innerText(), /termógrafo de control/);
        assert.equal(await page.locator('#dcxReopen').isVisible(), false);

        await page.locator('#dcxFilters [name="estado"]').selectOption('borrador');
        await page.locator('#dcxFilters button').click();
        await page.locator('#dcxRows', { hasText: 'No hay planillas' }).waitFor();
        assert.ok(requests.some((r) => r.path === '/api/control-despacho/controles' && r.search.includes('estado=borrador')));
        assert.deepEqual(errors, []);
        await context.close();
    } finally { await browser.close(); }
});

test('sin permiso de reapertura no se ofrece reabrir', async () => {
    const browser = await launch();
    try {
        const { context, page, errors } = await open(browser, { user: identity({ puede_reabrir_control_despacho: false }) });
        await page.locator('#dcxRows tr[data-id="c1"]').click();
        await page.locator('#dcxDetailTitle', { hasText: 'Embarque F025' }).waitFor();
        assert.equal(await page.locator('#dcxReopen').isVisible(), false);
        assert.deepEqual(errors, []);
        await context.close();
    } finally { await browser.close(); }
});

test('antes de descargar pide completar la T° de pulpa y luego descarga', async () => {
    const browser = await launch();
    try {
        const incompleta = control({
            pallets: [pallet('A000001', 1, 0.5), pallet('A000002', 2, null)],
            faltantes_impresion: ['Falta la T° de pulpa de 1 pallets: A000002.'],
            fotos_pendientes: [{ tipo: 'patente', nombre: 'Placa patente', requeridas: 1, tomadas: 0 }],
        });
        const { context, page, requests, errors } = await open(browser, { user: identity({ puede_registrar_control_despacho: true }), detail: incompleta });
        await page.locator('#dcxRows tr[data-id="c1"]').click();
        await page.locator('#dcxDetailTitle', { hasText: 'Embarque F025' }).waitFor();
        assert.match(await page.locator('#dcxPhotosPending').innerText(), /Placa patente.*El cierre aún no las exige/);
        await page.locator('#dcxDownload').click();
        await page.locator('#dcxPrint').waitFor();
        assert.match(await page.locator('#dcxPrintText').innerText(), /A000002/);
        assert.equal(requests.some((r) => r.path.endsWith('/planilla.xlsx')), false, 'No descarga con datos faltantes');
        await page.locator('#dcxPrintTemps input').fill('99');
        await page.locator('#dcxPrintForm button').click();
        assert.match(await page.locator('#dcxPrintError').innerText(), /-10 a 40/);
        await page.locator('#dcxPrintTemps input').fill('-0,3');
        const download = page.waitForEvent('download');
        await page.locator('#dcxPrintForm button').click();
        assert.equal((await download).suggestedFilename(), 'R-24_F025.xlsx');
        const write = requests.find((r) => r.path.endsWith('/temperaturas'));
        assert.deepEqual(write.body.temperaturas, [{ posicion_id: 'p-A000002', temperatura: -0.3 }]);
        assert.equal(await page.locator('#dcxPrint').isVisible(), false);
        assert.deepEqual(errors, []);
        await context.close();
    } finally { await browser.close(); }
});

test('sin permiso de registro solo informa qué falta para imprimir', async () => {
    const browser = await launch();
    try {
        const incompleta = control({ pallets: [pallet('A000002', 2, null)], faltantes_impresion: ['Falta la T° de pulpa de 1 pallets: A000002.'] });
        const { context, page, errors } = await open(browser, { user: identity({ puede_registrar_control_despacho: false }), detail: incompleta });
        await page.locator('#dcxRows tr[data-id="c1"]').click();
        await page.locator('#dcxDownload').click();
        await page.locator('#dcxPrint').waitFor();
        assert.match(await page.locator('#dcxPrintText').innerText(), /Pide a consolidación/);
        assert.equal(await page.locator('#dcxPrintForm').isVisible(), false);
        assert.deepEqual(errors, []);
        await context.close();
    } finally { await browser.close(); }
});

test('una planilla cerrada muestra el set fotográfico archivado en PDF', async () => {
    const browser = await launch();
    try {
        const cerrada = control({
            fotos: [{ id: 'ph1', tipo: 'patente', orden: 1, url: null, miniatura_url: null, subida_at: '2026-11-11T17:20:00Z', archivada: true, pagina_pdf: 1 }],
            fotos_pdf: { url: '/api/control-despacho/controles/c1/fotos.pdf', bytes: 2411724, cantidad: 9, generado_at: '2026-11-11T17:41:00Z' },
        });
        const { context, page, requests, errors } = await open(browser, { detail: cerrada });
        await page.locator('#dcxRows tr[data-id="c1"]').click();
        await page.locator('#dcxPhotosPdf').waitFor();
        assert.match(await page.locator('#dcxPhotosPdfText').innerText(), /9 fotos · 2,3 MB/);
        assert.equal(await page.locator('#dcxPhotos img').count(), 0, 'Las fotos archivadas no tienen miniatura');
        const popup = context.waitForEvent('page');
        await page.locator('#dcxPhotosPdfButton').click();
        await popup;
        assert.ok(requests.some((r) => r.path.endsWith('/fotos.pdf') && r.auth === 'Bearer fixture'));
        assert.deepEqual(errors, []);
        await context.close();
    } finally { await browser.close(); }
});

test('una sesión guardada antes del módulo se actualiza sin cerrar la sesión de FoliOS', async () => {
    const browser = await launch();
    try {
        const anterior = identity({ puede_consultar_control_despacho: undefined, puede_reabrir_control_despacho: undefined });
        const { context, page, requests, errors } = await open(browser, { user: anterior, serverIdentity: identity() });
        await page.locator('#dcxRows tr[data-id="c1"]').waitFor();
        assert.ok(requests.some((r) => r.path === '/api/acceso-oficina' && r.method === 'GET'));
        assert.equal(await page.evaluate(() => localStorage.getItem('estiba_wms_office_token')), 'fixture');
        assert.equal(await page.evaluate(() => JSON.parse(localStorage.getItem('estiba_wms_office_identity')).puede_consultar_control_despacho), true);
        assert.deepEqual(errors, []);
        await context.close();
    } finally { await browser.close(); }
});

test('sin el módulo lo informa y no cierra la sesión', async () => {
    const browser = await launch();
    try {
        const sinModulo = identity({ puede_consultar_control_despacho: false });
        const { context, page, errors } = await open(browser, { user: sinModulo, serverIdentity: sinModulo });
        await page.locator('#dcxRows', { hasText: 'no tiene el módulo' }).waitFor();
        assert.equal(await page.evaluate(() => localStorage.getItem('estiba_wms_office_token')), 'fixture');
        assert.equal(page.url(), 'http://localhost/oficina/frigorifico/control-despacho');
        assert.deepEqual(errors, []);
        await context.close();
    } finally { await browser.close(); }
});

import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { extname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import test from 'node:test';
import { chromium } from 'playwright';

const root = fileURLToPath(new URL('../../', import.meta.url));
const html = readFileSync(resolve(root, 'storage/app/ui/oficina/calendario-embarques.html'), 'utf8');
const pad = (n) => String(n).padStart(2, '0');
const key = (date) => `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
const today = new Date(); const day = key(today);
const later = (days) => { const d = new Date(today); d.setDate(d.getDate() + days); return key(d); };
const paises = [{ id: 'cl', iso_alpha2: 'CL', nombre_es: 'Chile' }];
const puertos = [{ id: 'sai', pais_id: 'cl', codigo: 'CLSAI', nombre: 'San Antonio', tipo: 'maritimo' }, { id: 'vap', pais_id: 'cl', codigo: 'CLVAP', nombre: 'Valparaíso', tipo: 'maritimo' }];
const naves = [
    { nave: 'YM SUCCESS', viaje: '0189W', servicio: 'AS2', navieras: ['Yang Ming', 'PIL'], puerto_salida: 'CLSAI', puerto_salida_nombre: 'San Antonio', zarpe: later(4),
        arribos: [{ puerto: 'Shanghái', unlocode: 'CNSHA', llegada: later(27) }], fuentes: ['OPERADOR UNO itinerario'], discrepancias: [] },
    { nave: 'LIMA EXPRESS', viaje: '2639W', servicio: 'AN1', navieras: ['Hapag-Lloyd', 'ONE'], puerto_salida: 'CLVAP', puerto_salida_nombre: 'Valparaíso', zarpe: later(5),
        arribos: [{ puerto: 'Hong Kong', unlocode: 'HKHKG', llegada: later(28) }], fuentes: [], discrepancias: [] },
    { nave: 'LIMA EXPRESS', viaje: '2639W', servicio: 'AN1', navieras: ['Hapag-Lloyd', 'ONE'], puerto_salida: 'CLSVE', puerto_salida_nombre: 'San Vicente', zarpe: later(2),
        arribos: [{ puerto: 'Hong Kong', unlocode: 'HKHKG', llegada: later(28) }], fuentes: [], discrepancias: [] },
];

const shipment = {
    id: 'e1', codigo: 'EAG0000023', estado: 'confirmado', version: 4, modalidad: 'maritimo', fecha_programada: day, hora_programada: '09:00', intervalo_minutos: 45,
    editable_calendario: false, cliente: { id: 'c1', codigo: 'AG-001', nombre: 'LA AGUADA' }, carga: { id: 'car1', codigo: 'CAR-0000023', estado: 'cerrada' },
    referencia_correo: 'FLA2027-043M', observacion: '20 PALLETS CHINA', nave_vuelo: null, transportista: null, puerto_embarque_id: null,
    contenedor: null, sello: 'S-77', patente_camion: null, patente_trasera: null, documentos: null,
    instructivos: [{ id: 'i1', orden: 1, numero_externo: 'FLA2027-043M', recibidor: 'LION KING', pais_destino_id: 'cl', puerto_destino_id: 'sai', cantidad_pallets: 20, cantidad_cajas: 3600, booking: '281706040', sps: null, dus: null, planilla_sag: null, sello_sag: null }],
};

test('calendario: un embarque con la carga cerrada permite completar solo los datos vacíos', async () => {
    const identity = { id: 1, nombre: 'Despacho', rol: 'despachador', puede_consultar_catalogo_cargas: true, modulos_acceso: ['frigorifico.cargas'] };
    const browser = await chromium.launch({ executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH || undefined, args: ['--no-sandbox', '--disable-gpu'] });
    const context = await browser.newContext({ viewport: { width: 1280, height: 900 } });
    await context.addInitScript((user) => {
        localStorage.setItem('estiba_wms_office_token', 'fixture');
        localStorage.setItem('estiba_wms_office_identity', JSON.stringify(user));
    }, identity);
    const posted = []; const errors = [];
    await context.route('http://localhost/**', async (route) => {
        const url = new URL(route.request().url()); const path = url.pathname;
        if (path === '/oficina/frigorifico/despacho/calendario') return route.fulfill({ body: html, contentType: 'text/html' });
        if (path.startsWith('/build/') || path.startsWith('/brand/')) {
            try { return route.fulfill({ body: readFileSync(resolve(root, `public${path}`)), contentType: ({ '.js': 'text/javascript', '.css': 'text/css', '.woff2': 'font/woff2', '.svg': 'image/svg+xml' })[extname(path)] || 'application/octet-stream' }); }
            catch { return route.fulfill({ status: 404, body: '' }); }
        }
        if (path === '/api/acceso-oficina') return route.fulfill({ json: { usuario: identity } });
        if (path === '/api/embarques') {
            const ventanas = [{ fecha: day, hora: '09:00', inicio: `${day}T09:00:00Z`, fin: `${day}T10:00:00Z`, disponible: false, ocupada_por: ['e1'], embarques: [{ id: 'e1' }], solicitudes: [] }];
            return route.fulfill({ json: { temporada: { codigo: 'T27', intervalo_embarques_minutos: 60 }, ventanas, embarques: [shipment],
                catalogos: { clientes: [{ id: 'c1', codigo: 'AG-001', nombre: 'LA AGUADA', codigo_folio_materiales: 'AG' }], camaras: [], andenes: [], paises, puertos },
                permisos: { gestionar: true, autorizar_sobrecupo: false } } });
        }
        if (path === '/api/embarques/e1') return route.fulfill({ json: { data: shipment } });
        if (path === '/api/embarques/e1/completar') { posted.push(JSON.parse(route.request().postData())); return route.fulfill({ json: { data: { ...shipment, codigo: 'EAG0000023' } } }); }
        if (path === '/api/solicitudes-carga-clientes') return route.fulfill({ json: { data: [] } });
        return route.fulfill({ json: {} });
    });
    const page = await context.newPage(); page.on('pageerror', (error) => errors.push(error.message));
    try {
        await page.goto('http://localhost/oficina/frigorifico/despacho/calendario');
        await page.locator('[data-shipment-view="e1"]').click();
        const form = page.locator('dialog[open] form');
        await form.waitFor();
        const complete = page.locator('#completeShipment');
        assert.equal(await complete.isVisible(), true);
        assert.equal(await form.locator('[name="nave_vuelo"]').isDisabled(), true);

        await complete.click();
        assert.equal(await complete.textContent(), 'Guardar datos faltantes');
        assert.equal(await form.locator('[name="nave_vuelo"]').isDisabled(), false, 'la nave estaba vacía');
        assert.equal(await form.locator('[name="contenedor"]').isDisabled(), false);
        assert.equal(await form.locator('[name="sello"]').isDisabled(), true, 'el sello ya estaba registrado');
        assert.equal(await form.locator('[name="fecha_programada"]').isDisabled(), true, 'la fecha no se completa desde aquí');
        const card = form.locator('.instruction-card').first();
        assert.equal(await card.locator('[data-field="booking"]').isDisabled(), true);
        assert.equal(await card.locator('[data-field="sps"]').isDisabled(), false);

        await form.locator('[name="nave_vuelo"]').fill('MSC ANNA');
        await form.locator('[name="contenedor"]').fill('MSCU1234567');
        await card.locator('[data-field="sps"]').fill('SPS-9');
        await complete.click();
        await page.waitForFunction(() => !document.querySelector('#shipmentDialog')?.open);
        assert.deepEqual(posted, [{ version_esperada: 4, nave_vuelo: 'MSC ANNA', contenedor: 'MSCU1234567', instructivos: [{ id: 'i1', sps: 'SPS-9' }] }]);
        assert.deepEqual(errors, []);
    } finally { await browser.close(); }
});

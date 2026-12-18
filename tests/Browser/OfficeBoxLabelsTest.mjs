import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { extname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import test from 'node:test';
import { chromium } from 'playwright';

// Etiquetas de caja: una por línea del folio, todo editable, reintento con el mismo UUID y motivo de reimpresión.
const root = fileURLToPath(new URL('../../', import.meta.url));
const html = readFileSync(resolve(root, 'storage/app/ui/oficina/etiquetas-caja.html'), 'utf8');
const entry = '/oficina/frigorifico/etiquetas-caja';
const mime = { '.js': 'text/javascript', '.css': 'text/css', '.svg': 'image/svg+xml', '.woff2': 'font/woff2' };
const claves = ['especie', 'variedad', 'categoria', 'calibre', 'lote', 'fecha_embalaje', 'hora', 'prc', 'codigo_linea', 'marca', 'csp',
    'comuna_planta', 'provincia_planta', 'region_planta', 'predio', 'csg', 'comuna_productor', 'provincia_productor', 'region_productor',
    'ggn', 'embalaje', 'peso_neto', 'cse', 'exportador', 'origen', 'codigo'];
const fijos = ['especie', 'hora', 'codigo_linea', 'csp', 'comuna_planta', 'provincia_planta', 'region_planta', 'cse', 'exportador', 'origen'];
const campos = claves.map((clave) => ({ clave, etiqueta: clave === 'ggn' ? 'GGN' : clave === 'calibre' ? 'Calibre' : clave, de_plantilla: fijos.includes(clave) }));
const valores = (csg, calibre) => Object.fromEntries(claves.map((c) => [c, ({ csg, calibre, ggn: '4052852763714', codigo: '700006795', fecha_embalaje: '10/12/26' })[c] ?? `${c.toUpperCase()}`]));
const borrador = {
    folio: { id: 'f1', numero_folio: '700006795', cantidad_cajas: 100, cliente: 'LA AGUADA' }, version: 'v1',
    plantilla: { id: 'pl1', codigo: 'CAJA-EXPORTACION', nombre: 'Caja exportación', diseno: 'caja_exportacion' }, campos,
    lineas: [{ indice: 0, cantidad: 60, campos: valores('116078', 'XLD') }, { indice: 1, cantidad: 40, campos: valores('105411', 'XL') }],
};

async function abrir(browser, width, identity) {
    const context = await browser.newContext({ viewport: { width, height: 950 }, acceptDownloads: true });
    await context.addInitScript((user) => {
        localStorage.setItem('estiba_wms_office_token', 'test-token');
        localStorage.setItem('estiba_wms_office_identity', JSON.stringify(user));
        localStorage.setItem('estiba_wms_office_theme', 'light-professional');
    }, identity);
    const state = { writes: [], previews: [], impreso: false, errors: [], archivos: [] };
    await context.route('http://localhost/**', (route) => {
        const request = route.request();
        const url = new URL(request.url());
        if (url.pathname === entry) return route.fulfill({ body: html, contentType: 'text/html' });
        if (url.pathname.startsWith('/build/') || url.pathname.startsWith('/brand/')) {
            try { return route.fulfill({ body: readFileSync(resolve(root, `public${url.pathname}`)), contentType: mime[extname(url.pathname)] }); }
            catch { return route.fulfill({ status: 404 }); }
        }
        if (url.pathname === '/api/acceso-oficina') return route.fulfill({ json: { usuario: identity } });
        if (url.pathname === '/api/etiquetas-caja/plantillas') {
            return route.fulfill({ json: { data: [{ id: 'pl1', codigo: 'CAJA-EXPORTACION', nombre: 'Caja exportación', activo: true, valores: {} }], campos } });
        }
        if (url.pathname === '/api/etiquetas-caja/perfiles') {
            return route.fulfill({ json: { data: [{ id: 'z1', codigo: 'ZEBRA', nombre: 'Zebra ZT231', dpi: 203, ancho_mm: 100, alto_mm: 50 }] } });
        }
        if (url.pathname === '/api/etiquetas-caja/folios') {
            return route.fulfill({ json: { data: url.searchParams.get('folio') === '700006795' ? [{ id: 'f1', numero_folio: '700006795' }] : [] } });
        }
        if (url.pathname === '/api/etiquetas-caja/folios/f1/borrador') return route.fulfill({ json: { data: borrador } });
        if (url.pathname === '/api/etiquetas-caja/vista-previa') {
            const body = request.postDataJSON();
            state.previews.push(body.campos.ggn);
            return route.fulfill({ json: { data: { ancho_mm: 100, alto_mm: 50, elementos: [
                { tipo: 'texto', x: 2, y: 28, w: 43, h: 2.9, valor: `GGN: ${body.campos.ggn}`, alineacion: 'L', inverso: false },
                { tipo: 'datamatrix', x: 52, y: 18, w: 13, h: 11.5, modulo: 0.7, valor: body.campos.codigo },
            ] } } });
        }
        if (url.pathname === '/api/etiquetas-caja/impresiones' && request.method() === 'POST') {
            const body = request.postDataJSON();
            state.writes.push(body);
            if (state.writes.length === 1) return route.fulfill({ status: 503, json: { message: 'Sin respuesta del servidor. Reintenta.' } });
            if (!body.motivo_reimpresion) {
                return route.fulfill({ status: 422, json: { message: 'Estas líneas ya se imprimieron con esta plantilla: indica el motivo de la reimpresión.',
                    errors: { motivo_reimpresion: ['Estas líneas ya se imprimieron con esta plantilla: indica el motivo de la reimpresión.'] } } });
            }
            state.impreso = true;
            return route.fulfill({ status: 201, json: { data: { id: 'i1', total_etiquetas: 3 }, zpl: '^XA^FDGGN: 1111111111111^FS^PQ3^XZ' } });
        }
        if (url.pathname === '/api/etiquetas-caja/impresiones/i1/archivo') {
            state.archivos.push(url.searchParams.get('formato'));
            return route.fulfill({ body: url.searchParams.get('formato') === 'zpl' ? '^XA^XZ' : 'PK\x03\x04nlbl', contentType: 'application/octet-stream' });
        }
        if (url.pathname === '/api/etiquetas-caja/impresiones') {
            return route.fulfill({ json: { data: state.impreso ? [{ id: 'i1', created_at: '2026-12-15T12:00:00Z', total_etiquetas: 3, usuario: 'Tarja',
                plantilla: { nombre: 'Caja exportación' }, perfil: { nombre: 'Zebra ZT231' }, motivo_reimpresion: 'Cajas reembaladas',
                etiquetas: [{ corregidos: ['ggn'] }] }] : [] } });
        }
        return route.fulfill({ json: { data: {} } });
    });
    const page = await context.newPage();
    page.on('pageerror', (error) => state.errors.push(error.message));
    await page.goto(`http://localhost${entry}`);
    return { context, page, state };
}

const base = { nombre: 'Tarja', rol: 'tarjador', puede_imprimir_etiquetas_pt: true, modulos_acceso: ['frigorifico.validacion'] };

test('etiquetas de caja: corregir el GGN, reintentar con el mismo UUID, motivo de reimpresión y descarga ZPL', async () => {
    const browser = await chromium.launch({ executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH || undefined, args: ['--no-sandbox', '--disable-gpu'] });
    try {
        for (const width of [390, 1280]) {
            const { context, page, state } = await abrir(browser, width, base);
            await page.locator('#boxLabelProfile option').first().waitFor({ state: 'attached' });
            assert.equal(await page.locator('#boxLabelTemplatesButton').isHidden(), true, 'Sin permiso no se gestionan plantillas.');
            assert.equal(await page.locator('#boxLabelSaveField').isHidden(), true);

            await page.locator('#boxLabelFolio').fill('700006795');
            await page.getByRole('button', { name: 'Buscar' }).click();
            const primera = page.locator('[data-box-line="0"]');
            await primera.getByText('Línea 1 · CSG 116078 · XLD').waitFor();
            assert.equal(await page.locator('[data-box-line]').count(), 2);
            await primera.locator('[data-preview]').getByText('GGN: 4052852763714').waitFor();

            await primera.getByLabel('GGN', { exact: true }).fill('1111111111111');
            assert.equal(await primera.locator('[data-campo="ggn"]').getAttribute('data-corregido'), 'true');
            await primera.locator('[data-preview]').getByText('GGN: 1111111111111').waitFor();
            await primera.getByLabel('Etiquetas', { exact: true }).fill('3');
            await page.locator('[data-box-line="1"] [data-incluir]').uncheck();
            const generar = page.locator('#boxLabelGenerate');
            assert.equal(await page.locator('#boxLabelFormat').inputValue(), 'nlbl', 'Como en Bodega, el archivo por defecto es NiceLabel.');
            assert.equal(await generar.innerText(), 'Generar NiceLabel · 3 etiquetas');

            await generar.click();
            await page.getByText('Sin respuesta del servidor. Reintenta.').waitFor();
            await generar.click();
            await page.locator('#boxLabelReason').waitFor({ state: 'visible' });
            assert.equal(state.writes[1].operacion_id, state.writes[0].operacion_id, 'El reintento reutiliza el identificador.');

            await page.locator('#boxLabelReason').fill('Cajas reembaladas');
            const descarga = page.waitForEvent('download');
            await generar.click();
            const archivo = await descarga;
            assert.equal(archivo.suggestedFilename(), 'etiquetas-caja-700006795.nlbl');
            await page.getByText('Abre etiquetas-caja-700006795.nlbl en NiceLabel').waitFor();
            assert.deepEqual(state.archivos, ['nlbl']);
            const pedido = state.writes.at(-1);
            assert.notEqual(pedido.operacion_id, state.writes[0].operacion_id, 'Con motivo es otra operación.');
            assert.deepEqual(pedido.etiquetas.map((e) => [e.indice, e.cantidad, e.campos.ggn, e.campos.calibre]), [[0, 3, '1111111111111', 'XLD']]);
            assert.equal(pedido.motivo_reimpresion, 'Cajas reembaladas');
            assert.equal(pedido.version, 'v1');
            assert.equal(pedido.perfil_id, 'z1');
            assert.equal(pedido.guardar_valores_plantilla, false);
            await page.locator('#boxLabelHistory').getByText('Corregido: GGN').waitFor();
            const zpl = page.waitForEvent('download');
            await page.locator('#boxLabelHistory [data-formato="zpl"]').click();
            assert.equal((await zpl).suggestedFilename(), 'etiquetas-caja-700006795.zpl');
            assert.deepEqual(state.archivos, ['nlbl', 'zpl']);
            assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth), true, `Sin desborde a ${width}px.`);
            assert.deepEqual(state.errors, []);
            await context.close();
        }

        const gestor = await abrir(browser, 1280, { ...base, rol: 'supervisor_frio', puede_gestionar_plantillas_etiqueta_caja: true });
        await gestor.page.locator('#boxLabelTemplatesButton').waitFor({ state: 'visible' });
        await gestor.page.locator('#boxLabelTemplatesButton').click();
        await gestor.page.locator('#boxLabelTemplatesDialog').getByRole('button', { name: 'Nueva plantilla' }).click();
        await gestor.page.locator('#boxLabelTemplatesDialog').getByLabel('Código').waitFor();
        assert.equal(await gestor.page.locator('#boxLabelTemplatesDialog [name^="valor_"]').count(), fijos.length);
        assert.deepEqual(gestor.state.errors, []);
        await gestor.context.close();
    } finally { await browser.close(); }
});

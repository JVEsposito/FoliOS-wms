import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { extname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import test from 'node:test';
import { chromium } from 'playwright';

const root = fileURLToPath(new URL('../../', import.meta.url));
const html = readFileSync(resolve(root, 'storage/app/ui/oficina/recepcion-fruta-embalada.html'), 'utf8');
const api = '/api/recepciones-fruta-embalada';

async function fixture(width, run, { failProducts = false, emptyPlants = false } = {}) {
    const browser = await chromium.launch({ executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH || undefined,
        args: ['--no-sandbox', '--disable-gpu'] });
    try {
        const context = await browser.newContext({ viewport: { width, height: 1000 } });
        const identity = { id: 7, nombre: 'Validador', rol: 'validador', puede_consultar_recepciones_fruta_embalada: true, puede_gestionar_recepciones_fruta_embalada: true };
        await context.addInitScript((user) => {
            localStorage.setItem('estiba_wms_office_token', 'fixture');
            localStorage.setItem('estiba_wms_office_identity', JSON.stringify(user));
        }, identity);
        const season = { id: 'temporada', nombre: 'Temporada 2026', activa: true };
        const origin = { id: 'csg', csg: '12345', predio: 'Predio', marca: 'EXTERNO' };
        const article = { id: 'articulo', especie: 'CEREZA', variedad: 'SANTINA', envase: '5 KG', calibre: '2J' };
        const state = { reception: null, saves: [], accepts: [], fullCatalogs: 0, errors: [] };
        const acceptance = () => state.reception?.estado === 'aceptada'
            ? { estado: 'aceptada', folios: [{ folio_id: 'folio', numero_folio: '6000012001', estado_operacional: 'pendiente_prefrio' }] }
            : { estado: 'borrador', revision: { version: 'revision-1' }, folios: [] };
        await context.route('http://localhost/**', async (route) => {
            const request = route.request(), url = new URL(request.url()), path = url.pathname;
            if (path === '/oficina/recepcion-fruta-embalada') return route.fulfill({ body: html, contentType: 'text/html' });
            if (path.startsWith('/build/') || path.startsWith('/brand/')) {
                try { return route.fulfill({ body: readFileSync(resolve(root, `public${path}`)), contentType:
                    ({ '.js': 'text/javascript', '.css': 'text/css', '.svg': 'image/svg+xml', '.woff2': 'font/woff2' })[extname(path)] || 'application/octet-stream' }); }
                catch { return route.fulfill({ status: 404 }); }
            }
            if (path === '/api/acceso-oficina') return route.fulfill({ json: { usuario: identity } });
            if (path === '/api/oficina/contexto') return route.fulfill({ json: { data: { planta: 'Fixture', temporada: season, avisos_cierre: [], avisos_materiales: [] } } });
            if (path === `${api}/opciones`) return route.fulfill({ json: { temporada: season,
                clientes: [{ id: 'cliente', nombre: 'EXPORTADORA', catalogo_validacion_ids: ['catalogo'] }],
                plantas_origen: emptyPlants ? [] : [{ id: 'planta', nombre: 'Planta externa' }], validadores: [{ id: 7, name: 'Validador' }], condiciones_sag: [] } });
            if (path === `${api}/catalogo-pt`) {
                if (url.searchParams.get('formato') !== 'captura-v1') { state.fullCatalogs++; return route.fulfill({ status: 503, json: { message: 'Catálogo completo no disponible' } }); }
                if (url.searchParams.has('origen_validacion_id') && failProducts) { failProducts = false; return route.fulfill({ status: 503, json: { message: 'Conexión interrumpida' } }); }
                return route.fulfill({ json: { temporada: season, origenes: [origin], articulos: url.searchParams.has('origen_validacion_id') ? [article] : [] } });
            }
            if (path === `${api}/revisar-guia`) return route.fulfill({ json: { duplicada: false } });
            if (path === `${api}/revisar-folio`) return route.fulfill({ json: { repetido: false } });
            if (path === api && request.method() === 'POST') {
                const payload = request.postDataJSON(); state.saves.push(payload);
                state.reception = { ...payload, id: 'recepcion', estado: 'borrador', editable: true, version: 1,
                    pallets: payload.pallets.map((p) => ({ ...p, id: 'detalle', ...article, articulo_validacion_id: article.id, csg: origin.csg, embalaje: article.envase })) };
                return route.fulfill({ status: 201, json: { data: state.reception } });
            }
            if (path === `${api}/recepcion/aceptar`) {
                state.accepts.push(request.postDataJSON()); state.reception.estado = 'aceptada'; state.reception.editable = false;
                return route.fulfill({ json: { data: acceptance() } });
            }
            if (path === `${api}/recepcion/aceptacion`) return route.fulfill({ json: { data: acceptance() } });
            if (path === `${api}/recepcion`) return route.fulfill({ json: { data: state.reception } });
            if (path === api) return route.fulfill({ json: { data: [], current_page: 1, last_page: 1 } });
            assert.equal(request.method(), 'GET', `Escritura inesperada: ${path}`);
            return route.fulfill({ json: {} });
        });
        const page = await context.newPage(); page.on('pageerror', (error) => state.errors.push(error.message));
        page.on('dialog', (dialog) => dialog.accept());
        await page.goto('http://localhost/oficina/recepcion-fruta-embalada');
        const field = (name) => page.locator(`#receptionForm [name="${name}"]`);
        const pallet = (name) => page.locator(`[data-field="${name}"]`);
        await page.locator('#newReception').click();
        await run({ page, field, pallet, state });
        assert.equal(state.fullCatalogs, 0);
        assert.deepEqual(state.errors, []);
        await context.close();
    } finally { await browser.close(); }
}

for (const width of [1440, 390]) test(`Recepción interplanta permite seleccionar, guardar y aceptar en ${width}px`, async () => {
    await fixture(width, async ({ page, field, pallet, state }) => {
        await field('cliente_id').selectOption('cliente');
        await field('planta_origen_id').selectOption('planta');
        await field('validador_id').selectOption('7');
        await field('numero_guia').fill('GD-123'); await field('chofer').fill('Conductor'); await field('patente_delantera').fill('ABCD12');
        await page.locator('#addPallet').click();
        await pallet('folio_origen').fill('6000012001'); await pallet('origen_validacion_id').selectOption('csg');
        for (const [name, value] of Object.entries({ especie: 'CEREZA', variedad: 'SANTINA', embalaje: '5 KG', calibre: '2J' })) {
            await pallet(name).selectOption(value);
        }
        await pallet('cantidad_cajas').fill('240'); await pallet('temperatura_pulpa_c').fill('4.5');
        await page.locator('#saveReception').click();
        await page.locator('#editorTitle').filter({ hasText: 'GD-123 · borrador' }).waitFor();
        await page.locator('#acceptReception').click();
        await page.locator('#receptionState').filter({ hasText: 'Recepción aceptada' }).waitFor();
        assert.equal(state.saves.length, 1); assert.equal(state.accepts.length, 1);
        assert.equal(state.saves[0].pallets[0].articulo_validacion_id, 'articulo');
        assert.equal(state.saves[0].pallets[0].folio_origen, '6000012001');
        assert.equal(state.saves[0].pallets[0].cantidad_cajas, 240);
        assert.equal(state.accepts[0].version, 'revision-1');
        assert.equal(await field('planta_origen_id').inputValue(), 'planta');
        assert.equal(await pallet('variedad').inputValue(), 'SANTINA');
    });
});

test('Recepción conserva encabezados ante una falla de productos y permite reintentar', async () => {
    await fixture(1440, async ({ page, field, pallet }) => {
        await field('cliente_id').selectOption('cliente'); await field('planta_origen_id').selectOption('planta');
        await page.locator('#addPallet').click(); await pallet('origen_validacion_id').selectOption('csg');
        await page.locator('#rfeMessage').filter({ hasText: 'No se pudieron cargar los productos' }).waitFor();
        assert.equal(await field('planta_origen_id').inputValue(), 'planta');
        assert.equal(await field('cliente_id').inputValue(), 'cliente');
        await page.locator('#reloadButton').click();
        await pallet('especie').selectOption('CEREZA');
        assert.equal(await pallet('origen_validacion_id').inputValue(), 'csg');
    }, { failProducts: true });
});

test('Recepción explica cómo habilitar una planta de origen cuando no hay opciones', async () => {
    await fixture(1440, async ({ page }) => {
        assert.match(await page.locator('#configurationMessage').innerText(), /No hay plantas de origen activas/);
        assert.equal(await page.locator('#receptionConfiguration').isVisible(), true);
    }, { emptyPlants: true });
});

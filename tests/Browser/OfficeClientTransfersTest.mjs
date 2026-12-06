import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { extname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import test from 'node:test';
import { chromium } from 'playwright';

const root = fileURLToPath(new URL('../../', import.meta.url));
const html = readFileSync(resolve(root, 'storage/app/ui/oficina/transferencias-clientes.html'), 'utf8');
const entry = '/oficina/frigorifico/transferencias-clientes';
const apiPath = '/api/transferencias-cliente-pt';
const mime = { '.js': 'text/javascript', '.css': 'text/css', '.svg': 'image/svg+xml', '.woff2': 'font/woff2' };
const vendedor = { id: '11111111-1111-4111-8111-111111111111', codigo: 'VEND', nombre: 'Exportadora Vendedora' };
const comprador = { id: '22222222-2222-4222-8222-222222222222', codigo: 'COMP', nombre: 'Exportadora Compradora' };

test('Oficina revisa los folios, bloquea los rechazados y transfiere con el mismo identificador al reintentar', async (t) => {
    const browser = await chromium.launch({
        executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH || undefined,
        args: ['--no-sandbox', '--disable-gpu'],
    });
    t.after(() => browser.close());
    const context = await browser.newContext({ viewport: { width: 390, height: 950 } });
    const identity = {
        nombre: 'Oficina', rol: 'despachador', puede_consultar_catalogo_cargas: true,
        puede_transferir_clientes_pt: true, modulos_acceso: ['frigorifico.cargas'],
    };
    await context.addInitScript((user) => {
        localStorage.setItem('estiba_wms_office_token', 'test-token');
        localStorage.setItem('estiba_wms_office_identity', JSON.stringify(user));
        localStorage.setItem('estiba_wms_office_theme', 'light-professional');
    }, identity);

    const revisiones = [];
    const envios = [];
    const historial = [];
    await context.route('http://localhost/**', (route) => {
        const request = route.request();
        const url = new URL(request.url());
        if (url.pathname === entry) return route.fulfill({ body: html, contentType: 'text/html' });
        if (url.pathname.startsWith('/build/') || url.pathname.startsWith('/brand/')) {
            try {
                return route.fulfill({ body: readFileSync(resolve(root, `public${url.pathname}`)), contentType: mime[extname(url.pathname)] });
            } catch {
                return route.fulfill({ status: 404 });
            }
        }
        if (url.pathname === '/api/acceso-oficina') return route.fulfill({ json: { usuario: identity } });
        if (url.pathname === `${apiPath}/opciones`) return route.fulfill({ json: { data: { clientes: [comprador, vendedor], maximo_folios: 100 } } });
        if (url.pathname === `${apiPath}/revisar`) {
            const payload = request.postDataJSON();
            revisiones.push(payload);
            const folios = payload.folios.filter((folio) => folio !== '60000009').map((folio) => ({
                numero_folio: folio, tipo_bulto: 'PALLET', exportadora: vendedor.nombre, cajas: 100, camara: 'CAM-02', ubicacion: 'B03-P02-N1',
            }));
            const errores = payload.folios.includes('60000009')
                ? [{ folio: '60000009', codigo: 'en_carga', mensaje: 'El folio 60000009 está en la carga CAR-000123.' }]
                : [];
            return route.fulfill({ json: { data: { folios, errores } } });
        }
        if (url.pathname === apiPath && request.method() === 'POST') {
            const payload = request.postDataJSON();
            envios.push(payload);
            if (envios.length === 1) return route.fulfill({ status: 503, json: { message: 'Respuesta perdida. Reintenta.' } });
            const transferencia = {
                id: 't1', codigo: 'TCL-000001', motivo: payload.motivo, referencia: payload.referencia,
                cantidad_folios: payload.folios.length, cajas: 100 * payload.folios.length,
                cliente_origen: vendedor, cliente_destino: comprador, usuario: { name: 'Oficina' },
                transferida_at: '2026-12-06T15:30:00Z', folios: payload.folios.map((numero) => ({ numero_folio: numero })),
            };
            historial.push(transferencia);
            return route.fulfill({ status: 201, json: { data: transferencia } });
        }
        if (url.pathname === apiPath) return route.fulfill({ json: {
            data: historial, meta: { total: historial.length, pagina: 1, paginas: 1 }, permisos: { transferir: true },
        } });
        return route.fulfill({ json: { data: [] } });
    });

    const page = await context.newPage();
    const errors = [];
    page.on('pageerror', (error) => errors.push(error.message));
    await page.goto(`http://localhost${entry}`);
    await page.getByText('Todavía no hay transferencias.').waitFor();
    await page.getByRole('combobox', { name: /^Vendedor/ }).selectOption(vendedor.id);
    await page.getByRole('combobox', { name: /^Comprador/ }).selectOption(comprador.id);
    await page.getByLabel('Folios (pallets o saldos completos)').fill('60000001, 60000002\n60000009');
    await page.getByRole('button', { name: 'Revisar folios' }).click();
    await page.getByText('El folio 60000009 está en la carga CAR-000123.').waitFor();
    assert.equal(await page.getByRole('button', { name: /Transferir/ }).isDisabled(), true);

    await page.getByLabel('Folios (pallets o saldos completos)').fill('60000001\n60000002');
    assert.equal(await page.getByRole('button', { name: /Transferir/ }).isDisabled(), true, 'cambiar la lista exige revisar de nuevo');
    await page.getByRole('button', { name: 'Revisar folios' }).click();
    await page.getByText('2 folio(s) · 200 cajas listas para transferir.').waitFor();
    await page.getByLabel('Motivo').fill('Compra de cajas entre clientes');
    await page.getByLabel('Referencia (opcional)').fill('OC-55');
    await page.getByRole('button', { name: 'Transferir 2 folio(s)' }).click();
    await page.getByText('Respuesta perdida. Reintenta.').waitFor();
    await page.getByRole('button', { name: 'Transferir 2 folio(s)' }).click();
    await page.getByText('TCL-000001: 2 folio(s) transferidos a Exportadora Compradora.').waitFor();
    await page.locator('#transferRows').getByText('Compra de cajas entre clientes').waitFor();

    assert.deepEqual(revisiones.at(-1), { cliente_origen_id: vendedor.id, cliente_destino_id: comprador.id, folios: ['60000001', '60000002'] });
    assert.equal(envios.length, 2);
    assert.match(envios[0].operacion_id, /^[0-9a-f-]{36}$/);
    assert.equal(envios[1].operacion_id, envios[0].operacion_id, 'el reintento conserva el identificador');
    assert.equal(envios[1].referencia, 'OC-55');
    assert.equal(await page.locator('#transferForm textarea[name="folios"]').inputValue(), '');
    assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth), true, 'sin desborde horizontal en móvil');
    assert.deepEqual(errors, []);
});

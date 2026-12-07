import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { extname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import test from 'node:test';
import { chromium } from 'playwright';

const root = fileURLToPath(new URL('../../', import.meta.url));
// EstructuraOficinaTest exporta la vista Blade después de compilar Vite.
const html = readFileSync(resolve(root, 'storage/app/ui/oficina/despacho-nacional.html'), 'utf8');
const entry = '/oficina/frigorifico/despacho/nacional';
const apiPath = '/api/despacho-nacional-pt';
const mime = { '.js': 'text/javascript', '.css': 'text/css', '.svg': 'image/svg+xml', '.woff2': 'font/woff2' };
const time = '2026-12-04T13:30:00Z';
const partida = (id, folioNacional, restantes) => ({
    id, cajas: 12, motivo: 'Reclasificación', usuario: { name: 'Oficina' }, despacho: null, devuelta: null, created_at: time,
    temporada: { codigo: 'TEMP-2627' },
    snapshot: { folio_origen: '60123456', folio_nacional: folioNacional, cliente: 'Exportadora', cajas_restantes: restantes, composicion: [] },
});

test('Oficina devuelve partidas nacionales: número nuevo solo si quedan cajas del original y motivo obligatorio', async (t) => {
    const browser = await chromium.launch({
        executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH || undefined,
        args: ['--no-sandbox', '--disable-gpu'],
    });
    t.after(() => browser.close());
    const context = await browser.newContext({ viewport: { width: 1280, height: 950 } });
    const identity = { nombre: 'Oficina', rol: 'despachador', puede_consultar_catalogo_cargas: true, modulos_acceso: ['frigorifico.cargas'] };
    await context.addInitScript((user) => {
        localStorage.setItem('estiba_wms_office_token', 'test-token');
        localStorage.setItem('estiba_wms_office_identity', JSON.stringify(user));
    }, identity);

    const pendientes = [partida('parcial', 'MN-PARCIAL', 88), partida('completa', '60999999', 0)];
    const devoluciones = [];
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
        const devolver = url.pathname.match(/^\/api\/despacho-nacional-pt\/partidas\/([^/]+)\/devolver$/);
        if (devolver) {
            const payload = request.postDataJSON();
            devoluciones.push({ id: devolver[1], payload });
            const index = pendientes.findIndex((row) => row.id === devolver[1]);
            const [row] = pendientes.splice(index, 1);
            return route.fulfill({ json: { data: { ...row, devuelta: { at: time, motivo: payload.motivo, folio: payload.numero_folio ?? row.snapshot.folio_nacional } } } });
        }
        if (url.pathname === apiPath) {
            const data = url.searchParams.get('estado') === 'pendiente' ? pendientes : [];
            return route.fulfill({ json: {
                data, meta: { total: data.length, pagina: 1, paginas: 1 },
                resumen: { partidas_pendientes: pendientes.length, cajas_pendientes: pendientes.length * 12 },
                permisos: { separar: true, despachar: true },
            } });
        }
        return route.fulfill({ json: { data: [] } });
    });

    const page = await context.newPage();
    const errors = [];
    page.on('pageerror', (error) => errors.push(error.message));
    await page.goto(`http://localhost${entry}`);
    const dialog = page.locator('#nationalReturnDialog');

    // Parcial: pide el número nuevo y un motivo de al menos 10 caracteres.
    await page.getByRole('button', { name: 'Devolver partida MN-PARCIAL' }).click();
    await dialog.getByRole('heading', { name: 'Devolver a exportación' }).waitFor();
    const numero = dialog.getByRole('textbox', { name: /Número del folio nuevo/ });
    assert.equal(await numero.isVisible(), true);
    await dialog.getByRole('textbox', { name: /Motivo/ }).fill('Corto');
    await numero.fill('nuevo-01');
    await dialog.getByRole('button', { name: 'Devolver partida' }).click();
    assert.match(await dialog.locator('#nationalReturnError').innerText(), /motivo/i);
    assert.equal(devoluciones.length, 0, 'Un motivo corto no llega al servidor.');
    await dialog.getByRole('textbox', { name: /Motivo/ }).fill('El cliente nacional no tomó la partida.');
    await dialog.getByRole('button', { name: 'Devolver partida' }).click();
    await dialog.waitFor({ state: 'hidden' });
    assert.equal(devoluciones[0].id, 'parcial');
    assert.equal(devoluciones[0].payload.numero_folio, 'NUEVO-01');
    assert.equal(devoluciones[0].payload.motivo, 'El cliente nacional no tomó la partida.');
    assert.match(devoluciones[0].payload.operacion_id, /^[0-9a-f-]{36}$/);
    await page.locator('#nationalNotice').getByText('NUEVO-01', { exact: false }).waitFor();

    // Completa: el folio estaba agotado y vuelve con su número; no se pide número nuevo.
    await page.getByRole('button', { name: 'Devolver partida 60999999' }).click();
    await dialog.waitFor();
    assert.equal(await dialog.getByRole('textbox', { name: /Número del folio nuevo/ }).isVisible(), false);
    assert.match(await dialog.innerText(), /vuelve con su número/);
    await dialog.getByRole('textbox', { name: /Motivo/ }).fill('Reclasificado a exportación.');
    await dialog.getByRole('button', { name: 'Devolver partida' }).click();
    await dialog.waitFor({ state: 'hidden' });
    assert.equal(devoluciones[1].id, 'completa');
    assert.equal(devoluciones[1].payload.numero_folio, undefined);

    assert.deepEqual(errors, []);
});

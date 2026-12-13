import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { extname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import test from 'node:test';
import { chromium } from 'playwright';

// Plano de estiba de cámaras MP: columnas de bins por banda, lotes tapados y ubicación con sugerencia y aviso.
const root = fileURLToPath(new URL('../../', import.meta.url));
const html = readFileSync(resolve(root, 'storage/app/ui/oficina/camaras-mp.html'), 'utf8');
const entry = '/oficina/materia-prima/camaras';
const mime = { '.js': 'text/javascript', '.css': 'text/css', '.svg': 'image/svg+xml', '.woff2': 'font/woff2' };
const clienteX = { id: 'cx', nombre: 'Cliente X' };
const clienteY = { id: 'cy', nombre: 'Cliente Y' };
const columna = (banda, posicion, pila = [], frente = false) => ({
    posicion_id: `p${banda}${posicion}`, posicion, etiqueta: `B0${banda}-P0${posicion}`, frente,
    ocupados: pila.reduce((t, p) => t + p.bins, 0), libres: 8 - pila.reduce((t, p) => t + p.bins, 0), pila,
});
const plano = (conC = false) => ({
    camara: { id: 'mp1', codigo: 'MP-01', nombre: 'Cámara MP 1', altura_maxima_bins: 8, bandas: 2, posiciones_por_banda: 4 },
    configurado: true,
    bandas: [
        { numero: 1, columnas: [
            columna(1, 1, [{ lote_id: 'a', numero_lote: 'L-A', cliente: clienteX, bins: 8, orden: 1 }]),
            columna(1, 2, [{ lote_id: 'a', numero_lote: 'L-A', cliente: clienteX, bins: 8, orden: 1 }]),
            columna(1, 3, [{ lote_id: 'a', numero_lote: 'L-A', cliente: clienteX, bins: 4, orden: 1 }], !conC),
            columna(1, 4, conC ? [{ lote_id: 'c', numero_lote: 'L-C', cliente: clienteY, bins: 8, orden: 1 }] : [], conC),
        ] },
        { numero: 2, columnas: [1, 2, 3, 4].map((p) => columna(2, p)) },
    ],
    lotes: [
        { id: 'a', numero_lote: 'L-A', version: 3, cliente: clienteX, saldo: 20, ubicados: 20, sin_ubicar: 0, visible: !conC, tapado_por: conC ? ['L-C'] : [] },
        { id: 'c', numero_lote: 'L-C', version: 2, cliente: clienteY, saldo: 8, ubicados: conC ? 8 : 0, sin_ubicar: conC ? 0 : 8, visible: conC, tapado_por: [] },
    ],
});

async function abrir(browser, width, identity) {
    const context = await browser.newContext({ viewport: { width, height: 950 } });
    await context.addInitScript((user) => {
        localStorage.setItem('estiba_wms_office_token', 'test-token');
        localStorage.setItem('estiba_wms_office_identity', JSON.stringify(user));
        localStorage.setItem('estiba_wms_office_theme', 'light-professional');
    }, identity);
    const state = { ubicado: false, writes: [], sugerencias: [], errors: [] };
    await context.route('http://localhost/**', (route) => {
        const request = route.request();
        const url = new URL(request.url());
        if (url.pathname === entry) return route.fulfill({ body: html, contentType: 'text/html' });
        if (url.pathname.startsWith('/build/') || url.pathname.startsWith('/brand/')) {
            try { return route.fulfill({ body: readFileSync(resolve(root, `public${url.pathname}`)), contentType: mime[extname(url.pathname)] }); }
            catch { return route.fulfill({ status: 404 }); }
        }
        if (url.pathname === '/api/acceso-oficina') return route.fulfill({ json: { usuario: identity } });
        if (url.pathname === '/api/materia-prima/camaras') return route.fulfill({ json: { data: [{ id: 'mp1', codigo: 'MP-01', nombre: 'Cámara MP 1', configurado: true, altura_maxima_bins: 8, lotes_sin_ubicar: state.ubicado ? 0 : 1 }] } });
        if (url.pathname === '/api/materia-prima/camaras/mp1/plano') return route.fulfill({ json: { data: plano(state.ubicado) } });
        if (url.pathname === '/api/materia-prima/lotes/c/sugerencia-ubicacion') {
            state.sugerencias.push(url.searchParams.get('banda'));
            const banda = url.searchParams.get('banda') === '1' ? 1 : 2;
            return route.fulfill({ json: { data: banda === 1
                ? { columnas: [{ posicion_id: 'p14', banda: 1, posicion: 4, bins: 8 }], completa: true, sin_ubicar: 8,
                    tapa: [{ numero_lote: 'L-A', cliente: 'Cliente X', mismo_cliente: false }], exige_confirmacion: true }
                : { columnas: [{ posicion_id: 'p21', banda: 2, posicion: 1, bins: 8 }], completa: true, sin_ubicar: 8, tapa: [], exige_confirmacion: false } } });
        }
        if (url.pathname === '/api/materia-prima/lotes/c/ubicar') {
            const body = request.postDataJSON();
            state.writes.push(body);
            if (!body.confirmar_tapado) return route.fulfill({ status: 409, json: { message: 'Esta ubicación tapa L-A (Cliente X). Confirma para continuar.' } });
            state.ubicado = true;
            return route.fulfill({ json: { data: plano(true) } });
        }
        return route.fulfill({ json: { data: {} } });
    });
    const page = await context.newPage();
    page.on('pageerror', (error) => state.errors.push(error.message));
    await page.goto(`http://localhost${entry}`);
    return { context, page, state };
}

const base = { nombre: 'Oficina', puede_ver_plano_camaras_mp: true, modulos_acceso: ['materia-prima.digitacion'] };

test('el plano MP muestra columnas por banda y ubica un lote con sugerencia y confirmación de tapado', async () => {
    const browser = await chromium.launch({ executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH || undefined, args: ['--no-sandbox', '--disable-gpu'] });
    try {
        const consulta = await abrir(browser, 1280, { ...base, rol: 'consulta' });
        await consulta.page.locator('[data-mp-column="B01-P03"]').waitFor();
        assert.equal(await consulta.page.locator('[data-mp-place]').count(), 0, 'Sin permiso de ubicar no hay botones.');
        await consulta.context.close();

        for (const width of [390, 1280]) {
            const { context, page, state } = await abrir(browser, width, { ...base, rol: 'camarero_frio', puede_ubicar_lotes_camara_mp: true });
            const columnaA = page.locator('[data-mp-column="B01-P03"]');
            await columnaA.waitFor();
            assert.match(await columnaA.innerText(), /L-A/);
            assert.match(await columnaA.innerText(), /4\/8/);
            assert.equal(await columnaA.getAttribute('data-frente'), 'true');
            await page.getByText('8 bins sin ubicar').waitFor();

            await page.locator('[data-mp-place="c"]').click();
            const dialog = page.locator('#mpPlaceDialog');
            await dialog.getByText('B02-P01 · 8 bins').waitFor();
            await dialog.getByLabel('Banda').selectOption('1');
            await dialog.getByText('B01-P04 · 8 bins').waitFor();
            await dialog.getByText('Tapa L-A (Cliente X)').waitFor();
            await dialog.getByRole('button', { name: 'Ubicar 8 bins' }).click();
            await dialog.getByRole('button', { name: 'Confirmar y tapar' }).click();
            await page.waitForFunction(() => !document.getElementById('mpPlaceDialog').open);
            await page.locator('[data-mp-lot="a"]').getByText('Tapado por L-C').waitFor();
            assert.deepEqual(state.sugerencias, [null, '1']);
            assert.equal(state.writes.length, 2);
            assert.equal(state.writes[1].operacion_id, state.writes[0].operacion_id, 'Confirmar reutiliza el identificador.');
            assert.deepEqual(state.writes[1].columnas, [{ posicion_id: 'p14', bins: 8 }]);
            assert.equal(state.writes[1].confirmar_tapado, true);
            assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth), true);
            assert.deepEqual(state.errors, []);
            await context.close();
        }
    } finally { await browser.close(); }
});

import assert from 'node:assert/strict';
import { resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import test from 'node:test';
import { chromium } from 'playwright';

// El administrador libera desde Operación ahora todas las maniobras que nadie tomó.
const root = fileURLToPath(new URL('../../', import.meta.url));
const now = '2026-12-12T12:00:00Z';
const snapshot = {
    generado_at: now, temporada: { id: 'temp', codigo: 'TEMP-2627', nombre: 'Prueba' },
    jornada: { zona_horaria: 'America/Santiago', turno: 'A' }, sincronizacion: { estado: 'sin_actividad', operaciones_hoy: {} },
    camaras: [], camareros: [], prefrio: { resumen: { procesos_activos: 0 }, tuneles: [] }, incidencias: { resumen: {}, abiertas: [] },
    planificador: { despliegue: { mode_global: 'off' }, salud: { riesgos: {} }, arbitraje: { vigencia: {} } },
    planta: { catalogo: [], elementos: [], conexiones: [], configurado: false }, despacho: { resumen: {}, cargas: [], reingresos: [] },
    recepcion_mp: { recepciones: [] }, validacion_pt: { recientes: [] },
};
const resumen = { liberables: { total: 5, por_tipo: { recepcion_tunel: 3, recepcion_repaletizaje: 2 } }, respetadas: { total: 2, en_curso: 1, custodia: 1 } };

async function abrir(browser, width, identity) {
    const context = await browser.newContext({ viewport: { width, height: 900 } });
    await context.addInitScript((user) => {
        localStorage.setItem('estiba_wms_office_token', 'fixture');
        localStorage.setItem('estiba_wms_office_identity', JSON.stringify(user));
    }, identity);
    const state = { writes: [], fails: 1, errors: [] };
    await context.route('http://localhost/**', (route) => {
        const request = route.request();
        const { pathname } = new URL(request.url());
        if (pathname === '/oficina/operacion-ahora') return route.fulfill({ path: resolve(root, 'storage/app/ui/oficina/operacion-ahora.html') });
        if (pathname.startsWith('/build/') || pathname.startsWith('/brand/')) return route.fulfill({ path: resolve(root, `public${pathname}`) });
        if (pathname === '/api/operacion-ahora') return route.fulfill({ json: { data: snapshot } });
        if (pathname === '/api/operacion-ahora/camareros') return route.fulfill({ json: { data: { generado_at: now, camareros: [] } } });
        if (pathname === '/api/acceso-oficina') return route.fulfill({ json: { usuario: identity } });
        if (pathname === '/api/intervenciones-planificador/liberacion-masiva' && request.method() === 'GET') return route.fulfill({ json: { data: resumen } });
        if (pathname === '/api/intervenciones-planificador/liberacion-masiva' && request.method() === 'POST') {
            // Como Laravel: sin Content-Type JSON no lee el cuerpo y rechaza los campos obligatorios.
            if (!String(request.headers()['content-type'] ?? '').includes('application/json')) {
                return route.fulfill({ status: 422, json: { message: 'validation.required', errors: { motivo: ['validation.required'] } } });
            }
            state.writes.push(request.postDataJSON());
            // La primera respuesta se pierde: el reintento debe llevar el mismo identificador.
            if (state.fails-- > 0) return route.fulfill({ status: 503, json: { message: 'Respuesta perdida. Reintenta.' } });
            return route.fulfill({ status: 201, json: { data: { id: 'lib', motivo: state.writes.at(-1).motivo, liberadas: 5, tareas_canceladas: 5,
                respetadas: [{ folios: ['600001'], tipo: 'concentracion_carga', motivo: 'en_curso' }, { folios: ['600002'], tipo: 'reordenamiento_camara', motivo: 'custodia' }],
                respetadas_total: 2 } } });
        }
        return route.fulfill({ json: { data: {} } });
    });
    const page = await context.newPage();
    page.on('pageerror', (error) => state.errors.push(error.message));
    await page.goto('http://localhost/oficina/operacion-ahora');
    await page.locator('#operationTab-maniobras').click();
    return { context, page, state };
}

const base = { nombre: 'Oficina', inicio: '/oficina/operacion-ahora', puede_consultar_panel_gerencial: true, modulos_acceso: ['gerencia.panel'] };

test('el administrador libera todas las maniobras no tomadas con resumen y motivo', async () => {
    const browser = await chromium.launch({ executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH || undefined, args: ['--no-sandbox', '--disable-gpu'] });
    try {
        const consulta = await abrir(browser, 1280, { ...base, rol: 'supervisor_frio', puede_supervisar: true });
        await consulta.page.locator('#operationPlannerTitle').waitFor();
        assert.equal(await consulta.page.locator('#plannerReleaseAllOpen').isVisible(), false, 'Solo administración ve el botón.');
        await consulta.context.close();

        for (const width of [390, 1280]) {
            const { context, page, state } = await abrir(browser, width, { ...base, rol: 'administrador', puede_administrar_camaras: true });
            await page.locator('#plannerReleaseAllOpen').click();
            const dialog = page.locator('#operationReleaseAllDialog');
            await dialog.getByText('5 maniobras se liberarán').waitFor();
            await dialog.getByText('Salida de túnel: 3').waitFor();
            await dialog.getByText('Recepción desde REPA: 2').waitFor();
            await dialog.getByText('2 se respetan: 1 en curso, 1 con pallet en custodia').waitFor();
            await dialog.getByRole('button', { name: 'Liberar 5 maniobras' }).click();
            assert.equal(state.writes.length, 0, 'Sin motivo no envía.');
            await dialog.getByLabel('Motivo').fill('Salidas de túnel y REPA con pallets ya ubicados.');
            await dialog.getByRole('button', { name: 'Liberar 5 maniobras' }).click();
            await dialog.getByText('Respuesta perdida. Reintenta.').waitFor();
            await dialog.getByRole('button', { name: 'Liberar 5 maniobras' }).click();
            await page.getByText('5 maniobras liberadas · 2 respetadas').waitFor();
            await page.waitForFunction(() => !document.getElementById('operationReleaseAllDialog').open);
            assert.equal(state.writes.length, 2);
            assert.match(state.writes[0].operacion_id, /^[0-9a-f-]{36}$/);
            assert.equal(state.writes[1].operacion_id, state.writes[0].operacion_id, 'El reintento conserva el identificador.');
            assert.equal(state.writes[1].motivo, 'Salidas de túnel y REPA con pallets ya ubicados.');
            assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth), true);
            assert.deepEqual(state.errors, []);
            await context.close();
        }
    } finally { await browser.close(); }
});

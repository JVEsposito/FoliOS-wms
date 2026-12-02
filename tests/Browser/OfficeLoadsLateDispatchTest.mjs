import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { extname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import test from 'node:test';
import { chromium } from 'playwright';

const root = fileURLToPath(new URL('../../', import.meta.url));
// EstructuraOficinaTest exporta la vista Blade después de compilar Vite.
const html = resolve(root, 'storage/app/ui/oficina/cargas.html');
const baseIdentity = {
    nombre: 'Administración', rol: 'administrador', puede_consultar_cargas: true, puede_consultar_catalogo_cargas: true,
    puede_gestionar_cargas: true, puede_cerrar_despacho_frigorifico: true,
};
const dock = { id: 'dock-1', codigo: 'AND-01', nombre: 'Andén 1', activo: true };
const folio = (numero) => ({
    asignacion_id: `a-${numero}`, id: `f-${numero}`, numero_folio: numero, tipo_bulto: 'pallet', estado_operacional: 'disponible',
    estado_carga: 'pendiente', ubicacion: null, prefrio: null, anden: null, instructivo: null, instructivo_embarque_id: null,
});
const openLoad = {
    id: 'open', codigo: 'CAR-000101', numero_orden_externa: null, estado: 'pendiente', modalidad_salida: 'desde_camara',
    prioridad: 'normal', version: 3, observacion: null, camara_objetivo: null, anden_previsto: dock, camion_en_anden: null,
    embarque: null, total_folios: 1, total_programado: 1, incidencias_abiertas: 0, alertas_sag: [], salida_restringida_sag: false,
    segregaciones: [], folios_sin_instructivo: [], folios: [folio('FOLIO-101')], cierre: null, instructivos: [],
};
const regularized = {
    ...openLoad, id: 'reg', codigo: 'CAR-000102', estado: 'cerrada', folios: [{ ...folio('FOLIO-102'), estado_carga: 'despachado' }],
    cierre: {
        patente: 'ABCD12', conductor: 'Juan Soto', observacion: null, datos_embarque: null, administrativo: true,
        motivo_administrativo: 'La digitadora no alcanzó a crear la carga.', cerrada_at: '2026-12-02T12:00:00Z',
        registrada_at: '2026-12-02T18:00:00Z', cerrada_por: { id: 1, nombre: 'Administración' },
    },
};

async function openLoads(browser, identity, writes) {
    const context = await browser.newContext({ viewport: { width: 1440, height: 1000 } });
    await context.addInitScript((user) => {
        localStorage.setItem('estiba_wms_office_token', 'fixture');
        localStorage.setItem('estiba_wms_office_identity', JSON.stringify(user));
    }, identity);
    let firstNew = true;
    await context.route('http://localhost/**', async (route) => {
        const request = route.request();
        const path = new URL(request.url()).pathname;
        if (path === '/oficina/frigorifico/despacho/cargas') return route.fulfill({ path: html });
        if (path.startsWith('/build/') || path.startsWith('/brand/')) {
            try {
                return route.fulfill({ body: readFileSync(resolve(root, `public${path}`)), contentType: ({ '.js': 'text/javascript', '.css': 'text/css', '.svg': 'image/svg+xml', '.woff2': 'font/woff2' })[extname(path)] || 'application/octet-stream' });
            } catch { return route.fulfill({ status: 404 }); }
        }
        if (path === '/api/acceso-oficina') return route.fulfill({ json: { usuario: identity } });
        if (path === '/api/cargas' && request.method() === 'GET') return route.fulfill({ json: { data: [openLoad, regularized], meta: { current_page: 1, last_page: 1, per_page: 25, total: 2 } } });
        if (path === '/api/cargas/open') return route.fulfill({ json: { data: openLoad } });
        if (path === '/api/cargas/reg') return route.fulfill({ json: { data: regularized } });
        if (path === '/api/andenes') return route.fulfill({ json: { data: [dock] } });
        if (path === '/api/cargas/despacho-atrasado' && request.method() === 'POST') {
            writes.push({ path, body: request.postDataJSON() });
            if (firstNew) {
                firstNew = false;
                return route.fulfill({ status: 422, json: { message: 'Uno o más folios no pueden asignarse a la carga.', codigo: 'folios_no_asignables',
                    errores: [{ folio: 'FOLIO-201', codigo: 'en_tunel_prefrio', mensaje: 'El folio FOLIO-201 sigue en un túnel de Prefrío. Cierra o retira primero su Prefrío.' }] } });
            }
            return route.fulfill({ status: 201, json: { data: { ...regularized, id: 'nuevo', codigo: 'CAR-000103' } } });
        }
        if (path === '/api/cargas/open/cerrar-atrasado' && request.method() === 'POST') {
            writes.push({ path, body: request.postDataJSON() });
            return route.fulfill({ json: { data: { ...regularized, id: 'open', codigo: openLoad.codigo } } });
        }
        if (['/api/cargas/folios-disponibles', '/api/cargas/incidencias', '/api/camaras'].includes(path)) return route.fulfill({ json: { data: [] } });
        return route.fulfill({ json: { data: { temporada: { id: 't', codigo: 'TEMP-2627', nombre: 'Prueba' }, planta: 'Pruebas', avisos_cierre: [], avisos_materiales: [] } } });
    });
    const page = await context.newPage();
    const errors = [];
    page.on('pageerror', (error) => errors.push(error.message));
    await page.goto('http://localhost/oficina/frigorifico/despacho/cargas');
    await page.locator('[data-load-id="reg"]').waitFor();

    return { context, page, errors };
}

const launch = () => chromium.launch({ executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH || undefined, args: ['--no-sandbox', '--disable-gpu'] });

test('administración registra un despacho atrasado nuevo y cierra atrasada una carga existente', async () => {
    const browser = await launch();
    try {
        const writes = [];
        const { context, page, errors } = await openLoads(browser, { ...baseIdentity, puede_regularizar_despacho_frigorifico: true }, writes);

        // La carga regularizada se distingue en la lista y su detalle muestra el motivo.
        assert.equal(await page.locator('[data-load-id="reg"] [data-late-dispatch-badge]').innerText(), 'Regularizada');
        assert.equal(await page.locator('[data-load-id="open"] [data-late-dispatch-badge]').count(), 0);
        await page.locator('[data-load-id="reg"]').click();
        await page.locator('#loadCommandDescription').getByText('La digitadora no alcanzó a crear la carga.', { exact: false }).waitFor();

        // Despacho atrasado nuevo: un error por folio se muestra junto al folio; al reintentar, se registra.
        await page.getByRole('button', { name: 'Despacho atrasado' }).click();
        const dialog = page.locator('#lateDispatchDialog');
        await dialog.getByRole('heading', { name: 'Registrar despacho atrasado' }).waitFor();
        assert.match(await dialog.innerText(), /Queda registrado como regularización administrativa, con tu usuario y la hora en que lo registras\./);
        await dialog.locator('textarea[name="folios"]').fill('FOLIO-200, FOLIO-201');
        await dialog.locator('select[name="anden_id"]').selectOption('dock-1');
        await dialog.locator('input[name="patente"]').fill('abcd12');
        await dialog.locator('input[name="conductor"]').fill('Juan Soto');
        await dialog.locator('textarea[name="motivo"]').fill('Corto');
        await dialog.getByRole('button', { name: /Registrar despacho atrasado/ }).click();
        assert.match(await dialog.locator('#lateDispatchError').innerText(), /motivo/i);
        assert.equal(writes.length, 0, 'Un motivo corto no llega al servidor.');

        await dialog.locator('textarea[name="motivo"]').fill('La digitadora no alcanzó a crear la carga.');
        await dialog.getByRole('button', { name: /Registrar despacho atrasado/ }).click();
        await dialog.locator('[data-late-folio-error="FOLIO-201"]').waitFor();
        assert.match(await dialog.locator('[data-late-folio-error="FOLIO-201"]').innerText(), /túnel de Prefrío/);
        const first = writes[0].body;
        assert.deepEqual(first.folios, ['FOLIO-200', 'FOLIO-201']);
        assert.equal(first.patente, 'ABCD12');
        assert.equal(first.motivo, 'La digitadora no alcanzó a crear la carga.');
        assert.match(first.operacion_id, /^[0-9a-f-]{36}$/);
        assert.ok(first.ocurrido_at);

        await dialog.locator('textarea[name="folios"]').fill('FOLIO-200');
        await dialog.getByRole('button', { name: /Registrar despacho atrasado/ }).click();
        await dialog.waitFor({ state: 'hidden' });
        assert.equal(writes[1].path, '/api/cargas/despacho-atrasado');

        // Cerrar atrasado una carga existente.
        await page.locator('[data-load-id="open"]').click();
        const lateClose = page.getByRole('button', { name: 'Cerrar atrasado' });
        await lateClose.waitFor();
        await lateClose.click();
        await dialog.getByRole('heading', { name: 'Cerrar carga atrasada' }).waitFor();
        assert.equal(await dialog.locator('textarea[name="folios"]').isVisible(), false);
        await dialog.locator('input[name="patente"]').fill('abcd12');
        await dialog.locator('input[name="conductor"]').fill('Juan Soto');
        await dialog.locator('textarea[name="motivo"]').fill('Camión salió antes de digitar la carga.');
        await dialog.getByRole('button', { name: /Cerrar carga atrasada/ }).click();
        await dialog.waitFor({ state: 'hidden' });
        const close = writes.find((write) => write.path === '/api/cargas/open/cerrar-atrasado');
        assert.ok(close, 'Debe llamar al cierre atrasado de la carga.');
        assert.equal(close.body.anden_id, 'dock-1', 'Propone el andén previsto de la carga.');
        assert.equal(close.body.folios, undefined);

        assert.deepEqual(errors, []);
        await context.close();
    } finally {
        await browser.close();
    }
});

test('sin el permiso de administración no aparecen el despacho atrasado ni el cierre atrasado', async () => {
    const browser = await launch();
    try {
        const { context, page, errors } = await openLoads(browser, { ...baseIdentity, puede_regularizar_despacho_frigorifico: false }, []);
        assert.equal(await page.getByRole('button', { name: 'Despacho atrasado' }).count(), 0);
        await page.locator('[data-load-id="open"]').click();
        await page.locator('#loadCommandTitle').waitFor();
        assert.equal(await page.getByRole('button', { name: 'Cerrar atrasado' }).count(), 0);
        assert.deepEqual(errors, []);
        await context.close();
    } finally {
        await browser.close();
    }
});

import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { extname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import test from 'node:test';
import { chromium } from 'playwright';

const root = fileURLToPath(new URL('../../', import.meta.url));
test('busca itinerarios por puerto y conserva el UUID de asignación al reintentar', async () => {
    const browser = await chromium.launch({ executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH || undefined, args: ['--no-sandbox'] });
    try {
        const context = await browser.newContext(); const writes = []; const searches = []; const errors = [];
        let bookings = [];
        const identity = { nombre: 'Comercial de prueba', rol: 'despachador', puede_consultar_comercial_comex: true, modulos_acceso: ['comex.comercial'] };
        const booking = { id: 'booking', codigo: 'BK-PRUEBA', cliente: { nombre: 'Cliente' }, gestion: 'servicio', estado: 'borrador', version: 1, datos: { nave: 'Nave de prueba', viaje: 'Viaje de prueba', naviera: { razon_social: 'Naviera' }, forwarder: { razon_social: 'Forwarder' }, origen: { nombre: 'Puerto CL' }, destino: { nombre: 'Puerto CN' } } };
        const detail = { booking, contenedores: [{ id: 'container', referencia: 'CONT-1', numero: 'MSKU1234567', tipo: '40RH' }], asignaciones: [], vinculos: [] };
        const p = (data) => ({ data: { data, current_page: 1, last_page: 1 } });
        await context.addInitScript((u) => { localStorage.setItem('estiba_wms_office_token', 'test'); localStorage.setItem('estiba_wms_office_identity', JSON.stringify(u)); }, identity);
        await context.route('http://localhost/**', async (route) => {
            const req = route.request(); const path = new URL(req.url()).pathname;
            if (path === '/oficina/comex/bookings') return route.fulfill({ contentType: 'text/html', body: readFileSync(resolve(root, 'storage/app/ui/oficina/bookings.html')) });
            if (path.startsWith('/build/') || path.startsWith('/brand/folios/')) {
                try { return route.fulfill({ body: readFileSync(resolve(root, `public${path}`)), contentType: ({ '.js': 'text/javascript', '.css': 'text/css', '.svg': 'image/svg+xml' })[extname(path)] || 'application/octet-stream' }); } catch { return route.fulfill({ status: 404, body: '' }); }
            }
            let json = {};
            if (path === '/api/acceso-oficina') json = { usuario: identity };
            if (path.endsWith('/contexto')) json = { permisos: { gestionar: true, aprobar: false }, data: {} };
            if (path === '/api/comex/comercial/bookings') json = p(bookings);
            if (path.endsWith('/bookings/booking')) json = { data: detail };
            if (path.endsWith('/historial')) json = p([]);
            if (path.endsWith('/notas')) json = p([{ id: 'note', folio: 'NV-1', lineas: [{ id: 'line', sku: 'CHERRY', descripcion: 'Santina 5 kg', saldo: '120', unidad: 'caja' }] }]);
            if (path.endsWith('/itinerarios/destinos')) json = { ...p([{ id: 'HKHKG', nombre: 'Hong Kong', codigo: 'HKHKG', pais: 'Hong Kong' }]), catalogo: 'incluido' };
            if (path.endsWith('/itinerarios')) {
                searches.push({ path, ...req.postDataJSON() });
                const fuente = { url: 'https://www.one-line.com/es/itinerarios', titulo: 'Itinerario publicado', extracto: 'Fecha estimada' };
                json = { data: {
                    consultado_at: '2026-11-28T15:00:00-03:00', destino: 'Puerto CN',
                    actual: [{ naviera: 'ONE', terminal: '', fuente, comparacion: { zarpe: { coincide: false, booking: '2026-12-04', publicado: '2026-12-05' } } }],
                    alternativas: [
                        { codigo: 'CLSAI', nombre: 'San Antonio', salidas: [] },
                        { codigo: 'CLVAP', nombre: 'Valparaíso', salidas: [{ nave: 'LIMA EXPRESS', viaje: '2639W', naviera: 'ONE', zarpe: '2026-12-04', llegada: '2026-12-27', reefer: true, fuente }] },
                    ],
                } };
            }
            if (path.endsWith('/transiciones')) {
                writes.push(req.postDataJSON());
                return route.fulfill(writes.length === 1 ? { status: 503, json: { message: 'Reintente con la misma solicitud.' } } : { json: { data: detail } });
            }
            return route.fulfill({ json });
        });
        const page = await context.newPage(); page.on('pageerror', (e) => errors.push(e.message));
        await page.goto('http://localhost/oficina/comex/bookings');
        await page.getByText('Sin reservas para esta búsqueda.').waitFor();
        await page.locator('#cbSearchItineraries').click();
        const itinerary = page.locator('#cbItinerary[open]');
        await itinerary.getByText('Se está usando el catálogo de puertos incluido con FoliOS.').waitFor();
        await itinerary.getByRole('combobox', { name: 'Puerto de destino' }).selectOption('HKHKG');
        await itinerary.getByRole('button', { name: 'Consultar itinerarios' }).click();
        await itinerary.getByText('LIMA EXPRESS').waitFor();
        assert.equal(await itinerary.getByText('Verificación del booking').count(), 0);
        assert.equal(searches[0].path, '/api/comex/comercial/itinerarios');
        assert.equal(searches[0].destino_id, 'HKHKG');
        await itinerary.getByRole('button', { name: 'Cerrar', exact: true }).click();

        bookings = [booking];
        await page.locator('#cbSearch button[type=submit]').click();
        await page.locator('[data-booking]').click();
        await page.locator('#cbDetail').getByRole('button', { name: 'Itinerarios en línea' }).click();
        assert.equal(await itinerary.locator('#cbItineraryCatalogStatus').isHidden(), true);
        await itinerary.getByLabel('Carga disponible desde').fill('2026-11-28');
        await itinerary.getByLabel('Buscar zarpes hasta').fill('2026-12-16');
        await itinerary.getByLabel('San Vicente').check();
        await itinerary.getByRole('button', { name: 'Consultar itinerarios' }).click();
        await itinerary.getByText('Revisar diferencia').waitFor();
        await itinerary.getByText('LIMA EXPRESS').waitFor();
        await itinerary.getByText('Cupo por confirmar').waitFor();
        assert.deepEqual(searches[1], { path: '/api/comex/comercial/bookings/booking/itinerarios', desde: '2026-11-28', hasta: '2026-12-16', puertos: ['CLSAI', 'CLVAP', 'CLSVE'] });
        assert.equal(await itinerary.getByRole('link', { name: 'Itinerario publicado' }).count(), 2);
        assert.deepEqual(writes, []);
        await itinerary.getByRole('button', { name: 'Cerrar', exact: true }).click();
        await page.locator('[data-cb-action=asignar]').click(); const form = page.locator('#cbActionForm');
        await form.locator('[name=contenedor_id]').selectOption('container'); await form.locator('[name=linea_id]').selectOption('line');
        await form.locator('[name=cantidad]').fill('50.125'); await form.locator('[name=motivo]').fill('Reserva comercial confirmada por el cliente');
        await form.locator('[type=submit]').click(); await page.waitForFunction(() => document.querySelector('#cbActionForm [data-cc-error]').textContent.includes('Reintente'));
        await form.locator('[type=submit]').click(); await page.waitForFunction(() => !document.getElementById('cbAction').open);
        assert.equal(writes.length, 2); assert.equal(writes[0].operacion_id, writes[1].operacion_id); assert.equal(writes[0].nota_id, 'note'); assert.equal(writes[0].cantidad, '50.125'); assert.equal(writes[0].contenedor_id, 'container'); assert.deepEqual(errors, []); await context.close();
    } finally { await browser.close(); }
});

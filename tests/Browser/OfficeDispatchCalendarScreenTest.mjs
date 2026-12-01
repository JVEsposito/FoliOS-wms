import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { extname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import test from 'node:test';
import { chromium } from 'playwright';

// La planta opera en hora de Chile: el navegador y las fechas de la prueba también, aunque CI corra en UTC.
process.env.TZ = 'America/Santiago';
const root = fileURLToPath(new URL('../../', import.meta.url));
const pad = (value) => String(value).padStart(2, '0');
const iso = (date) => `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
const plus = (days) => { const date = new Date(); date.setHours(12); date.setDate(date.getDate() + days); return iso(date); };
const today = plus(0);

const board = (desde = today, hasta = plus(2)) => ({
    generado_at: new Date().toISOString(), hoy: today, desde, hasta,
    embarques: [
        { id: 'e1', codigo: 'EMA0000001', fecha: today, hora: '08:00', modalidad: 'maritimo', estado: 'confirmado', cliente: 'Cliente Norte', nave: 'MSC ANNA', pallets: 20, destinos: ['Shanghai'], bookings: [], carga: { id: 'c1', codigo: 'CAR-000001', estado: 'en_separacion' } },
        { id: 'e2', codigo: 'EMA0000002', fecha: today, hora: '23:30', modalidad: 'maritimo', estado: 'confirmado', cliente: 'Cliente Sur', nave: 'EVER FOND', pallets: 10, destinos: ['Busan'], bookings: [], carga: null },
        { id: 'e3', codigo: 'EMA0000003', fecha: today, hora: '06:45', modalidad: 'maritimo', estado: 'confirmado', cliente: 'Cliente Este', nave: 'MSC ANNA', pallets: 5, destinos: ['Rotterdam'], paises: ['Países Bajos'], bookings: ['BK-77'], contenedor: 'MSCU1234567', patente: 'GHJK45', transportista: 'Transportes Sur',
            carga: { id: 'c3', codigo: 'CAR-000003', estado: 'cerrada', pallets: 5, cargados: 5, anden: 'A2', ingreso_at: `${today}T06:10:00-03:00`, inicio_carguio: '06:20', termino_carguio: '07:05', salida_at: `${today}T07:15:00-03:00` } },
        { id: 'e4', codigo: 'EMA0000004', fecha: plus(1), hora: '09:00', modalidad: 'maritimo', estado: 'confirmado', cliente: 'Cliente Norte', nave: 'NAVE SIN ITINERARIO', pallets: 18, destinos: ['Ningbo'], bookings: [], carga: null },
    ],
    cargas: [
        { id: 'c1', codigo: 'CAR-000001', embarque: 'EMA0000001', clientes: ['Cliente Norte'], estado: 'en_separacion', prioridad: 'normal', anden: 'A3', camion_en_anden: { patente: 'ABCD12', ingresada_at: new Date().toISOString() }, incidencias_abiertas: 0, salida_restringida_sag: false, lista_para_cerrar: false, separacion: { acopiados: 20, en_anden: 12, total: 20 }, carguio: { cargados: 8, total: 20, porcentaje: 40 } },
        { id: 'c9', codigo: 'CAR-000009', embarque: null, clientes: ['Cliente Oeste'], estado: 'despachada', prioridad: 'alta', anden: 'A1', camion_en_anden: null, incidencias_abiertas: 1, salida_restringida_sag: false, lista_para_cerrar: false, separacion: { acopiados: 6, en_anden: 6, total: 6 }, carguio: { cargados: 0, total: 6, porcentaje: 0 } },
    ],
});
const vessels = () => ({ data: [
    { nave: 'MSC ANNA', viaje: 'NX548', servicio: 'Andes', navieras: ['MSC'], puerto_salida: 'CLSAI', puerto_salida_nombre: 'San Antonio', zarpe: plus(2), arribos: [], fuentes: [], discrepancias: [],
        ventanas: [{ tipo: 'stacking', desde: `${plus(-2)}T08:00`, hasta: `${plus(1)}T18:00` }], cortes: [], recepcion: { estado: 'stacking', corto: 'stacking normal hasta mañana' } },
    { nave: 'EVER FOND', viaje: '0241', servicio: 'Asia', navieras: ['Evergreen'], puerto_salida: 'CLVAP', puerto_salida_nombre: 'Valparaíso', zarpe: plus(1), arribos: [], fuentes: [], discrepancias: [],
        ventanas: [{ tipo: 'stacking', desde: `${plus(-3)}T08:00`, hasta: `${today}T20:00` }], cortes: [], recepcion: { estado: 'stacking' } },
] });

async function open(width, page, file, { failBoard = () => false } = {}) {
    const browser = await chromium.launch({ executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH || undefined, args: ['--no-sandbox', '--disable-gpu'] });
    const context = await browser.newContext({ viewport: { width, height: 1000 }, timezoneId: 'America/Santiago' });
    await context.addInitScript(() => {
        localStorage.setItem('estiba_wms_office_token', 'fixture');
        localStorage.setItem('estiba_wms_office_identity', JSON.stringify({ nombre: 'Pantalla Oficina', rol: 'consulta', puede_consultar_cargas: true, puede_consultar_panel_gerencial: true, perfil_acceso: { codigo: 'PANTALLA_DESPACHO', nombre: 'Pantalla de despacho' } }));
    });
    const calls = [];
    await context.route('http://localhost/**', async (route) => {
        const url = new URL(route.request().url());
        const path = url.pathname;
        if (path === page) return route.fulfill({ body: readFileSync(resolve(root, `storage/app/ui/oficina/${file}`)), contentType: 'text/html' });
        if (path.startsWith('/build/') || path.startsWith('/brand/')) {
            try { return route.fulfill({ body: readFileSync(resolve(root, `public${path}`)), contentType: ({ '.js': 'text/javascript', '.css': 'text/css', '.svg': 'image/svg+xml', '.woff2': 'font/woff2' })[extname(path)] || 'application/octet-stream' }); } catch { return route.fulfill({ status: 404 }); }
        }
        calls.push(`${path}?${url.searchParams}`);
        if (path === '/api/despacho/tablero') return failBoard() ? route.fulfill({ status: 503, json: { message: 'Servidor sin respuesta' } }) : route.fulfill({ json: board(url.searchParams.get('desde') || undefined, url.searchParams.get('hasta') || undefined) });
        if (path === '/api/comex/despacho/naves') return route.fulfill({ json: vessels() });
        if (path === '/api/operacion-ahora') return route.fulfill({ json: { data: { generado_at: new Date().toISOString(), temporada: { id: 's1' }, sincronizacion: {}, camareros: [], prefrio: { resumen: {}, tuneles: [] }, camaras: [], incidencias: { resumen: {}, abiertas: [] }, planificador: {}, planta: { configurado: false, catalogo: [], elementos: [] } } } });
        return route.fulfill({ json: { data: { planta: 'Prueba', temporada: null, avisos_cierre: [], avisos_materiales: [] } } });
    });
    const tab = await context.newPage();
    const errors = [];
    tab.on('pageerror', (error) => errors.push(error.message));
    return { browser, tab, errors, calls };
}

for (const width of [1920, 390]) test(`la pantalla de despacho muestra cargas, naves y alertas a ${width}px`, async () => {
    const { browser, tab, errors, calls } = await open(width, '/oficina/frigorifico/despacho/pantalla', 'pantalla-despacho.html');
    try {
        await tab.goto('http://localhost/oficina/frigorifico/despacho/pantalla');
        await tab.locator('#dispatchScreenRows .dispatch-screen__row').first().waitFor({ timeout: 10000 });
        assert.equal(await tab.locator('#officeContent').getAttribute('data-mode'), 'on', 'el perfil Pantalla entra en modo pantalla');
        assert.equal(await tab.locator('#officeSidebar').isVisible(), false);
        const rows = tab.locator('#dispatchScreenRows .dispatch-screen__row');
        assert.equal(await rows.count(), 5, '3 de hoy, la carga suelta y 1 de los próximos días');
        assert.match(await rows.nth(0).textContent(), /CAR-000009/, 'la carga suelta en curso va primero');
        assert.match(await rows.nth(1).textContent(), /Cargando/);
        assert.match(await rows.nth(1).textContent(), /8\/20/);
        assert.match(await rows.nth(1).textContent(), /A3/);
        const closed = await rows.nth(3).textContent();
        assert.match(closed, /Despachada 07:15/);
        assert.match(closed, /5\/5/);
        assert.match(closed, /MSCU1234567/);
        assert.match(closed, /Camión 06:10 · carga 06:20–07:05/);
        assert.match(closed, /Rotterdam — Países Bajos/);
        assert.match(await tab.locator('#dispatchScreenRows .dispatch-screen__group').textContent(), /Próximos días/);
        assert.match(await rows.nth(4).textContent(), /NAVE SIN ITINERARIO/);
        assert.equal(await tab.locator('#dispatchScreenPlanned').textContent(), '3');
        assert.equal(await tab.locator('#dispatchScreenLoading').textContent(), '1');
        const alerts = await tab.locator('#dispatchScreenAlerts').textContent();
        assert.match(alerts, /después del cierre de recepción de EVER FOND/);
        assert.match(alerts, /1 incidencia abierta/);
        const ours = await tab.locator('#dispatchScreenOurVessels').textContent();
        assert.match(ours, /EVER FOND.*MSC ANNA.*NAVE SIN ITINERARIO/s, 'todas las naves que cargamos, también sin itinerario');
        assert.match(ours, /1\/2/, 'MSC ANNA: 1 de 2 embarques despachados');
        assert.match(await tab.locator('#dispatchScreenSailings').textContent(), /Sin otros zarpes publicados/);
        assert.equal(await tab.locator('#dispatchScreenAlerts .dispatch-screen__calm').count(), 0);
        assert.match(await tab.locator('#dispatchScreenFresh').textContent(), /Actualizado hace/);
        assert.equal(await tab.locator('#dispatchScreenStale').isVisible(), false);
        assert.ok(calls.some((call) => call.startsWith('/api/despacho/tablero?desde=')));
        await tab.locator('#dispatchScreenToggle').evaluate((button) => button.click());
        assert.equal(await tab.locator('#officeContent').getAttribute('data-mode'), 'off');
        assert.deepEqual(errors, []);
    } finally {
        await browser.close();
    }
});

test('la pantalla avisa en rojo cuando deja de recibir datos', async () => {
    let fail = false;
    const { browser, tab, errors } = await open(1920, '/oficina/frigorifico/despacho/pantalla', 'pantalla-despacho.html', { failBoard: () => fail });
    try {
        await tab.clock.install();
        await tab.goto('http://localhost/oficina/frigorifico/despacho/pantalla');
        await tab.locator('#dispatchScreenRows .dispatch-screen__row').first().waitFor({ timeout: 10000 });
        fail = true;
        await tab.clock.runFor(90_000);
        await tab.locator('#dispatchScreenStale').waitFor({ timeout: 10000 });
        assert.match(await tab.locator('#dispatchScreenStale').textContent(), /Sin datos nuevos/);
        assert.equal(await tab.locator('#officeContent').getAttribute('data-stale'), 'true');
        assert.deepEqual(errors, []);
    } finally {
        await browser.close();
    }
});

test('Operación ahora agrega el calendario de despacho con zarpes y alertas', async () => {
    const { browser, tab, errors, calls } = await open(1440, '/oficina/operacion-ahora', 'operacion-ahora.html');
    try {
        await tab.goto('http://localhost/oficina/operacion-ahora#calendario');
        await tab.locator('#dispatchCalendarWeek .dispatch-calendar__day').first().waitFor({ timeout: 10000 });
        assert.equal(await tab.locator('#operationTab-calendario').isVisible(), true);
        assert.equal(await tab.locator('#dispatchCalendarWeek .dispatch-calendar__day').count(), 7);
        const todayColumn = tab.locator('.dispatch-calendar__day[data-today="true"]');
        assert.equal(await todayColumn.locator('.dispatch-calendar__shipment').count(), 3);
        assert.match(await todayColumn.textContent(), /8\/20 cargados/);
        assert.match(await tab.locator('#dispatchCalendarAlerts').textContent(), /EMA0000002/);
        assert.equal(await tab.locator('[data-calendar-badge]').textContent(), '1');
        assert.match(await tab.locator('#dispatchCalendarLoose').textContent(), /CAR-000009/);
        await tab.locator('[data-calendar-view="dia"]').click();
        await tab.locator('#dispatchCalendarWeek[data-view="dia"] .dispatch-calendar__day').waitFor();
        assert.equal(await tab.locator('#dispatchCalendarWeek .dispatch-calendar__day').count(), 1);
        assert.ok(calls.some((call) => call === `/api/despacho/tablero?desde=${today}&hasta=${today}`));
        assert.deepEqual(errors, []);
    } finally {
        await browser.close();
    }
});

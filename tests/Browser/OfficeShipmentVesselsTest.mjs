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

async function abrir(identity) {
    const browser = await chromium.launch({ executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH || undefined, args: ['--no-sandbox', '--disable-gpu'] });
    const context = await browser.newContext({ viewport: { width: 1280, height: 900 } });
    await context.addInitScript((user) => {
        localStorage.setItem('estiba_wms_office_token', 'fixture');
        localStorage.setItem('estiba_wms_office_identity', JSON.stringify(user));
    }, identity);
    const consultas = []; const errors = [];
    await context.route('http://localhost/**', async (route) => {
        const url = new URL(route.request().url()); const path = url.pathname;
        if (path === '/oficina/frigorifico/despacho/calendario') return route.fulfill({ body: html, contentType: 'text/html' });
        if (path.startsWith('/build/') || path.startsWith('/brand/')) {
            try { return route.fulfill({ body: readFileSync(resolve(root, `public${path}`)), contentType: ({ '.js': 'text/javascript', '.css': 'text/css', '.woff2': 'font/woff2', '.svg': 'image/svg+xml' })[extname(path)] || 'application/octet-stream' }); }
            catch { return route.fulfill({ status: 404, body: '' }); }
        }
        if (path === '/api/acceso-oficina') return route.fulfill({ json: { usuario: identity } });
        if (path === '/api/embarques') {
            const ventanas = [{ fecha: day, hora: '09:00', inicio: `${day}T09:00:00Z`, fin: `${day}T10:00:00Z`, disponible: true, ocupada_por: [], embarques: [], solicitudes: [] }];
            return route.fulfill({ json: { temporada: { codigo: 'T27', intervalo_embarques_minutos: 60 }, ventanas, embarques: [],
                catalogos: { clientes: [{ id: 'c1', codigo: 'MC', nombre: 'Cliente', codigo_folio_materiales: 'MC' }], camaras: [], andenes: [], paises, puertos },
                permisos: { gestionar: true, autorizar_sobrecupo: false } } });
        }
        if (path === '/api/comex/comercial/itinerarios/naves') { consultas.push(Object.fromEntries(url.searchParams)); return route.fulfill({ json: { data: naves } }); }
        if (path === '/api/solicitudes-carga-clientes') return route.fulfill({ json: { data: [] } });
        return route.fulfill({ json: {} });
    });
    const page = await context.newPage(); page.on('pageerror', (error) => errors.push(error.message));
    await page.goto('http://localhost/oficina/frigorifico/despacho/calendario');
    await page.locator('[data-open-window][data-time="09:00"]').click();
    const form = page.locator('dialog[open] form');
    await form.waitFor();
    await form.locator('.shipment-details summary').click();
    return { browser, page, form, consultas, errors };
}

test('calendario: sugiere las naves de los itinerarios publicados y completa naviera y puerto', async () => {
    const { browser, page, form, consultas, errors } = await abrir({ id: 1, nombre: 'Despacho', rol: 'despachador', puede_consultar_catalogo_cargas: true, puede_consultar_comercial_comex: true, modulos_acceso: ['frigorifico.cargas', 'comex.comercial'] });
    try {
        await page.waitForFunction(() => document.querySelectorAll('#shipmentVessels option').length === 3);
        assert.deepEqual(consultas[0], { desde: later(-3), hasta: later(21) });
        assert.match(await page.locator('#shipmentVessels option').first().getAttribute('label'), /^Viaje 0189W · San Antonio · zarpe .+ · Yang Ming, PIL$/);

        const nave = form.locator('[name="nave_vuelo"]');
        await nave.fill('ym success'); await nave.dispatchEvent('change');
        assert.equal(await form.locator('[name="transportista"]').inputValue(), 'Yang Ming / PIL');
        assert.equal(await form.locator('[name="puerto_embarque_id"]').inputValue(), 'sai');
        assert.match(await page.locator('#shipmentVesselHint').textContent(), /^Itinerarios: San Antonio: zarpe .+ · viaje 0189W · arribos Shanghái .+\.$/);

        // Una nave que sale de dos puertos no elige puerto por su cuenta; lo ya escrito se conserva.
        await form.locator('[name="puerto_embarque_id"]').selectOption('');
        await nave.fill('LIMA EXPRESS'); await nave.dispatchEvent('change');
        assert.equal(await form.locator('[name="transportista"]').inputValue(), 'Yang Ming / PIL');
        assert.equal(await form.locator('[name="puerto_embarque_id"]').inputValue(), '');
        assert.match(await page.locator('#shipmentVesselHint').textContent(), /Valparaíso: zarpe .+ \/ San Vicente: zarpe /);

        await nave.fill('NAVE NUEVA'); await nave.dispatchEvent('input');
        assert.equal(await page.locator('#shipmentVesselHint').textContent(), 'No figura en los itinerarios publicados con zarpe cerca de esta fecha.');
        assert.deepEqual(errors, []);
    } finally { await browser.close(); }
});

test('calendario: sin acceso a Comex no consulta itinerarios y la nave queda libre', async () => {
    const { browser, page, form, consultas, errors } = await abrir({ id: 2, nombre: 'Despacho', rol: 'despachador', puede_consultar_catalogo_cargas: true, modulos_acceso: ['frigorifico.cargas'] });
    try {
        await form.locator('[name="nave_vuelo"]').fill('LIMA EXPRESS');
        await page.waitForTimeout(200);
        assert.equal(consultas.length, 0);
        assert.equal(await page.locator('#shipmentVesselHint').textContent(), '');
        assert.deepEqual(errors, []);
    } finally { await browser.close(); }
});

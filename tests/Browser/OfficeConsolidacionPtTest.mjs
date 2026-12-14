import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { chromium } from 'playwright';

test('El cruce PT exige elegir cliente, revisar la selección y confirmar la salida física', async () => {
    const browser = await chromium.launch({ executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH || undefined, args: ['--no-sandbox'] });
    try {
        const page = await browser.newPage();
        page.setDefaultTimeout(10000);
        await page.route('http://localhost/**', (route) => {
            const path = new URL(route.request().url()).pathname;
            if (path === '/') return route.fulfill({ contentType: 'text/html', body: '<div id="cards"></div>' });
            if (['/pt-reconciliation.js', '/integration-operation.js', '/uuid.js'].includes(path)) {
                return route.fulfill({ contentType: 'text/javascript', body: readFileSync(new URL('../../resources/js/shared' + path, import.meta.url)) });
            }
            return route.fulfill({ status: 404, body: '' });
        });
        await page.goto('http://localhost/');
        await page.evaluate(async () => {
            const { mountPtReconciliation } = await import('/pt-reconciliation.js');
            window.envios = [];
            const scope = { cliente: 'EMP', bodega: 'AR01', temporada_origen: '00' };
            const cut = { filtros: [], temporada: 'TEMP', lectura_id: 'lectura', leida_at: new Date().toISOString(),
                corte_at: new Date().toISOString(), alcances: [scope], excluidos: 0, filas: [
                    { numero: '00042', estado: 'solo_folios', en_folios: true, en_planta: false, local: 12, accion: 'retirar', firma: 'firma-a', observaciones: [] },
                    { numero: '42', estado: 'solo_planta', en_folios: false, en_planta: true, planta: 9, accion: 'pendiente_validacion', firma: 'firma-b', observaciones: [] },
                ] };
            mountPtReconciliation({
                cards: document.querySelector('#cards'), valid: () => true, escapeHtml: (v) => String(v ?? ''), toast: () => {},
                api: async (_, options) => {
                    if (options.body) window.envios.push(JSON.parse(options.body));
                    return cut;
                },
            });
        });
        await page.click('[data-check]');
        assert.equal(await page.isDisabled('[data-compare]'), true);
        await page.selectOption('[data-scope]', '0');
        await page.click('[data-compare]');
        await page.check('[data-index="0"]');
        await page.fill('[data-search]', 'otro');
        await page.click('[data-review]');
        assert.match(await page.innerText('[data-picked]'), /00042/);
        assert.equal(await page.isVisible('[data-physical]'), true);
        await page.fill('[data-reason]', 'Verificado por turno de día');
        await page.click('[data-apply]');
        assert.equal(await page.evaluate(() => window.envios.length), 0);
        await page.check('[data-confirm]');
        await page.click('[data-apply]');
        const [envio] = await page.evaluate(() => window.envios);
        assert.equal(envio.cliente, 'EMP');
        assert.equal(envio.salida_verificada, true);
        assert.deepEqual(envio.seleccion, [{ numero: '00042', firma: 'firma-a' }]);
    } finally {
        await browser.close();
    }
});

import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import test from 'node:test';
import { chromium } from 'playwright';

const root = fileURLToPath(new URL('../../', import.meta.url));
const theme = 'personal-harry-potter';
const css = readFileSync(resolve(root, 'resources/temas-oficina/personal-harry-potter.css'), 'utf8')
    .replace('__FOLIOS_TEMA_WEBP__', readFileSync(resolve(root, 'resources/temas-oficina/personal-harry-potter.webp')).toString('base64'));

// Se usa el shell de Oficina con datos de contexto ficticios, sin cargar la lógica de negocio.
test('Harry Potter conserva controles y retira el dibujo al imprimir o cambiar de tema', async () => {
    const manifest = JSON.parse(readFileSync(resolve(root, 'public/build/manifest.json'), 'utf8'));
    const negocios = new Set(Object.entries(manifest)
        .filter(([path, entry]) => entry.isEntry && path.endsWith('.js') && path !== 'resources/js/office-navigation.js')
        .map(([, entry]) => '/build/' + entry.file));
    const browser = await chromium.launch({
        executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH || undefined,
        args: ['--no-sandbox', '--disable-gpu', ...(process.env.FOLIOS_BROWSER_SINGLE_PROCESS ? ['--single-process'] : [])],
    });
    try {
        const preferencias = {
            temas_oficina: [theme],
            temas_oficina_personales: { [theme]: { nombre: 'Harry Potter', color: '#101628', claro: false } },
        };
        for (const archivo of ['frigorifico', 'operacion-ahora', 'romana', 'comex/bookings']) {
            const page = await browser.newPage();
            // Simula una pestaña que conservaba el tema anterior antes del despliegue.
            const anterior = archivo === 'frigorifico' || archivo === 'romana';
            await page.addInitScript(({ preferencias, theme, anterior, admin }) => {
                const temaGuardado = anterior ? 'personal-slytherin' : theme;
                const identidad = anterior ? {
                    temas_oficina: [temaGuardado],
                    temas_oficina_personales: { [temaGuardado]: { nombre: 'Slytherin', color: '#081f1b', claro: false } },
                } : preferencias;
                if (anterior) {
                    localStorage.setItem('estiba_wms_office_personal_css', JSON.stringify({
                        sesion: '41|pruebaHarryPotter'.slice(-16), tema: temaGuardado, css: ':root { --anterior: 1; }',
                    }));
                }
                localStorage.setItem('estiba_wms_office_token', '41|pruebaHarryPotter');
                localStorage.setItem('estiba_wms_office_identity', JSON.stringify({
                    nombre: 'Usuario autorizado', rol: admin ? 'administrador' : 'supervisor_frio', ...identidad,
                    puede_consultar_romana: true, puede_consultar_panel_gerencial: true,
                }));
                localStorage.setItem(admin ? 'estiba_wms_office_admin_theme' : 'estiba_wms_office_personal_theme', temaGuardado);
            }, { preferencias, theme, anterior, admin: archivo !== 'romana' });
            await page.route('http://localhost/**', route => {
                const path = new URL(route.request().url()).pathname;
                if (path === '/oficina/' + archivo) return route.fulfill({ path: resolve(root, 'storage/app/ui/oficina', archivo.split('/').at(-1) + '.html') });
                if (negocios.has(path)) return route.fulfill({ contentType: 'text/javascript', body: '' });
                if (path.startsWith('/build/') || path.startsWith('/brand/')) return route.fulfill({ path: resolve(root, 'public' + path) });
                assert.notEqual(path, '/api/oficina/tema-personal/personal-slytherin');
                if (path === '/api/oficina/tema-personal/' + theme) {
                    assert.equal(route.request().headers().authorization, 'Bearer 41|pruebaHarryPotter');
                    return route.fulfill({ contentType: 'text/css', body: css });
                }
                if (path === '/api/oficina/contexto') return route.fulfill({ json: { data: {
                    planta: 'Planta de prueba', temporada: { codigo: 'TEMP-2627' }, ...preferencias,
                    jornada: { fecha_jornada: '2026-12-17', turno_operativo: 'A' },
                } } });
                return route.fulfill({ status: 404, body: '' });
            });
            await page.goto('http://localhost/oficina/' + archivo);
            await page.waitForFunction(key => document.documentElement.dataset.officePersonalTheme === key, theme);
            const selector = page.getByRole('combobox', { name: 'Tema de Oficina' });
            assert.equal(await selector.inputValue(), theme);
            assert.equal(await selector.locator('option:checked').textContent(), 'Harry Potter');
            assert.equal(await selector.locator('[value="personal-slytherin"]').count(), 0);
            // Las entradas omitidas suelen quitar esta clase tras verificar la sesión.
            await page.locator('main.office-app').evaluate(el => el.classList.remove('is-hidden'));
            await page.evaluate(() => document.fonts.ready);
            const heading = page.locator('[data-folios-masthead], .operation-now-command__title').first();
            const art = heading.locator(':scope > .office-theme-mascots');
            await art.waitFor({ timeout: 5000 });
            assert.equal(await art.getAttribute('aria-hidden'), 'true');
            assert.equal(await art.evaluate(el => getComputedStyle(el).pointerEvents), 'none');
            assert.match(await art.evaluate(el => getComputedStyle(el).backgroundImage.slice(0, 36)), /data:image\/webp;base64,/);
            for (const width of [1440, 1280, 1024, 768, 390]) {
                await page.setViewportSize({ width, height: 960 });
                const rect = await heading.boundingBox();
                const box = await art.boundingBox();
                assert.ok(box && box.width > 0 && box.height > 0 && box.x >= rect.x && box.y >= rect.y
                    && box.x + box.width <= rect.x + rect.width + 1 && box.y + box.height <= rect.y + rect.height + 1, JSON.stringify({ archivo, width, rect, box }));
                assert.ok(Math.abs(box.width / box.height - 3) < 0.01, archivo + ' conserva las proporciones a ' + width);
                for (const control of await heading.locator('h1, p, button, a, input, select').all()) {
                    if (!await control.isVisible()) continue;
                    const area = await control.boundingBox();
                    assert.ok(area.x + area.width <= box.x || area.y + area.height <= box.y
                        || area.x >= box.x + box.width || area.y >= box.y + box.height, archivo + ' a ' + width);
                }
                if (process.env.FOLIOS_UI_CAPTURE_DIR) {
                    await page.screenshot({ path: resolve(process.env.FOLIOS_UI_CAPTURE_DIR, 'harry-potter-' + archivo.split('/').at(-1) + '-' + width + '.png') });
                }
            }
            await page.setViewportSize({ width: 1440, height: 960 });
            await page.emulateMedia({ media: 'print' });
            assert.equal(await art.isVisible(), false);
            await page.emulateMedia({ media: 'screen' });
            await selector.selectOption('dark-industrial');
            assert.equal(await art.isVisible(), false);
            await page.close();
        }
    } finally {
        await browser.close();
    }
});

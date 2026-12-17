import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import test from 'node:test';
import { chromium } from 'playwright';

const root = fileURLToPath(new URL('../../', import.meta.url));
let css = readFileSync(resolve(root, 'resources/temas-oficina/personal-stitch.css'), 'utf8')
    .replace('__FOLIOS_TEMA_STITCH_ISLA__', `url("data:image/webp;base64,${readFileSync(resolve(root, 'resources/temas-oficina/personal-stitch-isla.webp')).toString('base64')}")`)
    .replace('data:image/webp;base64,__FOLIOS_TEMA_WEBP__', `data:image/png;base64,${readFileSync(resolve(root, 'resources/temas-oficina/personal-stitch.png')).toString('base64')}`)
    .replace('__FOLIOS_TEMA_FONDO__', `url("data:image/png;base64,${readFileSync(resolve(root, 'resources/temas-oficina/personal-stitch-juego.png')).toString('base64')}")`);
for (const pose of ['saludo', 'asomado', 'descanso', 'salto']) {
    css = css.replace(`__FOLIOS_TEMA_STITCH_${pose.toUpperCase()}__`, `url("data:image/png;base64,${readFileSync(resolve(root, `resources/temas-oficina/personal-stitch-${pose}.png`)).toString('base64')}")`);
}

// Se ejecutan la navegación y el shell compilados. Las entradas de negocio se omiten:
// esta regresión recorre las cabeceras reales y la aplicación autenticada del tema.
for (const [ruta, archivo, titulo, restringido] of [
    ['/oficina/frigorifico', 'frigorifico.html', 'Resumen de Frigorífico', true],
    ['/oficina/validacion/repaletizajes', 'repaletizajes.html', 'Repaletizajes', true],
    ['/oficina/frigorifico/camaras', 'camaras.html', 'Cámaras PT', true],
    ['/oficina/materiales/items', 'items.html', 'Ítems', false],
    ['/oficina/accesos', 'accesos.html', 'Accesos, temporada y clientes', false],
    ['/oficina/comex/bookings', 'bookings.html', 'Bookings y contenedores', false],
]) {
    test(`Stitch decora la cabecera propia de ${titulo} sin depender de Operación ahora`, async () => {
        const manifest = JSON.parse(readFileSync(resolve(root, 'public/build/manifest.json'), 'utf8'));
        const negocios = new Set(Object.entries(manifest)
            .filter(([path, entry]) => entry.isEntry && path.endsWith('.js') && path !== 'resources/js/office-navigation.js')
            .map(([, entry]) => `/build/${entry.file}`));
        const browser = await chromium.launch({
            executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH || undefined,
            args: ['--no-sandbox', '--disable-gpu', ...(process.env.FOLIOS_BROWSER_SINGLE_PROCESS ? ['--single-process'] : [])],
        });
        try {
            const page = await browser.newPage({ viewport: { width: 1440, height: 1080 } });
            const token = '41|sesionDePruebaStitch';
            const preferencias = {
                temas_oficina: ['personal-stitch'],
                temas_oficina_personales: { 'personal-stitch': { nombre: 'Stitch · Experimento 626', color: '#081a32', claro: false } },
            };
            const identidad = {
                nombre: 'Usuario autorizado', rol: restringido ? 'consulta' : 'administrador', ...preferencias,
                puede_consultar_panel_gerencial: false,
                puede_consultar_validaciones_pallet: true,
                puede_consultar_repaletizajes: true,
                ambito_camaras: 'productos',
                ...(restringido ? { modulos_acceso: ['frigorifico.validacion', 'frigorifico.camaras'] } : {}),
            };
            await page.addInitScript(({ token, identidad }) => {
                localStorage.setItem('estiba_wms_office_token', token);
                localStorage.setItem('estiba_wms_office_identity', JSON.stringify(identidad));
                localStorage.setItem('estiba_wms_office_theme', 'personal-stitch');
                localStorage.setItem('estiba_wms_office_admin_theme', 'personal-stitch');
            }, { token, identidad });
            await page.route('http://localhost/**', route => {
                const pathname = new URL(route.request().url()).pathname;
                if (pathname === ruta) return route.fulfill({ path: resolve(root, 'storage/app/ui/oficina', archivo) });
                if (negocios.has(pathname)) return route.fulfill({ contentType: 'text/javascript', body: '' });
                if (pathname.startsWith('/build/') || pathname.startsWith('/brand/')) return route.fulfill({ path: resolve(root, `public${pathname}`) });
                if (pathname === '/api/oficina/tema-personal/personal-stitch') {
                    assert.equal(route.request().headers().authorization, `Bearer ${token}`);
                    return route.fulfill({ contentType: 'text/css', body: css });
                }
                if (pathname === '/api/oficina/contexto') return route.fulfill({ json: { data: {
                    planta: 'Planta de prueba', temporada: { codigo: 'TEMP-2627' }, ...preferencias,
                    jornada: { fecha_jornada: '2026-11-29', turno_operativo: 'A' },
                } } });
                return route.fulfill({ status: 404, body: '' });
            });
            await page.goto(`http://localhost${ruta}`);
            await page.waitForFunction(() => document.documentElement.dataset.officePersonalTheme === 'personal-stitch');
            const cabecera = page.locator('[data-folios-masthead]').first();
            await cabecera.locator(':scope > .office-theme-mascots').waitFor();
            assert.equal(await cabecera.locator(':scope > .office-theme-mascots').count(), 1);
            assert.equal(await cabecera.locator('.office-theme-mascots__figure').count(), 3);
            assert.equal(await cabecera.locator('.office-theme-mascots').getAttribute('aria-hidden'), 'true');
            if (restringido) assert.equal(await page.locator('[data-office-key="operacion-ahora"]').isVisible(), false);

            for (const width of [1440, 1280, 1024, 390]) {
                await page.setViewportSize({ width, height: 1080 });
                assert.equal(await cabecera.getByRole('heading', { name: titulo, exact: true }).isVisible(), true);
                const escena = await cabecera.evaluate(el => {
                    const grupo = el.querySelector('.office-theme-mascots');
                    const extras = ['::before', '::after'].filter(pseudo => {
                        const figura = getComputedStyle(grupo, pseudo);
                        return figura.display !== 'none' && figura.backgroundImage.includes('data:image/png;base64,');
                    });
                    const marca = document.querySelector('.estiba-office-brand');
                    const logo = marca.querySelector('.folios-logo--office-dark').getBoundingClientRect();
                    const menu = marca.querySelector('.estiba-office-menu').getBoundingClientRect();
                    return {
                        isla: getComputedStyle(el).backgroundImage.includes('data:image/webp;base64,'),
                        extras: extras.length,
                        espacio: menu.left - logo.right,
                        asomado: parseFloat(getComputedStyle(marca, '::after').width),
                    };
                });
                assert.ok(escena.isla);
                assert.equal(escena.extras, width > 1100 ? 2 : 1);
                assert.ok(escena.asomado > 0 && escena.espacio >= escena.asomado, 'Hay espacio para Stitch entre el logo y el menú');
                const limites = await cabecera.boundingBox();
                const dibujo = cabecera.locator('.office-theme-mascots');
                const caja = await dibujo.boundingBox();
                assert.ok(caja && caja.width > 0 && caja.height > 0);
                assert.ok(caja.x >= limites.x && caja.x + caja.width <= limites.x + limites.width + 1
                    && caja.y >= limites.y && caja.y + caja.height <= limites.y + limites.height + 1,
                'Los dibujos permanecen dentro de la cabecera, también en módulos con ancho mínimo propio');
                assert.equal(await dibujo.evaluate(el => getComputedStyle(el).pointerEvents), 'none');
                const fondos = await dibujo.locator('span').evaluateAll(elements => elements.map(el => getComputedStyle(el).backgroundImage));
                assert.ok(fondos.every(fondo => fondo.startsWith('url("data:image/png;base64,')));
                for (const control of await cabecera.locator('h1, p, button, a, input, select').all()) {
                    if (!await control.isVisible()) continue;
                    const rect = await control.boundingBox();
                    assert.ok(!rect || rect.x + rect.width <= caja.x || rect.x >= caja.x + caja.width
                        || rect.y + rect.height <= caja.y || rect.y >= caja.y + caja.height,
                    `Los dibujos no cubren texto ni controles de ${titulo} a ${width}px`);
                }
                const boton = cabecera.locator('button:visible').first();
                if (await boton.count()) await boton.click({ trial: true });
                if (process.env.FOLIOS_UI_CAPTURE_DIR) await page.screenshot({
                    path: resolve(process.env.FOLIOS_UI_CAPTURE_DIR, `stitch-cabecera-${archivo.replace('.html', '')}-${width}.png`),
                });
            }

            const selector = page.getByRole('combobox', { name: 'Tema de Oficina' });
            await selector.selectOption('light-professional');
            assert.equal(await cabecera.locator('.office-theme-mascots').isVisible(), false);
            await selector.selectOption('dark-industrial');
            assert.equal(await cabecera.locator('.office-theme-mascots').isVisible(), false);
            await selector.selectOption('personal-stitch');
            await cabecera.locator('.office-theme-mascots').waitFor();
            await page.evaluate(() => window.EstibaOfficeNavigation.refresh());
            assert.equal(await cabecera.locator(':scope > .office-theme-mascots').count(), 1);
            await page.emulateMedia({ media: 'print' });
            assert.equal(await cabecera.locator('.office-theme-mascots').isVisible(), false);
        } finally {
            await browser.close();
        }
    });
}

function luminance(rgb) {
    return rgb.match(/\d+(?:\.\d+)?/g).slice(0, 3).map(Number).map(value => {
        const v = value / 255;
        return v <= 0.04045 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4;
    }).reduce((sum, value, index) => sum + value * [0.2126, 0.7152, 0.0722][index], 0);
}

// Las vistas Blade y los CSS compilados son reales. Se omiten las consultas operativas:
// este recorrido comprueba maquetación y contraste; las restricciones se prueban en la API.
for (const [ruta, archivo, titulo] of [
    ['/oficina/operacion-ahora', 'operacion-ahora.html', 'Operación ahora'],
    ['/oficina/romana', 'romana.html', 'Control de Romana'],
]) {
    test(`Stitch conserva la cabecera, los controles y el menú en ${titulo}`, async () => {
        const browser = await chromium.launch({
            executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH || undefined,
            args: ['--no-sandbox', '--disable-gpu', ...(process.env.FOLIOS_BROWSER_SINGLE_PROCESS ? ['--single-process'] : [])],
        });
        try {
            const page = await browser.newPage({ viewport: { width: 1440, height: 1080 } });
            await page.addInitScript(() => {
                localStorage.setItem('estiba_wms_office_token', 'fixture');
                localStorage.setItem('estiba_wms_office_identity', JSON.stringify({ nombre: 'Usuario autorizado', rol: 'administrador' }));
            });
            await page.route('http://localhost/**', route => {
                const pathname = new URL(route.request().url()).pathname;
                if (pathname === ruta) return route.fulfill({ path: resolve(root, 'storage/app/ui/oficina', archivo) });
                if (pathname.endsWith('.js')) return route.fulfill({ contentType: 'text/javascript', body: '' });
                if (pathname.startsWith('/build/') || pathname.startsWith('/brand/')) return route.fulfill({ path: resolve(root, `public${pathname}`) });
                return route.fulfill({ json: {} });
            });
            await page.goto(`http://localhost${ruta}`);
            await page.evaluate(() => {
                document.documentElement.dataset.officeTheme = 'dark-industrial';
                document.documentElement.dataset.officePersonalTheme = 'personal-stitch';
                document.querySelector('main.office-app').classList.remove('is-hidden');
                document.querySelector('.estiba-office-shell').dataset.menuReady = '';
                const nombre = document.getElementById('officeUserName');
                if (nombre) nombre.textContent = 'Usuario autorizado';
                const selector = document.querySelector('[data-office-theme-select]');
                selector.hidden = false;
                selector.replaceChildren(new Option('Stitch · Experimento 626', 'personal-stitch'));
            });
            await page.addStyleTag({ content: css });
            await page.evaluate(() => document.fonts.ready);
            const imagenes = await page.evaluate(() => {
                const s = getComputedStyle(document.documentElement);
                return ['arte', 'juego', 'saludo', 'asomado', 'descanso', 'salto'].map(pose => s.getPropertyValue(`--stitch-${pose}`));
            });
            assert.equal(new Set(imagenes).size, 6, 'Las seis poses usan dibujos distintos');
            assert.ok(imagenes.every(imagen => imagen.includes('data:image/png;base64,')));
            const cabecera = page.locator('[data-folios-masthead], .operation-now-command__title').first();
            for (const width of [1440, 1024, 390]) {
                await page.setViewportSize({ width, height: 1080 });
                const heading = cabecera.getByRole('heading', { name: titulo, exact: true });
                assert.equal(await heading.isVisible(), true);
                assert.equal(await page.evaluate(() => document.documentElement.scrollWidth), width);
                const estilo = await cabecera.evaluate(el => {
                    const s = getComputedStyle(el);
                    const h = getComputedStyle(el.querySelector('h1'));
                    return { fondo: getComputedStyle(el.querySelector(".office-theme-mascots__figure")).backgroundImage.slice(0, 40), color: h.color, base: s.backgroundColor, reserva: s.paddingBottom };
                });
                assert.match(estilo.fondo, /data:image\/png;base64,/);
                const ratio = (luminance(estilo.color) + 0.05) / (luminance(estilo.base) + 0.05);
                assert.ok(ratio >= 4.5, `Título legible en ${titulo} a ${width}px: ${ratio}`);
                if (width === 390) assert.ok(parseFloat(estilo.reserva) >= 100, 'Las figuras disponen de una franja propia debajo del texto');
                if (process.env.FOLIOS_UI_CAPTURE_DIR) {
                    await page.screenshot({ path: resolve(process.env.FOLIOS_UI_CAPTURE_DIR, `stitch-${archivo.replace('.html', '')}-${width}.png`) });
                }
            }
            await page.setViewportSize({ width: 1440, height: 1080 });
            await page.locator('.estiba-office-sidebar').evaluate(el => el.scrollTo(0, el.scrollHeight));
            assert.equal(await page.getByRole('button', { name: 'Cerrar sesión', exact: true }).isVisible(), true);
            assert.equal(await page.locator('.estiba-office-theme-art').evaluate(el => getComputedStyle(el).display), 'block');
            assert.equal(await page.locator('.estiba-office-theme-art').evaluate(el => getComputedStyle(el).pointerEvents), 'none');
            // Cambiar al tema base retira también las figuras compartidas.
            await page.evaluate(() => { delete document.documentElement.dataset.officePersonalTheme; });
            assert.equal(await cabecera.locator(".office-theme-mascots").isVisible(), false);
        } finally {
            await browser.close();
        }
    });
}

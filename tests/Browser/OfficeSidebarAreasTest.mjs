import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import test from 'node:test';
import { chromium } from 'playwright';

const root = fileURLToPath(new URL('../../', import.meta.url));
// EstructuraOficinaTest exporta la vista Blade después de compilar Vite.
const html = readFileSync(process.env.OFFICE_UI_FIXTURE
    || resolve(root, 'storage/app/ui/oficina/materiales.html'), 'utf8');
const season = { id: 'season-1', codigo: 'TEMP-2627', nombre: 'Temporada 2026–2027', activa: true };

async function openMaterials(browser, { reducedMotion = 'no-preference' } = {}) {
    const context = await browser.newContext({ viewport: { width: 1440, height: 900 }, reducedMotion });
    await context.addInitScript(() => {
        localStorage.setItem('estiba_wms_office_token', 'test-token');
        localStorage.setItem('estiba_wms_office_identity', JSON.stringify({ nombre: 'Administrador de Prueba', rol: 'administrador' }));
    });
    await context.route('http://localhost/**', (route) => {
        const { pathname } = new URL(route.request().url());
        if (pathname.startsWith('/build/')) {
            return route.fulfill({
                body: readFileSync(resolve(root, `public${pathname}`)),
                contentType: pathname.endsWith('.js') ? 'text/javascript' : 'text/css',
            });
        }
        if (pathname === '/api/oficina/contexto') {
            return route.fulfill({ json: { data: { temporada: season, planta: 'Planta de prueba', avisos_cierre: [], avisos_materiales: [] } } });
        }
        if (pathname === '/oficina/materiales') return route.fulfill({ body: html, contentType: 'text/html' });
        return route.fulfill({ status: 404, json: {} });
    });
    const page = await context.newPage();
    const errors = [];
    page.on('pageerror', (error) => errors.push(error.message));
    await page.goto('http://localhost/oficina/materiales');
    await page.waitForFunction(() => document.querySelector('[data-office-areas]')?.dataset.officeAreasReady === 'true');

    return { context, page, errors };
}

const state = (page) => page.evaluate(() => Object.fromEntries(
    [...document.querySelectorAll('button[data-domain-key]')].map((button) => [
        button.dataset.domainKey,
        {
            expanded: button.getAttribute('aria-expanded'),
            inert: document.getElementById(button.getAttribute('aria-controls')).inert,
        },
    ]),
));

test('los gajos despliegan sus oficinas en el menú sin cambiar de pantalla', async () => {
    const browser = await chromium.launch({
        executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH || undefined,
        args: ['--no-sandbox', '--disable-gpu'],
    });
    try {
        const { context, page, errors } = await openMaterials(browser);
        const sidebar = page.locator('#officeSidebar');

        // El área actual parte abierta y sus oficinas se ven; las demás, plegadas.
        let areas = await state(page);
        assert.deepEqual(areas.materiales, { expanded: 'true', inert: false });
        assert.deepEqual(areas.frigorifico, { expanded: 'false', inert: true });
        assert.equal(await sidebar.getByRole('link', { name: 'Capacidad de bodegas' }).isVisible(), true);
        assert.equal(await sidebar.getByRole('link', { name: 'Cámaras', exact: true }).count(), 0);

        // Abrir Frigorífico muestra sus oficinas y pliega Materiales, sin navegar.
        await sidebar.getByRole('button', { name: /Frigorífico/ }).click();
        assert.equal(new URL(page.url()).pathname, '/oficina/materiales');
        areas = await state(page);
        assert.deepEqual(areas.frigorifico, { expanded: 'true', inert: false });
        assert.deepEqual(areas.materiales, { expanded: 'false', inert: true });
        const camaras = sidebar.getByRole('link', { name: 'Cámaras', exact: true });
        await camaras.waitFor({ state: 'visible' });
        assert.equal(await camaras.getAttribute('href'), '/oficina/frigorifico/camaras');
        // Materiales se pliega con su animación y queda oculta.
        await sidebar.getByRole('link', { name: 'Capacidad de bodegas' }).waitFor({ state: 'hidden' });
        // El área actual sigue marcada aunque esté plegada.
        assert.equal(await page.locator('button[data-domain-key="materiales"]').getAttribute('aria-current'), 'true');

        // Al terminar la animación, las hojas del gajo abierto quedan separadas del centro.
        await page.waitForTimeout(600);
        const leaf = await page.locator('button[data-domain-key="frigorifico"] .folios-gajo__leaf.is-area')
            .evaluate((element) => getComputedStyle(element).transform);
        assert.notEqual(leaf, 'none');

        // Tocar el gajo abierto lo pliega.
        await sidebar.getByRole('button', { name: /Frigorífico/ }).click();
        areas = await state(page);
        assert.ok(Object.values(areas).every((area) => area.expanded === 'false' && area.inert));

        // Con teclado: Enter abre el área y el foco puede entrar a sus oficinas.
        await page.locator('button[data-domain-key="consultas"]').focus();
        await page.keyboard.press('Enter');
        await page.keyboard.press('Tab');
        assert.equal(await page.evaluate(() => document.activeElement?.closest('[data-office-area-offices]')?.dataset.officeAreaOffices), 'consultas');

        // Elegir una oficina sí navega.
        await sidebar.getByRole('link', { name: 'Búsqueda Operacional' }).click();
        await page.waitForURL('**/oficina/consultas/busqueda');

        assert.deepEqual(errors, []);
        await context.close();
    } finally {
        await browser.close();
    }
});

test('sin animaciones, el gajo se abre al instante', async () => {
    const browser = await chromium.launch({
        executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH || undefined,
        args: ['--no-sandbox', '--disable-gpu'],
    });
    try {
        const { context, page, errors } = await openMaterials(browser, { reducedMotion: 'reduce' });
        await page.locator('button[data-domain-key="administracion"]').click();
        const transition = await page.locator('[data-office-area-offices="administracion"]')
            .evaluate((element) => getComputedStyle(element).transitionDuration);
        assert.match(transition, /^0s(, 0s)*$/);
        assert.equal(await page.locator('#officeSidebar').getByRole('link', { name: 'Prefactura' }).isVisible(), true);
        assert.deepEqual(errors, []);
        await context.close();
    } finally {
        await browser.close();
    }
});

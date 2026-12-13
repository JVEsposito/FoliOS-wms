import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { extname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import test from 'node:test';
import { chromium } from 'playwright';

// La altura máxima en bins del plano MP solo aparece y se envía para cámaras de materia prima.
const root = fileURLToPath(new URL('../../', import.meta.url));
const html = readFileSync(resolve(root, 'storage/app/ui/oficina/camaras-configuracion.html'), 'utf8');

test('la configuración de cámaras pide la altura en bins solo para materia prima', async () => {
    const browser = await chromium.launch({ executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH || undefined, args: ['--no-sandbox', '--disable-gpu'] });
    try {
        const context = await browser.newContext({ viewport: { width: 1280, height: 950 } });
        const identity = { nombre: 'Administración', rol: 'administrador', puede_administrar_camaras: true, puede_consultar_camaras: true, puede_configurar_camaras: true, puede_consultar_configuracion_camaras: true,
            puede_crear_camaras_productos: true, puede_crear_camaras_materia_prima: true, modulos_acceso: ['administracion.camaras'] };
        await context.addInitScript((user) => {
            localStorage.setItem('estiba_wms_office_token', 'fixture');
            localStorage.setItem('estiba_wms_office_identity', JSON.stringify(user));
        }, identity);
        const writes = [];
        await context.route('http://localhost/**', (route) => {
            const request = route.request();
            const path = new URL(request.url()).pathname;
            if (path === '/oficina/administracion/camaras') return route.fulfill({ body: html, contentType: 'text/html' });
            if (path.startsWith('/build/') || path.startsWith('/brand/')) {
                try { return route.fulfill({ body: readFileSync(resolve(root, `public${path}`)), contentType: ({ '.js': 'text/javascript', '.css': 'text/css', '.svg': 'image/svg+xml', '.woff2': 'font/woff2' })[extname(path)] || 'application/octet-stream' }); }
                catch { return route.fulfill({ status: 404 }); }
            }
            if (path === '/api/acceso-oficina') return route.fulfill({ json: { usuario: identity } });
            if (path === '/api/configuracion/camaras/siguiente-codigo') return route.fulfill({ json: { data: { codigo: 'CAM-09' } } });
            if (path === '/api/configuracion/camaras' && request.method() === 'POST') {
                writes.push(request.postDataJSON());
                return route.fulfill({ status: 201, json: { data: { id: 'nueva', codigo: 'CAM-09', nombre: 'MP norte', contenido: 'materia_prima', tipo: 'almacenaje', estado: 'activa',
                    sentido_numeracion_bandas: 'izquierda_a_derecha', dimensiones: { bandas: 2, posiciones_por_banda: 4, niveles: 1, altura_maxima_bins: 8 },
                    capacidad: { total: 8, activas: 8, fuera_servicio: 0, ocupadas: 0 }, posiciones: [] } } });
            }
            return route.fulfill({ json: { data: [] } });
        });
        const page = await context.newPage();
        const errors = [];
        page.on('pageerror', (error) => errors.push(error.message));
        await page.goto('http://localhost/oficina/administracion/camaras');
        const form = page.locator('#createCameraForm');
        await form.waitFor();
        const altura = form.locator('[name="altura_maxima_bins"]');
        await form.locator('[name="contenido"]').selectOption('productos');
        assert.equal(await altura.isVisible(), false, 'Producto terminado no usa altura en bins.');
        await form.locator('[name="contenido"]').selectOption('materia_prima');
        await altura.waitFor();
        await form.locator('[name="nombre"]').fill('MP norte');
        await form.locator('[name="tipo"]').selectOption('almacenaje');
        await form.locator('[name="bandas"]').fill('2');
        await form.locator('[name="posiciones_por_banda"]').fill('4');
        await form.locator('[name="niveles"]').fill('1');
        await altura.fill('8');
        await page.locator('#saveCameraButton').click();
        await page.waitForFunction(() => document.querySelector('#saveCameraButton')?.disabled === false);
        assert.equal(writes.length, 1);
        assert.equal(writes[0].contenido, 'materia_prima');
        assert.equal(writes[0].altura_maxima_bins, 8);
        assert.deepEqual(errors, []);
        await context.close();
    } finally { await browser.close(); }
});

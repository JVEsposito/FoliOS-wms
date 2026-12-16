import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { extname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import test from 'node:test';
import { chromium } from 'playwright';

const root = fileURLToPath(new URL('../../', import.meta.url));
const html = readFileSync(resolve(root, 'storage/app/ui/oficina/romana.html'), 'utf8');
const types = [{ codigo: 'bins', nombre: 'Bins plástico', contiene_fruta: true }, { codigo: 'esponjas', nombre: 'Esponja de bins', contiene_fruta: false }, { codigo: 'totes', nombre: 'Tote', contiene_fruta: true }];

test('Romana registra la devolución de un comprador de fruta comercial sin CSG', async () => {
    const browser = await chromium.launch({ executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH || undefined, args: ['--no-sandbox', '--disable-gpu'] });
    try {
        for (const width of [390, 1280]) {
            const context = await browser.newContext({ viewport: { width, height: 1000 }, timezoneId: 'America/Santiago' });
            const identity = { id: 1, nombre: 'Operador', rol: 'operador_romana', puede_consultar_romana: true, puede_operar_romana: true, modulos_acceso: ['materia-prima.romana'] };
            await context.addInitScript((user) => {
                localStorage.setItem('estiba_wms_office_token', 'fixture');
                localStorage.setItem('estiba_wms_office_identity', JSON.stringify(user));
            }, identity);
            const season = { id: 'temporada', nombre: 'Temporada 2026', codigo: 'TEMP-2627', activa: true };
            const client = { id: 'fuegos', nombre: '8 FUEGOS' };
            const buyer = { rut: '76123456-0', rut_formateado: '76.123.456-0', nombre: 'FRUTOS DEL VALLE SPA' };
            const writes = []; const errors = []; let reception = null;
            await context.route('http://localhost/**', async (route) => {
                const request = route.request(); const url = new URL(request.url()); const path = url.pathname;
                if (path === '/oficina/romana') return route.fulfill({ body: html, contentType: 'text/html' });
                if (path.startsWith('/build/') || path.startsWith('/brand/')) {
                    try { return route.fulfill({ body: readFileSync(resolve(root, `public${path}`)), contentType: ({ '.js': 'text/javascript', '.css': 'text/css', '.woff2': 'font/woff2', '.svg': 'image/svg+xml' })[extname(path)] || 'application/octet-stream' }); }
                    catch { return route.fulfill({ status: 404, body: '' }); }
                }
                if (path === '/api/acceso-oficina') return route.fulfill({ json: { usuario: identity } });
                if (path === '/api/oficina/contexto') return route.fulfill({ json: { data: { planta: 'Prueba', temporada: season } } });
                if (path === '/api/envases/catalogo') return route.fulfill({ json: { data: types } });
                if (path === '/api/romana/porteria/resumen') return route.fulfill({ json: { data: { pendientes: 0, recientes: [] } } });
                if (path === '/api/romana/catalogos') return route.fulfill({ json: { temporadas: [season], clientes: [client], especies: [{ id: 'especie', nombre: 'Cereza' }], tipos_envase: types,
                    tipos_servicio: [{ codigo: 'almacenaje', nombre: 'Almacenaje' }], tipos_recepcion: [{ codigo: 'fruta_con_envases', nombre: 'Fruta con envases' }, { codigo: 'solo_envases', nombre: 'Solo envases' }],
                    conceptos_envases: [{ codigo: 'compra', nombre: 'Compra de envases propios', concepto: 'compra', origen: null },
                        { codigo: 'devolucion', nombre: 'Devolución de envases de productor (CSG)', concepto: 'devolucion', origen: 'productor' },
                        { codigo: 'devolucion_comprador', nombre: 'Devolución de envases de comprador de fruta comercial (sin CSG)', concepto: 'devolucion', origen: 'comprador' }] } });
                if (path === '/api/envases/devoluciones/productores/fuegos') return route.fulfill({ json: { data: [] } });
                if (path === '/api/envases/devoluciones/compradores/fuegos') return route.fulfill({ json: { data: [buyer] } });
                if (path === '/api/envases/devoluciones/salida') {
                    return route.fulfill({ json: { data: { numero: 'DC-2612-0004', devoluciones: [], salidas: [{ origen: 'despacho_comercial', documento: 'DC-2612-0004 · guía SII 88123', fecha: '2026-12-13 12:00',
                        productor: null, destinatario: 'Frutos del Valle', envases: [{ tipo_envase: 'bins', propiedad: null, cantidad: 20 }],
                        aviso: 'Este despacho comercial no descontó envases de la cuenta del cliente: si la devolución los abona, el saldo del cliente sube.' }] } } });
                }
                if (request.method() === 'POST' && path === '/api/romana/recepciones') {
                    const data = request.postDataJSON(); writes.push(data);
                    reception = { ...data, id: 'recepcion', numero_recepcion: 'REC-2612-0090', temporada: season, cliente: client, estado: 'en_bascula_ingreso', estado_validacion_mp: 'pendiente', puede_editar: true, version: 1,
                        cantidad_envases_declarados: data.envases.reduce((sum, item) => sum + item.cantidad, 0),
                        envases: data.envases.map((item) => ({ tipo_envase: item.tipo_envase, cantidad_declarada: item.cantidad, cantidad_validada: null, propiedad: item.propiedad })),
                        devolucion: { productor: { id: null, codigo: 'RUT 76.123.456-0', nombre: buyer.nombre }, comprador: { rut: buyer.rut, nombre: buyer.nombre }, guia_salida: data.devolucion_guia_salida },
                        eventos: [], salida_envases: [], inspecciones_envases: [], ingreso_at: '2026-12-14T21:10:00Z', fecha_ingreso: '2026-12-14' };
                    return route.fulfill({ status: 201, json: { data: reception } });
                }
                if (path === '/api/romana/recepciones') return route.fulfill({ json: { data: reception ? [reception] : [], resumen: {}, meta: { pagina_actual: 1, ultima_pagina: 1, total: reception ? 1 : 0 } } });
                if (path === '/api/romana/recepciones/recepcion') return route.fulfill({ json: { data: reception } });
                return route.fulfill({ json: {} });
            });
            const page = await context.newPage(); page.on('pageerror', (error) => errors.push(error.message));
            await page.goto('http://localhost/oficina/romana');
            const field = (name) => page.locator(`#receptionForm [name="${name}"]`);
            await page.locator('#officeLoading').waitFor({ state: 'hidden' });
            await page.locator('#newReceptionButton').click();
            await field('tipo_recepcion').selectOption('solo_envases');
            await field('cliente_id').selectOption('fuegos');
            await field('concepto_envases').selectOption('devolucion_comprador');
            for (const [name, value] of Object.entries({ numero_guia_despacho: 'DEV-COM-77', patente_camion: 'KLRT22', rut_conductor: '12.345.678-5', nombre_conductor: 'Pedro Soto' })) await field(name).fill(value);
            await field('tipo_camion').selectOption('termo');

            assert.equal(await page.locator('#containerReturnFields').isVisible(), true);
            assert.match(await page.locator('#containerReturnFields legend').textContent(), /comprador sin CSG/);
            assert.equal(await field('devolucion_productor_csg_id').isVisible(), false, 'Un comprador no elige CSG.');
            assert.equal(await field('devolucion_comprador_rut').isVisible(), true);
            await page.waitForFunction(() => document.querySelectorAll('#containerReturnBuyers option').length === 1);

            await field('devolucion_guia_salida').fill('DC-2612-0004');
            await page.locator('#containerReturnLookup').click();
            await page.waitForFunction(() => document.querySelector('#receptionForm [name="cantidad_bins"]').value === '20');
            const exit = await page.locator('#containerReturnExit').textContent();
            assert.match(exit, /Despacho comercial DC-2612-0004 · guía SII 88123/);
            assert.match(exit, /no descontó envases de la cuenta del cliente/);
            assert.equal(await field('devolucion_comprador_nombre').inputValue(), 'Frutos del Valle', 'El destinatario del DC precarga la razón social.');

            // El RUT de un comprador conocido completa su razón social registrada.
            await field('devolucion_comprador_rut').fill('76.123.456-0');
            assert.equal(await field('devolucion_comprador_nombre').inputValue(), 'FRUTOS DEL VALLE SPA');
            await field('propiedad_bins').selectOption('cliente');
            await field('fecha_ingreso').fill('2026-12-14');
            await field('hora_ingreso').fill('18:10');
            assert.equal(await page.locator('#receptionDialog').evaluate((node) => node.scrollWidth <= node.clientWidth + 1), true);
            await page.locator('#saveReceptionButton').click();
            await page.waitForFunction(() => !document.getElementById('receptionDialog').open);
            assert.equal(writes[0].concepto_envases, 'devolucion');
            assert.equal(writes[0].devolucion_origen, 'comprador');
            assert.equal(writes[0].devolucion_comprador_rut, '76.123.456-0');
            assert.equal(writes[0].devolucion_comprador_nombre, 'FRUTOS DEL VALLE SPA');
            assert.equal(writes[0].devolucion_productor_csg_id, undefined);
            assert.equal(writes[0].devolucion_guia_salida, 'DC-2612-0004');
            assert.deepEqual(writes[0].envases, [{ tipo_envase: 'bins', cantidad: 20, propiedad: 'cliente' }]);
            await page.waitForFunction(() => document.getElementById('detailFacts').textContent.includes('DEVOLUCIÓN DE COMPRADOR'));
            assert.match(await page.locator('#detailFacts').textContent(), /FRUTOS DEL VALLE SPA · RUT 76\.123\.456-0 · devuelve guía DC-2612-0004/);

            // Editar la recepción vuelve a mostrar el concepto y los datos del comprador.
            await page.locator('#editReceptionButton').click();
            await page.waitForFunction(() => document.getElementById('receptionDialog').open);
            assert.equal(await field('concepto_envases').inputValue(), 'devolucion_comprador');
            assert.equal(await field('devolucion_comprador_rut').inputValue(), '76.123.456-0');
            assert.equal(await field('devolucion_comprador_nombre').inputValue(), 'FRUTOS DEL VALLE SPA');
            assert.equal(await field('devolucion_productor_csg_id').isVisible(), false);
            assert.deepEqual(errors, []);
            await context.close();
        }
    } finally { await browser.close(); }
});

import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { extname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import test from 'node:test';
import { chromium } from 'playwright';

const root = fileURLToPath(new URL('../../', import.meta.url));
const pdf = resolve(root, 'tests/Feature/Comex/fixtures/itinerarios/itinerario-prueba.pdf');

test('explica las salidas a un destino y revisa un PDF antes de publicarlo', async () => {
    const browser = await chromium.launch({ executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH || undefined, args: ['--no-sandbox'] });
    try {
        const context = await browser.newContext(); const searches = []; const writes = []; const errors = [];
        const identity = { nombre: 'Comercial de prueba', rol: 'despachador', puede_consultar_comercial_comex: true, modulos_acceso: ['comex.comercial'] };
        const cobertura = [{ clave: 'CNSHA', nombre: 'Shanghái', unlocode: 'CNSHA', salidas: 16, puertos_salida: { 'San Antonio': 16 }, navieras: ['Maersk', 'COSCO Shipping'], transito_min: 23, transito_max: 28, proxima: { nave: 'OOCL CHANCAY', puerto_salida: 'San Antonio', zarpe: '2026-11-30', llegada: '2026-12-23' } }];
        const salida = {
            nave: 'OOCL CHANCAY', viaje: '0002W', servicio: 'WSA3', navieras: ['COSCO Shipping'], puerto_salida: 'CLSAI', puerto_salida_nombre: 'San Antonio', zarpe: '2026-11-30', estado: 'programada',
            arribo_destino: { puerto: 'Shanghái', unlocode: 'CNSHA', llegada: '2026-12-23', transito_dias: 23 },
            ventanas: [{ tipo: 'extra_late', desde: '2026-11-28T15:01', hasta: '2026-11-29T15:00', estimada: false }],
            cortes: [{ alcance: 'China', at: '2026-11-28T21:00', nota: null, vencido: true }], notas: [],
            recepcion: { estado: 'extra_late', texto: 'Extra late abierto hasta el dom 29-nov 15:00.', estimada: false },
            fuentes: [{ id: 'f1', etiqueta: 'OPERADOR UNO itinerario (24-nov)' }],
            discrepancias: ['Arribo a Shanghái: 23-dic según OPERADOR UNO; 24-dic según OPERADOR DOS.'],
        };
        let fuente = {
            id: 'f9', estado: 'borrador', version: 2, etiqueta: 'OPERADOR UNO itinerario (24-nov)', archivo_nombre: 'cuadro.pdf', salidas: 1, errores: 1, avisos: 0, lectura: { error: null }, cambios: null,
            datos: { emisor: 'OPERADOR UNO', tipo: 'itinerario', version_documento: null, publicado_el: '2026-11-24', titulo: null, reglas: [], notas: [], salidas: [
                { nave: 'EVER LUCENT', viaje: null, servicio: 'WSA', navieras: ['Evergreen'], puerto_salida: 'CLVAP', zarpe: '2026-01-06', estado: 'programada', arribos: [{ puerto: 'Hong Kong', unlocode: 'HKHKG', llegada: '2027-02-01', transito_dias: 26 }], ventanas: [], cortes: [], notas: [] },
            ] },
            problemas: [{ nivel: 'error', salida: 0, campo: 'arribos', mensaje: 'Tránsito de 391 días a Hong Kong (zarpe 2026-01-06, arribo 2027-02-01): revisa el año.' }],
        };
        await context.addInitScript((u) => { localStorage.setItem('estiba_wms_office_token', 'test'); localStorage.setItem('estiba_wms_office_identity', JSON.stringify(u)); }, identity);
        await context.route('http://localhost/**', async (route) => {
            const req = route.request(); const url = new URL(req.url()); const path = url.pathname;
            if (path === '/oficina/comex/itinerarios') return route.fulfill({ contentType: 'text/html', body: readFileSync(resolve(root, 'storage/app/ui/oficina/itinerarios.html')) });
            if (path.startsWith('/build/') || path.startsWith('/brand/folios/')) {
                try { return route.fulfill({ body: readFileSync(resolve(root, `public${path}`)), contentType: ({ '.js': 'text/javascript', '.css': 'text/css', '.svg': 'image/svg+xml' })[extname(path)] || 'application/octet-stream' }); } catch { return route.fulfill({ status: 404, body: '' }); }
            }
            let json = {};
            if (path === '/api/acceso-oficina') json = { usuario: identity };
            if (path.endsWith('/contexto')) json = { permisos: { gestionar: true, aprobar: false }, data: {} };
            if (path.endsWith('/itinerarios/cobertura')) json = { data: cobertura };
            if (path.endsWith('/itinerarios/servicios')) json = { data: { consultado_at: '2026-11-29T09:41:00-03:00', servicios: [
                { servicio: 'Asia Express', navieras: ['ONE', 'HMM'], puertos_salida: ['CLSAI'], emisores: ['OPERADOR UNO'], ultima_publicacion: '2026-11-28', proximo_zarpe: '2026-12-02', cubre_hasta: '2026-12-09', salidas_futuras: 2,
                    estado_datos: 'por_vencer', estado_datos_texto: 'Cubre solo hasta el 09-dic (10 días). Pide el itinerario nuevo a OPERADOR UNO.',
                    puntualidad: { medidas: 4, a_tiempo: 3, atraso_promedio: 1.5, atraso_maximo: 4, canceladas: 1, ultimos_cambios: [{ nave: 'YM SUCCESS', viaje: '041W', zarpe_anunciado: '2026-11-20', zarpe_final: '2026-11-24', atraso: 4 }] } },
            ], planta: { sin_itinerario: [{ nave: 'NAVE FANTASMA', embarques: 2, clientes: 1, primera_fecha: '2026-12-06', ultima_fecha: '2026-12-06', puertos: ['CLVAP'], despachados: 0 }],
                confirmadas: [{ nave: 'YM SUCCESS', embarques: 1, clientes: 1, primera_fecha: '2026-12-03', ultima_fecha: '2026-12-03', puertos: ['CLSAI'], despachados: 0, zarpe: '2026-12-05', puerto_salida: 'CLSAI', servicio: 'Asia Express', viaje: '041W' }] } } };
            if (path.endsWith('/itinerarios/salidas')) {
                searches.push(Object.fromEntries(url.searchParams));
                json = { data: { destino: { nombre: 'Shanghái', unlocode: 'CNSHA' }, consultado_at: '2026-11-29T09:41:00-03:00', fuentes: [{ id: 'f1', etiqueta: 'OPERADOR UNO itinerario (24-nov)' }],
                    resumen: [{ tipo: 'clave', texto: '1 salida con arribo a Shanghái entre el 29-nov y el 19-dic.' }, { tipo: 'alerta', texto: 'OOCL CHANCAY todavía recibe carga, pero el corte documental «China» venció el sáb 28-nov 21:00.' }],
                    salidas: [salida], proyectadas: [{ servicio: 'Asia Express', navieras: ['ONE'], puerto_salida: 'CLSAI', puerto_salida_nombre: 'San Antonio', zarpe: '2026-12-16', llegada: '2027-01-13', transito_dias: 28, cadencia_dias: 7, base: 'Patrón semanal de 3 salidas publicadas; último zarpe publicado el 09-dic.', estimada: true }] } };
            }
            if (path.endsWith('/itinerarios/en-linea/nave') || path.endsWith('/itinerarios/en-linea/destino')) {
                writes.push({ path, method: 'POST', body: req.postDataJSON() });
                json = { data: { salidas: 1, publicada: true, fuente: null, fuentes_web: [], mensaje: '1 salida encontrada en línea y agregada a la base.' } };
            }
            if (path.endsWith('/itinerarios/fuentes/manual')) {
                writes.push({ path, method: 'POST', body: req.postDataJSON() });
                return route.fulfill({ status: 201, json: { data: { publicada: true, avisos: [], fuente: { ...fuente, id: 'f-manual', origen: 'sin_pdf', estado: 'publicada' } } } });
            }
            if (path.endsWith('/itinerarios/fuentes') && req.method() === 'GET') json = { data: { data: [fuente], current_page: 1, last_page: 1 } };
            if (path.endsWith('/itinerarios/fuentes') && req.method() === 'POST') { writes.push({ path, method: 'POST', archivo: req.postData()?.includes('cuadro.pdf') }); json = { data: fuente, existente: false }; return route.fulfill({ status: 201, json }); }
            if (path.endsWith('/itinerarios/fuentes/f9') && req.method() === 'PUT') {
                const body = req.postDataJSON(); writes.push({ path, method: 'PUT', body });
                fuente = { ...fuente, version: fuente.version + 1, errores: 0, problemas: [], datos: { ...fuente.datos, salidas: body.datos.salidas } };
                json = { data: fuente };
            }
            if (path.endsWith('/itinerarios/fuentes/f9/publicar')) { writes.push({ path, method: 'POST', body: req.postDataJSON() }); fuente = { ...fuente, estado: 'publicada', version: fuente.version + 1 }; json = { data: fuente }; }
            return route.fulfill({ json });
        });
        const page = await context.newPage(); page.on('pageerror', (e) => errors.push(e.message));
        await page.goto('http://localhost/oficina/comex/itinerarios');
        await page.getByRole('tab', { name: 'Destinos' }).click();
        await page.locator('#ciCobertura').getByText('OOCL CHANCAY').waitFor();
        await page.locator('#ciCobertura').getByRole('button', { name: 'Ver salidas' }).click();
        await page.locator('#ciResumen').getByText('1 salida con arribo a Shanghái').waitFor();
        assert.equal(searches[0].destino, 'CNSHA');
        assert.equal(searches[0]['puertos[]'], undefined, 'Por omisión busca desde todos los puertos.');
        assert.equal(await page.locator('#ciBuscar').isHidden(), false);
        await page.locator('#ciResultados').getByText('Extra late abierto hasta el dom 29-nov 15:00.').waitFor();
        await page.locator('#ciResultados').getByText('China: 28-11-2026 21:00 · vencido').waitFor();
        await page.locator('#ciResultados').getByText('1 diferencia entre fuentes').waitFor();
        // Con pocas salidas publicadas se ofrece buscarlas en línea o registrarlas a mano.
        await page.locator('#ciEnLinea [data-ci-en-linea-destino]').waitFor();
        assert.equal(await page.locator('#ciEnLinea [data-ci-manual]').count(), 1);
        await page.locator('#ciProyeccion').getByText('Zarpe estimado 16-12-2026').waitFor();
        await page.locator('#ciProyeccion').getByText('Patrón semanal de 3 salidas publicadas; último zarpe publicado el 09-dic.').waitFor();
        assert.equal(await page.locator('#ciTabServicios').textContent(), 'Servicios (2 por pedir)');

        await page.getByRole('tab', { name: 'Servicios' }).click();
        await page.locator('#ciServiciosAviso').getByText('1 servicio con datos por renovar. 1 nave de embarques sin itinerario publicado.').waitFor();
        await page.locator('#ciServiciosLista').getByText('75 % a tiempo').waitFor();
        await page.locator('#ciServiciosLista').getByText('YM SUCCESS 041W: 20-11-2026 → 24-11-2026 (+4 días)').waitFor();
        await page.locator('#ciServiciosLista').getByText('Pide el itinerario nuevo a OPERADOR UNO.', { exact: false }).waitFor();
        await page.locator('#ciPlanta').getByText('Ninguna fuente vigente trae esta nave.').waitFor();
        await page.locator('#ciPlanta [data-ci-nave-en-linea="NAVE FANTASMA"]').click();
        await page.locator('#ccMessage').getByText('NAVE FANTASMA: 1 salida encontrada en línea y agregada a la base.').waitFor();
        assert.deepEqual(writes.find((w) => w.path.endsWith('/en-linea/nave')).body, { nave: 'NAVE FANTASMA', fecha: '2026-12-06', puerto: 'CLVAP' });

        // Registro a mano guiado: formulario con la nave y el puerto ya puestos y destinos con fecha.
        await page.locator('#ciPlanta [data-ci-manual][data-nave="NAVE FANTASMA"]').click();
        const manual = page.locator('#ciManualDialog');
        await manual.waitFor();
        assert.equal(await manual.locator('[name="nave"]').inputValue(), 'NAVE FANTASMA');
        assert.equal(await manual.locator('[name="puerto_salida"]').inputValue(), 'CLVAP');
        assert.match(await page.locator('#ciManualReferencia').textContent(), /programado para el 06-12-2026/);
        await manual.locator('[name="zarpe"]').fill('2026-12-09');
        await manual.locator('[name="stacking_desde"]').fill('2026-12-05T08:00');
        await manual.locator('[name="stacking_hasta"]').fill('2026-12-08T14:00');
        await manual.locator('[data-destino-puerto]').fill('Shanghai');
        await manual.locator('[data-destino-llegada]').fill('2027-01-05');
        await manual.getByRole('button', { name: 'Agregar destino' }).click();
        await manual.locator('[data-destino-puerto]').nth(1).fill('NINGBO');
        await manual.locator('[data-destino-llegada]').nth(1).fill('2027-01-08');
        await manual.locator('[name="informado_por"]').fill('Naviera por correo');
        await manual.getByRole('button', { name: 'Guardar y publicar' }).click();
        await page.locator('#ccMessage').getByText('NAVE FANTASMA: registrada y publicada en la base.').waitFor();
        assert.deepEqual(writes.find((w) => w.path.endsWith('/fuentes/manual')).body, {
            informado_por: 'Naviera por correo', nave: 'NAVE FANTASMA', viaje: null, naviera: null, servicio: null, puerto_salida: 'CLVAP', zarpe: '2026-12-09',
            stacking_desde: '2026-12-05T08:00', stacking_hasta: '2026-12-08T14:00', corte_documental: null, nota: null,
            destinos: [{ puerto: 'Shanghai', llegada: '2027-01-05' }, { puerto: 'NINGBO', llegada: '2027-01-08' }],
        });
        await page.locator('#ciPlanta').getByText('Zarpe 05-12-2026 desde CLSAI · Asia Express').waitFor();

        await page.getByRole('tab', { name: 'Fuentes PDF' }).click();
        await page.locator('#ciUpload input[type=file]').setInputFiles({ name: 'cuadro.pdf', mimeType: 'application/pdf', buffer: readFileSync(pdf) });
        await page.locator('#ciUpload').getByRole('button', { name: 'Subir y leer' }).click();
        const dialog = page.locator('#ciFuente[open]');
        await dialog.getByText('Error · fila 1: Tránsito de 391 días').waitFor();
        await dialog.getByLabel('Zarpe fila 1').fill('2027-01-06');
        await dialog.getByRole('button', { name: 'Publicar' }).click();
        await page.waitForFunction(() => document.getElementById('ccMessage').textContent.startsWith('Fuente publicada'));
        const put = writes.find((w) => w.method === 'PUT');
        assert.equal(put.body.version, 2);
        assert.equal(put.body.datos.salidas[0].zarpe, '2027-01-06');
        assert.deepEqual(put.body.datos.salidas[0].arribos, [{ puerto: 'Hong Kong', unlocode: 'HKHKG', llegada: '2027-02-01', transito_dias: 26 }]);
        assert.deepEqual(writes.find((w) => w.path.endsWith('/publicar')).body, { version: 3 });
        assert.equal(writes.find((w) => 'archivo' in w).archivo, true);
        assert.deepEqual(errors, []);
        await context.close();
    } finally { await browser.close(); }
});

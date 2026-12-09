import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { extname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import test from 'node:test';
import { chromium } from 'playwright';

const root = fileURLToPath(new URL('../../', import.meta.url));
const html = readFileSync(resolve(root, 'storage/app/ui/oficina/recepciones-csg.html'), 'utf8');
const entry = '/oficina/materia-prima/recepciones-csg';
const api = '/api/materia-prima/recepciones-csg';
const mime = { '.js': 'text/javascript', '.css': 'text/css', '.svg': 'image/svg+xml', '.woff2': 'font/woff2' };

for (const width of [1280, 390]) test(`Informe global e individual: consulta, paginación y PDF en ${width}px`, async (t) => {
    const browser = await chromium.launch({ executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH || undefined,
        args: ['--no-sandbox', '--disable-gpu'] });
    t.after(() => browser.close());
    const context = await browser.newContext({ viewport: { width, height: 1100 } });
    const identity = { nombre: 'Supervisión', rol: 'supervisor_frio', puede_consultar_materia_prima: true, modulos_acceso: ['materia-prima.digitacion'] };
    await context.addInitScript((user) => {
        localStorage.setItem('estiba_wms_office_token', 'test-token');
        localStorage.setItem('estiba_wms_office_identity', JSON.stringify(user));
    }, identity);
    const requests = [], errors = [];
    let failPdf = true;
    const period = { desde: '2026-12-08', hasta: '2026-12-08', zona_horaria: 'America/Santiago',
        inicio_at: '2026-12-08T10:00:00Z', fin_exclusivo_at: '2026-12-09T10:00:00Z' };
    const season = { codigo: 'TEMP-2627', nombre: 'Temporada' };
    const client = { id: 'cliente-1', codigo: 'DS', nombre: 'DISFRUTA <b>Cliente</b>' };
    const global = {
        alcance: 'global', planta: 'Agro Rosario', temporada: season, periodo: period, generado_at: '2026-12-09T05:00:00Z',
        totales: { kilos_netos: 198942, recepciones: 51, clientes: 2 },
        resumen: [{ codigo: 'DS', cliente: client.nombre, recepciones: 20, kilos: 51918.2, participacion: 26.1 },
            { codigo: 'OT', cliente: 'Otros clientes', recepciones: 31, kilos: 147023.8, participacion: 73.9 }],
        detalle: [{ fecha: '2026-12-08 20:10', recepcion: 'REC-001', guia: '13671 · 13672', cliente: client.nombre, kilos: 1500.125 }],
        paginacion: { pagina: 1, paginas: 2, total: 51 },
    };
    const individual = {
        cliente: client, temporada: season, periodo: period,
        totales: { kilos_netos: 1500.125, kilos_con_csg: 1000, recepciones: 1, csg: 1, kilos_pendientes: 500.125, kilos_excedentes: 0 },
        resumen: [{ csg: '001234', productor: 'Productor', lotes: 1, kilos: 1000 }], grafico: [{ csg: '001234', kilos: 1000 }],
        detalle: [{ fecha: '2026-12-08 20:10', recepcion: 'REC-001', guia: '13671', lote: 'LOTE-1', csg: '001234', rotulo_csg: '001234', variedad: 'SANTINA', kilos: 1000 }],
        paginacion: { pagina: 1, paginas: 1, total: 1 },
    };
    await context.route('http://localhost/**', (route) => {
        const request = route.request(), url = new URL(request.url()), path = url.pathname;
        if (path === entry) return route.fulfill({ body: html, contentType: 'text/html' });
        if (path.startsWith('/build/') || path.startsWith('/brand/')) {
            try { return route.fulfill({ body: readFileSync(resolve(root, `public${path}`)), contentType: mime[extname(path)] }); }
            catch { return route.fulfill({ status: 404 }); }
        }
        if (path === '/api/acceso-oficina') return route.fulfill({ json: { usuario: identity } });
        if (path === `${api}/opciones`) return route.fulfill({ json: { data: { temporada: season, hoy: '2026-12-09', hoy_global: '2026-12-08', clientes: [client] } } });
        if (path.startsWith(api)) {
            requests.push(url);
            assert.equal(request.method(), 'GET');
            assert.equal(request.headers().authorization, 'Bearer test-token');
            if (path.endsWith('/pdf')) {
                if (failPdf) { failPdf = false; return route.fulfill({ status: 503, json: { message: 'Reintenta la descarga.' } }); }
                return route.fulfill({ body: '%PDF-1.4\nfixture', contentType: 'application/pdf',
                    headers: { 'Content-Disposition': 'attachment; filename="recepciones-global-2026-12-08.pdf"' } });
            }
            if (path.endsWith('/global')) {
                const report = structuredClone(global);
                if (url.searchParams.get('page') === '2') {
                    report.paginacion.pagina = 2;
                    report.detalle[0].recepcion = 'REC-051';
                }
                return route.fulfill({ json: { data: report } });
            }
            return route.fulfill({ json: { data: individual } });
        }
        return route.fulfill({ json: {} });
    });
    const page = await context.newPage();
    page.on('pageerror', (error) => errors.push(error.message));
    await page.goto(`http://localhost${entry}`);
    const selector = page.locator('[name="cliente"]');
    await selector.getByRole('option', { name: 'Global diario — Todos los clientes' }).waitFor({ state: 'attached' });
    assert.equal(await selector.inputValue(), 'global');
    assert.equal(await page.locator('[name="desde"]').inputValue(), '2026-12-08');
    await page.getByRole('button', { name: 'Consultar', exact: true }).click();
    await page.getByRole('heading', { name: 'Resumen por cliente', exact: true }).waitFor();
    assert.match(await page.locator('#receptionCsgTotals').innerText(), /198\.942/);
    assert.match(await page.locator('#receptionCsgGenerated').innerText(), /America\/Santiago/);
    assert.match(await page.locator('#receptionCsgSummary').innerText(), /DISFRUTA <b>Cliente<\/b>/);
    assert.equal(await page.locator('#receptionCsgSummary b').count(), 0);
    await page.getByRole('button', { name: 'Siguiente', exact: true }).click();
    await page.locator('#receptionCsgDetail').getByText('REC-051', { exact: true }).waitFor();
    await page.getByRole('button', { name: 'Descargar PDF' }).click();
    await page.getByRole('alert').getByText('Reintenta la descarga.').waitFor();
    const downloaded = page.waitForEvent('download');
    await page.getByRole('button', { name: 'Descargar PDF' }).click();
    assert.equal((await downloaded).suggestedFilename(), 'recepciones-global-2026-12-08.pdf');
    const pdf = requests.filter((url) => url.pathname.endsWith('/pdf')).at(-1);
    assert.equal(pdf.searchParams.get('desde'), '2026-12-08');
    assert.equal(pdf.searchParams.has('page'), false, 'El PDF descarga el período completo.');

    await selector.selectOption('cliente-1');
    assert.equal(await page.locator('[name="desde"]').inputValue(), '2026-12-09');
    assert.equal(await page.locator('#receptionCsgDownload').isEnabled(), false);
    await page.getByRole('button', { name: 'Consultar', exact: true }).click();
    await page.getByRole('heading', { name: 'Resumen por CSG', exact: true }).waitFor();
    assert.match(await page.locator('#receptionCsgDetail').innerText(), /LOTE-1/);
    assert.equal(await page.locator('#receptionCsgDetailHead th').count(), 7);
    assert.match(await page.locator('#receptionCsgBalance').innerText(), /500,125/);
    assert.equal(await page.locator('#receptionCsgGenerated').isVisible(), false);
    assert.equal(requests.at(-1).pathname, `${api}/cliente-1`);
    await page.locator('[name="desde"]').fill('2026-12-01');
    await selector.selectOption('global');
    assert.equal(await page.locator('[name="desde"]').inputValue(), '2026-12-01', 'No reemplaza una fecha elegida manualmente.');
    assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth), true);
    assert.deepEqual(errors, []);
});

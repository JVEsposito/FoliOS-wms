import assert from 'node:assert/strict';
import test from 'node:test';
import { createReceptionCaptureCatalog } from '../../resources/js/shared/reception-capture-catalog.js';

test('recepción consulta cliente y CSG sin descargar el catálogo completo y reutiliza productos', async () => {
    const urls = [];
    const catalog = createReceptionCaptureCatalog(async (url) => {
        urls.push(new URL(url, 'http://localhost'));
        return { origenes: [{ id: 'csg' }], articulos: [{ id: 'nuevo' }] };
    });
    assert.deepEqual(urls, []);
    await catalog.loadClient('cliente');
    assert.deepEqual(catalog.articles('csg'), []);
    await Promise.all([catalog.loadOrigin('csg'), catalog.loadOrigin('csg')]);
    await catalog.loadOrigin('csg');
    assert.equal(urls.length, 2);
    assert(urls.every((url) => url.searchParams.get('formato') === 'captura-v1'));
    assert.equal(urls[1].searchParams.get('origen_validacion_id'), 'csg');
    assert.deepEqual(catalog.articles('csg'), [{ id: 'nuevo' }]);
    assert.equal(await catalog.loadOrigin('ajeno'), false);
});

test('una respuesta atrasada de otro cliente o sesión no repone sus CSG ni sus productos', async () => {
    const waiting = [];
    const catalog = createReceptionCaptureCatalog(() => new Promise((resolve) => waiting.push(resolve)));
    const oldClient = catalog.loadClient('anterior');
    const newClient = catalog.loadClient('actual');
    waiting[1]({ origenes: [{ id: 'actual' }] });
    await newClient;
    waiting[0]({ origenes: [{ id: 'anterior' }] });
    assert.equal(await oldClient, false);
    assert.deepEqual(catalog.origins(), [{ id: 'actual' }]);
    const oldProducts = catalog.loadOrigin('actual');
    catalog.reset();
    waiting[2]({ articulos: [{ id: 'anterior' }] });
    assert.equal(await oldProducts, false);
    assert.deepEqual(catalog.origins(), []);
    assert.deepEqual(catalog.articles('actual'), []);
});

test('un error de productos permite reintentar el CSG y distingue un catálogo vacío', async () => {
    let fail = true;
    const catalog = createReceptionCaptureCatalog(async (url) => {
        if (!url.includes('origen_validacion_id')) return { origenes: [{ id: 'csg' }] };
        if (fail) { fail = false; throw new Error('No hay conexión'); }
        return { articulos: [] };
    });
    await catalog.loadClient('cliente');
    await assert.rejects(catalog.loadOrigin('csg'), /conexión/);
    assert.equal(catalog.loaded('csg'), false);
    await catalog.loadOrigin('csg');
    assert.equal(catalog.loaded('csg'), true);
    assert.deepEqual(catalog.articles('csg'), []);
});

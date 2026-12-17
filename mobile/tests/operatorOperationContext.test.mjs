import { fieldUiMock } from './helpers/fieldUiMock.mjs';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import vm from 'node:vm';
import ts from 'typescript';

import { operatorTaskPurpose } from '../src/domain/operatorTaskPurpose.ts';
import { isFinishedLoad, operatorLoadCounts, operatorLoadDate, operatorLoadLabel, operatorLoadPalletProgress } from '../src/domain/operatorLoads.ts';

test('usa el instructivo del pallet sin renombrar otras cargas ni cambiar el contexto', () => {
  const carga_actual = { codigo: 'CAR-000265', numero_externo: ' LCC941- 27 ' };
  const task = {
    folio: { carga_actual },
    plan: { tipo: 'concentracion_carga', titulo: 'Concentrar CAR-000265', motivo: 'CAR-0002650 y CAR-000034' },
    maniobra: { titulo: 'Preparar CAR-000265' },
    contexto: { acopio_carga: { carga_codigo: 'CAR-000265' } },
  };
  const purpose = operatorTaskPurpose(task);
  assert.equal(purpose.palletLoad, 'LCC941- 27');
  assert.equal(purpose.goal, 'Concentrar LCC941- 27');
  assert.equal(purpose.heading, 'Preparar LCC941- 27');
  assert.equal(purpose.step, 'Entregar directamente al acopio de LCC941- 27');
  assert.equal(purpose.reason, 'CAR-0002650 y CAR-000034');
  assert.equal(task.contexto.acopio_carga.carga_codigo, 'CAR-000265');
  carga_actual.numero_externo = ' ';
  assert.equal(operatorTaskPurpose(task).palletLoad, 'CAR-000265');
});

test('una carga con dos instructivos solo atribuye al pallet el que le corresponde', () => {
  const load = { codigo: 'CAR-000265', embarque: { numeros_externos: ['LCC940', 'LCC941'] },
    folios: [{ id: 'segundo', instructivo: { numero_externo: 'LCC941' } }] };
  assert.equal(operatorLoadLabel(load), 'LCC940 / LCC941');
  assert.equal(operatorLoadLabel(load, 'segundo'), 'LCC941');
  assert.equal(operatorLoadLabel(load, 'sin-instructivo'), 'CAR-000265');
  assert.equal(operatorLoadLabel({ ...load, embarque: null, numero_orden_externa: 'OE-9' }), 'OE-9');
});

test('el retiro de un bloqueador explica el despacho principal y los otros objetivos', () => {
  const context = operatorTaskPurpose({
    plan: { id: 'secondary', tipo: 'reordenamiento_camara', titulo: 'Ordenar cámara' },
    tipo_movimiento: 'retiro', tipo_paso_maniobra: 'extraccion_temporal',
    maniobra: { objetivos: [
      { id: 'secondary', tipo: 'reordenamiento_camara', titulo: 'Ordenar cámara', es_principal: false },
      { id: 'main', tipo: 'despacho_directo', titulo: 'Despacho CAR-42 → Andén 2', motivo: 'Camión confirmado en andén.', es_principal: true },
    ] },
  });
  assert.equal(context.label, 'Despacho de carga');
  assert.match(context.goal, /CAR-42/);
  assert.match(context.step, /temporal.*despejar/);
  assert.equal(context.reason, 'Camión confirmado en andén.');
  assert.deepEqual(context.otherGoals, ['Ordenar cámara']);
});

test('distingue preparación de carga, separación de retenido e inspección aun sin maniobra', () => {
  const labels = ['concentracion_carga', 'segregacion_retenido', 'preparacion_inspeccion'].map((tipo) => operatorTaskPurpose({
    plan: { id: tipo, tipo, titulo: 'Objetivo conocido', motivo: 'Motivo de la operación' },
    maniobra: null, tipo_movimiento: 'traslado_entre_camaras',
  }));
  assert.equal(new Set(labels.map((context) => context.label)).size, 3);
  assert.match(labels[0].label, /carga/);
  assert.match(labels[1].label, /retenido/);
  assert.match(labels[2].label, /SAG \/ USDA/);
  assert.ok(labels.every((context) => context.goal === 'Objetivo conocido' && context.reason === 'Motivo de la operación'));
});

test('una carga cerrada conserva el conteo despachado sin convertirlo en pendiente o en andén', () => {
  const load = { estado: 'cerrada', total_folios: 2, folios: [{ estado_carga: 'despachado' }, { estado_carga: 'despachado' }] };
  assert.equal(isFinishedLoad(load), true);
  assert.equal(isFinishedLoad({ ...load, estado: 'separacion_completa' }), false);
  assert.equal(isFinishedLoad({ ...load, estado: 'despachada' }), true);
  assert.deepEqual(operatorLoadCounts(load), { total: 2, dock: 0, shipped: 2, pending: 0 });
  assert.match(operatorLoadDate('2026-10-21T05:30:00Z', 'America/Santiago'), /2:30|02:30/);
});

test('la tarea de reingreso explica que el pallet vuelve desde el andén', () => {
  const context = operatorTaskPurpose({
    plan: { id: 'r1', tipo: 'almacenamiento_pallet', titulo: 'Reingreso a cámara · FOLIO-1', motivo: 'Carga cancelada: cliente anuló' },
    maniobra: null, tipo_movimiento: 'ubicacion_inicial',
    contexto: { origen_logico: 'reingreso_despacho', anden: 'AND-02' },
  });
  assert.equal(context.label, 'Reingreso a cámara');
  assert.equal(context.step, 'Reingreso a cámara desde el andén AND-02');
  assert.equal(context.reason, 'Carga cancelada: cliente anuló');
});

test('un pallet cargado en el camión sigue contando en andén y deja de estar pendiente', () => {
  const load = { estado: 'despachada', total_folios: 3, folios: [{ estado_carga: 'cargado' }, { estado_carga: 'en_anden' }, { estado_carga: 'pendiente' }] };
  assert.equal(isFinishedLoad(load), false);
  assert.deepEqual(operatorLoadCounts(load), { total: 3, dock: 2, shipped: 0, pending: 1 });
});

test('el tablero de carga separa pallets cargados y en andén y enmarca el folio exacto', () => {
  const load = { total_folios: 5, progreso: { total: 5, concentrados: 5 }, folios: [
    { id: 'pendiente', estado_carga: 'pendiente' }, { id: 'p1', estado_carga: 'en_anden' },
    { id: 'arriba', estado_carga: 'cargado' }, { id: 'p2', estado_carga: 'en_anden' },
    { id: 'salió', estado_carga: 'despachado' },
  ] };
  assert.deepEqual(operatorLoadPalletProgress(load, 'carguio', 'p2'), { total: 5, done: 2, dock: 2, selected: 3 });
  assert.equal(operatorLoadPalletProgress(load, 'carguio', 'otra-carga').selected, -1);
  // Las versiones anteriores de Oficina solo entregan la cifra global.
  assert.deepEqual(operatorLoadPalletProgress(load, 'separacion', 'p2'), { total: 5, done: 5, dock: 0, selected: -1 });
  load.progreso = { total: 5, concentrados: 4, folios_concentrados: ['p1', 'p2', 'arriba', 'salió'] };
  assert.deepEqual(operatorLoadPalletProgress(load, 'separacion', 'pendiente'), { total: 5, done: 4, dock: 0, selected: 4 });
});

test('la consulta de cargas usa GET condicional y separa la caché entre usuarios', async () => {
  const calls = [];
  const feed = { data: [], meta: { turno: { nombre: '22:00–06:00' } } };
  const responses = [new Response(JSON.stringify(feed), { headers: { ETag: 'first' } }), new Response(null, { status: 304 }), new Response(JSON.stringify(feed), { headers: { ETag: 'second' } })];
  const source = readFileSync(new URL('../src/services/operationalTasksApi.ts', import.meta.url), 'utf8');
  const code = ts.transpileModule(source, { compilerOptions: { module: ts.ModuleKind.CommonJS, target: ts.ScriptTarget.ES2022 } }).outputText;
  const module = { exports: {} };
  vm.runInNewContext(code, { module, exports: module.exports, Headers, URLSearchParams,
    require: (id) => {
      const fieldMock = fieldUiMock(id); if (fieldMock) return fieldMock;
      if (id === './apiError') return { ApiError: class extends Error {} };
      if (id === './httpClient') return { fetchWithTimeout: async (url, init) => { calls.push({ url, init }); return responses.shift(); } };
      if (id.endsWith('/physicalFrontierRecovery')) return { resourceFrontier: (snapshot) => snapshot };
      throw new Error(`Import inesperado ${id}`);
    },
  });
  const api = new module.exports.OperationalTasksApi('https://wms.example');
  assert.equal((await api.loadStatus('operator-a')).meta.turno.nombre, '22:00–06:00');
  assert.equal(await api.loadStatus('operator-a', true), null);
  await api.loadStatus('operator-b', true);
  assert.ok(calls.every(({ url, init }) => url.endsWith('/api/cargas/operacion-turno') && !init.body && (!init.method || init.method === 'GET')));
  assert.equal(calls[1].init.headers.get('If-None-Match'), 'first');
  assert.equal(calls[2].init.headers.get('If-None-Match'), null);
});

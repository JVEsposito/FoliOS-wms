import assert from 'node:assert/strict';
import test from 'node:test';
import { columnLabel, lotStatus, needsCoverConfirmation, placementRequest, sortLotsForWork, suggestionSummary } from '../src/domain/camarasMp.ts';

const lot = (overrides) => ({ id: 'a', numero_lote: 'L-A', version: 1, cliente: { id: 'x', nombre: 'Cliente X' }, saldo: 20, ubicados: 20,
  sin_ubicar: 0, visible: true, tapado_por: [], ...overrides });

test('etiqueta de columna con banda y posición de dos dígitos', () => {
  assert.equal(columnLabel(1, 4), 'B01-P04');
  assert.equal(columnLabel(12, 10), 'B12-P10');
});

test('estado del lote: sin ubicar manda sobre tapado y visible', () => {
  assert.deepEqual(lotStatus(lot({ sin_ubicar: 6, ubicados: 14 })), { tone: 'warning', text: '6 bins sin ubicar' });
  assert.deepEqual(lotStatus(lot({ visible: false, tapado_por: ['L-C', 'L-D'] })), { tone: 'warning', text: 'Tapado por L-C, L-D' });
  assert.deepEqual(lotStatus(lot()), { tone: 'ok', text: 'Visible' });
});

test('los lotes con bins sin ubicar van primero, luego los tapados y al final los visibles', () => {
  const ordered = sortLotsForWork([lot({ id: 'v', numero_lote: 'L-V' }), lot({ id: 't', numero_lote: 'L-T', visible: false, tapado_por: ['L-V'] }),
    lot({ id: 's', numero_lote: 'L-S', sin_ubicar: 8, ubicados: 0, visible: false })]);
  assert.deepEqual(ordered.map((l) => l.id), ['s', 't', 'v']);
});

test('resumen de la sugerencia: bins, columnas, faltantes y aviso de tapado', () => {
  const summary = suggestionSummary({ columnas: [{ posicion_id: 'p14', banda: 1, posicion: 4, bins: 8 }, { posicion_id: 'p21', banda: 2, posicion: 1, bins: 2 }],
    completa: false, sin_ubicar: 12, tapa: [{ numero_lote: 'L-A', cliente: 'Cliente X', mismo_cliente: false }, { numero_lote: 'L-B', cliente: 'Cliente Y', mismo_cliente: true }],
    exige_confirmacion: true });
  assert.equal(summary.bins, 10);
  assert.deepEqual(summary.lines, ['B01-P04 · 8 bins', 'B02-P01 · 2 bins']);
  assert.equal(summary.missing, 2);
  assert.equal(summary.cover, 'Tapa L-A (Cliente X) · L-B (Cliente Y)');
  assert.equal(summary.mustConfirm, true);
});

test('el pedido reutiliza el identificador y solo envía columnas y bins', () => {
  const suggestion = { columnas: [{ posicion_id: 'p14', banda: 1, posicion: 4, bins: 8 }], completa: true, sin_ubicar: 8, tapa: [], exige_confirmacion: false };
  assert.deepEqual(placementRequest(suggestion, 'op-1', false), { operacion_id: 'op-1', columnas: [{ posicion_id: 'p14', bins: 8 }], confirmar_tapado: false });
  assert.equal(placementRequest(suggestion, 'op-1', true).confirmar_tapado, true);
});

test('solo un 409 de tapado pide confirmación', () => {
  assert.equal(needsCoverConfirmation({ status: 409, message: 'Esta ubicación tapa L-A (Cliente X). Confirma para continuar.' }), true);
  assert.equal(needsCoverConfirmation({ status: 409, message: 'El identificador de operación ya fue utilizado con datos diferentes.' }), false);
  assert.equal(needsCoverConfirmation({ status: 422, message: 'Confirma para continuar.' }), false);
});

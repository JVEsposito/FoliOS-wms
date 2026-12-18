import assert from 'node:assert/strict';
import test from 'node:test';
import {
  buildPrintRequest, correctedKeys, draftLines, ipPrintProfiles, isVersionConflict, needsReprintReason, printFingerprint, totalLabels, validLines,
} from '../src/domain/etiquetasCaja.ts';

const campos = (extra = {}) => ({ csg: '116078', calibre: 'XLD', ggn: '4052852763714', codigo: '700006795', ...extra });
const draft = {
  folio: { id: 'f1', numero_folio: '700006795', cantidad_cajas: 100, cliente: 'LA AGUADA' }, version: 'v1',
  plantilla: { id: 'pl1', codigo: 'CAJA', nombre: 'Caja', diseno: 'caja_exportacion' }, campos: [],
  lineas: [{ indice: 0, cantidad: 60, campos: campos() }, { indice: 1, cantidad: 40, campos: campos({ csg: '105411', calibre: 'XL' }) }],
};

test('las líneas del borrador parten incluidas, con las cajas como cantidad y sin correcciones', () => {
  const lines = draftLines(draft);
  assert.deepEqual(lines.map((l) => [l.indice, l.cantidad, l.incluir]), [[0, 60, true], [1, 40, true]]);
  assert.deepEqual(correctedKeys(lines[0]), []);
  assert.equal(totalLabels(lines), 100);
});

test('cambiar de plantilla conserva lo corregido y la cantidad elegida', () => {
  const previous = draftLines(draft);
  previous[0].campos.ggn = '1111111111111';
  previous[0].cantidad = 3;
  previous[1].incluir = false;
  const next = draftLines({ ...draft, lineas: draft.lineas.map((l) => ({ ...l, campos: { ...l.campos, cse: '118414' } })) }, previous);
  assert.equal(next[0].campos.ggn, '1111111111111');
  assert.equal(next[0].campos.cse, '118414');
  assert.equal(next[0].cantidad, 3);
  assert.equal(next[1].incluir, false);
  assert.deepEqual(correctedKeys(next[0]), ['ggn']);
});

test('el pedido solo lleva las líneas incluidas, con los campos recortados', () => {
  const lines = draftLines(draft);
  lines[0].campos.calibre = ' XL ';
  lines[1].incluir = false;
  const request = buildPrintRequest(draft, lines, { profileId: 'z1', operationId: 'op1', reason: '  ', saveDefaults: false });
  assert.deepEqual(request, {
    operacion_id: 'op1', folio_id: 'f1', version: 'v1', plantilla_id: 'pl1', perfil_id: 'z1', motivo_reimpresion: null,
    guardar_valores_plantilla: false, etiquetas: [{ indice: 0, cantidad: 60, campos: { ...campos(), calibre: 'XL' } }],
  });
  assert.equal(totalLabels(lines), 60);
});

test('la huella ignora el identificador: un reintento idéntico reutiliza el UUID', () => {
  const lines = draftLines(draft);
  const a = buildPrintRequest(draft, lines, { profileId: 'z1', operationId: 'op1', reason: '', saveDefaults: false });
  const b = buildPrintRequest(draft, lines, { profileId: 'z1', operationId: 'op2', reason: '', saveDefaults: false });
  assert.equal(printFingerprint(a), printFingerprint(b));
  lines[0].cantidad = 5;
  assert.notEqual(printFingerprint(buildPrintRequest(draft, lines, { profileId: 'z1', operationId: 'op1', reason: '', saveDefaults: false })), printFingerprint(a));
});

test('cantidades válidas de 1 a 500 por línea y hasta 1.000 por trabajo', () => {
  const lines = draftLines(draft);
  assert.equal(validLines(lines), true);
  lines[0].cantidad = 0;
  assert.equal(validLines(lines), false);
  lines[0].cantidad = 500;
  lines[1].cantidad = 500;
  assert.equal(validLines(lines), true);
  lines[1].cantidad = 501;
  assert.equal(validLines(lines), false);
  lines[0].incluir = false;
  lines[1].incluir = false;
  assert.equal(validLines(lines), false, 'Sin líneas incluidas no hay nada que imprimir.');
});

test('reconoce el pedido de motivo y el folio cambiado', () => {
  assert.equal(needsReprintReason({ status: 422, message: 'Estas líneas ya se imprimieron con esta plantilla: indica el motivo de la reimpresión.' }), true);
  assert.equal(needsReprintReason({ status: 422, message: 'Falta este dato.' }), false);
  assert.equal(isVersionConflict({ status: 409, message: 'El folio cambió desde que lo abriste (reembalaje o corrección). Actualiza las etiquetas.' }), true);
  assert.equal(isVersionConflict({ status: 409, message: 'Esta operación ya se usó con otras etiquetas.' }), false);
});

test('la impresión IP solo ofrece perfiles ZPL (Zebra o Bixolon en emulación)', () => {
  const perfiles = [{ id: 'z', lenguaje: 'zpl' }, { id: 'b', lenguaje: 'bpl-z' }, { id: 'p', lenguaje: 'pdf' }, { id: 'n', lenguaje: 'nlbl' }];
  assert.deepEqual(ipPrintProfiles(perfiles).map((p) => p.id), ['z', 'b']);
});

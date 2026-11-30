import assert from 'node:assert/strict';
import test from 'node:test';

import {
    buildDispatchBoard, freshness, matchVessel, paginate, receptionLight, shipmentAlerts,
    shortDate, upcomingSailings, vesselKey, weekDays,
} from '../../resources/js/shared/dispatch-board.js';

const vessel = (extra = {}) => ({
    nave: 'MSC ANNA', viaje: 'NX548', zarpe: '2026-12-06', puerto_salida: 'CLSAI',
    ventanas: [
        { tipo: 'stacking', desde: '2026-12-01T08:00', hasta: '2026-12-03T18:00' },
        { tipo: 'late', desde: '2026-12-03T18:00', hasta: '2026-12-04T12:00' },
    ],
    cortes: [], discrepancias: [], recepcion: { estado: 'stacking' },
    ...extra,
});
const shipment = (extra = {}) => ({
    id: 'e1', codigo: 'EMB-1', fecha: '2026-12-02', hora: '10:00', modalidad: 'maritimo', cliente: 'Cliente A', nave: 'MSC Anna', carga: null,
    ...extra,
});

test('normaliza nombres de nave igual que el servidor', () => {
    assert.equal(vesselKey('M/V Ñandú  Express'), 'MVNANDUEXPRESS');
    assert.equal(vesselKey(null), '');
});

test('arma la semana desde el lunes y nombra los días en corto', () => {
    assert.deepEqual(weekDays('2026-12-03'), ['2026-11-30', '2026-12-01', '2026-12-02', '2026-12-03', '2026-12-04', '2026-12-05', '2026-12-06']);
    assert.equal(shortDate('2026-11-25'), 'mié 25-nov');
});

test('relaciona el embarque con la nave por nombre y zarpe cercano', () => {
    const early = vessel({ zarpe: '2026-11-20' });
    const right = vessel();
    const later = vessel({ zarpe: '2026-12-20' });
    assert.equal(matchVessel(shipment(), [later, early, right]), right);
    assert.equal(matchVessel(shipment({ nave: 'OTRA NAVE' }), [right]), null);
    assert.equal(matchVessel(shipment({ modalidad: 'aereo' }), [right]), null);
});

test('avisa cuando el embarque llega después del stacking, de la recepción o del zarpe', () => {
    const now = '2026-12-01T09:00';
    assert.deepEqual(shipmentAlerts(shipment(), vessel(), now), []);
    assert.equal(shipmentAlerts(shipment({ fecha: '2026-12-04', hora: '08:00' }), vessel(), now)[0].codigo, 'requiere_late');
    assert.match(shipmentAlerts(shipment({ fecha: '2026-12-04', hora: '08:00' }), vessel(), now)[0].texto, /late arrival/);
    assert.equal(shipmentAlerts(shipment({ fecha: '2026-12-05', hora: '08:00' }), vessel(), now)[0].codigo, 'fuera_recepcion');
    assert.equal(shipmentAlerts(shipment({ fecha: '2026-12-07' }), vessel(), now)[0].codigo, 'despues_zarpe');
});

test('avisa cortes documentales cercanos o vencidos solo con la carga abierta', () => {
    const cut = vessel({ cortes: [{ alcance: 'VGM', at: '2026-12-02T08:00' }] });
    assert.equal(shipmentAlerts(shipment(), cut, '2026-12-01T09:00')[0].codigo, 'corte_cercano');
    assert.equal(shipmentAlerts(shipment(), cut, '2026-12-02T09:00')[0].codigo, 'corte_vencido');
    assert.equal(shipmentAlerts(shipment(), cut, '2026-11-28T09:00').length, 0);
    assert.deepEqual(shipmentAlerts(shipment({ carga: { id: 'c', estado: 'cerrada' } }), cut, '2026-12-02T09:00'), []);
});

test('señala itinerarios en discusión y naves sin itinerario', () => {
    const disputed = vessel({ discrepancias: ['Zarpe: 2026-12-06 según A; 2026-12-07 según B.'] });
    assert.equal(shipmentAlerts(shipment(), disputed, '2026-12-01T09:00')[0].codigo, 'itinerario_en_discusion');
    assert.equal(shipmentAlerts(shipment(), null, '2026-12-01T09:00')[0].codigo, 'sin_itinerario');
    assert.deepEqual(shipmentAlerts(shipment({ nave: null }), null, '2026-12-01T09:00'), []);
});

test('arma el tablero con cargas, naves por día de zarpe y cargas sin embarque', () => {
    const board = {
        hoy: '2026-12-02', desde: '2026-12-02', hasta: '2026-12-06',
        embarques: [shipment({ carga: { id: 'c1', codigo: 'CAR-1', estado: 'en_separacion' } })],
        cargas: [
            { id: 'c1', codigo: 'CAR-1', estado: 'en_separacion', camion_en_anden: { patente: 'AB1234' }, separacion: { en_anden: 10, total: 20 }, carguio: { cargados: 5, total: 20 } },
            { id: 'c2', codigo: 'CAR-2', estado: 'pendiente', separacion: { en_anden: 0, total: 4 }, carguio: { cargados: 0, total: 4 } },
        ],
    };
    const vessels = [vessel()];
    const result = buildDispatchBoard(board, vessels, new Date(2026, 11, 2, 9, 0));
    assert.equal(result.dias.length, 5);
    assert.equal(result.dias[0].embarques[0].etapa.clave, 'cargando');
    assert.equal(result.dias[0].embarques[0].avance.percent, 25);
    assert.deepEqual(result.dias[4].naves[0].embarques, ['EMB-1']);
    assert.equal(result.dias[4].naves[0].luz.etiqueta, 'Stacking abierto');
    assert.deepEqual(result.sueltas.map((load) => load.codigo), ['CAR-2']);
    assert.equal(upcomingSailings(vessels, result.embarques, '2026-12-02')[0].embarques, 1);
});

test('el semáforo usa forma además de color y la frescura marca datos viejos', () => {
    assert.equal(receptionLight({ estado: 'cerrada' }).forma, '■');
    assert.equal(receptionLight(null).etiqueta, 'Stacking por confirmar');
    assert.deepEqual(freshness(1_000, 13_000), { segundos: 12, texto: 'Actualizado hace 12 s', viejo: false });
    assert.equal(freshness(1_000, 200_000).viejo, true);
    assert.equal(freshness(null).viejo, true);
    assert.deepEqual(paginate([1, 2, 3], 2), [[1, 2], [3]]);
});

test('la pantalla ordena las cargas del día y junta los bloqueos con las alertas', async () => {
    const { screenRows, screenAlerts } = await import('../../resources/js/shared/dispatch-board.js');
    const board = {
        hoy: '2026-12-04', desde: '2026-12-04', hasta: '2026-12-05',
        embarques: [
            shipment({ id: 'a', codigo: 'EMB-A', fecha: '2026-12-04', hora: '15:00', carga: { id: 'c1', codigo: 'CAR-1', estado: 'cerrada' } }),
            shipment({ id: 'b', codigo: 'EMB-B', fecha: '2026-12-04', hora: '08:00', carga: { id: 'c2', codigo: 'CAR-2', estado: 'en_separacion' } }),
            shipment({ id: 'c', codigo: 'EMB-C', fecha: '2026-12-05', hora: '07:00' }),
        ],
        cargas: [
            { id: 'c2', codigo: 'CAR-2', estado: 'en_separacion', anden: 'A2', incidencias_abiertas: 2, separacion: { en_anden: 4, total: 10 }, carguio: { cargados: 0, total: 10 } },
            { id: 'c3', codigo: 'CAR-3', estado: 'despachada', embarque: 'EMB-X', clientes: ['Cliente B'], salida_restringida_sag: true, separacion: { en_anden: 6, total: 6 }, carguio: { cargados: 6, total: 6 } },
        ],
    };
    const result = buildDispatchBoard(board, [vessel()], new Date(2026, 11, 4, 9, 0));
    assert.deepEqual(screenRows(result).map((row) => row.carga), ['CAR-3', 'CAR-2', 'CAR-1']);
    assert.equal(screenRows(result)[1].anden, 'A2');
    const alerts = screenAlerts(result);
    assert.equal(alerts[0].texto, 'Salida restringida por SAG.');
    assert.ok(alerts.some((alert) => alert.texto === '2 incidencias abiertas en la carga.'));
    assert.ok(alerts.some((alert) => alert.codigo === 'requiere_late'));
});

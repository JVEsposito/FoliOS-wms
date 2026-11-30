// Calendario y pantalla de despacho: cruza los embarques programados con el avance de
// sus cargas y con las naves de la base de itinerarios. Todo aquí es puro (sin DOM) para
// que «Operación ahora» y la pantalla de oficina digan exactamente lo mismo.

const DAY_NAMES = ['dom', 'lun', 'mar', 'mié', 'jue', 'vie', 'sáb'];
const MONTH_NAMES = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sept', 'oct', 'nov', 'dic'];
const CLOSED_LOADS = new Set(['cerrada', 'retorno_parcial', 'retornada', 'cancelada']);
const LEVEL_ORDER = { critico: 0, aviso: 1, info: 2 };
const WINDOW_NAMES = { stacking: 'stacking normal', late: 'late arrival', extra_late: 'extra late' };

export const STALE_AFTER_SECONDS = 60;

/** Igual que Claves::de en el servidor: sin tildes, mayúsculas y solo letras y números. */
export function vesselKey(text) {
    return String(text ?? '').normalize('NFD').replace(/[̀-ͯ]/g, '').toUpperCase().replace(/[^A-Z0-9]/g, '');
}

function pad(value) {
    return String(value).padStart(2, '0');
}

/** Fecha local «2026-12-04» (la planta opera en hora de Chile; el navegador también). */
export function localDate(date) {
    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
}

/** Momento local «2026-12-04T13:00», comparable como texto con las ventanas del itinerario. */
export function localMoment(date) {
    return `${localDate(date)}T${pad(date.getHours())}:${pad(date.getMinutes())}`;
}

function parseDate(iso) {
    const [year, month, day] = String(iso).slice(0, 10).split('-').map(Number);
    return new Date(year, month - 1, day, 12);
}

export function addDays(iso, days) {
    const date = parseDate(iso);
    date.setDate(date.getDate() + days);
    return localDate(date);
}

/** Lunes de la semana del día dado. */
export function weekStart(iso) {
    const date = parseDate(iso);
    const offset = (date.getDay() + 6) % 7;
    return addDays(iso, -offset);
}

export function weekDays(iso) {
    const start = weekStart(iso);
    return Array.from({ length: 7 }, (_, index) => addDays(start, index));
}

/** «mié 25-nov». */
export function shortDate(iso) {
    const date = parseDate(iso);
    return `${DAY_NAMES[date.getDay()]} ${pad(date.getDate())}-${MONTH_NAMES[date.getMonth()]}`;
}

/** «mié 25-nov 13:00», o solo la hora si es el mismo día de referencia. */
export function shortMoment(moment, sameDayAs = null) {
    if (!moment) return '—';
    const [date, time = ''] = String(moment).split('T');
    return sameDayAs === date && time ? time.slice(0, 5) : `${shortDate(date)}${time ? ` ${time.slice(0, 5)}` : ''}`;
}

export function shipmentMoment(shipment) {
    return `${shipment.fecha}T${shipment.hora || '00:00'}`;
}

/**
 * Nave del itinerario que corresponde al embarque: mismo nombre y zarpe entre 3 días antes
 * y 21 días después de la fecha programada; gana el primer zarpe desde esa fecha.
 */
export function matchVessel(shipment, vessels) {
    const key = vesselKey(shipment?.nave);
    if (!key || shipment.modalidad === 'aereo' || shipment.modalidad === 'terrestre') return null;
    const from = addDays(shipment.fecha, -3);
    const to = addDays(shipment.fecha, 21);
    const candidates = (vessels || [])
        .filter((vessel) => vesselKey(vessel.nave) === key && vessel.zarpe && vessel.zarpe >= from && vessel.zarpe <= to)
        .sort((a, b) => a.zarpe.localeCompare(b.zarpe));
    return candidates.find((vessel) => vessel.zarpe >= shipment.fecha) ?? candidates.at(-1) ?? null;
}

function loadFinished(shipment, load) {
    const state = load?.estado ?? shipment.carga?.estado;
    return CLOSED_LOADS.has(state);
}

/** Alertas de un embarque frente a su nave: lo que obliga a llamar a alguien hoy. */
export function shipmentAlerts(shipment, vessel, nowMoment, load = null) {
    const alerts = [];
    const maritime = shipment.modalidad === 'maritimo' || shipment.modalidad === 'por_confirmar';
    const finished = loadFinished(shipment, load);
    if (!maritime || finished) return alerts;
    if (!vessel) {
        if (shipment.nave) {
            alerts.push({ nivel: 'info', codigo: 'sin_itinerario', texto: `${shipment.nave} no figura en los itinerarios publicados para esas fechas.` });
        }
        return alerts;
    }

    const moment = shipmentMoment(shipment);
    const windows = [...(vessel.ventanas || [])].filter((window) => window.hasta).sort((a, b) => a.hasta.localeCompare(b.hasta));
    const estimated = windows.some((window) => window.estimada) ? ' (estimado)' : '';
    const last = windows.at(-1);
    const stacking = windows.find((window) => window.tipo === 'stacking');

    if (shipment.fecha > vessel.zarpe) {
        alerts.push({ nivel: 'critico', codigo: 'despues_zarpe', texto: `Programado después del zarpe de ${vessel.nave} (${shortDate(vessel.zarpe)}).` });
    } else if (last && moment > last.hasta) {
        alerts.push({ nivel: 'critico', codigo: 'fuera_recepcion', texto: `Programado después del cierre de recepción de ${vessel.nave} (${shortMoment(last.hasta)})${estimated}.` });
    } else if (stacking && moment > stacking.hasta) {
        const needed = windows.find((window) => window.tipo !== 'stacking' && moment <= window.hasta);
        alerts.push({ nivel: 'aviso', codigo: 'requiere_late', texto: `Llega después del stacking normal (${shortMoment(stacking.hasta)}): requiere ${WINDOW_NAMES[needed?.tipo] ?? 'late'} confirmado${estimated}.` });
    }

    for (const cut of vessel.cortes || []) {
        if (!cut.at) continue;
        if (cut.at < nowMoment) {
            if (cut.at >= `${addDays(nowMoment.slice(0, 10), -2)}T00:00`) {
                alerts.push({ nivel: 'critico', codigo: 'corte_vencido', texto: `Corte documental ${cut.alcance || ''} vencido (${shortMoment(cut.at)}) y la carga sigue abierta.`.replace('  ', ' ') });
            }
        } else if (cut.at <= `${addDays(nowMoment.slice(0, 10), 1)}T${nowMoment.slice(11, 16)}`) {
            alerts.push({ nivel: 'aviso', codigo: 'corte_cercano', texto: `Corte documental ${cut.alcance || ''} el ${shortMoment(cut.at)}.`.replace('  ', ' ') });
        }
    }

    const sailing = (vessel.discrepancias || []).find((text) => /^(Zarpe|Nave|Estado)/.test(text));
    if (sailing) alerts.push({ nivel: 'aviso', codigo: 'itinerario_en_discusion', texto: `Las fuentes no coinciden: ${sailing}` });

    return alerts.sort((a, b) => LEVEL_ORDER[a.nivel] - LEVEL_ORDER[b.nivel]);
}

/** Semáforo del puerto en este momento, con forma además de color. */
export function receptionLight(reception) {
    const state = reception?.estado;
    if (state === 'stacking') return { tono: 'ok', forma: '●', etiqueta: 'Stacking abierto' };
    if (state === 'late' || state === 'extra_late') return { tono: 'aviso', forma: '▲', etiqueta: state === 'late' ? 'Late arrival' : 'Extra late' };
    if (state === 'por_abrir' || state === 'entre') return { tono: 'espera', forma: '◆', etiqueta: state === 'por_abrir' ? 'Por abrir' : 'Entre ventanas' };
    if (state === 'cerrada') return { tono: 'critico', forma: '■', etiqueta: 'Recepción cerrada' };
    if (state === 'zarpo') return { tono: 'neutro', forma: '■', etiqueta: 'Zarpó' };
    return { tono: 'neutro', forma: '○', etiqueta: 'Stacking por confirmar' };
}

export function loadProgress(load) {
    if (!load) return null;
    const total = Number(load.carguio?.total ?? load.separacion?.total ?? 0);
    const loaded = Number(load.carguio?.cargados ?? 0);
    const staged = Number(load.separacion?.en_anden ?? 0);
    return { total, loaded, staged, percent: total ? Math.floor((loaded / total) * 100) : 0 };
}

/** Estado del despacho de un embarque en palabras que se leen de lejos. */
export function dispatchStage(shipment, load) {
    const state = load?.estado ?? shipment.carga?.estado ?? null;
    if (!state) return { clave: 'sin_carga', texto: 'Sin carga publicada' };
    if (CLOSED_LOADS.has(state)) return { clave: 'cerrada', texto: 'Despachada' };
    if (load?.camion_en_anden || Number(load?.carguio?.cargados) > 0) return { clave: 'cargando', texto: 'Cargando' };
    if (state === 'despachada' || state === 'separacion_completa' || state === 'separada') return { clave: 'lista', texto: 'Lista en andén' };
    if (state === 'borrador') return { clave: 'sin_carga', texto: 'Carga en borrador' };
    return { clave: 'preparando', texto: 'En preparación' };
}

/**
 * Arma el tablero: cada embarque con su carga, su nave y sus alertas; las naves por día
 * de zarpe; y las cargas activas que no pertenecen a ningún embarque del rango.
 */
export function buildDispatchBoard(board, vessels = [], now = new Date()) {
    const nowMoment = localMoment(now);
    const loadsById = new Map((board?.cargas || []).map((load) => [load.id, load]));
    const usedLoads = new Set();
    const shipments = (board?.embarques || []).map((shipment) => {
        const load = shipment.carga ? loadsById.get(shipment.carga.id) ?? null : null;
        if (load) usedLoads.add(load.id);
        const vessel = matchVessel(shipment, vessels);
        return {
            ...shipment,
            momento: shipmentMoment(shipment),
            cargaActiva: load,
            avance: loadProgress(load),
            etapa: dispatchStage(shipment, load),
            naveItinerario: vessel,
            alertas: shipmentAlerts(shipment, vessel, nowMoment, load),
        };
    });
    const days = new Map();
    const day = (iso) => {
        if (!days.has(iso)) days.set(iso, { fecha: iso, embarques: [], naves: [] });
        return days.get(iso);
    };
    for (let iso = board?.desde; iso && iso <= board.hasta; iso = addDays(iso, 1)) day(iso);
    shipments.forEach((shipment) => day(shipment.fecha).embarques.push(shipment));
    (vessels || []).filter((vessel) => days.has(vessel.zarpe)).forEach((vessel) => {
        const linked = shipments.filter((shipment) => shipment.naveItinerario === vessel);
        days.get(vessel.zarpe).naves.push({ ...vessel, embarques: linked.map((shipment) => shipment.codigo), luz: receptionLight(vessel.recepcion) });
    });
    const alerts = shipments.flatMap((shipment) => shipment.alertas.map((alert) => ({ ...alert, embarque: shipment.codigo, cliente: shipment.cliente, fecha: shipment.fecha })))
        .sort((a, b) => LEVEL_ORDER[a.nivel] - LEVEL_ORDER[b.nivel] || a.fecha.localeCompare(b.fecha));

    return {
        hoy: board?.hoy ?? localDate(now),
        dias: [...days.values()].sort((a, b) => a.fecha.localeCompare(b.fecha)),
        embarques: shipments,
        sueltas: (board?.cargas || []).filter((load) => !usedLoads.has(load.id)),
        alertas: alerts,
    };
}

/** Próximos zarpes desde hoy, con cuántos embarques de la planta van en cada nave. */
export function upcomingSailings(vessels, shipments, today, limit = 8) {
    return (vessels || []).filter((vessel) => vessel.zarpe >= today)
        .sort((a, b) => a.zarpe.localeCompare(b.zarpe) || a.nave.localeCompare(b.nave))
        .slice(0, limit)
        .map((vessel) => ({ ...vessel, luz: receptionLight(vessel.recepcion), embarques: shipments.filter((shipment) => shipment.naveItinerario === vessel).length }));
}

/** «actualizado hace 12 s»; la pantalla se pone roja si la última respuesta es vieja. */
export function freshness(lastOkAt, now = Date.now()) {
    if (!lastOkAt) return { segundos: null, texto: 'Sin datos todavía', viejo: true };
    const seconds = Math.max(0, Math.round((now - lastOkAt) / 1000));
    const text = seconds < 60 ? `hace ${seconds} s` : `hace ${Math.floor(seconds / 60)} min`;
    return { segundos: seconds, texto: `Actualizado ${text}`, viejo: seconds > STALE_AFTER_SECONDS };
}

/** Páginas para rotar en la pantalla cuando no caben todas las cargas. */
export function paginate(items, size) {
    if (!items.length) return [[]];
    const pages = [];
    for (let index = 0; index < items.length; index += size) pages.push(items.slice(index, index + size));
    return pages;
}

const STAGE_ORDER = { cargando: 0, lista: 1, preparando: 2, sin_carga: 3, cerrada: 4 };

/**
 * Filas de la pantalla: embarques de hoy y cargas activas sin embarque de hoy (por ejemplo,
 * la de ayer que sigue cargando). Las despachadas quedan al final; el resto, por hora.
 */
export function screenRows(result) {
    const today = result.hoy;
    const fromShipments = result.embarques.filter((shipment) => shipment.fecha === today).map((shipment) => ({
        clave: shipment.id,
        hora: shipment.hora || null,
        embarque: shipment.codigo,
        carga: shipment.cargaActiva?.codigo ?? shipment.carga?.codigo ?? null,
        cliente: shipment.cliente,
        nave: shipment.nave,
        zarpe: shipment.naveItinerario?.zarpe ?? null,
        luz: shipment.naveItinerario ? receptionLight(shipment.naveItinerario.recepcion) : null,
        anden: shipment.cargaActiva?.anden ?? null,
        camion: shipment.cargaActiva?.camion_en_anden ?? null,
        avance: shipment.avance,
        pallets: shipment.pallets,
        etapa: shipment.etapa,
        alerta: shipment.alertas.find((alert) => alert.nivel !== 'info')?.nivel ?? null,
        incidencias: Number(shipment.cargaActiva?.incidencias_abiertas || 0),
        sag: shipment.cargaActiva?.salida_restringida_sag === true,
    }));
    const loose = result.sueltas.filter((load) => !CLOSED_LOADS.has(load.estado)).map((load) => ({
        clave: load.id,
        hora: null,
        embarque: load.embarque,
        carga: load.codigo,
        cliente: (load.clientes || []).join(', ') || null,
        nave: null, zarpe: null, luz: null,
        anden: load.anden,
        camion: load.camion_en_anden,
        avance: loadProgress(load),
        pallets: null,
        etapa: dispatchStage({ carga: null }, load),
        alerta: null,
        incidencias: Number(load.incidencias_abiertas || 0),
        sag: load.salida_restringida_sag === true,
    }));
    return [...loose, ...fromShipments].sort((a, b) => (a.etapa.clave === 'cerrada') - (b.etapa.clave === 'cerrada')
        || (a.hora ?? '').localeCompare(b.hora ?? '')
        || STAGE_ORDER[a.etapa.clave] - STAGE_ORDER[b.etapa.clave]);
}

/** Lo que la pantalla pide mirar: alertas de embarques hasta pasado mañana y bloqueos de carga. */
export function screenAlerts(result, limit = 8) {
    const until = addDays(result.hoy, 2);
    const rows = screenRows(result);
    const loads = [
        ...rows.filter((row) => row.sag).map((row) => ({ nivel: 'critico', embarque: row.embarque || row.carga, cliente: row.cliente, texto: 'Salida restringida por SAG.' })),
        ...rows.filter((row) => row.incidencias > 0).map((row) => ({ nivel: 'aviso', embarque: row.embarque || row.carga, cliente: row.cliente, texto: `${row.incidencias} incidencia${row.incidencias === 1 ? '' : 's'} abierta${row.incidencias === 1 ? '' : 's'} en la carga.` })),
    ];
    const shipments = result.alertas.filter((alert) => alert.nivel !== 'info' && alert.fecha >= result.hoy && alert.fecha <= until);
    return [...loads, ...shipments].sort((a, b) => LEVEL_ORDER[a.nivel] - LEVEL_ORDER[b.nivel]).slice(0, limit);
}

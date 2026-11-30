// Pestaña «Calendario» de Operación ahora: semana o día con los embarques programados,
// el avance de sus cargas y los zarpes de la base de itinerarios. Solo lee; programar y
// mover embarques sigue en el Calendario de embarques.

import {
    addDays, buildDispatchBoard, localDate, shortDate, weekDays,
} from './dispatch-board.js';

const VESSEL_REFRESH_MS = 5 * 60_000;
const BOARD_REFRESH_MS = 60_000;

function escapeHtml(value) {
    return String(value ?? '').replace(/[&<>"']/g, (char) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[char]));
}

const LEVEL_LABEL = { critico: 'Crítico', aviso: 'Atención', info: 'Dato' };

export function alertsMarkup(alerts, { limit = 12 } = {}) {
    if (!alerts.length) return '';
    const shown = alerts.slice(0, limit);
    return `<h3>Alertas de embarques <span>${alerts.length}</span></h3><ul>${shown.map((alert) => `<li data-level="${alert.nivel}">
        <strong>${LEVEL_LABEL[alert.nivel]}</strong>
        <span><b class="folios-code">${escapeHtml(alert.embarque)}</b> · ${escapeHtml(alert.cliente || 'Sin cliente')} · ${escapeHtml(shortDate(alert.fecha))}</span>
        <span>${escapeHtml(alert.texto)}</span></li>`).join('')}</ul>${alerts.length > limit ? `<p>Y ${alerts.length - limit} más.</p>` : ''}`;
}

function vesselMarkup(vessel) {
    return `<li class="dispatch-calendar__vessel" data-tone="${vessel.luz.tono}">
        <span class="dispatch-calendar__shape" aria-hidden="true">${vessel.luz.forma}</span>
        <span><strong>${escapeHtml(vessel.nave)}</strong>${vessel.viaje ? ` · ${escapeHtml(vessel.viaje)}` : ''}</span>
        <small>${escapeHtml(vessel.puerto_salida_nombre || vessel.puerto_salida || '')} · ${escapeHtml(vessel.luz.etiqueta)}${vessel.recepcion?.corto ? ` · ${escapeHtml(vessel.recepcion.corto)}` : ''}</small>
        ${vessel.embarques.length ? `<small class="dispatch-calendar__linked">${vessel.embarques.length} embarque${vessel.embarques.length === 1 ? '' : 's'} de la planta</small>` : ''}
    </li>`;
}

function progressMarkup(shipment) {
    const progress = shipment.avance;
    if (!progress || !progress.total) return '';
    return `<div class="dispatch-calendar__progress" role="img" aria-label="${progress.loaded} de ${progress.total} pallets cargados">
        <span style="--loaded:${progress.percent}%;--staged:${Math.min(100, Math.floor((progress.staged / progress.total) * 100))}%"></span>
        <small>${progress.loaded}/${progress.total} cargados · ${progress.staged} en andén</small>
    </div>`;
}

function shipmentMarkup(shipment) {
    const vessel = shipment.naveItinerario;
    const load = shipment.cargaActiva;
    const worst = shipment.alertas[0]?.nivel || null;
    const details = [
        shipment.pallets != null ? `${shipment.pallets} pallets` : null,
        shipment.destinos.join(' · ') || null,
        load?.anden ? `Andén ${load.anden}` : null,
    ].filter(Boolean);
    return `<li class="dispatch-calendar__shipment" data-stage="${shipment.etapa.clave}"${worst ? ` data-alert="${worst}"` : ''}>
        <header><strong class="dispatch-calendar__time">${escapeHtml(shipment.hora || '—')}</strong>
            <span class="folios-code">${escapeHtml(shipment.codigo)}</span>
            <em>${escapeHtml(shipment.etapa.texto)}</em></header>
        <p class="dispatch-calendar__client">${escapeHtml(shipment.cliente || 'Sin cliente')}</p>
        ${details.length ? `<p class="dispatch-calendar__details">${details.map(escapeHtml).join(' · ')}</p>` : ''}
        <p class="dispatch-calendar__ship">${shipment.nave ? `🚢 ${escapeHtml(shipment.nave)}${vessel ? ` · zarpe ${escapeHtml(shortDate(vessel.zarpe))}` : ''}` : escapeHtml(shipment.modalidad === 'maritimo' ? 'Nave por asignar' : shipment.transportista || shipment.modalidad)}</p>
        ${progressMarkup(shipment)}
        ${shipment.alertas.length ? `<ul class="dispatch-calendar__shipment-alerts">${shipment.alertas.map((alert) => `<li data-level="${alert.nivel}">${escapeHtml(alert.texto)}</li>`).join('')}</ul>` : ''}
    </li>`;
}

export function dayMarkup(day, today) {
    const isToday = day.fecha === today;
    return `<section class="dispatch-calendar__day" data-today="${isToday}" data-past="${day.fecha < today}" aria-label="${escapeHtml(shortDate(day.fecha))}">
        <h3><span>${escapeHtml(shortDate(day.fecha))}</span>${isToday ? '<b>Hoy</b>' : ''}<small>${day.embarques.length || 'Sin'} embarque${day.embarques.length === 1 ? '' : 's'}</small></h3>
        ${day.naves.length ? `<div class="dispatch-calendar__lane"><h4>Zarpes</h4><ul>${day.naves.map(vesselMarkup).join('')}</ul></div>` : ''}
        ${day.embarques.length ? `<ul class="dispatch-calendar__shipments">${day.embarques.map(shipmentMarkup).join('')}</ul>` : '<p class="dispatch-calendar__empty">Sin embarques programados.</p>'}
    </section>`;
}

/**
 * Conecta la pestaña. `api` es el cliente autenticado de la página; `allowed` dice si el
 * perfil consulta cargas (la pestaña se oculta si no). Las naves se piden aparte y, si la
 * base de itinerarios no responde, el calendario sigue mostrando embarques y cargas.
 */
export function mountDispatchCalendar({ root = document, api, allowed, isActive, now = () => new Date() }) {
    const byId = (id) => root.getElementById(id);
    const elements = {
        tab: byId('operationTab-calendario'),
        badge: root.querySelector('[data-calendar-badge]'),
        range: byId('dispatchCalendarRange'),
        status: byId('dispatchCalendarStatus'),
        alerts: byId('dispatchCalendarAlerts'),
        week: byId('dispatchCalendarWeek'),
        loose: byId('dispatchCalendarLoose'),
    };
    if (!elements.week) return { refresh() {}, sync() {} };
    const state = { view: 'semana', anchor: localDate(now()), board: null, vessels: [], vesselsKey: null, vesselsAt: 0, vesselsError: null, loading: false, timer: null };

    function range() {
        if (state.view === 'dia') return { desde: state.anchor, hasta: state.anchor };
        const days = weekDays(state.anchor);
        return { desde: days[0], hasta: days[6] };
    }

    async function loadVessels({ desde, hasta }) {
        const key = `${desde}|${hasta}`;
        if (state.vesselsKey === key && Date.now() - state.vesselsAt < VESSEL_REFRESH_MS) return;
        try {
            const result = await api(`/api/comex/despacho/naves?desde=${addDays(desde, -3)}&hasta=${addDays(hasta, 21)}`);
            state.vessels = Array.isArray(result.data) ? result.data : [];
            state.vesselsError = null;
        } catch (error) {
            state.vessels = [];
            state.vesselsError = error.message || 'La base de itinerarios no respondió.';
        }
        state.vesselsKey = key;
        state.vesselsAt = Date.now();
    }

    function render() {
        const { desde, hasta } = range();
        elements.range.textContent = desde === hasta ? shortDate(desde) : `${shortDate(desde)} al ${shortDate(hasta)}`;
        root.querySelectorAll('[data-calendar-view]').forEach((button) => button.setAttribute('aria-pressed', String(button.dataset.calendarView === state.view)));
        if (!state.board) return;
        const board = buildDispatchBoard(state.board, state.vessels, now());
        elements.week.dataset.view = state.view;
        elements.week.innerHTML = board.dias.map((day) => dayMarkup(day, board.hoy)).join('');
        elements.week.setAttribute('aria-busy', 'false');
        const alerts = board.alertas.filter((alert) => alert.nivel !== 'info' && alert.fecha >= board.hoy);
        elements.alerts.innerHTML = alertsMarkup(alerts);
        elements.alerts.hidden = alerts.length === 0;
        const critical = alerts.filter((alert) => alert.nivel === 'critico').length;
        if (elements.badge) {
            elements.badge.hidden = alerts.length === 0;
            elements.badge.textContent = String(alerts.length);
            elements.badge.dataset.tone = critical ? 'critical' : 'warning';
            elements.badge.title = alerts.length ? `${alerts.length} alerta${alerts.length === 1 ? '' : 's'} de embarques` : '';
        }
        const loose = board.sueltas.filter((load) => !['cerrada', 'cancelada'].includes(load.estado));
        elements.loose.hidden = loose.length === 0;
        elements.loose.innerHTML = loose.length ? `<h3>Cargas activas sin embarque en estas fechas</h3><ul>${loose.map((load) => `<li><span class="folios-code">${escapeHtml(load.codigo)}</span> · ${escapeHtml((load.clientes || []).join(', ') || 'Sin cliente')}${load.embarque ? ` · embarque ${escapeHtml(load.embarque)}` : ''}${load.anden ? ` · andén ${escapeHtml(load.anden)}` : ''}</li>`).join('')}</ul>` : '';
        const generated = state.board.generado_at ? new Date(state.board.generado_at) : null;
        const notes = [generated && !Number.isNaN(generated.getTime()) ? `Actualizado ${generated.toLocaleTimeString('es-CL', { hour: '2-digit', minute: '2-digit', hourCycle: 'h23' })}` : 'Actualizado'];
        if (state.vesselsError) notes.push(`Naves no disponibles: ${state.vesselsError}`);
        else if (!state.vessels.length) notes.push('Sin naves publicadas para estas fechas en la base de itinerarios.');
        elements.status.textContent = notes.join(' · ');
        elements.status.dataset.tone = state.vesselsError ? 'warning' : 'neutral';
    }

    async function refresh({ force = false } = {}) {
        if (!allowed() || state.loading) return;
        state.loading = true;
        const current = range();
        try {
            if (force) state.vesselsKey = null;
            const [board] = await Promise.all([
                api(`/api/despacho/tablero?desde=${current.desde}&hasta=${current.hasta}`),
                loadVessels(current),
            ]);
            state.board = board;
            render();
        } catch (error) {
            elements.status.textContent = error.message || 'No fue posible consultar el calendario.';
            elements.status.dataset.tone = 'critical';
        } finally {
            state.loading = false;
        }
    }

    function schedule() {
        window.clearInterval(state.timer);
        state.timer = window.setInterval(() => {
            if (isActive() && document.visibilityState === 'visible') void refresh();
        }, BOARD_REFRESH_MS);
    }

    root.addEventListener('click', (event) => {
        const view = event.target.closest?.('[data-calendar-view]');
        const move = event.target.closest?.('[data-calendar-move]');
        if (view) {
            state.view = view.dataset.calendarView;
        } else if (move) {
            const step = Number(move.dataset.calendarMove);
            state.anchor = step === 0 ? localDate(now()) : addDays(state.anchor, step * (state.view === 'dia' ? 1 : 7));
        } else {
            return;
        }
        state.board = null;
        elements.week.setAttribute('aria-busy', 'true');
        render();
        void refresh();
    });

    return {
        /** Muestra u oculta la pestaña según el perfil y carga si está a la vista. */
        sync() {
            if (elements.tab) elements.tab.hidden = !allowed();
            if (!allowed()) return;
            if (!state.timer) schedule();
            // La primera carga ocurre aunque la pestaña no esté a la vista: así su insignia avisa.
            if (!state.board || isActive()) void refresh();
        },
        refresh,
    };
}

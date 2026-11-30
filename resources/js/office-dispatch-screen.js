// Pantalla de despacho para la oficina: cargas del día, avance de carguío, andenes,
// naves y stacking. Solo lee. Se refresca cada 15 s (304 si nada cambió), rota páginas
// cuando no caben todas las cargas y se pone en rojo si deja de recibir datos.

import { createOperationalPoller } from './shared/operational-poller';
import { palletCells } from './shared/folios-display.js';
import {
    addDays, buildDispatchBoard, freshness, localDate, paginate, screenAlerts, screenRows, shortDate, upcomingSailings,
} from './shared/dispatch-board.js';

const byId = (id) => document.getElementById(id);
const keys = { token: 'estiba_wms_office_token', identity: 'estiba_wms_office_identity', mode: 'folios_pantalla_despacho' };
const SCREEN_PROFILE = 'PANTALLA_DESPACHO';
const ROWS_PER_PAGE = 8;
const PAGE_MS = 15_000;
const VESSELS_MS = 5 * 60_000;
const elements = {
    access: byId('officeAccess'), app: byId('officeApp'), login: byId('officeLoginForm'), loginError: byId('officeLoginError'),
    screen: byId('officeContent'), toggle: byId('dispatchScreenToggle'), date: byId('dispatchScreenDate'), clock: byId('dispatchScreenClock'),
    fresh: byId('dispatchScreenFresh'), stale: byId('dispatchScreenStale'), rows: byId('dispatchScreenRows'), page: byId('dispatchScreenPage'),
    alerts: byId('dispatchScreenAlerts'), sailings: byId('dispatchScreenSailings'), vesselsNote: byId('dispatchScreenVesselsNote'),
    planned: byId('dispatchScreenPlanned'), loading: byId('dispatchScreenLoading'), ready: byId('dispatchScreenReady'),
    done: byId('dispatchScreenDone'), pallets: byId('dispatchScreenPallets'),
};

const state = {
    token: localStorage.getItem(keys.token),
    identity: readJson(keys.identity),
    board: null, vessels: [], vesselsAt: 0, vesselsError: null, lastOkAt: null, lastError: null,
    page: 0, pages: [[]], poller: null, loading: false,
};

class ApiError extends Error {
    constructor(message, status = 0) { super(message); this.status = status; }
}

function readJson(key) {
    try { return JSON.parse(localStorage.getItem(key) || 'null'); } catch { return null; }
}

function escapeHtml(value) {
    return String(value ?? '').replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;').replaceAll("'", '&#039;');
}

function can(permission) {
    const identity = state.identity || {};
    return identity.rol === 'administrador' || identity[permission] === true || identity.capacidades?.[permission] === true;
}

function hasAccess() {
    const modules = state.identity?.modulos_acceso;
    return can('puede_consultar_cargas') && (!Array.isArray(modules) || modules.includes('frigorifico.cargas'));
}

async function request(path, options = {}) {
    const headers = new Headers(options.headers || {});
    headers.set('Accept', 'application/json');
    if (options.body) headers.set('Content-Type', 'application/json');
    if (state.token) headers.set('Authorization', `Bearer ${state.token}`);
    const controller = new AbortController();
    const timeout = window.setTimeout(() => controller.abort(), 12_000);
    let response;
    let payload = {};
    try {
        response = await fetch(path, { ...options, headers, signal: controller.signal });
        payload = await response.json().catch(() => ({}));
    } catch (error) {
        throw new ApiError(error?.name === 'AbortError' ? 'El servidor tardó demasiado en responder.' : 'Sin conexión con el servidor.');
    } finally {
        window.clearTimeout(timeout);
    }
    if (!response.ok) {
        if (response.status === 401) clearSession();
        throw new ApiError(payload.message || 'No fue posible consultar el despacho.', response.status);
    }
    return { payload };
}

function clearSession() {
    state.token = null; state.identity = null; state.poller?.stop();
    localStorage.removeItem(keys.token); localStorage.removeItem(keys.identity);
    elements.app.classList.add('is-hidden');
    elements.access.classList.remove('is-hidden');
}

/* Modo pantalla: sin menú y a pantalla completa. El perfil «Pantalla de despacho» entra así. */
function screenModeWanted() {
    const query = new URLSearchParams(window.location.search).get('pantalla');
    if (query === '1') return true;
    if (query === '0') return false;
    try {
        const remembered = localStorage.getItem(keys.mode);
        if (remembered !== null) return remembered === '1';
    } catch { /* Sin almacenamiento, decide el perfil. */ }
    return state.identity?.perfil_acceso?.codigo === SCREEN_PROFILE;
}

function setScreenMode(on, { remember = false } = {}) {
    document.documentElement.dataset.dispatchScreen = on ? 'on' : 'off';
    elements.screen.dataset.mode = on ? 'on' : 'off';
    elements.toggle.setAttribute('aria-pressed', String(on));
    elements.toggle.textContent = on ? 'Salir de pantalla' : 'Modo pantalla';
    if (remember) {
        try { localStorage.setItem(keys.mode, on ? '1' : '0'); } catch { /* Sin almacenamiento la elección dura la visita. */ }
    }
    if (!on && document.fullscreenElement) void document.exitFullscreen?.().catch(() => {});
}

elements.toggle.addEventListener('click', () => {
    const on = elements.screen.dataset.mode !== 'on';
    setScreenMode(on, { remember: true });
    if (on) void document.documentElement.requestFullscreen?.().catch(() => {});
});
document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && elements.screen.dataset.mode === 'on' && !document.fullscreenElement) setScreenMode(false, { remember: true });
});

/* Datos */
async function loadVessels(today) {
    if (Date.now() - state.vesselsAt < VESSELS_MS) return;
    try {
        const { payload } = await request(`/api/comex/despacho/naves?desde=${addDays(today, -3)}&hasta=${addDays(today, 21)}`);
        state.vessels = Array.isArray(payload.data) ? payload.data : [];
        state.vesselsError = null;
    } catch (error) {
        state.vesselsError = error.message;
    }
    state.vesselsAt = Date.now();
}

async function refresh() {
    if (state.loading || !state.token) return;
    state.loading = true;
    const today = localDate(new Date());
    try {
        const [{ payload }] = await Promise.all([
            request(`/api/despacho/tablero?desde=${today}&hasta=${addDays(today, 2)}`),
            loadVessels(today),
        ]);
        state.board = payload;
        state.lastOkAt = Date.now();
        state.lastError = null;
        render();
    } catch (error) {
        state.lastError = error.message;
        renderFreshness();
        throw error;
    } finally {
        state.loading = false;
    }
}

/* Dibujo */
function rowMarkup(row) {
    const progress = row.avance;
    const total = progress?.total || row.pallets || 0;
    const cells = progress?.total ? palletCells(progress.total, progress.loaded, Math.max(0, progress.staged - progress.loaded)) : '';
    const real = row.camion?.ingresada_at ? new Date(row.camion.ingresada_at).toLocaleTimeString('es-CL', { hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }) : null;
    return `<li class="dispatch-screen__row" data-stage="${row.etapa.clave}"${row.alerta ? ` data-alert="${row.alerta}"` : ''}${row.sag ? ' data-sag="true"' : ''}>
        <span class="dispatch-screen__time"><strong>${escapeHtml(row.hora || '—')}</strong>${real ? `<small>Camión ${escapeHtml(real)}</small>` : row.hora ? '<small>programado</small>' : '<small>en curso</small>'}</span>
        <span class="dispatch-screen__who"><strong class="folios-code">${escapeHtml(row.embarque || row.carga || '—')}</strong><small>${escapeHtml(row.cliente || 'Sin cliente')}</small></span>
        <span class="dispatch-screen__ship">${row.nave ? `<strong>${escapeHtml(row.nave)}</strong>` : '<strong class="dispatch-screen__muted">Sin nave</strong>'}
            ${row.luz ? `<small data-tone="${row.luz.tono}"><b aria-hidden="true">${row.luz.forma}</b> ${escapeHtml(row.luz.etiqueta)}${row.zarpe ? ` · zarpe ${escapeHtml(shortDate(row.zarpe))}` : ''}</small>` : '<small>Stacking sin dato</small>'}</span>
        <span class="dispatch-screen__dock"><strong>${escapeHtml(row.anden || '—')}</strong>${row.camion?.patente ? `<small>${escapeHtml(row.camion.patente)}</small>` : ''}</span>
        <span class="dispatch-screen__load">${cells ? `<span class="folios-pallet-cells" aria-hidden="true">${cells}</span>` : ''}<strong>${progress?.total ? `${progress.loaded}/${progress.total}` : total ? `${total} programados` : '—'}</strong></span>
        <span class="dispatch-screen__stage"><b aria-hidden="true">${{ cargando: '▶', lista: '●', preparando: '◆', sin_carga: '○', cerrada: '✓' }[row.etapa.clave]}</b>${escapeHtml(row.etapa.texto)}${row.sag ? '<small>SAG</small>' : row.incidencias ? `<small>${row.incidencias} incid.</small>` : ''}</span>
    </li>`;
}

function renderRows() {
    const page = state.pages[state.page] || [];
    elements.rows.innerHTML = page.length ? page.map(rowMarkup).join('') : '<li class="dispatch-screen__empty">Sin cargas ni embarques para hoy.</li>';
    elements.page.textContent = state.pages.length > 1 ? `Página ${state.page + 1} de ${state.pages.length}` : '';
}

function renderFreshness() {
    const fresh = freshness(state.lastOkAt);
    elements.fresh.textContent = fresh.texto;
    elements.fresh.dataset.stale = String(fresh.viejo);
    const stale = Boolean(state.lastOkAt) && fresh.viejo;
    elements.stale.hidden = !stale && !(state.lastError && !state.lastOkAt);
    elements.stale.textContent = stale
        ? `Sin datos nuevos ${fresh.texto.replace('Actualizado ', '')}. ${state.lastError || 'Revisa la conexión del equipo.'}`
        : state.lastError || '';
    elements.screen.dataset.stale = String(stale);
}

function render() {
    const now = new Date();
    const result = buildDispatchBoard(state.board, state.vessels, now);
    const rows = screenRows(result);
    const today = result.embarques.filter((shipment) => shipment.fecha === result.hoy);
    elements.planned.textContent = String(today.length);
    elements.loading.textContent = String(rows.filter((row) => row.etapa.clave === 'cargando').length);
    elements.ready.textContent = String(rows.filter((row) => row.etapa.clave === 'lista').length);
    elements.done.textContent = String(rows.filter((row) => row.etapa.clave === 'cerrada').length);
    const loaded = rows.reduce((sum, row) => sum + (row.avance?.loaded || 0), 0);
    const total = rows.reduce((sum, row) => sum + (row.avance?.total || 0), 0);
    elements.pallets.textContent = total ? `${loaded}/${total}` : '0';

    const previous = state.pages.length;
    state.pages = paginate(rows, ROWS_PER_PAGE);
    if (state.page >= state.pages.length || previous !== state.pages.length) state.page = Math.min(state.page, state.pages.length - 1);
    renderRows();

    const alerts = screenAlerts(result);
    elements.alerts.innerHTML = alerts.length
        ? alerts.map((alert) => `<li data-level="${alert.nivel}"><b aria-hidden="true">${alert.nivel === 'critico' ? '■' : '▲'}</b><span><strong>${escapeHtml(alert.embarque || '')}</strong> ${escapeHtml(alert.cliente || '')}<br>${escapeHtml(alert.texto)}</span></li>`).join('')
        : '<li class="dispatch-screen__calm">Sin alertas para hoy ni los próximos dos días.</li>';

    const sailings = upcomingSailings(state.vessels, result.embarques, result.hoy, 7);
    elements.sailings.innerHTML = sailings.length
        ? sailings.map((vessel) => `<li data-tone="${vessel.luz.tono}"${vessel.embarques ? ' data-ours="true"' : ''}>
            <b aria-hidden="true">${vessel.luz.forma}</b>
            <span><strong>${escapeHtml(vessel.nave)}</strong><small>${escapeHtml(vessel.puerto_salida_nombre || vessel.puerto_salida || '')} · zarpe ${escapeHtml(shortDate(vessel.zarpe))}</small></span>
            <span class="dispatch-screen__sailing-state">${escapeHtml(vessel.luz.etiqueta)}${vessel.embarques ? `<small>${vessel.embarques} nuestro${vessel.embarques === 1 ? '' : 's'}</small>` : ''}</span></li>`).join('')
        : '<li class="dispatch-screen__calm">Sin zarpes publicados en la base de itinerarios.</li>';
    elements.vesselsNote.textContent = state.vesselsError ? `Naves no disponibles: ${state.vesselsError}` : '';
    renderFreshness();
}

function tick() {
    const now = new Date();
    elements.clock.textContent = now.toLocaleTimeString('es-CL', { hour: '2-digit', minute: '2-digit', hourCycle: 'h23' });
    const date = new Intl.DateTimeFormat('es-CL', { weekday: 'long', day: 'numeric', month: 'long' }).format(now);
    elements.date.textContent = date.charAt(0).toUpperCase() + date.slice(1);
    if (state.board) renderFreshness();
}

function rotate() {
    if (state.pages.length < 2) return;
    state.page = (state.page + 1) % state.pages.length;
    renderRows();
}

/* Sesión */
function showApp() {
    elements.access.classList.add('is-hidden');
    elements.app.classList.remove('is-hidden');
    const name = state.identity?.nombre || state.identity?.name || 'Usuario';
    byId('officeUserName').textContent = name;
    byId('officeUserRole').textContent = state.identity?.perfil_acceso?.nombre || String(state.identity?.rol || 'consulta').replaceAll('_', ' ');
    byId('officeInitials').textContent = name.split(/\s+/).filter(Boolean).slice(0, 2).map((part) => part[0]).join('').toUpperCase();
    setScreenMode(screenModeWanted());
}

function start() {
    state.poller?.stop();
    state.poller = createOperationalPoller(() => refresh(), { intervalMs: 15_000, canRun: () => Boolean(state.token) && !state.loading });
    state.poller.start();
    void refresh().catch(() => {});
}

elements.login.addEventListener('submit', async (event) => {
    event.preventDefault();
    elements.loginError.textContent = '';
    try {
        const form = new FormData(elements.login);
        const { payload } = await request('/api/acceso-oficina', { method: 'POST', body: JSON.stringify({ email: form.get('email'), password: form.get('password') }) });
        state.token = payload.token; state.identity = payload.usuario;
        if (!hasAccess()) {
            state.token = null; state.identity = null;
            throw new ApiError('Tu perfil no puede consultar el despacho.', 403);
        }
        localStorage.setItem(keys.token, state.token); localStorage.setItem(keys.identity, JSON.stringify(state.identity));
        showApp(); start();
    } catch (error) {
        elements.loginError.textContent = error.message;
    }
});

byId('officeLogoutButton')?.addEventListener('click', async () => {
    try { await request('/api/acceso-oficina', { method: 'DELETE' }); } catch { /* El cierre local no depende de la red. */ }
    clearSession();
});

window.setInterval(tick, 1_000);
window.setInterval(rotate, PAGE_MS);
tick();

if (state.token && state.identity) {
    if (hasAccess()) { showApp(); start(); } else { clearSession(); }
}

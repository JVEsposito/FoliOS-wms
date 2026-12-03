import { sagLotAlertsHtml } from './shared/sag-lot-alerts.js';
import { loadClusterLocation } from './shared/load-cluster-location.js';
import { createUuid as operationId } from './shared/uuid.js';
import { showOfficeToast } from './office-toast.js';
import { loadReceptionDependencies } from './shared/load-reception-dependencies.js';
import { availableInstructionSlots, groupedLoadFolios, instructionLabel, selectedInstruction } from './shared/load-instructions.js';
import { officeCode, officePlate, officeStatus, palletCells } from './shared/folios-display.js';

const byId = (id) => document.getElementById(id);

const elements = {
    access: byId('officeAccess'),
    app: byId('officeApp'),
    loginForm: byId('officeLoginForm'),
    loginError: byId('officeLoginError'),
    userName: byId('officeUserName'),
    userRole: byId('officeUserRole'),
    initials: byId('officeInitials'),
    logout: byId('officeLogoutButton'),
    camerasNav: byId('officeCamerasNav'),
    materialsNav: byId('officeMaterialsNav'),
    prefrioNav: byId('officePrefrioNav'),
    accessesNav: byId('officeAccessesNav'),
    managementNav: byId('officeManagementNav'),
    romanaNav: byId('officeRomanaNav'),
    reload: byId('reloadLoadsButton'),
    newLoad: byId('newLoadButton'),
    directDispatch: byId('directDispatchButton'),
    emptyNewLoad: byId('emptyNewLoadButton'),
    search: byId('loadSearch'),
    statusFilter: byId('loadStatusFilter'),
    incidentFilter: byId('loadIncidentFilter'),
    catalogSummary: byId('loadCatalogSummary'),
    loadPageSize: byId('loadPageSize'),
    loadPagination: byId('loadPagination'),
    list: byId('loadList'),
    empty: byId('loadEmptyState'),
    editor: byId('loadEditorContent'),
    editorEyebrow: byId('loadEditorEyebrow'),
    editorTitle: byId('loadEditorTitle'),
    editorDescription: byId('loadEditorDescription'),
    statusBadge: byId('loadStatusBadge'),
    priorityBadge: byId('loadPriorityBadge'),
    audit: byId('loadAudit'),
    version: byId('loadVersion'),
    updatedAt: byId('loadUpdatedAt'),
    headerForm: byId('loadHeaderForm'),
    externalOrderLabel: byId('externalOrderLabel'),
    externalOrderHelp: byId('externalOrderHelp'),
    headerError: byId('loadHeaderError'),
    targetCamera: byId('targetCameraSelect'),
    targetDock: byId('targetDockSelect'),
    discardNew: byId('discardNewLoadButton'),
    save: byId('saveLoadButton'),
    saveText: byId('saveLoadButtonText'),
    operation: byId('loadOperation'),
    totalFolios: byId('loadTotalFolios'),
    totalCameras: byId('loadTotalCameras'),
    concentration: byId('loadConcentration'),
    atDock: byId('loadAtDock'),
    incidentCount: byId('loadIncidentCount'),
    truckDockPanel: byId('truckDockPanel'),
    truckDockTitle: byId('truckDockTitle'),
    truckDockDetail: byId('truckDockDetail'),
    concentrationMessage: byId('loadConcentrationMessage'),
    concentrationBar: byId('loadConcentrationBar'),
    concentrationTarget: byId('loadConcentrationTarget'),
    concentratedFolios: byId('loadConcentratedFolios'),
    mainCluster: byId('loadMainCluster'),
    distribution: byId('loadDistribution'),
    folioAddSection: byId('folioAddSection'),
    instructions: byId('loadInstructions'),
    instructionCards: byId('loadInstructionCards'),
    instructionPicker: byId('loadInstructionPicker'),
    instructionSelect: byId('loadInstructionSelect'),
    unassignedInstructions: byId('loadUnassignedInstructions'),
    folioInput: byId('folioInput'),
    folioInputCount: byId('folioInputCount'),
    addFolios: byId('addFoliosButton'),
    folioAddTitle: byId('folioAddTitle'),
    folioAddHelp: byId('folioAddHelp'),
    folioErrors: byId('folioErrors'),
    availableFolioSearch: byId('availableFolioSearch'),
    availableFolioSummary: byId('availableFolioSummary'),
    availableFolioList: byId('availableFolioList'),
    availableFolioTableBody: byId('availableFolioTableBody'),
    availableFolioSelectPage: byId('availableFolioSelectPage'),
    availableFolioPageSize: byId('availableFolioPageSize'),
    availableFolioPagination: byId('availableFolioPagination'),
    reloadAvailableFolios: byId('reloadAvailableFoliosButton'),
    folioTableBody: byId('folioTableBody'),
    folioTableHint: byId('folioTableHint'),
    incidentsSection: byId('loadIncidentsSection'),
    incidentsSummary: byId('loadIncidentsSummary'),
    incidentsList: byId('loadIncidentsList'),
    commandBar: byId('loadCommandBar'),
    commandTitle: byId('loadCommandTitle'),
    commandDescription: byId('loadCommandDescription'),
    dispatchDocuments: byId('loadDispatchDocuments'),
    cancel: byId('cancelLoadButton'),
    truckDock: byId('truckDockButton'),
    closeDispatch: byId('closeDispatchButton'),
    publish: byId('publishLoadButton'),
    incidentDialog: byId('incidentResolutionDialog'),
    incidentForm: byId('incidentResolutionForm'),
    incidentContext: byId('incidentResolutionContext'),
    incidentError: byId('incidentResolutionError'),
    replacementPicker: byId('replacementPicker'),
    replacementSearch: byId('replacementSearch'),
    replacementSummary: byId('replacementSummary'),
    replacementList: byId('replacementList'),
    closeDialog: byId('closeDispatchDialog'),
    closeForm: byId('closeDispatchForm'),
    closeContext: byId('closeDispatchContext'),
    closeError: byId('closeDispatchError'),
    closeDestinations: byId('closeDispatchDestinations'),
    closeDestinationRows: byId('closeDispatchDestinationRows'),
    changeDialog: byId('changeFolioDialog'),
    changeForm: byId('changeFolioForm'),
    changeContext: byId('changeFolioContext'),
    changeWarnings: byId('changeFolioWarnings'),
    changeError: byId('changeFolioError'),
    changeSubmit: byId('changeFolioSubmit'),
    returnButton: byId('returnLoadButton'),
    returnDialog: byId('returnLoadDialog'),
    returnForm: byId('returnLoadForm'),
    returnFolios: byId('returnLoadFolios'),
    returnContext: byId('returnLoadContext'),
    returnError: byId('returnLoadError'),
    truckDockDialog: byId('truckDockDialog'),
    truckDockForm: byId('truckDockForm'),
    truckDockSelect: byId('truckDockSelect'),
    truckDockError: byId('truckDockError'),
    releaseDockDialog: byId('releaseDockDialog'),
    releaseDockForm: byId('releaseDockForm'),
    releaseDockContext: byId('releaseDockContext'),
    releaseDockError: byId('releaseDockError'),
    directDialog: byId('directDispatchDialog'),
    directForm: byId('directDispatchForm'),
    directDock: byId('directDockSelect'),
    directSearch: byId('directFolioSearch'),
    directFoliosInput: byId('directFoliosInput'),
    directSelectPage: byId('directSelectPage'),
    directCandidateSummary: byId('directCandidateSummary'),
    directSelectionSummary: byId('directSelectionSummary'),
    directFolioList: byId('directFolioList'),
    directFolioPagination: byId('directFolioPagination'),
    directError: byId('directDispatchError'),
    lateDispatch: byId('lateDispatchButton'),
    lateClose: byId('lateCloseButton'),
    lateDialog: byId('lateDispatchDialog'),
    lateForm: byId('lateDispatchForm'),
    lateDock: byId('lateDockSelect'),
    lateTitle: byId('lateDispatchTitle'),
    lateIntro: byId('lateDispatchIntro'),
    lateError: byId('lateDispatchError'),
    lateFolioErrors: byId('lateDispatchFolioErrors'),
    lateSubmit: byId('lateDispatchSubmit'),
    loading: byId('officeLoading'),
    loadingText: byId('officeLoadingText'),
    toasts: byId('officeToasts'),
};

const keys = {
    token: 'estiba_wms_office_token',
    identity: 'estiba_wms_office_identity',
};

const statusLabels = {
    borrador: 'Borrador',
    pendiente: 'Pendiente',
    en_preparacion: 'En preparación',
    despacho_parcial: 'Despacho parcial',
    en_separacion: 'En separación',
    separada: 'Separada',
    separacion_completa: 'Separación completa',
    despachada: 'En andén',
    cerrada: 'Cerrada',
    retornada: 'Retornada a planta',
    retorno_parcial: 'Retorno parcial',
    cancelada: 'Cancelada',
};

const loadStates = {
    borrador: 'pendiente', pendiente: 'pendiente', en_preparacion: 'en-curso',
    despacho_parcial: 'en-curso', en_separacion: 'en-curso', separada: 'listo',
    separacion_completa: 'listo', despachada: 'en-curso', cerrada: 'listo',
    retornada: 'atencion', retorno_parcial: 'atencion', cancelada: 'bloqueado',
};

const palletStates = {
    pendiente: 'pendiente', con_incidencia: 'atencion', en_anden: 'en-curso',
    cargado: 'listo', despachado: 'listo', descartado: 'bloqueado',
    reemplazado: 'listo', retornado: 'atencion',
};

const incidentTypeLabels = {
    caja_aplastada: 'Caja aplastada',
    zuncho_roto: 'Zuncho roto',
    pallet_mojado: 'Pallet mojado',
    pallet_inestable: 'Pallet inestable',
    folio_ilegible: 'Folio ilegible',
    diferencia_ubicacion: 'Diferencia de ubicación',
    folio_no_encontrado: 'Folio no encontrado',
    retencion_calidad: 'Retención de calidad',
    sector_inaccesible: 'Sector inaccesible',
    otro: 'Otro',
};

const priorityLabels = {
    normal: 'Normal',
    alta: 'Alta',
    urgente: 'Urgente',
};

const state = {
    token: localStorage.getItem(keys.token),
    identity: readJson(keys.identity),
    loads: [],
    cameras: [],
    docks: [],
    availableFolios: [],
    directFolios: [],
    lateOperation: null,
    incidents: [],
    replacements: [],
    loadPagination: emptyPagination(25),
    availablePagination: emptyPagination(10),
    directPagination: emptyPagination(25),
    loadRequestId: 0,
    availableRequestId: 0,
    directRequestId: 0,
    selected: null,
    selectedInstructionId: null,
    selectedIncident: null,
    selectedReplacement: null,
    mode: 'empty',
};

let loadSearchTimer;
let availableSearchTimer;
let replacementSearchTimer;
let directSearchTimer;

class ApiError extends Error {
    constructor(message, status, data = {}) {
        super(message);
        this.name = 'ApiError';
        this.status = status;
        this.data = data;
    }
}

function readJson(key) {
    try {
        return JSON.parse(localStorage.getItem(key) || 'null');
    } catch {
        return null;
    }
}

function emptyPagination(perPage) {
    return {
        currentPage: 1,
        lastPage: 1,
        perPage,
        from: 0,
        to: 0,
        total: 0,
    };
}

function paginationFrom(response, fallbackPerPage) {
    const meta = response?.meta || {};
    return {
        currentPage: Number(meta.current_page || 1),
        lastPage: Math.max(1, Number(meta.last_page || 1)),
        perPage: Number(meta.per_page || fallbackPerPage),
        from: Number(meta.from || 0),
        to: Number(meta.to || 0),
        total: Number(meta.total || 0),
    };
}

function escapeHtml(value) {
    return String(value ?? '')
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#039;');
}

function firstValidationError(errors) {
    if (!errors || Array.isArray(errors)) return null;
    return Object.values(errors).flat().find(Boolean) || null;
}

function errorMessage(data, fallback) {
    return firstValidationError(data?.errors) || data?.message || fallback;
}

async function api(path, options = {}) {
    const headers = new Headers(options.headers || {});
    headers.set('Accept', 'application/json');
    if (state.token) headers.set('Authorization', `Bearer ${state.token}`);
    if (options.body) headers.set('Content-Type', 'application/json');

    let response;
    try {
        response = await fetch(path, { ...options, headers });
    } catch {
        throw new ApiError('No fue posible conectar con Laravel.', 0);
    }

    const data = response.status === 204 ? null : await response.json().catch(() => ({}));
    if (!response.ok) {
        if (response.status === 401 && path !== '/api/acceso-oficina') clearSession();
        throw new ApiError(
            errorMessage(data, 'No fue posible completar la operación.'),
            response.status,
            data,
        );
    }

    return data;
}

function setBusy(active, message = 'Procesando…') {
    elements.loadingText.textContent = message;
    elements.loading.classList.toggle('is-hidden', !active);
    elements.loading.setAttribute('aria-hidden', String(!active));
    elements.app.setAttribute('aria-busy', String(active));
}

function toast(message, error = false) { showOfficeToast(elements.toasts, message, error); }

function persistSession(payload) {
    state.token = payload.token;
    state.identity = payload.usuario;
    localStorage.setItem(keys.token, payload.token);
    localStorage.setItem(keys.identity, JSON.stringify(payload.usuario));
}

function clearSession() {
    state.token = null;
    state.identity = null;
    state.loads = [];
    state.cameras = [];
    state.docks = [];
    state.availableFolios = [];
    state.incidents = [];
    state.replacements = [];
    state.loadPagination = emptyPagination(Number(elements.loadPageSize.value));
    state.availablePagination = emptyPagination(Number(elements.availableFolioPageSize.value));
    state.selected = null;
    state.selectedIncident = null;
    state.selectedReplacement = null;
    state.mode = 'empty';
    localStorage.removeItem(keys.token);
    localStorage.removeItem(keys.identity);
    elements.app.classList.add('is-hidden');
    elements.access.classList.remove('is-hidden');
}

function showApp() {
    elements.access.classList.add('is-hidden');
    elements.app.classList.remove('is-hidden');
    const name = state.identity?.nombre || 'Despachador';
    elements.userName.textContent = name;
    elements.userRole.textContent = statusText(state.identity?.rol || 'oficina');
    elements.initials.textContent = name
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => part[0])
        .join('')
        .toUpperCase();
    elements.camerasNav.classList.remove('is-hidden');
    elements.accessesNav.classList.toggle(
        'is-hidden',
        state.identity?.puede_administrar_accesos !== true,
    );
    elements.managementNav.classList.toggle(
        'is-hidden',
        state.identity?.puede_consultar_panel_gerencial !== true,
    );
    elements.romanaNav.classList.toggle(
        'is-hidden',
        state.identity?.puede_consultar_romana !== true,
    );
    elements.materialsNav.classList.toggle(
        'is-hidden',
        state.identity?.puede_consultar_despachos_materiales !== true,
    );
    elements.prefrioNav.classList.toggle(
        'is-hidden',
        state.identity?.puede_consultar_prefrio !== true,
    );
    const canManage = state.identity?.puede_gestionar_cargas === true;
    elements.newLoad.classList.toggle('is-hidden', !canManage);
    elements.emptyNewLoad.classList.toggle('is-hidden', !canManage);
    elements.directDispatch.classList.toggle(
        'is-hidden',
        !canManage || state.identity?.puede_cerrar_despacho_frigorifico !== true,
    );
    elements.lateDispatch.classList.toggle('is-hidden', !canManage || !canRegularizeDispatch());
}

// Despacho atrasado: solo administración (regularización cuando el camión salió antes de
// consolidar la carga en FoliOS). El servidor vuelve a validar el permiso.
function canRegularizeDispatch(identity = state.identity) {
    return identity?.puede_regularizar_despacho_frigorifico === true;
}

function canLateClose(load, identity = state.identity) {
    return canRegularizeDispatch(identity)
        && Boolean(load)
        && !['cerrada', 'cancelada', 'retornada', 'retorno_parcial'].includes(load.estado)
        && Number(load.total_folios || 0) > 0;
}

function lateDispatchBadge(load) {
    return load?.cierre?.administrativo
        ? '<span class="late-dispatch-badge" data-late-dispatch-badge title="Despacho atrasado registrado por administración">Regularizada</span>'
        : '';
}

function statusText(value) {
    return String(value || '')
        .replaceAll('_', ' ')
        .replace(/^./, (character) => character.toUpperCase());
}

function formatDate(value, fallback = '—') {
    if (!value) return fallback;
    const date = new Date(value);
    if (Number.isNaN(date.getTime())) return fallback;
    return new Intl.DateTimeFormat('es-CL', {
        dateStyle: 'short',
        timeStyle: 'short',
    }).format(date);
}

function canEdit(load) {
    return state.identity?.puede_gestionar_cargas === true
        && ['borrador', 'pendiente'].includes(load?.estado);
}

function canPublish(load) {
    return state.identity?.puede_gestionar_cargas === true
        && load?.estado === 'borrador'
        && load.total_folios >= 1
        && !(load.segregaciones?.length && load.folios_sin_instructivo?.length);
}

const TERMINAL_LOAD_STATES = ['cerrada', 'cancelada', 'retornada', 'retorno_parcial'];

function canCancel(load) {
    return state.identity?.puede_gestionar_cargas === true
        && Boolean(load) && !TERMINAL_LOAD_STATES.includes(load.estado);
}

// Publicada y antes del cierre: oficina puede quitar o cambiar pallets con motivo.
function canAdjust(load) {
    return state.identity?.puede_gestionar_cargas === true
        && Boolean(load) && load.estado !== 'borrador' && !TERMINAL_LOAD_STATES.includes(load.estado);
}

// Faltan pallets por liberar: oficina completa la orden mientras la operación avanza.
function canAddFolios(load) {
    return canEdit(load) || canAdjust(load);
}

function canReturn(load) {
    return state.identity?.puede_gestionar_cargas === true
        && ['cerrada', 'retorno_parcial'].includes(load?.estado);
}

function outOfCamera(folio) {
    return ['en_anden', 'cargado'].includes(folio?.estado_carga);
}

function canResolveIncidents() {
    return state.identity?.puede_resolver_comercialmente_carga === true
        || state.identity?.puede_resolver_reparacion_carga === true;
}

function canCloseDispatch(load, identity = state.identity) {
    return identity?.puede_cerrar_despacho_frigorifico === true
        && load?.estado === 'despachada';
}

function canOpenCloseDispatch(load, identity = state.identity) {
    return canCloseDispatch(load, identity)
        && (!load.salida_restringida_sag || load.puede_completar_destino_cierre === true);
}

function canManageTruckPresence(load) {
    if (state.identity?.puede_gestionar_cargas !== true || !load) return false;
    if (load.camion_en_anden) return load.estado !== 'cerrada';

    return ['pendiente', 'en_preparacion', 'despacho_parcial', 'en_separacion', 'separada', 'separacion_completa']
        .includes(load.estado);
}

function parseFolios(value = elements.folioInput.value) {
    const seen = new Set();

    return String(value)
        .split(/[\s,;]+/)
        .map((folio) => folio.trim())
        .filter((folio) => {
            if (!folio || seen.has(folio)) return false;
            seen.add(folio);
            return true;
        });
}

function parseDirectFolios(value = elements.directFoliosInput.value) {
    const seen = new Set();

    return String(value)
        .split(/[\s,;]+/)
        .map((folio) => folio.trim())
        .filter((folio) => {
            if (!folio || seen.has(folio)) return false;
            seen.add(folio);
            return true;
        });
}

function localDateTimeValue(date = new Date()) {
    const local = new Date(date.getTime() - (date.getTimezoneOffset() * 60_000));
    return local.toISOString().slice(0, 16);
}

function localDateTimeToIso(value) {
    const date = new Date(value);
    return Number.isNaN(date.getTime()) ? null : date.toISOString();
}

function syncDirectFolioInput(folios) {
    elements.directFoliosInput.value = [...new Set(folios)].slice(0, 26).join('\n');
    renderDirectFolios();
}

function remainingFolioSlots(load = state.selected) {
    return availableInstructionSlots(load, state.selectedInstructionId);
}

function loadStatus(load) {
    return officeStatus(statusLabels[load.estado] || statusText(load.estado), loadStates[load.estado], escapeHtml);
}

function priorityClass(priority) {
    return String(priority || 'normal').replaceAll('_', '-');
}

function distributionText(load) {
    const tunnel = (load.folios || []).filter((folio) => !folio.ubicacion && folio.prefrio?.estado === 'en_proceso' && !['en_anden', 'cargado', 'despachado'].includes(folio.estado_carga)).length;
    const unlocated = pendingLocationFolios(load).length;
    const locations = (load.distribucion || [])
        .map((item) => `${item.camara.codigo}: ${item.cantidad}`)
        .join(' · ');
    return [locations, tunnel ? `Prefrío: ${tunnel}` : '', unlocated ? `Por ubicar: ${unlocated}` : ''].filter(Boolean).join(' · ') || 'Sin distribución disponible';
}

function externalNumbers(load) {
    return [...new Set((load.embarque?.numeros_externos || []).filter(Boolean))];
}

function loadReferenceText(load) {
    const external = externalNumbers(load);
    if (load.embarque) {
        return `${load.embarque.codigo} · ${external.length ? `Ext. ${external.join(' / ')}` : 'Sin N.º externo'}`;
    }
    return load.numero_orden_externa ? `Ext. ${load.numero_orden_externa}` : 'Sin N.º externo';
}

function renderPagination(element, pagination, dataAttribute) {
    if (pagination.total === 0) {
        element.innerHTML = '';
        return;
    }

    element.innerHTML = `
        <button data-${dataAttribute}="${pagination.currentPage - 1}" type="button"${pagination.currentPage <= 1 ? ' disabled' : ''}>Anterior</button>
        <span>Página <strong>${pagination.currentPage}</strong> de ${pagination.lastPage}</span>
        <button data-${dataAttribute}="${pagination.currentPage + 1}" type="button"${pagination.currentPage >= pagination.lastPage ? ' disabled' : ''}>Siguiente</button>
    `;
}

function renderCatalog() {
    const loads = state.loads;
    const pagination = state.loadPagination;
    elements.catalogSummary.textContent = pagination.total
        ? `${pagination.from}–${pagination.to} de ${pagination.total} órdenes`
        : '0 órdenes';
    renderPagination(elements.loadPagination, pagination, 'load-page');

    if (!loads.length) {
        elements.list.innerHTML = `
            <div class="empty-state">
                No hay órdenes que coincidan con los filtros actuales.
            </div>
        `;
        return;
    }

    elements.list.innerHTML = loads.map((load) => {
        const selected = state.selected?.id === load.id;
        const truck = load.camion_en_anden;
        return `
            <button class="load-card${selected ? ' is-selected' : ''}" data-load-id="${escapeHtml(load.id)}" type="button">
                <div class="load-card__line load-card__line--main">
                    <span class="load-card__code folios-codigo">${officeCode(load.codigo, escapeHtml, 3)}</span>
                    <span class="load-card__external">${escapeHtml(loadReferenceText(load))}</span>
                    ${loadStatus(load)}${lateDispatchBadge(load)}
                </div>
                <div class="load-card__line load-card__line--detail">
                    <span class="load-card__distribution">${escapeHtml(distributionText(load))}</span>
                    <span class="priority-dot priority-dot--${priorityClass(load.prioridad)}">${escapeHtml(priorityLabels[load.prioridad] || statusText(load.prioridad))}</span>
                    <span class="load-card__count">${truck ? `🚚 ${escapeHtml(truck.anden?.nombre || 'En andén')} · ` : ''}${load.incidencias_abiertas ? `⚠ ${load.incidencias_abiertas} · ` : ''}${load.total_folios} / ${load.total_programado ?? 26}</span>
                </div>
            </button>
        `;
    }).join('');
}

function populateCameraOptions(selectedId = '') {
    elements.targetCamera.innerHTML = [
        '<option value="">Sin cámara objetivo</option>',
        ...state.cameras.map((camera) => {
            const total = Number(camera.ocupacion?.total || 0);
            const occupied = Number(camera.ocupacion?.ocupadas || 0);
            const available = Math.max(0, total - occupied);

            return `
                <option value="${escapeHtml(camera.id)}"${camera.id === selectedId ? ' selected' : ''}>
                    ${escapeHtml(camera.codigo)} · ${escapeHtml(camera.nombre)} · ${available} libres de ${total}
                </option>
            `;
        }),
    ].join('');
}

function populateDockOptions(selectedId = '') {
    elements.targetDock.innerHTML = [
        '<option value="">Sin andén previsto</option>',
        ...state.docks.map((dock) => `
            <option value="${escapeHtml(dock.id)}"${dock.id === selectedId ? ' selected' : ''}>
                ${escapeHtml(dock.codigo)} · ${escapeHtml(dock.nombre)}
            </option>
        `),
    ].join('');
}

function populateDirectDockOptions(selectedId = '') {
    elements.directDock.innerHTML = [
        '<option value="">Selecciona un andén</option>',
        ...state.docks.map((dock) => `
            <option value="${escapeHtml(dock.id)}"${dock.id === selectedId ? ' selected' : ''}>
                ${escapeHtml(dock.codigo)} · ${escapeHtml(dock.nombre)}
            </option>
        `),
    ].join('');
}

function populateTruckDockOptions(selectedId = '') {
    elements.truckDockSelect.innerHTML = [
        '<option value="">Selecciona un andén disponible</option>',
        ...state.docks.map((dock) => {
            const occupied = dock.ocupacion && dock.ocupacion.carga?.id !== state.selected?.id;
            const occupation = occupied
                ? ` · ocupado por ${dock.ocupacion.carga?.codigo || dock.ocupacion.patente}`
                : '';

            return `
                <option value="${escapeHtml(dock.id)}"${dock.id === selectedId ? ' selected' : ''}${occupied ? ' disabled' : ''}>
                    ${escapeHtml(dock.codigo)} · ${escapeHtml(dock.nombre)}${escapeHtml(occupation)}
                </option>
            `;
        }),
    ].join('');
}

function setHeaderDisabled(disabled) {
    for (const field of elements.headerForm.elements) {
        if (field.type !== 'submit' && field.type !== 'button') field.disabled = disabled;
    }
    elements.save.disabled = disabled;
}

function clearFolioErrors() {
    elements.folioErrors.innerHTML = '';
    elements.folioErrors.classList.add('is-hidden');
}

function showFolioErrors(error) {
    const detailed = Array.isArray(error?.data?.errores) ? error.data.errores : [];
    if (!detailed.length) {
        elements.folioErrors.innerHTML = `<strong>No se incorporó ningún folio.</strong><span>${escapeHtml(error.message)}</span>`;
    } else {
        elements.folioErrors.innerHTML = `
            <strong>No se incorporó ningún folio. Corrige el lote y vuelve a intentarlo.</strong>
            <ul>
                ${detailed.map((item) => `
                    <li><b>${escapeHtml(item.folio || 'Folio')}</b><span>${escapeHtml(item.mensaje || item.codigo || 'No asignable')}</span></li>
                `).join('')}
            </ul>
        `;
    }
    elements.folioErrors.classList.remove('is-hidden');
}

function renderAvailableFolios() {
    const selected = new Set(parseFolios());
    const folios = state.availableFolios;
    const pagination = state.availablePagination;

    elements.availableFolioSummary.textContent = pagination.total
        ? `Mostrando ${pagination.from}–${pagination.to} de ${pagination.total} folios disponibles · ${selected.size} seleccionados`
        : '0 folios disponibles';
    renderPagination(elements.availableFolioPagination, pagination, 'available-page');
    elements.availableFolioSelectPage.disabled = folios.length === 0;
    elements.availableFolioSelectPage.checked = folios.length > 0
        && folios.every((folio) => selected.has(folio.numero_folio));
    elements.availableFolioSelectPage.indeterminate = !elements.availableFolioSelectPage.checked
        && folios.some((folio) => selected.has(folio.numero_folio));

    if (!folios.length) {
        elements.availableFolioTableBody.innerHTML = `
            <tr class="available-folios__empty">
                <td colspan="9">${elements.availableFolioSearch.value.trim() ? 'No hay folios que coincidan con la búsqueda.' : 'No existen pallets completos disponibles sin una carga asignada.'}</td>
            </tr>
        `;
        return;
    }

    elements.availableFolioTableBody.innerHTML = folios.map((folio) => {
        const isSelected = selected.has(folio.numero_folio);
        const sag = folio.condicion_sag
            ? `${folio.condicion_sag.codigo} · ${folio.condicion_sag.nombre}`
            : '—';
        return `
            <tr class="${isSelected ? 'is-selected' : ''}">
                <td class="available-folios__check"><input data-available-folio="${escapeHtml(folio.numero_folio)}" type="checkbox" aria-label="Seleccionar ${escapeHtml(folio.numero_folio)}"${isSelected ? ' checked' : ''}></td>
                <td><strong>${escapeHtml(folio.numero_folio)}</strong></td>
                <td><span class="folio-type">${escapeHtml(statusText(folio.tipo_bulto))}</span></td>
                <td><strong>${escapeHtml(folio.variedad || '—')}</strong><small>${escapeHtml(folio.calibre || 'Sin calibre')}</small></td>
                <td><strong>${escapeHtml(folio.marca || '—')}</strong><small>${escapeHtml(folio.exportadora || 'Sin exportadora')}</small></td>
                <td>${escapeHtml(sag)}</td>
                <td><strong class="location-label">${escapeHtml(folio.ubicacion?.camara?.codigo || 'Sin ubicación')}</strong><small>${escapeHtml(folio.ubicacion?.camara?.nombre || 'Pendiente de registro por cámaras')}</small></td>
                <td><span class="location-label">${escapeHtml(folio.ubicacion?.posicion?.etiqueta || 'Por ubicar')}</span></td>
                <td>${escapeHtml(formatDate(folio.fecha_ingreso))}</td>
            </tr>
        `;
    }).join('');
}

function showEmpty() {
    state.mode = 'empty';
    state.selected = null;
    elements.empty.classList.remove('is-hidden');
    elements.editor.classList.add('is-hidden');
    renderCatalog();
}

function startNew() {
    state.mode = 'new';
    state.selected = null;
    elements.empty.classList.add('is-hidden');
    elements.editor.classList.remove('is-hidden');
    elements.operation.classList.add('is-hidden');
    elements.audit.classList.add('is-hidden');
    elements.discardNew.classList.remove('is-hidden');
    elements.headerForm.reset();
    populateCameraOptions();
    populateDockOptions();
    elements.headerError.textContent = '';
    elements.editorEyebrow.textContent = 'NUEVA ORDEN';
    elements.editorTitle.classList.remove('folios-codigo');
    elements.editorTitle.textContent = 'Nuevo borrador';
    elements.editorDescription.textContent = 'Crea el encabezado y luego incorpora los folios.';
    elements.externalOrderLabel.textContent = 'Número de orden externa';
    elements.externalOrderHelp.textContent = 'Referencia informada por el cliente.';
    elements.statusBadge.innerHTML = officeStatus('Sin guardar', 'pendiente', escapeHtml);
    elements.priorityBadge.classList.add('is-hidden');
    elements.saveText.textContent = 'Crear borrador';
    setHeaderDisabled(false);
    clearFolioErrors();
    renderCatalog();
    elements.headerForm.elements.numero_orden_externa.focus();
}

function pendingLocationFolios(load) {
    return (load.folios || []).filter((folio) => !folio.ubicacion
        && folio.prefrio?.estado !== 'en_proceso'
        && !['en_anden', 'cargado', 'despachado'].includes(folio.estado_carga));
}

function renderDistribution(load) {
    const tunnel = (load.folios || []).filter((folio) => !folio.ubicacion && folio.prefrio?.estado === 'en_proceso' && !['en_anden', 'cargado', 'despachado'].includes(folio.estado_carga)).length;
    const unlocated = pendingLocationFolios(load).length;
    if (!load.distribucion?.length && !tunnel && !unlocated) {
        elements.distribution.innerHTML = '<span class="distribution-empty">Sin folios asignados</span>';
        return;
    }

    elements.distribution.innerHTML = (load.distribucion || []).map((item) => `
        <span class="distribution-chip">
            <b>${escapeHtml(item.camara.codigo)}</b>
            <span>${escapeHtml(item.camara.nombre)}</span>
            <strong>${item.cantidad}</strong>
        </span>
    `).join('') + (tunnel ? `<span class="distribution-chip"><b>PREFRÍO</b><span>En túnel</span><strong>${tunnel}</strong></span>` : '')
        + (unlocated ? `<span class="distribution-chip"><b>POR UBICAR</b><span>Pendiente de cámaras</span><strong>${unlocated}</strong></span>` : '');
}

function renderConcentration(load) {
    const progress = load.progreso || {};
    const percentage = Math.max(0, Math.min(100, Number(progress.porcentaje || 0)));
    const total = Number(progress.total || load.total_folios || 0);
    const concentrated = Number(progress.concentrados || 0);
    const missing = Number(progress.faltantes || 0);
    const atDock = Number(progress.en_anden || 0);
    const threshold = progress.umbral_porcentaje ?? 80;

    elements.concentration.textContent = `${percentage}%`;
    elements.atDock.textContent = `${atDock} / ${total}`;
    elements.incidentCount.textContent = String(load.incidencias_abiertas || 0);
    elements.concentrationBar.innerHTML = palletCells(total, concentrated);
    elements.concentrationTarget.textContent = total ? `Umbral ${threshold}%` : '';
    elements.concentratedFolios.textContent = `${concentrated} de ${total} concentrados`;

    if (total === 0) {
        elements.concentrationMessage.textContent = 'La carga todavía no posee folios vigentes.';
    } else if (atDock === total) {
        elements.concentrationMessage.textContent = 'Todos los folios se encuentran en andén. La salida documental ya puede confirmarse.';
    } else if (progress.cumple_umbral) {
        elements.concentrationMessage.textContent = missing
            ? `Cumple el umbral del ${threshold}%. Faltan ${missing} ${missing === 1 ? 'pallet' : 'pallets'} por incorporar al grupo principal.`
            : 'La carga está completamente concentrada.';
    } else {
        elements.concentrationMessage.textContent = `Faltan ${missing} ${missing === 1 ? 'pallet' : 'pallets'} para alcanzar una concentración operacional suficiente.`;
    }

    const dependencies = loadReceptionDependencies(progress, Boolean(load.camion_en_anden));
    if (dependencies) elements.concentrationMessage.textContent += ` ${dependencies}`;
    const cluster = progress.grupo_principal;
    elements.mainCluster.textContent = load.segregaciones?.length > 1 ? `Avance por instructivo · ${load.segregaciones.length} segregaciones` : cluster
        ? loadClusterLocation(cluster)
        : (atDock ? `${atDock} ${atDock === 1 ? 'folio enviado' : 'folios enviados'} a andén` : 'Sin grupo físico principal');
}

function renderIncidents() {
    const incidents = state.incidents;
    const open = incidents.filter((incident) => incident.estado === 'abierta').length;
    elements.incidentsSummary.textContent = incidents.length
        ? `${open} abiertas · ${incidents.length} registradas`
        : 'Sin incidencias registradas';

    if (!incidents.length) {
        elements.incidentsList.innerHTML = '<div class="incident-empty">No se han reportado incidencias físicas para esta carga.</div>';
        return;
    }

    elements.incidentsList.innerHTML = incidents.map((incident) => {
        const openIncident = incident.estado === 'abierta';
        const location = incident.ubicacion_reportada;
        const locationText = location?.camara?.codigo && location?.posicion?.etiqueta
            ? `${location.camara.codigo} · ${location.posicion.etiqueta}`
            : 'Ubicación no disponible';
        return `
            <article class="incident-card${openIncident ? ' is-open' : ''}">
                <div class="incident-card__status"><span>${openIncident ? 'ABIERTA' : 'RESUELTA'}</span><time>${escapeHtml(formatDate(incident.reportada_at))}</time></div>
                <div class="incident-card__body">
                    <div><strong>${escapeHtml(incident.folio?.numero_folio || 'Folio')}</strong><span>${escapeHtml(incidentTypeLabels[incident.tipo] || statusText(incident.tipo))}</span></div>
                    <p>${escapeHtml(incident.descripcion || 'Sin descripción adicional.')}</p>
                    <small>${escapeHtml(locationText)} · Reportó ${escapeHtml(incident.reportado_por?.nombre || 'operación')}</small>
                    ${incident.tipo_resolucion ? `<small class="incident-resolution">${escapeHtml(statusText(incident.tipo_resolucion))}${incident.resuelta_por?.nombre ? ` · ${escapeHtml(incident.resuelta_por.nombre)}` : ''}</small>` : ''}
                </div>
                ${openIncident && canResolveIncidents() ? `<button class="secondary-button" data-resolve-incident="${escapeHtml(incident.id)}" type="button">Resolver incidencia</button>` : ''}
            </article>
        `;
    }).join('');
}

function renderInstructions(load) {
    const groups = load.segregaciones || [];
    const selected = selectedInstruction(load, state.selectedInstructionId);
    state.selectedInstructionId = selected?.id || null;
    elements.instructions.classList.toggle('is-hidden', !groups.length);
    elements.instructionPicker.classList.toggle('is-hidden', !groups.length);
    elements.instructionSelect.innerHTML = '<option value="">Selecciona un instructivo</option>' + groups.map((group) =>
        `<option value="${escapeHtml(group.id)}"${group.id === selected?.id ? ' selected' : ''}>${escapeHtml(instructionLabel(group))} · ${group.pallets_asignados} / ${group.pallets_programados ?? 'sin cantidad'} pallets${group.booking ? ` · Booking ${escapeHtml(group.booking)}` : ''}</option>`).join('');
    elements.instructionCards.innerHTML = groups.map((group) => {
        const progress = group.progreso || {};
        return `<article class="instruction-card${group.id === selected?.id ? ' is-selected' : ''}">
            <h3>${escapeHtml(instructionLabel(group))}</h3>
            <p>${escapeHtml(group.recibidor || 'Sin recibidor')} · Booking ${escapeHtml(group.booking || 'sin informar')}</p>
            <strong>${group.pallets_asignados} / ${group.pallets_programados ?? '—'} pallets</strong>
            <span>${group.cajas_programadas == null ? 'Cajas sin programar' : `${group.cajas_programadas} cajas programadas`}</span>
            <span>${group.pallets_pendientes == null ? 'Pallets sin programar' : `${group.pallets_pendientes} pallets por asignar`} · ${progress.porcentaje || 0}% concentrado</span>
            <span>${progress.en_anden || 0} en andén · ${progress.cargados || 0} cargados</span>
            ${canAddFolios(load) ? `<button class="secondary-button" data-select-instruction="${escapeHtml(group.id)}" type="button" aria-pressed="${group.id === selected?.id}">Preparar ${escapeHtml(instructionLabel(group))}</button>` : ''}
        </article>`;
    }).join('');
    const unassigned = load.folios_sin_instructivo?.length || 0;
    elements.unassignedInstructions.textContent = unassigned
        ? `${unassigned} pallets sin instructivo. Asígnalos desde el detalle de folios antes de publicar la orden.` : '';
}

function renderFolios(load) {
    if (!load.folios?.length) {
        elements.folioTableBody.innerHTML = `
            <tr class="folio-empty-row">
                <td colspan="7">Todavía no hay folios asignados a esta orden.</td>
            </tr>
        `;
        return;
    }

    const editable = canEdit(load);
    const adjustable = canAdjust(load);
    elements.folioTableBody.innerHTML = groupedLoadFolios(load).filter((group) => group.folios.length).map(({ instruction, folios }) => {
        const heading = load.segregaciones?.length ? `<tr class="instruction-folio-heading"><th colspan="7" scope="colgroup">${escapeHtml(instruction ? instructionLabel(instruction) : 'Sin instructivo')} · ${folios.length} pallets${instruction?.booking ? ` · Booking ${escapeHtml(instruction.booking)}` : ''}</th></tr>` : '';
        return heading + folios.map((folio) => {
        const location = folio.estado_carga === 'despachado' ? 'Despachado'
            : folio.estado_carga === 'retornado' ? 'Retornado a planta'
            : folio.estado_carga === 'en_anden' ? 'En andén'
                : folio.estado_carga === 'cargado' ? 'Cargado en camión'
                : folio.ubicacion ? `En cámara ${folio.ubicacion.camara.codigo} · ${folio.ubicacion.posicion.etiqueta}`
                    : folio.prefrio?.estado === 'aprobado' ? `Prefrío aprobado · por ubicar`
                        : folio.prefrio?.estado === 'en_proceso' ? `En túnel ${folio.prefrio.tunel} · prefrío en curso`
                            : folio.estado_operacional === 'pendiente_prefrio' ? 'Pendiente de prefrío'
                                : 'Por ubicar · pendiente de cámaras';
        return `
            <tr>
                <td><span class="folios-codigo">${officeCode(folio.numero_folio, escapeHtml)}</span><small>${escapeHtml(statusText(folio.estado_operacional || '—'))}</small></td>
                <td>${escapeHtml(statusText(folio.tipo_bulto || '—'))}</td>
                <td class="folio-boxes">${folio.cantidad_cajas == null ? 'Sin dato' : escapeHtml(new Intl.NumberFormat('es-CL').format(folio.cantidad_cajas))}</td>
                <td>${officeStatus(statusText(folio.estado_carga || 'pendiente'), palletStates[folio.estado_carga], escapeHtml)}</td>
                <td><span class="location-label">${escapeHtml(location)}</span></td>
                <td>${escapeHtml(formatDate(folio.asignado_at))}</td>
                <td class="folio-action-cell">
                    ${editable && load.segregaciones?.length && (load.segregaciones.length > 1 || !folio.instructivo_embarque_id) ? `<select data-segregate-folio="${escapeHtml(folio.numero_folio)}" aria-label="Instructivo de ${escapeHtml(folio.numero_folio)}"><option value="" disabled${!folio.instructivo_embarque_id ? ' selected' : ''}>Asignar instructivo</option>${load.segregaciones.map((group) => `<option value="${escapeHtml(group.id)}"${group.id === folio.instructivo_embarque_id ? ' selected' : ''}>${escapeHtml(instructionLabel(group))}</option>`).join('')}</select>` : ''}
                    ${(editable || adjustable) && folio.estado_carga !== 'despachado' ? `<button class="folio-remove" data-remove-folio="${escapeHtml(folio.id)}" data-folio-number="${escapeHtml(folio.numero_folio)}" data-folio-state="${escapeHtml(folio.estado_carga)}" type="button">Quitar</button>` : ''}
                    ${adjustable && folio.estado_carga !== 'despachado' ? `<button class="folio-remove folio-change" data-change-folio="${escapeHtml(folio.id)}" data-folio-number="${escapeHtml(folio.numero_folio)}" data-folio-state="${escapeHtml(folio.estado_carga)}" type="button">Cambiar</button>` : ''}
                </td>
            </tr>
        `;
        }).join('');
    }).join('');
}

const dispatchDocumentLabels = {
    numero_guia: 'Número de guía',
    orden_embarque: 'Orden de embarque',
    booking: 'Booking',
    sps: 'SPS',
    dus: 'DUS',
    sello_sag: 'Sello SAG',
    contenedor: 'Número de contenedor',
    destino: 'Destino',
    puerto_embarque: 'Puerto de embarque',
};

function renderCommands(load) {
    const confirmed = load.cierre?.datos_embarque || {};
    const documents = Object.entries(dispatchDocumentLabels).filter(([key]) => confirmed[key]);
    elements.dispatchDocuments.classList.toggle('is-hidden', !documents.length);
    elements.dispatchDocuments.innerHTML = documents.map(([key, label]) =>
        `<div><dt>${label}</dt><dd>${escapeHtml(confirmed[key])}</dd></div>`
    ).join('');
    const editable = canEdit(load);
    const draft = load.estado === 'borrador';
    const pending = load.estado === 'pendiente';

    elements.folioAddSection.classList.toggle('is-hidden', !canAddFolios(load));
    const inProgress = canAddFolios(load) && !['borrador', 'pendiente'].includes(load.estado);
    elements.folioAddTitle.textContent = inProgress ? 'Completar la orden' : 'Agregar folios';
    elements.folioAddHelp.textContent = inProgress
        ? 'La operación ya está en curso. Los pallets que agregues quedan pendientes y la tablet los recibe como tarea nueva; si la carga estaba despachada, vuelve a despacho parcial hasta que salgan.'
        : 'Pega o escanea uno o varios folios, separados por salto de línea, coma o punto y coma. El lote completo se rechaza si uno presenta problemas.';
    elements.cancel.classList.toggle('is-hidden', !canCancel(load));
    elements.publish.classList.toggle('is-hidden', !draft);
    elements.closeDispatch.classList.toggle('is-hidden', !canCloseDispatch(load));
    elements.closeDispatch.disabled = !canOpenCloseDispatch(load);
    elements.lateClose.classList.toggle('is-hidden', !canLateClose(load));
    elements.returnButton.classList.toggle('is-hidden', !canReturn(load));
    elements.truckDock.classList.toggle('is-hidden', !canManageTruckPresence(load));
    elements.truckDock.textContent = load.camion_en_anden ? 'Liberar andén' : 'Camión en andén';
    elements.truckDock.classList.toggle('danger-button', Boolean(load.camion_en_anden));
    elements.truckDock.classList.toggle('secondary-button', !load.camion_en_anden);
    elements.publish.disabled = !canPublish(load);

    if (draft) {
        elements.commandTitle.textContent = load.total_folios
            ? 'Borrador listo para revisión'
            : 'Borrador sin folios';
        elements.commandDescription.textContent = load.total_folios
            ? 'Al publicar, la orden aparecerá en la operación y en el plano de estiba.'
            : 'Agrega al menos un folio para habilitar la publicación.';
        elements.folioTableHint.textContent = 'El borrador todavía no es visible para el camarero.';
    } else if (pending) {
        elements.commandTitle.textContent = 'Orden publicada y todavía editable';
        elements.commandDescription.textContent = 'Podrás modificarla hasta que la operación inicie la separación.';
        elements.folioTableHint.textContent = 'Esta orden ya está disponible para la operación.';
    } else if (load.estado === 'despachada') {
        const loaded = Number(load.progreso?.cargados || 0);
        const total = Number(load.total_folios || 0);
        elements.commandTitle.textContent = loaded >= total && total
            ? 'Carga completa en el camión'
            : `Carga en andén · ${loaded} de ${total} cargados`;
        elements.commandDescription.textContent = loaded >= total && total
            ? 'Registra patente y conductor para cerrar el despacho.'
            : 'La tablet del andén registra cada pallet al subirlo. Registra patente y conductor cuando el vehículo haya sido cargado.';
        elements.folioTableHint.textContent = 'Los folios ya salieron de las cámaras y esperan el cierre documental.';
    } else if (['retornada', 'retorno_parcial'].includes(load.estado)) {
        const back = (load.folios || []).filter((folio) => folio.estado_carga === 'retornado').length;
        elements.commandTitle.textContent = load.estado === 'retornada'
            ? `Carga retornada a planta · ${back} pallets`
            : `Retorno parcial · ${back} de ${load.total_folios} pallets volvieron`;
        elements.commandDescription.textContent = `${load.retorno?.motivo || 'Sin motivo'} · llegada ${formatDate(load.retorno?.retornada_at)}. Los pallets quedan pendientes de reingreso a cámara.`;
        elements.folioTableHint.textContent = 'Los pallets retornados conservan su folio y vuelven a cámara con una tarea del planificador.';
    } else if (load.estado === 'cerrada') {
        elements.commandTitle.textContent = `Despacho cerrado · ${load.cierre?.patente || 'sin patente'}`;
        elements.commandDescription.textContent = [
            load.cierre?.administrativo ? `Regularizada por ${load.cierre?.cerrada_por?.nombre || 'administración'}: ${load.cierre?.motivo_administrativo || 'sin motivo'}` : null,
            `${load.cierre?.conductor || 'Conductor no informado'} · salida física ${formatDate(load.cierre?.cerrada_at)} · registro ${formatDate(load.cierre?.registrada_at)}`,
        ].filter(Boolean).join(' · ');
        elements.folioTableHint.textContent = load.modalidad_salida === 'directa_prefrio'
            ? 'Registro histórico de salida directa desde Prefrío, sin ubicación ficticia.'
            : 'Registro histórico de los folios despachados.';
    } else if (canAddFolios(load)) {
        const pendingPallets = Math.max(0, Number(load.total_programado || 0) - Number(load.total_folios || 0));
        elements.commandTitle.textContent = statusLabels[load.estado] || statusText(load.estado);
        elements.commandDescription.textContent = pendingPallets
            ? `La operación avanza con lo asignado. Faltan ${pendingPallets} ${pendingPallets === 1 ? 'pallet' : 'pallets'} por asignar: agrégalos cuando el cliente los libere.`
            : 'La operación avanza con lo asignado. Puedes agregar, quitar o cambiar pallets hasta el cierre.';
        elements.folioTableHint.textContent = 'Puedes agregar los pallets faltantes; para quitar o cambiar uno se pide el motivo.';
    } else {
        elements.commandTitle.textContent = statusLabels[load.estado] || statusText(load.estado);
        elements.commandDescription.textContent = 'El encabezado y los folios quedan en modo de consulta.';
        elements.folioTableHint.textContent = 'La orden no admite modificaciones en su estado actual.';
    }
}

function renderTruckPresence(load) {
    const presence = load.camion_en_anden;
    elements.truckDockPanel.classList.toggle('is-hidden', !presence);
    if (!presence) return;

    const dock = presence.anden?.nombre || presence.anden?.codigo || 'andén';
    elements.truckDockTitle.innerHTML = `${officePlate(presence.patente, escapeHtml)} · ${escapeHtml(dock)}`;
    elements.truckDockDetail.textContent = [
        `Llegada ${formatDate(presence.ingresada_at)}`,
        presence.conductor ? `conductor ${presence.conductor}` : null,
        'el WMS prioriza sus pallets completos directamente a este andén',
    ].filter(Boolean).join(' · ');
}

function renderSelected(load) {
    if (state.selected?.id !== load.id) state.selectedInstructionId = null;
    state.mode = 'detail';
    state.selected = load;
    elements.empty.classList.add('is-hidden');
    elements.editor.classList.remove('is-hidden');
    elements.operation.classList.remove('is-hidden');
    elements.audit.classList.remove('is-hidden');
    elements.discardNew.classList.add('is-hidden');
    elements.headerError.textContent = '';
    clearFolioErrors();

    const editable = canEdit(load);
    elements.editorEyebrow.textContent = load.estado === 'borrador' ? 'ORDEN EN PREPARACIÓN' : 'ORDEN DE CARGA';
    elements.editorTitle.classList.add('folios-codigo');
    elements.editorTitle.innerHTML = officeCode(load.codigo, escapeHtml, 3);
    let sag = document.getElementById('loadSagAlerts');
    if (!sag) { sag = document.createElement('div'); sag.id = 'loadSagAlerts'; elements.editorTitle.parentElement.append(sag); }
    sag.innerHTML = sagLotAlertsHtml(load.alertas_sag || []);
    const linkedShipment = Boolean(load.embarque);
    const linkedExternalNumbers = externalNumbers(load);
    elements.editorDescription.textContent = linkedShipment
        ? `Embarque interno ${load.embarque.codigo} · ${linkedExternalNumbers.length ? `N.º externo ${linkedExternalNumbers.join(' / ')}` : 'sin N.º externo informado'}`
        : (load.numero_orden_externa ? `N.º externo ${load.numero_orden_externa}` : 'Sin número externo asociado.');
    elements.statusBadge.innerHTML = loadStatus(load);
    elements.priorityBadge.className = `priority-badge priority-badge--${priorityClass(load.prioridad)}`;
    elements.priorityBadge.textContent = priorityLabels[load.prioridad] || statusText(load.prioridad);
    elements.version.textContent = `#${load.version}`;
    elements.updatedAt.textContent = formatDate(load.updated_at);

    elements.externalOrderLabel.textContent = linkedShipment ? 'N.º externo del cliente' : 'Número de orden externa';
    elements.externalOrderHelp.textContent = linkedShipment
        ? `Se administra en los instructivos del embarque interno ${load.embarque.codigo}.`
        : 'Referencia informada por el cliente.';
    elements.headerForm.elements.numero_orden_externa.value = linkedShipment
        ? linkedExternalNumbers.join(' / ')
        : (load.numero_orden_externa || '');
    elements.headerForm.elements.prioridad.value = load.prioridad || 'normal';
    elements.headerForm.elements.observacion.value = load.observacion || '';
    populateCameraOptions(load.camara_objetivo?.id || '');
    populateDockOptions(load.anden_previsto?.id || '');
    elements.saveText.textContent = editable ? 'Guardar encabezado' : 'Solo lectura';
    setHeaderDisabled(!editable);
    elements.headerForm.elements.numero_orden_externa.disabled = !editable || linkedShipment;

    elements.totalFolios.textContent = `${load.total_folios} / ${load.total_programado ?? 26}`;
    elements.totalCameras.textContent = String(load.distribucion?.length || 0);
    renderConcentration(load);
    renderTruckPresence(load);
    renderDistribution(load);
    renderInstructions(load);
    renderFolios(load);
    renderIncidents();
    renderCommands(load);
    elements.folioInput.value = '';
    updateFolioInputCount();
    renderAvailableFolios();
    renderCatalog();
}

function syncLoad(load) {
    const index = state.loads.findIndex((item) => item.id === load.id);
    if (index === -1) state.loads.unshift(load);
    else state.loads[index] = load;
    renderSelected(load);
}

async function loadCatalog(page = state.loadPagination.currentPage) {
    const requestId = ++state.loadRequestId;
    const params = new URLSearchParams({
        page: String(page),
        per_page: elements.loadPageSize.value,
    });
    const query = elements.search.value.trim();
    const status = elements.statusFilter.value;
    if (query) params.set('q', query);
    if (status) params.set('estado', status);
    if (elements.incidentFilter.checked) params.set('solo_con_incidencias', '1');

    const response = await api(`/api/cargas?${params}`);
    if (requestId !== state.loadRequestId) return;

    const pagination = paginationFrom(response, Number(elements.loadPageSize.value));
    if (pagination.currentPage > pagination.lastPage) {
        await loadCatalog(pagination.lastPage);
        return;
    }

    state.loads = response.data;
    state.loadPagination = pagination;
    renderCatalog();
}

async function loadCameras() {
    const response = await api('/api/camaras');
    state.cameras = response.data;
    populateCameraOptions(state.selected?.camara_objetivo?.id || '');
}

async function loadDocks() {
    const response = await api('/api/andenes');
    state.docks = response.data;
    populateDockOptions(state.selected?.anden_previsto?.id || '');
    populateDirectDockOptions();
    populateTruckDockOptions(state.selected?.camion_en_anden?.anden?.id || '');
}

async function loadIncidents(loadId) {
    if (!loadId) {
        state.incidents = [];
        renderIncidents();
        return;
    }

    const params = new URLSearchParams({ carga_id: loadId, per_page: '50' });
    const response = await api(`/api/cargas/incidencias?${params}`);
    state.incidents = response.data;
    renderIncidents();
}

async function loadAvailableFolios(page = state.availablePagination.currentPage) {
    const requestId = ++state.availableRequestId;
    const params = new URLSearchParams({
        page: String(page),
        per_page: elements.availableFolioPageSize.value,
    });
    const query = elements.availableFolioSearch.value.trim();
    if (query) params.set('q', query);

    const response = await api(`/api/cargas/folios-disponibles?${params}`);
    if (requestId !== state.availableRequestId) return;

    const pagination = paginationFrom(response, Number(elements.availableFolioPageSize.value));
    if (pagination.currentPage > pagination.lastPage) {
        await loadAvailableFolios(pagination.lastPage);
        return;
    }

    state.availableFolios = response.data;
    state.availablePagination = pagination;
    renderAvailableFolios();
}

function renderDirectFolios() {
    const selected = new Set(parseDirectFolios());
    const folios = state.directFolios;
    const pagination = state.directPagination;

    elements.directSelectionSummary.textContent = `${selected.size} seleccionados · máximo 26`;
    elements.directCandidateSummary.textContent = pagination.total
        ? `Mostrando ${pagination.from}–${pagination.to} de ${pagination.total} disponibles`
        : '0 folios disponibles';
    renderPagination(elements.directFolioPagination, pagination, 'direct-page');

    elements.directSelectPage.disabled = folios.length === 0;
    elements.directSelectPage.checked = folios.length > 0
        && folios.every((folio) => selected.has(folio.numero_folio));
    elements.directSelectPage.indeterminate = !elements.directSelectPage.checked
        && folios.some((folio) => selected.has(folio.numero_folio));

    if (!folios.length) {
        elements.directFolioList.innerHTML = `
            <div class="direct-folio-empty">
                ${elements.directSearch.value.trim()
                    ? 'No hay folios que coincidan con la búsqueda.'
                    : 'No existen folios aprobados en Prefrío, sin ubicación y disponibles para despacho.'}
            </div>
        `;
        return;
    }

    elements.directFolioList.innerHTML = folios.map((folio) => {
        const selectedOnPage = selected.has(folio.numero_folio);
        const sag = folio.condicion_sag
            ? `${folio.condicion_sag.codigo} · ${folio.condicion_sag.nombre}`
            : 'Sin condición SAG';
        return `
            <label class="direct-folio-item">
                <input data-direct-folio="${escapeHtml(folio.numero_folio)}" type="checkbox"${selectedOnPage ? ' checked' : ''}>
                <span class="direct-folio-item__identity">
                    <strong>${escapeHtml(folio.numero_folio)}</strong>
                    <small>${escapeHtml(statusText(folio.tipo_bulto))}</small>
                </span>
                <span class="direct-folio-item__detail">
                    <span>${escapeHtml(folio.variedad || 'Sin variedad')} · ${escapeHtml(folio.calibre || 'Sin calibre')} · ${escapeHtml(folio.marca || 'Sin marca')}</span>
                    <small>${escapeHtml(sag)} · Prefrío ${escapeHtml(folio.prefrio?.codigo || 'aprobado')} · ${escapeHtml(formatDate(folio.prefrio?.finalizado_at))}</small>
                </span>
            </label>
        `;
    }).join('');
}

async function loadDirectFolios(page = state.directPagination.currentPage) {
    const requestId = ++state.directRequestId;
    const params = new URLSearchParams({
        page: String(page),
        per_page: '25',
    });
    const query = elements.directSearch.value.trim();
    if (query) params.set('q', query);

    const response = await api(`/api/cargas/folios-salida-directa-prefrio?${params}`);
    if (requestId !== state.directRequestId) return;

    const pagination = paginationFrom(response, 25);
    if (pagination.currentPage > pagination.lastPage) {
        await loadDirectFolios(pagination.lastPage);
        return;
    }

    state.directFolios = response.data;
    state.directPagination = pagination;
    renderDirectFolios();
}

async function openDirectDispatchDialog() {
    elements.directForm.reset();
    elements.directError.textContent = '';
    elements.directSearch.value = '';
    elements.directFoliosInput.value = '';
    elements.directForm.elements.ocurrido_at.value = localDateTimeValue();
    populateDirectDockOptions();
    state.directFolios = [];
    state.directPagination = emptyPagination(25);
    elements.directCandidateSummary.textContent = 'Cargando folios…';
    elements.directFolioList.innerHTML = '<div class="direct-folio-empty">Buscando folios disponibles…</div>';
    elements.directDialog.showModal();

    try {
        await loadDirectFolios(1);
        elements.directSearch.focus();
    } catch (error) {
        elements.directError.textContent = error.message;
        elements.directCandidateSummary.textContent = 'No fue posible cargar los folios.';
    }
}

async function loadInitialData() {
    const requests = [loadCatalog(1), loadCameras(), loadDocks()];
    if (state.identity?.puede_gestionar_cargas === true) {
        requests.push(loadAvailableFolios(1));
    }
    await Promise.all(requests);
}

async function selectLoad(id, { busy = true } = {}) {
    if (busy) setBusy(true, 'Cargando orden…');
    try {
        const [response, incidents] = await Promise.all([
            api(`/api/cargas/${encodeURIComponent(id)}`),
            api(`/api/cargas/incidencias?carga_id=${encodeURIComponent(id)}&per_page=50`),
        ]);
        state.incidents = incidents.data;
        syncLoad(response.data);
    } catch (error) {
        toast(error.message, true);
    } finally {
        if (busy) setBusy(false);
    }
}

async function openRequestedLoad() {
    const url = new URL(window.location.href);
    const id = url.searchParams.get('carga');
    if (!id || !/^[a-z0-9-]{1,64}$/i.test(id)) return;
    const requestClose = url.searchParams.get('accion') === 'cerrar';
    if (requestClose) {
        url.searchParams.delete('accion');
        window.history.replaceState(window.history.state, '', url);
    }
    await selectLoad(id, { busy: false });
    if (!requestClose || state.selected?.id !== id) return;
    const { usuario } = await api('/api/acceso-oficina');
    const load = state.selected;
    if (load?.id === id && canOpenCloseDispatch(load, usuario) && !load.incidencias_abiertas) {
        await openCloseDialog();
    } else {
        toast('Esta carga no está disponible para cerrar. Revisa su estado.', true);
    }
}

async function recoverConflict(error) {
    if (error.status !== 409 || !state.selected?.id) return false;
    const id = state.selected.id;
    toast('La orden cambió en otra sesión. Recargamos la versión más reciente.', true);
    await selectLoad(id, { busy: false });
    await loadAvailableFolios(state.availablePagination.currentPage);
    elements.headerError.textContent = 'La acción no se guardó porque otra persona había modificado la orden. Revisa los datos actualizados y vuelve a intentarlo.';
    return true;
}

function loadPayload(includeVersion = false) {
    const form = new FormData(elements.headerForm);
    const payload = {
        numero_orden_externa: state.selected?.embarque
            ? null
            : (String(form.get('numero_orden_externa') || '').trim() || null),
        prioridad: form.get('prioridad') || 'normal',
        camara_objetivo_id: form.get('camara_objetivo_id') || null,
        anden_previsto_id: form.get('anden_previsto_id') || null,
        observacion: String(form.get('observacion') || '').trim() || null,
    };
    if (includeVersion) payload.version_esperada = state.selected.version;
    return payload;
}

function updateFolioInputCount() {
    const count = parseFolios().length;
    const remaining = remainingFolioSlots();
    const exceedsCapacity = state.mode === 'detail' && count > remaining;
    const countLabel = `${count} ${count === 1 ? 'folio único detectado' : 'folios únicos detectados'}`;

    elements.folioInputCount.textContent = exceedsCapacity
        ? `${countLabel} · solo ${remaining} ${remaining === 1 ? 'cupo disponible' : 'cupos disponibles'}`
        : countLabel;
    elements.folioInputCount.classList.toggle('is-error', exceedsCapacity);
    const missingInstruction = state.selected?.segregaciones?.length && !selectedInstruction(state.selected, state.selectedInstructionId);
    if (missingInstruction) elements.folioInputCount.textContent = `${countLabel} · selecciona un instructivo`;
    elements.addFolios.disabled = count === 0 || exceedsCapacity || Boolean(missingInstruction);
}

function renderReplacementCandidates() {
    elements.replacementSummary.textContent = state.replacements.length
        ? `${state.replacements.length} folios equivalentes disponibles`
        : 'No hay folios equivalentes disponibles.';

    elements.replacementList.innerHTML = state.replacements.length
        ? state.replacements.map((folio) => {
            const selected = state.selectedReplacement?.id === folio.id;
            return `
                <button class="replacement-item${selected ? ' is-selected' : ''}" data-replacement-id="${escapeHtml(folio.id)}" type="button">
                    <span><strong>${escapeHtml(folio.numero_folio)}</strong><small>${escapeHtml(folio.variedad || 'Sin variedad')} · ${escapeHtml(folio.calibre || 'Sin calibre')}</small></span>
                    <span><b>${escapeHtml(folio.ubicacion?.camara?.codigo || '—')}</b><small>${escapeHtml(folio.ubicacion?.posicion?.etiqueta || 'Sin ubicación')}</small></span>
                </button>
            `;
        }).join('')
        : '<div class="replacement-empty">Prueba otra búsqueda o coordina el despacho parcial.</div>';
}

async function loadReplacementCandidates() {
    const originalId = state.selectedIncident?.folio?.id;
    if (!originalId) return;
    const params = new URLSearchParams({ equivalente_a: originalId, per_page: '25' });
    const query = elements.replacementSearch.value.trim();
    if (query) params.set('q', query);
    elements.replacementSummary.textContent = 'Buscando equivalencias…';
    const response = await api(`/api/cargas/folios-disponibles?${params}`);
    state.replacements = response.data;
    if (!state.replacements.some((folio) => folio.id === state.selectedReplacement?.id)) {
        state.selectedReplacement = null;
    }
    renderReplacementCandidates();
}

function openIncidentDialog(incident) {
    state.selectedIncident = incident;
    state.selectedReplacement = null;
    state.replacements = [];
    elements.incidentForm.reset();
    elements.incidentError.textContent = '';
    elements.replacementPicker.classList.add('is-hidden');
    elements.replacementList.innerHTML = '';
    elements.incidentContext.textContent = `${incident.folio?.numero_folio || 'Folio'} · ${incidentTypeLabels[incident.tipo] || statusText(incident.tipo)}`;

    const canCommercial = state.identity?.puede_resolver_comercialmente_carga === true;
    for (const input of elements.incidentForm.elements.resolucion) {
        input.disabled = !canCommercial && input.value !== 'reparado';
    }
    elements.incidentForm.elements.resolucion.value = canCommercial ? 'despacho_parcial' : 'reparado';
    elements.incidentDialog.showModal();
}

function renderCloseDestinations({ instructivos, paises, puertos }, requiredIds) {
    const option = (id, label) => `<option value="${escapeHtml(id)}">${escapeHtml(label)}</option>`;
    elements.closeDestinationRows.innerHTML = instructivos.map((item) => {
        const required = requiredIds.has(item.id);
        const fixedCountry = Boolean(item.pais_destino_id);
        const fixedPort = Boolean(item.puerto_destino_id);
        const countryOptions = fixedCountry
            ? option(item.pais_destino_id, item.pais)
            : '<option value="">Selecciona país</option>' + paises
                .filter((pais) => !item.pais_del_puerto_id || pais.id === item.pais_del_puerto_id)
                .map((pais) => option(pais.id, pais.nombre_es)).join('');
        return `<div class="dialog-grid" data-cierre-instructivo="${escapeHtml(item.id)}" data-destino-requerido="${required}">
            <p class="field--full"><strong>Instructivo ${escapeHtml(item.numero)}${required ? ' · Requerido por SAG' : ''}</strong></p>
            <label class="field"><span>País destino</span><select data-cierre-pais ${fixedCountry ? 'disabled' : ''}>${countryOptions}</select></label>
            <label class="field"><span>Puerto / aeropuerto / paso destino</span><select data-cierre-puerto ${fixedPort ? 'disabled' : ''}>${fixedPort ? option(item.puerto_destino_id, item.puerto) : ''}</select></label>
        </div>`;
    }).join('');

    for (const row of elements.closeDestinationRows.querySelectorAll('[data-cierre-instructivo]')) {
        const country = row.querySelector('[data-cierre-pais]');
        const port = row.querySelector('[data-cierre-puerto]');
        if (port.disabled) continue;
        const update = () => {
            port.innerHTML = '<option value="">Selecciona punto de destino</option>' + puertos
                .filter((item) => item.pais_id === country.value)
                .map((item) => option(item.id, item.nombre)).join('');
            port.disabled = !country.value;
        };
        country.addEventListener('change', update);
        update();
    }
    elements.closeDestinations.hidden = instructivos.length === 0;
}

async function openCloseDialog() {
    const load = state.selected;
    const submit = elements.closeForm.querySelector('[type="submit"]');
    elements.closeForm.reset();
    elements.closeDestinations.hidden = true;
    elements.closeDestinationRows.replaceChildren();
    submit.disabled = false;
    elements.closeError.textContent = '';
    elements.closeContext.textContent = `${state.selected.codigo} · ${state.selected.total_folios} folios en andén`;
    elements.closeForm.elements.ocurrido_at.value = localDateTimeValue();
    elements.closeForm.elements.patente.value = state.selected.camion_en_anden?.patente || '';
    elements.closeForm.elements.conductor.value = state.selected.camion_en_anden?.conductor || '';
    const suggested = state.selected.embarque?.datos_despacho_sugeridos
        ?? { orden_embarque: state.selected.numero_orden_externa };
    for (const key of Object.keys(dispatchDocumentLabels)) {
        elements.closeForm.elements[key].value = suggested[key] ?? '';
    }
    elements.closeDialog.showModal();
    (elements.closeForm.elements.patente.value
        ? elements.closeForm.elements.conductor
        : elements.closeForm.elements.patente).focus();

    if (!load.destino_cierre_pendiente && !load.puede_completar_destino_cierre) return;

    const requiredIds = new Set((load.alertas_sag || [])
        .filter((alert) => alert.bloquea_salida && alert.destino_sin_definir).map((alert) => alert.instructivo_id));
    submit.disabled = true;
    try {
        const catalog = await api(`/api/cargas/${encodeURIComponent(load.id)}/destinos-cierre`);
        if (!elements.closeDialog.open || state.selected?.id !== load.id) return;
        renderCloseDestinations(catalog, requiredIds);
        if ([...requiredIds].some((id) => !catalog.instructivos.some((item) => item.id === id))) {
            elements.closeError.textContent = 'El destino del instructivo cambió. Actualiza la orden antes de cerrar.';
            return;
        }
        submit.disabled = false;
    } catch (error) {
        if (!elements.closeDialog.open || state.selected?.id !== load.id) return;
        elements.closeError.textContent = error.message;
        submit.disabled = requiredIds.size > 0;
    }
}

function openTruckDockDialog() {
    elements.truckDockForm.reset();
    elements.truckDockError.textContent = '';
    elements.truckDockForm.elements.ingresada_at.value = localDateTimeValue();
    populateTruckDockOptions(state.selected?.anden_previsto?.id || '');
    elements.truckDockDialog.showModal();
    elements.truckDockSelect.focus();
}

function openReleaseDockDialog() {
    const presence = state.selected?.camion_en_anden;
    if (!presence) return;
    elements.releaseDockForm.reset();
    elements.releaseDockError.textContent = '';
    elements.releaseDockContext.textContent = `${presence.patente} · ${presence.anden?.nombre || 'andén'} · llegada ${formatDate(presence.ingresada_at)}.`;
    elements.releaseDockDialog.showModal();
    elements.releaseDockForm.elements.motivo.focus();
}

elements.loginForm.addEventListener('submit', async (event) => {
    event.preventDefault();
    elements.loginError.textContent = '';
    const data = Object.fromEntries(new FormData(elements.loginForm));
    setBusy(true, 'Validando acceso…');
    try {
        const payload = await api('/api/acceso-oficina', {
            method: 'POST',
            body: JSON.stringify(data),
        });
        if (!payload.usuario.puede_consultar_cargas) {
            throw new ApiError('Tu perfil no puede consultar órdenes de carga.', 403);
        }
        persistSession(payload);
        showApp();
        await loadInitialData();
        showEmpty();
        await openRequestedLoad();
    } catch (error) {
        elements.loginError.textContent = error.message;
    } finally {
        setBusy(false);
    }
});

[elements.newLoad, elements.emptyNewLoad].forEach((button) => {
    button.addEventListener('click', startNew);
});

elements.discardNew.addEventListener('click', showEmpty);

elements.search.addEventListener('input', () => {
    window.clearTimeout(loadSearchTimer);
    elements.catalogSummary.textContent = 'Buscando órdenes…';
    loadSearchTimer = window.setTimeout(() => {
        void loadCatalog(1).catch((error) => toast(error.message, true));
    }, 300);
});

elements.statusFilter.addEventListener('change', () => {
    void loadCatalog(1).catch((error) => toast(error.message, true));
});

elements.incidentFilter.addEventListener('change', () => {
    void loadCatalog(1).catch((error) => toast(error.message, true));
});

elements.loadPageSize.addEventListener('change', () => {
    void loadCatalog(1).catch((error) => toast(error.message, true));
});

elements.loadPagination.addEventListener('click', (event) => {
    const button = event.target.closest('[data-load-page]');
    if (!button || button.disabled) return;
    void loadCatalog(Number(button.dataset.loadPage)).catch((error) => toast(error.message, true));
});

elements.list.addEventListener('click', (event) => {
    const button = event.target.closest('[data-load-id]');
    if (!button) return;
    void selectLoad(button.dataset.loadId);
});

elements.headerForm.addEventListener('submit', async (event) => {
    event.preventDefault();
    elements.headerError.textContent = '';
    const creating = state.mode === 'new';
    if (!creating && !canEdit(state.selected)) return;

    setBusy(true, creating ? 'Creando borrador…' : 'Guardando encabezado…');
    try {
        const response = await api(
            creating ? '/api/cargas' : `/api/cargas/${state.selected.id}`,
            {
                method: creating ? 'POST' : 'PUT',
                body: JSON.stringify(loadPayload(!creating)),
            },
        );
        syncLoad(response.data);
        await loadCatalog(creating ? 1 : state.loadPagination.currentPage);
        toast(`${response.data.codigo} fue ${creating ? 'creada' : 'actualizada'} correctamente.`);
    } catch (error) {
        if (!(await recoverConflict(error))) { elements.headerError.textContent = error.message; toast(error.message, true); }
    } finally {
        setBusy(false);
    }
});

function selectInstruction(id) {
    state.selectedInstructionId = id || null;
    // No transferir silenciosamente un lote pendiente de un instructivo a otro.
    const hadFolios = parseFolios().length > 0;
    elements.folioInput.value = '';
    clearFolioErrors();
    renderInstructions(state.selected);
    updateFolioInputCount();
    renderAvailableFolios();
    if (hadFolios) toast('Selección limpiada. Elige los pallets para este instructivo.');
}

elements.instructionSelect.addEventListener('change', () => selectInstruction(elements.instructionSelect.value));
elements.instructionCards.addEventListener('click', (event) => {
    const button = event.target.closest('[data-select-instruction]');
    if (button) selectInstruction(button.dataset.selectInstruction);
});
elements.folioTableBody.addEventListener('change', async (event) => {
    const select = event.target.closest('[data-segregate-folio]');
    if (!select || !canEdit(state.selected) || !select.value) return;
    setBusy(true, 'Asignando instructivo…');
    try {
        const response = await api(`/api/cargas/${state.selected.id}/segregaciones`, {
            method: 'POST',
            body: JSON.stringify({ folios: [select.dataset.segregateFolio],
                instructivo_embarque_id: select.value, version_esperada: state.selected.version }),
        });
        syncLoad(response.data);
        toast('Instructivo del pallet actualizado.');
    } catch (error) {
        if (!(await recoverConflict(error))) { renderFolios(state.selected); toast(error.message, true); }
    } finally { setBusy(false); }
});

elements.folioInput.addEventListener('input', () => {
    clearFolioErrors();
    updateFolioInputCount();
    renderAvailableFolios();
});

elements.availableFolioSearch.addEventListener('input', () => {
    window.clearTimeout(availableSearchTimer);
    elements.availableFolioSummary.textContent = 'Buscando folios disponibles…';
    availableSearchTimer = window.setTimeout(() => {
        void loadAvailableFolios(1).catch((error) => toast(error.message, true));
    }, 300);
});

elements.availableFolioPageSize.addEventListener('change', () => {
    void loadAvailableFolios(1).catch((error) => toast(error.message, true));
});

elements.availableFolioPagination.addEventListener('click', (event) => {
    const button = event.target.closest('[data-available-page]');
    if (!button || button.disabled) return;
    void loadAvailableFolios(Number(button.dataset.availablePage))
        .catch((error) => toast(error.message, true));
});

elements.availableFolioList.addEventListener('change', (event) => {
    const checkbox = event.target.closest('[data-available-folio]');
    if (!checkbox) return;

    const folios = new Set(parseFolios());
    if (checkbox.checked) {
        if (!folios.has(checkbox.dataset.availableFolio) && folios.size >= remainingFolioSlots()) {
            checkbox.checked = false;
            toast('No quedan cupos disponibles para el instructivo seleccionado o la orden.', true);
            renderAvailableFolios();
            return;
        }
        folios.add(checkbox.dataset.availableFolio);
    } else {
        folios.delete(checkbox.dataset.availableFolio);
    }
    elements.folioInput.value = [...folios].join('\n');
    clearFolioErrors();
    updateFolioInputCount();
    renderAvailableFolios();
});

elements.availableFolioSelectPage.addEventListener('change', () => {
    const folios = new Set(parseFolios());

    if (!elements.availableFolioSelectPage.checked) {
        state.availableFolios.forEach((folio) => folios.delete(folio.numero_folio));
    } else {
        let remaining = Math.max(0, remainingFolioSlots() - folios.size);
        let omitted = 0;
        state.availableFolios.forEach((folio) => {
            if (folios.has(folio.numero_folio)) return;
            if (remaining <= 0) {
                omitted += 1;
                return;
            }
            folios.add(folio.numero_folio);
            remaining -= 1;
        });
        if (omitted > 0) toast(`Se alcanzó el cupo disponible; ${omitted} quedaron sin seleccionar.`, true);
    }

    elements.folioInput.value = [...folios].join('\n');
    clearFolioErrors();
    updateFolioInputCount();
    renderAvailableFolios();
});

elements.reloadAvailableFolios.addEventListener('click', async () => {
    setBusy(true, 'Actualizando folios disponibles…');
    try {
        await loadAvailableFolios(state.availablePagination.currentPage);
        toast('Existencia de folios actualizada.');
    } catch (error) {
        toast(error.message, true);
    } finally {
        setBusy(false);
    }
});

elements.addFolios.addEventListener('click', async () => {
    const folios = parseFolios();
    if (!folios.length || !canAddFolios(state.selected) || folios.length > remainingFolioSlots()) return;
    clearFolioErrors();
    setBusy(true, `Validando ${folios.length} ${folios.length === 1 ? 'folio' : 'folios'}…`);
    try {
        const response = await api(`/api/cargas/${state.selected.id}/folios`, {
            method: 'POST',
            body: JSON.stringify({
                folios,
                instructivo_embarque_id: selectedInstruction(state.selected, state.selectedInstructionId)?.id || null,
                version_esperada: state.selected.version,
            }),
        });
        syncLoad(response.data);
        await Promise.all([
            loadCatalog(state.loadPagination.currentPage),
            loadAvailableFolios(state.availablePagination.currentPage),
        ]);
        toast(`${folios.length} ${folios.length === 1 ? 'folio incorporado' : 'folios incorporados'} a ${response.data.codigo}.`);
    } catch (error) {
        if (!(await recoverConflict(error))) { showFolioErrors(error); toast(error.message, true); }
    } finally {
        setBusy(false);
    }
});

elements.folioTableBody.addEventListener('click', async (event) => {
    const changeButton = event.target.closest('[data-change-folio]');
    if (changeButton && canAdjust(state.selected)) {
        openChangeFolioDialog(changeButton);
        return;
    }
    const button = event.target.closest('[data-remove-folio]');
    if (!button || !(canEdit(state.selected) || canAdjust(state.selected))) return;
    const folioNumber = button.dataset.folioNumber;
    const adjusting = canAdjust(state.selected) && state.selected.estado !== 'pendiente';
    let reason = 'Desasignación desde oficina de despacho';
    if (adjusting) {
        const back = outOfCamera({ estado_carga: button.dataset.folioState })
            ? ' Ya salió de la cámara: quedará pendiente de reingreso.'
            : ' Sigue en cámara y quedará disponible.';
        const typed = window.prompt(`Motivo para quitar ${folioNumber} de ${state.selected.codigo}.${back}`, '');
        if (typed === null) return;
        if (typed.trim().length < 3) {
            toast('Indica el motivo para quitar el pallet.', true);
            return;
        }
        reason = typed.trim();
    } else if (!window.confirm(`¿Quitar ${folioNumber} de ${state.selected.codigo}? El evento quedará registrado.`)) {
        return;
    }

    setBusy(true, `Quitando ${folioNumber}…`);
    try {
        const response = await api(
            `/api/cargas/${state.selected.id}/folios/${button.dataset.removeFolio}`,
            {
                method: 'DELETE',
                body: JSON.stringify({
                    version_esperada: state.selected.version,
                    motivo: reason,
                }),
            },
        );
        syncLoad(response.data);
        await Promise.all([
            loadCatalog(state.loadPagination.currentPage),
            loadAvailableFolios(state.availablePagination.currentPage),
        ]);
        toast(`${folioNumber} fue retirado de la orden.`);
    } catch (error) {
        if (!(await recoverConflict(error))) toast(error.message, true);
    } finally {
        setBusy(false);
    }
});

elements.publish.addEventListener('click', async () => {
    if (!canPublish(state.selected)) return;
    if (!window.confirm(`¿Publicar ${state.selected.codigo} con ${state.selected.total_folios} folios? Quedará visible para los camareros y en el plano.`)) return;

    setBusy(true, 'Publicando orden para la operación…');
    try {
        const response = await api(`/api/cargas/${state.selected.id}/publicar`, {
            method: 'POST',
            body: JSON.stringify({ version_esperada: state.selected.version }),
        });
        syncLoad(response.data);
        await loadCatalog(state.loadPagination.currentPage);
        toast(`${response.data.codigo} fue publicada para la operación.`);
    } catch (error) {
        if (!(await recoverConflict(error))) toast(error.message, true);
    } finally {
        setBusy(false);
    }
});

elements.cancel.addEventListener('click', async () => {
    if (!canCancel(state.selected)) return;
    const outside = (state.selected.folios || []).filter(outOfCamera).length;
    const reason = window.prompt(
        `Indica el motivo comercial de cancelación de ${state.selected.codigo}.`
            + (outside ? ` ${outside} ${outside === 1 ? 'pallet ya salió' : 'pallets ya salieron'} de la cámara y quedarán pendientes de reingreso.` : ''),
        state.selected.estado === 'borrador' ? 'Cancelación desde oficina de despacho' : '',
    );
    if (reason === null) return;
    if (state.selected.estado !== 'borrador' && reason.trim().length < 3) {
        toast('Indica el motivo comercial de la cancelación.', true);
        return;
    }

    setBusy(true, 'Cancelando orden y liberando folios…');
    try {
        const response = await api(`/api/cargas/${state.selected.id}/cancelar`, {
            method: 'POST',
            body: JSON.stringify({
                version_esperada: state.selected.version,
                motivo: reason.trim() || null,
            }),
        });
        syncLoad(response.data);
        await Promise.all([
            loadCatalog(state.loadPagination.currentPage),
            loadAvailableFolios(state.availablePagination.currentPage),
        ]);
        toast(outside
            ? `${response.data.codigo} fue cancelada. ${outside} ${outside === 1 ? 'pallet quedó' : 'pallets quedaron'} pendientes de reingreso a cámara.`
            : `${response.data.codigo} fue cancelada. Sus folios quedaron liberados.`);
    } catch (error) {
        if (!(await recoverConflict(error))) toast(error.message, true);
    } finally {
        setBusy(false);
    }
});

elements.incidentsList.addEventListener('click', (event) => {
    const button = event.target.closest('[data-resolve-incident]');
    if (!button) return;
    const incident = state.incidents.find((item) => item.id === button.dataset.resolveIncident);
    if (incident) openIncidentDialog(incident);
});

elements.incidentForm.addEventListener('change', (event) => {
    if (event.target.name !== 'resolucion') return;
    const replacement = event.target.value === 'reemplazo';
    elements.replacementPicker.classList.toggle('is-hidden', !replacement);
    elements.incidentError.textContent = '';
    if (replacement) {
        void loadReplacementCandidates().catch((error) => {
            elements.incidentError.textContent = error.message;
        });
    }
});

elements.replacementSearch.addEventListener('input', () => {
    window.clearTimeout(replacementSearchTimer);
    replacementSearchTimer = window.setTimeout(() => {
        void loadReplacementCandidates().catch((error) => {
            elements.incidentError.textContent = error.message;
        });
    }, 300);
});

elements.replacementList.addEventListener('click', (event) => {
    const button = event.target.closest('[data-replacement-id]');
    if (!button) return;
    state.selectedReplacement = state.replacements.find(
        (folio) => folio.id === button.dataset.replacementId,
    ) || null;
    renderReplacementCandidates();
});

elements.incidentForm.addEventListener('submit', async (event) => {
    event.preventDefault();
    const resolution = elements.incidentForm.elements.resolucion.value;
    const observation = String(elements.incidentForm.elements.observacion.value || '').trim();
    elements.incidentError.textContent = '';

    if (!resolution) {
        elements.incidentError.textContent = 'Selecciona un tipo de resolución.';
        return;
    }
    if (resolution === 'reemplazo' && !state.selectedReplacement) {
        elements.incidentError.textContent = 'Selecciona el folio equivalente que reemplazará al afectado.';
        return;
    }

    setBusy(true, 'Resolviendo incidencia…');
    try {
        await api(`/api/cargas/incidencias/${state.selectedIncident.id}/resolver`, {
            method: 'POST',
            body: JSON.stringify({
                operacion_id: operationId(),
                resolucion: resolution,
                folio_reemplazo_id: resolution === 'reemplazo' ? state.selectedReplacement.id : null,
                observacion: observation || null,
            }),
        });
        elements.incidentDialog.close();
        const loadId = state.selected.id;
        await Promise.all([
            selectLoad(loadId, { busy: false }),
            loadCatalog(state.loadPagination.currentPage),
            loadAvailableFolios(state.availablePagination.currentPage),
        ]);
        toast(`Incidencia de ${state.selectedIncident.folio?.numero_folio || 'folio'} resuelta correctamente.`);
    } catch (error) {
        elements.incidentError.textContent = error.message;
        toast(error.message, true);
    } finally {
        setBusy(false);
    }
});

elements.directDispatch.addEventListener('click', () => {
    if (state.identity?.puede_gestionar_cargas === true
        && state.identity?.puede_cerrar_despacho_frigorifico === true) {
        void openDirectDispatchDialog();
    }
});

elements.truckDock.addEventListener('click', () => {
    if (!canManageTruckPresence(state.selected)) return;
    if (state.selected.camion_en_anden) openReleaseDockDialog();
    else openTruckDockDialog();
});

elements.truckDockForm.addEventListener('submit', async (event) => {
    event.preventDefault();
    const form = new FormData(elements.truckDockForm);
    const dockId = String(form.get('anden_id') || '').trim();
    const plate = String(form.get('patente') || '').trim().toUpperCase();
    const driver = String(form.get('conductor') || '').trim();
    const arrivedAt = localDateTimeToIso(String(form.get('ingresada_at') || ''));
    const observation = String(form.get('observacion') || '').trim();
    elements.truckDockError.textContent = '';

    if (!dockId || !plate || !arrivedAt) {
        elements.truckDockError.textContent = 'El andén, la patente y la fecha/hora de llegada son obligatorios.';
        return;
    }
    if (new Date(arrivedAt).getTime() > Date.now()) {
        elements.truckDockError.textContent = 'La fecha y hora de llegada no puede estar en el futuro.';
        return;
    }

    setBusy(true, 'Activando prioridad directa a andén…');
    try {
        const response = await api(`/api/cargas/${state.selected.id}/camion-en-anden`, {
            method: 'POST',
            body: JSON.stringify({
                operacion_id: operationId(),
                version_esperada: state.selected.version,
                anden_id: dockId,
                patente: plate,
                conductor: driver || null,
                ingresada_at: arrivedAt,
                observacion: observation || null,
            }),
        });
        elements.truckDockDialog.close();
        syncLoad(response.data);
        await Promise.all([loadDocks(), loadCatalog(state.loadPagination.currentPage)]);
        toast(`${response.data.codigo}: ${plate} presente; despacho directo priorizado.`);
    } catch (error) {
        if (await recoverConflict(error)) {
            elements.truckDockError.textContent = 'La carga cambió en otra sesión. Revisa la información actualizada antes de confirmar.';
        } else {
            elements.truckDockError.textContent = error.message;
            toast(error.message, true);
        }
    } finally {
        setBusy(false);
    }
});

elements.releaseDockForm.addEventListener('submit', async (event) => {
    event.preventDefault();
    const reason = String(new FormData(elements.releaseDockForm).get('motivo') || '').trim();
    elements.releaseDockError.textContent = '';
    if (!reason) {
        elements.releaseDockError.textContent = 'Indica por qué el camión dejó el andén.';
        return;
    }

    setBusy(true, 'Liberando andén y recalculando tareas…');
    try {
        const response = await api(`/api/cargas/${state.selected.id}/camion-en-anden/finalizar`, {
            method: 'POST',
            body: JSON.stringify({
                operacion_id: operationId(),
                version_esperada: state.selected.version,
                motivo: reason,
            }),
        });
        elements.releaseDockDialog.close();
        syncLoad(response.data);
        await Promise.all([loadDocks(), loadCatalog(state.loadPagination.currentPage)]);
        toast(`${response.data.codigo}: andén liberado y prioridad directa finalizada.`);
    } catch (error) {
        if (await recoverConflict(error)) {
            elements.releaseDockError.textContent = 'La carga cambió en otra sesión. Revisa si el camión continúa en andén.';
        } else {
            elements.releaseDockError.textContent = error.message;
            toast(error.message, true);
        }
    } finally {
        setBusy(false);
    }
});

elements.directSearch.addEventListener('input', () => {
    clearTimeout(directSearchTimer);
    directSearchTimer = setTimeout(() => {
        loadDirectFolios(1).catch((error) => {
            elements.directError.textContent = error.message;
        });
    }, 250);
});

elements.directFolioPagination.addEventListener('click', (event) => {
    const button = event.target.closest('[data-direct-page]');
    if (!button || button.disabled) return;
    loadDirectFolios(Number(button.dataset.directPage)).catch((error) => {
        elements.directError.textContent = error.message;
        toast(error.message, true);
    });
});

elements.directFoliosInput.addEventListener('input', () => {
    const count = parseDirectFolios().length;
    elements.directError.textContent = count > 26
        ? 'Una salida puede contener como máximo 26 folios.'
        : '';
    renderDirectFolios();
});

elements.directFolioList.addEventListener('change', (event) => {
    const checkbox = event.target.closest('[data-direct-folio]');
    if (!checkbox) return;

    const selected = new Set(parseDirectFolios());
    if (checkbox.checked && selected.size >= 26 && !selected.has(checkbox.dataset.directFolio)) {
        checkbox.checked = false;
        elements.directError.textContent = 'Una salida puede contener como máximo 26 folios.';
        return;
    }

    if (checkbox.checked) selected.add(checkbox.dataset.directFolio);
    else selected.delete(checkbox.dataset.directFolio);
    elements.directError.textContent = '';
    syncDirectFolioInput(selected);
});

elements.directSelectPage.addEventListener('change', () => {
    const selected = new Set(parseDirectFolios());
    const pageFolios = state.directFolios.map((folio) => folio.numero_folio);

    if (elements.directSelectPage.checked) {
        for (const folio of pageFolios) {
            if (selected.size >= 26) break;
            selected.add(folio);
        }
    } else {
        pageFolios.forEach((folio) => selected.delete(folio));
    }

    elements.directError.textContent = selected.size >= 26 && pageFolios.some((folio) => !selected.has(folio))
        ? 'Se seleccionaron los primeros 26 folios permitidos.'
        : '';
    syncDirectFolioInput(selected);
});

elements.directForm.addEventListener('submit', async (event) => {
    event.preventDefault();
    const form = new FormData(elements.directForm);
    const folios = parseDirectFolios();
    const dockId = String(form.get('anden_id') || '').trim();
    const plate = String(form.get('patente') || '').trim().toUpperCase();
    const driver = String(form.get('conductor') || '').trim();
    const occurredAt = localDateTimeToIso(String(form.get('ocurrido_at') || ''));
    const observation = String(form.get('observacion') || '').trim();
    const externalOrder = String(form.get('numero_orden_externa') || '').trim();
    elements.directError.textContent = '';

    if (folios.length < 1 || folios.length > 26) {
        elements.directError.textContent = 'Selecciona entre 1 y 26 folios.';
        return;
    }

    if (!dockId || !plate || !driver || !occurredAt) {
        elements.directError.textContent = 'Andén, patente, conductor y fecha/hora física son obligatorios.';
        return;
    }

    if (new Date(occurredAt).getTime() > Date.now()) {
        elements.directError.textContent = 'La fecha y hora física no puede estar en el futuro.';
        return;
    }

    setBusy(true, 'Registrando salida directa desde Prefrío…');
    try {
        const response = await api('/api/cargas/despacho-directo-prefrio', {
            method: 'POST',
            body: JSON.stringify({
                operacion_id: operationId(),
                folios,
                numero_orden_externa: externalOrder || null,
                prioridad: String(form.get('prioridad') || 'normal'),
                anden_id: dockId,
                patente: plate,
                conductor: driver,
                ocurrido_at: occurredAt,
                observacion: observation || null,
            }),
        });
        elements.directDialog.close();
        state.incidents = [];
        syncLoad(response.data);
        await Promise.all([
            loadCatalog(1),
            loadAvailableFolios(state.availablePagination.currentPage),
        ]);
        toast(`${response.data.codigo}: salida directa de ${folios.length} folios registrada con hora física ${formatDate(occurredAt)}.`);
    } catch (error) {
        elements.directError.textContent = error.message;
    } finally {
        setBusy(false);
    }
});

function populateLateDockOptions(selectedId = '') {
    elements.lateDock.innerHTML = [
        '<option value="">Selecciona un andén</option>',
        ...state.docks.map((dock) => `
            <option value="${escapeHtml(dock.id)}"${dock.id === selectedId ? ' selected' : ''}>
                ${escapeHtml(dock.codigo)} · ${escapeHtml(dock.nombre)}
            </option>
        `),
    ].join('');
}

function showLateFolioErrors(errors = []) {
    elements.lateFolioErrors.innerHTML = errors.map((error) => `
        <li data-late-folio-error="${escapeHtml(error.folio)}"><strong>${escapeHtml(error.folio)}</strong> ${escapeHtml(error.mensaje)}</li>
    `).join('');
    elements.lateFolioErrors.classList.toggle('is-hidden', errors.length === 0);
}

function openLateDispatchDialog(load = null) {
    const mode = load ? 'carga' : 'nuevo';
    elements.lateForm.reset();
    elements.lateDialog.dataset.mode = mode;
    elements.lateDialog.dataset.loadId = load?.id || '';
    elements.lateError.textContent = '';
    showLateFolioErrors();
    state.lateOperation = null;
    elements.lateDialog.querySelectorAll('[data-late-only]').forEach((field) => {
        field.classList.toggle('is-hidden', field.dataset.lateOnly !== mode);
    });
    elements.lateTitle.textContent = load ? 'Cerrar carga atrasada' : 'Registrar despacho atrasado';
    elements.lateIntro.textContent = load
        ? `${load.codigo}: el camión ya salió. Todos sus pallets quedan despachados con la hora real, sin pasar por cámara; si figuraban ubicados, su posición se libera.`
        : 'Para cargas que ya salieron y no alcanzaron a consolidarse en FoliOS. Los pallets no pasan por cámara: si figuraban ubicados, su posición se libera.';
    elements.lateSubmit.innerHTML = `${load ? 'Cerrar carga atrasada' : 'Registrar despacho atrasado'} <span>→</span>`;
    populateLateDockOptions(load?.camion_en_anden?.anden?.id || load?.anden_previsto?.id || '');
    if (load?.camion_en_anden?.patente) elements.lateForm.elements.patente.value = load.camion_en_anden.patente;
    elements.lateForm.elements.ocurrido_at.value = localDateTimeValue();
    elements.lateDialog.showModal();
    (load ? elements.lateForm.elements.patente : elements.lateForm.elements.folios).focus();
}

elements.lateDispatch.addEventListener('click', () => {
    if (canRegularizeDispatch()) openLateDispatchDialog();
});

elements.lateClose.addEventListener('click', () => {
    if (canLateClose(state.selected)) openLateDispatchDialog(state.selected);
});

elements.lateForm.addEventListener('submit', async (event) => {
    event.preventDefault();
    const mode = elements.lateDialog.dataset.mode;
    const form = new FormData(elements.lateForm);
    const folios = [...new Set(String(form.get('folios') || '').split(/[\s,;]+/).map((value) => value.trim()).filter(Boolean))];
    const occurredAt = localDateTimeToIso(String(form.get('ocurrido_at') || ''));
    const body = {
        ocurrido_at: occurredAt,
        anden_id: String(form.get('anden_id') || '').trim(),
        patente: String(form.get('patente') || '').trim().toUpperCase(),
        conductor: String(form.get('conductor') || '').trim(),
        motivo: String(form.get('motivo') || '').trim(),
        observacion: String(form.get('observacion') || '').trim() || null,
    };
    if (mode === 'nuevo') {
        body.folios = folios;
        body.numero_orden_externa = String(form.get('numero_orden_externa') || '').trim() || null;
    }
    elements.lateError.textContent = '';
    showLateFolioErrors();

    if (mode === 'nuevo' && (folios.length < 1 || folios.length > 26)) {
        elements.lateError.textContent = 'Indica entre 1 y 26 folios.';
        return;
    }
    if (!body.anden_id || !body.patente || !body.conductor || !occurredAt) {
        elements.lateError.textContent = 'Andén, patente, conductor y fecha y hora real de salida son obligatorios.';
        return;
    }
    if (new Date(occurredAt).getTime() > Date.now()) {
        elements.lateError.textContent = 'La fecha y hora real de salida no puede estar en el futuro.';
        return;
    }
    if (body.motivo.length < 10) {
        elements.lateError.textContent = 'Explica el motivo de la regularización (al menos 10 caracteres).';
        return;
    }

    // Un reintento con los mismos datos (p. ej. tras perder la conexión) reutiliza el UUID.
    const key = JSON.stringify([mode, elements.lateDialog.dataset.loadId, body]);
    if (state.lateOperation?.key !== key) state.lateOperation = { key, id: operationId() };
    const path = mode === 'carga'
        ? `/api/cargas/${encodeURIComponent(elements.lateDialog.dataset.loadId)}/cerrar-atrasado`
        : '/api/cargas/despacho-atrasado';

    setBusy(true, mode === 'carga' ? 'Cerrando carga atrasada…' : 'Registrando despacho atrasado…');
    try {
        const response = await api(path, { method: 'POST', body: JSON.stringify({ operacion_id: state.lateOperation.id, ...body }) });
        elements.lateDialog.close();
        state.lateOperation = null;
        state.incidents = [];
        syncLoad(response.data);
        await loadCatalog(1);
        toast(`${response.data.codigo}: despacho atrasado registrado con salida real ${formatDate(occurredAt)}.`);
    } catch (error) {
        elements.lateError.textContent = error.message;
        showLateFolioErrors(Array.isArray(error?.data?.errores) ? error.data.errores : []);
    } finally {
        setBusy(false);
    }
});

elements.closeDispatch.addEventListener('click', () => {
    if (canOpenCloseDispatch(state.selected)) void openCloseDialog();
});

elements.closeForm.addEventListener('submit', async (event) => {
    event.preventDefault();
    const submit = elements.closeForm.querySelector('[type="submit"]');
    if (submit.disabled) return;
    const form = new FormData(elements.closeForm);
    const plate = String(form.get('patente') || '').trim().toUpperCase();
    const driver = String(form.get('conductor') || '').trim();
    const observation = String(form.get('observacion') || '').trim();
    const occurredAt = localDateTimeToIso(String(form.get('ocurrido_at') || ''));
    elements.closeError.textContent = '';

    if (!plate || !driver || !occurredAt) {
        elements.closeError.textContent = 'La patente, el conductor y la fecha/hora física son obligatorios.';
        return;
    }

    if (new Date(occurredAt).getTime() > Date.now()) {
        elements.closeError.textContent = 'La fecha y hora física no puede estar en el futuro.';
        return;
    }

    const documents = Object.fromEntries(Object.keys(dispatchDocumentLabels)
        .map((key) => [key, String(form.get(key) || '').trim()])
        .filter(([, value]) => value !== ''));
    const destinations = [];
    for (const row of elements.closeDestinationRows.querySelectorAll('[data-cierre-instructivo]')) {
        const country = row.querySelector('[data-cierre-pais]');
        const port = row.querySelector('[data-cierre-puerto]');
        const selected = (!country.disabled && country.value) || (!port.disabled && port.value);
        if (!selected && row.dataset.destinoRequerido !== 'true') continue;
        if (!country.value || !port.value) {
            elements.closeError.textContent = 'Completa el país y el punto de destino de cada instructivo indicado.';
            (country.value ? port : country).focus();
            return;
        }
        destinations.push({ instructivo_id: row.dataset.cierreInstructivo, pais_destino_id: country.value, puerto_destino_id: port.value });
    }
    submit.disabled = true;
    setBusy(true, 'Cerrando despacho y confirmando salida…');
    try {
        const response = await api(`/api/cargas/${state.selected.id}/cerrar-despacho`, {
            method: 'POST',
            body: JSON.stringify({
                operacion_id: operationId(),
                patente: plate,
                conductor: driver,
                ocurrido_at: occurredAt,
                observacion: observation || null,
                datos_embarque: documents,
                ...(destinations.length ? { destinos_cierre: destinations } : {}),
            }),
        });
        elements.closeDialog.close();
        state.incidents = [];
        syncLoad(response.data);
        await loadCatalog(state.loadPagination.currentPage);
        toast(`${response.data.codigo} quedó cerrada con salida de ${plate}.`);
    } catch (error) {
        elements.closeError.textContent = error.message;
        toast(error.message, true);
    } finally {
        submit.disabled = false;
        setBusy(false);
    }
});

function openReturnDialog() {
    const shipped = (state.selected?.folios || []).filter((folio) => folio.estado_carga === 'despachado');
    elements.returnForm.reset();
    elements.returnError.textContent = '';
    elements.returnContext.textContent = `${state.selected.codigo} · ${shipped.length} ${shipped.length === 1 ? 'pallet despachado' : 'pallets despachados'}. Los que vuelven quedan pendientes de reingreso con el mismo folio.`;
    elements.returnFolios.innerHTML = shipped.length
        ? shipped.map((folio) => `<label class="return-load-folio"><input type="checkbox" name="folios" value="${escapeHtml(folio.id)}" checked> <span>${escapeHtml(folio.numero_folio)}</span></label>`).join('')
        : '<p>No quedan pallets despachados en esta carga.</p>';
    elements.returnForm.elements.llegada_at.value = localDateTimeValue();
    elements.returnDialog.showModal();
}

elements.returnButton.addEventListener('click', () => {
    if (canReturn(state.selected)) openReturnDialog();
});

elements.returnForm.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (!canReturn(state.selected)) return;
    const form = new FormData(elements.returnForm);
    const selected = form.getAll('folios').map(String);
    const all = elements.returnFolios.querySelectorAll('input[name="folios"]').length;
    const reason = String(form.get('motivo') || '').trim();
    const arrivedAt = localDateTimeToIso(String(form.get('llegada_at') || ''));
    elements.returnError.textContent = '';
    if (!selected.length || reason.length < 3 || !arrivedAt) {
        elements.returnError.textContent = 'Marca los pallets que volvieron, el motivo y la hora de llegada.';
        return;
    }
    if (new Date(arrivedAt).getTime() > Date.now()) {
        elements.returnError.textContent = 'La llegada a planta no puede estar en el futuro.';
        return;
    }

    setBusy(true, 'Registrando retorno a planta…');
    try {
        const response = await api(`/api/cargas/${state.selected.id}/retorno`, {
            method: 'POST',
            body: JSON.stringify({
                version_esperada: state.selected.version,
                motivo: reason,
                llegada_at: arrivedAt,
                ...(selected.length < all ? { folios: selected } : {}),
            }),
        });
        elements.returnDialog.close();
        syncLoad(response.data);
        await loadCatalog(state.loadPagination.currentPage);
        toast(`${response.data.codigo}: ${selected.length} ${selected.length === 1 ? 'pallet quedó' : 'pallets quedaron'} pendientes de reingreso a cámara.`);
    } catch (error) {
        if (error.status === 409 && await recoverConflict(error)) {
            elements.returnDialog.close();
            return;
        }
        elements.returnError.textContent = error.message;
    } finally {
        setBusy(false);
    }
});

function openChangeFolioDialog(button) {
    elements.changeForm.reset();
    elements.changeForm.dataset.folioId = button.dataset.changeFolio;
    elements.changeForm.dataset.folioNumber = button.dataset.folioNumber;
    elements.changeForm.dataset.confirmed = '';
    elements.changeWarnings.classList.add('is-hidden');
    elements.changeWarnings.innerHTML = '';
    elements.changeError.textContent = '';
    elements.changeSubmit.firstChild.textContent = 'Cambiar pallet ';
    elements.changeContext.textContent = outOfCamera({ estado_carga: button.dataset.folioState })
        ? `${button.dataset.folioNumber} ya salió de la cámara: quedará pendiente de reingreso.`
        : `${button.dataset.folioNumber} sigue en cámara y quedará disponible.`;
    elements.changeDialog.showModal();
}

elements.changeForm.addEventListener('input', () => {
    // Cualquier cambio en el folio de reemplazo exige revisar de nuevo las diferencias.
    if (!elements.changeForm.dataset.confirmed) return;
    elements.changeForm.dataset.confirmed = '';
    elements.changeWarnings.classList.add('is-hidden');
    elements.changeSubmit.firstChild.textContent = 'Cambiar pallet ';
});

elements.changeForm.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (!canAdjust(state.selected)) return;
    const form = new FormData(elements.changeForm);
    const incoming = String(form.get('numero_folio_entrante') || '').trim().toUpperCase();
    const reason = String(form.get('motivo') || '').trim();
    elements.changeError.textContent = '';
    if (!incoming || reason.length < 3) {
        elements.changeError.textContent = 'Indica el folio que entra y el motivo del cambio.';
        return;
    }

    const outgoing = elements.changeForm.dataset.folioNumber;
    setBusy(true, `Cambiando ${outgoing} por ${incoming}…`);
    try {
        const response = await api(`/api/cargas/${state.selected.id}/folios/${elements.changeForm.dataset.folioId}/cambiar`, {
            method: 'POST',
            body: JSON.stringify({
                version_esperada: state.selected.version,
                numero_folio_entrante: incoming,
                motivo: reason,
                confirmar_diferencias: elements.changeForm.dataset.confirmed === '1',
            }),
        });
        elements.changeDialog.close();
        syncLoad(response.data);
        await Promise.all([
            loadCatalog(state.loadPagination.currentPage),
            loadAvailableFolios(state.availablePagination.currentPage),
        ]);
        toast(`${outgoing} fue cambiado por ${incoming} en ${response.data.codigo}.`);
    } catch (error) {
        if (error.data?.codigo === 'confirmacion_requerida' && Array.isArray(error.data.advertencias)) {
            elements.changeForm.dataset.confirmed = '1';
            elements.changeWarnings.innerHTML = `<strong>Revisa las diferencias antes de confirmar:</strong><ul>${error.data.advertencias
                .map((warning) => `<li>${escapeHtml(warning.mensaje)}</li>`).join('')}</ul>`;
            elements.changeWarnings.classList.remove('is-hidden');
            elements.changeSubmit.firstChild.textContent = 'Confirmar cambio con diferencias ';
            return;
        }
        if (error.status === 409 && await recoverConflict(error)) {
            elements.changeDialog.close();
            return;
        }
        elements.changeError.textContent = error.message;
    } finally {
        setBusy(false);
    }
});

document.querySelectorAll('[data-close-dialog]').forEach((button) => {
    button.addEventListener('click', () => button.closest('dialog')?.close());
});

elements.reload.addEventListener('click', async () => {
    const selectedId = state.selected?.id;
    setBusy(true, 'Actualizando órdenes…');
    try {
        await loadInitialData();
        if (selectedId) await selectLoad(selectedId, { busy: false });
        else renderCatalog();
        toast('Órdenes actualizadas.');
    } catch (error) {
        toast(error.message, true);
    } finally {
        setBusy(false);
    }
});

elements.logout.addEventListener('click', async () => {
    try {
        await api('/api/acceso-oficina', { method: 'DELETE' });
    } finally {
        clearSession();
    }
});

async function boot() {
    updateFolioInputCount();
    if (!state.token || !state.identity?.puede_consultar_cargas) return;
    showApp();
    setBusy(true, 'Cargando órdenes de carga…');
    try {
        await loadInitialData();
        showEmpty();
        await openRequestedLoad();
    } catch (error) {
        if (error.status !== 401) toast(error.message, true);
    } finally {
        setBusy(false);
    }
}

void boot();

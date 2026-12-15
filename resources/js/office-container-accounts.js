import { createContainerProducerReassignment } from './office-container-producer-reassignment';
import { createContainerReassignment } from './office-container-reassignment';
import { createContainerReconciliation } from './office-container-reconciliation';

const byId = (id) => document.getElementById(id);
const elements = {
    access: byId('officeAccess'),
    app: byId('officeApp'),
    login: byId('officeLoginForm'),
    loginError: byId('officeLoginError'),
    name: byId('officeUserName'),
    role: byId('officeUserRole'),
    initials: byId('officeInitials'),
    logout: byId('officeLogoutButton'),
    rawMaterialNav: byId('officeRawMaterialNav'),
    reload: byId('reloadButton'),
    filters: byId('filtersForm'),
    confirmed: byId('confirmedCount'),
    reserved: byId('reservedCount'),
    pending: byId('pendingCount'),
    observed: byId('observedCount'),
    sync: byId('syncTime'),
    balances: byId('balanceList'),
    stock: byId('stockList'),
    ownDelivered: byId('ownDeliveredList'),
    pendingList: byId('pendingList'),
    reservations: byId('reservationList'),
    body: byId('movementsBody'),
    movementsNote: byId('movementsNote'),
    movementsExcel: byId('movementsExcelButton'),
    reviewDialog: byId('reviewDialog'),
    reviewForm: byId('reviewForm'),
    reviewError: byId('reviewError'),
    propertyDialog: byId('propertyDialog'),
    propertyForm: byId('propertyForm'),
    propertySummary: byId('propertySummary'),
    propertyError: byId('propertyError'),
    propertyCancel: byId('propertyCancel'),
    returnDialog: byId('returnDialog'),
    returnForm: byId('returnForm'),
    returnSummary: byId('returnSummary'),
    returnExits: byId('returnExits'),
    returnProperties: byId('returnProperties'),
    returnLookup: byId('returnLookup'),
    returnError: byId('returnError'),
    returnCancel: byId('returnCancel'),
    quantityDialog: byId('quantityDialog'),
    quantityForm: byId('quantityForm'),
    quantitySummary: byId('quantitySummary'),
    quantityError: byId('quantityError'),
    quantityCancel: byId('quantityCancel'),
    historicalDialog: byId('historicalBalanceDialog'), historicalForm: byId('historicalBalanceForm'), historicalSummary: byId('historicalBalanceSummary'), historicalPreview: byId('historicalBalancePreview'), historicalError: byId('historicalBalanceError'),
    statementDialog: byId('statementDialog'), statementForm: byId('statementForm'), statementSummary: byId('statementSummary'),
    statementTypes: byId('statementTypes'), statementError: byId('statementError'), statementSubmit: byId('statementSubmit'),
    adjustmentNew: byId('accountAdjustmentNew'),
    adjustmentDialog: byId('accountAdjustmentDialog'),
    adjustmentForm: byId('accountAdjustmentForm'),
    adjustmentFields: byId('accountAdjustmentFields'),
    adjustmentTitle: byId('accountAdjustmentTitle'),
    adjustmentPreview: byId('accountAdjustmentPreview'),
    adjustmentError: byId('accountAdjustmentError'),
    adjustmentCancel: byId('accountAdjustmentCancel'),
    loading: byId('officeLoading'),
    loadingText: byId('officeLoadingText'),
    toasts: byId('officeToasts'),
};
const keys = {
    token: 'estiba_wms_office_token',
    identity: 'estiba_wms_office_identity',
};
const state = {
    token: localStorage.getItem(keys.token),
    identity: read(keys.identity),
    catalogs: null,
    movements: [],
    balances: [],
    adjustment: null,
    returnExits: [],
    parameters: new URLSearchParams(),
};
const MOVEMENTS_LIMIT = 300;
const reconciliation = createContainerReconciliation({
    api, catalogs: () => state.catalogs,
    scope: () => ({ temporada_id: elements.filters.elements.temporada_id.value, cliente_id: elements.filters.elements.cliente_id.value }),
    afterApplied: load, toast,
});
const reassignment = createContainerReassignment({ api, catalogs: () => state.catalogs, operationId: accountOperationId, toast, afterSaved: load });
const producerReassignment = createContainerProducerReassignment({ api, operationId: accountOperationId, toast, afterSaved: load });

function accountOperationId() {
    if (typeof crypto.randomUUID === 'function') return crypto.randomUUID();
    // Las oficinas también se usan por HTTP en la red local de la planta.
    const bytes = crypto.getRandomValues(new Uint8Array(16));
    bytes[6] = (bytes[6] & 15) | 64;
    bytes[8] = (bytes[8] & 63) | 128;
    const hex = [...bytes].map((value) => value.toString(16).padStart(2, '0')).join('');
    return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
}

function read(key) {
    try {
        return JSON.parse(localStorage.getItem(key) || 'null');
    } catch {
        return null;
    }
}

function escapeHtml(value) {
    return String(value ?? '')
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#039;');
}

function label(value) {
    return String(value || '').replaceAll('_', ' ').replace(/^./, (character) => character.toUpperCase());
}

function formatDate(value) {
    if (!value) return '—';
    return new Intl.DateTimeFormat('es-CL', {
        dateStyle: 'short',
        timeStyle: 'short',
    }).format(new Date(value));
}

function busy(active, text = 'Procesando…') {
    elements.loadingText.textContent = text;
    elements.loading.classList.toggle('is-hidden', !active);
}

function toast(message, error = false) {
    const notification = document.createElement('div');
    notification.className = `toast${error ? ' toast--error' : ''}`;
    notification.textContent = message;
    elements.toasts.append(notification);
    setTimeout(() => notification.remove(), 4000);
}

async function api(path, options = {}) {
    const headers = new Headers(options.headers || {});
    headers.set('Accept', 'application/json');
    if (state.token) headers.set('Authorization', `Bearer ${state.token}`);
    if (options.body) headers.set('Content-Type', 'application/json');
    const response = await fetch(path, { ...options, headers });
    const data = response.status === 204 ? null : await response.json().catch(() => ({}));
    if (!response.ok) {
        throw new Error(
            Object.values(data?.errors || {}).flat()[0]
            || data?.message
            || 'No fue posible completar la operación.',
        );
    }
    return data;
}

async function download(path, fallbackName, errorMessage) {
    const response = await fetch(path, {
        headers: {
            Accept: 'application/pdf, application/vnd.openxmlformats-officedocument.spreadsheetml.sheet, image/*, application/json',
            Authorization: `Bearer ${state.token}`,
        },
    });
    if (!response.ok) {
        const data = await response.json().catch(() => ({}));
        throw new Error(Object.values(data?.errors || {}).flat()[0] || data?.message || errorMessage);
    }
    const disposition = response.headers.get('Content-Disposition') || '';
    const name = disposition.match(/filename="?([^";]+)"?/)?.[1] || fallbackName;
    const url = URL.createObjectURL(await response.blob());
    const anchor = document.createElement('a');
    anchor.href = url;
    anchor.download = name;
    anchor.click();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
}

function downloadGuide(guideId, number) {
    return download(
        `/api/envases/guias-despacho/${guideId}/documento`,
        `guia-envases-${number.toLowerCase()}.pdf`,
        'No fue posible descargar el respaldo de la guía.',
    );
}

/**
 * Temporada y fechas aplicadas: el estado de cuenta es de un cliente, sin los demás filtros.
 * Con solo algunos envases marcados (por ejemplo, solo esponjas), el documento trae solo esos.
 */
function statementPath(clientId, format, types = [], producer = '') {
    const parameters = new URLSearchParams({ cliente_id: clientId, formato: format });
    ['temporada_id', 'desde', 'hasta'].forEach((key) => {
        if (state.parameters.get(key)) parameters.set(key, state.parameters.get(key));
    });
    if (format === 'xlsx' && producer.trim()) parameters.set('productor', producer.trim());
    const all = state.catalogs?.tipos_envase?.length || 0;
    if (types.length && types.length < all) types.forEach((type) => parameters.append('tipos_envase[]', type));
    return `/api/envases/cuenta-corriente/estado-cuenta?${parameters}`;
}

function statementPeriod() {
    const date = (value) => value.split('-').reverse().join('-');
    const [from, to] = [state.parameters.get('desde'), state.parameters.get('hasta')];
    if (from && to) return `Del ${date(from)} al ${date(to)}`;
    if (from) return `Desde el ${date(from)}`;
    if (to) return `Hasta el ${date(to)}`;
    return 'Toda la temporada';
}

function showStatementFormat(format) {
    byId('statementProducer').classList.toggle('is-hidden', format !== 'xlsx');
    byId('statementHelp').textContent = format === 'xlsx'
        ? 'Movimientos operativos agrupados por productor, con subtotales y total general del período.'
        : 'El documento incluye los movimientos, saldos y el detalle por CSG de los envases marcados.';
}

/** Marca de entrada los envases del cliente que se ven en los saldos (respetan el filtro de envase). */
function openStatement(clientId, format) {
    const lines = state.balances.filter((line) => line.cliente.id === clientId);
    const client = lines[0]?.cliente || state.catalogs.clientes.find((item) => item.id === clientId);
    const balances = new Map(lines.map((line) => [line.tipo_envase, line.saldo]));
    const form = elements.statementForm;
    form.reset();
    form.elements.cliente_id.value = clientId;
    form.querySelector(`[name="formato"][value="${format}"]`).checked = true;
    elements.statementSummary.textContent = `${client?.codigo || ''} · ${client?.nombre || ''} · ${statementPeriod()}`;
    elements.statementTypes.innerHTML = '<legend>Envases que incluye el documento</legend>' + state.catalogs.tipos_envase.map((type) => `<label class="statement-dialog__option"><input type="checkbox" name="tipos_envase" value="${escapeHtml(type.codigo)}"${!balances.size || balances.has(type.codigo) ? ' checked' : ''}><span>${escapeHtml(type.nombre)}</span>${balances.has(type.codigo) ? `<small>Saldo ${signed(balances.get(type.codigo))}</small>` : ''}</label>`).join('');
    elements.statementError.textContent = '';
    elements.statementSubmit.disabled = false;
    elements.statementSubmit.textContent = 'Descargar';
    showStatementFormat(format);
    elements.statementDialog.showModal();
}

function showOffice() {
    if (state.identity?.puede_consultar_cuenta_envases !== true) return false;
    elements.access.classList.add('is-hidden');
    elements.app.classList.remove('is-hidden');
    elements.name.textContent = state.identity.nombre;
    elements.role.textContent = label(state.identity.rol);
    elements.initials.textContent = state.identity.nombre
        .split(/\s+/)
        .slice(0, 2)
        .map((part) => part[0])
        .join('')
        .toUpperCase();
    elements.rawMaterialNav.classList.toggle(
        'is-hidden',
        state.identity?.puede_consultar_materia_prima !== true,
    );
    elements.adjustmentNew.classList.add('is-hidden');
    return true;
}

function addOptions(select, items, labelFunction) {
    select.insertAdjacentHTML(
        'beforeend',
        items.map((item) => `<option value="${escapeHtml(item.id || item.codigo)}">${escapeHtml(labelFunction(item))}</option>`).join(''),
    );
}

async function loadCatalogs() {
    state.catalogs = await api('/api/envases/cuenta-corriente/catalogos');
    // El perfil guardado en una sesión anterior puede no conocer esta capacidad.
    state.identity.puede_ajustar_cuenta_envases = state.catalogs.puede_ajustar === true;
    elements.adjustmentNew.classList.toggle('is-hidden', !state.identity.puede_ajustar_cuenta_envases);
    reconciliation.syncAccess();
    addOptions(elements.filters.elements.cliente_id, state.catalogs.clientes, (item) => `${item.codigo} · ${item.nombre}`);
    addOptions(
        elements.filters.elements.temporada_id,
        state.catalogs.temporadas,
        (item) => `${item.codigo} · ${item.nombre}${item.activa ? ' (activa)' : ''}`,
    );
    addOptions(elements.filters.elements.tipo_envase, state.catalogs.tipos_envase, (item) => item.nombre);
    addOptions(elements.adjustmentForm.elements.cliente_id, state.catalogs.clientes, (item) => `${item.codigo} · ${item.nombre}`);
    addOptions(elements.adjustmentForm.elements.tipo_envase, state.catalogs.tipos_envase, (item) => item.nombre);
}

function typeName(code) {
    return state.catalogs?.tipos_envase?.find((item) => item.codigo === code)?.nombre || label(code);
}

function placeName(place) {
    return [place?.nombre, place?.productor?.codigo ? `CSG ${place.productor.codigo}` : 'sin productor'].filter(Boolean).join(' · ');
}

function signed(value) {
    return `${value > 0 ? '+' : ''}${value}`;
}

function renderBalances(balances) {
    if (!balances.length) return '<p>Sin saldos de cuenta en la temporada.</p>';
    const clients = new Map();
    balances.forEach((balance) => {
        const client = clients.get(balance.cliente.id) || { cliente: balance.cliente, lines: [] };
        client.lines.push(balance);
        clients.set(balance.cliente.id, client);
    });
    return [...clients.values()].map(({ cliente, lines }) => `<article class="balance-client">
        <header class="balance-client__header">
            <div><b>${escapeHtml(cliente.nombre)}</b><small>${escapeHtml(cliente.codigo)}</small></div>
            <div class="balance-actions" data-office-action-menu>
                <button type="button" data-statement="${escapeHtml(cliente.id)}" data-format="pdf" data-action-label="Estado de cuenta en PDF">↓ Estado de cuenta PDF</button>
                <button type="button" data-statement="${escapeHtml(cliente.id)}" data-format="xlsx" data-action-label="Estado de cuenta en Excel">↓ Estado de cuenta Excel</button>
                ${state.identity?.puede_ajustar_cuenta_envases ? `<button type="button" data-producer-movements="${escapeHtml(cliente.id)}">Reasignar productor de una guía</button>` : ''}
            </div>
        </header>
        ${lines.map((line) => `<div class="balance-line"><div><b>${escapeHtml(typeName(line.tipo_envase))}</b><small>${line.saldo < 0 ? 'El cliente debe envases a la planta' : line.saldo > 0 ? 'La planta debe envases al cliente' : 'Cuenta saldada'}</small>${line.propios_entregados ? `<small>${line.propios_entregados} envases propios de la planta entregados en la temporada</small>` : ''}</div><strong class="${line.saldo < 0 ? 'negative' : 'positive'}">${signed(line.saldo)}</strong></div>`).join('')}
    </article>`).join('');
}

function renderStock(stock) {
    elements.stock.innerHTML = stock.tipos.length
        ? stock.tipos.map((type) => `<article class="stock-card">
            <header><b>${escapeHtml(type.nombre)}</b><span>En planta <strong>${type.en_planta.total}</strong></span></header>
            <div class="stock-card__split">
                <div class="stock-card__own"><span>Propios</span><strong>${type.en_planta.propia}</strong></div>
                <div><span>Arrendados</span><strong>${type.en_planta.arrendada}</strong></div>
                <div><span>De clientes</span><strong>${type.en_planta.cliente}</strong></div>
                <div><span>Reservados</span><strong>${type.reservado.total}</strong></div>
                <div><span>Disponibles</span><strong>${type.disponible}</strong></div>
            </div>
            <p>Propios: ${type.propios.ingresados} ingresados · ${type.propios.despachados} entregados a clientes · ${type.propios.en_planta} en planta${type.reservado.propia ? ` (${type.reservado.propia} reservados en borradores)` : ''}</p>
        </article>`).join('')
        : '<p>Sin envases en planta en la temporada.</p>';
    elements.ownDelivered.innerHTML = stock.propios_entregados.length
        ? stock.propios_entregados.map((line) => `<div class="balance-item"><div><b>${escapeHtml(line.cliente.nombre)}</b><small>${escapeHtml(line.cliente.codigo)} · ${escapeHtml(typeName(line.tipo_envase))}</small></div><strong>${line.cantidad}</strong></div>`).join('')
        : '<p>No se han entregado envases propios en la temporada.</p>';
}

function render(data) {
    state.movements = data.data;
    state.balances = data.balances;
    elements.confirmed.textContent = data.resumen.movimientos_confirmados;
    elements.reserved.textContent = data.resumen.envases_reservados;
    elements.pending.textContent = data.resumen.lineas_pendientes_validacion;
    elements.observed.textContent = data.resumen.observados;
    elements.sync.textContent = formatDate(data.resumen.sincronizado_at);
    elements.balances.innerHTML = renderBalances(data.balances);
    renderStock(data.existencia);
    elements.movementsNote.textContent = data.data.length >= MOVEMENTS_LIMIT
        ? `Se muestran los ${MOVEMENTS_LIMIT} más recientes. Usa el número de guía para encontrar otro movimiento.`
        : 'Busca por el número de guía del estado de cuenta.';
    elements.pendingList.innerHTML = data.pendientes.length
        ? data.pendientes.map((pending) => `<article class="pending-item"><div><b>${escapeHtml(pending.numero_recepcion)} · ${escapeHtml(pending.cliente.nombre)}</b><small>${escapeHtml(pending.numero_guia)} · ${formatDate(pending.ingreso_at)}</small></div><strong>${pending.cantidad_declarada} ${escapeHtml(label(pending.tipo_envase))}</strong></article>`).join('')
        : '<p>No hay recepciones en verde.</p>';
    elements.reservations.innerHTML = data.reservas.length
        ? data.reservas.map((reservation) => `<article class="reservation-item"><div><b>${escapeHtml(reservation.numero)} · ${escapeHtml(reservation.cliente.nombre)}</b><small>Salida prevista ${formatDate(reservation.salida_at)} · cuenta corriente aún sin movimiento</small></div><div class="reservation-lines">${reservation.lineas.map((line) => `<span>${line.cantidad} ${label(line.tipo_envase)} · ${label(line.propiedad)}</span>`).join('')}</div><button data-guide-document="${reservation.guia_id}" data-guide-number="${escapeHtml(reservation.numero)}">↓ PDF borrador</button></article>`).join('')
        : '<p>No hay envases reservados en borradores.</p>';
    elements.body.innerHTML = data.data.length
        ? data.data.map((movement) => {
            const guideButton = movement.documento_tipo === 'guia_despacho_envases' && movement.documento_id
                ? `<button class="document-button" data-guide-document="${movement.documento_id}" data-guide-number="${escapeHtml(movement.numero_documento)}">↓ PDF interno</button>`
                : '';
            const emittedButton = movement.guia_emitida?.archivo
                ? `<button class="document-button" data-emitted-guide="${movement.documento_id}" data-emitted-number="${escapeHtml(movement.guia_emitida.numero || movement.numero_documento)}">↓ Guía emitida</button>`
                : '';
            const emittedNote = movement.guia_emitida
                ? (movement.guia_emitida.numero ? ` · Guía N° ${escapeHtml(movement.guia_emitida.numero)}` : ' · sin N° de guía emitida')
                : '';
            const reviewButton = state.identity?.puede_revisar_cuenta_envases
                ? `<button class="review-button" data-review="${movement.id}">Revisar</button>`
                : '';
            const propertyButton = state.identity?.puede_corregir_propiedad_envases && movement.puede_corregir_propiedad
                ? `<button class="property-button" data-correct-property="${escapeHtml(movement.id)}">Corregir propiedad</button>`
                : '';
            const returnButton = state.identity?.puede_corregir_propiedad_envases && movement.puede_corregir_propiedad
                ? `<button class="property-button" data-associate-return="${escapeHtml(movement.id)}">${movement.devolucion ? 'Cambiar devolución CSG' : 'Asociar devolución CSG'}</button>`
                : '';
            const quantityButton = state.identity?.puede_corregir_cantidad_envases && movement.puede_corregir_cantidad
                ? `<button class="property-button" data-correct-quantity="${escapeHtml(movement.id)}">Corregir cantidad</button>`
                : '';
            const historicalButton = state.identity?.puede_ajustar_cuenta_envases && movement.puede_corregir_saldo_historico
                ? `<button data-correct-historical="${escapeHtml(movement.id)}">Corregir saldo anterior</button>` : '';
            const reverseButton = state.identity?.puede_ajustar_cuenta_envases && movement.puede_revertir_ajuste
                ? `<button data-reverse-adjustment="${escapeHtml(movement.id)}">Revertir asiento</button>` : '';
            const reassignButton = state.identity?.puede_ajustar_cuenta_envases && movement.puede_reasignar
                ? `<button class="property-button" data-reassign="${escapeHtml(movement.id)}">Reasignar guía</button>` : '';
            const producerButton = state.identity?.puede_ajustar_cuenta_envases && movement.puede_reasignar_productor
                ? `<button class="property-button" data-reassign-producer="${escapeHtml(movement.id)}">Reasignar movimiento a otro productor / CSG</button>` : '';
            // Reparto entre productores de esta guía: trazabilidad interna, el estado de cuenta no lo muestra.
            const producerNote = (movement.reasignaciones_productor || []).map((entry) => ` · ${entry.cantidad} a CSG ${escapeHtml(entry.destino.codigo)}`
                + ` (desde ${entry.origen.codigo ? `CSG ${escapeHtml(entry.origen.codigo)}` : 'sin productor'})`).join('');
            // De dónde a dónde se movió la guía: solo en el kardex interno, el estado de cuenta no lo muestra.
            const reassignNote = movement.reasignacion?.desde_cuenta
                ? ` · ${movement.reasignacion.deshace ? 'deshace reasignación' : 'reasignada'}: ${escapeHtml(placeName(movement.reasignacion.desde_cuenta))} → ${escapeHtml(placeName(movement.reasignacion.hacia_cuenta))}`
                : '';
            const returnNote = movement.devolucion ? ` · ${escapeHtml(returnLabel(movement.devolucion))}` : '';
            // Ajuste hecho en Romana solo sobre la cuenta: se corrige o se deshace desde esa recepción.
            const receptionAdjustment = movement.ajuste_recepcion
                ? ` · ${escapeHtml(movement.ajuste_recepcion.numero_recepcion)}: ${escapeHtml(movement.ajuste_recepcion.lado)} ${movement.ajuste_recepcion.registro} → ${movement.ajuste_recepcion.correcto}`
                : '';
            const documentNote = movement.cuenta_corregida ? ` · saldo anterior vigente: ${signed(movement.impacto_cuenta_vigente)}` : movement.corregido ? ' · propiedad corregida' : movement.cantidad_corregida ? ' · cantidad corregida' : movement.correccion_propiedad ? ' · ajuste de propiedad' : movement.correccion_cantidad ? ' · ajuste de cantidad' : '';
            const correction = movement.correccion_propiedad || movement.correccion_cantidad || movement.ajuste_cuenta || movement.correccion_cuenta || movement.reasignacion;
            const trace = correction
                ? `<br><small>Motivo: ${escapeHtml(correction.motivo)} · ${formatDate(correction.corregido_at || correction.registrado_at)} · ${escapeHtml(movement.creado_por?.nombre || '')}</small>`
                : '';
            const account = movement.impacto_cuenta === 0
                ? '<td class="impact-none" title="No mueve la cuenta de ningún cliente">—</td>'
                : `<td class="${movement.impacto_cuenta < 0 ? 'impact-negative' : 'impact-positive'}">${signed(movement.impacto_cuenta)}</td>`;
            return `<tr><td>${formatDate(movement.ocurrido_at)}</td><td><b>${escapeHtml(movement.cliente?.nombre)}</b><br><small>${escapeHtml(movement.movimiento)} · ${escapeHtml(movement.numero_documento)}${emittedNote}${returnNote}${receptionAdjustment}${reassignNote}${producerNote}${documentNote}</small>${trace}</td><td>${escapeHtml(typeName(movement.tipo_envase))} · ${movement.cantidad}</td>${account}<td class="impact-stock">${signed(movement.impacto_existencia)}</td><td>${escapeHtml(label(movement.propiedad))}</td><td>${escapeHtml(label(movement.estado_revision))}</td><td><div class="table-actions">${guideButton}${emittedButton}${reviewButton}${propertyButton}${returnButton}${quantityButton}${historicalButton}${reverseButton}${reassignButton}${producerButton}${!guideButton && !reviewButton && !propertyButton && !returnButton && !quantityButton && !historicalButton && !reverseButton && !reassignButton && !producerButton ? '—' : ''}</div></td></tr>`;
        }).join('')
        : '<tr><td colspan="8">Aún no hay movimientos confirmados.</td></tr>';
}

async function load() {
    busy(true, 'Actualizando cuenta corriente…');
    try {
        const parameters = new URLSearchParams(new FormData(elements.filters));
        for (const [key, value] of [...parameters]) {
            if (!value) parameters.delete(key);
        }
        render(await api(`/api/envases/cuenta-corriente/movimientos?${parameters}`));
        state.parameters = parameters;
    } catch (error) {
        toast(error.message, true);
    } finally {
        busy(false);
    }
}

function updateHistoricalPreview() {
    const origin = state.historical?.origin;
    if (!origin) return;
    const fields = elements.historicalForm.elements;
    const correct = Number(fields.sentido.value) * Number(fields.cantidad.value);
    const delta = correct - origin.impacto_cuenta_vigente;
    const balance = state.balances.find((line) => line.cliente.id === origin.cliente.id && line.tipo_envase === origin.tipo_envase)?.saldo;
    elements.historicalPreview.textContent = `Importe del asiento: ${signed(origin.impacto_cuenta_vigente)} → ${signed(correct)}. Corrección: ${signed(delta)} envases.`
        + (balance === undefined ? '' : ` Saldo total de este tipo: ${signed(balance)} → ${signed(balance + delta)}.`);
}
elements.body.addEventListener('click', (event) => {
    const button = event.target.closest('[data-correct-historical]');
    if (!button || !state.identity?.puede_ajustar_cuenta_envases) return;
    const origin = state.movements.find((item) => item.id === button.dataset.correctHistorical);
    if (!origin) return;
    state.historical = { origin, operacion_id: accountOperationId() };
    elements.historicalForm.reset(); elements.historicalError.textContent = '';
    elements.historicalForm.elements.cantidad.value = Math.abs(origin.impacto_cuenta_vigente);
    elements.historicalForm.elements.sentido.value = origin.impacto_cuenta_vigente < 0 ? '-1' : '1';
    elements.historicalSummary.textContent = `${origin.cliente.nombre} · ${typeName(origin.tipo_envase)} · ${origin.numero_documento}`;
    updateHistoricalPreview(); elements.historicalDialog.showModal();
});
byId('historicalBalanceCancel').addEventListener('click', () => elements.historicalDialog.close());
elements.body.addEventListener('click', (event) => {
    const button = event.target.closest('[data-reassign]');
    if (!button || !state.identity?.puede_ajustar_cuenta_envases) return;
    const movement = state.movements.find((item) => item.id === button.dataset.reassign);
    if (movement) void reassignment.open(movement);
});
elements.body.addEventListener('click', (event) => {
    const button = event.target.closest('[data-reassign-producer]');
    if (!button || !state.identity?.puede_ajustar_cuenta_envases) return;
    const movement = state.movements.find((item) => item.id === button.dataset.reassignProducer);
    if (movement) void producerReassignment.open(movement, state.parameters.get('buscar'));
});
elements.balances.addEventListener('click', async (event) => {
    const button = event.target.closest('[data-producer-movements]');
    if (!button || !state.identity?.puede_ajustar_cuenta_envases) return;
    const client = state.balances.find((line) => line.cliente.id === button.dataset.producerMovements)?.cliente;
    if (!client) return;

    const { cliente_id: clientFilter, buscar: guideFilter } = elements.filters.elements;
    if (![...clientFilter.options].some((option) => option.value === client.id)) {
        clientFilter.add(new Option(`${client.codigo} · ${client.nombre}`, client.id));
    }
    clientFilter.value = client.id;
    byId('container-accounts-tab-movements').click();
    await load();
    guideFilter.focus();
});
elements.historicalForm.addEventListener('input', updateHistoricalPreview);
elements.historicalForm.addEventListener('submit', async (event) => {
    event.preventDefault();
    const submit = elements.historicalForm.querySelector('[type="submit"]');
    const { origin, operacion_id } = state.historical;
    const fields = elements.historicalForm.elements;
    submit.disabled = true; elements.historicalError.textContent = '';
    try {
        await api(`/api/envases/cuenta-corriente/movimientos/${origin.id}/corregir-saldo-historico`, { method: 'POST', body: JSON.stringify({
            operacion_id, impacto_conocido: origin.impacto_cuenta_vigente,
            saldo_correcto: Number(fields.sentido.value) * Number(fields.cantidad.value),
            es_saldo_historico: fields.es_saldo_historico.checked, motivo: fields.motivo.value.trim(),
        }) });
        elements.historicalDialog.close(); toast('Saldo anterior corregido con trazabilidad. La existencia no cambió.'); await load();
    } catch (error) { elements.historicalError.textContent = error.message; }
    finally { submit.disabled = false; }
});

function updateAdjustmentPreview() {
    const form = elements.adjustmentForm.elements;
    const origin = state.adjustment?.origin;
    const client = origin?.cliente?.id || form.cliente_id.value;
    const type = origin?.tipo_envase || form.tipo_envase.value;
    const balance = state.balances.find((line) => line.cliente.id === client && line.tipo_envase === type)?.saldo || 0;
    const delta = origin ? -origin.impacto_cuenta : Number(form.cantidad.value);
    elements.adjustmentPreview.textContent = Number.isInteger(delta) && delta !== 0
        ? `Saldo actual de este tipo (todas las propiedades): ${signed(balance)} → ${signed(balance + delta)}. Ajuste: ${signed(delta)} envases.`
        : 'Indique una cantidad entera distinta de cero.';
}

function openAdjustment(origin = null) {
    const season = state.catalogs.temporadas.find((item) => item.activa);
    const selected = elements.filters.elements.temporada_id.value;
    if (!season || (selected && selected !== season.id)) {
        toast('Seleccione la temporada activa para registrar un asiento.', true);
        return;
    }
    elements.adjustmentForm.reset();
    elements.adjustmentFields.disabled = Boolean(origin);
    elements.adjustmentFields.hidden = Boolean(origin);
    elements.adjustmentTitle.textContent = origin ? `Revertir ${origin.numero_documento}` : 'Registrar apertura o ajuste';
    elements.adjustmentForm.elements.cliente_id.value = elements.filters.elements.cliente_id.value;
    elements.adjustmentForm.elements.fecha.value = state.catalogs.hoy;
    elements.adjustmentForm.elements.fecha.max = state.catalogs.hoy;
    elements.adjustmentForm.elements.fecha.min = origin?.ocurrido_at?.slice(0, 10) || '';
    elements.adjustmentError.textContent = '';
    state.adjustment = { origin, operacion_id: accountOperationId(), temporada_id: season.id };
    updateAdjustmentPreview();
    elements.adjustmentDialog.showModal();
}

elements.adjustmentNew.addEventListener('click', () => openAdjustment());
byId('statementCancel').addEventListener('click', () => elements.statementDialog.close());
elements.statementDialog.addEventListener('click', (event) => {
    const select = event.target.closest('[data-statement-select]');
    if (!select) return;
    elements.statementTypes.querySelectorAll('input').forEach((input) => { input.checked = select.dataset.statementSelect === 'all'; });
    elements.statementError.textContent = '';
});
elements.statementDialog.addEventListener('cancel', (event) => { if (elements.statementSubmit.disabled) event.preventDefault(); });
elements.statementForm.addEventListener('change', (event) => {
    if (event.target.name === 'formato') showStatementFormat(event.target.value);
});
elements.statementForm.addEventListener('submit', async (event) => {
    event.preventDefault();
    const form = elements.statementForm;
    const types = [...elements.statementTypes.querySelectorAll('input:checked')].map((input) => input.value);
    if (!types.length) {
        elements.statementError.textContent = 'Marca al menos un envase.';
        return;
    }
    const format = form.querySelector('[name="formato"]:checked')?.value || 'pdf';
    elements.statementError.textContent = '';
    elements.statementSubmit.disabled = true;
    elements.statementSubmit.textContent = 'Generando…';
    try {
        await download(
            statementPath(form.elements.cliente_id.value, format, types, form.elements.productor.value),
            `estado-cuenta-envases.${format}`,
            'No fue posible generar el estado de cuenta.',
        );
        elements.statementDialog.close();
    } catch (error) {
        elements.statementError.textContent = error.message;
    } finally {
        elements.statementSubmit.disabled = false;
        elements.statementSubmit.textContent = 'Descargar';
    }
});
elements.adjustmentCancel.addEventListener('click', () => elements.adjustmentDialog.close());
elements.adjustmentForm.addEventListener('input', updateAdjustmentPreview);
elements.adjustmentForm.addEventListener('submit', async (event) => {
    event.preventDefault();
    const submit = elements.adjustmentForm.querySelector('[type="submit"]');
    const { origin, operacion_id, temporada_id } = state.adjustment;
    const fields = Object.fromEntries(new FormData(elements.adjustmentForm));
    const body = origin
        ? { operacion_id, fecha: fields.fecha, motivo: fields.motivo }
        : { ...fields, operacion_id, temporada_id, cantidad: Number(fields.cantidad) };
    submit.disabled = true;
    elements.adjustmentError.textContent = '';
    try {
        await api(origin ? `/api/envases/cuenta-corriente/movimientos/${origin.id}/revertir-ajuste` : '/api/envases/cuenta-corriente/ajustes', {
            method: 'POST', body: JSON.stringify(body),
        });
        elements.adjustmentDialog.close();
        toast('Asiento registrado en la cuenta de envases.');
        await load();
    } catch (error) {
        elements.adjustmentError.textContent = error.message;
    } finally {
        submit.disabled = false;
    }
});

elements.login.addEventListener('submit', async (event) => {
    event.preventDefault();
    elements.loginError.textContent = '';
    try {
        const data = await api('/api/acceso-oficina', {
            method: 'POST',
            body: JSON.stringify(Object.fromEntries(new FormData(elements.login))),
        });
        state.token = data.token;
        state.identity = data.usuario;
        localStorage.setItem(keys.token, data.token);
        localStorage.setItem(keys.identity, JSON.stringify(data.usuario));
        if (!showOffice()) throw new Error('Este usuario no tiene acceso a cuenta corriente de envases.');
        await loadCatalogs();
        await load();
    } catch (error) {
        elements.loginError.textContent = error.message;
    }
});

elements.logout.addEventListener('click', () => {
    localStorage.removeItem(keys.token);
    localStorage.removeItem(keys.identity);
    location.reload();
});
elements.reload.addEventListener('click', load);
elements.movementsExcel.addEventListener('click', async () => {
    busy(true, 'Generando Excel de movimientos…');
    try {
        await download(
            `/api/envases/cuenta-corriente/movimientos/excel?${state.parameters}`,
            'cuenta-envases.xlsx',
            'No fue posible generar el Excel de movimientos.',
        );
    } catch (error) {
        toast(error.message, true);
    } finally {
        busy(false);
    }
});
elements.filters.addEventListener('submit', (event) => {
    event.preventDefault();
    load();
});
document.addEventListener('click', async (event) => {
    const reverseButton = event.target.closest('[data-reverse-adjustment]');
    if (reverseButton) {
        const origin = state.movements.find((item) => item.id === reverseButton.dataset.reverseAdjustment);
        if (origin) openAdjustment(origin);
        return;
    }
    const reviewButton = event.target.closest('[data-review]');
    const propertyButton = event.target.closest('[data-correct-property]');
    const quantityButton = event.target.closest('[data-correct-quantity]');
    const returnButton = event.target.closest('[data-associate-return]');
    const documentButton = event.target.closest('[data-guide-document]');
    const statementButton = event.target.closest('[data-statement]');
    const emittedButton = event.target.closest('[data-emitted-guide]');
    if (emittedButton) {
        try {
            await download(
                `/api/envases/guias-despacho/${emittedButton.dataset.emittedGuide}/archivo-guia`,
                `guia-despacho-${emittedButton.dataset.emittedNumber.toLowerCase()}`,
                'No fue posible descargar la guía emitida.',
            );
        } catch (error) {
            toast(error.message, true);
        }
    }
    if (statementButton) openStatement(statementButton.dataset.statement, statementButton.dataset.format);
    if (reviewButton) {
        elements.reviewForm.reset();
        elements.reviewForm.elements.movimiento_id.value = reviewButton.dataset.review;
        elements.reviewError.textContent = '';
        elements.reviewDialog.showModal();
    }
    if (propertyButton) {
        const movement = state.movements.find((item) => item.id === propertyButton.dataset.correctProperty);
        if (!movement) return;
        elements.propertyForm.reset();
        elements.propertyForm.elements.movimiento_id.value = movement.id;
        elements.propertyForm.elements.concepto_envases.value = movement.propiedad === 'propia' ? 'arriendo' : 'compra';
        updatePropertySummary(movement);
        elements.propertyError.textContent = '';
        elements.propertyDialog.showModal();
    }
    if (returnButton) {
        const movement = state.movements.find((item) => item.id === returnButton.dataset.associateReturn);
        if (movement) await openReturn(movement);
    }
    if (quantityButton) {
        const movement = state.movements.find((item) => item.id === quantityButton.dataset.correctQuantity);
        if (!movement) return;
        elements.quantityForm.reset();
        elements.quantityForm.elements.movimiento_id.value = movement.id;
        elements.quantityForm.elements.cantidad_correcta.max = movement.cantidad - 1;
        elements.quantityError.textContent = '';
        updateQuantitySummary(movement);
        elements.quantityDialog.showModal();
    }
    if (documentButton) {
        try {
            await downloadGuide(
                documentButton.dataset.guideDocument,
                documentButton.dataset.guideNumber,
            );
        } catch (error) {
            toast(error.message, true);
        }
    }
});
function updatePropertySummary(movement) {
    const target = elements.propertyForm.elements.concepto_envases.value === 'arriendo' ? 'Arrendada' : 'Propia';
    elements.propertySummary.textContent = `${movement.numero_documento} · ${movement.cliente?.nombre || ''} · ${label(movement.propiedad)} → ${target}`;
}
elements.propertyForm.elements.concepto_envases.addEventListener('change', () => {
    const movement = state.movements.find((item) => item.id === elements.propertyForm.elements.movimiento_id.value);
    if (movement) updatePropertySummary(movement);
});
elements.propertyCancel.addEventListener('click', () => elements.propertyDialog.close());
const RETURN_INCOMES = ['recepcion_arriendo', 'recepcion_compra', 'devolucion_envases'];
const PROPERTY_NAMES = { cliente: 'Del cliente', propia: 'Propios', arrendada: 'Arrendados' };
function returnLabel(devolucion) {
    const producer = devolucion?.productor;
    const guide = devolucion?.guia_salida ? `devuelve guía ${devolucion.guia_salida}` : '';
    // Comprador de fruta comercial sin CSG: viaja con código «RUT …» (ver CompradorEnvases).
    if (devolucion?.comprador) return [`Devolución de comprador ${devolucion.comprador.nombre} (RUT ${producer?.codigo?.replace(/^RUT /, '') || devolucion.comprador.rut})`, guide].filter(Boolean).join(' · ');
    if (!producer?.codigo) return 'Devolución sin productor';
    return ['Devolución CSG ' + producer.codigo, producer.nombre, guide].filter(Boolean).join(' · ');
}
// Fecha y hora local de la planta para un campo datetime-local.
function localDateTime(value) {
    const date = new Date(value);
    if (Number.isNaN(date.getTime())) return '';
    const pad = (number) => String(number).padStart(2, '0');
    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`;
}
function returnIncomes(movement) {
    // Todas las líneas vigentes de la recepción: la asociación aplica a la recepción completa.
    const lines = state.movements.filter((item) => item.recepcion_romana_id && item.recepcion_romana_id === movement.recepcion_romana_id
        && RETURN_INCOMES.includes(item.tipo_movimiento) && !item.corregido && !item.correccion_propiedad);
    return lines.length ? lines : [movement];
}
async function openReturn(movement) {
    const form = elements.returnForm.elements;
    elements.returnForm.reset();
    elements.returnError.textContent = '';
    elements.returnExits.innerHTML = '';
    form.movimiento_id.value = movement.id;
    const lines = returnIncomes(movement);
    elements.returnSummary.textContent = `${movement.numero_documento} · ${movement.cliente?.nombre || ''} · ${lines.map((line) => `${line.cantidad} ${typeName(line.tipo_envase)} (${PROPERTY_NAMES[line.propiedad] || label(line.propiedad)})`).join(' · ')} · ingreso ${formatDate(movement.ocurrido_at)}`;
    elements.returnProperties.innerHTML = '<legend>Propiedad de cada envase devuelto</legend>' + lines.map((line) => `<label><span>${escapeHtml(typeName(line.tipo_envase))} · ${line.cantidad}</span><select name="propiedad_${escapeHtml(line.tipo_envase)}" data-return-type="${escapeHtml(line.tipo_envase)}" required>${Object.entries(PROPERTY_NAMES).map(([value, name]) => `<option value="${value}"${value === line.propiedad ? ' selected' : ''}>${name}</option>`).join('')}</select></label>`).join('');
    form.devolucion_guia_salida.value = movement.devolucion?.guia_salida || movement.numero_documento || '';
    form.ingreso_at.value = localDateTime(movement.ocurrido_at);
    form.ingreso_at.max = localDateTime(new Date().toISOString());
    form.devolucion_productor_csg_id.innerHTML = '<option value="">Cargando productores…</option>';
    elements.returnDialog.showModal();
    try {
        const producers = (await api(`/api/envases/devoluciones/productores/${encodeURIComponent(movement.cliente.id)}`)).data;
        form.devolucion_productor_csg_id.innerHTML = '<option value="">Seleccionar productor</option>' + producers
            .map((producer) => `<option value="${escapeHtml(producer.id)}">CSG ${escapeHtml(producer.codigo)} · ${escapeHtml(producer.nombre)}</option>`).join('');
        if (movement.devolucion?.productor?.id) form.devolucion_productor_csg_id.value = movement.devolucion.productor.id;
        if (!producers.length) elements.returnError.textContent = 'El cliente no tiene productores CSG activos. Asócialos antes de registrar la devolución.';
    } catch (error) {
        form.devolucion_productor_csg_id.innerHTML = '<option value="">Seleccionar productor</option>';
        elements.returnError.textContent = error.message;
    }
    if (form.devolucion_guia_salida.value) await lookupReturnExit();
}
// Lo que salió con la guía: productor y propiedad, para no interpretar a mano.
async function lookupReturnExit() {
    const form = elements.returnForm.elements;
    const movement = state.movements.find((item) => item.id === form.movimiento_id.value);
    const number = form.devolucion_guia_salida.value.trim();
    elements.returnExits.innerHTML = '';
    if (!movement || !number) return;
    try {
        const result = (await api(`/api/envases/devoluciones/salida?${new URLSearchParams({ cliente_id: movement.cliente.id, numero: number })}`)).data;
        state.returnExits = result.salidas;
        const exits = result.salidas.map((exit, index) => `<article class="return-dialog__exit"><div><b>${exit.origen === 'destare' ? 'Destare' : 'Despacho'} · ${escapeHtml(exit.documento)} · ${formatDate(exit.fecha?.replace(' ', 'T'))}</b><small>${exit.productor ? `CSG ${escapeHtml(exit.productor.codigo)} · ${escapeHtml(exit.productor.nombre)}` : 'Sin productor CSG'} · ${exit.envases.map((line) => `${line.cantidad} ${escapeHtml(typeName(line.tipo_envase))} (${PROPERTY_NAMES[line.propiedad] || label(line.propiedad)})`).join(' · ')}</small></div><button class="secondary-button" type="button" data-use-exit="${index}">Usar esta salida</button></article>`);
        const others = result.devoluciones.filter((item) => item.id !== movement.recepcion_romana_id);
        const notice = !result.salidas.length
            ? `<p class="return-dialog__notice">No hay salidas registradas con la guía ${escapeHtml(result.numero)} para este cliente. Puedes asociar la devolución indicando el productor y la propiedad.</p>`
            : others.length ? `<p class="return-dialog__notice">Esta guía ya tiene devoluciones registradas: ${others.map((item) => `${escapeHtml(item.numero_recepcion)} (${escapeHtml(item.fecha || '')})`).join(', ')}.</p>` : '';
        elements.returnExits.innerHTML = exits.join('') + notice;
        if (result.salidas.length === 1) useReturnExit(0);
    } catch (error) {
        elements.returnError.textContent = error.message;
    }
}
function useReturnExit(index) {
    const exit = state.returnExits?.[index];
    if (!exit) return;
    const form = elements.returnForm.elements;
    if (exit.productor?.id && [...form.devolucion_productor_csg_id.options].some((option) => option.value === exit.productor.id)) {
        form.devolucion_productor_csg_id.value = exit.productor.id;
    }
    elements.returnProperties.querySelectorAll('[data-return-type]').forEach((select) => {
        const lines = exit.envases.filter((line) => line.tipo_envase === select.dataset.returnType);
        // Solo se precarga si ese tipo salió con una única propiedad.
        if (lines.length === 1) select.value = lines[0].propiedad;
    });
}
elements.returnLookup.addEventListener('click', () => { elements.returnError.textContent = ''; void lookupReturnExit(); });
elements.returnExits.addEventListener('click', (event) => {
    const button = event.target.closest('[data-use-exit]');
    if (button) useReturnExit(Number(button.dataset.useExit));
});
elements.returnCancel.addEventListener('click', () => elements.returnDialog.close());
elements.returnForm.addEventListener('submit', async (event) => {
    event.preventDefault();
    const form = elements.returnForm.elements;
    const propiedades = Object.fromEntries([...elements.returnProperties.querySelectorAll('[data-return-type]')]
        .map((select) => [select.dataset.returnType, select.value]));
    try {
        await api(`/api/envases/cuenta-corriente/movimientos/${form.movimiento_id.value}/corregir-propiedad`, {
            method: 'POST',
            body: JSON.stringify({
                concepto_envases: 'devolucion',
                devolucion_productor_csg_id: form.devolucion_productor_csg_id.value,
                devolucion_guia_salida: form.devolucion_guia_salida.value.trim() || null,
                propiedades,
                ingreso_at: form.ingreso_at.value,
                motivo: form.motivo.value,
            }),
        });
        elements.returnDialog.close();
        toast('Ingreso asociado a la devolución del productor. Los ajustes quedaron registrados.');
        await load();
    } catch (error) {
        elements.returnError.textContent = error.message;
    }
});
function updateQuantitySummary(movement) {
    const next = Number(elements.quantityForm.elements.cantidad_correcta.value);
    const difference = Number.isInteger(next) && next > 0 && next < movement.cantidad
        ? ` → ${next} (ajuste −${movement.cantidad - next})` : ' → …';
    elements.quantitySummary.textContent = `${movement.numero_documento} · ${movement.cliente?.nombre || ''} · ${label(movement.tipo_envase)} ${movement.cantidad}${difference}`;
}
elements.quantityForm.elements.cantidad_correcta.addEventListener('input', () => {
    const movement = state.movements.find((item) => item.id === elements.quantityForm.elements.movimiento_id.value);
    if (movement) updateQuantitySummary(movement);
});
elements.quantityCancel.addEventListener('click', () => elements.quantityDialog.close());
elements.quantityForm.addEventListener('submit', async (event) => {
    event.preventDefault();
    const data = Object.fromEntries(new FormData(elements.quantityForm));
    try {
        await api(`/api/envases/cuenta-corriente/movimientos/${data.movimiento_id}/corregir-cantidad`, {
            method: 'POST',
            body: JSON.stringify({ cantidad_correcta: Number(data.cantidad_correcta), motivo: data.motivo }),
        });
        elements.quantityDialog.close();
        toast('Cantidad corregida. El ajuste quedó registrado.');
        await load();
    } catch (error) {
        elements.quantityError.textContent = error.message;
    }
});
elements.propertyForm.addEventListener('submit', async (event) => {
    event.preventDefault();
    const data = Object.fromEntries(new FormData(elements.propertyForm));
    try {
        await api(`/api/envases/cuenta-corriente/movimientos/${data.movimiento_id}/corregir-propiedad`, {
            method: 'POST',
            body: JSON.stringify({ concepto_envases: data.concepto_envases, motivo: data.motivo }),
        });
        elements.propertyDialog.close();
        toast('Propiedad corregida. Los ajustes quedaron registrados.');
        await load();
    } catch (error) {
        elements.propertyError.textContent = error.message;
    }
});
elements.reviewForm.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (event.submitter?.value === 'cancel') {
        elements.reviewDialog.close();
        return;
    }
    const data = Object.fromEntries(new FormData(elements.reviewForm));
    try {
        await api(`/api/envases/cuenta-corriente/movimientos/${data.movimiento_id}/revisar`, {
            method: 'POST',
            body: JSON.stringify({ estado: data.estado, nota: data.nota }),
        });
        elements.reviewDialog.close();
        toast('Chequeo registrado.');
        await load();
    } catch (error) {
        elements.reviewError.textContent = error.message;
    }
});

if (state.token && showOffice()) {
    busy(true, 'Cargando cuenta corriente…');
    loadCatalogs().then(load).catch((error) => {
        toast(error.message, true);
        busy(false);
    });
}

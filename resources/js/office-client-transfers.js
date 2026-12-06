import { byId, escapeHtml as esc, message, officeSession } from './shared/packed-fruit-office-session.js';
import { officeCode } from './shared/folios-display.js';
import { createUuid } from './shared/uuid.js';

// Transferencia de folios PT completos entre clientes (compra dentro de la planta).
const api = '/api/transferencias-cliente-pt';
const format = new Intl.NumberFormat('es-CL');
const dateTime = new Intl.DateTimeFormat('es-CL', { dateStyle: 'short', timeStyle: 'short', timeZone: 'America/Santiago' });
const form = byId('transferForm');
const submit = byId('transferSubmit');
const reviewButton = byId('transferReview');
let reviewed = null;
let sessionVersion = 0;
let writing = false;

const notify = (text, error = false) => message(text, error, 'transferNotice');
const formError = (text = '') => { byId('transferError').textContent = text; };
const folios = () => [...new Set(String(form.elements.folios.value || '').split(/[\s,;]+/).map((value) => value.trim().toUpperCase()).filter(Boolean))];
const selection = () => ({
    cliente_origen_id: form.elements.cliente_origen_id.value,
    cliente_destino_id: form.elements.cliente_destino_id.value,
    folios: folios(),
});

function reset() {
    sessionVersion += 1;
    reviewed = null;
    writing = false;
    form.reset();
    delete form.dataset.operation;
    delete form.dataset.payload;
    byId('transferReviewResult').classList.add('is-hidden');
    submit.disabled = true;
}

const session = officeSession('puede_consultar_catalogo_cargas', () => load(), reset, { messageId: 'transferNotice' });

async function load() {
    const version = sessionVersion;
    const [options, history] = await Promise.all([session.request(`${api}/opciones`), session.request(api)]);
    if (version !== sessionVersion) return;
    const clients = options.data.clientes.map((client) => `<option value="${esc(client.id)}">${esc(client.nombre)}</option>`).join('');
    for (const select of [form.elements.cliente_origen_id, form.elements.cliente_destino_id]) {
        const current = select.value;
        select.innerHTML = `<option value="">Selecciona</option>${clients}`;
        select.value = current;
    }
    byId('transferPanel').classList.toggle('is-hidden', history.permisos?.transferir !== true);
    renderHistory(history.data);
}

function renderHistory(rows) {
    byId('transferRows').innerHTML = rows.map((row) => `<tr>
        <td>${officeCode(row.codigo, esc)}${row.referencia ? `<small>${esc(row.referencia)}</small>` : ''}</td>
        <td>${esc(row.cliente_origen?.nombre ?? '—')} → <strong>${esc(row.cliente_destino?.nombre ?? '—')}</strong></td>
        <td>${row.folios.map((linea) => officeCode(linea.numero_folio, esc)).join(' ')}</td>
        <td>${format.format(row.cajas)}</td>
        <td>${esc(row.motivo)}</td>
        <td><time datetime="${esc(row.transferida_at)}">${dateTime.format(new Date(row.transferida_at))}</time><small>${esc(row.usuario?.name ?? '—')}</small></td>
    </tr>`).join('') || '<tr><td colspan="6"><span class="folios-bandeja__estado">Todavía no hay transferencias.</span></td></tr>';
}

function invalidate() {
    reviewed = null;
    submit.disabled = true;
    byId('transferReviewResult').classList.add('is-hidden');
}

function validSelection(data) {
    if (!data.cliente_origen_id || !data.cliente_destino_id) return 'Selecciona vendedor y comprador.';
    if (data.cliente_origen_id === data.cliente_destino_id) return 'El vendedor y el comprador deben ser clientes distintos.';
    if (data.folios.length < 1 || data.folios.length > 100) return 'Indica entre 1 y 100 folios.';
    return '';
}

reviewButton.addEventListener('click', async () => {
    const data = selection();
    formError(validSelection(data));
    if (validSelection(data) || writing) return;
    const version = sessionVersion;
    reviewButton.disabled = true;
    try {
        const result = await session.request(`${api}/revisar`, { method: 'POST', body: JSON.stringify(data) });
        if (version !== sessionVersion) return;
        const { folios: ok, errores } = result.data;
        byId('transferReviewRows').innerHTML = ok.map((folio) => `<tr>
            <td>${officeCode(folio.numero_folio, esc)}</td><td>${esc(folio.tipo_bulto)}</td><td>${esc(folio.exportadora ?? '—')}</td>
            <td>${format.format(folio.cajas)}</td><td>${esc([folio.camara, folio.ubicacion].filter(Boolean).join(' · ') || 'Sin ubicar')}</td>
        </tr>`).join('');
        byId('transferRejected').innerHTML = errores.map((error) => `<li data-transfer-error="${esc(error.folio)}">${esc(error.mensaje)}</li>`).join('');
        const boxes = ok.reduce((total, folio) => total + folio.cajas, 0);
        byId('transferSummary').textContent = errores.length
            ? `${errores.length} folio(s) no se pueden transferir. Corrige la lista para continuar.`
            : `${ok.length} folio(s) · ${format.format(boxes)} cajas listas para transferir.`;
        byId('transferReviewResult').classList.remove('is-hidden');
        reviewed = errores.length === 0 ? JSON.stringify(data) : null;
        submit.disabled = reviewed === null;
        submit.textContent = `Transferir ${ok.length} folio(s)`;
    } catch (error) {
        formError(error.message);
    } finally {
        reviewButton.disabled = false;
    }
});

for (const name of ['cliente_origen_id', 'cliente_destino_id', 'folios']) {
    form.elements[name].addEventListener('input', invalidate);
}

form.addEventListener('submit', async (event) => {
    event.preventDefault();
    const data = selection();
    if (writing || reviewed !== JSON.stringify(data)) {
        formError('Revisa los folios antes de transferir.');
        return;
    }
    const motivo = String(form.elements.motivo.value || '').trim();
    if (motivo.length < 10) {
        formError('Explica el motivo de la transferencia (al menos 10 caracteres).');
        return;
    }
    const payload = { ...data, motivo, referencia: String(form.elements.referencia.value || '').trim() || null };
    // Un reintento con los mismos datos (p. ej. tras perder la conexión) reutiliza el UUID.
    const fingerprint = JSON.stringify(payload);
    if (form.dataset.payload !== fingerprint) {
        form.dataset.operation = createUuid();
        form.dataset.payload = fingerprint;
    }
    const version = sessionVersion;
    writing = true;
    submit.disabled = true;
    formError();
    try {
        const result = await session.request(api, { method: 'POST', body: JSON.stringify({ ...payload, operacion_id: form.dataset.operation }) });
        if (version !== sessionVersion) return;
        notify(`${result.data.codigo}: ${result.data.cantidad_folios} folio(s) transferidos a ${result.data.cliente_destino?.nombre}.`);
        reset();
        await load();
    } catch (error) {
        if (version === sessionVersion) {
            formError(error.message);
            submit.disabled = false;
        }
    } finally {
        if (version === sessionVersion) writing = false;
    }
});

session.start();

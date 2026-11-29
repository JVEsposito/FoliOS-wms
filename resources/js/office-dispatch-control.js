import { ESTADOS_PALLET, GRUPOS_ENCABEZADO, gruposEncabezado, orientacion, palletsOrdenados, palletsSinTemperatura, temperatura, termografosEncabezado, textoValor, tonoInspeccion } from './shared/dispatch-control.js';

const byId = (id) => document.getElementById(id);
const elements = {
    access: byId('officeAccess'), app: byId('officeApp'), login: byId('officeLoginForm'), loginError: byId('officeLoginError'),
    userName: byId('officeUserName'), userRole: byId('officeUserRole'), initials: byId('officeInitials'), logout: byId('officeLogoutButton'),
    filters: byId('dcxFilters'), rows: byId('dcxRows'), count: byId('dcxCount'), page: byId('dcxPage'), prev: byId('dcxPrev'), next: byId('dcxNext'),
    detail: byId('dcxDetail'), detailState: byId('dcxDetailState'), detailTitle: byId('dcxDetailTitle'), detailMeta: byId('dcxDetailMeta'),
    download: byId('dcxDownload'), missing: byId('dcxMissing'), kpis: byId('dcxKpis'), header: byId('dcxHeader'), inspection: byId('dcxInspection'),
    thermographs: byId('dcxThermographs'), thermographCards: byId('dcxThermographCards'),
    pallets: byId('dcxPallets'), closing: byId('dcxClosing'), photos: byId('dcxPhotos'), photosPending: byId('dcxPhotosPending'),
    photosPdf: byId('dcxPhotosPdf'), photosPdfText: byId('dcxPhotosPdfText'), photosPdfButton: byId('dcxPhotosPdfButton'),
    print: byId('dcxPrint'), printText: byId('dcxPrintText'), printForm: byId('dcxPrintForm'), printTemps: byId('dcxPrintTemps'), printError: byId('dcxPrintError'),
    reopen: byId('dcxReopen'), reopenForm: byId('dcxReopenForm'), reopenError: byId('dcxReopenError'),
    history: byId('dcxHistory'), historyList: byId('dcxHistoryList'),
    edit: byId('dcxEdit'), close: byId('dcxClose'), editor: byId('dcxEditor'), editorForm: byId('dcxEditorForm'),
    editorFields: byId('dcxEditorFields'), editorError: byId('dcxEditorError'), cancelEdit: byId('dcxCancelEdit'),
    photoForm: byId('dcxPhotoForm'), photoType: byId('dcxPhotoType'), photoError: byId('dcxPhotoError'),
    loading: byId('officeLoading'), loadingText: byId('officeLoadingText'), toasts: byId('officeToasts'),
};
const keys = { token: 'estiba_wms_office_token', identity: 'estiba_wms_office_identity' };
const state = { token: localStorage.getItem(keys.token), identity: readJson(keys.identity), catalog: null, page: 1, lastPage: 1, control: null, photoUrls: [], reopenOperation: null, tempsOperation: null };
let editOperation = null;
let closeOperation = null;
let photoBatch = null;

class ApiError extends Error {
    constructor(message, status = 0) { super(message); this.status = status; }
}
function readJson(key) { try { return JSON.parse(localStorage.getItem(key) || 'null'); } catch { return null; } }
function escapeHtml(value) { return String(value ?? '').replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;').replaceAll('"', '&quot;').replaceAll("'", '&#039;'); }
function formatDate(value) { if (!value) return '—'; const date = new Date(value); return Number.isNaN(date.getTime()) ? '—' : new Intl.DateTimeFormat('es-CL', { dateStyle: 'short', timeStyle: 'short' }).format(date); }
function formatBytes(bytes) { return bytes >= 1048576 ? `${(bytes / 1048576).toFixed(1).replace('.', ',')} MB` : `${Math.max(1, Math.round((bytes || 0) / 1024))} KB`; }
function statusText(value) { return String(value || '').replaceAll('_', ' ').replace(/^./, (letter) => letter.toUpperCase()); }
function errorMessage(data, fallback) { return Object.values(data?.errors || {}).flat()[0] || data?.message || fallback; }
function uuid() { if (typeof crypto.randomUUID === 'function') return crypto.randomUUID(); const bytes = crypto.getRandomValues(new Uint8Array(16)); bytes[6] = (bytes[6] & 15) | 64; bytes[8] = (bytes[8] & 63) | 128; const hex = [...bytes].map((value) => value.toString(16).padStart(2, '0')).join(''); return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`; }
function setBusy(active, text = 'Procesando…') { elements.loadingText.textContent = text; elements.loading.classList.toggle('is-hidden', !active); elements.loading.setAttribute('aria-hidden', String(!active)); }
function toast(message, error = false) { const node = document.createElement('div'); node.className = `toast${error ? ' toast--error' : ''}`; node.textContent = message; elements.toasts.append(node); window.setTimeout(() => node.remove(), 5000); }
// Permiso de la identidad guardada: arriba o dentro de «capacidades» (identidades de otras versiones).
const can = (key) => state.identity?.[key] === true || state.identity?.capacidades?.[key] === true;
const canEdit = (control) => control?.estado === 'borrador' && can('puede_registrar_control_despacho');
const controlPath = (id) => `/api/control-despacho/controles/${encodeURIComponent(id)}`;
function persist(payload) { state.token = payload.token; state.identity = payload.usuario; localStorage.setItem(keys.token, payload.token); localStorage.setItem(keys.identity, JSON.stringify(payload.usuario)); }
function clearSession() { state.token = null; state.identity = null; localStorage.removeItem(keys.token); localStorage.removeItem(keys.identity); elements.app.classList.add('is-hidden'); elements.access.classList.remove('is-hidden'); }

async function request(path, options = {}) {
    const headers = new Headers(options.headers || {});
    headers.set('Accept', options.accept || 'application/json');
    if (state.token) headers.set('Authorization', `Bearer ${state.token}`);
    if (typeof options.body === 'string') headers.set('Content-Type', 'application/json');
    let response;
    try { response = await fetch(path, { ...options, headers }); } catch { throw new ApiError('No fue posible conectar con el servidor.'); }
    if (!response.ok) {
        const data = await response.json().catch(() => ({}));
        if (response.status === 401) clearSession();
        throw new ApiError(errorMessage(data, 'No fue posible completar la operación.'), response.status);
    }
    return response;
}
async function api(path, options = {}) {
    const response = await request(path, options);
    return response.status === 204 ? null : response.json().catch(() => ({}));
}

function showApp() {
    elements.access.classList.add('is-hidden');
    elements.app.classList.remove('is-hidden');
    const name = state.identity?.nombre || 'Usuario';
    if (elements.userName) elements.userName.textContent = name;
    if (elements.userRole) elements.userRole.textContent = statusText(state.identity?.rol);
    if (elements.initials) elements.initials.textContent = name.split(/\s+/).filter(Boolean).slice(0, 2).map((part) => part[0]).join('').toUpperCase();
}

const stateLabel = (estado) => (estado === 'cerrado' ? 'Cerrada' : 'En curso');

async function loadList(page = state.page) {
    const params = new URLSearchParams(Object.entries(Object.fromEntries(new FormData(elements.filters))).filter(([, value]) => value));
    params.set('page', String(page));
    elements.rows.innerHTML = '<tr><td colspan="7">Cargando…</td></tr>';
    try {
        const result = await api(`/api/control-despacho/controles?${params}`);
        state.page = result.meta.current_page;
        state.lastPage = result.meta.last_page;
        elements.count.textContent = `${result.meta.total} ${result.meta.total === 1 ? 'planilla' : 'planillas'}`;
        elements.page.textContent = `${state.page} / ${state.lastPage}`;
        elements.prev.disabled = state.page <= 1;
        elements.next.disabled = state.page >= state.lastPage;
        elements.rows.innerHTML = result.data.length ? result.data.map((row) => `
            <tr data-id="${escapeHtml(row.id)}" tabindex="0" aria-selected="${state.control?.id === row.id}">
                <td><strong>${escapeHtml(row.referencia_embarque || row.carga.codigo)}</strong>${row.referencia_embarque ? `<small>Carga ${escapeHtml(row.carga.codigo)}</small>` : ''}${row.embarque ? `<small>${escapeHtml(row.embarque)}</small>` : ''}</td>
                <td>${escapeHtml(row.exportadora || '—')}</td>
                <td>${escapeHtml(row.contenedor || '—')}${row.tipo_camion ? `<small>${escapeHtml(textoValor(row.tipo_camion))}</small>` : ''}</td>
                <td>${row.pallets}</td>
                <td><span class="dcx-chip" data-tone="${row.estado === 'cerrado' ? 'ok' : 'curso'}">${stateLabel(row.estado)}</span>${row.estado === 'borrador' && row.carga.estado === 'cerrada' ? '<small>Despacho cerrado</small>' : ''}</td>
                <td>${formatDate(row.iniciado_at)}<small>${escapeHtml(row.iniciado_por || '')}</small></td>
                <td>${formatDate(row.cerrado_at)}<small>${escapeHtml(row.cerrado_por || '')}</small></td>
            </tr>`).join('') : '<tr><td colspan="7">No hay planillas con estos filtros.</td></tr>';
    } catch (error) {
        elements.rows.innerHTML = `<tr><td colspan="7">${escapeHtml(error.message)}</td></tr>`;
    }
}

async function openControl(id) {
    setBusy(true, 'Abriendo planilla…');
    try {
        const result = await api(`/api/control-despacho/controles/${encodeURIComponent(id)}`);
        renderControl(result.data);
        elements.rows.querySelectorAll('tr[data-id]').forEach((row) => row.setAttribute('aria-selected', String(row.dataset.id === id)));
        elements.detail.scrollIntoView({ behavior: 'smooth', block: 'start' });
    } catch (error) {
        toast(error.message, true);
    } finally {
        setBusy(false);
    }
}

function definitionList(rows) {
    return `<dl class="dcx-fields">${rows.map((row) => `<div><dt>${escapeHtml(row.etiqueta)}</dt><dd>${escapeHtml(row.valor)}</dd></div>`).join('')}</dl>`;
}

function renderControl(control) {
    const previousId = state.control?.id;
    if (previousId !== control.id || state.control?.version !== control.version) closeOperation = null;
    state.control = control;
    state.reopenOperation = null;
    const catalog = state.catalog;
    elements.detail.classList.remove('is-hidden');
    elements.detailState.textContent = `${stateLabel(control.estado).toUpperCase()} · POEMP R-24`;
    elements.detailTitle.textContent = control.referencia_embarque ? `Embarque ${control.referencia_embarque}` : `Carga ${control.carga.codigo}`;
    elements.detailMeta.textContent = [
        `Carga ${control.carga.codigo}`,
        control.carga.embarque ? `Embarque ${control.carga.embarque}` : null,
        control.carga.anden ? `Andén ${control.carga.anden}` : null,
        `Iniciada ${formatDate(control.iniciado_at)} por ${control.iniciado_por || '—'}`,
        control.cerrado_at ? `Cerrada ${formatDate(control.cerrado_at)} por ${control.cerrado_por || '—'}` : null,
    ].filter(Boolean).join(' · ');

    elements.missing.hidden = control.faltantes_cierre.length === 0;
    elements.missing.innerHTML = control.faltantes_cierre.length
        ? `<strong>Para cerrar falta:</strong><ul>${control.faltantes_cierre.map((item) => `<li>${escapeHtml(item)}</li>`).join('')}</ul>` : '';
    elements.edit.hidden = !canEdit(control);
    elements.close.hidden = !canEdit(control);
    elements.close.disabled = control.faltantes_cierre.length > 0;
    if (previousId !== control.id || !canEdit(control)) {
        photoBatch = null;
        elements.photoForm.reset();
        elements.photoError.textContent = '';
    }
    elements.photoForm.hidden = !canEdit(control);
    const currentType = elements.photoType.value;
    elements.photoType.innerHTML = '<option value="">Selecciona categoría</option>' + catalog.tipos_foto.map(
        (type) => `<option value="${escapeHtml(type.clave)}">${escapeHtml(type.nombre)}</option>`,
    ).join('');
    elements.photoType.value = currentType;

    const totals = control.totales;
    elements.kpis.innerHTML = [
        ['Pallets', totals.pallets], ['Cargados', totals.cargados], ['Con posición', totals.posicionados],
        ['Con T° pulpa', totals.con_temperatura], ['Cajas PCD', totals.cajas_pcd], ['Cajas guía', control.cierre.cajas_guia ?? '—'],
    ].map(([label, value]) => `<div><span>${label}</span><strong>${escapeHtml(textoValor(value))}</strong></div>`).join('');

    elements.header.innerHTML = gruposEncabezado(catalog.encabezado, control.encabezado)
        .filter((group) => group.clave !== 'termografos')
        .map((group) => `<section class="dcx-header-group"><h4>${escapeHtml(group.titulo)}</h4>${definitionList(group.filas)}</section>`).join('') || '<p class="dcx-muted">Sin datos de encabezado.</p>';
    const thermographs = termografosEncabezado(catalog.encabezado, control.encabezado);
    elements.thermographs.hidden = thermographs.length === 0;
    elements.thermographCards.innerHTML = thermographs.map((equipo) => `
        <article class="dcx-thermograph" data-equipo="${escapeHtml(equipo.clave)}" data-interno="${equipo.interno}">
            <h4>${escapeHtml(equipo.titulo)}</h4>
            ${equipo.interno ? '<p class="dcx-thermograph__note">Uso interno · control a puerto</p>' : ''}
            ${definitionList([
                { etiqueta: 'Código del termógrafo', valor: textoValor(equipo.codigo) === '—' ? 'Sin registrar' : textoValor(equipo.codigo) },
                { etiqueta: 'N° de pallet', valor: textoValor(equipo.pallet) === '—' ? 'Sin registrar' : textoValor(equipo.pallet) },
            ])}
        </article>`).join('');
    elements.inspection.innerHTML = catalog.inspeccion.map((item) => {
        const value = control.inspeccion[item.clave];
        return `<li data-tone="${tonoInspeccion(item.clave, value)}"><span>${escapeHtml(item.etiqueta)}</span><strong>${value ? escapeHtml(textoValor(value)) : 'Sin respuesta'}</strong></li>`;
    }).join('');

    const pallets = palletsOrdenados(control.pallets);
    elements.pallets.innerHTML = pallets.length ? pallets.map((pallet) => `
        <tr data-placed="${pallet.posicion ? 'si' : 'no'}">
            <td>${pallet.posicion?.posicion ?? '—'}</td>
            <td>${escapeHtml(orientacion(pallet.posicion?.codigo_pe))}</td>
            <td><strong>${escapeHtml(pallet.numero_folio)}</strong></td>
            <td>${escapeHtml([pallet.especie, pallet.variedad].filter(Boolean).join(' · ') || '—')}</td>
            <td>${escapeHtml(textoValor(pallet.posicion?.cajas ?? pallet.cajas_folio))}</td>
            <td>${temperatura(pallet.posicion?.temperatura)}</td>
            <td>${escapeHtml(ESTADOS_PALLET[pallet.estado_carga] || statusText(pallet.estado_carga))}</td>
            <td>${pallet.posicion ? `${formatDate(pallet.posicion.registrado_at)}<small>${escapeHtml(pallet.posicion.registrado_por || '')}</small>` : '—'}</td>
        </tr>`).join('') : '<tr><td colspan="8">La carga no tiene pallets.</td></tr>';

    const closingRows = catalog.cierre
        .filter((field) => control.cierre[field.clave] !== null && control.cierre[field.clave] !== undefined && control.cierre[field.clave] !== '')
        .map((field) => ({ etiqueta: field.etiqueta, valor: textoValor(control.cierre[field.clave]) }));
    elements.closing.innerHTML = closingRows.length ? definitionList(closingRows) : '<p class="dcx-muted">Sin datos de cierre.</p>';

    renderPhotos(control.fotos.filter((photo) => !photo.archivada));
    elements.photosPdf.hidden = !control.fotos_pdf;
    if (control.fotos_pdf) {
        elements.photosPdfText.textContent = `Set fotográfico archivado en PDF: ${control.fotos_pdf.cantidad} ${control.fotos_pdf.cantidad === 1 ? 'foto' : 'fotos'} · ${formatBytes(control.fotos_pdf.bytes)}. Las fotos sueltas se borraron del servidor.`;
    }
    const pending = control.fotos_pendientes || [];
    elements.photosPending.hidden = pending.length === 0;
    elements.photosPending.textContent = pending.length
        ? `Pendientes del set fotográfico: ${pending.map((photo) => (photo.requeridas > 1 ? `${photo.nombre} (${photo.tomadas} de ${photo.requeridas})` : photo.nombre)).join(', ')}.${catalog.exige_fotos ? '' : ' El cierre aún no las exige.'}`
        : '';
    elements.print.hidden = true;
    state.tempsOperation = null;
    const canReopen = can('puede_reabrir_control_despacho') && control.estado === 'cerrado';
    elements.reopen.hidden = !canReopen;
    elements.reopenForm.reset();
    elements.reopenError.textContent = '';
    elements.history.hidden = control.reaperturas.length === 0;
    elements.historyList.innerHTML = control.reaperturas.map((item) => `<li><strong>${formatDate(item.reabierto_at)} · ${escapeHtml(item.nombre)}</strong><span>${escapeHtml(item.motivo)}</span></li>`).join('');
}

async function renderPhotos(photos) {
    state.photoUrls.forEach((url) => URL.revokeObjectURL(url));
    state.photoUrls = [];
    if (!photos.length) {
        elements.photos.innerHTML = state.control?.fotos_pdf ? '' : '<p class="dcx-muted">Sin fotos.</p>';
        return;
    }
    const names = Object.fromEntries((state.catalog?.tipos_foto || []).map((type) => [type.clave, type.nombre]));
    elements.photos.innerHTML = photos.map((photo) => `<button type="button" class="dcx-photo" data-url="${escapeHtml(photo.url)}" aria-label="Abrir foto: ${escapeHtml(names[photo.tipo] || photo.tipo)} ${photo.orden}"><img alt="" data-src="${escapeHtml(photo.miniatura_url)}"><strong>${escapeHtml(names[photo.tipo] || photo.tipo)}</strong><span>${formatDate(photo.subida_at)}</span></button>`).join('');
    for (const image of elements.photos.querySelectorAll('img[data-src]')) {
        try {
            const blob = await (await request(image.dataset.src, { accept: 'image/*' })).blob();
            const url = URL.createObjectURL(blob);
            state.photoUrls.push(url);
            image.src = url;
        } catch {
            image.closest('.dcx-photo')?.setAttribute('data-error', 'true');
        }
    }
}

function showPrintRequirements(control) {
    const missing = palletsSinTemperatura(control.pallets);
    const canComplete = can('puede_registrar_control_despacho');
    elements.print.hidden = false;
    elements.printError.textContent = '';
    elements.printText.textContent = canComplete
        ? `${control.faltantes_impresion.join(' ')} Complétala para descargar.${control.estado === 'cerrado' ? ' Con la planilla cerrada solo se completan las que faltan.' : ''}`
        : `${control.faltantes_impresion.join(' ')} Pide a consolidación completarla desde la PDA.`;
    elements.printForm.hidden = !canComplete;
    elements.printTemps.innerHTML = missing.map((pallet) => `
        <label><span>Pos. ${pallet.posicion.posicion} · ${escapeHtml(pallet.numero_folio)}</span>
        <input name="${escapeHtml(pallet.posicion.id)}" inputmode="decimal" maxlength="6" placeholder="°C" autocomplete="off" aria-label="T° de pulpa de ${escapeHtml(pallet.numero_folio)}"></label>`).join('');
    elements.print.scrollIntoView({ behavior: 'smooth', block: 'center' });
    elements.printTemps.querySelector('input')?.focus();
}

async function download() {
    const control = state.control;
    if (!control) return;
    if (control.faltantes_impresion?.length) { showPrintRequirements(control); return; }
    setBusy(true, 'Generando planilla…');
    try {
        const response = await request(`/api/control-despacho/controles/${encodeURIComponent(control.id)}/planilla.xlsx`, { accept: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' });
        const url = URL.createObjectURL(await response.blob());
        const link = document.createElement('a');
        link.href = url;
        link.download = control.archivos?.planilla || `R-24_${control.carga.codigo}.xlsx`;
        document.body.append(link);
        link.click();
        link.remove();
        window.setTimeout(() => URL.revokeObjectURL(url), 1000);
    } catch (error) {
        if (error.status === 422) {
            // Otro equipo dejó la planilla incompleta para imprimir: se recarga y se pide completar.
            try { renderControl((await api(`/api/control-despacho/controles/${encodeURIComponent(control.id)}`)).data); } catch {}
            if (state.control?.faltantes_impresion?.length) showPrintRequirements(state.control); else toast(error.message, true);
        } else {
            toast(error.message, true);
        }
    } finally {
        setBusy(false);
    }
}

function fieldInput(field, value, attributes = '') {
    const original = escapeHtml(value);
    const props = `name="${escapeHtml(field.clave)}" data-original="${original}" ${attributes}`;
    if (field.tipo === 'opcion') {
        const options = (field.opciones || []).map((option) => `<option value="${escapeHtml(option)}"${option === value ? ' selected' : ''}>${escapeHtml(textoValor(option))}</option>`);
        return `<select ${props}><option value="">Sin registrar</option>${options.join('')}</select>`;
    }
    if (field.tipo === 'nota') return `<textarea rows="3" maxlength="1000" ${props}>${original}</textarea>`;
    const type = { fecha: 'date', hora: 'time', entero: 'number' }[field.tipo] || 'text';
    return `<input type="${type}" value="${original}" ${type === 'number' ? 'min="0" max="100000"' : 'maxlength="150"'} ${props}>`;
}

function editFields(fields, values) {
    return `<div class="dcx-edit-grid">${fields.map((field) => `<label><span>${escapeHtml(field.etiqueta)}</span>${fieldInput(field, values[field.clave])}</label>`).join('')}</div>`;
}

elements.edit.addEventListener('click', () => {
    const control = state.control;
    if (!canEdit(control)) return;
    editOperation = null;
    elements.editorError.textContent = '';
    const { encabezado, inspeccion, cierre, posicion_maxima } = state.catalog;
    const grupos = GRUPOS_ENCABEZADO.map(([clave, titulo]) => `<fieldset><legend>${titulo}</legend>${editFields(encabezado.filter((field) => field.grupo === clave), control.encabezado)}</fieldset>`);
    const orientaciones = (state.catalog.orientaciones || []).map((row) => row.clave);
    const palletRows = palletsOrdenados(control.pallets)
        .filter((row) => ['cargado', 'despachado'].includes(row.estado_carga))
        .map((row) => {
            const position = row.posicion || {};
            const folio = escapeHtml(row.numero_folio);
            const number = (name, value, label, limits) => `<input type="number" name="${name}" value="${escapeHtml(value)}" data-original="${escapeHtml(value)}" aria-label="${label} de ${folio}" ${limits}>`;
            return `<tr data-assignment="${escapeHtml(row.asignacion_id)}"><th scope="row">${folio}</th>
                <td>${number('posicion', position.posicion, 'Posición', `min="1" max="${posicion_maxima}"`)}</td>
                <td>${fieldInput({ clave: 'codigo_pe', tipo: 'opcion', opciones: orientaciones }, position.codigo_pe, `aria-label="P/E de ${folio}"`)}</td>
                <td>${number('cajas', position.cajas ?? row.cajas_folio, 'Cajas', 'min="0" max="9999"')}</td>
                <td>${number('temperatura', position.temperatura, 'Temperatura', 'min="-10" max="40" step="0.1"')}</td>
                <td><input name="compartir_posicion" type="checkbox" aria-label="Compartir posición del folio ${folio}"></td></tr>`;
        });
    elements.editorFields.innerHTML = `
        <details data-section="encabezado" open><summary>Encabezado</summary>${grupos.join('')}</details>
        <details data-section="inspeccion"><summary>Inspección visual</summary>${editFields(inspeccion.map((field) => ({ ...field, tipo: 'opcion', opciones: ['si', 'no', 'na'] })), control.inspeccion)}</details>
        <details><summary>Pallets cargados o despachados (${palletRows.length})</summary>${palletRows.length
        ? `<div class="dcx-table-wrap"><table class="dcx-table"><thead><tr><th>Folio</th><th>Posición</th><th>P/E</th><th>Cajas</th><th>T° pulpa</th><th>Compartir posición</th></tr></thead><tbody>${palletRows.join('')}</tbody></table></div>`
        : '<p>No hay pallets cargados o despachados para posicionar.</p>'}</details>
        <details data-section="cierre"><summary>Datos de cierre</summary>${editFields(cierre, control.cierre)}</details>`;
    elements.editor.showModal();
});

elements.cancelEdit.addEventListener('click', () => elements.editor.close());
elements.editorForm.addEventListener('input', () => { editOperation = null; });
elements.editorForm.addEventListener('submit', async (event) => {
    event.preventDefault();
    const control = state.control;
    const button = event.submitter;
    if (!canEdit(control) || button.disabled) return;
    const changed = (container) => Object.fromEntries([...container.querySelectorAll('[data-original]')]
        .filter((input) => input.value !== input.dataset.original)
        .map((input) => [input.name, input.value === '' ? null : input.value]));
    const changes = Object.fromEntries([...elements.editorFields.querySelectorAll('[data-section]')]
        .map((section) => [section.dataset.section, changed(section)]));
    const tipo = 'tipo_camion' in changes.encabezado ? changes.encabezado.tipo_camion : control.encabezado.tipo_camion;
    for (const question of state.catalog.inspeccion) {
        if (tipo && question.aplica && question.aplica !== tipo && !control.inspeccion[question.clave]
            && !(question.clave in changes.inspeccion)) changes.inspeccion[question.clave] = 'na';
    }
    const positions = [];
    elements.editorError.textContent = '';
    for (const row of elements.editorFields.querySelectorAll('[data-assignment]')) {
        if (!Object.keys(changed(row)).length) continue;
        const input = row.querySelector('[name="posicion"]');
        if (!input.value) {
            row.closest('details').open = true;
            elements.editorError.textContent = 'Indica la posición de cada pallet que editaste.';
            input.focus();
            return;
        }
        const values = Object.fromEntries([...row.querySelectorAll('[data-original]')].map((field) => [field.name, field.value || null]));
        positions.push({ asignacion_id: row.dataset.assignment, ...values, compartir_posicion: row.querySelector('[name="compartir_posicion"]').checked });
    }
    const sections = Object.fromEntries(Object.entries(changes).filter(([, section]) => Object.keys(section).length));
    if (positions.length) sections.posiciones = positions;
    if (!Object.keys(sections).length) { elements.editorError.textContent = 'No hay cambios que guardar.'; return; }
    editOperation ||= uuid();
    button.disabled = elements.cancelEdit.disabled = true;
    elements.editorFields.inert = true;
    try {
        const result = await api(controlPath(control.id), { method: 'PUT', body: JSON.stringify({ operacion_id: editOperation, version: control.version, ...sections }) });
        elements.editor.close();
        renderControl(result.data);
        toast('Planilla guardada.');
        void loadList();
    } catch (error) {
        elements.editorError.textContent = error.status === 409
            ? 'Otro equipo cambió la planilla. Abre nuevamente la planilla desde la lista para revisar la versión vigente.'
            : error.message;
        if (error.status === 409 || error.status === 422) editOperation = null;
    } finally {
        button.disabled = elements.cancelEdit.disabled = false;
        elements.editorFields.inert = false;
    }
});
elements.editor.addEventListener('cancel', (event) => { if (elements.cancelEdit.disabled) event.preventDefault(); });

elements.photoForm.addEventListener('change', () => { photoBatch = null; elements.photoError.textContent = ''; });
elements.photoForm.addEventListener('submit', async (event) => {
    event.preventDefault();
    const control = state.control;
    const button = event.submitter;
    if (!canEdit(control) || button.disabled) return;
    const tipo = elements.photoType.value;
    const files = [...elements.photoForm.elements.archivos.files];
    const maximo = state.catalog.tipos_foto.find((item) => item.clave === tipo)?.maximo;
    if (!maximo || !files.length) return;
    elements.photoError.textContent = '';
    if (files.some((file) => file.size > 8 * 1024 * 1024 || file.size === 0)) {
        elements.photoError.textContent = 'Cada foto debe pesar hasta 8 MiB y contener una imagen.';
        return;
    }
    if (!photoBatch && files.length + control.fotos.filter((photo) => photo.tipo === tipo).length > maximo) {
        elements.photoError.textContent = `Esta categoría admite hasta ${maximo} fotos. Selecciona menos archivos.`;
        return;
    }
    photoBatch ||= { tipo, entries: files.map((file) => ({ file, id: uuid() })), done: 0 };
    const batch = photoBatch;
    button.disabled = true;
    elements.close.disabled = true;
    elements.photoType.disabled = elements.photoForm.elements.archivos.disabled = true;
    try {
        while (batch.done < batch.entries.length) {
            const { file, id } = batch.entries[batch.done];
            const body = new FormData();
            body.set('archivo', file);
            body.set('tipo', batch.tipo);
            body.set('operacion_id', id);
            setBusy(true, `Subiendo foto ${batch.done + 1} de ${batch.entries.length}…`);
            await api(`${controlPath(control.id)}/fotos`, { method: 'POST', body });
            batch.done++;
        }
        const detail = await api(controlPath(control.id));
        if (state.control?.id === control.id) {
            photoBatch = null;
            elements.photoForm.reset();
            renderControl(detail.data);
            toast('Fotos guardadas.');
        }
    } catch (error) {
        elements.photoError.textContent = `${batch.done} de ${batch.entries.length} fotos guardadas. ${error.message}`;
    } finally {
        button.disabled = false;
        elements.photoType.disabled = elements.photoForm.elements.archivos.disabled = false;
        elements.close.disabled = state.control?.faltantes_cierre.length > 0;
        setBusy(false);
    }
});

elements.close.addEventListener('click', async () => {
    const control = state.control;
    if (!canEdit(control) || elements.close.disabled || !window.confirm('¿Cerrar esta planilla R-24?')) return;
    closeOperation ||= uuid();
    elements.close.disabled = true;
    setBusy(true, 'Cerrando planilla…');
    try {
        const result = await api(`${controlPath(control.id)}/cerrar`, {
            method: 'POST', body: JSON.stringify({ operacion_id: closeOperation, version: control.version }),
        });
        renderControl(result.data);
        toast('Planilla cerrada.');
        void loadList();
    } catch (error) {
        toast(error.message, true);
        if (error.status === 409 || error.status === 422) {
            closeOperation = null;
            try { renderControl((await api(controlPath(control.id))).data); } catch {}
        }
    } finally {
        elements.close.disabled = state.control.faltantes_cierre.length > 0;
        setBusy(false);
    }
});

elements.printForm.addEventListener('submit', async (event) => {
    event.preventDefault();
    const control = state.control;
    elements.printError.textContent = '';
    const temperaturas = [];
    for (const input of elements.printTemps.querySelectorAll('input')) {
        const text = input.value.trim().replace(',', '.');
        if (text === '') continue;
        const value = Number(text);
        if (!Number.isFinite(value) || value < -10 || value > 40) { elements.printError.textContent = 'La T° de pulpa va de -10 a 40 °C.'; input.focus(); return; }
        temperaturas.push({ posicion_id: input.name, temperatura: Math.round(value * 10) / 10 });
    }
    if (!temperaturas.length) { elements.printError.textContent = 'Ingresa las temperaturas que faltan.'; return; }
    state.tempsOperation ||= uuid();
    setBusy(true, 'Guardando temperaturas…');
    try {
        const result = await api(`/api/control-despacho/controles/${encodeURIComponent(control.id)}/temperaturas`, {
            method: 'POST', body: JSON.stringify({ operacion_id: state.tempsOperation, temperaturas }),
        });
        renderControl(result.data);
        setBusy(false);
        if (result.data.faltantes_impresion.length) showPrintRequirements(result.data);
        else { toast('Temperaturas guardadas.'); await download(); }
    } catch (error) {
        elements.printError.textContent = error.message;
        if (error.status === 409 || error.status === 422) state.tempsOperation = null;
    } finally {
        setBusy(false);
    }
});

elements.filters.addEventListener('submit', (event) => { event.preventDefault(); void loadList(1); });
elements.prev.addEventListener('click', () => void loadList(state.page - 1));
elements.next.addEventListener('click', () => void loadList(state.page + 1));
elements.rows.addEventListener('click', (event) => { const row = event.target.closest('tr[data-id]'); if (row) void openControl(row.dataset.id); });
elements.rows.addEventListener('keydown', (event) => { const row = event.target.closest('tr[data-id]'); if (row && (event.key === 'Enter' || event.key === ' ')) { event.preventDefault(); void openControl(row.dataset.id); } });
elements.download.addEventListener('click', () => void download());
elements.photosPdfButton.addEventListener('click', async () => {
    const control = state.control;
    if (!control?.fotos_pdf) return;
    setBusy(true, 'Abriendo PDF de fotos…');
    try {
        const url = URL.createObjectURL(await (await request(control.fotos_pdf.url, { accept: 'application/pdf' })).blob());
        state.photoUrls.push(url);
        window.open(url, '_blank', 'noopener');
    } catch (error) {
        toast(error.message, true);
    } finally {
        setBusy(false);
    }
});
elements.photos.addEventListener('click', async (event) => {
    const button = event.target.closest('.dcx-photo');
    if (!button) return;
    try {
        const url = URL.createObjectURL(await (await request(button.dataset.url, { accept: 'image/*' })).blob());
        state.photoUrls.push(url);
        window.open(url, '_blank', 'noopener');
    } catch (error) {
        toast(error.message, true);
    }
});
elements.reopenForm.addEventListener('submit', async (event) => {
    event.preventDefault();
    const control = state.control;
    const motivo = String(new FormData(elements.reopenForm).get('motivo') || '').trim();
    elements.reopenError.textContent = '';
    if (motivo.length < 10) { elements.reopenError.textContent = 'Explica el motivo (mínimo 10 caracteres).'; return; }
    state.reopenOperation ||= uuid();
    setBusy(true, 'Reabriendo planilla…');
    try {
        const result = await api(`/api/control-despacho/controles/${encodeURIComponent(control.id)}/reabrir`, {
            method: 'POST', body: JSON.stringify({ operacion_id: state.reopenOperation, version: control.version, motivo }),
        });
        renderControl(result.data);
        toast('Planilla reabierta: ya se puede editar.');
        void loadList();
    } catch (error) {
        elements.reopenError.textContent = error.message;
        if (error.status === 409 || error.status === 422) state.reopenOperation = null;
    } finally {
        setBusy(false);
    }
});
elements.login.addEventListener('submit', async (event) => {
    event.preventDefault();
    const credentials = Object.fromEntries(new FormData(elements.login));
    elements.loginError.textContent = '';
    setBusy(true, 'Validando acceso…');
    try {
        const payload = await api('/api/acceso-oficina', { method: 'POST', body: JSON.stringify(credentials) });
        persist(payload);
        if (!can('puede_consultar_control_despacho')) { showNoAccess(); return; }
        void start();
    } catch (error) {
        elements.loginError.textContent = error.message;
    } finally {
        setBusy(false);
    }
});
elements.logout?.addEventListener('click', async () => { try { await api('/api/acceso-oficina', { method: 'DELETE' }); } catch {} clearSession(); });

async function start() {
    showApp();
    try {
        state.catalog = (await api('/api/control-despacho/catalogo')).data;
    } catch (error) {
        toast(error.message, true);
        return;
    }
    await loadList(1);
    const initial = new URLSearchParams(window.location.search).get('control');
    if (initial) void openControl(initial);
}

/** Sin el módulo, la página lo dice; la sesión de FoliOS sigue abierta para las demás oficinas. */
function showNoAccess() {
    showApp();
    elements.filters.hidden = true;
    elements.detail.classList.add('is-hidden');
    elements.count.textContent = '';
    elements.rows.innerHTML = '<tr><td colspan="7">Tu perfil no tiene el módulo Control de despacho (R-24). Pide a administración que lo agregue.</td></tr>';
}

async function boot() {
    if (!state.token) { clearSession(); return; }
    if (!can('puede_consultar_control_despacho')) {
        // La identidad guardada puede ser anterior al módulo: se pide la vigente al servidor.
        try {
            const payload = await api('/api/acceso-oficina');
            state.identity = payload.usuario;
            localStorage.setItem(keys.identity, JSON.stringify(payload.usuario));
        } catch (error) {
            if (error.status === 401) return;
        }
    }
    if (can('puede_consultar_control_despacho')) void start();
    else showNoAccess();
}

void boot();

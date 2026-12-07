import { byId, escapeHtml as e, message, officeSession } from './shared/packed-fruit-office-session.js';
import { createReceptionActions } from './shared/recepcion-embalada-actions.js';
import { createReceptionCaptureCatalog } from './shared/reception-capture-catalog.js';
function uuid() {
    const bytes = crypto.getRandomValues(new Uint8Array(16)); bytes[6] = (bytes[6] & 15) | 64; bytes[8] = (bytes[8] & 63) | 128;
    const hex = [...bytes].map((v) => v.toString(16).padStart(2, '0')).join('');
    return `${hex.slice(0,8)}-${hex.slice(8,12)}-${hex.slice(12,16)}-${hex.slice(16,20)}-${hex.slice(20)}`;
}
const root = '/api/recepciones-fruta-embalada';
const form = byId('receptionForm');
const filter = byId('filterForm');
let options = null, captureGeneration = 0, catalogLoading = false;
let draft = null, pallets = [], pending = null, page = 1, lastPage = 1, busy = false, dirty = false;
let inventory = null;
const session = officeSession('puede_consultar_recepciones_fruta_embalada', async (isCurrent) => {
    const o = await session.request(`${root}/opciones`);
    if (!isCurrent()) return;
    options = o;
    for (const target of [filter, form]) {
        fillSelect(target.elements.cliente_id, options.clientes, target === filter ? 'Todos' : 'Seleccionar cliente');
        fillSelect(target.elements.planta_origen_id, options.plantas_origen, target === filter ? 'Todas' : 'Seleccionar planta');
    }
    fillSelect(form.elements.validador_id, options.validadores.map((v) => ({ ...v, nombre: v.name })), 'Seleccionar validador');
    fillSelect(form.elements.condicion_sag_id, options.condiciones_sag, 'Sin condición SAG');
    showConfiguration();
    byId('seasonLabel').textContent = options.temporada ? `Temporada: ${options.temporada.nombre}` : 'Sin temporada activa';
    byId('newReception').disabled = !options.temporada || !session.can('puede_gestionar_recepciones_fruta_embalada');
    await Promise.all([loadList(), loadCaptureCatalog()]);
}, () => {
    options = draft = pending = inventory = null; pallets = []; dirty = false; captureGeneration++; catalogLoading = false;
    captureCatalog.reset();
    byId('receptionEditor').classList.add('is-hidden'); byId('receptionList').replaceChildren(); form.reset();
});
const captureCatalog = createReceptionCaptureCatalog((...args) => session.request(...args));
const actions = createReceptionActions((...args) => session.request(...args), uuid);
function showConfiguration() {
    const missing = [];
    if (!options.temporada) missing.push('No hay una temporada activa.');
    if (!options.clientes.length) missing.push('No hay clientes activos vinculados al catálogo de esta temporada. Revisa los maestros de temporada.');
    if (!options.plantas_origen.length) missing.push('No hay plantas de origen activas. Regístralas en Plantas y umbrales de prefrío.');
    if (!options.validadores.length) missing.push('No hay validadores activos con acceso a recepción de fruta embalada.');
    byId('configurationMessage').textContent = missing.join(' ');
    byId('receptionConfiguration').classList.toggle('is-hidden', !missing.length);
}
async function loadCaptureCatalog() {
    const started = ++captureGeneration;
    const client = form.elements.cliente_id.value;
    catalogLoading = !!client; captureCatalog.reset(); refreshLocks();
    if (!client) { renderPallets(); return; }
    message('Cargando CSG del cliente…');
    try {
        if (!await captureCatalog.loadClient(client) || started !== captureGeneration) return;
        await Promise.all([...new Set(pallets.map((p) => p.origen_validacion_id).filter(Boolean))].map((id) => captureCatalog.loadOrigin(id)));
        if (started === captureGeneration) message(captureCatalog.origins().length ? '' : 'Este cliente no tiene CSG activos en los maestros de temporada.', !captureCatalog.origins().length);
    } catch (error) { if (started === captureGeneration) message(`No se pudo cargar el catálogo del cliente. ${error.message} Pulsa Actualizar para reintentar.`, true); }
    finally { if (started === captureGeneration) { catalogLoading = false; renderPallets(); } }
}
async function loadPalletArticles(pallet) {
    const started = captureGeneration;
    catalogLoading = true; renderPallets(); message('Cargando productos del CSG…');
    try {
        await captureCatalog.loadOrigin(pallet.origen_validacion_id);
        if (started === captureGeneration) message('');
    } catch (error) { if (started === captureGeneration) message(`No se pudieron cargar los productos. ${error.message} Vuelve a seleccionar el CSG para reintentar.`, true); }
    finally { if (started === captureGeneration) { catalogLoading = false; renderPallets(); } }
}
async function loadInventory() {
    inventory = null;
    renderInventory();
    if (!draft || !draft.pallets.length) return;
    const id = draft.id;
    try { const response = await actions.load(id); if (draft?.id !== id) return; inventory = response.data; renderInventory(); }
    catch (error) { if (draft?.id === id) message(error.message, true); }
}
function renderInventory() {
    byId('receptionState').textContent = draft?.estado === 'aceptada' ? 'Recepción aceptada: sus folios ya están en el inventario.' : draft?.estado === 'anulada' ? 'Recepción anulada.' : 'Borrador: todavía no crea folios ni inventario. Guarda los cambios antes de aceptar.';
    byId('receptionInventory').innerHTML = (inventory?.folios ?? []).map((f) => `<p>${e(f.numero_folio)}${f.folio_interno ? ` · Folio interno (origen ${e(f.folio_origen)})` : ''} · ${e(f.estado_operacional)}${f.etiqueta_pendiente ? ' · <strong>Etiqueta pendiente (obligatoria)</strong>' : ''}${f.version_etiqueta ? ` <button type="button" class="secondary-button" data-print-external="${e(f.folio_id)}">Imprimir etiqueta</button>` : ''}</p>`).join('')
        + (inventory?.advertencias ?? []).map((a) => `<p class="rfe-warning">${e(a.mensaje)}</p>`).join('')
        + (inventory?.incidencias ?? []).map((a) => `<p class="rfe-warning">Incidencia de prefrío: ${e(a.temperatura_pulpa)} °C; umbral ${e(a.umbral_prefrio)} °C.</p>`).join('');
    refreshLocks();
}
async function inventoryAction(action) {
    if (!draft || busy || pending || dirty) return;
    const id = draft.id;
    let reason = '';
    if (action === 'accept' && !window.confirm('¿Aceptar esta recepción e ingresar todos sus pallets al inventario?')) return;
    if (action === 'annul') { reason = window.prompt('Motivo de anulación (mínimo 5 caracteres):')?.trim() ?? ''; if (reason.length < 5) return; }
    busy = true; refreshLocks();
    try {
        inventory = (action === 'accept' ? await actions.accept(id, inventory.revision.version) : await actions.annul(id, reason)).data;
        openDraft((await session.request(`${root}/${id}`)).data);
        message(action === 'accept' ? 'Recepción aceptada.' : 'Recepción anulada.'); await loadList();
    } catch (error) { message(error.message, true); }
    finally { busy = false; refreshLocks(); }
}
byId('acceptReception').onclick = () => void inventoryAction('accept');
byId('annulReception').onclick = () => void inventoryAction('annul');
let pendingLabel = null;
async function openPdf(path, init = {}) {
    const blob = await session.request(path, { ...init, pdf: true });
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a'); link.href = url; link.download = path.includes('etiquetas') ? 'etiquetas-externas.pdf' : 'rrfe-01.pdf'; link.click();
    setTimeout(() => URL.revokeObjectURL(url), 60000);
}
byId('blankRrfe').onclick = () => void openPdf(`${root}/rrfe-01/blanco`).catch((error) => message(error.message, true));
byId('rrfeReception').onclick = async () => {
    if (!draft || busy) return; busy = true; refreshLocks();
    try { await openPdf(`${root}/${draft.id}/rrfe-01`, { method: 'POST' }); message('RRFE-01 descargado.'); }
    catch (error) { message(error.message, true); } finally { busy = false; refreshLocks(); }
};
byId('receptionInventory').onclick = async (event) => {
    const id = event.target.closest('[data-print-external]')?.dataset.printExternal;
    const f = inventory?.folios.find((folio) => folio.folio_id === id);
    if (!f || busy || !draft) return;
    const copies = Number(byId('externalLabelCopies').value);
    if (!Number.isInteger(copies) || copies < 1 || copies > 10) { message('Las copias deben estar entre 1 y 10.', true); return; }
    if (f.etiqueta?.envases_sin_kilos?.length && !window.confirm(`Faltan kilos por caja en: ${f.etiqueta.envases_sin_kilos.map((p) => p.nombre).join(', ')}. Los kilos se imprimirán como —. ¿Continuar?`)) return;
    let motivo = null;
    if (f.etiqueta_impresa) { motivo = window.prompt('Motivo de reimpresión (mínimo 5 caracteres):')?.trim(); if (!motivo || motivo.length < 5) return; }
    const selection = { temporada_id: draft.temporada_id, tipo: 'planta', copias: copies, motivo_reimpresion: motivo, folios: [{ id, version: f.version_etiqueta }] };
    const signature = JSON.stringify(selection);
    if (pendingLabel?.signature !== signature) pendingLabel = { signature, payload: { ...selection, operacion_id: uuid() } };
    busy = true; refreshLocks();
    try { await openPdf(`${root}/${draft.id}/etiquetas`, { method: 'POST', body: JSON.stringify(pendingLabel.payload) }); pendingLabel = null; await loadInventory(); message('Etiquetas descargadas y registradas en el historial.'); }
    catch (error) { message(error.message, true); } finally { busy = false; refreshLocks(); }
};
function fillSelect(control, rows, placeholder) {
    const value = control.value;
    control.innerHTML = `<option value="">${e(placeholder)}</option>${rows.map((r) => `<option value="${e(r.id)}">${e(r.nombre)}</option>`).join('')}`;
    control.value = value;
}
const optionHtml = (rows, value, placeholder = 'Seleccionar') => `<option value="">${e(placeholder)}</option>${rows.map(([id, label]) => `<option value="${e(id)}"${String(id) === String(value) ? ' selected' : ''}>${e(label)}</option>`).join('')}`;
const values = (rows, key) => [...new Set(rows.map((r) => r[key]))].sort().map((v) => [v, v]);
const localDateTime = (iso) => { if (!iso) return ''; const date = new Date(iso); return new Date(date.getTime() - date.getTimezoneOffset() * 60000).toISOString().slice(0, 16); };
function origins() {
    return captureCatalog.client() === form.elements.cliente_id.value ? captureCatalog.origins() : [];
}
function field(label, key, type, value, extra = '') { return `<label><span>${e(label)}</span><input data-field="${key}" type="${type}" value="${e(value)}" ${extra}></label>`; }
function select(label, key, rows, value, placeholder) { return `<label><span>${e(label)}</span><select data-field="${key}">${optionHtml(rows, value, placeholder)}</select></label>`; }
function renderPallets() {
    const availableOrigins = origins();
    byId('palletList').innerHTML = pallets.map((p, i) => {
        const available = captureCatalog.articles(p.origen_validacion_id);
        const species = available.filter((a) => !p.especie || a.especie === p.especie);
        const varieties = species.filter((a) => !p.variedad || a.variedad === p.variedad);
        const packages = varieties.filter((a) => !p.embalaje || a.envase === p.embalaje);
        const matching = packages.filter((a) => !p.calibre || a.calibre === p.calibre);
        if (editable()) p.articulo_validacion_id = p.especie && p.variedad && p.embalaje && p.calibre
            ? matching.find((a) => a.id === p.articulo_validacion_id)?.id ?? matching[0]?.id ?? '' : '';
        const originOptions = availableOrigins.map((o) => [o.id, `${o.csg} · ${o.predio ?? ''} · ${o.marca}`]);
        if (!editable() && p.origen_validacion_id && !originOptions.some(([id]) => id === p.origen_validacion_id)) originOptions.push([p.origen_validacion_id, p.csg]);
        const choices = (rows, key, value) => {
            const result = values(rows, key);
            if (!editable() && value && !result.some(([id]) => id === value)) result.push([value, value]);
            return result;
        };
        const productPlaceholder = catalogLoading ? 'Cargando productos…' : !p.origen_validacion_id ? 'Selecciona primero el CSG' : 'Seleccionar';
        return `<fieldset class="rfe-pallet" data-row="${i}"${editable() && !pending ? '' : ' disabled'}><legend>Pallet ${i + 1}</legend><div class="rfe-grid">
        ${field('Folio de origen *', 'folio_origen', 'text', p.folio_origen, 'required maxlength="50"')}
        ${select('CSG *', 'origen_validacion_id', originOptions, p.origen_validacion_id, availableOrigins.length ? 'Seleccionar CSG' : 'Sin CSG habilitados para este cliente')}
        ${select('Especie *', 'especie', choices(available, 'especie', p.especie), p.especie, productPlaceholder)}
        ${select('Variedad *', 'variedad', choices(species, 'variedad', p.variedad), p.variedad, productPlaceholder)}
        ${select('Embalaje *', 'embalaje', choices(varieties, 'envase', p.embalaje), p.embalaje, productPlaceholder)}
        ${select('Calibre *', 'calibre', choices(packages, 'calibre', p.calibre), p.calibre, productPlaceholder)}
        ${field('Cajas *', 'cantidad_cajas', 'number', p.cantidad_cajas, 'required min="1" max="100000" step="1"')}
        ${select('Tipo de bulto', 'tipo_bulto', [['pallet', 'Pallet'], ['saldo', 'Saldo']], p.tipo_bulto)}
        ${field('Fecha de proceso de origen *', 'fecha_proceso_origen', 'date', p.fecha_proceso_origen, 'required')}
        ${field('T° de pulpa (°C) *', 'temperatura_pulpa_c', 'number', p.temperatura_pulpa_c, 'required min="-50" max="80" step="0.01"')}
        ${field('CSP', 'csp', 'text', p.csp, 'maxlength="50"')}
        ${select('Condición SAG', 'sag', [['heredar', 'Aplicar condición del encabezado'], ['sin', 'Sin condición SAG'], ...options.condiciones_sag.map((s) => [s.id, s.nombre])], p.condicion_sag_personalizada ? p.condicion_sag_id ?? 'sin' : 'heredar')}
        </div>${editable() && captureCatalog.loaded(p.origen_validacion_id) && !available.length ? '<p class="rfe-warning">Este CSG no tiene productos habilitados. Revisa sus variedades y los envases del cliente en los maestros de temporada.</p>' : ''}${(!draft || draft.estado === 'borrador') && p.folio_repetido ? '<p class="rfe-warning" data-folio-warning>Se asignará folio interno al aceptar</p>' : ''}<button class="secondary-button" type="button" data-remove="${i}">Quitar pallet</button></fieldset>`;
    }).join('');
    byId('totals').textContent = `${pallets.length} bultos · ${pallets.reduce((sum, p) => sum + Number(p.cantidad_cajas || 0), 0)} cajas`;
    refreshLocks();
}
function editable() { return session.can('puede_gestionar_recepciones_fruta_embalada') && (!draft || draft.editable); }
function refreshLocks() {
    const locked = !editable() || busy || !!pending;
    byId('rrfeReception').classList.toggle('is-hidden', draft?.estado !== 'aceptada' || !session.can('puede_gestionar_recepciones_fruta_embalada'));
    byId('rrfeReception').disabled = busy || draft?.temporada_id !== options?.temporada?.id;
    byId('blankRrfe').disabled = busy;
    byId('externalLabelCopies').disabled = busy;
    byId('receptionInventory').querySelectorAll('button').forEach((button) => { button.disabled = busy || draft?.estado !== 'aceptada' || draft?.temporada_id !== options?.temporada?.id || !session.can('puede_gestionar_recepciones_fruta_embalada'); });
    byId('acceptReception').classList.toggle('is-hidden', !draft || draft.estado !== 'borrador' || !session.can('puede_gestionar_recepciones_fruta_embalada'));
    byId('acceptReception').disabled = busy || catalogLoading || !!pending || dirty || !inventory?.revision || !draft?.editable;
    byId('annulReception').classList.toggle('is-hidden', draft?.estado !== 'aceptada' || !session.can('puede_anular_recepciones_fruta_embalada'));
    byId('annulReception').disabled = busy || !!pending || draft?.temporada_id !== options?.temporada?.id;
    byId('headerFields').disabled = locked; byId('addPallet').disabled = locked || catalogLoading || !form.elements.cliente_id.value;
    byId('saveReception').disabled = locked || catalogLoading; byId('newReception').disabled = busy || !!pending || !options?.temporada || !session.can('puede_gestionar_recepciones_fruta_embalada');
    byId('retrySave').classList.toggle('is-hidden', !pending || busy);
    byId('reloadButton').disabled = busy || !!pending;
    byId('palletList').querySelectorAll('fieldset').forEach((f) => { f.disabled = locked || catalogLoading; });
}
async function loadList() {
    const params = new URLSearchParams([...new FormData(filter)].filter(([, value]) => value)); params.set('page', page);
    const data = await session.request(`${root}?${params}`);
    lastPage = data.last_page;
    byId('receptionList').innerHTML = data.data.map((r) => `<tr><td>${e(new Date(r.recepcion_at).toLocaleString('es-CL'))}</td><td>${e(r.cliente?.nombre)}</td><td>${e(r.planta_origen?.nombre)}</td><td>${e(r.numero_guia)}</td><td>${e(r.estado)}</td><td>${r.pallets_count}</td><td><button class="secondary-button" data-open="${e(r.id)}">Ver detalle</button></td></tr>`).join('') || '<tr><td colspan="7">No hay recepciones para estos filtros.</td></tr>';
    byId('pageLabel').textContent = `Página ${data.current_page} de ${lastPage}`;
    byId('previousPage').disabled = page <= 1; byId('nextPage').disabled = page >= lastPage;
}
function canLeave() { return !pending && !busy && (!dirty || window.confirm('Hay cambios sin guardar. ¿Descartarlos?')); }
function openDraft(data = null) {
    draft = data; pallets = data?.pallets.map((p) => ({ ...p })) ?? []; form.reset(); dirty = false;
    for (const key of Object.keys(data ?? {})) if (form.elements[key]?.tagName) form.elements[key].value = String(data[key] ?? '');
    form.elements.recepcion_at.value = localDateTime(data?.recepcion_at ?? new Date().toISOString());
    form.elements.salida_at.value = localDateTime(data?.salida_at);
    if (!data) form.elements.turno.value = 'A';
    byId('editorTitle').textContent = data ? `Guía ${data.numero_guia} · ${data.estado}` : 'Nueva recepción';
    byId('receptionEditor').classList.remove('is-hidden'); byId('guideWarning').classList.add('is-hidden');
    renderPallets(); void loadCaptureCatalog(); void loadInventory(); byId('receptionEditor').scrollIntoView({ behavior: 'smooth' });
}
async function checkGuide() {
    const fields = Object.fromEntries(['cliente_id', 'planta_origen_id', 'numero_guia'].map((key) => [key, form.elements[key].value]));
    if (Object.values(fields).some((v) => !v)) return { duplicada: false };
    if (draft) fields.excluir_id = draft.id;
    const data = await session.request(`${root}/revisar-guia?${new URLSearchParams(fields)}`);
    byId('guideWarning').textContent = data.mensaje ?? ''; byId('guideWarning').classList.toggle('is-hidden', !data.duplicada);
    return data;
}
form.addEventListener('input', () => { dirty = true; refreshLocks(); });
form.addEventListener('change', (event) => {
    if (event.target === form.elements.cliente_id) { for (const p of pallets) { p.origen_validacion_id = ''; p.articulo_validacion_id = ''; p.especie = p.variedad = p.embalaje = p.calibre = ''; } void loadCaptureCatalog(); }
    if (['cliente_id', 'planta_origen_id', 'numero_guia'].includes(event.target.name)) void checkGuide().catch((error) => message(error.message, true));
});
byId('palletList').addEventListener('input', (event) => {
    const control = event.target; const i = Number(control.closest('[data-row]')?.dataset.row); if (!control.dataset.field || !pallets[i]) return;
    const key = control.dataset.field; const p = pallets[i];
    if (key === 'sag') { p.condicion_sag_personalizada = control.value !== 'heredar'; p.condicion_sag_id = ['sin', 'heredar'].includes(control.value) ? null : control.value; }
    else p[key] = control.value;
    if (['origen_validacion_id', 'especie', 'variedad', 'embalaje', 'calibre'].includes(key)) {
        const order = ['origen_validacion_id', 'especie', 'variedad', 'embalaje', 'calibre'];
        for (const next of order.slice(order.indexOf(key) + 1)) p[next] = ''; p.articulo_validacion_id = ''; renderPallets();
        if (key === 'origen_validacion_id' && p[key]) void loadPalletArticles(p);
    }
    dirty = true;
});
byId('palletList').addEventListener('focusout', async (event) => {
    if (event.target.dataset.field !== 'folio_origen') return;
    const i = Number(event.target.closest('[data-row]').dataset.row); const p = pallets[i]; const value = p.folio_origen.trim().toUpperCase(); if (!value) return;
    try { const data = await session.request(`${root}/revisar-folio?${new URLSearchParams({ folio_origen: value })}`); if (p !== pallets[i]) return; p.folio_origen = value; p.folio_repetido = data.repetido || pallets.some((other) => other !== p && other.folio_origen.trim().toUpperCase() === value); if (p.folio_repetido) message('Se asignará folio interno al aceptar'); const fieldset = byId('palletList').querySelector(`[data-row="${i}"]`); fieldset?.querySelector('[data-folio-warning]')?.remove(); if (p.folio_repetido && fieldset) { const note = document.createElement('p'); note.className = 'rfe-warning'; note.dataset.folioWarning = ''; note.textContent = 'Se asignará folio interno al aceptar'; fieldset.append(note); } }
    catch (error) { message(error.message, true); }
});
byId('palletList').addEventListener('click', (event) => { const control = event.target.closest('[data-remove]'); if (!control) return; pallets.splice(Number(control.dataset.remove), 1); dirty = true; renderPallets(); });
byId('addPallet').onclick = () => { pallets.push({ folio_origen: '', tipo_bulto: 'pallet', origen_validacion_id: '', articulo_validacion_id: '', especie: '', variedad: '', embalaje: '', calibre: '', csp: '', cantidad_cajas: '', fecha_proceso_origen: new Date().toLocaleDateString('en-CA'), temperatura_pulpa_c: '', condicion_sag_personalizada: false, condicion_sag_id: null }); dirty = true; renderPallets(); };
async function submitPending() {
    busy = true; refreshLocks(); message('Guardando…');
    try {
        const result = await session.request(`${root}${pending.id ? `/${pending.id}` : ''}`, { method: pending.id ? 'PUT' : 'POST', body: JSON.stringify(pending.payload) });
        pending = null; openDraft(result.data); message('Borrador guardado.'); await loadList();
    } catch (error) {
        // Una respuesta HTTP rechaza el intento; un corte de red puede ocurrir tras el commit.
        if (error.status >= 400 && error.status < 500) pending = null;
        message(error.status === 409 ? `${error.message} Vuelve a abrir el detalle para recuperar la versión actual.` : error.message, true);
    } finally { busy = false; refreshLocks(); }
}
form.addEventListener('submit', async (event) => {
    event.preventDefault(); if (busy || pending || !editable()) return;
    busy = true; refreshLocks();
    try {
        const review = await checkGuide();
        if (review.duplicada && !window.confirm(`${review.mensaje}\n¿Guardar de todas formas?`)) return;
        const payload = Object.fromEntries(new FormData(form));
        // El fieldset se bloqueó durante el aviso; toma la cabecera directamente de sus controles.
        for (const control of byId('headerFields').querySelectorAll('[name]')) payload[control.name] = control.value || null;
        payload.temporada_id = draft?.temporada_id ?? options.temporada.id;
        payload.validador_id = Number(payload.validador_id); payload.llega_con_prefrio = payload.llega_con_prefrio === 'true';
        payload.recepcion_at = new Date(payload.recepcion_at).toISOString(); payload.salida_at = payload.salida_at ? new Date(payload.salida_at).toISOString() : null;
        payload.operacion_id = uuid(); payload.confirmar_guia_duplicada = review.duplicada;
        if (draft) payload.version_conocida = draft.version;
        payload.pallets = pallets.map((p) => {
            if (!p.articulo_validacion_id) throw new Error('Completa CSG, especie, variedad, embalaje y calibre de cada pallet.');
            return { ...(p.id ? { id: p.id } : {}), folio_origen: p.folio_origen, tipo_bulto: p.tipo_bulto, articulo_validacion_id: p.articulo_validacion_id, origen_validacion_id: p.origen_validacion_id, csp: p.csp || null, cantidad_cajas: Number(p.cantidad_cajas), fecha_proceso_origen: p.fecha_proceso_origen, temperatura_pulpa_c: p.temperatura_pulpa_c === '' ? null : Number(p.temperatura_pulpa_c), condicion_sag_personalizada: p.condicion_sag_personalizada, condicion_sag_id: p.condicion_sag_id || null };
        });
        pending = { id: draft?.id, payload }; await submitPending();
    } catch (error) { message(error.message, true); } finally { busy = false; refreshLocks(); }
});
byId('retrySave').onclick = () => pending && void submitPending();
byId('newReception').onclick = () => { if (canLeave()) openDraft(); };
byId('receptionList').onclick = async (event) => { const id = event.target.closest('[data-open]')?.dataset.open; if (!id || !canLeave()) return; try { openDraft((await session.request(`${root}/${id}`)).data); } catch (error) { message(error.message, true); } };
filter.onsubmit = (event) => { event.preventDefault(); page = 1; void loadList().catch((error) => message(error.message, true)); };
byId('previousPage').onclick = () => { if (page > 1) { page--; void loadList().catch((error) => message(error.message, true)); } };
byId('nextPage').onclick = () => { if (page < lastPage) { page++; void loadList().catch((error) => message(error.message, true)); } };
window.addEventListener('beforeunload', (event) => { if (dirty || pending) { event.preventDefault(); event.returnValue = ''; } });
session.start();

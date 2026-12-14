import { createUuid } from './uuid.js';
import { waitIntegrationOperation } from './integration-operation.js';

const labels = {
    solo_folios: 'Solo en FoliOS', solo_planta: 'Solo en planta',
    diferencia: 'Con diferencias', revisar: 'Por revisar', coincide: 'Coincide',
};
const pageSize = 25;
const number = new Intl.NumberFormat('es-CL');
const datetime = new Intl.DateTimeFormat('es-CL', {
    dateStyle: 'short', timeStyle: 'medium', timeZone: 'America/Santiago',
});
const format = (value) => value == null ? 'Sin dato' : number.format(value);
const signed = (value) => (value > 0 ? '+' : '') + format(value);
const readable = (text) => text?.replaceAll('_', ' ') || '—';
const normalized = (value) => value.trim().toLocaleUpperCase('es-CL');
const endpoint = '/api/existencias/consolidacion-pt';
const action = { retirar: 'Retirar de existencia', ajustar_cajas: 'Ajustar cajas', pendiente_validacion: 'Dejar en validación' };
const time = (value) => datetime.format(new Date(value));
const scopeLabel = ({ nombre, cliente, bodega, temporada_origen }) =>
    `${nombre && nombre !== cliente ? nombre + ' · ' : ''}${cliente} · Origen PT ${bodega} · Temporada ${temporada_origen}`;

// La ausencia en un lado aporta cero al total. Un folio sin cantidad deja el total incompleto.
function difference(row) {
    const local = row.en_folios ? row.local : 0;
    const plant = row.en_planta ? row.planta : 0;
    return local == null || plant == null ? null : local - plant;
}

function totals(rows, present, quantity) {
    const side = rows.filter((row) => row[present]);
    const incomplete = side.some((row) => row[quantity] == null);
    return { count: side.length, boxes: incomplete ? null : side.reduce((n, row) => n + row[quantity], 0) };
}

function csvCell(value) {
    if (typeof value === 'number') return String(value);
    const text = String(value ?? '').replace(/[\u0000-\u001f]/g, ' ');
    // Excel interpreta signos como fórmulas y redondea identificadores de más de 15 dígitos.
    const prefix = /^\s*[=+@-]|^\s*\d+(?:e[+-]?\d+)?\s*$/i.test(text) ? "'" : '';
    return `"${prefix}${text.replaceAll('"', '""')}"`;
}

function exportView(cut, rows) {
    const lines = [['Folio', 'Resultado', 'Cliente FoliOS', 'Cliente planta', 'Estado FoliOS', 'Ubicación', 'Carga',
        'Tipo FoliOS', 'Tipo planta', 'Cajas FoliOS', 'Cajas planta', 'FoliOS menos planta', 'Observaciones', 'Acción disponible',
        'Temporada', 'Cliente de planta', 'Bodega', 'Temporada planta', 'Filtros planta', 'Lectura planta', 'Corte FoliOS', 'ID lectura', 'Folios locales del cliente sin antecedente en el alcance']];
    for (const row of rows) {
        lines.push([row.numero, labels[row.estado], row.cliente, row.cliente_planta, row.estado_local, row.ubicacion, row.carga,
            row.tipo_local, row.tipo_planta, row.en_folios ? (row.local ?? 'Sin dato') : null, row.en_planta ? (row.planta ?? 'Sin dato') : null,
            difference(row), row.observaciones.join(' · '), action[row.accion], cut.temporada, cut.cliente, cut.bodega,
            cut.temporada_origen, cut.filtros.join(' · '), cut.leida_at, cut.corte_at, cut.lectura_id, cut.excluidos]);
    }
    downloadCsv(lines, 'Cruce-PT', cut);
}

function downloadCsv(lines, title, cut) {
    const csv = lines.map((line) => line.map(csvCell).join(';')).join('\r\n');
    const url = URL.createObjectURL(new Blob(['\uFEFF', csv], { type: 'text/csv;charset=utf-8' }));
    const link = document.createElement('a');
    link.href = url;
    link.download = `${title}-${cut.corte_at.slice(0, 10)}.csv`;
    link.click();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
}

export function mountPtReconciliation({ cards, api, escapeHtml: esc, toast, token, valid }) {
    const panel = document.createElement('section');
    panel.className = 'panel pt-cross';
    panel.setAttribute('aria-labelledby', 'ptCrossTitle');
    panel.innerHTML = `
        <header class="pt-cross__bar">
            <div><p class="eyebrow">ADMINISTRACIÓN · PRODUCTO TERMINADO</p>
                <h2 id="ptCrossTitle">Consolidación de frigorífico con planta</h2>
                <p>Compara pallets y saldos de la temporada activa. La ausencia de un folio por sí sola no acredita una salida.</p></div>
            <div class="pt-cross__actions">
                <button type="button" class="secondary-button" data-history>Historial</button>
                <button type="button" class="secondary-button" data-check>Usar última lectura</button>
                <button type="button" class="primary-button" data-read>Leer planta ahora</button>
            </div>
        </header>
        <div data-log hidden></div>
        <p data-message role="status"></p>
        <div class="inventory-filters" data-scopes hidden>
            <label>Cliente de frigorífico<select data-scope></select></label>
            <button type="button" class="secondary-button" data-compare disabled>Comparar existencia</button>
        </div>
        <div data-view hidden>
            <p data-cut></p>
            <details data-unknown hidden>
                <summary>Ver folios locales sin antecedente en este alcance</summary>
                <p>Estos folios quedan fuera de los totales y de los ajustes. Verifica su origen antes de regularizarlos.</p>
                <button type="button" class="secondary-button" data-unverified>Descargar lista completa</button>
                <div class="pt-cross__scroll" data-unknown-table></div>
            </details>
            <div class="inventory-filters">
                <label>Resultado<select data-state><option value="">Todos los resultados</option>
                    <option value="pending">Todo salvo coincidencias</option>
                    ${Object.entries(labels).map(([value, label]) => `<option value="${value}">${label}</option>`).join('')}
                </select></label>
                <label>Buscar<input data-search type="search" placeholder="Folio, ubicación o carga"></label>
                <button type="button" data-export class="secondary-button">Descargar CSV filtrado</button>
            </div>
            <div class="pt-cross__stats" data-stats aria-live="polite"></div>
            <div class="pt-cross__bar">
                <span data-count></span>
                <div class="pt-cross__actions">
                    <button type="button" class="primary-button" data-review disabled>Revisar selección</button>
                    <button type="button" class="secondary-button" data-prev>Anterior</button>
                    <button type="button" class="secondary-button" data-next>Siguiente</button>
                </div>
            </div>
            <div class="pt-cross__scroll" role="region" aria-label="Cruce por folio" tabindex="0">
                <table aria-label="Detalle de existencias en cajas">
                    <thead><tr><th>Folio y cliente</th><th>Resultado</th><th>Ubicación y carga</th>
                        <th class="qty">FoliOS</th><th class="qty">Planta</th><th class="qty">Diferencia</th><th>Observaciones</th><th>Ajuste</th>
                    </tr></thead><tbody data-results></tbody>
                </table>
            </div>
            <div class="pt-cross__links">Revisar en
                <a href="/oficina/frigorifico/despacho/cargas" target="_blank" rel="noopener">Despacho atrasado</a>
                <a href="/oficina/validacion/repaletizajes" target="_blank" rel="noopener">Repaletizajes</a>
                <a href="/oficina/administracion/atributos-pt" target="_blank" rel="noopener">Atributos PT</a>
                <a href="/oficina/validacion/pendientes" target="_blank" rel="noopener">Pendientes de validación</a>
            </div>
        </div>
        <dialog aria-label="Confirmar ajustes de existencia">
            <form data-form>
                <h2>Revisar ajustes en FoliOS</h2>
                <p data-preview></p>
                <div class="pt-cross__scroll">
                    <table aria-label="Cambios seleccionados"><thead><tr><th>Folio</th><th>Acción</th><th>Antes</th><th>Después</th></tr></thead>
                        <tbody data-picked></tbody>
                    </table>
                </div>
                <p data-notice></p>
                <label>Motivo y respaldo del ajuste
                    <textarea data-reason rows="3" required minlength="10" maxlength="500" placeholder="Indica qué verificaste y la referencia del documento."></textarea>
                </label>
                <label><input data-confirm type="checkbox" required> Verifiqué el cliente, la temporada y las cantidades.<span data-physical> Verifiqué cada salida física.</span>
                    Confirmo los cambios indicados. Esto no registra despachos ni repaletizajes.</label>
                <p data-error role="alert"></p>
                <div class="pt-cross__actions">
                    <button type="button" class="secondary-button" data-cancel>Volver</button>
                    <button type="submit" class="primary-button" data-apply>Aplicar ajustes</button>
                </div>
            </form>
        </dialog>`;
    cards.after(panel);
    const find = (key) => panel.querySelector(`[data-${key}]`);
    const current = () => panel.isConnected && valid();
    const message = find('message');
    const view = find('view');
    let cut;
    let filtered = [];
    let page = 0;

    const scopes = find('scopes');
    const scope = find('scope');
    const log = find('log');
    let logRequest = 0;
    const dialog = panel.querySelector('dialog');
    const selected = new Set();
    let source;
    let operation;

    function clearCut() {
        selected.clear();
        view.hidden = true;
        cut = null;
        filtered = [];
    }

    function failure(error, target = message) {
        if (!current()) return;
        target.textContent = error.message || 'No fue posible completar la consulta.';
        if ([401, 403].includes(error.status)) {
            toast(target.textContent, true);
            panel.remove();
        }
    }

    async function read(refresh) {
        if (!current() || find('read').disabled) return;
        find('read').disabled = find('check').disabled = true;
        scopes.hidden = true;
        clearCut();
        message.textContent = refresh ? 'Solicitando lectura completa de planta…' : 'Consultando última lectura…';
        try {
            if (refresh) {
                const response = await api('/api/validacion/pendientes-origen/leer', { method: 'POST', headers: { Prefer: 'respond-async' } });
                if (response.operacion) await waitIntegrationOperation(response, {
                    headers: { Accept: 'application/json', Authorization: `Bearer ${token}` },
                    valid: current, onProgress: (op) => { message.textContent = op.fase; },
                });
                if (!current()) return;
            }
            source = await api(`${endpoint}/alcances`, { cache: 'no-store' });
            if (!current()) return;
            if (!source.alcances.length) {
                message.textContent = 'La lectura no contiene clientes de frigorífico con origen y temporada identificados.';
                return;
            }
            message.textContent = [`Lectura de planta ${time(source.leida_at)} · Hora de Chile`,
                `Temporada FoliOS ${source.temporada}`, ...source.filtros].join(' · ');
            scope.innerHTML = '<option value="">Selecciona el cliente y la temporada</option>'
                + source.alcances.map((s, i) => `<option value="${i}">${esc(scopeLabel(s))}</option>`).join('');
            find('compare').disabled = true;
            scopes.hidden = false;
        } catch (error) {
            failure(error);
        } finally {
            find('read').disabled = find('check').disabled = false;
        }
    }

    function context() {
        const { cliente, bodega, temporada_origen } = source.alcances[scope.value];
        return { cliente, bodega, temporada_origen, lectura_id: source.lectura_id };
    }

    async function compare() {
        if (!current() || !scope.value || scope.disabled) return;
        find('read').disabled = find('check').disabled = find('compare').disabled = scope.disabled = true;
        clearCut();
        message.textContent = 'Comparando existencias…';
        try {
            const criteria = context();
            const data = await api(`${endpoint}?${new URLSearchParams(criteria)}`, { cache: 'no-store' });
            if (!current()) return;
            if (data.lectura_id !== criteria.lectura_id) throw new Error('La lectura cambió. Actualiza los datos de planta.');
            cut = { ...data, ...criteria };
            message.textContent = [`Planta ${time(cut.leida_at)} · FoliOS ${time(cut.corte_at)} · Hora de Chile`,
                `Temporada FoliOS ${cut.temporada}`, ...cut.filtros].join(' · ');
            find('cut').textContent = `Folios locales de este cliente sin antecedente en el alcance · ${format(cut.excluidos)}. Los totales corresponden a los filtros del cruce.`;
            showUnverified();
            find('state').value = find('search').value = '';
            filter();
            view.hidden = false;
        } catch (error) {
            failure(error);
        } finally {
            find('read').disabled = find('check').disabled = find('compare').disabled = scope.disabled = false;
        }
    }

    function filter() {
        if (!cut) return;
        const query = normalized(find('search').value);
        const state = find('state').value;
        filtered = cut.filas.filter((r) => (state === 'pending' ? r.estado !== 'coincide' : !state || state === r.estado)
            && (!query || normalized([r.numero, r.ubicacion, r.carga, r.cliente, r.cliente_planta].join(' ')).includes(query)));
        page = 0;
        const local = totals(filtered, 'en_folios', 'local');
        const plant = totals(filtered, 'en_planta', 'planta');
        const summary = ({ count, boxes }) => `${format(count)} folios · ${boxes == null ? 'Cajas sin completar' : format(boxes) + ' cajas'}`;
        find('stats').innerHTML = `<div>FoliOS<strong>${summary(local)}</strong></div><div>Planta<strong>${summary(plant)}</strong></div>
            <div>FoliOS − planta<strong>${signed(local.count - plant.count)} folios · ${local.boxes == null || plant.boxes == null
                ? 'Cajas sin completar' : signed(local.boxes - plant.boxes) + ' cajas'}</strong></div>`;
        find('export').disabled = filtered.length === 0;
        renderPage();
    }

    function showUnverified() {
        const rows = cut.sin_antecedente || [];
        const details = find('unknown');
        details.hidden = !rows.length;
        details.open = false;
        find('unknown-table').replaceChildren();
        if (!rows.length) return;
        const columns = ['Folio', 'Cliente', 'Ubicación', 'Tipo', 'Estado', 'Cajas'];
        const cells = (r) => [r.numero, r.cliente, r.ubicacion, r.tipo, readable(r.estado), r.cajas ?? 'Sin dato'];
        find('unknown-table').innerHTML = (rows.length > 50 ? '<p>Primeros 50 folios. La descarga incluye la lista completa.</p>' : '')
            + '<table><thead><tr>' + columns.map((c) => '<th>' + c + '</th>').join('') + '</tr></thead><tbody>'
            + rows.slice(0, 50).map((r) => '<tr>' + cells(r).map((v) => '<td>' + esc(v) + '</td>').join('') + '</tr>').join('')
            + '</tbody></table>';
        find('unverified').onclick = () => {
            if (current() && cut) downloadCsv([columns, ...rows.map(cells)], 'PT-sin-antecedente', cut);
        };
    }

    function renderPage() {
        const offset = page * pageSize;
        find('prev').disabled = page === 0;
        find('next').disabled = offset + pageSize >= filtered.length;
        find('count').textContent = filtered.length
            ? `${format(offset + 1)}–${format(Math.min(offset + pageSize, filtered.length))} de ${format(filtered.length)} · Cajas por folio`
            : 'Sin resultados para estos filtros.';
        const amount = (present, boxes, type) => present ? `${format(boxes)}<small>${esc(readable(type))}</small>` : '—';
        view.querySelector('[data-results]').innerHTML = filtered.slice(offset, offset + pageSize).map((r, i) => `
            <tr><td><strong>${esc(r.numero)}</strong><small>${esc([...new Set([r.cliente, r.cliente_planta].filter(Boolean))].join(' · '))}</small></td>
                <td><strong>${esc(labels[r.estado])}</strong><small>${esc(readable(r.estado_local))}</small></td>
                <td>${esc(r.ubicacion || '—')}<small>${esc(r.carga)}</small></td>
                <td class="qty">${amount(r.en_folios, r.local, r.tipo_local)}</td>
                <td class="qty">${amount(r.en_planta, r.planta, r.tipo_planta)}</td>
                <td class="qty">${signed(difference(r))}</td>
                <td>${esc(r.observaciones.join(' · ') || '—')}</td>
                <td>${r.firma && action[r.accion] ? `<label><input type="checkbox" data-index="${offset + i}" aria-label="${esc(action[r.accion])} · ${esc(r.numero)}"
                    ${selected.has(r) ? 'checked' : ''}> ${esc(action[r.accion])}</label>` : '—'}</td>
            </tr>`).join('');
        updateSelection();
    }

    function updateSelection() {
        find('review').disabled = !selected.size;
        const hidden = [...selected].filter((r) => !filtered.includes(r)).length;
        find('review').textContent = `Revisar selección (${selected.size})` + (hidden ? ` · ${hidden} fuera del filtro` : '');
    }

    find('results').addEventListener('change', ({ target }) => {
        if (!target.matches('[data-index]')) return;
        const row = filtered[target.dataset.index];
        if (target.checked && selected.size >= 50) {
            target.checked = false;
            toast('Revisa hasta 50 folios por operación.', true);
            return;
        }
        if (target.checked) selected.add(row);
        else selected.delete(row);
        updateSelection();
    });
    function review() {
        if (!current() || !cut || !selected.size) return;
        const rows = [...selected];
        const before = (row) => row.accion === 'pendiente_validacion' ? 0 : row.local;
        const after = (row) => row.accion === 'ajustar_cajas' ? row.planta : 0;
        const sum = (fn) => format(rows.reduce((n, row) => n + fn(row), 0));
        find('form').reset();
        operation = null;
        find('error').textContent = '';
        find('preview').textContent = `${scopeLabel(source.alcances[scope.value])} · Planta ${time(cut.leida_at)} · ${rows.length} folios seleccionados en total · ${sum(before)} → ${sum(after)} cajas en FoliOS.`;
        const retired = rows.some((r) => r.accion === 'retirar');
        find('physical').hidden = !retired;
        find('notice').textContent = [
            retired && 'Los retiros dejan el folio inactivo y conservan su historial.',
            rows.some((r) => r.accion === 'pendiente_validacion') && 'Los pendientes requieren validación física. No crean stock, ubicación ni aprobación de prefrío.',
        ].filter(Boolean).join(' ');
        find('picked').innerHTML = rows.map((r) => `<tr><td>${esc(r.numero)}<small>${esc(r.observaciones.join(' · '))}</small></td>
            <td>${esc(action[r.accion])}<small>Planta · ${r.en_planta ? format(r.planta) + ' cajas · ' + esc(r.tipo_planta) : 'Ausente'}</small></td>
            <td>${format(before(r))} ${esc(r.tipo_local || '')}</td>
            <td>${format(after(r))} ${r.accion === 'ajustar_cajas' ? esc(r.tipo_planta) : ''}</td></tr>`).join('');
        dialog.showModal();
    }

    async function apply(event) {
        event.preventDefault();
        if (!current() || !cut || !selected.size || find('apply').disabled || !find('confirm').checked) return;
        const motivo = find('reason').value.trim();
        if (motivo.length < 10) {
            find('error').textContent = 'Detalla el motivo en al menos 10 caracteres.';
            return;
        }
        find('apply').disabled = find('cancel').disabled = find('reason').disabled = true;
        find('error').textContent = 'Guardando ajustes…';
        try {
            // Repetir el mismo envío tras una pérdida de conexión conserva su UUID.
            if (operation?.motivo !== motivo) operation = { motivo, operacion_id: createUuid() };
            const payload = { ...context(), ...operation, confirmado: true, salida_verificada: [...selected].some((r) => r.accion === 'retirar'), seleccion: [...selected].map(({ numero, firma }) => ({ numero, firma })) };
            const result = await api(`${endpoint}/aplicar`, { method: 'POST', body: JSON.stringify(payload) });
            if (!current()) return;
            dialog.close();
            toast(result.message || 'Cambios registrados.');
            if (!log.hidden) void historyPage(1);
            await compare();
        } catch (error) {
            if (error.status === 409) {
                dialog.close();
                clearCut();
                failure(error);
            } else {
                failure(error, find('error'));
            }
        } finally {
            find('apply').disabled = find('cancel').disabled = find('reason').disabled = false;
        }
    }

    async function historyPage(index) {
        if (!current()) return;
        const request = ++logRequest;
        log.hidden = false;
        log.textContent = 'Consultando historial…';
        find('history').textContent = 'Ocultar historial';
        try {
            const { data, current_page: p, last_page: last } = await api(`${endpoint}/historial?page=${index}`, { cache: 'no-store' });
            if (!current() || request !== logRequest) return;
            if (!data.length) {
                log.textContent = 'Aún no hay ajustes registrados.';
                return;
            }
            log.innerHTML = `<div class="pt-cross__bar"><strong>Historial de ajustes · Página ${format(p)} de ${format(last)}</strong>
                    <div class="pt-cross__actions">
                        <button class="secondary-button" data-back type="button" ${p <= 1 ? 'disabled' : ''}>Anterior</button>
                        <button class="secondary-button" data-forward type="button" ${p >= last ? 'disabled' : ''}>Siguiente</button>
                    </div></div>
                <div class="pt-cross__scroll" role="region" tabindex="0" aria-label="Historial de ajustes">
                    <table aria-label="Ajustes en frigorífico">
                        <thead><tr><th>Fecha y usuario</th><th>Folio y origen</th><th>Acción</th><th>Antes</th><th>Después</th><th>Planta</th><th>Motivo y operación</th></tr></thead>
                        <tbody>${data.map((r) => `<tr><td>${time(r.created_at)}<small>${esc(r.usuario)}</small></td>
                            <td><strong>${esc(r.numero)}</strong><small>${esc(scopeLabel(r))}</small></td>
                            <td>${esc(action[r.accion] || r.accion)}<small>Lectura ${time(r.leida_at)}</small></td><td>${format(r.antes)}</td><td>${format(r.despues)}</td>
                            <td>${r.planta == null ? '—' : format(r.planta)}</td><td>${esc(r.motivo)}<small>${esc(r.operacion_id)}</small></td></tr>`).join('')}</tbody>
                    </table></div>`;
            find('back').onclick = () => historyPage(p - 1);
            find('forward').onclick = () => historyPage(p + 1);
        } catch (error) {
            if (request === logRequest) failure(error, log);
        }
    }

    find('history').onclick = () => {
        if (log.hidden) return historyPage(1);
        log.hidden = true;
        find('history').textContent = 'Historial';
    };
    find('read').onclick = () => read(true);
    find('check').onclick = () => read(false);
    scope.onchange = () => {
        clearCut();
        find('compare').disabled = !scope.value;
    };
    find('compare').onclick = compare;
    find('state').onchange = filter;
    find('search').oninput = filter;
    find('prev').onclick = () => { page--; renderPage(); };
    find('next').onclick = () => { page++; renderPage(); };
    find('export').onclick = () => { if (current() && cut) exportView(cut, filtered); };
    find('review').onclick = review;
    find('cancel').onclick = () => dialog.close();
    dialog.oncancel = (event) => { if (find('apply').disabled) event.preventDefault(); };
    find('form').onsubmit = apply;
    return panel;
}

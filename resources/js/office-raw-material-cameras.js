import { byId, escapeHtml as esc, message, officeSession } from './shared/packed-fruit-office-session.js';
import { createUuid } from './shared/uuid.js';

// Plano de estiba de cámaras MP: lotes en columnas de bins, bandas que se cargan desde el fondo hacia el frente.
const PALETA = ['#2f6f8f', '#9a5b2e', '#5b7d34', '#7a4f8f', '#a33f4f', '#3f7f74', '#8a7a2a', '#4f5f9a'];
const colores = new Map();
let camaras = [];
let actual = null;
let version = 0;
let intento = null;

const notify = (texto, error = false) => message(texto, error, 'mpPlanNotice');
const color = (clienteId) => {
    if (!colores.has(clienteId)) colores.set(clienteId, PALETA[colores.size % PALETA.length]);
    return colores.get(clienteId);
};

const session = officeSession('puede_ver_plano_camaras_mp', () => cargar(), reiniciar, { messageId: 'mpPlanNotice' });
const puedeUbicar = () => session.can('puede_ubicar_lotes_camara_mp');

function reiniciar() {
    version += 1;
    actual = null;
    byId('mpPlanGrid').innerHTML = '';
    byId('mpPlanLots').innerHTML = '';
}

async function cargar() {
    const respuesta = await session.request('/api/materia-prima/camaras');
    camaras = respuesta.data;
    const select = byId('mpPlanCamera');
    const elegida = select.value || camaras.find((c) => c.configurado)?.id || camaras[0]?.id || '';
    select.innerHTML = camaras.map((c) => `<option value="${esc(c.id)}">${esc(c.codigo)} · ${esc(c.nombre)}${c.lotes_sin_ubicar ? ` (${c.lotes_sin_ubicar} sin ubicar)` : ''}</option>`).join('');
    select.value = elegida;
    if (elegida) await cargarPlano(elegida);
    else notify('No hay cámaras activas de materia prima.');
}

async function cargarPlano(id) {
    const v = ++version;
    const respuesta = await session.request(`/api/materia-prima/camaras/${id}/plano`);
    if (v !== version) return;
    pintar(respuesta.data);
}

function pintar(plano) {
    actual = plano;
    const altura = plano.camara.altura_maxima_bins;
    byId('mpPlanHeight').textContent = plano.configurado ? `Altura máxima ${altura} bins · el frente está a la derecha` : '';
    if (!plano.configurado) {
        byId('mpPlanGrid').innerHTML = '<p class="mp-plan__empty">Esta cámara no tiene plano. Configura sus bandas, posiciones y altura máxima en bins en Administración de cámaras.</p>';
    } else {
        byId('mpPlanGrid').innerHTML = plano.bandas.map((banda) => `<div class="mp-plan__band">
            <span class="mp-plan__band-name">B${String(banda.numero).padStart(2, '0')}</span>
            ${banda.columnas.map((col) => `<div class="mp-plan__column" data-mp-column="${esc(col.etiqueta)}" data-frente="${col.frente}" title="${esc(col.etiqueta)}">
                <div class="mp-plan__stack" style="--altura:${altura}">${col.pila.map((p) => `<span class="mp-plan__piece" style="--bins:${p.bins};--color:${color(p.cliente.id)}">${esc(p.numero_lote)}</span>`).join('')}</div>
                <small>${esc(col.etiqueta.split('-').pop())} · ${col.ocupados}/${altura}</small>
            </div>`).join('')}
            <span class="mp-plan__front" aria-hidden="true">Frente</span>
        </div>`).join('');
    }
    byId('mpPlanLots').innerHTML = plano.lotes.map((lote) => {
        const estado = lote.sin_ubicar > 0 ? `${lote.sin_ubicar} bins sin ubicar`
            : lote.visible ? 'Visible' : `Tapado por ${lote.tapado_por.join(', ')}`;
        const accion = puedeUbicar() && plano.configurado
            ? `<button type="button" class="secondary-button" data-mp-place="${esc(lote.id)}">${lote.ubicados > 0 && lote.sin_ubicar === 0 ? 'Reubicar' : 'Ubicar'}</button>` : '';
        return `<li class="mp-plan__lot" data-mp-lot="${esc(lote.id)}" style="--color:${color(lote.cliente.id)}">
            <div><strong>${esc(lote.numero_lote)}</strong><span>${esc(lote.cliente.nombre)} · ${lote.saldo} bins</span></div>
            <span class="mp-plan__lot-state" data-estado="${lote.sin_ubicar > 0 ? 'sin-ubicar' : lote.visible ? 'visible' : 'tapado'}">${esc(estado)}</span>${accion}
        </li>`;
    }).join('') || '<li class="mp-plan__empty">No hay lotes con saldo en esta cámara.</li>';
}

async function abrirUbicacion(loteId, banda = null) {
    const lote = actual.lotes.find((l) => l.id === loteId);
    const reubicar = lote.ubicados > 0 && lote.sin_ubicar === 0;
    const dialog = byId('mpPlaceDialog');
    if (!dialog.open) {
        intento = { loteId, reubicar, operacion_id: createUuid(), payload: null };
        dialog.innerHTML = `<form class="mp-plan__form" id="mpPlaceForm"><header><p>${reubicar ? 'REUBICAR' : 'UBICAR'} EN EL PLANO</p>
            <h2 id="mpPlaceTitle">${esc(lote.numero_lote)} · ${esc(lote.cliente.nombre)}</h2></header>
            <label>Banda <select name="banda"><option value="">Sugerencia automática</option>${actual.bandas.map((b) => `<option value="${b.numero}">B${String(b.numero).padStart(2, '0')}</option>`).join('')}</select></label>
            <div id="mpPlaceProposal" aria-live="polite">Calculando…</div>
            <p class="mp-plan__error" id="mpPlaceError" role="alert"></p>
            <footer><button type="button" class="secondary-button" data-mp-close>Cancelar</button><button type="submit" class="primary-button" disabled>Ubicar</button></footer></form>`;
        dialog.showModal();
    }
    const respuesta = await session.request(`/api/materia-prima/lotes/${loteId}/sugerencia-ubicacion${banda ? `?banda=${banda}` : ''}`);
    const sugerencia = respuesta.data;
    const bins = sugerencia.columnas.reduce((t, c) => t + c.bins, 0);
    const etiqueta = (c) => `B${String(c.banda).padStart(2, '0')}-P${String(c.posicion).padStart(2, '0')}`;
    byId('mpPlaceProposal').innerHTML = `<ul class="mp-plan__proposal">${sugerencia.columnas.map((c) => `<li>${etiqueta(c)} · ${c.bins} bins</li>`).join('')}</ul>
        ${sugerencia.completa ? '' : `<p class="mp-plan__warning">No hay espacio para todos los bins: quedan ${sugerencia.sin_ubicar - bins} sin ubicar.</p>`}
        ${sugerencia.tapa.length ? `<p class="mp-plan__warning">${sugerencia.tapa.map((t) => `Tapa ${esc(t.numero_lote)} (${esc(t.cliente)})`).join(' · ')}</p>` : ''}`;
    const enviar = dialog.querySelector('button[type="submit"]');
    enviar.textContent = `Ubicar ${bins} bins`;
    enviar.disabled = bins === 0;
    enviar.dataset.confirmar = 'false';
    const payload = { columnas: sugerencia.columnas.map((c) => ({ posicion_id: c.posicion_id, bins: c.bins })) };
    // Mismo destino, mismo identificador: un reintento o la confirmación de tapado no ubican dos veces.
    if (JSON.stringify(payload) !== JSON.stringify(intento.payload)) intento = { ...intento, operacion_id: createUuid(), payload };
}

byId('mpPlanCamera').addEventListener('change', (event) => { void cargarPlano(event.target.value).catch((e) => notify(e.message, true)); });
byId('mpPlanLots').addEventListener('click', (event) => {
    const boton = event.target.closest('[data-mp-place]');
    if (boton) void abrirUbicacion(boton.dataset.mpPlace).catch((e) => notify(e.message, true));
});
byId('mpPlaceDialog').addEventListener('click', (event) => { if (event.target.closest('[data-mp-close]')) byId('mpPlaceDialog').close(); });
byId('mpPlaceDialog').addEventListener('change', (event) => {
    if (event.target.name === 'banda') void abrirUbicacion(intento.loteId, event.target.value || null).catch((e) => { byId('mpPlaceError').textContent = e.message; });
});
byId('mpPlaceDialog').addEventListener('submit', async (event) => {
    event.preventDefault();
    const boton = event.submitter;
    const confirmar = boton.dataset.confirmar === 'true';
    boton.disabled = true;
    byId('mpPlaceError').textContent = '';
    try {
        const ruta = `/api/materia-prima/lotes/${intento.loteId}/${intento.reubicar ? 'reubicar' : 'ubicar'}`;
        const respuesta = await session.request(ruta, { method: 'POST', body: JSON.stringify({ operacion_id: intento.operacion_id, ...intento.payload, confirmar_tapado: confirmar }) });
        byId('mpPlaceDialog').close();
        pintar(respuesta.data);
        notify('Ubicación registrada en el plano.');
    } catch (error) {
        byId('mpPlaceError').textContent = error.message;
        if (error.status === 409 && /Confirma para continuar/.test(error.message)) {
            boton.textContent = 'Confirmar y tapar';
            boton.dataset.confirmar = 'true';
        }
    } finally {
        boton.disabled = false;
    }
});

session.start();

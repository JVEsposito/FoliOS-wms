import { byId, escapeHtml as esc, message, officeSession } from './shared/packed-fruit-office-session.js';
import { createUuid } from './shared/uuid.js';

// Etiquetas de caja Zebra/Bixolon: una por línea del folio, todos los campos editables (el folio no cambia).
// Ver docs/MODULO_ETIQUETAS_CAJA.md.
const state = { plantillas: [], campos: [], perfiles: [], folio: null, borrador: null, lineas: [], intento: null, version: 0 };
const temporizadores = new Map();

const notify = (texto, error = false) => message(texto, error, 'boxLabelNotice');
const session = officeSession('puede_imprimir_etiquetas_pt', () => cargar(), reiniciar, { messageId: 'boxLabelNotice' });
const gestiona = () => session.can('puede_gestionar_plantillas_etiqueta_caja');
const etiqueta = (clave) => state.campos.find((c) => c.clave === clave)?.etiqueta ?? clave;
const incluidas = () => state.lineas.filter((l) => l.incluir);
const total = () => incluidas().reduce((suma, l) => suma + (Number(l.cantidad) || 0), 0);

function reiniciar() {
    state.version += 1;
    Object.assign(state, { folio: null, borrador: null, lineas: [], intento: null });
    byId('boxLabelLines').innerHTML = '';
    byId('boxLabelActions').hidden = true;
    byId('boxLabelHistoryPanel').hidden = true;
}

async function cargar() {
    const [plantillas, perfiles] = await Promise.all([
        session.request('/api/etiquetas-caja/plantillas'), session.request('/api/etiquetas-caja/perfiles'),
    ]);
    state.plantillas = plantillas.data.filter((p) => p.activo);
    state.campos = plantillas.campos;
    state.perfiles = perfiles.data;
    const plantilla = byId('boxLabelTemplate');
    const elegida = plantilla.value;
    plantilla.innerHTML = state.plantillas.map((p) => `<option value="${esc(p.id)}">${esc(p.nombre)} · ${esc(p.codigo)}</option>`).join('');
    if (elegida && state.plantillas.some((p) => p.id === elegida)) plantilla.value = elegida;
    const perfil = byId('boxLabelProfile');
    perfil.innerHTML = state.perfiles.length
        ? state.perfiles.map((p) => `<option value="${esc(p.id)}">${esc(p.nombre)} · ${esc(p.dpi)} dpi · ${esc(p.ancho_mm)}×${esc(p.alto_mm)} mm</option>`).join('')
        : '<option value="">Sin perfiles de impresora activos</option>';
    byId('boxLabelTemplatesButton').hidden = !gestiona();
    byId('boxLabelSaveField').hidden = !gestiona();
    if (!state.perfiles.length) notify('Configura un perfil de impresora en Administración › Etiquetas de materiales.', true);
    const folio = new URLSearchParams(location.search).get('folio');
    if (folio && !state.folio) {
        byId('boxLabelFolio').value = folio;
        await buscar();
    } else if (state.folio) {
        await abrir(state.folio);
    }
}

async function buscar() {
    const numero = byId('boxLabelFolio').value.trim();
    if (!numero) return;
    notify('Buscando el folio…');
    const respuesta = await session.request(`/api/etiquetas-caja/folios?folio=${encodeURIComponent(numero)}`);
    if (!respuesta.data.length) {
        reiniciar();
        notify(`No hay un folio activo ${numero} en la temporada para etiquetar.`, true);
        return;
    }
    await abrir(respuesta.data[0]);
}

/** Abre el borrador del folio; al cambiar de plantilla conserva lo que el usuario ya corrigió. */
async function abrir(folio, conservar = false) {
    const v = ++state.version;
    const plantillaId = byId('boxLabelTemplate').value;
    if (!plantillaId) return notify('Elige una plantilla.', true);
    const respuesta = await session.request(`/api/etiquetas-caja/folios/${encodeURIComponent(folio.id)}/borrador?plantilla_id=${encodeURIComponent(plantillaId)}`);
    if (v !== state.version) return;
    const anteriores = conservar ? new Map(state.lineas.map((l) => [l.indice, l])) : new Map();
    state.folio = folio;
    state.borrador = respuesta.data;
    state.intento = null;
    state.lineas = respuesta.data.lineas.map((l) => {
        const previa = anteriores.get(l.indice);
        const campos = { ...l.campos };
        if (previa) {
            for (const [clave, valor] of Object.entries(previa.campos)) if (valor !== previa.originales[clave]) campos[clave] = valor;
        }
        return { indice: l.indice, cantidad: previa?.cantidad ?? l.cantidad, incluir: previa?.incluir ?? true, campos, originales: { ...l.campos } };
    });
    byId('boxLabelReasonField').hidden = true;
    byId('boxLabelRefresh').hidden = true;
    notify(`Folio ${respuesta.data.folio.numero_folio}: ${state.lineas.length} ${state.lineas.length === 1 ? 'línea' : 'líneas'} · ${respuesta.data.folio.cantidad_cajas} cajas. Revisa y corrige antes de imprimir.`);
    pintar();
    state.lineas.forEach((l) => previsualizar(l));
    await historial();
}

function pintar() {
    const contenedor = byId('boxLabelLines');
    contenedor.innerHTML = state.lineas.map((l) => {
        const c = l.originales;
        return `<article class="box-label__line" data-box-line="${l.indice}" data-incluida="${l.incluir}">
            <header>
                <h2>Línea ${l.indice + 1} · CSG ${esc(c.csg || '—')} · ${esc(c.calibre || '—')} · ${esc(c.fecha_embalaje || 'sin fecha')}</h2>
                <label><input type="checkbox" data-incluir ${l.incluir ? 'checked' : ''}> Imprimir</label>
                <label>Etiquetas <input type="number" min="1" max="500" step="1" data-cantidad value="${esc(l.cantidad)}"></label>
                <button class="secondary-button" type="button" data-restaurar>Restaurar valores del folio</button>
            </header>
            <div class="box-label__body">
                <div><div class="box-label__preview" data-preview aria-label="Vista previa de la etiqueta"></div>
                    <p class="box-label__preview-note">Vista aproximada. Las barras y el DataMatrix reales los dibuja la impresora.</p></div>
                <div class="box-label__fields">${state.campos.map((campo) => campoHtml(l, campo)).join('')}</div>
            </div>
        </article>`;
    }).join('');
    byId('boxLabelActions').hidden = state.lineas.length === 0;
    actualizarTotal();
}

function campoHtml(linea, campo) {
    const corregido = linea.campos[campo.clave] !== linea.originales[campo.clave];
    const fijo = campo.de_plantilla ? ' <small>(plantilla)</small>' : '';
    return `<label data-campo="${esc(campo.clave)}" data-corregido="${corregido}">${esc(campo.etiqueta)}${fijo}
        <input name="${esc(campo.clave)}" value="${esc(linea.campos[campo.clave])}" maxlength="${campo.clave === 'codigo' ? 40 : 80}" autocomplete="off"></label>`;
}

function actualizarTotal() {
    const cantidadValida = incluidas().every((l) => Number.isInteger(Number(l.cantidad)) && l.cantidad >= 1 && l.cantidad <= 500);
    const boton = byId('boxLabelGenerate');
    const n = total();
    boton.textContent = `Generar ${formatoArchivo().nombre} · ${n} ${n === 1 ? 'etiqueta' : 'etiquetas'}`;
    boton.disabled = n === 0 || n > 1000 || !cantidadValida || !byId('boxLabelProfile').value;
}

const FORMATOS = { nlbl: { nombre: 'NiceLabel', extension: 'nlbl' }, zpl: { nombre: 'ZPL', extension: 'zpl' } };
function formatoArchivo() {
    return FORMATOS[byId('boxLabelFormat').value] ?? FORMATOS.nlbl;
}
function archivo(id, formato) {
    return session.request(`/api/etiquetas-caja/impresiones/${encodeURIComponent(id)}/archivo?formato=${formato}`, { pdf: true });
}

function linea(evento) {
    const nodo = evento.target.closest('[data-box-line]');
    return nodo ? [nodo, state.lineas.find((l) => l.indice === Number(nodo.dataset.boxLine))] : [null, null];
}

byId('boxLabelLines').addEventListener('input', (evento) => {
    const [nodo, l] = linea(evento);
    if (!l) return;
    if (evento.target.matches('[data-cantidad]')) l.cantidad = Number(evento.target.value);
    const campo = evento.target.closest('[data-campo]');
    if (campo) {
        const clave = campo.dataset.campo;
        l.campos[clave] = ['fecha_embalaje', 'hora'].includes(clave) ? evento.target.value : evento.target.value.toUpperCase();
        campo.dataset.corregido = String(l.campos[clave].trim() !== l.originales[clave]);
        clearTimeout(temporizadores.get(l.indice));
        temporizadores.set(l.indice, setTimeout(() => previsualizar(l, nodo), 300));
    }
    actualizarTotal();
});

byId('boxLabelLines').addEventListener('change', (evento) => {
    const [nodo, l] = linea(evento);
    if (!l || !evento.target.matches('[data-incluir]')) return;
    l.incluir = evento.target.checked;
    nodo.dataset.incluida = String(l.incluir);
    actualizarTotal();
});

byId('boxLabelLines').addEventListener('click', (evento) => {
    const [nodo, l] = linea(evento);
    if (!l || !evento.target.matches('[data-restaurar]')) return;
    l.campos = { ...l.originales };
    nodo.querySelector('.box-label__fields').innerHTML = state.campos.map((campo) => campoHtml(l, campo)).join('');
    previsualizar(l, nodo);
});

async function previsualizar(l, nodo = document.querySelector(`[data-box-line="${l.indice}"]`)) {
    const lienzo = nodo?.querySelector('[data-preview]');
    if (!lienzo) return;
    try {
        const { data } = await session.request('/api/etiquetas-caja/vista-previa', {
            method: 'POST', body: JSON.stringify({ diseno: state.borrador?.plantilla?.diseno ?? 'caja_exportacion', campos: l.campos }),
        });
        lienzo.innerHTML = data.elementos.map((e) => elemento(e, data.ancho_mm, data.alto_mm)).join('');
    } catch {
        lienzo.innerHTML = '';
    }
}

function elemento(e, ancho, alto) {
    const caja = `left:${(e.x / ancho) * 100}%;top:${(e.y / alto) * 100}%;width:${((e.w ?? 0) / ancho) * 100}%;height:${((e.h ?? 0) / alto) * 100}%`;
    if (e.tipo === 'texto') {
        const largo = Math.max(1, String(e.valor).length);
        const tamano = Math.min(e.h, e.w / (largo * 0.6)) * (100 / ancho);
        return `<span class="t${e.inverso ? ' inv' : ''}" style="${caja};font-size:${tamano}cqw;text-align:${e.alineacion === 'C' ? 'center' : 'left'}">${esc(e.valor)}</span>`;
    }
    if (e.tipo === 'linea') return `<i class="l" style="${caja}"></i>`;
    if (e.tipo === 'recuadro') return `<i class="r${e.relleno ? ' f' : ''}" style="${caja}"></i>`;
    if (e.tipo === 'code128') return `<i class="bars" style="${caja}" title="Code 128: ${esc(e.valor)}"></i>`;
    if (e.tipo === 'datamatrix') return `<i class="dm" style="${caja}" title="DataMatrix: ${esc(e.valor)}"></i>`;
    return '';
}

byId('boxLabelGenerate').addEventListener('click', async () => {
    if (!state.borrador) return;
    const boton = byId('boxLabelGenerate');
    const cuerpo = {
        folio_id: state.borrador.folio.id, version: state.borrador.version, plantilla_id: state.borrador.plantilla.id,
        perfil_id: byId('boxLabelProfile').value, motivo_reimpresion: byId('boxLabelReason').value.trim() || null,
        guardar_valores_plantilla: gestiona() && byId('boxLabelSaveDefaults').checked,
        etiquetas: incluidas().map((l) => ({
            indice: l.indice, cantidad: Number(l.cantidad),
            campos: Object.fromEntries(Object.entries(l.campos).map(([clave, valor]) => [clave, String(valor).trim()])),
        })),
    };
    // Reintentar lo mismo reutiliza el identificador: el servidor no duplica el historial.
    const clave = JSON.stringify(cuerpo);
    if (state.intento?.clave !== clave) state.intento = { clave, operacion_id: createUuid() };
    boton.disabled = true;
    try {
        const respuesta = await session.request('/api/etiquetas-caja/impresiones', {
            method: 'POST', body: JSON.stringify({ ...cuerpo, operacion_id: state.intento.operacion_id }),
        });
        const formato = byId('boxLabelFormat').value === 'zpl' ? 'zpl' : 'nlbl';
        const nombre = `etiquetas-caja-${state.borrador.folio.numero_folio}.${formato}`;
        descargar(formato === 'zpl' ? respuesta.zpl : await archivo(respuesta.data.id, 'nlbl'), nombre);
        state.intento = null;
        byId('boxLabelReason').value = '';
        byId('boxLabelReasonField').hidden = true;
        byId('boxLabelSaveDefaults').checked = false;
        notify(formato === 'zpl'
            ? `Se generaron ${respuesta.data.total_etiquetas} etiquetas del folio ${state.borrador.folio.numero_folio}. Envía el archivo .zpl a la impresora.`
            : `Se generaron ${respuesta.data.total_etiquetas} etiquetas del folio ${state.borrador.folio.numero_folio}. Abre ${nombre} en NiceLabel: cada línea es un formato con su cantidad en el nombre.`);
        if (cuerpo.guardar_valores_plantilla) await cargar();
        else await historial();
    } catch (error) {
        notify(error.message, true);
        if (error.status === 409 && /cambió/.test(error.message)) byId('boxLabelRefresh').hidden = false;
        if (error.status === 422 && /reimpresión/.test(error.message)) {
            byId('boxLabelReasonField').hidden = false;
            byId('boxLabelReason').focus();
        }
    } finally {
        actualizarTotal();
    }
});

function descargar(contenido, nombre) {
    const url = URL.createObjectURL(contenido instanceof Blob ? contenido : new Blob([contenido], { type: 'text/plain' }));
    const enlace = Object.assign(document.createElement('a'), { href: url, download: nombre });
    document.body.append(enlace);
    enlace.click();
    enlace.remove();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
}

async function historial() {
    if (!state.borrador) return;
    const { data } = await session.request(`/api/etiquetas-caja/impresiones?folio_id=${encodeURIComponent(state.borrador.folio.id)}`);
    byId('boxLabelHistoryPanel').hidden = false;
    byId('boxLabelHistory').innerHTML = data.length ? data.map((i) => {
        const corregidos = [...new Set(i.etiquetas.flatMap((e) => e.corregidos))].map(etiqueta);
        return `<li data-box-print="${esc(i.id)}"><div><strong>${esc(new Date(i.created_at).toLocaleString('es-CL'))} · ${esc(i.total_etiquetas)} etiquetas</strong>
            <span>${esc(i.usuario ?? '')} · ${esc(i.plantilla?.nombre ?? '')} · ${esc(i.perfil?.nombre ?? '')}</span>
            ${corregidos.length ? `<span>Corregido: ${esc(corregidos.join(', '))}</span>` : ''}
            ${i.motivo_reimpresion ? `<span>Reimpresión: ${esc(i.motivo_reimpresion)}</span>` : ''}</div>
            <button class="secondary-button" type="button" data-descargar="${esc(i.id)}" data-formato="nlbl">NiceLabel</button>
            <button class="secondary-button" type="button" data-descargar="${esc(i.id)}" data-formato="zpl">ZPL</button></li>`;
    }).join('') : '<li>Aún no se generan etiquetas de caja para este folio.</li>';
}

byId('boxLabelHistory').addEventListener('click', async (evento) => {
    const boton = evento.target.closest('[data-descargar]');
    if (!boton) return;
    const formato = boton.dataset.formato === 'zpl' ? 'zpl' : 'nlbl';
    try {
        descargar(await archivo(boton.dataset.descargar, formato), `etiquetas-caja-${state.borrador.folio.numero_folio}.${formato}`);
    } catch (error) { notify(error.message, true); }
});

byId('boxLabelSearch').addEventListener('submit', (evento) => {
    evento.preventDefault();
    buscar().catch((error) => notify(error.message, true));
});
byId('boxLabelTemplate').addEventListener('change', () => {
    if (state.folio) abrir(state.folio, true).catch((error) => notify(error.message, true));
});
byId('boxLabelProfile').addEventListener('change', actualizarTotal);
byId('boxLabelFormat').addEventListener('change', actualizarTotal);
byId('boxLabelRefresh').addEventListener('click', () => {
    if (state.folio) abrir(state.folio, true).catch((error) => notify(error.message, true));
});

// Plantillas por exportador: solo los datos fijos (planta, CSE, textos). Administración y supervisión de frío.
const dialogo = byId('boxLabelTemplatesDialog');
byId('boxLabelTemplatesButton').addEventListener('click', () => listaPlantillas());

async function listaPlantillas() {
    const { data } = await session.request('/api/etiquetas-caja/plantillas');
    dialogo.innerHTML = `<div><header><h2>Plantillas de etiqueta de caja</h2></header>
        <ul>${data.map((p) => `<li><span>${esc(p.nombre)} · ${esc(p.codigo)}${p.activo ? '' : ' (inactiva)'}</span>
            <button class="secondary-button" type="button" data-editar="${esc(p.id)}">Editar</button></li>`).join('')}</ul>
        <footer><button class="secondary-button" type="button" data-cerrar>Cerrar</button>
            <button class="primary-button" type="button" data-nueva>Nueva plantilla</button></footer></div>`;
    dialogo.onclick = (evento) => {
        if (evento.target.matches('[data-cerrar]')) dialogo.close();
        if (evento.target.matches('[data-nueva]')) formularioPlantilla(null);
        const id = evento.target.dataset.editar;
        if (id) formularioPlantilla(data.find((p) => p.id === id));
    };
    if (!dialogo.open) dialogo.showModal();
}

function formularioPlantilla(plantilla) {
    const fijos = state.campos.filter((c) => c.de_plantilla);
    dialogo.innerHTML = `<form><header><h2>${plantilla ? 'Editar plantilla' : 'Nueva plantilla'}</h2></header>
        <label>Código <input name="codigo" required maxlength="40" pattern="[A-Za-z0-9_-]+" value="${esc(plantilla?.codigo ?? '')}" placeholder="LA-AGUADA"></label>
        <label>Nombre <input name="nombre" required maxlength="120" value="${esc(plantilla?.nombre ?? '')}" placeholder="La Aguada · caja exportación"></label>
        <label class="box-label__check"><input type="checkbox" name="activo" ${plantilla?.activo === false ? '' : 'checked'}> Activa</label>
        <p class="box-label__fixed">DATOS FIJOS</p>
        <div class="box-label__fields">${fijos.map((c) => `<label>${esc(c.etiqueta)}
            <input name="valor_${esc(c.clave)}" maxlength="80" value="${esc(plantilla?.valores?.[c.clave] ?? '')}"></label>`).join('')}</div>
        <p class="box-label__error" role="alert"></p>
        <footer><button class="secondary-button" type="button" data-volver>Volver</button>
            <button class="primary-button" type="submit">Guardar plantilla</button></footer></form>`;
    const form = dialogo.querySelector('form');
    form.querySelector('[data-volver]').addEventListener('click', () => listaPlantillas());
    form.addEventListener('submit', async (evento) => {
        evento.preventDefault();
        const datos = new FormData(form);
        const cuerpo = {
            codigo: datos.get('codigo').trim(), nombre: datos.get('nombre').trim(), activo: datos.get('activo') === 'on',
            valores: Object.fromEntries(fijos.map((c) => [c.clave, String(datos.get(`valor_${c.clave}`) ?? '').trim()])),
        };
        try {
            await session.request(plantilla ? `/api/etiquetas-caja/plantillas/${encodeURIComponent(plantilla.id)}` : '/api/etiquetas-caja/plantillas', {
                method: plantilla ? 'PUT' : 'POST', body: JSON.stringify(cuerpo),
            });
            await cargar();
            await listaPlantillas();
        } catch (error) { form.querySelector('.box-label__error').textContent = error.message; }
    });
}

session.start();

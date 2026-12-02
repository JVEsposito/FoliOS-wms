import { $, api, escape as esc, message, open, pages, safe, startCommercial, table } from './shared/comex-commercial-ui';

const base = '/api/comex/comercial/itinerarios';
const keys = { token: 'estiba_wms_office_token' };
const state = { gestionar: false, fuente: null, generation: 0, cobertura: [] };
const estados = { sin_lectura: 'Sin lectura', borrador: 'En revisión', publicada: 'Publicada', reemplazada: 'Reemplazada', descartada: 'Descartada', retirada: 'Retirada' };
const recepcionChip = { stacking: 'ok', late: 'atencion', extra_late: 'atencion', por_abrir: 'info', entre: 'info', cerrada: 'critico', zarpo: 'critico', sin_datos: 'info' };
const ventanaNombre = { stacking: 'Stacking', late: 'Late', extra_late: 'Extra late' };
const hoy = () => new Intl.DateTimeFormat('sv-SE', { timeZone: 'America/Santiago' }).format(new Date());
const sumarDias = (fecha, dias) => { const d = new Date(`${fecha}T00:00:00Z`); d.setUTCDate(d.getUTCDate() + dias); return d.toISOString().slice(0, 10); };
const fecha = (valor) => (valor ? valor.slice(0, 10).split('-').reverse().join('-') : '—');
const momento = (valor) => (valor ? `${fecha(valor)} ${valor.slice(11, 16)}` : '—');

startCommercial(async () => {
    const contexto = await api('/api/comex/comercial/contexto');
    state.gestionar = Boolean(contexto.permisos?.gestionar);
    $('ciUpload').hidden = !state.gestionar;
    $('ciManualAcceso').hidden = !state.gestionar;
    const params = new URLSearchParams(location.search);
    const form = $('ciSearch');
    form.elements.desde.value = params.get('desde') || hoy();
    form.elements.hasta.value = params.get('hasta') || sumarDias(form.elements.desde.value, 21);
    await cargarCobertura();
    void avisarServicios();
    if (params.get('destino')) {
        form.elements.destino.value = params.get('destino');
        await buscar();
    }
});

for (const tab of document.querySelectorAll('[data-ci-tab]')) tab.onclick = () => safe(() => mostrar(tab.dataset.ciTab));
async function mostrar(nombre) {
    for (const tab of document.querySelectorAll('[data-ci-tab]')) {
        const activa = tab.dataset.ciTab === nombre;
        tab.setAttribute('aria-selected', String(activa));
        $(tab.getAttribute('aria-controls')).hidden = !activa;
    }
    if (nombre === 'destinos') await cargarCobertura();
    if (nombre === 'fuentes') await cargarFuentes();
    if (nombre === 'servicios') await cargarServicios();
}

// ---------- Buscar ----------
$('ciSearch').onsubmit = (e) => { e.preventDefault(); safe(buscar); };
function destinoElegido(valor) {
    const exacto = state.cobertura.find((d) => `${d.nombre} · ${d.clave}` === valor);
    if (exacto) return exacto.clave;
    const codigo = valor.match(/·\s*([A-Z]{2}[A-Z0-9]{3})\s*$/);
    return codigo ? codigo[1] : valor.trim();
}
async function buscar() {
    const form = $('ciSearch');
    const generation = ++state.generation;
    const params = new URLSearchParams({ destino: destinoElegido(form.elements.destino.value), desde: form.elements.desde.value, hasta: form.elements.hasta.value });
    if (form.elements.puerto.value) params.append('puertos[]', form.elements.puerto.value);
    $('ciSearchStatus').textContent = 'Buscando en los itinerarios publicados…';
    $('ciResumen').replaceChildren(); $('ciResultados').replaceChildren(); $('ciProyeccion').replaceChildren(); $('ciFuentesVigentes').replaceChildren();
    $('ciEnLinea').hidden = true;
    try {
        const { data } = await api(`${base}/salidas?${params}`);
        if (generation !== state.generation) return;
        mostrarResultados(data);
        mostrarEnLinea(data, params);
        const hora = new Intl.DateTimeFormat('es-CL', { dateStyle: 'short', timeStyle: 'short', timeZone: 'America/Santiago' }).format(new Date(data.consultado_at));
        $('ciSearchStatus').textContent = `${data.destino.nombre}${data.destino.unlocode ? ` (${data.destino.unlocode})` : ''} · consulta del ${hora}, hora de Chile.`;
    } catch (error) {
        if (generation === state.generation) $('ciSearchStatus').textContent = error.message;
    }
}
/** Si la base trae pocas salidas a ese destino, se ofrece buscarlas en línea o registrarlas a mano. */
function mostrarEnLinea(data, params) {
    const pocas = data.salidas.length < 3;
    $('ciEnLinea').hidden = !(state.gestionar && pocas);
    if ($('ciEnLinea').hidden) return;
    $('ciEnLinea').innerHTML = `<p>${data.salidas.length ? 'Pocas salidas publicadas' : 'Ninguna fuente publica salidas'} a <strong>${esc(data.destino.nombre)}</strong> en esas fechas.</p>
        <div class="cx-acciones">
            <button type="button" class="primary-button" data-ci-en-linea-destino>Buscar en línea</button>
            <button type="button" class="secondary-button" data-ci-manual data-destino="${esc(data.destino.nombre)}">Registrar a mano</button>
        </div>
        <p class="cx-form__nota">Claude revisa páginas de navieras, terminales, puertos y seguimiento de naves (tarda hasta 2 minutos). Lo que venga de la naviera o del puerto se agrega a la base; lo que venga de páginas de seguimiento queda en Fuentes para revisarlo.</p>
        <div data-ci-resultado role="status"></div>`;
    $('ciEnLinea').querySelector('[data-ci-en-linea-destino]').onclick = (e) => safe(async () => {
        const boton = e.currentTarget; const salida = $('ciEnLinea').querySelector('[data-ci-resultado]');
        boton.disabled = true; boton.textContent = 'Buscando… (hasta 2 min)';
        salida.innerHTML = '';
        try {
            const body = { destino: params.get('destino'), desde: params.get('desde'), hasta: params.get('hasta'), puertos: params.getAll('puertos[]') };
            const r = (await api(`${base}/en-linea/destino`, 'POST', body)).data;
            if (r.publicada) { message(r.mensaje); await cargarCobertura(); await buscar(); return; }
            salida.innerHTML = resultadoEnLinea(r);
        } catch (error) {
            salida.innerHTML = `<p class="cx-resumen__alerta">${esc(error.message)}</p>`;
        } finally { boton.disabled = false; boton.textContent = 'Buscar en línea otra vez'; }
    });
}

/** Qué encontró la búsqueda en línea, qué páginas revisó y qué hacer después. */
function resultadoEnLinea(r) {
    const dominios = [...new Set((r.paginas || []).map((p) => p.dominio))];
    const revisar = r.fuente && !r.publicada ? `<button type="button" class="secondary-button" data-ci-abrir-fuente="${esc(r.fuente.id)}">Revisar y publicar</button>` : '';
    return `<div class="cx-itinerario-resultado" data-publicada="${r.publicada}">
        <p><strong>${esc(r.mensaje)}</strong></p>
        ${r.nota ? `<p>${esc(r.nota)}</p>` : ''}
        ${dominios.length ? `<p class="cx-form__nota">Páginas revisadas: ${esc(dominios.join(', '))}.</p>` : ''}
        ${revisar}
    </div>`;
}

// ---------- Registro a mano ----------
const manual = $('ciManualForm');
function destinoManual(puerto = '', llegada = '') {
    const fila = document.createElement('div');
    fila.className = 'cx-itinerario-destino';
    fila.innerHTML = `<label><span>Puerto destino</span><input data-destino-puerto list="ciDestinoLista" maxlength="80" value="${esc(puerto)}" placeholder="Shanghai o CNSHA" required></label>
        <label><span>Llegada (ETA)</span><input data-destino-llegada type="date" value="${esc(llegada)}" required></label>
        <button type="button" class="secondary-button" data-ci-manual-destino-quitar aria-label="Quitar destino">Quitar</button>`;
    $('ciManualDestinos').append(fila);
}
function abrirManual({ nave = '', puerto = '', fecha = '', destino = '' } = {}) {
    manual.reset();
    manual.elements.nave.value = nave;
    if (puerto && [...manual.elements.puerto_salida.options].some((o) => o.value === puerto)) manual.elements.puerto_salida.value = puerto;
    $('ciManualReferencia').textContent = fecha ? `El embarque de la planta en esta nave está programado para el ${fecha.split('-').reverse().join('-')}: el zarpe suele ser unos días después.` : '';
    $('ciManualDestinos').replaceChildren();
    destinoManual(destino);
    open('ciManualDialog');
    (nave ? manual.elements.zarpe : manual.elements.nave).focus();
}
document.addEventListener('click', (e) => {
    const boton = e.target.closest('[data-ci-manual]');
    if (boton) abrirManual({ nave: boton.dataset.nave, puerto: boton.dataset.puerto, fecha: boton.dataset.fecha, destino: boton.dataset.destino });
    const fuente = e.target.closest('[data-ci-abrir-fuente]');
    if (fuente) safe(() => abrirFuente(fuente.dataset.ciAbrirFuente));
});
$('ciManualDialog').addEventListener('click', (e) => {
    if (e.target.closest('[data-ci-manual-destino-agregar]')) destinoManual();
    const quitar = e.target.closest('[data-ci-manual-destino-quitar]');
    if (quitar) quitar.closest('.cx-itinerario-destino').remove();
});
manual.onsubmit = async (e) => {
    e.preventDefault();
    const error = manual.querySelector('[data-cc-error]'); error.textContent = '';
    const campo = (nombre) => manual.elements[nombre].value.trim() || null;
    const body = {
        informado_por: campo('informado_por'), nave: campo('nave'), viaje: campo('viaje'), naviera: campo('naviera'), servicio: campo('servicio'),
        puerto_salida: campo('puerto_salida'), zarpe: campo('zarpe'), stacking_desde: campo('stacking_desde'), stacking_hasta: campo('stacking_hasta'),
        corte_documental: campo('corte_documental'), nota: campo('nota'),
        destinos: [...$('ciManualDestinos').querySelectorAll('.cx-itinerario-destino')]
            .map((f) => ({ puerto: f.querySelector('[data-destino-puerto]').value.trim(), llegada: f.querySelector('[data-destino-llegada]').value }))
            .filter((d) => d.puerto || d.llegada),
    };
    const enviar = manual.querySelector('[type="submit"]'); enviar.disabled = true;
    try {
        const r = (await api(`${base}/fuentes/manual`, 'POST', body)).data;
        $('ciManualDialog').close();
        message(`${body.nave}: ${r.publicada ? 'registrada y publicada en la base.' : 'registrada; quedó en Fuentes para revisarla.'}${r.avisos.length ? ` Avisos: ${r.avisos.join(' ')}` : ''}`);
        await cargarCobertura();
        if (!$('ciServicios').hidden) await cargarServicios();
        if (!$('ciFuentes').hidden) await cargarFuentes();
    } catch (err) {
        error.textContent = err.message;
    } finally { enviar.disabled = false; }
};

function mostrarResultados(data) {
    const tipos = { clave: 'cx-resumen__clave', alerta: 'cx-resumen__alerta', info: '' };
    $('ciResumen').innerHTML = `<ul class="cx-resumen" aria-label="Resumen de la búsqueda">${data.resumen.map((l) => `<li class="${tipos[l.tipo] || ''}">${esc(l.texto)}</li>`).join('')}</ul>`;
    const filas = data.salidas.map((s) => {
        const arribo = s.arribo_destino;
        const cortes = s.cortes.map((c) => `<small class="${c.vencido ? 'cx-vencido' : ''}">${esc(c.alcance)}: ${esc(momento(c.at))}${c.vencido ? ' · vencido' : ''}${c.nota ? ` · ${esc(c.nota)}` : ''}</small>`).join('') || '<small>Por confirmar</small>';
        const ventanas = s.ventanas.map((v) => `<small>${esc(ventanaNombre[v.tipo])}: ${esc(momento(v.desde))} → ${esc(momento(v.hasta))}${v.estimada ? ' · estimado' : ''}</small>`).join('');
        const diferencias = s.discrepancias.length ? `<details class="cx-diferencias"><summary>${s.discrepancias.length} ${s.discrepancias.length === 1 ? 'diferencia' : 'diferencias'} entre fuentes</summary>${s.discrepancias.map((d) => `<small>${esc(d)}</small>`).join('')}</details>` : '';
        const notas = s.notas.length ? `<details><summary>Notas</summary>${s.notas.map((n) => `<small>${esc(n)}</small>`).join('')}</details>` : '';
        return `<tr>
            <td><strong>${esc(s.nave)}</strong><small>${esc([s.viaje && `Viaje ${s.viaje}`, s.servicio, s.navieras.join(', ')].filter(Boolean).join(' · '))}</small></td>
            <td><strong>${esc(s.puerto_salida_nombre)}</strong><small>Zarpe ${esc(fecha(s.zarpe))}</small></td>
            <td><strong>${esc(fecha(arribo.llegada))}</strong><small>${esc(arribo.puerto)} · ${esc(arribo.transito_dias)} días</small></td>
            <td><span class="cx-chip cx-chip--${recepcionChip[s.recepcion.estado] || 'info'}">${esc(s.recepcion.texto)}</span>${s.recepcion.estimada ? '<small>Horario estimado con la regla semanal del servicio: confírmalo con la naviera.</small>' : ''}${ventanas}</td>
            <td>${cortes}</td>
            <td>${s.fuentes.map((f) => `<small>${esc(f.etiqueta)}</small>`).join('')}${diferencias}${notas}</td>
        </tr>`;
    }).join('');
    $('ciResultados').innerHTML = data.salidas.length ? table(['Nave', 'Salida', 'Arribo a destino', 'Recepción ahora', 'Corte documental', 'Fuentes'], filas) : '';
    const proyectadas = (data.proyectadas || []).map((p) => `<tr class="cx-proyectada">
        <td><strong>Nave por confirmar</strong><small>${esc([p.servicio, p.navieras.join(', ')].filter(Boolean).join(' · '))}</small></td>
        <td><strong>${esc(p.puerto_salida_nombre)}</strong><small>Zarpe estimado ${esc(fecha(p.zarpe))}</small></td>
        <td>${p.llegada ? `<strong>${esc(fecha(p.llegada))}</strong><small>Estimado · ${esc(p.transito_dias)} días</small>` : '—'}</td>
        <td><span class="cx-chip cx-chip--info">Estimada</span><small>${esc(p.base)}</small></td>
    </tr>`).join('');
    $('ciProyeccion').innerHTML = proyectadas
        ? `<h3>Proyección por patrón del servicio</h3><p>Estimada, nave por confirmar: sirve para planificar, no para reservar.</p>${table(['Servicio', 'Salida', 'Arribo a destino', 'Base'], proyectadas)}` : '';
    $('ciFuentesVigentes').textContent = data.fuentes.length ? `Fuentes vigentes: ${data.fuentes.map((f) => f.etiqueta).join(' · ')}. El cupo y los horarios se confirman con la naviera.` : '';
}

// ---------- Destinos ----------
async function cargarCobertura() {
    const { data } = await api(`${base}/cobertura`);
    state.cobertura = data;
    $('ciDestinoLista').innerHTML = data.map((d) => `<option value="${esc(`${d.nombre} · ${d.clave}`)}"></option>`).join('');
    const filas = data.map((d) => `<tr>
        <td><strong>${esc(d.nombre)}</strong><small>${esc(d.unlocode || 'Sin código en el catálogo')}</small></td>
        <td>${esc(d.salidas)}</td>
        <td>${Object.entries(d.puertos_salida).map(([p, n]) => `<small>${esc(p)}: ${esc(n)}</small>`).join('')}</td>
        <td>${d.transito_min === null ? '—' : esc(d.transito_min === d.transito_max ? `${d.transito_min} días` : `${d.transito_min} a ${d.transito_max} días`)}</td>
        <td><strong>${esc(d.proxima.nave)}</strong><small>${esc(d.proxima.puerto_salida)} · zarpe ${esc(fecha(d.proxima.zarpe))} · arribo ${esc(fecha(d.proxima.llegada))}</small></td>
        <td><small>${esc(d.navieras.join(', '))}</small></td>
        <td><button type="button" class="secondary-button" data-ci-destino="${esc(`${d.nombre} · ${d.clave}`)}">Ver salidas</button></td>
    </tr>`).join('');
    $('ciCobertura').innerHTML = data.length ? table(['Destino', 'Salidas', 'Desde', 'Tránsito', 'Próxima salida', 'Navieras', ''], filas)
        : '<p>Aún no hay itinerarios publicados. Súbelos en «Fuentes PDF».</p>';
}
$('ciCobertura').onclick = (e) => {
    const boton = e.target.closest('[data-ci-destino]'); if (!boton) return;
    $('ciSearch').elements.destino.value = boton.dataset.ciDestino;
    safe(async () => { await mostrar('buscar'); await buscar(); });
};

// ---------- Servicios ----------
const datosChip = { sin_datos: ['critico', 'Sin datos'], por_vencer: ['atencion', 'Por vencer'], antigua: ['info', 'Versión antigua'], al_dia: ['ok', 'Al día'] };
const dias = (n) => `${n > 0 ? '+' : ''}${n} día${Math.abs(n) === 1 ? '' : 's'}`;
/** La pestaña avisa cuántos servicios necesitan un itinerario nuevo sin tener que abrirla. */
async function avisarServicios() {
    try {
        const { data } = await api(`${base}/servicios`);
        marcarServicios(data);
    } catch { /* El aviso es opcional: la pestaña sigue funcionando al abrirla. */ }
}
function marcarServicios(data) {
    const pendientes = data.servicios.filter((s) => s.estado_datos === 'por_vencer' || s.estado_datos === 'sin_datos').length + data.planta.sin_itinerario.length;
    $('ciTabServicios').textContent = pendientes ? `Servicios (${pendientes} por pedir)` : 'Servicios';
}
async function cargarServicios() {
    const { data } = await api(`${base}/servicios`);
    marcarServicios(data);
    const pendientes = data.servicios.filter((s) => s.estado_datos !== 'al_dia');
    const faltantes = data.planta.sin_itinerario;
    const avisos = [
        pendientes.length ? `${pendientes.length} servicio${pendientes.length === 1 ? '' : 's'} con datos por renovar.` : null,
        faltantes.length ? `${faltantes.length} nave${faltantes.length === 1 ? '' : 's'} de embarques sin itinerario publicado.` : null,
    ].filter(Boolean);
    $('ciServiciosAviso').innerHTML = avisos.length ? `<p data-tone="atencion">${esc(avisos.join(' '))}</p>` : '<p data-tone="ok">Todas las fuentes cubren al menos dos semanas y las naves de los embarques figuran en ellas.</p>';
    const filas = data.servicios.map((s) => {
        const [tono, etiqueta] = datosChip[s.estado_datos];
        const p = s.puntualidad;
        const puntualidad = p.medidas
            ? `<strong>${esc(Math.round((p.a_tiempo / p.medidas) * 100))} % a tiempo</strong><small>${esc(p.medidas)} salidas medidas · atraso medio ${esc(dias(p.atraso_promedio))} · máximo ${esc(dias(p.atraso_maximo))}</small>`
            : '<small>Sin versiones sucesivas para medir.</small>';
        const cambios = p.ultimos_cambios.map((c) => `<small>${esc(c.nave)}${c.viaje ? ` ${esc(c.viaje)}` : ''}: ${esc(fecha(c.zarpe_anunciado))} → ${esc(fecha(c.zarpe_final))} (${esc(dias(c.atraso))})</small>`).join('');
        return `<tr>
            <td><strong>${esc(s.servicio)}</strong><small>${esc(s.navieras.join(', ') || 'Sin naviera')}</small></td>
            <td><span class="cx-chip cx-chip--${tono}">${esc(etiqueta)}</span><small>${esc(s.estado_datos_texto)}</small></td>
            <td>${s.proximo_zarpe ? `${esc(fecha(s.proximo_zarpe))}<small>${esc(s.salidas_futuras)} salidas publicadas</small>` : '—'}</td>
            <td><small>${esc(s.puertos_salida.join(', '))}</small><small>${esc(s.emisores.join(', ') || '—')}</small></td>
            <td>${puntualidad}${p.canceladas ? `<small>${esc(p.canceladas)} cancelada${p.canceladas === 1 ? '' : 's'}</small>` : ''}</td>
            <td>${cambios || '<small>—</small>'}</td>
        </tr>`;
    }).join('');
    $('ciServiciosLista').innerHTML = data.servicios.length
        ? table(['Servicio', 'Datos', 'Próximo zarpe', 'Puertos · fuentes', 'Puntualidad', 'Últimos cambios de zarpe'], filas)
        : '<p>Aún no hay itinerarios publicados. Súbelos en «Fuentes PDF».</p>';

    const nave = (n, extra) => `<tr>
        <td><strong>${esc(n.nave)}</strong><small>${esc(n.puertos.join(', ') || 'Puerto sin catálogo')}</small></td>
        <td>${esc(n.embarques)}<small>${esc(n.clientes)} cliente${n.clientes === 1 ? '' : 's'}${n.despachados ? ` · ${esc(n.despachados)} despachado${n.despachados === 1 ? '' : 's'}` : ''}</small></td>
        <td>${esc(fecha(n.primera_fecha))}${n.ultima_fecha !== n.primera_fecha ? ` a ${esc(fecha(n.ultima_fecha))}` : ''}</td>
        <td>${extra}</td>
    </tr>`;
    const filasPlanta = [
        ...faltantes.map((n) => nave(n, `<span class="cx-chip cx-chip--atencion">Sin itinerario</span><small>Ninguna fuente vigente trae esta nave.</small>${state.gestionar
            ? `<span class="cx-acciones"><button type="button" class="secondary-button" data-ci-nave-en-linea="${esc(n.nave)}" data-fecha="${esc(n.primera_fecha)}" data-puerto="${esc(n.puertos[0] || '')}">Buscar en línea</button><button type="button" class="secondary-button" data-ci-manual data-nave="${esc(n.nave)}" data-fecha="${esc(n.primera_fecha)}" data-puerto="${esc(n.puertos[0] || '')}">Registrar a mano</button></span><span data-ci-resultado role="status"></span>` : ''}`)),
        ...data.planta.confirmadas.map((n) => nave(n, `<span class="cx-chip cx-chip--ok">Confirmada</span><small>Zarpe ${esc(fecha(n.zarpe))} desde ${esc(n.puerto_salida)}${n.servicio ? ` · ${esc(n.servicio)}` : ''}</small>`)),
    ].join('');
    $('ciPlantaAcciones').innerHTML = state.gestionar && faltantes.length > 1
        ? `<button type="button" class="primary-button" data-ci-naves-en-linea>Buscar en línea las ${faltantes.length} naves sin itinerario</button>` : '';
    $('ciPlanta').innerHTML = filasPlanta ? table(['Nave', 'Embarques', 'Programados', 'Itinerario'], filasPlanta) : '<p>No hay embarques marítimos con nave asignada en esas fechas.</p>';
}

/** Busca una nave en línea; con 429 espera y reintenta una vez (el límite es por minuto). */
async function buscarNaveEnLinea(boton) {
    const body = { nave: boton.dataset.ciNaveEnLinea, fecha: boton.dataset.fecha, puerto: boton.dataset.puerto || null };
    const salida = boton.closest('td').querySelector('[data-ci-resultado]');
    boton.disabled = true; boton.textContent = 'Buscando… (hasta 2 min)';
    salida.innerHTML = '';
    try {
        let r;
        try {
            r = (await api(`${base}/en-linea/nave`, 'POST', body)).data;
        } catch (error) {
            if (error.status !== 429) throw error;
            boton.textContent = 'Esperando turno…';
            await new Promise((resolve) => { setTimeout(resolve, 20_000); });
            r = (await api(`${base}/en-linea/nave`, 'POST', body)).data;
        }
        salida.innerHTML = resultadoEnLinea(r);
        return r;
    } catch (error) {
        salida.innerHTML = `<p class="cx-resumen__alerta">${esc(error.message)}</p>`;
        throw error;
    } finally {
        boton.disabled = false; boton.textContent = 'Buscar en línea otra vez';
    }
}
$('ciPlanta').onclick = (e) => {
    const boton = e.target.closest('[data-ci-nave-en-linea]');
    if (!boton) return;
    safe(async () => {
        const r = await buscarNaveEnLinea(boton);
        // Si se publicó, la nave pasa a «Confirmada»; si no, el resultado queda a la vista en su fila.
        if (r.publicada) { message(`${boton.dataset.ciNaveEnLinea}: ${r.mensaje}`); await cargarServicios(); }
    });
};
$('ciPlantaAcciones').onclick = (e) => {
    const todas = e.target.closest('[data-ci-naves-en-linea]');
    if (!todas) return;
    safe(async () => {
        todas.disabled = true;
        const botones = [...$('ciPlanta').querySelectorAll('[data-ci-nave-en-linea]')];
        let publicadas = 0;
        for (const [i, boton] of botones.entries()) {
            message(`Buscando en línea ${i + 1} de ${botones.length}: ${boton.dataset.ciNaveEnLinea}…`);
            try { if ((await buscarNaveEnLinea(boton)).publicada) publicadas++; } catch { /* El error queda en la fila de la nave. */ }
        }
        message(`Búsqueda terminada: ${publicadas} de ${botones.length} naves agregadas a la base. El resultado de cada una está en su fila.`);
        todas.disabled = false;
    });
};

// ---------- Fuentes ----------
$('ciTodas').onchange = () => safe(cargarFuentes);
async function cargarFuentes(page = 1) {
    const { data } = await api(`${base}/fuentes?${new URLSearchParams({ estado: $('ciTodas').checked ? 'todas' : 'vigentes', page })}`);
    const filas = data.data.map((f) => `<tr>
        <td><strong>${esc(f.etiqueta)}</strong><small>${esc(f.archivo_nombre)}</small></td>
        <td><span class="cx-chip cx-chip--${f.estado === 'publicada' ? 'ok' : f.estado === 'borrador' || f.estado === 'sin_lectura' ? 'atencion' : 'info'}">${esc(estados[f.estado])}</span>${f.lectura?.error ? `<small>${esc(f.lectura.error)}</small>` : ''}</td>
        <td>${esc(f.salidas)} salidas<small>${f.errores ? `${esc(f.errores)} errores · ` : ''}${esc(f.avisos)} avisos</small></td>
        <td>${f.zarpe_desde ? `${esc(fecha(f.zarpe_desde))} a ${esc(fecha(f.zarpe_hasta))}` : '—'}</td>
        <td><small>${esc(f.subido_por || '—')}</small><small>${esc(f.publicado_por ? `Publicó ${f.publicado_por}` : '')}</small></td>
        <td><button type="button" class="secondary-button" data-ci-fuente="${esc(f.id)}">${['borrador', 'sin_lectura'].includes(f.estado) && state.gestionar ? 'Revisar' : 'Ver'}</button></td>
    </tr>`).join('');
    $('ciFuentesLista').innerHTML = table(['Documento', 'Estado', 'Contenido', 'Zarpes', 'Responsables', ''], filas);
    pages('ciFuentesPaginas', data, cargarFuentes);
}
$('ciFuentesLista').onclick = (e) => { const b = e.target.closest('[data-ci-fuente]'); if (b) safe(() => abrirFuente(b.dataset.ciFuente)); };

$('ciUpload').onsubmit = async (e) => {
    e.preventDefault(); const boton = e.submitter; if (boton.disabled) return; boton.disabled = true;
    message('Leyendo el PDF. Un cuadro de temporada completo puede tardar alrededor de un minuto…');
    try {
        const cuerpo = new FormData(e.target);
        const respuesta = await fetch(`${base}/fuentes`, { method: 'POST', body: cuerpo, headers: { Accept: 'application/json', Authorization: `Bearer ${localStorage.getItem(keys.token) || ''}` } });
        const json = await respuesta.json().catch(() => ({}));
        if (!respuesta.ok) throw new Error(Object.values(json.errors || {}).flat()[0] || json.message || 'No fue posible subir el PDF.');
        e.target.reset();
        message(json.existente ? 'Ese PDF ya estaba cargado: se abre la fuente existente.' : json.data.lectura?.error || 'PDF leído. Revisa las salidas y publícalo.');
        await cargarFuentes();
        mostrarFuente(json.data);
    } catch (error) { message(error.message); } finally { boton.disabled = false; }
};

async function abrirFuente(id) { mostrarFuente((await api(`${base}/fuentes/${id}`)).data); }

function mostrarFuente(f) {
    state.fuente = f;
    const editable = state.gestionar && ['borrador', 'sin_lectura'].includes(f.estado);
    const form = $('ciFuenteForm');
    $('ciFuenteTitulo').textContent = f.etiqueta;
    $('ciFuenteEstado').textContent = [estados[f.estado], f.lectura?.error, f.motivo_baja && `Motivo: ${f.motivo_baja}`].filter(Boolean).join(' · ');
    const datos = f.datos || { salidas: [] };
    for (const campo of ['emisor', 'tipo', 'version_documento', 'publicado_el', 'titulo']) {
        form.elements[campo].value = datos[campo] ?? (campo === 'tipo' ? 'itinerario' : '');
        form.elements[campo].disabled = !editable;
    }
    const problemas = f.problemas || [];
    $('ciProblemas').innerHTML = problemas.length ? `<ul class="cx-resumen" aria-label="Revisión de FoliOS">${problemas
        .sort((a, b) => (a.nivel === b.nivel ? 0 : a.nivel === 'error' ? -1 : 1))
        .map((p) => `<li class="${p.nivel === 'error' ? 'cx-resumen__alerta' : ''}">${p.nivel === 'error' ? 'Error' : 'Aviso'}${p.salida === null ? '' : ` · fila ${p.salida + 1}`}: ${esc(p.mensaje)}</li>`).join('')}</ul>` : '';
    const c = f.cambios;
    $('ciCambios').innerHTML = c ? `<details open><summary>Cambios respecto de ${esc(c.reemplaza.map((r) => r.etiqueta).join(', '))}</summary>${
        [['Nuevas', c.nuevas], ['Quitadas', c.quitadas], ['Modificadas', c.modificadas]].map(([t, l]) => `<p><strong>${t}:</strong> ${l.length ? l.map(esc).join(' · ') : 'ninguna'}</p>`).join('')}</details>` : '';
    $('ciSalidas').innerHTML = table(['#', 'Nave / viaje', 'Puerto / zarpe', 'Estado', 'Arribos', 'Recepción leída', ''], datos.salidas.map((s, i) => fila(s, i, editable)).join(''));
    const acciones = [];
    if (editable) {
        acciones.push('<button type="button" class="secondary-button" data-ci-accion="agregar">Agregar salida</button>');
        if (!['sin_pdf', 'web', 'api'].includes(f.origen)) acciones.push('<button type="button" class="secondary-button" data-ci-accion="leer">Volver a leer con IA</button>');
        acciones.push('<button type="button" class="secondary-button" data-ci-accion="guardar">Guardar revisión</button>');
        if (f.estado === 'borrador') acciones.push('<button type="button" class="primary-button" data-ci-accion="publicar">Publicar</button>');
    }
    if (state.gestionar && ['borrador', 'sin_lectura', 'publicada'].includes(f.estado)) acciones.push(`<button type="button" class="secondary-button" data-ci-accion="baja">${f.estado === 'publicada' ? 'Retirar' : 'Descartar'}</button>`);
    acciones.push(`<button type="button" class="secondary-button" data-ci-accion="pdf">${['sin_pdf', 'web', 'api'].includes(f.origen) ? 'Descargar respaldo' : 'Descargar PDF'}</button>`);
    $('ciFuenteAcciones').innerHTML = acciones.join('');
    open('ciFuente');
}

function fila(s, i, editable) {
    const dis = editable ? '' : 'disabled';
    const arribos = (s.arribos || []).map((a) => `${a.puerto}${a.unlocode ? ` [${a.unlocode}]` : ''} ${a.llegada || ''}`.trim()).join('; ');
    const ventanas = (s.ventanas || []).map((v) => `${ventanaNombre[v.tipo]} ${momento(v.desde)} → ${momento(v.hasta)}${v.estimada ? ' (estimado)' : ''}`);
    const cortes = (s.cortes || []).map((c) => `Corte ${c.alcance} ${momento(c.at)}`);
    return `<tr data-ci-fila="${i}">
        <td>${i + 1}</td>
        <td><input aria-label="Nave fila ${i + 1}" placeholder="Nave" data-campo="nave" value="${esc(s.nave)}" maxlength="140" ${dis}><input aria-label="Viaje fila ${i + 1}" placeholder="Viaje (ej. 049W)" data-campo="viaje" value="${esc(s.viaje)}" maxlength="40" ${dis}><small>${esc([s.servicio, (s.navieras || []).join(', ')].filter(Boolean).join(' · '))}</small></td>
        <td><input aria-label="Puerto de salida fila ${i + 1}" placeholder="CLSAI" data-campo="puerto_salida" value="${esc(s.puerto_salida)}" maxlength="80" ${dis}><input aria-label="Zarpe fila ${i + 1}" data-campo="zarpe" type="date" value="${esc(s.zarpe)}" ${dis}></td>
        <td><select aria-label="Estado fila ${i + 1}" data-campo="estado" ${dis}>${['programada', 'zarpo', 'cancelada'].map((e) => `<option value="${e}" ${s.estado === e ? 'selected' : ''}>${e === 'zarpo' ? 'zarpó' : e}</option>`).join('')}</select></td>
        <td><textarea aria-label="Arribos fila ${i + 1}" placeholder="Shanghai [CNSHA] 2026-12-27; Ningbo 30-12-2026" data-campo="arribos" rows="3" ${dis}>${esc(arribos)}</textarea></td>
        <td>${[...ventanas, ...cortes].map((t) => `<small>${esc(t)}</small>`).join('') || '<small>—</small>'}</td>
        <td>${editable ? `<button type="button" class="secondary-button" data-ci-quitar="${i}">Quitar</button>` : ''}</td>
    </tr>`;
}

function leerFormulario() {
    const form = $('ciFuenteForm');
    const previas = state.fuente.datos?.salidas || [];
    const salidas = [...$('ciSalidas').querySelectorAll('[data-ci-fila]')].map((tr) => {
        const previa = previas[Number(tr.dataset.ciFila)] || {};
        const valor = (campo) => tr.querySelector(`[data-campo="${campo}"]`).value.trim();
        const arribos = valor('arribos').split(';').map((t) => t.trim()).filter(Boolean).map((t) => {
            // Acepta «Shanghai [CNSHA] 2026-12-27» y también la fecha como 27-12-2026 o 27/12/2026.
            const m = t.match(/^(.*?)(?:\s*\[([A-Za-z0-9]{5})\])?(?:\s+(\d{4}-\d{2}-\d{2}|\d{1,2}[-/]\d{1,2}[-/]\d{4}))?$/);
            const fecha = m[3]?.includes('-') && m[3].length === 10 && m[3][4] === '-' ? m[3]
                : m[3] ? m[3].split(/[-/]/).reverse().map((p, k) => (k === 0 ? p : p.padStart(2, '0'))).join('-') : null;
            const anterior = (previa.arribos || []).find((a) => a.puerto === m[1].trim());
            return { puerto: m[1].trim(), unlocode: m[2]?.toUpperCase() || null, llegada: fecha, transito_dias: anterior?.transito_dias ?? null };
        });
        return { ...previa, nave: valor('nave'), viaje: valor('viaje') || null, puerto_salida: valor('puerto_salida'), zarpe: valor('zarpe') || null, estado: valor('estado'), arribos };
    });
    const datos = state.fuente.datos || {};
    return { ...datos, emisor: form.elements.emisor.value, tipo: form.elements.tipo.value, version_documento: form.elements.version_documento.value || null, publicado_el: form.elements.publicado_el.value || null, titulo: form.elements.titulo.value || null, salidas };
}

$('ciSalidas').onclick = (e) => {
    const boton = e.target.closest('[data-ci-quitar]'); if (!boton) return;
    boton.closest('tr').remove();
};
$('ciFuenteAcciones').onclick = async (e) => {
    const boton = e.target.closest('[data-ci-accion]'); if (!boton || boton.disabled) return;
    const error = $('ciFuenteForm').querySelector('[data-cc-error]');
    const f = state.fuente; const accion = boton.dataset.ciAccion;
    error.replaceChildren();
    if (accion === 'pdf') return descargar(f);
    if (accion === 'baja') { $('ciBajaTitulo').textContent = f.estado === 'publicada' ? 'Retirar fuente publicada' : 'Descartar fuente'; $('ciBajaForm').reset(); return open('ciBaja'); }
    if (accion === 'agregar') {
        const datos = leerFormulario();
        datos.salidas.push({ nave: '', viaje: null, puerto_salida: 'CLSAI', zarpe: null, estado: 'programada', navieras: [], arribos: [], ventanas: [], cortes: [], notas: [] });
        return mostrarFuente({ ...f, datos });
    }
    boton.disabled = true;
    try {
        let r;
        if (accion === 'guardar') r = await api(`${base}/fuentes/${f.id}`, 'PUT', { version: f.version, datos: leerFormulario() });
        if (accion === 'leer') { message('Leyendo el PDF otra vez…'); r = await api(`${base}/fuentes/${f.id}/leer`, 'POST', { version: f.version }); }
        if (accion === 'publicar') {
            const guardada = await api(`${base}/fuentes/${f.id}`, 'PUT', { version: f.version, datos: leerFormulario() });
            state.fuente = guardada.data;
            r = await api(`${base}/fuentes/${f.id}/publicar`, 'POST', { version: guardada.data.version });
            message('Fuente publicada: sus salidas ya aparecen en las búsquedas.');
        }
        mostrarFuente(r.data); await cargarFuentes(); await cargarCobertura();
    } catch (err) {
        error.textContent = err.message;
        if (state.fuente !== f) mostrarFuente(state.fuente);
    } finally { boton.disabled = false; }
};
$('ciBajaForm').onsubmit = async (e) => {
    e.preventDefault(); const boton = e.submitter; if (boton.disabled) return; boton.disabled = true;
    try {
        const r = await api(`${base}/fuentes/${state.fuente.id}/baja`, 'POST', { version: state.fuente.version, motivo: e.target.elements.motivo.value });
        $('ciBaja').close(); mostrarFuente(r.data); await cargarFuentes(); await cargarCobertura();
    } catch (err) { e.target.querySelector('[data-cc-error]').textContent = err.message; } finally { boton.disabled = false; }
};
async function descargar(f) {
    const r = await fetch(`${base}/fuentes/${f.id}/archivo`, { headers: { Authorization: `Bearer ${localStorage.getItem(keys.token) || ''}` } });
    if (!r.ok) return message('No fue posible descargar el PDF.');
    const url = URL.createObjectURL(await r.blob());
    const a = document.createElement('a'); a.href = url; a.download = f.archivo_nombre; a.click();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
}

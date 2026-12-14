// «Liberar todas las maniobras» (administración): resumen previo, motivo y una sola ejecución por intento.
// Las maniobras tomadas o con pallet en custodia las respeta el servidor.

const TIPOS = {
    recepcion_tunel: 'Salida de túnel', recepcion_repaletizaje: 'Recepción desde REPA', almacenamiento_pallet: 'Almacenamiento',
    concentracion_carga: 'Concentración de carga', preparacion_inspeccion: 'Preparación inspección SAG',
    segregacion_retenido: 'Segregación de retenidos', movimiento_oportunidad: 'Movimiento de oportunidad',
    reordenamiento_camara: 'Reordenamiento', desocupacion_camara: 'Desocupación de cámara', evacuacion_emergencia: 'Evacuación de emergencia',
    despacho_directo: 'Despacho directo', correccion_discrepancia: 'Corrección de discrepancia', sin_plan: 'Sin plan',
};
const RUTA = '/api/intervenciones-planificador/liberacion-masiva';

export function mountReleaseAll({ button, dialog, api, escapeHtml: esc, createUuid, toast, allowed, onDone }) {
    let attempt = null;

    button.hidden = !allowed();
    button.addEventListener('click', open);
    dialog.addEventListener('click', (event) => {
        if (event.target.closest('[data-release-close]') && !attempt?.submitting) dialog.close();
    });
    dialog.addEventListener('cancel', (event) => { if (attempt?.submitting) event.preventDefault(); });
    dialog.addEventListener('submit', submit);

    async function open() {
        attempt = null;
        dialog.innerHTML = shell('<p class="operation-release__status">Calculando qué se puede liberar…</p>');
        dialog.showModal();
        try {
            const { data } = await api(RUTA);
            render(data);
        } catch (error) {
            dialog.querySelector('.operation-release__body').innerHTML = `<p class="operation-release__error" role="alert">${esc(error.message || 'No fue posible leer las maniobras.')}</p>`;
        }
    }

    function render(data) {
        const total = data.liberables.total;
        const tipos = Object.entries(data.liberables.por_tipo || {})
            .map(([tipo, cantidad]) => `<li>${esc(TIPOS[tipo] || tipo)}: ${cantidad}</li>`).join('');
        const respetadas = data.respetadas.total
            ? `<p>${data.respetadas.total} se respetan: ${data.respetadas.en_curso} en curso, ${data.respetadas.custodia} con pallet en custodia.</p>`
            : '<p>No hay maniobras tomadas ni en custodia.</p>';
        dialog.querySelector('.operation-release__body').innerHTML = total === 0
            ? `<p class="operation-release__status">No hay maniobras sin tomar para liberar.</p>${respetadas}`
            : `<form id="operationReleaseAllForm" novalidate>
                <p class="operation-release__total"><strong>${total} maniobras se liberarán</strong></p>
                <ul class="operation-release__types">${tipos}</ul>
                ${respetadas}
                <p class="operation-release__note">Sus pallets no se mueven en FoliOS. Las salidas de túnel y de REPA no se vuelven a crear: esos pallets quedan como «sin ubicación ni objetivo» hasta que se ubiquen.</p>
                <label class="operation-release__field"><span>Motivo</span>
                    <textarea name="motivo" rows="3" minlength="10" maxlength="500" required placeholder="Por qué se liberan todas las maniobras"></textarea></label>
                <p class="operation-release__error" id="operationReleaseAllError" role="alert"></p>
                <footer class="operation-release__actions">
                    <button type="button" data-release-close>Cancelar</button>
                    <button type="submit" class="operation-release__confirm">Liberar ${total} maniobras</button>
                </footer>
            </form>`;
    }

    async function submit(event) {
        event.preventDefault();
        const form = dialog.querySelector('#operationReleaseAllForm');
        if (!form || attempt?.submitting || !form.reportValidity()) return;
        const motivo = form.elements.motivo.value.trim();
        // Reintentar con el mismo motivo reutiliza el identificador: el servidor no libera dos veces.
        attempt = { operacion_id: attempt?.motivo === motivo ? attempt.operacion_id : createUuid(), motivo, submitting: true };
        const buttons = [...form.querySelectorAll('button')];
        buttons.forEach((element) => { element.disabled = true; });
        const error = form.querySelector('#operationReleaseAllError');
        error.textContent = '';
        try {
            const { data } = await api(RUTA, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ operacion_id: attempt.operacion_id, motivo }) });
            dialog.close();
            toast(`${data.liberadas} maniobras liberadas · ${data.respetadas_total} respetadas`);
            await onDone?.(data);
        } catch (failure) {
            error.textContent = failure.message || 'No fue posible liberar las maniobras.';
        } finally {
            attempt.submitting = false;
            buttons.forEach((element) => { element.disabled = false; });
        }
    }

    function shell(body) {
        return `<article class="operation-supervision__surface operation-release">
            <header class="operation-supervision__header">
                <div><p>ADMINISTRACIÓN DEL PLANIFICADOR</p><h2 id="operationReleaseAllTitle">Liberar todas las maniobras</h2>
                <span>Suelta las maniobras que ningún camarero tomó</span></div>
                <button type="button" data-release-close aria-label="Cerrar">Cerrar</button>
            </header>
            <div class="operation-supervision__content operation-release__body">${body}</div>
        </article>`;
    }

    return { refresh() { button.hidden = !allowed(); } };
}

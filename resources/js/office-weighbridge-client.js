// Corrección de administración del cliente de una recepción digitada con el cliente equivocado.
// El servidor lleva la recepción, sus guías, envases y lotes al cliente correcto, o explica qué lo impide.

export function createClientCorrection({ dialog, api, escapeHtml: esc, operationUuid, toast, clients, onSaved }) {
    let reception = null;
    let attempt = null;

    function render() {
        const options = clients().filter((client) => client.id !== reception.cliente?.id && client.activo !== false);
        dialog.innerHTML = `<form class="weighbridge-dialog__shell weighbridge-dialog__shell--compact" id="clientCorrectionForm" novalidate>
            <header class="weighbridge-dialog__heading"><div><p class="eyebrow">CORRECCIÓN ADMINISTRATIVA</p>
                <h2>Corregir cliente · ${esc(reception.numero_recepcion)}</h2>
                <p>Para un cliente mal elegido al digitar. La recepción, sus guías, la cuenta de envases y los lotes pasan al cliente correcto como si siempre hubieran sido suyos. Si un lote ya entró a proceso, no se puede corregir.</p></div>
                <button class="dialog-close" type="button" data-cerrar aria-label="Cerrar">×</button></header>
            <p class="field"><span>Cliente actual</span><strong>${esc(reception.cliente?.nombre || '—')}</strong></p>
            <label class="field"><span>Cliente correcto *</span><select name="cliente_id" required>
                <option value="">Elige el cliente correcto</option>${options.map((client) => `<option value="${esc(client.id)}">${esc(client.nombre)}</option>`).join('')}
            </select></label>
            <label class="field"><span>Motivo *</span><textarea name="motivo" rows="3" minlength="10" maxlength="2000" required placeholder="Qué cliente se eligió y por qué la guía es del otro"></textarea></label>
            <p class="form-error" id="clientCorrectionError" role="alert"></p>
            <footer class="dialog-actions"><button class="secondary-button" type="button" data-cerrar>Cancelar</button><button class="primary-button" type="submit">Corregir cliente</button></footer>
        </form>`;
    }

    dialog.addEventListener('click', (event) => {
        if (event.target.closest('[data-cerrar]') && !attempt?.submitting) dialog.close();
    });
    dialog.addEventListener('cancel', (event) => { if (attempt?.submitting) event.preventDefault(); });
    dialog.addEventListener('submit', async (event) => {
        event.preventDefault();
        const form = dialog.querySelector('#clientCorrectionForm');
        if (!reception || attempt?.submitting || !form.reportValidity()) return;
        const data = { version_conocida: reception.version, cliente_id: form.elements.cliente_id.value, motivo: form.elements.motivo.value.trim() };
        // Conserva el UUID para repetir exactamente un envío cuya respuesta se perdió.
        const same = attempt?.payload && JSON.stringify(attempt.payload) === JSON.stringify(data);
        attempt = { operacion_id: same ? attempt.operacion_id : operationUuid(), payload: data, submitting: true };
        const buttons = [...form.querySelectorAll('button')];
        buttons.forEach((button) => { button.disabled = true; });
        const error = dialog.querySelector('#clientCorrectionError');
        error.textContent = '';
        try {
            const respuesta = await api(`/api/romana/recepciones/${reception.id}/cliente`, { method: 'PUT', body: JSON.stringify({ ...data, operacion_id: attempt.operacion_id }) });
            dialog.close();
            toast(`Cliente corregido: ${respuesta.data.cliente?.nombre}.`);
            await onSaved(respuesta.data);
        } catch (failure) {
            error.textContent = failure.message;
        } finally {
            attempt.submitting = false;
            buttons.forEach((button) => { button.disabled = false; });
        }
    });

    return {
        open(selected) {
            reception = selected;
            attempt = null;
            render();
            dialog.showModal();
            dialog.querySelector('select[name="cliente_id"]')?.focus();
        },
    };
}

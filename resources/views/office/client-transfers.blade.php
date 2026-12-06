<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <title>FoliOS · Transferencias entre clientes</title>
    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @vite(['resources/css/office.css', 'resources/css/office-national-dispatch.css', 'resources/css/office-client-transfers.css', 'resources/js/office-client-transfers.js'])
    @endif
    @include('office.partials.arranque')
</head>
<body>
    <section class="office-access" id="officeAccess" aria-labelledby="transferAccessTitle">
        <div class="office-access__brand">
            <p class="eyebrow">FoliOS · PRODUCTO TERMINADO</p>
            <h1 id="transferAccessTitle">Transferencias entre clientes</h1>
        </div>
        <form class="office-access__form" id="officeLoginForm">
            <h2>Acceso de Oficina</h2>
            <label>Correo electrónico <input name="email" type="email" autocomplete="username" required></label>
            <label>Contraseña <input name="password" type="password" autocomplete="current-password" required></label>
            <p class="form-error" id="officeLoginError" role="alert"></p>
            <button class="primary-button" type="submit">Entrar</button>
        </form>
    </section>

    {{-- Un cliente le compra a otro folios completos que ya están en la planta. El folio no se
         mueve: cambian su exportadora y su cliente comercial. Ver docs/TRANSFERENCIA_CLIENTES_PT.md. --}}
    <main class="office-app is-hidden" id="officeApp" data-folios-workspace="registro">
        <x-office.navigation domain="frigorifico" office="transferencias-clientes" context="FRIGORÍFICO · CLIENTES" icon="⇄" />

        <div class="national-workspace">
            <x-folios.cabecera-etiqueta area="frigorifico" seccion="Frigorífico"
                titulo="Transferencias entre clientes" codigo="PT · TCL"
                descripcion="Traspasa pallets o saldos completos de un cliente a otro cuando se compran dentro de la planta. Los folios no se mueven ni cambian su trazabilidad de origen.">
                <button class="secondary-button" id="reloadButton" type="button">Actualizar</button>
            </x-folios.cabecera-etiqueta>

            <p class="national-notice" id="transferNotice" role="status"></p>

            <x-folios.bandeja area="frigorifico" titulo="Nueva transferencia" id="transferFormTitle" panel-id="transferPanel" class="is-hidden">
                <form id="transferForm" class="national-form" novalidate>
                    <label>Vendedor (cliente actual)
                        <select name="cliente_origen_id" required><option value="">Selecciona</option></select>
                    </label>
                    <label>Comprador
                        <select name="cliente_destino_id" required><option value="">Selecciona</option></select>
                    </label>
                    <label>Folios (pallets o saldos completos)
                        <textarea name="folios" rows="4" required placeholder="Escanea o pega los folios, uno por línea o separados por coma"></textarea>
                    </label>
                    <div class="national-actions">
                        <button type="button" class="secondary-button" id="transferReview">Revisar folios</button>
                    </div>
                    <div id="transferReviewResult" class="transfer-review is-hidden">
                        <p id="transferSummary"></p>
                        <ul class="national-error" id="transferRejected" aria-label="Folios rechazados"></ul>
                        <div class="national-table" role="region" aria-label="Folios revisados" tabindex="0"><table>
                            <thead><tr><th>Folio</th><th>Tipo</th><th>Cliente actual</th><th>Cajas</th><th>Ubicación</th></tr></thead>
                            <tbody id="transferReviewRows"></tbody>
                        </table></div>
                    </div>
                    <label>Motivo
                        <textarea name="motivo" rows="2" minlength="10" maxlength="500" required placeholder="Ej.: compra de cajas entre clientes"></textarea>
                    </label>
                    <label>Referencia (opcional)
                        <input name="referencia" maxlength="150" placeholder="Factura, acuerdo u orden de compra">
                    </label>
                    <p class="national-error" id="transferError" role="alert"></p>
                    <div class="national-actions">
                        <button type="submit" class="primary-button" id="transferSubmit" disabled>Transferir folios</button>
                    </div>
                </form>
            </x-folios.bandeja>

            <x-folios.bandeja area="frigorifico" titulo="Historial de transferencias" id="transferHistoryTitle" panel-id="transferHistory">
                <div class="national-table" role="region" aria-label="Historial de transferencias" tabindex="0"><table>
                    <thead><tr><th>Transferencia</th><th>Vendedor → comprador</th><th>Folios</th><th>Cajas</th><th>Motivo</th><th>Registro</th></tr></thead>
                    <tbody id="transferRows"><tr><td colspan="6"><span class="folios-bandeja__estado">Cargando…</span></td></tr></tbody>
                </table></div>
            </x-folios.bandeja>
        </div>
    </main>
</body>
</html>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <title>FoliOS · Etiquetas de caja</title>
    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @vite(['resources/css/office.css', 'resources/css/office-box-labels.css', 'resources/js/office-box-labels.js'])
    @endif
    @include('office.partials.arranque')
</head>
<body>
    <section class="office-access" id="officeAccess" aria-labelledby="boxLabelAccessTitle">
        <div class="office-access__brand">
            <p class="eyebrow">FoliOS · FRIGORÍFICO</p>
            <h1 id="boxLabelAccessTitle">Etiquetas de caja</h1>
        </div>
        <form class="office-access__form" id="officeLoginForm">
            <h2>Acceso de Oficina</h2>
            <label>Correo electrónico <input name="email" type="email" autocomplete="username" required></label>
            <label>Contraseña <input name="password" type="password" autocomplete="current-password" required></label>
            <p class="form-error" id="officeLoginError" role="alert"></p>
            <button class="primary-button" type="submit">Entrar</button>
        </form>
    </section>

    {{-- Etiquetas de caja Zebra/Bixolon desde la composición de un folio PT; todo editable sin tocar el folio.
         Ver docs/MODULO_ETIQUETAS_CAJA.md. --}}
    <main class="office-app is-hidden" id="officeApp" data-folios-workspace="registro">
        <x-office.navigation domain="frigorifico" office="etiquetas-caja" context="FRIGORÍFICO · ETIQUETAS" icon="PT" />

        <div class="box-label">
            <x-folios.cabecera-etiqueta area="frigorifico" seccion="Frigorífico" titulo="Etiquetas de caja" codigo="PT · CAJA"
                descripcion="Una etiqueta por línea del folio. Corrige lo que haga falta (GGN, calibre, embalaje…): el folio no cambia.">
                <button class="secondary-button" id="boxLabelTemplatesButton" type="button" hidden>Plantillas</button>
                <button class="secondary-button" id="reloadButton" type="button">Actualizar</button>
            </x-folios.cabecera-etiqueta>

            <form class="box-label__search" id="boxLabelSearch">
                <label>Folio <input id="boxLabelFolio" name="folio" inputmode="numeric" autocomplete="off" required placeholder="700006795"></label>
                <label>Plantilla <select id="boxLabelTemplate"></select></label>
                <label>Impresora <select id="boxLabelProfile"></select></label>
                {{-- Igual que Bodega: NiceLabel se abre en NiceLabel/ZebraDesigner con el driver de la impresora. --}}
                <label>Archivo <select id="boxLabelFormat">
                    <option value="nlbl">NiceLabel (.nlbl)</option>
                    <option value="zpl">ZPL (.zpl)</option>
                </select></label>
                <button class="primary-button" type="submit">Buscar</button>
            </form>

            <p class="box-label__notice" id="boxLabelNotice" role="status"></p>

            <section class="box-label__lines" id="boxLabelLines" aria-label="Etiquetas del folio"></section>

            <footer class="box-label__actions" id="boxLabelActions" hidden>
                <label class="box-label__reason" id="boxLabelReasonField" hidden>Motivo de reimpresión
                    <input id="boxLabelReason" maxlength="500" placeholder="Ej.: cajas reembaladas, etiqueta dañada"></label>
                <label class="box-label__check" id="boxLabelSaveField" hidden><input type="checkbox" id="boxLabelSaveDefaults">
                    Guardar los datos fijos como valores por defecto de la plantilla</label>
                <button class="secondary-button" id="boxLabelRefresh" type="button" hidden>Actualizar etiquetas</button>
                <button class="primary-button" id="boxLabelGenerate" type="button">Generar ZPL</button>
            </footer>

            <section class="box-label__panel" id="boxLabelHistoryPanel" hidden aria-labelledby="boxLabelHistoryTitle">
                <header><h2 id="boxLabelHistoryTitle">Historial del folio</h2></header>
                <ul class="box-label__history" id="boxLabelHistory"></ul>
            </section>
        </div>

        <dialog class="box-label__dialog" id="boxLabelTemplatesDialog" aria-labelledby="boxLabelTemplatesTitle"></dialog>
    </main>
</body>
</html>

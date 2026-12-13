<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <title>FoliOS · Plano de cámaras MP</title>
    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @vite(['resources/css/office.css', 'resources/css/office-raw-material-cameras.css', 'resources/js/office-raw-material-cameras.js'])
    @endif
    @include('office.partials.arranque')
</head>
<body>
    <section class="office-access" id="officeAccess" aria-labelledby="mpPlanAccessTitle">
        <div class="office-access__brand">
            <p class="eyebrow">FoliOS · MATERIA PRIMA</p>
            <h1 id="mpPlanAccessTitle">Plano de cámaras MP</h1>
        </div>
        <form class="office-access__form" id="officeLoginForm">
            <h2>Acceso de Oficina</h2>
            <label>Correo electrónico <input name="email" type="email" autocomplete="username" required></label>
            <label>Contraseña <input name="password" type="password" autocomplete="current-password" required></label>
            <p class="form-error" id="officeLoginError" role="alert"></p>
            <button class="primary-button" type="submit">Entrar</button>
        </form>
    </section>

    {{-- Estiba de lotes MP en columnas de bins. Bandas sin pasillos: solo se ve el lote del frente.
         Ver docs/MODULO_MATERIA_PRIMA.md («Plano de estiba de cámaras MP»). --}}
    <main class="office-app is-hidden" id="officeApp" data-folios-workspace="registro">
        <x-office.navigation domain="materia-prima" office="camaras-mp" context="MATERIA PRIMA · CÁMARAS" icon="MP" />

        <div class="mp-plan">
            <x-folios.cabecera-etiqueta area="materia-prima" seccion="Materia Prima" titulo="Plano de cámaras MP" codigo="MP · ESTIBA"
                descripcion="Dónde está cada lote, columna por columna. Las bandas se cargan desde el fondo; un lote detrás de otro queda tapado.">
                <label class="mp-plan__camera">Cámara <select id="mpPlanCamera"></select></label>
                <button class="secondary-button" id="reloadButton" type="button">Actualizar</button>
            </x-folios.cabecera-etiqueta>

            <p class="mp-plan__notice" id="mpPlanNotice" role="status"></p>

            <section class="mp-plan__panel" aria-labelledby="mpPlanGridTitle">
                <header class="mp-plan__panel-head"><h2 id="mpPlanGridTitle">Plano</h2><span id="mpPlanHeight"></span></header>
                <div class="mp-plan__scroll" role="region" aria-label="Plano de la cámara" tabindex="0">
                    <div class="mp-plan__grid" id="mpPlanGrid"></div>
                </div>
            </section>

            <section class="mp-plan__panel" aria-labelledby="mpPlanLotsTitle">
                <header class="mp-plan__panel-head"><h2 id="mpPlanLotsTitle">Lotes en la cámara</h2></header>
                <ul class="mp-plan__lots" id="mpPlanLots"></ul>
            </section>
        </div>

        <dialog class="mp-plan__dialog" id="mpPlaceDialog" aria-labelledby="mpPlaceTitle"></dialog>
    </main>
</body>
</html>

<!DOCTYPE html>
<html lang="es">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="theme-color" content="#07151e">
        <meta name="color-scheme" content="light dark">
        <title>FoliOS · Pantalla de despacho</title>
        @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
            @vite(['resources/css/office.css', 'resources/css/office-dispatch-screen.css', 'resources/js/office-dispatch-screen.js'])
        @endif
        @include('office.partials.arranque')
    </head>
    <body>
        <section class="office-access" id="officeAccess" aria-labelledby="officeAccessTitle">
            <div class="office-access__brand">
                <div class="office-logo" aria-hidden="true">⇥</div>
                <p class="eyebrow">FoliOS · DESPACHO · PANTALLA DE OFICINA</p>
                <h1 id="officeAccessTitle">El despacho del día, a la vista de todo el equipo.</h1>
                <p>Cargas programadas, avance de carguío, andenes, naves y stacking, actualizados cada 15 segundos.</p>
                <div class="feature-row"><span>Solo lectura</span><span>Pantalla completa</span><span>Datos reales</span></div>
            </div>
            <form class="office-access__form" id="officeLoginForm" novalidate>
                <div><p class="eyebrow">ACCESO DE OFICINA</p><h2>Ingresar a la pantalla de despacho</h2></div>
                <label><span>Correo electrónico</span><input name="email" type="email" autocomplete="username" required></label>
                <label><span>Contraseña</span><input name="password" type="password" autocomplete="current-password" required></label>
                <p class="form-error" id="officeLoginError" role="alert"></p>
                <button class="primary-button" type="submit">Ingresar <span>→</span></button>
            </form>
        </section>

        <main class="office-app is-hidden" id="officeApp" data-folios-workspace="expediente">
            <x-office.navigation domain="frigorifico" office="despacho-pantalla" context="FRIGORÍFICO · PT" icon="⇥" />

            <section class="dispatch-screen" id="officeContent" data-mode="off" aria-labelledby="dispatchScreenTitle">
                <header class="dispatch-screen__bar">
                    <div class="dispatch-screen__title">
                        <p>FoliOS · Despacho PT</p>
                        <h1 id="dispatchScreenTitle">Despacho de hoy</h1>
                        <span id="dispatchScreenDate">—</span>
                    </div>
                    <ul class="dispatch-screen__kpis" aria-label="Resumen del día">
                        <li><strong id="dispatchScreenPlanned">—</strong><span>embarques hoy</span></li>
                        <li data-tone="active"><strong id="dispatchScreenLoading">—</strong><span>cargando</span></li>
                        <li data-tone="ok"><strong id="dispatchScreenReady">—</strong><span>listas en andén</span></li>
                        <li data-tone="done"><strong id="dispatchScreenDone">—</strong><span>despachadas</span></li>
                        <li><strong id="dispatchScreenPallets">—</strong><span>pallets cargados</span></li>
                    </ul>
                    <div class="dispatch-screen__clock">
                        <strong id="dispatchScreenClock">--:--</strong>
                        <span id="dispatchScreenFresh" data-stale="true">Sin datos todavía</span>
                    </div>
                    <div class="dispatch-screen__controls">
                        <button type="button" class="secondary-button" id="dispatchScreenToggle" aria-pressed="false">Modo pantalla</button>
                    </div>
                </header>

                <p class="dispatch-screen__stale" id="dispatchScreenStale" role="alert" hidden></p>

                <div class="dispatch-screen__grid">
                    <section class="dispatch-screen__loads" aria-labelledby="dispatchScreenLoadsTitle">
                        <header><h2 id="dispatchScreenLoadsTitle">Cargas del día</h2><span id="dispatchScreenPage" aria-live="off"></span></header>
                        <div class="dispatch-screen__head" aria-hidden="true"><span>Hora</span><span>Embarque · cliente</span><span>Destino</span><span>Nave · stacking</span><span>Contenedor · camión</span><span>Andén</span><span>Carguío</span><span>Estado</span></div>
                        <ol class="dispatch-screen__rows" id="dispatchScreenRows" aria-live="off"></ol>
                    </section>
                    <aside class="dispatch-screen__side">
                        <section class="dispatch-screen__alerts" aria-labelledby="dispatchScreenAlertsTitle">
                            <h2 id="dispatchScreenAlertsTitle">Alertas</h2>
                            <ul id="dispatchScreenAlerts"></ul>
                        </section>
                        <section class="dispatch-screen__sailings" aria-labelledby="dispatchScreenOurTitle">
                            <h2 id="dispatchScreenOurTitle">Naves de nuestros embarques</h2>
                            <ul id="dispatchScreenOurVessels"></ul>
                            <h3 id="dispatchScreenSailingsTitle">Otros zarpes</h3>
                            <ul id="dispatchScreenSailings" aria-labelledby="dispatchScreenSailingsTitle"></ul>
                            <p class="dispatch-screen__note" id="dispatchScreenVesselsNote"></p>
                        </section>
                    </aside>
                </div>
            </section>
        </main>
        <div class="loading is-hidden" id="officeLoading" aria-hidden="true"><span></span><strong id="officeLoadingText">Consultando operación…</strong></div>
        <div class="toast-region" id="officeToasts" aria-live="polite"></div>
    </body>
</html>

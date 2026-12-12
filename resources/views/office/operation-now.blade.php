<!DOCTYPE html>
<html lang="es">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="theme-color" content="#102f43">
        <meta name="color-scheme" content="light dark">
        <title>FoliOS · Operación ahora</title>
        @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
            @vite([
                'resources/css/office.css',
                'resources/css/estiba-ui.css',
                'resources/css/office-operation-now.css',
                'resources/js/office-operation-now.js',
            ])
        @endif
        @include('office.partials.arranque')
    </head>
    <body>
        @php($attentionAreas = ['materia-prima' => 'Materia Prima', 'frigorifico' => 'Frigorífico', 'materiales' => 'Materiales', 'consultas' => 'Consultas', 'gerencia' => 'Gerencia', 'administracion' => 'Administración'])
        <main class="office-app operation-now-app is-hidden" id="operationNowApp">
            <x-office.navigation domain="gerencia" office="operacion-ahora" context="CENTRO DE CONTROL" icon="OA">
                <x-slot:jornada>
                    <span class="estiba-office-workday">Jornada
                        <strong><span id="operationWorkday">Sin consultar</span><span id="operationShift" hidden></span></strong>
                        <small id="operationWorkdayHours" hidden></small>
                    </span>
                </x-slot:jornada>
            </x-office.navigation>

            <div class="operation-now estiba-ui" id="officeContent" data-density="compact">
                <header class="operation-now-command folios-ticket">
                    <div class="operation-now-command__title">
                        <p class="operation-now-eyebrow"><x-folios.gajo area="operacion" :size="17" />Operación ahora · Centro de control</p>
                        <h1>Operación ahora</h1>
                        <p class="operation-now-command__meta">OPN · CONTROL DE PLANTA</p>
                        <x-office.theme-mascots />
                    </div>
                    <div class="operation-now-command__date" aria-label="Fecha y hora operacional">
                        <strong id="operationTime"><span id="operationTimeMinutes">--:--</span><span class="operation-now-command__seconds" id="operationTimeSeconds">:--</span></strong>
                        <span class="operation-now-command__today"><span id="operationDate">—</span> · <span id="operationTimezone">Hora operacional</span></span>
                    </div>
                    <div class="operation-now-command__actions">
                        <x-estiba.button class="operation-now-refresh" id="operationRefresh" data-attention-refresh variant="secondary" aria-describedby="operationDataState">Actualizar</x-estiba.button>
                    </div>
                    <div class="operation-now-command__state" id="operationDataState" hidden>
                        <strong class="operation-now-live" id="operationLiveSignal" data-tone="neutral">
                            <i aria-hidden="true"></i><span id="operationLiveText">Sin consultar</span>
                        </strong>
                        <small id="operationUpdatedAt">Última lectura: —</small>
                    </div>
                </header>

                <nav class="operation-now-tabs" aria-label="Secciones de Operación ahora">
                    <div class="operation-now-tabs__list" role="tablist">
                        <button type="button" class="operation-now-tab" role="tab" id="operationTab-resumen" aria-controls="operationPanel-resumen" aria-selected="true" tabindex="0" data-operation-tab="resumen"><span>Resumen</span></button>
                        <button type="button" class="operation-now-tab" role="tab" id="operationTab-atencion" aria-controls="operationPanel-atencion" aria-selected="false" tabindex="-1" data-operation-tab="atencion"><span>Atención</span><span class="operation-now-tab__badge" data-tab-badge="atencion" data-tone="neutral" hidden></span></button>
                        <button type="button" class="operation-now-tab" role="tab" id="operationTab-recepcion-mp" aria-controls="operationPanel-recepcion-mp" aria-selected="false" tabindex="-1" data-operation-tab="recepcion-mp"><span>Recepción MP</span><span class="operation-now-tab__badge" data-tab-badge="recepcion-mp" data-tone="neutral" hidden></span></button>
                        <button type="button" class="operation-now-tab" role="tab" id="operationTab-validacion-pt" aria-controls="operationPanel-validacion-pt" aria-selected="false" tabindex="-1" data-operation-tab="validacion-pt"><span>Validación PT</span><span class="operation-now-tab__badge" data-tab-badge="validacion-pt" data-tone="neutral" hidden></span></button>
                        <button type="button" class="operation-now-tab" role="tab" id="operationTab-maniobras" aria-controls="operationPanel-maniobras" aria-selected="false" tabindex="-1" data-operation-tab="maniobras"><span>Maniobras</span><span class="operation-now-tab__badge" data-tab-badge="maniobras" data-tone="neutral" hidden></span></button>
                        <button type="button" class="operation-now-tab" role="tab" id="operationTab-plano" aria-controls="operationPanel-plano" aria-selected="false" tabindex="-1" data-operation-tab="plano"><span>Plano</span><span class="operation-now-tab__badge" data-tab-badge="plano" data-tone="neutral" hidden></span></button>
                        <button type="button" class="operation-now-tab" role="tab" id="operationTab-camaras" aria-controls="operationPanel-camaras" aria-selected="false" tabindex="-1" data-operation-tab="camaras"><span>Cámaras</span><span class="operation-now-tab__badge" data-tab-badge="camaras" data-tone="neutral" hidden></span></button>
                        <button type="button" class="operation-now-tab" role="tab" id="operationTab-prefrio" aria-controls="operationPanel-prefrio" aria-selected="false" tabindex="-1" data-operation-tab="prefrio"><span>Prefrío</span><span class="operation-now-tab__badge" data-tab-badge="prefrio" data-tone="neutral" hidden></span></button>
                        <button type="button" class="operation-now-tab" role="tab" id="operationTab-despacho" aria-controls="operationPanel-despacho" aria-selected="false" tabindex="-1" data-operation-tab="despacho"><span>Despacho PT</span><span class="operation-now-tab__badge" data-tab-badge="despacho" data-tone="neutral" hidden></span></button>
                        <button type="button" class="operation-now-tab" role="tab" id="operationTab-calendario" aria-controls="operationPanel-calendario" aria-selected="false" tabindex="-1" data-operation-tab="calendario" hidden><span>Calendario</span><span class="operation-now-tab__badge" data-calendar-badge data-tone="neutral" hidden></span></button>
                        <button type="button" class="operation-now-tab" role="tab" id="operationTab-personal" aria-controls="operationPanel-personal" aria-selected="false" tabindex="-1" data-operation-tab="personal"><span>Personal y equipos</span><span class="operation-now-tab__badge" data-tab-badge="personal" data-tone="neutral" hidden></span></button>
                    </div>
                </nav>

                <div class="operation-now-connection" id="operationConnection" role="status" hidden>
                    <strong id="operationConnectionTitle">Información conservada</strong>
                    <span id="operationConnectionDetail">Se mantiene la última lectura disponible.</span>
                </div>

                <section id="operationSagLotAlerts" role="status" hidden></section>
                <div class="operation-now-workspace" aria-busy="true" id="operationWorkspace">
                    @include('office.partials.operation-now-control')
                    <section class="operation-now-tabpanel operation-now-tabpanel--atencion" role="tabpanel" id="operationPanel-atencion" aria-labelledby="operationTab-atencion" data-operation-panel="atencion" tabindex="0" hidden>
                        <div class="operation-now-attention">
                            <section class="operation-now-panel operation-now-panel--alerts" id="operationAlertsPanel" data-tone="neutral" aria-labelledby="operationAlertsTitle">
                                <header class="operation-now-panel__heading">
                                    <div class="operation-now-panel__title">
                                        <div><h2 id="operationAlertsTitle"><span id="operationAlertCount">—</span> <span id="operationAlertNoun">condiciones abiertas</span></h2><span id="operationAlertBreakdown">Evaluando la lectura vigente…</span></div>
                                    </div>
                                    <div class="operation-now-attention__filters">
                                        <div class="operation-now-filter" role="group" aria-label="Filtrar condiciones por severidad">
                                            <button type="button" data-attention-filter="all" aria-pressed="true">Todas</button>
                                            <button type="button" data-attention-filter="critical" aria-pressed="false">Altas</button>
                                            <button type="button" data-attention-filter="warning" aria-pressed="false">Medias</button>
                                        </div>
                                        <select id="operationAttentionArea" aria-label="Filtrar condiciones por área">
                                            <option value="all">Todas las áreas</option>
                                            @foreach ($attentionAreas as $area => $label)
                                                <option value="{{ $area }}">{{ $label }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                </header>
                                <div class="operation-now-panel__body operation-now-alert-list" id="operationAlertRows"><div class="operation-now-empty">Evaluando condiciones…</div></div>
                            </section>
                            <aside class="operation-now-panel operation-now-sources" aria-labelledby="operationSourcesTitle">
                                <header class="operation-now-panel__heading">
                                    <div class="operation-now-panel__title"><div><h2 id="operationSourcesTitle">Fuentes revisadas</h2><span id="operationSourcesTime">Sin lectura</span></div></div>
                                </header>
                                <ul class="operation-now-sources__list" id="operationSourceRows"><li>Evaluando fuentes…</li></ul>
                                <p class="operation-now-sources__note">Cada condición sale de la lectura vigente y desaparece cuando se resuelve en su módulo.</p>
                            </aside>
                        </div>
                    </section>
                    <section class="operation-now-tabpanel operation-now-tabpanel--maniobras" role="tabpanel" id="operationPanel-maniobras" aria-labelledby="operationTab-maniobras" data-operation-panel="maniobras" tabindex="0" hidden>
                        <section class="operation-now-panel operation-now-panel--planner" id="operationPlannerPanel" data-tone="neutral" aria-labelledby="operationPlannerTitle">
                            <header class="operation-now-panel__heading">
                                <div class="operation-now-panel__title">
                                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 4h16v5H4zM4 15h7v5H4zM15 15h5v5h-5zM8 9v3h9v3M8 12H7v3"/></svg>
                                    <div><h2 id="operationPlannerTitle">Puesto de mando del planificador</h2><span>Qué ordena el planificador y qué ocurre en planta</span></div>
                                </div>
                                <div class="operation-now-panel__tools operation-now-planner__signals">
                                    <strong class="operation-now-planner__cycle" id="plannerCycleMeta">Consultando ciclo…</strong>
                                    <button class="operation-now-planner__compare" id="plannerComparisonOpen" type="button" disabled>Comparar ciclo</button>
                                    <button class="operation-now-planner__compare operation-now-planner__release" id="plannerReleaseAllOpen" type="button" hidden>Liberar todas las maniobras</button>
                                    <span class="operation-now-planner__badge" id="plannerModeSignal" data-tone="neutral">Modo —</span>
                                    <span class="operation-now-planner__badge" id="plannerFreshnessSignal" data-tone="neutral">Vigencia —</span>
                                    <span class="operation-now-planner__badge" id="plannerHealthSignal" data-tone="neutral">Salud —</span>
                                </div>
                            </header>
                            <div class="operation-now-panel__body operation-now-planner">
                                <div class="operation-now-planner__process-alert" id="plannerProcessAlert" role="status" aria-live="polite" hidden></div>
                                <dl class="operation-now-planner__context" aria-label="Configuración vigente del planificador">
                                    <div><dt>Cámaras dirigidas</dt><dd id="plannerRollout">—</dd></div>
                                    <div><dt>Maniobras simultáneas</dt><dd id="plannerCapacity">—</dd></div>
                                </dl>
                                <dl class="operation-now-planner__summary" aria-label="Decisiones del ciclo vigente">
                                    <div data-decision="en_ejecucion"><dt>En curso</dt><dd id="plannerRunningCount">0</dd></div>
                                    <div data-decision="pausada"><dt>Pausadas</dt><dd id="plannerPausedCount">0</dd></div>
                                    <div data-decision="sin_objetivo"><dt>Pallets sin ubicación ni objetivo</dt><dd id="plannerUnpositionedCount">0</dd></div>
                                    <div data-decision="seleccionada"><dt>Listas para tomar</dt><dd id="plannerSelectedCount">0</dd></div>
                                    <div data-decision="alternativa"><dt>En espera</dt><dd id="plannerAlternativeCount">0</dd></div>
                                    <div data-decision="excluida_conflicto"><dt>Bloqueadas por otra</dt><dd id="plannerConflictCount">0</dd></div>
                                    <div data-decision="fuera_rollout"><dt>Sin planificador</dt><dd id="plannerRolloutCount">0</dd></div>
                                    <div data-decision="sin_destino"><dt>Sin destino posible</dt><dd id="plannerNoDestinationCount">0</dd></div>
                                </dl>
                                <div class="operation-now-planner__risks" id="plannerRiskRows" aria-label="Riesgos físicos actuales"><span>Evaluando riesgos…</span></div>
                                <div class="operation-now-table-scroll operation-now-planner__decisions">
                                    <table class="operation-now-table operation-now-table--planner">
                                        <caption class="office-visually-hidden">Decisiones de arbitraje del ciclo operacional vigente</caption>
                                        <thead><tr><th scope="col">Orden / situación</th><th scope="col">Maniobra</th><th scope="col">Estado / progreso</th><th scope="col">Movimiento actual</th><th scope="col">Responsable</th><th scope="col">Motivo</th></tr></thead>
                                        <tbody id="plannerDecisionRows"><tr><td colspan="6"><div class="operation-now-empty">Consultando planificador…</div></td></tr></tbody>
                                    </table>
                                </div>
                                {{-- Parámetros de despliegue: útiles para administración, ruido para supervisión. --}}
                                <details class="operation-now-planner__technical" id="plannerTechnical" hidden>
                                    <summary>Detalle técnico</summary>
                                    <dl>
                                        <div><dt>Modo</dt><dd id="plannerTechnicalMode">—</dd></div>
                                        <div><dt>Cálculo</dt><dd id="plannerCompute">—</dd></div>
                                        <div><dt>Horizonte</dt><dd id="plannerHorizon">—</dd></div>
                                    </dl>
                                </details>
                            </div>
                        </section>
                    </section>
                    <section class="operation-now-tabpanel operation-now-tabpanel--plano" role="tabpanel" id="operationPanel-plano" aria-labelledby="operationTab-plano" data-operation-panel="plano" tabindex="0" hidden>
                        <section class="operation-now-panel operation-now-panel--facility" aria-labelledby="operationFacilityTitle">
                            <header class="operation-now-panel__heading">
                                <div class="operation-now-panel__title">
                                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 21h18M5 21V9l7-5 7 5v12M9 21v-5h6v5"/></svg>
                                    <div><h2 id="operationFacilityTitle">Vista de planta</h2><span id="operationFacilitySubtitle">Plano físico y estado en vivo de la planta</span></div>
                                </div>
                                <div class="operation-now-panel__tools operation-now-map-tools">
                                    <span class="operation-now-map-status" id="operationFacilityStatus">Cargando plano…</span>
                                    <button class="operation-now-map-button" id="operationMapZoomOut" type="button" title="Alejar plano" aria-label="Alejar plano">−</button>
                                    <strong id="operationMapZoomLabel">100 %</strong>
                                    <button class="operation-now-map-button" id="operationMapZoomIn" type="button" title="Acercar plano" aria-label="Acercar plano">+</button>
                                    <button class="operation-now-map-action" id="operationMapExpand" type="button">Ampliar</button>
                                    <button class="operation-now-map-action operation-now-map-action--primary" id="operationMapEdit" type="button" hidden>Editar plano</button>
                                </div>
                            </header>
                            <div class="operation-now-panel__body operation-now-facility plant-view">
                                <aside class="plant-legend" aria-label="Leyenda del plano">
                                    <strong>Recintos</strong>
                                    <span data-legend="camara">Cámara</span>
                                    <span data-legend="tunel">Túnel prefrío</span>
                                    <span data-legend="anden">Muelle / andén</span>
                                    <span data-legend="repa">REPA</span>
                                    <span data-legend="recepcion_mp">Recepción MP</span>
                                    <span data-legend="materiales">Materiales</span>
                                    <span data-legend="pasillo">Pasillo</span>
                                    <span data-legend="no_operativo">No operativo</span>
                                    <span data-legend="acceso">Acceso / puerta</span>
                                    <strong>En la cámara</strong>
                                    <span data-legend="equipo">Equipo móvil</span>
                                    <span data-legend="personal">Personal</span>
                                    <strong>Ocupación</strong>
                                    <span data-legend="success">Bajo 70 %</span>
                                    <span data-legend="warning">70 a 90 %</span>
                                    <span data-legend="critical">Sobre 90 %</span>
                                    <span data-legend="mantencion">Mantención</span>
                                </aside>
                                <div class="operation-now-map-viewport" id="operationFacilityViewport">
                                    <div class="operation-now-map-stage plant-stage" id="operationFacilityMap"><div class="operation-now-empty">Preparando vista operacional…</div></div>
                                </div>
                                <aside class="operation-now-plant-sheet" id="operationPlantSheet" aria-labelledby="operationPlantSheetTitle">
                                    <h3 id="operationPlantSheetTitle">Ficha del recinto</h3>
                                    <div class="operation-now-plant-sheet__body" id="operationPlantSheetBody" aria-live="polite">
                                        <p class="operation-now-plant-sheet__hint">Selecciona un recinto en el plano para ver su estado, sus alertas y quién trabaja ahí.</p>
                                    </div>
                                </aside>
                            </div>
                        </section>
                        <p class="operation-now-tabpanel__note">El plano conserva la geometría guardada y superpone el estado vivo de cada recinto.</p>
                    </section>
                    <section class="operation-now-tabpanel operation-now-tabpanel--camaras" role="tabpanel" id="operationPanel-camaras" aria-labelledby="operationTab-camaras" data-operation-panel="camaras" tabindex="0" hidden>
                        <section class="operation-now-panel operation-now-panel--cameras" aria-labelledby="operationCamerasTitle">
                            <header class="operation-now-panel__heading">
                                <div class="operation-now-panel__title">
                                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 20V8l8-4 8 4v12M8 20v-6h8v6M9 9h.01M15 9h.01"/></svg>
                                    <div><h2 id="operationCamerasTitle">Cámaras</h2><span>Ocupación y estado ambiental</span></div>
                                </div>
                                <div class="operation-now-panel__tools"><strong class="operation-now-panel__summary" id="cameraPanelSummary">—</strong><a href="/oficina/frigorifico/camaras">Ver detalle <span aria-hidden="true">→</span></a></div>
                            </header>
                            <div class="operation-now-panel__body operation-now-table-scroll">
                                <table class="operation-now-table operation-now-table--cameras">
                                    <caption class="office-visually-hidden">Ocupación y control ambiental de cámaras de producto terminado</caption>
                                    <thead><tr><th scope="col">Cámara</th><th scope="col">Ocupación</th><th scope="col">T° actual</th><th scope="col">Control</th></tr></thead>
                                    <tbody id="operationCameraRows"><tr><td colspan="4"><div class="operation-now-empty">Consultando cámaras…</div></td></tr></tbody>
                                </table>
                            </div>
                        </section>
                    </section>
                    <section class="operation-now-tabpanel operation-now-tabpanel--prefrio" role="tabpanel" id="operationPanel-prefrio" aria-labelledby="operationTab-prefrio" data-operation-panel="prefrio" tabindex="0" hidden>
                        <section class="operation-now-panel operation-now-panel--precooling" aria-labelledby="operationPrecoolingTitle">
                            <header class="operation-now-panel__heading">
                                <div class="operation-now-panel__title">
                                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m12 2 1.5 5.5L18 4l-1.5 5.5L22 8l-4.5 3.5L22 14l-5.5-1.5L18 18l-4.5-3.5L12 22l-1.5-7.5L6 18l1.5-5.5L2 14l4.5-2.5L2 8l5.5 1.5L6 4l4.5 3.5L12 2Z"/></svg>
                                    <div><h2 id="operationPrecoolingTitle">Prefrío</h2><span>Estado, progreso y producto</span></div>
                                </div>
                                <div class="operation-now-panel__tools"><strong class="operation-now-panel__summary" id="precoolingPanelSummary">—</strong><a href="/oficina/prefrio">Ver detalle <span aria-hidden="true">→</span></a></div>
                            </header>
                            <div class="operation-now-panel__body operation-now-table-scroll">
                                <table class="operation-now-table operation-now-table--precooling">
                                    <caption class="office-visually-hidden">Estado, progreso temporal y producto de los túneles de Prefrío</caption>
                                    <thead><tr><th scope="col">Túnel</th><th scope="col">Estado</th><th scope="col">Progreso</th><th scope="col">Producto</th></tr></thead>
                                    <tbody id="operationTunnelList"><tr><td colspan="4"><div class="operation-now-empty">Consultando túneles…</div></td></tr></tbody>
                                </table>
                            </div>
                        </section>
                        <p class="operation-now-tabpanel__note">Los avances de prefrío representan tiempo transcurrido, no progreso térmico.</p>
                    </section>
                    <section class="operation-now-tabpanel operation-now-tabpanel--despacho" role="tabpanel" id="operationPanel-despacho" aria-labelledby="operationTab-despacho" data-operation-panel="despacho" tabindex="0" hidden>
                        <section class="operation-now-panel operation-now-panel--dispatch" aria-labelledby="operationDispatchTitle">
                            <header class="operation-now-panel__heading">
                                <div class="operation-now-panel__title">
                                    <x-folios.gajo area="frigorifico" :size="30" />
                                    <div><h2 id="operationDispatchTitle">Despacho PT</h2><span>Separación y carguío por carga e instructivo</span></div>
                                </div>
                                <ul class="operation-now-dispatch__metrics" id="dispatchPanelSummary" aria-label="Estado de las cargas">
                                    <li><strong id="dispatchActiveCount">—</strong> <span id="dispatchActiveLabel">activas</span></li>
                                    <li><strong id="dispatchLoadingCount">—</strong> <span>cargando</span></li>
                                    <li><strong id="dispatchReadyCount">—</strong> <span id="dispatchReadyLabel">listas para cerrar</span></li>
                                </ul>
                            </header>
                            <ul class="operation-now-dispatch__legend folios-pallet-key" aria-label="Leyenda de pallets">
                                <li><i data-cell="done" aria-hidden="true"></i>Hecho</li>
                                <li><i data-cell="dock" aria-hidden="true"></i>En andén, por subir</li>
                                <li><i data-cell="pending" aria-hidden="true"></i>Por hacer</li>
                                <li class="operation-now-dispatch__legend-note">una celda por pallet</li>
                            </ul>
                        </section>
                        <div class="operation-now-dispatch__loads" id="operationDispatchRows">
                            <div class="operation-now-empty">Consultando cargas…</div>
                        </div>
                        <a class="operation-now-dispatch__status" href="/oficina/frigorifico/despacho/estatus">Ver estatus de despacho <span aria-hidden="true">→</span></a>
                        <section class="operation-now-panel operation-now-panel--reentry" aria-labelledby="operationReentryTitle">
                            <header class="operation-now-panel__heading">
                                <div class="operation-now-panel__title">
                                    <x-folios.gajo area="frigorifico" :size="30" />
                                    <div><h2 id="operationReentryTitle">Reingresos a cámara</h2><span>Pallets que salieron por una carga cancelada, cambiada o retornada</span></div>
                                </div>
                                <div class="operation-now-panel__tools"><strong class="operation-now-panel__summary" id="reentryPanelSummary">—</strong></div>
                            </header>
                            <div class="operation-now-reentry__empty" id="operationReentryEmpty" hidden></div>
                            <div class="operation-now-panel__body operation-now-table-scroll" id="operationReentryTable">
                                <table class="operation-now-table operation-now-table--reentry">
                                    <caption class="office-visually-hidden">Pallets pendientes de volver a una posición de cámara</caption>
                                    <thead><tr><th scope="col">Folio</th><th scope="col">Origen</th><th scope="col">Espera</th><th scope="col">Temperatura</th><th scope="col">Tarea</th></tr></thead>
                                    <tbody id="operationReentryRows"><tr><td colspan="5"><div class="operation-now-empty">Consultando reingresos…</div></td></tr></tbody>
                                </table>
                            </div>
                        </section>
                        <p class="operation-now-tabpanel__note">Separación: pallets acopiados juntos en la banda designada o ya en andén. Cargados: pallets leídos al subir al camión. La temperatura de pulpa del reingreso es un registro interno opcional.</p>
                    </section>
                    <section class="operation-now-tabpanel operation-now-tabpanel--calendario" role="tabpanel" id="operationPanel-calendario" aria-labelledby="operationTab-calendario" data-operation-panel="calendario" tabindex="0" hidden>
                        <section class="operation-now-panel dispatch-calendar" aria-labelledby="dispatchCalendarTitle">
                            <header class="operation-now-panel__heading dispatch-calendar__heading">
                                <div class="operation-now-panel__title">
                                    <x-folios.gajo area="frigorifico" :size="30" />
                                    <div><h2 id="dispatchCalendarTitle">Calendario de despacho</h2><span>Embarques programados, avance de carga y zarpes de las naves</span></div>
                                </div>
                                <div class="dispatch-calendar__tools">
                                    <div class="dispatch-calendar__view" role="group" aria-label="Vista">
                                        <button type="button" class="secondary-button" data-calendar-view="semana" aria-pressed="true">Semana</button>
                                        <button type="button" class="secondary-button" data-calendar-view="dia" aria-pressed="false">Día</button>
                                    </div>
                                    <div class="dispatch-calendar__nav" role="group" aria-label="Fechas">
                                        <button type="button" class="secondary-button" data-calendar-move="-1" aria-label="Anterior">‹</button>
                                        <button type="button" class="secondary-button" data-calendar-move="0">Hoy</button>
                                        <button type="button" class="secondary-button" data-calendar-move="1" aria-label="Siguiente">›</button>
                                    </div>
                                    <strong class="dispatch-calendar__range" id="dispatchCalendarRange" aria-live="polite">—</strong>
                                    <a class="secondary-button" href="/oficina/frigorifico/despacho/pantalla" target="_blank" rel="noopener">Pantalla de oficina ↗</a>
                                </div>
                            </header>
                            <p class="dispatch-calendar__status" id="dispatchCalendarStatus" role="status"></p>
                            <section class="dispatch-calendar__alerts" id="dispatchCalendarAlerts" aria-label="Alertas de embarques" hidden></section>
                            <div class="dispatch-calendar__week" id="dispatchCalendarWeek" data-view="semana" aria-busy="true"></div>
                            <section class="dispatch-calendar__loose" id="dispatchCalendarLoose" aria-label="Cargas activas sin embarque en estas fechas" hidden></section>
                        </section>
                    </section>
                    <section class="operation-now-tabpanel operation-now-tabpanel--personal" role="tabpanel" id="operationPanel-personal" aria-labelledby="operationTab-personal" data-operation-panel="personal" tabindex="0" hidden>
                        <div class="operation-now-personal">
                        <section class="operation-now-panel operation-now-panel--operators" aria-labelledby="operationOperatorsTitle">
                            <header class="operation-now-panel__heading">
                                <div class="operation-now-panel__title">
                                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2M9 11a4 4 0 1 0 0-8M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                                    <div><h2 id="operationOperatorsTitle">Camareros activos</h2><span>Ubicación, labor y disponibilidad</span></div>
                                </div>
                                <div class="operation-now-panel__tools">
                                    <a class="operation-now-pin-button" href="/oficina/frigorifico/labores-turno" id="operationShiftDutiesOpen" hidden>Labores por turno</a>
                                    <strong class="operation-now-panel__count" id="operatorPanelCount">—</strong>
                                    <span id="operatorAvailableCount" class="operation-now-availability-count">Disponibles: —</span>
                                    <button type="button" class="operation-now-pin-button" id="operationPinsOpen" hidden>PIN de operadores</button>
                                </div>
                            </header>
                            <p class="operation-now-availability-notice" id="operatorAvailabilityNotice" role="status" aria-live="polite">Consultando disponibilidad…</p>
                            <div class="operation-now-panel__body operation-now-operator-list" id="operationOperatorList"><div class="operation-now-empty">Consultando sesiones…</div></div>
                        </section>
                        <section class="operation-now-panel operation-now-panel--verifications" aria-labelledby="operationVerificationsTitle">
                            <header class="operation-now-panel__heading">
                                <div class="operation-now-panel__title"><div><h2 id="operationVerificationsTitle">Revisión de turno</h2><span>Conteo cíclico por camarero, sin bloqueo operacional</span></div></div>
                                <strong class="operation-now-panel__summary" id="operationVerificationSummary">—</strong>
                            </header>
                            <div class="operation-now-panel__body operation-now-table-scroll">
                                <table class="operation-now-table"><thead><tr><th scope="col">Camarero</th><th scope="col">Avance</th><th scope="col">Estado</th><th scope="col">Plazo</th></tr></thead>
                                    <tbody id="operationVerificationRows"><tr><td colspan="4">Consultando rondas…</td></tr></tbody></table>
                            </div>
                        </section>
                            <section class="operation-now-panel operation-now-syncbar" aria-labelledby="operationSyncTitle">
                                <header class="operation-now-panel__heading">
                                    <div class="operation-now-panel__title"><div><h2 id="operationSyncTitle">Equipos hoy</h2><span>Operaciones recibidas desde tablets y PDA durante la jornada</span></div></div>
                                </header>
                                <dl class="operation-now-syncbar__metrics" aria-label="Sincronizaciones de hoy">
                                    <div data-sync="aceptada"><dt>Aceptadas</dt><dd id="syncAccepted">0</dd></div>
                                    <div data-sync="pendiente"><dt>Pendientes</dt><dd id="syncPending">0</dd></div>
                                    <div data-sync="procesando"><dt>Procesando</dt><dd id="syncProcessing">0</dd></div>
                                    <div data-sync="rechazada"><dt>Rechazadas</dt><dd id="syncRejected">0</dd></div>
                                    <div data-sync="conflicto"><dt>Conflictos</dt><dd id="syncConflict">0</dd></div>
                                </dl>
                                <div class="operation-now-syncbar__latest">
                                    <span>Última operación recibida</span>
                                    <strong class="operation-now-command__latest" id="syncLatestOperation">Sin actividad registrada</strong>
                                    <small class="operation-now-command__latest-context" id="syncLatestContext">Esperando evidencia de dispositivos</small>
                                </div>
                            </section>
                        </div>
                    </section>
                </div>
            </div>

            <div class="operation-now-loading is-hidden" id="operationLoading" aria-hidden="true"><span aria-hidden="true"></span><strong id="operationLoadingText">Consultando la operación…</strong></div>
            <div class="toast-region" id="operationToasts" aria-live="polite"></div>

            <dialog class="operation-supervision" id="operationReleaseAllDialog" aria-labelledby="operationReleaseAllTitle"></dialog>

            <dialog class="operation-supervision" id="operationSupervisionDialog" aria-labelledby="operationSupervisionTitle">
                <article class="operation-supervision__surface">
                    <header class="operation-supervision__header">
                        <div><p>SUPERVISIÓN OPERACIONAL</p><h2 id="operationSupervisionTitle">Detalle de maniobra</h2><span>Explicación, evidencia física e intervenciones autorizadas</span></div>
                        <button type="button" id="operationSupervisionClose" aria-label="Cerrar detalle de maniobra">Cerrar</button>
                    </header>
                    <div class="operation-supervision__content" id="operationSupervisionContent">
                        <div class="operation-now-empty">Selecciona una maniobra para revisar su detalle.</div>
                    </div>
                </article>
            </dialog>

            <dialog class="operation-cycle-comparison operation-pin-panel" id="operationPinsDialog" aria-labelledby="operationPinsTitle">
                <article class="operation-cycle-comparison__surface">
                    <header class="operation-cycle-comparison__header" data-estiba-contrast="navy">
                        <div><p>SUPERVISIÓN DE TURNO</p><h2 id="operationPinsTitle">PIN de operadores</h2><span>Restablecer deja al operador sin PIN: lo vuelve a crear en la tablet al iniciar su próxima tarea.</span></div>
                        <button type="button" id="operationPinsClose" aria-label="Cerrar PIN de operadores">Cerrar</button>
                    </header>
                    <div class="operation-cycle-comparison__content" id="operationPinsContent">
                        <div class="operation-now-empty">Cargando operadores…</div>
                    </div>
                </article>
            </dialog>

            <dialog class="operation-cycle-comparison" id="operationCycleComparisonDialog" aria-labelledby="operationCycleComparisonTitle">
                <article class="operation-cycle-comparison__surface">
                    <header class="operation-cycle-comparison__header" data-estiba-contrast="navy">
                        <div><p>HISTORIAL DEL PLANIFICADOR</p><h2 id="operationCycleComparisonTitle">Comparar ciclos</h2><span>Qué cambió y por qué respecto de la evaluación anterior</span></div>
                        <button type="button" id="operationCycleComparisonClose" aria-label="Cerrar comparación de ciclos">Cerrar</button>
                    </header>
                    <div class="operation-cycle-comparison__content" id="operationCycleComparisonContent">
                        <div class="operation-now-empty">Selecciona comparar para revisar el historial inmediato.</div>
                    </div>
                </article>
            </dialog>

            <dialog class="operation-map-dialog" id="operationMapDialog" aria-labelledby="operationMapDialogTitle">
                <div class="operation-map-dialog__shell">
                    <header class="operation-map-dialog__header">
                        <div><p>PLANTA PRINCIPAL</p><h2 id="operationMapDialogTitle">Plano operacional</h2><span id="operationMapDialogHint">Vista ampliada de recintos y estados</span></div>
                        <div class="operation-map-dialog__actions">
                            <button class="operation-now-map-button" id="operationEditorZoomOut" type="button" aria-label="Alejar plano">−</button>
                            <strong id="operationEditorZoomLabel">100 %</strong>
                            <button class="operation-now-map-button" id="operationEditorZoomIn" type="button" aria-label="Acercar plano">+</button>
                            <button class="operation-now-map-action" id="operationMapClose" type="button">Cerrar</button>
                            <button class="operation-now-map-action operation-now-map-action--primary" id="operationMapSave" type="button" hidden>Guardar plano</button>
                        </div>
                    </header>
                    <div class="operation-map-editor" id="operationMapEditor">
                        <aside class="operation-map-catalog" id="operationMapCatalog" hidden>
                            <div class="operation-map-template">
                                <strong>PLANO BASE</strong>
                                <span>Plano de instalaciones Agrorosario 2026-2027, norte arriba. Reemplaza el borrador; nada se guarda hasta pulsar «Guardar plano».</span>
                                <button type="button" id="operationMapTemplate">Cargar plano base</button>
                                <div class="operation-map-template__report" id="operationMapTemplateReport" role="status" hidden></div>
                            </div>
                            <label class="operation-map-format">FORMATO DEL PLANO
                                <select id="operationMapProportion">
                                    <option value="1.7778">Apaisado 16:9</option>
                                    <option value="1.3333">Apaisado 4:3</option>
                                    <option value="1">Cuadrado</option>
                                    <option value="0.8">Vertical 4:5</option>
                                    <option value="0.75">Vertical 3:4</option>
                                </select>
                            </label>
                            <div class="operation-map-catalog__heading"><strong>RECINTOS DISPONIBLES</strong><span>Selecciona para incorporar</span></div>
                            <div class="operation-map-catalog__items" id="operationMapCatalogItems"></div>
                            <form class="operation-map-zone-form" id="operationMapZoneForm">
                                <strong>DIBUJAR ÁREA</strong>
                                <label>Nombre<input id="operationMapZoneName" maxlength="100" placeholder="Ej. Patio de recepción" required></label>
                                <label>Tipo<select id="operationMapZoneType"><option value="repa">REPA (buffer en vivo)</option><option value="recepcion_mp">Recepción MP (en vivo)</option><option value="materiales">Materiales</option><option value="packing">Packing</option><option value="bodega">Bodega</option><option value="pasillo">Pasillo (circulación)</option><option value="no_operativo">No operativo (sin tránsito)</option><option value="patio">Patio</option><option value="oficina">Oficina</option><option value="muelle">Muelle</option><option value="otro">Otro</option></select></label>
                                <button type="submit">Agregar área</button>
                            </form>
                            <div class="operation-map-network" id="operationMapNetworkSummary" data-tone="neutral"><strong>RED DE LA PLANTA</strong><span>Sin conexiones</span></div>
                            <div class="operation-map-help"><strong>Cómo editar</strong><span>Arrastra para mover. Usa la esquina inferior para redimensionar. Selecciona un recinto para rotarlo o quitarlo.</span><strong>Conexiones</strong><span>Selecciona un recinto o pasillo, pulsa «Conectar con…» y elige el elemento vecino. Ambos deben compartir un borde: la puerta se dibuja en ese borde.</span></div>
                        </aside>
                        <main class="operation-map-dialog__viewport" id="operationEditorViewport">
                            <div class="operation-now-map-stage operation-now-map-stage--editor plant-stage" id="operationEditorStage"></div>
                        </main>
                        <aside class="operation-map-inspector" id="operationMapInspector" hidden>
                            <strong>ELEMENTO SELECCIONADO</strong>
                            <span id="operationMapSelectionName">Ninguno</span>
                            <label class="operation-map-inspector__reference" id="operationMapReferenceField" hidden>Recinto en FoliOS
                                <select id="operationMapReference"></select>
                            </label>
                            <div><button id="operationMapRotate" type="button">Rotar 90°</button><button id="operationMapRemove" type="button">Quitar</button></div>
                            <button class="operation-map-inspector__connect" id="operationMapConnect" type="button" aria-pressed="false">Conectar con…</button>
                            <strong>CONEXIONES</strong>
                            <ul class="operation-map-inspector__connections" id="operationMapConnectionList"></ul>
                        </aside>
                    </div>
                </div>
            </dialog>
        </main>
    </body>
</html>

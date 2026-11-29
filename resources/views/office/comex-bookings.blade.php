<!DOCTYPE html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="theme-color" content="#07151e"><meta name="color-scheme" content="light dark"><title>FoliOS · Bookings COMEX</title>
@if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
@vite(['resources/css/office.css', 'resources/css/office-comex.css', 'resources/js/office-comex-bookings.js'])
@endif
@include('office.partials.arranque')</head><body>@include('office.partials.comex-commercial-access')
<main class="office-app is-hidden" id="officeApp" data-folios-workspace="expediente">
    <x-office.navigation domain="administracion" office="comex-bookings" context="ADMINISTRACIÓN · COMEX" icon="⚓" />
    <section class="cx-workspace">
        <header class="cx-heading" data-folios-masthead>
            <div><p class="eyebrow">COMEX · RESERVAS MARÍTIMAS</p><h1>Bookings y contenedores</h1><p>Cantidades comerciales por contenedor y evidencia de los despachos vinculados.</p></div>
            <div class="cx-acciones">
                <button type="button" class="secondary-button" id="cbSearchItineraries" hidden>Itinerarios en línea</button>
                <button type="button" class="primary-button" id="cbNew" hidden>Nuevo booking</button>
            </div>
        </header>
        <section class="panel cx-panel cx-booking-register" data-folios-register>
            <form id="cbSearch" class="cx-filters cx-filters--una" data-folios-toolbar>
                <label><span>Código de booking</span><input name="buscar" type="search" maxlength="100"></label>
                <button type="submit" class="secondary-button">Buscar</button>
            </form>
            <div id="cbRows" class="cx-table-scroll"></div>
            <div class="cx-booking-register__footer">
                <p id="ccMessage" class="cx-status" role="status">Cargando…</p>
                <div id="cbPages" class="cx-acciones"></div>
            </div>
        </section>
    </section>
</main>
<dialog id="cbEdit" class="cx-dialog cx-dialog--ancho"><form id="cbForm"><header class="cx-dialog__heading"><h2>Reserva marítima</h2><button type="button" data-cc-close class="cx-dialog__close" aria-label="Cerrar">×</button></header><div class="cx-form">
<label><span>Código permanente del booking</span><input name="codigo" maxlength="80" required></label><label><span>Gestión configurada</span><select name="gestion"><option value="servicio">Servicio</option><option value="propia">Exportación propia</option></select></label><div id="cbClient" class="cx-form__wide"></div><div id="cbNaviera"></div><div id="cbForwarder"></div><div id="cbOrigen"></div><div id="cbDestino"></div>
<label><span>Nave</span><input name="nave" maxlength="120" required></label><label><span>Viaje</span><input name="viaje" maxlength="80" required></label>
@foreach (['fecha_salida' => ['Salida estimada', 'date'], 'fecha_llegada' => ['Llegada estimada', 'date'], 'cutoff_fisico' => ['Cutoff físico local', 'datetime-local'], 'cutoff_documental' => ['Cutoff documental local', 'datetime-local']] as $name => $field)
<label><span>{{ $field[0] }}</span><input name="{{ $name }}" type="{{ $field[1] }}" required></label>
@endforeach
<label><span>Zona horaria de los cutoffs</span><input name="zona_horaria" placeholder="America/Santiago" maxlength="80" required></label><label><span>Respaldo de la reserva</span><textarea name="respaldo" minlength="10" maxlength="1000" required></textarea></label><fieldset class="cx-form__wide"><legend>Contenedores previstos</legend><p>La referencia interna permite planificar antes de conocer el número. El formato ingresado no acredita registro BIC ni verificación oficial.</p><div id="cbContainers"></div><button type="button" id="cbAddContainer" class="secondary-button">Agregar contenedor</button></fieldset><label id="cbReason"><span>Motivo de modificación</span><textarea name="motivo" minlength="10" maxlength="1000"></textarea></label><p class="form-error cx-form__wide" data-cc-error role="alert"></p></div><footer class="cx-dialog__actions"><button type="submit" class="primary-button">Guardar borrador</button></footer></form></dialog>
<dialog id="cbDetail" class="cx-dialog cx-dialog--ancho"><header class="cx-dialog__heading"><h2 id="cbTitle">Booking</h2><button type="button" data-cc-close class="cx-dialog__close" aria-label="Cerrar">×</button></header><div class="cx-dialog__body"><p id="cbState" class="cx-status"></p><div id="cbActions" class="cx-acciones"></div><div id="cbHeader"></div><h3>Contenedores y cantidades acordadas</h3><div id="cbAssignments" class="cx-table-scroll"></div><h3>Despachos operativos vinculados</h3><p>La evidencia capturada conserva el estado observado al vincular; el estado actual se consulta al abrir o actualizar.</p><button type="button" id="cbRefresh" class="secondary-button">Actualizar estado operativo</button><div id="cbLinks" class="cx-table-scroll"></div><details><summary>Historial de decisiones</summary><div id="cbHistory"></div><div id="cbHistoryPages" class="cx-acciones"></div></details></div></dialog>
<dialog id="cbItinerary" class="cx-dialog cx-dialog--ancho">
    <header class="cx-dialog__heading">
        <h2>Itinerarios en línea</h2>
        <button type="button" data-cc-close class="cx-dialog__close" aria-label="Cerrar">×</button>
    </header>
    <div class="cx-dialog__body">
        <p id="cbItineraryRoute" hidden></p>
        <form id="cbItineraryForm" class="cx-form">
            <div id="cbItineraryDestination" class="cx-form__wide" hidden></div>
            <p id="cbItineraryCatalogStatus" class="cx-form__wide" role="status" hidden>Se está usando el catálogo de puertos incluido con FoliOS.</p>
            <label><span>Carga disponible desde</span><input name="desde" type="date" required></label>
            <label><span>Buscar zarpes hasta</span><input name="hasta" type="date" required></label>
            <fieldset class="cx-form__wide">
                <legend>Puertos para buscar alternativas al mismo destino</legend>
                <div class="cx-casillas">
                    @foreach (\App\Comex\Comercial\ItinerariosPublicos::PUERTOS as $codigo => $nombre)
                        <label><input type="checkbox" name="puertos" value="{{ $codigo }}" @checked(in_array($codigo, ['CLSAI', 'CLVAP']))><span>{{ $nombre }}</span></label>
                    @endforeach
                </div>
            </fieldset>
            <div class="cx-form__wide">
                <button type="submit" class="primary-button">Consultar itinerarios</button>
                <p id="cbItineraryStatus" class="cx-status" role="status"></p>
                <p class="form-error" data-cc-error role="alert"></p>
            </div>
        </form>
        <div id="cbItineraryResults"></div>
    </div>
</dialog>
<dialog id="cbAction" class="cx-dialog"><form id="cbActionForm"><header class="cx-dialog__heading"><h2 id="cbActionTitle">Acción del booking</h2><button type="button" data-cc-close class="cx-dialog__close" aria-label="Cerrar">×</button></header><div class="cx-form"><div id="cbActionFields" class="cx-form__wide"></div><label class="cx-form__wide"><span>Motivo y respaldo</span><textarea name="motivo" minlength="10" maxlength="1000" required></textarea></label><p class="form-error cx-form__wide" data-cc-error role="alert"></p></div><footer class="cx-dialog__actions"><button type="submit" class="primary-button">Confirmar acción</button></footer></form></dialog></body></html>

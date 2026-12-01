<!DOCTYPE html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="theme-color" content="#07151e"><meta name="color-scheme" content="light dark"><title>FoliOS · Itinerarios COMEX</title>
@if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
@vite(['resources/css/office.css', 'resources/css/office-comex.css', 'resources/js/office-comex-itinerarios.js'])
@endif
@include('office.partials.arranque')</head><body>@include('office.partials.comex-commercial-access')
<main class="office-app is-hidden" id="officeApp" data-folios-workspace="expediente">
    <x-office.navigation domain="administracion" office="comex-itinerarios" context="ADMINISTRACIÓN · COMEX" icon="⚓" />
    <section class="cx-workspace">
        <header class="cx-heading" data-folios-masthead>
            <div><p class="eyebrow">COMEX · ITINERARIOS NAVIEROS</p><h1>Itinerarios y stacking</h1><p>Salidas desde Chile armadas con los PDF de itinerarios y de stacking de tus forwarders, con la recepción de carga al momento de consultar.</p></div>
        </header>
        <nav class="cx-tabs" role="tablist" aria-label="Secciones de itinerarios">
            <button type="button" role="tab" id="ciTabBuscar" data-ci-tab="buscar" aria-controls="ciBuscar" aria-selected="true">Buscar salidas</button>
            <button type="button" role="tab" id="ciTabDestinos" data-ci-tab="destinos" aria-controls="ciDestinos" aria-selected="false">Destinos</button>
            <button type="button" role="tab" id="ciTabServicios" data-ci-tab="servicios" aria-controls="ciServicios" aria-selected="false">Servicios</button>
            <button type="button" role="tab" id="ciTabFuentes" data-ci-tab="fuentes" aria-controls="ciFuentes" aria-selected="false">Fuentes PDF</button>
        </nav>

        <section class="panel cx-panel" id="ciBuscar" role="tabpanel" aria-labelledby="ciTabBuscar">
            <form id="ciSearch" class="cx-form cx-itinerario-busqueda">
                <label><span>Puerto de destino</span><input name="destino" list="ciDestinoLista" maxlength="100" placeholder="Shanghái, Hong Kong, CNSHA…" required autocomplete="off"></label>
                <datalist id="ciDestinoLista"></datalist>
                <label><span>Zarpes desde</span><input name="desde" type="date" required></label>
                <label><span>Zarpes hasta</span><input name="hasta" type="date" required></label>
                <label><span>Puerto de salida</span><select name="puerto"><option value="">Todos los puertos</option>
                    @foreach (\App\Comex\Comercial\ItinerariosPublicos::PUERTOS as $codigo => $nombre)
                        <option value="{{ $codigo }}">{{ $nombre }}</option>
                    @endforeach
                </select></label>
                <div class="cx-acciones"><button type="submit" class="primary-button">Buscar salidas</button></div>
            </form>
            <p id="ciSearchStatus" class="cx-status" role="status"></p>
            <div id="ciResumen"></div>
            <div id="ciResultados" class="cx-table-scroll"></div>
            <div id="ciProyeccion" class="cx-table-scroll cx-itinerario-proyeccion"></div>
            <div id="ciEnLinea" class="cx-itinerario-en-linea" hidden></div>
            <p id="ciFuentesVigentes" class="cx-form__nota"></p>
        </section>

        <section class="panel cx-panel" id="ciDestinos" role="tabpanel" aria-labelledby="ciTabDestinos" hidden>
            <p>Destinos con salidas desde hoy en las fuentes publicadas: cuántas hay, desde qué puertos, el tránsito y la próxima salida.</p>
            <div id="ciCobertura" class="cx-table-scroll"></div>
        </section>

        <section class="panel cx-panel" id="ciServicios" role="tabpanel" aria-labelledby="ciTabServicios" hidden>
            <p>Hasta cuándo cubren las fuentes cada servicio, a quién pedir la versión nueva y cuánto se corren sus zarpes entre una versión y la siguiente.</p>
            <div id="ciServiciosAviso" class="cx-itinerario-planta" role="status"></div>
            <div id="ciServiciosLista" class="cx-table-scroll"></div>
            <h2 class="cx-itinerario-subtitulo">Naves de los embarques de la planta</h2>
            <p>Embarques marítimos programados desde hace 7 días y hasta 45 días más, cruzados con las fuentes vigentes. Las que no tienen itinerario se pueden buscar en línea: Claude revisa las páginas oficiales de navieras, terminales y puertos, y lo encontrado se agrega a la base.</p>
            <div id="ciPlantaAcciones" class="cx-acciones"></div>
            <div id="ciPlanta" class="cx-table-scroll"></div>
        </section>

        <section class="panel cx-panel" id="ciFuentes" role="tabpanel" aria-labelledby="ciTabFuentes" hidden>
            <form id="ciUpload" class="cx-form" hidden>
                <label class="cx-form__wide"><span>PDF de itinerario o de stacking</span><input name="archivo" type="file" accept="application/pdf" required></label>
                <p class="cx-form__nota cx-form__wide">Claude lee el PDF y FoliOS revisa las fechas. Nada se publica hasta que lo revises: la versión nueva de un emisor reemplaza la anterior.</p>
                <div class="cx-acciones cx-form__wide"><button type="submit" class="primary-button">Subir y leer</button></div>
            </form>
            <div id="ciManualAcceso" class="cx-acciones cx-itinerario-manual" hidden>
                <button type="button" class="secondary-button" data-ci-manual>Registrar una salida a mano</button>
                <span class="cx-form__nota">Para lo que la naviera, el forwarder o la exportadora confirmó por correo o por teléfono, sin PDF.</span>
            </div>
            <label class="cx-check"><input type="checkbox" id="ciTodas"><span>Mostrar también reemplazadas, descartadas y retiradas</span></label>
            <div id="ciFuentesLista" class="cx-table-scroll"></div>
            <div id="ciFuentesPaginas" class="cx-acciones"></div>
        </section>
        <p id="ccMessage" class="cx-status" role="status"></p>
    </section>
</main>
<dialog id="ciFuente" class="cx-dialog cx-dialog--ancho">
    <header class="cx-dialog__heading"><h2 id="ciFuenteTitulo">Fuente</h2><button type="button" data-cc-close class="cx-dialog__close" aria-label="Cerrar">×</button></header>
    <div class="cx-dialog__body">
        <p id="ciFuenteEstado" class="cx-status"></p>
        <form id="ciFuenteForm">
            <div class="cx-form">
                <label><span>Emisor</span><input name="emisor" maxlength="80" required></label>
                <label><span>Tipo</span><select name="tipo"><option value="itinerario">Itinerario</option><option value="stacking">Stacking</option></select></label>
                <label><span>Versión del documento</span><input name="version_documento" maxlength="40"></label>
                <label><span>Fecha del documento</span><input name="publicado_el" type="date"></label>
                <label class="cx-form__wide"><span>Título</span><input name="titulo" maxlength="200"></label>
            </div>
            <div id="ciProblemas"></div>
            <div id="ciCambios"></div>
            <h3>Salidas</h3>
            <p class="cx-form__nota">Arribos: «Puerto [UN/LOCODE] AAAA-MM-DD», separados por punto y coma. Las ventanas de recepción y los cortes se conservan tal como se leyeron.</p>
            <div id="ciSalidas" class="cx-table-scroll"></div>
            <p class="form-error" data-cc-error role="alert"></p>
            <footer class="cx-dialog__actions" id="ciFuenteAcciones"></footer>
        </form>
    </div>
</dialog>
<dialog id="ciManualDialog" class="cx-dialog cx-dialog--ancho" aria-labelledby="ciManualTitulo">
    <form id="ciManualForm">
        <header class="cx-dialog__heading"><h2 id="ciManualTitulo">Registrar una salida a mano</h2><button type="button" data-cc-close class="cx-dialog__close" aria-label="Cerrar">×</button></header>
        <div class="cx-dialog__body">
            <p class="cx-form__nota">Escribe lo que te confirmaron. Al guardar, FoliOS revisa las fechas y lo publica en la base: aparece en Buscar salidas, en el calendario de despacho y en la pantalla. Si después llega el PDF o la búsqueda en línea, ambas fuentes se comparan.</p>
            <fieldset class="cx-form">
                <legend>La nave</legend>
                <label><span>Nave *</span><input name="nave" maxlength="80" required placeholder="YM SUCCESS"></label>
                <label><span>Viaje</span><input name="viaje" maxlength="40" placeholder="049W"></label>
                <label><span>Naviera</span><input name="naviera" maxlength="80" placeholder="Yang Ming"></label>
                <label><span>Servicio</span><input name="servicio" maxlength="80" placeholder="Si lo informaron"></label>
            </fieldset>
            <fieldset class="cx-form">
                <legend>Salida desde Chile</legend>
                <label><span>Puerto de salida *</span><select name="puerto_salida" required>
                    @foreach (\App\Comex\Comercial\ItinerariosPublicos::PUERTOS as $codigo => $nombre)
                        <option value="{{ $codigo }}">{{ $nombre }} ({{ $codigo }})</option>
                    @endforeach
                </select></label>
                <label><span>Zarpe (ETD) *</span><input name="zarpe" type="date" required></label>
                <label><span>Recepción abre (stacking)</span><input name="stacking_desde" type="datetime-local"></label>
                <label><span>Recepción cierra (stacking)</span><input name="stacking_hasta" type="datetime-local"></label>
                <label><span>Corte documental</span><input name="corte_documental" type="datetime-local"></label>
                <p class="cx-form__nota cx-form__wide" id="ciManualReferencia"></p>
            </fieldset>
            <fieldset class="cx-form">
                <legend>Destinos y llegada (ETA)</legend>
                <div id="ciManualDestinos" class="cx-form__wide cx-itinerario-destinos"></div>
                <div class="cx-acciones cx-form__wide"><button type="button" class="secondary-button" data-ci-manual-destino-agregar>Agregar destino</button></div>
                <p class="cx-form__nota cx-form__wide">Escribe el puerto como lo conoces (Shanghai, Philadelphia) o su código (CNSHA); FoliOS lo reconoce del catálogo.</p>
            </fieldset>
            <div class="cx-form">
                <label class="cx-form__wide"><span>¿Quién lo informó? *</span><input name="informado_por" maxlength="80" required placeholder="Yang Ming por correo · Acosta y Aguayo por teléfono"></label>
                <label class="cx-form__wide"><span>Nota</span><input name="nota" maxlength="300" placeholder="Opcional"></label>
                <p class="form-error cx-form__wide" data-cc-error role="alert"></p>
            </div>
        </div>
        <footer class="cx-dialog__actions"><button type="button" class="secondary-button" data-cc-close>Cancelar</button><button type="submit" class="primary-button">Guardar y publicar</button></footer>
    </form>
</dialog>
<dialog id="ciBaja" class="cx-dialog"><form id="ciBajaForm"><header class="cx-dialog__heading"><h2 id="ciBajaTitulo">Dar de baja</h2><button type="button" data-cc-close class="cx-dialog__close" aria-label="Cerrar">×</button></header><div class="cx-form"><label class="cx-form__wide"><span>Motivo</span><textarea name="motivo" minlength="10" maxlength="1000" required></textarea></label><p class="form-error cx-form__wide" data-cc-error role="alert"></p></div><footer class="cx-dialog__actions"><button type="submit" class="primary-button">Confirmar</button></footer></form></dialog>
</body></html>

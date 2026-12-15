<?php

use App\Http\Controllers\Api\AccesoOficinaController;
use App\Http\Controllers\Api\AccesoTabletController;
use App\Http\Controllers\Api\AceptacionFrutaEmbaladaController;
use App\Http\Controllers\Api\AdministracionAccesoController;
use App\Http\Controllers\Api\AdministracionTemporadaController;
use App\Http\Controllers\Api\AdministracionValidacionController;
use App\Http\Controllers\Api\AlmacenMaterialController;
use App\Http\Controllers\Api\AndenController;
use App\Http\Controllers\Api\ArchivoTemporadaController;
use App\Http\Controllers\Api\AtencionOficinaController;
use App\Http\Controllers\Api\BandaOperacionalController;
use App\Http\Controllers\Api\BloqueoMaterialController;
use App\Http\Controllers\Api\BodegaMaterialController;
use App\Http\Controllers\Api\CalendarioOperativoController;
use App\Http\Controllers\Api\CamaraController;
use App\Http\Controllers\Api\CambioAtributosPtController;
use App\Http\Controllers\Api\CambioPasswordUsuarioController;
use App\Http\Controllers\Api\CapacidadMaterialController;
use App\Http\Controllers\Api\CargaController;
use App\Http\Controllers\Api\CatalogoEnvaseController;
use App\Http\Controllers\Api\CatalogoFrutaEmbaladaController;
use App\Http\Controllers\Api\CatalogoItemsMaterialesController;
use App\Http\Controllers\Api\CatalogoJerarquicoValidacionController;
use App\Http\Controllers\Api\CatalogoMaterialController;
use App\Http\Controllers\Api\CatalogoValidacionController;
use App\Http\Controllers\Api\CierreTemporadaController;
use App\Http\Controllers\Api\ClasificacionMaterialController;
use App\Http\Controllers\Api\ClienteGlobalController;
use App\Http\Controllers\Api\ComparacionCiclosPlanificadorController;
use App\Http\Controllers\Api\ConciliacionSalidaEnvaseController;
use App\Http\Controllers\Api\ConciliacionValidacionController;
use App\Http\Controllers\Api\CondicionSagController;
use App\Http\Controllers\Api\ConfiguracionCamaraController;
use App\Http\Controllers\Api\ConfiguracionTarasRomanaController;
use App\Http\Controllers\Api\ConsultaOficinaController;
use App\Http\Controllers\Api\ConsultaSagController;
use App\Http\Controllers\Api\ConsumosOrdenMaterialController;
use App\Http\Controllers\Api\ContextoOficinaController;
use App\Http\Controllers\Api\ControlAmbientalController;
use App\Http\Controllers\Api\ControlPersonalFrigorificoController;
use App\Http\Controllers\Api\CorreccionItemMaterialController;
use App\Http\Controllers\Api\CuentaCorrienteEnvaseController;
use App\Http\Controllers\Api\DefectoRecepcionMpController;
use App\Http\Controllers\Api\DesocupacionCamaraController;
use App\Http\Controllers\Api\DespachoComercialRetornoController;
use App\Http\Controllers\Api\DespachoFrigorificoController;
use App\Http\Controllers\Api\DespachoMaterialController;
use App\Http\Controllers\Api\DespachoNacionalPtController;
use App\Http\Controllers\Api\DevolucionEnvasesController;
use App\Http\Controllers\Api\DirectorioTransporteController;
use App\Http\Controllers\Api\DisponibilidadCamarerosController;
use App\Http\Controllers\Api\DocumentoRecepcionEmbaladaController;
use App\Http\Controllers\Api\EliminacionFolioManualController;
use App\Http\Controllers\Api\EmbarqueController;
use App\Http\Controllers\Api\EstandarMaterialController;
use App\Http\Controllers\Api\EstandarOrigenController;
use App\Http\Controllers\Api\EtiquetaPtController;
use App\Http\Controllers\Api\EvacuacionEmergenciaController;
use App\Http\Controllers\Api\FolioPrefrioController;
use App\Http\Controllers\Api\FormatoRegistroController;
use App\Http\Controllers\Api\FotoItemMaterialController;
use App\Http\Controllers\Api\FotoPerfilUsuarioController;
use App\Http\Controllers\Api\FotoRecepcionMaterialController;
use App\Http\Controllers\Api\FrutaProcesoController;
use App\Http\Controllers\Api\GuiaDespachoEnvaseController;
use App\Http\Controllers\Api\HidrocoolerMateriaPrimaController;
use App\Http\Controllers\Api\ImportacionCatalogoMaterialController;
use App\Http\Controllers\Api\ImportacionProductosRecepcionMaterialController;
use App\Http\Controllers\Api\ImpresionEtiquetaMaterialController;
use App\Http\Controllers\Api\InformeRecepcionesCsgController;
use App\Http\Controllers\Api\InformeRecepcionesGlobalController;
use App\Http\Controllers\Api\IngresoPorteriaController;
use App\Http\Controllers\Api\InspeccionEnvasesController;
use App\Http\Controllers\Api\InspeccionSagController;
use App\Http\Controllers\Api\IntegridadOperacionalController;
use App\Http\Controllers\Api\LaboresTurnoController;
use App\Http\Controllers\Api\LineasProcesoController;
use App\Http\Controllers\Api\MateriaPrimaController;
use App\Http\Controllers\Api\MovimientoCamaraMpController;
use App\Http\Controllers\Api\MovimientoController;
use App\Http\Controllers\Api\NotificacionOperacionalController;
use App\Http\Controllers\Api\OperacionAhoraController;
use App\Http\Controllers\Api\OrdenesProcesoMpController;
use App\Http\Controllers\Api\PanelGerencialController;
use App\Http\Controllers\Api\PendientesValidacionOrigenController;
use App\Http\Controllers\Api\PerfilAccesoController;
use App\Http\Controllers\Api\PerfilImpresionEtiquetaController;
use App\Http\Controllers\Api\PinOperacionalController;
use App\Http\Controllers\Api\PlanoCamaraMpController;
use App\Http\Controllers\Api\PlanOperacionalController;
use App\Http\Controllers\Api\PlanoPlantaController;
use App\Http\Controllers\Api\PortalClienteController;
use App\Http\Controllers\Api\PrecargaValidacionOrigenController;
use App\Http\Controllers\Api\ProcesoPrefrioController;
use App\Http\Controllers\Api\ProductoHidrocoolerController;
use App\Http\Controllers\Api\ProveedorMaterialController;
use App\Http\Controllers\Api\PuntoRocioPrefrioController;
use App\Http\Controllers\Api\RebajaEstandarController;
use App\Http\Controllers\Api\RecepcionFrutaEmbaladaController;
use App\Http\Controllers\Api\RecepcionMaterialController;
use App\Http\Controllers\Api\RecepcionRomanaController;
use App\Http\Controllers\Api\ReglaBodegaMaterialController;
use App\Http\Controllers\Api\ReingresoCamaraController;
use App\Http\Controllers\Api\ReinicioOperacionalController;
use App\Http\Controllers\Api\ReplayCicloPlanificadorController;
use App\Http\Controllers\Api\ReposicionMaterialController;
use App\Http\Controllers\Api\ResolverIncidenciaVerificacionController;
use App\Http\Controllers\Api\RetornoPackingController;
use App\Http\Controllers\Api\RomanaPorteriaController;
use App\Http\Controllers\Api\SaludPlanificadorController;
use App\Http\Controllers\Api\SesionesAccesoAdministracionController;
use App\Http\Controllers\Api\SesionEstibaController;
use App\Http\Controllers\Api\SolicitudCargaClienteController;
use App\Http\Controllers\Api\SupervisionMaterialesController;
use App\Http\Controllers\Api\TableroDespachoController;
use App\Http\Controllers\Api\TomaInventarioMaterialController;
use App\Http\Controllers\Api\TransferenciaClienteMaterialController;
use App\Http\Controllers\Api\TransferenciaClientePtController;
use App\Http\Controllers\Api\TransformacionMaterialController;
use App\Http\Controllers\Api\TunelPrefrioController;
use App\Http\Controllers\Api\UnidadMaterialController;
use App\Http\Controllers\Api\UsuarioClienteAdministracionController;
use App\Http\Controllers\Api\ValidacionMpController;
use App\Http\Controllers\Api\ValidacionPalletController;
use App\Http\Controllers\Api\VencimientoMaterialController;
use App\Http\Controllers\Api\VerificacionUbicacionController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::post('/acceso-tablet', [AccesoTabletController::class, 'store'])->middleware('throttle:6,1');
Route::post('/acceso-oficina', [AccesoOficinaController::class, 'store'])->middleware('throttle:6,1');

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/jornada-operativa', [CalendarioOperativoController::class, 'mostrar']);
    Route::middleware('can:administrar-accesos')->group(function (): void {
        Route::get('/administracion/jornada-operativa', [CalendarioOperativoController::class, 'index']);
        Route::post('/administracion/jornada-operativa', [CalendarioOperativoController::class, 'store']);
    });
    Route::put('/usuario/password', CambioPasswordUsuarioController::class)->middleware('throttle:6,1');
    Route::get('/usuario/pin', [PinOperacionalController::class, 'show']);
    Route::put('/usuario/pin', [PinOperacionalController::class, 'update'])->middleware('throttle:6,1');
    Route::prefix('porteria')->group(function (): void {
        Route::get('/catalogos', [IngresoPorteriaController::class, 'catalogos'])->middleware('can:consultar-porteria');
        Route::get('/ingresos', [IngresoPorteriaController::class, 'index'])->middleware('can:consultar-porteria');
        Route::get('/ingresos/{ingresoPorteria}', [IngresoPorteriaController::class, 'show'])->middleware('can:consultar-porteria');
        Route::post('/ingresos', [IngresoPorteriaController::class, 'store'])->middleware('can:registrar-porteria');
        Route::put('/ingresos/{ingresoPorteria}', [IngresoPorteriaController::class, 'update'])->middleware('can:administrar-porteria');
        Route::post('/ingresos/{ingresoPorteria}/revisar', [RomanaPorteriaController::class, 'revisar'])->middleware('can:revisar-porteria');
        Route::post('/ingresos/{ingresoPorteria}/anular', [IngresoPorteriaController::class, 'anular'])->middleware('can:administrar-porteria');
    });
    Route::get('/oficina/atencion', AtencionOficinaController::class);
    Route::get('/oficina/contexto', ContextoOficinaController::class);
    Route::get('/oficina/tema-personal/{tema}', [ContextoOficinaController::class, 'tema']);
    Route::get('/envases/catalogo', [CatalogoEnvaseController::class, 'catalogo']);
    Route::get('/administracion/reparto-envases', [CatalogoEnvaseController::class, 'referencias']);
    Route::put('/administracion/reparto-envases/{especieValidacion}', [CatalogoEnvaseController::class, 'guardar']);
    Route::get('/user', fn (Request $request) => $request->user());
    Route::get('/demo/autorizar', [AccesoOficinaController::class, 'autorizarDemo']);
    Route::middleware('can:controlar-personal-frigorifico')->prefix('frigorifico/control-personal')->group(function (): void {
        Route::get('/', [ControlPersonalFrigorificoController::class, 'index']);
        Route::get('/exportar', [ControlPersonalFrigorificoController::class, 'exportar']);
        Route::post('/personas', [ControlPersonalFrigorificoController::class, 'persona']);
        Route::put('/personas/{id}', [ControlPersonalFrigorificoController::class, 'persona']);
        Route::post('/jornadas', [ControlPersonalFrigorificoController::class, 'jornada']);
        Route::put('/jornadas/{id}', [ControlPersonalFrigorificoController::class, 'jornada']);
        Route::post('/jornadas/{id}/anular', [ControlPersonalFrigorificoController::class, 'anular']);
        Route::get('/jornadas/{id}/historial', [ControlPersonalFrigorificoController::class, 'historial']);
        Route::get('/ficha', [ControlPersonalFrigorificoController::class, 'ficha']);
        Route::post('/ausencias', [ControlPersonalFrigorificoController::class, 'ausencia']);
        Route::put('/ausencias/{id}', [ControlPersonalFrigorificoController::class, 'ausencia']);
        Route::post('/ausencias/{id}/anular', [ControlPersonalFrigorificoController::class, 'anularAusencia']);
        Route::get('/ausencias/{id}/historial', [ControlPersonalFrigorificoController::class, 'historialAusencia']);
    });
    Route::get('/gerencia/resumen', PanelGerencialController::class)
        ->middleware('can:consultar-panel-gerencial');
    Route::middleware('can:supervisar-camaras-productos')->prefix('labores-turno')->group(function () {
        Route::get('/', [LaboresTurnoController::class, 'index']);
        Route::post('/', [LaboresTurnoController::class, 'store']);
        Route::post('/labores/{laborCamarero}/liberar', [LaboresTurnoController::class, 'liberar']);
    });
    Route::get('/operacion-ahora', OperacionAhoraController::class)
        ->middleware('can:consultar-panel-gerencial');
    Route::get('/operacion-ahora/camareros', [DisponibilidadCamarerosController::class, 'index'])
        ->middleware('can:consultar-panel-gerencial');
    Route::post('/operacion/camareros/presencia', [DisponibilidadCamarerosController::class, 'latido'])
        ->middleware('can:operar-camaras-productos');
    Route::get('/operacion-ahora/planificador/comparacion', ComparacionCiclosPlanificadorController::class)
        ->middleware('can:consultar-panel-gerencial');
    Route::get('/operacion-ahora/planificador/replay', ReplayCicloPlanificadorController::class)
        ->middleware('can:consultar-panel-gerencial');
    Route::get('/operacion-ahora/plano/recorrido', [PlanoPlantaController::class, 'recorrido'])
        ->middleware('can:consultar-panel-gerencial');
    Route::put('/administracion/operacion-ahora/plano', [PlanoPlantaController::class, 'update'])
        ->middleware('can:administrar-plano-planta');
    Route::middleware('can:cambiar-atributos-pt')->prefix('administracion/atributos-pt')->group(function (): void {
        Route::get('/folios', [CambioAtributosPtController::class, 'buscar']);
        Route::get('/folios/{folio}', [CambioAtributosPtController::class, 'show'])->whereUuid('folio');
        Route::get('/folios/{folio}/producto', [CambioAtributosPtController::class, 'contextoProducto'])->whereUuid('folio');
        Route::post('/folios/{folio}/producto', [CambioAtributosPtController::class, 'cambiarProducto'])->whereUuid('folio');
        Route::post('/folios/{folio}/condicion-termica', [CambioAtributosPtController::class, 'cambiarCondicionTermica'])->whereUuid('folio');
        Route::post('/folios/{folio}/anular', [CambioAtributosPtController::class, 'anular'])->whereUuid('folio');
    });
    Route::get('/administracion/integridad-operacional', [IntegridadOperacionalController::class, 'index'])
        ->middleware('can:consultar-integridad-operacional');
    Route::post('/administracion/integridad-operacional/auditar', [IntegridadOperacionalController::class, 'auditar'])
        ->middleware('can:ejecutar-integridad-operacional');
    Route::middleware('can:ejecutar-integridad-operacional')->prefix('administracion/integridad-operacional')->group(function (): void {
        Route::get('/purgar-despachados', [IntegridadOperacionalController::class, 'previsualizarPurga']);
        Route::post('/purgar-despachados', [IntegridadOperacionalController::class, 'purgarDespachados']);
    });
    Route::get('/administracion/planificador/salud', SaludPlanificadorController::class)
        ->middleware('can:consultar-integridad-operacional');

    Route::middleware('can:consultar-oficina-consultas')->prefix('consultas')->group(function () {
        Route::get('/resumen', [ConsultaOficinaController::class, 'resumen']);
        Route::get('/buscar', [ConsultaOficinaController::class, 'buscar']);
        Route::get('/trazabilidad', [ConsultaOficinaController::class, 'trazabilidad']);
        Route::get('/trazabilidad/exportar', [ConsultaOficinaController::class, 'exportarTrazabilidad']);
        Route::get('/catalogos', [ConsultaOficinaController::class, 'catalogos']);
        Route::get('/productores', [ConsultaOficinaController::class, 'productores']);
        Route::get('/productores/{productorCsg}', [ConsultaOficinaController::class, 'productor']);
    });
    Route::post('/folios/{folio}/eliminar-manual', EliminacionFolioManualController::class)
        ->middleware('can:eliminar-folios-manuales');
    Route::post('/consultas/sag', [ConsultaSagController::class, 'store'])
        ->middleware(['can:consultar-sag', 'throttle:30,1']);
    Route::post('/consultas/productores/{productorCsg}/clientes', [ConsultaOficinaController::class, 'asociar'])
        ->middleware('can:asociar-productores-csg');

    Route::middleware('can:consultar-romana')->prefix('romana')->group(function () {
        Route::get('/porteria/resumen', [RomanaPorteriaController::class, 'resumen']);
        Route::get('/porteria/diario.pdf', [RomanaPorteriaController::class, 'diario']);
        Route::get('/catalogos', [RecepcionRomanaController::class, 'catalogos']);
        Route::get('/control-envases/en-blanco', [InspeccionEnvasesController::class, 'enBlanco']);
        Route::get('/recepciones/{recepcion}/control-envases/{tipo}', [InspeccionEnvasesController::class, 'documento']);
        Route::get('/registro-pesaje/en-blanco', [RecepcionRomanaController::class, 'registroPesajeEnBlanco']);
        Route::get('/recepciones', [RecepcionRomanaController::class, 'index']);
        Route::get('/recepciones/{recepcion}', [RecepcionRomanaController::class, 'show']);
        Route::get('/recepciones/{recepcion}/aviso-recibo', [RecepcionRomanaController::class, 'avisoRecibo']);
    });
    Route::put('/romana/taras/{tipo}', [ConfiguracionTarasRomanaController::class, 'actualizar'])
        ->middleware('can:configurar-taras-romana');
    Route::middleware('can:operar-romana')->prefix('romana')->group(function () {
        Route::post('/recepciones', [RecepcionRomanaController::class, 'store']);
        Route::put('/recepciones/{recepcion}', [RecepcionRomanaController::class, 'update']);
        Route::post('/recepciones/{recepcion}/confirmar-ingreso', [RecepcionRomanaController::class, 'confirmarIngreso']);
        Route::post('/recepciones/{recepcion}/pesajes-envases', [RecepcionRomanaController::class, 'registrarPesajeEnvases']);
        Route::post(
            '/recepciones/{recepcion}/pesajes-envases/{pesaje}/anular',
            [RecepcionRomanaController::class, 'anularPesajeEnvases'],
        );
        Route::post('/recepciones/{recepcion}/cerrar', [RecepcionRomanaController::class, 'cerrar']);
    });
    Route::put('/romana/recepciones/{recepcion}/inspecciones-envases/{tipo}', [InspeccionEnvasesController::class, 'corregir'])->middleware('can:corregir-recepciones-romana');
    Route::put('/romana/recepciones/{recepcion}/corregir', [RecepcionRomanaController::class, 'corregir'])
        ->middleware('can:corregir-recepciones-romana');
    Route::get('/romana/recepciones/{recepcion}/correccion-integral', [RecepcionRomanaController::class, 'estadoCorreccionIntegral'])
        ->middleware('can:corregir-recepciones-validadas');
    Route::put('/romana/recepciones/{recepcion}/correccion-integral', [RecepcionRomanaController::class, 'corregirIntegral'])
        ->middleware('can:corregir-recepciones-validadas');
    Route::put('/romana/recepciones/{recepcion}/ajuste-cuenta-envases', [RecepcionRomanaController::class, 'ajustarCuentaEnvases'])
        ->middleware('can:corregir-recepciones-validadas');
    Route::put('/romana/recepciones/{recepcion}/numero-guia', [RecepcionRomanaController::class, 'corregirNumeroGuia'])
        ->middleware('can:corregir-recepciones-validadas');
    Route::put('/romana/recepciones/{recepcion}/cliente', [RecepcionRomanaController::class, 'corregirCliente'])
        ->middleware('can:corregir-recepciones-validadas');
    Route::put('/romana/recepciones/{recepcion}/fecha-real', [RecepcionRomanaController::class, 'corregirFechaReal'])
        ->middleware('can:corregir-fecha-real-romana');
    Route::put('/romana/recepciones/{recepcion}/peso-bruto', [RecepcionRomanaController::class, 'corregirPesoBruto'])
        ->middleware('can:corregir-peso-bruto-romana');
    Route::put('/romana/recepciones/{recepcion}/tara', [RecepcionRomanaController::class, 'corregirTara'])
        ->middleware('can:corregir-tara-romana');
    Route::delete('/romana/recepciones/{recepcion}', [RecepcionRomanaController::class, 'destroy'])
        ->middleware('can:eliminar-recepciones-romana');
    Route::post('/romana/recepciones/{recepcion}/corregir-salida-envases', [RecepcionRomanaController::class, 'corregirSalidaEnvases'])
        ->middleware('can:corregir-recepciones-romana');
    Route::middleware('can:consultar-cuenta-envases')->prefix('envases/cuenta-corriente')->group(function () {
        Route::get('/catalogos', [CuentaCorrienteEnvaseController::class, 'catalogos']);
        Route::get('/movimientos', [CuentaCorrienteEnvaseController::class, 'index']);
        Route::get('/movimientos/excel', [CuentaCorrienteEnvaseController::class, 'excel']);
        Route::get('/estado-cuenta', [CuentaCorrienteEnvaseController::class, 'estadoCuenta']);
    });
    Route::post('/envases/cuenta-corriente/movimientos/{movimientoEnvase}/revisar', [CuentaCorrienteEnvaseController::class, 'revisar'])
        ->middleware('can:revisar-cuenta-envases');
    Route::post('/envases/cuenta-corriente/movimientos/{movimientoEnvase}/corregir-propiedad', [CuentaCorrienteEnvaseController::class, 'corregirPropiedad'])
        ->middleware('can:corregir-propiedad-envases');
    Route::post('/envases/cuenta-corriente/movimientos/{movimientoEnvase}/corregir-cantidad', [CuentaCorrienteEnvaseController::class, 'corregirCantidad'])
        ->middleware('can:corregir-cantidad-envases');
    Route::post('/envases/cuenta-corriente/ajustes', [CuentaCorrienteEnvaseController::class, 'registrarAjuste'])
        ->middleware('can:ajustar-cuenta-envases');
    // Reasignar una guía completa a otro productor CSG o a otra cuenta corriente, sin tocar kilos ni cantidades.
    Route::middleware('can:ajustar-cuenta-envases')->prefix('envases/cuenta-corriente')->group(function () {
        Route::get('/movimientos/{movimientoEnvase}/reasignacion', [CuentaCorrienteEnvaseController::class, 'reasignacion']);
        Route::post('/reasignaciones', [CuentaCorrienteEnvaseController::class, 'reasignar']);
        Route::post('/reasignaciones/{reasignacionEnvases}/deshacer', [CuentaCorrienteEnvaseController::class, 'deshacerReasignacion']);
        // Reasignar un movimiento (completo o por cantidades) a otro productor CSG de la misma cuenta.
        Route::get('/movimientos/{movimientoEnvase}/reasignacion-productor', [CuentaCorrienteEnvaseController::class, 'reasignacionProductor']);
        Route::post('/reasignaciones-productor', [CuentaCorrienteEnvaseController::class, 'reasignarProductor']);
    });
    Route::middleware('can:ajustar-cuenta-envases')->prefix('envases/cuenta-corriente/conciliaciones-salida')->group(function () {
        Route::get('/', [ConciliacionSalidaEnvaseController::class, 'index']);
        Route::post('/previsualizar', [ConciliacionSalidaEnvaseController::class, 'previsualizar']);
        Route::post('/aplicar', [ConciliacionSalidaEnvaseController::class, 'aplicar']);
    });
    Route::post('/romana/recepciones/{recepcion}/anular', [RecepcionRomanaController::class, 'anular'])->middleware('can:anular-recepciones-romana');
    Route::post('/romana/recepciones/{recepcion}/liberar-validacion-mp', [RecepcionRomanaController::class, 'liberarValidacionMp'])->middleware('can:liberar-validacion-mp');
    Route::post('/envases/cuenta-corriente/movimientos/{movimientoEnvase}/corregir-saldo-historico', [CuentaCorrienteEnvaseController::class, 'corregirSaldoHistorico'])->middleware('can:ajustar-cuenta-envases');
    Route::post('/envases/cuenta-corriente/movimientos/{movimientoEnvase}/revertir-ajuste', [CuentaCorrienteEnvaseController::class, 'revertirAjuste'])
        ->middleware('can:ajustar-cuenta-envases');
    // Devolución de envases de un productor CSG: la consultan Romana al registrar y Cuenta Envases al asociar.
    Route::get('/envases/devoluciones/productores/{cliente}', [DevolucionEnvasesController::class, 'productores']);
    Route::get('/envases/devoluciones/compradores/{cliente}', [DevolucionEnvasesController::class, 'compradores']);
    Route::get('/envases/devoluciones/salida', [DevolucionEnvasesController::class, 'salida']);
    Route::middleware('can:consultar-cuenta-envases')->prefix('envases/guias-despacho')->group(function () {
        Route::get('/catalogos', [GuiaDespachoEnvaseController::class, 'catalogos']);
        Route::get('/productores/{cliente}', [GuiaDespachoEnvaseController::class, 'productores']);
        Route::get('/', [GuiaDespachoEnvaseController::class, 'index']);
        Route::get('/{guiaDespachoEnvase}', [GuiaDespachoEnvaseController::class, 'show']);
        Route::get('/{guiaDespachoEnvase}/documento', [GuiaDespachoEnvaseController::class, 'documento']);
        Route::get('/{guiaDespachoEnvase}/comprobante-anulacion', [GuiaDespachoEnvaseController::class, 'comprobanteAnulacion']);
        Route::get('/{guiaDespachoEnvase}/archivo-guia', [GuiaDespachoEnvaseController::class, 'archivoGuia']);
    });
    Route::middleware('can:gestionar-despacho-envases')->prefix('envases/guias-despacho')->group(function () {
        Route::post('/', [GuiaDespachoEnvaseController::class, 'store']);
        Route::put('/{guiaDespachoEnvase}', [GuiaDespachoEnvaseController::class, 'update']);
        Route::post('/{guiaDespachoEnvase}/confirmar', [GuiaDespachoEnvaseController::class, 'confirmar']);
        Route::post('/{guiaDespachoEnvase}/cancelar', [GuiaDespachoEnvaseController::class, 'cancelar']);
        Route::put('/{guiaDespachoEnvase}/numero-guia', [GuiaDespachoEnvaseController::class, 'numeroGuia']);
        Route::post('/{guiaDespachoEnvase}/archivo-guia', [GuiaDespachoEnvaseController::class, 'subirArchivoGuia']);
    });
    Route::post('/envases/guias-despacho/{guiaDespachoEnvase}/anular', [GuiaDespachoEnvaseController::class, 'anular'])
        ->middleware('can:anular-despacho-envases');
    Route::put('/envases/guias-despacho/{guiaDespachoEnvase}/productor', [GuiaDespachoEnvaseController::class, 'corregirProductor'])
        ->middleware('can:consultar-cuenta-envases');

    Route::get('/camaras', [CamaraController::class, 'index']);
    Route::get('/camaras/{camara}/plano', [CamaraController::class, 'plano']);
    Route::get('/condiciones-sag', [CondicionSagController::class, 'index']);

    Route::middleware('can:consultar-control-ambiental')
        ->prefix('control-ambiental')
        ->group(function () {
            Route::get('/estado', [ControlAmbientalController::class, 'estado']);
            Route::get('/registros', [ControlAmbientalController::class, 'index']);
        });
    Route::post(
        '/control-ambiental/camaras/{camara}/registros',
        [ControlAmbientalController::class, 'store'],
    )->middleware('can:registrar-control-ambiental');
    Route::put(
        '/control-ambiental/registros/{registro}/corregir',
        [ControlAmbientalController::class, 'corregir'],
    )->middleware('can:corregir-control-ambiental');

    Route::middleware('can:supervisar-camaras-productos')
        ->prefix('desocupaciones-camara')
        ->group(function () {
            Route::get('/candidatas', [DesocupacionCamaraController::class, 'candidatas']);
            Route::post('/{camara}', [DesocupacionCamaraController::class, 'store']);
            Route::post('/{camara}/cancelar', [DesocupacionCamaraController::class, 'cancelar']);
        });
    Route::middleware('can:supervisar-camaras-productos')
        ->prefix('evacuaciones-emergencia')
        ->group(function () {
            Route::post('/{camara}', [EvacuacionEmergenciaController::class, 'store']);
            Route::post('/{camara}/cancelar', [EvacuacionEmergenciaController::class, 'cancelar']);
        });

    Route::middleware('can:consultar-inspeccion-sag')->prefix('inspeccion-sag')->group(function () {
        Route::get('/resumen', [InspeccionSagController::class, 'resumen']);
        Route::get('/catalogos', [InspeccionSagController::class, 'catalogos']);
        Route::get('/folios/opciones', [InspeccionSagController::class, 'opcionesFolios']);
        Route::get('/folios', [InspeccionSagController::class, 'folios']);
        Route::get('/lotes', [InspeccionSagController::class, 'index']);
        Route::get('/lotes/{loteInspeccionSag}', [InspeccionSagController::class, 'show']);
    });
    Route::middleware('can:gestionar-inspeccion-sag')->prefix('inspeccion-sag')->group(function () {
        Route::post('/lotes', [InspeccionSagController::class, 'store']);
        Route::patch('/lotes/{loteInspeccionSag}/folios', [InspeccionSagController::class, 'actualizarFolios']);
        Route::post('/lotes/{loteInspeccionSag}/iniciar', [InspeccionSagController::class, 'iniciar']);
        Route::post('/lotes/{loteInspeccionSag}/resultados/{resultado}/resolver', [InspeccionSagController::class, 'resolver']);
        Route::post('/lotes/{loteInspeccionSag}/finalizar', [InspeccionSagController::class, 'finalizar']);
        Route::post('/lotes/{loteInspeccionSag}/cancelar', [InspeccionSagController::class, 'cancelar']);
    });

    Route::middleware('can:consultar-prefrio')->group(function () {
        Route::get('/prefrio/tuneles', [TunelPrefrioController::class, 'index']);
        Route::get('/prefrio/tuneles/{tunelPrefrio}', [TunelPrefrioController::class, 'show']);
        Route::get('/prefrio/folios-disponibles', [FolioPrefrioController::class, 'index']);
        Route::get('/prefrio/procesos', [ProcesoPrefrioController::class, 'index']);
        Route::get('/prefrio/resumen', [ProcesoPrefrioController::class, 'resumen']);
        Route::get('/prefrio/procesos/{procesoPrefrio}', [ProcesoPrefrioController::class, 'show']);
        Route::get('/prefrio/procesos/{procesoPrefrio}/registro-r41.xlsx', [ProcesoPrefrioController::class, 'registroR41']);
        Route::get('/prefrio/punto-rocio', [PuntoRocioPrefrioController::class, 'index']);
    });
    Route::middleware('can:operar-prefrio')->group(function () {
        Route::post('/prefrio/procesos', [ProcesoPrefrioController::class, 'store']);
        Route::post('/prefrio/procesos/{procesoPrefrio}/folios', [ProcesoPrefrioController::class, 'agregarFolio']);
        Route::post('/prefrio/procesos/{procesoPrefrio}/folios/{asignacionPrefrio}/retirar', [ProcesoPrefrioController::class, 'retirarFolio']);
        Route::post('/prefrio/procesos/{procesoPrefrio}/confirmar-retiro-parcial', [ProcesoPrefrioController::class, 'confirmarRetiroParcial']);
        Route::post('/prefrio/procesos/{procesoPrefrio}/confirmar-armado', [ProcesoPrefrioController::class, 'confirmarArmado']);
        Route::post('/prefrio/procesos/{procesoPrefrio}/iniciar', [ProcesoPrefrioController::class, 'iniciar']);
        Route::post('/prefrio/procesos/{procesoPrefrio}/eventos/{tipo}', [ProcesoPrefrioController::class, 'registrarEvento']);
        Route::post('/prefrio/procesos/{procesoPrefrio}/verificar', [ProcesoPrefrioController::class, 'enviarAVerificacion']);
        Route::put('/prefrio/procesos/{procesoPrefrio}/registro-r41', [ProcesoPrefrioController::class, 'guardarRegistroR41']);
        Route::post('/prefrio/punto-rocio', [PuntoRocioPrefrioController::class, 'store']);
    });
    Route::middleware('can:supervisar-prefrio')->group(function () {
        Route::post('/prefrio/procesos/{procesoPrefrio}/aprobar', [ProcesoPrefrioController::class, 'aprobar']);
        Route::post('/prefrio/procesos/{procesoPrefrio}/finalizar-parcial', [ProcesoPrefrioController::class, 'finalizarParcial']);
        Route::post('/prefrio/procesos/{procesoPrefrio}/reprocesar', [ProcesoPrefrioController::class, 'reprocesar']);
        Route::post('/prefrio/procesos/{procesoPrefrio}/cancelar', [ProcesoPrefrioController::class, 'cancelar']);
        Route::post('/prefrio/punto-rocio/{medicion}/accion', [PuntoRocioPrefrioController::class, 'accion']);
        Route::post('/prefrio/punto-rocio/{medicion}/anular', [PuntoRocioPrefrioController::class, 'anular']);
        Route::post('/prefrio/punto-rocio/salas', [PuntoRocioPrefrioController::class, 'guardarSala']);
        Route::put('/prefrio/punto-rocio/salas/{sala}', [PuntoRocioPrefrioController::class, 'guardarSala']);
        Route::put('/prefrio/punto-rocio/margenes', [PuntoRocioPrefrioController::class, 'guardarMargenes']);
        Route::put('/prefrio/punto-rocio/plan', [PuntoRocioPrefrioController::class, 'guardarPlan']);
    });
    Route::put('/administracion/prefrio/procesos/{procesoPrefrio}/corregir-horas', [ProcesoPrefrioController::class, 'corregirHoras'])
        ->middleware('can:corregir-procesos-prefrio');
    Route::put(
        '/administracion/prefrio/procesos/{procesoPrefrio}/corregir',
        [ProcesoPrefrioController::class, 'corregir'],
    )->middleware('can:corregir-procesos-prefrio');
    Route::middleware('can:administrar-tuneles-prefrio')->group(function () {
        Route::get('/administracion/prefrio/tuneles/siguiente-codigo', [TunelPrefrioController::class, 'siguienteCodigo']);
        Route::post('/administracion/prefrio/tuneles', [TunelPrefrioController::class, 'store']);
        Route::put('/administracion/prefrio/tuneles/{tunelPrefrio}', [TunelPrefrioController::class, 'update']);
    });

    Route::middleware('can:consultar-recepciones-fruta-embalada')->prefix('recepciones-fruta-embalada')->group(function () {
        Route::get('/', [RecepcionFrutaEmbaladaController::class, 'index']);
        Route::get('/opciones', [RecepcionFrutaEmbaladaController::class, 'opciones']);
        Route::get('/catalogo-pt', [RecepcionFrutaEmbaladaController::class, 'catalogoPt']);
        Route::get('/revisar-guia', [RecepcionFrutaEmbaladaController::class, 'revisarGuia']);
        Route::get('/revisar-folio', [RecepcionFrutaEmbaladaController::class, 'revisarFolio']);
        Route::get('/rrfe-01/blanco', [DocumentoRecepcionEmbaladaController::class, 'blanco']);
        Route::post('/{recepcion}/rrfe-01', [DocumentoRecepcionEmbaladaController::class, 'emitir'])->whereUuid('recepcion');
        Route::post('/{recepcion}/etiquetas', [DocumentoRecepcionEmbaladaController::class, 'etiquetas'])->whereUuid('recepcion');
        Route::get('/{recepcion}/aceptacion', [AceptacionFrutaEmbaladaController::class, 'show'])->whereUuid('recepcion');
        Route::post('/{recepcion}/aceptar', [AceptacionFrutaEmbaladaController::class, 'aceptar'])->whereUuid('recepcion');
        Route::post('/{recepcion}/anular', [AceptacionFrutaEmbaladaController::class, 'anular'])->whereUuid('recepcion');
        Route::get('/{recepcionFrutaEmbalada}', [RecepcionFrutaEmbaladaController::class, 'show']);
        Route::post('/', [RecepcionFrutaEmbaladaController::class, 'store'])->middleware('can:gestionar-recepciones-fruta-embalada');
        Route::put('/{recepcionFrutaEmbalada}', [RecepcionFrutaEmbaladaController::class, 'update'])->middleware('can:gestionar-recepciones-fruta-embalada');
    });
    Route::middleware('can:administrar-accesos')->prefix('administracion/fruta-embalada')->group(function () {
        Route::get('/', [CatalogoFrutaEmbaladaController::class, 'index']);
        Route::post('/plantas', [CatalogoFrutaEmbaladaController::class, 'storePlanta']);
        Route::put('/plantas/{plantaOrigen}', [CatalogoFrutaEmbaladaController::class, 'updatePlanta']);
        Route::post('/umbrales', [CatalogoFrutaEmbaladaController::class, 'storeUmbral']);
        Route::put('/umbrales/{umbralPrefrioEspecie}', [CatalogoFrutaEmbaladaController::class, 'updateUmbral']);

    });

    Route::get('/validacion/catalogos', CatalogoValidacionController::class)
        ->middleware('can:validar-pallets');
    Route::get('/validacion/catalogos/paginas/{temporadaId}/{version}/{coleccion}', [CatalogoValidacionController::class, 'pagina'])
        ->middleware('can:validar-pallets')->whereUuid('temporadaId')->whereNumber('version')
        ->whereIn('coleccion', ['categorias', 'articulos', 'origenes', 'combinaciones']);
    Route::get('/validacion/catalogos/fragmentos/{temporadaId}/{version}/{hash}', [CatalogoValidacionController::class, 'fragmento'])
        ->whereUuid('temporadaId')->whereNumber('version')->where('hash', '[a-f0-9]{64}')
        ->middleware('can:validar-pallets');
    Route::get('/validacion/pallets/mi-sesion', [ValidacionPalletController::class, 'miSesion'])
        ->middleware('can:validar-pallets');
    Route::get('/validacion/pallets/operaciones/{operacionId}', [ValidacionPalletController::class, 'estadoOperacion'])
        ->whereUuid('operacionId')->middleware('can:validar-pallets');
    Route::post('/validacion/pallets', [ValidacionPalletController::class, 'store'])
        ->middleware('can:validar-pallets');
    Route::get('/validacion/precarga-origen', PrecargaValidacionOrigenController::class)
        ->middleware('can:validar-pallets');
    Route::post('/validacion/precarga-origen', [PrecargaValidacionOrigenController::class, 'consultar'])
        ->middleware(['can:validar-pallets', 'throttle:30,1']);
    Route::get(
        '/validacion/pallets/{validacionPallet}/correccion',
        [ValidacionPalletController::class, 'contextoCorreccion'],
    )->middleware('can:corregir-validaciones-pallet');
    Route::put(
        '/validacion/pallets/{validacionPallet}/corregir',
        [ValidacionPalletController::class, 'corregir'],
    )->middleware('can:corregir-validaciones-pallet');
    Route::middleware('can:imprimir-etiquetas-pt')->group(function () {
        Route::get('/validacion/etiquetas', [EtiquetaPtController::class, 'index']);
        Route::get('/validacion/etiquetas/historial', [EtiquetaPtController::class, 'historial']);
        Route::post('/validacion/etiquetas', [EtiquetaPtController::class, 'store']);
    });
    Route::middleware('can:consultar-validaciones-pallet')->prefix('validacion/pendientes-origen')->group(function () {
        Route::get('/conciliaciones', [ConciliacionValidacionController::class, 'index']);
        Route::get('/conciliaciones/excel', [ConciliacionValidacionController::class, 'excel']);
        Route::post('/conciliaciones/recomprobar', [ConciliacionValidacionController::class, 'recomprobar'])->middleware(['can:gestionar-conciliaciones-validacion', 'throttle:4,1']);
        Route::get('/conciliaciones/{conciliacion}', [ConciliacionValidacionController::class, 'show']);
        Route::post('/conciliaciones/{conciliacion}/gestiones', [ConciliacionValidacionController::class, 'gestionar'])->middleware('can:gestionar-conciliaciones-validacion');
        Route::get('/', [PendientesValidacionOrigenController::class, 'index']);
        Route::get('/excel', [PendientesValidacionOrigenController::class, 'excel']);
        Route::post('/leer', [PendientesValidacionOrigenController::class, 'leer'])->middleware('throttle:4,1');
        Route::post('/catalogo', [PendientesValidacionOrigenController::class, 'catalogo'])->middleware('can:administrar-catalogos-validacion');
    });
    Route::middleware('can:consultar-validaciones-pallet')->group(function () {
        Route::get('/validacion/pallets', [ValidacionPalletController::class, 'index']);
        Route::get('/validacion/registro/resumen', [ValidacionPalletController::class, 'resumen']);
        Route::get('/validacion/registro/opciones', [ValidacionPalletController::class, 'opciones']);
        Route::get('/validacion/registro/rrpp-01/en-blanco', [ValidacionPalletController::class, 'exportarEnBlanco']);
        Route::get('/validacion/registro/rrpp-01', [ValidacionPalletController::class, 'exportar']);
        Route::get('/validacion/pallets/{validacionPallet}', [ValidacionPalletController::class, 'show']);
    });
    Route::middleware('can:validar-mp')->prefix('validacion-mp')->group(function () {
        Route::get('/pendientes', [ValidacionMpController::class, 'pendientes']);
        Route::get('/historico', [ValidacionMpController::class, 'historico']);
        Route::get('/recepciones/buscar/{numeroRecepcion}', [ValidacionMpController::class, 'buscar']);
        Route::get('/recepciones/{recepcion}/catalogos', [ValidacionMpController::class, 'catalogos']);
        Route::post('/recepciones/{recepcion}/tomar', [ValidacionMpController::class, 'tomar']);
        Route::post('/recepciones/{recepcion}/especie', [ValidacionMpController::class, 'completarEspecie']);
        Route::post('/validaciones/{validacionMp}/confirmar', [ValidacionMpController::class, 'confirmar']);
        Route::get('/recepciones/{recepcion}/defectos', [DefectoRecepcionMpController::class, 'porRecepcion']);
        Route::post('/recepciones/{recepcion}/defectos', [DefectoRecepcionMpController::class, 'store'])
            ->middleware('throttle:30,1');
    });
    Route::middleware('can:auditar-defectos-recepcion-mp')->prefix('materia-prima/defectos-recepcion')->group(function () {
        Route::get('/', [DefectoRecepcionMpController::class, 'index']);
        Route::get('/temporadas', [DefectoRecepcionMpController::class, 'temporadas']);
        Route::get('/exportaciones/{formato}', [DefectoRecepcionMpController::class, 'exportar']);
        Route::get('/{defecto}', [DefectoRecepcionMpController::class, 'show']);
    });
    Route::get('/materia-prima/defectos-recepcion/{defecto}/evidencias/{evidencia}',
        [DefectoRecepcionMpController::class, 'evidencia']);
    Route::middleware('can:consultar-materia-prima')->prefix('materia-prima')->group(function () {
        Route::get('/recepciones-csg/opciones', [InformeRecepcionesCsgController::class, 'opciones']);
        Route::get('/recepciones-csg/global', [InformeRecepcionesGlobalController::class, 'index']);
        Route::get('/recepciones-csg/global/pdf', [InformeRecepcionesGlobalController::class, 'pdf']);
        Route::get('/recepciones-csg/{cliente}', [InformeRecepcionesCsgController::class, 'index'])->whereUuid('cliente');
        Route::get('/recepciones-csg/{cliente}/pdf', [InformeRecepcionesCsgController::class, 'pdf'])->whereUuid('cliente');
        Route::get('/movimientos', [MovimientoCamaraMpController::class, 'index']);
        Route::get('/movimientos/exportar', [MovimientoCamaraMpController::class, 'exportar']);
        Route::get('/lotes/{loteMateriaPrima}/ubicacion', [MovimientoCamaraMpController::class, 'ubicacion']);
        Route::get('/resumen', [MateriaPrimaController::class, 'resumen']);
        Route::get('/catalogos', [MateriaPrimaController::class, 'catalogos']);
        Route::get('/segmentos-pendientes', [MateriaPrimaController::class, 'segmentosPendientes']);
        Route::get('/lotes', [MateriaPrimaController::class, 'index']);
        Route::get('/lotes/{loteMateriaPrima}', [MateriaPrimaController::class, 'show']);
    });
    Route::put('/materia-prima/lotes/{loteMateriaPrima}/corregir-numero', [MateriaPrimaController::class, 'corregirNumero'])
        ->middleware('can:corregir-numero-lote-mp');
    // Plano de estiba de cámaras MP (docs/MODULO_MATERIA_PRIMA.md).
    Route::get('/materia-prima/camaras', [PlanoCamaraMpController::class, 'camaras'])
        ->middleware('can:consultar-plano-camaras-mp');
    Route::get('/materia-prima/camaras/{camara}/plano', [PlanoCamaraMpController::class, 'plano'])
        ->middleware('can:consultar-plano-camaras-mp');
    Route::middleware('can:ubicar-lotes-camara-mp')->prefix('materia-prima/lotes/{loteMateriaPrima}')->group(function () {
        Route::get('/sugerencia-ubicacion', [PlanoCamaraMpController::class, 'sugerencia']);
        Route::post('/ubicar', [PlanoCamaraMpController::class, 'ubicar']);
        Route::post('/reubicar', [PlanoCamaraMpController::class, 'reubicar']);
    });
    Route::middleware('can:gestionar-lotes-materia-prima')->prefix('materia-prima')->group(function () {
        Route::post('/lotes/{loteMateriaPrima}/trasladar-camara', [MovimientoCamaraMpController::class, 'trasladar']);
        Route::post('/lotes', [MateriaPrimaController::class, 'store']);
        Route::put('/lotes/{loteMateriaPrima}', [MateriaPrimaController::class, 'update']);
        Route::put('/lotes/{loteMateriaPrima}/corregir-origen', [MateriaPrimaController::class, 'corregirOrigen']);
        Route::post('/lotes/{loteMateriaPrima}/confirmar', [MateriaPrimaController::class, 'confirmar']);
        Route::post('/lotes/{loteMateriaPrima}/asignar-camara', [MateriaPrimaController::class, 'asignarCamara']);
    });
    Route::middleware('can:consultar-hidrocooler-materia-prima')->prefix('materia-prima/hidrocooler')->group(function () {
        Route::get('/registro/en-blanco', [HidrocoolerMateriaPrimaController::class, 'registroEnBlanco']);
        Route::get('/registro', [HidrocoolerMateriaPrimaController::class, 'registro']);
        Route::get('/resumen', [HidrocoolerMateriaPrimaController::class, 'resumen']);
        Route::get('/lotes', [HidrocoolerMateriaPrimaController::class, 'index']);
    });
    Route::middleware('can:operar-hidrocooler-materia-prima')->prefix('materia-prima')->group(function () {
        Route::post('/lotes/{loteMateriaPrima}/hidrocooler/iniciar', [MateriaPrimaController::class, 'iniciarHidrocooler']);
        Route::post('/lotes/{loteMateriaPrima}/hidrocooler/completar', [MateriaPrimaController::class, 'completarHidrocooler']);
    });
    Route::post('/materia-prima/lotes/{loteMateriaPrima}/hidrocooler/liberar', [MateriaPrimaController::class, 'liberarHidrocooler'])
        ->middleware('can:supervisar-lotes-materia-prima');
    Route::post('/materia-prima/lotes/{loteMateriaPrima}/anular', [MateriaPrimaController::class, 'anular'])
        ->middleware('can:supervisar-lotes-materia-prima');
    Route::prefix('materia-prima/despachos-comerciales')->group(function () {
        Route::get('/', [DespachoComercialRetornoController::class, 'index']);
        Route::get('/bins-disponibles', [DespachoComercialRetornoController::class, 'disponibles']);
        Route::post('/', [DespachoComercialRetornoController::class, 'store']);
        Route::post('/{despacho}/confirmar', [DespachoComercialRetornoController::class, 'confirmar']);
        Route::post('/{despacho}/cancelar', [DespachoComercialRetornoController::class, 'cancelar']);
    });

    Route::get('/materia-prima/ordenes-proceso/catalogos', [LineasProcesoController::class, 'catalogos'])
        ->middleware('can:consultar-ordenes-proceso');
    Route::put('/materia-prima/lineas-proceso/{lineaProceso}', [LineasProcesoController::class, 'update'])
        ->middleware('can:configurar-lineas-proceso');
    Route::middleware('can:consultar-ordenes-proceso')->prefix('materia-prima/ordenes-proceso')->group(function () {
        Route::get('/', [OrdenesProcesoMpController::class, 'index']);
        Route::get('/lotes-programables', [OrdenesProcesoMpController::class, 'lotesProgramables']);
        Route::get('/{ordenProcesoMp}', [OrdenesProcesoMpController::class, 'show']);
        Route::get('/{ordenProcesoMp}/pre-sif', [OrdenesProcesoMpController::class, 'preSif']);
    });
    Route::post('/materia-prima/ordenes-proceso', [OrdenesProcesoMpController::class, 'store'])
        ->middleware('can:gestionar-ordenes-proceso');
    Route::post('/materia-prima/ordenes-proceso/{ordenProcesoMp}/versiones', [OrdenesProcesoMpController::class, 'publicarVersion'])
        ->middleware('can:gestionar-ordenes-proceso');
    Route::post('/materia-prima/ordenes-proceso/{ordenProcesoMp}/cancelar', [OrdenesProcesoMpController::class, 'cancelar'])
        ->middleware('can:cancelar-ordenes-proceso');

    Route::middleware('can:consultar-fruta-proceso')->prefix('materia-prima/fruta-proceso')->group(function () {
        Route::get('/resumen', [FrutaProcesoController::class, 'resumen']);
        Route::get('/catalogos', [RetornoPackingController::class, 'catalogos']);
        Route::get('/ordenes', [FrutaProcesoController::class, 'ordenes']);
        Route::get('/lotes', [FrutaProcesoController::class, 'index']);
        Route::get('/lotes/{loteMateriaPrima}', [FrutaProcesoController::class, 'show']);
    });
    Route::post('/materia-prima/fruta-proceso/lotes/{loteMateriaPrima}/entregas', [FrutaProcesoController::class, 'store'])
        ->middleware('can:entregar-fruta-proceso');
    Route::get('/materia-prima/fruta-proceso/autorizadores', [FrutaProcesoController::class, 'autorizadores'])
        ->middleware('can:entregar-fruta-proceso');
    Route::post('/materia-prima/fruta-proceso/entregas/{entregaFrutaProceso}/anular', [FrutaProcesoController::class, 'anular'])
        ->middleware('can:anular-entregas-fruta-proceso');
    Route::post('/materia-prima/fruta-proceso/entregas/{entregaFrutaProceso}/embalaje', [FrutaProcesoController::class, 'corregirEmbalaje'])
        ->whereUuid('entregaFrutaProceso')->middleware('can:gestionar-ordenes-proceso');
    Route::post('/materia-prima/fruta-proceso/entregas/{entregaFrutaProceso}/retornos', [RetornoPackingController::class, 'store'])
        ->middleware('can:entregar-fruta-proceso');
    Route::post('/materia-prima/fruta-proceso/retornos/{retornoPacking}/anular', [RetornoPackingController::class, 'anular'])
        ->middleware('can:anular-entregas-fruta-proceso');
    Route::post('/materia-prima/fruta-proceso/sublotes/{subloteRetornoPacking}/ubicar', [RetornoPackingController::class, 'ubicar'])
        ->middleware('can:entregar-fruta-proceso');
    Route::prefix('administracion/validacion')
        ->group(function () {
            Route::middleware('can:consultar-catalogos-validacion')->group(function () {
                Route::get('/', [AdministracionValidacionController::class, 'index']);
                Route::get('/maestros', [AdministracionValidacionController::class, 'maestros']);
                Route::get('/temporadas/{temporada}/catalogo', [CatalogoJerarquicoValidacionController::class, 'index']);
            });
            Route::middleware('can:administrar-catalogos-validacion')->group(function () {
                Route::post('/marcas', [CatalogoJerarquicoValidacionController::class, 'storeMarca']);
                Route::put('/marcas/{marcaValidacion}', [CatalogoJerarquicoValidacionController::class, 'updateMarca']);
                Route::delete('/marcas/{marcaValidacion}', [CatalogoJerarquicoValidacionController::class, 'destroyMarca']);
                Route::post('/especies', [CatalogoJerarquicoValidacionController::class, 'storeEspecie']);
                Route::put('/especies/{especieValidacion}', [CatalogoJerarquicoValidacionController::class, 'updateEspecie']);
                Route::delete('/especies/{especieValidacion}', [CatalogoJerarquicoValidacionController::class, 'destroyEspecie']);
                Route::post('/categorias', [CatalogoJerarquicoValidacionController::class, 'storeCategoria']);
                Route::put('/categorias/{categoriaValidacion}', [CatalogoJerarquicoValidacionController::class, 'updateCategoria']);
                Route::delete('/categorias/{categoriaValidacion}', [CatalogoJerarquicoValidacionController::class, 'destroyCategoria']);
                Route::post('/variedades', [CatalogoJerarquicoValidacionController::class, 'storeVariedad']);
                Route::put('/variedades/{variedadValidacion}', [CatalogoJerarquicoValidacionController::class, 'updateVariedad']);
                Route::delete('/variedades/{variedadValidacion}', [CatalogoJerarquicoValidacionController::class, 'destroyVariedad']);
                Route::post('/calibres', [CatalogoJerarquicoValidacionController::class, 'storeCalibre']);
                Route::put('/calibres/{calibreValidacion}', [CatalogoJerarquicoValidacionController::class, 'updateCalibre']);
                Route::delete('/calibres/{calibreValidacion}', [CatalogoJerarquicoValidacionController::class, 'destroyCalibre']);
                Route::post('/envases', [CatalogoJerarquicoValidacionController::class, 'storeEnvase']);
                Route::put('/envases/{envaseValidacion}', [CatalogoJerarquicoValidacionController::class, 'updateEnvase']);
                Route::post('/envases/{envaseValidacion}/restaurar', [CatalogoJerarquicoValidacionController::class, 'restoreEnvase']);
                Route::delete('/envases/{envaseValidacion}', [CatalogoJerarquicoValidacionController::class, 'destroyEnvase']);
                Route::post('/csg', [CatalogoJerarquicoValidacionController::class, 'storeCsg']);
                Route::put('/csg/{csgValidacion}', [CatalogoJerarquicoValidacionController::class, 'updateCsg']);
                Route::delete('/csg/{csgValidacion}', [CatalogoJerarquicoValidacionController::class, 'destroyCsg']);
                Route::post('/articulos', [AdministracionValidacionController::class, 'storeArticulo']);
                Route::put('/articulos/{articuloValidacion}', [AdministracionValidacionController::class, 'updateArticulo']);
                Route::post('/origenes', [AdministracionValidacionController::class, 'storeOrigen']);
                Route::put('/origenes/{origenValidacion}', [AdministracionValidacionController::class, 'updateOrigen']);
                Route::post('/combinaciones', [AdministracionValidacionController::class, 'storeCombinacion']);
                Route::put('/combinaciones/{combinacionValidacion}', [AdministracionValidacionController::class, 'updateCombinacion']);
                Route::post('/importaciones/previsualizar', [AdministracionValidacionController::class, 'previsualizarImportacion']);
                Route::post('/importaciones/{importacionValidacion}/confirmar', [AdministracionValidacionController::class, 'confirmarImportacion']);
            });
        });

    Route::get('/notificaciones-operacionales', [NotificacionOperacionalController::class, 'index']);
    Route::get('/notificaciones-operacionales/resumen', [NotificacionOperacionalController::class, 'resumen']);
    Route::post('/notificaciones-operacionales/{notificacionOperacional}/leer', [NotificacionOperacionalController::class, 'marcarLeida']);
    Route::post('/notificaciones-operacionales/{notificacionOperacional}/confirmar', [NotificacionOperacionalController::class, 'confirmar']);

    Route::middleware('can:consultar-catalogo-items-materiales')->group(function () {
        Route::get('/materiales/items/catalogo', [CatalogoItemsMaterialesController::class, 'index']);
        Route::get('/materiales/items/catalogo/exportar/{formato}', [CatalogoItemsMaterialesController::class, 'exportar']);
    });
    Route::middleware('can:ver-fotos-items-materiales')->group(function () {
        Route::get('/materiales/items/{item}/fotos', [FotoItemMaterialController::class, 'index']);
        Route::get('/materiales/fotos-items/{foto}/{variante}', [FotoItemMaterialController::class, 'archivo']);
    });
    Route::middleware('can:editar-fotos-items-materiales')->group(function () {
        Route::post('/materiales/items/{item}/fotos', [FotoItemMaterialController::class, 'store']);
        Route::put('/materiales/items/{item}/fotos', [FotoItemMaterialController::class, 'update']);
        Route::delete('/materiales/items/{item}/fotos/{foto}', [FotoItemMaterialController::class, 'destroy']);
    });

    Route::middleware('can:editar-niveles-stock-materiales')->group(function () {
        Route::get('/materiales/items/niveles', [ReposicionMaterialController::class, 'niveles']);
        Route::get('/materiales/items/{item}/niveles', [ReposicionMaterialController::class, 'show']);
        Route::put('/materiales/items/{item}/niveles', [ReposicionMaterialController::class, 'guardarNiveles']);
    });

    Route::middleware('can:consultar-despachos-materiales')->group(function () {
        Route::get('/materiales/reposicion', [ReposicionMaterialController::class, 'index']);
        Route::get('/materiales/reposicion/resumen', [ReposicionMaterialController::class, 'resumen']);
        Route::get('/materiales/reposicion/excel', [ReposicionMaterialController::class, 'excel']);
        Route::get('/materiales/reposicion/items/{item}', [ReposicionMaterialController::class, 'show']);
        Route::get('/materiales/vencimientos', [VencimientoMaterialController::class, 'index']);
        Route::get('/materiales/vencimientos/exportar', [VencimientoMaterialController::class, 'exportar']);
        Route::get('/materiales/catalogo', [CatalogoMaterialController::class, 'catalogo']);
        Route::get('/materiales/inventario', [DespachoMaterialController::class, 'inventario']);
        Route::get('/materiales/despachos', [DespachoMaterialController::class, 'index']);
        Route::get('/materiales/despachos/camareros', [DespachoMaterialController::class, 'camareros'])
            ->middleware('can:gestionar-despachos-materiales');
        Route::get('/materiales/despachos/{despachoMaterial}', [DespachoMaterialController::class, 'show']);
    });
    Route::get('/materiales/kardex', [DespachoMaterialController::class, 'kardex'])
        ->middleware('can:consultar-kardex-materiales');
    Route::prefix('materiales/capacidad')->middleware('can:consultar-kardex-materiales')->group(function () {
        Route::get('/catalogo', [CapacidadMaterialController::class, 'catalogo']);
        Route::get('/cargas', [CapacidadMaterialController::class, 'cargas']);
        Route::get('/historial', [CapacidadMaterialController::class, 'historial']);
        Route::get('/almacenes/{id}/simular', [CapacidadMaterialController::class, 'simular'])->whereUuid('id');
        Route::middleware('can:configurar-capacidad-materiales')->group(function () {
            Route::post('/tipos-pallet', [CapacidadMaterialController::class, 'storeTipo']);
            Route::put('/tipos-pallet/{id}', [CapacidadMaterialController::class, 'updateTipo'])->whereUuid('id');
            Route::put('/almacenes/{id}', [CapacidadMaterialController::class, 'guardarAlmacen'])->whereUuid('id');
        });
        Route::put('/cargas/{id}', [CapacidadMaterialController::class, 'guardarCarga'])->whereUuid('id')->middleware('can:medir-cargas-materiales');
    });
    Route::middleware('can:consultar-kardex-materiales')->group(function () {
        Route::get('/materiales/supervision/catalogos', [SupervisionMaterialesController::class, 'catalogos']);
        Route::get('/materiales/supervision', [SupervisionMaterialesController::class, 'index']);
        Route::get('/materiales/supervision/evidencia/{fuente}/{id}', [SupervisionMaterialesController::class, 'evidencia']);
    });
    Route::post('/materiales/inventario/{folioMaterial}/transferir-cliente', [TransferenciaClienteMaterialController::class, 'store'])->middleware('can:transferir-folios-materiales-clientes');
    Route::middleware('can:consultar-catalogo-cargas')->group(function (): void {
        Route::get('/transferencias-cliente-pt', [TransferenciaClientePtController::class, 'index']);
        Route::get('/transferencias-cliente-pt/opciones', [TransferenciaClientePtController::class, 'opciones']);
        Route::post('/transferencias-cliente-pt/revisar', [TransferenciaClientePtController::class, 'revisar']);
        Route::post('/transferencias-cliente-pt', [TransferenciaClientePtController::class, 'store']);
    });
    Route::get('/materiales/transferencias-clientes/opciones', [TransferenciaClienteMaterialController::class, 'opciones'])->middleware('can:transferir-folios-materiales-clientes');
    Route::get('/materiales/transferencias-clientes/exportar.csv', [TransferenciaClienteMaterialController::class, 'csv']);
    Route::get('/materiales/transferencias-clientes', [TransferenciaClienteMaterialController::class, 'index']);
    Route::post('/materiales/transferencias-clientes/{transferenciaClienteMaterial}/etiquetas', [ImpresionEtiquetaMaterialController::class, 'storeTransferencia'])->middleware('can:imprimir-etiquetas-materiales');
    Route::post('/materiales/inventario/{folioMaterial}/corregir-item', [CorreccionItemMaterialController::class, 'store'])
        ->middleware('can:corregir-items-estibados-materiales');
    Route::middleware('can:gestionar-bloqueos-materiales')->group(function () {
        Route::post('/materiales/inventario/{folioMaterial}/corregir-vencimiento', [VencimientoMaterialController::class, 'corregir']);
        Route::post('/materiales/inventario/{folioMaterial}/bloquear', [BloqueoMaterialController::class, 'bloquear']);
        Route::post('/materiales/inventario/{folioMaterial}/liberar-bloqueo', [BloqueoMaterialController::class, 'liberar']);
    });
    Route::post('/materiales/despachos', [DespachoMaterialController::class, 'store'])
        ->middleware('can:gestionar-despachos-materiales');
    Route::post('/materiales/despachos/{despachoMaterial}/reasignar', [DespachoMaterialController::class, 'reasignar'])
        ->middleware('can:gestionar-despachos-materiales');
    Route::post('/materiales/despachos/directos', [DespachoMaterialController::class, 'directo'])
        ->middleware('can:gestionar-despachos-materiales');
    Route::post('/materiales/despachos/{despachoMaterial}/retirar', [DespachoMaterialController::class, 'retirar'])
        ->middleware('can:retirar-materiales');
    Route::post('/materiales/despachos/{despachoMaterial}/entregas/{entrega}/regularizar', [DespachoMaterialController::class, 'regularizar'])
        ->whereUuid('entrega')->middleware('can:autorizar-despachos-tardios-materiales');
    Route::post('/materiales/despachos/{despachoMaterial}/cancelar', [DespachoMaterialController::class, 'cancelar'])
        ->middleware('can:cancelar-despachos-materiales');

    Route::middleware('can:consultar-despachos-materiales')->prefix('materiales/almacenes')->group(function () {
        Route::get('/', [AlmacenMaterialController::class, 'index']);
        Route::get('/exportar', [AlmacenMaterialController::class, 'exportar']);
    });
    Route::get('/materiales/almacenes/movimientos', [AlmacenMaterialController::class, 'movimientos'])
        ->middleware('can:consultar-kardex-materiales');
    Route::get('/materiales/almacenes/movimientos/exportar', [AlmacenMaterialController::class, 'exportarMovimientos'])
        ->middleware('can:consultar-kardex-materiales');
    Route::post('/materiales/almacenes/movimientos', [AlmacenMaterialController::class, 'store']);

    Route::prefix('materiales/asignacion-bodegas')->middleware('can:consultar-kardex-materiales')->group(function () {
        Route::get('/', [ReglaBodegaMaterialController::class, 'index']);
        Route::get('/historial', [ReglaBodegaMaterialController::class, 'historial']);
        Route::post('/', [ReglaBodegaMaterialController::class, 'store'])->middleware('can:configurar-capacidad-materiales');
        Route::put('/{id}', [ReglaBodegaMaterialController::class, 'update'])->middleware('can:configurar-capacidad-materiales');
    });

    Route::get('/materiales/bodegas', [BodegaMaterialController::class, 'index'])->middleware('can:consultar-despachos-materiales');
    Route::get('/materiales/bodegas/historial', [BodegaMaterialController::class, 'historial'])->middleware('can:consultar-kardex-materiales');
    Route::post('/materiales/bodegas', [BodegaMaterialController::class, 'store'])->middleware('can:configurar-capacidad-materiales');
    Route::put('/materiales/bodegas/{id}', [BodegaMaterialController::class, 'update'])->middleware('can:configurar-capacidad-materiales');

    Route::get('/materiales/recepciones/eliminaciones', [FotoRecepcionMaterialController::class, 'eliminaciones'])->middleware('can:consultar-eliminaciones-recepciones-materiales');
    Route::get('/materiales/recepciones/eliminaciones/{eliminacion}/fotos/{indice}', [FotoRecepcionMaterialController::class, 'eliminada'])->middleware('can:consultar-eliminaciones-recepciones-materiales');
    Route::prefix('materiales/transporte')->middleware('can:consultar-recepciones-materiales')->group(function () {
        Route::get('/conductor', [DirectorioTransporteController::class, 'conductor']);
        Route::get('/empresa', [DirectorioTransporteController::class, 'empresa']);
        Route::get('/vehiculo', [DirectorioTransporteController::class, 'vehiculo']);
    });
    Route::prefix('materiales/recepciones')->group(function () {
        Route::middleware('can:consultar-recepciones-materiales')->group(function () {
            Route::get('/valores-compra.csv', [RecepcionMaterialController::class, 'exportarValoresCompra'])->middleware('can:consultar-valores-compra-materiales');
            Route::get('/catalogos', [RecepcionMaterialController::class, 'catalogos']);
            Route::get('/folios-pendientes', [RecepcionMaterialController::class, 'foliosPendientes']);
            Route::get('/perfiles-impresion', [PerfilImpresionEtiquetaController::class, 'index']);
            Route::get('/', [RecepcionMaterialController::class, 'index']);
            Route::get('/registro-muestreo/en-blanco', [RecepcionMaterialController::class, 'registroMuestreoEnBlanco']);
            Route::get('/{recepcionMaterial}/fotos', [FotoRecepcionMaterialController::class, 'index']);
            Route::get('/{recepcionMaterial}/fotos.zip', [FotoRecepcionMaterialController::class, 'zip']);
            Route::get('/{recepcionMaterial}/fotos/{foto}/{variante}', [FotoRecepcionMaterialController::class, 'archivo'])->scopeBindings();
            Route::get('/{recepcionMaterial}/registro-muestreo', [RecepcionMaterialController::class, 'registroMuestreo']);
            Route::get('/{recepcionMaterial}/impresiones', [ImpresionEtiquetaMaterialController::class, 'index']);
            Route::get('/{recepcionMaterial}', [RecepcionMaterialController::class, 'show']);
        });

        Route::middleware('can:gestionar-recepciones-materiales')->group(function () {
            Route::post('/importaciones/previsualizar', ImportacionProductosRecepcionMaterialController::class);
            Route::post('/', [RecepcionMaterialController::class, 'store']);
            Route::put('/{recepcionMaterial}', [RecepcionMaterialController::class, 'update']);
            Route::post('/{recepcionMaterial}/fotos', [FotoRecepcionMaterialController::class, 'store']);
            Route::delete('/{recepcionMaterial}/fotos/{foto}', [FotoRecepcionMaterialController::class, 'destroy'])->scopeBindings();
        });
        Route::post('/{recepcionMaterial}/valorizacion', [RecepcionMaterialController::class, 'valorizar'])->middleware('can:valorizar-recepciones-materiales');
        Route::post('/{recepcionMaterial}/regularizar', [RecepcionMaterialController::class, 'regularizar'])->middleware('can:autorizar-recepciones-tardias-materiales');
        Route::post('/{recepcionMaterial}/confirmar', [RecepcionMaterialController::class, 'confirmar'])->middleware('can:confirmar-recepciones-materiales');
        Route::post('/{recepcionMaterial}/etiquetas', [ImpresionEtiquetaMaterialController::class, 'store'])
            ->middleware('can:imprimir-etiquetas-materiales');
        Route::post('/trabajos-impresion/{trabajoImpresionMaterial}/resultado', [ImpresionEtiquetaMaterialController::class, 'resultado'])
            ->middleware('can:imprimir-etiquetas-materiales');

        Route::post('/{recepcionMaterial}/anular', [RecepcionMaterialController::class, 'anular'])
            ->middleware('can:anular-recepciones-materiales');
        Route::put('/{recepcionMaterial}/administrar', [RecepcionMaterialController::class, 'administrar'])
            ->middleware('can:administrar-recepciones-materiales');
        Route::delete('/{recepcionMaterial}', [RecepcionMaterialController::class, 'destroy'])
            ->middleware('can:eliminar-recepciones-materiales');
    });

    Route::prefix('materiales/estandares')->group(function () {
        Route::middleware('can:consultar-estandares-materiales')->group(function () {
            Route::get('/', [EstandarMaterialController::class, 'index']);
            Route::get('/opciones', [EstandarMaterialController::class, 'opciones']);
            Route::get('/items', [EstandarMaterialController::class, 'items']);
            Route::get('/excel', [EstandarMaterialController::class, 'excel']);
            Route::get('/planta', [EstandarOrigenController::class, 'index']);
            Route::get('/{estandarMaterial}', [EstandarMaterialController::class, 'show']);
        });
        Route::put('/planta/configuracion', [EstandarOrigenController::class, 'configurar'])->middleware('can:administrar-accesos');
        Route::middleware('can:administrar-estandares-materiales')->group(function () {
            Route::post('/', [EstandarMaterialController::class, 'store']);
            Route::post('/{estandarMaterial}/versiones', [EstandarMaterialController::class, 'versionar']);
            Route::post('/{estandarMaterial}/copiar', [EstandarMaterialController::class, 'copiar']);
            Route::put('/{estandarMaterial}/estado', [EstandarMaterialController::class, 'estado']);
            Route::post('/planta/lecturas', [EstandarOrigenController::class, 'leer']);
            Route::post('/planta/vinculos/clientes', [EstandarOrigenController::class, 'vincularCliente']);
            Route::post('/planta/vinculos/embalajes', [EstandarOrigenController::class, 'vincularEmbalaje']);
            Route::post('/planta/vinculos/insumos', [EstandarOrigenController::class, 'vincularInsumo']);
            Route::post('/planta/incorporar', [EstandarOrigenController::class, 'incorporar']);
        });
    });

    Route::prefix('materiales/rebajas-estandar')->group(function () {
        Route::middleware('can:consultar-estandares-materiales')->group(function () {
            Route::get('/', [RebajaEstandarController::class, 'index']);
            Route::get('/opciones', [RebajaEstandarController::class, 'opciones']);
            Route::get('/saldos', [RebajaEstandarController::class, 'saldos']);
            Route::get('/excel', [RebajaEstandarController::class, 'excel']);
            Route::post('/previsualizar', [RebajaEstandarController::class, 'previsualizar']);
            Route::get('/{rebajaEstandarMaterial}', [RebajaEstandarController::class, 'show']);
        });
        Route::post('/', [RebajaEstandarController::class, 'store'])->middleware('can:rebajar-estandares-materiales');
    });

    Route::prefix('materiales/transformaciones')->group(function () {
        Route::middleware('can:consultar-transformaciones-materiales')->group(function () {
            Route::get('/consumos', [ConsumosOrdenMaterialController::class, 'index']);
            Route::get('/consumos/ordenes', [ConsumosOrdenMaterialController::class, 'opciones']);
            Route::get('/consumos/excel', [ConsumosOrdenMaterialController::class, 'excel']);
            Route::get('/ordenes/{ordenTransformacionMaterial}/consumos', [ConsumosOrdenMaterialController::class, 'show']);
            Route::get('/recetas', [TransformacionMaterialController::class, 'recetas']);
            Route::get('/ordenes', [TransformacionMaterialController::class, 'ordenes']);
            Route::get('/ordenes/{ordenTransformacionMaterial}/impresiones', [ImpresionEtiquetaMaterialController::class, 'indexTransformacion']);
            Route::get('/ordenes/{ordenTransformacionMaterial}', [TransformacionMaterialController::class, 'mostrarOrden']);
        });

        Route::middleware('can:administrar-recetas-materiales')->group(function () {
            Route::post('/recetas', [TransformacionMaterialController::class, 'guardarReceta']);
            Route::post('/recetas/{recetaMaterial}/versiones', [TransformacionMaterialController::class, 'guardarVersionReceta']);
        });

        Route::middleware('can:gestionar-transformaciones-materiales')->group(function () {
            Route::post('/ordenes', [TransformacionMaterialController::class, 'guardarOrden']);
            Route::post('/ordenes/{ordenTransformacionMaterial}/planificar', [TransformacionMaterialController::class, 'planificar']);
            Route::post('/ordenes/{ordenTransformacionMaterial}/cancelar', [TransformacionMaterialController::class, 'cancelar']);
        });
        Route::post('/lotes/{loteTransformacionMaterial}/revertir', [TransformacionMaterialController::class, 'revertirLote'])
            ->middleware('can:revertir-transformaciones-materiales');

        Route::middleware('can:operar-transformaciones-materiales')->group(function () {
            Route::post('/ordenes/{ordenTransformacionMaterial}/iniciar', [TransformacionMaterialController::class, 'iniciar']);
            Route::post('/ordenes/{ordenTransformacionMaterial}/lotes', [TransformacionMaterialController::class, 'abrirLote']);
            Route::post('/lotes/{loteTransformacionMaterial}/cerrar', [TransformacionMaterialController::class, 'cerrarLote']);
            Route::post('/ordenes/{ordenTransformacionMaterial}/folios-salida/confirmar', [TransformacionMaterialController::class, 'confirmarFolioSalida']);
            Route::post('/ordenes/{ordenTransformacionMaterial}/cerrar', [TransformacionMaterialController::class, 'cerrarOrden']);
            Route::post('/ordenes/{ordenTransformacionMaterial}/etiquetas', [ImpresionEtiquetaMaterialController::class, 'storeTransformacion']);
            Route::post('/trabajos-impresion/{trabajoImpresionMaterial}/resultado', [ImpresionEtiquetaMaterialController::class, 'resultado']);
        });
    });

    Route::middleware('can:consultar-cargas-operacion')->group(function () {
        Route::get('/cargas/operacion-turno', [CargaController::class, 'operacionTurno'])->name('api.cargas.operacion-turno');
        Route::get('/cargas/pendientes', [CargaController::class, 'pendientes']);
        Route::get('/despacho/tablero', TableroDespachoController::class);
        Route::get('/cargas/reingresos', [ReingresoCamaraController::class, 'index']);
        Route::get('/cargas/{carga}/tareas', [DespachoFrigorificoController::class, 'tareas']);
        Route::get('/cargas/{carga}/plan-extraccion', [DespachoFrigorificoController::class, 'planExtraccion']);
        Route::get('/andenes', [AndenController::class, 'index']);
    });
    Route::prefix('despacho-nacional-pt')->middleware('can:consultar-catalogo-cargas')->group(function (): void {
        Route::get('/', [DespachoNacionalPtController::class, 'index']);
        Route::get('/folio', [DespachoNacionalPtController::class, 'folio'])->middleware('can:gestionar-cargas');
        Route::post('/partidas', [DespachoNacionalPtController::class, 'separar'])->middleware('can:gestionar-cargas');
        Route::post('/partidas/{partida}/devolver', [DespachoNacionalPtController::class, 'devolver'])->middleware('can:gestionar-cargas');
        Route::post('/despachos', [DespachoNacionalPtController::class, 'despachar'])->middleware('can:cerrar-despacho-nacional-pt');
    });
    Route::get('/cargas/folios-disponibles', [CargaController::class, 'foliosDisponibles'])
        ->middleware('can:gestionar-cargas');
    Route::get('/cargas/folios-salida-directa-prefrio', [CargaController::class, 'foliosSalidaDirectaPrefrio'])
        ->middleware('can:gestionar-cargas');
    Route::middleware('can:consultar-catalogo-cargas')->group(function () {
        Route::get('/embarques', [EmbarqueController::class, 'index']);
        Route::get('/embarques/{embarque}', [EmbarqueController::class, 'show']);
        Route::get('/cargas/incidencias', [DespachoFrigorificoController::class, 'incidencias']);
        Route::get('/cargas', [CargaController::class, 'index']);
        Route::get('/cargas/{carga}', [CargaController::class, 'show']);
    });
    Route::middleware('can:gestionar-cargas')->group(function () {
        Route::post('/embarques', [EmbarqueController::class, 'store']);
        Route::put('/embarques/{embarque}', [EmbarqueController::class, 'update']);
        Route::post('/embarques/{embarque}/completar', [EmbarqueController::class, 'completar']);
        Route::post('/embarques/{embarque}/confirmar', [EmbarqueController::class, 'confirmar']);
        Route::post('/embarques/{embarque}/cancelar', [EmbarqueController::class, 'cancelar']);
        Route::post('/cargas/despacho-directo-prefrio', [CargaController::class, 'registrarDespachoDirectoPrefrio']);
        Route::post('/cargas/despacho-atrasado', [CargaController::class, 'registrarDespachoAtrasado']);
        Route::post('/cargas', [CargaController::class, 'store']);
        Route::put('/cargas/{carga}', [CargaController::class, 'update']);
        Route::post('/cargas/{carga}/folios', [CargaController::class, 'agregarFolios']);
        Route::post('/cargas/{carga}/segregaciones', [CargaController::class, 'segregarFolios']);
        Route::delete('/cargas/{carga}/folios/{folio}', [CargaController::class, 'quitarFolio']);
        Route::post('/cargas/{carga}/folios/{folio}/cambiar', [CargaController::class, 'cambiarFolio']);
        Route::post('/cargas/{carga}/publicar', [CargaController::class, 'publicar']);
        Route::post('/cargas/{carga}/cancelar', [CargaController::class, 'cancelar']);
        Route::post('/cargas/{carga}/retorno', [CargaController::class, 'registrarRetorno']);
        Route::post('/cargas/{carga}/camion-en-anden', [CargaController::class, 'registrarCamionEnAnden']);
        Route::post('/cargas/{carga}/camion-en-anden/finalizar', [CargaController::class, 'finalizarCamionEnAnden']);
        Route::post('/cargas/{carga}/cerrar-atrasado', [CargaController::class, 'cerrarAtrasado']);
    });
    Route::post('/cargas/asignaciones/{cargaFolio}/incidencias', [DespachoFrigorificoController::class, 'reportarIncidencia']);
    Route::post('/cargas/incidencias/{incidencia}/resolver', [DespachoFrigorificoController::class, 'resolverIncidencia']);
    Route::post('/cargas/asignaciones/{cargaFolio}/enviar-anden', [DespachoFrigorificoController::class, 'enviarAnden']);
    Route::post('/cargas/{carga}/cargados', [DespachoFrigorificoController::class, 'registrarCargado']);
    Route::post('/cargas/asignaciones/{cargaFolio}/deshacer-cargado', [DespachoFrigorificoController::class, 'deshacerCargado']);
    Route::post('/cargas/reingresos/{reingreso}/temperatura', [ReingresoCamaraController::class, 'temperatura'])->whereUuid('reingreso');
    Route::post('/cargas/reingresos/{reingreso}/programar', [ReingresoCamaraController::class, 'programar'])
        ->whereUuid('reingreso')
        ->middleware('can:gestionar-cargas');
    Route::post('/cargas/reingresos/{reingreso}/confirmar-ubicacion', [ReingresoCamaraController::class, 'confirmarUbicacion'])
        ->whereUuid('reingreso')
        ->middleware('can:gestionar-cargas');
    Route::get('/cargas/{carga}/destinos-cierre', [DespachoFrigorificoController::class, 'destinosCierre']);
    Route::post('/cargas/{carga}/cerrar-despacho', [DespachoFrigorificoController::class, 'cerrar']);

    Route::middleware('can:consultar-configuracion-camaras')->group(function () {
        Route::get('/configuracion/camaras', [ConfiguracionCamaraController::class, 'index']);
        Route::get('/configuracion/camaras/siguiente-codigo', [ConfiguracionCamaraController::class, 'siguienteCodigo']);
        Route::get('/configuracion/camaras/{camara}', [ConfiguracionCamaraController::class, 'show']);
    });
    Route::post('/configuracion/camaras', [ConfiguracionCamaraController::class, 'store']);
    Route::put('/configuracion/camaras/{camara}', [ConfiguracionCamaraController::class, 'update'])
        ->middleware('can:administrar-camaras');
    Route::put(
        '/configuracion/camaras/{camara}/bandas/{bandaOperacional}',
        [BandaOperacionalController::class, 'update'],
    )->middleware('can:administrar-camaras');
    Route::delete('/configuracion/camaras/{camara}', [ConfiguracionCamaraController::class, 'destroy'])
        ->middleware('can:administrar-camaras');

    Route::middleware('can:consultar-accesos')->group(function () {
        Route::get('/administracion/accesos', [AdministracionAccesoController::class, 'index']);
        Route::get('/administracion/perfiles-acceso', [PerfilAccesoController::class, 'index']);
        Route::get('/administracion/clientes', [ClienteGlobalController::class, 'index']);
        Route::get('/administracion/temporadas', [AdministracionTemporadaController::class, 'index']);
        Route::get('/administracion/etiquetas/materiales/perfiles', [PerfilImpresionEtiquetaController::class, 'administracion']);
    });
    Route::middleware('can:archivar-temporadas')->group(function () {
        Route::get('/administracion/temporadas/{temporada}/archivos', [ArchivoTemporadaController::class, 'index']);
        Route::post('/administracion/temporadas/{temporada}/archivos', [ArchivoTemporadaController::class, 'store'])
            ->middleware('throttle:3,1');
        Route::get('/administracion/archivos-temporada/{archivo}/descargar', [ArchivoTemporadaController::class, 'descargar']);
    });
    Route::get('/operacion/pines-operadores', [PinOperacionalController::class, 'operadores'])
        ->middleware('can:gestionar-pines-operadores');
    Route::post('/administracion/usuarios/{usuario}/restablecer-pin', [PinOperacionalController::class, 'restablecer'])
        ->middleware('can:restablecer-pin-operacional,usuario');
    Route::get('/materia-prima/hidrocooler/productos', [ProductoHidrocoolerController::class, 'catalogo']);
    Route::middleware('can:administrar-accesos')->group(function () {
        Route::get('/administracion/productos-hidrocooler', [ProductoHidrocoolerController::class, 'index']);
        Route::post('/administracion/productos-hidrocooler', [ProductoHidrocoolerController::class, 'store']);
        Route::put('/administracion/productos-hidrocooler/{productoHidrocooler}', [ProductoHidrocoolerController::class, 'update']);
        Route::get('/administracion/productos-hidrocooler/{productoHidrocooler}/eventos', [ProductoHidrocoolerController::class, 'eventos']);
        Route::get('/administracion/formatos-registro', [FormatoRegistroController::class, 'index']);
        Route::post('/administracion/formatos-registro', [FormatoRegistroController::class, 'store']);
        Route::put('/administracion/formatos-registro/{formatoRegistro}', [FormatoRegistroController::class, 'update']);
        Route::get('/administracion/formatos-registro/{formatoRegistro}/eventos', [FormatoRegistroController::class, 'eventos']);
        Route::get('/administracion/sesiones-acceso', [SesionesAccesoAdministracionController::class, 'index']);
        Route::delete('/administracion/sesiones-acceso/{sesionAcceso}', [SesionesAccesoAdministracionController::class, 'destroy']);
        Route::post('/administracion/perfiles-acceso', [PerfilAccesoController::class, 'store']);
        Route::put('/administracion/perfiles-acceso/{perfilAcceso}', [PerfilAccesoController::class, 'update']);
        Route::patch('/administracion/perfiles-acceso/{perfilAcceso}/temas', [PerfilAccesoController::class, 'actualizarTemas']);
        Route::post('/administracion/usuarios', [AdministracionAccesoController::class, 'crearUsuario']);
        Route::put('/administracion/usuarios/{usuario}', [AdministracionAccesoController::class, 'actualizarUsuario']);
        Route::post('/administracion/dispositivos', [AdministracionAccesoController::class, 'crearDispositivo']);
        Route::post('/administracion/clientes', [ClienteGlobalController::class, 'store']);
        Route::put('/administracion/clientes/{cliente}', [ClienteGlobalController::class, 'update']);
        Route::post('/administracion/temporadas', [AdministracionTemporadaController::class, 'store']);
        Route::put('/administracion/temporadas/{temporada}', [AdministracionTemporadaController::class, 'update']);
        Route::post('/administracion/temporadas/{temporada}/activar', [AdministracionTemporadaController::class, 'activar']);
        Route::post('/administracion/temporadas/{temporada}/declarar-prueba', [AdministracionTemporadaController::class, 'declararPrueba']);
        Route::post('/administracion/temporadas/{temporada}/declarar-productiva', [AdministracionTemporadaController::class, 'declararProductiva']);
        Route::post('/administracion/temporadas/{temporada}/migrar', [AdministracionTemporadaController::class, 'migrar']);
        Route::get('/administracion/temporadas/{temporada}/cierre', [CierreTemporadaController::class, 'diagnostico']);
        Route::post('/administracion/temporadas/{temporada}/cierre/regularizar', [CierreTemporadaController::class, 'regularizar']);
        Route::post('/administracion/temporadas/{temporada}/cierre/avisar', [CierreTemporadaController::class, 'avisar']);
        Route::get('/administracion/temporadas/{temporada}/reinicio-operacional', [ReinicioOperacionalController::class, 'preview']);
        Route::post('/administracion/temporadas/{temporada}/reinicio-operacional', [ReinicioOperacionalController::class, 'store']);
        Route::post('/administracion/etiquetas/materiales/perfiles', [PerfilImpresionEtiquetaController::class, 'store']);
        Route::put('/administracion/etiquetas/materiales/perfiles/{perfilImpresionEtiqueta}', [PerfilImpresionEtiquetaController::class, 'update']);
    });
    Route::middleware('can:gestionar-andenes')->group(function () {
        Route::post('/administracion/andenes', [AndenController::class, 'store']);
        Route::put('/administracion/andenes/{anden}', [AndenController::class, 'update']);
    });
    Route::middleware('can:administrar-catalogos-materiales')->group(function () {
        Route::get('/administracion/materiales/unidades', [UnidadMaterialController::class, 'index']);
        Route::post('/administracion/materiales/unidades', [UnidadMaterialController::class, 'store']);
        Route::get('/administracion/materiales/unidades/historial', [UnidadMaterialController::class, 'historial']);
        Route::put('/administracion/materiales/unidades/{unidadMaterial}', [UnidadMaterialController::class, 'update']);
        Route::get('/administracion/materiales/items/{itemMaterial}/unidades', [UnidadMaterialController::class, 'conversiones']);
        Route::put('/administracion/materiales/items/{itemMaterial}/unidades', [UnidadMaterialController::class, 'guardarConversion']);
        Route::get('/administracion/materiales/clasificaciones', [ClasificacionMaterialController::class, 'index']);
        Route::post('/administracion/materiales/categorias', [ClasificacionMaterialController::class, 'storeCategoria']);
        Route::put('/administracion/materiales/categorias/{categoriaComercialMaterial}', [ClasificacionMaterialController::class, 'updateCategoria']);
        Route::post('/administracion/materiales/tipos-items', [ClasificacionMaterialController::class, 'storeTipo']);
        Route::put('/administracion/materiales/tipos-items/{tipoItemMaterial}', [ClasificacionMaterialController::class, 'updateTipo']);
        Route::get('/administracion/materiales/temporadas', [CatalogoMaterialController::class, 'temporadas']);
        Route::get('/administracion/materiales/clientes', [CatalogoMaterialController::class, 'clientes']);
        Route::get('/administracion/materiales/proveedores', [ProveedorMaterialController::class, 'index']);
        Route::post('/administracion/materiales/proveedores', [ProveedorMaterialController::class, 'store']);
        Route::put('/administracion/materiales/proveedores/{proveedorMaterial}', [ProveedorMaterialController::class, 'update']);
        Route::get('/administracion/materiales/importaciones', [ImportacionCatalogoMaterialController::class, 'index']);
        Route::post('/administracion/materiales/importaciones/previsualizar', [ImportacionCatalogoMaterialController::class, 'previsualizar']);
        Route::post('/administracion/materiales/importaciones/{importacionCatalogoMaterial}/confirmar', [ImportacionCatalogoMaterialController::class, 'confirmar']);
        Route::get('/administracion/materiales/items', [CatalogoMaterialController::class, 'items']);
        Route::post('/administracion/materiales/items', [CatalogoMaterialController::class, 'storeItem']);
        Route::put('/administracion/materiales/items/{itemMaterial}', [CatalogoMaterialController::class, 'updateItem']);
        Route::post('/administracion/materiales/items/{itemMaterial}/regularizar', [CatalogoMaterialController::class, 'regularizarItem']);
        Route::get('/administracion/materiales/destinos', [CatalogoMaterialController::class, 'destinos']);
        Route::post('/administracion/materiales/destinos', [CatalogoMaterialController::class, 'storeDestino']);
        Route::put('/administracion/materiales/destinos/{destinoMaterial}', [CatalogoMaterialController::class, 'updateDestino']);
    });

    Route::post('/camaras/{camara}/sesiones', [SesionEstibaController::class, 'store']);
    Route::post('/sesiones/{sesion}/cerrar', [SesionEstibaController::class, 'cerrar']);
    Route::post('/sesiones/{sesion}/cerrar-forzosamente', [SesionEstibaController::class, 'cerrarForzosamente']);
    Route::get('/movimientos/recientes', [MovimientoController::class, 'recientes']);
    Route::get('/movimientos/consultar-folio', [MovimientoController::class, 'consultarFolio']);
    Route::get('/movimientos/folios-materiales-disponibles', [MovimientoController::class, 'buscarFoliosMateriales']);
    Route::post('/movimientos/ubicar', [MovimientoController::class, 'ubicar']);
    Route::post('/movimientos/mover', [MovimientoController::class, 'mover']);

    Route::middleware('can:operar-camaras-materiales')->group(function () {
        Route::get('/materiales/tomas/conteo', [TomaInventarioMaterialController::class, 'conteo']);
        Route::post('/materiales/tomas/posiciones/{tarea}/contar', [TomaInventarioMaterialController::class, 'contar']);
    });
    Route::middleware('can:supervisar-camaras-materiales')->group(function () {
        Route::get('/materiales/tomas', [TomaInventarioMaterialController::class, 'index']);
        Route::post('/materiales/tomas', [TomaInventarioMaterialController::class, 'store']);
        Route::get('/materiales/tomas/{toma}', [TomaInventarioMaterialController::class, 'show']);
        Route::get('/materiales/tomas/{toma}/excel', [TomaInventarioMaterialController::class, 'excel']);
        Route::get('/materiales/tomas/{toma}/acta', [TomaInventarioMaterialController::class, 'pdf']);
        Route::post('/materiales/tomas/{toma}/{accion}', [TomaInventarioMaterialController::class, 'operar'])->whereIn('accion', ['abrir', 'revisar', 'aprobar', 'anular']);
        Route::post('/materiales/tomas/resultados/{resultado}/decidir', [TomaInventarioMaterialController::class, 'decidir']);
    });
    Route::post('/verificaciones-ubicacion/incidencias/{incidencia}/resolver', ResolverIncidenciaVerificacionController::class);

    Route::get('/verificaciones-ubicacion/actual', [VerificacionUbicacionController::class, 'actual'])->middleware('can:operar-verificaciones-ubicacion');
    Route::get('/verificaciones-ubicacion/material', [VerificacionUbicacionController::class, 'material'])->middleware('can:operar-verificaciones-ubicacion');
    Route::post('/verificaciones-ubicacion/items/{item}/resultado', [VerificacionUbicacionController::class, 'registrar'])->middleware('can:operar-verificaciones-ubicacion');

    Route::middleware('can:operar-camaras-productos')->group(function () {
        Route::get('/planes-operacionales', [PlanOperacionalController::class, 'index']);
        Route::get('/planes-operacionales/{planOperacional}', [PlanOperacionalController::class, 'show']);
        Route::get('/tareas-movimiento', [PlanOperacionalController::class, 'tareas']);
        Route::get('/tareas-movimiento/{tareaMovimiento}/estado-propio', [PlanOperacionalController::class, 'estadoPropio']);
        Route::post('/tareas-movimiento/{tareaMovimiento}/asumir', [PlanOperacionalController::class, 'asumir']);
        Route::post('/tareas-movimiento/{tareaMovimiento}/renovar', [PlanOperacionalController::class, 'renovar']);
        Route::post('/tareas-movimiento/{tareaMovimiento}/liberar', [PlanOperacionalController::class, 'liberar']);
    });

    Route::delete('/acceso-tablet', [AccesoTabletController::class, 'destroy']);
    Route::get('/acceso-oficina', [AccesoOficinaController::class, 'show']);
    Route::delete('/acceso-oficina', [AccesoOficinaController::class, 'destroy']);
    Route::get('/usuario/perfil', [FotoPerfilUsuarioController::class, 'perfil']);
    Route::get('/usuario/foto-perfil', [FotoPerfilUsuarioController::class, 'show']);
    Route::post('/usuario/foto-perfil', [FotoPerfilUsuarioController::class, 'store'])->middleware('throttle:10,1');
    Route::delete('/usuario/foto-perfil', [FotoPerfilUsuarioController::class, 'destroy']);
});

// Portal de clientes: solo usuarios de cliente, siempre acotados a sus exportadoras.
Route::middleware(['auth:sanctum', 'can:portal-cliente'])->prefix('portal')->group(function (): void {
    Route::get('/contexto', [PortalClienteController::class, 'contexto']);
    Route::prefix('/clientes/{cliente}')->whereUuid('cliente')->group(function (): void {
        Route::get('/resumen', [PortalClienteController::class, 'resumen']);
        Route::get('/recepciones', [PortalClienteController::class, 'recepciones']);
        Route::get('/embarques', [PortalClienteController::class, 'embarques']);
        Route::get('/folios', [PortalClienteController::class, 'folios']);
        Route::get('/materiales', [PortalClienteController::class, 'materiales']);
        Route::get('/horarios', [PortalClienteController::class, 'horarios']);
        Route::get('/solicitudes-carga', [PortalClienteController::class, 'solicitudes']);
        Route::post('/solicitudes-carga', [PortalClienteController::class, 'solicitar'])->middleware('throttle:20,1');
        Route::post('/solicitudes-carga/{solicitud}/anular', [PortalClienteController::class, 'anular'])->whereUuid('solicitud');
    });
});

// Despacho responde las solicitudes de horario de los clientes.
Route::middleware('auth:sanctum')->prefix('solicitudes-carga-clientes')->group(function (): void {
    Route::get('/', [SolicitudCargaClienteController::class, 'index'])->middleware('can:consultar-catalogo-cargas');
    Route::post('/{solicitud}/aceptar', [SolicitudCargaClienteController::class, 'aceptar'])->whereUuid('solicitud')->middleware('can:gestionar-cargas');
    Route::post('/{solicitud}/rechazar', [SolicitudCargaClienteController::class, 'rechazar'])->whereUuid('solicitud')->middleware('can:gestionar-cargas');
});

// Accesos → Usuarios de clientes.
Route::middleware('auth:sanctum')->prefix('administracion/usuarios-clientes')->group(function (): void {
    Route::get('/', [UsuarioClienteAdministracionController::class, 'index']);
    Route::post('/', [UsuarioClienteAdministracionController::class, 'store'])->middleware('can:administrar-accesos');
    Route::put('/{usuario}', [UsuarioClienteAdministracionController::class, 'update'])->middleware('can:administrar-accesos');
});

<?php

namespace App\Providers;

use App\Enums\ContenidoCamara;
use App\Enums\RolUsuario;
use App\Events\EventoCargaRegistrado;
use App\Listeners\CrearNotificacionesOperacionales;
use App\Models\AnulacionValidacionPallet;
use App\Models\AutorizacionSagFolio;
use App\Models\Carga;
use App\Models\CargaFolio;
use App\Models\CorreccionValidacionPallet;
use App\Models\CustodiaTemporalManiobra;
use App\Models\DestinoLoteInspeccionSag;
use App\Models\EventoCarga;
use App\Models\EventoPrefrio;
use App\Models\Folio;
use App\Models\IncidenciaCargaFolio;
use App\Models\LoteInspeccionSag;
use App\Models\LoteInspeccionSagFolio;
use App\Models\ManiobraOperacional;
use App\Models\Movimiento;
use App\Models\PersonalAccessToken;
use App\Models\PresenciaCargaAnden;
use App\Models\ProcesoPrefrio;
use App\Models\ProcesoPrefrioFolio;
use App\Models\RegistroHabilitacionAlmacenamiento;
use App\Models\Repaletizaje;
use App\Models\RepaletizajeDetalle;
use App\Models\RepaletizajeResultado;
use App\Models\ReservaCargaFolio;
use App\Models\ReservaPosicionInspeccionSag;
use App\Models\ReservaTareaMovimiento;
use App\Models\ResultadoDestinoInspeccionSag;
use App\Models\TareaMovimiento;
use App\Models\UbicacionActual;
use App\Models\User;
use App\Models\ValidacionPallet;
use App\Observers\AuditarCambioTransicionOperacionalObserver;
use App\Observers\DisponibilidadCamareroObserver;
use App\Observers\EventoCargaObserver;
use App\Observers\InvalidarBandejasOperacionalesObserver;
use App\Observers\InvalidarPanelGerencialObserver;
use App\Observers\ReplanificarDesocupacionMovimientoObserver;
use App\Observers\ReplanificarOportunidadReordenamientoObserver;
use App\Observers\ReplanificarSegregacionMovimientoObserver;
use App\Observers\SolicitarArbitrajePlanificadorObserver;
use App\Observers\UbicacionActualObserver;
use App\Services\Autorizacion\AlcanceOperacionalUsuario;
use App\Services\Jornadas\CalendarioOperativo;
use App\Services\Planificador\ServicioSaludProcesos;
use App\Services\Temporadas\ServicioTemporadaActiva;
use App\Services\Transiciones\ContextoEjecucionTransicionOperacional;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(ContextoEjecucionTransicionOperacional::class);
        $this->app->scoped(ServicioTemporadaActiva::class);
        $this->app->scoped(CalendarioOperativo::class);

        if ($this->app->environment('local') &&
            class_exists(\Laravel\Telescope\TelescopeServiceProvider::class)) {
            $this->app->register(\Laravel\Telescope\TelescopeServiceProvider::class);
            $this->app->register(TelescopeServiceProvider::class);
        }
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Queue::looping(fn () => app(ServicioSaludProcesos::class)->marcarWorker());

        RateLimiter::for(
            'existencias-cortes',
            fn (Request $request): Limit => Limit::perMinute(3)->by(
                'existencias:cortes:usuario:'.($request->user()?->id ?? $request->ip()),
            ),
        );
        RateLimiter::for('existencias-consultas', function (Request $request): array {
            $token = trim((string) $request->query('token', ''));
            $identificador = $token !== '' ? hash('sha256', $token) : 'sin-token';

            return [
                Limit::perMinute(6)->by('existencias:consultas:token:'.$identificador),
                Limit::perMinute(30)->by('existencias:consultas:ip:'.$request->ip()),
            ];
        });

        Sanctum::usePersonalAccessTokenModel(PersonalAccessToken::class);
        EventoCarga::observe(EventoCargaObserver::class);
        UbicacionActual::observe(UbicacionActualObserver::class);
        Movimiento::observe(ReplanificarSegregacionMovimientoObserver::class);
        Movimiento::observe(ReplanificarOportunidadReordenamientoObserver::class);
        Movimiento::observe(ReplanificarDesocupacionMovimientoObserver::class);
        foreach ([
            Folio::class,
            UbicacionActual::class,
            Movimiento::class,
            RegistroHabilitacionAlmacenamiento::class,
            ValidacionPallet::class,
            CorreccionValidacionPallet::class,
            AnulacionValidacionPallet::class,
            ProcesoPrefrio::class,
            ProcesoPrefrioFolio::class,
            EventoPrefrio::class,
            Carga::class,
            CargaFolio::class,
            ReservaCargaFolio::class,
            EventoCarga::class,
            IncidenciaCargaFolio::class,
            PresenciaCargaAnden::class,
            Repaletizaje::class,
            RepaletizajeDetalle::class,
            RepaletizajeResultado::class,
            LoteInspeccionSag::class,
            LoteInspeccionSagFolio::class,
            DestinoLoteInspeccionSag::class,
            ResultadoDestinoInspeccionSag::class,
            AutorizacionSagFolio::class,
            ReservaPosicionInspeccionSag::class,
            ManiobraOperacional::class,
            TareaMovimiento::class,
            ReservaTareaMovimiento::class,
        ] as $modeloAuditable) {
            $modeloAuditable::observe(AuditarCambioTransicionOperacionalObserver::class);
        }
        foreach (InvalidarPanelGerencialObserver::modelosObservados() as $modelo) {
            $modelo::observe(InvalidarPanelGerencialObserver::class);
        }
        foreach (InvalidarBandejasOperacionalesObserver::modelosObservados() as $modelo) {
            $modelo::observe(InvalidarBandejasOperacionalesObserver::class);
        }
        foreach (SolicitarArbitrajePlanificadorObserver::modelosObservados() as $modelo) {
            $modelo::observe(SolicitarArbitrajePlanificadorObserver::class);
        }
        foreach ([TareaMovimiento::class, ManiobraOperacional::class, CustodiaTemporalManiobra::class] as $modelo) {
            $modelo::observe(DisponibilidadCamareroObserver::class);
        }
        Event::listen(EventoCargaRegistrado::class, CrearNotificacionesOperacionales::class);

        $alcance = app(AlcanceOperacionalUsuario::class);

        // Un usuario de cliente no recibe ningún permiso interno, aunque una regla lo olvide.
        Gate::before(fn (User $usuario, string $habilidad): ?bool => $usuario->esCliente() && $habilidad !== 'portal-cliente' ? false : null);
        Gate::define('portal-cliente', fn (User $usuario): bool => $usuario->esCliente() && $usuario->activo);
        Gate::define('consolidar-existencia-pt', fn (User $usuario): bool => $usuario->activo
            && $usuario->rol === RolUsuario::Administrador
            && $alcance->puedeConsultarCatalogoCargas($usuario)
            && $alcance->puedeConsultarValidacionesPallet($usuario)
            && ($usuario->perfilAcceso?->rol_base ?? $usuario->rol) === RolUsuario::Administrador);
        Gate::define('moderar-chat-interno', fn (User $usuario): bool => $usuario->activo && $usuario->rol === RolUsuario::Administrador);
        Gate::define('usar-comunicaciones-internas', fn (User $usuario): bool => $usuario->activo && ! $usuario->esCliente());
        Gate::define('controlar-personal-frigorifico', fn (User $usuario): bool => $alcance->puedeControlarPersonalFrigorifico($usuario));

        Gate::define(
            'consultar-configuracion-camaras',
            fn (User $usuario): bool => $alcance->puedeConsultarConfiguracionCamaras($usuario),
        );
        Gate::define(
            'crear-camaras-productos',
            fn (User $usuario): bool => $alcance->puedeCrearCamara(
                $usuario,
                ContenidoCamara::Productos,
            ),
        );
        Gate::define(
            'crear-camaras-materiales',
            fn (User $usuario): bool => $alcance->puedeCrearCamara(
                $usuario,
                ContenidoCamara::Materiales,
            ),
        );
        Gate::define(
            'crear-camaras-materia-prima',
            fn (User $usuario): bool => $alcance->puedeCrearCamara(
                $usuario,
                ContenidoCamara::MateriaPrima,
            ),
        );
        Gate::define(
            'operar-verificaciones-ubicacion',
            fn (User $usuario): bool => $alcance->puedeOperarCamara($usuario, ContenidoCamara::Productos)
                || $alcance->puedeOperarCamara($usuario, ContenidoCamara::Materiales),
        );
        Gate::define(
            'operar-camaras-productos',
            fn (User $usuario): bool => $alcance->puedeOperarCamara(
                $usuario,
                ContenidoCamara::Productos,
            ),
        );
        Gate::define(
            'operar-camaras-materiales',
            fn (User $usuario): bool => $alcance->puedeOperarCamara(
                $usuario,
                ContenidoCamara::Materiales,
            ),
        );
        Gate::define(
            'supervisar-camaras-productos',
            fn (User $usuario): bool => $alcance->puedeSupervisarCamara(
                $usuario,
                ContenidoCamara::Productos,
            ),
        );
        Gate::define(
            'supervisar-camaras-materiales',
            fn (User $usuario): bool => $alcance->puedeSupervisarCamara(
                $usuario,
                ContenidoCamara::Materiales,
            ),
        );
        Gate::define(
            'consultar-control-ambiental',
            fn (User $usuario): bool => $alcance->puedeConsultarControlAmbiental($usuario),
        );
        Gate::define(
            'registrar-control-ambiental',
            fn (User $usuario): bool => $alcance->puedeRegistrarControlAmbiental($usuario),
        );
        Gate::define(
            'corregir-control-ambiental',
            fn (User $usuario): bool => $alcance->puedeCorregirControlAmbiental($usuario),
        );
        Gate::define(
            'administrar-camaras',
            fn (User $usuario): bool => $alcance->puedeAdministrarCamaras($usuario),
        );
        Gate::define(
            'administrar-accesos',
            fn (User $usuario): bool => $alcance->puedeAdministrarAccesos($usuario),
        );
        Gate::define(
            'consultar-accesos',
            fn (User $usuario): bool => $alcance->puedeConsultarAccesos($usuario),
        );
        Gate::define(
            'cambiar-atributos-pt',
            fn (User $usuario): bool => $alcance->puedeCambiarAtributosPt($usuario),
        );
        Gate::define('usar-asistente', fn (User $usuario): bool => $alcance->puedeUsarAsistente($usuario));
        Gate::define('administrar-asistente', fn (User $usuario): bool => $alcance->puedeAdministrarAsistente($usuario));
        Gate::define(
            'consultar-integridad-operacional',
            fn (User $usuario): bool => $alcance->puedeConsultarIntegridadOperacional($usuario),
        );
        Gate::define(
            'ejecutar-integridad-operacional',
            fn (User $usuario): bool => $alcance->puedeEjecutarIntegridadOperacional($usuario),
        );
        Gate::define('revisar-porteria', fn (User $usuario): bool => $alcance->puedeRevisarPorteria($usuario));
        Gate::define('consultar-porteria', fn (User $usuario): bool => $alcance->puedeConsultarPorteria($usuario));
        Gate::define('registrar-porteria', fn (User $usuario): bool => $alcance->puedeRegistrarPorteria($usuario));
        Gate::define('administrar-porteria', fn (User $usuario): bool => $alcance->puedeAdministrarPorteria($usuario));
        Gate::define('registrar-pagos-proveedores', fn (User $usuario): bool => $alcance->puedeRegistrarPagosProveedores($usuario));
        Gate::define('consultar-costos-comex', fn (User $usuario): bool => $alcance->puedeConsultarCostosComex($usuario));
        Gate::define('gestionar-costos-comex', fn (User $usuario): bool => $alcance->puedeGestionarCostosComex($usuario));
        Gate::define('consultar-proveedores-finanzas', fn (User $usuario): bool => $alcance->puedeConsultarProveedoresFinanzas($usuario));
        Gate::define('gestionar-proveedores-finanzas', fn (User $usuario): bool => $alcance->puedeGestionarProveedoresFinanzas($usuario));
        Gate::define(
            'consultar-finanzas',
            fn (User $usuario): bool => $alcance->puedeConsultarFinanzas($usuario),
        );
        Gate::define(
            'capturar-hechos-finanzas',
            fn (User $usuario): bool => $alcance->puedeCapturarHechosFinanzas($usuario),
        );
        Gate::define(
            'gestionar-tarifas-finanzas',
            fn (User $usuario): bool => $alcance->puedeGestionarTarifasFinanzas($usuario),
        );
        Gate::define(
            'cerrar-prefactura-finanzas',
            fn (User $usuario): bool => $alcance->puedeCerrarPrefacturaFinanzas($usuario),
        );
        Gate::define(
            'reabrir-prefactura-finanzas',
            fn (User $usuario): bool => $alcance->puedeReabrirPrefacturaFinanzas($usuario),
        );
        Gate::define('consultar-rrhh', fn (User $usuario): bool => $alcance->puedeConsultarRrhh($usuario));
        Gate::define('consultar-remuneraciones-rrhh', fn (User $usuario): bool => $alcance->puedeConsultarRemuneracionesRrhh($usuario));
        Gate::define('gestionar-remuneraciones-rrhh', fn (User $usuario): bool => $alcance->puedeGestionarRemuneracionesRrhh($usuario));
        Gate::define('gestionar-rrhh', fn (User $usuario): bool => $alcance->puedeGestionarRrhh($usuario));
        Gate::define('marcar-rrhh', fn (User $usuario): bool => $alcance->puedeMarcarRrhh($usuario));
        Gate::define('consultar-comex', fn (User $usuario): bool => $alcance->puedeConsultarComex($usuario));
        Gate::define('gestionar-documentos-comex', fn (User $usuario): bool => $alcance->puedeGestionarDocumentosComex($usuario));
        Gate::define('configurar-comex', fn (User $usuario): bool => $alcance->puedeConfigurarComex($usuario));
        Gate::define('consultar-comercial-comex', fn (User $usuario): bool => $alcance->puedeConsultarComercialComex($usuario));
        Gate::define('gestionar-comercial-comex', fn (User $usuario): bool => $alcance->puedeGestionarComercialComex($usuario));
        Gate::define('aprobar-comercial-comex', fn (User $usuario): bool => $alcance->puedeAprobarComercialComex($usuario));
        Gate::define(
            'reiniciar-datos-operacionales',
            fn (User $usuario): bool => $usuario->activo
                && $usuario->rol === RolUsuario::Administrador,
        );
        Gate::define(
            'cerrar-despacho-nacional-pt',
            fn (User $usuario): bool => $alcance->puedeCerrarDespachoFrigorifico($usuario),
        );
        Gate::define(
            'gestionar-cargas',
            fn (User $usuario): bool => $alcance->puedeGestionarCargas($usuario),
        );
        Gate::define(
            'autorizar-sobrecupo-embarques',
            fn (User $usuario): bool => $alcance->puedeAutorizarSobrecupoEmbarques($usuario),
        );
        Gate::define(
            'consultar-cargas-operacion',
            fn (User $usuario): bool => $alcance->puedeConsultarCargas($usuario),
        );
        Gate::define(
            'consultar-catalogo-cargas',
            fn (User $usuario): bool => $alcance->puedeConsultarCatalogoCargas($usuario),
        );
        Gate::define(
            'gestionar-andenes',
            fn (User $usuario): bool => $alcance->puedeGestionarAndenes($usuario),
        );
        Gate::define(
            'administrar-catalogos-materiales',
            fn (User $usuario): bool => $alcance->puedeAdministrarCatalogosMateriales($usuario),
        );
        Gate::define(
            'editar-niveles-stock-materiales',
            fn (User $usuario): bool => $alcance->puedeEditarNivelesStockMateriales($usuario),
        );
        Gate::define('consultar-catalogo-items-materiales', fn (User $usuario): bool => $alcance->puedeConsultarCatalogoItemsMateriales($usuario));
        Gate::define('editar-fotos-items-materiales', fn (User $usuario): bool => $alcance->puedeEditarNivelesStockMateriales($usuario));
        Gate::define('ver-fotos-items-materiales', fn (User $usuario): bool => $alcance->puedeConsultarCatalogoItemsMateriales($usuario) || $alcance->puedeConsultarOficinaConsultas($usuario));
        Gate::define(
            'gestionar-despachos-materiales',
            fn (User $usuario): bool => $alcance->puedeGestionarDespachosMateriales($usuario),
        );
        Gate::define(
            'consultar-despachos-materiales',
            fn (User $usuario): bool => $alcance->puedeConsultarDespachosMateriales($usuario),
        );
        Gate::define(
            'retirar-materiales',
            fn (User $usuario): bool => $alcance->puedeRetirarMateriales($usuario),
        );
        Gate::define(
            'cancelar-despachos-materiales',
            fn (User $usuario): bool => $alcance->puedeCancelarDespachosMateriales($usuario),
        );
        Gate::define(
            'consultar-kardex-materiales',
            fn (User $usuario): bool => $alcance->puedeConsultarKardexMateriales($usuario),
        );
        Gate::define('configurar-capacidad-materiales', fn (User $usuario): bool => $alcance->puedeConfigurarCapacidadMateriales($usuario));
        Gate::define('medir-cargas-materiales', fn (User $usuario): bool => $alcance->puedeMedirCargasMateriales($usuario));
        Gate::define(
            'transferir-folios-materiales-clientes',
            fn (User $usuario): bool => $alcance->puedeTransferirFoliosMaterialesClientes($usuario),
        );
        Gate::define(
            'corregir-items-estibados-materiales',
            fn (User $usuario): bool => $alcance->puedeCorregirItemsEstibadosMateriales($usuario),
        );
        Gate::define(
            'gestionar-bloqueos-materiales',
            fn (User $usuario): bool => $alcance->puedeGestionarBloqueosMateriales($usuario),
        );
        Gate::define(
            'consultar-recepciones-materiales',
            fn (User $usuario): bool => $alcance->puedeConsultarRecepcionesMateriales($usuario),
        );
        Gate::define(
            'gestionar-recepciones-materiales',
            fn (User $usuario): bool => $alcance->puedeGestionarRecepcionesMateriales($usuario),
        );
        Gate::define(
            'anular-recepciones-materiales',
            fn (User $usuario): bool => $alcance->puedeAnularRecepcionesMateriales($usuario),
        );
        Gate::define(
            'administrar-recepciones-materiales',
            fn (User $usuario): bool => $alcance->puedeAdministrarRecepcionesMateriales($usuario),
        );
        Gate::define('consultar-valores-compra-materiales', fn (User $usuario): bool => $alcance->puedeConsultarValoresCompraMateriales($usuario));
        Gate::define('valorizar-recepciones-materiales', fn (User $usuario): bool => $alcance->puedeValorizarRecepcionesMateriales($usuario));
        Gate::define('confirmar-recepciones-materiales', fn (User $usuario): bool => $alcance->puedeConfirmarRecepcionesMateriales($usuario));
        Gate::define('eliminar-recepciones-materiales', fn (User $usuario): bool => $alcance->puedeEliminarRecepcionesMateriales($usuario));
        Gate::define('supervisar-recepciones-materiales', fn (User $usuario): bool => $alcance->puedeSupervisarRecepcionesMateriales($usuario));
        Gate::define('aprobar-ajustes-materiales', fn (User $usuario): bool => $alcance->puedeAprobarAjustesMateriales($usuario));
        Gate::define('autorizar-recepciones-tardias-materiales', fn (User $usuario): bool => $alcance->puedeAutorizarRecepcionesTardiasMateriales($usuario));
        Gate::define('autorizar-despachos-tardios-materiales', fn (User $usuario): bool => $alcance->puedeAutorizarDespachosTardiosMateriales($usuario));
        Gate::define('consultar-eliminaciones-recepciones-materiales', fn (User $usuario): bool => $alcance->puedeAdministrarRecepcionesMateriales($usuario) || $alcance->puedeEliminarRecepcionesMateriales($usuario));

        Gate::define(
            'imprimir-etiquetas-materiales',
            fn (User $usuario): bool => $alcance->puedeImprimirEtiquetasMateriales($usuario),
        );
        Gate::define(
            'consultar-transformaciones-materiales',
            fn (User $usuario): bool => $alcance->puedeConsultarTransformacionesMateriales($usuario),
        );
        Gate::define(
            'gestionar-transformaciones-materiales',
            fn (User $usuario): bool => $alcance->puedeGestionarTransformacionesMateriales($usuario),
        );
        Gate::define(
            'operar-transformaciones-materiales',
            fn (User $usuario): bool => $alcance->puedeOperarTransformacionesMateriales($usuario),
        );
        Gate::define(
            'revertir-transformaciones-materiales',
            fn (User $usuario): bool => $alcance->puedeRevertirTransformacionesMateriales($usuario),
        );
        Gate::define(
            'administrar-recetas-materiales',
            fn (User $usuario): bool => $alcance->puedeAdministrarRecetasMateriales($usuario),
        );
        Gate::define('consultar-estandares-materiales', fn (User $usuario): bool => $alcance->puedeConsultarEstandaresMateriales($usuario));
        Gate::define('administrar-estandares-materiales', fn (User $usuario): bool => $alcance->puedeAdministrarEstandaresMateriales($usuario));
        Gate::define('rebajar-estandares-materiales', fn (User $usuario): bool => $alcance->puedeRebajarEstandaresMateriales($usuario));
        Gate::define('consultar-recepciones-fruta-embalada', fn (User $usuario): bool => $alcance->puedeConsultarRecepcionesFrutaEmbalada($usuario));
        Gate::define('anular-recepciones-fruta-embalada', fn (User $usuario): bool => $alcance->puedeAnularRecepcionesFrutaEmbalada($usuario));
        Gate::define('gestionar-recepciones-fruta-embalada', fn (User $usuario): bool => $alcance->puedeGestionarRecepcionesFrutaEmbalada($usuario));

        Gate::define(
            'validar-pallets',
            fn (User $usuario): bool => $alcance->puedeValidarPallets($usuario),
        );
        Gate::define(
            'rechazar-pallets',
            fn (User $usuario): bool => $alcance->puedeRechazarPallets($usuario),
        );
        Gate::define(
            'registrar-repaletizajes',
            fn (User $usuario): bool => $alcance->puedeRegistrarRepaletizajes($usuario),
        );
        Gate::define(
            'anular-repaletizajes',
            fn (User $usuario): bool => $alcance->puedeAnularRepaletizajes($usuario),
        );
        Gate::define(
            'consultar-repaletizajes',
            fn (User $usuario): bool => $alcance->puedeConsultarRepaletizajes($usuario),
        );
        Gate::define('consultar-control-despacho', fn (User $usuario): bool => $alcance->puedeConsultarControlDespacho($usuario));
        Gate::define('registrar-control-despacho', fn (User $usuario): bool => $alcance->puedeRegistrarControlDespacho($usuario));
        Gate::define('reabrir-control-despacho', fn (User $usuario): bool => $alcance->puedeReabrirControlDespacho($usuario));
        Gate::define(
            'consultar-validaciones-pallet',
            fn (User $usuario): bool => $alcance->puedeConsultarValidacionesPallet($usuario),
        );
        Gate::define('imprimir-etiquetas-pt', fn (User $usuario): bool => $alcance->puedeImprimirEtiquetasPt($usuario));
        Gate::define('gestionar-plantillas-etiqueta-caja', fn (User $usuario): bool => $alcance->puedeGestionarPlantillasEtiquetaCaja($usuario));
        Gate::define('gestionar-conciliaciones-validacion', fn (User $usuario): bool => $alcance->puedeGestionarConciliacionesValidacion($usuario));
        Gate::define(
            'corregir-validaciones-pallet',
            fn (User $usuario): bool => $alcance->puedeCorregirValidacionesPallet($usuario),
        );
        Gate::define(
            'administrar-catalogos-validacion',
            fn (User $usuario): bool => $alcance->puedeAdministrarCatalogosValidacion($usuario),
        );
        Gate::define(
            'consultar-catalogos-validacion',
            fn (User $usuario): bool => $alcance->puedeConsultarCatalogosValidacion($usuario),
        );
        Gate::define(
            'consultar-prefrio',
            fn (User $usuario): bool => $alcance->puedeConsultarPrefrio($usuario),
        );
        Gate::define('consultar-contraparte-sag', fn (User $usuario): bool => $alcance->puedeConsultarContraparteSag($usuario));
        Gate::define('gestionar-contraparte-sag', fn (User $usuario): bool => $alcance->puedeGestionarContraparteSag($usuario));
        Gate::define('gestionar-lotes-retenidos-sag', fn (User $usuario): bool => $alcance->puedeGestionarRetencionesLoteSag($usuario));
        Gate::define(
            'consultar-inspeccion-sag',
            fn (User $usuario): bool => $alcance->puedeConsultarInspeccionSag($usuario),
        );
        Gate::define(
            'gestionar-inspeccion-sag',
            fn (User $usuario): bool => $alcance->puedeGestionarInspeccionSag($usuario),
        );
        Gate::define(
            'operar-prefrio',
            fn (User $usuario): bool => $alcance->puedeOperarPrefrio($usuario),
        );
        Gate::define(
            'supervisar-prefrio',
            fn (User $usuario): bool => $alcance->puedeSupervisarPrefrio($usuario),
        );
        Gate::define(
            'administrar-tuneles-prefrio',
            fn (User $usuario): bool => $alcance->puedeAdministrarTunelesPrefrio($usuario),
        );
        Gate::define(
            'corregir-procesos-prefrio',
            fn (User $usuario): bool => $usuario->activo
                && $usuario->rol === RolUsuario::Administrador,
        );
        Gate::define(
            'consultar-panel-gerencial',
            fn (User $usuario): bool => $alcance->puedeConsultarPanelGerencial($usuario),
        );
        Gate::define(
            'administrar-plano-planta',
            fn (User $usuario): bool => $usuario->activo
                && $usuario->rol === RolUsuario::Administrador,
        );
        Gate::define(
            'consultar-romana',
            fn (User $usuario): bool => $alcance->puedeConsultarRomana($usuario),
        );
        Gate::define(
            'operar-romana',
            fn (User $usuario): bool => $alcance->puedeOperarRomana($usuario),
        );
        Gate::define('configurar-taras-romana', fn (User $usuario): bool => $usuario->activo
            && $usuario->rol === RolUsuario::Administrador && $alcance->puedeConsultarRomana($usuario));
        Gate::define('anular-recepciones-romana', fn (User $usuario): bool => $usuario->activo
            && $usuario->rol === RolUsuario::Administrador && $alcance->puedeConsultarRomana($usuario));
        // Liberar una Validación MP tomada que nadie confirma, para que la tome otro validador.
        Gate::define('liberar-validacion-mp', fn (User $usuario): bool => $usuario->activo
            && $usuario->rol === RolUsuario::Administrador && $alcance->puedeConsultarRomana($usuario));
        Gate::define('eliminar-recepciones-romana', fn (User $usuario): bool => $usuario->activo
            && $usuario->rol === RolUsuario::Administrador && $alcance->puedeConsultarRomana($usuario));
        Gate::define('corregir-peso-bruto-romana', fn (User $usuario): bool => $usuario->activo
            && $usuario->rol === RolUsuario::Administrador && $alcance->puedeConsultarRomana($usuario));
        // Corrección transversal de tara: rehace neto y lotes aunque existan entregas a proceso. Solo administración.
        Gate::define('corregir-tara-romana', fn (User $usuario): bool => $usuario->activo
            && $usuario->rol === RolUsuario::Administrador && $alcance->puedeConsultarRomana($usuario));
        // Corrección de una recepción ya validada (guías, envases, conteos y destare): solo administración.
        Gate::define('corregir-recepciones-validadas', fn (User $usuario): bool => $usuario->activo
            && $usuario->rol === RolUsuario::Administrador && $alcance->puedeConsultarRomana($usuario));
        // Solo administración elimina un folio que la tablet creó sin Validación PT.
        Gate::define('eliminar-folios-manuales', fn (User $usuario): bool => $usuario->activo
            && $usuario->rol === RolUsuario::Administrador);
        Gate::define(
            'corregir-fecha-real-romana',
            fn (User $usuario): bool => $alcance->puedeCorregirFechaRealRomana($usuario),
        );
        Gate::define(
            'corregir-recepciones-romana',
            fn (User $usuario): bool => $alcance->puedeCorregirRecepcionesRomana($usuario),
        );
        Gate::define(
            'validar-mp',
            fn (User $usuario): bool => $alcance->puedeValidarMp($usuario),
        );
        Gate::define(
            'auditar-defectos-recepcion-mp',
            fn (User $usuario): bool => $alcance->puedeAuditarDefectosRecepcionMp($usuario),
        );
        Gate::define(
            'consultar-materia-prima',
            fn (User $usuario): bool => $alcance->puedeConsultarMateriaPrima($usuario),
        );
        Gate::define(
            'gestionar-lotes-materia-prima',
            fn (User $usuario): bool => $alcance->puedeGestionarLotesMateriaPrima($usuario),
        );
        Gate::define('corregir-numero-lote-mp', fn (User $usuario): bool => $usuario->activo
            && $usuario->rol === RolUsuario::Administrador && $alcance->puedeConsultarMateriaPrima($usuario));
        Gate::define('ubicar-lotes-camara-mp', fn (User $usuario): bool => $alcance->puedeUbicarLotesCamaraMp($usuario));
        Gate::define('consultar-plano-camaras-mp', fn (User $usuario): bool => $alcance->puedeUbicarLotesCamaraMp($usuario)
            || $alcance->puedeConsultarMateriaPrima($usuario));
        Gate::define(
            'supervisar-lotes-materia-prima',
            fn (User $usuario): bool => $alcance->puedeSupervisarLotesMateriaPrima($usuario),
        );
        Gate::define(
            'consultar-hidrocooler-materia-prima',
            fn (User $usuario): bool => $alcance->puedeConsultarHidrocoolerMateriaPrima($usuario),
        );
        Gate::define(
            'operar-hidrocooler-materia-prima',
            fn (User $usuario): bool => $alcance->puedeOperarHidrocoolerMateriaPrima($usuario),
        );
        Gate::define(
            'consultar-fruta-proceso',
            fn (User $usuario): bool => $alcance->puedeConsultarFrutaProceso($usuario),
        );
        Gate::define(
            'consultar-ordenes-proceso',
            fn (User $usuario): bool => $alcance->puedeConsultarOrdenesProceso($usuario),
        );
        Gate::define(
            'gestionar-ordenes-proceso',
            fn (User $usuario): bool => $alcance->puedeGestionarOrdenesProceso($usuario),
        );
        Gate::define(
            'cancelar-ordenes-proceso',
            fn (User $usuario): bool => $alcance->puedeCancelarOrdenesProceso($usuario),
        );
        Gate::define(
            'configurar-lineas-proceso',
            fn (User $usuario): bool => $alcance->puedeConfigurarLineasProceso($usuario),
        );
        Gate::define(
            'consultar-despacho-comercial',
            fn (User $usuario): bool => $alcance->puedeConsultarDespachoComercial($usuario),
        );
        Gate::define(
            'gestionar-despacho-comercial',
            fn (User $usuario): bool => $alcance->puedeGestionarDespachoComercial($usuario),
        );
        Gate::define(
            'entregar-fruta-proceso',
            fn (User $usuario): bool => $alcance->puedeEntregarFrutaProceso($usuario),
        );
        Gate::define(
            'anular-entregas-fruta-proceso',
            fn (User $usuario): bool => $alcance->puedeEntregarFrutaProceso($usuario)
                || $alcance->puedeCorregirEntregasFrutaProceso($usuario),
        );
        Gate::define(
            'archivar-temporadas',
            fn (User $usuario): bool => $usuario->activo && $usuario->rol === RolUsuario::Administrador,
        );
        Gate::define(
            'gestionar-pines-operadores',
            fn (User $usuario): bool => $alcance->puedeGestionarPinesOperadores($usuario),
        );
        Gate::define(
            'restablecer-pin-operacional',
            fn (User $usuario, User $objetivo): bool => $alcance->puedeRestablecerPinOperacional($usuario, $objetivo),
        );
        Gate::define(
            'consultar-oficina-consultas',
            fn (User $usuario): bool => $alcance->puedeConsultarOficinaConsultas($usuario),
        );
        Gate::define(
            'consultar-sag',
            fn (User $usuario): bool => $alcance->puedeConsultarSag($usuario),
        );
        Gate::define(
            'asociar-productores-csg',
            fn (User $usuario): bool => $alcance->puedeAsociarProductoresCsg($usuario),
        );
        Gate::define(
            'consultar-cuenta-envases',
            fn (User $usuario): bool => $alcance->puedeConsultarCuentaEnvases($usuario),
        );
        Gate::define(
            'revisar-cuenta-envases',
            fn (User $usuario): bool => $alcance->puedeRevisarCuentaEnvases($usuario),
        );
        Gate::define(
            'corregir-propiedad-envases',
            fn (User $usuario): bool => $usuario->activo
                && $usuario->rol === RolUsuario::Administrador
                && $alcance->puedeConsultarCuentaEnvases($usuario),
        );
        Gate::define(
            'corregir-cantidad-envases',
            fn (User $usuario): bool => $usuario->activo
                && $usuario->rol === RolUsuario::Administrador
                && $alcance->puedeConsultarCuentaEnvases($usuario),
        );
        Gate::define(
            'gestionar-despacho-envases',
            fn (User $usuario): bool => $alcance->puedeGestionarDespachoEnvases($usuario),
        );
        Gate::define(
            'corregir-productor-despacho-envases',
            fn (User $usuario): bool => $usuario->activo
                && $usuario->rol === RolUsuario::Administrador
                && $alcance->puedeConsultarCuentaEnvases($usuario),
        );
        Gate::define(
            'ajustar-cuenta-envases',
            fn (User $usuario): bool => $usuario->activo
                && $usuario->rol === RolUsuario::Administrador
                && $alcance->puedeConsultarCuentaEnvases($usuario),
        );
        Gate::define(
            'anular-despacho-envases',
            fn (User $usuario): bool => $alcance->puedeAnularDespachoEnvases($usuario),
        );

        Sanctum::authenticateAccessTokensUsing(
            function (PersonalAccessToken $token, bool $esValido): bool {
                if (! $esValido || ! $token->tokenable instanceof User) {
                    return false;
                }

                if (! $token->tokenable->activo) {
                    return false;
                }

                if ($token->dispositivo_id === null) {
                    return in_array('oficina', $token->abilities ?? [], true);
                }

                return $token->dispositivo()->where('activo', true)->exists();
            },
        );
    }
}

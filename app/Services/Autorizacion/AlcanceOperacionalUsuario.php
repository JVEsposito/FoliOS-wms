<?php

namespace App\Services\Autorizacion;

use App\Enums\ContenidoCamara;
use App\Enums\RolUsuario;
use App\Models\Camara;
use App\Models\PersonalAccessToken;
use App\Models\User;

class AlcanceOperacionalUsuario
{
    public function __construct(
        private readonly CatalogoModulosAcceso $catalogoModulos,
    ) {}

    /**
     * @return array<int, ContenidoCamara>
     */
    public function contenidosVisibles(User $usuario): array
    {
        if (! $usuario->activo) {
            return [];
        }

        $contenidos = match ($this->rolEfectivo($usuario)) {
            RolUsuario::SupervisorFrio,
            RolUsuario::CamareroFrio => [ContenidoCamara::Productos],
            RolUsuario::SupervisorMateriales,
            RolUsuario::CamareroMateriales => [ContenidoCamara::Materiales],
            RolUsuario::DigitadorMateriaPrima => [ContenidoCamara::MateriaPrima],
            RolUsuario::Administrador,
            RolUsuario::Despachador,
            RolUsuario::Consulta => ContenidoCamara::cases(),
            RolUsuario::GuardiaPorteria,
            RolUsuario::OperadorPrefrio,
            RolUsuario::OperadorRomana,
            RolUsuario::Validador,
            RolUsuario::ValidadorMp,
            RolUsuario::Tarjador,
            RolUsuario::Cliente => [],
        };

        return array_values(array_filter(
            $contenidos,
            fn (ContenidoCamara $contenido): bool => (
                $contenido !== ContenidoCamara::Materiales
                || $this->permiteModuloTablet(
                    $usuario,
                    CatalogoModulosAcceso::TABLET_OPERACION_MATERIALES,
                )
            ) && $this->catalogoModulos->usuarioTieneModulo(
                $usuario,
                match ($contenido) {
                    ContenidoCamara::Productos => 'frigorifico.camaras',
                    ContenidoCamara::Materiales => 'materiales.inventario',
                    ContenidoCamara::MateriaPrima => 'materia-prima.digitacion',
                },
            ),
        ));
    }

    public function ambitoCamaras(User $usuario): string
    {
        $contenidos = $this->contenidosVisibles($usuario);

        if (count($contenidos) > 1) {
            return 'ambos';
        }

        return $contenidos[0]->value ?? 'ninguno';
    }

    public function puedeVerCamara(User $usuario, Camara|ContenidoCamara $camara): bool
    {
        $contenido = $camara instanceof Camara ? $camara->contenido : $camara;

        return in_array($contenido, $this->contenidosVisibles($usuario), true);
    }

    public function puedeOperarCamara(User $usuario, Camara|ContenidoCamara $camara): bool
    {
        if (! $usuario->activo) {
            return false;
        }

        $contenido = $camara instanceof Camara ? $camara->contenido : $camara;

        return match ($contenido) {
            ContenidoCamara::Productos => $this->rolActivoEnModulo(
                $usuario,
                [RolUsuario::Administrador, RolUsuario::SupervisorFrio, RolUsuario::CamareroFrio],
                'frigorifico.camaras',
            ),
            ContenidoCamara::Materiales => $this->rolActivoEnModulo(
                $usuario,
                [RolUsuario::Administrador, RolUsuario::SupervisorMateriales, RolUsuario::CamareroMateriales],
                'materiales.inventario',
            ) && $this->permiteModuloTablet(
                $usuario,
                CatalogoModulosAcceso::TABLET_OPERACION_MATERIALES,
            ),
            ContenidoCamara::MateriaPrima => false,
        };
    }

    public function puedeOperarAlgunaCamara(User $usuario): bool
    {
        return $this->puedeOperarCamara($usuario, ContenidoCamara::Productos)
            || $this->puedeOperarCamara($usuario, ContenidoCamara::Materiales);
    }

    public function puedeSupervisarCamara(User $usuario, Camara|ContenidoCamara $camara): bool
    {
        if (! $usuario->activo) {
            return false;
        }

        $contenido = $camara instanceof Camara ? $camara->contenido : $camara;

        return match ($contenido) {
            ContenidoCamara::Productos => $this->rolActivoEnModulo(
                $usuario,
                [RolUsuario::Administrador, RolUsuario::SupervisorFrio],
                'frigorifico.camaras',
            ),
            ContenidoCamara::Materiales => $this->rolActivoEnModulo(
                $usuario,
                [RolUsuario::Administrador, RolUsuario::SupervisorMateriales],
                'materiales.inventario',
            ) && $this->permiteModuloTablet(
                $usuario,
                CatalogoModulosAcceso::TABLET_OPERACION_MATERIALES,
            ),
            ContenidoCamara::MateriaPrima => false,
        };
    }

    public function puedeCrearCamara(User $usuario, ContenidoCamara $contenido): bool
    {
        return $this->puedeAdministrarCamaras($usuario);
    }

    public function puedeAdministrarCamaras(User $usuario): bool
    {
        return $this->rolActivoEnModulo(
            $usuario,
            [RolUsuario::Administrador],
            'administracion.camaras',
        );
    }

    public function puedeAdministrarAccesos(User $usuario): bool
    {
        return $this->rolActivoEnModulo(
            $usuario,
            [RolUsuario::Administrador],
            'administracion.accesos',
        );
    }

    public function puedeAdministrarCatalogosMateriales(User $usuario): bool
    {
        if (! $this->permiteAccionMateriales($usuario, 'catalogos.administrar')) {
            return false;
        }

        return $this->rolActivoEnModulo(
            $usuario,
            [RolUsuario::Administrador],
            'materiales.catalogos',
        );
    }

    public function puedeEditarNivelesStockMateriales(User $usuario): bool
    {
        if (! $this->permiteAccionMateriales($usuario, 'inventario.editar_datos_item')) {
            return false;
        }

        return $this->rolActivoEnModulo($usuario, [RolUsuario::Administrador, RolUsuario::SupervisorMateriales], ['materiales.catalogos', 'materiales.inventario']);
    }

    public function puedeConsultarCatalogoItemsMateriales(User $usuario): bool
    {
        return $this->puedeAdministrarCatalogosMateriales($usuario) || $this->puedeConsultarDespachosMateriales($usuario) || $this->puedeConsultarRecepcionesMateriales($usuario);
    }

    public function puedeConsultarAccesos(User $usuario): bool
    {
        return $this->rolActivoEnModulo(
            $usuario,
            [RolUsuario::Administrador, RolUsuario::Consulta],
            'administracion.accesos',
        );
    }

    public function puedeConsultarConfiguracionCamaras(User $usuario): bool
    {
        return $this->rolActivoEnModulo(
            $usuario,
            [RolUsuario::Administrador, RolUsuario::Consulta],
            'administracion.camaras',
        );
    }

    /** Solo administradores: corrige atributos de un folio PT no despachado, con motivo. */
    public function puedeCambiarAtributosPt(User $usuario): bool
    {
        return $this->rolActivoEnModulo(
            $usuario,
            [RolUsuario::Administrador],
            CatalogoModulosAcceso::OFICINA_ATRIBUTOS_PT,
        );
    }

    /**
     * El asistente se habilita por perfil para cualquier rol interno; las cuentas de
     * clientes del portal nunca lo tienen.
     */
    public function puedeUsarAsistente(User $usuario): bool
    {
        if ($usuario->rol === RolUsuario::Cliente) {
            return false;
        }

        return $this->rolActivoEnModulo(
            $usuario,
            array_values(array_filter(RolUsuario::cases(), fn (RolUsuario $rol): bool => $rol !== RolUsuario::Cliente)),
            CatalogoModulosAcceso::OFICINA_ASISTENTE,
        );
    }

    /**
     * Configurar el asistente es solo para administradores: un perfil con el módulo no
     * basta, porque con perfil los módulos son la autoridad y el rol se ignoraría.
     */
    public function puedeAdministrarAsistente(User $usuario): bool
    {
        return $usuario->rol === RolUsuario::Administrador && $this->rolActivoEnModulo(
            $usuario,
            [RolUsuario::Administrador],
            CatalogoModulosAcceso::OFICINA_ASISTENTE_CONFIGURACION,
        );
    }

    public function puedeConsultarIntegridadOperacional(User $usuario): bool
    {
        return $this->rolActivoEnModulo(
            $usuario,
            [RolUsuario::Administrador, RolUsuario::Consulta],
            CatalogoModulosAcceso::OFICINA_INTEGRIDAD_OPERACIONAL,
        );
    }

    public function puedeEjecutarIntegridadOperacional(User $usuario): bool
    {
        return $this->rolActivoEnModulo(
            $usuario,
            [RolUsuario::Administrador],
            CatalogoModulosAcceso::OFICINA_INTEGRIDAD_OPERACIONAL,
        );
    }

    /** Finanzas no es parte de ningún rol operativo: solo administración o un perfil que lo incluya. */
    public function puedeRegistrarPagosProveedores(User $usuario): bool
    {
        return $this->puedeConsultarProveedoresFinanzas($usuario) && $this->rolActivoEnModulo($usuario, [RolUsuario::Administrador], CatalogoModulosAcceso::FINANZAS_PAGOS_PROVEEDORES);
    }

    public function puedeConsultarCostosComex(User $usuario): bool
    {
        return $this->puedeConsultarProveedoresFinanzas($usuario) && $this->puedeConsultarComercialComex($usuario);
    }

    public function puedeGestionarCostosComex(User $usuario): bool
    {
        return $this->puedeConsultarCostosComex($usuario) && $this->puedeGestionarProveedoresFinanzas($usuario);
    }

    public function puedeConsultarProveedoresFinanzas(User $usuario): bool
    {
        return $this->rolActivoEnModulo($usuario, [RolUsuario::Administrador, RolUsuario::Consulta], CatalogoModulosAcceso::OFICINA_FINANZAS_PROVEEDORES);
    }

    public function puedeGestionarProveedoresFinanzas(User $usuario): bool
    {
        return $this->rolActivoEnModulo($usuario, [RolUsuario::Administrador], CatalogoModulosAcceso::OFICINA_FINANZAS_PROVEEDORES);
    }

    public function puedeConsultarFinanzas(User $usuario): bool
    {
        return $this->rolActivoEnModulo(
            $usuario,
            [RolUsuario::Administrador, RolUsuario::Consulta],
            CatalogoModulosAcceso::OFICINA_FINANZAS_PREFACTURA,
        );
    }

    public function puedeCapturarHechosFinanzas(User $usuario): bool
    {
        return $this->rolActivoEnModulo(
            $usuario,
            [RolUsuario::Administrador],
            CatalogoModulosAcceso::OFICINA_FINANZAS_PREFACTURA,
        );
    }

    /** Los precios del tarifario los define Administración; un perfil de consulta solo los ve. */
    public function puedeGestionarTarifasFinanzas(User $usuario): bool
    {
        return $this->rolActivoEnModulo(
            $usuario,
            [RolUsuario::Administrador],
            CatalogoModulosAcceso::OFICINA_FINANZAS_PREFACTURA,
        );
    }

    /** Cerrar un mes de la prefactura y decidir sus diferencias: quien administra el tarifario. */
    public function puedeCerrarPrefacturaFinanzas(User $usuario): bool
    {
        return $this->rolActivoEnModulo(
            $usuario,
            [RolUsuario::Administrador],
            CatalogoModulosAcceso::OFICINA_FINANZAS_PREFACTURA,
        );
    }

    /** Reabrir el último mes cerrado: solo un Administrador, aunque un perfil le dé el módulo a otro rol. */
    public function puedeReabrirPrefacturaFinanzas(User $usuario): bool
    {
        return $usuario->rol === RolUsuario::Administrador && $this->puedeCerrarPrefacturaFinanzas($usuario);
    }

    public function puedeConsultarRrhh(User $usuario): bool
    {
        return $this->rolActivoEnModulo($usuario, [RolUsuario::Administrador, RolUsuario::Consulta], CatalogoModulosAcceso::OFICINA_RRHH_PERSONAL);
    }

    public function puedeGestionarRrhh(User $usuario): bool
    {
        return $this->rolActivoEnModulo($usuario, [RolUsuario::Administrador], CatalogoModulosAcceso::OFICINA_RRHH_PERSONAL);
    }

    public function puedeConsultarRemuneracionesRrhh(User $usuario): bool
    {
        return $this->rolActivoEnModulo($usuario, [RolUsuario::Administrador, RolUsuario::Consulta], CatalogoModulosAcceso::OFICINA_RRHH_REMUNERACIONES);
    }

    public function puedeGestionarRemuneracionesRrhh(User $usuario): bool
    {
        return $this->rolActivoEnModulo($usuario, [RolUsuario::Administrador], CatalogoModulosAcceso::OFICINA_RRHH_REMUNERACIONES);
    }

    public function puedeMarcarRrhh(User $usuario): bool
    {
        return $this->rolActivoEnModulo($usuario, [RolUsuario::Administrador], CatalogoModulosAcceso::OFICINA_RRHH_MARCAJE);
    }

    /** Comex no es parte de ningún rol operativo: solo administración o un perfil que lo incluya. */
    public function puedeConsultarComex(User $usuario): bool
    {
        return $this->rolActivoEnModulo(
            $usuario,
            [RolUsuario::Administrador, RolUsuario::Consulta],
            [CatalogoModulosAcceso::OFICINA_COMEX_EXPEDIENTES, CatalogoModulosAcceso::OFICINA_COMEX_CONFIGURACION],
        );
    }

    public function puedeConsultarComercialComex(User $usuario): bool
    {
        return $this->rolActivoEnModulo($usuario, [RolUsuario::Administrador, RolUsuario::Consulta], CatalogoModulosAcceso::COMEX_COMERCIAL);
    }

    public function puedeGestionarComercialComex(User $usuario): bool
    {
        return $this->rolActivoEnModulo($usuario, [RolUsuario::Administrador], CatalogoModulosAcceso::COMEX_COMERCIAL);
    }

    public function puedeAprobarComercialComex(User $usuario): bool
    {
        return $this->puedeGestionarComercialComex($usuario) && $this->rolActivoEnModulo($usuario, [RolUsuario::Administrador], CatalogoModulosAcceso::COMEX_APROBACIONES);
    }

    /** Registrar documentos y respaldos de los embarques. */
    public function puedeGestionarDocumentosComex(User $usuario): bool
    {
        return $this->rolActivoEnModulo(
            $usuario,
            [RolUsuario::Administrador],
            CatalogoModulosAcceso::OFICINA_COMEX_EXPEDIENTES,
        );
    }

    /** Definir qué documentos se exigen y cómo se gestiona cada cliente. */
    public function puedeConfigurarComex(User $usuario): bool
    {
        return $this->rolActivoEnModulo(
            $usuario,
            [RolUsuario::Administrador],
            CatalogoModulosAcceso::OFICINA_COMEX_CONFIGURACION,
        );
    }

    public function contenidoForzadoCreacion(User $usuario): ?ContenidoCamara
    {
        return match ($usuario->rol) {
            RolUsuario::SupervisorFrio => ContenidoCamara::Productos,
            RolUsuario::SupervisorMateriales => ContenidoCamara::Materiales,
            default => null,
        };
    }

    public function puedeCerrarSesionForzosamente(User $usuario, Camara $camara): bool
    {
        return $this->puedeSupervisarCamara($usuario, $camara);
    }

    public function puedeConsultarControlAmbiental(User $usuario): bool
    {
        return $this->rolActivoEnModulo($usuario, [
            RolUsuario::Administrador,
            RolUsuario::SupervisorFrio,
            RolUsuario::CamareroFrio,
            RolUsuario::Consulta,
        ], 'frigorifico.camaras');
    }

    public function puedeRegistrarControlAmbiental(User $usuario): bool
    {
        return $this->puedeOperarCamara($usuario, ContenidoCamara::Productos)
            && $this->permiteModuloTablet(
                $usuario,
                CatalogoModulosAcceso::TABLET_OPERACION_FRIGORIFICO,
            );
    }

    public function puedeCorregirControlAmbiental(User $usuario): bool
    {
        return $this->puedeSupervisarCamara($usuario, ContenidoCamara::Productos);
    }

    public function puedeGestionarCargas(User $usuario): bool
    {
        return $this->rolActivoEnModulo($usuario, [
            RolUsuario::Administrador,
            RolUsuario::SupervisorFrio,
            RolUsuario::Despachador,
        ], 'frigorifico.cargas');
    }

    public function puedeAutorizarSobrecupoEmbarques(User $usuario): bool
    {
        return $this->rolActivoEnModulo($usuario, [
            RolUsuario::Administrador,
            RolUsuario::SupervisorFrio,
        ], 'frigorifico.cargas');
    }

    public function puedeConsultarCargas(User $usuario): bool
    {
        return $this->rolActivoEnModulo($usuario, [
            RolUsuario::Administrador,
            RolUsuario::SupervisorFrio,
            RolUsuario::CamareroFrio,
            RolUsuario::Despachador,
            RolUsuario::Consulta,
        ], 'frigorifico.cargas');
    }

    public function puedeConsultarCatalogoCargas(User $usuario): bool
    {
        return $this->rolActivoEnModulo($usuario, [
            RolUsuario::Administrador,
            RolUsuario::SupervisorFrio,
            RolUsuario::Despachador,
            RolUsuario::Consulta,
        ], 'frigorifico.cargas');
    }

    public function puedeReportarIncidenciasCarga(User $usuario): bool
    {
        return $this->catalogoModulos->usuarioTieneModulo($usuario, 'frigorifico.cargas')
            && $this->puedeOperarCamara($usuario, ContenidoCamara::Productos);
    }

    public function puedeResolverComercialmenteCarga(User $usuario): bool
    {
        return $this->rolActivoEnModulo(
            $usuario,
            [RolUsuario::Administrador, RolUsuario::Despachador],
            'frigorifico.cargas',
        );
    }

    public function puedeResolverReparacionCarga(User $usuario): bool
    {
        return $this->puedeResolverComercialmenteCarga($usuario)
            || $this->rolActivoEnModulo(
                $usuario,
                [RolUsuario::SupervisorFrio],
                'frigorifico.cargas',
            );
    }

    public function puedeEnviarFoliosAnden(User $usuario): bool
    {
        return $this->catalogoModulos->usuarioTieneModulo($usuario, 'frigorifico.cargas')
            && $this->puedeOperarCamara($usuario, ContenidoCamara::Productos);
    }

    public function puedeCerrarDespachoFrigorifico(User $usuario): bool
    {
        return $this->puedeResolverComercialmenteCarga($usuario);
    }

    /**
     * Despacho atrasado: registrar como despachada una carga que ya salió en la realidad sin
     * pasar los pallets por cámara. Es una regularización, por eso queda solo en administración.
     */
    public function puedeRegularizarDespachoFrigorifico(User $usuario): bool
    {
        return $this->rolActivoEnModulo(
            $usuario,
            [RolUsuario::Administrador],
            'frigorifico.cargas',
        );
    }

    public function puedeGestionarAndenes(User $usuario): bool
    {
        return $this->rolActivoEnModulo(
            $usuario,
            [RolUsuario::Administrador],
            'frigorifico.cargas',
        );
    }

    public function puedeGestionarDespachosMateriales(User $usuario): bool
    {
        if (! $this->permiteAccionMateriales($usuario, 'despachos.gestionar')) {
            return false;
        }

        return $this->permiteModuloTablet(
            $usuario,
            CatalogoModulosAcceso::TABLET_OPERACION_MATERIALES,
        ) && $this->rolActivoEnModulo($usuario, [
            RolUsuario::Administrador,
            RolUsuario::SupervisorMateriales,
            RolUsuario::Despachador,
        ], 'materiales.despachos');
    }

    public function puedeConsultarDespachosMateriales(User $usuario): bool
    {
        return $this->permiteModuloTablet(
            $usuario,
            CatalogoModulosAcceso::TABLET_OPERACION_MATERIALES,
        ) && $this->rolActivoEnModulo($usuario, [
            RolUsuario::Administrador,
            RolUsuario::SupervisorMateriales,
            RolUsuario::CamareroMateriales,
            RolUsuario::Despachador,
            RolUsuario::Consulta,
        ], [
            'materiales.resumen',
            'materiales.catalogos',
            'materiales.etiquetas',
            'materiales.inventario',
            'materiales.despachos',
            'materiales.recetas',
            'materiales.ordenes',
            'materiales.exportaciones',
        ]);
    }

    public function puedeConsultarRecepcionesMateriales(User $usuario): bool
    {
        return $this->permiteModuloTablet(
            $usuario,
            CatalogoModulosAcceso::TABLET_RECEPCION_MATERIALES,
        ) && $this->rolActivoEnModulo($usuario, [
            RolUsuario::Administrador,
            RolUsuario::SupervisorMateriales,
            RolUsuario::CamareroMateriales,
            RolUsuario::Despachador,
            RolUsuario::Consulta,
        ], ['materiales.etiquetas', 'materiales.despachos']);
    }

    public function puedeConsultarValoresCompraMateriales(User $usuario): bool
    {
        $usuario->loadMissing('perfilAcceso');
        $rol = $usuario->perfilAcceso?->rol_base ?? $usuario->rol;

        return in_array($rol, [RolUsuario::Administrador, RolUsuario::SupervisorMateriales], true)
            && $this->puedeSupervisarRecepcionesMateriales($usuario);
    }

    public function puedeValorizarRecepcionesMateriales(User $usuario): bool
    {
        return $this->permiteAccionMateriales($usuario, 'recepciones.valorizar')
            && $this->puedeConsultarValoresCompraMateriales($usuario);
    }

    public function puedeGestionarRecepcionesMateriales(User $usuario): bool
    {
        if (! $this->permiteAccionMateriales($usuario, 'recepciones.gestionar')) {
            return false;
        }

        return $this->permiteModuloTablet(
            $usuario,
            CatalogoModulosAcceso::TABLET_RECEPCION_MATERIALES,
        ) && $this->rolActivoEnModulo($usuario, [
            RolUsuario::Administrador,
            RolUsuario::SupervisorMateriales,
            RolUsuario::CamareroMateriales,
        ], 'materiales.etiquetas');
    }

    public function puedeAnularRecepcionesMateriales(User $usuario): bool
    {
        if (! $this->permiteAccionMateriales($usuario, 'recepciones.anular')) {
            return false;
        }

        return $this->permiteModuloTablet(
            $usuario,
            CatalogoModulosAcceso::TABLET_RECEPCION_MATERIALES,
        ) && $this->rolActivoEnModulo(
            $usuario,
            [RolUsuario::Administrador, RolUsuario::SupervisorMateriales],
            'materiales.etiquetas',
        );
    }

    public function puedeAdministrarRecepcionesMateriales(User $usuario): bool
    {
        if (! $this->permiteAccionMateriales($usuario, 'recepciones.corregir')) {
            return false;
        }

        return $this->permiteModuloTablet(
            $usuario,
            CatalogoModulosAcceso::TABLET_RECEPCION_MATERIALES,
        ) && $this->rolActivoEnModulo(
            $usuario,
            [RolUsuario::Administrador],
            'materiales.etiquetas',
        );
    }

    public function puedeImprimirEtiquetasMateriales(User $usuario): bool
    {
        if (! $this->permiteAccionMateriales($usuario, 'recepciones.imprimir')) {
            return false;
        }

        return $this->permiteModuloTablet(
            $usuario,
            CatalogoModulosAcceso::TABLET_RECEPCION_MATERIALES,
        ) && $this->rolActivoEnModulo(
            $usuario,
            [RolUsuario::Administrador, RolUsuario::SupervisorMateriales, RolUsuario::CamareroMateriales],
            'materiales.etiquetas',
        );
    }

    public function puedeConsultarTransformacionesMateriales(User $usuario): bool
    {
        return $this->permiteModuloTablet(
            $usuario,
            CatalogoModulosAcceso::TABLET_OPERACION_MATERIALES,
        ) && $this->rolActivoEnModulo($usuario, [
            RolUsuario::Administrador,
            RolUsuario::SupervisorMateriales,
            RolUsuario::CamareroMateriales,
            RolUsuario::Despachador,
            RolUsuario::Consulta,
        ], ['materiales.recetas', 'materiales.ordenes']);
    }

    public function puedeGestionarTransformacionesMateriales(User $usuario): bool
    {
        if (! $this->permiteAccionMateriales($usuario, 'transformaciones.planificar')) {
            return false;
        }

        return $this->permiteModuloTablet(
            $usuario,
            CatalogoModulosAcceso::TABLET_OPERACION_MATERIALES,
        ) && $this->rolActivoEnModulo(
            $usuario,
            [RolUsuario::Administrador, RolUsuario::SupervisorMateriales],
            'materiales.ordenes',
        );
    }

    public function puedeOperarTransformacionesMateriales(User $usuario): bool
    {
        if (! $this->permiteAccionMateriales($usuario, 'transformaciones.operar')) {
            return false;
        }

        return $this->permiteModuloTablet(
            $usuario,
            CatalogoModulosAcceso::TABLET_OPERACION_MATERIALES,
        ) && $this->rolActivoEnModulo($usuario, [
            RolUsuario::Administrador,
            RolUsuario::SupervisorMateriales,
            RolUsuario::CamareroMateriales,
        ], 'materiales.ordenes');
    }

    public function puedeRevertirTransformacionesMateriales(User $usuario): bool
    {
        if (! $this->permiteAccionMateriales($usuario, 'transformaciones.revertir')) {
            return false;
        }

        return $this->permiteModuloTablet(
            $usuario,
            CatalogoModulosAcceso::TABLET_OPERACION_MATERIALES,
        ) && $this->rolActivoEnModulo(
            $usuario,
            [RolUsuario::Administrador, RolUsuario::SupervisorMateriales],
            'materiales.ordenes',
        );
    }

    public function puedeAdministrarRecetasMateriales(User $usuario): bool
    {
        if (! $this->permiteAccionMateriales($usuario, 'recetas.administrar')) {
            return false;
        }

        return $this->permiteModuloTablet(
            $usuario,
            CatalogoModulosAcceso::TABLET_OPERACION_MATERIALES,
        ) && $this->rolActivoEnModulo(
            $usuario,
            [RolUsuario::Administrador, RolUsuario::SupervisorMateriales],
            'materiales.recetas',
        );
    }

    public function puedeConsultarEstandaresMateriales(User $usuario): bool
    {
        return $this->permiteModuloTablet(
            $usuario,
            CatalogoModulosAcceso::TABLET_OPERACION_MATERIALES,
        ) && $this->rolActivoEnModulo($usuario, [
            RolUsuario::Administrador,
            RolUsuario::SupervisorMateriales,
            RolUsuario::Despachador,
            RolUsuario::Consulta,
        ], CatalogoModulosAcceso::OFICINA_ESTANDARES_MATERIALES);
    }

    public function puedeAdministrarEstandaresMateriales(User $usuario): bool
    {
        if (! $this->permiteAccionMateriales($usuario, 'estandares.administrar')) {
            return false;
        }

        return $this->permiteModuloTablet(
            $usuario,
            CatalogoModulosAcceso::TABLET_OPERACION_MATERIALES,
        ) && $this->rolActivoEnModulo(
            $usuario,
            [RolUsuario::Administrador, RolUsuario::SupervisorMateriales],
            CatalogoModulosAcceso::OFICINA_ESTANDARES_MATERIALES,
        );
    }

    /** El consumo de cada folio exige además poder mover existencias entre almacenes (despachos). */
    public function puedeRebajarEstandaresMateriales(User $usuario): bool
    {
        if (! $this->permiteAccionMateriales($usuario, 'estandares.rebajar')) {
            return false;
        }

        return $this->permiteModuloTablet(
            $usuario,
            CatalogoModulosAcceso::TABLET_OPERACION_MATERIALES,
        ) && $this->rolActivoEnModulo(
            $usuario,
            [RolUsuario::Administrador, RolUsuario::SupervisorMateriales],
            CatalogoModulosAcceso::OFICINA_ESTANDARES_MATERIALES,
        );
    }

    public function puedeRetirarMateriales(User $usuario): bool
    {
        if (! $this->permiteAccionMateriales($usuario, 'despachos.retirar')) {
            return false;
        }

        return $this->permiteModuloTablet(
            $usuario,
            CatalogoModulosAcceso::TABLET_OPERACION_MATERIALES,
        ) && $this->rolActivoEnModulo($usuario, [
            RolUsuario::Administrador,
            RolUsuario::SupervisorMateriales,
            RolUsuario::CamareroMateriales,
        ], 'materiales.despachos');
    }

    public function puedeCancelarDespachosMateriales(User $usuario): bool
    {
        if (! $this->permiteAccionMateriales($usuario, 'despachos.cancelar')) {
            return false;
        }

        return $this->permiteModuloTablet(
            $usuario,
            CatalogoModulosAcceso::TABLET_OPERACION_MATERIALES,
        ) && $this->rolActivoEnModulo($usuario, [
            RolUsuario::Administrador,
            RolUsuario::SupervisorMateriales,
            RolUsuario::Despachador,
        ], 'materiales.despachos');
    }

    public function puedeConsultarKardexMateriales(User $usuario): bool
    {
        return $this->permiteModuloTablet(
            $usuario,
            CatalogoModulosAcceso::TABLET_OPERACION_MATERIALES,
        ) && $this->rolActivoEnModulo(
            $usuario,
            [RolUsuario::Administrador, RolUsuario::SupervisorMateriales, RolUsuario::Consulta],
            'materiales.inventario',
        );
    }

    public function puedeConfigurarCapacidadMateriales(User $usuario): bool
    {
        return $this->permiteAccionMateriales($usuario, 'capacidad.configurar')
            && $this->puedeConsultarKardexMateriales($usuario);
    }

    public function puedeMedirCargasMateriales(User $usuario): bool
    {
        return $this->permiteAccionMateriales($usuario, 'capacidad.medir')
            && $this->puedeConsultarKardexMateriales($usuario);
    }

    public function puedeCorregirItemsEstibadosMateriales(User $usuario): bool
    {
        if (! $this->permiteAccionMateriales($usuario, 'inventario.corregir_item')) {
            return false;
        }

        return $this->permiteModuloTablet(
            $usuario,
            CatalogoModulosAcceso::TABLET_OPERACION_MATERIALES,
        ) && $this->rolActivoEnModulo(
            $usuario,
            [RolUsuario::Administrador, RolUsuario::SupervisorMateriales],
            'materiales.inventario',
        );
    }

    public function puedeGestionarBloqueosMateriales(User $usuario): bool
    {
        if (! $this->permiteAccionMateriales($usuario, 'inventario.bloquear')) {
            return false;
        }

        return $this->permiteModuloTablet(
            $usuario,
            CatalogoModulosAcceso::TABLET_OPERACION_MATERIALES,
        ) && $this->rolActivoEnModulo(
            $usuario,
            [RolUsuario::Administrador, RolUsuario::SupervisorMateriales],
            'materiales.inventario',
        );
    }

    public function puedeConfirmarRecepcionesMateriales(User $usuario): bool
    {
        if (! $this->permiteAccionMateriales($usuario, 'recepciones.confirmar')) {
            return false;
        }

        return $this->permiteModuloTablet(
            $usuario,
            CatalogoModulosAcceso::TABLET_RECEPCION_MATERIALES,
        ) && $this->rolActivoEnModulo($usuario, [
            RolUsuario::Administrador,
            RolUsuario::SupervisorMateriales,
            RolUsuario::CamareroMateriales,
        ], 'materiales.etiquetas');
    }

    public function puedeEliminarRecepcionesMateriales(User $usuario): bool
    {
        if (! $this->permiteAccionMateriales($usuario, 'recepciones.eliminar')) {
            return false;
        }

        return $this->permiteModuloTablet(
            $usuario,
            CatalogoModulosAcceso::TABLET_RECEPCION_MATERIALES,
        ) && $this->rolActivoEnModulo(
            $usuario,
            [RolUsuario::Administrador],
            'materiales.etiquetas',
        );
    }

    public function puedeSupervisarRecepcionesMateriales(User $usuario): bool
    {
        return $this->permiteModuloTablet(
            $usuario,
            CatalogoModulosAcceso::TABLET_RECEPCION_MATERIALES,
        ) && $this->rolActivoEnModulo(
            $usuario,
            [RolUsuario::Administrador, RolUsuario::SupervisorMateriales],
            'materiales.etiquetas',
        );
    }

    public function puedeTransferirFoliosMaterialesClientes(User $usuario): bool
    {
        if (! $this->permiteAccionMateriales($usuario, 'inventario.transferir_cliente')) {
            return false;
        }

        return $this->permiteModuloTablet(
            $usuario,
            CatalogoModulosAcceso::TABLET_OPERACION_MATERIALES,
        ) && $this->rolActivoEnModulo(
            $usuario,
            [RolUsuario::Administrador, RolUsuario::SupervisorMateriales],
            'materiales.inventario',
        );
    }

    public function puedeAutorizarRecepcionesTardiasMateriales(User $usuario): bool
    {
        if (! $this->permiteAccionMateriales($usuario, 'recepciones.autorizar_tardios')) {
            return false;
        }

        return $this->permiteModuloTablet(
            $usuario,
            CatalogoModulosAcceso::TABLET_RECEPCION_MATERIALES,
        ) && $this->rolActivoEnModulo(
            $usuario,
            [RolUsuario::Administrador, RolUsuario::SupervisorMateriales],
            'materiales.etiquetas',
        );
    }

    public function puedeAutorizarDespachosTardiosMateriales(User $usuario): bool
    {
        if (! $this->permiteAccionMateriales($usuario, 'despachos.autorizar_tardios')) {
            return false;
        }

        return $this->permiteModuloTablet(
            $usuario,
            CatalogoModulosAcceso::TABLET_OPERACION_MATERIALES,
        ) && $this->rolActivoEnModulo($usuario, [
            RolUsuario::Administrador,
            RolUsuario::SupervisorMateriales,
            RolUsuario::Despachador,
        ], 'materiales.despachos');
    }

    public function puedeAprobarAjustesMateriales(User $usuario): bool
    {
        return in_array($usuario->rol, [RolUsuario::Administrador, RolUsuario::SupervisorMateriales], true)
            && $this->puedeSupervisarCamara($usuario, ContenidoCamara::Materiales)
            && $this->permiteAccionMateriales($usuario, 'inventario.aprobar_ajustes');
    }

    private function permiteAccionMateriales(User $usuario, string $accion): bool
    {
        return app(CatalogoPermisosMateriales::class)->permite($usuario, $accion);
    }

    public function puedeConsultarRecepcionesFrutaEmbalada(User $usuario): bool
    {
        return $this->permiteModuloTablet($usuario, CatalogoModulosAcceso::TABLET_RECEPCION_FRUTA_EMBALADA)
            && $this->rolActivoEnModulo($usuario, [RolUsuario::Administrador, RolUsuario::SupervisorFrio, RolUsuario::Validador, RolUsuario::Consulta], CatalogoModulosAcceso::OFICINA_RECEPCION_FRUTA_EMBALADA);
    }

    public function puedeGestionarRecepcionesFrutaEmbalada(User $usuario): bool
    {
        return $this->permiteModuloTablet($usuario, CatalogoModulosAcceso::TABLET_RECEPCION_FRUTA_EMBALADA)
            && $this->rolActivoEnModulo($usuario, [RolUsuario::Administrador, RolUsuario::SupervisorFrio, RolUsuario::Validador], CatalogoModulosAcceso::OFICINA_RECEPCION_FRUTA_EMBALADA);
    }

    public function puedeAnularRecepcionesFrutaEmbalada(User $usuario): bool
    {
        return $this->permiteModuloTablet($usuario, CatalogoModulosAcceso::TABLET_RECEPCION_FRUTA_EMBALADA)
            && $this->rolActivoEnModulo($usuario, [RolUsuario::Administrador, RolUsuario::SupervisorFrio], CatalogoModulosAcceso::OFICINA_RECEPCION_FRUTA_EMBALADA);
    }

    public function puedeValidarPallets(User $usuario): bool
    {
        return $this->rolActivoEnModulo($usuario, [
            RolUsuario::Administrador,
            RolUsuario::SupervisorFrio,
            RolUsuario::Validador,
        ], 'frigorifico.validacion');
    }

    public function puedeRechazarPallets(User $usuario): bool
    {
        return $this->rolActivoEnModulo(
            $usuario,
            [RolUsuario::Administrador, RolUsuario::SupervisorFrio],
            'frigorifico.validacion',
        );
    }

    public function puedeConsultarValidacionesPallet(User $usuario): bool
    {
        return $this->rolActivoEnModulo($usuario, [
            RolUsuario::Administrador,
            RolUsuario::SupervisorFrio,
            RolUsuario::Validador,
            RolUsuario::Consulta,
        ], 'frigorifico.validacion');
    }

    public function puedeImprimirEtiquetasPt(User $usuario): bool
    {
        return $this->puedeConsultarValidacionesPallet($usuario) || $this->puedeConsultarRepaletizajes($usuario);
    }

    /** Valores por defecto de las plantillas de etiqueta de caja: administración y supervisión de frío. */
    public function puedeGestionarPlantillasEtiquetaCaja(User $usuario): bool
    {
        return $usuario->activo
            && in_array($usuario->rol, [RolUsuario::Administrador, RolUsuario::SupervisorFrio], true)
            && $this->puedeImprimirEtiquetasPt($usuario);
    }

    public function puedeGestionarConciliacionesValidacion(User $usuario): bool
    {
        $usuario->loadMissing('perfilAcceso');

        return ! $this->esSoloConsulta($usuario)
            && in_array($usuario->perfilAcceso?->rol_base ?? $usuario->rol, [RolUsuario::Administrador, RolUsuario::SupervisorFrio], true)
            && $this->puedeConsultarValidacionesPallet($usuario);
    }

    /**
     * Repaletizaje: se conserva el acceso histórico desde Validación PT y se suma
     * el módulo propio del tarjador. Desde una PDA o tablet, el token debe traer
     * alguno de los dos espacios móviles.
     */
    public function puedeRegistrarRepaletizajes(User $usuario): bool
    {
        return $this->permiteAlgunModuloTablet($usuario, [
            CatalogoModulosAcceso::TABLET_REPALETIZAJE,
            CatalogoModulosAcceso::TABLET_VALIDACION_PT,
        ]) && $this->rolActivoEnModulo($usuario, [
            RolUsuario::Administrador,
            RolUsuario::SupervisorFrio,
            RolUsuario::Validador,
            RolUsuario::Tarjador,
        ], ['frigorifico.validacion', CatalogoModulosAcceso::OFICINA_REPALETIZAJE]);
    }

    public function puedeAnularRepaletizajes(User $usuario): bool
    {
        return $this->rolActivoEnModulo(
            $usuario,
            [RolUsuario::Administrador, RolUsuario::SupervisorFrio],
            ['frigorifico.validacion', CatalogoModulosAcceso::OFICINA_REPALETIZAJE],
        );
    }

    public function puedeConsultarRepaletizajes(User $usuario): bool
    {
        return $this->rolActivoEnModulo($usuario, [
            RolUsuario::Administrador,
            RolUsuario::SupervisorFrio,
            RolUsuario::Validador,
            RolUsuario::Tarjador,
            RolUsuario::Consulta,
        ], ['frigorifico.validacion', CatalogoModulosAcceso::OFICINA_REPALETIZAJE]);
    }

    public function puedeConsultarCatalogosValidacion(User $usuario): bool
    {
        return $this->rolActivoEnModulo(
            $usuario,
            [RolUsuario::Administrador, RolUsuario::Consulta],
            [
                CatalogoModulosAcceso::OFICINA_MAESTROS_TEMPORADA,
                CatalogoModulosAcceso::OFICINA_CATALOGOS_VALIDACION_LEGADO,
            ],
        );
    }

    public function puedeAdministrarCatalogosValidacion(User $usuario): bool
    {
        return $this->rolActivoEnModulo(
            $usuario,
            [RolUsuario::Administrador],
            [
                CatalogoModulosAcceso::OFICINA_MAESTROS_TEMPORADA,
                CatalogoModulosAcceso::OFICINA_CATALOGOS_VALIDACION_LEGADO,
            ],
        );
    }

    public function puedeCorregirValidacionesPallet(User $usuario): bool
    {
        return $this->rolActivoEnModulo(
            $usuario,
            [RolUsuario::Administrador],
            'frigorifico.validacion',
        ) && $this->puedeAdministrarCatalogosValidacion($usuario);
    }

    public function puedeConsultarPrefrio(User $usuario): bool
    {
        return $this->rolActivoEnModulo($usuario, [
            RolUsuario::Administrador,
            RolUsuario::SupervisorFrio,
            RolUsuario::OperadorPrefrio,
            RolUsuario::Consulta,
        ], 'frigorifico.prefrio');
    }

    public function puedeConsultarContraparteSag(User $usuario): bool
    {
        return $this->permiteModuloTablet($usuario, CatalogoModulosAcceso::TABLET_CONTRAPARTE_SAG)
            && $this->rolActivoEnModulo($usuario, [RolUsuario::Administrador, RolUsuario::SupervisorFrio, RolUsuario::Consulta], CatalogoModulosAcceso::OFICINA_CONTRAPARTE_SAG);
    }

    public function puedeGestionarRetencionesLoteSag(User $usuario): bool
    {
        return $this->permiteModuloTablet($usuario, CatalogoModulosAcceso::TABLET_CONTRAPARTE_SAG)
            && $this->rolActivoEnModulo($usuario, [RolUsuario::Administrador], CatalogoModulosAcceso::OFICINA_LOTES_RETENIDOS_SAG);
    }

    public function puedeGestionarContraparteSag(User $usuario): bool
    {
        return $this->permiteModuloTablet($usuario, CatalogoModulosAcceso::TABLET_CONTRAPARTE_SAG)
            && $this->rolActivoEnModulo($usuario, [RolUsuario::Administrador, RolUsuario::SupervisorFrio], CatalogoModulosAcceso::OFICINA_CONTRAPARTE_SAG);
    }

    /** Planilla R-24: oficina la consulta; la PDA de consolidación la registra. */
    public function puedeConsultarControlDespacho(User $usuario): bool
    {
        return $this->permiteModuloTablet($usuario, CatalogoModulosAcceso::TABLET_CONSOLIDACION)
            && $this->rolActivoEnModulo($usuario, [
                RolUsuario::Administrador,
                RolUsuario::SupervisorFrio,
                RolUsuario::Despachador,
                RolUsuario::Consulta,
            ], CatalogoModulosAcceso::OFICINA_CONTROL_DESPACHO);
    }

    public function puedeRegistrarControlDespacho(User $usuario): bool
    {
        return $this->permiteModuloTablet($usuario, CatalogoModulosAcceso::TABLET_CONSOLIDACION)
            && $this->rolActivoEnModulo($usuario, [
                RolUsuario::Administrador,
                RolUsuario::SupervisorFrio,
                RolUsuario::Despachador,
            ], CatalogoModulosAcceso::OFICINA_CONTROL_DESPACHO);
    }

    /**
     * Reabrir una planilla cerrada corrige lo ya firmado: solo supervisión de frío o
     * administración, también cuando el acceso viene de un perfil (se mira su rol base).
     */
    public function puedeReabrirControlDespacho(User $usuario): bool
    {
        $usuario->loadMissing('perfilAcceso');
        $rol = $usuario->perfilAcceso?->rol_base ?? $usuario->rol;

        return in_array($rol, [RolUsuario::Administrador, RolUsuario::SupervisorFrio], true)
            && $this->rolActivoEnModulo($usuario, [
                RolUsuario::Administrador,
                RolUsuario::SupervisorFrio,
            ], CatalogoModulosAcceso::OFICINA_CONTROL_DESPACHO);
    }

    public function puedeConsultarInspeccionSag(User $usuario): bool
    {
        return $this->rolActivoEnModulo($usuario, [
            RolUsuario::Administrador,
            RolUsuario::SupervisorFrio,
            RolUsuario::Consulta,
        ], 'frigorifico.inspeccion-sag');
    }

    public function puedeGestionarInspeccionSag(User $usuario): bool
    {
        return $this->rolActivoEnModulo($usuario, [
            RolUsuario::Administrador,
            RolUsuario::SupervisorFrio,
        ], 'frigorifico.inspeccion-sag');
    }

    public function puedeOperarPrefrio(User $usuario): bool
    {
        return $this->rolActivoEnModulo($usuario, [
            RolUsuario::Administrador,
            RolUsuario::SupervisorFrio,
            RolUsuario::OperadorPrefrio,
        ], 'frigorifico.prefrio');
    }

    public function puedeSupervisarPrefrio(User $usuario): bool
    {
        return $this->rolActivoEnModulo($usuario, [
            RolUsuario::Administrador,
            RolUsuario::SupervisorFrio,
        ], 'frigorifico.prefrio');
    }

    public function puedeAdministrarTunelesPrefrio(User $usuario): bool
    {
        return $this->rolActivoEnModulo(
            $usuario,
            [RolUsuario::Administrador],
            'frigorifico.prefrio',
        );
    }

    public function puedeConsultarPanelGerencial(User $usuario): bool
    {
        return $this->rolActivoEnModulo($usuario, [
            RolUsuario::Administrador,
            RolUsuario::SupervisorFrio,
            RolUsuario::SupervisorMateriales,
            RolUsuario::Consulta,
        ], 'gerencia.panel');
    }

    public function puedeConsultarRomana(User $usuario): bool
    {
        return $this->rolActivoEnModulo($usuario, [
            RolUsuario::Administrador,
            RolUsuario::SupervisorFrio,
            RolUsuario::OperadorRomana,
            RolUsuario::DigitadorMateriaPrima,
            RolUsuario::Despachador,
            RolUsuario::Consulta,
        ], 'materia-prima.romana');
    }

    public function puedeOperarRomana(User $usuario): bool
    {
        return $this->rolActivoEnModulo($usuario, [
            RolUsuario::Administrador,
            RolUsuario::SupervisorFrio,
            RolUsuario::OperadorRomana,
        ], 'materia-prima.romana');
    }

    /** Quien registra en Romana o digita MP declara la fecha real cuando registra después. */
    public function puedeCorregirFechaRealRomana(User $usuario): bool
    {
        return $this->rolActivoEnModulo($usuario, [
            RolUsuario::Administrador,
            RolUsuario::SupervisorFrio,
            RolUsuario::OperadorRomana,
            RolUsuario::DigitadorMateriaPrima,
        ], 'materia-prima.romana');
    }

    public function puedeCorregirRecepcionesRomana(User $usuario): bool
    {
        return $this->rolActivoEnModulo(
            $usuario,
            [RolUsuario::Administrador],
            'materia-prima.romana',
        );
    }

    public function puedeValidarMp(User $usuario): bool
    {
        return $this->rolActivoEnModulo(
            $usuario,
            [RolUsuario::Administrador, RolUsuario::ValidadorMp],
            'materia-prima.validacion-mp',
        );
    }

    public function puedeAuditarDefectosRecepcionMp(User $usuario): bool
    {
        return in_array($usuario->rol, [RolUsuario::Administrador, RolUsuario::SupervisorFrio], true)
            && ($this->puedeConsultarRomana($usuario) || $this->puedeConsultarMateriaPrima($usuario));
    }

    public function puedeConsultarMateriaPrima(User $usuario): bool
    {
        return $this->rolActivoEnModulo($usuario, [
            RolUsuario::Administrador,
            RolUsuario::SupervisorFrio,
            RolUsuario::OperadorRomana,
            RolUsuario::DigitadorMateriaPrima,
            RolUsuario::Consulta,
        ], 'materia-prima.digitacion');
    }

    public function puedeGestionarLotesMateriaPrima(User $usuario): bool
    {
        return $this->rolActivoEnModulo($usuario, [
            RolUsuario::Administrador,
            RolUsuario::SupervisorFrio,
            RolUsuario::DigitadorMateriaPrima,
        ], 'materia-prima.digitacion');
    }

    public function puedeSupervisarLotesMateriaPrima(User $usuario): bool
    {
        return $this->rolActivoEnModulo($usuario, [
            RolUsuario::Administrador,
            RolUsuario::SupervisorFrio,
        ], 'materia-prima.digitacion');
    }

    public function puedeConsultarHidrocoolerMateriaPrima(User $usuario): bool
    {
        return $this->rolActivoEnModulo($usuario, [
            RolUsuario::Administrador,
            RolUsuario::SupervisorFrio,
            RolUsuario::OperadorRomana,
            RolUsuario::DigitadorMateriaPrima,
            RolUsuario::Consulta,
        ], 'materia-prima.hidrocooler');
    }

    /** Plano de cámaras MP: quien deja el lote lo registra (camarero de frío o digitador en tablet, supervisión en Oficina). */
    public function puedeUbicarLotesCamaraMp(User $usuario): bool
    {
        return $this->rolActivoEnModulo($usuario, [RolUsuario::Administrador, RolUsuario::SupervisorFrio, RolUsuario::DigitadorMateriaPrima],
            'materia-prima.digitacion')
            || $this->rolActivoEnModulo($usuario, [RolUsuario::CamareroFrio], 'frigorifico.camaras');
    }

    public function puedeOperarHidrocoolerMateriaPrima(User $usuario): bool
    {
        return $this->rolActivoEnModulo($usuario, [
            RolUsuario::Administrador,
            RolUsuario::SupervisorFrio,
            RolUsuario::DigitadorMateriaPrima,
        ], 'materia-prima.hidrocooler');
    }

    public function puedeConsultarFrutaProceso(User $usuario): bool
    {
        return $this->rolActivoEnModulo($usuario, [
            RolUsuario::Administrador,
            RolUsuario::SupervisorFrio,
            RolUsuario::CamareroFrio,
            RolUsuario::DigitadorMateriaPrima,
            RolUsuario::Consulta,
        ], 'materia-prima.fruta-proceso');
    }

    public function puedeConsultarOrdenesProceso(User $usuario): bool
    {
        return $this->rolActivoEnModulo($usuario, [
            RolUsuario::Administrador,
            RolUsuario::SupervisorFrio,
            RolUsuario::DigitadorMateriaPrima,
            RolUsuario::Consulta,
        ], CatalogoModulosAcceso::OFICINA_ORDENES_PROCESO);
    }

    public function puedeGestionarOrdenesProceso(User $usuario): bool
    {
        return $this->rolActivoEnModulo($usuario, [
            RolUsuario::Administrador,
            RolUsuario::SupervisorFrio,
            RolUsuario::DigitadorMateriaPrima,
        ], CatalogoModulosAcceso::OFICINA_ORDENES_PROCESO);
    }

    public function puedeCancelarOrdenesProceso(User $usuario): bool
    {
        return $this->rolActivoEnModulo($usuario, [
            RolUsuario::Administrador,
            RolUsuario::SupervisorFrio,
        ], CatalogoModulosAcceso::OFICINA_ORDENES_PROCESO);
    }

    public function puedeConfigurarLineasProceso(User $usuario): bool
    {
        return $this->rolActivoEnModulo($usuario, [
            RolUsuario::Administrador,
            RolUsuario::SupervisorFrio,
        ], CatalogoModulosAcceso::OFICINA_ORDENES_PROCESO);
    }

    public function puedeConsultarDespachoComercial(User $usuario): bool
    {
        return $this->rolActivoEnModulo($usuario, [
            RolUsuario::Administrador,
            RolUsuario::SupervisorFrio,
            RolUsuario::DigitadorMateriaPrima,
            RolUsuario::Consulta,
        ], 'materia-prima.despacho-comercial');
    }

    public function puedeGestionarDespachoComercial(User $usuario): bool
    {
        return $this->rolActivoEnModulo($usuario, [
            RolUsuario::Administrador,
            RolUsuario::SupervisorFrio,
            RolUsuario::DigitadorMateriaPrima,
        ], 'materia-prima.despacho-comercial');
    }

    public function puedeEntregarFrutaProceso(User $usuario): bool
    {
        return $this->rolActivoEnModulo($usuario, [
            RolUsuario::Administrador,
            RolUsuario::SupervisorFrio,
            RolUsuario::CamareroFrio,
        ], 'materia-prima.fruta-proceso')
            && $this->permiteModuloTablet(
                $usuario,
                CatalogoModulosAcceso::TABLET_FRUTA_PROCESO,
            );
    }

    public function puedeCorregirEntregasFrutaProceso(User $usuario): bool
    {
        return $this->rolActivoEnModulo($usuario, [
            RolUsuario::Administrador,
            RolUsuario::SupervisorFrio,
        ], 'materia-prima.fruta-proceso');
    }

    public function puedeConsultarOficinaConsultas(User $usuario): bool
    {
        return $this->rolActivoEnModulo($usuario, [
            RolUsuario::Administrador,
            RolUsuario::SupervisorFrio,
            RolUsuario::Despachador,
            RolUsuario::DigitadorMateriaPrima,
            RolUsuario::Consulta,
        ], ['consultas.busqueda', 'consultas.sag', 'consultas.productores']);
    }

    /** Roles de operación de frío cuyo PIN puede restablecer un supervisor de frío. */
    public const ROLES_PIN_SUPERVISADOS = [
        RolUsuario::CamareroFrio,
        RolUsuario::OperadorPrefrio,
        RolUsuario::Validador,
    ];

    public function puedeGestionarPinesOperadores(User $usuario): bool
    {
        return $this->puedeAdministrarAccesos($usuario)
            || $this->rolActivoEnModulo($usuario, [RolUsuario::SupervisorFrio], 'frigorifico.camaras');
    }

    /**
     * El administrador restablece cualquier PIN. El supervisor de frío solo el de los
     * operadores de frío, nunca el propio ni el de otro supervisor.
     */
    public function puedeRestablecerPinOperacional(User $actor, User $objetivo): bool
    {
        if ($this->puedeAdministrarAccesos($actor)) {
            return true;
        }

        return $actor->id !== $objetivo->id
            && $this->puedeGestionarPinesOperadores($actor)
            && in_array($objetivo->rol, self::ROLES_PIN_SUPERVISADOS, true);
    }

    public function puedeConsultarSag(User $usuario): bool
    {
        return $this->rolActivoEnModulo($usuario, [
            RolUsuario::Administrador,
            RolUsuario::SupervisorFrio,
            RolUsuario::DigitadorMateriaPrima,
            RolUsuario::Consulta,
        ], 'consultas.sag');
    }

    public function puedeAsociarProductoresCsg(User $usuario): bool
    {
        return $this->rolActivoEnModulo($usuario, [
            RolUsuario::Administrador,
            RolUsuario::SupervisorFrio,
        ], 'consultas.productores');
    }

    public function puedeConsultarCuentaEnvases(User $usuario): bool
    {
        return $this->rolActivoEnModulo($usuario, [
            RolUsuario::Administrador,
            RolUsuario::SupervisorMateriales,
            RolUsuario::OperadorRomana,
            RolUsuario::DigitadorMateriaPrima,
            RolUsuario::Despachador,
            RolUsuario::Consulta,
        ], 'materia-prima.cuenta-envases');
    }

    public function puedeRevisarCuentaEnvases(User $usuario): bool
    {
        return $this->rolActivoEnModulo($usuario, [
            RolUsuario::Administrador,
            RolUsuario::SupervisorMateriales,
            RolUsuario::OperadorRomana,
        ], 'materia-prima.cuenta-envases');
    }

    public function puedeGestionarDespachoEnvases(User $usuario): bool
    {
        return $this->rolActivoEnModulo($usuario, [
            RolUsuario::Administrador,
            RolUsuario::OperadorRomana,
            RolUsuario::Despachador,
        ], 'materia-prima.despacho-envases');
    }

    public function puedeAnularDespachoEnvases(User $usuario): bool
    {
        return $this->rolActivoEnModulo($usuario, [
            RolUsuario::Administrador,
            RolUsuario::SupervisorMateriales,
        ], 'materia-prima.despacho-envases');
    }

    public function puedeConsultarPorteria(User $usuario): bool
    {
        return $this->permiteModuloTablet($usuario, CatalogoModulosAcceso::TABLET_PORTERIA)
            && ($this->puedeConsultarRomana($usuario)
                || $this->rolActivoEnModulo($usuario, [RolUsuario::Administrador, RolUsuario::GuardiaPorteria], CatalogoModulosAcceso::OFICINA_PORTERIA));
    }

    public function puedeRevisarPorteria(User $usuario): bool
    {
        return $this->permiteModuloTablet($usuario, CatalogoModulosAcceso::TABLET_PORTERIA)
            && $this->puedeConsultarRomana($usuario) && ! $this->esSoloConsulta($usuario);
    }

    public function puedeRegistrarPorteria(User $usuario): bool
    {
        return $this->permiteModuloTablet($usuario, CatalogoModulosAcceso::TABLET_PORTERIA)
            && $this->rolActivoEnModulo($usuario, [RolUsuario::Administrador, RolUsuario::GuardiaPorteria], CatalogoModulosAcceso::OFICINA_PORTERIA);
    }

    public function puedeAdministrarPorteria(User $usuario): bool
    {
        return $usuario->rol === RolUsuario::Administrador
            && $this->permiteModuloTablet($usuario, CatalogoModulosAcceso::TABLET_PORTERIA)
            && $this->rolActivoEnModulo($usuario, [RolUsuario::Administrador], CatalogoModulosAcceso::OFICINA_PORTERIA);
    }

    public function puedeAccederOficina(User $usuario): bool
    {
        if ($usuario->esCliente()) {
            return $usuario->activo && $usuario->clientesPortal()->where('clientes.activo', true)->exists();
        }

        return $this->rolActivoEnModulo($usuario, [
            RolUsuario::GuardiaPorteria,
            RolUsuario::Administrador,
            RolUsuario::SupervisorFrio,
            RolUsuario::SupervisorMateriales,
            RolUsuario::Despachador,
            RolUsuario::OperadorRomana,
            RolUsuario::DigitadorMateriaPrima,
            RolUsuario::CamareroFrio,
            RolUsuario::Consulta,
        ], $this->catalogoModulos->claves());
    }

    /**
     * @return array<string, mixed>
     */
    public function puedeControlarPersonalFrigorifico(User $usuario): bool
    {
        return in_array($this->rolEfectivo($usuario), [RolUsuario::Administrador, RolUsuario::SupervisorFrio], true)
            && $this->rolActivoEnModulo($usuario, [RolUsuario::Administrador, RolUsuario::SupervisorFrio], 'frigorifico.control-personal');
    }

    public function capacidadesApi(User $usuario): array
    {
        return [
            'puede_revisar_porteria' => $this->puedeRevisarPorteria($usuario),
            'puede_consultar_porteria' => $this->puedeConsultarPorteria($usuario),
            'puede_registrar_porteria' => $this->puedeRegistrarPorteria($usuario),
            'puede_administrar_porteria' => $this->puedeAdministrarPorteria($usuario),
            'puede_controlar_personal_frigorifico' => $this->puedeControlarPersonalFrigorifico($usuario),
            'solo_consulta' => $this->esSoloConsulta($usuario),
            'modulos_acceso' => $this->catalogoModulos->modulosUsuario($usuario),
            'modulos_tablet' => $this->catalogoModulos->modulosTabletUsuario($usuario),
            'perfil_acceso' => $usuario->perfilAcceso ? [
                'id' => $usuario->perfilAcceso->id,
                'codigo' => $usuario->perfilAcceso->codigo,
                'nombre' => $usuario->perfilAcceso->nombre,
            ] : null,
            'ambito_camaras' => $this->ambitoCamaras($usuario),
            'puede_supervisar' => $this->puedeSupervisarCamara($usuario, ContenidoCamara::Productos)
                || $this->puedeSupervisarCamara($usuario, ContenidoCamara::Materiales),
            'puede_operar_productos' => $this->puedeOperarCamara($usuario, ContenidoCamara::Productos),
            'puede_operar_materiales' => $this->puedeOperarCamara($usuario, ContenidoCamara::Materiales),
            'puede_consultar_control_ambiental' => $this->puedeConsultarControlAmbiental($usuario),
            'puede_registrar_control_ambiental' => $this->puedeRegistrarControlAmbiental($usuario),
            'puede_corregir_control_ambiental' => $this->puedeCorregirControlAmbiental($usuario),
            'puede_consultar_materia_prima' => $this->puedeConsultarMateriaPrima($usuario),
            'puede_gestionar_lotes_materia_prima' => $this->puedeGestionarLotesMateriaPrima($usuario),
            'puede_ubicar_lotes_camara_mp' => $this->puedeUbicarLotesCamaraMp($usuario),
            'puede_ver_plano_camaras_mp' => $this->puedeUbicarLotesCamaraMp($usuario) || $this->puedeConsultarMateriaPrima($usuario),
            'puede_supervisar_lotes_materia_prima' => $this->puedeSupervisarLotesMateriaPrima($usuario),
            'puede_consultar_hidrocooler_materia_prima' => $this->puedeConsultarHidrocoolerMateriaPrima($usuario),
            'puede_operar_hidrocooler_materia_prima' => $this->puedeOperarHidrocoolerMateriaPrima($usuario),
            'puede_consultar_fruta_proceso' => $this->puedeConsultarFrutaProceso($usuario),
            'puede_consultar_ordenes_proceso' => $this->puedeConsultarOrdenesProceso($usuario),
            'puede_gestionar_ordenes_proceso' => $this->puedeGestionarOrdenesProceso($usuario),
            'puede_configurar_lineas_proceso' => $this->puedeConfigurarLineasProceso($usuario),
            'puede_cancelar_ordenes_proceso' => $this->puedeCancelarOrdenesProceso($usuario),
            'puede_consultar_despacho_comercial' => $this->puedeConsultarDespachoComercial($usuario),
            'puede_gestionar_despacho_comercial' => $this->puedeGestionarDespachoComercial($usuario),
            'puede_entregar_fruta_proceso' => $this->puedeEntregarFrutaProceso($usuario),
            'puede_corregir_entregas_fruta_proceso' => $this->puedeCorregirEntregasFrutaProceso($usuario),
            'puede_consultar_oficina_consultas' => $this->puedeConsultarOficinaConsultas($usuario),
            'puede_gestionar_pines_operadores' => $this->puedeGestionarPinesOperadores($usuario),
            'puede_consultar_sag' => $this->puedeConsultarSag($usuario),
            'puede_asociar_productores_csg' => $this->puedeAsociarProductoresCsg($usuario),
            'puede_consultar_cargas' => $this->puedeConsultarCargas($usuario),
            'puede_consultar_catalogo_cargas' => $this->puedeConsultarCatalogoCargas($usuario),
            'puede_gestionar_cargas' => $this->puedeGestionarCargas($usuario),
            'puede_autorizar_sobrecupo_embarques' => $this->puedeAutorizarSobrecupoEmbarques($usuario),
            'puede_reportar_incidencias_carga' => $this->puedeReportarIncidenciasCarga($usuario),
            'puede_resolver_comercialmente_carga' => $this->puedeResolverComercialmenteCarga($usuario),
            'puede_resolver_reparacion_carga' => $this->puedeResolverReparacionCarga($usuario),
            'puede_enviar_folios_anden' => $this->puedeEnviarFoliosAnden($usuario),
            'puede_cerrar_despacho_frigorifico' => $this->puedeCerrarDespachoFrigorifico($usuario),
            'puede_transferir_clientes_pt' => $this->puedeResolverComercialmenteCarga($usuario),
            'puede_regularizar_despacho_frigorifico' => $this->puedeRegularizarDespachoFrigorifico($usuario),
            'puede_gestionar_andenes' => $this->puedeGestionarAndenes($usuario),
            'puede_consultar_despachos_materiales' => $this->puedeConsultarDespachosMateriales($usuario),
            'puede_gestionar_despachos_materiales' => $this->puedeGestionarDespachosMateriales($usuario),
            'puede_retirar_materiales' => $this->puedeRetirarMateriales($usuario),
            'puede_cancelar_despachos_materiales' => $this->puedeCancelarDespachosMateriales($usuario),
            'puede_consultar_kardex_materiales' => $this->puedeConsultarKardexMateriales($usuario),
            'puede_transferir_folios_materiales_clientes' => $this->puedeTransferirFoliosMaterialesClientes($usuario),
            'puede_corregir_items_estibados_materiales' => $this->puedeCorregirItemsEstibadosMateriales($usuario),
            'puede_gestionar_bloqueos_materiales' => $this->puedeGestionarBloqueosMateriales($usuario),
            'puede_consultar_recepciones_materiales' => $this->puedeConsultarRecepcionesMateriales($usuario),
            'puede_gestionar_recepciones_materiales' => $this->puedeGestionarRecepcionesMateriales($usuario),
            'puede_confirmar_recepciones_materiales' => $this->puedeConfirmarRecepcionesMateriales($usuario),
            'puede_consultar_valores_compra_materiales' => $this->puedeConsultarValoresCompraMateriales($usuario),
            'puede_valorizar_recepciones_materiales' => $this->puedeValorizarRecepcionesMateriales($usuario),
            'puede_supervisar_recepciones_materiales' => $this->puedeSupervisarRecepcionesMateriales($usuario),
            'puede_eliminar_recepciones_materiales' => $this->puedeEliminarRecepcionesMateriales($usuario),
            'puede_aprobar_ajustes_materiales' => $this->puedeAprobarAjustesMateriales($usuario),
            'puede_autorizar_recepciones_tardias_materiales' => $this->puedeAutorizarRecepcionesTardiasMateriales($usuario),
            'puede_autorizar_despachos_tardios_materiales' => $this->puedeAutorizarDespachosTardiosMateriales($usuario),
            'puede_anular_recepciones_materiales' => $this->puedeAnularRecepcionesMateriales($usuario),
            'puede_administrar_recepciones_materiales' => $this->puedeAdministrarRecepcionesMateriales($usuario),
            'puede_imprimir_etiquetas_materiales' => $this->puedeImprimirEtiquetasMateriales($usuario),
            'puede_consultar_transformaciones_materiales' => $this->puedeConsultarTransformacionesMateriales($usuario),
            'puede_gestionar_transformaciones_materiales' => $this->puedeGestionarTransformacionesMateriales($usuario),
            'puede_operar_transformaciones_materiales' => $this->puedeOperarTransformacionesMateriales($usuario),
            'puede_revertir_transformaciones_materiales' => $this->puedeRevertirTransformacionesMateriales($usuario),
            'puede_administrar_recetas_materiales' => $this->puedeAdministrarRecetasMateriales($usuario),
            'puede_consultar_estandares_materiales' => $this->puedeConsultarEstandaresMateriales($usuario),
            'puede_administrar_estandares_materiales' => $this->puedeAdministrarEstandaresMateriales($usuario),
            'puede_rebajar_estandares_materiales' => $this->puedeRebajarEstandaresMateriales($usuario),
            'puede_consultar_recepciones_fruta_embalada' => $this->puedeConsultarRecepcionesFrutaEmbalada($usuario),
            'puede_anular_recepciones_fruta_embalada' => $this->puedeAnularRecepcionesFrutaEmbalada($usuario),
            'puede_gestionar_recepciones_fruta_embalada' => $this->puedeGestionarRecepcionesFrutaEmbalada($usuario),
            'puede_validar_pallets' => $this->puedeValidarPallets($usuario),
            'puede_rechazar_pallets' => $this->puedeRechazarPallets($usuario),
            'puede_consultar_validaciones_pallet' => $this->puedeConsultarValidacionesPallet($usuario),
            'puede_imprimir_etiquetas_pt' => $this->puedeImprimirEtiquetasPt($usuario),
            'puede_gestionar_plantillas_etiqueta_caja' => $this->puedeGestionarPlantillasEtiquetaCaja($usuario),
            'puede_registrar_repaletizajes' => $this->puedeRegistrarRepaletizajes($usuario),
            'puede_anular_repaletizajes' => $this->puedeAnularRepaletizajes($usuario),
            'puede_consultar_repaletizajes' => $this->puedeConsultarRepaletizajes($usuario),
            'puede_corregir_validaciones_pallet' => $this->puedeCorregirValidacionesPallet($usuario),
            'puede_administrar_catalogos_validacion' => $this->puedeAdministrarCatalogosValidacion($usuario),
            'puede_consultar_catalogos_validacion' => $this->puedeConsultarCatalogosValidacion($usuario),
            'puede_consultar_accesos' => $this->puedeConsultarAccesos($usuario),
            'puede_consultar_configuracion_camaras' => $this->puedeConsultarConfiguracionCamaras($usuario),
            'puede_consultar_integridad_operacional' => $this->puedeConsultarIntegridadOperacional($usuario),
            'puede_cambiar_atributos_pt' => $this->puedeCambiarAtributosPt($usuario),
            'puede_ejecutar_integridad_operacional' => $this->puedeEjecutarIntegridadOperacional($usuario),
            'puede_registrar_pagos_proveedores' => $this->puedeRegistrarPagosProveedores($usuario),
            'puede_consultar_costos_comex' => $this->puedeConsultarCostosComex($usuario),
            'puede_gestionar_costos_comex' => $this->puedeGestionarCostosComex($usuario),
            'puede_consultar_proveedores_finanzas' => $this->puedeConsultarProveedoresFinanzas($usuario),
            'puede_gestionar_proveedores_finanzas' => $this->puedeGestionarProveedoresFinanzas($usuario),
            'puede_consultar_finanzas' => $this->puedeConsultarFinanzas($usuario),
            'puede_capturar_hechos_finanzas' => $this->puedeCapturarHechosFinanzas($usuario),
            'puede_gestionar_tarifas_finanzas' => $this->puedeGestionarTarifasFinanzas($usuario),
            'puede_cerrar_prefactura_finanzas' => $this->puedeCerrarPrefacturaFinanzas($usuario),
            'puede_reabrir_prefactura_finanzas' => $this->puedeReabrirPrefacturaFinanzas($usuario),
            'puede_consultar_rrhh' => $this->puedeConsultarRrhh($usuario),
            'puede_gestionar_rrhh' => $this->puedeGestionarRrhh($usuario),
            'puede_consultar_remuneraciones_rrhh' => $this->puedeConsultarRemuneracionesRrhh($usuario),
            'puede_gestionar_remuneraciones_rrhh' => $this->puedeGestionarRemuneracionesRrhh($usuario),
            'puede_marcar_rrhh' => $this->puedeMarcarRrhh($usuario),
            'puede_consultar_comex' => $this->puedeConsultarComex($usuario),
            'puede_gestionar_documentos_comex' => $this->puedeGestionarDocumentosComex($usuario),
            'puede_configurar_comex' => $this->puedeConfigurarComex($usuario),
            'puede_consultar_comercial_comex' => $this->puedeConsultarComercialComex($usuario),
            'puede_gestionar_comercial_comex' => $this->puedeGestionarComercialComex($usuario),
            'puede_aprobar_comercial_comex' => $this->puedeAprobarComercialComex($usuario),
            'puede_consultar_prefrio' => $this->puedeConsultarPrefrio($usuario),
            'puede_consultar_contraparte_sag' => $this->puedeConsultarContraparteSag($usuario),
            'puede_gestionar_contraparte_sag' => $this->puedeGestionarContraparteSag($usuario),
            'puede_gestionar_lotes_retenidos_sag' => $this->puedeGestionarRetencionesLoteSag($usuario),
            'puede_consultar_control_despacho' => $this->puedeConsultarControlDespacho($usuario),
            'puede_registrar_control_despacho' => $this->puedeRegistrarControlDespacho($usuario),
            'puede_reabrir_control_despacho' => $this->puedeReabrirControlDespacho($usuario),
            'puede_consultar_inspeccion_sag' => $this->puedeConsultarInspeccionSag($usuario),
            'puede_gestionar_inspeccion_sag' => $this->puedeGestionarInspeccionSag($usuario),
            'puede_operar_prefrio' => $this->puedeOperarPrefrio($usuario),
            'puede_supervisar_prefrio' => $this->puedeSupervisarPrefrio($usuario),
            'puede_administrar_tuneles_prefrio' => $this->puedeAdministrarTunelesPrefrio($usuario),
            'puede_consultar_panel_gerencial' => $this->puedeConsultarPanelGerencial($usuario),
            'puede_usar_asistente' => $this->puedeUsarAsistente($usuario),
            'puede_administrar_asistente' => $this->puedeAdministrarAsistente($usuario),
            'puede_consultar_romana' => $this->puedeConsultarRomana($usuario),
            'puede_auditar_defectos_recepcion_mp' => $this->puedeAuditarDefectosRecepcionMp($usuario),
            'puede_operar_romana' => $this->puedeOperarRomana($usuario),
            'puede_corregir_recepciones_romana' => $this->puedeCorregirRecepcionesRomana($usuario),
            'puede_validar_mp' => $this->puedeValidarMp($usuario),
            'puede_consultar_cuenta_envases' => $this->puedeConsultarCuentaEnvases($usuario),
            'puede_revisar_cuenta_envases' => $this->puedeRevisarCuentaEnvases($usuario),
            'puede_gestionar_despacho_envases' => $this->puedeGestionarDespachoEnvases($usuario),
            'puede_anular_despacho_envases' => $this->puedeAnularDespachoEnvases($usuario),
        ];
    }

    public function esSoloConsulta(User $usuario): bool
    {
        if (! $usuario->activo) {
            return false;
        }

        $usuario->loadMissing('perfilAcceso');

        return $usuario->rol === RolUsuario::Consulta
            || $usuario->perfilAcceso?->rol_base === RolUsuario::Consulta;
    }

    /**
     * @param  array<int, RolUsuario>  $roles
     * @param  string|array<int, string>  $modulos
     */
    private function rolActivoEnModulo(User $usuario, array $roles, string|array $modulos): bool
    {
        if (! $usuario->activo) {
            return false;
        }

        $usuario->loadMissing('perfilAcceso');
        $perfil = $usuario->perfilAcceso;

        if ($usuario->perfil_acceso_id !== null && (! $perfil || ! $perfil->activo)) {
            return false;
        }

        /*
         * Todo perfil activo asignado representa una decisión explícita de
         * administración: sus módulos son la autoridad operacional, sin importar si
         * el perfil es predeterminado o personalizado. La matriz legacy del rol se
         * conserva únicamente para usuarios sin perfil.
         *
         * "Solo consulta" sigue siendo una frontera transversal: un perfil de consulta
         * únicamente recibe capacidades cuyo permiso histórico admite Consulta.
         */
        if ($perfil) {
            if ($perfil->rol_base === RolUsuario::Consulta) {
                return in_array(RolUsuario::Consulta, $roles, true)
                    && $this->catalogoModulos->usuarioTieneModulo($usuario, $modulos);
            }

            return $this->catalogoModulos->usuarioTieneModulo($usuario, $modulos);
        }

        return in_array($this->rolEfectivo($usuario), $roles, true)
            && $this->catalogoModulos->usuarioTieneModulo($usuario, $modulos);
    }

    private function rolEfectivo(User $usuario): RolUsuario
    {
        return $this->esSoloConsulta($usuario)
            ? RolUsuario::Consulta
            : $usuario->rol;
    }

    /** @param  array<int, string>  $modulos */
    private function permiteAlgunModuloTablet(User $usuario, array $modulos): bool
    {
        foreach ($modulos as $modulo) {
            if ($this->permiteModuloTablet($usuario, $modulo)) {
                return true;
            }
        }

        return false;
    }

    private function permiteModuloTablet(User $usuario, string $modulo): bool
    {
        $token = $usuario->currentAccessToken();

        if (! $token instanceof PersonalAccessToken || $token->dispositivo_id === null) {
            return true;
        }

        return $token->can(CatalogoModulosAcceso::habilidadTablet($modulo));
    }
}

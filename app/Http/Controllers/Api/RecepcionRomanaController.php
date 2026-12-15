<?php

namespace App\Http\Controllers\Api;

use App\Enums\ConceptoEnvasesRomana;
use App\Enums\EstadoRecepcionRomana;
use App\Enums\EstadoValidacionMp;
use App\Enums\TipoEnvaseRomana;
use App\Enums\TipoMovimientoEnvase;
use App\Enums\TipoRecepcionRomana;
use App\Enums\TipoServicioRomana;
use App\Http\Controllers\Controller;
use App\Http\Requests\ActualizarRecepcionRomanaRequest;
use App\Http\Requests\AnularPesajeEnvasesRomanaRequest;
use App\Http\Requests\CerrarRecepcionRomanaRequest;
use App\Http\Requests\ConfirmarIngresoRomanaRequest;
use App\Http\Requests\ConsultarRecepcionesRomanaRequest;
use App\Http\Requests\CorregirFechaRealRomanaRequest;
use App\Http\Requests\CorregirPesoBrutoRomanaRequest;
use App\Http\Requests\CorregirRecepcionRomanaRequest;
use App\Http\Requests\CorregirSalidaEnvasesRomanaRequest;
use App\Http\Requests\CorregirTaraRomanaRequest;
use App\Http\Requests\CrearRecepcionRomanaRequest;
use App\Http\Requests\RegistrarPesajeEnvasesRomanaRequest;
use App\Models\Cliente;
use App\Models\EspecieValidacion;
use App\Models\EventoRecepcionRomana;
use App\Models\MovimientoEnvase;
use App\Models\PesajeEnvaseRecepcionRomana;
use App\Models\RecepcionRomana;
use App\Models\Temporada;
use App\Services\Envases\ServicioPrestamoInternoEnvases;
use App\Services\Jornadas\CalendarioOperativo;
use App\Services\Romana\GeneradorAvisoReciboPdf;
use App\Services\Romana\ObservacionConteoRecepcion;
use App\Services\Romana\ProductoresRecepcion;
use App\Services\Romana\ServicioAjusteCuentaEnvasesRecepcion;
use App\Services\Romana\ServicioAnulacionRecepcionRomana;
use App\Services\Romana\ServicioCorreccionClienteRecepcion;
use App\Services\Romana\ServicioCorreccionIntegralRecepcion;
use App\Services\Romana\ServicioCorreccionNumeroGuia;
use App\Services\Romana\ServicioFechaRealRecepcionRomana;
use App\Services\Romana\ServicioGuiasRecepcionRomana;
use App\Services\Romana\ServicioInspeccionEnvases;
use App\Services\Romana\ServicioRecepcionRomana;
use App\Services\Romana\ServicioRepartoEnvases;
use App\Services\Romana\ServicioTarasRomana;
use App\Services\Temporadas\ServicioTemporadaActiva;
use App\Services\ValidacionMp\ServicioValidacionMp;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class RecepcionRomanaController extends Controller
{
    public function catalogos(): JsonResponse
    {
        Gate::authorize('consultar-romana');

        return response()->json([
            'temporadas' => Temporada::query()
                ->productivas()
                ->orderByDesc('activa')
                ->orderByDesc('fecha_inicio')
                ->get(['id', 'codigo', 'nombre', 'fecha_inicio', 'fecha_fin', 'activa']),
            'clientes' => Cliente::query()
                ->where('activo', true)
                ->withCount(['catalogosValidacion', 'catalogosMateriales'])
                ->orderBy('nombre')
                ->get()
                ->map(fn (Cliente $cliente): array => [
                    'id' => $cliente->id,
                    'nombre' => $cliente->nombre,
                    'codigo' => $cliente->codigo,
                    'codigo_externo' => $cliente->codigo_externo,
                    'presente_en_validacion' => $cliente->catalogos_validacion_count > 0,
                    'presente_en_materiales' => $cliente->catalogos_materiales_count > 0,
                ]),
            'especies' => EspecieValidacion::query()
                ->where('temporada_id', app(ServicioTemporadaActiva::class)->buscar()?->id)
                ->where('activo', true)->orderBy('nombre')->get(['id', 'nombre']),
            'tipos_servicio' => array_map(
                fn (TipoServicioRomana $tipo): array => ['codigo' => $tipo->value, 'nombre' => match ($tipo) {
                    TipoServicioRomana::Almacenaje => 'Almacenaje',
                    TipoServicioRomana::Proceso => 'Proceso',
                    TipoServicioRomana::Prefrio => 'Pre-frío',
                }],
                TipoServicioRomana::cases(),
            ),
            'tipos_recepcion' => [
                ['codigo' => TipoRecepcionRomana::FrutaConEnvases->value, 'nombre' => 'Fruta con envases'],
                [
                    'codigo' => TipoRecepcionRomana::FrutaPesajeEnvases->value,
                    'nombre' => 'Fruta con pesaje acumulativo de envases',
                ],
                ['codigo' => TipoRecepcionRomana::SoloEnvases->value, 'nombre' => 'Solo envases'],
            ],
            // La devolución de un comprador sin CSG es una opción de pantalla: se envía como devolución con origen comprador.
            'conceptos_envases' => [
                ...array_map(fn (ConceptoEnvasesRomana $concepto): array => ['codigo' => $concepto->value, 'nombre' => $concepto->etiqueta(),
                    'concepto' => $concepto->value, 'origen' => $concepto === ConceptoEnvasesRomana::Devolucion ? 'productor' : null],
                    ConceptoEnvasesRomana::cases()),
                ['codigo' => 'devolucion_comprador', 'nombre' => 'Devolución de envases de comprador de fruta comercial (sin CSG)',
                    'concepto' => ConceptoEnvasesRomana::Devolucion->value, 'origen' => 'comprador'],
            ],
            'tipos_envase' => TipoEnvaseRomana::catalogo(),
            'taras_romana' => app(ServicioTarasRomana::class)->vigentes(),
            'puede_configurar_taras_romana' => Gate::allows('configurar-taras-romana'),
        ]);
    }

    public function index(ConsultarRecepcionesRomanaRequest $request): JsonResponse
    {
        $filtros = $request->validated();
        $base = RecepcionRomana::query();
        app(CalendarioOperativo::class)->filtrar($base, 'ingreso_at', $filtros['desde'] ?? null, $filtros['hasta'] ?? null, 'UTC');
        $base->when(
            $filtros['temporada_id'] ?? null,
            fn (Builder $consulta, string $temporadaId): Builder => $consulta
                ->where('temporada_id', $temporadaId),
            fn (Builder $consulta): Builder => $consulta->whereHas(
                'temporada',
                fn (Builder $temporada): Builder => $temporada->whereKey(app(ServicioTemporadaActiva::class)->buscar()?->id),
            ),
        );
        if (! empty($filtros['buscar'])) {
            $buscar = '%'.str_replace(['%', '_'], ['\\%', '\\_'], trim($filtros['buscar'])).'%';
            $base->where(function (Builder $consulta) use ($buscar): void {
                $consulta
                    ->where('numero_recepcion', 'like', $buscar)
                    ->orWhere('numero_guia_despacho', 'like', $buscar)
                    ->orWhereHas('guiasRecepcion', fn (Builder $guias) => $guias->where('numero_guia_despacho', 'like', $buscar))
                    ->orWhere('patente_camion', 'like', $buscar)
                    ->orWhere('nombre_conductor', 'like', $buscar)
                    ->orWhere('cliente_nombre_snapshot', 'like', $buscar);
            });
        }

        $resumen = [
            'en_bascula_ingreso' => (clone $base)->where('estado', EstadoRecepcionRomana::EnBasculaIngreso)->count(),
            'en_pesaje_envases' => (clone $base)->where('estado', EstadoRecepcionRomana::EnPesajeEnvases)->count(),
            'en_bascula_salida' => (clone $base)->where('estado', EstadoRecepcionRomana::EnBasculaSalida)->count(),
            'cerradas' => (clone $base)->where('estado', EstadoRecepcionRomana::Cerrado)->count(),
            'peso_neto' => round((float) (clone $base)->where('estado', EstadoRecepcionRomana::Cerrado)->sum('peso_neto'), 2),
        ];

        if (! empty($filtros['estado'])) {
            $base->where('estado', $filtros['estado']);
        } else {
            $base->where('estado', '!=', EstadoRecepcionRomana::Anulada->value);
        }
        $paginacion = $base
            ->with(['creadoPor', 'ingresoConfirmadoPor', 'cerradoPor', 'validacionTomadaPor', 'detallesEnvases', 'guiasRecepcion', 'salidasEnvases'])
            ->orderByDesc('ingreso_at')
            ->paginate((int) ($filtros['por_pagina'] ?? 30));

        return response()->json([
            'data' => collect($paginacion->items())
                ->map(fn (RecepcionRomana $recepcion): array => $this->recepcion($recepcion)),
            'resumen' => $resumen,
            'meta' => [
                'pagina_actual' => $paginacion->currentPage(),
                'ultima_pagina' => $paginacion->lastPage(),
                'por_pagina' => $paginacion->perPage(),
                'total' => $paginacion->total(),
            ],
        ])->header('Cache-Control', 'no-store, private');
    }

    public function store(
        CrearRecepcionRomanaRequest $request,
        ServicioRecepcionRomana $servicio,
    ): JsonResponse {
        $recepcion = $servicio->crear($request->validated(), $request->user());

        return response()->json(['data' => $this->recepcion($recepcion, true)], Response::HTTP_CREATED);
    }

    public function show(RecepcionRomana $recepcion): JsonResponse
    {
        Gate::authorize('consultar-romana');
        $recepcion->load([
            'creadoPor',
            'ingresoConfirmadoPor',
            'cerradoPor',
            'detallesEnvases', 'guiasRecepcion',
            'salidasEnvases',
            'pesajesEnvases' => fn ($consulta) => $consulta
                ->with(['registradoPor', 'anuladoPor'])
                ->orderBy('secuencia'),
            'validacionTomadaPor',
            'eventos' => fn ($consulta) => $consulta->with('usuario')->orderBy('ocurrido_at'),
        ]);

        return response()->json(['data' => $this->recepcion($recepcion, true)])
            ->header('Cache-Control', 'no-store, private');
    }

    public function update(
        ActualizarRecepcionRomanaRequest $request,
        RecepcionRomana $recepcion,
        ServicioRecepcionRomana $servicio,
    ): JsonResponse {
        $recepcion = $servicio->actualizar($recepcion, $request->validated(), $request->user());

        return response()->json(['data' => $this->recepcion($recepcion, true)]);
    }

    public function corregir(
        CorregirRecepcionRomanaRequest $request,
        RecepcionRomana $recepcion,
        ServicioRecepcionRomana $servicio,
    ): JsonResponse {
        $recepcion = $servicio->corregirAdministrativamente(
            $recepcion,
            $request->validated(),
            $request->user(),
        );

        return response()->json(['data' => $this->recepcion($recepcion, true)]);
    }

    public function corregirFechaReal(
        CorregirFechaRealRomanaRequest $request,
        RecepcionRomana $recepcion,
        ServicioFechaRealRecepcionRomana $servicio,
    ): JsonResponse {
        $recepcion = $servicio->corregir($recepcion, $request->validated(), $request->user());

        return response()->json(['data' => $this->recepcion($recepcion, true)]);
    }

    public function corregirPesoBruto(
        CorregirPesoBrutoRomanaRequest $request,
        RecepcionRomana $recepcion,
        ServicioRecepcionRomana $servicio,
    ): JsonResponse {
        $recepcion = $servicio->corregirPesoBruto($recepcion, $request->validated(), $request->user());

        return response()->json(['data' => $this->recepcion($recepcion, true)]);
    }

    /** Administración corrige la tara aunque la recepción ya tenga lotes, entregas a proceso o validación. */
    public function corregirTara(
        CorregirTaraRomanaRequest $request,
        RecepcionRomana $recepcion,
        ServicioRecepcionRomana $servicio,
    ): JsonResponse {
        $recepcion = $servicio->corregirTara($recepcion, $request->validated(), $request->user());

        return response()->json(['data' => $this->recepcion($recepcion, true)]);
    }

    public function estadoCorreccionIntegral(RecepcionRomana $recepcion, ServicioCorreccionIntegralRecepcion $servicio,
        ServicioAjusteCuentaEnvasesRecepcion $cuenta): JsonResponse
    {
        return response()->json(['data' => [...$servicio->estado($recepcion), 'cuenta_envases' => $cuenta->estado($recepcion)]])
            ->header('Cache-Control', 'no-store, private');
    }

    /** Solo el número de las guías de ingreso, en cualquier etapa: no cambia envases, lotes ni kilos. */
    public function corregirNumeroGuia(Request $request, RecepcionRomana $recepcion, ServicioCorreccionNumeroGuia $servicio): JsonResponse
    {
        $datos = $request->validate([
            'operacion_id' => ['required', 'uuid'], 'version_conocida' => ['required', 'integer', 'min:1'],
            'motivo' => ['required', 'string', 'min:10', 'max:2000'],
            'guias' => ['required', 'array', 'min:1', 'max:20'], 'guias.*.id' => ['required', 'uuid', 'distinct'],
            'guias.*.numero_guia_despacho' => ['required', 'string', 'max:80'],
        ]);
        $recepcion = $servicio->corregir($recepcion, $datos, $request->user());

        return response()->json(['data' => $this->recepcion($recepcion->refresh(), true)]);
    }

    /** Se digitó el cliente equivocado: la recepción, sus guías, envases y lotes pasan al cliente correcto. */
    public function corregirCliente(Request $request, RecepcionRomana $recepcion, ServicioCorreccionClienteRecepcion $servicio): JsonResponse
    {
        $datos = $request->validate([
            'operacion_id' => ['required', 'uuid'], 'version_conocida' => ['required', 'integer', 'min:1'],
            'cliente_id' => ['required', 'uuid'], 'motivo' => ['required', 'string', 'min:10', 'max:2000'],
        ]);
        $recepcion = $servicio->corregir($recepcion, $datos, $request->user());

        return response()->json(['data' => $this->recepcion($recepcion->refresh(), true)]);
    }

    /** Ajuste de administración solo en la cuenta corriente de envases: no toca guías, lotes ni kilos. */
    public function ajustarCuentaEnvases(Request $request, RecepcionRomana $recepcion, ServicioAjusteCuentaEnvasesRecepcion $servicio,
        ServicioCorreccionIntegralRecepcion $integral): JsonResponse
    {
        $datos = $request->validate([
            'operacion_id' => ['required', 'uuid'], 'version_conocida' => ['required', 'integer', 'min:1'],
            'motivo' => ['required', 'string', 'min:10', 'max:2000'],
            'productor_csg' => ['nullable', 'string', 'max:40'],
            'productor_entregados_csg' => ['nullable', 'string', 'max:40'],
            'envases' => ['required', 'array', 'min:1', 'max:20'],
            'envases.*.tipo_envase' => ['required', 'distinct', Rule::in(array_column(TipoEnvaseRomana::catalogo(), 'codigo'))],
            'envases.*.recibidos' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'envases.*.entregados' => ['nullable', 'integer', 'min:0', 'max:100000'],
        ]);
        $recepcion = $servicio->ajustar($recepcion, $datos, $request->user());

        return response()->json(['data' => [...$this->recepcion($recepcion->refresh(), true),
            'correccion_integral' => [...$integral->estado($recepcion), 'cuenta_envases' => $servicio->estado($recepcion)]]]);
    }

    public function corregirIntegral(Request $request, RecepcionRomana $recepcion, ServicioCorreccionIntegralRecepcion $servicio): JsonResponse
    {
        $tipos = array_column(TipoEnvaseRomana::catalogo(), 'codigo');
        $datos = $request->validate([
            'operacion_id' => ['required', 'uuid'], 'version_conocida' => ['required', 'integer', 'min:1'],
            'motivo_correccion' => ['required', 'string', 'min:10', 'max:2000'],
            'guias' => ['required', 'array', 'min:1', 'max:20'], 'guias.*.id' => ['required', 'uuid'],
            'guias.*.numero_guia_despacho' => ['required', 'string', 'max:80'],
            'guias.*.envases' => ['present', 'array'], 'guias.*.envases.*.tipo_envase' => ['required', Rule::in($tipos)],
            'guias.*.envases.*.cantidad' => ['required', 'integer', 'min:0', 'max:100000'],
            'segmentos' => ['sometimes', 'array'], 'segmentos.*.id' => ['required', 'uuid'],
            'segmentos.*.envases' => ['present', 'array'], 'segmentos.*.envases.*.tipo_envase' => ['required', Rule::in($tipos)],
            'segmentos.*.envases.*.cantidad' => ['required', 'integer', 'min:0', 'max:100000'],
            'segmentos.*.envases.*.cantidad_vacia' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:100000'],
            'envases_validados' => ['sometimes', 'array'], 'envases_validados.*.tipo_envase' => ['required', Rule::in($tipos)],
            'envases_validados.*.cantidad' => ['required', 'integer', 'min:0', 'max:100000'],
            'propiedades' => ['sometimes', 'array'], 'propiedades.*.tipo_envase' => ['required', Rule::in($tipos)],
            'propiedades.*.propiedad' => ['required', Rule::in(['cliente', 'propia', 'arrendada'])],
            'destare' => ['nullable', 'array'], 'destare.peso_tara' => ['required_with:destare', 'numeric', 'gt:0', 'max:100000'],
            'destare.modo_salida_envases' => ['required_with:destare', Rule::in(['mismos', 'diferentes', 'vacio'])],
            'destare.numero_guia_salida' => ['nullable', 'string', 'max:80'],
            'destare.salida_productor_csg' => ['nullable', 'string', 'max:40'],
            'destare.salida_envases' => ['sometimes', 'array'], 'destare.salida_envases.*.tipo_envase' => ['required', Rule::in($tipos)],
            'destare.salida_envases.*.cantidad' => ['required', 'integer', 'min:0', 'max:100000'],
            'destare.taras_envases' => ['sometimes', 'array'], 'destare.taras_envases.*.tipo_envase' => ['required', Rule::in($tipos)],
            'destare.taras_envases.*.tara_unitaria' => ['required', 'numeric', 'gt:0', 'max:1000'],
        ]);
        $recepcion = $servicio->corregir($recepcion, $datos, $request->user());

        return response()->json(['data' => [...$this->recepcion($recepcion->refresh(), true), 'correccion_integral' => $servicio->estado($recepcion)]]);
    }

    public function anular(Request $request, RecepcionRomana $recepcion, ServicioAnulacionRecepcionRomana $servicio): JsonResponse
    {
        Gate::authorize('anular-recepciones-romana');
        $datos = $request->validate(['operacion_id' => ['required', 'uuid'],
            'version_conocida' => ['required', 'integer', 'min:1'], 'motivo' => ['required', 'string', 'min:10', 'max:2000']]);
        $datos['version_conocida'] = (int) $datos['version_conocida'];
        $servicio->anular($recepcion, $datos, $request->user());

        return $this->show($recepcion->refresh());
    }

    /** Libera una Validación MP tomada que nadie confirma, para que la tome otro validador. */
    public function liberarValidacionMp(Request $request, RecepcionRomana $recepcion, ServicioValidacionMp $servicio): JsonResponse
    {
        Gate::authorize('liberar-validacion-mp');
        $datos = $request->validate(['operacion_id' => ['required', 'uuid'], 'motivo' => ['required', 'string', 'min:10', 'max:2000']]);
        $servicio->liberar($recepcion, trim($datos['motivo']), $datos['operacion_id'], $request->user());

        return $this->show($recepcion->refresh());
    }

    public function destroy(Request $request, RecepcionRomana $recepcion, ServicioAnulacionRecepcionRomana $servicio): JsonResponse
    {
        Gate::authorize('eliminar-recepciones-romana');
        $datos = $request->validate(['operacion_id' => ['required', 'uuid'],
            'version_conocida' => ['required', 'integer', 'min:1'], 'motivo' => ['required', 'string', 'min:10', 'max:2000']]);
        $datos['version_conocida'] = (int) $datos['version_conocida'];
        $servicio->eliminar($recepcion, $datos, $request->user());

        return $this->show($recepcion->refresh());
    }

    public function confirmarIngreso(
        ConfirmarIngresoRomanaRequest $request,
        RecepcionRomana $recepcion,
        ServicioRecepcionRomana $servicio,
    ): JsonResponse {
        $recepcion = $servicio->confirmarIngreso(
            $recepcion,
            (string) $request->validated('operacion_id'),
            $request->user(),
        );

        return response()->json(['data' => $this->recepcion($recepcion, true)]);
    }

    public function cerrar(
        CerrarRecepcionRomanaRequest $request,
        RecepcionRomana $recepcion,
        ServicioRecepcionRomana $servicio,
    ): JsonResponse {
        $recepcion = $servicio->cerrar($recepcion, $request->validated(), $request->user());

        return response()->json(['data' => $this->recepcion($recepcion, true)]);
    }

    public function corregirSalidaEnvases(
        CorregirSalidaEnvasesRomanaRequest $request,
        RecepcionRomana $recepcion,
        ServicioRecepcionRomana $servicio,
    ): JsonResponse {
        $recepcion = $servicio->corregirSalidaEnvases($recepcion, $request->validated(), $request->user());

        return response()->json(['data' => $this->recepcion($recepcion, true)]);
    }

    public function registrarPesajeEnvases(
        RegistrarPesajeEnvasesRomanaRequest $request,
        RecepcionRomana $recepcion,
        ServicioRecepcionRomana $servicio,
    ): JsonResponse {
        $recepcion = $servicio->registrarPesajeEnvases(
            $recepcion,
            $request->validated(),
            $request->user(),
        );

        return response()->json(['data' => $this->recepcion($recepcion, true)]);
    }

    public function anularPesajeEnvases(
        AnularPesajeEnvasesRomanaRequest $request,
        RecepcionRomana $recepcion,
        PesajeEnvaseRecepcionRomana $pesaje,
        ServicioRecepcionRomana $servicio,
    ): JsonResponse {
        $recepcion = $servicio->anularPesajeEnvases(
            $recepcion,
            $pesaje,
            $request->validated(),
            $request->user(),
        );

        return response()->json(['data' => $this->recepcion($recepcion, true)]);
    }

    public function avisoRecibo(
        RecepcionRomana $recepcion,
        GeneradorAvisoReciboPdf $generador,
    ): Response {
        Gate::authorize('consultar-romana');
        $pdf = $generador->generar($recepcion);
        $nombre = 'aviso-recibo-'.strtolower((string) $recepcion->numero_recepcion).'.pdf';

        return response($pdf, Response::HTTP_OK, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$nombre.'"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function registroPesajeEnBlanco(GeneradorAvisoReciboPdf $generador): Response
    {
        Gate::authorize('consultar-romana');

        return response($generador->generarEnBlanco(), Response::HTTP_OK, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="registro-pesaje-romana-en-blanco.pdf"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    /** @return array<string, mixed> */
    private function recepcion(RecepcionRomana $recepcion, bool $conEventos = false): array
    {
        $esPesajeEnvases = $recepcion->tipo_recepcion === TipoRecepcionRomana::FrutaPesajeEnvases;
        $esSoloEnvases = $recepcion->tipo_recepcion === TipoRecepcionRomana::SoloEnvases;
        // Uno o más tipos de envase: el avance y el cierre se controlan por tipo.
        $tiposPesaje = $recepcion->avancePesajeEnvasesPorTipo();
        $cantidadDeclaradaPesaje = $esPesajeEnvases
            ? array_sum(array_column($tiposPesaje, 'cantidad_declarada'))
            : null;
        $cantidadPesada = $esPesajeEnvases ? (int) $recepcion->cantidad_envases_pesados : null;
        $cantidadPendiente = $esPesajeEnvases
            ? array_sum(array_column($tiposPesaje, 'cantidad_pendiente'))
            : null;
        $pesajeCompleto = $esPesajeEnvases
            && $cantidadDeclaradaPesaje > 0
            && $cantidadPendiente === 0
            && $cantidadPesada === $cantidadDeclaradaPesaje;
        $puedeEditar = $recepcion->estado->esEditable()
            && (! $esPesajeEnvases || $cantidadPesada === 0);

        $datos = [
            'id' => $recepcion->id,
            'numero_recepcion' => $recepcion->numero_recepcion,
            'estado' => $recepcion->estado->value,
            'estado_validacion_mp' => $recepcion->estado_validacion_mp->value,
            'temporada' => [
                'id' => $recepcion->temporada_id,
                'codigo' => $recepcion->temporada_codigo_snapshot,
                'nombre' => $recepcion->temporada_nombre_snapshot,
            ],
            'cliente' => [
                'id' => $recepcion->cliente_id,
                'codigo' => $recepcion->cliente_codigo_snapshot,
                'nombre' => $recepcion->cliente_nombre_snapshot,
            ],
            'tipo_servicio' => $recepcion->tipo_servicio->value,
            'tipo_recepcion' => $recepcion->tipo_recepcion->value,
            'taras_romana_snapshot' => $recepcion->taras_romana_snapshot,
            'especie_validacion_id' => $recepcion->especie_validacion_id,
            'concepto_envases' => $recepcion->concepto_envases?->value,
            // Devolución de un productor: CSG al que se abonan los envases y guía de salida devuelta.
            'devolucion' => $recepcion->datosDevolucion(),
            'cantidad_envases_declarados' => $recepcion->cantidad_envases_declarados,
            'tipo_envase_declarado' => $recepcion->tipo_envase_declarado->value,
            'envases' => $recepcion->detallesEnvases->map(fn ($detalle): array => [
                'id' => $detalle->id,
                'tipo_envase' => $detalle->tipo_envase->value,
                'propiedad' => $recepcion->propiedadEnvase($detalle->tipo_envase->value)->value,
                'cantidad_declarada' => $detalle->cantidad_declarada,
                'cantidad_validada' => $detalle->cantidad_validada,
                'cantidad_vacia' => $detalle->cantidad_vacia,
                'cantidad_con_fruta' => $detalle->cantidad_validada === null ? null : $detalle->cantidadConFruta(),
                'tara_unitaria_salida' => $detalle->tara_unitaria_salida !== null
                    ? (float) $detalle->tara_unitaria_salida
                    : null,
                'diferencia' => $detalle->cantidad_validada === null
                    ? null
                    : $detalle->cantidad_validada - $detalle->cantidad_declarada,
            ])->values(),
            'numero_guia_despacho' => $recepcion->numero_guia_despacho,
            'guias' => app(ServicioGuiasRecepcionRomana::class)->datos($recepcion),
            'numero_guia_salida' => $recepcion->numero_guia_salida,
            // Camión con varios CSG: productor que recibe los envases del destare, y los CSG para elegirlo.
            'salida_productor' => $recepcion->salida_productor_snapshot,
            ...($conEventos ? ['productores_csg' => array_map(fn (array $p): array => ['codigo' => $p['codigo'], 'nombre' => $p['nombre']],
                app(ProductoresRecepcion::class)->opciones($recepcion))] : []),
            'modo_salida_envases' => $recepcion->modo_salida_envases
                ?? ($recepcion->estado === EstadoRecepcionRomana::Cerrado && ! $esPesajeEnvases && ! $esSoloEnvases
                    ? ($recepcion->salida_sin_envases ? 'vacio' : 'mismos') : null),
            'salida_envases' => $recepcion->salidasEnvases->map(fn ($salida): array => [
                'tipo_envase' => $salida->tipo_envase->value,
                'cantidad' => $salida->cantidad,
                'tara_unitaria' => (float) $salida->tara_unitaria,
            ])->values(),
            'patente_camion' => $recepcion->patente_camion,
            'tipo_camion' => $recepcion->tipo_camion?->value,
            'patente_carro' => $recepcion->patente_carro,
            'rut_conductor' => $recepcion->rut_conductor,
            'nombre_conductor' => $recepcion->nombre_conductor,
            'peso_bruto' => $recepcion->peso_bruto !== null ? (float) $recepcion->peso_bruto : null,
            'peso_tara' => $recepcion->peso_tara !== null ? (float) $recepcion->peso_tara : null,
            'peso_neto' => $recepcion->peso_neto !== null ? (float) $recepcion->peso_neto : null,
            'salida_sin_envases' => $recepcion->salida_sin_envases,
            'peso_tara_envases' => $recepcion->peso_tara_envases !== null
                ? (float) $recepcion->peso_tara_envases
                : null,
            'peso_tara_total' => $recepcion->peso_tara !== null
                ? round(
                    (float) $recepcion->peso_tara + (float) ($recepcion->peso_tara_envases ?? 0),
                    3,
                )
                : null,
            'tipo_envase_calculo_neto' => $recepcion->tipo_envase_calculo_neto,
            'reparto_neto_envases' => $recepcion->reparto_neto_envases,
            'configuracion_reparto' => app(ServicioRepartoEnvases::class)->configuracion($recepcion->especie_validacion_id),
            'cantidad_envase_calculo_neto' => $recepcion->cantidad_envase_calculo_neto,
            'peso_neto_por_envase' => $recepcion->peso_neto_por_envase !== null
                ? (float) $recepcion->peso_neto_por_envase
                : null,
            'pesaje_envases' => $esPesajeEnvases ? [
                'tipo_envase' => $recepcion->tipo_envase_pesaje?->value,
                'tara_unitaria' => $recepcion->tara_unitaria_envase !== null
                    ? (float) $recepcion->tara_unitaria_envase
                    : null,
                'cantidad_declarada' => $cantidadDeclaradaPesaje,
                'cantidad_pesada' => $cantidadPesada,
                'cantidad_pendiente' => $cantidadPendiente,
                'completo' => $pesajeCompleto,
                'tipos' => $tiposPesaje,
                'cantidad_lecturas_activas' => $recepcion->relationLoaded('pesajesEnvases')
                    ? $recepcion->pesajesEnvases->whereNull('anulado_at')->count()
                    : null,
            ] : null,
            'fecha_ingreso' => $esSoloEnvases
                ? $recepcion->ingreso_at?->copy()
                    ->setTimezone(config('app.operational_timezone'))
                    ->toDateString()
                : null,
            'ingreso_at' => $recepcion->ingreso_at?->toAtomString(),
            // Momento en que se digitó; difiere del ingreso cuando se registró después.
            'registrado_at' => $recepcion->created_at?->toAtomString(),
            ...app(CalendarioOperativo::class)->datos($recepcion->ingreso_at, 'UTC'),
            'ingreso_confirmado_at' => $recepcion->ingreso_confirmado_at?->toAtomString(),
            'salida_at' => $recepcion->salida_at?->toAtomString(),
            'validacion_tomada_at' => $recepcion->validacion_tomada_at?->toAtomString(),
            'validado_at' => $recepcion->validado_at?->toAtomString(),
            'observacion' => $recepcion->observacion,
            'observacion_cierre' => $recepcion->observacion_cierre,
            // Diferencias de conteo y vacíos de Validación MP; también van en el RPR-01.
            'observacion_conteo' => app(ObservacionConteoRecepcion::class)->lineas($recepcion),
            'version' => $recepcion->version,
            'puede_editar' => $puedeEditar,
            'puede_corregir_peso_bruto' => Gate::allows('corregir-peso-bruto-romana')
                && $recepcion->estado !== EstadoRecepcionRomana::Anulada && $recepcion->eliminada_at === null
                && ! $esSoloEnvases && (! $esPesajeEnvases || $cantidadPesada > 0),
            // Tara transversal: con destare por camión, tras cerrar; con pesaje acumulativo, en cualquier etapa.
            'puede_corregir_tara' => Gate::allows('corregir-tara-romana')
                && $recepcion->estado !== EstadoRecepcionRomana::Anulada && $recepcion->eliminada_at === null
                && ! $esSoloEnvases && ($esPesajeEnvases || $recepcion->estado === EstadoRecepcionRomana::Cerrado),
            'puede_corregir_fecha_real' => $conEventos && app(ServicioFechaRealRecepcionRomana::class)->disponible($recepcion, request()->user()),
            'puede_anular' => Gate::allows('anular-recepciones-romana') && $recepcion->estado !== EstadoRecepcionRomana::Anulada,
            'puede_liberar_validacion_mp' => Gate::allows('liberar-validacion-mp') && $recepcion->estado !== EstadoRecepcionRomana::Anulada
                && $recepcion->estado_validacion_mp === EstadoValidacionMp::EnCurso,
            'puede_eliminar' => Gate::allows('eliminar-recepciones-romana') && $recepcion->estado !== EstadoRecepcionRomana::Anulada,
            'eliminada' => $recepcion->eliminada_at !== null,
            'eliminada_at' => $recepcion->eliminada_at?->toAtomString(),
            'correccion_administrativa_disponible' => $recepcion->estado !== EstadoRecepcionRomana::Anulada && $recepcion->estado_validacion_mp === EstadoValidacionMp::Pendiente
                && (! $esPesajeEnvases || $cantidadPesada === 0),
            'puede_confirmar_ingreso' => $recepcion->estado === EstadoRecepcionRomana::EnBasculaIngreso,
            'puede_registrar_pesaje' => $recepcion->estado === EstadoRecepcionRomana::EnPesajeEnvases,
            'puede_corregir_salida' => $conEventos && $recepcion->estado === EstadoRecepcionRomana::Cerrado
                && $recepcion->modo_salida_envases !== null
                && ! $recepcion->lotesMateriaPrima()->exists(),
            'destare_pendiente_validacion' => $recepcion->estado === EstadoRecepcionRomana::EnBasculaSalida
                && ! $esSoloEnvases && ! $esPesajeEnvases
                && $recepcion->estado_validacion_mp !== EstadoValidacionMp::Validada,
            'puede_cerrar' => ($recepcion->estado === EstadoRecepcionRomana::EnBasculaSalida
                && ($esSoloEnvases || $esPesajeEnvases || $recepcion->estado_validacion_mp === EstadoValidacionMp::Validada))
                || ($recepcion->estado === EstadoRecepcionRomana::EnPesajeEnvases && $pesajeCompleto),
            'aviso_recibo_disponible' => true,
            'rc02_recepcion_disponible' => app(ServicioInspeccionEnvases::class)->disponible($recepcion, 'recepcion'),
            'rc02_despacho_disponible' => app(ServicioInspeccionEnvases::class)->disponible($recepcion, 'despacho'),
            'inspecciones_envases' => $recepcion->inspeccionesEnvases->map(fn ($i) => app(ServicioInspeccionEnvases::class)->serializar($i))->values()->all(),
            'creado_por' => $this->usuario($recepcion->creadoPor),
            'ingreso_confirmado_por' => $this->usuario($recepcion->ingresoConfirmadoPor),
            'cerrado_por' => $this->usuario($recepcion->cerradoPor),
            'validacion_tomada_por' => $this->usuario($recepcion->validacionTomadaPor),
        ];

        if ($conEventos) {
            $prestamo = app(ServicioPrestamoInternoEnvases::class)->prestamo($recepcion);
            $datos['bins_prestados_planta'] = $prestamo ? [
                'cantidad' => $prestamo->cantidad,
                'devuelto' => MovimientoEnvase::query()->where('movimiento_origen_id', $prestamo->id)
                    ->where('tipo_movimiento', TipoMovimientoEnvase::DevolucionPrestamoInterno->value)->exists(),
            ] : null;
            $datos['lecturas_pesaje_envases'] = $recepcion->relationLoaded('pesajesEnvases')
                ? $recepcion->pesajesEnvases
                    ->map(fn (PesajeEnvaseRecepcionRomana $pesaje): array => [
                        'id' => $pesaje->id,
                        'secuencia' => $pesaje->secuencia,
                        'tipo_envase' => $pesaje->tipo_envase->value,
                        'cantidad_envases' => $pesaje->cantidad_envases,
                        'envases' => $pesaje->lineas(),
                        'peso_bruto' => (float) $pesaje->peso_bruto,
                        'tara_unitaria' => (float) $pesaje->tara_unitaria_envase,
                        'peso_tara' => (float) $pesaje->peso_tara,
                        'peso_neto' => (float) $pesaje->peso_neto,
                        'peso_neto_por_envase' => round(
                            (float) $pesaje->peso_neto / $pesaje->cantidad_envases,
                            3,
                        ),
                        'observacion' => $pesaje->observacion,
                        'pesado_at' => $pesaje->pesado_at?->toAtomString(),
                        'registrado_por' => $this->usuario($pesaje->registradoPor),
                        'anulado' => $pesaje->anulado_at !== null,
                        'anulado_at' => $pesaje->anulado_at?->toAtomString(),
                        'anulado_por' => $this->usuario($pesaje->anuladoPor),
                        'motivo_anulacion' => $pesaje->motivo_anulacion,
                    ])->values()
                : collect();
            $datos['lotes_materia_prima'] = $recepcion->lotesMateriaPrima()->orderBy('numero_lote')
                ->get(['id', 'numero_lote', 'estado', 'kilos_netos_confirmados'])
                ->map(fn ($lote): array => ['id' => $lote->id, 'numero_lote' => $lote->numero_lote,
                    'estado' => $lote->estado->value, 'kilos_netos' => $lote->kilos_netos_confirmados === null ? null : (float) $lote->kilos_netos_confirmados])->values();
            $datos['eventos'] = $recepcion->eventos
                ->map(fn (EventoRecepcionRomana $evento): array => [
                    'id' => $evento->id,
                    'tipo' => $evento->tipo->value,
                    'estado_anterior' => $evento->estado_anterior?->value,
                    'estado_nuevo' => $evento->estado_nuevo->value,
                    'ocurrido_at' => $evento->ocurrido_at?->toAtomString(),
                    'usuario' => $this->usuario($evento->usuario),
                    'datos' => $evento->datos,
                ])->values();
        }

        return $datos;
    }

    /** @return array{id: int, nombre: string}|null */
    private function usuario(mixed $usuario): ?array
    {
        return $usuario ? ['id' => $usuario->id, 'nombre' => $usuario->name] : null;
    }
}

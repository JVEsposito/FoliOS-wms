<?php

namespace App\Http\Resources;

use App\Enums\EstadoCarga;
use App\Enums\EstadoCargaFolio;
use App\Services\Cargas\CalculadorConcentracionCarga;
use App\Services\Cargas\ServicioAcopioCarga;
use App\Services\Cargas\ServicioInstructivosCarga;
use App\Services\InspeccionSag\ServicioRetencionesLoteSag;
use App\Services\Jornadas\CalendarioOperativo;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

class CargaResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $asignacionesActuales = $this->resource->relationLoaded('asignacionesActuales')
            ? $this->asignacionesActuales
            : collect();
        $asignaciones = $this->asignacionesVisibles($asignacionesActuales);
        $folios = $this->transformarFolios($asignaciones);
        $alertasSag = app(ServicioRetencionesLoteSag::class)->alertasCarga($this->resource, $asignaciones);
        $concentracion = app(CalculadorConcentracionCarga::class)
            ->calcular($asignaciones, incluirFoliosConcentrados: $request->routeIs('api.cargas.operacion-turno'));
        $dependencias = app(ServicioAcopioCarga::class)->dependencias($asignaciones);
        $concentracion['recepciones_pendientes'] = count($dependencias);
        $concentracion['dependencias'] = $dependencias;

        return [
            'id' => $this->id,
            'temporada' => $this->whenLoaded('temporada', fn () => $this->temporada ? [
                'id' => $this->temporada->id,
                'codigo' => $this->temporada->codigo,
                'nombre' => $this->temporada->nombre,
                'activa' => $this->temporada->activa,
            ] : null),
            'codigo' => $this->codigo,
            'numero_orden_externa' => $this->numero_orden_externa,
            'estado' => $this->estado->value,
            'modalidad_salida' => $this->modalidad_salida->value,
            'prioridad' => $this->prioridad->value,
            'version' => $this->version,
            'observacion' => $this->observacion,
            'camara_objetivo' => $this->whenLoaded('camaraObjetivo', fn () => $this->camaraObjetivo ? [
                'id' => $this->camaraObjetivo->id,
                'codigo' => $this->camaraObjetivo->codigo,
                'nombre' => $this->camaraObjetivo->nombre,
            ] : null),
            'anden_previsto' => $this->whenLoaded('andenPrevisto', fn () => $this->andenPrevisto ? [
                'id' => $this->andenPrevisto->id,
                'codigo' => $this->andenPrevisto->codigo,
                'nombre' => $this->andenPrevisto->nombre,
            ] : null),
            'camion_en_anden' => $this->whenLoaded(
                'presenciaAndenActiva',
                fn () => $this->presenciaAndenActiva ? [
                    'id' => $this->presenciaAndenActiva->id,
                    'patente' => $this->presenciaAndenActiva->patente,
                    'conductor' => $this->presenciaAndenActiva->conductor,
                    'observacion' => $this->presenciaAndenActiva->observacion_ingreso,
                    'ingresada_at' => $this->presenciaAndenActiva->ingresada_at?->toAtomString(),
                    'anden' => $this->presenciaAndenActiva->relationLoaded('anden') ? [
                        'id' => $this->presenciaAndenActiva->anden->id,
                        'codigo' => $this->presenciaAndenActiva->anden->codigo,
                        'nombre' => $this->presenciaAndenActiva->anden->nombre,
                    ] : null,
                    'registrada_por' => $this->presenciaAndenActiva->relationLoaded('ingresadaPor') ? [
                        'id' => $this->presenciaAndenActiva->ingresadaPor->id,
                        'nombre' => $this->presenciaAndenActiva->ingresadaPor->name,
                    ] : null,
                ] : null,
            ),
            'embarque' => $this->whenLoaded('embarque', fn () => $this->embarque ? [
                'id' => $this->embarque->id,
                'codigo' => $this->embarque->codigo,
                'numeros_externos' => $this->embarque->relationLoaded('instructivos')
                    ? $this->embarque->instructivos->pluck('numero_externo')
                        ->filter()->unique()->values()
                    : [],
                'fecha_programada' => $this->embarque->fecha_programada?->toDateString(),
                'hora_programada' => substr((string) $this->embarque->hora_programada, 0, 5),
                'datos_despacho_sugeridos' => $this->datosDespachoSugeridos(),
                'modalidad' => $this->embarque->modalidad->value,
                'estado' => $this->embarque->estado->value,
            ] : null),
            'total_folios' => $folios->count(),
            'alertas_sag' => $alertasSag,
            'salida_restringida_sag' => collect($alertasSag)->contains('bloquea_salida', true),
            'puede_completar_destino_cierre' => ServicioRetencionesLoteSag::permiteCompletarDestino($alertasSag),
            'destino_cierre_pendiente' => $this->destinoCierrePendiente($asignaciones),
            'total_programado' => $this->resource->relationLoaded('embarque') && $this->embarque?->relationLoaded('instructivos')
                && $this->embarque->instructivos->isNotEmpty()
                && $this->embarque->instructivos->every(fn ($i): bool => $i->cantidad_pallets !== null)
                    ? (int) $this->embarque->instructivos->sum('cantidad_pallets') : null,
            'segregaciones' => $this->segregaciones($asignaciones, $concentracion),
            'folios_sin_instructivo' => $asignaciones->whereNull('instructivo_embarque_id')->pluck('folio_id')->values(),
            'folios' => $folios,
            'distribucion' => $this->distribucion($folios),
            'progreso' => $concentracion,
            'incidencias_abiertas' => (int) ($this->incidencias_abiertas ?? 0),
            'tareas' => $this->whenLoaded('tareas', fn () => $this->tareas->map(fn ($tarea): array => [
                'id' => $tarea->id,
                'estado' => $tarea->estado->value,
                'camara_origen' => $tarea->relationLoaded('camaraOrigen') ? [
                    'id' => $tarea->camaraOrigen->id,
                    'codigo' => $tarea->camaraOrigen->codigo,
                    'nombre' => $tarea->camaraOrigen->nombre,
                ] : null,
                'responsable' => $tarea->relationLoaded('responsable') && $tarea->responsable ? [
                    'id' => $tarea->responsable->id,
                    'nombre' => $tarea->responsable->name,
                ] : null,
                'asumida_at' => $tarea->asumida_at?->toAtomString(),
                'completada_at' => $tarea->completada_at?->toAtomString(),
            ])->values()),
            'creada_por' => $this->whenLoaded('creadaPor', fn () => [
                'id' => $this->creadaPor?->id,
                'nombre' => $this->creadaPor?->name,
            ]),
            'actualizada_por' => $this->whenLoaded('actualizadaPor', fn () => [
                'id' => $this->actualizadaPor?->id,
                'nombre' => $this->actualizadaPor?->name,
            ]),
            'publicada_por' => $this->whenLoaded('publicadaPor', fn () => $this->publicadaPor ? [
                'id' => $this->publicadaPor->id,
                'nombre' => $this->publicadaPor->name,
            ] : null),
            'cancelada_por' => $this->whenLoaded('canceladaPor', fn () => $this->canceladaPor ? [
                'id' => $this->canceladaPor->id,
                'nombre' => $this->canceladaPor->name,
            ] : null),
            'publicada_at' => $this->publicada_at?->toAtomString(),
            'cancelada_at' => $this->cancelada_at?->toAtomString(),
            'motivo_cancelacion' => $this->motivo_cancelacion,
            'retorno' => $this->retornada_at ? [
                'motivo' => $this->motivo_retorno,
                'retornada_at' => $this->retornada_at->toAtomString(),
                'parcial' => $this->estado === EstadoCarga::RetornoParcial,
            ] : null,
            'cierre' => $this->cerrada_at ? [
                'patente' => $this->patente,
                'conductor' => $this->conductor,
                'observacion' => $this->observacion_cierre,
                'datos_embarque' => $this->datos_embarque_cierre,
                'administrativo' => (bool) $this->cierre_administrativo,
                'motivo_administrativo' => $this->motivo_cierre_administrativo,
                'cerrada_at' => $this->cerrada_at->toAtomString(),
                ...app(CalendarioOperativo::class)->datos($this->cerrada_at),
                'registrada_at' => $this->cierre_registrado_at?->toAtomString(),
                'cerrada_por' => $this->whenLoaded('cerradaPor', fn () => [
                    'id' => $this->cerradaPor?->id,
                    'nombre' => $this->cerradaPor?->name,
                ]),
            ] : null,
            'created_at' => $this->created_at?->toAtomString(),
            'updated_at' => $this->updated_at?->toAtomString(),
        ];
    }

    /** @return array<string, string|null> */
    private function datosDespachoSugeridos(): array
    {
        $instructivos = $this->embarque->relationLoaded('instructivos') ? $this->embarque->instructivos : collect();
        $comun = function (string $campo) use ($instructivos): ?string {
            $valores = $instructivos->pluck($campo)->map(fn ($valor): string => trim((string) $valor))->unique();

            return $valores->count() === 1 && $valores->first() !== '' ? $valores->first() : null;
        };
        $destinos = $instructivos->map(fn ($i): string => collect([$i->destino_ciudad, $i->destino_pais])
            ->map(fn ($valor): string => trim((string) $valor))->filter()->implode(', '))->unique();

        return [
            'orden_embarque' => $instructivos->isEmpty() ? $this->numero_orden_externa : $comun('numero_externo'),
            'booking' => $comun('booking'),
            'sps' => $comun('sps'),
            'dus' => $comun('dus'),
            'sello_sag' => $comun('sello_sag'),
            'contenedor' => $this->embarque->contenedor,
            'destino' => $destinos->count() === 1 && $destinos->first() !== '' ? $destinos->first() : null,
            'puerto_embarque' => $this->embarque->puerto_embarque,
        ];
    }

    /**
     * @param  Collection<int, mixed>  $actuales
     * @return Collection<int, mixed>
     */
    private function asignacionesVisibles(Collection $actuales): Collection
    {
        if ($actuales->isNotEmpty() || ! in_array($this->estado, [EstadoCarga::Cerrada, EstadoCarga::Despachada, EstadoCarga::Retornada, EstadoCarga::RetornoParcial], true)) {
            return $actuales;
        }

        if (! $this->resource->relationLoaded('asignacionesHistoricas')) {
            return collect();
        }

        return $this->asignacionesHistoricas
            ->filter(fn ($asignacion): bool => in_array($asignacion->estado, [EstadoCargaFolio::EnAnden, EstadoCargaFolio::Despachado, EstadoCargaFolio::Retornado], true))
            ->values();
    }

    /**
     * @param  Collection<int, mixed>  $asignaciones
     * @return Collection<int, array<string, mixed>>
     */
    private function transformarFolios(Collection $asignaciones): Collection
    {
        return $asignaciones
            ->map(function ($asignacion): array {
                $folio = $asignacion->folio;
                $ubicacion = $folio?->ubicacionActual;
                $posicion = $ubicacion?->posicion;
                $camara = $posicion?->camara;
                $instructivo = $this->resource->relationLoaded('embarque') && $this->embarque?->relationLoaded('instructivos')
                    ? $this->embarque->instructivos->firstWhere('id', $asignacion->instructivo_embarque_id) : null;
                $prefrio = $folio && $folio->relationLoaded('procesosPrefrio')
                    ? $folio->procesosPrefrio->sortByDesc('created_at')->first(
                        fn ($item): bool => in_array($item->estado->value, ['en_proceso', 'aprobado'], true),
                    )
                    : null;

                return [
                    'asignacion_id' => $asignacion->id,
                    'instructivo_embarque_id' => $asignacion->instructivo_embarque_id,
                    'instructivo' => $instructivo ? [
                        'id' => $instructivo->id, 'orden' => $instructivo->orden,
                        'numero_externo' => $instructivo->numero_externo, 'booking' => $instructivo->booking,
                    ] : null,
                    'id' => $folio?->id,
                    'numero_folio' => $folio?->numero_folio,
                    'tipo_bulto' => $folio?->tipo_bulto?->value,
                    'cantidad_cajas' => isset($folio?->datos_externos['cantidad_cajas'])
                        ? (int) $folio->datos_externos['cantidad_cajas']
                        : null,
                    'estado_operacional' => $folio?->estado_operacional?->value,
                    'estado_carga' => $asignacion->estado->value,
                    'prefrio' => $prefrio?->proceso?->tunel ? [
                        'tunel' => $prefrio->proceso->tunel->codigo,
                        'estado' => $prefrio->estado->value,
                    ] : null,
                    'anden' => $asignacion->relationLoaded('anden') && $asignacion->anden ? [
                        'id' => $asignacion->anden->id,
                        'codigo' => $asignacion->anden->codigo,
                        'nombre' => $asignacion->anden->nombre,
                    ] : null,
                    'asignado_at' => $asignacion->asignado_at?->toAtomString(),
                    'enviado_anden_at' => $asignacion->enviado_anden_at?->toAtomString(),
                    'cargado_at' => $asignacion->cargado_at?->toAtomString(),
                    'retornado_at' => $asignacion->retornado_at?->toAtomString(),
                    'ubicacion' => $posicion && $camara ? [
                        'camara' => [
                            'id' => $camara->id,
                            'codigo' => $camara->codigo,
                            'nombre' => $camara->nombre,
                        ],
                        'posicion' => [
                            'id' => $posicion->id,
                            'banda' => $posicion->banda,
                            'posicion' => $posicion->posicion,
                            'nivel' => $posicion->nivel,
                            'etiqueta' => $posicion->etiqueta,
                        ],
                    ] : null,
                ];
            })
            ->values();
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $folios
     * @return Collection<int, array<string, mixed>>
     */
    private function distribucion(Collection $folios): Collection
    {
        return $folios
            ->filter(fn (array $folio): bool => $folio['ubicacion'] !== null)
            ->groupBy(fn (array $folio): string => $folio['ubicacion']['camara']['id'])
            ->map(function (Collection $grupo): array {
                $primero = $grupo->first();

                return [
                    'camara' => $primero['ubicacion']['camara'],
                    'cantidad' => $grupo->count(),
                ];
            })
            ->values();
    }

    private function destinoCierrePendiente(Collection $asignaciones): bool
    {
        if ($this->estado !== EstadoCarga::Despachada || ! $this->resource->relationLoaded('embarque')
            || ! $this->embarque?->relationLoaded('instructivos')) {
            return false;
        }
        $servicio = app(ServicioInstructivosCarga::class);

        return $servicio->destinosPendientes($servicio->conPallets($this->embarque->instructivos, $asignaciones))->isNotEmpty();
    }

    private function segregaciones(Collection $asignaciones, array $concentracion): Collection
    {
        if (! $this->resource->relationLoaded('embarque') || ! $this->embarque?->relationLoaded('instructivos')) {
            return collect();
        }

        return $this->embarque->instructivos->map(function ($instructivo) use ($asignaciones, $concentracion): array {
            $grupo = $asignaciones->where('instructivo_embarque_id', $instructivo->id)->values();

            return [
                'id' => $instructivo->id,
                'orden' => $instructivo->orden,
                'numero_externo' => $instructivo->numero_externo,
                'recibidor' => $instructivo->recibidor,
                'booking' => $instructivo->booking,
                'destino_pais' => $instructivo->destino_pais,
                'destino_ciudad' => $instructivo->destino_ciudad,
                'pallets_programados' => $instructivo->cantidad_pallets,
                'cajas_programadas' => $instructivo->cantidad_cajas,
                'pallets_asignados' => $grupo->count(),
                'pallets_pendientes' => $instructivo->cantidad_pallets === null ? null : max(0, $instructivo->cantidad_pallets - $grupo->count()),
                'folios' => $grupo->pluck('folio_id')->values(),
                'progreso' => $concentracion['segregaciones'][$instructivo->id] ?? app(CalculadorConcentracionCarga::class)->calcular($grupo),
            ];
        })->values();
    }
}

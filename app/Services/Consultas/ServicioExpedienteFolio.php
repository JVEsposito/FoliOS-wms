<?php

namespace App\Services\Consultas;

use App\Enums\TipoBulto;
use App\Models\CambioAtributosPt;
use App\Models\Folio;
use App\Models\Movimiento;
use App\Models\PartidaNacionalPt;
use App\Models\ProcesoPrefrioFolio;
use App\Models\Repaletizaje;
use App\Models\TransferenciaClientePtFolio;
use App\Models\User;
use App\Models\ValidacionPallet;
use App\Services\Folios\ServicioEliminacionFolioManual;
use BackedEnum;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

class ServicioExpedienteFolio
{
    public function __construct(
        private readonly ServicioExpedienteMaterial $expedienteMaterial,
        private readonly ServicioTrazabilidadCargasFolio $trazabilidadCargas,
    ) {}

    /** @return array<string, mixed> */
    public function obtener(Folio $folio): array
    {
        if ($folio->tipo_bulto === TipoBulto::Material) {
            return $this->expedienteMaterial->obtener($folio);
        }

        $folio->load(['temporada', 'ubicacionActual.posicion.camara']);

        $validaciones = ValidacionPallet::query()
            ->where('folio_id', $folio->id)
            ->with(['usuario', 'dispositivo'])
            ->orderBy('recibido_servidor_at')
            ->get();

        $prefrio = ProcesoPrefrioFolio::query()
            ->where('folio_id', $folio->id)
            ->with(['proceso.tunel', 'cargadoPor', 'retiradoPor'])
            ->orderBy('cargado_at')
            ->get();

        $movimientos = Movimiento::query()
            ->where('folio_id', $folio->id)
            ->with([
                'usuario',
                'dispositivo',
                'camaraOrigen',
                'posicionOrigen',
                'camaraDestino',
                'posicionDestino',
            ])
            ->orderBy('recibido_servidor_at')
            ->orderBy('created_at')
            ->get();

        $repaletizajes = Repaletizaje::query()
            ->where(function ($consulta) use ($folio): void {
                $consulta->where('folio_resultante_id', $folio->id)
                    ->orWhereHas('resultados', fn ($resultados) => $resultados
                        ->where('folio_id', $folio->id))
                    ->orWhereHas('detalles', fn ($detalles) => $detalles
                        ->where('folio_origen_id', $folio->id));
            })
            ->with(['folioResultante', 'resultados.folio', 'detalles.folioOrigen', 'usuario', 'anuladoPor'])
            ->orderBy('confirmado_at')
            ->get();

        $eliminacion = $this->eliminacion($folio);
        $timeline = collect()
            ->concat($this->eventosValidacion($validaciones))
            ->concat($this->eventosPrefrio($prefrio))
            ->concat($this->eventosMovimientos($movimientos))
            ->concat($this->eventosRepaletizaje($repaletizajes, $folio))
            ->concat($this->eventosCambiosAtributos($folio))
            ->concat($this->trazabilidadCargas->eventos($folio))
            ->concat($this->eventosDespachoNacional($folio))
            ->concat($this->eventosTransferenciaCliente($folio))
            ->concat($eliminacion ? [[
                'tipo' => 'eliminacion',
                'fecha' => $eliminacion['eliminado_at'],
                'titulo' => 'Eliminado por administración',
                'descripcion' => $eliminacion['motivo'],
                'meta' => array_filter([
                    'Número original' => $eliminacion['numero_folio'],
                    'Administrador' => $eliminacion['eliminado_por'],
                ]),
            ]] : [])
            ->filter(fn (array $evento): bool => $evento['fecha'] !== null)
            ->sortBy('fecha')
            ->values()
            ->all();

        $datosExternos = $folio->datos_externos ?? [];
        $posicion = $folio->ubicacionActual?->posicion;
        $repaAgotado = $datosExternos['consumido_en_repaletizaje'] ?? null;

        return [
            'folio' => [
                'id' => $folio->id,
                'numero' => $folio->numero_folio,
                'tipo_bulto' => $this->valor($folio->tipo_bulto),
                'estado' => $this->valor($folio->estado_operacional),
                'estado_explicado' => $repaAgotado
                    ? 'agotado_por_repaletizaje'
                    : $this->valor($folio->estado_operacional),
                'condicion_termica' => $this->valor($folio->condicion_termica),
                'cantidad_cajas' => isset($datosExternos['cantidad_cajas'])
                    ? (int) $datosExternos['cantidad_cajas']
                    : null,
                'temporada' => $folio->temporada?->codigo,
                'fecha_ingreso' => $folio->fecha_ingreso?->toIso8601String(),
                'especificaciones' => [
                    'planta_origen' => $datosExternos['planta_origen']['nombre'] ?? null,
                    'guia' => $datosExternos['guia'] ?? null,
                    'csp' => $datosExternos['csp'] ?? null,
                    'referencia_externa' => $folio->identificador_externo,
                    'cliente' => $folio->exportadora,
                    'especie' => $datosExternos['especie'] ?? null,
                    'marca' => $folio->marca,
                    'variedad' => $folio->variedad,
                    'calibre' => $folio->calibre,
                    'envase' => $datosExternos['envase'] ?? null,
                    'categoria' => $datosExternos['categoria'] ?? null,
                    'csg' => $datosExternos['csg'] ?? null,
                    'predio' => $datosExternos['predio'] ?? null,
                    'cuartel' => $datosExternos['cuartel'] ?? null,
                ],
                'ubicacion' => $posicion ? [
                    'camara' => $posicion->camara?->codigo,
                    'posicion' => $posicion->etiqueta,
                ] : null,
                'repaletizaje_agotamiento' => $repaAgotado,
                'origen_sistema' => $folio->origen_sistema,
            ],
            'eliminacion' => $eliminacion,
            'acciones' => [
                'eliminar_folio_manual' => $this->eliminarFolioManual($folio),
            ],
            'validacion' => $validaciones->last() ? $this->resumenValidacion($validaciones->last()) : null,
            'repaletizajes' => $repaletizajes->map(fn (Repaletizaje $repa): array => [
                'codigo' => $repa->codigo,
                'modalidad' => $repa->modalidad ?? 'consolidacion',
                'estado' => $repa->estado,
                'tipo_resultado' => $repa->tipo_resultado,
                'folio_resultante' => $repa->folioResultante?->numero_folio,
                'folios_resultantes' => $repa->resultados->pluck('folio.numero_folio')->filter()->values()->all(),
                'cantidad_resultante' => $repa->cantidad_resultante,
                'campos_mix' => $repa->campos_mix ?? [],
                'confirmado_at' => $repa->confirmado_at?->toIso8601String(),
                'origenes' => $repa->detalles->map(fn ($detalle): array => [
                    'folio' => $detalle->folioOrigen?->numero_folio,
                    'cajas_antes' => $detalle->cajas_antes,
                    'cajas_aportadas' => $detalle->cajas_aportadas,
                    'cajas_despues' => $detalle->cajas_despues,
                ])->values()->all(),
            ])->values()->all(),
            'timeline' => $timeline,
            'totales' => [
                'validaciones' => $validaciones->count(),
                'procesos_prefrio' => $prefrio->count(),
                'movimientos' => $movimientos->count(),
                'repaletizajes' => $repaletizajes->count(),
            ],
        ];
    }

    /** Traspasos del folio completo entre clientes (compra dentro de la planta). */
    private function eventosTransferenciaCliente(Folio $folio): Collection
    {
        return TransferenciaClientePtFolio::query()
            ->where('folio_id', $folio->id)
            ->with(['transferencia.clienteOrigen:id,nombre', 'transferencia.clienteDestino:id,nombre', 'transferencia.usuario:id,name'])
            ->get()
            ->map(fn (TransferenciaClientePtFolio $linea): array => [
                'tipo' => 'transferencia_cliente',
                'fecha' => $linea->transferencia->transferida_at->toIso8601String(),
                'titulo' => 'Transferido a '.$linea->transferencia->clienteDestino?->nombre,
                'descripcion' => $linea->transferencia->motivo,
                'meta' => array_filter([
                    'Transferencia' => $linea->transferencia->codigo,
                    'Vendedor' => $linea->transferencia->clienteOrigen?->nombre,
                    'Referencia' => $linea->transferencia->referencia,
                    'Cajas' => $linea->cajas,
                    'Responsable' => $linea->transferencia->usuario?->name,
                ], fn ($valor): bool => $valor !== null),
            ]);
    }

    private function eventosDespachoNacional(Folio $folio): Collection
    {
        return PartidaNacionalPt::query()
            ->where(fn ($q) => $q->where('folio_origen_id', $folio->id)->orWhere('folio_id', $folio->id)
                ->orWhere('folio_devuelto_id', $folio->id))
            ->with(['usuario:id,name', 'despacho.usuario:id,name', 'folioDevuelto:id,numero_folio', 'devueltaPor:id,name'])
            ->get()
            ->flatMap(function (PartidaNacionalPt $partida): array {
                $eventos = [[
                    'tipo' => 'despacho_nacional',
                    'fecha' => $partida->created_at?->toIso8601String(),
                    'titulo' => 'Cajas separadas para mercado nacional',
                    'descripcion' => $partida->motivo,
                    'meta' => [
                        'Folio original' => $partida->snapshot['folio_origen'],
                        'Folio nacional' => $partida->snapshot['folio_nacional'],
                        'Cajas' => $partida->cajas,
                        'Responsable' => $partida->usuario?->name,
                    ],
                ]];
                if ($despacho = $partida->despacho) {
                    $eventos[] = [
                        'tipo' => 'despacho_nacional',
                        'fecha' => $despacho->despachado_at->toIso8601String(),
                        'titulo' => 'Salida a mercado nacional',
                        'descripcion' => $despacho->destinatario,
                        'meta' => [
                            'Guía' => $despacho->guia,
                            'Cajas' => $partida->cajas,
                            'Responsable' => $despacho->usuario?->name,
                        ],
                    ];
                }
                if ($partida->devuelta_at !== null) {
                    $eventos[] = [
                        'tipo' => 'despacho_nacional',
                        'fecha' => $partida->devuelta_at->toIso8601String(),
                        'titulo' => 'Devuelta de mercado nacional',
                        'descripcion' => $partida->motivo_devolucion,
                        'meta' => [
                            'Folio nacional' => $partida->snapshot['folio_nacional'],
                            'Folio devuelto' => $partida->folioDevuelto?->numero_folio,
                            'Cajas' => $partida->cajas,
                            'Responsable' => $partida->devueltaPor?->name,
                        ],
                    ];
                }

                return $eventos;
            });
    }

    /** Cambios de atributos hechos por administración, con su motivo. */
    private function eventosCambiosAtributos(Folio $folio): array
    {
        $etiquetas = ['exportadora' => 'Cliente', 'marca' => 'Marca', 'variedad' => 'Variedad', 'calibre' => 'Calibre', 'envase' => 'Embalaje',
            'categoria' => 'Categoría', 'csg' => 'CSG', 'cantidad_cajas' => 'Cajas', 'tipo_bulto' => 'Tipo de bulto', 'condicion_termica' => 'Prefrío',
            'estado_operacional' => 'Estado'];

        return CambioAtributosPt::query()->where('folio_id', $folio->id)->with('usuario:id,name')->oldest('created_at')->get()
            ->map(fn (CambioAtributosPt $cambio): array => [
                'tipo' => 'cambio_atributos',
                'fecha' => $this->fecha($cambio->created_at),
                'titulo' => $cambio->tipo === CambioAtributosPt::CONDICION_TERMICA ? 'Administración cambió el estado de prefrío' : 'Administración cambió el producto',
                'descripcion' => $cambio->motivo,
                'meta' => [
                    ...collect($etiquetas)
                        ->filter(fn (string $etiqueta, string $campo): bool => ($cambio->antes[$campo] ?? null) !== ($cambio->despues[$campo] ?? null))
                        ->mapWithKeys(fn (string $etiqueta, string $campo): array => [$etiqueta => sprintf('%s → %s', $cambio->antes[$campo] ?? '—', $cambio->despues[$campo] ?? '—')])
                        ->all(),
                    ...array_filter(['Carga' => $cambio->carga_codigo, 'Administrador' => $cambio->usuario?->name]),
                ],
            ])->all();
    }

    /** @param Collection<int, ValidacionPallet> $validaciones */
    private function eventosValidacion(Collection $validaciones): array
    {
        return $validaciones->map(fn (ValidacionPallet $validacion): array => [
            'tipo' => 'validacion',
            'fecha' => $this->fecha(
                $validacion->recibido_servidor_at
                    ?? $validacion->generado_dispositivo_at
                    ?? $validacion->created_at,
            ),
            'titulo' => 'Validación',
            'descripcion' => sprintf(
                '%s · %d cajas · %s',
                mb_strtoupper($this->valor($validacion->tipo_bulto) ?? 'BULTO'),
                (int) $validacion->cantidad_cajas,
                mb_strtoupper($this->valor($validacion->resultado) ?? 'REGISTRADO'),
            ),
            'meta' => array_filter([
                'Operador' => $validacion->usuario?->name,
                'Línea' => $validacion->linea_proceso,
                'Turno' => $validacion->turno,
                'Dispositivo' => $validacion->dispositivo?->codigo,
            ], fn (mixed $valor): bool => $valor !== null && $valor !== ''),
        ])->all();
    }

    /** @param Collection<int, ProcesoPrefrioFolio> $asignaciones */
    private function eventosPrefrio(Collection $asignaciones): array
    {
        $eventos = collect();

        foreach ($asignaciones as $asignacion) {
            $proceso = $asignacion->proceso;
            $eventos->push([
                'tipo' => 'prefrio',
                'fecha' => $this->fecha($asignacion->cargado_at ?? $asignacion->created_at),
                'titulo' => 'Ingreso a prefrío',
                'descripcion' => $proceso?->codigo ?? 'Proceso de prefrío',
                'meta' => array_filter([
                    'Túnel' => $proceso?->tunel?->codigo,
                    'Set point' => $proceso?->setpoint !== null ? $proceso->setpoint.' °C' : null,
                    'Temperatura inicial' => $asignacion->temperatura_inicial !== null
                        ? $asignacion->temperatura_inicial.' °C'
                        : null,
                    'Operador' => $asignacion->cargadoPor?->nombre,
                ], fn (mixed $valor): bool => $valor !== null && $valor !== ''),
            ]);

            if ($resultadoAt = $asignacion->fechaResultado()) {
                $parcial = $asignacion->finalizado_parcial_at !== null;
                $aprobado = $asignacion->tieneAprobacion();
                $eventos->push([
                    'tipo' => 'prefrio_resultado',
                    'fecha' => $this->fecha($resultadoAt),
                    'titulo' => $parcial ? 'Finalización parcial de prefrío' : ($aprobado ? 'Prefrío aprobado' : 'Prefrío finalizado'),
                    'descripcion' => $parcial
                        ? ($asignacion->motivo_resultado ?? 'Decisión térmica por folio')
                        : ($aprobado ? 'Pendiente de prefrío → Disponible' : mb_strtoupper($this->valor($proceso->estado) ?? 'FINALIZADO')),
                    'meta' => array_filter([
                        'Proceso' => $proceso->codigo,
                        'Túnel' => $proceso->tunel?->codigo,
                        'Temperatura final' => $asignacion->temperatura_final !== null
                            ? $asignacion->temperatura_final.' °C'
                            : null,
                        'Resultado' => $this->valor($asignacion->estado),
                    ], fn (mixed $valor): bool => $valor !== null && $valor !== ''),
                ]);
            }

            if ($asignacion->retiroParcialConfirmado()) {
                $eventos->push([
                    'tipo' => 'prefrio_retiro',
                    'fecha' => $this->fecha($asignacion->retirado_at),
                    'titulo' => 'Retiro parcial confirmado',
                    'descripcion' => $proceso?->codigo ?? 'Proceso de prefrío',
                    'meta' => array_filter(['Operador' => $asignacion->retiradoPor?->name]),
                ]);
            }
        }

        return $eventos->all();
    }

    /** @param Collection<int, Movimiento> $movimientos */
    private function eventosMovimientos(Collection $movimientos): array
    {
        return $movimientos->map(function (Movimiento $movimiento): array {
            $origen = $this->ubicacion(
                $movimiento->camaraOrigen?->codigo,
                $movimiento->posicionOrigen?->etiqueta,
                'Sin ubicación',
            );
            $destino = $this->ubicacion(
                $movimiento->camaraDestino?->codigo,
                $movimiento->posicionDestino?->etiqueta,
                'Sin ubicación',
            );

            return [
                'tipo' => 'movimiento',
                'fecha' => $this->fecha($movimiento->recibido_servidor_at ?? $movimiento->created_at),
                'titulo' => 'Movimiento',
                'descripcion' => $origen.' → '.$destino,
                'meta' => array_filter([
                    'Tipo' => $this->valor($movimiento->tipo_movimiento),
                    'Operador' => $movimiento->usuario?->name,
                    'Tablet' => $movimiento->dispositivo?->nombre ?? $movimiento->dispositivo?->codigo,
                    'Motivo' => $movimiento->motivo,
                ], fn (mixed $valor): bool => $valor !== null && $valor !== ''),
            ];
        })->all();
    }

    /** @param Collection<int, Repaletizaje> $repaletizajes */
    private function eventosRepaletizaje(Collection $repaletizajes, Folio $folio): array
    {
        return $repaletizajes->map(function (Repaletizaje $repa) use ($folio): array {
            $detalle = $repa->detalles->firstWhere('folio_origen_id', $folio->id);
            $esResultado = $repa->folio_resultante_id === $folio->id
                || $repa->resultados->contains('folio_id', $folio->id);
            $numerosResultado = $repa->resultados->pluck('folio.numero_folio')->filter();
            if ($numerosResultado->isEmpty() && $repa->folioResultante) {
                $numerosResultado->push($repa->folioResultante->numero_folio);
            }
            $textoResultados = $numerosResultado->implode(' + ');

            if ($repa->estado === 'anulado') {
                return [
                    'tipo' => 'repaletizaje_anulado',
                    'fecha' => $this->fecha($repa->anulado_at ?? $repa->confirmado_at),
                    'titulo' => 'Repaletizaje anulado',
                    'descripcion' => sprintf(
                        '%s · operación revertida',
                        $repa->codigo,
                    ),
                    'meta' => array_filter([
                        'Resultado' => $textoResultados,
                        'Motivo' => $repa->motivo_anulacion,
                        'Anulado por' => $repa->anuladoPor?->name,
                    ], fn (mixed $valor): bool => $valor !== null && $valor !== ''),
                    'origenes' => $repa->detalles->map(fn ($origen): array => [
                        'folio' => $origen->folioOrigen?->numero_folio,
                        'aporte' => $origen->cajas_aportadas,
                        'antes' => $origen->cajas_antes,
                        'despues' => $origen->cajas_despues,
                    ])->values()->all(),
                ];
            }

            if ($esResultado && $detalle) {
                $titulo = 'Repaletizaje · folio conservado';
                $descripcion = sprintf(
                    '%d cajas → %d cajas · resultado %s',
                    $detalle->cajas_antes,
                    $repa->cantidad_resultante,
                    mb_strtoupper($repa->tipo_resultado),
                );
            } elseif ($esResultado) {
                $titulo = 'Creado por repaletizaje';
                $descripcion = sprintf(
                    '%s · %d cajas',
                    mb_strtoupper($repa->tipo_resultado),
                    $repa->cantidad_resultante,
                );
            } elseif ($detalle && $detalle->cajas_despues === 0) {
                $titulo = 'Agotado por repaletizaje';
                $descripcion = sprintf(
                    '%d cajas → 0 · aporta %d a %s',
                    $detalle->cajas_antes,
                    $detalle->cajas_aportadas,
                    $textoResultados ?: 'folio resultante',
                );
            } else {
                $titulo = 'Saldo repaletizado';
                $descripcion = sprintf(
                    '%d cajas → %d cajas · aporta %d a %s',
                    $detalle?->cajas_antes ?? 0,
                    $detalle?->cajas_despues ?? 0,
                    $detalle?->cajas_aportadas ?? 0,
                    $textoResultados ?: 'folio resultante',
                );
            }

            return [
                'tipo' => 'repaletizaje',
                'fecha' => $this->fecha($repa->confirmado_at ?? $repa->created_at),
                'titulo' => $titulo,
                'descripcion' => $descripcion,
                'meta' => array_filter([
                    'Repa' => $repa->codigo,
                    'Resultado' => $textoResultados,
                    'Cantidad resultado' => $repa->cantidad_resultante.' cajas',
                    'Operador' => $repa->usuario?->name,
                    'Mix' => ($repa->campos_mix ?? []) !== []
                        ? implode(', ', $repa->campos_mix)
                        : null,
                ], fn (mixed $valor): bool => $valor !== null && $valor !== ''),
                'origenes' => $repa->detalles->map(fn ($origen): array => [
                    'folio' => $origen->folioOrigen?->numero_folio,
                    'aporte' => $origen->cajas_aportadas,
                    'antes' => $origen->cajas_antes,
                    'despues' => $origen->cajas_despues,
                ])->values()->all(),
            ];
        })->all();
    }

    /** @return array<string, mixed> */
    private function resumenValidacion(ValidacionPallet $validacion): array
    {
        return [
            'fecha' => $this->fecha(
                $validacion->recibido_servidor_at
                    ?? $validacion->generado_dispositivo_at
                    ?? $validacion->created_at,
            ),
            'tipo_bulto' => $this->valor($validacion->tipo_bulto),
            'cantidad_cajas' => (int) $validacion->cantidad_cajas,
            'resultado' => $this->valor($validacion->resultado),
            'linea' => $validacion->linea_proceso,
            'turno' => $validacion->turno,
            'operador' => $validacion->usuario?->name,
        ];
    }

    /** @return array<string, string|null>|null */
    private function eliminacion(Folio $folio): ?array
    {
        $datos = $folio->datos_externos['eliminacion_manual'] ?? null;
        if (! is_array($datos)) {
            return null;
        }

        return [
            'numero_folio' => $datos['numero_folio'] ?? null,
            'motivo' => $datos['motivo'] ?? null,
            'eliminado_at' => isset($datos['eliminado_at']) ? $this->fecha(CarbonImmutable::parse($datos['eliminado_at'])) : null,
            'eliminado_por' => isset($datos['eliminado_por_user_id'])
                ? User::query()->whereKey($datos['eliminado_por_user_id'])->value('name')
                : null,
        ];
    }

    /**
     * Solo administración ve la acción; se ofrece mientras el folio siga siendo uno
     * creado a mano en cámara, sin validación ni otra operación.
     *
     * @return array{disponible: bool, motivo_no_disponible: string|null}|null
     */
    private function eliminarFolioManual(Folio $folio): ?array
    {
        if ($folio->origen_sistema !== 'manual'
            || isset($folio->datos_externos['eliminacion_manual'])
            || ! Gate::allows('eliminar-folios-manuales')) {
            return null;
        }
        $motivo = app(ServicioEliminacionFolioManual::class)->motivoNoEliminable($folio);

        return ['disponible' => $motivo === null, 'motivo_no_disponible' => $motivo];
    }

    private function ubicacion(?string $camara, ?string $posicion, string $fallback): string
    {
        if (! $camara && ! $posicion) {
            return $fallback;
        }

        return collect([$camara, $posicion])->filter()->implode(' · ');
    }

    private function fecha(mixed $fecha): ?string
    {
        return $fecha?->toIso8601String();
    }

    private function valor(mixed $valor): mixed
    {
        return $valor instanceof BackedEnum ? $valor->value : $valor;
    }
}

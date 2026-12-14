<?php

namespace App\Services\Existencias;

use App\Enums\CondicionTermicaFolio;
use App\Enums\DominioTransicionOperacional;
use App\Enums\EstadoCustodiaTemporal;
use App\Enums\EstadoOperacionalFolio;
use App\Enums\HabilitacionAlmacenamientoFolio;
use App\Enums\TipoBulto;
use App\Exceptions\ConflictoOperacion;
use App\Models\Camara;
use App\Models\ClienteValidacion;
use App\Models\CustodiaTemporalManiobra;
use App\Models\Folio;
use App\Models\LecturaStockOrigen;
use App\Models\PalletStockOrigen;
use App\Models\PartidaNacionalPt;
use App\Models\Temporada;
use App\Models\User;
use App\Services\Cargas\ServicioUbicacionesDespachadas;
use App\Services\InspeccionSag\ServicioExistenciasSag;
use App\Services\InspeccionSag\ServicioRetencionesLoteSag;
use App\Services\Integraciones\ServicioCatalogoStockOrigen;
use App\Services\Transiciones\ComandoTransicionOperacional;
use App\Services\Transiciones\MotorTransicionesOperacionales;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class ConsolidacionPt
{
    private const ESTADOS = ['pendiente_prefrio', 'pendiente_ubicacion', 'disponible', 'bloqueado'];

    public function __construct(
        private readonly CortePlantaPt $corte,
        private readonly ServicioCatalogoStockOrigen $catalogo,
        private readonly ComparadorStockPt $comparador,
        private readonly ServicioRetencionesLoteSag $retenciones,
        private readonly MotorTransicionesOperacionales $motor,
    ) {}

    public function comparar(array $datos, User $usuario): array
    {
        [$lectura, $temporada, $consulta, $cabecera] = $this->corte->abrir($datos, false);
        $cliente = $this->catalogo->cliente($datos['cliente']);
        $locales = $this->locales($temporada)->whereIn('exportadora', [$datos['cliente'], $cliente?->nombre ?? $datos['cliente']]);
        $sinAntecedente = (clone $locales)->whereNotIn('numero_folio', (clone $consulta)->select('numero_pallet'))
            ->with(['ubicacionActual.camara:id,codigo', 'ubicacionActual.posicion:id,etiqueta'])
            ->orderBy('numero_folio')->lazy(300)->map(fn (Folio $f) => [
                'numero' => $f->numero_folio, 'tipo' => $f->tipo_bulto->value, 'estado' => $f->estado_operacional->value,
                'cajas' => $f->datos_externos['cantidad_cajas'] ?? null, 'cliente' => $f->exportadora,
                'ubicacion' => trim($f->ubicacionActual?->camara?->codigo.' '.$f->ubicacionActual?->posicion?->etiqueta),
            ])->all();
        $consulta->where(fn ($q) => $q->where('presente', true)->orWhereIn('numero_pallet', $locales->select('numero_folio')));
        $filas = [];
        // No limitar el universo a los pendientes de Validación ni cargar las genealogías de toda la planta.
        foreach ($consulta->orderBy('numero_pallet')->lazy(300)->chunk(300) as $grupo) {
            foreach ($this->revisar($grupo->all(), $lectura, $temporada, $cliente, $datos + $cabecera, $usuario, false) as $plan) {
                $filas[] = $plan['fila'];
            }
        }

        return $cabecera + ['cliente' => $datos['cliente'], 'temporadas_origen' => [$datos['temporada_origen']],
            'temporada_origen' => $datos['temporada_origen'], 'excluidos' => count($sinAntecedente),
            'sin_antecedente' => $sinAntecedente, 'filas' => $filas];
    }

    public function aplicar(array $datos, User $usuario): void
    {
        Gate::forUser($usuario)->authorize('consolidar-existencia-pt');
        // El mismo mutex de las lecturas globales e individuales cubre la comprobación y el commit.
        $lock = Cache::lock('lectura-stock-origen', 300);
        if (! $lock->get()) {
            throw new ConflictoOperacion('Hay una lectura de planta en curso. Espera a que termine y revisa el nuevo corte.');
        }
        try {
            $this->motor->ejecutar(new ComandoTransicionOperacional(
                dominio: DominioTransicionOperacional::Administracion,
                tipo: 'pallet.consolidar_existencia_pt',
                usuario: $usuario,
                payload: $datos,
                operacionId: $datos['operacion_id'],
            ), function () use ($datos, $usuario): void {
                // El motor verifica el UUID, el usuario y el hash también en reintentos.
                if (DB::table('consolidaciones_pt')->where('operacion_id', $datos['operacion_id'])->lockForUpdate()->first(['id'])) {
                    return;
                }
                [$lectura, $temporada, $consulta, $cabecera] = $this->corte->abrir($datos, true);
                $cliente = $this->catalogo->cliente($datos['cliente']);
                $firmas = array_column($datos['seleccion'], 'firma', 'numero');
                $pallets = $consulta->whereIn('numero_pallet', array_column($datos['seleccion'], 'numero'))->orderBy('id')->lockForUpdate()->get();
                $planes = $this->revisar($pallets->all(), $lectura, $temporada, $cliente, $datos + $cabecera, $usuario, true);
                foreach ($planes as $plan) {
                    $fila = $plan['fila'];
                    if (! $fila['firma'] || ! hash_equals($fila['firma'], $firmas[$fila['numero']] ?? '')) {
                        throw new ConflictoOperacion("Cambió el folio {$fila['numero']} o está bloqueado. Revisa el cruce completo.");
                    }
                    if ($fila['accion'] === 'retirar' && ! ($datos['salida_verificada'] ?? false)) {
                        throw new ConflictoOperacion('Debes confirmar la salida física de cada folio antes de retirarlo.');
                    }
                    unset($firmas[$fila['numero']]);
                }
                if ($firmas) {
                    throw new ConflictoOperacion('Hay folios fuera del alcance o de la lectura seleccionada.');
                }
                $this->registrar($planes, $lectura, $temporada, $datos, $usuario);
            });
        } finally {
            $lock->release();
        }
    }

    private function locales(Temporada $temporada): Builder
    {
        return Folio::query()->where('temporada_id', $temporada->id)->where('activo', true)
            ->whereIn('estado_operacional', self::ESTADOS)->whereIn('tipo_bulto', ['pallet', 'saldo'])->whereDoesntHave('material');
    }

    /** La previsualización y la escritura comparten reglas. Solo se firman cambios determinados por el servidor. */
    private function revisar(
        array $pallets,
        LecturaStockOrigen $lectura,
        Temporada $temporada,
        ?ClienteValidacion $cliente,
        array $datos,
        User $usuario,
        bool $bloquear,
    ): array {
        $numeros = array_map(fn ($p) => $p->numero_pallet, $pallets);
        $folios = Folio::query()->whereIn('numero_folio', $numeros)
            ->when($bloquear, fn ($q) => $q->lockForUpdate())
            ->with(['ubicacionActual.camara:id,codigo', 'ubicacionActual.posicion:id,etiqueta', 'asignacionCargaActual.carga:id,codigo'])
            ->withExists([
                'material', 'reservaCargaActual', 'reingresoPendiente', 'retencionOperacionalActiva',
                'procesosPrefrio as en_tunel' => fn ($q) => $q->enTunelOperativo(),
                'asignacionesCarga as carga_abierta' => fn ($q) => $q->whereIn('estado', ['pendiente', 'con_incidencia', 'en_anden', 'cargado']),
                'movimientos as movimiento_posterior' => fn ($q) => $q->where('created_at', '>', $lectura->iniciada_at),
                'tareasMovimiento as con_tareas' => fn ($q) => $q->whereNotIn('estado', ['completada', 'cancelada']),
                'inspeccionesSag as en_inspeccion' => fn ($q) => $q->whereHas('lote', fn ($l) => $l->whereNotIn('estado', ['finalizado', 'cancelado'])),
            ])->orderBy('id')->get();
        $ids = $folios->modelKeys();
        $retenidos = $this->retenciones->paraFolios($ids, $bloquear);
        $custodias = CustodiaTemporalManiobra::whereIn('folio_id', $ids)->where('estado', EstadoCustodiaTemporal::Activa)
            ->when($bloquear, fn ($q) => $q->lockForUpdate())->pluck('folio_id')->flip();
        $nacionales = PartidaNacionalPt::pendientes()->where(fn ($q) => $q->whereIn('folio_id', $ids)->orWhereIn('folio_origen_id', $ids))
            ->when($bloquear, fn ($q) => $q->lockForUpdate())->get(['folio_id', 'folio_origen_id']);
        $comprometidos = $nacionales->pluck('folio_id')->merge($nacionales->pluck('folio_origen_id'))->filter()->flip();
        $porNumero = $folios->groupBy(fn ($f) => mb_strtoupper(trim($f->numero_folio)));
        $pendientes = DB::table('consolidaciones_pt')->where('temporada_id', $temporada->id)
            ->where('accion', 'pendiente_validacion')->where('configuracion_hash', $lectura->configuracion_hash)
            ->whereIn('numero', $numeros)->orderBy('id')->get(['numero', 'huella_origen', 'created_at'])->keyBy('numero');
        $planes = [];
        foreach ($pallets as $p) {
            if ($p->empresa !== $datos['cliente'] || $p->temporada_origen !== $datos['temporada_origen'] || ($p->bodega_origen ?? $p->bodega) !== $datos['bodega']) {
                throw new ConflictoOperacion('Hay códigos de origen ambiguos en este alcance. Revisa el mapeo de planta.');
            }
            $numero = $p->numero_pallet;
            $grupo = $porNumero->get($numero, collect());
            $f = $grupo->first();
            $activo = $f && $f->temporada_id === $temporada->id && $f->activo
                && in_array($f->estado_operacional->value, self::ESTADOS, true)
                && in_array($f->tipo_bulto, [TipoBulto::Pallet, TipoBulto::Saldo], true) && ! $f->material_exists;
            $mismoCliente = ! $f || (in_array(mb_strtoupper(trim((string) $f->exportadora)),
                [mb_strtoupper($p->empresa), mb_strtoupper($cliente?->nombre ?? $p->empresa)], true)
                && (! $f->cliente_comercial_id || $f->cliente_comercial_id === $cliente?->cliente_id));
            $activo = $activo && $mismoCliente && $grupo->count() === 1;
            if (! $p->presente && ! $activo) {
                continue;
            }
            $observaciones = [];
            $accion = null;
            $composicion = null;
            $bloqueo = match (true) {
                $grupo->count() > 1 => 'Número con varios registros locales',
                $mismoCliente === false => 'El número pertenece a otro cliente en FoliOS',
                $cliente && ! $cliente->activo => 'Cliente inactivo',
                $p->fecha_embalaje && ! $temporada->incluyeFecha($p->fecha_embalaje->toDateString()) => 'Embalado fuera de la temporada activa',
                $datos['varios_ciclos'] && ! $p->fecha_embalaje => 'Hay más de una temporada y falta la fecha de embalaje',
                $datos['sin_presentes'] => 'Sin stock de referencia para el cliente en este corte. Solo revisión',
                $datos['parcial'] => 'Los filtros de origen pueden omitir líneas de un pallet. Solo revisión',
                $p->cajas < 1 => 'Planta informa cero cajas',
                $f && ! $activo => 'Existe un registro histórico o de otro dominio. Revisar reingreso o repaletizaje',
                $f && ($f->updated_at?->gt($lectura->iniciada_at) || $f->fecha_ingreso?->gt($lectura->iniciada_at)
                    || $f->ubicacionActual?->updated_at?->gt($lectura->iniciada_at) || $f->movimiento_posterior) => 'Folio modificado después del corte. Vuelve a leer planta',
                $f && ($f->estado_operacional === EstadoOperacionalFolio::Bloqueado
                    || $f->condicion_termica === CondicionTermicaFolio::Retenido
                    || $f->habilitacion_almacenamiento === HabilitacionAlmacenamientoFolio::Retenido
                    || $f->retencion_operacional_activa_exists || isset($retenidos[$f->id])) => 'Retención o bloqueo vigente',
                $f && ($f->reserva_carga_actual_exists || $f->carga_abierta || $f->asignacionCargaActual || $f->reingreso_pendiente_exists
                    || $comprometidos->has($f->id)) => 'Compromiso de carga, reingreso o mercado nacional',
                $f && ($f->en_tunel || in_array($f->condicion_termica, [CondicionTermicaFolio::EnProceso, CondicionTermicaFolio::RequiereReproceso], true)
                    || $f->en_inspeccion || $f->con_tareas || $custodias->has($f->id)) => 'Prefrío, inspección SAG o labor en curso',
                default => null,
            };
            if (! $activo) {
                $estado = $f ? 'revisar' : 'solo_planta';
                $previo = $pendientes->get($numero);
                if ($previo && $previo->huella_origen === $p->huella && $p->modificado_origen_at?->lte($previo->created_at)) {
                    $observaciones[] = 'Ya enviado a validación física';
                } elseif (! $bloqueo) {
                    $accion = 'pendiente_validacion';
                }
            } else {
                $comparacion = $this->comparador->comparar($f, $p, $cliente);
                if (! $p->presente) {
                    $estado = 'solo_folios';
                    $observaciones[] = 'Ausente en planta. La causa no está informada';
                    if (! $bloqueo && $p->ausente_desde && $p->ultima_lectura_at?->gte($f->fecha_ingreso)
                        && $comparacion['seguro'] && ! $comparacion['diferencias']) {
                        $accion = 'retirar';
                    } else {
                        $observaciones[] = 'Revisar identidad y último saldo antes del retiro';
                    }
                } else {
                    $observaciones = [...$comparacion['diferencias'], ...$comparacion['revisar']];
                    $estado = $comparacion['diferencias'] ? 'diferencia' : ($observaciones || $bloqueo ? 'revisar' : 'coincide');
                    if (! $bloqueo && $comparacion['seguro'] && $comparacion['diferencias']) {
                        $accion = 'ajustar_cajas';
                        $composicion = $comparacion['composicion'];
                    }
                }
            }
            if ($bloqueo) {
                $observaciones[] = $bloqueo;
            }
            $ubicacion = $activo ? $f->ubicacionActual : null;
            $fila = [
                'numero' => $numero, 'estado' => $estado, 'en_folios' => $activo, 'en_planta' => $p->presente,
                'cliente' => $activo ? $f->exportadora : null, 'cliente_planta' => $cliente?->nombre ?? $p->empresa,
                'local' => $activo && isset($f->datos_externos['cantidad_cajas']) ? (int) $f->datos_externos['cantidad_cajas'] : null,
                'planta' => $p->presente ? $p->cajas : null, 'tipo_local' => $activo ? $f->tipo_bulto->value : null,
                'tipo_planta' => $p->presente ? $p->tipo_bulto : null, 'estado_local' => $f?->estado_operacional->value,
                'ubicacion' => $ubicacion ? trim($ubicacion->camara?->codigo.' '.$ubicacion->posicion?->etiqueta) : null,
                'carga' => $activo ? $f->asignacionCargaActual?->carga?->codigo : null, 'observaciones' => $observaciones, 'accion' => $accion,
            ];
            $fila['firma'] = $accion ? hash_hmac('sha256', json_encode([
                $usuario->id, $lectura->id, $temporada->id, $p->getAttributes(), $f?->getAttributes(),
                $ubicacion?->getAttributes(), $fila, $composicion,
            ], JSON_THROW_ON_ERROR), config('app.key')) : null;
            $planes[] = ['fila' => $fila, 'folio' => $f, 'pallet' => $p, 'composicion' => $composicion];
        }

        return $planes;
    }

    private function registrar(
        array $planes,
        LecturaStockOrigen $lectura,
        Temporada $temporada,
        array $datos,
        User $usuario,
    ): void {
        $retiros = $cambios = $camaras = [];
        foreach ($planes as $plan) {
            $fila = $plan['fila'];
            $folio = $plan['folio'];
            $pallet = $plan['pallet'];
            $antes = $folio?->getAttributes();
            $ubicacion = $folio?->ubicacionActual;
            if ($fila['accion'] === 'retirar') {
                $folio->update(['activo' => false, 'estado_operacional' => EstadoOperacionalFolio::RetiradoDefinitivo]);
                $retiros[] = $folio->id;
            } elseif ($fila['accion'] === 'ajustar_cajas') {
                $folio->update(['tipo_bulto' => TipoBulto::from($pallet->tipo_bulto),
                    'datos_externos' => [...$folio->datos_externos, 'cantidad_cajas' => $pallet->cajas, 'composicion' => $plan['composicion']]]);
                if ($ubicacion) {
                    $camaras[] = $ubicacion->camara_id;
                }
            }
            if ($folio) {
                $cambios[] = $folio->id;
            }
            DB::table('consolidaciones_pt')->insert([
                'operacion_id' => $datos['operacion_id'], 'temporada_id' => $temporada->id, 'user_id' => $usuario->id,
                'folio_id' => $folio?->id, 'numero' => $fila['numero'], 'accion' => $fila['accion'], 'motivo' => $datos['motivo'],
                'cliente' => $datos['cliente'], 'bodega' => $datos['bodega'], 'temporada_origen' => $datos['temporada_origen'],
                'lectura_id' => $lectura->id, 'leida_at' => $lectura->terminada_at, 'configuracion_hash' => $lectura->configuracion_hash,
                'huella_origen' => $pallet->huella, 'antes' => $fila['local'] ?? 0, 'planta' => $fila['planta'],
                'despues' => $fila['accion'] === 'ajustar_cajas' ? $pallet->cajas : 0,
                'respaldo' => json_encode(['salida_verificada' => $datos['salida_verificada'] ?? false, 'antes' => $antes, 'despues' => $folio?->getAttributes(), 'ubicacion_antes' => $ubicacion?->getAttributes(),
                    'origen' => $pallet->toArray(), 'revision' => $fila], JSON_THROW_ON_ERROR), 'created_at' => now(),
            ]);
        }
        if ($retiros) {
            app(ServicioUbicacionesDespachadas::class)->liberarEnCierre($retiros);
        }
        if ($camaras) {
            Camara::whereIn('id', $camaras)->increment('version_plano');
        }
        if ($cambios) {
            app(ServicioExistenciasSag::class)->sincronizar($cambios, 'consolidacion_pt', $datos['operacion_id']);
        }
    }
}

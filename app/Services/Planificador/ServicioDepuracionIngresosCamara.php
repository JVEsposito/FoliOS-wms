<?php

namespace App\Services\Planificador;

use App\Enums\AccionResolucionDiscrepancia;
use App\Enums\EstadoDiscrepanciaManiobra;
use App\Enums\EstadoManiobraOperacional;
use App\Enums\EstadoOperacionalFolio;
use App\Enums\EstadoTareaMovimiento;
use App\Enums\TipoBulto;
use App\Enums\TipoMovimiento;
use App\Enums\TipoPasoManiobra;
use App\Enums\TipoPlanOperacional;
use App\Models\CustodiaTemporalManiobra;
use App\Models\DiscrepanciaManiobra;
use App\Models\Folio;
use App\Models\TareaMovimiento;
use App\Models\Temporada;
use App\Models\User;
use App\Services\Estiba\ServicioManiobrasOperacionales;
use App\Services\Estiba\ServicioPlanesOperacionales;
use App\Services\Estiba\ServicioReservasTareasMovimiento;
use App\Services\Validacion\ServicioPrioridadBufferRepaletizaje;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Suelta las tareas de cámara que ya no corresponden a la operación:
 *
 * - el folio es saldo o ya no está activo (consumido en una repa, despachado): el planificador nunca pide
 *   estibar saldos, sin importar cómo nació la tarea (generación, repa posterior o restauración);
 * - el folio ya está ubicado en una posición de cámara (por ejemplo, el camarero lo estibó por su cuenta):
 *   la salida se da por cumplida y no se vuelve a pedir. Si quedó fuera de afinidad, lo corrige el
 *   reordenamiento, nunca otra salida de túnel.
 *
 * - un resultado de REPA que ya salió de REPA: el camarero lo ubicó directamente (o lo movió desde la posición
 *   donde lo dejó la repa). El retiro se da por cumplido, no se vuelve a pedir moverlo, el objetivo REPA se cierra
 *   cuando ya no le quedan pallets por retirar y la prioridad del buffer REPA se recalcula con lo que de verdad falta.
 * - el pallet de un reordenamiento cambió de posición: el movimiento debe recalcularse desde su origen vigente.
 *
 * Un paso «en movimiento» de un pallet que ya está ubicado nunca podrá completarse, así que también se cierra.
 * Una maniobra con custodia temporal activa se respeta. Si la maniobra estaba pausada por una discrepancia,
 * la discrepancia queda resuelta como cancelación con el mismo motivo.
 */
class ServicioDepuracionIngresosCamara
{
    private const ESTADOS_SIN_INICIAR = [EstadoTareaMovimiento::Bloqueada, EstadoTareaMovimiento::Pendiente, EstadoTareaMovimiento::Asumida];

    private const ESTADOS_ACTIVOS = [...self::ESTADOS_SIN_INICIAR, EstadoTareaMovimiento::EnProceso];

    /** Registra una recepción resuelta por la operación física fuera de la tarea guiada. */
    public const CUMPLIDA_FUERA_PLANIFICADOR = 'cumplida_fuera_planificador';

    public function __construct(private readonly ServicioPlanesOperacionales $planes) {}

    /** Depura los ingresos del folio indicado. Devuelve cuántas tareas soltó. */
    public function depurarFolio(string $folioId, ?User $usuario = null): int
    {
        return $this->depurar($this->candidatas()->where('folio_id', $folioId)->get(), $usuario);
    }

    /** Barrido periódico de la temporada. Devuelve cuántas tareas soltó. */
    public function depurarTemporada(Temporada $temporada, int $limite = 200): int
    {
        return $this->depurar($this->candidatas()
            ->whereHas('planOperacional', fn (Builder $plan) => $plan->where('temporada_id', $temporada->id))
            ->orderBy('created_at')->limit(max(1, $limite))->get(), null);
    }

    /** @return Builder<TareaMovimiento> */
    private function candidatas(): Builder
    {
        return TareaMovimiento::query()->whereIn('estado', ElegibilidadFolioPlanificador::TAREAS_VIVAS)
            ->where(fn ($q) => $q->whereHas('folio', ElegibilidadFolioPlanificador::noOperables(...))
                ->orWhere(ElegibilidadFolioPlanificador::pasosConUbicacionSuperada(...))
                ->orWhere(fn ($ingreso) => $ingreso
                    ->where('tipo_movimiento', TipoMovimiento::UbicacionInicial->value)
                    ->where(fn ($paso) => $paso->whereNull('tipo_paso_maniobra')->orWhere('tipo_paso_maniobra', TipoPasoManiobra::MovimientoPermanente->value))
                    ->whereHas('planOperacional', fn ($plan) => $plan->whereIn('tipo', ElegibilidadFolioPlanificador::PLANES_INGRESO))
                    ->whereHas('folio', fn ($folio) => $folio->where('tipo_bulto', '!=', TipoBulto::Pallet->value)))
                ->orWhere(fn ($repa) => $repa
                    ->where(fn ($paso) => $paso->whereNull('tipo_paso_maniobra')->orWhere('tipo_paso_maniobra', TipoPasoManiobra::MovimientoPermanente->value))
                    ->whereHas('planOperacional', fn ($plan) => $plan->where('tipo', TipoPlanOperacional::RecepcionRepaletizaje->value))
                    // Ubicado en una posición distinta de la que tenía al nacer el retiro: ya salió de REPA.
                    ->whereHas('folio.ubicacionActual', fn ($ubicacion) => $ubicacion->whereNotNull('ubicaciones_actuales.posicion_id')
                        ->where(fn ($q) => $q->whereNull('tareas_movimiento.posicion_origen_id')
                            ->orWhereColumn('ubicaciones_actuales.posicion_id', '!=', 'tareas_movimiento.posicion_origen_id')))));
    }

    /** @param iterable<TareaMovimiento> $tareas */
    private function depurar(iterable $tareas, ?User $usuario): int
    {
        $soltadas = 0;
        $temporadas = [];
        $temporadasRepa = [];
        foreach ($tareas as $tarea) {
            try {
                $resultado = DB::transaction(function () use ($tarea, $usuario): ?TareaMovimiento {
                    // La comprobación original puede ser anterior a un retorno de carga. Releer después del mutex.
                    $ids = TareaMovimiento::where('maniobra_operacional_id', $tarea->maniobra_operacional_id)
                        ->when($tarea->maniobra_operacional_id === null, fn ($q) => $q->whereKey($tarea->id))
                        ->pluck('folio_id')->push($tarea->folio_id)->unique()->sort()->values();
                    $folios = Folio::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
                    $actual = TareaMovimiento::lockForUpdate()->find($tarea->id);
                    if (! $actual || $actual->estado->esFinal()) {
                        return null;
                    }
                    $actual->setRelation('folio', $folios[$actual->folio_id]);
                    $motivo = $this->motivoObsolescencia($actual);
                    $responsable = $usuario ?? $actual->planOperacional?->creadoPor;
                    if ($motivo === null || ! $responsable) {
                        return null;
                    }
                    $recepcionCumplida = $this->recepcionCumplida($actual);
                    if ($actual->maniobra_operacional_id) {
                        return $this->marcarRecepcionCumplida($this->cancelarManiobra($actual, $responsable, $motivo), $recepcionCumplida);
                    }
                    if (! ElegibilidadFolioPlanificador::operable($actual->folio) || $actual->estado === EstadoTareaMovimiento::EnProceso) {
                        // Los registros anteriores a maniobras también pueden conservar un paso en proceso.
                        if (CustodiaTemporalManiobra::where('folio_id', $actual->folio_id)->where('estado', 'activa')->lockForUpdate()->exists()) {
                            return null;
                        }
                        $actual->update(['estado' => EstadoTareaMovimiento::Cancelada, 'cancelada_at' => now(),
                            'cancelada_por_user_id' => $responsable->id, 'motivo_cancelacion' => Str::limit($motivo, 255, ''), 'version' => $actual->version + 1]);
                        app(ServicioReservasTareasMovimiento::class)->liberarPasoObsoleto($actual, $motivo);

                        return $this->marcarRecepcionCumplida($actual, $recepcionCumplida);
                    }

                    return $this->marcarRecepcionCumplida(
                        $this->planes->cancelarPorReplanificacion($actual, $responsable, $motivo),
                        $recepcionCumplida,
                    );
                }, attempts: 3);
                if ($resultado?->estado === EstadoTareaMovimiento::Cancelada) {
                    $soltadas++;
                    $temporadas[$resultado->planOperacional->temporada_id] = true;
                    if ($resultado->planOperacional->tipo === TipoPlanOperacional::RecepcionRepaletizaje) {
                        $temporadasRepa[$resultado->planOperacional->temporada_id] = true;
                    }
                }
            } catch (Throwable $error) {
                // Un conflicto de un pallet no frena el barrido del resto.
                report($error);
            }
        }
        // Lo que queda en REPA define su prioridad: ya no cuentan los pallets que salieron.
        foreach (array_keys($temporadasRepa) as $temporadaId) {
            try {
                app(ServicioPrioridadBufferRepaletizaje::class)->recalcular($temporadaId);
            } catch (Throwable $error) {
                report($error);
            }
        }
        // El arbitraje vigente aún muestra esas maniobras: pedir un ciclo nuevo.
        foreach (array_keys($temporadas) as $temporadaId) {
            app(ServicioEstadoArbitrajePlanificador::class)->solicitar($temporadaId, 'depuracion_ingresos_camara');
        }

        return $soltadas;
    }

    private function cancelarManiobra(TareaMovimiento $tarea, User $responsable, string $motivo): ?TareaMovimiento
    {
        return DB::transaction(function () use ($tarea, $responsable, $motivo): ?TareaMovimiento {
            $maniobra = $tarea->maniobraOperacional()->firstOrFail();
            $cancelada = app(ServicioManiobrasOperacionales::class)->cancelarReversible($maniobra, $responsable, $motivo,
                function (TareaMovimiento $paso): bool {
                    $paso->setRelation('folio', Folio::lockForUpdate()->findOrFail($paso->folio_id));

                    return $this->motivoObsolescencia($paso) !== null;
                });
            if (! $cancelada) {
                $this->registrarDiscrepanciaConCustodia($tarea, $motivo);

                return null;
            }
            DiscrepanciaManiobra::query()->where('maniobra_operacional_id', $maniobra->id)
                ->where('estado', EstadoDiscrepanciaManiobra::Abierta->value)->lockForUpdate()->get()
                ->each(fn (DiscrepanciaManiobra $discrepancia) => $discrepancia->update([
                    'estado' => EstadoDiscrepanciaManiobra::Resuelta, 'accion_resolucion' => AccionResolucionDiscrepancia::CancelarManiobra,
                    'resuelta_por_user_id' => $responsable->id, 'resuelta_at' => now(),
                    'resolucion' => Str::limit('Resuelta automáticamente: '.$motivo, 1000, ''),
                ]));

            return $tarea->refresh();
        }, attempts: 3);
    }

    /** La custodia se conserva y queda un caso concreto para ejecutar el retorno seguro existente. */
    private function registrarDiscrepanciaConCustodia(TareaMovimiento $tarea, string $motivo): void
    {
        if (ElegibilidadFolioPlanificador::operable($tarea->folio)) {
            return;
        }
        $maniobra = $tarea->maniobraOperacional()->lockForUpdate()->firstOrFail();
        $custodia = $maniobra->custodiasTemporales()->where('estado', 'activa')->lockForUpdate()->first();
        if (! $custodia || $maniobra->discrepancias()->where('estado', EstadoDiscrepanciaManiobra::Abierta)->lockForUpdate()->exists()) {
            return;
        }
        DiscrepanciaManiobra::create([
            'maniobra_operacional_id' => $maniobra->id, 'tarea_movimiento_id' => $tarea->id, 'folio_id' => $tarea->folio_id,
            'tipo' => 'folio_fuera_operacion', 'detalle' => 'Detección automática del planificador: '.$motivo.' Se conservan las custodias y sus responsables. Supervisión debe comprobar y resolver el retorno seguro.',
            'estado' => EstadoDiscrepanciaManiobra::Abierta, 'reportada_por_user_id' => $custodia->user_id,
            'dispositivo_id' => $custodia->dispositivo_id, 'reportada_at' => now(),
        ]);
        $maniobra->update(['estado' => EstadoManiobraOperacional::PausadaDiscrepancia, 'pausada_at' => now(),
            'contexto' => [...($maniobra->contexto ?? []), 'bloqueo_automatico_folio_no_operable' => $tarea->folio_id],
            'version' => $maniobra->version + 1]);
        if ($tarea->estado !== EstadoTareaMovimiento::EnProceso) {
            $tarea->update(['estado' => EstadoTareaMovimiento::Bloqueada, 'version' => $tarea->version + 1]);
        }
    }

    /**
     * Motivo por el que un ingreso a cámara activo ya no corresponde, o null si sigue vigente. Lo usan el barrido y
     * supervisión al resolver una discrepancia (para permitir cancelar y no reanudar un paso que entraría en bucle).
     */
    public function motivoObsolescencia(TareaMovimiento $tarea): ?string
    {
        $tarea->loadMissing(['planOperacional', 'folio.ubicacionActual.camara', 'folio.ubicacionActual.posicion']);
        $folio = $tarea->folio;
        if ($folio && (! array_key_exists('activo', $folio->getAttributes()) || ! array_key_exists('estado_operacional', $folio->getAttributes()))) {
            $folio = $folio->fresh(['ubicacionActual.camara', 'ubicacionActual.posicion']);
            $tarea->setRelation('folio', $folio);
        }
        if ($folio instanceof Folio && in_array($tarea->estado, self::ESTADOS_ACTIVOS, true)
            && ! ElegibilidadFolioPlanificador::operable($folio)) {
            return ElegibilidadFolioPlanificador::motivo($folio);
        }
        if ($folio instanceof Folio && $this->retiroRepaCumplido($tarea)) {
            $ubicacion = $folio->ubicacionActual;
            $lugar = trim(($ubicacion->camara?->nombre ?? 'cámara').' · '.($ubicacion->posicion?->etiqueta ?? ''), ' ·');

            return "{$folio->numero_folio} ya está ubicado en {$lugar}: el retiro de REPA se da por cumplido.";
        }
        if ($folio instanceof Folio && $folio->ubicacionActual?->posicion_id !== null
            && $this->ubicacionSuperada($tarea)) {
            $ubicacion = $folio->ubicacionActual;
            $lugar = trim(($ubicacion->camara?->nombre ?? 'cámara').' · '.($ubicacion->posicion?->etiqueta ?? ''), ' ·');
            if (in_array($tarea->planOperacional?->tipo, ElegibilidadFolioPlanificador::PLANES_REORDENAMIENTO, true)) {
                return "{$folio->numero_folio} ya se movió a {$lugar}: el origen de este reordenamiento cambió.";
            }
            if ($folio->tipo_bulto === TipoBulto::Pallet) {
                return "{$folio->numero_folio} ya está ubicado en {$lugar}: la salida se da por cumplida.";
            }
        }
        if (! $folio instanceof Folio
            || $tarea->tipo_movimiento !== TipoMovimiento::UbicacionInicial
            || ! in_array($tarea->estado, self::ESTADOS_ACTIVOS, true)
            || ! in_array($tarea->tipo_paso_maniobra, [null, TipoPasoManiobra::MovimientoPermanente], true)
            || ! in_array($tarea->planOperacional?->tipo, ElegibilidadFolioPlanificador::PLANES_INGRESO, true)) {
            return null;
        }
        if ($folio->tipo_bulto !== TipoBulto::Pallet) {
            return "{$folio->numero_folio} es saldo: el planificador no pide estibar saldos.";
        }

        return null;
    }

    private function ubicacionSuperada(TareaMovimiento $tarea): bool
    {
        return TareaMovimiento::whereKey($tarea->id)
            ->tap(ElegibilidadFolioPlanificador::pasosConUbicacionSuperada(...))->exists();
    }

    /**
     * El retiro de un resultado de REPA está cumplido si el pallet ya quedó en una posición de cámara distinta de la que
     * tenía al nacer el retiro (por ejemplo, el camarero lo ubicó directamente) y ninguna otra labor activa lo saca de ahí.
     */
    public function retiroRepaCumplido(TareaMovimiento $tarea): bool
    {
        $tarea->loadMissing(['planOperacional', 'folio.ubicacionActual']);
        $folio = $tarea->folio;
        $ubicacion = $folio?->ubicacionActual;
        if ($tarea->planOperacional?->tipo !== TipoPlanOperacional::RecepcionRepaletizaje
            || ! in_array($tarea->estado, self::ESTADOS_ACTIVOS, true)
            || ! in_array($tarea->tipo_paso_maniobra, [null, TipoPasoManiobra::MovimientoPermanente], true)
            || ! $folio instanceof Folio || ! $folio->activo || $folio->tipo_bulto !== TipoBulto::Pallet
            || $ubicacion?->posicion_id === null
            || ($tarea->posicion_origen_id !== null && $ubicacion->posicion_id === $tarea->posicion_origen_id)) {
            return false;
        }

        return ! TareaMovimiento::query()->where('folio_id', $folio->id)->whereKeyNot($tarea->id)
            ->whereIn('estado', array_map(fn ($e) => $e->value, self::ESTADOS_ACTIVOS))
            ->where('tipo_movimiento', '!=', TipoMovimiento::UbicacionInicial->value)
            ->whereDoesntHave('planOperacional', fn ($plan) => $plan->where('tipo', TipoPlanOperacional::RecepcionRepaletizaje->value))
            ->exists();
    }

    private function recepcionCumplida(TareaMovimiento $tarea): bool
    {
        return $this->retiroRepaCumplido($tarea)
            || ($tarea->planOperacional?->tipo === TipoPlanOperacional::RecepcionTunel
                && ($tarea->folio->estado_operacional === EstadoOperacionalFolio::Despachado
                    || $tarea->folio->asignacionesCarga()->whereIn('estado', ElegibilidadFolioPlanificador::FUERA_DE_CAMARA)->exists()
                    || ($tarea->folio->tipo_bulto === TipoBulto::Pallet && $this->ubicacionSuperada($tarea))));
    }

    private function marcarRecepcionCumplida(?TareaMovimiento $tarea, bool $cumplido): ?TareaMovimiento
    {
        if (! $cumplido || $tarea?->estado !== EstadoTareaMovimiento::Cancelada) {
            return $tarea;
        }
        $tarea->update([
            'contexto' => [...($tarea->contexto ?? []), self::CUMPLIDA_FUERA_PLANIFICADOR => true],
            'version' => $tarea->version + 1,
        ]);

        return $tarea;
    }
}

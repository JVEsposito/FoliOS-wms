<?php

namespace App\Services\Planificador;

use App\Enums\EstadoManiobraOperacional;
use App\Enums\EstadoOperacionalFolio;
use App\Enums\TipoMovimiento;
use App\Enums\TipoPasoManiobra;
use App\Enums\TipoPlanOperacional;
use App\Exceptions\ConflictoOperacion;
use App\Models\Folio;
use App\Models\ManiobraOperacional;
use App\Models\TareaMovimiento;
use Illuminate\Database\Eloquent\Builder;

/** Una sola regla para publicar y para revalidar bajo el mutex del pallet. */
final class ElegibilidadFolioPlanificador
{
    public const TERMINALES = ['despachado', 'anulado', 'retirado_definitivo', 'agotado'];

    public const TAREAS_VIVAS = ['pendiente', 'bloqueada', 'asumida', 'en_proceso'];

    public const FUERA_DE_CAMARA = ['en_anden', 'cargado', 'despachado'];

    public const PLANES_INGRESO = [TipoPlanOperacional::RecepcionTunel, TipoPlanOperacional::AlmacenamientoPallet];

    public const PLANES_REORDENAMIENTO = [TipoPlanOperacional::ReordenamientoCamara, TipoPlanOperacional::MovimientoOportunidad];

    public static function operable(Folio $folio, bool $bloquearSalida = false): bool
    {
        return $folio->activo && ! in_array($folio->estado_operacional?->value, self::TERMINALES, true)
            && ! $folio->asignacionesCarga()->whereIn('estado', self::FUERA_DE_CAMARA)
                ->when($bloquearSalida, fn ($q) => $q->lockForUpdate())->exists();
    }

    public static function operables(Builder $q): Builder
    {
        return $q->where('folios.activo', true)->whereNotIn('folios.estado_operacional', self::TERMINALES)
            ->whereDoesntHave('asignacionesCarga', fn ($carga) => $carga->whereIn('estado', self::FUERA_DE_CAMARA));
    }

    public static function noOperables(Builder $q): Builder
    {
        return $q->where(fn ($f) => $f->where('folios.activo', false)->orWhereIn('folios.estado_operacional', self::TERMINALES)
            ->orWhereHas('asignacionesCarga', fn ($carga) => $carga->whereIn('estado', self::FUERA_DE_CAMARA)));
    }

    /** Un paso futuro inválido invalida la maniobra completa; los pasos históricos no. */
    public static function maniobras(Builder $q): Builder
    {
        return $q->whereNotIn('estado', [EstadoManiobraOperacional::Cancelada->value, EstadoManiobraOperacional::Completada->value])
            ->whereDoesntHave('pasos', fn ($pasos) => $pasos->whereIn('estado', self::TAREAS_VIVAS)
                ->whereHas('folio', self::noOperables(...)))
            ->where(fn ($vigente) => $vigente->whereHas('custodiasTemporalesActivas')
                ->orWhereDoesntHave('pasos', self::pasosConUbicacionSuperada(...)));
    }

    public static function tareas(Builder $q): Builder
    {
        return $q->whereHas('folio', self::operables(...))
            ->whereNot(self::pasosConUbicacionSuperada(...))
            ->where(fn ($t) => $t->whereNull('maniobra_operacional_id')->orWhereHas('maniobraOperacional', self::maniobras(...)));
    }

    /** La ubicación vigente ya cumplió el ingreso o dejó atrás el origen del reordenamiento. */
    public static function pasosConUbicacionSuperada(Builder $pasos): Builder
    {
        return $pasos->whereIn('estado', self::TAREAS_VIVAS)
            ->where(fn ($paso) => $paso->whereNull('tipo_paso_maniobra')->orWhere('tipo_paso_maniobra', TipoPasoManiobra::MovimientoPermanente))
            ->where(function (Builder $paso): void {
                $paso->where(fn ($ingreso) => $ingreso
                    ->where('tipo_movimiento', TipoMovimiento::UbicacionInicial)
                    ->whereHas('planOperacional', fn ($plan) => $plan->whereIn('tipo', self::PLANES_INGRESO))
                    ->whereHas('folio.ubicacionActual', fn ($ubicacion) => $ubicacion->whereNotNull('posicion_id')
                        ->whereNotExists(fn ($retiro) => $retiro->selectRaw('1')->from('tareas_movimiento as retiro')
                            ->whereColumn('retiro.folio_id', 'tareas_movimiento.folio_id')
                            ->whereIn('retiro.estado', self::TAREAS_VIVAS)
                            ->where('retiro.tipo_movimiento', TipoMovimiento::Retiro)
                            ->where(fn ($paso) => $paso->whereNull('retiro.tipo_paso_maniobra')->orWhere('retiro.tipo_paso_maniobra', TipoPasoManiobra::MovimientoPermanente))
                            ->where(fn ($origen) => $origen->whereNull('retiro.posicion_origen_id')
                                ->orWhereColumn('retiro.posicion_origen_id', 'ubicaciones_actuales.posicion_id')))))
                    ->orWhere(fn ($reordenamiento) => $reordenamiento
                        ->whereNotNull('posicion_origen_id')
                        ->whereIn('tipo_movimiento', [TipoMovimiento::Reubicacion, TipoMovimiento::TrasladoEntreCamaras])
                        ->whereHas('planOperacional', fn ($plan) => $plan->whereIn('tipo', self::PLANES_REORDENAMIENTO))
                        ->whereHas('folio.ubicacionActual', fn ($ubicacion) => $ubicacion->whereNotNull('posicion_id')
                            ->whereColumn('ubicaciones_actuales.posicion_id', '!=', 'tareas_movimiento.posicion_origen_id')));
            });
    }

    public static function asegurarTarea(TareaMovimiento $tarea): void
    {
        // El llamador ya tomó los mutex de folios. No confiar en relaciones ni snapshots del cliente.
        $folio = Folio::query()->lockForUpdate()->findOrFail($tarea->folio_id);
        if (! self::operable($folio, bloquearSalida: true)) {
            throw new ConflictoOperacion(self::motivo($folio).' Actualiza las tareas; este pallet no puede asignarse ni moverse.');
        }
        if (TareaMovimiento::whereKey($tarea->id)->tap(self::pasosConUbicacionSuperada(...))->lockForUpdate()->exists()) {
            throw new ConflictoOperacion("La ubicación de {$folio->numero_folio} ya cambió. Actualiza las tareas del planificador.");
        }
    }

    public static function motivo(Folio $folio): string
    {
        if ($folio->estado_operacional === EstadoOperacionalFolio::Despachado) {
            return "{$folio->numero_folio} está despachado: su tarea dejó de ser operativa.";
        }
        $salida = $folio->asignacionesCarga()->whereIn('estado', self::FUERA_DE_CAMARA)->first();
        if ($salida) {
            return $salida->estado->value === 'despachado'
                ? "{$folio->numero_folio} está despachado: registra el retorno de la carga antes de ubicarlo nuevamente."
                : "{$folio->numero_folio} ya salió a andén o camión: registra su reingreso antes de ubicarlo nuevamente.";
        }

        return "{$folio->numero_folio} ya no está activo o tiene un estado final: su tarea dejó de ser operativa.";
    }

    public static function asegurarManiobra(string $maniobraId): void
    {
        $ids = TareaMovimiento::where('maniobra_operacional_id', $maniobraId)->whereIn('estado', self::TAREAS_VIVAS)->pluck('folio_id');
        $folios = Folio::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
        foreach ($folios as $folio) {
            if (! self::operable($folio, bloquearSalida: true)) {
                throw new ConflictoOperacion(self::motivo($folio).' La maniobra requiere depuración antes de volver a asignarse.');
            }
        }
        if (ManiobraOperacional::whereKey($maniobraId)->whereDoesntHave('custodiasTemporalesActivas')
            ->whereHas('pasos', self::pasosConUbicacionSuperada(...))->lockForUpdate()->exists()) {
            throw new ConflictoOperacion('La ubicación de un pallet de la maniobra ya cambió. Actualiza las tareas del planificador.');
        }
    }
}

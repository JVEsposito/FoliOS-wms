<?php

namespace App\Services\Planificador;

use App\Enums\EstadoCustodiaTemporal;
use App\Enums\EstadoManiobraOperacional;
use App\Enums\EstadoTareaMovimiento;
use App\Exceptions\ConflictoOperacion;
use App\Models\CustodiaTemporalManiobra;
use App\Models\Folio;
use App\Models\LiberacionMasivaManiobras;
use App\Models\TareaMovimiento;
use App\Models\Temporada;
use App\Models\User;
use App\Services\Temporadas\ServicioTemporadaActiva;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * «Liberar todas las maniobras»: el administrador suelta de una vez las maniobras (y tareas sueltas) de la temporada
 * activa que ningún camarero tomó. Sirve cuando se acumulan salidas de túnel o de REPA de pallets que ya se dejaron
 * en su lugar sin registrarlo, que la depuración automática no puede reconocer.
 *
 * Se respetan las tomadas o iniciadas (un pallet puede ir en la grúa) y las que tienen un pallet en custodia
 * temporal. Cada pallet se libera en su propia transacción con la misma rutina de la intervención de pallets
 * (ServicioAdministracionPallets::liberarTareasNoIniciadas): si una maniobra cambia mientras tanto, se respeta y las
 * demás siguen. Ver docs/INTERFAZ_OPERACION_AHORA.md.
 */
class ServicioLiberacionMasivaManiobras
{
    private const ABIERTAS = [EstadoTareaMovimiento::Bloqueada, EstadoTareaMovimiento::Pendiente,
        EstadoTareaMovimiento::Asumida, EstadoTareaMovimiento::EnProceso];

    public function __construct(private readonly ServicioAdministracionPallets $administracion) {}

    /** @return array{liberables: array{total: int, por_tipo: array<string, int>}, respetadas: array{total: int, en_curso: int, custodia: int}} */
    public function resumen(): array
    {
        Gate::authorize('administrar-camaras');
        $grupos = $this->grupos($this->temporada());
        $liberables = $grupos->whereNull('respetada');

        return [
            'liberables' => ['total' => $liberables->count(), 'por_tipo' => $liberables->countBy('tipo')->sortKeys()->all()],
            'respetadas' => ['total' => $grupos->whereNotNull('respetada')->count(),
                'en_curso' => $grupos->where('respetada', 'en_curso')->count(), 'custodia' => $grupos->where('respetada', 'custodia')->count()],
        ];
    }

    /** @return array{0: LiberacionMasivaManiobras, 1: bool} el registro y si se creó en esta llamada */
    public function liberar(array $datos, User $usuario): array
    {
        Gate::forUser($usuario)->authorize('administrar-camaras');
        $temporada = $this->temporada();
        $motivo = trim((string) $datos['motivo']);
        $hash = hash('sha256', $motivo);
        [$registro, $creado] = DB::transaction(function () use ($datos, $usuario, $temporada, $motivo, $hash): array {
            $registro = LiberacionMasivaManiobras::query()->where('operacion_id', $datos['operacion_id'])->lockForUpdate()->first();
            if ($registro && $registro->payload_hash !== $hash) {
                throw new ConflictoOperacion('El identificador de operación ya fue utilizado con datos diferentes.');
            }

            return [$registro ?? LiberacionMasivaManiobras::create(['operacion_id' => $datos['operacion_id'], 'payload_hash' => $hash,
                'temporada_id' => $temporada->id, 'user_id' => $usuario->id, 'motivo' => $motivo]), $registro === null];
        });
        if ($registro->terminada_at !== null) {
            return [$registro, false];
        }

        // Un reintento de una liberación que quedó a medias continúa con lo que falta.
        $liberadas = 0;
        $tareasCanceladas = 0;
        $respetadas = [];
        foreach ($this->grupos($temporada) as $grupo) {
            if ($grupo['respetada'] !== null) {
                $respetadas[] = $this->respetada($grupo, $grupo['respetada']);

                continue;
            }
            $ids = $grupo['tareas']->modelKeys();
            try {
                DB::transaction(fn () => $this->administracion->liberarTareasNoIniciadas(
                    Folio::query()->findOrFail($grupo['tareas']->first()->folio_id), $usuario, 'Liberación masiva de maniobras: '.$motivo,
                    fn (TareaMovimiento $tarea): bool => in_array($tarea->id, $ids, true) && ! $this->tomada($tarea),
                ), attempts: 3);
            } catch (ConflictoOperacion $conflicto) {
                $respetadas[] = $this->respetada($grupo, 'cambio', $conflicto->getMessage());

                continue;
            }
            $canceladas = TareaMovimiento::query()->whereKey($ids)->where('estado', EstadoTareaMovimiento::Cancelada->value)->count();
            if ($canceladas === 0) {
                // Un camarero la tomó entre la lectura y el bloqueo del pallet: se respeta.
                $respetadas[] = $this->respetada($grupo, 'cambio');

                continue;
            }
            $liberadas++;
            $tareasCanceladas += $canceladas;
        }
        $registro->update(['liberadas' => $registro->liberadas + $liberadas, 'tareas_canceladas' => $registro->tareas_canceladas + $tareasCanceladas,
            'respetadas' => $respetadas, 'terminada_at' => now()]);

        return [$registro->refresh(), $creado];
    }

    private function temporada(): Temporada
    {
        return app(ServicioTemporadaActiva::class)->buscar() ?? throw new ConflictoOperacion('No hay una temporada activa.');
    }

    /**
     * Maniobras abiertas (o tareas sueltas sin maniobra) de la temporada, con su tipo de plan y, si se respetan, por qué.
     *
     * @return Collection<int, array{tareas: Collection<int, TareaMovimiento>, tipo: string, respetada: ?string}>
     */
    private function grupos(Temporada $temporada): Collection
    {
        $tareas = TareaMovimiento::query()->whereIn('estado', array_map(fn ($estado) => $estado->value, self::ABIERTAS))
            ->whereHas('planOperacional', fn ($consulta) => $consulta->where('temporada_id', $temporada->id))
            ->with(['planOperacional:id,tipo', 'maniobraOperacional', 'folio:id,numero_folio'])->orderBy('created_at')->get();
        $custodias = CustodiaTemporalManiobra::query()->where('estado', EstadoCustodiaTemporal::Activa->value)
            ->get(['maniobra_operacional_id', 'folio_id']);

        return $tareas->groupBy(fn (TareaMovimiento $tarea) => $tarea->maniobra_operacional_id ?? 'tarea:'.$tarea->id)
            ->map(function (Collection $grupo) use ($custodias): array {
                $maniobra = $grupo->first()->maniobraOperacional;
                $enCustodia = $custodias->contains(fn ($custodia) => ($maniobra && $custodia->maniobra_operacional_id === $maniobra->id)
                    || $grupo->contains('folio_id', $custodia->folio_id));
                $enCurso = $grupo->contains(fn (TareaMovimiento $tarea) => $this->tomada($tarea))
                    || ($maniobra && ($maniobra->estado === EstadoManiobraOperacional::EnEjecucion || $maniobra->secuencia_actual > 1
                        || $maniobra->pasos()->where(fn ($q) => $q->whereNotNull('iniciada_at')
                            ->orWhere('estado', EstadoTareaMovimiento::Completada->value))->exists()));

                return ['tareas' => $grupo->values(), 'tipo' => $grupo->first()->planOperacional?->tipo?->value ?? 'sin_plan',
                    'respetada' => $enCustodia ? 'custodia' : ($enCurso ? 'en_curso' : null)];
            })->values();
    }

    private function tomada(TareaMovimiento $tarea): bool
    {
        return in_array($tarea->estado, [EstadoTareaMovimiento::Asumida, EstadoTareaMovimiento::EnProceso], true) || $tarea->iniciada_at !== null;
    }

    private function respetada(array $grupo, string $motivo, ?string $detalle = null): array
    {
        return array_filter(['folios' => $grupo['tareas']->pluck('folio.numero_folio')->unique()->values()->all(), 'tipo' => $grupo['tipo'],
            'motivo' => $motivo, 'detalle' => $detalle], fn ($valor) => $valor !== null);
    }
}

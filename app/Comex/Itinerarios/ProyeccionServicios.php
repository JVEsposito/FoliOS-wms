<?php

namespace App\Comex\Itinerarios;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Zarpes estimados más allá de lo publicado. Un servicio que sale cada semana (o cada dos)
 * desde el mismo puerto suele mantener su patrón; cuando las fuentes se acaban antes de la
 * fecha buscada, se proyectan los zarpes siguientes con el tránsito habitual al destino.
 * Siempre se presentan como estimados y con nave por confirmar: sirven para planificar,
 * no para reservar.
 */
class ProyeccionServicios
{
    public const MINIMO_SALIDAS = 3;

    public const MAXIMO_POR_SERVICIO = 8;

    /** Cadencias reconocidas y su nombre. */
    private const CADENCIAS = [7 => 'semanal', 14 => 'quincenal'];

    public function __construct(private readonly CatalogoPuertos $puertos) {}

    /**
     * @param  Collection<int, array<string, mixed>>  $activas  salidas fusionadas con `arribo_destino`
     * @param  list<string>  $puertosFiltro
     * @return list<array<string, mixed>>
     */
    public function proyectar(Collection $activas, string $desde, string $hasta, array $puertosFiltro = []): array
    {
        $proyectadas = [];
        $grupos = $activas->filter(fn (array $v): bool => filled($v['servicio']) && $v['zarpe'] !== null)
            ->groupBy(fn (array $v): string => Claves::de($v['servicio']).'|'.$v['puerto_salida']);

        foreach ($grupos as $grupo) {
            $puerto = $grupo->first()['puerto_salida'];
            if ($puertosFiltro !== [] && ! in_array($puerto, $puertosFiltro, true)) {
                continue;
            }
            $zarpes = $grupo->pluck('zarpe')->unique()->sort()->values();
            $cadencia = $this->cadencia($zarpes);
            if ($cadencia === null) {
                continue;
            }
            $ultimo = CarbonImmutable::parse($zarpes->last());
            $transito = $this->mediana($grupo->map(fn (array $v): ?int => $v['arribo_destino']['llegada'] ?? null
                ? (int) CarbonImmutable::parse($v['zarpe'])->diffInDays(CarbonImmutable::parse($v['arribo_destino']['llegada']))
                : null)->filter(fn (?int $d): bool => $d !== null)->values());
            $base = sprintf('Patrón %s de %d salidas publicadas; último zarpe publicado el %s.',
                self::CADENCIAS[$cadencia], $zarpes->count(), Claves::fecha($ultimo->toDateString()));

            for ($i = 1, $zarpe = $ultimo->addDays($cadencia); $i <= self::MAXIMO_POR_SERVICIO && $zarpe->toDateString() <= $hasta; $i++, $zarpe = $zarpe->addDays($cadencia)) {
                if ($zarpe->toDateString() < $desde) {
                    continue;
                }
                $proyectadas[] = [
                    'servicio' => $grupo->pluck('servicio')->filter()->countBy()->sortDesc()->keys()->first(),
                    'navieras' => $grupo->pluck('navieras')->flatten()->filter()->unique()->values()->all(),
                    'puerto_salida' => $puerto,
                    'puerto_salida_nombre' => $this->puertos->nombre($puerto),
                    'zarpe' => $zarpe->toDateString(),
                    'llegada' => $transito === null ? null : $zarpe->addDays($transito)->toDateString(),
                    'transito_dias' => $transito,
                    'cadencia_dias' => $cadencia,
                    'base' => $base,
                    'estimada' => true,
                ];
            }
        }

        return collect($proyectadas)->sortBy([['zarpe', 'asc'], ['servicio', 'asc']])->values()->all();
    }

    /**
     * Cadencia reconocida si al menos dos tercios de los intervalos entre zarpes caen a ±1
     * día de ella. Sin suficientes salidas, no se proyecta.
     *
     * @param  Collection<int, string>  $zarpes
     */
    private function cadencia(Collection $zarpes): ?int
    {
        if ($zarpes->count() < self::MINIMO_SALIDAS) {
            return null;
        }
        $intervalos = $zarpes->sliding(2)->map(fn (Collection $par): int => (int) CarbonImmutable::parse($par->first())->diffInDays(CarbonImmutable::parse($par->last())))->values();
        $tipico = $this->mediana($intervalos);
        foreach (array_keys(self::CADENCIAS) as $cadencia) {
            if ($tipico !== null && abs($tipico - $cadencia) <= 1
                && $intervalos->filter(fn (int $d): bool => abs($d - $cadencia) <= 1)->count() * 3 >= $intervalos->count() * 2) {
                return $cadencia;
            }
        }

        return null;
    }

    /** @param  Collection<int, int>  $valores */
    private function mediana(Collection $valores): ?int
    {
        if ($valores->isEmpty()) {
            return null;
        }
        $ordenados = $valores->sort()->values();

        return (int) $ordenados[intdiv($ordenados->count() - 1, 2)];
    }
}

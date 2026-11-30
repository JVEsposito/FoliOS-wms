<?php

namespace App\Comex\Itinerarios;

use App\Comex\LectorOperacion;
use App\Comex\Models\ItinerarioFuente;
use App\Comex\Models\ItinerarioSalida;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Qué tan confiable y qué tan al día está cada servicio naviero, y qué sabe la planta que
 * los itinerarios no traen.
 *
 * - Puntualidad: una misma salida (nave, puerto y zarpe cercano) aparece en versiones
 *   sucesivas de las fuentes. La diferencia entre el zarpe anunciado la primera vez y el
 *   último publicado mide cuánto se corre el servicio.
 * - Frescura: hasta qué fecha cubren las fuentes vigentes cada servicio y a quién pedir la
 *   versión nueva antes de quedarse sin datos.
 * - Planta: las naves de los embarques programados son una fuente más. Si una nave figura en
 *   embarques y en ninguna fuente vigente, falta un itinerario y conviene pedirlo.
 */
class ServiciosItinerario
{
    /** Diferencia de zarpe que todavía se considera «a tiempo». */
    public const TOLERANCIA_DIAS = 1;

    /** Días de cobertura futura bajo los cuales conviene pedir el itinerario nuevo. */
    public const COBERTURA_MINIMA_DIAS = 14;

    /** Antigüedad de la última versión publicada que ya merece revisarse. */
    public const PUBLICACION_VIEJA_DIAS = 21;

    private const VENTANA_SALIDA_DIAS = 10;

    public function __construct(private readonly LectorOperacion $lector, private readonly FusionSalidas $fusion) {}

    /** @return list<array<string, mixed>> */
    public function servicios(CarbonImmutable $ahora): array
    {
        $hoy = $ahora->toDateString();
        $filas = ItinerarioSalida::query()
            ->join('cx_itinerario_fuentes as f', 'f.id', '=', 'cx_itinerario_salidas.fuente_id')
            ->whereIn('f.estado', [ItinerarioFuente::PUBLICADA, ItinerarioFuente::REEMPLAZADA])
            ->whereNotNull('cx_itinerario_salidas.zarpe')
            ->where('cx_itinerario_salidas.nave_clave', '!=', '')
            ->get([
                'cx_itinerario_salidas.id', 'cx_itinerario_salidas.vigente', 'cx_itinerario_salidas.servicio', 'cx_itinerario_salidas.navieras',
                'cx_itinerario_salidas.nave', 'cx_itinerario_salidas.nave_clave', 'cx_itinerario_salidas.viaje', 'cx_itinerario_salidas.puerto_salida',
                'cx_itinerario_salidas.zarpe', 'cx_itinerario_salidas.estado',
                'f.emisor', 'f.publicado_el', 'f.publicada_at', 'f.estado as fuente_estado',
            ])
            ->map(fn (ItinerarioSalida $s): array => [
                'vigente' => (bool) $s->vigente,
                'servicio' => $s->servicio,
                'navieras' => (array) $s->navieras,
                'nave' => $s->nave,
                'nave_clave' => $s->nave_clave,
                'viaje' => $s->viaje,
                'puerto' => $s->puerto_salida,
                'zarpe' => CarbonImmutable::parse($s->zarpe)->toDateString(),
                'cancelada' => $s->estado === 'cancelada',
                'emisor' => $s->getAttribute('emisor'),
                'publicacion' => $this->publicacion($s->getAttribute('publicado_el'), $s->getAttribute('publicada_at')),
            ]);

        $salidas = $this->agruparSalidas($filas);

        return $salidas->groupBy(fn (array $salida): string => Claves::de($salida['servicio']) ?: 'SIN')
            ->map(fn (Collection $grupo): array => $this->servicio($grupo, $hoy))
            ->sortBy([['estado_datos_orden', 'asc'], ['servicio', 'asc']])
            ->map(fn (array $s): array => collect($s)->except('estado_datos_orden')->all())
            ->values()->all();
    }

    /**
     * Naves de los embarques marítimos programados entre las fechas, cruzadas con las fuentes
     * vigentes: cuáles confirman un itinerario y cuáles no aparecen en ninguno.
     *
     * @return array{confirmadas: list<array<string, mixed>>, sin_itinerario: list<array<string, mixed>>}
     */
    public function planta(string $desde, string $hasta): array
    {
        $embarques = $this->lector->tabla('embarques', 'e')
            ->leftJoin('puertos as p', 'p.id', '=', 'e.puerto_embarque_id')
            ->leftJoin('cargas as c', 'c.id', '=', 'e.carga_id')
            ->whereIn('e.modalidad', ['maritimo', 'por_confirmar'])
            ->where('e.estado', '!=', 'cancelado')
            ->whereNotNull('e.nave_vuelo')->where('e.nave_vuelo', '!=', '')
            ->whereBetween('e.fecha_programada', [$desde, $hasta])
            ->orderBy('e.fecha_programada')
            ->get(['e.nave_vuelo', 'e.fecha_programada', 'e.cliente_id', 'p.codigo as puerto', 'c.estado as carga_estado']);
        if ($embarques->isEmpty()) {
            return ['confirmadas' => [], 'sin_itinerario' => []];
        }

        $claves = $embarques->map(fn (object $e): string => Claves::de($e->nave_vuelo))->filter()->unique()->values();
        // Misma vista fusionada que el resto de la base: una salida por nave y puerto aunque
        // la publiquen varias fuentes, con el zarpe que la fusión considera vigente.
        $salidas = collect($this->fusion->fusionar(ItinerarioSalida::query()->where('vigente', true)->whereIn('nave_clave', $claves->all())
            ->where('estado', '!=', 'cancelada')->whereNotNull('zarpe')
            ->whereBetween('zarpe', [CarbonImmutable::parse($desde)->subDays(3)->toDateString(), CarbonImmutable::parse($hasta)->addDays(21)->toDateString()])
            ->with(['arribos', 'fuente'])->get()))
            ->sortBy([['zarpe', 'asc'], ['puerto_salida', 'asc']])
            ->groupBy(fn (array $v): string => Claves::de($v['nave']));

        $confirmadas = [];
        $sinItinerario = [];
        foreach ($embarques->groupBy(fn (object $e): string => Claves::de($e->nave_vuelo)) as $clave => $grupo) {
            if ($clave === '') {
                continue;
            }
            $fechas = $grupo->map(fn (object $e): string => CarbonImmutable::parse($e->fecha_programada)->toDateString())->sort()->values();
            $resumen = [
                'nave' => $grupo->countBy(fn (object $e): string => mb_strtoupper(trim($e->nave_vuelo)))->sortDesc()->keys()->first(),
                'embarques' => $grupo->count(),
                'clientes' => $grupo->pluck('cliente_id')->unique()->count(),
                'primera_fecha' => $fechas->first(),
                'ultima_fecha' => $fechas->last(),
                'puertos' => $grupo->pluck('puerto')->filter()->unique()->sort()->values()->all(),
                'despachados' => $grupo->whereIn('carga_estado', ['cerrada', 'retorno_parcial'])->count(),
            ];
            $coincide = ($salidas[$clave] ?? collect())->first(fn (array $v): bool => $fechas->contains(
                fn (string $f): bool => $v['zarpe'] >= CarbonImmutable::parse($f)->subDays(3)->toDateString()
                    && $v['zarpe'] <= CarbonImmutable::parse($f)->addDays(21)->toDateString()));
            if ($coincide !== null) {
                $confirmadas[] = [...$resumen, 'zarpe' => $coincide['zarpe'], 'viaje' => $coincide['viaje'], 'servicio' => $coincide['servicio'], 'puerto_salida' => $coincide['puerto_salida']];
            } else {
                $sinItinerario[] = $resumen;
            }
        }

        return [
            'confirmadas' => collect($confirmadas)->sortBy('primera_fecha')->values()->all(),
            'sin_itinerario' => collect($sinItinerario)->sortBy('primera_fecha')->values()->all(),
        ];
    }

    /**
     * Junta las apariciones de una misma salida en las distintas versiones: misma nave y
     * puerto, con zarpes a menos de 10 días entre sí.
     *
     * @param  Collection<int, array<string, mixed>>  $filas
     * @return Collection<int, array<string, mixed>>
     */
    private function agruparSalidas(Collection $filas): Collection
    {
        $salidas = collect();
        foreach ($filas->groupBy(fn (array $f): string => $f['nave_clave'].'|'.$f['puerto']) as $grupo) {
            $actual = [];
            foreach ($grupo->sortBy('zarpe')->values() as $fila) {
                if ($actual !== [] && CarbonImmutable::parse($actual[0]['zarpe'])->diffInDays(CarbonImmutable::parse($fila['zarpe'])) > self::VENTANA_SALIDA_DIAS) {
                    $salidas->push($this->salida(collect($actual)));
                    $actual = [];
                }
                $actual[] = $fila;
            }
            if ($actual !== []) {
                $salidas->push($this->salida(collect($actual)));
            }
        }

        return $salidas;
    }

    /** @param  Collection<int, array<string, mixed>>  $versiones */
    private function salida(Collection $versiones): array
    {
        $ordenadas = $versiones->sortBy([['publicacion', 'asc'], ['vigente', 'asc']])->values();
        $primera = $ordenadas->first();
        $final = $ordenadas->last(fn (array $v): bool => $v['vigente']) ?? $ordenadas->last();

        return [
            'servicio' => $versiones->pluck('servicio')->filter()->countBy()->sortDesc()->keys()->first(),
            'navieras' => $versiones->pluck('navieras')->flatten()->filter()->unique()->values()->all(),
            'nave' => $final['nave'],
            'viaje' => $final['viaje'] ?? $versiones->pluck('viaje')->filter()->last(),
            'puerto' => $final['puerto'],
            'publicaciones' => $versiones->pluck('publicacion')->filter()->unique()->count(),
            'zarpe_anunciado' => $primera['zarpe'],
            'zarpe_final' => $final['zarpe'],
            'cancelada' => $final['cancelada'],
            'vigente' => $versiones->contains('vigente', true),
            'emisores' => $versiones->where('vigente', true)->pluck('emisor')->filter()->unique()->values()->all(),
            'ultima_publicacion' => $versiones->where('vigente', true)->pluck('publicacion')->filter()->max(),
        ];
    }

    /** @param  Collection<int, array<string, mixed>>  $salidas */
    private function servicio(Collection $salidas, string $hoy): array
    {
        $medidas = $salidas->filter(fn (array $s): bool => $s['publicaciones'] >= 2 && ! $s['cancelada'] && $s['zarpe_final'] < $hoy)
            ->map(fn (array $s): array => [...$s, 'atraso' => (int) CarbonImmutable::parse($s['zarpe_anunciado'])->diffInDays(CarbonImmutable::parse($s['zarpe_final']), false)]);
        $vigentes = $salidas->filter(fn (array $s): bool => $s['vigente'] && ! $s['cancelada']);
        $futuras = $vigentes->filter(fn (array $s): bool => $s['zarpe_final'] >= $hoy);
        $hasta = $futuras->max('zarpe_final');
        $publicacion = $salidas->pluck('ultima_publicacion')->filter()->max();
        $emisores = $vigentes->pluck('emisores')->flatten()->unique()->sort()->values()->all();
        [$estado, $orden, $texto] = $this->estadoDatos($hoy, $hasta, $publicacion, $emisores);

        return [
            'servicio' => $salidas->pluck('servicio')->filter()->countBy()->sortDesc()->keys()->first() ?? 'Sin servicio informado',
            'navieras' => $salidas->pluck('navieras')->flatten()->unique()->sort()->values()->all(),
            'puertos_salida' => $salidas->pluck('puerto')->filter()->unique()->sort()->values()->all(),
            'emisores' => $emisores,
            'ultima_publicacion' => $publicacion,
            'proximo_zarpe' => $futuras->min('zarpe_final'),
            'cubre_hasta' => $hasta,
            'salidas_futuras' => $futuras->count(),
            'estado_datos' => $estado,
            'estado_datos_orden' => $orden,
            'estado_datos_texto' => $texto,
            'puntualidad' => [
                'medidas' => $medidas->count(),
                'a_tiempo' => $medidas->filter(fn (array $s): bool => abs($s['atraso']) <= self::TOLERANCIA_DIAS)->count(),
                'atraso_promedio' => $medidas->isEmpty() ? null : round($medidas->avg('atraso'), 1),
                'atraso_maximo' => $medidas->isEmpty() ? null : $medidas->max('atraso'),
                'canceladas' => $salidas->where('cancelada', true)->count(),
                'ultimos_cambios' => $medidas->filter(fn (array $s): bool => $s['atraso'] !== 0)->sortByDesc('zarpe_final')->take(3)
                    ->map(fn (array $s): array => ['nave' => $s['nave'], 'viaje' => $s['viaje'], 'zarpe_anunciado' => $s['zarpe_anunciado'], 'zarpe_final' => $s['zarpe_final'], 'atraso' => $s['atraso']])
                    ->values()->all(),
            ],
        ];
    }

    /**
     * @param  list<string>  $emisores
     * @return array{0: string, 1: int, 2: string}
     */
    private function estadoDatos(string $hoy, ?string $hasta, ?string $publicacion, array $emisores): array
    {
        $pedir = $emisores === [] ? 'Pide el itinerario nuevo a la naviera o al forwarder.' : 'Pide el itinerario nuevo a '.implode(', ', $emisores).'.';
        if ($hasta === null) {
            return ['sin_datos', 0, 'Sin salidas futuras publicadas. '.$pedir];
        }
        $dias = (int) CarbonImmutable::parse($hoy)->diffInDays(CarbonImmutable::parse($hasta), false);
        if ($dias < self::COBERTURA_MINIMA_DIAS) {
            return ['por_vencer', 1, sprintf('Cubre solo hasta el %s (%d días). %s', Claves::fecha($hasta), $dias, $pedir)];
        }
        if ($publicacion !== null && CarbonImmutable::parse($publicacion)->diffInDays(CarbonImmutable::parse($hoy)) > self::PUBLICACION_VIEJA_DIAS) {
            return ['antigua', 2, sprintf('Cubre hasta el %s, pero la versión es del %s: confirma que siga vigente.', Claves::fecha($hasta), Claves::fecha($publicacion))];
        }

        return ['al_dia', 3, sprintf('Cubre hasta el %s.', Claves::fecha($hasta))];
    }

    private function publicacion(mixed $documento, mixed $publicada): ?string
    {
        $valor = $documento ?? $publicada;

        return $valor === null ? null : CarbonImmutable::parse($valor)->toDateString();
    }
}

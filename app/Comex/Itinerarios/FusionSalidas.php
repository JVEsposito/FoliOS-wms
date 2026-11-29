<?php

namespace App\Comex\Itinerarios;

use App\Comex\Models\ItinerarioArribo;
use App\Comex\Models\ItinerarioFuente;
use App\Comex\Models\ItinerarioSalida;
use Illuminate\Support\Collection;

/**
 * Junta en una sola salida lo que distintas fuentes publican sobre el mismo zarpe y anota en
 * qué difieren. Dos filas son el mismo zarpe cuando nombran la misma nave desde el mismo puerto
 * con zarpes a 7 días o menos. También se juntan dos naves distintas que solo una fuente
 * publica cada una para el mismo puerto, día, destino y naviera: es el mismo cupo y las fuentes
 * no coinciden en la nave. Prevalece la fuente más reciente (fecha del documento).
 */
final class FusionSalidas
{
    private const DIAS_MISMO_ZARPE = 7;

    public function __construct(private readonly CatalogoPuertos $puertos) {}

    /**
     * @param  Collection<int, ItinerarioSalida>  $salidas  con arribos y fuente cargados
     * @return list<array<string, mixed>>
     */
    public function fusionar(Collection $salidas): array
    {
        $grupos = [];
        foreach ($salidas->whereNotNull('zarpe')->groupBy(fn (ItinerarioSalida $s): string => $s->nave_clave.'|'.$s->puerto_salida) as $lista) {
            $grupo = [];
            $inicio = null;
            foreach ($lista->sortBy(fn (ItinerarioSalida $s): string => $s->zarpe->toDateString()) as $salida) {
                $zarpe = $salida->zarpe->toDateString();
                if ($grupo !== [] && Claves::dias($inicio, $zarpe) > self::DIAS_MISMO_ZARPE) {
                    $grupos[] = $grupo;
                    $grupo = [];
                }
                $inicio = $grupo === [] ? $zarpe : $inicio;
                $grupo[] = $salida;
            }
            $grupos[] = $grupo;
        }
        foreach ($salidas->whereNull('zarpe') as $salida) {
            $grupos[] = [$salida];
        }

        return array_map(fn (array $grupo): array => $this->vista($grupo), $this->mismoCupo($grupos));
    }

    /**
     * @param  list<list<ItinerarioSalida>>  $grupos
     * @return list<list<ItinerarioSalida>>
     */
    private function mismoCupo(array $grupos): array
    {
        $unicos = [];
        foreach ($grupos as $i => $grupo) {
            $fuentes = collect($grupo)->pluck('fuente_id')->unique();
            if ($fuentes->count() === 1 && $grupo[0]->zarpe !== null && $grupo[0]->estado !== 'cancelada') {
                $unicos[$grupo[0]->puerto_salida.'|'.$grupo[0]->zarpe->toDateString()][] = $i;
            }
        }
        $absorbidos = [];
        foreach ($unicos as $indices) {
            foreach ($indices as $a) {
                foreach ($indices as $b) {
                    if ($a >= $b || isset($absorbidos[$a]) || isset($absorbidos[$b])) {
                        continue;
                    }
                    [$x, $y] = [$grupos[$a][0], $grupos[$b][0]];
                    if ($x->fuente_id !== $y->fuente_id && $this->compartenDestino($x, $y) && $this->compartenNaviera($x, $y)) {
                        $grupos[$a] = [...$grupos[$a], ...$grupos[$b]];
                        $absorbidos[$b] = true;
                    }
                }
            }
        }

        return array_values(array_diff_key($grupos, $absorbidos));
    }

    private function compartenDestino(ItinerarioSalida $x, ItinerarioSalida $y): bool
    {
        return array_intersect($x->arribos->map(fn (ItinerarioArribo $a): string => $this->clavePuerto($a))->all(),
            $y->arribos->map(fn (ItinerarioArribo $a): string => $this->clavePuerto($a))->all()) !== [];
    }

    private function compartenNaviera(ItinerarioSalida $x, ItinerarioSalida $y): bool
    {
        foreach ($x->navieras as $a) {
            foreach ($y->navieras as $b) {
                [$a, $b] = [Claves::de($a), Claves::de($b)];
                if ($a !== '' && $b !== '' && (str_contains($a, $b) || str_contains($b, $a))) {
                    return true;
                }
            }
        }

        return false;
    }

    public function clavePuerto(ItinerarioArribo $arribo): string
    {
        return $arribo->unlocode ?? 'N:'.$arribo->puerto_clave;
    }

    /** @param  list<ItinerarioSalida>  $grupo */
    private function vista(array $grupo): array
    {
        $miembros = collect($grupo)->sortBy(fn (ItinerarioSalida $s): array => [
            -1 * (int) ($s->fuente->publicado_el?->format('Ymd') ?? 0),
            -1 * (int) ($s->fuente->publicada_at?->getTimestamp() ?? 0),
            $s->posicion,
        ])->values();
        /** @var ItinerarioSalida $principal */
        $principal = $miembros->first();
        $discrepancias = [];
        $comparar = function (string $dato, callable $valor) use ($miembros, &$discrepancias): void {
            $valores = $miembros->map(fn (ItinerarioSalida $s): array => [$valor($s), $this->etiqueta($s->fuente)])
                ->filter(fn (array $par): bool => $par[0] !== null && $par[0] !== '');
            if ($valores->pluck(0)->unique()->count() > 1) {
                $discrepancias[] = $dato.': '.$valores->groupBy(0)->map(fn (Collection $pares, string $v): string => $v.' según '.$pares->pluck(1)->unique()->join(', '))->join('; ').'.';
            }
        };
        $comparar('Nave', fn (ItinerarioSalida $s): string => $s->nave);
        $comparar('Viaje', fn (ItinerarioSalida $s): ?string => $s->viaje === null ? null : ltrim(Claves::de($s->viaje), '0'));
        $comparar('Zarpe', fn (ItinerarioSalida $s): ?string => $s->zarpe === null ? null : Claves::fecha($s->zarpe->toDateString()));
        $comparar('Estado', fn (ItinerarioSalida $s): string => $s->estado === 'cancelada' ? 'cancelada' : 'vigente');

        $arribos = [];
        foreach ($miembros as $salida) {
            foreach ($salida->arribos as $arribo) {
                $arribos[$this->clavePuerto($arribo)] ??= $arribo;
            }
        }
        foreach ($arribos as $clave => $arribo) {
            $comparar('Arribo a '.$this->nombrePuerto($arribo), fn (ItinerarioSalida $s): ?string => ($a = $s->arribos->first(fn (ItinerarioArribo $a): bool => $this->clavePuerto($a) === $clave)) === null
                ? null : ($a->llegada === null ? null : Claves::fecha($a->llegada->toDateString())));
        }
        $zarpe = $principal->zarpe?->toDateString();
        $conVentanas = $miembros->first(fn (ItinerarioSalida $s): bool => collect($s->ventanas)->contains(fn (array $v): bool => ! ($v['estimada'] ?? false)))
            ?? $miembros->first(fn (ItinerarioSalida $s): bool => $s->ventanas !== []);

        return [
            'clave' => $principal->nave_clave.'|'.$principal->puerto_salida.'|'.($zarpe ?? 'S'.$principal->semana),
            'nave' => $principal->nave,
            'viaje' => $miembros->pluck('viaje')->filter()->first(),
            'servicio' => $miembros->pluck('servicio')->filter()->first(),
            'navieras' => $miembros->pluck('navieras')->flatten()->unique(fn (string $n): string => Claves::de($n))->values()->all(),
            'semana' => $miembros->pluck('semana')->filter()->first(),
            'puerto_salida' => $principal->puerto_salida,
            'puerto_salida_nombre' => $this->puertos->nombre($principal->puerto_salida),
            'zarpe' => $zarpe,
            'estado' => $principal->estado,
            'arribos' => collect($arribos)->map(fn (ItinerarioArribo $a, string $clave): array => [
                'clave' => $clave,
                'puerto' => $this->nombrePuerto($a),
                'unlocode' => $a->unlocode,
                'llegada' => $a->llegada?->toDateString(),
                'transito_dias' => $zarpe === null || $a->llegada === null ? $a->transito_dias : Claves::dias($zarpe, $a->llegada->toDateString()),
            ])->sortBy('llegada')->values()->all(),
            'ventanas' => $conVentanas?->ventanas ?? [],
            'cortes' => $miembros->first(fn (ItinerarioSalida $s): bool => $s->cortes !== [])?->cortes ?? [],
            'notas' => $miembros->pluck('notas')->flatten()->unique()->take(10)->values()->all(),
            'fuentes' => $miembros->map(fn (ItinerarioSalida $s): array => [
                'id' => $s->fuente_id, 'etiqueta' => $this->etiqueta($s->fuente), 'publicado_el' => $s->fuente->publicado_el?->toDateString(),
            ])->unique('id')->values()->all(),
            'discrepancias' => $discrepancias,
        ];
    }

    public function nombrePuerto(ItinerarioArribo $arribo): string
    {
        return $arribo->unlocode !== null ? ($this->puertos->porCodigo($arribo->unlocode)['nombre'] ?? $arribo->puerto) : $arribo->puerto;
    }

    public function etiqueta(ItinerarioFuente $fuente): string
    {
        return trim(sprintf('%s %s%s%s', $fuente->emisor, $fuente->tipo,
            $fuente->version_documento ? ' v'.$fuente->version_documento : '',
            $fuente->publicado_el ? ' ('.Claves::fecha($fuente->publicado_el->toDateString()).')' : ''));
    }
}

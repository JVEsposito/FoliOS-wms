<?php

namespace App\Comex\Itinerarios;

use App\Comex\Models\ItinerarioFuente;
use App\Comex\Models\ItinerarioSalida;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Consultas sobre los itinerarios publicados: salidas hacia un destino, con el estado de la
 * recepción en este momento y un resumen que explica el resultado (también cuando no hay
 * salidas), y la ficha de destinos con datos. Todo lo calcula FoliOS; no interviene la IA.
 */
class BaseItinerarios
{
    private const TIPOS_VENTANA = ['stacking' => 'Stacking normal', 'late' => 'Late arrival', 'extra_late' => 'Extra late'];

    public function __construct(
        private readonly CatalogoPuertos $puertos,
        private readonly FusionSalidas $fusion,
        private readonly ProyeccionServicios $proyeccion,
    ) {}

    /**
     * Destino pedido por código UN/LOCODE del catálogo o por el nombre publicado en un PDF.
     *
     * @return array{nombre: string, unlocode: ?string, claves: list<string>}
     */
    public function destino(string $valor): array
    {
        $puerto = $this->puertos->porCodigo($valor);
        if ($puerto === null) {
            $reconocido = $this->puertos->reconocer($valor);
            $puerto = $reconocido['codigo'] === null ? null : $this->puertos->porCodigo($reconocido['codigo']);
        }
        $nombre = $puerto['nombre'] ?? trim($valor);

        return [
            'nombre' => $nombre,
            'unlocode' => $puerto['codigo'] ?? null,
            'claves' => collect([$valor, $nombre, preg_replace('/\(.*?\)/', '', $nombre)])->map(fn (string $v): string => Claves::de($v))
                ->filter(fn (string $v): bool => strlen($v) >= 3)->unique()->values()->all(),
        ];
    }

    /**
     * @param  array{nombre: string, unlocode: ?string, claves: list<string>}  $destino
     * @param  list<string>  $puertosFiltro  puertos chilenos de salida; vacío = todos
     */
    public function buscar(array $destino, string $desde, string $hasta, array $puertosFiltro, CarbonImmutable $ahora): array
    {
        $vigentes = $this->fuentesVigentes();
        $directas = $this->salidasVigentes()->whereHas('arribos', fn (Builder $q): Builder => $this->filtroDestino($q, $destino))->get();
        $companeras = $directas->isEmpty() ? collect() : $this->salidasVigentes()
            ->whereIn('nave_clave', $directas->pluck('nave_clave')->unique()->all())->whereNotIn('id', $directas->pluck('id')->all())->get();
        $vistas = collect($this->fusion->fusionar($directas->concat($companeras)))
            ->map(fn (array $v): array => [...$v, 'arribo_destino' => $this->arriboDestino($v, $destino)])
            ->filter(fn (array $v): bool => $v['arribo_destino'] !== null)->values();

        $enFiltro = fn (array $v): bool => $puertosFiltro === [] || in_array($v['puerto_salida'], $puertosFiltro, true);
        $activas = $vistas->filter(fn (array $v): bool => $v['estado'] !== 'cancelada' && $v['zarpe'] !== null);
        $enRango = $activas->filter(fn (array $v): bool => $v['zarpe'] >= $desde && $v['zarpe'] <= $hasta);
        $salidas = $enRango->filter($enFiltro)
            ->map(fn (array $v): array => [...$v, 'recepcion' => $this->recepcion($v, $ahora), 'cortes' => $this->cortes($v['cortes'], $ahora)])
            ->sortBy([['arribo_destino.llegada', 'asc'], ['zarpe', 'asc'], ['nave', 'asc']])->values();
        $semanas = $this->semanas($desde, $hasta);
        $canceladas = $vistas->filter(fn (array $v): bool => $v['estado'] === 'cancelada'
            && ($v['zarpe'] !== null ? $v['zarpe'] >= $desde && $v['zarpe'] <= $hasta : in_array($v['semana'], $semanas, true)));

        $proyectadas = $this->proyeccion->proyectar($activas, $desde, $hasta, $puertosFiltro);
        $resumen = $this->resumen($destino, $desde, $hasta, $puertosFiltro, $salidas, $activas, $enRango, $canceladas, $vigentes, $ahora);
        if ($proyectadas !== []) {
            $resumen[] = ['tipo' => 'info', 'texto' => sprintf(
                'Las fuentes no publican todo el rango: %d %s por el patrón de %s (nave por confirmar). Pide el itinerario nuevo antes de reservar.',
                count($proyectadas), count($proyectadas) === 1 ? 'zarpe estimado' : 'zarpes estimados',
                collect($proyectadas)->pluck('servicio')->unique()->join(', ', ' y '),
            )];
        }

        return [
            'destino' => ['nombre' => $destino['nombre'], 'unlocode' => $destino['unlocode']],
            'desde' => $desde,
            'hasta' => $hasta,
            'puertos' => $puertosFiltro,
            'consultado_at' => $ahora->toIso8601String(),
            'fuentes' => $vigentes->map(fn (ItinerarioFuente $f): array => ['id' => $f->id, 'etiqueta' => $this->fusion->etiqueta($f)])->values()->all(),
            'resumen' => $resumen,
            'salidas' => $salidas->all(),
            'proyectadas' => $proyectadas,
        ];
    }

    /** Destinos con salidas desde hoy en las fuentes vigentes. */
    public function cobertura(CarbonImmutable $ahora): array
    {
        $hoy = $ahora->toDateString();
        $vistas = collect($this->fusion->fusionar($this->salidasVigentes()->where('zarpe', '>=', $hoy)->get()))
            ->filter(fn (array $v): bool => $v['estado'] !== 'cancelada');
        $destinos = [];
        foreach ($vistas as $vista) {
            foreach ($vista['arribos'] as $arribo) {
                $destinos[$arribo['clave']][] = [$vista, $arribo];
            }
        }

        return collect($destinos)->map(function (array $pares, string $clave): array {
            $pares = collect($pares)->sortBy(fn (array $par): string => $par[0]['zarpe'].$par[1]['llegada'])->values();
            [$proxima, $arribo] = $pares->first();
            $transitos = $pares->pluck('1.transito_dias')->filter(fn (?int $d): bool => $d !== null);

            return [
                'clave' => $arribo['unlocode'] ?? $arribo['puerto'],
                'nombre' => $arribo['puerto'],
                'unlocode' => $arribo['unlocode'],
                'salidas' => $pares->count(),
                'puertos_salida' => $pares->countBy(fn (array $par): string => $par[0]['puerto_salida_nombre'])->sortKeys()->sortDesc()->all(),
                'navieras' => $pares->pluck('0.navieras')->flatten()->unique()->values()->all(),
                'transito_min' => $transitos->min(),
                'transito_max' => $transitos->max(),
                'proxima' => ['nave' => $proxima['nave'], 'puerto_salida' => $proxima['puerto_salida_nombre'], 'zarpe' => $proxima['zarpe'], 'llegada' => $arribo['llegada']],
            ];
        })->sortBy(fn (array $d): string => Claves::de($d['nombre']))->values()->all();
    }

    /**
     * Naves con zarpe en el rango según las fuentes vigentes, para sugerirlas al programar un
     * embarque. Una nave puede salir de más de un puerto (por ejemplo, Valparaíso y San Vicente).
     *
     * @return list<array<string, mixed>>
     */
    public function naves(string $desde, string $hasta, ?string $buscar = null, ?CarbonImmutable $ahora = null): array
    {
        $clave = Claves::de($buscar);
        $ahora ??= CarbonImmutable::now(config('app.timezone'));
        $margen = [CarbonImmutable::parse($desde)->subDays(8)->toDateString(), CarbonImmutable::parse($hasta)->addDays(8)->toDateString()];

        return collect($this->fusion->fusionar($this->salidasVigentes()->whereBetween('zarpe', $margen)
            ->when($clave !== '', fn (Builder $q): Builder => $q->where('nave_clave', 'like', '%'.$clave.'%'))->get()))
            ->filter(fn (array $v): bool => $v['estado'] !== 'cancelada' && $v['zarpe'] >= $desde && $v['zarpe'] <= $hasta)
            ->sortBy([['zarpe', 'asc'], ['nave', 'asc']])
            ->map(fn (array $v): array => [
                'nave' => $v['nave'], 'viaje' => $v['viaje'], 'servicio' => $v['servicio'], 'navieras' => $v['navieras'],
                'puerto_salida' => $v['puerto_salida'], 'puerto_salida_nombre' => $v['puerto_salida_nombre'], 'zarpe' => $v['zarpe'],
                'arribos' => collect($v['arribos'])->map(fn (array $a): array => ['puerto' => $a['puerto'], 'unlocode' => $a['unlocode'], 'llegada' => $a['llegada']])->all(),
                'fuentes' => array_column($v['fuentes'], 'etiqueta'),
                'discrepancias' => $v['discrepancias'],
                // Para el calendario de despacho: hasta cuándo recibe el puerto y los cortes documentales.
                'ventanas' => collect($v['ventanas'])->sortBy('hasta')->values()->all(),
                'cortes' => $this->cortes($v['cortes'], $ahora),
                'recepcion' => $this->recepcion($v, $ahora),
            ])->values()->take(300)->all();
    }

    /** @return Builder<ItinerarioSalida> */
    private function salidasVigentes(): Builder
    {
        return ItinerarioSalida::query()->where('vigente', true)->with(['arribos', 'fuente']);
    }

    /** @return Collection<int, ItinerarioFuente> */
    private function fuentesVigentes(): Collection
    {
        return ItinerarioFuente::query()->where('estado', ItinerarioFuente::PUBLICADA)
            ->orderByDesc('publicado_el')->orderByDesc('publicada_at')->get();
    }

    private function filtroDestino(Builder $q, array $destino): Builder
    {
        return $q->where(fn (Builder $q): Builder => $q->whereIn('puerto_clave', $destino['claves'])
            ->when($destino['unlocode'] !== null, fn (Builder $q): Builder => $q->orWhere('unlocode', $destino['unlocode'])));
    }

    private function arriboDestino(array $vista, array $destino): ?array
    {
        return collect($vista['arribos'])->first(fn (array $a): bool => ($destino['unlocode'] !== null && $a['unlocode'] === $destino['unlocode'])
            || in_array(Claves::de($a['puerto']), $destino['claves'], true)
            || ($a['unlocode'] === null && in_array(substr($a['clave'], 2), $destino['claves'], true)));
    }

    /** Estado de la recepción de carga en este momento, según las ventanas de la salida. */
    public function recepcion(array $vista, CarbonImmutable $ahora): array
    {
        $momento = $ahora->format('Y-m-d\TH:i');
        $ventanas = collect($vista['ventanas'])->sortBy('hasta')->values();
        $estimada = $ventanas->contains(fn (array $v): bool => $v['estimada'] ?? false);
        if ($vista['estado'] === 'zarpo' || ($vista['zarpe'] !== null && $vista['zarpe'] < $ahora->toDateString())) {
            return ['estado' => 'zarpo', 'texto' => 'Ya zarpó.', 'estimada' => false];
        }
        if ($ventanas->isEmpty()) {
            return ['estado' => 'sin_datos', 'texto' => 'Stacking por confirmar con la naviera.', 'estimada' => false];
        }
        foreach ($ventanas as $i => $ventana) {
            $nombre = self::TIPOS_VENTANA[$ventana['tipo']];
            if ($ventana['desde'] !== null && $momento < $ventana['desde']) {
                return $i === 0
                    ? ['estado' => 'por_abrir', 'texto' => sprintf('%s abre el %s y cierra el %s.', $nombre, Claves::momento($ventana['desde']), Claves::momento($ventana['hasta'])), 'estimada' => $estimada]
                    : ['estado' => 'entre', 'texto' => sprintf('%s cerrado; %s abre el %s.', self::TIPOS_VENTANA[$ventanas[$i - 1]['tipo']], $nombre, Claves::momento($ventana['desde'])), 'estimada' => $estimada];
            }
            if ($momento <= $ventana['hasta']) {
                return ['estado' => $ventana['tipo'], 'texto' => sprintf('%s abierto hasta el %s.', $nombre, Claves::momento($ventana['hasta'])), 'estimada' => $estimada,
                    'corto' => sprintf('%s hasta %s%s', lcfirst($nombre), Claves::momento($ventana['hasta']), $estimada ? ', estimado' : '')];
            }
        }

        return ['estado' => 'cerrada', 'texto' => sprintf('Recepción cerrada desde el %s.', Claves::momento($ventanas->last()['hasta'])), 'estimada' => $estimada];
    }

    private function cortes(array $cortes, CarbonImmutable $ahora): array
    {
        $momento = $ahora->format('Y-m-d\TH:i');

        return collect($cortes)->map(fn (array $c): array => [...$c, 'vencido' => $c['at'] < $momento])->sortBy('at')->values()->all();
    }

    /** @return list<int> */
    private function semanas(string $desde, string $hasta): array
    {
        $semanas = [];
        for ($dia = CarbonImmutable::parse($desde); $dia->toDateString() <= $hasta; $dia = $dia->addDay()) {
            $semanas[$dia->isoWeek] = $dia->isoWeek;
        }

        return array_values($semanas);
    }

    /**
     * @param  Collection<int, array>  $salidas  en rango y en el filtro, ordenadas por arribo
     * @param  Collection<int, array>  $activas  todas las salidas no canceladas al destino
     * @param  Collection<int, array>  $enRango  en rango, en cualquier puerto
     * @param  Collection<int, array>  $canceladas  canceladas del rango
     * @return list<array{tipo: string, texto: string}>
     */
    private function resumen(array $destino, string $desde, string $hasta, array $filtro, Collection $salidas, Collection $activas, Collection $enRango, Collection $canceladas, Collection $vigentes, CarbonImmutable $ahora): array
    {
        $lineas = [];
        $linea = function (string $tipo, string $texto) use (&$lineas): void {
            $lineas[] = ['tipo' => $tipo, 'texto' => $texto];
        };
        $nombre = $destino['nombre'];
        if ($vigentes->isEmpty()) {
            $linea('alerta', 'Aún no hay itinerarios publicados. Sube los PDF de itinerarios y de stacking en «Fuentes», revísalos y publícalos.');

            return $lineas;
        }
        $rango = sprintf('entre el %s y el %s', Claves::fecha($desde), Claves::fecha($hasta));
        $filtroTexto = $filtro === [] ? '' : ' desde '.collect($filtro)->map(fn (string $p): string => $this->puertos->nombre($p))->join(', ', ' y ');
        if ($activas->isEmpty() && $canceladas->isEmpty()) {
            $destinos = collect($this->cobertura($ahora))->pluck('nombre')->take(12)->join(', ');
            $linea('alerta', sprintf('Ninguna fuente vigente publica arribos a %s.%s', $nombre, $destinos === '' ? '' : ' Destinos con datos: '.$destinos.'.'));

            return $lineas;
        }

        $linea('clave', $salidas->isEmpty()
            ? sprintf('No hay salidas con arribo a %s%s %s.', $nombre, $filtroTexto, $rango)
            : sprintf('%d %s con arribo a %s%s %s.', $salidas->count(), $salidas->count() === 1 ? 'salida' : 'salidas', $nombre, $filtroTexto, $rango));

        $puertos = collect($filtro)->merge($enRango->pluck('puerto_salida'))->merge($canceladas->pluck('puerto_salida'))->unique()->values();
        foreach ($puertos as $puerto) {
            $desdePuerto = $enRango->where('puerto_salida', $puerto)->sortBy('arribo_destino.llegada');
            $puertoNombre = $this->puertos->nombre($puerto);
            $fuera = $filtro !== [] && ! in_array($puerto, $filtro, true) ? ' (fuera de los puertos elegidos)' : '';
            if ($desdePuerto->isNotEmpty()) {
                $primera = $desdePuerto->first();
                $linea($fuera === '' ? 'info' : 'alerta', sprintf('Desde %s%s: %d %s; la que llega primero es %s (zarpe %s, arribo %s).', $puertoNombre, $fuera,
                    $desdePuerto->count(), $desdePuerto->count() === 1 ? 'salida' : 'salidas', $primera['nave'], Claves::fecha($primera['zarpe']), Claves::fecha($primera['arribo_destino']['llegada'])));
            } else {
                $otra = $activas->where('puerto_salida', $puerto)->filter(fn (array $v): bool => $v['zarpe'] > $hasta)->sortBy('zarpe')->first();
                $linea('info', sprintf('Desde %s: no hay salidas con arribo a %s %s en las fuentes vigentes%s', $puertoNombre, $nombre, $rango,
                    $otra === null ? '.' : sprintf('; la siguiente es %s (zarpe %s).', $otra['nave'], Claves::fecha($otra['zarpe']))));
            }
            foreach ($canceladas->where('puerto_salida', $puerto)->groupBy(fn (array $v): string => ($v['servicio'] ?? $v['nave']).' · '.$v['fuentes'][0]['etiqueta']) as $grupo => $lista) {
                $semanas = $lista->pluck('semana')->filter()->sort()->values();
                $linea('info', sprintf('Desde %s, %s figura cancelado%s.', $puertoNombre, $grupo,
                    $semanas->isEmpty() ? '' : ' (semana'.($semanas->count() > 1 ? 's ' : ' ').$semanas->join(', ', ' y ').')'));
            }
        }
        $sinPuerto = collect($this->puertosChilenosConocidos())->diff($puertos)->map(fn (string $p): string => $this->puertos->nombre($p));
        if ($salidas->isNotEmpty() && $sinPuerto->isNotEmpty() && $filtro === []) {
            $linea('info', sprintf('Sin salidas a %s en el rango desde %s.', $nombre, $sinPuerto->join(', ', ' ni ')));
        }

        if ($salidas->isEmpty()) {
            $antes = $activas->filter(fn (array $v): bool => $v['zarpe'] < $desde && ($filtro === [] || in_array($v['puerto_salida'], $filtro, true)))->sortByDesc('zarpe')->first();
            $despues = $activas->filter(fn (array $v): bool => $v['zarpe'] > $hasta && ($filtro === [] || in_array($v['puerto_salida'], $filtro, true)))->sortBy('zarpe')->first();
            foreach (['La salida anterior más cercana' => $antes, 'La siguiente salida' => $despues] as $titulo => $vista) {
                if ($vista !== null) {
                    $linea('info', sprintf('%s es %s desde %s (zarpe %s, arribo %s).', $titulo, $vista['nave'], $vista['puerto_salida_nombre'], Claves::fecha($vista['zarpe']), Claves::fecha($vista['arribo_destino']['llegada'])));
                }
            }

            return $lineas;
        }

        $primera = $salidas->first();
        $linea('clave', sprintf('Llega primero %s desde %s: zarpe %s, arribo %s (%d días).', $primera['nave'], $primera['puerto_salida_nombre'],
            Claves::fecha($primera['zarpe']), Claves::fecha($primera['arribo_destino']['llegada']), $primera['arribo_destino']['transito_dias']));
        if (($par = $this->zarpaDespuesLlegaAntes($salidas)) !== null) {
            [$rapida, $lenta] = $par;
            $linea('clave', sprintf('%s zarpa %s después que %s y llega %s antes (%s contra %s).', $rapida['nave'],
                $this->dias(Claves::dias($lenta['zarpe'], $rapida['zarpe'])), $lenta['nave'],
                $this->dias(Claves::dias($rapida['arribo_destino']['llegada'], $lenta['arribo_destino']['llegada'])),
                Claves::fecha($rapida['arribo_destino']['llegada']), Claves::fecha($lenta['arribo_destino']['llegada'])));
        }
        $abiertas = $salidas->filter(fn (array $v): bool => in_array($v['recepcion']['estado'], array_keys(self::TIPOS_VENTANA), true));
        if ($abiertas->isNotEmpty()) {
            $linea('clave', 'Reciben carga ahora: '.$abiertas->take(4)->map(fn (array $v): string => sprintf('%s (%s)', $v['nave'], $v['recepcion']['corto']))->join('; ').'.');
        } else {
            $proxima = $salidas->filter(fn (array $v): bool => $v['recepcion']['estado'] === 'por_abrir')->sortBy(fn (array $v): string => $v['ventanas'][0]['desde'] ?? '')->first();
            $linea('info', 'Ninguna salida del rango recibe carga en este momento'.($proxima === null ? '.' : sprintf('; la próxima en abrir es %s: %s', $proxima['nave'], lcfirst($proxima['recepcion']['texto']))));
        }
        $vencidos = $salidas->filter(fn (array $v): bool => in_array($v['recepcion']['estado'], array_keys(self::TIPOS_VENTANA), true)
            && collect($v['cortes'])->contains(fn (array $c): bool => $c['vencido'] && $this->corteAplica($c['alcance'], $destino)));
        foreach ($vencidos as $vista) {
            $corte = collect($vista['cortes'])->last(fn (array $c): bool => $c['vencido'] && $this->corteAplica($c['alcance'], $destino));
            $linea('alerta', sprintf('%s todavía recibe carga, pero el corte documental «%s» venció el %s.', $vista['nave'], $corte['alcance'], Claves::momento($corte['at'])));
        }
        $conDiferencias = $salidas->filter(fn (array $v): bool => $v['discrepancias'] !== []);
        if ($conDiferencias->isNotEmpty()) {
            $linea('alerta', sprintf('%d %s datos distintos entre fuentes (%s): confírmalos con la naviera antes de reservar.', $conDiferencias->count(),
                $conDiferencias->count() === 1 ? 'salida tiene' : 'salidas tienen', $conDiferencias->pluck('nave')->join(', ')));
        }

        return $lineas;
    }

    /** El par en que una salida zarpa después que otra y llega antes, con la mayor ganancia. */
    private function zarpaDespuesLlegaAntes(Collection $salidas): ?array
    {
        $mejor = null;
        $ganancia = 0;
        foreach ($salidas as $a) {
            foreach ($salidas as $b) {
                $dias = Claves::dias($a['arribo_destino']['llegada'], $b['arribo_destino']['llegada']);
                if ($a['zarpe'] > $b['zarpe'] && $dias > $ganancia) {
                    [$mejor, $ganancia] = [[$a, $b], $dias];
                }
            }
        }

        return $mejor;
    }

    /** Un corte «China» aplica a destinos en China; «Hong Kong», a Hong Kong; uno general, a todos. */
    private function corteAplica(string $alcance, array $destino): bool
    {
        $alcance = Claves::de($alcance);
        $pais = substr((string) $destino['unlocode'], 0, 2);

        return match (true) {
            str_contains($alcance, 'HONGKONG') => $pais === 'HK',
            str_contains($alcance, 'CHINA') => $pais === 'CN',
            str_contains($alcance, 'OTROS') => ! in_array($pais, ['CN', 'HK'], true),
            default => in_array($alcance, ['GENERAL', 'DOCUMENTAL'], true) || collect($destino['claves'])->contains(fn (string $c): bool => str_contains($alcance, $c)),
        };
    }

    private function dias(int $dias): string
    {
        return $dias === 1 ? '1 día' : $dias.' días';
    }

    /** @return list<string> */
    private function puertosChilenosConocidos(): array
    {
        return ItinerarioSalida::query()->where('vigente', true)->distinct()->orderBy('puerto_salida')->pluck('puerto_salida')->all();
    }
}

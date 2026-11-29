<?php

namespace App\Comex\Itinerarios;

use DateTimeImmutable;
use Illuminate\Support\Str;

/**
 * Convierte lo leído de un PDF (o lo corregido en la revisión) en datos de itinerario y anota
 * los problemas. Un error impide publicar; un aviso se muestra pero no bloquea. Los errores
 * típicos de los cuadros, como un año mal escrito, se detectan aquí y nunca se corrigen solos.
 */
class NormalizadorItinerario
{
    public const TIPOS = ['itinerario', 'stacking'];

    public const ESTADOS = ['programada', 'zarpo', 'cancelada'];

    public const VENTANAS = ['stacking', 'late', 'extra_late'];

    public const MAX_SALIDAS = 400;

    /** Ningún tránsito de fruta desde Chile pasa de este número de días: si pasa, el año está mal. */
    public const TRANSITO_MAXIMO = 80;

    private const DIAS = ['LUNES' => 1, 'MARTES' => 2, 'MIERCOLES' => 3, 'JUEVES' => 4, 'VIERNES' => 5, 'SABADO' => 6, 'DOMINGO' => 7];

    /** @var list<array{nivel: string, salida: ?int, campo: string, mensaje: string}> */
    private array $problemas = [];

    public function __construct(private readonly CatalogoPuertos $puertos) {}

    /**
     * @param  array<string, mixed>  $entrada
     * @return array{datos: array<string, mixed>, problemas: list<array{nivel: string, salida: ?int, campo: string, mensaje: string}>}
     */
    public function normalizar(array $entrada): array
    {
        $this->problemas = [];
        $emisor = $this->texto($entrada['emisor'] ?? null, 80);
        if ($emisor === null) {
            $this->error(null, 'emisor', 'Indica quién emite el documento (por ejemplo, Surlogística o AGL360).');
        }
        $publicado = $this->fecha($entrada['publicado_el'] ?? null);
        $reglas = collect(is_array($entrada['reglas'] ?? null) ? array_values($entrada['reglas']) : [])
            ->map(fn (mixed $regla): ?array => $this->regla($regla))->filter()->values()->all();

        $filas = is_array($entrada['salidas'] ?? null) ? array_values($entrada['salidas']) : [];
        if (count($filas) > self::MAX_SALIDAS) {
            $this->aviso(null, 'salidas', sprintf('El documento trae %d salidas; se conservan las primeras %d.', count($filas), self::MAX_SALIDAS));
            $filas = array_slice($filas, 0, self::MAX_SALIDAS);
        }
        $salidas = [];
        foreach ($filas as $i => $fila) {
            $salidas[] = $this->salida(is_array($fila) ? $fila : [], $i, $publicado, $reglas);
        }
        if ($salidas === []) {
            $this->error(null, 'salidas', 'No hay salidas para publicar. Revisa la lectura o agrega las salidas a mano.');
        }
        $this->repetidas($salidas);
        $zarpes = collect($salidas)->pluck('zarpe')->filter()->sort()->values();

        return [
            'datos' => [
                'emisor' => $emisor,
                'tipo' => in_array($entrada['tipo'] ?? null, self::TIPOS, true) ? $entrada['tipo'] : 'itinerario',
                'titulo' => $this->texto($entrada['titulo'] ?? null, 200),
                'version_documento' => $this->texto($entrada['version_documento'] ?? null, 40),
                'publicado_el' => $publicado,
                'salidas' => $salidas,
                'reglas' => $reglas,
                'notas' => $this->notas($entrada['notas'] ?? null, 20),
                'zarpe_desde' => $zarpes->first(),
                'zarpe_hasta' => $zarpes->last(),
            ],
            'problemas' => $this->problemas,
        ];
    }

    /** @param  list<array<string, mixed>>  $reglas */
    private function salida(array $fila, int $i, ?string $publicado, array $reglas): array
    {
        $nave = $this->texto(preg_replace('/\s*\([^)]*\)\s*$/', '', (string) ($fila['nave'] ?? '')), 140);
        $nave = $nave === null ? null : Str::upper($nave);
        $viaje = $this->texto(preg_replace('/^\s*VIAJE\s*/i', '', (string) ($fila['viaje'] ?? '')), 40);
        $estado = in_array($fila['estado'] ?? null, self::ESTADOS, true) ? $fila['estado'] : 'programada';
        if ($nave === null && $estado === 'cancelada') {
            $nave = 'SIN NAVE ASIGNADA';
        } elseif ($nave === null) {
            $this->error($i, 'nave', 'Falta el nombre de la nave.');
        }
        $puertoLeido = $this->texto($fila['puerto_salida'] ?? null, 80);
        $puerto = $this->puertos->puertoChileno($puertoLeido);
        if ($puerto === null) {
            $this->error($i, 'puerto_salida', sprintf('El puerto de salida «%s» no es un puerto chileno del catálogo (por ejemplo, CLSAI o CLVAP).', $puertoLeido ?? 'vacío'));
        }
        $zarpe = $this->fecha($fila['zarpe'] ?? null);
        if ($zarpe === null && $estado !== 'cancelada') {
            $this->error($i, 'zarpe', 'Falta la fecha de zarpe.');
        }
        if ($zarpe !== null && $publicado !== null) {
            $dias = Claves::dias($publicado, $zarpe);
            if ($dias < -120 || $dias > 240) {
                $this->aviso($i, 'zarpe', sprintf('El zarpe %s está lejos de la fecha del documento (%s): revisa el año.', $zarpe, $publicado));
            }
        }
        $semana = filter_var($fila['semana'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 53]]);
        $salida = [
            'servicio' => $this->texto($fila['servicio'] ?? null, 120),
            'navieras' => array_slice($this->notas($fila['navieras'] ?? null, 6, 60), 0, 6),
            'nave' => $nave ?? '',
            'viaje' => $viaje === null ? null : Str::upper($viaje),
            'semana' => $semana === false ? null : $semana,
            'puerto_salida' => $puerto ?? ($puertoLeido ?? ''),
            'zarpe' => $zarpe,
            'estado' => $estado,
            'arribos' => $this->arribos($fila['arribos'] ?? null, $i, $zarpe, $estado === 'cancelada'),
            'ventanas' => $this->ventanas($fila['ventanas'] ?? null, $i, $zarpe),
            'cortes' => $this->cortes($fila['cortes'] ?? null, $i),
            'notas' => $this->notas($fila['notas'] ?? null, 10),
        ];
        if ($salida['arribos'] === [] && $estado !== 'cancelada') {
            $this->aviso($i, 'arribos', 'La salida no tiene arribos: no aparecerá en las búsquedas por destino.');
        }
        if ($salida['ventanas'] === [] && $zarpe !== null && $estado !== 'cancelada' && $puerto !== null) {
            foreach ($reglas as $regla) {
                $mismoServicio = $regla['servicio'] === null || Claves::de($regla['servicio']) === Claves::de($salida['servicio']);
                if ($mismoServicio && ($regla['puerto_salida'] === null || $regla['puerto_salida'] === $puerto)) {
                    $salida['ventanas'][] = ReglasStacking::ventana($zarpe, $regla);
                }
            }
        }

        return $salida;
    }

    /** @return list<array{puerto: string, unlocode: ?string, llegada: ?string, transito_dias: ?int}> */
    private function arribos(mixed $lista, int $i, ?string $zarpe, bool $cancelada): array
    {
        $arribos = [];
        foreach (is_array($lista) ? array_slice(array_values($lista), 0, 12) : [] as $arribo) {
            if (! is_array($arribo)) {
                continue;
            }
            $puerto = $this->texto($arribo['puerto'] ?? null, 140);
            if ($puerto === null) {
                $this->error($i, 'arribos', 'Un arribo no indica el puerto.');

                continue;
            }
            $reconocido = $this->puertos->reconocer($puerto, $this->texto($arribo['unlocode'] ?? null, 10));
            $llegada = $this->fecha($arribo['llegada'] ?? null);
            $transito = filter_var($arribo['transito_dias'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 365]]);
            if ($llegada === null) {
                if (! $cancelada) {
                    $this->error($i, 'arribos', sprintf('Falta la fecha de arribo a %s.', $puerto));
                }
            } elseif ($zarpe !== null) {
                $dias = Claves::dias($zarpe, $llegada);
                if ($dias < 0) {
                    $this->error($i, 'arribos', sprintf('El arribo a %s (%s) es anterior al zarpe (%s): revisa el año o la fecha.', $puerto, $llegada, $zarpe));
                } elseif ($dias > self::TRANSITO_MAXIMO) {
                    $this->error($i, 'arribos', sprintf('Tránsito de %d días a %s (zarpe %s, arribo %s): revisa el año.', $dias, $puerto, $zarpe, $llegada));
                } elseif ($transito !== false && $transito !== null && abs($transito - $dias) > 7) {
                    $this->aviso($i, 'arribos', sprintf('El documento indica %d días de tránsito a %s y las fechas dan %d.', $transito, $puerto, $dias));
                }
            }
            if ($reconocido['codigo'] === null) {
                $this->aviso($i, 'arribos', sprintf('«%s» no está en el catálogo de puertos: se buscará por su nombre.', $puerto));
            }
            $arribos[] = ['puerto' => $puerto, 'unlocode' => $reconocido['codigo'], 'llegada' => $llegada, 'transito_dias' => $transito === false ? null : $transito];
        }

        return $arribos;
    }

    /** @return list<array{tipo: string, desde: ?string, hasta: string, nota: ?string, estimada: false}> */
    private function ventanas(mixed $lista, int $i, ?string $zarpe): array
    {
        $ventanas = [];
        foreach (is_array($lista) ? array_slice(array_values($lista), 0, 8) : [] as $ventana) {
            if (! is_array($ventana) || ($ventana['estimada'] ?? false) === true) {
                continue;
            }
            $tipo = in_array($ventana['tipo'] ?? null, self::VENTANAS, true) ? $ventana['tipo'] : null;
            $desde = $this->momento($ventana['desde'] ?? null);
            $hasta = $this->momento($ventana['hasta'] ?? null);
            if ($tipo === null || $hasta === null) {
                $this->aviso($i, 'ventanas', 'Una ventana de recepción no indica su tipo o su cierre y no se consideró.');

                continue;
            }
            if ($desde !== null && $desde >= $hasta) {
                $this->error($i, 'ventanas', sprintf('La ventana %s abre (%s) después de cerrar (%s).', str_replace('_', ' ', $tipo), $desde, $hasta));
            }
            if ($zarpe !== null && substr($hasta, 0, 10) > $zarpe) {
                $this->aviso($i, 'ventanas', sprintf('La ventana %s cierra después del zarpe (%s).', str_replace('_', ' ', $tipo), $zarpe));
            }
            $ventanas[] = ['tipo' => $tipo, 'desde' => $desde, 'hasta' => $hasta, 'nota' => $this->texto($ventana['nota'] ?? null, 200), 'estimada' => false];
        }

        return collect($ventanas)->sortBy('hasta')->values()->all();
    }

    /** @return list<array{alcance: string, at: string, nota: ?string}> */
    private function cortes(mixed $lista, int $i): array
    {
        $cortes = [];
        foreach (is_array($lista) ? array_slice(array_values($lista), 0, 8) : [] as $corte) {
            $at = is_array($corte) ? $this->momento($corte['at'] ?? null) : null;
            if ($at === null) {
                $this->aviso($i, 'cortes', 'Un corte documental no indica fecha y hora y no se consideró.');

                continue;
            }
            $cortes[] = ['alcance' => $this->texto($corte['alcance'] ?? null, 80) ?? 'General', 'at' => $at, 'nota' => $this->texto($corte['nota'] ?? null, 200)];
        }

        return $cortes;
    }

    /** @return array{servicio: ?string, puerto_salida: ?string, tipo: string, desde_dia: int, desde_hora: string, hasta_dia: int, hasta_hora: string, nota: ?string}|null */
    private function regla(mixed $regla): ?array
    {
        if (! is_array($regla)) {
            return null;
        }
        $tipo = in_array($regla['tipo'] ?? null, self::VENTANAS, true) ? $regla['tipo'] : null;
        $desde = $this->dia($regla['desde_dia'] ?? null);
        $hasta = $this->dia($regla['hasta_dia'] ?? null);
        $horas = [$this->hora($regla['desde_hora'] ?? null), $this->hora($regla['hasta_hora'] ?? null)];
        if ($tipo === null || $desde === null || $hasta === null || in_array(null, $horas, true)) {
            $this->aviso(null, 'reglas', sprintf('Una regla semanal de recepción%s está incompleta y no se usará.',
                is_string($regla['servicio'] ?? null) ? ' del servicio '.$regla['servicio'] : ''));

            return null;
        }
        $puertoLeido = $this->texto($regla['puerto_salida'] ?? null, 80);

        return [
            'servicio' => $this->texto($regla['servicio'] ?? null, 120),
            'puerto_salida' => $puertoLeido === null ? null : $this->puertos->puertoChileno($puertoLeido),
            'tipo' => $tipo,
            'desde_dia' => $desde,
            'desde_hora' => $horas[0],
            'hasta_dia' => $hasta,
            'hasta_hora' => $horas[1],
            'nota' => $this->texto($regla['nota'] ?? null, 200),
        ];
    }

    /** @param  list<array<string, mixed>>  $salidas */
    private function repetidas(array $salidas): void
    {
        $vistas = [];
        foreach ($salidas as $i => $salida) {
            if ($salida['zarpe'] === null || $salida['nave'] === '') {
                continue;
            }
            $clave = Claves::de($salida['nave']).'|'.$salida['puerto_salida'].'|'.$salida['zarpe'];
            if (isset($vistas[$clave])) {
                $this->aviso($i, 'nave', sprintf('%s desde %s el %s está repetida (fila %d).', $salida['nave'], $salida['puerto_salida'], $salida['zarpe'], $vistas[$clave] + 1));
            }
            $vistas[$clave] ??= $i;
        }
    }

    private function dia(mixed $valor): ?int
    {
        if (is_int($valor) || (is_string($valor) && ctype_digit($valor))) {
            $dia = (int) $valor;

            return $dia >= 1 && $dia <= 7 ? $dia : null;
        }

        return self::DIAS[Claves::de(is_string($valor) ? $valor : '')] ?? null;
    }

    private function hora(mixed $valor): ?string
    {
        return is_string($valor) && preg_match('/^([01]?\d|2[0-3])[:.]([0-5]\d)$/', trim($valor), $m)
            ? sprintf('%02d:%s', (int) $m[1], $m[2]) : null;
    }

    private function fecha(mixed $valor): ?string
    {
        if (! is_string($valor)) {
            return null;
        }
        $fecha = DateTimeImmutable::createFromFormat('!Y-m-d', trim($valor));

        return $fecha && $fecha->format('Y-m-d') === trim($valor) ? trim($valor) : null;
    }

    private function momento(mixed $valor): ?string
    {
        if (! is_string($valor)) {
            return null;
        }
        $valor = str_replace(' ', 'T', trim($valor));
        $momento = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', substr($valor, 0, 16));

        return $momento && $momento->format('Y-m-d\TH:i') === substr($valor, 0, 16) ? substr($valor, 0, 16) : null;
    }

    private function texto(mixed $valor, int $largo): ?string
    {
        if (! is_string($valor) && ! is_int($valor)) {
            return null;
        }
        $texto = Str::squish((string) $valor);

        return $texto === '' ? null : mb_substr($texto, 0, $largo);
    }

    /** @return list<string> */
    private function notas(mixed $valor, int $maximo, int $largo = 300): array
    {
        $lista = is_string($valor) ? [$valor] : (is_array($valor) ? array_values($valor) : []);

        return collect($lista)->map(fn (mixed $nota): ?string => $this->texto($nota, $largo))->filter()->unique()->take($maximo)->values()->all();
    }

    private function error(?int $salida, string $campo, string $mensaje): void
    {
        $this->problemas[] = ['nivel' => 'error', 'salida' => $salida, 'campo' => $campo, 'mensaje' => $mensaje];
    }

    private function aviso(?int $salida, string $campo, string $mensaje): void
    {
        $this->problemas[] = ['nivel' => 'aviso', 'salida' => $salida, 'campo' => $campo, 'mensaje' => $mensaje];
    }
}

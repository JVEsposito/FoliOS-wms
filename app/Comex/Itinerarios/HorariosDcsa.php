<?php

namespace App\Comex\Itinerarios;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Cliente del estándar DCSA Commercial Schedules 1.0 (`GET /v1/vessel-schedules`) que
 * publican las navieras adheridas (Maersk, MSC, CMA CGM, Hapag-Lloyd, ONE, Evergreen, Yang
 * Ming, HMM, ZIM, PIL). Pide las naves que recalan en cada puerto chileno configurado y las
 * convierte al mismo formato que la lectura de un PDF, para que pasen por la misma revisión
 * de FoliOS (fechas, tránsitos y puertos) antes de publicarse.
 *
 * Cada naviera entrega credenciales propias: la conexión indica la URL base (terminada en
 * /v1), el encabezado de la clave y encabezados adicionales si los pide.
 */
class HorariosDcsa
{
    private const PAGINAS_MAXIMAS = 10;

    private const ARRIBOS_MAXIMOS = 12;

    /** Prioridad de las marcas de tiempo: real, estimada y luego planificada. */
    private const CLASIFICACION = ['ACT' => 0, 'EST' => 1, 'PLN' => 2];

    public function __construct(private readonly CatalogoPuertos $puertos) {}

    /**
     * @param  array{nombre: string, url: string, encabezado?: ?string, clave?: ?string, extra?: array<string, string>}  $conexion
     * @return list<array<string, mixed>> horarios de servicio tal como los entrega la naviera
     */
    public function consultar(array $conexion, string $puerto, string $desde, string $hasta): array
    {
        $encabezados = array_filter([...($conexion['extra'] ?? []), ...(filled($conexion['encabezado'] ?? null) ? [$conexion['encabezado'] => (string) ($conexion['clave'] ?? '')] : [])],
            fn ($valor): bool => $valor !== '');
        $parametros = ['UNLocationCode' => $puerto, 'startDate' => $desde, 'endDate' => $hasta, 'limit' => 100];
        $servicios = [];
        for ($pagina = 0; $pagina < self::PAGINAS_MAXIMAS; $pagina++) {
            try {
                $respuesta = Http::withHeaders($encabezados)->acceptJson()->timeout(30)->retry(2, 1000, throw: false)
                    ->get(rtrim($conexion['url'], '/').'/vessel-schedules', $parametros)->throw();
            } catch (RequestException $e) {
                throw new RuntimeException(sprintf('%s respondió %d al pedir %s.', $conexion['nombre'], $e->response->status(), $puerto), previous: $e);
            }
            $cuerpo = $respuesta->json();
            if (! is_array($cuerpo) || ! array_is_list($cuerpo)) {
                throw new RuntimeException(sprintf('%s no entregó una lista de horarios para %s.', $conexion['nombre'], $puerto));
            }
            array_push($servicios, ...$cuerpo);
            $cursor = $respuesta->header('Next-Page-Cursor');
            if ($cursor === '' || $cuerpo === []) {
                break;
            }
            $parametros = ['cursor' => $cursor];
        }

        return $servicios;
    }

    /**
     * Convierte los horarios al formato de entrada de NormalizadorItinerario: una salida por
     * nave y puerto chileno con zarpe en el rango, y sus recaladas siguientes como arribos.
     *
     * @param  list<array<string, mixed>>  $servicios
     * @param  list<string>  $puertos  UN/LOCODE chilenos consultados
     */
    public function convertir(string $naviera, array $servicios, array $puertos, string $desde, string $hasta, CarbonImmutable $ahora): array
    {
        $salidas = [];
        foreach ($servicios as $servicio) {
            foreach ((array) ($servicio['vesselSchedules'] ?? []) as $nave) {
                $llamadas = array_values((array) ($nave['transportCalls'] ?? []));
                foreach ($llamadas as $i => $llamada) {
                    $puerto = strtoupper((string) ($llamada['location']['UNLocationCode'] ?? ''));
                    $zarpe = $this->momento($llamada, 'DEPA');
                    if (! in_array($puerto, $puertos, true) || $zarpe === null || $zarpe < $desde || $zarpe > $hasta.'T23:59') {
                        continue;
                    }
                    $arribos = [];
                    foreach (array_slice($llamadas, $i + 1) as $siguiente) {
                        $destino = strtoupper((string) ($siguiente['location']['UNLocationCode'] ?? ''));
                        $llegada = $this->momento($siguiente, 'ARRI');
                        if ($destino === '' || str_starts_with($destino, 'CL') || $llegada === null) {
                            continue;
                        }
                        $nombre = $this->puertos->nombre($destino);
                        $arribos[] = [
                            'puerto' => $nombre !== $destino ? $nombre : (string) ($siguiente['location']['locationName'] ?? $destino),
                            'unlocode' => $destino,
                            'llegada' => substr($llegada, 0, 10),
                        ];
                        if (count($arribos) >= self::ARRIBOS_MAXIMOS) {
                            break;
                        }
                    }
                    $salidas[implode('|', [Claves::de($nave['vesselName'] ?? ''), $puerto, substr($zarpe, 0, 10)])] = [
                        'servicio' => $servicio['carrierServiceName'] ?? $servicio['carrierServiceCode'] ?? null,
                        'navieras' => [$naviera],
                        'nave' => mb_strtoupper(trim((string) ($nave['vesselName'] ?? ''))) ?: null,
                        'viaje' => $llamada['carrierExportVoyageNumber'] ?? $llamada['universalExportVoyageReference'] ?? null,
                        'puerto_salida' => $puerto,
                        'zarpe' => substr($zarpe, 0, 10),
                        'estado' => $this->tiene($llamada, 'DEPA', 'ACT') ? 'zarpo' : 'programada',
                        'arribos' => $arribos,
                        'notas' => array_values(array_filter([
                            ($nave['isDummyVessel'] ?? false) ? 'Nave por confirmar según la naviera.' : null,
                            filled($nave['vesselIMONumber'] ?? null) ? 'IMO '.$nave['vesselIMONumber'] : null,
                        ])),
                    ];
                }
            }
        }

        return [
            'emisor' => $naviera.' API',
            'tipo' => 'itinerario',
            'titulo' => sprintf('Horarios %s por API (DCSA)', $naviera),
            'version_documento' => $ahora->format('Y-m-d H:i'),
            'publicado_el' => $ahora->toDateString(),
            'salidas' => array_values(collect($salidas)->sortBy([['zarpe', 'asc'], ['nave', 'asc']])->all()),
            'reglas' => [],
        ];
    }

    /** Fecha y hora local (Y-m-d\TH:i) de la marca más confiable del tipo pedido. */
    private function momento(array $llamada, string $tipo): ?string
    {
        $marca = collect((array) ($llamada['timestamps'] ?? []))
            ->filter(fn ($t): bool => is_array($t) && ($t['eventTypeCode'] ?? null) === $tipo && filled($t['eventDateTime'] ?? null))
            ->sortBy(fn (array $t): int => self::CLASIFICACION[$t['eventClassifierCode'] ?? 'PLN'] ?? 3)
            ->first();
        if ($marca === null) {
            return null;
        }

        return CarbonImmutable::parse($marca['eventDateTime'])->setTimezone('America/Santiago')->format('Y-m-d\TH:i');
    }

    private function tiene(array $llamada, string $tipo, string $clasificacion): bool
    {
        return collect((array) ($llamada['timestamps'] ?? []))->contains(fn ($t): bool => is_array($t)
            && ($t['eventTypeCode'] ?? null) === $tipo && ($t['eventClassifierCode'] ?? null) === $clasificacion);
    }
}

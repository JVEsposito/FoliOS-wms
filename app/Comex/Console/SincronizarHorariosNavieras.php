<?php

namespace App\Comex\Console;

use App\Comex\Itinerarios\FuentesItinerario;
use App\Comex\Itinerarios\HorariosDcsa;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Trae los horarios de las navieras conectadas por API (DCSA Commercial Schedules) y los
 * publica como una fuente más de la base de itinerarios. Sin conexiones configuradas no hace
 * nada. Una naviera que falla no detiene a las demás.
 */
class SincronizarHorariosNavieras extends Command
{
    protected $signature = 'comex:horarios-navieras {--naviera= : Solo la conexión con este nombre}';

    protected $description = 'Sincroniza los itinerarios de las navieras con API DCSA Commercial Schedules';

    public function handle(HorariosDcsa $dcsa, FuentesItinerario $fuentes): int
    {
        $config = config('comex.itinerarios.navieras_api');
        $conexiones = collect($config['conexiones'])->filter(fn ($c): bool => is_array($c) && filled($c['nombre'] ?? null) && filled($c['url'] ?? null))
            ->when($this->option('naviera'), fn ($c, string $nombre) => $c->filter(fn (array $x): bool => mb_strtolower($x['nombre']) === mb_strtolower($nombre)))
            ->values();
        if ($conexiones->isEmpty()) {
            $this->info('No hay navieras conectadas por API (COMEX_NAVIERAS_API).');

            return self::SUCCESS;
        }
        $usuario = User::query()->where('email', (string) $config['usuario'])->where('activo', true)->first();
        if ($usuario === null || ! $usuario->can('gestionar-comercial-comex')) {
            $this->error('Falta un usuario activo que gestione Comex comercial (COMEX_NAVIERAS_API_USUARIO).');

            return self::FAILURE;
        }

        $ahora = CarbonImmutable::now('America/Santiago');
        $desde = $ahora->toDateString();
        $hasta = $ahora->addDays(max(7, (int) $config['dias']))->toDateString();
        $fallas = 0;
        foreach ($conexiones as $conexion) {
            try {
                $servicios = [];
                foreach ($config['puertos'] as $puerto) {
                    array_push($servicios, ...$dcsa->consultar($conexion, $puerto, $desde, $hasta));
                }
                $entrada = $dcsa->convertir($conexion['nombre'], $servicios, $config['puertos'], $desde, $hasta, $ahora);
                $respaldo = (string) json_encode(['naviera' => $conexion['nombre'], 'puertos' => $config['puertos'], 'desde' => $desde, 'hasta' => $hasta, 'horarios' => $servicios],
                    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                $resultado = $fuentes->registrarDesdeApi($entrada, $respaldo, sprintf('%s-api-%s.json', $conexion['nombre'], $ahora->format('Y-m-d-Hi')), $usuario);
                $estado = match (true) {
                    $resultado['existente'] => 'sin cambios',
                    $resultado['publicada'] => 'publicada',
                    default => 'en revisión (tiene errores o no trajo salidas)',
                };
                $this->info(sprintf('%s: %d salidas, %s.', $conexion['nombre'], count($entrada['salidas']), $estado));
            } catch (Throwable $e) {
                $fallas++;
                Log::warning('No se pudieron sincronizar los horarios de una naviera', ['naviera' => $conexion['nombre'], 'error' => $e->getMessage()]);
                $this->error(sprintf('%s: %s', $conexion['nombre'], $e->getMessage()));
            }
        }

        return $fallas === $conexiones->count() ? self::FAILURE : self::SUCCESS;
    }
}

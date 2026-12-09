<?php

namespace App\Services\MateriaPrima;

use App\Models\Temporada;
use App\Services\Jornadas\CalendarioOperativo;
use App\Services\Romana\ConsultaRecepcionesRomana;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class InformeRecepcionesGlobal
{
    private const FILAS_POR_PAGINA = 50;

    public function __construct(
        private readonly ConsultaRecepcionesRomana $recepciones,
        private readonly CalendarioOperativo $calendario,
    ) {}

    public function generar(Temporada $temporada, string $desde, string $hasta, ?int $pagina = null): array
    {
        [$inicio, $fin] = $this->calendario->rango($desde, $hasta);
        $consulta = $this->recepciones->fruta($temporada->id)
            ->where('r.ingreso_at', '>=', $inicio)->where('r.ingreso_at', '<', $fin)
            ->leftJoin('clientes as c', 'c.id', '=', 'r.cliente_id');

        // Resumen y detalle deben corresponder al mismo corte, incluso si Romana cierra un camión.
        return DB::transaction(function () use ($consulta, $temporada, $desde, $hasta, $inicio, $fin, $pagina): array {
            $resumen = (clone $consulta)->groupBy('r.cliente_id')->select('r.cliente_id')
                ->selectRaw('MAX(COALESCE(c.codigo, r.cliente_codigo_snapshot)) as codigo')
                ->selectRaw('MAX(COALESCE(c.nombre, r.cliente_nombre_snapshot)) as nombre')
                ->selectRaw('COUNT(*) as recepciones, COALESCE(SUM(r.peso_neto), 0) as kilos')
                ->get()->map(fn (object $fila): array => [
                    'cliente_id' => $fila->cliente_id, 'codigo' => $fila->codigo,
                    'cliente' => $fila->nombre ?: 'Cliente sin nombre',
                    'recepciones' => (int) $fila->recepciones,
                    'gramos' => (int) round((float) $fila->kilos * 1000),
                ])->sort(fn (array $a, array $b): int => ($b['gramos'] <=> $a['gramos'])
                    ?: strnatcasecmp($a['cliente'], $b['cliente']) ?: strcmp($a['cliente_id'], $b['cliente_id']))->values();
            $gramos = $resumen->sum('gramos');
            $cantidad = $resumen->sum('recepciones');
            $detalle = (clone $consulta)->select([
                'r.id', 'r.numero_recepcion', 'r.numero_guia_despacho', 'r.ingreso_at', 'r.peso_neto',
            ])->selectRaw('COALESCE(c.nombre, r.cliente_nombre_snapshot) as cliente')
                ->orderBy('r.ingreso_at')->orderBy('r.id');
            if ($pagina !== null) {
                $detalle->forPage($pagina, self::FILAS_POR_PAGINA);
            }
            $filas = $detalle->get();
            $guias = DB::table('guias_recepcion_romana')->whereIn('recepcion_romana_id', $filas->pluck('id'))
                ->orderBy('secuencia')->orderBy('id')->get(['recepcion_romana_id', 'numero_guia_despacho'])
                ->groupBy('recepcion_romana_id');

            return [
                'alcance' => 'global',
                'planta' => config('oficina.planta'),
                'temporada' => $temporada->only(['codigo', 'nombre']),
                'periodo' => [
                    'desde' => $desde, 'hasta' => $hasta, 'zona_horaria' => $this->calendario->zona(),
                    'inicio_at' => $inicio->toAtomString(), 'fin_exclusivo_at' => $fin->toAtomString(),
                ],
                'generado_at' => CarbonImmutable::now($this->calendario->zona())->toAtomString(),
                'totales' => ['recepciones' => $cantidad, 'clientes' => $resumen->count(), 'kilos_netos' => $gramos / 1000],
                'resumen' => $resumen->map(function (array $fila) use ($gramos): array {
                    $fila['kilos'] = $fila['gramos'] / 1000;
                    $fila['participacion'] = $gramos > 0 ? round(100 * $fila['gramos'] / $gramos, 2) : 0;
                    unset($fila['gramos']);

                    return $fila;
                })->all(),
                'detalle' => $filas->map(fn (object $fila): array => [
                    'fecha' => CarbonImmutable::parse($fila->ingreso_at, 'UTC')->setTimezone($this->calendario->zona())->format('Y-m-d H:i'),
                    'recepcion' => $fila->numero_recepcion, 'cliente' => $fila->cliente ?: 'Cliente sin nombre',
                    'guia' => $guias->get($fila->id)?->pluck('numero_guia_despacho')->implode(' · ') ?: $fila->numero_guia_despacho,
                    'kilos' => round((float) $fila->peso_neto, 3),
                ])->all(),
                'paginacion' => [
                    'pagina' => $pagina ?? 1, 'paginas' => max(1, (int) ceil($cantidad / self::FILAS_POR_PAGINA)), 'total' => $cantidad,
                ],
            ];
        });
    }
}

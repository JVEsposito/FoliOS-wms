<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\MateriaPrima\GeneradorInformeRecepcionesGlobalPdf;
use App\Services\MateriaPrima\InformeRecepcionesGlobal;
use App\Services\Temporadas\ServicioTemporadaActiva;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class InformeRecepcionesGlobalController extends Controller
{
    public function __construct(
        private readonly ServicioTemporadaActiva $temporadas,
        private readonly InformeRecepcionesGlobal $informe,
    ) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->consultar($request, true)])
            ->header('Cache-Control', 'no-store, private');
    }

    public function pdf(Request $request, GeneradorInformeRecepcionesGlobalPdf $pdf): Response
    {
        $informe = $this->consultar($request, false);
        $periodo = $informe['periodo'];
        $nombre = 'recepciones-global-'.$periodo['desde'];
        if ($periodo['desde'] !== $periodo['hasta']) {
            $nombre .= '_'.$periodo['hasta'];
        }

        return response($pdf->generar($informe), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$nombre.'.pdf"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    private function consultar(Request $request, bool $paginar): array
    {
        $datos = $request->validate([
            'desde' => ['required', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:desde'],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
        ]);
        $temporada = $this->temporadas->buscar() ?? abort(404, 'No hay una temporada activa.');

        return $this->informe->generar($temporada, $datos['desde'], $datos['hasta'] ?? $datos['desde'],
            $paginar ? (int) ($datos['page'] ?? 1) : null);
    }
}

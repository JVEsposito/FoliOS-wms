<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Camara;
use App\Models\LoteMateriaPrima;
use App\Services\MateriaPrima\ServicioPlanoCamaraMp;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Plano de estiba de cámaras MP: columnas de bins por lote, sugerencia y aviso de tapado. */
class PlanoCamaraMpController extends Controller
{
    public function camaras(ServicioPlanoCamaraMp $servicio): JsonResponse
    {
        return response()->json(['data' => $servicio->camaras()]);
    }

    public function plano(Camara $camara, ServicioPlanoCamaraMp $servicio): JsonResponse
    {
        return response()->json(['data' => $servicio->plano($camara)]);
    }

    public function sugerencia(Request $request, LoteMateriaPrima $loteMateriaPrima, ServicioPlanoCamaraMp $servicio): JsonResponse
    {
        $banda = $request->validate(['banda' => ['nullable', 'integer', 'min:1', 'max:40']])['banda'] ?? null;

        return response()->json(['data' => $servicio->sugerir($loteMateriaPrima, $banda !== null ? (int) $banda : null)]);
    }

    public function ubicar(Request $request, LoteMateriaPrima $loteMateriaPrima, ServicioPlanoCamaraMp $servicio): JsonResponse
    {
        return response()->json(['data' => $servicio->ubicar($loteMateriaPrima, $this->validar($request), $request->user())]);
    }

    public function reubicar(Request $request, LoteMateriaPrima $loteMateriaPrima, ServicioPlanoCamaraMp $servicio): JsonResponse
    {
        return response()->json(['data' => $servicio->ubicar($loteMateriaPrima, $this->validar($request), $request->user(), reubicar: true)]);
    }

    private function validar(Request $request): array
    {
        return $request->validate([
            'operacion_id' => ['required', 'uuid'],
            'columnas' => ['required', 'array', 'min:1', 'max:60'],
            'columnas.*.posicion_id' => ['required', 'uuid'],
            'columnas.*.bins' => ['required', 'integer', 'min:1', 'max:30'],
            'confirmar_tapado' => ['sometimes', 'boolean'],
        ]);
    }
}

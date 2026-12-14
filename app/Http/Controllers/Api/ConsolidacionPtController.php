<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Existencias\ConsolidacionPt;
use App\Services\Existencias\CortePlantaPt;
use App\Services\Temporadas\ServicioTemporadaActiva;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ConsolidacionPtController extends Controller
{
    private const ALCANCE = [
        'lectura_id' => ['required', 'uuid'],
        'cliente' => ['required', 'string', 'max:50'],
        'bodega' => ['required', 'string', 'max:501'],
        'temporada_origen' => ['required', 'string', 'max:30'],
    ];

    public function alcances(CortePlantaPt $corte): JsonResponse
    {
        return $this->respuesta(DB::transaction(fn () => $corte->alcances()));
    }

    public function index(Request $request, ConsolidacionPt $servicio): JsonResponse
    {
        $datos = $request->validate(self::ALCANCE);

        return $this->respuesta(DB::transaction(fn () => $servicio->comparar($datos, $request->user())));
    }

    public function aplicar(Request $request, ConsolidacionPt $servicio): JsonResponse
    {
        $datos = $request->validate([
            ...self::ALCANCE,
            'operacion_id' => ['required', 'uuid'],
            'confirmado' => ['required', 'accepted'],
            'salida_verificada' => ['sometimes', 'boolean'],
            'motivo' => ['required', 'string', 'min:10', 'max:500'],
            'seleccion' => ['required', 'array', 'list', 'min:1', 'max:50'],
            'seleccion.*' => ['required', 'array:numero,firma'],
            'seleccion.*.numero' => ['required', 'string', 'distinct:ignore_case', 'max:50'],
            'seleccion.*.firma' => ['required', 'string', 'size:64'],
        ]);
        $servicio->aplicar($datos, $request->user());

        return $this->respuesta(['message' => 'Se registraron '.count($datos['seleccion']).' folios en el historial de consolidación.']);
    }

    public function historial(ServicioTemporadaActiva $temporadas): JsonResponse
    {
        $pagina = DB::table('consolidaciones_pt as c')->join('users as u', 'u.id', '=', 'c.user_id')
            ->where('c.temporada_id', $temporadas->obtener()->id)
            ->orderByDesc('c.id')
            ->paginate(25, ['c.numero', 'c.accion', 'c.antes', 'c.despues', 'c.planta', 'u.name as usuario',
                'c.motivo', 'c.cliente', 'c.bodega', 'c.temporada_origen', 'c.created_at', 'c.operacion_id',
                'c.lectura_id', 'c.leida_at'])
            ->through(fn ($fila) => [...(array) $fila,
                'created_at' => CarbonImmutable::parse($fila->created_at, 'UTC')->toAtomString(),
                'leida_at' => CarbonImmutable::parse($fila->leida_at, 'UTC')->toAtomString()]);

        return $this->respuesta($pagina);
    }

    private function respuesta(mixed $datos): JsonResponse
    {
        return response()->json($datos)->header('Cache-Control', 'private, no-store');
    }
}

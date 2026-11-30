<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Cargas\RevisionCargaOperacional;
use App\Services\Operacion\TableroDespacho;
use App\Services\Temporadas\ServicioTemporadaActiva;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Calendario de despacho y pantalla de oficina. Responde 304 mientras no cambien las
 * cargas ni los embarques del rango, para que una pantalla siempre encendida no cargue
 * la base cada 15 segundos.
 */
class TableroDespachoController extends Controller
{
    public function __invoke(Request $request, TableroDespacho $tablero, RevisionCargaOperacional $revision): Response
    {
        Gate::authorize('consultar-cargas-operacion');
        $zona = config('app.timezone');
        $ahora = CarbonImmutable::now($zona);
        $datos = $request->validate([
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:desde'],
        ]);
        $desde = CarbonImmutable::parse($datos['desde'] ?? $ahora->toDateString(), $zona)->startOfDay();
        $hasta = CarbonImmutable::parse($datos['hasta'] ?? $desde->addDay()->toDateString(), $zona)->startOfDay();
        if ($desde->diffInDays($hasta) > 31) {
            throw ValidationException::withMessages(['hasta' => 'El tablero de despacho muestra hasta 32 días por vez.']);
        }
        $temporada = app(ServicioTemporadaActiva::class)->buscar() ?? abort(404);

        $etag = 'tablero-despacho-v1-'.sha1(implode('|', [
            $revision->calcular(), $temporada->id, $desde->toDateString(), $hasta->toDateString(),
            $ahora->toDateString(), $tablero->firma($temporada, $desde, $hasta),
        ]));
        $respuesta = response()->json();
        $respuesta->setEtag($etag);
        $respuesta->setPrivate();
        $respuesta->headers->addCacheControlDirective('no-cache');
        $respuesta->setVary('Authorization');
        $respuesta->headers->set('Access-Control-Expose-Headers', 'ETag');
        if ($respuesta->isNotModified($request)) {
            return $respuesta;
        }

        return $respuesta->setData($tablero->obtener($temporada, $desde, $hasta, $ahora));
    }
}

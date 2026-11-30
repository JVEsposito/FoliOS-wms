<?php

namespace App\Comex\Http\Controllers;

use App\Comex\Itinerarios\BaseItinerarios;
use App\Comex\Itinerarios\FuentesItinerario;
use App\Comex\Itinerarios\NormalizadorItinerario;
use App\Comex\Itinerarios\ServiciosItinerario;
use App\Comex\Models\ItinerarioFuente;
use App\Http\Controllers\Controller;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Base de itinerarios de Comex: fuentes PDF, revisión, publicación y consultas (docs/COMEX.md). */
final class ItinerariosController extends Controller
{
    public function salidas(Request $request, BaseItinerarios $base): JsonResponse
    {
        $datos = $request->validate([
            'destino' => ['required', 'string', 'max:100'],
            'desde' => ['required', 'date_format:Y-m-d'],
            'hasta' => ['required', 'date_format:Y-m-d', 'after_or_equal:desde'],
            'puertos' => ['sometimes', 'array', 'list', 'max:10'],
            'puertos.*' => ['required', 'distinct', 'regex:/^CL[A-Z0-9]{3}$/'],
        ]);
        if (CarbonImmutable::parse($datos['hasta'])->isAfter(CarbonImmutable::parse($datos['desde'])->addDays(92))) {
            throw ValidationException::withMessages(['hasta' => 'Consulta un rango de hasta 93 días.']);
        }

        return response()->json(['data' => $base->buscar($base->destino($datos['destino']), $datos['desde'], $datos['hasta'],
            $datos['puertos'] ?? [], CarbonImmutable::now('America/Santiago'))]);
    }

    public function naves(Request $request, BaseItinerarios $base): JsonResponse
    {
        $datos = $request->validate([
            'desde' => ['required', 'date_format:Y-m-d'],
            'hasta' => ['required', 'date_format:Y-m-d', 'after_or_equal:desde'],
            'buscar' => ['nullable', 'string', 'max:100'],
        ]);
        if (CarbonImmutable::parse($datos['hasta'])->isAfter(CarbonImmutable::parse($datos['desde'])->addDays(92))) {
            throw ValidationException::withMessages(['hasta' => 'Consulta un rango de hasta 93 días.']);
        }

        return response()->json(['data' => $base->naves($datos['desde'], $datos['hasta'], $datos['buscar'] ?? null)]);
    }

    public function cobertura(BaseItinerarios $base): JsonResponse
    {
        return response()->json(['data' => $base->cobertura(CarbonImmutable::now('America/Santiago'))]);
    }

    /** Puntualidad y frescura por servicio, y naves de los embarques de la planta cruzadas con las fuentes. */
    public function servicios(ServiciosItinerario $servicios): JsonResponse
    {
        $ahora = CarbonImmutable::now('America/Santiago');

        return response()->json(['data' => [
            'consultado_at' => $ahora->toIso8601String(),
            'servicios' => $servicios->servicios($ahora),
            'planta' => $servicios->planta($ahora->subDays(7)->toDateString(), $ahora->addDays(45)->toDateString()),
        ]]);
    }

    public function fuentes(Request $request, FuentesItinerario $fuentes): JsonResponse
    {
        $datos = $request->validate(['estado' => ['nullable', 'in:vigentes,todas']]);
        $pagina = ItinerarioFuente::query()
            ->when(($datos['estado'] ?? 'vigentes') === 'vigentes', fn ($q) => $q->whereIn('estado', [ItinerarioFuente::SIN_LECTURA, ItinerarioFuente::BORRADOR, ItinerarioFuente::PUBLICADA]))
            ->latest()->paginate(25);
        $pagina->setCollection($pagina->getCollection()->map(fn (ItinerarioFuente $f): array => $fuentes->presentar($f)));

        return response()->json(['data' => $pagina]);
    }

    public function fuente(ItinerarioFuente $fuente, FuentesItinerario $fuentes): JsonResponse
    {
        return response()->json(['data' => $fuentes->presentar($fuente, completo: true)]);
    }

    public function archivo(ItinerarioFuente $fuente): StreamedResponse
    {
        $tipo = str_ends_with($fuente->archivo_ruta, '.json') ? 'application/json' : 'application/pdf';

        return Storage::disk('local')->download($fuente->archivo_ruta, $fuente->archivo_nombre, ['Content-Type' => $tipo]);
    }

    public function subir(Request $request, FuentesItinerario $fuentes): JsonResponse
    {
        $request->validate(['archivo' => ['required', 'file', 'mimetypes:application/pdf', 'max:'.intdiv((int) config('comex.bytes_maximos_archivo'), 1024)]]);
        ['fuente' => $fuente, 'existente' => $existente] = $fuentes->subir($request->file('archivo'), $request->user());

        return response()->json(['data' => $fuentes->presentar($fuente, completo: true), 'existente' => $existente], $existente ? 200 : 201);
    }

    public function guardar(Request $request, ItinerarioFuente $fuente, FuentesItinerario $fuentes): JsonResponse
    {
        $datos = $request->validate([
            'version' => ['required', 'integer', 'min:1'],
            'datos' => ['required', 'array'],
            'datos.salidas' => ['present', 'array', 'list', 'max:'.NormalizadorItinerario::MAX_SALIDAS],
            'datos.reglas' => ['sometimes', 'array', 'list', 'max:40'],
        ]);

        // validate() devuelve solo las claves con regla: los datos completos los revisa el normalizador.
        return response()->json(['data' => $fuentes->presentar($fuentes->guardar($fuente, (array) $request->input('datos'), $datos['version'], $request->user()), completo: true)]);
    }

    public function leer(Request $request, ItinerarioFuente $fuente, FuentesItinerario $fuentes): JsonResponse
    {
        $datos = $request->validate(['version' => ['required', 'integer', 'min:1']]);

        return response()->json(['data' => $fuentes->presentar($fuentes->leer($fuente, $datos['version'], $request->user()), completo: true)]);
    }

    public function publicar(Request $request, ItinerarioFuente $fuente, FuentesItinerario $fuentes): JsonResponse
    {
        $datos = $request->validate(['version' => ['required', 'integer', 'min:1']]);

        return response()->json(['data' => $fuentes->presentar($fuentes->publicar($fuente, $datos['version'], $request->user()), completo: true)]);
    }

    public function baja(Request $request, ItinerarioFuente $fuente, FuentesItinerario $fuentes): JsonResponse
    {
        $datos = $request->validate(['version' => ['required', 'integer', 'min:1'], 'motivo' => ['required', 'string', 'min:10', 'max:1000']]);

        return response()->json(['data' => $fuentes->presentar($fuentes->darDeBaja($fuente, $datos['motivo'], $datos['version']), completo: true)]);
    }
}

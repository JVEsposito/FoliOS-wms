<?php

namespace App\Comex\Http\Controllers;

use App\Comex\Itinerarios\BaseItinerarios;
use App\Comex\Itinerarios\BusquedaItinerarioEnLinea;
use App\Comex\Itinerarios\Claves;
use App\Comex\Itinerarios\FuentesItinerario;
use App\Comex\Itinerarios\IngresoManualItinerario;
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

    /** Busca en línea una nave de la planta sin itinerario y la agrega a la base. */
    public function buscarNaveEnLinea(Request $request, BusquedaItinerarioEnLinea $busqueda, FuentesItinerario $fuentes): JsonResponse
    {
        $datos = $request->validate([
            'nave' => ['required', 'string', 'min:3', 'max:80'],
            'puerto' => ['nullable', 'regex:/^CL[A-Z0-9]{3}$/'],
            'fecha' => ['required', 'date_format:Y-m-d'],
        ]);
        $resultado = $busqueda->nave($datos['nave'], $datos['puerto'] ?? null, $datos['fecha'], $request->user());

        return $this->registrarEnLinea($resultado, $fuentes, $request, 'nave-'.Claves::de($datos['nave']));
    }

    /** Busca en línea salidas a un destino que la base no tiene y las agrega. */
    public function buscarDestinoEnLinea(Request $request, BaseItinerarios $base, BusquedaItinerarioEnLinea $busqueda, FuentesItinerario $fuentes): JsonResponse
    {
        $datos = $request->validate([
            'destino' => ['required', 'string', 'max:100'],
            'desde' => ['required', 'date_format:Y-m-d'],
            'hasta' => ['required', 'date_format:Y-m-d', 'after_or_equal:desde'],
            'puertos' => ['sometimes', 'array', 'list', 'max:10'],
            'puertos.*' => ['required', 'distinct', 'regex:/^CL[A-Z0-9]{3}$/'],
        ]);
        if (CarbonImmutable::parse($datos['hasta'])->isAfter(CarbonImmutable::parse($datos['desde'])->addDays(62))) {
            throw ValidationException::withMessages(['hasta' => 'La búsqueda en línea cubre hasta 63 días.']);
        }
        $destino = $base->destino($datos['destino']);
        $resultado = $busqueda->destino(['nombre' => $destino['nombre'], 'unlocode' => $destino['unlocode']], $datos['desde'], $datos['hasta'], $datos['puertos'] ?? [], $request->user());

        return $this->registrarEnLinea($resultado, $fuentes, $request, 'destino-'.Claves::de($destino['nombre']));
    }

    /**
     * Lo encontrado queda como fuente «En línea · …». Se publica si viene de navieras,
     * terminales o puertos y pasa la revisión; si viene de páginas de seguimiento de naves o
     * tiene errores, queda en revisión. La respuesta explica qué páginas se revisaron.
     */
    private function registrarEnLinea(array $resultado, FuentesItinerario $fuentes, Request $request, string $nombre): JsonResponse
    {
        $salidas = count($resultado['entrada']['salidas']);
        $diagnostico = [
            'paginas' => $resultado['respaldo']['paginas'],
            'nota' => $resultado['respaldo']['nota'],
            'fuentes_web' => $resultado['respaldo']['fuentes'],
        ];
        if ($salidas === 0) {
            $revisadas = count($resultado['respaldo']['paginas']);

            return response()->json(['data' => [...$diagnostico, 'salidas' => 0, 'publicada' => false, 'fuente' => null,
                'mensaje' => $revisadas === 0
                    ? 'La búsqueda no encontró páginas sobre esta consulta. Regístrala a mano con lo que confirme la naviera.'
                    : sprintf('Se revisaron %d página%s, pero ninguna publica fechas utilizables. Regístrala a mano con lo que confirme la naviera.', $revisadas, $revisadas === 1 ? '' : 's'),
            ]]);
        }
        $registro = $fuentes->registrarEstructurada($resultado['entrada'], (string) json_encode($resultado['respaldo'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            sprintf('en-linea-%s-%s.json', mb_strtolower($nombre), now()->format('Ymd-Hi')), $request->user(), 'web', 'Búsqueda en línea', $this->modeloBusqueda(),
            publicar: $resultado['oficial']);
        $plural = $salidas === 1 ? '' : 's';

        return response()->json(['data' => [...$diagnostico,
            'salidas' => $salidas,
            'publicada' => $registro['publicada'],
            'fuente' => $fuentes->presentar($registro['fuente']),
            'mensaje' => match (true) {
                $registro['publicada'] => sprintf('%d salida%s encontrada%s en páginas de la naviera o del puerto y agregada%s a la base.', $salidas, $plural, $plural, $plural),
                ! $resultado['oficial'] => sprintf('%d salida%s encontrada%s en páginas de seguimiento de naves: revísala%s y publícala%s en Fuentes.', $salidas, $plural, $plural, $plural === '' ? '' : 's', $plural === '' ? '' : 's'),
                default => 'Lo encontrado tiene datos por revisar: quedó en Fuentes para que lo revises antes de publicarlo.',
            },
        ]]);
    }

    private function modeloBusqueda(): string
    {
        return 'web-'.(config('comex.itinerarios.modelo_en_linea') ?: config('asistente.anthropic.modelo'));
    }

    /** Salida escrita a mano, campo por campo, con lo que confirmó la naviera o el forwarder. */
    public function registrarManual(Request $request, IngresoManualItinerario $ingreso): JsonResponse
    {
        $datos = $request->validate([
            'informado_por' => ['required', 'string', 'min:2', 'max:80'],
            'nave' => ['required', 'string', 'min:2', 'max:80'],
            'viaje' => ['nullable', 'string', 'max:40'],
            'naviera' => ['nullable', 'string', 'max:80'],
            'servicio' => ['nullable', 'string', 'max:80'],
            'puerto_salida' => ['required', 'regex:/^CL[A-Z0-9]{3}$/'],
            'zarpe' => ['required', 'date_format:Y-m-d'],
            'stacking_desde' => ['nullable', 'date_format:Y-m-d\TH:i'],
            'stacking_hasta' => ['nullable', 'date_format:Y-m-d\TH:i', 'required_with:stacking_desde'],
            'corte_documental' => ['nullable', 'date_format:Y-m-d\TH:i'],
            'destinos' => ['sometimes', 'array', 'max:12'],
            'destinos.*.puerto' => ['required', 'string', 'min:2', 'max:80'],
            'destinos.*.llegada' => ['required', 'date_format:Y-m-d'],
            'nota' => ['nullable', 'string', 'max:300'],
        ], [
            'stacking_hasta.required_with' => 'Indica también cuándo cierra la recepción.',
            'destinos.*.llegada.required' => 'Indica la fecha de llegada de cada destino.',
            'destinos.*.puerto.required' => 'Indica el puerto de cada destino.',
        ]);

        return response()->json(['data' => $ingreso->registrar($datos, $request->user())], 201);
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

<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Folio;
use App\Models\ImpresionEtiquetaCaja;
use App\Models\PerfilImpresionEtiqueta;
use App\Models\PersonalAccessToken;
use App\Models\PlantillaEtiquetaCaja;
use App\Services\EtiquetasCaja\CamposEtiquetaCaja;
use App\Services\EtiquetasCaja\DisenoCajaExportacion;
use App\Services\EtiquetasCaja\GeneradorEtiquetaCajaNlbl;
use App\Services\EtiquetasCaja\ServicioCamposEtiquetaCaja;
use App\Services\EtiquetasCaja\ServicioImpresionEtiquetaCaja;
use App\Services\Temporadas\ServicioTemporadaActiva;
use App\Services\Validacion\ServicioEtiquetasPt;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class EtiquetaCajaController extends Controller
{
    public function plantillas(): JsonResponse
    {
        $plantillas = PlantillaEtiquetaCaja::query()->with('cliente:id,codigo,nombre')->orderByDesc('activo')->orderBy('nombre')->get();

        return response()->json([
            'data' => $plantillas->map(fn (PlantillaEtiquetaCaja $p): array => $this->plantilla($p)),
            'campos' => array_map(fn (string $clave): array => [
                'clave' => $clave, 'etiqueta' => CamposEtiquetaCaja::ETIQUETAS[$clave],
                'de_plantilla' => in_array($clave, CamposEtiquetaCaja::CAMPOS_PLANTILLA, true),
            ], CamposEtiquetaCaja::CAMPOS),
        ]);
    }

    /** Perfiles de impresora activos; NiceLabel usa su driver y la tablet solo ofrece los ZPL para la impresión IP. */
    public function perfiles(): JsonResponse
    {
        return response()->json(['data' => PerfilImpresionEtiqueta::query()->where('activo', true)
            ->orderByDesc('predeterminado')->orderBy('nombre')->get()
            ->map(fn (PerfilImpresionEtiqueta $p): array => [
                'id' => $p->id, 'codigo' => $p->codigo, 'nombre' => $p->nombre, 'fabricante' => $p->fabricante, 'modelo' => $p->modelo,
                'lenguaje' => $p->lenguaje, 'dpi' => (int) $p->dpi, 'ancho_mm' => (float) $p->ancho_mm, 'alto_mm' => (float) $p->alto_mm,
                'orientacion' => $p->orientacion, 'predeterminado' => (bool) $p->predeterminado,
            ])]);
    }

    /** Elementos del diseño con los campos editados, para dibujar la vista previa sin imprimir. */
    public function vistaPrevia(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'diseno' => ['required', Rule::in(['caja_exportacion'])],
            'campos' => ['present', 'array'],
            'campos.*' => ['nullable', 'string', 'max:80'],
        ], ['diseno.in' => 'El diseño no existe.', 'campos.*.max' => 'Cada dato admite hasta 80 caracteres.']);
        $diseno = new DisenoCajaExportacion;

        return response()->json(['data' => [
            'ancho_mm' => $diseno::ANCHO_MM, 'alto_mm' => $diseno::ALTO_MM, 'elementos' => $diseno->elementos($datos['campos']),
        ]]);
    }

    public function crearPlantilla(Request $request): JsonResponse
    {
        $datos = $this->validarPlantilla($request);
        $plantilla = PlantillaEtiquetaCaja::create([...$datos, 'diseno' => 'caja_exportacion', 'activo' => $datos['activo'] ?? true,
            'valores' => CamposEtiquetaCaja::completarPlantilla($datos['valores'] ?? []), 'actualizado_por_user_id' => $request->user()->id]);

        return response()->json(['data' => $this->plantilla($plantilla->load('cliente'))], 201);
    }

    public function actualizarPlantilla(Request $request, PlantillaEtiquetaCaja $plantilla): JsonResponse
    {
        $datos = $this->validarPlantilla($request, $plantilla);
        $plantilla->update([...$datos, 'valores' => CamposEtiquetaCaja::completarPlantilla($datos['valores'] ?? []),
            'actualizado_por_user_id' => $request->user()->id]);

        return response()->json(['data' => $this->plantilla($plantilla->refresh()->load('cliente'))]);
    }

    public function folios(Request $request, ServicioEtiquetasPt $etiquetas, ServicioTemporadaActiva $temporadas): JsonResponse
    {
        $datos = $request->validate(['folio' => ['required', 'string', 'max:40']], ['folio.required' => 'Escribe el número de folio.']);
        $folios = $etiquetas->consulta()->where('temporada_id', $temporadas->buscar()?->id)
            ->where('numero_folio', trim($datos['folio']))->limit(20)->get();

        return response()->json(['data' => $folios->map(fn (Folio $folio): array => [
            'id' => $folio->id, 'numero_folio' => (string) $folio->numero_folio, 'tipo_bulto' => $folio->tipo_bulto->value,
            'cliente' => $folio->exportadora, 'variedad' => $folio->variedad, 'calibre' => $folio->calibre,
            'cantidad_cajas' => (int) ($folio->datos_externos['cantidad_cajas'] ?? 0), 'estado_operacional' => $folio->estado_operacional->value,
        ])]);
    }

    public function borrador(Request $request, Folio $folio, ServicioEtiquetasPt $etiquetas, ServicioCamposEtiquetaCaja $campos): JsonResponse
    {
        $datos = $request->validate(['plantilla_id' => ['required', 'uuid']], ['plantilla_id.required' => 'Elige una plantilla.']);
        if (! $etiquetas->consulta()->whereKey($folio->id)->exists()) {
            throw new DomainException('El folio no está disponible para etiquetar.');
        }
        $plantilla = PlantillaEtiquetaCaja::query()->where('activo', true)->findOrFail($datos['plantilla_id']);

        return response()->json(['data' => $campos->borrador($folio, $plantilla)]);
    }

    public function imprimir(Request $request, ServicioImpresionEtiquetaCaja $servicio): JsonResponse
    {
        [$impresion, $zpl, $creada] = $servicio->generar($request->all(), $request->user(), $this->dispositivoId($request));

        return response()->json(['data' => $this->impresion($impresion->load(['usuario', 'folio'])), 'zpl' => $zpl], $creada ? 201 : 200);
    }

    public function historial(Request $request): JsonResponse
    {
        $datos = $request->validate(['folio_id' => ['nullable', 'uuid']]);
        $impresiones = ImpresionEtiquetaCaja::query()->with(['usuario', 'folio'])
            ->when($datos['folio_id'] ?? null, fn ($q, $id) => $q->where('folio_id', $id))
            ->latest()->limit(50)->get();

        return response()->json(['data' => $impresiones->map(fn (ImpresionEtiquetaCaja $i): array => $this->impresion($i))]);
    }

    /** La tablet informa si el ZPL llegó a la impresora por IP; el historial lo muestra. */
    public function resultado(Request $request, ImpresionEtiquetaCaja $impresion): JsonResponse
    {
        $datos = $request->validate([
            'resultado' => ['required', Rule::in(['enviado', 'fallido'])],
            'mensaje' => ['nullable', 'string', 'max:255'],
        ], ['resultado.in' => 'El resultado debe ser enviado o fallido.']);
        $impresion->update(['resultado_envio' => $datos['resultado'],
            'mensaje_envio' => $datos['resultado'] === 'fallido' ? ($datos['mensaje'] ?? null) : null]);

        return response()->json(['data' => $this->impresion($impresion->load(['usuario', 'folio']))]);
    }

    /** Descarga una generación en NiceLabel (.nlbl, como Bodega) o ZPL, siempre desde su snapshot. */
    public function archivo(Request $request, ImpresionEtiquetaCaja $impresion, ServicioImpresionEtiquetaCaja $servicio, GeneradorEtiquetaCajaNlbl $nicelabel): Response
    {
        $formato = $request->validate(['formato' => ['required', Rule::in(['nlbl', 'zpl'])]],
            ['formato.in' => 'El archivo puede ser NiceLabel (nlbl) o ZPL.', 'formato.required' => 'Elige el archivo: NiceLabel o ZPL.'])['formato'];
        if ($formato === 'zpl') {
            return $this->zpl($impresion, $servicio);
        }
        $numero = preg_replace('/[^A-Za-z0-9_-]/', '', (string) $impresion->folio?->numero_folio) ?: 'folio';

        return response($nicelabel->generar($impresion->etiquetas, $impresion->perfil_snapshot, $numero), 200, [
            'Content-Type' => 'application/octet-stream',
            'Content-Disposition' => "attachment; filename=\"etiquetas-caja-{$numero}.nlbl\"",
        ]);
    }

    public function zpl(ImpresionEtiquetaCaja $impresion, ServicioImpresionEtiquetaCaja $servicio): Response
    {
        $numero = preg_replace('/[^A-Za-z0-9_-]/', '', (string) $impresion->folio?->numero_folio) ?: 'folio';

        return response($servicio->zpl($impresion), 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"etiquetas-caja-{$numero}.zpl\"",
        ]);
    }

    /** El dispositivo viene del token de la tablet, nunca de un dato que envíe el cliente. */
    private function dispositivoId(Request $request): ?string
    {
        $token = $request->user()?->currentAccessToken();

        return $token instanceof PersonalAccessToken ? $token->dispositivo_id : null;
    }

    private function validarPlantilla(Request $request, ?PlantillaEtiquetaCaja $plantilla = null): array
    {
        $datos = $request->validate([
            'codigo' => ['required', 'string', 'max:40', 'regex:/^[A-Z0-9_-]+$/i', Rule::unique('plantillas_etiqueta_caja', 'codigo')->ignore($plantilla?->id)],
            'nombre' => ['required', 'string', 'max:120'],
            'cliente_id' => ['nullable', 'uuid', Rule::exists('clientes', 'id')],
            'activo' => ['sometimes', 'boolean'],
            'valores' => ['sometimes', 'array'],
            'valores.*' => ['nullable', 'string', 'max:80'],
        ], [
            'codigo.required' => 'Escribe un código.', 'codigo.unique' => 'Ya existe una plantilla con ese código.',
            'codigo.regex' => 'El código usa letras, números, guion o guion bajo.', 'nombre.required' => 'Escribe un nombre.',
            'cliente_id.exists' => 'El cliente no existe.', 'valores.*.max' => 'Cada valor admite hasta 80 caracteres.',
        ]);
        $ajenas = array_diff(array_keys($datos['valores'] ?? []), CamposEtiquetaCaja::CAMPOS_PLANTILLA);
        if ($ajenas !== []) {
            throw ValidationException::withMessages([
                'valores' => 'La plantilla solo guarda datos fijos; no '.implode(', ', $ajenas).'.',
            ]);
        }
        $datos['codigo'] = mb_strtoupper($datos['codigo']);

        return $datos;
    }

    private function plantilla(PlantillaEtiquetaCaja $p): array
    {
        return [
            'id' => $p->id, 'codigo' => $p->codigo, 'nombre' => $p->nombre, 'diseno' => $p->diseno, 'activo' => $p->activo,
            'cliente' => $p->cliente ? ['id' => $p->cliente->id, 'codigo' => $p->cliente->codigo, 'nombre' => $p->cliente->nombre] : null,
            'valores' => CamposEtiquetaCaja::completarPlantilla($p->valores ?? []),
            'actualizado_at' => $p->updated_at?->toAtomString(),
        ];
    }

    private function impresion(ImpresionEtiquetaCaja $i): array
    {
        return [
            'id' => $i->id, 'operacion_id' => $i->operacion_id, 'folio_id' => $i->folio_id, 'numero_folio' => (string) $i->folio?->numero_folio,
            'plantilla' => $i->plantilla_snapshot, 'perfil' => $i->perfil_snapshot, 'total_etiquetas' => $i->total_etiquetas,
            'motivo_reimpresion' => $i->motivo_reimpresion, 'usuario' => $i->usuario?->name,
            'etiquetas' => array_map(fn (array $e): array => [
                'indice' => $e['indice'], 'cantidad' => $e['cantidad'], 'campos' => $e['campos'], 'corregidos' => $e['corregidos'],
                'originales' => array_intersect_key($e['originales'], array_flip($e['corregidos'])),
            ], $i->etiquetas),
            'resultado_envio' => $i->resultado_envio, 'mensaje_envio' => $i->mensaje_envio, 'created_at' => $i->created_at?->toAtomString(),
        ];
    }
}

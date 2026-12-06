<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Cliente;
use App\Models\TransferenciaClientePt;
use App\Services\Autorizacion\AlcanceOperacionalUsuario;
use App\Services\Frigorifico\ServicioTransferenciaClientePt;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Transferencia de folios PT completos entre clientes (Oficina › Frigorífico). */
class TransferenciaClientePtController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'cliente_id' => ['nullable', 'uuid'],
            'folio' => ['nullable', 'string', 'max:100'],
            'pagina' => ['nullable', 'integer', 'min:1'],
        ]);
        $pagina = TransferenciaClientePt::query()
            ->with(['clienteOrigen:id,codigo,nombre', 'clienteDestino:id,codigo,nombre', 'usuario:id,name', 'folios:id,transferencia_id,folio_id,numero_folio,exportadora_anterior,cajas'])
            ->when($datos['cliente_id'] ?? null, fn ($q, string $cliente) => $q->where(fn ($q) => $q->where('cliente_origen_id', $cliente)->orWhere('cliente_destino_id', $cliente)))
            ->when($datos['folio'] ?? null, fn ($q, string $folio) => $q->whereHas('folios', fn ($q) => $q->where('numero_folio', 'like', '%'.trim($folio).'%')))
            ->orderByDesc('transferida_at')->orderByDesc('codigo')
            ->paginate(25, page: $datos['pagina'] ?? 1);

        return response()->json([
            'data' => $pagina->items(),
            'meta' => ['total' => $pagina->total(), 'pagina' => $pagina->currentPage(), 'paginas' => $pagina->lastPage()],
            'permisos' => ['transferir' => app(AlcanceOperacionalUsuario::class)->puedeResolverComercialmenteCarga($request->user())],
        ]);
    }

    public function opciones(): JsonResponse
    {
        return response()->json(['data' => [
            'clientes' => Cliente::query()->where('activo', true)->orderBy('nombre')->get(['id', 'codigo', 'nombre']),
            'maximo_folios' => ServicioTransferenciaClientePt::MAXIMO_FOLIOS,
        ]]);
    }

    public function revisar(Request $request, ServicioTransferenciaClientePt $servicio): JsonResponse
    {
        return response()->json(['data' => $servicio->revisar($this->validar($request, false), $request->user())]);
    }

    public function store(Request $request, ServicioTransferenciaClientePt $servicio): JsonResponse
    {
        $transferencia = $servicio->transferir($this->validar($request, true), $request->user());

        return response()->json(['data' => $transferencia], $transferencia->wasRecentlyCreated ? 201 : 200);
    }

    /** @return array<string, mixed> */
    private function validar(Request $request, bool $confirmar): array
    {
        return $request->validate([
            'cliente_origen_id' => ['required', 'uuid', 'different:cliente_destino_id'],
            'cliente_destino_id' => ['required', 'uuid'],
            'folios' => ['required', 'array', 'min:1', 'max:'.ServicioTransferenciaClientePt::MAXIMO_FOLIOS],
            'folios.*' => ['required', 'string', 'max:100', 'distinct:ignore_case'],
            ...($confirmar ? [
                'operacion_id' => ['required', 'uuid'],
                'motivo' => ['required', 'string', 'min:10', 'max:500'],
                'referencia' => ['nullable', 'string', 'max:150'],
            ] : []),
        ]);
    }
}

<?php

namespace App\Services\RecepcionFrutaEmbalada;

use App\Models\ArticuloValidacion;
use App\Models\Cliente;
use App\Models\ClienteValidacion;
use App\Models\OrigenValidacion;
use App\Services\Validacion\CompatibilidadCatalogoValidacion;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Catálogo de captura por cliente y CSG, sin descargar el cruce completo de Validación. */
class CatalogoCapturaRecepcionFrutaEmbalada
{
    public function datos(string $temporadaId, string $clienteId, ?string $origenId): array
    {
        $catalogos = ClienteValidacion::where('temporada_id', $temporadaId)->where('cliente_id', $clienteId)
            ->where('activo', true)->pluck('id');
        if ($catalogos->isEmpty() || ! Cliente::whereKey($clienteId)->where('activo', true)->exists()) {
            throw ValidationException::withMessages(['cliente_id' => 'Selecciona un cliente del catálogo activo de la temporada.']);
        }
        $origenes = OrigenValidacion::where('temporada_id', $temporadaId)->whereIn('cliente_validacion_id', $catalogos)
            ->where('activo', true)->orderBy('csg')->orderBy('marca')->get();
        $articulos = collect();
        if ($origenId !== null) {
            $origen = $origenes->firstWhere('id', $origenId);
            if ($origen === null) {
                throw ValidationException::withMessages(['origen_validacion_id' => 'El CSG no pertenece al cliente activo de esta recepción.']);
            }
            $variedades = DB::table('csg_variedades_validacion')->where('csg_validacion_id', $origen->csg_validacion_id)
                ->pluck('variedad_validacion_id');
            $candidatos = ArticuloValidacion::where('temporada_id', $temporadaId)->where('activo', true)
                ->where(fn ($q) => $q->whereNull('cliente_validacion_id')->orWhere('cliente_validacion_id', $origen->cliente_validacion_id))
                ->when($origen->csg_validacion_id !== null, fn ($q) => $q
                    ->where(fn ($q) => $q->whereNull('variedad_validacion_id')->orWhereIn('variedad_validacion_id', $variedades)))
                ->orderBy('especie')->orderBy('variedad')->orderBy('envase')->orderBy('calibre')->get();
            // La misma regla del guardado y la aceptación; los legados conservan su par explícito.
            $rechazos = app(CompatibilidadCatalogoValidacion::class)->rechazos($temporadaId,
                $candidatos->map(fn ($articulo): array => [$articulo, $origen]));
            $articulos = $candidatos->reject(fn ($articulo): bool => isset($rechazos[$articulo->id.'|'.$origen->id]))
                ->map(fn ($articulo): array => $articulo->only(['id', 'especie', 'variedad', 'envase', 'calibre']))->values();
        }

        return [
            'cliente_id' => $clienteId, 'origen_validacion_id' => $origenId,
            'origenes' => $origenes->map(fn ($origen): array => $origen->only(['id', 'csg', 'predio', 'marca']))->values(),
            'articulos' => $articulos,
        ];
    }
}

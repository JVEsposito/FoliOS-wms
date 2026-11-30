<?php

namespace App\Services\Validacion;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Regla del catálogo de Validación: un artículo se puede embalar con un origen cuando el CSG
 * del origen autoriza la variedad del artículo y el envase es genérico o del cliente del
 * origen. La regla no tiene excepciones, así que no hace falta guardar el cruce completo.
 *
 * - Artículos y orígenes normalizados (con especie y CSG del catálogo) se resuelven con la
 *   regla.
 * - Los legados o creados a mano (sin especie o sin CSG normalizado) siguen dependiendo de
 *   su combinación guardada y activa, como antes, y de la variedad cuando ambos la tienen.
 *
 * La combinación de un par se guarda la primera vez que un pallet lo usa: los folios
 * conservan `combinacion_validacion_id` y su código externo, y nada que lea esos datos cambia.
 */
class CompatibilidadCatalogoValidacion
{
    public const MOTIVO_COMBINACION = 'Una de las combinaciones de artículo y CSG no se encuentra habilitada.';

    public const MOTIVO_VARIEDAD = 'La variedad seleccionada no está asociada al CSG elegido.';

    public const MOTIVO_ENVASE = 'El envase del artículo no está habilitado para el cliente del CSG.';

    public static function normalizados(object $articulo, object $origen): bool
    {
        return $articulo->especie_validacion_id !== null && $origen->csg_validacion_id !== null;
    }

    /**
     * Motivo por el que cada par no se puede embalar; los pares compatibles no aparecen.
     * Artículos y orígenes ya deben venir filtrados por temporada y vigencia.
     *
     * @param  iterable<int, array{0: object, 1: object}>  $pares  [artículo, origen]
     * @return array<string, string> clave «artículo|origen» => motivo
     */
    public function rechazos(string $temporadaId, iterable $pares): array
    {
        $pares = collect($pares)->values();
        $autorizadas = DB::table('csg_variedades_validacion')
            ->whereIn('csg_validacion_id', $pares->map(fn (array $p) => $p[1]->csg_validacion_id)->filter()->unique()->values())
            ->whereIn('variedad_validacion_id', $pares->map(fn (array $p) => $p[0]->variedad_validacion_id)->filter()->unique()->values())
            ->get(['csg_validacion_id', 'variedad_validacion_id'])
            ->mapWithKeys(fn (object $fila): array => [$fila->csg_validacion_id.'|'.$fila->variedad_validacion_id => true]);
        $legados = $pares->reject(fn (array $p): bool => self::normalizados($p[0], $p[1]));
        $explicitas = $legados->isEmpty() ? collect() : DB::table('combinaciones_validacion')
            ->where('temporada_id', $temporadaId)->where('activo', true)
            ->whereIn('articulo_validacion_id', $legados->map(fn (array $p) => $p[0]->id)->unique()->values())
            ->whereIn('origen_validacion_id', $legados->map(fn (array $p) => $p[1]->id)->unique()->values())
            ->get(['articulo_validacion_id', 'origen_validacion_id'])
            ->mapWithKeys(fn (object $fila): array => [$fila->articulo_validacion_id.'|'.$fila->origen_validacion_id => true]);

        $rechazos = [];
        foreach ($pares as [$articulo, $origen]) {
            $clave = $articulo->id.'|'.$origen->id;
            $conVariedad = $articulo->variedad_validacion_id !== null && $origen->csg_validacion_id !== null;
            if ($articulo->cliente_validacion_id !== null && $articulo->cliente_validacion_id !== $origen->cliente_validacion_id) {
                $rechazos[$clave] = self::MOTIVO_ENVASE;
            } elseif (($conVariedad || self::normalizados($articulo, $origen))
                && ! $autorizadas->has($origen->csg_validacion_id.'|'.$articulo->variedad_validacion_id)) {
                $rechazos[$clave] = self::MOTIVO_VARIEDAD;
            } elseif (! self::normalizados($articulo, $origen) && ! $explicitas->has($clave)) {
                $rechazos[$clave] = self::MOTIVO_COMBINACION;
            }
        }

        return $rechazos;
    }

    /**
     * Combinación guardada de cada par, creada si es la primera vez que se usa. Solo recibe
     * pares que ya pasaron la regla (`rechazos()` vacío).
     *
     * @param  iterable<int, array{0: object, 1: object}>  $pares  [artículo, origen]
     * @return Collection<string, object> clave «artículo|origen» => fila (id, codigo_externo)
     */
    public function combinaciones(string $temporadaId, iterable $pares): Collection
    {
        $pares = collect($pares)->unique(fn (array $p): string => $p[0]->id.'|'.$p[1]->id)->values();
        $leer = fn (): Collection => DB::table('combinaciones_validacion')->where('temporada_id', $temporadaId)
            ->whereIn('articulo_validacion_id', $pares->map(fn (array $p) => $p[0]->id)->unique()->values())
            ->whereIn('origen_validacion_id', $pares->map(fn (array $p) => $p[1]->id)->unique()->values())
            ->get(['id', 'articulo_validacion_id', 'origen_validacion_id', 'codigo_externo', 'activo'])
            ->keyBy(fn (object $fila): string => $fila->articulo_validacion_id.'|'.$fila->origen_validacion_id);
        $guardadas = $leer();
        $ahora = now();
        $nuevas = [];
        $reactivar = [];
        foreach ($pares as [$articulo, $origen]) {
            $clave = $articulo->id.'|'.$origen->id;
            $fila = $guardadas->get($clave);
            if ($fila === null) {
                $nuevas[] = ['id' => (string) Str::uuid7(), 'temporada_id' => $temporadaId, 'articulo_validacion_id' => $articulo->id,
                    'origen_validacion_id' => $origen->id, 'activo' => true, 'created_at' => $ahora, 'updated_at' => $ahora];
            } elseif (! $fila->activo && self::normalizados($articulo, $origen)) {
                // Pasa la regla: una fila desactivada por un cálculo anterior vuelve a quedar vigente.
                $reactivar[] = $fila->id;
            }
        }
        if ($nuevas !== []) {
            // La restricción única resuelve dos validaciones simultáneas del mismo par.
            DB::table('combinaciones_validacion')->insertOrIgnore($nuevas);
        }
        if ($reactivar !== []) {
            DB::table('combinaciones_validacion')->whereIn('id', $reactivar)->update(['activo' => true, 'updated_at' => $ahora]);
        }

        return $nuevas === [] && $reactivar === [] ? $guardadas : $leer();
    }

    /**
     * Pares vigentes (origen, artículo) de los orígenes de un cliente: los normalizados por
     * la regla y los legados por su combinación guardada.
     *
     * @return Collection<int, object{origen_validacion_id: string, articulo_validacion_id: string}>
     */
    public function paresDelCliente(string $temporadaId, string $cliente): Collection
    {
        $regla = DB::table('articulos_validacion as a')
            ->join('csg_variedades_validacion as cv', 'cv.variedad_validacion_id', '=', 'a.variedad_validacion_id')
            ->join('origenes_validacion as o', 'o.csg_validacion_id', '=', 'cv.csg_validacion_id')
            ->where('a.temporada_id', $temporadaId)->where('o.temporada_id', $temporadaId)
            ->where('a.activo', true)->where('o.activo', true)->where('o.cliente', $cliente)
            ->whereNotNull('a.especie_validacion_id')
            ->where(fn ($q) => $q->whereNull('a.cliente_validacion_id')->orWhereColumn('a.cliente_validacion_id', 'o.cliente_validacion_id'))
            ->select(['o.id as origen_validacion_id', 'a.id as articulo_validacion_id']);

        $legados = $this->legados($temporadaId);

        return $legados === null ? $regla->get() : $legados->where('o.cliente', $cliente)
            ->select(['o.id as origen_validacion_id', 'a.id as articulo_validacion_id'])
            ->union($regla)->get();
    }

    /** Cuántos pares vigentes permite el catálogo, sin recorrer el cruce. */
    public function contarPermitidas(string $temporadaId): int
    {
        $origenes = DB::table('origenes_validacion as o')
            ->join('csg_variedades_validacion as cv', 'cv.csg_validacion_id', '=', 'o.csg_validacion_id')
            ->where('o.temporada_id', $temporadaId)->where('o.activo', true)
            ->groupBy('cv.variedad_validacion_id', 'o.cliente_validacion_id')
            ->get(['cv.variedad_validacion_id as variedad', 'o.cliente_validacion_id as cliente', DB::raw('COUNT(*) as n')]);
        $articulos = DB::table('articulos_validacion')
            ->where('temporada_id', $temporadaId)->where('activo', true)->whereNotNull('especie_validacion_id')
            ->groupBy('variedad_validacion_id', 'cliente_validacion_id')
            ->get(['variedad_validacion_id as variedad', 'cliente_validacion_id as cliente', DB::raw('COUNT(*) as n')])
            ->mapWithKeys(fn (object $f): array => [$f->variedad.'|'.$f->cliente => (int) $f->n]);
        // Por variedad y cliente: orígenes × (artículos de envase genérico + de envase del cliente).
        $normalizados = $origenes->sum(fn (object $f): int => (int) $f->n
            * (($articulos[$f->variedad.'|'] ?? 0) + ($articulos[$f->variedad.'|'.$f->cliente] ?? 0)));

        return $normalizados + ($this->legados($temporadaId)?->count() ?? 0);
    }

    /**
     * Combinaciones guardadas y vigentes de artículos u orígenes que no se resuelven con la
     * regla; null si la temporada no tiene ninguno. Primero busca esos artículos y orígenes,
     * que son pocos o ninguno, para no recorrer las combinaciones guardadas.
     */
    private function legados(string $temporadaId): ?Builder
    {
        $articulos = DB::table('articulos_validacion')->where('temporada_id', $temporadaId)->whereNull('especie_validacion_id')->pluck('id');
        $origenes = DB::table('origenes_validacion')->where('temporada_id', $temporadaId)->whereNull('csg_validacion_id')->pluck('id');
        if ($articulos->isEmpty() && $origenes->isEmpty()) {
            return null;
        }

        return DB::table('combinaciones_validacion as c')
            ->join('articulos_validacion as a', 'a.id', '=', 'c.articulo_validacion_id')
            ->join('origenes_validacion as o', 'o.id', '=', 'c.origen_validacion_id')
            ->where('c.temporada_id', $temporadaId)->where('c.activo', true)->where('a.activo', true)->where('o.activo', true)
            ->where(fn ($q) => $q->whereIn('c.articulo_validacion_id', $articulos->all())->orWhereIn('c.origen_validacion_id', $origenes->all()));
    }
}

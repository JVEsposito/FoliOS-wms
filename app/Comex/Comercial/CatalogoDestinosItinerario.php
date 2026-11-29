<?php

namespace App\Comex\Comercial;

use App\Comex\LectorOperacion;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use PDOException;

final class CatalogoDestinosItinerario
{
    public function __construct(private readonly LectorOperacion $lector) {}

    public function buscar(?string $texto): array
    {
        try {
            $datos = $this->consulta()
                ->when(filled($texto), fn (Builder $q): Builder => $q->where(
                    fn (Builder $filtro): Builder => $filtro->whereLike('p.nombre', '%'.$texto.'%')
                        ->orWhereLike('p.codigo', '%'.$texto.'%')->orWhereLike('pa.nombre_es', '%'.$texto.'%'),
                ))
                ->orderBy('p.nombre')->orderBy('p.codigo')
                ->paginate(25, ['p.codigo as id', 'p.nombre', 'p.codigo', 'pa.nombre_es as pais']);

            return ['data' => $datos, 'catalogo' => 'operativo'];
        } catch (PDOException $error) {
            report($error);

            return ['data' => $this->buscarEnCatalogoIncluido($texto), 'catalogo' => 'incluido'];
        }
    }

    public function resolver(string $referencia): ?array
    {
        try {
            $puerto = $this->consulta()->where(Str::isUuid($referencia) ? 'p.id' : 'p.codigo', $referencia)
                ->first(['p.nombre', 'p.codigo', 'pa.iso_alpha2 as pais_iso2']);

            return $puerto === null ? null : (array) $puerto;
        } catch (PDOException $error) {
            report($error);

            return $this->puertosIncluidos()->firstWhere('codigo', $referencia);
        }
    }

    private function consulta(): Builder
    {
        return $this->lector->tabla('puertos', 'p')->join('paises as pa', 'pa.id', '=', 'p.pais_id')
            ->where('p.activo', true)->where('pa.activo', true)->where('p.tipo', 'maritimo');
    }

    private function buscarEnCatalogoIncluido(?string $texto): LengthAwarePaginator
    {
        $paises = array_column($this->leer('paises_iso_3166_1.json'), 'nombre_es', 'iso_alpha2');
        $termino = Str::ascii(Str::lower(trim($texto ?? '')));
        $puertos = $this->puertosIncluidos()->map(fn (array $puerto): array => [
            'id' => $puerto['codigo'],
            'nombre' => $puerto['nombre'],
            'codigo' => $puerto['codigo'],
            'pais' => $paises[$puerto['pais_iso2']] ?? $puerto['pais_iso2'],
        ])->filter(fn (array $puerto): bool => str_contains(
            Str::ascii(Str::lower($puerto['nombre'].' '.$puerto['codigo'].' '.$puerto['pais'])),
            $termino,
        ))->sortBy([['nombre', 'asc'], ['codigo', 'asc']])->values();
        $pagina = LengthAwarePaginator::resolveCurrentPage();

        return new LengthAwarePaginator(
            $puertos->forPage($pagina, 25)->values(),
            $puertos->count(),
            25,
            $pagina,
            ['path' => LengthAwarePaginator::resolveCurrentPath()],
        );
    }

    private function puertosIncluidos(): Collection
    {
        return collect([...$this->leer('puertos_embarque.json'), ...$this->leer('puertos_embarque_ampliacion.json')])
            ->where('tipo', 'maritimo')->unique('codigo');
    }

    private function leer(string $archivo): array
    {
        return json_decode(file_get_contents(database_path('data/'.$archivo)), true, flags: JSON_THROW_ON_ERROR);
    }
}

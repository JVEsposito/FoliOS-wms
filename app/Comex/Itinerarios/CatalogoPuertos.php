<?php

namespace App\Comex\Itinerarios;

use App\Comex\LectorOperacion;
use PDOException;

/**
 * Puertos marítimos del catálogo de Oficina, para reconocer los que nombra un PDF. Un PDF dice
 * «Ningbo» o «Nansha» y el catálogo «Ningbo-Zhoushan» o «Nansha (Guangzhou)»: se acepta un
 * nombre cuando calza con un único puerto del catálogo.
 */
class CatalogoPuertos
{
    /** Abreviaturas de puertos chilenos de los cuadros de stacking. */
    private const ABREVIATURAS = ['SAI' => 'CLSAI', 'VAP' => 'CLVAP', 'SVE' => 'CLSVE', 'CNL' => 'CLCNL', 'LQN' => 'CLLQN', 'CQQ' => 'CLCQQ'];

    /** @var array<string, array{codigo: string, nombre: string, pais: string}>|null */
    private ?array $porCodigo = null;

    public function __construct(private readonly LectorOperacion $lector) {}

    /** @return array{codigo: string, nombre: string, pais: string}|null */
    public function porCodigo(?string $codigo): ?array
    {
        return $this->puertos()[Claves::de($codigo)] ?? null;
    }

    /**
     * Código UN/LOCODE para un puerto de destino o de transbordo.
     *
     * @return array{codigo: ?string, nombre: ?string} codigo null si no se reconoce
     */
    public function reconocer(?string $nombre, ?string $unlocode = null): array
    {
        $codigo = Claves::de($unlocode);
        if (($puerto = $this->puertos()[$codigo] ?? null) !== null) {
            return ['codigo' => $puerto['codigo'], 'nombre' => $puerto['nombre']];
        }
        $puerto = $this->porNombre($nombre);
        if ($puerto !== null) {
            return ['codigo' => $puerto['codigo'], 'nombre' => $puerto['nombre']];
        }

        return ['codigo' => preg_match('/^[A-Z]{2}[A-Z0-9]{3}$/D', $codigo) ? $codigo : null, 'nombre' => null];
    }

    /** Código de un puerto chileno de salida: acepta código, abreviatura («SAI») o nombre. */
    public function puertoChileno(?string $valor): ?string
    {
        $clave = Claves::de($valor);
        $clave = self::ABREVIATURAS[$clave] ?? $clave;
        if (str_starts_with($clave, 'CL') && strlen($clave) === 5 && (isset($this->puertos()[$clave]) || in_array($clave, self::ABREVIATURAS, true))) {
            return $clave;
        }
        $puerto = $this->porNombre($valor, 'CL');

        return $puerto['codigo'] ?? null;
    }

    public function nombre(string $codigo): string
    {
        return $this->porCodigo($codigo)['nombre'] ?? $codigo;
    }

    /** @return array{codigo: string, nombre: string, pais: string}|null */
    private function porNombre(?string $nombre, ?string $pais = null): ?array
    {
        $clave = Claves::de(preg_replace('/\(.*?\)/', '', (string) $nombre));
        if (strlen($clave) < 3) {
            return null;
        }
        $candidatos = collect($this->puertos())->filter(fn (array $p): bool => $pais === null || $p['pais'] === $pais);
        $exacto = $candidatos->filter(fn (array $p): bool => Claves::de($p['nombre']) === $clave
            || Claves::de(preg_replace('/\(.*?\)/', '', $p['nombre'])) === $clave);
        if ($exacto->count() === 1) {
            return $exacto->first();
        }
        $parcial = $candidatos->filter(fn (array $p): bool => str_starts_with(Claves::de($p['nombre']), $clave));

        return $parcial->count() === 1 ? $parcial->first() : null;
    }

    /**
     * Si falla la lectura del catálogo operativo, se usan los puertos marítimos incluidos con
     * FoliOS (database/data), igual que el selector de destinos de la búsqueda en línea.
     *
     * @return array<string, array{codigo: string, nombre: string, pais: string}>
     */
    private function puertos(): array
    {
        if ($this->porCodigo !== null) {
            return $this->porCodigo;
        }
        try {
            $puertos = $this->lector->tabla('puertos', 'p')->join('paises as pa', 'pa.id', '=', 'p.pais_id')
                ->where('p.activo', true)->where('p.tipo', 'maritimo')
                ->get(['p.codigo', 'p.nombre', 'pa.iso_alpha2 as pais'])
                ->map(fn (object $p): array => ['codigo' => (string) $p->codigo, 'nombre' => (string) $p->nombre, 'pais' => (string) $p->pais]);
        } catch (PDOException $error) {
            report($error);
            $puertos = collect(['puertos_embarque.json', 'puertos_embarque_ampliacion.json'])
                ->flatMap(fn (string $archivo): array => json_decode((string) file_get_contents(database_path('data/'.$archivo)), true, flags: JSON_THROW_ON_ERROR))
                ->where('tipo', 'maritimo')
                ->map(fn (array $p): array => ['codigo' => (string) $p['codigo'], 'nombre' => (string) $p['nombre'], 'pais' => (string) $p['pais_iso2']]);
        }

        return $this->porCodigo = $puertos->mapWithKeys(fn (array $p): array => [Claves::de($p['codigo']) => [...$p, 'codigo' => Claves::de($p['codigo'])]])->all();
    }
}

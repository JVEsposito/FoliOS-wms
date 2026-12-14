<?php

namespace App\Services\Existencias;

use App\Models\ClienteValidacion;
use App\Models\Folio;
use App\Models\PalletStockOrigen;
use App\Services\Integraciones\ServicioCatalogoStockOrigen;
use Illuminate\Support\Str;

final class ComparadorStockPt
{
    private array $especies = [];

    private array $categorias = [];

    public function __construct(private readonly ServicioCatalogoStockOrigen $catalogo) {}

    /** El número de folio no basta para atribuir a qué cajas corresponde un cambio. */
    public function comparar(Folio $folio, PalletStockOrigen $pallet, ?ClienteValidacion $cliente): array
    {
        $datos = $folio->datos_externos ?? [];
        $cajas = (int) ($datos['cantidad_cajas'] ?? 0);
        $diferencias = [];
        $revisar = [];
        $tipo = match (strtoupper((string) $pallet->estado_bulto_origen)) {
            'PC' => 'pallet',
            'PI' => 'saldo',
            default => null,
        };
        if ($pallet->tipo_mezclado || ($pallet->presente && ($tipo === null || $tipo !== $pallet->tipo_bulto))) {
            $revisar[] = 'Tipo PC/PI ausente o mezclado';
        }
        if ($pallet->mezclados || $cajas < 1 || $pallet->cajas < 1 || isset($datos['kilos_netos'])) {
            $revisar[] = 'Revisar mezcla de artículos, cantidad o balance por kilos';
        }

        $clave = json_encode([$pallet->especie_codigo, $pallet->especie], JSON_THROW_ON_ERROR);
        if (! array_key_exists($clave, $this->especies)) {
            $this->especies[$clave] = $this->catalogo->especie($pallet->especie_codigo, $pallet->especie);
        }
        if (! array_key_exists((string) $pallet->categoria, $this->categorias)) {
            $this->categorias[(string) $pallet->categoria] = $this->catalogo->categoria($pallet->categoria)?->nombre ?? $pallet->categoria;
        }
        $especie = $this->especies[$clave];
        $atributos = [
            'Especie' => [$datos['especie'] ?? null, $especie?->nombre ?? $pallet->especie],
            'Variedad' => [$folio->variedad, $this->catalogo->variedad($especie, $pallet->variedad)?->nombre ?? $pallet->variedad],
            'Marca' => [$folio->marca, $this->catalogo->marca($cliente, $pallet->marca)?->nombre ?? $pallet->marca],
            'Calibre' => [$folio->calibre, $this->catalogo->calibre($especie, $pallet->calibre)?->nombre ?? $pallet->calibre],
            'Embalaje' => [$datos['envase'] ?? null, $this->catalogo->envase($especie, $cliente, $pallet->envase_codigo, $pallet->envase)?->nombre ?? $pallet->envase],
            'Categoría' => [$datos['categoria'] ?? null, $this->categorias[(string) $pallet->categoria]],
        ];
        if (filled($datos['envase_codigo'] ?? null) && filled($pallet->envase_codigo)) {
            $atributos['Código de embalaje'] = [$datos['envase_codigo'], $pallet->envase_codigo];
        }
        foreach ($atributos as $nombre => [$local, $origen]) {
            if (blank($local) || blank($origen)) {
                $revisar[] = "$nombre sin verificar";
            } elseif ($this->texto($local) !== $this->texto($origen)) {
                $diferencias[] = "$nombre · FoliOS $local / planta $origen";
            }
        }

        $cambios = [];
        $lineas = $datos['composicion'] ?? [];
        $actual = $this->distribucion($lineas, false, $cajas);
        $destino = $this->distribucion($pallet->composicion ?? [], true, $pallet->cajas);
        if (! $actual || ! $destino || array_keys($actual) !== array_keys($destino)) {
            $revisar[] = 'CSG, lote o proceso incompleto, repetido o distinto';
        } else {
            foreach ($lineas as &$linea) {
                $llave = $this->llave($linea, false);
                foreach (['marca' => $folio->marca, 'variedad' => $folio->variedad, 'calibre' => $folio->calibre,
                    'envase' => $datos['envase'] ?? null, 'cliente' => $folio->exportadora] as $campo => $valor) {
                    if (filled($linea[$campo] ?? null) && $this->texto($linea[$campo]) !== $this->texto($valor)) {
                        $revisar[] = "La composición tiene otro valor de $campo";
                    }
                }
                if ($actual[$llave] !== $destino[$llave]) {
                    $linea['cantidad_cajas'] = $destino[$llave];
                    $leyenda = implode(' / ', json_decode($llave, true));
                    $cambios[] = "CSG / lote / proceso $leyenda · {$actual[$llave]} → {$destino[$llave]} cajas";
                }
            }
            unset($linea);
        }

        $seguro = ! $revisar && ! $diferencias;
        if ($tipo && $tipo !== $folio->tipo_bulto->value) {
            $diferencias[] = "Tipo {$folio->tipo_bulto->value} → $tipo";
        }
        if ($cajas !== $pallet->cajas) {
            $diferencias[] = "Cajas $cajas → {$pallet->cajas}";
        }
        $diferencias = [...$diferencias, ...$cambios];

        return ['seguro' => $seguro, 'diferencias' => $diferencias, 'revisar' => array_values(array_unique($revisar)),
            'composicion' => $lineas];
    }

    private function texto(string $valor): string
    {
        return Str::upper(Str::squish($valor));
    }

    private function distribucion(array $lineas, bool $planta, int $total): array
    {
        $resultado = [];
        foreach ($lineas as $linea) {
            $clave = is_array($linea) ? $this->llave($linea, $planta) : null;
            $cantidad = $linea[$planta ? 'cajas' : 'cantidad_cajas'] ?? null;
            if (! $clave || isset($resultado[$clave]) || ! ctype_digit((string) $cantidad) || (int) $cantidad < 1) {
                return [];
            }
            $resultado[$clave] = (int) $cantidad;
        }
        ksort($resultado, SORT_STRING);

        return array_sum($resultado) === $total ? $resultado : [];
    }

    private function llave(array $linea, bool $planta): ?string
    {
        $valores = [];
        foreach (['csg', $planta ? 'lote' : 'lote_materia_prima', $planta ? 'proceso' : 'proceso_packing'] as $campo) {
            $valor = mb_strtoupper(trim((string) ($linea[$campo] ?? '')));
            if (in_array($valor, ['', 'MIX', 'MIXTO', 'SIN CSG'], true) || preg_match('/^0+$/', $valor)) {
                return null;
            }
            $valores[] = $valor;
        }

        return json_encode($valores, JSON_THROW_ON_ERROR);
    }
}

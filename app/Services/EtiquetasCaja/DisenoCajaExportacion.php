<?php

namespace App\Services\EtiquetasCaja;

/**
 * Caja de exportación (modelo La Aguada) sobre 100 × 50 mm, en milímetros desde la esquina superior izquierda.
 * Izquierda: código y productor; centro: categoría, calibre y DataMatrix; derecha: producto, embalaje y planta.
 */
final class DisenoCajaExportacion
{
    public const ANCHO_MM = 100.0;

    public const ALTO_MM = 50.0;

    /** @return array<int, array<string, mixed>> */
    public function elementos(array $campos): array
    {
        $c = CamposEtiquetaCaja::completar($campos);
        $t = static fn (float $x, float $y, float $w, float $h, string $valor, string $alineacion = 'L', bool $inverso = false): array => [
            'tipo' => 'texto', 'x' => $x, 'y' => $y, 'w' => $w, 'h' => $h, 'valor' => $valor, 'alineacion' => $alineacion, 'inverso' => $inverso,
        ];
        $linea = static fn (float $x, float $y, float $w, float $h): array => ['tipo' => 'linea', 'x' => $x, 'y' => $y, 'w' => $w, 'h' => $h];

        return [
            // Marco y divisiones.
            ['tipo' => 'recuadro', 'x' => 0.5, 'y' => 0.5, 'w' => 99.0, 'h' => 49.0, 'relleno' => false],
            $linea(46.5, 0.5, 0.3, 49.0),
            $linea(71.5, 0.5, 0.3, 49.0),

            // Código y productor.
            ['tipo' => 'code128', 'x' => 2.5, 'y' => 1.8, 'w' => 42.0, 'h' => 8.5, 'valor' => $c['codigo']],
            $t(2.0, 10.8, 43.0, 2.8, $c['codigo'], 'C'),
            $linea(0.5, 14.2, 46.0, 0.3),
            $t(2.0, 15.0, 43.0, 2.3, 'GROWER/PRODUCTOR', 'C'),
            $t(2.0, 18.0, 43.0, 3.0, 'SECTOR: '.$c['predio']),
            $t(2.0, 21.6, 20.0, 2.7, 'CSG: '.$c['csg']),
            $t(22.5, 21.6, 22.5, 2.7, 'PROV: '.$c['provincia_productor']),
            $t(2.0, 24.8, 26.0, 2.7, 'COM: '.$c['comuna_productor']),
            $t(28.5, 24.8, 16.5, 2.7, 'REG: '.$c['region_productor']),
            $t(2.0, 28.0, 43.0, 2.9, 'GGN: '.$c['ggn']),
            $linea(0.5, 31.6, 46.0, 0.3),
            $t(2.0, 33.2, 43.0, 2.3, $c['origen'], 'C'),
            $t(2.0, 36.6, 43.0, 2.5, 'EXPORTED BY/EXPORTADO POR CSE: '.$c['cse']),
            $t(2.0, 40.0, 43.0, 2.5, $c['exportador']),

            // Categoría, calibre y DataMatrix.
            ['tipo' => 'recuadro', 'x' => 47.5, 'y' => 1.5, 'w' => 23.0, 'h' => 5.5, 'relleno' => true],
            $t(47.5, 2.2, 23.0, 4.2, $c['categoria'], 'C', true),
            $t(47.5, 8.0, 23.0, 8.0, $c['calibre'], 'C'),
            $linea(46.5, 17.0, 25.0, 0.3),
            ['tipo' => 'datamatrix', 'x' => 52.5, 'y' => 18.3, 'w' => 13.0, 'h' => 11.5, 'modulo' => 0.7, 'valor' => $c['codigo']],
            $t(47.5, 30.2, 23.0, 2.3, $c['codigo'], 'C'),
            $linea(46.5, 33.2, 25.0, 0.3),
            $t(47.5, 34.4, 23.5, 2.6, 'EMB: '.$c['embalaje']),
            $t(47.5, 38.4, 23.5, 2.6, 'NET WT/PESO: '.$c['peso_neto']),

            // Producto, embalaje y planta.
            $t(72.5, 1.5, 26.5, 2.6, $c['especie'], 'C'),
            $t(72.5, 4.4, 26.5, 2.6, $c['variedad'], 'C'),
            $linea(71.5, 7.5, 28.0, 0.3),
            $t(72.5, 8.2, 16.0, 2.0, 'PACKING DATE/FECHA PRODUCCIÓN'),
            $t(88.8, 8.2, 10.2, 2.0, 'LOT:'.$c['lote']),
            $t(72.5, 10.8, 14.5, 4.5, $c['fecha_embalaje']),
            $t(87.2, 12.0, 11.8, 2.2, 'PRC:'.$c['prc']),
            $linea(71.5, 16.0, 28.0, 0.3),
            $t(72.5, 16.7, 26.5, 2.2, 'PACKED BY/EMBALADO POR'),
            $t(72.5, 19.5, 26.5, 2.4, 'CSP: '.$c['csp'].'  COM: '.$c['comuna_planta']),
            $t(72.5, 22.5, 26.5, 2.4, 'PROV: '.$c['provincia_planta']),
            $t(72.5, 25.5, 26.5, 2.4, 'REG: '.$c['region_planta']),
            $linea(71.5, 28.7, 28.0, 0.3),
            $t(72.5, 30.0, 26.5, 2.8, $c['marca'], 'C'),
            $t(72.5, 34.2, 26.5, 2.5, $c['codigo_linea'], 'C'),
            $t(72.5, 38.2, 26.5, 2.5, 'HOUR: '.$c['hora'], 'C'),
        ];
    }
}

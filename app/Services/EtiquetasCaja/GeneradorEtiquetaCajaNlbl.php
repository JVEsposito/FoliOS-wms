<?php

namespace App\Services\EtiquetasCaja;

use App\Services\Etiquetas\DataMatrixEcc200;
use App\Services\Etiquetas\DocumentoNiceLabel;

/**
 * Etiquetas de caja en NiceLabel (.nlbl), como las de Bodega: un formato por línea del folio, con textos
 * editables, Code 128 nativo y el DataMatrix dibujado con rectángulos. La cantidad va en el nombre del
 * formato y se fija al imprimir. El documento es apaisado, como la Clásica de Bodega.
 */
class GeneradorEtiquetaCajaNlbl
{
    private const GROSOR_MM = 0.3;

    public function __construct(
        private readonly DocumentoNiceLabel $nicelabel = new DocumentoNiceLabel,
        private readonly DataMatrixEcc200 $dataMatrix = new DataMatrixEcc200,
    ) {}

    /** @param array<int, array{indice: int, cantidad: int, campos: array<string, string>}> $etiquetas */
    public function generar(array $etiquetas, array $perfil, string $numeroFolio): string
    {
        $folio = preg_replace('/[^A-Za-z0-9._-]+/', '-', $numeroFolio) ?: 'folio';

        return $this->nicelabel->archivo($this->formatos($etiquetas, $perfil), "Etiquetas de caja {$folio}");
    }

    /** @return array<string, string> nombre del formato => XML */
    public function formatos(array $etiquetas, array $perfil): array
    {
        $diseno = new DisenoCajaExportacion;
        $formatos = [];
        foreach ($etiquetas as $etiqueta) {
            $c = $etiqueta['campos'];
            $nombre = preg_replace('/[^A-Za-z0-9._-]+/', '-', sprintf('Linea %d CSG %s %s %d etiquetas',
                $etiqueta['indice'] + 1, $c['csg'] ?: 'sin', $c['calibre'] ?: 'sin-calibre', $etiqueta['cantidad'])) ?: 'Etiqueta';
            $formatos[$nombre] = $this->nicelabel->formato($nombre, $this->items($diseno->elementos($c)),
                (int) round($diseno::ANCHO_MM * 1000), (int) round($diseno::ALTO_MM * 1000), $perfil);
        }

        return $formatos;
    }

    /** @return array<int, string> */
    private function items(array $elementos): array
    {
        $items = [];
        $z = 1;
        $milesimas = static fn (float $mm): int => (int) round($mm * 1000);
        foreach ($elementos as $indice => $e) {
            switch ($e['tipo']) {
                case 'texto':
                    if (trim((string) $e['valor']) === '') {
                        break;
                    }
                    $negrita = $e['h'] >= 4 || $e['inverso'];
                    $items[] = $this->nicelabel->texto((string) $e['valor'], $milesimas($e['x']), $milesimas($e['y']), $milesimas($e['w']),
                        $milesimas($e['h'] * 1.2), max(5, (int) floor($e['h'] / 25.4 * 72)), $negrita, $z++, 'Texto '.($indice + 1),
                        $e['alineacion'] === 'C', $e['inverso'] ? 'FFFFFFFF' : 'FF000000');
                    break;
                case 'linea':
                    $items[] = $this->nicelabel->rectangulo($milesimas($e['x']), $milesimas($e['y']), $milesimas($e['w']), $milesimas($e['h']), $z++, 'Línea '.($indice + 1));
                    break;
                case 'recuadro':
                    $lados = $e['relleno'] ? [[$e['x'], $e['y'], $e['w'], $e['h']]] : [
                        [$e['x'], $e['y'], $e['w'], self::GROSOR_MM], [$e['x'], $e['y'] + $e['h'] - self::GROSOR_MM, $e['w'], self::GROSOR_MM],
                        [$e['x'], $e['y'], self::GROSOR_MM, $e['h']], [$e['x'] + $e['w'] - self::GROSOR_MM, $e['y'], self::GROSOR_MM, $e['h']],
                    ];
                    foreach ($lados as $lado => [$x, $y, $w, $h]) {
                        $items[] = $this->nicelabel->rectangulo($milesimas($x), $milesimas($y), $milesimas($w), $milesimas($h), $z++, 'Recuadro '.($indice + 1).'.'.($lado + 1));
                    }
                    break;
                case 'code128':
                    if ($e['valor'] !== '') {
                        $items[] = $this->nicelabel->code128($e['valor'], $milesimas($e['x']), $milesimas($e['y']), $milesimas($e['w']), $milesimas($e['h']), $z++);
                    }
                    break;
                case 'datamatrix':
                    if ($e['valor'] !== '') {
                        array_push($items, ...$this->dataMatrix($e, $z));
                    }
                    break;
            }
        }

        return $items;
    }

    /** Un rectángulo por tramo horizontal de módulos oscuros, centrado en el espacio del diseño. */
    private function dataMatrix(array $e, int &$z): array
    {
        $matriz = $this->dataMatrix->matriz($e['valor']);
        $lado = count($matriz);
        $modulo = (int) floor(min($e['modulo'] * 1000, min($e['w'], $e['h']) * 1000 / $lado));
        $x0 = (int) round($e['x'] * 1000 + ($e['w'] * 1000 - $lado * $modulo) / 2);
        $y0 = (int) round($e['y'] * 1000 + ($e['h'] * 1000 - $lado * $modulo) / 2);
        $items = [];
        foreach ($matriz as $fila => $columnas) {
            $inicio = null;
            foreach ([...$columnas, false] as $columna => $oscuro) {
                if ($oscuro && $inicio === null) {
                    $inicio = $columna;
                } elseif (! $oscuro && $inicio !== null) {
                    $items[] = $this->nicelabel->rectangulo($x0 + $inicio * $modulo, $y0 + $fila * $modulo, ($columna - $inicio) * $modulo, $modulo,
                        $z++, "DataMatrix {$fila}.{$inicio}");
                    $inicio = null;
                }
            }
        }

        return $items;
    }
}

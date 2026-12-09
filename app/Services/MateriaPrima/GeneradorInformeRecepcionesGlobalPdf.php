<?php

namespace App\Services\MateriaPrima;

use App\Services\Documentos\DocumentoPdfPlanta;
use Carbon\CarbonImmutable;

class GeneradorInformeRecepcionesGlobalPdf
{
    private const ANCHO = 535;

    public function __construct(private readonly DocumentoPdfPlanta $pdf) {}

    public function generar(array $informe): string
    {
        $periodo = $informe['periodo'];
        $zona = $periodo['zona_horaria'];
        $fecha = $this->fecha($periodo['desde']);
        if ($periodo['hasta'] !== $periodo['desde']) {
            $fecha .= ' al '.$this->fecha($periodo['hasta']);
        }
        $titulo = $periodo['desde'] === $periodo['hasta']
            ? 'INFORME DIARIO DE RECEPCIÓN DE FRUTA' : 'INFORME GLOBAL DE RECEPCIÓN DE FRUTA';
        $contenido = "q 57 0 0 29 30 784 cm /Logo Do Q\n"
            .$this->pdf->texto(100, 803, 13, $titulo, true)
            .$this->pdf->texto(100, 786, 9, $fecha.' · Temporada '.$informe['temporada']['codigo']);
        $y = 762;
        foreach ([
            ($informe['planta'] ?: 'Planta').' · Todos los clientes',
            'Generado: '.$this->fecha($informe['generado_at'], 'd-m-Y H:i:s', $zona).' · '.$zona,
            'Ingresos: '.$this->fecha($periodo['inicio_at'], 'd-m-Y H:i', $zona)
                .' hasta '.$this->fecha($periodo['fin_exclusivo_at'], 'd-m-Y H:i', $zona).' (límite final exclusivo).',
        ] as $texto) {
            foreach ($this->pdf->envolver($texto, self::ANCHO, 8.5) as $linea) {
                $contenido .= $this->pdf->texto(30, $y, 8.5, $linea);
                $y -= 12;
            }
        }
        $inicio = ['contenido' => $contenido, 'y' => $y - 14];
        $pagina = $inicio;
        $paginas = [];
        $totales = $informe['totales'];
        $pagina['contenido'] .= sprintf("0.92 0.95 0.96 rg 30 %d 535 48 re f\n", $pagina['y'] - 40);
        foreach ([
            ['KILOS NETOS TOTALES', $this->kilos($totales['kilos_netos']).' kg'],
            ['RECEPCIONES DE FRUTA', (string) $totales['recepciones']],
            ['CLIENTES', (string) $totales['clientes']],
        ] as $indice => [$etiqueta, $valor]) {
            $x = 40 + 175 * $indice;
            $pagina['contenido'] .= $this->pdf->texto($x, $pagina['y'] - 8, 8, $etiqueta)
                .$this->pdf->texto($x, $pagina['y'] - 28, 14, $valor, true);
        }
        $pagina['y'] -= 64;
        if ($informe['resumen'] === []) {
            $pagina['contenido'] .= $this->pdf->texto(30, $pagina['y'], 10, 'Sin recepciones de fruta cerradas en el período.');
        } else {
            $this->tabla($pagina, $paginas, $inicio, 'RESUMEN POR CLIENTE',
                ['Código' => 65, 'Cliente' => 230, 'Recepciones' => 75, 'Kg netos' => 100, '% del total' => 65],
                array_map(fn (array $fila): array => [
                    $fila['codigo'] ?? '—', $fila['cliente'], (string) $fila['recepciones'],
                    $this->kilos($fila['kilos']), number_format($fila['participacion'], 2, ',', '.').' %',
                ], $informe['resumen']));
            $pagina['y'] -= 14;
            foreach ($this->pdf->envolver('Total general: '.$this->kilos($totales['kilos_netos']).' kg · '
                .$totales['recepciones'].' recepciones de fruta.', self::ANCHO, 10) as $linea) {
                if ($pagina['y'] < 65) {
                    $paginas[] = $pagina['contenido'];
                    $pagina = $inicio;
                }
                $pagina['contenido'] .= $this->pdf->texto(30, $pagina['y'], 10, $linea, true);
                $pagina['y'] -= 14;
            }
        }
        $paginas[] = $pagina['contenido'];

        // El resumen puede enviarse por separado: el respaldo siempre comienza en otra hoja.
        if ($informe['detalle'] !== []) {
            $pagina = $inicio;
            $this->tabla($pagina, $paginas, $inicio, 'DETALLE DE RECEPCIONES',
                ['Ingreso en planta' => 88, 'Recepción' => 100, 'Guía(s)' => 90, 'Cliente' => 157, 'Kg netos' => 100],
                array_map(fn (array $fila): array => [
                    $this->fecha($fila['fecha'], 'd-m-Y H:i'), $fila['recepcion'], $fila['guia'] ?? '—',
                    $fila['cliente'], $this->kilos($fila['kilos']),
                ], $informe['detalle']));
            $paginas[] = $pagina['contenido'];
        }
        $cantidad = count($paginas);
        foreach ($paginas as $indice => &$hoja) {
            $hoja .= "0.80 G 30 49 m 565 49 l S 0 G\n"
                .$this->pdf->texto(30, 37, 7, 'FoliOS · Jornada y recepciones cerradas según el gráfico de Gerencia. Solo fruta; sin anuladas ni eliminadas.')
                .$this->pdf->texto(30, 26, 7, 'Kilos netos de Romana, incluidos pendientes de CSG. Hasta 3 decimales; el gráfico redondea su presentación.')
                .$this->pdf->texto(500, 14, 7, sprintf('Hoja %d de %d', $indice + 1, $cantidad));
        }
        unset($hoja);

        return $this->pdf->generar($paginas);
    }

    private function tabla(array &$pagina, array &$paginas, array $inicio, string $titulo, array $columnas, array $filas): void
    {
        $encabezado = false;
        $anchos = array_values($columnas);
        foreach ($filas as $indice => $fila) {
            $celdas = array_map(fn (string $texto, int $ancho): array => $this->pdf->envolver($texto, $ancho - 8, 8.5), $fila, $anchos);
            $alto = 6 + max(array_map('count', $celdas)) * 11;
            if ($pagina['y'] - $alto - ($encabezado ? 0 : 35) < 60) {
                $paginas[] = $pagina['contenido'];
                $pagina = $inicio;
                $encabezado = false;
            }
            if (! $encabezado) {
                $y = $pagina['y'];
                $pagina['contenido'] .= $this->pdf->texto(30, $y, 10, $titulo, true)
                    .sprintf("0.90 0.93 0.94 rg 30 %d 535 17 re f\n", $y - 27);
                $x = 34;
                foreach ($columnas as $nombre => $ancho) {
                    $pagina['contenido'] .= $this->pdf->texto($x, $y - 21, 8, $nombre, true);
                    $x += $ancho;
                }
                $pagina['y'] -= 31;
                $encabezado = true;
            }
            $y = $pagina['y'];
            if ($indice % 2 === 0) {
                $pagina['contenido'] .= sprintf("0.96 0.97 0.98 rg 30 %d 535 %d re f\n", $y - $alto, $alto);
            }
            $x = 34;
            foreach ($celdas as $columna => $lineas) {
                foreach ($lineas as $numero => $linea) {
                    $pagina['contenido'] .= $this->pdf->texto($x, $y - 11 - $numero * 11, 8.5, $linea);
                }
                $x += $anchos[$columna];
            }
            $pagina['y'] -= $alto;
        }
    }

    private function fecha(string $fecha, string $formato = 'd-m-Y', ?string $zona = null): string
    {
        $valor = CarbonImmutable::parse($fecha, config('app.operational_timezone'));

        return ($zona ? $valor->setTimezone($zona) : $valor)->format($formato);
    }

    private function kilos(float $valor): string
    {
        return number_format($valor, 3, ',', '.');
    }
}

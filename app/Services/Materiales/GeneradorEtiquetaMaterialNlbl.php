<?php

namespace App\Services\Materiales;

use App\Services\Etiquetas\DocumentoNiceLabel;

class GeneradorEtiquetaMaterialNlbl
{
    private ?DocumentoNiceLabel $nicelabel = null;

    private function nicelabel(): DocumentoNiceLabel
    {
        return $this->nicelabel ??= new DocumentoNiceLabel;
    }

    /**
     * @param  array<int, array<string, mixed>>  $etiquetas
     * @param  array<string, mixed>  $perfil
     */
    public function generar(
        array $etiquetas,
        array $perfil,
        int $copias = 1,
        string $simbologia = 'code128',
    ): string {
        $archivos = [];

        foreach ($etiquetas as $etiqueta) {
            for ($copia = 1; $copia <= $copias; $copia++) {
                $nombre = $this->nombreFormato((string) $etiqueta['numero_folio'], $copia, $copias);
                $archivos[$nombre] = $this->formato(
                    $etiqueta,
                    $perfil,
                    $simbologia,
                    $nombre,
                );
            }
        }

        return $this->nicelabel()->archivo($archivos);
    }

    /**
     * @param  array<string, mixed>  $etiqueta
     * @param  array<string, mixed>  $perfil
     */
    private function formato(
        array $etiqueta,
        array $perfil,
        string $simbologia,
        string $nombre,
    ): string {
        [$ancho, $alto] = $this->dimensiones($perfil);
        $clasica = ($perfil['diseno'] ?? null) === DisenoEtiquetaClasicaMaterial::CODIGO;
        if ($clasica) {
            if ($simbologia !== 'code128') {
                throw new \DomainException('Clásica bodega utiliza código de barras Code 128.');
            }
            DisenoEtiquetaClasicaMaterial::validarPerfil($perfil);
            // El documento editable y el PDF representan la cara apaisada del papel.
            [$ancho, $alto] = [200000, 100000];
        }
        $items = $clasica
            ? $this->itemsClasica($etiqueta['clasica'])
            : (is_array($etiqueta['armado'] ?? null)
            ? $this->itemsArmado($etiqueta['armado'], $ancho, $alto, $simbologia)
            : $this->itemsEstandar($etiqueta, $ancho, $alto, $simbologia));

        return $this->nicelabel()->formato($nombre, $items, $ancho, $alto, $perfil);
    }

    /**
     * @param  array<string, mixed>  $etiqueta
     * @return array<int, string>
     */
    private function itemsEstandar(array $etiqueta, int $ancho, int $alto, string $simbologia): array
    {
        $margen = max(2500, (int) round($ancho * 0.04));
        $esQrVerticalLargo = $simbologia === 'qr'
            && $alto >= 150000
            && $alto >= ($ancho * 1.5);
        $limiteDetalles = $alto - 1200;
        $folio = (string) $etiqueta['numero_folio'];
        $textoFolio = 'Folio: '.$folio;
        $anchoFolio = $ancho - ($margen * 2);
        $tamanoFolio = $this->tamanoFolio(
            $textoFolio,
            $anchoFolio,
            $esQrVerticalLargo
                ? 16
                : max(14, min(22, (int) round($alto / 3500))),
        );
        $items = [];
        $z = 1;

        $items[] = $this->nicelabel()->texto(
            $textoFolio,
            $margen,
            $esQrVerticalLargo
                ? 5000
                : max(1800, (int) round($alto * 0.035)),
            $anchoFolio,
            $esQrVerticalLargo
                ? 18000
                : max(6500, (int) round($alto * 0.13)),
            $tamanoFolio,
            true,
            $z++,
            'Folio',
        );

        if ($simbologia === 'qr') {
            if ($esQrVerticalLargo) {
                $lado = max(18000, min(
                    $ancho - ($margen * 2),
                    (int) round($ancho * 0.55),
                ));
                $modulo = max(500, min(2400, (int) floor($lado / 25)));
                $qrX = intdiv($ancho - $lado, 2);
                $qrY = $alto - $margen - $lado;
                $items[] = $this->nicelabel()->qr(
                    $folio,
                    $qrX,
                    $qrY,
                    $modulo,
                    $z++,
                );
                $detalleAncho = $ancho - ($margen * 2);
                $detalleY = 34000;
                $limiteDetalles = $qrY - 4000;
            } else {
                $lado = max(18000, min(
                    (int) round($alto * 0.42),
                    (int) round($ancho * 0.38),
                ));
                $modulo = max(500, min(1800, (int) floor($lado / 25)));
                $items[] = $this->nicelabel()->qr(
                    $folio,
                    $ancho - $margen - $lado,
                    max(7000, (int) round($alto * 0.17)),
                    $modulo,
                    $z++,
                );
                $detalleAncho = max(16000, $ancho - ($margen * 3) - $lado);
                $detalleY = max(9500, (int) round($alto * 0.22));
            }
        } else {
            $barcodeY = max(8500, (int) round($alto * 0.17));
            $barcodeAlto = max(9000, (int) round($alto * 0.18));
            $items[] = $this->nicelabel()->code128(
                $folio,
                $margen,
                $barcodeY,
                $ancho - ($margen * 2),
                $barcodeAlto,
                $z++,
            );
            $detalleAncho = $ancho - ($margen * 2);
            $detalleY = $barcodeY + $barcodeAlto + max(5000, (int) round($alto * 0.08));
        }

        $lineas = [
            $etiqueta['cliente_codigo'].' · '.$etiqueta['cliente_nombre'],
            $etiqueta['item_codigo'].' · '.$etiqueta['item_nombre'],
            'Cantidad: '.$etiqueta['cantidad'].' '.$etiqueta['unidad_medida'],
            ...$this->lineasOrigen($etiqueta),
        ];
        if ($etiqueta['bloqueado']) {
            $lineas[] = 'BLOQUEADO: '.($etiqueta['motivo_bloqueo'] ?: 'Sin motivo');
        }

        $altoLineaBase = max(4200, (int) round($alto * 0.082));
        $altoDisponible = max(1, $limiteDetalles - $detalleY);
        $altoLinea = min(
            $altoLineaBase,
            max(3200, (int) floor($altoDisponible / max(1, count($lineas)))),
        );
        $tamanoBase = $esQrVerticalLargo
            ? 16
            : max(7, min(12, (int) round($alto / 6200)));
        foreach ($lineas as $indice => $linea) {
            $y = $detalleY + ($indice * $altoLinea);
            if ($y + $altoLinea > $limiteDetalles) {
                break;
            }
            $negrita = $indice < 3
                || ($etiqueta['bloqueado'] && $indice === count($lineas) - 1);
            $items[] = $this->nicelabel()->texto(
                (string) $linea,
                $margen,
                $y,
                $detalleAncho,
                $altoLinea,
                $esQrVerticalLargo
                    ? 16
                    : $this->tamanoDetalle(
                        (string) $linea,
                        $detalleAncho,
                        $tamanoBase,
                        $negrita,
                    ),
                $negrita,
                $z++,
                'Detalle '.($indice + 1),
            );
        }

        return $items;
    }

    /**
     * Tarja de armado: los datos de bodega en el orden de la tarja y el folio único con su
     * código. Las celdas no llevan bordes, para que el diseño se ajuste en ZebraDesigner.
     *
     * @param  array<string, mixed>  $tarja
     * @return array<int, string>
     */
    private function itemsArmado(array $tarja, int $ancho, int $alto, string $simbologia): array
    {
        $diseno = DisenoTarjaArmado::disponer($tarja, $ancho, $alto);
        $items = [];
        $z = 1;
        $codigo = $diseno['codigo'];
        if ($simbologia === 'qr') {
            $lado = (int) round(min($codigo['ancho'], $codigo['alto']));
            $items[] = $this->nicelabel()->qr(
                $codigo['valor'],
                (int) round($codigo['x'] + (($codigo['ancho'] - $lado) / 2)),
                (int) round($codigo['y']),
                max(300, (int) floor($lado / 25)),
                $z++,
            );
        } else {
            // Ancho del código: módulo de hasta 0,5 mm, centrado en su celda.
            $modulos = (11 * (mb_strlen($codigo['valor']) + 3)) + 13;
            $anchoCodigo = (int) min($codigo['ancho'], $modulos * 500);
            $items[] = $this->nicelabel()->code128(
                $codigo['valor'],
                (int) round($codigo['x'] + (($codigo['ancho'] - $anchoCodigo) / 2)),
                (int) round($codigo['y']),
                $anchoCodigo,
                (int) round($codigo['alto']),
                $z++,
            );
        }

        foreach ($diseno['textos'] as $texto) {
            // Micrómetros a puntos tipográficos.
            $tamano = max(4, (int) floor($texto['tamano'] / 1000 / 25.4 * 72));
            $items[] = $this->nicelabel()->texto(
                $texto['texto'],
                (int) round($texto['x']),
                (int) round($texto['y']),
                (int) round($texto['ancho']),
                (int) round($texto['alto']),
                $tamano,
                $texto['negrita'],
                $z++,
                'Tarja · '.$texto['nombre'],
            );
        }

        return $items;
    }

    private function itemsClasica(array $datos): array
    {
        $diseno = DisenoEtiquetaClasicaMaterial::disponer($datos);
        $items = [];
        $z = 1;
        $rectangulos = LogoAgrorosarioEtiqueta::rectangulos($diseno['logo']);
        foreach ($diseno['lineas'] as [$x1, $y1, $x2, $y2]) {
            $rectangulos[] = ['x' => min($x1, $x2), 'y' => min($y1, $y2), 'ancho' => max(0.25, abs($x2 - $x1)), 'alto' => max(0.25, abs($y2 - $y1))];
        }
        foreach ($rectangulos as $r) {
            $id = $this->nicelabel()->uuid('clasica-rectangulo|'.$z);
            $ancho = (int) round($r['ancho'] * 1000);
            $alto = (int) round($r['alto'] * 1000);
            $x = (int) round(($r['x'] + $r['ancho'] / 2) * 1000);
            $y = (int) round(($r['y'] + $r['alto'] / 2) * 1000);
            $items[] = <<<XML
<Item Type="RectangleDocumentItem">
  <Id>{$id}</Id><Name>Clásica · trazo {$z}</Name><Color>FF000000</Color>
  <FillColor>FF000000</FillColor><FillStyle>2</FillStyle><LineStyle>0</LineStyle>
  <SampleValue Type="StringContents" /><PrintAsGraphics>True</PrintAsGraphics>
  <Geometry Type="RectGeometry"><Width>{$ancho}</Width><Height>{$alto}</Height><Left>{$x}</Left><Top>{$y}</Top><AnchoringPoint>4</AnchoringPoint></Geometry>
  <ZOrder>{$z}</ZOrder><MergeName>Clásica · trazo {$z}</MergeName>
</Item>
XML;
            $z++;
        }
        foreach ($diseno['textos'] as $t) {
            $items[] = $this->nicelabel()->texto($t['valor'], (int) round($t['x'] * 1000), (int) round($t['y'] * 1000), (int) round($t['ancho'] * 1000), (int) round($t['alto'] * 1000), max(6, (int) floor($t['tamano'] / 25.4 * 72)), $t['negrita'], $z++, 'Clásica · '.$t['nombre'], $t['centrado']);
        }
        $c = $diseno['codigo'];
        $items[] = $this->nicelabel()->code128($c['valor'], (int) round($c['x'] * 1000), (int) round($c['y'] * 1000), (int) round($c['ancho'] * 1000), (int) round($c['alto'] * 1000), $z++, true);

        return $items;
    }

    /** @param array<string, mixed> $perfil */
    private function dimensiones(array $perfil): array
    {
        $ancho = max(1, (int) round(((float) $perfil['ancho_mm']) * 1000));
        $alto = max(1, (int) round(((float) $perfil['alto_mm']) * 1000));

        return ($perfil['orientacion'] ?? 'horizontal') === 'vertical'
            ? [min($ancho, $alto), max($ancho, $alto)]
            : [max($ancho, $alto), min($ancho, $alto)];
    }

    /** @param array<string, mixed> $etiqueta */
    private function lineasOrigen(array $etiqueta): array
    {
        if (($etiqueta['origen'] ?? 'recepcion') === 'transferencia_cliente') {
            return ['Transferencia desde: '.$etiqueta['folio_origen'],
                'Proveedor: '.($etiqueta['proveedor_nombre'] ?: '—').' · Lote: '.($etiqueta['lote_proveedor'] ?: '—'),
                'Ingreso original: '.($etiqueta['fecha_recepcion'] ?: '—')];
        }
        if (($etiqueta['origen'] ?? 'recepcion') === 'transformacion') {
            return [
                'Transformación: '.$etiqueta['orden_transformacion']
                    .' · Lote '.$etiqueta['numero_lote_transformacion'],
                'Lote material: '.($etiqueta['lote_proveedor'] ?: '—'),
            ];
        }

        return [
            'Guía: '.$etiqueta['numero_guia'].' · Lote: '.($etiqueta['lote_proveedor'] ?: '—'),
            'Proveedor: '.$etiqueta['proveedor_nombre'],
            'Fecha recepción: '.(($etiqueta['fecha_recepcion'] ?? null) ?: '—'),
        ];
    }

    private function tamanoFolio(string $texto, int $ancho, int $maximo): int
    {
        $caracteres = max(1, mb_strlen($texto));
        $anchoUtil = max(1, $ancho - 2000);
        $calculado = (int) floor(
            $anchoUtil / ($caracteres * 240),
        );

        return max(7, min($maximo, $calculado));
    }

    private function tamanoDetalle(
        string $texto,
        int $ancho,
        int $maximo,
        bool $negrita,
    ): int {
        $caracteres = max(1, mb_strlen($texto));
        $anchoUtil = max(1, $ancho - 2000);
        $micrometrosPorPunto = $negrita ? 320 : 260;
        $calculado = (int) floor(
            $anchoUtil / ($caracteres * $micrometrosPorPunto),
        );

        return max(4, min($maximo, $calculado));
    }

    private function nombreFormato(string $folio, int $copia, int $copias): string
    {
        $nombre = preg_replace('/[^A-Za-z0-9._-]+/', '-', $folio) ?: 'Etiqueta';

        return $copias > 1 ? "{$nombre}-copia-{$copia}" : $nombre;
    }
}

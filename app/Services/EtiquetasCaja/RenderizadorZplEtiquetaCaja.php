<?php

namespace App\Services\EtiquetasCaja;

/**
 * Traduce un diseño en milímetros a ZPL (Zebra y Bixolon en emulación ZPL) para el perfil dado.
 * El diseño apaisado se gira 90° en un perfil vertical, y se escala parejo para caber en el papel.
 */
final class RenderizadorZplEtiquetaCaja
{
    /** Ancho medio de un carácter de la fuente 0 respecto de su alto. */
    private const PROPORCION_CARACTER = 0.6;

    private int $dpi;

    private float $escala;

    private bool $girado;

    private float $altoDiseno;

    /** @param array<int, array<string, mixed>> $elementos */
    public function renderizar(array $elementos, float $anchoDisenoMm, float $altoDisenoMm, array $perfil, int $cantidad): string
    {
        $this->dpi = max(1, (int) $perfil['dpi']);
        [$anchoPapel, $altoPapel] = $this->dimensiones($perfil);
        $this->girado = $anchoPapel < $altoPapel && $anchoDisenoMm > $altoDisenoMm;
        $this->altoDiseno = $altoDisenoMm;
        $this->escala = $this->girado
            ? min($altoPapel / $anchoDisenoMm, $anchoPapel / $altoDisenoMm)
            : min($anchoPapel / $anchoDisenoMm, $altoPapel / $altoDisenoMm);

        $zpl = "^XA\n^CI28\n^PW{$this->puntos($anchoPapel, false)}\n^LL{$this->puntos($altoPapel, false)}\n^LH0,0\n";
        foreach ($elementos as $elemento) {
            $zpl .= match ($elemento['tipo']) {
                'texto' => $this->texto($elemento),
                'linea' => $this->caja($elemento, true),
                'recuadro' => $this->caja($elemento, (bool) ($elemento['relleno'] ?? false)),
                'code128' => $this->code128($elemento),
                'datamatrix' => $this->datamatrix($elemento),
            };
        }

        return $zpl.'^PQ'.max(1, $cantidad)."\n^XZ\n";
    }

    private function texto(array $e): string
    {
        if (trim((string) $e['valor']) === '') {
            return '';
        }
        [$x, $y] = $this->origen($e);
        $ancho = $this->puntos($e['w']);
        $alto = $this->puntos($e['h']);
        $caracteres = max(1, mb_strlen((string) $e['valor']));
        if ($caracteres * $alto * self::PROPORCION_CARACTER > $ancho) {
            $alto = max(8, (int) floor($ancho / ($caracteres * self::PROPORCION_CARACTER)));
        }

        return sprintf(
            "^FO%d,%d^A0%s,%d,%d^FB%d,1,0,%s,0%s^FH\\^FD%s^FS\n",
            $x, $y, $this->orientacion(), $alto, $alto, $ancho, $e['alineacion'] === 'C' ? 'C' : 'L',
            $e['inverso'] ? '^FR' : '', $this->campo((string) $e['valor']),
        );
    }

    private function caja(array $e, bool $relleno): string
    {
        [$x, $y] = $this->origen($e);
        $w = $this->puntos($this->girado ? $e['h'] : $e['w']);
        $h = $this->puntos($this->girado ? $e['w'] : $e['h']);
        $grosor = $relleno ? min($w, $h) : max(1, $this->puntos(0.3));

        return sprintf("^FO%d,%d^GB%d,%d,%d^FS\n", $x, $y, $w, $h, $grosor);
    }

    private function code128(array $e): string
    {
        if ($e['valor'] === '') {
            return '';
        }
        [$x, $y] = $this->origen($e);
        // Peor caso subconjunto B: 11 módulos por carácter más inicio, control y fin.
        $modulos = 11 * (strlen($e['valor']) + 3) + 13;
        $modulo = max(1, min(4, intdiv($this->puntos($e['w']), $modulos)));
        $alto = $this->puntos($e['h']);

        return sprintf("^BY%d,2,%d^FO%d,%d^BC%s,%d,N,N,N^FH\\^FD%s^FS\n", $modulo, $alto, $x, $y, $this->orientacion(), $alto, $this->campo($e['valor']));
    }

    private function datamatrix(array $e): string
    {
        if ($e['valor'] === '') {
            return '';
        }
        [$x, $y] = $this->origen($e);

        return sprintf("^FO%d,%d^BX%s,%d,200^FH\\^FD%s^FS\n", $x, $y, $this->orientacion(), max(1, $this->puntos($e['modulo'])), $this->campo($e['valor']));
    }

    /** Esquina superior izquierda del elemento en el papel; girado 90° horario si el perfil es vertical. */
    private function origen(array $e): array
    {
        if (! $this->girado) {
            return [$this->puntos($e['x']), $this->puntos($e['y'])];
        }

        return [$this->puntos($this->altoDiseno - $e['y'] - ($e['h'] ?? 0)), $this->puntos($e['x'])];
    }

    private function orientacion(): string
    {
        return $this->girado ? 'R' : 'N';
    }

    private function puntos(float $milimetros, bool $escalar = true): int
    {
        return max(1, (int) round((($escalar ? $milimetros * $this->escala : $milimetros) / 25.4) * $this->dpi));
    }

    /** @return array{float, float} ancho y alto del papel en mm, según la orientación del perfil */
    private function dimensiones(array $perfil): array
    {
        $ancho = (float) $perfil['ancho_mm'];
        $alto = (float) $perfil['alto_mm'];

        return ($perfil['orientacion'] ?? 'horizontal') === 'vertical'
            ? [min($ancho, $alto), max($ancho, $alto)]
            : [max($ancho, $alto), min($ancho, $alto)];
    }

    private function campo(string $valor): string
    {
        return str_replace(['\\', '^', '~', "\r", "\n"], ['\\5C', '\\5E', '\\7E', ' ', ' '], $valor);
    }
}

<?php

namespace App\Services\Etiquetas;

use DomainException;

/**
 * DataMatrix ECC 200 cuadrado de una sola región (10×10 a 26×26): hasta 44 palabras de datos, sobra para un
 * código de 40 caracteres. Codificación ASCII (pares de dígitos comprimidos), Reed-Solomon sobre GF(256)
 * con polinomio 301 y ubicación según ISO/IEC 16022 anexo F. Verificado contra un lector independiente.
 */
final class DataMatrixEcc200
{
    /** tamaño => [palabras de datos, palabras de corrección] */
    private const TAMANOS = [10 => [3, 5], 12 => [5, 7], 14 => [8, 10], 16 => [12, 12], 18 => [18, 14], 20 => [22, 18], 22 => [30, 20], 24 => [36, 24], 26 => [44, 28]];

    /** @var array<int, int> */
    private array $exp = [];

    /** @var array<int, int> */
    private array $log = [];

    /** @var array<int, array<int, ?int>> */
    private array $region = [];

    private int $filas = 0;

    private int $columnas = 0;

    /** @var array<int, int> */
    private array $palabras = [];

    public function __construct()
    {
        $x = 1;
        for ($i = 0; $i < 255; $i++) {
            $this->exp[$i] = $x;
            $this->log[$x] = $i;
            $x <<= 1;
            if ($x & 0x100) {
                $x ^= 0x12D;
            }
        }
        for ($i = 255; $i < 512; $i++) {
            $this->exp[$i] = $this->exp[$i - 255];
        }
    }

    /** @return array<int, int> palabras de datos (con relleno) seguidas de las de corrección */
    public function palabras(string $valor): array
    {
        [, $palabras] = $this->codificar($valor);

        return $palabras;
    }

    /** @return array<int, array<int, bool>> matriz completa con patrón de búsqueda; [fila][columna], true = módulo oscuro */
    public function matriz(string $valor): array
    {
        [$tamano, $palabras] = $this->codificar($valor);
        $region = $this->ubicar($tamano - 2, $palabras);
        $matriz = [];
        for ($y = 0; $y < $tamano; $y++) {
            for ($x = 0; $x < $tamano; $x++) {
                $matriz[$y][$x] = match (true) {
                    $x === 0, $y === $tamano - 1 => true,
                    $y === 0 => $x % 2 === 0,
                    $x === $tamano - 1 => $y % 2 === 1,
                    default => ($region[$y - 1][$x - 1] ?? 0) === 1,
                };
            }
        }

        return $matriz;
    }

    /** @return array{0: int, 1: array<int, int>} */
    private function codificar(string $valor): array
    {
        if ($valor === '' || ! preg_match('/^[\x00-\x7F]+$/D', $valor)) {
            throw new DomainException('El DataMatrix admite texto ASCII sin tildes ni ñ.');
        }
        $datos = [];
        $largo = strlen($valor);
        for ($i = 0; $i < $largo; $i++) {
            if ($i + 1 < $largo && ctype_digit($valor[$i]) && ctype_digit($valor[$i + 1])) {
                $datos[] = 130 + (int) substr($valor, $i, 2);
                $i++;

                continue;
            }
            $datos[] = ord($valor[$i]) + 1;
        }
        foreach (self::TAMANOS as $tamano => [$capacidad, $correccion]) {
            if (count($datos) > $capacidad) {
                continue;
            }
            if (count($datos) < $capacidad) {
                $datos[] = 129;
                while (count($datos) < $capacidad) {
                    $relleno = 129 + ((149 * (count($datos) + 1)) % 253) + 1;
                    $datos[] = $relleno > 254 ? $relleno - 254 : $relleno;
                }
            }

            return [$tamano, [...$datos, ...$this->correccion($datos, $correccion)]];
        }

        throw new DomainException('El código es demasiado largo para el DataMatrix de la etiqueta (máximo 44 palabras).');
    }

    /** @return array<int, int> */
    private function correccion(array $datos, int $n): array
    {
        $generador = [1];
        for ($i = 1; $i <= $n; $i++) {
            $siguiente = [];
            for ($j = 0; $j <= count($generador); $j++) {
                $siguiente[$j] = ($generador[$j] ?? 0) ^ ($j > 0 ? $this->multiplicar($generador[$j - 1], $this->exp[$i]) : 0);
            }
            $generador = $siguiente;
        }
        $resto = array_fill(0, $n, 0);
        foreach ($datos as $dato) {
            $factor = $dato ^ $resto[0];
            array_shift($resto);
            $resto[] = 0;
            for ($j = 0; $j < $n; $j++) {
                $resto[$j] ^= $this->multiplicar($generador[$j + 1], $factor);
            }
        }

        return $resto;
    }

    private function multiplicar(int $a, int $b): int
    {
        return $a === 0 || $b === 0 ? 0 : $this->exp[$this->log[$a] + $this->log[$b]];
    }

    /** @return array<int, array<int, ?int>> */
    private function ubicar(int $lado, array $palabras): array
    {
        $this->filas = $this->columnas = $lado;
        $this->palabras = $palabras;
        $this->region = array_fill(0, $lado, array_fill(0, $lado, null));
        $nrow = $ncol = $lado;
        $ch = 0;
        $row = 4;
        $col = 0;
        do {
            if ($row === $nrow && $col === 0) {
                $this->esquina($ch++, [[$nrow - 1, 0], [$nrow - 1, 1], [$nrow - 1, 2], [0, $ncol - 2], [0, $ncol - 1], [1, $ncol - 1], [2, $ncol - 1], [3, $ncol - 1]]);
            }
            if ($row === $nrow - 2 && $col === 0 && $ncol % 4 !== 0) {
                $this->esquina($ch++, [[$nrow - 3, 0], [$nrow - 2, 0], [$nrow - 1, 0], [0, $ncol - 4], [0, $ncol - 3], [0, $ncol - 2], [0, $ncol - 1], [1, $ncol - 1]]);
            }
            if ($row === $nrow - 2 && $col === 0 && $ncol % 8 === 4) {
                $this->esquina($ch++, [[$nrow - 3, 0], [$nrow - 2, 0], [$nrow - 1, 0], [0, $ncol - 2], [0, $ncol - 1], [1, $ncol - 1], [2, $ncol - 1], [3, $ncol - 1]]);
            }
            if ($row === $nrow + 4 && $col === 2 && $ncol % 8 === 0) {
                $this->esquina($ch++, [[$nrow - 1, 0], [$nrow - 1, $ncol - 1], [0, $ncol - 3], [0, $ncol - 2], [0, $ncol - 1], [1, $ncol - 3], [1, $ncol - 2], [1, $ncol - 1]]);
            }
            do {
                if ($row < $nrow && $col >= 0 && $this->region[$row][$col] === null) {
                    $this->utah($row, $col, $ch++);
                }
                $row -= 2;
                $col += 2;
            } while ($row >= 0 && $col < $ncol);
            $row++;
            $col += 3;
            do {
                if ($row >= 0 && $col < $ncol && $this->region[$row][$col] === null) {
                    $this->utah($row, $col, $ch++);
                }
                $row += 2;
                $col -= 2;
            } while ($row < $nrow && $col >= 0);
            $row += 3;
            $col++;
        } while ($row < $nrow || $col < $ncol);
        if ($this->region[$nrow - 1][$ncol - 1] === null) {
            $this->region[$nrow - 1][$ncol - 1] = $this->region[$nrow - 2][$ncol - 2] = 1;
            $this->region[$nrow - 1][$ncol - 2] = $this->region[$nrow - 2][$ncol - 1] = 0;
        }

        return $this->region;
    }

    private function utah(int $fila, int $columna, int $palabra): void
    {
        foreach ([[-2, -2], [-2, -1], [-1, -2], [-1, -1], [-1, 0], [0, -2], [0, -1], [0, 0]] as $bit => [$df, $dc]) {
            $this->modulo($fila + $df, $columna + $dc, $palabra, $bit + 1);
        }
    }

    /** @param array<int, array{int, int}> $puntos */
    private function esquina(int $palabra, array $puntos): void
    {
        foreach ($puntos as $bit => [$fila, $columna]) {
            $this->modulo($fila, $columna, $palabra, $bit + 1);
        }
    }

    private function modulo(int $fila, int $columna, int $palabra, int $bit): void
    {
        if ($fila < 0) {
            $fila += $this->filas;
            $columna += 4 - (($this->filas + 4) % 8);
        }
        if ($columna < 0) {
            $columna += $this->columnas;
            $fila += 4 - (($this->columnas + 4) % 8);
        }
        $this->region[$fila][$columna] = ($this->palabras[$palabra] >> (8 - $bit)) & 1;
    }
}

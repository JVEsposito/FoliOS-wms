<?php

namespace Tests\Unit\Etiquetas;

use App\Services\Etiquetas\DataMatrixEcc200;
use DomainException;
use PHPUnit\Framework\TestCase;

/** Matrices de referencia verificadas con un lector independiente (zxing-cpp). */
class DataMatrixEcc200Test extends TestCase
{
    private const REFERENCIAS = [
        '700006795' => [
            '101010101010',
            '110000010111',
            '100000001000',
            '101011000001',
            '111111010000',
            '101001011111',
            '101011011110',
            '110010101111',
            '100100110000',
            '110101110101',
            '100111001010',
            '111111111111',
        ],
        'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789-/.%' => [
            '101010101010101010101010',
            '101100000011110100011001',
            '100001101001010001010000',
            '101100001110010111101101',
            '100111000101001011000000',
            '100000110101011011101011',
            '111110010101000000111000',
            '101011000101010110001011',
            '100001010111011011001100',
            '101011010101110000010001',
            '100101100011110011110100',
            '101001010001101011001011',
            '110110100011111000101110',
            '110100101111011010000011',
            '111100111100100101111000',
            '110010111010011001010001',
            '111011010110111000011000',
            '101010011001000110110001',
            '101100101110111011110010',
            '100100001101110101000111',
            '101100000010010001000110',
            '111110111010001000101101',
            '101000000111000101100010',
            '111111111111111111111111',
        ],
    ];

    public function test_codewords_de_referencia_iso_para_123456(): void
    {
        $this->assertSame([142, 164, 186, 114, 25, 5, 88, 102], (new DataMatrixEcc200)->palabras('123456'));
    }

    public function test_matrices_coinciden_con_las_de_referencia(): void
    {
        foreach (self::REFERENCIAS as $valor => $filas) {
            $matriz = (new DataMatrixEcc200)->matriz($valor);
            $this->assertSame($filas, array_map(fn (array $fila): string => implode('', array_map('intval', $fila)), $matriz), $valor);
        }
    }

    public function test_patron_de_busqueda_y_tamano_segun_datos(): void
    {
        $servicio = new DataMatrixEcc200;
        foreach (['A' => 10, '700006795' => 12, 'PR-2612-0001' => 14, '1234567890123456789012345678901234567890' => 20] as $valor => $tamano) {
            $matriz = $servicio->matriz($valor);
            $this->assertCount($tamano, $matriz, $valor);
            for ($i = 0; $i < $tamano; $i++) {
                $this->assertTrue($matriz[$i][0], 'columna izquierda llena');
                $this->assertTrue($matriz[$tamano - 1][$i], 'fila inferior llena');
                $this->assertSame($i % 2 === 0, $matriz[0][$i], 'borde superior alternado');
                $this->assertSame($i % 2 === 1, $matriz[$i][$tamano - 1], 'borde derecho alternado');
            }
        }
    }

    public function test_cuarenta_caracteres_caben_y_mas_de_44_palabras_se_rechazan(): void
    {
        $this->assertCount(26, (new DataMatrixEcc200)->matriz(str_repeat('A', 44)));

        $this->expectException(DomainException::class);
        (new DataMatrixEcc200)->matriz(str_repeat('A', 45));
    }
}

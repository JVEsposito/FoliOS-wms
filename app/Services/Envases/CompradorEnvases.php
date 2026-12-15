<?php

namespace App\Services\Envases;

/**
 * Comprador de fruta comercial sin CSG que devuelve envases. En la cuenta corriente viaja con la forma de un
 * productor, con código «RUT 76.123.456-0», para agruparse y atribuirse igual sin tocar esa lógica; este
 * helper lo reconoce y arma su rótulo. Un CSG nunca empieza con «RUT ».
 */
final class CompradorEnvases
{
    public const PREFIJO = 'RUT ';

    /** RUT sin puntos y con guion («76123456-0»), o null si el dígito verificador no corresponde. */
    public static function normalizarRut(?string $valor): ?string
    {
        $rut = strtoupper(preg_replace('/[^0-9K]/i', '', (string) $valor) ?? '');
        if (strlen($rut) < 2 || ! ctype_digit(substr($rut, 0, -1))) {
            return null;
        }
        $cuerpo = ltrim(substr($rut, 0, -1), '0');
        $suma = 0;
        $multiplicador = 2;
        for ($indice = strlen($cuerpo) - 1; $indice >= 0; $indice--) {
            $suma += ((int) $cuerpo[$indice]) * $multiplicador;
            $multiplicador = $multiplicador === 7 ? 2 : $multiplicador + 1;
        }
        $esperado = match ($resultado = 11 - ($suma % 11)) {
            11 => '0',
            10 => 'K',
            default => (string) $resultado,
        };

        return $cuerpo !== '' && substr($rut, -1) === $esperado ? $cuerpo.'-'.$esperado : null;
    }

    /** «76.123.456-0» para mostrar. */
    public static function formatear(string $rut): string
    {
        [$cuerpo, $digito] = array_pad(explode('-', $rut, 2), 2, '');

        return number_format((int) $cuerpo, 0, ',', '.').'-'.$digito;
    }

    public static function codigo(string $rut): string
    {
        return self::PREFIJO.self::formatear($rut);
    }

    public static function esComprador(?string $codigo): bool
    {
        return $codigo !== null && str_starts_with($codigo, self::PREFIJO);
    }

    /** Rótulo de un productor o comprador para títulos y columnas: «CSG 90624 · NOMBRE» o «Comprador: NOMBRE (RUT …)». */
    public static function rotulo(?string $codigo, ?string $nombre, string $sinProductor = 'Sin productor asociado'): string
    {
        if ($codigo === null || trim($codigo) === '') {
            return $sinProductor;
        }
        if (self::esComprador($codigo)) {
            return 'Comprador: '.($nombre ?: 'sin razón social').' ('.substr($codigo, strlen(self::PREFIJO)).')';
        }

        return 'CSG '.$codigo.' · '.($nombre ?: 'Productor sin nombre');
    }
}

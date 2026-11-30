<?php

namespace App\Comex\Itinerarios;

use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/** Claves de comparación y formatos de fecha que comparten la lectura, la publicación y la búsqueda. */
final class Claves
{
    private const MESES = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];

    private const DIAS = [1 => 'lun', 2 => 'mar', 3 => 'mié', 4 => 'jue', 5 => 'vie', 6 => 'sáb', 7 => 'dom'];

    /** «Shanghái», «SHANGHAI» y «shanghai» comparten la clave SHANGHAI. */
    public static function de(?string $texto): string
    {
        return (string) preg_replace('/[^A-Z0-9]/', '', Str::upper(Str::ascii((string) $texto)));
    }

    /** 2026-12-04 → «04-dic». */
    public static function fecha(?string $fecha): string
    {
        if ($fecha === null || $fecha === '') {
            return '—';
        }
        $dia = CarbonImmutable::parse(substr($fecha, 0, 10));

        return $dia->format('d').'-'.self::MESES[$dia->month - 1];
    }

    /** 2026-11-25T13:00 → «mié 25-nov 13:00». */
    public static function momento(?string $momento): string
    {
        if ($momento === null || $momento === '') {
            return '—';
        }
        $valor = CarbonImmutable::parse($momento);

        return self::DIAS[$valor->dayOfWeekIso].' '.self::fecha($valor->toDateString()).' '.$valor->format('H:i');
    }

    public static function dias(string $desde, string $hasta): int
    {
        return (int) CarbonImmutable::parse($desde)->diffInDays(CarbonImmutable::parse($hasta), false);
    }
}

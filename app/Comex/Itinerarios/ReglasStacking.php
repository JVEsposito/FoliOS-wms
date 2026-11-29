<?php

namespace App\Comex\Itinerarios;

use Carbon\CarbonImmutable;

/**
 * Ventanas estimadas a partir de una regla semanal del servicio, como «Stacking: desde jueves
 * 08:00 hasta sábado 21:00». El cierre es el último día de la regla antes del día del zarpe, y
 * la apertura, el último día de apertura antes del cierre. Una ventana publicada para la nave
 * (cuadro de stacking) siempre prevalece sobre la estimada.
 */
final class ReglasStacking
{
    /**
     * @param  array{tipo: string, desde_dia: int, desde_hora: string, hasta_dia: int, hasta_hora: string, nota: ?string}  $regla
     * @return array{tipo: string, desde: string, hasta: string, nota: ?string, estimada: true}
     */
    public static function ventana(string $zarpe, array $regla): array
    {
        $cierre = CarbonImmutable::parse($zarpe)->subDay();
        while ($cierre->dayOfWeekIso !== $regla['hasta_dia']) {
            $cierre = $cierre->subDay();
        }
        $apertura = $cierre;
        while ($apertura->dayOfWeekIso !== $regla['desde_dia'] || ($apertura->equalTo($cierre) && $regla['desde_hora'] >= $regla['hasta_hora'])) {
            $apertura = $apertura->subDay();
        }

        return [
            'tipo' => $regla['tipo'],
            'desde' => $apertura->toDateString().'T'.$regla['desde_hora'],
            'hasta' => $cierre->toDateString().'T'.$regla['hasta_hora'],
            'nota' => $regla['nota'],
            'estimada' => true,
        ];
    }
}

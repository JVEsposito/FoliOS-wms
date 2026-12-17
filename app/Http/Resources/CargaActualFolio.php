<?php

namespace App\Http\Resources;

use App\Enums\EstadoCarga;
use App\Models\Folio;

final class CargaActualFolio
{
    /** @return array<string, mixed>|null */
    public static function desde(Folio $folio): ?array
    {
        $asignacion = $folio->relationLoaded('asignacionCargaActual') ? $folio->asignacionCargaActual : null;
        $carga = $asignacion?->relationLoaded('carga') ? $asignacion->carga : null;
        if (! $carga || ! in_array($carga->estado, EstadoCarga::visiblesEnOperacion(), true)) {
            return null;
        }

        // Una carga puede reunir varios instructivos. Nunca elegir el primero por defecto.
        $embarque = $carga->relationLoaded('embarque') ? $carga->embarque : null;
        $instructivos = $embarque?->relationLoaded('instructivos') ? $embarque->instructivos : null;
        $instructivo = $asignacion->instructivo_embarque_id
            ? $instructivos?->firstWhere('id', $asignacion->instructivo_embarque_id)
            : ($instructivos?->count() === 1 ? $instructivos->first() : null);
        $externo = trim((string) $instructivo?->numero_externo);
        if ($externo === '') {
            $externo = trim((string) $carga->numero_orden_externa);
        }

        return [
            'id' => $carga->id,
            'codigo' => $carga->codigo,
            'numero_externo' => $externo !== '' ? $externo : null,
            'estado' => $carga->estado->value,
            'prioridad' => $carga->prioridad->value,
            'version' => $carga->version,
        ];
    }
}

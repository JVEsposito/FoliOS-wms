<?php

namespace App\Services\Estiba;

use App\Models\ManiobraOperacional;
use App\Models\TareaMovimiento;

final class FechasManiobra
{
    /** @return array{creada_at: ?string, asignada_at: ?string, resumen: string}|null */
    public static function para(ManiobraOperacional|TareaMovimiento $origen): ?array
    {
        // Avanzar de paso puede renovar la reserva de la tarea. La maniobra
        // conserva la fecha de la asignación del conjunto al camarero.
        if ($origen instanceof TareaMovimiento && $origen->maniobra_operacional_id) {
            if (! $origen->relationLoaded('maniobraOperacional') || ! $origen->maniobraOperacional) {
                return null;
            }
            $origen = $origen->maniobraOperacional;
        }

        $zona = config('app.operational_timezone');
        $creada = $origen->created_at?->copy()->setTimezone($zona);
        // Una liberación parcial conserva el inicio físico aunque ya no haya responsable.
        $asignada = $origen->responsable_user_id ? $origen->asumida_at?->copy()->setTimezone($zona) : null;
        if (! $creada && ! $asignada) {
            return null;
        }

        $partes = [];
        if ($asignada) {
            $partes[] = 'Asignada '.$asignada->format('d-m-Y H:i');
        }
        if ($creada && (! $asignada || ! $creada->isSameMinute($asignada))) {
            $partes[] = 'Creada '.$creada->format('d-m-Y H:i');
        }

        return [
            'creada_at' => $creada?->toAtomString(),
            'asignada_at' => $asignada?->toAtomString(),
            'resumen' => implode(' · ', $partes),
        ];
    }
}

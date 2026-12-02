<?php

namespace App\Http\Requests\Concerns;

use App\Services\Autorizacion\AlcanceOperacionalUsuario;

/**
 * Reglas compartidas del despacho atrasado (nuevo y sobre una carga existente): hora real de
 * salida, andén, camión, motivo obligatorio y los datos de embarque opcionales del cierre normal.
 */
trait ReglasDespachoAtrasado
{
    public function authorize(): bool
    {
        return $this->user()
            && app(AlcanceOperacionalUsuario::class)->puedeRegularizarDespachoFrigorifico($this->user());
    }

    /** @return array<string, mixed> */
    protected function reglasDespachoAtrasado(): array
    {
        $campos = ['numero_guia', 'orden_embarque', 'booking', 'sps', 'dus', 'sello_sag', 'contenedor', 'destino', 'puerto_embarque'];
        $reglas = ['datos_embarque' => ['nullable', 'array:'.implode(',', $campos)]];
        foreach ($campos as $campo) {
            $reglas['datos_embarque.'.$campo] = ['nullable', 'string', $campo === 'destino' ? 'max:250' : 'max:150'];
        }

        return [
            ...$reglas,
            'operacion_id' => ['required', 'uuid'],
            'ocurrido_at' => ['required', 'date', 'before_or_equal:now'],
            'anden_id' => ['required', 'uuid'],
            'patente' => ['required', 'string', 'max:20'],
            'conductor' => ['required', 'string', 'max:150'],
            'motivo' => ['required', 'string', 'min:10', 'max:1000'],
            'observacion' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['ocurrido_at' => 'fecha y hora real de salida', 'anden_id' => 'andén', 'motivo' => 'motivo'];
    }
}

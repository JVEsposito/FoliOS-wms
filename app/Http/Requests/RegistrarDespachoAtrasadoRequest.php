<?php

namespace App\Http\Requests;

use App\Enums\PrioridadCarga;
use App\Http\Requests\Concerns\ReglasDespachoAtrasado;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RegistrarDespachoAtrasadoRequest extends FormRequest
{
    use ReglasDespachoAtrasado;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            ...$this->reglasDespachoAtrasado(),
            'folios' => ['required', 'array', 'min:1', 'max:26'],
            'folios.*' => ['required', 'string', 'max:100', 'distinct:strict'],
            'numero_orden_externa' => ['nullable', 'string', 'max:100'],
            'prioridad' => ['sometimes', Rule::enum(PrioridadCarga::class)],
        ];
    }
}

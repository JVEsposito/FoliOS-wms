<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ReglasDespachoAtrasado;
use Illuminate\Foundation\Http\FormRequest;

class CerrarCargaAtrasadaRequest extends FormRequest
{
    use ReglasDespachoAtrasado;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return $this->reglasDespachoAtrasado();
    }
}

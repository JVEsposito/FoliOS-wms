<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Datos que faltan en un embarque cuya carga ya empezó o terminó. Solo transporte y
 * documentos: fechas, cliente, pallets y destinos siguen las reglas de Cargas.
 */
class CompletarEmbarqueRequest extends FormRequest
{
    public const CAMPOS = ['nave_vuelo', 'transportista', 'contenedor', 'sello', 'patente_camion', 'patente_trasera', 'documentos'];

    public const CAMPOS_INSTRUCTIVO = ['recibidor', 'booking', 'sps', 'dus', 'planilla_sag', 'sello_sag'];

    public function authorize(): bool
    {
        return $this->user()?->can('gestionar-cargas') === true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'version_esperada' => ['required', 'integer', 'min:1'],
            'nave_vuelo' => ['nullable', 'string', 'max:150'],
            'transportista' => ['nullable', 'string', 'max:180'],
            'puerto_embarque_id' => ['nullable', 'uuid', Rule::exists('puertos', 'id')->where('activo', true)],
            'contenedor' => ['nullable', 'string', 'max:100'],
            'sello' => ['nullable', 'string', 'max:100'],
            'patente_camion' => ['nullable', 'string', 'max:30'],
            'patente_trasera' => ['nullable', 'string', 'max:30'],
            'documentos' => ['nullable', 'string', 'max:2000'],
            'instructivos' => ['sometimes', 'array', 'max:20'],
            'instructivos.*.id' => ['required', 'uuid', 'distinct'],
            'instructivos.*.recibidor' => ['nullable', 'string', 'max:180'],
            'instructivos.*.puerto_destino_id' => ['nullable', 'uuid', Rule::exists('puertos', 'id')->where('activo', true)],
            'instructivos.*.booking' => ['nullable', 'string', 'max:150'],
            'instructivos.*.sps' => ['nullable', 'string', 'max:150'],
            'instructivos.*.dus' => ['nullable', 'string', 'max:150'],
            'instructivos.*.planilla_sag' => ['nullable', 'string', 'max:150'],
            'instructivos.*.sello_sag' => ['nullable', 'string', 'max:150'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $texto = fn (mixed $v): mixed => is_string($v) ? (trim($v) === '' ? null : trim($v)) : $v;
        $datos = [];
        foreach (self::CAMPOS as $campo) {
            $datos[$campo] = $texto($this->input($campo));
        }
        foreach (['patente_camion', 'patente_trasera'] as $campo) {
            $datos[$campo] = is_string($datos[$campo]) ? mb_strtoupper($datos[$campo]) : $datos[$campo];
        }
        $datos['puerto_embarque_id'] = $texto($this->input('puerto_embarque_id'));
        if ($this->has('instructivos')) {
            $datos['instructivos'] = collect((array) $this->input('instructivos'))->map(fn (mixed $fila): mixed => is_array($fila)
                ? [...$fila, ...collect([...self::CAMPOS_INSTRUCTIVO, 'puerto_destino_id'])->mapWithKeys(fn (string $c): array => [$c => $texto($fila[$c] ?? null)])->all()]
                : $fila)->all();
        }
        $this->merge($datos);
    }
}

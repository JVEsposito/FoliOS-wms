<?php

namespace App\Http\Requests;

use App\Enums\ContenidoCamara;
use App\Enums\SentidoNumeracionBandas;
use App\Models\User;
use App\Services\Autorizacion\AlcanceOperacionalUsuario;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class CrearCamaraRequest extends FormRequest
{
    public function authorize(): bool
    {
        $usuario = $this->user();
        $contenido = ContenidoCamara::tryFrom((string) $this->input('contenido'));

        return $usuario instanceof User
            && $contenido instanceof ContenidoCamara
            && app(AlcanceOperacionalUsuario::class)->puedeCrearCamara($usuario, $contenido);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'nombre' => ['required', 'string', 'min:3', 'max:150'],
            'tipo' => [
                'required',
                Rule::in(['transito', 'almacenaje', 'preparacion', 'despacho']),
            ],
            'contenido' => ['required', Rule::enum(ContenidoCamara::class)],
            'bandas' => ['required', 'integer', 'min:1', 'max:40'],
            'posiciones_por_banda' => ['required', 'integer', 'min:1', 'max:40'],
            'niveles' => ['required', 'integer', 'min:1', 'max:10'],
            // Plano MP: bins que admite cada columna. Solo aplica a cámaras de materia prima.
            'altura_maxima_bins' => ['nullable', 'integer', 'min:1', 'max:30'],
            'sentido_numeracion_bandas' => [
                'sometimes',
                Rule::enum(SentidoNumeracionBandas::class),
            ],
            'posiciones_fuera_servicio' => ['sometimes', 'array', 'max:1000'],
            'posiciones_fuera_servicio.*' => [
                'required',
                'array:banda,posicion,nivel',
            ],
            'posiciones_fuera_servicio.*.banda' => ['required', 'integer', 'min:1'],
            'posiciones_fuera_servicio.*.posicion' => ['required', 'integer', 'min:1'],
            'posiciones_fuera_servicio.*.nivel' => ['required', 'integer', 'min:1'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $usuario = $this->user();
        $contenidoForzado = $usuario instanceof User
            ? app(AlcanceOperacionalUsuario::class)->contenidoForzadoCreacion($usuario)
            : null;

        $this->merge([
            'contenido' => $contenidoForzado?->value
                ?? $this->input('contenido', ContenidoCamara::Productos->value),
        ]);
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $bandas = (int) $this->input('bandas');
            $posiciones = (int) $this->input('posiciones_por_banda');
            $niveles = (int) $this->input('niveles');

            if ($bandas * $posiciones * $niveles > 1000) {
                $validator->errors()->add(
                    'bandas',
                    'Una cámara no puede superar 1.000 posiciones configuradas.',
                );
            }

            $coordenadas = [];

            foreach ($this->input('posiciones_fuera_servicio', []) as $indice => $item) {
                $banda = (int) $item['banda'];
                $posicion = (int) $item['posicion'];
                $nivel = (int) $item['nivel'];
                $clave = "{$banda}:{$posicion}:{$nivel}";

                if ($banda > $bandas || $posicion > $posiciones || $nivel > $niveles) {
                    $validator->errors()->add(
                        "posiciones_fuera_servicio.{$indice}",
                        'La posición fuera de servicio no pertenece al plano indicado.',
                    );
                }

                if (isset($coordenadas[$clave])) {
                    $validator->errors()->add(
                        "posiciones_fuera_servicio.{$indice}",
                        'La posición fuera de servicio está repetida.',
                    );
                }

                $coordenadas[$clave] = true;
            }
        }];
    }
}

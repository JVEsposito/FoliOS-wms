<?php

namespace App\Http\Requests;

use App\Enums\ConceptoEnvasesRomana;
use App\Enums\PropiedadEnvase;
use App\Enums\TipoCamionRomana;
use App\Enums\TipoEnvaseRomana;
use App\Enums\TipoRecepcionRomana;
use App\Enums\TipoServicioRomana;
use App\Models\RecepcionRomana;
use App\Rules\RutChileno;
use App\Services\Romana\ServicioTarasRomana;
use App\Services\Temporadas\ServicioTemporadaActiva;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class CrearRecepcionRomanaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('operar-romana') === true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $esSoloEnvases = $this->input('tipo_recepcion') === TipoRecepcionRomana::SoloEnvases->value;
        $esDevolucion = $esSoloEnvases && $this->input('concepto_envases') === ConceptoEnvasesRomana::Devolucion->value;
        $esComprador = $esDevolucion && $this->input('devolucion_origen') === 'comprador';
        $requierePesoBruto = $this->input('tipo_recepcion') === TipoRecepcionRomana::FrutaConEnvases->value;

        return [
            'operacion_id' => ['required', 'uuid'],
            'temporada_id' => ['required', 'uuid', Rule::exists('temporadas', 'id')->where('id', app(ServicioTemporadaActiva::class)->buscar()?->id)],
            'cliente_id' => ['required', 'uuid', Rule::exists('clientes', 'id')->where('activo', true)],
            'tipo_recepcion' => ['required', Rule::enum(TipoRecepcionRomana::class)],
            'especie_validacion_id' => [
                Rule::requiredIf(! $esSoloEnvases),
                'nullable', 'uuid',
                Rule::exists('especies_validacion', 'id')->where('temporada_id', $this->input('temporada_id'))->where('activo', true),
            ],
            'fecha_ingreso' => [
                'nullable',
                Rule::requiredIf($esSoloEnvases),
                'date_format:Y-m-d',
                'before_or_equal:'.CarbonImmutable::now(config('app.operational_timezone'))->toDateString(),
            ],
            'concepto_envases' => [
                'nullable',
                Rule::requiredIf($esSoloEnvases),
                Rule::enum(ConceptoEnvasesRomana::class),
            ],
            // Devolución: el productor CSG al que se abonan los envases y, si se conoce, la guía de salida devuelta.
            'devolucion_origen' => ['nullable', Rule::in(['productor', 'comprador'])],
            // Comprador de fruta comercial sin CSG: se identifica por RUT y razón social.
            'devolucion_comprador_rut' => ['nullable', Rule::requiredIf($esComprador), new RutChileno('Ingresa un RUT de comprador válido.')],
            'devolucion_comprador_nombre' => ['nullable', Rule::requiredIf($esComprador), 'string', 'min:3', 'max:150'],
            'devolucion_productor_csg_id' => [
                'nullable',
                Rule::requiredIf($esDevolucion && ! $esComprador),
                'uuid',
                Rule::exists('productores_csg', 'id'),
            ],
            'devolucion_guia_salida' => ['nullable', 'string', 'max:80'],
            // La fecha retroactiva conserva la hora del registro; en una devolución se puede indicar la real.
            'hora_ingreso' => ['nullable', 'date_format:H:i'],
            'tipo_servicio' => [
                'nullable',
                Rule::requiredIf($this->input('tipo_recepcion') !== TipoRecepcionRomana::SoloEnvases->value),
                Rule::enum(TipoServicioRomana::class),
            ],
            'envases' => ['required', 'array', 'min:1', 'max:'.count(TipoEnvaseRomana::cases())],
            'envases.*.tipo_envase' => ['required', 'distinct', Rule::enum(TipoEnvaseRomana::class)],
            'envases.*.cantidad' => ['required', 'integer', 'min:1', 'max:100000'],
            'envases.*.propiedad' => ['sometimes', 'required', Rule::enum(PropiedadEnvase::class)],
            // Pesaje acumulativo: tara por envase de cada tipo que se pesará en tandas.
            'envases.*.tara_unitaria' => ['sometimes', 'nullable', 'numeric', 'min:0.001', 'max:1000', 'decimal:0,3'],
            // Contrato anterior, de un solo tipo: el envase pesado y su tara.
            'tipo_envase_pesaje' => [
                'nullable',
                Rule::enum(TipoEnvaseRomana::class),
            ],
            'tara_unitaria_envase' => [
                'nullable',
                'numeric',
                'min:0.001',
                'max:1000',
                'decimal:0,3',
            ],
            'numero_guia_despacho' => ['required_without:guias', 'nullable', 'string', 'max:80'],
            'guias' => ['sometimes', 'array', 'min:1', 'max:20'],
            'guias.*.numero_guia_despacho' => ['required_with:guias', 'string', 'max:80'],
            'guias.*.envases' => ['required_with:guias', 'array', 'min:1', 'max:'.count(TipoEnvaseRomana::cases())],
            'guias.*.envases.*.tipo_envase' => ['required', Rule::enum(TipoEnvaseRomana::class)],
            'guias.*.envases.*.cantidad' => ['required', 'integer', 'min:1', 'max:100000'],
            'patente_camion' => ['required', 'regex:/^[A-Z0-9]{5,8}$/'],
            'tipo_camion' => ['required', Rule::enum(TipoCamionRomana::class)],
            'patente_carro' => ['nullable', 'regex:/^[A-Z0-9]{5,8}$/'],
            'rut_conductor' => ['required', new RutChileno],
            'nombre_conductor' => ['required', 'string', 'max:150'],
            'peso_bruto' => [
                'nullable',
                Rule::requiredIf($requierePesoBruto),
                'numeric',
                'min:1',
                'max:200000',
                'decimal:0,3',
            ],
            'observacion' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'temporada_id.required' => 'Selecciona la temporada operacional.',
            'temporada_id.exists' => 'La temporada seleccionada no es la temporada global activa.',
            'cliente_id.required' => 'Selecciona el cliente del servicio.',
            'cliente_id.exists' => 'El cliente seleccionado no está activo.',
            'tipo_recepcion.required' => 'Selecciona el tipo de recepción.',
            'especie_validacion_id.required' => 'Selecciona la especie de la fruta recibida.',
            'fecha_ingreso.required' => 'Selecciona la fecha de ingreso de los envases.',
            'fecha_ingreso.date_format' => 'La fecha de ingreso de los envases no es válida.',
            'fecha_ingreso.before_or_equal' => 'La fecha de ingreso de los envases no puede ser futura.',
            'concepto_envases.required' => 'Indica si los envases ingresan por compra, arriendo o devolución de un productor.',
            'devolucion_productor_csg_id.required' => 'Selecciona el productor CSG que devuelve los envases.',
            'devolucion_origen.in' => 'Indica si devuelve un productor CSG o un comprador sin CSG.',
            'devolucion_comprador_rut.required' => 'Ingresa el RUT del comprador que devuelve los envases.',
            'devolucion_comprador_nombre.required' => 'Ingresa la razón social del comprador.',
            'devolucion_comprador_nombre.min' => 'La razón social del comprador debe tener al menos 3 caracteres.',
            'devolucion_comprador_nombre.max' => 'La razón social del comprador admite hasta 150 caracteres.',
            'devolucion_productor_csg_id.exists' => 'El productor CSG seleccionado no existe.',
            'devolucion_guia_salida.max' => 'La guía de salida devuelta admite hasta 80 caracteres.',
            'hora_ingreso.date_format' => 'Indica la hora del reingreso en formato HH:MM.',
            'tipo_servicio.required' => 'Selecciona el servicio contratado para la fruta.',
            'envases.required' => 'Registra al menos un tipo de envase declarado en la guía.',
            'envases.*.tipo_envase.distinct' => 'Cada tipo de envase puede declararse solo una vez.',
            'envases.*.cantidad.min' => 'La guía debe declarar al menos una unidad por tipo de envase.',
            'envases.*.propiedad.required' => 'Selecciona si los envases son del cliente, propios o arrendados por planta.',
            'envases.*.propiedad' => 'La propiedad debe ser del cliente, propia o arrendada.',
            'envases.*.tara_unitaria.min' => 'La tara por envase debe ser mayor que cero.',
            'envases.*.tara_unitaria.max' => 'La tara por envase no puede superar 1.000 kg.',
            'tara_unitaria_envase.min' => 'La tara unitaria debe ser mayor que cero.',
            'guias.*.numero_guia_despacho.required_with' => 'Ingresa el número de cada guía del camión.',
            'guias.*.envases.required_with' => 'Declara los envases de cada guía.',
            'guias.*.envases.*.cantidad.min' => 'Cada guía debe declarar cantidades positivas.',
            'guias.max' => 'Un camión admite hasta 20 guías.',
            'numero_guia_despacho.required_without' => 'Ingresa el número de guía de despacho.',
            'numero_guia_despacho.required' => 'Ingresa el número de guía de despacho.',
            'patente_camion.required' => 'Ingresa la patente del camión.',
            'patente_camion.regex' => 'Ingresa una patente de camión válida, sin puntos ni guiones.',
            'tipo_camion.required' => 'Selecciona el tipo de camión.',
            'tipo_camion' => 'Selecciona camión termo o camión plano.',
            'patente_carro.regex' => 'Ingresa una patente de carro válida, sin puntos ni guiones.',
            'nombre_conductor.required' => 'Ingresa el nombre del conductor.',
            'peso_bruto.required' => 'Ingresa el peso bruto capturado por la romana.',
            'peso_bruto.max' => 'El peso bruto supera el máximo operacional de 200.000 kg.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($this->input('tipo_recepcion') === TipoRecepcionRomana::SoloEnvases->value
                && $this->input('concepto_envases') === ConceptoEnvasesRomana::Devolucion->value) {
                // Cada tipo vuelve con la propiedad con que salió: propios, arrendados o del cliente.
                foreach ((array) $this->input('envases', []) as $indice => $envase) {
                    if (is_array($envase) && empty($envase['propiedad'])) {
                        $validator->errors()->add("envases.{$indice}.propiedad", 'Indica la propiedad de cada envase devuelto: del cliente, propio o arrendado.');
                    }
                }

                return;
            }
            if ($this->input('tipo_recepcion') !== TipoRecepcionRomana::FrutaPesajeEnvases->value) {
                return;
            }

            // Uno o más tipos de envase con fruta, cada uno con su tara por envase.
            $envases = collect($this->input('envases', []))->filter(fn (mixed $envase): bool => is_array($envase));
            $tipoPesaje = $this->input('tipo_envase_pesaje');
            if ($tipoPesaje !== null && ! $envases->contains(fn (array $envase): bool => ($envase['tipo_envase'] ?? null) === $tipoPesaje)) {
                $validator->errors()->add(
                    'tipo_envase_pesaje',
                    'El envase seleccionado debe coincidir con el declarado en la guía.',
                );
            }
            foreach ($envases as $indice => $envase) {
                $tipo = TipoEnvaseRomana::tryFrom((string) ($envase['tipo_envase'] ?? ''));
                if (! $tipo) {
                    continue;
                }
                if (! $tipo->contieneFruta()) {
                    $validator->errors()->add(
                        "envases.{$indice}.tipo_envase",
                        "El pesaje acumulativo solo admite envases con fruta: {$tipo->etiqueta()} no contiene fruta.",
                    );

                    continue;
                }
                $tara = $envase['tara_unitaria'] ?? ($tipo->value === $tipoPesaje ? $this->input('tara_unitaria_envase') : null);
                $taras = app(ServicioTarasRomana::class);
                if ($taras->esFija($tipo->value)) {
                    $recepcion = $this->route('recepcion');
                    $valorOficial = $taras->paraRecepcion(
                        $recepcion instanceof RecepcionRomana ? $recepcion : null,
                        $tipo->value,
                    );
                    if ($tara !== null && $tara !== '' && abs((float) $tara - $valorOficial) > 0.0005) {
                        $validator->errors()->add("envases.{$indice}.tara_unitaria",
                            "La tara oficial de {$tipo->etiqueta()} es ".number_format($valorOficial, 3, ',', '.').' kg y no se edita en Romana.');
                    }

                    continue;
                }
                if ($tara === null || $tara === '') {
                    $validator->errors()->add(
                        "envases.{$indice}.tara_unitaria",
                        "Configura la tara por envase de {$tipo->etiqueta()}.",
                    );
                }
            }
        });
    }

    protected function prepareForValidation(): void
    {
        $tipoRecepcion = (string) $this->input('tipo_recepcion');
        $esDevolucion = $tipoRecepcion === TipoRecepcionRomana::SoloEnvases->value
            && $this->input('concepto_envases') === ConceptoEnvasesRomana::Devolucion->value;
        $guiaDevuelta = mb_strtoupper(trim((string) $this->input('devolucion_guia_salida')));
        $esComprador = $esDevolucion && $this->input('devolucion_origen') === 'comprador';
        $nombreComprador = mb_strtoupper(preg_replace('/\s+/u', ' ', trim((string) $this->input('devolucion_comprador_nombre'))) ?? '');
        $this->merge([
            // Sin origen se asume productor: así se conserva el contrato anterior.
            'devolucion_origen' => $esDevolucion ? ($this->input('devolucion_origen') ?: 'productor') : null,
            'devolucion_productor_csg_id' => $esDevolucion && ! $esComprador ? $this->input('devolucion_productor_csg_id') : null,
            'devolucion_comprador_rut' => $esComprador && filled($this->input('devolucion_comprador_rut')) ? $this->normalizarRut($this->input('devolucion_comprador_rut')) : null,
            'devolucion_comprador_nombre' => $esComprador && $nombreComprador !== '' ? $nombreComprador : null,
            'devolucion_guia_salida' => $esDevolucion && $guiaDevuelta !== '' ? $guiaDevuelta : null,
            'hora_ingreso' => $esDevolucion && filled($this->input('hora_ingreso')) ? trim((string) $this->input('hora_ingreso')) : null,
            'concepto_envases' => $tipoRecepcion === TipoRecepcionRomana::SoloEnvases->value
                ? $this->input('concepto_envases')
                : null,
            'fecha_ingreso' => $tipoRecepcion === TipoRecepcionRomana::SoloEnvases->value
                ? $this->input('fecha_ingreso')
                : null,
            'tipo_servicio' => $tipoRecepcion === TipoRecepcionRomana::SoloEnvases->value
                ? 'almacenaje'
                : $this->input('tipo_servicio'),
            'tipo_envase_pesaje' => $tipoRecepcion === TipoRecepcionRomana::FrutaPesajeEnvases->value
                ? $this->input('tipo_envase_pesaje')
                : null,
            'tara_unitaria_envase' => $tipoRecepcion === TipoRecepcionRomana::FrutaPesajeEnvases->value
                ? $this->input('tara_unitaria_envase')
                : null,
            'peso_bruto' => ($tipoRecepcion === TipoRecepcionRomana::SoloEnvases->value
                || $tipoRecepcion === TipoRecepcionRomana::FrutaPesajeEnvases->value)
                    ? null
                    : $this->input('peso_bruto'),
            'numero_guia_despacho' => mb_strtoupper(trim((string) ($this->input('numero_guia_despacho') ?: $this->input('guias.0.numero_guia_despacho')))),
            'patente_camion' => $this->normalizarPatente($this->input('patente_camion')),
            'patente_carro' => $this->normalizarPatente($this->input('patente_carro')),
            'rut_conductor' => $this->normalizarRut($this->input('rut_conductor')),
            'nombre_conductor' => trim((string) $this->input('nombre_conductor')),
            'observacion' => filled($this->input('observacion')) ? trim((string) $this->input('observacion')) : null,
        ]);
    }

    private function normalizarPatente(mixed $valor): ?string
    {
        $patente = strtoupper(preg_replace('/[^A-Z0-9]/i', '', (string) $valor) ?? '');

        return $patente !== '' ? $patente : null;
    }

    private function normalizarRut(mixed $valor): string
    {
        $rut = strtoupper(preg_replace('/[^0-9K]/i', '', (string) $valor) ?? '');

        return strlen($rut) > 1 ? substr($rut, 0, -1).'-'.substr($rut, -1) : $rut;
    }
}

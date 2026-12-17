<?php

namespace App\Services\EtiquetasCaja;

use App\Exceptions\ConflictoOperacion;
use App\Exceptions\OperacionNoAutorizada;
use App\Models\Folio;
use App\Models\ImpresionEtiquetaCaja;
use App\Models\PerfilImpresionEtiqueta;
use App\Models\PlantillaEtiquetaCaja;
use App\Models\User;
use App\Services\Temporadas\GuardiaTemporadaActiva;
use App\Services\Validacion\ServicioEtiquetasPt;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Genera las etiquetas de caja con los valores que el usuario dejó, que pueden diferir del folio.
 * El folio no cambia: el trabajo guarda lo impreso, lo que traía el folio y qué se corrigió.
 */
class ServicioImpresionEtiquetaCaja
{
    public const MAXIMO_POR_LINEA = 500;

    public const MAXIMO_POR_TRABAJO = 1000;

    public function __construct(
        private readonly ServicioCamposEtiquetaCaja $campos,
        private readonly ServicioEtiquetasPt $etiquetasPt,
        private readonly GuardiaTemporadaActiva $guardia,
        private readonly RenderizadorZplEtiquetaCaja $renderizador,
    ) {}

    /** @return array{0: ImpresionEtiquetaCaja, 1: string, 2: bool} impresión, ZPL y si se creó ahora */
    public function generar(array $datos, User $usuario, ?string $dispositivoId = null): array
    {
        $datos = $this->validar($datos);
        $hash = $this->hash($datos);
        if ($previa = ImpresionEtiquetaCaja::query()->where('operacion_id', $datos['operacion_id'])->first()) {
            return $this->repetir($previa, $hash);
        }
        $guardar = (bool) ($datos['guardar_valores_plantilla'] ?? false);
        if ($guardar && ! Gate::forUser($usuario)->allows('gestionar-plantillas-etiqueta-caja')) {
            throw new OperacionNoAutorizada('Solo administración o supervisión de frío puede cambiar los valores por defecto de la plantilla.');
        }

        return DB::transaction(function () use ($datos, $hash, $usuario, $dispositivoId, $guardar): array {
            $folio = Folio::query()->lockForUpdate()->find($datos['folio_id']);
            // Un reintento simultáneo con el mismo UUID esperó este bloqueo: devuelve lo ya creado.
            if ($previa = ImpresionEtiquetaCaja::query()->where('operacion_id', $datos['operacion_id'])->first()) {
                return $this->repetir($previa, $hash);
            }
            if (! $folio || ! $this->etiquetasPt->consulta()->whereKey($folio->id)->exists()) {
                throw new DomainException('El folio no está disponible para etiquetar.');
            }
            $this->guardia->asegurar($folio);
            $plantilla = PlantillaEtiquetaCaja::query()->where('activo', true)->lockForUpdate()->find($datos['plantilla_id'])
                ?? throw ValidationException::withMessages(['plantilla_id' => 'Elige una plantilla activa.']);
            // NiceLabel usa el driver de cualquier perfil; la tablet elige solo perfiles ZPL para la impresión IP.
            $perfil = PerfilImpresionEtiqueta::query()->where('activo', true)->find($datos['perfil_id'])
                ?? throw ValidationException::withMessages(['perfil_id' => 'Elige un perfil de impresora activo.']);

            $borrador = $this->campos->borrador($folio, $plantilla);
            if (! hash_equals($borrador['version'], $datos['version'])) {
                throw new ConflictoOperacion('El folio cambió desde que lo abriste (reembalaje o corrección). Actualiza las etiquetas.');
            }
            $etiquetas = $this->etiquetas($datos['etiquetas'], collect($borrador['lineas'])->keyBy('indice')->all());
            $this->exigirMotivo($folio, $plantilla, $etiquetas, $datos['motivo_reimpresion'] ?? null);

            $impresion = ImpresionEtiquetaCaja::create([
                'operacion_id' => $datos['operacion_id'], 'payload_hash' => $hash, 'temporada_id' => $folio->temporada_id,
                'folio_id' => $folio->id, 'plantilla_etiqueta_caja_id' => $plantilla->id, 'perfil_impresion_etiqueta_id' => $perfil->id,
                'user_id' => $usuario->id, 'dispositivo_id' => $dispositivoId, 'version_folio' => $borrador['version'],
                'total_etiquetas' => array_sum(array_column($etiquetas, 'cantidad')),
                'motivo_reimpresion' => ($datos['motivo_reimpresion'] ?? null) ?: null, 'etiquetas' => $etiquetas,
                'plantilla_snapshot' => [
                    'id' => $plantilla->id, 'codigo' => $plantilla->codigo, 'nombre' => $plantilla->nombre, 'diseno' => $plantilla->diseno,
                ],
                'perfil_snapshot' => $perfil->only(['id', 'codigo', 'nombre', 'fabricante', 'modelo', 'lenguaje', 'dpi', 'ancho_mm', 'alto_mm', 'orientacion']),
            ]);
            if ($guardar) {
                $valores = $plantilla->valores ?? [];
                foreach (CamposEtiquetaCaja::CAMPOS_PLANTILLA as $clave) {
                    $valores[$clave] = $etiquetas[0]['campos'][$clave];
                }
                $plantilla->update(['valores' => $valores, 'actualizado_por_user_id' => $usuario->id]);
            }

            return [$impresion, $this->zpl($impresion), true];
        }, 3);
    }

    /** ZPL de un trabajo, reconstruido desde su snapshot: siempre el mismo resultado. */
    public function zpl(ImpresionEtiquetaCaja $impresion): string
    {
        $diseno = $this->diseno($impresion->plantilla_snapshot['diseno'] ?? 'caja_exportacion');

        return implode('', array_map(fn (array $etiqueta): string => $this->renderizador->renderizar(
            $diseno->elementos($etiqueta['campos']), $diseno::ANCHO_MM, $diseno::ALTO_MM, $impresion->perfil_snapshot, (int) $etiqueta['cantidad'],
        ), $impresion->etiquetas));
    }

    private function diseno(string $codigo): DisenoCajaExportacion
    {
        return match ($codigo) {
            'caja_exportacion' => new DisenoCajaExportacion,
            default => throw new DomainException("El diseño {$codigo} no existe."),
        };
    }

    /** @return array<int, array> líneas con lo impreso, lo original y las claves corregidas */
    private function etiquetas(array $pedidas, array $borrador): array
    {
        $resultado = [];
        foreach ($pedidas as $posicion => $pedida) {
            $original = $borrador[(int) $pedida['indice']] ?? throw ValidationException::withMessages([
                "etiquetas.{$posicion}.indice" => 'Esa línea ya no existe en el folio. Actualiza las etiquetas.',
            ]);
            $campos = CamposEtiquetaCaja::completar($pedida['campos']);
            $resultado[] = [
                'indice' => (int) $pedida['indice'],
                'clave_linea' => $this->claveLinea($original['campos']),
                'cantidad' => (int) $pedida['cantidad'],
                'campos' => $campos,
                'originales' => $original['campos'],
                'corregidos' => array_values(array_filter(CamposEtiquetaCaja::CAMPOS, fn (string $c): bool => $campos[$c] !== $original['campos'][$c])),
            ];
        }

        return $resultado;
    }

    private function exigirMotivo(Folio $folio, PlantillaEtiquetaCaja $plantilla, array $etiquetas, ?string $motivo): void
    {
        if (trim((string) $motivo) !== '') {
            return;
        }
        $impresas = ImpresionEtiquetaCaja::query()->where('folio_id', $folio->id)->where('plantilla_etiqueta_caja_id', $plantilla->id)
            ->get(['etiquetas'])->flatMap(fn (ImpresionEtiquetaCaja $i) => array_column($i->etiquetas, 'clave_linea'))->all();
        if (array_intersect(array_column($etiquetas, 'clave_linea'), $impresas) !== []) {
            throw ValidationException::withMessages([
                'motivo_reimpresion' => 'Estas líneas ya se imprimieron con esta plantilla: indica el motivo de la reimpresión.',
            ]);
        }
    }

    /** Identidad de la línea por su origen, estable aunque cambie el orden de la composición. */
    private function claveLinea(array $campos): string
    {
        return hash('sha256', implode('|', [$campos['csg'], $campos['calibre'], $campos['variedad'], $campos['fecha_embalaje'], $campos['lote'], $campos['embalaje']]));
    }

    private function repetir(ImpresionEtiquetaCaja $previa, string $hash): array
    {
        if (! hash_equals($previa->payload_hash, $hash)) {
            throw new ConflictoOperacion('Esta operación ya se usó con otras etiquetas. Vuelve a generar desde el folio.');
        }

        return [$previa, $this->zpl($previa), false];
    }

    private function validar(array $datos): array
    {
        $validador = Validator::make($datos, [
            'operacion_id' => ['required', 'uuid'],
            'folio_id' => ['required', 'uuid'],
            'plantilla_id' => ['required', 'uuid'],
            'perfil_id' => ['required', 'uuid'],
            'version' => ['required', 'string', 'max:64'],
            'motivo_reimpresion' => ['nullable', 'string', 'min:5', 'max:500'],
            'guardar_valores_plantilla' => ['sometimes', 'boolean'],
            'etiquetas' => ['required', 'array', 'min:1', 'max:50'],
            'etiquetas.*.indice' => ['required', 'integer', 'min:0'],
            'etiquetas.*.cantidad' => ['required', 'integer', 'min:1', 'max:'.self::MAXIMO_POR_LINEA],
            'etiquetas.*.campos' => ['required', 'array'],
            'etiquetas.*.campos.*' => ['nullable', 'string', 'max:80'],
            'etiquetas.*.campos.codigo' => ['required', 'string', 'regex:/^[\x20-\x7E]{1,40}$/'],
        ], [
            'required' => 'Falta este dato.',
            'uuid' => 'El identificador no es válido.',
            'etiquetas.min' => 'Elige al menos una etiqueta.',
            'etiquetas.max' => 'Se imprimen hasta 50 líneas por vez.',
            'etiquetas.*.cantidad.min' => 'La cantidad mínima es 1.',
            'etiquetas.*.cantidad.max' => 'Se imprimen hasta '.self::MAXIMO_POR_LINEA.' etiquetas por línea.',
            'etiquetas.*.cantidad.integer' => 'La cantidad debe ser un número entero.',
            'etiquetas.*.campos.*.max' => 'Cada dato admite hasta 80 caracteres.',
            'etiquetas.*.campos.codigo.regex' => 'El código admite hasta 40 caracteres sin tildes ni ñ (lo exige el código de barras).',
            'motivo_reimpresion.min' => 'Describe el motivo con al menos 5 caracteres.',
            'string' => 'Debe ser texto.',
            'integer' => 'Debe ser un número entero.',
            'array' => 'El formato no es válido.',
            'boolean' => 'Debe ser sí o no.',
        ]);
        $validador->after(function ($validador) use ($datos): void {
            $total = 0;
            $indices = [];
            foreach ((array) ($datos['etiquetas'] ?? []) as $posicion => $etiqueta) {
                $total += (int) ($etiqueta['cantidad'] ?? 0);
                $desconocidas = array_diff(array_keys((array) ($etiqueta['campos'] ?? [])), CamposEtiquetaCaja::CAMPOS);
                if ($desconocidas !== []) {
                    $validador->errors()->add("etiquetas.{$posicion}.campos", 'Campo desconocido: '.implode(', ', $desconocidas).'.');
                }
                if (in_array($etiqueta['indice'] ?? null, $indices, true)) {
                    $validador->errors()->add("etiquetas.{$posicion}.indice", 'Esa línea está repetida.');
                }
                $indices[] = $etiqueta['indice'] ?? null;
            }
            if ($total > self::MAXIMO_POR_TRABAJO) {
                $validador->errors()->add('etiquetas', 'Se imprimen hasta '.self::MAXIMO_POR_TRABAJO." etiquetas por trabajo; pediste {$total}.");
            }
        });

        return $validador->validate();
    }

    private function hash(array $datos): string
    {
        return hash('sha256', json_encode([
            $datos['folio_id'], $datos['version'], $datos['plantilla_id'], $datos['perfil_id'],
            trim((string) ($datos['motivo_reimpresion'] ?? '')), (bool) ($datos['guardar_valores_plantilla'] ?? false),
            array_map(fn (array $e): array => [(int) $e['indice'], (int) $e['cantidad'], CamposEtiquetaCaja::completar($e['campos'])], $datos['etiquetas']),
        ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }
}

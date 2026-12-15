<?php

namespace App\Models;

use App\Enums\ConceptoEnvasesRomana;
use App\Enums\EstadoRecepcionRomana;
use App\Enums\EstadoValidacionMp;
use App\Enums\PropiedadEnvase;
use App\Enums\TipoCamionRomana;
use App\Enums\TipoEnvaseRomana;
use App\Enums\TipoRecepcionRomana;
use App\Enums\TipoServicioRomana;
use App\Models\Concerns\ImpideEliminacionFisica;
use App\Models\Concerns\TemporadaPorColumna;
use App\Models\Contracts\PerteneceATemporada;
use App\Services\Envases\CompradorEnvases;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'operacion_id',
    'payload_hash',
    'numero_recepcion',
    'temporada_id',
    'temporada_codigo_snapshot',
    'temporada_nombre_snapshot',
    'cliente_id',
    'cliente_codigo_snapshot',
    'cliente_nombre_snapshot',
    'especie_validacion_id',
    'tipo_recepcion',
    'concepto_envases',
    'tipo_servicio',
    'cantidad_envases_declarados',
    'tipo_envase_declarado',
    'numero_guia_despacho',
    'guia_vigente',
    'eliminada_at',
    'patente_camion',
    'tipo_camion',
    'patente_carro',
    'rut_conductor',
    'nombre_conductor',
    'peso_bruto',
    'peso_tara',
    'peso_neto',
    'salida_sin_envases',
    'modo_salida_envases',
    'numero_guia_salida',
    'peso_tara_envases',
    'tipo_envase_calculo_neto',
    'tipo_envase_pesaje',
    'tara_unitaria_envase',
    'taras_romana_snapshot',
    'cantidad_envases_pesados',
    'cantidad_envase_calculo_neto',
    'peso_neto_por_envase',
    'reparto_neto_envases',
    'estado',
    'estado_validacion_mp',
    'ingreso_at',
    'ingreso_confirmado_at',
    'salida_at',
    'validacion_tomada_at',
    'validado_at',
    'version',
    'creado_por_user_id',
    'ingreso_confirmado_por_user_id',
    'cerrado_por_user_id',
    'validacion_tomada_por_user_id',
    'observacion',
    'observacion_cierre',
    'formato_registro_codigo',
    'formato_registro_version',
    'formato_registro_fecha_vigencia',
    'formato_registro_localidad',
    'devolucion_productor_csg_id',
    'devolucion_productor_snapshot',
    'devolucion_comprador_rut',
    'devolucion_comprador_nombre',
    'salida_productor_snapshot',
    'devolucion_guia_salida',
])]
class RecepcionRomana extends Model implements PerteneceATemporada
{
    use HasUuids, ImpideEliminacionFisica, TemporadaPorColumna;

    protected $table = 'recepciones_romana';

    public function temporada(): BelongsTo
    {
        return $this->belongsTo(Temporada::class);
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }

    public function eventos(): HasMany
    {
        return $this->hasMany(EventoRecepcionRomana::class, 'recepcion_romana_id');
    }

    public function guiasRecepcion(): HasMany
    {
        return $this->hasMany(GuiaRecepcionRomana::class, 'recepcion_romana_id')->where('vigente', 1)->orderBy('secuencia')->orderBy('id');
    }

    public function detallesEnvases(): HasMany
    {
        return $this->hasMany(DetalleEnvaseRecepcionRomana::class, 'recepcion_romana_id');
    }

    public function propiedadEnvase(string $tipo): PropiedadEnvase
    {
        if ($this->tipo_recepcion === TipoRecepcionRomana::SoloEnvases && ! $this->esDevolucionEnvases()) {
            return $this->concepto_envases === ConceptoEnvasesRomana::Arriendo
                ? PropiedadEnvase::Arrendada : PropiedadEnvase::Propia;
        }

        return $this->detallesEnvases->first(fn ($detalle) => $detalle->tipo_envase->value === $tipo)?->propiedad
            ?? PropiedadEnvase::Cliente;
    }

    /** Solo envases que vuelven de un productor: cada tipo conserva la propiedad con que salió. */
    public function esDevolucionEnvases(): bool
    {
        return $this->tipo_recepcion === TipoRecepcionRomana::SoloEnvases
            && $this->concepto_envases === ConceptoEnvasesRomana::Devolucion;
    }

    /** Devolución de un comprador de fruta comercial sin CSG: abona la cuenta del cliente igual que la de un productor. */
    public function esDevolucionComprador(): bool
    {
        return $this->esDevolucionEnvases() && $this->devolucion_comprador_rut !== null;
    }

    public function devolucionProductor(): BelongsTo
    {
        return $this->belongsTo(ProductorCsg::class, 'devolucion_productor_csg_id');
    }

    /**
     * Productor y guía devuelta que acompañan a cada ingreso de la devolución en la cuenta corriente.
     *
     * Un comprador sin CSG se entrega con la misma forma que un productor (código «RUT …», ver CompradorEnvases),
     * para que la cuenta corriente lo agrupe y atribuya igual, más sus datos en «comprador».
     *
     * @return array{productor: array{id: ?string, codigo: string, nombre: string}, comprador?: array{rut: string, nombre: string}, guia_salida: ?string}|null
     */
    public function datosDevolucion(): ?array
    {
        if ($this->esDevolucionComprador()) {
            return [
                'productor' => ['id' => null, 'codigo' => CompradorEnvases::codigo($this->devolucion_comprador_rut), 'nombre' => $this->devolucion_comprador_nombre],
                'comprador' => ['rut' => $this->devolucion_comprador_rut, 'nombre' => $this->devolucion_comprador_nombre],
                'guia_salida' => $this->devolucion_guia_salida,
            ];
        }
        if (! $this->esDevolucionEnvases() || $this->devolucion_productor_csg_id === null) {
            return null;
        }

        return [
            'productor' => ['id' => $this->devolucion_productor_csg_id] + ($this->devolucion_productor_snapshot ?? []),
            'guia_salida' => $this->devolucion_guia_salida,
        ];
    }

    /**
     * Avance del pesaje acumulativo por tipo de envase. Con varios tipos, el
     * resumen guarda lo pesado de cada uno en el reparto del neto; con uno solo,
     * lo pesado es el total de la recepción.
     *
     * @return list<array{tipo_envase: string, cantidad_declarada: int, cantidad_pesada: int, cantidad_pendiente: int, tara_unitaria: float|null, peso_neto: float, peso_neto_por_envase: float|null}>
     */
    public function avancePesajeEnvasesPorTipo(): array
    {
        if ($this->tipo_recepcion !== TipoRecepcionRomana::FrutaPesajeEnvases) {
            return [];
        }
        $varios = $this->detallesEnvases->count() > 1;
        $reparto = collect($this->reparto_neto_envases ?? [])->keyBy('tipo_envase');

        return $this->detallesEnvases
            ->sortBy(fn ($detalle): int => $detalle->tipo_envase->orden())
            ->map(function ($detalle) use ($varios, $reparto): array {
                $tipo = $detalle->tipo_envase->value;
                $fila = $reparto->get($tipo);
                $pesada = $varios ? (int) ($fila['cantidad'] ?? 0) : (int) $this->cantidad_envases_pesados;
                $neto = $varios
                    ? round((float) ($fila['peso_neto'] ?? (($fila['peso_neto_unitario'] ?? 0) * $pesada)), 3)
                    : round((float) ($this->peso_neto ?? 0), 3);
                $tara = $detalle->tara_unitaria_salida
                    ?? ($tipo === $this->tipo_envase_pesaje?->value ? $this->tara_unitaria_envase : null);

                return [
                    'tipo_envase' => $tipo,
                    'cantidad_declarada' => (int) $detalle->cantidad_declarada,
                    'cantidad_pesada' => $pesada,
                    'cantidad_pendiente' => max(0, (int) $detalle->cantidad_declarada - $pesada),
                    'tara_unitaria' => $tara !== null ? (float) $tara : null,
                    'peso_neto' => $neto,
                    'peso_neto_por_envase' => $pesada > 0 ? round($neto / $pesada, 3) : null,
                ];
            })
            ->values()
            ->all();
    }

    public function salidasEnvases(): HasMany
    {
        return $this->hasMany(SalidaEnvaseRecepcionRomana::class, 'recepcion_romana_id');
    }

    public function pesajesEnvases(): HasMany
    {
        return $this->hasMany(PesajeEnvaseRecepcionRomana::class, 'recepcion_romana_id');
    }

    public function movimientosEnvases(): HasMany
    {
        return $this->hasMany(MovimientoEnvase::class, 'recepcion_romana_id');
    }

    public function validacionesMp(): HasMany
    {
        return $this->hasMany(ValidacionMp::class, 'recepcion_romana_id');
    }

    public function lotesMateriaPrima(): HasMany
    {
        return $this->hasMany(LoteMateriaPrima::class, 'recepcion_romana_id');
    }

    public function validacionTomadaPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'validacion_tomada_por_user_id');
    }

    public function creadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creado_por_user_id');
    }

    public function ingresoConfirmadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ingreso_confirmado_por_user_id');
    }

    public function cerradoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cerrado_por_user_id');
    }

    public function inspeccionesEnvases(): HasMany
    {
        return $this->hasMany(InspeccionEnvases::class, 'recepcion_romana_id');
    }

    /** El índice documental se calcula en SQL; nunca se copia al insertar una réplica. */
    protected function getAttributesForInsert(): array
    {
        $atributos = parent::getAttributesForInsert();
        unset($atributos['documento_salida_normalizado']);

        return $atributos;
    }

    protected function casts(): array
    {
        return [
            'tipo_servicio' => TipoServicioRomana::class,
            'tipo_camion' => TipoCamionRomana::class,
            'tipo_recepcion' => TipoRecepcionRomana::class,
            'concepto_envases' => ConceptoEnvasesRomana::class,
            'tipo_envase_declarado' => TipoEnvaseRomana::class,
            'estado' => EstadoRecepcionRomana::class,
            'estado_validacion_mp' => EstadoValidacionMp::class,
            'cantidad_envases_declarados' => 'integer',
            'peso_bruto' => 'decimal:3',
            'peso_tara' => 'decimal:3',
            'peso_neto' => 'decimal:3',
            'salida_sin_envases' => 'boolean',
            'peso_tara_envases' => 'decimal:3',
            'tipo_envase_pesaje' => TipoEnvaseRomana::class,
            'tara_unitaria_envase' => 'decimal:3',
            'taras_romana_snapshot' => 'array',
            'cantidad_envases_pesados' => 'integer',
            'cantidad_envase_calculo_neto' => 'integer',
            'peso_neto_por_envase' => 'decimal:3',
            'reparto_neto_envases' => 'array',
            'devolucion_productor_snapshot' => 'array',
            'salida_productor_snapshot' => 'array',
            'ingreso_at' => 'datetime',
            'ingreso_confirmado_at' => 'datetime',
            'salida_at' => 'datetime',
            'validacion_tomada_at' => 'datetime',
            'validado_at' => 'datetime',
            'formato_registro_fecha_vigencia' => 'immutable_date',
            'version' => 'integer',
            'eliminada_at' => 'datetime',
            'guia_vigente' => 'integer',
        ];
    }
}

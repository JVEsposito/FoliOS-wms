<?php

namespace App\Models;

use App\Models\Concerns\ImpideEliminacionFisica;
use App\Models\Concerns\TemporadaPorColumna;
use App\Models\Contracts\PerteneceATemporada;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'id', 'temporada_id', 'folio_origen_id', 'folio_id', 'despacho_id', 'user_id', 'cajas', 'motivo', 'payload_hash', 'snapshot',
    'operacion_devolucion_id', 'devolucion_payload_hash', 'motivo_devolucion', 'devuelta_por_user_id', 'devuelta_at', 'folio_devuelto_id',
])]
// Devolver una partida escribe sobre la temporada de la partida: solo la activa (AsegurarTemporadaActivaDelRegistro).
class PartidaNacionalPt extends Model implements PerteneceATemporada
{
    use HasUuids, ImpideEliminacionFisica, TemporadaPorColumna;

    protected $table = 'partidas_nacionales_pt';

    protected $hidden = ['payload_hash', 'devolucion_payload_hash', 'folioDevuelto', 'devueltaPor'];

    protected $appends = ['devuelta'];

    protected function casts(): array
    {
        return ['snapshot' => 'array', 'cajas' => 'integer', 'devuelta_at' => 'datetime'];
    }

    /** Pendiente: ni despachada ni devuelta a exportación. */
    public function scopePendientes(Builder $query): Builder
    {
        return $query->whereNull('despacho_id')->whereNull('devuelta_at');
    }

    public function folioDevuelto(): BelongsTo
    {
        return $this->belongsTo(Folio::class, 'folio_devuelto_id');
    }

    public function devueltaPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'devuelta_por_user_id');
    }

    /** @return Attribute<array<string, mixed>|null, never> */
    protected function devuelta(): Attribute
    {
        return Attribute::get(fn (): ?array => $this->devuelta_at === null ? null : [
            'at' => $this->devuelta_at->toAtomString(),
            'motivo' => $this->motivo_devolucion,
            'folio' => $this->folioDevuelto?->numero_folio,
            'por' => $this->devueltaPor?->name,
        ]);
    }

    public function temporada(): BelongsTo
    {
        return $this->belongsTo(Temporada::class);
    }

    public function despacho(): BelongsTo
    {
        return $this->belongsTo(DespachoNacionalPt::class, 'despacho_id');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}

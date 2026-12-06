<?php

namespace App\Models;

use App\Models\Concerns\ImpideEliminacionFisica;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Traspaso de folios PT completos de un cliente a otro dentro de la planta. */
#[Fillable([
    'codigo', 'operacion_id', 'payload_hash', 'temporada_id', 'cliente_origen_id', 'cliente_destino_id',
    'motivo', 'referencia', 'cantidad_folios', 'cajas', 'user_id', 'transferida_at',
])]
class TransferenciaClientePt extends Model
{
    use HasUuids, ImpideEliminacionFisica;

    protected $table = 'transferencias_cliente_pt';

    protected $hidden = ['payload_hash', 'operacion_id'];

    protected function casts(): array
    {
        return ['transferida_at' => 'datetime', 'cantidad_folios' => 'integer', 'cajas' => 'integer'];
    }

    public function clienteOrigen(): BelongsTo
    {
        return $this->belongsTo(Cliente::class, 'cliente_origen_id');
    }

    public function clienteDestino(): BelongsTo
    {
        return $this->belongsTo(Cliente::class, 'cliente_destino_id');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function folios(): HasMany
    {
        return $this->hasMany(TransferenciaClientePtFolio::class, 'transferencia_id');
    }
}

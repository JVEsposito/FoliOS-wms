<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Bins de un lote MP en una columna (posición de nivel 1) de su cámara. Es la ocupación vigente: se reduce o se
 * borra al entregar, trasladar o reubicar, como la ubicación vigente de Frío; el historial vive en los eventos del lote.
 */
class OcupacionColumnaMp extends Model
{
    use HasUuids;

    protected $table = 'ocupaciones_columna_mp';

    protected $fillable = ['camara_id', 'posicion_id', 'lote_materia_prima_id', 'cliente_id', 'bins', 'orden',
        'operacion_id', 'user_id', 'ubicado_at'];

    protected function casts(): array
    {
        return ['bins' => 'integer', 'orden' => 'integer', 'ubicado_at' => 'datetime'];
    }

    public function lote(): BelongsTo
    {
        return $this->belongsTo(LoteMateriaPrima::class, 'lote_materia_prima_id');
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }

    public function posicion(): BelongsTo
    {
        return $this->belongsTo(Posicion::class);
    }
}

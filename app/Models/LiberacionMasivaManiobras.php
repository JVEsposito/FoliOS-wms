<?php

namespace App\Models;

use App\Models\Concerns\ImpideEliminacionFisica;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Una liberación de todas las maniobras no tomadas, hecha por un administrador desde Operación ahora. */
class LiberacionMasivaManiobras extends Model
{
    use HasUuids, ImpideEliminacionFisica;

    protected $table = 'liberaciones_masivas_maniobras';

    protected $fillable = ['operacion_id', 'payload_hash', 'temporada_id', 'user_id', 'motivo', 'liberadas',
        'tareas_canceladas', 'respetadas', 'terminada_at'];

    protected $hidden = ['payload_hash'];

    protected function casts(): array
    {
        return ['liberadas' => 'integer', 'tareas_canceladas' => 'integer', 'respetadas' => 'array', 'terminada_at' => 'datetime'];
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}

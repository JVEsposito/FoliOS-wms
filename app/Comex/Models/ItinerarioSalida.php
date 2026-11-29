<?php

namespace App\Comex\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Salida publicada por una fuente: una nave desde un puerto chileno, con sus arribos. */
class ItinerarioSalida extends Model
{
    public $incrementing = false;

    protected $connection = 'comex';

    protected $table = 'cx_itinerario_salidas';

    protected $keyType = 'string';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'vigente' => 'boolean',
            'navieras' => 'array',
            'ventanas' => 'array',
            'cortes' => 'array',
            'notas' => 'array',
            'zarpe' => 'date:Y-m-d',
            'semana' => 'integer',
            'posicion' => 'integer',
        ];
    }

    public function fuente(): BelongsTo
    {
        return $this->belongsTo(ItinerarioFuente::class, 'fuente_id');
    }

    public function arribos(): HasMany
    {
        return $this->hasMany(ItinerarioArribo::class, 'salida_id');
    }
}

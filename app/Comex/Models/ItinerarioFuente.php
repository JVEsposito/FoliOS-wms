<?php

namespace App\Comex\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * PDF de itinerarios o de stacking de un emisor. Estados: sin_lectura (guardado sin datos),
 * borrador (leído, en revisión), publicada, reemplazada (por una versión posterior),
 * descartada (nunca se publicó) y retirada (se publicó y se dio de baja).
 */
class ItinerarioFuente extends Model
{
    public const SIN_LECTURA = 'sin_lectura';

    public const BORRADOR = 'borrador';

    public const PUBLICADA = 'publicada';

    public const REEMPLAZADA = 'reemplazada';

    public const DESCARTADA = 'descartada';

    public const RETIRADA = 'retirada';

    public $incrementing = false;

    protected $connection = 'comex';

    protected $table = 'cx_itinerario_fuentes';

    protected $keyType = 'string';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'datos' => 'array',
            'problemas' => 'array',
            'lectura' => 'array',
            'correo' => 'array',
            'cambios' => 'array',
            'publicado_el' => 'date:Y-m-d',
            'zarpe_desde' => 'date:Y-m-d',
            'zarpe_hasta' => 'date:Y-m-d',
            'publicada_at' => 'datetime',
            'archivo_bytes' => 'integer',
            'version' => 'integer',
        ];
    }

    public function salidas(): HasMany
    {
        return $this->hasMany(ItinerarioSalida::class, 'fuente_id');
    }

    public function editable(): bool
    {
        return in_array($this->estado, [self::SIN_LECTURA, self::BORRADOR], true);
    }
}

<?php

namespace App\Comex\Models;

use Illuminate\Database\Eloquent\Model;

class ItinerarioArribo extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $connection = 'comex';

    protected $table = 'cx_itinerario_arribos';

    protected $keyType = 'string';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['llegada' => 'date:Y-m-d', 'transito_dias' => 'integer'];
    }
}

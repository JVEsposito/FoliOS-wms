<?php

namespace App\Models;

use App\Models\Concerns\ImpideEliminacionFisica;
use App\Models\Concerns\TemporadaPorColumna;
use App\Models\Contracts\PerteneceATemporada;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Generación de etiquetas de caja: lo impreso, lo que traía el folio y qué se corrigió. */
#[Fillable([
    'operacion_id', 'payload_hash', 'temporada_id', 'folio_id', 'plantilla_etiqueta_caja_id',
    'perfil_impresion_etiqueta_id', 'user_id', 'dispositivo_id', 'version_folio', 'total_etiquetas',
    'motivo_reimpresion', 'etiquetas', 'plantilla_snapshot', 'perfil_snapshot', 'resultado_envio', 'mensaje_envio',
])]
class ImpresionEtiquetaCaja extends Model implements PerteneceATemporada
{
    use HasUuids, ImpideEliminacionFisica, TemporadaPorColumna;

    protected $table = 'impresiones_etiqueta_caja';

    public function folio(): BelongsTo
    {
        return $this->belongsTo(Folio::class);
    }

    public function plantilla(): BelongsTo
    {
        return $this->belongsTo(PlantillaEtiquetaCaja::class, 'plantilla_etiqueta_caja_id');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    protected function casts(): array
    {
        return [
            'etiquetas' => 'array', 'plantilla_snapshot' => 'array', 'perfil_snapshot' => 'array',
            'total_etiquetas' => 'integer',
        ];
    }
}

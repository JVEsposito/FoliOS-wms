<?php

namespace App\Models;

use App\Models\Concerns\ImpideEliminacionFisica;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Valores por defecto de la etiqueta de caja de un cliente (planta, exportador, textos). */
#[Fillable(['codigo', 'nombre', 'diseno', 'cliente_id', 'valores', 'activo', 'actualizado_por_user_id'])]
class PlantillaEtiquetaCaja extends Model
{
    use HasUuids, ImpideEliminacionFisica;

    protected $table = 'plantillas_etiqueta_caja';

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }

    protected function casts(): array
    {
        return ['valores' => 'array', 'activo' => 'boolean'];
    }
}

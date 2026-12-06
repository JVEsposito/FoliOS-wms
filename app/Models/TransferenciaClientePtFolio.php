<?php

namespace App\Models;

use App\Models\Concerns\ImpideEliminacionFisica;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Folio de una transferencia entre clientes, con el cliente que tenía antes. */
#[Fillable(['transferencia_id', 'folio_id', 'numero_folio', 'exportadora_anterior', 'cliente_comercial_anterior_id', 'cajas'])]
class TransferenciaClientePtFolio extends Model
{
    use HasUuids, ImpideEliminacionFisica;

    protected $table = 'transferencia_cliente_pt_folios';

    protected function casts(): array
    {
        return ['cajas' => 'integer'];
    }

    public function transferencia(): BelongsTo
    {
        return $this->belongsTo(TransferenciaClientePt::class, 'transferencia_id');
    }

    public function folio(): BelongsTo
    {
        return $this->belongsTo(Folio::class);
    }
}

<?php

namespace App\Services\Romana;

use App\Enums\EstadoRecepcionRomana;
use App\Enums\TipoRecepcionRomana;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Fuente compartida del gráfico gerencial y del informe global de recepción. */
class ConsultaRecepcionesRomana
{
    public function cerradas(string $temporadaId): Builder
    {
        return DB::table('recepciones_romana as r')
            ->where('r.temporada_id', $temporadaId)
            ->where('r.estado', EstadoRecepcionRomana::Cerrado->value)
            ->whereNull('r.eliminada_at');
    }

    public function fruta(string $temporadaId): Builder
    {
        return $this->cerradas($temporadaId)
            ->where('r.tipo_recepcion', '!=', TipoRecepcionRomana::SoloEnvases->value);
    }
}

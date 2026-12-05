<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('procesos_prefrio_folios', function (Blueprint $table): void {
            // Mantener un índice para la clave foránea al quitar la unicidad histórica.
            $table->index(['proceso_prefrio_id', 'folio_id'], 'prefrio_proceso_folio_idx');
            $table->dropUnique('proceso_prefrio_folio_unique');
        });
    }

    public function down(): void
    {
        $existenReingresos = DB::table('procesos_prefrio_folios')
            ->select('proceso_prefrio_id', 'folio_id')
            ->groupBy('proceso_prefrio_id', 'folio_id')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if ($existenReingresos) {
            throw new RuntimeException(
                'No se puede restaurar el folio único mientras existan reingresos históricos al mismo proceso de Prefrío.',
            );
        }

        Schema::table('procesos_prefrio_folios', function (Blueprint $table): void {
            $table->unique(['proceso_prefrio_id', 'folio_id'], 'proceso_prefrio_folio_unique');
            $table->dropIndex('prefrio_proceso_folio_idx');
        });
    }
};

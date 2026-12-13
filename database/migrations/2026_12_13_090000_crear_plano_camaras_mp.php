<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Plano de estiba de cámaras MP: altura máxima en bins por cámara y ocupación vigente de cada columna
     * (posición de nivel 1) por lote. El historial queda en los eventos del lote. Ver docs/MODULO_MATERIA_PRIMA.md.
     */
    public function up(): void
    {
        Schema::table('camaras', function (Blueprint $table): void {
            $table->unsignedSmallInteger('altura_maxima_bins')->nullable()->after('cantidad_niveles');
        });

        Schema::create('ocupaciones_columna_mp', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('camara_id')->constrained('camaras');
            $table->foreignUuid('posicion_id')->constrained('posiciones');
            $table->foreignUuid('lote_materia_prima_id')->constrained('lotes_materia_prima', indexName: 'ocupacion_columna_mp_lote_fk');
            $table->foreignUuid('cliente_id')->constrained('clientes');
            $table->unsignedSmallInteger('bins');
            $table->unsignedSmallInteger('orden');
            $table->uuid('operacion_id');
            $table->foreignId('user_id')->constrained('users');
            $table->timestamp('ubicado_at');
            $table->timestamps();
            $table->unique(['posicion_id', 'orden']);
            $table->index(['camara_id', 'posicion_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ocupaciones_columna_mp');
        Schema::table('camaras', function (Blueprint $table): void {
            $table->dropColumn('altura_maxima_bins');
        });
    }
};

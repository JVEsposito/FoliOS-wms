<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Devolución de envases de un comprador de fruta comercial sin CSG (docs/MODULO_ENVASES.md).
        Schema::table('recepciones_romana', function (Blueprint $table): void {
            $table->string('devolucion_comprador_rut', 12)->nullable()->after('devolucion_productor_snapshot');
            $table->string('devolucion_comprador_nombre', 150)->nullable()->after('devolucion_comprador_rut');
            $table->index(['cliente_id', 'devolucion_comprador_rut'], 'recepciones_romana_comprador_idx');
        });
    }

    public function down(): void
    {
        Schema::table('recepciones_romana', function (Blueprint $table): void {
            $table->dropIndex('recepciones_romana_comprador_idx');
            $table->dropColumn(['devolucion_comprador_rut', 'devolucion_comprador_nombre']);
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Registro de cada «Liberar todas las maniobras» del administrador (docs/INTERFAZ_OPERACION_AHORA.md). */
    public function up(): void
    {
        Schema::create('liberaciones_masivas_maniobras', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('operacion_id')->unique();
            $table->string('payload_hash', 64);
            $table->foreignUuid('temporada_id')->constrained('temporadas');
            $table->foreignId('user_id')->constrained('users');
            $table->text('motivo');
            $table->unsignedInteger('liberadas')->default(0);
            $table->unsignedInteger('tareas_canceladas')->default(0);
            $table->json('respetadas')->nullable();
            $table->timestamp('terminada_at')->nullable();
            $table->timestamps();
            $table->index(['temporada_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('liberaciones_masivas_maniobras');
    }
};

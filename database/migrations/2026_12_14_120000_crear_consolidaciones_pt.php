<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pallets_stock_origen', function (Blueprint $table): void {
            $table->string('bodega_origen', 501)->nullable();
            $table->string('estado_bulto_origen', 501)->nullable();
        });

        Schema::create('consolidaciones_pt', function (Blueprint $table): void {
            $table->id();
            $table->uuid('operacion_id');
            $table->foreignUuid('temporada_id')->constrained('temporadas')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignUuid('folio_id')->nullable()->constrained('folios')->restrictOnDelete();
            $table->string('numero', 50);
            $table->string('accion', 30);
            $table->string('motivo', 500);
            $table->string('cliente', 50);
            $table->string('bodega', 501);
            $table->string('temporada_origen', 30);
            // Las copias de origen rotan. El respaldo sobrevive a la depuración de lecturas.
            $table->uuid('lectura_id');
            $table->timestamp('leida_at');
            $table->char('configuracion_hash', 64);
            $table->char('huella_origen', 64);
            $table->unsignedInteger('antes');
            $table->unsignedInteger('despues');
            $table->unsignedInteger('planta')->nullable();
            $table->json('respaldo');
            $table->timestamp('created_at');
            $table->unique(['operacion_id', 'numero']);
            $table->index(['temporada_id', 'accion', 'numero']);
            $table->index(['folio_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('consolidaciones_pt');
        Schema::table('pallets_stock_origen', function (Blueprint $table): void {
            $table->dropColumn(['bodega_origen', 'estado_bulto_origen']);
        });
    }
};

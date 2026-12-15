<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        // Valores por defecto de una etiqueta de caja por cliente; el diseño vive en código.
        Schema::create('plantillas_etiqueta_caja', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('codigo', 40)->unique();
            $table->string('nombre', 120);
            $table->string('diseno', 40)->default('caja_exportacion');
            $table->foreignUuid('cliente_id')->nullable()->constrained('clientes')->restrictOnDelete();
            $table->json('valores');
            $table->boolean('activo')->default(true);
            $table->foreignId('actualizado_por_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        // Cada generación guarda lo impreso, lo que traía el folio y qué se corrigió.
        Schema::create('impresiones_etiqueta_caja', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('operacion_id')->unique();
            $table->char('payload_hash', 64);
            $table->foreignUuid('temporada_id')->constrained('temporadas')->restrictOnDelete();
            $table->foreignUuid('folio_id')->constrained('folios')->restrictOnDelete();
            $table->foreignUuid('plantilla_etiqueta_caja_id')->constrained('plantillas_etiqueta_caja', indexName: 'impresion_caja_plantilla_fk')->restrictOnDelete();
            $table->foreignUuid('perfil_impresion_etiqueta_id')->constrained('perfiles_impresion_etiquetas', indexName: 'impresion_caja_perfil_fk')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignUuid('dispositivo_id')->nullable()->constrained('dispositivos')->restrictOnDelete();
            $table->string('version_folio', 64);
            $table->unsignedInteger('total_etiquetas');
            $table->text('motivo_reimpresion')->nullable();
            $table->json('etiquetas');
            $table->json('plantilla_snapshot');
            $table->json('perfil_snapshot');
            $table->string('resultado_envio', 20)->nullable();
            $table->string('mensaje_envio', 255)->nullable();
            $table->timestamps();
            $table->index(['folio_id', 'plantilla_etiqueta_caja_id'], 'impresion_caja_folio_plantilla_idx');
        });

        DB::table('plantillas_etiqueta_caja')->insert([
            'id' => (string) Str::uuid(),
            'codigo' => 'CAJA-EXPORTACION',
            'nombre' => 'Caja exportación',
            'diseno' => 'caja_exportacion',
            'valores' => json_encode([
                'especie' => 'CHERRIES/CEREZAS',
                'origen' => 'PRODUCE OF CHILE / PRODUCTO DE CHILE',
                'csp' => (string) (config('materia_prima.csp_planta') ?? ''),
            ], JSON_UNESCAPED_UNICODE),
            'activo' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('impresiones_etiqueta_caja');
        Schema::dropIfExists('plantillas_etiqueta_caja');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Transferencia de folios PT completos entre clientes: un cliente le compra a otro cajas que ya
 * están en la planta. El folio no se mueve; cambia su cliente comercial (que Finanzas cobra) y su
 * exportadora. La trazabilidad de origen (dueño del lote de materia prima) no cambia.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('folios', function (Blueprint $table): void {
            $table->foreignUuid('cliente_comercial_id')->nullable()->after('exportadora')->constrained('clientes')->restrictOnDelete();
        });

        Schema::create('transferencias_cliente_pt', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('codigo', 20)->unique();
            $table->uuid('operacion_id')->unique();
            $table->char('payload_hash', 64);
            $table->foreignUuid('temporada_id')->constrained('temporadas')->restrictOnDelete();
            $table->foreignUuid('cliente_origen_id')->constrained('clientes')->restrictOnDelete();
            $table->foreignUuid('cliente_destino_id')->constrained('clientes')->restrictOnDelete();
            $table->string('motivo', 500);
            $table->string('referencia', 150)->nullable();
            $table->unsignedSmallInteger('cantidad_folios');
            $table->unsignedInteger('cajas');
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('transferida_at');
            $table->timestamps();
            $table->index(['temporada_id', 'transferida_at']);
        });

        Schema::create('transferencia_cliente_pt_folios', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('transferencia_id')->constrained('transferencias_cliente_pt')->restrictOnDelete();
            $table->foreignUuid('folio_id')->constrained('folios')->restrictOnDelete();
            $table->string('numero_folio', 100);
            $table->string('exportadora_anterior')->nullable();
            $table->foreignUuid('cliente_comercial_anterior_id')->nullable()
                ->constrained('clientes', indexName: 'transf_cliente_pt_folios_cliente_anterior_fk')->restrictOnDelete();
            $table->unsignedInteger('cajas');
            $table->timestamps();
            $table->unique(['transferencia_id', 'folio_id']);
            $table->index('folio_id');
        });

        DB::table('secuencias_documentos')->insertOrIgnore([
            'clave' => 'transferencias_cliente_pt', 'ultimo_numero' => 0,
        ]);
    }

    public function down(): void
    {
        DB::table('secuencias_documentos')->where('clave', 'transferencias_cliente_pt')->delete();
        Schema::dropIfExists('transferencia_cliente_pt_folios');
        Schema::dropIfExists('transferencias_cliente_pt');
        Schema::table('folios', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('cliente_comercial_id');
        });
    }
};

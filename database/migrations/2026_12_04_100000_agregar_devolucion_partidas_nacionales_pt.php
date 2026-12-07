<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Devolución de una partida nacional pendiente a la operación de exportación: queda el motivo,
 * quién y cuándo, y el folio al que volvieron las cajas (el mismo si el folio estaba agotado; uno
 * nuevo si quedaban cajas del original en planta).
 */
return new class extends Migration
{
    public function up(): void
    {
        // Un folio devuelto completo puede volver a separarse: deja de ser único por partida. La
        // separación ya exige un folio activo, así que no hay dos partidas abiertas del mismo folio.
        Schema::table('partidas_nacionales_pt', function (Blueprint $table): void {
            $table->index('folio_id');
        });
        Schema::table('partidas_nacionales_pt', function (Blueprint $table): void {
            $table->dropUnique(['folio_id']);
        });
        Schema::table('partidas_nacionales_pt', function (Blueprint $table): void {
            $table->uuid('operacion_devolucion_id')->nullable()->unique()->after('snapshot');
            $table->char('devolucion_payload_hash', 64)->nullable()->after('operacion_devolucion_id');
            $table->string('motivo_devolucion', 500)->nullable()->after('devolucion_payload_hash');
            $table->foreignId('devuelta_por_user_id')->nullable()->after('motivo_devolucion')->constrained('users')->restrictOnDelete();
            $table->timestamp('devuelta_at')->nullable()->after('devuelta_por_user_id');
            $table->foreignUuid('folio_devuelto_id')->nullable()->after('devuelta_at')->constrained('folios')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('partidas_nacionales_pt', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('devuelta_por_user_id');
            $table->dropConstrainedForeignId('folio_devuelto_id');
            $table->dropUnique(['operacion_devolucion_id']);
            $table->dropColumn(['operacion_devolucion_id', 'devolucion_payload_hash', 'motivo_devolucion', 'devuelta_at']);
        });
        Schema::table('partidas_nacionales_pt', function (Blueprint $table): void {
            $table->unique('folio_id');
            $table->dropIndex(['folio_id']);
        });
    }
};

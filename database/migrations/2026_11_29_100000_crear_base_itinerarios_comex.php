<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Base de itinerarios de Comex (docs/COMEX.md § Itinerarios). Cada PDF de un emisor
 * (itinerario o stacking) es una fuente: se lee, se revisa y se publica. Al publicarla, sus
 * salidas y arribos quedan vigentes y reemplazan la versión anterior del mismo emisor.
 */
return new class extends Migration
{
    protected $connection = 'comex';

    public function up(): void
    {
        Schema::connection('comex')->create('cx_itinerario_fuentes', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->string('estado', 20);
            $t->string('emisor', 80)->nullable();
            $t->string('emisor_clave', 80)->nullable();
            $t->string('tipo', 20)->nullable();
            $t->string('titulo', 200)->nullable();
            $t->string('version_documento', 40)->nullable();
            $t->date('publicado_el')->nullable();
            $t->date('zarpe_desde')->nullable();
            $t->date('zarpe_hasta')->nullable();
            $t->json('datos')->nullable();
            $t->json('problemas')->nullable();
            $t->json('lectura')->nullable();
            $t->json('cambios')->nullable();
            $t->string('archivo_ruta', 255);
            $t->string('archivo_nombre', 255);
            $t->unsignedInteger('archivo_bytes');
            $t->string('archivo_sha256', 64);
            $t->uuid('reemplazada_por_id')->nullable();
            $t->text('motivo_baja')->nullable();
            $t->unsignedBigInteger('subido_por_user_id')->nullable();
            $t->string('subido_por_nombre', 160)->nullable();
            $t->unsignedBigInteger('publicado_por_user_id')->nullable();
            $t->string('publicado_por_nombre', 160)->nullable();
            $t->dateTime('publicada_at')->nullable();
            $t->unsignedInteger('version')->default(1);
            $t->timestamps();
            $t->index('archivo_sha256');
            $t->index(['estado', 'emisor_clave', 'tipo']);
        });

        Schema::connection('comex')->create('cx_itinerario_salidas', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('fuente_id')->constrained('cx_itinerario_fuentes');
            $t->boolean('vigente')->default(true);
            $t->unsignedSmallInteger('posicion');
            $t->string('servicio', 120)->nullable();
            $t->json('navieras');
            $t->string('nave', 140);
            $t->string('nave_clave', 140);
            $t->string('viaje', 40)->nullable();
            $t->unsignedTinyInteger('semana')->nullable();
            $t->string('puerto_salida', 5);
            $t->date('zarpe')->nullable();
            $t->string('estado', 20);
            $t->json('ventanas');
            $t->json('cortes');
            $t->json('notas');
            $t->timestamps();
            $t->index(['vigente', 'zarpe']);
            $t->index(['vigente', 'nave_clave']);
        });

        Schema::connection('comex')->create('cx_itinerario_arribos', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('salida_id')->constrained('cx_itinerario_salidas');
            $t->string('puerto', 140);
            $t->string('puerto_clave', 140);
            $t->string('unlocode', 5)->nullable();
            $t->date('llegada')->nullable();
            $t->unsignedSmallInteger('transito_dias')->nullable();
            $t->index('unlocode');
            $t->index('puerto_clave');
        });
    }

    public function down(): void
    {
        Schema::connection('comex')->dropIfExists('cx_itinerario_arribos');
        Schema::connection('comex')->dropIfExists('cx_itinerario_salidas');
        Schema::connection('comex')->dropIfExists('cx_itinerario_fuentes');
    }
};

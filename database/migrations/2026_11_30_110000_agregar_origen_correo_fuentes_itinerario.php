<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Una fuente de itinerario puede llegar por correo: se guarda de quién y con qué asunto,
 * para revisar y publicar sabiendo de dónde vino.
 */
return new class extends Migration
{
    protected $connection = 'comex';

    public function up(): void
    {
        Schema::connection('comex')->table('cx_itinerario_fuentes', function (Blueprint $t): void {
            $t->string('origen', 20)->default('manual')->after('estado');
            $t->json('correo')->nullable()->after('origen');
        });
    }

    public function down(): void
    {
        Schema::connection('comex')->table('cx_itinerario_fuentes', function (Blueprint $t): void {
            $t->dropColumn(['origen', 'correo']);
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Marca las cargas cerradas por regularización administrativa (despacho atrasado): el camión
 * salió en la realidad antes de que la carga se consolidara en FoliOS. Quién la registró queda
 * en cerrada_por_user_id y cuándo, en cierre_registrado_at.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cargas', function (Blueprint $table): void {
            $table->boolean('cierre_administrativo')->default(false)->after('observacion_cierre');
            $table->text('motivo_cierre_administrativo')->nullable()->after('cierre_administrativo');
        });
    }

    public function down(): void
    {
        Schema::table('cargas', function (Blueprint $table): void {
            $table->dropColumn(['cierre_administrativo', 'motivo_cierre_administrativo']);
        });
    }
};

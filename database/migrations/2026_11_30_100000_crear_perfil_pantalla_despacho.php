<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/*
 * Perfil para la pantalla grande de oficina: solo consulta, solo despacho, y entra directo
 * a la pantalla. Un usuario con este perfil no puede programar, cerrar ni mover nada; si el
 * equipo se pierde, basta con desactivar ese usuario o cerrar su sesión desde Accesos.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('perfiles_acceso')->where('codigo', 'PANTALLA_DESPACHO')->exists()) {
            return;
        }
        $ahora = now();
        DB::table('perfiles_acceso')->insert([
            'id' => (string) Str::uuid(),
            'codigo' => 'PANTALLA_DESPACHO',
            'nombre' => 'Pantalla de despacho',
            'descripcion' => 'Solo lectura para la pantalla de oficina: cargas del día, avance de carguío, naves y stacking.',
            'rol_base' => 'consulta',
            'modulos' => json_encode(['frigorifico.cargas'], JSON_THROW_ON_ERROR),
            'modulos_tablet' => json_encode([], JSON_THROW_ON_ERROR),
            'pantalla_inicio' => '/oficina/frigorifico/despacho/pantalla',
            'activo' => true,
            'predeterminado' => false,
            'protegido' => false,
            'created_at' => $ahora,
            'updated_at' => $ahora,
        ]);
    }

    public function down(): void
    {
        DB::table('perfiles_acceso')->where('codigo', 'PANTALLA_DESPACHO')->whereNotExists(fn ($q) => $q->select(DB::raw(1))
            ->from('users')->whereColumn('users.perfil_acceso_id', 'perfiles_acceso.id'))->delete();
    }
};

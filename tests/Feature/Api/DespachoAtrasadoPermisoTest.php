<?php

namespace Tests\Feature\Api;

use App\Enums\RolUsuario;
use App\Models\Anden;
use App\Models\Temporada;
use App\Models\User;
use App\Services\Autorizacion\AlcanceOperacionalUsuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Concerns\PreparaFoliosPrefrioAprobados;
use Tests\TestCase;

/**
 * El despacho atrasado (regularización administrativa) es solo para administración y queda
 * distinguible de un cierre normal.
 */
class DespachoAtrasadoPermisoTest extends TestCase
{
    use PreparaFoliosPrefrioAprobados, RefreshDatabase;

    public function test_solo_el_administrador_puede_regularizar_despachos(): void
    {
        $esperados = [
            RolUsuario::Administrador->value => true,
            RolUsuario::Despachador->value => false,
            RolUsuario::SupervisorFrio->value => false,
            RolUsuario::Consulta->value => false,
        ];

        foreach ($esperados as $rol => $esperado) {
            $usuario = User::factory()->create(['rol' => $rol, 'activo' => true]);
            $this->assertSame(
                $esperado,
                app(AlcanceOperacionalUsuario::class)->puedeRegularizarDespachoFrigorifico($usuario),
                $rol,
            );
        }
    }

    public function test_la_identidad_de_oficina_publica_el_permiso(): void
    {
        $admin = User::factory()->create(['rol' => RolUsuario::Administrador, 'activo' => true]);
        $despachador = User::factory()->create(['rol' => RolUsuario::Despachador, 'activo' => true]);

        $this->postJson('/api/acceso-oficina', ['email' => $admin->email, 'password' => 'password'])
            ->assertOk()
            ->assertJsonPath('usuario.puede_regularizar_despacho_frigorifico', true);
        $this->postJson('/api/acceso-oficina', ['email' => $despachador->email, 'password' => 'password'])
            ->assertOk()
            ->assertJsonPath('usuario.puede_regularizar_despacho_frigorifico', false);
    }

    public function test_las_cargas_guardan_la_marca_de_cierre_administrativo(): void
    {
        $this->assertTrue(Schema::hasColumns('cargas', ['cierre_administrativo', 'motivo_cierre_administrativo']));
    }

    public function test_una_carga_cerrada_normal_no_figura_como_administrativa(): void
    {
        $usuario = User::factory()->create(['rol' => RolUsuario::Despachador, 'activo' => true]);
        $temporada = Temporada::query()->where('activa', true)->firstOrFail();
        $anden = Anden::create([
            'codigo' => 'AND-NORMAL',
            'nombre' => 'Andén normal',
            'activo' => true,
            'creado_por_user_id' => $usuario->id,
            'actualizado_por_user_id' => $usuario->id,
        ]);
        $termino = now()->toImmutable()->subHours(5)->startOfMinute();
        [$folio] = $this->foliosAprobados($usuario, $temporada, $termino);

        $this->actingAs($usuario, 'sanctum')
            ->postJson('/api/cargas/despacho-directo-prefrio', [
                'operacion_id' => (string) Str::uuid(),
                'folios' => [$folio->numero_folio],
                'anden_id' => $anden->id,
                'ocurrido_at' => $termino->addHour()->toAtomString(),
                'patente' => 'AB-CD-12',
                'conductor' => 'Juan Soto',
            ])
            ->assertCreated()
            ->assertJsonPath('data.cierre.administrativo', false)
            ->assertJsonPath('data.cierre.motivo_administrativo', null);
    }
}

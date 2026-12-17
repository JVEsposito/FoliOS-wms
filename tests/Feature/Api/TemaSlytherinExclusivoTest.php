<?php

namespace Tests\Feature\Api;

use App\Enums\RolUsuario;
use App\Models\PerfilAcceso;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TemaSlytherinExclusivoTest extends TestCase
{
    use RefreshDatabase;

    private const RUTA = '/api/oficina/tema-personal/personal-slytherin';

    private const CATALOGO = 'temas-oficina/catalogo.json';

    public function test_slytherin_y_su_ilustracion_solo_se_entregan_a_las_cuentas_autorizadas(): void
    {
        Storage::fake('local');
        $perfil = PerfilAcceso::where('predeterminado', true)->where('rol_base', RolUsuario::SupervisorFrio)->firstOrFail();
        $perfil->update(['temas_oficina' => ['personal-slytherin']]);
        [$autorizado, $otro] = User::factory()->count(2)->create(['rol' => RolUsuario::SupervisorFrio, 'perfil_acceso_id' => $perfil->id]);
        $this->getJson(self::RUTA)->assertUnauthorized();
        Sanctum::actingAs($autorizado);
        $this->get(self::RUTA)->assertNotFound();

        $this->artisan('oficina:tema-slytherin', ['--agregar' => true, 'usuarios' => [$autorizado->email]])->assertSuccessful();
        $this->getJson('/api/oficina/contexto')->assertOk()
            ->assertJsonPath('data.temas_oficina', ['personal-slytherin'])
            ->assertJsonPath('data.temas_oficina_personales.personal-slytherin.nombre', 'Slytherin')
            ->assertJsonPath('data.temas_oficina_personales.personal-slytherin.color', '#081f1b')
            ->assertJsonPath('data.temas_oficina_personales.personal-slytherin.claro', false)
            ->assertJsonMissingPath('data.temas_oficina_personales.personal-slytherin.usuario_ids');
        $css = $this->get(self::RUTA)->assertOk()
            ->assertHeader('Content-Type', 'text/css; charset=UTF-8')
            ->assertHeader('Cache-Control', 'no-store, private')->getContent();
        $this->assertStringContainsString('[data-office-personal-theme="personal-slytherin"]', $css);
        $this->assertStringContainsString('data:image/webp;base64,UklGR', $css);
        $this->assertStringNotContainsString('__FOLIOS_TEMA_', $css);

        foreach ([$otro, User::factory()->create(['rol' => RolUsuario::Administrador])] as $usuario) {
            Sanctum::actingAs($usuario);
            $this->getJson('/api/oficina/contexto')->assertOk()
                ->assertJsonMissingPath('data.temas_oficina_personales.personal-slytherin');
            $this->get(self::RUTA)->assertNotFound();
        }
        $this->getJson('/api/administracion/perfiles-acceso')->assertOk()
            ->assertJsonMissingPath('catalogo_temas.personal-slytherin');
        $this->patchJson("/api/administracion/perfiles-acceso/{$perfil->id}/temas", ['temas_oficina' => ['personal-slytherin']])
            ->assertUnprocessable();
    }

    public function test_agregar_no_sustituye_ni_duplica_cuentas_y_retirar_no_afecta_al_otro_tema(): void
    {
        $disco = Storage::fake('local');
        [$primero, $segundo, $ambos] = User::factory()->count(3)->create(['rol' => RolUsuario::Administrador]);
        foreach (['stitch' => $primero, 'slytherin' => $segundo] as $tema => $titular) {
            $comando = 'oficina:tema-'.$tema;
            $this->artisan($comando, ['usuarios' => [$titular->email]])->assertSuccessful();
            $this->artisan($comando, ['--agregar' => true, 'usuarios' => [(string) $ambos->id, $ambos->email]])->assertSuccessful();
            $this->artisan($comando, ['--agregar' => true, 'usuarios' => [$ambos->email]])->assertSuccessful();
            $catalogo = json_decode($disco->get(self::CATALOGO), true);
            $this->assertSame([(string) $titular->id, (string) $ambos->id], $catalogo['personal-'.$tema]['usuario_ids']);
        }
        Sanctum::actingAs($primero);
        $this->get(self::RUTA)->assertNotFound();
        Sanctum::actingAs($ambos);
        $this->get(self::RUTA)->assertOk();
        $this->get('/api/oficina/tema-personal/personal-stitch')->assertOk();

        $this->artisan('oficina:tema-slytherin', ['--retirar' => true])->assertSuccessful();
        $this->get(self::RUTA)->assertNotFound();
        $this->get('/api/oficina/tema-personal/personal-stitch')->assertOk();
    }

    public function test_agregar_rechaza_cuentas_y_listas_invalidas_sin_alterar_el_catalogo(): void
    {
        $disco = Storage::fake('local');
        $usuario = User::factory()->create(['rol' => RolUsuario::Administrador]);
        $cliente = User::factory()->create(['rol' => RolUsuario::Cliente]);
        $disco->put(self::CATALOGO, '{}');
        $this->artisan('oficina:tema-slytherin', ['--agregar' => true, 'usuarios' => [$usuario->email, $cliente->email]])->assertFailed();
        $this->artisan('oficina:tema-slytherin', ['--agregar' => true, '--retirar' => true])->assertFailed();
        $this->artisan('oficina:tema-slytherin', ['--agregar' => true])->assertFailed();
        $this->assertSame('{}', $disco->get(self::CATALOGO));

        $contenido = json_encode(['personal-slytherin' => ['usuario_ids' => [true, $usuario->id]]]);
        $disco->put(self::CATALOGO, $contenido);
        $this->artisan('oficina:tema-slytherin', ['--agregar' => true, 'usuarios' => [$usuario->email]])->assertFailed();
        $this->assertSame($contenido, $disco->get(self::CATALOGO));
        Sanctum::actingAs($usuario);
        $this->get(self::RUTA)->assertNotFound();
    }
}

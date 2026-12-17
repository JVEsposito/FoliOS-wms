<?php

namespace Tests\Feature\Api;

use App\Enums\RolUsuario;
use App\Models\PerfilAcceso;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TemaHarryPotterExclusivoTest extends TestCase
{
    use RefreshDatabase;

    private const RUTA = '/api/oficina/tema-personal/personal-harry-potter';

    private const CATALOGO = 'temas-oficina/catalogo.json';

    public function test_harry_potter_y_su_ilustracion_solo_se_entregan_a_las_cuentas_autorizadas(): void
    {
        Storage::fake('local');
        $perfil = PerfilAcceso::where('predeterminado', true)->where('rol_base', RolUsuario::SupervisorFrio)->firstOrFail();
        $perfil->update(['temas_oficina' => ['personal-harry-potter']]);
        [$autorizado, $otro] = User::factory()->count(2)->create(['rol' => RolUsuario::SupervisorFrio, 'perfil_acceso_id' => $perfil->id]);
        $this->getJson(self::RUTA)->assertUnauthorized();
        Sanctum::actingAs($autorizado);
        $this->get(self::RUTA)->assertNotFound();

        $this->artisan('oficina:tema-harry-potter', ['--agregar' => true, 'usuarios' => [$autorizado->email]])->assertSuccessful();
        $this->getJson('/api/oficina/contexto')->assertOk()
            ->assertJsonPath('data.temas_oficina', ['personal-harry-potter'])
            ->assertJsonPath('data.temas_oficina_personales.personal-harry-potter.nombre', 'Harry Potter')
            ->assertJsonPath('data.temas_oficina_personales.personal-harry-potter.color', '#101628')
            ->assertJsonPath('data.temas_oficina_personales.personal-harry-potter.claro', false)
            ->assertJsonMissingPath('data.temas_oficina_personales.personal-harry-potter.usuario_ids');
        $css = $this->get(self::RUTA)->assertOk()
            ->assertHeader('Content-Type', 'text/css; charset=UTF-8')
            ->assertHeader('Cache-Control', 'no-store, private')->getContent();
        $this->assertStringContainsString('[data-office-personal-theme="personal-harry-potter"]', $css);
        $this->assertSame(1, substr_count($css, 'data:image/webp;base64,UklGR'));
        $this->assertStringNotContainsString('__FOLIOS_TEMA_', $css);

        foreach ([$otro, User::factory()->create(['rol' => RolUsuario::Administrador])] as $usuario) {
            Sanctum::actingAs($usuario);
            $this->getJson('/api/oficina/contexto')->assertOk()
                ->assertJsonMissingPath('data.temas_oficina_personales.personal-harry-potter');
            $this->get(self::RUTA)->assertNotFound();
        }
        $this->getJson('/api/administracion/perfiles-acceso')->assertOk()
            ->assertJsonMissingPath('catalogo_temas.personal-harry-potter');
        $this->patchJson("/api/administracion/perfiles-acceso/{$perfil->id}/temas", ['temas_oficina' => ['personal-harry-potter']])
            ->assertUnprocessable();
    }

    public function test_las_cuentas_anteriores_reciben_el_tema_nuevo_sin_reescribir_el_catalogo_al_consultarlo(): void
    {
        $disco = Storage::fake('local');
        [$titular, $otro] = User::factory()->count(2)->create(['rol' => RolUsuario::Administrador]);
        $anterior = json_encode(['personal-slytherin' => [
            'nombre' => 'Slytherin', 'color' => '#081f1b', 'claro' => false,
            'usuario_ids' => [(string) $titular->id], 'correo' => $otro->email,
        ]]);
        $disco->put(self::CATALOGO, $anterior);
        $disco->put('temas-oficina/personal-slytherin.css', ':root { --antiguo: 1; }');
        Sanctum::actingAs($titular);
        $this->getJson('/api/oficina/contexto')->assertOk()
            ->assertJsonPath('data.temas_oficina_personales.personal-harry-potter.nombre', 'Harry Potter')
            ->assertJsonMissingPath('data.temas_oficina_personales.personal-slytherin');
        $this->get(self::RUTA)->assertOk();
        $this->get('/api/oficina/tema-personal/personal-slytherin')->assertNotFound();
        Sanctum::actingAs($otro);
        $this->get(self::RUTA)->assertNotFound();
        $this->assertSame($anterior, $disco->get(self::CATALOGO));

        $this->artisan('oficina:tema-harry-potter', ['--agregar' => true, 'usuarios' => [$otro->email]])->assertSuccessful();
        $catalogo = json_decode($disco->get(self::CATALOGO), true);
        $this->assertArrayNotHasKey('personal-slytherin', $catalogo);
        $this->assertSame([(string) $titular->id, (string) $otro->id], $catalogo['personal-harry-potter']['usuario_ids']);
        $this->assertSame($anterior, $disco->get($disco->files('temas-oficina/respaldos')[0]));
        $this->get(self::RUTA)->assertOk();
    }

    public function test_la_clave_nueva_prevalece_y_retirar_elimina_ambas_sin_recuperar_permisos(): void
    {
        $disco = Storage::fake('local');
        [$anterior, $actual] = User::factory()->count(2)->create(['rol' => RolUsuario::Administrador]);
        $catalogo = ['personal-slytherin' => ['usuario_ids' => [$anterior->id]]];
        Sanctum::actingAs($anterior);
        foreach ([null, ['usuario_ids' => []], ['usuario_ids' => [$actual->id]]] as $entrada) {
            $disco->put(self::CATALOGO, json_encode($catalogo + ['personal-harry-potter' => $entrada]));
            $this->get(self::RUTA)->assertNotFound();
        }
        Sanctum::actingAs($actual);
        $this->get(self::RUTA)->assertOk();
        $this->artisan('oficina:tema-harry-potter', ['--retirar' => true])->assertSuccessful();
        $this->assertSame([], json_decode($disco->get(self::CATALOGO), true));
        $this->get(self::RUTA)->assertNotFound();
        Sanctum::actingAs($anterior);
        $this->get(self::RUTA)->assertNotFound();
    }

    public function test_se_rechazan_asignaciones_anteriores_invalidas_hasta_reemplazarlas_expresamente(): void
    {
        $disco = Storage::fake('local');
        [$anterior, $actual] = User::factory()->count(2)->create(['rol' => RolUsuario::Administrador]);
        Sanctum::actingAs($anterior);
        foreach ([['correo' => $anterior->email], ['usuario_ids' => [$anterior->id, true]]] as $entrada) {
            $contenido = json_encode(['personal-slytherin' => $entrada]);
            $disco->put(self::CATALOGO, $contenido);
            $this->get(self::RUTA)->assertNotFound();
            $this->artisan('oficina:tema-harry-potter', ['--agregar' => true, 'usuarios' => [$actual->email]])->assertFailed();
            $this->assertSame($contenido, $disco->get(self::CATALOGO));
        }
        $this->artisan('oficina:tema-harry-potter', ['usuarios' => [$actual->email]])->assertSuccessful();
        $this->get(self::RUTA)->assertNotFound();
        Sanctum::actingAs($actual);
        $this->get(self::RUTA)->assertOk();
        $this->assertArrayNotHasKey('personal-slytherin', json_decode($disco->get(self::CATALOGO), true));
    }

    public function test_agregar_no_sustituye_ni_duplica_cuentas_y_retirar_no_afecta_al_otro_tema(): void
    {
        $disco = Storage::fake('local');
        [$primero, $segundo, $ambos] = User::factory()->count(3)->create(['rol' => RolUsuario::Administrador]);
        foreach (['stitch' => $primero, 'harry-potter' => $segundo] as $tema => $titular) {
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

        $this->artisan('oficina:tema-harry-potter', ['--retirar' => true])->assertSuccessful();
        $this->get(self::RUTA)->assertNotFound();
        $this->get('/api/oficina/tema-personal/personal-stitch')->assertOk();
    }

    public function test_agregar_rechaza_cuentas_y_listas_invalidas_sin_alterar_el_catalogo(): void
    {
        $disco = Storage::fake('local');
        $usuario = User::factory()->create(['rol' => RolUsuario::Administrador]);
        $cliente = User::factory()->create(['rol' => RolUsuario::Cliente]);
        $disco->put(self::CATALOGO, '{}');
        $this->artisan('oficina:tema-harry-potter', ['--agregar' => true, 'usuarios' => [$usuario->email, $cliente->email]])->assertFailed();
        $this->artisan('oficina:tema-harry-potter', ['--agregar' => true, '--retirar' => true])->assertFailed();
        $this->artisan('oficina:tema-harry-potter', ['--agregar' => true])->assertFailed();
        $this->assertSame('{}', $disco->get(self::CATALOGO));

        $contenido = json_encode(['personal-harry-potter' => ['usuario_ids' => [true, $usuario->id]]]);
        $disco->put(self::CATALOGO, $contenido);
        $this->artisan('oficina:tema-harry-potter', ['--agregar' => true, 'usuarios' => [$usuario->email]])->assertFailed();
        $this->assertSame($contenido, $disco->get(self::CATALOGO));
        Sanctum::actingAs($usuario);
        $this->get(self::RUTA)->assertNotFound();
    }
}

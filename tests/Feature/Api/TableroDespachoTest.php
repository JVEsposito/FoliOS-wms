<?php

namespace Tests\Feature\Api;

use App\Enums\RolUsuario;
use App\Models\Carga;
use App\Models\Cliente;
use App\Models\Embarque;
use App\Models\PerfilAcceso;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Calendario de «Operación ahora» y pantalla de oficina: embarques del rango con el avance
 * de sus cargas, 304 mientras nada cambia, y un perfil de pantalla que solo consulta.
 */
class TableroDespachoTest extends TestCase
{
    use RefreshDatabase;

    public function test_junta_embarques_con_sus_cargas_y_responde_304_mientras_nada_cambia(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-08-14 09:00', config('app.timezone')));
        $despachador = User::factory()->create(['rol' => RolUsuario::Despachador, 'activo' => true]);
        $cliente = $this->cliente($despachador);
        $embarqueId = $this->actingAs($despachador, 'sanctum')->postJson('/api/embarques', [
            'cliente_id' => $cliente->id,
            'fecha_programada' => '2026-08-14',
            'hora_programada' => '18:00',
            'modalidad' => 'maritimo',
            'nave_vuelo' => 'MSC ANNA',
            'instructivos' => [
                ['numero_externo' => 'A', 'cantidad_pallets' => 20, 'booking' => 'BK-1'],
                ['numero_externo' => 'B', 'cantidad_pallets' => 4],
            ],
        ])->assertCreated()->json('data.id');
        $cargaId = $this->actingAs($despachador, 'sanctum')
            ->postJson("/api/embarques/{$embarqueId}/confirmar", ['version_esperada' => 1, 'prioridad' => 'normal'])
            ->assertOk()->json('data.carga.id');
        Carga::query()->findOrFail($cargaId)->update(['estado' => 'pendiente', 'publicada_por_user_id' => $despachador->id, 'publicada_at' => now()]);

        $respuesta = $this->actingAs($despachador, 'sanctum')->getJson('/api/despacho/tablero')
            ->assertOk()
            ->assertJsonPath('hoy', '2026-08-14')
            ->assertJsonPath('desde', '2026-08-14')
            ->assertJsonPath('hasta', '2026-08-15')
            ->assertJsonPath('embarques.0.hora', '18:00')
            ->assertJsonPath('embarques.0.cliente', 'Cliente Tablero')
            ->assertJsonPath('embarques.0.nave', 'MSC ANNA')
            ->assertJsonPath('embarques.0.pallets', 24)
            ->assertJsonPath('embarques.0.bookings', ['BK-1'])
            ->assertJsonPath('embarques.0.carga.id', $cargaId)
            ->assertJsonPath('cargas.0.id', $cargaId)
            ->assertJsonPath('cargas.0.embarque', Embarque::query()->findOrFail($embarqueId)->codigo)
            ->assertJsonStructure(['cargas' => [['separacion' => ['acopiados', 'en_anden', 'total'], 'carguio' => ['cargados', 'total', 'porcentaje']]]]);
        $etag = $respuesta->headers->get('ETag');
        $this->assertNotEmpty($etag);

        $this->actingAs($despachador, 'sanctum')->withHeader('If-None-Match', $etag)
            ->get('/api/despacho/tablero', ['Accept' => 'application/json'])->assertStatus(304);

        Embarque::query()->findOrFail($embarqueId)->update(['hora_programada' => '19:30:00']);
        $this->actingAs($despachador, 'sanctum')->withHeader('If-None-Match', $etag)
            ->getJson('/api/despacho/tablero')->assertOk()->assertJsonPath('embarques.0.hora', '19:30');

        // Con la carga cerrada, el tablero sigue informando sus datos y toma la nave y el
        // contenedor de la planilla de control de despacho si el embarque no los tiene.
        Carga::query()->findOrFail($cargaId)->update(['estado' => 'cerrada', 'cerrada_at' => now(), 'patente' => 'ZZ9988']);
        Embarque::query()->findOrFail($embarqueId)->update(['nave_vuelo' => null]);
        DB::table('controles_despacho')->insert([
            'id' => (string) Str::uuid(), 'temporada_id' => Embarque::query()->findOrFail($embarqueId)->temporada_id, 'carga_id' => $cargaId,
            'estado' => 'borrador', 'version' => 1, 'operacion_inicio_id' => (string) Str::uuid(), 'iniciado_por_user_id' => $despachador->id, 'iniciado_at' => now(),
            'encabezado' => json_encode(['nave' => 'LIMA EXPRESS', 'contenedor' => 'HLXU7654321', 'hora_inicio' => '17:10', 'hora_termino' => '18:05']),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs($despachador, 'sanctum')->getJson('/api/despacho/tablero')->assertOk()
            ->assertJsonPath('embarques.0.nave', 'LIMA EXPRESS')
            ->assertJsonPath('embarques.0.contenedor', 'HLXU7654321')
            ->assertJsonPath('embarques.0.patente', 'ZZ9988')
            ->assertJsonPath('embarques.0.carga.estado', 'cerrada')
            ->assertJsonPath('embarques.0.carga.inicio_carguio', '17:10')
            ->assertJsonPath('embarques.0.carga.termino_carguio', '18:05')
            ->assertJsonPath('embarques.0.carga.pallets', 0)
            ->assertJsonPath('embarques.0.carga.salida_at', now()->toAtomString())
            ->assertJsonCount(0, 'cargas');

        $this->actingAs($despachador, 'sanctum')->getJson('/api/despacho/tablero?desde=2026-08-01&hasta=2026-09-10')
            ->assertUnprocessable()->assertJsonValidationErrors('hasta');
        $this->actingAs($despachador, 'sanctum')->getJson('/api/despacho/tablero?desde=2026-08-16&hasta=2026-08-20')
            ->assertOk()->assertJsonCount(0, 'embarques');
    }

    public function test_perfil_pantalla_entra_a_la_pantalla_y_solo_consulta(): void
    {
        $perfil = PerfilAcceso::query()->where('codigo', 'PANTALLA_DESPACHO')->sole();
        $this->assertSame(['frigorifico.cargas'], $perfil->modulos);
        $this->assertSame('/oficina/frigorifico/despacho/pantalla', $perfil->pantalla_inicio);
        $pantalla = User::factory()->create(['rol' => RolUsuario::Consulta, 'activo' => true, 'perfil_acceso_id' => $perfil->id]);

        $this->actingAs($pantalla, 'sanctum')->getJson('/api/despacho/tablero')->assertOk();
        $this->actingAs($pantalla, 'sanctum')->getJson('/api/cargas/pendientes')->assertOk();
        $this->actingAs($pantalla, 'sanctum')->postJson('/api/embarques', [])->assertForbidden();
        $this->actingAs($pantalla, 'sanctum')->getJson('/api/comex/comercial/itinerarios/naves?desde=2026-08-01&hasta=2026-08-10')->assertForbidden();

        $materiales = User::factory()->create(['rol' => RolUsuario::SupervisorMateriales, 'activo' => true]);
        $this->actingAs($materiales, 'sanctum')->getJson('/api/despacho/tablero')->assertForbidden();
        $this->actingAs($materiales, 'sanctum')->getJson('/api/comex/despacho/naves?desde=2026-08-01&hasta=2026-08-10')->assertForbidden();

        $this->get('/oficina/frigorifico/despacho/pantalla')->assertOk()
            ->assertSee('id="dispatchScreenRows"', false)
            ->assertSee('id="dispatchScreenToggle"', false)
            ->assertSee('data-active-office="despacho-pantalla"', false);
    }

    private function cliente(User $usuario): Cliente
    {
        return Cliente::query()->create([
            'codigo' => 'CLI-TB', 'nombre' => 'Cliente Tablero', 'codigo_folio_materiales' => 'TB', 'activo' => true,
            'creado_por_user_id' => $usuario->id, 'actualizado_por_user_id' => $usuario->id,
        ]);
    }
}

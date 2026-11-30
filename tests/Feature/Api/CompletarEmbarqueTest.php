<?php

namespace Tests\Feature\Api;

use App\Enums\RolUsuario;
use App\Models\Carga;
use App\Models\Cliente;
use App\Models\Embarque;
use App\Models\Puerto;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Con la carga iniciada o cerrada, el calendario solo completa transporte y documentos vacíos. */
class CompletarEmbarqueTest extends TestCase
{
    use RefreshDatabase;

    public function test_completa_solo_lo_vacio_aunque_la_carga_este_cerrada(): void
    {
        $despachador = User::factory()->create(['rol' => RolUsuario::Despachador, 'activo' => true]);
        $cliente = Cliente::query()->create([
            'codigo' => 'CLI-CE', 'nombre' => 'Cliente Completa', 'codigo_folio_materiales' => 'CE', 'activo' => true,
            'creado_por_user_id' => $despachador->id, 'actualizado_por_user_id' => $despachador->id,
        ]);
        $creado = $this->actingAs($despachador, 'sanctum')->postJson('/api/embarques', [
            'cliente_id' => $cliente->id, 'fecha_programada' => '2026-08-14', 'hora_programada' => '15:00', 'modalidad' => 'maritimo',
            'sello' => 'S-1',
            'instructivos' => [['numero_externo' => 'FLA-1', 'cantidad_pallets' => 20, 'booking' => 'BK-1'], ['numero_externo' => 'FLA-2', 'cantidad_pallets' => 4]],
        ])->assertCreated()->json('data');
        $cargaId = $this->actingAs($despachador, 'sanctum')->postJson("/api/embarques/{$creado['id']}/confirmar", ['version_esperada' => 1, 'prioridad' => 'normal'])
            ->assertOk()->json('data.carga.id');
        Carga::query()->findOrFail($cargaId)->update(['estado' => 'cerrada', 'cerrada_at' => now()]);
        $embarque = Embarque::query()->with('instructivos')->findOrFail($creado['id']);
        [$primero, $segundo] = $embarque->instructivos->sortBy('orden')->values()->all();
        $puerto = Puerto::query()->where('activo', true)->firstOrFail();

        $this->actingAs($despachador, 'sanctum')->getJson("/api/embarques/{$embarque->id}")->assertJsonPath('data.editable_calendario', false);
        $this->actingAs($despachador, 'sanctum')->postJson("/api/embarques/{$embarque->id}/completar", [
            'version_esperada' => $embarque->version,
            'nave_vuelo' => ' MSC Anna ', 'contenedor' => 'MSCU1234567', 'patente_camion' => 'abcd12', 'sello' => 's-1',
            'puerto_embarque_id' => $puerto->id,
            'instructivos' => [['id' => $primero->id, 'booking' => 'bk-1', 'sps' => 'SPS-9'], ['id' => $segundo->id, 'booking' => 'BK-2', 'recibidor' => 'Recibidor Uno']],
        ])->assertOk()
            ->assertJsonPath('data.nave_vuelo', 'MSC Anna')
            ->assertJsonPath('data.contenedor', 'MSCU1234567')
            ->assertJsonPath('data.patente_camion', 'ABCD12')
            ->assertJsonPath('data.sello', 'S-1')
            ->assertJsonPath('data.puerto_embarque_id', $puerto->id)
            ->assertJsonPath('data.version', $embarque->version + 1);
        $this->assertSame(['BK-1', 'SPS-9'], [$primero->fresh()->booking, $primero->fresh()->sps]);
        $this->assertSame(['BK-2', 'Recibidor Uno'], [$segundo->fresh()->booking, $segundo->fresh()->recibidor]);

        // Lo ya registrado no se reemplaza desde el calendario.
        $version = $embarque->fresh()->version;
        $this->actingAs($despachador, 'sanctum')->postJson("/api/embarques/{$embarque->id}/completar", ['version_esperada' => $version, 'contenedor' => 'OTRO9999999'])
            ->assertUnprocessable()->assertJsonPath('codigo', 'regla_de_negocio')
            ->assertJsonPath('message', 'Contenedor ya está registrado como «MSCU1234567». El calendario solo completa datos faltantes; corrígelo desde Cargas.');
        $this->actingAs($despachador, 'sanctum')->postJson("/api/embarques/{$embarque->id}/completar", ['version_esperada' => $version, 'nave_vuelo' => 'msc anna'])
            ->assertUnprocessable()->assertJsonPath('message', 'No hay datos nuevos para completar: todo lo enviado ya estaba registrado.');
        $this->actingAs($despachador, 'sanctum')->postJson("/api/embarques/{$embarque->id}/completar", ['version_esperada' => $version - 1, 'transportista' => 'MSC'])
            ->assertConflict();
        $this->actingAs(User::factory()->create(['rol' => RolUsuario::Consulta, 'activo' => true]), 'sanctum')
            ->postJson("/api/embarques/{$embarque->id}/completar", ['version_esperada' => $version, 'transportista' => 'MSC'])->assertForbidden();
        $this->assertSame('MSCU1234567', $embarque->fresh()->contenedor);
    }
}

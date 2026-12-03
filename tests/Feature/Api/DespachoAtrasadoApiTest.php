<?php

namespace Tests\Feature\Api;

use App\Enums\RolUsuario;
use App\Models\Camara;
use App\Models\Carga;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\PreparaDespachoFrigorifico;
use Tests\TestCase;

/**
 * «Despacho atrasado»: la digitadora no alcanzó a crear la carga en FoliOS y el camión ya salió.
 * Administración la registra ya cerrada desde la lista de folios, con la hora real de salida.
 */
class DespachoAtrasadoApiTest extends TestCase
{
    use PreparaDespachoFrigorifico, RefreshDatabase;

    private const MOTIVO = 'La digitadora no alcanzó a crear la carga.';

    public function test_crea_carga_cerrada_regularizada_con_pallets_ubicados_y_sin_ubicar(): void
    {
        $ctx = $this->crearContextoFrio(2, 'DATR');
        $sinUbicar = $this->folioSinUbicar('DATR-SU-01');
        $numeros = [...collect($ctx['folios'])->pluck('numero_folio')->all(), $sinUbicar->numero_folio];
        $version = Camara::find($ctx['camara']->id)->version_plano;
        $salida = now()->toImmutable()->subHours(3)->startOfMinute();

        $respuesta = $this->registrar($ctx['administrador'], [
            'folios' => $numeros,
            'anden_id' => $ctx['anden']->id,
            'ocurrido_at' => $salida->toAtomString(),
            'numero_orden_externa' => 'ORDEN-ATR-01',
        ])
            ->assertCreated()
            ->assertJsonPath('data.estado', 'cerrada')
            ->assertJsonPath('data.numero_orden_externa', 'ORDEN-ATR-01')
            ->assertJsonPath('data.cierre.administrativo', true)
            ->assertJsonPath('data.cierre.motivo_administrativo', self::MOTIVO)
            ->assertJsonPath('data.cierre.cerrada_at', $salida->toAtomString());

        $carga = Carga::findOrFail($respuesta->json('data.id'));
        $this->assertMatchesRegularExpression('/^CAR-\d{6}$/', $carga->codigo);
        $this->assertSame(3, $carga->asignacionesHistoricas()->where('estado', 'despachado')->count());
        foreach ([...$ctx['folios'], $sinUbicar] as $folio) {
            $this->assertDatabaseHas('folios', ['id' => $folio->id, 'estado_operacional' => 'despachado', 'activo' => false]);
            $this->assertDatabaseMissing('ubicaciones_actuales', ['folio_id' => $folio->id]);
            $this->assertDatabaseMissing('reservas_carga_folio', ['folio_id' => $folio->id]);
            $this->assertDatabaseHas('carga_folios', ['carga_id' => $carga->id, 'folio_id' => $folio->id,
                'anden_id' => $ctx['anden']->id, 'enviado_anden_at' => $salida->toDateTimeString()]);
        }
        $this->assertSame($version + 1, Camara::find($ctx['camara']->id)->version_plano);
        $this->assertSame('nuevo', $carga->eventos()->where('tipo', 'despacho_atrasado')->sole()->datos['caso']);
    }

    public function test_folio_de_carga_abierta_sugiere_cerrar_atrasado(): void
    {
        $ctx = $this->crearContextoFrio(1, 'DATRABI');
        $abierta = $this->crearCargaPublicada($ctx['despachador'], $ctx['anden'], $ctx['folios']);

        $this->registrar($ctx['administrador'], ['folios' => [$ctx['folios'][0]->numero_folio], 'anden_id' => $ctx['anden']->id])
            ->assertUnprocessable()
            ->assertJsonPath('errores.0.codigo', 'asignado_otra_carga')
            ->assertJsonPath('errores.0.mensaje', "El folio {$ctx['folios'][0]->numero_folio} ya está en la carga {$abierta->codigo}; usa «Cerrar atrasado» en esa carga.");
        $this->assertSame(1, Carga::count());
    }

    public function test_mismo_uuid_no_duplica_la_carga(): void
    {
        $ctx = $this->crearContextoFrio(1, 'DATRUUID');
        $datos = [
            'operacion_id' => (string) Str::uuid(),
            'folios' => [$ctx['folios'][0]->numero_folio],
            'anden_id' => $ctx['anden']->id,
            'ocurrido_at' => now()->subHour()->startOfMinute()->toAtomString(),
        ];

        $id = $this->registrar($ctx['administrador'], $datos)->assertCreated()->json('data.id');
        $this->assertSame($id, $this->registrar($ctx['administrador'], $datos)->assertSuccessful()->json('data.id'));
        $this->registrar($ctx['administrador'], [...$datos, 'conductor' => 'Otro conductor'])->assertConflict();
        $this->assertSame(1, Carga::count());
    }

    public function test_numero_de_orden_repetido_se_rechaza(): void
    {
        $ctx = $this->crearContextoFrio(2, 'DATRORD');
        $this->registrar($ctx['administrador'], ['folios' => [$ctx['folios'][0]->numero_folio], 'anden_id' => $ctx['anden']->id,
            'numero_orden_externa' => 'ORDEN-DUP'])->assertCreated();

        $this->registrar($ctx['administrador'], ['folios' => [$ctx['folios'][1]->numero_folio], 'anden_id' => $ctx['anden']->id,
            'numero_orden_externa' => 'ORDEN-DUP'])->assertUnprocessable();
        $this->assertSame(1, Carga::count());
    }

    public function test_mas_de_26_folios_se_rechaza_con_422(): void
    {
        $ctx = $this->crearContextoFrio(1, 'DATR27');
        $folios = collect(range(1, 27))->map(fn (int $n): string => sprintf('NO-EXISTE-%02d', $n))->all();

        $this->registrar($ctx['administrador'], ['folios' => $folios, 'anden_id' => $ctx['anden']->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('folios');
    }

    public function test_el_despachador_recibe_403(): void
    {
        $ctx = $this->crearContextoFrio(1, 'DATR403');

        $this->registrar(User::factory()->create(['rol' => RolUsuario::Despachador, 'activo' => true]),
            ['folios' => [$ctx['folios'][0]->numero_folio], 'anden_id' => $ctx['anden']->id])
            ->assertForbidden();
        $this->assertSame(0, Carga::count());
    }

    /** @param  array<string, mixed>  $datos */
    private function registrar(User $usuario, array $datos): TestResponse
    {
        return $this->actingAs($usuario, 'sanctum')->postJson('/api/cargas/despacho-atrasado', [
            'operacion_id' => (string) Str::uuid(),
            'ocurrido_at' => now()->subMinute()->toAtomString(),
            'patente' => 'ab-cd-12',
            'conductor' => 'Juan Soto',
            'motivo' => self::MOTIVO,
            ...$datos,
        ]);
    }
}

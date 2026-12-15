<?php

namespace Tests\Feature\Api;

use App\Enums\RolUsuario;
use App\Models\Cliente;
use App\Models\MovimientoEnvase;
use App\Models\RecepcionRomana;
use App\Models\Temporada;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Concerns\PreparaInspeccionesEnvases;
use Tests\TestCase;

/**
 * Compradores de fruta comercial: se llevan bins del cliente y los devuelven a la planta sin tener CSG.
 * La devolución abona la cuenta del cliente igual que la de un productor y queda atribuida al comprador.
 */
class DevolucionEnvasesCompradorTest extends TestCase
{
    use PreparaInspeccionesEnvases;
    use RefreshDatabase;

    private Temporada $temporada;

    private Cliente $cliente;

    private User $administrador;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-15 16:30:00', 'America/Santiago'));
        $this->temporada = Temporada::query()->where('activa', true)->firstOrFail();
        $this->cliente = Cliente::create(['codigo' => '8F-001', 'nombre' => '8 FUEGOS', 'activo' => true]);
        $this->administrador = User::factory()->create(['rol' => RolUsuario::Administrador]);
    }

    public function test_romana_registra_la_devolucion_de_un_comprador_sin_csg(): void
    {
        $this->actingAs(User::factory()->create(['rol' => RolUsuario::OperadorRomana]), 'sanctum');

        $this->postJson('/api/romana/recepciones', $this->payload(['devolucion_comprador_rut' => '76.123.456-1']))
            ->assertUnprocessable()->assertJsonPath('errors.devolucion_comprador_rut.0', 'Ingresa un RUT de comprador válido.');
        $this->postJson('/api/romana/recepciones', $this->payload(['devolucion_comprador_nombre' => ' ']))
            ->assertUnprocessable()->assertJsonValidationErrors('devolucion_comprador_nombre');
        $sinPropiedad = $this->payload();
        unset($sinPropiedad['envases'][0]['propiedad']);
        $this->postJson('/api/romana/recepciones', $sinPropiedad)->assertUnprocessable()->assertJsonValidationErrors('envases.0.propiedad');
        $this->assertSame(0, RecepcionRomana::query()->count());

        $datos = $this->postJson('/api/romana/recepciones', $this->payload())->assertCreated()->json('data');

        $this->assertSame('devolucion', $datos['concepto_envases']);
        $this->assertSame([
            'productor' => ['id' => null, 'codigo' => 'RUT 76.123.456-0', 'nombre' => 'FRUTOS DEL VALLE SPA'],
            'comprador' => ['rut' => '76123456-0', 'nombre' => 'FRUTOS DEL VALLE SPA'],
            'guia_salida' => 'DC-2612-0004',
        ], $datos['devolucion']);
        $recepcion = RecepcionRomana::findOrFail($datos['id']);
        $this->assertNull($recepcion->devolucion_productor_csg_id);
        $this->assertTrue($recepcion->esDevolucionComprador());
        $this->assertSame('2026-12-14 21:10:00', $recepcion->ingreso_at->utc()->format('Y-m-d H:i:s'));
        $conceptos = collect($this->getJson('/api/romana/catalogos')->assertOk()->json('conceptos_envases'))->keyBy('codigo');
        $this->assertSame(['devolucion', 'comprador'], [$conceptos['devolucion_comprador']['concepto'], $conceptos['devolucion_comprador']['origen']]);
        $this->assertSame('Devolución de envases de comprador de fruta comercial (sin CSG)', $conceptos['devolucion_comprador']['nombre']);
        $this->assertSame('productor', $conceptos['devolucion']['origen']);

        $this->validar($recepcion, ['bins' => 20, 'totes' => 40]);

        $movimientos = MovimientoEnvase::query()->where('recepcion_romana_id', $recepcion->id)->orderBy('tipo_envase')->get();
        $this->assertSame(['devolucion_envases'], $movimientos->pluck('tipo_movimiento')->map->value->unique()->values()->all());
        $this->assertSame(['cliente', 'arrendada'], $movimientos->pluck('propiedad')->map->value->all());
        $this->assertSame([1, 1], $movimientos->pluck('signo_cuenta')->all());
        $this->assertSame([1, 1], $movimientos->pluck('signo_existencia')->all());
        $this->assertSame('RUT 76.123.456-0', $movimientos->first()->datos['devolucion']['productor']['codigo']);
        $this->assertSame('76123456-0', $movimientos->first()->datos['devolucion']['comprador']['rut']);
    }

    public function test_un_comprador_no_exige_csg_y_descarta_uno_enviado(): void
    {
        $this->actingAs(User::factory()->create(['rol' => RolUsuario::OperadorRomana]), 'sanctum');

        $datos = $this->postJson('/api/romana/recepciones', $this->payload(['devolucion_productor_csg_id' => (string) Str::uuid()]))
            ->assertCreated()->json('data');

        $this->assertNull(RecepcionRomana::findOrFail($datos['id'])->devolucion_productor_csg_id);
        // Sin origen se asume productor, como hasta ahora: el CSG vuelve a ser obligatorio.
        $productor = $this->payload(['devolucion_origen' => null]);
        $this->postJson('/api/romana/recepciones', $productor)->assertUnprocessable()->assertJsonValidationErrors('devolucion_productor_csg_id');
        $this->postJson('/api/romana/recepciones', $this->payload(['devolucion_origen' => 'otro']))
            ->assertUnprocessable()->assertJsonValidationErrors('devolucion_origen');
    }

    private function payload(array $cambios = []): array
    {
        return [
            'operacion_id' => (string) Str::uuid(),
            'temporada_id' => $this->temporada->id,
            'cliente_id' => $this->cliente->id,
            'tipo_recepcion' => 'solo_envases',
            'concepto_envases' => 'devolucion',
            'devolucion_origen' => 'comprador',
            'devolucion_comprador_rut' => '76.123.456-0',
            'devolucion_comprador_nombre' => ' Frutos del Valle SpA ',
            'devolucion_guia_salida' => 'dc-2612-0004',
            'fecha_ingreso' => '2026-12-14',
            'hora_ingreso' => '18:10',
            'envases' => [
                ['tipo_envase' => 'bins', 'cantidad' => 20, 'propiedad' => 'cliente'],
                ['tipo_envase' => 'totes', 'cantidad' => 40, 'propiedad' => 'arrendada'],
            ],
            'numero_guia_despacho' => 'DEV-COM-77',
            'patente_camion' => 'KLRT22',
            'tipo_camion' => 'plano',
            'rut_conductor' => '12.345.678-5',
            'nombre_conductor' => 'Pedro Soto',
            ...$cambios,
        ];
    }

    /** @param array<string, int> $cantidades */
    private function validar(RecepcionRomana $recepcion, array $cantidades): void
    {
        $validacion = $this->actingAs(User::factory()->create(['rol' => RolUsuario::ValidadorMp]), 'sanctum')->postJson(
            '/api/validacion-mp/recepciones/'.$recepcion->id.'/tomar',
            ['operacion_id' => (string) Str::uuid()],
        )->assertOk()->json('data');
        $ruta = '/api/validacion-mp/validaciones/'.$validacion['id'].'/confirmar';
        $this->postJson($ruta, $this->payloadConInspeccionRc02($ruta, [
            'operacion_id' => (string) Str::uuid(),
            'envases' => collect($cantidades)->map(fn (int $cantidad, string $tipo): array => ['tipo_envase' => $tipo, 'cantidad_validada' => $cantidad])->values()->all(),
        ]))->assertOk();
        $this->actingAs($this->administrador, 'sanctum');
    }
}

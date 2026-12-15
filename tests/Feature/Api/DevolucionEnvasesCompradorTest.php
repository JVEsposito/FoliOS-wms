<?php

namespace Tests\Feature\Api;

use App\Enums\ConceptoEnvasesRomana;
use App\Enums\RolUsuario;
use App\Exceptions\ConflictoOperacion;
use App\Models\Cliente;
use App\Models\DespachoComercialRetorno;
use App\Models\MovimientoEnvase;
use App\Models\ProductorCsg;
use App\Models\RecepcionRomana;
use App\Models\Temporada;
use App\Models\User;
use App\Services\Envases\ServicioCorreccionPropiedadEnvases;
use App\Services\Envases\ServicioCuentaCorrienteEnvases;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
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

    public function test_editar_una_devolucion_de_comprador_mantiene_o_cambia_el_origen(): void
    {
        $this->actingAs(User::factory()->create(['rol' => RolUsuario::Administrador]), 'sanctum');
        $payload = $this->payload();
        $id = $this->postJson('/api/romana/recepciones', $payload)->assertCreated()->json('data.id');

        $this->putJson("/api/romana/recepciones/{$id}", [...$payload, 'operacion_id' => (string) Str::uuid(),
            'devolucion_comprador_rut' => '76123456-0', 'devolucion_comprador_nombre' => 'Frutos del Valle Limitada'])
            ->assertOk()->assertJsonPath('data.devolucion.comprador.nombre', 'FRUTOS DEL VALLE LIMITADA');

        $productor = $this->productorCsg('90624', 'AGRICOLA RIBAGORZA SPA');
        $this->putJson("/api/romana/recepciones/{$id}", [...$payload, 'operacion_id' => (string) Str::uuid(),
            'devolucion_origen' => 'productor', 'devolucion_productor_csg_id' => $productor->id])
            ->assertOk()->assertJsonPath('data.devolucion.productor.codigo', '90624');
        $recepcion = RecepcionRomana::findOrFail($id);
        $this->assertNull($recepcion->devolucion_comprador_rut);
        $this->assertNull($recepcion->devolucion_comprador_nombre);
        $this->assertFalse($recepcion->esDevolucionComprador());

        $this->putJson("/api/romana/recepciones/{$id}", [...$payload, 'operacion_id' => (string) Str::uuid()])
            ->assertOk()->assertJsonPath('data.devolucion.comprador.rut', '76123456-0');
        $this->assertNull(RecepcionRomana::findOrFail($id)->devolucion_productor_csg_id);
    }

    public function test_sugiere_compradores_del_cliente_con_su_ultima_razon_social(): void
    {
        $this->actingAs(User::factory()->create(['rol' => RolUsuario::OperadorRomana]), 'sanctum');
        $this->postJson('/api/romana/recepciones', $this->payload(['fecha_ingreso' => '2026-12-12', 'hora_ingreso' => '10:00',
            'devolucion_comprador_nombre' => 'Frutos del Valle', 'numero_guia_despacho' => 'DEV-1']))->assertCreated();
        $this->postJson('/api/romana/recepciones', $this->payload(['devolucion_comprador_rut' => '761234560',
            'devolucion_comprador_nombre' => 'Frutos del Valle SpA', 'numero_guia_despacho' => 'DEV-2']))->assertCreated();
        $this->postJson('/api/romana/recepciones', $this->payload(['devolucion_comprador_rut' => '11.111.111-1',
            'devolucion_comprador_nombre' => 'Comercial Uno', 'numero_guia_despacho' => 'DEV-3']))->assertCreated();
        $otro = Cliente::create(['codigo' => 'OT-001', 'nombre' => 'OTRO', 'activo' => true]);
        $this->postJson('/api/romana/recepciones', $this->payload(['cliente_id' => $otro->id, 'devolucion_comprador_rut' => '22.222.222-2',
            'devolucion_comprador_nombre' => 'De otro cliente', 'numero_guia_despacho' => 'DEV-4']))->assertCreated();

        $this->getJson("/api/envases/devoluciones/compradores/{$this->cliente->id}")->assertOk()->assertExactJson(['data' => [
            ['rut' => '11111111-1', 'rut_formateado' => '11.111.111-1', 'nombre' => 'COMERCIAL UNO'],
            ['rut' => '76123456-0', 'rut_formateado' => '76.123.456-0', 'nombre' => 'FRUTOS DEL VALLE SPA'],
        ]]);
    }

    public function test_buscar_salida_encuentra_un_despacho_comercial_y_avisa(): void
    {
        $this->actingAs(User::factory()->create(['rol' => RolUsuario::OperadorRomana]), 'sanctum');
        $despacho = DespachoComercialRetorno::create(['temporada_id' => $this->temporada->id, 'numero' => 'DC-2612-0004',
            'destinatario' => 'Frutos del Valle', 'estado' => 'confirmado', 'numero_guia_sii' => '88123',
            'creado_por_user_id' => $this->administrador->id, 'confirmado_por_user_id' => $this->administrador->id,
            'confirmado_at' => '2026-12-13 15:00:00']);
        Schema::withoutForeignKeyConstraints(function () use ($despacho): void {
            foreach ([['bins', 1], ['bins', 1], ['caja_3_4', 30]] as [$tipo, $cantidad]) {
                DB::table('despachos_comerciales_retorno_bins')->insert(['id' => (string) Str::uuid(), 'despacho_comercial_id' => $despacho->id,
                    'bin_retorno_packing_id' => (string) Str::uuid(), 'folio_definitivo' => 'PR-'.Str::random(5), 'clasificacion' => 'CECOM',
                    'kilos_definitivos' => 400, 'tipo_envase' => $tipo, 'cantidad_envases' => $cantidad, 'created_at' => now(), 'updated_at' => now()]);
            }
        });

        foreach (['dc-2612-0004', '88123'] as $numero) {
            $salida = $this->getJson('/api/envases/devoluciones/salida?'.http_build_query(['cliente_id' => $this->cliente->id, 'numero' => $numero]))
                ->assertOk()->json('data.salidas.0');
            $this->assertSame('despacho_comercial', $salida['origen']);
            $this->assertSame('DC-2612-0004 · guía SII 88123', $salida['documento']);
            $this->assertSame('Frutos del Valle', $salida['destinatario']);
            $this->assertNull($salida['productor']);
            $this->assertSame([['tipo_envase' => 'bins', 'cantidad' => 2, 'propiedad' => null], ['tipo_envase' => 'caja_3_4', 'cantidad' => 30, 'propiedad' => null]], $salida['envases']);
            $this->assertStringContainsString('no descontó envases de la cuenta del cliente', $salida['aviso']);
        }
        $despacho->update(['estado' => 'borrador']);
        $this->getJson('/api/envases/devoluciones/salida?'.http_build_query(['cliente_id' => $this->cliente->id, 'numero' => '88123']))
            ->assertOk()->assertJsonCount(0, 'data.salidas');
    }

    public function test_la_correccion_de_propiedad_de_cuenta_envases_no_toca_una_devolucion_de_comprador(): void
    {
        $this->actingAs(User::factory()->create(['rol' => RolUsuario::OperadorRomana]), 'sanctum');
        $recepcion = RecepcionRomana::findOrFail($this->postJson('/api/romana/recepciones', $this->payload())->assertCreated()->json('data.id'));
        $this->validar($recepcion, ['bins' => 20, 'totes' => 40]);
        $movimiento = MovimientoEnvase::query()->where('recepcion_romana_id', $recepcion->id)->firstOrFail();

        $this->expectException(ConflictoOperacion::class);
        $this->expectExceptionMessage('corrígela desde Romana');
        app(ServicioCorreccionPropiedadEnvases::class)->corregir($movimiento, ConceptoEnvasesRomana::Arriendo, 'Prueba de corrección', $this->administrador);
    }

    public function test_el_estado_de_cuenta_agrupa_al_comprador_y_no_como_sin_productor(): void
    {
        $this->actingAs(User::factory()->create(['rol' => RolUsuario::OperadorRomana]), 'sanctum');
        $recepcion = RecepcionRomana::findOrFail($this->postJson('/api/romana/recepciones', $this->payload())->assertCreated()->json('data.id'));
        $this->validar($recepcion, ['bins' => 20, 'totes' => 40]);

        $cuenta = app(ServicioCuentaCorrienteEnvases::class)->estadoCuenta($this->cliente, $this->temporada, null, null);
        $resumen = collect($cuenta['resumen_csg'])->firstWhere('codigo', 'RUT 76.123.456-0');
        $this->assertSame('FRUTOS DEL VALLE SPA', $resumen['nombre']);
        $this->assertNull(collect($cuenta['resumen_csg'])->firstWhere('codigo', null));
        $this->assertSame(['Comprador: FRUTOS DEL VALLE SPA (76.123.456-0) · devuelve guía DC-2612-0004'], collect($cuenta['movimientos'])->pluck('productor')->unique()->values()->all());
        $grupo = collect($cuenta['detalle_csg'])->firstWhere('codigo', 'RUT 76.123.456-0');
        $this->assertSame(['Guía de ingreso N° DEV-COM-77'], collect($grupo['documentos'])->pluck('titulo')->all());

        $win = fn (string $texto): string => iconv('UTF-8', 'Windows-1252', $texto);
        $pdf = $this->get('/api/envases/cuenta-corriente/estado-cuenta?cliente_id='.$this->cliente->id)->assertOk()->getContent();
        $this->assertStringContainsString($win('Comprador: FRUTOS DEL VALLE SPA'), $pdf);
        $this->assertStringNotContainsString('(Sin productor asociado)', $pdf);
        $this->assertStringNotContainsString('CSG RUT', $pdf);
        $excel = $this->get('/api/envases/cuenta-corriente/estado-cuenta?formato=xlsx&cliente_id='.$this->cliente->id)->assertOk();
        $hoja = (string) file_get_contents('zip://'.$excel->baseResponse->getFile()->getPathname().'#xl/worksheets/sheet1.xml');
        $this->assertStringContainsString('Comprador: FRUTOS DEL VALLE SPA (76.123.456-0)', $hoja);
        $this->assertStringNotContainsString('RUT 76.123.456-0', $hoja);
        $movimientos = $this->getJson('/api/envases/cuenta-corriente/movimientos?temporada_id='.$this->temporada->id)->assertOk()->json('data');
        $this->assertSame([false], collect($movimientos)->pluck('puede_corregir_propiedad')->unique()->values()->all());
        $this->assertSame('76123456-0', $movimientos[0]['devolucion']['comprador']['rut']);
    }

    private function productorCsg(string $codigo, string $nombre): ProductorCsg
    {
        $productor = ProductorCsg::create([
            'codigo' => $codigo, 'razon_social' => $nombre, 'predio' => 'Predio '.$codigo,
            'estado_sag' => 'activo', 'fuente_url' => 'https://www.sag.gob.cl/',
            'primera_verificacion_at' => now(), 'ultima_verificacion_at' => now(),
            'ultima_consulta_user_id' => $this->administrador->id, 'respuesta_hash' => hash('sha256', $codigo),
        ]);
        $this->cliente->productoresCsg()->attach($productor, [
            'id' => (string) Str::uuid(), 'activo' => true,
            'asociado_por_user_id' => $this->administrador->id, 'actualizado_por_user_id' => $this->administrador->id,
        ]);

        return $productor;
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

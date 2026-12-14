<?php

namespace Tests\Feature\Api;

use App\Enums\RolUsuario;
use App\Models\ConexionExterna;
use App\Models\Folio;
use App\Models\LecturaStockOrigen;
use App\Models\PalletStockOrigen;
use App\Models\PerfilAcceso;
use App\Models\Temporada;
use App\Models\User;
use App\Services\Integraciones\ConectorMySqlLectura;
use App\Services\Integraciones\ServicioLecturaStockOrigen;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class ConsolidacionPtTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/existencias/consolidacion-pt';

    private const AMBITO = ['cliente' => 'EMP', 'bodega' => 'AR01', 'temporada_origen' => '00'];

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['rol' => RolUsuario::Administrador]);
        ConexionExterna::create([
            'nombre' => 'Planta', 'credenciales' => [], 'activa' => true, 'version' => 1,
            'creado_por_user_id' => $this->admin->id, 'actualizado_por_user_id' => $this->admin->id,
        ]);
    }

    public function test_exige_administrador_activo_con_acceso_a_ambos_modulos(): void
    {
        $this->getJson(self::URL.'/alcances')->assertUnauthorized();
        $perfil = PerfilAcceso::create([
            'codigo' => 'SOLO-CARGAS', 'nombre' => 'Solo cargas', 'rol_base' => RolUsuario::Administrador,
            'modulos' => ['frigorifico.cargas'], 'modulos_tablet' => [], 'activo' => true,
        ]);
        foreach ([
            ['rol' => RolUsuario::SupervisorFrio],
            ['rol' => RolUsuario::Administrador, 'activo' => false],
            ['rol' => RolUsuario::Administrador, 'perfil_acceso_id' => $perfil->id],
        ] as $datos) {
            $this->actingAs(User::factory()->create($datos), 'sanctum');
            $this->getJson(self::URL.'/alcances')->assertForbidden();
            $this->getJson(self::URL)->assertForbidden();
            $this->getJson(self::URL.'/historial')->assertForbidden();
            $this->postJson(self::URL.'/aplicar')->assertForbidden();
        }
    }

    public function test_cruza_la_existencia_vigente_incluido_repaletizaje_sin_alterar_saldos(): void
    {
        $otra = Temporada::create([...$this->vigenciaProductiva(), 'codigo' => 'OTRA', 'nombre' => 'Otra', 'activa' => false]);
        $this->folio('OTRO-CICLO', ['temporada_id' => $otra->id]);
        $this->folio('SALIO', ['estado_operacional' => 'despachado']);
        $this->folio('CONSUMIDO', ['estado_operacional' => 'agotado', 'activo' => false]);
        $this->folio('00042', ['origen_sistema' => 'repaletizaje', 'tipo_bulto' => 'saldo']);
        $this->folio('SIN-BODEGA');
        $this->folio('CAJAS');
        $this->leer([
            ['Pallet' => '00042', 'cantidad' => 12, 'cod_estado_stock_paletizado' => 'PI'],
            ['Pallet' => 'OTRO-CICLO', 'cantidad' => 12],
            ['Pallet' => 'SALIO', 'cantidad' => 12],
            ['Pallet' => 'CONSUMIDO', 'cantidad' => 12],
        ]);
        $this->travel(1)->minute();
        $lectura = $this->leer([
            ['Pallet' => '42', 'cantidad' => 15],
            ['Pallet' => 'CAJAS', 'cantidad' => 3],
            ['Pallet' => 'CAJAS', 'cantidad' => 6],
            ['Pallet' => 'OTRO-CLIENTE', 'cantidad' => 24, 'cod_empresa' => 'OTR'],
            ['Pallet' => 'OTRA-TEMPORADA', 'cantidad' => 21, 'cod_temporada' => '01'],
        ]);
        $antes = DB::table('folios')->orderBy('id')->get();

        $this->actingAs($this->admin, 'sanctum')->getJson(self::URL.'/alcances')
            ->assertOk()->assertJsonPath('lectura_id', $lectura->id)->assertJsonFragment(self::AMBITO);
        $this->getJson(self::URL)->assertUnprocessable();
        $filas = $this->getJson($this->urlCorte($lectura))
            ->assertOk()->assertJsonPath('lectura_id', $lectura->id)
            ->assertJsonPath('excluidos', 1)
            ->assertJsonCount(3, 'filas')->collect('filas')->keyBy('numero');
        $this->assertSame('solo_folios', $filas['00042']['estado']);
        $this->assertSame(12, $filas['00042']['local']);
        $this->assertNull($filas['00042']['planta']);
        $this->assertSame('solo_planta', $filas['42']['estado']);
        $this->assertNull($filas['42']['local']);
        $this->assertSame(15, $filas['42']['planta']);
        $this->assertSame('diferencia', $filas['CAJAS']['estado']);
        $this->assertSame(12, $filas['CAJAS']['local']);
        $this->assertSame(9, $filas['CAJAS']['planta']);
        $this->assertEquals($antes, DB::table('folios')->orderBy('id')->get());
    }

    public function test_incluye_todos_los_folios_aunque_haya_mas_de_quinientos_ausentes(): void
    {
        $base = $this->folio('LOCAL-0')->getAttributes();
        $this->leer([['Pallet' => 'LOCAL-0', 'cantidad' => 12]]);
        $this->travel(1)->minute();
        $lectura = $this->leer();
        $origen = PalletStockOrigen::where('numero_pallet', 'LOCAL-0')->sole()->getAttributes();
        $filas = [];
        $ausentes = [];
        for ($i = 1; $i <= 500; $i++) {
            $filas[] = [...$base, 'id' => (string) Str::uuid(), 'numero_folio' => 'LOCAL-'.$i];
            $ausentes[] = [...$origen, 'id' => (string) Str::uuid(), 'numero_pallet' => 'LOCAL-'.$i];
        }
        DB::table('folios')->insert($filas);
        DB::table('pallets_stock_origen')->insert($ausentes);
        $this->actingAs($this->admin, 'sanctum')->getJson($this->urlCorte($lectura))->assertOk()->assertJsonCount(502, 'filas');
    }

    public function test_rechaza_lectura_inexistente_vencida_o_de_otra_configuracion(): void
    {
        $this->actingAs($this->admin, 'sanctum')->getJson(self::URL.'/alcances')->assertConflict();
        $this->leer();
        $this->getJson(self::URL.'/alcances')->assertOk();
        $this->travel((int) config('integraciones.stock_pt.vigencia_minutos') + 1)->minutes();
        $this->getJson(self::URL.'/alcances')->assertConflict();
        $this->leer();
        config(['integraciones.stock_pt.tabla' => 'otra_vista']);
        $this->getJson(self::URL.'/alcances')->assertConflict();
    }

    public function test_una_lectura_fallida_no_permite_reutilizar_la_copia_previa(): void
    {
        $this->leer();
        $this->travel(1)->minute();
        $this->assertSame('fallida', $this->leer([])->estado);
        $this->actingAs($this->admin, 'sanctum')->getJson(self::URL.'/alcances')->assertConflict();
    }

    public function test_rechaza_tanto_filas_de_una_lectura_puntual_como_una_copia_incompleta(): void
    {
        $global = $this->leer();
        $puntual = $global->replicate();
        $puntual->numero_pallet = 'PLANTA';
        $puntual->save();
        $pallet = PalletStockOrigen::query()->sole();
        $pallet->update(['lectura_stock_origen_id' => $puntual->id]);
        $this->actingAs($this->admin, 'sanctum')->getJson(self::URL.'/alcances')->assertConflict();
        $pallet->update(['lectura_stock_origen_id' => $global->id, 'presente' => false]);
        $this->getJson(self::URL.'/alcances')->assertConflict();
    }

    public function test_ajusta_solo_la_seleccion_conservando_la_trazabilidad_y_un_historial_idempotente(): void
    {
        $folio = $this->folio('CAJAS');
        $otro = $this->folio('OTRO');
        $lectura = $this->leer([['Pallet' => 'CAJAS', 'cantidad' => 9], ['Pallet' => 'OTRO', 'cantidad' => 10]]);
        $datos = $this->solicitud($lectura);
        $this->postJson(self::URL.'/aplicar', [...$datos, 'motivo' => ''])->assertUnprocessable();
        $this->postJson(self::URL.'/aplicar', [...$datos, 'confirmado' => false])->assertUnprocessable();
        $this->assertSame(12, $folio->refresh()->datos_externos['cantidad_cajas']);
        $this->postJson(self::URL.'/aplicar', $datos)->assertSuccessful();
        $this->postJson(self::URL.'/aplicar', $datos)->assertSuccessful();

        $externos = $folio->refresh()->datos_externos;
        $this->assertSame(9, $externos['cantidad_cajas']);
        $this->assertSame(9, $externos['composicion'][0]['cantidad_cajas']);
        $this->assertSame('001234', $externos['composicion'][0]['csg']);
        $this->assertSame('11222', $externos['composicion'][0]['lote_materia_prima']);
        $this->assertSame('AR01STD12345', $externos['composicion'][0]['proceso_packing']);
        $this->assertSame(12, $otro->refresh()->datos_externos['cantidad_cajas']);
        $this->getJson(self::URL.'/historial')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.numero', 'CAJAS')->assertJsonPath('data.0.operacion_id', $datos['operacion_id'])
            ->assertJsonPath('data.0.motivo', $datos['motivo']);
    }

    public function test_rechaza_un_cambio_local_o_de_lectura_entre_revision_y_confirmacion(): void
    {
        $folio = $this->folio('CAJAS');
        $lectura = $this->leer([['Pallet' => 'CAJAS', 'cantidad' => 9]]);
        $datos = $this->solicitud($lectura);
        $this->travel(1)->minute();
        $folio->update(['marca' => 'OTRA']);
        $this->postJson(self::URL.'/aplicar', $datos)->assertConflict();
        $folio->update(['marca' => 'MARCA']);
        $this->getJson($this->urlCorte($lectura))->assertOk()->assertJsonPath('filas.0.firma', null);
        $lectura = $this->leer([['Pallet' => 'CAJAS', 'cantidad' => 9]]);
        $datos = $this->solicitud($lectura);
        $this->travel(1)->minute();
        $this->leer([['Pallet' => 'CAJAS', 'cantidad' => 9]]);
        $this->postJson(self::URL.'/aplicar', $datos)->assertConflict();
        $this->assertSame(12, $folio->refresh()->datos_externos['cantidad_cajas']);
        $this->assertDatabaseCount('consolidaciones_pt', 0);
    }

    public function test_solo_en_planta_queda_pendiente_de_validacion_fisica_sin_crear_stock(): void
    {
        $lectura = $this->leer();
        $datos = $this->solicitud($lectura, 'PLANTA');
        $this->postJson(self::URL.'/aplicar', $datos)->assertSuccessful();
        $this->assertDatabaseMissing('folios', ['numero_folio' => 'PLANTA']);
        $this->getJson('/api/validacion/pendientes-origen')->assertOk()
            ->assertJsonPath('pendientes.0.validacion_fisica_solicitada', true);
        $this->getJson(self::URL.'/historial')->assertOk()->assertJsonPath('data.0.accion', 'pendiente_validacion');
        $this->getJson($this->urlCorte($lectura))->assertOk()
            ->assertJsonPath('filas.0.estado', 'solo_planta')->assertJsonPath('filas.0.firma', null);
    }

    public function test_un_retiro_requiere_antecedente_del_mismo_cliente_y_no_inventa_un_despacho(): void
    {
        $folio = $this->folio('LOCAL');
        $ajeno = $this->folio('AJENO');
        $this->leer([['Pallet' => 'LOCAL', 'cantidad' => 12], ['Pallet' => 'AJENO', 'cantidad' => 12, 'cod_empresa' => 'OTR']]);
        $this->travel(1)->minute();
        $lectura = $this->leer();
        $datos = $this->solicitud($lectura, 'LOCAL');
        $this->postJson(self::URL.'/aplicar', $datos)->assertConflict();
        $datos['salida_verificada'] = true;
        $this->postJson(self::URL.'/aplicar', [...$datos, 'bodega' => 'OTRA', 'operacion_id' => (string) Str::uuid()])->assertConflict();
        $this->postJson(self::URL.'/aplicar', [...$datos, 'operacion_id' => (string) Str::uuid()])->assertOk();
        $this->assertFalse($folio->refresh()->activo);
        $this->assertSame('retirado_definitivo', $folio->estado_operacional->value);
        $this->assertSame(12, $folio->datos_externos['cantidad_cajas']);
        $this->assertTrue($ajeno->refresh()->activo);
        $this->assertDatabaseHas('consolidaciones_pt', ['numero' => 'LOCAL', 'antes' => 12, 'despues' => 0, 'accion' => 'retirar']);
    }

    public function test_bloquea_composicion_ambigua_y_revierte_todo_el_grupo_si_cambia_un_folio(): void
    {
        $uno = $this->folio('UNO');
        $dos = $this->folio('DOS');
        $this->folio('TRES');
        $lectura = $this->leer([['Pallet' => 'UNO', 'cantidad' => 9], ['Pallet' => 'DOS', 'cantidad' => 10],
            ['Pallet' => 'TRES', 'cantidad' => 11, 'codigo_csg_predio' => 'OTRO']]);
        $datos = $this->solicitud($lectura, 'UNO');
        $datos['seleccion'][] = $this->solicitud($lectura, 'DOS')['seleccion'][0];
        $filas = $this->getJson($this->urlCorte($lectura))->assertOk()->collect('filas')->keyBy('numero');
        $this->assertNull($filas['TRES']['firma']);
        $dos->update(['estado_operacional' => 'bloqueado']);
        $this->postJson(self::URL.'/aplicar', $datos)->assertConflict();
        $this->assertSame(12, $uno->refresh()->datos_externos['cantidad_cajas']);
        $this->assertDatabaseCount('consolidaciones_pt', 0);
    }

    public function test_no_suma_cajas_ajenas_y_muestra_el_ultimo_pallet_ausente_para_revision(): void
    {
        $this->folio('NUMERO-COMPARTIDO', ['exportadora' => 'OTRO']);
        $this->folio('ULTIMO');
        $lectura = $this->leer([['Pallet' => 'NUMERO-COMPARTIDO', 'cantidad' => 12], ['Pallet' => 'ULTIMO', 'cantidad' => 12]]);
        $filas = $this->actingAs($this->admin, 'sanctum')->getJson($this->urlCorte($lectura))
            ->assertOk()->collect('filas')->keyBy('numero');
        $this->assertFalse($filas['NUMERO-COMPARTIDO']['en_folios']);
        $this->assertNull($filas['NUMERO-COMPARTIDO']['local']);
        $this->assertNull($filas['NUMERO-COMPARTIDO']['firma']);
        $this->travel(1)->minute();
        $lectura = $this->leer([['Pallet' => 'DE-OTRO', 'cod_empresa' => 'OTRO', 'cantidad' => 1]]);
        $this->getJson(self::URL.'/alcances')->assertOk()->assertJsonFragment(self::AMBITO);
        $this->getJson($this->urlCorte($lectura))->assertOk()->assertJsonCount(1, 'filas')
            ->assertJsonPath('filas.0.numero', 'ULTIMO')->assertJsonPath('filas.0.firma', null);
    }

    private function solicitud(LecturaStockOrigen $lectura, string $numero = 'CAJAS'): array
    {
        $fila = $this->actingAs($this->admin, 'sanctum')->getJson($this->urlCorte($lectura))
            ->assertOk()->collect('filas')->firstWhere('numero', $numero);
        $this->assertNotEmpty($fila['firma'], json_encode($fila, JSON_UNESCAPED_UNICODE));

        return [
            ...self::AMBITO, 'lectura_id' => $lectura->id, 'operacion_id' => (string) Str::uuid(),
            'motivo' => 'Conteo físico verificado con planta', 'confirmado' => true,
            'seleccion' => [['numero' => $numero, 'firma' => $fila['firma']]],
        ];
    }

    private function urlCorte(LecturaStockOrigen $lectura): string
    {
        return self::URL.'?'.http_build_query([...self::AMBITO, 'lectura_id' => $lectura->id]);
    }

    private function leer(array $filas = [['Pallet' => 'PLANTA', 'cantidad' => 15]]): LecturaStockOrigen
    {
        $this->mock(ConectorMySqlLectura::class)->shouldReceive('consultar')->once()->andReturn(
            array_map(fn ($fila) => [
                'cod_empresa' => 'EMP', 'cod_estado_stock_paletizado' => 'PC', 'codigo_csg_predio' => '001234',
                'cod_temporada' => '00', 'cod_bodega' => 'AR01', 'lote_recepcion' => '11222', 'Proceso' => 'AR01STD12345',
                'descripcion_especie' => 'CEREZA', 'variedad' => 'SANTINA', 'marca' => 'MARCA', 'cod_calibre' => 'JD',
                'descripcion_articulo' => 'CAJA 5 KG', 'cod_articulo' => 'CJ5', 'cod_categoria' => 'C1', ...$fila,
            ], $filas),
        );
        $lectura = app(ServicioLecturaStockOrigen::class)->leer($this->admin);
        $this->assertSame($filas === [] ? 'fallida' : 'correcta', $lectura?->estado, $lectura?->mensaje ?? '');

        return $lectura;
    }

    private function folio(string $numero, array $atributos = []): Folio
    {
        return Folio::create([
            'numero_folio' => $numero, 'tipo_bulto' => 'pallet', 'estado_operacional' => 'pendiente_prefrio',
            'condicion_termica' => 'pendiente_prefrio', 'habilitacion_almacenamiento' => 'no_habilitado',
            'fecha_ingreso' => now(), 'activo' => true, 'origen_sistema' => 'validacion',
            'exportadora' => 'EMP', 'estado_integracion' => 'no_vinculado', 'marca' => 'MARCA', 'variedad' => 'SANTINA', 'calibre' => 'JD',
            'datos_externos' => [
                'cantidad_cajas' => 12, 'especie' => 'CEREZA', 'envase' => 'CAJA 5 KG', 'envase_codigo' => 'CJ5', 'categoria' => 'C1',
                'csg' => '001234', 'composicion' => [[
                    'csg' => '001234', 'cantidad_cajas' => 12, 'lote_materia_prima' => '11222', 'proceso_packing' => 'AR01STD12345',
                    'calibre' => 'JD', 'variedad' => 'SANTINA', 'marca' => 'MARCA',
                ]],
            ],
            ...$atributos,
        ]);
    }
}

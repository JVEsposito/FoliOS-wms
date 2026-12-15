<?php

namespace Tests\Feature\Api;

use App\Enums\RolUsuario;
use App\Models\ClienteValidacion;
use App\Models\EnvaseValidacion;
use App\Models\EspecieValidacion;
use App\Models\Folio;
use App\Models\PlantillaEtiquetaCaja;
use App\Models\Temporada;
use App\Models\User;
use App\Services\EtiquetasCaja\ServicioCamposEtiquetaCaja;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class EtiquetasCajaApiTest extends TestCase
{
    use RefreshDatabase;

    private Temporada $temporada;

    private User $usuario;

    private Folio $folio;

    private PlantillaEtiquetaCaja $plantilla;

    protected function setUp(): void
    {
        parent::setUp();
        $this->temporada = $this->crearTemporadaActivaPrueba(['codigo' => 'CAJA-TEST', 'nombre' => 'Pruebas caja']);
        $this->usuario = User::factory()->create(['rol' => RolUsuario::Administrador]);
        $this->plantilla = PlantillaEtiquetaCaja::query()->where('codigo', 'CAJA-EXPORTACION')->firstOrFail();
        $this->plantilla->update(['valores' => [...$this->plantilla->valores, 'csp' => '3176555', 'comuna_planta' => 'Rengo',
            'provincia_planta' => 'Cachapoal', 'cse' => '118414', 'exportador' => 'Frutos La Aguada S.A', 'marca' => 'PLANTILLA']]);
        $cliente = ClienteValidacion::create(['temporada_id' => $this->temporada->id, 'nombre' => 'LA AGUADA', 'activo' => true]);
        $especie = EspecieValidacion::create(['temporada_id' => $this->temporada->id, 'nombre' => 'Cereza', 'activo' => true]);
        $envase = EnvaseValidacion::create(['especie_validacion_id' => $especie->id, 'cliente_validacion_id' => $cliente->id,
            'nombre' => 'Caja 5 kg', 'codigo_externo' => 'GFLKV501LM', 'kilos_netos_por_caja' => 5, 'activo' => true]);
        $linea = ['especie' => 'Cereza', 'variedad' => 'Lapins', 'categoria' => 'Cat1', 'envase' => 'Caja 5 kg',
            'envase_validacion_id' => $envase->id, 'marca' => 'La Aguada', 'cliente' => 'LA AGUADA'];
        $this->folio = Folio::create([
            'temporada_id' => $this->temporada->id, 'numero_folio' => '700006795', 'tipo_bulto' => 'pallet',
            'estado_operacional' => 'pendiente_prefrio', 'activo' => true, 'fecha_ingreso' => now(),
            'variedad' => 'Lapins', 'calibre' => 'XLD', 'exportadora' => 'LA AGUADA', 'marca' => 'La Aguada',
            'datos_externos' => ['especie' => 'Cereza', 'envase' => 'Caja 5 kg', 'cantidad_cajas' => 100, 'categoria' => 'Cat1',
                'composicion' => [
                    [...$linea, 'csg' => '116078', 'predio' => 'San Manuel', 'calibre' => 'XLD', 'cantidad_cajas' => 60,
                        'fecha_embalaje' => '2026-12-10', 'lote_materia_prima' => '10190', 'proceso_packing' => 'AR0110123'],
                    [...$linea, 'csg' => '105411', 'predio' => 'El Sol', 'calibre' => 'XL', 'cantidad_cajas' => 40,
                        'fecha_embalaje' => '2026-12-09', 'lote_materia_prima' => 'NO-EXISTE'],
                ]],
        ]);
        Schema::withoutForeignKeyConstraints(function (): void {
            $lote = (string) Str::uuid();
            DB::table('lotes_materia_prima')->insert($this->filaLote($lote, '10190', '4052852763714', $this->temporada->id));
            // El mismo número en otra temporada no debe aportar su GGN.
            DB::table('lotes_materia_prima')->insert($this->filaLote((string) Str::uuid(), 'NO-EXISTE', '9999999999999', (string) Str::uuid()));
            DB::table('lotes_version_orden_mp')->insert($this->filaOrden($lote, '116078', 'Graneros', 'Cachapoal', now()->subDay()));
            DB::table('lotes_version_orden_mp')->insert($this->filaOrden($lote, '116078', 'Codegua', 'Cachapoal', now()));
        });
    }

    public function test_borrador_precarga_una_linea_por_composicion_con_ggn_ubicacion_y_envase(): void
    {
        $borrador = app(ServicioCamposEtiquetaCaja::class)->borrador($this->folio, $this->plantilla);

        $this->assertSame('700006795', $borrador['folio']['numero_folio']);
        $this->assertNotSame('', $borrador['version']);
        $this->assertCount(2, $borrador['lineas']);
        [$primera, $segunda] = $borrador['lineas'];
        $this->assertSame(0, $primera['indice']);
        $this->assertSame(60, $primera['cantidad']);
        $this->assertSame([
            'especie' => 'CHERRIES/CEREZAS', 'variedad' => 'LAPINS', 'categoria' => 'CAT1', 'calibre' => 'XLD',
            'lote' => '10190', 'fecha_embalaje' => '10/12/26', 'hora' => '', 'prc' => 'AR0110123', 'codigo_linea' => '',
            'marca' => 'LA AGUADA', 'csp' => '3176555', 'comuna_planta' => 'RENGO', 'provincia_planta' => 'CACHAPOAL',
            'region_planta' => '6', 'predio' => 'SAN MANUEL', 'csg' => '116078', 'comuna_productor' => 'CODEGUA',
            'provincia_productor' => 'CACHAPOAL', 'region_productor' => '6', 'ggn' => '4052852763714',
            'embalaje' => 'GFLKV501LM', 'peso_neto' => '5 KG', 'cse' => '118414', 'exportador' => 'FRUTOS LA AGUADA S.A',
            'origen' => 'PRODUCE OF CHILE / PRODUCTO DE CHILE', 'codigo' => '700006795',
        ], $primera['campos']);
        $this->assertSame('XL', $segunda['campos']['calibre']);
        $this->assertSame(40, $segunda['cantidad']);
    }

    public function test_borrador_con_lote_desconocido_deja_ggn_y_ubicacion_vacios(): void
    {
        $segunda = app(ServicioCamposEtiquetaCaja::class)->borrador($this->folio, $this->plantilla)['lineas'][1];

        $this->assertSame('NO-EXISTE', $segunda['campos']['lote']);
        $this->assertSame('', $segunda['campos']['ggn']);
        $this->assertSame('', $segunda['campos']['comuna_productor']);
        $this->assertSame('', $segunda['campos']['region_productor']);
        $this->assertSame('', $segunda['campos']['prc']);
    }

    public function test_borrador_sin_composicion_usa_los_datos_sueltos_del_folio(): void
    {
        $this->folio->update(['datos_externos' => ['especie' => 'Cereza', 'cantidad_cajas' => 77, 'csg' => '116078',
            'predio' => 'San Manuel', 'fecha_embalaje' => '2026-12-11', 'categoria' => 'Cat1']]);

        $lineas = app(ServicioCamposEtiquetaCaja::class)->borrador($this->folio->refresh(), $this->plantilla)['lineas'];

        $this->assertCount(1, $lineas);
        $this->assertSame(77, $lineas[0]['cantidad']);
        $this->assertSame('116078', $lineas[0]['campos']['csg']);
        $this->assertSame('XLD', $lineas[0]['campos']['calibre']);
        $this->assertSame('11/12/26', $lineas[0]['campos']['fecha_embalaje']);
        $this->assertSame('CODEGUA', $lineas[0]['campos']['comuna_productor']);
    }

    public function test_plantilla_manda_en_campos_fijos_y_folio_en_los_demas(): void
    {
        $this->plantilla->update(['valores' => [...$this->plantilla->valores, 'especie' => '', 'hora' => '08:00', 'calibre' => 'NO']]);

        $campos = app(ServicioCamposEtiquetaCaja::class)->borrador($this->folio, $this->plantilla->refresh())['lineas'][0]['campos'];

        $this->assertSame('CEREZA', $campos['especie']);
        $this->assertSame('08:00', $campos['hora']);
        $this->assertSame('XLD', $campos['calibre']);
        $this->assertSame('LA AGUADA', $campos['marca']);
    }

    public function test_migracion_crea_plantilla_base_caja_exportacion(): void
    {
        $plantilla = PlantillaEtiquetaCaja::query()->sole();

        $this->assertSame('CAJA-EXPORTACION', $plantilla->codigo);
        $this->assertSame('caja_exportacion', $plantilla->diseno);
        $this->assertSame('PRODUCE OF CHILE / PRODUCTO DE CHILE', $plantilla->valores['origen']);
        $this->assertSame('CHERRIES/CEREZAS', $plantilla->valores['especie']);
    }

    private function filaLote(string $id, string $numero, string $ggn, string $temporadaId): array
    {
        return [
            'id' => $id, 'operacion_id' => (string) Str::uuid(), 'payload_hash' => str_repeat('a', 64),
            'segmento_validacion_mp_id' => (string) Str::uuid(), 'recepcion_romana_id' => (string) Str::uuid(),
            'temporada_id' => $temporadaId, 'cliente_id' => (string) Str::uuid(), 'numero_lote' => $numero,
            'estado' => 'asignado_camara', 'csg_validacion_id' => (string) Str::uuid(), 'csg_snapshot' => '116078',
            'sdp' => '1', 'fecha_cosecha' => '2026-12-09', 'predio' => 'San Manuel', 'ggn' => $ggn,
            'especie_validacion_id' => (string) Str::uuid(), 'especie_snapshot' => 'Cereza',
            'variedad_validacion_id' => (string) Str::uuid(), 'variedad_snapshot' => 'Lapins', 'tipo_producto' => 'fruta',
            'envase_primario' => 'bins', 'cantidad_envases_primarios' => 10,
            'creado_por_user_id' => $this->usuario->id, 'actualizado_por_user_id' => $this->usuario->id,
            'created_at' => now(), 'updated_at' => now(),
        ];
    }

    private function filaOrden(string $lote, string $csg, string $comuna, string $provincia, $fecha): array
    {
        return [
            'id' => (string) Str::uuid(), 'version_orden_proceso_mp_id' => (string) Str::uuid(), 'lote_materia_prima_id' => $lote,
            'secuencia' => 1, 'bins_programados' => 10, 'kilos_programados' => 4000, 'inicio_estimado' => now(),
            'termino_estimado' => now(), 'cliente_id' => (string) Str::uuid(), 'cliente_snapshot' => 'LA AGUADA',
            'numero_lote_snapshot' => '10190', 'especie_snapshot' => 'Cereza', 'variedad_snapshot' => 'Lapins',
            'fecha_cosecha_snapshot' => '2026-12-09', 'csg_snapshot' => $csg, 'comuna' => $comuna, 'provincia' => $provincia,
            'created_at' => $fecha, 'updated_at' => $fecha,
        ];
    }
}

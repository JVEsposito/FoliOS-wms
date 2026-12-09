<?php

namespace Tests\Feature\Api;

use App\Enums\RolUsuario;
use App\Models\CalibreValidacion;
use App\Models\Cliente;
use App\Models\CsgValidacion;
use App\Models\EspecieValidacion;
use App\Models\GuiaRecepcionRomana;
use App\Models\LoteMateriaPrima;
use App\Models\ProductorCsg;
use App\Models\RecepcionRomana;
use App\Models\SegmentoValidacionMp;
use App\Models\Temporada;
use App\Models\User;
use App\Models\ValidacionMp;
use App\Models\VariedadValidacion;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class InformeRecepcionesCsgTest extends TestCase
{
    use RefreshDatabase;

    private User $supervisor;

    private Temporada $temporada;

    private Cliente $cliente;

    private VariedadValidacion $variedad;

    private CalibreValidacion $calibre;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.operational_timezone' => 'America/Santiago']);
        $this->supervisor = User::factory()->create(['rol' => RolUsuario::SupervisorFrio]);
        $this->temporada = Temporada::where('activa', true)->firstOrFail();
        $this->cliente = Cliente::create(['codigo' => 'FA-CSG', 'nombre' => 'Cliente del informe', 'activo' => true]);
        $especie = EspecieValidacion::firstOrCreate(['temporada_id' => $this->temporada->id, 'nombre' => 'Cereza'], ['activo' => true]);
        $this->variedad = VariedadValidacion::firstOrCreate(['especie_validacion_id' => $especie->id, 'nombre' => 'Santina'], ['activo' => true]);
        $this->calibre = CalibreValidacion::firstOrCreate(['especie_validacion_id' => $especie->id, 'nombre' => '28 mm'], ['activo' => true]);
    }

    public function test_un_dia_o_rango_cuadra_romana_y_atribuye_cada_lote_a_su_guia_y_csg(): void
    {
        $camion = $this->recepcion('REC-CSG-1', '2026-11-19 02:30:00', 1500.5);
        $primeraGuia = $this->guia($camion, 1, '1511');
        $segundaGuia = $this->guia($camion, 2, '1512');
        $productor = ProductorCsg::create([
            'codigo' => '001234', 'razon_social' => 'Productor Uno', 'predio' => 'Predio Uno', 'estado_sag' => 'vigente',
            'fuente_url' => 'https://ejemplo.invalid/csg', 'primera_verificacion_at' => now(), 'ultima_verificacion_at' => now(),
            'ultima_consulta_user_id' => $this->supervisor->id, 'respuesta_hash' => hash('sha256', '001234'),
        ]);
        $primero = CsgValidacion::create([
            'temporada_id' => $this->temporada->id, 'codigo' => '001234', 'predio' => 'Predio Uno',
            'productor_csg_id' => $productor->id, 'activo' => true,
        ]);
        $segundo = CsgValidacion::create([
            'temporada_id' => $this->temporada->id, 'codigo' => '86900', 'predio' => 'Predio Dos', 'activo' => true,
        ]);
        $this->lote($camion, $primeraGuia, $primero, 1, 900.125);
        $this->lote($camion, $segundaGuia, $segundo, 2, 500.25);
        $this->lote($camion, $primeraGuia, $primero, 3, 75.6, 'borrador');
        $this->lote($camion, $primeraGuia, $primero, 4, 24.4, 'anulado');

        $medianoche = $this->recepcion('REC-CSG-2', '2026-11-19 03:00:00', 800);
        $this->lote($medianoche, null, $primero, 5, 800.002);
        $this->recepcion('REC-ELIMINADA', '2026-11-18 18:00:00', 300, ['eliminada_at' => now()]);
        $this->recepcion('REC-PENDIENTE', '2026-11-18 19:00:00', 500, ['estado' => 'en_bascula_salida']);
        $this->recepcion('REC-SOLO-ENVASES', '2026-11-18 20:00:00', 250, ['tipo_recepcion' => 'solo_envases']);
        $otro = Cliente::create(['codigo' => 'OT-CSG', 'nombre' => 'Otra exportadora', 'activo' => true]);
        $this->recepcion('REC-OTRO-CLIENTE', '2026-11-18 22:00:00', 4200, [
            'cliente_id' => $otro->id, 'cliente_codigo_snapshot' => $otro->codigo, 'cliente_nombre_snapshot' => $otro->nombre,
        ]);

        $ruta = "/api/materia-prima/recepciones-csg/{$this->cliente->id}";
        $this->actingAs($this->supervisor, 'sanctum')->getJson($ruta.'?desde=2026-11-18')
            ->assertOk()
            ->assertJsonPath('data.periodo.hasta', '2026-11-18')
            ->assertJsonPath('data.totales.recepciones', 1)
            ->assertJsonPath('data.totales.kilos_netos', 1500.5)
            ->assertJsonPath('data.totales.kilos_con_csg', 1400.375)
            ->assertJsonPath('data.totales.kilos_pendientes', 100.125)
            ->assertJsonPath('data.resumen.0.csg', '001234')
            ->assertJsonPath('data.resumen.0.productor', 'Productor Uno')
            ->assertJsonPath('data.grafico.1.kilos', 500.25)
            ->assertJsonCount(3, 'data.detalle')
            ->assertJsonPath('data.detalle.0.fecha', '2026-11-18 23:30')
            ->assertJsonPath('data.detalle.0.guia', '1511')
            ->assertJsonPath('data.detalle.1.guia', '1512')
            ->assertJsonPath('data.detalle.2.rotulo_csg', 'Pendiente de CSG');

        $this->getJson($ruta.'?desde=2026-11-18&hasta=2026-11-19')->assertOk()
            ->assertJsonPath('data.totales.recepciones', 2)
            ->assertJsonPath('data.totales.kilos_netos', 2300.5)
            ->assertJsonPath('data.totales.kilos_excedentes', 0.002)
            ->assertJsonPath('data.resumen.0.lotes', 2)
            ->assertJsonPath('data.detalle.3.guia', $medianoche->numero_guia_despacho)
            ->assertJsonPath('data.detalle.4.kilos', -0.002);

        $pdf = $this->get($ruta.'/pdf?desde=2026-11-18')->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertDownload('recepcion-csg-fa-csg-2026-11-18.pdf')->getContent();
        $this->assertStringStartsWith('%PDF-1.4', $pdf);
        $this->assertStringContainsString('(001234)', $pdf);
        $this->assertStringContainsString('(1512)', $pdf);
        $this->assertStringNotContainsString('REC-OTRO-CLIENTE', $pdf);
    }

    public function test_la_consulta_requiere_permiso_de_materia_prima_y_valida_el_periodo(): void
    {
        $ruta = "/api/materia-prima/recepciones-csg/{$this->cliente->id}";
        $this->actingAs(User::factory()->create(['rol' => RolUsuario::CamareroMateriales]), 'sanctum')
            ->getJson($ruta.'?desde=2026-11-18')->assertForbidden();

        $this->actingAs($this->supervisor, 'sanctum')->getJson($ruta.'?desde=2026-11-19&hasta=2026-11-18')
            ->assertUnprocessable()->assertJsonValidationErrors('hasta');
        $this->getJson('/api/materia-prima/recepciones-csg/opciones')->assertOk()->assertJsonPath('data.clientes', []);
    }

    public function test_global_de_cinco_clientes_y_18_recepciones_cuadra_con_el_grafico_gerencial(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-08T22:00:00Z'));
        config(['oficina.planta' => 'Agro Rosario']);
        // Los rótulos enteros suman 198.941; los kilos reales suman 198.942. El PDF conserva el neto.
        $clientes = [
            ['DISFRUTA', 51918.2, 4], ['Valle Frío', 20075.1, 2], ['FALCO FRUIT', 37154.1, 3],
            ['8 Fuegos', 56483.3, 5], ['CYD', 33311.3, 4],
        ];
        foreach ($clientes as $indice => [$nombre, $kilos, $cantidad]) {
            $cliente = Cliente::create(['codigo' => 'GD-'.$indice, 'nombre' => $nombre, 'activo' => true]);
            for ($i = 0; $i < $cantidad; $i++) {
                $this->recepcion("REC-GLOBAL-{$indice}-{$i}", '2026-12-08 12:00:00',
                    $i === 0 ? $kilos - 1000 * ($cantidad - 1) : 1000, [
                        'cliente_id' => $cliente->id, 'cliente_codigo_snapshot' => $cliente->codigo,
                        'cliente_nombre_snapshot' => $nombre,
                        // El destare de un camión al día siguiente no debe cambiar su día de ingreso.
                        'salida_at' => '2026-12-09 05:00:00',
                    ]);
            }
        }
        $this->recepcion('REC-NO-ELIMINADA', '2026-12-08 12:00:00', 100, ['eliminada_at' => now()]);
        $this->recepcion('REC-NO-ABIERTA', '2026-12-08 12:00:00', 200, ['estado' => 'en_bascula_salida']);
        $this->recepcion('REC-NO-ANULADA', '2026-12-08 12:00:00', 300, ['estado' => 'anulada']);
        $this->recepcion('REC-NO-ENVASES', '2026-12-08 12:00:00', 400, ['tipo_recepcion' => 'solo_envases']);
        $this->recepcion('REC-NO-ANTERIOR', '2026-12-08 02:59:59', 500);
        $this->recepcion('REC-NO-SIGUIENTE', '2026-12-09 03:00:00', 600);
        $otraTemporada = Temporada::create(['codigo' => 'GLOBAL-OTRA', 'nombre' => 'Otra', 'activa' => false]);
        $this->recepcion('REC-NO-TEMPORADA', '2026-12-08 12:00:00', 700, ['temporada_id' => $otraTemporada->id]);

        $this->actingAs($this->supervisor, 'sanctum');
        $informe = $this->getJson('/api/materia-prima/recepciones-csg/global?desde=2026-12-08')
            ->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('data.alcance', 'global')->assertJsonPath('data.planta', 'Agro Rosario')
            ->assertJsonPath('data.totales.recepciones', 18)->assertJsonPath('data.totales.clientes', 5)
            ->assertJsonPath('data.totales.kilos_netos', 198942)
            ->assertJsonCount(18, 'data.detalle')->assertJsonCount(5, 'data.resumen')->json('data');
        $this->assertEqualsWithDelta(198942, array_sum(array_column($informe['resumen'], 'kilos')), 0.000001);
        $this->assertEqualsWithDelta(198942, array_sum(array_column($informe['detalle'], 'kilos')), 0.000001);
        $this->assertSame(18, array_sum(array_column($informe['resumen'], 'recepciones')));
        $this->assertSame('8 Fuegos', $informe['resumen'][0]['cliente']);

        $pdf = $this->get('/api/materia-prima/recepciones-csg/global/pdf?desde=2026-12-08')->assertOk()
            ->assertDownload('recepciones-global-2026-12-08.pdf')->assertHeader('Content-Type', 'application/pdf')->getContent();
        foreach (['%PDF-1.4', '198.942,000', 'RESUMEN POR CLIENTE', 'DETALLE DE RECEPCIONES', 'Agro Rosario', 'REC-GLOBAL-4-3'] as $texto) {
            $this->assertStringContainsString($texto, $pdf);
        }
        $this->assertStringNotContainsString('REC-NO-', $pdf);
        $this->assertGreaterThan(strpos($pdf, 'RESUMEN POR CLIENTE'), strpos($pdf, 'DETALLE DE RECEPCIONES'));

        $gerencia = User::factory()->create(['rol' => RolUsuario::Consulta]);
        $grafico = collect($this->actingAs($gerencia, 'sanctum')->getJson('/api/gerencia/resumen')
            ->assertOk()->json('data.romana.tendencia_diaria'))->firstWhere('fecha', '2026-12-08');
        $this->assertEquals($informe['totales']['kilos_netos'], $grafico['peso_neto']);
        $this->assertSame($informe['totales']['recepciones'], $grafico['recepciones']);
        foreach ($informe['resumen'] as $cliente) {
            $this->assertEquals($cliente['kilos'], $grafico['por_cliente'][$cliente['cliente_id']]);
        }
    }

    public function test_global_respeta_jornada_de_07_a_07_y_el_ingreso_aunque_el_cierre_sea_otro_dia(): void
    {
        DB::table('calendarios_operativos')->insert([
            'vigente_desde' => '2026-12-01', 'version' => 1, 'inicio_jornada' => '07:00',
            'inicio_turno_b' => '19:00', 'creado_por_user_id' => $this->supervisor->id, 'created_at' => now(),
        ]);
        $this->travelTo(CarbonImmutable::parse('2026-12-09T06:30:00-03:00'));
        $this->recepcion('REC-LIMITE-ANTES', '2026-12-08 09:59:59', 900);
        $this->recepcion('REC-LIMITE-INICIO', '2026-12-08 10:00:00', 100.125);
        $this->recepcion('REC-LIMITE-NOCHE', '2026-12-09 05:00:00', 200.125, ['salida_at' => '2026-12-09 11:00:00']);
        $this->recepcion('REC-LIMITE-FIN', '2026-12-09 10:00:00', 800);

        $this->actingAs($this->supervisor, 'sanctum')->getJson('/api/materia-prima/recepciones-csg/opciones')
            ->assertOk()->assertJsonPath('data.hoy_global', '2026-12-08')->assertJsonPath('data.hoy', '2026-12-09');
        $informe = $this->getJson('/api/materia-prima/recepciones-csg/global?desde=2026-12-08')->assertOk()
            ->assertJsonPath('data.periodo.inicio_at', '2026-12-08T10:00:00+00:00')
            ->assertJsonPath('data.periodo.fin_exclusivo_at', '2026-12-09T10:00:00+00:00')
            ->assertJsonPath('data.totales.kilos_netos', 300.25)->assertJsonPath('data.totales.recepciones', 2)
            ->assertJsonPath('data.detalle.1.fecha', '2026-12-09 02:00')->json('data');
        $this->actingAs(User::factory()->create(['rol' => RolUsuario::Consulta]), 'sanctum');
        $dia = collect($this->getJson('/api/gerencia/resumen')->assertOk()->json('data.romana.tendencia_diaria'))
            ->firstWhere('fecha', '2026-12-08');
        $this->assertEquals($informe['totales']['kilos_netos'], $dia['peso_neto']);
        $this->assertSame($informe['totales']['recepciones'], $dia['recepciones']);
    }

    public function test_global_incluye_todos_los_clientes_aunque_el_grafico_agrupe_otros(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-08T20:00:00Z'));
        for ($i = 1; $i <= 7; $i++) {
            $cliente = Cliente::create(['codigo' => 'OTRO-'.$i, 'nombre' => 'Cliente '.$i, 'activo' => false]);
            $this->recepcion('REC-OTRO-'.$i, '2026-12-08 12:00:00', 100 * $i,
                ['cliente_id' => $cliente->id]);
        }
        $informe = $this->actingAs($this->supervisor, 'sanctum')
            ->getJson('/api/materia-prima/recepciones-csg/global?desde=2026-12-08')->assertOk()
            ->assertJsonCount(7, 'data.resumen')->assertJsonPath('data.totales.kilos_netos', 2800)->json('data');
        $this->actingAs(User::factory()->create(['rol' => RolUsuario::Consulta]), 'sanctum');
        $dia = collect($this->getJson('/api/gerencia/resumen')->assertOk()->json('data.romana.tendencia_diaria'))
            ->firstWhere('fecha', '2026-12-08');
        $this->assertEquals(300, $dia['por_cliente']['otros']);
        $this->assertEquals($informe['totales']['kilos_netos'], array_sum($dia['por_cliente']));
        $this->assertSame($informe['totales']['recepciones'], $dia['recepciones']);
    }

    public function test_global_pagina_el_detalle_sin_duplicar_camiones_con_varias_guias_y_pdf_incluye_todo(): void
    {
        for ($i = 0; $i <= 50; $i++) {
            $recepcion = $this->recepcion(sprintf('RG-%03d', $i), '2026-12-08 12:00:00', 10.001);
            if ($i === 0) {
                $this->guia($recepcion, 1, 'GUIA-UNO');
                $this->guia($recepcion, 2, 'GUIA-DOS');
            }
        }
        $ruta = '/api/materia-prima/recepciones-csg/global';
        $primera = $this->actingAs($this->supervisor, 'sanctum')->getJson($ruta.'?desde=2026-12-08')->assertOk()
            ->assertJsonCount(50, 'data.detalle')->assertJsonPath('data.totales.recepciones', 51)
            ->assertJsonPath('data.totales.kilos_netos', 510.051)->assertJsonPath('data.paginacion.paginas', 2)->json('data');
        $segunda = $this->getJson($ruta.'?desde=2026-12-08&page=2')->assertOk()->assertJsonCount(1, 'data.detalle')->json('data');
        $detalle = [...$primera['detalle'], ...$segunda['detalle']];
        $this->assertCount(51, array_unique(array_column($detalle, 'recepcion')));
        $this->assertSame('GUIA-UNO · GUIA-DOS', collect($detalle)->firstWhere('recepcion', 'RG-000')['guia']);
        $this->assertSame($primera['totales'], $segunda['totales']);
        $pdf = $this->get($ruta.'/pdf?desde=2026-12-08&page=2')->assertOk()->getContent();
        foreach (['RG-000', 'RG-050', 'GUIA-UNO', 'GUIA-DOS', '510,051'] as $texto) {
            $this->assertStringContainsString($texto, $pdf);
        }
    }

    public function test_global_valida_permiso_fechas_y_temporada_y_permite_pdf_sin_recepciones(): void
    {
        $ruta = '/api/materia-prima/recepciones-csg/global';
        foreach ([$ruta, $ruta.'/pdf'] as $endpoint) {
            $this->getJson($endpoint.'?desde=2026-12-08')->assertUnauthorized();
        }
        $this->actingAs(User::factory()->create(['rol' => RolUsuario::CamareroMateriales]), 'sanctum');
        foreach ([$ruta, $ruta.'/pdf'] as $endpoint) {
            $this->getJson($endpoint.'?desde=2026-12-08')->assertForbidden();
        }
        $this->actingAs($this->supervisor, 'sanctum');
        foreach ([$ruta, $ruta.'/pdf'] as $endpoint) {
            $this->getJson($endpoint.'?desde=2026-12-09&hasta=2026-12-08')->assertUnprocessable();
            $this->getJson($endpoint.'?desde=2026-02-30')->assertUnprocessable();
            $this->getJson($endpoint.'?desde=2026-12-08&page=0')->assertUnprocessable();
        }
        $this->getJson($ruta.'?desde=2026-12-08')->assertOk()->assertJsonCount(0, 'data.resumen')
            ->assertJsonPath('data.totales.recepciones', 0)->assertJsonPath('data.totales.kilos_netos', 0);
        $this->get($ruta.'/pdf?desde=2026-12-08&hasta=2026-12-09')->assertOk()
            ->assertDownload('recepciones-global-2026-12-08_2026-12-09.pdf');
        $this->desactivarTemporadasDePrueba();
        $this->getJson($ruta.'?desde=2026-12-08')->assertNotFound();
    }

    private function recepcion(string $numero, string $ingreso, float $neto, array $datos = []): RecepcionRomana
    {
        return RecepcionRomana::create([
            'operacion_id' => (string) Str::uuid(),
            'payload_hash' => hash('sha256', $numero),
            'numero_recepcion' => $numero,
            'temporada_id' => $this->temporada->id,
            'temporada_codigo_snapshot' => $this->temporada->codigo,
            'temporada_nombre_snapshot' => $this->temporada->nombre,
            'cliente_id' => $this->cliente->id,
            'cliente_codigo_snapshot' => $this->cliente->codigo,
            'cliente_nombre_snapshot' => $this->cliente->nombre,
            'tipo_recepcion' => 'fruta_con_envases',
            'tipo_servicio' => 'proceso',
            'cantidad_envases_declarados' => 10,
            'tipo_envase_declarado' => 'bins',
            'numero_guia_despacho' => 'GD-'.$numero,
            'patente_camion' => 'ABCD12',
            'tipo_camion' => 'termo',
            'rut_conductor' => '12345678-5',
            'nombre_conductor' => 'Transportista',
            'peso_bruto' => $neto + 8000,
            'peso_tara' => 8000,
            'peso_neto' => $neto,
            'estado' => 'cerrado',
            'estado_validacion_mp' => 'validada',
            'ingreso_at' => $ingreso,
            'creado_por_user_id' => $this->supervisor->id,
            ...$datos,
        ]);
    }

    private function guia(RecepcionRomana $recepcion, int $secuencia, string $numero): GuiaRecepcionRomana
    {
        return $recepcion->guiasRecepcion()->create([
            'temporada_id' => $recepcion->temporada_id,
            'cliente_id' => $recepcion->cliente_id,
            'secuencia' => $secuencia,
            'numero_guia_despacho' => $numero,
            'envases' => [],
            'vigente' => 1,
        ]);
    }

    private function lote(RecepcionRomana $recepcion, ?GuiaRecepcionRomana $guia, CsgValidacion $csg, int $numero, float $kilos, string $estado = 'entregado_proceso'): void
    {
        $validacion = ValidacionMp::firstOrCreate(['recepcion_romana_id' => $recepcion->id], [
            'temporada_id' => $this->temporada->id, 'operacion_toma_id' => (string) Str::uuid(),
            'estado' => 'validada', 'validador_user_id' => $this->supervisor->id, 'tomada_at' => now(),
        ]);
        $segmento = SegmentoValidacionMp::create([
            'validacion_mp_id' => $validacion->id, 'guia_recepcion_romana_id' => $guia?->id,
            'secuencia' => $numero, 'motivos' => [], 'csg_validacion_id' => $csg->id, 'csg_snapshot' => $csg->codigo,
        ]);

        LoteMateriaPrima::create([
            'operacion_id' => (string) Str::uuid(), 'payload_hash' => hash('sha256', (string) $numero),
            'segmento_validacion_mp_id' => $segmento->id, 'recepcion_romana_id' => $recepcion->id,
            'temporada_id' => $this->temporada->id, 'cliente_id' => $this->cliente->id, 'numero_lote' => 'LOTE-'.$numero,
            'estado' => $estado, 'csg_validacion_id' => $csg->id, 'csg_snapshot' => $csg->codigo,
            'sdp' => '123456', 'ggn' => '1234567890123', 'fecha_cosecha' => '2026-11-17', 'predio' => 'Predio de prueba',
            'especie_validacion_id' => $this->variedad->especie_validacion_id, 'especie_snapshot' => 'Cereza',
            'variedad_validacion_id' => $this->variedad->id, 'variedad_snapshot' => $this->variedad->nombre,
            'calibre_validacion_id' => $this->calibre->id, 'calibre_snapshot' => $this->calibre->nombre,
            'cuartel' => '1', 'tipo_producto' => 'materia_prima', 'envase_primario' => 'bins', 'cantidad_envases_primarios' => 6,
            'kilos_brutos' => $kilos + 240, 'kilos_netos_calculados' => $kilos, 'kilos_netos_confirmados' => $kilos,
            'creado_por_user_id' => $this->supervisor->id, 'actualizado_por_user_id' => $this->supervisor->id,
        ]);
    }
}

<?php

namespace Tests\Feature\Api;

use App\Enums\CondicionTermicaFolio;
use App\Enums\EstadoCarga;
use App\Enums\EstadoOperacionalFolio;
use App\Enums\ModalidadSalidaCarga;
use App\Enums\RolUsuario;
use App\Enums\TipoBulto;
use App\Enums\TipoEventoCarga;
use App\Models\Anden;
use App\Models\Carga;
use App\Models\Dispositivo;
use App\Models\EventoCarga;
use App\Models\Folio;
use App\Models\Temporada;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ConsultaFolioDespachosApiTest extends TestCase
{
    use RefreshDatabase;

    private Temporada $temporada;

    private User $usuario;

    private Folio $folio;

    protected function setUp(): void
    {
        parent::setUp();
        $this->temporada = $this->crearTemporadaActivaPrueba(['codigo' => 'TRACE-2627', 'nombre' => 'Prueba']);
        $this->usuario = User::factory()->create(['rol' => RolUsuario::Administrador, 'name' => 'Administración de prueba']);
        $this->folio = Folio::create([
            'temporada_id' => $this->temporada->id, 'numero_folio' => 'PT-TRACE-1',
            'tipo_bulto' => TipoBulto::Pallet, 'estado_operacional' => EstadoOperacionalFolio::Despachado,
            'activo' => false, 'origen_sistema' => 'repaletizaje',
            'condicion_termica' => CondicionTermicaFolio::PrefrioAprobado,
            'fecha_ingreso' => '2026-11-27 20:00:00', 'datos_externos' => ['cantidad_cajas' => 120],
        ]);
    }

    public function test_muestra_el_despacho_desde_prefrio_sin_movimiento_de_camara_con_responsables_y_documentos(): void
    {
        $carga = $this->carga();
        $operador = User::factory()->create(['rol' => RolUsuario::CamareroFrio, 'name' => 'Operador de prueba']);
        $anden = Anden::create(['codigo' => 'AND-TRACE', 'nombre' => 'Andén de prueba', 'activo' => true,
            'creado_por_user_id' => $this->usuario->id, 'actualizado_por_user_id' => $this->usuario->id]);
        $tablet = Dispositivo::create(['codigo' => 'TABLET-TRACE', 'nombre' => 'Tablet de despacho']);
        $this->evento($carga, TipoEventoCarga::FolioAsignado, [], '2026-12-01 12:00:00', $this->folio);
        $this->evento($carga, TipoEventoCarga::FolioEnviadoAnden, [
            'anden_id' => $anden->id, 'origen_logico' => 'tunel_prefrio', 'sin_movimiento_camara' => true,
        ], '2026-12-01 16:37:00', $this->folio, $operador);
        $this->evento($carga, TipoEventoCarga::FolioCargado, [
            'anden_id' => $anden->id, 'dispositivo_id' => $tablet->id, 'leido_at' => '2026-12-01T16:40:00Z',
        ], '2026-12-01 16:40:10', $this->folio, $operador);
        $this->evento($carga, TipoEventoCarga::FolioDespachado, ['salida_fisica_at' => '2026-12-01T16:49:00Z'],
            '2026-12-01 16:50:39', $this->folio);
        $this->cierre($carga);

        $respuesta = $this->actingAs($this->usuario, 'sanctum')->getJson("/api/consultas/folios/{$this->folio->id}")
            ->assertOk()->assertJsonPath('folio.estado', 'despachado')->assertJsonPath('totales.movimientos', 0);
        $timeline = collect($respuesta->json('timeline'));
        $this->assertSame(['folio_asignado', 'folio_enviado_anden', 'folio_cargado', 'folio_despachado'], $timeline->pluck('accion')->all());
        $this->assertSame('Túnel de Prefrío', $timeline[1]['meta']['Origen']);
        $this->assertSame('AND-TRACE · Andén de prueba', $timeline[1]['meta']['Andén']);
        $this->assertSame($operador->name, $timeline[1]['meta']['Responsable']);
        $this->assertSame('Tablet de despacho', $timeline[2]['meta']['Dispositivo']);
        $despacho = $timeline->firstWhere('tipo', 'despacho');
        $this->assertSame('2026-12-01T16:49:00+00:00', $despacho['fecha']);
        $this->assertSame('2026-12-01T16:50:40+00:00', $despacho['registrado_at']);
        $this->assertSame($this->usuario->name, $despacho['meta']['Responsable']);
        $this->assertSame($carga->codigo, $despacho['meta']['Carga']);
        foreach (['Patente' => 'TEST12', 'Conductor' => 'Conductor de prueba', 'Guía' => 'GUIA-TRACE',
            'Orden de embarque' => 'OE-TRACE', 'Booking' => 'BOOKING-TRACE', 'Contenedor' => 'CONTENEDOR-TRACE',
            'Destino' => 'Destino de prueba', 'Puerto de embarque' => 'Puerto de prueba',
            'SPS' => 'SPS-TRACE', 'DUS' => 'DUS-TRACE', 'Sello SAG' => 'SELLO-TRACE'] as $campo => $valor) {
            $this->assertSame($valor, $despacho['meta'][$campo], $campo);
        }
        $this->assertCount(1, $timeline->where('tipo', 'despacho'));
        $this->assertDatabaseHas('folios', ['id' => $this->folio->id, 'estado_operacional' => 'despachado', 'activo' => false]);
        $this->assertDatabaseCount('eventos_carga', 5);
    }

    public function test_regularizacion_muestra_la_salida_real_el_registro_posterior_y_el_motivo_una_sola_vez(): void
    {
        $motivo = 'El camión ya había salido cuando se consolidó la réplica.';
        $carga = $this->carga(['cierre_administrativo' => true, 'motivo_cierre_administrativo' => $motivo,
            'cierre_registrado_at' => '2026-12-03 10:00:00']);
        $this->evento($carga, TipoEventoCarga::FolioAsignado, [], '2026-12-03 09:59:59', $this->folio);
        $this->evento($carga, TipoEventoCarga::FolioDespachado, [
            'administrativo' => true, 'salida_fisica_at' => '2026-12-01T13:49:00-03:00',
        ], '2026-12-03 10:00:00', $this->folio);
        $this->evento($carga, TipoEventoCarga::DespachoAtrasado, ['administrativo' => true, 'motivo' => $motivo], '2026-12-03 10:00:00');
        $this->cierre($carga, ['administrativo' => true, 'motivo' => $motivo, 'registrada_at' => '2026-12-03T10:00:00Z']);

        $respuesta = $this->actingAs($this->usuario, 'sanctum')->getJson("/api/consultas/folios/{$this->folio->id}")->assertOk();
        $timeline = collect($respuesta->json('timeline'));
        $despacho = $timeline->firstWhere('tipo', 'despacho');
        $this->assertCount(1, $timeline->where('tipo', 'despacho'));
        $this->assertSame('2026-12-01T16:49:00+00:00', $despacho['fecha']);
        $this->assertSame('2026-12-03T10:00:00+00:00', $despacho['registrado_at']);
        $this->assertSame('Regularización administrativa', $despacho['meta']['Tipo de cierre']);
        $this->assertSame($motivo, $despacho['meta']['Motivo']);
        $this->assertSame('despacho', $timeline->first()['tipo']);
    }

    public function test_salida_directa_muestra_el_origen_y_la_hora_real_sin_inventar_un_evento_de_carguio(): void
    {
        $carga = $this->carga(['modalidad_salida' => ModalidadSalidaCarga::DirectaPrefrio]);
        $salida = '2026-12-01T16:49:00Z';
        $this->evento($carga, TipoEventoCarga::FolioAsignado, ['salida_ocurrida_at' => $salida], '2026-12-01 16:50:39', $this->folio);
        $this->evento($carga, TipoEventoCarga::FolioEnviadoAnden, ['salida_ocurrida_at' => $salida, 'sin_movimiento_camara' => true], '2026-12-01 16:50:39', $this->folio);
        $this->evento($carga, TipoEventoCarga::FolioDespachado, ['salida_fisica_at' => $salida], '2026-12-01 16:50:39', $this->folio);
        $this->cierre($carga);

        $respuesta = $this->actingAs($this->usuario, 'sanctum')->getJson("/api/consultas/folios/{$this->folio->id}")
            ->assertOk()->assertJsonPath('totales.movimientos', 0);
        $timeline = collect($respuesta->json('timeline'));
        $this->assertCount(3, $timeline);
        $this->assertSame(['2026-12-01T16:49:00+00:00'], $timeline->pluck('fecha')->unique()->values()->all());
        $this->assertSame(['Túnel de Prefrío'], $timeline->pluck('meta.Origen')->unique()->values()->all());
        $this->assertCount(0, $timeline->where('accion', 'folio_cargado'));
    }

    public function test_no_atribuye_el_despacho_de_otro_folio_ni_de_una_carga_que_lo_retiro(): void
    {
        $carga = $this->carga();
        $otro = $this->folio->replicate();
        $otro->numero_folio = 'PT-TRACE-OTRO';
        $otro->save();
        $this->evento($carga, TipoEventoCarga::FolioAsignado, [], '2026-12-01 12:00:00', $this->folio);
        $this->evento($carga, TipoEventoCarga::FolioDesasignado, ['motivo' => 'Cambio de programación'], '2026-12-01 12:10:00', $this->folio);
        $this->evento($carga, TipoEventoCarga::FolioDespachado, ['salida_fisica_at' => '2026-12-01T16:49:00Z'], '2026-12-01 16:50:00', $otro);
        $this->cierre($carga);

        $respuesta = $this->actingAs($this->usuario, 'sanctum')->getJson("/api/consultas/folios/{$this->folio->id}")->assertOk();
        $timeline = collect($respuesta->json('timeline'));
        $this->assertSame(['folio_asignado', 'folio_desasignado'], $timeline->pluck('accion')->all());
        $this->assertSame('Cambio de programación', $timeline->last()['meta']['Motivo']);
        $this->assertCount(0, $timeline->where('tipo', 'despacho'));
        $respuesta->assertDontSee('GUIA-TRACE');
    }

    public function test_conserva_los_cierres_historicos_de_cada_carga_con_su_propio_respaldo(): void
    {
        $anterior = $this->carga(['estado' => EstadoCarga::Retornada]);
        $actual = $this->carga(['cerrada_at' => '2026-12-02 16:00:00']);
        $this->evento($anterior, TipoEventoCarga::FolioDespachado, [], '2026-12-01 16:50:00', $this->folio);
        $this->cierre($anterior, ['datos_embarque' => ['numero_guia' => 'GUIA-ANTERIOR']]);
        $this->evento($anterior, TipoEventoCarga::FolioDesasignado, ['motivo' => 'Retorno del camión'], '2026-12-02 08:00:00', $this->folio);
        $this->evento($actual, TipoEventoCarga::FolioDespachado, ['salida_fisica_at' => '2026-12-02T16:00:00Z'], '2026-12-02 16:01:00', $this->folio);
        $this->cierre($actual, ['datos_embarque' => ['numero_guia' => 'GUIA-NUEVA'], 'salida_fisica_at' => '2026-12-02T16:00:00Z', 'registrada_at' => '2026-12-02T16:01:00Z']);

        $respuesta = $this->actingAs($this->usuario, 'sanctum')->getJson("/api/consultas/folios/{$this->folio->id}")->assertOk();
        $despachos = collect($respuesta->json('timeline'))->where('tipo', 'despacho')->values();
        $this->assertCount(2, $despachos);
        $this->assertSame($anterior->codigo, $despachos[0]['meta']['Carga']);
        $this->assertSame('GUIA-ANTERIOR', $despachos[0]['meta']['Guía']);
        $this->assertSame($actual->codigo, $despachos[1]['meta']['Carga']);
        $this->assertSame('GUIA-NUEVA', $despachos[1]['meta']['Guía']);
    }

    public function test_un_despacho_sin_evento_global_de_cierre_usa_los_datos_guardados_en_la_carga(): void
    {
        $carga = $this->carga(['datos_embarque_cierre' => ['numero_guia' => 'GUIA-RESPALDO']]);
        $this->evento($carga, TipoEventoCarga::FolioDespachado, [], '2026-12-01 16:50:39', $this->folio);

        $respuesta = $this->actingAs($this->usuario, 'sanctum')->getJson("/api/consultas/folios/{$this->folio->id}")->assertOk();
        $despacho = collect($respuesta->json('timeline'))->firstWhere('tipo', 'despacho');
        $this->assertSame('2026-12-01T16:49:00+00:00', $despacho['fecha']);
        $this->assertSame('GUIA-RESPALDO', $despacho['meta']['Guía']);
        $this->assertArrayNotHasKey('Booking', $despacho['meta']);
    }

    public function test_una_fecha_invalida_en_un_evento_historico_no_impide_consultar_el_folio(): void
    {
        $this->evento($this->carga(), TipoEventoCarga::FolioDespachado, ['salida_fisica_at' => 'fecha inválida'], '2026-12-01 16:50:39', $this->folio);
        $respuesta = $this->actingAs($this->usuario, 'sanctum')->getJson("/api/consultas/folios/{$this->folio->id}")->assertOk();
        $despacho = collect($respuesta->json('timeline'))->firstWhere('tipo', 'despacho');
        $this->assertSame('2026-12-01T16:50:39+00:00', $despacho['fecha']);
    }

    private function carga(array $datos = []): Carga
    {
        return Carga::create([
            'temporada_id' => $this->temporada->id, 'codigo' => 'CAR-TRACE-'.(Carga::count() + 1),
            'estado' => EstadoCarga::Cerrada, 'creada_por_user_id' => $this->usuario->id,
            'actualizada_por_user_id' => $this->usuario->id, 'cerrada_por_user_id' => $this->usuario->id,
            'cerrada_at' => '2026-12-01 16:49:00', 'cierre_registrado_at' => '2026-12-01 16:50:40',
            'patente' => 'ACTUAL12', 'conductor' => 'Conductor actual', ...$datos,
        ]);
    }

    private function evento(Carga $carga, TipoEventoCarga $tipo, array $datos, string $fecha, ?Folio $folio = null, ?User $usuario = null): EventoCarga
    {
        return EventoCarga::forceCreate([
            'carga_id' => $carga->id, 'folio_id' => $folio?->id, 'user_id' => ($usuario ?? $this->usuario)->id,
            'tipo' => $tipo, 'datos' => $datos, 'created_at' => $fecha, 'updated_at' => $fecha,
        ]);
    }

    private function cierre(Carga $carga, array $datos = []): EventoCarga
    {
        return $this->evento($carga, TipoEventoCarga::CierreDespacho, [
            'patente' => 'TEST12', 'conductor' => 'Conductor de prueba',
            'salida_fisica_at' => '2026-12-01T16:49:00Z', 'registrada_at' => '2026-12-01T16:50:40Z',
            'datos_embarque' => ['numero_guia' => 'GUIA-TRACE', 'orden_embarque' => 'OE-TRACE', 'booking' => 'BOOKING-TRACE',
                'contenedor' => 'CONTENEDOR-TRACE', 'destino' => 'Destino de prueba', 'puerto_embarque' => 'Puerto de prueba',
                'sps' => 'SPS-TRACE', 'dus' => 'DUS-TRACE', 'sello_sag' => 'SELLO-TRACE'],
            ...$datos,
        ], CarbonImmutable::parse($datos['registrada_at'] ?? '2026-12-01T16:50:40Z')->utc()->format('Y-m-d H:i:s'));
    }
}

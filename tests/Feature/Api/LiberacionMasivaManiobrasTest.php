<?php

namespace Tests\Feature\Api;

use App\Enums\EstadoTareaMovimiento;
use App\Enums\PrioridadOperacional;
use App\Enums\RolUsuario;
use App\Enums\TipoBulto;
use App\Enums\TipoMovimiento;
use App\Enums\TipoPlanOperacional;
use App\Models\BandaOperacional;
use App\Models\Camara;
use App\Models\CustodiaTemporalManiobra;
use App\Models\Dispositivo;
use App\Models\Folio;
use App\Models\Posicion;
use App\Models\TareaMovimiento;
use App\Models\UbicacionActual;
use App\Models\User;
use App\Services\Estiba\ServicioPlanesOperacionales;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** El administrador suelta de una vez las maniobras que nadie tomó; las tomadas o en custodia se respetan. */
class LiberacionMasivaManiobrasTest extends TestCase
{
    use RefreshDatabase;

    private const RUTA = '/api/intervenciones-planificador/liberacion-masiva';

    private const MOTIVO = 'Salidas de túnel y REPA con pallets ya ubicados en planta.';

    private User $admin;

    private int $indice = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['rol' => RolUsuario::Administrador, 'activo' => true]);
        config(['planificador.mode' => 'off', 'planificador.horizon' => 'rolling']);
    }

    public function test_libera_las_maniobras_no_tomadas_y_respeta_las_tomadas_o_en_custodia(): void
    {
        $tunel = $this->tarea(TipoPlanOperacional::RecepcionTunel, ubicado: false);
        $repa = $this->tarea(TipoPlanOperacional::RecepcionRepaletizaje, ubicado: false);
        $supervision = $this->tarea(TipoPlanOperacional::ReordenamientoCamara);
        $supervision->maniobraOperacional->update(['estado' => 'pausada_supervision']);
        $tomada = $this->tarea(TipoPlanOperacional::AlmacenamientoPallet);
        $tomada->update(['estado' => 'asumida', 'asumida_at' => now(), 'responsable_user_id' => $this->admin->id]);
        $enCurso = $this->tarea(TipoPlanOperacional::ConcentracionCarga);
        $enCurso->update(['estado' => 'en_proceso', 'iniciada_at' => now()]);
        $enCurso->maniobraOperacional->update(['estado' => 'en_ejecucion']);
        $custodia = $this->tarea(TipoPlanOperacional::ReordenamientoCamara);
        $this->custodia($custodia);
        $ubicacion = $tomada->folio->ubicacionActual->posicion_id;

        $this->actingAs($this->admin, 'sanctum')->getJson(self::RUTA)->assertOk()
            ->assertJsonPath('data.liberables.total', 3)
            ->assertJsonPath('data.liberables.por_tipo.recepcion_tunel', 1)
            ->assertJsonPath('data.liberables.por_tipo.recepcion_repaletizaje', 1)
            ->assertJsonPath('data.liberables.por_tipo.reordenamiento_camara', 1)
            ->assertJsonPath('data.respetadas.total', 3)
            ->assertJsonPath('data.respetadas.en_curso', 2)
            ->assertJsonPath('data.respetadas.custodia', 1);

        $this->postJson(self::RUTA, $this->payload())->assertCreated()
            ->assertJsonPath('data.liberadas', 3)
            ->assertJsonPath('data.tareas_canceladas', 3)
            ->assertJsonPath('data.respetadas_total', 3)
            ->assertJsonPath('data.motivo', self::MOTIVO);

        foreach ([$tunel, $repa, $supervision] as $tarea) {
            $this->assertSame(EstadoTareaMovimiento::Cancelada, $tarea->refresh()->estado);
            $this->assertStringContainsString(self::MOTIVO, $tarea->motivo_cancelacion);
        }
        $this->assertSame(EstadoTareaMovimiento::Asumida, $tomada->refresh()->estado);
        $this->assertSame(EstadoTareaMovimiento::EnProceso, $enCurso->refresh()->estado);
        $this->assertSame(EstadoTareaMovimiento::Pendiente, $custodia->refresh()->estado);
        $this->assertSame($ubicacion, $tomada->folio->refresh()->ubicacionActual->posicion_id);
        $this->assertDatabaseHas('liberaciones_masivas_maniobras', ['user_id' => $this->admin->id, 'liberadas' => 3, 'motivo' => self::MOTIVO]);
        $this->getJson(self::RUTA)->assertOk()->assertJsonPath('data.liberables.total', 0)->assertJsonPath('data.respetadas.total', 3);
    }

    public function test_reintento_devuelve_lo_mismo_y_otro_motivo_es_409(): void
    {
        $tarea = $this->tarea(TipoPlanOperacional::RecepcionTunel, ubicado: false);
        $payload = $this->payload();

        $this->actingAs($this->admin, 'sanctum')->postJson(self::RUTA, $payload)->assertCreated()->assertJsonPath('data.liberadas', 1);
        $this->postJson(self::RUTA, $payload)->assertOk()->assertJsonPath('data.liberadas', 1);
        $this->postJson(self::RUTA, [...$payload, 'motivo' => 'Otro motivo distinto con el mismo identificador.'])->assertConflict();
        $this->assertSame(EstadoTareaMovimiento::Cancelada, $tarea->refresh()->estado);
        $this->assertDatabaseCount('liberaciones_masivas_maniobras', 1);
    }

    public function test_sin_nada_que_liberar_deja_el_registro_en_cero(): void
    {
        $this->actingAs($this->admin, 'sanctum')->postJson(self::RUTA, $this->payload())->assertCreated()
            ->assertJsonPath('data.liberadas', 0)->assertJsonPath('data.respetadas_total', 0);
        $this->assertDatabaseCount('liberaciones_masivas_maniobras', 1);
    }

    public function test_solo_administrador_y_motivo_obligatorio(): void
    {
        $tarea = $this->tarea(TipoPlanOperacional::RecepcionTunel, ubicado: false);
        $supervisor = User::factory()->create(['rol' => RolUsuario::SupervisorFrio, 'activo' => true]);

        $this->actingAs($supervisor, 'sanctum')->getJson(self::RUTA)->assertForbidden();
        $this->postJson(self::RUTA, $this->payload())->assertForbidden();
        $this->actingAs($this->admin, 'sanctum')->postJson(self::RUTA, [...$this->payload(), 'motivo' => 'corto'])->assertUnprocessable();
        $this->assertSame(EstadoTareaMovimiento::Pendiente, $tarea->refresh()->estado);
    }

    private function payload(): array
    {
        return ['operacion_id' => (string) Str::uuid(), 'motivo' => self::MOTIVO];
    }

    private function tarea(TipoPlanOperacional $tipo, bool $ubicado = true): TareaMovimiento
    {
        $folio = Folio::create(['numero_folio' => 'LIB-'.(++$this->indice), 'tipo_bulto' => TipoBulto::Pallet, 'estado_operacional' => 'disponible',
            'fecha_ingreso' => now(), 'activo' => true, 'exportadora' => 'Cliente común', 'marca' => 'Marca', 'datos_externos' => ['envase' => 'Caja 5 kg']]);
        $camara = Camara::create(['codigo' => 'CAM-LIB-'.$this->indice, 'nombre' => 'Cámara '.$this->indice, 'tipo' => 'transito', 'contenido' => 'productos',
            'estado' => 'activa', 'version_plano' => 1, 'cantidad_bandas' => 1, 'posiciones_por_banda' => 1, 'cantidad_niveles' => 1]);
        BandaOperacional::create(['camara_id' => $camara->id, 'numero' => 1, 'modo' => 'operativa', 'usos_permitidos' => ['transito_pt'], 'version' => 1]);
        $posicion = Posicion::create(['camara_id' => $camara->id, 'banda' => 1, 'posicion' => 1, 'nivel' => 1, 'etiqueta' => 'B01-P01-N1', 'estado' => 'activa']);
        if ($ubicado) {
            UbicacionActual::create(['folio_id' => $folio->id, 'camara_id' => $camara->id, 'posicion_id' => $posicion->id, 'ubicado_at' => now()]);
        }
        $plan = app(ServicioPlanesOperacionales::class)->crear($folio->temporada, $tipo, 'Pallet de prueba', $this->admin, [[
            'folio_id' => $folio->id, 'tipo_movimiento' => $ubicado ? TipoMovimiento::Reubicacion : TipoMovimiento::UbicacionInicial,
            'camara_origen_id' => $ubicado ? $camara->id : null, 'posicion_origen_id' => $ubicado ? $posicion->id : null,
            'camara_destino_id' => $camara->id, 'posicion_destino_id' => null,
        ]], PrioridadOperacional::Normal);

        return $plan->tareas->first()->load(['maniobraOperacional', 'folio']);
    }

    private function custodia(TareaMovimiento $tarea): void
    {
        $ubicacion = $tarea->folio->ubicacionActual;
        $tablet = Dispositivo::create(['codigo' => 'TABLET-LIB-'.$this->indice, 'nombre' => 'Tablet']);
        CustodiaTemporalManiobra::create(['maniobra_operacional_id' => $tarea->maniobra_operacional_id, 'folio_id' => $tarea->folio_id,
            'tarea_extraccion_id' => $tarea->id, 'camara_origen_id' => $ubicacion->camara_id, 'posicion_origen_id' => $ubicacion->posicion_id,
            'banda_origen' => 1, 'posicion_origen' => 1, 'nivel_origen' => 1, 'estado' => 'activa', 'bloqueo_folio_id' => $tarea->folio_id,
            'user_id' => $this->admin->id, 'dispositivo_id' => $tablet->id, 'extraido_at' => now()]);
    }
}

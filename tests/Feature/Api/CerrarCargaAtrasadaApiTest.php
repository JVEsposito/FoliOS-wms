<?php

namespace Tests\Feature\Api;

use App\Enums\EstadoOperacionalFolio;
use App\Enums\EstadoTareaMovimiento;
use App\Enums\PrioridadOperacional;
use App\Enums\RolUsuario;
use App\Enums\TipoMovimiento;
use App\Enums\TipoPlanOperacional;
use App\Models\Camara;
use App\Models\Carga;
use App\Models\Folio;
use App\Models\PosicionTunelPrefrio;
use App\Models\PresenciaCargaAnden;
use App\Models\ProcesoPrefrio;
use App\Models\ProcesoPrefrioFolio;
use App\Models\TareaCarga;
use App\Models\TareaMovimiento;
use App\Models\TunelPrefrio;
use App\Models\UbicacionActual;
use App\Models\User;
use App\Services\Estiba\ServicioPlanesOperacionales;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\PreparaDespachoFrigorifico;
use Tests\TestCase;

/**
 * «Cerrar atrasado»: el camión ya salió en la realidad y la carga quedó a medias en FoliOS.
 * Administración la cierra con la hora real, sin pasar los pallets por cámara.
 */
class CerrarCargaAtrasadaApiTest extends TestCase
{
    use PreparaDespachoFrigorifico, RefreshDatabase;

    private const MOTIVO = 'Camión salió antes de digitar la carga.';

    protected function setUp(): void
    {
        parent::setUp();
        config(['planificador.mode' => 'off', 'planificador.horizon' => 'rolling']);
    }

    public function test_cierra_atrasado_con_pallets_en_camara_en_anden_y_sin_ubicar(): void
    {
        $ctx = $this->crearContextoFrio(2, 'ATR');
        $sinUbicar = $this->folioSinUbicar('ATR-SU-01');
        $carga = $this->crearCargaPublicada($ctx['despachador'], $ctx['anden'], [...$ctx['folios'], $sinUbicar]);
        $this->enviarAlAnden($ctx, $carga, $ctx['folios'][0]);          // uno en andén; otro sigue en cámara
        $version = Camara::find($ctx['camara']->id)->version_plano;
        $this->travel(10)->minutes();                                   // la salida real ocurre después del envío al andén
        $salida = now()->toImmutable()->subMinutes(2)->startOfMinute();

        $this->cerrar($ctx['administrador'], $carga, ['ocurrido_at' => $salida->toAtomString(), 'anden_id' => $ctx['anden']->id])
            ->assertOk()
            ->assertJsonPath('data.estado', 'cerrada')
            ->assertJsonPath('data.cierre.administrativo', true)
            ->assertJsonPath('data.cierre.motivo_administrativo', self::MOTIVO)
            ->assertJsonPath('data.cierre.cerrada_at', $salida->toAtomString())
            ->assertJsonPath('data.cierre.patente', 'AB-CD-12');

        foreach ([...$ctx['folios'], $sinUbicar] as $folio) {
            $this->assertDatabaseHas('folios', ['id' => $folio->id, 'estado_operacional' => 'despachado', 'activo' => false]);
            $this->assertDatabaseMissing('ubicaciones_actuales', ['folio_id' => $folio->id]);
            $this->assertDatabaseHas('carga_folios', ['carga_id' => $carga->id, 'folio_id' => $folio->id, 'estado' => 'despachado']);
            $this->assertDatabaseMissing('reservas_carga_folio', ['folio_id' => $folio->id]);
        }
        // El que nunca llegó al andén queda con el andén indicado y la hora de salida.
        $this->assertDatabaseHas('carga_folios', ['folio_id' => $ctx['folios'][1]->id, 'anden_id' => $ctx['anden']->id,
            'enviado_anden_at' => $salida->toDateTimeString()]);
        $this->assertSame($version + 1, Camara::find($ctx['camara']->id)->version_plano);
        $this->assertDatabaseHas('eventos_carga', ['carga_id' => $carga->id, 'tipo' => 'despacho_atrasado']);
        $evento = $carga->eventos()->where('tipo', 'folio_despachado')->where('folio_id', $ctx['folios'][1]->id)->sole();
        $this->assertSame('B01-P02-N1', $evento->datos['posicion']);
        $this->assertSame(0, TareaCarga::where('carga_id', $carga->id)->whereIn('estado', ['pendiente', 'asumida'])->count());
    }

    public function test_despachador_y_supervisor_reciben_403(): void
    {
        $ctx = $this->crearContextoFrio(1, 'ATR403');
        $carga = $this->crearCargaPublicada($ctx['despachador'], $ctx['anden'], $ctx['folios']);

        foreach ([RolUsuario::Despachador, RolUsuario::SupervisorFrio] as $rol) {
            $this->cerrar(User::factory()->create(['rol' => $rol, 'activo' => true]), $carga, ['anden_id' => $ctx['anden']->id])
                ->assertForbidden();
        }
        $this->assertSame('pendiente', $carga->refresh()->estado->value);
    }

    public function test_mismo_uuid_devuelve_el_mismo_cierre_y_contenido_distinto_da_409(): void
    {
        $ctx = $this->crearContextoFrio(1, 'ATRUUID');
        $carga = $this->crearCargaPublicada($ctx['despachador'], $ctx['anden'], $ctx['folios']);
        $datos = ['operacion_id' => (string) Str::uuid(), 'anden_id' => $ctx['anden']->id, 'ocurrido_at' => now()->subMinutes(5)->startOfMinute()->toAtomString()];

        $primera = $this->cerrar($ctx['administrador'], $carga, $datos)->assertOk()->json('data');
        $this->cerrar($ctx['administrador'], $carga, $datos)->assertOk()->assertJsonPath('data.version', $primera['version']);
        $this->cerrar($ctx['administrador'], $carga, [...$datos, 'conductor' => 'Otro conductor'])->assertConflict();
        $this->assertSame(1, $carga->eventos()->where('tipo', 'despacho_atrasado')->count());
    }

    public function test_acepta_folio_creado_en_folios_despues_de_la_salida_real(): void
    {
        $ctx = $this->crearContextoFrio(1, 'ATRREPL');
        $replicado = $this->folioSinUbicar('ATR-REPL-01');
        $carga = $this->crearCargaPublicada($ctx['despachador'], $ctx['anden'], [$replicado]);
        $salida = now()->toImmutable()->subHours(6)->startOfMinute();
        $this->assertTrue($replicado->created_at->greaterThan($salida));

        $this->cerrar($ctx['administrador'], $carga, ['ocurrido_at' => $salida->toAtomString(), 'anden_id' => $ctx['anden']->id])
            ->assertOk()
            ->assertJsonPath('data.cierre.cerrada_at', $salida->toAtomString());
    }

    public function test_rechaza_pallet_en_tunel_de_prefrio_con_codigo_en_tunel_prefrio(): void
    {
        $ctx = $this->crearContextoFrio(1, 'ATRTUN');
        $enTunel = $this->folioSinUbicar('ATR-TUN-01', EstadoOperacionalFolio::PendientePrefrio);
        $this->cargarEnTunel($ctx['administrador'], $enTunel);
        $carga = $this->crearCargaPublicada($ctx['despachador'], $ctx['anden'], [$enTunel]);

        $this->cerrar($ctx['administrador'], $carga, ['anden_id' => $ctx['anden']->id])
            ->assertUnprocessable()
            ->assertJsonPath('errores.0.folio', 'ATR-TUN-01')
            ->assertJsonPath('errores.0.codigo', 'en_tunel_prefrio');
        $this->assertSame('pendiente', $carga->refresh()->estado->value);
    }

    public function test_rechaza_pallet_que_sigue_en_tunel_con_reproceso_pendiente(): void
    {
        $ctx = $this->crearContextoFrio(1, 'ATRREP');
        $enTunel = $this->folioSinUbicar('ATR-REP-01', EstadoOperacionalFolio::PendientePrefrio);
        $this->cargarEnTunel($ctx['administrador'], $enTunel, estadoFolio: 'requiere_reproceso', estadoProceso: 'pendiente_verificacion');
        $carga = $this->crearCargaPublicada($ctx['despachador'], $ctx['anden'], [$enTunel]);

        $this->cerrar($ctx['administrador'], $carga, ['anden_id' => $ctx['anden']->id])
            ->assertUnprocessable()
            ->assertJsonPath('errores.0.codigo', 'en_tunel_prefrio');
    }

    public function test_acepta_pallet_aprobado_parcialmente_y_confirma_su_retiro_del_tunel(): void
    {
        $ctx = $this->crearContextoFrio(1, 'ATRPAR');
        $aprobado = $this->folioSinUbicar('ATR-PAR-01');
        $asignacionTunel = $this->cargarEnTunel($ctx['administrador'], $aprobado, estadoFolio: 'aprobado',
            finalizadoParcialAt: now()->subHours(2)->startOfMinute());
        $carga = $this->crearCargaPublicada($ctx['despachador'], $ctx['anden'], [$aprobado]);
        $salida = now()->toImmutable()->subHour()->startOfMinute();

        $this->cerrar($ctx['administrador'], $carga, ['anden_id' => $ctx['anden']->id, 'ocurrido_at' => $salida->toAtomString()])
            ->assertOk();

        $this->assertSame($salida->toAtomString(), $asignacionTunel->refresh()->retirado_at?->toImmutable()->toAtomString());
    }

    public function test_rechaza_salida_anterior_al_envio_al_anden_registrado(): void
    {
        $ctx = $this->crearContextoFrio(1, 'ATRAND');
        $carga = $this->crearCargaPublicada($ctx['despachador'], $ctx['anden'], $ctx['folios']);
        $this->enviarAlAnden($ctx, $carga, $ctx['folios'][0]);

        $this->cerrar($ctx['administrador'], $carga, [
            'ocurrido_at' => now()->subHour()->toAtomString(),
            'anden_id' => $ctx['anden']->id,
        ])
            ->assertUnprocessable()
            ->assertJsonPath('errores.0.codigo', 'salida_antes_anden');
    }

    public function test_rechaza_salida_futura_y_motivo_corto_con_422(): void
    {
        $ctx = $this->crearContextoFrio(1, 'ATRVAL');
        $carga = $this->crearCargaPublicada($ctx['despachador'], $ctx['anden'], $ctx['folios']);

        $this->cerrar($ctx['administrador'], $carga, ['anden_id' => $ctx['anden']->id, 'ocurrido_at' => now()->addHour()->toAtomString()])
            ->assertUnprocessable();
        $this->cerrar($ctx['administrador'], $carga, ['anden_id' => $ctx['anden']->id, 'motivo' => 'Corto'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('motivo');
    }

    public function test_un_folio_con_tarea_iniciada_rechaza_todo_sin_cambios(): void
    {
        $ctx = $this->crearContextoFrio(2, 'ATRINI');
        $carga = $this->crearCargaPublicada($ctx['despachador'], $ctx['anden'], $ctx['folios']);
        $tarea = $this->tareaDePlanificador($ctx['administrador'], $ctx['folios'][1]);
        $tarea->update(['estado' => EstadoTareaMovimiento::EnProceso, 'iniciada_at' => now()]);
        $tarea->maniobraOperacional?->update(['estado' => 'en_ejecucion']);
        $version = Camara::find($ctx['camara']->id)->version_plano;

        $this->cerrar($ctx['administrador'], $carga, ['anden_id' => $ctx['anden']->id])
            ->assertUnprocessable()
            ->assertJsonPath('errores.0.folio', $ctx['folios'][1]->numero_folio)
            ->assertJsonPath('errores.0.codigo', 'tarea_iniciada');

        $this->assertSame('pendiente', $carga->refresh()->estado->value);
        $this->assertSame(2, UbicacionActual::whereIn('folio_id', collect($ctx['folios'])->pluck('id'))->count());
        $this->assertSame(0, Folio::whereIn('id', collect($ctx['folios'])->pluck('id'))->where('estado_operacional', 'despachado')->count());
        $this->assertSame($version, Camara::find($ctx['camara']->id)->version_plano);
        $this->assertSame(EstadoTareaMovimiento::EnProceso, $tarea->refresh()->estado);
    }

    public function test_cancela_tarea_de_planificador_no_iniciada_de_otro_flujo(): void
    {
        $ctx = $this->crearContextoFrio(1, 'ATRTAR');
        $carga = $this->crearCargaPublicada($ctx['despachador'], $ctx['anden'], $ctx['folios']);
        $tarea = $this->tareaDePlanificador($ctx['administrador'], $ctx['folios'][0]);

        $this->cerrar($ctx['administrador'], $carga, ['anden_id' => $ctx['anden']->id])->assertOk();

        $this->assertSame(EstadoTareaMovimiento::Cancelada, $tarea->refresh()->estado);
    }

    public function test_rechaza_una_carga_ya_cerrada(): void
    {
        $ctx = $this->crearContextoFrio(1, 'ATRCER');
        $carga = $this->crearCargaPublicada($ctx['despachador'], $ctx['anden'], $ctx['folios']);
        $this->cerrar($ctx['administrador'], $carga, ['anden_id' => $ctx['anden']->id])->assertOk();

        $this->cerrar($ctx['administrador'], $carga, ['anden_id' => $ctx['anden']->id])->assertUnprocessable();
    }

    public function test_finaliza_el_camion_presente_en_anden(): void
    {
        $ctx = $this->crearContextoFrio(1, 'ATRCAM');
        $carga = $this->crearCargaPublicada($ctx['despachador'], $ctx['anden'], $ctx['folios']);
        $this->conToken($ctx['tokenOficina'])->postJson("/api/cargas/{$carga->id}/camion-en-anden", [
            'operacion_id' => (string) Str::uuid(),
            'version_esperada' => $carga->refresh()->version,
            'anden_id' => $ctx['anden']->id,
            'patente' => 'AB-CD-12',
        ])->assertOk();

        $this->cerrar($ctx['administrador'], $carga, ['anden_id' => $ctx['anden']->id])->assertOk();

        $this->assertSame(0, PresenciaCargaAnden::where('bloqueo_carga_id', $carga->id)->count());
    }

    /** @param  array<string, mixed>  $datos */
    private function cerrar(User $usuario, Carga $carga, array $datos = []): TestResponse
    {
        return $this->actingAs($usuario, 'sanctum')->postJson("/api/cargas/{$carga->id}/cerrar-atrasado", [
            'operacion_id' => (string) Str::uuid(),
            'ocurrido_at' => now()->subMinute()->toAtomString(),
            'patente' => 'ab-cd-12',
            'conductor' => 'Juan Soto',
            'motivo' => self::MOTIVO,
            ...$datos,
        ]);
    }

    private function cargarEnTunel(
        User $usuario,
        Folio $folio,
        string $estadoFolio = 'cargado',
        string $estadoProceso = 'en_proceso',
        ?\DateTimeInterface $finalizadoParcialAt = null,
    ): ProcesoPrefrioFolio {
        $tunel = TunelPrefrio::create([
            'codigo' => 'TUN-ATR', 'nombre' => 'Túnel atrasado', 'capacidad_posiciones' => 1, 'setpoint_habitual' => -1.5,
            'estado_administrativo' => 'activo', 'estado_tecnico' => 'operativo', 'version_configuracion' => 1, 'creado_por_user_id' => $usuario->id,
        ]);
        $posicion = PosicionTunelPrefrio::create(['tunel_prefrio_id' => $tunel->id, 'numero' => 1, 'etiqueta' => 'TUN-ATR-P1', 'activa' => true]);
        $proceso = ProcesoPrefrio::create([
            'temporada_id' => $folio->temporada_id, 'codigo' => 'PFR-ATR', 'operacion_id' => (string) Str::uuid(),
            'payload_hash' => hash('sha256', 'prefrio-atrasado'), 'tunel_prefrio_id' => $tunel->id, 'estado' => $estadoProceso,
            'setpoint' => -1.5, 'version' => 2, 'creado_por_user_id' => $usuario->id, 'iniciado_por_user_id' => $usuario->id,
            'iniciado_at' => now()->subHours(3),
        ]);

        return ProcesoPrefrioFolio::create([
            'proceso_prefrio_id' => $proceso->id, 'folio_id' => $folio->id, 'posicion_tunel_prefrio_id' => $posicion->id,
            'estado' => $estadoFolio, 'temperatura_inicial' => 8.5, 'cargado_at' => now()->subHours(3), 'cargado_por_user_id' => $usuario->id,
            'finalizado_parcial_at' => $finalizadoParcialAt,
        ]);
    }

    private function tareaDePlanificador(User $usuario, Folio $folio): TareaMovimiento
    {
        $ubicacion = $folio->ubicacionActual()->firstOrFail();

        return app(ServicioPlanesOperacionales::class)->crear($folio->temporada, TipoPlanOperacional::AlmacenamientoPallet, 'Pallet de prueba', $usuario, [[
            'folio_id' => $folio->id, 'tipo_movimiento' => TipoMovimiento::Reubicacion,
            'camara_origen_id' => $ubicacion->camara_id, 'posicion_origen_id' => $ubicacion->posicion_id,
            'camara_destino_id' => $ubicacion->camara_id, 'posicion_destino_id' => null,
        ]], PrioridadOperacional::Normal)->tareas->first();
    }
}

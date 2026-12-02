<?php

namespace Tests\Feature\Planificador;

use App\Enums\EstadoTareaMovimiento;
use App\Enums\PrioridadOperacional;
use App\Enums\RolUsuario;
use App\Enums\TipoBulto;
use App\Enums\TipoMovimiento;
use App\Enums\TipoPlanOperacional;
use App\Exceptions\ConflictoOperacion;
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
use App\Services\Planificador\ServicioAdministracionPallets;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * «Liberar tareas» de Administración de pallets como método reutilizable: lo usa también el
 * despacho atrasado para soltar tareas del planificador que nadie empezó.
 */
class LiberarTareasNoIniciadasTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private int $indice = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['rol' => RolUsuario::Administrador, 'activo' => true]);
        config(['planificador.mode' => 'off', 'planificador.horizon' => 'rolling']);
    }

    public function test_cancela_tarea_pendiente_y_devuelve_cuantas_cancelo(): void
    {
        $folio = $this->folioUbicado();
        $tarea = $this->tareaDePlan($folio);

        $canceladas = $this->liberar($folio);

        $this->assertSame(1, $canceladas);
        $this->assertSame(EstadoTareaMovimiento::Cancelada, $tarea->refresh()->estado);
        $this->assertSame('Despacho atrasado de prueba.', $tarea->motivo_cancelacion);
        $this->assertNotNull($folio->refresh()->ubicacionActual, 'Liberar tareas no mueve el pallet.');
    }

    public function test_rechaza_tarea_iniciada_sin_cambiar_nada(): void
    {
        $folio = $this->folioUbicado();
        $tarea = $this->tareaDePlan($folio);
        $tarea->update(['estado' => EstadoTareaMovimiento::EnProceso, 'iniciada_at' => now()]);
        $tarea->maniobraOperacional?->update(['estado' => 'en_ejecucion']);

        try {
            $this->liberar($folio);
            $this->fail('Debió rechazar una tarea iniciada.');
        } catch (ConflictoOperacion) {
        }

        $this->assertSame(EstadoTareaMovimiento::EnProceso, $tarea->refresh()->estado);
    }

    public function test_rechaza_pallet_bajo_custodia_temporal(): void
    {
        $folio = $this->folioUbicado();
        $tarea = $this->tareaDePlan($folio);
        $posicion = $folio->ubicacionActual->posicion;
        $dispositivo = Dispositivo::create(['codigo' => 'TABLET-CUSTODIA-ATR', 'nombre' => 'Tablet']);
        CustodiaTemporalManiobra::create(['maniobra_operacional_id' => $tarea->maniobra_operacional_id, 'folio_id' => $folio->id,
            'tarea_extraccion_id' => $tarea->id, 'camara_origen_id' => $posicion->camara_id, 'posicion_origen_id' => $posicion->id,
            'banda_origen' => 1, 'posicion_origen' => 1, 'nivel_origen' => 1, 'estado' => 'activa', 'bloqueo_folio_id' => $folio->id,
            'user_id' => $this->admin->id, 'dispositivo_id' => $dispositivo->id, 'extraido_at' => now()]);

        $this->expectException(ConflictoOperacion::class);
        $this->liberar($folio);
    }

    public function test_sin_tareas_activas_devuelve_cero(): void
    {
        $this->assertSame(0, $this->liberar($this->folioUbicado()));
    }

    private function liberar(Folio $folio): int
    {
        return DB::transaction(function () use ($folio): int {
            $bloqueado = Folio::query()->lockForUpdate()->findOrFail($folio->id);

            return app(ServicioAdministracionPallets::class)
                ->liberarTareasNoIniciadas($bloqueado, $this->admin, 'Despacho atrasado de prueba.');
        });
    }

    private function folioUbicado(): Folio
    {
        $numero = ++$this->indice;
        $folio = Folio::create(['numero_folio' => 'LIB-'.$numero, 'tipo_bulto' => TipoBulto::Pallet, 'estado_operacional' => 'disponible',
            'fecha_ingreso' => now(), 'activo' => true, 'exportadora' => 'Cliente común', 'marca' => 'Marca', 'datos_externos' => ['envase' => 'Caja 5 kg']]);
        $camara = Camara::create(['codigo' => 'CAM-LIB-'.$numero, 'nombre' => 'Cámara '.$numero, 'tipo' => 'transito', 'contenido' => 'productos',
            'estado' => 'activa', 'version_plano' => 1, 'cantidad_bandas' => 1, 'posiciones_por_banda' => 1, 'cantidad_niveles' => 1]);
        BandaOperacional::create(['camara_id' => $camara->id, 'numero' => 1, 'modo' => 'operativa', 'usos_permitidos' => ['transito_pt'], 'version' => 1]);
        $posicion = Posicion::create(['camara_id' => $camara->id, 'banda' => 1, 'posicion' => 1, 'nivel' => 1, 'etiqueta' => 'B01-P01-N1', 'estado' => 'activa']);
        UbicacionActual::create(['folio_id' => $folio->id, 'camara_id' => $camara->id, 'posicion_id' => $posicion->id, 'ubicado_at' => now()]);

        return $folio->refresh();
    }

    private function tareaDePlan(Folio $folio): TareaMovimiento
    {
        $ubicacion = $folio->ubicacionActual;

        return app(ServicioPlanesOperacionales::class)->crear($folio->temporada, TipoPlanOperacional::AlmacenamientoPallet, 'Pallet de prueba', $this->admin, [[
            'folio_id' => $folio->id, 'tipo_movimiento' => TipoMovimiento::Reubicacion,
            'camara_origen_id' => $ubicacion->camara_id, 'posicion_origen_id' => $ubicacion->posicion_id,
            'camara_destino_id' => $ubicacion->camara_id, 'posicion_destino_id' => null,
        ]], PrioridadOperacional::Normal)->tareas->first();
    }
}

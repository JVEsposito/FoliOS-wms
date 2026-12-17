<?php

namespace Tests\Unit\Estiba;

use App\Models\ManiobraOperacional;
use App\Models\TareaMovimiento;
use App\Services\Estiba\FechasManiobra;
use Tests\TestCase;

class FechasManiobraTest extends TestCase
{
    public function test_la_hora_de_planta_y_la_asignacion_no_cambian_al_avanzar_de_paso(): void
    {
        config(['app.operational_timezone' => 'America/Santiago']);
        $maniobra = (new ManiobraOperacional)->setRawAttributes([
            'created_at' => '2026-12-17 01:30:00',
            'asumida_at' => '2026-12-17 02:45:00',
            'responsable_user_id' => 'camarero',
        ]);
        $paso = (new TareaMovimiento)->setRawAttributes([
            'maniobra_operacional_id' => 'maniobra',
            'created_at' => '2026-12-17 01:31:00',
            'asumida_at' => '2026-12-17 03:10:00',
        ]);
        $this->assertNull(FechasManiobra::para($paso));
        $paso->setRelation('maniobraOperacional', $maniobra);
        $fechas = FechasManiobra::para($paso);
        $this->assertSame('2026-12-16T23:45:00-03:00', $fechas['asignada_at']);
        $this->assertSame('Asignada 16-12-2026 23:45 · Creada 16-12-2026 22:30', $fechas['resumen']);

        $maniobra->responsable_user_id = null;
        $this->assertNull(FechasManiobra::para($paso)['asignada_at']);
        $this->assertSame('Creada 16-12-2026 22:30', FechasManiobra::para($paso)['resumen']);
    }

    public function test_tarea_individual_usa_su_propia_hora_y_evita_repetir_el_mismo_minuto(): void
    {
        config(['app.operational_timezone' => 'America/Santiago']);
        $tarea = (new TareaMovimiento)->setRawAttributes([
            'created_at' => '2026-07-10 12:00:02',
            'asumida_at' => '2026-07-10 12:00:55',
            'responsable_user_id' => 'camarero',
        ]);
        $this->assertSame('Asignada 10-07-2026 08:00', FechasManiobra::para($tarea)['resumen']);
    }
}

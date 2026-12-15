<?php

namespace Tests\Feature\Api;

use App\Models\PlantillaEtiquetaCaja;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EtiquetasCajaApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_migracion_crea_plantilla_base_caja_exportacion(): void
    {
        $plantilla = PlantillaEtiquetaCaja::query()->sole();

        $this->assertSame('CAJA-EXPORTACION', $plantilla->codigo);
        $this->assertSame('caja_exportacion', $plantilla->diseno);
        $this->assertSame('PRODUCE OF CHILE / PRODUCTO DE CHILE', $plantilla->valores['origen']);
        $this->assertSame('CHERRIES/CEREZAS', $plantilla->valores['especie']);
    }
}

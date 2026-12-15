<?php

namespace Tests\Unit\EtiquetasCaja;

use App\Services\EtiquetasCaja\ProvinciasChile;
use PHPUnit\Framework\TestCase;

class ProvinciasChileTest extends TestCase
{
    public function test_region_por_provincia_sin_importar_tildes_ni_mayusculas(): void
    {
        $this->assertSame('6', ProvinciasChile::region('CACHAPOAL'));
        $this->assertSame('6', ProvinciasChile::region('Colchagua'));
        $this->assertSame('16', ProvinciasChile::region('Diguillín'));
        $this->assertSame('16', ProvinciasChile::region('diguillin'));
        $this->assertSame('13', ProvinciasChile::region('santiago'));
        $this->assertSame('7', ProvinciasChile::region('Curicó'));
        $this->assertSame('5', ProvinciasChile::region('San Felipe de Aconcagua'));
        $this->assertSame('', ProvinciasChile::region('Desconocida'));
        $this->assertSame('', ProvinciasChile::region(null));
    }
}

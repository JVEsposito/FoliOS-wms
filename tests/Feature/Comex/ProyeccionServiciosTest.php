<?php

namespace Tests\Feature\Comex;

use App\Comex\Itinerarios\ProyeccionServicios;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Zarpes estimados por el patrón del servicio cuando las fuentes no cubren todo el rango. */
class ProyeccionServiciosTest extends TestCase
{
    use RefreshDatabase;

    private function salida(string $servicio, string $puerto, string $zarpe, ?int $transito = 28): array
    {
        return [
            'servicio' => $servicio, 'navieras' => ['ONE'], 'puerto_salida' => $puerto, 'zarpe' => $zarpe,
            'arribo_destino' => ['llegada' => $transito === null ? null : date('Y-m-d', strtotime("$zarpe +$transito days"))],
        ];
    }

    public function test_proyecta_un_servicio_semanal_mas_alla_de_lo_publicado(): void
    {
        $activas = collect([
            $this->salida('Asia Express', 'CLSAI', '2026-12-02'),
            $this->salida('Asia Express', 'CLSAI', '2026-12-09', 29),
            $this->salida('Asia Express', 'CLSAI', '2026-12-16'),
            $this->salida('Asia Express', 'CLVAP', '2026-12-04'),
        ]);

        $proyectadas = app(ProyeccionServicios::class)->proyectar($activas, '2026-12-01', '2027-01-08');

        $this->assertSame(['2026-12-23', '2026-12-30', '2027-01-06'], array_column($proyectadas, 'zarpe'));
        $this->assertSame('2027-01-20', $proyectadas[0]['llegada'], 'Tránsito habitual: mediana de 28 días.');
        $this->assertSame(7, $proyectadas[0]['cadencia_dias']);
        $this->assertTrue($proyectadas[0]['estimada']);
        $this->assertSame('Patrón semanal de 3 salidas publicadas; último zarpe publicado el 16-dic.', $proyectadas[0]['base']);
        $this->assertSame([], app(ProyeccionServicios::class)->proyectar($activas, '2026-12-01', '2027-01-08', ['CLVAP']), 'Una sola salida no muestra patrón.');
        $this->assertSame([], app(ProyeccionServicios::class)->proyectar($activas, '2026-12-01', '2026-12-20'), 'Lo publicado cubre el rango.');
    }

    public function test_no_proyecta_sin_servicio_ni_con_zarpes_irregulares(): void
    {
        $irregular = collect([
            $this->salida('Andes', 'CLSAI', '2026-12-01'),
            $this->salida('Andes', 'CLSAI', '2026-12-05'),
            $this->salida('Andes', 'CLSAI', '2026-12-19'),
            $this->salida('', 'CLSAI', '2026-12-02'),
        ]);
        $this->assertSame([], app(ProyeccionServicios::class)->proyectar($irregular, '2026-12-01', '2027-02-01'));

        $quincenal = collect([
            $this->salida('Med', 'CLSVE', '2026-12-01', null),
            $this->salida('Med', 'CLSVE', '2026-12-15', null),
            $this->salida('Med', 'CLSVE', '2026-12-29', null),
        ]);
        $proyectadas = app(ProyeccionServicios::class)->proyectar($quincenal, '2027-01-01', '2027-01-31');
        $this->assertSame(['2027-01-12', '2027-01-26'], array_column($proyectadas, 'zarpe'));
        $this->assertNull($proyectadas[0]['llegada']);
    }
}

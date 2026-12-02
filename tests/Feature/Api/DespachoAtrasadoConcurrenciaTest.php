<?php

namespace Tests\Feature\Api;

use App\Models\Camara;
use App\Models\Carga;
use App\Models\CargaFolio;
use App\Models\Movimiento;
use App\Models\UbicacionActual;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Str;
use Tests\Concerns\EjecutaSolicitudesConcurrentes;
use Tests\Concerns\PreparaDespachoFrigorifico;
use Tests\TestCase;

/**
 * El cierre atrasado y la tablet pueden coincidir sobre el mismo pallet: uno gana y el otro
 * recibe un rechazo claro; el pallet queda despachado una sola vez y sin pallet fantasma.
 */
class DespachoAtrasadoConcurrenciaTest extends TestCase
{
    use DatabaseMigrations;
    use EjecutaSolicitudesConcurrentes;
    use PreparaDespachoFrigorifico;

    public function runDatabaseMigrations(): void
    {
        $this->refreshTestDatabase();
        $this->beforeApplicationDestroyed(function (): void {
            try {
                $this->refreshTestDatabase();
            } finally {
                RefreshDatabaseState::$migrated = false;
            }
        });
    }

    public function test_cierre_atrasado_y_envio_al_anden_simultaneos_quedan_consistentes(): void
    {
        $ctx = $this->crearContextoFrio(1, 'ATRCONC');
        $folio = $ctx['folios'][0];
        $carga = $this->crearCargaPublicada($ctx['despachador'], $ctx['anden'], [$folio]);
        $asignacion = CargaFolio::query()->where('carga_id', $carga->id)->sole();
        $tokenAdmin = $ctx['administrador']->createToken('oficina-admin', ['oficina'])->plainTextToken;

        $solicitudes = [
            ['POST', "/api/cargas/asignaciones/{$asignacion->id}/enviar-anden", $ctx['token'], [
                'operacion_id' => (string) Str::uuid(),
                'anden_id' => $ctx['anden']->id,
                'sesion_estiba_id' => $ctx['sesion']->id,
                'version_camara_conocida' => Camara::query()->whereKey($ctx['camara']->id)->value('version_plano'),
                'generado_dispositivo_at' => now()->subMinutes(5)->toAtomString(),
            ]],
            ['POST', "/api/cargas/{$carga->id}/cerrar-atrasado", $tokenAdmin, [
                'operacion_id' => (string) Str::uuid(),
                'ocurrido_at' => now()->toAtomString(),
                'anden_id' => $ctx['anden']->id,
                'patente' => 'AB-CD-12',
                'conductor' => 'Juan Soto',
                'motivo' => 'Camión salió antes de digitar la carga.',
            ]],
        ];
        $resultados = $this->reintentarConcurrenciaTemporal($solicitudes, $this->solicitudesConcurrentes($solicitudes));
        $cierre = $resultados[1];

        $cuerpos = json_encode(array_column($resultados, 'body'));
        $this->assertContains($resultados[0]['status'], [200, 409, 422], $cuerpos);
        // Sin pallet fantasma: en ningún caso FoliOS lo deja ubicado en cámara ni con dos retiros.
        $this->assertSame(0, UbicacionActual::query()->where('folio_id', $folio->id)->count(), $cuerpos);
        $this->assertLessThanOrEqual(1, Movimiento::query()->where('folio_id', $folio->id)->where('tipo_movimiento', 'retiro')->count());

        if ($cierre['status'] === 200) {
            $this->assertSame('cerrada', Carga::query()->whereKey($carga->id)->toBase()->value('estado'));
            $this->assertSame('despachado', $folio->refresh()->estado_operacional->value);

            return;
        }

        // La tablet ganó y registró el andén después de la hora indicada: el cierre se rechaza
        // por hora, sin cambios, y el pallet queda en el andén listo para un cierre correcto.
        $this->assertSame(422, $cierre['status'], $cuerpos);
        $this->assertSame('salida_antes_anden', $cierre['body']['errores'][0]['codigo'] ?? null, $cuerpos);
        $this->assertSame(200, $resultados[0]['status'], $cuerpos);
        $this->assertSame('en_anden', $asignacion->refresh()->estado->value);
        $this->assertNotSame('cerrada', Carga::query()->whereKey($carga->id)->toBase()->value('estado'));
    }
}

<?php

namespace Tests\Feature\Comex;

use App\Comex\Models\ItinerarioFuente;
use App\Comex\Models\ItinerarioSalida;
use App\Enums\RolUsuario;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as Solicitud;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Horarios por API DCSA Commercial Schedules: pasan por la misma revisión que un PDF. */
class HorariosNavierasApiTest extends TestCase
{
    use PreparaOperacionComex;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararComex();
        Storage::fake('local');
        $this->travelTo(CarbonImmutable::parse('2026-11-30 05:47', 'America/Santiago'));
        User::factory()->create(['rol' => RolUsuario::Administrador, 'activo' => true, 'email' => 'horarios@planta.cl']);
        config(['comex.itinerarios.navieras_api' => [
            'conexiones' => [['nombre' => 'Naviera Uno', 'url' => 'https://api.naviera-uno.test/cs/v1', 'encabezado' => 'X-API-Key', 'clave' => 'clave-uno', 'extra' => ['X-Cliente' => 'planta']]],
            'puertos' => ['CLSAI', 'CLVAP'], 'dias' => 60, 'usuario' => 'horarios@planta.cl',
        ]]);
    }

    private function llamada(string $unlocode, array $marcas, ?string $viaje = null): array
    {
        return ['location' => ['UNLocationCode' => $unlocode, 'locationName' => $unlocode], 'carrierExportVoyageNumber' => $viaje,
            'timestamps' => array_map(fn (array $m): array => ['eventTypeCode' => $m[0], 'eventClassifierCode' => $m[1], 'eventDateTime' => $m[2]], $marcas)];
    }

    private function horarios(string $zarpeEstimado = '2026-12-05T22:00:00-03:00'): array
    {
        return [[
            'carrierServiceName' => 'Andes Express', 'carrierServiceCode' => 'AEX',
            'vesselSchedules' => [[
                'vesselName' => 'Nave Uno Express', 'vesselIMONumber' => '9321483', 'isDummyVessel' => false,
                'transportCalls' => [
                    $this->llamada('CLSAI', [['ARRI', 'PLN', '2026-12-04T08:00:00-03:00'], ['DEPA', 'PLN', '2026-12-05T18:00:00-03:00'], ['DEPA', 'EST', $zarpeEstimado]], '049W'),
                    $this->llamada('CLVAP', [['ARRI', 'PLN', '2026-12-07T06:00:00-03:00']]),
                    $this->llamada('PECLL', [['ARRI', 'PLN', '2026-12-10T10:00:00-05:00']]),
                    $this->llamada('CNSHA', [['ARRI', 'EST', '2027-01-02T09:00:00+08:00']]),
                ],
            ]],
        ]];
    }

    public function test_sincroniza_publica_y_no_duplica_si_nada_cambia(): void
    {
        $zarpe = '2026-12-05T22:00:00-03:00';
        Http::fake(['api.naviera-uno.test/*' => function (Solicitud $s) use (&$zarpe) {
            return str_contains($s->url(), 'UNLocationCode=CLSAI') ? Http::response($this->horarios($zarpe), 200, ['Next-Page-Cursor' => '']) : Http::response([], 200);
        }]);

        $this->artisan('comex:horarios-navieras')->expectsOutput('Naviera Uno: 1 salidas, publicada.')->assertSuccessful();

        Http::assertSent(fn (Solicitud $s): bool => $s->hasHeader('X-API-Key', 'clave-uno') && $s->hasHeader('X-Cliente', 'planta')
            && str_contains($s->url(), '/cs/v1/vessel-schedules') && str_contains($s->url(), 'startDate=2026-11-30') && str_contains($s->url(), 'endDate=2027-01-29'));
        $fuente = ItinerarioFuente::query()->sole();
        $this->assertSame(['publicada', 'api', 'Naviera Uno API'], [$fuente->estado, $fuente->origen, $fuente->emisor]);
        $salida = ItinerarioSalida::query()->with('arribos')->where('vigente', true)->sole();
        $this->assertSame(['NAVE UNO EXPRESS', '049W', 'CLSAI', '2026-12-05', 'Andes Express'], [$salida->nave, $salida->viaje, $salida->puerto_salida, $salida->zarpe->toDateString(), $salida->servicio]);
        $this->assertSame(['PECLL', 'CNSHA'], $salida->arribos->sortBy('llegada')->pluck('unlocode')->values()->all(), 'Las recaladas en Chile no son arribos.');
        $this->assertSame('2027-01-01', $salida->arribos->firstWhere('unlocode', 'CNSHA')->llegada?->toDateString(), 'Las horas se pasan a hora de Chile.');

        // Mismo contenido al día siguiente: no crea otra versión.
        $this->artisan('comex:horarios-navieras')->expectsOutput('Naviera Uno: 1 salidas, sin cambios.')->assertSuccessful();
        $this->assertSame(1, ItinerarioFuente::query()->count());

        // La estimación cambia: nueva versión que reemplaza la anterior.
        $zarpe = '2026-12-06T23:30:00-03:00';
        $this->artisan('comex:horarios-navieras')->assertSuccessful();
        $this->assertSame(['publicada', 'reemplazada'], ItinerarioFuente::query()->pluck('estado')->sort()->values()->all());
        $this->assertSame('2026-12-06', ItinerarioSalida::query()->where('vigente', true)->sole()->zarpe->toDateString());
    }

    public function test_una_naviera_que_falla_no_rompe_y_sin_configuracion_no_hace_nada(): void
    {
        Http::fake(['api.naviera-uno.test/*' => Http::response(['message' => 'unauthorized'], 401)]);
        $this->artisan('comex:horarios-navieras')->expectsOutput('Naviera Uno: Naviera Uno respondió 401 al pedir CLSAI.')->assertFailed();
        $this->assertSame(0, ItinerarioFuente::query()->count());

        config(['comex.itinerarios.navieras_api.conexiones' => []]);
        $this->artisan('comex:horarios-navieras')->expectsOutput('No hay navieras conectadas por API (COMEX_NAVIERAS_API).')->assertSuccessful();

        config(['comex.itinerarios.navieras_api.conexiones' => [['nombre' => 'X', 'url' => 'https://x.test/v1']], 'comex.itinerarios.navieras_api.usuario' => 'nadie@planta.cl']);
        $this->artisan('comex:horarios-navieras')->assertFailed();
    }
}

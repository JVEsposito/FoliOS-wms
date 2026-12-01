<?php

namespace Tests\Feature\Comex;

use App\Comex\Models\ItinerarioFuente;
use App\Comex\Models\ItinerarioSalida;
use App\Enums\RolUsuario;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as Solicitud;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Naves de la planta y destinos que ninguna fuente trae: búsqueda en línea con citas de
 * dominios oficiales, o ingreso a mano sin PDF. Lo encontrado alimenta la base.
 */
class ItinerariosEnLineaTest extends TestCase
{
    use PreparaOperacionComex;
    use RefreshDatabase;

    private const BASE = '/api/comex/comercial/itinerarios';

    /** @var list<array<string, mixed>> */
    private array $salidas = [];

    /** @var list<array<string, mixed>> */
    private array $consultas = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararComex();
        Storage::fake('local');
        $this->actingAs($this->administradorComex());
        $this->travelTo(CarbonImmutable::parse('2026-12-01 08:30', 'America/Santiago'));
        config(['asistente.anthropic.api_key' => 'fixture', 'asistente.anthropic.url' => 'https://anthropic.test/messages']);
        Http::fake(['anthropic.test/*' => function (Solicitud $solicitud) {
            $this->consultas[] = json_decode($solicitud['messages'][0]['content'], true);

            return Http::response([
                'stop_reason' => 'end_turn',
                'usage' => ['input_tokens' => 20000, 'output_tokens' => 1500],
                'content' => [
                    ['type' => 'server_tool_use', 'name' => 'web_search', 'input' => ['query' => 'consulta']],
                    ['type' => 'web_search_tool_result', 'content' => [
                        ['type' => 'web_search_result', 'url' => 'https://www.hapag-lloyd.com/es/online-business/schedule.html', 'title' => 'Hapag-Lloyd schedule'],
                        ['type' => 'web_search_result', 'url' => 'https://www.vesselfinder.com/vessels/details/9395290', 'title' => 'KOTA MANZANILLA - VesselFinder'],
                    ]],
                    ['type' => 'text', 'text' => json_encode(['salidas' => $this->salidas, 'nota' => 'Hapag-Lloyd publica la recalada en San Antonio.']),
                        'citations' => [['type' => 'web_search_result_location', 'url' => 'https://www.hapag-lloyd.com/es/online-business/schedule.html', 'cited_text' => 'ETD']]],
                ],
            ]);
        }]);
    }

    private function salida(array $extra = []): array
    {
        return [
            'nave' => 'Kota Manzanilla', 'viaje' => '0248W', 'naviera' => 'PIL', 'servicio' => 'ASA', 'puerto_salida' => 'CLSAI', 'terminal' => 'STI',
            'zarpe' => '2026-12-04', 'stacking_desde' => '2026-11-30T08:00', 'stacking_hasta' => '2026-12-03T14:00', 'cutoff_documental' => '2026-12-02T12:00',
            'arribos' => [['puerto' => 'Philadelphia', 'unlocode' => 'USPHL', 'llegada' => '2026-12-22'], ['puerto' => 'Sin fecha', 'unlocode' => null, 'llegada' => 'pronto']],
            'fuente_url' => 'https://www.hapag-lloyd.com/es/online-business/schedule.html',
            ...$extra,
        ];
    }

    public function test_una_nave_de_la_planta_sin_itinerario_se_busca_en_linea_y_queda_en_la_base(): void
    {
        $this->salidas = [
            $this->salida(),
            $this->salida(['nave' => 'Inventada', 'fuente_url' => 'https://www.pagina-que-no-se-consulto.com/kota']),
            $this->salida(['nave' => 'Sin zarpe', 'zarpe' => '4 de diciembre']),
        ];
        $respuesta = $this->postJson(self::BASE.'/en-linea/nave', ['nave' => 'kota manzanilla', 'puerto' => 'CLSAI', 'fecha' => '2026-12-02'])
            ->assertOk()
            ->assertJsonPath('data.salidas', 1)
            ->assertJsonPath('data.publicada', true)
            ->assertJsonPath('data.fuentes_web.0.url', 'https://www.hapag-lloyd.com/es/online-business/schedule.html')
            ->assertJsonPath('data.fuentes_web.0.oficial', true)
            ->assertJsonPath('data.nota', 'Hapag-Lloyd publica la recalada en San Antonio.')
            ->assertJsonPath('data.paginas.1.dominio', 'vesselfinder.com')
            ->assertJsonPath('data.mensaje', '1 salida encontrada en páginas de la naviera o del puerto y agregada a la base.');
        $this->assertSame('KOTA MANZANILLA', $this->consultas[0]['nave']);

        $fuente = ItinerarioFuente::query()->sole();
        $this->assertSame(['web', 'En línea · KOTA MANZANILLA', 'publicada'], [$fuente->origen, $fuente->emisor, $fuente->estado]);
        $this->assertSame('web', $respuesta->json('data.fuente.origen'));
        $salida = ItinerarioSalida::query()->with('arribos')->sole();
        $this->assertSame(['KOTA MANZANILLA', '0248W', '2026-12-04'], [$salida->nave, $salida->viaje, $salida->zarpe->toDateString()]);
        $this->assertSame(['USPHL'], $salida->arribos->pluck('unlocode')->all(), 'Un arribo sin fecha válida se descarta.');
        $this->assertSame('2026-12-03T14:00', $salida->ventanas[0]['hasta']);
        $this->assertSame('2026-12-02T12:00', $salida->cortes[0]['at']);
        $this->assertContains('Fuente: https://www.hapag-lloyd.com/es/online-business/schedule.html', $salida->notas);

        // Ahora la base la conoce: el destino aparece y la nave se confirma en Servicios.
        $this->getJson(self::BASE.'/salidas?'.http_build_query(['destino' => 'USPHL', 'desde' => '2026-12-01', 'hasta' => '2026-12-22']))
            ->assertOk()->assertJsonPath('data.salidas.0.nave', 'KOTA MANZANILLA');

        // Buscarla otra vez reemplaza la versión anterior de esa nave.
        $this->salidas = [$this->salida(['zarpe' => '2026-12-05', 'stacking_hasta' => '2026-12-04T14:00'])];
        CarbonImmutable::setTestNow(CarbonImmutable::now()->addHour());
        $this->postJson(self::BASE.'/en-linea/nave', ['nave' => 'KOTA MANZANILLA', 'fecha' => '2026-12-02'])->assertOk();
        $this->assertSame(['publicada', 'reemplazada'], ItinerarioFuente::query()->pluck('estado')->sort()->values()->all());
        $this->assertSame('2026-12-05', ItinerarioSalida::query()->where('vigente', true)->sole()->zarpe->toDateString());
    }

    public function test_un_destino_nuevo_se_busca_en_linea_o_se_registra_a_mano(): void
    {
        $this->salidas = [];
        $this->postJson(self::BASE.'/en-linea/destino', ['destino' => 'PHILADELPHIA', 'desde' => '2026-12-01', 'hasta' => '2026-12-22'])
            ->assertOk()->assertJsonPath('data.salidas', 0)->assertJsonPath('data.fuente', null)
            ->assertJsonPath('data.mensaje', 'Se revisaron 2 páginas, pero ninguna publica fechas utilizables. Regístrala a mano con lo que confirme la naviera.');
        $this->assertSame('Philadelphia', $this->consultas[0]['destino']['nombre']);
        $this->assertSame(0, ItinerarioFuente::query()->count());

        $this->salidas = [$this->salida(['nave' => 'Seaspan Glory'])];
        $this->postJson(self::BASE.'/en-linea/destino', ['destino' => 'PHILADELPHIA', 'desde' => '2026-12-01', 'hasta' => '2026-12-22', 'puertos' => ['CLSAI']])
            ->assertOk()->assertJsonPath('data.publicada', true);
        $this->assertSame('En línea · Philadelphia', ItinerarioFuente::query()->sole()->emisor);
        $this->postJson(self::BASE.'/en-linea/destino', ['destino' => 'PHILADELPHIA', 'desde' => '2026-12-01', 'hasta' => '2027-03-01'])
            ->assertUnprocessable()->assertJsonValidationErrors('hasta');

        // Lo que solo viene de páginas de seguimiento de naves queda en revisión.
        $this->salidas = [$this->salida(['nave' => 'Maersk Essex', 'fuente_url' => 'https://www.vesselfinder.com/vessels/details/9395290'])];
        $this->postJson(self::BASE.'/en-linea/nave', ['nave' => 'MAERSK ESSEX', 'fecha' => '2026-12-02'])->assertOk()
            ->assertJsonPath('data.publicada', false)
            ->assertJsonPath('data.fuente.estado', 'borrador')
            ->assertJsonPath('data.mensaje', '1 salida encontrada en páginas de seguimiento de naves: revísala y publícala en Fuentes.');
        $this->assertContains('Fuente de referencia (verificar con la naviera): https://www.vesselfinder.com/vessels/details/9395290',
            ItinerarioFuente::query()->where('emisor', 'En línea · MAERSK ESSEX')->sole()->datos['salidas'][0]['notas']);

        // A mano, campo por campo: con errores no guarda nada y explica qué corregir.
        $manual = [
            'informado_por' => 'Yang Ming por correo', 'nave' => 'ym success', 'viaje' => '049W', 'naviera' => 'Yang Ming',
            'puerto_salida' => 'CLSAI', 'zarpe' => '2026-12-04', 'stacking_desde' => '2026-11-30T08:00', 'stacking_hasta' => '2026-12-03T14:00',
            'corte_documental' => '2026-12-02T12:00', 'destinos' => [['puerto' => 'Philadelphia', 'llegada' => '2026-12-27']],
        ];
        $this->postJson(self::BASE.'/fuentes/manual', [...$manual, 'destinos' => [['puerto' => 'Philadelphia', 'llegada' => '2026-12-01']]])
            ->assertUnprocessable()->assertJsonPath('codigo', 'regla_de_negocio');
        $this->postJson(self::BASE.'/fuentes/manual', [...$manual, 'destinos' => [['puerto' => 'Philadelphia']]])
            ->assertUnprocessable()->assertJsonValidationErrors('destinos.0.llegada');
        $this->postJson(self::BASE.'/fuentes/manual', [...$manual, 'stacking_desde' => '2026-11-30T08:00', 'stacking_hasta' => null])
            ->assertUnprocessable()->assertJsonValidationErrors('stacking_hasta');

        $registrada = $this->postJson(self::BASE.'/fuentes/manual', $manual)->assertCreated()
            ->assertJsonPath('data.publicada', true)
            ->assertJsonPath('data.fuente.origen', 'sin_pdf')
            ->assertJsonPath('data.fuente.estado', 'publicada')
            ->json('data.fuente');
        $salida = ItinerarioSalida::query()->with('arribos')->where('fuente_id', $registrada['id'])->sole();
        $this->assertSame(['YM SUCCESS', '049W', '2026-12-04', 'USPHL'], [$salida->nave, $salida->viaje, $salida->zarpe->toDateString(), $salida->arribos->first()->unlocode]);
        $this->assertSame('2026-12-03T14:00', $salida->ventanas[0]['hasta']);
        $this->assertSame('A mano · YM SUCCESS', ItinerarioFuente::query()->findOrFail($registrada['id'])->emisor);
        $this->getJson(self::BASE.'/fuentes/'.$registrada['id'].'/archivo')->assertOk()->assertHeader('Content-Type', 'application/json');
        $naves = array_column($this->getJson(self::BASE.'/salidas?'.http_build_query(['destino' => 'PHILADELPHIA', 'desde' => '2026-12-01', 'hasta' => '2026-12-22']))
            ->assertOk()->json('data.salidas'), 'nave');
        $this->assertContains('YM SUCCESS', $naves, 'Philadelphia queda establecido con la salida escrita a mano.');

        // Corregirla a mano reemplaza el ingreso anterior de esa nave.
        $this->postJson(self::BASE.'/fuentes/manual', [...$manual, 'zarpe' => '2026-12-05'])->assertCreated();
        $this->assertSame('2026-12-05', ItinerarioSalida::query()->where('vigente', true)->where('nave', 'YM SUCCESS')->sole()->zarpe->toDateString());

        $this->actingAs($this->conPerfil(RolUsuario::Consulta, ['comex.comercial']));
        $this->postJson(self::BASE.'/en-linea/nave', ['nave' => 'KOTA', 'fecha' => '2026-12-02'])->assertForbidden();
        $this->postJson(self::BASE.'/fuentes/manual', ['informado_por' => 'X'])->assertForbidden();
    }
}

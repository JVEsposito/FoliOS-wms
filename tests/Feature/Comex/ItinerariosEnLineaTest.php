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
                        ['type' => 'web_search_result', 'url' => 'https://www.blog-de-naves.com/kota', 'title' => 'Blog no oficial'],
                    ]],
                    ['type' => 'text', 'text' => json_encode(['salidas' => $this->salidas]),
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
            $this->salida(['nave' => 'Inventada', 'fuente_url' => 'https://www.blog-de-naves.com/kota']),
            $this->salida(['nave' => 'Sin zarpe', 'zarpe' => '4 de diciembre']),
        ];
        $respuesta = $this->postJson(self::BASE.'/en-linea/nave', ['nave' => 'kota manzanilla', 'puerto' => 'CLSAI', 'fecha' => '2026-12-02'])
            ->assertOk()
            ->assertJsonPath('data.salidas', 1)
            ->assertJsonPath('data.publicada', true)
            ->assertJsonPath('data.fuentes_web.0.url', 'https://www.hapag-lloyd.com/es/online-business/schedule.html')
            ->assertJsonPath('data.mensaje', '1 salida encontrada en línea y agregada a la base.');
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
            ->assertJsonPath('data.mensaje', 'No se encontraron salidas publicadas en páginas oficiales. Pide el itinerario a la naviera o regístralo a mano.');
        $this->assertSame('Philadelphia', $this->consultas[0]['destino']['nombre']);
        $this->assertSame(0, ItinerarioFuente::query()->count());

        $this->salidas = [$this->salida(['nave' => 'Seaspan Glory'])];
        $this->postJson(self::BASE.'/en-linea/destino', ['destino' => 'PHILADELPHIA', 'desde' => '2026-12-01', 'hasta' => '2026-12-22', 'puertos' => ['CLSAI']])
            ->assertOk()->assertJsonPath('data.publicada', true);
        $this->assertSame('En línea · Philadelphia', ItinerarioFuente::query()->sole()->emisor);
        $this->postJson(self::BASE.'/en-linea/destino', ['destino' => 'PHILADELPHIA', 'desde' => '2026-12-01', 'hasta' => '2027-03-01'])
            ->assertUnprocessable()->assertJsonValidationErrors('hasta');

        // A mano: una fuente vacía en revisión que se completa en el editor y se publica.
        $creada = $this->postJson(self::BASE.'/fuentes/sin-archivo', ['emisor' => 'Naviera por teléfono'])->assertCreated()
            ->assertJsonPath('data.estado', 'borrador')->assertJsonPath('data.origen', 'sin_pdf')->json('data');
        $datos = ['emisor' => 'Naviera por teléfono', 'tipo' => 'itinerario', 'publicado_el' => '2026-12-01', 'salidas' => [[
            'nave' => 'MAERSK BULAN', 'viaje' => '249N', 'puerto_salida' => 'CLVAP', 'zarpe' => '2026-12-06', 'estado' => 'programada', 'navieras' => ['Maersk'],
            'arribos' => [['puerto' => 'Philadelphia', 'unlocode' => 'USPHL', 'llegada' => '2026-12-28']], 'ventanas' => [], 'cortes' => [], 'notas' => [],
        ]]];
        $guardada = $this->putJson(self::BASE.'/fuentes/'.$creada['id'], ['version' => $creada['version'], 'datos' => $datos])->assertOk()->json('data');
        $this->postJson(self::BASE.'/fuentes/'.$creada['id'].'/publicar', ['version' => $guardada['version']])->assertOk()->assertJsonPath('data.estado', 'publicada');
        $this->getJson(self::BASE.'/fuentes/'.$creada['id'].'/archivo')->assertOk()->assertHeader('Content-Type', 'application/json');

        $this->actingAs($this->conPerfil(RolUsuario::Consulta, ['comex.comercial']));
        $this->postJson(self::BASE.'/en-linea/nave', ['nave' => 'KOTA', 'fecha' => '2026-12-02'])->assertForbidden();
        $this->postJson(self::BASE.'/fuentes/sin-archivo', ['emisor' => 'X'])->assertForbidden();
    }
}

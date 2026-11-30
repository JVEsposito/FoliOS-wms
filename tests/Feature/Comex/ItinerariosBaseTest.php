<?php

namespace Tests\Feature\Comex;

use App\Comex\Models\ItinerarioFuente;
use App\Comex\Models\ItinerarioSalida;
use App\Enums\RolUsuario;
use App\Models\LlamadaIaAsistente;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as Solicitud;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Base de itinerarios armada con la transcripción de tres PDF reales de la temporada 2026-2027
 * (itinerario de un operador, itinerario v16 y stacking v15 de otro), consultada el domingo
 * 29-11-2026 a las 09:41. Los emisores están anonimizados.
 */
class ItinerariosBaseTest extends TestCase
{
    use PreparaOperacionComex;
    use RefreshDatabase;

    private const BASE = '/api/comex/comercial/itinerarios';

    private const FIXTURES = __DIR__.'/fixtures/itinerarios/';

    /** @var array<string, array<string, mixed>> lectura simulada de Claude por nombre de archivo */
    private array $lecturas = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararComex();
        Storage::fake('local');
        $this->actingAs($this->administradorComex());
        $this->travelTo(CarbonImmutable::parse('2026-11-29 09:41', 'America/Santiago'));
        config(['asistente.anthropic.api_key' => 'fixture', 'asistente.anthropic.url' => 'https://anthropic.test/messages']);
        Http::fake(['anthropic.test/*' => function (Solicitud $solicitud) {
            preg_match('/Nombre del archivo: (.+)$/', $solicitud['messages'][0]['content'][1]['text'], $m);

            return Http::response([
                'stop_reason' => 'tool_use',
                'usage' => ['input_tokens' => 9000, 'output_tokens' => 12000],
                'content' => [['type' => 'tool_use', 'name' => 'registrar_itinerario', 'input' => $this->lecturas[$m[1]]]],
            ]);
        }]);
    }

    private function fixture(string $nombre): array
    {
        return json_decode((string) file_get_contents(self::FIXTURES.$nombre.'.json'), true, flags: JSON_THROW_ON_ERROR);
    }

    /** Sube un PDF cuya lectura simulada es $lectura. */
    private function subir(string $archivo, array $lectura, int $estado = 201): array
    {
        $this->lecturas[$archivo] = $lectura;
        $pdf = file_get_contents(self::FIXTURES.'itinerario-prueba.pdf')."\n% ".$archivo."\n";

        return $this->post(self::BASE.'/fuentes', ['archivo' => UploadedFile::fake()->createWithContent($archivo, $pdf)], ['Accept' => 'application/json'])
            ->assertStatus($estado)->json('data');
    }

    private function publicar(array $fuente): array
    {
        return $this->postJson(self::BASE.'/fuentes/'.$fuente['id'].'/publicar', ['version' => $fuente['version']])->assertOk()
            ->assertJsonPath('data.estado', 'publicada')->json('data');
    }

    /** Los tres PDF publicados; el año mal escrito del primero se corrige en la revisión. */
    private function publicarTemporada(): void
    {
        $uno = $this->subir('operador-uno.pdf', $this->fixture('operador-uno-itinerario'));
        $this->assertSame('borrador', $uno['estado']);
        $this->assertSame(67, $uno['salidas']);
        $this->assertSame(2, $uno['errores'], 'Hong Kong y Kaohsiung del EVER LUCENT.');
        $error = collect($uno['problemas'])->firstWhere('nivel', 'error');
        $this->assertStringContainsString('Tránsito de 391 días a Hong Kong (zarpe 2026-01-06, arribo 2027-02-01): revisa el año.', $error['mensaje']);
        $this->postJson(self::BASE.'/fuentes/'.$uno['id'].'/publicar', ['version' => $uno['version']])->assertUnprocessable()
            ->assertJsonPath('message', fn (string $m): bool => str_starts_with($m, 'Corrige 2 errores antes de publicar. Fila '.($error['salida'] + 1).' (EVER LUCENT)'));

        $datos = $uno['datos'];
        $datos['salidas'][$error['salida']]['zarpe'] = '2027-01-06';
        $uno = $this->putJson(self::BASE.'/fuentes/'.$uno['id'], ['version' => $uno['version'], 'datos' => $datos])->assertOk()
            ->assertJsonPath('data.errores', 0)->json('data');
        $this->publicar($uno);
        $this->publicar($this->subir('operador-dos-v16.pdf', $this->fixture('operador-dos-itinerario-v16')));
        $this->publicar($this->subir('operador-dos-stacking-v15.pdf', $this->fixture('operador-dos-stacking-v15')));
    }

    public function test_responde_salidas_a_shanghai_con_recepcion_resumen_y_diferencias_entre_fuentes(): void
    {
        $this->publicarTemporada();
        $this->assertSame(3, LlamadaIaAsistente::query()->where('herramienta', 'leer_itinerario_pdf')->count());

        $respuesta = $this->getJson(self::BASE.'/salidas?'.http_build_query(['destino' => 'CNSHA', 'desde' => '2026-11-29', 'hasta' => '2026-12-19']))
            ->assertOk()->assertJsonPath('data.destino.nombre', 'Shanghái')->assertJsonCount(3, 'data.fuentes')->json('data');
        $this->assertSame(
            ['OOCL CHANCAY', 'YM SUCCESS', 'COSCO AMERICA', 'MAERSK ESSEX', 'YM FOUNTAIN', 'OOCL PERU', 'MAERSK EUREKA', 'KOTA CANTIK', 'SEASPAN DEVELOPMENT'],
            array_column($respuesta['salidas'], 'nave'),
        );
        $salidas = collect($respuesta['salidas'])->keyBy('nave');
        $chancay = $salidas['OOCL CHANCAY'];
        $this->assertSame('extra_late', $chancay['recepcion']['estado']);
        $this->assertSame('Extra late abierto hasta el dom 29-nov 15:00.', $chancay['recepcion']['texto']);
        $this->assertSame([], $chancay['discrepancias'], 'El viaje 002W y 0002W es el mismo.');
        $this->assertCount(3, $chancay['fuentes']);
        $this->assertTrue($chancay['cortes'][0]['vencido']);
        $essex = $salidas['MAERSK ESSEX'];
        $this->assertSame('stacking', $essex['recepcion']['estado']);
        $this->assertTrue($essex['recepcion']['estimada']);
        $this->assertSame(['2026-11-26T08:00', '2026-11-29T15:00'], [$essex['ventanas'][0]['desde'], $essex['ventanas'][0]['hasta']]);
        $this->assertSame(['Arribo a Shanghái: 11-ene según OPERADOR UNO itinerario (24-nov); 10-ene según OPERADOR DOS itinerario v16 (23-nov).'], $salidas['KOTA CANTIK']['discrepancias']);
        $this->assertSame('2027-01-11', $salidas['KOTA CANTIK']['arribo_destino']['llegada']);

        $resumen = array_column($respuesta['resumen'], 'texto');
        $this->assertSame([
            '9 salidas con arribo a Shanghái entre el 29-nov y el 19-dic.',
            'Desde San Antonio: 9 salidas; la que llega primero es OOCL CHANCAY (zarpe 30-nov, arribo 23-dic).',
            'Desde Valparaíso: no hay salidas con arribo a Shanghái entre el 29-nov y el 19-dic en las fuentes vigentes.',
            'Desde Valparaíso, Extra Loader · OPERADOR UNO itinerario (24-nov) figura cancelado (semanas 48, 49, 50 y 51).',
            'Sin salidas a Shanghái en el rango desde San Vicente.',
            'Llega primero OOCL CHANCAY desde San Antonio: zarpe 30-nov, arribo 23-dic (23 días).',
            'YM SUCCESS zarpa 1 día después que MAERSK ESSEX y llega 4 días antes (27-dic contra 31-dic).',
            'Reciben carga ahora: OOCL CHANCAY (extra late hasta dom 29-nov 15:00); YM SUCCESS (stacking normal hasta mar 01-dic 21:00, estimado); MAERSK ESSEX (stacking normal hasta dom 29-nov 15:00, estimado).',
            'OOCL CHANCAY todavía recibe carga, pero el corte documental «China» venció el sáb 28-nov 21:00.',
            '1 salida tiene datos distintos entre fuentes (KOTA CANTIK): confírmalos con la naviera antes de reservar.',
        ], $resumen);

        // La búsqueda que falló: solo Valparaíso. Ahora explica por qué no hay y dónde sí.
        $soloValparaiso = $this->getJson(self::BASE.'/salidas?'.http_build_query(['destino' => 'CNSHA', 'desde' => '2026-11-29', 'hasta' => '2026-12-19', 'puertos' => ['CLVAP']]))
            ->assertOk()->assertJsonCount(0, 'data.salidas')->json('data.resumen');
        $this->assertSame([
            ['tipo' => 'clave', 'texto' => 'No hay salidas con arribo a Shanghái desde Valparaíso entre el 29-nov y el 19-dic.'],
            ['tipo' => 'info', 'texto' => 'Desde Valparaíso: no hay salidas con arribo a Shanghái entre el 29-nov y el 19-dic en las fuentes vigentes.'],
            ['tipo' => 'info', 'texto' => 'Desde Valparaíso, Extra Loader · OPERADOR UNO itinerario (24-nov) figura cancelado (semanas 48, 49, 50 y 51).'],
            ['tipo' => 'alerta', 'texto' => 'Desde San Antonio (fuera de los puertos elegidos): 9 salidas; la que llega primero es OOCL CHANCAY (zarpe 30-nov, arribo 23-dic).'],
        ], $soloValparaiso);
    }

    public function test_detecta_naves_y_fechas_distintas_entre_fuentes_y_arma_la_ficha_de_destinos(): void
    {
        $this->publicarTemporada();
        $hongKong = collect($this->getJson(self::BASE.'/salidas?'.http_build_query(['destino' => 'Hong Kong', 'desde' => '2026-11-29', 'hasta' => '2026-12-31']))
            ->assertOk()->json('data.salidas'))->keyBy('nave');
        $this->assertSame('2026-12-02', $hongKong['EVER FOND']['zarpe']);
        $this->assertSame(['Zarpe: 02-dic según OPERADOR UNO itinerario (24-nov), Operador Dos stacking v15 (23-nov); 01-dic según OPERADOR DOS itinerario v16 (23-nov).'], $hongKong['EVER FOND']['discrepancias']);
        $this->assertSame('late', $hongKong['EVER FOND']['recepcion']['estado'], 'Late arrival del domingo según el cuadro de stacking.');
        $this->assertFalse($hongKong['EVER FOND']['recepcion']['estimada']);
        $this->assertContains('Zarpe: 09-dic según OPERADOR UNO itinerario (24-nov); 14-dic según OPERADOR DOS itinerario v16 (23-nov).', $hongKong['TOLEDO TRIUMPH']['discrepancias']);
        $this->assertSame([
            'Zarpe: 25-dic según OPERADOR UNO itinerario (24-nov); 26-dic según OPERADOR DOS itinerario v16 (23-nov).',
            'Arribo a Hong Kong: 17-ene según OPERADOR UNO itinerario (24-nov); 18-ene según OPERADOR DOS itinerario v16 (23-nov).',
        ], $hongKong['ONE SINCERITY']['discrepancias']);
        $this->assertSame('2026-12-04', $hongKong['LIMA EXPRESS']['zarpe']);

        $nansha = collect($this->getJson(self::BASE.'/salidas?'.http_build_query(['destino' => 'CNNSA', 'desde' => '2026-12-20', 'hasta' => '2026-12-22']))
            ->assertOk()->json('data.salidas'));
        $this->assertCount(1, $nansha);
        $this->assertSame('MSC ORIANE', $nansha[0]['nave']);
        $this->assertSame(['Nave: MSC ORIANE según OPERADOR UNO itinerario (24-nov); MSC ARUSHI R según OPERADOR DOS itinerario v16 (23-nov).'], $nansha[0]['discrepancias']);

        $tianjin = collect($this->getJson(self::BASE.'/salidas?'.http_build_query(['destino' => 'CNTXG', 'desde' => '2026-11-29', 'hasta' => '2026-12-08']))
            ->assertOk()->json('data.salidas'))->keyBy('nave');
        $this->assertSame([
            'Zarpe: 30-nov según OPERADOR UNO itinerario (24-nov); 07-dic según OPERADOR DOS itinerario v16 (23-nov).',
            'Arribo a Tianjin Xingang: 23-dic según OPERADOR UNO itinerario (24-nov); 30-dic según OPERADOR DOS itinerario v16 (23-nov).',
        ], $tianjin['CMA CGM GOLD']['discrepancias']);
        $this->assertSame('Zarpe: 07-dic según OPERADOR UNO itinerario (24-nov); 30-nov según OPERADOR DOS itinerario v16 (23-nov).', $tianjin['CMA CGM NEVADA']['discrepancias'][0]);

        $destinos = collect($this->getJson(self::BASE.'/cobertura')->assertOk()->json('data'))->keyBy('clave');
        $this->assertSame(['San Antonio' => 16], $destinos['CNSHA']['puertos_salida']);
        $this->assertSame([23, 28], [$destinos['CNSHA']['transito_min'], $destinos['CNSHA']['transito_max']]);
        $this->assertSame('OOCL CHANCAY', $destinos['CNSHA']['proxima']['nave']);
        $this->assertSame(['San Vicente' => 6, 'Valparaíso' => 6], $destinos['TWKEL']['puertos_salida']);
        $this->assertSame('Keelung', $destinos['TWKEL']['nombre']);

        // Naves para programar embarques: una nave puede salir de dos puertos.
        $naves = collect($this->getJson(self::BASE.'/naves?'.http_build_query(['desde' => '2026-12-01', 'hasta' => '2026-12-05', 'buscar' => 'lima']))
            ->assertOk()->json('data'));
        $this->assertSame([['CLSVE', '2026-12-01'], ['CLVAP', '2026-12-04']], $naves->map(fn (array $n): array => [$n['puerto_salida'], $n['zarpe']])->all());
        $this->assertSame(['Hapag-Lloyd', 'HMM', 'ONE', 'MSC'], $naves[1]['navieras']);
        $this->assertSame('2639W', $naves[1]['viaje']);
        $fond = collect($this->getJson(self::BASE.'/naves?'.http_build_query(['desde' => '2026-12-01', 'hasta' => '2026-12-05']))->assertOk()->json('data'))
            ->firstWhere('nave', 'EVER FOND');
        $this->assertSame('2026-12-02', $fond['zarpe']);
        $this->assertCount(1, $fond['discrepancias']);
        $this->assertArrayHasKey('ventanas', $fond);
        $this->assertArrayHasKey('cortes', $fond);
        $this->assertContains($fond['recepcion']['estado'], ['stacking', 'late', 'extra_late', 'por_abrir', 'entre', 'cerrada', 'zarpo', 'sin_datos']);

        // El calendario y la pantalla de despacho leen las naves sin ver Comex comercial.
        $despacho = $this->conPerfil(RolUsuario::Consulta, ['frigorifico.cargas']);
        $rango = http_build_query(['desde' => '2026-12-01', 'hasta' => '2026-12-05']);
        $this->actingAs($despacho)->getJson(self::BASE.'/naves?'.$rango)->assertForbidden();
        $this->actingAs($despacho)->getJson('/api/comex/despacho/naves?'.$rango)->assertOk()
            ->assertJsonPath('data', fn (array $data): bool => collect($data)->contains('nave', 'EVER FOND'));
        $this->actingAs($this->conPerfil(RolUsuario::Consulta, ['comex.comercial']))->getJson('/api/comex/despacho/naves?'.$rango)->assertForbidden();
        $this->actingAs($this->administradorComex());

        $this->getJson(self::BASE.'/salidas?'.http_build_query(['destino' => 'USLAX', 'desde' => '2026-11-29', 'hasta' => '2026-12-31']))->assertOk()
            ->assertJsonPath('data.resumen.0.texto', fn (string $t): bool => str_starts_with($t, 'Ninguna fuente vigente publica arribos a Los Angeles. Destinos con datos: Busan, Hong Kong,'));
    }

    public function test_version_nueva_reemplaza_la_anterior_y_resume_los_cambios(): void
    {
        $this->publicarTemporada();
        $anterior = ItinerarioFuente::query()->where('emisor', 'OPERADOR UNO')->sole();
        $nueva = $this->fixture('operador-uno-itinerario');
        $nueva['publicado_el'] = '2026-11-28';
        foreach ($nueva['salidas'] as &$salida) {
            if ($salida['nave'] === 'YM SUCCESS') {
                $salida['zarpe'] = '2026-12-05';
            }
            if ($salida['nave'] === 'EVER LUCENT') {
                $salida['zarpe'] = '2027-01-06';
            }
        }
        unset($salida);
        $nueva['salidas'] = array_values(array_filter($nueva['salidas'], fn (array $s): bool => $s['nave'] !== 'MAERSK EMERALD'));
        $publicada = $this->publicar($this->subir('operador-uno-28-11.pdf', $nueva));
        $this->assertSame('reemplazada', $anterior->refresh()->estado);
        $this->assertSame($publicada['id'], $anterior->reemplazada_por_id);
        $this->assertSame(0, ItinerarioSalida::query()->where('fuente_id', $anterior->id)->where('vigente', true)->count());
        $this->assertContains('YM SUCCESS desde CLSAI, zarpe 05-dic: zarpe 04-dic → 05-dic', $publicada['cambios']['modificadas']);
        $this->assertSame(['MAERSK EMERALD desde CLSAI, zarpe 07-ene'], $publicada['cambios']['quitadas']);
        $this->assertSame([], $publicada['cambios']['nuevas']);

        $vieja = $this->fixture('operador-uno-itinerario');
        $vieja['publicado_el'] = '2026-11-20';
        $vieja['salidas'] = array_values(array_filter($vieja['salidas'], fn (array $s): bool => $s['nave'] !== 'EVER LUCENT'));
        $fuenteVieja = $this->subir('operador-uno-20-11.pdf', $vieja);
        $this->postJson(self::BASE.'/fuentes/'.$fuenteVieja['id'].'/publicar', ['version' => $fuenteVieja['version']])->assertUnprocessable()
            ->assertJsonPath('message', 'Ya está publicada una versión posterior de OPERADOR UNO (OPERADOR UNO itinerario (28-nov)). Descarta esta o retira la otra primero.');

        $this->postJson(self::BASE.'/fuentes/'.$publicada['id'].'/baja', ['version' => $publicada['version'], 'motivo' => 'Documento enviado por error'])->assertOk()
            ->assertJsonPath('data.estado', 'retirada');
        $naves = array_column($this->getJson(self::BASE.'/salidas?'.http_build_query(['destino' => 'CNSHA', 'desde' => '2026-11-29', 'hasta' => '2026-12-19']))->json('data.salidas'), 'nave');
        $this->assertNotContains('MAERSK ESSEX', $naves, 'Maersk solo venía en la fuente retirada.');
        $this->assertContains('YM SUCCESS', $naves);
    }

    public function test_servicios_miden_puntualidad_y_frescura_y_la_planta_revela_naves_sin_itinerario(): void
    {
        $this->publicarTemporada();
        $nueva = $this->fixture('operador-uno-itinerario');
        $nueva['publicado_el'] = '2026-11-28';
        foreach ($nueva['salidas'] as &$salida) {
            if ($salida['nave'] === 'YM SUCCESS') {
                $salida['zarpe'] = '2026-12-05';
            }
            if ($salida['nave'] === 'EVER LUCENT') {
                $salida['zarpe'] = '2027-01-06';
            }
        }
        unset($salida);
        $this->publicar($this->subir('operador-uno-28-11.pdf', $nueva));

        $cliente = $this->clienteOperacion('Exportadora Planta');
        $this->embarque($cliente, '2026-12-03', atributos: ['nave_vuelo' => 'Ym Success']);
        $this->embarque($cliente, '2026-12-04', atributos: ['nave_vuelo' => 'YM SUCCESS']);
        $this->embarque($cliente, '2026-12-06', atributos: ['nave_vuelo' => 'NAVE FANTASMA']);
        $this->embarque($cliente, '2026-12-06', 'aereo', atributos: ['nave_vuelo' => 'LA 600']);

        $datos = $this->getJson(self::BASE.'/servicios')->assertOk()->json('data');
        $this->assertNotEmpty($datos['servicios']);
        foreach ($datos['servicios'] as $servicio) {
            $this->assertContains($servicio['estado_datos'], ['sin_datos', 'por_vencer', 'antigua', 'al_dia']);
            $this->assertNotSame('', $servicio['estado_datos_texto']);
        }
        $this->assertSame(['NAVE FANTASMA'], array_column($datos['planta']['sin_itinerario'], 'nave'), 'El embarque aéreo no cuenta como nave.');
        $ym = collect($datos['planta']['confirmadas'])->firstWhere('nave', 'YM SUCCESS');
        $this->assertSame(2, $ym['embarques']);
        $vista = collect($this->getJson(self::BASE.'/naves?'.http_build_query(['desde' => '2026-12-01', 'hasta' => '2026-12-10', 'buscar' => 'ym success']))->json('data'))->first();
        $this->assertSame($vista['zarpe'], $ym['zarpe'], 'La planta usa la misma vista fusionada que la base.');

        // Pasados los zarpes, la salida publicada dos veces queda medida: se corrió un día.
        $this->travelTo(CarbonImmutable::parse('2026-12-20 10:00', 'America/Santiago'));
        $servicios = collect($this->getJson(self::BASE.'/servicios')->assertOk()->json('data.servicios'));
        $medido = $servicios->first(fn (array $s): bool => collect($s['puntualidad']['ultimos_cambios'])->contains('nave', 'YM SUCCESS'));
        $this->assertNotNull($medido, 'El cambio de zarpe del YM SUCCESS se mide en su servicio.');
        $cambio = collect($medido['puntualidad']['ultimos_cambios'])->firstWhere('nave', 'YM SUCCESS');
        $this->assertSame(['2026-12-04', '2026-12-05', 1], [$cambio['zarpe_anunciado'], $cambio['zarpe_final'], $cambio['atraso']]);
        $this->assertGreaterThanOrEqual(1, $medido['puntualidad']['a_tiempo'], 'Un día de diferencia está dentro de la tolerancia.');
        $this->assertTrue($servicios->contains(fn (array $s): bool => in_array($s['estado_datos'], ['por_vencer', 'sin_datos', 'antigua'], true)));

        $this->actingAs($this->conPerfil(RolUsuario::Consulta, ['frigorifico.cargas']))->getJson(self::BASE.'/servicios')->assertForbidden();
    }

    public function test_sin_lectura_se_ingresa_a_mano_el_mismo_pdf_no_se_duplica_y_consulta_no_gestiona(): void
    {
        config(['asistente.anthropic.api_key' => null]);
        $fuente = $this->subir('manual.pdf', []);
        $this->assertSame('sin_lectura', $fuente['estado']);
        $this->assertStringStartsWith('La lectura automática requiere la conexión Anthropic', $fuente['lectura']['error']);
        Http::assertNothingSent();
        $this->assertSame($fuente['id'], $this->subir('manual.pdf', [], 200)['id']);

        $datos = ['emisor' => 'Naviera directa', 'tipo' => 'itinerario', 'publicado_el' => '2026-11-29', 'salidas' => [[
            'nave' => 'Nave manual (PIL)', 'viaje' => 'Viaje 12W', 'puerto_salida' => 'San Antonio', 'zarpe' => '2026-12-05', 'estado' => 'programada',
            'navieras' => ['PIL'], 'arribos' => [['puerto' => 'Ningbo', 'llegada' => '2026-12-30']],
        ]]];
        $fuente = $this->putJson(self::BASE.'/fuentes/'.$fuente['id'], ['version' => $fuente['version'], 'datos' => $datos])->assertOk()
            ->assertJsonPath('data.estado', 'borrador')->assertJsonPath('data.errores', 0)
            ->assertJsonPath('data.datos.salidas.0.nave', 'NAVE MANUAL')->assertJsonPath('data.datos.salidas.0.viaje', '12W')
            ->assertJsonPath('data.datos.salidas.0.puerto_salida', 'CLSAI')->assertJsonPath('data.datos.salidas.0.arribos.0.unlocode', 'CNNGB')->json('data');
        $this->putJson(self::BASE.'/fuentes/'.$fuente['id'], ['version' => $fuente['version'] - 1, 'datos' => $datos])->assertConflict();
        $this->publicar($fuente);

        $this->actingAs($this->conPerfil(RolUsuario::Consulta, ['comex.comercial']));
        $this->getJson(self::BASE.'/salidas?'.http_build_query(['destino' => 'CNNGB', 'desde' => '2026-11-29', 'hasta' => '2026-12-19']))->assertOk()
            ->assertJsonPath('data.salidas.0.nave', 'NAVE MANUAL')
            ->assertJsonPath('data.salidas.0.recepcion.texto', 'Stacking por confirmar con la naviera.');
        $this->getJson(self::BASE.'/fuentes')->assertOk()->assertJsonPath('data.data.0.estado', 'publicada');
        $this->post(self::BASE.'/fuentes', ['archivo' => UploadedFile::fake()->createWithContent('otro.pdf', 'x')], ['Accept' => 'application/json'])->assertForbidden();
    }
}

<?php

namespace Tests\Feature\Api;

use App\Enums\CondicionTermicaFolio;
use App\Enums\EstadoOperacionalFolio;
use App\Enums\HabilitacionAlmacenamientoFolio;
use App\Enums\RolUsuario;
use App\Models\Folio;
use App\Models\PartidaNacionalPt;
use App\Models\ReingresoFolioCamara;
use App\Models\Repaletizaje;
use App\Models\UbicacionActual;
use App\Models\User;
use App\Services\Consultas\ServicioExpedienteFolio;
use App\Services\Validacion\ServicioRepaletizaje;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\PreparaDespachoFrigorifico;
use Tests\TestCase;

/**
 * Una partida separada para mercado nacional que no sale vuelve a exportación con motivo: con su
 * número si el folio estaba agotado; como folio nuevo si quedaban cajas del original en planta.
 */
class DevolucionPartidaNacionalPtApiTest extends TestCase
{
    use PreparaDespachoFrigorifico, RefreshDatabase;

    private const API = '/api/despacho-nacional-pt';

    private const MOTIVO = 'El cliente nacional no tomó la partida.';

    public function test_devuelve_folio_completo_con_su_numero_a_la_bandeja_de_reingreso(): void
    {
        $ctx = $this->crearContextoFrio(1, 'DVC');
        [$folio] = $ctx['folios'];
        $folio->update(['datos_externos' => ['cantidad_cajas' => 20, 'csg' => '1003']]);
        $this->withToken($ctx['tokenOficina']);
        $partida = $this->separar($folio, 20);
        $this->assertSame($folio->id, $partida['folio_id']);

        $this->devolver($partida['id'])
            ->assertOk()
            ->assertJsonPath('data.devuelta.motivo', self::MOTIVO)
            ->assertJsonPath('data.devuelta.folio', $folio->numero_folio);

        $folio->refresh();
        $this->assertTrue($folio->activo);
        $this->assertSame(EstadoOperacionalFolio::PendienteUbicacion, $folio->estado_operacional);
        $this->assertSame(HabilitacionAlmacenamientoFolio::Habilitado, $folio->habilitacion_almacenamiento);
        $reingreso = ReingresoFolioCamara::query()->where('folio_id', $folio->id)->sole();
        $this->assertSame('devolucion_nacional', $reingreso->origen->value);
        $this->assertSame(self::MOTIVO, $reingreso->motivo);
        $guardada = PartidaNacionalPt::findOrFail($partida['id']);
        $this->assertNotNull($guardada->devuelta_at);
        $this->assertSame($folio->id, $guardada->folio_devuelto_id);
        $this->getJson(self::API)->assertOk()->assertJsonPath('meta.total', 0)->assertJsonPath('resumen.cajas_pendientes', 0);
        $this->getJson(self::API.'?estado=devuelta')->assertOk()->assertJsonPath('meta.total', 1);

        // Una partida devuelta ya no puede salir a mercado nacional.
        $this->postJson(self::API.'/despachos', ['operacion_id' => (string) Str::uuid(), 'partidas' => [$partida['id']],
            'guia' => '00777', 'destinatario' => 'Mercado Central', 'patente' => 'abcd12', 'confirmado' => true])->assertConflict();
        $this->assertSame(EstadoOperacionalFolio::PendienteUbicacion, $folio->refresh()->estado_operacional);
    }

    public function test_un_folio_devuelto_completo_se_puede_volver_a_separar(): void
    {
        $ctx = $this->crearContextoFrio(1, 'DVR');
        [$folio] = $ctx['folios'];
        $folio->update(['datos_externos' => ['cantidad_cajas' => 20, 'csg' => '1003']]);
        $this->withToken($ctx['tokenOficina']);
        $primera = $this->separar($folio, 20);
        $this->devolver($primera['id'])->assertOk();
        $this->ubicarDeVuelta($ctx, $folio->refresh());

        $segunda = $this->separar($folio->refresh(), 20);

        $this->assertNotSame($primera['id'], $segunda['id']);
        $this->assertSame(2, PartidaNacionalPt::query()->where('folio_id', $folio->id)->count());
        $this->getJson(self::API)->assertOk()->assertJsonPath('meta.total', 1);
    }

    public function test_devuelve_separacion_parcial_como_folio_nuevo_sin_tocar_el_original(): void
    {
        $ctx = $this->crearContextoFrio(1, 'DVP');
        $original = $this->folioMixto($ctx['folios'][0]);
        $ubicacion = $original->ubicacionActual()->firstOrFail()->posicion_id;
        $this->withToken($ctx['tokenOficina']);
        $partida = $this->separar($original, 12, '1002');
        $mn = Folio::findOrFail($partida['folio_id']);

        $this->devolver($partida['id'], ['numero_folio' => 'nuevo-01'])
            ->assertOk()
            ->assertJsonPath('data.devuelta.folio', 'NUEVO-01');

        $original->refresh();
        $this->assertSame(88, $original->datos_externos['cantidad_cajas']);
        $this->assertSame($ubicacion, $original->ubicacionActual->posicion_id);
        $nuevo = Folio::query()->where('numero_folio', 'NUEVO-01')->sole();
        $this->assertTrue($nuevo->activo);
        $this->assertSame(12, $nuevo->datos_externos['cantidad_cajas']);
        $this->assertSame('1002', $nuevo->datos_externos['composicion'][0]['csg']);
        $this->assertSame(EstadoOperacionalFolio::PendienteUbicacion, $nuevo->estado_operacional);
        $this->assertFalse($mn->refresh()->activo);
        $this->assertSame('cambio_folio', Repaletizaje::query()->where('folio_resultante_id', $nuevo->id)->sole()->modalidad);
        $this->assertSame(1, ReingresoFolioCamara::query()->where('folio_id', $nuevo->id)->where('origen', 'devolucion_nacional')->count());

        // La trazabilidad del folio nuevo y la del original cuentan la devolución con su motivo.
        foreach ([$nuevo, $original] as $folio) {
            $evento = collect(app(ServicioExpedienteFolio::class)->obtener($folio)['timeline'])
                ->firstWhere('titulo', 'Devuelta de mercado nacional');
            $this->assertNotNull($evento, $folio->numero_folio);
            $this->assertSame(self::MOTIVO, $evento['descripcion']);
            $this->assertSame('NUEVO-01', $evento['meta']['Folio devuelto']);
        }
    }

    public function test_parcial_exige_numero_nuevo_y_rechaza_uno_existente(): void
    {
        $ctx = $this->crearContextoFrio(1, 'DVN');
        $original = $this->folioMixto($ctx['folios'][0]);
        $this->withToken($ctx['tokenOficina']);
        $partida = $this->separar($original, 12, '1002');

        $this->devolver($partida['id'])->assertUnprocessable();
        $this->devolver($partida['id'], ['numero_folio' => $original->numero_folio])->assertStatus(409);

        $this->assertNull(PartidaNacionalPt::findOrFail($partida['id'])->devuelta_at);
        $this->assertSame(0, ReingresoFolioCamara::count());
    }

    public function test_completa_rechaza_numero_nuevo(): void
    {
        $ctx = $this->crearContextoFrio(1, 'DVX');
        [$folio] = $ctx['folios'];
        $folio->update(['datos_externos' => ['cantidad_cajas' => 20, 'csg' => '1003']]);
        $this->withToken($ctx['tokenOficina']);
        $partida = $this->separar($folio, 20);

        $this->devolver($partida['id'], ['numero_folio' => 'OTRO-01'])->assertUnprocessable();
        $this->assertNull(PartidaNacionalPt::findOrFail($partida['id'])->devuelta_at);
    }

    public function test_reintento_con_el_mismo_uuid_no_duplica_y_contenido_distinto_da_409(): void
    {
        $ctx = $this->crearContextoFrio(1, 'DVU');
        $original = $this->folioMixto($ctx['folios'][0]);
        $this->withToken($ctx['tokenOficina']);
        $partida = $this->separar($original, 12, '1002');
        $datos = ['operacion_id' => (string) Str::uuid(), 'numero_folio' => 'NUEVO-02'];

        $this->devolver($partida['id'], $datos)->assertOk();
        $this->devolver($partida['id'], $datos)->assertOk()->assertJsonPath('data.devuelta.folio', 'NUEVO-02');
        $this->devolver($partida['id'], [...$datos, 'motivo' => 'Otro motivo distinto del primero.'])->assertConflict();
        $this->devolver($partida['id'], ['numero_folio' => 'NUEVO-03'])->assertUnprocessable();

        $this->assertSame(1, Folio::query()->where('numero_folio', 'NUEVO-02')->count());
        $this->assertSame(0, Folio::query()->where('numero_folio', 'NUEVO-03')->count());
        $this->assertSame(1, ReingresoFolioCamara::count());
    }

    public function test_no_devuelve_partida_de_otra_temporada(): void
    {
        $ctx = $this->crearContextoFrio(1, 'DVT');
        $original = $this->folioMixto($ctx['folios'][0]);
        $this->withToken($ctx['tokenOficina']);
        $partida = $this->separar($original, 12, '1002');
        $this->crearTemporadaActivaPrueba(['codigo' => 'TEMP-SIGUIENTE', 'nombre' => 'Temporada siguiente',
            'fecha_inicio' => now()->addYear()->toDateString(), 'fecha_termino' => now()->addYears(2)->toDateString()]);

        $this->devolver($partida['id'], ['operacion_id' => (string) Str::uuid(), 'numero_folio' => 'NUEVO-TMP'])
            ->assertConflict()->assertJsonPath('codigo', 'temporada_no_activa');
        $this->assertSame(0, Folio::query()->where('numero_folio', 'NUEVO-TMP')->count());
    }

    public function test_no_devuelve_partida_despachada_ni_sin_permiso(): void
    {
        $ctx = $this->crearContextoFrio(2, 'DVD');
        [$despachado, $otro] = $ctx['folios'];
        $despachado->update(['datos_externos' => ['cantidad_cajas' => 20, 'csg' => '1003']]);
        $otro->update(['datos_externos' => ['cantidad_cajas' => 10, 'csg' => '1004']]);
        $this->withToken($ctx['tokenOficina']);
        $salida = $this->separar($despachado, 20);
        $this->postJson(self::API.'/despachos', ['operacion_id' => (string) Str::uuid(), 'partidas' => [$salida['id']],
            'guia' => '00999', 'destinatario' => 'Mercado Central', 'patente' => 'abcd12', 'confirmado' => true])->assertCreated();

        $this->devolver($salida['id'])->assertUnprocessable();

        $pendiente = $this->separar($otro, 10);
        $consulta = User::factory()->create(['rol' => RolUsuario::Consulta, 'activo' => true]);
        $this->withToken($consulta->createToken('oficina', ['oficina'])->plainTextToken);
        $this->devolver($pendiente['id'])->assertForbidden();
        $this->assertSame(0, ReingresoFolioCamara::count());
    }

    public function test_folio_completo_pendiente_de_prefrio_vuelve_pendiente_de_prefrio(): void
    {
        $ctx = $this->crearContextoFrio(1, 'DVF');
        [$folio] = $ctx['folios'];
        $folio->update(['datos_externos' => ['cantidad_cajas' => 20, 'csg' => '1003']]);
        $this->withToken($ctx['tokenOficina']);
        $partida = $this->separar($folio, 20);
        $folio->refresh()->update(['condicion_termica' => CondicionTermicaFolio::PendientePrefrio]);

        $this->devolver($partida['id'])->assertOk();

        $folio->refresh();
        $this->assertSame(EstadoOperacionalFolio::PendientePrefrio, $folio->estado_operacional);
        $this->assertSame(HabilitacionAlmacenamientoFolio::NoHabilitado, $folio->habilitacion_almacenamiento);
    }

    /** El camarero ubica el pallet devuelto: vuelve a cámara y queda disponible. */
    private function ubicarDeVuelta(array $ctx, Folio $folio): void
    {
        $posicion = $ctx['camara']->posiciones()->whereDoesntHave('ubicacionActual')->orderBy('banda')->orderBy('posicion')->firstOrFail();
        UbicacionActual::create(['folio_id' => $folio->id, 'camara_id' => $ctx['camara']->id, 'posicion_id' => $posicion->id, 'ubicado_at' => now()]);
        $folio->update(['estado_operacional' => EstadoOperacionalFolio::Disponible]);
        ReingresoFolioCamara::query()->where('folio_pendiente_id', $folio->id)
            ->update(['estado' => 'ubicado', 'folio_pendiente_id' => null, 'camara_ubicacion_id' => $ctx['camara']->id, 'ubicado_at' => now()]);
    }

    private function folioMixto(Folio $folio): Folio
    {
        $folio->update(['datos_externos' => ['cantidad_cajas' => 100, 'composicion' => [
            ['csg' => '1001', 'cantidad_cajas' => 60, 'fecha_embalaje' => '2026-11-19'],
            ['csg' => '1002', 'cantidad_cajas' => 40, 'fecha_embalaje' => '2026-11-20'],
        ]]]);

        return $folio->refresh();
    }

    /** @return array<string, mixed> */
    private function separar(Folio $folio, int $cajas, ?string $csg = null): array
    {
        $linea = collect(app(ServicioRepaletizaje::class)->composicionFolio($folio))
            ->first(fn (array $linea): bool => $csg === null || $linea['csg'] === $csg);

        return $this->postJson(self::API.'/partidas', [
            'operacion_id' => (string) Str::uuid(), 'folio_id' => $folio->id,
            'cajas_esperadas' => $folio->datos_externos['cantidad_cajas'],
            'composicion' => [['clave' => $linea['clave'], 'cajas' => $cajas]],
            'motivo' => 'Reclasificación a mercado nacional', 'confirmado' => true,
        ])->assertCreated()->json('data');
    }

    /** @param  array<string, mixed>  $datos */
    private function devolver(string $partidaId, array $datos = []): TestResponse
    {
        return $this->postJson(self::API."/partidas/{$partidaId}/devolver", [
            'operacion_id' => (string) Str::uuid(),
            'motivo' => self::MOTIVO,
            ...$datos,
        ]);
    }
}

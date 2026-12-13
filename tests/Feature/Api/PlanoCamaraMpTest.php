<?php

namespace Tests\Feature\Api;

use App\Enums\ContenidoCamara;
use App\Enums\RolUsuario;
use App\Models\Camara;
use App\Models\Cliente;
use App\Models\EntregaFrutaProceso;
use App\Models\EventoLoteMateriaPrima;
use App\Models\LoteMateriaPrima;
use App\Models\OcupacionColumnaMp;
use App\Models\Posicion;
use App\Models\RecepcionRomana;
use App\Models\User;
use App\Services\Autorizacion\CatalogoModulosAcceso;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Concerns\PreparaInspeccionesEnvases;
use Tests\Concerns\PreparaLotesMpEnCamara;
use Tests\TestCase;

/**
 * Plano de estiba de cámaras MP: columnas de bins con altura máxima, bandas sin pasillos que se cargan desde el
 * fondo (posición 1) hacia el frente (posición más alta), apilamiento solo entre lotes del mismo cliente.
 */
class PlanoCamaraMpTest extends TestCase
{
    use PreparaInspeccionesEnvases, PreparaLotesMpEnCamara, RefreshDatabase;

    private Camara $camara;

    private Cliente $clienteX;

    private Cliente $clienteY;

    private User $camarero;

    protected function setUp(): void
    {
        parent::setUp();
        // Dos bandas de 4 columnas, altura 8 bins.
        $this->camara = Camara::create(['codigo' => 'MP-PLANO', 'nombre' => 'Cámara MP plano', 'tipo' => 'almacenaje',
            'contenido' => ContenidoCamara::MateriaPrima, 'cantidad_bandas' => 2, 'posiciones_por_banda' => 4,
            'cantidad_niveles' => 1, 'altura_maxima_bins' => 8]);
        foreach ([1, 2] as $banda) {
            foreach ([1, 2, 3, 4] as $posicion) {
                Posicion::create(['camara_id' => $this->camara->id, 'banda' => $banda, 'posicion' => $posicion, 'nivel' => 1,
                    'etiqueta' => sprintf('B%02d-P%02d', $banda, $posicion), 'estado' => 'activa']);
            }
        }
        $this->clienteX = Cliente::create(['codigo' => 'CLI-X', 'nombre' => 'Cliente X', 'activo' => true]);
        $this->clienteY = Cliente::create(['codigo' => 'CLI-Y', 'nombre' => 'Cliente Y', 'activo' => true]);
        $this->camarero = User::factory()->create(['rol' => RolUsuario::CamareroFrio, 'activo' => true]);
    }

    public function test_ubica_un_lote_y_el_plano_muestra_las_pilas_y_su_visibilidad(): void
    {
        $a = $this->lote('A', 20, $this->clienteX);

        $this->ubicar($a, [[1, 1, 8], [1, 2, 8], [1, 3, 4]])->assertOk()
            ->assertJsonPath('data.camara.altura_maxima_bins', 8);

        $plano = $this->actingAs($this->camarero, 'sanctum')->getJson("/api/materia-prima/camaras/{$this->camara->id}/plano")->assertOk()->json('data');
        $banda = collect($plano['bandas'])->firstWhere('numero', 1);
        $this->assertSame([8, 8, 4, 0], array_column($banda['columnas'], 'ocupados'));
        $this->assertSame([0, 0, 4, 8], array_column($banda['columnas'], 'libres'));
        $this->assertSame('L-A', $banda['columnas'][2]['pila'][0]['numero_lote']);
        $this->assertTrue($banda['columnas'][2]['frente']);
        $lote = collect($plano['lotes'])->firstWhere('numero_lote', 'L-A');
        $this->assertSame(['ubicados' => 20, 'sin_ubicar' => 0, 'visible' => true, 'tapado_por' => []],
            array_intersect_key($lote, array_flip(['ubicados', 'sin_ubicar', 'visible', 'tapado_por'])));
        $this->assertSame(1, EventoLoteMateriaPrima::where('lote_materia_prima_id', $a['id'])->where('tipo', 'ubicado_en_plano')->count());
    }

    public function test_sugiere_completar_la_banda_del_mismo_cliente_y_una_banda_vacia_para_otro(): void
    {
        $a = $this->lote('A', 20, $this->clienteX);
        $b = $this->lote('B', 12, $this->clienteX);
        $c = $this->lote('C', 10, $this->clienteY);
        $this->ubicar($a, [[1, 1, 8], [1, 2, 8], [1, 3, 4]])->assertOk();

        // Mismo cliente: completa la columna del frente y sigue hacia el frente; tapar a su propio lote no pide confirmación.
        $this->actingAs($this->camarero, 'sanctum')->getJson("/api/materia-prima/lotes/{$b['id']}/sugerencia-ubicacion")->assertOk()
            ->assertJsonPath('data.columnas', [['posicion_id' => $this->columna(1, 3), 'banda' => 1, 'posicion' => 3, 'bins' => 4],
                ['posicion_id' => $this->columna(1, 4), 'banda' => 1, 'posicion' => 4, 'bins' => 8]])
            ->assertJsonPath('data.completa', true)
            ->assertJsonPath('data.exige_confirmacion', false)
            ->assertJsonPath('data.tapa.0.numero_lote', 'L-A');
        // Otro cliente: banda vacía, desde el fondo.
        $this->getJson("/api/materia-prima/lotes/{$c['id']}/sugerencia-ubicacion")->assertOk()
            ->assertJsonPath('data.columnas', [['posicion_id' => $this->columna(2, 1), 'banda' => 2, 'posicion' => 1, 'bins' => 8],
                ['posicion_id' => $this->columna(2, 2), 'banda' => 2, 'posicion' => 2, 'bins' => 2]])
            ->assertJsonPath('data.tapa', []);
    }

    public function test_un_lote_que_no_cabe_en_la_banda_continua_en_la_contigua(): void
    {
        $a = $this->lote('A', 40, $this->clienteX);

        $this->actingAs($this->camarero, 'sanctum')->getJson("/api/materia-prima/lotes/{$a['id']}/sugerencia-ubicacion")->assertOk()
            ->assertJsonPath('data.completa', true)
            ->assertJsonCount(5, 'data.columnas')
            ->assertJsonPath('data.columnas.4', ['posicion_id' => $this->columna(2, 1), 'banda' => 2, 'posicion' => 1, 'bins' => 8]);
    }

    public function test_rechaza_detras_de_otro_lote_sobre_otro_cliente_sobre_la_altura_y_mas_bins_de_los_que_tiene(): void
    {
        $a = $this->lote('A', 20, $this->clienteX);
        $b = $this->lote('B', 12, $this->clienteX);
        $c = $this->lote('C', 10, $this->clienteY);
        $this->ubicar($a, [[1, 1, 8], [1, 2, 8], [1, 3, 4]])->assertOk();

        $this->ubicar($b, [[1, 2, 4]])->assertUnprocessable()
            ->assertJsonPath('errors.columnas.0', 'B01-P02 está detrás de L-A: no se puede alcanzar sin mover ese lote.');
        $this->ubicar($c, [[1, 3, 4]])->assertUnprocessable()
            ->assertJsonPath('errors.columnas.0', 'B01-P03 tiene bins de Cliente X: solo se apilan lotes del mismo cliente.');
        $this->ubicar($b, [[1, 3, 5]])->assertUnprocessable()
            ->assertJsonPath('errors.columnas.0', 'B01-P03 admite 4 bins más (altura máxima 8).');
        $this->ubicar($b, [[2, 1, 8], [2, 2, 5]])->assertUnprocessable()
            ->assertJsonPath('errors.columnas.0', 'El lote tiene 12 bins sin ubicar; indicaste 13.');
        $this->assertSame(3, OcupacionColumnaMp::count());
    }

    public function test_tapar_lotes_de_otro_cliente_exige_confirmacion(): void
    {
        $a = $this->lote('A', 20, $this->clienteX);
        $c = $this->lote('C', 8, $this->clienteY);
        $this->ubicar($a, [[1, 1, 8], [1, 2, 8], [1, 3, 4]])->assertOk();

        $this->ubicar($c, [[1, 4, 8]])->assertConflict()
            ->assertJsonPath('message', 'Esta ubicación tapa L-A (Cliente X). Confirma para continuar.');
        $this->assertSame(0, OcupacionColumnaMp::where('lote_materia_prima_id', $c['id'])->count());

        $this->ubicar($c, [[1, 4, 8]], confirmar: true)->assertOk();
        $lote = collect($this->getJson("/api/materia-prima/camaras/{$this->camara->id}/plano")->json('data.lotes'))->firstWhere('numero_lote', 'L-A');
        $this->assertFalse($lote['visible']);
        $this->assertSame(['L-C'], $lote['tapado_por']);
    }

    public function test_reubicar_mueve_el_lote_completo_y_el_reintento_no_duplica(): void
    {
        $a = $this->lote('A', 20, $this->clienteX);
        $operacion = (string) Str::uuid();
        $this->ubicar($a, [[1, 1, 8], [1, 2, 8], [1, 3, 4]], operacion: $operacion)->assertOk();
        $this->ubicar($a, [[1, 1, 8], [1, 2, 8], [1, 3, 4]], operacion: $operacion)->assertOk();
        $this->ubicar($a, [[1, 1, 8], [1, 2, 8], [1, 3, 3]], operacion: $operacion)->assertConflict();
        $this->assertSame(3, OcupacionColumnaMp::count());

        $this->actingAs($this->camarero, 'sanctum')->postJson("/api/materia-prima/lotes/{$a['id']}/reubicar", [
            'operacion_id' => (string) Str::uuid(),
            'columnas' => [['posicion_id' => $this->columna(2, 1), 'bins' => 8], ['posicion_id' => $this->columna(2, 2), 'bins' => 8],
                ['posicion_id' => $this->columna(2, 3), 'bins' => 4]],
        ])->assertOk();
        $this->assertEqualsCanonicalizing([$this->columna(2, 1), $this->columna(2, 2), $this->columna(2, 3)], OcupacionColumnaMp::pluck('posicion_id')->all());
        $this->assertSame(1, EventoLoteMateriaPrima::where('lote_materia_prima_id', $a['id'])->where('tipo', 'reubicado_en_plano')->count());
    }

    public function test_permisos_del_plano(): void
    {
        $a = $this->lote('A', 8, $this->clienteX);
        $validador = User::factory()->create(['rol' => RolUsuario::Validador, 'activo' => true]);
        $digitador = User::factory()->create(['rol' => RolUsuario::DigitadorMateriaPrima, 'activo' => true]);

        $this->actingAs($validador, 'sanctum')->getJson("/api/materia-prima/camaras/{$this->camara->id}/plano")->assertForbidden();
        $this->postJson("/api/materia-prima/lotes/{$a['id']}/ubicar", ['operacion_id' => (string) Str::uuid(),
            'columnas' => [['posicion_id' => $this->columna(1, 1), 'bins' => 8]]])->assertForbidden();
        $this->actingAs($digitador, 'sanctum')->postJson("/api/materia-prima/lotes/{$a['id']}/ubicar", ['operacion_id' => (string) Str::uuid(),
            'columnas' => [['posicion_id' => $this->columna(1, 1), 'bins' => 8]]])->assertOk();
    }

    public function test_camara_sin_altura_no_tiene_plano_y_la_altura_no_baja_de_la_pila_mas_alta(): void
    {
        $a = $this->lote('A', 8, $this->clienteX);
        $this->ubicar($a, [[2, 1, 8]])->assertOk();
        $admin = User::factory()->create(['rol' => RolUsuario::Administrador, 'activo' => true]);
        $base = ['nombre' => 'Cámara MP plano', 'tipo' => 'almacenaje', 'contenido' => 'materia_prima', 'estado' => 'activa',
            'bandas' => 2, 'posiciones_por_banda' => 4, 'niveles' => 1];

        $this->actingAs($admin, 'sanctum')->putJson("/api/configuracion/camaras/{$this->camara->id}", [...$base, 'altura_maxima_bins' => 6])
            ->assertUnprocessable()->assertJsonPath('message', 'La altura no puede quedar bajo 8 bins: B02-P01 ya tiene 8.');
        $this->putJson("/api/configuracion/camaras/{$this->camara->id}", [...$base, 'altura_maxima_bins' => 10])->assertOk()
            ->assertJsonPath('data.dimensiones.altura_maxima_bins', 10);
        $this->putJson("/api/configuracion/camaras/{$this->camara->id}", [...$base, 'bandas' => 1, 'altura_maxima_bins' => 10])->assertUnprocessable()
            ->assertJsonPath('message', 'No se puede retirar B02-P01: tiene bins de lotes MP.');

        $sinAltura = Camara::create(['codigo' => 'MP-SIN', 'nombre' => 'MP sin altura', 'tipo' => 'almacenaje',
            'contenido' => ContenidoCamara::MateriaPrima, 'cantidad_bandas' => 1, 'posiciones_por_banda' => 1, 'cantidad_niveles' => 1]);
        $this->getJson("/api/materia-prima/camaras/{$sinAltura->id}/plano")->assertOk()
            ->assertJsonPath('data.configurado', false)->assertJsonPath('data.bandas', []);
    }

    public function test_entrega_a_proceso_descuenta_desde_el_frente_y_anularla_deja_los_bins_sin_ubicar(): void
    {
        $a = $this->lote('A', 20, $this->clienteX);
        $this->ubicar($a, [[1, 1, 8], [1, 2, 8], [1, 3, 4]])->assertOk();
        $admin = User::factory()->create(['rol' => RolUsuario::Administrador, 'activo' => true]);

        $entrega = $this->actingAs($admin, 'sanctum')->postJson("/api/materia-prima/fruta-proceso/lotes/{$a['id']}/entregas", [
            'operacion_id' => (string) Str::uuid(), 'camara_origen_id' => $this->camara->id, 'cantidad_envases' => 6,
            'linea_proceso' => 'Línea 1', 'turno' => 'A', 'numero_orden' => 'OP-1',
        ])->assertOk();
        $plano = $this->getJson("/api/materia-prima/camaras/{$this->camara->id}/plano")->assertOk()->json('data');
        $this->assertSame([8, 6, 0, 0], array_column(collect($plano['bandas'])->firstWhere('numero', 1)['columnas'], 'ocupados'));
        $this->assertSame(['saldo' => 14, 'ubicados' => 14, 'sin_ubicar' => 0],
            array_intersect_key(collect($plano['lotes'])->firstWhere('numero_lote', 'L-A'), array_flip(['saldo', 'ubicados', 'sin_ubicar'])));
        $this->assertSame(1, EventoLoteMateriaPrima::where('lote_materia_prima_id', $a['id'])->where('tipo', 'retirado_del_plano')->count());

        $entregaId = EntregaFrutaProceso::where('lote_materia_prima_id', $a['id'])->value('id');
        $this->postJson("/api/materia-prima/fruta-proceso/entregas/{$entregaId}/anular", [
            'operacion_id' => (string) Str::uuid(), 'motivo' => 'Viaje registrado por error',
        ])->assertOk();
        $lote = collect($this->getJson("/api/materia-prima/camaras/{$this->camara->id}/plano")->json('data.lotes'))->firstWhere('numero_lote', 'L-A');
        $this->assertSame(['saldo' => 20, 'ubicados' => 14, 'sin_ubicar' => 6], array_intersect_key($lote, array_flip(['saldo', 'ubicados', 'sin_ubicar'])));
    }

    public function test_traslado_de_camara_y_eliminacion_de_la_recepcion_sacan_al_lote_del_plano(): void
    {
        $a = $this->lote('A', 20, $this->clienteX);
        $b = $this->lote('B', 8, $this->clienteX);
        $this->ubicar($a, [[1, 1, 8], [1, 2, 8], [1, 3, 4]])->assertOk();
        $this->ubicar($b, [[2, 1, 8]])->assertOk();
        $otra = Camara::create(['codigo' => 'MP-OTRA', 'nombre' => 'Otra cámara MP', 'tipo' => 'almacenaje',
            'contenido' => ContenidoCamara::MateriaPrima, 'cantidad_bandas' => 1, 'posiciones_por_banda' => 1, 'cantidad_niveles' => 1]);
        $admin = User::factory()->create(['rol' => RolUsuario::Administrador, 'activo' => true]);

        $version = LoteMateriaPrima::findOrFail($a['id'])->version;
        $this->actingAs($admin, 'sanctum')->postJson("/api/materia-prima/lotes/{$a['id']}/trasladar-camara", [
            'operacion_id' => (string) Str::uuid(), 'version_conocida' => $version, 'camara_origen_id' => $this->camara->id,
            'camara_destino_id' => $otra->id, 'cantidad_envases' => 20, 'motivo' => 'Acercar a la salida de Packing',
        ])->assertOk();
        $this->assertSame(0, OcupacionColumnaMp::where('lote_materia_prima_id', $a['id'])->count());

        $recepcion = RecepcionRomana::findOrFail(LoteMateriaPrima::findOrFail($b['id'])->recepcion_romana_id);
        $this->deleteJson("/api/romana/recepciones/{$recepcion->id}", ['operacion_id' => (string) Str::uuid(),
            'version_conocida' => $recepcion->version, 'motivo' => 'Camión registrado por error de digitación'])->assertOk();
        $this->assertSame(0, OcupacionColumnaMp::count());
        $this->assertSame(2, EventoLoteMateriaPrima::where('tipo', 'retirado_del_plano')->count());
    }

    public function test_lista_las_camaras_mp_y_sugiere_desde_la_banda_elegida(): void
    {
        $a = $this->lote('A', 20, $this->clienteX);
        $b = $this->lote('B', 4, $this->clienteX);
        $this->ubicar($a, [[1, 1, 8], [1, 2, 8], [1, 3, 4]])->assertOk();

        $this->actingAs($this->camarero, 'sanctum')->getJson('/api/materia-prima/camaras')->assertOk()
            ->assertJsonPath('data.0.codigo', 'MP-PLANO')
            ->assertJsonPath('data.0.configurado', true)
            ->assertJsonPath('data.0.altura_maxima_bins', 8)
            ->assertJsonPath('data.0.lotes_sin_ubicar', 1);
        // Sin banda: completa la columna del frente del mismo cliente. Con banda 2: la usa aunque haya otra opción.
        $this->getJson("/api/materia-prima/lotes/{$b['id']}/sugerencia-ubicacion")->assertOk()
            ->assertJsonPath('data.columnas.0.posicion_id', $this->columna(1, 3));
        $this->getJson("/api/materia-prima/lotes/{$b['id']}/sugerencia-ubicacion?banda=2")->assertOk()
            ->assertJsonPath('data.columnas', [['posicion_id' => $this->columna(2, 1), 'banda' => 2, 'posicion' => 1, 'bins' => 4]]);
    }

    public function test_la_tablet_ofrece_camaras_mp_al_camarero_y_al_digitador(): void
    {
        $catalogo = app(CatalogoModulosAcceso::class);
        $digitador = User::factory()->create(['rol' => RolUsuario::DigitadorMateriaPrima, 'activo' => true]);
        $validador = User::factory()->create(['rol' => RolUsuario::Validador, 'activo' => true]);

        $this->assertContains('camaras_mp', $catalogo->modulosTabletUsuario($this->camarero));
        $this->assertContains('camaras_mp', $catalogo->modulosTabletUsuario($digitador));
        $this->assertNotContains('camaras_mp', $catalogo->modulosTabletUsuario($validador));
    }

    private function lote(string $sufijo, int $bins, Cliente $cliente): array
    {
        return $this->loteMpEnCamara($sufijo, ['cantidad_envases_primarios' => $bins], $cliente, $this->camara)['lote'];
    }

    private function columna(int $banda, int $posicion): string
    {
        return Posicion::where('camara_id', $this->camara->id)->where('banda', $banda)->where('posicion', $posicion)->value('id');
    }

    /** @param  list<array{0: int, 1: int, 2: int}>  $columnas  [banda, posición, bins] */
    private function ubicar(array $lote, array $columnas, bool $confirmar = false, ?string $operacion = null)
    {
        return $this->actingAs($this->camarero, 'sanctum')->postJson("/api/materia-prima/lotes/{$lote['id']}/ubicar", [
            'operacion_id' => $operacion ?? (string) Str::uuid(),
            'columnas' => array_map(fn (array $c) => ['posicion_id' => $this->columna($c[0], $c[1]), 'bins' => $c[2]], $columnas),
            'confirmar_tapado' => $confirmar,
        ]);
    }
}

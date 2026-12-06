<?php

namespace Tests\Feature\Api;

use App\Enums\RolUsuario;
use App\Finanzas\Captura\ContextoCaptura;
use App\Finanzas\Captura\FolioLeido;
use App\Finanzas\Captura\LectorOperacion;
use App\Models\AliasCliente;
use App\Models\Cliente;
use App\Models\ClienteValidacion;
use App\Models\Folio;
use App\Models\TransferenciaClientePt;
use App\Models\TrazabilidadFolioOrigen;
use App\Models\User;
use App\Services\Consultas\ServicioExpedienteFolio;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\PreparaDespachoFrigorifico;
use Tests\TestCase;

/**
 * Un cliente le compra a otro folios completos que ya están en la planta: cambian de cliente sin
 * moverse y sin tocar su trazabilidad de origen.
 */
class TransferenciaClientePtApiTest extends TestCase
{
    use PreparaDespachoFrigorifico, RefreshDatabase;

    private const API = '/api/transferencias-cliente-pt';

    private const MOTIVO = 'Compra de cajas entre clientes dentro de la planta.';

    private Cliente $vendedor;

    private Cliente $comprador;

    protected function setUp(): void
    {
        parent::setUp();
        $this->vendedor = Cliente::create(['codigo' => 'VEND', 'nombre' => 'Exportadora Vendedora', 'activo' => true]);
        $this->comprador = Cliente::create(['codigo' => 'COMP', 'nombre' => 'Exportadora Compradora', 'activo' => true]);
    }

    public function test_transfiere_folios_completos_sin_moverlos(): void
    {
        $ctx = $this->crearContextoFrio(2, 'TCL');
        $folios = $this->delVendedor($ctx['folios']);
        $ubicaciones = collect($folios)->mapWithKeys(fn (Folio $f) => [$f->id => $f->ubicacionActual()->value('posicion_id')]);
        $origenes = TrazabilidadFolioOrigen::query()->whereIn('folio_id', collect($folios)->pluck('id'))->orderBy('id')->get(['id', 'cliente_id', 'cantidad_cajas'])->toArray();
        $this->withToken($ctx['tokenOficina']);

        $respuesta = $this->transferir(collect($folios)->pluck('numero_folio')->all())
            ->assertCreated()
            ->assertJsonPath('data.cliente_origen.id', $this->vendedor->id)
            ->assertJsonPath('data.cliente_destino.id', $this->comprador->id)
            ->assertJsonPath('data.cantidad_folios', 2)
            ->assertJsonPath('data.cajas', 40);
        $this->assertMatchesRegularExpression('/^TCL-\d{6}$/', $respuesta->json('data.codigo'));

        foreach ($folios as $folio) {
            $folio->refresh();
            $this->assertSame('Exportadora Compradora', $folio->exportadora);
            $this->assertSame($this->comprador->id, $folio->cliente_comercial_id);
            $this->assertSame($ubicaciones[$folio->id], $folio->ubicacionActual()->value('posicion_id'));
            $this->assertSame(20, $folio->datos_externos['cantidad_cajas']);
        }
        $this->assertSame($origenes, TrazabilidadFolioOrigen::query()->whereIn('folio_id', collect($folios)->pluck('id'))->orderBy('id')->get(['id', 'cliente_id', 'cantidad_cajas'])->toArray());
        $this->assertDatabaseHas('transferencia_cliente_pt_folios', ['folio_id' => $folios[0]->id, 'exportadora_anterior' => 'Exportadora Vendedora', 'cajas' => 20]);
        $this->getJson(self::API)->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.folios.0.numero_folio', $folios[0]->numero_folio);
    }

    public function test_reconoce_al_vendedor_por_alias_y_nombre_de_validacion(): void
    {
        $ctx = $this->crearContextoFrio(2, 'TCLALI');
        AliasCliente::create(['cliente_id' => $this->vendedor->id, 'origen' => 'planta', 'codigo' => 'VND', 'nombre' => 'Vendedora SpA']);
        ClienteValidacion::create(['cliente_id' => $this->vendedor->id, 'temporada_id' => $ctx['folios'][0]->temporada_id, 'nombre' => 'VENDEDORA EXPORT', 'activo' => true]);
        $ctx['folios'][0]->update(['exportadora' => 'vendedora  spa', 'datos_externos' => ['cantidad_cajas' => 20]]);
        $ctx['folios'][1]->update(['exportadora' => 'Vendedora Export', 'datos_externos' => ['cantidad_cajas' => 20]]);
        $this->withToken($ctx['tokenOficina']);

        $this->transferir(collect($ctx['folios'])->pluck('numero_folio')->all())->assertCreated();
    }

    public function test_folio_ya_transferido_pertenece_a_su_cliente_comercial(): void
    {
        $ctx = $this->crearContextoFrio(1, 'TCLDOS');
        [$folio] = $this->delVendedor($ctx['folios']);
        $tercero = Cliente::create(['codigo' => 'TERC', 'nombre' => 'Exportadora Tercera', 'activo' => true]);
        $this->withToken($ctx['tokenOficina']);
        $this->transferir([$folio->numero_folio])->assertCreated();

        // El vendedor original ya no es dueño; el comprador sí puede volver a venderlo.
        $this->transferir([$folio->numero_folio], ['cliente_destino_id' => $tercero->id])
            ->assertUnprocessable()->assertJsonPath('errores.0.codigo', 'no_es_del_vendedor');
        $this->transferir([$folio->numero_folio], ['cliente_origen_id' => $this->comprador->id, 'cliente_destino_id' => $tercero->id])
            ->assertCreated();
        $this->assertSame($tercero->id, $folio->refresh()->cliente_comercial_id);
    }

    public function test_rechaza_todo_si_un_folio_esta_en_carga_o_no_es_del_vendedor(): void
    {
        $ctx = $this->crearContextoFrio(3, 'TCLREC');
        $folios = $this->delVendedor($ctx['folios']);
        $folios[2]->update(['exportadora' => 'Otra Exportadora']);
        $this->crearCargaPublicada($ctx['despachador'], $ctx['anden'], [$folios[1]]);
        $this->withToken($ctx['tokenOficina']);

        $this->transferir(collect($folios)->pluck('numero_folio')->all())
            ->assertUnprocessable()
            ->assertJsonPath('errores.0.folio', $folios[1]->numero_folio)
            ->assertJsonPath('errores.0.codigo', 'en_carga')
            ->assertJsonPath('errores.1.folio', $folios[2]->numero_folio)
            ->assertJsonPath('errores.1.codigo', 'no_es_del_vendedor');

        $this->assertSame('Exportadora Vendedora', $folios[0]->refresh()->exportadora);
        $this->assertNull($folios[0]->cliente_comercial_id);
        $this->assertSame(0, TransferenciaClientePt::count());
    }

    public function test_revisar_no_cambia_nada_y_muestra_rechazos(): void
    {
        $ctx = $this->crearContextoFrio(1, 'TCLREV');
        [$folio] = $this->delVendedor($ctx['folios']);
        $this->withToken($ctx['tokenOficina']);

        $this->postJson(self::API.'/revisar', [
            'cliente_origen_id' => $this->vendedor->id, 'cliente_destino_id' => $this->comprador->id,
            'folios' => [$folio->numero_folio, 'NO-EXISTE'],
        ])->assertOk()
            ->assertJsonPath('data.folios.0.numero_folio', $folio->numero_folio)
            ->assertJsonPath('data.folios.0.cajas', 20)
            ->assertJsonPath('data.folios.0.ubicacion', $folio->ubicacionActual->posicion->etiqueta)
            ->assertJsonPath('data.errores.0.folio', 'NO-EXISTE')
            ->assertJsonPath('data.errores.0.codigo', 'no_existe');

        $this->assertSame('Exportadora Vendedora', $folio->refresh()->exportadora);
        $this->assertSame(0, TransferenciaClientePt::count());
    }

    public function test_reintento_mismo_uuid_y_409_con_otro_contenido(): void
    {
        $ctx = $this->crearContextoFrio(1, 'TCLUID');
        [$folio] = $this->delVendedor($ctx['folios']);
        $this->withToken($ctx['tokenOficina']);
        $datos = ['operacion_id' => (string) Str::uuid()];

        $id = $this->transferir([$folio->numero_folio], $datos)->assertCreated()->json('data.id');
        $this->assertSame($id, $this->transferir([$folio->numero_folio], $datos)->assertOk()->json('data.id'));
        $this->transferir([$folio->numero_folio], [...$datos, 'referencia' => 'Factura 123'])->assertConflict();
        $this->assertSame(1, TransferenciaClientePt::count());
    }

    public function test_solo_despachador_y_administrador(): void
    {
        $ctx = $this->crearContextoFrio(1, 'TCLPER');
        [$folio] = $this->delVendedor($ctx['folios']);

        foreach ([RolUsuario::SupervisorFrio, RolUsuario::Consulta] as $rol) {
            $usuario = User::factory()->create(['rol' => $rol, 'activo' => true]);
            $this->withToken($usuario->createToken('oficina', ['oficina'])->plainTextToken);
            $this->transferir([$folio->numero_folio])->assertForbidden();
        }
        $admin = $ctx['administrador']->createToken('oficina', ['oficina'])->plainTextToken;
        $this->withToken($admin)->transferir([$folio->numero_folio])->assertCreated();
    }

    public function test_finanzas_lee_al_comprador(): void
    {
        $ctx = $this->crearContextoFrio(1, 'TCLFIN');
        [$folio] = $this->delVendedor($ctx['folios']);
        // La línea de origen apunta al dueño del lote (el vendedor) y así debe quedar.
        TrazabilidadFolioOrigen::create(['folio_id' => $folio->id, 'temporada_id' => $folio->temporada_id, 'csg' => '1001',
            'cliente_id' => $this->vendedor->id, 'cantidad_cajas' => 20]);
        $this->assertSame($this->vendedor->id, $this->clienteFinanzas($folio));
        $this->withToken($ctx['tokenOficina']);

        $this->transferir([$folio->numero_folio])->assertCreated();

        $this->assertSame($this->comprador->id, $this->clienteFinanzas($folio));
        $this->assertSame($this->vendedor->id, TrazabilidadFolioOrigen::query()->where('folio_id', $folio->id)->value('cliente_id'));
    }

    public function test_trazabilidad_del_folio_muestra_la_transferencia(): void
    {
        $ctx = $this->crearContextoFrio(1, 'TCLEXP');
        [$folio] = $this->delVendedor($ctx['folios']);
        $this->withToken($ctx['tokenOficina']);
        $this->transferir([$folio->numero_folio], ['referencia' => 'Factura 4512'])->assertCreated();

        $evento = collect(app(ServicioExpedienteFolio::class)->obtener($folio->refresh())['timeline'])
            ->firstWhere('titulo', 'Transferido a Exportadora Compradora');
        $this->assertNotNull($evento);
        $this->assertSame(self::MOTIVO, $evento['descripcion']);
        $this->assertSame('Exportadora Vendedora', $evento['meta']['Vendedor']);
        $this->assertSame('Factura 4512', $evento['meta']['Referencia']);
    }

    /**
     * @param  list<Folio>  $folios
     * @return list<Folio>
     */
    private function delVendedor(array $folios): array
    {
        foreach ($folios as $folio) {
            $folio->update(['exportadora' => 'Exportadora Vendedora', 'datos_externos' => ['cantidad_cajas' => 20]]);
        }

        return array_map(fn (Folio $folio): Folio => $folio->refresh(), $folios);
    }

    private function clienteFinanzas(Folio $folio): ?string
    {
        // Como en PreparaOperacionFinanzas: la lectura de Finanzas ve la transacción de la prueba.
        config(['finanzas.conexion_lectura' => config('database.default')]);
        $contexto = new ContextoCaptura(app(LectorOperacion::class), fn (): array => []);

        return FolioLeido::leer($contexto, [$folio->id])[$folio->id]->clienteId;
    }

    /**
     * @param  list<string>  $folios
     * @param  array<string, mixed>  $datos
     */
    private function transferir(array $folios, array $datos = []): TestResponse
    {
        return $this->postJson(self::API, [
            'operacion_id' => (string) Str::uuid(),
            'cliente_origen_id' => $this->vendedor->id,
            'cliente_destino_id' => $this->comprador->id,
            'folios' => $folios,
            'motivo' => self::MOTIVO,
            ...$datos,
        ]);
    }
}

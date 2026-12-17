<?php

namespace Tests\Feature\Api;

use App\Enums\RolUsuario;
use App\Exceptions\ConflictoOperacion;
use App\Exceptions\OperacionNoAutorizada;
use App\Models\ClienteValidacion;
use App\Models\EnvaseValidacion;
use App\Models\EspecieValidacion;
use App\Models\Folio;
use App\Models\ImpresionEtiquetaCaja;
use App\Models\PerfilImpresionEtiqueta;
use App\Models\PlantillaEtiquetaCaja;
use App\Models\Temporada;
use App\Models\User;
use App\Services\Autorizacion\CatalogoModulosAcceso;
use App\Services\EtiquetasCaja\ServicioCamposEtiquetaCaja;
use App\Services\EtiquetasCaja\ServicioImpresionEtiquetaCaja;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class EtiquetasCajaApiTest extends TestCase
{
    use RefreshDatabase;

    private Temporada $temporada;

    private User $usuario;

    private Folio $folio;

    private PlantillaEtiquetaCaja $plantilla;

    private PerfilImpresionEtiqueta $perfil;

    protected function setUp(): void
    {
        parent::setUp();
        $this->temporada = $this->crearTemporadaActivaPrueba(['codigo' => 'CAJA-TEST', 'nombre' => 'Pruebas caja']);
        $this->usuario = User::factory()->create(['rol' => RolUsuario::Administrador]);
        $this->plantilla = PlantillaEtiquetaCaja::query()->where('codigo', 'CAJA-EXPORTACION')->firstOrFail();
        $this->plantilla->update(['valores' => [...$this->plantilla->valores, 'csp' => '3176555', 'comuna_planta' => 'Rengo',
            'provincia_planta' => 'Cachapoal', 'cse' => '118414', 'exportador' => 'Frutos La Aguada S.A', 'marca' => 'PLANTILLA']]);
        $this->perfil = PerfilImpresionEtiqueta::create(['codigo' => 'ZEBRA-100X50', 'nombre' => 'Zebra 100 × 50', 'fabricante' => 'Zebra',
            'lenguaje' => 'zpl', 'dpi' => 203, 'ancho_mm' => 100, 'alto_mm' => 50, 'orientacion' => 'horizontal', 'activo' => true]);
        $cliente = ClienteValidacion::create(['temporada_id' => $this->temporada->id, 'nombre' => 'LA AGUADA', 'activo' => true]);
        $especie = EspecieValidacion::create(['temporada_id' => $this->temporada->id, 'nombre' => 'Cereza', 'activo' => true]);
        $envase = EnvaseValidacion::create(['especie_validacion_id' => $especie->id, 'cliente_validacion_id' => $cliente->id,
            'nombre' => 'Caja 5 kg', 'codigo_externo' => 'GFLKV501LM', 'kilos_netos_por_caja' => 5, 'activo' => true]);
        $linea = ['especie' => 'Cereza', 'variedad' => 'Lapins', 'categoria' => 'Cat1', 'envase' => 'Caja 5 kg',
            'envase_validacion_id' => $envase->id, 'marca' => 'La Aguada', 'cliente' => 'LA AGUADA'];
        $this->folio = Folio::create([
            'temporada_id' => $this->temporada->id, 'numero_folio' => '700006795', 'tipo_bulto' => 'pallet',
            'estado_operacional' => 'pendiente_prefrio', 'activo' => true, 'fecha_ingreso' => now(),
            'variedad' => 'Lapins', 'calibre' => 'XLD', 'exportadora' => 'LA AGUADA', 'marca' => 'La Aguada',
            'datos_externos' => ['especie' => 'Cereza', 'envase' => 'Caja 5 kg', 'cantidad_cajas' => 100, 'categoria' => 'Cat1',
                'composicion' => [
                    [...$linea, 'csg' => '116078', 'predio' => 'San Manuel', 'calibre' => 'XLD', 'cantidad_cajas' => 60,
                        'fecha_embalaje' => '2026-12-10', 'lote_materia_prima' => '10190', 'proceso_packing' => 'AR0110123'],
                    [...$linea, 'csg' => '105411', 'predio' => 'El Sol', 'calibre' => 'XL', 'cantidad_cajas' => 40,
                        'fecha_embalaje' => '2026-12-09', 'lote_materia_prima' => 'NO-EXISTE'],
                ]],
        ]);
        Schema::withoutForeignKeyConstraints(function (): void {
            $lote = (string) Str::uuid();
            DB::table('lotes_materia_prima')->insert($this->filaLote($lote, '10190', '4052852763714', $this->temporada->id));
            // El mismo número en otra temporada no debe aportar su GGN.
            DB::table('lotes_materia_prima')->insert($this->filaLote((string) Str::uuid(), 'NO-EXISTE', '9999999999999', (string) Str::uuid()));
            DB::table('lotes_version_orden_mp')->insert($this->filaOrden($lote, '116078', 'Graneros', 'Cachapoal', now()->subDay()));
            DB::table('lotes_version_orden_mp')->insert($this->filaOrden($lote, '116078', 'Codegua', 'Cachapoal', now()));
        });
    }

    public function test_borrador_precarga_una_linea_por_composicion_con_ggn_ubicacion_y_envase(): void
    {
        $borrador = app(ServicioCamposEtiquetaCaja::class)->borrador($this->folio, $this->plantilla);

        $this->assertSame('700006795', $borrador['folio']['numero_folio']);
        $this->assertNotSame('', $borrador['version']);
        $this->assertCount(2, $borrador['lineas']);
        [$primera, $segunda] = $borrador['lineas'];
        $this->assertSame(0, $primera['indice']);
        $this->assertSame(60, $primera['cantidad']);
        $this->assertSame([
            'especie' => 'CHERRIES/CEREZAS', 'variedad' => 'LAPINS', 'categoria' => 'CAT1', 'calibre' => 'XLD',
            'lote' => '10190', 'fecha_embalaje' => '10/12/26', 'hora' => '', 'prc' => 'AR0110123', 'codigo_linea' => '',
            'marca' => 'LA AGUADA', 'csp' => '3176555', 'comuna_planta' => 'RENGO', 'provincia_planta' => 'CACHAPOAL',
            'region_planta' => '6', 'predio' => 'SAN MANUEL', 'csg' => '116078', 'comuna_productor' => 'CODEGUA',
            'provincia_productor' => 'CACHAPOAL', 'region_productor' => '6', 'ggn' => '4052852763714',
            'embalaje' => 'GFLKV501LM', 'peso_neto' => '5 KG', 'cse' => '118414', 'exportador' => 'FRUTOS LA AGUADA S.A',
            'origen' => 'PRODUCE OF CHILE / PRODUCTO DE CHILE', 'codigo' => '700006795',
        ], $primera['campos']);
        $this->assertSame('XL', $segunda['campos']['calibre']);
        $this->assertSame(40, $segunda['cantidad']);
    }

    public function test_borrador_con_lote_desconocido_deja_ggn_y_ubicacion_vacios(): void
    {
        $segunda = app(ServicioCamposEtiquetaCaja::class)->borrador($this->folio, $this->plantilla)['lineas'][1];

        $this->assertSame('NO-EXISTE', $segunda['campos']['lote']);
        $this->assertSame('', $segunda['campos']['ggn']);
        $this->assertSame('', $segunda['campos']['comuna_productor']);
        $this->assertSame('', $segunda['campos']['region_productor']);
        $this->assertSame('', $segunda['campos']['prc']);
    }

    public function test_borrador_sin_composicion_usa_los_datos_sueltos_del_folio(): void
    {
        $this->folio->update(['datos_externos' => ['especie' => 'Cereza', 'cantidad_cajas' => 77, 'csg' => '116078',
            'predio' => 'San Manuel', 'fecha_embalaje' => '2026-12-11', 'categoria' => 'Cat1']]);

        $lineas = app(ServicioCamposEtiquetaCaja::class)->borrador($this->folio->refresh(), $this->plantilla)['lineas'];

        $this->assertCount(1, $lineas);
        $this->assertSame(77, $lineas[0]['cantidad']);
        $this->assertSame('116078', $lineas[0]['campos']['csg']);
        $this->assertSame('XLD', $lineas[0]['campos']['calibre']);
        $this->assertSame('11/12/26', $lineas[0]['campos']['fecha_embalaje']);
        $this->assertSame('CODEGUA', $lineas[0]['campos']['comuna_productor']);
    }

    public function test_plantilla_manda_en_campos_fijos_y_folio_en_los_demas(): void
    {
        $this->plantilla->update(['valores' => [...$this->plantilla->valores, 'especie' => '', 'hora' => '08:00', 'calibre' => 'NO']]);

        $campos = app(ServicioCamposEtiquetaCaja::class)->borrador($this->folio, $this->plantilla->refresh())['lineas'][0]['campos'];

        $this->assertSame('CEREZA', $campos['especie']);
        $this->assertSame('08:00', $campos['hora']);
        $this->assertSame('XLD', $campos['calibre']);
        $this->assertSame('LA AGUADA', $campos['marca']);
    }

    public function test_migracion_crea_plantilla_base_caja_exportacion(): void
    {
        $plantilla = PlantillaEtiquetaCaja::query()->sole();

        $this->assertSame('CAJA-EXPORTACION', $plantilla->codigo);
        $this->assertSame('caja_exportacion', $plantilla->diseno);
        $this->assertSame('PRODUCE OF CHILE / PRODUCTO DE CHILE', $plantilla->valores['origen']);
        $this->assertSame('CHERRIES/CEREZAS', $plantilla->valores['especie']);
    }

    public function test_imprime_con_campos_corregidos_y_guarda_originales(): void
    {
        $datos = $this->pedido(function (array &$lineas): void {
            $lineas[0]['campos']['ggn'] = '1111111111111';
            $lineas[0]['campos']['calibre'] = 'XL';
            $lineas[0]['cantidad'] = 3;
            $lineas[1]['cantidad'] = 2;
        });
        $antes = $this->folio->refresh()->datos_externos;

        [$impresion, $zpl, $creada] = app(ServicioImpresionEtiquetaCaja::class)->generar($datos, $this->usuario);

        $this->assertTrue($creada);
        $this->assertSame(5, $impresion->total_etiquetas);
        $this->assertSame(['calibre', 'ggn'], $impresion->etiquetas[0]['corregidos']);
        $this->assertSame('4052852763714', $impresion->etiquetas[0]['originales']['ggn']);
        $this->assertSame('1111111111111', $impresion->etiquetas[0]['campos']['ggn']);
        $this->assertSame([], $impresion->etiquetas[1]['corregidos']);
        $this->assertSame(2, substr_count($zpl, '^XA'));
        $this->assertStringContainsString('GGN: 1111111111111', $zpl);
        $this->assertStringContainsString('^PQ3', $zpl);
        $this->assertStringContainsString('^PQ2', $zpl);
        $this->assertSame($antes, $this->folio->refresh()->datos_externos);
        $this->assertSame('ZEBRA-100X50', $impresion->perfil_snapshot['codigo']);
    }

    public function test_reintento_mismo_uuid_no_duplica(): void
    {
        $datos = $this->pedido();
        $servicio = app(ServicioImpresionEtiquetaCaja::class);
        [$primera, $zpl] = $servicio->generar($datos, $this->usuario);

        [$segunda, $otroZpl, $creada] = $servicio->generar($datos, $this->usuario);

        $this->assertFalse($creada);
        $this->assertSame($primera->id, $segunda->id);
        $this->assertSame($zpl, $otroZpl);
        $this->assertSame(1, ImpresionEtiquetaCaja::query()->count());
    }

    public function test_mismo_uuid_otro_contenido_es_conflicto(): void
    {
        $datos = $this->pedido();
        app(ServicioImpresionEtiquetaCaja::class)->generar($datos, $this->usuario);
        $datos['etiquetas'][0]['cantidad'] = 9;

        $this->expectException(ConflictoOperacion::class);
        app(ServicioImpresionEtiquetaCaja::class)->generar($datos, $this->usuario);
    }

    public function test_reimpresion_exige_motivo(): void
    {
        $servicio = app(ServicioImpresionEtiquetaCaja::class);
        $servicio->generar($this->pedido(fn (array &$l) => $l = [$l[0]]), $this->usuario);
        // Otra línea del mismo folio no es reimpresión.
        $servicio->generar($this->pedido(fn (array &$l) => $l = [$l[1]]), $this->usuario);

        try {
            $servicio->generar($this->pedido(fn (array &$l) => $l = [$l[0]]), $this->usuario);
            $this->fail('Debía exigir motivo de reimpresión.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('motivo_reimpresion', $error->errors());
        }
        [$reimpresion] = $servicio->generar([...$this->pedido(fn (array &$l) => $l = [$l[0]]), 'motivo_reimpresion' => 'Caja dañada en reembalaje'], $this->usuario);
        $this->assertSame('Caja dañada en reembalaje', $reimpresion->motivo_reimpresion);
    }

    public function test_folio_cambiado_responde_conflicto_y_no_guarda(): void
    {
        $datos = $this->pedido();
        $externos = $this->folio->datos_externos;
        $externos['composicion'][0]['cantidad_cajas'] = 59;
        $this->folio->update(['datos_externos' => $externos]);

        try {
            app(ServicioImpresionEtiquetaCaja::class)->generar($datos, $this->usuario);
            $this->fail('Debía rechazar un folio cambiado.');
        } catch (ConflictoOperacion $error) {
            $this->assertStringContainsString('El folio cambió', $error->getMessage());
        }
        $this->assertSame(0, ImpresionEtiquetaCaja::query()->count());
    }

    public function test_rechaza_cantidad_fuera_de_rango_codigo_no_ascii_y_claves_desconocidas(): void
    {
        $casos = [
            'etiquetas.0.cantidad' => fn (array &$l) => $l[0]['cantidad'] = 501,
            'etiquetas.0.campos.codigo' => fn (array &$l) => $l[0]['campos']['codigo'] = 'FOLIO-Ñ',
            'etiquetas.0.campos' => fn (array &$l) => $l[0]['campos']['inventado'] = 'x',
            'etiquetas.1.campos.ggn' => fn (array &$l) => $l[1]['campos']['ggn'] = str_repeat('9', 81),
            'etiquetas' => fn (array &$l) => $l = [[...$l[0], 'cantidad' => 500], [...$l[1], 'cantidad' => 500], [...$l[0], 'cantidad' => 1]],
        ];
        foreach ($casos as $clave => $cambio) {
            try {
                app(ServicioImpresionEtiquetaCaja::class)->generar($this->pedido($cambio), $this->usuario);
                $this->fail("Debía rechazar {$clave}.");
            } catch (ValidationException $error) {
                $this->assertArrayHasKey($clave, $error->errors(), json_encode($error->errors()));
            }
        }
        $this->assertSame(0, ImpresionEtiquetaCaja::query()->count());
    }

    public function test_guardar_valores_plantilla_solo_supervisor(): void
    {
        $cambio = function (array &$l): void {
            $l[0]['campos']['hora'] = '23:38';
            $l[0]['campos']['cse'] = '999999';
            $l[0]['campos']['calibre'] = 'XL';
        };
        $tarjador = User::factory()->create(['rol' => RolUsuario::Tarjador]);
        try {
            app(ServicioImpresionEtiquetaCaja::class)->generar([...$this->pedido($cambio), 'guardar_valores_plantilla' => true], $tarjador);
            $this->fail('Un tarjador no puede cambiar la plantilla.');
        } catch (OperacionNoAutorizada) {
            $this->assertSame('118414', $this->plantilla->refresh()->valores['cse']);
        }

        $supervisor = User::factory()->create(['rol' => RolUsuario::SupervisorFrio]);
        app(ServicioImpresionEtiquetaCaja::class)->generar([...$this->pedido($cambio), 'guardar_valores_plantilla' => true], $supervisor);

        $valores = $this->plantilla->refresh()->valores;
        $this->assertSame('23:38', $valores['hora']);
        $this->assertSame('999999', $valores['cse']);
        $this->assertArrayNotHasKey('calibre', $valores);
        $this->assertSame($supervisor->id, $this->plantilla->actualizado_por_user_id);
    }

    public function test_flujo_completo_borrador_imprimir_y_descargar_zpl(): void
    {
        $this->sesion()->getJson('/api/etiquetas-caja/plantillas')->assertOk()
            ->assertJsonPath('data.0.codigo', 'CAJA-EXPORTACION')->assertJsonPath('campos.0.clave', 'especie');
        $this->sesion()->getJson('/api/etiquetas-caja/folios?folio=700006795')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $this->folio->id);
        $borrador = $this->sesion()->getJson("/api/etiquetas-caja/folios/{$this->folio->id}/borrador?plantilla_id={$this->plantilla->id}")
            ->assertOk()->assertJsonPath('data.lineas.0.campos.ggn', '4052852763714')->json('data');
        $lineas = array_map(fn (array $l): array => ['indice' => $l['indice'], 'cantidad' => 2, 'campos' => $l['campos']], $borrador['lineas']);
        $lineas[0]['campos']['ggn'] = '1234567890123';
        $pedido = ['operacion_id' => (string) Str::uuid(), 'folio_id' => $this->folio->id, 'version' => $borrador['version'],
            'plantilla_id' => $this->plantilla->id, 'perfil_id' => $this->perfil->id, 'etiquetas' => $lineas];

        $creada = $this->sesion()->postJson('/api/etiquetas-caja/impresiones', $pedido)->assertCreated()
            ->assertJsonPath('data.total_etiquetas', 4)->assertJsonPath('data.etiquetas.0.corregidos', ['ggn']);
        $this->assertStringContainsString('GGN: 1234567890123', $creada->json('zpl'));
        $this->sesion()->postJson('/api/etiquetas-caja/impresiones', $pedido)->assertOk()->assertJsonPath('data.id', $creada->json('data.id'));

        $descarga = $this->sesion()->get("/api/etiquetas-caja/impresiones/{$creada->json('data.id')}/zpl")->assertOk();
        $this->assertSame($creada->json('zpl'), $descarga->getContent());
        $this->assertStringContainsString('etiquetas-caja-700006795.zpl', (string) $descarga->headers->get('content-disposition'));
        $this->sesion()->getJson("/api/etiquetas-caja/impresiones?folio_id={$this->folio->id}")->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.usuario', $this->usuario->name);
    }

    public function test_dispositivo_sale_del_token_y_no_de_un_encabezado(): void
    {
        $this->sesion()->withHeader('X-Dispositivo-Id', (string) Str::uuid())
            ->postJson('/api/etiquetas-caja/impresiones', $this->pedido())->assertCreated();

        $this->assertNull(ImpresionEtiquetaCaja::query()->sole()->dispositivo_id);
    }

    public function test_lista_perfiles_zpl_activos_y_vista_previa_del_diseno(): void
    {
        PerfilImpresionEtiqueta::create(['codigo' => 'PDF-A4', 'nombre' => 'Oficina', 'fabricante' => 'Otro', 'lenguaje' => 'pdf',
            'dpi' => 300, 'ancho_mm' => 210, 'alto_mm' => 297, 'activo' => true]);
        PerfilImpresionEtiqueta::create(['codigo' => 'BIX-INACTIVO', 'nombre' => 'Bixolon viejo', 'fabricante' => 'Bixolon', 'lenguaje' => 'bpl-z',
            'dpi' => 203, 'ancho_mm' => 100, 'alto_mm' => 50, 'activo' => false]);
        $tarjador = User::factory()->create(['rol' => RolUsuario::Tarjador])->createToken('oficina', ['oficina'])->plainTextToken;

        $perfiles = collect($this->sesion($tarjador)->getJson('/api/etiquetas-caja/perfiles')->assertOk()->json('data'))->keyBy('codigo');
        $this->assertSame(203, $perfiles['ZEBRA-100X50']['dpi']);
        // NiceLabel imprime con el driver de cualquier perfil activo; la tablet filtra los ZPL para la impresión IP.
        $this->assertSame('pdf', $perfiles['PDF-A4']['lenguaje']);
        $this->assertArrayNotHasKey('BIX-INACTIVO', $perfiles->all());
        $vista = $this->sesion($tarjador)->postJson('/api/etiquetas-caja/vista-previa', ['diseno' => 'caja_exportacion',
            'campos' => ['ggn' => '1234567890123', 'codigo' => '700006795']])->assertOk()
            ->assertJsonPath('data.ancho_mm', 100)->assertJsonPath('data.alto_mm', 50)->json('data.elementos');
        $this->assertContains('GGN: 1234567890123', array_column($vista, 'valor'));
        $this->sesion($tarjador)->postJson('/api/etiquetas-caja/vista-previa', ['diseno' => 'otro', 'campos' => []])->assertUnprocessable();
    }

    public function test_la_tablet_ofrece_etiquetas_de_caja_a_quien_imprime_etiquetas_pt(): void
    {
        $catalogo = app(CatalogoModulosAcceso::class);
        $tarjador = User::factory()->create(['rol' => RolUsuario::Tarjador, 'activo' => true]);
        $romana = User::factory()->create(['rol' => RolUsuario::OperadorRomana, 'activo' => true]);

        $this->assertContains('etiquetas_caja', $catalogo->modulosTabletUsuario($tarjador));
        $this->assertContains('etiquetas_caja', $catalogo->modulosTabletUsuario($this->usuario));
        $this->assertNotContains('etiquetas_caja', $catalogo->modulosTabletUsuario($romana));
    }

    public function test_la_tablet_informa_el_resultado_del_envio_a_la_impresora(): void
    {
        $id = $this->sesion()->postJson('/api/etiquetas-caja/impresiones', $this->pedido())->assertCreated()->json('data.id');

        $this->sesion()->postJson("/api/etiquetas-caja/impresiones/{$id}/resultado", ['resultado' => 'fallido', 'mensaje' => 'Sin conexión con 10.0.0.9:9100'])
            ->assertOk()->assertJsonPath('data.resultado_envio', 'fallido');
        $this->sesion()->postJson("/api/etiquetas-caja/impresiones/{$id}/resultado", ['resultado' => 'enviado'])
            ->assertOk()->assertJsonPath('data.resultado_envio', 'enviado');
        $this->assertNull(ImpresionEtiquetaCaja::query()->sole()->mensaje_envio);
        $this->sesion()->postJson("/api/etiquetas-caja/impresiones/{$id}/resultado", ['resultado' => 'impreso'])->assertUnprocessable();
    }

    public function test_descarga_la_generacion_en_nicelabel_o_zpl_con_cualquier_perfil_activo(): void
    {
        $oficina = PerfilImpresionEtiqueta::create(['codigo' => 'OFICINA-NLBL', 'nombre' => 'Bixolon oficina', 'fabricante' => 'Bixolon',
            'modelo' => 'SLP-TX400', 'lenguaje' => 'pdf', 'dpi' => 203, 'ancho_mm' => 100, 'alto_mm' => 50, 'activo' => true]);
        $id = $this->sesion()->postJson('/api/etiquetas-caja/impresiones', [...$this->pedido(), 'perfil_id' => $oficina->id])->assertCreated()->json('data.id');

        $nlbl = $this->sesion()->get("/api/etiquetas-caja/impresiones/{$id}/archivo?formato=nlbl")->assertOk();
        $this->assertStringContainsString('etiquetas-caja-700006795.nlbl', (string) $nlbl->headers->get('content-disposition'));
        $this->assertStringStartsWith("PK\x03\x04", $nlbl->getContent());
        $ruta = tempnam(sys_get_temp_dir(), 'nlbl');
        file_put_contents($ruta, $nlbl->getContent());
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($ruta) === true);
        $this->assertSame('Formats/Linea-1-CSG-116078-XLD-60-etiquetas', $zip->getNameIndex(0));
        $zip->close();
        unlink($ruta);
        $zpl = $this->sesion()->get("/api/etiquetas-caja/impresiones/{$id}/archivo?formato=zpl")->assertOk();
        $this->assertStringContainsString('etiquetas-caja-700006795.zpl', (string) $zpl->headers->get('content-disposition'));
        $this->assertStringStartsWith('^XA', $zpl->getContent());
        $this->sesion()->getJson("/api/etiquetas-caja/impresiones/{$id}/archivo?formato=pdf")->assertUnprocessable();
    }

    public function test_respuestas_http_de_conflicto_y_validacion(): void
    {
        $pedido = $this->pedido();
        $pedido['version'] = str_repeat('0', 64);
        $this->sesion()->postJson('/api/etiquetas-caja/impresiones', $pedido)->assertStatus(409)
            ->assertJsonPath('codigo', 'conflicto_operacional');
        $pedido = $this->pedido(fn (array &$l) => $l[0]['cantidad'] = 0);
        $errores = $this->sesion()->postJson('/api/etiquetas-caja/impresiones', $pedido)->assertUnprocessable()->json('errors');
        $this->assertSame(['La cantidad mínima es 1.'], $errores['etiquetas.0.cantidad']);
    }

    public function test_permisos_imprimir_y_gestionar_plantillas(): void
    {
        $this->getJson('/api/etiquetas-caja/plantillas')->assertUnauthorized();
        $tarjador = User::factory()->create(['rol' => RolUsuario::Tarjador]);
        $token = $tarjador->createToken('oficina', ['oficina'])->plainTextToken;
        $this->sesion($token)->getJson('/api/etiquetas-caja/plantillas')->assertOk();
        $this->sesion($token)->postJson('/api/etiquetas-caja/impresiones', $this->pedido())->assertCreated();
        $nueva = ['codigo' => 'LA-AGUADA', 'nombre' => 'La Aguada caja', 'valores' => ['cse' => '118414']];
        $this->sesion($token)->postJson('/api/etiquetas-caja/plantillas', $nueva)->assertForbidden();
        $sinPermiso = User::factory()->create(['rol' => RolUsuario::OperadorRomana])->createToken('oficina', ['oficina'])->plainTextToken;
        $this->sesion($sinPermiso)->getJson('/api/etiquetas-caja/plantillas')->assertForbidden();

        $creada = $this->sesion()->postJson('/api/etiquetas-caja/plantillas', $nueva)->assertCreated()
            ->assertJsonPath('data.valores.cse', '118414')->json('data');
        $this->sesion()->putJson("/api/etiquetas-caja/plantillas/{$creada['id']}", [...$nueva, 'valores' => ['cse' => '1', 'calibre' => 'X']])
            ->assertUnprocessable()->assertJsonValidationErrors('valores');
        $this->sesion()->putJson("/api/etiquetas-caja/plantillas/{$creada['id']}", [...$nueva, 'nombre' => 'Otra', 'activo' => false])
            ->assertOk()->assertJsonPath('data.activo', false);
        $this->sesion()->getJson('/api/acceso-oficina')->assertOk()->assertJsonPath('usuario.puede_gestionar_plantillas_etiqueta_caja', true);
    }

    public function test_busqueda_de_folio_excluye_despachados(): void
    {
        $this->folio->update(['estado_operacional' => 'despachado']);

        $this->sesion()->getJson('/api/etiquetas-caja/folios?folio=700006795')->assertOk()->assertJsonCount(0, 'data');
        $this->sesion()->getJson("/api/etiquetas-caja/folios/{$this->folio->id}/borrador?plantilla_id={$this->plantilla->id}")
            ->assertUnprocessable();
    }

    private function sesion(?string $token = null): self
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token ?? $this->usuario->createToken('oficina', ['oficina'])->plainTextToken);
    }

    /** Pedido de impresión armado desde el borrador; $cambio recibe las etiquetas por referencia. */
    private function pedido(?callable $cambio = null): array
    {
        $borrador = app(ServicioCamposEtiquetaCaja::class)->borrador($this->folio->refresh(), $this->plantilla->refresh());
        $lineas = array_map(fn (array $l): array => ['indice' => $l['indice'], 'cantidad' => $l['cantidad'], 'campos' => $l['campos']], $borrador['lineas']);
        if ($cambio) {
            $cambio($lineas);
        }

        return ['operacion_id' => (string) Str::uuid(), 'folio_id' => $this->folio->id, 'version' => $borrador['version'],
            'plantilla_id' => $this->plantilla->id, 'perfil_id' => $this->perfil->id, 'etiquetas' => $lineas];
    }

    private function filaLote(string $id, string $numero, string $ggn, string $temporadaId): array
    {
        return [
            'id' => $id, 'operacion_id' => (string) Str::uuid(), 'payload_hash' => str_repeat('a', 64),
            'segmento_validacion_mp_id' => (string) Str::uuid(), 'recepcion_romana_id' => (string) Str::uuid(),
            'temporada_id' => $temporadaId, 'cliente_id' => (string) Str::uuid(), 'numero_lote' => $numero,
            'estado' => 'asignado_camara', 'csg_validacion_id' => (string) Str::uuid(), 'csg_snapshot' => '116078',
            'sdp' => '1', 'fecha_cosecha' => '2026-12-09', 'predio' => 'San Manuel', 'ggn' => $ggn,
            'especie_validacion_id' => (string) Str::uuid(), 'especie_snapshot' => 'Cereza',
            'variedad_validacion_id' => (string) Str::uuid(), 'variedad_snapshot' => 'Lapins', 'tipo_producto' => 'fruta',
            'envase_primario' => 'bins', 'cantidad_envases_primarios' => 10,
            'creado_por_user_id' => $this->usuario->id, 'actualizado_por_user_id' => $this->usuario->id,
            'created_at' => now(), 'updated_at' => now(),
        ];
    }

    private function filaOrden(string $lote, string $csg, string $comuna, string $provincia, $fecha): array
    {
        return [
            'id' => (string) Str::uuid(), 'version_orden_proceso_mp_id' => (string) Str::uuid(), 'lote_materia_prima_id' => $lote,
            'secuencia' => 1, 'bins_programados' => 10, 'kilos_programados' => 4000, 'inicio_estimado' => now(),
            'termino_estimado' => now(), 'cliente_id' => (string) Str::uuid(), 'cliente_snapshot' => 'LA AGUADA',
            'numero_lote_snapshot' => '10190', 'especie_snapshot' => 'Cereza', 'variedad_snapshot' => 'Lapins',
            'fecha_cosecha_snapshot' => '2026-12-09', 'csg_snapshot' => $csg, 'comuna' => $comuna, 'provincia' => $provincia,
            'created_at' => $fecha, 'updated_at' => $fecha,
        ];
    }
}

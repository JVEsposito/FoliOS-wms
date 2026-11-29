<?php

namespace Tests\Feature\Api;

use App\Enums\RolUsuario;
use App\Models\Carga;
use App\Models\Cliente;
use App\Models\ControlDespacho;
use App\Models\Dispositivo;
use App\Models\Embarque;
use App\Models\FotoControlDespacho;
use App\Models\Pais;
use App\Models\PerfilAcceso;
use App\Models\Puerto;
use App\Models\User;
use App\Services\ControlDespacho\FormularioControlDespacho;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\PreparaDespachoFrigorifico;
use Tests\TestCase;
use ZipArchive;

class ControlDespachoApiTest extends TestCase
{
    use PreparaDespachoFrigorifico;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // El set fotográfico se exige por defecto; cada prueba de fotos lo activa cuando lo necesita.
        config(['despacho.control_exige_fotos' => false]);
    }

    public function test_consolidacion_sube_pallets_del_anden_con_su_posicion_sin_cambiar_el_carguio_del_camarero(): void
    {
        $contexto = $this->crearContextoFrio(5, 'R24A');
        [$primero, $segundo, $tercero, $cuarto] = $contexto['folios'];
        $carga = $this->crearCargaPublicada($contexto['despachador'], $contexto['anden'], [$primero, $segundo, $tercero, $cuarto]);
        $otra = $this->crearCargaPublicada($contexto['despachador'], $contexto['anden'], [$contexto['folios'][4]]);
        [$token] = $this->consolidador('R24A');

        // Antes de que algo llegue al andén la carga no aparece y la planilla no se abre.
        $this->conToken($token)->getJson('/api/control-despacho/cargas')->assertOk()->assertJsonCount(0, 'data');
        $this->conToken($token)->postJson("/api/control-despacho/cargas/{$carga->id}/control", ['operacion_id' => (string) Str::uuid()])
            ->assertUnprocessable()
            ->assertJsonPath('message', "La carga {$carga->codigo} todavía no está en el andén: la planilla se abre cuando llega el camión o el primer pallet.");

        $this->enviarAlAnden($contexto, $carga, $primero);
        $this->enviarAlAnden($contexto, $carga, $segundo);
        $this->enviarAlAnden($contexto, $otra, $contexto['folios'][4]);
        $this->conToken($token)->getJson('/api/control-despacho/cargas')->assertOk()
            ->assertJsonPath('data.0.instructivos', [])
            ->assertJsonFragment(['codigo' => $carga->codigo, 'en_anden' => 2, 'control' => null]);

        $operacion = (string) Str::uuid();
        $control = $this->conToken($token)->postJson("/api/control-despacho/cargas/{$carga->id}/control", ['operacion_id' => $operacion])
            ->assertOk()
            ->assertJsonPath('data.estado', 'borrador')
            ->assertJsonPath('data.encabezado.exportadora', 'Exportadora prueba')
            ->assertJsonPath('data.encabezado.frigorifico_tipo', 'agrorosario')
            ->assertJsonPath('data.totales.pallets', 4)
            ->assertJsonPath('data.totales.en_anden', 2)
            ->assertJsonPath('data.totales.en_camara', 2)
            ->json('data');
        // Reabrir desde otra PDA devuelve la misma planilla.
        $this->conToken($token)->postJson("/api/control-despacho/cargas/{$carga->id}/control", ['operacion_id' => (string) Str::uuid()])
            ->assertOk()->assertJsonPath('data.id', $control['id']);

        // El pallet que espera en el andén sube con la misma transición del camarero.
        $this->posicion($token, $control['id'], strtolower($primero->numero_folio), 1, ['codigo_pe' => 'p', 'temperatura' => 0.4])
            ->assertOk()
            ->assertJsonPath('data.totales.cargados', 1)
            ->assertJsonPath('data.totales.posicionados', 1)
            ->assertJsonPath('data.pallets.0.numero_folio', $primero->numero_folio)
            ->assertJsonPath('data.pallets.0.estado_carga', 'cargado')
            ->assertJsonPath('data.pallets.0.posicion.posicion', 1)
            ->assertJsonPath('data.pallets.0.posicion.codigo_pe', 'P')
            ->assertJsonPath('data.pallets.0.posicion.temperatura', 0.4);
        $this->posicion($token, $control['id'], $primero->numero_folio, 1, ['codigo_pe' => 'X'])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'P/E es la orientación del pallet: P (punta) o E (espejo).');
        $evento = $carga->eventos()->where('tipo', 'folio_cargado')->sole();
        $this->assertSame('consolidacion', $evento->datos['registrado_desde']);
        $this->assertSame(1, $evento->datos['posicion']);

        // El camarero sigue cargando como siempre; consolidación solo agrega la posición.
        $this->conToken($contexto['token'])->postJson("/api/cargas/{$carga->id}/cargados", [
            'operacion_id' => (string) Str::uuid(),
            'numero_folio' => $segundo->numero_folio,
            'generado_dispositivo_at' => now()->toAtomString(),
        ])->assertOk();
        $this->posicion($token, $control['id'], $segundo->numero_folio, 1)
            ->assertUnprocessable()
            ->assertJsonPath('message', "La posición 1 ya la ocupa el folio {$primero->numero_folio}. Confirma si ambos comparten la posición.");
        $this->posicion($token, $control['id'], $segundo->numero_folio, 2, ['cajas' => 70])
            ->assertOk()
            ->assertJsonPath('data.totales.posicionados', 2)
            ->assertJsonPath('data.totales.cajas_pcd', 70);
        $this->assertSame(2, $carga->eventos()->where('tipo', 'folio_cargado')->count());

        // Un pallet en cámara o de otra carga no sube.
        $this->posicion($token, $control['id'], $tercero->numero_folio, 3)
            ->assertUnprocessable()
            ->assertJsonPath('message', "El folio {$tercero->numero_folio} todavía no sale de la cámara: el camarero debe enviarlo al andén.");
        $this->posicion($token, $control['id'], $contexto['folios'][4]->numero_folio, 3)
            ->assertUnprocessable()
            ->assertJsonPath('message', "El folio {$contexto['folios'][4]->numero_folio} pertenece a la carga {$otra->codigo}, no a {$carga->codigo}. No lo subas a este camión.");
        $this->assertDatabaseHas('carga_folios', ['folio_id' => $contexto['folios'][4]->id, 'estado' => 'en_anden']);

        // Corregir la posición no duplica el pallet; la misma lectura reenviada tampoco.
        $reenvio = (string) Str::uuid();
        $generadoAt = now()->toAtomString();
        $this->posicion($token, $control['id'], $primero->numero_folio, 5, ['temperatura' => -0.5], $reenvio, $generadoAt)->assertOk();
        $this->posicion($token, $control['id'], $primero->numero_folio, 5, ['temperatura' => -0.5], $reenvio, $generadoAt)
            ->assertOk()->assertJsonPath('data.totales.posicionados', 2);
        $this->assertDatabaseHas('posiciones_control_despacho', ['folio_id' => $primero->id, 'posicion' => 5, 'temperatura' => -0.5]);

        // Quitar de la planilla no baja el pallet del camión.
        $posicion = collect($this->conToken($token)->getJson("/api/control-despacho/controles/{$control['id']}")->json('data.pallets'))
            ->firstWhere('numero_folio', $segundo->numero_folio)['posicion'];
        $this->conToken($token)->deleteJson("/api/control-despacho/controles/{$control['id']}/posiciones/{$posicion['id']}", ['operacion_id' => (string) Str::uuid()])
            ->assertOk()->assertJsonPath('data.totales.posicionados', 1)->assertJsonPath('data.totales.cargados', 2);
        $this->assertDatabaseHas('carga_folios', ['folio_id' => $segundo->id, 'estado' => 'cargado']);
    }

    public function test_completa_planilla_abierta_y_fotos_en_oficina_despues_de_la_salida(): void
    {
        Storage::fake('local');
        $contexto = $this->crearContextoFrio(2, 'R24POST');
        [$primero, $segundo] = $contexto['folios'];
        $carga = $this->crearCargaPublicada($contexto['despachador'], $contexto['anden'], [$primero, $segundo]);
        $carga->update(['numero_orden_externa' => 'R24-ATRASADA']);
        foreach ([$primero, $segundo] as $folio) {
            $this->enviarAlAnden($contexto, $carga, $folio);
        }
        [$tokenPda, $operador] = $this->consolidador('R24POST');
        $tokenOficina = $operador->createToken('oficina-r24', ['oficina'])->plainTextToken;
        $control = $this->iniciar($tokenPda, $carga);
        $url = "/api/control-despacho/controles/{$control['id']}";
        $asignaciones = collect($control['pallets'])->keyBy('numero_folio');
        $filas = [
            ['asignacion_id' => $asignaciones[$primero->numero_folio]['asignacion_id'], 'posicion' => 1, 'temperatura' => 0.4],
            ['asignacion_id' => $asignaciones[$segundo->numero_folio]['asignacion_id'], 'posicion' => 2, 'codigo_pe' => 'E', 'cajas' => 80, 'temperatura' => -0.4],
        ];
        $guardar = fn (array $cambios = []) => $this->conToken($tokenOficina)->putJson($url, [
            'operacion_id' => (string) Str::uuid(), 'version' => $control['version'],
            'encabezado' => ['tipo_camion' => 'thermo', 'contenedor' => 'FIL-TEST'],
            'inspeccion' => collect(FormularioControlDespacho::inspeccion())->map(fn (): string => 'si')->all(),
            'cierre' => ['observaciones' => 'Completada desde oficina.'],
            'posiciones' => $filas, ...$cambios,
        ]);
        $guardar()->assertUnprocessable();
        $this->assertSame(0, $carga->eventos()->where('tipo', 'folio_cargado')->count());
        foreach ([$primero, $segundo] as $folio) {
            $this->conToken($contexto['token'])->postJson("/api/cargas/{$carga->id}/cargados", [
                'operacion_id' => (string) Str::uuid(), 'numero_folio' => $folio->numero_folio,
                'generado_dispositivo_at' => now()->toAtomString(),
            ])->assertOk();
        }
        $this->conToken($contexto['tokenOficina'])->postJson("/api/cargas/{$carga->id}/cerrar-despacho", [
            'operacion_id' => (string) Str::uuid(), 'patente' => 'ABCD12', 'conductor' => 'Conductor prueba',
        ])->assertOk()->assertJsonPath('data.estado', 'cerrada');

        $this->conToken($tokenPda)->getJson('/api/control-despacho/cargas?buscar=R24-ATRASADA')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.control.estado', 'borrador')
            ->assertJsonPath('data.0.pallets', 2)->assertJsonPath('data.0.cargados', 2);
        $guardar(['posiciones' => [$filas[0], [...$filas[1], 'posicion' => 1]]])->assertUnprocessable();
        $this->assertDatabaseCount('posiciones_control_despacho', 0);
        $guardada = $guardar()->assertOk()
            ->assertJsonPath('data.carga.estado', 'cerrada')->assertJsonPath('data.estado', 'borrador')
            ->assertJsonPath('data.totales.posicionados', 2)->assertJsonPath('data.cierre.observaciones', 'Completada desde oficina.')
            ->assertJsonPath('data.faltantes_impresion', [])->json('data');
        $guardar()->assertConflict();
        $this->assertSame(2, $carga->eventos()->where('tipo', 'folio_cargado')->count());
        $this->assertDatabaseHas('posiciones_control_despacho', [
            'folio_id' => $segundo->id, 'posicion' => 2, 'registrado_desde_dispositivo_id' => null, 'registrado_por_user_id' => $operador->id,
        ]);

        $subirFoto = fn (string $token) => $this->conToken($token)->post($url.'/fotos', [
            'operacion_id' => (string) Str::uuid(), 'tipo' => 'general', 'archivo' => UploadedFile::fake()->image('galeria.jpg'),
        ]);
        $subirFoto($tokenOficina)->assertCreated();
        $subirFoto($tokenPda)->assertCreated();
        $cerrada = $this->cerrar($tokenOficina, $control['id'], $guardada['version'])->assertOk()
            ->assertJsonPath('data.estado', 'cerrado')->assertJsonPath('data.fotos_pdf.cantidad', 2)->json('data');
        $guardar(['version' => $cerrada['version']])->assertUnprocessable();
        $subirFoto($tokenOficina)->assertUnprocessable();
    }

    public function test_la_planilla_abre_con_un_embarque_cuyo_destino_viene_del_catalogo(): void
    {
        $contexto = $this->crearContextoFrio(1, 'R24P');
        $carga = $this->crearCargaPublicada($contexto['despachador'], $contexto['anden'], [$contexto['folios'][0]]);
        $this->enviarAlAnden($contexto, $carga, $contexto['folios'][0]);
        $mexico = Pais::query()->where('iso_alpha2', 'MX')->sole();
        $manzanillo = Puerto::query()->where('codigo', 'MXZLO')->sole();
        $sanAntonio = Puerto::query()->where('codigo', 'CLSAI')->sole();
        $embarque = Embarque::create(['temporada_id' => $carga->temporada_id, 'cliente_id' => Cliente::query()->value('id'), 'carga_id' => $carga->id,
            'codigo' => 'EMB-R24P', 'numero_correlativo' => 1, 'fecha_programada' => now()->toDateString(), 'hora_programada' => '10:00:00',
            'intervalo_minutos' => 60, 'modalidad' => 'maritimo', 'estado' => 'confirmado', 'version' => 1, 'puerto_embarque_id' => $sanAntonio->id,
            'puerto_embarque' => $sanAntonio->nombre, 'creado_por_user_id' => $contexto['despachador']->id, 'actualizado_por_user_id' => $contexto['despachador']->id]);
        // El país y el puerto se eligen del catálogo, como en el calendario de embarques.
        $embarque->instructivos()->create(['orden' => 1, 'numero_externo' => 'INS-77', 'pais_destino_id' => $mexico->id, 'destino_pais' => $mexico->nombre_es,
            'puerto_destino_id' => $manzanillo->id, 'destino_ciudad' => $manzanillo->nombre, 'cantidad_pallets' => 1]);
        [$token] = $this->consolidador('R24P');
        $this->conToken($token)->getJson('/api/control-despacho/cargas')->assertOk()
            ->assertJsonPath('data.0.instructivos', ['INS-77']);

        $control = $this->iniciar($token, $carga);
        $this->assertSame('INS-77', $control['referencia_embarque']);
        $this->assertSame('R-24_INS-77.xlsx', $control['archivos']['planilla']);
        $this->assertSame('Manzanillo, México', $control['encabezado']['destino']);
        $this->assertSame('Manzanillo', $control['encabezado']['puerto_destino']);
        $this->assertSame('San Antonio', $control['encabezado']['puerto_zarpe']);
        $this->conToken($token)->getJson("/api/control-despacho/controles/{$control['id']}")->assertOk()
            ->assertJsonPath('data.encabezado.destino', 'Manzanillo, México');
        $embarque->instructivos()->create(['orden' => 2, 'numero_externo' => 'INS-78']);
        $this->conToken($token)->getJson("/api/control-despacho/controles/{$control['id']}")->assertOk()
            ->assertJsonPath('data.referencia_embarque', 'INS-77 / INS-78')
            ->assertJsonPath('data.archivos.planilla', 'R-24_INS-77_INS-78.xlsx');
        $this->conToken($token)->getJson('/api/control-despacho/controles?buscar=INS-78')->assertOk()
            ->assertJsonPath('data.0.referencia_embarque', 'INS-77 / INS-78');
        $this->conToken($token)->getJson('/api/control-despacho/cargas')->assertOk()
            ->assertJsonPath('data.0.referencia_embarque', 'INS-77 / INS-78')
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.instructivos', ['INS-77', 'INS-78']);
    }

    public function test_cerrar_exige_inspeccion_y_posiciones_y_congela_la_planilla(): void
    {
        $contexto = $this->crearContextoFrio(2, 'R24B');
        [$primero, $segundo] = $contexto['folios'];
        $carga = $this->crearCargaPublicada($contexto['despachador'], $contexto['anden'], [$primero, $segundo]);
        $this->enviarAlAnden($contexto, $carga, $primero);
        $this->enviarAlAnden($contexto, $carga, $segundo);
        [$token, $usuario] = $this->consolidador('R24B');
        $control = $this->iniciar($token, $carga);
        $control = $this->posicion($token, $control['id'], $primero->numero_folio, 1)->assertOk()->json('data');

        $this->cerrar($token, $control['id'], $control['version'])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Antes de cerrar la planilla: Indica si es contenedor o thermo. Responde la inspección visual: faltan 13 puntos. Faltan 1 pallets por subir: '.$segundo->numero_folio.'.');

        $inspeccion = collect(FormularioControlDespacho::inspeccion())->map(fn (): string => 'si')->all();
        $inspeccion['horometro'] = 'na';
        $guardado = $this->conToken($token)->putJson("/api/control-despacho/controles/{$control['id']}", [
            'operacion_id' => (string) Str::uuid(),
            'version' => $control['version'],
            'encabezado' => ['tipo_camion' => 'contenedor', 'contenedor' => ' mscu1234567 ', 'empresa_consolidacion' => 'Consolida SpA', 'exportadora' => 'Exportadora corregida', 'referencia_embarque' => 'F025'],
            'inspeccion' => $inspeccion,
            'cierre' => ['jefe_seccion' => 'Jefa Turno', 'pallets_chep_1000' => 2],
        ])->assertOk()
            ->assertJsonPath('data.version', $control['version'] + 1)
            ->assertJsonPath('data.encabezado.contenedor', 'MSCU1234567')
            // Lo confirmado por el equipo reemplaza la sugerencia de FoliOS.
            ->assertJsonPath('data.encabezado.exportadora', 'Exportadora corregida')
            ->assertJsonPath('data.sugerido.encabezado.exportadora', 'Exportadora prueba')
            ->assertJsonPath('data.inspeccion.horometro', 'na')
            ->json('data');

        // Otro equipo con la versión anterior no pisa lo guardado.
        $this->conToken($token)->putJson("/api/control-despacho/controles/{$control['id']}", [
            'operacion_id' => (string) Str::uuid(), 'version' => $control['version'], 'cierre' => ['sello_lavado' => 'X1'],
        ])->assertConflict();
        $this->conToken($token)->putJson("/api/control-despacho/controles/{$control['id']}", [
            'operacion_id' => (string) Str::uuid(), 'version' => $guardado['version'], 'inspeccion' => ['puertas' => 'quizas'],
        ])->assertUnprocessable()->assertJsonValidationErrors('inspeccion.puertas');

        $posicionado = $this->posicion($token, $control['id'], $segundo->numero_folio, 2, ['temperatura' => 1.2])->assertOk()->json('data');
        $carga->update(['numero_orden_externa' => 'CAMBIADA-EN-CALENDARIO']);
        $cerrada = $this->cerrar($token, $control['id'], $posicionado['version'])
            ->assertOk()
            ->assertJsonPath('data.estado', 'cerrado')
            ->assertJsonPath('data.referencia_embarque', 'F025')
            ->assertJsonPath('data.cierre.responsable', $usuario->name)
            ->assertJsonPath('data.encabezado.empresa_consolidacion', 'Consolida SpA')
            ->assertJsonPath('data.faltantes_cierre', [])
            ->json('data');
        $registro = ControlDespacho::query()->findOrFail($control['id']);
        $this->assertSame('agrorosario', $registro->encabezado['frigorifico_tipo']);
        $this->assertSame(2, collect($registro->planilla_cerrada['pallets'])->whereNotNull('posicion')->count());

        // La T° de pulpa no bloquea el cierre, pero sí la impresión: se completa con la planilla cerrada.
        $this->assertSame(["Falta la T° de pulpa de 1 pallets: {$primero->numero_folio}."], $cerrada['faltantes_impresion']);
        $this->conToken($token)->get("/api/control-despacho/controles/{$control['id']}/planilla.xlsx")
            ->assertUnprocessable()
            ->assertJsonPath('codigo', 'faltan_datos_impresion')
            ->assertJsonPath('message', "Antes de imprimir: Falta la T° de pulpa de 1 pallets: {$primero->numero_folio}.");
        $pallets = collect($cerrada['pallets'])->keyBy('numero_folio');
        // Lo ya firmado no se cambia: solo se completan las que faltan.
        $this->conToken($token)->postJson("/api/control-despacho/controles/{$control['id']}/temperaturas", [
            'operacion_id' => (string) Str::uuid(),
            'temperaturas' => [['posicion_id' => $pallets[$segundo->numero_folio]['posicion']['id'], 'temperatura' => 0.1]],
        ])->assertUnprocessable()->assertJsonPath('message', "La T° de pulpa del folio {$segundo->numero_folio} ya está registrada: con la planilla cerrada solo se completan las que faltan.");
        // Oficina también completa, sin PDA.
        $completa = $this->actingAs($contexto['administrador'], 'sanctum')->postJson("/api/control-despacho/controles/{$control['id']}/temperaturas", [
            'operacion_id' => (string) Str::uuid(),
            'temperaturas' => [['posicion_id' => $pallets[$primero->numero_folio]['posicion']['id'], 'temperatura' => -0.3]],
        ])->assertOk()->assertJsonPath('data.faltantes_impresion', [])->assertJsonPath('data.estado', 'cerrado')->json('data');
        $this->assertEquals(-0.3, collect(ControlDespacho::query()->findOrFail($control['id'])->planilla_cerrada['pallets'])->firstWhere('numero_folio', $primero->numero_folio)['posicion']['temperatura']);
        $this->conToken($token)->get("/api/control-despacho/controles/{$control['id']}/planilla.xlsx")->assertOk();

        $this->conToken($token)->putJson("/api/control-despacho/controles/{$control['id']}", [
            'operacion_id' => (string) Str::uuid(), 'version' => $cerrada['version'], 'cierre' => ['sello_lavado' => 'X1'],
        ])->assertUnprocessable()->assertJsonPath('message', 'La planilla está cerrada. Supervisión puede reabrirla con un motivo.');

        // Solo supervisión reabre, con motivo.
        $this->conToken($token)->postJson("/api/control-despacho/controles/{$control['id']}/reabrir", [
            'operacion_id' => (string) Str::uuid(), 'version' => $cerrada['version'], 'motivo' => 'Faltó el termógrafo',
        ])->assertForbidden();
        $this->actingAs($contexto['administrador'], 'sanctum')->postJson("/api/control-despacho/controles/{$control['id']}/reabrir", [
            'operacion_id' => (string) Str::uuid(), 'version' => $completa['version'], 'motivo' => 'Faltó el termógrafo de control',
        ])->assertOk()
            ->assertJsonPath('data.estado', 'borrador')
            ->assertJsonPath('data.reaperturas.0.motivo', 'Faltó el termógrafo de control');
    }

    public function test_la_planilla_xlsx_usa_la_plantilla_oficial_y_continua_en_otra_hoja(): void
    {
        $contexto = $this->crearContextoFrio(2, 'R24C');
        [$primero, $segundo] = $contexto['folios'];
        $carga = $this->crearCargaPublicada($contexto['despachador'], $contexto['anden'], [$primero, $segundo]);
        $this->enviarAlAnden($contexto, $carga, $primero);
        $this->enviarAlAnden($contexto, $carga, $segundo);
        [$token] = $this->consolidador('R24C');
        $control = $this->iniciar($token, $carga);
        $this->posicion($token, $control['id'], $primero->numero_folio, 1, ['temperatura' => 0.5, 'cajas' => 80])->assertOk();
        $control = $this->posicion($token, $control['id'], $segundo->numero_folio, 24, ['codigo_pe' => 'E'])->assertOk()->json('data');
        $this->conToken($token)->putJson("/api/control-despacho/controles/{$control['id']}", [
            'operacion_id' => (string) Str::uuid(), 'version' => $control['version'],
            'encabezado' => ['tipo_camion' => 'thermo', 'patente_camion' => 'abcd12', 'referencia_embarque' => 'F025'],
            'inspeccion' => ['puertas' => 'no'],
            'cierre' => ['observaciones' => 'Carga revisada sin observaciones relevantes para el cliente final.'],
        ])->assertOk();

        $this->conToken($token)->get("/api/control-despacho/controles/{$control['id']}/planilla.xlsx")
            ->assertUnprocessable()->assertJsonPath('codigo', 'faltan_datos_impresion');
        $posicion = collect($this->conToken($token)->getJson("/api/control-despacho/controles/{$control['id']}")->json('data.pallets'))
            ->firstWhere('numero_folio', $segundo->numero_folio)['posicion']['id'];
        $this->conToken($token)->postJson("/api/control-despacho/controles/{$control['id']}/temperaturas", [
            'operacion_id' => (string) Str::uuid(), 'temperaturas' => [['posicion_id' => $posicion, 'temperatura' => 1.5]],
        ])->assertOk()->assertJsonPath('data.faltantes_impresion', []);

        $respuesta = $this->conToken($token)->get("/api/control-despacho/controles/{$control['id']}/planilla.xlsx")->assertOk();
        $this->assertStringContainsString('R-24_F025.xlsx', (string) $respuesta->headers->get('content-disposition'));
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($respuesta->baseResponse->getFile()->getPathname()));
        $libro = $zip->getFromName('xl/workbook.xml');
        $primera = $zip->getFromName('xl/worksheets/sheet1.xml');
        $segunda = $zip->getFromName('xl/worksheets/sheet2.xml');
        $zip->close();

        $this->assertStringContainsString('PLANILLA CONTROL DESPACHO (2)', $libro);
        $this->assertStringContainsString($primero->numero_folio, $primera);
        $this->assertStringContainsString('ABCD12', $primera);
        $this->assertStringContainsString('<c r="AD6"', $primera);
        $this->assertMatchesRegularExpression('/<c r="AD6"[^>]*t="inlineStr"><is><t xml:space="preserve">X<\/t>/', $primera);
        $this->assertMatchesRegularExpression('/<c r="N27"[^>]*t="inlineStr"><is><t xml:space="preserve">X<\/t>/', $primera);
        $this->assertStringContainsString('BORRADOR: planilla sin cerrar', $primera);
        foreach ([$primera, $segunda] as $hoja) {
            $this->assertStringContainsString('Embarque F025', $hoja);
            $this->assertMatchesRegularExpression('/<c r="F8"[^>]*>.*?F025/s', $hoja);
        }
        $this->assertStringNotContainsString($segundo->numero_folio, $primera);
        // La hoja 2 parte en 23 | 24: la posición 24 es la primera fila de la derecha.
        $this->assertMatchesRegularExpression('/<c r="T33"[^>]*t="inlineStr"><is><t xml:space="preserve">'.preg_quote($segundo->numero_folio, '/').'<\/t>/', $segunda);
        $this->assertMatchesRegularExpression('/<c r="Q33"[^>]*><v>24<\/v>/', $segunda);
        $this->assertMatchesRegularExpression('/<c r="B33"[^>]*><v>23<\/v>/', $segunda);
    }

    public function test_las_fotos_son_opcionales_e_idempotentes(): void
    {
        Storage::fake('local');
        $contexto = $this->crearContextoFrio(1, 'R24D');
        $carga = $this->crearCargaPublicada($contexto['despachador'], $contexto['anden'], $contexto['folios']);
        $this->enviarAlAnden($contexto, $carga, $contexto['folios'][0]);
        [$token] = $this->consolidador('R24D');
        $control = $this->iniciar($token, $carga);
        $catalogo = $this->conToken($token)->getJson('/api/control-despacho/catalogo')->assertOk()->json('data');
        // El set del equipo de consolidación, en el orden en que se toma.
        $this->assertSame([
            'camion_patentes', 'contenedor', 'sello_lavado', 'placa_contenedor', 'seteo_equipo', 'ventilacion',
            'unidad_vacia', 'temperatura_pulpa', 'primera_carga', 'mitad_carga', 'carton_bufandas', 'segundo_termografo', 'cierre_carga',
            'sello_cierre', 'trasera_cierre', 'arranque_equipo', 'general',
        ], collect($catalogo['tipos_foto'])->pluck('clave')->all());
        $this->assertSame(['exterior', 'interior', 'cierre', 'otras'], collect($catalogo['grupos_foto'])->pluck('clave')->all());
        $this->assertSame([], collect($catalogo['tipos_foto'])->pluck('grupo')->diff(collect($catalogo['grupos_foto'])->pluck('clave'))->values()->all());
        $this->assertSame(['general'], collect($catalogo['tipos_foto'])->where('obligatoria', false)->pluck('clave')->values()->all());
        $this->assertFalse($catalogo['exige_fotos']);
        $this->assertTrue((require config_path('despacho.php'))['control_exige_fotos'], 'Sin variable en el .env, el set oficial se exige.');
        $this->assertSame(['P' => 'Punta', 'E' => 'Espejo'], collect($catalogo['orientaciones'])->pluck('nombre', 'clave')->all());

        $operacion = (string) Str::uuid();
        $archivo = UploadedFile::fake()->image('contenedor.jpg', 640, 480);
        $foto = $this->conToken($token)->post("/api/control-despacho/controles/{$control['id']}/fotos", ['tipo' => 'general', 'operacion_id' => $operacion, 'archivo' => $archivo])
            ->assertCreated()->json('data');
        $this->conToken($token)->post("/api/control-despacho/controles/{$control['id']}/fotos", ['tipo' => 'general', 'operacion_id' => $operacion, 'archivo' => $archivo])
            ->assertOk()->assertJsonPath('data.id', $foto['id']);
        $this->conToken($token)->get($foto['miniatura_url'])->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->conToken($token)->getJson("/api/control-despacho/controles/{$control['id']}")->assertOk()->assertJsonCount(1, 'data.fotos');

        $this->conToken($token)->deleteJson("/api/control-despacho/controles/{$control['id']}/fotos/{$foto['id']}")->assertNoContent();
        $this->conToken($token)->getJson("/api/control-despacho/controles/{$control['id']}")->assertOk()->assertJsonCount(0, 'data.fotos');
    }

    public function test_el_set_fotografico_marca_pendientes_y_solo_bloquea_el_cierre_cuando_se_exige(): void
    {
        Storage::fake('local');
        $contexto = $this->crearContextoFrio(1, 'R24F');
        $folio = $contexto['folios'][0];
        $carga = $this->crearCargaPublicada($contexto['despachador'], $contexto['anden'], [$folio]);
        $this->enviarAlAnden($contexto, $carga, $folio);
        [$token] = $this->consolidador('R24F');
        $control = $this->iniciar($token, $carga);
        $control = $this->posicion($token, $control['id'], $folio->numero_folio, 1, ['temperatura' => 0.2])->assertOk()->json('data');
        $guardado = $this->conToken($token)->putJson("/api/control-despacho/controles/{$control['id']}", [
            'operacion_id' => (string) Str::uuid(), 'version' => $control['version'],
            'encabezado' => ['tipo_camion' => 'thermo', 'referencia_embarque' => 'INS-778', 'termografo_1' => 'TG-1'],
            'inspeccion' => collect(FormularioControlDespacho::inspeccion())->map(fn (): string => 'si')->all(),
        ])->assertOk()->json('data');
        // En un thermo sin segundo termógrafo no se piden las fotos propias del contenedor.
        $this->assertSame([
            'camion_patentes', 'seteo_equipo', 'unidad_vacia', 'temperatura_pulpa', 'primera_carga', 'mitad_carga', 'cierre_carga',
            'sello_cierre', 'trasera_cierre', 'arranque_equipo',
        ], collect($guardado['fotos_pendientes'])->pluck('tipo')->all());
        // La pizarra identificatoria sale del encabezado; lo que falta queda por completar.
        $pizarra = collect($guardado['pizarra'])->pluck('valor', 'clave');
        $this->assertSame(['instructivo', 'contenedor', 'planta', 'exportadora', 'fecha_carga'], $pizarra->keys()->all());
        $this->assertSame('INS-778', $pizarra['instructivo']);
        $this->assertSame('Agrorosario', $pizarra['planta']);
        $this->assertNull($pizarra['contenedor']);
        $this->assertMatchesRegularExpression('/^\d{2}-\d{2}-\d{4}$/', $pizarra['fecha_carga']);

        $guardado = $this->conToken($token)->putJson("/api/control-despacho/controles/{$control['id']}", [
            'operacion_id' => (string) Str::uuid(), 'version' => $guardado['version'],
            'encabezado' => ['tipo_camion' => 'contenedor', 'contenedor' => 'MSKU1234565', 'termografo_2' => 'TG-2'],
        ])->assertOk()->json('data');
        $pendientes = collect($guardado['fotos_pendientes'])->keyBy('tipo');
        $this->assertSame([
            'camion_patentes', 'contenedor', 'sello_lavado', 'placa_contenedor', 'seteo_equipo', 'ventilacion',
            'unidad_vacia', 'temperatura_pulpa', 'primera_carga', 'mitad_carga', 'carton_bufandas', 'segundo_termografo', 'cierre_carga',
            'sello_cierre', 'trasera_cierre', 'arranque_equipo',
        ], $pendientes->keys()->all());
        $this->assertSame('MSKU1234565', collect($guardado['pizarra'])->pluck('valor', 'clave')['contenedor']);

        // La toma de temperatura se pide una por pallet ubicado.
        $this->assertSame(1, $pendientes['temperatura_pulpa']['requeridas']);
        $this->conToken($token)->post("/api/control-despacho/controles/{$control['id']}/fotos", [
            'tipo' => 'temperatura_pulpa', 'operacion_id' => (string) Str::uuid(), 'archivo' => UploadedFile::fake()->image('t.jpg', 320, 240),
        ])->assertCreated();
        $detalle = $this->conToken($token)->getJson("/api/control-despacho/controles/{$control['id']}")->assertOk()->json('data');
        $this->assertNull(collect($detalle['fotos_pendientes'])->firstWhere('tipo', 'temperatura_pulpa'));
        $this->assertSame([], $detalle['faltantes_cierre'], 'Sin exigir el set, las fotos no bloquean el cierre.');
        $this->assertSame(
            [['tipo' => 'temperatura_pulpa', 'nombre' => 'Temperatura de pulpa antes de cargar', 'requeridas' => 3, 'tomadas' => 1]],
            collect(FormularioControlDespacho::fotosPendientes(['tipo_camion' => 'thermo'], ['temperatura_pulpa' => 1], 3))->where('tipo', 'temperatura_pulpa')->values()->all(),
        );

        config(['despacho.control_exige_fotos' => true]);
        $this->cerrar($token, $control['id'], $detalle['version'])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Antes de cerrar la planilla: Faltan fotos: Camión y patentes, Contenedor, Sello de lavado, Placa de información del contenedor, Pantalla del equipo de frío con el seteo, Ventilación, Unidad vacía por dentro, Primera carga al fondo, Mitad de la carga, Cartón piso y bufandas, Segundo termógrafo, Final de la carga y cierre, Sello de cierre, Vista trasera con el cierre completo, Pantalla al arrancar el equipo de frío.');
        config(['despacho.control_exige_fotos' => false]);
        $this->cerrar($token, $control['id'], $detalle['version'])->assertOk()->assertJsonPath('data.estado', 'cerrado');
    }

    public function test_al_cerrar_las_fotos_pasan_a_un_pdf_y_se_borran_los_archivos_sueltos(): void
    {
        Storage::fake('local');
        $contexto = $this->crearContextoFrio(1, 'R24G');
        $folio = $contexto['folios'][0];
        $carga = $this->crearCargaPublicada($contexto['despachador'], $contexto['anden'], [$folio]);
        $this->enviarAlAnden($contexto, $carga, $folio);
        [$token] = $this->consolidador('R24G');
        $control = $this->iniciar($token, $carga);
        $control = $this->posicion($token, $control['id'], $folio->numero_folio, 1, ['temperatura' => 0.2])->assertOk()->json('data');
        $guardado = $this->conToken($token)->putJson("/api/control-despacho/controles/{$control['id']}", [
            'operacion_id' => (string) Str::uuid(), 'version' => $control['version'],
            'encabezado' => ['tipo_camion' => 'thermo', 'patente_camion' => 'ABCD12'],
            'inspeccion' => collect(FormularioControlDespacho::inspeccion())->map(fn (): string => 'si')->all(),
        ])->assertOk()->json('data');

        // Al subir, la foto se guarda comprimida: JPEG de hasta 1280 px, no el original del equipo.
        $subir = fn (string $tipo, int $ancho, int $alto) => $this->conToken($token)->post("/api/control-despacho/controles/{$control['id']}/fotos", [
            'tipo' => $tipo, 'operacion_id' => (string) Str::uuid(), 'archivo' => UploadedFile::fake()->image("{$tipo}.png", $ancho, $alto),
        ])->assertCreated()->json('data');
        $patente = $subir('camion_patentes', 3200, 2400);
        $cierre = $subir('cierre_carga', 800, 1200);
        $this->assertSame([1280, 960], [$patente['ancho'], $patente['alto']]);
        $rutas = FotoControlDespacho::query()->pluck('ruta')->all();
        $this->assertCount(2, $rutas);
        foreach ($rutas as $ruta) {
            $this->assertStringEndsWith('.jpg', $ruta);
            $this->assertStringStartsWith("\xFF\xD8", Storage::disk('local')->get($ruta));
        }
        $this->conToken($token)->get("/api/control-despacho/controles/{$control['id']}/fotos.pdf")->assertUnprocessable();

        $carga->update(['numero_orden_externa' => 'CAMBIADA-EN-CALENDARIO']);
        $cerrada = $this->cerrar($token, $control['id'], $guardado['version'])->assertOk()
            ->assertJsonPath('data.fotos_pdf.cantidad', 2)
            ->assertJsonPath('data.fotos.0.archivada', true)
            ->assertJsonPath('data.fotos.0.miniatura_url', null)
            ->json('data');
        // En el servidor queda solo el PDF.
        $this->assertSame([], array_values(array_filter(Storage::disk('local')->allFiles("control-despacho/{$control['id']}"), fn (string $ruta): bool => ! str_ends_with($ruta, '.pdf'))));
        $this->assertCount(1, Storage::disk('local')->allFiles("control-despacho/{$control['id']}"));
        $this->conToken($token)->get($patente['miniatura_url'])->assertNotFound();
        $pdf = $this->conToken($token)->get("/api/control-despacho/controles/{$control['id']}/fotos.pdf")
            ->assertOk()->assertHeader('Content-Type', 'application/pdf')->streamedContent();
        $this->assertStringStartsWith('%PDF-1.4', $pdf);
        $this->assertStringContainsString(iconv('UTF-8', 'Windows-1252', 'Camión y patentes'), $pdf);
        $this->assertStringContainsString('Final de la carga y cierre', $pdf);
        $this->assertStringContainsString('Patente ABCD12', $pdf);
        $this->assertSame(1, preg_match_all('#/Type /Page /Parent#', $pdf));

        // Reabierta: se quita una foto ya archivada y se agrega otra; al cerrar, el PDF se rearma.
        $reabierta = $this->actingAs($contexto['administrador'], 'sanctum')->postJson("/api/control-despacho/controles/{$control['id']}/reabrir", [
            'operacion_id' => (string) Str::uuid(), 'version' => $cerrada['version'], 'motivo' => 'Falta la foto de la mitad de la carga',
        ])->assertOk()->json('data');
        $this->conToken($token)->deleteJson("/api/control-despacho/controles/{$control['id']}/fotos/{$cierre['id']}")->assertNoContent();
        $subir('mitad_carga', 1000, 700);
        $anterior = ControlDespacho::query()->findOrFail($control['id'])->fotos_pdf_ruta;
        $recerrada = $this->cerrar($token, $control['id'], $reabierta['version'])->assertOk()->assertJsonPath('data.fotos_pdf.cantidad', 2)->json('data');
        $this->assertFalse(Storage::disk('local')->exists($anterior));
        $archivos = Storage::disk('local')->allFiles("control-despacho/{$control['id']}");
        $this->assertCount(1, $archivos);
        $nuevo = Storage::disk('local')->get($archivos[0]);
        $this->assertStringContainsString('Mitad de la carga', $nuevo);
        $this->assertStringNotContainsString('Final de la carga y cierre', $nuevo);
        // La foto que venía del PDF anterior se rescató intacta.
        $archivada = FotoControlDespacho::query()->findOrFail($patente['id']);
        $this->assertStringStartsWith("\xFF\xD8", substr($nuevo, $archivada->pdf_offset, $archivada->pdf_longitud));
        $this->assertEqualsCanonicalizing(['camion_patentes', 'mitad_carga'], collect($recerrada['fotos'])->pluck('tipo')->all());
    }

    public function test_solo_consolidacion_registra_y_oficina_consulta_el_listado(): void
    {
        $contexto = $this->crearContextoFrio(1, 'R24E');
        $folio = $contexto['folios'][0];
        $carga = $this->crearCargaPublicada($contexto['despachador'], $contexto['anden'], [$folio]);
        $this->enviarAlAnden($contexto, $carga, $folio);

        // El camarero no tiene el módulo; el despachador sin perfil tampoco.
        $this->conToken($contexto['token'])->getJson('/api/control-despacho/cargas')->assertForbidden();
        $this->conToken($contexto['tokenOficina'])->postJson("/api/control-despacho/cargas/{$carga->id}/control", ['operacion_id' => (string) Str::uuid()])->assertForbidden();

        [$token, $usuario] = $this->consolidador('R24E');
        $control = $this->iniciar($token, $carga);

        // La identidad de Oficina publica los permisos: sin ellos la página creía no tener acceso.
        $this->actingAs($usuario, 'sanctum')->getJson('/api/acceso-oficina')
            ->assertOk()
            ->assertJsonPath('usuario.puede_consultar_control_despacho', true)
            ->assertJsonPath('usuario.puede_registrar_control_despacho', true)
            ->assertJsonPath('usuario.puede_reabrir_control_despacho', false);
        $this->posicion($token, $control['id'], $folio->numero_folio, 1)->assertOk();

        $consulta = User::factory()->create(['rol' => RolUsuario::Consulta, 'activo' => true]);
        $consulta->perfilAcceso()->associate(PerfilAcceso::query()->create([
            'codigo' => 'CONSULTA_R24', 'nombre' => 'Consulta R-24', 'rol_base' => RolUsuario::Consulta,
            'modulos' => ['frigorifico.control-despacho'], 'modulos_tablet' => [], 'activo' => true,
        ]))->save();
        $this->actingAs($consulta, 'sanctum')->getJson('/api/control-despacho/controles?buscar='.$folio->numero_folio)
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.carga.codigo', $carga->codigo)
            ->assertJsonPath('data.0.pallets', 1)
            ->assertJsonPath('data.0.estado', 'borrador');
        $this->actingAs($consulta, 'sanctum')->getJson('/api/control-despacho/controles?estado=cerrado')->assertOk()->assertJsonPath('meta.total', 0);
        $this->actingAs($consulta, 'sanctum')->postJson("/api/control-despacho/controles/{$control['id']}/cerrar", ['operacion_id' => (string) Str::uuid(), 'version' => 1])->assertForbidden();
    }

    /** @return array{0: string, 1: User} */
    private function consolidador(string $sufijo): array
    {
        $usuario = User::factory()->create(['rol' => RolUsuario::Despachador, 'activo' => true]);
        $usuario->perfilAcceso()->associate(PerfilAcceso::query()->where('codigo', 'CONSOLIDACION')->firstOrFail())->save();
        $dispositivo = Dispositivo::create(['codigo' => "PDA-{$sufijo}", 'nombre' => "PDA {$sufijo}"]);

        return [$usuario->crearTokenParaDispositivo($dispositivo, "pda-{$sufijo}", ['tablet:consolidacion'])->plainTextToken, $usuario];
    }

    /** @return array<string, mixed> */
    private function iniciar(string $token, Carga $carga): array
    {
        return $this->conToken($token)->postJson("/api/control-despacho/cargas/{$carga->id}/control", ['operacion_id' => (string) Str::uuid()])
            ->assertOk()->json('data');
    }

    /** @param  array<string, mixed>  $extra */
    private function posicion(string $token, string $control, string $folio, int $posicion, array $extra = [], ?string $operacion = null, ?string $generadoAt = null): TestResponse
    {
        return $this->conToken($token)->postJson("/api/control-despacho/controles/{$control}/posiciones", [
            'operacion_id' => $operacion ?? (string) Str::uuid(),
            'numero_folio' => $folio,
            'posicion' => $posicion,
            'generado_dispositivo_at' => $generadoAt ?? now()->toAtomString(),
            ...$extra,
        ]);
    }

    private function cerrar(string $token, string $control, int $version): TestResponse
    {
        return $this->conToken($token)->postJson("/api/control-despacho/controles/{$control}/cerrar", ['operacion_id' => (string) Str::uuid(), 'version' => $version]);
    }
}

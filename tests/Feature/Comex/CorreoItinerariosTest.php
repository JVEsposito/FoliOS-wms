<?php

namespace Tests\Feature\Comex;

use App\Comex\Itinerarios\LeerFuenteRecibida;
use App\Comex\Models\ItinerarioFuente;
use App\Enums\RolUsuario;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Itinerarios que llegan por correo: entran en revisión, nunca se publican solos. */
class CorreoItinerariosTest extends TestCase
{
    use PreparaOperacionComex;
    use RefreshDatabase;

    private const RUTA = '/api/comex/itinerarios/correo';

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararComex();
        Storage::fake('local');
        Queue::fake();
        User::factory()->create(['rol' => RolUsuario::Administrador, 'activo' => true, 'email' => 'itinerarios@planta.cl']);
        config(['comex.itinerarios.correo' => [
            'token' => 'secreto-de-prueba', 'usuario' => 'itinerarios@planta.cl', 'remitentes' => ['@forwarder.cl', 'ops@naviera.com'], 'adjuntos_por_correo' => 5,
        ]]);
    }

    private function pdf(): string
    {
        return (string) file_get_contents(__DIR__.'/fixtures/itinerarios/itinerario-prueba.pdf');
    }

    public function test_recibe_pdf_como_archivo_o_base64_y_los_deja_en_cola_para_leer(): void
    {
        $respuesta = $this->withHeader('X-FoliOS-Token', 'secreto-de-prueba')->post(self::RUTA, [
            'remitente' => 'Operaciones <Ops@Forwarder.cl>',
            'asunto' => 'Itinerario semana 49',
            'recibido_at' => '2026-11-30T08:15:00-03:00',
            'adjuntos' => [UploadedFile::fake()->createWithContent('itinerario-s49.pdf', $this->pdf()), UploadedFile::fake()->createWithContent('logo.png', 'png')],
        ], ['Accept' => 'application/json'])->assertStatus(202);
        $this->assertCount(1, $respuesta->json('data.recibidas'));
        $this->assertSame([['archivo' => 'logo.png', 'motivo' => 'No es un PDF o supera el tamaño permitido.']], $respuesta->json('data.ignoradas'));

        $fuente = ItinerarioFuente::query()->sole();
        $this->assertSame(ItinerarioFuente::SIN_LECTURA, $fuente->estado);
        $this->assertSame('correo', $fuente->origen);
        $this->assertSame('Itinerario semana 49', $fuente->correo['asunto']);
        $this->assertSame('Correo de operaciones <ops@forwarder.cl>', $fuente->subido_por_nombre);
        Queue::assertPushed(LeerFuenteRecibida::class, fn (LeerFuenteRecibida $job): bool => $job->fuenteId === $fuente->id);

        // El mismo PDF reenviado por otra vía (Power Automate manda base64) no se duplica.
        $this->withHeader('X-FoliOS-Token', 'secreto-de-prueba')->postJson(self::RUTA, [
            'remitente' => 'ops@naviera.com',
            'adjuntos_base64' => [['nombre' => 'copia.pdf', 'contenido' => base64_encode($this->pdf())], ['nombre' => 'falso.pdf', 'contenido' => base64_encode('no soy pdf')]],
        ])->assertOk()->assertJsonPath('data.repetidas.0.fuente_id', $fuente->id)->assertJsonPath('data.ignoradas.0.archivo', 'falso.pdf');
        $this->assertSame(1, ItinerarioFuente::query()->count());
        Queue::assertPushed(LeerFuenteRecibida::class, 1);

        $this->getJson('/api/comex/comercial/itinerarios/fuentes/'.$fuente->id)->assertUnauthorized();
        $this->actingAs($this->administradorComex())->getJson('/api/comex/comercial/itinerarios/fuentes/'.$fuente->id)->assertOk()
            ->assertJsonPath('data.origen', 'correo')->assertJsonPath('data.correo.remitente', 'operaciones <ops@forwarder.cl>');
    }

    public function test_la_lectura_en_cola_deja_la_fuente_en_revision_o_sin_lectura_con_el_motivo(): void
    {
        config(['asistente.anthropic.api_key' => null]);
        $this->withHeader('X-FoliOS-Token', 'secreto-de-prueba')->postJson(self::RUTA, [
            'remitente' => 'ops@forwarder.cl', 'adjuntos_base64' => [['nombre' => 'a.pdf', 'contenido' => base64_encode($this->pdf())]],
        ])->assertStatus(202);
        $fuente = ItinerarioFuente::query()->sole();

        app()->call([new LeerFuenteRecibida($fuente->id, User::query()->where('email', 'itinerarios@planta.cl')->value('id')), 'handle']);

        $fuente->refresh();
        $this->assertSame(ItinerarioFuente::SIN_LECTURA, $fuente->estado);
        $this->assertStringStartsWith('La lectura automática requiere la conexión Anthropic', $fuente->lectura['error']);
    }

    public function test_exige_token_remitente_permitido_usuario_configurado_y_adjuntos(): void
    {
        $correo = ['remitente' => 'ops@forwarder.cl', 'adjuntos_base64' => [['nombre' => 'a.pdf', 'contenido' => base64_encode($this->pdf())]]];
        $this->postJson(self::RUTA, $correo)->assertUnauthorized();
        $this->withHeader('X-FoliOS-Token', 'otro')->postJson(self::RUTA, $correo)->assertUnauthorized();
        $this->withHeader('X-FoliOS-Token', 'secreto-de-prueba')->postJson(self::RUTA, [...$correo, 'remitente' => 'alguien@spam.com'])->assertForbidden();
        $this->withHeader('X-FoliOS-Token', 'secreto-de-prueba')->postJson(self::RUTA, ['remitente' => 'ops@forwarder.cl'])->assertUnprocessable()
            ->assertJsonValidationErrors('adjuntos');

        config(['comex.itinerarios.correo.usuario' => 'nadie@planta.cl']);
        $this->withHeader('X-FoliOS-Token', 'secreto-de-prueba')->postJson(self::RUTA, $correo)->assertServiceUnavailable();

        config(['comex.itinerarios.correo.token' => null]);
        $this->withHeader('X-FoliOS-Token', 'secreto-de-prueba')->postJson(self::RUTA, $correo)->assertNotFound();
        $this->assertSame(0, ItinerarioFuente::query()->count());
        Queue::assertNothingPushed();
    }
}

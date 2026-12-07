<?php

namespace Tests\Feature\Api;

use App\Enums\EstadoLoteMateriaPrima;
use App\Enums\RolUsuario;
use App\Models\Cliente;
use App\Models\EventoRecepcionRomana;
use App\Models\GuiaRecepcionRomana;
use App\Models\LoteMateriaPrima;
use App\Models\MovimientoEnvase;
use App\Models\ProductorCsg;
use App\Models\RecepcionRomana;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Concerns\PreparaInspeccionesEnvases;
use Tests\Concerns\PreparaRecepcionValidadaCorregible;
use Tests\TestCase;

/** La digitadora eligió mal el cliente: todo pasa al correcto, como si siempre hubiera sido suyo. */
class CorreccionClienteRecepcionTest extends TestCase
{
    use PreparaInspeccionesEnvases, PreparaRecepcionValidadaCorregible, RefreshDatabase;

    private const MOTIVO = 'Se eligió LA AGUADA; la guía es del otro cliente.';

    public function test_corrige_el_cliente_en_recepcion_guias_lotes_y_cuenta_de_envases(): void
    {
        [$recepcion, $segmentos] = $this->recepcionCerradaConDosGuias(dosCsg: true);
        $lote = $this->lote($segmentos[0]);
        $anterior = $recepcion->cliente_id;
        $nuevo = $this->clienteNuevo();
        $this->assertGreaterThan(0, MovimientoEnvase::where('recepcion_romana_id', $recepcion->id)->count());

        $this->comoAdministrador()->putJson($this->ruta($recepcion), $this->payload($recepcion->refresh(), $nuevo))->assertOk()
            ->assertJsonPath('data.cliente.id', $nuevo->id)
            ->assertJsonPath('data.cliente.nombre', 'Cliente nuevo');

        $corregida = $recepcion->refresh();
        $this->assertSame($nuevo->id, $corregida->cliente_id);
        $this->assertSame('Cliente nuevo', $corregida->cliente_nombre_snapshot);
        $this->assertSame('CLI-NUEVO', $corregida->cliente_codigo_snapshot);
        $this->assertSame([$nuevo->id], GuiaRecepcionRomana::where('recepcion_romana_id', $recepcion->id)->pluck('cliente_id')->unique()->values()->all());
        $this->assertSame([$nuevo->id], MovimientoEnvase::where('recepcion_romana_id', $recepcion->id)->pluck('cliente_id')->unique()->values()->all());
        $this->assertSame($nuevo->id, $lote->refresh()->cliente_id);
        $this->assertSame(0, MovimientoEnvase::where('recepcion_romana_id', $recepcion->id)->where('cliente_id', $anterior)->count());
        $evento = EventoRecepcionRomana::where('recepcion_romana_id', $recepcion->id)->where('tipo', 'cliente_corregido')->sole();
        $this->assertSame('Cliente corrección → Cliente nuevo', $evento->datos['resumen']);
        $this->assertSame(self::MOTIVO, $evento->datos['motivo']);
        $this->assertSame($anterior, $evento->datos['cliente_anterior']['id']);
    }

    public function test_reintento_devuelve_lo_mismo_y_otro_contenido_es_409(): void
    {
        [$recepcion] = $this->recepcionCerradaConDosGuias(dosCsg: true);
        $nuevo = $this->clienteNuevo();
        $payload = $this->payload($recepcion, $nuevo);

        $this->comoAdministrador()->putJson($this->ruta($recepcion), $payload)->assertOk();
        $this->putJson($this->ruta($recepcion), $payload)->assertOk()->assertJsonPath('data.cliente.id', $nuevo->id);
        $this->putJson($this->ruta($recepcion), [...$payload, 'motivo' => 'Otro motivo distinto del primero.'])->assertConflict();
        $this->assertSame(1, EventoRecepcionRomana::where('recepcion_romana_id', $recepcion->id)->where('tipo', 'cliente_corregido')->count());
    }

    public function test_rechaza_guia_ya_usada_por_el_cliente_nuevo(): void
    {
        [$recepcion] = $this->recepcionCerradaConDosGuias(dosCsg: true);
        $nuevo = $this->clienteNuevo();
        $guia = GuiaRecepcionRomana::where('recepcion_romana_id', $recepcion->id)->where('numero_guia_despacho', '1511')->sole();
        $otra = $recepcion->replicate(['numero_recepcion', 'operacion_id', 'guia_vigente'])->fill(['numero_recepcion' => 'REC-OTRA-0001',
            'operacion_id' => (string) Str::uuid(), 'cliente_id' => $nuevo->id]);
        $otra->save();
        GuiaRecepcionRomana::create([...$guia->only(['temporada_id', 'envases']), 'cliente_id' => $nuevo->id,
            'recepcion_romana_id' => $otra->id, 'secuencia' => 1, 'numero_guia_despacho' => '1511', 'vigente' => 1]);

        $this->comoAdministrador()->putJson($this->ruta($recepcion), $this->payload($recepcion, $nuevo))->assertUnprocessable()
            ->assertJsonPath('errors.cliente_id.0', 'La guía 1511 ya está registrada para Cliente nuevo en REC-OTRA-0001.');
        $this->assertSinCambios($recepcion);
    }

    public function test_rechaza_csg_no_asociado_al_cliente_nuevo(): void
    {
        [$recepcion] = $this->recepcionCerradaConDosGuias(dosCsg: true);
        $nuevo = $this->clienteNuevo(asociarProductores: false);

        $this->comoAdministrador()->putJson($this->ruta($recepcion), $this->payload($recepcion, $nuevo))->assertUnprocessable()
            ->assertJsonPath('errors.cliente_id.0', 'El CSG CSG-CORR no está asociado a Cliente nuevo en esta temporada.');
        $this->assertSinCambios($recepcion);
    }

    public function test_rechaza_si_un_lote_ya_esta_en_proceso(): void
    {
        [$recepcion, $segmentos] = $this->recepcionCerradaConDosGuias(dosCsg: true);
        $this->lote($segmentos[0])->update(['estado' => EstadoLoteMateriaPrima::EntregaParcialProceso]);
        $nuevo = $this->clienteNuevo();

        $this->comoAdministrador()->putJson($this->ruta($recepcion), $this->payload($recepcion->refresh(), $nuevo))->assertConflict()
            ->assertJsonPath('message', 'El lote LOTE-CORR-1 ya entró a proceso. Sácalo de la orden o anula la entrega antes de corregir el cliente.');
        $this->assertSinCambios($recepcion);
        $this->assertNotSame($nuevo->id, LoteMateriaPrima::where('recepcion_romana_id', $recepcion->id)->sole()->cliente_id);
    }

    public function test_rechaza_mismo_cliente_y_solo_administrador(): void
    {
        [$recepcion] = $this->recepcionCerradaConDosGuias(dosCsg: true);
        $nuevo = $this->clienteNuevo();

        $this->actingAs(User::factory()->create(['rol' => RolUsuario::OperadorRomana, 'activo' => true]), 'sanctum')
            ->putJson($this->ruta($recepcion), $this->payload($recepcion, $nuevo))->assertForbidden();
        $this->comoAdministrador()->putJson($this->ruta($recepcion), $this->payload($recepcion, Cliente::findOrFail($recepcion->cliente_id)))
            ->assertUnprocessable()->assertJsonPath('errors.cliente_id.0', 'La recepción ya es de ese cliente.');
        $this->assertSinCambios($recepcion);
    }

    private function clienteNuevo(bool $asociarProductores = true): Cliente
    {
        $cliente = Cliente::create(['codigo' => 'CLI-NUEVO', 'nombre' => 'Cliente nuevo', 'activo' => true]);
        if ($asociarProductores) {
            foreach (ProductorCsg::whereIn('codigo', ['CSG-CORR', 'CSG-CORR-B'])->get() as $productor) {
                $usuario = User::factory()->create();
                $cliente->productoresCsg()->attach($productor->id, ['id' => (string) Str::uuid(), 'activo' => true,
                    'asociado_por_user_id' => $usuario->id, 'actualizado_por_user_id' => $usuario->id]);
            }
        }

        return $cliente;
    }

    private function ruta(RecepcionRomana $recepcion): string
    {
        return "/api/romana/recepciones/{$recepcion->id}/cliente";
    }

    private function payload(RecepcionRomana $recepcion, Cliente $cliente): array
    {
        return ['operacion_id' => (string) Str::uuid(), 'version_conocida' => RecepcionRomana::findOrFail($recepcion->id)->version,
            'cliente_id' => $cliente->id, 'motivo' => self::MOTIVO];
    }

    private function assertSinCambios(RecepcionRomana $recepcion): void
    {
        $actual = RecepcionRomana::findOrFail($recepcion->id);
        $this->assertSame($recepcion->cliente_id, $actual->cliente_id);
        $this->assertSame([$recepcion->cliente_id], MovimientoEnvase::where('recepcion_romana_id', $recepcion->id)->pluck('cliente_id')->unique()->values()->all());
        $this->assertSame(0, EventoRecepcionRomana::where('recepcion_romana_id', $recepcion->id)->where('tipo', 'cliente_corregido')->count());
    }
}

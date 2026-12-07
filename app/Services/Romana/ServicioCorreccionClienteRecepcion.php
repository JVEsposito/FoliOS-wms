<?php

namespace App\Services\Romana;

use App\Enums\EstadoLoteMateriaPrima;
use App\Enums\EstadoRecepcionRomana;
use App\Enums\TipoEventoRomana;
use App\Enums\TipoMovimientoEnvase;
use App\Exceptions\ConflictoOperacion;
use App\Models\Cliente;
use App\Models\CsgValidacion;
use App\Models\DefectoRecepcionMp;
use App\Models\DetalleGuiaDespachoEnvase;
use App\Models\EventoRecepcionRomana;
use App\Models\GuiaRecepcionRomana;
use App\Models\LoteMateriaPrima;
use App\Models\MovimientoEnvase;
use App\Models\RecepcionRomana;
use App\Models\RetencionLoteSag;
use App\Models\SegmentoValidacionMp;
use App\Models\User;
use App\Services\Envases\DocumentoSalidaEnvases;
use App\Services\Envases\ServicioReasignacionEnvases;
use App\Services\Temporadas\ServicioTemporadaActiva;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Corrige el cliente de una recepción digitada con el cliente equivocado, en cualquier etapa de la temporada
 * activa. Todo pasa al cliente correcto como si siempre hubiera sido suyo: la recepción, sus guías, sus asientos de
 * la cuenta de envases (sin crear asientos nuevos), las reasignaciones de productor de esas guías, sus lotes MP con
 * sus retenciones SAG y el registro de defectos. El evento guarda el cliente anterior, el nuevo y el motivo.
 *
 * No sigue a la fruta que ya entró a proceso: un lote en una orden, con entregas o con folios PT bloquea la
 * corrección. Ver docs/MODULO_ROMANA.md.
 */
class ServicioCorreccionClienteRecepcion
{
    public function corregir(RecepcionRomana $recepcion, array $datos, User $usuario): RecepcionRomana
    {
        Gate::forUser($usuario)->authorize('corregir-recepciones-validadas');
        $payload = ['version' => (int) $datos['version_conocida'], 'cliente_id' => (string) $datos['cliente_id'],
            'motivo' => trim((string) $datos['motivo'])];
        $hash = hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

        return DB::transaction(function () use ($recepcion, $datos, $usuario, $payload, $hash): RecepcionRomana {
            $recepcion = RecepcionRomana::query()->lockForUpdate()->findOrFail($recepcion->id);
            $evento = EventoRecepcionRomana::query()->where('operacion_id', $datos['operacion_id'])->first();
            if ($evento) {
                if ($evento->recepcion_romana_id !== $recepcion->id || $evento->payload_hash !== $hash || $evento->tipo !== TipoEventoRomana::ClienteCorregido) {
                    throw new ConflictoOperacion('El identificador de operación ya fue utilizado con datos diferentes.');
                }

                return $recepcion;
            }
            if ($recepcion->estado === EstadoRecepcionRomana::Anulada || $recepcion->eliminada_at !== null) {
                throw new ConflictoOperacion('La recepción está anulada o eliminada.');
            }
            if ($recepcion->temporada_id !== app(ServicioTemporadaActiva::class)->buscar(bloquear: true)?->id) {
                throw new ConflictoOperacion('Solo se corrigen recepciones de la temporada activa.');
            }
            if ($recepcion->version !== $payload['version']) {
                throw new ConflictoOperacion('La recepción cambió. Actualiza el expediente antes de corregir el cliente.');
            }
            $anterior = Cliente::query()->findOrFail($recepcion->cliente_id);
            $nuevo = Cliente::query()->lockForUpdate()->find($payload['cliente_id']);
            if (! $nuevo || ! $nuevo->activo) {
                throw ValidationException::withMessages(['cliente_id' => 'El cliente elegido no existe o no está activo.']);
            }
            if ($nuevo->id === $anterior->id) {
                throw ValidationException::withMessages(['cliente_id' => 'La recepción ya es de ese cliente.']);
            }
            $lotes = LoteMateriaPrima::query()->where('recepcion_romana_id', $recepcion->id)
                ->where('estado', '!=', EstadoLoteMateriaPrima::Anulado->value)->lockForUpdate()->get();
            $this->asegurarCorregible($recepcion, $nuevo, $lotes);

            $this->moverAlCliente($recepcion, $nuevo, $lotes);
            $recepcion->update(['cliente_id' => $nuevo->id, 'cliente_codigo_snapshot' => $nuevo->codigo,
                'cliente_nombre_snapshot' => $nuevo->nombre, 'version' => $recepcion->version + 1]);
            EventoRecepcionRomana::create([
                'operacion_id' => $datos['operacion_id'], 'payload_hash' => $hash, 'recepcion_romana_id' => $recepcion->id,
                'tipo' => TipoEventoRomana::ClienteCorregido, 'estado_anterior' => $recepcion->estado, 'estado_nuevo' => $recepcion->estado,
                'user_id' => $usuario->id, 'ocurrido_at' => CarbonImmutable::now(),
                'datos' => ['motivo' => $payload['motivo'], 'resumen' => "{$anterior->nombre} → {$nuevo->nombre}",
                    'cliente_anterior' => $anterior->only(['id', 'codigo', 'nombre']), 'cliente_nuevo' => $nuevo->only(['id', 'codigo', 'nombre'])],
            ]);

            return $recepcion->refresh();
        }, attempts: 3);
    }

    /** Rechaza, sin cambiar nada, lo que no puede pasar al cliente nuevo tal como está. */
    private function asegurarCorregible(RecepcionRomana $recepcion, Cliente $nuevo, Collection $lotes): void
    {
        $guias = GuiaRecepcionRomana::query()->where('recepcion_romana_id', $recepcion->id)->where('vigente', 1)->pluck('numero_guia_despacho');
        $usada = GuiaRecepcionRomana::query()->where('temporada_id', $recepcion->temporada_id)->where('cliente_id', $nuevo->id)
            ->whereIn('numero_guia_despacho', $guias)->where('vigente', 1)->where('recepcion_romana_id', '!=', $recepcion->id)
            ->with('recepcion:id,numero_recepcion')->first();
        if ($usada) {
            throw ValidationException::withMessages(['cliente_id' => "La guía {$usada->numero_guia_despacho} ya está registrada para {$nuevo->nombre} en {$usada->recepcion?->numero_recepcion}."]);
        }
        if (filled($recepcion->numero_guia_salida) && $recepcion->estado === EstadoRecepcionRomana::Cerrado) {
            $documentos = app(DocumentoSalidaEnvases::class);
            $documentos->bloquear($recepcion->temporada_id, $nuevo->id, $recepcion->numero_guia_salida, 'numero_guia_salida');
            $documentos->asegurarSinDespacho($recepcion->temporada_id, $nuevo->id, $recepcion->numero_guia_salida, $recepcion->id);
        }
        $csgs = SegmentoValidacionMp::query()->whereHas('validacion', fn ($q) => $q->where('recepcion_romana_id', $recepcion->id))
            ->whereNotNull('csg_validacion_id')->pluck('csg_validacion_id')->unique();
        $disponibles = CsgValidacion::query()->whereKey($csgs)->disponibleParaCliente($nuevo->id)->pluck('id');
        if ($faltante = CsgValidacion::query()->whereKey($csgs->diff($disponibles))->orderBy('codigo')->value('codigo')) {
            throw ValidationException::withMessages(['cliente_id' => "El CSG {$faltante} no está asociado a {$nuevo->nombre} en esta temporada."]);
        }
        if ($bloqueo = app(ServicioReasignacionEnvases::class)->bloqueoRecepcion($recepcion)) {
            throw new ConflictoOperacion($bloqueo);
        }
        $salidas = MovimientoEnvase::query()->where('recepcion_romana_id', $recepcion->id)
            ->where('tipo_movimiento', TipoMovimientoEnvase::SalidaRecepcionFruta->value)->pluck('id');
        if ($salidas->isNotEmpty() && (DetalleGuiaDespachoEnvase::query()->whereIn('movimiento_origen_id', $salidas)->exists()
            || MovimientoEnvase::query()->whereIn('movimiento_origen_id', $salidas)->where('tipo_movimiento', TipoMovimientoEnvase::ConciliacionSalida->value)->exists())) {
            throw new ConflictoOperacion('La salida de envases ya está conciliada con un despacho; deshaz esa conciliación antes de corregir el cliente.');
        }
        foreach ($lotes as $lote) {
            if ($this->enProceso($lote)) {
                throw new ConflictoOperacion("El lote {$lote->numero_lote} ya entró a proceso. Sácalo de la orden o anula la entrega antes de corregir el cliente.");
            }
        }
    }

    private function enProceso(LoteMateriaPrima $lote): bool
    {
        return in_array($lote->estado, [EstadoLoteMateriaPrima::EntregaParcialProceso, EstadoLoteMateriaPrima::EntregadoProceso], true)
            || DB::table('entregas_fruta_proceso')->where('lote_materia_prima_id', $lote->id)->whereNull('anulado_at')->exists()
            || DB::table('lotes_version_orden_mp')->where('lote_materia_prima_id', $lote->id)->exists()
            || DB::table('reservas_lote_orden_proceso_mp')->where('lote_materia_prima_id', $lote->id)->exists()
            || DB::table('trazabilidad_folio_origenes')->where('lote_materia_prima_id', $lote->id)->exists();
    }

    /** Cambia el cliente en el mismo registro: no crea asientos, así cada cuenta queda como si siempre hubiera sido así. */
    private function moverAlCliente(RecepcionRomana $recepcion, Cliente $nuevo, Collection $lotes): void
    {
        GuiaRecepcionRomana::query()->where('recepcion_romana_id', $recepcion->id)->update(['cliente_id' => $nuevo->id]);
        MovimientoEnvase::query()->where('recepcion_romana_id', $recepcion->id)->where('cliente_id', $recepcion->cliente_id)
            ->update(['cliente_id' => $nuevo->id]);
        DB::table('reasignaciones_productor_envases')->where('recepcion_romana_id', $recepcion->id)
            ->where('cliente_id', $recepcion->cliente_id)->update(['cliente_id' => $nuevo->id, 'updated_at' => now()]);
        LoteMateriaPrima::query()->whereKey($lotes->modelKeys())->update(['cliente_id' => $nuevo->id]);
        RetencionLoteSag::query()->whereIn('lote_materia_prima_id', $lotes->modelKeys())->update(['cliente_id' => $nuevo->id]);
        DefectoRecepcionMp::query()->where('recepcion_romana_id', $recepcion->id)->update(['cliente_nombre_snapshot' => $nuevo->nombre]);
    }
}

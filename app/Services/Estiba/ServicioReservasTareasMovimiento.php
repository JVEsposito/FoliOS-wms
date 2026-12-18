<?php

namespace App\Services\Estiba;

use App\Enums\EstadoCustodiaTemporal;
use App\Enums\EstadoManiobraOperacional;
use App\Enums\EstadoPlanOperacional;
use App\Enums\EstadoPosicion;
use App\Enums\EstadoReservaTareaMovimiento;
use App\Enums\EstadoTareaMovimiento;
use App\Enums\ModoBandaOperacional;
use App\Enums\TipoEspacioPreparacionSag;
use App\Enums\TipoMovimiento;
use App\Enums\UsoBandaOperacional;
use App\Exceptions\ConflictoOperacion;
use App\Models\BandaOperacional;
use App\Models\Camara;
use App\Models\CustodiaTemporalManiobra;
use App\Models\Dispositivo;
use App\Models\Folio;
use App\Models\ManiobraOperacional;
use App\Models\Movimiento;
use App\Models\Posicion;
use App\Models\ReservaBandaManiobra;
use App\Models\ReservaPosicionInspeccionSag;
use App\Models\ReservaTareaMovimiento;
use App\Models\SesionEstiba;
use App\Models\TareaMovimiento;
use App\Models\UbicacionActual;
use App\Models\User;
use App\Services\Cargas\ServicioAcopioCarga;
use App\Services\Planificador\ElegibilidadFolioPlanificador;
use App\Services\Planificador\ServicioDestinosServidor;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ServicioReservasTareasMovimiento
{
    public function validarDestinoManual(
        ?string $posicionDestinoId,
        ?string $numeroFolio = null,
    ): void {
        if (! $posicionDestinoId) {
            return;
        }

        $reserva = ReservaTareaMovimiento::query()
            ->where('bloqueo_posicion_id', $posicionDestinoId)
            ->lockForUpdate()
            ->first();

        if ($reserva) {
            if ($this->estaVencida($reserva)) {
                $this->expirar($reserva);
            } else {
                throw new ConflictoOperacion(
                    'La posición de destino se encuentra reservada por una tarea operacional.',
                );
            }
        }

        $folioId = $numeroFolio
            ? Folio::query()->where('numero_folio', $numeroFolio)->value('id')
            : null;
        $this->validarReservaPreparacionSag($posicionDestinoId, $folioId);
    }

    public function asumir(
        TareaMovimiento $tarea,
        User $usuario,
        Dispositivo $dispositivo,
    ): ReservaTareaMovimiento {
        $exclusion = app(ServicioExclusionPallet::class);
        $exclusion->bloquear($tarea);
        $tarea = TareaMovimiento::query()->lockForUpdate()->findOrFail($tarea->id);
        ElegibilidadFolioPlanificador::asegurarTarea($tarea);
        $reserva = $exclusion->reservaActual($tarea);

        if ($reserva && $this->estaVencida($reserva)) {
            $this->expirar($reserva);
            $tarea->refresh();
            $reserva = null;
        }

        if ($reserva) {
            if ($reserva->user_id !== $usuario->id
                || $reserva->dispositivo_id !== $dispositivo->id) {
                throw new ConflictoOperacion(
                    'La tarea ya fue reservada por otro camarero o dispositivo.',
                );
            }

            return $this->renovarReserva($reserva);
        }

        if ($tarea->responsable_user_id !== null
            || $tarea->estado !== EstadoTareaMovimiento::Pendiente) {
            throw new ConflictoOperacion('La tarea cambió de estado antes de ser reservada.');
        }

        // En horizonte rolling, asumir significa exclusivamente reclamar la tarea.
        // Batch conserva el comportamiento histórico para planes estáticos.
        $posicion = $this->esHorizonteBatch($tarea)
            ? $this->bloquearDestinoDisponible($tarea)
            : null;

        if ($posicion) {
            $this->validarDestinoSinConflicto(
                $posicion->id,
                folioId: $tarea->folio_id,
            );
        }

        $ahora = now();

        try {
            $reserva = ReservaTareaMovimiento::create([
                'tarea_movimiento_id' => $tarea->id,
                'posicion_destino_id' => $posicion?->id,
                'bloqueo_tarea_id' => $tarea->id,
                'bloqueo_posicion_id' => $posicion?->id,
                'estado' => EstadoReservaTareaMovimiento::Activa,
                'user_id' => $usuario->id,
                'dispositivo_id' => $dispositivo->id,
                'reservada_at' => $ahora,
                'renovada_at' => $ahora,
                'vence_at' => $this->nuevoVencimiento(),
            ]);
        } catch (UniqueConstraintViolationException $exception) {
            throw new ConflictoOperacion(
                'La tarea o su posición de destino acaba de ser reservada por otro camarero.',
                previous: $exception,
            );
        }
        $this->incrementarRevisionCamara($reserva->posicion_destino_id);

        $tarea->update([
            'estado' => EstadoTareaMovimiento::Asumida,
            'responsable_user_id' => $usuario->id,
            'dispositivo_id' => $dispositivo->id,
            'asumida_at' => $ahora,
            'version' => $tarea->version + 1,
        ]);

        return $reserva;
    }

    public function materializarDestino(
        TareaMovimiento $tarea,
        Posicion $posicion,
        User $usuario,
        Dispositivo $dispositivo,
        ?int $versionTarea = null,
        ?int $versionPlan = null,
        ?int $versionCamara = null,
        bool $validacionRecursos = false,
    ): ReservaTareaMovimiento {
        app(ServicioExclusionPallet::class)->bloquear($tarea);
        $tareaBloqueada = TareaMovimiento::query()
            ->with('planOperacional')
            ->lockForUpdate()
            ->findOrFail($tarea->id);
        ElegibilidadFolioPlanificador::asegurarTarea($tareaBloqueada);
        $reserva = $this->reservaActivaTarea($tareaBloqueada->id, true);

        if (! $reserva || $this->estaVencida($reserva)) {
            if ($reserva) {
                $this->expirar($reserva);
            }
            throw new ConflictoOperacion(
                'La tarea perdió su claim; vuelva a asumirla antes de reservar destino.',
            );
        }

        $this->validarPropietario($reserva, $usuario, $dispositivo);
        if ($tareaBloqueada->estado !== EstadoTareaMovimiento::Asumida) {
            throw new ConflictoOperacion('Solo una tarea asumida y no iniciada puede recibir un nuevo destino.');
        }
        if ($versionTarea !== null && $tareaBloqueada->version !== $versionTarea) {
            throw new ConflictoOperacion('La tarea cambió desde el snapshot utilizado por la tablet.');
        }
        if ($versionPlan !== null && $tareaBloqueada->planOperacional->version !== $versionPlan) {
            throw new ConflictoOperacion('El plan cambió desde el snapshot utilizado por la tablet.');
        }

        app(ServicioAcopioCarga::class)->validarDestino($tareaBloqueada, $posicion);
        $posicionBloqueada = Posicion::query()->lockForUpdate()->findOrFail($posicion->id);
        $camara = Camara::query()->lockForUpdate()->findOrFail($posicionBloqueada->camara_id);
        $this->validarNivelDestino($tareaBloqueada, $camara, $posicionBloqueada);
        if (! $validacionRecursos && $versionCamara !== null && $camara->version_plano !== $versionCamara) {
            throw new ConflictoOperacion('La cámara cambió desde el snapshot utilizado por la tablet.');
        }
        if ($posicionBloqueada->estado !== EstadoPosicion::Activa) {
            throw new ConflictoOperacion('La posición propuesta ya no está habilitada.');
        }
        if (UbicacionActual::query()
            ->where('posicion_id', $posicionBloqueada->id)
            ->lockForUpdate()
            ->exists()) {
            throw new ConflictoOperacion('La posición propuesta ya se encuentra ocupada.');
        }

        $this->validarBandaOperacional($posicionBloqueada, $tareaBloqueada);
        app(ServicioDestinosDespeje::class)->validar($tareaBloqueada, $posicionBloqueada);
        if ($validacionRecursos) {
            app(ServicioRecursosEstibaDirigida::class)->validarAcceso($posicionBloqueada, $tareaBloqueada);
        }
        $this->validarDestinoParaTipo($tareaBloqueada, $posicionBloqueada);
        $this->validarDestinoSinConflicto(
            $posicionBloqueada->id,
            $reserva->id,
            $tareaBloqueada->folio_id,
        );

        $destinoAnterior = $reserva->posicion_destino_id;
        if ($destinoAnterior && $destinoAnterior !== $posicionBloqueada->id) {
            $this->incrementarRevisionCamara($destinoAnterior);
        }

        try {
            $reserva->update([
                'posicion_destino_id' => $posicionBloqueada->id,
                'bloqueo_posicion_id' => $posicionBloqueada->id,
                'renovada_at' => now(),
                'vence_at' => $this->nuevoVencimiento(),
                'version' => $reserva->version + 1,
            ]);
        } catch (UniqueConstraintViolationException $exception) {
            throw new ConflictoOperacion(
                'La posición propuesta acaba de ser reservada por otra tarea.',
                previous: $exception,
            );
        }

        $tareaBloqueada->update([
            'camara_destino_id' => $posicionBloqueada->camara_id,
            'posicion_destino_id' => $posicionBloqueada->id,
            'version' => $tareaBloqueada->version + 1,
        ]);
        $this->incrementarRevisionCamara($posicionBloqueada->id);

        return $reserva->refresh();
    }

    public function iniciar(
        TareaMovimiento $tarea,
        User $usuario,
        Dispositivo $dispositivo,
    ): ReservaTareaMovimiento {
        app(ServicioExclusionPallet::class)->bloquear($tarea);
        $tareaBloqueada = TareaMovimiento::query()
            ->with('planOperacional')
            ->lockForUpdate()
            ->findOrFail($tarea->id);
        ElegibilidadFolioPlanificador::asegurarTarea($tareaBloqueada);
        $reserva = $this->reservaActivaTarea($tareaBloqueada->id, true);

        if (! $reserva || $this->estaVencida($reserva)) {
            if ($reserva) {
                $this->expirar($reserva);
            }
            throw new ConflictoOperacion('La tarea perdió su reserva antes de iniciar el movimiento.');
        }
        $this->validarPropietario($reserva, $usuario, $dispositivo);

        if ($tareaBloqueada->estado === EstadoTareaMovimiento::EnProceso) {
            return $reserva;
        }
        if ($tareaBloqueada->estado !== EstadoTareaMovimiento::Asumida) {
            throw new ConflictoOperacion('Solo una tarea asumida puede iniciar movimiento físico.');
        }
        if ($tareaBloqueada->tipo_movimiento !== TipoMovimiento::Retiro
            && (! $tareaBloqueada->posicion_destino_id || ! $reserva->bloqueo_posicion_id)) {
            throw new ConflictoOperacion(
                'La tarea todavía no posee un destino físico validado y reservado.',
            );
        }
        if ($tareaBloqueada->posicion_destino_id) {
            app(ServicioDestinosDespeje::class)->validar($tareaBloqueada, Posicion::query()->findOrFail($tareaBloqueada->posicion_destino_id));
            app(ServicioAcopioCarga::class)->validarDestino(
                $tareaBloqueada,
                Posicion::query()->findOrFail($tareaBloqueada->posicion_destino_id),
                reservado: true,
            );
            $this->validarBandaOperacional(
                Posicion::query()->lockForUpdate()->findOrFail($tareaBloqueada->posicion_destino_id),
                $tareaBloqueada,
            );
        }

        // El mutex del usuario ya serializa sus inicios. Acotar la lectura actual
        // por operador y estado evita bloquear tareas ajenas al recorrer el índice
        // global de estados o la PK. Esta tarea sigue asumida: no hace falta excluir
        // su ID, predicado que puede desviar el plan de acceso de MySQL.
        $otraEnProceso = TareaMovimiento::query()
            ->where('responsable_user_id', $usuario->id)
            ->where('estado', EstadoTareaMovimiento::EnProceso->value)
            ->when(DB::getDriverName() === 'mysql', fn ($consulta) => $consulta->forceIndex('tareas_responsable_estado_idx'))
            ->lockForUpdate()
            ->exists();
        if ($otraEnProceso) {
            throw new ConflictoOperacion(
                'El camarero ya posee otro pallet físicamente en movimiento. Complétalo antes de iniciar otro, incluso desde otra tablet.',
            );
        }

        $tareaBloqueada->update([
            'estado' => EstadoTareaMovimiento::EnProceso,
            'iniciada_at' => now(),
            'version' => $tareaBloqueada->version + 1,
        ]);

        if (SesionEstiba::query()->where('tarea_movimiento_id', $tareaBloqueada->id)->where('estado', 'abierta')->exists()) {
            Camara::query()->whereIn('id', array_filter([$tareaBloqueada->camara_origen_id, $tareaBloqueada->camara_destino_id]))->orderBy('id')->lockForUpdate()->get();
            app(ServicioRecursosEstibaDirigida::class)->validarTarea($tareaBloqueada);
        }

        // Desde aquí el lease deja de ser descartable: esta reserva no expirará
        // automáticamente hasta completar el movimiento o registrar incidencia.
        return $this->renovarReserva($reserva);
    }

    public function renovar(
        TareaMovimiento $tarea,
        User $usuario,
        Dispositivo $dispositivo,
    ): ?ReservaTareaMovimiento {
        app(ServicioExclusionPallet::class)->bloquear($tarea);
        ElegibilidadFolioPlanificador::asegurarTarea($tarea);
        $reserva = $this->reservaActivaTarea($tarea->id, true);

        if (! $reserva) {
            throw new ConflictoOperacion('La tarea no posee una reserva activa.');
        }
        if ($this->estaVencida($reserva)) {
            $this->expirar($reserva);

            return null;
        }

        $this->validarPropietario($reserva, $usuario, $dispositivo);

        return $this->renovarReserva($reserva);
    }

    public function liberar(
        TareaMovimiento $tarea,
        User $usuario,
        Dispositivo $dispositivo,
        string $motivo = 'Liberada por el camarero.',
    ): void {
        $tareaBloqueada = TareaMovimiento::query()->lockForUpdate()->findOrFail($tarea->id);
        if ($tareaBloqueada->estado === EstadoTareaMovimiento::EnProceso) {
            throw new ConflictoOperacion(
                'Una tarea físicamente en movimiento no puede liberarse; debe completarse o entrar en incidencia.',
            );
        }

        $reserva = $this->reservaActivaTarea($tareaBloqueada->id, true);

        if (! $reserva) {
            if ($tareaBloqueada->estado === EstadoTareaMovimiento::Pendiente
                && $tareaBloqueada->responsable_user_id === null) {
                return;
            }

            throw new ConflictoOperacion('La tarea no posee una reserva activa.');
        }

        if ($this->estaVencida($reserva)) {
            $this->expirar($reserva);

            return;
        }

        $this->validarPropietario($reserva, $usuario, $dispositivo);
        if ($this->estaProtegidaPorMovimiento($reserva)) {
            throw new ConflictoOperacion('Una tarea con custodia activa no puede liberarse.');
        }
        $ahora = now();
        $this->finalizarReserva($reserva, EstadoReservaTareaMovimiento::Liberada, [
            'liberada_at' => $ahora,
            'motivo_liberacion' => trim($motivo),
        ]);
        $this->devolverTareaALaBandeja($reserva->tarea_movimiento_id);
    }

    /**
     * Libera el claim o destino de una tarea que será reemplazada por una
     * decisión rolling más prioritaria. Nunca atraviesa el punto de no retorno.
     */
    public function liberarParaReplanificacion(
        TareaMovimiento $tarea,
        string $motivo,
    ): bool {
        $tareaBloqueada = TareaMovimiento::query()->lockForUpdate()->findOrFail($tarea->id);

        if ($tareaBloqueada->estado === EstadoTareaMovimiento::EnProceso) {
            return false;
        }

        $reserva = $this->reservaActivaTarea($tareaBloqueada->id, true);
        if ($reserva) {
            $this->finalizarReserva($reserva, EstadoReservaTareaMovimiento::Liberada, [
                'liberada_at' => now(),
                'motivo_liberacion' => trim($motivo),
            ]);
        }

        return true;
    }

    /**
     * Cierra la reserva de un paso que ya no puede ejecutarse (su pallet ya está ubicado o no es estibable),
     * aunque figure en proceso. El llamador cancela antes el paso para que la sesión de estiba también se cierre.
     */
    public function liberarPasoObsoleto(TareaMovimiento $tarea, string $motivo): void
    {
        $tareaBloqueada = TareaMovimiento::query()->lockForUpdate()->findOrFail($tarea->id);
        $reserva = $this->reservaActivaTarea($tareaBloqueada->id, true);
        if ($reserva) {
            $this->finalizarReserva($reserva, EstadoReservaTareaMovimiento::Liberada, [
                'liberada_at' => now(),
                'motivo_liberacion' => Str::limit(trim($motivo), 255, ''),
            ]);
        }
        app(ServicioSesionEstiba::class)->cerrarDeTarea($tareaBloqueada->refresh());
    }

    public function validarParaMovimiento(
        ?TareaMovimiento $tarea,
        Folio $folio,
        TipoMovimiento $tipo,
        ?string $posicionOrigenId,
        ?string $posicionDestinoId,
        User $usuario,
        Dispositivo $dispositivo,
    ): ?TareaMovimiento {
        $this->expirarRelacionadas($folio->id, $posicionDestinoId);
        $this->validarPalletManiobraActiva(
            $folio->id,
            $tarea?->maniobra_operacional_id,
        );

        if (! $tarea) {
            $this->validarBandasSinManiobra($posicionOrigenId, $posicionDestinoId);
            if (CustodiaTemporalManiobra::query()
                ->where('bloqueo_folio_id', $folio->id)
                ->lockForUpdate()
                ->exists()) {
                throw new ConflictoOperacion(
                    'El pallet está bajo custodia temporal de una maniobra activa.',
                );
            }
            if ($this->reservaActivaFolio($folio->id, true)) {
                throw new ConflictoOperacion(
                    'El pallet se encuentra reservado por una tarea operacional.',
                );
            }
            if ($posicionDestinoId && $this->reservaActivaDestino($posicionDestinoId, true)) {
                throw new ConflictoOperacion(
                    'La posición de destino se encuentra reservada por otra tarea.',
                );
            }
            if ($posicionDestinoId) {
                $this->validarReservaPreparacionSag($posicionDestinoId, $folio->id);
            }

            return null;
        }

        $tareaBloqueada = TareaMovimiento::query()
            ->with('planOperacional')
            ->lockForUpdate()
            ->findOrFail($tarea->id);
        app(ServicioExclusionPallet::class)->bloquear($tareaBloqueada, soloFolio: true);
        ElegibilidadFolioPlanificador::asegurarTarea($tareaBloqueada);
        if ($tareaBloqueada->estado !== EstadoTareaMovimiento::EnProceso && $posicionDestinoId) {
            app(ServicioDestinosDespeje::class)->validar($tareaBloqueada, Posicion::query()->findOrFail($posicionDestinoId));
        }
        $custodia = CustodiaTemporalManiobra::query()
            ->where('bloqueo_folio_id', $folio->id)
            ->lockForUpdate()
            ->first();
        if ($custodia
            && $custodia->maniobra_operacional_id !== $tareaBloqueada->maniobra_operacional_id) {
            throw new ConflictoOperacion(
                'El pallet está bajo custodia temporal de otra maniobra.',
            );
        }
        $this->validarBandasDeTarea(
            $posicionOrigenId,
            $posicionDestinoId,
            $tareaBloqueada->maniobra_operacional_id,
        );
        $reserva = $this->reservaActivaTarea($tareaBloqueada->id, true);

        if (! $reserva || $this->estaVencida($reserva)) {
            if ($reserva) {
                $this->expirar($reserva);
            }

            throw new ConflictoOperacion(
                'La reserva de la tarea expiró; vuelva a asumirla antes de mover el pallet.',
            );
        }

        $this->validarPropietario($reserva, $usuario, $dispositivo);
        $this->validarCorrespondencia(
            $tareaBloqueada,
            $folio,
            $tipo,
            $posicionOrigenId,
            $posicionDestinoId,
        );

        $reservaDestino = $posicionDestinoId
            ? $this->reservaActivaDestino($posicionDestinoId, true)
            : null;
        if ($reservaDestino && $reservaDestino->id !== $reserva->id) {
            throw new ConflictoOperacion(
                'La posición de destino se encuentra reservada por otra tarea.',
            );
        }

        if ($posicionDestinoId && $reserva->bloqueo_posicion_id !== $posicionDestinoId) {
            throw new ConflictoOperacion('El destino físico no corresponde a la reserva materializada.');
        }
        if ($posicionDestinoId) {
            app(ServicioAcopioCarga::class)->validarDestino(
                $tareaBloqueada,
                Posicion::query()->findOrFail($posicionDestinoId),
                reservado: true,
            );
            $this->validarReservaPreparacionSag($posicionDestinoId, $folio->id);
        }

        return $tareaBloqueada;
    }

    public function validarIntegridadMovimiento(Movimiento $movimiento): void
    {
        $tareaId = $movimiento->tarea_movimiento_id;

        if ($tareaId === null) {
            if ($this->reservaActivaFolio($movimiento->folio_id)) {
                throw new ConflictoOperacion(
                    'El pallet se encuentra reservado por una tarea operacional.',
                );
            }
            if ($movimiento->posicion_destino_id
                && $this->reservaActivaDestino($movimiento->posicion_destino_id)) {
                throw new ConflictoOperacion(
                    'La posición de destino se encuentra reservada por una tarea operacional.',
                );
            }
            if ($movimiento->posicion_destino_id) {
                $this->validarReservaPreparacionSag(
                    $movimiento->posicion_destino_id,
                    $movimiento->folio_id,
                );
            }

            return;
        }

        $tarea = TareaMovimiento::query()->with('planOperacional')->find($tareaId);
        $reserva = $this->reservaActivaTarea($tareaId);

        if (! $tarea || ! $reserva || $this->estaVencida($reserva)) {
            throw new ConflictoOperacion('El movimiento no posee una reserva operacional vigente.');
        }
        if ($movimiento->plan_operacional_id !== $tarea->plan_operacional_id
            || $movimiento->user_id !== $reserva->user_id
            || $movimiento->dispositivo_id !== $reserva->dispositivo_id) {
            throw new DomainException('El movimiento no corresponde al actor de la tarea reservada.');
        }

        $folio = Folio::query()->find($movimiento->folio_id);
        if (! $folio) {
            throw new DomainException('El folio de la tarea reservada no existe.');
        }

        $this->validarCorrespondencia(
            $tarea,
            $folio,
            $movimiento->tipo_movimiento,
            $movimiento->posicion_origen_id,
            $movimiento->posicion_destino_id,
        );
        if ($movimiento->posicion_destino_id) {
            $this->validarReservaPreparacionSag(
                $movimiento->posicion_destino_id,
                $movimiento->folio_id,
            );
        }
    }

    public function completar(TareaMovimiento $tarea, Movimiento $movimiento): void
    {
        $tareaBloqueada = TareaMovimiento::query()
            ->with('planOperacional')
            ->lockForUpdate()
            ->findOrFail($tarea->id);
        $reserva = $this->reservaActivaTarea($tareaBloqueada->id, true);

        if (! $reserva) {
            throw new ConflictoOperacion('La tarea perdió su reserva antes de completar el movimiento.');
        }

        $ahora = now();
        $this->finalizarReserva($reserva, EstadoReservaTareaMovimiento::Completada, [
            'completada_at' => $ahora,
        ]);
        $tareaBloqueada->update([
            'estado' => EstadoTareaMovimiento::Completada,
            'iniciada_at' => $tareaBloqueada->iniciada_at ?? $movimiento->recibido_servidor_at,
            'completada_at' => $ahora,
            'version' => $tareaBloqueada->version + 1,
        ]);

        app(ServicioSesionEstiba::class)->cerrarDeTarea($tareaBloqueada);
        app(ServicioManiobrasOperacionales::class)->avanzarTrasMovimiento(
            $tareaBloqueada->refresh(),
            $movimiento,
        );

        // Batch conserva el cierre histórico. En rolling, la inexistencia temporal
        // de tareas no significa que el objetivo del plan se haya cumplido.
        if (! $this->esHorizonteBatch($tareaBloqueada)) {
            return;
        }

        $plan = $tareaBloqueada->planOperacional;
        $poseePendientes = TareaMovimiento::query()
            ->where('plan_operacional_id', $plan->id)
            ->whereNotIn('estado', [
                EstadoTareaMovimiento::Completada->value,
                EstadoTareaMovimiento::Cancelada->value,
            ])
            ->exists();

        if (! $poseePendientes) {
            $plan->update([
                'estado' => EstadoPlanOperacional::Completado,
                'completado_por_user_id' => $movimiento->user_id,
                'completado_at' => $ahora,
                'version' => $plan->version + 1,
            ]);
        }
    }

    public function expirarVencidas(int $limite = 100, ?string $temporadaId = null): int
    {
        $ids = ReservaTareaMovimiento::query()
            ->when(
                $temporadaId,
                fn ($consulta) => $consulta->whereHas(
                    'tareaMovimiento.planOperacional',
                    fn ($planes) => $planes->where('temporada_id', $temporadaId),
                ),
            )
            ->where('estado', EstadoReservaTareaMovimiento::Activa->value)
            ->whereNotNull('bloqueo_tarea_id')
            ->where('vence_at', '<=', now())
            ->whereDoesntHave(
                'tareaMovimiento',
                fn ($tareas) => $tareas->where('estado', EstadoTareaMovimiento::EnProceso->value),
            )
            ->whereDoesntHave(
                'tareaMovimiento.maniobraOperacional.custodiasTemporales',
                fn ($custodias) => $custodias->where(
                    'estado',
                    EstadoCustodiaTemporal::Activa->value,
                ),
            )
            ->orderBy('vence_at')
            ->limit($limite)
            ->pluck('id');
        $expiradas = 0;

        foreach ($ids as $id) {
            $reservaLeida = ReservaTareaMovimiento::query()->with('tareaMovimiento')->find($id);
            $referencia = $reservaLeida?->tareaMovimiento;
            if (! $referencia) {
                continue;
            }
            $camaras = $this->camarasDeExpiracion($referencia, $reservaLeida->posicion_destino_id);
            $expirada = DB::transaction(function () use ($id, $referencia, $camaras): bool {
                // Cámaras primero, como todas las operaciones (cámaras -> posiciones -> folios): expirar
                // incrementa revision_reservas, y tomar la cámara al final formaba un ciclo con quien ya
                // la tiene y lee reservas. Luego el orden de asumir/renovar/liberar:
                // folios -> tarea -> maniobra -> reserva. Nunca reserva -> tarea.
                Camara::query()->whereIn('id', $camaras)->orderBy('id')->lockForUpdate()->get(['id']);
                app(ServicioExclusionPallet::class)->bloquearFolios($referencia);
                $tarea = TareaMovimiento::query()->lockForUpdate()->find($referencia->id);
                if (! $tarea || $tarea->folio_id !== $referencia->folio_id
                    || $tarea->maniobra_operacional_id !== $referencia->maniobra_operacional_id) {
                    return false;
                }
                if ($tarea->maniobra_operacional_id) {
                    ManiobraOperacional::query()->lockForUpdate()->findOrFail($tarea->maniobra_operacional_id);
                }
                $reserva = ReservaTareaMovimiento::query()->lockForUpdate()->find($id);
                if (! $reserva || $reserva->tarea_movimiento_id !== $tarea->id
                    || $reserva->estado !== EstadoReservaTareaMovimiento::Activa
                    || $reserva->vence_at->gt(now())
                    // Si cambió de cámara después de la lectura, la toma el próximo barrido.
                    || array_diff($this->camarasDeExpiracion($tarea, $reserva->posicion_destino_id), $camaras) !== []) {
                    return false;
                }

                return $this->expirar($reserva, $tarea);
            }, attempts: 3);

            $expiradas += $expirada ? 1 : 0;
        }

        return $expiradas;
    }

    /**
     * Cámaras que expirar una reserva puede tocar: las de la tarea y la del destino reservado.
     *
     * @return list<string>
     */
    private function camarasDeExpiracion(TareaMovimiento $tarea, ?string $posicionDestinoId): array
    {
        $camaras = array_filter([
            $tarea->camara_origen_id,
            $tarea->camara_destino_id,
            $posicionDestinoId ? Posicion::query()->whereKey($posicionDestinoId)->value('camara_id') : null,
        ]);
        sort($camaras);

        return array_values(array_unique($camaras));
    }

    private function validarNivelDestino(TareaMovimiento $tarea, Camara $camara, Posicion $posicion): void
    {
        if (! $tarea->admiteNivelDestino($camara, $posicion)) {
            throw new ConflictoOperacion('Los niveles superiores de esta cámara son de elección manual. Actualiza el plano y recalcula el destino.');
        }
    }

    private function bloquearDestinoDisponible(TareaMovimiento $tarea): ?Posicion
    {
        if (! $tarea->posicion_destino_id) {
            return null;
        }

        $posicion = Posicion::query()
            ->lockForUpdate()
            ->findOrFail($tarea->posicion_destino_id);

        if ($posicion->camara_id !== $tarea->camara_destino_id
            || $posicion->estado !== EstadoPosicion::Activa) {
            throw new ConflictoOperacion('La posición propuesta ya no está habilitada.');
        }
        if ($posicion->nivel > 1) {
            $this->validarNivelDestino($tarea, $posicion->camara, $posicion);
        }
        if (UbicacionActual::query()
            ->where('posicion_id', $posicion->id)
            ->lockForUpdate()
            ->exists()) {
            throw new ConflictoOperacion('La posición propuesta ya se encuentra ocupada.');
        }

        return $posicion;
    }

    private function validarDestinoParaTipo(TareaMovimiento $tarea, Posicion $posicion): void
    {
        $origenCamaraId = $tarea->camara_origen_id;
        $valida = match ($tarea->tipo_movimiento) {
            TipoMovimiento::UbicacionInicial => $origenCamaraId === null,
            TipoMovimiento::Reubicacion => $origenCamaraId !== null
                && $posicion->camara_id === $origenCamaraId
                && $posicion->id !== $tarea->posicion_origen_id,
            TipoMovimiento::TrasladoEntreCamaras => $origenCamaraId !== null
                && $posicion->camara_id !== $origenCamaraId,
            TipoMovimiento::Retiro, TipoMovimiento::Reversion, TipoMovimiento::CorreccionAdministrativa => false,
        };

        if (! $valida) {
            throw new ConflictoOperacion('El destino propuesto no corresponde al tipo de movimiento de la tarea.');
        }
    }

    private function validarBandaOperacional(
        Posicion $posicion,
        ?TareaMovimiento $tarea = null,
    ): void {
        $usoRequerido = $tarea?->contexto['uso_banda_destino']
            ?? UsoBandaOperacional::TransitoProductoTerminado->value;
        $banda = BandaOperacional::query()
            ->where('camara_id', $posicion->camara_id)
            ->where('numero', $posicion->banda)
            ->lockForUpdate()
            ->first();
        // Cámaras creadas antes de que existiera el catálogo de bandas (o
        // fixtures de compatibilidad) conservan el flujo histórico. Una
        // emergencia no entra en esta excepción: su declaración exige bandas
        // sincronizadas y las cambia a en_vaciado/bloqueada.
        if (! $banda) {
            return;
        }
        if ($banda->modo !== ModoBandaOperacional::Operativa
            || ! in_array(
                $usoRequerido,
                $banda->usos_permitidos ?? [],
                true,
            )) {
            throw new ConflictoOperacion(
                $usoRequerido === UsoBandaOperacional::TransitoProductoTerminado->value
                    ? 'La banda propuesta no admite nuevos ingresos de producto terminado.'
                    : 'La banda propuesta no admite el uso requerido por la tarea.',
            );
        }

        $reservaBanda = ReservaBandaManiobra::query()
            ->where('clave_bloqueo', implode(':', [
                $posicion->camara_id,
                $posicion->banda,
                $posicion->nivel,
            ]))
            ->lockForUpdate()
            ->first();
        if ($reservaBanda
            && $reservaBanda->maniobra_operacional_id !== $tarea?->maniobra_operacional_id) {
            throw new ConflictoOperacion(
                'La banda está protegida por una maniobra física en ejecución.',
            );
        }
    }

    private function validarBandasSinManiobra(
        ?string $posicionOrigenId,
        ?string $posicionDestinoId,
    ): void {
        $this->validarBandasDeTarea($posicionOrigenId, $posicionDestinoId, null);
        if ($posicionDestinoId) {
            $this->validarBandaOperacional(
                Posicion::query()->lockForUpdate()->findOrFail($posicionDestinoId),
            );
        }
    }

    private function validarPalletManiobraActiva(
        string $folioId,
        ?string $maniobraPermitidaId,
    ): void {
        // El movimiento ya mantiene el mutex del folio. Leer primero sus pasos
        // evita bloquear el índice de todas las maniobras en ejecución.
        $ids = app(ServicioExclusionPallet::class)->tareasActuales($folioId)
            ->filter(fn (TareaMovimiento $tarea) => $tarea->maniobra_operacional_id !== null
                && $tarea->maniobra_operacional_id !== $maniobraPermitidaId && $tarea->estado->esActiva())
            ->pluck('maniobra_operacional_id')->unique();
        $maniobra = $ids->isEmpty() ? null : ManiobraOperacional::query()
            ->whereIn('id', $ids)->whereIn('estado', [EstadoManiobraOperacional::EnEjecucion->value,
                EstadoManiobraOperacional::PausadaDiscrepancia->value])
            ->orderBy('id')->lockForUpdate()->first();

        if ($maniobra) {
            throw new ConflictoOperacion(
                'El pallet está protegido por una maniobra física asumida.',
            );
        }
    }

    private function validarBandasDeTarea(
        ?string $posicionOrigenId,
        ?string $posicionDestinoId,
        ?string $maniobraId,
    ): void {
        $posiciones = Posicion::query()
            ->whereIn('id', array_values(array_filter([
                $posicionOrigenId,
                $posicionDestinoId,
            ])))
            ->lockForUpdate()
            ->get();

        foreach ($posiciones as $posicion) {
            $reserva = ReservaBandaManiobra::query()
                ->where('clave_bloqueo', implode(':', [
                    $posicion->camara_id,
                    $posicion->banda,
                    $posicion->nivel,
                ]))
                ->lockForUpdate()
                ->first();
            if ($reserva) {
                if ($reserva?->maniobra_operacional_id === $maniobraId) {
                    continue;
                }
                throw new ConflictoOperacion(
                    'La banda está protegida por una maniobra física en ejecución.',
                );
            }
        }
    }

    private function validarDestinoSinConflicto(
        string $posicionId,
        ?string $reservaPropiaId = null,
        ?string $folioId = null,
    ): void {
        $reservaDestino = ReservaTareaMovimiento::query()
            ->where('bloqueo_posicion_id', $posicionId)
            ->lockForUpdate()
            ->first();

        if ($reservaDestino && $this->estaVencida($reservaDestino)) {
            $this->expirar($reservaDestino);
            $reservaDestino = null;
        }
        if ($reservaDestino && $reservaDestino->id !== $reservaPropiaId) {
            throw new ConflictoOperacion('La posición de destino ya fue reservada por otra tarea.');
        }

        $this->validarReservaPreparacionSag($posicionId, $folioId);
    }

    private function validarReservaPreparacionSag(
        string $posicionId,
        ?string $folioId,
    ): void {
        $reserva = ReservaPosicionInspeccionSag::query()
            ->where('clave_bloqueo', $posicionId)
            ->lockForUpdate()
            ->first();
        if (! $reserva) {
            return;
        }

        $perteneceAlLote = $folioId !== null
            && $reserva->tipo_espacio === TipoEspacioPreparacionSag::Pallet
            && $reserva->lote()
                ->whereHas('folios', fn ($consulta) => $consulta->where('folio_id', $folioId))
                ->exists();
        if ($perteneceAlLote) {
            return;
        }

        throw new ConflictoOperacion(
            'La posición está reservada para la preparación de una inspección SAG.',
        );
    }

    private function validarPropietario(
        ReservaTareaMovimiento $reserva,
        User $usuario,
        Dispositivo $dispositivo,
    ): void {
        if ($reserva->user_id !== $usuario->id
            || $reserva->dispositivo_id !== $dispositivo->id) {
            throw new ConflictoOperacion(
                'La reserva pertenece a otro camarero o dispositivo.',
            );
        }
    }

    private function validarCorrespondencia(
        TareaMovimiento $tarea,
        Folio $folio,
        TipoMovimiento $tipo,
        ?string $posicionOrigenId,
        ?string $posicionDestinoId,
    ): void {
        $estadoEjecutable = $this->esHorizonteBatch($tarea)
            ? in_array($tarea->estado, [
                EstadoTareaMovimiento::Asumida,
                EstadoTareaMovimiento::EnProceso,
            ], true)
            : $tarea->estado === EstadoTareaMovimiento::EnProceso;

        if (! $estadoEjecutable
            || ! $tarea->planOperacional
            || $tarea->planOperacional->estado !== EstadoPlanOperacional::EnEjecucion) {
            throw new ConflictoOperacion(
                $this->esHorizonteBatch($tarea)
                    ? 'La tarea no se encuentra habilitada para ejecución.'
                    : 'La tarea debe marcarse en proceso antes de ejecutar el movimiento físico.',
            );
        }
        if ($tarea->folio_id !== $folio->id
            || $tarea->tipo_movimiento !== $tipo
            || $tarea->posicion_origen_id !== $posicionOrigenId
            || $tarea->posicion_destino_id !== $posicionDestinoId) {
            throw new ConflictoOperacion(
                'El folio, origen o destino no corresponde a la tarea reservada.',
            );
        }
    }

    private function renovarReserva(ReservaTareaMovimiento $reserva): ReservaTareaMovimiento
    {
        $reserva->update([
            'renovada_at' => now(),
            'vence_at' => $this->nuevoVencimiento(),
            'version' => $reserva->version + 1,
        ]);
        // Renovar un lease no cambia el destino ni la ocupación de la cámara.
        // Evita bloquearla e invalidar los planos de los demás camareros en cada pulso.

        return $reserva->refresh();
    }

    private function esHorizonteBatch(TareaMovimiento $tarea): bool
    {
        $contextoPlan = $tarea->planOperacional?->contexto ?? [];

        return ($contextoPlan['planner_horizon'] ?? config('planificador.horizon')) === 'batch';
    }

    private function expirarRelacionadas(string $folioId, ?string $posicionDestinoId): void
    {
        // Resolver primero las tareas del pallet con una lectura actual. El EXISTS
        // unido por OR al destino hacía recorrer el índice global de reservas activas
        // bajo FOR UPDATE, bloqueando claims de otros camareros mientras se retenía
        // la cámara. Su liberación espera esa misma cámara: inversión de bloqueos.
        $tareaIds = app(ServicioExclusionPallet::class)->tareasActuales($folioId)->pluck('id');
        $reservas = ReservaTareaMovimiento::query()
            ->whereIn('tarea_movimiento_id', $tareaIds)
            ->where('estado', EstadoReservaTareaMovimiento::Activa->value)
            ->when(DB::getDriverName() === 'mysql', fn ($consulta) => $consulta->forceIndex('reservas_tarea_fecha_idx'))
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        // El destino es otra clave acotada; también puede pertenecer a otro pallet.
        if ($posicionDestinoId) {
            $reservaDestino = ReservaTareaMovimiento::query()
                ->where('bloqueo_posicion_id', $posicionDestinoId)->lockForUpdate()->first();
            if ($reservaDestino) {
                $reservas->push($reservaDestino);
            }
        }
        foreach ($reservas->unique('id') as $reserva) {
            if ($reserva->estado === EstadoReservaTareaMovimiento::Activa && $this->estaVencida($reserva)) {
                $this->expirar($reserva);
            }
        }
    }

    private function expirar(ReservaTareaMovimiento $reserva, ?TareaMovimiento $tareaActual = null): bool
    {
        if ($this->estaProtegidaPorMovimiento($reserva, $tareaActual)) {
            return false;
        }

        $this->finalizarReserva($reserva, EstadoReservaTareaMovimiento::Expirada, [
            'expirada_at' => now(),
            'motivo_liberacion' => 'Lease vencido por falta de renovación.',
        ]);
        $this->devolverTareaALaBandeja($reserva->tarea_movimiento_id);

        return true;
    }

    /** @param array<string, mixed> $atributos */
    private function finalizarReserva(
        ReservaTareaMovimiento $reserva,
        EstadoReservaTareaMovimiento $estado,
        array $atributos,
    ): void {
        $posicionDestinoId = $reserva->posicion_destino_id;
        $reserva->update([
            ...$atributos,
            'estado' => $estado,
            'bloqueo_tarea_id' => null,
            'bloqueo_posicion_id' => null,
            'version' => $reserva->version + 1,
        ]);
        $this->incrementarRevisionCamara($posicionDestinoId);
        $tarea = TareaMovimiento::query()->find($reserva->tarea_movimiento_id);
        if ($tarea) {
            app(ServicioSesionEstiba::class)->cerrarDeTarea($tarea);
        }
    }

    private function incrementarRevisionCamara(?string $posicionDestinoId): void
    {
        if (! $posicionDestinoId) {
            return;
        }

        $camaraId = Posicion::query()->whereKey($posicionDestinoId)->value('camara_id');
        if ($camaraId) {
            Camara::query()->whereKey($camaraId)->increment('revision_reservas');
        }
    }

    private function devolverTareaALaBandeja(string $tareaId): void
    {
        $tarea = TareaMovimiento::query()->lockForUpdate()->find($tareaId);

        if (! $tarea || $tarea->estado->esFinal() || $tarea->estado === EstadoTareaMovimiento::EnProceso) {
            return;
        }

        if ($tarea->maniobra_operacional_id && $tarea->maniobraOperacional()
            ->whereHas('custodiasTemporales', fn ($consulta) => $consulta
                ->where('estado', EstadoCustodiaTemporal::Activa->value))->exists()) {
            return;
        }

        // Solo el destino dinámico pertenece al claim. Un destino inmutable
        // (por ejemplo, el sector SAG) pertenece al objetivo y debe conservarse.
        $rolling = ($tarea->planOperacional?->contexto['planner_horizon']
            ?? config('planificador.horizon')) === 'rolling';
        $destinoInmutable = ($tarea->contexto['destino_precalculado_inmutable'] ?? false) === true;
        $tarea->update([
            'estado' => EstadoTareaMovimiento::Pendiente,
            ...($rolling && ! $destinoInmutable ? ['camara_destino_id' => null, 'posicion_destino_id' => null] : []),
            'responsable_user_id' => null,
            'dispositivo_id' => null,
            'asumida_at' => null,
            'iniciada_at' => null,
            'version' => $tarea->version + 1,
        ]);
        app(ServicioSesionEstiba::class)->cerrarDeTarea($tarea);
        $this->restablecerManiobraTrasExpirar($tarea);
    }

    private function restablecerManiobraTrasExpirar(TareaMovimiento $tarea): void
    {
        if (! $tarea->maniobra_operacional_id) {
            return;
        }

        $maniobra = $tarea->maniobraOperacional()->lockForUpdate()->first();
        if (! $maniobra
            || $maniobra->estado->esFinal()
            || $maniobra->custodiasTemporales()
                ->where('estado', EstadoCustodiaTemporal::Activa->value)
                ->lockForUpdate()
                ->exists()) {
            return;
        }

        $maniobra->reservasBandas()
            ->whereNull('liberada_at')
            ->update([
                'clave_bloqueo' => null,
                'liberada_at' => now(),
                'motivo_liberacion' => 'Claim vencido antes del siguiente movimiento físico.',
            ]);
        $poseePrefijoFisico = $maniobra->pasos()
            ->where('estado', EstadoTareaMovimiento::Completada->value)
            ->lockForUpdate()
            ->exists();
        if (! $poseePrefijoFisico) {
            app(ServicioDestinosServidor::class)->restablecerAntesDeIniciar($maniobra);
        }
        $maniobra->update([
            'estado' => EstadoManiobraOperacional::Pendiente,
            'responsable_user_id' => null,
            'dispositivo_id' => null,
            'asumida_at' => $poseePrefijoFisico ? $maniobra->asumida_at : null,
            'iniciada_at' => $poseePrefijoFisico ? $maniobra->iniciada_at : null,
            'version' => $maniobra->version + 1,
        ]);
    }

    private function reservaActivaTarea(
        string $tareaId,
        bool $bloquear = false,
    ): ?ReservaTareaMovimiento {
        $consulta = ReservaTareaMovimiento::query()
            ->where('bloqueo_tarea_id', $tareaId);

        return ($bloquear ? $consulta->lockForUpdate() : $consulta)->first();
    }

    private function reservaActivaDestino(
        string $posicionId,
        bool $bloquear = false,
    ): ?ReservaTareaMovimiento {
        $consulta = ReservaTareaMovimiento::query()
            ->where('bloqueo_posicion_id', $posicionId)
            ->where(function ($query): void {
                $query->where('vence_at', '>', now())
                    ->orWhereHas(
                        'tareaMovimiento',
                        fn ($tareas) => $tareas->where('estado', EstadoTareaMovimiento::EnProceso->value),
                    );
            });

        return ($bloquear ? $consulta->lockForUpdate() : $consulta)->first();
    }

    private function reservaActivaFolio(
        string $folioId,
        bool $bloquear = false,
    ): ?ReservaTareaMovimiento {
        $consulta = ReservaTareaMovimiento::query()
            ->whereNotNull('bloqueo_tarea_id')
            ->where(function ($query): void {
                $query->where('vence_at', '>', now())
                    ->orWhereHas(
                        'tareaMovimiento',
                        fn ($tareas) => $tareas->where('estado', EstadoTareaMovimiento::EnProceso->value),
                    );
            })
            ->whereHas(
                'tareaMovimiento',
                fn ($tareas) => $tareas->where('folio_id', $folioId),
            );

        return ($bloquear ? $consulta->lockForUpdate() : $consulta)->first();
    }

    private function estaVencida(ReservaTareaMovimiento $reserva): bool
    {
        return ! $this->estaProtegidaPorMovimiento($reserva)
            && $reserva->vence_at->lte(now());
    }

    private function estaProtegidaPorMovimiento(ReservaTareaMovimiento $reserva, ?TareaMovimiento $tareaActual = null): bool
    {
        $tarea = $tareaActual ?? $reserva->tareaMovimiento()
            ->first(['id', 'estado', 'maniobra_operacional_id']);
        if (! $tarea) {
            return false;
        }
        if ($tarea->estado === EstadoTareaMovimiento::EnProceso) {
            return true;
        }

        if ($tarea->maniobra_operacional_id === null) {
            return false;
        }
        $custodia = CustodiaTemporalManiobra::query()
            ->where('maniobra_operacional_id', $tarea->maniobra_operacional_id)
            ->where('estado', EstadoCustodiaTemporal::Activa->value);

        return ($tareaActual ? $custodia->lockForUpdate() : $custodia)->exists();
    }

    private function nuevoVencimiento(): CarbonInterface
    {
        return now()->addMinutes((int) config('planificador.reserva_tarea_minutos', 10));
    }
}

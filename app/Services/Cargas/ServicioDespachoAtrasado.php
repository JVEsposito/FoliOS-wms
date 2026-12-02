<?php

namespace App\Services\Cargas;

use App\Enums\CondicionTermicaFolio;
use App\Enums\DominioTransicionOperacional;
use App\Enums\EstadoCarga;
use App\Enums\EstadoCargaFolio;
use App\Enums\EstadoCustodiaTemporal;
use App\Enums\EstadoIncidenciaCarga;
use App\Enums\EstadoOperacionalFolio;
use App\Enums\EstadoTareaMovimiento;
use App\Enums\HabilitacionAlmacenamientoFolio;
use App\Enums\TipoBulto;
use App\Enums\TipoEventoCarga;
use App\Exceptions\ConflictoOperacion;
use App\Exceptions\FoliosCargaInvalidos;
use App\Exceptions\OperacionNoAutorizada;
use App\Models\Anden;
use App\Models\Carga;
use App\Models\CargaFolio;
use App\Models\CustodiaTemporalManiobra;
use App\Models\EventoCarga;
use App\Models\Folio;
use App\Models\IncidenciaCargaFolio;
use App\Models\TareaMovimiento;
use App\Models\User;
use App\Services\Autorizacion\AlcanceOperacionalUsuario;
use App\Services\Estiba\ServicioExclusionPallet;
use App\Services\InspeccionSag\ServicioExistenciasSag;
use App\Services\InspeccionSag\ServicioRetencionesLoteSag;
use App\Services\Planificador\ServicioAdministracionPallets;
use App\Services\Transiciones\ComandoTransicionOperacional;
use App\Services\Transiciones\MotorTransicionesOperacionales;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Despacho atrasado (regularización administrativa). FoliOS hoy replica otro sistema y a veces
 * el camión sale antes de que la carga se consolide aquí. Un administrador registra ese
 * despacho con la hora real, sin pasar los pallets por cámara: la posición que FoliOS les
 * conocía se libera en el mismo acto y queda anotada en el evento del folio.
 *
 * No reemplaza el cierre normal ni la salida directa desde Prefrío. Ver docs/DESPACHO_ATRASADO.md.
 */
final class ServicioDespachoAtrasado
{
    public const MOTIVO_FINALIZACION = 'Despacho atrasado registrado por administración.';

    public function __construct(
        private readonly AlcanceOperacionalUsuario $alcance,
        private readonly MotorTransicionesOperacionales $motor,
        private readonly ServicioTareasCarga $tareasCarga,
        private readonly ServicioPresenciaCargaAnden $presencias,
        private readonly ServicioAdministracionPallets $administracionPallets,
    ) {}

    /**
     * Cierra con la hora real una carga existente cuyos pallets no pasaron (o pasaron en parte)
     * por la tablet.
     *
     * @param  array<string, mixed>  $datos
     */
    public function cerrar(Carga $carga, array $datos, User $usuario): Carga
    {
        $this->asegurarAutorizado($usuario);
        [$cierre, $payload] = $this->datosCierre($datos);
        $payload['carga_id'] = $carga->id;
        $payloadHash = $this->hash($payload);

        return $this->transicionar('carga.cerrar_atrasado', $usuario, $payload, $cierre, $carga,
            function () use ($carga, $cierre, $payloadHash, $usuario): Carga {
                app(ServicioRetencionesLoteSag::class)->bloquearTemporada($carga->temporada_id);
                $previa = $this->cierrePrevio($cierre['operacion_id'], $payloadHash);
                if ($previa) {
                    return $previa;
                }

                $bloqueada = Carga::query()->lockForUpdate()->findOrFail($carga->id);
                if (in_array($bloqueada->estado, EstadoCarga::terminales(), true)) {
                    throw new DomainException("La carga {$bloqueada->codigo} ya está {$bloqueada->estado->value}; no se puede cerrar atrasada.");
                }

                $asignaciones = CargaFolio::query()
                    ->where('carga_id', $bloqueada->id)
                    ->whereHas('reservaActiva')
                    ->orderBy('folio_id')
                    ->lockForUpdate()
                    ->get();
                if ($asignaciones->isEmpty()) {
                    throw new DomainException('La carga no tiene pallets asignados para despachar.');
                }

                $this->despachar($bloqueada, $asignaciones, $cierre, $payloadHash, $usuario, 'carga_existente');

                return $bloqueada->refresh();
            });
    }

    /**
     * Núcleo común: valida todos los pallets antes de tocar nada y los despacha con la hora real.
     *
     * @param  Collection<int, CargaFolio>  $asignaciones  bloqueadas, ordenadas por folio_id
     * @param  array<string, mixed>  $cierre
     */
    private function despachar(Carga $carga, Collection $asignaciones, array $cierre, string $payloadHash, User $usuario, string $caso): void
    {
        /** @var CarbonImmutable $salidaAt */
        $salidaAt = $cierre['salida_at'];
        $anden = Anden::query()->whereKey($cierre['anden_id'])->where('activo', true)->lockForUpdate()->first();
        if (! $anden) {
            throw new DomainException('El andén indicado debe existir y estar activo.');
        }

        $folios = Folio::query()->whereKey($asignaciones->pluck('folio_id')->all())
            ->orderBy('id')->lockForUpdate()
            ->with(['ubicacionActual.camara:id,codigo', 'ubicacionActual.posicion:id,etiqueta', 'procesosPrefrio'])
            ->get()->keyBy('id');
        foreach ($asignaciones as $asignacion) {
            $asignacion->setRelation('folio', $folios[$asignacion->folio_id]);
        }

        $conIncidencia = IncidenciaCargaFolio::query()
            ->whereIn('carga_folio_id', $asignaciones->pluck('id'))
            ->where('estado', EstadoIncidenciaCarga::Abierta->value)
            ->lockForUpdate()
            ->pluck('carga_folio_id')
            ->all();

        $errores = [];
        foreach ($asignaciones as $asignacion) {
            $motivo = $this->motivoNoDespachable($asignacion, $carga, $salidaAt, in_array($asignacion->id, $conIncidencia, true));
            if ($motivo) {
                $errores[] = ['folio' => $asignacion->folio->numero_folio, ...$motivo];
            }
        }
        if ($errores !== []) {
            throw new FoliosCargaInvalidos($errores);
        }

        app(ServicioRetencionesLoteSag::class)->asegurarSalida($carga, $asignaciones);

        // Tareas del planificador que nadie empezó y que no son de esta carga (ubicar, despejar,
        // reingresar): el pallet ya no está. Las de la carga las cierra el término del camión.
        foreach ($asignaciones as $asignacion) {
            $this->administracionPallets->liberarTareasNoIniciadas(
                $asignacion->folio,
                $usuario,
                self::MOTIVO_FINALIZACION,
                fn (TareaMovimiento $tarea): bool => ! $this->esTareaDeLaCarga($tarea, $carga),
            );
        }

        foreach ($asignaciones as $asignacion) {
            $folio = $asignacion->folio;
            $ubicacion = $folio->ubicacionActual;
            $estadoPrevio = $asignacion->estado;
            $folio->procesosPrefrio
                ->sortByDesc(fn ($proceso) => $proceso->fechaResultado())
                ->first()
                ?->confirmarRetiroSiParcial($usuario, $salidaAt);
            $folio->update(['estado_operacional' => EstadoOperacionalFolio::Despachado, 'activo' => false]);
            $asignacion->reservaActiva()->lockForUpdate()->first()?->delete();
            $asignacion->update([
                'estado' => EstadoCargaFolio::Despachado,
                ...($asignacion->enviado_anden_at ? [] : [
                    'anden_id' => $anden->id,
                    'enviado_anden_por_user_id' => $usuario->id,
                    'enviado_anden_at' => $salidaAt,
                ]),
                'finalizado_por_user_id' => $usuario->id,
                'finalizado_at' => $salidaAt,
                'motivo_finalizacion' => self::MOTIVO_FINALIZACION,
            ]);
            $this->evento($carga, TipoEventoCarga::FolioDespachado, $usuario, $folio, [
                'salida_fisica_at' => $salidaAt->toAtomString(),
                'administrativo' => true,
                'estado_previo' => $estadoPrevio->value,
                ...($ubicacion ? ['camara' => $ubicacion->camara?->codigo, 'posicion' => $ubicacion->posicion?->etiqueta] : []),
            ]);
        }

        $folioIds = $asignaciones->pluck('folio_id')->all();
        app(ServicioUbicacionesDespachadas::class)->liberarEnCierre($folioIds);
        app(ServicioExistenciasSag::class)->sincronizar($folioIds, 'despacho', $carga->codigo);

        $registradaAt = CarbonImmutable::now();
        $carga->update([
            'estado' => EstadoCarga::Cerrada,
            'operacion_cierre_id' => $cierre['operacion_id'],
            'cierre_payload_hash' => $payloadHash,
            'patente' => $cierre['patente'],
            'conductor' => $cierre['conductor'],
            'observacion_cierre' => $cierre['observacion'],
            'cierre_administrativo' => true,
            'motivo_cierre_administrativo' => $cierre['motivo'],
            'datos_embarque_cierre' => $cierre['datos_embarque'] === [] ? null : $cierre['datos_embarque'],
            'cerrada_por_user_id' => $usuario->id,
            'cerrada_at' => $salidaAt,
            'cierre_registrado_at' => $registradaAt,
            'version' => $carga->version + 1,
            'actualizada_por_user_id' => $usuario->id,
        ]);
        $datosCierre = [
            'patente' => $cierre['patente'],
            'conductor' => $cierre['conductor'],
            'cantidad_folios' => $asignaciones->count(),
            'administrativo' => true,
            'motivo' => $cierre['motivo'],
            'anden_id' => $anden->id,
            ...($cierre['datos_embarque'] !== [] ? ['datos_embarque' => $cierre['datos_embarque']] : []),
            'salida_fisica_at' => $salidaAt->toAtomString(),
            'registrada_at' => $registradaAt->toAtomString(),
        ];
        $this->evento($carga, TipoEventoCarga::DespachoAtrasado, $usuario, datos: ['caso' => $caso, ...$datosCierre]);
        $this->evento($carga, TipoEventoCarga::CierreDespacho, $usuario, datos: $datosCierre);

        $this->tareasCarga->sincronizar($carga);
        $this->presencias->finalizarPorTermino($carga, $usuario, $cierre['operacion_id'], self::MOTIVO_FINALIZACION);
    }

    /** @return array{codigo: string, mensaje: string}|null */
    private function motivoNoDespachable(CargaFolio $asignacion, Carga $carga, CarbonImmutable $salidaAt, bool $conIncidencia): ?array
    {
        $folio = $asignacion->folio;
        $numero = $folio->numero_folio;

        if ($folio->temporada_id !== $carga->temporada_id) {
            return ['codigo' => 'temporada_no_coincide', 'mensaje' => "El folio {$numero} pertenece a otra temporada operacional."];
        }
        if (! in_array($folio->tipo_bulto, [TipoBulto::Pallet, TipoBulto::Saldo], true)) {
            return ['codigo' => 'tipo_bulto_no_permitido', 'mensaje' => "El folio {$numero} no es un pallet ni un saldo de producto."];
        }
        if (! $folio->activo || ! in_array($folio->estado_operacional, [
            EstadoOperacionalFolio::Disponible,
            EstadoOperacionalFolio::PendienteUbicacion,
            EstadoOperacionalFolio::PendientePrefrio,
        ], true)) {
            return ['codigo' => 'estado_no_disponible', 'mensaje' => sprintf(
                'El folio %s no está disponible para despachar; su estado es %s.', $numero, $folio->estado_operacional->value)];
        }
        if ($folio->condicion_termica === CondicionTermicaFolio::Retenido
            || $folio->habilitacion_almacenamiento === HabilitacionAlmacenamientoFolio::Retenido
            || $folio->retencionOperacionalActiva()->exists()) {
            return ['codigo' => 'retenido', 'mensaje' => "El folio {$numero} está retenido. Libéralo antes de regularizar su despacho."];
        }
        if ($conIncidencia) {
            return ['codigo' => 'incidencia_abierta', 'mensaje' => "El folio {$numero} tiene una incidencia abierta en la carga. Resuélvela primero."];
        }
        if ($folio->procesosPrefrio->contains(fn ($proceso): bool => in_array($proceso->estado?->value, ['cargado', 'en_proceso'], true))) {
            return ['codigo' => 'en_tunel_prefrio', 'mensaje' => "El folio {$numero} sigue en un túnel de Prefrío. Cierra o retira primero su Prefrío."];
        }
        if ($this->tieneTareaIniciada($folio)) {
            return ['codigo' => 'tarea_iniciada', 'mensaje' => "El folio {$numero} tiene un movimiento en curso en una tablet. Termínalo o cancélalo antes."];
        }

        $terminoPrefrio = $folio->procesosPrefrio->map(fn ($proceso) => $proceso->fechaResultado())->filter()->sortDesc()->first();
        if ($terminoPrefrio && $salidaAt->lt($terminoPrefrio)) {
            return ['codigo' => 'salida_antes_prefrio', 'mensaje' => sprintf(
                'La salida del folio %s no puede ser anterior al término de su Prefrío (%s).', $numero, CarbonImmutable::instance($terminoPrefrio)->format('d-m-Y H:i'))];
        }
        $ultimoRegistro = collect([$asignacion->enviado_anden_at, $asignacion->cargado_at])->filter()->max();
        if ($ultimoRegistro && $salidaAt->lt($ultimoRegistro)) {
            return ['codigo' => 'salida_antes_anden', 'mensaje' => sprintf(
                'La salida del folio %s no puede ser anterior a su registro en el andén (%s).', $numero, CarbonImmutable::instance($ultimoRegistro)->format('d-m-Y H:i'))];
        }

        return null;
    }

    private function tieneTareaIniciada(Folio $folio): bool
    {
        if (CustodiaTemporalManiobra::query()->where('folio_id', $folio->id)->where('estado', EstadoCustodiaTemporal::Activa)->exists()) {
            return true;
        }

        return app(ServicioExclusionPallet::class)->tareasActuales($folio->id)
            ->filter(fn (TareaMovimiento $tarea): bool => ! $tarea->estado->esFinal())
            ->contains(function (TareaMovimiento $tarea): bool {
                if ($tarea->iniciada_at !== null || $tarea->estado === EstadoTareaMovimiento::EnProceso) {
                    return true;
                }
                $maniobra = $tarea->maniobraOperacional;

                return $maniobra !== null && ($maniobra->secuencia_actual > 1 || $maniobra->pasos()
                    ->where(fn ($q) => $q->whereNotNull('iniciada_at')->orWhere('estado', EstadoTareaMovimiento::Completada->value))
                    ->exists());
            });
    }

    private function esTareaDeLaCarga(TareaMovimiento $tarea, Carga $carga): bool
    {
        return ($tarea->contexto['carga_id'] ?? $tarea->planOperacional?->contexto['carga_id'] ?? null) === $carga->id;
    }

    private function cierrePrevio(string $operacionId, string $payloadHash): ?Carga
    {
        $previa = Carga::query()->where('operacion_cierre_id', $operacionId)->lockForUpdate()->first();
        if ($previa && ! hash_equals((string) $previa->cierre_payload_hash, $payloadHash)) {
            throw new ConflictoOperacion('El UUID de la operación ya fue utilizado con datos diferentes.');
        }

        return $previa;
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    private function datosCierre(array $datos): array
    {
        $salidaAt = CarbonImmutable::parse($datos['ocurrido_at']);
        if ($salidaAt->isFuture()) {
            throw new DomainException('La fecha y hora de salida no puede estar en el futuro.');
        }
        $texto = fn (mixed $valor): ?string => is_string($valor) && trim($valor) !== '' ? trim($valor) : null;
        $datosEmbarque = array_filter(array_map($texto, $datos['datos_embarque'] ?? []), fn (?string $valor): bool => $valor !== null);
        ksort($datosEmbarque);

        $cierre = [
            'operacion_id' => (string) $datos['operacion_id'],
            'salida_at' => $salidaAt,
            'anden_id' => Str::lower((string) $datos['anden_id']),
            'patente' => Str::upper(trim((string) $datos['patente'])),
            'conductor' => trim((string) $datos['conductor']),
            'motivo' => trim((string) $datos['motivo']),
            'observacion' => $texto($datos['observacion'] ?? null),
            'datos_embarque' => $datosEmbarque,
        ];
        $payload = [...$cierre, 'salida_at' => $salidaAt->toAtomString()];
        unset($payload['operacion_id']);

        return [$cierre, $payload];
    }

    /** @param  array<string, mixed>  $payload */
    private function hash(array $payload): string
    {
        ksort($payload);

        return hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $cierre
     */
    private function transicionar(string $tipo, User $usuario, array $payload, array $cierre, ?Carga $carga, \Closure $accion): Carga
    {
        return $this->motor->ejecutar(new ComandoTransicionOperacional(
            dominio: DominioTransicionOperacional::Despacho,
            tipo: $tipo,
            usuario: $usuario,
            payload: $payload,
            operacionId: $cierre['operacion_id'],
            sujetoTipo: $carga ? Carga::class : null,
            sujetoId: $carga?->id,
            referencia: $carga?->codigo,
            ocurridoAt: $cierre['salida_at'],
        ), $accion);
    }

    private function asegurarAutorizado(User $usuario): void
    {
        if (! $this->alcance->puedeRegularizarDespachoFrigorifico($usuario)) {
            throw new OperacionNoAutorizada('Solo administración puede registrar un despacho atrasado.');
        }
    }

    /** @param  array<string, mixed>|null  $datos */
    private function evento(Carga $carga, TipoEventoCarga $tipo, User $usuario, ?Folio $folio = null, ?array $datos = null): void
    {
        EventoCarga::create([
            'carga_id' => $carga->id,
            'folio_id' => $folio?->id,
            'user_id' => $usuario->id,
            'tipo' => $tipo,
            'datos' => ['version' => $carga->version, ...($datos ?? [])],
        ]);
    }
}

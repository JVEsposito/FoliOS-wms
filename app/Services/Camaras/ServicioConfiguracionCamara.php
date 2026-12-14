<?php

namespace App\Services\Camaras;

use App\Enums\ContenidoCamara;
use App\Enums\EstadoCamara;
use App\Enums\EstadoPosicion;
use App\Enums\SentidoNumeracionBandas;
use App\Exceptions\OperacionNoAutorizada;
use App\Models\BandaOperacional;
use App\Models\Camara;
use App\Models\OcupacionColumnaMp;
use App\Models\Posicion;
use App\Models\ReservaPosicionInspeccionSag;
use App\Models\User;
use App\Services\Autorizacion\AlcanceOperacionalUsuario;
use App\Services\Secuencias\ServicioSecuenciaDocumento;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ServicioConfiguracionCamara
{
    public function __construct(
        private readonly AlcanceOperacionalUsuario $alcance,
        private readonly ServicioSecuenciaDocumento $secuencias,
        private readonly ServicioBandasOperacionales $bandasOperacionales,
    ) {}

    public function siguienteCodigo(): string
    {
        return $this->codigo($this->secuencias->consultarSiguiente('camaras'));
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    public function crear(array $datos, User $usuario): Camara
    {
        $contenido = ContenidoCamara::from($datos['contenido']);

        if (! $this->alcance->puedeCrearCamara($usuario, $contenido)) {
            throw new OperacionNoAutorizada(
                'El usuario no puede crear cámaras para esta área.',
            );
        }

        return DB::transaction(function () use ($datos, $usuario): Camara {
            $camara = Camara::create([
                'codigo' => $this->codigo(
                    $this->secuencias->reservarSiguiente('camaras'),
                ),
                'nombre' => trim($datos['nombre']),
                'tipo' => $datos['tipo'],
                'contenido' => $datos['contenido'],
                'estado' => EstadoCamara::Activa->value,
                'cantidad_bandas' => (int) $datos['bandas'],
                'posiciones_por_banda' => (int) $datos['posiciones_por_banda'],
                'cantidad_niveles' => (int) $datos['niveles'],
                'altura_maxima_bins' => $this->alturaMaximaBins($datos),
                'sentido_numeracion_bandas' => $datos['sentido_numeracion_bandas']
                    ?? SentidoNumeracionBandas::IzquierdaADerecha->value,
                'creado_por_user_id' => $usuario->id,
                'actualizado_por_user_id' => $usuario->id,
            ]);

            $fueraServicio = collect($datos['posiciones_fuera_servicio'] ?? [])
                ->mapWithKeys(fn (array $coordenada): array => [
                    $this->clave(
                        (int) $coordenada['banda'],
                        (int) $coordenada['posicion'],
                        (int) $coordenada['nivel'],
                    ) => true,
                ]);
            $ahora = now();
            $posiciones = [];

            for ($banda = 1; $banda <= (int) $datos['bandas']; $banda++) {
                for ($posicion = 1; $posicion <= (int) $datos['posiciones_por_banda']; $posicion++) {
                    for ($nivel = 1; $nivel <= (int) $datos['niveles']; $nivel++) {
                        $posiciones[] = [
                            'id' => (string) Str::uuid(),
                            'camara_id' => $camara->id,
                            'banda' => $banda,
                            'posicion' => $posicion,
                            'nivel' => $nivel,
                            'etiqueta' => $this->etiqueta($banda, $posicion, $nivel),
                            'estado' => $fueraServicio->has($this->clave($banda, $posicion, $nivel))
                                ? EstadoPosicion::FueraDeServicio->value
                                : EstadoPosicion::Activa->value,
                            'created_at' => $ahora,
                            'updated_at' => $ahora,
                        ];
                    }
                }
            }

            foreach (array_chunk($posiciones, 250) as $lote) {
                Posicion::query()->insert($lote);
            }

            $this->bandasOperacionales->sincronizar($camara, $usuario);

            return $camara->loadCount([
                'posiciones',
                'posiciones as posiciones_activas_count' => fn ($consulta) => $consulta
                    ->where('estado', EstadoPosicion::Activa->value),
            ])->loadMax('posiciones', 'banda')
                ->loadMax('posiciones', 'posicion')
                ->loadMax('posiciones', 'nivel');
        }, attempts: 3);
    }

    private function codigo(int $numero): string
    {
        return sprintf('CAM-%02d', $numero);
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    public function actualizar(Camara $camara, array $datos, User $usuario): Camara
    {
        if (! $this->alcance->puedeAdministrarCamaras($usuario)) {
            throw new OperacionNoAutorizada('Solo el administrador puede modificar cámaras.');
        }

        return DB::transaction(function () use ($camara, $datos, $usuario): Camara {
            $camaraBloqueada = Camara::query()->lockForUpdate()->findOrFail($camara->id);
            $this->asegurarSinSesionActiva($camaraBloqueada);
            $this->bloquearBandasOperacionales($camaraBloqueada);
            $this->asegurarSinReservaSag($camaraBloqueada);

            $posiciones = Posicion::query()
                ->where('camara_id', $camaraBloqueada->id)
                ->with('ubicacionActual.folio:id,numero_folio')
                ->lockForUpdate()
                ->get();

            $estado = EstadoCamara::from(
                $datos['estado'] ?? $camaraBloqueada->estado->value,
            );

            if ($estado === EstadoCamara::Inactiva) {
                $this->asegurarSinFolios($posiciones);
            }

            if ($camaraBloqueada->contenido->value !== $datos['contenido']) {
                $this->asegurarSinFolios($posiciones);
            }
            $this->asegurarPlanoMp($camaraBloqueada, $datos, $estado);

            $this->sincronizarPosiciones($camaraBloqueada, $posiciones, $datos);

            $camaraBloqueada->update([
                'nombre' => trim($datos['nombre']),
                'tipo' => $datos['tipo'],
                'contenido' => $datos['contenido'],
                'estado' => $estado,
                'cantidad_bandas' => (int) $datos['bandas'],
                'posiciones_por_banda' => (int) $datos['posiciones_por_banda'],
                'cantidad_niveles' => (int) $datos['niveles'],
                'altura_maxima_bins' => $this->alturaMaximaBins($datos),
                'sentido_numeracion_bandas' => $datos['sentido_numeracion_bandas']
                    ?? $camaraBloqueada->sentido_numeracion_bandas->value,
                'version_plano' => $camaraBloqueada->version_plano + 1,
                'actualizado_por_user_id' => $usuario->id,
            ]);

            $this->bandasOperacionales->sincronizar($camaraBloqueada, $usuario);

            return $camaraBloqueada->refresh();
        }, attempts: 3);
    }

    public function desactivar(Camara $camara, User $usuario): Camara
    {
        if (! $this->alcance->puedeAdministrarCamaras($usuario)) {
            throw new OperacionNoAutorizada('Solo el administrador puede desactivar cámaras.');
        }

        return DB::transaction(function () use ($camara, $usuario): Camara {
            $camaraBloqueada = Camara::query()->lockForUpdate()->findOrFail($camara->id);
            $this->asegurarSinSesionActiva($camaraBloqueada);
            $this->bloquearBandasOperacionales($camaraBloqueada);
            $this->asegurarSinReservaSag($camaraBloqueada);

            $posiciones = Posicion::query()
                ->where('camara_id', $camaraBloqueada->id)
                ->with('ubicacionActual.folio:id,numero_folio')
                ->lockForUpdate()
                ->get();

            $this->asegurarSinFolios($posiciones);

            $camaraBloqueada->update([
                'estado' => EstadoCamara::Inactiva,
                'version_plano' => $camaraBloqueada->version_plano + 1,
                'actualizado_por_user_id' => $usuario->id,
            ]);

            return $camaraBloqueada->refresh();
        }, attempts: 3);
    }

    public function etiqueta(int $banda, int $posicion, int $nivel): string
    {
        return sprintf('B%02d-P%02d-N%d', $banda, $posicion, $nivel);
    }

    private function clave(int $banda, int $posicion, int $nivel): string
    {
        return "{$banda}:{$posicion}:{$nivel}";
    }

    private function asegurarSinSesionActiva(Camara $camara): void
    {
        if ($camara->bloqueo()->exists()) {
            throw new DomainException(
                'La cámara está siendo modificada desde una tablet. Cierre esa sesión antes de administrarla.',
            );
        }
    }

    private function bloquearBandasOperacionales(Camara $camara): void
    {
        BandaOperacional::query()
            ->where('camara_id', $camara->id)
            ->orderBy('numero')
            ->lockForUpdate()
            ->get(['id']);
    }

    private function asegurarSinReservaSag(Camara $camara): void
    {
        if (ReservaPosicionInspeccionSag::query()
            ->whereNotNull('clave_bloqueo')
            ->whereHas('posicion', fn ($consulta) => $consulta->where('camara_id', $camara->id))
            ->lockForUpdate()
            ->exists()) {
            throw new DomainException(
                'La cámara conserva capacidad reservada para una inspección SAG activa.',
            );
        }
    }

    /**
     * @param  Collection<int, Posicion>  $posiciones
     */
    private function asegurarSinFolios(Collection $posiciones): void
    {
        $ocupada = $posiciones->first(fn (Posicion $posicion): bool => $posicion->ubicacionActual !== null);

        if ($ocupada) {
            throw new DomainException(sprintf(
                'La cámara contiene el folio %s en %s. Muévalo antes de desactivar la cámara.',
                $ocupada->ubicacionActual->folio->numero_folio,
                $ocupada->etiqueta,
            ));
        }
    }

    /**
     * @param  Collection<int, Posicion>  $posiciones
     * @param  array<string, mixed>  $datos
     */
    private function sincronizarPosiciones(
        Camara $camara,
        Collection $posiciones,
        array $datos,
    ): void {
        $bandas = (int) $datos['bandas'];
        $cantidadPosiciones = (int) $datos['posiciones_por_banda'];
        $niveles = (int) $datos['niveles'];
        $fueraServicio = collect($datos['posiciones_fuera_servicio'] ?? [])
            ->mapWithKeys(fn (array $coordenada): array => [
                $this->clave(
                    (int) $coordenada['banda'],
                    (int) $coordenada['posicion'],
                    (int) $coordenada['nivel'],
                ) => true,
            ]);
        $existentes = $posiciones->keyBy(
            fn (Posicion $posicion): string => $this->clave(
                $posicion->banda,
                $posicion->posicion,
                $posicion->nivel,
            ),
        );

        foreach ($posiciones as $posicion) {
            $dentroDelPlano = $posicion->banda <= $bandas
                && $posicion->posicion <= $cantidadPosiciones
                && $posicion->nivel <= $niveles;
            $fuera = $dentroDelPlano === false || $fueraServicio->has($this->clave(
                $posicion->banda,
                $posicion->posicion,
                $posicion->nivel,
            ));

            if ($fuera && $posicion->ubicacionActual) {
                throw new DomainException(sprintf(
                    'No se puede retirar %s: contiene el folio %s.',
                    $posicion->etiqueta,
                    $posicion->ubicacionActual->folio->numero_folio,
                ));
            }

            $posicion->update([
                'estado' => $fuera
                    ? EstadoPosicion::FueraDeServicio
                    : EstadoPosicion::Activa,
            ]);
        }

        for ($banda = 1; $banda <= $bandas; $banda++) {
            for ($posicion = 1; $posicion <= $cantidadPosiciones; $posicion++) {
                for ($nivel = 1; $nivel <= $niveles; $nivel++) {
                    $clave = $this->clave($banda, $posicion, $nivel);

                    if ($existentes->has($clave)) {
                        continue;
                    }

                    Posicion::create([
                        'camara_id' => $camara->id,
                        'banda' => $banda,
                        'posicion' => $posicion,
                        'nivel' => $nivel,
                        'etiqueta' => $this->etiqueta($banda, $posicion, $nivel),
                        'estado' => $fueraServicio->has($clave)
                            ? EstadoPosicion::FueraDeServicio
                            : EstadoPosicion::Activa,
                    ]);
                }
            }
        }
    }

    /** La altura del plano MP solo existe en cámaras de materia prima. */
    private function alturaMaximaBins(array $datos): ?int
    {
        return $datos['contenido'] === ContenidoCamara::MateriaPrima->value && filled($datos['altura_maxima_bins'] ?? null)
            ? (int) $datos['altura_maxima_bins'] : null;
    }

    /** Un cambio de configuración no puede dejar bins del plano MP fuera de la cámara, sobre la altura o sin columna. */
    private function asegurarPlanoMp(Camara $camara, array $datos, EstadoCamara $estado): void
    {
        $ocupaciones = OcupacionColumnaMp::query()->where('camara_id', $camara->id)->with('posicion:id,banda,posicion,etiqueta')
            ->selectRaw('posicion_id, sum(bins) as bins')->groupBy('posicion_id')->get();
        if ($ocupaciones->isEmpty()) {
            return;
        }
        if ($estado === EstadoCamara::Inactiva || $datos['contenido'] !== ContenidoCamara::MateriaPrima->value) {
            throw new DomainException('La cámara tiene lotes en su plano de estiba. Reubícalos o trasládalos antes.');
        }
        $altura = $this->alturaMaximaBins($datos);
        $maxima = $ocupaciones->sortByDesc('bins')->first();
        if ($altura === null || $altura < (int) $maxima->bins) {
            throw new DomainException("La altura no puede quedar bajo {$maxima->bins} bins: {$maxima->posicion->etiqueta} ya tiene {$maxima->bins}.");
        }
        $fuera = $ocupaciones->first(fn ($ocupacion) => $ocupacion->posicion->banda > (int) $datos['bandas']
            || $ocupacion->posicion->posicion > (int) $datos['posiciones_por_banda']);
        if ($fuera) {
            throw new DomainException("No se puede retirar {$fuera->posicion->etiqueta}: tiene bins de lotes MP.");
        }
    }
}

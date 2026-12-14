<?php

namespace App\Services\Existencias;

use App\Exceptions\ConflictoOperacion;
use App\Models\ConexionExterna;
use App\Models\ConfiguracionOrigen;
use App\Models\LecturaStockOrigen;
use App\Models\PalletStockOrigen;
use App\Services\Integraciones\ServicioCatalogoStockOrigen;
use App\Services\Integraciones\ServicioLecturaStockOrigen;
use App\Services\Temporadas\ServicioTemporadaActiva;
use Illuminate\Database\Eloquent\Builder;

final class CortePlantaPt
{
    public function __construct(
        private readonly ServicioLecturaStockOrigen $lector,
        private readonly ServicioCatalogoStockOrigen $catalogo,
        private readonly ServicioTemporadaActiva $temporadas,
    ) {}

    /** La consulta y su confirmación usan la misma definición de alcance de frigorífico. */
    public function alcances(): array
    {
        [$lectura, $config] = $this->vigente();
        $temporada = $this->temporadas->obtener();
        $bodega = $this->frigorifico($config);
        $grupos = $this->copia($lectura)->where('presente', true)
            ->where('bodega_origen', $bodega)->whereNotNull('empresa')->whereNotNull('temporada_origen')
            ->whereJsonDoesntContain('mezclados', 'empresa')->whereJsonDoesntContain('mezclados', 'temporada_origen')
            ->distinct()->orderBy('empresa')->orderBy('temporada_origen')->get(['empresa', 'temporada_origen', 'bodega_origen']);
        $opciones = [];
        foreach ($grupos as $grupo) {
            if ($grupo->bodega_origen === $bodega) {
                $opciones[] = ['cliente' => $grupo->empresa, 'nombre' => $this->catalogo->cliente($grupo->empresa)?->nombre ?? $grupo->empresa,
                    'bodega' => $bodega, 'temporada_origen' => $grupo->temporada_origen];
            }
        }
        if (! $opciones) {
            throw new ConflictoOperacion("No hay stock PT identificado para frigorífico ($bodega). Actualiza planta y revisa el mapeo de cliente, bodega y temporada.");
        }

        return $this->cabecera($lectura, $config, $temporada->codigo) + ['alcances' => $opciones];
    }

    public function abrir(array $datos, bool $bloquear): array
    {
        [$lectura, $config] = $this->vigente($bloquear);
        $temporada = $this->temporadas->obtener($bloquear);
        if ($lectura->id !== $datos['lectura_id'] || $datos['bodega'] !== $this->frigorifico($config)) {
            throw new ConflictoOperacion('Cambió el corte o el origen de frigorífico. Vuelve a consultar.');
        }
        $consulta = $this->copia($lectura)
            ->where('empresa', $datos['cliente'])->where('bodega_origen', $datos['bodega'])
            ->where('temporada_origen', $datos['temporada_origen'])
            ->whereJsonDoesntContain('mezclados', 'empresa')->whereJsonDoesntContain('mezclados', 'temporada_origen');
        $muestra = (clone $consulta)->where('presente', true)->first();
        if (! $muestra || $muestra->empresa !== $datos['cliente'] || $muestra->bodega_origen !== $datos['bodega']
            || $muestra->temporada_origen !== $datos['temporada_origen']) {
            throw new ConflictoOperacion('El alcance debe contener stock vigente del cliente en frigorífico.');
        }

        // Para un ausente solo sirve un antecedente global de la misma configuración.
        $consulta->whereIn('lectura_stock_origen_id', LecturaStockOrigen::query()->select('id')
            ->where('configuracion_hash', $lectura->configuracion_hash)->whereNull('numero_pallet')->where('estado', 'correcta'));

        return [$lectura, $temporada, $consulta, $this->cabecera($lectura, $config, $temporada->codigo)];
    }

    private function vigente(bool $bloquear = false): array
    {
        if ($bloquear) {
            ConfiguracionOrigen::whereKey(ConfiguracionOrigen::STOCK)->lockForUpdate()->first();
            ConexionExterna::where('activa', true)->orderBy('id')->sharedLock()->get(['id']);
        }
        $config = $this->lector->configuracion();
        $lectura = LecturaStockOrigen::query()->where('ambito', $config['ambito'])->where('bodega', $config['bodega'])
            ->whereNull('numero_pallet')->latest('iniciada_at')->latest('id')->first();
        if (! $config['habilitada'] || ! $config['conexion'] || $lectura?->estado !== 'correcta'
            || $lectura->configuracion_hash !== $this->lector->huellaConfiguracion($config)
            || ! $lectura->terminada_at || $lectura->terminada_at->isFuture()
            || $lectura->iniciada_at->lt(now()->subMinutes((int) config('integraciones.stock_pt.vigencia_minutos', 20)))
            || $lectura->pallets < 1 || $lectura->filas < $lectura->pallets) {
            throw new ConflictoOperacion('Se necesita una lectura completa, correcta y vigente. Vuelve a leer el stock de planta.');
        }
        $presentes = $this->copia($lectura)->where('presente', true);
        if ((clone $presentes)->count() !== $lectura->pallets
            || $presentes->where('lectura_stock_origen_id', $lectura->id)->count() !== $lectura->pallets) {
            throw new ConflictoOperacion('La copia está incompleta o contiene consultas individuales. Vuelve a leer planta.');
        }

        return [$lectura, $config];
    }

    private function copia(LecturaStockOrigen $lectura): Builder
    {
        return PalletStockOrigen::query()->where('ambito', $lectura->ambito)->where('bodega', $lectura->bodega);
    }

    private function frigorifico(array $config): string
    {
        $campo = $config['perfil']['campos']['cod_bodega'] ?? 'cod_bodega';
        foreach ($config['perfil']['filtros'] ?? [] as $filtro) {
            if ($filtro['columna'] === $campo) {
                return trim((string) $filtro['valor']);
            }
        }

        return $config['bodega'] !== '' ? $config['bodega'] : (string) config('integraciones.stock_pt.bodega');
    }

    private function cabecera(LecturaStockOrigen $lectura, array $config, string $temporada): array
    {
        return ['lectura_id' => $lectura->id, 'leida_at' => $lectura->terminada_at->toAtomString(),
            'corte_at' => now()->toAtomString(), 'temporada' => $temporada, 'bodega' => $this->frigorifico($config),
            'filtros' => array_map(fn ($f) => $f['columna'].' = '.$f['valor'], $config['perfil']['filtros'] ?? [])];
    }
}

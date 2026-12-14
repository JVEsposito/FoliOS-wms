<?php

namespace App\Services\Existencias;

use App\Exceptions\ConflictoOperacion;
use App\Models\ConexionExterna;
use App\Models\ConfiguracionOrigen;
use App\Models\Folio;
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
        $grupos = $this->identificados($lectura, $bodega)
            ->where(fn ($q) => $q->where('presente', true)->orWhereIn('numero_pallet', Folio::query()
                ->where('temporada_id', $temporada->id)->where('activo', true)->whereIn('tipo_bulto', ['pallet', 'saldo'])->select('numero_folio')))
            ->distinct()->orderBy('empresa')->orderBy('temporada_origen')->get(['empresa', 'temporada_origen']);
        $opciones = [];
        foreach ($grupos as $grupo) {
            if (filled($grupo->empresa) && filled($grupo->temporada_origen)) {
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
        $temporada = $this->temporadas->obtener($bloquear);
        if ($bloquear) {
            // Antes de la primera lectura sin bloqueo, esperar cualquier reserva o movimiento concurrente.
            Folio::whereIn('numero_folio', array_column($datos['seleccion'], 'numero'))->orderBy('id')->lockForUpdate()->get(['id']);
        }
        [$lectura, $config] = $this->vigente($bloquear);
        if ($lectura->id !== $datos['lectura_id'] || $datos['bodega'] !== $this->frigorifico($config)) {
            throw new ConflictoOperacion('Cambió el corte o el origen de frigorífico. Vuelve a consultar.');
        }
        $grupo = $this->identificados($lectura, $datos['bodega'])->where('empresa', $datos['cliente']);
        $consulta = (clone $grupo)->where('temporada_origen', $datos['temporada_origen']);
        $muestra = (clone $consulta)->orderByDesc('presente')->first();
        if (! $muestra || $muestra->empresa !== $datos['cliente'] || $muestra->temporada_origen !== $datos['temporada_origen']) {
            throw new ConflictoOperacion('El alcance no corresponde al cliente y la temporada del corte.');
        }
        $variosCiclos = $grupo->where('presente', true)->where('temporada_origen', '!=', $datos['temporada_origen'])->exists();
        $cabecera = $this->cabecera($lectura, $config, $temporada->codigo);
        $cabecera['varios_ciclos'] = $variosCiclos;
        $cabecera['sin_presentes'] = ! $muestra->presente;
        $campos = $config['perfil']['campos'] ?? [];
        $permitidos = [$campos['cod_empresa'] ?? 'cod_empresa', $campos['cod_bodega'] ?? 'cod_bodega', $campos['cod_temporada'] ?? 'cod_temporada'];
        $cabecera['parcial'] = collect($config['perfil']['filtros'] ?? [])->contains(fn ($f) => ! in_array($f['columna'], $permitidos, true)
            && ! ($f['columna'] === 'cod_tipo_articulo' && strtoupper((string) $f['valor']) === 'PT'));

        return [$lectura, $temporada, $consulta, $cabecera];
    }

    private function identificados(LecturaStockOrigen $lectura, string $bodega): Builder
    {
        // Solo sirven antecedentes globales de esta configuración. El modo clásico ya filtraba por bodega en SQL.
        return $this->copia($lectura)->where(fn ($q) => $q->where('bodega_origen', $bodega)
            ->when($lectura->bodega === $bodega, fn ($q) => $q->orWhereNull('bodega_origen')))
            ->whereNotNull('empresa')->whereNotNull('temporada_origen')
            ->whereJsonDoesntContain('mezclados', 'empresa')->whereJsonDoesntContain('mezclados', 'temporada_origen')
            ->whereIn('lectura_stock_origen_id', LecturaStockOrigen::query()->select('id')
                ->where('configuracion_hash', $lectura->configuracion_hash)->whereNull('numero_pallet')->where('estado', 'correcta'));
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

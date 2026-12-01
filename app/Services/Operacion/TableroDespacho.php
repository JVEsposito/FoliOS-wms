<?php

namespace App\Services\Operacion;

use App\Enums\EstadoCargaFolio;
use App\Enums\EstadoEmbarque;
use App\Models\CargaFolio;
use App\Models\ControlDespacho;
use App\Models\Embarque;
use App\Models\InstructivoEmbarque;
use App\Models\Temporada;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Lo programado y lo que está pasando en despacho, en un solo paquete liviano para el
 * calendario de «Operación ahora» y la pantalla de oficina. Los embarques dicen cuándo
 * debe salir cada carga; el resumen de despacho dice cuánto lleva acopiado y cargado.
 * Las naves y el stacking los agrega el navegador desde la base de itinerarios.
 */
class TableroDespacho
{
    public function __construct(private readonly ResumenDespachoOperacion $resumen) {}

    /** @return array<string, mixed> */
    public function obtener(Temporada $temporada, CarbonImmutable $desde, CarbonImmutable $hasta, CarbonImmutable $ahora): array
    {
        $embarques = $this->embarques($temporada, $desde, $hasta)
            ->with(['cliente:id,codigo,nombre', 'carga:id,codigo,estado,patente,conductor,cerrada_at,datos_embarque_cierre', 'carga.controlDespacho:id,carga_id,encabezado',
                'carga.presenciasAnden' => fn ($q) => $q->with('anden:id,codigo')->latest('ingresada_at'), 'puertoEmbarque:id,codigo,nombre',
                'instructivos' => fn ($q) => $q->with('paisDestino:id,nombre_es', 'puertoDestino:id,codigo,nombre')->orderBy('orden')->orderBy('id')])
            ->orderBy('fecha_programada')->orderBy('hora_programada')->get();
        $despacho = $this->resumen->obtener($temporada);
        $pallets = $this->pallets($embarques->pluck('carga_id')->filter()->unique()->values()->all());

        return [
            'generado_at' => $ahora->toAtomString(),
            'hoy' => $ahora->toDateString(),
            'desde' => $desde->toDateString(),
            'hasta' => $hasta->toDateString(),
            'embarques' => $embarques->map(fn (Embarque $e): array => $this->embarque($e, $pallets[$e->carga_id] ?? null))->values()->all(),
            'cargas' => array_map(fn (array $c): array => [
                'id' => $c['id'],
                'codigo' => $c['codigo'],
                'embarque' => $c['embarque'],
                'clientes' => $c['clientes'],
                'estado' => $c['estado'],
                'prioridad' => $c['prioridad'],
                'anden' => $c['anden'],
                'camion_en_anden' => $c['camion_en_anden'],
                'incidencias_abiertas' => $c['incidencias_abiertas'],
                'salida_restringida_sag' => $c['salida_restringida_sag'],
                'lista_para_cerrar' => $c['lista_para_cerrar'],
                'separacion' => ['acopiados' => $c['separacion']['acopiados'], 'en_anden' => $c['separacion']['en_anden'], 'total' => $c['separacion']['total']],
                'carguio' => ['cargados' => $c['carguio']['cargados'], 'total' => $c['carguio']['total'], 'porcentaje' => $c['carguio']['porcentaje']],
                'publicada_at' => $c['publicada_at'],
            ], $despacho['cargas']),
        ];
    }

    /**
     * Lo que la pantalla muestra de cada embarque. La nave, el contenedor y la patente se
     * toman del embarque y, si no se registraron ahí, de la planilla de control de despacho o
     * del cierre de la carga: despacho suele completarlos al cargar.
     */
    private function embarque(Embarque $e, ?array $pallets): array
    {
        $carga = $e->carga;
        $control = (array) ($carga?->controlDespacho?->encabezado ?? []);
        $cierre = (array) ($carga?->datos_embarque_cierre ?? []);
        $presencia = $carga?->presenciasAnden->first();
        $texto = fn (mixed ...$valores): ?string => collect($valores)->map(fn ($v): string => trim((string) $v))->first(fn (string $v): bool => $v !== '');

        return [
            'id' => $e->id,
            'codigo' => $e->codigo,
            'fecha' => $e->fecha_programada->toDateString(),
            'hora' => substr((string) $e->hora_programada, 0, 5),
            'modalidad' => $e->modalidad->value,
            'estado' => $e->estado->value,
            'cliente' => $e->cliente?->nombre,
            'nave' => $texto($e->nave_vuelo, $control['nave'] ?? null),
            'transportista' => $texto($e->transportista, $control['empresa_transporte'] ?? null),
            'puerto' => $e->puertoEmbarque?->nombre ?? $e->puerto_embarque,
            'puerto_codigo' => $e->puertoEmbarque?->codigo,
            'contenedor' => $texto($e->contenedor, $cierre['contenedor'] ?? null, $control['contenedor'] ?? null),
            'sello' => $texto($e->sello, $control['sello_naviera'] ?? null),
            'patente' => $texto($presencia?->patente, $carga?->patente, $e->patente_camion, $control['patente_camion'] ?? null),
            'pallets' => $e->instructivos->every(fn (InstructivoEmbarque $i): bool => $i->cantidad_pallets !== null) && $e->instructivos->isNotEmpty()
                ? (int) $e->instructivos->sum('cantidad_pallets') : null,
            'destinos' => $e->instructivos->map(fn (InstructivoEmbarque $i): ?string => $i->puertoDestino?->nombre ?? $i->destino_ciudad ?? $i->paisDestino?->nombre_es ?? $i->destino_pais)
                ->filter()->unique()->values()->all(),
            'paises' => $e->instructivos->map(fn (InstructivoEmbarque $i): ?string => $i->paisDestino?->nombre_es ?? $i->destino_pais)->filter()->unique()->values()->all(),
            'recibidores' => $e->instructivos->pluck('recibidor')->filter()->unique()->values()->all(),
            'bookings' => $e->instructivos->pluck('booking')->filter()->unique()->values()->all(),
            'carga' => $carga ? [
                'id' => $carga->id,
                'codigo' => $carga->codigo,
                'estado' => $carga->estado->value,
                'pallets' => $pallets['total'] ?? 0,
                'cargados' => $pallets['cargados'] ?? 0,
                'anden' => $presencia?->anden?->codigo,
                'ingreso_at' => $presencia?->ingresada_at?->toAtomString(),
                'inicio_carguio' => $control['hora_inicio'] ?? null,
                'termino_carguio' => $control['hora_termino'] ?? null,
                'salida_at' => ($presencia?->finalizada_at ?? $carga->cerrada_at)?->toAtomString(),
                'cerrada_at' => $carga->cerrada_at?->toAtomString(),
            ] : null,
        ];
    }

    /**
     * Pallets por carga, también de las ya cerradas (el resumen de despacho solo trae las
     * activas): los vigentes y cuántos quedaron cargados o despachados.
     *
     * @param  list<string>  $cargas
     * @return array<string, array{total: int, cargados: int}>
     */
    private function pallets(array $cargas): array
    {
        if ($cargas === []) {
            return [];
        }
        $fuera = [EstadoCargaFolio::Descartado->value, EstadoCargaFolio::Reemplazado->value, EstadoCargaFolio::Retornado->value];
        $cargados = [EstadoCargaFolio::Cargado->value, EstadoCargaFolio::Despachado->value];

        return CargaFolio::query()->whereIn('carga_id', $cargas)->whereNotIn('estado', $fuera)
            ->groupBy('carga_id')
            ->selectRaw('carga_id, count(*) as total, sum(case when estado in (?, ?) then 1 else 0 end) as cargados', $cargados)
            ->get()
            ->mapWithKeys(fn (CargaFolio $f): array => [$f->carga_id => ['total' => (int) $f->getAttribute('total'), 'cargados' => (int) $f->getAttribute('cargados')]])
            ->all();
    }

    /** Cambia cuando se crea, edita o reprograma un embarque del rango o uno de sus instructivos. */
    public function firma(Temporada $temporada, CarbonImmutable $desde, CarbonImmutable $hasta): string
    {
        $embarques = $this->embarques($temporada, $desde, $hasta)
            ->toBase()->selectRaw('count(*) as total, max(updated_at) as cambio, coalesce(sum(version), 0) as versiones')->first();
        $instructivos = InstructivoEmbarque::query()
            ->whereHas('embarque', fn (Builder $q): Builder => $this->filtro($q, $temporada, $desde, $hasta))
            ->toBase()->selectRaw('count(*) as total, max(updated_at) as cambio')->first();

        $controles = ControlDespacho::query()
            ->whereIn('carga_id', $this->embarques($temporada, $desde, $hasta)->whereNotNull('carga_id')->select('carga_id'))
            ->toBase()->selectRaw('count(*) as total, max(updated_at) as cambio')->first();

        return implode('|', [$embarques->total, $embarques->cambio, $embarques->versiones, $instructivos->total, $instructivos->cambio, $controles->total, $controles->cambio]);
    }

    /** @return Builder<Embarque> */
    private function embarques(Temporada $temporada, CarbonImmutable $desde, CarbonImmutable $hasta): Builder
    {
        return $this->filtro(Embarque::query(), $temporada, $desde, $hasta);
    }

    private function filtro(Builder $q, Temporada $temporada, CarbonImmutable $desde, CarbonImmutable $hasta): Builder
    {
        return $q->where('temporada_id', $temporada->id)
            ->whereBetween('fecha_programada', [$desde->toDateString(), $hasta->toDateString()])
            ->where('estado', '!=', EstadoEmbarque::Cancelado->value);
    }
}

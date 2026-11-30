<?php

namespace App\Services\Operacion;

use App\Enums\EstadoEmbarque;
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
            ->with(['cliente:id,codigo,nombre', 'carga:id,codigo,estado', 'puertoEmbarque:id,codigo,nombre',
                'instructivos' => fn ($q) => $q->with('paisDestino:id,nombre_es', 'puertoDestino:id,codigo,nombre')->orderBy('orden')->orderBy('id')])
            ->orderBy('fecha_programada')->orderBy('hora_programada')->get();
        $despacho = $this->resumen->obtener($temporada);

        return [
            'generado_at' => $ahora->toAtomString(),
            'hoy' => $ahora->toDateString(),
            'desde' => $desde->toDateString(),
            'hasta' => $hasta->toDateString(),
            'embarques' => $embarques->map(fn (Embarque $e): array => [
                'id' => $e->id,
                'codigo' => $e->codigo,
                'fecha' => $e->fecha_programada->toDateString(),
                'hora' => substr((string) $e->hora_programada, 0, 5),
                'modalidad' => $e->modalidad->value,
                'estado' => $e->estado->value,
                'cliente' => $e->cliente?->nombre,
                'nave' => $e->nave_vuelo,
                'transportista' => $e->transportista,
                'puerto' => $e->puertoEmbarque?->nombre ?? $e->puerto_embarque,
                'puerto_codigo' => $e->puertoEmbarque?->codigo,
                'contenedor' => $e->contenedor,
                'pallets' => $e->instructivos->every(fn (InstructivoEmbarque $i): bool => $i->cantidad_pallets !== null) && $e->instructivos->isNotEmpty()
                    ? (int) $e->instructivos->sum('cantidad_pallets') : null,
                'destinos' => $e->instructivos->map(fn (InstructivoEmbarque $i): ?string => $i->puertoDestino?->nombre ?? $i->destino_ciudad ?? $i->paisDestino?->nombre_es ?? $i->destino_pais)
                    ->filter()->unique()->values()->all(),
                'bookings' => $e->instructivos->pluck('booking')->filter()->unique()->values()->all(),
                'carga' => $e->carga ? ['id' => $e->carga->id, 'codigo' => $e->carga->codigo, 'estado' => $e->carga->estado->value] : null,
            ])->values()->all(),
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

    /** Cambia cuando se crea, edita o reprograma un embarque del rango o uno de sus instructivos. */
    public function firma(Temporada $temporada, CarbonImmutable $desde, CarbonImmutable $hasta): string
    {
        $embarques = $this->embarques($temporada, $desde, $hasta)
            ->toBase()->selectRaw('count(*) as total, max(updated_at) as cambio, coalesce(sum(version), 0) as versiones')->first();
        $instructivos = InstructivoEmbarque::query()
            ->whereHas('embarque', fn (Builder $q): Builder => $this->filtro($q, $temporada, $desde, $hasta))
            ->toBase()->selectRaw('count(*) as total, max(updated_at) as cambio')->first();

        return implode('|', [$embarques->total, $embarques->cambio, $embarques->versiones, $instructivos->total, $instructivos->cambio]);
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

<?php

namespace App\Services\Consultas;

use App\Enums\ModalidadSalidaCarga;
use App\Enums\TipoEventoCarga;
use App\Models\Anden;
use App\Models\Dispositivo;
use App\Models\EventoCarga;
use App\Models\Folio;
use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use DateTimeInterface;
use Illuminate\Support\Collection;

/** Historia del folio en Cargas, incluso cuando salió sin un movimiento de cámara. */
class ServicioTrazabilidadCargasFolio
{
    /** @return Collection<int, array<string, mixed>> */
    public function eventos(Folio $folio): Collection
    {
        $eventos = EventoCarga::query()
            ->where('folio_id', $folio->id)
            ->whereIn('tipo', [
                TipoEventoCarga::FolioAsignado,
                TipoEventoCarga::FolioDesasignado,
                TipoEventoCarga::FolioReemplazado,
                TipoEventoCarga::FolioEnviadoAnden,
                TipoEventoCarga::FolioCargado,
                TipoEventoCarga::FolioDescargado,
                TipoEventoCarga::FolioDespachado,
            ])
            ->with(['usuario:id,name', 'carga'])
            ->orderBy('created_at')->orderBy('id')->get();

        // Solo se consulta el cierre de las cargas que efectivamente despacharon este folio.
        // Una asignación histórica, luego retirada, no prueba que el folio haya salido en ella.
        $cierres = EventoCarga::query()
            ->whereIn('carga_id', $eventos->where('tipo', TipoEventoCarga::FolioDespachado)->pluck('carga_id')->unique())
            ->where('tipo', TipoEventoCarga::CierreDespacho)
            ->orderBy('created_at')->orderBy('id')->get()->keyBy('carga_id');
        $andenes = Anden::query()->whereIn('id', $eventos->pluck('datos.anden_id')->merge($cierres->pluck('datos.anden_id'))->filter()->unique())
            ->get(['id', 'codigo', 'nombre'])->keyBy('id');
        $dispositivos = Dispositivo::query()->whereIn('id', $eventos->pluck('datos.dispositivo_id')->filter()->unique())
            ->get(['id', 'codigo', 'nombre'])->keyBy('id');

        return $eventos->map(function (EventoCarga $evento) use ($cierres, $andenes, $dispositivos): array {
            $datos = $evento->datos ?? [];
            $meta = ['Carga' => $evento->carga?->codigo, 'Responsable' => $evento->usuario?->name];
            $fecha = $datos['salida_ocurrida_at'] ?? $evento->created_at;
            $registrada = $evento->created_at;
            $descripcion = $evento->carga?->codigo ?? 'Carga';
            if ($anden = $andenes->get($datos['anden_id'] ?? '')) {
                $meta['Andén'] = $anden->codigo.' · '.$anden->nombre;
            }
            if ($dispositivo = $dispositivos->get($datos['dispositivo_id'] ?? '')) {
                $meta['Dispositivo'] = $dispositivo->nombre ?: $dispositivo->codigo;
            }
            if (($datos['origen_logico'] ?? null) === 'tunel_prefrio' || $evento->carga?->modalidad_salida === ModalidadSalidaCarga::DirectaPrefrio) {
                $meta['Origen'] = 'Túnel de Prefrío';
            }
            if (in_array($evento->tipo, [TipoEventoCarga::FolioDesasignado, TipoEventoCarga::FolioReemplazado, TipoEventoCarga::FolioDescargado], true)) {
                $meta['Motivo'] = $datos['motivo'] ?? null;
            }
            if ($evento->tipo === TipoEventoCarga::FolioCargado) {
                $fecha = $datos['leido_at'] ?? $fecha;
            }
            if ($evento->tipo === TipoEventoCarga::FolioDespachado) {
                $cierre = $cierres->get($evento->carga_id);
                $datosCierre = $cierre?->datos ?? [];
                $carga = $evento->carga;
                if ($anden = $andenes->get($datosCierre['anden_id'] ?? '')) {
                    $meta['Andén'] = $anden->codigo.' · '.$anden->nombre;
                }
                $fecha = $datos['salida_fisica_at'] ?? $datosCierre['salida_fisica_at'] ?? $carga?->cerrada_at ?? $fecha;
                $registrada = $datosCierre['registrada_at'] ?? $cierre?->created_at ?? $carga?->cierre_registrado_at ?? $registrada;
                $documentos = array_replace($carga?->datos_embarque_cierre ?? [], array_filter(
                    $datosCierre['datos_embarque'] ?? [], fn ($valor): bool => $valor !== null && $valor !== '',
                ));
                $administrativo = $datosCierre['administrativo'] ?? $datos['administrativo'] ?? $carga?->cierre_administrativo ?? false;
                $descripcion = $administrativo ? 'Salida registrada por regularización administrativa.' : 'Salida de camión confirmada.';
                $meta = [
                    ...$meta,
                    'Patente' => $datosCierre['patente'] ?? $carga?->patente,
                    'Conductor' => $datosCierre['conductor'] ?? $carga?->conductor,
                    'Tipo de cierre' => $administrativo ? 'Regularización administrativa' : null,
                    'Motivo' => $administrativo ? ($datosCierre['motivo'] ?? $carga?->motivo_cierre_administrativo) : null,
                ];
                foreach ([
                    'numero_guia' => 'Guía', 'orden_embarque' => 'Orden de embarque',
                    'booking' => 'Booking', 'contenedor' => 'Contenedor', 'destino' => 'Destino',
                    'puerto_embarque' => 'Puerto de embarque', 'sps' => 'SPS', 'dus' => 'DUS', 'sello_sag' => 'Sello SAG',
                ] as $campo => $etiqueta) {
                    $meta[$etiqueta] = $documentos[$campo] ?? null;
                }
            }

            return [
                'tipo' => $evento->tipo === TipoEventoCarga::FolioDespachado ? 'despacho' : 'carga',
                'accion' => $evento->tipo->value,
                'fecha' => $this->fecha($fecha, $evento->created_at),
                'registrado_at' => $this->fecha($registrada, $evento->created_at),
                'titulo' => match ($evento->tipo) {
                    TipoEventoCarga::FolioAsignado => 'Asignación a carga',
                    TipoEventoCarga::FolioDesasignado => 'Retirado de la carga',
                    TipoEventoCarga::FolioReemplazado => 'Reemplazado en la carga',
                    TipoEventoCarga::FolioEnviadoAnden => 'Envío al andén',
                    TipoEventoCarga::FolioCargado => 'Cargado en camión',
                    TipoEventoCarga::FolioDescargado => 'Carguío deshecho',
                    TipoEventoCarga::FolioDespachado => 'Despacho confirmado',
                    default => 'Evento de carga',
                },
                'descripcion' => $descripcion,
                'meta' => array_filter($meta, fn ($valor): bool => $valor !== null && $valor !== ''),
            ];
        });
    }

    private function fecha(mixed $valor, ?DateTimeInterface $respaldo): ?string
    {
        if ($valor === null || $valor === '') {
            return $respaldo ? CarbonImmutable::instance($respaldo)->utc()->toIso8601String() : null;
        }
        try {
            return CarbonImmutable::parse($valor)->utc()->toIso8601String();
        } catch (InvalidFormatException) {
            return $respaldo ? CarbonImmutable::instance($respaldo)->utc()->toIso8601String() : null;
        }
    }
}

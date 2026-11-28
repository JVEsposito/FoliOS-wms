<?php

namespace App\Services\Cargas;

use App\Models\Carga;
use App\Models\CargaFolio;
use App\Models\Embarque;
use App\Models\InstructivoEmbarque;
use App\Models\Pais;
use App\Models\Puerto;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class ServicioInstructivosCarga
{
    /** Se llama con la carga bloqueada: carga → embarque → instructivos. */
    public function instructivos(Carga $carga): Collection
    {
        $embarque = Embarque::query()->where('carga_id', $carga->id)->lockForUpdate()->first();

        return $embarque ? $embarque->instructivos()->orderBy('id')->lockForUpdate()->get() : collect();
    }

    /** Conserva la asignación implícita de órdenes antiguas con un solo instructivo. */
    public function conPallets(Collection $instructivos, Collection $asignaciones): Collection
    {
        $ids = $asignaciones->pluck('instructivo_embarque_id')->map(
            fn (?string $id): ?string => $id ?? ($instructivos->count() === 1 ? $instructivos->first()->id : null),
        );

        return $instructivos->whereIn('id', $ids)->values();
    }

    public function destinosPendientes(Collection $instructivos): Collection
    {
        return $instructivos->filter(fn (InstructivoEmbarque $i): bool => ! $i->pais_destino_id || ! $i->puerto_destino_id);
    }

    /** @param list<array{instructivo_id: string, pais_destino_id: string, puerto_destino_id: string}> $destinos */
    public function completarDestinos(Carga $carga, Collection $asignaciones, array $destinos): void
    {
        $instructivos = $this->conPallets($this->instructivos($carga), $asignaciones)->keyBy('id');
        $paisesVigentes = $this->paisesDestino($instructivos);
        $paises = Pais::whereIn('id', array_column($destinos, 'pais_destino_id'))->get()->keyBy('id');
        $puertos = Puerto::whereIn('id', array_column($destinos, 'puerto_destino_id'))->get()->keyBy('id');

        foreach ($destinos as $destino) {
            $instructivo = $instructivos->get($destino['instructivo_id']);
            if (! $instructivo) {
                throw new DomainException('El instructivo seleccionado no tiene pallets en esta carga.');
            }

            $pais = $paises->get($destino['pais_destino_id']);
            $puerto = $puertos->get($destino['puerto_destino_id']);
            $paisVigente = $paisesVigentes->get($instructivo->id)?->id;
            if (($paisVigente && $paisVigente !== $pais?->id)
                || ($instructivo->puerto_destino_id && $instructivo->puerto_destino_id !== $puerto?->id)) {
                throw new DomainException('El cierre solo permite completar datos faltantes del destino del instructivo.');
            }
            if (! $pais || (! $paisVigente && ! $pais->activo)
                || ! $puerto || (! $instructivo->puerto_destino_id && ! $puerto->activo)
                || $puerto->pais_id !== $pais->id) {
                throw new DomainException('Selecciona un país y un punto de destino válido para ese país.');
            }

            $instructivo->fill([
                'pais_destino_id' => $pais->id,
                'puerto_destino_id' => $puerto->id,
            ]);
            if ($instructivo->isDirty('pais_destino_id')) {
                $instructivo->destino_pais = $pais->nombre_es;
            }
            if ($instructivo->isDirty('puerto_destino_id')) {
                $instructivo->destino_ciudad = $puerto->nombre;
            }
            if ($instructivo->isDirty()) {
                $instructivo->save();
            }
        }
    }

    /** @param  Collection<string, InstructivoEmbarque>  $instructivos */
    public function paisesDestino(Collection $instructivos): Collection
    {
        $hayDestinoHistorico = $instructivos->contains(fn (InstructivoEmbarque $i): bool => ! $i->pais_destino_id && filled($i->destino_pais));
        $paises = Pais::query()
            ->unless($hayDestinoHistorico, fn ($q) => $q->whereIn('id', $instructivos->pluck('pais_destino_id')->filter()))
            ->get(['id', 'iso_alpha2', 'iso_alpha3', 'nombre_es'])->keyBy('id');
        $normalizar = fn (?string $texto): string => Str::upper(Str::squish(Str::ascii($texto ?? '')));

        return $instructivos->map(function (InstructivoEmbarque $instructivo) use ($paises, $normalizar): ?Pais {
            if ($instructivo->pais_destino_id) {
                return $paises->get($instructivo->pais_destino_id);
            }
            $texto = $normalizar($instructivo->destino_pais);
            if ($texto === '') {
                return null;
            }
            $coincidentes = $paises->filter(fn (Pais $pais): bool => in_array($texto, [
                $normalizar($pais->iso_alpha2), $normalizar($pais->iso_alpha3), $normalizar($pais->nombre_es),
            ], true));

            return $coincidentes->count() === 1 ? $coincidentes->first() : null;
        });
    }

    /** @param list<string> $excluirAsignaciones */
    public function paraAsignacion(Carga $carga, ?string $id, int $cantidad, array $excluirAsignaciones = []): ?InstructivoEmbarque
    {
        $instructivos = $this->instructivos($carga);
        if ($instructivos->isEmpty() && $id === null) {
            return null;
        }
        if ($id === null && $instructivos->count() === 1) {
            $id = $instructivos->first()->id;
        }
        $instructivo = $instructivos->firstWhere('id', $id);
        if (! $instructivo) {
            throw new DomainException($id === null
                ? 'Selecciona el instructivo al que pertenecen estos pallets.'
                : 'El instructivo seleccionado no pertenece al embarque de esta orden de preparación.');
        }
        $actuales = CargaFolio::query()->where('carga_id', $carga->id)
            ->where('instructivo_embarque_id', $id)->whereHas('reservaActiva')
            ->whereNotIn('id', $excluirAsignaciones)->count();
        if ($instructivo->cantidad_pallets !== null && $actuales + $cantidad > $instructivo->cantidad_pallets) {
            throw new DomainException(sprintf('El instructivo %s programa %d pallets y ya tiene %d asignados. Revisa su cantidad en el calendario antes de agregar más.',
                $instructivo->numero_externo ?: 'N° '.$instructivo->orden, $instructivo->cantidad_pallets, $actuales));
        }

        return $instructivo;
    }
}

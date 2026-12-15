<?php

namespace App\Services\EtiquetasCaja;

use App\Models\EnvaseValidacion;
use App\Models\Folio;
use App\Models\LoteMateriaPrima;
use App\Models\LoteVersionOrdenMp;
use App\Models\PlantillaEtiquetaCaja;
use App\Services\Validacion\ServicioEtiquetasPt;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * Precarga una etiqueta de caja por cada línea de la composición del folio. Es solo una propuesta:
 * el usuario puede corregir cualquier campo antes de imprimir, sin tocar el folio.
 */
class ServicioCamposEtiquetaCaja
{
    /** @var array<string, string> */
    private array $ggnPorLote = [];

    /** @var array<string, array{comuna: string, provincia: string}> */
    private array $ubicacionPorCsg = [];

    public function __construct(private readonly ServicioEtiquetasPt $etiquetasPt) {}

    /** @return array{folio: array, version: string, plantilla: array, campos: array, lineas: array} */
    public function borrador(Folio $folio, PlantillaEtiquetaCaja $plantilla): array
    {
        $etiqueta = $this->etiquetasPt->etiqueta($folio);
        $valores = CamposEtiquetaCaja::completar($plantilla->valores ?? []);
        $lineas = [];
        foreach (array_values($etiqueta['composicion']) as $indice => $linea) {
            $lineas[] = [
                'indice' => $indice,
                'cantidad' => (int) ($linea['cantidad_cajas'] ?? 0),
                'campos' => $this->combinar($this->desdeFolio($folio, $linea), $valores),
            ];
        }

        return [
            'folio' => [
                'id' => $folio->id, 'numero_folio' => (string) $folio->numero_folio,
                'cantidad_cajas' => (int) ($etiqueta['cantidad_cajas'] ?? 0), 'cliente' => $etiqueta['cliente'] ?? '',
            ],
            'version' => $this->etiquetasPt->version($folio),
            'plantilla' => ['id' => $plantilla->id, 'codigo' => $plantilla->codigo, 'nombre' => $plantilla->nombre, 'diseno' => $plantilla->diseno],
            'campos' => array_map(fn (string $clave): array => [
                'clave' => $clave, 'etiqueta' => CamposEtiquetaCaja::ETIQUETAS[$clave],
                'de_plantilla' => in_array($clave, CamposEtiquetaCaja::CAMPOS_PLANTILLA, true),
            ], CamposEtiquetaCaja::CAMPOS),
            'lineas' => $lineas,
        ];
    }

    /** @return array<string, string> */
    private function desdeFolio(Folio $folio, array $linea): array
    {
        $envase = $this->envase($folio, $linea);
        $lote = trim((string) ($linea['lote_materia_prima'] ?? ''));
        $csg = trim((string) ($linea['csg'] ?? ''));
        $ubicacion = $this->ubicacion($csg);
        $kilos = $linea['kilos_netos_por_caja'] ?? $envase?->kilos_netos_por_caja;

        return [
            'especie' => (string) ($linea['especie'] ?? ''),
            'variedad' => (string) ($linea['variedad'] ?? ''),
            'categoria' => (string) ($linea['categoria'] ?? ''),
            'calibre' => (string) ($linea['calibre'] ?? ''),
            'lote' => $lote,
            'fecha_embalaje' => $this->fecha($linea['fecha_embalaje'] ?? null),
            'prc' => (string) ($linea['proceso_packing'] ?? ''),
            'marca' => (string) ($linea['marca'] ?? $folio->marca ?? ''),
            'predio' => (string) ($linea['predio'] ?? ''),
            'csg' => $csg,
            'comuna_productor' => $ubicacion['comuna'],
            'provincia_productor' => $ubicacion['provincia'],
            'region_productor' => ProvinciasChile::region($ubicacion['provincia']),
            'ggn' => $this->ggn($folio, $lote),
            'embalaje' => (string) ($envase?->codigo_externo ?: ($linea['envase_codigo'] ?? '')),
            'peso_neto' => $kilos === null || $kilos === '' ? '' : rtrim(rtrim(number_format((float) $kilos, 3, '.', ''), '0'), '.').' KG',
            'codigo' => (string) $folio->numero_folio,
        ];
    }

    /** En los campos fijos manda la plantilla; en los demás, el folio, y la plantilla solo completa vacíos. */
    private function combinar(array $folio, array $plantilla): array
    {
        $campos = [];
        foreach (CamposEtiquetaCaja::CAMPOS as $clave) {
            $propio = trim((string) ($folio[$clave] ?? ''));
            $fijo = $plantilla[$clave] ?? '';
            $valor = in_array($clave, CamposEtiquetaCaja::CAMPOS_PLANTILLA, true)
                ? ($fijo !== '' ? $fijo : $propio)
                : ($propio !== '' ? $propio : $fijo);
            $campos[$clave] = in_array($clave, ['fecha_embalaje', 'hora'], true) ? $valor : mb_strtoupper($valor);
        }
        if ($campos['region_planta'] === '') {
            $campos['region_planta'] = ProvinciasChile::region($campos['provincia_planta']);
        }

        return $campos;
    }

    private function envase(Folio $folio, array $linea): ?EnvaseValidacion
    {
        if ($linea['envase_validacion_id'] ?? null) {
            return EnvaseValidacion::query()->find($linea['envase_validacion_id']);
        }
        $nombre = trim((string) ($linea['envase'] ?? ''));
        if ($nombre === '') {
            return null;
        }
        $candidatos = EnvaseValidacion::query()->where('nombre', $nombre)
            ->whereHas('especie', fn ($q) => $q->where('temporada_id', $folio->temporada_id)->where('nombre', $linea['especie'] ?? ''))
            ->get();

        return $candidatos->count() === 1 ? $candidatos->first() : null;
    }

    private function ggn(Folio $folio, string $lote): string
    {
        if ($lote === '') {
            return '';
        }

        return $this->ggnPorLote[$folio->temporada_id.'|'.$lote] ??= trim((string) LoteMateriaPrima::query()
            ->where('temporada_id', $folio->temporada_id)->where('numero_lote', $lote)->value('ggn'));
    }

    /** @return array{comuna: string, provincia: string} última ubicación del CSG en órdenes de proceso MP */
    private function ubicacion(string $csg): array
    {
        if ($csg === '') {
            return ['comuna' => '', 'provincia' => ''];
        }

        return $this->ubicacionPorCsg[$csg] ??= (function () use ($csg): array {
            $fila = LoteVersionOrdenMp::query()->where('csg_snapshot', $csg)
                ->where(fn ($q) => $q->whereNotNull('comuna')->orWhereNotNull('provincia'))
                ->orderByDesc('created_at')->first(['comuna', 'provincia']);

            return ['comuna' => trim((string) $fila?->comuna), 'provincia' => trim((string) $fila?->provincia)];
        })();
    }

    private function fecha(mixed $valor): string
    {
        if (! $valor) {
            return '';
        }
        try {
            return CarbonImmutable::parse((string) $valor)->format('d/m/y');
        } catch (Throwable) {
            return (string) $valor;
        }
    }
}

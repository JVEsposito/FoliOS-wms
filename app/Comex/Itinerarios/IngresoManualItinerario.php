<?php

namespace App\Comex\Itinerarios;

use App\Models\User;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Str;

/**
 * Una salida que alguien confirmó por correo o por teléfono, escrita campo por campo. Pasa por
 * la misma revisión que un PDF: si tiene errores se rechaza con la lista para corregirlos en el
 * mismo formulario; si no, se publica como «A mano · <nave>» y reemplaza el ingreso anterior
 * de esa nave.
 */
class IngresoManualItinerario
{
    public function __construct(
        private readonly NormalizadorItinerario $normalizador,
        private readonly FuentesItinerario $fuentes,
        private readonly CatalogoPuertos $puertos,
    ) {}

    /**
     * @param  array<string, mixed>  $datos  validados por el controlador
     * @return array{fuente: mixed, publicada: bool, avisos: list<string>}
     */
    public function registrar(array $datos, User $usuario): array
    {
        $nave = mb_strtoupper(Str::squish($datos['nave']));
        $hoy = CarbonImmutable::now('America/Santiago');
        $arribos = collect($datos['destinos'] ?? [])->map(function (array $d): array {
            $reconocido = $this->puertos->reconocer($d['puerto'], preg_match('/^[A-Z]{2}[A-Z0-9]{3}$/', strtoupper(trim($d['puerto']))) ? strtoupper(trim($d['puerto'])) : null);

            return ['puerto' => $reconocido['nombre'] ?? trim($d['puerto']), 'unlocode' => $reconocido['codigo'] ?? null, 'llegada' => $d['llegada'] ?? null];
        })->values()->all();
        $entrada = [
            'emisor' => Str::limit('A mano · '.$nave, 80, ''),
            'tipo' => 'itinerario',
            'titulo' => Str::limit(sprintf('%s informado por %s', $nave, Str::squish($datos['informado_por'])), 160, ''),
            'version_documento' => $hoy->format('Y-m-d H:i'),
            'publicado_el' => $hoy->toDateString(),
            'salidas' => [[
                'servicio' => $datos['servicio'] ?? null,
                'navieras' => array_values(array_filter([$datos['naviera'] ?? null])),
                'nave' => $nave,
                'viaje' => $datos['viaje'] ?? null,
                'puerto_salida' => $datos['puerto_salida'],
                'zarpe' => $datos['zarpe'],
                'estado' => 'programada',
                'arribos' => $arribos,
                'ventanas' => ($datos['stacking_hasta'] ?? null) === null ? [] : [[
                    'tipo' => 'stacking', 'desde' => $datos['stacking_desde'] ?? $datos['stacking_hasta'], 'hasta' => $datos['stacking_hasta'], 'nota' => null,
                ]],
                'cortes' => ($datos['corte_documental'] ?? null) === null ? [] : [['alcance' => 'Documental', 'at' => $datos['corte_documental']]],
                'notas' => array_values(array_filter(['Informado por '.Str::squish($datos['informado_por']), $datos['nota'] ?? null])),
            ]],
            'reglas' => [],
        ];

        $revision = $this->normalizador->normalizar($entrada);
        $errores = collect($revision['problemas'])->where('nivel', 'error')->pluck('mensaje')->values();
        if ($errores->isNotEmpty()) {
            throw new DomainException('Corrige antes de guardar: '.$errores->join(' '));
        }
        $respaldo = (string) json_encode(['ingreso' => 'manual', 'por' => $usuario->name, 'datos' => $datos, 'registrado_at' => now()->toIso8601String()],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $registro = $this->fuentes->registrarEstructurada($entrada, $respaldo, sprintf('a-mano-%s-%s.json', Str::slug($nave), $hoy->format('Ymd-His')),
            $usuario, 'sin_pdf', mb_substr((string) $usuario->name, 0, 160), 'manual');

        return [
            'fuente' => $this->fuentes->presentar($registro['fuente']),
            'publicada' => $registro['publicada'],
            'avisos' => collect($revision['problemas'])->where('nivel', 'aviso')->pluck('mensaje')->values()->all(),
        ];
    }
}

<?php

namespace App\Services\Romana;

use App\Enums\EstadoRecepcionRomana;
use App\Enums\TipoEnvaseRomana;
use App\Enums\TipoRecepcionRomana;
use App\Models\RecepcionRomana;
use App\Services\Documentos\DocumentoPdfPlanta;
use App\Services\Documentos\ServicioFormatosRegistro;
use App\Services\Envases\CompradorEnvases;
use App\Services\Jornadas\CalendarioOperativo;
use Carbon\CarbonImmutable;

class GeneradorAvisoReciboPdf
{
    private const CAMPOS = [
        'N° recepción', 'Ingreso', 'Salida / destare', 'Cliente', 'Código cliente',
        'Tipo recepción', 'Servicio / concepto', 'Guía de despacho', 'Envases recibidos',
        'Patente camión', 'Patente carro', 'Conductor', 'RUT conductor',
        'Peso bruto', 'Tara camión / envases', 'PESO NETO',
    ];

    public function __construct(private readonly ServicioFormatosRegistro $formatos) {}

    public function generar(RecepcionRomana $recepcion): string
    {
        $recepcion->loadMissing('detallesEnvases', 'cerradoPor', 'guiasRecepcion');
        $cerrada = $recepcion->estado === EstadoRecepcionRomana::Cerrado;
        $zona = (string) config('app.operational_timezone');
        $valores = [
            $recepcion->numero_recepcion.($recepcion->estado === EstadoRecepcionRomana::Anulada ? ' · ANULADA' : ''),
            // Hora de planta: la base guarda UTC (REC-2611-0022 salía 17:26 en vez de 14:26).
            $recepcion->ingreso_at?->setTimezone($zona)->format('d-m-Y H:i'),
            $cerrada ? $recepcion->salida_at?->setTimezone($zona)->format('d-m-Y H:i') : null,
            $recepcion->cliente_nombre_snapshot,
            $recepcion->cliente_codigo_snapshot,
            match ($recepcion->tipo_recepcion) {
                TipoRecepcionRomana::FrutaPesajeEnvases => 'Fruta con pesaje acumulativo de envases',
                TipoRecepcionRomana::SoloEnvases => 'Solo envases',
                default => 'Fruta con envases',
            },
            $recepcion->datosDevolucion() !== null
                ? ($recepcion->esDevolucionComprador()
                    ? 'Devolución de comprador · '.$recepcion->devolucion_comprador_nombre.' · RUT '.CompradorEnvases::formatear($recepcion->devolucion_comprador_rut)
                    : 'Devolución CSG '.($recepcion->datosDevolucion()['productor']['codigo'] ?? ''))
                : ucfirst($recepcion->concepto_envases?->value ?? $recepcion->tipo_servicio?->value ?? ''),
            $recepcion->guiasRecepcion->count() > 1
                ? $recepcion->guiasRecepcion->map(fn ($guia) => $guia->numero_guia_despacho.': '.collect($guia->envases)->map(fn ($e) => $e['cantidad'].' '.TipoEnvaseRomana::from($e['tipo_envase'])->etiqueta())->implode(' · '))->implode(' / ')
                : $recepcion->numero_guia_despacho,
            $this->envasesRecibidos($recepcion),
            $recepcion->patente_camion,
            $recepcion->patente_carro,
            $recepcion->nombre_conductor,
            $recepcion->rut_conductor,
            $this->peso($recepcion->peso_bruto),
            $cerrada && $recepcion->peso_tara !== null ? $this->tara($recepcion) : '',
            $cerrada ? $this->peso($recepcion->peso_neto) : '',
        ];

        $jornada = app(CalendarioOperativo::class)->datos($recepcion->ingreso_at);
        $observacionJornada = $jornada['turno_operativo']
            ? 'Jornada de ingreso '.CarbonImmutable::parse($jornada['fecha_jornada'])->format('d-m-Y').' · Turno '.$jornada['turno_operativo']
            : null;

        return $this->renderizar(
            $this->formatos->paraRomana($recepcion), $valores,
            [collect([$observacionJornada, $recepcion->observacion])->filter()->implode("\n") ?: null, collect([
                // Lo que Validación MP contó distinto de la guía: el chofer lo firma con el destare.
                app(ObservacionConteoRecepcion::class)->resumen($recepcion),
                $recepcion->observacion_cierre,
                // Lo corregido después solo en la cuenta de envases, con su motivo.
                app(ServicioAjusteCuentaEnvasesRecepcion::class)->resumen($recepcion),
            ])->filter(fn ($texto): bool => filled($texto))->implode("\n") ?: null],
            [$cerrada ? $recepcion->cerradoPor?->name : null, $recepcion->nombre_conductor, null],
        );
    }

    /**
     * Lo recibido es lo que contó Validación MP: con eso se mueve la cuenta corriente y se
     * calcula la tara. Si la guía declaraba otra cosa, queda al lado para que el chofer lo vea.
     * La salida de envases pertenece a otro documento: RPR-01 declara el ingreso.
     */
    private function envasesRecibidos(RecepcionRomana $recepcion): string
    {
        $detalles = $recepcion->detallesEnvases->sortBy(fn ($detalle): int => $detalle->tipo_envase->orden())->values();
        $lista = fn (string $campo): string => $detalles
            ->map(fn ($detalle): string => $detalle->{$campo}.' '.$detalle->tipo_envase->etiqueta())->implode(' · ');
        if ($detalles->isEmpty()) {
            return '';
        }
        if ($detalles->contains(fn ($detalle): bool => $detalle->cantidad_validada === null)) {
            return $lista('cantidad_declarada').' (según guía; falta Validación MP)';
        }

        return $detalles->contains(fn ($detalle): bool => $detalle->cantidad_validada !== $detalle->cantidad_declarada)
            ? $lista('cantidad_validada').' (guía: '.$lista('cantidad_declarada').')'
            : $lista('cantidad_validada');
    }

    /** Tara efectiva con su desglose cuando los envases pesan: bruto - tara = neto. */
    private function tara(RecepcionRomana $recepcion): string
    {
        $camion = (float) $recepcion->peso_tara;
        $envases = (float) ($recepcion->peso_tara_envases ?? 0);
        $total = $this->peso($camion + $envases);
        if (abs($envases) < 0.0005) {
            return $total;
        }

        return sprintf('%s (camión %s %s envases %s)', $total, number_format($camion, 3, ',', '.'),
            $envases > 0 ? '+' : '-', number_format(abs($envases), 3, ',', '.'));
    }

    public function generarEnBlanco(): string
    {
        return $this->renderizar($this->formatos->vigente('RPR-01'), array_fill(0, 16, ''), ['', ''], ['', '', '']);
    }

    /** @param array<string, string> $formato
     * @param  array<int, string|null>  $valores
     * @param  array<int, string|null>  $observaciones
     * @param  array<int, string|null>  $firmantes
     */
    private function renderizar(array $formato, array $valores, array $observaciones, array $firmantes): string
    {
        [$contenido, $y] = $this->encabezado($formato);
        $paginas = [];
        $contenido .= $this->texto(42, $y - 25, 10, 'Antecedentes contractuales de ingreso', true);
        $y -= 42;
        foreach (self::CAMPOS as $indice => $etiqueta) {
            $lineas = $this->envolver((string) $valores[$indice], 322, 9);
            $alto = max($indice >= 13 ? 28 : 23, count($lineas) * 12 + 10);
            $this->continuarSiNecesario($formato, $paginas, $contenido, $y, $alto);
            if ($indice === 15) {
                $contenido .= '0.94 g 42 '.($y - $alto).' 511 '.$alto." re f\n";
            }
            $contenido .= '0.3 G 0.5 w 42 '.($y - $alto).' 511 '.$alto." re S\n";
            $contenido .= '216 '.($y - $alto).' m 216 '.$y." l S\n";
            $contenido .= $this->texto(48, $y - 16, 9, $etiqueta, $indice >= 13);
            foreach ($lineas as $fila => $linea) {
                $contenido .= $this->texto(224, $y - 16 - $fila * 12, 9, $linea, $indice === 15);
            }
            $y -= $alto;
        }
        $y -= 16;
        foreach (['Observación de ingreso', 'Observación de cierre'] as $indice => $etiqueta) {
            $lineas = $this->envolver((string) $observaciones[$indice], 499, 9);
            $alto = max(43, count($lineas) * 12 + 24);
            $this->continuarSiNecesario($formato, $paginas, $contenido, $y, $alto);
            $contenido .= $this->texto(42, $y - 10, 9, $etiqueta, true);
            $contenido .= '0.3 G 42 '.($y - $alto).' 511 '.($alto - 18)." re S\n";
            foreach ($lineas as $fila => $linea) {
                $contenido .= $this->texto(48, $y - 30 - $fila * 12, 9, $linea);
            }
            $y -= $alto + 12;
        }
        $nombres = array_map(fn ($nombre): array => $this->envolver((string) $nombre, 150, 8), $firmantes);
        $altoFirmas = max(90, 69 + (max(array_map('count', $nombres)) - 1) * 10);
        $this->continuarSiNecesario($formato, $paginas, $contenido, $y, $altoFirmas);
        $y -= 32;
        foreach (['Operador de romana', 'Transportista', 'Jefe Frigorífico'] as $indice => $etiqueta) {
            $x = 42 + $indice * 176;
            $contenido .= "0.3 G {$x} {$y} m ".($x + 159)." {$y} l S\n";
            $contenido .= $this->texto($x + 4, $y - 15, 9, $etiqueta);
            foreach ($nombres[$indice] as $fila => $linea) {
                $contenido .= $this->texto($x + 4, $y - 29 - $fila * 10, 8, $linea);
            }
        }
        $paginas[] = $contenido;

        return $this->documento($paginas);
    }

    /** @param array<string, string> $formato
     * @return array{string, float}
     */
    private function encabezado(array $formato): array
    {
        $localidad = $this->envolver('LOCALIDAD: '.mb_strtoupper($formato['localidad']), 140, 5.5);
        $alto = max(90, 63 + count($localidad) * 7);
        $y = 807 - $alto;
        $contenido = "0.2 G 0.75 w 42 {$y} 511 {$alto} re S\n";
        $contenido .= "192 {$y} m 192 807 l S 416 {$y} m 416 807 l S\n";
        $contenido .= "q 82 0 0 54.26 76 750 cm /Logo Do Q\n";
        foreach ($localidad as $fila => $linea) {
            $contenido .= $this->texto(47, $y + 6 + (count($localidad) - 1 - $fila) * 7, 5.5, $linea);
        }
        $centro = $y + $alto / 2;
        $contenido .= $this->texto(216, $centro + 6, 12, 'REGISTRO DE PESAJE');
        $contenido .= $this->texto(274, $centro - 15, 12, 'ROMANA');
        $fecha = CarbonImmutable::parse($formato['fecha_vigencia'])->format('d-m-Y');
        foreach ([['CODIGO', $formato['codigo']], ['VERSION', $formato['version']], ['FECHA', $fecha]] as $fila => [$etiqueta, $valor]) {
            $tope = 807 - $fila * $alto / 3;
            $base = $tope - $alto / 3;
            $contenido .= "477 {$base} m 477 {$tope} l S\n";
            if ($fila < 2) {
                $contenido .= "416 {$base} m 553 {$base} l S\n";
            }
            $contenido .= $this->texto(422, $base + $alto / 6 - 3, 7, $etiqueta);
            foreach ($this->envolver($valor, 65, 7) as $linea => $texto) {
                $contenido .= $this->texto(483, $base + $alto / 6 - 3 - $linea * 8, 7, $texto);
            }
        }

        return [$contenido, (float) $y];
    }

    /** @param array<string, string> $formato
     * @param  array<int, string>  $paginas
     */
    private function continuarSiNecesario(array $formato, array &$paginas, string &$contenido, float &$y, float $alto): void
    {
        if ($y - $alto < 42) {
            $paginas[] = $contenido;
            [$contenido, $y] = $this->encabezado($formato);
            $y -= 24;
        }
    }

    /** @return array<int, string> */
    private function envolver(string $texto, float $ancho, float $tamano): array
    {
        $lineas = [];
        foreach (preg_split('/\R/u', $texto) ?: [''] as $parrafo) {
            $linea = '';
            foreach (preg_split('/\s+/u', trim($parrafo)) ?: [''] as $palabra) {
                if ($linea !== '' && $this->anchoTexto($linea.' '.$palabra, $tamano) > $ancho) {
                    $lineas[] = $linea;
                    $linea = '';
                }
                // Divide también un folio o una observación sin espacios.
                foreach (preg_split('//u', $palabra, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $caracter) {
                    if ($this->anchoTexto($linea.$caracter, $tamano) > $ancho) {
                        $lineas[] = $linea;
                        $linea = '';
                    }
                    $linea .= $caracter;
                }
                $linea .= ' ';
            }
            $lineas[] = trim($linea);
        }

        return $lineas;
    }

    private function anchoTexto(string $texto, float $tamano): float
    {
        $ancho = 0;
        foreach (preg_split('//u', $texto, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $caracter) {
            // Anchos conservadores para no recortar texto en Helvetica.
            $ancho += $tamano * (match (true) {
                str_contains('@%', $caracter) => 1.05,
                str_contains('MWmw', $caracter) => 0.95,
                str_contains(' ilI.,:;', $caracter) => 0.3,
                preg_match('/\p{Lu}/u', $caracter) => 0.78,
                default => 0.62,
            });
        }

        return $ancho;
    }

    private function peso(mixed $valor): string
    {
        return $valor === null ? '' : number_format((float) $valor, 3, ',', '.').' kg';
    }

    private function texto(float $x, float $y, float $tamano, string $texto, bool $negrita = false): string
    {
        $texto = iconv('UTF-8', 'Windows-1252//TRANSLIT', $texto) ?: $texto;
        $texto = str_replace(['\\', '(', ')', "\r", "\n"], ['\\\\', '\\(', '\\)', ' ', ' '], $texto);
        $fuente = $negrita ? 'F2' : 'F1';

        return sprintf("0 g BT /%s %.2F Tf %.2F %.2F Td (%s) Tj ET\n", $fuente, $tamano, $x, $y, $texto);
    }

    /** @param array<int, string> $paginas */
    private function documento(array $paginas): string
    {
        return app(DocumentoPdfPlanta::class)->generar($paginas);
    }
}

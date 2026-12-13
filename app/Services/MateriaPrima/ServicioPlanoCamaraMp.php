<?php

namespace App\Services\MateriaPrima;

use App\Enums\ContenidoCamara;
use App\Enums\EstadoCamara;
use App\Enums\EstadoLoteMateriaPrima;
use App\Enums\EstadoPosicion;
use App\Exceptions\ConflictoOperacion;
use App\Models\AsignacionCamaraLoteMateriaPrima;
use App\Models\Camara;
use App\Models\EventoLoteMateriaPrima;
use App\Models\LoteMateriaPrima;
use App\Models\OcupacionColumnaMp;
use App\Models\Posicion;
use App\Models\User;
use App\Services\Temporadas\GuardiaTemporadaActiva;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Plano de estiba de una cámara MP. Cada columna es una posición de nivel 1 que admite bins hasta la altura máxima de
 * la cámara. Las bandas no tienen pasillos: se cargan desde el fondo (posición 1) hacia el frente (posición más alta,
 * la misma convención de Frío) y un lote solo es visible si tiene bins en la columna ocupada más al frente de su banda.
 *
 * Reglas: no se deja un lote detrás de una columna ocupada; sobre una columna solo se apilan lotes del mismo cliente;
 * tapar lotes de otro cliente exige confirmación. Las entregas, traslados y anulaciones mantienen el plano al día sin
 * depender de él. Orden de bloqueo: lote → cámara (como la asignación y el traslado). Ver docs/MODULO_MATERIA_PRIMA.md.
 */
class ServicioPlanoCamaraMp
{
    private const CON_SALDO = [EstadoLoteMateriaPrima::AsignadoCamara, EstadoLoteMateriaPrima::EntregaParcialProceso];

    public function plano(Camara $camara): array
    {
        if ($camara->contenido !== ContenidoCamara::MateriaPrima) {
            throw ValidationException::withMessages(['camara' => 'El plano de estiba de lotes solo existe en cámaras de materia prima.']);
        }
        $estado = $this->estado($camara);
        $lotes = $this->lotesDeCamara($camara);
        $ubicados = $estado['ocupaciones']->groupBy('lote_materia_prima_id')->map->sum('bins');
        $frentes = $this->frentes($estado);

        return [
            'camara' => ['id' => $camara->id, 'codigo' => $camara->codigo, 'nombre' => $camara->nombre,
                'altura_maxima_bins' => $camara->altura_maxima_bins, 'bandas' => $camara->cantidad_bandas,
                'posiciones_por_banda' => $camara->posiciones_por_banda],
            'configurado' => $estado['configurado'],
            'bandas' => $estado['columnas']->groupBy('banda')->map(fn (Collection $columnas, int $banda) => [
                'numero' => $banda,
                'columnas' => $columnas->sortBy('posicion')->values()->map(fn (array $columna) => [
                    'posicion_id' => $columna['id'], 'posicion' => $columna['posicion'], 'etiqueta' => $columna['etiqueta'],
                    'ocupados' => $columna['ocupados'], 'libres' => max(0, (int) $camara->altura_maxima_bins - $columna['ocupados']),
                    'frente' => ($frentes[$banda] ?? null) === $columna['posicion'],
                    'pila' => $columna['pila']->map(fn (OcupacionColumnaMp $o) => ['lote_id' => $o->lote_materia_prima_id,
                        'numero_lote' => $o->lote->numero_lote, 'cliente' => ['id' => $o->cliente_id, 'nombre' => $o->cliente->nombre],
                        'bins' => $o->bins, 'orden' => $o->orden])->values()->all(),
                ])->all(),
            ])->sortKeys()->values()->all(),
            'lotes' => $lotes->map(function (LoteMateriaPrima $lote) use ($estado, $ubicados): array {
                $saldo = $this->saldo($lote);
                $tapadoPor = $this->tapadoPor($estado, $lote->id);

                return ['id' => $lote->id, 'numero_lote' => $lote->numero_lote, 'version' => $lote->version,
                    'cliente' => ['id' => $lote->cliente_id, 'nombre' => $lote->cliente?->nombre],
                    'saldo' => $saldo, 'ubicados' => (int) ($ubicados[$lote->id] ?? 0),
                    'sin_ubicar' => max(0, $saldo - (int) ($ubicados[$lote->id] ?? 0)),
                    'visible' => $tapadoPor === [] && isset($ubicados[$lote->id]), 'tapado_por' => $tapadoPor];
            })->values()->all(),
        ];
    }

    /** Cámaras MP activas con el estado de su plano, para elegir dónde trabajar. */
    public function camaras(): array
    {
        return Camara::query()->where('contenido', ContenidoCamara::MateriaPrima->value)->where('estado', EstadoCamara::Activa->value)
            ->orderBy('codigo')->get()->map(function (Camara $camara): array {
                $ubicados = OcupacionColumnaMp::query()->where('camara_id', $camara->id)
                    ->selectRaw('lote_materia_prima_id, sum(bins) as bins')->groupBy('lote_materia_prima_id')->pluck('bins', 'lote_materia_prima_id');
                $sinUbicar = $this->lotesDeCamara($camara)->filter(fn (LoteMateriaPrima $lote) => $this->saldo($lote) > (int) ($ubicados[$lote->id] ?? 0));

                return ['id' => $camara->id, 'codigo' => $camara->codigo, 'nombre' => $camara->nombre,
                    'altura_maxima_bins' => $camara->altura_maxima_bins, 'bandas' => $camara->cantidad_bandas,
                    'posiciones_por_banda' => $camara->posiciones_por_banda,
                    'configurado' => (bool) $camara->altura_maxima_bins && $camara->posiciones()->where('nivel', 1)->exists(),
                    'lotes_sin_ubicar' => $sinUbicar->count()];
            })->values()->all();
    }

    /** Columnas propuestas para los bins sin ubicar del lote y los lotes que taparían; `$banda` se usa primero si se elige. */
    public function sugerir(LoteMateriaPrima $lote, ?int $banda = null): array
    {
        [$lote, $camara] = $this->contexto($lote);
        $estado = $this->estado($camara);
        $pendientes = $this->sinUbicar($lote, $estado);
        $altura = (int) $camara->altura_maxima_bins;
        $propuesta = [];
        $restantes = $pendientes;
        $bandas = collect($this->bandasPorPreferencia($estado, $lote, $altura))
            ->sortBy(fn (array $b) => $b['numero'] === $banda ? 0 : 1, SORT_REGULAR, false)->values();
        foreach ($bandas as $opcion) {
            foreach ($opcion['espacios'] as [$columna, $libres]) {
                if ($restantes === 0) {
                    break 2;
                }
                $bins = min($libres, $restantes);
                $propuesta[] = ['posicion_id' => $columna['id'], 'banda' => $columna['banda'], 'posicion' => $columna['posicion'], 'bins' => $bins];
                $restantes -= $bins;
            }
        }
        $tapa = $this->tapa($estado, $lote, $propuesta);

        return ['columnas' => $propuesta, 'completa' => $restantes === 0 && $pendientes > 0, 'sin_ubicar' => $pendientes,
            'tapa' => $tapa, 'exige_confirmacion' => collect($tapa)->contains('mismo_cliente', false)];
    }

    /**
     * Ubica (o reubica completo) un lote en las columnas indicadas. Devuelve el plano de su cámara.
     *
     * @param  array{operacion_id: string, columnas: list<array{posicion_id: string, bins: int}>, confirmar_tapado?: bool}  $datos
     */
    public function ubicar(LoteMateriaPrima $lote, array $datos, User $usuario, bool $reubicar = false): array
    {
        $columnas = collect($datos['columnas'])->map(fn (array $c) => ['posicion_id' => (string) $c['posicion_id'], 'bins' => (int) $c['bins']]);
        $tipo = $reubicar ? 'reubicado_en_plano' : 'ubicado_en_plano';
        $hash = hash('sha256', json_encode([$tipo, $columnas->sortBy('posicion_id')->values()->all()], JSON_THROW_ON_ERROR));

        $camara = DB::transaction(function () use ($lote, $datos, $usuario, $columnas, $tipo, $hash, $reubicar): Camara {
            [$lote, $camara] = $this->contexto($lote, bloquear: true);
            if ($evento = EventoLoteMateriaPrima::query()->where('operacion_id', $datos['operacion_id'])->first()) {
                if ($evento->lote_materia_prima_id !== $lote->id || $evento->tipo !== $tipo || ! hash_equals($evento->datos['payload_hash'] ?? '', $hash)) {
                    throw new ConflictoOperacion('El identificador de operación ya fue utilizado con datos diferentes.');
                }

                return $camara;
            }
            $estado = $this->estado($camara, bloquear: true);
            $anteriores = $estado['ocupaciones']->where('lote_materia_prima_id', $lote->id)->values();
            if ($reubicar) {
                $estado = $this->sinLote($estado, $lote->id);
            }
            $this->validar($estado, $lote, $columnas, (int) $camara->altura_maxima_bins);
            $tapa = $this->tapa($estado, $lote, $columnas->all());
            $ajenos = collect($tapa)->where('mismo_cliente', false);
            if ($ajenos->isNotEmpty() && ! ($datos['confirmar_tapado'] ?? false)) {
                throw new ConflictoOperacion('Esta ubicación tapa '.$ajenos->map(fn ($t) => "{$t['numero_lote']} ({$t['cliente']})")->implode(', ')
                    .'. Confirma para continuar.');
            }
            if ($reubicar) {
                OcupacionColumnaMp::query()->whereKey($anteriores->modelKeys())->delete();
            }
            $ahora = now();
            foreach ($columnas as $columna) {
                $orden = (int) OcupacionColumnaMp::query()->where('posicion_id', $columna['posicion_id'])->max('orden');
                OcupacionColumnaMp::create(['camara_id' => $camara->id, 'posicion_id' => $columna['posicion_id'],
                    'lote_materia_prima_id' => $lote->id, 'cliente_id' => $lote->cliente_id, 'bins' => $columna['bins'], 'orden' => $orden + 1,
                    'operacion_id' => $datos['operacion_id'], 'user_id' => $usuario->id, 'ubicado_at' => $ahora]);
            }
            $this->evento($lote, $usuario, $tipo, $datos['operacion_id'], [
                'payload_hash' => $hash, 'camara_id' => $camara->id, 'camara_codigo' => $camara->codigo,
                'columnas' => $this->detalle($estado, $columnas), 'anteriores' => $reubicar ? $this->detalleOcupaciones($anteriores) : null,
                'tapa' => array_column($tapa, 'numero_lote'), 'usuario_nombre' => $usuario->name,
            ]);

            return $camara;
        }, attempts: 3);

        return $this->plano($camara->refresh());
    }

    /**
     * Saca bins del plano tras una entrega a proceso: desde la columna del lote más cercana al frente, de arriba hacia
     * abajo, hasta los bins que tenga ubicados. Debe llamarse dentro de la transacción que ya bloqueó el lote.
     */
    public function descontar(LoteMateriaPrima $lote, int $bins, User $usuario, string $motivo): void
    {
        $filas = OcupacionColumnaMp::query()->where('lote_materia_prima_id', $lote->id)->with('posicion:id,banda,posicion,etiqueta')
            ->lockForUpdate()->get()
            ->sortBy([fn ($a, $b) => $b->posicion->posicion <=> $a->posicion->posicion, fn ($a, $b) => $b->orden <=> $a->orden])->values();
        $retirados = [];
        foreach ($filas as $fila) {
            if ($bins <= 0) {
                break;
            }
            $sale = min($bins, $fila->bins);
            $bins -= $sale;
            $retirados[] = ['etiqueta' => $fila->posicion->etiqueta, 'bins' => $sale];
            $sale === $fila->bins ? $fila->delete() : $fila->update(['bins' => $fila->bins - $sale]);
        }
        if ($retirados !== []) {
            $this->evento($lote, $usuario, 'retirado_del_plano', null, ['motivo' => $motivo, 'columnas' => $retirados, 'usuario_nombre' => $usuario->name]);
        }
    }

    /** Saca el lote completo del plano (traslado de cámara o anulación). Dentro de la transacción que bloqueó el lote. */
    public function retirar(LoteMateriaPrima $lote, User $usuario, string $motivo): void
    {
        $filas = OcupacionColumnaMp::query()->where('lote_materia_prima_id', $lote->id)->with('posicion:id,etiqueta')->lockForUpdate()->get();
        if ($filas->isEmpty()) {
            return;
        }
        OcupacionColumnaMp::query()->whereKey($filas->modelKeys())->delete();
        $this->evento($lote, $usuario, 'retirado_del_plano', null, ['motivo' => $motivo,
            'columnas' => $this->detalleOcupaciones($filas), 'usuario_nombre' => $usuario->name]);
    }

    /** @return array{0: LoteMateriaPrima, 1: Camara} */
    private function contexto(LoteMateriaPrima $lote, bool $bloquear = false): array
    {
        $consulta = LoteMateriaPrima::query()->with('cliente:id,nombre');
        $lote = ($bloquear ? $consulta->lockForUpdate() : $consulta)->findOrFail($lote->id);
        app(GuardiaTemporadaActiva::class)->asegurar($lote);
        if (! in_array($lote->estado, self::CON_SALDO, true)) {
            throw new ConflictoOperacion('El lote no tiene saldo en cámara para ubicar.');
        }
        $asignacion = AsignacionCamaraLoteMateriaPrima::query()->where('lote_materia_prima_id', $lote->id)->first();
        $consultaCamara = Camara::query()->whereKey($asignacion?->camara_id);
        $camara = ($bloquear ? $consultaCamara->lockForUpdate() : $consultaCamara)->first();
        if (! $camara || $camara->contenido !== ContenidoCamara::MateriaPrima || $camara->estado !== EstadoCamara::Activa) {
            throw new ConflictoOperacion('El lote no está en una cámara activa de materia prima.');
        }
        if (! $camara->altura_maxima_bins) {
            throw new ConflictoOperacion("La cámara {$camara->codigo} no tiene plano: configura sus bandas, posiciones y altura máxima en bins.");
        }

        return [$lote, $camara];
    }

    /**
     * Columnas activas de la cámara con su pila vigente.
     *
     * @return array{configurado: bool, columnas: Collection<string, array>, ocupaciones: Collection<int, OcupacionColumnaMp>}
     */
    private function estado(Camara $camara, bool $bloquear = false): array
    {
        $posiciones = Posicion::query()->where('camara_id', $camara->id)->where('nivel', 1)
            ->where('estado', EstadoPosicion::Activa->value)->orderBy('banda')->orderBy('posicion')->get(['id', 'banda', 'posicion', 'etiqueta']);
        $consulta = OcupacionColumnaMp::query()->where('camara_id', $camara->id)->with(['lote:id,numero_lote', 'cliente:id,nombre'])->orderBy('orden');
        $ocupaciones = ($bloquear ? $consulta->lockForUpdate() : $consulta)->get();
        $configurado = (bool) $camara->altura_maxima_bins && $posiciones->isNotEmpty();

        return ['configurado' => $configurado, 'ocupaciones' => $ocupaciones, 'columnas' => $configurado
            ? $posiciones->mapWithKeys(fn (Posicion $p) => [$p->id => ['id' => $p->id, 'banda' => $p->banda, 'posicion' => $p->posicion,
                'etiqueta' => $p->etiqueta, 'pila' => $ocupaciones->where('posicion_id', $p->id)->values(),
                'ocupados' => (int) $ocupaciones->where('posicion_id', $p->id)->sum('bins')]])
            : collect()];
    }

    private function sinLote(array $estado, string $loteId): array
    {
        $estado['ocupaciones'] = $estado['ocupaciones']->where('lote_materia_prima_id', '!=', $loteId)->values();
        $estado['columnas'] = $estado['columnas']->map(function (array $columna) use ($loteId): array {
            $columna['pila'] = $columna['pila']->where('lote_materia_prima_id', '!=', $loteId)->values();
            $columna['ocupados'] = (int) $columna['pila']->sum('bins');

            return $columna;
        });

        return $estado;
    }

    /** Posición de la columna ocupada más al frente de cada banda. @return array<int, int> */
    private function frentes(array $estado): array
    {
        return $estado['columnas']->where('ocupados', '>', 0)->groupBy('banda')->map(fn (Collection $c) => (int) $c->max('posicion'))->all();
    }

    /** Lotes que están delante del lote en todas las bandas donde tiene bins; vacío si es visible en alguna. @return list<string> */
    private function tapadoPor(array $estado, string $loteId): array
    {
        $propias = $estado['columnas']->filter(fn (array $c) => $c['pila']->contains('lote_materia_prima_id', $loteId));
        if ($propias->isEmpty()) {
            return [];
        }
        $delante = collect();
        foreach ($propias->groupBy('banda') as $banda => $columnas) {
            $hasta = (int) $columnas->max('posicion');
            $frente = $estado['columnas']->where('banda', $banda)->where('posicion', '>', $hasta)->where('ocupados', '>', 0);
            if ($frente->isEmpty()) {
                return [];
            }
            $delante = $delante->merge($frente->flatMap(fn (array $c) => $c['pila']->map(fn ($o) => $o->lote->numero_lote)));
        }

        return $delante->unique()->sort()->values()->all();
    }

    /** Lotes visibles que dejarían de serlo con esta ubicación. */
    private function tapa(array $estado, LoteMateriaPrima $lote, array $columnas): array
    {
        $antes = $estado;
        $despues = $estado;
        foreach ($columnas as $columna) {
            if (! $despues['columnas']->has($columna['posicion_id'])) {
                continue;
            }
            $despues['columnas'] = $despues['columnas']->map(function (array $c) use ($columna, $lote): array {
                if ($c['id'] === $columna['posicion_id']) {
                    $c['ocupados'] += (int) $columna['bins'];
                    $c['pila'] = $c['pila']->concat([new OcupacionColumnaMp(['lote_materia_prima_id' => $lote->id, 'bins' => $columna['bins']])]);
                }

                return $c;
            });
        }
        $visibles = $antes['ocupaciones']->pluck('lote_materia_prima_id')->unique()
            ->filter(fn ($id) => $id !== $lote->id && $this->tapadoPor($antes, $id) === []);

        return $visibles->filter(fn ($id) => $this->tapadoPor($despues, $id) !== [])
            ->map(function ($id) use ($antes, $lote): array {
                $o = $antes['ocupaciones']->firstWhere('lote_materia_prima_id', $id);

                return ['numero_lote' => $o->lote->numero_lote, 'cliente' => $o->cliente->nombre, 'mismo_cliente' => $o->cliente_id === $lote->cliente_id];
            })->sortBy('numero_lote')->values()->all();
    }

    private function validar(array $estado, LoteMateriaPrima $lote, Collection $columnas, int $altura): void
    {
        $falla = fn (string $mensaje) => throw ValidationException::withMessages(['columnas' => $mensaje]);
        $pendientes = $this->sinUbicar($lote, $estado);
        $total = $columnas->sum('bins');
        if ($columnas->isEmpty() || $columnas->contains(fn ($c) => $c['bins'] < 1) || $columnas->pluck('posicion_id')->duplicates()->isNotEmpty()) {
            $falla('Indica columnas distintas con al menos un bin cada una.');
        }
        if ($total > $pendientes) {
            $falla("El lote tiene {$pendientes} bins sin ubicar; indicaste {$total}.");
        }
        $frentes = $this->frentes($estado);
        foreach ($columnas as $pedido) {
            $columna = $estado['columnas']->get($pedido['posicion_id']) ?? $falla('Una de las columnas no pertenece al plano de esta cámara.');
            $frente = $frentes[$columna['banda']] ?? 0;
            if ($frente > $columna['posicion']) {
                $delante = $estado['columnas']->first(fn ($c) => $c['banda'] === $columna['banda'] && $c['posicion'] === $frente);
                $falla("{$columna['etiqueta']} está detrás de {$delante['pila']->last()->lote->numero_lote}: no se puede alcanzar sin mover ese lote.");
            }
            if ($ajeno = $columna['pila']->first(fn ($o) => $o->cliente_id !== $lote->cliente_id)) {
                $falla("{$columna['etiqueta']} tiene bins de {$ajeno->cliente->nombre}: solo se apilan lotes del mismo cliente.");
            }
            if ($altura < $columna['ocupados'] + $pedido['bins']) {
                $libres = max(0, $altura - $columna['ocupados']);
                $falla("{$columna['etiqueta']} admite {$libres} bins más (altura máxima {$altura}).");
            }
        }
    }

    /**
     * Bandas en el orden en que conviene ocuparlas para el lote, con sus espacios alcanzables de fondo a frente:
     * 1) bandas cuyo frente es del mismo cliente, 2) bandas vacías, 3) el resto (taparía lotes de otro cliente).
     */
    private function bandasPorPreferencia(array $estado, LoteMateriaPrima $lote, int $altura): array
    {
        $bandas = [];
        foreach ($estado['columnas']->groupBy('banda') as $numero => $columnas) {
            $columnas = $columnas->sortBy('posicion')->values();
            $ocupadas = $columnas->where('ocupados', '>', 0);
            $frente = $ocupadas->sortByDesc('posicion')->first();
            $mismoCliente = $frente && $frente['pila']->every(fn ($o) => $o->cliente_id === $lote->cliente_id);
            $espacios = [];
            if ($mismoCliente && $frente['ocupados'] < $altura) {
                $espacios[] = [$frente, $altura - $frente['ocupados']];
            }
            foreach ($columnas->where('posicion', '>', $frente['posicion'] ?? 0) as $columna) {
                $espacios[] = [$columna, $altura];
            }
            $bandas[] = ['numero' => $numero, 'categoria' => $frente === null ? 2 : ($mismoCliente ? 1 : 3), 'espacios' => $espacios];
        }
        usort($bandas, fn ($a, $b) => [$a['categoria'], $a['numero']] <=> [$b['categoria'], $b['numero']]);

        return $bandas;
    }

    private function sinUbicar(LoteMateriaPrima $lote, array $estado): int
    {
        return max(0, $this->saldo($lote) - (int) $estado['ocupaciones']->where('lote_materia_prima_id', $lote->id)->sum('bins'));
    }

    private function saldo(LoteMateriaPrima $lote): int
    {
        return max(0, (int) $lote->cantidad_envases_primarios - (int) $lote->entregasProceso()->whereNull('anulado_at')->sum('cantidad_envases'));
    }

    /** @return Collection<int, LoteMateriaPrima> */
    private function lotesDeCamara(Camara $camara): Collection
    {
        return LoteMateriaPrima::query()->with('cliente:id,nombre')
            ->whereIn('estado', array_map(fn ($e) => $e->value, self::CON_SALDO))
            ->whereHas('asignacionCamara', fn ($q) => $q->where('camara_id', $camara->id))
            ->orderBy('numero_lote')->get();
    }

    private function detalle(array $estado, Collection $columnas): array
    {
        return $columnas->map(fn ($c) => ['etiqueta' => $estado['columnas']->get($c['posicion_id'])['etiqueta'] ?? null, 'bins' => $c['bins']])->values()->all();
    }

    private function detalleOcupaciones(Collection $filas): array
    {
        return $filas->map(fn (OcupacionColumnaMp $o) => ['etiqueta' => $o->posicion?->etiqueta, 'bins' => $o->bins])->values()->all();
    }

    private function evento(LoteMateriaPrima $lote, User $usuario, string $tipo, ?string $operacion, array $datos): void
    {
        EventoLoteMateriaPrima::create(['lote_materia_prima_id' => $lote->id, 'operacion_id' => $operacion, 'tipo' => $tipo,
            'estado_anterior' => $lote->estado->value, 'estado_nuevo' => $lote->estado->value, 'user_id' => $usuario->id,
            'ocurrido_at' => now(), 'datos' => array_filter($datos, fn ($valor) => $valor !== null)]);
    }
}

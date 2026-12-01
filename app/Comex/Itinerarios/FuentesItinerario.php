<?php

namespace App\Comex\Itinerarios;

use App\Comex\EsquemaComex;
use App\Comex\Models\ItinerarioArribo;
use App\Comex\Models\ItinerarioFuente;
use App\Comex\Models\ItinerarioSalida;
use App\Exceptions\ConflictoOperacion;
use App\Models\User;
use DomainException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Ciclo de una fuente de itinerarios: se sube el PDF, Claude lo lee, la persona revisa y
 * corrige, y al publicarla reemplaza la versión anterior del mismo emisor y tipo. Nada se
 * borra: las fuentes reemplazadas, descartadas o retiradas quedan con su PDF.
 */
class FuentesItinerario
{
    private const DIRECTORIO = 'comex/itinerarios';

    public function __construct(
        private readonly EsquemaComex $esquema,
        private readonly LectorPdfItinerario $lector,
        private readonly NormalizadorItinerario $normalizador,
        private readonly FusionSalidas $fusion,
    ) {}

    /** @return array{fuente: ItinerarioFuente, existente: bool} */
    public function subir(UploadedFile $archivo, User $usuario): array
    {
        $guardado = $this->guardarArchivo($archivo, $usuario);
        if ($guardado['existente']) {
            return $guardado;
        }

        return ['fuente' => $this->leer($guardado['fuente'], $guardado['fuente']->version, $usuario), 'existente' => false];
    }

    /**
     * PDF recibido por correo: se guarda sin leer y la lectura corre en la cola, para que quien
     * reenvía el correo no espere a Claude. Queda en revisión como cualquier otro.
     *
     * @param  array{remitente: string, asunto: ?string, recibido_at: ?string, mensaje_id: ?string}  $correo
     * @return array{fuente: ItinerarioFuente, existente: bool}
     */
    public function recibirPorCorreo(UploadedFile $archivo, User $usuario, array $correo): array
    {
        $guardado = $this->guardarArchivo($archivo, $usuario, $correo);
        if (! $guardado['existente']) {
            LeerFuenteRecibida::dispatch($guardado['fuente']->id, $usuario->id);
        }

        return $guardado;
    }

    /** Horarios recibidos por API de una naviera (DCSA). Ver registrarEstructurada(). */
    public function registrarDesdeApi(array $entrada, string $respaldo, string $nombreArchivo, User $usuario): array
    {
        return $this->registrarEstructurada($entrada, $respaldo, $nombreArchivo, $usuario, 'api', 'Sincronización por API', 'api-dcsa');
    }

    /**
     * Salida nueva escrita a mano, sin PDF: queda en revisión y vacía para completarla en el
     * mismo editor de las fuentes leídas. Sirve para establecer un destino o una nave que
     * ninguna fuente trae (por ejemplo, lo que confirmó la naviera por teléfono o correo).
     */
    public function crearSinArchivo(string $emisor, User $usuario): ItinerarioFuente
    {
        $id = (string) Str::uuid();
        $ruta = self::DIRECTORIO.'/'.$id.'.json';
        $respaldo = (string) json_encode(['ingreso' => 'manual', 'emisor' => $emisor, 'creado_por' => $usuario->name, 'creado_at' => now()->toIso8601String()], JSON_UNESCAPED_UNICODE);
        if (! Storage::disk('local')->put($ruta, $respaldo)) {
            throw new DomainException('No se pudo crear la fuente.');
        }
        $normal = $this->normalizador->normalizar(['emisor' => $emisor, 'tipo' => 'itinerario', 'publicado_el' => now('America/Santiago')->toDateString(), 'salidas' => []]);

        return ItinerarioFuente::query()->create([
            ...$this->campos($normal),
            'id' => $id,
            'estado' => ItinerarioFuente::BORRADOR,
            'version' => 1,
            'origen' => 'sin_pdf',
            'archivo_ruta' => $ruta,
            'archivo_nombre' => 'ingreso-manual.json',
            'archivo_bytes' => strlen($respaldo),
            'archivo_sha256' => hash('sha256', $id.$respaldo),
            'subido_por_user_id' => $usuario->id,
            'subido_por_nombre' => mb_substr((string) $usuario->name, 0, 160),
            'lectura' => ['modelo' => 'manual', 'duracion_ms' => 0, 'leido_at' => now()->toIso8601String(), 'error' => null],
        ]);
    }

    /**
     * Horarios ya estructurados (API de naviera o búsqueda en línea): se guarda la respuesta
     * como respaldo, pasan por la misma revisión que un PDF y, sin errores, se publican y
     * reemplazan la versión anterior del mismo emisor y origen. Con errores quedan en revisión.
     *
     * @return array{fuente: ItinerarioFuente, existente: bool, publicada: bool}
     */
    public function registrarEstructurada(array $entrada, string $respaldo, string $nombreArchivo, User $usuario, string $origen, string $autor, string $modelo): array
    {
        $sha = hash('sha256', $respaldo);
        $existente = ItinerarioFuente::query()->where('archivo_sha256', $sha)
            ->whereNotIn('estado', [ItinerarioFuente::DESCARTADA, ItinerarioFuente::RETIRADA])->latest()->first();
        if ($existente !== null) {
            return ['fuente' => $existente, 'existente' => true, 'publicada' => $existente->estado === ItinerarioFuente::PUBLICADA];
        }
        $id = (string) Str::uuid();
        $ruta = self::DIRECTORIO.'/'.$id.'.json';
        if (! Storage::disk('local')->put($ruta, $respaldo)) {
            throw new DomainException('No se pudo guardar la respuesta recibida.');
        }
        $normal = $this->normalizador->normalizar($entrada);
        $fuente = ItinerarioFuente::query()->create([
            ...$this->campos($normal),
            'id' => $id,
            'estado' => ItinerarioFuente::BORRADOR,
            'version' => 1,
            'origen' => $origen,
            'archivo_ruta' => $ruta,
            'archivo_nombre' => mb_substr($nombreArchivo, 0, 255),
            'archivo_bytes' => strlen($respaldo),
            'archivo_sha256' => $sha,
            'subido_por_user_id' => $usuario->id,
            'subido_por_nombre' => mb_substr($autor, 0, 160),
            'lectura' => ['modelo' => $modelo, 'duracion_ms' => 0, 'leido_at' => now()->toIso8601String(), 'error' => null],
        ]);
        if (collect($normal['problemas'])->contains('nivel', 'error') || $normal['datos']['salidas'] === []) {
            return ['fuente' => $fuente, 'existente' => false, 'publicada' => false];
        }

        $publicada = $this->publicar($fuente, $fuente->version, $usuario);
        // La respuesta cubre toda la consulta: reemplaza cualquier versión anterior del mismo
        // emisor y origen, aunque sus zarpes ya no se crucen.
        $this->esquema->transaccion(function () use ($publicada, $origen): void {
            $anteriores = ItinerarioFuente::query()->where('origen', $origen)->where('emisor_clave', $publicada->emisor_clave)
                ->where('estado', ItinerarioFuente::PUBLICADA)->whereKeyNot($publicada->id)->lockForUpdate()->get();
            foreach ($anteriores as $anterior) {
                $anterior->update(['estado' => ItinerarioFuente::REEMPLAZADA, 'reemplazada_por_id' => $publicada->id, 'version' => $anterior->version + 1]);
                ItinerarioSalida::query()->where('fuente_id', $anterior->id)->update(['vigente' => false, 'updated_at' => now()]);
            }
        });

        return ['fuente' => $publicada->refresh(), 'existente' => false, 'publicada' => true];
    }

    /** @return array{fuente: ItinerarioFuente, existente: bool} */
    private function guardarArchivo(UploadedFile $archivo, User $usuario, ?array $correo = null): array
    {
        $sha = (string) hash_file('sha256', $archivo->getRealPath());
        $existente = ItinerarioFuente::query()->where('archivo_sha256', $sha)
            ->whereNotIn('estado', [ItinerarioFuente::DESCARTADA, ItinerarioFuente::RETIRADA])->latest()->first();
        if ($existente !== null) {
            return ['fuente' => $existente, 'existente' => true];
        }
        $id = (string) Str::uuid();
        $ruta = Storage::disk('local')->putFileAs(self::DIRECTORIO, $archivo, $id.'.pdf');
        if ($ruta === false) {
            throw new DomainException('No se pudo guardar el PDF. Vuelve a intentarlo.');
        }
        $fuente = ItinerarioFuente::query()->create([
            'id' => $id,
            'estado' => ItinerarioFuente::SIN_LECTURA,
            'version' => 1,
            'archivo_ruta' => $ruta,
            'archivo_nombre' => mb_substr($archivo->getClientOriginalName(), 0, 255),
            'archivo_bytes' => (int) $archivo->getSize(),
            'archivo_sha256' => $sha,
            'subido_por_user_id' => $usuario->id,
            'subido_por_nombre' => mb_substr($correo === null ? (string) $usuario->name : 'Correo de '.$correo['remitente'], 0, 160),
            'origen' => $correo === null ? 'manual' : 'correo',
            'correo' => $correo,
        ]);

        return ['fuente' => $fuente, 'existente' => false];
    }

    /** Lee (o vuelve a leer) el PDF con Claude. Reemplaza lo que tenía el borrador. */
    public function leer(ItinerarioFuente $fuente, int $version, User $usuario): ItinerarioFuente
    {
        $this->exigirEditable($fuente, $version);
        $resultado = $this->lector->leer((string) Storage::disk('local')->get($fuente->archivo_ruta), $fuente->archivo_nombre, $usuario);
        $lectura = ['modelo' => $resultado['modelo'], 'duracion_ms' => $resultado['duracion_ms'], 'leido_at' => now()->toIso8601String(), 'error' => $resultado['error']];

        return $this->esquema->transaccion(function () use ($fuente, $version, $resultado, $lectura): ItinerarioFuente {
            $fuente = $this->bloquear($fuente, $version);
            if ($resultado['entrada'] === null) {
                $fuente->update(['lectura' => $lectura, 'version' => $fuente->version + 1]);

                return $fuente;
            }
            $normal = $this->normalizador->normalizar($resultado['entrada']);
            $fuente->update([...$this->campos($normal), 'estado' => ItinerarioFuente::BORRADOR, 'lectura' => $lectura, 'version' => $fuente->version + 1]);

            return $fuente;
        });
    }

    /** Guarda la revisión de la persona: lo que corrigió, agregó o quitó. */
    public function guardar(ItinerarioFuente $fuente, array $datos, int $version, User $usuario): ItinerarioFuente
    {
        $normal = $this->normalizador->normalizar($datos);

        return $this->esquema->transaccion(function () use ($fuente, $version, $normal, $usuario): ItinerarioFuente {
            $fuente = $this->bloquear($fuente, $version);
            $this->exigirEditable($fuente, $version);
            $fuente->update([...$this->campos($normal), 'estado' => ItinerarioFuente::BORRADOR,
                'lectura' => [...($fuente->lectura ?? []), 'revisado_por' => $usuario->name, 'revisado_at' => now()->toIso8601String()],
                'version' => $fuente->version + 1]);

            return $fuente;
        });
    }

    public function publicar(ItinerarioFuente $fuente, int $version, User $usuario): ItinerarioFuente
    {
        return $this->esquema->transaccion(function () use ($fuente, $version, $usuario): ItinerarioFuente {
            $fuente = $this->bloquear($fuente, $version);
            if ($fuente->estado !== ItinerarioFuente::BORRADOR) {
                throw new DomainException('Solo se publica una fuente leída y en revisión.');
            }
            $normal = $this->normalizador->normalizar($fuente->datos ?? []);
            $errores = collect($normal['problemas'])->where('nivel', 'error')->values();
            if ($errores->isNotEmpty()) {
                throw new DomainException(sprintf('Corrige %d %s antes de publicar. %s', $errores->count(), $errores->count() === 1 ? 'error' : 'errores', $this->ubicar($errores->first(), $normal['datos'])));
            }
            $datos = $normal['datos'];
            $anteriores = $this->anteriores($fuente, $datos);
            $posterior = $anteriores->first(fn (ItinerarioFuente $a): bool => $a->publicado_el !== null && $datos['publicado_el'] !== null
                && $a->publicado_el->toDateString() > $datos['publicado_el']);
            if ($posterior !== null) {
                throw new DomainException(sprintf('Ya está publicada una versión posterior de %s (%s). Descarta esta o retira la otra primero.', $datos['emisor'], $this->fusion->etiqueta($posterior)));
            }
            $cambios = $this->cambios($anteriores, $datos);
            foreach ($anteriores as $anterior) {
                $anterior->update(['estado' => ItinerarioFuente::REEMPLAZADA, 'reemplazada_por_id' => $fuente->id, 'version' => $anterior->version + 1]);
                ItinerarioSalida::query()->where('fuente_id', $anterior->id)->update(['vigente' => false, 'updated_at' => now()]);
            }
            $this->materializar($fuente, $datos['salidas']);
            $fuente->update([...$this->campos($normal), 'estado' => ItinerarioFuente::PUBLICADA, 'cambios' => $cambios,
                'publicada_at' => now(), 'publicado_por_user_id' => $usuario->id, 'publicado_por_nombre' => mb_substr((string) $usuario->name, 0, 160),
                'version' => $fuente->version + 1]);

            return $fuente;
        });
    }

    /** Una fuente en revisión se descarta; una publicada se retira y sus salidas dejan de estar vigentes. */
    public function darDeBaja(ItinerarioFuente $fuente, string $motivo, int $version): ItinerarioFuente
    {
        return $this->esquema->transaccion(function () use ($fuente, $version, $motivo): ItinerarioFuente {
            $fuente = $this->bloquear($fuente, $version);
            $estado = match ($fuente->estado) {
                ItinerarioFuente::SIN_LECTURA, ItinerarioFuente::BORRADOR => ItinerarioFuente::DESCARTADA,
                ItinerarioFuente::PUBLICADA => ItinerarioFuente::RETIRADA,
                default => throw new DomainException('Esta fuente ya no está vigente.'),
            };
            ItinerarioSalida::query()->where('fuente_id', $fuente->id)->update(['vigente' => false, 'updated_at' => now()]);
            $fuente->update(['estado' => $estado, 'motivo_baja' => $motivo, 'version' => $fuente->version + 1]);

            return $fuente;
        });
    }

    public function presentar(ItinerarioFuente $fuente, bool $completo = false): array
    {
        $problemas = collect($fuente->problemas ?? []);
        $datos = $fuente->datos ?? [];

        return [
            'id' => $fuente->id,
            'estado' => $fuente->estado,
            'version' => $fuente->version,
            'emisor' => $fuente->emisor,
            'tipo' => $fuente->tipo,
            'titulo' => $fuente->titulo,
            'version_documento' => $fuente->version_documento,
            'publicado_el' => $fuente->publicado_el?->toDateString(),
            'etiqueta' => $fuente->emisor === null ? $fuente->archivo_nombre : $this->fusion->etiqueta($fuente),
            'zarpe_desde' => $fuente->zarpe_desde?->toDateString(),
            'zarpe_hasta' => $fuente->zarpe_hasta?->toDateString(),
            'salidas' => count($datos['salidas'] ?? []),
            'errores' => $problemas->where('nivel', 'error')->count(),
            'avisos' => $problemas->where('nivel', 'aviso')->count(),
            'archivo_nombre' => $fuente->archivo_nombre,
            'lectura' => $fuente->lectura,
            'cambios' => $fuente->cambios,
            'motivo_baja' => $fuente->motivo_baja,
            'reemplazada_por_id' => $fuente->reemplazada_por_id,
            'subido_por' => $fuente->subido_por_nombre,
            'origen' => $fuente->origen ?? 'manual',
            'correo' => $fuente->correo,
            'subido_at' => $fuente->created_at?->toIso8601String(),
            'publicado_por' => $fuente->publicado_por_nombre,
            'publicada_at' => $fuente->publicada_at?->toIso8601String(),
            ...($completo ? ['datos' => $datos === [] ? null : $datos, 'problemas' => $problemas->values()->all()] : []),
        ];
    }

    /** @return array<string, mixed> */
    private function campos(array $normal): array
    {
        $d = $normal['datos'];

        return [
            'datos' => $d,
            'problemas' => $normal['problemas'],
            'emisor' => $d['emisor'],
            'emisor_clave' => $d['emisor'] === null ? null : Claves::de($d['emisor']),
            'tipo' => $d['tipo'],
            'titulo' => $d['titulo'],
            'version_documento' => $d['version_documento'],
            'publicado_el' => $d['publicado_el'],
            'zarpe_desde' => $d['zarpe_desde'],
            'zarpe_hasta' => $d['zarpe_hasta'],
        ];
    }

    /** Publicadas del mismo emisor y tipo cuyas salidas se cruzan con las de esta fuente. */
    private function anteriores(ItinerarioFuente $fuente, array $datos): Collection
    {
        return ItinerarioFuente::query()->lockForUpdate()
            ->where('estado', ItinerarioFuente::PUBLICADA)->where('id', '!=', $fuente->id)
            ->where('emisor_clave', Claves::de($datos['emisor']))->where('tipo', $datos['tipo'])
            ->when($datos['zarpe_desde'] !== null, fn ($q) => $q->where(fn ($q) => $q->whereNull('zarpe_desde')
                ->orWhere(fn ($q) => $q->where('zarpe_desde', '<=', $datos['zarpe_hasta'])->where('zarpe_hasta', '>=', $datos['zarpe_desde']))))
            ->orderBy('created_at')->get();
    }

    /** Qué cambió respecto de lo que reemplaza: salidas nuevas, quitadas y con fechas o naves distintas. */
    private function cambios(Collection $anteriores, array $datos): ?array
    {
        if ($anteriores->isEmpty()) {
            return null;
        }
        $antes = ItinerarioSalida::query()->whereIn('fuente_id', $anteriores->pluck('id'))->where('vigente', true)->with('arribos')->get()
            ->filter(fn (ItinerarioSalida $s): bool => $s->zarpe === null || $datos['zarpe_desde'] === null || $s->zarpe->toDateString() >= $datos['zarpe_desde'])
            ->map(fn (ItinerarioSalida $s): array => [
                'nave' => $s->nave, 'puerto_salida' => $s->puerto_salida, 'zarpe' => $s->zarpe?->toDateString(), 'estado' => $s->estado,
                'arribos' => $s->arribos->mapWithKeys(fn (ItinerarioArribo $a): array => [($a->unlocode ?? $a->puerto_clave) => [$a->puerto, $a->llegada?->toDateString()]])->all(),
            ])->values();
        $nuevas = collect($datos['salidas'])->map(fn (array $s): array => [
            'nave' => $s['nave'], 'puerto_salida' => $s['puerto_salida'], 'zarpe' => $s['zarpe'], 'estado' => $s['estado'],
            'arribos' => collect($s['arribos'])->mapWithKeys(fn (array $a): array => [($a['unlocode'] ?? Claves::de($a['puerto'])) => [$a['puerto'], $a['llegada']]])->all(),
        ]);
        $mismo = fn (array $a, array $b): bool => Claves::de($a['nave']) === Claves::de($b['nave']) && $a['puerto_salida'] === $b['puerto_salida']
            && ($a['zarpe'] === null || $b['zarpe'] === null || abs(Claves::dias($a['zarpe'], $b['zarpe'])) <= 7);
        $resumen = fn (array $s): string => sprintf('%s desde %s, zarpe %s', $s['nave'], $s['puerto_salida'], Claves::fecha($s['zarpe']));
        $modificadas = [];
        foreach ($nuevas as $nueva) {
            $anterior = $antes->first(fn (array $a): bool => $mismo($a, $nueva));
            if ($anterior === null) {
                continue;
            }
            $detalle = [];
            if ($anterior['zarpe'] !== $nueva['zarpe']) {
                $detalle[] = sprintf('zarpe %s → %s', Claves::fecha($anterior['zarpe']), Claves::fecha($nueva['zarpe']));
            }
            if ($anterior['estado'] !== $nueva['estado']) {
                $detalle[] = sprintf('estado %s → %s', $anterior['estado'], $nueva['estado']);
            }
            foreach ($nueva['arribos'] as $clave => [$puerto, $llegada]) {
                $previa = $anterior['arribos'][$clave][1] ?? null;
                if ($previa !== null && $previa !== $llegada) {
                    $detalle[] = sprintf('arribo a %s %s → %s', $puerto, Claves::fecha($previa), Claves::fecha($llegada));
                }
            }
            if ($detalle !== []) {
                $modificadas[] = $resumen($nueva).': '.implode('; ', $detalle);
            }
        }

        return [
            'reemplaza' => $anteriores->map(fn (ItinerarioFuente $a): array => ['id' => $a->id, 'etiqueta' => $this->fusion->etiqueta($a)])->values()->all(),
            'nuevas' => $nuevas->reject(fn (array $n): bool => $antes->contains(fn (array $a): bool => $mismo($a, $n)))->map($resumen)->take(60)->values()->all(),
            'quitadas' => $antes->reject(fn (array $a): bool => $nuevas->contains(fn (array $n): bool => $mismo($a, $n)))->map($resumen)->take(60)->values()->all(),
            'modificadas' => array_slice($modificadas, 0, 60),
        ];
    }

    /** @param  list<array<string, mixed>>  $salidas */
    private function materializar(ItinerarioFuente $fuente, array $salidas): void
    {
        $ahora = now();
        $filas = [];
        $arribos = [];
        foreach ($salidas as $posicion => $salida) {
            $id = (string) Str::uuid();
            $filas[] = [
                'id' => $id, 'fuente_id' => $fuente->id, 'vigente' => true, 'posicion' => $posicion,
                'servicio' => $salida['servicio'], 'navieras' => json_encode($salida['navieras'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'nave' => $salida['nave'], 'nave_clave' => Claves::de($salida['nave']), 'viaje' => $salida['viaje'], 'semana' => $salida['semana'],
                'puerto_salida' => $salida['puerto_salida'], 'zarpe' => $salida['zarpe'], 'estado' => $salida['estado'],
                'ventanas' => json_encode($salida['ventanas'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'cortes' => json_encode($salida['cortes'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'notas' => json_encode($salida['notas'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'created_at' => $ahora, 'updated_at' => $ahora,
            ];
            foreach ($salida['arribos'] as $arribo) {
                $arribos[] = [
                    'id' => (string) Str::uuid(), 'salida_id' => $id, 'puerto' => $arribo['puerto'], 'puerto_clave' => Claves::de($arribo['puerto']),
                    'unlocode' => $arribo['unlocode'], 'llegada' => $arribo['llegada'], 'transito_dias' => $arribo['transito_dias'],
                ];
            }
        }
        foreach (array_chunk($filas, 200) as $lote) {
            ItinerarioSalida::query()->insert($lote);
        }
        foreach (array_chunk($arribos, 400) as $lote) {
            ItinerarioArribo::query()->insert($lote);
        }
    }

    private function ubicar(array $problema, array $datos): string
    {
        if ($problema['salida'] === null) {
            return $problema['mensaje'];
        }
        $salida = $datos['salidas'][$problema['salida']] ?? [];

        return sprintf('Fila %d (%s): %s', $problema['salida'] + 1, ($salida['nave'] ?? '') ?: 'sin nave', $problema['mensaje']);
    }

    private function bloquear(ItinerarioFuente $fuente, int $version): ItinerarioFuente
    {
        $actual = ItinerarioFuente::query()->lockForUpdate()->findOrFail($fuente->id);
        if ($actual->version !== $version) {
            throw new ConflictoOperacion('Otra persona cambió esta fuente. Vuelve a abrirla para ver su estado actual.');
        }

        return $actual;
    }

    private function exigirEditable(ItinerarioFuente $fuente, int $version): void
    {
        if ($fuente->version !== $version) {
            throw new ConflictoOperacion('Otra persona cambió esta fuente. Vuelve a abrirla para ver su estado actual.');
        }
        if (! $fuente->editable()) {
            throw new DomainException('Esta fuente ya fue publicada o dada de baja: sube una versión nueva para cambiarla.');
        }
    }
}

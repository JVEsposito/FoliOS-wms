<?php

namespace App\Services\Autorizacion;

use App\Enums\RolUsuario;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

final class CatalogoTemasOficina
{
    public const ADICIONALES = [
        'dark-princess' => 'Princesa Estelar',
        'light-garden' => 'Jardín Encantado',
        'dark-bit' => 'Modo bit',
        'dark-bit-neon' => 'Modo neón',
    ];

    private const MARCADOR_ILUSTRACION = 'data:image/webp;base64,__FOLIOS_TEMA_WEBP__';

    private const MARCADOR_FONDO = '__FOLIOS_TEMA_FONDO__';

    private const MARCADOR_WOFF2 = 'data:font/woff2;base64,__FOLIOS_TEMA_WOFF2__';

    private const ESTILOS_DE_PLANTA = [
        'personal-harry-potter' => [
            'nombre' => 'Harry Potter',
            'color' => '#101628',
            'claro' => false,
            'incluido' => true,
            'exclusivo' => true,
            'clave_anterior' => 'personal-slytherin',
        ],
        'personal-gundam' => ['nombre' => 'Gundam RX-78-2', 'color' => '#101e37', 'claro' => true],
        'personal-omegamon-x' => ['nombre' => 'Omegamon X', 'color' => '#0d111b', 'claro' => false],
        'personal-mugiwara' => ['nombre' => 'Mugiwara', 'color' => '#071c28', 'claro' => false],
        'personal-nerv' => [
            'nombre' => 'NERV',
            'color' => '#0c090a',
            'claro' => false,
            'formato' => 'png',
            'fondo' => 'personal-nerv-eva.webp',
        ],
        'personal-majora-link' => [
            'nombre' => 'Majora y Link · Última noche',
            'color' => '#15101d',
            'claro' => false,
            'incluido' => true,
        ],
        'personal-resonancia' => [
            'nombre' => 'Resonancia',
            'color' => '#f1f4f7',
            'claro' => true,
            'incluido' => true,
            'fuente' => 'bodoni-moda-latin.woff2',
        ],
        'personal-stitch' => [
            'nombre' => 'Stitch · Experimento 626',
            'color' => '#081a32',
            'claro' => false,
            'incluido' => true,
            'formato' => 'png',
            'fondo' => 'personal-stitch-juego.png',
            'formato_fondo' => 'png',
            'fondo_incluido' => true,
            'ilustraciones' => [
                '__FOLIOS_TEMA_STITCH_ISLA__' => 'personal-stitch-isla.webp',
                '__FOLIOS_TEMA_STITCH_SALUDO__' => 'personal-stitch-saludo.png',
                '__FOLIOS_TEMA_STITCH_ASOMADO__' => 'personal-stitch-asomado.png',
                '__FOLIOS_TEMA_STITCH_DESCANSO__' => 'personal-stitch-descanso.png',
                '__FOLIOS_TEMA_STITCH_SALTO__' => 'personal-stitch-salto.png',
            ],
            'exclusivo' => true,
        ],
    ];

    private ?array $personales = null;

    /** La lectura es virtual. Al editar se normaliza únicamente el tema del comando. */
    public static function normalizarClavesExclusivas(array $catalogo, ?string $soloTema = null): array
    {
        foreach (self::ESTILOS_DE_PLANTA as $clave => $tema) {
            $anterior = $tema['clave_anterior'] ?? null;
            if ($anterior === null || ($soloTema !== null && $soloTema !== $clave) || ! array_key_exists($anterior, $catalogo)) {
                continue;
            }

            // La entrada vigente prevalece incluso si es nula o inválida. Nunca se unen listas.
            if (! array_key_exists($clave, $catalogo)) {
                $catalogo[$clave] = ['usuario_ids' => $catalogo[$anterior]['usuario_ids'] ?? null];
            }
            unset($catalogo[$anterior]);
        }

        return $catalogo;
    }

    /** @return array{nombre: string, color: string, claro: bool, archivos: list<string>} */
    public static function temaExclusivo(string $clave): array
    {
        $tema = self::ESTILOS_DE_PLANTA[$clave] ?? null;
        if (! ($tema['exclusivo'] ?? false)) {
            throw new \InvalidArgumentException('El tema indicado no es exclusivo.');
        }

        return [
            'nombre' => $tema['nombre'],
            'color' => $tema['color'],
            'claro' => $tema['claro'],
            'archivos' => array_values(array_filter([
                $clave.'.css', $clave.'.'.($tema['formato'] ?? 'webp'),
                $tema['fondo'] ?? null, $tema['fuente'] ?? null,
                ...array_values($tema['ilustraciones'] ?? []),
            ])),
        ];
    }

    public static function idsExclusivosValidos(mixed $ids): bool
    {
        return is_array($ids) && array_is_list($ids) && $ids !== []
            && count(array_filter($ids, fn (mixed $id): bool => (is_int($id) && $id > 0)
                || (is_string($id) && preg_match('/\A[1-9][0-9]*\z/', $id)))) === count($ids);
    }

    public function catalogo(): array
    {
        // Un tema exclusivo se concede a una cuenta; nunca se ofrece para un perfil completo.
        return self::ADICIONALES + array_column(array_filter(
            $this->personales(), fn (array $tema): bool => ! $tema['exclusivo'],
        ), 'nombre', 'clave');
    }

    public function preferencias(User $usuario): array
    {
        $personales = [];
        $temas = [];
        if ($usuario->activo && ! $usuario->esCliente()) {
            $correo = mb_strtolower(trim((string) $usuario->email));
            $perfil = $usuario->loadMissing('perfilAcceso')->perfilAcceso;
            if ($perfil === null || $perfil->activo) {
                $personales = $this->personales();
                $porCorreo = array_filter($personales, fn (array $tema): bool => ! $tema['exclusivo'] && $tema['correo'] === $correo);
                $exclusivos = array_filter($personales, fn (array $tema): bool => $tema['exclusivo'] && in_array((string) $usuario->getKey(), $tema['usuario_ids'], true));
                $permitidos = $perfil?->temas_oficina ?? [...$this->predeterminados($usuario, $correo), ...array_keys($porCorreo)];
                $temas = [...$this->ordenar($permitidos), ...array_keys($exclusivos)];
                $personales = array_intersect_key($personales, array_flip($temas));
            }
        }

        return [
            'temas_oficina' => $temas,
            'temas_oficina_personales' => (object) array_map(
                fn (array $tema): array => array_intersect_key($tema, array_flip(['nombre', 'color', 'claro'])),
                $personales,
            ),
        ];
    }

    /** @return list<string> */
    private function predeterminados(User $usuario, string $correo): array
    {
        $porRol = (array) (config('oficina.temas_por_rol', [])[$usuario->rol->value] ?? []);
        if ($usuario->rol === RolUsuario::Administrador) {
            array_push($porRol, 'dark-princess', 'light-garden');
        }
        $porCorreo = $correo === '' ? [] : array_keys(array_filter(
            (array) config('oficina.temas_personales', []),
            fn (mixed $correos): bool => in_array($correo, (array) $correos, true),
        ));

        return [...$porRol, ...$porCorreo];
    }

    /** @return list<string> */
    public function ordenar(array $temas): array
    {
        return array_values(array_intersect(array_keys($this->catalogo()), $temas));
    }

    public function hojaPersonal(User $usuario, string $clave): ?string
    {
        $permitidos = $this->preferencias($usuario)['temas_oficina_personales'];
        if (! isset($permitidos->{$clave})) {
            return null;
        }

        $tema = $this->personales()[$clave];
        $css = $this->leerArchivo($tema['ruta']);
        if ($css === null) {
            return null;
        }

        if ($tema['fuente'] !== null) {
            $fuente = $this->leerArchivo($tema['fuente']);
            if ($fuente === null || ! str_starts_with($fuente, 'wOF2')) {
                return null;
            }
            $css = str_replace(self::MARCADOR_WOFF2, 'data:font/woff2;base64,'.base64_encode($fuente), $css);
        }

        if ($tema['ilustracion'] !== null) {
            $contenido = $this->leerArchivo($tema['ilustracion']);
            $formato = $tema['formato'];
            if (! $this->esIlustracion($contenido, $formato)) {
                return null;
            }

            return $this->plantillaIlustrada($css, "data:image/{$formato};base64,".base64_encode($contenido), $tema['fondo'], $tema['formato_fondo'], $tema['ilustraciones']);
        }

        if (isset(self::ESTILOS_DE_PLANTA[$clave])) {
            // Los paquetes anteriores guardaban la ilustración dentro de la hoja privada.
            $ilustracion = $this->ilustracionIncrustada($css);
            $plantilla = $ilustracion === null ? null : $this->leerArchivo(resource_path("temas-oficina/{$clave}.css"));
            if ($plantilla !== null) {
                return $this->plantillaIlustrada($plantilla, $ilustracion, $tema['fondo'], $tema['formato_fondo'], $tema['ilustraciones']);
            }
        }

        return $css;
    }

    private function plantillaIlustrada(string $css, string $ilustracion, ?string $archivoFondo, string $formatoFondo, array $ilustraciones): string
    {
        $fondo = $archivoFondo === null ? null : $this->leerArchivo($archivoFondo);
        $capaFondo = $this->esIlustracion($fondo, $formatoFondo)
            ? 'url("data:image/'.$formatoFondo.';base64,'.base64_encode($fondo).'")'
            : 'none';

        $capas = [self::MARCADOR_ILUSTRACION => $ilustracion, self::MARCADOR_FONDO => $capaFondo];
        foreach ($ilustraciones as $marcador => $ruta) {
            $contenido = $this->leerArchivo($ruta);
            $formato = pathinfo($ruta, PATHINFO_EXTENSION);
            $capas[$marcador] = $this->esIlustracion($contenido, $formato)
                ? 'url("data:image/'.$formato.';base64,'.base64_encode($contenido).'")'
                : 'none';
        }

        return str_replace(array_keys($capas), array_values($capas), $css);
    }

    private function ilustracionIncrustada(string $css): ?string
    {
        preg_match_all('~data:(image/(?:png|jpeg|webp));base64,([a-z0-9+/]+={0,2})~i', $css, $imagenes, PREG_SET_ORDER);
        $ilustracion = null;
        $areaMayor = 0;
        foreach ($imagenes as [$uri, $tipo, $base64]) {
            $contenido = base64_decode($base64, true);
            $tamano = $contenido === false ? false : @getimagesizefromstring($contenido);
            if ($tamano === false || $tamano['mime'] !== strtolower($tipo)) {
                continue;
            }
            $area = $tamano[0] * $tamano[1];
            if ($area > $areaMayor) {
                $areaMayor = $area;
                $ilustracion = $uri;
            }
        }

        return $ilustracion;
    }

    private function leerArchivo(string $ruta, ?int $longitud = null): ?string
    {
        $contenido = is_file($ruta) && is_readable($ruta) ? @file_get_contents($ruta, length: $longitud) : false;

        return $contenido === false ? null : $contenido;
    }

    private function esIlustracion(?string $contenido, string $formato): bool
    {
        return $contenido !== null && match ($formato) {
            'png' => str_starts_with($contenido, "\x89PNG\r\n\x1a\n"),
            'webp' => str_starts_with($contenido, 'RIFF') && substr($contenido, 8, 4) === 'WEBP',
            default => false,
        };
    }

    private function personales(): array
    {
        if ($this->personales !== null) {
            return $this->personales;
        }

        // Los temas de Oficina se resuelven desde los recursos incluidos o el almacenamiento privado de la planta.
        $this->personales = [];
        $directorio = Storage::disk('local')->path('temas-oficina');
        $catalogo = json_decode($this->leerArchivo("{$directorio}/catalogo.json") ?? '', true);
        $catalogo = is_array($catalogo) ? self::normalizarClavesExclusivas($catalogo) : [];
        $temasDePlanta = array_fill_keys(array_keys(self::ESTILOS_DE_PLANTA), null);
        foreach ($catalogo + $temasDePlanta as $clave => $tema) {
            if (! preg_match('/\Apersonal-[a-z0-9-]{1,40}\z/', (string) $clave)) {
                continue;
            }
            $correo = $tema['correo'] ?? null;
            $ruta = "{$directorio}/{$clave}.css";
            $ilustracion = null;
            $temaPlanta = self::ESTILOS_DE_PLANTA[$clave] ?? null;
            $exclusivo = ($temaPlanta['exclusivo'] ?? false) || array_key_exists('usuario_ids', (array) $tema);
            $usuarioIds = $tema['usuario_ids'] ?? [];
            // La ausencia o un valor inválido no convierte un tema exclusivo en uno compartido.
            if ($exclusivo && ! self::idsExclusivosValidos($usuarioIds)) {
                continue;
            }
            $formato = $temaPlanta['formato'] ?? 'webp';
            if ($temaPlanta !== null) {
                $arte = ($temaPlanta['incluido'] ?? false)
                    ? resource_path("temas-oficina/{$clave}.{$formato}")
                    : "{$directorio}/{$clave}.{$formato}";
                $estilo = resource_path("temas-oficina/{$clave}.css");
                if ($this->esIlustracion($this->leerArchivo($arte, 12), $formato) && is_file($estilo) && is_readable($estilo)) {
                    $tema = $temaPlanta;
                    $ruta = $estilo;
                    $ilustracion = $arte;
                }
            }
            if (! is_array($tema)
                || ! is_string($tema['nombre'] ?? null)
                || trim($tema['nombre']) === ''
                || ($correo !== null && (! is_string($correo) || ! filter_var($correo, FILTER_VALIDATE_EMAIL)))
                || ! is_string($tema['color'] ?? null)
                || ! preg_match('/\A#[a-fA-F0-9]{6}\z/', $tema['color'])
                || ! is_file($ruta)
                || ! is_readable($ruta)) {
                continue;
            }
            $this->personales[$clave] = [
                'clave' => $clave,
                'nombre' => $tema['nombre'],
                'correo' => $correo === null ? null : mb_strtolower($correo),
                'exclusivo' => $exclusivo,
                'usuario_ids' => $exclusivo ? array_values(array_unique(array_map('strval', $usuarioIds))) : [],
                'color' => $tema['color'],
                'claro' => ($tema['claro'] ?? false) === true,
                'ruta' => $ruta,
                'ilustracion' => $ilustracion,
                'formato' => $formato,
                'fuente' => isset($temaPlanta['fuente']) ? resource_path('temas-oficina/'.$temaPlanta['fuente']) : null,
                'fondo' => isset($temaPlanta['fondo'])
                    ? (($temaPlanta['fondo_incluido'] ?? false) ? resource_path("temas-oficina/{$temaPlanta['fondo']}") : "{$directorio}/{$temaPlanta['fondo']}")
                    : null,
                'formato_fondo' => $temaPlanta['formato_fondo'] ?? 'webp',
                'ilustraciones' => array_map(
                    fn (string $archivo): string => resource_path('temas-oficina/'.$archivo),
                    $temaPlanta['ilustraciones'] ?? [],
                ),
            ];
        }

        return $this->personales;
    }
}

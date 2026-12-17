<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Autorizacion\CatalogoTemasOficina;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use JsonException;

abstract class AsignarTemaExclusivo extends Command
{
    protected const OPCIONES = ' {usuarios?* : Correos o IDs de las cuentas autorizadas. Por defecto reemplaza la lista}
        {--agregar : Conservar las cuentas autorizadas y añadir las indicadas}
        {--retirar : Retirar todas las asignaciones de este tema}';

    protected string $clave;

    public function handle(): int
    {
        $referencias = array_values(array_unique(array_map('trim', $this->argument('usuarios'))));
        $retirar = $this->option('retirar');
        $agregar = $this->option('agregar');
        if ($retirar ? ($agregar || $referencias !== []) : $referencias === []) {
            $this->error('Indica las cuentas autorizadas o usa --retirar sin cuentas ni otras opciones.');

            return self::FAILURE;
        }

        $usuarios = [];
        foreach ($referencias as $referencia) {
            $usuario = ctype_digit($referencia)
                ? User::find($referencia)
                : User::whereRaw('LOWER(email) = ?', [mb_strtolower($referencia)])->first();
            if (! $usuario || ! $usuario->activo || $usuario->esCliente()
                || ($usuario->perfilAcceso && ! $usuario->perfilAcceso->activo)) {
                $this->error("La cuenta {$referencia} no existe o no es una cuenta interna activa.");

                return self::FAILURE;
            }
            $usuarios[$usuario->id] = $usuario;
        }

        $tema = CatalogoTemasOficina::temaExclusivo($this->clave);
        if (! $retirar) {
            foreach ($tema['archivos'] as $archivo) {
                if (! is_readable(resource_path('temas-oficina/'.$archivo))) {
                    $this->error('Falta un recurso del tema '.$tema['nombre'].'. Revisa '.$archivo);

                    return self::FAILURE;
                }
            }
        }

        $directorio = Storage::disk('local')->path('temas-oficina');
        File::ensureDirectoryExists($directorio);
        $bloqueo = fopen($directorio.'/catalogo.lock', 'c');
        if ($bloqueo === false || ! flock($bloqueo, LOCK_EX)) {
            if (is_resource($bloqueo)) {
                fclose($bloqueo);
            }
            $this->error('No se pudo bloquear el catálogo de temas. No se modificó.');

            return self::FAILURE;
        }

        try {
            $ruta = $directorio.'/catalogo.json';
            $anterior = is_file($ruta) ? File::get($ruta) : null;
            try {
                $catalogo = $anterior === null ? [] : json_decode($anterior, true, flags: JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                $this->error('El catálogo existente no es JSON válido. No se modificó.');

                return self::FAILURE;
            }
            if (! is_array($catalogo) || ($catalogo !== [] && array_is_list($catalogo))) {
                $this->error('El catálogo existente no es un objeto de temas. No se modificó.');

                return self::FAILURE;
            }

            $catalogo = CatalogoTemasOficina::normalizarClavesExclusivas($catalogo, $this->clave);
            if ($retirar) {
                unset($catalogo[$this->clave]);
            } else {
                $ids = array_map('strval', array_keys($usuarios));
                if ($agregar && array_key_exists($this->clave, $catalogo)) {
                    $actuales = $catalogo[$this->clave]['usuario_ids'] ?? null;
                    if (! CatalogoTemasOficina::idsExclusivosValidos($actuales)) {
                        $this->error('La lista de cuentas existente no es válida. Se conserva el catálogo sin cambios.');

                        return self::FAILURE;
                    }
                    $ids = array_values(array_unique([...array_map('strval', $actuales), ...$ids]));
                }
                $catalogo[$this->clave] = [
                    'nombre' => $tema['nombre'], 'color' => $tema['color'], 'claro' => $tema['claro'],
                    'usuario_ids' => $ids,
                ];
            }
            $contenido = json_encode((object) $catalogo, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR).PHP_EOL;
            if ($anterior !== null) {
                File::ensureDirectoryExists($directorio.'/respaldos');
                File::replace($directorio.'/respaldos/catalogo-'.now()->format('Ymd_His_u').'-'.Str::random(6).'.json', $anterior);
            }
            File::replace($ruta, $contenido);
        } finally {
            flock($bloqueo, LOCK_UN);
            fclose($bloqueo);
        }

        $this->info($tema['nombre'].($retirar ? ' retirado para todas las cuentas.' : ' habilitado para las cuentas indicadas.'));
        foreach ($usuarios as $usuario) {
            $this->line($usuario->email.' · '.$usuario->id);
        }
        $this->line('Los demás temas, perfiles y permisos se conservan. Recarga Oficina para actualizar el selector.');

        return self::SUCCESS;
    }
}

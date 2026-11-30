<?php

namespace App\Comex\Http\Controllers;

use App\Comex\Itinerarios\FuentesItinerario;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Entrada de itinerarios por correo. No lee un buzón: lo llama el servicio que ya recibe el
 * correo (una regla de Outlook con Power Automate, un script de Gmail o el «inbound parse» de
 * un proveedor), con un token compartido. Cada PDF queda como fuente en revisión: nada se
 * publica sin que alguien lo revise. Ver docs/COMEX.md, «Itinerarios por correo».
 */
final class CorreoItinerariosController extends Controller
{
    public function __invoke(Request $request, FuentesItinerario $fuentes): JsonResponse
    {
        $config = config('comex.itinerarios.correo');
        $token = (string) ($config['token'] ?? '');
        abort_if($token === '', Response::HTTP_NOT_FOUND);
        abort_unless(hash_equals($token, (string) $request->header('X-FoliOS-Token')), Response::HTTP_UNAUTHORIZED, 'Token de correo inválido.');

        $maximo = (int) $config['adjuntos_por_correo'];
        $kb = intdiv((int) config('comex.bytes_maximos_archivo'), 1024);
        $datos = $request->validate([
            'remitente' => ['required', 'string', 'max:200'],
            'asunto' => ['nullable', 'string', 'max:300'],
            'recibido_at' => ['nullable', 'date'],
            'mensaje_id' => ['nullable', 'string', 'max:300'],
            'adjuntos' => ['sometimes', 'array', 'max:'.$maximo],
            'adjuntos.*' => ['file', 'max:'.$kb],
            'adjuntos_base64' => ['sometimes', 'array', 'max:'.$maximo],
            'adjuntos_base64.*.nombre' => ['required', 'string', 'max:255'],
            'adjuntos_base64.*.contenido' => ['required', 'string'],
        ]);
        $remitente = mb_strtolower(trim($datos['remitente']));
        if (! $this->remitentePermitido($remitente, $config['remitentes'])) {
            Log::notice('Itinerario por correo rechazado por remitente', ['remitente' => $remitente]);
            abort(Response::HTTP_FORBIDDEN, 'El remitente no está entre los permitidos para itinerarios.');
        }
        $usuario = User::query()->where('email', (string) $config['usuario'])->where('activo', true)->first();
        abort_if($usuario === null || ! $usuario->can('gestionar-comercial-comex'), Response::HTTP_SERVICE_UNAVAILABLE,
            'Falta configurar un usuario activo que gestione Comex comercial (COMEX_ITINERARIOS_CORREO_USUARIO).');

        $correo = [
            'remitente' => $remitente,
            'asunto' => $datos['asunto'] ?? null,
            'recibido_at' => $datos['recibido_at'] ?? null,
            'mensaje_id' => $datos['mensaje_id'] ?? null,
        ];
        $resultado = ['recibidas' => [], 'repetidas' => [], 'ignoradas' => []];
        foreach ($this->adjuntos($request, $datos, $kb) as $nombre => $archivo) {
            if ($archivo === null) {
                $resultado['ignoradas'][] = ['archivo' => $nombre, 'motivo' => 'No es un PDF o supera el tamaño permitido.'];

                continue;
            }
            ['fuente' => $fuente, 'existente' => $existente] = $fuentes->recibirPorCorreo($archivo, $usuario, $correo);
            $resultado[$existente ? 'repetidas' : 'recibidas'][] = ['archivo' => $nombre, 'fuente_id' => $fuente->id, 'estado' => $fuente->estado];
        }
        if ($resultado['recibidas'] === [] && $resultado['repetidas'] === [] && $resultado['ignoradas'] === []) {
            throw ValidationException::withMessages(['adjuntos' => 'El correo no trae adjuntos.']);
        }

        return response()->json(['data' => $resultado], $resultado['recibidas'] === [] ? 200 : 202);
    }

    /** @param  list<string>  $permitidos */
    private function remitentePermitido(string $remitente, array $permitidos): bool
    {
        if (preg_match('/<([^>]+)>/', $remitente, $m) === 1) {
            $remitente = trim($m[1]);
        }
        if ($permitidos === []) {
            return true;
        }

        return collect($permitidos)->map(fn (string $p): string => mb_strtolower($p))
            ->contains(fn (string $p): bool => str_starts_with($p, '@') ? str_ends_with($remitente, $p) : $remitente === $p);
    }

    /** @return iterable<string, ?UploadedFile> nombre del adjunto => PDF listo, o null si no sirve */
    private function adjuntos(Request $request, array $datos, int $kb): iterable
    {
        foreach ($request->file('adjuntos', []) as $archivo) {
            yield $archivo->getClientOriginalName() => $this->esPdf((string) file_get_contents($archivo->getRealPath())) ? $archivo : null;
        }
        foreach ($datos['adjuntos_base64'] ?? [] as $adjunto) {
            $contenido = base64_decode($adjunto['contenido'], true);
            if ($contenido === false || strlen($contenido) > $kb * 1024 || ! $this->esPdf($contenido)) {
                yield $adjunto['nombre'] => null;

                continue;
            }
            $ruta = tempnam(sys_get_temp_dir(), 'itin');
            file_put_contents($ruta, $contenido);
            yield $adjunto['nombre'] => new UploadedFile($ruta, $adjunto['nombre'], 'application/pdf', null, true);
        }
    }

    private function esPdf(string $contenido): bool
    {
        return str_starts_with(ltrim(substr($contenido, 0, 1024)), '%PDF-');
    }
}

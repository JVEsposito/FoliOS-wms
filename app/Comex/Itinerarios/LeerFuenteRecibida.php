<?php

namespace App\Comex\Itinerarios;

use App\Comex\Models\ItinerarioFuente;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Lee con Claude un PDF que llegó por correo. Si la lectura falla o no hay conexión con la
 * IA, la fuente queda «sin lectura» y alguien la completa a mano desde Fuentes PDF.
 */
class LeerFuenteRecibida implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 300;

    public function __construct(public readonly string $fuenteId, public readonly int $usuarioId) {}

    public function handle(FuentesItinerario $fuentes): void
    {
        $fuente = ItinerarioFuente::query()->find($this->fuenteId);
        $usuario = User::query()->find($this->usuarioId);
        if ($fuente === null || $usuario === null || $fuente->estado !== ItinerarioFuente::SIN_LECTURA) {
            return;
        }
        $fuentes->leer($fuente, $fuente->version, $usuario);
    }
}

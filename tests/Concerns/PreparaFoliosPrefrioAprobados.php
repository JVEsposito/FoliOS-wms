<?php

namespace Tests\Concerns;

use App\Enums\CondicionTermicaFolio;
use App\Enums\EstadoOperacionalFolio;
use App\Enums\HabilitacionAlmacenamientoFolio;
use App\Enums\TipoBulto;
use App\Models\Folio;
use App\Models\PosicionTunelPrefrio;
use App\Models\ProcesoPrefrio;
use App\Models\ProcesoPrefrioFolio;
use App\Models\Temporada;
use App\Models\TunelPrefrio;
use App\Models\User;
use Illuminate\Support\Str;

trait PreparaFoliosPrefrioAprobados
{
    /**
     * Dos pallets con prefrío aprobado y retirados del túnel en $terminoPrefrio, sin ubicar en cámara.
     *
     * @return array<int, Folio>
     */
    protected function foliosAprobados(
        User $usuario,
        Temporada $temporada,
        \DateTimeInterface $terminoPrefrio,
    ): array {
        $tunel = TunelPrefrio::create([
            'codigo' => 'TUN-DIRECTO',
            'nombre' => 'Túnel salida directa',
            'capacidad_posiciones' => 2,
            'setpoint_habitual' => -1.5,
            'estado_administrativo' => 'activo',
            'estado_tecnico' => 'operativo',
            'version_configuracion' => 1,
            'creado_por_user_id' => $usuario->id,
        ]);
        $posiciones = collect([1, 2])->map(fn (int $numero) => PosicionTunelPrefrio::create([
            'tunel_prefrio_id' => $tunel->id,
            'numero' => $numero,
            'etiqueta' => "TUN-DIRECTO-P{$numero}",
            'activa' => true,
        ]));
        $proceso = ProcesoPrefrio::create([
            'temporada_id' => $temporada->id,
            'codigo' => 'PFR-DIRECTO',
            'operacion_id' => (string) Str::uuid(),
            'payload_hash' => hash('sha256', 'prefrio-directo'),
            'tunel_prefrio_id' => $tunel->id,
            'estado' => 'aprobado',
            'setpoint' => -1.5,
            'version' => 5,
            'creado_por_user_id' => $usuario->id,
            'iniciado_por_user_id' => $usuario->id,
            'finalizado_por_user_id' => $usuario->id,
            'iniciado_at' => now()->subHours(10),
            'pendiente_verificacion_at' => $terminoPrefrio,
            'finalizado_at' => $terminoPrefrio,
        ]);

        return collect([1, 2])->map(function (int $numero) use (
            $usuario,
            $temporada,
            $terminoPrefrio,
            $proceso,
            $posiciones,
        ): Folio {
            $folio = Folio::create([
                'temporada_id' => $temporada->id,
                'numero_folio' => "PAL-DIRECTO-00{$numero}",
                'tipo_bulto' => TipoBulto::Pallet,
                'estado_operacional' => EstadoOperacionalFolio::PendientePrefrio,
                'condicion_termica' => CondicionTermicaFolio::PrefrioAprobado,
                'habilitacion_almacenamiento' => HabilitacionAlmacenamientoFolio::Habilitado,
                'habilitado_almacenamiento_at' => $terminoPrefrio,
                'habilitado_almacenamiento_por_user_id' => $usuario->id,
                'fecha_ingreso' => now()->subDay()->addMinutes($numero),
                'activo' => true,
                'variedad' => 'Hayward',
                'calibre' => '42',
                'marca' => 'MACE',
            ]);
            ProcesoPrefrioFolio::create([
                'proceso_prefrio_id' => $proceso->id,
                'folio_id' => $folio->id,
                'posicion_tunel_prefrio_id' => $posiciones[$numero - 1]->id,
                'estado' => 'aprobado',
                'temperatura_inicial' => 8.5,
                'temperatura_final' => -0.5,
                'cargado_at' => now()->subHours(10),
                'retirado_at' => $terminoPrefrio,
                'cargado_por_user_id' => $usuario->id,
                'retirado_por_user_id' => $usuario->id,
            ]);

            return $folio;
        })->all();
    }
}

<?php

namespace App\Console\Commands;

final class AsignarTemaStitch extends AsignarTemaExclusivo
{
    protected $signature = 'oficina:tema-stitch'.self::OPCIONES;

    protected $description = 'Asigna Stitch exclusivamente a las cuentas indicadas, conservando los demás temas';

    protected string $clave = 'personal-stitch';
}

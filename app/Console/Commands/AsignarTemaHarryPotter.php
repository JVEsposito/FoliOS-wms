<?php

namespace App\Console\Commands;

final class AsignarTemaHarryPotter extends AsignarTemaExclusivo
{
    protected $signature = 'oficina:tema-harry-potter'.self::OPCIONES;

    protected $description = 'Asigna Harry Potter exclusivamente a las cuentas indicadas, conservando los demás temas';

    protected string $clave = 'personal-harry-potter';
}

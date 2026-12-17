<?php

namespace App\Console\Commands;

final class AsignarTemaSlytherin extends AsignarTemaExclusivo
{
    protected $signature = 'oficina:tema-slytherin'.self::OPCIONES;

    protected $description = 'Asigna Slytherin exclusivamente a las cuentas indicadas, conservando los demás temas';

    protected string $clave = 'personal-slytherin';
}

<?php

namespace App\Services\EtiquetasCaja;

use Illuminate\Support\Str;

/** Número de región de cada provincia de Chile (división vigente, con Ñuble como 16). */
final class ProvinciasChile
{
    private const REGIONES = [
        '1' => ['Iquique', 'Tamarugal'],
        '2' => ['Antofagasta', 'El Loa', 'Tocopilla'],
        '3' => ['Copiapó', 'Chañaral', 'Huasco'],
        '4' => ['Elqui', 'Choapa', 'Limarí'],
        '5' => ['Valparaíso', 'Isla de Pascua', 'Los Andes', 'Petorca', 'Quillota', 'San Antonio', 'San Felipe de Aconcagua', 'Marga Marga'],
        '6' => ['Cachapoal', 'Cardenal Caro', 'Colchagua'],
        '7' => ['Talca', 'Cauquenes', 'Curicó', 'Linares'],
        '8' => ['Concepción', 'Arauco', 'Biobío'],
        '9' => ['Cautín', 'Malleco'],
        '10' => ['Llanquihue', 'Chiloé', 'Osorno', 'Palena'],
        '11' => ['Coyhaique', 'Aysén', 'Capitán Prat', 'General Carrera'],
        '12' => ['Magallanes', 'Antártica Chilena', 'Tierra del Fuego', 'Última Esperanza'],
        '13' => ['Santiago', 'Cordillera', 'Chacabuco', 'Maipo', 'Melipilla', 'Talagante'],
        '14' => ['Valdivia', 'Ranco'],
        '15' => ['Arica', 'Parinacota'],
        '16' => ['Diguillín', 'Itata', 'Punilla'],
    ];

    /** @return string número de región, o vacío si la provincia no se reconoce */
    public static function region(?string $provincia): string
    {
        $buscada = self::normalizar($provincia);
        if ($buscada === '') {
            return '';
        }
        foreach (self::REGIONES as $region => $provincias) {
            foreach ($provincias as $nombre) {
                if (self::normalizar($nombre) === $buscada) {
                    return (string) $region;
                }
            }
        }

        return '';
    }

    private static function normalizar(?string $texto): string
    {
        return Str::of((string) $texto)->ascii()->lower()->squish()->toString();
    }
}

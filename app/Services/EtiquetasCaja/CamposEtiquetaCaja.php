<?php

namespace App\Services\EtiquetasCaja;

/** Contrato de campos de la etiqueta de caja: todos se pueden editar antes de imprimir. */
final class CamposEtiquetaCaja
{
    public const CAMPOS = [
        'especie', 'variedad', 'categoria', 'calibre', 'lote', 'fecha_embalaje', 'hora', 'prc', 'codigo_linea', 'marca',
        'csp', 'comuna_planta', 'provincia_planta', 'region_planta', 'predio', 'csg', 'comuna_productor',
        'provincia_productor', 'region_productor', 'ggn', 'embalaje', 'peso_neto', 'cse', 'exportador', 'origen', 'codigo',
    ];

    /** Campos donde manda la plantilla; «guardar como valores por defecto» escribe solo estos. */
    public const CAMPOS_PLANTILLA = [
        'especie', 'hora', 'codigo_linea', 'csp', 'comuna_planta', 'provincia_planta', 'region_planta', 'cse', 'exportador', 'origen',
    ];

    public const ETIQUETAS = [
        'especie' => 'Especie', 'variedad' => 'Variedad', 'categoria' => 'Categoría', 'calibre' => 'Calibre',
        'lote' => 'Lote', 'fecha_embalaje' => 'Fecha de embalaje', 'hora' => 'Hora', 'prc' => 'PRC',
        'codigo_linea' => 'Código de línea', 'marca' => 'Marca', 'csp' => 'CSP planta', 'comuna_planta' => 'Comuna planta',
        'provincia_planta' => 'Provincia planta', 'region_planta' => 'Región planta', 'predio' => 'Predio / sector',
        'csg' => 'CSG', 'comuna_productor' => 'Comuna productor', 'provincia_productor' => 'Provincia productor',
        'region_productor' => 'Región productor', 'ggn' => 'GGN', 'embalaje' => 'Embalaje (EMB)', 'peso_neto' => 'Peso neto',
        'cse' => 'CSE exportador', 'exportador' => 'Exportador', 'origen' => 'Texto de origen', 'codigo' => 'Código (barras y DataMatrix)',
    ];

    /** @return array<string, string> solo los campos fijos de una plantilla */
    public static function completarPlantilla(array $valores): array
    {
        return array_intersect_key(self::completar($valores), array_flip(self::CAMPOS_PLANTILLA));
    }

    /** @return array<string, string> todas las claves, vacías si no vienen */
    public static function completar(array $campos): array
    {
        $resultado = [];
        foreach (self::CAMPOS as $clave) {
            $resultado[$clave] = trim((string) ($campos[$clave] ?? ''));
        }

        return $resultado;
    }
}

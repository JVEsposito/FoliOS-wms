<?php

return [
    /*
    | Lote de materia prima y proceso de packing obligatorios en cada línea de la
    | composición al validar un pallet (salvo rechazos). Se activa después de instalar
    | en las PDA el APK que los solicita: las versiones anteriores no los envían.
    */
    'exigir_lote_proceso' => filter_var(
        env('WMS_VALIDACION_EXIGE_LOTE_PROCESO', false),
        FILTER_VALIDATE_BOOL,
    ),

    /*
    | Calcular y guardar de antemano cada combinación artículo × origen del catálogo. Las
    | reglas del servidor ya no la necesitan (la combinación se guarda cuando un pallet la
    | usa), pero las APK anteriores a la regla-v1 descargan esos pares para ofrecer
    | productos. Apágala solo cuando todas las PDA y tablets tengan la APK con regla-v1:
    | desde ahí, un calibre o una marca nueva escribe cientos de filas en vez de cientos de
    | miles. Ver docs/MODULO_VALIDACION.md.
    */
    'pares_precalculados' => filter_var(
        env('WMS_VALIDACION_PARES_PRECALCULADOS', true),
        FILTER_VALIDATE_BOOL,
    ),
];

<?php

/*
|--------------------------------------------------------------------------
| Comex
|--------------------------------------------------------------------------
|
| Comercio exterior: el expediente de cada embarque (documentos, respaldos y
| packing list). Lee los embarques de la operación y escribe solo en su
| propio esquema (conexión «comex»). La operación no conoce a Comex. Ver
| docs/COMEX.md.
|
*/

return [

    'aprobador_distinto' => env('COMEX_APROBADOR_DISTINTO', true),

    // Identidad estable: Migrator cambia temporalmente database.default al usar --database.
    'conexion_operacion' => env('DB_CONNECTION', 'mysql'),

    // Conexión por la que Comex lee la operación: la misma sesión de solo lectura de Finanzas.
    'conexion_lectura' => env('COMEX_CONEXION_LECTURA', 'operacion_lectura'),

    // Un embarque con documentos de antes de la salida pendientes se marca urgente cuando
    // faltan estos días o menos para su fecha programada.
    'dias_alerta' => (int) env('COMEX_DIAS_ALERTA', 2),

    // Respaldos: PDF, JPG, PNG o WebP de hasta este tamaño.
    'bytes_maximos_archivo' => 10 * 1024 * 1024,

    // Rango máximo del panel, en días.
    'dias_maximos_panel' => 93,

    // Base de itinerarios: lectura de PDF con la conexión Anthropic de Oficina. La lectura
    // de un cuadro de temporada completo tarda alrededor de un minuto.
    'itinerarios' => [
        'tokens_lectura' => (int) env('COMEX_ITINERARIOS_TOKENS', 16000),
        'segundos_lectura' => (int) env('COMEX_ITINERARIOS_SEGUNDOS', 150),
        // Modelo para la búsqueda en línea; vacío usa el del asistente. Un modelo mayor busca mejor.
        'modelo_en_linea' => env('COMEX_ITINERARIOS_MODELO_EN_LINEA'),
        // Recepción por correo (docs/COMEX.md, «Itinerarios por correo»). Sin token, la ruta no existe.
        'correo' => [
            'token' => env('COMEX_ITINERARIOS_CORREO_TOKEN'),
            // Correo del usuario de FoliOS a cuyo nombre quedan las fuentes; debe gestionar Comex comercial.
            'usuario' => env('COMEX_ITINERARIOS_CORREO_USUARIO'),
            // Direcciones o dominios (@forwarder.cl) aceptados, separados por coma. Vacío: cualquiera.
            'remitentes' => array_values(array_filter(array_map('trim', explode(',', (string) env('COMEX_ITINERARIOS_CORREO_REMITENTES', ''))))),
            'adjuntos_por_correo' => (int) env('COMEX_ITINERARIOS_CORREO_ADJUNTOS', 10),
        ],
        // Horarios por API de las navieras (DCSA Commercial Schedules). Cada conexión:
        // {"nombre":"Hapag-Lloyd","url":"https://.../v1","encabezado":"X-API-Key","clave":"…","extra":{}}.
        'navieras_api' => [
            'conexiones' => json_decode((string) env('COMEX_NAVIERAS_API', '[]'), true) ?: [],
            'puertos' => array_values(array_filter(array_map('trim', explode(',', (string) env('COMEX_NAVIERAS_API_PUERTOS', 'CLSAI,CLVAP,CLSVE'))))),
            'dias' => (int) env('COMEX_NAVIERAS_API_DIAS', 60),
            // Usuario de FoliOS a cuyo nombre se publican (gestiona Comex comercial).
            'usuario' => env('COMEX_NAVIERAS_API_USUARIO'),
        ],
    ],

];

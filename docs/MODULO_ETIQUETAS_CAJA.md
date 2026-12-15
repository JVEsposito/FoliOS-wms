# Etiquetas de caja (Zebra/Bixolon)

Imprime las etiquetas de caja del exportador a partir de un folio PT: una etiqueta por línea de su composición (CSG, calibre, fecha de embalaje y lote). Sirve para reembalajes, cambios de formato o cajas que deben reetiquetarse sin perder la trazabilidad original.

## Datos

Cada etiqueta parte precargada y **todos sus campos se pueden editar** antes de imprimir: GGN, calibre, embalaje, código, etc. Corregir la etiqueta **no corrige el folio**: para eso existe la corrección de validación. El trabajo guarda tres cosas: lo impreso, lo que traía el folio (`originales`) y la lista de campos corregidos.

| Campo | Valor inicial |
| --- | --- |
| Variedad, categoría, calibre, predio, CSG, marca | línea de la composición del folio |
| Lote, PRC | lote MP y proceso de packing de la línea |
| Fecha de embalaje | fecha de la línea (dd/mm/aa) |
| GGN | lote MP de la línea, en la misma temporada |
| Comuna y provincia del productor | última orden de proceso MP del CSG |
| Región | según la provincia |
| Embalaje y peso neto | código externo y kilos por caja del envase |
| Código (barras Code 128 y DataMatrix) | número del folio |
| Especie, hora, código de línea, CSP/comuna/provincia/región de la planta, CSE, exportador, texto de origen | plantilla |

**Precedencia entre plantilla y folio:**
- En los campos fijos (la última fila de la tabla) manda la plantilla. Si la plantilla deja la especie vacía, se usa la del folio.
- En los demás campos manda el folio. Si el folio no trae un dato, se usa el de la plantilla.

## Plantillas

La migración crea la plantilla **CAJA-EXPORTACION** con estos valores:
- `PRODUCE OF CHILE / PRODUCTO DE CHILE`;
- `CHERRIES/CEREZAS`;
- el CSP de `PLANTA_CSP`.

Para cada exportador conviene crear su propia plantilla, por ejemplo LA-AGUADA con su CSE y razón social. Al imprimir, un administrador o supervisor de frío puede marcar **guardar como valores por defecto**. Con eso, los campos fijos de la primera etiqueta pasan a ser los de la plantilla.

El diseño se define en código, no en la plantilla. El único disponible hoy es `caja_exportacion`: 100 × 50 mm, con categoría invertida, calibre grande, DataMatrix y bloques de productor, planta y exportador. Antes de producir etiquetas, prueba una impresión real y revisa:
- los márgenes;
- que se lean el código de barras y el DataMatrix con la PDA;
- que los textos no se monten.

## Impresión

- Se usan los perfiles de impresora de Materiales con lenguaje ZPL. Bixolon usa la emulación ZPL (`bpl-z`).
- El diseño se escala al tamaño del perfil. En un perfil vertical (rollo de 50 mm) se gira 90°.
- Cada línea sale como un bloque `^XA … ^PQn ^XZ`, donde `n` es la cantidad de cajas.
- Límites: hasta 500 etiquetas por línea, 50 líneas y 1.000 etiquetas por trabajo.
- En la tablet se envía por IP al puerto RAW de la impresora. En Oficina se descarga el `.zpl`.
- No hay PDF en esta versión.

## Reglas

- Solo se pueden etiquetar los folios activos de la temporada activa que admite Etiquetas PT. Un folio bloqueado se puede etiquetar, y su estado no cambia.
- Si el folio cambió entre que se abrió y se imprimió (reembalaje o corrección), la API responde 409. Hay que actualizar las etiquetas.
- **Reimpresión:** si una línea con el mismo origen (CSG, calibre, variedad, fecha, lote y embalaje) ya se imprimió con la misma plantilla, se pide un motivo.
- Reintentar con el mismo `operacion_id` devuelve el mismo trabajo y el mismo ZPL. Si el contenido es distinto, la API responde 409.
- El historial registra la **generación** de las etiquetas, no confirma que se hayan impreso físicamente.

## Permisos

- Imprimir y consultar: `imprimir-etiquetas-pt`, los mismos usuarios de Etiquetas PT.
- Crear y editar plantillas, o guardar valores por defecto: `gestionar-plantillas-etiqueta-caja`, para administración y supervisión de frío. La capacidad de Oficina es `puede_gestionar_plantillas_etiqueta_caja`.

## API

```text
GET  /api/etiquetas-caja/plantillas                          plantillas y definición de campos
POST /api/etiquetas-caja/plantillas                          {codigo, nombre, cliente_id?, activo?, valores{campos fijos}}
PUT  /api/etiquetas-caja/plantillas/{plantilla}
GET  /api/etiquetas-caja/folios?folio=700006795               búsqueda exacta en la temporada activa
GET  /api/etiquetas-caja/folios/{folio}/borrador?plantilla_id=
POST /api/etiquetas-caja/impresiones                         {operacion_id, folio_id, version, plantilla_id, perfil_id,
                                                              motivo_reimpresion?, guardar_valores_plantilla?,
                                                              etiquetas: [{indice, cantidad, campos{…}}]} → {data, zpl}
GET  /api/etiquetas-caja/impresiones?folio_id=               últimos 50 trabajos
GET  /api/etiquetas-caja/impresiones/{impresion}/zpl         descarga del .zpl
```

## Despliegue

Ejecutar `php artisan migrate --force` y `php artisan optimize:clear`. La migración crea dos tablas y la plantilla base. Este PR no requiere APK nueva.

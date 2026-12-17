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

- **Oficina: NiceLabel (.nlbl), como en Bodega.** Es el archivo por defecto. Se abre en NiceLabel o ZebraDesigner y se imprime con el driver de la impresora del perfil (Zebra ZT231 o Bixolon SLP-TX400).
  - Cada línea del folio es un **formato** y la cantidad va en su nombre (`Linea-1-CSG-116078-XLD-60-etiquetas`); al imprimir se indica esa cantidad. Así no se crean cientos de formatos.
  - Los textos son editables en NiceLabel y el Code 128 es nativo.
  - El **DataMatrix** (ECC 200, de 10×10 a 26×26) lo calcula FoliOS y se dibuja con rectángulos, como el logo Agrorosario de Bodega. Su lectura está verificada con un lector independiente.
  - El documento es apaisado (100 × 50 mm). Antes de la primera impresión, revisa la orientación y el papel en las propiedades del documento o de la impresora.
- **ZPL** sigue disponible en el selector y en el historial (`?formato=zpl`).
- **Perfiles:** NiceLabel acepta cualquier perfil activo. La tablet solo ofrece perfiles ZPL o BPL-Z para la impresión por IP.

### ZPL

- Se usan los perfiles de impresora de Materiales con lenguaje ZPL. Bixolon usa la emulación ZPL (`bpl-z`).
- El diseño se escala al tamaño del perfil. En un perfil vertical (rollo de 50 mm) se gira 90°.
- Cada línea sale como un bloque `^XA … ^PQn ^XZ`, donde `n` es la cantidad de cajas.
- Límites: hasta 500 etiquetas por línea, 50 líneas y 1.000 etiquetas por trabajo.
- En la tablet se envía por IP al puerto RAW de la impresora. En Oficina se descarga el `.zpl` si se elige ZPL en el selector.
- No hay PDF en esta versión.

## Oficina

**Frigorífico › Etiquetas de caja** (`/oficina/frigorifico/etiquetas-caja`). También acepta `?folio=` en la dirección.

1. Escribe el folio y elige la plantilla y la impresora.
2. Aparece una tarjeta por cada línea, con su vista previa, la cantidad (por defecto, las cajas de la línea) y los 26 campos editables. Un campo corregido se marca en ámbar; **Restaurar valores del folio** deshace las correcciones de esa línea.
3. **Generar ZPL** descarga `etiquetas-caja-{folio}.zpl` para enviarlo a la impresora. Si la línea ya se imprimió, pide un motivo. Si el folio cambió, ofrece **Actualizar etiquetas** y conserva lo corregido.
4. El historial del folio indica quién generó, cuántas etiquetas y qué se corrigió. Permite volver a descargar el ZPL de cualquier generación.

Si cambias de plantilla, las correcciones ya hechas se conservan. Quien puede gestionar plantillas ve **Plantillas** (crear y editar los datos fijos) y la opción **Guardar los datos fijos como valores por defecto**.

La vista previa es aproximada. El código de barras y el DataMatrix reales los dibuja la impresora.

## Tablet y PDA

El módulo **Etiquetas de caja** (`etiquetas_caja`) aparece a quienes pueden imprimir Etiquetas PT, es decir, con Validación o Repaletizaje. Está en tablet y en la variante PDA.

1. **Impresora:** IP, puerto RAW (9100) y perfil ZPL. Se guarda por dispositivo y se puede probar la conexión.
2. **Folio y plantilla:** se escribe el folio y se elige la plantilla. Cada línea muestra su resumen y permite elegir cuántas etiquetas imprimir o excluir la línea. **Editar datos** abre los 26 campos; los corregidos se marcan en ámbar.
3. **Imprimir N etiquetas:** genera el trabajo y envía el ZPL por IP. Después se informa al servidor si el envío llegó (`enviado`) o no (`fallido`, con el mensaje). El historial muestra **NO LLEGÓ A LA IMPRESORA** cuando falló.
   - Si el servidor pide un motivo de reimpresión, aparece el campo para escribirlo.
   - Si el folio cambió, se recarga conservando las correcciones.

La impresión IP requiere la APK con el módulo nativo de impresora, el mismo de Materiales.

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
GET  /api/etiquetas-caja/perfiles                            perfiles de impresora ZPL activos
POST /api/etiquetas-caja/vista-previa                        {diseno, campos} → elementos del diseño en mm
POST /api/etiquetas-caja/plantillas                          {codigo, nombre, cliente_id?, activo?, valores{campos fijos}}
PUT  /api/etiquetas-caja/plantillas/{plantilla}
GET  /api/etiquetas-caja/folios?folio=700006795               búsqueda exacta en la temporada activa
GET  /api/etiquetas-caja/folios/{folio}/borrador?plantilla_id=
POST /api/etiquetas-caja/impresiones                         {operacion_id, folio_id, version, plantilla_id, perfil_id,
                                                              motivo_reimpresion?, guardar_valores_plantilla?,
                                                              etiquetas: [{indice, cantidad, campos{…}}]} → {data, zpl}
GET  /api/etiquetas-caja/impresiones?folio_id=               últimos 50 trabajos
GET  /api/etiquetas-caja/impresiones/{impresion}/archivo?formato=nlbl|zpl   descarga en NiceLabel o ZPL
GET  /api/etiquetas-caja/impresiones/{impresion}/zpl         descarga del .zpl
POST /api/etiquetas-caja/impresiones/{impresion}/resultado   {resultado: enviado|fallido, mensaje?} (tablet)
```

## Despliegue

Ejecutar `php artisan migrate --force`, `npm run build` y `php artisan optimize:clear`. La migración crea dos tablas y la plantilla base. Oficina no requiere APK nueva. La tablet y la PDA necesitan la actualización de la app (APK/OTA) para mostrar el módulo.

# Recepción de fruta embalada de otras plantas

La recepción incorpora los pallets externos al inventario desde **Frigorífico → Recepción de fruta embalada**. Cada folio conserva planta de origen, guía, folio original, fecha de proceso, cajas, temperatura y condición SAG. No requiere registrarlo además en Validación de pallets.

## Preparación

- El cliente debe estar activo y vinculado al catálogo de la temporada en **Administración → Maestros de temporada**, con sus CSG, variedades y envases habilitados.
- La planta remitente debe estar activa en **Administración → Plantas y umbrales de prefrío**. Allí se configuran también los umbrales térmicos autorizados por especie.
- El operador y el validador deben tener acceso al módulo.

La pantalla indica si falta temporada activa, clientes, plantas o validadores. Las opciones del encabezado se cargan sin esperar al catálogo completo de Validación. Al elegir cliente se consultan sus CSG; al elegir un CSG se consultan sus productos autorizados. Si una consulta falla se conserva el encabezado y se puede reintentar con **Actualizar**.

## Recibir un camión

1. Pulsar **Nueva recepción** y completar cliente, planta de origen, guía, servicio, turno, validador, fecha y hora, chofer y patentes.
2. Indicar si llega con prefrío y la condición SAG del encabezado.
3. Pulsar **Agregar pallet**. Escribir el folio de origen, elegir CSG, especie, variedad, embalaje y calibre; completar cajas, fecha de proceso y temperatura de pulpa. Repetir por cada pallet o saldo.
4. Pulsar **Guardar borrador**. Este paso conserva la captura, sin crear inventario.
5. Revisar y pulsar **Aceptar e ingresar al inventario**. Se crean los folios con origen `recepcion_externa`; no se necesita una validación adicional como entrega de paletizado.
6. Descargar **RRFE-01** y las etiquetas que correspondan. Si el número de origen ya existe, se asigna uno interno y se conserva la referencia original; la etiqueta interna queda pendiente hasta imprimirla.

La recepción aplica el prefrío declarado y la temperatura según los umbrales existentes. Los pallets que requieren prefrío quedan pendientes; los habilitados pueden continuar a ubicación. Las reglas térmicas, de anulación y los documentos están descritos en [el contrato de aceptación](RECEPCION_EMBALADA_CONTRATO_PR1.md) y [la documentación de documentos](RECEPCION_EMBALADA_DOCUMENTOS.md).

## Cambio de diciembre de 2026

- La captura de Oficina usa `GET /api/recepciones-fruta-embalada/catalogo-pt?formato=captura-v1&cliente_id=…`, agregando `origen_validacion_id` para los productos de un CSG.
- El servidor usa la misma regla comercial que el guardado y la aceptación, sin depender de combinaciones precalculadas para productos normalizados. Los legados siguen requiriendo su par explícito.
- Se admiten los CSG de todos los catálogos activos vinculados al mismo cliente global; cada producto mantiene el control del cliente de su origen.
- Las respuestas atrasadas de otra selección o sesión se descartan. Los productos ya consultados se reutilizan mientras se captura ese cliente.
- La API anterior de catálogo completo se conserva para las aplicaciones instaladas.

Despliegue: actualizar el código y recompilar con `npm run build` dentro del procedimiento habitual del servidor. Este cambio no incluye migraciones ni cambios de la aplicación móvil.

# Oficina de consultas

La ruta `/oficina/consultas` centraliza búsquedas de folios, lotes de materia
prima, productores CSG y recepciones de romana sin limitar los resultados a la
temporada activa.

## Trazabilidad de un folio

En Búsqueda operacional, «Ver trazabilidad» incluye los eventos del folio en
Cargas: asignación, retiro o reemplazo, envío al andén, carguío, deshacer carguío
y despacho. También se muestran las salidas desde Prefrío que no generaron un
movimiento de cámara y las regularizaciones administrativas.

El despacho muestra carga, responsable, patente, conductor y los documentos
registrados: guía, orden de embarque, booking, contenedor, destino, puerto,
SPS, DUS y sello SAG. La línea de tiempo usa la hora real de salida y muestra
aparte cuándo se registró en FoliOS. El cierre se incorpora una sola vez por
evento de despacho del folio; no se atribuye una salida por haber estado
asignado a una carga que después lo retiró. Se conserva el historial de otras
cargas del mismo folio y se usa el respaldo del cierre correspondiente.

La consulta lee los registros existentes: los despachos anteriores aparecen
sin migraciones ni reconstrucción del historial.

## Consulta SAG

La integración se ejecuta desde Laravel contra el buscador público del Sistema
de Registro Agrícola del SAG. El navegador nunca consulta el sitio externo de
forma directa.

- Pueden consultar administradores, supervisores de frío y digitadores de
  materia prima.
- Cada intento queda auditado con usuario, búsqueda, resultado y duración.
- Solo se guardan los datos estructurados del resultado; no se almacena el HTML.
- Un CSG encontrado se crea o actualiza en `productores_csg`.
- Un productor nuevo queda `pendiente_cliente`; la consulta no lo activa en el
  catálogo de una temporada.
- Si ya existe el mismo código en `csg_validacion`, se enlaza al productor sin
  modificar su estado `activo`.
- Solo administradores y supervisores de frío pueden asociar un productor a un
  cliente.
- Si SAG no está disponible o cambia el formato de respuesta, se responde con
  HTTP 503, se audita el error y no se crean ni modifican productores.

La ruta externa y los campos del formulario están encapsulados en
`ServicioConsultaSag` para que un cambio futuro del sitio público se corrija en
un único lugar.

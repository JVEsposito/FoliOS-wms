# Transferencia de folios PT entre clientes

Algunos clientes le compran cajas a otro cliente sin que la fruta salga de la planta. La
transferencia cambia el **dueño comercial** de folios completos de producto terminado. El folio
sigue en la misma cámara y posición y mantiene su número y su trazabilidad de origen.

Oficina: **Frigorífico › Despacho › Transferencias entre clientes**
(`/oficina/frigorifico/transferencias-clientes`).

## Reglas

- Solo se transfieren **folios completos**, ya sean pallets o saldos. No se transfieren cajas
  sueltas. Para traspasar parte de un pallet, primero se separa.
- Pueden transferir el **Administrador** y el **Despachador**, es decir quienes resuelven
  comercialmente cargas (`AlcanceOperacionalUsuario::puedeResolverComercialmenteCarga`). Quien
  consulta el catálogo de cargas puede ver el historial.
- El vendedor y el comprador deben ser clientes distintos, y el comprador debe estar activo.
- Cada folio debe:
  - existir y pertenecer a la temporada activa;
  - ser un pallet o un saldo;
  - estar activo;
  - no estar reservado en una carga;
  - pertenecer al vendedor.
- La lista es todo o nada: si un folio se rechaza, no se transfiere ninguno. «Revisar folios»
  (`POST /api/transferencias-cliente-pt/revisar`) muestra los rechazos sin cambiar nada.
- Se transfieren como máximo 100 folios por operación.
- La operación es idempotente por `operacion_id`. Un reintento con el mismo contenido devuelve
  la misma transferencia; el mismo UUID con otro contenido da 409.
- Las transferencias no se anulan ni se borran. Un error se corrige con una transferencia inversa.

## ¿Quién es el dueño de un folio?

| Dato | Efecto de la transferencia |
| --- | --- |
| `folios.exportadora` | Pasa a ser el nombre del comprador. Portal de clientes, existencias y reportes lo leen. |
| `folios.cliente_comercial_id` | Pasa a ser el comprador. Cuando existe, prevalece sobre cualquier alias. |
| `trazabilidad_folio_origenes.cliente_id` | **No cambia.** Es el dueño del lote de materia prima. |

Para reconocer al vendedor, si el folio ya tiene `cliente_comercial_id` debe coincidir con él.
Si no lo tiene, la exportadora normalizada debe estar entre los nombres del cliente: nombre,
código, cliente de validación y alias (`AlcancePortalCliente::nombresExportadora`).

## Cobro

El comprador asume el cobro de almacenaje, **incluido lo ya devengado** por el vendedor, porque
así se acuerda la compra. Finanzas (`FolioLeido`) usa `cliente_comercial_id` antes que el cliente
del lote, así que todos los días de almacenaje se facturan al comprador.

## Registro

- Cada transferencia guarda en `transferencias_cliente_pt`:
  - un código correlativo `TCL-000001` (secuencia `transferencias_cliente_pt`);
  - el vendedor y el comprador;
  - el motivo (obligatorio, de 10 a 500 caracteres) y una referencia opcional;
  - la cantidad de folios, las cajas y el responsable.
- Cada folio deja una línea en `transferencia_cliente_pt_folios` con la exportadora y el cliente
  comercial que tenía antes.
- El expediente del folio muestra el evento «Transferido a …» con el motivo.

## API

| Método | Ruta | Uso |
| --- | --- | --- |
| GET | `/api/transferencias-cliente-pt` | Historial (filtros `cliente_id`, `folio`, `pagina`) y `permisos.transferir`. |
| GET | `/api/transferencias-cliente-pt/opciones` | Clientes activos y máximo de folios. |
| POST | `/api/transferencias-cliente-pt/revisar` | Revisión sin efectos: `{folios, errores}`. |
| POST | `/api/transferencias-cliente-pt` | Transfiere. Responde 201, o 200 en un reintento idempotente. Si hay rechazos responde 422 con `errores[]`. |

Códigos de rechazo por folio:

- `no_existe`
- `temporada_no_coincide`
- `tipo_bulto_no_permitido`
- `inactivo`
- `en_carga`
- `no_es_del_vendedor`

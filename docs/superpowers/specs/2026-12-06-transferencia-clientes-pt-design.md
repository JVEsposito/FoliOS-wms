# Transferencia de folios PT entre clientes

Fecha: 2026-12-06 · Estado: aprobado por L.K.S.

## Intención

Un cliente le compra a otro cajas que ya están en la planta. Frigorífico necesita traspasar esos
folios del vendedor al comprador sin moverlos ni perder su trazabilidad.

## Decidido por L.K.S.

- Siempre folios completos (pallet o saldo); nunca cajas sueltas.
- El comprador asume también el almacenaje ya devengado: Finanzas cobra al cliente actual, sin
  corte por fecha.
- Enfoque A: módulo propio en Frigorífico (no el cambio de atributos PT de administración).
- Lo opera el despachador (y administración): `puedeResolverComercialmenteCarga`.

## Diseño

- Oficina › Frigorífico › **Transferencias entre clientes**: vendedor y comprador del catálogo de
  clientes, folios escaneados o pegados (hasta 100), motivo obligatorio (10–500) y referencia
  opcional (factura/acuerdo). «Revisar» muestra cada folio con su cliente, ubicación y cajas, y los
  rechazos; «Transferir» confirma.
- Registro `transferencias_cliente_pt` (código `TCL-000001`, temporada, vendedor, comprador,
  motivo, referencia, usuario, fecha, folios y cajas) con su detalle por folio (exportadora y cliente
  comercial anteriores).
- En cada folio: `exportadora` = nombre del comprador y nuevo `cliente_comercial_id` = comprador.
  No cambian número, ubicación, composición, CSG, lote de origen ni el cliente por línea de la
  trazabilidad (que identifica al dueño del lote de materia prima).
- Finanzas (`FolioLeido`) usa primero `cliente_comercial_id`; el portal de clientes y los informes ya
  leen `exportadora`, que queda con el comprador.
- Rechazos por folio (toda la operación, sin cambios): no existe, otra temporada, no es pallet o
  saldo, inactivo/despachado/bloqueado (p. ej. en partida nacional), reservado en una carga, o no es
  del vendedor (cliente comercial del vendedor, o sin cliente comercial y exportadora reconocida como
  del vendedor por sus nombres, alias y nombres de Validación).
- Idempotente por `operacion_id`. Trazabilidad del folio: «Transferido a <comprador>» con vendedor,
  motivo, referencia y responsable.

## Mis decisiones (revisables)

- No se puede transferir un folio asignado a una carga: primero se quita de la carga del vendedor.
- Sin anulación por ahora: una transferencia equivocada se corrige con otra en sentido inverso.

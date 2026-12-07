# Devolver una partida de Despacho nacional

Fecha: 2026-12-04 · Estado: aprobado por L.K.S.

## Intención

Una partida separada para mercado nacional a veces no sale (se reclasifica, el cliente nacional no la
toma). Hoy no hay vuelta atrás: la separación no se puede anular y las cajas quedan bloqueadas. Se
necesita **devolver** la partida a la operación de exportación, con **motivo**, antes de despacharla.

## Decidido por L.K.S.

- Solo partidas **pendientes** (sin despacho). El retorno de un despacho nacional ya salido queda fuera.
- **Folio agotado** (la separación tomó el folio completo): las cajas vuelven con el **número original**.
- **Quedaban cajas del original en planta** (separación parcial): las cajas vuelven como **folio nuevo**;
  no se juntan con el original. El número nuevo lo **ingresa quien devuelve** (etiqueta de planta),
  FoliOS valida que no exista en la temporada.

## Enfoques

| Enfoque | Resultado |
|---|---|
| Unir de vuelta con el original (REPA de consolidación) | Descartado por L.K.S.: el original no se toca si aún tiene cajas |
| Anular la división original | Descartado: la anulación existente lo impide con partida nacional y falla si el original cambió |
| **Reactivar (completa) o cambio de folio del MN a un número nuevo (parcial)** | **Elegido** |

## Diseño

- `POST /api/despacho-nacional-pt/partidas/{partida}/devolver` con `operacion_id`, `motivo`
  (10–500) y `numero_folio` (obligatorio solo si la separación fue parcial). Mismo permiso que separar
  (`gestionar-cargas`). Idempotente por `operacion_id` + hash.
- **Completa** (`folio_id = folio_origen_id`): el mismo folio vuelve activo, `pendiente_ubicacion` (o
  `pendiente_prefrio` si su condición térmica lo es) y habilitado según su condición térmica.
- **Parcial**: REPA `cambio_folio` del `MN-…` al número indicado (hereda composición, CSG, fecha de
  proceso y condición térmica; el MN queda consumido). El original no se toca.
- En ambos: entra a la **bandeja de reingreso a cámara** con origen nuevo `devolucion_nacional`
  («Devuelta de mercado nacional»), que programa la tarea de ubicación; Existencias SAG se sincroniza.
- La partida queda **devuelta**: `devuelta_at`, `devuelta_por_user_id`, `motivo_devolucion`,
  `operacion_devolucion_id`, `folio_devuelto_id`. Sale de pendientes; la bandeja ofrece el filtro
  «Devueltas».
- Rechazos: partida ya despachada o devuelta con otra operación; otra temporada; el folio de la partida
  cambió (activo, ubicado, cajas distintas); número nuevo vacío, repetido o presente en una completa.
- Oficina: botón «Devolver» en cada partida pendiente, con motivo y, si es parcial, el número nuevo.

## Mis decisiones (revisables)

- El folio devuelto no va directo a una posición: lo ubica el planificador o el camarero desde la
  bandeja de reingreso, como un retorno de carga.
- Se imprime su etiqueta desde Etiquetas PT si es un folio nuevo (sin cambios en ese módulo).

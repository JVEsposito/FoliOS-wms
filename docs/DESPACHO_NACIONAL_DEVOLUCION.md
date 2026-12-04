# Devolver una partida de Despacho nacional

Una partida separada para mercado nacional que finalmente no sale (se reclasifica o el cliente
nacional no la toma) se puede **devolver** a la operación de exportación desde Oficina ›
Frigorífico › Despacho nacional, con **motivo obligatorio**. Solo aplica a partidas **pendientes**:
un despacho nacional que ya salió y vuelve de cliente no se registra por aquí.

Diseño: `docs/superpowers/specs/2026-12-04-devolver-partida-nacional-design.md`.

## Regla del número

| La separación… | Las cajas vuelven… |
| --- | --- |
| agotó el folio (se llevó todas sus cajas) | con el **número original**: el mismo folio se reactiva |
| dejó cajas del original en planta | como **folio nuevo**, con el número de su etiqueta nueva; el original no se toca |

En el caso parcial, quien devuelve escanea o digita el número de la etiqueta nueva que emite la
planta. FoliOS valida que no exista y registra un REPA de **cambio de folio** desde el `MN-…`. El
folio nuevo hereda composición, CSG, fecha de proceso y condición térmica, y el `MN-…` queda
consumido. Su etiqueta se imprime desde Etiquetas PT.

## Qué pasa al devolver

- El folio devuelto queda activo y `pendiente_ubicacion`, o `pendiente_prefrio` si su condición
  térmica lo es. Se habilita según esa condición.
- Entra a la **bandeja de reingreso a cámara** con el origen «Devuelta de mercado nacional» y su
  motivo. El planificador publica la tarea de ubicación, como en un retorno de carga.
- Existencias SAG se sincroniza.
- La partida queda **devuelta**: sale de pendientes y de las cajas pendientes, y se ve en el filtro
  «Devueltas a exportación» con el folio al que volvió, el motivo, quién y cuándo. Ya no se puede
  despachar.
- La trazabilidad del folio original, del `MN-…` y del folio devuelto muestra el evento «Devuelta de
  mercado nacional».

## API

`POST /api/despacho-nacional-pt/partidas/{partida}/devolver` (permiso `gestionar-cargas`, el mismo
de separar). Cuerpo:

- `operacion_id` (UUID);
- `motivo` (10 a 500 caracteres);
- `numero_folio`, obligatorio solo si quedaban cajas del original y prohibido si el folio estaba
  agotado.

Es idempotente: el mismo UUID con el mismo contenido devuelve la misma partida, y con contenido
distinto responde 409.

Rechazos:
- **422** si la partida ya salió, si ya fue devuelta con otra operación, si es de otra temporada o
  si falta o sobra el número.
- **409** si el folio de la partida cambió o si el número nuevo ya existe.

`GET /api/despacho-nacional-pt?estado=devuelta` lista las devueltas. Cada partida trae `devuelta`:
`at`, `motivo`, `folio` y `por`.

## Pruebas

`DevolucionPartidaNacionalPtApiTest` y `tests/Browser/OfficeNationalReturnTest.mjs`.

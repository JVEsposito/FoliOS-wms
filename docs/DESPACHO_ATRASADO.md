# Despacho atrasado (regularización administrativa)

Hoy FoliOS funciona como sistema de soporte: replica lo que se registra en el sistema principal
de la planta. A veces el camión sale antes de que la digitadora alcance a consolidar la carga en
FoliOS. El despacho atrasado permite dejar ese despacho al día **con la hora real de salida**, sin
pasar los pallets por cámara ni por la tablet.

Cuando FoliOS sea el sistema principal de planta no debería usarse: por eso queda acotado a
administración y a la vista como regularización. No reemplaza el cierre normal ni la salida
directa desde Prefrío.

Diseño: `docs/superpowers/specs/2026-12-02-despacho-atrasado-design.md`.

## Quién

Solo el rol **Administrador** activo en el módulo `frigorifico.cargas`
(`AlcanceOperacionalUsuario::puedeRegularizarDespachoFrigorifico`). El perfil Superadmin queda
incluido porque se asigna a cuentas con rol Administrador. Despachador y Supervisor de frío
reciben 403. La Oficina recibe el permiso como `puede_regularizar_despacho_frigorifico`.

## Dos entradas

| Caso | Oficina | API |
| --- | --- | --- |
| La carga no existe en FoliOS | Cargas › **Despacho atrasado** | `POST /api/cargas/despacho-atrasado` (201; un reintento con el mismo UUID devuelve 200 y la misma carga) |
| La carga existe a medias | Detalle de la carga › **Cerrar atrasado** | `POST /api/cargas/{carga}/cerrar-atrasado` |

Campos comunes: `operacion_id` (UUID), `ocurrido_at` (hora real de salida, obligatoria, no
futura), `anden_id`, `patente`, `conductor`, `motivo` (10 a 1000 caracteres) y, opcionales,
`observacion` y `datos_embarque` (los mismos del cierre normal). El despacho nuevo agrega
`folios` (1 a 26), `numero_orden_externa` (opcional, única) y `prioridad`.

«Cerrar atrasado» se ofrece en cargas que no están cerradas, canceladas ni retornadas y que tienen
al menos un pallet asignado. Todos sus pallets pasan a despachados, estén pendientes, en el andén
o cargados.

## Qué acepta y qué rechaza

Acepta pallets y saldos PT activos de la temporada activa en estado `disponible`,
`pendiente_ubicacion` o `pendiente_prefrio`, **estén o no ubicados en cámara**.

Rechaza la operación completa, sin cambiar nada, si algún folio cae en uno de estos casos. La
respuesta es 422 `folios_no_asignables` con `errores[]` por folio:

| Código | Motivo |
| --- | --- |
| `no_existe` | El folio no existe en FoliOS (solo despacho nuevo). |
| `asignado_otra_carga` | Ya está en otra carga. El mensaje nombra la carga y sugiere «Cerrar atrasado» en ella (solo despacho nuevo). |
| `temporada_no_coincide`, `tipo_bulto_no_permitido`, `estado_no_disponible` | No es un pallet o saldo activo de la temporada. |
| `retenido` | Condición térmica, habilitación o retención operacional. Primero se libera con su flujo. |
| `incidencia_abierta` | Tiene una incidencia abierta en la carga. Primero se resuelve. |
| `en_tunel_prefrio` | Sigue en un túnel de Prefrío (`cargado` o `en_proceso`). Primero se cierra o se retira el Prefrío, para que su registro quede completo. |
| `tarea_iniciada` | Un camarero lo está moviendo (tarea o maniobra iniciada, o custodia temporal). |
| `salida_antes_prefrio` | La hora de salida es anterior al término de su Prefrío. |
| `salida_antes_anden` | La hora de salida es anterior a su envío al andén o carguío ya registrado. |

Un lote retenido por SAG se rechaza igual que en el cierre normal
(`ServicioRetencionesLoteSag::asegurarSalida`).

La hora de salida **no** se compara con la fecha de creación del folio en FoliOS: como FoliOS
replica con atraso, el folio puede haberse creado aquí después de la salida real.

## Qué hace

En una sola transacción, con el bloqueo de temporada → carga → asignaciones → folios del cierre
normal:

1. Las tareas del planificador que nadie empezó y que no son de esta carga (ubicar, despejar,
   reingresar) se cancelan con el motivo «Despacho atrasado registrado por administración.», con la
   misma lógica que «Liberar tareas» de Administración de pallets
   (`ServicioAdministracionPallets::liberarTareasNoIniciadas`).
2. Cada pallet queda `despachado` e inactivo y su reserva se libera. Los que nunca llegaron al
   andén quedan con el andén indicado y `enviado_anden_at` igual a la hora de salida. Un Prefrío
   aprobado con retiro parcial se confirma como retirado.
3. Si FoliOS aún tenía el pallet en una posición, esta se libera
   (`ServicioUbicacionesDespachadas::liberarEnCierre`) y sube la versión del plano. La cámara y la
   posición quedan en el evento `folio_despachado`, junto con `estado_previo` y
   `administrativo: true`. No se inventa ningún movimiento de cámara.
4. Existencias SAG se actualizan como despacho.
5. La carga queda `cerrada` con `cierre_administrativo = true`, `motivo_cierre_administrativo`, la
   hora real en `cerrada_at`, la hora de registro en `cierre_registrado_at` y quién lo hizo en
   `cerrada_por_user_id`.
6. Se registran los eventos `despacho_atrasado` (con `caso`: `nuevo` o `carga_existente`) y
   `cierre_despacho` (`administrativo: true`). Las tareas de la carga se cierran y el camión
   presente en el andén se da por terminado.

## Cómo se distingue

- La API entrega `cierre.administrativo` y `cierre.motivo_administrativo` en la carga.
- La Oficina muestra el sello **«Regularizada»** en la bandeja de cargas, y el detalle indica quién
  la regularizó y el motivo.

## Concurrencia

Si la tablet envía el pallet al andén al mismo tiempo que se cierra atrasado, una de las dos
operaciones espera a la otra. Si gana la tablet, su hora de andén queda después de la salida
indicada y el cierre se rechaza con `salida_antes_anden`: el pallet queda en el andén, listo para
cerrar con la hora correcta. En ningún caso queda un pallet fantasma en el plano
(`DespachoAtrasadoConcurrenciaTest`).

## Pruebas

`DespachoAtrasadoPermisoTest`, `CerrarCargaAtrasadaApiTest`, `DespachoAtrasadoApiTest`,
`DespachoAtrasadoConcurrenciaTest`, `LiberarTareasNoIniciadasTest` y
`tests/Browser/OfficeLoadsLateDispatchTest.mjs`.

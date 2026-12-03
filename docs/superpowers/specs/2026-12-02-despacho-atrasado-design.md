# Despacho atrasado (regularización administrativa de cargas)

Fecha: 2026-12-02 · Estado: aprobado por L.K.S.

## Intención

Hoy FoliOS funciona como sistema de soporte: replica lo que se registra en el sistema principal de
la planta. A veces el camión sale antes de que la digitadora alcance a consolidar la carga en
FoliOS, y después no hay forma de dejar ese despacho al día sin pasar cada pallet por la tablet
(retirar de cámara → andén → cargado → cierre), cosa que ya no ocurrió en la realidad.

Se necesita que un **administrador** (el perfil «Superadmin» se asigna a cuentas con rol
Administrador) pueda registrar ese despacho **atrasado**, con la fecha y hora reales de salida, sin
ubicar los pallets en cámara, dejando la existencia, el plano y la trazabilidad correctos.

Cuando FoliOS sea el sistema principal de planta esto no debería usarse; por eso queda acotado y a
la vista como regularización, no como un camino alternativo de la operación.

## Metas

1. **Despacho atrasado nuevo:** desde una lista de folios, crear la carga ya cerrada con su salida
   real (caso «la digitadora no alcanzó a crear la carga»).
2. **Cerrar atrasado una carga existente:** cerrar una carga CAR- ya creada cuyos pallets no
   pasaron (o pasaron solo en parte) por la tablet (caso «la carga existe a medias»).
3. En ambos, los pallets quedan `despachado`, la reserva se libera y, si FoliOS aún los tenía en
   una posición de cámara, la posición se libera en el mismo acto (sin pallet fantasma en el plano).
4. Queda marcado como **regularización administrativa** con motivo, quién y cuándo se registró,
   separado de la hora física de salida.

## No metas

- No reemplaza la salida directa desde Prefrío ni el cierre normal; ambos siguen igual.
- No crea movimientos de cámara ni sesiones de estiba ficticias (mismo criterio que la salida
  directa desde Prefrío).
- No da a Despachador ni a Supervisor de frío este permiso.
- No toca la app de tablet/PDA.

## Anti-metas (sería un fracaso aunque funcione)

- Que un pallet despachado siga ocupando su posición en el plano o en el planificador.
- Que el despacho atrasado no se distinga después de uno normal (informes, auditoría).
- Que sirva para saltarse retenciones: un lote retenido por SAG o un folio retenido no sale por
  aquí.

## Restricciones (del sistema)

- Temporada activa, idempotencia por `operacion_id` + hash, sin borrado físico, errores de dominio
  como excepciones (ver CLAUDE.md).
- Tope de 26 folios por carga.
- Toda autorización en Laravel; la Oficina solo muestra u oculta.

## Enfoques considerados

| Enfoque | Qué cubre | Descartado / elegido |
|---|---|---|
| A. Solo despacho atrasado nuevo (ampliar la salida directa a cualquier estado activo) | Carga que no existe en FoliOS | Insuficiente: no cubre la carga creada a medias |
| **B. A + «Cerrar atrasado» en una carga existente** | Ambos casos | **Elegido por L.K.S.** |
| C. Permisos para saltarse pasos del flujo de tablet | — | Descartado: mezcla regularización con operación real y ensucia la trazabilidad del andén |

## Diseño

### Permiso

- Nuevo `AlcanceOperacionalUsuario::puedeRegularizarDespachoFrigorifico()`: rol **Administrador**
  activo en el módulo `frigorifico.cargas`.
- Se publica a la Oficina como `puede_regularizar_despacho_frigorifico` en la identidad.

### Qué folios acepta (ambos casos)

Acepta pallets y saldos PT activos de la temporada activa en estado operacional `disponible`,
`pendiente_ubicacion` o `pendiente_prefrio`, estén o no ubicados en cámara, en el andén o cargados.

Rechaza, nombrando el folio y el motivo (igual que hoy, `FoliosCargaInvalidos`):

- folio inexistente, de otra temporada, de materiales, inactivo, anulado o ya despachado;
- reservado por **otra** carga (en el caso 1, el mensaje sugiere usar «Cerrar atrasado» en esa
  carga si aún no está cerrada);
- retenido (condición térmica, habilitación o retención operacional);
- con lote retenido SAG (`ServicioRetencionesLoteSag::asegurarSalida`);
- con una tarea o maniobra ya iniciada físicamente, o bajo custodia temporal de maniobra (alguien
  lo está moviendo ahora);
- con incidencia abierta en la carga;
- **en un túnel de Prefrío** (asignado a un proceso de Prefrío en estado `cargado` o `en_proceso`):
  se rechaza y se pide cerrar o retirar primero el Prefrío, para que su registro quede completo.

Fecha y hora real de salida:

- obligatoria, no futura;
- no anterior al término de su Prefrío (si lo tiene) ni al último envío al andén o carguío ya
  registrado para ese pallet.
- **No** se compara con la creación del folio en FoliOS: como FoliOS replica con atraso, el folio
  puede haberse creado aquí después de la salida real.

### Caso 1: despacho atrasado nuevo

- Oficina › Cargas: botón **«Despacho atrasado»** (solo administrador), junto a «Registrar salida
  directa».
- Formulario: folios (pegar o escanear), fecha y hora real de salida, andén, patente, conductor,
  N° de orden externa (opcional, única como hoy), datos de embarque/destinos (opcionales, como el
  cierre normal) y **motivo obligatorio**.
- Endpoint `POST /api/cargas/despacho-atrasado`. Crea en una transacción la carga `cerrada` con sus
  asignaciones `despachado`, como hace hoy `registrarDespachoDirectoPrefrio`.

### Caso 2: cerrar atrasado una carga existente

- Oficina › detalle de carga: acción **«Cerrar atrasado»** (solo administrador) en cargas no
  terminales (`borrador` a `despachada`).
- Mismo formulario sin la lista de folios (toma los de la carga). La carga debe tener al menos un
  pallet con reserva activa.
- Endpoint `POST /api/cargas/{carga}/cerrar-atrasado`.
- Todos los pallets de la carga pasan a `despachado` cualquiera sea su estado previo (`pendiente`,
  `en_anden`, `cargado`). Se conservan las horas de andén/carguío ya registradas.
- El andén es obligatorio y viene propuesto (camión presente, si no el andén previsto). Los pallets
  que nunca llegaron al andén quedan con ese andén y `enviado_anden_at` = hora de salida, como en la
  salida directa, para que informes y R-24 no queden con huecos.
- Las tareas de tablet pendientes o asumidas de la carga se cancelan con el motivo; la presencia de
  camión activa se finaliza (como el cierre normal).

### Efectos comunes

- Folio: `estado_operacional = despachado`, `activo = false` (como el cierre normal).
- Ubicación: `ServicioUbicacionesDespachadas::liberarEnCierre` libera la posición y sube la versión
  del plano. La cámara y posición que tenía quedan guardadas en el evento del folio.
- Planificador: las tareas de la propia carga se cancelan como en el cierre normal
  (`ServicioTareasCarga::sincronizar` y `ServicioPresenciaCargaAnden::finalizarPorTermino`). Las demás
  tareas activas del pallet (ubicación, reingreso, despeje) se cancelan si nadie las inició, con la
  misma lógica que «Liberar tareas» de Administración de pallets; si alguna ya comenzó, el pallet se
  rechaza.
- Existencias SAG: `ServicioExistenciasSag::sincronizar(..., 'despacho', codigo)`.
- Prefrío aprobado con retiro parcial: se confirma el retiro como en la salida directa.

### Marca y trazabilidad

- Migración: en `cargas`, `cierre_administrativo` (bool, por defecto false) y
  `motivo_cierre_administrativo` (texto). Quién lo registró ya queda en `cerrada_por_user_id` y
  cuándo, en `cierre_registrado_at`.
- Eventos: `cierre_despacho` con `administrativo: true`, motivo, `salida_fisica_at` y
  `registrada_at`; `folio_despachado` por pallet con su estado previo y la posición liberada.
- Oficina: sello **«Regularizada»** en la lista y el detalle de cargas, y el motivo en el detalle.

### Pruebas

- Servicio: los dos casos, cada rechazo, idempotencia (mismo UUID y mismo contenido / contenido
  distinto), permiso (Despachador y Supervisor de frío reciben 403), posición liberada y versión de
  plano, tareas canceladas, temporada activa.
- Concurrencia: un cierre atrasado contra un envío al andén del mismo pallet se serializa
  (`*Concurrencia*Test`, MySQL).
- Navegador: el botón y la acción solo se ven con el permiso; el sello «Regularizada».
- Documentación: `docs/DESPACHO_ATRASADO.md` y una línea en `DESPACHO_PT_EXCEPCIONES.md`.

## Decidido por L.K.S.

- Enfoque B (los dos casos).
- Solo Administrador (Superadmin incluido por ser rol Administrador).
- Sin pasar por cámara; con la fecha y hora reales.
- Pallets en un túnel de Prefrío: se rechazan (opción 1); primero se cierra o retira el Prefrío.

## Decisiones mías (revisables)

- Se mantienen los bloqueos por retención, lote SAG retenido, incidencia abierta y tarea en curso:
  para regularizar, primero se libera o resuelve con su propio flujo.
- Motivo obligatorio.
- No se inventa un movimiento de cámara: la posición liberada queda en el evento.
- Marca con columnas en `cargas` en vez de una modalidad de salida nueva, porque el caso 2 parte de
  una carga «desde cámara».

## Queda para quien implemente

Nombres de clases y del request, reparto entre `ServicioCarga` y `ServicioDespachoFrigorifico`, y
diseño del modal dentro del estilo actual de Cargas.

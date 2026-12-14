# Plano de estiba de cámaras de materia prima — diseño

## Intención y por qué

En las cámaras MP los lotes se estiban en columnas verticales de bins. Las bandas no tienen pasillos entre ellas, así que un lote solo se ve si está al frente de su banda. Los operarios ocupan espacios y tapan lotes, y la estiba en papel queda desactualizada: se pierde dónde quedó cada lote. El plano MP debe:

1. **mantener al día** dónde está cada lote, registrado por quien lo deja en el momento en que lo deja;
2. **evitar tapar lotes sin darse cuenta**, avisando antes y mostrando siempre qué lote tapa a cuál.

## Metas

- Cada cámara MP tiene una **altura máxima en bins**, configurable. Una columna (banda + posición) admite bins hasta esa altura.
- Un lote ocupa tantas columnas como resulte de dividir sus bins por la altura. Por ejemplo, 64 bins con altura 8 son 8 columnas, y 60 bins son 7 llenas y una con 4. Si la banda no alcanza, el lote continúa en la banda contigua.
- **El espacio libre de una columna solo lo usan lotes del mismo cliente.**
- Pueden registrar la ubicación el **camarero de frío y el digitador MP en la tablet**, y la **supervisión o la administración desde Oficina**.
- Al ubicar, FoliOS **sugiere columnas** y **avisa si el lugar tapa lotes**, con confirmación explícita.
- Oficina muestra el plano en vivo, con los lotes coloreados por cliente y marcados «tapado por LOTE-…».
- Las **entregas a proceso descuentan solas** los bins del plano, desde la columna del lote más cercana al frente y de arriba hacia abajo.
- Los lotes que ya están hoy en las cámaras aparecen como **«sin ubicar»** y se van ubicando sin bloquear la operación.

## No metas

- No usa el planificador ni sus maniobras o tareas: es un registro con sugerencia, no estiba dirigida.
- No mezcla los lotes con la ubicación de pallets de Frío (`ubicaciones_actuales`). Un lote MP no es un folio.
- No representa coordenadas métricas, igual que el plano de Frío.
- No obliga a ubicar para asignar cámara, entregar ni trasladar.

## Anti-metas (sería un fracaso aunque funcione)

- Que estibar en la tablet tome más pasos que hoy, al punto de que vuelvan al papel.
- Que una entrega a proceso o un traslado queden bloqueados porque el plano está incompleto.
- Que el plano muestre visible un lote que en realidad está tapado.

## Reglas físicas

- **El frente** de una banda es el extremo con la posición de número más alto, la misma convención de Frío (`ServicioRecursosEstibaDirigida`). Las bandas se cargan desde el fondo hacia el frente.
- **Columna alcanzable:** una columna se puede ocupar o completar solo si ninguna columna más al frente en su banda está ocupada. No se puede dejar un lote detrás de otro.
- **Visible o tapado:** un lote es **visible** si tiene bins en la columna ocupada más al frente de alguna de sus bandas. Si no, está **tapado** por los lotes de las columnas que tiene delante.
- **Tapar:** una ubicación tapa a los lotes que hoy son visibles en las bandas que toca y que dejarían de serlo. El servidor rechaza esa ubicación (409) salvo que llegue con `confirmar_tapado: true`. El mensaje nombra los lotes que se taparían.
- **Apilar:** sobre la columna más al frente de una banda se puede apilar si queda altura libre y todos los bins de la columna son del mismo cliente que el lote.

## Approaches

| Approach | Trade-off | Decisión |
| --- | --- | --- |
| A. Reusar cámaras, bandas y posiciones (nivel 1) de Frío, más una altura en bins y una tabla propia de ocupación MP | Usa la configuración física que ya existe y no toca las reglas de Frío. | **Elegido** |
| B. Reusar la ubicación de pallets de Frío | Mezcla dominios: un folio por posición, y los lotes MP no son folios. | Descartado |
| C. Registro simple por banda, sin columnas | No puede validar la regla del mismo cliente ni la altura. | Descartado |

## Modelo

- `camaras.altura_maxima_bins` (entero, nullable; solo cámaras MP). Una cámara MP sin altura o sin posiciones no tiene plano: se ve el aviso «Configura bandas, posiciones y altura».
- `ocupaciones_columna_mp`: `id`, `camara_id`, `posicion_id`, `lote_materia_prima_id`, `cliente_id` (copia del lote, para validar el apilamiento), `bins`, `orden` (1 = abajo), `operacion_id`, `user_id`, `ubicado_at`, timestamps. Índice único (`posicion_id`, `orden`).
  - Es la **ocupación vigente**. Se borra o se reduce al entregar, trasladar o reubicar, igual que la ubicación vigente de Frío.
  - El **historial** queda en los eventos del lote: `ubicado_en_plano`, `reubicado_en_plano`, `retirado_del_plano` (por entrega, traslado o anulación), con las columnas y los bins.
- **Bins sin ubicar** de un lote = saldo en cámara (envases primarios − entregados vigentes) − bins en el plano.

## Comportamiento

- **Sugerir** (`GET /api/materia-prima/lotes/{lote}/sugerencia-ubicacion`): propone columnas para los bins sin ubicar del lote en su cámara, en este orden de preferencia:
  1. completar la columna del frente de una banda cuyo frente es del mismo cliente;
  2. seguir llenando esa misma banda hacia el frente;
  3. una banda vacía;
  4. otra banda, aunque tape lotes de otro cliente.

  Si no cabe en una banda, continúa en la contigua. Devuelve las columnas, con los bins de cada una, y los lotes que se taparían.
- **Ubicar** (`POST /api/materia-prima/lotes/{lote}/ubicar`), con `{operacion_id, columnas: [{posicion_id, bins}], confirmar_tapado}`:
  - valida cámara, posición activa, alcance, altura y mismo cliente, y que los bins no superen los sin ubicar;
  - bloquea el lote y luego la cámara, el mismo orden que la asignación y el traslado;
  - es idempotente por `operacion_id` y el hash del payload.
- **Reubicar** (`POST …/reubicar`, mismo cuerpo): suelta las columnas actuales del lote y lo ubica en las nuevas, en una sola transacción. Sirve para corregir o mover dentro de la cámara.
- **Plano** (`GET /api/materia-prima/camaras/{camara}/plano`): bandas con sus columnas (capacidad, pila con lote, cliente y bins, columna del frente), los lotes de la cámara (bins ubicados y sin ubicar, visible o tapado y por quién) y la altura.
- **Integraciones automáticas:**
  - una entrega a proceso descuenta del plano, desde la columna del lote más cercana al frente y de arriba hacia abajo, hasta los bins que el lote tiene ubicados;
  - anular una entrega devuelve esos bins como «sin ubicar»;
  - un traslado de cámara o la anulación del lote lo sacan del plano.

  Ninguna de estas operaciones se bloquea por el plano.
- **Altura:** se configura en Administración de cámaras, solo para cámaras MP. No puede quedar por debajo de la columna más alta ocupada.
- **Permisos:** un gate nuevo, `ubicar-lotes-camara-mp`, para:
  - Administrador, Supervisor de frío y Digitador MP con `materia-prima.digitacion`;
  - Camarero de frío con `frigorifico.camaras`.

  Ver el plano exige `consultar-materia-prima`.
- **Temporada:** solo lotes de la temporada activa (`GuardiaTemporadaActiva`).

## Entregas en PR

Están preparados para no chocar entre sí:

1. **Backend:** migración, modelo, servicio, API, integraciones con entrega, traslado y anulación, y pruebas en MySQL, incluida la concurrencia de ubicar contra entregar.
2. **Oficina:** `/oficina/materia-prima/camaras`, con el plano, la lista «sin ubicar» y la acción de ubicar o reubicar con sugerencia y aviso de tapado; y el campo de altura en Administración de cámaras.
3. **Tablet:** la pantalla «Cámaras MP» para el camarero de frío y el digitador MP: elegir el lote, ver la sugerencia, confirmar o ajustar, y el aviso de tapado.

## Lo que decidí yo (revisar)

- **Retornos de Packing:** los sublotes de retorno se suman en un PR posterior, una vez probada la mecánica con lotes.
- **Concurrencia:** el orden de bloqueo es lote → cámara, igual que `asignarCamara` y el traslado. La entrega no bloquea la cámara: solo reduce filas del propio lote, así que no puede romper la capacidad ni formar un ciclo.
- **Reubicar:** al corregir, se reubica el lote completo. No hay mover columnas sueltas entre lotes.
- **Sin borrar físicamente** la ocupación vigente: igual que en Frío, el historial vive en los eventos.

## Lo que queda al constructor

- Textos, colores por cliente, la forma del plano en pantalla y los nombres internos.

# Módulo de Materia prima

## Objetivo

`/oficina/materia-prima` es la oficina madre del ingreso de materia prima. Agrupa Romana, Digitación, Fruta a proceso y Envases. Digitación transforma los segmentos confirmados por Validación MP en lotes operacionales y Fruta a proceso controla la entrega física hacia Packing y el retorno clasificado a cámara.

```text
Romana
→ Validación MP
→ Digitación de lotes
→ hidrocooler, cuando corresponde
→ pendiente de asignación
→ cámara de materia prima
→ entregas parciales de bins a Packing
→ retornos de Packing por resultado
→ sublotes internos pendientes de ubicación
→ cámara de materia prima
```

El lote no es un folio ni un pallet de Frigorífico.

## Peso neto por envase

Al cerrar una recepción, Romana selecciona uno de los tipos de envase declarados y calcula:

```text
peso neto recepción = peso bruto - tara
peso neto por envase = peso neto recepción / cantidad del envase seleccionado
peso neto calculado del lote = peso neto por envase × envases primarios del lote
```

Digitación recibe el valor calculado, debe confirmarlo y puede corregirlo. Se conservan ambos valores y se informa si existió corrección.

La suma de kilos netos de los lotes vigentes no puede superar el peso neto de Romana.

## División en lotes

Un segmento puede producir uno o varios lotes. La división puede responder a diferencias de variedad, CSG, cuartel o GGN.

Cada lote registra:

- número manual de lote;
- CSG;
- SdP numérico manual y obligatorio;
- GGN manual, numérico, obligatorio y de 13 dígitos;
- fecha de cosecha;
- predio;
- especie, variedad, calibre y cuartel;
- tipo de producto: materia prima, comercial, precalibre o descarte;
- envase primario y cantidad;
- envase secundario y cantidad, cuando corresponda;
- kilos brutos;
- kilos netos calculados;
- kilos netos confirmados;
- decisión de hidrocooler;
- observación.

Los envases asignados entre borradores y lotes vigentes no pueden superar lo confirmado en el segmento.

Si Validación MP agregó bins de planta al segmento, el lote los suma a sus envases primarios: un segmento con 1 bin, 31 totes y 1 bin de planta crea un lote con 2 bins primarios y 31 totes secundarios. Hidrocooler, cámara y Fruta a proceso trabajan con esos 2 bins. El detalle de envases, la tara, los kilos y el reparto del neto siguen usando solo los envases recibidos, porque el bin de planta llegó vacío. La oficina muestra «+ 1 bin de planta» en el segmento y en el lote.

## Número de lote

El número se escribe manualmente según la información de la exportadora. Debe ser
único entre todos los lotes vigentes de la temporada, incluso si pertenecen a
clientes distintos. Se normalizan mayúsculas y espacios al inicio/final. El
índice único también protege las altas y correcciones simultáneas.

Una anulación supervisada libera la clave, de modo que el número pueda recrearse con los antecedentes correctos sin eliminar el registro anterior.

### Corregir un número informado erróneamente

El administrador selecciona **Corregir N° de lote** en la fila del lote. El cuadro
muestra cliente, recepción y guía para distinguir duplicados históricos. Ingresa
el número correcto según el documento y explica el motivo. La operación conserva
el mismo lote, kilos, envases, estado, cámara y entregas, incluso si ya fue enviado
a Packing. No hay que anularlo ni recrearlo para cambiar su identificación.

Se registra el número anterior y el nuevo, usuario, motivo y versión. El cambio
rechaza un número ocupado, un dato igual al actual o una versión desactualizada;
un reintento de la misma operación no duplica la corrección. Los otros roles no
pueden usar esta acción, tampoco invocando directamente la API.

Los pallets conservan el dato de su etiqueta y el vínculo con el mismo lote
mediante el historial de correcciones, limitado al cliente y temporada originales.
La consulta y su Excel muestran número de etiqueta y número actual y permiten
buscar por el actual. Un número anterior no se puede reutilizar para otro lote
vigente del mismo cliente mientras sea necesario para esa trazabilidad.
Las órdenes publicadas y PRE-SIF conservan sus snapshots; el detalle de la orden
indica también el número actual si cambió. Una nueva versión toma el dato actual.

El despliegue requiere `php artisan migrate --force`. La migración adapta las
claves existentes sin renumerar ni eliminar lotes. Si ya hay dos lotes con el mismo
número en clientes distintos, ambos conservan sus datos y se corrige la fila
equivocada por su recepción. No se decide automáticamente cuál de los dos es válido.

## Estados

| Estado | Significado |
|---|---|
| `borrador` | Antecedentes editables, todavía no confirmados. |
| `pendiente_hidrocooler` | Lote confirmado que requiere tratamiento. |
| `hidrocooler_en_curso` | Tratamiento iniciado. |
| `pendiente_asignacion` | No requiere hidrocooler o ya lo completó; puede pasar a cámara. |
| `asignado_camara` | Tiene una asignación de destino a cámara de materia prima. |
| `entrega_parcial_proceso` | Packing recibió una parte de los bins y el lote conserva saldo en cámara. |
| `entregado_proceso` | Todos los bins del lote fueron entregados a Packing. |
| `anulado` | Corrección supervisada conservada en el historial. |

Confirmar un lote actualiza el segmento a `lotizacion_parcial` o `lotizado` según la distribución confirmada de sus envases.

## Hidrocooler

Cuando el lote lo requiere:

1. se registra equipo, turno, cantidad de bombas funcionando e inicio;
2. el usuario autenticado queda como operador de inicio;
3. se registran temperaturas de fruta y agua, cloro libre, pH, condición visual del agua, dosificador y filtrado o recambio;
4. al terminar se registra término, temperatura final, observación y acción correctiva cuando corresponda;
5. la duración se calcula automáticamente en minutos;
6. el usuario autenticado queda como operador de término;
7. el lote pasa a `pendiente_asignacion` o queda disponible directo a proceso, según el destino registrado.

El módulo permite descargar el **Registro de control de Hidrocooler**:

- en blanco, sin requerir ciclos previos;
- completado, respetando los filtros de equipo, turno, destino y fechas; si no se indica fecha, exporta el día actual;
- en Excel editable y PDF A4 horizontal;
- con trazabilidad por lote/ciclo, controles PCC, cantidad de bombas, observaciones y firmas de Operador, Calidad y Supervisión.

Los valores de referencia impresos son cloro libre entre 80 y 120 ppm y pH entre 6 y 7, o el rango vigente validado por la planta. El formulario recuerda detener, ajustar, recircular o renovar agua, retener fruta desde el último control conforme y documentar la acción ante una desviación.

Un lote que no requiere hidrocooler pasa directamente a `pendiente_asignacion`.

## Cámara

`materia_prima` es un contenido de cámara independiente de `productos` y `materiales`.

La asignación del lote:

- exige una cámara activa de contenido `materia_prima`;
- registra usuario, fecha y observación;
- acepta la **hora real de ingreso a cámara** cuando la digitación se hace después (`ingresado_at`, hora de planta). No puede ser futura ni anterior a la llegada del camión. Fuera de administración, admite hasta `MP_DIAS_FECHA_REAL` días hacia atrás (3 por defecto). El registro de movimientos usa esa hora e indica cuándo se digitó. Si la recepción también se digitó tarde, conviene corregir primero su fecha real en Romana;
- se realiza a nivel de cámara;
- no crea folio;
- no ocupa una posición del plano frigorífico de pallets. La posición dentro de la cámara se registra en el **plano de estiba MP** (abajo), que no obliga a nada para asignar, entregar ni trasladar.

## Plano de estiba de cámaras MP

En las cámaras MP los lotes se estiban en **columnas verticales de bins**. El plano mantiene al día dónde está cada lote y avisa antes de tapar uno, porque las bandas no tienen pasillos entre ellas: un lote solo se ve si está al frente de su banda.

- **Configuración:** la cámara MP usa sus bandas y posiciones (nivel 1) como columnas, más una **altura máxima en bins** (`altura_maxima_bins`, en Administración de cámaras). Sin altura o sin posiciones, la cámara no tiene plano. La altura no puede quedar bajo la pila ocupada más alta, y no se pueden retirar bandas o posiciones con bins.
- **Columnas por lote:** un lote ocupa tantas columnas como resulte de dividir sus bins por la altura. Por ejemplo, 64 bins con altura 8 son 8 columnas. Si la banda no alcanza, sigue en otra.
- **Reglas físicas:**
  - El frente de la banda es la posición de número más alto, como en Frío, y las bandas se cargan desde el fondo hacia el frente.
  - No se puede dejar un lote detrás de una columna ocupada.
  - Sobre una columna con espacio solo se apilan lotes **del mismo cliente**, sin superar la altura.
- **Visible o tapado:** un lote es visible si tiene bins en la columna ocupada más al frente de alguna de sus bandas. Si no, el plano indica qué lotes lo tapan.
- **Sugerencia:** propone columnas para los bins sin ubicar en este orden: primero bandas cuyo frente es del mismo cliente, después bandas vacías y por último las demás. Informa qué lotes quedarían tapados.
- **Aviso de tapado:** tapar lotes de **otro cliente** exige confirmar (409 hasta enviar `confirmar_tapado`). Tapar lotes del mismo cliente solo se informa.
- **Quién ubica:**
  - Administrador, Supervisor de frío y Digitador MP con `materia-prima.digitacion`;
  - Camarero de frío con `frigorifico.camaras` (gate `ubicar-lotes-camara-mp`).

  Ver el plano exige además consultar materia prima, o poder ubicar.
- **Al día solo, sin bloquear:**
  - una entrega a proceso descuenta los bins del plano, desde la columna del lote más cercana al frente y de arriba hacia abajo;
  - anular la entrega deja esos bins como «sin ubicar»;
  - un traslado de cámara y la eliminación administrativa de la recepción sacan al lote del plano.
- **Lotes sin ubicar:** los que ya estaban en la cámara, o con bins devueltos, aparecen con sus bins sin ubicar para irlos ubicando.
- **Historial:** la ocupación vigente vive en `ocupaciones_columna_mp`. Los cambios quedan como eventos del lote: `ubicado_en_plano`, `reubicado_en_plano` y `retirado_del_plano`, con las columnas y los bins.

- **Oficina:** en **Materia Prima › Plano de cámaras MP** (`/oficina/materia-prima/camaras`) se elige la cámara y se ve:
  - el plano por banda, con las pilas coloreadas por cliente y la columna del frente marcada;
  - los lotes, con su estado: visible, tapado por cuál, o con bins sin ubicar.

  Quien puede ubicar usa **Ubicar** o **Reubicar**: ve la sugerencia, puede elegir otra banda y confirma. Si tapa lotes de otro cliente, debe confirmar con **Confirmar y tapar**.

- **Tablet:** el módulo **Cámaras MP** (`camaras_mp`) aparece a quien tiene Digitación MP o Cámaras de frigorífico. Tiene el mismo flujo que la Oficina:
  - elegir la cámara, ver el plano (frente a la derecha) y la lista de lotes ordenada por trabajo pendiente: primero los sin ubicar, luego los tapados y al final los visibles;
  - **Ubicar** o **Reubicar** con la sugerencia o una banda elegida, y **Confirmar y tapar** con el mismo `operacion_id` cuando corresponde.

  Sin `puede_ubicar_lotes_camara_mp` la pantalla es solo de consulta. No está en la variante PDA.

```text
GET  /api/materia-prima/camaras                  (cámaras MP con su plano y lotes sin ubicar)
GET  /api/materia-prima/camaras/{camara}/plano
GET  /api/materia-prima/lotes/{lote}/sugerencia-ubicacion?banda=N   (banda opcional, se usa primero)
POST /api/materia-prima/lotes/{lote}/ubicar      {operacion_id, columnas: [{posicion_id, bins}], confirmar_tapado}
POST /api/materia-prima/lotes/{lote}/reubicar    (mismo cuerpo; reemplaza la ubicación completa del lote)
```

## Registro de movimientos y traslados de cámara

En **Materia Prima → Digitación de lotes → Registro de movimientos** se consulta
la ubicación histórica de los lotes de la temporada activa. El botón **Ubicaciones**
de cada lote abre el registro filtrado. Permite buscar por lote, CSG o cliente y
filtrar por cámara de origen o destino, tipo de movimiento y fechas. La consulta
se pagina de 50 en 50; **Descargar Excel** exporta todos los resultados del filtro.
Las fechas se filtran y muestran en el horario operacional de planta
(`APP_OPERATIONAL_TIMEZONE`, por defecto `America/Santiago`), conservando UTC en
la base de datos. El Excel incluye la zona horaria en su hoja de corte.

Incluye el ingreso inicial, los traslados entre cámaras, las salidas a Packing,
sus anulaciones y la ubicación de sublotes retornados. Conserva fecha, responsable,
cantidad y tipo de envase, origen, destino y observación. Las anulaciones se
identifican como correcciones del registro: no acreditan un traslado físico.
Los datos históricos provienen de los eventos y viajes que ya existen; no se
reconstruyen movimientos físicos que nunca se registraron.

Los sublotes retornados que reúnen varios lotes se pueden encontrar desde cualquiera
de sus orígenes. El ingreso físico aparece una sola vez y muestra todos los lotes
vinculados. Su cantidad corresponde al sublote completo, sin atribuir proporciones
que Packing no registró. La exportación recorre el registro por cursor y en bloques,
evitando duplicar filas si llegan nuevos movimientos durante la descarga.

**Trasladar saldo** mueve a otra cámara activa MP todo el saldo que todavía tiene
el lote. El modelo mantiene una cámara por lote; no divide su saldo entre cámaras.
Las entregas anteriores conservan su cámara de salida. El traslado comprueba
versión, origen y cantidad vigentes, exige motivo y usa un UUID de operación para
que un reintento no duplique el movimiento. Ubicación y evento se guardan en la
misma transacción. Los traslados posteriores agregan eventos sin borrar el historial.

Las nuevas versiones de Oficina y tablet envían la cámara que se mostró al abrir
un viaje a Packing. Si cambió antes de confirmar, el servidor rechaza el viaje y
pide actualizar. Los clientes anteriores que no envían ese dato conservan la
compatibilidad; para esta comprobación en la APK es necesario actualizarla.
Una entrega anterior al cambio de cámara no se puede anular mientras el lote
esté en otra cámara, evitando restituir sus bins en una ubicación incorrecta.

La consulta utiliza el permiso de lectura de Materia Prima; los traslados requieren
el permiso de gestión de lotes. No emplea las posiciones ni tareas del planificador
de producto terminado. Al desplegar se ejecuta la migración del índice de eventos.

```http
GET  /api/materia-prima/movimientos
GET  /api/materia-prima/movimientos/exportar
GET  /api/materia-prima/lotes/{lote}/ubicacion
POST /api/materia-prima/lotes/{lote}/trasladar-camara
```

## Fruta a proceso

La oficina `/oficina/materia-prima/fruta-a-proceso` y el módulo tablet `fruta_proceso` muestran únicamente lotes cuyo envase primario es `bins`, pertenecen a la temporada activa y ya están asignados a una cámara de materia prima.

El camarero registra una entrega por cada viaje físico. No se escanea cada bin. Cada movimiento exige:

- cantidad de bins del viaje;
- línea de proceso;
- turno A o B;
- número de orden de Packing;
- observación opcional;
- kilos enviados opcionales para calcular rendimiento y merma cuando Packing también informa kilos recuperados.

La cantidad se descuenta del saldo vigente con bloqueo transaccional y nunca puede superar los bins disponibles. Cada solicitud utiliza un UUID idempotente para impedir duplicados por reintentos de red.

Un camarero puede anular solamente su última entrega mientras el lote todavía tenga saldo y antes de que Packing registre un retorno. Un supervisor de frío o administrador puede corregir cualquier entrega con motivo obligatorio mientras no tenga retornos. La corrección no borra el viaje: lo marca anulado, restituye el saldo y conserva operador, dispositivo, fecha y motivo.

### Retornos de Packing

Cada retorno se registra contra una entrega física concreta. Puede ser parcial o cerrar definitivamente esa entrega y admite varios resultados en una misma operación:

- CECOM: comercial;
- CECONG: congelado;
- CEDES: desecho;
- CEDCA: descarte;
- CEPRE: precalibre;
- otro resultado con nombre manual, para excepciones.

Cada resultado crea un sublote interno correlativo (`CECOM-`, `CECONG-`, `CEDES-`, `CEDCA-`, `CEPRE-` u `OT-` para excepciones) vinculado al lote original, la recepción y la entrega. Los bins de salida pueden diferir de los enviados porque Packing puede vaciar y volver a llenar envases. Los kilos recuperados son opcionales; si la entrega y sus resultados informan kilos, al cerrar se calcula la merma.

Los sublotes nacen en `pendiente_ubicacion`. El camarero los asigna a una cámara activa exclusiva de materia prima, sin crear una recepción nueva ni duplicar la fruta. Un retorno puede anularse con motivo solamente antes de ubicar cualquiera de sus sublotes; la anulación conserva toda la trazabilidad y excluye sus cantidades de los totales vigentes.

## Correcciones

Los borradores pueden editarse con control de versión.

Un administrador o supervisor de frío puede anular un lote mientras no tenga ejecución física de hidrocooler ni asignación a cámara. La anulación:

- exige un motivo;
- conserva eventos y antecedentes;
- libera envases y kilos;
- recalcula el estado del segmento;
- permite recrear el mismo número manual.

## API

### Consulta

```http
GET /api/materia-prima/resumen
GET /api/materia-prima/catalogos
GET /api/materia-prima/segmentos-pendientes
GET /api/materia-prima/lotes
GET /api/materia-prima/lotes/{lote}
```

### Operación

```http
POST /api/materia-prima/lotes
PUT  /api/materia-prima/lotes/{lote}
POST /api/materia-prima/lotes/{lote}/confirmar
POST /api/materia-prima/lotes/{lote}/hidrocooler/iniciar
POST /api/materia-prima/lotes/{lote}/hidrocooler/completar
GET /api/materia-prima/hidrocooler/registro?formato=xlsx|pdf
GET /api/materia-prima/hidrocooler/registro/en-blanco?formato=xlsx|pdf
POST /api/materia-prima/lotes/{lote}/asignar-camara
POST /api/materia-prima/lotes/{lote}/anular

GET  /api/materia-prima/fruta-proceso/resumen
GET  /api/materia-prima/fruta-proceso/catalogos
GET  /api/materia-prima/fruta-proceso/lotes
GET  /api/materia-prima/fruta-proceso/lotes/{lote}
POST /api/materia-prima/fruta-proceso/lotes/{lote}/entregas
POST /api/materia-prima/fruta-proceso/entregas/{entrega}/anular
POST /api/materia-prima/fruta-proceso/entregas/{entrega}/retornos
POST /api/materia-prima/fruta-proceso/retornos/{retorno}/anular
POST /api/materia-prima/fruta-proceso/sublotes/{sublote}/ubicar
```

Todas las mutaciones usan UUID de operación. Las transiciones y correcciones generan eventos auditables.

## Rol

`digitador_materia_prima` puede:

- consultar Romana y la cuenta de Envases;
- consultar cámaras de materia prima;
- crear y editar borradores;
- confirmar lotes;
- iniciar y completar hidrocooler;
- asignar lotes a cámara.

No puede anular lotes confirmados ni operar posiciones de cámara.

`camarero_frio` puede consultar Fruta a proceso, registrar viajes y retornos, y ubicar sus sublotes. `supervisor_frio` y `administrador` pueden además realizar correcciones supervisadas. Los perfiles configurables deben tener habilitados tanto `materia-prima.fruta-proceso` como el módulo tablet `fruta_proceso` cuando corresponda usar la APK.

### Códigos de planta en retornos (18-11-2026)

Oficina y PDA presentan el código junto al nombre de la clasificación. Congelado, desecho y descarte son resultados distintos. La migración conserva los identificadores de las clasificaciones existentes y agrega congelado y desecho; amplía el prefijo para admitir CECONG completo. No renumera sublotes, folios definitivos, kilos ni orígenes. Los OT históricos no se reclasifican por deducción: se revisan por el procedimiento de regularización/corrección. Otro se conserva como excepción manual.

Los códigos internos del catálogo (`comercial`, `precalibre`, etc.) y sus UUID se mantienen para compatibilidad con integraciones. Los nuevos sublotes usan los prefijos de planta y el mismo correlativo global. La actualización móvil requiere distribuir la APK/OTA correspondiente; las clasificaciones se reciben del catálogo del servidor.

### Folio por confirmar en retornos

Además del provisorio automático PR-*, se puede ingresar un folio por confirmar, opcional, al registrar un retorno físico o migrar uno anterior. Mientras el retorno esté pendiente, puede agregarse, corregirse o quitarse mediante Modificar, con motivo e historial de antes/después. El buscador reconoce ambos folios.

El folio por confirmar es solo una propuesta: no reemplaza el PR-*, no reserva un folio definitivo y no regulariza kilos ni habilita el despacho comercial. Cuadraturas lo encuentra propuesto en Folio definitivo y debe revisarlo o corregirlo al guardar la regularización. Se aplica la unicidad habitual del folio definitivo. El PR-*, el último folio propuesto y la auditoría de sus cambios se conservan, incluso si se confirma otro número. Una vez regularizado, las correcciones se hacen sobre el definitivo.

La migración agrega una columna nullable; los retornos existentes siguen sin propuesta. Los reenvíos de clientes anteriores mantienen sus identificadores y hashes al omitir el campo o enviarlo vacío.

# Comex

Comex lleva el **expediente de cada embarque**: qué documentos pide según su destino, su
transporte y el cliente, cuáles están listos, con su número y respaldo, y qué falta antes de
que la carga salga. Lee el calendario de embarques y sus cargas **sin modificarlos**: la
operación no sabe que Comex existe.

Sirve en los dos casos de una planta: cuando presta el servicio a exportadores (sigue los
documentos de cada uno) y cuando la empresa exporta por su cuenta. Todo lo que pide se
configura, de modo que otra planta con otros mercados lo use sin cambiar código.

## Cómo se separa de la operación

| Pieza | Dónde | Regla |
| --- | --- | --- |
| Base de datos | Conexión `comex` (por omisión, `<DB_DATABASE>_comex` en el mismo servidor) | Solo Comex escribe aquí. Tablas con prefijo `cx_`. |
| Lectura de la operación | Conexión `operacion_lectura` (la misma de Finanzas) | Sesión `READ ONLY`: la base rechaza cualquier escritura. |
| Código | `app/Comex` | Nada fuera de `app/Comex` lo referencia, tampoco Finanzas. |
| Rutas | `routes/comex.php` (`/api/comex/...`) | Leen la operación y escriben solo en la base de Comex. |
| Respaldos | Disco `local`, carpeta `comex/documentos/<embarque>` | Se descargan sin caché; reemplazar uno conserva el anterior. |
| Oficina | Administración → Comercio exterior → *Expedientes de embarque* y *Configuración Comex* | Módulos de acceso `comex.expedientes` y `comex.configuracion`. |

Las tablas de Comex no tienen llaves foráneas hacia la operación: guardan el identificador
del embarque y del cliente, con una copia del código del embarque y del nombre del cliente.

La base propia la protege la misma base común de Finanzas (`app/Gestion`): cada módulo de
gestión registra su esquema y, al migrar, sus tablas se vacían con un `migrate:fresh`
confirmado de la base operativa o se detienen si quedaron datos sin su registro de
migraciones.

`tests/Feature/Architecture/ComexArchitectureTest.php` vigila estas reglas: ni la operación
ni Finanzas importan nada de Comex, Comex no depende de Finanzas, sus modelos viven en su
base, consulta la operación solo por `LectorOperacion` y ninguna migración cruza llaves entre
las bases. `ExpedientesComexApiTest` comprueba que el panel, el detalle, el registro de un
documento y el packing list solo ejecutan `SELECT` sobre la base operativa.

## Lo que lee de la operación

| Dato | Tabla | Para qué |
| --- | --- | --- |
| Embarque | `embarques` | Fecha y hora, modalidad, estado, nave o vuelo, puerto, contenedor, sello, patentes. |
| Instructivos | `instructivos_embarque` | País de destino (decide los documentos por destino), recibidor, booking, DUS, planilla SAG. |
| Carga | `cargas`, `carga_folios` | Si ya salió de la planta y qué pallets lleva. |
| Pallets | `folios` (`datos_externos.composicion`) | Especie, variedad, calibre, envase, CSG, predio, fecha de embalaje y cajas del packing list. |
| Kilos por caja | `envases_validacion` (por el envase o el artículo de validación) | Kilos netos del packing list. |
| Catálogos | `clientes`, `paises`, `puertos` | Nombres y códigos ISO. |

## Configuración

### Documentos

Cada documento define cuándo se exige:

| Campo | Valores | Efecto |
| --- | --- | --- |
| Se necesita | Antes de la salida · Después de la salida | Lo que falta *antes* marca el embarque como urgente o salido incompleto. |
| Se exige | Siempre · Solo en algunos destinos · Opcional | Con *algunos destinos*, solo si un instructivo va a uno de los países elegidos (código ISO). |
| Transporte | Marítimo, aéreo, terrestre | Si el embarque está *por confirmar*, el documento queda *por definir*. |
| Clientes | Servicio, exportación propia | Por ejemplo, la factura de exportación solo en exportación propia. |
| Para marcarlo listo | Número, fecha de emisión, respaldo | Lo exige el servidor al marcarlo listo. |
| Dato de la operación | Booking, DUS, planilla SAG, sello SAG, SPS, instructivo, contenedor, sello | Se muestra como referencia y se propone como número. No lo marca listo. |

Una base nueva parte sin documentos. *Agregar sugeridos* carga un punto de partida para
fruta fresca (instructivo, booking, CRT, planilla SAG, DUS, guía de despacho, fitosanitario,
BL, guía aérea, factura de exportación, certificado de origen y termógrafo), que luego se
ajusta, desactiva o complementa. Un documento no se borra: se desactiva, y lo ya registrado
en los expedientes se conserva.

### Clientes

| Gestión | Uso |
| --- | --- |
| Servicio (por omisión) | La planta presta el servicio y sigue los documentos del exportador. |
| Exportación propia | La empresa exporta; se suman los documentos marcados para este caso. |
| Sin seguimiento | Sus embarques no aparecen en el panel. |

Los cambios de configuración valen desde ya para todos los expedientes.

## Expediente

Cada documento de un embarque está **pendiente** (sin registro), **en trámite**, **listo** o
**no aplica** (con motivo). Un documento listo cuyo tipo después pasó a pedir algo que no
tiene (por ejemplo, el respaldo) vuelve a contarse como pendiente.

- **Registro**: estado, número, fecha de emisión, observación y respaldo (PDF, JPG, PNG o
  WebP de hasta 10 MB) en una sola operación. El mismo archivo dos veces no se duplica.
- **Versión**: cada guardado compara la versión que vio el usuario; si otra persona cambió
  el documento entretanto, no se pisa y la oficina recarga el expediente.
- **Historial**: cada registro, cambio y respaldo queda con usuario y hora. Reemplazar un
  respaldo deja el anterior disponible.
- **Embarque cancelado**: su expediente se consulta, pero ya no se edita.
- **Temporada**: los documentos se completan aunque la temporada haya cambiado (un BL o un
  certificado llegan semanas después de la salida).

### Alertas del panel

| Alerta | Cuándo |
| --- | --- |
| Salió incompleto | Faltan documentos de antes de la salida y la carga ya salió (despachada o cerrada). |
| Urgente | Faltan documentos de antes de la salida y el embarque es en `COMEX_DIAS_ALERTA` días o menos (2 por omisión). |
| Pendiente | Falta algún documento exigido o hay documentos por definir. |
| Completo | Todos los documentos exigidos están listos o no aplican. |
| Cancelado / Sin seguimiento | Se ocultan por omisión y no cuentan en el resumen. |

El panel consulta hasta 93 días por vez (por omisión, desde una semana atrás hasta tres
semanas adelante).

### Packing list

*Packing list (Excel)* arma la planilla desde la carga del embarque: una fila por pallet, o
por línea de un pallet mixto, con especie, variedad, calibre, envase, categoría, marca,
exportadora, CSG, predio, fecha de embalaje, cajas y kilos netos. La hoja *Corte* trae los
datos del embarque (nave, contenedor, sello, recibidor, destino, booking) y los totales. Los
pallets descartados o reemplazados no se incluyen; si un envase no tiene kilos por caja, la
línea queda sin kilos y el total lo advierte.

### Itinerarios y stacking

**Itinerarios y stacking** (`/oficina/comex/itinerarios`) es una base de salidas armada con
los PDF que envían los forwarders y las navieras: itinerarios de temporada y cuadros de
stacking por nave. Tiene tres pestañas.

**Fuentes PDF.** Quien gestiona reservas sube un PDF. Claude (la conexión Anthropic de
Oficina, con el presupuesto mensual compartido y fuera del límite diario de preguntas) lo
transcribe: emisor, versión y fecha del documento; por cada nave y puerto chileno de salida,
el viaje, el servicio, las navieras, el zarpe, el estado (programada, zarpó, cancelada) y los
arribos con su tránsito; las ventanas de stacking, late y extra late; los cortes documentales
por alcance (China, Hong Kong, otros destinos), y las reglas semanales escritas bajo cada
cuadro («Stacking: desde jueves 08:00 hasta sábado 21:00»). Claude solo transcribe:

- FoliOS revisa lo leído. Son **errores** (impiden publicar) un arribo anterior al zarpe, un
  tránsito de más de 80 días (casi siempre un año mal escrito en el cuadro), un puerto de
  salida que no es chileno del catálogo y la falta de nave, zarpe o fecha de arribo. Son
  **avisos** un tránsito que no calza con el T.T. del cuadro, un zarpe lejos de la fecha del
  documento, un puerto fuera del catálogo y las salidas repetidas.
- Los puertos se reconocen en el catálogo marítimo aunque el PDF los nombre distinto
  («Ningbo» es Ningbo-Zhoushan, CNNGB; «SAI» es San Antonio).
- La persona revisa y corrige en la misma pantalla (nave, viaje, puerto, zarpe, estado y
  arribos; puede agregar o quitar salidas) y publica. Sin conexión a la IA, o si la lectura
  falla, el PDF queda guardado y las salidas se ingresan a mano.
- Publicar una fuente reemplaza la publicada del mismo emisor y tipo cuyos zarpes se cruzan
  con los suyos, y guarda el resumen de cambios (salidas nuevas, quitadas y con zarpe, estado
  o arribos distintos). Un documento con fecha anterior a la versión publicada no la
  reemplaza. Un cuadro de stacking de las semanas 48 y 49 no reemplaza el de las semanas 50 y
  51. Una fuente en revisión se descarta y una publicada se retira, siempre con motivo; nada se
  borra y el PDF queda disponible. Subir el mismo PDF otra vez abre la fuente existente.

**Buscar salidas.** Se elige el destino (código UN/LOCODE o nombre), el rango de zarpes y,
si se quiere, un puerto de salida; por omisión se buscan todos. FoliOS junta lo que publican
las distintas fuentes sobre el mismo zarpe (misma nave y puerto, zarpes a 7 días o menos; o
el mismo puerto, día, destino y naviera con naves distintas) y prevalece el documento más
reciente. Cada salida muestra el arribo al destino y el tránsito, el estado de la recepción
**en el momento de la consulta** (stacking, late o extra late abierto hasta tal hora, por
abrir, cerrada o por confirmar), las ventanas y los cortes documentales (vencidos tachados),
las fuentes y las diferencias entre ellas. Las ventanas publicadas para la nave en un cuadro
de stacking prevalecen; si no hay, se estiman con la regla semanal del servicio y se marcan
como estimadas.

Encima de la tabla, un resumen calculado por FoliOS (sin IA) explica el resultado: cuántas
salidas hay y desde qué puertos; los puertos sin salidas al destino y los servicios
cancelados; la salida que llega primero; la que zarpa después y llega antes; las que reciben
carga en este momento; las que todavía reciben carga con el corte documental vencido, y las
que tienen datos distintos entre fuentes. Si se eligió un puerto sin salidas, avisa cuántas
hay desde los demás. Si no hay salidas en el rango, indica la anterior y la siguiente.

**Destinos.** Ficha de los destinos con salidas desde hoy: cuántas, desde qué puertos, el
tránsito mínimo y máximo, la próxima salida y las navieras.

**Naves al programar embarques.** En el calendario de embarques de Frigorífico, el campo
*Nave / vuelo* sugiere las naves de las fuentes vigentes con zarpe entre 3 días antes y 21
días después de la fecha del embarque (`GET /api/comex/comercial/itinerarios/naves`). Al
elegir una, completa la naviera si está vacía y el puerto de embarque si está vacío y la nave
sale de un solo puerto, y muestra bajo el formulario el zarpe, el viaje, los arribos, si zarpa
antes de la fecha del embarque y si las fuentes difieren. Es solo una ayuda del navegador: el
backend operativo no depende de Comex, el campo sigue siendo libre y quien no consulta Comex
comercial no ve sugerencias.

**Calendario y pantalla de despacho.** `GET /api/comex/despacho/naves` entrega las mismas
naves con sus ventanas de recepción, cortes documentales y el estado actual de la recepción,
para quien consulta las cargas aunque no vea Comex comercial. Es solo lectura y lo usan el
calendario de «Operación ahora» y la pantalla de oficina (ver
`docs/INTERFAZ_OPERACION_AHORA.md`).

**Servicios: frescura, puntualidad y la planta como fuente.** La pestaña *Servicios*
(`GET /api/comex/comercial/itinerarios/servicios`) agrupa las salidas por servicio y muestra:

- **Datos:** hasta qué zarpe cubren las fuentes vigentes y a qué emisor pedir la versión
  nueva. *Por vencer* si cubren menos de 14 días; *Versión antigua* si la última publicación
  tiene más de 21 días; *Sin datos* si no queda ninguna salida futura.
- **Puntualidad:** una misma salida (nave, puerto y zarpes a menos de 10 días) que aparece en
  dos o más versiones publicadas, ya pasado su zarpe, se mide como la diferencia entre el
  zarpe anunciado la primera vez y el último publicado. *A tiempo* es ±1 día. Muestra el
  atraso medio y máximo, las canceladas y los últimos cambios. Las fuentes reemplazadas se
  conservan justamente para esto; las descartadas y retiradas no cuentan.
- **Naves de la planta:** las naves de los embarques marítimos programados (7 días atrás a
  45 adelante, leídos por `LectorOperacion`) se cruzan con las fuentes vigentes. Una nave que
  figura en embarques y en ninguna fuente indica que falta un itinerario: se pide antes de
  quedarse sin stacking. Las que coinciden muestran su zarpe y servicio.

**Proyección por patrón del servicio.** Cuando las fuentes vigentes no cubren todo el rango
buscado, *Buscar salidas* agrega zarpes **estimados, con nave por confirmar**, para los
servicios con patrón reconocible desde un mismo puerto: al menos 3 zarpes publicados con
cadencia semanal o quincenal (dos tercios de los intervalos a ±1 día). El tránsito estimado
es la mediana del publicado hacia ese destino. Se muestran aparte de las salidas reales, con
la base del cálculo, y el resumen pide el itinerario nuevo antes de reservar. La pestaña
*Servicios* muestra en su nombre cuántos servicios y naves de embarques necesitan un
itinerario nuevo.

**Itinerarios por correo.** Los PDF que llegan por correo entran solos a *Fuentes PDF* como
fuentes en revisión: Claude los lee en la cola y alguien los revisa y publica. Nada se publica
sin revisión. FoliOS no lee el buzón: el servicio que ya recibe el correo llama a
`POST /api/comex/itinerarios/correo` con el encabezado `X-FoliOS-Token`.

- Configuración (`.env`):
  - `COMEX_ITINERARIOS_CORREO_TOKEN`: el secreto compartido. Sin él, la ruta responde 404.
  - `COMEX_ITINERARIOS_CORREO_USUARIO`: el correo de un usuario activo que gestione Comex
    comercial, a cuyo nombre quedan las fuentes.
  - `COMEX_ITINERARIOS_CORREO_REMITENTES`: las direcciones o dominios aceptados
    (`@forwarder.cl,ops@naviera.com`). Vacío acepta cualquiera.
- Cuerpo: `remitente` (obligatorio), `asunto`, `recibido_at`, `mensaje_id` y los PDF, como
  archivos `adjuntos[]` (multipart) o como `adjuntos_base64: [{nombre, contenido}]` (JSON).
  Hasta 10 por correo y 10 MB cada uno. Lo que no es PDF se informa como ignorado; un PDF ya
  recibido no se duplica.
- Respuestas: 202 con lo recibido, 200 si todo estaba repetido, 401 si el token no coincide,
  403 si el remitente no está permitido, 422 si no hay adjuntos y 503 si falta el usuario.
- Formas de conectarlo:
  - **Outlook / Microsoft 365:** un flujo de Power Automate «Cuando llega un correo nuevo» con
    filtro de remitente y adjuntos llama a la acción HTTP con `adjuntos_base64` (el
    `contentBytes` de cada adjunto).
  - **Gmail:** un script de Apps Script con disparador cada 10 minutos busca
    `has:attachment filename:pdf label:itinerarios is:unread`, llama a `UrlFetchApp.fetch` y
    marca el correo como leído.
  - **Proveedor de correo entrante** (Mailgun, SendGrid, Postmark): la ruta de entrada
    reenvía a la URL con el token.
- La fuente guarda `origen: correo` y el remitente, el asunto y la fecha, y *Fuentes PDF*
  muestra «Correo de …» como autor. La lectura usa la cola por defecto (`queue:work`); si la IA
  no está configurada, la fuente queda *sin lectura* con el motivo y se completa a mano.

**Búsqueda en línea y registro a mano.** Sirven para lo que ninguna fuente trae: una nave que
la planta está cargando o un destino nuevo.

- **Dónde se busca:**
  - *Servicios → Naves de los embarques de la planta*: cada nave «Sin itinerario» tiene
    **Buscar en línea** (`POST /api/comex/comercial/itinerarios/en-linea/nave` con `nave`,
    `fecha` y `puerto`) y **Registrar a mano**. Un botón las busca todas en orden.
  - *Buscar salidas*: con menos de 3 salidas al destino aparecen **Buscar en línea**
    (`…/en-linea/destino`, hasta 63 días) y **Registrar a mano**.
- **Cómo busca:** Claude usa `web_search` hasta 8 veces, en páginas de navieras, terminales y
  puertos chilenos (`BusquedaItinerarioEnLinea::DOMINIOS`) y en páginas de seguimiento de naves
  (`DOMINIOS_REFERENCIA`: VesselFinder, MarineTraffic, MyShipTracking…), que suelen ser lo único
  indexado de una nave puntual. Si la API pausa una búsqueda larga, se retoma hasta 2 veces.
- **Validación:** una fila se acepta solo si su URL es una página que la búsqueda trajo y si
  trae nave, zarpe válido y puerto chileno. Los arribos sin fecha válida se descartan.
- **Cómo se guarda:**
  - lo encontrado queda como fuente «En línea · <nave o destino>» (origen `web`), con el
    respaldo de la consulta y la URL de cada fila en sus notas;
  - se publica solo si todas las filas vienen de navieras, terminales o puertos y no hay
    errores;
  - si alguna viene de seguimiento de naves, queda en revisión con la nota «Fuente de referencia
    (verificar con la naviera)» y el botón **Revisar y publicar**;
  - una búsqueda nueva de la misma nave o destino reemplaza la anterior.
- **Qué ve el usuario:** el resultado aparece en la misma fila o bloque: el mensaje, la nota de
  Claude sobre qué encontró o por qué no, y los dominios revisados. Sin resultados, se ofrece
  registrar a mano.
- **Costo:** cada búsqueda reserva US$0,12 del tope mensual (`buscar_itinerario_en_linea`,
  fuera del límite diario). Se guarda en caché por 30 minutos y el límite es de 4 búsquedas por
  minuto. `COMEX_ITINERARIOS_MODELO_EN_LINEA` permite usar un modelo mayor solo para esta
  búsqueda.
- **Registrar a mano** (`POST …/fuentes/manual`): un formulario guiado con:
  - nave, viaje, naviera y servicio;
  - puerto de salida y zarpe;
  - apertura y cierre del stacking y corte documental;
  - destinos con su llegada: el puerto se reconoce por nombre o código;
  - quién lo informó.

  FoliOS revisa las fechas antes de guardar: con errores, explica qué corregir y no guarda
  nada. Sin errores, publica la fuente «A mano · <nave>» (origen `sin_pdf`), que reemplaza el
  ingreso anterior de esa nave y queda en la base, el calendario y la pantalla de despacho.
- **Editor de fuentes:** los arribos aceptan la fecha como `2026-12-27`, `27-12-2026` o
  `27/12/2026`.

**Horarios por API de las navieras.** Las navieras adheridas al estándar DCSA Commercial
Schedules 1.0 (Maersk, MSC, CMA CGM, Hapag-Lloyd, ONE, Evergreen, Yang Ming, HMM, ZIM, PIL)
publican sus horarios por API con credenciales que entrega cada una a sus clientes.
`php artisan comex:horarios-navieras` (programado a diario a las 05:47) pide
`GET /v1/vessel-schedules` por cada puerto de `COMEX_NAVIERAS_API_PUERTOS`, para los
próximos `COMEX_NAVIERAS_API_DIAS` días:

- Cada recalada en un puerto chileno con zarpe en el rango es una salida. La fecha usa la
  marca real si existe, si no la estimada y si no la planificada, en hora de Chile. Las
  recaladas siguientes fuera de Chile son los arribos.
- La respuesta se guarda como respaldo y la fuente («<naviera> API», origen `api`) pasa por la
  misma revisión que un PDF. Sin errores se publica sola y reemplaza la versión anterior de esa
  naviera por API; con errores queda *en revisión*. Si la respuesta es idéntica a la última, no
  se crea otra versión.
- Las salidas por API se fusionan con las de los PDF como cualquier otra fuente. Una diferencia
  de zarpe aparece como discrepancia, y la puntualidad por servicio la cuenta.
- Una naviera que falla queda en el log y no detiene a las demás. Sin `COMEX_NAVIERAS_API` el
  comando no hace nada.
- Configuración: `COMEX_NAVIERAS_API` es un JSON con una conexión por naviera
  (`nombre`, `url` base terminada en `/v1`, `encabezado` y `clave` de la credencial, y `extra`
  para otros encabezados). `COMEX_NAVIERAS_API_USUARIO` es el usuario que gestiona Comex
  comercial y a cuyo nombre se publica.

Los puertos se reconocen con el catálogo marítimo de Oficina. Si falla su lectura, se usan
los puertos marítimos incluidos con FoliOS y el servidor registra la excepción; los puertos
incorporados localmente requieren el catálogo operativo.

La consulta la ve quien consulta Comex comercial; subir, revisar, publicar y dar de baja
fuentes lo hace quien gestiona reservas. Las fechas y horas son las locales de Chile. El cupo y
los horarios se confirman siempre con la naviera.

### Verificar un booking en línea

Desde el detalle de una reserva, **Ver salidas en itinerarios** abre la base con el destino
de la reserva, y **Verificar en línea** compara el zarpe, el arribo y los cortes publicados en
los sitios de navieras y terminales para la nave, el viaje y el puerto del booking, con la
fuente oficial y la hora de consulta. Se muestran las discrepancias sin modificar la reserva.
La misma consulta busca alternativas reefer desde San Antonio, Valparaíso, San Vicente y
Coronel. Usa la conexión Anthropic de Oficina con hasta cuatro búsquedas web por consulta y
reutiliza el resultado de una misma consulta durante quince minutos. La API de destinos de
esta búsqueda (`/itinerarios/destinos`) usa los puertos incluidos con FoliOS si falla el
catálogo operativo, e informa esa fuente en `catalogo`.

## Permisos

| Capacidad | Quién |
| --- | --- |
| Consultar expedientes y configuración | Administrador o Consulta con `comex.expedientes` o `comex.configuracion`, o un perfil que los incluya. |
| Registrar documentos | Módulo `comex.expedientes` (rol Administrador sin perfil, o cualquier perfil no de consulta con el módulo). |
| Configurar documentos y clientes | Módulo `comex.configuracion`. |

El perfil inicial de Administrador recibe ambos módulos. Un perfil de Comex típico: rol base
Despachador con *Expedientes de embarque*; quien define los documentos, también con
*Configuración Comex*.

## Instalación en el servidor

1. `php artisan migrate --force` crea la base de Comex si el usuario de la conexión tiene
   permiso `CREATE`. Si no lo tiene, créela antes:

   ```sql
   CREATE DATABASE estiba_wms_comex CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```

2. Comex lee la operación por `operacion_lectura`; el usuario de solo lectura recomendado en
   [Finanzas](FINANZAS.md#instalación-en-el-servidor) sirve para ambos módulos.

3. Los respaldos deben incluir **las tres bases** (operativa, Finanzas y Comex) del mismo
   momento y la carpeta `storage/app/private/comex` con los archivos de los documentos.

4. En *Configuración Comex*, agregue los documentos sugeridos o defina los propios, y
   marque los clientes de exportación propia o sin seguimiento.

| Variable | Por omisión | Uso |
| --- | --- | --- |
| `COMEX_DB_DATABASE` | `<DB_DATABASE>_comex` | Base de Comex. |
| `COMEX_DB_URL`, `_HOST`, `_PORT`, `_USERNAME`, `_PASSWORD` | Los de `DB_*` | Servidor y usuario de la base de Comex. |
| `COMEX_CONEXION_LECTURA` | `operacion_lectura` | Conexión por la que lee la operación. |
| `COMEX_DIAS_ALERTA` | `2` | Días antes del embarque en que lo pendiente de antes de la salida es urgente. |

El reinicio controlado de datos de prueba (Accesos y temporadas) no toca Comex: los
documentos de embarques borrados quedan en su base, pero esos embarques ya no aparecen.

## Próximos pasos

1. Seguimiento y estadísticas: tiempos de cada documento, embarques por mercado y cliente.
2. Exportación propia: recibidores, condiciones de venta, Incoterm, moneda y los datos de la
   factura de exportación (que se emite en el sistema tributario).
3. Liquidaciones al recibidor y a los productores, con tipo de cambio y los servicios de
   Finanzas.

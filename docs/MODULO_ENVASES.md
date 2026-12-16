# Módulo de Envases

## Objetivo

El dominio de Envases controla existencia y cuenta corriente de bins, totes y esponjas asociados a clientes, propiedad y temporada. Sus movimientos se originan principalmente en Romana, Validación MP y guías internas de despacho.

```text
recepción / compra / arriendo
→ movimiento de existencia y cuenta corriente
→ revisión
→ disponibilidad
→ guía interna GDE-* en borrador
→ reserva FIFO de existencia
→ confirmación o cancelación
→ eventual anulación compensatoria
```

Envases es un dominio independiente de los folios de Frigorífico y del inventario de Materiales.

## Interfaces

La cuenta corriente permite registrar **aperturas y ajustes con signo**, con permiso de administrador y acceso al módulo de cuenta de envases. Un saldo positivo significa que la planta debe envases al cliente; uno negativo significa que el cliente debe envases a la planta. No se limita el saldo a cero.

Desde «Saldos → Registrar apertura o ajuste» se seleccionan cliente, tipo de envase, propiedad, cantidad entera con signo, fecha efectiva, referencia y motivo. La apertura se admite una vez por cliente, temporada, tipo y propiedad y debe preceder al primer movimiento de esa cuenta. Si una apertura es errónea, se revierte y se registra un ajuste: la apertura original permanece en el historial.

Estos asientos siempre tienen `signo_existencia = 0`: modifican obligaciones de devolución y no crean stock ni disponibilidad para despachar. Las compras, recepciones y salidas físicas continúan con sus controles operativos. Una obligación de envases propios tampoco equivale a una compra o ingreso físico.

Los ajustes se registran en la temporada activa, con fecha efectiva transcurrida dentro de su vigencia. Conservan usuario, hora de registro, motivo y referencia. El UUID de operación hace idempotentes los reintentos y rechaza reutilizaciones con datos distintos. «Revertir asiento» crea una única contrapartida con fecha igual o posterior al original; nunca edita o borra el movimiento. Las temporadas históricas siguen siendo de consulta.

El kardex y los estados de cuenta incluyen estos asientos con signo. Recibidos/entregados representan efectos de cuenta y los asientos identificados como apertura, ajuste o reversa no acreditan entrega física. La fuente financiera `envases_movimiento` permite seleccionar el tipo de movimiento; para arriendos por días se puede acordar cantidad diaria y término de período en Finanzas. La obligación de cuenta no se interpreta automáticamente como existencia arrendada.

```text
/oficina/envases/cuenta-corriente
/oficina/envases/despachos
```

La primera oficina consulta movimientos confirmados y reservas. La segunda crea, edita, cancela, confirma y anula guías internas de salida, además de generar sus respaldos PDF.

## Tipos de envase

El alcance actual trata como líneas independientes:

- bins;
- totes;
- esponjas.

No se agregan cantidades de tipos diferentes como una única unidad.

## Propiedad

Cada movimiento o línea identifica su régimen de propiedad:

### Propia

El envase pertenece a la empresa operadora.

### Del cliente

El envase pertenece al cliente relacionado con la recepción o despacho.

### Arrendada

El envase pertenece a un tercero o arrendador. Su cuenta debe conservarse aunque el envase se despache hacia otro cliente.

La propiedad determina qué trazabilidad de origen es obligatoria y qué cuenta se afecta.

## Cuenta corriente

La cuenta corriente se explica mediante movimientos firmados.

Cada movimiento conserva, según corresponda:

- temporada;
- cliente;
- tipo de envase;
- cantidad con signo;
- propiedad;
- origen o documento relacionado;
- fecha y hora;
- usuario;
- estado de revisión;
- observación.

Un saldo nunca se corrige eliminando un movimiento anterior. Las anulaciones y correcciones se realizan mediante nuevos asientos compensatorios.

Cada movimiento tiene dos efectos:

- **En la cuenta del cliente** (`signo_cuenta`): `+1` deja envases del cliente a cargo de la planta y `-1` los entrega al cliente. La compra de envases propios usa `0`, porque no le debe nada a ningún cliente.
- **En la existencia física** (`signo_existencia`): `+1` entra a la planta y `-1` sale.

Por eso los envases propios no aparecen en los saldos de clientes. Se ven en **Existencia** y en lo entregado a cada cliente.

### Vistas de la oficina

- **Saldos:** agrupados por cliente y tipo de envase. No muestran filas en 0 de la compra de envases propios. Si al cliente se le entregaron envases propios en la temporada, la línea lo indica.
- **Existencia:** envases en planta por tipo y propiedad (propios, arrendados y de clientes), reservados en guías borrador y disponibles. Para los propios muestra lo ingresado, lo entregado a clientes y lo que queda en planta, y lista los propios entregados a cada cliente. Es de toda la planta en la temporada seleccionada; no depende del cliente ni de las fechas.
- **Movimientos:** cada fila muestra el tipo de movimiento, el efecto en la cuenta (`—` si no la mueve) y el efecto en la existencia. Se ven los 300 más recientes.

Las recepciones no distinguen si vuelven envases propios o del cliente. Por eso de los propios se informa lo entregado (despachado, neto de anulaciones) y no lo que el cliente tiene hoy.

Las fechas **desde** y **hasta** de los filtros son días de planta (`app.operational_timezone`). Un movimiento a las 23:30 del día 7 cuenta en el 7, aunque en UTC ya sea el 8.

### Exportaciones y reportes a clientes

- **Excel de movimientos** (botón `↓ Excel` en Movimientos): trae todos los movimientos de los filtros aplicados, sin el límite de 300. Incluye documento, tipo de movimiento, propiedad, efecto en cuenta, **saldo de cuenta acumulado**, efecto en existencia, revisión y correcciones. El saldo acumulado es el de la cuenta del cliente en la temporada, aunque el filtro muestre un período: la primera fila de un período parte del saldo que traía.
- **Estado de cuenta** (acción de cada cliente en Saldos), en PDF o Excel, para enviarlo al cliente. Toma la temporada y las fechas aplicadas. El resumen por tipo de envase muestra saldo inicial, recibidos, entregados y saldo final, y separa los entregados en propios de la planta, arrendados y del cliente. El detalle trae cada movimiento con su saldo. Se cumple saldo inicial + recibidos − entregados = saldo final. El documento es informativo, no tributario.
  - **Excel «CC ENVASES»** (requerimiento del 15-11-2026, sobre la vista ODBC_CTA_CTE_ENVASES):
    - **Columnas, en este orden:** *Fecha (dd-mm-aaaa) · Tipo de movimiento · N.º guía · CSG · Productor (razón social) · Chofer · Patente camión · Patente rampla · Bins propios · Bins arrendados · Totes propios · Totes arrendados · Esponjas propias · Esponjas arrendadas*. Las columnas de bodegas, el total general, los precios y los pagos no van.
    - **Columnas extra:** «Del cliente» es una tercera propiedad en FoliOS. Esos envases (*Bins del cliente*, …) y los demás tipos (esponja de tote, smartpick, caja 3/4, pallet cosechero) van en columnas al final, solo si el corte los tiene. Así las 14 columnas no cambian y ningún envase se pierde.
    - **Filas:** una por guía y CSG. Una guía con envases propios y arrendados va en una sola fila, con cada cantidad en su columna. Una guía con varios CSG sale en una fila por CSG.
    - **Chofer y patentes:** son los del viaje, sea la recepción en Romana (ingreso y destare) o la guía de despacho. Si la rampla no está informada, la celda queda vacía.
    - **Signos y formato:** entradas en positivo y salidas en negativo, con el signo de la cuenta corriente. Enteros con separador de miles y negativos en rojo; guía, CSG y patentes van como texto. El encabezado queda congelado y con autofiltro. La hoja se llama *CC ENVASES*.
    - **Sin filas de subtotal ni de saldo inicial:** con un período, el saldo anterior va en la hoja Corte. También va en Corte, señalado, todo envase cuya propiedad no se pueda identificar; no se le asigna una.
    - **Actualización:** se genera con los movimientos vigentes en cada descarga. La conexión directa por Power Query queda para diseñarla aparte con TI.
  - **Solo algunos envases.** Al descargar se abre un diálogo para marcar qué envases incluye el documento (por ejemplo, solo esponjas, solo bins, o bins y totes) y elegir PDF o Excel. Vienen marcados los envases con saldo del cliente en la vista. Cada envase lleva su propia cuenta, así que el documento trae los movimientos, el resumen, los saldos y el detalle por CSG solo de los envases marcados, sin cambiar sus cifras. El PDF lo dice en la cabecera (*Envases: Bins plástico, Tote*), el Excel en la hoja Corte (fila *Envases*), y el nombre del archivo agrega los envases (`…-bins-totes.pdf`). Marcar todos es el estado de cuenta completo. En la API: `tipos_envase[]` en `GET /api/envases/cuenta-corriente/estado-cuenta`; sin indicarlo, todos.

El estado de cuenta es la vista del cliente; la trazabilidad interna completa está en el Excel de movimientos:

- **Préstamo interno de bins de planta.** No aparece: el préstamo y su devolución quedan en el Excel de movimientos (ver más abajo).
- **Anulaciones y correcciones.** Una guía anulada no aparece: ni el despacho ni su anulación. Una corrección (de cantidad, de propiedad o de la devolución en recepción) se aplica sobre el movimiento que corrige y no sale como línea propia. Lo que queda en 0 desaparece. Una anulación histórica sin referencia al despacho se informa como descuento de lo entregado (salida con signo negativo).
- **Una línea por guía.** Las líneas de un mismo documento, envase y propiedad se suman (una guía con varios orígenes es una sola entrega).
- **Número de guía.** En los despachos se informa el N° de la guía emitida en el sistema de facturación. Si una guía antigua no lo tiene registrado, se muestra el GDE-… interno.
- Como las anulaciones se aplican sobre el movimiento original, un estado de cuenta de un período ya enviado puede cambiar si después se anula una guía de ese período.
- **Patente rampla en el despacho** (15-11-2026): la guía de despacho de envases tiene *Patente rampla*, opcional, igual que la patente del camión. Sale en el PDF de la guía y en el Excel de la cuenta corriente.
- **Orden por razón social** (14-11-2026). El resumen y el detalle por productor van ordenados por razón social y, dentro de ella, por CSG, para que los CSG de una misma razón social queden juntos y no entre los de otros productores. La razón social se compara sin tildes, mayúsculas ni puntuación (*Agrícola Sur S.A.* = *AGRICOLA SUR SA*). Después van los CSG sin nombre y al final *Sin productor asociado*. En el resumen, los CSG de una razón social quedan en la misma hoja cuando caben en una.
- **Detalle por productor (CSG)** (13-11-2026). Después de los resúmenes, el PDF no va en un solo orden cronológico: va agrupado por CSG, en el orden del resumen por productor, y dentro de cada CSG en orden cronológico. Así se evita leer una entrega como si fuera la salida de la guía que estaba justo encima. Caso: la guía de salida 2300 era del destare de REC-2611-0024 (guía 1526) y aparecía bajo la guía 12520 de otro camión.
  - Cada documento dice qué es, sin interpretaciones:
    - *Guía de ingreso N° 12520 · Chofer FABIAN URDILES (RUT 21.267.505-9)*, con la recepción y el camión: *Ingreso con fruta · Recepción REC-2611-0026 · Camión RY3495 · carro GRJB65*;
    - *Guía de salida N° 2300 · Chofer IGNACIO DURAN*, con su origen: *Entregados en el destare · Destare de REC-2611-0024 (guía de ingreso 1526) · Camión KSBB99 · carro JP2999*;
    - *Guía de despacho N° …*, con el chofer, el camión y el número interno del despacho.
  - La columna **Saldo del CSG** acumula por envase el saldo de ese productor desde su saldo inicial. Cada CSG cierra con **Total del CSG en el período**, igual a su fila del resumen por productor. El resumen se arma con las mismas atribuciones del detalle.
  - **Atribución, sin prorrateos.** El ingreso con fruta va al CSG de la recepción. Si hay varios CSG, se reparte según lo validado por guía o por recepción cuando cuadra con lo ingresado, y cada parte dice «Guía compartida con CSG …: aquí solo la parte de este productor». La entrega en el destare va al CSG de la recepción si es uno solo; si el camión trae varios, al CSG que Romana indicó en el destare («Entregados a CSG … (camión con N CSG)»). El despacho va al productor de la guía. El ajuste de cuenta de una recepción va al CSG que se indicó al ajustar; el de entregados, al de la salida. Lo demás va a **Sin productor asociado**: ajustes, aperturas, correcciones, entregas de recepciones antiguas con varios CSG sin productor indicado e ingresos cuyo reparto no cuadra.

El envío por correo no está implementado: requiere configurar un servidor de correo y registrar el correo de cada cliente. Por ahora el estado de cuenta se descarga y se envía por fuera.

## Orígenes de movimientos

Pueden existir movimientos asociados a:

- recepción de fruta con envases;
- recepción exclusiva de envases;
- compra;
- arriendo;
- devolución de envases de un productor (CSG);
- devolución de envases de un comprador de fruta comercial sin CSG;
- confirmación real de Validación MP;
- guía de despacho;
- anulación de guía;
- préstamo interno de bins de planta y su devolución;
- ajustes expresamente autorizados.

Romana conserva la cantidad declarada. Validación MP confirma la cantidad real y deja visible la diferencia.

## Devolución de envases de un comprador sin CSG

Los compradores de fruta comercial se llevan bins y después los devuelven a la planta, pero no tienen CSG. En Romana, el ingreso **Solo envases** tiene el concepto **Devolución de envases de comprador de fruta comercial (sin CSG)**. Antes se registraban como compra y quedaban como envases propios, sin abonar la cuenta del cliente.

- **Datos del comprador:** RUT (validado y guardado sin puntos, `76123456-0`) y razón social (en mayúsculas). Se sugieren los compradores que ya devolvieron envases de ese cliente; al escribir un RUT conocido, se completa su última razón social.
- **Guía de salida devuelta:** es opcional. **Buscar salida** encuentra guías de despacho de envases y destares del cliente, igual que en la devolución de productor, y también **despachos comerciales confirmados** (DC-* o N° de guía SII). Un DC precarga la razón social del destinatario y los envases, y advierte que ese despacho **no descontó envases de la cuenta del cliente**.
- **Efecto:** es una devolución de envases como la de productor. Abona la cuenta del cliente (+) y la existencia (+) con la propiedad de cada envase. El control de fechas contra la salida es el mismo.
- **Atribución:** el comprador viaja con la forma de un productor, con código «RUT 76.123.456-0» (`CompradorEnvases`), y aparece como **Comprador: RAZÓN SOCIAL (RUT)** en su propio grupo, nunca en «Sin productor asociado». Esto vale para:
  - Kardex y Saldos;
  - el estado de cuenta en PDF;
  - el Excel por productor, donde la columna CSG queda vacía.
- **Correcciones:** se hacen desde Romana, con la edición o la corrección de la recepción, que también permite cambiar el origen entre productor y comprador. **Corregir propiedad** y **Asociar devolución CSG** de Cuenta Envases no aplican a estas devoluciones y responden con un aviso.
- **API:** `concepto_envases: devolucion` con `devolucion_origen: comprador`, `devolucion_comprador_rut` y `devolucion_comprador_nombre`. Sin origen se asume productor, como hasta ahora. Las sugerencias se obtienen con `GET /api/envases/devoluciones/compradores/{cliente}`.
- **Pendiente:** al confirmar un despacho comercial no se descuentan envases. Si los bins salen por esa vía, la devolución del comprador sube el saldo del cliente.

## Préstamo interno de bins de planta

Un bin lleva normalmente hasta 24 totes de cereza. A veces el campo manda más (28, 30 o 31) apilados sobre los mismos bins para no enviar otro. La planta necesita un bin más para procesar esa fruta, así que agrega uno propio y se lo presta a la cuenta del cliente.

**En la PDA (Validación MP).** Al contar, la PDA sugiere los bins que faltan con la referencia de la especie:

```text
bins de planta sugeridos = máx(0, ⌈totes / totes por bin⌉ − bins recibidos)
```

Con 1 bin y 31 totes, a 24 por bin, sugiere 1. El validador confirma, cambia o deja 0. Es solo una sugerencia: no bloquea nada. Si la recepción se segrega, cada segmento indica sus bins de planta y el total es la suma. El campo aparece cuando la recepción trae totes, y no se admite en recepciones solo de envases.

La referencia «Totes por bin» se configura por especie en **Administración → Reparto del neto por especie**, junto a los pesos de referencia. Cereza parte con 24. Sin referencia no hay sugerencia, pero el validador puede indicar los bins igual.

**En la cuenta corriente.** Se registran dos asientos con referencia a la recepción:

| Movimiento | Envase y propiedad | Cuenta | Existencia | Cuándo |
|---|---|---:|---:|---|
| Préstamo interno de bins de planta | Bins, propia | −N | 0 | Al confirmar Validación MP |
| Devolución interna de bins de planta | Bins, propia | +N | 0 | En el destare, antes de la salida de envases; lleva el N° de la guía de salida |

El efecto neto es 0 y la existencia de la planta no cambia, porque esos bins nunca salen. El camión se lleva sus propios envases (por ejemplo 1 bin y 31 totes) como cualquier destare:

- **Mismos envases:** la cuenta del cliente queda en 0.
- **Se lleva 2 bins:** la salida descuenta 2 y la cuenta queda en −1. El cliente debe 1 bin.
- **Sale vacío:** la planta le sigue debiendo 1 bin y 31 totes.

En el pesaje acumulativo, Romana cierra antes de Validación MP, así que el préstamo y su devolución se registran juntos al validar.

**Dónde se ve.**

- Kardex, Saldos y Excel de movimientos: muestran ambos asientos. Mientras el camión sigue en planta, Saldos descuenta el bin prestado.
- Estado de cuenta: no lo muestra, porque es trazabilidad interna.
- Finanzas: la fuente `envases_movimiento` permite filtrar el tipo «Préstamo interno de bins de planta» si se decide cobrar ese servicio.
- Romana: indica en el expediente y en el destare los bins prestados y si ya se devolvieron.
- Lote: suma esos bins a sus envases primarios para hidrocooler, cámara y Fruta a proceso. El kilaje y el reparto del neto siguen saliendo de los envases recibidos.

## Revisión

Los movimientos pueden ser revisados u observados por perfiles autorizados.

La revisión:

- no elimina el movimiento;
- identifica al revisor;
- conserva fecha y observación;
- permite distinguir un asiento verificado de uno pendiente o cuestionado.

## Guía interna de despacho

La salida se documenta mediante:

```text
GDE-AAMM-NNNN
```

La guía registra:

- temporada;
- cliente destino;
- fecha y hora de salida;
- líneas de bins, totes y esponjas;
- cantidad;
- propiedad;
- movimiento o saldo de origen cuando corresponde;
- observación;
- usuarios responsables.

La guía es un documento operacional interno. No debe presentarse como factura, guía tributaria o DTE legal.

### Guía de despacho emitida

La guía de despacho tributaria se emite en el sistema de facturación, fuera de FoliOS. El GDE-… sigue siendo la referencia interna de la reserva y la trazabilidad; el número que ve el cliente es el de la guía emitida.

- **Al confirmar la salida** FoliOS pide el N° de la guía emitida (obligatorio) y permite subir su archivo (PDF, JPG, PNG o WebP, hasta 10 MB). El archivo también se puede subir después.
- **Formato.** Se quitan espacios, puntos de miles y ceros a la izquierda: «0012.345» queda como 12345. Se aceptan letras y guion, hasta 20 caracteres.
- **Único.** Un mismo número no puede quedar en dos guías de FoliOS.
- **Guías confirmadas antes de este cambio** muestran «Falta registrar el N° de la guía emitida» y la acción **Registrar N° de guía**. Corregir un número ya registrado exige motivo. Cada registro y corrección queda en los eventos de la guía.
- **Archivo.** Reemplazar el archivo no borra el anterior: queda en el historial de la guía con su huella SHA-256. Se descarga desde la guía (Despacho Envases) y desde el movimiento (Cuenta Envases, «↓ Guía emitida»).
- El PDF interno muestra el N° de la guía emitida.
- Los archivos se guardan en el disco `local`, en `envases/guias-despacho/{guia}`. El reinicio operacional de la temporada los borra junto con las guías. El archivo de temporada no los incluye; se respaldan con el resto de `storage/app/private` del servidor.

## Estados de la guía

```text
borrador
confirmada
cancelada
anulada
```

### Borrador

- permite preparar, revisar y editar las líneas;
- asigna orígenes FIFO y reserva disponibilidad;
- no modifica todavía la existencia física ni la cuenta corriente;
- puede cancelarse sin generar movimientos.

### Confirmada

- descuenta la existencia física;
- genera el movimiento negativo de cuenta corriente;
- queda inmutable;
- conserva la hora exacta de salida.

### Cancelada

- libera la reserva del borrador;
- conserva el motivo, usuario y fecha;
- no genera movimientos de existencia ni cuenta corriente.

### Anulada

- conserva la guía confirmada y su historia;
- genera movimientos compensatorios;
- no borra ni edita los asientos originales.

## Reglas de stock

1. No se confirma una cantidad superior a la existencia compatible.
2. Las líneas duplicadas incompatibles se rechazan.
3. El consumo conjunto de varias líneas no puede exceder el saldo.
4. La propiedad y el movimiento de origen deben coincidir con la línea.
5. Una guía histórica no se confirma ni anula desde otra temporada activa.
6. Una anulación no puede duplicar la devolución del mismo movimiento.

## Idempotencia

La creación utiliza UUID y hash del payload. Las transiciones posteriores se serializan mediante bloqueo transaccional y estado terminal.

- mismo UUID y mismo contenido al crear: resultado existente;
- mismo UUID y contenido diferente: conflicto;
- doble confirmación: no duplica el descuento;
- doble cancelación: no modifica nuevamente la reserva;
- doble anulación: no duplica la compensación.

La oficina incorpora un fallback UUID v4 basado en `crypto.getRandomValues()` para navegadores de red local que no exponen `crypto.randomUUID()`.

## Temporada y cliente

- Las guías y movimientos conservan su temporada.
- La operación vigente se filtra por la temporada global activa.
- El historial de otra temporada permanece consultable, pero no se modifica desde el ciclo actual.
- Los clientes provienen del maestro global administrado desde Accesos.
- Los documentos guardan la referencia y snapshots necesarios para conservar la historia.

## API

### Cuenta corriente

```http
GET  /api/envases/cuenta-corriente/catalogos
GET  /api/envases/cuenta-corriente/movimientos
GET  /api/envases/cuenta-corriente/movimientos/excel
GET  /api/envases/cuenta-corriente/estado-cuenta?cliente_id=…&formato=pdf|xlsx
POST /api/envases/cuenta-corriente/movimientos/{movimiento}/revisar
POST /api/envases/cuenta-corriente/movimientos/{movimiento}/corregir-propiedad
POST /api/envases/cuenta-corriente/movimientos/{movimiento}/corregir-cantidad
GET  /api/envases/cuenta-corriente/movimientos/{movimiento}/reasignacion
POST /api/envases/cuenta-corriente/reasignaciones
POST /api/envases/cuenta-corriente/reasignaciones/{reasignacion}/deshacer
GET  /api/envases/cuenta-corriente/movimientos/{movimiento}/reasignacion-productor
POST /api/envases/cuenta-corriente/reasignaciones-productor
GET  /api/envases/devoluciones/productores/{cliente}
GET  /api/envases/devoluciones/salida?cliente_id=…&numero=…
```

### Guías de despacho

```http
GET  /api/envases/guias-despacho/catalogos
GET  /api/envases/guias-despacho
GET  /api/envases/guias-despacho/{guia}
GET  /api/envases/guias-despacho/{guia}/documento
GET  /api/envases/guias-despacho/{guia}/comprobante-anulacion
GET  /api/envases/guias-despacho/{guia}/archivo-guia
POST /api/envases/guias-despacho
PUT  /api/envases/guias-despacho/{guia}
POST /api/envases/guias-despacho/{guia}/confirmar        (numero_guia_despacho obligatorio)
POST /api/envases/guias-despacho/{guia}/cancelar
PUT  /api/envases/guias-despacho/{guia}/numero-guia      (numero_guia_despacho, motivo al corregir)
POST /api/envases/guias-despacho/{guia}/archivo-guia     (multipart: archivo)
POST /api/envases/guias-despacho/{guia}/anular
```

Todas las rutas requieren `auth:sanctum` y el Gate específico de consulta, revisión o gestión.

### Corrección de cantidad después de Validación MP

Desde **Cuenta Envases → Movimientos**, solo un administrador puede reducir la cantidad de un ingreso `solo_envases` validado de la temporada activa. Se exige `cantidad_correcta` (entero positivo menor que la original) y `motivo` (10 a 2000 caracteres). La corrección se rechaza si existen guías, reservas, otros movimientos vinculados, correcciones anteriores o diferencias entre recepción, validación e ingreso. Los despachos propios sin origen también requieren conciliación manual.

La operación conserva el movimiento original y agrega un asiento negativo vinculado con motivo, usuario, fecha, cantidad previa y cantidad corregida. Actualiza el detalle de recepción, el saldo y la existencia física. Las recepciones `solo_envases` no crean segmentos de lotes. La acción admite una sola corrección por recepción y no elimina movimientos históricos.

La versión FoliOS mostrada bajo el lema en la navegación de Oficina se obtiene de `mobile/app.json` al crear la configuración de Laravel; tras desplegar una versión nueva se limpia la caché de configuración.

### Corrección de propiedad después de Validación MP

En **Cuenta Envases → Movimientos**, el administrador puede abrir **Corregir propiedad** en un ingreso de `solo_envases` validado durante la temporada activa. Indica `concepto_envases` (`arriendo` o `compra`) y un `motivo` de 10 a 2000 caracteres. La operación modifica el concepto de la recepción y crea, por cada tipo de envase validado, un asiento que deja en cero el ingreso original y un ingreso con la propiedad correcta. La cantidad física total no cambia. El ingreso original y la trazabilidad (motivo, usuario, fecha e identificador de origen) permanecen en el kardex.

Se rechaza la corrección si alguna línea de esa recepción figura en una guía, incluso si la guía se canceló o anuló; también se bloquea ante salidas propias históricas sin origen trazable. No se puede corregir dos veces la misma recepción. Si la recepción contiene varios tipos de envase, se corrigen todos juntos, porque Romana guarda un único concepto de propiedad para toda ella. La corrección no requiere una migración nueva ni reconstruir los movimientos anteriores. Tras desplegarla, cierra sesión y vuelve a entrar para actualizar las capacidades de la cuenta administrativa.

### Devolución de envases de un productor (CSG)

Cuando un productor devuelve envases que salieron con una guía (por despacho o en el destare de Romana), el ingreso debe abonar su cuenta y no quedar como arriendo sin CSG. Caso que lo originó: la guía 2324 despachó 13 bins, 14 esponjas y 312 totes a CSG 90624; el camión reingresó con esos envases y se registró como arriendo, con lo que el estado de cuenta del productor mostraba esa deuda de más.

- **En Romana**, una recepción de `solo_envases` admite el concepto `devolucion`. Exige el productor CSG asociado y activo para el cliente, y la propiedad de cada envase (del cliente, propio o arrendado). La guía de salida devuelta es opcional; **Buscar salida** precarga productor, cantidades y propiedad desde lo que salió con esa guía. Como la fecha retroactiva conserva la hora del registro, una devolución admite `hora_ingreso` con la hora real.
- **En Cuenta Envases**, la acción **Asociar devolución CSG** de un ingreso de `solo_envases` ya validado lo convierte en devolución, con el mismo circuito de **Corregir propiedad**: un asiento deja en cero cada ingreso original y otro registra la devolución (`devolucion_envases`) con la propiedad de cada tipo, en la fecha y hora real del reingreso. La recepción guarda el productor, la guía devuelta y la nueva fecha, y Romana registra el antes y el después como corrección administrativa.
- La devolución mueve la cuenta (`signo_cuenta = 1`) e ingresa existencia como origen disponible para despachos. El total del cliente no cambia al asociar un arriendo: el saldo pasa de la línea sin CSG al productor. En el estado de cuenta y su resumen por CSG figura como «Devolución de envases · CSG … · devuelve guía …».
- Si se indica la guía devuelta y existe su salida, la devolución no puede quedar antes de esa salida. Aplican los mismos bloqueos de **Corregir propiedad**: una sola corrección por recepción, y ninguna si alguno de sus ingresos ya figura en una guía o reserva.
- Requiere la migración `2026_11_13_150000_asociar_devolucion_csg_a_recepciones_envases`.

### Productor que recibe los envases del destare (camión con varios CSG)

Cuando Validación MP deja más de un CSG en la recepción y el camión sale con envases, el destare de Romana exige **Productor (CSG) que recibe los envases** (`salida_productor_csg`, uno de los CSG de la recepción). Si el camión sale vacío, o la recepción tiene un solo CSG, no se pide. Se guarda una copia del CSG en `recepciones_romana.salida_productor_snapshot` (código, nombre y productor), y la salida se atribuye a ese productor:

- en el resumen y el detalle por CSG del estado de cuenta, y en la columna de productor de la línea de salida;
- en el ajuste solo de cuenta de los entregados;
- en **Buscar salida** de una devolución, que precarga ese productor.

Ejemplo: entraron 36 bins, 2 del CSG A y 34 del CSG B, y salieron los 36 con el CSG B. En la cuenta, A queda con +2 (devolvió 2) y B con −2 (se llevó 36 y trajo 34).

**Corregir salida** de Romana permite cambiarlo. En las recepciones ya cerradas sin productor, la **Corrección administrativa** completa lo pide en su sección de destare. Cambiar solo el productor no mueve envases, lotes ni kilos, así que funciona aunque los lotes tengan entregas a proceso. Requiere la migración `2026_11_13_220000_productor_salida_destare_recepciones_romana`.

### Ajuste solo de la cuenta de envases de una recepción (administración)

La corrección completa de una recepción validada (Romana → **Corrección administrativa**) rehace guías, conteos, destare y kilos, y se bloquea cuando un lote ya tiene entregas a proceso. Para los errores de conteo de envases que se descubren después, el mismo diálogo tiene el modo **Solo cuenta de envases**. No cambia guías, lo declarado, Validación MP, lotes, destare, kilos ni la existencia física: solo la cuenta corriente del cliente.

- Solo administración (`corregir-recepciones-validadas`), en recepciones validadas, no anuladas, de la temporada activa. No aplica a la compra de envases propios, que no mueve la cuenta. Ruta: `PUT /api/romana/recepciones/{recepcion}/ajuste-cuenta-envases` con `operacion_id`, `version_conocida`, `motivo` (10 a 2000 caracteres), `productor_csg` y `envases[]` con `tipo_envase`, `recibidos` y `entregados` correctos. El estado editable viaja en `cuenta_envases` de `GET …/correccion-integral`.
- Por envase se ven tres cifras: **Registrado** (lo que dejó la recepción: Validación MP y destare), **En cuenta hoy** y **Correcto**. Los entregados solo se ajustan si la recepción tiene destare y su salida no está conciliada con un despacho; en ese caso se corrigen en el despacho.
- Cada envase y lado queda con **un solo ajuste vigente contra lo registrado**: un asiento `ajuste_cuenta` con `signo_existencia = 0`, enlazado a la recepción (`documento_tipo = ajuste_cuenta_recepcion`), fechado un segundo después del ingreso o de la salida originales. Al ajustar de nuevo, el anterior se reversa en su misma fecha y se reemplaza; volver a lo registrado lo deja sin efecto. Los asientos guardan motivo, usuario, hora real del registro, lo registrado y lo correcto, y Romana deja el evento `ajuste_cuenta_envases`.
- **Estado de cuenta**: el ajuste va en su propia línea, con signo y en su lado (−2 en recibidos no se lee como 2 entregados): *Ajuste a la guía de ingreso N° … · Ajuste de recibidos por administración · Recepción REC-… · registrado el …*. El motivo no sale en el estado de cuenta, que es formal e informativo: es trazabilidad interna y queda en el RPR-01, el kardex (Excel de movimientos) y el expediente de la recepción. Los ajustes reemplazados no aparecen. En el detalle por CSG, el ajuste de recibidos va al CSG de la recepción; si tiene varios, al que indica el administrador. El de entregados va al CSG que recibió la salida del destare.
- **RPR-01**: las observaciones agregan *Cuenta de envases ajustada por administración (fecha): Bins plástico recibidos 4 → 3. Motivo: …*. Lo recibido del documento sigue siendo lo validado.
- **Bloqueos de la corrección completa**: un ingreso que ya salió en un despacho, o que tiene otra corrección, solo bloquea si cambia el conteo o la propiedad de ese envase. Cambiar la guía o el CSG de la salida no se bloquea; para corregir la cuenta de ese envase se usa «Solo cuenta de envases».
- **Para no corregir dos veces**: la corrección completa rechaza cambiar el conteo o la salida de un envase con ajuste vigente, y **Corregir cantidad** o **Corregir propiedad** en Cuenta Envases rechazan una recepción con ajuste vigente. Primero se deja la cuenta como lo registrado desde Romana. **Corregir saldo anterior** no aplica a estos ajustes; **Revertir asiento** sí, y conserva la recepción. Un ajuste ya revertido no impide anular la recepción.

- **CSG que recibió los entregados** (15-11-2026). Un camión con varios CSG destarado antes del 13-11-2026 no tiene declarado a qué productor se entregaron los envases de la salida, así que el estado de cuenta muestra la salida en *Sin productor asociado*. En «Solo cuenta de envases», la sección *Entregados en el destare* trae el selector **CSG que recibió los entregados**, con los CSG del camión. Se guarda aunque no cambie ninguna cantidad: actualiza el productor de la salida, igual que si se hubiera elegido en Romana, y queda en el evento del expediente con el antes y el después. Los ajustes de entregados siguen siempre al CSG de la salida, también los anteriores. Si la salida está conciliada con un despacho, el productor se corrige en ese despacho. Para llevar la salida a un productor de fuera del camión o a otra cuenta, se usa «Reasignar guía».

### Reasignar una guía a otro productor o cuenta corriente (administración)

Pedido del encargado de cuentas corrientes (14-11-2026): mover una entrada o salida de envases entre productores CSG o entre cuentas corrientes sin tocar kilos, Validación MP, lotes ni cantidades. En Cuenta Envases → Movimientos, la acción **Reasignar guía** de un ingreso con fruta, una devolución o un arriendo, de la salida del destare o de un despacho abre el diálogo.

- **Qué se mueve: la guía completa**, con lo vigente de la cuenta, es decir con sus correcciones y ajustes ya aplicados. Puede ser el ingreso de una recepción, la salida del destare (lado entregados) o un despacho de envases. En un camión con varias guías de ingreso, cada guía es un documento y se elige cuál se mueve. Esto vale cuando lo validado por guía cuadra con lo ingresado, que es como las separa el estado de cuenta; si no cuadra, se mueve la recepción completa.
- **Destino**: una cuenta corriente activa (la misma u otra) y un productor CSG activo de esa cuenta. Se pide motivo (10 a 2000 caracteres). Solo administración (`ajustar-cuenta-envases`), en la temporada activa, con la recepción validada y cerrada (con destare) o el despacho confirmado.
- **Asientos**, sin efecto en la existencia física:
  - `reasignacion_salida` descuenta la guía de donde estaba, en la fecha de su asiento. Se suma a ese asiento como una anulación, así el estado de cuenta de origen ya no la muestra.
  - `reasignacion_entrada` la deja en la cuenta de destino con el productor elegido y la fecha de la guía.
  - Los dos llevan `documento_tipo = reasignacion_envases` y el número de la guía. La tabla `reasignaciones_envases` guarda cada reasignación y su deshacer, con origen, destino, envases, motivo, usuario y hora. La vigente dice dónde está hoy la guía.
- **Estado de cuenta**: en la cuenta de destino, la guía se ve como la original: *Guía de ingreso N° … · Ingreso con fruta*, con chofer, recepción y camión, o *Guía de salida N° … · Entregados en el destare*, o *Guía de despacho N° …*. Va en el CSG de destino y no menciona la reasignación, porque el documento es formal e informativo. En la cuenta de origen desaparece. Una guía de un camión con varias deja de repartir el ingreso de su recepción; las demás guías siguen separadas. El kardex (Excel de movimientos) conserva los dos asientos y el motivo.
- **Reasignar otra vez** mueve la guía desde donde está hoy. **Deshacer reasignación** la devuelve a su cuenta y productor de origen. Mientras está reasignada, su recepción o despacho no se corrige, ajusta, anula ni concilia: el servidor rechaza cualquier asiento nuevo con *«La guía … está reasignada a … Deshaz la reasignación en Cuenta Envases antes de corregir…»*. Se deshace, se corrige y se vuelve a reasignar. Corregir el N° de guía sí se puede y llega a la guía reasignada. Corregir el peso bruto (kilos) tampoco se bloquea, porque no toca envases.
- El bloqueo protege el documento reasignado y los asientos que se corrigen, revierten o concilian. No se extiende a otros despachos por consumir el mismo origen físico FIFO: la reasignación de cuenta no inmoviliza la existencia. Esos despachos conservan las comprobaciones de disponibilidad y propiedad, su trazabilidad al ingreso y sus cargos en la cuenta correspondiente.

### Reasignar un movimiento a otro productor / CSG (administración)

Pedido del encargado de cuentas corrientes (17-11-2026). Es una acción más del menú de cada movimiento: **Reasignar movimiento a otro productor / CSG**. Es independiente de las correcciones existentes y de «Reasignar guía», que siguen igual.

- **Qué se reasigna.** Un movimiento de entrada o salida de envases de una guía, siempre entre productores CSG de la misma cuenta corriente: la guía de ingreso (o una de las guías de un camión con varias), una devolución, un arriendo, la salida del destare o un despacho. El diálogo muestra el N° de guía, el productor actual (CSG y razón social) y sus cantidades de cada envase. Se elige el CSG correcto, la razón social se completa sola y se indica si se reasigna **todo el movimiento de ese productor** o **solo una parte** (cantidades por envase, sin superar lo que tiene). Se pide motivo (10 a 2000 caracteres). Solo administración (`ajustar-cuenta-envases`), en la temporada activa.
- **Validaciones.**
  - El CSG de destino debe ser un productor activo y declarado en la cuenta, y la razón social debe ser la de ese CSG.
  - El productor de origen debe tener hoy ese movimiento, y no se reasigna más de lo que tiene.
  - Destino y origen no pueden ser el mismo.
  - Una guía movida con «Reasignar guía» (salida, despacho o ingreso completo) no se reparte hasta deshacer esa reasignación. Una sola guía movida de un camión con varias no impide repartir las otras guías de ese camión.
  - Cada reasignación se guarda una sola vez (`operacion_id`); se lee y valida con la recepción o el despacho bloqueados.
- **Sin asientos.** No crea movimientos en la cuenta: el saldo del cliente, la existencia, los kilos, la Validación MP y la guía no cambian. Cada reasignación queda en `reasignaciones_productor_envases`, con el origen, el destino, lo reasignado, lo que tenía el origen, el motivo, el usuario y la hora. Las reasignaciones se aplican en orden, así una cadena (A→B y después B→C) queda bien.
- **Estado de cuenta y Excel.** En el detalle por CSG, el resumen por productor y el Excel por productor, las cantidades reasignadas pasan del productor de origen al de destino. La guía conserva su número, fecha, chofer, recepción y camión. Una reasignación parcial deja la guía en los dos productores con su parte, igual que una guía que trae dos CSG («Guía compartida con CSG …: aquí solo la parte de este productor»). No hay filas ni secciones de corrección o reasignación. Con un período, lo reasignado de guías anteriores ya está en el saldo inicial de cada productor.
- **Kardex interno.** El movimiento anota a qué CSG pasó cada cantidad y desde cuál; el diálogo muestra el historial con motivo, usuario y hora. El reinicio operacional de la temporada borra estas reasignaciones junto con las demás.

## Auditoría

El sistema debe poder reconstruir:

- saldo anterior;
- movimiento aplicado;
- saldo resultante;
- documento de origen;
- cliente y temporada;
- propiedad del envase;
- actor y fecha;
- revisión;
- compensaciones posteriores.

Los movimientos, eventos y guías no se eliminan físicamente. Las guías confirmadas antes del versionado documental se reconstruyen una vez, se marcan expresamente como históricas y conservan desde entonces su snapshot y hash.

## Límites actuales

- Las guías no son DTE legales.
- No existe integración automática con contabilidad o ERP.
- No existe telemetría automática de conteo.
- Las oficinas dependen de conexión con el servidor.
- Los catálogos de tipos de envase permanecen acotados al alcance implementado.

## Pendientes

- integración documental o tributaria cuando corresponda;
- conciliaciones y cierres periódicos;
- envío del estado de cuenta por correo (requiere servidor de correo y correo por cliente);
- reportes históricos avanzados;
- recuperación auditada de diferencias operacionales;
- integración ERP;
- eventual operación móvil u offline.

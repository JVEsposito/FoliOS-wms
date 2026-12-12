# Interfaz de Operación ahora

La oficina `/oficina/operacion-ahora` representa el contrato de solo lectura
`GET /api/operacion-ahora`. Su objetivo es entregar una vista operativa actual,
densa y verificable para gerencia y supervisión, separada del panel gerencial
histórico.

## Contenido visible

- jornada, temporada, hora del servidor y evidencia de la última actualización;
- puesto de mando del planificador con modo, rollout, salud física, capacidad de
  frontera y decisiones del ciclo vigente;
- resumen de cámaras activas, ocupación PT y controles ambientales requeridos;
- camareros con sesión abierta, dispositivo, cámara actual y tarea vigente;
- túneles de prefrío, capacidad física, proceso activo y avance temporal;
- incidencias abiertas de carga y discrepancias de maniobra;
- alertas verificables derivadas de ocupación PT, vigencia del control ambiental,
  procesos de prefrío fuera de objetivo y conflictos de sincronización;
- conteos diarios de sincronizaciones aceptadas, pendientes, en proceso,
  rechazadas y con conflicto;
- plano editable de la planta con cámaras, túneles, andenes, bodegas y zonas,
  enriquecido con el estado operacional vigente;
- accesos directos a cámaras, prefrío, cargas e incidencias existentes.

El avance de prefrío se identifica explícitamente como tiempo transcurrido. La
interfaz no lo presenta como progreso térmico ni inventa lecturas que el backend
no entrega.

Las alertas se calculan en el cliente exclusivamente desde el mismo snapshot y
siempre incluyen evidencia y un acceso a la oficina donde puede revisarse la
condición. No representan una nueva severidad persistida ni ejecutan acciones de
negocio.

## Calendario de despacho y pantalla de oficina

La pestaña **Calendario** (solo para quien consulta las cargas, módulo `frigorifico.cargas`)
muestra la semana o el día con:

- los embarques programados (no cancelados) con hora, cliente, pallets, destinos, nave y el
  avance de su carga: cargados, en andén, andén y estado (`Cargando`, `Lista en andén`,
  `En preparación`, `Despachada`, `Sin carga publicada`);
- una franja de **zarpes** por día con las naves de la base de itinerarios de Comex, el
  semáforo de recepción en el puerto (forma y color: ● stacking, ▲ late/extra late,
  ◆ por abrir, ■ cerrada) y cuántos embarques de la planta van en cada una;
- las cargas activas que no pertenecen a ningún embarque de esas fechas.

Alertas, calculadas en el navegador al cruzar cada embarque con su nave (mismo nombre y
zarpe entre 3 días antes y 21 días después de la fecha programada):

| Alerta | Nivel | Cuándo |
|---|---|---|
| Programado después del zarpe | crítico | la fecha del embarque es posterior al zarpe |
| Después del cierre de recepción | crítico | la hora programada pasa la última ventana (stacking, late o extra late) |
| Requiere late | aviso | pasa el stacking normal pero cae en late o extra late |
| Corte documental vencido | crítico | un corte venció hace menos de 2 días y la carga sigue abierta |
| Corte documental cercano | aviso | un corte vence en las próximas 24 horas y la carga sigue abierta |
| Fuentes no coinciden | aviso | las fuentes del itinerario difieren en zarpe, nave o estado |
| Sin itinerario | dato | la nave del embarque no figura en las fuentes publicadas |

Una carga cerrada no genera alertas. Las ventanas estimadas por regla semanal se marcan
«(estimado)». La pestaña lleva una insignia con las alertas desde hoy.

Datos: `GET /api/despacho/tablero?desde&hasta` (hasta 32 días, `consultar-cargas-operacion`)
entrega embarques y el resumen de despacho; responde 304 mientras no cambien las cargas,
los embarques ni sus instructivos. Las naves vienen de `GET /api/comex/despacho/naves`, que
lee la base de itinerarios con el mismo permiso de cargas y sin abrir Comex comercial. Si
Comex no responde, el calendario sigue con embarques y cargas y lo indica.

La **Pantalla de despacho** (`/oficina/frigorifico/despacho/pantalla`) es la vista para un
televisor horizontal de oficina:

- **Cargas del día:** una fila por embarque de hoy y por carga en curso sin embarque de hoy.
  Cada fila muestra:
  - hora programada y lo real (llegada del camión e inicio y término del carguío);
  - embarque, cliente y CAR;
  - destino y país, y booking;
  - nave con zarpe y hasta cuándo recibe el puerto;
  - contenedor, patente y transportista;
  - andén, carguío en celdas de pallets y estado (las despachadas con su hora de salida).
- **Datos de cargas ya cerradas:** el resumen de despacho solo trae las cargas activas, así
  que de las cerradas se informan los pallets despachados y la última presencia en andén.
- **Origen de los datos que faltan en el embarque:** la nave, el contenedor, la patente y el
  transportista se toman de la planilla de control de despacho o del cierre de la carga.
- **Próximos días:** debajo, los embarques de los 3 días siguientes. Si no caben, las páginas
  de 10 filas rotan cada 15 s.
- **Panel lateral:**
  - alertas de hoy a pasado mañana, incluidas incidencias abiertas y salidas restringidas por
    SAG;
  - **naves de nuestros embarques** desde hoy, estén o no en los itinerarios, con zarpe,
    cierre de recepción, clientes, pallets y cuántos embarques ya salieron;
  - otros zarpes publicados.
- **Actualización:** se refresca cada 15 s y muestra la hora y «actualizado hace…». Se marca
  en rojo si pasa más de un minuto sin datos nuevos.
- **Modo pantalla:** oculta el menú y pasa a pantalla completa. El botón aparece al pasar el
  cursor y `Esc` sale. `?pantalla=1` o `?pantalla=0` fuerzan el modo en cualquier usuario.
- **Perfil de acceso:** **Pantalla de despacho** (`PANTALLA_DESPACHO`, rol consulta, solo
  módulo de despacho) entra directo a esta vista y en modo pantalla. Para retirar un equipo,
  basta con desactivar su usuario o cerrar su sesión desde Accesos.

**Completar datos faltantes en el Calendario de embarques.** Cuando la carga de un embarque
ya inició o cerró, el embarque es de solo lectura. Aun así, quien gestiona cargas puede usar
*Completar datos faltantes* (`POST /api/embarques/{embarque}/completar` con
`version_esperada`):

- Se habilitan solo los campos vacíos de transporte (nave, naviera, puerto de embarque,
  contenedor, sello, patentes y documentos) y de documentos de cada instructivo (recibidor,
  puerto destino, booking, SPS, DUS, planilla y sello SAG).
- Un dato ya registrado no se cambia desde ahí: si llega igual se ignora, y si llega distinto
  se rechaza y se indica corregirlo desde Cargas.
- Fechas, cliente, pallets y destinos siguen las reglas de Cargas.
- El embarque sube de versión y el cambio queda en el log con los campos completados.

## Contrato visual

La composición toma como referencia las maquetas corporativas entregadas para
FoliOS: topbar navy, navegación lateral compacta, encabezados oscuros por bloque,
tablas operacionales, barras de ocupación visibles y una jerarquía continua de
centro de control. Los indicadores redundantes no forman una franja adicional:
se integran en los encabezados de cada panel, junto a la lectura que explican.
La sincronización y sus cinco estados diarios se concentran en una franja
operacional compacta bajo el título, separada de la fecha, el turno y la acción
de actualización.

Los paneles corresponden a consultas concretas: qué decidió el árbitro, dónde
están los camareros, qué cámaras requieren atención, qué túneles están activos,
qué dispositivos están sincronizando y qué excepciones siguen abiertas. No se usan gradientes,
sombras pesadas, radios grandes ni datos de muestra. Si no existe control
ambiental, la columna de temperatura declara `SIN REGISTRO`. En escritorio los
los bloques de información se distribuyen en una grilla compacta, encabezada por
el puesto de mando a ancho completo,
con altura acotada y desplazamiento interno cuando existen más registros. En
pantallas angostas vuelven a una sola columna y recuperan su altura natural.

## Puesto de mando del planificador

El puesto de mando forma parte del mismo `GET /api/operacion-ahora`; no realiza
una segunda consulta ni reutiliza el agregado histórico del endpoint
administrativo. El `GET` consulta exclusivamente el último ciclo persistido y
su estado de vigencia: nunca ejecuta el árbitro, crea ciclos ni adquiere bloqueos
sobre maniobras. Las mutaciones operacionales solicitan el recálculo después del
commit y un job deduplicado por temporada publica la nueva proyección.

La interfaz distingue `Actual`, `Pendiente`, `Recalculando`, `Atrasado`, `Error`
y `Detenido`. Mientras llega un ciclo nuevo conserva el último confirmado, pero
lo declara no vigente y la frontera física no lo materializa. Si todavía no
existe un ciclo, los conteos muestran raya en lugar de inventar ceros.

Cada fila identifica orden y decisión, maniobra y objetivo, estado y progreso,
folio y ruta del paso actual, responsable, dispositivo, motivo y cantidad de
conflictos. El resumen conserva conteos estables cuando existe un ciclo. En
modo `off` la interfaz declara que el planificador está detenido y no presenta
un ciclo antiguo como si continuara vigente.

`Operación ahora` se expone como acceso principal del shell, por encima de los
módulos administrativos. La oficina usa una sola apariencia operacional FoliOS;
la actualización verificable de temporada y planta se integra en la cabecera y
no compite con la navegación lateral.

### Liberar todas las maniobras

En el encabezado del puesto de mando, **Liberar todas las maniobras** suelta de una vez las maniobras de la temporada activa que ningún camarero tomó, con sus tareas, reservas de destino y discrepancias abiertas. Sirve cuando se acumulan salidas de túnel o de REPA de pallets que ya se dejaron en su lugar sin registrarlo: la depuración automática solo las suelta cuando FoliOS sabe que el pallet está ubicado.

- **Quién:** solo quien administra cámaras (`administrar-camaras`, Administrador). El botón no aparece para los demás.
- **Antes de confirmar:** el diálogo muestra cuántas maniobras se liberarán, agrupadas por tipo (salida de túnel, REPA, cargas, reordenamiento, SAG…), y cuántas se respetan. Exige un motivo de 10 a 500 caracteres.
- **Se respetan:**
  - las maniobras que un camarero tomó o tiene en curso, porque el pallet puede ir en la grúa;
  - las que tienen un pallet en custodia temporal;
  - las que alguien toma mientras se ejecuta la liberación. Esas no deshacen las demás y se informan como «cambio».
- **Qué no cambia:** los pallets no se mueven en FoliOS. Las salidas de túnel y de REPA no se vuelven a crear (se generan una sola vez), así que esos pallets aparecen como «sin ubicación ni objetivo» hasta que se ubiquen. Una carga programada puede recibir maniobras nuevas en el siguiente ciclo, calculadas desde la situación real.
- **Registro:** cada liberación queda en `liberaciones_masivas_maniobras` con el usuario, el motivo, las maniobras y tareas liberadas, y las respetadas. Cada tarea cancelada lleva el motivo «Liberación masiva de maniobras: …».
- **API:** `GET /api/intervenciones-planificador/liberacion-masiva` devuelve el resumen. `POST` a la misma ruta, con `{operacion_id, motivo}`, libera. Es idempotente: un reintento con el mismo identificador no libera dos veces, y si la liberación quedó a medias, continúa con lo que falta.

## Actualización y fallos

La primera consulta bloquea el espacio de trabajo. Después, el cliente respeta
`actualizacion_sugerida_segundos`, evita solicitudes superpuestas, pausa cuando
la pestaña está oculta o el equipo está sin conexión y aplica retroceso gradual
después de errores. Si una actualización falla, conserva la última lectura y
muestra su hora en vez de reemplazarla por ceros.

## Acceso y alcance

La navegación y el cliente exigen `puede_consultar_panel_gerencial` y el módulo
`gerencia.panel`. La consulta continúa disponible para perfiles gerenciales. Las intervenciones del
drawer solo aparecen cuando la identidad posee `puede_supervisar`; el backend
vuelve a verificar `supervisar-camaras-productos` en cada comando. Los enlaces
llevan a las oficinas existentes que poseen sus propios permisos.

El puesto de mando usa el mismo permiso de solo lectura de `Operación ahora` y
no amplía el acceso al endpoint administrativo de salud.


## Detalle de supervisión de maniobras

Cada decisión del ciclo vigente permite abrir un drawer lateral. La vista resume:

- decisión y motivo operacional;
- objetivo, prioridad, puntaje, beneficio neto, costo y riesgo;
- paso actual y progreso de la maniobra;
- camarero y tablet asignados;
- secuencia física completa;
- conflictos expresados mediante conceptos operacionales, sin mostrar UUID.

La sección **Por qué se tomó esta decisión** usa la explicación persistida por el
árbitro, no vuelve a inferirla desde el navegador. Presenta el factor decisivo, el
aporte de prioridad, objetivo y beneficio neto, la capacidad disponible, las
restricciones y los recursos evaluados. La evidencia desplegable conserva los
nombres y rutas observados en el ciclo. Los ciclos creados antes de este contrato
mantienen un resumen compatible e indican que no poseen explicación persistida.

El drawer consume el mismo snapshot de `GET /api/operacion-ahora`; abrirlo no ejecuta arbitraje, no renueva reservas y no modifica maniobras. Durante el polling conserva la maniobra seleccionada y actualiza su información si continúa en el ciclo vigente.

Para usuarios con permiso de supervisión, el contrato `acciones_autorizadas`
habilita únicamente `pausar`, `reanudar`, `repriorizar` o el acceso a la
resolución de discrepancias según el estado real. Pausar y repriorizar quedan
bloqueados si hay una tarea asumida, reserva activa, custodia temporal o prefijo
físico iniciado. Antes de ejecutar, el drawer exige un motivo y presenta una
confirmación explícita. Cada comando envía UUID de operación y versión de
maniobra; un conflicto `409` conserva la seguridad, actualiza el snapshot y
obliga a revisar nuevamente. Tras una intervención correcta se mantiene el
drawer abierto con el estado actualizado mientras el arbitraje se recalcula
después del commit.

## Comparación de ciclos

La acción **Comparar ciclo** abre un diálogo histórico separado del detalle de
maniobra. El cliente solicita la comparación bajo demanda para evitar duplicar el
peso del snapshot que se consulta cada treinta segundos. La vista presenta:

- fecha, capacidad y frontera de ambos ciclos;
- conteos de maniobras que entraron, salieron, cambiaron o permanecieron iguales;
- estado anterior y actual de cada maniobra afectada;
- diferencias verificadas y la razón operacional persistida;
- nombres de maniobra, objetivo, folio y ruta física, sin UUID visibles.

Si solo existe un ciclo, la interfaz lo declara como primer ciclo confirmado. Si
no hay cambios, muestra una confirmación explícita en lugar de una bandeja vacía.
La comparación respeta los temas claro y oscuro, el diseño táctil y el escape de
todo texto recibido desde el servidor.

## Vista de planta

El plano ocupa todo el ancho, debajo del puesto de mando, con fondo de plano
técnico y leyenda lateral. El color verde, ámbar y rojo se reserva para el
estado; el tipo de recinto se reconoce por forma, etiqueta e icono.

| Recinto | Qué muestra |
|---|---|
| Cámara | Código, ocupación en porcentaje con barra, posiciones ocupadas, personal y equipos móviles en sesión y alerta de control ambiental. Sobre 90 % el recinto se rellena en rojo. |
| Túnel | Carga de posiciones, estado del ciclo y avance respecto del objetivo. Mantención, fuera de servicio o inactivo se muestran con trama roja y llave. |
| Andén | Bloque de muelle con el camión presente, patente o carga; si no hay presencia queda libre. |
| Bodega | Bodega física de materiales con estanterías. |
| Área REPA | Pallets en el buffer respecto del máximo configurado, con el mismo criterio de prioridad que el recálculo del buffer. |
| Área Recepción MP | Recepciones por validar, camiones en Romana y validaciones en curso de la temporada activa. |

Una cámara inactiva sigue apareciendo en el catálogo como fuera de servicio para
que el plano no pierda su referencia. Personal y equipo móvil provienen de las
sesiones de estiba abiertas: el equipo corresponde al dispositivo con que opera
el camarero, no a un registro independiente de grúas.

## Red física de la planta

El editor distingue tres clases de espacio que no son recintos del catálogo:

- **Pasillo:** elemento de circulación; puede tener solo 100 unidades de grosor
  y requiere al menos 300 de largo. Rotarlo cambia su orientación.
- **Área no operativa:** sala de máquinas, muros o espacios sin tránsito. Se
  dibuja con trama gris y no admite conexiones.
- **Área de proceso:** REPA, Recepción MP, patio, oficina u otra; puede
  conectarse si tiene tránsito.

Una conexión une dos elementos que comparten un borde: la puerta de una cámara
hacia un pasillo, la boca de un túnel hacia una cámara, dos tramos de pasillo o
un andén dentro del patio. Se crea seleccionando un elemento, pulsando
«Conectar con…» y eligiendo el vecino; Escape cancela. El editor marca en rojo
las conexiones que quedaron sin borde compartido después de mover un elemento y
señala los recintos «Sin acceso».

El servidor es la autoridad. `ServicioRedPlanta` valida al guardar que:

- ambos extremos existan en el plano y sean distintos;
- ninguno sea un área no operativa;
- el par no esté repetido;
- los elementos se toquen o queden a 100 unidades como máximo, con al menos 100
  de borde compartido, o se superpongan.

La misma regla vive en `resources/js/shared/plant-layout.js` para la vista
previa; `tests/Unit/Services/Operacion/ServicioRedPlantaTest.php` y
`tests/JavaScript/plant-network.test.mjs` usan los mismos casos.

`GET /api/operacion-ahora` publica `planta.conexiones` y `planta.red` (conexiones,
pasillos, recintos con y sin acceso y redes independientes).
`GET /api/operacion-ahora/plano/recorrido?desde=&hacia=` devuelve el camino más
corto entre dos elementos del plano guardado y su distancia relativa entre
centros, en unidades del plano. Es la base para que el planificador considere
recorridos reales; hoy ninguna regla de arbitraje la consume.

Las pruebas visuales y de modelo viven en `tests/JavaScript/plant-view.test.mjs`.

## Lenguaje de supervisión

El puesto de mando del planificador usa términos de planta en lugar de nombres de
configuración:

| Dato técnico | Se muestra como |
|---|---|
| `mode_global` off / shadow / guided | Planificador apagado / observando / dirigiendo |
| vigencia del arbitraje | Cálculo al día, recalculando, pendiente, atrasado, con error |
| salud saludable / advertencia / crítico | Sin alertas / Con advertencias / Alertas críticas |
| rollout | Cámaras dirigidas |
| capacidad / frontera | Maniobras simultáneas (`N de M cupos`) |
| seleccionada / alternativa / excluida_conflicto | Lista para tomar / En espera / Bloqueada por otra |
| fuera_frontera según su factor: frontera_completa / pausa_supervision / objetivo_pausado | Esperando cupo / Pausada por supervisión / Objetivo pausado (sin factor: No publicada ahora) |
| fuera_rollout / fuera_planificador | Cámara sin planificador / Gestión manual |
| leases vencidos | Reservas de tarea vencidas (no se atribuye causa: puede ser abandono, pérdida de señal o cambio de turno) |
| custodias activas / sin retorno | Pallets fuera de su posición / Pallets sin devolver |

Modo, cálculo y horizonte permanecen en **Detalle técnico**, plegado y visible solo para
el rol administrador.

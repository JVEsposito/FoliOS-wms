# Bandeja de labores en tablet

Este incremento convierte los planes y tareas operacionales de Frigorífico en un flujo guiado para camareros y deja preparado el contrato para planificación de horizonte móvil.

La formulación adoptada es:

> **Plan largo, simulación global, reservas cortas, ejecución reactiva.**

El servidor conserva el objetivo y el estado autoritativo. La tablet puede calcular candidatos sobre un snapshot versionado, pero ninguna propuesta modifica la operación hasta que el servidor la valida y materializa.

## Tres dimensiones independientes

```env
WMS_PLANNER_MODE=off
WMS_PLANNER_COMPUTE=server
WMS_PLANNER_HORIZON=batch
WMS_PLANNER_FRONTIER_MAX=4
WMS_PLANNER_MAX_ACTIVE_MANEUVERS=3
```

Valores soportados:

- `WMS_PLANNER_MODE`: `off`, `shadow`, `guided`;
- `WMS_PLANNER_COMPUTE`: `server`, `tablet`;
- `WMS_PLANNER_HORIZON`: `batch`, `rolling`.

Los valores por defecto conservan compatibilidad con la operación existente. La combinación objetivo para el piloto futuro será `guided + tablet + rolling`.

## Flujo rolling

1. Consultar **Mis tareas** o **Disponibles**.
2. Tomar una maniobra disponible.
3. El servidor crea un **claim exclusivo** de maniobra/tarea/folio, sin comprometer todavía una posición lejana.
4. La tablet muestra el folio, origen y paso físico que el camarero debe ejecutar.
5. Descargar el snapshot físico global de las maniobras tomadas por la tablet.
6. La tablet calcula una frontera corta de maniobras no conflictivas, aunque
   pertenezcan a planes u objetivos distintos.
7. La tablet envía la propuesta del paso actual con versión de tarea, plan y cámara.
8. El servidor acepta o rechaza la propuesta y materializa solamente el destino próximo todavía válido.
9. El camarero pulsa **RETIRAR PALLET · INICIAR MOVIMIENTO**, digita los últimos 4 dígitos del folio leídos en la etiqueta y confirma con su PIN operacional (ver [Confirmación antes de retirar](CONFIRMACION_INICIO_TAREA.md)).
10. El paso pasa a `en_proceso`: este es el punto de no retorno.
11. El camarero sigue el patrón mostrado, sin escanear en el camino normal.
12. Confirmar el movimiento físico o usar **NO COINCIDE**.
13. El servidor registra el nuevo estado real, muestra automáticamente el siguiente paso de la maniobra y recalcula solo el sufijo no iniciado.

La pantalla conserva acceso explícito a **Plano y operación**, que continúa usando la interfaz anterior como respaldo.

## Nivel 2 manual en Cámara de tránsito 07

Las maniobras buscan ubicaciones nuevas en el nivel 1. Cuando se llena una banda, el
planificador busca otra posición de piso compatible. Si solo quedan ubicaciones arriba,
la cámara queda sin capacidad automática. El plano conserva la ocupación física de ambos
niveles. FoliOS no deduce qué pallets son aéreos.

Para un folio disponible, el camarero abre **Plano y operación → Cámaras**, elige la
cámara y pulsa **Abrir estiba**. Para ubicar, toca **Nivel 2 · manual**, elige la
posición y pulsa **Ubicar folio**. Para mover un pallet ya ubicado, marca el origen,
pulsa **Mover folio** y elige el nivel y la posición en el plano de destino. Cambiar de
nivel limpia la selección anterior.

La elección manual se hace fuera de una maniobra tomada. Si la labor se puede liberar,
se usa **Liberar antes de iniciar** y se comprueba que el folio siga disponible. Un
pallet ya en movimiento conserva su destino. Se mantienen las reservas, las validaciones
de acceso, los retornos a su nivel de custodia y los destinos exactos fijados por Oficina.

### Configuración del servidor

`WMS_PLANNER_CAMARAS_SOLO_PISO="Cámara de tránsito 07"` es el valor predeterminado.
Se compara el nombre completo sin distinguir tildes ni mayúsculas. El número visible
puede diferir del código interno. También se pueden indicar códigos o UUID separados
por comas. Un valor vacío restaura la selección de todos los niveles y `*` aplica la
regla a todas las cámaras de producto terminado. Materia prima y materiales conservan
sus reglas.

Al desplegar, renovar la configuración en caché y los procesos persistentes, y publicar
la actualización de las tablets. Comprobar que el plano indique **Nivel 2 · manual** en
la cámara correspondiente. No se modifican las dimensiones, las ubicaciones existentes
ni los movimientos iniciados.

## Niveles de compromiso

### Simulación

No bloquea nada. Puede descartarse cuando cambia el snapshot.

### Claim

Bloquea exclusivamente la tarea/folio para un camarero y dispositivo durante el lease. Tomar una tarea no implica reservar inmediatamente una posición en modo `rolling`.

### Reserva física

El servidor añade `posicion_destino_id` y `bloqueo_posicion_id` al mismo lease cuando acepta una propuesta de frontera.

### En proceso

`en_proceso` significa que el pallet ya fue retirado físicamente. La tarea no puede liberarse ni cambiar de destino. La reserva deja de expirar automáticamente hasta que el movimiento se complete o se detenga explícitamente mediante **NO COINCIDE**.

## Frontera corta

La tablet puede mantener varias tareas tomadas como cola, pero el servidor impide que el mismo camarero/dispositivo tenga más de un pallet `en_proceso` simultáneamente.

`WMS_PLANNER_FRONTIER_MAX` limita cuántas maniobras independientes puede ofrecer
el plan en un ciclo. No limita los pasos internos: una maniobra cerrada puede
superar cuatro movimientos cuando la geometría exige retirar blockers y
devolverlos. El valor tampoco equivale al número de camareros; con tres
operadores, la cuarta maniobra puede esperar sin una reserva física lejana.

La API de frontera permite aceptación parcial. Si tres propuestas siguen siendo válidas y una quedó obsoleta, las tres válidas se reservan y la restante vuelve a cálculo.

## Snapshot y arbitraje

Las consultas de bandeja y frontera física no ejecutan el árbitro. Consumen el
último ciclo persistido y su contrato de vigencia. Cuando la proyección está
pendiente, recalculándose, atrasada o en error, la tablet conserva las labores
propias visibles pero no materializa un nuevo destino. La pantalla explica que
debe esperar la próxima actualización antes de mover el pallet.

La selección entre maniobras de objetivos distintos se resuelve primero mediante
el [arbitraje global](ARBITRAJE_GLOBAL_MANIOBRAS.md). El servidor publica hasta
tres maniobras compatibles y una cuarta alternativa sin reserva, dejando una
decisión versionada y auditable antes de que la tablet calcule destinos próximos.

La bandeja vigente usa `GET /api/frontera-fisica/snapshot`, que expone:

- `snapshot_version`;
- ciclo y decisiones del arbitraje global;
- versiones de cada tarea, su propio plan, maniobra y reserva;
- versiones de todas las cámaras activas de producto terminado;
- configuración `mode / compute / horizon / frontier_max`.

`POST /api/frontera-fisica/materializar` recibe propuestas de varios planes
calculadas sobre esa misma fotografía. El servidor vuelve a comprobar:

- snapshot;
- versión de tarea;
- versión del plan;
- versión de cámara;
- propiedad del claim;
- posición activa y libre;
- ausencia de otra reserva física;
- compatibilidad del destino con el tipo de movimiento.

La tablet nunca puede forzar una posición ocupada o ya reservada. El cálculo puede estar distribuido; la autoridad operacional no lo está.

El contrato completo se encuentra en
[Frontera física global](FRONTERA_FISICA_GLOBAL.md). Los endpoints anteriores
por plan se conservan únicamente para compatibilidad con clientes previos.

## Punto de no retorno

`POST /api/tareas-movimiento/{tarea}/iniciar` marca explícitamente el comienzo físico.

Antes de `en_proceso`:

- una tarea puede liberarse;
- una propuesta puede quedar obsoleta;
- un destino reservado puede liberarse y recalcularse.

Después de `en_proceso`:

- el destino queda fijo;
- el lease no expira automáticamente;
- la tarea no puede volver a la bandeja;
- el movimiento debe completarse o entrar en incidencia.

## Cierre del plan

En `batch` se conserva temporalmente el cierre histórico cuando no quedan tareas activas.

En `rolling`, terminar la frontera actual **no completa el plan**. El plan representa un objetivo operacional de mayor duración y deberá cerrarse cuando se cumpla la condición de término propia de su tipo. Los evaluadores específicos se incorporarán junto con los generadores de túnel, carga, SAG, retención y evacuación.

## Planificador TypeScript inicial

El PR incorpora un planificador local determinista para establecer el contrato de cálculo en tablet. En este incremento solamente utiliza información ya disponible:

- posición libre y activa;
- reserva existente;
- banda habilitada para tránsito PT;
- cámara compatible con el tipo de movimiento;
- afinidad de cliente/marca/formato cuando el contexto de la tarea la contiene;
- llenado desde el fondo;
- desempate determinista.

No intenta adelantar la simulación avanzada de concentración, SAG, retenciones, oportunidades o evacuación de los PR posteriores.

## Compatibilidad

- los movimientos manuales existentes continúan disponibles fuera de tareas operacionales;
- `batch` conserva la semántica previa de reservas para planes estáticos;
- la bandera histórica `WMS_PLANIFICADOR_AUTOMATICO` se mantiene temporalmente mientras los generadores migran a `WMS_PLANNER_MODE`;
- los saldos continúan fuera del planificador de pallets completos; los resultados pallet de REPA con prefrío aprobado ingresan mediante `recepcion_repaletizaje`;
- el bloqueo completo actual de cámara se conserva durante el piloto.

## Alcance del PR #250

Este PR define **cómo una tarea abstracta llega a convertirse de manera segura en trabajo físico**. No genera todavía objetivos de negocio automáticamente ni implementa los evaluadores de término específicos de esos objetivos.

Quedan para los siguientes incrementos:

- #251: objetivo de recepción al finalizar un túnel;
- #252: llegada de camión y replanificación hacia andén;
- #253+: concentración, SAG, retenciones, movimientos de oportunidad y evacuación.

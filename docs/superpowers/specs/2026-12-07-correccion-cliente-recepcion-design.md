# Corrección del cliente de una recepción de Romana — diseño corto

## Intención

A veces la digitadora elige mal el cliente al registrar una recepción. En el caso real, REC-2612-0106 quedó a nombre de LA AGUADA, aunque el productor trabaja con ambos clientes. Hoy no hay forma de corregirlo: solo se puede eliminar la recepción y volver a digitarla. La corrección debe dejar todo **como si siempre hubiera sido del cliente correcto**.

## Decisiones del usuario

- Es un error de digitación, no un cambio de dueño. Se corrige todo en el mismo lugar; no es una transferencia con historial comercial.
- **A:** si los lotes de la recepción ya entraron a proceso, la corrección se bloquea. Primero se sacan de la orden o se anula la entrega.
- **Cuenta de envases:** los movimientos de la recepción pasan tal cual al cliente correcto. La cuenta del cliente equivocado deja de mostrar esa guía. La auditoría queda en el evento de la recepción.

## Approaches

| Approach | Trade-off | Decisión |
| --- | --- | --- |
| Mover la cuenta en el mismo lugar (`cliente_id` de los movimientos de la recepción) | Las ~16 lecturas de envases por recepción siguen viendo un solo cliente. El estado de cuenta del cliente equivocado pierde la línea, pero el evento la registra. Tiene precedente en la corrección de N° de guía. | **Elegido** |
| Reversa en el cliente equivocado + nuevo ingreso en el correcto | Deja rastro en ambos kardex, pero la recepción queda con movimientos de dos clientes y obliga a ajustar unas 16 lecturas. | Descartado |
| Eliminar y volver a digitar | Ya existe. Pierde la validación, los lotes y el destare. | No resuelve |

## Comportamiento

- **Quién y dónde:**
  - El Administrador (gate `corregir-recepciones-validadas`).
  - En el expediente de Romana, con el botón «Corregir cliente».
  - `PUT /api/romana/recepciones/{recepcion}/cliente` con `{operacion_id, version_conocida, cliente_id, motivo}`. El motivo tiene de 10 a 2000 caracteres.
- **Cuándo:** en cualquier etapa (ingreso, validación, cerrada), solo en la temporada activa. No se permite en recepciones anuladas o eliminadas.
- **Idempotencia:** por `operacion_id` y el hash del payload, como las demás correcciones de Romana. Usa el control de versión de la recepción.
- **Qué cambia, en una sola transacción:**
  - la recepción: `cliente_id` y las instantáneas `cliente_codigo_snapshot` y `cliente_nombre_snapshot` (Finanzas, aviso de recibo y listados);
  - sus guías (`guias_recepcion_romana.cliente_id`);
  - sus movimientos de envases (`movimientos_envases.cliente_id`);
  - las reasignaciones de productor de sus guías (`reasignaciones_productor_envases.cliente_id`);
  - sus lotes de materia prima (`lotes_materia_prima.cliente_id`) y sus retenciones SAG (`retenciones_lote_sag.cliente_id`);
  - la instantánea de cliente del registro de defectos.
- **Rechazos (nada cambia):**
  - el cliente nuevo es igual al actual o está inactivo;
  - una guía vigente de la recepción ya está registrada para el cliente nuevo en la temporada;
  - la guía de salida del destare ya descontó envases para el cliente nuevo (`DocumentoSalidaEnvases::asegurarSinDespacho`);
  - un CSG de los segmentos de Validación MP no está disponible para el cliente nuevo (`CsgValidacion::disponibleParaCliente`);
  - hay una reasignación de envases vigente a otra cuenta (`ServicioReasignacionEnvases::bloqueoRecepcion`);
  - una salida de envases está conciliada con un despacho;
  - un lote vigente tiene entregas a proceso, está en una orden de proceso o tiene trazabilidad de folios PT (decisión A).
- **Registro:** evento `cliente_corregido` con el cliente anterior, el nuevo, un resumen «LA AGUADA → X» y el motivo. Oficina lo muestra en la línea de tiempo del expediente.

## Fuera de alcance

- Órdenes de proceso, folios PT y su trazabilidad (los bloquea A).
- Cambio de dueño comercial: para eso existe la transferencia de folios PT.
- Recepciones de temporadas anteriores.

## Decisiones del implementador

- Textos de los mensajes, diseño del diálogo (sigue al de N° de guía) y nombres internos.

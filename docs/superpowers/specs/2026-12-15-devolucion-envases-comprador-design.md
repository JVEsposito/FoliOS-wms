# Devolución de envases de compradores de fruta comercial (sin CSG) — diseño

Aprobado por L.K.S. el 15-12-2026 ("Adelante") sobre la propuesta enviada en el chat.

## Por qué

En Romana, el ingreso **Solo envases** tiene tres conceptos: compra, arriendo y devolución de productor (CSG). Los compradores de fruta comercial devuelven bins y no tienen CSG. Hoy no hay forma de registrarlos bien. Si se ingresan como compra, los envases entran como propios de la planta y no abonan la cuenta del cliente, y el saldo queda mal.

## Qué ve el usuario

- En **Concepto de envases** aparece un cuarto concepto: **Devolución de envases de comprador de fruta comercial (sin CSG)**.
- El bloque **Devolución de un comprador** pide:
  - **RUT** (validado) y **razón social** del comprador. Se sugieren los compradores ya usados con ese cliente.
  - **Guía de salida que se devuelve** (opcional), con **Buscar salida**. Busca guías de despacho de envases (GDE) y destares del cliente, igual que hoy, y también **despachos comerciales (DC-* o N° de guía SII)**. Un DC precarga la razón social del destinatario y avisa que **ese despacho no descontó envases de la cuenta del cliente**.
  - **Hora real del reingreso**, igual que en la devolución de productor.
- Los envases declarados llevan propiedad (propios, del cliente o arrendados), igual que en la devolución de productor.

## Reglas

- **Efecto contable:** es una **devolución de envases**, igual que la de productor. Abona la cuenta del cliente (+) y entra a la existencia (+), con la propiedad indicada. Funciona igual que la de productor en todo lo demás:
  - anulación;
  - corrección integral desde Romana;
  - corrección de propiedad;
  - control de fechas contra la salida;
  - Validación MP.
- **Atribución:** donde la devolución de productor muestra el CSG, la del comprador muestra **Comprador: RAZÓN SOCIAL (RUT)**, en su propio grupo y nunca en «Sin productor asociado». Esto aplica a:
  - Kardex y movimientos;
  - el estado de cuenta en PDF;
  - los Excel de la cuenta corriente: CC ENVASES y el detalle por productor. En el Excel CC ENVASES la columna CSG queda vacía y la de productor lleva «Comprador: …».
- **Aviso de recibo y detalle de Romana:** muestran «Devolución de comprador · RAZÓN SOCIAL · RUT».

## Cómo se construye (decisiones mías)

- **Un solo concepto en el servidor.** `concepto_envases` sigue siendo `devolucion`, y un campo nuevo `devolucion_origen` (`productor` o `comprador`, por defecto `productor`) distingue quién devuelve. Así, todo lo que hoy depende de `esDevolucionEnvases()` sigue funcionando sin cambios: propiedad, tipo de movimiento, correcciones y Validación MP.
  - En el catálogo de Romana, el cuarto concepto es una opción de la pantalla que se envía como `devolucion` con origen `comprador`.
  - Las solicitudes de productor conservan su contrato y su hash de idempotencia.
- **Columnas nuevas en `recepciones_romana`:** `devolucion_comprador_rut` (formato 76.123.456-7) y `devolucion_comprador_nombre` (en mayúsculas).
- **Atribución en los reportes.** `datosDevolucion()` entrega al comprador con la misma forma que un productor: `codigo` = «RUT 76.123.456-7» y `nombre` = razón social. Así entra a la agrupación, el orden y la atribución existentes sin tocar su lógica.
  - Una clase `CompradorEnvases` reconoce ese código y arma el rótulo correcto («Comprador: …», sin la palabra CSG) en los puntos donde hoy se escribe «CSG ».
  - Un código de CSG nunca empieza con «RUT », así que no hay choque.
- **Compradores sugeridos:** `GET /api/envases/devoluciones/compradores/{cliente}` devuelve los RUT distintos ya usados con ese cliente, cada uno con su última razón social.

## Fuera de alcance

- **Descontar envases al confirmar un despacho comercial (DC).** Hoy no descuenta envases de ninguna cuenta. Queda **pendiente de decisión de L.K.S.**: si esos envases salen por DC, la devolución de comprador infla la cuenta del cliente. Buscar salida lo advierte.
- **Asociar a comprador una recepción ya registrada como compra o arriendo** desde la Cuenta Envases. Hoy se hace con el diálogo de devolución de CSG. Por ahora se corrige desde Romana con la corrección integral.
- **Catálogo de compradores con mantención propia.** Se reutilizan los ya registrados.

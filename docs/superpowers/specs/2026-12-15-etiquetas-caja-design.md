# Etiquetas de caja (Zebra/Bixolon) — diseño

Aprobado por L.K.S. el 15-12-2026 ("hazlo, avanza"), con un ajuste: **todo editable**.

## Por qué

En la planta hay mucho reembalaje y cambio de formato. Las cajas nuevas o reetiquetadas necesitan la etiqueta de caja del exportador, con la trazabilidad original. Por ejemplo, la de La Aguada lleva estos datos:

- especie, variedad, categoría y calibre;
- fecha de embalaje, lote y PRC;
- CSP de la planta;
- predio, CSG, comuna/provincia/región y GGN del productor;
- embalaje y peso neto;
- CSE del exportador;
- código de barras y DataMatrix.

Casi todo está en la composición del pallet. El resto se completa a mano o viene de valores por defecto. Cualquier dato puede venir mal ingresado (un GGN, un calibre), y hay que poder corregirlo **en la etiqueta** sin bloquear la impresión.

## Qué ve el usuario

1. Busca un folio PT. Aparece **una etiqueta por línea de la composición**: cada combinación de CSG, calibre, fecha y lote.
2. Elige la **plantilla**, por ejemplo "La Aguada · caja exportación", y el **perfil de impresora** (Zebra/Bixolon, DPI, tamaño).
3. Cada etiqueta muestra todos sus campos ya llenos y **todos son editables**. La cantidad parte en las cajas de la línea y se puede cambiar. Hay una vista previa del diseño.
4. Imprime:
   - en la **tablet/PDA**, por IP directo a la impresora (ZPL, puerto RAW), igual que Materiales;
   - en **Oficina**, descarga el archivo `.zpl`.
5. El **historial** muestra quién, cuándo, cuántas etiquetas y con qué datos. Por cada campo indica qué se corrigió respecto de lo que traía el folio.

## Campos y de dónde salen

| Campo | Valor inicial |
| --- | --- |
| Especie (CHERRIES/CEREZAS) | plantilla; si está vacía, la especie del folio |
| Variedad, categoría, calibre | línea de la composición |
| Lote | `lote_materia_prima` de la línea |
| Fecha de embalaje | `fecha_embalaje` de la línea (dd/mm/aa) |
| Hora | vacío |
| PRC | `proceso_packing` de la línea |
| Código de línea (TTB/S99/L7) | vacío |
| Marca (LA AGUADA) | marca de la línea; si no hay, la plantilla |
| CSP, comuna, provincia y región de la planta | plantilla; CSP por defecto `PLANTA_CSP` |
| Predio, CSG | línea |
| Comuna y provincia del productor | última ubicación conocida del CSG en órdenes de proceso MP |
| Región del productor | según la provincia (tabla de provincias de Chile) |
| GGN | lote MP de la línea |
| Embalaje (EMB) | código externo del envase |
| Peso neto | kilos por caja del envase ("5 KG") |
| CSE, razón social del exportador | plantilla |
| Texto de origen | plantilla ("PRODUCE OF CHILE / PRODUCTO DE CHILE") |
| Código (barras + DataMatrix) | número del folio |

## Reglas

- **Corregir la etiqueta no corrige el pallet.** Los cambios quedan en el trabajo de impresión con su valor original. Para corregir el folio se usa la corrección de validación. *Decisión mía: imprimir nunca modifica inventario ni trazabilidad.*
- Se pueden imprimir folios activos de la temporada activa, con los mismos criterios que Etiquetas PT. Un folio bloqueado se puede etiquetar.
- La plantilla guarda los valores fijos de un cliente: planta, exportador, especie, origen y textos. Al imprimir se pueden **guardar los cambios como nuevos valores por defecto de la plantilla** (administración y supervisión de frío).
- **Reimpresión:** si la misma línea del folio ya se imprimió con la misma plantilla, se pide un motivo, como en Etiquetas PT.
- **Idempotencia:** `operacion_id` más el hash del contenido. La tablet reintenta con el mismo UUID y no duplica el historial.
- Al generar, se comprueba la versión del folio. Si cambió (reembalaje, corrección), se pide actualizar.
- Cantidad de 1 a 500 etiquetas por línea, y hasta 1.000 por trabajo.
- El historial registra la **generación**, no la confirmación física. La tablet informa si el envío a la impresora falló, como en Materiales.

## Cómo se construye (decisiones mías)

- **Diseño en código, valores en datos.** Cada diseño ("formato") se define en código como una lista de elementos en milímetros: textos, líneas, recuadro invertido, Code 128 y DataMatrix.
  - Un renderizador ZPL lo traduce según el DPI y la orientación del perfil, reutilizando las conversiones de Materiales.
  - Bixolon usa el mismo ZPL.
  - El primer diseño es la caja de exportación de la foto, sobre 100 × 50 mm. Se ajustará tras la primera prueba en la impresora real.
- **DataMatrix:** se usa el `^BX` nativo de ZPL.
- **Sin PDF en esta versión:** el proyecto no tiene cómo dibujar DataMatrix fuera de ZPL. La vista previa de Oficina dibuja el diseño con un recuadro en el lugar del DataMatrix y el número.
- **Permisos:**
  - imprimir: se reutiliza `imprimir-etiquetas-pt`;
  - editar los valores por defecto de una plantilla: administrador y supervisor de frío.
- **Entregas:**
  - PR 1: servidor (plantillas, armado de campos, ZPL, historial, API);
  - PR 2: Oficina;
  - PR 3: tablet con impresión IP.

## Fuera de alcance

- Un número único por caja: el código es el folio, aunque editable.
- Un diseñador visual de plantillas: un diseño nuevo se agrega en código.
- Impresión desde el servidor hacia la impresora.
- PDF.

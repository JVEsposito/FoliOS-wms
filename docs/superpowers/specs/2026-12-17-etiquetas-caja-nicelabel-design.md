# Etiquetas de caja en NiceLabel — diseño corto

Aprobado por L.K.S. el 17-12-2026 («pongamos en las opciones nicelabel»).

## Por qué

El ZPL descargado desde Oficina no les sirve. En Bodega (Materiales) las etiquetas se descargan como archivo **NiceLabel (.nlbl)** y se imprimen desde NiceLabel/ZebraDesigner con el driver de la impresora.

## Qué cambia

- **Formato:** en Oficina › Etiquetas de caja hay un selector de archivo, **NiceLabel (.nlbl)** (por defecto) o **ZPL**. La tablet sigue enviando ZPL por IP.
- **Diseño:** el NiceLabel lleva el mismo diseño de caja de exportación (100 × 50 mm, apaisado, como la Clásica de Bodega).
- **Elementos:** textos editables en NiceLabel, Code 128 nativo y líneas como rectángulos. El **DataMatrix** lo calcula FoliOS (ECC 200) y se dibuja con rectángulos, igual que el logo Agrorosario de Bodega.
- **Formatos dentro del archivo:** un formato por línea del folio. El nombre indica la cantidad («Línea 1 · CSG 116078 · XLD · 60 etiquetas»), que se fija al imprimir. No se crean cientos de formatos.
- **Impresora:** NiceLabel toma del perfil la impresora y el driver, como en Bodega. Sirve cualquier perfil activo, no solo los ZPL. La tablet muestra solo perfiles ZPL.
- **Historial:** cada generación se descarga en NiceLabel o ZPL con los mismos datos.

## Decisiones mías

- **Código compartido:** las piezas de NiceLabel de Bodega se pasan a una clase compartida (`DocumentoNiceLabel`) y Bodega las usa sin cambiar su salida. Sus pruebas actuales lo verifican.
- **DataMatrix:** cuadrados de 10×10 a 26×26 (una sola región), suficiente para 40 caracteres. Se verifica leyéndolo con un lector independiente (zxing).
- **PDF:** no se agrega, porque no se pidió.

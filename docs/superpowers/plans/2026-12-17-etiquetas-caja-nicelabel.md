# Etiquetas de caja en NiceLabel — plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task.

**Goal:** Descargar las etiquetas de caja como NiceLabel (.nlbl), igual que en Bodega.

**Spec:** `docs/superpowers/specs/2026-12-17-etiquetas-caja-nicelabel-design.md`

## Review Focus

1. Un código de 40 caracteres que no son dígitos debe caber en el DataMatrix (26×26).
2. El NiceLabel de Bodega (Actual, Clásica y Armado) no debe cambiar su salida.
3. Un texto con `<`, `&` o tildes debe quedar bien en el XML (Base64 en los textos).
4. Una cantidad de 500 en una línea debe producir un solo formato, no 500.
5. Si el perfil no es ZPL, la tablet no debe ofrecerlo para la impresión IP.

### Task 1: DataMatrix ECC 200

- `app/Services/Etiquetas/DataMatrixEcc200.php`, con `palabras(string): array` (datos + corrección) y `matriz(string): array<int, array<int, bool>>`.
- Pruebas en `tests/Unit/Etiquetas/DataMatrixEcc200Test.php`:
  - «123456» da los codewords [142, 164, 186, 114, 25, 5, 88, 102] en 10×10;
  - el patrón de búsqueda es correcto: columna izquierda y fila inferior llenas, borde superior y derecho alternados;
  - el tamaño crece según la cantidad de datos;
  - más de 44 codewords se rechaza.
- Verificación local con zxing de varios valores, incluido uno de 40 caracteres.

### Task 2: NiceLabel compartido y generador de caja

- `app/Services/Etiquetas/DocumentoNiceLabel.php`, con: formato, texto (con color), code128, rectángulo, solución, zip AES, impresora, uuid y xml.
- `GeneradorEtiquetaMaterialNlbl` delega en esa clase. Las pruebas de NiceLabel de Materiales deben seguir pasando.
- `app/Services/EtiquetasCaja/GeneradorEtiquetaCajaNlbl.php`, con `generar(ImpresionEtiquetaCaja): string`.
- Prueba unitaria: un formato por línea con la cantidad en el nombre, textos en Base64, Code 128 con el código y rectángulos del DataMatrix.

### Task 3: API, Oficina y tablet

- `GET /api/etiquetas-caja/impresiones/{impresion}/archivo?formato=nlbl|zpl` (se mantiene `/zpl`).
- Perfiles: todos los activos, con su `lenguaje`. La generación acepta cualquier perfil activo.
- Oficina: selector de archivo (NiceLabel por defecto), descarga y botones del historial. La tablet filtra perfiles ZPL.
- Pruebas: feature de la descarga, de los perfiles y de los permisos; navegador; `mobile` test:catalog/typecheck.
- Actualizar `docs/MODULO_ETIQUETAS_CAJA.md` y abrir el PR.

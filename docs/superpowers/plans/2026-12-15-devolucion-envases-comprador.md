# Devolución de envases de comprador sin CSG — plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Registrar en Romana la devolución de envases de compradores de fruta comercial sin CSG. Abona la cuenta del cliente y queda atribuida al comprador en la cuenta corriente.

**Architecture:** `concepto_envases = devolucion` con `devolucion_origen = comprador`. Columnas nuevas en `recepciones_romana`. `RecepcionRomana::datosDevolucion()` entrega al comprador con forma de productor (`codigo` «RUT …»), y `CompradorEnvases` arma los rótulos.

**Tech Stack:** Laravel 13 / PHP 8.3, MySQL 8.4, Blade + JS, Playwright.

**Spec:** `docs/superpowers/specs/2026-12-15-devolucion-envases-comprador-design.md`

## Global Constraints

- RUT chileno validado con módulo 11 y normalizado a `76.123.456-7`. Razón social de 3 a 150 caracteres, guardada en mayúsculas.
- Las solicitudes de productor conservan su payload normalizado y su hash: los campos de comprador solo se agregan cuando el origen es comprador.
- Mensajes en español. `pint --test` y CI en MySQL.

## Review Focus

1. Editar una recepción de comprador desde Romana (corrección integral) debe mantener al comprador, no exigir un CSG.
2. Cambiar de comprador a productor (o al revés) en la corrección debe limpiar las columnas del otro origen.
3. Un RUT con puntos, sin puntos o con `k` minúscula es el mismo comprador en las sugerencias.
4. Una devolución de comprador no debe caer en «Sin productor asociado» en el estado de cuenta PDF ni en el Excel.
5. El diálogo de la Cuenta Envases que asocia una devolución por CSG no debe romper una recepción de comprador: responde un mensaje claro.

---

### Task 1: Registro en Romana

**Files:**
- Create: `database/migrations/2026_12_15_120000_agregar_comprador_a_devolucion_envases.php`
- Create: `app/Services/Envases/CompradorEnvases.php` with `normalizarRut(?string): ?string` (null if invalid), `codigo(string $rut): string` («RUT 76.123.456-7»), `esComprador(?string $codigo): bool`, `rut(?string $codigo): ?string` and `rotulo(?string $codigo, ?string $nombre, string $sinProductor = 'Sin productor asociado'): string`.
- Modify:
  - `RecepcionRomana`: fillable, `esDevolucionComprador()`, `datosDevolucion()`;
  - `CrearRecepcionRomanaRequest`;
  - `ServicioRecepcionRomana::datosRecepcion`, `datosDevolucion` and `asegurarCronologiaDevolucion`;
  - `RecepcionRomanaController` catálogos;
  - `GeneradorAvisoReciboPdf`.
- Test: `tests/Feature/Api/DevolucionEnvasesCompradorTest.php`

**Interfaces:**
- `datosDevolucion()` of a buyer returns:

  ```
  ['productor' => ['id' => null, 'codigo' => 'RUT 76.123.456-7', 'nombre' => 'FRUTOS DEL VALLE SPA'],
   'comprador' => ['rut' => '76.123.456-7', 'nombre' => 'FRUTOS DEL VALLE SPA'], 'guia_salida' => ?string]
  ```

- Catálogo `conceptos_envases` adds `{codigo: 'devolucion_comprador', nombre: 'Devolución de envases de comprador de fruta comercial (sin CSG)', concepto: 'devolucion', origen: 'comprador'}`.

- [ ] Write the failing tests:
  - `test_romana_registra_la_devolucion_de_un_comprador_sin_csg` covers: RUT inválido → 422 `devolucion_comprador_rut`; sin razón social → 422; creada con `devolucion.comprador`; movimientos `devolucion_envases` con `signo_cuenta` 1 y `datos.devolucion.productor.codigo` = 'RUT 76.123.456-7'; el catálogo incluye `devolucion_comprador`.
  - `test_la_devolucion_de_productor_conserva_su_contrato` covers: payload de productor sin `devolucion_origen` → igual que hoy.
- [ ] Run them (FAIL).
- [ ] Implement.
- [ ] Run them (PASS).
- [ ] Commit.

### Task 2: Correcciones y sugerencias

**Files:**
- Modify: `ServicioRecepcionRomana` update paths (lines ~189 and ~333) and `ServicioCorreccionPropiedadEnvases` (clear message for a buyer return).
- Modify: `ServicioDevolucionEnvases` with `compradores(Cliente): array`, and `salida()` adding despachos comerciales (`origen` 'despacho_comercial', `destinatario`, `aviso`).
- Modify: `DevolucionEnvasesController` and `routes/api.php` (`GET /api/envases/devoluciones/compradores/{cliente}`).
- Test: same file.

- [ ] Write the failing tests:
  - `test_corregir_una_devolucion_de_comprador_mantiene_o_cambia_el_origen`;
  - `test_sugiere_compradores_del_cliente_con_su_ultima_razon_social`;
  - `test_buscar_salida_encuentra_un_despacho_comercial_y_avisa`;
  - `test_la_correccion_de_propiedad_de_cuenta_envases_rechaza_una_devolucion_de_comprador_con_mensaje`.
- [ ] Run them (FAIL).
- [ ] Implement.
- [ ] Run them (PASS).
- [ ] Commit.

### Task 3: Atribución en cuenta corriente

**Files:**
- Modify:
  - `GeneradorEstadoCuentaEnvasesPdf` (two titles);
  - `GeneradorCuentaEnvasesProductorXlsx` (columns A/B);
  - the CC ENVASES Excel writer (CSG empty, productor «Comprador: …»);
  - `resources/js/office-container-accounts.js` (rótulos «CSG …»).
- Test: same file and the existing `DevolucionEnvasesCsgTest`.

- [ ] Write the failing test `test_el_estado_de_cuenta_agrupa_al_comprador_y_no_como_sin_productor`, covering the PDF text, the resumen por CSG with codigo 'RUT …' and the Excel rows with CSG ''.
- [ ] Run it (FAIL).
- [ ] Implement.
- [ ] Run it (PASS).
- [ ] Commit.

### Task 4: Oficina de Romana

**Files:**
- Modify: `resources/views/office/weighbridge.blade.php` (comprador block), `resources/js/office-weighbridge.js` (4th option → `devolucion` + `devolucion_origen` 'comprador'; comprador fields with `datalist` suggestions; Buscar salida with DC; detalle «DEVOLUCIÓN DE COMPRADOR»; editing selects the 4th option).
- Test: `tests/Browser/OfficeReceptionBuyerReturnTest.mjs`.

- [ ] Write the failing browser test: elegir el concepto, ver el bloque de comprador sin el selector CSG, payload con `concepto_envases: 'devolucion'`, `devolucion_origen: 'comprador'`, RUT y razón social, y DC precargando la razón social con el aviso.
- [ ] Run it (FAIL).
- [ ] Implement.
- [ ] Run it (PASS) along with the full browser suite and `test:js`.
- [ ] Update `docs/MODULO_ENVASES.md`.
- [ ] Open the PR.

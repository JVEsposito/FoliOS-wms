# Devolver una partida de Despacho nacional — plan de implementación

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Devolver una partida nacional pendiente a la operación de exportación, con motivo: el folio completo se reactiva con su número; una separación parcial vuelve como folio nuevo. En ambos casos el pallet entra a la bandeja de reingreso a cámara.

**Architecture:** Un método nuevo `ServicioDespachoNacionalPt::devolver()` en la misma transacción decide el caso. El caso parcial reutiliza `ServicioRepaletizaje::registrar` en modalidad `cambio_folio` con un indicador que acepta el origen bloqueado de mercado nacional. Ambos casos terminan en `ServicioReingresoCamara::registrar` con el origen nuevo `DevolucionNacional`.

**Tech Stack:** Laravel 13, PHP 8.3, MySQL 8, Blade + `resources/js/office-national-dispatch.js`, Playwright.

**Spec:** `docs/superpowers/specs/2026-12-04-devolver-partida-nacional-design.md`

## Global Constraints

- Permiso: middleware `can:gestionar-cargas` (el mismo de separar).
- Motivo: texto de 10 a 500 caracteres. Número nuevo: hasta 100 caracteres, en mayúsculas y único en la temporada.
- Solo partidas sin `despacho_id` y sin `devuelta_at`; temporada activa.
- Idempotencia: el mismo `operacion_id` con el mismo contenido devuelve la misma partida; con contenido distinto, 409.
- Textos en español: botón «Devolver», origen de reingreso «Devuelta de mercado nacional».

## Review Focus

1. **Doble clic o reintento** de la devolución: un solo REPA y un solo reingreso. (Tarea 2)
2. **Número nuevo igual a un folio existente** (por ejemplo, el original o el propio MN): se rechaza sin cambios. (Tarea 2)
3. **Devolver una partida que se despachó mientras tanto**: 422 sin cambios. (Tarea 2)
4. **Bandeja**: una partida devuelta deja de contar en las cajas pendientes. (Tarea 2)
5. **Folio completo con condición pendiente de prefrío**: vuelve `pendiente_prefrio` y no habilitado. (Tarea 2)

---

### Task 1: Columnas, origen de reingreso y aceptación del origen nacional en REPA

**Files:**
- Create: `database/migrations/2026_12_04_100000_agregar_devolucion_partidas_nacionales_pt.php`
- Modify: `app/Models/PartidaNacionalPt.php`, `app/Enums/OrigenReingresoCamara.php`
- Modify: `app/Services/Validacion/ServicioRepaletizaje.php` (`registrar` acepta `bool $devolucionNacional = false`; `validarFolioOperable` acepta un origen inactivo en estado `bloqueado` cuando el indicador está activo)

**Interfaces:**
- Produces: columnas `devuelta_at` (timestamp, nullable), `devuelta_por_user_id` (FK users, nullable), `motivo_devolucion` (string 500, nullable), `operacion_devolucion_id` (uuid, nullable, unique) y `folio_devuelto_id` (FK folios, nullable). `OrigenReingresoCamara::DevolucionNacional = 'devolucion_nacional'`, con etiqueta «Devuelta de mercado nacional». `ServicioRepaletizaje::registrar(array, User, ?Dispositivo = null, ?string $folioParaNacional = null, bool $devolucionNacional = false)`.
- Se prueba a través de la Tarea 2.

### Task 2: Servicio, ruta y pruebas de API

**Files:**
- Modify: `app/Services/DespachoNacional/ServicioDespachoNacionalPt.php` (`devolver(PartidaNacionalPt $partida, array $datos, User $usuario): PartidaNacionalPt`)
- Modify: `app/Http/Controllers/Api/DespachoNacionalPtController.php` (`devolver`, y en `index` el estado `devuelta`; las pendientes excluyen las devueltas)
- Modify: `routes/api.php` (`POST /despacho-nacional-pt/partidas/{partida}/devolver`, `can:gestionar-cargas`)
- Test: `tests/Feature/Api/DevolucionPartidaNacionalPtApiTest.php`

Pruebas:
- `test_devuelve_folio_completo_con_su_numero_a_la_bandeja_de_reingreso`: folio activo, `pendiente_ubicacion`, habilitado; reingreso pendiente con origen `devolucion_nacional` y el motivo; partida con `devuelta_at` y `folio_devuelto_id` igual al folio; `resumen.cajas_pendientes` en 0; filtro `estado=devuelta` con total 1.
- `test_devuelve_separacion_parcial_como_folio_nuevo_sin_tocar_el_original`: el original conserva 88 cajas y su ubicación; nace el folio `NUEVO-01` con 12 cajas, la composición del CSG 1002, activo y `pendiente_ubicacion`; el MN queda inactivo; REPA `cambio_folio`; reingreso del folio nuevo.
- `test_parcial_exige_numero_nuevo_y_rechaza_uno_existente`: 422 sin número; 422 con el número del original; sin cambios.
- `test_completa_rechaza_numero_nuevo`: 422.
- `test_reintento_con_el_mismo_uuid_no_duplica_y_contenido_distinto_da_409`: 1 REPA y 1 reingreso.
- `test_no_devuelve_partida_despachada_ni_sin_permiso`: 422 para una despachada y 403 para un usuario de solo consulta.
- `test_folio_completo_pendiente_de_prefrio_vuelve_pendiente_de_prefrio`.

### Task 3: Oficina

**Files:**
- Modify: `resources/views/office/national-dispatch.blade.php` (diálogo `#nationalReturnDialog`), `resources/js/office-national-dispatch.js` (botón `data-return-partida` en las filas pendientes; el campo de número solo si `snapshot.cajas_restantes > 0`; opción «Devueltas» en el selector de vista), y el CSS de la página si hace falta.
- Test: `tests/Browser/OfficeNationalReturnTest.mjs`: devolver una parcial envía `numero_folio` y `motivo` con un `operacion_id`; en una completa no se pide número; un motivo corto no llega al servidor.

### Task 4: Documentación y verificación

- Create: `docs/DESPACHO_NACIONAL_DEVOLUCION.md`.
- Verificación: `pint --test`; en MySQL, `DevolucionPartidaNacionalPtApiTest`, `DespachoNacionalPtApiTest` y `--filter='Repaletizaje|Reingreso'`; `npm run test:js`; `npm run test:browser`.

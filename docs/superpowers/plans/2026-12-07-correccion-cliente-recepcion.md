# Corrección del cliente de una recepción — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** El Administrador corrige el cliente de una recepción de Romana digitada con el cliente equivocado, y todo queda como si siempre hubiera sido del cliente correcto.

**Architecture:** Un servicio nuevo, `ServicioCorreccionClienteRecepcion`, sigue el patrón de `ServicioCorreccionNumeroGuia`: idempotencia por evento, control de versión, temporada activa y una sola transacción. Cambia en el mismo lugar el `cliente_id` de la recepción y de lo que cuelga de ella, salvo los lotes que ya entraron a proceso, que bloquean. Oficina agrega un diálogo en el expediente de Romana, igual al de N° de guía.

**Tech Stack:** Laravel 13 / PHP 8.3, MySQL 8, Blade + JS de Oficina, Playwright.

**Spec:** `docs/superpowers/specs/2026-12-07-correccion-cliente-recepcion-design.md`

## Global Constraints

- Español neutro en código, mensajes y documentación.
- Gate `corregir-recepciones-validadas` (Administrador con acceso a Romana).
- `PUT /api/romana/recepciones/{recepcion}/cliente` con `operacion_id` (uuid), `version_conocida` (int ≥ 1), `cliente_id` (uuid existente), `motivo` (10–2000).
- Mismo `operacion_id` y mismo payload devuelven la recepción. Mismo `operacion_id` con otro payload da `ConflictoOperacion` (409).
- Solo la temporada activa. No se permiten recepciones anuladas ni eliminadas.
- Sin borrado físico. No se crean asientos de envases: se cambia `cliente_id` en el mismo lugar.

## Review Focus

1. **Guía repetida:** el cliente nuevo ya tiene la misma guía vigente en la temporada. Se espera un 422 que nombra la recepción que la usa, sin cambios.
2. **Lote en proceso:** el lote está en una orden de proceso, tiene entregas o tiene trazabilidad PT. Se espera un 409 con el número de lote, sin cambios.
3. **CSG no asociado:** el CSG de un segmento no está asociado al cliente nuevo. Se espera un 422 con el código CSG.
4. **Doble clic o reintento:** el mismo `operacion_id` devuelve el resultado sin un segundo evento.
5. **Saldos de envases:** la cuenta del cliente anterior queda sin la guía y la del cliente nuevo la tiene, con la misma existencia física.

---

### Task 1: Servicio, API y pruebas

**Files:**
- Modify: `app/Enums/TipoEventoRomana.php` (agregar `ClienteCorregido = 'cliente_corregido'`)
- Create: `app/Services/Romana/ServicioCorreccionClienteRecepcion.php`
- Modify: `app/Http/Controllers/Api/RecepcionRomanaController.php` (método `corregirCliente`)
- Modify: `routes/api.php` (ruta junto a `numero-guia`, con `can:corregir-recepciones-validadas`)
- Test: `tests/Feature/Api/CorreccionClienteRecepcionTest.php` (usa `PreparaInspeccionesEnvases`, `PreparaRecepcionValidadaCorregible`, `RefreshDatabase`)

**Interfaces:**
- Produces: `ServicioCorreccionClienteRecepcion::corregir(RecepcionRomana $recepcion, array $datos, User $usuario): RecepcionRomana`. La respuesta de la API usa el mismo `$this->recepcion(...)` que `corregirNumeroGuia`. Evento `cliente_corregido` con `datos = {motivo, resumen: "<anterior> → <nuevo>", cliente_anterior: {id, codigo, nombre}, cliente_nuevo: {id, codigo, nombre}}`.

- [ ] **Step 1: Write the failing tests**

Escenario: `recepcionCerradaConDosGuias(dosCsg: true)` y `lote($segmentos[0])`. El cliente nuevo es `Cliente` 'CLI-NUEVO', y los dos productores se asocian a él (`productoresCsg()->attach`).

- `test_corrige_el_cliente_en_recepcion_guias_lotes_y_cuenta_de_envases`: responde 200 con `data.cliente.id` igual al nuevo. Comprueba:
  - la recepción tiene el `cliente_id` y el `cliente_nombre_snapshot` nuevos y `version` + 1;
  - todas las guías, todos los `movimientos_envases` de la recepción y el lote quedan con el cliente nuevo;
  - el saldo de la cuenta corriente de envases (`ServicioCuentaCorrienteEnvases`) del cliente anterior queda en 0 movimientos para la recepción;
  - hay un evento `cliente_corregido` con resumen `'Cliente corrección → Cliente nuevo'`.
- `test_reintento_devuelve_lo_mismo_y_otro_contenido_es_409`.
- `test_rechaza_guia_ya_usada_por_el_cliente_nuevo`: otra recepción del cliente nuevo con guía 1511. Se espera 422 y ningún cambio.
- `test_rechaza_csg_no_asociado_al_cliente_nuevo`: sin `attach` de los productores. Se espera 422 con 'CSG-CORR' y ningún cambio.
- `test_rechaza_si_un_lote_ya_esta_en_proceso`: el lote en `EntregaParcialProceso`. Se espera 409 con 'LOTE-CORR-1' y ningún cambio.
- `test_rechaza_mismo_cliente_y_solo_administrador`: el mismo cliente da 422; `OperadorRomana` da 403.

- [ ] **Step 2: Run to verify they fail**

Run: `php artisan test tests/Feature/Api/CorreccionClienteRecepcionTest.php`
Expected: FAIL (404 en la ruta).

- [ ] **Step 3: Implement**

Dentro de `DB::transaction(attempts: 3)`, en este orden:

1. Bloquear la recepción (`lockForUpdate`).
2. Revisar la idempotencia por `EventoRecepcionRomana.operacion_id`.
3. Validar el estado: no anulada ni eliminada, temporada activa, versión.
4. Bloquear el cliente nuevo y validar que esté activo y sea distinto del actual.
5. Revisar los bloqueos en el orden del spec:
   - guías vigentes del cliente nuevo;
   - `DocumentoSalidaEnvases::asegurarSinDespacho` si hay `numero_guia_salida`;
   - CSG de los segmentos con `disponibleParaCliente`;
   - `bloqueoRecepcion`;
   - salida conciliada (`DetalleGuiaDespachoEnvase.movimiento_origen_id` o `MovimientoEnvase.movimiento_origen_id` sobre una salida de la recepción);
   - lotes vigentes en `lotes_version_orden_mp`, `reservas_lote_orden_proceso_mp`, `entregas_fruta_proceso` sin `anulado_at`, `trazabilidad_folio_origenes`, o en estado `EntregaParcialProceso`/`EntregadoProceso`.
6. Hacer los `update` masivos del spec.
7. Crear el evento.

- [ ] **Step 4: Run tests → PASS. Run pint.**

- [ ] **Step 5: Commit** `feat(romana): corregir el cliente de una recepción digitada con el cliente equivocado`

### Task 2: Oficina

**Files:**
- Create: `resources/js/office-weighbridge-client.js` (`createClientCorrection({dialog, api, escapeHtml, operationUuid, toast, clients, onSaved})`, igual a `office-weighbridge-guide-number.js`)
- Modify: `resources/js/office-weighbridge.js`:
  - montaje y botón `clientCorrectionButton`, visible para administrador, en recepción no anulada ni eliminada;
  - etiqueta `cliente_corregido: 'Cliente corregido (administración)'`;
  - `cliente_corregido` agregado a la lista que muestra `datos.resumen`.
- Modify: `resources/views/office/weighbridge.blade.php` (botón «Corregir cliente» junto a «Corregir N° de guía», y `<dialog id="clientCorrectionDialog">`)
- Test: `tests/Browser/OfficeWeighbridgeClientTest.mjs`

- [ ] **Step 1: Prueba de navegador (RED)**
  - el administrador abre el expediente;
  - «Corregir cliente» lista los clientes del catálogo menos el actual;
  - sin motivo no envía;
  - envía `{cliente_id, motivo, version_conocida, operacion_id}`;
  - un 503 seguido de un reintento conserva el `operacion_id`;
  - el toast nombra al cliente nuevo;
  - el operador no ve el botón.
- [ ] **Step 2:** `npm run build`, exportar el HTML (`ESTIBA_EXPORTAR_UI_TESTS=1 php artisan test --filter=EstructuraOficinaTest`) y correr. Expected: FAIL (no existe el botón).
- [ ] **Step 3:** Implementar, compilar y correr. Expected: PASS.
- [ ] **Step 4: Commit** `feat(oficina): diálogo para corregir el cliente de una recepción`

### Task 3: Documentación y verificación

- Modify: `docs/MODULO_ROMANA.md` (sección «Corregir cliente»: qué cambia, rechazos y efecto en la cuenta de envases).
- Verificar:
  - `pint --test`;
  - en MySQL: la prueba nueva + `CorreccionNumeroGuiaTest`, `CorreccionIntegral*`, `ReasignacionEnvasesTest`, `CuentaCorriente*` y `RecepcionRomana*`;
  - `npm run test:js`;
  - `npm run test:browser`.
- Commit, push y PR a `main`.

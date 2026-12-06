# Transferencia de folios PT entre clientes — plan de implementación

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Traspasar folios PT completos de un cliente a otro, con registro, motivo y trazabilidad, sin mover los pallets.

**Architecture:** `ServicioTransferenciaClientePt` con `revisar()` (sin efectos) y `transferir()` (transacción idempotente). La pertenencia al vendedor se resuelve con `AlcancePortalCliente::nombresExportadora`. Finanzas prefiere el `folios.cliente_comercial_id` nuevo.

**Tech Stack:** Laravel 13, PHP 8.3, MySQL 8, Blade + JS de Oficina, Playwright.

**Spec:** `docs/superpowers/specs/2026-12-06-transferencia-clientes-pt-design.md`

## Global Constraints

- Permiso: `puedeResolverComercialmenteCarga` (rol Administrador o Despachador en `frigorifico.cargas`). Para ver, `puede_consultar_catalogo_cargas`.
- Entre 1 y 100 folios, distintos. Motivo de 10 a 500 caracteres. Referencia opcional de hasta 150.
- Temporada activa. `operacion_id` UUID con hash del payload.
- Código de la transferencia: `TCL-` más 6 dígitos, desde `secuencias_documentos` con la clave `transferencias_cliente_pt`.

## Review Focus

1. **Folio replicado con una exportadora escrita distinta** (alias o nombre de Validación): se reconoce como del vendedor. (Tarea 2)
2. **Folio ya transferido antes** (tiene `cliente_comercial_id`): pertenece al cliente comercial, no a su exportadora original. (Tarea 2)
3. **Reintento con el mismo UUID**: una sola transferencia. (Tarea 2)
4. **Un solo folio inválido**: no cambia ninguno. (Tarea 2)
5. **Finanzas** cobra al comprador después de la transferencia. (Tarea 2)

---

### Task 1: Datos, permiso y oficina

- Migración `2026_12_06_100000_crear_transferencias_cliente_pt.php`: tablas `transferencias_cliente_pt` y `transferencia_cliente_pt_folios`, `folios.cliente_comercial_id` (FK a clientes, nullable) y la secuencia.
- Modelos `TransferenciaClientePt` y `TransferenciaClientePtFolio` (`ImpideEliminacionFisica`). `Folio` gana el fillable y la relación `clienteComercial`.
- Identidad: `puede_transferir_clientes_pt` = `puedeResolverComercialmenteCarga`.
- Oficina: clave `transferencias-clientes` en Frigorífico, ruta web `/oficina/frigorifico/transferencias-clientes`, entrada en `CatalogoOficinas`.

### Task 2: Servicio, API y pruebas

- `GET /api/transferencias-cliente-pt` (lista paginada), `GET /api/transferencias-cliente-pt/opciones` (clientes activos), `POST /api/transferencias-cliente-pt/revisar` y `POST /api/transferencias-cliente-pt`.
- Prueba `tests/Feature/Api/TransferenciaClientePtApiTest.php`:
  - `test_transfiere_folios_completos_sin_moverlos`: la exportadora y el cliente comercial cambian; ubicación, composición y trazabilidad por línea quedan iguales; registro TCL con 2 folios y sus cajas.
  - `test_reconoce_al_vendedor_por_alias_y_nombre_de_validacion`.
  - `test_folio_ya_transferido_pertenece_a_su_cliente_comercial`.
  - `test_rechaza_todo_si_un_folio_esta_en_carga_o_no_es_del_vendedor`.
  - `test_revisar_no_cambia_nada_y_muestra_rechazos`.
  - `test_reintento_mismo_uuid_y_409_con_otro_contenido`.
  - `test_solo_despachador_y_administrador`.
  - `test_finanzas_lee_al_comprador`.
  - `test_trazabilidad_del_folio_muestra_la_transferencia`.

### Task 3: Oficina

- `resources/views/office/client-transfers.blade.php` y `resources/js/office-client-transfers.js` (registrado en Vite).
- Flujo: formulario → «Revisar» → tabla de folios con rechazos → «Transferir N folios» → historial.
- Prueba `tests/Browser/OfficeClientTransfersTest.mjs`.

### Task 4: Documentación y verificación

- `docs/TRANSFERENCIA_CLIENTES_PT.md`.
- `pint --test`; en MySQL, la prueba nueva más `--filter='Portal|FolioLeido|Expediente|Existencias'`; `npm run test:js`; `npm run test:browser`; `npm run build`.

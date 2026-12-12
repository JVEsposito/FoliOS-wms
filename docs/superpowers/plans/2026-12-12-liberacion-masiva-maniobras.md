# Liberar todas las maniobras — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task.

**Goal:** El administrador libera desde Operación ahora todas las maniobras abiertas que nadie tomó, con resumen previo, motivo y registro.

**Architecture:** Un servicio nuevo, `ServicioLiberacionMasivaManiobras`, recorre los pallets con tareas no tomadas de la temporada activa y reutiliza `ServicioAdministracionPallets::liberarTareasNoIniciadas` con una transacción por pallet. Una tabla registra cada liberación y da la idempotencia. Oficina agrega un botón y un diálogo en el puesto de mando del planificador.

**Spec:** `docs/superpowers/specs/2026-12-12-liberacion-masiva-maniobras-design.md`

## Global Constraints

- Español neutro. Gate `administrar-camaras`. Solo la temporada activa. Sin borrado físico.
- Respetadas: una tarea `asumida` o `en_proceso`, o con `iniciada_at`; una maniobra con `secuencia_actual > 1` o con un paso completado; una custodia temporal activa.

## Review Focus

1. **Un camarero toma una maniobra entre el resumen y la liberación:** queda respetada y no se cancela.
2. **Maniobra de varios pallets:** se libera una sola vez y no se cuenta doble.
3. **Reintento con el mismo `operacion_id`:** no duplica el registro y retoma lo pendiente.
4. **Pausada por discrepancia sin custodia:** se libera y su discrepancia queda resuelta.
5. **Sin nada que liberar:** responde con 0 liberadas y deja el registro.

### Task 1: Servicio, tabla y API
- Create: migración `liberaciones_masivas_maniobras`, modelo `LiberacionMasivaManiobras`, `app/Services/Planificador/ServicioLiberacionMasivaManiobras.php` (`resumen(): array`, `liberar(array $datos, User $usuario): LiberacionMasivaManiobras`), métodos `resumenLiberacion` y `liberarTodas` en `IntervencionPlanificadorController`, rutas en `routes/planner.php` bajo `can:administrar-camaras`.
- Test: `tests/Feature/Api/LiberacionMasivaManiobrasTest.php` con:
  - libera las pendientes y respeta la asumida;
  - libera la pausada por discrepancia;
  - un reintento devuelve lo mismo y otro motivo da 409;
  - el resumen cuenta por tipo;
  - solo administrador.
- TDD: RED (404), GREEN, pint y commit.

### Task 2: Oficina
- Create: `resources/js/office-operation-release-all.js`.
- Modify: `office-operation-now.js` (montaje), `operation-now.blade.php` (botón `plannerReleaseAllOpen` y `<dialog id="operationReleaseAllDialog">`) y el CSS.
- Test: `tests/Browser/OfficeOperationReleaseAllTest.mjs`:
  - sin permiso no se ve el botón;
  - el resumen se muestra;
  - sin motivo no envía;
  - el reintento conserva el `operacion_id`;
  - el toast muestra el resultado.
- RED, GREEN y commit.

### Task 3: Documentación y verificación
- Agregar la sección «Liberar todas las maniobras» en `docs/INTERFAZ_OPERACION_AHORA.md`.
- Verificar: `pint --test`; en MySQL, las pruebas nuevas y las de administración de pallets, planificador e intervenciones; `test:js`; `test:browser`.
- PR.

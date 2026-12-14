# Plano de cámaras MP — PR 1 (backend) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task.

**Goal:** El servidor registra en qué columnas de una cámara MP está cada lote, sugiere dónde ubicarlo, avisa si tapa lotes y mantiene el plano al día con las entregas, los traslados y las anulaciones.

**Architecture:** La tabla `ocupaciones_columna_mp` guarda la ocupación vigente por columna (`posiciones` de nivel 1 de la cámara MP), y `camaras.altura_maxima_bins` fija la capacidad. `ServicioPlanoCamaraMp` concentra las reglas físicas (alcance, altura, mismo cliente, visibilidad y tapado), la sugerencia y los cambios. Los servicios de entrega, traslado y anulación lo llaman dentro de sus transacciones.

**Spec:** `docs/superpowers/specs/2026-12-13-plano-camaras-mp-design.md`

## Global Constraints

- Español neutro. Temporada activa. Idempotencia por `operacion_id` y hash.
- El frente de la banda es la posición de número más alto. Columna = `posiciones` con `nivel = 1`.
- Orden de bloqueo: lote → cámara.
- Permisos: gate `ubicar-lotes-camara-mp` (Administrador, Supervisor de frío y Digitador MP con `materia-prima.digitacion`; Camarero de frío con `frigorifico.camaras`). Ver el plano exige `consultar-materia-prima`.

## Review Focus

1. **Detrás de otro lote:** dejar un lote detrás de una columna ocupada se rechaza con 422 y nombra el lote del frente.
2. **Apilar sobre otro cliente:** se rechaza con 422.
3. **Tapar sin confirmar:** da 409 y nombra los lotes tapados; con `confirmar_tapado` se ubica.
4. **Entrega de un lote ubicado:** descuenta desde el frente y de arriba hacia abajo, y la columna que queda en 0 se libera.
5. **Traslado o anulación:** el lote sale del plano y su espacio queda libre.

### Task 1: Datos, servicio y API
- Migración: `camaras.altura_maxima_bins` y `ocupaciones_columna_mp`. Modelo `OcupacionColumnaMp`. El campo de altura en el fillable y en `ServicioConfiguracionCamara` (crear y actualizar), validado solo para MP y no menor que la pila ocupada más alta.
- `app/Services/MateriaPrima/ServicioPlanoCamaraMp.php`:
  - `plano(Camara): array`;
  - `sugerir(LoteMateriaPrima): array{columnas, tapa}`;
  - `ubicar(LoteMateriaPrima, array, User, bool $reubicar = false): array`;
  - `descontar(LoteMateriaPrima, int $bins, User, string $motivo)`;
  - `retirar(LoteMateriaPrima, User, string $motivo)`.
- `MovimientoCamaraMpController` o un controlador nuevo, `PlanoCamaraMpController`. Rutas en `routes/api.php`. Gate en `AppServiceProvider`. `AlcanceOperacionalUsuario::puedeUbicarLotesCamaraMp` y la capacidad `puede_ubicar_lotes_camara_mp` en `IdentidadOficina`.
- Pruebas: `tests/Feature/Api/PlanoCamaraMpTest.php`:
  - ubicar, con el plano mostrando la pila y la visibilidad;
  - la sugerencia prefiere el mismo cliente y continúa en la banda contigua;
  - rechazos: detrás de otro lote, otro cliente, altura y más bins que los sin ubicar;
  - tapado con 409 y luego con confirmación;
  - reubicar;
  - idempotencia;
  - permisos (Camarero de frío sí, Validador no);
  - altura configurable.

### Task 2: Integraciones
- `ServicioFrutaProceso::registrar` → `descontar`.
- `ServicioTrasladoLoteMateriaPrima::trasladar` → `retirar`.
- `ServicioLoteMateriaPrima::anular` → `retirar`, si aplica.
- Pruebas en `PlanoCamaraMpTest`:
  - una entrega descuenta desde el frente;
  - anular la entrega deja los bins sin ubicar;
  - el traslado libera;
  - la anulación libera.
- Las suites existentes de Fruta a proceso, traslado y lotes MP siguen en verde.

### Task 3: Documentación y verificación
- Sección «Plano de estiba» en `docs/MODULO_MATERIA_PRIMA.md`, en reemplazo de «no ocupa una posición del plano frigorífico».
- Verificar: `pint --test` y, en MySQL, las pruebas nuevas, las de MP, Arquitectura y cámaras.
- PR.

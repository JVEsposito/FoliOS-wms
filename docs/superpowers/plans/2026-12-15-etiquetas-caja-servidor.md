# Etiquetas de caja — servidor (PR 1/3) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** API que arma, a partir de un folio PT, etiquetas de caja totalmente editables por línea de composición y genera ZPL para Zebra/Bixolon, con plantillas por cliente e historial auditable.

**Architecture:** Un diseño en código describe elementos en mm sobre 100 × 50. Un renderizador los traduce a ZPL según el perfil de impresión de Materiales. `ServicioCamposEtiquetaCaja` precarga los campos desde la composición del folio, usando `ServicioEtiquetasPt::etiqueta()`, el lote MP, las órdenes de proceso y la tabla de provincias, y también desde la plantilla. `ServicioImpresionEtiquetaCaja` valida versión, reimpresión e idempotencia, y guarda un snapshot con los valores originales y los corregidos.

**Tech Stack:** Laravel 13 / PHP 8.3, MySQL 8.4 en CI, PHPUnit.

**Spec:** `docs/superpowers/specs/2026-12-15-etiquetas-caja-design.md`

## Global Constraints

- Código, mensajes y documentación en español. `pint --test` debe pasar.
- Errores de dominio:
  - `DomainException` / `ValidationException` → 422;
  - `ConflictoOperacion` → 409;
  - un usuario sin permiso → 403.
- Idempotencia: `operacion_id` UUID + `payload_hash`. Mismo UUID y mismo contenido devuelve el resultado previo; mismo UUID con otro contenido da `ConflictoOperacion`.
- Sin borrado físico (`ImpideEliminacionFisica`) en impresiones y plantillas.
- Temporada activa: solo folios de la temporada activa, con `GuardiaTemporadaActiva`.
- Imprimir no modifica el folio, el inventario ni la trazabilidad.
- Cantidad por línea de 1 a 500; total por trabajo, hasta 1.000.
- Cada campo admite hasta 80 caracteres. El `codigo` admite ASCII imprimible (32–126), de 1 a 40 caracteres.
- Permisos:
  - imprimir y consultar: `can:imprimir-etiquetas-pt`;
  - crear o editar plantillas y guardar valores por defecto: nuevo gate `gestionar-plantillas-etiqueta-caja`, para Administrador y SupervisorFrio.

## Claves de campo (contrato de API)

`CAMPOS`, en este orden:

```
especie, variedad, categoria, calibre, lote, fecha_embalaje, hora, prc, codigo_linea, marca,
csp, comuna_planta, provincia_planta, region_planta, predio, csg, comuna_productor,
provincia_productor, region_productor, ggn, embalaje, peso_neto, cse, exportador, origen, codigo
```

`CAMPOS_PLANTILLA` son los campos donde manda la plantilla y que "guardar como valores por defecto" escribe:

```
especie, hora, codigo_linea, csp, comuna_planta, provincia_planta, region_planta, cse, exportador, origen
```

En el resto de los campos manda el folio; la plantilla solo se usa si el folio trae un valor vacío.

## Review Focus

1. Folio sin composición (solo `csg`, `predio` y `cantidad_cajas` sueltos): debe producir una línea con esos datos, no un error.
2. Lote MP inexistente o con otra temporada: el GGN queda vacío y editable, sin excepción.
3. Un campo con `^`, `~` o `\` (por ejemplo un predio "EL ^SOL"): el ZPL debe escaparlo y no cortar el formato.
4. Un perfil vertical de 50 × 100 mm (rollo angosto): la etiqueta debe girar, no quedar recortada.
5. Si el folio cambió entre el borrador y la impresión (reembalaje), la respuesta es 409 con un mensaje claro y no se guarda el trabajo.

Cada punto tiene su prueba en la tarea indicada.

---

### Task 1: Tablas y modelos

**Files:**
- Create: `database/migrations/2026_12_15_090000_crear_etiquetas_caja.php`
- Create: `app/Models/PlantillaEtiquetaCaja.php`, `app/Models/ImpresionEtiquetaCaja.php`
- Test: `tests/Feature/Api/EtiquetasCajaApiTest.php` (se crea aquí y crece en las tareas siguientes)

**Interfaces:**
- Produces:
  - `plantillas_etiqueta_caja`: `id uuid`, `codigo string(40) unique`, `nombre string(120)`, `diseno string(40)` (por defecto `caja_exportacion`), `cliente_id` nullable FK `clientes` (restrict), `valores json`, `activo bool`, `actualizado_por_user_id` nullable FK `users`, timestamps.
  - `impresiones_etiqueta_caja`:
    - `id uuid`, `operacion_id uuid unique`, `payload_hash char(64)`;
    - `temporada_id`, `folio_id`, `plantilla_etiqueta_caja_id` y `perfil_impresion_etiqueta_id`, todos FK restrict;
    - `user_id`, `dispositivo_id` nullable;
    - `version_folio string(64)`, `total_etiquetas unsignedInteger`, `motivo_reimpresion text` nullable;
    - `etiquetas json`, `plantilla_snapshot json`, `perfil_snapshot json`;
    - `resultado_envio string(20)` nullable, `mensaje_envio string(255)` nullable;
    - timestamps; index (`folio_id`, `plantilla_etiqueta_caja_id`).
  - La migración inserta la plantilla `CAJA-EXPORTACION`, "Caja exportación", sin cliente, con `valores`:
    - `origen`: "PRODUCE OF CHILE / PRODUCTO DE CHILE";
    - `especie`: "CHERRIES/CEREZAS";
    - `csp`: `config('materia_prima.csp_planta')` o "".
  - Modelos con `HasUuids` e `ImpideEliminacionFisica`. `ImpresionEtiquetaCaja` implementa `PerteneceATemporada` con `TemporadaPorColumna`. Casts json → array.

- [ ] Step 1: Write the failing test `test_migracion_crea_plantilla_base_caja_exportacion`. Assert one `PlantillaEtiquetaCaja` with `codigo` CAJA-EXPORTACION, `diseno` caja_exportacion and `valores['origen']` = "PRODUCE OF CHILE / PRODUCTO DE CHILE".
- [ ] Step 2: Run `php artisan test --filter=EtiquetasCajaApiTest`. Expected: FAIL (class not found).
- [ ] Step 3: Write the migration and the models.
- [ ] Step 4: Run it again. Expected: PASS.
- [ ] Step 5: Commit.

### Task 2: Diseño y ZPL

**Files:**
- Create: `app/Services/EtiquetasCaja/CamposEtiquetaCaja.php`, with `public const CAMPOS`, `public const CAMPOS_PLANTILLA` and `public const ETIQUETAS` (key → visible label, e.g. `ggn` → "GGN").
- Create: `app/Services/EtiquetasCaja/DisenoCajaExportacion.php`
- Create: `app/Services/EtiquetasCaja/RenderizadorZplEtiquetaCaja.php`
- Test: `tests/Unit/EtiquetasCaja/RenderizadorZplEtiquetaCajaTest.php`

**Interfaces:**
- Produces:
  - `DisenoCajaExportacion::ANCHO_MM = 100`, `ALTO_MM = 50`.
  - `DisenoCajaExportacion::elementos(array $campos): array<int, array>`. Element types:
    - `['tipo'=>'texto','x','y','w','h','valor','alineacion'=>'L'|'C','inverso'=>bool]`
    - `['tipo'=>'linea','x','y','w','h']`
    - `['tipo'=>'recuadro','x','y','w','h']`
    - `['tipo'=>'code128','x','y','w','h','valor']`
    - `['tipo'=>'datamatrix','x','y','modulo','valor']`
  - Layout following the photo: barcode on the upper left, then GROWER/PRODUCTOR with predio/CSG/COM/PROV/REG/GGN, then the PRODUCE OF CHILE / EXPORTED BY CSE block; on the right, the inverted CAT box, the large calibre, the DataMatrix with its number, EMB, NET WT, especie/variedad, packing date, LOT, PRC, PACKED BY CSP/COM/PROV/REG, marca, codigo_linea and HOUR. Coordinates are free as long as no element leaves the 100 × 50 frame.
  - `RenderizadorZplEtiquetaCaja::renderizar(array $elementos, float $anchoDisenoMm, float $altoDisenoMm, array $perfil, int $cantidad): string`:
    - `$perfil` takes `dpi`, `ancho_mm`, `alto_mm`, `orientacion` from `perfiles_impresion_etiquetas`;
    - emits `^XA^CI28^PW..^LL..^LH0,0`, the elements and `^PQ{cantidad}^XZ`;
    - texts use `^A0N`, `^FB{w},1,0,{L|C},0`, `^FH\` and escape `\`→`\5C`, `^`→`\5E`, `~`→`\7E` (same as `GeneradorEtiquetaMaterialZpl::campo`);
    - Code 128 uses `^BCN,{h},N,N,N`; DataMatrix uses `^BXN,{modulo},200`;
    - a vertical profile turns the design 90° using `^FWR` and swapped coordinates;
    - the design scales uniformly to fit the profile.

- [ ] Step 1: Write the failing tests:
  - `test_genera_zpl_con_dimensiones_del_perfil_y_cantidad`: profile 203 dpi, 100×50 horizontal, `^PW799`, `^LL399`, `^PQ12`, and `^BXN` and `^BCN` with `^FD700006795^FS`.
  - `test_escapa_caracteres_de_control_zpl`: predio `EL ^SOL~\` produces `EL \5ESOL\7E\5C` and no raw `^SOL`.
  - `test_perfil_vertical_gira_el_diseno`: profile 300 dpi, 50×100 vertical, `^PW591`, `^LL1181` and `^FWR`.
  - `test_ningun_elemento_sale_del_marco` over `DisenoCajaExportacion::elementos()` with all fields filled.
- [ ] Step 2: Run `php artisan test tests/Unit/EtiquetasCaja`. Expected: FAIL.
- [ ] Step 3: Implement the three classes.
- [ ] Step 4: Run it again. Expected: PASS.
- [ ] Step 5: Commit.

### Task 3: Precarga de campos desde el folio

**Files:**
- Create: `app/Services/EtiquetasCaja/ProvinciasChile.php` with `public static function region(?string $provincia): string`. It returns the region number as text ("6" for Cachapoal, "13" for Santiago), comparing without accents and case-insensitively, and "" when the province is unknown. It covers the 56 provinces and the 16 regions, Ñuble (16) included.
- Create: `app/Services/EtiquetasCaja/ServicioCamposEtiquetaCaja.php`
- Test: `tests/Feature/Api/EtiquetasCajaApiTest.php` and `tests/Unit/EtiquetasCaja/ProvinciasChileTest.php`

**Interfaces:**
- Consumes: `ServicioEtiquetasPt::etiqueta(Folio)` (array with `composicion` lines carrying especie/variedad/calibre/categoria/envase_validacion_id/csg/predio/fecha_embalaje/lote_materia_prima/proceso_packing/marca/cantidad_cajas) and `ServicioEtiquetasPt::version(Folio)`.
- Produces: `ServicioCamposEtiquetaCaja::borrador(Folio $folio, PlantillaEtiquetaCaja $plantilla): array`, which returns:

  ```
  ['folio' => ['id','numero_folio','cantidad_cajas'], 'version' => string,
   'plantilla' => ['id','codigo','nombre','diseno'],
   'lineas' => [['indice' => int, 'cantidad' => int, 'campos' => [clave => string, …] /* las 26 de CAMPOS */]]]
  ```

  Source of each field:
  - `fecha_embalaje`: dd/mm/aa.
  - `peso_neto`: "{kilos sin ceros} KG", from the envase's `kilos_netos_por_caja`; "" if it is missing.
  - `embalaje`: the envase's `codigo_externo`.
  - `ggn`: `LoteMateriaPrima` of the same temporada with `numero_lote` = `lote_materia_prima`.
  - `comuna_productor` and `provincia_productor`: the most recent `LoteVersionOrdenMp` with `csg_snapshot` = csg.
  - `region_productor`: `ProvinciasChile::region()`.
  - `codigo`: `numero_folio`.
  - Everything else follows the spec table, with the `CAMPOS_PLANTILLA` rule.
  - Values are uppercase, except `fecha_embalaje`.

- [ ] Step 1: Write the failing tests:
  - `test_borrador_precarga_una_linea_por_composicion_con_ggn_ubicacion_y_envase`: fixture with two lines, lot 10190 with GGN 4052852763714, an order with comuna CODEGUA / provincia CACHAPOAL for CSG 116078, envase GFLKV501LM 5 kg. Assert line 0: `ggn` 4052852763714, `region_productor` "6", `embalaje` GFLKV501LM, `peso_neto` "5 KG", `codigo` = folio, `cantidad` = cajas of the line, `origen` from the plantilla.
  - `test_borrador_sin_composicion_usa_los_datos_sueltos_del_folio`.
  - `test_borrador_con_lote_desconocido_deja_ggn_vacio`.
  - `test_plantilla_manda_en_campos_fijos_y_folio_en_los_demas`: the plantilla has `marca` "X" and the line has marca "LA AGUADA", so marca = "LA AGUADA"; the plantilla has `cse` "118414", so cse = "118414".
  - The unit test for `ProvinciasChile` covers Cachapoal → 6, "Ñuble"/"Diguillín" → 16, "santiago" → 13, and an unknown province → "".
- [ ] Step 2: Run them. Expected: FAIL.
- [ ] Step 3: Implement both classes.
- [ ] Step 4: Run them again. Expected: PASS.
- [ ] Step 5: Commit.

### Task 4: Generar, reimprimir e idempotencia

**Files:**
- Create: `app/Services/EtiquetasCaja/ServicioImpresionEtiquetaCaja.php`
- Test: `tests/Feature/Api/EtiquetasCajaApiTest.php`

**Interfaces:**
- Consumes: Tasks 2 and 3.
- Produces: `generar(array $datos, User $usuario, ?string $dispositivoId = null): array{0: ImpresionEtiquetaCaja, 1: string $zpl, 2: bool $creada}`.
- `$datos`:

  ```
  {operacion_id, folio_id, version, plantilla_id, perfil_id, motivo_reimpresion?, guardar_valores_plantilla?: bool,
   etiquetas: [{indice, cantidad, campos: {clave: valor}}]}
  ```

- Behavior:
  - The transaction locks the folio and runs `GuardiaTemporadaActiva`.
  - The folio must be in `ServicioEtiquetasPt::consulta()`; otherwise `DomainException` "El folio no está disponible para etiquetar.".
  - If `version` ≠ `version()`: `ConflictoOperacion` "El folio cambió desde que lo abriste (reembalaje o corrección). Actualiza las etiquetas.".
  - Each `indice` must exist in the draft. `campos` replaces the draft completely: keys outside `CAMPOS` are rejected, and missing keys stay empty.
  - Reprinting the same `indice` of the same folio with the same plantilla requires `motivo_reimpresion` (≥ 5 characters), as a `ValidationException` on the `motivo_reimpresion` key.
  - The `etiquetas` snapshot stores, per line, `indice`, `cantidad`, `campos`, `originales` (draft values) and `corregidos` (list of keys whose value changed).
  - The ZPL is the concatenation of one `^XA…^PQn^XZ` per line.
  - With `guardar_valores_plantilla` = true, the gate `gestionar-plantillas-etiqueta-caja` is required (otherwise `OperacionNoAutorizada`). The plantilla's `CAMPOS_PLANTILLA` keys are then updated with the values of the first line.
  - A repeated UUID with the same hash returns the stored record and re-renders the ZPL from the snapshot (`creada` false). The same UUID with another hash throws `ConflictoOperacion`.

- [ ] Step 1: Write the failing tests:
  - `test_imprime_con_campos_corregidos_y_guarda_originales` (ggn and calibre edited, `corregidos` = ['calibre','ggn'], ZPL contains the new values and `^PQ` with the quantity, the folio is unchanged).
  - `test_reintento_mismo_uuid_no_duplica` and `test_mismo_uuid_otro_contenido_es_conflicto`.
  - `test_reimpresion_exige_motivo`.
  - `test_folio_cambiado_responde_409_y_no_guarda`.
  - `test_rechaza_cantidad_fuera_de_rango_y_codigo_no_ascii`.
  - `test_guardar_valores_plantilla_solo_supervisor`.
- [ ] Step 2: Run them. Expected: FAIL.
- [ ] Step 3: Implement the service.
- [ ] Step 4: Run them again. Expected: PASS.
- [ ] Step 5: Commit.

### Task 5: API, permisos y documentación

**Files:**
- Create: `routes/etiquetas-caja.php` (registered as an `api` group in `bootstrap/app.php`) and `app/Http/Controllers/Api/EtiquetaCajaController.php`
- Modify:
  - `app/Providers/AppServiceProvider.php` (gate `gestionar-plantillas-etiqueta-caja` → `AlcanceOperacionalUsuario::puedeGestionarPlantillasEtiquetaCaja()`, true for active Administrador or SupervisorFrio);
  - capability `puede_gestionar_plantillas_etiqueta_caja` in the access/identity payload, next to `puede_ver_plano_camaras_mp`.
- Create: `docs/MODULO_ETIQUETAS_CAJA.md`
- Test: `tests/Feature/Api/EtiquetasCajaApiTest.php`

**Interfaces (HTTP, `auth:sanctum`):**

```
GET  /api/etiquetas-caja/plantillas                         can:imprimir-etiquetas-pt
POST /api/etiquetas-caja/plantillas                         can:gestionar-plantillas-etiqueta-caja  {codigo,nombre,cliente_id?,valores{}}
PUT  /api/etiquetas-caja/plantillas/{plantilla}             can:gestionar-plantillas-etiqueta-caja
GET  /api/etiquetas-caja/folios?folio=                      can:imprimir-etiquetas-pt  (exact match on numero_folio, up to 20)
GET  /api/etiquetas-caja/folios/{folio}/borrador?plantilla_id=  can:imprimir-etiquetas-pt
POST /api/etiquetas-caja/impresiones                        can:imprimir-etiquetas-pt  → 201|200 {data:{id,total_etiquetas,…}, zpl}
GET  /api/etiquetas-caja/impresiones?folio_id=              can:imprimir-etiquetas-pt  (last 50)
GET  /api/etiquetas-caja/impresiones/{impresion}/zpl        can:imprimir-etiquetas-pt  → text/plain, attachment "etiquetas-{folio}.zpl"
```

Validation for `POST /impresiones`:
- operacion_id uuid; folio_id, plantilla_id, perfil_id uuid;
- the profile must be active and use `lenguaje` zpl or bpl-z;
- etiquetas array 1..50; cantidad 1..500; each campos value nullable string max 80; codigo regex `/^[\x20-\x7E]{1,40}$/`.

- [ ] Step 1: Write the failing tests:
  - `test_flujo_completo_borrador_imprimir_y_descargar_zpl`.
  - `test_permisos_imprimir_y_gestionar_plantillas` (a Tarjador prints but gets 403 creating a plantilla; unauthenticated is 401).
  - `test_busqueda_de_folio_excluye_despachados`.
- [ ] Step 2: Run them. Expected: FAIL.
- [ ] Step 3: Implement the controller, routes, gate and capability, and write the doc.
- [ ] Step 4: Run `php artisan test --filter='EtiquetasCaja|EtiquetasPtApiTest|AccesoOficina|Identidad'` on MySQL and `vendor/bin/pint --test`. Expected: PASS.
- [ ] Step 5: Commit, push and open PR "Etiquetas de caja Zebra/Bixolon: servidor (1/3)".

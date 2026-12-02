# Despacho atrasado — plan de implementación

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Que un Administrador registre un despacho que ya ocurrió en la realidad —creando la carga ya cerrada o cerrando una carga existente— con la hora real de salida y sin pasar los pallets por cámara.

**Architecture:** Un servicio nuevo `ServicioDespachoAtrasado` con dos entradas (`registrar` y `cerrar`) que comparten un núcleo que despacha asignaciones, igual que el cierre normal (`ServicioDespachoFrigorifico::cerrarDespacho`) pero sin exigir que los pallets estén en el andén. Se reutilizan `ServicioUbicacionesDespachadas::liberarEnCierre`, `ServicioRetencionesLoteSag`, `ServicioExistenciasSag`, `ServicioTareasCarga::sincronizar` y `ServicioPresenciaCargaAnden::finalizarPorTermino`. La cancelación de tareas no iniciadas se extrae de `ServicioAdministracionPallets::intervenir` a un método público.

**Tech Stack:** Laravel 13, PHP 8.3, MySQL 8, Blade + JS de Oficina (`office-loads.js`), Playwright.

**Spec:** `docs/superpowers/specs/2026-12-02-despacho-atrasado-design.md`

## Global Constraints

- Permiso: solo rol **Administrador** activo en el módulo `frigorifico.cargas` (Despachador y Supervisor de frío reciben 403).
- Temporada activa; idempotencia por `operacion_id` UUID + hash del payload (mismo UUID y mismo contenido: mismo resultado; contenido distinto: 409).
- Máximo **26** folios por carga.
- Hora real de salida: obligatoria, no futura, no anterior al término de Prefrío del folio ni a su último `enviado_anden_at`/`cargado_at`. **No** se compara con `folios.created_at`.
- Motivo obligatorio: texto de 10 a 1000 caracteres.
- Sin movimientos de cámara ni sesiones ficticias; sin borrado físico salvo `UbicacionActual` (como `liberarEnCierre`).
- Todo el texto de interfaz, código, documentos y commits en español.

## Review Focus

1. **Folio creado en FoliOS después de la salida real** (réplica atrasada): debe aceptarse. Prueba en la Tarea 3.
2. **Pallet que FoliOS aún tiene en una posición de cámara**: la posición queda libre y `camaras.version_plano` sube en 1. Prueba en la Tarea 3.
3. **Folio de una carga abierta usado en un despacho atrasado nuevo**: se rechaza y el mensaje nombra la carga y sugiere «Cerrar atrasado». Prueba en la Tarea 4.
4. **Un rechazo deja todo intacto**: si un solo folio es inválido (p. ej. una maniobra iniciada), no cambia nada (ni carga, ni folios, ni ubicaciones, ni tareas). Prueba en la Tarea 3.
5. **Doble clic o reintento de Oficina** con el mismo `operacion_id`: una sola carga y la misma respuesta. Pruebas en las Tareas 3 y 4.

---

### Task 1: Permiso, columnas de marca y exposición en la API

**Files:**
- Create: `database/migrations/2026_12_02_100000_agregar_cierre_administrativo_cargas.php`
- Modify: `app/Models/Carga.php` (fillable y casts)
- Modify: `app/Services/Autorizacion/AlcanceOperacionalUsuario.php` (método nuevo y clave en la identidad, junto a `puede_cerrar_despacho_frigorifico`, ~línea 1613)
- Modify: `app/Http/Resources/CargaResource.php:146-158` (bloque `cierre`)
- Modify: `app/Enums/TipoEventoCarga.php`
- Test: `tests/Feature/Api/DespachoAtrasadoPermisoTest.php`

**Interfaces:**
- Produces: `AlcanceOperacionalUsuario::puedeRegularizarDespachoFrigorifico(User $usuario): bool`; columnas `cargas.cierre_administrativo` (bool, default false, not null) y `cargas.motivo_cierre_administrativo` (text, nullable); identidad `puede_regularizar_despacho_frigorifico`; en `CargaResource.cierre`: `administrativo` (bool) y `motivo_administrativo` (?string); `TipoEventoCarga::DespachoAtrasado = 'despacho_atrasado'`.

- [ ] **Step 1: Escribir las pruebas que fallan**

```php
public function test_solo_el_administrador_puede_regularizar_despachos(): void
{
    foreach ([RolUsuario::Administrador->value => true, RolUsuario::Despachador->value => false,
        RolUsuario::SupervisorFrio->value => false, RolUsuario::Consulta->value => false] as $rol => $esperado) {
        $usuario = User::factory()->create(['rol' => $rol, 'activo' => true]);
        $this->assertSame($esperado, app(AlcanceOperacionalUsuario::class)->puedeRegularizarDespachoFrigorifico($usuario), $rol);
    }
}

public function test_la_identidad_de_oficina_publica_el_permiso(): void
{
    $admin = User::factory()->create(['rol' => RolUsuario::Administrador, 'activo' => true]);
    $this->postJson('/api/acceso-oficina', ['email' => $admin->email, 'password' => 'password'])
        ->assertOk()->assertJsonPath('usuario.puede_regularizar_despacho_frigorifico', true);
}

public function test_una_carga_cerrada_normal_no_figura_como_administrativa(): void
{
    // Carga cerrada por salida directa (ver DespachoDirectoPrefrioApiTest): cierre.administrativo === false, motivo null.
}
```

- [ ] **Step 2: Correr y verificar que fallan**

Run: `php artisan test tests/Feature/Api/DespachoAtrasadoPermisoTest.php`
Expected: FAIL (método inexistente / clave ausente).

- [ ] **Step 3: Implementar**

`puedeRegularizarDespachoFrigorifico` = `rolActivoEnModulo($usuario, [RolUsuario::Administrador], 'frigorifico.cargas')`. La migración agrega las dos columnas después de `observacion_cierre`, con `down()`.

- [ ] **Step 4: Correr y verificar que pasan**, además de `php artisan test tests/Feature/Api/DespachoDirectoPrefrioApiTest.php`.

- [ ] **Step 5: Commit** — `git commit -m "Despacho atrasado: permiso de administrador y marca de cierre administrativo"`

---

### Task 2: Extraer «liberar tareas no iniciadas» de Administración de pallets

**Files:**
- Modify: `app/Services/Planificador/ServicioAdministracionPallets.php` (`intervenir`, ~líneas 86-215)
- Test: `tests/Feature/Planificador/LiberarTareasNoIniciadasTest.php`

**Interfaces:**
- Produces: `ServicioAdministracionPallets::liberarTareasNoIniciadas(Folio $folio, User $usuario, string $motivo): int`. Debe llamarse **dentro** de una transacción que ya bloqueó el folio. Bloquea los folios compañeros de maniobra en orden de id y luego las tareas. Lanza `ConflictoOperacion` si hay custodia temporal activa, si alguna tarea suelta tiene `iniciada_at` o está `en_proceso`, o si alguna maniobra ya comenzó (`secuencia_actual > 1` o algún paso iniciado/completado). Si no, cancela las tareas igual que hoy la rama `liberar_tareas`: maniobra → `cancelarReversible` + discrepancias resueltas; tarea suelta → `Cancelada`, `liberarPasoObsoleto` y `cerrarDeTarea`. Devuelve la cantidad de tareas canceladas (0 si no había).
- `intervenir(..., ['accion' => 'liberar_tareas'])` pasa a usar este método y conserva su contrato (revisión, mensajes y el error «no posee tareas activas» cuando devuelve 0).

- [ ] **Step 1: Escribir las pruebas que fallan**: `test_cancela_tarea_suelta_pendiente_y_devuelve_uno`, `test_rechaza_tarea_iniciada_sin_cambiar_nada`, `test_rechaza_custodia_temporal_activa`, `test_sin_tareas_devuelve_cero`.
- [ ] **Step 2: Correr y verificar que fallan.** Run: `php artisan test tests/Feature/Planificador/LiberarTareasNoIniciadasTest.php`
- [ ] **Step 3: Extraer el método** sin cambiar el comportamiento de `intervenir`.
- [ ] **Step 4: Correr las pruebas nuevas y las existentes:** `php artisan test --filter=AdministracionPallets` → PASS.
- [ ] **Step 5: Commit** — `git commit -m "Planificador: liberar tareas no iniciadas como método reutilizable"`

---

### Task 3: Cerrar atrasado una carga existente

**Files:**
- Create: `app/Services/Cargas/ServicioDespachoAtrasado.php`
- Create: `app/Http/Requests/CerrarCargaAtrasadaRequest.php`
- Modify: `app/Http/Controllers/Api/CargaController.php` (acción `cerrarAtrasado`)
- Modify: `routes/api.php` (grupo `can:gestionar-cargas`: `POST /cargas/{carga}/cerrar-atrasado`)
- Test: `tests/Feature/Api/CerrarCargaAtrasadaApiTest.php` (usa `PreparaDespachoFrigorifico`)

**Interfaces:**
- Consumes: Tareas 1 y 2.
- Produces: `ServicioDespachoAtrasado::cerrar(Carga $carga, array $datos, User $usuario): Carga` y el núcleo privado `despachar(Carga $carga, Collection $asignaciones, array $datos, User $usuario, CarbonImmutable $salidaAt): void`, que la Tarea 4 reutiliza.
- `$datos`: `operacion_id`, `ocurrido_at`, `anden_id`, `patente`, `conductor`, `motivo`, y opcionales `observacion`, `datos_embarque`, `destinos_cierre` (mismas reglas que `CerrarDespachoFrigorificoRequest`; compartirlas sin duplicarlas).
- Transición: dominio `Despacho`, tipo `carga.cerrar_atrasado`, sujeto la carga, `ocurridoAt` = salida.
- Rechazos por folio con `FoliosCargaInvalidos` y estos `codigo`: `retenido`, `estado_no_disponible`, `en_tunel_prefrio` (proceso de Prefrío `cargado` o `en_proceso`), `tarea_iniciada`, `incidencia_abierta`, `salida_antes_prefrio`, `salida_antes_anden`. Una retención SAG lanza lo mismo que hoy `asegurarSalida`.
- Estados de carga admitidos: todos menos `EstadoCarga::terminales()`; la carga necesita al menos una asignación con reserva activa.
- Efectos, en una transacción: `bloquearTemporada` de la temporada → carga → asignaciones (orden folio_id) → folios (orden id). Luego, por folio: `liberarTareasNoIniciadas` para tareas que **no** son de esta carga. Después, por asignación: los pallets sin andén quedan con `anden_id` = andén indicado y `enviado_anden_at` = salida; estado `despachado`, `finalizado_at` = salida y motivo «Despacho atrasado registrado por administración». Folio `despachado` e inactivo; reserva eliminada; `confirmarRetiroSiParcial` del Prefrío aprobado; evento `folio_despachado` con `salida_fisica_at`, `estado_previo` y, si tenía ubicación, `camara` y `posicion`. Después `liberarEnCierre`, `ServicioExistenciasSag::sincronizar(ids, 'despacho', codigo)` y carga `cerrada` con `cierre_administrativo = true`, `motivo_cierre_administrativo`, patente, conductor, `datos_embarque_cierre`, `cerrada_at` = salida, `cierre_registrado_at` = ahora, `cerrada_por_user_id` y versión + 1. Por último, evento `cierre_despacho` (`administrativo: true`, motivo, `salida_fisica_at`, `registrada_at`), evento `despacho_atrasado` (`caso: 'carga_existente'`, `cantidad_folios`), `ServicioTareasCarga::sincronizar` y `finalizarPorTermino($carga, $usuario, $operacionId, 'Despacho atrasado registrado por administración.')`.

- [ ] **Step 1: Escribir las pruebas que fallan**

```php
public function test_cierra_atrasado_con_pallets_en_camara_en_anden_y_sin_ubicar(): void
{
    $ctx = $this->crearContextoFrio(3, 'ATR');
    $carga = $this->crearCargaPublicada($ctx['despachador'], $ctx['anden'], $ctx['folios']);
    $this->enviarAlAnden($ctx, $carga, $ctx['folios'][0]);          // uno en andén; dos siguen en cámara
    $version = Camara::find($ctx['camara']->id)->version_plano;
    $this->travel(10)->minutes();                                   // la salida real ocurre después del envío al andén
    $salida = now()->toImmutable()->subMinutes(2)->startOfMinute();

    $this->actingAs($ctx['administrador'], 'sanctum')->postJson("/api/cargas/{$carga->id}/cerrar-atrasado", [
        'operacion_id' => (string) Str::uuid(), 'ocurrido_at' => $salida->toAtomString(), 'anden_id' => $ctx['anden']->id,
        'patente' => 'ab-cd-12', 'conductor' => 'Juan Soto', 'motivo' => 'Camión salió antes de digitar la carga.',
    ])->assertOk()
        ->assertJsonPath('data.estado', 'cerrada')
        ->assertJsonPath('data.cierre.administrativo', true)
        ->assertJsonPath('data.cierre.motivo_administrativo', 'Camión salió antes de digitar la carga.')
        ->assertJsonPath('data.cierre.cerrada_at', $salida->toAtomString());

    foreach ($ctx['folios'] as $folio) {
        $this->assertDatabaseHas('folios', ['id' => $folio->id, 'estado_operacional' => 'despachado', 'activo' => false]);
        $this->assertDatabaseMissing('ubicaciones_actuales', ['folio_id' => $folio->id]);
        $this->assertDatabaseHas('carga_folios', ['carga_id' => $carga->id, 'folio_id' => $folio->id, 'estado' => 'despachado']);
    }
    $this->assertSame($version + 1, Camara::find($ctx['camara']->id)->version_plano);
    $this->assertDatabaseHas('eventos_carga', ['carga_id' => $carga->id, 'tipo' => 'despacho_atrasado']);
    $this->assertSame(0, TareaCarga::where('carga_id', $carga->id)->whereIn('estado', ['pendiente', 'asumida'])->count());
}
```

Pruebas adicionales en el mismo archivo (asserts clave en el nombre):
- `test_despachador_y_supervisor_reciben_403`
- `test_mismo_uuid_devuelve_el_mismo_cierre_y_contenido_distinto_da_409`
- `test_acepta_folio_creado_en_folios_despues_de_la_salida_real`: el `created_at` del folio queda posterior a `ocurrido_at` y la respuesta es 200 (Review Focus 1).
- `test_rechaza_pallet_en_tunel_de_prefrio_con_codigo_en_tunel_prefrio`
- `test_rechaza_salida_anterior_al_envio_al_anden_registrado`
- `test_rechaza_salida_futura_y_motivo_corto_con_422`
- `test_un_folio_con_tarea_iniciada_rechaza_todo_sin_cambios`: carga, folios, ubicaciones y versión de plano quedan iguales (Review Focus 4).
- `test_cancela_tarea_de_planificador_no_iniciada_de_otro_flujo`
- `test_rechaza_carga_cerrada_cancelada_o_retornada`
- `test_finaliza_el_camion_presente_en_anden`

- [ ] **Step 2: Correr y verificar que fallan.** Run: `php artisan test tests/Feature/Api/CerrarCargaAtrasadaApiTest.php`
- [ ] **Step 3: Implementar** el servicio, el request (con `authorize` = `can('gestionar-cargas')` y `puedeRegularizarDespachoFrigorifico`), la acción del controlador (responde `CargaResource` con `cargarDetalle`) y la ruta.
- [ ] **Step 4: Correr en MySQL** las pruebas nuevas y `--filter='Despacho|Carga'`. Expected: PASS.
- [ ] **Step 5: Commit** — `git commit -m "Despacho atrasado: cerrar una carga existente sin pasar por cámara"`

---

### Task 4: Despacho atrasado nuevo desde una lista de folios

**Files:**
- Modify: `app/Services/Cargas/ServicioDespachoAtrasado.php` (método `registrar`)
- Create: `app/Http/Requests/RegistrarDespachoAtrasadoRequest.php`
- Modify: `app/Http/Controllers/Api/CargaController.php` (acción `registrarDespachoAtrasado`, 201)
- Modify: `routes/api.php` (`POST /cargas/despacho-atrasado`, junto a `despacho-directo-prefrio`)
- Test: `tests/Feature/Api/DespachoAtrasadoApiTest.php`

**Interfaces:**
- Consumes: el núcleo `despachar` de la Tarea 3.
- Produces: `ServicioDespachoAtrasado::registrar(array $datos, User $usuario): Carga`. `$datos` es como en la Tarea 3, más `folios` (1–26, distintos), `numero_orden_externa` (opcional, única) y `prioridad` (opcional).
- Crea la carga con el código siguiente (`siguienteCodigoBloqueado` de `ServicioCarga`; exponerlo o moverlo a un colaborador compartido sin duplicar la secuencia), `modalidad_salida = desde_camara`, publicada y cerrada en la hora de salida, `operacion_cierre_id` = `operacion_id`. Luego crea las asignaciones con su reserva y delega en `despachar`. Transición `carga.despacho_atrasado`; evento `despacho_atrasado` con `caso: 'nuevo'`.
- Un folio reservado por otra carga se rechaza con el código `asignado_otra_carga` y este mensaje: «El folio X ya está en la carga CAR-…; usa «Cerrar atrasado» en esa carga.» (si la carga no es terminal).

- [ ] **Step 1: Escribir las pruebas que fallan**: `test_crea_carga_cerrada_regularizada_con_pallets_ubicados_y_sin_ubicar`, `test_folio_de_carga_abierta_sugiere_cerrar_atrasado` (Review Focus 3), `test_mismo_uuid_no_duplica_la_carga` (Review Focus 5), `test_numero_orden_repetido_se_rechaza`, `test_mas_de_26_folios_422`, `test_despachador_403`.
- [ ] **Step 2: Correr y verificar que fallan.**
- [ ] **Step 3: Implementar.**
- [ ] **Step 4: Correr en MySQL las pruebas nuevas, las de la Tarea 3 y `DespachoDirectoPrefrioApiTest`.** Expected: PASS.
- [ ] **Step 5: Commit** — `git commit -m "Despacho atrasado: registrar una carga ya despachada desde la lista de folios"`

---

### Task 5: Concurrencia con la tablet

**Files:**
- Test: `tests/Feature/Api/DespachoAtrasadoConcurrenciaMysqlTest.php` (usa `EjecutaSolicitudesConcurrentes` y `PreparaDespachoFrigorifico::reintentarConcurrenciaTemporal`)

- [ ] **Step 1: Escribir la prueba** `test_cierre_atrasado_y_envio_al_anden_simultaneos_quedan_consistentes`. Dos solicitudes simultáneas sobre la misma carga con un pallet en cámara: el envío al andén de la tablet y el cierre atrasado. Resultado final: carga `cerrada`, pallet `despachado`, sin `UbicacionActual` y sin movimiento duplicado. La solicitud perdedora recibe 409/422 o se reintenta con 503.
- [ ] **Step 2: Correr en MySQL.** Si falla por orden de bloqueo, igualar el orden al del cierre normal (temporada → carga → asignaciones → folios → cámaras).
- [ ] **Step 3: Commit** — `git commit -m "Despacho atrasado: prueba de concurrencia con el envío al andén"`

---

### Task 6: Oficina — botón, acción y sello «Regularizada»

**Files:**
- Modify: `resources/views/office/loads.blade.php` (botón `lateDispatchButton` junto a `directDispatchButton`; diálogo `lateDispatchDialog`; acción `lateCloseButton` en el detalle)
- Modify: `resources/js/office-loads.js`
- Modify: CSS de Cargas para el sello (archivo que ya estiliza `distribution-chip`/estado de carga)
- Test: `tests/Browser/OfficeLoadsLateDispatchTest.mjs` (exportar la vista con `EstructuraOficinaTest`, como `OfficeSidebarAreasTest.mjs`)

**Interfaces:**
- Consumes: `identity.puede_regularizar_despacho_frigorifico`, `POST /api/cargas/despacho-atrasado`, `POST /api/cargas/{id}/cerrar-atrasado`, `carga.cierre.administrativo` y `carga.cierre.motivo_administrativo`.
- Textos fijos:
  - botón: «Despacho atrasado»;
  - título del diálogo nuevo: «Registrar despacho atrasado»;
  - acción en el detalle: «Cerrar atrasado»;
  - título del diálogo de cierre: «Cerrar carga atrasada»;
  - sello: «Regularizada»;
  - ayuda bajo el motivo: «Queda registrado como regularización administrativa, con tu usuario y la hora en que lo registras.»
- El diálogo pide folios (uno por línea o separados por coma), fecha y hora real, andén (propuesto: el del camión presente o el previsto), patente, conductor, N° de orden (solo en el nuevo), motivo y observación. Los errores `FoliosCargaInvalidos` se muestran por folio, como en la salida directa. Al terminar, se recarga la lista y se abre la carga.

- [ ] **Step 1: Escribir la prueba de navegador**: con el permiso se ven el botón y la acción, y sin el permiso no se ven. El envío del diálogo llama al endpoint con `operacion_id`, `motivo` y `ocurrido_at`, y un error por folio se muestra junto al folio. Una carga con `cierre.administrativo: true` muestra «Regularizada» en la lista y el motivo en el detalle.
- [ ] **Step 2: Correr y verificar que falla.** Run: `npm run build && ESTIBA_EXPORTAR_UI_TESTS=1 php artisan test --filter=EstructuraOficinaTest && node --test tests/Browser/OfficeLoadsLateDispatchTest.mjs`
- [ ] **Step 3: Implementar.**
- [ ] **Step 4: Correr `npm run test:browser` y `npm run test:js` completos.** Expected: PASS.
- [ ] **Step 5: Commit** — `git commit -m "Oficina › Cargas: despacho atrasado y cierre atrasado para administración"`

---

### Task 7: Documentación y verificación final

**Files:**
- Create: `docs/DESPACHO_ATRASADO.md` (qué es, quién lo usa, qué acepta y rechaza con sus códigos, efectos y cómo se distingue)
- Modify: `docs/DESPACHO_PT_EXCEPCIONES.md` (una línea con el enlace)

- [ ] **Step 1: Escribir la documentación.**
- [ ] **Step 2: Verificación:** `vendor/bin/pint --test`; en MySQL, las pruebas de las Tareas 1 a 5 y `--filter='Carga|Despacho|AdministracionPallets|Prefrio'`; `npm run test:js`; `npm run test:browser`; `npm run build`. Todo en verde.
- [ ] **Step 3: Commit y PR a `main`** — `git commit -m "Despacho atrasado: documentación"`

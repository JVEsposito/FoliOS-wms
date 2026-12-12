# Liberar todas las maniobras — diseño corto

## Intención

En planta se acumulan maniobras de salida de túnel y de REPA para pallets que el camarero ya dejó en su lugar sin registrarlo. FoliOS sigue creyendo que están en el túnel o en REPA. La depuración automática (`ServicioDepuracionIngresosCamara`) solo las suelta cuando FoliOS sabe que el pallet está ubicado, así que el problema persiste. El administrador necesita un botón para liberar de una vez todas las maniobras abiertas.

## Decisiones del usuario

- Botón para el administrador en Operación ahora, con un resumen previo y un motivo (approach A).
- Se liberan **todos** los tipos: salida de túnel, REPA, cargas, reordenamiento, SAG y los demás.
- **Se respetan** las maniobras que un camarero ya tomó o tiene en curso, incluidas las que tienen un pallet bajo custodia temporal.

## Approaches

| Approach | Trade-off | Decisión |
| --- | --- | --- |
| A. Botón en Operación ahora con resumen previo, liberando pallet por pallet con la rutina existente | Lo usa el administrador desde Oficina y cada pallet se libera en su propia transacción corta. | **Elegido** |
| B. Solo un comando `php artisan` | Exige entrar al servidor. | Descartado |
| C. Liberar con filtros por cámara o tipo | Más pantalla y más decisiones. Se puede sumar después sobre A. | Después |

## Comportamiento

- **Permiso:** `administrar-camaras` (Administrador), el mismo de la intervención de pallets.
- **Resumen:** `GET /api/intervenciones-planificador/liberacion-masiva` sobre la temporada activa. Devuelve:
  - cuántas maniobras se liberarían, agrupadas por tipo de plan, junto con las tareas sueltas sin maniobra;
  - cuántas se respetan y por qué (`en_curso`: tomada o iniciada; `custodia`: pallet en custodia temporal).
- **Liberar:** `POST` a la misma ruta con `{operacion_id, motivo}`. El motivo tiene de 10 a 500 caracteres.
  - Queda registrado en `liberaciones_masivas_maniobras` con el usuario, el motivo y el resultado.
  - Recorre los pallets con tareas liberables y llama a `ServicioAdministracionPallets::liberarTareasNoIniciadas` en una transacción por pallet. Esa rutina ya cancela la maniobra, libera reservas y sesiones y resuelve las discrepancias abiertas.
  - Una maniobra que cambia entre el resumen y la liberación (por ejemplo, un camarero la toma, o la rutina responde «ya comenzó») se cuenta como respetada, sin deshacer las demás.
- **Idempotencia:** el mismo `operacion_id` con el mismo motivo devuelve el registro. Si quedó a medias, continúa con lo que falta. El mismo `operacion_id` con otro motivo da 409.
- **Después:** el planificador no recrea las salidas de túnel ni las de REPA, porque se generan una sola vez. Esos pallets aparecen como «sin ubicación ni objetivo» hasta que se ubiquen. Las cargas programadas pueden recibir maniobras nuevas en el próximo ciclo, calculadas desde la situación real.

## Decisiones del implementador

- Textos y diseño del diálogo.
- El módulo JS va separado de `office-operation-now.js`.

# Slytherin en Oficina

Tema opcional de color verde oscuro, con detalles plateados y una serpiente de
caricatura. Se muestra una sola ilustración en la cabecera, o en el menú lateral
cuando el módulo no tiene cabecera ilustrada. En pantallas pequeñas se reserva
espacio debajo del título y los botones. La decoración se oculta al imprimir.

## Habilitar para cuentas concretas

Desde la raíz de FoliOS, cambia los correos de ejemplo por las cuentas internas
activas que deben ver Slytherin en el selector de Oficina.

```bash
php artisan oficina:tema-slytherin --agregar primera@empresa.cl segunda@empresa.cl
```

El comando también acepta IDs. Valida todas las cuentas antes de guardar. Si se
repite un ID o un correo, la cuenta sigue figurando una sola vez. Al recargar
Oficina cada persona puede elegir Slytherin. Su tema actual se conserva hasta
que decida cambiarlo. El despliegue por sí solo no habilita a nadie.

- Con `--agregar` se conservan las cuentas anteriores de ese tema.
- Sin opciones, los correos o IDs indicados **reemplazan la lista completa** de ese tema.
- Con `php artisan oficina:tema-slytherin --retirar` se retira Slytherin de todas las cuentas.
- Para agregar una persona a Stitch, usa `php artisan oficina:tema-stitch --agregar cuenta@empresa.cl`.

## Acceso y recursos

El catálogo privado guarda la lista en `personal-slytherin.usuario_ids`. Se
mantienen el bloqueo de escritura y los respaldos en
`storage/app/private/temas-oficina/respaldos/`. Las asignaciones de Stitch y
las de Slytherin son independientes. Ambos temas permanecen fuera de los
perfiles compartidos.

La ruta autenticada de Oficina inserta el WebP local en la hoja privada. No hay
peticiones a proveedores de imágenes, migraciones ni actualización móvil.

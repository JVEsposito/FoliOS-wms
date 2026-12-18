# Harry Potter en Oficina

La cabecera muestra una Snitch dorada, las iniciales HP, una escoba y el castillo
sobre un cielo azul de noche. En pantallas pequeñas la escena se sitúa debajo
de los controles. Si el módulo carece de cabecera, aparece al pie del menú.
La decoración se oculta al imprimir.

## Despliegue y cuentas existentes

Actualiza el código y recompila Oficina con `npm run build`. Al recargar la página,
quienes usaban Slytherin verán Harry Potter en su lugar. Quienes tenían otro tema
seleccionado conservan su elección. El cambio no requiere migraciones ni OTA móvil.

La lectura del catálogo privado conserva los IDs autorizados en `personal-slytherin`
sin modificar el archivo. Si ya existe `personal-harry-potter`, solo se usa esa
entrada. La próxima edición de Harry Potter retira la clave antigua y respalda el
catálogo previo en `storage/app/private/temas-oficina/respaldos/`.

## Habilitar para cuentas concretas

Desde la raíz de FoliOS, cambia los correos de ejemplo por los de las cuentas
internas activas que deben ver Harry Potter en el selector de Oficina.

```bash
php artisan oficina:tema-harry-potter --agregar primera@empresa.cl segunda@empresa.cl
```

El comando acepta también IDs. Valida la lista completa antes de guardar y elimina
duplicados. Las asignaciones de Stitch y Harry Potter son independientes. Ninguno
de los dos temas se concede mediante perfiles compartidos.

- Con `--agregar` se conservan las asignaciones previas.
- Sin opciones, los correos o IDs indicados **reemplazan la lista completa** del tema.
- Con `php artisan oficina:tema-harry-potter --retirar` se retira el tema de todas las cuentas.

La ruta autenticada de Oficina incluye la ilustración WebP en la hoja privada.

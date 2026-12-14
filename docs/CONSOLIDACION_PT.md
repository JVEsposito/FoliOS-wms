# Consolidación de Frigorífico con planta

En **Frigorífico → Existencias** abre **Consolidación de frigorífico con planta**. Solo pueden consultar el cruce, confirmar y revisar el historial los administradores activos con acceso a Cargas y Validación. El permiso se comprueba en el servidor en cada solicitud.

## Antes de aplicar

1. Pulsa **Leer planta ahora**. También puedes usar la última lectura completa si sigue vigente. Confirma la hora en Chile, el cliente, el código de origen PT y la temporada de planta. El código externo puede ser diferente del de FoliOS.
2. Pulsa **Comparar existencia**. Las cantidades corresponden al filtro visible y la diferencia es **FoliOS menos planta**. Si el mismo folio tiene 120 cajas en FoliOS y 90 en planta, la diferencia es +30. Las filas locales sin antecedente verificable se consultan y descargan aparte.
3. Selecciona únicamente los folios comprobados. Si conoces la carga o el origen y destino de las cajas, registra el **Despacho atrasado** o el **Repaletizaje** correspondiente. La consolidación no crea esos documentos. No vuelvas a descontar las mismas cajas.
4. Pulsa **Revisar selección**. Revisa también los folios que hayan quedado fuera del filtro visible. Confirma la verificación física, indica el motivo y el respaldo, y aplica hasta 50 folios por vez. Si uno cambió o está bloqueado, se rechaza el grupo completo.
5. Verifica **Historial** y vuelve a consultar el saldo. Un ajuste modifica la existencia operativa de FoliOS. La comunicación con planta es de solo lectura.

| Situación | Acción y efecto |
|---|---|
| Mismo folio, cajas, tipo o distribución distintos | Ajustar cantidades por CSG, lote y proceso únicamente si las líneas se corresponden sin ambigüedad. Se mantiene el detalle de origen y el registro original de Validación. |
| Aparece solo en FoliOS | Retirar administrativamente después de verificar la salida física. Exige evidencia anterior de planta en el mismo alcance, identidad y saldo compatibles. Conserva el folio inactivo con historial y libera su ubicación. |
| Nuevo en planta | Priorizar en **Frigorífico → Pendientes por validar**. Solo la validación física crea existencia operativa. No se asignan ubicación ni aprobación térmica. |
| Folio histórico, de otro cliente o con datos dudosos | Revisar la causa. El cruce no reactiva registros ni traslada cajas entre clientes. |
| Reservado, retenido, con tarea activa, inspección, túnel, reingreso o compromiso nacional | Resolver el proceso correspondiente y generar otro corte. |

## Alcance y puesta en marcha

Ejecuta las migraciones habituales y actualiza el proceso de lectura de integraciones. Solicita una lectura completa después de desplegar. La consulta usa la fuente de stock PT de Frigorífico y el código de bodega configurado en su filtro o en WMS_STOCK_ORIGEN_BODEGA. Para identificar cada grupo necesita cod_empresa, cod_temporada y cod_bodega. Si la vista solo contiene parte de los atributos, el detalle puede requerir revisión.

Una consulta por pallet no sirve de corte completo. El sistema comprueba la configuración y la cantidad de pallets de la copia, y descarta lecturas vencidas, fallidas, mezcladas o en curso. Una lectura técnicamente correcta no demuestra que la vista de planta incluya toda la operación. Los filtros que pueden recortar las líneas, o la ausencia total de stock del cliente en una lectura, dejan los ajustes en revisión. Una vez desplegada la integración, los registros viejos sin evidencia de alcance suficiente se mantienen aparte.

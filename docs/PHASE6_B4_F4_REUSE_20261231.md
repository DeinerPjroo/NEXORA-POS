# 6-B4 — Reutilizacion del artefacto: bloqueo nativo y alternativa

31/12/2026. Base11a39c3, rama `wip/offline-license-b4-0481`. Se mantiene0.48.0-alpha.5, B4 abierto,7/26(26,92%). **No copia nueva, SQL, fixtures, cuentas SQL, preparacion ni integral10.**

## Presupuesto y continuidad

Se verifico el contador anterior cerrado:2.788.433.920+390.668.288=**3.179.102.208**. Nuevo encabezado inmutable y diario del contador existente: piso3.179.102.208, cuotaTOTAL367.001.600(350MiB), global3.758.096.384(3,5GiB). No se sumaron cuotas previas ni se descontaron reservas historicas. Se reutilizo el contador Node/PHP validado; no se creo otro mecanismo.

Admision inicial:48MiB validacion nativa,280MiB preparacion/integral,4MiB comprobaciones y4MiB publicacion:352.321.536bytes comprometidos, dentro de cuota. La cota280MiB incluia los250MiB anteriormente previstos y margen para activacion/configuracion sin copiar82MiB de codigo. La preparacion estaba condicionada a aprobar la fase nativa.

## Ejecuciones y error exacto

1. Contexto **90251b09-c5a5-4a0b-9c52-82988599539c**: el vigilante rechazo `SUPERVISOR_AC_REQUIRED` antes de verificar archivos. La lectura de Windows confirmo `Offline`; posteriormente el usuario conecto la corriente y la lectura devolvio `Online`. Se retuvo la reserva48MiB. El preflight electrico debio preceder a esa reserva: se corrigio para ejecutarse antes de cualquier nueva admision.
2. Antes de continuar se certifico que no habian comenzado ni preparacion ni comprobaciones reservadas. Se cerraron sus reservas nuevas no usadas con prueba SHA del recibo; **no se liberaron los48MiB fallidos**. Se admitio otra validacion48MiB en un contexto nuevo; no se reabrio el anterior.
3. Contexto **9d662794-0575-430a-856c-94c05e1a4947**: AC y vigilante disponibles; despues de proteger el codigo con `icacls`, la primera lectura fallo `EPERM`, archivo `backend/app/Console/Commands/BackupCreate.php`. Duracion48.571ms. La nueva validacion completa **no aprobo**; se conservaron otros48MiB y no se intento otra ejecucion.

Inspeccion de solo lectura: el archivo existia con1.539bytes, pero tenia DACL protegida **sin reglas**, SDDL de permisos `D:PAI`. La lectura individual tambien fue rechazada. No fue otro `INVENTORY_DEADLINE` ni se atribuye a antivirus, MariaDB o un proceso desconocido. La orden ACL del arnes elimino permisos heredados sin dejar una concesion efectiva de lectura en archivos. Una salida0 de `icacls` no habia comprobado esa propiedad.

### Reparacion limitada del efecto introducido

Con reserva1MiB, se probo en un archivo nuevo: **concesion RX explicita e inhabilitacion de herencia en invocaciones separadas**. Se verifico lectura y rechazo de `r+`. La concesion RX sin flags de herencia se aplico solo al arbol de codigo del artefacto autorizado, que ya tenia herencia protegida. No se concedio escritura ni se cambiaron las configuraciones de Windows.

Tres muestras (`BackupCreate.php`, `bootstrap/app.php`, `site/index.html`) vuelven a ser legibles y coinciden con el manifiesto recuperado. Se rechazo abrirlas para escritura y crear una ruta nueva en el codigo. **Esto es reparacion y comprobacion de muestras, no una segunda validacion completa ni una verificacion nueva de los10.139hashes.** No se copio ni modifico el contenido de archivos del artefacto.

Los dos vigilantes finalizaron; los recibos autenticados confirman liberacion de PowerRequest y procesos terminados. La comprobacion electrica previa no sustituye al vigilante durante una futura ejecucion.

## Implementacion conservada y alcance real

- Resolucion de la referencia exacta al artefacto y al manifiesto SHA256 `61d47757075debe356ee1dd6f6b53c977bc572fd979aa493c39c06f73e71517e`.
- Verificacion de todos los hashes con concurrencia4, cesion a inventarios pendientes y enumeracion sin recorrido de metadatos redundante.
- Helpers minimos Node/PHP para separar codigo de almacenamiento/caches/environment nuevos. Evitan junctions y no cambian `contained()` ni las guardas que prohiben enlaces.
- El cargador PHP conserva rutas de codigo/recursos en el artefacto; storage y caches se dirigirian al estado independiente, incluyendo prefijo de unidad Windows para Laravel.
- Adaptacion del monitor existente a diarios autenticados de fases prepare/integral, sin cambiar el protocolo, frecuencia, vencimiento o cota de los archivos.

**Los helpers no llegaron a activarse.** No aprobaron APP_KEY, identidad de activacion, rutas PHP, servicio estatico, TLS nuevo, arranque Laravel, DML, supervision de runtime o transicion a integral. Solo se comprobaron sintaxis y el preflight/ACL descritos. La integracion de esos helpers con los puntos de entrada del runtime tambien queda pendiente. No se anuncia como funcional lo que no se ejecuto.

El artefacto sigue en su ubicacion original y conserva su referencia; no se reutilizo ninguna identidad, certificado, APP_KEY, cuenta, lease o autorizacion anterior. No se inicio XAMPP; el fallo es del laboratorio y no depende de que su panel este apagado. Se usaron Node, PowerShell y PHP CLI para sintaxis, sin consultas SQL.

## Contabilidad final

| Concepto | Bytes |
| --- | ---: |
| Piso acumulado conservado |3.179.102.208 |
| Dos reservas nativas fallidas, retenidas |100.663.296 |
| Reparacion ACL, retenida |1.048.576 |
| Publicacion, retenida |4.194.304 |
| Cargo de esta tarea |**105.906.176** |
| Acumulado conservador |**3.285.008.384** |
| Saldo de cuota350MiB |**261.095.424** |
| Saldo global3,5GiB |**473.088.000** |

Las reservas nuevas `integration`/`checks` se cerraron con coste0 solo despues de certificar que no se habian utilizado. No es un descuento de consumos fallidos o historicos. Todo consta en el diario encadenado; no se reinicio el contador. Cargos conservadores no equivalen a bytes fisicos eliminables.

Espacio fisico libre observado antes de publicar: **39.661.830.144 bytes (36,94 GiB)**. Supera los minimos inicial de9GiB y obligatorio de8GiB; el bloqueo restante es de aceptacion nativa y cuota de la tarea, no de capacidad fisica disponible. Esta medicion no atribuye a Nexora las variaciones globales del volumen.

Evidencia privada: `.runtime/b4-task-f4-69ec7948-88c6-4a07-b060-77f3485f305a/`, incluyendo `unused-reservations-proof.json`, `acl-repair/` y `final-accounting.json`; ambos contextos nativos permanecen conservados. Marcador de bloqueo `.runtime/b4-final-20261226/f4-infrastructure-blocked.json` impide otra ejecucion automatica. No limpiezas ni intervencion en3323, Louis Pizza, XAMPP, original3318, respaldos,31esquemas historicos u operaciones del intento8. No hay cuentas nuevas que revocar.

## Alternativa mas sencilla antes de otro ciclo

1. Preflight **sin reserva nativa**: AC Online, manifiesto sellado correcto y lectura/no escritura en codigo. Fallar aqui sin abrir un contexto costoso si falta alguna condicion. La proteccion ACL ya esta aplicada: no repetir su modificacion masiva.
2. Un unico contexto nuevo, solo lectura y sin SQL, usando el mismo monitor y los helpers existentes: hashes con prioridad para inventarios; prueba separada del cargador PHP y sus seis rutas escribibles; servicio estatico y cierre. No nueva copia, nuevo contador, nueva distribucion ni relajacion5s/10s/100ms.
3. Solo tras su aceptacion y un presupuesto revalidado: integrar los puntos de entrada del runtime con codigo/estado separados y preparar como maximo dos fixtures nuevos3322; Local antes de Cloud. No reutilizar esquemas o autorizaciones cerradas.

Esta alternativa se **presenta, no se ejecuta**, como exige el apartado10 tras otro fallo de infraestructura. Cota conservadora inicial:48MiB de validacion +250MiB para preparacion/integral =312.475.648bytes, frente a261.095.424 disponibles en la cuota: deficit51.380.224(49MiB). Son previsiones pendientes de afinar con la separacion funcionando, no permiso para ampliar presupuesto. El maximo global permanece3,5GiB.

No integral10, resultados financieros nuevos, alpha.6, cierreB4, B5, sincronizacion, autoridad productiva ni merge. Se publica WIP con el estado real, preservando y excluyendo el cambio del usuario en B2 (SHA9bbb679adf77a25711aac9e2b9bc913697a6939c46cf4914d075aab6217f7e86).

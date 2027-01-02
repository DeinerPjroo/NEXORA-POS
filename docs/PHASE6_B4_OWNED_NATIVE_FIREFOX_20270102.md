# Firefox nativo: inventario owned aprobado

2 de enero de 2027. Base `d10cce468303c944f530948768d96525f753edec`, rama `wip/offline-license-b4-0481`. **Una ejecución aislada aprobada**, sin SQL, Laravel operativo, preparación B4 ni integral10. Se mantienen `0.48.0-alpha.5`, B4 abierto y 7/26 (26,92 %).

## Alcance y admisión

Windows confirmó AC Online. Espacio físico inicial: **38.957.776.896 bytes**. Se creó una reserva nueva de96 MiB mediante TaskBudget, enlazando la cabecera y el diario autenticado del predecesor cerrado. No se reabrieron cuotas ni se descontaron fallos anteriores. Techo global autorizado: **6.494.322.688 bytes**; histórico conservador inicial: **5.932.285.952 bytes**.

El perfil cerrado `owned-native-20270102-no-sql` fija esos importes, modo CLI sin SQL, propósito nativo y coordinación5. Node/PHP incorporan únicamente esa identidad autorizada. Se reutilizan el runner nativo, el supervisor, el descriptor compacto sin pérdida, el navegador existente y la ruta `withCapacityReservation`; no se añade otro contador o supervisor.

Antes del navegador, la medición real dio **31.924.224 bytes** de high-water. Junto con48 MiB para Firefox y4 MiB posteriores, la admisión fue **86.450.176 <100.663.296 bytes**. El high-water ya conserva la reserva de seguridad de20 MiB y las cotas del descriptor. Se generaron identidad, CA, claves protegidas y perfil nuevos; no se instalaron certificados globales ni se alteraron preferencias para reducir escrituras.

El registro inicial de admisión encontró una ruta documental incorrecta (`PROJECT_STATE.json` reside en `docs`). Se completó el registro sobre la misma reserva existente, antes del marcador nativo y sin otro intento ni cuota.

## Resultados reales

| Comprobación | Resultado |
| --- | ---: |
| Firefox |159.0, perfil nuevo, una ejecución|
| HTTPS con CA explícita |Aprobado, HTTP200|
| CA ajena en Firefox / CA no confiada en Node |Rechazadas|
| Actividad real con escrituras y lectura posterior |13.257,4467 ms /12 ciclos|
| Checkpoints completos |39, de ellos25 con navegador activo|
| Inventarios completos de grupos |49, de ellos30 con navegador activo|
| Edad máxima del checkpoint |2.270 ms|
| Inventario completo más lento |1.295,5318 ms|
| Máximo de recorridos observados |4; límite8 conservado|
| Lecturas conjuntas Node / PHP |17 /6 aprobadas|
| Mayor duración de lectura PHP |117,5032 ms; un intento por lectura|
| Cambios observados en perfil |111 altas /101 modificaciones;62 con navegador activo|
| Pico de asignación redondeada del perfil |36.507.648 bytes|
| High-water conservador de la ejecución |70.180.864 bytes|
| Recibos de hitos HMAC verificados |84 encadenados|
| Generación final antes de liquidar |Checkpoint39 / revisión de diario40, digest y contabilidad verificados|
| Primera excepción / errores secundarios |Ninguno|

Los12 ciclos escribieron y comprobaron datos con localStorage e IndexedDB. No son operaciones financieras ni datos de restaurantes. Se renovaron inventarios durante la actividad y se completó un refresco posterior. La referencia comprimida cubrió721 entradas Git y3.911 de repositorio con verificación íntegra de descompresión; no sustituye las mediciones de archivos mutables.

Se mantienen inventario5.000 ms, ocho recorridos, frescura10.000 ms, monitor100 ms, lectura conjunta cuatro intentos/500 ms y tolerancia temporal de cinco segundos. TaskBudget, HMAC, revisión/digest, identidad, high-water, STOP y fail-closed permanecen activos.

## Evidencia y cierre

Preflight: **18 comprobaciones pequeñas** del perfil exacto, rechazo de valores alterados, correspondencia Node/PHP y hashes de fuentes conservados; sintaxis Node/PHP aprobada. Las14 pruebas sintéticas del inventario y29 del lector conjunto se reutilizaron por integridad y aplicabilidad; no se repitieron las suites ni los10.139 hashes del artefacto sellado.

SHA256 del inventario ejecutado, idéntico a `d10cce4`:
`cded9efdecf896b731eda5aae743d89d3f82895f23736a9d032605469d0fc80e`.

SHA256 de TaskBudget, sin cambios:
`cc96da4bd6ae7d91efd0db52b809108e5f4402f2daa0cab1432cea03789aad97`.

Las fuentes del runner, perfiles Node/PHP, corrección y TLS quedan selladas en el resultado privado. Se verificaron el HMAC y la cadena de los84 hitos y la generación conjunta final. Se conservan resultados, métricas, inventarios, claves, certificados y perfil exclusivamente en almacenamiento privado; no se publican secretos ni registros privados.

Cierre confirmado: navegador y ambos servidores HTTPS cerrados; inventario drenado; reserva de capacidad liberada; PowerRequest liberado; cero procesos del contexto pendientes; cero errores secundarios. No hubo reintentos, cambios ACL, limpiezas ni cambios globales de Windows.

## Liquidación y saldo

| Concepto | Bytes |
| --- | ---: |
| Acumulado histórico inicial |5.932.285.952|
| Cuota autorizada,96 MiB |100.663.296|
| High-water nativo |70.180.864|
| Provisión incluida para publicación y cierre |8.388.608|
| Margen adicional sobre ambos |5.316.608|
| **Cargo conservador liquidado,80 MiB** |**83.886.080**|
| Cuota no utilizada cerrada, no reutilizable |16.777.216|
| **Acumulado conservador** |**6.016.172.032**|
| Techo global aprobado |6.494.322.688|
| **Saldo global tras liquidación,456 MiB** |**478.150.656**|
| Aceptación completa prevista,440 MiB, NO autorizada |461.373.440|
| Margen global si se autorizara y cargara íntegra |16.777.216|

El cargo incluye adaptación, comprobaciones, estado, evidencias, cierre y publicación; no equivale a crecimiento físico exacto. La asignación de archivos propios al verificar el cierre fue34.885.632 bytes redondeados a4 KiB (34.361.301 lógicos). El high-water conserva seguridad, reservas y máximos aunque los archivos finales ocupen menos. El espacio libre observado después del nativo fue38.729.641.984 bytes; su variación global no se atribuye íntegramente a esta tarea ni se descuenta del histórico.

## Pendiente para aceptación B4

Esta prueba confirma Firefox real con la corrección de `d10cce4` en el entorno aislado. No demuestra estabilidad universal bajo cualquier carga ni acepta la composición DDL/Local/Cloud. **El DDL SQL real con la coordinación actualizada, las dos preparaciones y todos los criterios de integral10 continúan pendientes.**

La previsión integral conserva440 MiB. Cabe en el saldo, pero requiere autorización posterior independiente, AC Online, pisos físicos9/8 GiB, continuidad autenticada, sellos vigentes y admisión conjunta nueva. No se crea ni reserva ahora esa cuota ni se reutilizan fixtures cerrados.

Los39 fixtures históricos,3323, Louis Pizza, XAMPP,3318, respaldos, B2 y main permanecen fuera de toda mutación. B2 conserva su SHA256 y su commit del usuario. Cero SQL, nuevas migraciones o fixtures, operaciones financieras, preparación o integral10. Sin alpha.6, cierre B4, B5, sincronización o merge con main.

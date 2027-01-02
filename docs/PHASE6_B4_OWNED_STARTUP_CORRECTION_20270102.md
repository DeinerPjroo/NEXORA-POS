# 6-B4: inventario durante el arranque, corrección dirigida

02/01/2027. Base `ce5beb0b57484015f39346d5986dab93cd2c0da0`, rama `wip/offline-license-b4-0481`. **0.48.0-alpha.5; B4 abierto; 7/26.** Sólo pruebas sintéticas autorizadas; sin aceptación nativa ni integral.

## Diagnóstico conservado

La última aceptación falló con `INVENTORY_INCOMPLETE`, grupo `owned`, en3933,584 ms. El registro contiene diferencias de recorridos2–7; las parejas1/2,3/4 y5/6 cambiaron por asignaciones o apariciones de archivos del perfil Firefox. El high-water135.110.656 estaba por debajo de la cuota440 MiB. No se demuestra agotamiento presupuestario, vencimiento de5 s ni fallo del lector conjunto.

Se revisaron las investigaciones anteriores de reserva/frescura, cadencia y parejas. No se repiten: las parejas habían aprobado una ejecución nativa anterior, pero eso no garantiza todos los arranques. No se propone volver a comparar mtime, ampliar ventanas o excluir cachés/WAL.

Se identificaron tres hechos del código:

1. **Cadencia:** tras la tercera pareja, la fórmula dividía el margen entre `pairsLeft+1`. Cuando sólo faltaba una pareja, conservaba una porción de espera que ya no podía utilizarse después. Era posible agotar ocho recorridos antes del límite, aun quedando tiempo en la ventana existente.
2. **Detalle perdido:** `scan_differences` sólo se añadía después de completar el recorrido. Un error transitorio antes de terminar el octavo no generaba esa entrada. `fullInventory` conservaba `first_error`, pero la telemetría y el registro principal no lo propagaban. Un modelo con ENOENT en el octavo reprodujo exactamente la forma de ese vacío; **no recupera el errno ni el archivo del incidente histórico**, que siguen desconocidos.
3. **Metadata pendiente:** `Promise.all` podía rechazar antes de que terminaran sus lecturas hermanas. El contador sólo se ponía a0 al completar todo el lote por la ruta positiva. Por tanto, `pending_io=32` histórico era el último tamaño anunciado, no prueba de32 operaciones realmente activas. Podía iniciarse otro recorrido sin haber drenado completamente ese lote.

No se afirma que la tercera condición sea la causa histórica concreta ni que hubiera32 llamadas del sistema pendientes. Los cambios de identidad de `prefs.js` están registrados, pero no identifican un proceso responsable ni prueban una alteración maliciosa.

## Corrección implementada

- La última pareja aprovecha el margen restante de los mismos5000 ms, descontando el coste máximo de recorrido observado para los recorridos restantes y un margen mínimo de una porción cooperativa existente de25 ms. Las parejas anteriores conservan su cálculo. No se añade una quinta pareja ni se compara a través de la espera.
- Cada lote utiliza `Promise.allSettled` y cuenta las tareas de metadata que terminan. No comienza otro recorrido hasta drenar el lote. Las tareas son de sólo lectura; las comprobaciones de STOP, continuidad y deadline siguen activas.
- Se conserva el primer error del lote y se prioriza cualquier violación no transitoria observada antes de decidir un reintento. Un ENOENT temprano no puede ocultar una violación posterior de identidad.
- Se registran hasta ocho resultados de recorrido, completos o fallidos, con número, error y tareas pendientes. Un recorrido completo es sólo una observación diagnóstica: **no equivale a un inventario publicado**. La aceptación sigue requiriendo dos recorridos completos con la misma firma.
- La telemetría y `recordFirstStorageFault` conservan `first_error` y el resultado del recorrido fallido. El primer registro no se sobrescribe.

No se ignoran archivos cambiantes ni se emplean inventarios parciales, cachés de medición o timestamps artificiales. Se conservan nombres, tipos, identidad, asignación y máximos observados; `inventoryGrowth` mantiene el coste de las identidades sustituidas. Los cambios de contenido a asignación e identidad constantes mantienen el tratamiento presupuestario anterior; no se ha cambiado esa definición de estabilidad.

HMAC, high-water, admisión conjunta Node/PHP, cuatro intentos/500 ms, inventario5 s/ocho recorridos, frescura10 s, monitor100 ms, tolerancia5 s y límites comerciales/financieros permanecen intactos. No hay otro contador, supervisor o protocolo operativo.

## Validación

Primero se ejecutaron modelos sólo en memoria, sin crear archivos del proyecto. Después el usuario autorizó expresamente **12 MiB exclusivamente para implementación, pruebas sintéticas y WIP**; Firefox, SQL, preparación e integral quedaron excluidos.

`node scripts/test-b4-owned-startup.mjs`: **14 comprobaciones aprobadas**:

| Comprobación | Resultado |
| --- | --- |
| Mismo modelo de arranque, antes/después | Antes: rechazo a3770 ms. Después: inventario completo,8 recorridos,4975 ms dentro de5000. Reloj virtual de prueba, no Windows. |
| Archivos reales con estabilización tardía controlada | Completo en **4968,716 ms**,8 recorridos; no Firefox. |
| Mutación permanente | Rechazada al agotar recorridos. |
| Cambio de identidad con igual asignación | No se ignora ni acepta mientras continúa. |
| Sustitución y posterior estabilidad | Aceptada sólo con pareja completa; crecimiento de nueva identidad conservado. |
| Exceso de capacidad e identidad de diario acotado | Rechazados. |
| Desaparición controlada en el recorrido8 | Resultado fallido8 y ENOENT conservados; pendientes0 después del drenaje. |
| Fallo temprano y metadata hermana lenta | Drenaje anterior al siguiente recorrido; sin solapamiento de lotes. |
| Metadata lenta que supera el deadline reducido de prueba | Rechazada, primer error preservado y bucle de eventos activo. |
| Error transitorio seguido de violación de identidad | La violación terminal no se oculta. |
| STOP y pérdida de comunicación durante espera | Rechazados. |
| Muestra incompleta | Nunca llega al cálculo de crecimiento. |
| Fuentes HMAC y lector conjunto Node/PHP | Componentes de admisión intactos, verificados contra evidencias y fuentes anteriores. |

La primera tanda sintética aprobó nueve casos y detectó un error del arnés STOP: su escritura seguía dentro del mismo bloque de4 KiB y no provocaba la espera pretendida. Se corrigió la asignación de prueba; no se relajó la guarda. También se añadió la comprobación de violación terminal posterior. Se conservan todos los archivos de ambas tandas.

No se repiten las29 pruebas completas del lector ni las suites históricas; el algoritmo `TaskBudget`, los lectores PHP y la sección de admisión Node permanecen intactos y se verifica esa aplicabilidad. No se relanzan los13 casos antiguos de parejas ni Firefox para diagnosticar el fallo.

## Límites de esta validación

La mejora de cadencia aumenta la oportunidad de obtener una pareja estable; **no garantiza que un perfil Firefox real se estabilice antes del límite**. La mutación permanente sigue deteniendo la operación. No se ha probado aún esta corrección con Firefox, TLS, procesos del runtime, SQL o una nueva preparación.

Las llamadas de metadata del sistema operativo no son cancelables desde estas promesas. El drenaje puede terminar después de un deadline si el sistema retrasa una llamada; tal resultado se rechaza, nunca se publica como válido ni renueva la muestra anterior. El monitor independiente y STOP no se suspenden. El contador nuevo expresa tareas de metadata pendientes, no un censo exacto de llamadas del kernel.

## Archivos y presupuesto

Implementación: `b4-safe-point-inventory.mjs`, `b4-supervisor-telemetry.mjs`, `b4-safe-point-supervisor.mjs` y `b4-storage-measurement.mjs`. Pruebas: `test-b4-owned-startup.mjs`. Estado/continuidad actualizados mediante esta referencia breve. Fuentes, resultados y hashes exactos quedan vinculados en la evidencia privada; no se publican claves ni registros privados.

| Concepto | Bytes |
| --- | ---: |
| Histórico conservador anterior |5.923.897.344|
| Cuota autorizada de esta tarea,12 MiB |12.582.912|
| Cargo conservador, incluida publicación,8 MiB |**8.388.608**|
| **Acumulado tras liquidación** |**5.932.285.952**|
| Máximo global inalterado,6 GiB |6.442.450.944|
| **Saldo global** |**510.164.992**|
| Cuota propia cerrada no utilizada, no reutilizable |4.194.304|

La cuota usa el mismo TaskBudget y enlaza por hash el diario y cabecera del predecesor cerrado; no reutiliza los440 MiB fallidos ni descuenta reservas. El cargo conservador incluye fuentes, evidencias de ambas tandas, documentación y publicación; no equivale a crecimiento físico exacto. No hubo limpiezas.

## Previsión posterior, no autorizada

Antes de otra preparación corresponde una prueba nativa **aislada sin SQL**, con identidad/CA/perfil nuevos y los mismos componentes. Previsión conservadora propuesta: **96 MiB =100.663.296 bytes**:48 perfil,20 seguridad,12 estado/evidencias,4 adaptación de perfil,4 publicación y8 margen. Exigir AC Online, pisos9/8 GiB y admisión real previa. No está admitida ni se ejecuta bajo los12 MiB actuales.

La aceptación completa conserva su previsión de **440 MiB =461.373.440 bytes**, tampoco autorizada por este trabajo. El saldo510.164.992 permitiría presupuestariamente esa aceptación por separado, pero **nativo96 + aceptación440 sumarían562.036.736 bytes**, excediendo el saldo en **51.871.744 bytes** si ambos se cargaran íntegramente. No se amplía el límite de6 GiB ni se rebajan cifras para hacerlas encajar; una autorización posterior debe resolver esa restricción y volver a medir la admisión.

Los39 fixtures, sus identidades y evidencias,3323, Louis Pizza, XAMPP,3318, respaldos y B2 permanecen fuera de toda mutación. Sin SQL, Firefox, preparación, integral10, alpha.6, cierre B4, B5, sincronización o merge con main.

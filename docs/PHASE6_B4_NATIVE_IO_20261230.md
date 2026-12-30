# 6-B4: diagnostico nativo de EPERM, sin SQL

30/12/2026. Base y ultimo commit remoto `d24f9a5`, rama `wip/offline-license-b4-0481`. Version0.48.0-alpha.5; B4abierto. Correccion y evidencias locales conservadas; **publicacion detenida por discrepancia presupuestaria**, sin nueva preparacion.

## Hechos y mecanismo

Los artefactos originales acotan la operacion: observacion completa04:37:41.609Z; `storage-latest.json.pending` contiene exactamente ese JSON ymtime04:37:41.614Z; el destino conserva04:37:40.972Z; EPERM04:37:41.615Z. En la fuente original solo queda `renameSync(pending,storage-latest.json)` despues de escribir ese pending. No fallo la medicion completa ni hubo unidadDDL activa. Se conservaron SHA y fuentes originales en el diagnostico.

La ejecucion nativa reprodujo **EPERM/rename** del mismo destino con un descriptor de lectura abierto, tantoPHP8.3.31 comoNode24.10.0/win32. No se inyectaron esos errores ni se cambiaron permisos globales. Los controles alteraron solo la duracion de un handle de archivos ficticios. Esto demuestra un mecanismo compatible; **el proceso que mantuvo abierto el archivo historico no fue identificado**. No se culpa aPHP, antivirus, MariaDB oWindows sin esa atribucion.

Antes: tres escenarios nativos completados; lectura rapida484registros validos y dos reproducciones conhandle80ms. El arnes inicial terminoexit1 porque suponia incorrectamente queNode no bloquearia: esa expectativa quedo refutada, su resultado y fuentes se conservaron y no se repitio el baseline.

## Correccion y validacion

Se extrajo la persistencia real a `b4-storage-journal.mjs`, compartida por `attempt10Budget` y el diagnostico. Solo el reemplazo final de latest puede recuperarse deEPERM si destino es archivo regular, temporal es propio/inalterado, contexto sigue vigente y guardas fisicas aprueban. TemporalUUID exclusivo, creado conwx; hasta8intentos, pausas20ms y ventana de admision150ms. No hay reintentos generales de medicion, manifiestos u otras operaciones. Primera excepcion persistida incluso al recuperarse; falta de evidencia, STOP, error permanente o plazo agotado provocan fallo cerrado. Se exige medicion completa y guardas de contexto/espacio. El algoritmo8recorridos/250ms, las ventanas600/720/900 y el reloj5s no cambian.

**Ocho escenarios nativos posteriores aprobados:** concurrencia real; handlesPHP/Node80ms; bloqueo600ms; STOP durante bloqueo; destino directorio; contexto cerrado; identidad alterada. Recuperaciones38,50/104,08/129,20ms; bloqueo persistente rechazado por plazo y destino no regular enunintento. EnSTOP no hubo segundo rename y latest quedo en su secuencia anterior. La ventana150ms limita nuevos intentos, no es garantia de tiempo real de las syscalls: cierre persistente observado159,61ms incluyendo E/S y comprobaciones. Ninguna tolerancia comercial fue ampliada.

**Seis controles adicionales aprobados:** replay de bytes identico, identidad, completitud, guardas obligatorias y contexto cerrado. Antes/despues suman972lecturas validadas porID/hash/secuencia, sin JSON parcial. Los procesos propios drenaron; todos los contextos experimentales quedaron cerrados. Cero conexionesSQL, esquemas, cuentas, paquetes, Cloud, Firefox o finanzas. Los26esquemas anteriores, slotCloud fallido, principal3323/Louis/XAMPP/3318/respaldos y B2usuario no fueron intervenidos. No se consumio el marcador10.

Evidencias privadas: `.runtime/b4-io-native-122def78-866d-49c2-b138-25b32a56615c` (baseline/fuentes/diagnosis), `.runtime/b4-io-native-eac45a26-a9f9-41c8-9325-764fbe281205` (8casos) y `.runtime/b4-io-native-e5d0a040-e694-4f99-be43-19e2e65ea0ab` (6contratos). Se reutilizaron pruebas anteriores no afectadas; sin suites generales ni nuevas simulacionesCloud.

## Presupuesto y bloqueo de publicacion

Cuota autorizada16.777.216bytes, piso historico2.170.376.192, topeglobal2.684.354.560. Ledger unico conserva todos los intentos y no reinicia su contador. **Ultimo adicional aprobado6.959.104**; acumuladoaprobado2.177.335.296; remanenteglobalaprobado507.019.264. Reserva depublicacion2.097.152 ya incluida.

El cierre detecto una discrepancia: archivos experimentales897.024bytes redondeados, fuentes36.864; conreserva3.031.040bytes. Sin embargo, el libre global bajo339.431.424bytes respecto al ancla (ultima muestra de rechazo:41.015.205.888 libres, aproximadamente38,20GiB). Esa variacion **no esta atribuida** al diagnostico; no se presenta como consumo propio. El guardconservador que incluye todo descenso global rechazo el cierre al superar16MiB. No se acepto esa muestra, desconto artificialmente ni amplio presupuesto. Ver `.runtime/b4-native-io-budget-rejection-be1a35a7.json` yledger; no hubo limpieza ni auditoria externa.

Por esa incertidumbre no se hizo commit/push. Solo se conservan cambios, evidencia y esta continuidad minima. El ultimo commit sigue `d24f9a5`; el cambioB2 delusuario permanece separado, SHA256 `9bbb679adf77a25711aac9e2b9bc913697a6939c46cf4914d075aab6217f7e86`.

## Recomendacion

La evidencia nativa respalda la correccion limitada, con riesgos restantes de E/S permanente, otras operaciones no recuperadas y autor historico desconocido; no certifica la integracion completa. **No recomendar otra preparacion todavia**: primero reconciliar expresamente el criterio de atribucion presupuestaria y publicar el WIP, sin repetir estas pruebas ni crearSQL. Propuesta: autorizar esa reconciliacion limitada, manteniendo16MiB propios/8GiB fisicos y sin limpieza ni ampliacion automatica. Detenerse aqui; no10/alpha.6/cierreB4/6-B5/sincronizacion/merge.

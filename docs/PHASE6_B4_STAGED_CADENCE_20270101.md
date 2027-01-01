# Cadencia y aceptación escalonada de 6-B4

1 de enero de 2027. Base `6c639fa`, rama `wip/offline-license-b4-0481`. **Etapa A aprobada; etapa B fallida; etapa C no iniciada.** Se conserva `0.48.0-alpha.5`, B4 abierto y 7/26 (26,92 %).

## A — corrección y pruebas

El mismo `fullInventory` conserva la pareja inicial rápida. Después de una inconsistencia o error transitorio distribuye cooperativamente los intentos restantes: descuenta del plazo restante el coste máximo observado de los recorridos pendientes y reparte el margen disponible. Las esperas usan timers asíncronos de hasta 25 ms con comprobación de STOP/vigencia; el monitor independiente sigue activo.

No aumenta ocho recorridos, cinco segundos de inventario ni diez segundos de frescura. No omite SQLite/WAL/SHM/journals, no acepta snapshots parciales y conserva picos observados, primera excepción y diferencias. No hay otro supervisor, contador o empaquetador.

**9 casos dirigidos aprobados**, con archivos reales: inicialización intensiva seguida de estabilidad; cambios transitorios; mutación permanente rechazada al agotar ocho intentos; aparición/desaparición de WAL; pareja estable lenta; vencimiento real; STOP durante espera; pérdida de un proceso hijo real; supervisor real con checkpoint Node/PHP coherente y drenaje. Además, **4 comprobaciones del nuevo perfil**: admisión exacta y rechazo de cuota alterada, permiso SQL o versión de coordinación incorrecta. Sintaxis Node/PHP aprobada para los puntos modificados.

Se reutilizan las evidencias aplicables de compresión y lector; no se repitieron las 17 pruebas anteriores completas, las 24 regresiones presupuestarias ni los 10.139 hashes. La nueva cadencia queda probada en casos dirigidos, **no aceptada operativamente por el resultado de B**.

Etapa A: cuota 33.554.432 bytes; raíz medida 438.272 bytes y fuentes afectadas 98.304 bytes. Cargo conservador **12.582.912 bytes**, incluyendo margen documental/publicación. Los 20.971.520 bytes no usados se cerraron mediante `settle`; no son una cuota reutilizable. El diario siguiente enlaza SHA256 del diario cerrado y su header.

## B — único intento Firefox real

AC Online, identidad/CA/perfil nuevos, TLS estricto y preferencias de navegador sin reducción de escrituras. El inventario completo Git/repositorio conserva la compresión sin pérdida. Se midieron **86.388.736 bytes de admisión conjunta**, incluida reserva Firefox de 48 MiB y cierre de 4 MiB, dentro de 128 MiB.

Contexto `aa151a34-f40f-488d-922e-55870b912d36`. Firefox devolvió un contexto utilizable; el código sellado alcanzó las aserciones de rechazo de CA ajena y navegación HTTPS válida antes de iniciar el primer ciclo funcional. Es evidencia parcial del recorrido: no hay recibos TLS individuales ni resultado final aprobado. El contador de un ciclo se incrementa antes de completar su escritura, por lo que **no demuestra una escritura funcional completada**.

Primera excepción terminal: **`INVENTORY_INCOMPLETE`, grupo `owned`**. El inventario agotó ocho recorridos en **4.315,6212 ms**; telemetría exterior **4.317,077 ms**. Las esperas sumaron **4.222,6259 ms**. La cadencia dejó de agotar los intentos en 84 ms, pero los recorridos espaciados siguieron sin encontrar una pareja completa coincidente durante la inicialización normal del perfil.

Diferencias por recorrido: 1, 21, 6, 11, 30, 3 y 27. Incluyen creación de bases/WAL/SHM, sustitución de identidad de `prefs.js` y `sessionCheckpoints.json`, almacenamiento y cachés. El diagnóstico conserva el conteo completo y hasta 16 diferencias por recorrido, con indicador de truncado; no se presenta ese listado acotado como todas las diferencias. No se registró excepción de E/S subordinada (`first_IO_error=null`). No fue presupuesto insuficiente, timeout del lector ni checkpoint vencido.

| Medición | Resultado |
| --- | --- |
| Checkpoints / inventarios completos anteriores | 3 / 5 |
| Inventarios completos durante navegador activo | **0** |
| Edad máxima muestreada del checkpoint | 5.582 ms |
| Inventario completo más lento | 343,6021 ms |
| Lecturas Node / PHP | 5 / 2 |
| Lecturas PHP, un intento cada una | 66,3203 y 44,9199 ms |
| Último high-water válido | 31.879.168 bytes |
| Perfil medido tras cierre | 33.824.768 bytes |
| Actividad funcional >10 segundos | **No aprobada** |
| Refresco posterior normal / aceptación nativa completa | **No aprobados** |

La protección permanece fail-closed. No se modificó la cadencia nuevamente después del fallo y **no hubo segundo intento**.

## Liquidación y cierre

El contador autenticado anterior conserva su piso **4.260.855.808** y todas sus reservas históricas. Se usaron dos cuotas sucesivas del mismo mecanismo `TaskBudget`, con enlace verificable al diario cerrado anterior; no dos reservas para el mismo coste.

| Concepto | Bytes |
| --- | ---: |
| Nuevo máximo global autorizado | 5.368.709.120 |
| Piso histórico intacto | 4.260.855.808 |
| Cargo A liquidado | 12.582.912 |
| Cargo B fallido, 128 MiB retenidos íntegros | 134.217.728 |
| **Cargo de esta autorización** | **146.800.640** |
| **Acumulado conservador** | **4.407.656.448** |
| **Saldo global** | **961.052.672** |

El techo conjunto de 600 MiB no se consumió por completo. Quedan 482.344.960 bytes respecto a ese techo, **sin autoridad para otro intento tras el fallo**. Los 440 MiB de C no se reservaron ni ejecutaron. No se descuentan reservas históricas o el ahorro de compresión.

La raíz B cerrada mide 34.320.384 bytes. Con bounds completos de diarios, seguridad y 6 MiB de cierre/publicación, la cota conservadora de postflight es **69.971.968 bytes**, inferior a la cuota B ya retenida. Documentación y publicación WIP pertenecen al alcance original, no reabren la cuota.

PowerRequest liberado; navegador y dos servidores HTTPS cerrados; ninguna reserva de operación o inventario pendiente; ninguna excepción secundaria. Consulta por PIDs registrados y raíz exacta: **cero procesos propios restantes**. Espacio físico al cierre: **39.242.158.080 bytes**, por encima de los pisos 9/8 GiB.

**Cero SQL**, migraciones, fixtures nuevos, preparación, integral 10, copias de paquete, limpiezas, cambios ACL o globales Windows. No se intervinieron principal 3323, Louis Pizza, XAMPP, original 3318, respaldos ni 34 esquemas históricos. B2 conserva SHA256 `9bbb679adf77a25711aac9e2b9bc913697a6939c46cf4914d075aab6217f7e86` y queda fuera del commit.

## Bloqueo y siguiente decisión

El agotamiento prematuro está corregido en pruebas dirigidas; queda sin demostrar una estrategia de ocho recorridos que obtenga parejas completas durante la actividad nativa. **Propuesta, no implementada:** evaluar pares rápidos tras esperas cooperativas, reservando dentro de los mismos cinco segundos tiempo para la pareja final. Mantener todas las mediciones, identidades y picos, sin excluir archivos ni aceptar aproximaciones. Requiere pruebas dirigidas y nueva autorización nativa; no es una garantía de que Firefox aprobará.

La etapa C permanece bloqueada por B; no se actualizaron ni consumieron sellos integrales. DDL SQL real con la coordinación actualizada sigue pendiente. No se implementaron recibos por etapas ni semilla migrada. Sin alpha.6, cierre B4, B5, sincronización, autoridad financiera productiva o merge.

Evidencias privadas: `cadence-A-889babf1` (admisión, nueve casos, cuatro comprobaciones de perfil, liquidación encadenada) y `cadence-B-e35ebc77` (admisión, contexto, compromisos comprimidos, primera excepción/diferencias, mediciones, cierre, consulta de procesos y `staged-result.json`). No se publican claves, CA privadas ni tokens.

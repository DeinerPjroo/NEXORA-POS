# 6-B4 — Contador conjunto y copia completa (e2a1f721)

31/12/2026, base7797515, rama `wip/offline-license-b4-0481`. Version0.48.0-alpha.5; B4 abierto, fase6 **7/26 (26,92%)**. NoSQL, fixtures, migraciones, preparacion integral ni integral10. XAMPP no se inicio: el recorrido no depende de sus servicios; utiliza Node/PowerShell y PHP CLI existente para el contador, sin conexiones de base de datos.

## Reconciliacion y contador

La previsión405.053.440 **incluia**159.981.568 pendientes; sus operaciones futuras eran245.071.872. Se verifico la igualdad contra el documento privado original, cuyo SHA se conserva en el encabezado del nuevo diario. Piso publicado2.788.433.920; cuota **total**419.430.400; maximo global3.221.225.472. No se sumaron cuotas anteriores ni se borraron reservas.

`TaskBudget`/`B4TaskBudget` comparten encabezado sellado SHA256, clave privada local con ACL, diario append-only HMAC encadenado y bloqueo exclusivo compatible Node/PHP. Lecturas verifican encabezado/clave/cadena/enteros; un bloqueo ajeno o diario incompleto falla cerrado y nunca se elimina como supuesto bloqueo obsoleto. Las reservas se admiten contra **todas** las operaciones comprometidas. Observaciones acumuladas son monotonas e idempotentes; una certificacion puede liberar solo capacidad nueva no utilizada. Un fallo conserva la reserva completa. No hay HTTP ni acceso financiero.

**9 pruebas pequeñas aprobadas:** estado Node/PHP equivalente, replay de reserva, high-water sin incrementos duplicados, insuficiencia conjunta, cierre con prueba/replay estricto, retencion de fallo, dos procesos PHP compitiendo por capacidad finita, bloqueo ajeno e incompletitud del diario. Evidencia: `.runtime/b4-task-e2a-1f96e8ec-6d96-422d-895c-c670d1e8c33f/small-tests/result.json`. No se repitieron las26comprobaciones previas; sus limites y el fallo global posterior siguen documentados.

Reservas simultaneas:4MiB comprobaciones,4MiB publicacion y208MiB recorrido completo. Con los159.981.568 pendientes comprometian386.473.984, menor que419.430.400. El monitor observa el mismo diario en cada checkpoint; el consumidor PHP verifico al final exactamente el mismo cargo y secuencia469. El contador no se reinicio entre procesos ni ejecuciones. Su seguridad experimental depende de la ACL y del Windows usuario custodio; no protege absolutamente frente a administradores que controlen todo el almacenamiento.

## Reservas justificadas

Para la copia:144MiB **totales**, no por lote. Los sucesores consumen el remanente descontando crecimiento ya observado; el coordinador verifica tambien la reserva inicial de cada lote y la cota agregada. Se preservaron los72MiB historicos dentro del piso anterior.

Inventario inicial:10.139archivos (10.137 anteriores +2modulos Node/PHP del contador),82.616.320bytes asignados estimados. Cota calculada de la nueva ejecucion169.594.880bytes, incluida carga util, checkpoints, canales,8MiB de diarios autenticados,20MiB generales,2MiB de codigo y4MiB de margen de manifiesto. Cabe en208MiB y en la cuota conjunta. Las cotas previas de3996publicaciones/1066lotes son maximos de planificacion, no consumos observados.

Firefox futuro:48MiB por perfil, frente al anterior20MiB que fallo con crecimiento positivo de decenas deMiB, temporales y SQLite/WAL. No se modifica retroactivamente su reserva fallida. No se repitio Firefox: sus pruebas de HTTPS/CA eran equivalentes y sus fuentes TLS siguen sin cambios. Esta nueva cota es una admision limitada pendiente de validar con el futuro recorrido, no una promesa de compatibilidad o consumo universal.

## Resultado real

Contexto nuevo **d4b8b72e-a717-4527-aa64-47734f68c08a**. Monitor v2 real, PowerRequest temporal/AC, heartbeat autenticado, vigilancia100ms, inventario5s, checkpoint10s y fuente de solo lectura.

| Comprobacion | Resultado |
| --- | --- |
| Copia de primero a ultimo archivo |**10.139archivos completos** |
| Lotes/checkpoints de copia |**214/214 aprobados** |
| Fin autenticado |Request/response `finished`, secuencia430 |
| Duracion de copia |793.636ms (~13min14s), diferencia de timestamps FS; no se afirma cronometro monotono recuperado |
| Bytes logicos/asignados estimados |55.347.883 /82.616.320 |
| Primer fallo del recorrido completo |Renovacion del inventario **Git** durante verificacion posterior de hashes |
| Excepcion |`INVENTORY_DEADLINE`,5.032,289ms, limite5.000ms |
| Ejecucion total |802.875ms |
| Cierre |Vigilante liberado, proceso finalizado, PowerRequest=false |

La copia no produjo INVENTORY_STALE ni INVENTORY_INCOMPLETE. **El recorrido conjunto no aprobo**, porque el inventario posterior de Git supero su plazo. La telemetria identifica grupo/operacion, pendingIO0 al fallo y demora del bucle muy inferior a5s. Coincidio con lecturas masivas de hashes en paralelo; no se demuestra que esa concurrencia fuese la unica causa externa de latencia ni se atribuye a un proceso ajeno.

Se corrigio la planificacion para ceder lecturas a inventarios pendientes, reducir simultaneidad y reutilizar la muestra completa del supervisor en vez de iniciar otro recorrido simultaneo. Ademas se persistira el manifiesto al terminar la fase de copia, antes de verificaciones posteriores. **Estas correcciones finales tienen sintaxis comprobada, pero no una nueva aceptacion nativa.** No se repitio la copia ni se ampliaron5s/10s/900s.

### Recuperacion de evidencia, sin reabrir autorizaciones

Con una reserva nueva4MiB se leyeron fuentes/destinos ya existentes. Se compararon **todos** sus bytes y SHA256, cantidades y asignacion. Recuperacion15.333ms;10.139archivos iguales y214checkpoints autenticos. Manifiesto:

`.runtime/b4-task-e2a-1f96e8ec-6d96-422d-895c-c670d1e8c33f/readonly-recovery/code-manifest.json`

SHA256 `61d47757075debe356ee1dd6f6b53c977bc572fd979aa493c39c06f73e71517e`.

Esta recuperacion **no sustituye la aceptacion fallida del monitor**, no reactivo el contexto ni concedio autoridad operativa. Conserva un artefacto de codigo completo y verificable, a diferencia de los paquetes parciales anteriores. No se afirma inmutabilidad absoluta del filesystem: los hashes permiten detectar modificaciones; la activacion desde codigo inmutable con estado writable separado sigue pendiente. No contiene APP_KEY, cuentas SQL, credenciales o identidad operativa reutilizables. No se debe desplegar como instalacion lista.

El fallo ocurrio antes de las nuevas validaciones puras de configuracion/APP_KEY, servicio estatico y sello previstas por el script: **no se marcan aprobadas**. Se conserva evidencia previa de CA/HTTPS/Firefox, sin reutilizar claves ni confianza para otra instalacion. Arranque Laravel, workers, autenticacion empresarial, helper financiero, licencias y transicion operativa requieren SQL autorizado; siguen pendientes y no se simularon.

## Contabilidad final

| Concepto | Bytes |
| --- | ---: |
| Piso publicado |2.788.433.920 |
| Pendiente incorporado sin descuentos |159.981.568 |
| Pruebas pequenas retenidas |4.194.304 |
| Ejecucion fallida retenida integra |218.103.808 |
| Recuperacion de lectura retenida |4.194.304 |
| Publicacion reservada y retenida |4.194.304 |
| Cargo conjunto de esta tarea |**390.668.288** |
| Cuota total |419.430.400 |
| Saldo de tarea |**28.762.112** |
| Acumulado conservador |**3.179.102.208** |
| Saldo global |**42.123.264** |
| Minimo fisico observado |39.959.445.504 (~37,22GiB) |

No se descuento la reserva208MiB porque la aceptacion conjunta fallo, aunque exista una copia completa y hashes recuperados. Todos los diarios, contextos y pruebas se conservan. El documento privado `final-accounting.json` del contador contiene los recibos. No nuevas limpiezas, instancias, cambios globales ni intervencion en3323/Louis/XAMPP/3318/respaldos o31esquemas historicos. B2 usuario conservaSHA9bbb679adf77a25711aac9e2b9bc913697a6939c46cf4914d075aab6217f7e86 y no se incluye en el commit.

## Continuacion propuesta, no ejecutada

Primero verificar el artefacto conservado con la nueva planificacion de lecturas, en un contexto nuevo de solo lectura. No copiarlo de nuevo ni reabrir el contexto fallido. Una cota inicial40MiB supera el saldo de tarea28.762.112; por tanto no se ejecuto y debe revalidarse presupuesto/alcance antes de autorizarla. El contador global no se amplia automaticamente.

Cota del posterior recorrido integral, **no costo medido ni gasto autorizado**:

| Componente | Bytes |
| --- | ---: |
| Dos fixtures finales estimados |50.331.648 |
| DDL/checkpoints/control |50.331.648 |
| Dos perfiles nuevos para paneles reales |100.663.296 |
| Runtime/evidencia/operaciones financieras ficticias |37.748.736 |
| Seguridad/reservas |20.971.520 |
| Codigo/publicacion |2.097.152 |
| Total, si se implementa reutilizacion segura del codigo |**262.144.000** |
| Total si se vuelve a copiar la carga util |**344.760.320** |

Ambas cotas exceden el saldo global42.123.264. La reutilizacion del artefacto es una propuesta, no una integracion implementada: el instalador actual todavia copia fuentes. Requiere separar codigo sellado de identidad, certificados, APP_KEY, almacenamiento y autorizaciones nuevos, verificando hashes antes de activar. No reutilizar datos o leases historicos.

Se mantiene alpha.5/B4 abierto/7de26. Sin integral10, alpha.6, cierreB4, B5, sincronizacion, autoridad financiera productiva ni merge. Marcador integral intacto. Publicar solo el WIP y este estado real dentro de la reserva ya contabilizada.

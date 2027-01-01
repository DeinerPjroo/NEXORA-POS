# 6-B4: admisión de la prueba nativa Firefox

31/12/2026. Base `1a15008`, rama `wip/offline-license-b4-0481`. Se mantiene **0.48.0-alpha.5**, **B4 abierto**, **7/26 (26,92 %)**.

**Firefox no llegó a iniciarse.** La guarda de capacidad rechazó su reserva antes de crear el perfil. No se repitió la ejecución ni se amplió la cuota. No se anuncia validación nativa de la corrección.

## Alcance preparado y evidencias reutilizadas

- Windows informó **AC Online** antes de admitir y antes de ejecutar.
- Nueva identidad `dd6c448a-e9c2-42e7-a982-8fbf62f5e513`, instalación y claves propias; dos CA nuevas protegidas mediante DPAPI para servidor confiable y servidor negativo. Sin certificados raíz instalados globalmente.
- Dos servidores HTTPS mínimos sobre loopback, sin Laravel ni SQL. Ambos quedaron cerrados.
- Perfil exclusivo `firefox-native-20261231-no-sql` en los lectores presupuestarios Node/PHP y el supervisor existente. No se amplían los lectores de identidad operativa ni los escritores financieros. La ruta utiliza el mismo `withCapacityReservation()` que la preparación.
- Se reutilizan los 17 casos aprobados, las 24 regresiones del lector y el manifiesto/prueba del artefacto de 10.139 archivos. Se comprobó que el método de coordinación y el bucle de lectura conjunta no cambiaron; los cambios nuevos se limitan al perfil nativo y sus instrumentos. No se reejecutaron suites o hashes de los 10.139 archivos.
- Nueva cuota independiente de **80 MiB**, encadenada por SHA/HMAC al cierre de **4.051.140.608 bytes**, sin alterar reservas anteriores.

La previsión inicial se admitió como 48 MiB Firefox + 20 MiB seguridad + 12 MiB estado. **La estimación de esos 12 MiB quedó corta al incluir las copias completas de inventario Git/repositorio.** La comprobación con el estado ya medido lo detectó antes de la operación de mayor coste.

## Resultados reales y límites

| Criterio | Resultado |
| --- | --- |
| Checkpoints completos publicados | **3** |
| Inventarios completos de grupos | **5**, con hasta **2 recorridos** |
| Duración máxima de inventario observada | **867,5045 ms**, antes del navegador |
| Lectura conjunta PHP real | **1 aprobada**, revisión checkpoint 2 / diario 3, **59,0007 ms**, un intento |
| Lectura Node exitosa | **1**, con HMAC y correspondencia de generación/lease |
| Lanzamiento Firefox / perfil nuevo | **No iniciados; perfil ausente** |
| HTTPS con CA explícita en Firefox | **No ejecutado** |
| Rechazo de CA no válida en Firefox | **No ejecutado** |
| Edad máxima durante actividad Firefox | **No disponible**, no cero |
| Cambios/crecimiento del perfil | **0; no existió perfil** |
| Operación Firefox superior a diez segundos | **No ejecutada** |
| SQL, fixtures SQL, preparación e integral 10 | **0** |

Las métricas anteriores verifican el arranque del supervisor y del lector; **no sustituyen** los criterios del navegador, la coherencia durante sus escrituras, ni el refresco posterior a cerrarlo.

## Condición exacta del rechazo

Primera excepción conservada: **`Safe-point budget rejected`**, en la admisión de `withCapacityReservation()` antes de llamar a `firefox.launchPersistentContext()`.

El checkpoint completo, con HMAC comprobado, tenía **revisión 3 / diario 4**:

| Magnitud | Bytes |
| --- | ---: |
| Asignación propia estimada, con bounds de diarios | 13.537.280 |
| Reserva de seguridad | 20.971.520 |
| Allowance de preparación/configuración | 2.097.152 |
| **High-water vigente** | **36.605.952** |
| Reserva Firefox solicitada | **50.331.648** |
| **Total requerido por la admisión** | **86.937.600** |
| Cuota autorizada | **83.886.080** |
| **Déficit exacto** | **3.051.520** |

La condición que falla es **`checkpoint.conservative_additional + forecast > context.maximum_additional`**. No se trata de un fallo Firefox, `INVENTORY_STALE`, HMAC, reloj o límite global de disco. El presupuesto de estado real era **15.634.432 bytes (14,91 MiB)** frente a **12.582.912 bytes (12 MiB)** previstos.

Lecturas de metadatos dirigidas exclusivamente al estado nuevo, con dos recorridos coincidentes:

| Componente | Asignación redondeada a 4 KiB, bytes |
| --- | ---: |
| `inventory-baseline-git.json` | 3.272.704 |
| `inventory-baseline-repository.json` | 1.732.608 |
| `native-tmp` | 0 |
| TLS confiable | 28.672 |
| TLS del servidor no confiable | 28.672 |

Además se conservan los límites completos de los dos diarios autenticados: **8.388.608 bytes**. Los dos inventarios almacenados suman **5.005.312 bytes**. No se atribuye el exceso a archivos temporales del compilador ni a crecimiento del navegador: ninguno explica este bloqueo. No se realizó una auditoría general o lectura de los 34 esquemas.

No se redujeron los bounds de diarios, la reserva Firefox, la seguridad o los límites temporales para forzar la admisión.

## Cierre y protección

- El vigilante liberó **PowerRequest**, confirmado por el frame autenticado y el helper existente.
- Ambos servidores HTTPS se cerraron. Los procesos propios, incluidos PIDs 15520 y 4448, están ausentes en la consulta de cierre; se excluyó el proceso de comprobación.
- La reserva de capacidad no llegó a lanzar Firefox y quedó liberada por la ruta de error. No existe proceso o perfil de navegador que drenar. El registro bruto `browser_closed=false` corresponde a una variable de contexto que nunca se inicializó; se conserva intacto y se distingue de la ausencia posterior verificada.
- La identidad y la cuota quedaron cerradas; no se reabrieron. CA, claves protegidas, diarios, checkpoints y evidencia permanecen retenidos.
- Ninguna conexión SQL, migración, fixture SQL, copia del paquete, cambio ACL, limpieza o cambio global Windows. Principal 3323, Louis Pizza, original 3318, XAMPP, respaldos y 34 esquemas no intervenidos. Diario predecesor y B2 del usuario con SHA intacto; B2 fuera del commit.

## Contador conservador

| Concepto | Bytes |
| --- | ---: |
| Acumulado anterior intacto | 4.051.140.608 |
| **Reserva fallida retenida íntegra** | **83.886.080** |
| **Acumulado conservador actual** | **4.135.026.688** |
| Máximo global, sin ampliar | 4.294.967.296 |
| **Saldo global** | **159.940.608** |
| Cuota cerrada reutilizable | **0** |

Los 80 MiB retenidos no son 80 MiB de archivos nuevos. No se descuenta su parte no utilizada, la reserva fallida anterior de 400 MiB ni otra reserva histórica. Diagnóstico, cierre y publicación WIP pertenecen al alcance de la tarea original; no se admite otra ejecución con el saldo de esta cuota cerrada.

Espacio físico al comprobar el cierre: **39.261.184.000 bytes**, por encima de los pisos 9/8 GiB. No se presenta ese espacio como saldo del contador.

## Recomendación concreta antes de más SQL

La validación nativa continúa siendo la siguiente puerta, **sin repetir las 250 migraciones**. Debe corregirse primero la admisión de la prueba mínima, con una autorización nueva; no se reutiliza este contexto cerrado.

Opciones acotadas, no ejecutadas:

1. **Preferida para una prueba mínima:** descriptor que inventaríe íntegramente el perfil, TLS, diario y estado nuevos, y una lista cerrada de fuentes del probe/supervisor/lectores fijada por hashes. Evitar copiar inventarios de todo Git/repositorio para un servidor que no usa Laravel. Esto no autoriza excluir archivos del perfil ni aceptar muestras parciales. Mantiene la misma ruta de reserva/refresco, pero su resultado no sería equivalente a validar la carga completa de la preparación.
2. **Si se conserva el descriptor de repositorio completo:** el mínimo observado de admisión es **86.937.600 bytes**, antes de margen adicional. Una eventual cuota de 88 MiB dejaría 5.337.088 bytes sobre ese mínimo; es una propuesta, no una garantía ni una autorización. No se amplía ahora el límite global.

En cualquiera de las opciones deben medirse los metadatos del descriptor antes de comprometer la reserva de navegador y conservar todos los estados fallidos. No basta con repetir el mismo comando de 80 MiB.

## Comparación de las estrategias posteriores: solo diseño

| Alternativa | Complejidad y coste | Limitaciones |
| --- | --- | --- |
| Nueva preparación completa | Menor cambio de contratos; dos fixtures nuevos y 250 migraciones. La previsión anterior del recorrido completo era 400 MiB. | Esa previsión **no cabe** en el saldo actual de 159.940.608 bytes. Repetirla ahora está prohibido. El defecto nativo debe validarse antes. |
| Recibos autenticados por etapas | Mayor complejidad: enlazar fuentes, identidades, revisiones, pre/postestado, revocaciones y balance; probar fallos entre operación y recibo. Reutiliza conceptos de los recibos existentes. | No permite operar sobre fixtures cerrados ni renovar grants vencidos. La suma de pruebas parciales no demuestra automáticamente equivalencia con el integral. |
| Semilla migrada inmutable | Complejidad intermedia de restauración/verificación. Podría evitar la lógica repetida de migraciones al crear **fixtures nuevos** desde una futura semilla vacía autorizada. | Restaurar sigue requiriendo SQL/DDL, espacio y verificación de esquema/FK/conteos; no hay cifras de rendimiento nuevas. Excluye claves, identidades, sesiones, licencias y operaciones. No se crea a partir de un fixture cerrado para reutilizarlo operativamente. |

**Riesgo pendiente explícito:** DDL SQL real con los inventarios siempre activos sigue sin validarse. Los 3 casos DDL de archivos aprobados no prueban estabilidad de nombres/asignaciones durante DDL MariaDB. Una restauración de semilla tampoco elimina ese riesgo.

Primero resolver y ejecutar la admisión nativa mínima. Después elegir, con autorización y presupuesto, entre una preparación completa o la especificación verificable de hitos/semilla. No se implementó ninguna alternativa ni se ejecutó SQL para estimarla. B4 sigue abierto; no alpha.6, B5, sincronización, autoridad productiva o merge.

Evidencias privadas en `fx-native-5c27d00e`: `admission.json`, `native-prerequisites.json`, contexto nuevo, inventarios y diario HMAC, `native-failure.json`, `admission-diagnosis.json`, `native-cleanup.json`, `process-close-proof.json`, `final-result-sanitized.json` y recibo de publicación. Se preserva la primera excepción y no se registran claves privadas o tokens en el informe público.

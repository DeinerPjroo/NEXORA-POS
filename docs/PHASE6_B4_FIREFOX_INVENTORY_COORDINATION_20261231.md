# 6-B4: coordinación de reserva y frescura, sin SQL

31/12/2026. Base `dff47ca`, rama `wip/offline-license-b4-0481`. Se mantiene **0.48.0-alpha.5**, **B4 abierto**, **7/26 (26,92 %)**. No preparación, integral 10, migración, conexión SQL o perfil Firefox nuevo.

## Causa y corrección acotada

Se reutilizó el diagnóstico confirmado: `reserved=true` suspendía inventarios y su guarda de frescura; al liberar la bandera antes del refresco se volvía a observar un checkpoint con 7.942 ms de edad. El primer fallo histórico fue `INVENTORY_STALE`, a 10.031 ms. No se investigaron nuevamente ACL, EPERM, Modern Standby, copia o consistencia del diario.

La corrección está en **el supervisor existente**:

- La reserva de capacidad ya no suspende el refresco periódico ni la comprobación de edad. `live()` comprueba siempre la muestra completa anterior, también mientras se obtiene la siguiente. Una medición tardía no puede rescatar una muestra que ya venció.
- `withCapacityReservation()` fuerza un inventario completo antes de admitir trabajo externo, llama a la admisión de bytes existente y mantiene activos los inventarios durante toda la operación. Al finalizar exige otro inventario completo posterior.
- El crecimiento se contrasta con los bytes admitidos tanto durante las publicaciones como al terminar. No se transforma una reserva de espacio en una excepción temporal.
- Una sola operación puede poseer la reserva. STOP, pérdida de comunicación o error conservan la primera excepción y cancelan el trabajo mediante la señal de aborto; el propietario espera su terminación y las mediciones pendientes antes de liberar la reserva. Los consumidores deben drenar sus procesos externos; el comando de preparación conserva su ruta de drenaje existente.
- El drenaje cierra el supervisor y evita nuevas publicaciones. No se extiende una autorización ni se reinicia una instancia cerrada.

No se modifican **10.000 ms de frescura, 5.000 ms por inventario, monitor de 100 ms, tolerancia de 5 s, HMAC/revisión/digest, ventanas 600/720/900 s o reserva DDL integrada de 96 MiB**. `fullInventory()` continúa exigiendo dos inventarios coincidentes dentro de sus límites, con rechazo de nombres/identidades/asignaciones incompletos o cambiantes.

No se mantiene `reserved=true` hasta finalizar un refresco: **se elimina su efecto sobre la vigilancia**. La nueva muestra usa exclusivamente la hora de una medición completa real; no se retocan timestamps ni se aceptan resultados parciales.

## Consumidores revisados

| Consumidor | Cambio / garantía |
| --- | --- |
| Firefox en preparación | Usa reserva de capacidad de 48 MiB con refresco anticipado, continuo y posterior; ya no pausa inventarios. |
| DDL / copiador por puntos seguros | La reserva finita permanece en `DdlCoordinator.active`, con sus permisos, acuses y límites originales. Ya no desactiva la frescura o los inventarios. Si no existe una ventana coherente durante la escritura, el trabajo se detiene. |
| Salida de instalación / reutilización | Se retira la asignación ambigua de la bandera. Se conservan inventario completo anterior/posterior, límite de crecimiento y puntos seguros del mecanismo existente. |
| Diagnóstico histórico `test-b4-quiet-guard.mjs` | Su llamada Firefox adopta el mismo método. No se ejecutó ni se reabrió su autorización histórica. |

La única asignación `reserved=true/false` que permanece en las fuentes es **la reproducción anterior**, cargada desde el módulo archivado de `dff47ca`. No existe ya un consumidor operativo que pueda pausar la frescura mediante esa bandera.

## Reproducción y pruebas dirigidas

**17 casos aprobados**: 12 de coordinación y 5 regresiones de consumidores afectados. Además, una comprobación negativa confirmó que Node y PHP rechazan los identificadores unitarios como identidad operativa. No se repitieron las 15 comprobaciones anteriores ni suites generales.

Se utilizan el supervisor, inventario, protocolo DDL de archivos, diario/HMAC y PHP reales. Los límites externos controlados son trabajo cancelable equivalente al navegador, latencia/mutación de metadatos y un proceso Node real para pérdida de comunicación. **Estos adaptadores no son aceptación de Firefox, Cloud o Local reales.**

Para la reproducción anterior se conserva el SHA del módulo Git `dff47ca`; solo se adaptan la resolución de imports y la admisión de un contexto unitario nuevo sin SQL. La implementación anterior de reserva/refresco/frescura no se altera. No se utilizan identidades, claves o autorizaciones históricas.

| Caso | Resultado observado |
| --- | --- |
| Antes: espera real 7.942 ms y refresco equivalente de 2,2 s | Reproduce `INVENTORY_STALE`; edad anterior **10.208 ms**. Sin reloj simulado ni timestamps alterados. |
| Después: operación real temporizada de 8 s | Aprueba; refresco anticipado y continuo; edad máxima observada **2.713 ms**. |
| Operación de 11,2 s | Aprueba; edad máxima observada **510 ms**. Su duración no renueva una muestra vieja: se publican muestras completas nuevas. |
| Cambio de archivos durante el inventario | Se detecta y exige **3 recorridos** antes de aceptar la muestra. |
| Refresco de más de 5 s | Rechazo `INVENTORY_DEADLINE`; no se publica una muestra nueva. |
| Cambios en los ocho recorridos | Rechazo `INVENTORY_INCOMPLETE`; revisión válida anterior conservada. |
| Medición detenida durante más de 10 s reales | Rechazo `INVENTORY_STALE`; timestamp anterior intacto. |
| STOP durante el refresco | Cancela el trabajo y bloquea la publicación. |
| Pérdida de proceso real | Rechazo `INVENTORY_COMMUNICATION`, sin usar un PID histórico. |
| Crecimiento mayor que la reserva | Rechazo `OWNED_LIMIT` aun con inventario fresco. |
| Drenaje durante el trabajo | Espera cancelación y medición pendiente; reserva liberada. |
| Node/PHP | Sello HMAC, secuencia/digest, lease observado y magnitudes del diario coherentes; alteración de contenido rechazada. |
| Protocolo DDL de archivos | Normal, STOP y trabajador perdido: **3 regresiones** aprobadas, con procesos y claves nuevos, sin SQL. |
| Dos reservas concurrentes | Solo una operación admitida; la otra no comparte el propietario. |
| Admisión presupuestaria denegada | No comienza el trabajo externo; no queda una reserva activa. |

Los trabajadores DDL de archivos usan una reserva unitaria de 1 MiB. La guarda que exige **96 MiB / 20 s** para DDL integrado no se modifica. No se afirma haber validado DDL SQL concurrente con esta corrección.

Los registros unitarios llevan `unit-` y una autorización exclusiva de pruebas sin SQL. Solo se permite su historia acotada en el supervisor de archivos. Los lectores operativos Node/PHP **rechazan esos identificadores** antes de cargar un contexto de negocio. No se amplían los perfiles de preparación, HTTP o autoridad financiera.

## Firefox nativo: no admitido en esta cuota

No se lanzó Firefox real ni se copió un perfil histórico. La fase Firefox existente requiere una reserva de **48 MiB**, superior a los **32 MiB totales** de esta tarea. La evidencia reutilizable de perfiles retenidos mide **33.501.184–34.357.248 bytes**: incluso el menor dejaría solo **53.248 bytes** del máximo de 32 MiB, insuficientes para corrección, pruebas, evidencias y publicación.

No se redujeron esas reservas ni se cambiaron preferencias para hacer caber una prueba. La validación real de coherencia **con Firefox activo** sigue pendiente de una admisión específica previa a cualquier otra preparación SQL. Que los archivos controlados sean coherentes no demuestra por sí solo el comportamiento de Firefox.

Las nuevas guardas verifican cada inventario mientras trabaja un consumidor real; no lo presuponen coherente. Si su árbol no admite muestras completas a tiempo, debe detenerse. No se anuncia el recorrido integral listo ni se emite un sello de preparación a partir de estos tests.

## Almacenamiento y protección

Tarea independiente con el contador existente, encadenada al cierre anterior por SHA/HMAC. La raíz nueva hereda permisos privados verificados mediante lectura: **cero cambios ACL**.

| Concepto | Bytes |
| --- | ---: |
| Piso histórico intacto, incluida la reserva fallida de 400 MiB | 4.023.877.632 |
| Máximo global autorizado nuevo | 4.294.967.296 |
| Saldo global al admitir | 271.089.664 |
| Cuota máxima de esta tarea | 33.554.432 |
| Cargo conservador de tarea, evidencias y publicación | **27.262.976 (26 MiB)** |
| Acumulado tras el cierre de esta tarea | **4.051.140.608** |
| Cuota de esta tarea no utilizada, cerrada | 6.291.456 |
| Saldo global restante | **243.826.688** |

El cargo conserva 20 MiB de seguridad más cotas de 2 MiB para fuentes/continuidad, 2 MiB para evidencia/metadatos y 2 MiB para publicación. **No equivale a 26 MiB de archivos físicos nuevos.** Se comprueban las asignaciones antes de liquidar. No se reduce ninguna reserva histórica o fallida; el sobrante cerrado de esta tarea no autoriza otra ejecución.

Sin SQL, migraciones, fixtures SQL, preparación, integral 10, paquete nuevo, limpieza, ACL, cambios Windows o infraestructura externa. Principal 3323, Louis Pizza, XAMPP, original 3318, respaldos y 34 esquemas históricos no intervenidos. El diario anterior y el cambio del usuario en B2 conservan sus hashes; B2 se excluye del commit.

## Diseño para conservar avances: propuesta, sin implementación

**Probar este defecto no exige repetir las 250 migraciones:** las pruebas anteriores lo demuestran sin SQL. La próxima puerta debería ser una prueba nativa pequeña de Firefox/inventarios, antes de gastar otra preparación completa.

Con el contrato actual, una nueva aceptación integral sí exige fixtures nuevos: los anteriores tienen contextos cerrados, cuentas revocadas y estado parcial. No es válido reabrirlos, modificar sus leases o presentar evidencias parciales como aceptación integral. La repetición actual es una consecuencia de ese ciclo de vida, no una necesidad intrínseca de todas las pruebas.

Dos alternativas de diseño que requieren autorización e implementación posteriores:

1. **Conservar hechos aprobados como recibos de etapa.** Extender los recibos y manifiestos existentes, no crear otro coordinador. Cada hito debe ligar versión y hashes de fuentes, contexto, identidad SQL/instalación, revisiones, preestado/postestado, contador, estado de revocaciones y evidencia autenticada. La recepción debe verificar frescura de la autorización de la etapa nueva; un recibo histórico es evidencia, nunca un grant operativo.
2. **Semilla migrada inmutable y restauración en fixtures nuevos.** Una futura preparación autorizada podría producir una semilla vacía, sin identidades, claves, sesiones, licencias ni operaciones. Cada intento usaría dos esquemas nuevos con cuentas, instalaciones y claves nuevas. La restauración seguiría necesitando SQL/DDL y espacio presupuestados, pero evitaría ejecutar nuevamente la lógica de las 125 migraciones por slot. Habría que demostrar igualdad de esquema, migraciones, restricciones y ausencia de datos operativos; no se presume equivalencia. No se crea esa semilla ahora ni se toma un fixture cerrado como runtime.

Una eventual división del recorrido podría sellar: preparación vacía; instalación/TLS; Cloud/MFA/licencias; Local/MFA/dispositivos; vencimiento/continuidad; finanzas; revocación/reinicio/cierre. Las operaciones financieras requieren recibos idempotentes, balances exactos y autoridad experimental nueva vigente; no basta con reanudar una línea de script tras un abono.

Antes de aceptar resultados por etapas habría que probar el enlace entre ellas, cambios de fuentes, revocaciones, fallos entre commit y recibo, rechazo de duplicados y protección temporal. Probablemente seguiría siendo necesaria una comprobación final transversal; no se promete que la simple suma de recibos sustituya el integral. Los 900 s financieros y las guardas existentes se conservan.

**No se implementó ninguna de esas alternativas.** La única corrección implementada es la coordinación del supervisor y sus consumidores. No se reutilizan operativamente fixtures cerrados ni se solicita o ejecuta otra preparación automáticamente. B4 permanece abierto; no alpha.6, B5, sincronización, autoridad productiva o merge.

Evidencias privadas: admisión `fx-fix-20261231`, `tests-442d3c11/result.json`, `consumer-tests-951cdde9/result.json`, módulo anterior y resultados parciales conservados, `unit-authority-rejection.json`, liquidación y recibo de publicación. Los resultados incluyen hashes de fuentes para no repetir las pruebas sin cambios que los invaliden.

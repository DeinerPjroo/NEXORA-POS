# 6-B4: consistencia checkpoint/diario, sin SQL

31/12/2026. Autorización `aa8dd434`, base `df07dab`, rama `wip/offline-license-b4-0481`. Se mantiene **0.48.0-alpha.5**, B4 abierto y **7/26 (26,92 %)**. No se ejecutó preparación ni integral 10.

## Causa reproducida

Dos procesos reales Node/PHP reprodujeron `Joint reservation rejected` con el lector anterior. Los datos son registros sintéticos de archivos, con identificadores `unit-…` inválidos para la admisión operativa B4; no son bases ni autorizaciones comerciales.

| Dato capturado | Antes de corregir | Tras publicación concurrente corregida |
| --- | ---: | ---: |
| Revisión del checkpoint | 1 | 2 |
| Revisión del diario referida por el checkpoint | 2 | 3 |
| Revisión del diario leída | 3 | 3 |
| Crecimiento del checkpoint, bytes | 79.724.544 | 79.835.136 |
| Observado en el lease / high-water, bytes | 79.835.136 | 79.835.136 |
| Máximo de la reserva, bytes | 262.144.000 | 262.144.000 |
| Reserva disponible, bytes | 182.308.864 | 182.308.864 |

La primera condición del rechazo anterior fue `checkpoint_growth < lease.observed`; no era una reserva insuficiente. El lector comparaba muestras de generaciones diferentes. En la prueba corregida, el cambio de revisión **2 → 3** durante la lectura produce descarte y relectura; el segundo intento acepta una generación coherente. Duración capturada: **274,27 ms**.

Esto demuestra el intercalado equivalente de la reproducción. **No recupera el par exacto de operandos de la preparación histórica `631e043f`**, que continúa registrado como desconocido. Su evidencia no se modificó.

## Corrección

- El publicador existente añade la secuencia y el digest del diario al checkpoint y lo sella mediante el mismo HMAC/clave privada y formato de frame ya utilizados por `TaskBudget`. Se conserva la sustitución atómica y su recuperación EPERM.
- PHP verifica checkpoint y diario antes/después de recoger los datos. Solo valida una generación estable, con sello válido y correspondencia exacta con el lease. La validación usa el estado ya verificado: no vuelve a leer el diario después y no utiliza `max()` para ocultar diferencias.
- Una revisión cambiante descarta la muestra, con **4 intentos / 500 ms** como máximo. Esto limita la lectura local; **no cambia** la frescura de 10 s, la tolerancia temporal de 5 s, los inventarios/monitor ni ventanas de operación.
- Se distinguen inconsistencia, cuota insuficiente, identidad, integridad, diario incompleto, checkpoint vencido, comunicación, contexto cerrado, bloqueo no disponible, pérdida de propietario del bloqueo y generación incompatible. Se conserva la primera condición y se registran únicamente identificadores y magnitudes sanitizadas.
- No hay un contador o coordinador operativo adicional. Se reutilizan revisiones/digest del diario, HMAC, `write.lock` y publicación atómica existentes.

Los checkpoints históricos no se rellenan ni vuelven a firmar. El lector conjunto actualizado exige los campos y sello nuevos; los contextos cerrados siguen rechazados. La integración real de este cambio permanece pendiente de una autorización futura: no se ha reejecutado un runtime, SQL o preparación para afirmarla.

## Pruebas ejecutadas

**24 regresiones nuevas aprobadas** (21 + 3 dirigidas), sin repetir las 31 anteriores:

- Lectura estable; publicación Node/PHP durante la lectura; cambio de revisión del checkpoint.
- Checkpoint adelantado; diario adelantado con rechazo acotado; insuficiencia real de reserva por un byte; high-water creciente y rechazo de disminución; repetición idempotente.
- Diario incompleto; HMAC de checkpoint/diario alterado; hash de cabecera alterado; contenido firmado alterado; checkpoint parcial y generación ausente.
- STOP; lease cerrado; vencimiento; bloqueo ocupado; cambio del propietario del bloqueo; generación incompatible; identidad incorrecta; pérdida de comunicación inyectada en el límite del guard.
- Profundidad equivalente a la ejecución fallida: **403 revisiones del diario**, publicación concurrente aceptada tras descartar la muestra obsoleta, **412,15 ms** dentro de 500 ms. No es una prueba de carga ni una garantía de latencia.

La pérdida de comunicación se inyecta en el callback que delimita el guard; no se anuncia como validación física de un supervisor, red o servicio. Las demás decisiones de archivos, HMAC, diario y publicación usan los componentes reales. No se inició Laravel, PDO, Cloud, Firefox ni un servicio.

Implementación: `B4OwnedStoragePolicy.php`, `B4TaskBudget.php`, `b4-task-budget.mjs`, `b4-safe-point-supervisor.mjs`, `B4Attempt10.php`. Dos ejecutables nuevos de prueba: `scripts/test-b4-checkpoint-read.mjs` y `scripts/b4-checkpoint-read-probe.php`, exclusivamente CLI.

## Admisión y contabilidad

Tarea independiente de **16.777.216 bytes**, admitida con el contador existente y enlazada por SHA al cierre anterior de **3.592.912.896 bytes**. No se utiliza el saldo de la autorización anterior. El diario y las reservas históricas —incluidos los **262.144.000 bytes fallidos**— permanecen intactos.

La nueva raíz hereda permisos privados comprobados mediante lectura: **cero cambios ACL**. Los registros unitarios usan claves ficticias propias y no constituyen admisiones de consumo real; solo la admisión `aa8dd434` se contabiliza.

| Concepto | Bytes |
| --- | ---: |
| Acumulado anterior conservado | 3.592.912.896 |
| Cuota independiente máxima | 16.777.216 |
| Cargo conservador de la tarea aprobada | **6.291.456** |
| Nuevo acumulado conservador | **3.599.204.352** |
| Cuota nueva no utilizada al cerrar | **10.485.760** |
| Límite global, sin cambios | 3.758.096.384 |
| Saldo global | **158.892.032** |

El cargo de 6 MiB cubre la asignación redondeada de archivos propios (1.167.360 bytes al verificar las pruebas, **1,11 MiB**), 2 MiB para código/continuidad, 2 MiB para publicación y margen para evidencias/metadatos. Se mide de nuevo antes de liquidar y se exige que quepa en esa cota. La cuota no utilizada no autoriza ejecuciones posteriores. No se descuenta ninguna reserva fallida.

La liquidación verificó 1.167.360 bytes de archivos propios y 1.363.968 bytes de código/continuidad frente a sus cotas, y cerró únicamente esta tarea aprobada. Espacio físico observado: **39.590.354.944 bytes (36,87 GiB)**, por encima de los pisos 9/8 GiB. La cifra redondeada inicial de archivos propios corresponde a **1,11 MiB**, no a 1,17 MiB.

## Evidencias y continuidad

Privadas: `.runtime/b4-task-f4-69ec7948-88c6-4a07-b060-77f3485f305a/checkpoint-read-aa8dd434/`:

- `admission.json`, cabecera/diario autenticados y enlace al cierre anterior.
- `reproduction-before/evidence.json`, con lector anterior identificado por SHA.
- `tests-4463ee20-4540-47cf-9046-605636127d9b/result.json` y trazas de cada lectura.
- `additional-2d99be6c-517d-4715-9ff9-3a018cb62db0/result.json` y prueba de profundidad.
- Recibos finales de contabilidad y publicación.

No conexiones SQL, esquemas, cuentas, migraciones, copias del paquete, servicios, cambios de reloj o configuración global. No se intervinieron 3323, Louis Pizza, original 3318, XAMPP, respaldos, esquemas históricos ni operaciones del intento 8. El marcador integral 10 permanece ausente. B2 del usuario queda intacto y fuera del commit.

Para terminar B4: reutilizar estas pruebas y el artefacto ya validado, actualizar los prerrequisitos de fuentes/sellos y estimar una nueva preparación antes de solicitar su admisión. Los **250 MiB** previstos anteriormente exceden el saldo global actual (**151,53 MiB**); esta tarea no amplía ese límite ni autoriza preparación. No reutilizar operativamente el Local retenido ni reabrir sus autorizaciones. Mantener alpha.5/B4 abierto; no B5, sincronización, autoridad productiva ni merge.

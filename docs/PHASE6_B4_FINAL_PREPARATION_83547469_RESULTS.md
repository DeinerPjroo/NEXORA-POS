# 6-B4: resultado de la preparación final autorizada

31/12/2026, base `b2050c8`, rama `wip/offline-license-b4-0481`. **0.48.0-alpha.5; B4 abierto; 7/26 (26,92 %)**. La única preparación autorizada se ejecutó y falló antes del sello final. **No se inició ni consumió el integral 10. No hubo reintento.**

## Condiciones comprobadas antes de ejecutar

- Windows: **AC Online**, comprobado realmente tras la confirmación del usuario.
- `--check-final-83547469`: aprobado con los sellos vigentes, sin repetir las 15 comprobaciones ni suites anteriores.
- MariaDB autenticada: **11.4.14-MariaDB, puerto 3322, recovery 0**, datadir `.runtime/sql-eval6a2-11.4.14-3322/data/`.
- Espacio observado en el preflight: **39.802.208.256 bytes**, por encima de 9 GiB iniciales y con margen para conservar 8 GiB.
- Misma cuota abierta de 400 MiB, piso histórico **3.604.447.232**, máximo global **4.026.531.840**. No nueva admisión, copia, limpieza ni ampliación.

Contexto único nuevo: `ba9c46c2-1ada-49d7-8c75-93c67de4cd1e`.

## Resultados reales

| Paso | Resultado |
| --- | --- |
| Local | **125 migraciones, 128 checkpoints, DML y contrato aprobados** |
| Cloud | **125 migraciones, 128 checkpoints, DML y contrato Cloud aprobados** |
| Total | **250 migraciones, 256 checkpoints** |
| Lector conjunto PHP corregido | **5 lecturas reales aceptadas**, máximo **173,4538 ms**, dentro de 4 intentos / 500 ms |
| Artefacto | Reutilizado por referencia; sin copia ni repetición de los 10.139 hashes |
| Estado Local | Creado independiente, con identidad/APP_KEY/TLS nuevos; aceptación operativa completa **pendiente** |
| Firefox Local / TLS | Prueba real aprobada: CA explícita aceptada y conexión sin CA rechazada; sin alterar confianza Windows ni desactivar TLS |
| Firefox Cloud | No iniciado |
| Sello final de preparación | No emitido |
| Integral 10 | No ejecutado; marcador global ausente |
| MFA/paneles/finanzas/reinicio de este integral | No ejecutados; no se anuncian verificados |

Las 15 comprobaciones del perfil, 24 regresiones del lector y evidencias anteriores se reutilizaron. No se reconstruyó ningún módulo ni se relajó una guarda para superar el fallo.

## Primer fallo y secuencia exacta

El primer fallo persistido es **`INVENTORY_STALE`**, no falta de cuota, HMAC incoherente ni el error final genérico de continuidad.

Horas UTC del registro; equivalen a **31/12/2026 21:30** en Colombia:

| Momento UTC | Evidencia |
| --- | --- |
| 01/01/2027 02:30:25.938 | Último checkpoint completo válido: **revisión 682**, diario referido **684**, high-water **117.067.776 bytes** |
| 02:30:25.971 | Admisión de Firefox con reserva de 48 MiB |
| 02:30:26.880 | Consumidor TLS admite su operación |
| 02:30:32.870 | Resultado TLS local aprobado escrito |
| 02:30:33.823 | Comprobación presupuestaria posterior de TLS |
| 02:30:33.877 | El comando Firefox termina con resultado aprobado |
| 02:30:33.880 | Comienza el refresco completo; inventario Git |
| 02:30:34.599 | Git termina |
| 02:30:35.117 | Repositorio termina |
| 02:30:35.190 | Comienza inventario SQL compartido |
| **02:30:35.969** | **Edad observada 10.031 ms > límite 10.000 ms: STOP** |
| 02:30:36.014 | El refresco en curso se aborta por cierre de comunicación/contexto |
| 02:30:36.055 | Vigilante independiente registra cierre por STOP y PowerRequest liberado |

`preparation-failure.json` termina mostrando `Continuity lease rejected`. Es posterior al primer `INVENTORY_STALE` conservado en `storage-failure.json`: el STOP invalida correctamente el lease. No se presenta ese mensaje secundario como causa original.

La coordinación actual marca `inventory.reserved=true` durante Firefox y suspende sus refrescos periódicos. Al terminar, ejecuta `reserved=false` **antes** de esperar el refresco completo. La guarda vuelve a comprobar frescura mientras sigue vigente la muestra anterior: comenzó el refresco con **7.942 ms** de edad y se cruzaron los **10.000 ms** antes de poder publicar otra muestra completa. La reserva de capacidad de 48 MiB no concede una extensión de frescura temporal.

Los registros muestran heartbeats en ese intervalo y no registran una excepción de E/S en la muestra (`first_scan_exception=null`). No se reabren investigaciones históricas de Modern Standby, EPERM, ACL o consistencia del diario. La guarda actuó fail-closed: **no se aceptó un inventario incompleto o vencido**.

No se aplicó una corrección ni se prolongó ningún límite después del fallo. Queda pendiente resolver la coordinación Firefox/refresco en los componentes existentes y validarla antes de otra ejecución expresamente autorizada. No basta con aumentar los 10 segundos, ocultar la comprobación durante el refresco o cambiar el timestamp de la muestra anterior.

## Limpieza de credenciales y cierre

Solo se utilizaron los dos fixtures nuevos en 3322:

| Fixture | Migraciones | Usuarios | Pedidos | Ventas | Pagos | Cuentas SQL temporales vigentes |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| `nexora_test_174f2f41da8a6ee3` Local | 125 | 1 propietario ficticio | 0 | 0 | 0 | **0** |
| `nexora_test_6ce91cc4dc2cc51f` Cloud | 125 | 0 | 0 | 0 | 0 | **0** |

La revocación se ejecutó mediante el helper existente. Una comprobación posterior de solo lectura en 3322 confirmó manifiestos revocados y ausencia real de ambas cuentas en `mysql.user`. No se recrearon o extendieron cuentas/autorizaciones.

El frame final autenticado del vigilante confirma **`released=true`**, con razón `SUPERVISOR_CONTEXT_CLOSED`. Los PIDs propios y procesos con la identidad del contexto ya no están presentes; la consulta excluye su propio proceso de comprobación. Puertos **5470, 5468, 5218, 8038 y 5297** cerrados. No se detuvo ningún proceso desconocido ni la instancia compartida de laboratorio 3322.

Esto acredita el cierre ante fallo; no sustituye los criterios de apagado/reinicio y persistencia del integral, que siguen pendientes. La preparación conserva los dos fixtures, el estado Local, la CA y todas las evidencias. La continuidad documental registra **34 esquemas de esta serie: 32 previos + 2 nuevos**, sin inventariar nuevamente toda la instancia.

## Contabilidad sin descuentos

| Concepto | Bytes |
| --- | ---: |
| Piso histórico conservado | 3.604.447.232 |
| Último high-water válido antes de STOP | 117.067.776 |
| **Reserva fallida de esta ejecución, retenida íntegramente** | **419.430.400** |
| **Acumulado conservador autenticado tras retener** | **4.023.877.632** |
| Máximo global autorizado | 4.026.531.840 |
| **Saldo global no reservado** | **2.654.208** |
| Saldo reutilizable de la cuota cerrada | **0** |
| Espacio físico al verificar el cierre | 39.703.482.368 |

El fallo no fue presupuestario. La reserva de 400 MiB se mantiene completa aunque el último high-water observado fuera menor. No se resta su diferencia, la reserva anterior de 250 MiB ni ninguna reserva histórica. **400 MiB retenidos no equivalen a 400 MiB de archivos nuevos.** Evidencia de cierre y publicación WIP forman parte del alcance original ya incluido; no se admite otra preparación ni se carga una cuota nueva.

## Protección y continuidad

No se abrieron conexiones ni se realizaron escrituras en principal 3323, Louis Pizza, original 3318 o XAMPP. No se tocaron respaldos, esquemas históricos, operaciones del octavo intento, reloj, firewall, antivirus o configuración global Windows. El diario predecesor conserva su SHA y el cambio del usuario en B2 sigue intacto y fuera del commit.

Evidencias privadas del contexto: pruebas por slot, logs de migración, diario/checkpoints, `budget-read-diagnostics.jsonl`, `tls-directed-result.json`, `storage-failure.json`, `failure-timeline-sanitized.json`, `cleanup-verification.json`, `network-close-proof.json`, `final-result-sanitized.json`, frames de continuidad y recibo de publicación. No se publican claves, credenciales ni frames privados.

Se detiene la autorización de ejecución al fallar esta preparación. **No otra preparación, integral, alpha.6, cierre B4, B5, sincronización, autoridad productiva, offline de Louis Pizza o merge.** La siguiente intervención requiere autorización para una corrección dirigida de coordinación y una nueva admisión; no se ejecuta automáticamente usando contextos o cuotas cerrados.

# 6-B4 — Diagnóstico del rendimiento de preparación

Fecha: **01/01/2027**. Base **50be8ea**, rama `wip/offline-license-b4-0481`. Se conserva **0.48.0-alpha.5**, B4 abierto, **7/26 (26,92 %)**. Alcance: lecturas de fuentes y evidencias retenidas, cálculo y documentación; **cero SQL, procesos de preparación, migraciones, fixtures o Firefox nuevos**. Ninguna alternativa de este informe está implementada ni autorizada para ejecución.

## Conclusión

El límite total de **240 s del proceso Symfony de migraciones** terminó el migrador Local. `DDL_COMMUNICATION` es posterior a esa terminación. No hubo vencimiento del inventario: la última muestra tenía **66 ms**. Tampoco se agotó la reserva: high-water **73.351.168 bytes**.

Existe un aumento medible del coste de coordinación. Para **las mismas primeras 78 migraciones**, el tiempo entre solicitudes y confirmaciones pasa de **104,726 s a 189,692 s** frente al Local histórico `ba9c46c2`. De los **84,966 s adicionales**, **75,288 s (88,61 %)** corresponden a la confirmación posterior. El intervalo que contiene SQL, sondeo y trabajo PHP pasa solamente de **43,264 s a 43,723 s**. La evidencia no demuestra una regresión del motor SQL ni permite medir SQL puro.

Los cambios de refresco permanente y cadencia por parejas introdujeron trabajo legítimo que el timeout total preexistente no contempla. No se recomienda revertir esas garantías. La solución de menor alcance para terminar B4 es **A: componer los límites totales de infraestructura y admitir el recorrido completo con margen**, conservando los límites de seguridad. B y C son alternativas posteriores, sin ahorro demostrado todavía.

## Método y precisión

Se leyeron cuatro contextos cerrados y sus manifiestos, telemetría, observaciones, diarios y canales DDL. Los descriptores y solicitudes/respuestas se verificaron con el lector HMAC existente, identidad y correspondencia de solicitud. No se reabrió ninguno.

Hay dos clases de tiempos:

- **Telemetría medida:** `duration_ms` monotónico de inventarios, registros de checkpoints y excepción original.
- **Reconstrucción aproximada:** diferencias de `mtimeMs` entre archivos de solicitudes y respuestas. Su contenido está autenticado, pero el HMAC no autentica el timestamp del sistema de archivos. Las cifras se redondean y no equivalen a instrumentación interna PHP/SQL.

`operation_upper_ms` es respuesta `before` → solicitud `after`: incluye SQL y otras actividades del cliente. `before_wait_ms` y `after_wait_ms` incluyen descubrimiento, sondeo, inventario, comprobaciones, publicación y recepción; no son tiempo de CPU exclusivo del coordinador. No se suman los inventarios otra vez a esas esperas.

Evidencia derivada privada: `perf-diagnosis-edf83ed7/timing-analysis.json` y `units-timing.csv`, con las unidades individuales. El índice de hashes y la liquidación se conservan en el mismo contexto independiente. No contienen contraseñas, cookies ni secretos publicados.

## Desglose disponible de C

Contexto retenido: `9a227bcf-e768-484c-9008-df33422e9748`. Primer fallo: **02:58:47,389 Colombia**, `2027-01-01T07:58:47.389Z`. Cancelación secundaria del inventario **27 ms después**. Se mantiene la primera excepción y su clasificación.

| Tramo | Tiempo disponible | Interpretación y límite de la evidencia |
| --- | ---: | --- |
| Descriptor del migrador → `hello` | ≈26,941 s | Arranque, planificación, preámbulo PHP, autoload e inicialización Laravel agrupados; no pueden separarse retrospectivamente. |
| `hello` → respuesta | ≈0,106 s | Negociación inicial. |
| Creación de esquema/cuenta/grants, unidad `provider:create` | ≈0,597 s | Antes ≈0,280; operación ≈0,045; después ≈0,271. Está fuera del proceso migrador. No incluye todo el arranque del proveedor. |
| Instalación del repositorio de migraciones | ≈13,073 s | Antes ≈0,288; operación superior ≈11,194; después ≈1,592. No atribuir los 11,194 s íntegros al SQL. |
| Esperas `before`, 78 migraciones aprobadas | ≈35,900 s | Media ≈460 ms por migración. |
| Operación superior, mismas 78 | ≈43,723 s | Media ≈561 ms; máximo ≈2,656 s. SQL puro no disponible. |
| Esperas `after`, mismas 78 | ≈110,069 s | Media ≈1.411 ms; mediana ≈1.430 ms. |
| Total de esas 78 unidades | ≈189,692 s | Media ≈2,432 s; mediana ≈2,395 s; máximo ≈5,549 s. Excluye espacios entre unidades. |
| Espacios entre unidades completas, incluido repositorio | ≈8,396 s | ≈5,090 s después de instalar repositorio; ≈3,305 s entre/después de las 78 migraciones. Incluye trabajo de framework y sondeo. |
| Unidad siguiente, `create_loyalty_policies` | ≈2,136 s hasta respuesta STOP | No se contabiliza como migración aprobada. |
| Canal migrador `hello` → última respuesta | ≈213,865 s | No equivale al timeout del proceso, que comienza antes. |
| Checkpoints de las 78 migraciones | 190,843 s entre primero y último | 77 intervalos; media ≈2,478 s. Es una métrica diferente de la media por unidad anterior. |
| Lecturas presupuestarias PHP | 3 aceptadas; máximo 75,9369 ms | No hay cronómetro completo por lectura para repartirlas entre arranque/Laravel. No causaron este timeout. |

Las pequeñas diferencias al recomponer el total corresponden a fronteras distintas, sondeo y precisión de timestamps; no se rellenan con tiempos inventados. La excepción demuestra el límite de **240 s**, aunque la detección/terminación y sus registros aparezcan ligeramente después.

### Inventarios y espera cooperativa

Se conservan **326 observaciones completas**, 493 inventarios de grupos aprobados y un tramo de telemetría de **256,814 s**. Duraciones acumuladas de los inventarios de grupos:

| Grupo | Cantidad | Segundos acumulados |
| --- | ---: | ---: |
| Git | 44 | 3,761 |
| Repositorio | 43 | 20,239 |
| SQL compartido, medido como archivos | 40 | 36,898 |
| Contador de tarea | 40 | 0,208 |
| Recursos propios | 326 | 118,828 |
| **Total** | **493** | **179,933** |

Esto no es una partida adicional a los tiempos DDL: ocurre dentro y fuera de sus esperas. Las ventanas `measurement_started_at` → `inventory_at` suman **200,714 s**, incluyendo la envoltura de medición de los grupos. No miden la publicación posterior ni existe un cronómetro separado de serialización/escritura/fsync de cada checkpoint. El campo `at` se asigna antes de publicar; su diferencia cercana a cero frente a `inventory_at` **no demuestra publicación gratuita**.

Entre los recursos propios, **271 inventarios** completaron dos recorridos en **36,480 s**, mediana **137,104 ms**. Otros **55** requirieron más parejas y acumularon **82,347 s**, mediana **1.389,910 ms**, máximo **3.801,973 ms**. Son el **69,30 %** de la duración de ese grupo. El algoritmo conserva esperas cooperativas entre parejas dentro de los 5 s; C no persistió `retry_wait_ms` ni cada frontera de espera. Por ello no se atribuyen arbitrariamente los 82,347 s enteros a dormir, ni se separa escaneo de espera sin evidencia.

## Comparación histórica y cambio introducido

`migration_seconds` incluye la ejecución del hijo **y la finalización posterior del proveedor/revocación DDL**; no es SQL puro. Los cinco slots siguientes sí completaron 125 migraciones:

| Contexto cerrado | Slot | `migration_seconds` | Coste de las mismas primeras 78 unidades | Espera posterior, mismas 78 |
| --- | --- | ---: | ---: | ---: |
| `544c8c1e` | Local | 184,104 s | ≈94,709 s | ≈32,533 s |
| `544c8c1e` | Cloud | 172,181 s | ≈104,081 s | ≈37,812 s |
| `631e043f` | Local | 183,691 s | ≈115,486 s | ≈42,360 s |
| `ba9c46c2` | Local | 207,314 s | ≈104,726 s | ≈34,781 s |
| `ba9c46c2` | Cloud | 193,846 s | ≈113,749 s | ≈36,403 s |
| **C `9a227bcf`** | **Local parcial** | **hijo detenido a 240 s** | **≈189,692 s** | **≈110,069 s** |

La revisión de fuentes `dff47ca..50be8ea` identifica:

1. `b4-safe-point-ddl.mjs` dejó de utilizar `reserved` para suspender refrescos mientras hay DDL activo. La reserva conserva exclusivamente capacidad.
2. `b4-safe-point-supervisor.mjs` mantiene los refrescos periódicos incluso durante esas operaciones. Debe conservarse para evitar muestras vencidas.
3. `b4-safe-point-inventory.mjs` exige parejas consecutivas y agrega espera cooperativa **entre** parejas. En C hubo 55 inventarios propios con rescaneo, frente a cinco en todo el contexto `ba9c46c2`; sus medianas medidas son coherentes con el nuevo coste.
4. `SafePointDdlCoordinator.tick()` ya exigía `refresh(Date.now())` antes de responder tanto a `before` como a `after`. Un refresco periódico iniciado antes de esa frontera puede requerir otro completo. Esa exigencia causal no es nueva, pero ahora convive con refrescos permanentes y esperas por parejas.

Queda demostrado **dónde aumenta el tiempo**, y las fuentes explican el mecanismo que puede introducirlo. No existe una comparación experimental que aísle el porcentaje de cada modificación frente a carga del equipo o cantidad de archivos. No se presenta esa atribución parcial como causa única medida. No se vuelve a investigar Firefox, ACL, EPERM, reloj ni suspensión.

## Límites temporales y compatibilidad

| Límite actual | Fuente | Evaluación |
| --- | --- | --- |
| Migrador completo: **240 s por slot** | `scripts/lib/B4Attempt10Fixtures.php:99` | Incluye arranque y todas las unidades. Insuficiente para el ritmo medido actual. |
| Preparación completa: **900 s** | `b4-continuity-lease.mjs`, `B4ContinuityLease.php`, `b4-continuity-lease.ps1` | No sólo DDL: también verificación, instalación, TLS/Firefox y sellado. Dos migradores de 480 s ya superarían este techo. No sirve cambiar sólo 240. |
| Evaluador integral hijo: **1.500 s** | `B4Attempt10Fixtures.php:213` | Límite total de infraestructura, separado de autoridad financiera. |
| Supervisor integral: **1.500 s** | Mismos tres consumidores de lease | Empieza antes del hijo, incluye admisión, revocación y drenaje: no contiene íntegramente la ventana máxima del hijo. Riesgo preventivo, no causa de C. |
| Unidad/respuesta DDL: **20 s** | `b4-ddl-coordinator.mjs`, `B4DdlClient.php` | La ventana activa comienza tras el permiso; incluye operación y confirmación posterior. No hay evidencia de agotamiento unitario. **Conservar.** |
| Inventario completo: **5.000 ms**, hasta ocho recorridos | `b4-safe-point-inventory.mjs` | Límite de medición, no del migrador. **Conservar.** |
| Frescura: **10.000 ms**, monitor **100 ms**, refresco periódico **500 ms** | `b4-safe-point-supervisor.mjs` | Independientes del tiempo total; **conservar**. |
| Lectura conjunta Node/PHP: **4 intentos / 500 ms** | Lectores presupuestarios vigentes | **Conservar** HMAC/revisión/digest/high-water y rechazo de pares incoherentes. |
| Heartbeat/continuidad: **5.000 ms** | Lease Node/PHP/PowerShell | No es la duración total del supervisor. **Conservar.** |
| Reloj: **5 s** de tolerancia | Guardas B3 existentes | **Conservar**, sin alterar Windows ni timestamps. |
| Autorización financiera CLI/testing: **900 s** | `OfflineOperationalContext::forTest`, `hrtime` | Sólo autoridad experimental. No se extiende al ampliar duración del arnés. |
| Contrato ficticio integrado: **600 s** | `CloudCommercialExchangeTest.php:38` | Nace durante el integral, después de preparar los esquemas. Debe seguir venciendo naturalmente. |
| Helper financiero: **720 s** | `LocalCommercialRuntimeTest.php:73`, `lab-financial.mjs/php` | Incluye vencimiento natural y obligaciones; exige comenzar con licencia activa y remanente ≤600 s. **Conservar.** |
| Intercambio Cloud: **1.200 s por espera integrada**; Local: **240 s** por lectura | Tests Cloud/Local existentes | Dos navegadores Local de hasta240 s más helper720 suman1200 sin otros pasos. Riesgo preventivo de la espera Cloud de revocación. Admitir con presupuesto temporal residual, no extender derechos. |
| Navegador Local: **240 s por proceso**; otros helpers: **150 s** | `LocalCommercialRuntimeTest.php:73` | Son máximos por componente; no se pueden sumar todos como si fueran simultáneos ni usar como autorización más larga. |
| HTTP Cloud PHP: **45 s por solicitud** | `lab-cloud-server.mjs` | No es el timeout de migraciones. No hay evidencia para cambiarlo. |
| Filtros: **20 s**; TLS: reintento de CA **15 s**, más lanzamiento/navegación/cierre | Preparador / `lab-tls-check.mjs` | El bucle de15 s no limita todo Firefox. Actualmente el comando TLS/install no tiene un techo total explícito propio; manda el supervisor exterior. |

El otro `setTimeout(240)` de `scripts/evaluate-sql.php` pertenece al camino ordinario de creación; B4 preparado toma el camino `B4Attempt10Fixtures` y `--migrate-stage`. No se propone modificar el runner SQL general para resolver este caso aislado.

## Alternativas, sin implementación

Las duraciones de trabajo y costes futuros siguientes son **estimaciones de planificación**, no pruebas ejecutadas.

| Alternativa | Complejidad / trabajo estimado | Riesgo y duración | Presupuesto y reutilización |
| --- | --- | --- | --- |
| **A. Límites totales coherentes** | Baja-media; aproximadamente medio a un día para cambios acotados y tests de contratos sin SQL. | Conserva íntegro el algoritmo aprobado. Proyección central del hijo ≈354 s por slot; no promete eliminar el coste de coordinación. | **440 MiB completos**, incluyendo corrección y margen, desglosados abajo. Soluciona la desalineación del arnés sin otro sistema. |
| **B. Evitar coordinación redundante** | Media-alta; aproximadamente uno a dos días, con pruebas de causalidad/concurrencia. | Fusionar sólo solicitudes cuya medición completa comenzó después de su frontera causal. No reutilizar simplemente una muestra de menos de10 s ni suspender inventarios durante DDL. Ahorro no medido; puede introducir otra carrera. | Más pruebas/mediciones que A; reservar adicionalmente una cota por validar de8–24 MiB si se eligiera. Reutilizable, pero no necesario antes de terminar B4. |
| **C. Semilla migrada inmutable** | Alta; aproximadamente dos a tres días más validación SQL autorizada. | Crear una semilla sin actores, identidades, sesiones, grants ni claves, sellar versión/hash de125 migraciones y restaurar en esquemas nuevos con credenciales/identidad propias. No reabrir un fixture cerrado como semilla. Restauración, FK, DML y aislamiento necesitan evidencia real. No produce los128 checkpoints DDL actualmente exigidos por slot: requiere demostrar y autorizar equivalencia de aceptación antes de cambiar ese contrato. | Además del recorrido base, previsión preliminar48–96 MiB para semilla/exportación/restauración y evidencia, aún no acreditada. Evita repetir250 migraciones en el futuro; no existe tiempo de restauración medido para prometer una duración. |

### Recomendación concreta: A, acotada al laboratorio

No modificar nada en esta tarea. Para una futura autorización, proponer conjuntamente:

1. Migrador B4 **240 → 480 s**. La extrapolación `240 + 47 × 2,432` da **≈354,3 s** para completar, no una garantía.480 s deja unos126 s de margen. Cada unidad sigue limitada a20 s.
2. Lease total de preparación **900 → 1.800 s**, en **los tres validadores/emisores Node, PHP y PowerShell a la vez**, con perfil y sello nuevos. Ningún contexto cerrado se prolonga.
3. Mantener hijo integral **1.500 s**; permitir al lease exterior **1.800 s** para admitir, ejecutar y drenar. Distribución propuesta:120 s admisión +1500 hijo +150 cierre =1770 s. No confundirlo con autoridad900 s.
4. Acotar los comandos existentes con el tiempo residual de su fase, sin crear otro supervisor. En preparación, envolvente propuesta:960 s para ambos hijos;150 s para creación/verificaciones/DML/contratos/propietario;180 s instalación sin copiar código;360 s para dos procesos TLS;30 s filtros/sello;90 s drenaje. **1.770 s**, con30 s restantes. Son asignaciones máximas propuestas; no mediciones de esos pasos aún pendientes. Si una etapa no cabe, fallar antes de iniciar otra.
5. Revisar la espera Cloud de revocación contra el **deadline residual del hijo integral**; su actual1200 s no contiene todos los máximos de consumidores. Compartir ese deadline, máximo1500 s, sin aumentar permisos, vigencia600, helper720 ni autoridad900. Antes del helper, verificar licencia activa y tiempo residual suficiente para remanente contractual más finalización/drenaje. No renovar una autorización para que la prueba pase.
6. Tests ligeros de compatibilidad Node/PHP/PowerShell y presupuestos temporales, incluidos STOP, vencimiento del padre y conservación del error original. Reutilizar A/B, Firefox nativo, artefacto10139 y evidencias vigentes. No repetirlos ni ejecutar una preparación para ajustar estas constantes.

Duración esperada de planificación: **14–20 min de preparación**, **15–22 min de integral**, **29–42 min total**. Sólo el tramo de migraciones dispone de extrapolación medida; instalación, paneles MFA, comandos y cierre completos siguen sin benchmark conjunto. Techos propuestos:30 min de preparación +30 min de supervisor integral. Un techo más amplio no garantiza aceptación: frescura, inventarios, licencia, MFA, TLS o finanzas siguen pudiendo detenerla.

## Previsión completa de la siguiente aceptación

Coste **futuro adicional**, separado de esta revisión y de todas las reservas históricas. Reutiliza el modelo documentado de400 MiB, sin descontar sus partidas; no suma dos veces la reserva DDL temporal de96 MiB a la persistencia final.

| Partida futura | MiB |
| --- | ---: |
| Dos esquemas nuevos,24 cada uno | 48 |
| Crecimiento compartido del motor y evaluación | 48 |
| DDL,250 migraciones, checkpoints y logs | 24 |
| Diarios/generaciones Node/PHP:8 anteriores +8 por duración mayor | 16 |
| Vinculación de perfil y prerrequisitos | 2 |
| Copia adicional de artefacto/binarios | 0 |
| Estado/configuración/identidad/APP_KEY/cachés | 8 |
| CA/TLS/DPAPI propios | 1 |
| Dos perfiles Firefox de preparación,48 cada uno | 96 |
| Tres admisiones de crecimiento de interfaz,30 cada una | 90 |
| Archivos runtime Local/Cloud | 8 |
| Finanzas ficticias adicionales | 8 |
| Evidencias y capturas | 8 |
| Drenaje y revocaciones | 2 |
| Publicación final | 2 |
| **Persistencia prevista** | **361** |
| Corrección A, tests dirigidos y su documentación | 8 |
| Reserva común de seguridad | 20 |
| Admisión/preparación | 2 |
| **Modelo antes de margen** | **391** |
| **Margen prudente incluido** | **49** |
| **Única previsión completa recomendada** | **440 = 461.373.440 bytes** |

Pico presupuestario por fases: DDL aproximadamente264 MiB incluyendo reserva96; tercera admisión de interfaz aproximadamente379 MiB; persistencia/corrección/reservas comunes391 MiB. La previsión440 cubre el máximo y49 de margen, no la suma de picos. El crecimiento de diarios observado (~878 bytes/s del worker de C) proyecta ~1,58 MB para1800 s, inferior al límite individual4 MiB; éste **no se amplía** y seguirá rechazando un exceso. La partida16 MiB incluye otros registros/generaciones y no autoriza diarios individuales mayores.

## Cuota de esta revisión y viabilidad posterior

Se utiliza **TaskBudget existente**, admisión independiente de8 MiB encadenada al header y SHA256 del diario de C cerrado. No se reutilizan saldos cerrados ni se altera el contador.

| Concepto | Bytes |
| --- | ---: |
| Acumulado histórico inicial, incluidas reservas fallidas | 4.965.498.880 |
| Máximo autorizado para esta revisión | 8.388.608 |
| Cargo conservador de revisión y publicación | **6.291.456 (6 MiB)** |
| Acumulado al liquidarla | **4.971.790.336** |
| Máximo global vigente | **5.368.709.120** |
| Saldo global verificable | **396.918.784** |
| Próxima aceptación completa propuesta | **461.373.440** |
| **Déficit exacto de la propuesta** | **64.454.656** |
| **Nuevo máximo mínimo aritmético necesario** | **5.433.163.776** |

Los6 MiB cubren evidencias/análisis, modificaciones documentales, publicación y margen; no representan consumo físico exacto. La medición de cierre y el comprobante autenticado privados justifican la liquidación. Los2 MiB no utilizados de esta tarea se cierran, no se convierten en saldo reutilizable de su lease. El espacio físico inicial fue **38.949.720.064 bytes (≈36,28 GiB)**; la muestra previa al cierre es **38.709.620.736 bytes (?36,05 GiB)**. No equivale a saldo del contador. Se mantienen pisos9 GiB al inicio y8 durante cualquier futura ejecución.

**La siguiente aceptación no está admitida**: requiere autorización de cambios A, nuevo contexto/fixtures/cuentas/ACL limitadas necesarias y una cuota completa compatible con ese déficit. No se concede en este documento. El margen49 MiB ya está incluido en440; no se solicita otra reserva oculta. La implementación futura deberá verificar la previsión y sus fuentes antes de reservar, no ajustar límites automáticamente.

## Riesgos restantes y conservación

La variabilidad de inventarios con DDL activo y mayor cantidad de archivos continúa existiendo. No hay medición del recorrido Cloud/Local completo con esta cadencia, ni aceptación operativa final de separación código/estado. Los paneles reales, MFA, recepción/renovación, Cloud detenido, vencimiento, finanzas CLI/testing, revocación/acuses, liberación de presupuesto y reinicio conservan todos sus criterios pendientes. Una proyección temporal no los sustituye.

Se revisaron archivos, contratos y evidencias; **no se ejecutaron nuevas pruebas funcionales** ni las suites aprobadas. Se comprobaron coherencia aritmética, autenticidad/correspondencia de canales conservados, inventario de resultados y estado Git. No se cambia código operativo ni límites. Se conservan35 esquemas y todas sus evidencias; principal3323, Louis Pizza, XAMPP, original3318, respaldos y operaciones del octavo intento no intervenidos. B2 del usuario conserva SHA256 `9bbb679adf77a25711aac9e2b9bc913697a6939c46cf4914d075aab6217f7e86` y se excluye del commit.

Integral10 sigue sin ejecutarse. No alpha.6, cierre B4, B5, sincronización, autoridad productiva ni merge con main. Se publica únicamente documentación WIP y se espera autorización expresa para implementar/ejecutar la propuesta.

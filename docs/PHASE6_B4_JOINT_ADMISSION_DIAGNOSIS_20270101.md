# 6-B4: diagnóstico de admisión conjunta, sin SQL

01/01/2027. Base `96d12508f32706fc88808fedcd749922c3999cd1`, rama `wip/offline-license-b4-0481`. **0.48.0-alpha.5; B4 abierto; 7/26 (26,92 %).**

## Conclusión y alcance de la corrección

**No puede demostrarse el primer predicado falso de la llamada histórica.** Sus operandos no se registraron. El último checkpoint autenticado no equivale necesariamente al checkpoint leído por esa llamada. No se declara agotamiento, carrera observada ni fallo del disco.

La modificación es **exclusivamente diagnóstica**: conserva los seis predicados, su orden y la decisión de admisión. Registra el primer predicado rechazado, sus operandos y la generación efectivamente leída, sin releer el diario para construir el error. El lector añade los identificadores de generación del checkpoint que ya había leído. No hay reintentos nuevos ni aceptación de medidas inferiores; no se modifican reservas, HMAC, límites, high-water o guardas.

Se confirma mediante reproducción sintética que una muestra inferior al observado del diario provoca el mismo mensaje aunque exista capacidad suficiente. Es una explicación posible; **no recupera el par perdido ni demuestra la causa histórica**.

## Reconstrucción autenticada

Se verificaron el hash de cabecera, la identidad de clave, el HMAC de cada entrada, la cadena de revisiones/digests y las invariantes de todo el diario anterior. También se verificaron el HMAC del checkpoint retenido, la igualdad de su contenido con el payload firmado y su identidad respecto al contexto conservado. El nuevo contador enlaza por hash la cabecera y el diario final del predecesor; no los modifica.

| Elemento retenido | Valor |
| --- | ---: |
| Piso histórico de aquella autorización | 4.971.790.336 bytes |
| Cuota conjunta de aquella autorización | 478.150.656 bytes |
| Máximo global vigente | 5.637.144.576 bytes |
| Reserva de integración | 461.373.440 bytes |
| Último checkpoint, contador propio de muestras | 930 |
| Revisión del diario referenciada por ese checkpoint | 933 |
| Medida y observado de la reserva en esa revisión | 133.361.664 bytes |
| Comprometido conjunto en esa revisión | 478.150.656 bytes |
| Disponible para NUEVAS reservas conjuntas | 0 bytes |
| Capacidad de la reserva existente sobre esa medida | 328.011.776 bytes |
| Forecast de la llamada TLS | 20.971.520 bytes |
| Margen de esa pareja retenida después del forecast | 307.040.256 bytes |
| Previsión exterior del componente | 50.331.648 bytes |

**930 y 933 son contadores diferentes**: uno cuenta checkpoints y el otro eventos del diario conjunto. Esa diferencia numérica no demuestra incoherencia. Tampoco `task_available=0` demuestra agotamiento de la reserva existente: expresa capacidad conjunta aún no comprometida. `TaskBudget.admit` no exige que ese campo sea positivo.

El diario conserva esta secuencia, con HMAC/cadena válidos:

| Revisión conjunta | Acción | Observado de integración, bytes |
| ---: | --- | ---: |
| 928 | observe | 133.283.840 |
| 929 | observe | 133.300.224 |
| 930 | observe | 133.308.416 |
| 931 | observe | 133.332.992 |
| 932 | observe | 133.345.280 |
| 933 | observe | 133.361.664 |
| 934 | retain: reserva cerrada y retenida íntegramente | 461.373.440 |
| 935 | settle del trabajo temporal: 12.582.912 bytes | integración permanece cerrada |

Orden del publicador: inventario completo → cálculo del high-water → `TaskBudget.observe` persistido bajo lock → sello del checkpoint con revisión/digest/HMAC de esa lectura → publicación del checkpoint y diario de muestras. El consumidor Node lee primero el checkpoint y luego abre/verifica el diario en `admit`; no son una lectura atómica conjunta.

El checkpoint final tiene fecha `2027-01-01T23:47:49.540Z`; la primera guarda persistida, `23:47:49.693Z`, es 153 ms posterior. La cadena de la excepción es `lab-tls-check.mjs:26 → b4Budget → attempt10Budget → readSafePointBudget → TaskBudget.admit`. El componente todavía no había creado HTTPS ni Firefox. El preparador envolvió después el error y conservó el cierre/revocación documentados previamente.

Los eventos del contador no tienen timestamp individual; no se almacenaron los argumentos de la llamada fallida ni su revisión leída. La revisión 934 demuestra una retención posterior en la cadena, pero **no permite inventar qué revisión vio esa llamada**. La última muestra válida acredita su propia coherencia, no la coherencia de otra lectura no conservada. La clasificación genérica `storage_measurement_error` tampoco identifica un fallo del sistema de archivos.

## Predicados y diagnóstico nuevo

Se conserva este orden exacto:

1. `lease_missing`: reserva inexistente.
2. `lease_closed`: reserva cerrada.
3. `forecast_invalid`: forecast distinto de entero seguro no negativo.
4. `measurement_invalid`: medida distinta de entero seguro no negativo.
5. `measurement_below_high_water`: `measured < observed`.
6. `lease_capacity_exceeded`: `measured + forecast > maximum`.

El error mantiene su mensaje y añade código `TASK_BUDGET_ADMISSION`. Los campos permitidos son: predicado, identificador acotado de reserva, operandos numéricos, capacidades restantes, estado de cierre, revisión/digest del diario, hash de cabecera y totales del contador. El lector adjunta secuencia/revisión/digest del checkpoint, edad e igualdad de identidad. Se conserva la primera excepción con el mecanismo existente `recordFirstStorageFault`; no se crea otro supervisor ni contador.

No se incluyen claves, frames completos, cookies, credenciales ni rutas privadas. Valores no válidos para diagnóstico se sustituyen por `null`. Los errores de autenticación del diario siguen fallando antes de `admit`; no se convierten en una aceptación ni en un rechazo presupuestario inventado.

## Reproducción dirigida

`node scripts/test-b4-joint-admission.mjs`, dentro de la nueva tarea privada autorizada: **18 comprobaciones aprobadas**, incluida una matriz de **432 decisiones** idénticas a la expresión original. Sólo archivos sintéticos nuevos, claves efímeras y procesos Node propios; ninguna cuenta, esquema, navegador o servidor.

- Checkpoint/diario coherentes; publicación nueva aceptada.
- Revisión antigua con observado igual: no es por sí misma un predicado de `admit`.
- Observado avanzado por otro proceso: rechazo acotado con los operandos exactos, conservando el high-water.
- Reserva cerrada/inexistente, entradas inválidas y capacidad excedida.
- Reservas simultáneas reales en archivos: sólo una consigue el cupo; sin sobreasignación.
- Identidad/contexto/cabecera incorrectos, HMAC de diario alterado y digest predecesor incorrecto rechazados.
- Verificador HMAC existente rechaza un checkpoint alterado.
- STOP y canal de supervisor ausente rechazados por la guarda de continuidad existente.
- Primera excepción preservada; diagnóstico sin clave/ruta ni objetos arbitrarios.

**Limitación caracterizada, no protección aprobada:** el lector Node de esta ruta no exige igualdad de revisión/digest checkpoint–diario ni invoca automáticamente el verificador del frame del checkpoint. Una prueba confirma ese comportamiento actual. La verificación criptográfica offline de la evidencia y el test del verificador no equivalen a que el consumidor Node lo aplique. PHP dispone del lector conjunto acotado previo. No se modifica esa diferencia porque no está demostrada como causa de la excepción histórica y la autorización ordena cambiar sólo el diagnóstico cuando falte esa prueba. Requiere resolución explícita antes de otra aceptación; no se afirma preparación lista.

Se conservan la primera ejecución de 16 casos y la final de 18, repetida únicamente por el ajuste de privacidad del diagnóstico y sus casos nuevos. No se repiten las suites históricas de coordinación, lector PHP, Firefox, hashes del artefacto, SQL o perfil temporal. La incorporación de diagnóstico cambia los hashes de dos fuentes: los sellos de una aceptación futura deberán corresponder a esas fuentes sin editar las evidencias originales.

## Contador, almacenamiento y cierre

| Concepto | Bytes |
| --- | ---: |
| Histórico anterior íntegro | 5.445.746.688 |
| Máximo de esta nueva tarea dirigida | 8.388.608 |
| Cargo conservador de esta tarea y publicación | **6.291.456 (6 MiB)** |
| **Acumulado conservador tras liquidación** | **5.452.038.144** |
| Máximo global inalterado | 5.637.144.576 |
| **Saldo global** | **185.106.432** |
| Cuota propia cerrada no utilizada, no reutilizable | 2.097.152 |

El cargo conservador incluye archivos de evidencia, fuentes/continuidad, publicación y cierre; no representa crecimiento físico exacto. La cota previa a publicación fue 4.845.568 bytes contando la asignación completa de los archivos de repositorio afectados, evidencia privada y reservas de publicación/cierre. La evidencia final privada actualiza esa cota antes de liquidar. Se conservan todas las reservas históricas; ninguna liberación externa reduce el contador.

Espacio físico inicial **39.884.267.520 bytes (≈37,15 GiB)**; muestra previa a documentación/publicación **39.845.765.120 bytes (≈37,11 GiB)**. El cierre registra otra medición privada. La variación global no se atribuye a este trabajo sin evidencia. Ambos valores superan los pisos 9/8 GiB y no aumentan el saldo presupuestario.

## Previsión de aceptación final, NO admitida

Se conserva la cota anterior de **440 MiB = 461.373.440 bytes** para un recorrido nuevo completo, sin reutilizar fixtures cerrados ni sus reservas. Componentes futuros: esquemas nuevos48 MiB; crecimiento compartido48; DDL/checkpoints24; diarios/generaciones16; vinculación2; estado8; CA/TLS1; perfiles Firefox96; crecimiento de interfaces90; runtime8; finanzas8; evidencias8; drenaje2; publicación2; corrección/tests prevista8; reserva común20; admisión2; margen49. **Total440 MiB.** Reutilización del artefacto: cero copia adicional. Reserva DDL96 MiB temporal incluida en el modelo por fases, no sumada otra vez a la persistencia.

No es una medición nueva ni garantía de que el recorrido termine: es la previsión conservadora existente, con la limitación Node pendiente. Una futura corrección no debe duplicar su partida de8 MiB ni usar esta tarea ya liquidada como permiso operativo.

Con el saldo final185.106.432 bytes, esa previsión tiene **déficit276.267.008 bytes**. El mínimo global aritmético sería **5.913.411.584 bytes**, con el margen49 MiB ya dentro de440. **No se amplía ni propone ejecutar automáticamente esa cuota.** Primero corresponde decidir la corrección del consumidor Node y revalidar sólo sus dependencias afectadas; después, autorización explícita para la siguiente aceptación con sellos nuevos. No se admite preparación ni integral10 en esta tarea.

37 fixtures históricos, operaciones del octavo intento y evidencias permanecen conservados. No se intervienen3323, Louis Pizza, XAMPP,3318, respaldos, ACL, reloj o configuración Windows. B2 del usuario conserva su hash y se excluye del commit. Sin limpieza, SQL, migraciones, Firefox, finanzas, alpha.6, cierre B4, B5, sincronización o merge con main.

# Parejas: Firefox aceptado y admisión C bloqueada

1 de enero de 2027. Base `c9d46c8`, rama `wip/offline-license-b4-0481`. **A y B aprobadas. C no admitida: el instalador exige modificar ACL, operación expresamente prohibida en esta autorización.** Se conserva `0.48.0-alpha.5`, B4 abierto, 7/26 (26,92 %).

## A — parejas completas

`fullInventory` ejecuta hasta cuatro parejas. No añade esperas dentro de cada pareja; solo espera cooperativamente entre ellas, descontando del plazo restante el coste máximo observado de los recorridos pendientes. Una pareja nueva reinicia únicamente la comparación de firmas: conserva diferencias entre todos los recorridos, identidades, asignaciones y picos. No acepta coincidencias que atraviesen una espera.

Se mantienen ocho recorridos, inventario de cinco segundos, frescura de diez segundos, monitor de 100 ms, lectura conjunta de cuatro intentos/500 ms, HMAC/revisión/digest, high-water, STOP, reloj de cinco segundos y fail-closed. Ningún archivo mutable queda excluido; no se cambian timestamps, preferencias normales de Firefox ni configuraciones Windows.

**13 pruebas dirigidas aprobadas**: inicialización intensiva; cambios entre parejas; cambios dentro de parejas; ventana breve estable; aparición/desaparición de SQLite/WAL/SHM; sustitución de identidad de `prefs.js` con igual asignación; mutación permanente; pareja final lenta; STOP; pérdida de comunicación de un hijo real; vencimiento; checkpoint real Node/PHP y drenaje; cancelación de inventario pendiente durante espera. Las diferencias del intento anterior quedan vinculadas mediante SHA256 y rutas representativas. Las mutaciones y latencias controladas son pruebas de componente, no aceptación de navegador.

Además aprobaron **4 comprobaciones del perfil nativo estricto** y sintaxis Node/PHP. Se reutilizan las evidencias aplicables de compresión, lectores, artefacto y contratos; no se repiten suites generales ni los 10.139 hashes.

Cuota A: 32 MiB. Asignación medida 487.424 bytes, fuentes 98.304 bytes, margen documental/publicación 4 MiB. Liquidación conservadora **12 MiB**, mediante el contador existente. Los 20 MiB no usados quedan cerrados, no reutilizables.

## B — única prueba nativa aprobada

Contexto `c1be7530-b254-49a6-a8cd-7a3c5a851949`; Firefox **159.0** real, perfil/identidad/CA nuevos y AC Online. HTTPS con CA explícita aceptado; CA ajena rechazada dentro del navegador, sin desactivar TLS ni instalar confianza global.

Las escrituras en localStorage e IndexedDB se cuentan **después** de completar la transacción y comprobar la lectura posterior. Cada hito se conserva en un archivo individual HMAC vinculado a contexto, secuencia y digest anterior. Se verificaron **77 recibos encadenados**, incluyendo identidad/CA/AC, inventario previo, admisión, contexto utilizable, rechazo/aceptación TLS, lectores, escrituras, actividad superior a diez segundos, refresco posterior y drenaje.

| Medición real | Resultado |
| --- | ---: |
| Actividad funcional completada | **12.679,6566 ms** |
| Escrituras y lecturas posteriores completadas | **12** |
| Checkpoints completos, total / navegador activo | **32 / 22** |
| Inventarios de grupos completos, total / navegador activo | **40 / 27** |
| Edad máxima del checkpoint, también durante navegador | **4.097 ms** |
| Inventario más lento / máximo de recorridos | **3.747,2155 ms / 8** |
| Lecturas Node / PHP | **17 / 6** |
| Mayor duración PHP, un intento | **54,0087 ms** |
| Pico medido del perfil | **36.491.264 bytes** |
| Cambios de perfil observados | **111 apariciones / 88 modificaciones**, agregados |
| High-water final | **70.131.712 bytes** |
| Refresco posterior | **Checkpoint 32, aprobado** |

Los inventarios Git/repositorio siguen siendo completos y medidos; los archivos comprimidos solo almacenan evidencia sin pérdida. Huella nueva: 282.624 bytes, incluyendo los compromisos de ambos grupos. No se compara la reducción del número de archivos Git con un ahorro causado por esta tarea: no se ejecutó limpieza ni compactación Git.

Cierre confirmado: navegador y dos servidores HTTPS cerrados, PowerRequest liberado, ninguna reserva de operación o inventario pendiente, ninguna excepción secundaria. Consulta posterior por PIDs y raíz exacta: **cero procesos propios restantes**. No hubo segundo lanzamiento.

B se liquidó en **80 MiB**, por encima del high-water final más 6 MiB de cierre/publicación; raíz medida 34.820.096 bytes. Los 48 MiB restantes se cerraron por `settle`. No se descuenta ninguna reserva fallida histórica.

## C — presupuesto viable; condición de seguridad incumplida

La previsión completa anterior de **400 MiB** se conserva: incluye ambos esquemas, DDL/checkpoints, estado, CA, perfiles Firefox, crecimientos operativos, finanzas, evidencias, drenaje y publicación. B confirmó perfiles dentro de sus reservas existentes; sus gastos independientes no se vuelven a sumar a C. El máximo autorizado de **440 MiB** deja 40 MiB adicionales de margen. El saldo global permite admitir esa cifra y el techo conjunto A+B+C sería **532 MiB**, inferior a 600 MiB.

**No se admitió C ni se inició SQL**, porque sus puntos de entrada actuales exigen:

- `scripts/b4-attempt10-prepare.mjs:187`: `icacls` sobre el nuevo directorio de contexto.
- `local-server/install.mjs:106`: `icacls` sobre la nueva instalación Local, antes de escribir configuración y credenciales.

Comprobación estrictamente de lectura de las reglas heredables existentes:

| Padre | Reglas | Herencia privada suficiente, usuario actual + SYSTEM |
| --- | ---: | --- |
| `.runtime` | 8 | **No** |
| `.runtime/local-server` | 8 | **No** |
| `.runtime/b4-final-20261226/supervision` | 2 | Sí |

Omitir esas llamadas dejaría de acreditar el aislamiento privado exigido. Ejecutarlas incumpliría la prohibición de modificar ACL. No se hizo ninguna de las dos cosas. Tampoco se cambiaron rutas o contratos para eludir el bloqueo, se reabrieron contextos, se emitieron sellos integrales ni se consumió el marcador 10.

Para continuar hace falta una decisión explícita, no otra prueba Firefox:

1. **Opción de menor cambio:** autorizar exclusivamente las ACL privadas exigidas sobre los directorios **nuevos y registrados** del contexto C y de la instalación Local, verificando sus rutas y no existencia antes de crearlos. Sin tocar padres, artefactos históricos, otras instalaciones ni permisos globales.
2. Alternativa: autorizar la adaptación de los contratos de rutas para heredar de un padre privado ya existente, con pruebas dirigidas de identidad y límites antes de SQL. Es un cambio mayor; no está implementado.

La primera mantiene el instalador actual; la segunda exige modificar y revalidar las guardas de rutas. Ninguna supone relajar la seguridad. La preparación, DDL SQL real actualizado, MFA/Cloud/Local, continuidad financiera y el integral 10 siguen pendientes. La aceptación nativa de B no los sustituye.

## Contador y protección

| Concepto | Bytes |
| --- | ---: |
| Piso histórico íntegro | 4.407.656.448 |
| Cargo A, liquidado | 12.582.912 |
| Cargo B, liquidado | 83.886.080 |
| **Cargo de esta autorización** | **96.468.992** |
| **Acumulado conservador** | **4.504.125.440** |
| Máximo global | 5.368.709.120 |
| **Saldo global** | **864.583.680** |
| Reservas/cuotas C admitidas | **0** |

Las cabeceras y diarios nuevos enlazan al predecesor cerrado mediante SHA256 y conservan todas las reservas históricas. No se reinicia el contador ni se reutilizan cuotas cerradas. Los márgenes de documentación/publicación pertenecen a A/B; no hay cargo adicional C.

Espacio físico en la comprobación de cierre: **38.978.998.272 bytes**, independiente del saldo. Cero conexiones SQL, migraciones, fixtures SQL, copias de paquete, limpiezas, cambios ACL o globales Windows. Principal 3323, Louis Pizza, XAMPP, original 3318, respaldos, operaciones anteriores y 34 esquemas no intervenidos. B2 conserva SHA256 `9bbb679adf77a25711aac9e2b9bc913697a6939c46cf4914d075aab6217f7e86` y queda fuera del commit.

Evidencias privadas en `pairs-A-ff3ddd10` y `pairs-B-34d24ad9`: pruebas, liquidaciones autenticadas, contexto, inventarios, 77 hitos HMAC, `native-result.json`, cierre, consulta de procesos y `stage-C-prerequisites.json`. Sin claves privadas o tokens en el informe público. Se publica WIP, no alpha.6 ni cierre B4. Sin B5, sincronización, autoridad productiva o merge.

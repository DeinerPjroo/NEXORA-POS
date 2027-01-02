# 6-B4: verificación conjunta Node, dirigida y sin SQL

01/01/2027. Base `e158f1d4f474b2fee253beb7c2447b115bcd3cc1`, rama `wip/offline-license-b4-0481`. **0.48.0-alpha.5; B4 abierto; 7/26 (26,92 %).**

## Resultado

Se corrige la limitación del lector Node caracterizada en el diagnóstico anterior. **No se demuestra ni se atribuye a esta limitación el rechazo histórico**: sus operandos exactos siguen sin estar disponibles.

`readSafePointBudget` utiliza ahora `TaskBudget.admitCheckpoint` para los contextos conjuntos existentes. Reutiliza el contador, el diario, el sello del checkpoint y la guarda de continuidad actuales. No crea otro supervisor, contador, formato de checkpoint, autorización comercial ni autoridad financiera.

El recorrido explícito de cada intento es:

1. Comprobar STOP, continuidad y propietario mediante el vínculo/configuración/heartbeat autenticados existentes. Cuando el contexto incluye su archivo, verificar también que su contenido conserva el SHA esperado.
2. Comprobar la ausencia del lock de escritura; distinguir ocupación transitoria de cambio de propietario del mismo lock.
3. Leer y autenticar el diario completo antes del checkpoint.
4. Leer el checkpoint completo y verificar su HMAC, payload, identidad y contexto.
5. Volver a leer el checkpoint y el diario; exigir estabilidad de los bytes del checkpoint y de la revisión/digest del diario durante la lectura.
6. Exigir **igualdad exacta** entre la revisión/digest del checkpoint y la cabecera autenticada del diario. Un diario posterior no sustituye al par coherente; un checkpoint posterior tampoco es válido.
7. Comprobar propietario de la reserva, vigencia, máximos, high-water y correspondencia exacta de medida, observado, cargado, comprometido, disponible y acumulado.
8. Ejecutar los seis predicados de admisión sobre **ese mismo estado autenticado**, validar frescura/pisos/capacidad y repetir la guarda antes de retornar.

No hay una tercera lectura oculta del diario dentro de la decisión. El método público `TaskBudget.admit` sigue leyendo su estado y aplicando los mismos seis predicados en el mismo orden; el cuerpo se comparte mediante un método privado que el lector conjunto sólo llama después de verificar el par.

## Límites y compatibilidad

- **Cuatro intentos y 500 ms**, medidos con reloj monotónico; espera acotada de10 ms únicamente ante lectura inestable o lock ocupado. No se reintentan errores de autenticidad, generación imposible, identidad, cierre o contabilidad inválida.
- Frescura10.000 ms, inventario5.000 ms, monitor100 ms, tolerancia temporal5 s y autoridad experimental900 s permanecen intactos. No se alteran límites de leases ni ventanas comerciales.
- Checkpoint completo limitado a512 KiB; payload firmado a256 KiB, conforme al lector PHP. Se conserva el límite de4 MiB del diario. No se amplía el decoder de mensajes DDL ni se modifica el escritor.
- Una lectura cuyo I/O síncrono o proceso externo exceda el deadline **se rechaza al recuperar el control**. No se afirma preempción del sistema operativo a los500 ms ni se acepta un resultado tardío.
- La interoperabilidad de bytes, HMAC y lectura conjunta se verificó en el perfil vigente `080c1c51`, con `B4TaskBudget.php` y `B4OwnedStoragePolicy.php` reales, que no se modifican. No se reabren ni aceptan operativamente perfiles históricos. Se exige la reserva común exacta de20 MiB, igual que PHP.
- Las lecturas son consultas: no emiten una reserva ni un cargo. La exclusión de reservas concurrentes permanece en las transacciones con lock del contador existente; no se presenta una consulta presupuestaria como autoridad financiera ni como operación que consume el forecast.

Los códigos distinguen identidad, integridad, comunicación, cierre, diario incompleto, generación inválida, lectura inestable y lock perdido. Se conserva la primera condición observada durante los reintentos y el diagnóstico sanitizado de los seis predicados. Ningún rechazo se transforma en aceptación por falta de diagnóstico.

## Pruebas ejecutadas

**29 comprobaciones dirigidas aprobadas**:26 del lector y3 adicionales de concurrencia/propiedad/deadline. Dentro de ellas se verifican **432 decisiones equivalentes** a los seis predicados originales. Se utilizan sólo claves, archivos, identidades `unit-` y procesos Node/PHP sintéticos, sin bootstrap Laravel, cuentas SQL, esquemas, servidores o navegadores.

| Grupo | Evidencia |
| --- | --- |
| Par coherente | Node y PHP aceptan la misma medida133.361.664 bytes; exactamente dos lecturas Node del diario, sin tercera lectura de admisión. |
| Publicación concurrente | Node reintenta al cambiar la generación y sólo acepta el nuevo par exacto133.365.760. PHP también consume la publicación Node con su lector real. |
| Diario avanzado | Se rechaza incluso cuando el observado no cambió; no se usa la revisión posterior para autorizar el checkpoint anterior. Escritor PHP real y lector Node comprobados. |
| Checkpoint avanzado | Se rechaza como generación inválida, sin reintento. |
| HMAC/digest | Rechazados HMAC alterado, payload cambiado sin sello válido, digest firmado incorrecto y diario incompleto o alterado. |
| Identidad y propiedad | Rechazados ID/contexto/cabecera distintos, reserva ajena, archivo de contexto modificado y cambio del propietario firmado del supervisor sintético. |
| High-water/contabilidad | Rechazadas medidas inferiores o superiores al observado de esa generación y diferencias en cargos, comprometido, disponible o acumulado. |
| Cierre/frescura | Rechazadas reserva cerrada, muestra vencida, futura o incompleta, checkpoint ausente, incompleto o demasiado grande. |
| STOP/comunicación | Rechazados STOP antes/durante la lectura, desaparición del canal del supervisor y fallo del receptor de diagnóstico. |
| Intentos/deadline | Lock persistente y publicaciones continuas terminan en cuatro intentos. Trabajo controlado de505 ms produce rechazo por deadline; medición del primer caso **523,811 ms**, sin aceptación. El deadline también incluye la validación. |
| Node/PHP | Reservas simultáneas de60 sobre capacidad100: un único evento de reserva, comprometido60, sólo un ganador. Consultas Node/PHP no duplican cargos ni eventos. |

Los heartbeats firmados de las pruebas son **modelos sintéticos**, no evidencia de PowerRequest real o aceptación de un runtime. Los procesos hijos de prueba se drenan; no se inicia un supervisor operativo.

La primera ejecución del arnés se detuvo en el escritor PHP porque su rama sintética no cargaba explícitamente `B4TaskBudget`. Se corrigió esa dependencia del arnés y se conservan sus archivos. Después aprobaron los26 casos; los3 adicionales se ejecutaron separadamente sin repetirlos. No se presenta el fallo del arnés como incompatibilidad del protocolo ni como explicación del fallo histórico.

No se repiten SQL, Firefox, las migraciones, las suites generales ni los10.139 hashes del artefacto. La evidencia PHP permanece aplicable a sus fuentes intactas; las caracterizaciones antiguas de la limitación Node son históricas y quedan sustituidas por estas pruebas. Los sellos que incluyan las dos fuentes Node modificadas requieren hashes nuevos en una aceptación posterior; no se editan sellos ni contextos históricos para hacerlos pasar.

### Hashes de fuentes

SHA-256 con saltos de línea normalizados aLF, reproducibles desde Git. Los hashes exactos de los bytes utilizados por cada ejecución, incluidos CRLF cuando corresponden, también se conservan en los resultados privados y se verifican antes de publicar.

| Fuente | SHA-256 LF |
| --- | --- |
| `scripts/lib/b4-task-budget.mjs` | `85651a17eb02ea39bd32de48dd6fdd61ab5b4a9c887156b48aab51c7c1c29219` |
| `scripts/lib/b4-safe-point-supervisor.mjs` | `e457dec0bbfd4b19d7349cdfe8b8631231073a37cbc7d58f87a036d9ec8a4f92` |
| `scripts/lib/B4TaskBudget.php` | `d12e6cb12331b4a1a498f2a1649688d72d5226c23fe0673166ecc23afb96d657` |
| `scripts/lib/B4OwnedStoragePolicy.php` | `1f19b71b6101302112bddaa81df97a361b3e5e9b0066bccc661310d52074e86b` |
| `scripts/test-b4-joint-node-read.mjs` | `c46cd47acc6a80f66bbd8b8e3a9526be3c6e8e9d3b061df0f79278a30a9c7bf6` |
| `scripts/test-b4-joint-node-concurrency.mjs` | `8fa05550b2027028b505dafc91ceb2f479de120359ba3ed899d49390099a94cb` |

## Presupuesto y conservación

Se utiliza el mismo `TaskBudget`, con tarea/reserva independiente enlazada a la cabecera y diario autenticados del predecesor cerrado. No se reabre su cuota ni se reinicia la contabilidad histórica.

| Concepto | Bytes |
| --- | ---: |
| Histórico anterior |5.452.038.144|
| Máximo de esta tarea dirigida,16 MiB |16.777.216|
| Cargo conservador de código, pruebas, evidencias y publicación,10 MiB |**10.485.760**|
| **Acumulado tras liquidación** |**5.462.523.904**|
| Máximo global inalterado |5.637.144.576|
| **Saldo global** |**174.620.672**|
| Cuota propia cerrada no utilizada; no reutilizable |6.291.456|

El cargo conservador no es una afirmación de crecimiento físico exacto. Se verifica la cota de asignación propia y las reservas de documentación/publicación/cierre antes de liquidar. Evidencias, claves y diarios sintéticos quedan privados y retenidos. No se descuentan reservas históricas.

Espacio físico inicial **39.665.852.416 bytes (≈36,94 GiB)**; muestra previa a documentación **39.656.939.520 bytes (≈36,93 GiB)**. El cierre conserva una medición adicional. El espacio físico no aumenta el saldo del contador; se mantienen los pisos9/8 GiB y no se realizan limpiezas.

## Previsión de aceptación completa, sin admisión

Se mantiene la previsión conservadora de **440 MiB =461.373.440 bytes** para una aceptación nueva, con las partidas del modelo vigente: dos esquemas48 MiB, crecimiento compartido48, DDL/checkpoints24, diarios/generaciones16, vinculación2, estado8, CA/TLS1, perfiles Firefox96, crecimiento de interfaces90, runtime8, finanzas8, evidencias8, drenaje2, publicación2, perfil/prerrequisitos/tests futuros8, reserva común20, admisión2 y margen49. No incluye otra copia del artefacto ni suma dos veces la reserva DDL temporal96 MiB.

Esta corrección y sus pruebas ya están cargadas a la tarea actual; la partida futura8 MiB sigue cubriendo la vinculación de un perfil nuevo y sus prerrequisitos, no una repetición de esta investigación. No se ha reservado ninguno de los440 MiB.

Con saldo174.620.672, el **presupuesto adicional requerido sería286.752.768 bytes**; mínimo global aritmético **5.923.897.344 bytes**, con el margen49 MiB ya incluido. Es una previsión, **no una ampliación autorizada** ni garantía de aceptación.

Pendiente: aceptación operativa con nuevos sellos que correspondan a las fuentes actuales, DDL real bajo concurrencia, paneles/MFA, aprovisionamiento/renovación/vencimiento, consulta sin Cloud, finanzas CLI/testing, revocación/acuses/liberación y reinicio/persistencia. La corrección dirigida no equivale a aprobar ese recorrido ni permite reutilizar contextos cerrados. No se ejecuta preparación ni integral10.

3323, Louis Pizza, XAMPP,3318, respaldos,37 fixtures históricos y operaciones anteriores permanecen fuera del alcance. B2 del usuario conserva su hash y se excluye del commit. Sin SQL, migraciones, nuevos fixtures SQL, Firefox, ACL, cambios Windows, limpieza, B5, sincronización, autoridad productiva o merge con main.

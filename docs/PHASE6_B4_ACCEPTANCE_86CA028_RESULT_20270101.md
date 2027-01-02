# 6-B4: resultado de la aceptación autorizada desde86ca028

01/01/2027, Colombia. Base de ejecución `86ca028e6d6d80392d4c7d03fd0a187c1fb1fbed`, rama `wip/offline-license-b4-0481`. **0.48.0-alpha.5; B4 abierto; 7/26 (26,92 %).** No alpha.6 ni cierre experimental.

## Resultado

Se ejecutó **una sola preparación**, contexto `3e7206d4-70a0-4375-bf3a-6f2b4ed3c8c1`, exclusivamente en3322. Local y Cloud completaron sus125 migraciones y128 checkpoints por slot, DML y verificaciones. La instalación Local reutilizó el artefacto sellado y terminó con código0.

La primera excepción del supervisor fue **`INVENTORY_INCOMPLETE`**, grupo `owned`, durante la prueba TLS/Firefox Local. La preparación terminó con código1; el sello final no se emitió y **el integral10 no se inició**. No se repitió la preparación ni el componente fallido.

Firefox dejó un resultado individual positivo de TLS, con rechazo de CA no confiable y validación mediante CA explícita. **Ese resultado no convierte la etapa en aprobada:** la guarda global había detenido el recorrido y la comprobación presupuestaria de cierre del componente terminó con `Attempt10 stopped`. La prueba TLS de Cloud no se ejecutó.

## Prerrequisitos y cambios limitados al perfil

Windows confirmó AC Online. Se autenticó MariaDB11.4.14, puerto3322, datadir experimental esperado y recovery0. Se verificaron espacio físico, cuota, puertos y cadena del contador antes de crear fixtures.

El nuevo perfil cerrado `acceptance-86ca028-integral10` tiene identidad propia, piso5.462.523.904, cuota440 MiB, máximo global6 GiB y reserva `integration-acceptance-86ca028`. Los validadores existentes Node/PHP/PowerShell, el preparador, el runner, el instalador y el registro de directorios nuevos se vincularon a esos valores. No se reabrieron ni prolongaron contextos anteriores.

Se aprobaron **13 comprobaciones específicas** sin SQL: reutilización del algoritmo de lectura aprobado, duraciones intactas, lectura coherente Node/PHP y autorización DDL del perfil nuevo, rechazo de aprobación/piso/global/reserva/revisión/capacidad alterados, HMAC modificado, diario avanzado, nueva publicación coherente, AST PowerShell e identidad del artefacto/contratos retenidos. La admisión posterior también aprobó sin crear fixtures.

No se repitieron las29 pruebas completas: `TaskBudget` conserva su hash aprobado y el cuerpo del lector conjunto PHP permanece idéntico, salvo el identificador del perfil admitido. Las pruebas nuevas cubren los valores de perfil modificados. No se repiten las investigaciones de ACL, EPERM, copia, suspensión, coordinación temporal o consistencia del diario, ni los10.139 hashes del artefacto. Los sellos nuevos contienen las fuentes vigentes; los originales permanecen intactos.

Se mantienen480/1800/1800 segundos e hijo1500; DDL20 s, inventario5 s/ocho recorridos/cuatro parejas, frescura10 s, monitor100 ms, lectura conjunta4 intentos/500 ms, tolerancia temporal5 s, contrato600 s, helper720 s y autoridad financiera experimental900 s. No hay otro contador, supervisor, motor SQL o paquete copiado. Las ACL se establecieron exclusivamente en los directorios nuevos registrados de contexto e instalación.

## Tiempos y contratos realmente registrados

| Componente | Segundos | Resultado |
| --- | ---: | --- |
| Admisión PHP presupuestaria |0,349|código0|
| Identidad SQL del preparador |0,230|código0|
| Preparación Local completa |290,298|código0|
| Migrador Local y finalización del proveedor |281,837|125 migraciones|
| Verificación Local |0,279|código0|
| Preparación Cloud completa |301,896|código0|
| Migrador Cloud y finalización del proveedor |300,564|125 migraciones|
| Verificación Cloud |0,314|código0|
| Verificación conjunta de fixtures |0,371|código0|
| Propietario ficticio Local |2,554|código0|
| Interfaces |0,561|código0|
| Instalación y separación código/estado |5,024|código0|
| TLS/Firefox Local, incluida terminación |7,996|código1 por STOP|
| Revocación de cuentas |0,275|código0|
| **Única preparación, incluido cierre** |**637,522**|**código1**|

`migration_seconds` incluye la finalización posterior del proveedor; no es una medición aislada de tiempo SQL. Por slot:125 checkpoints de migración,2 de proveedor y1 de repositorio, total128. DML verificado en ambos; contrato de instalador Local `verified`, Cloud `not_applicable_cloud`. APP_KEY y bases de datos distintas verificadas.

## Primera excepción y límites de la conclusión

Primera guarda conservada: **01/01/2027 19:57:22,924 de Colombia**, `2027-01-02T00:57:22.924Z`:

- Código `INVENTORY_INCOMPLETE`; mensaje `Complete inventory unavailable`.
- Grupo `owned`, operación `metadata_batch`,32 operaciones de metadata pendientes registradas.
- Duración del inventario fallido:3933,584 ms; diagnóstico de primera excepción:3934,850 ms. El máximo del event loop registrado fue102,826 ms.
- Último checkpoint válido937, revisión de diario939, high-water **135.110.656 bytes (≈128,85 MiB)**. Se verificó offline el HMAC del checkpoint retenido; no se intentó readmitirlo después del cierre.

La telemetría conserva cambios reales del perfil Firefox nuevo: crecimiento de un SQLite WAL, aparición de `extensions.json`, `data.safe.bin` y otros archivos de arranque; también cambios de identidad de `prefs.js`. Los recorridos2,4 y6 contienen diferencias respecto a sus parejas anteriores. Hay registros de diferencias hasta el recorrido7, algunos truncados a16 detalles según el límite existente.

**No se afirma que los cuatro pares hayan producido dos recorridos completos diferentes:** el registro conservado no incluye el detalle del recorrido8 ni una excepción de I/O inicial utilizable. Tampoco se afirma vencimiento del límite de5 s: el fallo registrado ocurrió antes. La conclusión demostrable es que la guarda no obtuvo el inventario completo exigido dentro de su máximo de recorridos durante la actividad de arranque del navegador. No se modifica ese límite ni se aceptan mediciones incompletas.

No se observó `Joint reservation admission rejected` en los logs del componente y del error final de esta ejecución. Esto no identifica ni resuelve retrospectivamente la causa del rechazo histórico. No se atribuye el fallo actual al lector conjunto, a una falta de capacidad, a TLS, al disco o a un proceso externo sin evidencia.

## Drenaje y verificación de cierre

Se conservaron la primera excepción, el error envoltorio y las evidencias. Ambas cuentas temporales se revocaron. La comprobación adicional usó **SELECT sólo en3322**, limitada a los dos fixtures recién creados:

| Control | Local | Cloud |
| --- | ---: | ---: |
| Migraciones |125|125|
| Grants de esquema |0|0|
| Privilegios globales distintos de USAGE |0|0|
| Conexiones de la cuenta temporal |0|0|
| Pedidos |0|0|
| Ventas |0|0|
| Pagos |0|0|
| Movimientos de caja |0|0|

El último estado firmado del vigilante confirma `released=true`, `power_request=false`, estado final `failed`. El preparador y el vigilante ya no están activos. La consulta de procesos por identidad de contexto, excluyendo el propio inspector, devuelve0; no se detuvo ningún proceso desconocido. El supervisor operativo Local no llegó a iniciarse y no hay lock suyo en la instalación. La instancia3322 preexistente permanece disponible; no se detuvo un servidor compartido.

La consulta de cierre se retrasó por indisponibilidad temporal de la revisión automática de autorizaciones; esa acción no se ejecutó. Un error posterior de delimitación del script también ocurrió antes de ejecutarlo. Tras corregirlo se completó la única consulta de cierre efectiva. Ninguno de estos incidentes repitió preparación, SQL de escritura ni pruebas operativas.

Se retienen **39 fixtures de la serie:37 anteriores y2 nuevos**, con sus manifiestos, identidades, certificados, claves, registros y checkpoints. No se consultan ni modifican tablas de3323, Louis Pizza, XAMPP o3318. No hay limpiezas ni cambios globales de Windows.

## Contabilidad y almacenamiento

El mismo `TaskBudget` enlaza la cabecera/diario autenticados del predecesor. El preparador retuvo íntegramente la reserva fallida; no se convierte el menor crecimiento observado en un reembolso.

| Concepto | Bytes |
| --- | ---: |
| Histórico anterior, incluidas todas las reservas fallidas |5.462.523.904|
| Única cuota autorizada y retenida,440 MiB |**461.373.440**|
| **Acumulado conservador** |**5.923.897.344**|
| Máximo global autorizado,6 GiB |6.442.450.944|
| **Saldo global** |**518.553.600**|
| Reserva de este intento |**cerrada, retain**|

Código de perfil, comprobaciones, preparación, cierre, documentación y publicación pertenecen a esa única cuota; no se crea otra cuota. El cargo retenido no representa consumo físico exacto. Se conserva el high-water y no se descuentan cargos históricos.

Espacio físico inicial39.655.694.336 bytes (≈36,93 GiB); muestra de cierre38.950.539.264 bytes (≈36,28 GiB). Se conserva otra medición al publicar. La variación física global no se atribuye íntegramente al trabajo ni modifica el contador. Los pisos físicos9/8 GiB se mantuvieron; no hubo limpieza.

## Continuidad y publicación

Se publica el perfil nuevo y sus comprobaciones como WIP, junto con este resultado. El commit del usuario `e0588e8`, posterior a la base de ejecución, sólo incorpora su cambio previo de B2; se conserva como ancestro. Nuestro commit excluye B2 y su contenido mantiene el mismo SHA256. No se fuerza ni reescribe la rama.

La preparación no cuenta como aceptación integral. Permanecen pendientes Cloud/Local operativos con MFA, licencias, manifiestos, dispositivo, renovación/vencimiento natural, trabajo sin Cloud, continuidad financiera CLI/testing, pagos/propinas/devoluciones, cocina, caja/conciliación, idempotencia, revocación/acuses/liberación y reinicio. **No se consume el marcador integral10, no se emite alpha.6 y no se avanza a8/26.**

No se implementa otra corrección ni se solicita automáticamente otra preparación en esta autorización. Los siguientes trabajos requieren decisión explícita sobre el inventario de arranque, usando la evidencia conservada y sin repetir migraciones para diagnosticarlo. El saldo existente no autoriza por sí mismo otra ejecución. No B5, sincronización, autoridad financiera productiva ni merge con main.

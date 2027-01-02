# Aceptación desde d203cdd: detenida por OWNED_UNKNOWN

2 de enero de 2027. Base `d203cdd28837ecb12dad0655bdb950e0195b6fa0`, rama `wip/offline-license-b4-0481`. **Una preparación iniciada y detenida; sin reintento ni integral10.** Se mantienen `0.48.0-alpha.5`, B4 abierto y 7/26. No se propone cierre ni alpha.6.

## Prerrequisitos aprobados

- Windows AC Online; espacio físico al admitir:38.727.225.344 bytes, por encima de los pisos9/8 GiB.
- Identidad SQL autenticada:MariaDB11.4.14, puerto3322, directorio experimental esperado y `recovery=0`.
- Reserva nueva de440 MiB enlazada al diario y cabecera autenticados del Firefox anterior ya cerrado. Histórico inicial6.016.172.032 bytes; techo global6.494.322.688 bytes.
- Perfil cerrado `acceptance-d203cdd`, coordinación13, identidades y sellos nuevos. Sólo cambian los identificadores y cifras autorizadas; permanecen480/1800/1800 segundos, hijo1500, ámbito financiero900 y todas las guardas de inventario, HMAC, admisión conjunta y tiempo.
-13 comprobaciones dirigidas aprobadas: Node/PHP/DDL coherentes, rechazo de parámetros alterados, HMAC manipulado y diario adelantado, sintaxis PowerShell, límites intactos e identidad del artefacto reutilizable. No se repitieron las29 pruebas del lector ni la aceptación Firefox anterior; sus algoritmos conservan la evidencia aplicable.
- `--check-final-acceptance-d203cdd` aprobó puertos, sellos, cuota y artefacto sin crear fixtures ni consumir el marcador integral.

## Primera excepción y alcance real

La única preparación generó una identidad nueva y llegó al proveedor Local. **Primera excepción: `OWNED_UNKNOWN`, `Unknown inventory resource`**, registrada a las`2027-01-02T05:35:03.625Z`. Clasificación:`storage_measurement_error`; no es `storage_limit` ni `INVENTORY_INCOMPLETE` de Firefox.

El predicado en `SafePointSupervisor.measure` rechaza una entrada nueva de un padre vigilado cuando no está cubierta por las raíces recopiladas del registro en ese recorrido. La excepción actual no conserva el nombre de la entrada rechazada. **No es posible reconstruir de forma concluyente cuál fue el recurso exacto ni atribuir una carrera histórica sin ese dato.**

La comparación posterior, sólo de lectura, encontró dos archivos nuevos propios del proveedor (manifiesto y registro de migración), ambos registrados al finalizar. No quedaban entradas desconocidas en los padres vigilados. Esto es compatible con una diferencia temporal entre la captura del registro y la lectura del directorio, pero **no demuestra que alguno de esos archivos provocara el rechazo**. No se modifica ni se relaja la guarda y no se ejecuta otra reproducción.

Última muestra completa:checkpoint16, diario18, high-water**42.242.048 bytes**, publicada a las`05:35:03.246Z`; edad**379 ms** al primer fallo. No hay evidencia de agotamiento de cuota o vencimiento de frescura. La coordinación DDL registra un error posterior a las`05:35:03.635Z`; el hijo PHP termina al detectar STOP. Se conserva la excepción inicial como primaria.

| Componente | Resultado |
| --- | --- |
| Admisión presupuestaria PHP |Aprobada,331,1894 ms|
| Identidad SQL |Aprobada,253,6744 ms|
| Proveedor Local |Detenido,9.883,9922 ms, salida255|
| Migraciones Local |**0**, registro vacío|
| Base y tablas nuevas |**0**; nombre reservado sin esquema creado|
| Cloud |No iniciado|
| Instalación Local / Firefox de esta preparación |No iniciados|
| Integral10 / operaciones financieras |No iniciados; marcador integral ausente|
| Revocación de la cuenta propia prevista |Salida0,270,9833 ms; manifiesto marcado revocado|

Se conserva el manifiesto del slot fallido; no se convierte en un fixture utilizable ni se reabre un esquema anterior. Los39 fixtures históricos permanecen conservados. No se aprobaron por esta ejecución licencias, MFA, renovación, vencimiento, finanzas, cocina, caja o recuperación integral. Tampoco se inició sincronización nueva ni B5.

## Cierre verificado

El preparador drenó el inventario, cerró el coordinador y activó STOP. Se autenticaron38 registros del propietario y25 del vigilante; el último confirma `released=true` y `power_request=false`. Su estado final`SUPERVISOR_CONTEXT_CLOSED` es posterior al STOP y no sustituye la primera excepción.

Consultas SELECT de cierre mediante la identidad3322 existente, limitadas al nombre de esquema y usuario nuevos, confirmaron **0 esquemas,0 tablas,0 cuentas,0 permisos de esquema y0 conexiones**. El manifiesto confirma revocación. No se consultaron ni modificaron los esquemas históricos para estas comprobaciones.

Se comprobaron **0 procesos propios pendientes**. No hubo servidores Local/Cloud o navegadores operativos que cerrar. No se detuvieron procesos ajenos ni la instancia SQL compartida del laboratorio. Se conservan registros, manifiesto, claves, diario y primeras excepciones en almacenamiento privado, sin publicar secretos o payloads privados.

## Contabilidad conservadora

| Concepto | Bytes |
| --- | ---: |
| Histórico inicial autenticado |6.016.172.032|
| Cuota autorizada,440 MiB |461.373.440|
| High-water antes del fallo |42.242.048|
| **Cargo retenido íntegro por fallo** |**461.373.440**|
| **Acumulado conservador final** |**6.477.545.472**|
| Techo global, sin ampliación |6.494.322.688|
| **Saldo global,16 MiB** |**16.777.216**|

La reserva quedó cerrada mediante `retain`; no se descuenta la diferencia respecto al high-water ni se reutiliza la cuota. El cargo incluye el resultado y publicación WIP bajo esta misma autorización. Espacio físico al verificar el cierre:38.496.587.776 bytes. El espacio libre físico no amplía el saldo del contador.

## Estado y siguiente decisión

Se publican únicamente los nuevos parámetros de admisión comprobados y este resultado fallido. La guarda permaneció fail-closed. **B4 no está aceptado.** No se ejecutará otro intento automáticamente ni se implementará una corrección de causa no demostrada en esta intervención.

Antes de otra aceptación se necesita un alcance dirigido autorizado para determinar el recurso y el orden exactos del rechazo. Cualquier nueva aceptación de440 MiB requeriría además autorización presupuestaria independiente: el saldo actual queda424 MiB por debajo de esa previsión. No se aumenta el techo ni se reserva otra ejecución.

B2 conserva su contenido y commit del usuario, main no recibe merge y no se intervienen3323, Louis Pizza, XAMPP,3318 ni los respaldos. Sin limpiezas, cambios globales de Windows, alpha.6, cierre B4, B5 o autoridad financiera productiva.

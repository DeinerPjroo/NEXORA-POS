# 6-B4: copia coordinada y resultado de la autorizacion 2c8c6a75

31/12/2026, base `40c3386`, rama `wip/offline-license-b4-0481`. Se mantiene **0.48.0-alpha.5**, B4 abierto y fase6 **7/26 (26,92%)**. La preparacion autorizada se ejecuto una sola vez; el intento integral10 **no comenzo**.

## Correccion y pruebas previas

El instalador utiliza un copiador real compartido, no un adaptador de copia simulada. Los lotes se limitan por 64 archivos, 8MiB o un segundo; los archivos grandes se procesan en bloques de256KiB, con fsync, lectura de comprobacion y SHA256. Al alcanzar un limite se detienen las escrituras de copia, se espera el inventario completo y la respuesta autenticada antes del siguiente permiso. La reserva de72MiB tambien limita el crecimiento agregado de la copia. Se preserva la excepcion original frente a errores secundarios de cierre.

Se reutiliza el coordinador existente, con un canal de paquete vinculado al contexto, proceso y hash de fuente. Los canales PHP de migracion no reciben la unidad de copia. Perfil presupuestario cerrado nuevo: historia2.546.208.768, cuota335.544.320 y maximo global3.221.225.472. Los perfiles anteriores no se amplian.

**10 pruebas del motor real de copia con filesystem y coordinador reales, sin SQL:**128archivos/15.298ms/12lotes y archivo2MiB/13.378ms/8lotes con hashes y cantidades verificados; STOP durante copia e inventario; checkpoint vencido; reserva insuficiente; E/S permanente; perdida de la senal de vigilancia inyectada en el guarda; rechazo de sucesor y conservacion de EEXIST frente a fallo secundario. Los tiempos incluyen pausas controladas, no son benchmarks. El guarda de esas pruebas no ejecutaba el registro de cada consulta de `attempt10Running`; esa diferencia importa para el fallo real posterior.

Ademas aprobaron cuatro fronteras Node/PHP del nuevo presupuesto y tres regresiones del coordinador. Se reutilizaron26escenarios del flujo sin cambios de sus decisiones y las22pruebas vigentes de continuidad/observabilidad, con evidencia original conservada. No se repitieron suites generales ni compilaciones de interfaz.

Evidencias privadas: `b4-copy-native-d2e75be4-f59c-481c-823b-6297cb060cff`, `b4-budget-2c8-3975f335-a17b-4af6-a2fd-1c585e508230`, `b4-safe-ddl-0dd6e069-9839-4382-b2d1-a0bb567f8955`, bajo `.runtime/`. Sellos nuevos en `.runtime/b4-final-20261226/*-approved-2c8.json` y `budget-profile-2c8.json`; originales sin sobrescribir.

Se descarto desarrollar una clonacion especial: habria que separar y verificar APP_KEY, actores y credenciales historicas, identidades, contratos y recibos. Se eligieron los dos fixtures nuevos del procedimiento existente, sin reutilizar esquemas, cuentas o autorizaciones cerradas. Prevision completa **276.516.864bytes**, dentro de320MiB; libre inicial40.254.095.360bytes al preflight. Puerto3322/version11.4.14/recovery0 autenticados y puertos requeridos libres.

## Resultado real y bloqueo

Contexto `544c8c1e-dc6e-4e6d-b596-8ef9e4b48386`:

| Etapa | Resultado |
| --- | --- |
| Local `nexora_test_fbb262af13a4bbec` |125migraciones/128checkpoints, DML y contrato aprobados antes de crear Cloud |
| Cloud `nexora_test_7c15858c95b28da3` |125migraciones/128checkpoints, DML y contrato aprobados |
| Propietario ficticio |Preparado |
| Instalador real |90lotes de copia aprobados; paquete parcial conservado |
| TLS, Firefox, sello, integral10 |No alcanzados; marcador integral ausente |

Primera excepcion: **INVENTORY_INCOMPLETE**, 06:38:38.496UTC (01:38:38.496Colombia). El inventario completo de `owned` duro **2.413,147ms** y agoto los ocho recorridos sin obtener dos firmas consecutivas iguales. `first_scan_exception=null`: no se registro ENOENT/EPERM/EBUSY. Tampoco se alcanzo el plazo de5s. Ultima muestra aprobada: secuencia882, 06:38:34.234UTC, owned143.659.008 y adicional166.727.680bytes. El rechazo de canal `PACKAGE_STOP` es consecuencia, no el primer error.

Hay una interferencia demostrada en la composicion real: mientras el hijo espera la respuesta de inventario, `PackageCopyChannel.exchange()` consulta cada10ms el guarda, que llama a `attempt10Running('package-copy')`. Este ultimo anexa al archivo `supervision.jsonl`, incluido en `owned`. En los2,413s del fallo se registraron **154** entradas de ese rol; su asignacion redondeada paso de4.608.000 a4.628.480bytes. La copia de productos estaba pausada, pero el arbol completo seguia cambiando por la supervision. Los intervalos de300ms y sus posiciones estan conservados en `copy-inventory-diagnosis.json`.

**Limite del diagnostico:** no se persistieron las filas ni diferencias de cada uno de los ocho recorridos fallidos. Se conoce la condicion exacta del rechazo y se confirma la autoescritura concurrente; no puede atribuirse cada diferencia de firma exclusivamente a ese archivo, frente a otros registros activos. No se atribuye a suspension, antivirus ni a un proceso desconocido. No se repitio la preparacion para investigar.

Siguiente correccion propuesta, aun no implementada: separar la comprobacion autenticada frecuente del registro repetido de espera, conservando las comprobaciones STOP/identidad/heartbeat en cada consulta y la auditoria de transiciones. Antes de otro SQL debe probarse el copiador con el guarda autentico y sus registros, incluido un volumen representativo. No excluir archivos arbitrariamente del inventario, ampliar plazos, cambiar tolerancias ni relajar el fail-closed. Una nueva preparacion requiere autorizacion.

## Cierre seguro y presupuesto

SELECT posterior exclusivamente sobre los dos fixtures nuevos:125migraciones cadauno, **0pedidos/0ventas/0pagos y0cuentas temporales presentes**. Se conservan los29esquemas anteriores y estos2:31esquemasB4 retenidos. Los procesos propios4152/20432/27520 ya no existen; el recibo autenticado del vigilante confirma `released=true`, `power_request=false`. No se detuvo la instancia3322 previamente iniciada por el usuario. No se consultaron ni modificaron3323, Louis Pizza, original3318, XAMPP o respaldos; no cambios globales ni limpiezas.

| Contabilidad conservadora | Bytes |
| --- | ---: |
| Historia aprobada, con reservas anteriores intactas |2.546.208.768 |
| Ultimo adicional aprobado |166.727.680 |
| Reserva de copia no certificada retenida integra |75.497.472 |
| Adicional conservador final |242.225.152 |
| Acumulado final |2.788.433.920 |
| Saldo global |432.791.552 |
| Saldo de cuota de esta tarea |93.319.168 |
| Libre fisico observado tras cierre |40.137.207.808 (~37,38GiB) |

Inventario posterior solo lectura:124.522.496bytes propios estimados y8.192 de crecimiento compartido positivo. Se conserva el high-water superior, sin creditos por desapariciones ni reduccion de historia. La reserva20MiB y la provision2MiB cubren evidencia/publicacion; no son cupo para otro intento. Metodo fisico: estimacion conservadora redondeada4KiB, no medicion exacta de clusters comprimidos. Detalle: `final-budget-2c8.json`.

Las evidencias del fallo, SQL y cierre permanecen en el contexto nuevo. SHA256 del cambioB2 del usuario `9bbb679adf77a25711aac9e2b9bc913697a6939c46cf4914d075aab6217f7e86` intacto y excluido de publicacion. Noalpha.6, cierreB4,6-B5,sincronizacion,autoridad financiera productiva ni merge conmain.

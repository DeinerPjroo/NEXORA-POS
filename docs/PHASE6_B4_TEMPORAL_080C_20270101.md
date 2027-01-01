# 6-B4 — Corrección temporal autorizada, pendiente de corriente

01/01/2027. Base `3c842e729623fddaa0b4683897a3647c4ed46c5a`, rama `wip/offline-license-b4-0481`. Se conserva **0.48.0-alpha.5**, **B4 abierto**, **7/26 (26,92 %)**.

## Estado real

La autorización `080c1c51` habilita la alternativa A, una preparación nueva con máximo dos fixtures y después el integral10 si aprueba. **No se ha ejecutado la preparación ni consumido el integral10.** No hay conexiones SQL, fixtures, cuentas SQL, instalaciones ni perfiles Firefox nuevos en esta tarea.

La consulta real de Windows devolvió **AC Offline** y `SUPERVISOR_AC_REQUIRED`, antes de iniciar los supervisores nativos. El usuario confirmó que hay una interrupción del suministro eléctrico y está trabajando con batería. Estar cargada no cumple la condición AC Online. No se cambia esa guarda, PowerRequest, suspensión ni configuración de Windows.

## Cambios implementados en WIP

- Política experimental cerrada en `scripts/lib/b4-infrastructure-time.json`: migrador480 s; supervisor de preparación1800 s; supervisor integral1800 s; hijo integral1500 s. Validadores Node/PHP/PowerShell vinculados al mismo SHA256 y perfil nuevo. Los perfiles históricos no se prolongan.
- Inicio monotónico autenticado, admisión por tiempo residual y reserva de drenaje en los componentes relevantes. El deadline del hijo se autentica con la clave de continuidad existente; no concede autoridad operativa.
- Preparador: admisión previa de la envolvente1770 s, límites totales de comandos propios y registro privado de duración/resultado por componente. Runner integral: admisión del hijo1500 más drenaje. El error principal y STOP se conservan.
- Integración del perfil `080c1c51-integral10` en los validadores existentes de contexto, contador y DDL. Se distingue la cuota total456 MiB de la reserva integral440 MiB.
- La excepción ACL conserva las comprobaciones existentes de ruta canónica, inexistencia previa, registro, identidad del directorio, privacidad efectiva y ACL del padre. Sólo el perfil nuevo autorizado puede utilizarla; todavía no se ha aplicado ninguna ACL de ejecución.
- El migrador ordinario `scripts/evaluate-sql.php` permanece intacto.

No se modifican DDL20 s/reserva96 MiB, inventario5 s/ocho recorridos/cuatro parejas, frescura10 s, monitor100 ms, lector4 intentos/500 ms, heartbeat5 s, tolerancia del reloj5 s, contrato600 s, helper720 s ni autoridad financiera CLI/testing900 s. No se modifican recetas, pedidos, pagos ni reglas financieras.

Estos cambios **no tienen aún aceptación nativa ni integral**. La sintaxis aprobada no sustituye esos resultados.

## Verificación efectuada

**19 comprobaciones puras nuevas aprobadas** antes del preflight de alimentación: consistencia de duraciones Node/PHP, rechazo de campos alterados del perfil, compatibilidad con los perfiles anteriores, residual monotónico coherente, vencimiento simulado, referencia futura rechazada, admisión padre/hijo/drenaje, separación de ventanas600/720/900, un deadline corto vencido realmente y admisión pura del nuevo perfil presupuestario/DDL.

La prueba pura no se presenta como aceptación operativa del lector presupuestario coherente ni del DDL SQL. Se conservaron y reutilizan sus regresiones anteriores. Las primeras ejecuciones de este checker detectaron campos ausentes en su muestra, la distinción total/integral de la nueva cuota y una muestra no correspondiente al observado del diario. No se debilitaron las guardas: la comprobación nueva quedó limitada a validar el perfil puro, sin inventar observaciones contables para hacerla pasar. Los directorios de comprobación se conservan.

Resultado posterior: **AC Offline**, sin lanzar el bucle nativo Node/PHP/PowerShell. Pendientes: supervisor real de1800 s, comunicación/STOP/drenaje bajo el perfil nuevo, verificación completa de prerrequisitos y recorrido real.

Comprobaciones adicionales: sintaxis **10 módulos JavaScript, siete archivos PHP y AST PowerShell** aprobada; migrador ordinario, algoritmo de inventario por parejas, coordinador DDL y fuentes de autoridad/helper financiero conservados. B2 mantiene su hash previo y queda excluido del commit. No se repiten Firefox nativo, las13 pruebas de parejas,77 recibos ni suites generales.

Evidencia privada: contador `temporal-080c-budget.private.json`, `time-pure-080c.json`, admisión y comprobaciones retenidas. El checker reutiliza las19 comprobaciones sólo si coinciden el bloque de prueba y los hashes de sus dependencias; una discrepancia detiene la reanudación.

## Presupuesto y conservación

Mismo `TaskBudget`, nueva admisión encadenada al header y diario autenticados de la revisión cerrada anterior. No se reabren cuotas ni se reinicia el consumo histórico.

| Concepto | Bytes |
| --- | ---: |
| Histórico íntegro | 4.971.790.336 |
| Máximo global autorizado | 5.637.144.576 |
| Cuota total de la autorización456 MiB | 478.150.656 |
| Corrección: máximo16 MiB | 16.777.216 |
| Observación conservadora de corrección/publicación, sin liquidar | **8.388.608** |
| Remanente reservado de corrección | 8.388.608 |
| Integral: reserva440 MiB, observado0 | 461.373.440 |
| Acumulado conservador observado | **4.980.178.944** |
| Saldo global frente a lo observado | **656.965.632** |
| Saldo global sin comprometer, descontada la cuota total reservada | **187.203.584** |

Las dos reservas permanecen **abiertas** para continuar la misma autorización al recuperar corriente. Los440 MiB no se retienen como fallo de una preparación que no llegó a iniciarse. La observación8 MiB incluye código, evidencias, documentación, publicación y margen; no es una afirmación de crecimiento físico exacto. No se descontará ninguna reserva histórica. Se mantienen pisos9/8 GiB; la medición física de cierre se conserva en el registro privado.

Los35 esquemas históricos, principal3323, Louis Pizza, XAMPP, original3318, respaldos y operaciones del octavo intento no se intervienen. Sin limpieza, cambios globales, B5, sincronización ni merge.

## Continuación exacta

Al volver la corriente, verificar **AC Online** y reanudar `node scripts/check-b4-temporal-profile.mjs`. Reutilizar las19 pruebas puras válidas y completar únicamente los casos nativos pendientes; no crear otra cuota.

Después de aprobar todos los prerrequisitos y confirmar su compatibilidad temporal, utilizar `--check-final-080c` y una sola ejecución `--prepare-final-080c` del preparador existente. Mantener identidad SQL3322 autenticada, máximo dos fixtures nuevos y artefacto sellado reutilizado. Si la preparación aprueba, el runner existente usa `--attempt=10-final-080c`. No ejecutar esos pasos sobre batería, ni consumir el marcador antes de su admisión.

Revisar en ese preflight la cobertura de todos los consumidores y registros/ACL del recorrido pendiente; no extender unilateralmente otro límite ni alcance. Cualquier incompatibilidad adicional obliga a detenerse antes de SQL, conforme al prompt autorizado. No se declara listo ese recorrido por haber añadido el perfil.

Sólo después de la aceptación completa corresponderían alpha.6, cierre experimental B4 y8/26. Este WIP no los declara.

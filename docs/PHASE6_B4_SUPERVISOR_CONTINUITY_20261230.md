# 6-B4: continuidad del supervisor

30/12/2026. Autorizacion7b2e09e8, base f0bcfa6. Version0.48.0-alpha.5 y B4 abierto. **Sin conexiones SQL, esquemas nuevos, paquetes Local, preparacion real ni integral10 en esta tarea.**

## Causa del intervalo anterior

Se recuperaron los originales del contexto78e3d6ea, sin reabrirlo ni reescribirlos. Secuencia199 completa16:21:03.324UTC; ultima muestra fisica16:21:04.498; excepcion16:22:51.837, intervalo107.339ms.

El registro System contiene el mismo episodio de Modern Standby, proveedor `Microsoft-Windows-Kernel-Power`, escenario310/boot198:

| Evento | Registro | UTC | Resultado |
| --- | --- | --- | --- |
| 506 | 145725 | 16:20:43.4367829 | Entrada, motivo Idle Timeout |
| 507 | 145729 | 16:22:50.5404842 | Salida, motivo Power Button; SleepEntered=true |

El evento507 registra **105.506.356 microsegundos de sueno**, dentro de una sesion127.105.021us. No se confunde la sesion completa con tiempo de CPU suspendida. El error aparecio1,297s despues de la salida. Esto caracteriza la interrupcion principalmente como suspension real del sistema; no como corrupcion, fallo financiero o latencia demostrada de Git/MariaDB. No se atribuye cada milisegundo residual a una operacion ni se afirma conocer el grupo historico que no quedo registrado.

No habia referencias monotonicas, heartbeat independiente ni retraso del bucle en los originales; por ello no puede reconstruirse su duracion monotonica exacta. La perdida de sesion de la herramienta no se presenta como causa: existe evidencia independiente del episodio de energia. No se cambio el reloj ni la configuracion de Windows.

Evidencias nuevas: `.runtime/b4-supervisor-diagnosis-7b2-e902713e-e26a-454a-aec9-99e81d8b83dd/power-events.json`, `diagnosis.json` y `wip-budget.json`, con SHA256 de los eventos y cinco originales. Horas de Colombia: UTC-05:00.

## Correccion limitada

La politica2 conserva vigilancia100ms, inventarios completos hasta5s, cadencia periodica500ms, edad maxima10s, reserva20MiB, reservas DDL96MiB, high-water y contabilizacion historica. No hay nueva cache ni cambio de migraciones.

- Telemetria durable con grupo/operacion, E/S pendiente, PID/parentPID, secuencia, inicio/final/duracion monotonicos, heartbeat y retraso del bucle. Se distingue INVENTORY_DEADLINE de SUPERVISOR_CONTINUITY_LOST y de comunicacion/coordinacion.
- `storage-failure.json` toma la ultima muestra completa real cuando existe, conservando la primera excepcion y sin alterar evidencias anteriores. La regresion verifica199 frente al adaptador inicial1.
- Vigilante PowerShell independiente, contexto SHA y HMAC del protocolo existente, PID/lease/STOP y recibo durable. Node/PHP rechazan leases ausentes, cerrados, alterados o con heartbeat de mas de5s. La trama publicada cada500ms no sustituye la comprobacion frecuente100ms. Solo se admite una trama completa y firmada; un fragmento de transporte no es una medicion ni una renovacion.
- Solicitudes nativas temporales SystemRequired/ExecutionRequired, liberadas al drenar. Se exige corriente para las fases largas; el usuario confirmo la conexion y la prueba nativa la verifico. No hay servicio instalado, cambio de plan de energia, registro, firewall, certificados globales ni variables globales.
- Vida maxima del vigilante900s en preparacion y1500s en integral, esta ultima ligada al limite **ya existente** del evaluador PHP. No emite autoridad financiera ni extiende las ventanas financieras600/720/900s o la tolerancia5s. La suspension manual no se evade: al perder continuidad se rechaza continuar.
- Se eliminaron esperas sincronas posteriores al arranque del vigilante en consultas de prerrequisitos, interfaces y filtros. El filtro conserva su limite original20s. Se drenan los hijos propios; nunca se finaliza MariaDB ni un proceso desconocido.
- La copia del paquete usa su reserva existente72MiB entre puntos seguros y exige la medicion posterior; no se interpreta el arbol en mutacion como una muestra completa ni se amplia la vigencia10s.

Se conservaron los diagnosticos nativos fallidos: `detached:true` hacia PowerShell produjo salida0 sin registrar ejecucion del script; el lanzamiento directo no sobrevivio al propietario; tambien se corrigieron el contrato de reemplazo/lectura compartida y la espera de salida del lanzador. La solucion usa `Start-Process -WindowStyle Hidden` y un recibo en disco, con canales JSONL firmados acotados y lectura final acotada, sin reemplazar el archivo de heartbeat en cada tick. No identifica al responsable del EPERM historico anterior.

Referencias de Microsoft: [PowerSetRequest](https://learn.microsoft.com/en-us/windows/win32/api/winbase/nf-winbase-powersetrequest), [PowerCreateRequest](https://learn.microsoft.com/en-us/windows/win32/api/winbase/nf-winbase-powercreaterequest). Las solicitudes tienen limites dependientes del estado de energia y no impiden una suspension solicitada por el usuario. No se promete continuidad de ejecucion mientras el sistema esta dormido.

## Validacion dirigida

- 8 recorridos nativos: normal, bloqueo breve, falta de heartbeat, bloqueo prolongado del bucle, STOP, contexto cerrado, trama alterada e iniciador terminado con propietario independiente. Resultado `b4-continuity-native-81ac2aae`.
- 8 contratos: nuevo piso, rechazo sin lease Node/PHP, lease autenticado con AC, cobertura real bajo vigilante, SHA alterado, ausencia de autoridad financiera, lease cerrado y contexto cerrado. Resultado `b4-attempt10-510e3f02`.
- 5 observabilidad: contador monotono Node/PHP, metadatos reales con workers ocupados(485ms), deadline controlado, ultima muestra199 y STOP antes del siguiente lote. Resultado `b4-observability-0ebf994e`.
- Salida real del propietario: STOP por SUPERVISOR_OWNER_EXITED y liberacion confirmada. Resultado `b4-owner-exit-11cc8278`.
- Regresiones afectadas:11 inventario,12 supervisor,3 coordinacion y26 escenarios del orquestador, sin SQL. EPERM14 y otras evidencias no afectadas reutilizadas.

La independencia se probo frente a cierre del iniciador, ausencia de stdin y salida del propietario. No se simulo una terminacion administrativa de toda la maquina o del contenedor de herramientas; si desaparecen ambos procesos, Node/PHP rechazan el heartbeat vencido y no se admite continuidad indefinida. No hubo suspension real nueva ni reinicio de Windows para esta prueba.

## Bloqueo antes de SQL: cuota de la tarea

Piso vigente **2.347.565.056 bytes**, con la reserva historica DDL100.663.296 intacta. Cuota nueva209.715.200; cap global2.684.354.560. El espacio fisico es suficiente; el bloqueo es presupuestario.

La guarda anterior no explicitaba todo el crecimiento conservador por reemplazo de identidad de checkpoints durante el recorrido completo. Sin cambiar el algoritmo ni descontar eliminaciones, la cota se calcula asi:

| Componente | Cota |
| --- | ---: |
| SQL, paquete, navegador/reportes e inventario del recorrido existente, excluyendo la antigua provisión10MiB de checkpoints | 164MiB |
| Checkpoints: ceil900s/0,5 + ceil1500s/0,5 +512DDL +64 puntos adicionales =5.376; dos archivos redondeados4KiB por publicacion | 42MiB |
| Canales y telemetria nuevos | 8MiB |
| Fuentes y auxiliares | 2MiB |
| Reserva existente de la tarea/publicacion | 20MiB |
| Artefactos nuevos medidos, incluidos recorridos pequenos fallidos | 1.601.536bytes |

**Cota total249.065.472 bytes (237,53MiB)**, exceso **39.350.272 (37,53MiB)** frente a la cuota200MiB. Es una cota conservadora, no consumo ya realizado: la coalescencia de inventarios y el tiempo DDL reservado pueden reducir publicaciones reales, pero no se descuenta esa posibilidad sin evidencia que garantice una cota menor. No se ampliaron cuotas, se ralentizaron guardas ni se modifico la politica para conseguir un aprobado.

`monitor-blocked-7b2-final.json` registra TASK_FORECAST_EXCEEDED. No existe `monitor-approved-7b2.json`, marcador de preparacion7b2 ni marcador integral10. No se creo el esquema28 ni se reutilizo el incompleto de58migraciones. Se requiere una nueva decision presupuestaria antes de preparar; no hay autorizacion para otro intento automatico.

Contabilidad del WIP: artefactos1.601.536 +provision fuentes/auxiliares2.097.152 +reserva20.971.520 = **24.670.208 adicionales**; acumulado **2.372.235.264**; saldo global **312.119.296**; saldo de esta cuota **185.044.992**. Libre en cierre41.017.004.032 (~38,20GiB). Las variaciones globales del volumen se observan independientemente y no se atribuyen a un proceso ni reinician el contador. Publicacion pequena cubierta por las provisiones retenidas, con verificacion final.

Los27 esquemas historicos,3323/Louis Pizza/XAMPP/original3318/respaldos y operaciones del intento8 no intervenidos. B2 del usuario conserva SHA2569bbb679adf77a25711aac9e2b9bc913697a6939c46cf4914d075aab6217f7e86 y queda fuera del commit. **Alpha.5, B4 abierto, sin6-B5/sincronizacion/autoridad productiva/merge.**

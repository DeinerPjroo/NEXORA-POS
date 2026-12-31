# 6-B4: validacion sin SQL — WIP local bloqueado

31/12/2026. Base/HEAD `7797515`, rama `wip/offline-license-b4-0481`, version0.48.0-alpha.5. B4 abierto; fase6 permanece7/26(26,92%). **No commit ni push de este trabajo. No copia completa ni preparacion/integral10. Cero conexiones SQL.**

## Diagnostico y cambios locales

La evidencia historica del contexto544c8c1e conserva154escrituras de `attempt10Running('package-copy')` durante la espera. No contiene las diferencias de sus ocho recorridos: no se afirma que todas fueran causadas por ese registro. Se reprodujo el mecanismo con archivos pequenos y la funcion real del guarda; ahora cada recorrido conserva hasta16diferencias de ruta, identidad y asignacion, con conteo de truncamiento.

`attempt10Check()` comprueba identidad/contexto/STOP/heartbeat sin escribir. El instalador lo utiliza en sus consultas frecuentes; los mensajes autenticados de admision/checkpoint y errores siguen siendo durables. El monitor agrupa su telemetria repetitiva en memoria durante el inventario y la publica al terminar; la vigilancia fisica continua cada100ms.

Para los dos diarios de heartbeat que necesariamente continuan activos se ensaya una cota **4MiB por archivo**, consistente con el maximo existente del lector. Se conserva el protocolo HMAC, frecuencia y vencimiento. El inventario mide todas las rutas y su asignacion observada, carga la cota completa desde la primera muestra y rechaza desaparicion, sustitucion o exceso. La excepcion solo admite los dos nombres exactos dentro del contexto experimental no-SQL; no se excluyen archivos. Comparar su asignacion contable reservada no equivale a afirmar que la asignacion fisica observada sea constante. Su uso completo sigue pendiente de aceptacion.

Se extrajo `copyPackageSources()` para que instalador y validacion utilicen exactamente la misma seleccion de fuentes. El nuevo perfil `5f5122d5-no-sql` solo admite contexto `directed`, proposito cerrado y cuota128MiB; no fue autorizado en el cliente PHP de DDL. No habilita preparacion SQL ni autoridad financiera.

## Resultados reales y limitaciones

| Ejecucion | Resultado |
| --- | --- |
| `b4-inventory-diagnostics-57518e6d-6d24-4a5e-8b32-bec0625292b6` |13pruebas de funciones reales/filesystem aprobadas: escritor repetitivo rechazado, espera quieta, crecimiento, identidad, aparicion/desaparicion, cotas activas, vigencia, reserva y EEXIST. No prueba integral del vigilante. |
| `b4-attempt10-1e82adf2-17aa-435f-ad65-33df9f63c0b9` |Arranque detenido por `SUPERVISOR_AC_REQUIRED`;0casos. Cierre/release confirmado. Usuario posteriormente confirmo conexion a corriente. |
| `b4-attempt10-309232e9-7b82-44f5-ab78-da4a24638abf` |13comprobaciones de componentes aprobaron antes del fallo: cableado anterior reproducido con guarda real, consultas sinlogs, diferencias, cotas, heartbeat firmado vencido, copia real13.260ms/2archivos/2lotes con monitor y vigilante, tres negativos de presupuesto. El recorrido completo fallo durante Firefox. |
| `b4-attempt10-cf9cc165-9865-4a6f-ae29-e7149f853c93` |Se repitio solo TLS. Generacion real de certificados/DPAPI y Firefox HTTPS con CA explicita funcionaron, pero el crecimiento posterior excedio la reserva20MiB: `OWNED_LIMIT`. Segmento completo **no aprobado**. |

En309232e9, el inventario de `owned` registro cambios concretos: `profile-tls-check/favicons.sqlite` paso de0 a32KiB y luego5MiB; aparecieron SHM/WAL, desaparecio journal y `places.sqlite-wal` paso de4KiB a1.839.104 y2.101.248bytes. Son escrituras reales del perfil, distintas del registro de espera. El inventario rechazo correctamente ocho recorridos inestables; la prueba HTTPS habia respondido200, pero su cierre encontro el STOP previo.

Se implemento una reserva explicita durante la actividad de Firefox y medicion completa posterior. La prueba exclusiva detecto que20MiB no bastan; no se aumento para aprobarla. La preparacion real conserva ese mismo cambio como **WIP no aceptado**. TLS se ejecuta en un hijo, como el instalador, para que DPAPI no bloquee el supervisor padre. No se modifico la confianza de Windows ni se desactivo TLS.

El primer archivo `first-failure.json` de309232e9 resume el error secundario del hijo; el error original y todas las diferencias sobreviven en `continuity-telemetry.jsonl` y en el resultado, sin sobrescribir esas evidencias. El arnes nuevo conserva separadamente error primario y secundario para ejecuciones futuras. No se afirma que la suite completa haya aprobado.

Los tres vigilantes22412/11320/1684 finalizaron y sus ultimos recibos autenticados confirman `released=true`, `power_request=false`; las instancias, bases y31esquemas historicos no se intervinieron. El marcador integral10 continua ausente. No se generaron pedidos, ventas ni pagos.

## Reconciliacion: bloqueo de cuota

**Defecto del arnes:** cada subensayo controlo su contexto con cuota128MiB, pero no incorporo los otros contextos nuevos antes de repetir TLS. La reconciliacion conjunta detecto el problema. No se considera aceptable ese control; falta un unico contador vivo que cubra todos los subensayos antes de admitir otro. Se bloqueo duraderamente la entrada a mas ejecuciones.

| Concepto | Bytes |
| --- | ---: |
| Historia aprobada, sin descuentos |2.788.433.920 |
| Archivos nuevos retenidos, estimacion4KiB |78.266.368 |
| Complemento de cotas de diarios ya admitidos, retenido |16.703.488 |
| Reserva general |20.971.520 |
| Provision codigo/evidencia/publicacion |2.097.152 |
| Reservas de dos segmentos Firefox no certificados, conservadas |41.943.040 |
| Adicional conservador conjunto |159.981.568 |
| Cuota de esta tarea |134.217.728 |
| Deficit de cuota |25.763.840 |
| Acumulado conservador |2.948.415.488 |
| Saldo global3GiB |272.809.984 |
| Libre fisico observado |40.054.247.424 (~37,30GiB) |

Se retiene el mayor entre la suma de los maximos aprobados38326272/70258688 y el inventario completo conjunto con cotas/reservas; no se reducen high-water ni reservas historicas. La cifra159.981.568 es un **cargo conservador**, no159MiB fisicos borrables: el estimado de archivos efectivamente retenidos es78.266.368. No se oculta el deficit ni se reinicia el contador. Documento/continuidad quedan dentro de la provision2MiB ya cargada; no autorizan nuevas pruebas ni publicacion.

Evidencia privada: `.runtime/b4-final-20261226/no-sql-5f5122d5-budget-blocked.json`. Incluye las cuatro rutas exactas medidas, cierres autenticados, maximos y previsiones. No auditoria masiva ni limpieza.

## Copia completa y siguiente alcance propuesto

Medicion de las fuentes reales de solo lectura: **10.137archivos**,55.333.690bytes logicos y **82.595.840bytes asignados estimados**. No existe un nuevo paquete completo aprobado. La reserva de copia vigente72MiB(75.497.472) es inferior a la propia carga util por **7.098.368bytes**, antes de controles y manifiestos; no se aumento silenciosamente. Los paquetes parciales no son reutilizables como completos.

Solo sumar esa carga util al cargo conservador actual exige **242.577.408bytes**, superior a128MiB, aun sin los pasos restantes. Por tanto, la copia se detuvo antes del primer archivo.

Prevision conservadora, **no autorizacion de gasto**:

| Componente futuro | Bytes |
| --- | ---: |
| Carga util completa |82.595.840 |
| Checkpoints: hasta3996publicaciones x8192 |32.735.232 |
| Canales, respuestas y registros: hasta1066lotes |18.591.744 |
| Dos nuevas validaciones navegador: propuesta48MiB cadauna, pendiente comprobar |100.663.296 |
| Cotas de nuevos diarios autenticados |8.388.608 |
| Codigo/publicacion adicional |2.097.152 |
| Futuro estimado |245.071.872 |
| Total del alcance, incluidos consumos conservados |**405.053.440** |

Los1066lotes contemplan limites64archivos/8MiB/1s dentro del lease existente900s; no se amplian ventanas. El presupuesto integral SQL posterior **todavia no esta acreditado**: primero faltan contador conjunto, una reserva de copia suficiente y aceptacion sinSQL. Una eventual cuota total400MiB cubriria esta prevision con14.376.960bytes de margen y seguiria dentro del maximo global3GiB; requiere autorizacion expresa y revalidacion, no esta habilitada.

Reutilizables: fuentes actuales, resultados parciales y pruebas de protocolos sin cambios. No hay artefacto completo para sellar/reutilizar. El futuro paquete deberia contener solo codigo, con manifiesto de hashes e identidad operativa/APP_KEY/credenciales/leases generados aparte; esa reutilizacion no se ha implementado ni validado.

APP_KEY, identidad, contratos de instalador y orquestador existentes se revisaron sin reconstruirlos. Servicios operativos, autenticacion empresarial, aprovisionamiento, helper financiero, revocacion y conciliacion siguen requiriendo pruebas SQL autorizadas posteriores; no se presentan como aprobados por esta tarea. Se mantienen ventanas600/720/900, reloj5s, inventario5s, checkpoint10s, vigilancia100ms y recuperacionEPERM.

**Esperar autorizacion.** Codigo local preservado; HEAD/remoto7797515. Sinalpha.6/cierreB4/6-B5/sincronizacion/autoridad financiera productiva/merge. Conservar intacto y fuera de publicacion el cambio del usuario en PHASE6_B2_LOCAL_NETWORK.md.

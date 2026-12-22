22dic2026: propuesta working10 autorizada y ejecutada; promocion independiente3323 verificada, Nexora operativo y cierre6-A4. [Resultado vigente](MAIN11_PROMOTION_20261222.md). No6-B1. El contenido inferior conserva la historia anterior.

Actualizacion18dic2026: limpieza autorizada ejecutada; [resultado y politica vigente](STORAGE_CLEANUP_20261218.md). Los inventarios y cifras inferiores son el registro historico previo; no autorizan mas eliminaciones.

# Recuperacion aislada 3318 y consolidacion 6-A4

18 diciembre 2026 - 0.44.0-alpha.2 - WIP; ninguna promocion ni fusion con main.

## Resultado y limites

La informacion de la instancia original pudo extraerse sin reparacion ni force_recovery. Una copia10.4.32 en3323 arranco, autentico, completo CHECK/FK y un apagado/reinicio limpio. Un respaldo logico de esa copia se restauro en un esquema NUEVO11.4.14/3322, con igualdad de152 hashes/conteos de tablas,646943 filas,417FK/cero huerfanos y115 migraciones. Los11 hashes operativos del ultimo control6-A3 son identicos. Laravel pudo consultar la restauracion mediante configuracion exclusiva del proceso, sin editar.env ni caches operativas.

Esto es una recuperacion verificada en laboratorio, no restablecimiento de la instalacion operativa.3318 original sigue offline;3321 no se intervino ni se eludio su guarda.3322 mantiene su proceso/laboratorios/mapas anteriores y contiene un esquema experimental adicional.3323 se apago por SQL SHUTDOWN con identidad comprobada al terminar. No iniciar6-B1 ni cambiar la conexion sin nueva autorizacion.

## Conservacion y evidencia privada

Directorio `.runtime/recovery3318-20261218` (excluido de Git):

- Original `.runtime/verify3319-20261213-233043-43d855`:412 archivos,964197531 bytes. No habia servidor con esa configuracion; listeners activos eran XAMPP3308 y laboratorio3322, con PID/path/config identificados. No se detuvo ninguno.
- `original-preserved.zip`:74265633 bytes, archivo completo con cada entrada extraida por streaming y SHA256 contrastado. Manifiesto individual `original-manifest.private.json`; despues del diagnostico los412 originales conservan hashes identicos. SHA256 ZIP `9f277432b3f915d8b8f11532cf83acebfb6a4c670945f0f682a7b2aa38f82c37`.
- Copia de trabajo `working10`, extraccion verificada antes de arrancar. Su configuracion y logs son propios; puerto3323 libre comprobado. No se usaron archivos10.4 dentro de11.4.
- `recovered-current.sql`:437549891 bytes, SHA256 `01d789e29eb7acd8d853558b6e9e4752b00e364bf646f5368726a1b2c3c28118`. Dump single-transaction/routines/events/triggers/hex-blob; importacion11.4 exit0 y hashes completos iguales. Este archivo concreto SI fue restaurado y comprobado.
- Logs externos de3318, eventos Windows, ACL, estado de disco, detecciones Defender, dump de fallo y archivos Aria/redo originales conservados. Credenciales/SQL/manifiestos privados no se publican.

No se afirmo exclusividad de handles de todo Windows: se comprobaron servidores y configuraciones; el rehash posterior verifica que la fuente permanecio estable durante la copia. No se borraron archivos, esquemas, caches, respaldos ni artefactos para ganar espacio.

Ultimo respaldo principal localizado en `.runtime/backups`: `nexora_pos-20261216-183408-35e2d0ee.sql`,437529116 bytes; suSHA256 registrado coincide. Los backups de6-A3 con156 tablas incluyen mapas y proceden del sandbox, no sustituyen un respaldo reciente de la instancia principal. El respaldo principal del16 no puede contener al menos1venta/1pago del17dic; estan presentes en la extraccion nueva. No se restaura el backup viejo sobre datos recientes. No se promete recuperar operaciones nunca confirmadas o no persistidas antes del fallo; no hay binlog habilitado para demostrar esos casos.

## Causa: hechos, hipotesis y limites

Confirmado:3318/mysqld10.4.32 PID7636 finalizo el18dic00:55:14 con excepcion0x80000003, offset0x643842, despues de redo9paginas y creacion de socket, antes de ready. No hay error de puerto ocupado en ese arranque. El minidump original de188310bytes coincide en fecha con el incidente y se conservo. Eventos anteriores de10.4.32 muestran el mismo offset/codigo;10.4.34 privado muestra0x80000003/offset0x647052. Esa similitud no identifica por si sola una causa comun.

La copia10.4 arranco con innodb-buffer-pool-load-at-startup=OFF y stdout/stderr propios, otra ruta y otro puerto. Despues de SHUTDOWN limpio se reactivo ON y arranco/cargo el buffer correctamente. **No se confirma corrupcion del buffer ni se demuestra que OFF solucione el origen**; no se modifico el parametro original. No se repitio indefinidamente el arranque original ni se repararon tablas.

InnoDB: recuperacion normal en copia,152CHECK OK y FK/hashes correctos. Aria/privilegios: autenticacion administrativa normal; global_priv/db/tables_priv/columns_priv/procs_priv CHECK OK. Primera consulta a mysql.db mostro advertencia de cola de archivo16784 frente16384 bytes, con statusOK; segunda consulta ya no mostro advertencia. No hubo REPAIR ni cambios manuales. Esta observacion no prueba perdida de privilegios ni causa de APPCRASH. No se copiaron privilegios internos10.4 sobre11.4.

Disco Samsung reporta Healthy/OK; eso no es una prueba exhaustiva de hardware. Espacio inicial~3,62GiB, final~1,58GiB: presion de almacenamiento confirmada, sin mensaje que demuestre disco lleno durante el fallo. Se detuvo la generacion de nuevas copias voluminosas. No hubo eventos coincidentes de almacenamiento/apagado entre los IDs consultados en los ultimos3dias; ausencia de evidencia no descarta interrupciones fuera de la ventana.

ACL permiten al propietario leer todos los archivos; no aparece acceso denegado en este arranque.14detecciones historicas Defender consultadas no mencionan Nexora; no se modificaron exclusiones ni antivirus. No se puede descartar cualquier interferencia a partir de ese resultado. XAMPP usa3308/config/datadir propios; no hay evidencia para atribuirle el fallo. Compartir el binario10.4.32 no significa compartir datadir.

Hipotesis pendientes: defecto/race nativo10.4 en Windows, condicion de arranque/vida del proceso/entorno, consecuencia de apagados no limpios o estado transitorio Aria. Para causa definitiva faltan analisis simbolizado del minidump y reproduccion controlada preservando la imagen original. No atribuir el incidente a corrupcion permanente, antivirus, XAMPP o hardware sin evidencia.

## Integridad y resultados financieros recuperados

Totales de la base recuperada, COP; incluyen simulacion y operaciones previas/posteriores, no solo el lote2700:

| Concepto                                    |                    Resultado |
| ------------------------------------------- | ---------------------------: |
| Tablas / filas                              |                  152 /646943 |
| FK / huerfanos                              |                       417 /0 |
| Migraciones                                 | 115; ninguna de6-A3 aplicada |
| Pedidos                                     |                         2726 |
| Ventas                                      |                         2712 |
| Total documentado de ventas                 |               253133500,0000 |
| Pagos / importe                             |         2921 /253133500,0000 |
| Devoluciones / importe                      |               84 /84000,0000 |
| Neto pagos menos devoluciones               |               253049500,0000 |
| Propinas asignadas a pagos / devueltas      |      2022000,0000 /2000,0000 |
| Saldo pendiente de ventas                   |                       0,0000 |
| Cajas                                       |         32cerradas /1abierta |
| Diferencias de cajas cerradas               |                    -500,0000 |
| Movimientos inventario                      |                        40516 |
| Compras / proveedores / clientes / usuarios |              90 /12 /500 /25 |
| Suscripciones Cloud                         |                            1 |

Saldo usa la regla existente SaleBalance (total menos pagos; refunded no reabre deuda). No implica que todos los pedidos tengan venta: pedidos sin cobrar son otro dominio. Ultima venta/pago persistidos17dic11:54:04, coincidentes con el control6-A3. Los hashes de todas las tablas tambien verifican existencias/lotes, Studio, Cloud, usuarios y configuraciones entre copia y restauracion; no se inventa una suma de unidades de ingredientes incompatibles. El primer intento de consulta de devoluciones uso total inexistente; se corrigio a amount/tip_allocation_amount y el resultado final anterior fue ejecutado.

La primera comparacion de hashes11.4 se lanzo antes de finalizar la importacion y dio diferencias parciales: NO se considera validacion aprobada. Tras exit0 se recalculo solo el destino;152tablas identicas. CHECK/FK finales11.4 y lectura Laravel aprobados; no se repitieron suites6-A1/A2/A3/A4 ni se generaron operaciones financieras nuevas.

## Alternativas A y B

| Criterio                | A:10.4 actual                                                                 | B:11.4 LTS independiente                                                                             |
| ----------------------- | ----------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------- |
| Datos recientes         | Copia completa recuperable; hashes coincidentes                               | Restauracion logica completa coincidente                                                             |
| Arranque                | Copia arranca y reinicia limpio; fallo original sin causa                     | Sandbox existente estable durante restauracion/lecturas; no prueba estabilidad indefinida            |
| Compatibilidad          | Motor actual del nucleo                                                       | Datos115migraciones y lecturaLaravel verificados ahora;6-A2 conserva pruebas previas, sin repetirlas |
| Seguridad/mantenimiento | Serie fuera de soporte; fallos recurrentes sin diagnostico definitivo         | Serie mantenida; requiere cuentas nuevas minimas y nueva instancia, no tablas internas antiguas      |
| Riesgo                  | Recurrencia no resuelta; promover copia fisica arrastra estado de privilegios | Menor dependencia del estado fisico antiguo; migracion mayor necesita aprobacion/prueba final        |
| Recuperacion futura     | Dump logico+restauracion y copias intactas                                    | Mismo procedimiento logico verificable, nuevas credenciales/perfiles                                 |

[Politica oficial MariaDB](https://mariadb.org/about/):10.4 termino mantenimiento Community18jun2024;11.4 dispone de mantenimiento hasta29may2029. Esto favorece B por soporte, **no demuestra que actualizar cure este APPCRASH**.

Snapshot de recursos no comparable como benchmark: copia10.4 recien reiniciada RSS116482048bytes/privada475394048; laboratorio11.4 con varios esquemas y carga de restauracion RSS616218624/privada563175424. No se deduce superioridad ni consumo normal desde procesos con uptime/cargas diferentes. Se conservan las mediciones equivalentes6-A2 existentes.

## Prevencion y cambios seguros

El iniciador existente3318 ahora rechaza menos2GiB libres, conserva mutex/identidad/datadir fijo y comprueba hasta20s la disponibilidad. Un proceso terminado, timeout o listener sin autenticacion/identidad verificada produce error; no se reinicia ni mata automaticamente. Antes solo esperaba3s y devolvia exito tras solicitar el arranque, aun sin ready. Guarda de disco ejecutada con funciones de procesos simuladas: rechaza antes de Start-Process; AST PowerShell OK. El camino de arranque real3318 NO se ejecuto con el script modificado; debe validarse al aplicar una recuperacion autorizada.

Estrategia propuesta, no automatizacion activada: healthchecks identidad/recovery/disco/autenticacion y alertas locales; parada por SQL SHUTDOWN con PID/config verificados; respaldos logicos diarios y privados cifrados fuera de htdocs, manifiestos, verificacion SHA y restauracion periodica a esquema nuevo. Exigir espacio suficiente para dump+restore+logs+margen; no usar2GiB como garantia suficiente para migrar. No instalar servicios/tareas globales sin autorizacion. Futuro administrador Nexora debe supervisar sin reintentos ciegos y sin intervenir servidores ajenos; no se implemento el servidor6-B1.

## Propuesta de aplicacion definitiva: requiere autorizacion

Recomiendo B por soporte y separacion del estado fisico antiguo, con A como via transitoria documentada. Antes de promover: disponer de al menos6GiB libres en destino o volumen privado alternativo autorizado (umbral operativo propuesto, ajustar al tamano real); conservar archivos actuales. Preparar instancia11.4 independiente, puerto libre y datadir nuevo, cuentas minimas propias; restaurar el dump verificado, repetir solo identidad/hashes/FK/lecturas/smoke de operaciones afectadas y apagado/reinicio. Validar comprobantes/adjuntos por sus rutas privadas existentes sin moverlos ni exponerlos.

Solo despues de aprobacion cambiar la conexion operativa; no reutilizar el datadir original ni copiar binarios/privilegios internos entre versiones. Reversion: detener escritura en nueva instancia y preservar sus datos recientes; no apuntar sin mas a3318 antigua ni sobrescribirla. Evaluar retorno mediante extraccion logica compatible, conciliando operaciones nuevas. No prometer rollback fisico entre versiones.

## 6-A4, rama y 6-B1

Electron queda aprobado por el propietario como tecnologia preferente, sujeto a seguridad/empaquetado/hardware pendientes. Tauri permanece alternativa si tamano de distribucion, politica WebView2 o costos de mantenimiento justifican reconsideracion con pruebas equivalentes. Nexora Print sigue componente independiente; no impresion fisica certificada.

Se reviso la rama `wip/desktop-a4-evaluation-0440` contra main: laboratorio aislado, documentos/capturas, versiones frontend; no cambios del diseno Terminal ni dominios financieros. Este incremento agrega diagnostico documentado y guarda de inicio. Sin merge, forcepush ni eliminacion de ramas. Main estable0.43.0 conservado. EvaluacionA4 consolidada y decision Electron aprobada; disponibilidad operativa sigue bloqueada hasta promocion autorizada.6-B1 NO iniciado.

Propuesta6-B1 despues de restablecer infraestructura: cliente fino Electron con origen autorizado, perfiles privados, bloqueo/salida administrativa, actualizaciones/firma a definir y contrato de impresion independiente; reutiliza API/negocio. No Sync/Mobile/offline ni motor definitivo implementados por esta autorizacion.

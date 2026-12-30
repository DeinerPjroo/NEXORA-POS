# 6-B4: inventarios completos en puntos seguros

30/12/2026. Autorizacion cb9db8bf; base c5e8b6e. Version 0.48.0-alpha.5, B4 abierto hasta completar la aceptacion real. No cambia la autoridad financiera, las ventanas 600/720/900 segundos ni el limite temporal de cinco segundos.

## Arquitectura

Vigilancia independiente cada 100 ms de contexto, STOP, espacio fisico y comunicacion. El inventario asincrono cede el bucle de eventos: dos grafos completos de nombres, identidad, tipo y asignacion estimada, hasta ocho recorridos y cinco segundos por grupo. No utiliza mtime/ctime como criterio de estabilidad; conserva las modificaciones observadas y los maximos por identidad. Rechaza enlaces, solapamientos y muestras incompletas. La estimacion redondeada a 4 KiB no se presenta como asignacion NTFS exacta.

Git y codigo se inventarian completamente al vencer cinco segundos desde la muestra anterior; cada admision requiere vigencia maxima de diez segundos y reserva explicita de 20 MiB. Los recursos nuevos y registrados se inventarian en puntos seguros. Durante DDL no se presenta una medicion parcial como completa: se conserva la reserva existente de 96 MiB y el lease de 20 segundos, con vigilancia fisica independiente. Cada checkpoint posterior exige un inventario comenzado despues de la solicitud. No se admite la siguiente unidad si falla la medicion. Directorios desconocidos o recursos registrados desaparecidos detienen el contexto; las desapariciones de archivos se registran sin acreditar eliminaciones.

El coordinador asincrono reutiliza el protocolo DDL autenticado existente. Los consumidores Node/PHP e instalador validan el checkpoint vigente, identidad, presupuesto y contador historico, sin fallback a politica1. El estado de inventario se conserva con SHA256 para la transicion preparacion/integracion. El publicador atomico y la recuperacion EPERM anterior permanecen intactos.

Cobertura: Git completo; repositorio sin los directorios protegidos de runtime, configuracion personal y dependencias instaladas; archivos compartidos del laboratorio; contexto propio; artefactos de esta tarea; y recursos nuevos declarados antes de crearse (esquemas, logs, paquete y exchange). Los esquemas historicos se conservan y no se recorren internamente. Los padres controlados detectan entradas nuevas no registradas. Las variaciones globales siguen como observaciones independientes.

## Prerrequisitos aprobados

- Inventario real: Git 507,10 ms y repositorio 398,02 ms; dos recorridos por grupo, vigilancia activa. Evidencia `b4-coverage-0616d43e`.
- Regresion de inventario vigente: 11 casos; Git 2.787,99 ms con 101 ticks rapidos, incluido STOP durante recorrido. Evidencia `b4-inventory-check-5de55780`.
- Supervisor y Node/PHP: 12 controles aprobados, con rechazo de checkpoint incompleto, vencido e historia alterada. Evidencia `b4-supervisor-check-4989086f`.
- Coordinador asincrono: tres recorridos reales de archivos/procesos (normal y persistencia, STOP/sucesor rechazado, perdida de comunicacion). Evidencia `b4-safe-ddl-1cdd4054`.
- Orquestador afectado: 26 escenarios simulados aprobados, sin SQL ni sello integral. Evidencia `b4-flow-simulation-9df20df2` y `flow-approved-cb9-final.json`.
- EPERM: se reutilizan ocho pruebas nativas y seis contratos; publicador sin cambios. La reproduccion experimental no identifica al responsable del bloqueo historico.

Se conservan los intentos fallidos de pruebas pequenas: ruta de disco del test PHP, contrato `complete` del supervisor, temporizador STOP del test y publicacion wx de evidencia ya existente. Se corrigieron antes de la preparacion real; no se reescribieron sus evidencias ni se reutilizo un contexto cerrado.

## Presupuesto y ejecucion

Piso aprobado 2.199.375.872 bytes; cuota adicional 209.715.200; cap global 2.684.354.560. Reservas historicas intactas. Prevision completa conservadora **206.356.480 bytes**; espacio libre previo **41.224.130.560 bytes**, sobre los pisos 9/8 GiB. No hubo limpiezas.

Sello `monitor-approved-cb9.json`: hashes de fuentes/evidencias, 835.584 bytes de artefactos nuevos medidos y 143.360 bytes superiores de fuentes, incluidos en la contabilidad. Contexto nuevo **78e3d6ea-5efd-4a2e-bcaf-0b110f21d3a9**, exclusivamente 3322.

## Resultado definitivo: detenido antes del integral

La unica preparacion avanzo hasta **60 checkpoints aprobados** del fixture Local `nexora_test_630c1a385e2f853b`. Consulta posterior solo de ese fixture: **58 migraciones, cero pedidos, cero ventas y cero pagos**. La siguiente unidad estaba identificada como `migration:2026_11_30_000056_add_recipe_commercial_rules`. Se detuvo con la primera excepcion **INVENTORY_DEADLINE / Full inventory deadline** en la rama de inventario de grupos de baseline; no fue un limite presupuestario ni un fallo financiero.

Ultimo checkpoint completo: **16:21:03.324 UTC** (11:21:03.324 Colombia), secuencia199, adicional47.525.888, libre41.201.090.560. Ultima muestra fisica:16:21:04.498 UTC. Primera excepcion:16:22:51.837 UTC. Hay **107.339 ms sin muestras fisicas** entre esas dos ultimas referencias. La herramienta de ejecucion tambien perdio su sesion en ese intervalo. Esta coincidencia **no demuestra** que la herramienta, Windows, otro proceso o una ruta concreta causara el bloqueo. No se guardaron el nombre del grupo ni el tiempo monotono exacto del inventario fallido; el valor esperado es <=5.000 ms y el rechazo acredita que no se completo dentro de esa ventana. La causa del intervalo sigue pendiente. No se altero el reloj ni se amplio el plazo.

Limitacion diagnostica observada: `storage-failure.json` conserva por referencia el checkpoint inicial del adaptador externo; `storage-latest.json` y `ddl/first-failure.json` conservan correctamente la ultima muestra199. Se usan estas ultimas para el cierre, sin reescribir las evidencias originales. La clasificacion general del coordinador sigue siendo `ddl_coordination_error`; el registro de almacenamiento distingue `storage_measurement_error` con el codigo exacto. Pendiente mejorar esa instrumentacion antes de otra autorizacion real.

Contexto cerrado; rutina de revocacion completada y consulta autenticada confirma **cero cuentas temporales presentes**. No quedan procesos propios Node/PHP de preparacion. El fixture se conserva incompleto. No se creo Cloud, paquete, TLS ni Firefox de negocio; **marcador integral10 ausente**, ninguna asercion financiera ni segunda preparacion. Los 26 esquemas anteriores siguen presentes y se conserva el nuevo como numero27.

Medicion posterior de lectura, sin reabrir el contexto: recursos propios actuales19.206.144 bytes; crecimiento positivo compartido8.192. Git510,95 ms, repositorio288,34 ms y compartidosSQL825,91 ms, dos recorridos completos por grupo. Ninguna desaparicion de entradas historicas controladas. Se retiene ademas **toda la reserva DDL admitida de100.663.296 bytes** porque su checkpoint posterior no quedo certificado; no se descuenta ni se afirma cobertura del intervalo sin muestras.

Cierre conservador: maximo previo47.525.888 +reservaDDL100.663.296 = **148.189.184 bytes adicionales** (141,32 MiB), incluidos los20MiB ya reservados para evidencia/publicacion. Acumulado **2.347.565.056**; remanente global **336.789.504**; remanente de esta cuota **61.526.016**. Libre **41.198.075.904** (~38,37 GiB). Evidencia durable: `.runtime/b4-attempt10-78e3d6ea-5efd-4a2e-bcaf-0b110f21d3a9/final-budget-cb9.json` y `post-stop-sql.json`. No se certifica una estabilidad integral ni cobertura durante la interrupcion.

Se publica solamente WIP con alpha.5 y B4 abierto, si las guardas finales lo permiten. Antes de otra preparacion se necesita autorizacion nueva y acotar el intervalo con instrumentacion de grupo, duracion monotona y continuidad de la vigilancia. No se repetira automaticamente.

3323, Louis Pizza, XAMPP, original3318, respaldos y 26 esquemas anteriores fuera del alcance de escritura. B2 del usuario conservado con SHA256 `9bbb679adf77a25711aac9e2b9bc913697a6939c46cf4914d075aab6217f7e86`. No 6-B5, sincronizacion, autoridad productiva ni merge.

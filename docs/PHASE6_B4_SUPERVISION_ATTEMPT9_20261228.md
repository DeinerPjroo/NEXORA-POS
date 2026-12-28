# 6-B4: supervision explicita y noveno intento - 28/12/2026

Version0.48.0-alpha.5, rama wip/offline-license-b4-0481. Correcciones posteriores al8 sobre0118ec5 conservadas; cambio previo del usuario en PHASE6_B2_LOCAL_NETWORK.md intacto y excluido de publicacion. Esta primera revision es el WIP de correccion autorizado: **el noveno intento aun no se ha ejecutado**.

## Correccion y alcance

B4Supervision.php y b4-supervision.mjs validan intento9,UUIDv4, ruta exacta bajo runtime/supervision, ausencia de redirecciones, SHA256 del manifiesto y correspondencia de la se?al activa. No consultan stop.json historico ni lo usan como fallback. Se?al ajena/malformada, ruta ausente o identidad/hash incorrectos detienen de forma segura. Los manifiestos dirigidos no pueden iniciar el coordinador/finanzas integrales.

La identidad se pasa expresamente en los entornos aislados Node/PHP (incluido el helper financiero y workersHTTP), no por herencia supuesta. Coordinador, provisionadorSQL, testsLocal/Cloud, supervisorLocal, transportesPHP, puente de identidad y custodia experimental participan. SupervisorLocal deja de aceptar trabajo y usa su drenaje existente cuando se cancela; Cloud deja de aceptar solicitudes y conserva el drenaje del padre. Los workers reciben el mismo contexto; su ciclo de vida y drenaje siguen bajo sus supervisores, sin escritor financiero nuevo. La invalidacion MFA de LocalNetwork::issuer no se modifica.

El helper financiero valida supervision y presupuesto antes del bootstrap y en cada iteracion de la espera natural; mantiene las guardas existentes de CLI/testing, lease/actor/tenant,900segundos y confianza comercial. No se cambia la tolerancia5segundos, TLS,MFA,permisos,idempotencia ni los contratos. No se habilitan operaciones ordinarias/productivas.

## Comprobaciones ligeras

12casos aprobados sinSQL ni fixtures: se?al historica no detiene contexto nuevo y permanece intacta; se?al activa detiene Node/PHP; falta de ruta, ruta incorrecta, otrointento, otraidentidad, hashincorrecto eIDausente rechazados; se?al ajena no ignorada; Node->Node->PHP con entorno aislado conservaID; limite fisico/acumulado financiero; cancelacion conserva errorprimario y drena proceso propio. Rechazo adicional de presupuesto sincampos validado. Sintaxis PHP/Node y Pint/Prettier solo afectados.

Auditoria estatica13consumidores confirma rutas activas explicitas y ausencia de fallbackhistorico. No se presenta como prueba de todos los procesos reales: los recibos de la integracion comprobaran identidades efectivamente usadas. Evidencia en supervision-directed-result.json y supervision-consumer-audit.json. Las19comprobaciones originales se reutilizan, no se reejecutan ni sobrescriben. Evidencia estricta de filtros verificada nuevamente sinSQL; sin suites generales/TLS/TS/build repetidos.

## Preservacion y presupuesto previo

SELECTsolo3322 confirma que ambos fixtures del8 mantienen sus registros: venta110.0000,abono40.0000,propinaasignada4.0000,saldo70.0000,cajaabierta1040.0000; sin duplicados ni operaciones completadas.15fixtures anteriores y evidencias retenidos; usuarios/cuentas anteriores no reactivados.

Maximo2.147.483.648bytes. Historico1.616.547.840, crecimiento positivo155648, reserva correccion/evidencia4194304 ypublicacion16777216: piso retenido **1.637.675.008bytes**. Pico integral176160768(168MiB), remanente tras pico333647872bytes. Contabilidad no reiniciada ni reducida por espacio externo. La primera lectura8.54GiB no permitia iniciar; lecturas posteriores recuperaron margen externamente, sinlimpieza, hasta18.661.314.560bytes libres en esta muestra. Volver a medir >=9GiB antes de fixtures, conservar8GiB durante todo el intento.

No caches borradas, Node desconocidos detenidos, servicios/globalesWindows modificados ni intervencion3323/Louis/XAMPP/original3318/respaldos. Nuevo contexto y registro global exclusivo attempt9-execution impiden reutilizar el intento. El coordinador rechaza cualquier flag distinto de --attempt=9. Sin decimo automatico.

## Pendiente

Publicar este WIPalpha.5 si guardas permiten; despues crear solo contexto de supervision y fixtures nuevos indispensables para UNICO9. Completar recorrido realCloudHTTPS/MFA,LocalMFA/dispositivo/grant,Cloudapagado,vencimientonatural,continuidadfinanciera,pagosmixtos/devoluciones/cocina/caja,revocacion/acuses/liberacion yreinicio/persistencia. Solo si todoaprueba publicaralpha.6 ycerrarB4experimental; si falla detener/publicardiagnostico. NoB5/Sync/produccion/merge.

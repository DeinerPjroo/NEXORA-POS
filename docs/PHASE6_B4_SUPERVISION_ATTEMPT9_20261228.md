## Actualizacion dirigida posterior (sin nueva integracion)

Ver [diagnostico/continuidad](PHASE6_B4_CLOUD_LOGIN_DIAGNOSTICS.md): instrumentacion sanitizada y8casos sinSQL aprobados; causaHTTPoriginal pendiente de reproduccionSQLautorizada. Sin10 ni reapertura del9.

# Resultado vigente: noveno intento fallido y detenido

**0.48.0-alpha.5; 6-B4 sigue abierto. No alpha.6 ni decimo intento.** WIP de correccion publicado antes de ejecutar:82bb669a94eb85b7e6ca585656923f9f507cfabc. A continuacion, resultado real del UNICO9; mas abajo se conserva la revision WIP previa como historia.

## Ejecucion y error observado

Coordinador18656,28/12/2026 **11:46:40-11:55:14 Colombia**, exit2/failed; stop_reason=null. LocalPHPUnit1test/7aserciones/1error,408.680s; runner445.328s. CloudPHPUnit1test/2aserciones/1error por cancelacion,208.323s; runner210.558s. No suites aprobadas.

Error primario: Symfony\Component\Process\Exception\ProcessTimedOutException en LocalCommercialRuntimeTest:59/176: `local-server/lab-browser.mjs` excedio150segundos. Error original conservado durante cleanup; no se aumento el limite ni se repitio el browser.

Evidencia del browser del intento9, no de capturas previas:

- cloud-failure-status.json actual16:55:06.568Z: URL https://127.0.0.1:5470/cloud/ingresar; solicitudes /api/v1/cloud/me, /api/v1/cloud/csrf y /api/v1/cloud/login; pageerrors=[]; ninguna solicitud MFA.
- cloud-failure-private.png actual16:55:06.566Z: interfaz de login con mensaje **No se pudo completar la operacion de plataforma**. Password/credencial enmascarados; datos exclusivamente ficticios.
- Historial de perfilcloud confirma ultima visita a ingresar en esta ejecucion; visitas a empresa pertenecen al8, no cuentan como paso9 aprobado.
- browser-cloud-result.json y capturas cloud-real-desktop/mobile conservan fecha16:11 del8: **no se atribuyen al9**.
- AuditoriaSQL del Cloudficticio: ultimos eventos de registro de instalaciones11:52:03; no aparece nuevo exito de login/MFA posterior en el segmento consultado.

**Limite del diagnostico:** no se guardo el status/body de la respuesta al login ni stderr del workerPHP (el transporte lo consume sin conservarlo). Por tanto no hay evidencia para atribuir la causa interna a clave incorrecta, MFA, CSRF, TLS o rechazos de supervision. El punto exacto confirmado es login sin transicion MFA seguido de espera hasta150s. Una investigacion futura necesita respuestas/status/duraciones por etapa y errorPHP sanitizado; no ampliar timeout ni relajar controles para conseguir un aprobado.

## Supervision corregida: que quedo demostrado

12pruebas ligeras y el rechazo adicional de presupuesto incompleto aprobaron antes de SQL; auditoriaestatica13consumidores.19checks originales reutilizados sin reejecucion. En ejecucion real:114recibos,todos con la mismaidentidad9;3workersPHPCloud validaron contexto antes del kernel (16:52:31/35/36Z). No se?al activa ni rechazo de identidad/ruta registrado.398muestras de presupuesto permitidas,0rechazos. Stop7/8 historicos intactos, sin fallback en consumidores activos.

El helper financieroPHP nuevo **no se inicio** en9; su propagacion se valido en pruebas dirigidas aisladas, no en el recorrido financiero completo. El rol financial-storage presente desde el evaluador solo registra la guarda de disco y NO demuestra autoridad financiera. No declarar completa la validacion integral por esos recibos.

## Alcance funcional real

Alcanzados: runtimeLocalHTTPSready, inicializacionDPAPI, enrolamiento comercial, manifiesto1 firmado recibido y replay asertado, estadoactive y financial_operations_enabled=false. CloudHTTPS sirvio la interfaz y llego al POSTlogin. No quedaron aprobados CloudMFA/panel ni renovacion2 en9. Tampoco se alcanzo vinculacion/MFALocal, invalidaciones/grants/paneloffline, vencimientonatural, pagos/devoluciones/cocina/caja, revocacion/acuses/liberacion ni reinicio final. Evidencia del8 se conserva y se distingue de lo ejecutado en9.

## Datos conservados y cierre

Nuevosnombresunicos: Localnexora_test_6b762ffd5725018b yCloudnexora_test_30b2f145ba9e90e8,125migraciones cadauno;2usuariosLocal/1Cloud; ambos0pedidos/ventas/pagos/cajas/commanda/vinculos/grants/recibos de identidad. Dos cuentas temporalesSQL revocadas.17fixtures acumulados retenidos. SELECTdiagnostico solo3322; sin completar ni reusar los datos de8.

Comparacion antes/despues de8 identica:venta110.0000,tip10.0000,abono40.0000,tipasignado4.0000,saldo70.0000,cajaabierta1040.0000,0refunds. No se presenta como aprobado el escenario financiero inconcluso del8.

Localruntime73fa56de-1b8b-4491-8749-e1879d642590: stop.requested16:55:08.814Z,stop.complete16:55:10.550Z. CloudPID27940:orderly=true/workers0,16:55:10.848Z. Sin listeners propios5470/5468/5218/8038/5297 al comprobar.3322 sigue disponible11.4.14/recovery0; no se detuvo el motor compartido. La cancelacion del padre no oculto el timeout original y no aparecio error secundario de drenaje. Tras confirmar el cierre se retiro el contexto activo con su propia se?al9, motivo attempt9_failed_closed_after_orderly_drain; esto ocurre despues del fallo y NO es su causa ni una parada por almacenamiento. No se modificaron se?ales historicas.

## Almacenamiento y preservacion

Piso al inicio1.639.800.832bytes, libre18.657.009.664bytes, pico previsto176.160.768; despuesdelpico quedaban331.522.048bytes bajo2GiB. Censo propiofinal1.769.373.696; totalconservadorincluyendoguardaalpico **1.771.167.744bytes**; limite2.147.483.648, remanente**376.315.904bytes (358.88MiB)**. Libre final18.543.083.520; minimo18.525.650.944bytes (17.254GiB), superior a8GiB en todas las398muestras. No reinicio/descenso artificial del censo ni ampliacion; reserva de publicaciones16MiB retenida cubre WIP+diagnostico, cuyos cambios reales son pequenos. Volver a medir antes de cualquier futura accion pesada.

26originales protegidos coinciden (puntos budget/coordinator comparados con copias archivadas originales). Venta/abono8 iguales yB2delusuario intacto. Sin cachelimpieza, Node desconocidos detenidos, Windows/TLSglobal/reloj/firewall modificados. Ninguna intervencionSQL en3323,Louis,XAMPP,3318 orespaldos.

## Continuacion y evidencias

Se detiene implementacion/integracion; solo se publica este diagnostico si pasan guardas. No hayfixdelogin aplicado despues del fallo, no se ensaya otroperfil ni se repite la solicitud. Requiere autorizacion para investigacion dirigida y cualquier intento10. NoB5/Sync/produccion/merge.

Evidencia en .runtime/b4-final-20261226/: attempt9-prerequisites.json,attempt9-diagnosis.json,attempt9-read-only.json,attempt9-cloud-audit-read-only.json,attempt9-prior-fixtures-baseline/after.json,budget-after-attempt9.json,integrated-attempt9.private.log,cloud-failure-status.json,capturaenmascarada,contexto/recibos en supervision/,artifacts-attempt8-before9/ ycoordinator-attempt8.private.json. Intercambio:.runtime/b4-exchange-70cdd6d083fe6d97/; paquete:.runtime/local-server/73fa56de-1b8b-4491-8749-e1879d642590/. Todo conservado.

---

# Revision WIP previa al noveno (historia)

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

# 6-B4: continuidad y diagnostico dirigido de login Cloud

Estado28/12/2026: **0.48.0-alpha.5, B4 abierto; no decimo intento**.

## Continuidad recuperada

HEAD inicial419a1610da841f3c3f4ca9c8956c458f3a196116, confirmado tambien en remoto. Al iniciar solo existia la linea vacia previa del usuario en PHASE6_B2_LOCAL_NETWORK.md; no se toco. AGENTS,PROJECT_STATE,HANDOFF,roadmap y rutas recientes de evidencia seguian en el diagnostico publicado del9. No constan resultados posteriores de los dos prompts mencionados (diagnostico dirigido y actualizacion tras liberacion manual); no se presumen completados ni se revirtio trabajo. Las correcciones actuales son nuevas en esta revision.

La medicion de disco actual confirma el margen informado por el usuario. Se registra como liberacion manual externa, no ahorro de esta tarea y no descuento del consumo de estabilizacion. Sin auditoria extensa ni limpieza.

## Causa confirmada y causa pendiente

Confirmado del9: helperCloud agotado a150s, ultima ruta /cloud/ingresar yPOST/api/v1/cloud/login; UIerroroperacion, sinJavaScriptErrors ni solicitudMFA. El transporte descartaba stderrPHP y no guardaba status/duracion/respuesta por etapa. Por ello **codigoHTTP, duracion del login y excepcionPHP originales no son recuperables de los artefactos disponibles**.150s es el limite global del helper, no una duracion demostrada del request. La causa interna de autenticacion sigue pendiente; no se etiqueta como password,CSRF,MFA,TLS o supervision sin evidencia.

No se realizo replay contra los17fixtures ni se reabrieron cuentas. Los ultimos resultados de venta/abono8 siguen siendo los verificados al terminar9; esta tarea no conectoSQL ni vuelve a afirmar una verificacion financiera nueva.

## Correcciones dirigidas implementadas

- PHPCLI emite marcadores con etapa,tiempo monotono,clase/codigo de excepcion,SQLSTATE si existe yestadoHTTP. Captura errores antes del kernel ycallbacks Laravel reportable/renderable que delegan el comportamiento normal. Mensajes, argumentos, trazas,queries,headers,cookies ybodies no se registran.
- Node conserva solo marcadores de esquema cerrado desde un bufferstderr acotado16KiB. Correlaciona requestID, ruta clasificada sin parametros/IDs, statusHTTP externo yPHP, duracion,exitcode,senal ycausa de transporte (timeout/protocolo/spawn/limite/cierre). Registra finish oclose una vez; fallo de logging no sustituye el error original. No modifica headers/sesiones/CSRF ni convierte errores de worker en respuestas exitosas.
- Browser registra etapas sanitizadas ycomprueba login antes de buscarMFA. **Cloud devuelve200+mfa_required=true; Local usa202**. El limite global150s yworkerPHP45s no cambian; la espera de respuesta se acota a50s(45s+5s de transporte), con ambas promesas observadas para conservar el errorprimario. No se amplian timeouts para aprobar.

Instrumentacion exclusivamente del laboratorio existente, sin ruta publica ni cambios de autenticacion/roles/finanzas de la aplicacion.

## Pruebas ejecutadas

8casos nuevos aprobados: stderr no marcado/malformado descartado; allowlist sin secretos; errorprimario conservado frenteasecundario; excepcionPHPnativa sanitizada; stdoutJSON limpio; respuesta200 seguida de fallo terminate distinguible; contratoCloud200 vsLocal202; rutas sinqueries/IDs.0conexionesSQL,0fixturesSQL,0loginreal reproducido. Sintaxis Node/PHP yformato solo afectados. No suites generales,TS/build,Playwright ni19/12checks anteriores repetidos.

El primer probe usaba php-r y devolvio255 sin pasar por el handler en este entorno. Se cambio el arnes para ejecutar archivosPHP como el transporte real, conservando las mismas aserciones: luego aprobaron8/8. No fue reproduccion del falloCloud9 ni correccion demostrada de ese login. Artefactos nativos minimos conservados en runtime; no eliminados.

## Revision preventiva del recorrido pendiente

| Componente | Revision dirigida y riesgo |
| --- | --- |
| Sesion/CSRFCloud | Cookie/table/guard propios,CSRF antes dePOST; no mezclarlos conterminal. Falta validar respuesta real conSQLautorizado |
| MFACloud/Local | ContratosHTTP diferentes200/202; issuerMFAinvalida dispositivo, grantobsoleto se comprueba separado |
| Aprovisionamiento | Reutiliza currentDevice yrecibos; no se rehacen correcciones ya publicadas |
| PanelconCloudapagado | ClienteLocal persiste sesion/grant, Cloud debe quedar cerrado conrecibo; requiere repetir solo dentro de futura aceptacion integral |
| Supervision | Contextoexplicito validado ypropagado; senal9cerrada no reutilizable. No fallbackhistorico |
| Tiempo/finanzas | Contrato sintetico600s, proceso financiero720s,autoridad900s; comparar vigencia restante antes de autorizar nuevo recorrido. No tocar reloj/5s |
| Pagos/devoluciones/caja | Abono40+mixtos30/40,refund5 ytip1; objetivos110/105/caja1065 son expectativas del test, NO resultados nuevos |
| Cocina | Ticket se crea antes deexpiry; transiciones existentes soncontinuidad, no nueva deuda; pendiente en integral |
| Revocacion/acuse | operation_uuid de emision ya se usa enacuse; revision/digest/tenant/sucursal deben coincidir. No generarnuevoUUID aleatorio |
| Liberacion | Exigeacuse,deadline yMFA, ysecurity_hold=false. Rotacionordinaria esta separada de compromiso; no se elimina elhold |
| Reinicio/persistencia | IdentidadDPAPI yjournal/revisiones deben sobrevivir; no restaurar/renovar autorizaciones viejas para aprobar |
| Apagado | Preservar errorprimario ydrain; cierre no depende de conceder nuevos derechos operativos |
| Proximo intento | Runner/registro/selecciones de escenario admiten solo9. Habilitar10 sin revisar TODAS las selecciones reintroduciria emisor=usuarioMFA o presupuestos incorrectos. No se habilito10 |

Esto es revision de codigo/contratos y reutilizacion de evidencia, no nuevas pruebas integrales aprobadas. No se encontro una nueva inconsistencia de negocio confirmada que justifique modificar pagos/caja/cocina.

## Almacenamiento y presupuesto

MuestraUTC2026-12-28T22:42:59.439465+00:00: libre18327986176bytes (17.069GiB). Los17directoriosSQLhistoricos siguen presentes; solo metadatos, sin consultar tablas ni manipular datos. Evidencia19SHA original intacta.

Historico conservador1.771.167.744bytes; crecimiento positivo de raiz36864; reserva correccion/evidencia4194304 ypublicacion16777216. Total conservador conreservas **1.792.176.128bytes**, limite2.147.483.648 yremanente **355.307.520bytes (338.85MiB)**. No se reinicia contabilidad ni se descuenta espacio liberado manualmente. Piso fisico8GiB; recomendado9GiB antes de cualquier reproduccion/integracion autorizada.

## Propuesta minima que requiere autorizacion

Para confirmar el login: **1fixtureSQL nuevo en3322 (seria el18), hasta64MiB adicionales**, datos ficticios, cuenta temporal conDDLsolo para migraciones yDMLdespues, contexto nuevo exclusivo de diagnostico. No se reutilizan los17, laidentidad9cerrada ni la autorizacion de integracion. Usar los guardas existentes del laboratorio yregistrar el diagnostico de forma explicita; no ampliar una whitelist para admitir datos reales.

Recorrido: transporte NodeHTTPS->PHP real, CA validada porclienteHTTPS, cookiejar nuevo, me/CSRF/login/MFA ynegativoCSRF acotado. Capturar solo status/duracion/etapa/excepcion sanitizada. Sin Firefox al inicio, sin paqueteLocal ni pedidos/finanzas ni revocaciones comerciales. Reutilizarbinarios/componentes; TLSloopbacktemporal, sinconfianzaWindows/firewallglobal. CuentaSQL se revoca yservicios se drenan; fixture/evidencia se conservan.

Prevision64MiB: esquema/migraciones26 +sesiones/cache/logs8 +TLS/config2 +contingencia28. La viabilidad del aprovisionamiento yregistro se confirma antes de crear el fixture. Remanente proyectado tras esta propuesta:288.198.656bytes(274.85MiB); no esta gastado ni autorizado todavia. Si no cabe se detieneantes, sinampliar tope. No es decimo intento integral yno lo autoriza.

**Preparacion real para10: NOlisto.** Bloqueos: falta respuesta/exception real del login; aprobacion del diagnosticoSQL minimo; registro explicito de otra ejecucion yrevision completa de sus selectores antes de una futura autorizacion integral. El presupuesto restante por si solo no autoriza ejecutar.

## Verificacion de conservacion antes de publicar

Manifiesto protegido de26entradas:24coinciden en su ruta original; budget-and-browser.json ycoordinator.private.json cambiaron durante los intentos posteriores ya documentados yconservan copias historicas exactas porSHA256 enartifacts-attempt7-before8. No se sobrescribio el manifiesto ni se presenta26/26coincidente enlasrutas actuales. El cambio previoB2 permanece excluido.

## Reproduccion minima autorizada: preparacion y bloqueo de infraestructura

El usuario autorizo un fixture nuevo3322 y hasta67108864bytes adicionales. No autorizo el decimo intento. Se preparo un contexto separado cloud-login con UUID/SHA/ruta propia, sin reutilizar9, ni habilitar financiera/Local. Evaluador existente conserva fixture y revoca cuenta; solo para este contexto, permisos de migracion limitados al esquema y DML solamente tras migrar. ClienteHTTPS valida CA, cookies solo en memoria, recuperacionMFA real, resultados sanitizados. APP_KEY nueva e independiente por ejecucion; no navegador.

**No ejecutado contraSQL.** El iniciador evaluation-database.ps1 start rechazo el3322 ocupado como proceso ajeno/ambiguo. No se detuvo ningun proceso ni se evadio la guarda. Se solicito ejecutar el mismo iniciador en PowerShell administrador y compartir su identidad verificada. No hay nuevo fixtureSQL, cuentaSQL, certificadoTLS ni requestsHTTPS; tampoco un resultado nuevo del login/MFA o causa raiz confirmada. La autorizacion sigue vigente; el bloqueo requiere identificar la infraestructura, no autorizar otra vez el alcance.

Pruebas nuevas:6 comprobaciones del contexto Node/PHP sinSQL (identidad compartida, rechazo de autoridad financiera/integrada, hash alterado, identidad9 y cierre);2 comprobaciones de presupuesto sinSQL (reserva y rechazo del tope insuficiente). Sintaxis/formato afectados aprobados. No se repitieron8/12/19. Primer intento de formato desde raiz recorrio runtime y rechazo acceso a una carpeta protegida; se corrigio la invocacion a los cinco archivosPHP concretos, sin cambiar permisos ni archivos historicos.

Preflight sinSQL confirma5470 libre y42193424384bytes fisicos libres (39.296GiB), por encima de9/8GiB. Sin limpieza propia; variacion global no atribuida al proyecto. Maximo nuevo64MiB permanece vigente e incluye20MiB de reserva de codigo/evidencia/publicacion, fixture/sesiones/TLS y margen restante. El guard cuenta tamano asignado estimado de fixture propio/artefactos y caida positiva del libre, sin descontar liberaciones externas. Base historica1792176128, cap2147483648; remanente previo355307520 y tras reservar el maximo completo288198656bytes. Reservas no son un resultado de consumoSQL; cifras finales requieren la ejecucion autorizada.

Runner: scripts/b4-cloud-login-diagnose.mjs --check no conectaSQL ni consume la ejecucion. --run no arranca motores, exige identidadSQL3322 autenticada, usa marcador exclusivo para impedir repetir la reproduccion y conserva cierre/evidencias. Solo se utilizara despues de resolver la identificacion de proceso por el iniciador seguro. Ningun fixture ni contexto integral historico se reabre.

## 29/12/2026: unica reproduccion minima ejecutada y detenida antes de HTTP

El usuario confirmo desde PowerShell administrador la identidad3322/datadir privado/MariaDB11.4.14/recovery0. HEADbase850aca7 ysoloB2usuario pendiente. Preflight5470libre;42035580928bytes libres (>9GiB). Contexto nuevo0219905f-021c-44fc-b22d-fe8963250e20, fixture nuevo nexora_test_b49325a25c5aa2a5; no contexto9 ni reuso de los17 historicos. Marcador consumido, no reintento.

| Paso | Resultado real |
| --- | --- |
| SQL |125migraciones normales en106.917s; cuenta reducida aDML y revocada enfinally |
| TLS |CA/certificado de laboratorio generados conDPAPI/ACL; ninguna conexionHTTPS, no confianza validada en esta ejecucion |
| HTTPS/CSRF/login/MFA |NOejecutados;0requests, sin codigoHTTP ni duracionHTTP |
| Test |1caso/0aserciones/1error,46.344s; salida2 |
| ErrorPHP |RuntimeException: Login diagnostic role or state rejected, B4LoginSupervision.php:40; rol valido, contexto ya detenido |
| Operaciones |Lectura exclusiva del fixture confirma0orders/sales/payments/cash_sessions/cloud_users/cloud_sessions/cloud_audit_logs |
| Cierre |CuentaSQLrevocada registrada,0listener5470; no procesoCloudHTTP creado ni paqueteLocal;3322 compartido no detenido |

La senal storage_guard se creo a2026-12-29T06:25:52.424079Z, duranteDDL: identidadfixture escrita06:24:37.347054Z y migracion termino06:26:30.662568Z. La senal existia antes de entrar en runCloudLoginDiagnostic. Eso explica de forma precisa el rechazoPHP posterior; **no es un fallo de loginCloud, CSRF oMFA**.

El monitor tenia uncatch que convertia CUALQUIER excepcion (medicion o limite) enstorage_guard, descartando clase/codigo y ultima muestra. Este defecto de observabilidad esta confirmado. La excepcion original ya no puede recuperarse de los artefactos guardados; no se afirma una causa exacta inexistente. Ultima muestra aprobada43692032bytes adicionales; medicion final43696128 (<67108864), con owned22724608 y caida global30433280. No se puede excluir un pico transitorio solo por la medicion final. Una carrera readdir/stat duranteDDL es una hipotesis compatible con el codigo/horarios, no una causa historica demostrada.

Correccion minima SOLOinstrumentacion: clasificar storage_limit frente storage_measurement_error; conservar clase/codigo sanitizados, primera falla y ultima muestra aprobada; registrar muestras y evitar que una segunda medicionfallida o fallo de escritura oculte el errorprimario. Medir archivo desaparecido sigue fallando cerrado: no se omite ni cuenta cero. Limites64MiB/2GiB, piso8GiB, TLS/MFA y guardas no cambian. Ningun cambio de autenticacion o negocio.

Pruebas nuevas sinSQL:5aserciones de redondeo asignado, carrera simuladaENOENT, clasificacion de limites, ausencia de mensajes/rutassecretas y rechazo de symlink. No sustituyen un recorrido real ni prueban la hipotesis historica. No se repitieron8/12/19/6 ni se reejecuto la reproduccion. SintaxisNode/formato afectados aprobados.

Presupuesto actualizado al consolidar: base1792176128 +adicionalconservador49188864 =1841364992bytes; restante306118656bytes (291.94MiB) del cap2GiB. Adicional observado incluye caida positiva global del libre, mayor que el tamano asignado estimado del fixture/evidencia22732800+reserva20971520. Libre41985159168bytes (39.10GiB). No se atribuye toda variacion global al proyecto ni se descuenta actividad externa/liberaciones. Dentro del maximo64MiB; fuente de evidencias es privada, no se publican TLS/config/cookies/tokens.

Evidencias conservadas: .runtime/b4-login-0219905f-021c-44fc-b22d-fe8963250e20/{outcome.json,diagnosis.json,evaluation.private.log,fixture-identity.json,verify-closed.php,tls/}; contexto/senal nueva en supervision/, manifiesto/migraciones del nuevo esquema en runs/. La senal historica y outcome originales NOreescritos con la correccion. El cambio B2usuario conservaSHA original.

**6-B4 abierto,alpha.5. LoginCloudoriginal sigue sin causa confirmada porque no se alcanzo.** Prerrequisitos para10: resolver la medicion concurrente con evidencia suficiente y autorizar una nueva reproduccion real minima; validar HTTPS/CSRF/login/MFA, luego registrar/aprobar cualquier recorrido integral por separado. No se activa10,alpha6,B5,Sync,merge ni finanzas. No se reabre el contexto cerrado ni se crea otrofixture. Esperar autorizacion para continuar.

Prepublicacion posterior: adicionalconservador51298304bytes, acumulado1843474432, remanente304009216; reserva de publicacion1MiB dentro del maximo64MiB deja302960640bytes conservadores. Libre41983049728bytes. Guardas aprobadas; sin nuevas ejecuciones ni limpiezas.

## 29/12: monitor nativo y segunda reproduccion minima (96MiB)

Autorizacion nueva: acumulado2684354560bytes(2.5GiB), cuota adicional100663296bytes(96MiB), una ejecucion. Se adopto como piso el registro final EXACTO1845706752, mayor que la referencia aproximada1844523920; no se redujo ni reinicio la contabilidad. Perfilversion2/authorization cloud-login-96-6ccbcb0 verificado enNode/PHP; los perfiles y contextos anteriores conservados y cerrados. Ninguna autoridad financiera/Local/integral habilitada. Prerrequisitos sellados porSHAantesSQL, identidad3322 autenticada,5470libre y41975808000bytes libres.

**Validacion previa real sinSQL:** worker experimental pequeno creo, modifico, renombro y elimino UNICAMENTE un archivo propio de la prueba. ReprodujoENOENT real entre readdir/stat del metodo anterior. La nueva estrategia hace recorridos completos desde cero hasta obtener dos grafos coincidentes, maximo8recorridos/250ms. No descarta archivos que desaparecen ni los cuenta cero. Retiene el mayor tamano completo observado y el high-water anterior; una muestra no valida detiene. Primera excepcion y ultima muestra se conservaron pese a una segunda excepcion distinta. Ocho controles nativos y seis controles del perfilnuevo aprobados; estos ultimos necesarios por cambio de contrato. No suites8/12/19generales repetidas.

**Unica ejecucion real consumida:** contexto0c7ab08a-b49b-4401-98b1-eca538a51a2a; NUEVO nexora_test_2ffaa24dfc5686e7. Los18fixtures previos no se reutilizaron.125migraciones normales72.385s, cuentaDDLlimitada al esquema y luegoDML; cuenta revocada finalmente. Caso1/0aserciones/1error3.115s, salida2. CA/certificado/DPAPI generados; ningun servidorHTTPS creado y0requests: me/CSRF/login/MFA NOejecutados ysin codigosHTTP. Lectura exclusiva nueva confirma0orders/sales/payments/cloud_users/cloud_sessions/cloud_audit_logs/cash_sessions. Sinlistener5470, ningun procesoCloudHTTP que drenar; motor3322 compartido conservado. Ahora19fixturesB4retenidos.

**Fallo registrado con evidencia:** storage_measurement_error / MEASUREMENT_UNSTABLE, primeraexcepcionENOENT. Ultima muestra aprobada:free41959821312/owned14258176/observed15785984/additional35229696; no era storage_limit. La medicion no obtuvo dos recorridos coincidentes dentro del limite8/250ms duranteDDL yemitio parada cerrada. El test rechazo posteriormente el contexto ya detenido (RuntimeException), NO un login. La evidencia ahora conserva excepcion primaria y ultima muestra. No se reintento ni reactivo el contexto. El fallo exacto del primerdiagnostico64MiB sigue irrecuperable; no se le atribuye retrospectivamente esta causa.

**Defecto adicional confirmado y corregido DESPUES de detener:** se comparaban mtime/ctime y tamano logico exacto en lugar de la asignacion que se pretende medir. Un caso real de escrituras repetidas a4096bytes, sin crecimiento ni cambio de nombres/identidades, fallo antes conMEASUREMENT_UNSTABLE. Se corrigio la firma a grafo COMPLETO de nombres/dev/ino/tipo/asignacion redondeada; el caso paso despues en2recorridos con4096bytes. No se elimina ninguna entrada ni se acepta una muestra incompleta. Crecimiento, renombrados, desapariciones, symlinks y cambios de identidad siguen detectados; crecimiento dentro del mismo bloque no cambia la estimacion de asignacion. Se conserva el maximo de recorridos completos ycaida positiva del libre. Se repitieron solo ocho regresiones nativas afectadas: todas aprobadas, incluyendo inestabilidad sostenida que sigue rechazandose. No se aumento8/250ms, reloj5s, cuotas ni autoridad. No es snapshotatomico del SO ni prueba productiva. El papel exacto de mtime en esta ejecucionSQL no puede asegurarse con el detalle capturado; el defecto y su correccion estan demostrados en el caso nativo antes/despues.

**Sin tercera reproduccion.** La correccion final no se valido otra vez contraDDL/Cloud real: requiere nueva autorizacion. El sello de prerrequisitos utilizado y el marcador consumido quedan intactos; cambios posteriores invalidan ese sello, no se actualiza para reabrir la ejecucion. El fallo originalCloud sigue sin reproduccion ysin causa confirmada. No se inicia10/alpha6/cierreB4/B5/Sync/merge ni finanzas.

Presupuesto de consolidacion: adicionalconservador43782144bytes, acumulado1889488896, resto794865664; dentro de96MiB y2.5GiB. Incluye20MiB de reserva codigo/pruebas/evidencia/publicacion. Libre41949548544bytes(~39.07GiB). No limpieza ni descuento de liberaciones externas. Instancias3323/3318/XAMPP/Louis/respaldos ajenos a la prueba no intervenidos; B2usuarioSHA intacto.

Evidencias privadas conservadas: b4-monitor-8b21e8ea-53ab-428f-b4f4-c10f3a43f9d8 (7casos iniciales), b4-monitor-7e819750-2d75-4cea-a4b7-78e6d6c8efc4 (8preSQL), b4-fixed-allocation-45376aba-f33b-4a86-bedd-54f05f0c6205 (antes), b4-fixed-allocation-5429dca7-d9c4-4d15-997d-b878fd31857d (despues), b4-monitor-bff151fd-dd60-44ac-8abd-cd4a95dfb04e (8regresiones finales); runtime b4-login-0c7ab08a-b49b-4401-98b1-eca538a51a2a guarda muestra/senal/falla/manifiestoSQL/verificacion/diagnosis. No material privado enGit.

Ultimo preflight de publicacion96MiB: adicional43790336/acumulado1889497088/restante794857472bytes,libre41944813568; publicacion1MiB cabe en96MiB y2.5GiB. Maximos anteriores conservados en la comparacion.

## 29/12: tercera reproduccion minima COMPLETADA (sin decimo intento)

Baseff02c04, alpha.5 conservada. Nuevo perfil3 cloud-login-third-ff02c04/contexto91d6ed5f-4398-494c-a932-318d3398bdef, sello nuevo con hashes de codigo/instrumentacion/evidencia. Se reutilizaron8regresiones nativas: hash del medidor coincide con el validado despues del fix. Solo3controles nuevos Node/PHP (perfil/hash/cierre), sinSQL. No se repitieron suites8/12/19 ni se cambio el criterio de estabilidad a mtime/ctime. Cuota96MiB/cap2.5GiB ypisos9/8GiB intactos; piso1890545664 = acumuladoanterior1889497088 +reserva anterior de publicacion1048576, sin reset ni descuento.

**Fixture20 NUEVO nexora_test_09acc5ad4ed0a5eb, SOLO3322/MariaDB11.4.14/recovery0.**125migraciones67.211s; cuenta limitada al esquema duranteDDL yDMLdespues, revocada al finalizar. PHPunit1test/4aserciones/0errores, tiempo18.938s (runner21.131s). ClienteHTTPScompleto14.925s; cadenaCA/IP verificada realmente porNode conrejectUnauthorized=true, sin confianza global niFirefox.

| Etapa | HTTP | Cliente ms | Correlacion servidor |
| --- | --- | --- | --- |
| Me anonimo/inicializacion |401|6961|0023361d-1aeb-4dd6-94cf-6b2951961af7|
| CSRF |204|901|69dbd456-f2a8-4252-9fe2-f48de718f86b|
| Login; contrato mfa_required=true comprobado |200|3122|ace3dada-2b1b-4b9a-b7d7-711851dd25bb|
| CSRF tras login |204|823|4d522ed3-4349-480d-bcb8-6c0d319b9be4|
| Desafio MFA/recovery valido |200|1039|6f0c4779-2034-4809-b054-7478c2bbde4e|
| Me autenticado |200|862|0886349f-b7c4-4508-8f9e-6dd6fc8c819e|
| POST sinCSRF |419|944|39705bd9-8827-4d0f-b203-db5f56366c72|

Todos los workersPHP salieron0, transport_error=null ysin stderr truncado. Login/MFA sin excepcionesPHP. Las HttpException de401/419 en kernel_handle son los rechazos esperados; no se registraron mensajes/query/headers/cookies/password/MFA. Correlacion por requestUUID yorden de las siete solicitudes, no captura de cuerpos.

**Monitor real durante migraciones:**175muestras validas;16muestras recuperaron inestabilidad antes de completarse. PrimeraexcepcionENOENT conservada; se reinicio la medicion completa ysolo se continuo tras dos grafos coincidentes.0fallos terminales de medicion/limite. Maximo observado43794432bytes conservadores; ultima muestra conowned22822912,free41926369280. Minimo fisico observado41926369280 (>8GiB). Maximo12recorridos AGREGADOS por muestra entre las fuentes, no12porfuente: cada medicion conserva limite8/250ms. No archivos omitidos/contadoscero ni cambios de reloj/ventanas/autoridad. La correccion de asignacion deff02c04 queda validada en este recorridoDDL real.

**Cierre:**recibo NodePID8436/orderly=true/workers0, sinlistener5470; cuentaSQLrevocada. Verificacion de solo lectura nueva:0orders/sales/payments/cash_sessions;1CloudUserficticio/2cloud_sessions/3cloud_audit_logs. No paqueteLocal ni finanzas. Los19fixtures previos yventa/abono8 no se reutilizaron ni modificaron; ahora20B4retenidos. B2usuario se conserva fuera del commit.

**Causa original:**NOse reprodujo el fallo de login9 yno se identifica una causa raiz historica. Se demostro el recorrido nativo actual, no el frontendFirefox ni el panelCloud. Diferencias pendientes: cookiejar nuevo enmemoria frenteperfilFirefox persistente, fetch/document.cookie/DOM/assets frenteclienteNode, confianzaFirefox porpolicies frenteCAexplicitaNode,1actorCloudaislado frentefixturecomercial/103instalaciones yCloud/Localconcurrentes, session/caches/APP_KEY propios ysin carga de panel. Elcodigo frontendusaCSRFantesdePOST/credentialsinclude ycontratoCloud200; no se modifico. Las diferencias son hipotesis de cobertura, no causas probadas. El9 no guardoHTTP/PHP original yno se reconstruye retrospectivamente.

### Preparacion estatica del decimo: sin habilitar ni ejecutar

- b4-final-stabilize acepta SOLO--attempt=9 ymarcador9consumido. SupervisionNode/PHP exige9 para integral; scope3 diagnostico NOhabilita roles financieros. Registrar futuro10/UUID/manifestSHA/stop/recibos/nuevoonce, sin tocar anteriores, requiereautorizacion.
- LocalCommercialRuntimeTest yCloudCommercialExchangeTest usan selectores7/8/9; lab-local-browser repite ese selector en separacion emisor/operadorMFA, dispositivos ygrantobsoleto. Futuro10 debe conservar todos esos escenarios, settings.view, dosdispositivos, rechazo independiente de confianzainvalida/grantobsoleto yrevocacion ordinaria sin eliminar security_hold.
- Helpers presupuesto integral/coordinador/B4Supervision::assertStorage aun fijan2GiB yledgerhistorico. Antesde10 deben registrar el capvigente2.5GiB con nuevo piso/anchor, reutilizar medidorcorregido ypropagar contexto a todos los consumidores Node/PHP/worker/financiero. No se cambiaron esos guardas en esta tarea.
- Contrato sintetico600s/helperfinanciero720s/autoridad900s/reloj5s: medir vigencia restante antes de cada fase, sin extender autorizaciones ni alterar reloj. Drenaje, acuses UUID/revisiones/DPAPI yseguridad de liberacion de cupos conservan criterios pendientes de integral.
- Reutilizar filtros/TLS/TS/build solo si sus fuentes/hashes continuan iguales; paqueteLocal debera incluir codigoactual yrevisiones verificadas. No se creo paquete ni se abrioFirefox ni un segundo fixture en esta tarea.

Presupuesto futuro SOLOpropuesto: referenciahistorica168MiB; sugerencia200MiB (48MiB dosfixtures,104MiB paqueteLocal,24MiB navegador/TLS/evidencia,24MiB cambios/reserva). No es una medicion final ni una reserva consumida: verificar metadata ycodigo exactos antesde una autorizacion integral. Con el saldo actual cabe conservadoramente ydejaria alrededor515MiB, con pico fisico >38GiB; no autoriza10. Riesgos restantes: condicionesFirefox/UI/concurrencia, selectores/supervision/cupos/tiempos ycriterios financieros/revocacion/reinicio aun no completados.

Presupuesto actual de consolidacion: adicional43814912/acumulado1934360576/restante749993984bytes; libre41925398528 (~39.05GiB). Incluye20MiB de reserva propia depreparacion/evidencia/publicacion; dentro de96MiB y2.5GiB. Evidencias nuevas privadas enb4-login-91d6ed5f-4398-494c-a932-318d3398bdef: diagnosis.json,client-result.json,monitor-summary.json,storage-observations.jsonl,first-measurement-exception.json,recibocierre,verification.json ymanifiestoSQL nuevo. Prerrequisitos/once de los3diagnosticos intactos. No limpieza ni intervencion3323/Louis/XAMPP/3318/respaldos/Windows.

**Gate minimo Cloud completado;6-B4 sigue abierto/alpha.5. Esperar autorizacion para preparar/ejecutar integral10;noalpha6/B5/Sync/main.**

Prepublicacion tercera: adicional43823104/acumulado1934368768/restante749985792bytes,libre41925062656. Publicacion1MiB cabe en cuota96MiB; propuesta200MiB para futura integral dejaria540270592bytes, sin reservarlos ni ejecutarlos.

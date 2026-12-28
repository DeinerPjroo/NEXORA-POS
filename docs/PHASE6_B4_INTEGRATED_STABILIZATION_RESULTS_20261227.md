## Estado vigente: noveno intento fallido, detenido sin decimo

28dic2026 /0.48.0-alpha.5: intento9 UNICO FALLIDO/DETENIDO, sin10. WIPsupervision82bb669 publicado;12casosNode/PHPsinSQL+storageconfigausente rechazado/auditoria13consumidores. ContextoUUID/SHA/ruta explicito,114recibos1ID/3workersCloudPHPvalidados, se?alactivaausente;nofallbackstop7. Falla lab-browser.mjs timeout150s enloginCloud: url/cloud/ingresar, requestsme/csrf/login,UIerroroperacion,0pageerrors;sinMFA9. HTTPstatus/stderrPHP no preservados: causainterna no demostrada,noextenderdeadline. Local1/7/1error408.680s;Cloud1/2/1errorcancel208.323s;NodeLocalstop.complete yCloudorderly/workers0,0listeners. Nuevos2fixtures125migraciones0ventas0pagos/cuentasrevocadas;17retenidos,venta110/abono40/caja1040del8 intactos. Acumulado1771167744<2147483648,remanente376315904;minlibre18525650944/398muestras0rechazos. 26originales preservados,19reutilizados. Sinlimpieza/SQL3323/Louis/XAMPP/3318/Windows/alpha6/cierreB4/B5/Sync/merge. Esperarautorizacion para diagnostico dirigido o10;ver docs/PHASE6_B4_SUPERVISION_ATTEMPT9_20261228.md.

---

## Estado vigente: octavo intento fallido, detenido sin noveno

28dic2026 /0.48.0-alpha.5 desde0118ec5: intento8 UNICO ejecutado FALLIDO/DETENIDO; no9. 26originales protegidos verificados (punteros budget/coordinator archivados),19checks reutilizados, SQL3322 solo. CloudHTTPS/MFA/CSRF/panel/renovacion yLocal grant/dispositivo separados/MFA202->200/panel online+Cloudapagado/HTTPfin403 aprobados por evidencia. Falla helperfinanciero: lab-financial.php:74 consulta stop.json historico de7, no stop-attempt8.json. Preflight omitio consumidorPHP; sinfix/reintento. Local1/15/1error507.289s;Cloud1/2/1errorcancel300.920s. Ficticio1venta110/1abono40/tip4/saldo70/cajaabierta1040/0refunds, replay sin duplicados; financiero incompleto. AmbosSQLaccountrevoked;125migraciones cadauno;15fixtures retenidos. Cloudorderly/workers0,Localstop.complete; sinlisteners propios. Acumulado conservador1616547840<2147483648bytes,libre10807504896/min10793660416>8GiB;571muestras0rechazos. Sinlimpieza/SQL3323/Louis/XAMPP/3318/Windows/alpha6/cierreB4/B5/Sync/merge. Ver docs/PHASE6_B4_ATTEMPT8_RESULTS_20261228.md. Esperar autorizacion; no9automatico.

---

## Estado vigente: septimo intento detenido por almacenamiento (28/12/2026)

Version 0.48.0-alpha.5; base65c13a9; rama experimental conservada. 6-B4 permanece abierto. No octavo intento, alpha.6, B5 ni merge.

### Correcciones y evidencia previa

Provisioning prepare/confirm exige confianza efectiva mediante LocalNetwork::currentDevice, con rechazo403/409 respectivamente. LocalNetwork::issuer permanece intacto; no se modifican sellos ni reactivan vinculos. Fixture nuevo separa emisor estable A y operador MFA B; prueba independiente de dispositivo invalidado y grant obsoleto, con mensajes diferenciados y cookies independientes. Dos dispositivos caben en presupuesto ficticio explicito. Renovacion positiva usa rotacion ordinaria: compromiso de claves conserva security_hold y no se mezcla con liberacion positiva. Ventanas900s y tolerancia5s intactas.

19 comprobaciones ligeras aprobadas, con dobles explicitamente identificados y sin SQL. Sintaxis Node/PHP y Pint dirigidos aprobados. Evidencias anteriores de filtros/TLS/CSRF/historial/apagado conservadas, sin repetir suites ni build. Los nuevos flujos reales de MFA/provisioning NO quedan verificados por estas comprobaciones.

### Intento y causa exacta

Coordinador22272, 28/12/2026 02:31:14-02:33:41 Colombia, exit2 storage_stopped. Una prueba nativa, cero aserciones, un error,7.870s tras migraciones. Antes de network.mjs la guarda exigia >=8.589.934.592bytes; observo8.385.495.040. Ultima muestra permitida8.975.847.424: descenso590.352.384bytes en unos0.6s. No se creo paquete Local ni proceso Cloud, ni se ejercito vinculacion/MFA/finanzas/reinicio.

Solo nuevo fixture3322 nexora_test_cc9ef61f80631c82:125migraciones,2usuarios ficticios,0pedidos/ventas/pagos/cajas/vinculos/grants. SELECT posterior confirma cuenta SQL temporal revocada. Trece fixtures conservados; motor compartido3322 no detenido. No intervencion en3323/Louis/XAMPP/3318/respaldos ni Windows.

### Almacenamiento y propuesta

Antes: acumulado1.428.742.144bytes; libre9.002.143.744; prevision176.160.768(168MiB); margen presupuestario tras prevision5.709.824. Condiciones permitian empezar. Despues: recursos propios conservadores1.451.474.944; crecimiento22.732.800; remanente159.137.792(151.77MiB). Minimo observado8.385.421.312; libre posterior8.316.628.992 y ultima lectura8.299.524.096, inferiores a8GiB. Se conservo stop.json y toda evidencia. El monitor tambien contabiliza conservadoramente el descenso global; no se debilito esa guarda.

Pagefile actual23.964MiB frente a referencia historica aproximada23.401MiB: diferencia563MiB compatible con el descenso observado563MiB+4KiB. Sin baseline inmediato por archivo no demuestra causalidad exclusiva. ibdata140MiB y redo96MiB coinciden con tamanos historicos; no se modificaron configuraciones Windows ni archivos del motor.

No ejecutar otra prueba. Una futura prevision168MiB excede el remanente en16.24MiB. Propuesta pendiente: recuperar espacio por medios expresamente autorizados, recomendar >=9GiB libres antes de repetir (minimo8GiB+caida observada+168MiB+256MiB de margen), y demostrar reduccion de pico >=16.24MiB o solicitar presupuesto explicito. Ninguna limpieza ni ampliacion ejecutada; no borrar fixtures, respaldos ni pagefile. Un octavo intento requiere autorizacion.

Evidencia privada: attempt7-prerequisites.json, attempt7-budget-preflight.json, budget-after-attempt7.json, attempt7-read-only.json, storage-observations.jsonl, coordinator.private.json e integrated-attempt7.private.log en .runtime/b4-final-20261226. Evidencia original y archivos del intento6 intactos. Publicacion bloqueada mientras no se respete minimo fisico8GiB; cambios y continuidad conservados localmente, sin declarar entrega estable.

---

## Historia: sexto intento

## Estado vigente: sexto intento fallido, detenido sin séptimo

Autorización del usuario desde `1d1c2c2425cd1826abc20e5aca57b9967125f7a5`: un único sexto intento, tope acumulado **1,5 GiB (1.610.612.736 bytes)**, mínimo físico 8 GiB. **Se mantiene 0.48.0-alpha.5 y 6-B4 abierto. No alpha.6, 6-B5, sincronización, offline Louis ni merge.** El resultado es un WIP con diagnóstico, no una entrega estabilizada.

### Prerrequisitos resueltos antes de crear fixtures

- `settings.view` añadido a los **dos grants ficticios nuevos**, manteniendo `branches.manage` y las demás restricciones. Ningún usuario real ni grant histórico modificado.
- `approved-filter-evidence.json` conservado byte por byte. Nueva evidencia derivada exige su SHA256, fuente base exacta de Git, los tres hashes backend originales, hash del panel actualizado, igualdad de segmentos de filtros/paginación y resultado de los tres contratos UI previos. La prueba ligera rechazó un hash alterado. El proceso Cloud real aceptó esta vinculación; no se omitieron ni debilitaron comprobaciones.
- Limpieza Local ejecuta ambas acciones aunque falle la primera, registra el error secundario y conserva el primario. Pruebas ligeras sin SQL: fallo Local no impide cancelar Cloud, error aislado no se silencia y orden exitoso conservado. No se repitieron las pruebas ya aprobadas de identidad, drenaje e historial.
- Autoload de ambos helpers, permisos previstos, sintaxis, Pint, retención protegida, identidad MariaDB 11.4.14/3322 y ausencia de listeners duplicados comprobados. Los artefactos estándar del intento 5 se archivaron con SHA256 antes de regenerarlos. Sin limpiezas.

Preflight: acumulado conservador **1.298.374.656 bytes**, libres **9.219.502.080 bytes**, previsión **176.160.768 bytes (168 MiB)**. Ambas condiciones de almacenamiento permitían comenzar.

### Ejecución y alcance realmente comprobado

Coordinador PID 12352: **27/12/2026 19:23:24–19:32:40 Colombia**, código 2. Local: **1 prueba /12 aserciones /1 error**, 420,325 s; Cloud: **1 prueba /2 aserciones /1 error por cancelación**, 240,866 s. Los conteos no representan una suite aprobada.

Cloud real: HTTPS con CA privada verificada, login/MFA, panel conectado al backend, filtro global sobre el objetivo fuera de los primeros 100, política por HTTP 200/revisión 2 y negativo CSRF 419. Aprovisionamiento, recepción del manifiesto inicial, rotación y renovación/revisión 2 avanzaron. El archivo `browser-cloud-result.json` y sus capturas contienen únicamente la empresa ficticia.

Local real: invitación, solicitud/aprobación/claim del dispositivo, grant inicial, login con contraseña, `/auth/me`, setup y activación MFA HTTP 200, nuevo aprovisionamiento confirmado y logout HTTP 204. El siguiente POST de login devolvió **403**, mientras el ensayo esperaba **202/mfa_required**. No se cambió esa expectativa ni se repitió la solicitud.

**No comprobados integralmente:** desafío MFA Local, panel Local, consulta con Cloud detenido, rechazo aislado por sello del grant obsoleto, vencimiento/continuidad financiera, pagos/devoluciones/cocina/caja, revocación comercial/acuses/liberación y reinicio final. La autoridad financiera efímera nunca se abrió en este intento; no hay invariantes financieras nuevas aprobadas.

### Causa raíz confirmada por SELECT y código

El mismo propietario ficticio es **emisor del vínculo del dispositivo y usuario que activa MFA**. El vínculo conserva `issuer_mfa_version=1`; el usuario pasó a **`mfa_version=2`**, `security_revision=3`. El sello de contraseña coincide y la contraseña del ensayo continúa válida. Usuario activo, tenant 1, acceso a todas las sucursales; vínculo `claimed`, revisión 2, vencimiento `2026-12-28 19:31:39`. Reloj local: `quarantined=0`.

Condición exacta: `LocalNetwork::issuer()` exige `(int)$u->mfa_version === (int)$r->issuer_mfa_version`. **Esperado 1=1; observado 2≠1.** Por tanto `currentDevice()` es falso y `device()` devuelve null. `AuthController::login()` exige ese dispositivo antes de crear el desafío MFA y devuelve 403. No es un fallo de contraseña, espacio, TLS ni cuarentena temporal. El cuerpo del 403 no se guardó en el harness; no se inventa una traza HTTP adicional ni se reproduce el POST para obtenerla. La desigualdad persistida y la ruta del guard demuestran la barrera efectiva.

Se confirmaron **dos recibos de aprovisionamiento** y un grant actual en **revisión 2**, usuario/emisor 1, sin revocación explícita. Esto **no actualiza el sello de confianza del dispositivo**. `LocalProvisioning::prepare/confirm` comprueban estado `claimed` y plazo, pero no aplican la misma validación `currentDevice()` del login; el reprovisionamiento pudo confirmar un grant sobre un vínculo ya ineficaz.

El GET de pedidos que devolvió 403 justo después de activar MFA tampoco demuestra por sí solo el rechazo del sello del grant: `LocalIdentity::authorize()` valida primero el dispositivo. La prueba futura debe distinguir ambas barreras, sin contar una como evidencia de la otra.

**No se implementó una corrección posterior al fallo.** Conservar `issuer()` y la invalidación por MFA. Alternativas para revisar bajo nueva autorización: separar al aprobador ficticio estable del usuario que ejercita MFA, o realizar un nuevo emparejamiento explícito con revocación y cupos correctos; alinear además la admisibilidad del dispositivo en el aprovisionamiento. No actualizar silenciosamente el sello antiguo, reactivar vínculos ni extender vigencias.

### Cierre, conservación y consumo

El error original Local quedó visible. Cloud recibió cancelación y cerró por el helper corregido: stdout y recibo PID **25744**, `workers=0`, `orderly=true`, cierre `2026-12-28T00:32:36.619Z`. No apareció un error de timeout de drenaje ni un archivo de errores secundarios. Supervisor Local detenido y log conservado; sin listeners propios 5470/5468/5218/8038/5297. El motor compartido 3322 no se detuvo.

Fixtures nuevos retenidos: `nexora_test_c9035d6b60933788` (Local) y `nexora_test_7631ce1a7cc67c18` (Cloud), **125 migraciones cada uno**, cuentas temporales SQL revocadas. SELECT confirma **0 ventas y 0 pagos** en ambos; Local contiene un vínculo y un grant, Cloud ninguno. La revocación de cuentas SQL no se presenta como revocación comercial de la licencia o del grant. Doce fixtures acumulados conservados; principal 3323, Louis Pizza, XAMPP, 3318 y respaldos no intervenidos ni consultados.

Consumo conservador final **1.428.492.288 bytes (1,330 GiB)** de 1,5 GiB; remanente **182.120.448 bytes (173,68 MiB)**. Libres físicos medidos **9.074.413.568 bytes (8,451 GiB)**. Mínimo observado durante el sexto intento **9.067.794.432 bytes (8,445 GiB)**; todas las muestras del monitor permitidas. El máximo conservador por descenso de espacio libre del monitor fue **1.450.082.304 bytes**, también inferior al tope. El presupuesto incluye los seis intentos, paquetes, doce esquemas, perfiles, artefactos y reserva de metadatos. No fue un bloqueo de almacenamiento.

Evidencias en `.runtime/b4-final-20261226/`: `attempt6-prerequisites.json`, `derived-filter-evidence-attempt6.json`, fuente base exacta, `artifacts-attempt5/`, `coordinator.private.json`, `integrated-attempt6.private.log`, `attempt6-diagnosis-read-only.json`, `budget-after-attempt6.json`, capturas y resultado Cloud. Intercambio completo en `.runtime/b4-exchange-1a73deb0501f0343/`; paquete nuevo `.runtime/local-server/45210871-f076-44af-b198-89c7661cd659`. Todo conservado; **ningún séptimo intento autorizado o ejecutado**.

## Antecedente: tres correcciones dirigidas antes de autorizar el sexto intento

Autorización `0d449b12`, base WIP `887ed2b`, misma rama y **0.48.0-alpha.5**. Solo correcciones y pruebas dirigidas. **Cero SQL real, cero fixtures nuevos, cero copias nuevas de runtime y ningún sexto intento** en este incremento. No se modificaron 3323, Louis Pizza, XAMPP, 3318, respaldos, reloj, tolerancia temporal, firewall ni confianza global de Windows.

| Defecto | Corrección | Evidencia dirigida |
| --- | --- | --- |
| La consola pasa un propietario pero `Auth::user()` es null | `LocalNetwork::console` admite exclusivamente `invite`/`approve`. Reutiliza guard de identidad, propietario, tenant, sucursal, instalación y permiso; establece el usuario únicamente durante la operación y restaura el anterior en `finally`. La entrada CLI conserva su consulta y validación del propietario. No se crea sesión ni se usa `forTest`; cupos y guardas comerciales permanecen. | `scripts/b4-attempt5-diagnose.php` conserva la reproducción del 403 y ejecuta 15 comprobaciones del contexto corregido. Los dobles de consulta y proyección comercial están explícitamente identificados; **no equivalen a probar una invitación SQL real**. |
| El timeout de Symfony mide la vida total del proceso | `Tests\Support\MonotonicProcessDrain` mide un plazo propio con `hrtime(true)` desde el apagado. Verifica salida satisfactoria y recibo de hijo/`orderly`/workers. El caso Cloud conserva el error primario y registra un fallo secundario de drenaje. | 8 comprobaciones sin SQL: proceso vivo 61,039 s, drenaje 0,576 s, plazo excedido, workers no cero, listeners cerrados y conservación/propagación de errores. |
| `history.refetch()` solicita `undefined` | UUID válido y selección presente en la página autorizada; guarda de consulta independiente, invalidación sin refetch al guardar, limpieza de selección desaparecida y validación del DTO. Empresa/usuario siguen en las claves. | **3 casos Firefox aprobados en 17,1 s**, con contratos HTTP controlados: guardar con/sin selección, cambiar, cerrar, perder por filtro o eliminación, UUID inválido, HTTP 503 y cuerpo 200 malformado. Cero solicitudes de historial inválidas y cero `pageerrors`. |

Las 15 comprobaciones de consola incluyen propietario/cupo autorizado, identidad ausente, otra empresa, sucursal incorrecta, permiso ausente, no propietario, cupo agotado, licencia revocada (proyección doble), instalación inválida, restauración tras éxito/excepción, identidad no reutilizable y ausencia de autoridad financiera. Se comprobó además el **403 del guarda de escritura financiera** dentro del contexto autenticado. La prueba con contexto previo comprueba su restauración exacta. El callback autenticado es privado, no una API genérica de suplantación.

Se detectó durante las pruebas una particularidad Windows: el PID de Symfony puede ser el del lanzador. El hijo anuncia su PID en stdout privado y el recibo debe coincidir con esa identidad; no se omite la validación. El primer ensayo desechable fallido conserva su recibo. Los primeros errores de enlace de dobles unitarios no abrieron SQL; sus resultados no se presentan como aprobados. El primer ensayo UI falló al usar `web_only` en vez de la opción existente `web`; se conservó la traza y se corrigió el selector. Se repitieron únicamente casos afectados por cambios posteriores. Las futuras trazas son opt-in para evitar otros 40 MiB por contratos pequeños; la evidencia ya generada se conserva.

TypeScript y build finales aprobados, App 497,93 kB, sin ampliar el umbral del bundle. Pint y sintaxis de archivos afectados verificados. Filtros backend, consulta global, reinicio de paginación y navegación de páginas comparados con la base: segmentos idénticos; no se repitieron las regresiones SQL de filtros ni TLS.

### Archivos y revisión preventiva

Implementación: `LocalNetwork.php`, `identity-entry.php`, `CloudCommercialExchangeTest.php`, nuevo `MonotonicProcessDrain.php`, `lab-cloud-server.mjs` y `OfflineLicensePanel.tsx`. Ensayos: `b4-attempt5-diagnose.php`, nuevos `scripts/lib/b4-console-directed.php`, `scripts/b4-drain-directed.php`, `frontend/e2e/offline-history-fixes.spec.ts` y configuración Playwright exclusivamente frontend (sin Laravel/SQL).

Antes de un sexto intento quedan estos prerrequisitos concretos:

- **Configuración del próximo grant ficticio:** `/configuracion` exige `settings.view`; los dos grants previstos por `lab-local-browser.mjs` no lo incluyen. `branches.manage` sí está. La revisión contrastó `App.tsx`, `PermissionBoundary`, `useCan`, `SettingsPage` y `AuthController::me`: la intersección del grant bloquearía la vista. No se ampliaron grants ni permisos. Resolver este dato en el próximo fixture expresamente autorizado, sin conceder derechos a usuarios reales.
- **Evidencia de filtros:** el hash completo del panel cambió legítimamente. Se conservó intacto `approved-filter-evidence.json`; `directed-fixes-preparation.json` prueba que backend, filtros y paginación siguen idénticos y registra el nuevo hash. Antes de crear otro fixture debe revisarse/vincularse esa evidencia derivada; el runner actual rechazará correctamente el hash antiguo. No se debilitó su guarda.
- **Identidad y MFA reales:** pairing → grant inicial → contraseña → setup/enable → rechazo del grant obsoleto → nuevo aprovisionamiento → desafío MFA y cookies/CSRF renovadas. Se revisaron rutas y contratos, pero el recorrido real **sigue pendiente**. No reutilizar ni extender grants anteriores.
- **Operación real pendiente:** panel Local online/offline, cierre HTTPS Cloud real con helper corregido, vencimiento natural del contrato ficticio nuevo, autoridad CLI/testing efímera de 900 s, pagos/caja, acuses firmados, liberación de presupuesto y reinicio/DPAPI/revisiones. Los dobles de esta entrega no sustituyen estos criterios.
- **Paquete nuevo:** `LocalNetwork.php` cambió. No modificar paquetes históricos ni sus hashes; hace falta un fixture registrado nuevo cuando se autorice. Mantener el rechazo de versiones instaladas antiguas, fuentes obsoletas y autoridad financiera HTTP.
- **Errores de limpieza Local:** revisar antes del próximo intento que un eventual fallo de `$stop()` del supervisor Local no oculte el error original ni impida cancelar el par Cloud. La corrección de preservación aquí validada corresponde al cierre Cloud; no se ensayó otro runtime ni se afirma validado su cierre completo.

Evidencias privadas nuevas: `console-directed-final.json`, `drain-directed-*.json` y recibos desechables, `ui-directed-fixes-final.json`, directorios `ui-directed-*`, `directed-fixes-preparation.json` y `budget-directed-fixes-final.json`. Toda evidencia del quinto intento permanece intacta.

### Presupuesto y decisión de continuación

Censo del 27/12 a las 18:09 Colombia: **1.298.321.408 bytes (1,209 GiB)** acumulados frente a **1.476.395.008 bytes (1,375 GiB)**. Remanente **178.073.600 bytes (169,82 MiB)**. Libres físicos **9.520.066.560 bytes (8,866 GiB)**, superiores a 8 GiB. Incluye todos los intentos/fixtures anteriores, trazas y recibos; cuenta conservadoramente todo el `dist` existente y reserva 24 MiB para metadatos, código y documentación. Ninguna limpieza.

El espacio libre fluctuó sin una línea base externa que permita atribuir la causa. Se conservó la configuración anterior y se volvió a medir el conjunto exacto retenido antes de actualizar la referencia de medición; no se redujo el consumo acumulado ni se cambiaron tope o mínimo físico.

Previsión del sexto intento: **168 MiB (176.160.768 bytes)**, reutilizando el binario y perfiles cerrados, dos esquemas pequeños y un paquete nuevo. Cabe aritméticamente, pero dejaría apenas **1.912.832 bytes (1,82 MiB)** adicionales fuera de la previsión, aunque el margen físico sería de unos 8,70 GiB. **Es un margen presupuestario ajustado, no una garantía ni autorización de ejecución.** Antes de aprobarlo deben resolverse los prerrequisitos anteriores y revalidarse presupuesto y pico; no se pide ni aplica otra ampliación y no se ejecuta el sexto intento.

## Resultado anterior: intento 5 detenido, sin cierre ni alpha.6

La autorización más reciente elevó únicamente el presupuesto acumulado a **1,375 GiB (1.476.395.008 bytes)**, manteniendo 8 GiB físicos y la obligación de detenerse tras otro fallo integral. Base `7fea80b`, versión `0.48.0-alpha.5`, misma rama experimental. Las secciones inferiores conservan la cronología y sus límites anteriores; no son el estado vigente.

Prerrequisitos ligeros aprobados: evidencia TLS y CSRF reutilizada, rutas MFA existentes, generación/verificación/rechazo de reutilización TOTP con la biblioteca actual, transporte HTTP sin marca de autoridad financiera y comprobación de que el paquete utiliza los guardas actuales. No se repitieron filtros nativos, TypeScript ni build. Estos prerrequisitos no cubrían la composición de identidad de la consola privada con el control de cupos; el intento expuso esa omisión.

### Resultado real

Único intento nuevo: **27/12/2026 14:19:00–14:26:06, Colombia**. Coordinador terminado con código 2. Caso Local: **1 prueba, 12 aserciones, 1 error**, 363,588 segundos. No se ejecutó un sexto intento ni se aplicaron correcciones funcionales tras el fallo.

Cloud real: HTTPS con CA explícita y verificación TLS, contraseña y MFA, consulta paginada, objetivo fuera de los primeros 100 encontrado por filtro global, rechazo 419 de una petición sin token/origen válido y configuración de política por el panel con respuesta 200/revisión 2. Cero `pageerrors`; esto no equivale a ausencia de errores HTTP ni a aprobación de todos los criterios Cloud. Se conservan `browser-cloud-result.json` y capturas del panel completo en escritorio/móvil bajo el directorio privado del intento.

Aprovisionamiento: prueba de posesión, raíz y manifiesto inicial recibidos; renovación/revisión 2 recibida antes del fallo. **No verificados en este intento:** panel Local, contraseña/MFA Local, consulta con Cloud detenido, vencimiento y continuidad financiera, acuse de revocación, liberación de presupuestos, reinicio final e invariantes financieras del recorrido completo. El código nuevo de MFA Local queda WIP, no verificado.

### Causa primaria precisa: identidad CLI ausente

La ejecución llegó a `lab-local-browser.mjs` y falló en `identity-control.mjs invite`, antes de autenticar al usuario local. El helper valida un propietario explícito y lo pasa a `LocalNetwork::invite`, pero no establece un usuario en el guard `Auth`. La invitación comprueba el presupuesto mediante `OfflineOperationAccess::deviceCapacity` → `security` → `OfflineOperationalContext::snapshot`.

Valores: esquema `nexora_test_bd238c0a87575c2b`, puerto 3322; entorno del runtime `APP_ENV=local`, raíz comercial presente y **marca financiera ausente**. No hay ámbito financiero estático en ese proceso y `Auth::user()` es `null`. La condición exacta es `abort_unless($actor instanceof User && $actor->tenant_id === $tenant, 403)` en `snapshot`.

Esperado: identidad de lectura comercial explícita, autorizada y limitada al propietario/empresa/sucursal, sin conceder escritura financiera. Observado: **403**, cero vínculos y cero grants locales. No es un rechazo por cupo agotado, MFA incorrecto, TLS o vencimiento; no se han desactivado esos controles. `scripts/b4-attempt5-diagnose.php` reproduce el 403 con el método real y un guard sin usuario, sin arrancar kernel, runtime ni conexión SQL.

Siguiente corrección propuesta, **no implementada ni ensayada integralmente**: conectar la consola privada existente a un contexto de identidad autenticada y acotada, o reutilizar el flujo de vinculación autenticado ya existente; conservar validaciones de tenant/sucursal y restaurar el contexto en `finally`. No usar `forTest` financiero para emitir invitaciones ni eliminar la comprobación de cupo.

### Causa secundaria: timeout de cierre

El helper Cloud arranca con `setTimeout(null)`, pero al detenerlo ejecuta `setTimeout(60)->wait()`. Symfony mide ese límite desde el inicio total del proceso, no desde la solicitud de cierre. Un servidor que ya vivió más de 60 segundos provoca `ProcessTimedOutException` al drenar y oculta parcialmente la cancelación primaria.

Recibo real conservado: PID 26008, `workers=0`, `orderly=true`, cierre `2026-12-27T19:26:04.536Z`. El diagnóstico sin SQL reproduce el defecto con un proceso PHP desechable de tres segundos: tras 1,2 segundos, configurar un límite total de un segundo lo declara vencido inmediatamente. La corrección futura debe medir por separado el plazo de drenaje, sin ampliar el plazo de autorización comercial ni interrumpir abruptamente servidores SQL.

### Observación adicional del panel Cloud

El registro contiene `/offline/undefined/history?page=1` después de guardar la política. `onSaved` llama incondicionalmente a `history.refetch()` sin instalación seleccionada; `enabled:false` no impide un `refetch` manual. No se presenta como un historial verificado ni se ha corregido o reconstruido el bundle en este intento. Debe condicionarse la consulta al identificador válido y agregarse una aserción dirigida sobre respuestas HTTP, además de `pageerrors`.

### Cierre seguro, datos y almacenamiento

Los dos fixtures nuevos, Local `bd238c0a87575c2b` y Cloud `765f3a5355ad4d59`, conservan 125 migraciones cada uno. SELECT dirigido exclusivamente a 3322 confirma **0 ventas, 0 pagos, 0 vínculos y 0 grants** en ambos; sus manifiestos registran cuentas temporales revocadas. No hay listeners propios en 5470/5468/5218/8038/5297. El supervisor Local terminó y conservó su log; no se detuvo MariaDB compartida con otros laboratorios. No se consultó ni modificó 3323 en este incremento.

Censo conservador tras el intento, incluyendo los cinco intentos, diez esquemas, paquetes, perfiles, ZIP, registros y reserva de metadatos de 24 MiB: **1.255.886.848 bytes (1,170 GiB)**. Tope: **1.476.395.008 bytes**; remanente: **220.508.160 bytes (210,29 MiB)**. Espacio físico libre medido: **9.599.201.280 bytes (8,940 GiB)**. Todas las observaciones guardadas permanecen por encima del mínimo físico de 8 GiB. No se eliminó ningún archivo ni fixture. El remanente **no autoriza otro intento** tras este fallo.

Evidencias: `.runtime/b4-final-20261226/{coordinator.private.json,attempt5-prerequisites.json,attempt5-diagnosis.json,attempt5-sql-read-only.json,budget-after-attempt5.json,integrated-attempt5.private.log}` y `.runtime/b4-exchange-ea86c7958bec3361/`, incluyendo recibo de cierre, checkpoint y errores originales. No publicar credenciales, perfiles ni configuraciones privadas. Principal 3323, Louis Pizza, XAMPP, original 3318 y respaldos fuera del alcance, sin intervención.

**6-B4 permanece abierto.** Se mantiene alpha.5, sin autoridad financiera productiva, 6-B5, offline Louis ni merge con main. Dependencias productivas anteriores (KMS/HSM, distribución de confianza, recuperación y fencing) siguen pendientes.

# 6-B4 — estabilización integrada, 27 de diciembre de 2026

Estado vigente tras autorización de **1,125 GiB**: **BLOQUEADO PARA OTRA EJECUCIÓN INTEGRAL POR EL REMANENTE DEL PRESUPUESTO ACUMULADO**. Versión conservada `0.48.0-alpha.5`; sin cierre de 6-B4, 6-B5 u operación productiva offline. Los apartados inferiores conservan la cronología.

## Evidencia recuperada

El primer intento terminó el 26 de diciembre con error del navegador, no por agotamiento del disco. SQL: dos esquemas nuevos exclusivamente en 3322, 125 migraciones; cuentas temporales revocadas y fixtures conservados. Local: 11 aserciones antes del fallo; Cloud: 14 aserciones de filtros globales aprobadas antes de la cancelación del intercambio. No se completó la validación financiera integrada.

Los filtros verificaron 103 instalaciones sintéticas: límite de 100, objetivo fuera de la primera página, filtro combinado de sucursal/modalidad/estado comercial/estado de instalación, segunda página, entrada inválida, aislamiento de empresa y reconstrucción de proyección desde JWS sin modificar firma, digest ni revisión. Se conserva la paginación del backend; no se descargan todas las instalaciones al navegador.

## Causa del fallo TLS y corrección dirigida

Resultado observado: `SEC_ERROR_UNKNOWN_ISSUER`, almacén NSS privado sin certificados importados. El archivo `distribution/policies.json` y la preferencia de usuario por sí solos no activaron la importación en esta distribución de Playwright. Su configuración de arranque toma la ruta desde `PLAYWRIGHT_FIREFOX_POLICIES_JSON`; se suministra ahora únicamente al proceso privado de Firefox, con ruta absoluta normalizada. [Configuración oficial de Playwright](https://github.com/microsoft/playwright/blob/main/browser_patches/firefox/preferences/playwright.cfg), [opción documentada](https://github.com/microsoft/playwright/blob/main/docs/src/api/params.md).

Prueba dirigida sin SQL ni servicios de negocio: rechazo sin CA y aceptación HTTPS en Firefox con CA explícita, aprobados. `ignoreHTTPSErrors:false`, raíces de Windows no importadas ni modificadas. Huella de la CA usada en esa prueba: `3D:0D:EB:05:C2:E3:15:C0:FC:CB:3E:68:3B:D4:E8:8A:D8:76:51:76:82:28:4E:BF:38:25:4F:4B:D5:01:03:7C`. No constituye autorización comercial ni reactiva una instalación anterior.

## Transporte y límites

Adaptadores HTTP experimentales con kernel Laravel real en procesos CLI independientes: cookies, CSRF, contraseña, MFA, permisos y aislamiento se conservan. Cloud comparte código de solo lectura, pero tiene configuración, almacenamiento, esquema y credenciales propios. El servidor Local conserva el control privado del supervisor. El transporte HTTP no crea un ámbito financiero efímero ni entrega sus secretos al navegador.

La prueba financiera preparada usa exclusivamente `OfflineOperationalContext::forTest` y el catálogo/diario reales del runtime; no un firmante paralelo. Sigue pendiente su resultado integrado. La tolerancia temporal de cinco segundos no cambia.

## Almacenamiento y continuación

Máximo autorizado: **0,968 GiB** adicionales y mínimo **8 GiB** libres. Se conserva C06, E01 y toda evidencia previa. El ZIP oficial de Firefox permanece retenido; SHA256 `17abdb829293f482dae4c85be9e0dff5995a66457d8b3ca7a7efc6f5ef9c08c5`, comprobado frente a la descarga HTTPS observada; no se presenta como checksum firmado del editor.

Antes de la continuación: 9,535 GiB libres. Censo conservador de artefactos propios retenidos, redondeando archivos a bloques y reservando metadatos: 724.430.848 bytes. Proyección adicional del nuevo segmento: 251.658.240 bytes; suma 976.089.088, inferior al máximo 1.039.382.085. Este cálculo incluye los intentos anteriores, aunque otros procesos hayan liberado espacio. Monitor con registro cada dos segundos y parada solicitada a los procesos propios; no limpieza automática ni intervención de otros servidores.

El primer coordinador terminó y su evidencia quedó copiada antes de iniciar la continuación. Las autorizaciones sintéticas anteriores no se extendieron. La nueva ejecución utiliza identidades propias y cobertura ficticia de cinco minutos para vencimiento natural, sin cambiar el reloj ni contratos reales.

## Verificación ya aprobada y aceptación pendiente

TypeScript y build aprobados. La carga diferida mínima del panel local reduce el bloque App de 500.769 a aproximadamente 497.930 bytes y elimina el aviso de tamaño; no se elevó el umbral. Pint y sintaxis de los archivos afectados aprobados antes de la continuación.

Pendientes: resultados de paneles reales con MFA, continuidad financiera y sus importes, consulta con Cloud detenido, renovación/revocación y acuses, reinicio y persistencia, cierre ordenado, cuentas revocadas y presupuesto final. No se publicará alpha.6 ni se declarará cierre si falta un criterio.

Dependencias productivas conservadas: custodia KMS/HSM, distribución y recuperación productiva de raíces, autoridad financiera y fencing de 6-B5. Licencias permanentes deshabilitadas; ventanas comerciales sin valor predeterminado. Principal 3323, Louis Pizza, original 3318, XAMPP y respaldos fuera de esta prueba.

## Resultado de la continuación y bloqueo concreto

El segundo intento superó el fallo de confianza TLS, pero el formulario Cloud no apareció. El registro real de Laravel muestra una ruta duplicada `backend\C:\...\cloud-storage\bootstrap`: `normalizeCachePath` reconoce los prefijos `/` y `\`, pero no el prefijo de unidad recibido por esta configuración experimental. Se corrigieron únicamente los tres valores de caché del fixture a rutas relativas al backend que resuelven dentro de su almacenamiento privado. Prueba dirigida sin SQL: defecto previo reproducido y resolución correcta de `APP_CONFIG_CACHE`, `APP_SERVICES_CACHE` y `APP_PACKAGES_CACHE`, aprobadas. **La corrección aún no está validada por HTTP integrado**.

Ambos intentos terminaron con error; no se contabilizan como pruebas integrales aprobadas. Las 14 aserciones de filtros se ejecutaron en cada contexto nuevo, sin presentar esa repetición como cobertura diferente. No hubo validación integrada de MFA, panel Local, finanzas, revocación ni reinicio comercial completo. No hay capturas aprobadas de los paneles reales para entregar.

Estado final observado de los cuatro esquemas nuevos: 125 migraciones cada uno; cuentas temporales revocadas según los manifiestos cerrados por el runner. Consulta SQL de solo lectura en 3322 confirma **0 ventas y 0 pagos en los cuatro**. Los listeners propios 5470/5468/5218/8038/5297 ya no están activos. El cierre ordenado del servidor Cloud carece todavía de evidencia completa: no se afirma aprobado por el mero hecho de que el proceso haya terminado. Fixtures, diarios, claves protegidas y registros conservados; no se reactivaron autorizaciones vencidas.

Nuevo censo conservador de archivos de ambos intentos, incluyendo ZIP, Firefox/perfiles, dos paquetes Local, cuatro esquemas y reserva de metadatos: **867.557.376 bytes**. Máximo autorizado **1.039.382.085 bytes**; remanente **171.824.709 bytes (163,87 MiB)**. Otra ejecución integral requiere una proyección de **251.658.240 bytes (240 MiB)**: faltan **79.833.531 bytes (76,13 MiB)** dentro del tope, aunque el disco tenga aproximadamente **9,39 GiB libres**. No se inició una tercera ejecución ni se borraron evidencias para hacerla caber.

Propuesta pendiente de autorización: elevar el máximo adicional total a **1,125 GiB**, manteniendo mínimo 8 GiB, todas las evidencias y controles. Es una previsión con margen, no una garantía de consumo ni autorización implícita. Antes de cualquier continuación se deben medir nuevamente los artefactos y comprobar que no haya procesos vivos; conservar las autorizaciones previas y crear un contexto nuevo. Revisar también la duración de la cobertura ficticia frente a los tiempos reales del hardware, sin extender autorizaciones ya emitidas ni cambiar ventanas comerciales o el reloj.

El código queda como avance experimental WIP, sin release alpha.6 ni declaración de cierre. Los métodos financieros nuevos siguen pendientes de ejecución dirigida dentro de la integración; no se anuncian verificados.

## Autorización de 1,125 GiB: intentos 3 y 4

Se aplicó exclusivamente el nuevo tope, sin cambiar mínimo físico, guardas, ventanas comerciales o recursos protegidos. Preflight: 9,393 GiB libres, 867.569.664 bytes de consumo conservador anterior y previsión de 251.658.240 bytes. Las fuentes de filtros se compararon con WIP `619604b`; sus 14 aserciones se reutilizaron mediante evidencia privada con hashes, sin volver a ejecutar esa regresión. Se conservaron TLS, TypeScript y build aprobados.

**Intento 3:** Cloud real sobre esquema propio de 3322, acceso real con contraseña y MFA, consulta y filtro paginado desde Firefox con CA explícita; objetivo fuera de los primeros 100 encontrado. Cero errores JavaScript en ese flujo. Se conservaron capturas reales de empresa/Cloud con datos ficticios en `docs/assets/b4-lab-20261227-cloud-{desktop,mobile}.png`; son capturas parciales, y el recorte móvil no demuestra por sí solo la distribución completa del panel de licencias. El panel Local se detuvo antes de autenticar por una expectativa incorrecta: un dispositivo no vinculado debe recibir **403** del guard de red, no **401**. Se corrigió solamente la aserción; servidor, permisos y vínculos no se relajaron.

**Intento 4:** se reutilizó el perfil privado del sondeo TLS, independiente del perfil Cloud, evitando otra copia de Firefox. Previsión documentada reducida a 168 MiB: paquete Local, dos esquemas pequeños, incremento de perfiles ya existentes, registros y reserva de metadatos. Cloud volvió a arrancar por HTTPS. La prueba negativa nueva esperaba 419 de un `fetch` del mismo origen sin token; recibió 200 y se detuvo antes de Local y finanzas.

**Diagnóstico corregido de CSRF:** no existe evidencia de una omisión por `testing`. `CloudRequestForgery::runningUnitTests()` ya devuelve `false`. El middleware Laravel `PreventRequestForgery` permite `Sec-Fetch-Site: same-origin` como defensa válida; por eso el navegador autorizado pudo confirmar la misma política explícita sin cambiar sus condiciones. Se conserva esa operación real de laboratorio; no se revierte ni se presenta como ataque. La aserción era incorrecta. Se cambió el cliente negativo preparado para usar HTTPS real con CA explícita, sesión del actor y ausencia de token/metadatos válidos. Esa comprobación HTTP corregida todavía no se ejecutó.

Prueba dirigida del middleware Cloud **sin SQL**: cuatro casos aprobados — origen cruzado sin token 419, cliente sin metadatos ni token 419, navegador `same-origin` 200 y token de sesión válido 200. Middleware de producción sin modificaciones. No se ignoraron certificados ni se cambió la confianza de Windows.

### Guarda financiera reforzada, todavía pendiente de integración

La vía CLI preparada consulta ahora el estado real del runtime y su piso sellado en cada operación, en lugar de usar únicamente el catálogo retenido al abrir el ámbito. El adaptador comprueba además que el código instalado coincida con las guardas actuales; si no coincide exige un fixture nuevo, sin editar el manifiesto del paquete instalado. El borrador de actualización en caliente **no se ejecutó** y no se conserva como mecanismo ejecutable del repositorio. No se modificó el código de ningún runtime ya instalado, sus identidades, certificados o diarios.

Se preparó una regresión que comprueba pérdida de confianza durante el ámbito financiero y restauración intacta de la identidad de ese fixture; **no ejecutada**. No se declara verificada la continuidad financiera, el panel Local ni el cierre integral. Autoridad ordinaria/productiva deshabilitada; plazo efímero 900 s y tolerancia temporal de cinco segundos conservados. Los límites superiores del runner y del intercambio son tiempos de espera de prueba, no extensiones de autorización comercial. Las nuevas coberturas ficticias fueron de diez minutos; ninguna autorización anterior se extendió.

### Cierre y presupuesto final de esta continuación

Ocho esquemas sintéticos retenidos en 3322, 125 migraciones cada uno, ocho cuentas temporales revocadas. Consulta final de solo lectura: **0 ventas y 0 pagos en los ocho**. Los servidores Cloud de los intentos 3 y 4 dejaron recibos `orderly:true`, `workers:0`; no hay listeners propios en 5470/5468/5218/8038/5297. No se intervino el motor SQL ni servidores ajenos.

Censo conservador acumulado: **1.126.113.280 bytes**, incluyendo anteriores intentos y reserva de metadatos de 24 MiB. Tope vigente: **1.207.959.552 bytes (1,125 GiB)**. Remanente: **81.846.272 bytes (78,05 MiB)**; otra integración optimizada requiere **176.160.768 bytes (168 MiB)**. Faltan aproximadamente **89,95 MiB** dentro del presupuesto. Espacio físico observado: aproximadamente **9,11 GiB**, superior al mínimo, pero no autoriza exceder el tope acumulado.

No se inició un quinto intento, no se efectuaron limpiezas y no se reactivaron cuentas o autorizaciones cerradas. Propuesta revisable, **no autorizada**: máximo acumulado **1,375 GiB**, conservando mínimo 8 GiB y todas las evidencias; permitiría la previsión de 168 MiB y unos 166 MiB de margen. Revalidar de nuevo antes de cualquier ejecución. WIP permanece en alpha.5; no release alpha.6, cierre de 6-B4, B5, merge ni offline Louis Pizza.

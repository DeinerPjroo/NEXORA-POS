# 6-B4 — derechos comerciales offline

26 diciembre 2026. Rama `wip/offline-license-b4-0481`; incremento actual experimental0.48.0-alpha.3 desde `6cf37fd`. Autorización del adjunto `53ec804d` exclusivamente para aprovisionamiento confiable e integración del runtime en3322. B2/B3 aprobados conservados, sin merge main. **6-B4 IN_PROGRESS**. Los apartados A/B conservan evidencia histórica; los pendientes vigentes se enumeran en C.

## Tercer incremento: aprovisionamiento y runtime — verificado en laboratorio

Alcance autorizado26dic2026 desde `6cf37fd`: exclusivamente laboratorio3322, datos ficticios y runtime6-B1/B2/B3. No integración financiera ni activación de Louis Pizza. C validado experimentalmente; no certificación productiva ni cierre6-B4.

### Procedimiento de confianza

1. El propietario local inicializa la identidad de recibos desde la consola privada del runtime. Se valida propietario activo, sucursal, permiso administrativo y contraseña; se exige el factor local existente cuando está configurado. Se genera una clave Ed25519 propia, protegida con DPAPI CurrentUser bajo la ACL privada de la instalación. No comparte claves con TLS ni con Cloud. Una identidad previa o un binding SQL existente impiden regenerarla silenciosamente.
2. El administrador Cloud, con permisos propios y MFA, registra la instalación y su clave pública; prepara `enrollment.prepare` con contraseña y factor fresco. La autorización firmada dura300segundos y vincula instalación/empresa/sucursal/licencia/clave pública de recibos, nonce aleatorio, operación y huella de raíz. No es un bearer token: exige prueba firmada con la clave local. UUID, IP o hardware no sustituyen esa prueba.
3. El operador obtiene la huella pública desde la consola Cloud autenticada y la verifica independientemente antes de introducir `expected_fingerprint` en `commercial-enroll`. **No debe copiar automáticamente la huella del mismo archivo de autorización recibido.** El catálogo se verifica con esa raíz y el grant con una hoja admitida; se comprueban identidad, vigencia y clave local. Una raíz sustituida no puede convertirse en confiable por incluirse en el paquete.
4. La raíz y binding quedan sellados con DPAPI, junto al diario externo de catálogos. La instalación produce una prueba del digest exacto de la autorización y su operación; `enrollment.confirm` comprueba firma, actor/revisión, plazo y uso único. Replay de la misma solicitud Cloud devuelve el recibo original sin extender fechas. Nueva confirmación o nuevo enrolamiento sobre una instalación confirmada se rechazan. Si un enrolamiento ya fijado no se confirmó dentro del plazo, no se resetea: requiere intervención administrativa y, cuando no puede recuperarse la evidencia original, una instalación nueva conservando la anterior.

### Recepción y consulta local

Se reutilizan `OfflineLicenseLedger`, `OfflinePublicKeySet`, el supervisor y las guardas existentes. La consola privada `identity-control.mjs` admite `commercial-initialize`, `commercial-enroll`, `commercial-keys`, `commercial-receive`, `commercial-status` y `commercial-recovery-confirm`. No hay endpoint público ni panel visual nuevo; los comandos requieren un supervisor vivo, su token de control, perfil explícito `commercialExperiment`, lease vigente de `LocalCommercialRuntimeTest`, contexto local3322 y propietario autorizado. El perfil carga Sodium solo en su PHP privado. No se modifica PHP/XAMPP global.

La confianza persiste fuera de SQL: raíz/binding sellados, catálogo firmado con revisión/digest y piso del último recibo comercial. Cambiar la raíz o restaurar un catálogo anterior no reinicia esos pisos. La rotación legítima conserva claves históricas para comprobar el diario, pero las hojas revocadas no autorizan nuevos manifiestos. Esa separación permite recibir una revocación nueva sin usar una clave comprometida como autoridad vigente.

Cada emisión Cloud expone también el UUID de su operación de entrega, conservado en el registro idempotente existente. El recibo local versión2 firma instalación, empresa, sucursal, licencia, revisión, digest, operación durable y fase. Cloud rechaza incluso una firma de identidad válida si confirma otra operación. Para instalaciones enroladas no admite el recibo legado versión1. La firma se genera después del commit y de comprobar la fila durable correspondiente; el diario precede al commit. Un corte tras el commit y antes de firmar permite reintentar exactamente sin una segunda recepción ni nueva vigencia. El punto de fallo del ensayo existe solo en la consola del fixture registrado, nunca como opción de API/producto.

`commercial-status` prepara el contrato del futuro panel: estado y restricciones, revisión, claims con plan/modalidad/presupuestos, última recepción validada, segundos offline restantes, confianza/huella/piso del catálogo, cuarentena y revocación. Consulta SQL y evidencia local sin solicitar Cloud. `financial_operations_enabled` permanece siempre falso; `can_start` describe únicamente la decisión comercial, no autoriza escrituras financieras ni salta permisos.

### Recuperación y límites

Restaurar SQL conservando la evidencia externa no devuelve revisiones antiguas. Pérdida/alteración del diario, claves o confianza produce restricción; no hay fallback, creación automática de claves ni limpieza para conseguir que pase. La recuperación administrativa verifica contraseña y factor local configurado, huella original, identidad sellada restaurada desde su respaldo y diario consistente. Registra auditoría y conserva el estado revocado/vencido; no cambia el reloj, la vigencia ni las revisiones. Si la identidad original no es recuperable, no se reconstruye a partir del UUID/IP: requiere nuevo enrolamiento de otra instalación y revisión administrativa de las reservas existentes.

Los reinicios de PHP/consola y supervisor usan la identidad de arranque inmutable de6-B3. No se modifican el reloj monotónico, la tolerancia5segundos, la cuarentena ni la revalidación temporal con contraseña/MFA. No se reinicia Windows en este incremento. La reinstalación se evalúa mediante pérdida de identidad y rechazo de regeneración sobre el binding existente, junto a los controles de identidad; no se reinstala Windows ni se anuncia recuperación portable de DPAPI. Una reinstalación del sistema sin el contexto DPAPI original puede impedir descifrar el respaldo y exige el procedimiento de nueva instalación, sin reasignar automáticamente reservas anteriores. Restaurar coordinadamente SQL, diarios y todos los blobs DPAPI a un estado anterior, clonar íntegramente el contexto Windows o controlar su identidad de servicio excede la resistencia demostrada. DPAPI protege frente a otros contextos de usuario; no hace invulnerable al mismo usuario privilegiado. No se implementa fencing ni transferencia de autoridad6-B5.

### Contrato de custodia productiva y clasificación

`CloudOfflineSigningCustody` exige operaciones separadas para manifiestos, autorización de enrolamiento, catálogo público y ciclo de vida administrativo. Un proveedor HSM/KMS deberá preservar Ed25519/perfiles JWS/canonicalización y kid, usar identificadores opacos, impedir exportación de claves, controlar propósito/identidad de servicio, publicar una raíz autenticada, auditar de forma externa y soportar rotación, revocación y recuperación autorizadas. Debe gestionar plazos de indisponibilidad sin fallback a claves locales, respaldos/recuperación del proveedor y conservación de claves públicas históricas. No se contrata ni se configura infraestructura productiva.

Validable en laboratorio: firmas e interoperabilidad, scopes/MFA, DPAPI/ACL del usuario de desarrollo, durabilidad, revisiones, reinicios de servicios, permisos SQL y separación de configuraciones. Requiere infraestructura productiva: aislamiento entre hosts/cuentas de servicio, custodia no exportable real, cadena de distribución/recuperación de raíz, almacenamiento/respaldos externos, supervisión/auditoría externa y operación ante compromiso de infraestructura. El proveedor cifrado experimental continúa explícito y no equivale a HSM.

La prueba de separación utiliza dos procesos Laravel, dos esquemas/cuentas3322 y APP_KEY distintas; intercambia exclusivamente material público/autorizaciones/manifiestos/recibos. La cuenta local tiene DML solo sobre su esquema y no puede consultar la tabla de custodia Cloud. Comparten el computador y usuario Windows del laboratorio: esto no demuestra aislamiento frente a ese usuario o un administrador del host. La restauración dirigida afecta únicamente tablas comerciales sintéticas, nunca datos operativos principales.

### Resultados dirigidos de C

- Runtime local real:1test/39aserciones en `nexora_test_4ed72a5567fdd817`,517.897segundos. HTTPS con CA propia verificada, identidad DPAPI, huella incorrecta, firma alterada antes de persistir, corte simulado después del commit/antes de firmar, replay sin duplicados, reinicio real del supervisor/PHP/worker con boot estable, consulta sin Cloud, catálogo alterado/anterior, rotación y clave comprometida, revocación durable y recibos firmados.
- Cloud separado:1test/4aserciones en `nexora_test_9beabefacf61c9fa`. Proceso/configuración/credenciales/APP_KEY distintos; recibe prueba real del cliente y acuse versión2 de la operación emitida. Reserva comercial conservada tras la revocación. El cliente no tiene acceso SQL a la custodia Cloud ni recibe sus claves privadas/APP_KEY.
- Enrolamiento:1test/10aserciones en `nexora_test_12dc4d767dd48f42`; MFA,5min, prueba inválida, replay exacto, uso único, rechazo de nuevo enrolamiento sobre instalación confirmada y vencimiento con una prueba válida de otra instalación sintética.
- Operación exacta del acuse:1test/3aserciones en `nexora_test_b70b54988f048b0d`; una firma válida para otra operación se rechaza y la correcta se admite sin liberar capacidad.
- Confianza pura:1test/5aserciones; raíz sustituida, catálogo alterado, retroceso y catálogo diferente con igual revisión rechazados. Contratos Node6tests aprobados, incluidos lease comercial/identidad/red explícitos y guardas previas afectadas.

Total vigente: **5 casos PHP únicos/61aserciones +6tests Node**. Migración122 exclusivamente sandbox;123 migraciones completas por fixture. Las cuentas de los ensayos quedaron revocadas; puertos5218/8038/5297/5468 sin listeners al finalizar. No nueva instancia SQL permanente. El checkpoint SQL de3599bytes, verificado SHA256 antes de restaurar, contiene únicamente las dos tablas comerciales de ese fixture: no es un respaldo completo del restaurante. La restauración anterior fue bloqueada incluso al retirar temporalmente los diarios recientes, conservando el piso DPAPI. Reaplicar exactamente la revocación recuperó la revisión3 sin devolver derechos. Pérdida de diario/identidad, intento de regeneración y recuperación administrativa mantuvieron la restricción/revocación. Los archivos originales retirados durante las pruebas se conservaron y repusieron, sin borrado de fixtures.

Intentos conservados: `b7cb6408185f605f` fue rechazado correctamente por cuenta de fixture con DDL; se corrigió a DML exclusivo, sin relajar `probe.php`. `abaf1d52810d6c55` y su Cloud `47c3a728e6c9ecf4` detectaron código de salida cero en errores CLI: se añadió rechazo no-cero y error genérico, sin omitir validaciones. Ambos cerraron sus cuentas. Un ciclo intermedio `839a2b5ff32d084c`/`57434a085420bc7c` aprobó1/35 +1/4; se repitió únicamente la integración al añadir el piso sellado de recibos, el SQL restaurable y la operación de entrega exacta, no por rutina. La prueba inicial de enrolamiento1/9 fue sustituida por el caso ampliado1/10. Rechazos de consola se registran sin datos de entrada ni material privado. Pint/sintaxis/formato dirigidos aprobados; no UI, capturas, build ni suites generales por no cambiar interfaces.

Espacio comprobado:19.77GiB antes del incremento y18.52GiB después. Principal3323 no consultada ni modificada en C; se conserva la referencia histórica de2712ventas/2921pagos, sin atribuir una nueva comprobación. Louis, XAMPP, original3318, respaldos, mapas y evidencia anterior intactos. No se realizó reinicio de Windows, corte eléctrico ni prueba física nueva de Samsung/iPhone. El intercambio Cloud/local del laboratorio usa archivos públicos en un directorio con ACL del usuario/SYSTEM, no un conector productivo a un dominio remoto. La huella tiene confirmación administrativa explícita; no se anuncia aprovisionamiento remoto automático sin esa ceremonia.

### Pendientes vigentes después de C

1. Próximo incremento: integración operativa y continuidad de obligaciones financieras existentes, con permisos/estados reales y pruebas específicas; no iniciado bajo esta autorización exclusiva de C.
2. Panel administrativo y estabilización final de6-B4; no desarrollar aún toda la interfaz en este incremento.
3. Despliegue/custodia productiva, distribución autenticada de raíces y recuperación entre identidades Windows/hosts, según la clasificación anterior. No afirmar validación HSM ni resistencia absoluta a restauración/clonación coordinada.
4. Fencing, transferencia de autoridad y sincronización real corresponden a6-B5/posteriores y permanecen sin iniciar. No instalador definitivo, offlineLouis ni merge main.

## Evidencia y alcance histórico del segundo incremento

Servicios reales sobre los planes, contratos, excepciones y capacidades efectivos existentes: registro manual autorizado de instalación/sucursal, política explícita, reserva de presupuestos, emisión, renovación, revocación, acuse firmado y liberación controlada. No se crean suscripciones paralelas ni precios. Se conserva la proyección y el receptor de alpha.1. Las ventanas siguen siendo24h/72h/7d/15d/30d, sin duración predeterminada, limitadas por contrato; permanente continúa deshabilitado.

Permisos `cloud.offline.view`, `.manage`, `.keys.manage`, `.release`; propietario Cloud administra, auditor solo consulta. Se utiliza la sesión Cloud independiente, versiones personales y MFA existente. Bootstrap, rotación, revocación de claves y liberación requieren contraseña y factor fresco, consumido bajo lock. UUID de operación + hash HMAC + actor/empresa/acción permiten replay exacto sin fechas nuevas; revisión obsoleta o reutilización con otros datos se rechaza. Auditoría de mutaciones con razón, actor y metadatos, sin claves/factores/contraseñas. Ningún servicio otorga acceso a pedidos, clientes, pagos o archivos del restaurante.

Rutas experimentales bajo `/api/v1/cloud`:

- GET `offline/keys`; POST `offline/keys/{bootstrap|rotate|revoke}`.
- GET `companies/{company}/offline` y `.../{installation}/history`, paginados100 por página.
- GET `companies/{company}/offline/{installation}/manifests/{revision}`: JWS autorizado, `no-store`.
- POST `companies/{company}/offline/actions/{action}` con esquema cerrado: `policy.configure`, `installation.register`, `allocation.configure`, `manifest.issue`, `manifest.revoke`, `revocation.receive`, `allocation.release`.

Son servicios experimentales ejercitados mediante el kernel HTTP real y CLI de pruebas, **no una activación de la instalación principal ni un panel ya entregado**. Guardas exigen CLI/testing, opt-in6-B4, identidad3322 y manifiesto de fixture registrado. Fuera de ese contexto no están disponibles. La migración121 vive solo en `database/sandbox/commercial`, no en migraciones operativas;122 migraciones en los nuevos fixtures. No se cambia PHP global, firewall, servicios Windows ni instancias permanentes.

### Custodia y confianza

`CloudOfflineSigningCustody` separa proveedor de firma y verificador público. `experimental_encrypted_db` debe seleccionarse explícitamente mediante `NEXORA_OFFLINE_CUSTODY_PROVIDER`; no hay proveedor predeterminado ni fallback. Generación Ed25519 CSPRNG de libsodium, claves privadas cifradas con Laravel Crypt y contexto de propósito/kid; descifrado solo en el firmante, limpieza de memoria de mejor esfuerzo. Claves públicas se contrastan con el material descifrado. No se entregan claves privadas comerciales a instalaciones, manifiestos, DTO, frontend o logs; tampoco se incluyen en el repositorio. El contexto de identidad local rechaza este proveedor.

Una raíz experimental firma el catálogo público con propósito JWS separado. Cada mutación genera una revisión y bundle persistido; una rotación retira la hoja anterior para nuevas emisiones pero conserva su verificación histórica; una revocación la excluye. Una hoja activa comprometida se sustituye y agrega `security_hold` a todas las instalaciones que recibieron firmas suyas. La raíz pública **debe fijarse fuera del bundle** por enrolamiento autenticado/huella verificada. `OfflinePublicKeySet` rechaza revisiones anteriores y distintos bundles con igual revisión cuando su llamador aporta el piso persistido. La integración durable de ese piso y del enrolamiento en runtime sigue pendiente; no se toma la raíz de una respuesta como confianza automática.

Este proveedor cifra en reposo pero **no equivale a HSM/KMS**: el proceso Cloud con APP_KEY puede descifrar. Producción requiere proveedor separado revisado, ACL e identidad de servicio, clave maestra fuera de la base y de sus respaldos, custodios/autorización, auditoría externa, recuperación y distribución autenticada de raíces. Rotación/compromiso de raíz y recuperación de instalaciones afectadas no tienen automatización permisiva. Los fixtures colocan componentes sintéticos en un esquema para probar interoperabilidad; eso no valida despliegue físico Cloud/local ni autoriza copiar sus tablas de custodia o APP_KEY a restaurantes. No se afirma resistencia absoluta ante administradores maliciosos o restauración coordinada del almacenamiento.

### Presupuestos y liberación

Transacción con orden actor→bóveda→empresa→instalación; la bóveda serializa cambios de claves y asignaciones y el lock empresarial conserva la suma. Cada capacidad offline tiene presupuesto entero finito explícito incluso si el contrato es ilimitado; máximo técnico por asignación1000000, sin convertirlo en condición comercial. Cupos contractuales se obtienen del `CloudLicense` efectivo; el cupo global de dispositivos LAN es política explícita adicional porque no existe un campo contractual equivalente para ese recurso. No se inventan derechos de planes. Cada instalación reserva una sucursal; la política es conservadora y no identifica dos instalaciones como un mismo escritor.

Después de emitir, reducir un presupuesto no reduce su reserva anterior. Ni vencer la licencia, ni solicitar revocación, ni recibir un acuse libera por sí solo capacidad. Estados administrativos separados: `revocation_issued`, `revocation_received`, `released`. El acuse JWS debe corresponder a instalación/licencia/revisión/digest exactos y verificar con la clave pública de identidad de recibos registrada; esa identidad es distinta de las claves privadas comerciales Cloud. No existe un botón de recepción sin prueba firmada.

Liberación exige acuse, vencimiento de **todas** las autorizaciones activas anteriores, ausencia de `security_hold`, permiso y contraseña+MFA nuevos. No hay force release ni recuperación automática por desconexión. Clave comprometida mantiene el bloqueo incluso después del plazo. Esto libera solo una reserva comercial del laboratorio, **nunca autoridad financiera**. Fencing, clones, confirmación de drenaje, autoridad por recurso y conciliación con consumo online pertenecen a6-B5; no se implementan ni se declaran resueltos aquí.

### Verificación de este incremento

Pruebas dirigidas exclusivamente3322, sin suites generales ni interfaces modificadas. Administración final4tests/49aserciones en `nexora_test_3aa66e2144468ff9`: HTTP/CSRF/MFA, permisos, custodia, rotación/revocación, entradas inválidas, liberación condicionada y reducción de presupuesto sin liberar reservas anteriores. Carrera real con dos actores Cloud:1test/8aserciones, una asignación aceptada y otra409, total conservado; fixture `nexora_test_24af4781c1584445`. Integración Cloud→JWS→receptor local existente y renovación:1test/12aserciones, `nexora_test_6ed8eee4c8ffca96`, sin ventas/pagos/caja. Total final6tests/69aserciones. Tres manifiestos de ejecución confirman exit0,122 migraciones y cuentas temporales revocadas; fixtures conservados. Pint y formato dirigidos aprobados. Espacio libre21.91GiB antes y20.83GiB después; sin limpieza de instancias o respaldos.

Intento inicial `91324be5102f763d`: primera prueba correcta, otras fallaron porque compartían la bóveda ya inicializada; se delimitó cada prueba administrativa con rollback transaccional, sin borrar fixtures. Intento `39721793b8b26c35`: cuatro casos administrativos aprobados, integración local produjo1205 porque la transacción externa retenía el ancla que la conexión independiente de cuarentena debía bloquear. Se separó únicamente esa integración en un caso con commits reales; pasó sin cambiar LocalIdentity, cuarentena, tolerancias ni conexiones de producción. Ambos fallos y evidencias se conservan. Las correcciones de tiempo del fixture se limitan a Carbon de Cloud para comprobar vencimiento antes de liberar; nunca al reloj Windows ni al ancla6-B3.

Principal3323 no consultada ni modificada en este incremento; no se atribuye nueva verificación a sus conteos históricos. Louis Pizza, original3318, XAMPP, instancias anteriores, respaldos y fixtures permanecen conservados. Preservar evidencia y cuentas temporales cerradas por el runner; sin barridos de retención. Quedan pendientes integración runtime/enrolamiento seguro, restauración/reinstalación, continuidad comercial/financiera y panel administrativo, además de custodia productiva. **No cierre6-B4,6-B5, Sync real, instalador definitivo, offlineLouis ni merge main.**

## Evidencia histórica de alpha.1

`CloudOfflineSnapshot` proyecta el resultado del `CloudLicense` existente: plan/versión/contrato, derechos efectivos, excepciones ya aplicadas, módulos, capacidades Payments y límites. Reutiliza `CloudEntitlements`, `CloudModules` y `CloudPaymentCapabilities`; no crea otro motor de suscripciones ni precios. Rechaza cobertura vencida, empresa restringida y legado sin contrato para nuevas emisiones offline. La invocación administrativa real de esta proyección sigue pendiente.

El perfil JWS cerrado utiliza `alg=Ed25519`, `typ=nexora-offline-commercial+jws`, `kid` explícito y libsodium existente. El firmante está separado en `Domains/Cloud`; el receptor utiliza exclusivamente claves públicas confiables fijadas por su llamador. No acepta una clave adjunta al manifiesto como raíz de confianza. En las pruebas las claves privadas sintéticas permanecen en memoria del firmante y no se exportan al receptor, SQL ni diario. **La custodia operativa de claves y el aprovisionamiento/rotación administrativos Cloud todavía no están integrados.**

Referencias primarias: [algoritmo JOSE Ed25519, RFC9864](https://www.rfc-editor.org/rfc/rfc9864.html#section-4.1.1), [firma detached en PHP](https://www.php.net/manual/en/function.sodium-crypto-sign-detached.php). Se usa la biblioteca establecida, no algoritmos criptográficos propios.

Canonicalización restringida compatible con el subconjunto previsto en6-A1: claves ASCII, cadenas UTF-8, enteros seguros, booleanos/null/listas. Sin floats, objetos arbitrarios, campos desconocidos, claves duplicadas o base64url alternativo. No se anuncia una implementación JCS general. El round-trip canónico exacto rechaza duplicados y representaciones ambiguas. Interoperabilidad PHP→Node real aprobada, incluida una cadena con U+2028.

El manifiesto contiene UUID de licencia/empresa/sucursal/instalación, modalidad, tipo de derecho, contrato/plan, revisiones, emisión/vigencias, ventana offline explícita, módulos/capacidades, límites, presupuestos y políticas de renovación/revocación. Ningún precio privado ni secreto. Ventanas24h/72h/7d/15d/30d, **sin valor comercial por defecto**; plazo efectivo acotado también por el periodo contractual vigente.

Web, Local+Cloud y permanente son tipos diferenciados. La proyección Cloud solo emite Web o Local+Cloud por ahora; una modalidad permanente estructuralmente válida continúa con `permanent_not_enabled` y no permite iniciar operaciones. No se comercializa ni se confunde con suscripción vencida.

## Persistencia y seguridad del prototipo

Migración120 únicamente en `database/sandbox/commercial`, guard CLI/testing/6-B4 + identidad real3322. Añade bindings/recibos, con FK de empresa/sucursal/actor. No pertenece a migraciones normales ni se permite aplicarla en3323.

`OfflineLicenseLedger` exige además los guardas de6-B3 y reloj confiable vigente. Sus entradas están limitadas a casos registrados del evaluador3322. **No hay ruta HTTP ni activación comercial operativa en este incremento.** El registro inicial CLI requiere propietario y ámbito empresarial; el enrolamiento comercial administrativo con MFA será integrado antes de habilitarlo como funcionalidad.

Recepción: firma y contexto exactos → Tenant lock → binding/revisión → diario firmado → SQL/recibo/auditoría. El diario inmutable está fuera de la transacción SQL, bajo `runs/<esquema>.commercial/<instalación>`. Un rollback posterior al diario deja una revisión superior que bloquea las anteriores hasta recibir exactamente el manifiesto pendiente. No se elimina la evidencia para conseguir que un reintento pase. Faltas/inconsistencias del diario bloquean; los reintentos exactos no cambian fechas ni duplican recibos.

La protección demostrada cubre rollback SQL conservando el diario y cambios de identidad. No se presenta como resistencia frente a restaurar coordinadamente todo el almacenamiento o a un administrador Windows malicioso. Recuperación/reinstalación y confianza de aprovisionamiento requieren más validaciones en6-B4; clones, reparto de autoridad y fencing pertenecen a6-B5. El registro por sí solo no autoriza ningún escritor financiero.

Los presupuestos son finitos y explícitos incluso si un límite global es ilimitado. El cliente evalúa uso local contra su presupuesto; **no supone conocer uso simultáneo de otras instalaciones**. La reserva y administración de presupuestos globales en Cloud siguen pendientes. El cupo de dispositivos locales se exige expresamente en la política, sin inventar una condición de suscripción existente.

Estados evaluados: activo, vencido contractual, ventana offline agotada, programado, revocado, cuarentena, Web sin operación local y permanente no habilitado. El estado conserva la información y señala continuidad; **no es una autorización genérica para completar obligaciones**. La conexión a los contextos reales de continuidad de `CloudOperationAccess`, caja/pagos/pedidos y sus pruebas financieras está pendiente.

No se cambia la protección temporal de5segundos, el evento inmutable de arranque ni la cuarentena de6-B3. Las pruebas temporales utilizan claims sintéticos o un boot simulado dentro del fixture; no alteran el reloj Windows. Una revocación remota desconocida no se anuncia inmediata estando desconectado.

## Pruebas ejecutadas

- Unitarias5/58: firma, perfil canónico, alteración, claves no confiables, identidad cruzada, vencimientos, reloj no confiable, capacidades, revisión/replay/renovación/revocación, cambio de clave pública confiable, modalidad permanente inactiva y cinco ventanas con clamp contractual.
- SQL3322:3/34 en `nexora_test_12a143a68efec2ab`: recepción durable, replay, claves públicas fijadas y retiro de clave anterior, aislamiento empresarial, rollback SQL/diario y reintento exacto, vencimiento/revocación/cuarentena. Sin ventas ni pagos creados.
- Carrera real2workers:1/10 en `nexora_test_4aef9199a349b531`: mismo manifiesto/UUID, ambas respuestas coinciden, un recibo, una revisión, un evento y un marcador firmado.
- PHP/libsodium→Node: firma y canonicalización verificadas con material público. Libsodium1.0.22 ya estaba en la distribución; se cargó con `-d extension=sodium` solo en procesos experimentales, sin cambiar php.ini global o XAMPP.

Primer intento de compilación usó una llamada no permitida en una constante PHP: corregido a catálogo dinámico reutilizado. Primer grupo SQL falló por acceder al rol fuera de `TenantContext`: corregido delimitando el contexto, sin omitir scopes. Fallo y fixture `nexora_test_36ba518bd6efdb14` conservados. No se declaran aprobados esos intentos. La revisión automática rechazó inicialmente la autorización del adjunto; se aportaron sus líneas exactas y el mismo alcance fue aprobado, sin cambiar ni evadir guardas.

El evaluador nuevo no ejecuta barridos/limpieza de retención y conserva los fixtures de6-B4; usa los workers y barreras existentes. Cuentas temporales revocadas al terminar. No se ejecutaron suites generales, Playwright, builds o verificaciones visuales: no cambió ninguna interfaz.

Comandos dirigidos:

```powershell
C:\xampp\php\php.exe -d extension=sodium backend/vendor/bin/phpunit -c backend/phpunit.xml backend/tests/Unit/OfflineCommercialManifestTest.php
C:\xampp\php\php.exe -d extension=sodium scripts/evaluate-sql.php --filter=OfflineCommercialLicenseTest --local-commercial
C:\xampp\php\php.exe -d extension=sodium scripts/evaluate-sql.php --filter=OfflineCommercialLicenseConcurrencyTest::test_replayed_signed_revision_is_applied_once --local-commercial
```

## Pendientes registrados en alpha.1 — históricos, actualizados por B/C

1. Administración Cloud real de política, binding, asignaciones, emisión, renovaciones y revocaciones: permisos/MFA/auditoría y servicio de custodia de claves privadas. Sin condiciones definitivas de permanente.
2. Canal confiable de claves públicas y rotación administrativa autorizada; las pruebas de este incremento solo cambian el keyring confiable del fixture.
3. Integración del manifiesto con el runtime, recepción administrativa y estado consultable, guardas de reinicio/restauración/reinstalación, configuración de libsodium solo en el perfil experimental correspondiente.
4. Integrar los límites y contextos comerciales existentes en los servicios reales y validar continuidad financiera con obligaciones previas. No habilitar nuevas operaciones por un simple flag `existing_operations_preserved`.
5. Panel administrativo funcional, azul#1769CB, sin rediseñar Terminal. Pruebas dirigidas de interfaz y runtime completo, antes de estabilizar.

Espacio comprobado antes de crear artefactos:22.37GiB y despues21.91GiB; sin nueva instancia permanente ni limpieza de `.runtime` o respaldos. Todo SQL de pruebas/migraciones se ejecutó exclusivamente en3322. No se consultó ni modificó3323 en este incremento; se conserva la evidencia previa de2712ventas/2921pagos y hashes de6-B3, sin atribuirle una nueva verificación. Main, Louis, XAMPP, original3318 y respaldos no intervenidos. **No6-B5, Sync real, instalador final, offlineLouis ni merge main.**

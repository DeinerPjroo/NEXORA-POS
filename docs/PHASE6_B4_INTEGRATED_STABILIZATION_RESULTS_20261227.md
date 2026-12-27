## Estado vigente: intento 5 detenido, sin cierre ni alpha.6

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

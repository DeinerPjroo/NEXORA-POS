# 6-B4 — estabilización integrada, 27 de diciembre de 2026

Estado: **BLOQUEADO PARA OTRA EJECUCIÓN INTEGRAL POR EL TOPE ADICIONAL AUTORIZADO**, versión conservada `0.48.0-alpha.5`. No cierre de 6-B4, no 6-B5 ni operación productiva offline.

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

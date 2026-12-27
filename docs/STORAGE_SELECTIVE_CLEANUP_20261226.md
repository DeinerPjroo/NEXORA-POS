# Limpieza selectiva autorizada — 26 diciembre 2026

Se mantiene **0.48.0-alpha.5 /7a9a7c1**, rama `wip/offline-license-b4-0481`. Autorización del usuario: únicamente eliminación condicionada de los9 archivos del manifiesto sellado, sin ampliar la lista. **Resultado:7 eliminados y2 conservados.** No prueba integral, cierre6-B4,6-B5, operación offline productiva ni merge.

## Espacio real y diferencias

| Medida | Resultado |
| --- | ---: |
| Libre inmediatamente antes | 9476431872bytes /8.825615GiB |
| Libre al terminar | 9795670016bytes /9.122929GiB |
| Aumento neto observado | **319238144bytes /304.449219MiB** |
| Asignación NTFS de los7 archivos eliminados | 321290240bytes /306.406250MiB |
| Estimación original de los9 archivos | 322543616bytes /307.601563MiB |
| Asignación de los2 conservados | 1253376bytes /1.195313MiB |
| Diferencia entre asignación retirada y aumento neto | 2052096bytes /1.957031MiB |

La primera diferencia respecto al ahorro original corresponde a los2 archivos conservados. La diferencia restante es una variación neta del volumen durante la operación: incluye escrituras de evidencia/metadatos y posible actividad concurrente; no existe atribución exclusiva demostrada. No se presenta la suma de asignaciones como liberación medida garantizada. El espacio libre continúa siendo variable.

## Archivos eliminados y conservados

Las rutas siguientes son relativas **solo para lectura humana** a `C:\xampp\htdocs\NEXORA POS`. La ejecución utilizó rutas absolutas exactas verificadas contra el manifiesto y una lista literal de9 entradas; no expandió prefijos ni borró directorios.

| ID | Archivo | Resultado |
| --- | --- | --- |
| C05 | `.runtime\local-server\4d14e4f1-2441-41ed-8e54-4213c4e60c4e\backend\vendor\laravel\pint\builds\pint` | Eliminado |
| C06 | `.runtime\local-server\4d14e4f1-2441-41ed-8e54-4213c4e60c4e\backend\vendor\fakerphp\faker\src\Faker\Provider\nl_BE\Text.php` | **Conservado:** no se pudo identificar la imagen de un proceso durante esa revalidación |
| A01 | `.runtime\a4\microsoft.windows.sdk.cpp.nupkg` | Eliminado |
| A02 | `.runtime\a4\microsoft.windows.sdk.cpp.x64.nupkg` | Eliminado |
| A03 | `.runtime\a4\rustc.tar.xz` | Eliminado |
| A04 | `.runtime\a4\rust-std.tar.xz` | Eliminado |
| A05 | `.runtime\a4\nsis.zip` | Eliminado |
| E01 | `.runtime\a4\tauri-pos-1.png` | **Conservado:** consulta de procesos excedió20s, no se asumió que estuviera libre |
| E02 | `.runtime\a4\tauri-pos-2.png` | Eliminado; `tauri-pos-0.png` idéntico conservado |

No se reintentaron las retiradas omitidas para esquivar la condición fallida. Ambos archivos siguen presentes con sus hashes originales. El código Pint retirado es regenerable desde la fuente local independiente verificada; el paquete cerrado quedará incompleto en ese archivo hasta restaurarlo exactamente antes de cualquier futura verificación/arranque. No se modificó su manifiesto para ocultarlo.

## Revalidación y evidencia

- Se mantuvo el SHA256 de la lista aprobada: `575b71decc42618a822df6a71c2682b079c00de2f02767ed8c270c2616096df5`.
- Tamaños/hashes y ausencia de reparse points/junctions se comprobaron de nuevo. La identidad de procesos relevantes pudo consultarse mediante API nativa aunque CIM no mostraba argumentos; no se imprimieron contraseñas ni comandos privados, solo identidad de ejecutable y digest del comando.
- Restart Manager se utilizó **solo para consultar usuarios de cada archivo**, nunca para cerrar aplicaciones. Cada eliminación exigió consulta satisfactoria sin usuarios y ausencia de dependencias activas observadas. No se infirió libertad de uso cuando falló una consulta.
- Se obtuvo un handle exclusivo de lectura/eliminación normal y se volvió a comprobar tamaño, hash, tipo y única referencia sobre ese mismo handle antes de marcar eliminación. No flags POSIX/force, cambios de permisos/atributos, liberación forzada de locks ni procesos desconocidos detenidos. Se guardó intención durable antes de cada retirada.
- Las5 descargas se verificaron íntegramente en flujo HTTPS contra fuentes oficiales: tamaño y SHA256 coincidentes. No se guardaron nuevos payloads ni se creó un respaldo de los archivos eliminados. Las fuentes locales y la captura canónica también se verificaron por hash.
- Los fallos de consulta provocaron conservar C06/E01. Solo un ayudante de consulta creado por la propia operación agotó su timeout; no se intervino ningún servicio o proceso ajeno.

Evidencia de ejecución, hashes antes/después, decisiones y mediciones: [STORAGE_SELECTIVE_CLEANUP_20261226.json](STORAGE_SELECTIVE_CLEANUP_20261226.json). Prueba de descarga regenerable: [STORAGE_SELECTIVE_REMOTE_REVALIDATION_20261226.json](STORAGE_SELECTIVE_REMOTE_REVALIDATION_20261226.json). La propuesta original y su sello se conservan, sin reescribir su estado histórico.

## Integridad de recursos protegidos

**46 rutas protegidas comprobadas por SHA256 antes/después, todas iguales**, incluidas fuentes conservadas, manifiestos, identidad/DPAPI/certificados/diario y metadatos del runtime seleccionado, locks de dependencias y evidencia A4 referenciada. Las4 dependencias A4 excluidas continúan presentes, con sus hashes originales y apuntando al mismo archivo canónico del frontend. La junction no se modificó.

No se accedió a servidores SQL ni se emitieron consultas, migraciones, DROP/TRUNCATE/OPTIMIZE. No se tocaron archivos internos de3322/3323/3318, Louis Pizza, XAMPP ni respaldos SQL. Tampoco pagefile, hiberfil, temporales ajenos, almacenes de certificados Windows o configuraciones globales. No se atribuye a esta operación una nueva auditoría de integridad de tablas/ventas de la principal: se preservó mediante la exclusión estricta del ámbito de mutación.

## Presupuesto actualizado de estabilización

El presupuesto anterior de1GiB deja **8.122929GiB** desde la medición posterior: supera8GiB, pero falta preparar y validar transporte/TLS. Se identificó además que Firefox no está instalado; el presupuesto completo debe contemplarlo si se usa la solución TLS propuesta.

Se consultó el ZIP oficial de Firefox159.0/revisión1572 mediante HEAD y solo65557bytes del catálogo ZIP, sin instalación o descarga completa. Archivo132237406bytes; contenido370295015bytes; asignación por clusters estimada370429952bytes/62 archivos. Conservar simultáneamente ZIP y extracción supone **0.468145GiB** adicionales, antes de perfiles/metadata. [Medición](STORAGE_STABILIZATION_BROWSER_BUDGET_20261226.json).

Objetivo optimizado para el resto del escenario, sin quitar pruebas obligatorias:

| Componente | GiB objetivo |
| --- | ---: |
| Dos fixtures SQL pequeños, sin clonar históricos | 0.10 |
| Un paquete Local; código Cloud inmutable compartido | 0.07 |
| Almacenamiento Cloud y perfiles aislados | 0.02 |
| Crecimiento compartido SQL y temporales | 0.08 |
| Evidencia focalizada, sin HAR con credenciales ni video rutinario | 0.04 |
| Build previo a servidores/navegador | 0.01 |
| Checkpoints y recibos mínimos | 0.01 |
| Contingencia propia | 0.07 |
| **Subtotal objetivo del escenario** | **0.50** |
| Firefox, ZIP y extracción conservados | **0.468145** |
| **Objetivo completo simultáneo** | **0.968145GiB** |

Margen mínimo estimado: **8.154783GiB**, usando9.122929GiB libres observados. Es un objetivo de planificación, **no una medición de la prueba ni garantía de capacidad**. Frente al presupuesto antiguo, se reduce el núcleo1→0.5GiB y se incorpora explícitamente el navegador que faltaba presupuestar. No se eliminan pruebas: secuencia única, dos bases pequeñas, un paquete, un navegador/dos contextos, compilación secuenciada, registros estructurados y capturas de estados. Se conservan ZIP nuevo y evidencias, sin asumir otra limpieza.

No iniciar si el presupuesto real preparado supera el objetivo o el libre no permite terminar por encima de8GiB. Verificar RAM disponible (objetivo al menos3GiB), sizes reales y espacio antes de cada fase; actividad ajena o perfiles/caches pueden invalidar el margen. Descargar/instalar Firefox, crear fixtures y ejecutar el escenario **requieren la autorización posterior**. No están realizados.

## Transporte HTTP y confianza TLS: solución propuesta, pendiente de ejecución

**Transporte:** mantener SAPI CLI, las listas cerradas del escenario y los guardas3322/lease/perfil/identidad. Adaptador de laboratorio loopback HTTPS que transporte peticiones completas al kernel Laravel real en procesos CLI separados Cloud/Local; el kernel conserva autenticación, cookies, CSRF, MFA, scopes, revisiones y auditoría. No aceptar `actor_id` desde el navegador ni reutilizar la consola privada de propietario como API genérica. Nada de cambiar el condicional para aceptar `cli-server`, omitir middleware o exponer el token del supervisor. El proceso HTTP nunca recibe autoridad financiera; esa autoridad permanece en el CLI experimental acotado existente. Se debe revisar y registrar el caso exacto antes de implementarlo, sin relajar comprobaciones.

**TLS:** Firefox de Playwright en instalación/perfil exclusivos del laboratorio. La política `Certificates.Install` permite importar la CA pública en el almacén del navegador; `ImportEnterpriseRoots:false` evita depender de raíces agregadas a Windows. Playwright admite `PLAYWRIGHT_FIREFOX_POLICIES_JSON` para proporcionar esa política al proceso de pruebas. No modificar registro, perfiles del usuario ni almacén Windows. [Mozilla: Certificates](https://firefox-admin-docs.mozilla.org/reference/policies/certificates/), [Playwright: BrowserType](https://playwright.dev/docs/api/class-browsertype).

La CA debe proceder de la instalación real y verificarse por huella antes de importarla. Mantener `ignoreHTTPSErrors:false`, validar vigencia/SAN/cadena y comprobar que otra CA, hostname incorrecto o certificado inválido sean rechazados. La política solo se configurará en la futura instalación privada, no en un navegador compartido. Los factores se introducirán sin grabar payloads, cookies o credenciales en trazas; evidencia de autenticación mediante códigos de resultado y auditoría sanitizada. No se instaló Firefox, no se importó una CA y no se afirmó validación TLS física/integrada nueva.

## Bloqueos y punto de espera

Pendientes: autorización para preparación/estabilización final; implementar y revisar transporte seguro y registro exacto del caso; provisión privada de Firefox/CA con presupuesto real; confirmar margen y guardas antes de la secuencia. La limpieza no elimina estas dependencias ni cierra6-B4. C06/E01 siguen conservados y no necesitan retirarse para calcular el margen actual. No nuevos intentos automáticos,6-B5, activación productiva ni merge.

Actualizacion18dic2026: limpieza autorizada ejecutada; [resultado y politica vigente](STORAGE_CLEANUP_20261218.md). Los inventarios y cifras inferiores son el registro historico previo; no autorizan mas eliminaciones.

# Auditoria de almacenamiento - 18 diciembre 2026

**Solo lectura y propuesta. Cero archivos/bases eliminados; cero espacio liberado por limpieza.** No se iniciaron/detuvieron servidores SQL, no se modificaron3318/XAMPP/conexiones, no se instalaron dependencias, no se ejecutaron suites y no se inicio6-B1. Se generaron unicamente indices de auditoria y este informe. Se detuvo solo un indexador Python propio para limitar referencias a fuentes/evidencias y evitar recorrer documentacion de dependencias.

## Resultado medido

| Alcance                                     | GiB logicos |
| ------------------------------------------- | ----------: |
| Proyecto completo                           |      26.076 |
| .runtime (incluido arriba)                  |      25.710 |
| Cache global npm, potencialmente compartida |       6.573 |
| Espacio libre observado al cerrar auditoria |       1.508 |
| Candidatos VERDES                           |       2.523 |
| Adicional AMARILLO, condicionado            |       9.850 |
| Adicional NARANJA, condicionado             |      12.736 |

Solo verdes llevarian el espacio libre aproximadamente a **4.032GiB**. El techo nominal de toda la seleccion verde+amarilla+naranja seria **26.618GiB libres**; no es una aprobacion ni una promesa de recuperacion segura. Amarillos y naranjas pueden contener dependencias o informacion unica y su espacio real liberable puede ser mucho menor. No se puede garantizar el objetivo30GiB con esta propuesta sin ampliar revision o archivar en otro volumen autorizado. No se recomienda borrar datos protegidos para forzar ese objetivo.

Los tamanos son suma de longitudes de archivos, no medicion de bloques fisicos NTFS. Compresion, sparse, enlaces duros y asignacion pueden cambiar el espacio realmente recuperado. Totales de candidatos no suman carpetas padre e hijo; los duplicados por hash NO se agregan a estos totales. Dentro de directorios ROJOS3322 solo se enumeran por separado esquemas NARANJA revisables; la instancia completa no es candidata.

## Inventario mayor a menor

Rutas relativas a `C:/xampp/htdocs/NEXORA POS` salvo que se indique otra raiz. Una cifra de carpeta padre ya contiene sus hijos.

| Ruta                                               |   GiB | Funcion / tratamiento                                                                |
| -------------------------------------------------- | ----: | ------------------------------------------------------------------------------------ |
| `.runtime/a4`                                      | 5.531 | Prototipos, compilacion, caches y herramientas; desglose por archivo, no borrar todo |
| `.runtime/sql-eval6a2-11.4.14-3322`                | 4.407 | Laboratorio activo11.4, mapas6-A3 y recuperacion actual: conservar                   |
| `.runtime/backups`                                 | 3.640 | Puntos historicos/pre-migraciones; revision adicional                                |
| `.runtime/recovery3319`                            | 2.954 | Recuperacion historica, no equivalencia completa demostrada                          |
| `.runtime/sql-test3320-recovery-20261216-9f3fb7b0` | 2.149 | Copia diagnostica antigua, no promover                                               |
| `.runtime/sql-test3320`                            | 2.143 | Original historico apagado; no borrar por edad                                       |
| `.runtime/recovery3318-20261218`                   | 1.363 | Recuperacion reciente y SQL verificado2712ventas/2921pagos: ROJO                     |
| `.runtime/verify3319-20261213-233043-43d855`       | 0.898 | Datadir original principal3318: ROJO                                                 |
| `.runtime/sql-test3321-official-20261216`          | 0.642 | Instancia habitual de pruebas, apagada: conservar                                    |

Externos auditados: `C:/Users/USUARIO/NexoraBackups`, `Nexora-Recovery-20261209`, `Respaldo-MySQL-20261209-124717`, npm-cache, caches Electron/Cargo/Rust existentes, ms-playwright, `.cache` y temporales con nombre Nexora. No se recorrio todo el disco ni otros proyectos. Los respaldos externos contienen tambien bases de otros proyectos: ROJO, no candidatas. Los homes Cargo/Rust globales ausentes no se inventaron. Los usados porA4 estan dentro de.runtime/a4.

Dos node_modules propios medidos: frontend0,176GiB y toolingA4 0,379GiB, con finalidades diferentes. Tambien hay node_modules de npx dentro de npm-cache; ya incluidos en6,573GiB, no sumarlos otra vez. La junction `.runtime/a4/client/node_modules` reutiliza frontend: se excluyo del recuento para evitar duplicar bytes. No se asume que todo node_modules repetido sea equivalente.

Capturas/videos/ZIP de carpetas de pruebas/artifacts reconocidas suman aproximadamente0,061GiB (clasificacion por ruta/extensiones, no todo archivo multimedia del proyecto). Son evidencia: AMARILLO tras conservar fallos relevantes/ultima validacion, no candidata principal para30GiB. Informes y logs no tienen permiso de limpieza en esta auditoria.

## Propuesta con rutas exactas

Catalogo completo de candidatos: `.runtime/storage-audit-20261218/cleanup-proposal.private.csv`. Incluye ruta exacta, bytes, tipo, finalidad, ultima escritura conocida, riesgo, motivo, regeneracion, espacio nominal y `approved_for_deletion=NO`. La ultima escritura no demuestra ultima utilizacion. Se enumeran aqui los verdes; los demas se consultan en ese CSV sin publicar datos privados.

| Ruta exacta                                                                                          |   GiB | Tipo/finalidad                                    | Ultima escritura observada | Riesgo | Motivo / regeneracion                                                                                                                                       |
| ---------------------------------------------------------------------------------------------------- | ----: | ------------------------------------------------- | -------------------------- | ------ | ----------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `C:\xampp\htdocs\NEXORA POS\.runtime\a4\tauri-target`                                                | 1.189 | reproducible build/cache / A4 isolated toolchain  | 2026-12-17T12:39:13        | VERDE  | No application data; source/locks and official archives retained; Build-tauri.ps1/cargo build --locked; re-extract official archives; npm cache repopulates |
| `C:\xampp\htdocs\NEXORA POS\.runtime\a4\rustc-extracted`                                             | 0.430 | reproducible build/cache / A4 isolated toolchain  | 2026-11-25T09:51:28        | VERDE  | No application data; source/locks and official archives retained; Build-tauri.ps1/cargo build --locked; re-extract official archives; npm cache repopulates |
| `C:\xampp\htdocs\NEXORA POS\.runtime\a4\cargo-home`                                                  | 0.313 | reproducible build/cache / A4 isolated toolchain  | 2026-12-17T12:38:17        | VERDE  | No application data; source/locks and official archives retained; Build-tauri.ps1/cargo build --locked; re-extract official archives; npm cache repopulates |
| `C:\xampp\htdocs\NEXORA POS\.runtime\a4\artifacts-1797573947590\Nexora-A4-electron-experimental.exe` | 0.148 | old experimental installer / A4 packaging retries | 2026-12-18T01:08:56        | VERDE  | Latest verified installer retained; generated output only; package.mjs/NSIS with pinned toolchain                                                           |
| `C:\xampp\htdocs\NEXORA POS\.runtime\a4\artifacts-1797529964658\Nexora-A4-electron-experimental.exe` | 0.148 | old experimental installer / A4 packaging retries | 2026-12-17T12:54:19        | VERDE  | Latest verified installer retained; generated output only; package.mjs/NSIS with pinned toolchain                                                           |
| `C:\xampp\htdocs\NEXORA POS\.runtime\a4\rust-std-extracted`                                          | 0.116 | reproducible build/cache / A4 isolated toolchain  | 2026-11-25T09:51:28        | VERDE  | No application data; source/locks and official archives retained; Build-tauri.ps1/cargo build --locked; re-extract official archives; npm cache repopulates |
| `C:\xampp\htdocs\NEXORA POS\.runtime\a4\artifacts\Nexora-A4-electron-experimental.exe`               | 0.108 | old experimental installer / A4 packaging retries | 2026-12-17T12:55:25        | VERDE  | Latest verified installer retained; generated output only; package.mjs/NSIS with pinned toolchain                                                           |
| `C:\xampp\htdocs\NEXORA POS\.runtime\a4\cargo-extracted`                                             | 0.037 | reproducible build/cache / A4 isolated toolchain  | 2026-11-25T09:51:28        | VERDE  | No application data; source/locks and official archives retained; Build-tauri.ps1/cargo build --locked; re-extract official archives; npm cache repopulates |
| `C:\xampp\htdocs\NEXORA POS\.runtime\a4\npm-cache`                                                   | 0.035 | reproducible build/cache / A4 isolated toolchain  | 2026-12-18T01:05:00        | VERDE  | No application data; source/locks and official archives retained; Build-tauri.ps1/cargo build --locked; re-extract official archives; npm cache repopulates |
| `C:\xampp\htdocs\NEXORA POS\.runtime\a4\generated-icons`                                             | 0.000 | reproducible build/cache / A4 isolated toolchain  | 2026-12-17T12:29:59        | VERDE  | No application data; source/locks and official archives retained; Build-tauri.ps1/cargo build --locked; re-extract official archives; npm cache repopulates |

VERDE: resultados generados/cache del laboratorioA4; se conservan fuentes, locks, instaladores finales, prototipos y archivos oficiales necesarios para regenerar. No implica disponibilidad futura de red garantizada. Antes de limpiar comprobar otra vez que no haya compiladores/consumidores activos y que los insumos sigan presentes.

AMARILLO: caches compartidas npm/Playwright, dependencias/profiles experimentales, build Capture potencialmente servido y temporales de respaldo. Exigen revisar consumidores, necesidad offline, configuracion e identidad del fixture. No borrar toolingA4 con su servidor usandolo ni caches globales por atribuirlas exclusivamente a Nexora.

NARANJA: instancias antiguas, esquemas de pruebas, respaldos previos y recuperaciones. La edad o el nombre nexora_test no prueban ausencia de datos unicos. No se autorizan eliminaciones fisicas de carpetas de esquemas de un motor activo. Para candidatos de3322 se excluyeron todos los esquemas que contienen tablas identity_* de6-A3 y la restauracion actual.

ROJO: fuentes/pruebas automatizadas, configuraciones y credenciales necesarias, datos operativos, comprobantes/adjuntos,3318 original, ZIP/manifiesto/SQL recuperados, copia10.4 de recuperacion, restauracion11.4 reciente, mapas6-A3, motores/laboratorios necesarios, respaldos unicos y respaldos de otros proyectos. No se pierde ninguna de estas protecciones por tener archivos duplicados.

## Esquemas e instancias

Inventario individual: **705 carpetas de esquemas en18datadirs**, incluidas7parciales/vacias adicionales. Se consultaron20esquemas del servidor3322 activo usando information_schema; no se arrancaron instancias offline. En3322 no habia sesiones empresariales sobre esos esquemas en la muestra, solo la consulta auditora a information_schema. Esto no garantiza ausencia de consumidores futuros.

Archivos privados, con una fila por objeto:

- `schemas.private.csv`: ruta, instancia, bytes, fechas observadas, referencias/incremento conocido, actividad, evidencia de resultados, unicidad, regeneracion, necesidad y riesgo.
- `instances.private.csv`:18datadirs, bytes y puertos de configuraciones detectadas; copias sin configuracion activa se identifican como historicas/no configuradas.
- `directories.private.json`: tamanos jerarquicos; `files.private.json` y `external-files.private.json`: metadatos de archivos. No contienen contenido de tablas ni contrasenas.

304carpetas tienen referencias por nombre en fuentes/evidencias revisadas; eso no identifica por si solo ejecucion exacta ni contenido unico. La creacion real de un esquema no queda registrada universalmente en MariaDB: se muestran nacimiento NTFS y earliest_table_create cuando disponible, **no se inventa fecha de CREATE DATABASE**. La ultima escritura/copia tampoco es ultimo uso. En esquemas offline no se establecieron unicidad/estado logico; permanecen en revision. Un esquema con nombre repetido en dos copias NO se considera duplicado completo sin hashes/logica de todas sus tablas y estado pertinente.

| Puerto / familia                  | Estado observado                                     | Necesidad / propuesta                                                              |
| --------------------------------- | ---------------------------------------------------- | ---------------------------------------------------------------------------------- |
| 3318 original                     | Apagado; sin proceso servidor sobre su configuracion | ROJO, recuperacion/operacion pendiente                                             |
| 3319 y copias verify/recovery     | Historicas, sin servidor identificado activo         | NARANJA; revisar punto historico y privilegios antes de archivado                  |
| 3320 original/diagnostico/aislada | Apagadas                                             | NARANJA; datos de fallos y pruebas antiguos, no todos equivalentes                 |
| 3321 oficial10.4.34               | Apagada                                              | Conservar motor habitual; ninguna reparacion durante auditoria                     |
| 3322 oficial11.4.14               | Activo PID28176 en snapshot                          | ROJO instancia; mapas/restauracion actual protegidos; otros esquemas solo revision |
| 3323 copia recuperada10.4         | Apagada limpiamente por trabajo anterior             | ROJO hasta promocion y retencion aprobadas                                         |
| 3308 XAMPP                        | Activo PID32232 en snapshot                          | Fuera de limpieza; no se modifico                                                  |
| 3306                              | Sin listener en snapshot                             | No intervenir servidores compartidos                                               |

## Duplicados comprobados

Hash SHA256 de candidatos estables de al menos1MiB agrupados por tamano:130grupos dentro del alcance inicial, con **3.700GiB** de redundancia nominal maxima. Revision externa adicional encontro51grupos, algunos solapan los anteriores: no sumar ambos. No es un analisis byte a byte de todos los archivos pequenos ni una prueba de duplicidad logica de bases activas. Archivos que cambiaron durante el hash inicial se excluyeron.

Ejemplos: electron.exe coincide en tooling y dos portables; el instalador Electron de reintento coincide con otro EXE conservado; dos derived.sql de restauraciones coinciden; audit_logs.ibd de copia10.4 coincide con original. El ultimo ejemplo sigue ROJO: **no autoriza borrar archivos internos por separado**. Informes completos `duplicates.private.json` y `external-duplicates.private.json`. No sumar3,700GiB de hashes al ahorro de candidatos porque son los mismos bytes.

## Politica futura propuesta, no aplicada

- Cada ejecucion SQL nueva debe registrar instancia/datadir reales, esquema exclusivo, finalidad, commit, propietario, fecha, lease, estado y resultado. Denylist operativas y recuperaciones; ninguna limpieza por prefijo solamente.
- Pruebas exitosas: conservar resultado y evidencia sintetica; proponer vencimiento24-48h de fixtures. Fallidas:7dias/ultimas3ejecuciones por fallo. Casos de integridad, carreras o incidentes importantes:30dias o retencion manual expresa. Fechas propuestas, no autorizacion de limpieza actual.
- Antes de eliminar: dry-run con rutas resueltas dentro del laboratorio, validar identidad/lease, ninguna sesion/worker/servidor compartiendo ese recurso, insumos regenerables presentes y aprobacion. Revalidar inmediatamente antes; abortar ante ambiguedad. Motor activo: mantenimiento logico por herramienta identificada, nunca borrar sus .ibd/.frm manualmente.
- Builds: conservar ultimo artefacto verificado por framework y fuentes/locks; proponer poda de target y reintentos regenerables. Caches npm/Cargo/Electron se revisan por propietario y uso compartido, sin borrar configuraciones ni claves.
- Logs: rotacion propuesta20MiB/5archivos por servicio, preservando errores activos y evidencia de incidentes; no rotar/borrar un archivo abierto sin coordinar el servicio. Videos de fallos relevantes y capturas finales se conservan por incremento.
- Presupuestos iniciales a aprobar: builds/cache del laboratorio3GiB, fixtures SQL nuevos4GiB, evidencia sintetica1GiB; al exceder, detener nuevos trabajos y avisar. No borrar para cumplir cuota automaticamente.
- Espacio: objetivo30GiB libres; alerta por debajo15GiB y bloqueo de nuevos laboratorios bajo8GiB o si no alcanza entrada+salida+restauracion+margen. No apagar forzadamente SQL por espacio bajo. El iniciador3318 conserva su guarda existente2GiB; esta politica no la modifica ni garantiza que2GiB basten para migrar.
- Respaldos operativos: politica separada fuera de htdocs, cifrado, SHA y restauracion comprobada; diarios/semanales solo despues de definir retencion/RPO/RTO y capacidad. Ningun TTL automatico para operativas, originales danados, recuperaciones unicas o mapa6-A3. No instalar tareas globales durante esta auditoria.

## Decision pendiente

Aprobar primero la lista exacta VERDE permitiria recuperar aproximadamente2,523GiB, conservando todo el codigo y los instaladores finales. No alcanza30GiB. La etapa posterior debe revisar amarillos compartidos y cada naranja, o definir otro volumen de archivado; no reducir garantias para alcanzar una cifra. Ninguna limpieza se ejecutara sin aprobacion posterior. Promocion11.4 y6-B1 siguen pendientes.

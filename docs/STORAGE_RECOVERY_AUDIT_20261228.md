# Auditoria y propuesta de almacenamiento - 28/12/2026

Solo lectura; informes y copia del parche pendientes de publicacion conservados. Sin eliminaciones, nuevas pruebas, fixtures, SQL (ni siquiera lectura SQL), cambios Windows, commit, push ni octavo intento. Version **0.48.0-alpha.5**, 6-B4 abierto.

## Trabajo conservado

HEAD `65c13a93af84da6ca394746130a4af274929edca`, rama `wip/offline-license-b4-0481`. Al comenzar: 13 archivos modificados y 1 nuevo, sin cambios staged; diff tracked318 inserciones/58 eliminaciones. `docs/PHASE6_B2_LOCAL_NETWORK.md` contiene una linea vacia previa del usuario: conservada, ajena a las correcciones. El script nuevo no esta incluido en el diff tracked.

Correcciones pendientes: provisioning prepare/confirm usa currentDevice; issuer sin cambios frente65c13a9; emisor estable y operador MFA distintos; dos dispositivos ficticios presupuestados; rechazo independiente de dispositivo y grant; idempotencia sin reemision; rotacion ordinaria separada del compromiso de clave, conservando security_hold; runner para unico intento7 y cap1.5GiB. No nuevas correcciones funcionales en esta auditoria.

Evidencia original:19/19 checks verdaderos, passed=true, sql_executed=false. Se verificaron el JSON y la igualdad normalizada del archivo LocalNetwork.php con65c13a9; no se repitieron ni reescribieron las pruebas. SHA256 de attempt7-prerequisites.json: `5af730820791b76a196ff9998e85ba11e6ee60c4d4daf672857ccf8c7af198d4`. Son comprobaciones con dobles de frontera SQL/permisos: no acreditan los flujos HTTP integrales pendientes.

Inventario de cambios al inicio (SHA256 y tamanos en evidencia privada worktree-and-budget.json):

- `AGENTS.md` ( M).
- `backend/app/Domains/Identity/LocalProvisioning.php` ( M).
- `backend/tests/Feature/CloudCommercialExchangeTest.php` ( M).
- `backend/tests/Feature/LocalCommercialRuntimeTest.php` ( M).
- `docs/HANDOFF.md` ( M).
- `docs/PHASE6_B2_LOCAL_NETWORK.md` ( M).
- `docs/PHASE6_B4_INTEGRATED_STABILIZATION_RESULTS_20261227.md` ( M).
- `docs/PHASE6_B4_OFFLINE_LICENSES.md` ( M).
- `docs/PHASE6_ROADMAP.md` ( M).
- `docs/PROJECT_STATE.json` ( M).
- `docs/TASKS.md` ( M).
- `local-server/lab-local-browser.mjs` ( M).
- `scripts/b4-final-stabilize.mjs` ( M).
- `scripts/b4-attempt7-prerequisites.php` (??).

Parche binary frente65c13a9 y copia del script nuevo conservados en `.runtime/storage-audit-20261228/`; no restaurados ni aplicados. Los dos archivos C06/E01 retenidos en la limpieza anterior siguen presentes y sus SHA256 coinciden.

## Medicion actual y metodologia

Inventario: **461,827 archivos**, 0 errores, 1 junction omitida: `.runtime/a4/client/node_modules` apunta a dependencias compartidas y NO se siguio. Proyecto **24.941 GiB logicos**, runtime **24.572 GiB logicos**. No es una instantanea atomica.

GetCompressedFileSizeW mide streams comprimidos y devuelve longitud logica en archivos ordinarios; no se presenta como asignacion fisica. El inventario global registra ese dato solo como winapi_stream_size. Para cada candidato interno y cache externa se midio FileStandardInfo.AllocationSize; cero medidas desconocidas y cero hardlinks multiples en candidatos internos. No se suman padres e hijos para evitar duplicados. El espacio finalmente liberable solo puede medirse despues de una retirada autorizada: bloques residentes/metadatos, archivos abiertos y actividad concurrente impiden garantizarlo ahora.

| Grupo protegido o principal | GiB logicos |
| --- | ---: |
| `.runtime/sql-eval6a2-11.4.14-3322` | 5.774 |
| `.runtime/backups` | 4.048 |
| `.runtime/recovery3319` | 2.954 |
| `.runtime/sql-test3320-recovery-20261216-9f3fb7b0` | 2.149 |
| `.runtime/sql-test3320` | 2.143 |
| `.runtime/local-server` | 1.474 |
| `.runtime/a4` | 0.607 |
| `.runtime/b4-final-20261226` | 0.457 |
| `.runtime/main11-3323-20261222` | 0.827 |

Respecto26dic: runtime23.75-23.814GiB ->24.572GiB; Local1.162->1.474GiB; laboratorio3322 5.390->5.774GiB; A4 1.064->0.607GiB. Incluye desarrollo/fixtures y limpieza anterior autorizada; estas mediciones no atomicas y parcialmente aproximadas no permiten asignar toda variacion a una unica causa. Logs/trazas no son grandes candidatos frente a SQL/dependencias y se conservan por investigaciones activas. No se abrieron archivos internos SQL ni conexiones al motor.

## Consumo externo (solo metadatos)

Pagefile25.128.845.312bytes (23.402GiB; Win32_PageFileUsage23964MiB), hiberfil6.589.804.544bytes y swapfile16.777.216bytes. Diferencia de pagefile respecto22.853GiB aproximados del26dic compatible con563MiB del salto en intento7, pero falta baseline inmediato por archivo para probar causalidad exclusiva. No se modifica ni se propone retirar ninguno de estos archivos.

| Ruta externa | GiB logicos | GiB fisicos medidos | Clasificacion |
| --- | ---: | ---: | --- |
| `C:\Users\USUARIO\AppData\Local\ms-playwright` | 0.725 | 0.726 | YELLOW |
| `C:\Users\USUARIO\AppData\Local\npm-cache\_cacache` | 6.219 | 6.255 | YELLOW |
| `C:\Users\USUARIO\AppData\Local\npm-cache\_npx` | 0.359 | 0.419 | YELLOW |
| `C:\Users\USUARIO\AppData\Local\npm-cache\_logs` | 0.000 | 0.000 | YELLOW |
| `C:\Users\USUARIO\AppData\Local\Temp` | 4.712 | No medido | RED |

Temp contiene archivos de otras aplicaciones: excluido. Cach?s npm/Playwright son compartidas; versiones, consumidores y posibilidad de redescarga de cada paquete no estan totalmente acreditados. _cacache puede conservar paquetes privados, retirados o necesarios para reinstalaciones sin red. No ejecutar npm cache clean, purgas de navegador ni borrado por prefijos. No se abrieron contenidos ajenos.

## Propuesta exacta, sin autorizacion de borrado

**Verde interno: 13.80MiB. Amarillo interno: 2.491GiB. Total interno condicionado: 2.505GiB**, inferior a3GiB. Ahorro garantizado disponible ahora: **0bytes**; incluso verde requiere acreditar cierre/ausencia de dependencias antes de retirar. Inventario de procesos incompleto (rutas de algunos node/php/MariaDB no accesibles): no se asume que esten libres.

Campos completos por candidato (ruta absoluta, finalidad, dependencia, regeneracion, datos unicos, riesgo y espacio) en `STORAGE_RECOVERY_PROPOSAL_20261228.json`. La tabla usa rutas relativas al directorio exacto `C:\xampp\htdocs\NEXORA POS`; no son patrones de eliminacion.

| Ruta exacta relativa | Clase | MiB logicos | MiB fisicos asignados |
| --- | --- | ---: | ---: |
| `.runtime\local-server\05eb359f-795e-4d49-b779-33e3d3b22518\backend\vendor` | YELLOW | 48.58 | 64.90 |
| `.runtime\local-server\0acd32e8-6eaa-4459-9a05-64742bcc0b66\backend\vendor` | YELLOW | 48.58 | 64.90 |
| `.runtime\local-server\0c78b3ec-bb07-4146-9593-a4bc7a3ce456\backend\vendor` | YELLOW | 48.58 | 64.90 |
| `.runtime\local-server\0fe65ab6-e681-41de-9aed-7852179a0b12\backend\vendor` | YELLOW | 48.58 | 64.90 |
| `.runtime\local-server\1507d37e-5553-467b-93f5-2f25d587b62f\backend\vendor` | YELLOW | 48.58 | 64.90 |
| `.runtime\local-server\19a36737-85b6-4014-a185-7a34989494f2\backend\vendor` | YELLOW | 48.58 | 64.90 |
| `.runtime\local-server\1e66f6a4-e739-42c1-82f0-0af8856b035b\backend\vendor` | YELLOW | 48.58 | 64.90 |
| `.runtime\local-server\361d89aa-8800-44a9-81d3-bf04a52db4a3\backend\vendor` | YELLOW | 48.58 | 64.90 |
| `.runtime\local-server\3a274b92-8413-4362-9a39-91db4d580a28\backend\vendor` | YELLOW | 48.58 | 64.90 |
| `.runtime\local-server\45210871-f076-44af-b198-89c7661cd659\backend\vendor` | YELLOW | 48.58 | 64.90 |
| `.runtime\local-server\4b4517a0-0fbd-4259-bcb4-31bf53053ce1\backend\vendor` | YELLOW | 48.58 | 64.90 |
| `.runtime\local-server\4d14e4f1-2441-41ed-8e54-4213c4e60c4e\backend\vendor` | YELLOW | 44.94 | 61.26 |
| `.runtime\local-server\665f2d24-325f-4e34-b815-8e7b54a029e1\backend\vendor` | YELLOW | 48.58 | 64.90 |
| `.runtime\local-server\754d2152-a8c1-4479-8e0d-6f18b42a11c7\backend\vendor` | YELLOW | 48.58 | 64.90 |
| `.runtime\local-server\9b8e58b5-7ffa-41ca-8514-73cc35b49fc3\backend\vendor` | YELLOW | 48.58 | 64.90 |
| `.runtime\local-server\a93e2826-87ce-4f05-92dd-7bde5003e736\backend\vendor` | YELLOW | 48.58 | 64.90 |
| `.runtime\local-server\adfbfcee-ba54-46f3-9620-41bdaf3d360d\backend\vendor` | YELLOW | 48.58 | 64.90 |
| `.runtime\local-server\b9786eae-4082-48c5-9d2f-1377c4e4e71f\backend\vendor` | YELLOW | 48.58 | 64.90 |
| `.runtime\local-server\b9dfccb1-9b7d-4b3f-ae9d-9e43c36e4970\backend\vendor` | YELLOW | 48.58 | 64.90 |
| `.runtime\local-server\c7470ed6-0974-4548-90e7-095f169dd5d6\backend\vendor` | YELLOW | 48.58 | 64.90 |
| `.runtime\local-server\d19295bd-d030-4539-8d65-85c0f491372d\backend\vendor` | YELLOW | 48.58 | 64.90 |
| `.runtime\local-server\d20fb2b1-2d7c-44a4-9b2c-12ab8580224f\backend\vendor` | YELLOW | 48.58 | 64.90 |
| `.runtime\local-server\d9b124a9-9d94-4d3b-996f-8180f4aee69e\backend\vendor` | YELLOW | 48.58 | 64.90 |
| `.runtime\local-server\e2424119-0e1d-4be5-9816-5488187d1fe7\backend\vendor` | YELLOW | 48.58 | 64.90 |
| `.runtime\local-server\ecb9294c-777a-4bec-8ac7-4299fbb2d608\backend\vendor` | YELLOW | 48.58 | 64.90 |
| `.runtime\local-server\f5553fa0-3175-4fbb-9c52-6446f49669ca\backend\vendor` | YELLOW | 48.58 | 64.90 |
| `.runtime\local-server\fc41ece7-0232-42cb-9d9f-c1480bad56a0\backend\vendor` | YELLOW | 48.58 | 64.90 |
| `.runtime\local-server\fc98fd59-a5d5-4079-8d08-f408c4b242d4\backend\vendor` | YELLOW | 48.58 | 64.90 |
| `.runtime\a4\electron-profile\Cache` | GREEN | 5.60 | 5.60 |
| `.runtime\a4\electron-profile\GPUCache` | GREEN | 1.57 | 1.57 |
| `.runtime\a4\electron-profile\GrShaderCache` | GREEN | 4.96 | 5.02 |
| `.runtime\a4\electron-profile\DawnGraphiteCache` | GREEN | 0.53 | 0.54 |
| `.runtime\a4\electron-profile\DawnWebGPUCache` | GREEN | 0.53 | 0.54 |
| `.runtime\a4\electron-profile\ShaderCache` | GREEN | 0.53 | 0.54 |
| `.runtime\downloads\firefox-1572-b4-final.zip` | YELLOW | 126.11 | 126.11 |
| `.runtime\downloads\php-8.3.38-nts-Win32-vs16-x64.zip` | YELLOW | 32.65 | 32.65 |
| `.runtime\mariadb-official-11.4.14-a2\downloads\mariadb-11.4.14-winx64.zip` | YELLOW | 92.66 | 92.67 |
| `.runtime\mariadb-official-10.4.34\mariadb-10.4.34-winx64.zip` | YELLOW | 70.73 | 70.73 |
| `.runtime\a4\rustup-init.exe` | YELLOW | 12.28 | 12.28 |
| `.runtime\a4\electron-unpacked-p2` | YELLOW | 359.54 | 359.80 |
| `.runtime\a4\tooling\node_modules` | YELLOW | 30.69 | 31.59 |
| `.runtime\a4\nsis` | YELLOW | 6.81 | 7.66 |
| `.runtime\a4\web` | YELLOW | 1.84 | 1.97 |
| `frontend\dist` | YELLOW | 1.83 | 1.96 |

Condiciones por tipo:

- **Verde:** solo los seis subdirectorios Cache/GPUCache/GrShaderCache/DawnGraphiteCache/DawnWebGPUCache/ShaderCache de A4 listados. Son datos derivados, sin incluir cookies, sesiones, certificado, identidad o preferencias. Regenerables por el motor; revalidar procesos antes de proponer archivos individuales. Riesgo bajo tras cierre acreditado.
- **Amarillo vendor (28 rutas):** dependencias Composer potencialmente reconstruibles desde el lock de cada paquete. Antes de retirar se requieren fuentes/versiones exactas, ausencia de parches locales, hashes por archivo, inventario sin proceso activo y consentimiento para dejar incompleto el paquete cerrado. No retirar backend completo; .env/storage/database/DPAPI/CA/diarios/checkpoints quedan fuera. Riesgo medio/alto para reproducibilidad hasta completar esas comprobaciones.
- **Amarillo archivos descargados:** SHA256 individual en JSON; confirmar distribucion conservada y fuente oficial/version exacta disponible. No eliminar distribuciones instaladas ni archivos usados por el motor. Riesgo medio de recuperacion.
- **Amarillo A4/herramientas/compilados:** conservar ejecutables finales de evaluacion, resultados de benchmarks, capturas, perfiles y recetas. Comprobar hashes/versiones y que ningun servicio consume el directorio; frontend/dist puede estar en uso. No tocar la junction ni las cuatro dependencias A4 excluidas anteriormente.
- **Rojo:** todas las bases/fixtures (incluidos13 B4), originales3318, principal3323/Louis, respaldos/recuperaciones, certificados/DPAPI/claves, diarios/checkpoints, logs/trazas/capturas/evidencias unicas, binarios productivos y archivos Windows. Ahorro propuesto0. Sus tamanos logicos no son espacio recuperable.

**Meta3-5GiB:** no acreditada dentro de Nexora. La cache npm compartida _cacache mide6.255GiB fisicos y constituye una via AMARILLA externa para una segunda propuesta selectiva, solo tras identificar consumidores, origen/regeneracion de los blobs y obtener autorizacion especifica. No sumar sus6.255GiB como ahorro seguro ni escoger3-5GiB arbitrarios rompiendo el indice. Combinar esa via con dependencias internas podria superar la meta potencial, pero ninguna cantidad esta garantizada.

## Presupuesto sin reiniciar contabilidad

Muestra `2026-12-28T07:51:03Z`; cifras exactas del momento, no una atribucion causal del disco:

| Medida | Bytes |
| --- | ---: |
| Libre fisico | 8245968896 |
| Minimo fisico obligatorio | 8589934592 |
| Retenido conservador: mismas rutas + reserva24MiB + auditoria | 1453146112 |
| Tope acumulado autorizado | 1610612736 |
| Remanente segun archivos retenidos | 157466624 |
| Consumo segun guarda existente (incluye caida global) | 2184916992 |
| Remanente efectivo de guarda | -574304256 |
| Prevision octavo, NO autorizado | 176160768 |
| Libre despues del pico previsto sin recuperacion | 8069808128 |

Formula existente, sin ejecutar/alterar guarda: max(9.797.193.728-libre, 1.428.742.144+9.002.143.744-libre). Reserva de metadatos25.165.824 y los13fixtures siguen incluidos. El conteo de archivos es un limite superior por redondeo4KiB, no un consumo fisico exacto atribuible; la guarda aplica perdida global como precaucion. **Con referencias intactas, el remanente efectivo es negativo.** La cifra anterior151.77MiB era remanente del censo retenido, no permiso operativo del guard.

Pico previsto176.160.768bytes: paquete82MiB +2esquemas46 +perfiles14 +logs4 +capturas2 +contingencia20. Carga presupuestaria proyectada conservadora (max entre censo y guarda +pico): **2361077760bytes**. No se inicia. Recomendar >=9GiB libres antes de un futuro intento:8GiB obligatorios +salto observado563MiB +pico168MiB +256MiB de reserva ~8.964GiB. Objetivo9GiB requiere recuperar al menos1417707520bytes netos desde esta muestra.

Incluso si se recupera espacio externo y baja la estimacion global, no descontar ni reiniciar el consumo historico retenido. Con el tope vigente, el costo previsto supera el remanente del censo; hace falta demostrar reduccion real de pico sin perder criterios o solicitar presupuesto explicito en otra autorizacion. Recomendacion presupuestaria:168MiB de costo +256MiB de holgura, no autorizados. No se cambian limites, ventanas900s, tolerancia5s, MFA ni TLS.

## Continuacion

Estado: propuesta entregada, sin borrado ni integracion. Antes de cualquier retirada: aprobacion de rutas individuales/lista sellada, SHA, ausencia de junctions y procesos dependientes, fuentes/copias verificadas, conservar evidencia y medir espacio neto posterior. Antes de otra integracion: autorizacion expresa, todos los prerrequisitos y doble margen fisico/presupuestario. No B5, main merge ni autoridad financiera productiva. Correcciones y auditoria permanecen pendientes de commit/push.


## Archivos descargados, logs y trazas

Resumen global por extension, logico (incluye dependencias; no sumar de nuevo al total):

| Extension | Archivos | MiB logicos |
| --- | ---: | ---: |
| `.log` | 1445 | 29.94 |
| `.zip` | 16 | 489.00 |
| `.sql` | 67 | 4198.45 |
| `.png` | 1429 | 29.93 |
| `.jws` | 56 | 0.13 |
| `.err` | 29 | 0.03 |
| `.pdb` | 5 | 130.61 |

Los ZIP incluyen trazas de pruebas y respaldos: solo los cinco descargables exactos de la propuesta son candidatos, no todos los ZIP. Los logs/trace.zip/capturas de investigaciones se conservan. A4/cache y A4/tmp estaban vacios; no se inventa ahorro en caches ya retiradas. La cach? frontend compartida no se propone borrar.

Secuencia propuesta, sin ejecutar: primero acreditar los descargables exactos y seis caches A4; despues revisar vendor de paquetes cerrados archivo por archivo sin afectar identidades; para llegar a3-5GiB hace falta una propuesta externa selectiva adicional sobre npm, con consentimiento separado. No aprobar directorios runtime enteros ni usar esta propuesta como lista automatica de borrado.


## Lectura final (posterior a las tablas)

Muestra 2026-12-28T08:02:14Z: libre **7771799552bytes (7.238GiB)**; censo conservador retenido **1453301760bytes**, remanente del censo **157310976bytes**. Guarda original **2659086336bytes**, remanente efectivo **-1048473600bytes**; pico previsto con guarda **2835247104bytes**. Para9GiB se requieren **1891876864bytes netos**. Esta lectura final sustituye solo los valores actuales, no elimina las muestras anteriores ni reinicia referencias.

El pagefile permanecio en23964MiB durante la auditoria, mientras el libre volvio a bajar. Por tanto esa reduccion adicional NO queda explicada por crecimiento del pagefile observado. Los informes/patches ocupan unos pocos MiB; no explican la caida global. Sin un inventario externo temporal por archivo no se puede atribuir la diferencia con certeza. No se amplia la investigacion a configuraciones o servicios ajenos.

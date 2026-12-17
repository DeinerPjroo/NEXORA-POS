# 6-A2 · evaluación SQL aislada

17 diciembre 2026 · versión 0.42.0 · alcance autorizado completado. **3322 es experimental; 3321 continúa siendo el motor de pruebas habitual y 3318 conserva su motor.** No autoriza producción, Desktop, Mobile, Sync ni migraciones principales.

## Recuperación del entorno de trabajo

Al comenzar faltaban los listeners de 3318, 3321 y Reverb8085. Laravel registraba conexión rechazada; no se estableció la causa original de la parada ni se atribuye a corrupción. Se utilizaron los iniciadores existentes para las dos instancias y el comando existente de Reverb, sin cambiar configuración global. Frontend5174 y Laravel8001 ya estaban activos. Primer intento de iniciar3318 dentro del sandbox no persistió; inicio privado fuera del sandbox satisfactorio.

HTTP: `/up` y `/api/v1/public/website`200; `/api/v1/auth/me` y `/api/v1/cloud/me`401 anónimos. Chromium: login empresarial normal, Terminal `/pos`, Admin `/admin/analytics`, sitio público `/` y acceso independiente Cloud `/cloud`, sin errores de página. **Cloud se comprobó como pantalla de autenticación independiente, no como sesión autenticada de propietario.** Un primer helper esperaba un título diferente de Analytics; se corrigió solamente su selector y pasó el recorrido afectado.

3318:152 tablas,417FK,0 huérfanos,CHECK OK,recovery0; once hashes de tablas operativas coinciden antes/después. Lote Louis intacto:2700 pedidos,2695 ventas,2902 pagos,84 devoluciones; total252578500 COP y devoluciones84000 COP. Los accesos de verificación pueden registrar sesiones/auditoría normales; no se afirma inmutabilidad de esas tablas. Sin migraciones ni pruebas sobre3318.

## Distribución e identidad

| Elemento            | Resultado real                                                                                                                      |
| ------------------- | ----------------------------------------------------------------------------------------------------------------------------------- |
| Motor               | MariaDB Community11.4.14, Windows AMD64, ZIP oficial                                                                                |
| Fuente              | `https://archive.mariadb.org/mariadb-11.4.14/winx64-packages/mariadb-11.4.14-winx64.zip`, redirección oficial a `hasky.mariadb.org` |
| Integridad          | SHA256 oficial `9d9b410eb7b65f6616f29d933d76ee90cf7af4ba179a2d437e0f09f5bf6650df`; no se verificó firma GPG                         |
| Tamaño              | ZIP97165882 bytes; expansión315924617 bytes                                                                                         |
| Binarios            | `.runtime/mariadb-official-11.4.14-a2/distribution/mariadb-11.4.14-winx64`                                                          |
| Root                | `.runtime/sql-eval6a2-11.4.14-3322`                                                                                                 |
| Datos/configuración | `ROOT/data`, `ROOT/my.ini`; tmp/logs/PID/credenciales propios                                                                       |
| Escucha             | Solo127.0.0.1:3322, puerto libre comprobado antes de inicializar                                                                    |
| Inicialización      | Datadir nuevo con instalador oficial, contraseña aleatoria; sin copiar archivos internos de otros motores                           |
| Aislamiento         | Sin servicio de Windows, PATH global, firewall ni cambios de XAMPP3308/3306;3320/copia/respaldos preservados                        |

El binario arrancó con las dependencias actuales del equipo; no se instaló runtime global. Reserva de disco comprobada antes de descarga/restauración y al terminar: aproximadamente12.0GiB libres; no se borraron datos para obtenerla.

## Compatibilidad y pruebas dirigidas

115 migraciones normales sobre esquemas nuevos3322,152 tablas finales. Sin `fresh`, `wipe`, `TRUNCATE`, borrado de esquemas ni cambios de reglas financieras. El perfil exige CLI+APP_ENVtesting+marcador6-A2, host/puerto/datadir/versión fijos y recibo privado del esquema. Concurrencia utiliza un esquema nuevo por caso, conservándolo después; usuarios temporales revocados al terminar. El guard habitual sigue rechazando3322.

| Pruebas existentes reutilizadas                                                     | Casos / aserciones aprobados |
| ----------------------------------------------------------------------------------- | ---------------------------- |
| Ventas, pagos, abonos, impuestos, caja, custodia y devoluciones                     | 48 /577                      |
| Inventario, recetas/subrecetas, FEFO, compras, proveedores y derechos Cloud         | 19 /409                      |
| Propinas explícitas, verificación y devoluciones parciales/completas                | 1 /34                        |
| UUID de cobro concurrente y replay único                                            | 1 /13                        |
| Abonos concurrentes sin exceder saldo                                               | 1 /13                        |
| Devoluciones concurrentes sin exceder pago ni reabrir deuda                         | 1 /16                        |
| Guardas puras del evaluador, exclusión de motores protegidos y activación explícita | 2 /37                        |
| Total                                                                               | **73 /1099**                 |

Pruebas nativas adicionales: JSON válido/inválido, DECIMAL20,4 y centavos, UTF8mb4/emoji, colación, offset horario, CHECK, FK negativa, columna virtual indexada, commit, rollback y savepoint. Sin desactivar restricciones para superar pruebas. SQL_MODE efectivo en ambos:STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION; zonaSYSTEM/America/Bogota. Defaults de servidor latin1 en ambos; conexiones/esquemas de aplicación usan explícitamente utf8mb4_unicode_ci. El instalador no determina por sí solo los defaults de una distribución futura.

Autenticación positiva y rechazo1045 comprobados con cuenta nativa acotada. **Diferencia detectada:** contraseña errónea de root11.4 puede activar fallbackGSSAPI del instalador y PDO devuelve2054/auth_gssapi_client. No afecta las cuentas nativas usadas por Laravel; no se modificó el plugin administrativo para ocultarlo. El instalador comercial futuro debe definir explícitamente plugins/cuentas y probar sus errores. No habilitar acceso LAN del root ni distribuir esta configuración de laboratorio.

Pint y sintaxis PHP/PowerShell dirigidos. El recorrido amplio inicial de Pint se detuvo por duración y se reemplazó por siete archivos afectados. No se repitieron42checksA1, builds frontend ni suites generales. Ninguna prueba funcional SQL falló en esta evaluación; los fallos auxiliares se conservan: selector de Analytics, ruta aún inexistente para medir disco en helper comparativo y expectativa1045 de root con fallbackGSSAPI. Se corrigieron helpers, no validaciones del producto.

## Restauración y persistencia

Respaldo autorizado `.runtime/backups/nexora_pos-20261216-183408-35e2d0ee.sql`,437529116 bytes, SHA256 `aaf6ff79016b72508f66b84fe6fec99231578afbfc169071d98f01bbfd75c6ff` comprobado. Fuente intacta. Copia derivada elimina150 instrucciones DROP TABLE para importar en esquema nuevo; cliente oficial sandbox/binary-mode/local-infile0 con usuario limitado al esquema. El dump usa las instrucciones de sesión habituales de restauración; no se cambian controles globales. Luego se comprueban FK, huérfanos y FOREIGN_KEY_CHECKS1.

Restauración efectiva67.465s;150 conteos originales y11 hashes operativos coinciden. El respaldo contenía114 migraciones: la migración112 pendiente en esa copia se aplicó únicamente3322, quedando115 migraciones,152 tablas,417FK y0huérfanos. No es migración definitiva de3318.

Dos apagados SQL ordenados y reinicios únicamente3322, con Shutdown complete y recovery0. El ciclo final compara152 conteos y646915 filas antes/después, CHECK OK y fila DECIMAL/emoji/columna virtual persistente. Sin apagados forzados ni simulación de fallo eléctrico; durabilidad ante crash y estabilidad prolongada siguen pendientes de laboratorio específico.

## Comparación preliminar, sin conclusión de superioridad

Mismo equipo, TCP local, PDO sin prepared emulation, buffer pool128MiB, cinco calentamientos y30 lecturas por consulta. Snapshot sintético existente de3321 copiado mediante dump lógico a3322:150 tablas/200 filas, conteos y resultados idénticos; origen comprobado sin cambios y CHECK OK en ambos. No se escribieron fixtures, restauraciones ni migraciones en3321. El conjunto es pequeño y principalmente catálogo: no demuestra rendimiento con ventas voluminosas.

| Consulta             | 10.4.34 p50/p95 ms | 11.4.14 p50/p95 ms |
| -------------------- | ------------------ | ------------------ |
| Agregado ventas      | 0.6053 /0.9588     | 0.5135 /1.0708     |
| Agregado pagos       | 0.7391 /1.7156     | 0.6072 /0.8365     |
| Pedidos por estado   | 0.7458 /1.1165     | 0.5848 /0.9246     |
| Auditoría por acción | 0.6814 /0.8632     | 0.7706 /0.9421     |

Respaldo de ese conjunto:10.4=3.527s/297289 bytes;11.4=3.709s/292179 bytes. Restauración de la copia10.4 en11.4=5.839s. DATA+INDEX estimados:10.4=12009472 bytes;11.4=11649024 bytes. No comparan datadirs completos ni compresión; caches/páginas/metadatos distintos influyen. Working set puntual10.4≈333.3MiB y11.4≈214.6MiB, con distinta antigüedad/carga: **no es ahorro de memoria demostrado**. Ready del iniciador11.4:1981/2031/2003ms, incluye guardas y polling; no se reinició10.4 para inventar comparativa. Escrituras y concurrencia verificadas funcionalmente en11.4, sin benchmark equivalente de throughput en10.4; no se afirma mejora. Tiempos locales no son SLA ni presupuesto de hardware validado.

## Recomendación y distribución futura

MariaDB11.4 es candidato viable para continuar el sandbox y diseñar Nexora Local/Local+Cloud: migraciones y dominios críticos probados sin incompatibilidad de datos. La serie tiene mantenimiento comunitario previsto hasta mayo2029;10.4 está fuera de mantenimiento. [Política oficial](https://mariadb.org/about/). No promover este laboratorio a producción ni sustituir3318/3321. MySQLLTS permanece alternativa no instalada ni validada; no apareció motivo funcional para abrir un segundo motor duranteA2.

Para restaurantes pequeños/medianos resulta razonable evaluar un escritor por sucursal y clientes LAN; grandes/múltiples terminales necesitan carga representativa, hardware, recuperación, TLS, permisos de servicio, mantenimiento y RPO/RTO medidos antes de ofrecer capacidad. La escucha LAN/TLS y las aplicaciones locales no están implementadas por este incremento.

Community Server es GPLv2, distinta de suscripciones/soporte Enterprise. La distribución comercial debe conservar licencias/avisos, inventariar componentes y proporcionar el código fuente correspondiente o mecanismo de oferta aplicable, revisando la forma concreta de empaquetar Nexora. No se ha aprobado un instalador ni una conclusión legal sobre el producto propietario. Fuentes: [FAQ oficial de licencias](https://mariadb.com/docs/general-resources/community/community/faq/licensing-questions/licensing-faq), [licencia del servidor](https://github.com/MariaDB/server/blob/main/README.md), [GPLv2](https://www.gnu.org/licenses/old-licenses/gpl-2.0.html). La evaluación no incluye redistribuir binarios al cliente.

## Operación del laboratorio y siguiente autorización

Desde la raíz: `powershell -NoProfile -File scripts/evaluation-database.ps1 status|start|stop`, eligiendo una acción (no escribir las barras). Solo3322. `C:\xampp\php\php.exe scripts/evaluate-sql.php --filter=ClaseTest::test_caso` crea un esquema nuevo, migra normalmente, ejecuta lo dirigido y conserva resultados; nunca usarlo contra3318/3321. Exige instalación y credenciales privadas existentes; falla si no coinciden. Evidencias privadas en `.runtime/a2-*.log`, manifiestos en `ROOT/runs`, paquetes/proveniencia y respaldos retenidos. No subirlos a GitHub.

Reversión: detener solo3322 con su script y volver al runner habitual3321; conservar todos sus archivos/esquemas/evidencias. No hay migración principal que revertir ni servicio global que desinstalar.

**Propuesta6-A3, pendiente de autorización:** UUID públicos y mapa de origen aditivos en sandbox autorizado, conservando IDs internos/FK/dinero; backfill reanudable, unicidad por empresa/origen y replay concurrente con pruebas dirigidas. Revisar primero identificadores existentes; no renumerar operaciones, migrar3318, crear Sync ni instalar Electron/Tauri/Expo. Detener trasA2 conforme al apartado11 del usuario.

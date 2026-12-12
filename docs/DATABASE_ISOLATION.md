5-D2E2 COMPLETED funcional: excepciones comerciales append-only por recurso/modulo o limite explicito, vinculadas al periodo efectivo y su ventana (incluida gracia). Conserva plan base; retirada trazable restaura base, no se hereda al renovar. Revision compartida de cuatro diarios, UUID/HMAC/replay exacto, Tenant lock, permisos/scopes/FK/auditoria atomicos; UI conserva payload incierto e historial pagina20. SQL9/265 (aislamiento, rollback y carreras), Chromium1/45.2s con respuesta perdida/retirada/movil, build/TS y revision visual aprobados. Migracion93 SOLO3318 tras respaldo logico+SHA256:132tablas/339FK/96migraciones/0pendientes/0huerfanos; DDL actualizado. Sin excepciones reales creadas ni cambios XAMPP. No aplica controles operativos automaticos: seguir5-E y consolidacion5-BE; D2/fase5 abiertos.

Actualizacion vigente91/92:131tablas/335FK/95migraciones/0pendientes en3318, respaldos previos conservados y0huerfanos en gracias.91 solo agrega diario;92 unique tenant/id de periodos sin cambiar datos, obligatorio para SQLite. migrate solo permite89..92 revisadas. Rollback del indice se bloquea mientras exista su FK; nunca ejecutar rollback/fresh/wipe en desarrollo. XAMPP/original/runtime protegidos.

Actualizacion vigente: migracion90 aditiva aplicada SOLO3318 tras respaldo logico SHA256;130tablas/332FK/93migraciones/0pendientes y0huerfanos en transiciones. Scripts migrate admiten solo pendientes89/90 revisadas y no escriben si no hay pendientes. Estado historico de promocion89 conservado abajo. XAMPP/original/runtime intactos.

# Estado vigente: promocion verificada2026-12-11

Nexora desarrollo usa exclusivamente127.0.0.1:3318/base nexora_pos, datadir C:/xampp/htdocs/NEXORA POS/.runtime/recovery3319/clean-data y my.ini de ese directorio. El nombre recovery3319 es historico: el puerto activo es3318. PID/log/tmp exclusivos en .runtime/mysql3318. NO borrar .runtime: contiene la base activa, credenciales privadas y respaldos; todo esta excluido de Git. Original C:/Users/USUARIO/Nexora-Recovery-20261209 conservado integro y detenido. XAMPP3308PID12664 intacto;3306 no intervenido.

Promocion autorizada expresamente: respaldo logico completo previo608250bytes, restaurado en verify-data independiente,127tablas/conteos completos coincidentes/325FK sin huerfanos. Autenticacion y rechazo de clave incorrecta, apagado/reinicio en3319 y3318, identidad real/proceso y Laravel verificados. Despues de respaldo adicional se aplico SOLO89 (dos CREATE TABLE);129tablas/330FK sin huerfanos/92migraciones/0pendientes. Todos los conteos anteriores se conservan, salvo migrations+1; tablas nuevas vacias. No contratos/cobros reales creados.

Credenciales: backend/.env local usa nexora_dev limitado a nexora_pos; pruebas usan nexora_test limitado a nexora_test_* y lectura de migrations para identificar conexion. Administracion/copia usa cuenta privada propia; secretos solo en .runtime/database-credentials.private.json y .env, nunca imprimir/versionar. SQL runner purga conexion cacheada antes de cambiar usuario. Artisan comprueba configuracion solicitada Y conexion real para no aceptar un destino oculto por cache.

Herramientas: scripts/nexora-database.ps1 start|status|stop|backup|migrations|migrate. Start es idempotente; stop usa SHUTDOWN sobre identidad verificada. migrate actualmente permite exclusivamente89 previamente revisada y exige respaldo; otras migraciones requieren actualizar revision explicita. Tras89 rechaza nuevas ejecuciones sin pendiente conocida. pruebas: php scripts/test-mysql.php --filter=Nombre. Guardas puras13 aprobadas; SQL suscripciones4/74+carrera1/12 aprobados; prueba aislamiento final1/2 aprobada tras corregir cache (primer lote6 tuvo1 fallo, no afirmar lote completo aprobado). HTTP /up200, auth/me401 sin login, frontend ingresar/cloud200; no se registra venta real para probar. Build/Chromium D1 anteriores conservados, sin repetir UI no modificada.

Reversion: detener SOLO3318 mediante stop verificado, conservar datadir recuperado/respaldos/.env actual; no arrancar ni volver a escribir en original da?ado. Ante fallo, restaurar el respaldo previo en otro directorio aislado y verificar identidad/integridad antes de cambiar Nexora. Nunca DROP, borrar archivos internos ni sobreescribir originales. .runtime/recovery3319/backend-env.before-promotion.private conserva configuracion previa solo como referencia; no reactivarla automaticamente. Copia fria original15332archivos/1263895128bytes con hashes; respaldos previos y posterior89 conservados. Binarios10.4.32 siguen dependiendo de ejecutables de XAMPP solo en lectura; separacion de distribucion pendiente de evaluacion/autorizacion.

Las notas siguientes son historia y no sustituyen este estado vigente.

# Aislamiento local de bases de datos

- XAMPP3308: reservado para otros proyectos. No se modificaron data, my.ini, phpMyAdmin ni su proceso PID12664 durante esta revision.
- Nexora desarrollo: 127.0.0.1:3318, base nexora_pos; datadir C:/Users/USUARIO/Nexora-Recovery-20261209/clean-data y my.ini propio. Backend/.env conserva esa conexion y sus credenciales existentes.
- Pruebas: SQLite en memoria mediante phpunit.xml y .env.testing local ignorado. SQL reutiliza3318 con esquema nuevo nexora_test_<16hex>, nunca nexora_pos. Antes de CREATE y antes de cada proceso de pruebas verifica @@port/@@datadir/@@innodb_force_recovery/DATABASE(), ademas de host/socket/URL/conexiones alternativas. No se borran esquemas existentes.
-3319 no esta provisionado ni autorizado por las guardas: no se crea una instancia duplicada mientras3318 esta bloqueada. Produccion futura requiere configuracion/identidad y credenciales propias; estas herramientas locales no autorizan produccion.

Desde PowerShell, en la raiz:

```powershell
powershell -ExecutionPolicy Bypass -File scripts/nexora-database.ps1 status
powershell -ExecutionPolicy Bypass -File scripts/nexora-database.ps1 migrations
powershell -ExecutionPolicy Bypass -File scripts/nexora-database.ps1 backup
powershell -ExecutionPolicy Bypass -File scripts/nexora-database.ps1 start
powershell -ExecutionPolicy Bypass -File scripts/nexora-database.ps1 stop
C:\xampp\php\php.exe scripts/test-mysql.php --filter=NombreDePrueba
C:\xampp\php\php.exe scripts/test-database-identity.php
```

Inicio reutiliza datadir/config privados y fija loopback/puerto/tmp/PID/log propios en .runtime/mysql3318, rechaza puerto ocupado no verificado o proceso Nexora/ambiguo existente. Solicitar inicio no confirma disponibilidad: status debe aprobar conexion real. Apagado usa SHUTDOWN solo tras verificar servidor real; no mata procesos. El inicio/apagado real no se verifico debido al bloqueo descrito abajo. No ejecutar scripts antiguos que carezcan de estas comprobaciones.

Respaldos: mysqldump --single-transaction, sin password en argumentos; destino .runtime/backups/nexora_pos-fecha-aleatorio.sql, primero .partial y solo finaliza tras exit0/archivo no vacio, SHA256 adjunto. No subir respaldos. Su coherencia requiere tablas transaccionales y ausencia de DDL concurrente; no restauracion automatica. Restaurar/verificar datos requiere una instancia independiente identificada; no se ha probado restauracion mientras3318 no conecta.

Migraciones: comando migrations solo consulta pendientes. Artisan SQL verifica identidad antes de migrar/seed; rechaza --database alternativo y fresh/reset/refresh/rollback/wipe/seed en desarrollo. Antes de cualquier migrate normal revisar operaciones pendientes y respaldo; la guarda no sustituye revision de una migracion. No ejecutar migracion89 hasta recuperar/identificar3318. Los comandos SQL manuales fuera de estas herramientas no quedan protegidos: no usarlos para saltar controles.

Bloqueo actual:3318 no escucha. Ultimo log privado: Can't open and lock privilege tables: Incorrect file format 'db'. No se repararon ni reemplazaron privilegios. No se pudo verificar SQL real, migraciones actuales, credenciales minimas, respaldo/restauracion ni ciclo inicio/apagado. Ultimo esquema conocido91 migraciones/325FK;89 sigue pendiente. Requiere recuperacion aislada con respaldo, sin tocar3308 ni borrar archivos internos. Desarrollo Cloud continua despues de verificar aislamiento real.

Verificacion dirigida:12 casos puros y Laravel DatabaseIsolationTest1/2 aprobados (rechazo de3308 antes de consultar SQL); sintaxis PHP/PowerShell aprobada. Inicio se bloquea ademas mientras el log privado indique mysql.db da?ado; no se ejecutaron inicio/apagado reales ni se debilitaron privilegios.

Diagnostico dirigido2026-12-11: MariaDB10.4.32; unico servidor observado XAMPP3308/PID12664, sin listener3318/3319 ni proceso privado. Configuracion privada confirma datadir propio. mysql/db.MAI215bytes no reconocido por aria_chk --check --read-only --ignore-control-file; permisos del propietario permiten lectura/escritura, sin evidencia de denegacion. Log registra recuperacion InnoDB tras cierre inesperado y fallo fatal de privilegios; tambien duplicado de spaceID en esquema de pruebas. Causa probable: archivo de indice de privilegios invalido/danado; mecanismo de dano no demostrado. No asumir integridad del resto por lograr iniciar. Disco libre antes de preservacion~10.4GB, datadir privado1,263,895,128bytes/15,332archivos.

Respaldo logico encontrado del09dic: logical-exports/database-11.sql,544952bytes,111 CREATE TABLE/47 INSERT; sin tablas Cloud y sin marcador Dump completed. Puede ser exportacion parcial/antigua; no restaurar sobre actual ni asumir perdida cero. Hash SHA2567f2574b264132be523cf3b048c67c15f19d63173f306ef94977e2e3079e2a498. Validar mediante restauracion independiente antes de usar.

Estrategia pendiente de autorizacion explicita (adjunto seccion3): preservar original offline con hashes; preparar copia de trabajo/instancia independiente compatible en3319 solo tras aprobacion, exportar nexora_pos actual desde copia cuando sea posible sin privilegios de XAMPP, validar restauracion/integridad/conteos/migraciones/credenciales y ciclo de apagado/reinicio antes de cambiar backend. Nunca sobrescribir original ni usar respaldo antiguo como equivalente de datos actuales. Binarios actuales dependen de XAMPP10.4.32; evaluar distribucion independiente compatible sin sustituir binarios compartidos ni instalar sin permiso. No se ha reparado/provisionado/arrancado servidor nuevo ni aplicado89.

Evidencia adicional: db.MAI215bytes es enteramente ASCII, comienza con referencia a nexora_test_ y contiene una definicion SQL de FK courier_transfer_session_fk, no un indice binario Aria. SHA256c2f74ff0a5a908274761a126aacf41a2ca981f1544cfc3dba5309e9af33228b0. Evidencia compatible con sobrescritura por texto; origen/proceso responsable no identificado. No atribuir causa a puertos ni afirmar que cierre inesperado produjo este contenido. Original preservado sin reparar.

Recuperacion aislada autorizada y ejecutada2026-12-11: copia de preservacion .runtime/backups/private3318-preservation-20261211T180429Z con15332archivos/1263895128bytes, hashes SHA256 origen/copia coincidentes. Es preservacion offline de estado tras fallo, no respaldo SQL consistente por si sola. Original no modificado. Copia de trabajo .runtime/recovery3319/work-data arranco MariaDB10.4.32 con TCP deshabilitado/canal Windows unico y skip-grant-tables SOLO temporal para exportar nexora_pos; apagada ordenadamente despues.

Exportacion actual nexora_pos-current.sql608250bytes restaurada sin errores en clean-data independiente;127 CHECK TABLE aprobados,325FK sin huerfanos,91migraciones/1empresa/8usuarios/1CloudUser coinciden con origen. Clave root aleatoria protegida localmente; contrasena incorrecta rechazada. Apagado ordenado, reinicio TCP127.0.0.1:3319 autenticado e identidad real/datadir/recovery0 comprobados; otro apagado ordenado completo. Configuracion limpia sin skip-grant-tables. Credenciales privadas nunca publicadas; cuentas dev/test acotadas creadas solo en instancia limpia. Binarios siguen MariaDB10.4.32 de XAMPP en lectura, sin modificar distribucion; separarlos requiere evaluacion/autorizacion.

Promocion a3318 NO ejecutada: revision automatica rechazo por considerar autorizacion previa limitada a recuperacion3319. Se restauro .env previo y guardas/rutas previas; limpia y copia de trabajo detenidas,3308PID12664 intacto. Solicitud explicita de promocion pendiente. Migracion89 NO aplicada,5-D1 sigue TESTING,5-DB3318 sigue BLOCKED hasta promover/verificar/backups/migraciones. No declarar nucleo operativo recuperado mientras backend siga apuntando al datadir anterior. No borrar .runtime: contiene datos recuperados/respaldos/credenciales; no versionarlos.

SHA256 de exportacion actual: f58e7c69fd639d8ce516b0ded9f7d4157fc2a3c7ab70d42b3389f084bd8ea044

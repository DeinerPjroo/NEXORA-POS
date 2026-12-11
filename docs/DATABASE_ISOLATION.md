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

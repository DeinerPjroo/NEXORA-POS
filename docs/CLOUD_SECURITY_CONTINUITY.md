# Seguridad independiente durante validacion6-B2

22dic2026 /0.46.0-alpha.2. 6-B2 sigue IN_PROGRESS por confianza fisica;6-B3
no iniciado. Autorizacion vigente permite endurecer PUBLIC3323, implementar MFACloud
y preparar componentes independientes. No se recreo ni renovo el piloto.

## PUBLIC3323 completado

`local-server/harden-main-public.php --check|--apply` fija identidad3323/datadir/version,
mutex y dos unicos scopes conocidos. Rechaza sesiones/objetos dependientes y grants
PUBLIC inesperados; sin cambios de XAMPP, otros motores, usuarios SQL o privilegios
operativos. Se reutilizo la prueba de endurecimiento3322 ya aprobada en6-B1.

Se revocaron SOLO `test` y `test_%` dePUBLIC. Backup465bytes+SHA256 verificado:
`.runtime/main3323-public-security/public-before-20261223-023839-d4de3cd9.private.sql`.
Resultado privado adjunto confirma grants mysql.db y globales noPUBLIC iguales,
grants explicitos del servicio iguales y2712ventas/2921pagos/115migraciones iguales
en ese momento. Check posterior0 scopes. Ningun esquema fue eliminado ni ningun
servidor reiniciado. Son nombres de scopes de SQL, no permisos de empleados.

Reversion: comprobar identidad3323, mutex, SHA del archivo y ausencia de cambios
concurrentes; ejecutar exclusivamente las sentencias del backup exacto mediante
conexion administrativa propia. Comparar nuevamente grants/conteos. No conceder
ALL PRIVILEGES global ni borrar bases. No se ejecuto reversion porque todas las
poscondiciones fueron satisfactorias. No reponer privilegios de prueba por rutina.

## MFACloud implementado

Ruta UI `/cloud/seguridad`, enlace **Seguridad MFA**. Disponible para la cuenta
Cloud autenticada, incluido owner/superadministrador; ninguna cuenta empresarial
puede configurar otra identidad de plataforma. No alta de usuarios/roles nuevos.

- Reutiliza Totp/Google2FA/Bacon QR y cifrado Laravel actuales. Cuenta del
  autenticador distinguida comoCloud; secretos y recuperaciones cifrados enCloudUser,
  ocultos en serializacion; recuperaciones CSPRNG128bits/hashSHA256 de un uso.
- Inicio con password valido emite desafio5min si MFA esta activo, sin autenticar
  guardCloud antes del segundo factor. Cinco intentos por desafio y throttle6/min;
  CSRF/cookieCloud existentes. Revision/auth_version/password-stamp/actividad vigentes.
- Alta10min con contrasena, revision y prueba TOTP; renewal/disable requieren
  password+TOTP o recuperacion. Versiones y locks porCloudUser, sesiones ajenas
  revocadas; middleware rechaza sesiones sin verificacion MFA vigente.
- TOTP y recuperacion consumidos bajo lock transaccional, auditoriaCloud sin
  secretos/codigos/password. NoTenantContext, guardweb ni permisos comerciales.
- Ocho recuperaciones se muestran una sola vez; conservarlas fuera del equipo.
  Respuesta perdida no habilita reenviar cambios con revision vieja; refrescar
  estado o volver a iniciar sesion y renovar recuperaciones con prueba actual.

API: POST`/api/v1/cloud/mfa/challenge` con sesion pendiente; GET`mfa` y
POST`mfa/{begin,enable,renew,disable}` con sesionCloud actual. JSON privado no-store.
No SMS, email, recuperacion por terceros, PINCloud ni activacion automatica.

**Propietario real aun no enrolado**: consulta posterior0 cuentasCloud conMFA activo.
El agente no genero un autenticador para suplantar al propietario. Activacion manual:
iniciarCloud, SeguridadMFA, ConfigurarMFA, introducir password, escanear con aplicacion
autenticadora, confirmar codigo y conservar recuperaciones. Despues comprobar nuevo
login con password+segundo factor. Las cuentas no enroladas conservan acceso actual;
obligatoriedad productiva/politica de recuperacion administrativa siguen pendientes.
No declarar la cuenta real protegida ni el despliegue certificado hasta hacerlo.

## Migracion y proteccion

Migracion116 aditiva agrega8 camposCloudUser, sin tocar usuarios empresariales,
passwords, roles, contratos, ventas o pagos. Revisada y probada SOLO en esquemas
nuevos3322 antes de permitirla en el controlador principal. Aplicada3323 tras
backup logico `.runtime/backups/nexora_pos-20261222-215101-932565d5.sql` ySHA256
comprobado. No se afirma restauracion nueva de ese archivo concreto. Down destructivo
bloqueado; rollback de codigo conserva columnas/credenciales/historia. No retirar
middleware de MFA con cuentas enroladas: mantener login protegido hasta restaurar
una implementacion compatible, nunca aceptar password solo para eludir un bloqueo.

Post:3323 MariaDB11.4.14/recovery0,116migraciones,2712ventas2921pagos intactos;
11hashes operativos95200filas iguales. Frontend5174 yCapture5198HTTP200/backend8001
disponibles. Sin cambiosXAMPP/original3318/respaldos/mapas. Libre~20.14GiB al cierre (backup y evidencias conservados).

## Pruebas dirigidas reales

- Ciclo MFA3322:1/52, fixture7838a09b3a70d4cf aprobado/retirado por politica.
- Invalidacion/cuenta inactiva/5intentos:1/18, fixture6520fc0d01a9e2a3 aprobado.
- Dos regresiones afectadasCloudIdentity aprobadas dentro de grupo dirigido:
  identidad/cookies/CSRF/roles y audit-failure/auth_version. No suiteCloud completa.
- Carrera2procesos TOTP+recuperacion:1/9 aprobado. Esquema final conservado porque
  otro archivo de pruebas cambio durante la corrida y la retencion rechazo borrarlo;
  esto no es fallo de las aserciones ni permiso para eludir la proteccion.
- Chrome fixtureUI interceptado:desafio, alta y recuperaciones,1366x900/390x844,
  sin desborde/pageerrors; capturas`.runtime/cloud-mfa-visual`, inspeccionadas.
  No es prueba de cuentaCloud real ni prueba fisica del autenticador.
- TS/build y formato dirigidos aprobados. Fallos previos de fixtures: nombre`call`
  colisionaba conTestCase; auth_version DBdefault requeria refresh; corregidos sin
  relajar seguridad. No se cuentan intentos fallidos como aprobados.
- Instalacion npm ejecutada por error al intentar compilar: Windows bloqueo modulo
  cargado. Se verificaron/detuvieron soloVite5174 ypreviewCapture5198 propios,
  `npm ci` restauro paquetes (aviso de carpeta WASM retenida), servicios reiniciados
  ybuild final correcto. Sin cambios de paquetes/lock por ese incidente, sin procesos
  ajenos detenidos ni modificacionSQL. No causa atribuida a base de datos.

## Continuidad

Ver[preparacion6-B3](PHASE6_B3_PREPARATION.md). DTO/validadores/vectores/scopes y
adaptadores reutilizables identificados; no endpoints offline ni nueva autenticacion
local adelantada.6-B2 pendiente, no extender piloto/CA ni pedir otra preparacion.
`scripts/local-network-pilot.php --close-if-expired` conserva vigente o reutiliza
cierre ordenado si vence, sin instalar tareas Windows; ejecutar al retomar contexto.
Activacion fisica del autenticadorCloud y confianza6-B2 son validaciones distintas.

Vigilancia de vencimiento: scripts/watch-pilot-expiry.ps1, proceso de usuario con mutex por piloto y consulta cada30s; al vencer ejecuta cierre existente, sin renovar ni matar procesos. Sintaxis y CheckOnly vigentes aprobados; expiracion real futura no ejecutada aun. Sin tarea Windows/servicio global; si se apaga el computador el proceso termina y al retomar se ejecuta close-if-expired. No se afirma persistencia tras reinicio.

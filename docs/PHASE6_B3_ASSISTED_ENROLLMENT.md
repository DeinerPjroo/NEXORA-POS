25dic2026 /0.47.0-alpha.7:6-B3 COMPLETED en alcance experimental. Resultado vigente y limitaciones: [diagnostico y cierre](PHASE6_B3_CLOCK_DIAGNOSIS.md). Pilotos cerrados y3322 apagado; instrucciones inferiores son historia, no reactivar leases ni ejecutar el coordinador antiguo. No6-B4/merge/offlineLouis.

24dic2026 /0.47.0-alpha.5:6-B2 COMPLETED en alcance desarrolloLAN SamsungS25Ultra/Chrome. Source=user_report+capturas, no acceso fisico agente: CAactual instalada yHTTPSseguro sin excepciones, loginficticio, QR42B436/vinculacion, WSSenlinea, recuperacion confirmada porusuario tras fixes y revocacion visible. SQL3322 SOLOlectura confirma link8cdcecad revoked/revision3 e historial issued/requested/approved/claimed/revoked,0ventas0pagos. Pruebas previas TLS4/politica1-23/integracion1-18 conservadas; nuevas Node4/Chromeoffline-online1/TCPreset5 aprobadas sin suitesgenerales. Principal3323 SOLOlectura recovery0/116migraciones/2712ventas2921pagos intactos; libre9.54GiB. Piloto0acd conserva CA/vinculos/lease25dic01:08Colombia ywatcher, telefono permaneceREVOCADO. iPhone/DHCPfisico/redmulticastfiltrada NOvalidados, no compatibilidaduniversal/produccion. NoWindowsrestart/6-B4/merge/offlineLouis;6-B3 sigueabierto porvalidacionOS/dependenciasposteriores.

# 6-B3: enrolamiento asistido y recuperacion controlada

23dic2026 /0.47.0-alpha.3, experimental. Base aa44e83; rama
`wip/local-enrollment-b3-0472`. No merge a main, activacion en Louis,6-B4/B5/6-C
ni nueva duracion comercial offline. Solo datos sinteticos y MariaDB3322.

## Flujo implementado

En `/local-network`, el empleado vincula su dispositivo mediante6-B2 y solicita
asistencia con el correo de su cuenta EXISTENTE. No se crea otro directorio ni
usuario: el servidor selecciona User de la empresa/sucursal configuradas. Se
rechazan propietarios, empleados desactivados y sucursales ajenas. Conocer el
correo/UUID no permite completar la ceremonia ni obtiene permisos.

La solicitud contiene UUID y secreto aleatorio256bits del navegador. Solo su hash
se almacena en SQL; el secreto de seguimiento queda en sessionStorage de esa
pestana, nunca en URL/QR/auditoria. Se liga al dispositivo vigente y vence a los
cinco minutos originales. Maximo tres pendientes por dispositivo, rate limiting
independiente para solicitar/decidir/completar y seguimiento. Campos cerrados,
CSRF/origen/HTTPS, instalacion y tenant derivados del servidor. Reintentar no
extiende vigencia ni crea otra solicitud.

El propietario empresarial con delegacion local vigente y `team.credentials`
revisa nombre/dispositivo/motivo y confirma personalmente la identidad. Reutiliza
ManageEmployee para impedir autoaprobacion, propietarios protegidos y sobrealcance
de permisos/sucursales. Debe introducir SU contrasena y, si tiene MFA, un factor
personal valido de un solo uso. Sesion local, pantalla desbloqueada, MFA de sesion,
dispositivo y permisos actuales se verifican en backend, incluso al recuperar una
respuesta perdida. UUID de decision repetido devuelve el recibo, no otra aprobacion.

La aprobacion queda ligada a emisor, sello, dispositivo y UUID/revision de su
delegacion. Expiracion o revocacion de esa delegacion, dispositivo, cambio de
credenciales/permisos y desactivacion impiden completar. La operacion completa se
serializa bajo Tenant/row locks; resultado, cambios y auditoria se confirman juntos.

El empleado configura SUS credenciales en su propio formulario. El administrador
no recibe contrasenas, PIN, secretos o codigos MFA personales. Se reutilizan los
hashes y campos User existentes, PasswordByteLength y politica de12caracteres,
mayusculas/minusculas/numeros; PIN de seis digitos con Hash normal. No passwords
maestras, acceso de plataforma ni factor de administracion que suplante al empleado.

| Solicitud | Prueba del empleado | Resultado |
| --- | --- | --- |
| Enrolar | Contrasena vigente y MFA si activo | Nueva contrasena y PIN personales |
| PIN olvidado | Contrasena vigente y MFA si activo | Nuevo PIN, sin recuperar el anterior |
| Contrasena olvidada | MFA personal o recovery code valido, ademas de aprobacion | Nueva contrasena; MFA permanece activo |
| Dispositivo distinto | Nueva vinculacion6-B2, contrasena y MFA si activo | Invalida accesos anteriores; requiere nuevo grant explicito |
| Sesiones comprometidas | Contrasena y MFA si activo | Cierra sesiones y revoca grants locales del empleado |
| Autenticador perdido | Login existente con contrasena + recovery code personal | Reutiliza configuracion MFA existente y nueva autorizacion local |
| Todos los factores perdidos / sin MFA para recuperar password | Ningun bypass local | Recuperacion externa autorizada pendiente; no correo automatico offline |
| Empleado desactivado | No puede completar | Revision empresarial con controles/cupos existentes, fuera de esta ceremonia |

Completar invalida sesiones Laravel, remember_token, screen locks y reset tokens;
incrementa seguridad/version MFA y revoca los grants locales anteriores conservando
eventos. Las credenciales nuevas no conceden acceso operativo: el propietario debe
preparar y confirmar una NUEVA recepcion versionada con LocalProvisioning/CLI
alpha.2. No revive una autorizacion revocada. Respuesta perdida: mismo UUID/secreto/
datos devuelve el resultado durable sin repetir cambios. Datos distintos409.

Las sesiones de otros dispositivos con los factores anteriores dejan de funcionar.
No se desactiva ni borra MFA al recuperar la contrasena. CompanyAccess::assertWritable protege nuevas solicitudes/aprobaciones/cambios
bajo Tenant lock; consulta/replay conservan la historia. Contratos, capacidades y
permisos conservan sus validaciones; no se crea empleado ni se consume un cupo nuevo.

## Configuracion personal de MFA

Se reutilizan exactamente MultiFactor/Totp y el formulario personal existente de
Nexora, sin segundo autenticador. Tras configurar credenciales, recibir nueva
autorizacion y login, el empleado puede iniciar MFA normalmente. Iniciar setup
cambia security_revision y cierra el negocio hasta reautorizar, como antes.

Para permitir terminar ese setup, se conserva en la MISMA sesion una continuacion
limitada exclusivamente a `auth/mfa/enable`: pending_id, sello actual, grant/revision,
hash de sesion y vencimiento minimo de challenge/sesion/grant. Mismo dispositivo,
emisor vigente, reloj confiable, grant firmado no revocado y prueba de contrasena
mas TOTP nuevo siguen obligatorios. La continuacion no contiene permisos y no vale
para me/pedidos/pagos, otros endpoints, otra sesion ni nuevo setup. Se elimina al
activar MFA; luego requiere nueva reautorizacion. Los recovery codes se muestran
solo al empleado en el flujo personal existente. No hay reseteo administrativo MFA. En el experimento tambien se bloquea la
asignacion directa de password mediante el formulario antiguo ManageEmployee: el
empleado debe elegirla personalmente en esta ceremonia. Fuera del flag local no
cambia la gestion existente.

## UI y API

Portal azul#1769CB, temas claros/oscuros, formularios tactiles y dialogo centrado de
revision. Lista de solicitudes, estado, empleado, dispositivo, fecha y autorizaciones
reutiliza panel alpha.2. Contrasenas se limpian al cerrar dialogo/logout y errores de
sesion ocultan gestion. Borradores no guardan passwords/PIN/codigos MFA. Seguimiento
de empleado usa su secreto y dispositivo; nunca una lista publica de empleados.

Rutas nuevas, solo con opt-in experimental6-B3:

- POST `/api/v1/local-network/enrollment/request`, `/status`, `/complete`:
  solo ceremonia acotada con dispositivo, no acceso operativo ni login implicito.
- GET `/api/v1/local-network/enrollment`: lista empresarial autorizada.
- POST `/api/v1/local-network/enrollment/decide`: auth/MFA/tenant/localidentity/
  pantalla/credenciales actuales y comprobacion personal.

Migracion119 SOLO `database/sandbox/identity`: solicitudes/recibos y FK compuestas.
No pertenece a migraciones operativas; down destructivo bloqueado. Auditoria
`local.enrollment.requested/approved/revoked/completed`, con actor verificado cuando corresponde, empleado objetivo, dispositivo,
instalacion y UUID; solicitud no probada con actorNULL, sin secretos. Historia de operaciones sensibles usa AuditLog
existente, no un ledger paralelo de negocio.

## Criterios oficiales de6-B3

| Clasificacion | Criterio / evidencia |
| --- | --- |
| Implementado y verificado previamente | Login/PIN/hash/rate limit/MFA/bloqueo, scopes y delegaciones, reloj/cuarentena, reautorizacion, recibos y runtime alpha.1/2 |
| Implementado en alpha.3 | Enrolamiento asistido/aprobacion con factores, recuperacion, revocacion y MFA personal acotado; resultados dirigidos abajo |
| Implementado y verificado en alcance SamsungChrome | Confianza TLS y emparejamiento real6-B2 aceptados24dic2026;6-B3 no cerrado por las validaciones restantes |
| Pendiente fisico | Reinicio real de Windows y aceptacion humana de factores/dispositivo; no equivalente al reinicio de procesos |
| Pendiente comercial | Duracion definitiva y presupuestos offline; no adoptados desde limites de laboratorio |
| Dependencia posterior | Aprovisionamiento remoto definitivo: raiz/firma/rotacion, manifiesto comercial6-B4 y autoridad6-B5; Sync/revocaciones remotas6-C |
| Dependencia externa | Recuperacion cuando se pierden todos los factores; exige prueba externa/Cloud, nunca PIN maestro ni apagado de MFA |

El aprovisionamiento confirmado y la integracion runtime alpha.2 NO siguen como
trabajo pendiente. Conservar referencias historicas. No ampliar6-B3 con Sync,
licencia perpetua ni escritor financiero offline. La dependencia comercial/remota
no se implementa por adelantado para aparentar un cierre.

## Preparacion para reinicio real de Windows

No se reinicio ni se programo reinicio del computador. Procedimiento para una
sesion futura autorizada:

1. Preparar un fixture sintetico NUEVO3322 con lease vigente, presupuesto de disco,
   manifiesto, propietario y dispositivos de laboratorio. No reactivar fixtures
   cerrados/revocados de estas pruebas ni renovar el piloto6-B2 sin necesidad.
2. Guardar UUID de instalacion/CA/boot, conteos de solicitudes/recibos/grants y
   auditoria, fechas absolutas y estado de una solicitud aprobada, una completada
   y una revocada. No copiar secretos a documentos o escritorio.
3. Parar ordenadamente SOLO el runtime y comprobar cierre de sus listeners.
   Conservar evidencia. El usuario decide/autorizara el reinicio de Windows.
4. Tras reiniciar Windows, iniciar solo servicios privados autorizados con scripts
   actuales. Verificar OS LastBootUpTime diferente, misma instalacion/CA/datos y
   nuevo bootUUID; comprobar persistencia historica y cuarentena de reloj.
5. Los accesos deben fallar cerrado hasta revalidacion autorizada del tiempo.
   No ejecutar ancla automatica, alterar reloj ni prolongar fechas originales.
   Ancla de laboratorio no equivale a tiempo firmado/comercial6-B4.
6. Comprobar que ningun vencido/revocado revive, y permisos/acceso siguen acotados.
   Archivar resultados reales antes de marcar validacion fisica aprobada.

Rollback: retirar flag/codigo experimental y parar solo supervisor propio. Conservar
tablas, historia y archivos de evidencia; sin down ni cambios3323/XAMPP/original3318.

## Resultados y proteccion

Pruebas dirigidas reales, sin suite general:

- Enrolamiento/replay/configuracion privada/expiry/revoke: primer caso aprobado en
  `nexora_test_e9ab862b439c9b05`; su segundo caso fallo porque el fixture guardaba
  MFAversion no refrescada. No se declara toda esa corrida aprobada. Corregido
  fixture y repetido SOLO el segundo: factores administrador/empleado1/9 en
  `nexora_test_ffffad015d2a0ca9`.
- Sesion/dispositivo/otra instalacion y empleado sin facultades1/6 en
  `nexora_test_8bf47c48bcc1309c`. Grant del aprobador revocado1/4 en
  `nexora_test_97dde808a87201e2`. Dos tenants reales aislados1/4 en
  `nexora_test_db66160a150043ab`.
- Restriccion comercial existente1/6 en `nexora_test_36ab648ad06c4d4a`: nuevas
  solicitudes/aprobaciones/cambios rechazados en modo solo lectura; consulta y
  replay de recibo ya aprobado conservados, sin cambiar PIN.
- Confirmacion concurrente con dos workers1/7 en `nexora_test_ea72aba95ea2adec`:
  dos resultados identicos, un cambio de seguridad y un evento completed.
- MFA personal1/11 en `nexora_test_ab1c00e3b2004930`; rutas/middleware Laravel
  reales1/8 en `nexora_test_cfbeb2833ab721ca`: setup/enable autorizado, me/pedidos
  siguen403, TOTP valido requerido y reautorizacion posterior.
- Runtime final1/20,181.887s en `nexora_test_f1d88f8779ecd428`: HTTPS/CSRF,
  solicitud/aprobacion/replay, cambioPIN real, sesion previa401, nueva recepcion
  versionada y login, WSS, apagado/reinicio completo de procesos, consulta de
  recibo completed persistido y empleado revocado rechazado sinCloud. CuentaSQL
  revocada por runner, runtime apagado y evidencia protegida retenida.
  Primer intento c9f69ada1fb89c70 espero403 despues de eliminar la sesion: el401
  real era correcto. Se corrigio SOLO la asercion del cliente y se repitio este
  recorrido afectado; no se redujo seguridad.
- ChromeUI sintetica1366x900 y390x844: panel/lista/dialogo, formulario, limpieza
  de password al cancelar, sin overflow/pageerrors; capturas inspeccionadas en
  `.runtime/local-b3-enrollment-visual`. El fixture inicial tenia auth/me200 y
  whoami403 contradictorios y se corrigio a dispositivo vinculado. No valida
  certificado fisico ni persona real.
- Auditoria sin suplantacion1/4 en `nexora_test_222912d9375b13d5`: solicitado
  aun sin prueba personal conserva actorNULL, objetivo/dispositivo y marca de
  identidad no verificada. Aprobacion y finalizacion si conservan actores probados.
- Password impuesto por administrador bloqueado SOLO en modo experimental1/3 en
  `nexora_test_c04a4a12e4639ff5`; hash personal intacto, sin ceremonia alternativa.
- Ajuste puntual MfaPanel: no refresca la sesion invalidada ni desmonta los recovery
  codes antes de que el empleado los guarde. Luego muestra reautorizacion obligatoria.
  Chrome React sintetico2tamanos aprobado: QR/setup, enable, codigos conservados,
  confirmacion y aviso; capturas `.runtime/local-b3-mfa-visual`. Primer intento
  midio ancho inmediatamente tras redimensionar; se reutilizo espera responsive
  existente y se repitio SOLO este caso, sin cambiar CSS para ocultar el fallo.
- TypeScript+Vite build aprobados tras ese ajuste React, Pint/Prettier/sintaxisJS
  dirigidos. No suites historicas generales. Un intento inicial de PHP privado
  sinINI no tenia PDOdriver y no creo esquema; se uso PHP ya configurado sin tocar
  php.ini global.

SQL exclusivamente3322. Principal3323
comprobada SOLO lectura: recovery0,116migraciones,2712ventas/2921pagos y11hashes/
95200filas originales iguales. Ninguna migracion experimental en principal; Louis,
inventario/comprobantes, mapas, respaldos yXAMPP no intervenidos. Piloto6-B2 conservado
sin renovacion, cierre condicional por vencimiento existente. MFACloud implementado;
enrolamiento personal del propietario real sigue pendiente, no realizado por fixtures.

Espacio inicial18.82GiB; ultima medicion18.20GiB. Ningun motor, esquema historico,
respaldo ni directorio protegido fue eliminado para desarrollar este incremento.
Recomendacion: validar fisicamente6-B2 y el procedimientoOS cuando el usuario pueda;
consolidar entonces los criterios obligatoriosB3. Preparar decision comercial y
aprovisionamiento remoto como dependencias del siguiente bloque, sin iniciar6-B4.

Frontend5174 y backend8001 responden HTTP200 tras los cambios.

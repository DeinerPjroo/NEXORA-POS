24dic2026 /0.47.0-alpha.5:6-B2 COMPLETED en alcance desarrolloLAN SamsungS25Ultra/Chrome. Source=user_report+capturas, no acceso fisico agente: CAactual instalada yHTTPSseguro sin excepciones, loginficticio, QR42B436/vinculacion, WSSenlinea, recuperacion confirmada porusuario tras fixes y revocacion visible. SQL3322 SOLOlectura confirma link8cdcecad revoked/revision3 e historial issued/requested/approved/claimed/revoked,0ventas0pagos. Pruebas previas TLS4/politica1-23/integracion1-18 conservadas; nuevas Node4/Chromeoffline-online1/TCPreset5 aprobadas sin suitesgenerales. Principal3323 SOLOlectura recovery0/116migraciones/2712ventas2921pagos intactos; libre9.54GiB. Piloto0acd conserva CA/vinculos/lease25dic01:08Colombia ywatcher, telefono permaneceREVOCADO. iPhone/DHCPfisico/redmulticastfiltrada NOvalidados, no compatibilidaduniversal/produccion. NoWindowsrestart/6-B4/merge/offlineLouis;6-B3 sigueabierto porvalidacionOS/dependenciasposteriores.

24dic2026 /0.47.0-alpha.4 follow-up: usuario reporta recarga lenta; piloto0acd habia caido por TLSSocketECONNRESET sin listener durante upgrade. No era confianzaCA. Gateway conserva errorhandlers secureConnection/tlsClientError/clientError que cierran SOLOsocketfallido. Leasecrash archivada tras comprobarPID13560/backend34212/worker21716 inexistentes y4puertoslibres; mismo piloto3322 reiniciadoPID33868/backend10284/worker12132, CA/lease/vinculos conservados. CincoRSTTCP reales enTLS/upgrade propios pasan con HTTPS200 tras cadauno y mismo supervisorready; evidencia .runtime/b2-server-reset-verification-20261224.json. Fisico reconexion siguePENDING; pedir al usuario abrirpagina normalmente antes de repetirWiFi. Sin cambios3323/XAMPP/firewall/raicesWindows.

24dic2026 /0.47.0-alpha.4:6-B2 fisico IN_PROGRESS. SamsungS25Ultra/Chrome confirma CAactual/conexionsegura/loginficticio/QR42B436/vinculado/WSSenlinea (source=user_report+capturas). CorteWiFi inicial NOrecupero; no declarar aprobado. Portal corrige CONNECTINGsinlimite, callbacks/timers obsoletos, reinicioonline/visibility y heartbeat25s; timeout15s, backoffmax30s, revocacion4003/politica1008/logout detienenreintentos. Node4/4 yChromeoffline-online1/1 mismosdocumento/0pageerrors aprobados; HTTPS200 confirma fuente nueva en piloto0acd32e8 sin reinicio/CA/SQLmain cambios. Pendiente usuario recargarUNAvez paraactualizarJS yrepetirWiFi sin recarga; luego revocacion. NoB2/B3cerrados niB4. Sin nuevaSQLsuite/migracion/Reactbuild por cambio soloportal.

24dic2026: validacion fisica6-B2 IN_PROGRESS. Piloto anterior a93e2826 vencido/cerrado, cuentaSQLrevocada/base y evidencia retenidas; drenaje bloqueo worker inactivo, confirmado0jobs/failedjobs/transacciones/ventas/pagos y finalizado SOLOPID23520 por padre/ruta/cola exactos; supervisor luego stop.complete. Marcador cerrado archivado SHA verificado. Piloto NUEVO0acd32e8-6eaa-4459-9a05-64742bcc0b66 SOLO3322/Wi-Fi192.168.1.4:5445, vence25dic2026 01:08:18Colombia. HTTPSCA/hostname/login/panel200 yWSSsincredenciales403 comprobados; no equivalen a prueba fisica. CA publica Nexora-CA-6B2-20261224-0acd32e8.cer copiada SOLO a OneDrive/Escritorio, SHA256 ECA0A99307C031A7381153F01E172023EBC89004F0A8AB1339C86EA4144548F4. Acceso ficticio en pilot-login.private.json del nuevo paquete, no credenciales en escritorio. Watcher existente15220 reutilizado. Sin cambios3323/XAMPP/firewall/trustWindows/respaldos ni reinicioOS. Esperar confirmacion del usuario etapa1 transferenciaCA antes de instalar/verificarHTTPS/emparejarQR/reconectar/revocar. No cerrarB2 ni iniciarB4. Evidencia privada .runtime/b2-physical-20261224-verification.json; primer cliente TLS usoDER en opcionPEM y fallo cerrado, corregido formato de la MISMA CA sin omitirTLS.

# 6-B2: red local, TLS y dispositivos

22 diciembre 2026. Rama `wip/local-network-b2-0460`, version `0.46.0-alpha.1`.
Implementacion automatizada y piloto aislado disponibles. **IN_PROGRESS: falta
aceptacion fisica de confianza TLS y emparejamiento desde un telefono real.**
No iniciar6-B3. Main estable conserva0.45.0 hasta consolidacion autorizada.

## Arquitectura y alcance

Se amplian instalador/supervisor6-B1, sin segundo backend financiero. Un gateway
Node HTTPS sirve Laravel/React, portal de vinculacion y WSS de estado. PHP, control
y SQL quedan en loopback. HTTP funcional devuelve426; no downgrade ni excepciones
TLS. MariaDB3322/3323 siguen enlazados a127.0.0.1. Ninguna regla de firewall,
servicio global, raiz Windows, UPnP o reenvio de puertos fue instalado.

`network.mjs --interfaces` enumera IPv4 privadas. El perfil exige nombres explicitos
de interfaces; WiFi/Ethernet usan el mismo mecanismo. Se rechazan direcciones
publicas, comodines y fallback a otras interfaces. Monitor5s detecta cambios de IP,
renueva SAN y reconstruye listeners/anuncios; si desaparece la interfaz suspende
la red. Cambio DHCP probado mediante inventario simulado, no mediante modificar
fisicamente la configuracion del router. Backend recompone URL/Origin/Sanctum solo
desde Host validado por gateway y su secreto interno.

DNS-SD `_nexora._tcp.local` anuncia UUID de instalacion, version y TLS requerido,
sin secretos, empresas ni operaciones. Registros A solo de interfaces elegidas;
TTL120 y goodbye0. Descubrimiento no es confianza. Consulta limitada5s y alternativa
manual HTTPS/puerto o QR; multicast puede estar bloqueado por la red. Se comprobo
autodescubrimiento real en la WiFi del computador, no descubrimiento entre telefonos.

## TLS y confianza

CA individual P-256/SHA256,365dias; certificado servidor14dias con SAN para IPs
permitidas y nombre UUID.local. Renovacion automatica bajo3dias o cambio de IP,
misma CA. Claves privadas cifradas DPAPI CurrentUser, ACL propietario+SYSTEM,
sin PEM privado persistente; paquetes y claves no van aGit. Estado/versiones
retenidos, puntero de generacion atomico. CA/hoja revocadas o vencidas fallan cerrado.
CRL firmada publica en `/_nexora/crl.pem`; rechazada por cliente Node con CRL explicita.
**No se afirma que navegadores consulten esa CRL automaticamente**: el servidor
tambien cierra listeners al detectar revocacion, y los dispositivos se revocan en
backend. CA comprometida requiere nueva instalacion/confianza fuera de banda;
no se reemplaza silenciosamente la raiz.

Con supervisor parado y lease vigente:

```powershell
node local-server/manage-network.mjs interfaces <UUID> "Wi-Fi"
node local-server/manage-network.mjs revoke <UUID>
node local-server/manage-network.mjs renew <UUID>
node local-server/manage-network.mjs revoke-ca <UUID>
```

El certificado publico se transfiere por un canal controlado (por ejemplo USB), se
compara su SHA256 con la huella mostrada localmente y solo entonces se configura
confianza en el dispositivo. No descargarlo ignorando advertencias TLS. Huella en
QR/JSON es comprobacion de coherencia, **no sustituye la validacion TLS**.
Sin Internet funciona una vez distribuida la confianza. Electron/Android/iOS
definitivos y distribucion administrada de confianza quedan fuera de este incremento.

## Emparejamiento y permisos

QR real Bacon reutilizado, secreto temporal derivado mediante HMAC de APP_KEY
CSPRNG y UUID/contexto; solo hash guardado. Invitacion2min, reclamacion5min,
credencial de dispositivo24h en cookie Secure/HttpOnly/SameSiteStrict. Un unico
requestUUID conserva la solicitud incierta sin consumir otra identidad; completar
es una sola entrega, perdida de cookie exige nuevo vinculo. UUID/IP/MAC no autentican.
Administrador vigente con `branches.manage`, MFA/sesion/scopes normales aprueba,
rechaza o revoca con revision/UUID/Tenant lock, Audit y eventos de historial.
Cambios de actividad, permisos, password/MFA o sucursal del emisor invalidan uso.
Throttling20/30 y limite20 invitaciones pendientes. Sin permisos nuevos permanentes.

Las dos tablas experimentales solo migran con CLI/testing/identidad3322 y bandera
6-B2, fuera de las115 migraciones operativas. No migracion sobre3323. Vincular no
concede login, roles, cuota POS/Capture, derechos comerciales ni acceso a otro
tenant/sucursal. Autenticacion Laravel/MFA y reglas comerciales siguen vigentes.
Se reutiliza IdempotentOperation; Capture/PosTerminalBindings no son equivalentes
a vinculos de transporte y no se consumen sus cupos financieros/comerciales.

WSS exige dispositivo+sesion autorizados, Origin/Host exactos y revalidacion3s;
solo estado/heartbeat, ningun comando financiero. Revocacion cierra4003; reinicio
reconecta sin repetir escrituras. No es sincronizacion de negocio ni reemplaza KDS.
Portal azul#1769CB en `/local-network`, `/local-network/manage` y `/local-network/pair`.

## Piloto fisico preparado

Solo empresa ficticia nueva en3322, sin ventas/pagos ni copia de Louis. NIC **Wi-Fi**
elegida; IP actual **192.168.1.4**, HTTPS **5445**; HTTP5207/PHP8027/control5297
solo loopback. No es el acceso operativo5174. Instalacion:
`a93e2826-87ce-4f05-92dd-7bde5003e736`.

```powershell
cd "C:\xampp\htdocs\NEXORA POS"
C:\xampp\php\php.exe scripts/local-network-pilot.php --status
```

El resultado contiene URL, huella, vencimiento y ruta local del archivo de acceso;
no imprime contrasenas. Leer `pilot-login.private.json` solo en la terminal local.
CA publica: `.runtime/local-server/a93e2826-87ce-4f05-92dd-7bde5003e736/tls/ca.cer`.
Huella de CA:
`90:AC:A0:D6:1C:46:9A:C0:08:8D:D1:F3:C3:5F:BF:DF:29:E5:85:91:6B:D4:4B:A7:5E:06:FB:E8:7B:F6:90:AD`.

1. Transferir **solo ca.cer**, comprobar huella y configurar confianza explicitamente
   en el dispositivo de prueba. No transferir claves `.dpapi`, env ni SQL.
2. Android: buscar la instalacion de certificados CA en ajustes de seguridad;
   [guia oficial Google](https://support.google.com/pixelphone/answer/2844832).
   Los nombres exactos de Samsung pueden variar; no se ha verificado fisicamente.
   iOS requiere confianza SSL adicional tras instalar un perfil,
   [segun Apple](https://support.apple.com/en-us/102390). No instalado por el agente.
3. Desde dispositivo en la misma WiFi abrir
   `https://192.168.1.4:5445/local-network`, sin advertencias TLS. Si no conecta,
   registrar el resultado; no abrir firewall global ni omitir validacion.
4. Abrir portal administrador en un navegador que confie en esta CA, iniciar
   sesion con cuenta **del piloto** y generar QR. Escanear en telefono, solicitar,
   comparar codigo, aprobar y luego iniciar sesion con permisos propios.
5. Verificar WSS en linea, perder/recuperar WiFi, revocar y comprobar rechazo.
   Registrar dispositivo/SO/navegador/resultados reales. Pruebas previas de Capture
   del Samsung no validan este nuevo TLS.

Lease de piloto24h; vencido/revocado deja de autorizar. No se reactiva ampliando
fechas. Cierre ordenado y revocacion de su unica cuenta SQL, reteniendo datos/logs:

```powershell
C:\xampp\php\php.exe scripts/local-network-pilot.php --close
```

`--prepare "Wi-Fi"` crea solo un piloto nuevo si no existe marcador; no sobrescribe
evidencia ni permite duplicarlo. Primer inicio excedio espera30s pero alcanzo
ready sin otro proceso; se amplio espera60s, no se atribuye a corrupcion SQL.
Comprobacion real desde computador por IP WiFi: CA validada, login normal,
historial disponible, dispositivo aun requerido. No equivale a prueba desde telefono.

## Grants PUBLIC de3323: solo lectura

`local-server/review-main-grants.php` verifico2 scopes predeterminados `test` y
`test_%`, heredados por6 cuentas SQL autenticadas. No son6 empleados Nexora.
`test` no contiene tablas/rutinas y no habia sesiones activas en esos scopes;
no se deduce ausencia eterna de dependencias. Origen: defaults de instalacion
MariaDB; no introducidos por Nexora. App conserva DML explicito en `nexora_pos`,
pero hereda privilegios mas amplios en esquemas de prueba. Riesgo: DDL/consumo de
disco no necesario; no amplia por si mismo derechos sobre `nexora_pos`.
Evidencia privada JSON+SHA en `.runtime/local-b2-main-grants-review.private.json`.

**No se modifico ningun grant de3323. Requisito previo a produccion:** con
autorizacion especifica, respaldar SHOW GRANTS FOR PUBLIC y grants noPUBLIC con
SHA; comprobar identidades/uso/dependencias; revocar exclusivamente esos2 scopes;
comparar grants noPUBLIC, DML/auth/core y conteos financieros; sin DROP DATABASE,
restarts, cambios de XAMPP ni nuevos grants generales. Reversion solo mediante
sentencias exactas del respaldo, no inventando ALL PRIVILEGES global. Prueba
acotada de endurecimiento3322 de6-B1 se reutiliza, no se repite por rutina.
Fuentes: [MariaDB PUBLIC](https://mariadb.com/docs/server/security/user-account-management/roles/system-users-roles-and-privileges),
[REVOKE](https://mariadb.com/docs/server/reference/sql-statements/account-management-sql-statements/revoke).

## Evidencia y limites

- Node contratos/red6casos; TLS real4casos: confianza correcta/incorrecta,
  hostname, certificado vencido, CRL/revocacion, renovacion y DPAPI aprobados.
- SQL3322 politica1/23: expiracion, replay, otra instalacion/empresa/sucursal,
  emisor invalidado, scopes e historial. B1 regresion1/17 aprobada.
- Integracion3322 final1/18 en197.156s aprobada: HTTPS+CSRF+QR+cookie+auth separada+
  WSS/revocacion/worker/drenaje/reinicio; fixture nexora_test_576323d189a1b093 retirado por politica tras conservar evidencia.
- Portal Chrome interceptado con datos sinteticos:1366x900 y390x844, sin
  desborde ni pageerrors, QR de otra instalacion bloqueado. Capturas privadas
  `.runtime/local-b2-visual/{desktop,mobile}.png`, inspeccionadas. No browser TLS.
- Fallos previos conservados: middleware consultaba config antes de boot,
  modelo nuevo sin default refrescado, formatos PEM/CRL, serial CRL duplicado,
  fixture esperaba403 en vez de404 y origen visual sin contexto seguro. Corregidos;
  esos intentos no se cuentan como aprobados. Sin suites historicas generales.
- Faltan confianza real Android/iOS, enlace entre equipos, cambio DHCP fisico y
  prueba de red que filtre multicast. No se promete hardware/productividad.

Reversion: cerrar solo supervisor/piloto propios, conservar eventos/claves/SQL;
retirar codigo de sandbox sin ejecutar down destructivo. No alterar3323/original3318,
contratos ni datos de Louis. No Sync/offline, Desktop/Mobile ni6-B3.

Proteccion final:3323 recovery0,5174HTTP200/8001 disponible;2712ventas2921pagos conservados,11hashes operativos95200filas iguales.152tablas recuperadas646943filas y36tablas identidad iguales;412originales/SQL/ZIP/2archivosXAMPP SHA intactos. Espacio final~21.01GiB (inicio23.7GiB); paquetes/piloto/fallos retenidos, sin borrar instancias/respaldos.

Piloto: apagado ordenado y reinicio aprobados, misma identidad/CA y ready en3322. Formato Pint/Prettier y sintaxis dirigidos aprobados. No se repitieron TS/build: solo cambio de version en frontend, sin cambios de componentes React.


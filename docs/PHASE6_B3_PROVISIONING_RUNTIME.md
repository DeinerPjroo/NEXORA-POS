25dic2026 /0.47.0-alpha.7:6-B3 COMPLETED en alcance experimental. Resultado vigente y limitaciones: [diagnostico y cierre](PHASE6_B3_CLOCK_DIAGNOSIS.md). Pilotos cerrados y3322 apagado; instrucciones inferiores son historia, no reactivar leases ni ejecutar el coordinador antiguo. No6-B4/merge/offlineLouis.

23dic2026 /0.47.0-alpha.3:6-B3 IN_PROGRESS. Enrolamiento asistido5min/dispositivo/UUID/hash, propietario/team.credentials+password/MFA, identidad explicita y recibo durable. Recuperacion personal conservaMFA, revoca grants/sesiones y exige reprovisionar. Continuacion personalMFA soloenable, sin acceso negocio. SOLO3322: factores1/9, guardas1/6, revocacion aprobador1/4, carrera1/7, MFAsetup1/11+HTTP1/8 y2tenants1/4, bloqueo comercial1/6; runtimeTLS/reinicio1/20 en181.887s yChromeUI2tamanos aprobados; auditoria1/4, bloqueoPasswordAdmin1/3 yReactMFA2tamanos/TS/build aprobados. Principal3323 recovery0/116migraciones/2712ventas2921pagos/11hashes95200filas intactos; libre18.20GiB. Corregidos remaining obsoletos alpha.2; historial conservado. NoWindowsrestart/offlineLouis/6-B4/B5/Sync/merge. Pendiente6-B2 fisico, pruebaOS autorizada y dependencias comerciales/remotas posteriores. [Detalle](PHASE6_B3_ASSISTED_ENROLLMENT.md).

# 6-B3: recepcion confirmada e integracion experimental

23dic2026 /0.47.0-alpha.2. Rama `wip/local-runtime-b3-0471` desdec11bb57;
main y ramaB3anterior conservados. **6-B3 IN_PROGRESS,6-B2 aceptacion fisica pendiente.**
No activacion enLouis/3323,6-B4/B5/Sync/licencia permanente ni instalador comercial.

## Aprovisionamiento local confirmado

`LocalProvisioning` reutiliza User/roles/scopes, vinculos6-B2, sellos y HMAC de
LocalIdentity. Es una recepcion LOCAL controlada por la consola privada del
propietario del runtime; no es distribucion definitiva desdeCloud ni manifiesto
comercial firmado. ClaveAPP local generada por instalacion, sin copiar APP_KEY,
passwords o secretosMFA deCloud. Vincular telefono sigue sin conceder permisos.

Preparar almacena propuesta durable sin habilitar acceso. UUID de operacion,
instalacion/tenant/sucursal/empleado/dispositivo, revision esperada, permisos y
sellos actuales; hash/signatura local, fechas absolutas originales y ventana
experimental explicita60..3600s. Reintento exacto retorna mismo resultado sin
extender vigencia; datos distintos con mismoUUID409. No acepta campos arbitrarios.

Confirmar comprueba pertenencia, integridad/HMAC, vigencia, estado del empleado/
dispositivo, sello del emisor/empleado y revision actual bajo Tenant/row locks.
Grant, evento y recibo confirmado se comprometen juntos. Respuesta perdida se
recupera reintentando mismoUUID/hash; no duplica ni reactiva una revocacion posterior.
Recibo confirmado es historia, no una promesa de vigencia actual.

Reautorizar requiere nueva operacion y revision vigente. CambiaUUID de grant y
sube revision, invalidando sesiones anteriores; snapshot antiguo no reemplaza
revision nueva. Se mantienen eventos anteriores y revocacion conocida. Misma
interseccion de rol/delegacion y controles comerciales, sin elevar facultades.

Migracion118 fuera del conjunto operativo: recibos y eventos de reloj. Solo
CLI/testing/opt-in6-B3/identidad3322. Eventos de reloj referencian instalacion y se
confirman en conexion separada sin depender del lockTenant de una operacion que
pueda abortar; probado rollback externo con cuarentena durable. Down bloqueado.

## Runtime, reinicio y falta deCloud

Perfil explicito identityExperiment, solo fixture registrado LocalIdentityRuntimeTest
vigente en3322 y cuentaDML propia; no nuevas instanciasMariaDB. Instalador conserva
PHP oficial privado, Laravel/React, ACL y manifiesto de archivos6-B1; TLS/WSS6-B2.
Se validan tambien instalacion/tenant/sucursal/flags del environment contra perfil.
Grants, verificacionSQL, MFA/PIN/CSRF/TLS y limites existentes no se deshabilitan.

`boot.mjs` obtiene LastBootUpTime deWindows por consultaCIM de lectura. PersisteUUID
aleatorio por instalacion/propietario/arranqueSO, con escritura atomica/historia.
Reinicio de procesos en mismo arranque conservaUUID y continuidad monotona; no
requiereCloud ni renueva autorizaciones. Escritura del boot ocurre solo despues de
excluir duplicados; un intento concurrente no altera el registro del runtime vivo.

Nuevo arranqueSO/cambio de reloj/ancla invalida entra en cuarentena y requiere
revalidacion local explicita. No se reinicioWindows fisicamente ni se altero reloj
global: cambioSO probado con vector simulado; reinicio completo Node/PHP/worker
si se realizo. Esto no es deteccion definitiva de clones/fencing6-B5.

CaidaCloud simulada dentro del paquete con Http::preventStrayRequests; se comprobo
que una peticion Laravel a dominio reservado.invalid es bloqueada antes de salir,
tanto antes como despues del reinicio. No se desconecto el computador ni modifico
firewall. No afirmar bloqueo de otros clientes de red ajenos aLaravel.

APICloud404 en este runtime; no usuario plataforma local. La sesion activa se
conservo y se valido tambien logout/login posterior al reinicio. Empleado revocado
siguio rechazado. HTTPS/WSS con CA explicita verificada por clienteNode, sin ignore
TLS ni raices globales. React empaquetado servido porHTTPS; portal administrativo
se verifico visualmente con fixtureChrome separado, no como aceptacion fisicaTLS.

## Consola e interfaz

`node local-server/identity-control.mjs <accion> <instalacion-experimental-vigente>`
recibeJSON por stdin; no poner passwords, secretos o tokens en argv. Acciones
status/anchor/prepare/confirm/revoke e invite/approve reutilizan servicios existentes.
Control exige acceso a los archivos privados del propietarioOS, perfil/lease vivo y boot asociado al PID del supervisor.
La consola no autentica a un empleado, no omite suMFA ni crea sesiones operativas.
No ejecutar contra perfiles cerrados/revocados ni configurar en3323.

Ejemplo conceptual de datos prepare: actor_id propio de prueba y data con
operation_uuid,user_id,device_uuid,expected_revision,permissions,seconds. Conservar
el DTO y, para confirm, operation_uuid/payload_hash recibidos. No intercambiar
verificadores de password/MFA mediante estos documentos. Los recibos no llevan
credenciales permanentes del dispositivo.

Portal `/local-network/manage`: consulta real de empleados/roles, pendientes,
confirmados, confirmacion ultima, revision anterior, vencidos, revocados y necesidad
de reautorizacion, con errores visibles. Solo propietario empresarial vigente con
branches.manage efectivo; un owner con delegacion reducida no obtiene acceso por
el nombre de su rol. Sin botones de sincronizacion/acciones simuladas. Azul#1769CB.
La mutacion inicial sigue en consola privada; UI mutadora definitiva/enrolamiento
remoto y confianza fisica siguen pendientes.

## Verificacion dirigida y evidencias

- Recepcion/reintento/alteracion/reauthorizacion/revision/revocacion1/18 aprobado en
  nexora_test_9822b620ec1fe5db.
- Interrupcion atomica y cuarentena fuera de rollback aprobadas como caso separado
  en corrida de932e8053bef259; otro caso de esa corrida fallo404 y se repitio1/18.
  No declarar la corrida mixta completa aprobada.
- Caducidad/cambio de credenciales/sobrealcance/owner reducido1/7 aprobado en
  451fbff88d34f830. Confirmacion concurrente2procesos1/7 aprobado en dbd5dc139863d3a1:
  un recibo, un grant y un evento, resultados identicos.
- Runtime real final1/20,167.420s en c38dca783921309a: Node/PHP/SQL/React servido,
  TLS/CSRF/WSS, confirmacion/replay/permisos, arranque/parada/reinicio sinCloud,
  sesiones y login posterior, revocacion persistente, duplicado y configTenant
  alterada rechazados. Termino apagado; cuentaSQL revocada por runner y fixture
  protegido conservado. No ventas/pagos/CloudUsers de prueba.
- Node6casos boot/perfil/lease/SQL; ChromeUI sintetica2tamanos sin desborde ni
  pageerrors, consulta de propuestas real en el runtime y representada en fixture.
  Logs privados `.runtime/local-b3-*`; capturas `.runtime/local-b3-runtime-visual`.
- Fallos previos conservados: estado consultado en funcion equivocada, querybuilder
  sin404 explicito, ruta relativa de guarda invalida dentro del paquete; corregidos
  con constanteSQL existente. Reinicio encontro ventana lease/listener: PowerShell
  abortaba por conexion rechazada durante startupCIM. Polling ahora tolera solo ese
  paso fallido dentro de su plazo, sin omitir identidad/auth ni duplicar procesos.
  Segundo intento no completo reinicio; solo resultado final cuenta como aprobado.

Principal3323 MariaDB11.4.14/recovery0,116migraciones,2712ventas2921pagos;11hashes
operativos95200filas intactos. SQL3322/3323 solo127.0.0.1;5174/8001 disponibles.
Original3318/XAMPP/mapas/respaldos/comprobantes no intervenidos. Libre18.82GiB
(inicio19.47); fixtures/paquetes fallidos retenidos, no motores ni respaldos borrados.
Piloto6-B2 no renovado/recreado; close-if-expired y watcher anteriores conservados.

Siguiente: enrolamiento asistido/interfaz de aprobacion con prueba del administrador,
recuperacion/rotacion controladas y aceptacion fisica6-B2. Aprovisionamiento remoto
definitivo/politica comercial/fencing dependen de incrementos posteriores; no se
adelantan ni se declara cerrado6-B3. MFACloud implementado, enrolamiento personal
del propietario aun pendiente. Rollback por flag/codigo conserva tablas/eventos,
cerrando solo supervisor propio; sin down ni cambios en principal.

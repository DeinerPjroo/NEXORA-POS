25dic2026 /0.47.0-alpha.7:6-B3 COMPLETED en alcance experimental. Resultado vigente y limitaciones: [diagnostico y cierre](PHASE6_B3_CLOCK_DIAGNOSIS.md). Pilotos cerrados y3322 apagado; instrucciones inferiores son historia, no reactivar leases ni ejecutar el coordinador antiguo. No6-B4/merge/offlineLouis.

23dic2026 /0.47.0-alpha.3:6-B3 IN_PROGRESS. Enrolamiento asistido5min/dispositivo/UUID/hash, propietario/team.credentials+password/MFA, identidad explicita y recibo durable. Recuperacion personal conservaMFA, revoca grants/sesiones y exige reprovisionar. Continuacion personalMFA soloenable, sin acceso negocio. SOLO3322: factores1/9, guardas1/6, revocacion aprobador1/4, carrera1/7, MFAsetup1/11+HTTP1/8 y2tenants1/4, bloqueo comercial1/6; runtimeTLS/reinicio1/20 en181.887s yChromeUI2tamanos aprobados; auditoria1/4, bloqueoPasswordAdmin1/3 yReactMFA2tamanos/TS/build aprobados. Principal3323 recovery0/116migraciones/2712ventas2921pagos/11hashes95200filas intactos; libre18.20GiB. Corregidos remaining obsoletos alpha.2; historial conservado. NoWindowsrestart/offlineLouis/6-B4/B5/Sync/merge. Pendiente6-B2 fisico, pruebaOS autorizada y dependencias comerciales/remotas posteriores. [Detalle](PHASE6_B3_ASSISTED_ENROLLMENT.md).

23dic2026 /0.47.0-alpha.2:6-B3 IN_PROGRESS, recepcion local confirmada e integracionruntime experimental aprobadas SOLO3322. Propuesta/reciboUUID/hash/HMAC/revision/confirmacion atomica/reautorizacion/replay sin extender. Reinicio real Node/PHP/worker conserva identidad/CA/sesion y login sinCloud; revocacion persistente, duplicado/configalterada rechazados. Runtime1/20 en167.420s, recibos1/18, rollbackreloj/interrupcion, guardas1/7, carrera1/7, Node6 yChromeUI2tamanos aprobados. Migracion118 SOLOsandbox, main3323 recovery0/116migraciones/2712ventas2921pagos/11hashes intactos. Libre18.82GiB.6-B2 fisico pendiente;MFACloud implementado/enrolamiento propietario pendiente. No6-B4/B5/Sync ni offlineLouis. [Detalle](PHASE6_B3_PROVISIONING_RUNTIME.md).

# 6-B3: identidad local experimental

23dic2026 /0.47.0-alpha.1. Base d2ac884; rama `wip/local-identity-b3-0470`.
Autorizacion permite componentes independientes aunque6-B2 no tenga aceptacion
fisica. **6-B3 IN_PROGRESS; no activacion operativa/offline en Louis ni cierre6-B2.**

## Implementado y probado

Mismo Laravel/User/Role/Permission/BranchAccess, password hash, sesiones, PIN de
desbloqueo y MFA existentes. Ningun segundo directorio de usuarios ni autenticacion
Cloud local. El fixture enrola usuarios sinteticos localmente con hashes normales;
no copia passwords/APP_KEY/secretos deCloud ni datos deLouis. No hay importador
remoto de credenciales ni enrolamiento comercial desplegado.

`LocalIdentity` liga instalacionUUID6-B2 + tenant/sucursal + User existente + vinculo
de dispositivo reclamado. UUID nuevo de delegacion no es credencial. Mapas6-A3
conservados, sin nuevo backfill; futuros intercambios entre instalaciones requieren
sus UUID globales, no solo PK locales. No se cambio ningunaPK/FK operativa.

Delegacion comprobable mediante HMAC con clave privada de aplicacion LOCAL, snapshot
de permisos y sello de credenciales/revisiones del empleado/emisor. No es firma de
Cloud ni manifiesto6-B4. Provision y revocacion solo servicioCLI experimental con
propietario vigente/sucursal autorizada; sin endpoints HTTP para conceder privilegios.
Ventana de prueba explicita60..3600s y sesion15min, limitada por delegacion. Son
valores de laboratorio, no condiciones comerciales ni default offline productivo.

La sesion debe tener usuario autenticado, MFA vigente y dispositivo6-B2 valido;
ninguno reemplaza a los otros. Se guarda hash HMAC del ID de sesion, nunca el token.
Permisos efectivos son interseccion de rol actual y delegacion; se aplica en
User::hasPermission y enDTO auth/me. Gate/policies/comercial siguen actuando.
Se probaron roles predefinidos y personalizado, incluyendo mesero/cocina/caja/
reparto/inventario/administracion. CloudUser no obtiene identidad empresarial.

Cambio de password/PIN/seguridad/MFA/permisos invalida el sello. Revocacion local,
desactivacion, otra sucursal/tenant, devicecookie alterada o dispositivo revocado
fallan cerrado. Evento conocido de revocacion impide reactivar una fila antigua
restaurando solo sus campos. Issue repetido no renueva:409; revoke repetido no
duplica evento. Recuperacion/reemision explicitas aun pendientes de flujo final.

Reloj: ancla experimental de propietarioCLI, UUID de boot, hora persistida y
contador monotono hrtime. Retroceso, desviacion>5s o cambio de boot ponen cuarentena.
Conexion SQL separada conserva cuarentena aunque se revierta una operacion externa.
No se modifica el relojWindows. Tras reinicio no se amplian plazos ni se presume
tiempo confiable: requiere revalidacion. No sustituye anclaUTC firmada6-B4 ni ofrece
proteccion absoluta ante administradorSO/snapshot completo/claves comprometidas.

Cuatro tablas en `database/sandbox/identity/000117...`, tras sandboxnetwork114;
soloCLI/testing/opt-in6-B3/identidad real3322. Indices/FK/locks, eventos con actor,
tenant/instalacion/delegacion y sin secretos. Down destructivo bloqueado.
Middleware/no-op fuera de `NEXORA_LOCAL_IDENTITY=6-B3`; tambien exige bandera
experimental, bootUUID y motor/datadir/esquema3322 exactos. No configurado en3323.

## Que funciona sin Internet en el laboratorio

Login/logout Laravel con verificadores locales reales, rate limit5 por identidad/IP
y20/IP, MFA de empleado, PIN de desbloqueo existente, permisos y sesiones/delegacion.
Pruebas con MariaDB real3322 y rutasLaravel reales; Http::preventStrayRequests
rechaza toda salida HTTP del framework y se comprueba0llamadas. No desconexion del
computador, firewall, red global ni serviciosCloud externos. No afirmamos cobertura
de clientes de red ajenos aLaravel ni operacion financiera offline productiva.

Auth/me devuelve estado local, vigencia, Cloud `not_checked` y `synchronized=false`.
Aviso compacto Terminal y detallado Admin reutilizan componentes/temas existentes,
azul#1769CB. No confunde navegador conectado con comprobacion deCloud. Mensajes
distinguen sesion vencida, autorizacion vencida/revocada y reloj sin confianza.

## Evidencia dirigida

- Login nativo final1/23, `nexora_test_7b243670609ab700`: credenciales, logout,
  permisos limitados, devicealterado, rate limit y MFA sin bypass/CloudHTTP.
- Politica local1/74 aprobada en8088f4293ac5c29a; caso ampliado tambien aprobado
  en corrida mixta a51a7c96b54a3b89. El fallo de login de esa corrida se corrigio
  despues y fue repetido SOLO en el caso final1/23, no se declara la corrida mixta
  completa aprobada.
- Concurrencia real2procesos1/9 en939b90a0cb2756d7: una delegacion y una sesion,
  sin eventos duplicados. Regresiones MFA/PIN2/40 en2491c4adf3482184.
- Guardas adicionales1/7 en4ee42c9221696572: produccion, replicas, sockets, puerto3323 y flag desactivado rechazados; sin conexion a la principal.
- ChromeUI sintetica1366x900/390x844,0pageerrors/sin desborde, capturas inspeccionadas
  `.runtime/local-b3-visual`. No prueba fisica/TLS ni autenticacion de persona real.
- TS/build/formato dirigidos. Sin suite historica general. Fixtures identidad
  retenidos/protegidos, no limpieza destructiva. Fallos conservados: indice SQL
  demasiado largo; fixture reusaba sesion entre usuarios; closure no capturaba
  sucursal; cambioMFA del emisor invalido correctamente su device. Se separo empleado
  del emisor en el fixture, sin relajar validaciones.

## Integridad y continuidad

3323 recovery0, sin nuevas migraciones/escrituras de negocio;11hashes operativos
95200filas iguales,2712ventas/2921pagos conservados. Main estable y ramaB2 preservados.
5174HTTP200/backend8001 disponibles. Libre19.48GiB al consolidar; no instancias
nuevas ni eliminacion de respaldos/original3318/XAMPP/mapas/archivos protegidos.

Piloto6-B2 comprobado mediante close-if-expired; sin renovacion ni recreacion.
Watcher y procedimiento anteriores conservados. Confianza fisicaSamsung pendiente.
MFACloud ya implementado (no es pendiente de codigo), enrolamiento personal aun
pendiente; nunca se anuncia al propietario real como enrolado por estas pruebas.

Siguiente incremento: aprovisionamiento local confirmado y reautorizacion versionada,
integracion completa del runtime/boot tras reinicio y pruebas TLS+cliente reales.
Se pueden desarrollar experimentalmente bajo esta autorizacion; no habilitar en
Louis. Aceptacion fisica6-B2 sigue necesaria para cierre integral; politica temporal
definitiva/importacion segura/distribucion siguen pendientes. No6-B4/B5/Sync,
licencia permanente, app movil ni instalador comercial. Revocacion remota desconocida
durante desconexion no es instantanea; no existe aun sincronizacion que la reciba.

Reversion: desactivar flag experimental/retirar codigo experimental conservando
tablas y eventos; no down ni cambios3323. No reutilizar perfiles/leases de pruebas
cerrados ni resetear reloj para prolongar delegaciones.

# Nexora Local Server · 6-B1

Base funcional de distribucion y supervision local, validada exclusivamente en desarrollo aislado. Reutiliza el nucleo Laravel y React, el motor oficial privado MariaDB11.4.14 y el aprovisionador/retencion existentes. No es una segunda implementacion de pedidos, pagos o inventario.

**No activar sobre Louis Pizza ni sobre3323.** En esta etapa solo se admiten leases vigentes de `LocalServerRuntimeTest` en3322; se rechazan bases operativas, copias historicas, mapas6-A3, otros fixtures y cuentas revocadas. La identidad UUID y la sede declarada describen este paquete; no constituyen una autorizacion offline, activacion comercial ni fencing. Autenticacion, permisos y aislamiento empresarial siguen en el nucleo existente. Su evolucion operativa queda en los incrementos posteriores del roadmap.

## Componentes

- `prepare.ps1`: PHP8.3.38 NTS oficial, SHA256 publicado por PHP y binario fijado, directorio privado con ACL del usuario ejecutor y SYSTEM. Sin tocar XAMPP, registro, servicios, firewall ni PATH global.
- `install.mjs`: paquete privado versionado del backend y dependencias existentes, frontend ya compilado, almacenamiento y configuracion separados. No copia `.env`, datos ni archivos privados de la operacion. Credenciales por archivo privado, nunca argumentos.
- `supervisor.mjs`: HTTP y worker Laravel separados del cliente, lease exclusivo, identidad SQL real, puertos libres, tres reinicios como maximo por minuto y estado degradado ante fallos. El cierre del navegador/cliente no controla estos procesos.
- `start.ps1`: inicio oculto bajo la cuenta Windows propietaria de la instalacion, comprobacion de almacenamiento y readiness/identidad. No cuenta SYSTEM ni privilegios nuevos. No crea un servicio de Windows ni autorun global.
- `control.mjs`: consulta/parada local con token privado. La parada deja de aceptar solicitudes, drena peticiones y pide `queue:restart` con cache exclusiva, esperando terminar el trabajo. Si no drena, mantiene evidencia/lease y no mata un trabajo activo a la fuerza.
- SQL es una dependencia **externamente gestionada** por los controladores privados ya existentes. El supervisor comprueba identidad/disponibilidad; no reinicia ni apaga el laboratorio compartido, ni crea otra instancia permanente. Su ciclo de arranque/parada/persistencia ya fue validado en6-A2. La principal3323 conserva su controlador y no se incorpora al piloto.

## Reproduccion dirigida

Desde la raiz, con el laboratorio3322 disponible segun su controlador existente:

```powershell
.\local-server\prepare.ps1
npm.cmd --prefix frontend run build
node --test local-server/contract.test.mjs
C:\xampp\php\php.exe local-server/harden-test-public.php --check
C:\xampp\php\php.exe scripts/evaluate-sql.php --filter=LocalServerRuntimeTest
```

El ultimo comando administra un esquema nuevo, migra normalmente el nucleo y registra la evidencia/retencion. Instala un paquete bajo `.runtime/local-server/<UUID>`, sirve5205, PHP8025 y control5295 solo en127.0.0.1. Prueba cuentas ficticias, no credenciales de Louis Pizza. Conserva resultados y paquetes; revoca la cuenta SQL al terminar y elimina solo el fixture exitoso elegible. Un paquete de prueba cerrado no puede reactivarse; necesita un nuevo lease registrado, no restaurar cuentas revocadas.

El laboratorio3322 ya se endurecio contra los grants PUBLIC predeterminados `test`/`test_%`, que impedían comprobar mínimo privilegio efectivo. `harden-test-public.php --apply` solo admite esa instancia y esos dos grants, exige que no estén en uso, respalda/verifica las instrucciones de reversión y comprueba que los grants de otras cuentas no cambien. No elimina bases ni tablas. Ante cualquier otro grant PUBLIC se detiene. No usarlo para3323 ni otros motores.

Durante un lease vigente:

```powershell
.\local-server\start.ps1 -Installation '<UUID>'
node local-server/control.mjs status '.runtime/local-server/<UUID>'
node local-server/control.mjs stop '.runtime/local-server/<UUID>'
```

Los archivos `profile.private.json` y `environment.private.json` no son una API configurable desde el navegador. Campos cerrados y comprobaciones redundantes impiden sustituir el motor por3323/XAMPP o ejecutar binarios arbitrarios. En el paquete se fijan manifest de archivos, hash de PHP, cuenta Windows, UUID, tenant/sucursal, puertos y credenciales del fixture; los logs y secretos no se sirven en HTTP. El control no permite comandos ni rutas arbitrarias.

## Limites

El servidor PHP integrado es para este piloto local de desarrollo, no una certificacion de concurrencia/carga ni un servidor LAN de produccion. Redistribucion instalable, actualizaciones/firma, servicio automatico del sistema y cuenta dedicada de produccion requieren su endurecimiento y autorizacion de despliegue. No se implementaron TLS/pairing, nuevas identidades de login offline, licencias offline, transferencia de autoridad, Sync, Print ni Mobile. No existe fallback aSQLite, ni un modo que desactive validaciones comerciales. Correo externo y broadcast estan deshabilitados en el fixture; los transportes operativos existentes no cambian.

6-B2, pendiente de autorizacion, aborda LAN/TLS/descubrimiento/emparejamiento. Este incremento no abre puertos de red, no instala certificados y no promete funcionamiento offline.

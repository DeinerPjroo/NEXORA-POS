23dic2026 /0.47.0-alpha.1:6-B3 experimental autorizado, IN_PROGRESS. Delegacion local HMAC/tenant/sucursal/User/device, interseccion de permisos, sesion15min/ventana exclusivamente experimental, sellos/versiones/revocacion y reloj monotono/cuarentena persistida. Reutiliza login/PIN/MFA/roles, sin copiar Cloud ni otrobackend. SOLO3322: login1/23, politica1/74+caso ampliado, carrera1/9, regresiones2/40; ChromeUI2tamanos/TS/build/formato. Main3323 recovery0/11hashes95200filas intactos,2712ventas2921pagos conservados; ninguna migracionB3 ni offlineLouis.6-B2 fisico pendiente, piloto sin recrear/renovar;MFACloud implementado/enrolamiento propietario pendiente. Siguiente aprovisionamiento confirmado/reautorizacion e integracion runtime experimental. No6-B4/B5/Sync ni cierreB3. [Detalle](PHASE6_B3_LOCAL_IDENTITY.md).

VIGENTE: autorizacion23dic permite componentes independientes deB3 sin esperar aceptacionfisicaB2; sustituye pausas historicas anteriores SOLO en ese alcance experimental.

# Preparacion tecnica de6-B3 (sin inicio formal)

22dic2026. Autorizacion de continuidad independiente mientras6-B2 espera prueba
fisica. Este documento no activa login offline, delegacion ni autoridad financiera.
6-B3 conserva dependencias6-A1 y6-B2; no se declara iniciado ni completado.

## Reutilizacion y fronteras

- Usuario empresarial, rol/permisos y acceso a sucursal: Identity/BranchAccess
  existentes. No crear otro directorio de usuarios ni copiar CloudUser al restaurante.
- PIN: ScreenSecurity y su hash/rate limiting/bloqueo existentes. PIN no reemplaza
  MFA, credencial de dispositivo, derechos comerciales ni una sesion autorizada.
- TOTP: Totp/MultiFactor actuales; CloudMultiFactor comparte solo la primitiva,
  no sus guards, sesiones, recovery codes ni privilegios de plataforma.
- Transporte: UUID/CA/vinculo de6-B2; dispositivo aprobado no es usuario ni rol.
  QR temporal no debe convertirse en permiso offline o licencia.
- Identidad de recursos: mapas6-A3; no cambiar PK/FK empresariales.
- Sesiones: separar instalacion/tenant/sucursal/dispositivo/usuario y versiones
  de credenciales/permisos. Toda mutacion conserva validacion backend existente.

## Componentes independientes identificados

| Componente | Se puede preparar sin telefono | Criterio futuro |
| --- | --- | --- |
| DTO cerrado de contexto local | Especificacion y vectores sinteticos | Sin secretos ni flags de autorizacion aportados por navegador |
| Validador puro de scopes/versiones | Casos positivos/negativos, sin endpoint | Rechazar tenant/sucursal/instalacion/usuario/dispositivo ajenos |
| Politica de revocacion y caducidad | Contrato de estados y pruebas con reloj simulado | No prolongar privilegios por desconexion o retroceso de reloj |
| Adaptador de identidad empresarial | Inventario de servicios/campos existentes | Reutilizar login/PIN/MFA/bloqueo; nunca usar guardCloud |
| Vectores de replay/cambio de permisos | Datos sinteticos de contrato | No convertir cache antiguo en autorizacion vigente |
| UI de estado/error/bloqueo | Bocetos y fixture visual independiente | Sin botones de login offline que aparenten funcionar |

No se implementaron estos endpoints ni otro motor de autenticacion como parte de
esta preparacion. Desarrollo de runtime tras cierre de dependencias e inicio
formal autorizado. No es necesario esperar al telefono para mejorar seguridad
Cloud o mantener herramientas de pruebas independientes.

## Dependencias que siguen cerrando el paso al runtime

1. Evidencia fisica6-B2: confianza CA, HTTPS, QR/aprobacion/revocacion, reconexion
   y limites reales de la red. Pruebas antiguas Capture no la sustituyen.
2. Contexto de autoridad empresarial explicito y politica de vigencia aprobada
   segun6-A1: no elegir arbitrariamente una duracion offline universal.
3. Contratos comerciales/capacidad y firma de6-B4: no adelantar implementacion
   del manifiesto, cambiar contrato ni simular derechos con permisos de UI.
4. Ningun cobro offline, Sync, fencing real, Mobile o Desktop distribuido adelantado.

## Seguridad independiente revisada

PUBLIC3323 endurecido exclusivamente en2 scopes predeterminados y con reversion
respaldada. MFACloud implementado para cuentas de plataforma, activacion individual
mediante autenticador y recovery codes. Una cuenta sin configurar no se anuncia
protegida por MFA; obligatoriedad productiva/activacion del propietario real siguen
requiriendo configurar su propio autenticador. No generar secretos para suplantarlo.
Hardware, firma/distribucion y despliegue productivo conservan sus pendientes
anteriores; esta revision no equivale a auditoria general o certificacion.

## Continuidad del piloto

6-B2 sigue pendiente. No recrear piloto ni cambiar su CA/lease para mantenerlo vivo.
Al recuperar contexto ejecutar `php scripts/local-network-pilot.php --close-if-expired`:
si aun es valido solo informa; si vencio reutiliza cierre ordenado/revocacion de su
cuenta propia3322 y conserva datos/evidencias. No instala tareas globales Windows.
No eliminar el certificado del telefono automaticamente ni extender confianza.

Durante esta sesion se inicio un vigilante de usuario watch-pilot-expiry.ps1, sin servicio/tarea global, para ejecutar el cierre al vencimiento. No sobrevive a apagado: conservar el preflight close-if-expired al retomar.

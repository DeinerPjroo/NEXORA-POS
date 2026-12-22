# 6-B1 · servidor local de desarrollo

22 diciembre 2026 · 0.45.0 · COMPLETED en alcance de desarrollo aislado. Alcance autorizado: consolidar6-A4 y construir la base de distribucion/supervision Laravel/SQL/worker. No6-B2 ni activacion operativa offline.

## Consolidacion aprobada

`main` estaba alineada con origin/main y era antecesora de `wip/desktop-a4-evaluation-0440@099511d`. Merge sin conflictos, dos padres, sin force push: **2ef54c9** publicado en main. Se integraron recuperacion3323, presupuestos/retencion, pruebas y documentacion/evidencias6-A4. Los fuentes/prototipos de `experiments/desktop-a4` se excluyeron del arbol operativo de main, permanecen fisicamente ignorados y en su rama original, que no se elimino. El enlace al toolchain experimental apunta a esa rama. No se incorporaron datadirs, binarios privados, dumps ni credenciales.

## Resultado funcional

Implementacion en [local-server](../local-server/README.md): instalador privado reproducible, supervisor independiente del cliente y controlador autenticado. Copia el mismo backend/dependencias y frontend compilado a una instalacion versionada con UUID, cuenta Windows ejecutora/SID, ACL privada, secretos y logs separados. No crea otra implementacion de pedidos/pagos/caja/inventario ni tres motores para modalidades comerciales.

PHP **8.3.38 NTS x64 VS16**, obtenido del [sitio oficial PHP](https://www.php.net/downloads.php?os=windows&version=8.3), ZIP SHA256 `609140c75d5a7af995ab350be3f5a0013940b9c36bfb5d7396ce11c94a50ca03`. [Toolchain fijado](../local-server/toolchain-lock.json). Archivo descargado y contrastado antes de extraer; ejecutable contrastado al instalar, sin usar el PHP de XAMPP en los procesos del runtime. No se cambio PATH, registro, firewall, servicios globales, certificados ni cuentas Windows.

Se reutiliza el MariaDB oficial privado **11.4.14/3322**, sin motor ni datadir permanente adicional. SQL es una dependencia gestionada por su controlador existente, no un hijo que pueda terminarse al cerrar Desktop. El supervisor verifica puerto/datadir/version/recovery y tenant/sucursal declarados, pero no apaga ni reinicia un laboratorio que conserva otros esquemas. El ciclo SQL validado6-A2 se reutiliza sin repetir sus suites historicas.

Cuenta SQL de servicio: solo SELECT/INSERT/UPDATE/DELETE en el fixture exacto, administracion separada; la conexion exige comprobar los grants. El usuario de migracion se reduce a DML una vez terminadas las migraciones del aprovisionador. No se ejecutan migraciones desde el instalador/supervisor, ni113 sobre3323. Se conserva el controlador operativo de3323.

## Limites intencionales de activacion

Solo se habilitan instalaciones **de desarrollo aislado** ligadas a un lease vigente/token del caso registrado `LocalServerRuntimeTest`; se rechazan3323,3318,XAMPP, copias historicas, mapas6-A3, otros fixtures, SQLite, privilegios administrativos y leases cerrados. No se publica una bandera para activar una copia de Louis Pizza como otro escritor.

El UUID del paquete y tenant/sucursal declarados son identidad de despliegue de laboratorio; no sustituyen los mapas6-A3, permisos del usuario, aprobacion comercial ni transferencia de autoridad. La autorizacion operativa/offline por instalacion corresponde a6-B3/B4/B5. No se adelantaron esos protocolos ni se creo un bypass. El nucleo conserva su login/CSRF/permisos/scopes; no hay cuentas compartidas ni suplantacion Cloud.

Runtime solo loopback: frontend5205, PHP8025, control5295. Cuenta Windows actual propietaria y SYSTEM acceden al paquete; no se eleva el servicio aSYSTEM ni se crea un usuario global. El iniciador oculto mantiene procesos independientes del navegador; readiness exige SQL y PHP/worker disponibles. Fallos del worker se recuperan acotadamente (maximo3 reinicios/minuto), agotamiento conserva evidencia y requiere intervencion. El control exige token privado, no permite ejecutar comandos/rutas arbitrarios. Archivos privados fuera del sitio, Host validado y sin conexiones salientes de correo/broadcast en el fixture.

La parada rechaza nuevos ingresos HTTP, drena peticiones y pide a Laravel terminar el trabajo actual con cache exclusiva por instalacion. Un timeout de drenaje no mata un trabajo financiero ni borra su lease. SQL queda conservado y disponible. No se instalo un servicio automatico del sistema; el supervisor por usuario cumple el ciclo de desarrollo. Servidor HTTP de produccion, servicio dedicado/endurecimiento, firma/actualizaciones y despliegue comercial requieren sus etapas y autorizaciones; PHP integrado no se presenta como servidor LAN de produccion certificado.

## Pruebas y evidencia

- Frontend TypeScript y compilacion de distribucion aprobados, reutilizando dependencias existentes. No cambios visuales ni nuevas capturas por rutina.
- Cuatro casos Node dirigidos: identidad/puertos/paths, lease vigente, configuracion de motor/credenciales/overrides y rechazo de activacion operativa. Sintaxis/AST/formatos dirigidos.
- Integracion nativa SQL SOLO3322: cuenta ficticia de restaurante, login real,401 sin autenticar,419 sinCSRF, login200, tenant correcto, Host ajeno rechazado, secretos no servidos, cliente cerrado sin detener servidor, worker real y cache-recibo, recuperacion tras caida del worker, cero ventas, supervisor duplicado rechazado, drenaje/parada, reinicio por iniciador oculto y datos persistentes, intento de apuntar a3323 rechazado antes de conectar.
- No prueba SQL de mutacion en3323. Retencion: caso exitoso registrado se cierra, revoca su cuenta y elimina solo su esquema elegible. Fallos conservados con logs para diagnostico; no barridos de esquemas historicos.

Primer intento detecto rutas Windows de cache no reconocidas como absolutas por Laravel; se corrigieron a rutas relativas internas del paquete, sin modificar el framework. Segundo intento detecto que fetch no enviaba el Host artificial de la asercion; cliente dirigido corregido a `http.request`, sin relajar el filtro del servidor. Solo resultados finales satisfactorios se consideran aprobados. La validacion adicional de minimo privilegio se ejecuta separadamente porque cambia las condiciones SQL, no como repeticion rutinaria.

Esa validacion detecto un requisito real del motor: los grants predeterminados `PUBLIC` sobre `test` y `test_%` se heredan por todas las cuentas ([documentacion MariaDB](https://mariadb.com/docs/server/security/user-account-management/roles/system-users-roles-and-privileges)). La guarda se mantuvo estricta. SOLO en3322, con identidad comprobada, sin sesiones en esos esquemas y respaldo SQL/SHA256 de los grants, se revocaron esos dos alcances; hash de todos los grants `mysql.db` noPUBLIC identico antes/despues. No bases/tablas eliminadas ni cambios en datos de negocio. `local-server/harden-test-public.php` permite comprobar y reproducir exclusivamente este cambio acotado; no acepta otro puerto/alcance. El fallo previo queda documentado, no se cuenta como aprobacion.

Lectura de3323 confirma que su instalacion tambien conserva esos dos alcances PUBLIC de prueba. **No se modificaron**: no amplian `nexora_pos`, pero el endurecimiento de sus permisos efectivos queda pendiente antes de un despliegue soportado. No se anuncian todos los grants del servicio principal como limitados exclusivamente aDML sin esta salvedad. Es una condicion heredada, no un grant introducido por6-B1.

Evidencia privada: `.runtime/local-b1-native*.private.log`, `.runtime/local-server/<UUID>`, manifiestos/resultados del aprovisionador3322. Passwords, tokens, SQL y paquetes no van aGitHub.

Resultado final: **1 caso / 17 aserciones /132,426s** en `nexora_test_dac57d17e6729ac2`, cuenta DML y CREATE TEMPORARY rechazado. Paquete `361d89aa-8800-44a9-81d3-bf04a52db4a3` con dos ciclos completos, recuperacion real del worker y cero ventas. Termino apagado; retencion revoco la cuenta y elimino el esquema tras conservar resultado/manifiesto. No puede reactivarse este paquete de prueba cerrado. Resultado anterior1/16 se conserva como evidencia previa al endurecimiento; el intento de DML previo a retirar PUBLIC fallo y no se cuenta como aprobado. Cinco ejecuciones dirigidas en total: tres diagnosticos fallidos conservados y dos fixtures exitosos retirados por politica, sin eliminar historicos ni instancias SQL.

Protecciones verificadas: original3318 412SHA, SQL/ZIP, dos archivos protegidos deXAMPP,152tablas recuperadas/646943filas y36tablas de mapas sin cambios;11hashes operativos/95200filas iguales. Principal3323 MariaDB11.4.14/recovery0,5174HTTP200 y marcador propio del backend8001 correcto. Espacio final detallado en PROJECT_STATE.json; sin suites generales, cambios visuales ni ventas de prueba operativas.

## Operacion actual y reversion

Nexora operativo sigue en **http://127.0.0.1:5174/**, principal **3323**, controlador `scripts/nexora-database.ps1`. No se cambio su APP_KEY, credenciales empresariales, contrato, datos, procesos SQL ni logica funcional. Original3318, respaldos, recuperaciones, XAMPP y mapas conservados.

Reversion de6-B1: detener solo su supervisor con el controlador autenticado, conservar logs/lease si no drena; no apagar SQL compartido, eliminar datos ni revertir migraciones. El paquete y sus fuentes pueden retirarse del codigo sin afectar3323 porque no hay migracion6-B1. No volver a iniciar el original averiado3318. Las instalaciones ya cerradas no se reutilizan con cuentas revocadas.

Siguiente6-B2, **sin iniciar y pendiente de autorizacion**: LAN, TLS, descubrimiento y emparejamiento; planificar puertos/certificados y pruebas fisicas antes de habilitar red. Sin Sync, offline financiero, Desktop distribuido, Mobile ni Print por adelantado.

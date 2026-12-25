# 6-B4 — derechos comerciales offline

25 diciembre 2026. Rama `wip/offline-license-b4-0481`, desde `87489dd`; versión experimental0.48.0-alpha.1. Autorización del adjunto `fab4a038`, líneas7/185/203, exclusivamente3322. B2/B3 aprobados conservados, sin merge main. **6-B4 IN_PROGRESS**.

## Primer incremento implementado: manifiesto y recepción durable

`CloudOfflineSnapshot` proyecta el resultado del `CloudLicense` existente: plan/versión/contrato, derechos efectivos, excepciones ya aplicadas, módulos, capacidades Payments y límites. Reutiliza `CloudEntitlements`, `CloudModules` y `CloudPaymentCapabilities`; no crea otro motor de suscripciones ni precios. Rechaza cobertura vencida, empresa restringida y legado sin contrato para nuevas emisiones offline. La invocación administrativa real de esta proyección sigue pendiente.

El perfil JWS cerrado utiliza `alg=Ed25519`, `typ=nexora-offline-commercial+jws`, `kid` explícito y libsodium existente. El firmante está separado en `Domains/Cloud`; el receptor utiliza exclusivamente claves públicas confiables fijadas por su llamador. No acepta una clave adjunta al manifiesto como raíz de confianza. En las pruebas las claves privadas sintéticas permanecen en memoria del firmante y no se exportan al receptor, SQL ni diario. **La custodia operativa de claves y el aprovisionamiento/rotación administrativos Cloud todavía no están integrados.**

Referencias primarias: [algoritmo JOSE Ed25519, RFC9864](https://www.rfc-editor.org/rfc/rfc9864.html#section-4.1.1), [firma detached en PHP](https://www.php.net/manual/en/function.sodium-crypto-sign-detached.php). Se usa la biblioteca establecida, no algoritmos criptográficos propios.

Canonicalización restringida compatible con el subconjunto previsto en6-A1: claves ASCII, cadenas UTF-8, enteros seguros, booleanos/null/listas. Sin floats, objetos arbitrarios, campos desconocidos, claves duplicadas o base64url alternativo. No se anuncia una implementación JCS general. El round-trip canónico exacto rechaza duplicados y representaciones ambiguas. Interoperabilidad PHP→Node real aprobada, incluida una cadena con U+2028.

El manifiesto contiene UUID de licencia/empresa/sucursal/instalación, modalidad, tipo de derecho, contrato/plan, revisiones, emisión/vigencias, ventana offline explícita, módulos/capacidades, límites, presupuestos y políticas de renovación/revocación. Ningún precio privado ni secreto. Ventanas24h/72h/7d/15d/30d, **sin valor comercial por defecto**; plazo efectivo acotado también por el periodo contractual vigente.

Web, Local+Cloud y permanente son tipos diferenciados. La proyección Cloud solo emite Web o Local+Cloud por ahora; una modalidad permanente estructuralmente válida continúa con `permanent_not_enabled` y no permite iniciar operaciones. No se comercializa ni se confunde con suscripción vencida.

## Persistencia y seguridad del prototipo

Migración120 únicamente en `database/sandbox/commercial`, guard CLI/testing/6-B4 + identidad real3322. Añade bindings/recibos, con FK de empresa/sucursal/actor. No pertenece a migraciones normales ni se permite aplicarla en3323.

`OfflineLicenseLedger` exige además los guardas de6-B3 y reloj confiable vigente. Sus entradas están limitadas a casos registrados del evaluador3322. **No hay ruta HTTP ni activación comercial operativa en este incremento.** El registro inicial CLI requiere propietario y ámbito empresarial; el enrolamiento comercial administrativo con MFA será integrado antes de habilitarlo como funcionalidad.

Recepción: firma y contexto exactos → Tenant lock → binding/revisión → diario firmado → SQL/recibo/auditoría. El diario inmutable está fuera de la transacción SQL, bajo `runs/<esquema>.commercial/<instalación>`. Un rollback posterior al diario deja una revisión superior que bloquea las anteriores hasta recibir exactamente el manifiesto pendiente. No se elimina la evidencia para conseguir que un reintento pase. Faltas/inconsistencias del diario bloquean; los reintentos exactos no cambian fechas ni duplican recibos.

La protección demostrada cubre rollback SQL conservando el diario y cambios de identidad. No se presenta como resistencia frente a restaurar coordinadamente todo el almacenamiento o a un administrador Windows malicioso. Recuperación/reinstalación y confianza de aprovisionamiento requieren más validaciones en6-B4; clones, reparto de autoridad y fencing pertenecen a6-B5. El registro por sí solo no autoriza ningún escritor financiero.

Los presupuestos son finitos y explícitos incluso si un límite global es ilimitado. El cliente evalúa uso local contra su presupuesto; **no supone conocer uso simultáneo de otras instalaciones**. La reserva y administración de presupuestos globales en Cloud siguen pendientes. El cupo de dispositivos locales se exige expresamente en la política, sin inventar una condición de suscripción existente.

Estados evaluados: activo, vencido contractual, ventana offline agotada, programado, revocado, cuarentena, Web sin operación local y permanente no habilitado. El estado conserva la información y señala continuidad; **no es una autorización genérica para completar obligaciones**. La conexión a los contextos reales de continuidad de `CloudOperationAccess`, caja/pagos/pedidos y sus pruebas financieras está pendiente.

No se cambia la protección temporal de5segundos, el evento inmutable de arranque ni la cuarentena de6-B3. Las pruebas temporales utilizan claims sintéticos o un boot simulado dentro del fixture; no alteran el reloj Windows. Una revocación remota desconocida no se anuncia inmediata estando desconectado.

## Pruebas ejecutadas

- Unitarias5/58: firma, perfil canónico, alteración, claves no confiables, identidad cruzada, vencimientos, reloj no confiable, capacidades, revisión/replay/renovación/revocación, cambio de clave pública confiable, modalidad permanente inactiva y cinco ventanas con clamp contractual.
- SQL3322:3/34 en `nexora_test_12a143a68efec2ab`: recepción durable, replay, claves públicas fijadas y retiro de clave anterior, aislamiento empresarial, rollback SQL/diario y reintento exacto, vencimiento/revocación/cuarentena. Sin ventas ni pagos creados.
- Carrera real2workers:1/10 en `nexora_test_4aef9199a349b531`: mismo manifiesto/UUID, ambas respuestas coinciden, un recibo, una revisión, un evento y un marcador firmado.
- PHP/libsodium→Node: firma y canonicalización verificadas con material público. Libsodium1.0.22 ya estaba en la distribución; se cargó con `-d extension=sodium` solo en procesos experimentales, sin cambiar php.ini global o XAMPP.

Primer intento de compilación usó una llamada no permitida en una constante PHP: corregido a catálogo dinámico reutilizado. Primer grupo SQL falló por acceder al rol fuera de `TenantContext`: corregido delimitando el contexto, sin omitir scopes. Fallo y fixture `nexora_test_36ba518bd6efdb14` conservados. No se declaran aprobados esos intentos. La revisión automática rechazó inicialmente la autorización del adjunto; se aportaron sus líneas exactas y el mismo alcance fue aprobado, sin cambiar ni evadir guardas.

El evaluador nuevo no ejecuta barridos/limpieza de retención y conserva los fixtures de6-B4; usa los workers y barreras existentes. Cuentas temporales revocadas al terminar. No se ejecutaron suites generales, Playwright, builds o verificaciones visuales: no cambió ninguna interfaz.

Comandos dirigidos:

```powershell
C:\xampp\php\php.exe -d extension=sodium backend/vendor/bin/phpunit -c backend/phpunit.xml backend/tests/Unit/OfflineCommercialManifestTest.php
C:\xampp\php\php.exe -d extension=sodium scripts/evaluate-sql.php --filter=OfflineCommercialLicenseTest --local-commercial
C:\xampp\php\php.exe -d extension=sodium scripts/evaluate-sql.php --filter=OfflineCommercialLicenseConcurrencyTest::test_replayed_signed_revision_is_applied_once --local-commercial
```

## Pendientes obligatorios para cerrar6-B4

1. Administración Cloud real de política, binding, asignaciones, emisión, renovaciones y revocaciones: permisos/MFA/auditoría y servicio de custodia de claves privadas. Sin condiciones definitivas de permanente.
2. Canal confiable de claves públicas y rotación administrativa autorizada; las pruebas de este incremento solo cambian el keyring confiable del fixture.
3. Integración del manifiesto con el runtime, recepción administrativa y estado consultable, guardas de reinicio/restauración/reinstalación, configuración de libsodium solo en el perfil experimental correspondiente.
4. Integrar los límites y contextos comerciales existentes en los servicios reales y validar continuidad financiera con obligaciones previas. No habilitar nuevas operaciones por un simple flag `existing_operations_preserved`.
5. Panel administrativo funcional, azul#1769CB, sin rediseñar Terminal. Pruebas dirigidas de interfaz y runtime completo, antes de estabilizar.

Espacio comprobado antes de crear artefactos:22.37GiB y despues21.91GiB; sin nueva instancia permanente ni limpieza de `.runtime` o respaldos. Todo SQL de pruebas/migraciones se ejecutó exclusivamente en3322. No se consultó ni modificó3323 en este incremento; se conserva la evidencia previa de2712ventas/2921pagos y hashes de6-B3, sin atribuirle una nueva verificación. Main, Louis, XAMPP, original3318 y respaldos no intervenidos. **No6-B5, Sync real, instalador final, offlineLouis ni merge main.**

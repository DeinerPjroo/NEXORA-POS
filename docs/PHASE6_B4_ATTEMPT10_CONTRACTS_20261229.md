# 6-B4: contratos corregidos y nueva preparacion detenida

29/12/2026. Base `2c7153d`, rama `wip/offline-license-b4-0481`, autorizacion `0878cfbd`. **0.48.0-alpha.5 / 6-B4 abierto.** No se consumio el marcador ni se ejecuto el recorrido integral 10. No hubo una segunda preparacion automatica.

## Correcciones y comprobaciones previas

- El generador ahora produce `nx_eval_<16 hex>` y esquemas `nexora_test_<16 hex>` con CSPRNG; el contrato del instalador permanece intacto. Se probaron unicidad, aceptacion y rechazo de nombres, campos SQL, puertos, contexto y lease mediante los validadores reales, sin SQL.
- `B4MigrationPreparation::repository` ejecuta explicitamente `migrate:install` dentro de `B4DdlClient::unit`, antes de las migraciones normales. Confirma ausencia inicial, admision, instalacion unica, existencia posterior y checkpoint/acuse. Laravel encuentra luego su repositorio ya creado. Se retiraron los listeners exteriores insuficientes; ninguna migracion de negocio fue modificada.
- Antes de cada segundo fixture se exigen un checkpoint de repositorio, 125 de migraciones, coordinador saludable, autenticacion real y privilegios DML del primero, ademas del contrato del instalador Local. Contexto nuevo, UUID/SHA, presupuesto y punteros separados; no se reabrieron autorizaciones anteriores.
- **48 comprobaciones sin SQL aprobadas** (8 PHP y 40 Node): contratos positivos/negativos, repositorio, contexto real Node/PHP, rutas/punteros, selectores10, herramientas existentes, CA/Firefox configurados, helper y ventanas600/720/900. La revision de interfaces incluyo PHP/Node y los iniciadores existentes; no modifica PowerShell ni el motor. Algunas comprobaciones son estaticas: no certifican todavia HTTP, MFA o paneles reales. Evidencia `.runtime/b4-contracts-0878-3bdddbf7-c4f4-481f-afe4-49e3323b178a/result.json`.
- Reutilizadas las evidencias previas del coordinador, filtros y reproducciones Cloud. No suites generales, nueva reproduccion de login, compilacion React ni limpieza. Prettier/Pint y sintaxis dirigidos aprobados.

Preflight: identidad autenticada MariaDB11.4.14/3322/recovery0, puertos libres y 41.477.644.288 bytes disponibles. Contenido del paquete estimado por sus rutas reales: 82.505.728 bytes redondeados/10.127 archivos; previsión total 197.849.088, inferior a la cuota209.715.200. No se copio el paquete durante esa estimacion.

## Resultado de la unica preparacion

Contexto **`69581580-7a89-4be4-9ce5-40ad476f186d`**, cerrado, directorio `.runtime/b4-attempt10-69581580-7a89-4be4-9ce5-40ad476f186d`. Puntero `attempt10-preparation-0878-consumed.json` conservado; no debe reutilizarse.

| Fixture nuevo SOLO3322 | Migraciones | Tiempo | Estado final |
| --- | ---: | ---: | --- |
| `nexora_test_88ce37e71b58799b` Local |125|87,545 s|ready, cuenta revocada|
| `nexora_test_0b436ed02eafdce2` Cloud |125|110,758 s|ready, cuenta revocada|

**256 checkpoints aprobados**: 2 `repository:install`, 250 migraciones y 4 operaciones del proveedor. 714 mediciones completas y 1.704 muestras fisicas (1.379 bajo reserva DDL), sin fallo terminal de almacenamiento. El primer fixture aprobo todo su gate antes de crear el segundo. Se conserva la reserva96MiB, el algoritmo8recorridos/250ms, la tolerancia de reloj5s y las ventanas financieras existentes.

**Fallo primario:** `Only a live registered6-B1 fixture may be activated`. Es un error del arnes introducido en este incremento: el bucle aplicaba `checkInstallerInput` tambien al fixture Cloud. Este lleva correctamente `filter=CloudCommercialExchangeTest`; `validateLease` del instalador solo acepta fixtures Local. La guarda rechazo correctamente ese tipo. No hubo un fallo de autenticacion, vencimiento o corrupcion SQL. El fallo se produjo despues de verificar Cloud/DML y antes de crear propietario, paquete o servicios HTTPS. `preparation-failure.json` y los manifiestos originales permanecen intactos.

Se corrigio despues **solo el codigo**, sin reabrir el contexto ni repetir la preparacion: `checkSlotInstallerInput` aplica el contrato de activacion unicamente a Local. Cloud mantiene su verificacion real de identidad, cuenta, DML y lease Cloud mediante `B4Attempt10Fixtures::verify('cloud')`; no se permite activar su esquema como Local. **Cuatro pruebas dirigidas adicionales sin SQL aprobadas**, incluido el rechazo persistente de un lease Cloud por el validador Local. Evidencia `.runtime/b4-slot-contracts-094f191c-82f9-4d73-b24c-ccc7e7e12590/result.json`. El dispatch corregido NO se declara probado integralmente; la nueva evidencia no reescribe el sello de prerrequisitos de la preparacion fallida.

SELECT final exclusivo3322: cada fixture conserva125migraciones y tiene **cero filas de su cuenta temporal en mysql.global_priv**, cero pedidos/ventas/pagos/cajas/usuarios o sesiones Cloud. No se creo paquete, CA, perfiles Firefox ni servidor Cloud/Local; MFA, paneles y finanzas integrales no se ejecutaron. Los procesos propios terminaron; 3322 compartido se conserva. Los23fixtures anteriores y sus evidencias permanecen; totalB4retenido **25**. Sin intervenciones en3323/Louis/XAMPP/original3318/respaldos/Windows.

## Presupuesto y siguiente decision

Checkpoint anterior **2.051.854.336 bytes**. Informe privado `final-budget-0878.json`: propiedad redondeada50.753.536, auxiliares/fuentes122.880, reserva20.971.520; high-water previo71.700.480; adicional conservador final **71.847.936 (68,52 MiB)**. Acumulado **2.123.702.272**, remanente global **560.652.288 (534,68 MiB)** bajo2.684.354.560. Sin reiniciar contabilidad ni descontar reservas; publicacion cubierta por la reserva existente. La asignacion es redondeada a4KiB; el espacio libre procede de statfs real.

Libre al cierre **41.415.979.008 bytes (38,57 GiB)**; minimo registrado por el monitor41.416.257.536, ambos sobre8GiB. No se utilizo el remanente para otro intento. B2 del usuario permanece fuera del commit, SHA256 `9bbb679adf77a25711aac9e2b9bc913697a6939c46cf4914d075aab6217f7e86`.

Se requiere nueva autorizacion/contexto/sello para otra preparacion, sin reutilizar estos25fixtures. Todos los criterios integrales siguen pendientes de esta ejecucion; no alpha.6, cierre6-B4, 6-B5, sincronizacion, autoridad financiera productiva ni merge conmain.

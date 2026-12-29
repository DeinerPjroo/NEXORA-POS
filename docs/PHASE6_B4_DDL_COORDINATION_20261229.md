# 6-B4: coordinacion DDL y preparacion detenida antes del intento 10

29/12/2026. Base `a5ceea1`; rama `wip/offline-license-b4-0481`; autorizacion `94845ae7`. Se mantiene **0.48.0-alpha.5 / 6-B4 abierto**. No se ejecuto el recorrido integral ni se consumio su marcador. No repetir esta preparacion ni reutilizar sus fixtures sin nueva autorizacion.

## Implementacion y evidencia

Coordinador CLI privado Node/PHP con canales HMAC, contexto UUID/SHA, proceso, secuencia y hash de peticion/acuso. El emisor privado y los descriptores permanecen en el directorio privado del laboratorio; no se distribuyen por HTTP ni al restaurante. Antes de cada unidad admitida exige presupuesto y medicion completa; reserva finita de 96 MiB, plazo de comunicacion de 20 segundos. Durante la unidad vigila espacio fisico y vida del trabajador sin llamar completa a una medicion parcial. Al terminar exige otra medicion completa y acuse antes de admitir la siguiente unidad. No cambia el algoritmo de grafos de archivos, sus 8 recorridos/250 ms, ni las migraciones de negocio.

La reserva es una admision conservadora para fixtures vacios y fuentes fijadas, no una cuota impuesta por el sistema operativo. Un administrador malicioso bajo la misma identidad de Windows no queda fuera del modelo de amenazas mediante HMAC local. No se afirma resistencia absoluta ni aptitud productiva.

- Ocho casos nativos de procesos/archivos aprobados: creacion/modificacion/renombrado, checkpoint completo, concurrencia rechazada, exceso de reserva, perdida de comunicacion, drenaje tras STOP, sucesor rechazado, identidad/contexto cerrado. Evidencia `.runtime/b4-ddl-directed-985e51ae-e49b-4cf2-bee8-324f14e9ceba/result.json`.
- Interoperabilidad autenticada PHP real/Node aprobada sin SQL: `.runtime/b4-ddl-php-657501d0-3811-48e2-9bbe-79b6583051b8/result.json`.
- Dos controles posteriores de clasificacion `storage_limit`/`storage_measurement_error` y conservacion de primera excepcion aprobados: `.runtime/b4-ddl-classification-b6abf4cb-71f7-4c59-91eb-c959f9784bea/result.json`.
- Sintaxis de 6 archivos Node y 5 PHP, Prettier/Pint dirigidos. Las evidencias de ejecucion conservan sus fuentes previas al formato; el informe final incluye hashes del codigo publicado. No se reejecutaron 12/19 controles historicos, las reproducciones Cloud, compilacion React ni suites generales.

## Unica preparacion nueva y bloqueo confirmado

Contexto `540b2556-ddb7-467b-8f71-15e4c3bf0bbc`, actualmente cerrado. Directorio `.runtime/b4-attempt10-540b2556-ddb7-467b-8f71-15e4c3bf0bbc`. Puntero exclusivo `attempt10-preparation-94845-consumed.json`; los contextos y marcadores anteriores siguen intactos.

Se crearon exclusivamente `nexora_test_a164a8d84812e4a9` (Local, 125 migraciones/86,255 s) y `nexora_test_251446dd135db155` (Cloud, 125/108,701 s), SOLO en MariaDB 11.4.14/3322. El primero alcanzo checkpoint saludable y DML antes de crear el segundo. Total B4 retenido: **23 fixtures**, incluidos los 21 anteriores.

**254 checkpoints aprobados:** 250 migraciones y cuatro unidades de creacion/finalizacion del proveedor. 1.665 muestras fisicas, 1.339 durante reserva activa y 715 mediciones completas; sin fallo terminal de almacenamiento. Sin embargo, **cero checkpoints `repository:install`**: la llamada anidada `callSilent('migrate:install')` de Laravel usa `CallsCommands::runCommand` directamente; no activa los eventos exteriores CommandStarting/CommandFinished previstos por el arnes. Esta cobertura NO se declara aprobada: antes de otra preparacion debe envolverse explicitamente esa operacion y exigirse su evidencia antes del segundo fixture. El exito de las 250 migraciones no prueba esa cobertura faltante.

La preparacion fallo despues en `package.private.log`: **`SQL environment mismatch`**, `local-server/contract.mjs:42`, antes de copiar el paquete. Causa confirmada: `B4Attempt10Fixtures.php` genera `nx_eval10_<16 hex>` mientras `validateEnvironment` solo acepta `^nx_eval_[a-f0-9]{16}$`. La entrada incumple el contrato; no es un error de credenciales del motor ni de espacio. La correccion futura debe ajustar el generador al contrato existente, sin ampliar la guarda, y validarlo en memoria antes de crear datos. No se corrigio ni reintento automaticamente tras el fallo.

La comprobacion SELECT final autentica SOLO 3322 y confirma, por cada fixture: **125 migraciones, cero filas de la cuenta temporal en mysql.global_priv, cero pedidos/ventas/pagos/caja/usuarios y sesiones Cloud**. El propietario empresarial ficticio de preparacion permanece conservado en Local. Manifiestos ready con cuenta revocada; nunca reutilizarlos como operativos. No se crearon paquete, CA ni perfiles Firefox; no hubo Cloud/Local HTTPS, MFA o finanzas integrales en esta ejecucion. Los procesos propios terminaron; 3322 compartido se conserva. No se intervinieron 3323, Louis Pizza, XAMPP, original3318, respaldos ni configuraciones globales.

## Almacenamiento y continuidad

Checkpoint historico exacto **1.979.215.872 bytes**, sin reiniciar ni descontar reservas anteriores. Informe privado `final-budget-94845.json`: propiedad redondeada a bloques de 4 KiB 50.720.768; auxiliares/fuentes 946.176; reserva 20.971.520; adicional conservador **72.638.464 bytes (69,27 MiB)**, inferior a 209.715.200. Acumulado **2.051.854.336**, remanente global **632.500.224 (603,20 MiB)** bajo 2.684.354.560. El remanente no autoriza otra ejecucion. Los tamanos redondeados son estimaciones de asignacion; el espacio libre proviene de statfs real.

Libre medido **41.645.580.288 bytes /38,79 GiB**; minimo observado **41.644.789.760**, por encima de 8 GiB. Publicacion cubierta por la reserva existente. Sin limpieza. Cambio previo B2 conservado y excluido del commit: SHA256 `9bbb679adf77a25711aac9e2b9bc913697a6939c46cf4914d075aab6217f7e86`.

Pendiente: corregir prefijo y cobertura del repositorio, validar anticipadamente esos contratos y obtener autorizacion para otro contexto. Despues siguen TODOS los criterios integrales (Firefox real, MFA, aprovisionamiento, Cloud detenido, vencimiento natural, continuidad CLI, revocacion/acuses/presupuestos/reinicio). No alpha.6, cierre B4, 6-B5, sincronizacion, autoridad financiera productiva ni merge con main.

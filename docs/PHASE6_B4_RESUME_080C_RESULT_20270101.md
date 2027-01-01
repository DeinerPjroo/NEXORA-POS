# 6-B4 — Resultado de la reanudación 080c1c51

01/01/2027. Base `7608a6b5a5dce4cf052da3f80b3504a96bc5b103`, rama `wip/offline-license-b4-0481`. **0.48.0-alpha.5; B4 abierto; 7/26 (26,92 %).** No cierre B4 ni alpha.6.

## Resultado

Windows confirmó **AC Online**. Se reutilizó la misma autorización y el contador abierto, sin cuota nueva. El checker aprobó **21 comprobaciones**:19 puras reutilizadas por hashes y dos casos nativos nuevos Node/PHP/PowerShell. Ambos liberaron PowerRequest; el caso negativo de pérdida de comunicación/STOP terminó bloqueado como se esperaba. `--check-final-080c` aprobó. La consulta autenticada confirmó MariaDB11.4.14/3322, datadir experimental esperado y recovery0.

Se ejecutó **una sola preparación**, contexto `4783903d-5fd7-4d63-8807-dbd6cee5ac29`:

- **Local:**125 migraciones,128 checkpoints, DML y contrato aprobados.
- **Cloud:**125 migraciones,128 checkpoints, DML y contrato aprobados.
- **Instalación Local y separación código/estado:** el instalador terminó con código0, reutilizando el artefacto sellado.
- **Verificación operativa TLS/Firefox Local:** detenida por una guarda presupuestaria **antes de crear el servidor HTTPS mínimo o lanzar Firefox**.
- **Integral10:** no iniciado; marcador de ejecución ausente. Sin reintento de preparación ni del componente fallido.

Los nuevos límites permitieron terminar ambos slots; ninguno agotó480 s. Esta evidencia no sustituye la aceptación integral pendiente de paneles, MFA, licencias, finanzas y reinicio.

## Primera excepción conservada

El log del componente `firefox-ca-local.private.log` contiene:

```text
Error: Joint reservation admission rejected
TaskBudget.admit — scripts/lib/b4-task-budget.mjs:89
readSafePointBudget — scripts/lib/b4-safe-point-supervisor.mjs
attempt10Budget → b4Budget
local-server/lab-tls-check.mjs:26
```

La llamada es la admisión presupuestaria previa a la prueba TLS. El error del preparador es el envoltorio posterior: `Preparation step failed: firefox-ca-local`. Se conservan ambos, sin sustituir la excepción original.

La primera guarda persistida tiene fecha **18:47:49,693 de Colombia** (`2027-01-01T23:47:49.693Z`), clasificación `storage_measurement_error`, clase `Error`, sin código específico ni `first_scan_exception`. Esa clasificación genérica **no demuestra un fallo del sistema de archivos**.

Última muestra válida: checkpoint930, revisión de diario933, edad153 ms respecto a esa guarda. Máxima medición conservadora: **133.361.664 bytes (≈127,18 MiB)**, frente a reserva440 MiB. La llamada previa a TLS solicita20 MiB; el preparador además había admitido48 MiB para ese componente. Estas magnitudes no acreditan agotamiento de capacidad.

`TaskBudget.admit` rechaza, entre otras condiciones, una medida inferior al observado vigente o una reserva cerrada/incoherente. El log no incluye el par exacto leído por la llamada fallida. **No se declara confirmada una carrera, un déficit ni una causa concreta entre esas condiciones.** Se mantienen los registros para un diagnóstico dirigido posterior; no se modifican contador, lector, límites ni controles para conseguir una aprobación.

## Tiempos realmente registrados

| Componente | Segundos | Resultado |
| --- | ---: | --- |
| Admisión PHP presupuestaria | 0,240 | código0 |
| Identidad SQL dentro del preparador | 0,245 | código0 |
| Preparación Local completa | 282,962 | código0 |
| Migración Local y finalización del proveedor | 281,395 |125 migraciones |
| Verificación Local | 2,715 | código0 |
| Preparación Cloud completa | 342,138 | código0 |
| Migración Cloud y finalización del proveedor | 333,779 |125 migraciones |
| Verificación Cloud | 0,292 | código0 |
| Verificación de ambos fixtures | 0,314 | código0 |
| Propietario ficticio Local | 3,185 | código0 |
| Interfaces | 0,590 | código0 |
| Instalador Local | 7,364 | código0 |
| Entrada al componente TLS/Firefox Local | 1,222 | código1, antes del navegador |
| Revocación de cuentas | 3,914 | código0 |
| **Única ejecución total, incluido cierre** | **673,929** | **código1** |

`migration_seconds` incluye la finalización posterior del proveedor; no es un cronómetro de SQL puro.930 observaciones de inventario quedaron conservadas. No se vuelve a perfilar ni se ejecuta otra preparación para explicar la admisión fallida.

## Cierre e integridad del alcance

Se verificó mediante **SELECT exclusivamente en3322**, limitado a los dos fixtures nuevos:

| Control | Local | Cloud |
| --- | ---: | ---: |
| Migraciones |125|125|
| Grants de esquema de la cuenta temporal |0|0|
| Privilegios globales distintos de USAGE |0|0|
| Conexiones de esa cuenta |0|0|
| Pedidos |0|0|
| Ventas |0|0|
| Pagos |0|0|
| Movimientos de caja |0|0|

Los manifiestos confirman ambas cuentas revocadas. El supervisor de preparación terminó tras STOP, con **`released=true`, `power_request=false`**. La sesión del preparador finalizó con código1. No hay lock de supervisor en la nueva instalación Local; el runtime operativo no llegó a iniciarse. El servidor SQL3322 ya existente no se detuvo.

Se conservan **37 fixtures de la serie:35 anteriores más dos nuevos**. No se reabrió el parcial anterior ni se eliminan esquemas, logs, identidades, CA, claves, checkpoints o evidencias. Principal3323, Louis Pizza, XAMPP, original3318 y respaldos no se intervienen. No se afirman nuevas verificaciones de sus tablas porque no se consultaron. B2 conserva su hash y se excluye del commit.

## Contabilidad final de esta autorización

El preparador retuvo íntegramente los440 MiB de la ejecución fallida mediante el mismo `TaskBudget`. La corrección, pruebas, cierre, documentación y publicación se liquidan conservadoramente en12 MiB, dentro de sus16 MiB autorizados. No se descuentan cargos históricos ni se toma el menor crecimiento observado como reembolso de una reserva fallida.

| Concepto | Bytes |
| --- | ---: |
| Histórico anterior íntegro |4.971.790.336|
| Corrección y cierre,12 MiB |12.582.912|
| Preparación fallida retenida,440 MiB |461.373.440|
| **Cargo total nuevo,452 MiB** |**473.956.352**|
| Cuota autorizada,456 MiB |478.150.656|
| Remanente de cuota cerrado, no reutilizable |4.194.304|
| **Acumulado conservador** |**5.445.746.688**|
| Máximo global vigente |5.637.144.576|
| **Saldo global** |**191.397.888**|

Las dos reservas quedan cerradas: corrección liquidada y ejecución retenida. No hay una reserva abierta para repetir esta preparación. El espacio físico se mide por separado y queda registrado en la evidencia privada; se mantuvo el piso8 GiB y no hubo limpieza ni ampliación presupuestaria.

## Evidencias y continuidad

Se conservan privadamente: salidas del checker y de la admisión; `prerequisites-080c.json`; logs del único preparador; `component-timing.jsonl`; canales y256 checkpoints DDL;930 observaciones; `storage-failure.json`; `firefox-ca-local.private.log`; error del preparador; revocación; verificación de cierre de sólo lectura; estado autenticado de PowerRequest y liquidación del contador. Las evidencias completas, claves y certificados no se publican.

Se detiene esta autorización sin cambios de código adicionales ni reintentos. Cualquier corrección posterior requiere autorización específica. La investigación pertinente es acotada a la admisión conjunta del lector presupuestario Node y su correspondencia con el diario: **sin otra preparación SQL para diagnosticarla** y sin afirmar una causa no registrada.

No integral10, alpha.6, cierre B4, B5, sincronización, autoridad financiera productiva ni merge con main.

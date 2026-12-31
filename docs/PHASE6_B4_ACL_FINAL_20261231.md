# 6-B4: artefacto validado y preparación detenida antes de Cloud

31/12/2026. Autorización `275db048`, base `0310e10`, rama `wip/offline-license-b4-0481`. Se mantiene **0.48.0-alpha.5**, 6-B4 abierto, **7/26 (26,92 %)**. No se consumió el marcador integral 10.

## Resultados verificables

- Preflight sin contexto: AC Online, referencia y SHA originales, muestras legibles sin escritura y rutas existentes. Una consulta inicial tenía el nombre erróneo `identity.php`; se corrigió a `identity-entry.php` antes de reservar el recorrido. No fue una prueba del runtime ni ocasionó SQL.
- La ampliación a **420 MiB** se agregó como evento autenticado al **mismo** diario Node/PHP. Cabecera, clave, piso, high-water, cargos y reservas anteriores se conservaron. No se creó otra tarea ni se sumaron cuotas históricas.
- Nativo `94458124-20ce-43a2-9050-a5a051239232`: **10.139 archivos** enumerados y leídos; tamaños y SHA256 coinciden, sin rutas inesperadas y con apertura `r+` rechazada en todos. Se cedió prioridad a inventarios pendientes 55 veces. Duración total **50,554 s**, monitor real, cero SQL y ninguna modificación masiva de ACL.
- Se ejecutaron el cargador PHP, seis rutas reales de caché/almacenamiento y HTTP estático 200. La identidad y APP_KEY del probe fueron nuevas. No se arrancó un runtime operativo con esas credenciales.
- Pruebas dirigidas: 9 del contador Node/PHP, 4 de ampliación/replay, 9 de política PHP, 3 de rutas y 6 de autorización DDL. No se repitieron suites generales. TLS/CA/Firefox se reutilizan únicamente como evidencia de implementación sin cambios; no se reutilizan claves o identidades para una instalación.
- Helpers integrados en instalador, supervisor, Artisan/HTTP, consola de identidad y helper financiero. La activación operativa completa sigue **sin verificar**: la preparación no llegó a instalar el runtime ni a su nueva CA/Firefox.

El manifiesto original conserva SHA256 `61d47757075debe356ee1dd6f6b53c977bc572fd979aa493c39c06f73e71517e`. No se copió otra vez el paquete.

## Única preparación y primera excepción

Contexto `631e043f-665f-4098-9c45-73af51bc0ab0`, exclusivamente MariaDB **11.4.14 / 3322**, identidad autenticada y recovery 0.

**Local aprobó** 125 migraciones y 128 checkpoints distintos: 125 migraciones, instalación del repositorio y dos operaciones del proveedor. DML y contrato del instalador quedaron verificados. Fixture retenido: `nexora_test_5e347a81e6c79ebb`.

**Cloud no creó un slot ni esquema.** Antes de crear su fixture, `B4Attempt10Fixtures::prepare('cloud')` llamó `B4Attempt10::assertStorage()` y PHP rechazó:

```text
RuntimeException: Joint reservation rejected
scripts/lib/B4OwnedStoragePolicy.php:24
```

No fue un fallo ACL ni un límite físico alcanzado. El nuevo lector presupuestario compara un checkpoint y el diario mediante lecturas separadas, incluida la condición `snapshot.conservative_additional < lease.observed`. Los últimos checkpoints completos avanzan de **79.724.544** a **79.835.136 bytes**; la reserva era **262.144.000 bytes**. El piso y los límites no cambiaron, y el cierre de la reserva ocurrió después del fallo.

La comparación no registró sus operandos por invocación. **No se inventa el par exacto que leyó PHP ni se declara demostrada una intercalación concreta.** La incompatibilidad entre generaciones de checkpoint y diario requiere una reproducción mínima dirigida. Las pruebas previas de ese lector no cubrían ese intercalado. No se corrigieron guardas ni se repitió la preparación después del fallo.

## Cierre y protección

Verificación posterior mediante SELECT solo en 3322: 125 migraciones; **0 pedidos, 0 ventas, 0 pagos y 0 usuarios**; cuenta temporal ausente de `mysql.user`. El manifiesto también confirma revocación. Se conservan el fixture nuevo, los **31 esquemas históricos de B4** y todas las evidencias.

Ambos vigilantes están cerrados, sus procesos terminaron y sus recibos autenticados confirman PowerRequest liberado. No hubo Cloud, MFA real nuevo, paneles operativos nuevos, finanzas, cocina, cierre de caja, acuses o reinicio integral en este recorrido. Las evidencias anteriores no se presentan como nuevas pruebas integrales.

Sin intervención en 3323, Louis Pizza, XAMPP, original 3318, respaldos, firewall, reloj o configuración global de Windows. B2 del usuario conserva SHA256 `9bbb679adf77a25711aac9e2b9bc913697a6939c46cf4914d075aab6217f7e86` y queda fuera del commit.

## Contabilidad conservadora

| Concepto | Bytes |
| --- | ---: |
| Piso original | 3.179.102.208 |
| Cuota total vigente | 440.401.920 |
| Cargo previo conservado | 105.906.176 |
| Nativo aprobado, liquidación verificada | 37.371.904 |
| Comprobaciones, retenidas | 4.194.304 |
| Preparación fallida, reserva íntegra retenida | 262.144.000 |
| Publicación, retenida | 4.194.304 |
| Cargo/compromiso total de la tarea | **413.810.688** |
| Acumulado conservador | **3.592.912.896** |
| Saldo de tarea | **26.591.232** |
| Saldo global | **165.183.488** |

Espacio físico observado al cerrar: **39.618.510.848 bytes (36,90 GiB)**. Pisos de 9/8 GiB conservados. La reserva fallida de 250 MiB se retiene aunque el high-water medido fuera menor; no se descuenta ninguna reserva fallida o histórica.

Evidencias privadas: el contexto nativo; el contexto de preparación con `prepare-cloud.private.log`, `slot-local-prerequisites.json`, `post-stop-verification.json` y `acl-final-diagnosis.json`; el diario existente en `.runtime/b4-task-f4-69ec7948-88c6-4a07-b060-77f3485f305a/` con `acl-final-accounting.json`. Bloqueo durable `acl-final-blocked.json` y marcadores de ejecución preservados.

## Próximo paso propuesto

Reproducción pequeña **sin SQL, servicios ni otra preparación**, que capture revisiones y operandos sanitizados de la lectura checkpoint/diario. Corregir la consistencia de lectura manteniendo high-water, límites, frescura y fail-closed; validarla antes de proponer otra integración. No ampliar automáticamente cuotas ni deducir reservas para financiarla.

Una preparación nueva de 250 MiB no cabe en los saldos actuales: tarea 25,36 MiB y global 157,53 MiB. No se admite otra ejecución en esta autorización. No alpha.6, cierre de B4, 6-B5, sincronización, autoridad productiva o merge.

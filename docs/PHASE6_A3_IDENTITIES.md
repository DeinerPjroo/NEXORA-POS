# 6-A3 · identidad global y procedencia en sandbox

17 diciembre 2026 · versión0.43.0. Autorización específica posterior a6-A2/6bd64d5. **Sin migraciones en3318, sustitución de IDs, APIs nuevas, Sync, licencias offline ni aplicaciones instaladas.** Laboratorio principal11.4.14/3322;3321 sigue como entorno habitual, sin escrituras en este incremento.

## Estrategia elegida

UUIDv4 criptográfico mediante `Ramsey\Uuid\Uuid::uuid4()`, dependencia ya instalada. Sin Math.random, timestamps manipulados ni generadores propios. Separar recursos, instalaciones, dataset/linaje, lotes, eventos y comandos; lote no es clave de idempotencia financiera. Revisión observada no es época de autoridad ni secuencia causal. Ningún UUID autentica al portador.

v7 ofrece localidad temporal de índices, pero contiene tiempo de generación y necesita considerar relojes/estado del generador. v4 evita ese dato y mantiene la estrategia inicial de6-A1, con generación independiente y sin Internet. Ninguno prueba causalidad ni autorización. [RFC9562, secciones5.4/5.7/6](https://www.rfc-editor.org/rfc/rfc9562.html). Para React Native futuro se necesitará proveedor CSPRNG compatible y probado; no se ha instalado ningún paquete móvil.

Representación nueva: `CHAR(36) ASCII COLLATE ascii_bin`, UUID canónico minúsculo/varianteRFC, sin nulo ni formato libre. Se generan v4; UUID existentes válidos se conservan, no se recodifican masivamente. Identidades previas revisadas: tenants,orders,pos_terminals,payment_capture_devices,payment_captures,payment_verification_requests. Ventas/pagos NO reutilizan UUID de comandos/idempotencia. Los IDs bigint internos y todas las PK/FK anteriores permanecen iguales.

CHAR facilita inspección y compatibilidad de herramientas/APIs actuales. BINARY16 reduce almacenamiento, pero requiere conversión explícita de bytes, dumps/serialización y disciplina de comparación; no se introduce ahora. El tipo nativo UUID no sirve como mínimo común con10.4. El DDL usa tipos/FK portables ya presentes en el proyecto; **el nuevo DDL se ejecutó en11.4, no se afirma una ejecución adicional de esta migración en10.4/3321**. La protección exige expresamente3322.

## Inventario cerrado

`ResourceCatalog::RESOURCES` contiene47 tipos permitidos, no nombres SQL proporcionados por HTTP. Cada uno declara tabla, autoridad descriptiva, alcance y UUID previo reutilizable. No se añaden47 columnas ni se alteran tablas existentes.

| Familia incorporada al registro | Tipos                                                                                                                         |
| ------------------------------- | ----------------------------------------------------------------------------------------------------------------------------- |
| Empresa y catálogo              | tenant,branch,user,category,product,variant,recipe,recipe_version,ingredient,supplier                                         |
| Operación                       | room,table,attention,order,order_line,order_change,kitchen_ticket,kitchen_line,delivery,reservation                           |
| Finanzas y caja                 | sale,sale_account,payment,refund,cash_register,cash_session,cash_movement,supplier_payable,supplier_payment,supplier_recovery |
| Inventario y compras            | inventory_movement,consumption,consumption_entry,lot_receipt,purchase,purchase_line,purchase_receipt                          |
| Clientes y evidencia            | customer,customer_address,evidence,capture,verification                                                                       |
| Dispositivos                    | terminal_device,capture_device: reutilizan cuentas/registros actuales; no nuevas credenciales                                 |
| Diseños y auditoría             | studio_layout,studio_version,audit_event                                                                                      |

Empresa/plataforma y catálogos empresariales conservan autoridad descriptiva de6-A1; operaciones pertenecen al escritor de sucursal. Studio pertenece al publicador empresarial y conserva alcance de sucursal cuando existe. Las líneas heredan sucursal mediante FK al pedido/venta/caja/diseño; branch se identifica además con su propia sucursal. Un branch_idNULL empresarial explícito es distinto de una sucursal0. Scopes de empresa/sucursal se vuelven a comprobar al asignar y resolver.

Exclusiones deliberadas:

- Empleado/usuario es la misma cuenta `users`, no dos identidades.
- Propina es un desglose existente de venta/pago/devolución; no existe una entidad autónoma que deba inventarse.
- Tablas pivot de roles/permisos, employee_branches y uniones de mesas: relaciones mediante identidades de extremos, no recursos independientes por rutina.
- Stock/balances/KPI y snapshots derivados: conservar ledger y versión padre; no duplicar autoridad. Lotes físicos se representan inicialmente por lot_receipt; no asignar UUID a cada saldo derivado.
- Ingredientes/componentes de una versión de receta y opciones subordinadas requieren perfil de transporte de su agregado antes de extender el registro. No se habilita su sincronización implícitamente.
- Sesiones, tokens QR/secretos temporales, caché, jobs y locks son locales/de seguridad; no convertirlos en recursos sincronizables ni usar sus UUID como credenciales.
- Roles/permisos, planes, suscripciones, soporte y documentos SaaS mantienen sus identificadores actuales; no se incorporan al mapa operativo de esta etapa ni se replican a restaurantes.
- Dispositivo físico genérico y emparejamiento futuro no se simulan como hardware registrado. Se reutilizan terminales/Capture existentes y se prepara una identidad de instalación separada.

## Tablas y restricciones aditivas

Migración **`database/sandbox/phase6/2026_12_17_000113_create_sandbox_resource_identities.php`**, fuera de la ruta ordinaria. Guard CLI/testing/marcador6-A3 + manifiesto/identidad reales3322 antes del primer DDL. No aparece entre migraciones pendientes de3318. `down()` rechaza eliminación destructiva.

| Tabla nueva                | Responsabilidad / restricciones                                                                                                                                                                                 |
| -------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| identity_installations     | UUID único, empresa/sucursal FK compuesta, dataset_uuid de linaje, kind cerrado por servicio, state=sandbox_only. Nunca una cuenta de usuario/dispositivo ni una licencia                                       |
| identity_resources         | UUID global único, tipo cerrado, tenant/branch, instalación original, autoridad descriptiva y revisión observada nullable. FK de empresa/sucursal/origen; unicidad compuesta para referenciar contexto          |
| identity_origins           | `(tenant,installation,type,local_id)` y `(tenant,installation,type,resource_uuid)` únicos; FK compuestas de instalación y recurso/empresa/tipo. Un mismo número local puede existir en instalaciones diferentes |
| identity_assignment_events | Evento UUID propio, actor propietario de la empresa, lote UUID separado, recurso/origen/acción/fecha real. Servicio solo inserta; no se introduce endpoint de modificación/borrado                              |

No hay FK polimórfica desde local_id a47 tablas: el registro cerrado valida existencia, tenant y sucursal con consultas tipadas antes del insert. Las FK previas siguen siendo la integridad del dominio. El servicio mantiene Tenant lock y transacción por recurso; filas/evento se comprometen juntos. Recibo existente devuelve el mismo UUID, no otro evento. UUID recibido solo vincula un recurso ya conocido del mismo tipo/empresa/sucursal; no importa pedidos ni hechos financieros. No hay fusión automática por nombre/teléfono/ID numérico.

`observed_revision` es snapshot inicial, no seguimiento automático: no hay observers ni cambios en los servicios operativos. `authority` describe6-A1, no concede permisos ni activa un segundo escritor. Solo propietario empresarial vigente/activo puede ejecutar el servicio de laboratorio, y se revalida en cada paso.

## Instalación, restauración y clonación

Instalación identifica un escritor lógico; terminal/Capture identifica dispositivo registrado; user identifica actor. Dataset UUID identifica linaje declarado, no el reloj ni la identidad física del equipo. Reintentar una instalación con distinta empresa/sucursal/linaje/tipo se rechaza. Restablecer un respaldo conserva UUID/maps: no regenerarlos al recibir o restaurar.

Una copia física completa puede conservar todos esos identificadores: **esta etapa no detecta automáticamente clones ni implementa fencing/activación**. Mantener la copia restaurada offline/no operativa hasta un futuro procedimiento de sustitución/handoff que retire al escritor anterior o aprovisione una identidad independiente. No activar dos copias como escritores por conservar el mismo UUID. Reinstalación no autoriza apropiarse de recursos; vinculación, claves, licencias y épocas siguen pendientes.

## Asignación histórica y recuperación

`ResourceIdentities::backfill` usa keyset por PK, límites1..1000 y filtros cerrados por ámbito. El operador conserva el cursor devuelto y el mismo batch_uuid; también puede reiniciar desde0: los recibos de identidad son el checkpoint durable y no cambian UUID/eventos anteriores. Commit por recurso, sin reescribir fuentes. Interrupción antes de commit revierte mapa/evento; después de commit el replay recupera lo existente. No se promete snapshot inmutable de una tabla operativa que siga recibiendo cambios.

La migración crea solamente tablas pequeñas; no recorre/actualiza el dominio dentro del DDL. DDL MariaDB no es una transacción global: si se interrumpe a mitad, conservar esquema/logs, inspeccionar qué tablas se crearon y restaurar en **otro esquema nuevo** antes de decidir una continuación. No ejecutar fresh/down ni borrar tablas parciales para ocultar el fallo. Esta ejecución terminó correctamente; no se simularon apagados eléctricos.

Provisión/pruebas: `C:\xampp\php\php.exe scripts/evaluate-sql.php --filter=ResourceIdentitySandboxTest --identity-sandbox`. Crea esquema nuevo3322,115 migraciones normales +113 sandbox=116;156 tablas/425FK. No sustituye al runner3321. El ejecutor revoca su cuenta temporal y conserva esquemas/logs.

CLI interno `scripts/identity-sandbox.php backfill tenant branch actor installation_uuid dataset_uuid batch_uuid resource after limit` exige además el entorno/credenciales/manifiesto privado del evaluador. No funciona con la configuración normal de Laravel ni por HTTP. No pegar tokens/contraseñas en argumentos. Los mapas no se añaden al JSON de las APIs existentes.

## Evidencia ejecutada

Pruebas SQL dirigidas: **8 casos distintos/319 aserciones aprobadas entre ejecuciones dirigidas**, sin sumar repeticiones. Cubren reutilización de UUID, scopes, NULL empresarial y herencia Studio, DBunique/FK negativas, roles actuales/actividad, identidades inconsistentes, replay/rollback/reanudación, API `/auth/me` conservada. Carrera real con dos procesos: un mapa/UUID, un evento de asignación;256 UUID v4 distintos generados por ambos procesos. Primer intento de carrera falló solo por regex incorrecta del test; se corrigió y aprobó el caso afectado, sin cambiar generador ni restricciones. La revisión añadió pruebas específicas para sucursales distintas, UUID original modificado y Studio nullable/heredado, corrigiendo únicamente el registro nuevo. No se repitieron42checksA1 ni73casosA2 ni builds frontend.

Copia histórica nueva3322 `nexora_test_94f4ea8adf4efceb`: respaldo autorizado183408-35e2d0ee/SHA256 verificado, fuente intacta. Restauración76.167s,150 conteos originales y11 hashes operativos iguales; migraciones112 y113 exclusivamente en copia. Piloto acotado de29 tipos, máximo20 filas por tipo y5 pedidos adicionales tras interrupción simulada por rollback: **482 recursos,482 mapas,483 eventos** (incluye creación de instalación). Replay sin duplicados; hashes de **152 tablas originales/646916 filas** idénticos antes/después del piloto.42.429s incluye replay y comprobaciones; no es benchmark de carga. Studio sin filas en esa copia no se marcó cubierto por el piloto: se prueba con fixture específico.

Nuevo respaldo **con mapas**438362720 bytes, SHA256 `6da5af13a766216806022178e3b50cdc131a7537453a290b5c0992626ca3b574`: dump13.745s, restore64.611s en otro esquema nuevo3322 `nexora_test_1f2fd151d912dfe8`. **156 hashes/conteos coinciden,425FK,0 huérfanos,CHECK OK,FOREIGN_KEY_CHECKS1**;648364 filas totales. Fuentes/destinos/manifiestos/SQL privados conservados, cuenta temporal revocada.

Dos datasets realmente separados (`94f4…` y fixture concurrente `734cb…`) contienen branch local_id1 con UUID de recurso, instalación y dataset diferentes. Verificado por consultas: no colisionan los números internos. El fixture replica del test demuestra por separado vinculación/replay del UUID conocido; no es Sync entre servidores.

3318: no migraciones ni escrituras del incremento. CHECK152tablas/417FK/0huérfanos, lote2700pedidos/2695ventas/2902pagos/84devoluciones conserva252578500 COP/84000 devueltos. La comparación contraA2 detectó actividad posterior real: venta/pago/movimiento nuevos y revisiones de pedido/caja; auditoría `sale.paid`17dic11:54:04. **No afirmar igualdad total contra esa línea base antigua ni atribuir ese cobro a las pruebas**. Se conservó la operación, se guardó diferencia privada sin PII y se estableció snapshot actual: comprobación final con **11 hashes iguales** y CHECK/FK correctos.3321/XAMPP3308/3306/3320 sin intervención; todos los datos/runtime/respaldos retenidos. Reserva final aproximada9.68GiB.

CLI real probado en la copia con cuenta temporal **SELECT-only**: replay16categorías sin alterar mapas/eventos; cuenta revocada. Los8 tests del sandbox también se ejecutaron bajo el perfil ordinario: **8 omitidos explícitamente antes de arrancar Laravel**,0aserciones, sin conexión SQL; no contar esas omisiones como pruebas funcionales aprobadas. Pint y sintaxis PHP dirigidos, sin cambios frontend que requieran compilación.

## Índices: medición preliminar

Esquema nuevo exclusivo3322,2000 UUID por variante, misma PKbigint + índiceUUID,100 búsquedas preparadas; generación fuera del tiempo de inserción. Una conexión local, ejecución secuencial y conjunto pequeño; no demuestra rendimiento de restaurante ni garantía de latencia.

| Variante    | Insert+commit s | Índice bytes | Datos bytes | Lookup p50/p95 ms |
| ----------- | --------------- | ------------ | ----------- | ----------------- |
| v4 CHAR36   | 1.605           | 147456       | 163840      | 0.3597/0.4165     |
| v4 BINARY16 | 1.739           | 81920        | 131072      | 0.3779/0.4263     |
| v7 CHAR36   | 1.683           | 131072       | 163840      | 0.3384/0.4518     |
| v7 BINARY16 | 1.381           | 98304        | 131072      | 0.3238/0.9824     |

BINARY16 ocupa menos en este ensayo; no justifica cambiar contratos ni concluir quev7 siempre rinde mejor. UUID es índice secundario nuevo; las PK financieras actuales no se sustituyen. Compatibilidad de relojes/reinstalaciones, carga prolongada, hardware y versiones de clientes siguen pendientes.

## Continuidad y límite

Reversión por código/runner: deshabilitar el opt-in y mantener tablas/mapas/eventos intactos. No hay migración principal que revertir. No publicar SQL, credenciales, hashes de contraseña ni archivos privados del laboratorio. Evidencias en `.runtime/a3-*` y ROOT/runs.

**Propuesta6-A4, pendiente de autorización:** PoC aislado comparativo Electron/Tauri con la misma UI y dataset sintético, primero verificar disco/dependencias oficiales. Medir arranque/RAM/CPU/render táctil, límites IPC/navegación/actualizaciones y flujo de impresión de prueba sin afirmar compatibilidad física. No convertir el PoC en motor financiero, instalar servicios globales ni exponer SQL; cierre del cliente no detiene escritor. Cualquier SDK/toolchain adicional debe formar parte del alcance aprobado. No empezar Mobile/Sync/licencias offline ni migrar3318. Detener tras6-A3 según apartado14 del usuario.

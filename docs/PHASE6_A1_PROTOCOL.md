# 6-A1 · contratos y protocolo de comunicación

Versión de especificación1.0 / proyecto0.41.0, 17 diciembre2026. **Diseño no conectado a rutas, BD o workers.** Complementa [los fundamentos](PHASE6_A1_FOUNDATIONS.md). Los ejemplos no son licencias ni comprobantes reales.

Artefactos: [JSON Schema de perfil](contracts/phase6-a1/protocol.schema.json), [vectores sintéticos](contracts/phase6-a1/examples.json) y verificador aislado `node scripts/check-phase6-a1.mjs`. No requieren instalar dependencias.

## Alcance y ubicación

Desktop/Mobile/web envían comandos al **escritor operativo**; nunca directamente a SQL. En modalidadA, es Laravel Cloud; B/C, Laravel local. Un administrador remoto en B remite una propuesta al escritor local cuando está conectado, no registra una operación financiera alternativa en Cloud. La réplica Cloud no es un servidor de cobros sustituto durante un corte.

Los futuros adaptadores de transporte usarían un namespace separado, por ejemplo `/api/v1/transport/*`, preservando los endpoints actuales de negocio/autenticación. Son nombres propuestos, no rutas implementadas. El servidor deriva tenant/actor/sucursal/dispositivo de credenciales y contexto, y comprueba su igualdad con el sobre; el JSON nunca concede identidad o permiso.

`installation_id` identifica al escritor de destino/origen, no al teléfono remitente (`device_id`). En A es una instalación Cloud lógica: varios workers HTTP pueden compartir la misma autoridad transaccional/SQL y locks; no se crea otra autoridad por pod o proceso. En B/C identifica la instalación local aprovisionada. Cambiar físicamente de host no autoriza cambiar unilateralmente ese registro o la época.

## Identificadores y representaciones

| Campo/tipo | Regla normativa propuesta |
| --- | --- |
| UUID global | UUID no nulo, minúsculas, versión válida y variante RFC; comandos/eventos aleatorios v4 inicialmente. No inferir orden causal de la fecha de UUID. Instalación, sucursal, tenant, actor y recursos tienen UUID distintos y explícitos |
| ID interno | PK/FK numéricas actuales se conservan. Mapa futuro `(tenant, resource_type, origin, uuid)→id_local` único; validar antes de llamar al servicio. Nunca aceptar un ID numérico de otra instalación como identidad global |
| `protocol_major/minor` | Enteros pequeños; perfil actual1.0. No confundir versión de protocolo, esquema del payload, revisión de recurso, versión de permisos o época |
| Revisión/época/secuencia | Cadena decimal sin signo/ceros iniciales, rango0..18446744073709551615; epoch/secuencia de evento empiezan en1. No JSON Number para contadores grandes |
| Dinero | Cadena decimal canónica de4posiciones para este perfil, hasta15dígitos enteros, sin exponente ni signo. Moneda explícita y reglas Money/BCMath del núcleo. No extrapolar este formato a cantidades de inventario ni a series analíticas negativas |
| Tiempo | UTC ISO8601 con milisegundos yZ. Operación, registro/commit, recepción/ACK y aprobación son campos distintos; conservar zona del snapshot cuando el dominio la necesite |
| Hash | SHA256 hexadecimal minúscula,64caracteres. Detecta cambios; **no prueba autenticidad** sin credenciales/firma verificada |
| Límites | Propuesta: sobre≤256KiB, lote≤100eventos y≤4MiB descomprimidos; profundidad/listas/payloads acotados por registro cerrado. Archivos van aparte y conservan límites comerciales/técnicos actuales |

Futura incorporación de UUID: agregar columnas/mapas, backfill verificado, índices y FK antes de usarlos en transporte. No renumerar ni reescribir hashes/snapshots históricos. User/empleado que representan la misma cuenta comparten identidad, no se crean dos usuarios por el nuevo protocolo. La migración corresponde a6-A3 y no se ejecuta en6-A1.

## Tipos de mensaje

| Tipo | Campos principales y garantía |
| --- | --- |
| Comando | `message_id` es command UUID estable; contexto tenant/branch/installation/owner/epoch; actor/security_version/device; acción exacta versionada; revisiones esperadas; dependencias; DTO cerrado y `request_hash`. Intención, todavía no un pago |
| Evento | ID propio, command ID/hash, origen/epoch, secuencia, hash anterior, tipo versionado, sujeto/revisión, dependencias, fechas y hecho confirmado. Nunca una instrucción para volver a cobrar |
| Respuesta recibida | HTTP202/estado recibido solo acusa recepción/procesamiento; no éxito financiero. La UI conserva UUID/DTO y consulta hasta recibo definitivo |
| Recibo committed | ID propio estable, command ID/hash, commit real, recursos/revisiones, IDs de eventos y hash del resultado. Misma respuesta recuperable tras pérdida de red |
| Recibo rejected | Identidad/hash del comando y rechazo definitivo seguro, sin hecho financiero. Diferente de un timeout,401 o una recepción pendiente |
| ACK de eventos | Origen/epoch, última secuencia **contigua aplicada durablemente**, hash de frontera, eventos y fecha. Persistir bytes en cuarentena no equivale a este ACK |
| ACK de archivo | UUID archivo/evento padre, SHA/bytes y fecha después de verificación+vínculo privado durables. La aceptación del evento no certifica la imagen |
| Error | Código cerrado, correlación si pudo parsearse, mensaje seguro y política de reintento. Sin credenciales, stacktrace, rutas de disco, licencia privada ni datos de otra empresa |
| Lease claims | Identidad/epoch, propósito, revisiones, vigencia, módulos/cupos reservados, hash de permisos y emisor. El objeto de claims **sin firma no autoriza nada** |

El esquema JSON representa un perfil cerrado de **pago manual en efectivo COP** y sus eventos/recibos/ACK, más error y lease sintético. No representa todos los DTO de Nexora ni habilita la acción pública `sale.payment.record.v1`. El contrato común y las invariantes se aplican a futuros perfiles; cada acción/método necesita su propio DTO cerrado y prueba antes de habilitarse. No admitir `payload` arbitrario ni ejecutar nombres de clase/SQL/HTML enviados por el cliente.

### Registro de adaptadores futuro

| Familia | Dominio reutilizado | Requisitos específicos antes de habilitar un perfil |
| --- | --- | --- |
| Pedidos/mesas/comandas | CreateOrder y servicios de atención/cocina existentes | Destino por línea, adiciones/correcciones reales, precios/impuestos/modificadores y versiones esperadas |
| Venta/pago/devolución | RecordPayments, RecordRefunds/SaleBalance/TipAllocation | Saldo/cuenta/moneda/caja/configuración/verificación, permisos, propina legada explícitamente desconocida |
| Caja/proveedor/custodia | CashLedger/CashCompletion y servicios de compras/repartidores | Fuente interna tipada, exclusividad, remanente, cierre y motivo; rendición no vuelve a cobrar |
| Stock/recetas/compras | Servicios actuales de inventario/consumo/recepción | Unidad/escala, receta fijada, lote, revisión y vínculos de compensación |
| Directorio/roles/Studio | Servicios de empleados/catálogos/Studio actuales | Publicador único, ámbito, seguridad y versión del diseño; no concesión de permisos por módulo |

Los nombres de familia no son comodines de autorización. Se congela cada acción exacta en un registro del emisor/receptor con su esquema, versión y permisos. El adaptador solo resuelve UUID/contexto y llama al servicio existente, nunca reimplementa el cálculo.

## Canonicalización, hash y autenticidad

Propuesta: JSONUTF8 estricto y canonicalización [RFC8785/JCS](https://www.rfc-editor.org/rfc/rfc8785). Rechazar claves duplicadas, UTF8/surrogates inválidos, NaN/Infinity y campos desconocidos antes de calcular hashes; no normalizar o recortar silenciosamente el DTO congelado. Arrays conservan orden. Dinero y contadores grandes son cadenas. Los hashes propios cubren todo el objeto salvo su campo hash; firma/transporte se añaden fuera del objeto canónico, no se incluyen recursivamente.

- Command: SHA256(JCS(sobre sin `request_hash`)). El identificador, acción, origen, revisiones y fechas están incluidos; no cambiar `created_at` en un reintento.
- Event: SHA256(JCS(evento sin `event_hash`)), incluyendo command_hash, seq y previous_event_hash. El primer evento referencia una génesis/acta de handoff verificable, no una cadena de ceros libremente elegida por un nodo nuevo.
- Receipt committed: SHA256(JCS(recibo sin `result_hash`)). El ACK referencia el hash del evento, no el de una orden distinta.
- Error antes de autenticar/parsear: HTTP seguro sin devolver contexto empresarial. El perfil de error correlacionado permite command_id nulo si no hubo UUID válido.

Sesiones web: HTTPS, guard correcto, CSRF/SameSite y política de dispositivo. Aplicaciones registradas: credenciales con audiencia/rotación y almacenamiento seguro; no secretos Cloud en navegador. Sync entre servidores: mTLS o canal equivalente aprobado más prueba de origen de los lotes, tenant/branch/epoch fijados al registro, no a un header arbitrario.

Para manifiestos/lotes firmados se propone JWS tipado y algoritmo **Ed25519** explícitamente permitido, siguiendo la separación de algoritmos plenamente especificados de [RFC9864](https://www.rfc-editor.org/rfc/rfc9864), que actualiza RFC8037. `typ`, propósito, `kid`, audiencia e identidad esperados se verifican junto con la firma. Fijar claves confiables mediante aprovisionamiento/rotación firmada; no aceptar `none`, selección libre de algoritmo o una clave adjunta como raíz confiable. Compatibilidad de biblioteca/runtime y vectores criptográficos entre PHP/Node/móvil deben probarse después; aquí no se firma ni verifica un lease real.

El verificador de ejemplos canonicaliza **solo el subconjunto usado**: clavesASCII, enteros seguros y sin floats. No se declara una implementación completa/conforme de RFC8785, ni un parser de JSON de red, ni un validador criptográfico. Los schemas son de diseño; superar sus shapes no sustituye autorización, cálculos, tiempo confiable o firma.

La vigencia real se comprobará con tiempo confiable del servidor al comprometer la operación, **nunca con `created_at` declarado por el cliente**. La comparación de fechas fijas del vector solo comprueba coherencia de ese ejemplo. JSON Schema comprueba representación; el límite u64 y otras relaciones también requieren validación semántica, como hace el chequeo aislado para sus vectores.

## Compatibilidad

1. Cada extremo anuncia versiones/payloads/capacidades permitidos en un intercambio autenticado. La negociación es intersección, no ampliación de derechos. Sin versión compatible: no nuevos comandos incompatibles y conservar mensajes para actualización/intervención.
2. El perfil1.0 es cerrado. Un minor nuevo puede definir un perfil compatible **negociado**; un receptor1.0 no ignora campos financieros1.1. Cambios de significado, escala, autoridad o garantía de ACK exigen major nuevo y migración explícita.
3. Una acción desconocida o con revisión vieja no se despacha por fallback. Se conserva el original en cuarentena, sin ACK de aplicación ni borrar la operación local.
4. Actualizaciones soportan lectura de versiones históricas y rollback de código compatible con datos. Nunca eliminar una propina, método o vínculo al convertir a una versión vieja.
5. Una revisión de recurso es precondición, no fecha de última escritura. Un evento puede llegar tarde, pero no aplicarse antes de su dependencia.

## Identidad de comando y respuesta incierta

El futuro transporte necesita ligar el UUID/hash de una intención autenticada a un registro de recepción durable. “Recibido” no es “cometido”. La ejecución conserva una sola transacción de negocio/recibo/Outbox; la denegación definitiva conserva un recibo de rechazo sin negocio. Si el proceso cae antes de decidir, otro worker recupera la misma intención por estado/revisión, no ejecuta una segunda intención. Este registro es trabajo futuro de transporte, no una tabla implementada ni una sustitución de IdempotentOperation.

Un UUID ya ligado no admite otro actor/acción/hash, incluso después de un rechazo definitivo. El cliente puede corregir el borrador y emitir otro UUID **solo después de saber** que el anterior fue rechazado. Si hubo timeout o404 de consulta de recibo, no asumir que no se cobró: reconsultar/reintentar el mismo UUID; el404 solo dice que ese recibo no está disponible todavía en esa autoridad autorizada.

El hash de transporte UUID/JCS no reemplaza el `request_hash` interno actual de IdempotentOperation, que se calcula sobre su DTO de dominio. Mantener ambos vínculos y un mapa UUID→ID estable durante retries; no rehashear recibos históricos para hacerlos coincidir. Cada perfil se mapea a una operación existente explícita, sin encadenar cobros/recepciones nuevos por “conveniencia” del adaptador.

Un actor revocado no obtiene acceso al recibo por conocer su UUID. Una operación realmente confirmada antes de una revocación posterior sigue siendo un hecho; su réplica no concede permisos al actor. Si se sospecha compromiso de clave/origen o no puede probarse legitimidad de una cola tardía, conservarla y exigir intervención, sin aceptarla solo por su fecha declarada ni descartarla.

## Outbox, Inbox y causalidad

Stream: `(tenant_uuid, branch_uuid, installation_uuid, authority_epoch)`. Secuencia contigua u64 asignada en el commit local con evento/auditoría; monotónica dentro de ese stream. Un handoff autorizado liga la nueva génesis a la última frontera previa, cambia época/escritor y no permite dos secuencias activas para la misma sucursal.

1. Tx local: validar derechos/actor/revisiones; registrar negocio+recibo+Outbox; confirmar. Outbox sin commit no puede enviarse como hecho. Broadcast/KDS actual se mantiene tras commit.
2. Worker reenvía mismo evento/hash con backoff/jitter. Transportar un evento al menos una vez; asegurar una sola aplicación por Inbox/origen/event_id, no prometer transporte exactamente una vez.
3. Receptor valida origen/esquema/hash/época y dependencias. Mismo ID+otro hash: conflicto de integridad. Evento futuro: esperar frontera, no saltar secuencias ni aplicar devolución antes de pago.
4. Inbox+proyección+recibo de aplicación se comprometen juntos. No llamar otra vez a servicios de cobro/consumo para reflejar el hecho. Validar referencias y totales con las reglas de su versión, conservar bytes canónicos para auditoría.
5. ACK durable solo de frontera aplicada contigua. Guardar ACK de manera idempotente/monotónica; uno viejo no hace retroceder confirmación. ACK perdido provoca reenvío, no otra venta.
6. Fallo recuperable: reintentar. Fallo de esquema/origen/hash/semántica: cuarentena visible con motivo. No borrar ni marcar sincronizado para vaciar la cola.
7. Restauración: comparar frontera remota y local, reconstruir mensajes faltantes desde fuente íntegra cuando sea posible. Backup atrasado no autoriza reutilizar secuencias/IDs. Nueva época exige fencing y acta de recuperación, no reset unilateral.

Las vistas Cloud muestran la frontera de cada origen y `as_of`. No mezclar instantáneas repetidas ni sumar un cierre local y su réplica como dos ventas. Una licencia actualmente vencida no convierte hechos previos legítimos en nuevos cobros; la admisión del hecho histórico y el derecho de iniciar otro son controles distintos.

### Archivos

UUID/tenant/branch/evento padre, longitud original/hash, tipo saneado y metadatos mínimos privados. Fragmentos propuestos≤1MiB, offset/rango y hash por fragmento, límites de tamaño total/cupo verificados en servidor; no cambiar los límites actuales por adoptar este tamaño de transporte. Reintento del mismo fragmento no consume cupo otra vez.

Antes de ACK: longitud+SHA total, saneado/formato vigente, cuota y vínculo transaccional; temporal privado sin URL pública. Error conserva original y estado pendiente/corrupto. Un archivo confirmado no se vuelve a almacenar por retry y no aprueba por sí mismo una transferencia. Políticas de retención/borrado son independientes y autorizadas, no efecto automático de un ACK.

El archivo enviado por Sync es el archivo privado definitivo de la autoridad, ya saneado por el servicio actual. Distinguir digest/tamaño de la foto de entrada de los del archivo almacenado cuando el saneado cambia bytes. ACK usa los bytes definitivos transportados; una inspección que genere un derivado debe darle identidad/hash propios, no cambiar silenciosamente el archivo vinculado ni comparar el hash de entrada con una imagen reescrita.

## Errores y recuperación del cliente

| Código propuesto | Acción |
| --- | --- |
| AUTH_REQUIRED / FORBIDDEN | Reautenticar cuando proceda, sin conceder scopes ni regenerar una operación incierta |
| SCHEMA_UNSUPPORTED / WRONG_AUTHORITY | Actualización/ruta al escritor o intervención; no ejecutar en otro motor |
| REVISION_CONFLICT | Consultar origen, preservar borrador; nueva intención solo tras rechazo conocido |
| IDEMPOTENCY_CONFLICT | Bloquear alteración del UUID; revisar recibo, no autoreintentar con otra clave |
| DEPENDENCY_MISSING | Esperar y recuperar secuencia/dependencia exactas; sin inventar un pago padre |
| OFFLINE_WINDOW_EXPIRED / CLOCK_UNTRUSTED | Lectura/continuidad interna restringida según fundamentos; no reset de reloj o lease |
| CAPACITY_EXCEEDED | No ampliar cupo desde cliente; conservar operaciones previas |
| FILE_HASH_MISMATCH | Mantener fuente/temporal para diagnóstico, reenvío controlado; no confirmar archivo |
| TEMPORARY_UNAVAILABLE | Backoff y consulta/replay exacto, UI incierta; no inferir impago |
| INTERVENTION_REQUIRED | Cuarentena auditada y resolución humana autorizada; jamás descartar silenciosamente |

Los estados HTTP se adaptarán conservando semántica de los endpoints existentes: errores de autenticación/permiso, validación, conflicto y disponibilidad no se convierten en éxito200. El mensaje público no muestra PII, credenciales o stacktrace.

## Estados visibles para el usuario

| Etiqueta | Criterio | Próxima transición |
| --- | --- | --- |
| Sincronizado | Hecho aplicado contiguamente y adjuntos requeridos con ACK verificable | Nuevo hecho genera pendiente; nunca cambia el pago por sí mismo |
| Pendiente de sincronización | Commit local con Outbox/archivo pendiente | Worker activo→sincronizando; mantener recibo local |
| Sin conexión | Transporte Cloud o LAN caído, indicar cuál | Reconexión→consultar fronteras y reanudar; no ocultar cola |
| Sincronizando | Envío/verificación actual | ACK→sincronizado o error/conflicto |
| Error de sincronización | Fallo recuperable, mostrar motivo seguro y próximo reintento | Reintento exacto; escalar si persiste |
| Conflicto pendiente | Revisión/origen/esquema/hash/dependencia no resolubles automáticamente | Recuperación autorizada o intervención; conservar evidencia |
| Intervención requerida | Riesgo de integridad/clave/autoridad/restore o error no recuperable | Acción humana auditada; no botón de “descartar pago” |

Separar salud de conexión y estado de cada operación: puede haber un pago confirmado localmente y pendiente de Cloud. Una desconexión no elimina recibos anteriores. En C sin servicio Cloud contratado mostrar “Cloud opcional desactivado/no aplica”, no fingir que hay una sincronización ni marcar un error de suscripción.

## Verificación de 6-A1 y límites

El script de diseño usa únicamente Node integrado y lee estos archivos. Comprueba keywords locales soportados, shapes cerrados, fechas/UUID/decimales/counters, hashes de vectores, coherencia de importe/cambio/propina/caja, revisiones/origen/ACK/archivo y mutaciones negativas. No es un validador general de JSON Schema, ni prueba firmas/JWS, transacciones, concurrencia, red, reinicios, TLS o interoperabilidad PHP/Node. Esas son pruebas de aceptación futuras, no capacidades implementadas.

No se ejecutan SQL, migraciones, suites completas, compilaciones, servicios ni descargas de motores. Los resultados finales y el punto de autorización se registran en PROJECT_STATE/HANDOFF. Conservar cualquier evidencia negativa; no presentar un escenario sintético como dato de Louis Pizza o licencia emitida.

Resultado6-A1: **42 comprobaciones aisladas aprobadas**,8tipos de vector, shapes cerrados, relaciones/hash/importe/cambio/propina/caja/origen/ACK/archivo y casos negativos. También se verifican referencias locales y cercos Markdown de la documentación. No se afirma validación criptográfica, compatibilidad de motores, rendimiento ni invariantes ejecutadas en la base operativa.

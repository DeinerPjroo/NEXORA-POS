# 6-A1 · fundamentos consolidados

Referencia: **0.41.0, 17 diciembre 2026**. Orientación general aprobada por el propietario; este incremento autoriza especificaciones y comprobaciones aisladas, no instalación ni implementación de Desktop/Mobile/Sync/Print, motores o licencias permanentes. Se reutilizan [arquitectura](PHASE6_ARCHITECTURE.md), [roadmap](PHASE6_ROADMAP.md) y [cierre Cloud](CLOUD_STABILIZATION.md). Las duraciones, presupuestos y modalidades futuras aquí descritos no modifican ningún contrato vigente.

## Modalidades dentro del mismo núcleo

| Modalidad | Autoridad operativa | Clientes y conectividad | Alcance comercial propuesto | Caída de Internet |
| --- | --- | --- | --- | --- |
| A · Nexora Web | Laravel en infraestructura Cloud | Navegadores compatibles; Desktop podría ser cliente, sin instalación local obligatoria | Suscripción/cobertura actual y permisos empresariales separados | Sin servidor local no hay nuevos compromisos financieros offline; solo borradores/caché autorizados, claramente pendientes |
| B · Local + Cloud | Un Laravel local por sucursal | LAN/WiFi para Terminal, KDS, móviles y Print; Sync saliente cuando hay Internet | Derechos Cloud y autorización offline firmada con ventana explícita | LAN continúa mientras sea válida la autorización; Cloud muestra último estado recibido y desfase |
| C · Local permanente futura | Un Laravel local por sucursal | Operación local; servicios Cloud opcionales | Compra de versión/módulos/cupos definidos; soporte, actualizaciones y Cloud contratables por separado | La pérdida de conectividad o el fin de un servicio opcional no extinguen las funciones permanentes adquiridas |

No existen tres motores financieros. El modo selecciona la ubicación del escritor y las fuentes verificadas de políticas. La evaluación Electron/Tauri, React/TypeScript, Laravel, React Native/Expo y SQL LTS ya aprobada se mantiene; ninguna tecnología fue instalada.

C es una propuesta, no un producto disponible ni un motor perpetuo implementado. Debe distinguirse un **derecho adquirido sin vencimiento periódico** de una **autorización offline temporal de suscripción**. No imponer a C una renovación mensual encubierta mediante el manifiesto de B. Activación inicial online o intercambio manual de desafío/respuesta firmada, recuperación de equipo y transferibilidad requieren definición comercial y técnica posterior.

En A, “sin Internet” no significa “licencia vencida”. En B, “con LAN” no significa “con Cloud”. Un teléfono sin LAN no obtiene autoridad financiera aunque conserve una pantalla o un manifiesto.

## Registro de autoridad

Notación de la matriz:

- **S**: plataforma Nexora Cloud (guard propio), autoridad comercial; nunca permiso operativo implícito.
- **E**: escritor empresarial de directorio/configuración. A: Admin empresarial Cloud. B: Admin empresarial Cloud por defecto. C: Admin local. Cambiarlo exige handoff explícito; no dos publicadores simultáneos.
- **W**: escritor operativo de sucursal. A: Laravel Cloud; B/C: Laravel local propietario de esa sucursal y época. Un escritorio/móvil solo remite comandos.
- **R**: usuarios autorizados por empresa/sucursal/módulo/acción; **RC**: réplica Cloud autorizada con checkpoint visible; **RL**: caché mínima autorizada local.
- **D→W**: publicación/versiones del directorio hacia sucursal; **W→RC**: hechos y proyecciones. En A es transporte interno, no una doble operación; en C solo ocurre si se contrata/habilita Cloud.
- **rev**: revisión de recurso; **ver**: versión inmutable; **cp**: secuencia/checkpoint. Siempre con UUID, tenant y propietario de escritura. Los permisos no se derivan de la licencia.

| Recurso | Escritura | Lectura | Dirección | Dependencias | Versión | Conflicto y recuperación | Restricción offline |
| --- | --- | --- | --- | --- | --- | --- | --- |
| Empresas | S: identidad comercial; E: perfil propio | S: resumen autorizado; R: perfil | S/E→W | Tenant, grant comercial | rev de perfil/contrato | Revisión esperada, historial y corrección autorizada | No crear otra empresa comercial a partir de caché |
| Sucursales | S/E según permisos y capacidad; W solo metadatos delegados | R por alcance; S resumen | D→W; actividad W→RC | Empresa, cupo y configuración inicial | rev + epoch | Bloquear desactivación con obligaciones; handoff sin duplicar sede | Alta/expansión global requiere autoridad y cupo reservado |
| Usuarios | E; W puede imponer denegación local adicional | R mínimo; nunca hashes en APIs | D→W; revocación local→E | Empresa, rol, MFA/sesión | security_version + rev | Revocación no se revierte por snapshot antiguo; recuperaciones auditadas | B no crea grants globales offline; C administra dentro de la licencia |
| Roles y permisos | E; denegación local solo reduce | Actor propio y gestores autorizados | D→W | Catálogo cerrado de permisos | policy/security rev | Intersección con delegación, sin unión automática de privilegios | Nuevas facultades requieren publicador autorizado |
| Licencias | S/emisor autorizado, incluso activación manual futura C | R de condiciones efectivas | S→W | Contrato/grant, instalación, época | grant/policy rev | Firma/nonce/versiones; conservar historia, no regenerar licencia desde backup | B usa lease finito; C derecho permanente distinto, no heartbeat mensual obligatorio |
| Planes | S | S privado; público solo catálogo autorizado | S→condiciones congeladas | Registro/versiones Cloud | ver contractual | Editar catálogo no reescribe contratos | Caché no permite crear/modificar planes |
| Catálogo | E | R y catálogo público autorizado aparte | D→W | Empresa, módulos | ver publicada | Publicación por revisión; borrador no cambia venta histórica | B conserva última versión; propuesta local no publica globalmente |
| Productos | E | R sin costos no autorizados | D→W | Catálogo, categorías | rev/ver | Conflicto explícito; snapshots conservados | No vender producto desconocido ni permitirlo por DTO cliente |
| Precios | E | R/contexto permitido | D→W | Producto/variante/sucursal/canal/impuestos | ver + vigencia | No revalorizar pedidos/ventas anteriores; renovar cotización explícitamente | Usar snapshot local aceptado; cambio remoto no aplica retroactivamente |
| Recetas | E | R con permisos de recetas/costos | D→W; consumos W→RC | Producto/variante, insumos/subrecetas | ver fijada | No reinterpretar consumos por receta nueva; corrección trazable | Solo recetas aceptadas; borrador no modifica stock |
| Mesas | W | R local; RC si habilitado | W→RC | Salón, sucursal, atención | rev | Un dueño de atención; lock/revisión, liberar según obligaciones reales | LAN puede operar; teléfono sin LAN no confirma ocupación |
| Pedidos | W | R y RC por permisos | W→RC | Atención/canal, precios y actor | rev + contexto comercial | UUID/revisión, conservar borrador perdedor; nunca fusionar importes a ciegas | Confirmación exige recibo W, no pantalla optimista |
| Comandas | W/estación mediante servicio actual | R KDS/mesero | W→KDS y RC | Pedido/líneas/destino | rev/eventos | Solo adiciones; corrección/cancelación explícita, no reenvío de todo | LAN funciona; estado desconectado visible |
| Ventas | W | R y RC autorizados | W→RC | Pedido, cálculo/impuesto/canal | ver cálculo + rev | Hecho confirmado no es orden nueva; compensación por servicio existente | Sin servidor no confirmar venta |
| Pagos/abonos/mixtos | W | R financiero y RC | W→RC | Venta/cuenta, caja, método/verificación | rev + recibo | Un cobro por UUID; rechazar saldo cambiado, sin LWW | Manual local bajo política; sin confirmación bancaria inventada |
| Devoluciones | W | R autorizado/RC | W→RC | Pago original, saldo devolvible, método/custodia | rev/evento | No superar pago/propina originales; no reabrir deuda por Sync | Solo obligación y permiso verificables; no devolución desde caché personal |
| Caja | W | R/RC por sucursal | W→RC | Registro, sesión, moneda y fuentes | rev/ledger | Una sesión y movimiento por operación; arqueo distinto de esperado | Cajas de continuidad siguen restringidas, no nuevos ingresos manuales generales |
| Inventario | W de la sucursal | R y RC | W→RC | Insumo/unidad/lote/receta/consumo | rev/ledger | No sumar snapshots; FEFO y compensaciones actuales, recepción única | Nada de transferencias intersede definitivas a ciegas |
| Compras | W; maestro de condiciones E | R y RC | W→RC | Proveedor, recepción, cuenta por pagar | rev/documento | No duplicar recepción/consumo/deuda por reintento | Proveedor/configuración deben ser conocidos y autorizados |
| Proveedores | E | R con permiso | D→W | Empresa/directorio | rev | Edición del publicador; propuesta de otro nodo espera aceptación | B puede preparar propuesta; no inventar contraparte global |
| Clientes | W propietario del UUID; E coordina vistas/merge | R mínimo por alcance; RC autorizado | W→RC; propuestas E→W | Consentimiento/directorio y pedidos | rev + origen | Igual teléfono no fusiona personas, puntos o ventas; merge manual trazable | Alta local permitida por política; editar cliente de otro escritor queda pendiente |
| Reservas | W de la sucursal | R y RC | W→RC | Mesa/horario/cliente | rev | Un servidor valida disponibilidad; otra réplica solo propone | Dispositivo aislado no garantiza reserva |
| Empleados | E; W asistencia/actividad propia | R mínimo/gestores | D→W; actividad W→RC | Mismo User/actor y rol actual, turnos | security rev + eventos | No duplicar cuenta User al sincronizar empleado; hechos no conceden rol | C/B solo accesos ya delegados; asistencia conserva obligaciones previas |
| Comprobantes | W registra archivo/vínculo; verificador autorizado decide | R por permiso y origen | W→RC con ACK de archivo | Pago/solicitud, hash, cupo y política | hash/vínculo/evento | Foto recibida no aprueba pago; corrupción a cuarentena, original retenido | Cola de fotos no equivale a pago confirmado |
| Studio | E para plantilla común; W para publicación de sucursal explícitamente asignada | R/runtime publicado | Publicación→W; versión aceptada→RC | Superficie/registro cerrado y permisos | ver borrador/publicada | Un publicador por recurso; reintento exacto, preview no publica | Usar diseño publicado; editar exige derecho y publicador vigente |
| Informes | No escriben negocio; exportador autorizado crea artefacto | R en W o RC con desfase | W→RC/checkpoints | Ledger/catálogos/moneda/cobertura | cp/as_of + filtros | No sumar dos copias del mismo origen; recalcular proyección verificable | Mostrar cobertura temporal; exportación no acredita banco ni cierre consolidado |

Configuraciones B que necesiten edición local deben delegar un **recurso/namespace** al escritor local, no habilitar una segunda copia editable del mismo recurso. La delegación y su retirada tienen revisión/época y se sincronizan como decisiones del publicador. C puede operar sin contratar almacenamiento Cloud: no se replican PII o adjuntos por defecto. La identidad de plataforma y su facturación SaaS nunca migran a una caja local.

## Invariantes financieras obligatorias

Estas reglas prolongan el dominio existente, no lo sustituyen:

1. `Money`, BCMath y DECIMAL conservan escala de dinero4 y límite `999999999999999.9999`; impuestos/reparto siguen su versión histórica. Cantidades de insumos/conversiones preservan sus escalas y unidades propias, no se redondean a dinero4. JSON transmite decimales como cadenas, sin float.
2. Recibo de comando, operación, auditoría y futuro Outbox comparten transacción/lock del dominio. Si falla, ninguno queda como confirmado. No enviar dinero/comanda antes del commit.
3. Identidad de comando = tenant/origen/actor/acción/UUID/hash. Mismo UUID y DTO devuelve el recibo; otro contenido es conflicto, nunca otro cobro. Se mantienen autorización y revisión antes de operar.
4. `SaleBalance` distingue total, pagos brutos, devuelto y neto. Para venta no cerrada como refunded, deuda = total − pagos brutos; una devolución no repone deuda ni cupo de propina. Conservar cancelación de saldo y estado refunded según el servicio actual.
5. Cada abono/línea de pago es positivo y está dentro de saldo/reserva de verificación/cuenta. Mixtos se comprometen según la transacción existente; no aceptar mitad de un lote y fingir éxito total.
6. Efectivo recibido − importe aplicado = cambio. Caja ingresa el importe aplicado, no el recibido bruto; un método no efectivo no crea efectivo esperado. Moneda/sucursal/caja/revisión y fuente permanecen compatibles.
7. Propina explícita entre0 y el importe del movimiento; principal y propina no exceden sus disponibilidades originales. Legado sin desglose permanece desconocido: no inventar asignaciones para sincronizar.
8. Devoluciones apuntan a pagos originales y no exceden remanente/propina. Mantener referencia, método, efectivo/custodia, actor y motivo; no borrar/recrear el pago.
9. Caja conserva esperado/base/movimientos y arqueo declarado separados. No mezclar documentos/pagos de SaaS con ventas o cierres del restaurante.
10. Pagos a proveedor y recuperación mantienen el documento, su remanente y el pago original. La recepción de compra no se vuelve a ejecutar por replicar el pago.
11. Recaudo del domiciliario, fondo de cambio, devolución al cliente y rendición son movimientos distintos. Rendir custodia no crea otra venta/pago; una recuperación no autoriza anticipo nuevo.
12. Consumo de inventario identifica operación/línea/receta/lote y compensación. Replay no descuenta otra vez; evitar negativos según las reglas vigentes y no aceptar una suma de stocks replicados.
13. Sync transporta hechos confirmados, no solicitudes de cobro que se ejecutan de nuevo. Una proyección no llama a RecordPayments/RecordRefunds para “reconstruir” dinero.
14. Fecha de operación, registro real, recepción y aprobación se preservan por separado. Un evento tardío no se fecha artificialmente como actual ni modifica el reloj del SO.
15. Tras restaurar, verificar Inbox/Outbox/recibos/época/checkpoints antes de habilitar escrituras. Un backup viejo no puede reutilizar secuencias o mostrar como nueva una operación ya confirmada. Si faltan operaciones no recuperables, intervención y conciliación explícitas; no declarar pérdida cero.

Fuentes internas revisadas: `Operations/IdempotentOperation.php`, `Operations/Money.php`, `Sales/SaleBalance.php`, `RecordPayments.php`, `RecordRefunds.php`, `TipAllocation.php`, `CashLedger.php`; proveedores/custodia continúan por sus servicios actuales. No se modificó ninguno.

## Política offline propuesta, sin duración predeterminada

La selección sería una capacidad comercial configurada en Cloud con revisión, motivo y publicación; **no está implementada ni aplicada**. Un permiso de módulo no concede un permiso de usuario. La ventana no se renueva por abrir Desktop, reiniciar Windows, reescribir un archivo o repetir un manifiesto.

Registro de política futuro, con esquema cerrado y permisos específicos todavía no creados:

| Campo conceptual | Regla |
| --- | --- |
| `commercial_mode`, `contract_revision`, `policy_revision` | Web/Local+Cloud/permanente futura y condiciones de origen explícitas; no deducir modalidad de un precio |
| `offline_window_seconds` | B:86400/259200/604800/1296000/2592000 u otra duración expresamente aprobada; sin default. A:no escritura offline. C:separar derecho permanente de servicios temporales |
| `tenant_id`, `branch_id`, `installation_id`, `authority_epoch` | Una asignación de autoridad; no copiar la política de otra sede |
| `not_before`, `not_after`, `issuer_key_id`, `manifest_id` | Lease B firmado con vigencia acotada por cobertura/gracia aprobada, nonce/época/revisión; reemisión auditada sin replay que extienda plazo |
| `permission_snapshot_hash`, `security_revision` | Directorio/roles delegados firmados aparte y vinculados por hash/revisión; hash sin snapshot válido no concede accesos |
| `reserved_capacities`, `allocation_revision` | Presupuestos definidos/ilimitados/no incluidos separados y respaldados por el derecho efectivo. Nunca interpretar null como ilimitado |
| `continuity_profile`, `clock_assurance` | Acciones previas admitidas por contexto interno y política de tiempo/fallo; sin flag de bypass en request |
| `permanent_software_grant`, `optional_service_terms` | Solo C futura: versión/módulos/cupos adquiridos separados de Cloud/soporte/actualizaciones, sin fecha mensual implícita para el software adquirido |

Publicar exigiría actor Cloud autorizado, motivo, confirmación, revisión/UUID y auditoría; validar contrato/cupos vigentes antes de emitir cada manifiesto. No se añadirían campos libres al CMS comercial ni se permitiría configurar firmas/secretos por textos públicos. El backend local intersectaría esa política con permisos actuales y denegaciones locales, conservando sus snapshots para explicar cada operación.

| Ventana a evaluar para B | Exposición adicional | Condición antes de comercializarla |
| --- | --- | --- |
| 24h | Revocaciones diferidas y backlog de una jornada | Reloj confiable, clave/instalación, respaldo local y cupos reservados |
| 72h | Varias jornadas sin política nueva | Prueba de cierres múltiples, espacio/adjuntos y recuperación de cola |
| 7d | Cambios de empleados/precios y stock más distantes | Métricas de desfase, políticas de publicación y volumen/restore verificados |
| 15d | Mayor riesgo de clave comprometida o capacidad ocupada | Aceptación comercial explícita, retención/recuperación/tiempo seguro demostrados |
| 30d | Exposición prolongada de revocación e información local | Evaluación específica del cliente; no habilitar por defecto ni asumir revocación remota inmediata |
| Otra duración | Riesgo depende del contrato | Duración máxima firmada y justificable, pruebas equivalentes; nunca ventana inferida de un precio |

A no adquiere escritura offline por cachear estos valores. C utiliza un grant permanente separado; las ventanas de servicios Cloud opcionales no limitan automáticamente la licencia adquirida. El ejemplo técnico de24h es sintético y **no es una decisión comercial**.

Para B: el lease no excede la cobertura/gracia explícitamente autorizadas en su instantánea. Renovación, gracia contractual y permiso offline son decisiones distintas. La revocación desconocida por desconexión es una limitación real; al reconectar se aplica la política nueva sin borrar hechos anteriores.

| Condición | Respuesta propuesta |
| --- | --- |
| Internet perdido, LAN/servidor disponibles | Continuar según lease/política; etiquetar Cloud desconectado, no “cliente incumplido” |
| LAN perdida en un dispositivo | Borrador o resultado incierto consultable por UUID; sin pagos/mesa confirmados en caché |
| Servidor local caído | Detener nuevos compromisos; diagnóstico/recuperación, sin failover financiero automático a Cloud |
| Suscripción vencida conocida | Aplicar condiciones efectivas y gracia explícita; historial/obligaciones previas conservados |
| Autorización offline vencida | `completion_only` interno para recursos previos probados, o lectura; no nuevas ventas/expansión/caja manual general |
| Suspensión comercial conocida | Preservar controles vigentes de CompanyAccess, no confundir con corte de red ni permitir una bandera cliente de bypass |
| Dispositivo revocado localmente | Invalidar inmediatamente sus sesiones/credenciales locales |
| Revocación remota aún desconocida | Ventana de riesgo acotada; no afirmar que llega sin conectividad |
| Licencia C y servicio Cloud opcional vencido | Mantener funciones permanentes adquiridas y operación local autorizada; bloquear solo el servicio opcional correspondiente |

`completion_only` es una decisión del dominio basada en obligación/recurso/importe/moneda/sucursal/actor y contexto comercial anterior, no un parámetro libre de request. Reutilizar CashCompletion para cuenta/pago/proveedor/custodia concreto. No permitir añadir productos nuevos a una cuenta antigua para eludir licencia; devoluciones, rendiciones y cierres deben respetar los límites actuales. Nuevas recepciones o compromisos financieros no se consideran automáticamente obligaciones previas por tener un borrador.

Tiempo seguro: guardar ancla UTC firmada, versión/época y evidencia monotónica protegida. Tras reboot/snapshot sin tiempo confiable no se puede demostrar cuánto tiempo apagado transcurrió: B requiere revalidación o entra en lectura/continuidad restringida. No resetear el plazo. C no pierde un derecho permanente solo por no renovar un reloj Cloud; mantiene controles de integridad/identidad y separa servicios temporales.

Clonación: vincular grant a clave no exportable de instalación donde exista soporte, detectar epoch/nonce antiguos y presupuestos duplicados. Un manifiesto copiado no basta sin prueba de clave. Con administrador del SO, VM clonada o clave robada no hay anticopia absoluta: cuarentena, recuperación con propietario y riesgo documentado. Cambiar equipo requiere desactivación verificable/fencing; si el equipo perdido puede seguir indefinidamente offline, no prometer revocación instantánea ni transferir automáticamente una licencia C.

## Seguridad y amenazas

| Activo/frontera | Amenaza | Controles previstos y prueba de aceptación | Riesgo residual |
| --- | --- | --- | --- |
| Servidor local/SQL | Robo/admin SO, manipular ledger o restaurar copia vieja | ACL/cifrado, cuenta servicio mínima, claves separadas, anclas y revisión de restore/fencing | Administrador total puede alterar software; detectar/conciliar, no prometer invulnerabilidad |
| Desktop/IPC | XSS con acceso a archivos o shell | Sandbox/contextIsolation, IPC cerrado y emisor/origen; probar navegación/argumentos maliciosos | Requiere actualización firmada del runtime |
| Mobile | Equipo perdido, caché/credenciales extraídas | Almacén seguro, datos mínimos, bloqueo, tokens/cupos/versiones, borrado autorizado | Revocación remota depende de red |
| Sync | Replay, firma falsa, evento de otro tenant | Identidad TLS, origen/epoch fijados, firma tipada, Inbox único, esquema/hash y auditoría | Cola de clave comprometida requiere revisión, no aceptación por fecha declarada |
| LAN | Servidor falso, MITM o DNS manipulado | HTTPS/WSS, certificado y pairing de un uso/huella; no desactivar TLS/CSRF | Certificado/cámara deben validarse en equipos reales |
| Impresoras/Print | SSRF, bytes arbitrarios, repetición de cajón | Destinos permitidos, documento cerrado/snapshot, cola/permiso y reimpresión explícita | ACK de transporte no prueba papel; incierto visible |
| Dispositivo registrado | Copiar token o aceptar actor declarado | Clave/cookie por dispositivo, sesión actual, rama permitida y hash de DTO | No guardar claves privadas en JS público/localStorage |
| Lease/cupos | Reloj atrasado, manifiesto viejo, crear terminales en dos nodos | Rev/nonce/epoch, clave/tiempo confiables, presupuesto reservado por sucursal y contadores | Offline prolongado aumenta exposición; no cupo global ilimitado implícito |
| Roles locales | Alterar DB para escalar privilegios | Delegación firmada, validación backend/intersección, denegación local monotónica | Integridad del host es requisito de confianza |
| Archivos privados | URL pública, imagen maliciosa, archivo corrupto | Servicios actuales de saneado, auth/PII mínima, hash/bytes, límites y descarga privada | Permisos y almacenamiento físico siguen siendo responsabilidad de despliegue |
| Backup/restore | Pérdida de clave, clon activo, backup incompleto | Cifrado/clave de recuperación separada, manifiesto y ensayo en host distinto, epoch/fencing | RPO no es cero si desaparece todo lo no respaldado/sincronizado |
| Actualizaciones | Paquete adulterado o rollback inseguro | Firma/canal, hash, mínimo de protocolo, backup y migración expand/contract | Firmante comprometido requiere rotación y distribución de confianza |
| Sucursales/empresas | Confundir IDs locales o copiar PII ajena | UUID/mapeo aditivo, scopes, pruebas cruzadas, réplica mínima autorizada | Un dueño de empresa no se vuelve usuario Cloud |
| Cuenta Cloud privilegiada | Password robado o sesión vieja | CSRF/sesiones/versiones actuales; plan MFA Cloud previo a producción | MFA Cloud aún NO implementado |

Gestión de claves: emisor comercial y actualizaciones separados de instalación/archivo. Clave privada Cloud no se envía a sucursal; claves de actor/archivo nunca se incluyen en eventos. Rotación mediante raíz confiable y `kid`/versión; algoritmo de firma permitido se fija, no se acepta `none` ni una clave/algoritmo aportados por el mensaje como autoridad. Recuperación de datos cifrados en otro equipo requiere clave de recuperación independiente de DPAPI, no solo copiar el disco.

El login local requiere aprovisionar credenciales de negocio autorizadas para esa sede o realizar enrolamiento local confirmado; no basta el nombre de usuario cacheado. El diseño de6-B3 debe resolver ese aprovisionamiento por canal específico autenticado/cifrado y clave de instalación, con revisión de seguridad/MFA, minimización y recuperación. Nunca contraseñas en claro, hashes/secretos en eventos generales, copia de APP_KEY Cloud o replicación de cuentas CloudUser. No se modifica ahora el almacén de credenciales existente ni se declara implementado ese canal.

MFA Cloud pendiente: registrar tarea **6-SEC-CLOUD-MFA** como bloqueo de producción, no como implementada ni como requisito para instalar un laboratorio SQL aislado. Reutilizar primitivas TOTP/cifrado/hash/auditoría del MFA empresarial mediante una abstracción tipada, conservando CloudUser/guard/sesión/tablas propios. Alta con contraseña actual+prueba de factor; secretos cifrados, recuperación de un uso con hashes, challenge temporal/rate limits, rechazo de replay, incremento de seguridad y revocación de sesiones/grants de soporte al cambiar credenciales. Verificar explícitamente que MFA empresarial nunca autentique Cloud ni viceversa. Migración/adaptación solo en incremento autorizado posterior.

## Identidad y UX

Azul oficial **#1769CB**, tokens/componentes Terminal y diseños publicados de Studio. Desktop reutiliza la UI y sus permisos, no otro estilo. Mobile adapta navegación/tamaño táctil y densidad por perfil sin duplicar cálculos. Mostrar separadamente: confirmación financiera local, salud de LAN/Cloud, cola y estado de comprobantes. “Sincronizado” no equivale a “pagado”, “foto enviada” no equivale a “transferencia aprobada”. Las siete etiquetas de Sync y las reglas de actualización están en [el contrato](PHASE6_A1_PROTOCOL.md).

## Presupuestos preliminares de laboratorio

No son mínimos comerciales ni capacidades medidas. Se ajustarán con el mismo dataset, SO y hardware en6-A2/A4 y pruebas posteriores.

| Perfil | Hipótesis de clientes/carga | Host local inicial para evaluar | Red/continuidad |
| --- | --- | --- | --- |
| Pequeño | 1caja+1KDS+2móviles; 300pedidos/día sintéticos | 4hilos CPU,8GiB RAM,SSD256GB; presupuesto backend/SQL/worker≤4GiB privados | Ethernet servidor/caja, AP dedicado, UPS para apagado limpio |
| Mediano | 3cajas+2KDS+6móviles;1500/día | 6núcleos,16GiB RAM,SSD512GB; presupuesto servicios≤8GiB | Ethernet gigabit, cobertura WiFi medida, UPS y destino de backup independiente |
| Grande | 6cajas+4KDS+20móviles;5000/día | 8núcleos,32GiB RAM,SSD1TB; presupuesto servicios≤16GiB | Segmentación/AP por cobertura, colas por estación, UPS y recuperación ensayada |
| Cadena | Perfil por sede; piloto agregado de5sedes | Sin SQL local compartido entre sedes; Cloud se dimensiona por ingestión y reportes | Cada sede autónoma, identificadores/épocas propios y ancho de banda de backlog medido |

Modelo reproducible, no medición: por pedido asumir64KiB de negocio+índices,16KiB de evento,0,3comprobantes de300KiB. Para `d` pedidos/día: crecimiento DB≈64d/1024MiB; archivos≈90d/1024MiB; Sync≈106d/1024MiB antes de sobrecarga/reintentos; Outbox retenido agrega16d/1024MiB por día pendiente. A300/1500/5000 corresponden DB18,75/93,75/312,5MiB y archivos26,37/131,84/439,45MiB diarios. Medir líneas/stock/auditoría reales; no asumir compresión ni retención ilimitada sin espacio.

Reservar espacio para crecimiento, Outbox, temporales, snapshot SQL y archivos íntegros más margen. Número/tamaño de backups dependen de retención; una copia completa sin compresión incluye DB+archivos+colas/manifiestos, no solo ventas. La velocidad de vaciado debe superar la generación normal para recuperar backlog; no anunciar “tiempo real” cuando el enlace no alcanza.

Objetivos iniciales a aceptar/ajustar antes del PoC: Desktop frío≤8s/caliente≤3s, árbol de procesos≤700MiB de memoria privada; lecturas LAN P95≤300ms y comandos P95≤750ms/P99≤1500ms con1/5/10terminales. Medir latencia extremo a extremo hasta recibo durable, no solo animación; excluir impresora/banco y reportar por separado. Registrar throughput, cola, errores, CPU/IO y memoria privada de todo el árbol, misma carga compilada sin HMR. Son objetivos de laboratorio, no resultados.

RTO propuesto≤30min con repuesto/copia/claves disponibles; RPO objetivo≤15min solo con respaldo/journal externo local funcionando y restore validado. Caída de proceso con disco íntegro exige conservar commits durables; pérdida de host sin copias recientes puede perder pendientes. No prometer esos objetivos a clientes antes de6-F1. No escribir ni borrar bases para medirlos en6-A1.

## Próximos incrementos y decisiones pendientes

- **6-A2 propuesto**: MariaDB11.4 LTS Community, último parche oficial soportado al autorizar, binario portátil Windows en carpeta NUEVA y puerto3322 si entonces está libre. MySQL LTS queda como alternativa, no descarga automática. La [política oficial](https://mariadb.org/about/#maintenance-policy) lista mantenimiento Community11.4 hasta29mayo2029; revalidar fecha/artefacto/SHA al ejecutar. No actualizar10.4 ni cambiar3318/3321.
- Protocolo A2: aprobación expresa → preflight identidad/puertos/espacio → descarga oficial/checksum/firma disponible → inicialización vacía+auth propia → arranque/parada/reinicio/persistencia → migraciones normales en esquemas NUEVOS → FK/JSON/CHECK/DECIMAL/transacciones/locks/consultas Laravel → backup/restore de fixtures en otra base nueva → informe/diferencias. No copiar datadir ni Louis, no fresh/wipe/drop ni servicios/PATH globales.
- A2 reserva: archivo+expansión+datadir/fixtures+backup/restore+margen25% y al menos2GiB de reserva; si no cabe, detener sin borrar archivos históricos. 13,89GiB observados al cierre documental17dic2026 no garantizan espacio futuro. La instancia de evaluación no se vuelve motor de pruebas habitual: 3321 y sus guardas siguen vigentes hasta decisión posterior explícita.
- **6-A3 preparado**: diseño/migración aditiva y mapas UUID en sandbox después de A2; conservar claves numéricas, relaciones, hashes de filas históricas y compatibilidad de APIs. No ejecutarlo ahora ni renumerar datos.
- **6-A4 preparado**: A1 aprobado, entorno/hardware de laboratorio autorizados y presupuesto fijado; mismas pantallas/dataset/driver para Electron y Tauri. Medir arranque/memoria/render/IPC/impresión y recuperación, no elegir por popularidad. No instalar paquetes ahora.

Decisiones comerciales aún pendientes: duraciones offline por modalidad, política de gracia/continuidad, derechos exactos de versión permanente/actualizaciones/soporte, transferencia de licencia C con equipo perdido, cupos reservados, retención/costos Cloud y objetivos de recuperación. Este documento ofrece opciones, no aplica ninguna. No hace falta bloquear la documentación o A2 técnico por elegir hoy una duración definitiva.

### Secuencia concreta de aceptación para6-A2, todavía no autorizada

| Paso futuro | Evidencia para aprobar | Condición de detención |
| --- | --- | --- |
| Identidad/preflight | Puerto candidato libre, paths nuevos, espacio calculado, instancias protegidas identificadas; PHP actual sin modificar | Conflicto/espacio insuficiente; no detener otro servidor ni limpiar históricos |
| Artefacto | Edición/parche Windowsx64 oficial disponible, fuente+checksum y firma cuando exista, hash calculado coincidente | Binario de terceros, dependencia global no autorizada o checksum discrepante |
| Inicialización | Datadir vacío propio, credenciales nuevas, configuración127.0.0.1 y recovery0 | Necesidad de copiar internals de3318/3320/3321, skip-grants o force_recovery |
| Ciclo de motor | Inicio, autenticación válida y clave errónea rechazada; apagado limpio/reinicio con conteos y dato persistente | Crash/corrupción: preservar instancia y diagnóstico, no reinicios repetidos ni reparación de fuentes |
| Laravel/migraciones | Configuración solo del proceso evaluador; migraciones normales en esquema nuevo, índices/FK/CHECK esperados | Cualquier intento de conexión de pruebas a3318 o cambio de `.env`/guardas habituales |
| Compatibilidad dirigida | DECIMAL/BCMath, JSON/casts/extracción de auditoría/columnas generadas, collations y consultas actuales | Diferencia semántica no explicada; no alterar expectativas para ocultarla |
| Transacciones/aislamiento | Commit/rollback/savepoint, FK compuesta tenant, scopes y locks con dos procesos; UUID/replay/cupos/abonos exactos | Duplicación, huérfanos, sobrepago o fuga de empresa/sucursal |
| Backup/restore sintético | Snapshot lógico+hash restaurado en otro esquema NUEVO, CHECK/FK/conteos/importes/hash iguales | Restaurar sobre esquema previo, perder credenciales/archivo o discrepancia de datos |
| Cierre/evaluación | Logs/paths/versiones/diferencias y rollback por proceso propio documentados | No sustituir el motor3321 ni promover a principal; requerir decisión posterior |

El evaluador tendría identidad/allowlist separadas y nombres nuevos `nexora_eval_a2_*`, sin relajar la guarda normal que solo autoriza3321. Reutilizar fixtures/consultas existentes seleccionados, no correr suites completas por rutina. Conservar bases, binarios y diagnósticos de evaluación; revertir significa detener únicamente su proceso verificado y volver al flujo previo, no borrar datadirs. No se ha creado esa instancia, runner o excepción de pruebas.

## Cierre de 6-A1

Entregados matriz por recurso, contratos/versiones/errores, reglas de hechos/recibos, invariantes, políticas y amenazas, presupuestos y plan A2. El verificador aislado de ejemplos no usa BD/red ni implementa Sync/firmas; su alcance y resultados se registran en [PHASE6_A1_PROTOCOL.md](PHASE6_A1_PROTOCOL.md). No se ejecutan suites generales ni builds para esta entrega arquitectónica.

**Detener tras6-A1 y presentar A2 para aprobación**, conforme al apartado15 del adjunto del usuario. La aprobación general de orientación no autoriza motores, aplicaciones, servicios, licencias perpetuas ni cambios de infraestructura.

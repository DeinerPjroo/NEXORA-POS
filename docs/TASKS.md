# Tareas y criterios de aceptación

Estado inicial contrastado con código local y origin/main: a487f235649d2a7cf769b317a66229e8beabdd6a, versión 0.5.0. Árbol limpio. No hay avances posteriores a esa referencia al iniciar esta continuación.

Protocolo vigente: modo rápido según AGENTS.md. Código funcional y cambios agrupados por módulo; solo pruebas indispensables por impacto, especial cuidado financiero/seguridad/tenant. Sin suites completas, Playwright o capturas rutinarias; auditorías y perfeccionamiento se posponen a estabilización. Continuidad breve, sin nuevos documentos por funcionalidad. Sustituye protocolos históricos contradictorios.

| ID | Estado | Capacidad y criterio de aceptación | Dependencias |
| --- | --- | --- | --- |
| TERMINAL-RELEASE-TABLE | COMPLETED | Estado Pagada todavía ocupada y Liberar mesa con confirmación de salida; cierre existente con permisos/deuda/revisión/UUID, sin liberar por cobrar. Build/TS/formato/Pint, backend2/75 y Chromium pago/cierre incierto/mesa Libre aprobados | PENDING-CHECKOUT-DIGITAL |
| PENDING-CHECKOUT-DIGITAL | COMPLETED | Saldos pendientes con cuentas/productos y pago en columnas, teclado/métodos táctiles, opciones compactas y acciones fijas; sin formulario administrativo extendido ni recibo anticipado. Build/TS/formato, Chromium de reapertura y pago completo y captura escritorio aprobados | PARTIAL-TABLE-CHECKOUT |
| PARTIAL-TABLE-CHECKOUT | COMPLETED | Conservar pedido/mesa tras cobro parcial, reanudar venta y pagar cuentas restantes sin duplicar; solo saldo0 finaliza. Backend2/69, MariaDB2/69, Chromium mesa/recarga/reanudación/pago final y build/TS/formato/Pint aprobados | DIGITAL-SPLIT-ACCOUNTS |
| DIGITAL-SPLIT-ACCOUNTS | COMPLETED | División inicial táctil2–20 y tarjetas seleccionables con importes del servidor; resets/permisos/UUID preservados. Build/TS/formato y Chromium dirigido1 aprobados: centavos, móvil, cuenta elegida y reintento sin duplicar dinero | INLINE-TERMINAL-CHECKOUT |
| INLINE-TERMINAL-CHECKOUT | COMPLETED | Cobro sin modal bajo barra POS, cuenta izquierda/pago derecha, menú conservado e inert, métricas y confirmación fijas. Build/TS/formato y Chromium dirigido3 aprobados; último ajuste de indicadores verificado con build/restringido1 y capturas claro/oscuro/móvil | DIGITAL-TERMINAL-CHECKOUT |
| DIGITAL-TERMINAL-CHECKOUT | COMPLETED | Cobro y recibo dentro de Terminal, tabla compacta/total visible/métodos reales táctiles/teclado/cambio; ajustes desplegables. Cierre protegido, reintento exacto sin duplicar pago y contexto actualizado. Build/TS/formato y cinco casos Chromium dirigidos cubiertos entre ejecuciones; claro/oscuro/móvil revisados. Sin backend ni suites generales | POS/mesas/cobros existentes |
| CONT-01 | COMPLETED | Documentos de continuidad, protocolo permanente y pruebas SQL sin DROP DATABASE; 82/591 en SQLite y MariaDB, esquema aislado conservado | Ninguna |
| 2.1-A | COMPLETED | Métodos configurables y cobro/devolución manual no efectivo. Backend 90/684 SQLite/MariaDB y 10 Playwright; migración aplicada, build/formato y capturas verificados | Ventas 0.5 |
| 2.1-B | COMPLETED | Abonos/mixtos, saldo e historial, devolución de importes realmente cobrados. Migración 000007 aplicada; 100/808 SQLite/MariaDB, 11 Playwright, build/formato y capturas correctos | 2.1-A |
| 2.1-C | COMPLETED | Porcentaje y propinas voluntarias con configuración/snapshot/consentimiento; migración 000008 aplicada, 108/891 SQLite/MariaDB, 12 Playwright y build/formato correctos | 2.1-B |
| 2.1-D1 | COMPLETED | Devoluciones parciales conectadas, límites acumulados y cierre de remanentes. Migración 000009 aplicada; 122/1097 SQLite/MariaDB, 13 Playwright, build/formato y capturas correctos | 2.1-B/C |
| 2.1-D2 | COMPLETED | División en partes iguales, FK/asignaciones/saldos y límites por parte/globales. Migración 000010 aplicada; 136/1260 SQLite/MariaDB, 14 Playwright y build/formato/capturas correctos | 2.1-D1 |
| 2.1-E | COMPLETED | Impuestos incluidos globales y varios por producto, snapshots/versiones y sin reinterpretar ventas anteriores; E1/E2 verificados | Catálogo y cálculo versionado |
| 2.1-E1 | COMPLETED | Impuesto incluido global conectado/versionado, sin doble adición y propina explícita. Migración 000011 aplicada; 144/1357 SQLite/MariaDB, 14 Playwright y build/formato/captura correctos | 2.1-D2 |
| 2.1-E2 | COMPLETED | Perfiles/asignación/snapshots y cálculo por líneas, versión 3/propina/centavos. Migración 000012 aplicada; 158/1526 SQLite/MariaDB, 15 Playwright, build/formato/captura y guardas correctos | 2.1-E1 y catálogo |
| 2.1-F | COMPLETED | Historial de pagos y revisión humana no efectiva conectados; estados nunca equivalentes a confirmación de proveedor. F1/F2 verificados | 2.1-B/D1/D2 |
| 2.1-F1 | COMPLETED | Historial conectado, filtros/zonas/netos y resumen de página/moneda; migración 000013 aplicada, 165/1645 SQLite/MariaDB, 16 Playwright (13.2 min), build/formato y capturas correctos | 2.1-E2 |
| 2.1-F2 | COMPLETED | Revisión manual conectada, permiso/historial/versiones/obsolescencia; migración 000014 aplicada, 175/1818 SQLite/MariaDB, 17 Playwright (10.4 min), build/formato y capturas correctos | 2.1-F1 |
| 2.2 | COMPLETED | Catálogo avanzado subdividido en A/B/C1/C2/D/E/F; criterios y dependencias en CATALOG_ADVANCED_PLAN.md | 2.1, catálogo actual |
| 2.2-A | COMPLETED | Subcategorías conectadas, padre/FK/revisión y disponibilidad heredada; migración 000015 aplicada, 182/1913 SQLite/MariaDB, 18 Playwright (11.5 min), build/formato y capturas correctos | 2.1-F2 |
| 2.2-B | COMPLETED | Grupos/opciones, selector/precio/snapshots y recibo conectados; migración 000016 aplicada, 197/2102 SQLite/MariaDB, 19 Playwright (14.7 min), recorrido UI ampliado, build/formato y capturas correctos; MODIFIERS.md | 2.2-A |
| 2.2-C1 | COMPLETED | Reglas/menú/preview/revisión de carrito/snapshots conectados. Migración 000017/DDL, 208/2286 SQLite/MariaDB y 20 Playwright en 16.9 minutos aprobados, build/formato/doctor/capturas correctos; CONTEXT_PRICES.md | 2.2-B |
| 2.2-C2 | COMPLETED | API/UI/reloj/zona/vigencia/guardia de zona y snapshots conectados. Migración 000018/DDL, 222/2475 SQLite/MariaDB, 21 Playwright en 22.4 minutos y recorrido final C2 en 2.4 minutos aprobados. Build/formato/doctor/capturas correctos; AVAILABILITY_SCHEDULES.md | 2.2-C1 |
| 2.2-D | COMPLETED | D1 fijo0.19 y D2 alternativas0.20 verificados y conectados; contratos FIXED_COMBOS.md y COMBO_CHOICES.md | 2.2-C2 |
| 2.2-D1 | COMPLETED | Composición/API/UI/carrito/preview/reparto/snapshots/recibo conectados. Migración 000019/DDL, 232/2652 SQLite/MariaDB y 22 Playwright en 20.7 minutos aprobados; build/formato/doctor/capturas correctos. FIXED_COMBOS.md | 2.2-C2 |
| 2.2-D2 | COMPLETED | Grupos/alternativas/API/UI/carrito/preview/snapshots/recibo conectados. Migración000020/DDL; 242/2885 SQLite/MariaDB y 23 Playwright en 18.3 minutos aprobados; build/formato/doctor/capturas correctos. COMBO_CHOICES.md | 2.2-D1 |
| 2.2-E | COMPLETED | Promociones/API/UI/snapshots0.21 conectados. MariaDB dirigidas8/134+finanzas1/35, SQLite permisos/finanzas2/47 y dependencias28/538; Chromium2 en2.9min. Migración000021/DDL/build/formato/capturas correctos. PROMOTIONS.md | 2.2-D |
| 2.2-F | COMPLETED | Galería0.22/API/UI/portada/orden/reintento/legado conectados. SQLite8/121+legado10/85; SQL backfill/FK2/20 y bloqueo1/15; Chromium3 en3.3min más galería final1/1.0min; migración000022/DDL/build/formato/captura correctos. GALLERY.md | 2.2-E |
| 2.3 | COMPLETED | Terminal A/B0.23/0.24 conectados: inicio por permisos, contexto, modo táctil, pedido/cobro/recibo e incertidumbre verificados; POS.md | 2.1/2.2; mesas/delivery mínimos cuando corresponda |
| 2.3-A | COMPLETED | Terminal/pedido/cobro/recibo y controles táctiles reutilizan dominios. Tres casos Chromium aprobados: operación financiera/reintentos, permiso denegado y recibo sin historial; build/TypeScript/formato/capturas correctos. POS.md | 2.2-F |
| 2.3-B | COMPLETED | Inicio autorizado sin bucles; sucursal/canal por actor, menú/carrito móvil y F2/F8 sin cobro automático. Chromium7+POS3 y caso financiero final1/1.5min aprobados, build/formato/captura correctos;0.24 | 2.3-A |
| 2.4 | COMPLETED | A editor0.25, B ocupación/POS0.26 y C reservas0.27 integrados y verificados por impacto; TABLES_PLAN y contratos DINING_* | 2.3, usuarios existentes autorizados |
| 2.4-A | COMPLETED | Salones/mesas y editor visual/API integrados0.25; SQLite7/129, SQL5/54, registro/roles4/23 y Chromium3/1.3min más lector403 final1/19.8s; migración000023/DDL/build/formato/capturas correctos. DINING_LAYOUTS.md | 2.3 |
| 2.4-B | COMPLETED | Ocupación/unión/separación/meseros/traslado/POS0.26 integrados. SQLite40/488+paginación1/18+replay1/15; SQL1/9+5/114; Chromium ocupación4+POS3 por impacto; migración000024/DDL/build/formato/capturas. DINING_OPERATIONS.md | 2.4-A |
| 2.4-C | COMPLETED | Reservas/API/UI/horarios/zona/DST/capacidad/cruces/llegada atómica0.27. SQLite6/83+calendario1/10+dependencias15/285; SQL1/17+3/42+1/10; Chromium3 por ejecuciones dirigidas; migración000025/DDL/build/formato/capturas correctos. DINING_RESERVATIONS.md | 2.4-B |
| 2.5 | COMPLETED | Dashboard real por fecha/sucursal/moneda, comparación, series, métodos, productos y operadores; widgets y permisos. Cierre de fase2: SQLite288/3692+1skip, SQL289/3706; Chromium43 cubiertos (42 completos +1 reintento dirigido). COMMERCIAL_DASHBOARD.md. Costes/ganancia/empleados avanzados dependen de fases3–4 | 2.1–2.4 |
| 1-SEC | COMPLETED | PIN/bloqueo, flujo local de verificación de correo, MFA y denegaciones A–D integrados/verificados. Entrega SMTP externa pendiente explícita | Identidad existente; SMTP para entrega externa |
| 1-SEC-A | COMPLETED | PIN propio hasheado/revisión/contraseña y bloqueo persistente de sesión/API/UI. SQLite10/120+recuperación1/4, SQL10/120; Chromium seguridad3+fundamento2, compilación/formato/capturas y migración000026 verificados. SCREEN_SECURITY.md | Identidad existente |
| 1-SEC-B | COMPLETED | Flujo local de correo firmado/POST/CSRF/cuenta propia, caducidad, reenvío limitado y estado real0.30. SQLite18/186, Chromium correo2+bloqueo2 dirigidos, compilación/formato/capturas correctos. EMAIL_VERIFICATION.md. SMTP y recepción externos pendientes | 1-SEC-A; SMTP para entrega externa |
| 1-SEC-C | COMPLETED | MFA TOTP/QR, desafío login, recuperación única/renovación/desactivación y revocación versionada0.31. SQLite15/167, SQL11/126+final3/31 con dos procesos/TOTP/recuperación; Chromium2+financiero1, compilación/formato/capturas y migración000027 verificados. MFA.md | 1-SEC-B |
| 1-SEC-D | COMPLETED | Rechazos auditados sin secretos, actor/tenant, límites/rollback/fallo de logging. SQLite64/511; SQL auditoría/devolución9/88, Chromium1 y checks específicos correctos. DENIED_ACCESS_AUDIT.md | 1-SEC-A/C |
| 1-OPS | COMPLETED | Núcleo local A–D entregado: CI/concurrencia/respaldo-restauración/criterios de entrega. Producción, EER visual y reparación Aria176 son pendientes externos explícitos | Infraestructura local/CI |
| 1-OPS-A | COMPLETED | CI remota dirigida/de entrega; runs44622299984 y44622476244 aprobados. Cierre previo cubierto por completas y correcciones dirigidas, sin repetir suites ajenas. CI.md | GitHub/repositorio y entorno CI |
| 1-OPS-B | COMPLETED | Carreras reales de cobro/UUID/apertura/abonos/devolución/fondos/tenant/permisos y regresión MFA: MariaDB9/121, barrera común y esquema conservado. FINANCIAL_CONCURRENCY.md | SQL aislado; CI dirigida |
| 1-OPS-C | COMPLETED | ZIP AES-256/SQL/catálogo/claves y cuenta SQL restringida: MySQL8.4 CI6/39, ajuste final44624077134 y main44624592750 aprobados. Aria176 local pendiente externo. BACKUPS.md | SQL/medios/clave de cifrado |
| 1-OPS-D | COMPLETED | MySQL8.4 validado realmente en CI; entrega documentada en DELIVERY_CHECKLIST.md. EER visual Workbench y despliegue quedan explícitamente externos, sin simular validación | A–C; entorno disponible |
| 2.3-UX | COMPLETED | Cajero permanece en Terminal con barra común y entrada Admin autorizada explícita; pedidos compactos y enlaces POS. Navegación bloqueada ante adiciones/cobro incierto. Build/TS y Chromium3 cubiertos entre ejecuciones; capturas escritorio/móvil revisadas | 2.3; 3.0-EMP |
| 3.0-EMP | COMPLETED | Empleados/usuarios sobre identidad existente: altas/edición/estado, roles, sucursales, PIN personal, credenciales/revocación, auditoría/revisión/UUID y filtros en servidor. SQL11 casos cubiertos entre ejecuciones, dependencias dirigidas y Chromium1 aprobado1.8min; build/TS/Pint/DDL. Migración000030 aplicada; perfil200 y sin pendientes | Identidad/roles/sucursales; dependencia Kitchen/Terminal |
| 3.1-PREP | COMPLETED | Mesa mixta con destino por línea, cantidades separadas, una cuenta, adiciones sin reenvío, correcciones trazables e historial de comandas. Recogidas y domicilios separados; dirección/repartidor/estados y handoff real sin cobro automático. SQL6/115 cubiertos, nativas dirigidas, Chromium2 (flujo real y acceso de mesero sin cobro) y build/TS/Pint; migraciones31/32 aplicadas | Pedidos/POS/Kitchen/empleados |
| 3.1-PICKUP-UX | COMPLETED | Recogidas dentro del mismo POS con selector digital, guardado y reapertura del pedido, cocina/cobro integrado y guardas de borrador. Chromium2 dirigidos cubiertos y captura escritorio revisada; TS/build aprobados. No amplía edición de pedidos registrados fuera de mesa | 3.1-PREP; 2.3 |
| 3.1-CLIENT-UX | COMPLETED | Panel Cliente táctil integrado en Terminal: nombre primero, contexto y pie fijo, scroll interno. Chromium dirigido1 aprobado, campos conservados y persistidos; capturas escritorio/móvil revisadas | 3.1-PICKUP-UX |
| 3.1-ORDERS-UX | COMPLETED | Pedidos lateral/superior dentro del POS: lista/detalle y cocina/cobro existentes, retorno sin perder contexto y guardas de borrador/incertidumbre. Chromium3 dirigidos cubiertos, TS/build y capturas escritorio/móvil revisadas | 3.1-PICKUP-UX; 2.3-UX |
| 3.1-CHANNEL-UX | COMPLETED | Pedidos con color/icono/texto por canal, mesa o cliente destacados y referencia separada; filtros reales en panel. Chromium dirigido1 aprobado con tres canales y capturas escritorio/móvil revisadas | 3.1-ORDERS-UX |
| 3.1-NOTES-UX | COMPLETED | Nota separada de Cliente y habilitada solo con mesa elegida o nueva recogida; notas registradas solo lectura. Chromium2 dirigidos cubiertos: contextos y persistencia conjunta | 3.1-CLIENT-UX |
| 3.1-CUSTOMER-EDIT | COMPLETED | Cliente contextual y edición persistida de nombre/referencia/destinatario con revisión/UUID/motivo, auditoría y aislamiento; bloqueada tras venta/finalización/salida a reparto. Nativas4/49, SQL4/49 y Chromium2 dirigidos aprobados | 3.1-NOTES-UX; 3.1-ORDERS-UX |
| 3.1-CHANNEL-NAV | COMPLETED | Canales separados por barra superior, POS solo mesas y selección previa a productos; recogidas/entregas propias y enlaces heredados. Pedidos conserva filtro/página y mostrador sin dining inicia en recogidas. Chromium4 dirigidos cubiertos; TS/build aprobados | 3.1-CUSTOMER-EDIT; 3.1-CHANNEL-UX |
| 3.DEL | IN_PROGRESS | Nexora Domicilios completo solicitado por usuario: cinco etapas, solo reparto propio; sin apps externas/GPS/nuevas pasarelas | Pedidos/POS/Kitchen/empleados/caja existentes |
| 3.DEL-UI-EDITOR | COMPLETED | Detalle más ancho420–640px; modal cliente hasta960px, campos en2 columnas y scroll interno/footer fijo. Corrige posición absoluta heredada que recortaba formulario. Chromium dirigido1/28.7s: campos visibles sin Enter, guardado único, datos persistidos sin cambiar productos/importes y móvil; vistas/Prettier aprobados | 3.DEL-UI |
| 3.1-CASH-FIELD-STYLE | COMPLETED | Efectivo recibido resaltado con etiqueta/fondo/borde de acento en primer cobro y saldos. Sólo estilo/atributo de selección; Chromium dirigido~1.5min y vista compacta aprobados, teclas completas y flujo previo conservado | 3.1-TENDER-SHORTCUTS |
| 3.1-TENDER-SHORTCUTS | COMPLETED | Exacto/importes sugeridos encima del teclado fijo, en primer cobro y saldos. Distribución compacta sin recortar números. Chromium dirigido final~1.4min, vista y TS/Prettier aprobados; sin cambios financieros/backend | 3.1-CHANGE-DUE |
| 3.1-CHANGE-DUE | COMPLETED | Cambio grande en tarjeta verde, sin repetir arriba; reemplaza Pagos preparados en efectivo y conserva cambio tras preparar. Importes inválidos muestran—; lotes acumulan solo cambio cash con BigInt. Chromium dirigido~1.3min, vista/build/TS aprobados; mismas3 partes/pagos/replay y teclas accesibles | 3.1-CHECKOUT-DOCK |
| 3.1-CHECKOUT-DOCK | COMPLETED | Cobro integrado con cuenta izquierda y total/teclado/confirmación fijos a derecha; opciones y productos con scroll interno. Incluye abonos/división e importe no efectivo. Chromium2 dirigidos31.8s/~1.3min, pantallas1440×900/1024×600/390×844, vistas y build/TS aprobados. Reintento exacto,3 pagos/una venta y no efectivo sin movimiento de caja verificados | Checkout/Pagos/POS existentes |
| 3.1-PRINT-RECEIPT | COMPLETED | Imprimir recibo en cobro Terminal/checkout/historial,58/80mm; SaleAmounts y datos reales, saldo/abonos/devoluciones. Preview compartido sin superponer recibo anterior; bloqueo impide impresión de datos. Backend1/23, Chromium2 casos cubiertos (recibo48.4s y bloqueo29.8s), PDF/vistas/build/TS/Pint aprobados. Hardware/DIAN pendientes | 3.1-PRINT; venta/pagos existentes |
| 3.1-PRINT | COMPLETED | Borradores y copias de comandas en mesa/recogida/domicilio, detalle y KDS. Papel58/80mm; sin reenviar ni modificar dinero; copia se retira al bloquear sesión. Backend1/25, Chromium2 dirigidos (59.8s/28.7s), PDF/vistas y build/TS/Pint aprobados. Impresora física pendiente de prueba externa | Pedidos/Kitchen existentes |
| 3.DEL-1 | IN_PROGRESS | Libreta, recuperación y tarifas completas; central visual integrada en3.DEL-UI. Cierre funcional del núcleo pendiente; no cerrar módulo completo | 3.1-PREP; 3.1-CUSTOMER-EDIT |
| 3.DEL-UI | COMPLETED | Domicilios con tarjetas/estados, búsqueda de página, detalle/productos/historial, cocina/impresión/cliente y cobro integrado. Móvil lista-detalle conserva filtros. Chromium dirigido final~1.1min: reparto real, respuesta perdida/reintento exacto, entrega sin venta y cobro único/caja18k; TS/build y vistas aprobados. Sin backend/migración | 3.DEL-1A/B; Terminal/Kitchen/Checkout existentes |
| 3.DEL-1B | COMPLETED | Tarifas por sucursal/zona, mínimo gratis y ajuste autorizado. Snapshot tributario explícito y total integrado en venta existente. SQL7/117, regresiones3/46 y Chromium1/35.2s aprobados; migración34 aplicada, DDL/Pint/build/TS y vista revisados | 3.DEL-1A; perfiles tributarios |
| 3.DEL-1A | COMPLETED | Libreta por sucursal, múltiples direcciones, snapshot autoritativo, guardado de domicilio sin caja y recuperación. Reintento devuelve dirección exacta pese a otra alta concurrente; permisos/auditoría/rollback. Nativas4/49, SQL5 casos cubiertos y Chromium1 final45.8s; migración33 aplicada, DDL/TS/build/Pint y capturas revisadas | Clientes/pedidos existentes |
| 3.DEL-2 | COMPLETED | Adiciones y correcciones/cancelaciones trazables completas en3.DEL-2A/B; reutiliza pedidos/comandas y conserva originales | 3.DEL-1; Kitchen3.1-B |
| 3.DEL-2B | COMPLETED | Corregir cantidad/notas y retirar líneas/combos antes de venta/salida, con motivo/revisiones/UUID; ledger append-only, cálculo vigente y tarifa congelada. Cocina cambia solo preparación afectada, historial y anulaciones visibles. SQL41/748, nativas4/76+1/17 y Chromium final47.9s aprobados; build/TS/Pint/vista correctos. Migración35 aplicada | 3.DEL-2A; Kitchen/ventas existentes |
| 3.DEL-2A | COMPLETED | Añadir productos en la misma Terminal/pedido antes de venta/salida; conserva tarifa y originales. Revisiones pedido/entrega, UUID exacto, permisos/auditoría atómica. SQL14/215 con carreras y regresión de mesa; Chromium1/52.8s (reintento/conflicto/cocina incremental), nativas/build/TS/Pint aprobados. Sin migración | CreateOrder/OrderComposer/Kitchen existentes |
| 3.DEL-3 | COMPLETED | Disponibilidad declarada por sucursal con revision/auditoria, bloqueo de asignacion/salida a no disponibles; reasignacion con motivo y fallida/regreso sin alterar finanzas. Backend11/168 y Chromium1/57.6s; migracion41 aplicada/DDL | 3.DEL-2; empleados |
| 3.DEL-4 | COMPLETED | 4A fondos y 4B1 instruccion/4B2 cobro completo efectivo y rendiciones verificados; 4C devoluciones directas de custodia verificadas; estabilizacion/limites de cobro inicial documentados. No duplicar venta/pagos | 3.DEL-3; ventas/pagos/caja |
| 3.DEL-4A | COMPLETED | Fondo de cambio separado de caja; CashLedger/UUID/revisiones/BCMath/auditoria y FK. SQL9/77+carrera1/14, Chromium1/38.6s, build/TS. Migracion42 aplicada/DDL; sin cobro al cliente en custodia todavia | 3.DEL-3 |
| 3.DEL-4B1 | COMPLETED | Metodo previsto operativo, snapshot/FK/revision/UUID/auditoria y clear explicito, solo antes de salida/venta. Nativas4 casos y Chromium1/57.2s; migracion43 aplicada/DDL. No registra pago real | 3.DEL-4A |
| 3.DEL-4B2 | COMPLETED | Cobro inicial completo efectivo sin caja, rendiciones parciales/totales sin duplicar pagos. Nativas7/117, SQL6/99+1/15+carrera1/20; regresion97/1234; Chromium1/36.9s; build/TS. Migracion44 aplicada/DDL. Sin abonos/mixtos/ajustes/division en esta ruta | 3.DEL-4B1 |
| 3.DEL-4C | COMPLETED | Devolucion directa desde custodia sobre PartialRefund/RecordRefunds, limites/revisiones/UUID/FK/auditoria; no toca caja. SQL24/391 con carrera y Chromium1/54.3s, build/TS/Pint. Migracion45 aplicada/DDL | 3.DEL-4B2 |
| 3.DEL-5 | COMPLETED | Alcance operativo: central/filtros/resumen/tiempos5A, reporte por periodo5B1 y plazo congelado/alertas5B2 verificados. No equivale a entrega estable ni elimina limites de cobro en custodia | 3.DEL-1/2/3/4 |
| 3.DEL-5A | COMPLETED | Busqueda servidor y filtro cocina, conteos autorizados de todas las paginas, tiempos reales sin SLA inventado. Nativa/SQL1/42 y Chromium1/50.6s; build/TS/Pint | 3.DEL-4C |
| 3.DEL-5B | COMPLETED | Reporte por periodo y plazos configurables con snapshots, permisos/revisiones/UUID y auditoria | 3.DEL-5A |
| 3.DEL-5B1 | COMPLETED | Reporte por fecha de registro, dias de empresa/DST y hasta366 dias; mismos scopes/filtros, estados actuales. Nativas2/58, SQL1/16 y Chromium1/1.2min; build/TS/Pint | 3.DEL-5A |
| 3.DEL-5B2 | COMPLETED | Politica reutilizada, revision propia, snapshots solo nuevos pedidos y alertas. Nativa1/28, SQL2/32+carrera, tarifas9/155 y Chromium1/33.6s; build/TS. Migracion46 aplicada | 3.DEL-5B1 |
| 3.1 | COMPLETED | Alcance operativo A-D: estaciones, rutas/comandas incrementales, Reverb privado, prioridades/tiempos/historial y nombres/avisos configurables. No incluye despliegue productivo ni hardware; fase3 conserva pendientes | Pedidos/POS; empleados |
| 3.1-A | COMPLETED | Estaciones existentes verificadas: creación/archivo/móvil y lector/403 Chromium2 cubiertos entre ejecuciones. Prueba de cambio de sesión espera logout y envía Origin a Sanctum. Cobertura backend/SQL/build previa conservada | Identidad, sucursales e idempotencia existentes |
| 3.1-B | COMPLETED | Rutas/snapshots/comandas incrementales, estados sincronizados y cancelación; permisos/revisión/UUID/FK. Native8 cubiertos, SQL8/120, paginación1/27 y Chromium flujo real1 aprobados; migración000029 aplicada/DDL. Tablero consulta real5s, no Reverb todavía | 3.1-A; pedidos |
| 3.1-C | COMPLETED | Reverb privado tenant/sucursal, auth Sanctum/CSRF/MFA/bloqueo/BranchAccess, avisos tras commit y recuperacion API; fallback5s. Backend16 dirigidos y Chromium real1/40.5s aprobados. Activacion local/productiva exige configurar/iniciar Reverb; no se modifica .env de usuario | 3.1-B |
| 3.1-D | COMPLETED | Alcance D1/D2: prioridad, tiempos/historial con actor, nombres de estados base y avisos por estacion; snapshot inmutable por envio. Flujo fijo preservado, sin etapas arbitrarias | 3.1-B/C |
| 3.1-D1 | COMPLETED | Prioridad revisada/idempotente con motivo/auditoria, cola urgente/FIFO, demora y responsable. Backend16/241 y Chromium1/46.3s; migracion39 aplicada/DDL. Reverb local8085 activado y salud200 | 3.1-C |
| 3.1-D2 | COMPLETED | Esquema cerrado por estacion, aviso previo/demora y nombres visibles; snapshots conservados. Backend7/76 y Chromium1/54.9s aprobados; migracion40 aplicada/DDL | 3.1-D1 |
| 3.2 | COMPLETED | Alcance manual A-D: insumos/unit-kg-l, existencias/kardex, movimientos/traslados/conteos y lotes/vencimientos verificados. No incluye FEFO automatico, conversiones/valuacion ni consumos por ventas; seguir3.3 | Catalogo/sucursales |
| 3.2-A | COMPLETED | Insumos propios unit/kg/l, saldos por sucursal y movimientos manuales append-only/revision/UUID/auditoria/FK. SQL5/45 con carrera y Chromium1/22.2s; build/TS/Pint. Migracion47 aplicada | Sucursales/permisos |
| 3.2-B | COMPLETED | Traslado fisico completado, dos piernas enlazadas y mismo kernel; revisiones/saldos/UUID/confirmacion/auditoria. SQL8/86 con carreras, Chromium1/37.4s, build/TS/Pint. Migracion48 aplicada | 3.2-A |
| 3.2-C | COMPLETED | Conteo append-only y diferencia de servidor sobre mismo kardex, revision/UUID/confirmacion/auditoria; cero conserva conteo sin movimiento. SQL11/137 con carreras, Chromium1/44.7s, build/TS/Pint. Migracion49 aplicada | 3.2-B |
| 3.2-D | COMPLETED | Recepciones, asignaciones/salidas, traslados y conteos por lote; fecha/zona e historia conservadas, sin backfill ficticio ni FEFO automatico | 3.2-C |
| 3.2-D1 | COMPLETED | Entrada fisica por kernel existente, lote/fecha/timezone snapshot y kardex, sin backfill. SQL14/190 con carrera y Chromium1/59.3s; build/TS/Pint. Migracion50 aplicada | 3.2-C |
| 3.2-D2 | COMPLETED | A saldos/salidas, B traslados y C conteos por lote, con kernel y guardas compartidos | 3.2-D1 |
| 3.2-D2A | COMPLETED | Saldos verificados, eventos append-only, retiro/baja atomicos y proteccion contra consumo global de stock asignado. SQL18/263 con carreras y Chromium1/1.1min; build/TS/Pint. Migracion51 aplicada | 3.2-D1 |
| 3.2-D2B | COMPLETED | Transferencia atomica de lote con metadata/lineaje conservados y dos kardex; revisiones/UUID/auditoria. SQL21/333 con carreras y Chromium1/1.3min; build/TS/Pint. Migracion52 aplicada | 3.2-D2A |
| 3.2-D2C | COMPLETED | Conteo por lote enlazado a InventoryCount y ajuste global; cero sin movimiento, dos revisiones/UUID/auditoria. SQL25/415 con carrera y Chromium1/1.5min; build/TS/Pint. Migracion53 aplicada | 3.2-D2A |
| 3.3 | COMPLETED | A-F funcionales y consolidados: recetas/costos/consumo/mermas/capacidad/politicas/reportes reales. Limites y pruebas dirigidas en HANDOFF; no entrega estable ni cierre de fase3 | 3.2 y ventas |
| 3.3-A | COMPLETED | Recetas por producto, insumos reales, g/kg y ml/l exactos, rendimiento/porciones/merma informativa, versiones append-only, UUID/revision/permisos/auditoria y Admin. Nativas4/68; SQL5/73 con carreras; Chromium1/23s; build/TS/Pint. Migracion54 aplicada | 3.2 |
| 3.3-B | COMPLETED | Subrecetas virtuales y reglas comerciales B1/B2 verificadas; sin produccion fisica ni consumo automatico | 3.3-A |
| 3.3-B1 | COMPLETED | Subrecetas virtuales con versiones fijas, rendimiento y desglose teorico consolidado, ciclos/profundidad5/dimensiones/tenant protegidos. Nativas3/37 y regresionA4/68; SQL4/48 con carreras; Chromium2/50.8s; build/TS/Pint. Migracion55 aplicada | 3.3-A |
| 3.3-B2 | COMPLETED | Recetas por variante, efectos add/remove/none por porcion versionados y desglose de pedidos por hojas reales de combo. Nativas5/100 mas regresion7/105; SQL5/100 y carrera1/13; Chromium2/57.1s, build/TS/Pint. Migracion56 aplicada | 3.3-B1 |
| 3.3-C | COMPLETED | C1 costos manuales, C2 margenes actuales estimados y C3 reporte fisico real por periodo/unidad completados | 3.3-B |
| 3.3-C1 | COMPLETED | Costos por unidad base/sucursal, vigencia/fuente/autor e historia append-only; cero/desconocido separados. Recetas/subrecetas/pedidos con costos incompletos explicitos. Nativas5/85, SQL6/96 con carreras, Chromium1/32.3s y build/TS/Pint. Migracion57 aplicada | 3.3-B |
| 3.3-C2 | COMPLETED | Ingreso neto persistido de productos, propina/envio separados, costos actuales y Food Cost/margen estimados. Panel paginado20 ventas saldadas sin devoluciones, orden y totales solo de pagina. Nativas7 dirigidas + regresion5/85, SQL7/210, Chromium1/34s, build/TS/Pint/vista | 3.3-C1 |
| 3.3-D | COMPLETED | Cocina D1 y entrega sin tickets D2B; FEFO opt-in D2A, mismo kernel/snapshots/UUID. Sin mezcla parcial de envio a cocina | 3.3-C |
| 3.3-D1 | COMPLETED | Consumo al recibir cocina opt-in sin lote, snapshots y correcciones trazables, sin repetir al reintentar. SQL8/150 con carreras; regresion10/185; build/TS/Pint, migracion58/DDL. UI sin prueba de navegador | 3.3-C |
| 3.3-D2 | COMPLETED | FEFO D2A y entrega sin cocina D2B verificados | 3.3-D1 |
| 3.3-D2A | COMPLETED | FEFO opt-in sobre lotes verificados vigentes; remanente sin lote solo autorizado. Rollback/UUID, historial por lote; nativas2/48, build/TS/Pint; SQL11/224 con carreras FEFO/sin lote aprobadas en nexora_test_57c1d0c8f82c7101 | 3.3-D1 |
| 3.3-D2B | COMPLETED | Entrega mesa/recogida y salida a reparto sin tickets, opt-in OFF, kernel/snapshots/FK/UUID/permisos y rollback. SQL18 casos cubiertos entre dirigidas, final3/66 y carreras aprobadas; build/TS/Pint, migracion60/DDL | 3.3-D2A |
| 3.3-E | COMPLETED | Merma sin segundo descuento y recuperacion fisica acotada al consumo, mismo lote/sucursal/kernel, revision/UUID/confirmacion/auditoria. SQL6 casos cubiertos entre dirigidas, incluida carrera merma/recuperacion; final1/21 en nexora_test_ae7f24e4d37f8a92 y anteriores aprobados en nexora_test_c15e0eef981e2d2c, build/TS/Pint, migracion61/DDL | 3.3-D |
| 3.3-F | COMPLETED | Consulta Terminal, capacidad base exacta, alertas/politicas por sucursal e integracion dirigida con consumo/recuperacion verificadas | 3.3-E |
| 3.4 | COMPLETED | Alcance funcional proveedores, compras, recepciones/lotes y cuentas por pagar/pagos/notas/recuperaciones. Cierre dirigido SQL33/706, Chromium2; sin cerrar fase3/entrega estable | 3.2 |
| 3.5 | COMPLETED | Turnos, asistencia y reglas/estimaciones de comisiones verificados; despliegue local74/75 pendiente por conexion MySQL. Sin nomina | Equipo/permisos |
| 3.6 | COMPLETED | Alcance funcional clientes/direcciones/historial/puntos/membresias/cupones; no cierre estable general | Ventas |
| 3.7 | COMPLETED | Excel/PDF pagos, ventas, productos, consumos y cuentas por pagar completos; desgloses empleado/categoria completos, otros reportes pendientes | Dominios anteriores |
| 4 | IN_PROGRESS | Studio A/B/C/D/E/F implementados y verificados por incremento; entrega estable general aun pendiente. Conservar pendientes de otras fases | POS/dashboard y tema actual |
| STUDIO-A | COMPLETED | PosLayoutSchema1/registro de cuatro paneles, JSON permitido, persistencia tenant/borrador/publicado y runtime POS seguro. Permisos edit/publish separados, revisión/UUID/auditoría y fallback. Nativas4/53 y SQL6/67; migración36 aplicada/DDL | Tema/POS/seguridad existentes |
| STUDIO-B | COMPLETED | Editor con componentes reales inert, selección, arrastre/flechas, resize de pedido, propiedades acotadas y guías por columnas. Chromium final~1.2min verifica edición, reintento exacto, publicación y cobro18k/teclas1024×600; build/TS/Pint/vista aprobados | STUDIO-A |
| STUDIO-C | COMPLETED | Historial append-only con autor/fecha/fuente, archivo protegido y restauración como borrador sin publicar. Undo/redo100 pasos agrupados, preview read-only y comparación. Nativas9/121, SQL12/147 y Chromium final57.7s con reintento/conflicto; build/TS/vista aprobados. Migración37 aplicada | STUDIO-A/B |
| STUDIO-D | COMPLETED | Original/Compacta/Táctil, plantillas personales y temas, scopes rol/dispositivo y preview real verificados; Mesas Compactas integrada con E-Mesas1 | STUDIO-C |
| STUDIO-E | COMPLETED | Superficies Mesas/Kitchen/Domicilios/recogidas y Dashboard1 integradas con componentes reales, editor/runtime/publicación/historial compartidos. Dashboard backend3/47 y Chromium2/1.2min verifica permisos y venta/caja sin cambios; build aprobado | STUDIO-D |
| STUDIO-F | COMPLETED | Recibos/comandas y transferencia segura verificados en F1; carga diferida de editores reduce JS principal688.44 a568.97kB. Estabilizacion dirigida: backend2/20 y Chromium1/nueve editores; build/TS/Pint/Prettier aprobados | STUDIO-E |
| 5 | IN_PROGRESS | SaaS: superadmin, empresas/planes/límites/suscripciones/soporte/landing, restricciones backend | Dominios estables; cobros comerciales requieren autorización |
| 6 | PENDING | Móvil/escritorio/offline/QR/delivery/hardware/pasarelas/DIAN; subdividir y comprobar cada integración | Web estable y dependencias externas |

## Verificación de referencia

0.5: 82 pruebas backend / 591 aserciones en SQLite y MariaDB; 10 Playwright. Resultados heredados contrastados con código; las ejecuciones de esta continuación se registran en PROJECT_STATE/HANDOFF conforme ocurren.

Ninguna fila agregada representa una fase completada. Antes de iniciar cada bloque grande, desglosar criterios e implementar un incremento funcional a la vez.

## Criterios históricos 2.1-D2 (completado)

- División opcional en 2–20 partes iguales elegida antes del primer pago. Total global inmutable; repartir centavos sobrantes a las primeras partes de forma determinista. Rechazar partes de importe cero.
- Conservar una venta y un recibo interno. Partes append-only con tenant/sale, número e importe; payments se asignan por FK compuesta a una parte de esa venta. No reasignar historia ni dividir ventas anteriores.
- Cotización de servidor con distribución previa; cobro inicial identifica parte. Abonos/mixtos posteriores limitados por saldo de parte y venta, incluso si varias líneas se aplican a la misma parte.
- Devoluciones enlazadas al payment conservan su parte y la regla de 0.9: no crear deuda nueva. Cierre completo cancela saldos no cobrados y compensa solo remanentes.
- UI con selección de parte, importes/saldos e historial en recibo, reintento exacto y revisión. Sin división por productos ni múltiples documentos fiscales en este incremento.
- Verificar centavos, límites acumulados, pertenencia/FK, atomicidad, idempotencia, pagos mixtos, devoluciones y compatibilidad sin división en SQLite/MariaDB y Chromium antes de publicar.

## Criterios históricos 2.1-E1 (completado)

Modo global inclusive explícito, sin asignar tasa legal: el subtotal/descuento conserva el precio final del catálogo y el impuesto se extrae, sin añadirlo otra vez. Sobre el importe participante G, base = round_half_up(G × 100 / (100 + tasa), 2); impuesto = G − base. Total = subtotal redondeado − descuento + propina. Si la propina participa, su importe aceptado ya contiene ese impuesto; si no, se extrae solo del importe de productos. Cadenas/BCMath con precisión suficiente, versión 2 para este cálculo y versión 1 para historial/modos anteriores.

Probar mitades/centavos y extremos, descuento fijo/porcentual, tratamiento de propina, revisión/configuración, snapshots anteriores, abonos/división/devoluciones y efectivo real. Impuestos múltiples por producto siguen siendo E2; no anunciar esa capacidad con E1.

## Criterios 2.1-F

F1 será una consulta útil de pagos aplicados con devoluciones y neto, sin duplicar totales de venta al haber varios pagos. Filtros tenant/sucursal, fechas interpretadas en zona de empresa, tipo de método histórico y referencia escapada; paginación real y resumen de la página por moneda con BCMath. sales.view y sin filtrar saldos de caja a roles que no los consultan. No llamar ingreso/ganancia definitiva al neto de pagos.

F2 añadirá declaraciones de revisión humana de no efectivos, nunca aprobación de banco/pasarela. Permiso sales.reconcile (propietarios existentes), revisión de venta y de revisión manual, UUID y auditoría/transacción. Registro append-only con importe observado/referencia/estado (revisado manualmente, diferencia, pendiente), sin mutar Payment/Sale/caja. Si cambia revisión de venta por pago/devolución, mostrar que necesita nueva revisión; no conservar una conciliación aparentemente actual sobre datos cambiados. Desglosar antes de implementar y probar conflictos/rollback/tenant además del flujo UI.

### Aceptación F2

- Migración incremental con historial payment_reviews y FK tenant/sale/payment, actor y sucursal. Versiones correlativas por pago; sin edición/borrado ni cambio de importes financieros.
- POST idempotente con sales.reconcile antes del replay, revisión de venta/manual y neto esperado. Rechazar cash, contexto ajeno y neto/revisiones obsoletos. Revisado exige observado igual al neto; diferencia exige distinto; pendiente requiere motivo. Referencia para estados con importe y declaración humana explícita.
- Auditoría y revisión en una transacción; conservar UUID/payload exactos tras respuesta incierta. Diferencia firmada con BCMath, incluido neto cero. Cambios financieros posteriores muestran revisión obsoleta; nunca confirmación de banco/proveedor.
- GET paginado con sales.view y consulta de estado en historial de pagos; filtros de estado en servidor. UI con importe observado sin autocompletar, referencia, motivo, consentimiento y consulta de declaraciones anteriores. Lectores sin permiso de conciliación no pueden escribir.
- Probar aislamiento/FK/permisos, validación/precisión, conflictos, append-only, rollback, reintento e invalidación tras devolución en SQLite/MariaDB y Chromium. Verificar formato/build/móvil y documentar antes de commit/push.

| 3.3-F1 | COMPLETED | Consulta de faltantes por pedido/revision, mismos ingredientes fisicos/FEFO/origenes autorizados; sin reservas ni mutaciones. SQL6/139 aprobadas con redondeo por linea, tenant/sucursal, FEFO y carrera SQL en nexora_test_d639ffa590a7e311; build/TS/Pint | 3.3-E |
| 3.3-F2 | COMPLETED | Ingredientes en Terminal/pedidos/domicilios con permisos/revision y aviso de adiciones pendientes, politicas actuales respetadas, sin reservas. Build/TS/Prettier; Chromium dirigido1/36.3s aprobado: recogida guardada, faltante->stock suficiente, error sin resultado anterior y stock sin consumo; runner interrumpido esperando cierre de servicios | 3.3-F1 |
| 3.3-F3 | COMPLETED | F3A/F3B y C3 consolidan capacidades/politicas/indicadores e integracion; evidencia dirigida, sin auditorias generales repetidas | 3.3-F2 |

| 3.3-F3A | COMPLETED | Capacidad base por receta/sucursal con fracciones exactas/minimo por ingrediente, sin modificadores ni reservas; regresion consulta/consumo/recuperacion/correccion/zona. SQL5/106 aprobadas en nexora_test_dd4b3f5055eb90ef; build/TS/Pint | 3.3-F2 |
| 3.3-F3B | COMPLETED | Umbral bajo por sucursal y chequeo envio off/warn/block con confirmacion/snapshot/UUID/revision; consumo siempre estricto. SQL8/175 con carrera; build/TS/Pint, migracion62/DDL | 3.3-F3A |

| 3.3-C3 | COMPLETED | Eventos por fecha propia, ranking/totales por unidad de todo periodo, pagina20; SQL4/138, build/TS/Pint, Chromium dirigido1/44.4s aprobado: consulta Terminal, consumo real de comanda y reporte con stock intacto al consultar; runner interrumpido esperando cierre de servicios | 3.3-D/E |

| 3.4-A | COMPLETED | Directorio tenant con contactos, revision/UUID/auditoria, codigo unico incluso inactivo y permisos propios. SQL4/49 con carreras; build/TS/Pint; migracion63/DDL. Sin stock/dinero ni datos reales | 3.3 |
| 3.4-B | COMPLETED | B1 orden base registrada y B2 anulacion trazable con estado/historial verificadas. Recepcion/factura/deuda/pago separados | 3.4-A |
| 3.4-C | COMPLETED | Recepciones parciales/completas con lotes opcionales y asignacion fisica verificada; mismo movimiento/kernel | 3.4-B |
| 3.4-D | COMPLETED | Documentos, abonos/pagos, consulta, notas y recuperaciones reales trazables verificados | 3.4-B/C |

| 3.4-B1 | COMPLETED | Orden base con proveedor/sucursal/insumos, preview y total servidor, snapshots append-only/FK/UUID/auditoria/costos protegidos. SQL5/57 y Chromium1/26.8s; build/TS/Pint, migracion64/DDL. Sin stock/dinero | 3.4-A |
| 3.4-B2 | COMPLETED | Ledger append-only, permiso cancel propio, estado/revision/UUID/motivo/auditoria, carreras y reintento incierto. SQL5/79 y Chromium1/30.6s; build/TS/Pint, migracion65/DDL | 3.4-B1 |

| 3.4-C1 | COMPLETED | Recepcion parcial/completa sin lote, confirmacion/revision/UUID/auditoria/FK y movimientos atomicos, no sobreingreso; SQL5/108 y Chromium final1/44.0s aprobado: registro/anulacion/recepcion parcial y reintento exacto tras respuesta perdida; runner interrumpido al cerrar servicios. Migracion66/DDL/build/TS/Pint | 3.4-B2 |

| 3.4-C2 | COMPLETED | Lote/fecha/zona, asignacion explicita y FK al mismo movimiento, sin doble ingreso/backfill. SQL6/113, Chromium1/44.8s, build/TS/Pint; migracion67/DDL | 3.4-C1 |

| 3.4-D1 | COMPLETED | Documento/deuda append-only, importe confirmado independiente de cotizacion, revision/UUID/auditoria/FK/permisos y duplicados protegidos. SQL4/90, Chromium1/29.8s, build/TS/Pint; migracion68/DDL | 3.4-C |
| 3.4-D2 | COMPLETED | Ledger proveedor/BCMath/saldo/revision/UUID/FK/auditoria; cash por CashLedger con fondos, no efectivo referenciado sin caja. SQL6 casos dirigidos entre ejecuciones y Chromium final1/~1.1min; build/TS/Pint, migracion69/DDL | 3.4-D1 |
| 3.4-D3 | COMPLETED | Consulta consolidada y compensaciones documentadas/recuperaciones, originales intactos | 3.4-D2 |

| 3.4-D3A | COMPLETED | Consulta tenant/sucursales, filtros servidor, totales completos BCMath por moneda, vencimientos en zona original y pagina20; detalle/pagos reutilizados. SQL3/97, Chromium final1/~1.1min, build/TS/Pint | 3.4-D2 |
| 3.4-D3B | COMPLETED | B1 notas de deuda y B2 recuperaciones reales de pagos completos; sin reabrir deuda automaticamente | 3.4-D3A |

| 3.4-D3B1 | COMPLETED | Notas por proveedor append-only, revision compartida/pagos, saldo exacto, permisos/FK/UUID/auditoria; sin caja ni devolucion. SQL6/183, Chromium1/48.3s, build/TS/Pint; migracion70/DDL | 3.4-D3A |
| 3.4-D3B2 | COMPLETED | Remanentes por pago original y recuperaciones append-only; ingreso cash compartido/no efectivo referenciado, permisos/FK/revisiones/UUID/auditoria. Cierre SQL33/706 y Chromium2, build/TS/Pint; migracion71/DDL | 3.4-D3B1 |

| 3.5-A | COMPLETED | Turnos por empleado/sucursal, offset/zona/DST, cruces globales, cancelacion append-only/revision/UUID/auditoria y ACL. SQL6/82, Chromium1/23.8s, build/TS/Pint; migracion72/DDL | 3.0-EMP |
| 3.5-B | COMPLETED | Entradas/salidas supervisadas con reloj servidor, historial append-only, una abierta por empleado y turno opcional validado. SQL12/175 + final2/33, Chromium1/24.4s, build/TS/Pint; migracion73/DDL. No es nomina | 3.5-A |
| 3.5-C | COMPLETED | Reglas prospectivas y snapshots/estimaciones reales verificados en SQL aislado; sin liquidacion/pago de nomina | 3.5-B |

| 3.5-C1 | COMPLETED | Reglas por sucursal/porcentaje/base/atribucion, versiones prospectivas/FK/revision/UUID/auditoria; SQL4/75, Chromium1/27.4s, build/TS/Pint; migracion74/DDL | 3.5-B |
| 3.5-C2 | COMPLETED | SQL dirigido12/189 y regresion28/138; carreras/replay/snapshots/FK/ACL, build Linux. Migraciones74/75 locales pendientes por conexion, sin backfill/pagos | 3.5-C1 |

| 3.6-A1 | COMPLETED | Libreta Admin reutilizada, contactos/archivo/filtros e historial por identidad; SQL9/123, Chromium1/22.6s, build/TS/Pint. Sin migracion | 3.5 |
| 3.6-A2 | COMPLETED | Direcciones Admin con campos/servicio actuales, archivo/reactivacion/revisiones/reintento exacto; Chromium1/29.7s y build/TS aprobados, sin backend nuevo | 3.6-A1 |

| 3.6-B | COMPLETED | Acumulacion y canje reales verificados; despliegue local pendiente | 3.6-A2 |

| 3.6-B1 | COMPLETED | Reglas explicitas/versionadas por sucursal, permisos/revision/UUID/auditoria; SQL4/78 y Chromium1/18.7s. Migracion76 local pendiente | 3.6-A2 |
| 3.6-B2 | COMPLETED | Acumulacion/reversion y consulta real en tres canales con vinculo explicito de libreta; canje pendiente | 3.6-B1 |

| 3.6-B2A | COMPLETED | Snapshots/ledger prospectivos, credito al saldar y reversion una vez; SQL85/1164, Chromium1/~1.1min. Migracion77 local pendiente | 3.6-B1 |
| 3.6-B2B | COMPLETED | V?nculo en mesa/recogida, nombre servidor/revision/UUID/ACL/FK, adiciones y carreras con cobro; SQL27/404, Chromium1/40.8s; migracion78 local pendiente | 3.6-B2A |

| 3.6-B3 | COMPLETED | Canje integrado y devoluciones trazables, SQL117/1736 | 3.6-B2 |

| 3.6-B3A | COMPLETED | Condiciones de canje schema2 opt-in, compatibilidad sin borrar reglas, SQL20/350, Chromium1/15.9s y build; migracion79 local sin confirmar | 3.6-B2 |
| 3.6-B3B | COMPLETED | Cotizacion/cobro/ledger/refundos, precision y concurrencia; Chromium1 aprobado | 3.6-B3A |

| 3.6-C | COMPLETED | Programas/vigencias/historia reales, SQL16/212 con carreras, Chromium1/35.2s; migracion81 local pendiente | 3.6-B |
| 3.6-D | COMPLETED | Gestion y aplicacion real en cobro con snapshots/limite concurrente/UUID | 3.6-C |

| 3.6-D1 | COMPLETED | Gestion por sucursal/condiciones/archivo/ACL, SQL y carrera1/9, Chromium1/39s; migracion82 local pendiente | 3.6-C |
| 3.6-D2 | COMPLETED | SQL dirigido ACL/rollback/elegibilidad y carrera1/18; Chromium1/43.5s respuesta perdida exacta. Migracion83 aplicada | 3.6-D1 |

| 3.7-A | COMPLETED | Pagos del filtro completo/Excel literal exacto, SQL10/179 y Chromium1/34.3s, sin migracion | 3.6 |
| 3.7-B | COMPLETED | B1 PDF de pagos completo; B2 ventas y otros reportes pendientes | 3.7-A |

| 3.7-B1 | COMPLETED | Pagos A4/PDF navegador con mismo snapshot Excel, nativas3/67 y Chromium1/36.9s; build/TS y bloqueo aprobados | 3.7-A |
| 3.7-B2 | COMPLETED | Ventas por periodo/sucursal/canal, snapshots/SaleBalance, Excel/PDF; SQL6+2 y Chromium ventas1/33s/pagos1/40.8s, sin migracion | 3.7-B1 |

| 3.7-C | COMPLETED | C1 productos/C2 reportes operativos completos; C3 costos e inventarios pendientes | 3.7-B2 |

| 3.7-C1 | COMPLETED | Productos originales/variantes/combos y devoluciones monetarias separadas, SQL10/187 y Chromium3/1.6min; sin migracion | 3.7-B2 |
| 3.7-C2 | COMPLETED | A consumos/B cuentas por pagar/C empleados-categorias/D egresos-cancelaciones-descuentos funcionales;3.7/fase3 abiertos | 3.7-C1 |

| 3.7-C2A | COMPLETED | Consumos/mermas/recuperaciones Excel/PDF sin tocar stock, SQL7/237 y Chromium2/1.7min; sin migracion | 3.7-C1 |
| 3.7-C2B | COMPLETED | Cuentas por pagar Excel/PDF, balances separados por moneda, nativas5/121 y SQL5/121, Chromium cuentas32.4s/pagos37.1s; sin migracion | 3.7-C2A |

| 3.7-C2C | COMPLETED | Ventas por empleado y categoria historica, Excel/PDF compartidos; SQL ventas7+ACL1/14 y categorias/combos/precios11/240, Chromium2 dirigidos; sin migracion/backfill | 3.7-C2B |
| 3.7-C2D | COMPLETED | Egresos de caja/cancelaciones reales/descuentos, Excel/PDF; SQL Activity5+descuento1/21+regresion8/150, Chromium2 dirigidos; sin migracion | 3.7-C2C |

| 3.7-C3 | COMPLETED | Reportes de costos, utilidades estimadas e inventarios sobre consultas existentes; sin atribuir estimaciones a historia real | 3.7-C2 |

| 3.OP-TABLES | COMPLETED | Resumen de mesas por atencion, total/autor hasta liberar, personas opcionales, Studio y vistas, Reverb privado; SQL9/135+esquema1/7, Chromium3 flujos; migracion84 aplicada | Dining/Kitchen/Studio existentes |

| 3.OP-TABLES-UI | COMPLETED | Selector POS compacto, menos cabecera y tarjetas concretas; Chromium1/1.7min, inicio tarjetas<125px y alto<=150px, build/TS/Prettier/vista | 3.OP-TABLES |

| 3.OP-QTY-POPUP | COMPLETED | Cantidades emergentes al tocar linea, catalogo sin teclado fijo; cobro conserva teclado, Chromium1/42.7s y build/TS/Prettier/vista | Terminal existente |

| 3.7-C3A | COMPLETED | Costos estimados, variantes/subrecetas/opciones, Food Cost, cobertura, historia registrada, filtros y ranking por porcion, Excel/PDF; alcance funcional local, fase3 abierta | 3.7-C2 |
| 3.7-C3B | COMPLETED | Margen estimado elegible/filtro completo, cobertura financiera y exclusiones separadas, filtros historicos y comparacion periodos/sucursales, Excel/PDF; no utilidad neta/costo historico | 3.7-C3A |
| 3.7-C3C | COMPLETED | Reportes avanzados de inventario reutilizando consultas y kardex, sin inventar valuacion | 3.7-C3B |
| 3.7-C4 | COMPLETED | Centro Nexora Analytics por dominios, reutilizar reportes existentes | 3.7-C3C |

| 3.7-C3A1 | COMPLETED | Recetas/subrecetas y variantes: desglose/ranking estimado por sucursal y fecha, Excel/PDF compartidos; SQL7/119 y Chromium reporte1+regresion Terminal2, build/TS | Costos existentes |

| 3.7-C3A2 | COMPLETED | Cobertura sin receta activa por producto/variante exacta, estado y exportacion; SQL9/149, Chromium1/30.5s, TS/format/vista | 3.7-C3A1 |

| 3.7-C3A3 | COMPLETED | Costo por porcion con opciones, base separada y reglas existentes; SQL15/281 y Chromium2 aprobados, ajuste visual final Chromium1/29.8s, build/TS/format y vista aprobados | 3.7-C3A2 |

| 3.7-C3A4 | COMPLETED | Comparacion actual precio/costo/Food Cost por canal y sucursal, impuestos separados y metricas compartidas; SQL13/366, Chromium1/35.3s y build/TS/format/vista | 3.7-C3A3 |

| 3.7-C3A5 | COMPLETED | Exportacion de opciones/comparacion por consulta exacta, Excel/PDF compartidos y revalidacion de permisos; SQL15/317, Chromium2/1.2min, build/TS/format | 3.7-C3A4 |

| 3.7-C3A6 | COMPLETED | Historial de costos realmente registrados por periodo/sucursal, snapshots y vigencias separadas, Excel/PDF completo; SQL11/200, Chromium1/19.3s, build/TS/format/vista | 3.7-C3A5 |

| 3.7-C3A7 | COMPLETED | Filtros producto/categoria y ranking exacto por porcion, exportacion misma consulta; SQL12/236, Chromium1/36.0s, build/TS/format/vista; completa padreC3A funcional | 3.7-C3A6 |

| 3.7-C3B1 | COMPLETED | Periodo completo, ranking/pagina por productos y cobertura financiera separada, excluidas contadas sin asignar devoluciones ficticias; SQL7/228+2/53, Chromium1/50.1s y build/TS/format/vista | 3.7-C3A |

| 3.7-C3B2 | COMPLETED | Excel/PDF filtro completo y exclusiones trazables por venta, cobertura separada; SQL7/254+1/30, Chromium1/40.4s y build/TS/format/vista | 3.7-C3B1 |

| 3.7-C3B3 | COMPLETED | Filtros historicos sin redistribuir importes, comparacion periodos/sucursales y exportaciones; SQL9/305+1/35+1/39, Chromium1/59.6s y build/TS/format/vista; completaC3B funcional | 3.7-C3B2 |

| 3.7-C3C1 | COMPLETED | Existencias actuales/asignadas/sin asignar, referencia explicita por unidad y Excel/PDF; SQL3/50, Chromium1/26.6s y build/TS/format/vista | 3.7-C3B |

| 3.OP-TABLES-FILL | COMPLETED | Mesas inline llenan ancho disponible, columnas Studio/altura y plano conservados; Chromium2/2.0min, Prettier/vista; solo CSS | 3.OP-TABLES-UI |

| 3.7-C3C2 | COMPLETED | Kardex consolidado/filtros/totales por unidad/XLSX-PDF; SQLite5/146, Chromium1 y build/vista aprobados | 3.7-C3C1 |
| 3.7-C3C3 | COMPLETED | Lotes/vencimientos/trazabilidad y consolidacion C3C reutilizando ledgers y exportaciones | 3.7-C3C2 |

3.7-C3C3/C3C COMPLETED funcionalmente: reporte de lotes/fechas/saldos verificados actuales, origen de traslado y acceso al historial existente; null sin verificar no es0. Fecha por zona original, hoy/proximos7dias/vencido/sinfecha separados, sin inferir disponibilidad ni sumar recepciones como stock. inventory.view/scopes/zona fresca,20000recepciones/pagina20/XLSX-PDF. Navegacion compartida integra existencias/kardex/lotes/consumos-mermas-recuperaciones existentes. SQLite4/62, Chromium4/2.3min (las cuatro vistas/exportaciones/escritorio-movil), build/TS/Pint/Prettier/vista aprobados. Sin migracion ni datos reales. Seguir3.7-C4 Analytics; fases3/4/estabilizacion y Cloud posteriores pendientes.

| 3.STAB | IN_PROGRESS | Estabilizacion dirigida de pendientes nucleo/3.DEL-4, esquema3318 y Studio antes de Cloud | 3.7-C4 |

3.7-C4/3.7 COMPLETED funcionalmente: /admin/analytics con 23 accesos reales segun permisos, busqueda/categorias conservadas en URL y distincion reporte exportable/consulta operativa. Reutiliza SaleReportPanel (descuentos iniciales opt-in) y destinos existentes; cero consultas de reportes al explorar, sin indicadores inventados ni permiso nuevo. Chromium2/37.2s: filtros/back, export financiero delegado, mobile y rol inventory.view con seleccion financiera por URL bloqueada + backend403. Build/TS/Prettier/vista aprobados. Sin cambios financieros/backend/migraciones/datos reales. Cierra funcionalmente padres3.7-B/C/C3 por hijos ya verificados, no entrega estable ni fase3/4. Seguir estabilizacion dirigida y pendientes3.DEL-4, esquema aislado3318, Studio y luego Cloud5 por dependencias.

| 3.STAB-DEL-DB | COMPLETED | SQL21/279 y Chromium2; lectura3318 sin pendientes,74/84 presentes. Alcance courier inicial completo efectivo, no entrega estable global | 3.7-C4 |

3.STAB-DEL/DB: verificacion dirigida de fondos/cobro/rendicion/devoluciones en custodia SQL21/279 incluyendo carreras en nexora_test_8b943e18e453a235; Chromium2/1.9min (payload incierto/UUID y saldos) aprobados. 3.DEL-4 funcional completo en alcance implementado: cobro inicial COMPLETO en efectivo por gestor autorizado; no abonos/division/ajustes en esa ruta, no confirmacion bancaria ni cobro por repartidor por defecto. Checkout ordinario sigue separado. Parent Domicilios/entrega estable general no se cierra por esta evidencia. Lectura privada3318 confirma force_recovery0,87 migraciones de archivos/aplicadas,0pendientes,74 y84 presentes,guest_count nullable y315FK declaradas; no es auditoria global de filas. Bloqueo74 de continuidad obsoleto para3318. Servidor compartido3306/configuraciones ajenas intactos, sin migrar/reparar/borrar ni alterar datos reales. Seguir estabilizacion dirigida de Studio y pendientes concretos antes de Cloud.

| 3.STAB-STUDIO | COMPLETED | Compatibilidad dirigida SQL5/50 y Chromium4; teclado cobro13, layout/acento conservados | 3.STAB-DEL-DB |
| 5-A | COMPLETED | Identidad y sesiones de plataforma independientes, consola bootstrap, permisos y auditoria; sin elevar cuentas de restaurantes | Estabilizacion dirigida nucleo/Studio y esquema3318 |

3.STAB-STUDIO COMPLETED en compatibilidad dirigida: SQL5/50 en nexora_test_4fa628263c6007b5 (UUID/revisiones/publicar-restaurar/roles-dispositivos/tenant) y Chromium4 casos aprobados entre dispositivos29.2s,mesas39.6s,tema27.8s y POS final1.4min. Test POS actualizado a selector inicial y teclado solo cobro;13 teclas presentes/pulsables, acento personalizado185b8f/layout publicado y venta-caja18000 conservados. Primeros intentos fallidos/interrumpidos no se cuentan como aprobados. Cache del menu incremental vuelve a prefijo products/order-menu para respetar invalidacion de precios existente; Chromium menu1/1.4min. Sin cambios financieros/migraciones/datos reales. Arquitectura Cloud registrada en DECISIONS: guard/identidad/sesion-cookie-CSRF/auditoria independientes, sin elevar owners empresariales; bootstrap por consola sin credenciales por defecto. Seguir5-A aislado; no afirmar entrega estable global de fases3/4 ni activar restricciones/cobros/suspensiones de restaurantes.

| 5-B | IN_PROGRESS | Gestion de empresas sobre Tenant/Branch existente, permisos Cloud propios y auditoria; sin duplicar usuarios/empresas ni cambios comerciales automaticos | 5-A |

5-A COMPLETED en base de identidad: /cloud y /api/v1/cloud separados de SessionProvider/guard empresarial; CloudUser sin tenant, roles predefinidos owner/operator/auditor y permisos propios. Laravel Auth/Hash/Session/CSRF/RateLimiter reutilizados con cookie HttpOnly Strict/path apiCloud, CSRF cookie independiente, tabla cloud_sessions y restauracion de guard/config al finalizar. Bootstrap propietario solo consola, password oculto/hash/limite bytes; sin registro publico ni cuentas/credenciales por defecto. Sesiones propias por huella (no SID), revocacion/audit append-only y auth_version; auditoria y dashboard de cuenta reales, sin metricas comerciales inventadas. SQLite6/59 + contrato auditoria1/14 y regresion auth empresarial3/25; SQL6/59 en nexora_test_b736d3a124e1555d + contrato1/14 en nexora_test_20137035c9578ea5; Chromium final1/28.4s (coexistencia,CSRF419,auditoria,revocacion,movil), build/TS/Pint/Prettier/vista aprobados. Migracion85 aditiva aplicada SOLO3318 tras confirmar unica pendiente:88/88,0pendientes,317FK,force_recovery0; ninguna tabla/credencial empresarial modificada y ningun propietario real provisionado. DDL actualizado desde pretend. Seguir5-B gestion empresarial reutilizando Tenant/Branch; no cobros/pasarelas reales, suspension automatica ni fase6. Entrega estable general3/4 no declarada por estos incrementos.


| 5-B1 | COMPLETED | Directorio empresarial Cloud autorizado y auditado, metadatos reales, SQL2/28 y Chromium1 aprobados | 5-A |

5-B1 COMPLETED: directorio Cloud de empresas reales sobre Tenant/Branch/User, busqueda literal y estado, detalle de propietarios actuales y sucursales, filtros conservados al volver. Solo cloud.companies.view del propietario de plataforma; whitelist de metadatos y auditoria Cloud, sin acceso a operaciones ni autenticacion empresarial. SQL dirigido2/28 en nexora_test_d55ee4a9b919bf83; Chromium1/37.2s, build/TypeScript y vista aprobados. Bootstrap exige entrada secreta sin fallback visible. Sin migracion ni cambios de empresas. Seguir5-B2 alta/gestion empresarial segura; 5-B y fase5 siguen abiertos, sin planes/cobros/suspensiones simulados.


| 5-B2A | COMPLETED | Alta empresarial Cloud con RegisterCompany, permiso propio, UUID/HMAC/auditoria atomica y replay; SQL10/115, Chromium respuesta perdida aprobado | 5-B1 |

5-B2A COMPLETED: alta de empresa desde Cloud reutiliza RegisterCompany y sus reglas/roles/sucursal/configuracion. Solo cloud.companies.manage del propietario Cloud; revalida actor/version bajo lock, UUID por actor y recibo en auditoria append-only con HMAC del DTO, nunca password plano. Replay exacto antes de unique email; cambios409, fallo auditoria revierte empresa completa. No autentica restaurante, concede rol Cloud ni crea planes/cobros. Formulario de confirmacion conserva DTO/UUID incierto y reintenta sin editar. SQLite2/25 y SQL Cloud10/115 en nexora_test_62f59d6886c8c46e; Chromium final1/37.5s incluye respuesta perdida/replay exacto y coexistencia empresarial, build/TS/Pint/Prettier/vista aprobados. Primer intento de prueba de retry fallo por assertion sin esperar peticion; corregida espera, no fallo de alta. Sin migracion ni empresas reales creadas. Seguir5-B2B edicion auditada de metadatos y ciclo empresarial controlado; 5-B/fase5 abiertos.


| 5-B2B1 | COMPLETED | Edicion de nombre/tipo con snapshot, UUID, auditoria y locks, permisos/rollback/replay; SQL2/24 y Chromium aprobados | 5-B2A |

5-B2B1 COMPLETED: edicion Cloud limitada a nombre/tipo reutiliza Tenant, permiso companies.manage y CloudUser lock/version seguido de Tenant lock. Token HMAC de snapshot actual (no contador historico) detecta diferencias, UUID/recibo por actor y auditoria before/after atomicos; replay exacto no reaplica. Prohibe estado/moneda/zona/propietario, sin cambiar documentos historicos ni sesion empresarial. Modal fija contexto/DTO inciertos y conflicto exige cerrar/actualizar explicitamente. SQLite2/24 y SQL2/24 en nexora_test_e2d851207809dd0d; Chromium1/51s incluye alta, respuesta perdida, edicion y coexistencia de sesiones; build/TS/Pint/Prettier/vista aprobados. Sin migracion ni datos empresariales reales modificados. Sigue5-B2B2 ciclo de acceso empresarial controlado, antes de5-C planes; 5-B/fase5 abiertos.


| 5-B2B2A | COMPLETED | Historial de modificaciones empresarial real y paginado, DTO cerrado/permisos, SQL1/17 y Chromium aprobados | 5-B2B1 |
| 5-B2B2B | COMPLETED | Control comercial de acceso separado, suspension/reactivacion manual segura, compatibilidad legado e historiales | 5-B2B2A |
| 5-B3 | PENDING | Contacto/datos comerciales e identificacion tributaria declarada, administrador principal explicito, sucursales/configuracion inicial y resumen autorizado | 5-B2B2B |
| 5-SAAS-BILL | PENDING | Documentos/pagos/ajustes SaaS independientes de ventas/caja, monedas exactas y exportaciones | 5-E |
| 5-LEADS | PENDING | Prospectos y conversion mediante registro empresarial existente, sin suscripcion automatica | 5-H |
| 5-CONFIG | PENDING | Configuracion plataforma y whitelist publica sin secretos | 5-LEADS |
| 5-STAB | PENDING | Estabilizacion dirigida integral Cloud y compatibilidad nucleo | 5-CONFIG |
| 6-DESIGN | PENDING | Solo arquitectura Desktop/Mobile/offline/sync/impresion/QR/DIAN/pasarelas; implementacion requiere nueva autorizacion | 5-STAB |

5-B2B2A COMPLETED: historial empresarial paginado20 reutiliza CloudAuditLog append-only, solo altas/ediciones de empresa seleccionada, permisos companies.view+audit.view. DTO cerrado excluye fingerprint/UUID/credenciales/contexto arbitrario; actorID y nombre actual explicitamente rotulado, sin backfill de historia previa. UI consulta solo al abrir/actualizar, sin polling. SQLite1/17 y SQL1/17 en nexora_test_f10147ab88caba28; Chromium1/45s, build/TS/Pint/Prettier aprobados. Sin migracion ni cambios de empresas reales. Ciclo de acceso5-B2B2 sigue abierto: Tenant.status actual bloquea login/lectura; no reutilizarlo directamente para suspension comercial que preserve historiales y operaciones. Seguir control comercial separado y compatibilidad legado; luego resto5-B y5-C.


5-B2B2B y ciclo5-B2B COMPLETED en alcance manual: CompanyAccess separado de Tenant.status, sin fila=enabled para legado; suspension solo por propietario Cloud con permiso access, motivo/confirmacion/revision/UUID, CloudUser->Tenant lock y recibo auditado atomico. Rechaza cajas/atenciones/pedidos/comandas/entregas/asistencias abiertas, pedidos sin cuenta, deuda SaleBalance y efectivo/fondos de repartidores pendientes. Consulta/login y seguridad personal conservados; middleware serializa escrituras empresariales bajo Tenant lock y kernel IdempotentOperation revalida nuevos comandos, sin eliminar historiales ni cambiar permisos/ventas. Sin suspension automatica, reloj navegador o cobro. Limite tecnico5000 ventas/5000 custodias en preflight rechaza sin truncar, lecturas por lotes200; requiere proceso ampliado para mayor volumen. Migracion86 aditiva SOLO3318:89/89,0pendientes,319FK,recovery0; DDL actualizado. Regresion SQL118/1700 tuvo117 aprobadas y un caso de texto antiguo de mesas; corregidos dos mensajes esperados, caso de mesas final aprobado. Final SQL4/94 en nexora_test_0d28d0393e583c41 incluye carrera real cash.open/suspend, replay/acceso/aislamiento/rollback y deuda de mesa; prueba adicional deuda/pedido SQL1/7 en nexora_test_a1ee65ef3af31244. Chromium final1/51.3s alta/edicion/suspender/reactivar/coexistencia, build/TS/Pint/Prettier/vista aprobados. Intentos intermedios fallidos por fixtures/permisos/texto no cuentan como aprobados. No empresas reales suspendidas ni cambios en3306/otros proyectos. Seguir5-B3 perfil comercial/contacto/tributario declarado, administrador principal explicito y sucursales, luego5-C; 5-B/fase5 abiertos.


| 5-B3A | COMPLETED | Perfil comercial/contacto/tributario declarado y administrador principal propio explicito; revision/UUID/auditoria/FK; SQL2/33 y Chromium aprobados | 5-B2B2B |
| 5-B3B | PENDING | Sucursales/configuracion inicial/resumen; conservar dependencia de modulos comerciales5-E | 5-B3A |

5-B3A COMPLETED: perfil comercial 1:1 de Tenant con razon social/identificacion tributaria declarada/contacto/direccion/ciudad y administrador principal explicito. Seleccion solo User propietario activo de esa empresa, FK compuesta; no cambia roles/credenciales ni inventa verificacion fiscal. Perfil solo respuestas Cloud autorizadas, no auth/me empresarial ni documentos de venta. Revision/UUID/HMAC/CloudUser->Tenant lock y auditoria before-after atomicos; conserva DTO incierto. SQLite2/33 y SQL2/33 en nexora_test_4983189bc7e8a099; Chromium final1/60s incluye formulario, persistencia, administrador e historial, build/TS/Pint/Prettier/vista aprobados. Migracion87 aditiva SOLO3318:90/90,0pendientes,322FK,recovery0; DDL actualizado, sin perfiles reales cargados. Seguir5-B3B sucursales/configuracion/resumen empresarial; consulta de modulos depende5-E, no afirmar contratado antes de implementarlo. 5-B/fase5 abiertos.


| 5-B3B1 | COMPLETED | Alta/edicion Branch en Cloud, reglas y caja inicial compartidas, UUID/snapshot/scopes/auditoria; SQL3/32 y Chromium aprobados | 5-B3A |
| 5-B3B2 | COMPLETED | Estado de sucursal con protecciones operativas y trazabilidad | 5-B3B1 |

5-B3B1 COMPLETED: alta/edicion de metadatos Branch desde Cloud con permiso branches.manage exclusivo owner, TenantContext propio y CloudUser->Tenant lock. Comparte BranchRequest.branchRules y DefaultRegister: una caja principal al crear, ninguna sesion abierta ni empleados asignados. Token HMAC de contenido/UUID/recibo/auditoria atomicos; replay sin duplicados, scopes404/conflicto y rollback de sucursal+caja. Estado is_active prohibido en esta ruta: seguirB3B2 activacion/desactivacion segura. SQLite2/28 y SQL3/32 en nexora_test_15ae4f9456282ba7 incluye regresion alta Admin; Chromium1/1.1min, build/TS/Pint/Prettier/vista aprobados. Historial cerrado etiqueta sucursal y datos de contacto. Sin migracion ni sucursales reales creadas. 5-B sigue abierto; siguienteB3B2 y configuracion/resumen, luego5-C.


| 5-B3C | COMPLETED | Configuracion inicial y resumen de actividad autorizados, sin metricas o licencias inventadas | 5-B3B2 |

5-B3B2 COMPLETED: estado Branch separado de metadatos, permiso Cloud branches.manage, confirmacion/motivo/UUID/snapshot y auditoria atomica bajo CloudUser->Tenant lock. BranchLifecycle compartido con Admin; CompanyAccess.assertQuiescent admite scope de sucursal sin alterar modo empresa. Bloquea operaciones/deuda/custodia/asistencias de esa sede, reservas booked y turnos pendientes no cancelados; otras sedes operando no bloquean. Activar no crea cajas/asigna empleados, desactivar no elimina historia. Limites tecnicos5000 ventas/custodias y lotes200 conservados. SQLite3/28; SQL9/80 en nexora_test_c1e28bb4108769d6 incluye carrera real caja/desactivacion, regresion suspension empresa, Admin y reservas/turnos. Chromium final1/1.1min, build/TS/Pint/Prettier/vista aprobados. Intento navegador anterior fallo por esperar login en primera pagina de auditoria tras mas20 eventos; corregida expectativa a evento reciente. Sin migracion ni estados reales cambiados. Seguir5-B3C configuracion inicial/resumen empresarial; luego5-C, dependencia de modulos comerciales5-E conservada. 5-B/fase5 abiertos.


| 5-BE | PENDING | Consulta de derechos comerciales/modulos por empresa; no inferir desde permisos de empleados ni mostrar licencias inexistentes | 5-E |
| 5-C | COMPLETED | Planes configurables/versionados, sin precios definitivos ni cobros reales | Base5-B verificada;5-BE depende5-E |

5-B3C COMPLETED: alta empresarial permite moneda/zona/idioma iniciales opcionales con reglas CompanyRequest y RegisterCompany compartidos; omitir conserva defaults existentes, sin editar parametros historicos. Resumen puntual auditado con permiso Cloud companies.activity exclusivo owner: configuracion registrada, counts propios de sedes/cuentas/productos/pedidos/cajas y ultima auditoria, sin PII/importes/licencias ni presencia en vivo. UI abre/refresca explicitamente y muestra instante, corrige keys unicas historial/resumen. SQLite2/32 y SQL6/55 en nexora_test_664f8738f20d71fb con regresion registro/rollback/UUID/aislamiento; Chromium final1/1.1min, build/TS/Pint/Prettier/vista aprobados. Sin migracion ni empresas reales creadas/cambiadas. Base gestion empresarial funcional; consulta de derechos/modulos contratados queda pendiente5-BE dependiente5-E, sin simular contratos. Siguiente5-C1 planes configurables/versionados, sin precios definitivos/cobros reales; fase5 abierta.


| 5-C1 | COMPLETED | Borradores de planes configurables/versionados, permisos/UUID/auditoria, precios exactos y modulos centrales; SQL2/42+carrera1/11, Chromium26.4s | Base5-B |
| 5-C2 | COMPLETED | Activar/desactivar/archivar/visibilidad con condiciones historicas inmutables; no suscripciones automaticas | 5-C1 |

5-C1 COMPLETED: planes Cloud privados en borrador con nombre/descripcion, precios mensuales/anuales exactos2dec, moneda, prueba, limites, modulos, caracteristicas, soporte y orden. CloudPlan+CloudPlanVersion schema1 append-only/FK/revision; permisos plans.view/manage solo owner, CloudUser->Plan lock/UUID/HMAC/auditoria atomicos. Cada guardado nueva version, replay exacto sin duplicar, conflicto ante revision concurrente y rollback auditado. Precios null no son cero; limites null sin definir no prometen capacidad ilimitada. Registro central CloudModules reutilizable por5-E, aun sin enforcement comercial ni permisos automaticos. Sin seeds/precios reales/publicacion/suscripciones. SQLite2/42; SQL2/42 en nexora_test_99e794d56add760b + carrera1/11 en nexora_test_af31842bd2376b1b; Chromium dedicado final1/26.4s incluye respuesta perdida, versiones, busqueda, ancho escritorio y movil; build/TS/Pint/Prettier/vista aprobados. Fixture Cloud extraido a helper compartido sin duplicar provisionamiento. Migracion88 aditiva SOLO3318:91/91,0pendientes,325FK,recovery0; DDL actualizado. Seguir5-C2 estados/archivo/visibilidad con condiciones historicas intactas; 5-C/fase5 abiertos.


| 5-D | IN_PROGRESS | Suscripciones/licencias manuales por empresa y version de plan, fechas backend e historia; sin cobros/suspension automatica | 5-C |

5-C2/5-C COMPLETED funcionalmente en catalogo administrativo: activar/desactivar/reactivar/archivar y visibilidad agregan versiones append-only bajo mismo CloudUser->Plan lock/revision/UUID/auditoria de edicion. Activar exige precio explicito (0 valido), modulos y limites positivos o ilimitado explicitamente; null no es ilimitado. Editar activo conserva estado/visibilidad y valida nuevas condiciones; archivado no admite cambios, replay antiguo no reaplica. Filtros por estado e historial preservados, module_labels se congela en nuevas condiciones sin modificar versiones anteriores. Publicacion web real depende5-H; no contratos/accesos/cobros automaticos. SQLite4/83; SQL6/105 en nexora_test_b445f22b172b6062 incluye carreras estado/edicion y UUID; Chromium final1/44.5s activa/edita activo/desactiva/reactiva/archiva/filtros/movil, build/TS/Pint/Prettier/vista aprobados. Sin migracion ni planes reales modificados. Seguir5-D suscripciones/licencias manuales por version inmutable y fechas servidor; fase5 abierta.

| 5-D1 | COMPLETED | Migracion89 aplicada en recuperada3318, D1 SQL/concurrencia/aislamiento verificados | 5-C |
| 5-DB3318 | COMPLETED | Recuperada promovida3318 con respaldo/restauracion/integridad/reinicio; original y XAMPP intactos | Infraestructura privada |

5-D1 TESTING: asignacion inicial de suscripcion mensual/anual/prueba con condiciones/version inmutables y fechas servidor, sin pagos ni cambios de acceso. Revision/UUID/replay, locks, permisos y auditoria atomicos. SQLite4/74, SQL temporal3329 dirigido4/74+carrera1/12 y Chromium1/43.1s aprobados; build/Pint/Prettier aprobados. Migracion89/DDL preparados, NO aplicada a3318. MySQL privado falla al iniciar: Incorrect file format db en tablas de privilegios; aria_chk de solo lectura rechaza mysql/db.MAI. No reparacion/reemplazo de privilegios ni cambios a3306/.env. SQL temporal aislado apagado correctamente, esquemas conservados. Ultimo esquema real conocido91/325FK; no afirmar integracion real terminada. Seguir recuperacion segura3318, migracion89 y5-D2 eventos de renovacion/cambio; fase5 abierta.

Aislamiento DB:3308 XAMPP intocable,3318 Nexora/datadir privado,3319 sin provisionar. Guardas reales antes de CREATE/pruebas/workers/Artisan y scripts PowerShell/PHP de administracion;12 verificaciones puras aprobadas. SQL/ciclo inicio-apagado/respaldo-restauracion pendientes:3318 sigue sin conexion por mysql.db. Sin reparaciones invasivas, migraciones ni borrado de bases. Ver DATABASE_ISOLATION.md; Cloud5-D2 espera verificacion real.

Diagnostico5-DB3318 actualizado: db.MAI privado215bytes contiene texto de una FK de pruebas, no formato binario Aria. Sobrescritura probable, proceso responsable desconocido; no reparar/reemplazar original. MariaDB10.4.32, sin3318/3319; XAMPP3308PID12664 intacto. Export09dic sin Cloud no equivale a respaldo actual. Copia offline/hash en curso y autorizacion de instancia recuperacion3319 pendiente (seccion3 del adjunto).89/5-D1 conservan pendientes.

5-DB3318 BLOCKED en promocion: preservacion15332 hashes y recuperacion aislada3319 verificadas127tablas/325FK sin huerfanos/91migraciones, autenticacion y ciclo apagado/reinicio. Auto-review rechazo promocion sin autorizacion especifica; solicitada. Backend/guardas anteriores restaurados;3308 intacto,89 pendiente.

5-DB3318 y5-D1 COMPLETED funcionalmente2026-12-11: promocion autorizada y verificada a3318, original/3308 intactos, respaldo completo restaurado/conteos127 y tras89 integridad129tablas/330FK/92migraciones/0pendientes. SQL D1 cuatro74+carrera12 y aislamiento final1/2; guardas13. Laravel/HTTP basico, autenticacion, apagado/reinicio e inicio idempotente aprobados. Ver DATABASE_ISOLATION.md para rutas/secretos/reversion; NO borrar .runtime (contiene base activa). No contratos reales ni entrega estable general. Seguir5-D2 historial y ciclo manual, sin cobros/suspensiones automaticas.

| 5-D2A1 | COMPLETED | Historial real paginado/aislado de suscripciones, SQLite1/26 y Chromium36.1s | 5-D1 |
| 5-D2A2 | COMPLETED | Renovaciones append-only/fechas servidor/condiciones congeladas, SQL9/189 y Chromium41.2s | 5-D2A1 |

5-D2A1 COMPLETED: historial de eventos de suscripcion por empresa, solo cloud.subscriptions.view, DTO cerrado reutilizado/actorID/version/condiciones originales, pagina20 y consulta al abrir/actualizar; sin backfill, pagos ni cambios de acceso. SQLite1/26, TypeScript y Chromium final1/36.1s (movil/precio congelado/replay) aprobados, vista revisada. Primer intento navegador fallo por selector exacto de texto dentro de celda compuesta; corregido localizador, sin cambiar negocio. Primer SQLite fallo por APP_KEY ausente en .env.testing; clave de pruebas independiente configurada localmente. Sin migracion. Seguir5-D2A2 renovacion manual con eventos append-only/UUID/revisiones; cancelacion/reactivacion/gracia/licencias y resto5-D2 pendientes.

5-D2A2 COMPLETED: renovacion manual mensual/anual agrega CloudSubscriptionEvent renewed al mismo contrato; conserva version/condiciones/precio originales, sin repetir prueba gratis, pagos o cambios de acceso. Inicio=max(fin ultimo periodo,ahora servidor), calendario/zona empresarial fresca congelada, sin retroactividad. Tenant/CloudUser lock, revision/UUID/HMAC/replay y auditoria atomicos; vigente/proximo/ultimo separados para no sustituir periodo activo por futuro. Formulario reutiliza Assign, DTO incierto fijo; historial invalidado tras confirmacion (navegador detecto cache anterior, corregida). SQL9/189 en nexora_test_6c28a8d7604ba083 incluye D1/historia/permisos/rollback/leap/replay y carreras reales; build/TS/Pint/Prettier y Chromium final1/41.2s con respuestas perdidas de alta/renovacion, precio historico y movil/vista aprobados. Sin migracion ni contratos reales modificados. Seguir5-D2B cambios de plan prospectivos; cancelacion/reactivacion/gracia/licencias siguen pendientes; D2/D/fase5 abiertos.

| 5-D2B | COMPLETED | Cambios prospectivos/condiciones congeladas/replay/carreras; SQL7/178 y Chromium45.5s | 5-D2A2 |
| 5-D2C | COMPLETED | Continuidad append-only/revision compartida, SQL10/272 y navegador;90 aplicada3318 | 5-D2B |

5-D2B COMPLETED: cambio de plan prospectivo comparte nextPeriod con renovacion; CloudUser->Tenant->Plan lock, revisiones origen/destino, version activa/fresca, UUID/HMAC/replay/auditoria atomicos. Agrega plan_changed despues del ultimo periodo registrado (o ahora si vencio), sin reemplazar vigentes/futuros ni prorratear/pagar. Permite limites mayores/menores o nueva version, moneda explicita por periodo sin conversion; misma version sin cambio se rechaza. Renovar posterior conserva nuevas condiciones contratadas. UI reutiliza formulario, muestra proximo y ultimo programado e historial; selector fresco bloquea eleccion durante fetch (primer navegador detecto cache antigua, corregida). SQL7/178 en nexora_test_a3b7780acb6f8b4a incluye renovacion/regresion/rollback/ACL/replay/carrera cambio vs renovacion; build/TS/Pint/Prettier y Chromium final1 caso45.5s con respuestas perdidas/edicion posterior/movil/vista aprobados. Sin migracion ni contratos reales modificados; XAMPP/.runtime protegidos. Seguir5-D2C cancelacion/reactivacion trazable, despues gracia/licencias; D2/D/fase5 abiertos.

5-D2C COMPLETED: CloudSubscriptionTransition append-only separa cancelacion/reactivacion de periodos monetarios (sin duplicar importes). Continuidad cancelled impide nuevos periodos; conserva vigentes/futuros y restaurante operativo. Reactivar habilita comandos, no agrega vigencia/pagos ni cambia CompanyAccess. Revision compartida=max(periodos,transiciones) bajo CloudUser->Tenant lock, UUID/HMAC/replay/confirmacion/zona fresca/auditoria atomicos y FK tenant/root/actor. Replay antiguo no reaplica estado; UUID alterado entre cancelar/reactivar rechaza. UI snapshot/DTO inciertos fijos, controles/historial propios sin backfill; renovar tras reactivar usa revision compartida. SQL10/272 en nexora_test_2095aad80424345c incluye FK/scopes/ACL/rollback/vencido/replay y carrera real cancelar-renovar; build/TS/Pint/Prettier y Chromium final1/caso1.1min (respuesta perdida, reactivacion, revision5 y movil/vista) aprobados. Migracion90 aditiva SOLO3318 tras respaldo verificado:130tablas/332FK/93migraciones/0pendientes/0huerfanos en nuevo registro; DDL actualizado. Sin contratos reales modificados ni XAMPP intervenido. Seguir5-D2D gracia explicita y licencias/condiciones especiales; D2/D/fase5 abiertos.

| 5-D2D1 | COMPLETED | Gracias explicitas no monetarias, SQL12/308+FK1/22, Chromium34.4s;91/92 aplicadas3318 | 5-D2C |
| 5-D2E | PENDING | Licencias explicitas/condiciones especiales, sin cambios operativos automaticos | 5-D2D1 |

5-D2D1 COMPLETED: CloudSubscriptionGrace append-only no monetario, FK tenant/root/periodo/actor y revision compartida max(tres diarios). Concesion explicita solo ultimo periodo vencido/continuidad habilitada,1..366dias por solicitud como limite tecnico sin valor predeterminado; inicio servidor/zona fresca y dias calendario congelados, final exclusivo. No cambia contrato, cobra, crea periodos ni modifica CompanyAccess. Gracia vigente evita duplicado; renovar empieza ahora y la sustituye por identidad del periodo nuevo. UUID/HMAC/replay/revision/Tenant lock/auditoria y DTO incierto/historia pagina20. Cancelar continuidad conserva una gracia ya concedida; revocacion anticipada no implementada. SQL12/308 + FK final1/22 tras correccion de indice, Chromium1/34.4s (respuesta perdida/renovar/movil/vista), build/TS/Pint/Prettier aprobados.91 crea diario;92 agrega unique(tenant,id) para FK tambien enSQLite, sin editar91 aplicada; primer navegador detecto mismatch y correccion verificada. Ambas SOLO3318 tras respaldos:131tablas/335FK/95migraciones/0pendientes/0huerfanos en gracia; DDL actualizado. Fixture expirado soloCLI SQLite e2e.example.test, sin cambiar reloj/productivo. Sin gracias reales concedidas ni cambios XAMPP/runtime. Seguir5-D2E licencias y condiciones especiales/5-E; no cerrarD2/fase5.

| 5-D2E1 | COMPLETED | Consulta central de licencia efectiva/legacy/frozen limits, SQL4/110 y Chromium34.4s | 5-D2D1 |
| 5-D2E2 | COMPLETED | Condiciones especiales/excepciones comerciales y posterior control5-E | 5-D2E1 |

5-D2E1 COMPLETED en consulta: CloudLicense central deriva vigencia active/trial/grace/expired/scheduled y legado sin contrato desde periodos/gracias reales, un instante servidor y snapshot transaccional de lectura sin Tenant write lock. Version efectiva (no ultima futura/catalogo), limites configurados separados de unlimited explicito, modulos/etiquetas congelados y disponibilidad en registro actual; esquema desconocido no ofrece condiciones. Continuidad y CompanyAccess separados, cancelar no borra cobertura registrada ni consultar reactiva empresa. DTO cerrado sin precios/PII/tokens; UUID contrato es identificador, no credencial. Endpoint Cloud subscriptions.view, panel puntual en directorio, sin polling ni restricciones operativas. Cache licencia se invalida solo tras comandos confirmados. SQL4/110 en nexora_test_0ac99f701fabdc69; Chromium1/34.4s (vencido->gracia->periodo, cache/movil/vista), build/TS/Pint/Prettier aprobados. Sin migracion/datos reales modificados; DB131/335FK/95sin pendientes conservada. Seguir5-D2E2 condiciones especiales/excepciones y5-E controles; 5-BE completo depende de esa integracion, no cerrarD2E/D/fase5.

5-D2E2 COMPLETED funcional: excepciones comerciales append-only por recurso/modulo o limite explicito, vinculadas al periodo efectivo y su ventana (incluida gracia). Conserva plan base; retirada trazable restaura base, no se hereda al renovar. Revision compartida de cuatro diarios, UUID/HMAC/replay exacto, Tenant lock, permisos/scopes/FK/auditoria atomicos; UI conserva payload incierto e historial pagina20. SQL9/265 (aislamiento, rollback y carreras), Chromium1/45.2s con respuesta perdida/retirada/movil, build/TS y revision visual aprobados. Migracion93 SOLO3318 tras respaldo logico+SHA256:132tablas/339FK/96migraciones/0pendientes/0huerfanos; DDL actualizado. Sin excepciones reales creadas ni cambios XAMPP. No aplica controles operativos automaticos: seguir5-E y consolidacion5-BE; D2/fase5 abiertos.

| 5-E1 | COMPLETED | Cupo de sucursales activas al crear/reactivar, conservando operaciones existentes | 5-D2E2 |

5-E1 COMPLETED: CloudCapacity reutiliza licencia efectiva para cupo de sucursales ACTIVAS al crear/reactivar en Admin y Cloud; cuenta tenant explicito bajo Tenant lock compartido con contratos/excepciones. Legado sin contrato conserva comportamiento; vigente/trial/gracia exige cupo definido o unlimited explicito, aplica excepciones actuales. Sin cobertura solo impide expansion, nunca suspende empresa/sedes, pedidos o cobros; editar/desactivar existentes permitido con guardas previas. Replay Cloud anterior al control conserva resultado sin consumir otro cupo. SQL4 casos dirigidos aprobados entre dos ejecuciones: legacy/aislamiento/replay/excepcion, regresion CloudBranch, Admin/reactivacion/vencimiento y carrera real por ultimo cupo. Primer intento detecto dos fixtures incompletos (origen sesion/campo company_name); corregidos y solo fallidos repetidos, final2/28. Pint/diff aprobados; sin UI, migraciones, datos reales ni cambios XAMPP. Seguir5-E2 cupo empleados, despues terminales/modulos y consolidacion5-BE; no cerrar5-E/D/fase5.

| 5-E2 | COMPLETED | Cupo de empleados activos al crear/reactivar sin afectar cuentas existentes | 5-E1 |

5-E2 COMPLETED: CloudCapacity valida cupo de empleados ACTIVOS no propietarios por empresa, sin duplicar por sucursal; join roles/users por tenant explicito. ManageEmployee aplica solo alta activa/reactivacion, dentro IdempotentOperation y Tenant lock compartido con contratos/excepciones. Respeta licencia efectiva/gracia/cupo explicito/unlimited y excepciones; empresas legado conservan comportamiento. Editar activos, credenciales y desactivar no consumen cupo ni suspenden cuentas al vencer/reducir contrato. Replay exacto conserva resultado y guardas de permisos/revision/alcance/auditoria existentes. SQL15/154 en esquema aislado (accesos completo del modulo, capacidad empleados, carrera real, regresion sucursales), Pint/diff aprobados. Sin migracion/UI/datos reales ni cambios XAMPP; sin repetir suites generales. Seguir5-E3 terminales y controles modulares, consolidar5-BE; 5-E/D/fase5 abiertos.

| 5-E3A | COMPLETED | Control de nuevas modificaciones Studio por modulo contratado; runtime conservado | 5-E2 |

5-E3A COMPLETED: CloudEntitlements central valida modulo conocido/periodo efectivo o gracia/excepciones, conserva legado y no concede permisos. Studio aplica a nuevos borradores/publicaciones/importaciones/plantillas/restauraciones/archivos/tema; guardas dentro Tenant lock, despues de recibo en operaciones idempotentes. Publicacion/lectura/exportacion y operacion del restaurante conservadas al retirar modulo o vencer; no suspension automatica. PublishTheme toma Tenant lock antes de configuracion. SQL9 casos dirigidos aprobados entre ejecuciones (3 carreras Studio, permisos/tenant/replay/plantillas/versiones y caso contractual final1/39). Caso contractual ajustado para no mezclar identidades empresariales en una cookie; legado verificado directamente y por regresiones HTTP existentes. Pint/diff aprobados. Sin migracion/UI/datos reales/XAMPP. SOLO Studio tiene este control modular; faltan otros modulos. No existe identidad persistida de equipo POS: sesiones de usuario no equivalen a terminales, cupo terminal NO implementado ni afirmado. Seguir5-E3B registro/identidad segura de terminales y siguientes controles modulares; consolidacion5-BE/5-E/D/fase5 abiertos.

| 5-E3B1 | COMPLETED | Registro de terminales por sucursal, cupo y gestion Admin; vinculacion pendiente | 5-E3A |

5-E3B1 COMPLETED: registro real PosTerminal por tenant/sucursal con UUID servidor (identificador, NO credencial), nombre/activo/revision/actor y FK compuestas tenant-branch/user. Admin Sucursales incluye listado pagina20 y editor alta/estado, scopes BranchAccess DIRECT y permisos existentes branches.view/manage; no duplicar usuarios/sesiones. ManagePosTerminal conserva UUID/revision/Tenant lock/guardas frescas/auditoria y rollback; no traslado entre sedes. CloudCapacity cuenta registros activos de TODA empresa al alta/reactivacion, aplica condiciones/excepciones vigentes y preserva legado/edicion/desactivacion sin suspension. UI congela DTO incierto y reintenta exacto. SQL4/53 (cupo, carrera real, ACL/tenant/rollback/replay), Chromium1/24.2s con respuesta perdida/desactivar y revision visual; build/TS/Pint/Prettier aprobados. Migracion94 SOLO3318 tras respaldo logico+SHA256:133tablas/342FK/97migraciones/0pendientes/0huerfanos nuevos; DDL actualizado. Sin registros reales creados ni XAMPP modificado. Registro NO vincula navegador, autentica equipo ni exige terminal para pedidos/cobros; cupo solo de registros activos. Seguir5-E3B2 vinculacion/revocacion segura de navegador y controles modulares pendientes; no cerrar5-E3B/5-E/D/fase5.

| 5-E3B2 | COMPLETED | Vinculacion y revocacion de perfil navegador, sin sustituir autenticacion | 5-E3B1 |

5-E3B2 COMPLETED en vinculacion opcional: PosTerminalBinding append-only con FK tenant/branch/terminal/actor, revision compartida con registro y UUID/recibo inmutable. Credencial de alta entropia HMAC con dominio/key servidor; solo hash SHA256 persistido, sin secreto en JSON/auditoria. Cookie NEXORA-POS-DEVICE cifrada por middleware, HttpOnly/path api/v1/SameSite Lax/dominio y Secure segun configuracion, vence a30dias servidor sin renovacion por lectura. Replay reemite solo credencial original vigente; tras revocar/revincular/vencer no la resucita. Nuevo bind invalida anterior y desactivar agrega revocacion atomica; reactivar no restaura cookie. Estado actual exige sesion/permiso operativo/tenant/sucursal activos/autorizados, no concede login/permisos ni identifica hardware fisico. UI Sucursales vincula/revoca y muestra perfil actual; DTO incierto exacto y acciones bloqueadas al refrescar revision. SQL7 casos dirigidos aprobados entre ejecuciones; cookies final2/50, carrera real/ACL/scopes/rollback/registro/cupo. Se corrigio envio explicito de cookies en fixture JSON. Chromium final1/35.7s (perdida respuesta bind/registro, cookie, revocar/desactivar); primer navegador detecto edicion durante refetch, corregido y repetido. Build/TS/Pint/Prettier/vista aprobados. Migracion95 SOLO3318 con respaldo+SHA256:134tablas/344FK/98migraciones/0pendientes/0huerfanos nuevos; DDL actualizado. Sin vincular equipos reales ni tocar XAMPP. No exige vinculacion en pedidos/cobros ni declara enforcement general terminado. Seguir5-E4 controles modulares pendientes/consulta de consumo Cloud, consolidacion5-BE; 5-E/D/fase5 abiertos.

| 5-E4A | COMPLETED | Control de nuevos inicios POS/canales/caja/mesas/reservas y continuidad | 5-E3B2 |

5-E4A COMPLETED en inicios POS/canales/caja/mesas/reservas: CloudOperationAccess central en IdempotentOperation despues del recibo y bajo Tenant lock; legado conserva acceso. Nuevo pedido exige POS y canal pickup/deliveries; append valida raiz existente y atencion abierta propia conserva continuidad. Abrir caja/crear registro requiere cash, sin afectar pagos/refunds/cierre de sesiones existentes. Nueva atencion exige POS+dining; llegada de reserva previa conserva excepcion interna, no controlada por cliente. Auth/me entrega derechos comerciales separados de permisos/sucursal; UI avisa condiciones y deshabilita nuevos pedidos/aperturas, sin ocultar historia ni exigir vinculacion de equipo. SQL42/461 (finanzas, reservas, nuevo caso de cobro/cierre tras retirar modulos), Chromium1/23.4s y revision visual/build/TS/Pint/Prettier aprobados. Sin migracion ni datos reales. Estado activo corregido5-E4; roadmap elimina condicion obsoleta de cobros reales y adopta adjunto vigente. Continuar5-E4B modulos administrativos y luego cobertura cocina/reportes; E4/BE/fase5 NO completos.

Seguimiento vigente del adjunto de finalizacion Cloud:

| Tarea | Estado | Alcance | Dependencia |
| --- | --- | --- | --- |
| 5-F | PENDING | Dashboard SaaS con metricas contractuales/facturadas/recibidas separadas por moneda | 5-SAAS-BILL |
| 5-G | PENDING | Soporte con tickets, conversaciones, archivos privados y autorizaciones acotadas | 5-F |

| 5-E4B | COMPLETED | Altas administrativas comerciales y continuidad de obligaciones existentes | 5-E4A |

5-E4B COMPLETED en altas administrativas: registro central incorpora insumos, compras/proveedores, recetas, clientes, programas/membresias, cupones, turnos, estaciones, empleados y terminales; nuevas politicas habilitadas de comision/fidelizacion y costos requieren modulo. Cancelar membresia/deshabilitar politicas, recepciones, pagos/ajustes/recuperaciones y credenciales conservan continuacion. Cupos activos tambien exigen multi_branch/employees/POS segun recurso; crear sucursal inactiva no elude modulo. Fixtures de cupo ahora incluyen modulos explicitamente, sin cambiar contratos reales. Unit17/37 y SQL11 casos aprobados entre ejecuciones (6 carreras Cloud/cupos y permisos/replay/historia), caso final1/18 tras corregir URL de inventario del fixture. Sin UI nueva/migraciones/datos reales ni repetir build/browser ya aprobados. E4 sigue parcial: falta politica de cocina/beneficios en servicios nuevos e informes/calculos; no cerrarE4/BE/fase5.

| 5-E4C1 | COMPLETED | Contexto comercial de servicios y continuidad de cocina | 5-E4B |

5-E4C1 COMPLETED: CommercialServiceContext schema1 captura derechos de inicio (servidor, sin precios/permisos) en nuevos pedidos/atenciones/reservas bajo locks existentes. Contexto validado desde misma lectura al iniciar; herencia conserva derechos del servicio y permite mejoras actuales. Null historico significa continuidad, NO licencia inventada; sin backfill. Primera comanda exige cocina actual o derecho congelado; dispatch previo/tickets existentes contin?an, con permisos/revisiones/stock originales. Reserva sin POS no otorga POS automaticamente. No altera lineas/dinero/credenciales ni exige terminal. Unit18/42, SQL35 casos dirigidos aprobados entre ejecuciones, final10/169 tras corregir revision de producto del fixture; cocina/estaciones/reservas/concurrencia regresion verificada. Sin UI nueva ni repetir navegador/build. Migracion96 SOLO3318 con respaldo logico+SHA256:134tablas/344FK/99migraciones/0pendientes; conteos de filas previas de3 tablas intactos y contextos historicos null. DDL actualizado. Seguir5-E4C2 beneficios/informes y consolidacion de controles; despues5-BE. E4/fase5 abiertos, fase6 no implementada.

| 5-E4C2 | COMPLETED | Informes comerciales y nuevas condiciones de beneficios con continuidad | 5-E4C1 |

5-E4C2 COMPLETED en informes/condiciones nuevas de beneficios: assertModules central protege calculos/exportaciones Analytics, costos e inventarios; comisiones conserva modulo propio. Centro Analytics explica restriccion sin quitar permisos ni consultar informes ocultos. Cupones/programas/recetas existentes requieren modulo al habilitar nuevas condiciones; desactivar sigue permitido. Reglas activas y compromisos emitidos se conservan: no se suprimen puntos/comisiones ni cupones validos automaticamente por cambio comercial. Pagos, saldos y calculos originales intactos. SQL34/754, Unit21/48, Chromium1/25s y build/TS/Pint/Prettier/vista aprobados. Sin migracion/datos reales ni auditoria general. Seguir5-E4C3 cierre de cobertura (reapertura de caja para obligaciones previas sin sesion abierta, cuentas por pagar y asistencia); no cerrarE4/BE/fase5.


| 5-E4DEP | COMPLETED | Dependencia POS/Caja y compatibilidad contractual | 5-E4C2 |

5-E4DEP COMPLETED: decision explicita POS incluye Caja. Planes nuevos/activacion y nuevas excepciones validan dependencia; editor selecciona Caja con POS. Contratos/versiones anteriores intactos: licencia efectiva identifica Caja incluida por POS, sin cambiar precios ni condiciones originales; contextos de servicio POS conservan continuidad de Caja. SQL16 casos aprobados y concurrencia final2/18, Unit22/53, Chromium1/43.9s, build/TypeScript y revision visual aprobados. Sin migracion ni cambios en XAMPP. Seguir5-E4C3 continuidad de obligaciones sin caja abierta, cuentas por pagar/asistencia; E4/fase5 siguen abiertos.


| 5-E4C3A | COMPLETED | Continuidad de asistencia programada y control de nuevas entradas | 5-E4DEP |

5-E4C3A COMPLETED: asistencia sin turno requiere modulo attendance bajo Tenant lock y despues del recibo idempotente. Entrada de turno previamente programado conserva continuidad solo tras validar turno real, empleado/sucursal, revision, vigencia y ausencia de cancelacion/asistencia anterior. Salida, replay y auditoria conservados; no genera nomina ni pagos. SQL6 regresiones de asistencia/permisos/aislamiento/concurrencia aprobadas; caso comercial final1/27 tras corregir expectativas y separar cambio de identidad del fixture Cloud. Pint/diff aprobados. Sin cambios UI, migracion ni base principal. Pendientes E4C3: caja restringida para obligaciones anteriores sin sesion abierta y cuentas por pagar; E4/fase5 siguen abiertos.


| 5-E4C3B | COMPLETED | Caja restringida para cuentas previas de pedidos | 5-E4C3A |

5-E4C3B COMPLETED para cuentas de pedidos: apertura de caja restringida a pedido previo y modo cobro/devolucion, validando derecho original, sucursal/moneda, revisiones y obligacion real bajo Tenant lock. Source interno separado del request en CashLedger; otra cuenta/modo y movimientos manuales bloqueados incluso no efectivo. Cierre/replay conservados; recibo antiguo no reabre sesion cerrada. UI Caja ofrece Atender cuenta previa, consulta pedido/venta, motivo/confirmacion y DTO incierto congelado; sesion rotulada. SQL59/727 + carrera restringida1/18, Chromium1/43.9s, build/TS/Pint/Prettier/vista aprobados. Grupo SQL inicial alcanzo180s sin resultado completo; grupos dirigidos posteriores completos. Corregida validacion accepted para no exigir confirmacion a aperturas normales. Migracion97 aditiva SOLO3318 tras respaldo+SHA256:134tablas/345FK/100migraciones/0pendientes, conteos seis tablas intactos, scopes historicos null y0huerfanos nuevos, backend200. No datos comerciales reales creados ni XAMPP intervenido. Falta continuidad restringida de obligaciones de proveedores/custodia y primer registro de cuentas por pagar; E4/BE/fase5 abiertos.


## Bloque prioritario Nexora Payments y Capture

| Tarea | Estado | Alcance | Dependencia |
| --- | --- | --- | --- |
| PAY-01 | COMPLETED | Revision dirigida y diagnostico Louis | 5-E4C3B |
| PAY-02 | COMPLETED | Configuracion y activacion de metodos | PAY-01 |
| PAY-03 | IN_PROGRESS | Cuentas receptoras y datafonos | PAY-02 |
| PAY-04 | PENDING | Capacidades comerciales Cloud | PAY-03 |
| PAY-05 | PENDING | Comprobantes privados | PAY-04 |
| PAY-06 | PENDING | Capture QR temporal | PAY-05 |
| PAY-07 | PENDING | Telefonos vinculados | PAY-06 |
| PAY-08 | PENDING | Solicitudes y verificacion previa | PAY-07 |
| PAY-09 | PENDING | Tiempo real y recuperacion | PAY-08 |
| PAY-10 | PENDING | Integracion Terminal y canales | PAY-09 |
| PAY-11 | PENDING | Parciales/mixtos/devoluciones | PAY-10 |
| PAY-12 | PENDING | Arqueo/cierre/conciliacion | PAY-11 |
| PAY-13 | PENDING | Informes/permisos/auditoria | PAY-12 |
| PAY-14 | PENDING | Studio | PAY-13 |
| PAY-15 | PENDING | Configuracion Louis Pizza | PAY-14 |
| PAY-16 | PENDING | Estabilizacion integral dirigida | PAY-15 |


| PAY-02A | COMPLETED | Plantillas manuales, historial y activacion segura/idempotente | PAY-01 |

PAY-01 COMPLETED y PAY-02A COMPLETED (0.34.0): revision dirigida confirma que Louis tenant1 solo tenia cash; motor non_cash/abonos/mixtos/devoluciones y revision posterior ya existen. Plantillas Transferencia/Datafono crean metodos manuales por servicio existente; UI Configuracion enlaza misma seccion, edicion con UUID/reintento DTO congelado y Modal bloqueado. Historial pagina20 reutiliza AuditLog, snapshots nuevos antes/despues, actorID/fecha; eventos antiguos sin detalle no se reconstruyen ni muestran IP. Permitir desactivar efectivo si queda otro metodo activo; Tenant lock protege ultimo activo en carrera. kind/codigo siguen inmutables. SQL22/307 (incluye carrera, ACL, aislamiento, rollback y revisiones existentes), Chromium1/27s y revision visual; build/TS/Pint/Prettier aprobados. Louis configurado con3 metodos activos tras backup logico+SHA256/identidad3318, sin ventas/pagos/pedidos/empresa extra. Sin migracion:134tablas/345FK/100migraciones/0pendientes; XAMPP intacto. PAY-02 padre y bloque integral siguen abiertos.

Seguir PAY-02B: iconos/colores/orden, restricciones sucursal/canal, requisitos/permisos de uso y parciales/mixtos validados en kernel; no exponer switches sin efecto. PAY-03 cuentas receptoras/datafonos con snapshots historicos y datos demo identificados; PAY-04 capacidades Cloud subordinadas/limites explicitos sin alterar contratos previos. PAY-05 evidencia privada validada/comprimida/sin metadatos, sin imagenes en Git. PAY-06 QR impredecible de uso limitado,5min inicial configurable y URL movil accesible validada (no localhost/tunel externo); PAY-07 sesiones auxiliares independientes sin licencia POS adicional por defecto. PAY-08 solicitud pendiente NO Payment: aprobacion atomica una vez por motor existente, no ingreso/saldo/puntos antes de aprobar; separacion de aprobador configurable y revalidacion de saldo/configuracion/caja. PAY-09 eventos privados minimos/polling; PAY10..14 terminal/canales, dinero, cierre sin cambios tardios silenciosos, conciliacion real e informes/Studio sin evadir reglas. PAY-15 Louis parcial solo metodos manuales: faltan receptores/dispositivos demo, derechos Cloud y pruebas modo obligatorio/directo. PAY-16 estabilizacion/Android-iPhone fisicos pendientes. No generar30dias ni reanudar Cloud hasta cerrar bloque; despues retomar5-E4 proveedores/custodia/BE.


| PAY-02B | COMPLETED | Reglas de uso y presentacion aplicadas al motor real | PAY-02A |

PAY-02B COMPLETED: configuracion schema1 por metodo (icono/color/orden, sucursales/canales, permiso adicional, referencia opcional/requerida, saldo parcial y mezcla) validada en servidor. Selector contextual y botones reales usan configuracion; motor RecordPayments valida bajo locks, conserva snapshot nuevo por pago y respeta no-mezcla anterior. Parcial deshabilitado exige saldar en mismo envio, no prohibe dividir entre metodos si mezcla autorizada. Legado null mantiene comportamiento y devoluciones no consultan nuevas restricciones. SQL43/561 y Chromium2 (29.7s/21.5s), build/TS/Pint/vista aprobados. Migracion98 SOLO3318 tras backup+SHA256:134tablas/345FK/101migraciones/0pendientes, seis conteos intactos/configuraciones historicas null. Sin nuevos pagos reales ni cambios XAMPP. Seguir PAY-03; comprobantes/solicitudes previas/Capture aun pendientes, no retomar Cloud ni generar30dias.

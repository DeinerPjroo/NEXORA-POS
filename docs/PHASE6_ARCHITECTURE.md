22dic2026 /0.45.0:6-B1 base de distribucion/supervision implementada y validada en desarrollo aislado; no activacion de autoridad local. [Alcance, pruebas y limites](PHASE6_B1_LOCAL_SERVER.md). SQL compartido de laboratorio gestionado externamente; no se crea otra instancia permanente. NO6-B2.

22dic2026 /0.44.0: recuperacion operativa COMPLETED y6-A4 cerrado en alcance de evaluacion. Retirada SOLO working10 autorizada:952184832bytes liberados, logs/config/manifiesto conservados. Principal NUEVA MariaDB11.4.14/3323, .runtime/main11-3323-20261222/data; original3318 offline412SHA intactos. SQL/ZIP/3322/mapas6-A3/XAMPP protegidos;152tablas646943filas/417FK0huerfanos/115migraciones iguales antes/despues reinicio.2712ventas/2921pagos/253133500COP,devuelto84000,neto253049500; cobro17dic11:54:04 conservado.590comprobantes verificados. Login normal Chrome:Terminal/AdminAnalytics/Cloudlogin/Public y reporte visible2712 aprobado,0pageerrors. Guardas3tests60aserciones/Pint/AST/sintaxis aprobados; no suites generales ni migracion113 ni nuevas ventas. Electron preferente aprobado; NO6-B1. [Detalle](MAIN11_PROMOTION_20261222.md).

Estado vigente: este cierre sustituye los bloqueos y autorizaciones pendientes historicos descritos debajo.

18dic2026 /0.44.0-alpha.2: recuperacion SOLO copias completada. Original3318 412archivos SHA256 intactos,ZIP74265633bytes verificado. Copia10.4/3323 arranque/auth/CHECK/apagado/reinicio limpio y apagada final; sin force_recovery/REPAIR. Dump actual437549891bytes restaurado en esquema NUEVO11.4/3322:152hashes/646943filas/417FK/0huerfanos/115migraciones iguales;11hashes operativos6-A3 intactos.2712ventas/2921pagos,253133500COP,84devoluciones/84000COP; ultimo cobro17dic recuperado. Causa APPCRASH0x80000003 NO determinada; no atribuir XAMPP/buffer. Original3318 sigue offline,3321 no intervenido. Electron preferente aprobado;A4 consolidado sin entrega estable/merge/B1. Promocion11.4 propuesta NO autorizada;~1.58GiB libres bloquean nuevas copias grandes. Iniciador3318 agrega guarda2GiB/ready20s/error sin reinicios, probada guarda sin arrancar original. [Informe](INFRASTRUCTURE_RECOVERY_20261218.md).

6-A4 / 0.44.0-alpha.1 (18dic2026): evaluacion experimental Electron/Tauri ejecutada con React/Laravel reales y SQLite ficticia exclusiva. Medianas terminal Electron12,98s/RSS433,55MiB, Tauri15,40s/489,46MiB; EXE158675953/3044085bytes, no firmados/instalados. Seguridad y transporte dirigidos, PDF58/80 y ESC/POS simulado; no impresion fisica/Sync/TLS/MFA certificados. Integridad fixture OK/0FK,4pedidos/2ventas/2pagos. Recomendacion provisional Electron. BLOQUEADO cierre estable:3318 no ready tras unico arranque normal/APPCRASH0x80000003 PID7636;3321 guarda proceso ambiguo. Sin reinicios repetidos/reparacion, SQL existente ni cambios XAMPP. Preservar todos los originales/runtime. 6-A3 sigue ultimo completado; NO iniciar6-B1 hasta disponibilidad principal y aprobacion. Detalles: [evaluacion](PHASE6_A4_DESKTOP_EVALUATION.md).

6-A3/0.43.0: identidad global implementada EXCLUSIVAMENTE en sandbox3322, sin modificar IDs/APIs principales. [Registro, pruebas y limites](PHASE6_A3_IDENTITIES.md). El resto de la arquitectura siguiente sigue siendo diseno: no Sync/Desktop/Mobile/produccion.6-A4 requiere aprobacion.

# Fase 6 · arquitectura propuesta

Estado: **ORIENTACIÓN APROBADA / 6-A1 ESPECIFICADO, NO IMPLEMENTADO**. Referencia0.41.0 / 17diciembre2026. El propietario aprobó la orientación y exclusivamente6-A1; no autorizó instalaciones, motores ni aplicaciones. Cloud quedó cerrado funcionalmente mediante [CLOUD_STABILIZATION.md](CLOUD_STABILIZATION.md); sus requisitos de producción siguen pendientes. Especificación detallada: [fundamentos6-A1](PHASE6_A1_FOUNDATIONS.md) y [contratos6-A1](PHASE6_A1_PROTOCOL.md).

## Decisiones propuestas

1. Conservar un único núcleo Laravel para pedidos, caja, pagos, inventario y permisos. React/TypeScript se reutiliza en escritorio y web. Ningún renderer, teléfono ni proceso Node calcula o registra dinero por su cuenta.
2. Prever un **servidor local por sucursal para B/C**, con Laravel, SQL InnoDB y almacenamiento privado. Mantendría la operación por LAN durante cortes de Internet. **A/Web conserva autoridad en Cloud sin servidor local obligatorio.** Desktop sería cliente del escritor asignado, no su proceso padre ni la base de cada cajero.
3. Probar primero **Electron para Windows**, con Tauri como alternativa comparada. La decisión definitiva requiere medidas y hardware real, no una instalación autorizada por este documento.
4. Evaluar **MariaDB LTS con soporte vigente** para la nueva distribución local, por afinidad con el dominio SQL actual. MySQL LTS es alternativa. No elegir MariaDB10.4 para producción ni reemplazar 3318/3321 en este trabajo.
5. Una única autoridad financiera activa por sucursal. Sync transmite hechos ya comprometidos y propuestas versionadas; no vuelve a cobrar ni reproduce indiscriminadamente comandos financieros en ambos extremos.
6. React Native con Expo Development Builds es la primera alternativa móvil a evaluar. Comparte contratos/tipos y servicios, no exige compartir los componentes DOM de React.

Estas son decisiones de ingeniería propuestas. No son mediciones, garantías de compatibilidad ni capacidades comerciales ya disponibles.

## Modalidades consolidadas en6-A1

A/Web opera en Internet con escritor Cloud. B/Local+Cloud opera con escritor local y sincronización posterior. C/Local permanente es una modalidad futura de derechos adquiridos sin mensualidad obligatoria para esas funciones, con Cloud/actualizaciones/soporte separados. No existe todavía motor perpetuo. Las tres usan el mismo núcleo; no se permite elegir Cloud como escritor alternativo ante una caída del local. Ventanas24h/72h/7d/15d/30d son opciones por evaluar, ninguna predeterminada/aplicada. La matriz completa por recurso, políticas, amenazas y presupuestos está en [6-A1](PHASE6_A1_FOUNDATIONS.md).

## Componentes y límites

Estos diagramas muestran la topología B y, con Cloud opcional, C. En A los clientes empresariales se conectan a Laravel Cloud como escritor, sin la topología local. Las cuentas de plataforma permanecen separadas en todos los casos.

```mermaid
flowchart TB
  subgraph Cloud[Entorno Cloud]
    Public[Sitio comercial]
    Platform[Cloud: contratos, licencias y soporte]
    Enterprise[Admin remoto y Analytics]
    Gateway[API Sync: Inbox y confirmaciones]
    Replica[Proyecciones operativas por origen]
    PrivateCloud[Adjuntos privados]
    Public --> Platform
    Platform --> Gateway
    Gateway --> Replica
    Replica --> Enterprise
    Gateway --> PrivateCloud
  end
  subgraph Branch[Sucursal: red local]
    Desktop[Desktop: React en Electron]
    Browser[Terminal y Admin web]
    Kitchen[Kitchen KDS]
    Mobile[Mobile y Capture]
    Edge[Servidor Laravel local]
    SQL[SQL InnoDB local]
    Files[Archivos privados y manifiestos]
    Outbox[Outbox y worker Sync]
    Print[Print: cola y adaptadores]
    Desktop --> Edge
    Browser --> Edge
    Kitchen --> Edge
    Mobile --> Edge
    Edge --> SQL
    Edge --> Files
    SQL --> Outbox
    Edge --> Print
  end
  Outbox <-->|HTTPS autenticado, cuando exista Internet| Gateway
  Print --> Hardware[Impresoras y cajón autorizados]
```

El diagrama no incorpora Site/Cloud dentro del servidor local ni expone SQL a los clientes. Cloud conserva su identidad; sus cuentas, secretos y conversaciones no se distribuyen al restaurante. El Admin local conserva el mismo control empresarial y de sucursal, sin acceso a gestión de plataforma.

```mermaid
flowchart LR
  WAN[Internet / Cloud] <-->|TLS saliente| Proxy[Host local: HTTPS y WSS]
  subgraph Host[Windows de sucursal]
    Proxy --> PHP[Runtime PHP y Laravel]
    PHP --> DB[SQL: solo loopback]
    PHP --> Storage[Disco privado]
    Worker[Workers Sync y Print] --> DB
    Worker --> Storage
  end
  POS[PC de caja y secundarios] -->|LAN HTTPS| Proxy
  Phones[Tablets y teléfonos] -->|WiFi HTTPS| Proxy
  KDS[Pantallas Kitchen] -->|LAN WSS y HTTPS| Proxy
  Worker --> Printers[USB o red: impresoras permitidas]
```

Instalación futura: distribución propia bajo un directorio de instancia con UUID, datos fuera del directorio público, cuentas de servicio con privilegios mínimos, puertos comprobados y configuración por instancia. No depender de XAMPP, PATH global ni servidores compartidos. Un servicio o supervisor independiente mantiene Laravel/SQL/colas aunque se cierre Desktop. Los puertos y cambios de firewall se aprueban durante el futuro instalador; este diseño no modifica ninguno.

Hipótesis para el piloto: equipo de cuatro núcleos, 8GiB RAM, SSD, UPS, red cableada para servidor/cajas y WiFi estable para móviles. No son mínimos comerciales verificados. Medir con 1/5/10 terminales antes de publicar requisitos. El servidor es un punto único de fallo inicial; Internet caído y servidor averiado son situaciones distintas.

## Comparación tecnológica

| Opción de escritorio | Ventajas para Nexora | Costos y riesgos | Decisión propuesta |
| --- | --- | --- | --- |
| Electron | React actual, motor Chromium distribuido, Node ya conocido en herramientas; API de impresión por dispositivo/silenciosa | Tamaño y RAM a medir; mantener actualizaciones de Chromium/Node y minimizar IPC | Primer PoC por coherencia del render y camino de impresión; no selección irrevocable |
| Tauri | React en WebView del SO; núcleo y permisos de comandos acotables | Añade Rust y dependencia del WebView del equipo; impresión/hardware requieren validar adaptadores; no asumir mejor RAM sin medir | Segundo PoC si incumple presupuesto Electron o aporta ventaja demostrable |
| Navegador/PWA | Menor distribución; reutilización directa para mesas y KDS | No garantiza impresión silenciosa, servicios del sistema ni acceso USB uniforme | Cliente LAN complementario; no reemplaza Print/servidor |
| .NET/WebView2 | Integración Windows y servicios nativos posible | Otra capa y toolchain, puente propio y mantenimiento | Reserva si los PoC anteriores no cumplen hardware |

La [documentación de Electron](https://www.electronjs.org/docs/latest/tutorial/security) exige tratar sus privilegios como una superficie adicional: renderer aislado/sandbox, `nodeIntegration` deshabilitado, `contextIsolation`, CSP, navegación restringida y validación del emisor IPC. La API [webContents.print](https://www.electronjs.org/docs/latest/api/web-contents#contentsprintoptions-callback) ofrece selección de dispositivo y modo silencioso; su resultado no demuestra que el papel salió físicamente. Tauri usa [WebViews del sistema y un proceso principal separado](https://v2.tauri.app/concept/process-model/). Las preferencias de este documento son inferencias para Nexora, no benchmarks publicados.

| Base local | Concurrencia e integridad | Operación y compatibilidad | Uso propuesto |
| --- | --- | --- | --- |
| MariaDB LTS / InnoDB | Transacciones, FK, DECIMAL, locks servidor | Próxima al entorno existente; validar JSON, CHECK, collations, índices, timezone y migraciones en versión soportada | Autoridad de sucursal con varios terminales |
| MySQL LTS / InnoDB | Misma clase de garantías, no equivalencia automática | Diferencias JSON/DDL/modos SQL y herramienta de respaldo; requiere matriz dirigida | Alternativa si compatibilidad y distribución resultan mejores |
| SQLite | Transaccional, FK configurables; un escritor simultáneo por archivo | Fácil de distribuir, pero NUMERIC no equivale a DECIMAL servidor; no compartir archivo por SMB | Caché y borradores/cola de propuestas en móvil; no segunda contabilidad |
| Híbrida | SQL servidor para compromisos; SQLite por dispositivo para preparación | Más estados de sincronización, límites explícitos | Opción elegida conceptualmente; no copiar tablas financieras editables al teléfono |

SQLite documenta la [diferencia entre uso embebido y servidor multiusuario](https://www.sqlite.org/whentouse.html) y las [limitaciones de coma flotante](https://www.sqlite.org/floatingpoint.html). Por eso se preservan BCMath, cadenas decimales y las escalas del dominio; para cachés se usan cadenas o enteros con escala explícita y límites de desbordamiento, nunca `REAL` para sumar dinero. La versión SQL definitiva se fija con la [política oficial de mantenimiento](https://mariadb.org/about/#maintenance-policy) vigente al ejecutar el futuro piloto, no por el último número publicado.

## Continuidad sin Internet

| Operación | LAN disponible, Internet caído | Dispositivo sin LAN ni acceso al servidor |
| --- | --- | --- |
| Login | Cuenta previamente aprovisionada, política local vigente, contraseña/PIN/MFA según el perfil actual | No alta ni elevación; desbloqueo de borrador según política de dispositivo, sin sesión financiera nueva |
| Caja, mesa, pedido, comanda/KDS | Comando validado y comprometido por Laravel local; otros terminales reciben actualización LAN | Borrador pendiente; no anunciar pedido confirmado ni cocina notificada |
| Recogidas/domicilios/reservas | Flujos locales existentes y asignaciones conocidas | Propuestas/notas/evidencia; aceptación posterior explícita, sin prometer reserva de mesa o stock |
| Efectivo/abonos/mixtos manuales | Registro por servicios existentes, derechos y revisión; una confirmación local única | No cobro definitivo ni apertura de caja desde una cola ciega |
| Transferencia/datáfono manual | Registrar declaración/evidencia según configuración; no confirmar banco | Fotografía pendiente de envío, nunca pago aprobado automáticamente |
| Inventario, recetas y cierre | Consumo/caja de la sucursal con versiones locales aceptadas | Sin editar stock global ni cerrar caja en una réplica personal |
| Banco, pasarela, DIAN, mensajes | Pendientes hasta conexión con servicio externo; recibo interno conserva naturaleza | Sin servicio disponible ni confirmaciones simuladas |

No se requiere que cada PC disponga de Internet si llega al servidor local. Sin LAN, el móvil puede preparar información, pero no resolver saldos/cupos concurrentes. La primera instalación, aprovisionamiento comercial, emparejamiento inicial y actualización de revocaciones requieren una conexión segura autorizada. Nunca copiar credenciales Cloud al servidor local.

## Autoridad de los datos (resumen B)

La matriz normativa de A/B/C, incluida escritura/lectura/dirección/dependencias/versiones/recuperación/offline para cada recurso solicitado, está en [PHASE6_A1_FOUNDATIONS.md](PHASE6_A1_FOUNDATIONS.md). El resumen siguiente no exige directorio Cloud ni réplica operativa obligatoria para C.

| Información | Autoridad | Regla de recepción/conflicto |
| --- | --- | --- |
| Contratos, módulos, cupos y excepciones | Cloud | Manifiesto firmado/versionado; el cliente no amplía derechos |
| Identidad empresarial/roles | Administración autorizada con política delegada | Grants por sucursal y versiones; cambios offline nunca superan el máximo delegado; Cloud no concede permisos por contratar módulos |
| Catálogo/recetas/precios comunes y plantillas Studio | Publicador empresarial designado | Propuestas versionadas; publicación efectiva aceptada por sucursal; snapshots históricos intactos |
| Mesas, pedidos, KDS, ventas, pagos, devoluciones, caja | Servidor propietario de la sucursal | Único escritor; hechos inmutables; correcciones con motivo/compensación por servicios actuales |
| Stock, lotes y consumo local | Servidor de sucursal | Ledger local; no fusión de existencias por suma de snapshots |
| Transferencias entre sucursales | Coordinación online y registros origen/destino | ID global y etapas despacho/recepción; no duplicar recepción ni permitir transferencia intersede definitiva aislada |
| Fotografías/comprobantes | Archivo original privado con origen y hash | Envío reanudable; recepción validada y vínculos idempotentes; original pendiente retenido hasta ACK durable |
| Analytics consolidado | Proyecciones Cloud de hechos aceptados | Mostrar última secuencia/fecha recibida, desfase y cobertura; cifras pendientes no son un cierre consolidado definitivo |
| Documentos SaaS, soporte Cloud y prospectos | Cloud | Nunca se reproducen en caja local ni se distribuyen indiscriminadamente a sucursales |

## Sync: protocolo propuesto

Los IDs numericos actuales permanecen internos.6-A3 implementa en sandbox un registro separado de UUIDv4 y mapa tenant/instalacion/tipo/ID local, reutilizando UUID previos. Backfill acotado, replay, scopes, indices/FK y restauracion comprobados; no se copian auto-incrementos como identidad global. La migracion113 esta fuera de la ruta ordinaria y NO aplicada3318. El mapa no es transporte, autenticacion, licencia ni activacion de autoridad; ver PHASE6_A3_IDENTITIES.md.

Sobre los servicios `IdempotentOperation`, `CloudLicense`, `CloudEntitlements`, `CashLedger` y auditoría existentes:

1. El dispositivo crea un UUID de comando y congela DTO/revisión. Laravel local valida actor, permisos, sucursal, licencia y concurrencia. Una respuesta perdida se consulta/reintenta con el mismo UUID, no genera un comando nuevo.
2. Una transacción contiene operación de negocio, recibo idempotente, auditoría y registro Outbox. Un replay no genera otro evento. Se mantiene el orden de locks actual; no se llama a Internet dentro del lock financiero.
3. Outbox durable: `event_id`, `command_id`, tenant/branch/node UUID, época de autoridad, secuencia, versión de esquema, recurso/revisión previa/nueva, dependencias, importe como cadena, moneda/escala, fecha de operación y fecha real, hash y autenticación del origen.
4. Worker con reintentos exponenciales/jitter, límite y cuarentena visible. No borrar mensajes con error ni saltar dependencias. Hash de encadenamiento/secuencia detecta huecos y alteraciones, no sustituye permisos ni firma.
5. Cloud autentica instalación/tenant/sucursal/época, valida versión y esquema cerrado. Inbox único por origen/evento; evento con mismo ID y otro hash se rechaza y audita. La proyección y el recibo se comprometen juntos antes del ACK.
6. Para hechos financieros, Cloud **no llama otra vez a cobro/devolución**. Aplica una proyección validada del hecho que ya comprometió la autoridad. Valida sumas/moneda/referencias y conserva evidencia; inconsistencias a cuarentena, sin inventar pagos compensatorios.
7. ACK señala secuencia contigua y hashes recibidos. Adjuntos requieren confirmación propia tras comprobar bytes/hash/enlace privado. Outbox se marca confirmado, no se purga por defecto. Su retención se define y respalda antes de eliminar cualquier evidencia.
8. Cloud envía políticas/catalogación propuestas por una Inbox local independiente. La autoridad local valida revisión, vigencia y permisos delegados antes de aplicarlas; cambios no reescriben tickets ni cierres históricos.

Una cola Laravel y `after_commit` no equivalen por sí solas a un Outbox: se debe demostrar que el hecho de negocio y el mensaje sobreviven juntos a un fallo. La [documentación de colas Laravel](https://laravel.com/docs/13.x/queues#jobs-and-database-transactions) informa sobre despacho asociado a transacciones; el Outbox propuesto agrega persistencia y confirmación entre nodos.

```mermaid
sequenceDiagram
  participant T as Terminal
  participant L as Laravel local
  participant D as SQL local
  participant W as Worker Sync
  participant C as Cloud Inbox
  T->>L: Comando UUID + DTO + revisión
  L->>D: TX negocio + recibo + auditoría + Outbox
  D-->>L: Commit durable
  L-->>T: Resultado confirmado localmente
  W->>D: Leer Outbox pendiente
  W->>C: Evento autenticado + secuencia
  C->>C: TX Inbox + proyección + recibo
  C-->>W: ACK durable
  W->>D: Confirmar secuencia recibida
  Note over W,C: Si se pierde ACK, reenviar el mismo evento, sin duplicar negocio
```

Conflictos: dos cambios de la misma mesa usan revisión y lock; el perdedor refresca sin perder borrador. Un pago duplicado devuelve su recibo; un pago diferente sobre saldo cambiado se rechaza. Un precio posterior no revaloriza la venta anterior. Una venta y su devolución respetan causalidad y límites del pago original. **Nunca última escritura gana** para dinero, stock o ledger.

## Un solo escritor y recuperación de autoridad

El modelo requiere un cambio explícito de propiedad para sucursales que pasen de operar en Cloud a operar localmente: detener nuevos comandos remotos, resolver pedidos/cajas/mensajes pendientes, copiar y verificar la base autorizada, registrar época y confirmar la activación. No operar simultáneamente en ambos motores. Un rollback exige el mismo procedimiento inverso.

No implementar failover automático Cloud/local durante una partición. Un segundo servidor no puede activarse solamente porque el primero no responde. Fencing exige aislar físicamente el anterior o demostrar expiración de su autoridad según protocolo; si no puede probarse, detener nuevas escrituras. Un servidor restaurado/clonado debe detectar identidad duplicada y no habilitar caja. El riesgo no se resuelve con un timestamp de “último visto”.

Varias sucursales tienen orígenes independientes y rangos/UUID propios; Cloud consolida hechos. Una sucursal no consulta directamente SQL de otra, ni comparte archivos de base por LAN/SMB.

## Red, permisos y licencias desconectadas

- Descubrimiento opcional mDNS/QR, con URL manual y dirección reservada como respaldo. El anuncio de red no establece confianza: verificar identidad del servidor, huella/certificado y código temporal de emparejamiento.
- HTTPS/WSS con certificado confiable. Para navegadores móviles, definir dominio administrado/resolución local y certificado aprovisionado antes del corte, o CA local instalada explícitamente. Cámara y confianza TLS deben validarse físicamente; nunca desactivar verificación TLS/ATS globalmente. No inventar dominio ni modificar routers ahora.
- Dispositivos registrados con clave propia, permisos mínimos, tenant/sucursal y revocación. Tokens cortos/audiencia precisa, secretos en almacén del SO; sesiones web con CSRF/SameSite, orígenes exactos y permisos backend. Ningún token concede automáticamente el rol del propietario.
- Un manifiesto firmado contiene instalación, sucursal, versión, derechos, presupuesto de cupos, vigencia máxima offline y claves de verificación. Reutilizar un evaluador de licencias y una fuente de datos tipada; no agregar una bandera HTTP que salte validaciones.
- Cupos globales se reservan por sucursal desde Cloud; dos nodos desconectados no consumen el mismo último cupo. Reducciones no borran empleados, datos ni obligaciones previas; bloquean nueva expansión según política vigente.
- Duración offline/gracia se define comercialmente y debe aprobarse; este documento no modifica contratos ni establece una licencia ilimitada. Al agotarse la ventana: impedir nuevos inicios sujetos al derecho, conservar consulta y atención trazable de compromisos legítimos por el mecanismo existente.
- Revocación remota inmediata es imposible sin conectividad. Acotar la ventana y aplicar al reconectar; una revocación local sí es inmediata. No prometer lo contrario. Reloj firmado/último tiempo confiable y contador monotónico ayudan a detectar rollback; restauración de reloj dudosa requiere revalidación, sin cambiar el reloj del SO.

## Nexora Print y hardware

Backend genera el documento desde snapshot y plantilla versionada de Studio; cliente/servicio recibe solo trabajo autorizado, no comandos arbitrarios. Adaptadores separados para spooler Windows y ESC/POS; USB mediante driver validado, Ethernet/WiFi solo destino de impresora permitido. Medidas 58/80mm requieren validar área imprimible, caracteres, corte, logo, QR y unidades por modelo.

Cola persistente: trabajo UUID, documento/revisión/estación, destino, hash, estado, intentos, responsable y motivo de reimpresión. Transiciones propuestas: pendiente → reservado → enviando → enviado/confirmado por transporte o resultado incierto/fallido. Estas son futuras transiciones de impresión, no estados nuevos de pedidos.

- Despachar por estación después del commit de la comanda, incluyendo solo adiciones/correcciones del dominio existente. El papel no cambia los estados KDS.
- Si el proceso cae después de enviar bytes y antes de registrar ACK, no reimprimir automáticamente. Mostrar resultado incierto; reimpresión explícita marcada COPIA y auditada. No es posible prometer exactamente una impresión física con todos los modelos.
- Un ACK de spooler/TCP no prueba impresión física. Consulta de estado/papel/cajón depende del modelo; usar el [protocolo ESC/POS oficial](https://download4.epson.biz/sec_pubs/pos/reference_en/escpos/realtime_commands.html) solamente en equipos validados.
- Cajón: capacidad explícita/permiso/backend; pulso asociado a evento autorizado, con límite de repetición y auditoría. No abrir por reproducir una página ni por cualquier pago no efectivo.
- Lector de código en modo teclado: validar foco, terminador y caracteres; otros SDK/USB requieren adaptador. Pantalla de cliente: proyección de solo lectura y sin costos/PII innecesarios.

Los comprobantes internos y borradores siguen separados de factura electrónica legal. No se certifica impresora, cajón, balanza, lector ni pantalla en esta fase documental.

## Mobile y Capture

| Perfil | LAN | Remoto con servicios conectados | Sin conexión al servidor |
| --- | --- | --- | --- |
| Mesero | Mesas, modificadores, pedidos y cocina con permisos | Acceso solo si habilitado y canal seguro; no exponer LAN a Internet | Borrador, no mesa/pedido confirmado |
| Cajero autorizado | Terminal/caja mediante Laravel, no motor móvil propio | Restringido por política de sucursal | Sin pagos definitivos nuevos |
| Administrador/propietario | Configuración permitida e informes locales | Analytics consolidado con desfase visible | Consulta mínima almacenada, sin publicar roles/planes |
| Domiciliario | Asignaciones, entregas y rendición existentes | Pasarela autenticada al servidor propietario cuando esté conectado | Notas/fotos pendientes; no saldo rendido o pago confirmado |
| Cocina | KDS/estación y estados autorizados | No se ofrece control remoto por defecto | Estado visible como desconectado; sin aceptar comandos a ciegas |

Expo Go no se toma como prueba de módulos nativos de producción: evaluar [Development Builds](https://docs.expo.dev/develop/development-builds/introduction/) para cámara, notificaciones y hardware. [SecureStore](https://docs.expo.dev/versions/latest/sdk/securestore/) sirve para secretos pequeños, no para almacenar ventas o adjuntos; [React Native](https://reactnative.dev/docs/security) advierte que AsyncStorage no es almacenamiento cifrado. SQLite del dispositivo conserva propuestas y referencias mínimas, cifrado evaluado y sin cálculos financieros duplicados.

Capture conserva sus endpoints, propósito del token, QR temporal, dispositivos, permisos, almacenamiento privado y verificación. El móvil puede abrir ese flujo o usar un adaptador de cámara que suba al mismo servicio; no crear otro backend de fotos. Recepción, aceptación y aprobación de pago son etapas diferentes. Las notificaciones push remotas requieren proveedor/conectividad y autorización futura; el tiempo real LAN no depende de ese proveedor.

## Protección, actualización y respaldo

Disco privado con ACL, cifrado del volumen donde sea viable y claves por instalación/tenant. En Windows, [DPAPI](https://learn.microsoft.com/en-us/windows/win32/api/dpapi/nf-dpapi-cryptprotectdata) puede proteger secretos ligados al usuario/equipo; no basta para restaurarlos en otro equipo. Diseñar envoltura adicional de claves de recuperación cifradas, custodia separada y prueba de restauración. No guardar el único secreto de recuperación en el disco que respalda.

Paquetes/actualizaciones firmados, manifiesto y hash verificados, canales piloto/estable, descarga reanudable y rollback de código compatible. Respaldar antes de migrar; no actualizar durante cierre/cobro activo. Migraciones expand/contract, versión mínima de protocolo y modo lectura ante incompatibilidad. No descargar ni ejecutar scripts por campos CMS/Studio.

Respaldo consistente de SQL + Inbox/Outbox + auditoría + archivos privados + manifiesto de hashes/secuencias + versiones necesarias. Herramienta nativa de backup compatible con el motor, nunca copiar datadir activo como garantía de consistencia. Copias locales y externas cifradas, política de retención aprobada y ensayos en instancia distinta; no purgar el original por defecto.

Recuperación: detener/fencear origen; verificar copia/hash/claves; restaurar en directorio nuevo; CHECK/FK/importes/seq/adjuntos; reactivar únicamente tras resolver autoridad. Reenviar Outbox con los mismos IDs, mantener Inbox y recibos. Una pérdida total del equipo antes de sincronizar o respaldar puede perder operaciones: RPO depende de la protección real, no se promete cero. Evaluar copia LAN secundaria del journal y energía protegida antes de establecer RPO/RTO comerciales.

## Integraciones futuras y dependencias

| Integración futura | Contrato técnico | Dependencias y costos por evaluar |
| --- | --- | --- |
| DIAN | Adaptador de documentos, certificados y estados fiscales; Outbox separado, respuestas auditadas | Habilitación y validación con entorno oficial/proveedor autorizado, certificados, soporte y tarifa contractual; asesoría tributaria actualizada |
| Pasarela/banco | Orden de pago externa e Inbox de webhook firmado, ID externo único, conciliación y reversión por servicio actual | Proveedor, credenciales, comisiones, pruebas y reglas de seguridad; no almacenar PAN/CVV ni aceptar un webhook como sesión de usuario |
| WhatsApp | Cola de mensajes con consentimiento y plantillas aprobadas, sin datos privados en logs | Cuenta comercial/proveedor, autorización de envío, condiciones/tarifas vigentes; no se envía nada ahora |
| Menú/QR cliente | Contexto público temporal limitado a sucursal/mesa, catálogo autorizado | Validar disponibilidad/precio en backend, antispam; QR no equivale a permiso para cobrar ni ocupar mesa |
| Pedido de cliente | Propuesta pendiente que confirma el servidor autorizado | Cupos, abuso, validación por restaurante y futuro canal de pago; no compartir cookies operativas |

La DIAN distingue [habilitación como facturador y modalidades de software](https://www.dian.gov.co/impuestos/factura-electronica/como-hacerlo/Paginas/ser-facturador-electronico.aspx). Este documento no define requisitos legales definitivos ni afirma que Nexora esté habilitado. Ningún proveedor, cuenta, contrato, mensaje, pago ni integración se implementó o contrató.

## Riesgos y aceptación

Riesgos principales: split brain, claves perdidas, reloj/revocación offline, falta de espacio/energía, ACK perdido, impresión incierta, diferencia entre motores, dependencias nativas y soporte Windows, certificados LAN móviles y catálogo multi-sucursal. La mitigación no es desactivar FK, permisos, MFA, CSRF, licencias o auditoría.

Criterios/roadmap detallados: [PHASE6_ROADMAP.md](PHASE6_ROADMAP.md). Las comparaciones se basan en fuentes primarias enlazadas y en el código existente; no se ejecutaron benchmarks ni un prototipo Desktop/Sync/Mobile. Diagramas Mermaid revisados como fuente; no constituyen simulación de resiliencia ni certificación de infraestructura.

6-A1 añadió perfiles de contrato y vectores unsigned con comprobaciones aisladas; no un motor Sync, firma de licencias, parser de red o cliente operativo. Se completa6-A1 y se detiene antes de6-A2, según el apartado15 de la nueva autorización del propietario.

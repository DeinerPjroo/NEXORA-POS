# 0.47.0-alpha.5 - 24dic2026 (experimental)

- Consolidacion6-B2 en desarrolloLAN SamsungS25Ultra/Chrome: confianzaHTTPS,login,QR,WSS,reconexion yrevocacion validados porusuario; registroSQLscoped real.
- Sin nuevas suites/migraciones/mainmerge; limitaciones fisicas restantes explicitas.6-B3 no cerrado y6-B4 no iniciado.

# 0.47.0-alpha.4 - 24dic2026 (experimental)

- ReconexionWSS acotada tras recuperarWiFi, al volver aChrome y antehandshake/heartbeat detenido. Cancela callbacks anteriores y evita reconectar tras revocacion/logout.
- ValidacionfisicaSamsungB2 parcial registrada; reconexion corregida dirigida, pendiente repetir en telefono y revocar. No cierreB2/B3 ni cambios3323.

# 0.47.0-alpha.3 - 23dic2026 (experimental)

- Enrolamiento y recuperacion local con aprobacion administrativa y factores personales, expiracion/replay, revocacion y auditoria.
- MFA existente puede finalizar configuracion en la misma sesion sin reabrir negocio; nueva autorizacion posterior obligatoria.
- UI tactil/temas y persistencia TLS tras reinicio verificadas SOLO3322; principal conservada.6-B2 fisico y6-B3 integral pendientes.

# 0.47.0-alpha.2 - 23 diciembre 2026

- Recepcion local confirmada, recibos durables/replay y reautorizacion versionada; sin importadorCloud definitivo.
- Runtime aislado HTTPS/WSS reinicia sinCloud conservando identidad/sesion y revocaciones; bootCIM/monotonia y guardas de configuracion.
- Consulta administrativa real, migracion118 solo3322 y pruebas dirigidas/concurrencia. Main3323 intacta;6-B2 fisico y6-B3 integral pendientes.

# 0.47.0-alpha.1 - 23 diciembre 2026

- 6-B3 experimental: delegaciones/sesiones locales, permisos reducidos, revocacion y reloj persistido; mismo coreAuth/PIN/MFA.
- Migracion117 solo sandbox3322, sin cambios operativos3323. Pruebas dirigidas y carreras reales, aviso local sin afirmarCloud/Sync.
- B2 fisico pendiente; B3 no cerrado: aprovisionamiento confirmado e integracion runtime pendientes. Main estable conservado.

# 0.46.0-alpha.2 - 22 diciembre 2026

- Endurecimiento autorizado de2PUBLIC scopes3323 conbackupSHA/grants originales protegidos.
- MFACloud conTOTP, recuperacion unica cifrada, QR, sesiones versionadas y auditoria; pruebas dirigidas y carreras reales. Propietario real debe enrolar su autenticador.
- Migracion116 aditiva con respaldo principal previo.6-B2 pendiente; piloto sin renovar;6-B3 preparacion tecnica sin runtime.

# 0.46.0-alpha.1 - 22 diciembre 2026

- 6-B2: gateway HTTPS/WSS sobre servidor existente, NIC explicitas, CA privada DPAPI, descubrimiento DNS-SD y emparejamiento temporal con aprobacion/revocacion.
- Portal azul#1769CB y piloto sintetico3322; pruebas dirigidas automatizadas aprobadas, confianza fisica de telefono pendiente.
- Revision3323 PUBLIC solo lectura; sin migracion, cambios de grants ni operaciones financieras principales. No6-B3.

# 0.45.0 - 22 diciembre 2026

- Consolidacion6-A4/recuperacion en main sin conflictos; fuentes experimentales conservados en su rama.
- 6-B1: paquete privado Laravel/React/PHP8.3.38, supervisor HTTP/worker por usuario, ACL/lease/identidad/puertos, control autenticado y drenaje/reinicio.
- Activacion solo en fixtureB1 registrado vigente3322; DML minimo, sin SQLite ni permisos administrativos. PUBLICtest endurecido solo3322 conbackup verificable.
- Node4casos y nativa final1/17 aprobados; retencion automatica de fixtures exitosos y pruebas fallidas documentadas. No instancia SQL permanente nueva ni migraciones operativas.
- Principal3323 y datos existentes conservados. No activacion operativa/offline ni6-B2.

# 0.44.0 - 22 diciembre 2026

- Recuperacion operativa MariaDB11.4.14 independiente3323; original3318 y respaldos conservados.
- Retirada autorizada solo working10 y evidencia retenida; inicio/apagado/identidad/backup compatibles con instancia nueva.
- Integridad152tablas/417FK/2712ventas/2921pagos,590comprobantes y acceso normal web verificados. Cierre6-A4; no6-B1.

# 0.44.0-alpha.4 - 18 diciembre2026 (WIP)

- Segunda depuracion acotada y retencion integrada3322 verificada1/5, sin ventas.
- Promocion11.4 autorizada condicionalmente; espacio bajo8GiB y retirada especifica pendiente, sin6-B1.

# 0.44.0-alpha.3 - 18 diciembre2026 (WIP)

- Limpieza controlada verificada, sin perdida de recuperacion ni cambios de infraestructura compartida.
- Retencion por registro/lease, evidencias protegidas y presupuestos de espacio; sin promocion/6-B1.

# 0.44.0-alpha.2 - 18 diciembre2026 (WIP)

- Recuperacion aislada y restauracion11.4 verificadas; originales/operaciones recientes conservados.
- Electron preferente aprobado, sin merge/B1/promocion operativa. Guarda de disco y disponibilidad en iniciador existente.

# 0.44.0-alpha.1 - 18 diciembre 2026 (WIP, no entrega estable)

- Laboratorio comparativo aislado Electron/Tauri y evidencia medible, capturas sinteticas y fuentes reproducibles.
- No cambio de UI operativa ni DB principal. Cierre bloqueado por disponibilidad3318; no iniciar6-B1.

## 0.43.0 - 2026-12-17

- Registro UUIDv4 y mapas por empresa/instalacion/tipo/ID local, aditivos y exclusivos de sandbox3322; cuatro tablas nuevas sin modificar APIs ni IDs existentes.
- Backfill acotado/reanudable, scopes, propietario vigente, replay, concurrencia y restauracion con mapas:8casos/319aserciones dirigidos.
- Copia historica482identidades y156tablas restauradas con hashes/FK comprobados;3318 conserva operacion real posterior y simulacion intactas.
- Propuesta6-A4 Electron/Tauri pendiente de autorizacion; no cliente ni Sync implementado.

## 0.42.0 - 2026-12-17

- Evaluacion privada MariaDB11.4.14/3322, guardas y runner por esquema nuevo;3321 sigue como entorno SQL ordinario.
- 115 migraciones,71 pruebas SQL dirigidas y37 aserciones de guardas; respaldo restaurado y reinicio con persistencia comprobados.
- Entorno web recuperado, datos Louis preservados; limitaciones de autenticacion/rendimiento y propuesta6-A3 documentadas.

## 0.41.0 - 2026-12-17

- 6-A1: modalidadesWeb/Local+Cloud/Localpermanente futura, autoridad por recurso, contratos versionados, invariantes ypoliticas offline propuestas sin defaults comerciales.
- Esquemas y8vectores sinteticos unsigned, verificadoraislado39/39; noSync/firmas/licencias ni validacionSQL implementados.
- Amenazas/MFACloud pendiente, presupuestos nomedidos yplan concreto6-A2; detener antesdemotores/aplicaciones/infraestructura no autorizados.

## 0.40.1 - 2026-12-16

- Corregida recuperacion CSRF de sesion Cloud caducada cuando actua limpieza de sesiones; sesiones autenticadas conservadas.
- Historial privado de prospectos sobre auditoria existente, sin nueva tabla.
- Verificacion integrada de Cloud/continuidad, concurrencia y seguridad; padres consolidados y5-STAB cerrado funcionalmente.
- Arquitectura fase6 documentada con comparacion Electron/Tauri, servidor local, Sync, Print, Mobile, seguridad, recuperacion y roadmap; implementacion pendiente de aprobacion.

## 0.40.0 - 2026-12-16

- Sitio comercial publico con identidad oceanica, demostraciones ficticias, soluciones, planes dinamicos y SEO con HTML inicial.
- Sitio web comercial en Cloud: borrador/publicacion, historial, preview y configuracion cerrada auditada.
- Prospectos cifrados con consentimiento, controles antispam y conversion manual reutilizando registro empresarial.
- SQL3321 y navegadores dirigidos aprobados; migracion112 respaldada/aplicada3318 sin modificar operaciones existentes.

## 0.39.4 ? 2026-12-16

- Soporte: consentimiento temporal para diagnostico tecnico acotado, con vencimiento, revocacion, permisos independientes y auditoria. Identidades Cloud/restaurante separadas.
- Admin autoriza al tecnico asignado; Cloud consulta cantidades de salones, mesas y estaciones de la sucursal. No concede operaciones ni acceso financiero.
- SQL3321 dirigido, concurrencia y Chromium aprobados. Migracion111 aplicada3318 con respaldo verificado; datos operativos conservados. Sigue pagina publica5-H.

## 0.39.3 ? 2026-12-16

- Motor privado de pruebas MariaDB oficial10.4.34 en3321; originales3320/3318/XAMPP conservados, sin servicios globales.
- Respaldo cifrado de soporte incluye adjuntos privados y valida integridad; restauracion SQL sintetica15controles y Laravel3/110 aprobados.
- Autorizaciones temporales de soporte siguen pendientes; ver DATABASE_ISOLATION.md para limites y recuperacion.

# Historial de cambios

## 0.39.2 - 2026-12-16

- Avisos de soporte individuales, contadores y lectura auditada que no oculta respuestas posteriores; SQL3320 e interfaz aprobados, migracion110 respaldada.
- Instancia de pruebas3320 nueva y aislada; original con98esquemas y copia diagnostica conservados. No se promovio la copia con discrepancia de registros Aria.
- Guardas, credenciales e iniciadores fijados al nuevo directorio; principal3318 y XAMPP preservados.

## 0.39.1 - 2026-12-16

- Imagenes privadas de soporte en Admin/Cloud: saneado, integridad, limites y descargas auditadas con permisos empresariales.
- Reintentos multipart sin duplicar y limpieza transaccional verificados con SQL3320 e interfaz; migracion109 aditiva respaldada.
- Carpetas de archivos y temporales PHP propias del E2E, sin modificar XAMPP. Avisos y autorizaciones temporales pendientes.

## 0.39.0 - 2026-12-16

- Centro de soporte integrado Admin/Cloud: solicitudes, conversaciones, responsable, estados, resolucion y reapertura auditadas.
- Permisos y aislamiento por sucursal/empresa, revisiones y reintentos sin duplicacion verificados con SQL3320 e interfaz.
- Migracion108 aditiva respaldada; adjuntos, avisos y acceso adicional autorizado pendientes.

## 0.38.4 - 2026-12-16

- Evolucion diaria SaaS por moneda con selector de series, dias negativos y tabla de importes exactos.
- Dashboard comercial 5-F completado y verificado con pruebas SQL3320 e interfaz dirigidas. Sin cambios en datos principales.

## 0.38.3 - 2026-12-16

- Dashboard empresarial con estados, vencimientos, renovaciones, cancelaciones, distribucion por planes/modulos y registros operativos.
- Evolucion diaria de altas, filtros por periodo y permisos Cloud verificados. Sin migraciones ni cambios en operaciones empresariales.

## 0.38.2 - 2026-12-16

- MRR/ARR contractuales actuales por moneda y ciclo, independientes de facturacion/cobros y filtros historicos.
- Renovaciones futuras excluidas hasta su vigencia; normalizacion decimal y permisos verificados con SQL3320 e interfaz. Sin migraciones.

## 0.38.1 - 2026-12-16

- Dashboard comercial: documentos, cobros, reversiones y neto por periodo/moneda; deuda pendiente y vencida actuales separadas del filtro.
- Lectura autorizada sin cambios financieros, verificada mediante SQL3320 e interfaz. Metricas MRR/ARR pendientes.

## 0.38.0 - 2026-12-16

- Facturacion interna SaaS: documentos contractuales, abonos manuales, ajustes y reversiones auditadas; filtros e informes Excel/PDF con monedas separadas.
- Permisos de plataforma, idempotencia y concurrencia verificadas en3320; migracion107 aditiva respaldada en3318, sin alterar operaciones empresariales.

## 0.37.4 - 2026-12-15

- Consulta Cloud de licencia consolida derechos efectivos y uso operativo real, reutilizando las mismas reglas y contadores del backend.
- Legado sin contrato, cobertura, permisos y continuidad diferenciados; pruebas dirigidas de aislamiento/cupos/licencias e interfaz aprobadas. Sin migracion ni cambios en datos empresariales.

## 0.37.3 - 2026-12-15

- Recuperacion de efectivo de pagos previos a proveedores mediante caja exclusiva, con seleccion real, remanentes/revisiones y permisos vigentes. Conserva pago original y deuda cerrada.
- Pruebas dirigidas de dinero, aislamiento, auditoria, concurrencia e interfaz aprobadas; sin migracion ni escrituras en3318.

## 0.37.2 - 2026-12-15

- Caja restringida para retorno de fondos y rendicion de cobros previos de repartidores, con consulta real y seleccion de cajas compatibles. Nuevos anticipos exigen derechos comerciales vigentes; continuidad e idempotencia preservadas.
- Pruebas dirigidas de dinero, aislamiento, concurrencia e interfaz aprobadas; sin migracion ni escrituras en la base principal.

## 0.37.1 - 2026-12-15

- Caja restringida para documentos previos de proveedor, con UI integrada y prohibicion de otras operaciones. Sin migracion; pruebas dirigidas de permisos, dinero, concurrencia y navegador aprobadas.

## 0.37.0 - 2026-12-15

- Simulacion integral completada:2700 pedidos/30dias y todos sus dominios relacionados; replay sin duplicados, originales preservados y reportes visibles/verificados.
- Informes admiten5000ventas sin truncar; Terminal/Admin/Analytics comprobados con autenticacion normal. Continuidad Cloud retomada despues del cierre.

## 0.36.3 - 2026-12-15

- Generador integral por dominios y checkpoints; piloto de403 pedidos en3320/394FK/0huerfanos y prueba dirigida1/94 aprobados.
- Indice106 aditivo, limites de informes5000 sin truncar y respaldo cifrado restaurado/verificado. Generacion2700 pedidos iniciada en3318; integridad y UI finales pendientes.

## 0.36.2 - 2026-12-15

- Contexto historico CLI acotado, derechos comerciales actuales, auditoria dual y journal atomico de reanudacion; contratos intactos.
- SQL3320 dirigido1/91 aprobado: preparacion reanudable de directorios, piloto financiero basico y carrera real del journal. Preflight principal autorizado:0 escrituras. Ejecutor/piloto mensual completo, respaldo y2700 pedidos siguen pendientes.

## 0.36.1 - 2026-12-15

- Planificador y preflight de simulacion mensual: calendario reproducible, alcance explicitamente protegido y cero escrituras de negocio.
- Unit2/71 y SQL3320 1/19 aprobados sin operaciones destructivas. Generador/piloto pendientes por criterio de cobertura historica; no hay datos mensuales en Louis.

## 0.36.0 - 2026-12-15

- PAY16 cerrado en alcance fisico Samsung/Chrome confirmado por usuario; iPhone pendiente externo.
- Inicia preparacion segura de simulacion mensual Louis Pizza, antes de retomar Cloud. Sin datos mensuales generados aun.

## 0.35.10 - 2026-12-15

- Capture utiliza bundle compilado sin recarga de desarrollo al reconectar, conservando API y URL existentes. El iniciador compila y sirve sin eliminar builds previos.
- Dos pruebas dirigidas conservan foto tras fondo/offline/online y completan envio/cobro; build/TS aprobados. Aplicado en5198, pendiente confirmacion en camara fisica.

## Validacion dirigida de Payments - 2026-12-14

- Cinco recorridos Chromium y cuatro WebKit aprobados; aprobacion/rechazo movil, fotos y cobros reales del entorno E2E. Carrera SQL3320:1/14 aprobada.
- Transporte HTTP de pruebas conserva cookies y multipart de WebKit; no se modifico el producto ni se validaron camaras fisicas. Version funcional conservada0.35.9; PAY16 sigue abierto por hardware.

## 0.35.9 - 2026-12-14

- Exportacion cifrada disponible en el centro de verificacion para pendientes y rechazados; imagen y formularios se cierran al bloquear sesion.
- Chromium en ancho movil emulado aprobado sin ventas ni movimientos de caja; pruebas fisicas siguen pendientes.

## 0.35.8 - 2026-12-14

- El iniciador backend reutiliza la instancia del mismo proyecto y rechaza puertos ocupados por otros servicios, sin detener procesos.
- Seis pruebas CLI y dos HTTP/9 aserciones aprobadas; inicio real sin nuevos procesos. PAY16 continua pendiente de pruebas fisicas Capture.

## 0.35.7 - 2026-12-14

- Exportacion privada de comprobantes cifrados desde historial; retencion indefinida sin eliminacion automatica.
- Restauracion sintetica verificada exclusivamente en3320 sin ampliar privilegios del runner; configuracion Louis completada con comprobante opcional del datafono.
- SQL2/45 y Chromium aprobados; PAY16 conserva pendientes fisicos expresos.

## 0.35.6 - 2026-12-14

- Cloud Capture consolidado; respaldo cifrado global incluye comprobantes privados con hashes e integridad previa.
- Pruebas Cloud4/67, archivo5/25 y creacion SQL/extraccion1/6 aprobadas en3320. Restauracion SQL completa bloqueada por permisos limitados del runner; PAY05B permanece abierto.

## 0.35.5 - 2026-12-14

- Studio incorpora presentacion segura de cobros: metodos, efectivo recibido, cambio y teclado, con publicacion por roles/dispositivos.
- SQL3320 2/20 y Chromium aprobados; sin cambios financieros ni migraciones.

## 0.35.4 - 2026-12-14

- PAY13 completo funcionalmente: patrones del periodo, Analytics y permisos efectivos de exportacion integrados; consulta y Excel/PDF comparten calculos.
- SQL7/150, moneda aislada unit1/3 y Chromium aprobados. SeguirPAY14; bloque de pagos y fisicos aun pendientes.

## 0.35.3 - 2026-12-14

- PAY13B2: informe real de estados/tiempos de verificacion y uso Capture, con consulta y Excel/PDF; pendientes no cuentan como ingresos y datos privados no se exportan.
- SQL1/39 y Chromium aprobados, sin migracion ni pruebas en principal. PAY13C pendiente.

## 0.35.2 - 2026-12-14

- PAY13B1: consulta de informes y exportacion con permisos independientes, resumen del periodo sin descargar y motor compartido.
- Migracion105 respaldada en3318, grants nuevos solo propietarios; SQL7/143 y Chromium aprobados. Verificacion/Capture analiticos pendientes.

## 0.35.1 - 2026-12-14

- PAY13A: filtros historicos y agrupaciones de cobros en Excel/PDF por metodo, instrumento, sede, usuario o canal, sin duplicar ventas ni mezclar monedas.
- SQL14/290 y Chromium con filtros/PDF aprobados; sin migracion ni pruebas en principal. PAY13B pendiente.

## 0.35.0 - 2026-12-14

- PAY12 completo funcionalmente: conciliacion agrupada atomica con importes observados explicitos y replay exacto, sin modificar dinero.
- SQL13/229 y carrera1/17; Chromium final aprobado. SeguirPAY13; estabilizacion y fisicos completos aun pendientes.

## 0.34.9 - 2026-12-14

- PAY12C2A: totales de cobros, devoluciones y neto por sesion, con subconjuntos de abonos y metodos combinados segun pagos anteriores, sin reclasificar cierres por pagos futuros.
- SQL4/102 y Chromium1 aprobados; sin migracion ni pruebas en principal. Conciliacion agrupada pendiente.

## 0.34.8 - 2026-12-14

- PAY12C1: detalle de instrumentos, comprobantes autorizados y revisiones manuales en historial, Excel y PDF. Preserva importes revisados y advierte revisiones desactualizadas.
- SQL14/305 y Chromium revision/instrumentos-PDF aprobados; sin migracion ni pruebas en principal. PAY12 continua abierto.

## 0.34.7 - 2026-12-14

- PAY12B4: custodia actual de repartidores separada del efectivo de caja y del cierre historico, con autorizacion existente. SQL5/100 y Chromium final1 aprobados.
- Propinas sin asignaciones muestran No disponible. PAY12C conciliacion detallada sigue pendiente.

## 0.34.6 - 2026-12-14

- PAY12B3: asignacion explicita de propinas al cobrar, abonar y devolver; reservas concurrentes protegidas y cierre con importes conocidos separados de historia sin desglose.
- Migracion104 aditiva con respaldo verificado en3318, pruebas SQL solo3320 y flujo Chromium aprobado. PAY12B4 sigue pendiente.

## 0.34.5 - 2026-12-14

- PAY12B2: desglose de efectivo por vinculos reales de cobros, devoluciones y fondos/rendiciones de reparto; no infiere origen por motivos ni duplica ventas. SQL4/97 y Chromium1 aprobados. Propinas explicitas y PAY12 pendientes.

## 0.34.4 - 2026-12-14

- PAY12B1: acceso desde caja a conciliacion con filtro seguro por sesion, incluido en historial y exportaciones. SQL11/208 y Chromium1 aprobados. Propinas explicitas elegidas y pendientes; PAY12 abierto.

## 0.34.3 - 2026-12-14

- Resumen de caja por sesion: efectivo, metodos, devoluciones, pendientes y conciliacion actual separados. Las devoluciones de otra sesion no cambian el cierre original.
- PAY12A verificado con SQL dirigido3/82, Chromium1, compilacion y vista. PAY12 sigue abierto.

## 0.34.2 - 2026-12-14

- PAY11: devolucion total protege verificaciones pendientes; parciales y mixtos conservan saldo, comprobantes e idempotencia. Carrera SQL y flujo efectivo/transferencia/datafono aprobados.
- Contexto actualizado: disco disponible, esquema privado y configuracion real de Louis; pruebas fisicas siguen parciales.

## 0.34.1 - 2026-12-14

- Centro de avisos de pagos en Terminal, con filtros, recuperacion e historial autorizado; sin interrupciones automaticas.
- PAY10 funcional completo. SQL dirigido3/71, Chromium1, compilacion/TypeScript y vista aprobados.
- Pruebas fisicas declaradas: Samsung S25 Ultra/Chrome, vinculacion y camara; envio y finanzas aun pendientes. PAY11 detenido por poco espacio disponible.

## 0.24.0 Â· 2026-11-19

- Inicio y retorno por permisos, sin bucles para operadores sin resumen ni capacidades operativas. Login hidrata perfil una vez y limpia cachÃ© de dominio/mutaciones.
- Sucursal/canal recordados por empresa/usuario en sesiÃ³n del navegador, validados contra sucursales activas; se limpian al logout. MenÃº/pedido mÃ³vil sin perder datos y F2/F8 de foco, sin registro/cobro automÃ¡tico.
- Reintento de pedido incierto preservado incluso al refrescar sucursal retirada; contexto fresco al volver del recibo. Backend financiero sin cambios.
- Dirigidas Chromium inicio/contexto/foundation7 en1.8min, POS3 en1.8min y caso financiero final1 en1.5min aprobados. Build/TypeScript/Prettier/capturas correctos; principal497.72kB/gzip140.95 sin aviso. Padre2.3 completado; siguiente2.4 segÃºn TABLES_PLAN.md.

## 0.23.0 Â· 2026-11-19

- Terminal POS con requisitos de permisos compartidos, estado de caja/configuraciÃ³n, controles tÃ¡ctiles y rutas propias de pedidoâ†’cobroâ†’reciboâ†’nueva operaciÃ³n. Reutiliza los comandos y cÃ¡lculos existentes; recibo local sin habilitar historial a quien no tiene sales.view.
- Resumen de cobro muestra observaciones regulares. Fixture E2E aislado admite permisos reales acotados; guardas de e2e.sqlite conservadas.
- VerificaciÃ³n dirigida: dos casos de permisos/recibo aprobados y caso operativo final aprobado en1.2min tras corregir visualizaciÃ³n de notas. Impuestos mixtos, variantes/preparaciÃ³n/combo promocional, contexto y UUID exactos; venta16.21/caja116.21 sin duplicaciÃ³n. Build/TypeScript/Prettier/PHP-lint fixture y dos capturas correctos; principal494.67kB/gzip139.90. Sin cambios al backend financiero.

## 0.22.0 Â· 2026-11-19

- GalerÃ­a privada de hasta ocho imÃ¡genes, portada y orden explÃ­citos, retiro con siguiente portada y limpieza tras commit. MigraciÃ³n de fotografÃ­a anterior bajo bloqueo, sin mover archivos ni cambiar su URL; compatibilidad de reemplazo/retirada.
- UUID, hash de archivo en servidor, revisiÃ³n/moneda/Tenant lock/Gate/auditorÃ­a/FK; multipart/JSON/DELETE inciertos conservados en useOperation. RecodificaciÃ³n GD y validaciones existentes reutilizadas.
- Dirigidas SQLite galerÃ­a8/121 y legado10/85; MariaDB backfill/FK2/20 y ajuste de bloqueo1/15; interoperabilidad de pruebas2/36. Chromium galerÃ­a/fotografÃ­a/promociones3 en3.3min y galerÃ­a final con miniaturas cargadas1 en1.0min. MigraciÃ³n000022 aplicada, DDL/build/TypeScript/formato y captura mÃ³vil correctos. Esquemas nexora_test_65bda8209625cbc1 y nexora_test_53cb7a4f90607f8a conservados.

## 0.21.0 Â· 2026-11-19

- Promociones de base fija/porcentual por producto/presentaciÃ³n/contexto/fechas locales inclusivas. Una ganadora por especificidad, prioridad y antigÃ¼edad; hasta20 activas, archivo y revisiÃ³n/UUID/moneda/zona/auditorÃ­a/FK propios.
- Interfaz de administraciÃ³n/preparaciÃ³n/carrito/revisiÃ³n/recibo conectada. PriceContextv2 conserva promociÃ³n/base anterior/descuento; adicionales completos y combo raÃ­z una vez con referencias sin promociÃ³n individual. FÃ³rmulas financieras previas conservadas.
- VerificaciÃ³n dirigida: MariaDB PromotionTest8/134 y caso financiero1/35; SQLite permisos/finanzas2/47 y dependencias precios/combos/horarios28/538; Chromium promociones/contexto2 en2.9min. MigraciÃ³n000021 aplicada, DDL/build/TypeScript/formato y dos capturas revisados. Esquemas nexora_test_98f7515a550265ba y nexora_test_7bfd53b7faf48ec2 conservados.
- Protocolo2026-11-19 persistido: pruebas por impacto y cobertura exhaustiva crÃ­tica; suites completas por fase/entrega estable/cambio transversal justificado. SQL dirigido admite --filter restringido sin cambiar aislamiento ni retenciÃ³n.

## 0.20.0 Â· 2026-11-18

- Grupos propios de combo con mÃ­nimos/mÃ¡ximos de alternativas, archivo paginado y lÃ­mites8 grupos/20 alternativas activas; pertenencia estable de componentes y FK tenant/root/group. Revisiones/UUID/moneda/Gate/auditorÃ­a bajo Tenant lock, capacidad mÃ­nima y rollback.
- SelecciÃ³n explÃ­cita versionada2, fijos completos y alternativas/unidades Ãºnicas con lÃ­mites20 por combo/100 por pedido antes de cargar catÃ¡logo completo. Disponibilidad de elecciones sin sustituir opciones cerradas; hojas no elegidas no afectan reparto/precio/impuestos.
- Ficha/selector/preparaciones/revisiÃ³n/carrito/pedido/recibo conectados. Snapshot estructural2 conserva grupos/elecciÃ³n; fijos0.19 siguen contrato/snapshot1 y fÃ³rmulas financieras anteriores. Reintentos conservan cuerpo y resultado tras archivar grupos.
- 242 pruebas/2885 aserciones SQLite y MariaDB, esquema nexora_test_34164beced348cd5 conservado; 23 Playwright completas aprobadas en 18.3 minutos. MigraciÃ³n000020/DDL/doctor/build/TypeScript/Pint/Prettier y revisiÃ³n visual correctos. Pruebas dirigidas durante desarrollo y una regresiÃ³n completa final, reutilizando auditorÃ­as de dependencias0.19 al no cambiar paquetes.
- Padre2.2-D completado con D1/D2. Siguiente2.2-E definido en PROMOTIONS_PLAN.md, sin anunciar promociones implementadas.

## 0.19.0 Â· 2026-11-18

- Combos de composiciÃ³n fija con tipo de producto estable, componentes/presentaciones/unidades/archivo paginado y reparto de precio explÃ­cito equal/proportional. UUID/revisiones/moneda y auditorÃ­a atÃ³micos, sin anidaciÃ³n.
- PreparaciÃ³n por unidad y preview de asignaciones/perfiles, base contextual y adicionales separados; carrito canÃ³nico conserva notas y revisa partes al cambiar contexto.
- Cabecera histÃ³rica append-only y posiciones facturables con reparto exacto a cuatro decimales, FK tenant/order/header y preflight de expansiÃ³n. ProductTaxTotals/SaleTotals mantienen fÃ³rmulas/versiones anteriores.
- Pedido/checkout/recibo agrupan cabecera una vez desde snapshots; replay/cobro/devoluciÃ³n conservan composiciÃ³n e importes tras cambiar catÃ¡logo. MigraciÃ³n000019 y FIXED_COMBOS.md. Alternativas por grupos permanecen en D2.

## 0.18.0 Â· 2026-11-18

- Horarios semanales por producto heredados por presentaciones, polÃ­tica deshabilitada inicialmente y ventanas con archivo/paginaciÃ³n, revisiones/UUID y auditorÃ­a atÃ³mica. LÃ­mite de 28 activas.
- Reloj de servidor y zona empresarial, medianoche explÃ­cita, vigencia del dÃ­a inicial, inicio incluido/final excluido y semÃ¡ntica de hora de pared para cambios estacionales.
- Motivo de cierre en menÃº y elegibilidad derivada sin cambiar flags manuales. OrderPlan comprueba preview/registro y rechaza pedidos nuevos fuera de horario sin perder preparaciones del carrito.
- Snapshot histÃ³rico de instante/zona/ventanas en pedido/checkout/recibo; replay y cobro/devoluciÃ³n permanecen vÃ¡lidos despuÃ©s del cierre. MigraciÃ³n 000018 incremental y AVAILABILITY_SCHEDULES.md.
- expected_timezone detecta formularios abiertos antes de cambiar la zona empresarial; identidad del envÃ­o incierto conservada. Respuestas de fotografÃ­a incluyen elegibilidad del horario y la tabla de variantes identifica su estado manual.

## 0.17.0 Â· 2026-11-18

- Precios explÃ­citos por sucursal/canal de producto o presentaciÃ³n, precedencia determinista y precio base separado. Reglas paginadas, identidad estable, archivo, revisiones, UUID y auditorÃ­a atÃ³micos.
- MigraciÃ³n 000017 con scopes STORED para unicidad real de contextos null y FK tenant/product/variant/branch; metadatos acotados de sucursales para lectores del catÃ¡logo.
- MenÃº, presentaciÃ³n y adicionales resuelven el mismo contexto. OrderPlan comparte validaciÃ³n/cÃ¡lculo entre preview sin escrituras de negocio y registro estricto.
- RevisiÃ³n del carrito al cambiar contexto o recuperar un precio obsoleto, con antes/despuÃ©s, cantidades/notas/selecciones conservadas y envÃ­o bloqueado mientras se revisa. Respuesta incierta conserva contexto y cuerpo/UUID originales.
- Snapshot histÃ³rico de procedencia en pedido, cobro y recibo; cobrar/abonar/devolver no recotiza reglas vigentes. Compatibilidad de lÃ­neas anteriores con snapshot null. Contrato en CONTEXT_PRICES.md; horarios siguen en C2.

## 0.16.0 Â· 2026-11-18

- Grupos propios de producto con mÃ­nimos/mÃ¡ximos, adicionales decimales y exclusiones sin recargo; configuraciÃ³n/archivo paginados, UUID, revisiÃ³n de producto y auditorÃ­a atÃ³micos.
- LÃ­mites de grupos/opciones activos con conservaciÃ³n de archivados y bloqueo de configuraciones obligatorias imposibles. Bindings/FK tenant/product/group y permisos catalog existentes.
- SelecciÃ³n tras presentaciÃ³n, sin opciones automÃ¡ticas, y claves canÃ³nicas para conservar preparaciones distintas en carrito. Precio final por unidad y cantidad con BigInt/BCMath.
- Snapshots de precio base/grupos/opciones en pedido y recibo/impresiÃ³n, heredando impuestos del producto. Renombrar/cambiar precios/archivar no altera pedidos previos ni su replay, abonos, cuentas o devoluciones.
- MigraciÃ³n 000016 incremental y MODIFIERS.md. Carga diferida de historial y panel de producto tras aviso real de tamaÃ±o de bundle; no aÃ±ade paquetes.

## 0.15.0 Â· 2026-11-18

- CategorÃ­as principales/subcategorÃ­as con FK compuesta, revisiÃ³n de padre y bloqueo por empresa; impedir ciclos/tercer nivel o transformar en hija una raÃ­z con subcategorÃ­as.
- Selectores de padre paginados con bÃºsqueda, rutas Principal/SubcategorÃ­a en catÃ¡logo y menÃº, filtros por nivel/principal e inclusiÃ³n de hijas al filtrar productos por raÃ­z.
- Disponibilidad efectiva heredada sin cambiar flags de hijas/productos. Pedidos nuevos verifican padre activo; pedidos anteriores y precios/snapshots se conservan.
- Recurso de categorÃ­a con campos seleccionados y respuestas de creaciÃ³n/ediciÃ³n compatibles. PaginaciÃ³n/cierre/limpiar selecciÃ³n declaran botones auxiliares para formularios con diÃ¡logos.
- MigraciÃ³n 000015 incremental y contrato SUBCATEGORIES.md. No aÃ±ade jerarquÃ­a recursiva arbitraria ni implementa modificadores/combos/promociones.

## 0.14.0 Â· 2026-11-18

- RevisiÃ³n humana no efectiva con estados revisado, diferencia y pendiente, importe observado, referencia/motivo y confirmaciÃ³n explÃ­cita del operador.
- Historial append-only versionado por pago, FK tenant/sale/payment/actor/sucursal y auditorÃ­a atÃ³mica; no cambia pagos, ventas, devoluciones o caja.
- Permiso sales.reconcile, UUID/reintento exacto y revisiÃ³n de venta/manual/neto. Una devoluciÃ³n o un nuevo pago deja obsoletas las declaraciones anteriores sin borrarlas; el replay antiguo no confirma datos nuevos.
- Diferencia firmada BCMath y revisiÃ³n de neto cero; mÃ©todo histÃ³rico aunque estÃ© archivado. GET paginado con sales.view y filtros de estado en servidor.
- Formularios e historial conectados a /ventas/historial; migraciÃ³n 000014 y contrato PAYMENT_REVIEWS.md. No se afirma confirmaciÃ³n de banco o pasarela.

## 0.13.0 Â· 2026-11-18

- Historial paginado por pago con mÃ©todo/referencia/sucursal/cuenta histÃ³ricos, compensaciones acumuladas y neto exacto, sin repetir el total de venta por abono.
- Filtros tenant/sucursal, fecha de registro del pago, tipo de mÃ©todo y referencia literal; resÃºmenes solo de pÃ¡gina agrupados por moneda.
- Fechas en zona de empresa convertidas a la zona SQL existente de la aplicaciÃ³n, con siguiente medianoche excluyente. No se reinterpreta almacenamiento como UTC.
- PaymentBalance/PaymentHistory y recursos de consulta con sales.view; no revelan saldos de caja ni escriben registros financieros. Los comandos de cobro/devoluciÃ³n invalidan la consulta.
- Pantalla /ventas/historial con carga/errores/vacÃ­o, filtros, pÃ¡ginas y enlaces a recibo; sesiÃ³n enlazada solo con cash.view. ResÃºmenes BCMath incluso por encima del lÃ­mite monetario individual.
- MigraciÃ³n 000013 aÃ±ade solo Ã­ndices de consulta. PAYMENT_HISTORY.md aclara acumulados, fechas y alcance; revisiÃ³n manual no efectiva sigue en F2.

## 0.12.0 Â· 2026-11-17

- Perfiles por empresa con 1â€“5 impuestos paralelos, nombre/tasa/modo explÃ­citos, revisiÃ³n/archivo y creaciÃ³n idempotente. Sin tasas legales automÃ¡ticas ni fÃ³rmulas arbitrarias.
- AsignaciÃ³n de producto con FK compuesta; variantes heredan perfil. Snapshot en cada lÃ­nea de pedido y revisiÃ³n independiente de perfil al tomarlo. Cambiar/archivar no reinterpreta pedidos registrados.
- ProductTaxTotals/CentAllocation, versiÃ³n 3 inmutable: reparto exacto de subtotal/descuento por mayores restos, impuestos adicionales por componente y extracciÃ³n/distribuciÃ³n de incluidos sin doble adiciÃ³n.
- Propina participante con perfil de polÃ­tica explÃ­cito y snapshot hasta nueva confirmaciÃ³n; consentimiento y permisos preservados. Cero no produce lÃ­nea de propina.
- ConfiguraciÃ³n, pÃ¡gina/editor/picker de perfiles, catÃ¡logo/pedido y desglose de quote/recibo conectados; abonos/partes/devoluciones preservan el total histÃ³rico.
- MigraciÃ³n 000012 aÃ±ade perfiles/FK y snapshots JSON sin cambiar importes previos. Activar modo por producto exige resolver pedidos legados sin snapshot; no se adivinan tasas.
- Fixture CLI acotado al SQLite E2E canÃ³nico con guardas, login real y sin desactivar lÃ­mites de registro existentes. Contrato y ejemplos en PRODUCT_TAXES.md.

## 0.11.0 Â· 2026-11-17

- Modo global inclusive explÃ­cito: base extraÃ­da half-up del importe participante e impuesto por diferencia, sin aÃ±adirlo otra vez al total.
- Descuento fijo/porcentual antes de extraer base; propina participante ya contiene impuesto en su importe aceptado. Tratamiento/consentimiento siguen explÃ­citos.
- IncludedTax con BCMath/18 decimales y conservaciÃ³n exacta de centavos/precio final. None/exclusive conservan fÃ³rmula anterior.
- MigraciÃ³n 000011 agrega calculation_version=1 al historial; ventas inclusive guardan versiÃ³n 2 inmutable y elegida por servidor.
- ConfiguraciÃ³n y recibo adaptados, con base/impuesto incluido visibles. Abonos, cuentas y devoluciones preservan snapshots ante cambios posteriores.
- Chromium de ajustes ampliado con venta incluida y cambio de configuraciÃ³n sin reinterpretar recibo; sin desactivar validaciones de registro. Alcance/formulas en INCLUDED_TAX.md; varios impuestos por producto siguen pendientes.

## 0.10.0 Â· 2026-11-17

- DivisiÃ³n opcional en 2â€“20 partes iguales antes del primer pago, cotizada en servidor y con centavos sobrantes a las primeras partes. Ninguna parte cero.
- Una venta y un recibo, cuentas append-only y pagos asignados con FK tenant/sale/account. Sin modificar ventas anteriores ni reasignar historia.
- RecordPayments limita acumulados por parte y globales, incluidos lotes mixtos con varias lÃ­neas en una misma cuenta.
- Recibo con importes/pagos/devoluciones/saldos por cuenta, selector de parte en cobro y abonos, y lÃ­mites del borrador con BigInt.
- Devoluciones conservan la cuenta mediante el pago original, sin reabrir deuda. El cierre completo compensa remanentes y cancela partes nunca cobradas.
- MigraciÃ³n 000010 aÃ±ade sale_accounts y account_id nullable en payments sin reinterpretar registros anteriores. Detalles en SPLIT_ACCOUNTS.md; no divide por productos ni emite varios documentos fiscales.

## 0.9.0 Â· 2026-11-17

- Devoluciones parciales por pago original, de 1â€“20 lÃ­neas atÃ³micas, lÃ­mite acumulado, motivo y referencia no efectiva. MÃ©todo histÃ³rico incluso archivado.
- PartialRefund/RecordRefunds y SaleBalance separan pagos brutos, compensaciones, neto, saldo y total original. Devolver no genera ni cancela deuda pendiente.
- Abonos posteriores admitidos si queda saldo tras una devoluciÃ³n parcial. DevoluciÃ³n completa posterior devuelve solo remanentes y cancela explÃ­citamente lo no cobrado.
- Cierre sin dinero remanente valida sesiÃ³n/revisiÃ³n y audita sin inventar movimientos ni compensaciones cero. Historial append-only y FK conservados.
- Formularios de cobro/abono/devoluciÃ³n consultan una revisiÃ³n de caja nueva al abrirse, sin reutilizar cachÃ© de la operaciÃ³n anterior. Reintento incierto congelado y exacto.
- Recibo con importes netos e historial de motivos por devoluciÃ³n, filtros/estado de devoluciÃ³n parcial y vista mÃ³vil.
- MigraciÃ³n incremental 000009 permite varias compensaciones por pago sin cambiar filas ni importes anteriores. Alcance y API en REFUNDS.md.

## 0.8.0 Â· 2026-11-17

- Descuento porcentual de hasta dos decimales, calculado half-up sobre subtotal redondeado; tipo/valor/importe histÃ³ricos y fijo anterior compatible.
- Propinas de importe fijo, voluntarias y deshabilitadas por defecto. HabilitaciÃ³n exige tratamiento de base explÃ­cito y confirmaciÃ³n empresarial, sin polÃ­tica tributaria automÃ¡tica.
- sales.tips y consentimiento del operador obligatorios para propina positiva; confirmaciÃ³n persistida y auditada.
- Total y ajustes fijos desde primer pago, con abonos/mixtos/refund anteriores preservados. Pagos posteriores rechazan cambios de ajustes.
- Refactor de controles de cotizaciÃ³n a SaleAdjustments, recibo con porcentaje/propina y configuraciÃ³n versionada; sin reparto/liquidaciÃ³n a empleados.
- MigraciÃ³n 000008 aplicada en MariaDB: solo nuevos campos/metadatos, sin alterar importes antiguos. Detalles en ADJUSTMENTS.md.

## 0.7.0 Â· 2026-11-17

- Abono inicial opcional con total de venta inmutable y saldo exacto calculado con BCMath.
- Lotes de pagos posteriores/mixtos con revisiÃ³n de venta/saldo/caja, mÃ©todos histÃ³ricos e idempotencia; sobrepago rechazado.
- RecordPayments compartido con el cobro completo anterior; error de lÃ­nea o auditorÃ­a revierte todo el lote.
- Recibos con estados Abonada/Cobrada/Devuelta, importes aplicados/saldo y fechas de cada pago; listas filtradas por saldo pendiente.
- DevoluciÃ³n de todos los cobros por sus mÃ©todos originales, enlace por FK a cada pago, sin devolver saldo nunca cobrado; se registra saldo cancelado aparte.
- MigraciÃ³n 000007 aplicada en MariaDB sin alterar totales, pagos ni recibos anteriores; aliases singulares compatibles y nuevos historiales mÃºltiples.
- Pruebas de abonos/mixtos, conflictos, atomicidad, tenant/permisos, referencia ajena y FK contra pagos de otra venta; recorrido E2E con respuesta perdida y cierre de efectivo.
- Sin propinas, descuento porcentual, selecciÃ³n de devoluciones parciales, cuentas divididas ni confirmaciones de pasarela. ContinÃºa 2.1-C.

## 0.6.0 Â· 2026-11-17

- Continuidad contrastada con origin/main a487f23, sin avances locales posteriores. Nuevos TASKS, PROJECT_STATE, HANDOFF y DECISIONS; protocolo permanente de incrementos y publicaciÃ³n autorizada.
- Pruebas SQL conservan cada esquema aislado nuevo. No ejecutan DROP DATABASE segÃºn instrucciÃ³n vigente; guardas de aislamiento preservadas.
- MÃ©todos de pago por empresa: cÃ³digo/tipo estables, nombre/estado/revisiÃ³n, paginaciÃ³n y creaciÃ³n idempotente. Efectivo principal protegido.
- Cobro manual no efectivo con referencia e importe exacto, snapshot de mÃ©todo/procedencia y sin alterar saldo de efectivo. Compatibilidad del cobro anterior sin mÃ©todo.
- DevoluciÃ³n total por mÃ©todo histÃ³rico, con referencia si no efectivo; conserva el pago y no produce salida de caja para registros no efectivos.
- MigraciÃ³n incremental aplicada en MariaDB, referencias compuestas y recibos anteriores preservados. Sin integraciÃ³n o confirmaciÃ³n de banco/pasarela.

## 0.5.0 Â· 2026-11-17

- ConfiguraciÃ³n explÃ­cita antes del primer cobro: sin impuesto adicional o porcentaje sobre base, revisiÃ³n y redondeo half-up a dos decimales.
- Venta en efectivo desde pedido, descuento fijo con permiso/motivo, cÃ¡lculo de cambio y movimiento por ingreso neto.
- Recibo interno correlativo por empresa, snapshots comerciales/importes, lista filtrada y consulta/impresiÃ³n desde navegador.
- DevoluciÃ³n total Ãºnica con salida compensatoria, motivo y fondos suficientes; admite una caja posterior de la misma sucursal/moneda.
- Venta/pago/caja/pedido/secuencia/auditorÃ­a atÃ³micos, idempotencia y unicidad de venta por pedido. No permite cancelar pedidos vendidos.
- Permisos sales.view/collect/configure/discount/refund, FKs compuestas e historia protegida contra ediciÃ³n/borrado.
- MigraciÃ³n aplicada en MariaDB. Nuevas pruebas cubren cobro/devoluciÃ³n, precisiÃ³n, aislamiento, permisos, conflictos, lÃ­mites y reversiÃ³n si falla auditorÃ­a.
- Sin pagos electrÃ³nicos, impuestos incluidos/mÃºltiples por producto, devoluciÃ³n parcial ni documentos fiscales/DIAN. Alcance en SALES.md.

## 0.4.0 Â· 2026-11-17

- Cajas por sucursal, apertura Ãºnica, movimientos manuales, cierre y arqueo con diferencia firmada. Sin ediciÃ³n o borrado del historial.
- Pedidos con productos/variantes, precios y nombres histÃ³ricos, notas, filtros, preparaciÃ³n, entrega y cancelaciÃ³n motivada.
- Importes calculados con BCMath, lÃ­mites de DECIMAL, revisiÃ³n de caja/pedido, auditorÃ­a y claves idempotentes por empresa.
- Reintento del mismo envÃ­o ante respuesta perdida; recorrido Chromium comprueba que no duplica aperturas.
- Permisos operativos, referencias compuestas, caja principal para sucursales nuevas/existentes y bloqueo de moneda desde el primer registro monetario.
- MigraciÃ³n aplicada en MariaDB; 68 pruebas backend y 416 aserciones aprobadas tanto en SQLite como en un esquema temporal MariaDB.
- Pedidos separados de ventas/pagos: entregar no registra ingresos, impuestos, recibo ni factura. Reglas en OPERATIONS.md.

## 0.3.0 Â· 2026-11-17

- Ficha de producto con fotografÃ­a privada, vista previa, sustituciÃ³n y retirada.
- ValidaciÃ³n de formato/tamaÃ±o/dimensiones y recodificaciÃ³n GD de JPEG/PNG/WebP; rutas generadas por servidor y acceso autenticado.
- Variantes por producto con SKU/barcode, precio/costo DECIMAL y disponibilidad propia; desactivaciÃ³n sin borrar historia.
- CÃ³digos verificados entre productos y variantes bajo bloqueo de empresa, relaciÃ³n compuesta y paginaciÃ³n.
- Revisiones compartidas del producto para datos, fotografÃ­a y variantes. Los formularios conservan la versiÃ³n con la que se abrieron.
- Pruebas de seguridad de archivos, aislamiento, referencias entre productos y ediciÃ³n desde dos pestaÃ±as.
- API de imÃ¡genes responde 401 al perder sesiÃ³n tambiÃ©n sin cabecera JSON; almacenamiento y cachÃ© de E2E aislados del entorno de trabajo.
- MigraciÃ³n aplicada y esquema MySQL Workbench actualizado.

## 0.2.0 Â· 2026-11-17

- CategorÃ­as y productos conectados a API, con bÃºsqueda, filtros, paginaciÃ³n, ediciÃ³n y estados.
- Precios/costos DECIMAL(19,4), valores enviados como cadenas y visualizaciÃ³n sin conversiÃ³n a float.
- SKU y cÃ³digos de barras Ãºnicos por empresa, claves compuestas y costos protegidos por permiso.
- Revisiones de catÃ¡logo, auditorÃ­a transaccional y protecciÃ³n ante cambios de moneda.
- MigraciÃ³n aplicada en MariaDB 10.4.32 y suite validada en una base SQL temporal independiente.
- Pruebas adicionales de catÃ¡logo, aislamiento, precisiÃ³n monetaria y recorrido mÃ³vil.
- Nueva documentaciÃ³n de catÃ¡logo; se mantiene pendiente POS, caja y cobros reales.

## CorrecciÃ³n de arranque local Â· 2026-11-17

- Puerto predeterminado de Laravel cambiado a 8001; el 8000 estÃ¡ ocupado por el proyecto Horizonte.
- Proxy de Vite, APP_URL, dominios de Sanctum y comandos de arranque alineados con el nuevo puerto.
- Sin detener ni modificar el proceso del otro proyecto.

## 0.1.0 Â· 2026-11-17

- InspecciÃ³n de carpeta vacÃ­a, herramientas locales y compatibilidad de versiones.
- DocumentaciÃ³n del requerimiento completo y arquitectura por dominios/fases.
- InicializaciÃ³n Laravel 13 / Sanctum y React 19 / TypeScript / Vite 8 / Tailwind 4.
- Registro empresarial transaccional, sesiones con cookies/CSRF, lÃ­mites de acceso, recuperaciÃ³n y revocaciÃ³n de sesiones.
- Contexto de empresa derivado de la identidad, scopes que fallan cerrado y FKs compuestas.
- Sucursales, roles dinÃ¡micos, catÃ¡logo de permisos y auditorÃ­a administrativa.
- Interfaz en espaÃ±ol con resumen real del espacio, consulta de equipo, configuraciÃ³n y navegaciÃ³n adaptable.
- Identidad visual persistida por empresa, vista previa, historial y control de revisiÃ³n.
- Migraciones y exportaciÃ³n reproducible de DDL para modelado en MySQL Workbench.
- Pruebas backend y E2E en bases SQLite exclusivas; conexiÃ³n del MySQL del usuario pendiente de configuraciÃ³n.

No se declara completada toda la Fase 1 ni implementadas fases posteriores.

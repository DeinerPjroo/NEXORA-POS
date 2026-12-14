# Roadmap de Nexora POS

No hay fechas comerciales comprometidas. Cada etapa depende de pruebas e integridad de la anterior.

| Fase | Entregables | Condición de salida |
| --- | --- | --- |
| 1 · Cimientos | Laravel/React, MySQL, identidad, empresas, sucursales, permisos, aislamiento, diseño y preferencias | Registro completo y sesiones seguras, aislamiento probado con varias empresas, migraciones y pruebas sobre MySQL, instalación reproducible |
| 2 · Operación | Catálogo, dashboard comercial, POS, salones/mesas, pedidos, ventas, pagos y caja | Venta/pago/caja transaccionales, idempotencia, impuestos/rounding definidos, anulaciones compensatorias y E2E operativo |
| 3 · Gestión avanzada | KDS con Reverb, inventario/recetas, compras/proveedores, empleados y reportes | Consumos reproducibles, concurrencia, kardex íntegro, canales privados y métricas desde operaciones reales |
| 4 · Nexora Studio | Editor visual, layouts por rol/dispositivo, widgets, documentos, campos y automatizaciones | Schemas versionados, undo/redo, borradores/publicación, importación/exportación, acciones autorizadas y pruebas de contenido malicioso |
| 5 · Plataforma SaaS | Superadministración, planes/precios/módulos, suscripciones y landing comercial | Restricciones de plan en servidor, auditoría de acceso excepcional, facturacion comercial interna manual, sin cobros reales ni pasarelas y métricas sin datos ajenos expuestos |
| 6 · Expansión | Expo/React Native, Electron/SQLite, offline/sync, QR, domicilios, hardware y DIAN | Pruebas de fallos/conflictos, deduplicación, dispositivos físicos y habilitación real por integración |

## Actualizacion 2026-12-14

Payments prioritario: PAY10 y PAY11 completados funcionalmente; siguiente PAY12. Bloqueo de disco resuelto2026-12-14 (45.86GiB libres; guardia1GiB conservada). SQL solo motor3320, nunca principal3318. Pruebas fisicas Samsung S25 Ultra/Chrome limitadas a vinculacion y toma de foto; PAY16 abierto. Sin simulacion30dias ni retorno Cloud general.

## Prioridad vigente (2026-12-12)

Nexora Payments/Capture es el bloque prioritario antes de retomar Cloud o generar simulaciones de Louis Pizza. Reutilizar pagos, revisiones posteriores, caja, permisos, Reverb y Studio; una solicitud previa pendiente NO es un pago confirmado. Sin bancos/pasarelas/hardware reales, tuneles publicos ni implementacion offline. Cloud se retoma desde5-E4C3B, preservando pendientes proveedores/custodia/BE y fases posteriores. Base3318:100migraciones/134tablas/345FK; XAMPP3308/3306 intocables.

Secuencia: PAY-01 revision dirigida; PAY-02 metodos configurables; PAY-03 cuentas/datafonos; PAY-04 derechos Cloud; PAY-05 evidencia privada; PAY-06 QR temporal; PAY-07 telefono vinculado; PAY-08 solicitudes/verificacion previa; PAY-09 tiempo real; PAY-10 terminal/canales; PAY-11 abonos/mixtos/devoluciones; PAY-12 cierre/conciliacion; PAY-13 informes/ACL/auditoria; PAY-14 Studio; PAY-15 configuracion Louis; PAY-16 estabilizacion dirigida. No marcar capacidades futuras como disponibles ni producir30dias ficticios.

## Siguiente incremento (referencias historicas)

1. Catálogo, caja, pedidos y venta/devolución con métodos manuales ya implementados y migrados. La conexión MariaDB funciona y la suite pasó en un esquema temporal independiente conservado. Alcance en OPERATIONS.md/SALES.md, tareas en TASKS.md y estado en PROJECT_STATE.json.
2. Añadir CI y validación específica de MySQL 8; mantener pruebas SQL aisladas con scripts/test-mysql.php.
3. Completar endurecimiento de identidad: verificación de correo, auditoría de autorización denegada, MFA/PIN y bloqueo según prioridad de operación.
4. Historial de pagos 0.13 y revisión humana no efectiva 0.14 verificados. Continúa catálogo avanzado 2.2, subdividido en CATALOG_ADVANCED_PLAN.md, antes de terminal POS/mesas. Abonos/mixtos operan desde 0.7; ajustes desde 0.8, devoluciones desde 0.9, partes iguales desde 0.10, impuesto incluido global desde 0.11 y perfiles por producto desde 0.12. División por productos/unión de cuentas sigue con POS/mesas. Verificar proveedores reales antes de anunciar confirmación electrónica.
5. Catálogo avanzado2.2 completado: subcategorías0.15, modificadores0.16, precios por contexto0.17, horarios0.18, combos0.19/0.20, promociones0.21 y galería0.22. Sigue terminal POS2.3 (POS_PLAN.md) y salones/mesas2.4. KDS y tiempo real conservan sus permisos y pruebas de concurrencia en fase3.

## Dependencias incorporadas por necesidad

Recharts al existir estadísticas comerciales; dnd-kit para editor de mesas y Studio; Reverb con KDS; Zustand si el estado transitorio de editores lo justifica. React Native, Expo, Electron y adaptadores de impresión en Fase 6. No instalar por adelantado herramientas sin uso actual.

## Inicio progresivo de fase5

5-A identidad de plataforma verificada (sesiones/guard/CSRF/usuarios separados, bootstrap por consola, auditoria y sesiones propias). Activo5-B gestion empresarial sobre Tenant/Branch; despues5-C planes,5-D suscripciones,5-E limites/modulos,5-F dashboard comercial,5-G soporte temporal autorizado y5-H pagina comercial. No afirmar cobros reales, pasarelas, suspension automatica, integraciones no disponibles ni entrega estable global de fases anteriores.


## Ampliacion Cloud 2026-12-11

Prioridad: finalizar5-B2B y gestion5-B, planes configurables/versionados5-C, suscripciones/licencias manuales5-D, derechos centralizados5-E, facturacion SaaS independiente, dashboard5-F, soporte5-G, pagina publica5-H, prospectos y configuracion. Estabilizar fase5 antes de preparar arquitectura fase6; no implementar fase6 sin autorizacion. Compatibilidad explicita para empresas sin suscripcion: ninguna migracion/default debe bloquearlas. Sin precios definitivos, cobros reales, pasarelas, DIAN ni suspension automatica. Estados empresa/suscripcion/licencia/permisos separados. Historial empresarial Cloud disponible; acceso comercial seguro aun pendiente.


Base de gestion empresarial5-B verificada hasta5-B3C (alta/configuracion inicial, metadatos/perfil, sedes/ciclo, historial/resumen). Consulta de derechos comerciales5-BE queda dependiente5-E; no simular licencias. Activo5-C: planes configurables con versiones de condiciones; sin precios predeterminados aprobados ni cobros reales.

2026-12-11:5-DB3318 y5-D1 completados funcionalmente tras promocion aislada/backups/restauracion/integridad/migracion89; seguir5-D2 historial/ciclo manual. Sin contratos reales ni entrega estable general.

5-D2A2 renovacion manual completada: condiciones congeladas/periodos sin solapamiento y vigente/proximo separados; seguir cambios de plan prospectivos, cancelaciones/reactivaciones/gracia/licencias antes de5-E. Sin cobros reales ni suspension automatica.

5-D2B completado: cambio prospectivo de condiciones/plan reutiliza periodos y conserva vigentes/futuros; siguiente cancelacion/reactivacion, gracia/licencias. Sin restricciones operativas5-E ni pagos implementados por este incremento.

5-D2C continuidad de suscripciones completada: cancelacion/reactivacion sin alterar periodos/dinero/acceso empresarial; seguir gracia/licencias explicitas antes de5-E.

5-D2D1 gracias explicitas no monetarias completadas en concesion/vigencia/historia/sustitucion por renovacion; revocacion anticipada pendiente. Seguir licencias/condiciones especiales y derechos5-E, sin cobros ni restricciones operativas automaticas.

5-D2E1 consulta de licencia comercial central completada; incluye version efectiva/modulos/limites/gracia/legado con estados separados. Pendientes excepciones5-D2E2, enforcement5-E y consolidacion5-BE; no aplica restricciones operativas por este incremento.

5-D2E2 COMPLETED funcional: excepciones comerciales append-only por recurso/modulo o limite explicito, vinculadas al periodo efectivo y su ventana (incluida gracia). Conserva plan base; retirada trazable restaura base, no se hereda al renovar. Revision compartida de cuatro diarios, UUID/HMAC/replay exacto, Tenant lock, permisos/scopes/FK/auditoria atomicos; UI conserva payload incierto e historial pagina20. SQL9/265 (aislamiento, rollback y carreras), Chromium1/45.2s con respuesta perdida/retirada/movil, build/TS y revision visual aprobados. Migracion93 SOLO3318 tras respaldo logico+SHA256:132tablas/339FK/96migraciones/0pendientes/0huerfanos; DDL actualizado. Sin excepciones reales creadas ni cambios XAMPP. No aplica controles operativos automaticos: seguir5-E y consolidacion5-BE; D2/fase5 abiertos.

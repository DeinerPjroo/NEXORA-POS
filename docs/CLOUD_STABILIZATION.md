# Nexora Cloud: verificación de cierre

Cierre funcional: 0.40.1, 16 de diciembre de 2026. 5-STAB completado en el alcance existente; no certifica despliegue productivo. Los intentos fallidos se conservan y no se declaran aprobados.

## Alcance y evidencia

| Bloque | Evidencia y criterios comprobados |
| --- | --- |
| Identidad de plataforma | CloudIdentityTest: cookies/sesiones separadas, CSRF obligatorio, roles, credenciales inválidas, inactividad, revocación/auth_version, rate limiting y rollback de auditoría. Recorrido de navegador con sesiones Cloud y restaurante simultáneas. |
| Empresas y sucursales | Directorio/detalle/perfil comercial, administrador explícito, configuración inicial, metadatos, estado y resumen. Permisos propios, identificadores explícitos y protección de operaciones pendientes. Subtareas 5-B3A/B1/B2/C sustentan el cierre de 5-B3B/5-B3/5-B. |
| Planes y contratos | Versiones inmutables, renovación/cambio prospectivo, cancelación/reactivación, gracia, excepciones y licencia efectiva; histórico contractual conservado. 5-D2E1/E2 sustentan 5-D2E; controles operativos posteriores sustentan 5-D. |
| Capacidades y núcleo | Cupos reales de empleados/sucursales/terminales, registro/vinculación/revocación, runtime de Studio y permisos independientes del contrato. Nuevos inicios sujetos a derechos; compromisos previos se atienden con sus condiciones y permisos, sin restaurar derechos generales. |
| Continuidad de caja | 5-E4C3C2A: documento previo de proveedor; B: retorno de fondos y rendición previa; C: recuperación de pago previo a proveedor. Los tres tienen SQL, carreras y UI previas documentadas; el lote integrado vuelve a verificar los servicios y la exclusividad de caja. No representa nuevas compras, anticipos o ventas autorizadas. |
| SaaS | Documentos internos, abonos, ajustes y reversiones append-only, monedas separadas y BCMath. Dashboard distingue MRR/ARR contractual actual, emisión, cobros declarados y cartera actual. No banco, DIAN ni caja del restaurante. |
| Soporte | Conversación, adjuntos saneados privados, avisos individuales y consentimiento técnico temporal. Tenant/sucursal/técnico/permisos actuales, expiración/revocación; cierre/reasignación invalidan acceso, reapertura no lo recupera. Sin suplantación ni acceso operativo general. |
| Sitio comercial | Evidencia 0.40.0 reutilizada para responsive, siete demostraciones ficticias, planes autorizados, comparación, formularios, CMS versionado, SEO y ausencia de llamadas operativas públicas. No se repite el recorrido completo sin cambios de dependencia. |
| Prospectos | Cifrado, consentimiento ligado a política publicada, antispam, deduplicación, estados y conversión manual. Historial por prospecto añadido sobre CloudAuditLog: paginado y autorizado, con actor/fecha/motivo, sin recibos, hashes ni datos de otros prospectos. |

Las pruebas funcionales integradas cubren Terminal, mesas, KDS, recogidas, domicilios, caja, Payments/Capture, inventario/recetas/compras/proveedores, empleados/asistencias, clientes/beneficios, reservas, Studio y Analytics en las interacciones comerciales. Esto no afirma haber repetido todas las suites particulares de esos módulos.

## Seguridad y límites comprobables

- La identidad Cloud no es un usuario de restaurante, no tiene TenantContext implícito y no hereda sus permisos. Contratos, capacidades y configuración no conceden roles.
- El MFA TOTP, códigos de recuperación y bloqueo de pantalla existentes corresponden a cuentas empresariales. Cloud utiliza su identidad independiente con contraseña, sesión corta y revocación; **no se afirma MFA de plataforma implementado**. La autorización6-A1 establece su implementación como requisito previo a producción; plan pendiente `6-SEC-CLOUD-MFA` en [los fundamentos](PHASE6_A1_FOUNDATIONS.md), sin implementar ni alterar guards en este incremento.
- Las autorizaciones de soporte no suplantan al usuario empresarial; solamente habilitan el diagnóstico técnico limitado ya documentado. Adjuntos y comprobantes no tienen URLs públicas.
- La configuración pública tiene esquema cerrado y publicación explícita. Nunca concede derechos, modifica contratos ni admite código ejecutable arbitrario.
- El formulario principal está deshabilitado sin privacidad/tratamiento aprobados. Los legales sintéticos pertenecen exclusivamente a fixtures aislados. No existen precios, contactos o dominios inventados.
- No hay cobros bancarios, correos externos ni generación DIAN en esta verificación.

## Entorno y recuperación

SQL nuevo exclusivamente en MariaDB oficial 10.4.34 privado **3321**, identidad/datadir y recovery0 comprobados por el runner. Los esquemas anteriores se conservan; no fresh/wipe/drop ni reparación de instancias antiguas. La base 3318 se consulta para identidad/migraciones, sin pruebas ni datos nuevos. XAMPP3308/3306 y demás proyectos intactos.

Los recorridos UI reutilizan el SQLite E2E exclusivo y los servidores propios 8011/5199; no prueban sobre Louis Pizza. La clave E2E privada persistente conserva el cifrado entre reinicios. Los procesos principales y los respaldos no se eliminan para liberar espacio.

No se requiere migración para el historial: reutiliza auditoría existente. Reversión por código conserva eventos, publicaciones, prospectos y consentimientos. No utilizar `down` destructivo. Mantener clave de aplicación y copias privadas conforme a los procedimientos existentes.

## Publicación y producción pendientes

El cierre funcional de Cloud no certifica producción. Permanecen: textos legales y políticas de retención aprobados, precios/planes/canales autorizados, dominio y TLS, despliegue/observabilidad, gestión de secretos y claves, respaldos externos con ensayos de recuperación, endurecimiento de identidad Cloud, pruebas de carga, plataforma SQL soportada y hardware validado. MariaDB 10.4 de desarrollo/pruebas no es una selección de producción.

Licencias permanentes se atienden como consulta comercial; no existe motor perpetuo. iPhone/Android físicos no se validan por emular viewport o usar WebKit. No se anuncian Desktop/Mobile/offline como capacidades actuales.

## Resultados de esta ejecución

- Base funcional integrada: 106 casos/2211 aserciones, 105 aprobados inicialmente. El único fallo fue el inicio de sesión tras avanzar días en una prueba de gracia: respuesta 419.
- Causa reproducida con limpieza de sesiones forzada: la fila de una sesión anónima caducada podía eliminarse después de leerse y antes de guardarse, perdiéndose el token CSRF recién emitido. El endpoint CSRF ahora migra el identificador y renueva el token solamente si no hay usuario Cloud autenticado. No cambia la sesión autenticada ni omite CSRF. Reproducción negativa conservada; lote final de sesión/CSRF/gracia **4 casos/83 aserciones aprobado**.
- MFA empresarial, consentimiento/gracia e historial: lote dirigido **15/215 aprobado**. El primer caso de sesión caducada de ese lote realizaba una consulta intermedia que ocultaba la carrera de limpieza; se corrigió el escenario, se reprodujo el fallo y se validó la corrección con el lote anterior. No se usa aquel primer caso como evidencia de corrección.
- Autorizaciones de soporte: **3/27 aprobado**, duración 15/30/60 y rechazo exactamente en el instante de vencimiento.
- Concurrencia integrada: **17/219 aprobado**, planes/suscripciones/gracia, expansión de cupos, terminales, suspensión/sucursal/caja, SaaS, soporte, solicitudes comerciales, conversión y publicación.
- Navegador integrado: 6 de 7 recorridos aprobados inicialmente. El fallo de custodia ocurrió antes de recibirse la lista de domicilios: la traza muestra carga de identidad/contexto y la petición de lista todavía pendiente al cumplirse la espera. El test espera ahora la respuesta real de esa API, conservando todas las comprobaciones financieras. Recorrido dirigido de custodia aprobado en 2,1 minutos y coexistencia de sesiones aprobada en 1,2 minutos; historial de prospectos en validación final.
- TypeScript, compilación, Pint y formato dirigidos aprobados para los cambios realizados. No se repitió la suite completa del producto ni se certificó hardware.

Las evidencias privadas y los intentos fallidos se conservan en `.runtime/cloud-stab-*`. El cierre de 5-STAB espera únicamente la última verificación UI del historial.

3318:152tablas/115migraciones/recovery0 y todos los conteos del snapshot inicial de estabilizacion conservados; cero migraciones nuevas. Identidad3321 oficial/recovery0 confirmada al finalizar SQL. No se repiten restauraciones ni se afirma un respaldo nuevo inexistente.

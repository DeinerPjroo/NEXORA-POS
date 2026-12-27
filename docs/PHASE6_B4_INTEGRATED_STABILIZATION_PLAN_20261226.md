# Preparación del cierre de6-B4 — plan, no ejecución

**Actualización tras autorización selectiva:** se retiraron7 de9 archivos,2 se conservaron por revalidación incompleta; libre observado9.122929GiB. [Resultado, integridad y presupuesto vigente](STORAGE_SELECTIVE_CLEANUP_20261226.md): objetivo completo0.968145GiB incluyendo Firefox privado y ZIP conservado, margen estimado8.154783GiB, todavía sujeto a preparación/medición y autorización. No se ejecutó la prueba integral ni se modificaron guardas/TLS. Las cifras8.83GiB y el presupuesto1GiB de la sección5 inferior son el baseline histórico anterior a esta limpieza.

Base0.48.0-alpha.5, commit `7a9a7c1`, rama `wip/offline-license-b4-0481`. Alcance original de este plan: auditoría focalizada y preparación técnica; la limpieza posterior está documentada arriba. **No prueba integrada, cambio de guardas, implementación de filtros, compilación nueva ni cierre de fase.** No nueva versión/merge/6-B5/offline productivo. Los resultados históricos se reutilizan como antecedentes, no se presentan como prueba integrada nueva.

## 1. Propuesta específica de limpieza

[Lista exacta](STORAGE_EXACT_CANDIDATES_20261226.md) y [manifiesto por archivo](STORAGE_EXACT_CANDIDATES_20261226.json):9 candidatos, con ruta absoluta, bytes lógicos/asignados, SHA256, fuente de regeneración, dependencias, apertura de lectura, vínculos y evidencia a conservar.

| Grupo | Espacio asignado estimado | Condición |
| --- | ---: | --- |
| Dos archivos de código de runtime cerrado y dos PNG duplicados | 5.0625MiB | Fuente local independiente/hash idéntico y metadatos conservados; restaurar código antes de revalidar/arrancar el paquete |
| Cinco archivos de caché de descarga de herramientas A4 | 302.5391MiB | Fuentes oficiales/versiones/hashes fijados; conservar herramientas extraídas/proveniencia; aceptar dependencia de descarga futura |
| Total de los9 candidatos | **307.6016MiB /0.3004GiB** | Estimación, nunca liberación garantizada; requiere autorización expresa y revalidación |

Cuatro archivos adicionales quedan **excluidos**: `.runtime/a4/client/node_modules` es una junction al mismo contenido físico de `frontend/node_modules`. No son copias independientes; no retirar archivos a través del enlace. La estimación provisional353MiB se corrigió después de verificar identidad física. No borrar ni la junction ni directorios de runtime completos.

Los seis puertos de A4/runtime elegidos estaban libres; runtime seleccionado sin supervisor.lock, fixture terminado y cuenta revocada. Las rutas de cinco procesos node/php no resultaron visibles por CIM. La apertura exclusiva de lectura no sustituye identificar procesos ni demuestra que nunca vuelva a usarse un archivo: pendiente revalidar con visibilidad suficiente antes de una eliminación autorizada. Ningún proceso fue detenido. Las22 capturas PNG inspeccionadas en cuatro carpetas PAY16 no aportaron duplicados entre ellas; se conservan trazas/capturas/informes únicos. No se acreditaron temporales propios adicionales seguros.

## 2. Hallazgos que condicionan la prueba integrada

1. **Transporte HTTP frente a guardas CLI.** `Cloud/OfflineCommercialSandbox::guard` y `Identity/RuntimeCommercialGuard::check` exigen `PHP_SAPI === 'cli'`. `local-server/supervisor.mjs` inicia el backend normal con PHP `-S`, cuyo SAPI es `cli-server`. Por lectura del código, las rutas comerciales no pasarían esos guardas en ese transporte. Alpha.5 verificó proyección/guardas y navegador con red sintética; no demostró este recorrido positivo. No se ejecutó aquí una petición de prueba para forzar503.
2. **Registro del escenario.** Las listas cerradas del evaluador, `contract.mjs`, `OfflineCommercialSandbox`, `RuntimeCommercialGuard`, `OfflineLicenseLedger` y `OfflineOperationalContext` autorizan escenarios diferentes. No existe aún una única entrada integrada. No reutilizar manifiestos de ejecuciones anteriores cambiándoles filtro/lease, ni volver a habilitar cuentas/autorizaciones vencidas.
3. **Confianza TLS del navegador.** Debe comprobarse un método soportado para confiar en la CA de laboratorio dentro de un perfil/contexto aislado, sin modificar Windows. No está validado aquí. HTTPS con CA comprobada en Node no demuestra por sí solo confianza del navegador. No usar `ignoreHTTPSErrors`, ignorar certificados globalmente ni aceptar advertencias manualmente como criterio de éxito.
4. **Visibilidad de procesos.** El preflight seguro de SQL/runtime debe poder identificar procesos y puertos. Si necesita una sesión administrativa, solicitar intervención; no saltar la guarda ni detener procesos desconocidos.

Estos son trabajos de preparación pendientes antes de ejecutar la prueba, no permisos para modificar ahora las protecciones. Si el transporte/TLS seguro no puede resolverse dentro del alcance aprobado, el escenario queda bloqueado y6-B4 no se cierra.

## 3. Una única prueba reproducible propuesta

Nombre propuesto: `B4IntegratedStabilizationTest::test_signed_license_panels_and_bounded_continuity`. Un coordinador, un identificador de ejecución, una secuencia de fases y un informe final; no concatenar suites anteriores como sustituto de integración.

### Topología mínima

- Reutilizar exclusivamente MariaDB11.4/3322 existente. Dos esquemas sintéticos nuevos, roles **Cloud** y **Local**, con usuarios DML, APP_KEY, sesiones, prefijos de caché y almacenamiento de ejecución independientes. Ningún acceso cruzado a custodia Cloud, ninguna conexión a3323/3318/XAMPP. No reutilizar bases con cuentas revocadas.
- Un solo paquete inmutable local del commit probado (aproximadamente50–60MiB); Cloud puede reutilizar código/vendor de solo lectura del repositorio, con `useStoragePath` y rutas de caché/bootstrap segregadas antes de arrancar el kernel. Ningún proceso debe escribir cachés/logs en el almacenamiento normal del proyecto. Un único build frontend compartido de solo lectura.
- Reutilizar supervisor/TLS/DPAPI, ceremonias y protocolos existentes. Cloud y Local exponen dos orígenes HTTPS loopback temporales, puertos elegidos tras comprobar disponibilidad. No servicios permanentes, descubrimiento LAN, cambios de firewall o certificados globales.
- Preparar un **adaptador de transporte de pruebas**, pequeño y explícito, entre el HTTPS del laboratorio y los procesos PHP CLI que ya ejercitan el kernel Laravel real. Solo transporta método/ruta/cabeceras/cookies/cuerpo y respuesta real. No decide permisos ni recibe un actor/MFA ficticio del navegador; login, CSRF, sesión y factores pasan por el kernel real. No usar `page.route/fulfill`, `actingAs`, sesiones autenticadas fabricadas ni JSON de éxito sustituto. No basta añadir `cli-server` a un condicional o un flag que omita guardas.
- Registrar únicamente el nuevo caso exacto en las listas de fixtures existentes, con rol de proceso, nonce/lease, SQL3322, tenant/sucursal/instalación y raíz esperada. Este cambio deberá revisarse como parte de la preparación autorizada posterior: no comodines ni excepción productiva. Mantener todas las demás verificaciones y los casos negativos.
- Las finanzas se ejecutan en un proceso **CLI separado**, contra el mismo esquema Local y su receptor/diario reales, con `OfflineOperationalContext::forTest` y la autoridad efímera existente. Resolver claves públicas desde la confianza ya validada del runtime; no construir un verificador con una clave elegida libremente por el test. Nada de autoridad financiera en el proceso que sirve HTTP, ni flags de activación en solicitudes.
- Navegador aislado, dos contextos de cookies y autenticación real de propietario Cloud y propietario/empleado local ficticios. Factores TOTP/códigos de recuperación generados solo para el fixture; no reutilizar MFA de usuarios reales ni registrar secretos en trazas.

### Secuencia y evidencia

| Fase | Acción real | Evidencia/resultado exigido |
| --- | --- | --- |
| 0 | Preflight de identidad3322, hashes del commit/paquete, espacio/RAM/puertos, permisos, raíz TLS y boot Windows | Manifiesto nuevo y acotado; no arrancar si falla identidad, confianza o presupuesto |
| 1 | Crear ambas bases mediante migraciones sandbox normales; sembrar solo datos ficticios mínimos | Dos cuentas/APP_KEY diferentes, cero ventas/pagos iniciales, SELECT cruzado de custodia rechazado |
| 2 | Arrancar Cloud/Local, navegador y TLS verificado | Certificados vigentes/SAN/CA/huellas correctos, dos procesos, cero respuestas simuladas |
| 3 | Login real Cloud con contraseña y MFA; login/enrolamiento local según B3 | Rechazos de contraseña/MFA/permisos incorrectos; sesiones propias y CSRF obligatorio |
| 4 | Desde el panel Cloud: política explícita, instalación, presupuestos finitos, enrolamiento con posesión/huella independiente y manifiesto v1 | Comando/revisión/UUID/auditoría reales, privada Cloud nunca entregada a Local |
| 5 | Recibir v1 por el receptor existente; abrir panel Local conectado al backend real | Misma licencia/instalación/tenant/sucursal/digest; `financial_operations_enabled=false`; módulos/cupos reales |
| 6 | En CLI financiero acotado: pedido100COP, caja1000COP, venta con abono40COP; comprobar cupo y replay | Un pedido, una venta, un pago inicial; admisión original sellada; nuevo recurso sobre cupo rechazado sin residuos |
| 7 | Detener solo Cloud del laboratorio de forma ordenada; consultar panel Local y autenticar empleado autorizado | Sin peticiones obligatorias a Cloud ni acceso remoto; estado obtenido del receptor/SQL local, no caché interceptada |
| 8 | Esperar vencimiento real del contrato ficticio corto; sin cambiar reloj ni Carbon | Panel diferencia vencimiento de cuarentena. CLI rechaza consumos nuevos y admite obligación acreditada; HTTP financiero ordinario continúa denegado |
| 9 | Completar el saldo60COP mediante30 efectivo+30 transferencia registrada manualmente, sin confirmación bancaria ficticia; cerrar caja | Tres pagos que suman100COP, caja1070COP, saldo0; mismo UUID no duplica, error/revisión incorrecta no deja movimientos parciales |
| 10 | Arrancar Cloud; renovar cobertura ficticia por su servicio normal y emitir v2; recibirla | Revisión superior, historia sin reescritura; panel activo, autoridad HTTP aún deshabilitada; revisión vieja rechazada |
| 11 | Reinicio ordenado del runtime Local | Mismos instalación/CA/DPAPI/huellas y revisiones; nuevo PID, boot Windows estable, sin procesos duplicados, sesión revalidada conforme a B3 |
| 12 | Revocar desde panel Cloud; recibir en Local, devolver acuse firmado y registrarlo desde panel Cloud | Revocación emitida/recibida diferenciadas, recibo v2 ligado a operación/digest, consulta/acciones restringidas, presupuesto aún reservado |
| 13 | Intentar liberación antes de que venzan todas las emisiones, luego esperar vencimiento real y solicitar liberación con factores | Primer intento rechazado; segundo libera solo reserva comercial cuando cumple condiciones; no otorga autoridad financiera ni elimina historia |
| 14 | Drenar/terminar solo procesos propios, revocar usuarios SQL temporales y conservar fixtures/evidencia | Cero listeners propios, ningún `kill` MariaDB ni borrado, manifiesto de salida y hashes finales |

El contrato corto se crea **nuevo, ficticio y exclusivamente del fixture**, con vigencia real suficiente para las fases previas (propuesta180s desde que ambos servidores estén listos). La ventana comercial sigue siendo una de las existentes, por ejemplo24h elegida expresamente, limitada por el contrato de prueba. No se reducen ventanas comerciales, no se cambia contrato real ni se mueven relojes. Si los servicios normales no admiten esa precisión temporal, revisar el fixture y detenerse antes de probar; no introducir una excepción de validación para conseguir el vencimiento. La nueva cobertura de renovación tendrá fechas/revisión propias conforme al servicio existente; nunca reactivar autorizaciones históricas.

Identidad temporal: muestras pareadas UTC/monotónico y boot al inicio, antes/después de reinicio y durante la espera. Límite5s intacto; cuarentena genuina obliga a detener y diagnosticar, no a revalidar automáticamente para pasar. No se requiere otro reinicio de Windows.

Reproducción: registrar versión de Node/PHP/MariaDB, commit limpio respecto al código usado, hash de locks/build/paquete, IDs de ambas bases/roles/tenant/sucursal, huellas públicas, UUID/revisiones/digests y tiempos de cada fase. Guardar privados solo en ACL del laboratorio. Un punto durable por fase permite recuperar resultados y detectar una ejecución viva; no reemitir comandos ni repetir ventas al reanudar. Una reejecución completa requiere una nueva identidad de ejecución y nunca borra la anterior.

## 4. Filtros Cloud y aviso del bundle

**Conviene trasladar los filtros al backend antes de la estabilización.** Hoy la consulta pagina100 registros y después el navegador filtra únicamente esos100. No descargar todas las páginas para simular un filtro global.

Preparación propuesta, no implementada:

1. Parámetros cerrados de sucursal, modalidad y estado, validados por backend; empresa fijada por ruta/permisos. Misma consulta filtrada para total y página, orden estable por UUID, máximo100. Cambiar filtros reinicia página y selección; claves de caché incluyen filtros/empresa/usuario.
2. Usar columnas ya existentes para sucursal/estado persistido. Para vencimiento contractual/modalidad, los datos están dentro del JWS; no filtrar decodificando y descargando todos los manifiestos en el navegador ni con SQL artesanal de base64.
3. Proponer proyección de lectura tipada y derivada en la tabla de emisiones existente (modalidad, inicio/fin contractual; deadline ya existe). Escribirla desde los mismos claims validados al emitir. Backfill keyset por lotes pequeños, únicamente sandbox3322 y con firma/identidad históricas comprobadas; fallo/ausencia de evidencia no implica estado activo. No nueva autoridad o licencia paralela. La migración/proyección requiere implementación y validación posteriores, no se ejecuta en esta entrega.
4. Vencimiento contractual y de ventana deben usar una única muestra de tiempo por petición. Revocación/retención de seguridad conservan su precedencia y las reservas; no confundirlas con expiración ni inventar estados persistidos. Conservar permisos, MFA, DTO público y aislamiento.
5. Dentro del mismo fixture, unas103 instalaciones registradas **sin runtime físico ni presupuesto activo** permiten demostrar un resultado fuera de la primera página; solo una instalación real del escenario. Verificar total filtrado, segunda sucursal/empresa ajena, parámetros inválidos y ausencia de descargas masivas. Si la política no permite esos registros, usar un tamaño de página de prueba menor dentro de los límites existentes; nunca saltar cuotas.

Bundle actual consultado sin compilar: `App-IZ7bfdYQ.js`500769bytes, `CloudApplication-CZXVE6CH.js`138072bytes y `OfflineLicensePanel-DRbblM7D.js`37428bytes. El aviso previo de Vite es de tamaño, no un fallo de compilación. Propuesta mínima: carga diferida del panel comercial local, visible solo para sesión local autorizada, con `Suspense/Loading` existente. Revisar después si la dependencia estática de visuales locales sobre el panel Cloud requiere extraer **solo** `OfflineState/BudgetMeter`; no refactor general ni elevar el umbral para esconder el aviso. Un build antes/después tras aprobar el cambio; no prometer reducción exacta antes de medir. Ningún build nuevo ejecutado ahora.

## 5. Presupuesto inicial histórico y condiciones para autorizar ejecución

Lectura actual inicial: aproximadamente8.83GiB libres. RAM consultada:15.34GiB físicos,3.96GiB disponibles en esa muestra. Son valores variables, no reserva garantizada. No se intervino pagefile/hibernación/temporales ajenos ni configuración de Windows.

| Consumo adicional simultáneo previsto | GiB de presupuesto |
| --- | ---: |
| Dos esquemas/fixture y filas mínimas, incluidas instalaciones de filtro | 0.20 |
| Un paquete Local, perfiles/TLS y almacenamiento Cloud segregado; código Cloud compartido de solo lectura | 0.11 |
| Crecimiento posible de temporales/logs compartidos MariaDB3322 | 0.15 |
| Trazas focalizadas, capturas y registros nuevos | 0.10 |
| Build frontend y temporales de compilación propios | 0.02 |
| Checkpoints/metadatos/recibos, sin dump completo | 0.02 |
| Otros transitorios propios | 0.10 |
| Contingencia incluida | 0.30 |
| **Techo de planificación simultáneo** | **1.00** |

Estimación, no benchmark aprobado: los fixtures pequeños recientes y los paquetes existentes respaldan el orden de magnitud; medir tamaño real en la preparación. No copia completa de MariaDB, no dump de principal ni segunda copia completa de código Cloud. Build antes de arrancar los procesos del escenario, no en paralelo con el navegador. Un Chromium/dos contextos; memoria adicional objetivo máximo1.5GiB y preflight de al menos3GiB RAM disponible. No cambiar parámetros MariaDB ni memoria virtual para cumplirlo.

Margen propuesto: conservar **8GiB libres durante y después** del escenario, y exigir al menos9GiB libres al iniciar. Es una guarda conservadora propuesta para esta prueba, no un cambio de política comercial. Con8.83GiB y techo1GiB, mínimo previsto7.83GiB: **no iniciar todavía**. Los5.06MiB de duplicados locales no bastan. Si se autorizaran y verificaran los9 candidatos, el máximo teórico sería9.13GiB antes y8.13GiB después/pico; debe medirse la liberación real y repetir preflight, no asumirla. Cualquier crecimiento externo puede invalidar este margen.

Comprobar libre antes de cada fase y detener ordenadamente procesos propios ante umbral8GiB o crecimiento superior al presupuesto; terminar transacción en curso/drenar antes de apagar, conservar fallo y no reiniciar repetidamente. No borrar evidencia para completar una prueba. Si aparecen nuevas necesidades de copia/descarga, recalcular y pedir aprobación. No hay ejecución autorizada por el solo hecho de alcanzar el espacio.

## 6. Criterios de aceptación para proponer cierre6-B4

- Escenario completo con navegador contra ambos backends reales, TLS confiable sin excepciones amplias y autenticación/MFA/CSRF reales; ningún resultado sustituido por fixture de red.
- Guardia de instalación/empresa/sucursal, APP_KEY y cuentas separadas; permisos negativos, custodia Cloud inaccesible desde Local y ningún secreto en respuesta, DOM, bundles, logs o trazas.
- Aprovisionamiento con posesión y huella independiente; recepción/renovación idempotentes y revisiones monotónicas, diario/DPAPI persistentes tras reinicio; evidencia anterior/revocada no se reactiva.
- Paneles coherentes con receptor/Cloud; filtros globales paginados correctos y sin datos de otra empresa; lectura offline sin consultas obligatorias a Cloud.
- Presupuesto finito, sobreasignación rechazada, reserva no reutilizada por desconexión; revocación/acuse/liberación diferenciados y auditados.
- Vencimiento natural sin reloj alterado; se preservan identidad del boot, tolerancia5s y cuarentena. Las incidencias no se convierten en gracia comercial.
- Continuidad solo para obligación original acreditada y acotada; cantidades/importes/propina si existiera conservados, replay sin duplicados y rollback limpio. Escrituras financieras solo en CLI experimental, negadas en HTTP incluso con licencia activa.
- Conteos/importes esperados de la secuencia, firmas/digests y acciones auditadas comprobados; autoridad efímera terminada en `finally`, sin fuentes de datos reales.
- Arranque/apagado/reinicio ordenados, cero procesos duplicados, memoria/disco dentro del presupuesto, cuentas propias revocadas y evidencia conservada.
- TypeScript/build y navegador dirigido aprobados para los cambios finales; documentar aviso residual del bundle si persistiera.
- Revisión final contra los criterios oficiales A–E y pendientes de B4, distinguiendo dependencia futura de defecto pendiente. Un plan o una prueba parcial no permite cerrar.

## 7. Dependencias productivas que este cierre experimental no resolvería

Custodia HSM/KMS y recuperación independiente, distribución autenticada de raíz/rotaciones, instalación/identidad Windows y recuperación entre hosts, observabilidad/retención/backup externo y restauración probados, TLS/dominio/configuración operativa aprobados, mediciones de carga/hardware y operación soportada. No prometer resistencia absoluta a administrador malicioso, clonación o restauración coordinada.

Autoridad financiera por recurso, fencing, presupuestos online/offline reconciliados, outbox/inbox y sincronización real pertenecen a6-B5 o posteriores y **no se implementan ni se activan aquí**. Comercialización permanente deshabilitada y ventanas sin predeterminado. Cerrar6-B4 experimental no autoriza offline de Louis Pizza, producción, instalador definitivo ni merge con main.

**Punto de espera actualizado:** limpieza selectiva satisfecha en7 archivos;2 conservados por condiciones no comprobadas. Esperar autorización para preparar/ejecutar el escenario integrado con transporte, confianza TLS y guardas revisados. El presupuesto vigente está en el informe enlazado al inicio; se conserva0.48.0-alpha.5 y no se ejecuta todavía la prueba integral.

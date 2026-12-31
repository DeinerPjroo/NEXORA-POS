# 6-B4: reconciliación final de prerrequisitos y presupuesto

31/12/2026. Base `0a7850a0534dc039579bd37ea3d2d4609b067bd4`, rama `wip/offline-license-b4-0481`. Se conserva **0.48.0-alpha.5**, **B4 abierto**, **7/26 (26,92 %)**. Esta revisión no admite una preparación ni el integral 10.

## Resultado de la admisión

**El recorrido completo no cabe en el saldo vigente.** Previsión única recomendada: **419.430.400 bytes (400 MiB)**. Tras liquidar esta revisión, el saldo autenticado es **153.649.152 bytes**; déficit **265.781.248 bytes**. El espacio físico libre se informa por separado y no aumenta ese saldo.

Se propone, sin aplicarlo, un máximo global de **4.026.531.840 bytes (3,75 GiB)**, frente a los **3.758.096.384 bytes (3,5 GiB)** autorizados. No hay autorización operativa, nuevo perfil habilitado ni ampliación automática.

## Siete comprobaciones pequeñas aprobadas

Ejecutable de revisión: `node scripts/review-b4-final-prerequisites.mjs --review-no-sql`. Solo archivos y PHP CLI, sin Laravel/PDO, servicios o conexiones SQL. Es una revisión, no un sello que pueda autorizar operaciones.

| Comprobación | Evidencia y alcance |
| --- | --- |
| Contador autenticado | Cabecera y diario HMAC, enlace SHA al predecesor cerrado; piso **3.599.204.352**. No se reutiliza una cuota cerrada ni se descuenta la reserva fallida de 250 MiB. |
| 24 regresiones existentes | Resultados aprobados y hashes de sus dependencias coinciden. **Cero repeticiones** de esos casos y de las 31 comprobaciones anteriores. |
| Artefacto inmutable | Ruta canónica, manifiesto fijado y prueba nativa completa retenida `94458124` coinciden; **cero copias y cero rehash de sus 10.139 archivos**. |
| Contrato Node/PHP | Ambos lectores coinciden en secuencia y magnitudes del contador. Una muestra unitaria archivada conserva HMAC, secuencia/digest y crecimiento igual al lease; se rechaza por vencida. No se renueva, vuelve a firmar ni habilita ese contexto. |
| DDL y orquestación | Hash de `B4DdlClient.php` enlazado a seis casos previos y fuentes de flujo/contratos sin cambios. Evidencia Local retenida: **125 migraciones, 128 checkpoints, DML y contrato aprobados**. No se ejecutó ninguna migración nueva. |
| Separación código/estado | Ocho fuentes `local-server/` conservan los hashes aprobados. Los puntos de entrada están integrados; su **aceptación operativa real sigue pendiente**. |
| Cierre y controles | Contexto anterior consumido/detenido, controles de continuidad/TLS sin cambios y marcador integral 10 ausente. No se inicia supervisor, heartbeat ni runtime para esta revisión. |

Manifiesto reutilizado SHA-256: `61d47757075debe356ee1dd6f6b53c977bc572fd979aa493c39c06f73e71517e`. Prueba completa retenida SHA-256: `733cb2cea3720a3399828d59398a71bca9a617792cc74ab0c4a20ef99c6a5f09`. La referencia conservada no sustituye una atestación nueva de cada archivo ni promete resistencia a cambios privilegiados.

## Contrato exigido para una futura preparación

1. **Identidad nueva:** UUID, credenciales y claves propias; Local y Cloud aislados; SQL exclusivamente 3322 con autenticación/identidad comprobada al admitir la futura ejecución. Hoy no se abre SQL para verificarlo.
2. **Contador:** enlazar el cierre autenticado de esta revisión; conservar piso histórico, reservas fallidas y high-water. Autorizar expresamente cuota, lease y perfil futuro, iguales en Node/PHP. No usar saldos anteriores ni valores por defecto de perfiles históricos.
3. **Generación coherente:** checkpoint y diario deben pertenecer al mismo contexto, cabecera y lease; HMAC válido, secuencia/digest iguales a la generación estable leída y crecimiento exactamente correspondiente al observado del lease. No admitir disminuciones de high-water o una reserva insuficiente.
4. **Frescura:** antigüedad máxima **10.000 ms**, lectura conjunta acotada **4 intentos / 500 ms**, inventario **5.000 ms**, monitor **100 ms**; rechazo ante inconsistencia, incompletitud, pérdida de comunicación o STOP. No volver a firmar un checkpoint histórico para hacerlo vigente.
5. **DDL:** Local primero y después Cloud, **125 migraciones / 128 checkpoints por slot**. Mantener reserva DDL **96 MiB**, contrato de coordinador y puntos seguros existentes. Esa reserva temporal no se suma como crecimiento persistente al terminar DDL.
6. **Código/estado:** reutilizar por referencia el artefacto aprobado; identidad y `APP_KEY` nuevas; rutas PHP mutables, cachés, sesiones y registros exclusivamente en estado nuevo. No copiar código ni modificar el paquete histórico. Conservar permisos que impiden escritura del código.
7. **Sellos y recursos:** conservar los sellos originales. Crear, solo bajo autorización futura, un sello de prerrequisitos con hashes actuales por componente: flujo/DDL/cargador sin cambios más evidencia del lector actualizado. Registrar recursos con identidad exacta, supervisor/heartbeat y acuse de drenaje; no abrir contextos cerrados.
8. **TLS y autoridad:** CA validada, cookies/CSRF, contraseña/MFA, identidad y permisos reales. No exponer tokens del supervisor ni habilitar autoridad financiera por HTTP ordinario. Mantener tolerancia temporal **5 s** y ventanas **600/720/900 s**, incluida autoridad financiera CLI/testing efímera de **900 s**.

El CLI de preparación conserva referencias al perfil anterior, su piso y lease cerrado. **No es invocable para esta admisión.** Falta vincular una autorización futura explícita a ambos consumidores y generar los sellos nuevos; no se cambia ahora ese perfil para aceptar una muestra incoherente. El sello compuesto anterior incluye hashes de lectores sustituidos: se conserva como historia, no se anuncia vigente íntegramente.

## Base de la estimación, solo lectura

Se midieron únicamente tres directorios conocidos de esquemas retenidos, dos contextos y perfiles Firefox ya existentes, con dos inventarios completos coincidentes. Sin leer páginas SQL ni abrir conexiones:

- Esquemas base: **22.683.648**, **22.683.648** y **22.700.032 bytes**; se prevén **24 MiB por esquema nuevo**.
- Contexto Local más reciente: **9.129.984 bytes**; el anterior de **20.684.800** contiene copia parcial y no se presenta como coste puro de estado.
- Perfiles retenidos: **33.501.184–34.357.248 bytes**; se mantienen las admisiones existentes de **48 MiB por perfil inicial**.
- El ámbito Local retenido registra **56.766.464 bytes propios** y high-water **79.835.136**. El residuo frente a esquema/contexto es **24.936.448 bytes**, con muestras de momentos distintos; no permite atribuirlo exclusivamente al motor. Se reservan **48 MiB** para crecimiento compartido/evaluación de dos slots, además de las partidas explícitas siguientes.

No se trata de una auditoría general, medición de RSS ni garantía de un máximo futuro. Se prefieren cotas separadas ante atribuciones incompletas.

## Presupuesto futuro completo

Costes adicionales futuros, no cargos históricos. **1 MiB = 1.048.576 bytes.**

| Componente | MiB | Bytes |
| --- | ---: | ---: |
| Nuevo esquema Local base | 24 | 25.165.824 |
| Nuevo esquema Cloud base | 24 | 25.165.824 |
| Crecimiento compartido/evaluación fuera de esquema/contexto | 48 | 50.331.648 |
| DDL, checkpoints, migraciones y logs | 24 | 25.165.824 |
| Diario Node/PHP, generaciones y sellos | 8 | 8.388.608 |
| Vinculación del perfil autorizado y prerrequisitos | 2 | 2.097.152 |
| Artefacto y binarios existentes: copia adicional | 0 | 0 |
| Estado, configuración, identidad, APP_KEY y cachés | 8 | 8.388.608 |
| CA, TLS y DPAPI nuevos | 1 | 1.048.576 |
| Firefox: dos perfiles de preparación, 48 MiB cada uno | 96 | 100.663.296 |
| Firefox: tres crecimientos operativos, 30 MiB cada uno | 90 | 94.371.840 |
| Archivos de runtime Local/Cloud; no memoria de procesos | 8 | 8.388.608 |
| Operaciones financieras ficticias: SQL adicional | 8 | 8.388.608 |
| Evidencias, capturas y checkpoint experimental | 8 | 8.388.608 |
| Drenaje, revocaciones y recibos | 2 | 2.097.152 |
| Publicación final | 2 | 2.097.152 |
| **Persistencia prevista** | **353** | **370.147.328** |
| Reserva de seguridad común | 20 | 20.971.520 |
| Admisión/preparación existente | 2 | 2.097.152 |
| **Máximo del modelo antes de margen prudente** | **375** | **393.216.000** |
| Margen prudente adicional | 25 | 26.214.400 |
| **Única previsión total recomendada** | **400** | **419.430.400** |

Firefox usa **dos perfiles nuevos**, no tres: TLS y Cloud. Posteriormente hay **tres admisiones de crecimiento** de interfaz: Cloud, Local en línea y Local con Cloud detenido, **30 MiB cada una**, reutilizando esos perfiles. No se afirma que las tres reservas serán consumo observado; se conservan para poder admitir todo el recorrido sin depender de recuperar cuota de un paso fallido.

Control por fases, evitando sumar simultáneamente reservas que no coexisten:

| Fase | Cota MiB | Bytes |
| --- | ---: | ---: |
| Admisión DDL, incluida su reserva temporal de 96 MiB | 248 | 260.046.848 |
| Tercera admisión de interfaz, incluidos sus 30 MiB | 363 | 380.633.088 |
| Persistencia prevista más reservas comunes | 375 | 393.216.000 |

La cota de **400 MiB cubre el máximo de las fases más 25 MiB**, no su suma. La antigua previsión de **250 MiB** no cubría todo el recorrido actualizado. No se descuenta ni reutiliza su reserva fallida histórica.

## Contador actual y propuesta de autorización

| Concepto | Bytes |
| --- | ---: |
| Acumulado autenticado al iniciar la revisión | 3.599.204.352 |
| Saldo al iniciar | 158.892.032 |
| Máximo adicional autorizado para esta revisión | 8.388.608 |
| Cargo conservador de revisión y publicación | **5.242.880** |
| Cuota no usada de esta revisión, cerrada | 3.145.728 |
| **Acumulado autenticado después de la revisión** | **3.604.447.232** |
| Máximo global vigente, sin cambios | 3.758.096.384 |
| **Saldo global verificable** | **153.649.152** |
| Previsión futura completa | **419.430.400** |
| **Déficit frente al saldo vigente** | **265.781.248** |
| Cuota global mínima exacta que cubriría la previsión completa | **4.023.877.632** |
| **Máximo global propuesto, pendiente de autorización** | **4.026.531.840** |
| Aumento global propuesto | 268.435.456 |
| Saldo tras consumir íntegramente la previsión bajo el máximo propuesto | 2.654.208 |

La cota del modelo sin el margen prudente es 375 MiB; su déficit es **239.566.848 bytes**. La recomendación operativa única sigue siendo **400 MiB**. Los **25 MiB prudentes ya están dentro** de esa cifra; los **2.654.208 bytes** finales son un remanente distinto. No se presenta ninguna de estas cantidades como autorización concedida.

Los **5 MiB de revisión** son un cargo conservador, no una afirmación de crecimiento físico exacto: 2 MiB para fuentes/continuidad, 2 MiB para publicación, 1 MiB para evidencia/metadatos. Se comprueba la asignación propia antes del cierre. Las reservas históricas continúan en su piso; liberar espacio externo no altera el contador.

La autorización mínima propuesta sería: **un nuevo contexto aislado, hasta 400 MiB adicionales incluyendo la vinculación del perfil y publicación; máximo global 3,75 GiB; mantener 9 GiB físicos al inicio y 8 GiB durante toda la ejecución; detenerse ante cualquier criterio incumplido, sin reintento automático**. No está activada por esta revisión.

## Riesgos y aceptación pendientes

- Aceptación operativa de separación código/estado y cargador PHP bajo los dos procesos reales; crecimiento real del registro/diario/checkpoints con la nueva generación durante 250 migraciones.
- Vinculación del perfil nuevo, autorización y sellos iguales entre Node/PHP. Un sello unitario o archivado no autoriza SQL ni finanzas.
- Nueva identidad SQL autenticada, TLS/CA del navegador, actividad de corriente/supervisor/heartbeat y frescura durante la futura ejecución. No se verifican encendiendo servicios ahora.
- Recorrido completo Cloud/Local con MFA, aprovisionamiento, renovación, Cloud detenido, vencimiento natural, finanzas CLI/testing, obligaciones previas, revocación, acuses, liberación de presupuestos, reinicio y persistencia. Se conserva evidencia parcial anterior; no equivale a aceptación integral.
- Coste variable de Firefox y archivos compartidos del motor, y posible aproximación a los límites de inventario/lectura ya existentes. Las cotas son conservadoras estimadas; un exceso obliga a parar, no a reducir pruebas o tolerancias.
- Producción sigue dependiendo de custodia y despliegue definitivos, condiciones comerciales aprobadas y fases posteriores. No se habilita autoridad productiva ni offline de Louis Pizza.

Evidencia privada en la admisión `final-prerequisite-review-20261231`: `admission.json`, `retained-metadata-samples.json`, `retained-profile-metadata.json`, `prerequisite-review.json`, liquidación y `final-budget-proposal.json`. Se encadena al diario cerrado anterior y usa el mismo contador, sin otro supervisor o mecanismo de empaquetado.

No SQL, fixtures, migraciones, perfiles nuevos, copia, ACL, limpieza, cambios Windows, preparación o integral 10. Principal 3323, Louis Pizza, XAMPP, original 3318, respaldos y operaciones anteriores no intervenidos. El cambio previo del usuario en B2 se conserva y excluye del commit. Esperar autorización expresa antes de la ejecución; no alpha.6, cierre B4, B5, sincronización, autoridad productiva ni merge.

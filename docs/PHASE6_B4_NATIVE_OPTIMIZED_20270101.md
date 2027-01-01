# Firefox nativo e inventarios compactos — 1 de enero de 2027

Base `894d40c`, rama `wip/offline-license-b4-0481`. Se conserva **0.48.0-alpha.5**, B4 abierto, **7/26 (26,92 %)**. Se ejecutó una sola prueba nativa, sin SQL. **La optimización y la admisión aprobaron; la aceptación nativa no se completó.**

## Optimización y cobertura

El descriptor de laboratorio conserva los grupos completos Git, repositorio y estado propio. Los inventarios reales siguen recorriendo los recursos mutables; no se reemplazan por estimaciones ni por el archivo comprimido. Las filas completas permanecen en memoria durante la supervisión.

Únicamente este contexto experimental almacena los dos inventarios iniciales como JSON completo comprimido sin pérdida. El compromiso HMAC existente vincula contexto, descriptor, grupo, alcance, número de filas, longitudes y SHA256 del contenido y del archivo comprimido. La lectura descomprime y comprueba los mismos datos. Los demás contextos conservan su formato anterior. No se modificaron inventarios históricos.

| Evidencia | Asignación anterior | Nueva asignación, archivo y compromiso |
| --- | ---: | ---: |
| Git | 3.272.704 | 675.840 |
| Repositorio | 1.732.608 | 241.664 |
| **Total, bytes redondeados a 4 KiB** | **5.005.312** | **917.504** |

Ahorro de almacenamiento de evidencia: **4.087.808 bytes (81,67 %)**. El inventario nuevo contiene 7.579 filas Git y 3.887 del repositorio; JSON sin comprimir de 3.279.652 y 1.731.550 bytes, respectivamente. Se verificó la recuperación exacta de ambos snapshots nuevos. La comparación anterior/nueva mide su huella, no supone que las versiones del repositorio tengan idénticas filas.

Se aprobaron **6 pruebas dirigidas**: recuperación íntegra de filas/identidad/asignación/tiempos/picos; rechazo de corrupción del comprimido, HMAC, contexto ajeno, descriptor ajeno y ámbito no autorizado. Se reutilizaron las 17 pruebas de coordinación y 24 del lector mediante sus evidencias aplicables, sin repetirlas. La coordinación, el bucle de lectura conjunta y las preferencias de lanzamiento Firefox no cambiaron. No se repitieron los 10.139 hashes.

## Admisión y resultado real

AC Online confirmado. Identidad, CA y perfil nuevos; dos servidores HTTPS mínimos, sin Laravel operativo. Antes de reservar Firefox se midió:

| Componente | Bytes |
| --- | ---: |
| High-water previo | 32.624.640 |
| Reserva Firefox pendiente | 50.331.648 |
| Cierre/evidencias/publicación pendientes | 4.194.304 |
| **Admisión conjunta** | **87.150.592** |
| Cuota de esta tarea | 125.829.120 |

La admisión aprobó. Firefox real inicializó el perfil (`LastVersion=159.0_20261030230438/20261030230438`). La guarda detuvo la ejecución antes de que `launchPersistentContext()` devolviera un contexto utilizable. El campo bruto `browser_started=false` se establece después de ese retorno: **no significa que el proceso no inicializó el perfil**.

Primera condición terminal: **`INVENTORY_INCOMPLETE`, grupo `owned`, ocho recorridos agotados en 84,2515 ms**, a las **00:32:34,732 de Colombia** (`2027-01-01T05:32:34.732Z`). Se observaron apariciones y desapariciones de `favicons.sqlite`, `places.sqlite`, sus journals, WAL y SHM. Entre recorridos, `favicons.sqlite` pasó de 32.768 a 5.242.880 bytes y `places.sqlite-wal` de 233.472 a 2.101.248 bytes de asignación.

Los recorridos consecutivos no obtuvieron la coincidencia completa exigida. No fue insuficiencia de presupuesto ni vencimiento del checkpoint. La excepción de E/S subordinada no quedó persistida: no se atribuye un proceso responsable ni se afirma ausencia demostrada de errores de E/S. Las diferencias exactas y la primera condición terminal están conservadas.

| Medición | Resultado |
| --- | --- |
| Checkpoints completos | 8 |
| Inventarios completos de grupos | 10 |
| Muestras completas con archivos del perfil | 5, durante inicialización |
| Edad máxima muestreada del checkpoint | 2.234 ms |
| Inventario completo más lento | 867,1793 ms |
| Lecturas Node / PHP | 3 / 1 |
| Lectura PHP conjunta | 59,6718 ms, un intento |
| Cambios de perfil observados | 33 apariciones y 11 modificaciones; conteos agregados |
| Pico de perfil en muestras completas anteriores al STOP | 1.191.936 bytes |
| Asignación completa del perfil tras cerrar | 33.189.888 bytes |
| Último high-water válido | 33.923.072 bytes |

La asignación final del perfil evidencia crecimiento real, pero no sustituye una muestra válida durante actividad. **HTTPS aceptado/rechazado dentro de Firefox, navegación, actividad superior a diez segundos y refresco posterior normal siguen sin aprobarse.** Edad máxima durante actividad funcional: no disponible. La comprobación negativa Node sin CA ocurrió antes del lanzamiento; no equivale a la comprobación del navegador.

## Cierre y presupuesto

STOP conservado; drenaje ejecutado, ninguna reserva de operación pendiente. Ambos servidores HTTPS cerrados y PowerRequest liberado. Consulta posterior por PIDs registrados y raíz exacta: **cero procesos propios restantes**. Sin excepciones secundarias de cierre. Perfil, certificados, identidades, diarios y evidencias retenidos. **No hubo segundo intento.**

| Contador | Bytes |
| --- | ---: |
| Acumulado anterior conservado | 4.135.026.688 |
| Reserva fallida de esta tarea, retenida íntegra | 125.829.120 |
| **Acumulado conservador** | **4.260.855.808** |
| Máximo global, sin ampliar | 4.294.967.296 |
| **Saldo global** | **34.111.488** |
| Cuota cerrada reutilizable | 0 |

No se descuentan las reservas anteriores de 80/400 MiB ni se interpreta el ahorro de evidencia como reembolso histórico. Cierre, documentación y publicación pertenecen a la tarea original. Cota conservadora de cierre/publicación: último high-water + perfil completo final + reserva Firefox íntegra + 4 MiB = **121.638.912 bytes**, inferior a la cuota de 125.829.120. Esta cota duplica deliberadamente parte del perfil y conserva la reserva completa.

Espacio físico al comprobar el cierre: **39.189.032.960 bytes (36,50 GiB)**, independiente del contador. Cero SQL, migraciones, fixtures SQL, copias de paquete, limpiezas, cambios ACL o globales Windows. No se intervinieron 3323/Louis Pizza, 3318, XAMPP, respaldos ni 34 esquemas históricos. B2 del usuario conserva SHA256 `9bbb679adf77a25711aac9e2b9bc913697a6939c46cf4914d075aab6217f7e86` y queda fuera del commit.

## Siguiente puerta de aceptación

La corrección pendiente debe evaluar **la cadencia cooperativa de los ocho recorridos dentro de los cinco segundos existentes**: este fallo agotó los ocho en 84 ms durante la inicialización SQLite. No se implementó otra corrección ni se repitió el navegador. Una futura solución debe seguir exigiendo inventarios completos/coincidentes y respetar monitor 100 ms, inventario 5.000 ms, frescura 10.000 ms, lectura conjunta cuatro intentos/500 ms, HMAC/revisión/digest, high-water, STOP y reloj cinco segundos. No excluir archivos del perfil ni reducir escrituras normales.

Primero validar esa corrección mediante casos dirigidos y una nueva prueba nativa autorizada; no repetir las 250 migraciones para diagnosticarla. Después, con presupuesto autorizado, ejecutar la aceptación Cloud/Local real pendiente. **DDL SQL real con la coordinación actualizada sigue sin validarse**; las regresiones DDL de archivos no lo sustituyen.

Recibos por etapas y semilla migrada inmutable siguen siendo alternativas de diseño, no implementadas: la primera exige demostrar continuidad entre recibos; la segunda exige fixtures nuevos, restauración verificada y pruebas DDL. Ninguna permite reabrir fixtures cerrados o sumar pruebas parciales como equivalencia integral automática. El saldo actual de 34.111.488 bytes no cubre la previsión histórica de 400 MiB del recorrido completo. No se amplía el máximo ni se inicia otra admisión.

Evidencias privadas en `fx-native-opt-44473977`: admisión, `codec-check/result.json`, prerrequisitos, inventarios comprimidos y compromisos, `pre-Firefox-footprint.json`, `native-failure.json`, telemetría, `measurements.json`, `startup-diagnosis.json`, cierre y comprobación de procesos. B4 permanece abierto: sin alpha.6, B5, sincronización, autoridad productiva o merge.

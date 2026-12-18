Actualizacion18dic2026: [segunda depuracion](STORAGE_STAGE2_20261218.md) verifica tambien el hook real3322 con1caso/5aserciones y eliminacion automatica, sin ventas. El resto es el registro de la primera limpieza.

# Limpieza controlada y retencion - 18 diciembre 2026

Version 0.44.0-alpha.3, rama WIP existente; sin fusion, promocion ni 6-B1. Autorizacion152af20f posterior a auditoria ba53a72. Se reutilizaron los inventarios y solo se revalidaron candidatos, procesos y archivos protegidos.

## Resultado real

| Medida                                  |    GiB |
| --------------------------------------- | -----: |
| Libre inicial al preparar limpieza      |  1.937 |
| Verdes: delta observado por grupos      |  2.511 |
| Amarillos verificados: delta observado  |  2.116 |
| SQL experimental: delta observado       |  0.116 |
| Suma de deltas observados               |  4.743 |
| Libre final medido                      |  6.618 |
| Aumento neto del espacio libre          |  4.681 |
| Tamano logico actualizado de `.runtime` | 21.034 |

Las longitudes logicas eliminadas fueron 2.523GiB verdes y 2.104GiB amarillos. Deltas por grupo, aumento neto global y longitud logica no son identicos: asignacionNTFS, manifiestos generados y actividad concurrente del sistema afectan la medicion. No se atribuye a Nexora espacio que ya se habia liberado entre la auditoria y esta ejecucion. No se repitio el inventario externo completo; solo se midio.runtime al finalizar y el espacio del volumen.

**6 esquemas eliminados por SQL; 699 carpetas del catalogo conservadas**, que incluyen copias y directorios parciales, no699 bases activas. En 3322 quedan14 esquemas de usuario. No se arrancaron instancias danadas para limpiarlas. No se elimino ninguna instancia completa ni respaldos naranjas.

## Grupos eliminados y regeneracion

- VERDES: targetTauri, extracciones intermedias Rust/Cargo/std, Cargo-home, cache npm exclusivaA4, iconos generados y reintentos de instaladores. Fuentes/locks/icono oficial/finales verificados conservados.
- AMARILLOS demostrados: SDK/Rust privadosA4, portable Electron anterior y copia nativa Electron del tooling. SDK/Rust se regeneran desde archivos oficiales conservados y toolchain-lock; sus hashes oficiales se comprobaron antes de borrar. No MSVC/WebView2 globales ni entornos de otros proyectos.
- El portable anterior coincide con P2 en todos los archivos no propios; su pequeno lanzador historico se conservo separadamente. El runtime Electron de tooling coincide archivo por archivo con P2: puede restaurarse copiando exactamente la lista de archivos relativa guardada. Se mantuvieron ws, fuentes npm, locks y el portableP2; no se elimino tooling completo mientras el servidor lo utiliza.
- Se conservaron los instaladores finales Electron/Tauri, sus fuentes/prototipos, mediciones, capturas, PDF y evidencia relevante. Para volver a compilarTauri primero restaurar el SDK/Rust privado, extraer los tar oficiales y combinar componentes rustc/cargo/std como describe el laboratorio; despues cargo fetch/build --locked. Repetir preflight incluyendo extraccion+cache+target. La limpieza no promete recompilar sin restaurar esas herramientas.

Manifiestos con rutas exactas, metadatos previos, motivo, regeneracion y resultados: `.runtime/cleanup-20261218/filesystem-plan.private.json`, `file-deletions.private.jsonl`, `groups.private.jsonl`, `sql-plan.private.json` y `sql-cleanup.private.jsonl`. Son privados y no se publican en Git. No se uso borrado recursivo indiscriminado: archivos explicitos y luego directorios vacios, con rutas cerradas, rechazo de reparse/ancestros desviados y validacion de cambios/procesos.

## SQL: excepcion limitada ejecutada

Seis fixtures de6-A2 con manifiesto propio, filtros reproducibles, exit0 y cuenta temporal revocada. La lista explicita se sello SHA256 en el ejecutor; no se eligieron bases por prefijo/edad. Verificados puerto3322/version11.4.14/datadir fijo/recovery0, migraciones, ausencia de conexiones/credenciales por esquema, ausencia de Louis/simulacion/identity_* y fuentes vigentes. La existencia de un proceso de pruebas habria abortado la eliminacion.

Se preservaron todos los nueve esquemas con tablas de identidad6-A3 y la restauracion actual; tambien la copia historica deLouis, probes sin registro completo y comparaciones aun necesarias. Las instancias offline no se iniciaron. Los esquemas desconocidos o potencialmente unicos permanecen; no se extrapola seguridad de los seis a las otras 699 carpetas.

La eliminacion fue por nombre exacto y SQL, con mutex/advisory lock y comprobacion inmediata de sesiones. No hubo DROP comodin, borrado manual.ibd/.frm, fresh, wipe, reparacion, cambio de motor ni alteracion de las guardas principales. Los recibos anteriores se conservaron para trazabilidad.

## Protecciones verificadas

- 412 archivos originales3318 conservan el SHA256 del manifiesto de recuperacion.

- SQL recuperado y ZIP original mantienen sus SHA256.
- Restauracion11.4:152 tablas / 646943 filas identicas por hash antes y despues de SQL; las36 tablas de identidad tambien identicas.
- 2712 ventas / 2921 pagos y cobro17dic siguen en la restauracion protegida. No se regeneraron ni modificaron operaciones financieras.
- Configuracion y binario XAMPP mantienen hashes; no se enviaron operaciones a3308/3306 ni se reiniciaron sus procesos.3318 original y3321 permanecen sin arrancar;3323 sigue apagada.3322 conservado.
- Fuentes de pruebas y logica financiera/Terminal intactas. Cambios de codigo limitados a retencion, presupuestos, runners/herramientas y guarda previa al respaldo operativo; no cambios visuales.

## Politica implementada

### Esquemas nuevos registrados

Los runners existentes3321/3322 registran fuente al inicio, resultados, lease cerrado, revocacion de cuenta y huella de filas/estructura al cerrar. Antes de eliminar se rechaza cualquier diferencia de datos; las fuentes tambien deben coincidir. Una autorizacion antigua no se reutiliza si un esquema eliminado reaparece. Solo despues de una prueba exitosa y verificaciones propias se intenta limpieza controlada del fixture sintetico. Un cambio de fuentes, conexiones activas, cuenta sin revocar, esquema de identidad/simulacion/Louis o cualquier ambiguedad conserva el recurso. Las pruebas de respaldo/restauracion/simulacion/identidad y las suites sin filtro se conservan por alcance protegido; NEXORA_KEEP_TEST_RUN=1 tambien impide limpieza. Los fallos rutinarios tienen vencimiento inicial7 dias; investigaciones y evidencias marcadas protegidas no expiran. Esquemas antiguos sin registro siguen fuera de la automatizacion.

Al inicio de futuros runners se revisan como maximo 3 registros elegibles por tanda; no se recorren ni eliminan todos los esquemas SQL. Entradas de exito con recibo deleted_at no se vuelven a procesar. Los fallos requieren7 dias efectivos desde cierre y vencimiento y pasan las mismas verificaciones. La limpieza puede ejecutarse manualmente por registro; dry-run por defecto:

```powershell
C:/xampp/php/php.exe scripts/nexora-retention-sql.php --sweep --port=3322
# --apply solo despues de revisar el alcance; no cambia perfiles/guardas
```

### Evidencia rutinaria y archivos

`nexora-retention-evidence.mjs` gestiona exclusivamente salidas nuevas registradas bajo.runtime/retention-evidence/UUID/files. Registrar productor/PID/fuente; por defecto protegido, solo --routine declara evidencia sintetica rutinaria. close exige productor terminado; clean exige7 dias, fuente sin cambios, ausencia de actividad y no investigacion. Rechaza enlaces, archivos de respaldo/credenciales/codigo y rutas ajenas; registra cada eliminacion. No barre capturas historicas no registradas. Las evidencias importantes se conservan.

```powershell
node scripts/nexora-retention-evidence.mjs register --producer scripts/retention-evidence.test.mjs --pid PID_REAL_DEL_PRODUCTOR --routine
# usar exclusivamente output devuelto para registros/capturas sinteticos rutinarios
node scripts/nexora-retention-evidence.mjs close --id UUID_DEVUELTO
node scripts/nexora-retention-evidence.mjs clean --id UUID_DEVUELTO
# clean es dry-run; --apply solo si cumple todos los controles
```

`nexora-retention-files.ps1` conserva la lista cerrada de esta limpieza, dry-run e idempotencia por recibo; no se convierte en un borrador general.runtime. Compilaciones: conservar finales necesarios y fuentes/locks, retirar solo derivados demostrados. Instancias: inventario privado conservado en.runtime/retention/instances.private.json con finalidad, puerto/datadir, uso conocido y propietario historico desconocido donde no puede probarse. No se inventaron fechas de creacion. No hay tarea global ni servicio Windows nuevo; respaldos operativos quedan en una politica separada sin TTL de pruebas.

### Presupuesto preventivo

`nexora-storage-budget.mjs`: objetivo30GiB, advertencia15GiB, restriccion de trabajos pesados bajo5GiB y estado de emergencia bajo2GiB. El presupuesto exige estimacion de pico y margen; diagnosticos/recuperaciones seguros pueden pasar bajo umbrales si caben realmente. No apaga procesos ni borra para ganar espacio.

Integrado antes de crear esquemas/pruebas SQL, preparar/empacarA4, compilarTauri y respaldoCLI. `nexora-npm.ps1` comprueba antes de instalaciones locales; `nexora-download.ps1` comprueba antes de descargas oficiales, exigeSHA256 y no ejecuta/extrae. No se instalaron ni descargaron dependencias durante esta tarea. Copias/restauraciones manuales deben usar preflight previo con suma de entradas/salidas/expansion, nunca solo tamano comprimido.

El respaldo operativo existente tambien tiene guardaPHP antes de crear workspace/dump: estima SQL+ZIP cifrado+medios+temporales y margen usando el volumen privado real, sin dependencia deNode enAPI. Aviso de bajo15GiB en log. No se genero un respaldo real para probar esa guarda.

## Pruebas dirigidas y limites

- Limpieza real de10grupos verdes/4amarillos y6 esquemas, con recibos y espacio antes/despues.
- 4 rechazos SQL antes de eliminar, incluido esquema con una conexion retenida;3 rechazos finales mantienen principal/puerto ajeno/mapas protegidos.
- 4 pruebas del presupuestoNode,3 de elegibilidad/archivos de evidencia,13 controles de retencionPHP y 5 de presupuesto de respaldo, sin crear bases nuevas.
- Rechazo real de presupuesto imposible, dry-run del barrido registrado0elegibles, sintaxisPHP/Node/PowerShell, Pint/Prettier y gitdiffcheck.
- La automatizacion nueva de runners esta integrada y revisada estaticamente; no se creo otro esquema para ensayar el siguiente test exitoso porque esta tarea lo prohibe. Se verificara en la proxima prueba SQL autorizada. No se altero el reloj para fingir7 dias; TTL se comprobo con casos unitarios.
- Primeros ajustes del helper registraron errores de edicion/sintaxis, corregidos antes de publicar; no se consideran verificaciones aprobadas. El flujo historico que elimino seis esquemas y su integridad posterior si quedaron comprobados.
- No suites generales, compilacionesUI, capturas nuevas ni prueba de hardware.

## Restos conservados y propuesta naranja reducida

Se mantienen cache global npm/Playwright por posible uso de otros proyectos, perfiles/configuraciones no demostrados totalmente prescindibles, buildsCapture potencialmente servidos y temporales de respaldo sin origen unico resuelto. No se borraron por ser amarillos solamente.

La lista reducida privada `remaining-orange.private.csv` contiene rutas exactas, bytes y riesgos. Prioridad de revision/archivado en otro volumen autorizado:

| Grupo                    | GiB aproximados | Condicion pendiente                                                                                                    |
| ------------------------ | --------------: | ---------------------------------------------------------------------------------------------------------------------- |
| Backups historicos       |           3,640 | Estados puntuales/privilegios potencialmente unicos; retencion y restauracion antes de mover/eliminar                  |
| Recuperacion antigua3319 |           2,954 | Comparar estados clean/work y conservar evidencia de origen                                                            |
| Copia diagnostica3320    |           2,149 | Investigacion abierta; no borrar datos diagnosticos unicos                                                             |
| Original historico3320   |           2,143 | Conservar fuente de incidentes y esquemas no reproducibles                                                             |
| Un derived.sql duplicado |           0,407 | SHA coincide con otro archivo; falta aprobacion naranja y verificar recuperabilidad/independencia del archivo concreto |

Estas cifras son propuestas condicionadas, no espacio seguro adicional aprobado. No se genero copia pesada nueva para justificar borrar; no se eliminaron estos candidatos. Las copias de3318 reciente y mapas6-A3 no entran en esta propuesta.

## Capacidad para promover11.4

Hay espacio minimo para una restauracion tecnica acotada usando binarios/dump ya conservados, pero no se alcanzo30GiB. La reserva preliminar6GiB se supera por poco. Presupuesto conservador de promocion: hasta2GiB adicionales para datadir/sistema/redo/temporales y mantener5GiB de reserva, redondeando a **8GiB libres recomendados**. Faltan aproximadamente **1.382GiB** para ese margen. Validar nuevamente el pico real y el volumen antes de cualquier promocion.

No recomiendo iniciar la promocion con este margen estrecho si puede obtenerse espacio adicional seguro. La via preferida es aprobar archivado externo/revision especifica, sin perder originales ni puntos unicos. Promocion de nueva instancia/conexion y6-B1 siguen SIN autorizacion y no se iniciaron.

# Recuperacion selectiva condicionada - 28/12/2026

**0.48.0-alpha.5; 6-B4 abierto. Resultado: verificacion completada, cero archivos eliminados.** No octavo intento, fixtures, SQL, instalaciones, descargas de paquetes ni cambio de limites/configuraciones Windows. WIP del septimo intento conservado sobre65c13a9 y autorizado para publicar solo si pasan las guardas.

## Cache npm: resultado y limites

Configuracion efectiva: npm11.6.1, `npm config get cache` -> `C:\Users\USUARIO\AppData\Local\npm-cache`. Instalaciones globales en `C:\Users\USUARIO\AppData\Roaming\npm`, fuera de cualquier limpieza. Flags npm offline=false/prefer-offline=false describen esta configuracion, no prueban que otros proyectos no necesiten reinstalar sin red. No se imprimieron ni modificaron credenciales, .npmrc o configuraciones.

Solo `_cacache` corresponde al contenido npm considerado; `_npx` contiene instalaciones ejecutables, `_logs` se conserva. No se borra el directorio npm-cache, node_modules ni herramientas globales.

Se leyeron18 lockfiles de Nexora y proyectos conocidos en htdocs, omitiendo node_modules/vendor/runtime/datos y junctions, mas lockA4 previsto. 7164 entradas resueltas a registry.npmjs.org y28 sin resolved/raices; no prueba exhaustiva de todos los proyectos del equipo. El indice oficial cacache contiene6327 entradas:1871 URLs publicas coincidentes con lockfiles,3917 publicas fuera de esos locks,538 sin origen resuelto y1 local/loopback. No se acredita la posibilidad de reconstruccion de todo el contenido; no se declara disponible un paquete solo por tener URL publica.

No se hicieron consultas masivas ni descargas para comprobar disponibilidad: el prerrequisito de procesos ya falla. La disponibilidad exacta/version/integrity, paquetes privados/Git/locales y necesidades offline quedan pendientes para cualquier candidato que llegue a ser eliminable. La ausencia de Git/local en los locks revisados no autoriza retirar entradas del indice ajenas a esos locks. Blobs sin referencia/origen demostrable se conservan.

Mecanismo oficial inspeccionado en npm instalado: `npm cache clean <key>` elimina entrada y contenido y advierte en su propio codigo que podria dejar otras entradas sin contenido. `npm cache verify` tambien hace recoleccion/correccion; no es una consulta inocua. No se ejecutaron clean/verify/npx rm ni limpieza global. Aunque el indice actual no reporta integrities compartidas, esto no acredita ausencia de otros consumidores/procesos o contenido fuera del indice.

**Bloqueo de seguridad:** procesos Node5300/25108/23092 con ruta y linea de comandos no accesibles en esta sesion, incluso tras consultas de solo lectura. No se interpreta identidad incompleta como ausencia de uso. No se detuvo ningun proceso ni se relajo esa condicion. Requiere inventario legible con privilegios adecuados antes de considerar retirada; no basta con repetir la autorizacion de borrado.

## Candidatos conservados

Todos los tamanos siguientes se midieron mediante FileStandardInfo.AllocationSize, sin seguir reparse points. Ninguno se elimino.

| Ruta exacta | Asignacion fisica bytes | Motivo |
| --- | ---: | --- |
| `C:\Users\USUARIO\AppData\Local\npm-cache\_cacache` | 6716558192 | No acreditada inactividad completa de procesos/dependencias |
| `C:\xampp\htdocs\NEXORA POS\.runtime\a4\electron-profile\Cache` | 5873696 | No acreditada inactividad completa de procesos/dependencias |
| `C:\xampp\htdocs\NEXORA POS\.runtime\a4\electron-profile\GPUCache` | 1646592 | No acreditada inactividad completa de procesos/dependencias |
| `C:\xampp\htdocs\NEXORA POS\.runtime\a4\electron-profile\GrShaderCache` | 5263360 | No acreditada inactividad completa de procesos/dependencias |
| `C:\xampp\htdocs\NEXORA POS\.runtime\a4\electron-profile\DawnGraphiteCache` | 561152 | No acreditada inactividad completa de procesos/dependencias |
| `C:\xampp\htdocs\NEXORA POS\.runtime\a4\electron-profile\DawnWebGPUCache` | 561152 | No acreditada inactividad completa de procesos/dependencias |
| `C:\xampp\htdocs\NEXORA POS\.runtime\a4\electron-profile\ShaderCache` | 561152 | No acreditada inactividad completa de procesos/dependencias |

Las seis caches A4 conservan los tamanos logicos de la propuesta, sin junctions en sus rutas, y se registraron SHA256 por archivo. Son regenerables por naturaleza pero no superaron todos los requisitos simultaneos de retirada. Los restantes2.50GiB condicionados, paquetes Local, dependencias, fixtures y evidencia permanecen fuera de la autorizacion de borrado.

## Espacio, integridad y contabilidad

| Medida | Bytes |
| --- | ---: |
| Libre al comenzar | 10947493888 |
| Libre tras verificacion (muestra 2026-12-28T15:56:52Z) | 10937974784 |
| Espacio fisico retirado | 0 |
| Acumulado conservador, sin restar recuperacion externa | 1454288896 |
| Presupuesto acumulado autorizado | 1610612736 |
| Remanente conservador | 156323840 |
| Prevision publicacion WIP | 16777216 |
| Prevision octavo intento NO autorizado | 176160768 |
| Minimo fisico obligatorio | 8589934592 |

La diferencia del libre global no es ahorro por limpieza: no hubo eliminaciones. Se conservo el maximo previo del censo1.453.301.760bytes y se sumaron evidencia actual y reserva de informe; no se reinicio ningun anchor. El descenso anterior del guard por perdida global se conserva en evidencias historicas, separado del censo retenido. La recuperacion externa del volumen no se usa para borrar consumo historico: consumed=max(censo previo+evidencia+reserva, formula global original actual).

El minimo8GiB se cumple actualmente para publicar; se recomienda9GiB antes de cualquier integracion futura. Presupuesto recomendado para ella:168MiB de pico +256MiB de holgura, pero NO se amplia el limite vigente. El costo previsto aun excede el remanente retenido; nueva integracion necesita autorizacion y resolver ese deficit, aunque el disco tenga margen.

Integridad comprobada en alcance no invasivo: 26 hashes de lockfiles/configuraciones/evidencias/manifiestos seleccionados coinciden;6 fuentes funcionales pendientes conservan sus hashes y la evidencia original19/19 permanece intacta, sin reejecutarla. No se consultaron bases ni se afirman nuevos CHECKs/conteos financieros. No hubo borrados, operaciones SQL ni intervencion en3323/Louis/XAMPP/3318/respaldos.

## Publicacion autorizada y continuidad

Rama `wip/offline-license-b4-0481`, remoto observado65c13a9. Se prepara un commit WIP de las correcciones y documentacion, sin alpha.6 ni cierreB4. La diferencia previa del usuario en `docs/PHASE6_B2_LOCAL_NETWORK.md` (linea vacia final) se conserva sin incluirla en el commit. El resultado de commit/push se verifica en Git; no se crea tag, merge ni avance6-B5.

No es necesario volver a autorizar la misma limpieza: permanecen sin cumplirse las condiciones tecnicas indicadas. No eliminar contenido dudoso para obtener una cifra de ahorro. Para integracion, esperar autorizacion expresa. Evidencia privada en `.runtime/storage-selective-20261228/`.

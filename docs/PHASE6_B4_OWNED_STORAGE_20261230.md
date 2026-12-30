# 6-B4: transicion autorizada a presupuesto propio, WIP

Autorizacion0ab86b88,30dic2026; base d24f9a5 mas cambios locales EPERM conservados. Version0.48.0-alpha.5, B4abierto. No se ejecutaron SQL, fixtures, paquetes ni intento10.

## Politica2 y limites

Controles separados: consumo propio mas reservas/high-water, y libre fisico9GiB inicial/8GiB continuo. La variacion global se observa pero no se cobra automaticamente. Piso aprobado **2.177.335.296**, capglobal2.684.354.560, cuota tarea209.715.200. Se conservan las reservas anteriores, el ancla41.354.637.312, descenso historico339.431.424 y candidato rechazado2.757.521.408; no se afirma origen externo ni se cambia un registro antiguo.

`b4-owned-storage-policy.mjs` implementa comprobaciones puras e inventario completo: identidad, recursos declarados, solapamientos, desaparicion, crecimiento desconocido, reservas e historia monotona. Estimacion4KiB explicitada cuando no hay asignacion nativa; no se declara una medida fisica exacta. Los baselines historicos son por archivo para no acreditar eliminaciones. Node y PHP disponen de ramas versionadas; en el coordinadorv2 el descenso global ya no se usa como consumo o crecimientoDDL. Se conserva admision con reserva y comprobacion de crecimiento propio al checkpoint posterior. Las ramas antiguas se conservan para contextos historicos cerrados.

**No esta activada una preparacionv2:** el registro de contextos reales no concede ese perfil, y Node rechaza explicitamente una cobertura de inventario no autorizada. No hay fallback para ejecutar SQL bajo una politica incompleta. PowerShell conserva su funcion de identidad/iniciadores y minimo fisico; los helpers existentes enrutan porNode/PHP. Falta validar y conectar el inventario de repositorio/Git a ese recorrido real; no se declara compatibilidad integral aprobada.

## Pruebas y cobertura

21casos dirigidos sinSQL aprobados: consumo propio, descenso externo simulado separado, exceso, libre insuficiente, reserva/forecast, medicion incompleta, desconocidos, identidad, solapamiento/dobleconteo, historial, recurso perdido y compatibilidadNode/PHP. Evidencia `.runtime/b4-owned-policy-a207e8b0-f2ee-412f-95c7-2021dcdb5fa8/result.json`. Dos controles adicionales del coordinadorv2 verifican variacion externa simulada ySTOP en `.runtime/b4-policy-transition-62138ea2-9036-40fe-a563-de91a951eb8c`.

EPERM conservado:8nativos+6contratos anteriores; fuentesdelpublicador/lector no modificadas. Se publica tambien esa correccion local pendiente, sin repetir14casos. Reproduccion experimental confirmada, proceso historico no identificado. Ultimo checkpoint requiere medicion completa, contexto vivo y guardas fisicas; recuperacion soloEPERM en destino regular, temporalUUID propio y8intentos/ventana de admision150ms; permanentes ySTOP fallan cerrados. Las pruebas de UI, Cloud y finanzas no se repitieron.

## Bloqueo real antes de nuevos fixtures

Prueba de sololectura con `consistentAllocatedBytes('.git')` y limites originales8/250ms: **MEASUREMENT_UNSTABLE en1.067,89ms**, sin conseguir segundo recorrido dentro del plazo. No demuestra corrupcion ni falta de espacio: el volumen de metadatos no cabe en esa ventana. Para la comprobacion puntual de publicacion se hicieron dos recorridos completos con limite auxiliar5s:125.554.688bytes estimados,663,93ms. Esto **no cambia el limite250ms del monitor integral**, ni habilita su ejecucion.

Como la cobertura completa requerida para un contexto integralv2 todavia no es verificable en su cadencia, se detuvo antes de crear esquemas. Pendiente implementar un inventario incremental verificable de archivosGit inmutables y mutables, sin acreditar borrados ni omitir nuevas rutas; validar el enlace de todos los consumidores antes de habilitar un perfil real. Esta parte sigue pendiente, no es un cierre de la politica operacional ni de6-B4.

## Registro y presupuesto de publicacion

Transicion y guard de publicacion: `.runtime/b4-policy-transition-62138ea2-9036-40fe-a563-de91a951eb8c/transition.json` y `publication-budget.json`. Se provisionan conservadoramente1.048.576bytes para pruebas/cambios/continuidad propios y20.971.520 de reserva paraGit/publicacion y ejecucion; los tres archivos nuevos del nucleo suman20.480bytes redondeados. No se cuenta de nuevo el paquete de evidencia EPERM ya cubierto por el piso aprobado.

Adicional conservador22.040.576; acumulado **2.199.375.872**; saldo **484.978.688**. Es un presupuesto de publicacion/WIP, no el consumo de un integral ejecutado. Libre en la muestra41.323.470.848, sobre9GiB. La reserva anterior sigue integramente dentro del piso; no hubo limpieza ni descuento historico. Las variaciones globales siguen como observaciones independientes.

Principal3323/Louis/XAMPP/original3318/respaldos/26esquemas y operaciones anteriores no intervenidos. B2usuario fuera delcommit, SHA2569bbb679adf77a25711aac9e2b9bc913697a6939c46cf4914d075aab6217f7e86. Noalpha.6/cierreB4/6-B5/sincronizacion/autoridadproductiva/merge. La autorizacion del intento10 no se consumio: prerrequisitos de cobertura aun pendientes.

Tres regresiones adicionales de fronteras historicas aprobadas: no reducir piso, no ampliar capglobal y calculo positivo; contextos realesv2 bloqueados explicitamente tanto enNode comoPHP hasta completar cobertura.

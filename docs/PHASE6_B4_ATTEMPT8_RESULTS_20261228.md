# 6-B4: resultado del octavo intento integral - 28/12/2026

**FALLIDO Y DETENIDO. Se conserva 0.48.0-alpha.5; 6-B4 abierto. Sin noveno intento, alpha.6, merge, B5 ni autoridad financiera productiva.**

## Base y prerrequisitos

HEAD de partida0118ec5e81bc30ae00b58cd6fffd7ab3e75db9cc, rama wip/offline-license-b4-0481. Solo cambio previo del usuario en PHASE6_B2_LOCAL_NETWORK.md (linea vacia) conservado sin editar ni incluir. Ampliacion autorizada2GiB =2.147.483.648bytes; arranque >=9GiB, piso durante ejecucion8GiB.

Antes de fixtures:26 hashes protegidos coincidentes; evidencia19checks conservada SHA2565af730820791b76a196ff9998e85ba11e6ee60c4d4daf672857ccf8c7af198d4 y reutilizada sin repetirla. Dominio LocalProvisioning/LocalNetwork/OfflineOperationalContext/OfflineRuntimeLicense intacto frente0118ec5. Harness conserva cuerpos del caso7 y extiende solo su seleccion a8; PHP/Node sintaxis, Pint/Prettier dirigidos y5 limites ligeros de seleccion/piso presupuestario comprobados sinSQL. Sin TS/build/suites generales repetidos.

El preflight no reviso todos los consumidores PHP de parada. **Es una omision del preflight**, no un fallo de los19 checks reutilizados ni evidencia de que las protecciones de negocio deban relajarse.

Se conservaron69 archivos raiz (643599bytes) con SHA256 en artifacts-attempt7-before8. stop.json anterior permanece intacto. El runner y padre Local usan stop-attempt8.json para8; coordinador7 archivado antes de escribir8. Tope privado actualizado2GiB, anchors originales intactos, piso retenido acumulado1.473.024.000bytes (incluye reserva de publicacion WIP anterior y archivo). Inicio libre10.937.184.256bytes; pico previsto176.160.768bytes (168MiB); margen bajo tope tras pico498.298.880bytes. No caches borradas ni procesos ajenos detenidos.

## Ejecucion real y pruebas alcanzadas

Coordinador26960:28/12/2026 **11:04:26-11:15:35 Colombia**, exit2/failed. Un unico intento. LocalPHPUnit:1test/15aserciones/1error,507.289s; runner550.905s (alcances temporales distintos). CloudPHPUnit:1test/2aserciones/1error por cancelacion,300.920s; runner303.267s. No representan suites aprobadas.

| Criterio | Resultado real |
| --- | --- |
| Cloud real HTTPS/CA, password/MFA | Aprobado por browser-cloud-result.json actual |
| CSRF y panel Cloud/backend real | Aprobados; negativo CSRF y escritura administrativa real |
| Manifiesto firmado, recepcion, rotacion y renovacion | Recorrido hasta licencia/revision2 alcanzado y asertado |
| Vinculacion Local y grant inicial | Login real200 y dispositivo principal valido |
| Grant obsoleto con dispositivo valido | Rechazo separado; no se reutiliza el403 del dispositivo |
| Dispositivo invalidado por MFA de su emisor | Login rechazado independientemente |
| Aprovisionamiento sobre dispositivo invalido | prepare403 / confirm409 reales |
| Replay pendiente | Conserva hash sin emitir grant |
| Grant nuevo | revision2 confirmada |
| Desafio MFA Local | solicitado202, factor invalido rechazado y valido200; sesion cargada |
| Replay confirmado | Sin reemision ni extension |
| Dispositivo de prueba negativo | Revocacion explicita persistida; distinto de revocacion comercial |
| Panel Local online y Cloud apagado | Ambos resultados actuales true, TLS valido,0pageerrors; escritorio/movil capturados |
| Autoridad financiera HTTP ordinaria | Rechazada403 en ambos recorridos de panel |
| CLI/testing financiero |4checks aprobados:licencia activa, scope efimero,abono parcial,replay |
| Vencimiento natural y restricciones posteriores | NO comprobados: fallo al iniciar la espera |
| Pagos mixtos, devoluciones, cocina entregada/cierre | NO alcanzados |
| Revocacion comercial/acuses/liberacion presupuestos | NO alcanzados |
| Reinicio final, persistencia/rechazo rollback | NO alcanzados en8; no sustituir por evidencia historica |

14 hitos reales registrados en b4-security-stages.private.jsonl. source=user no intervencion fisica requerida: estas son pruebas browser/CLI del laboratorio, no hardware nuevo validado. Capturas y JSON estan en runtime privado; contienen exclusivamente datos ficticios.

## Causa exacta y cronologia

La adaptacion del harness para8 quedo incompleta: se separo la se?al del coordinador y padre Local, pero no el consumidor PHP financiero. Es una omision introducida en la preparacion de este intento; no se atribuye a las correcciones publicadas de vinculacion/MFA ni a los datos de negocio.

`local-server/lab-financial.php:74` ejecuta:

```php
if (is_file(__DIR__.'/../.runtime/b4-final-20261226/stop.json')) {
    throw new RuntimeException('Storage stop requested; current transactions completed');
}
```

Ese archivo es la evidencia de parada del intento7, conservada por autorizacion. **Esperado:** consultar la se?al activa correspondiente al intento8. **Observado:** consulta de stop.json historico, is_file=true, SHA256525a65364f002bbc6ac660998dc4fe982774b23e08059aa354fe743d9b9eecf2. Se lanza la excepcion aunque las muestras actuales de almacenamiento sean todas permitidas. No fallo el limite5s ni TLS/MFA ni hay evidencia de cuarentena temporal en esta causa.

SecuenciaUTC: scopeCLI iniciado16:14:34; abono parcial aceptado16:15:25; se?al propia8 escrita16:15:26.580; replay comprobado16:15:29; log nativo16:15:29: `laboratory.financial.failed`, RuntimeException, mensaje literal anterior. El padre reporta Runtime step failed:local-server/lab-financial.mjs en LocalCommercialRuntimeTest:211.

La se?al propia se emitio con la intencion de parar antes de finanzas, pero el proceso ya habia entrado. **No se afirma que las escrituras se impidieron.** El helper detecta la se?al historica, no la propia8: la incompatibilidad es demostrable independientemente de esa cancelacion concurrente. El primer step.failure.log ECONNREFUSED5297 fue un sondeo transitorio de readiness: despues hubo network.ready; no es la causa final. El archivo final conserva el error del segmento financiero.

No se borraron se?ales, no se actualizo silenciosamente confianza de dispositivos, no se extendieron autorizaciones ni se modifico el helper financiero despues del fallo. No hay nueva ejecucion ni9 automatico.

## Datos sinteticos retenidos y cierre

Local: nexora_test_f8a12b0424737d81; Cloud:nexora_test_7d9c7a312d747979.125migraciones cada uno. Local2usuarios,2vinculos(1claimed/1revoked),1grant,3recibos. Cloud0ventas/0pagos. Dos cuentas temporales SQL revocadas;15fixtures acumulados conservados.

SELECT posterior SOLO3322, sin completar operaciones pendientes:

| Registro sintetico | Valor |
| --- | --- |
| Pedidos/ventas/pagos |1/1/1 |
| Venta |110.0000COP; propina documentada10.0000 |
| Pago efectivo |40.0000; asignacion explicita de propina4.0000 |
| Estado/saldo |partially_paid /70.0000 |
| Replay |Sin otro pago ni venta |
| Caja |open,base1000.0000,esperado1040.0000,closed_atNULL |
| Cocina |1comanda; no se afirmo entregada |
| Devoluciones |0; no tramo aprobado |
| Huerfanos revisados |0payment-sale y0sale-order, incluidos tenant_id |

Estas comprobaciones no sustituyen una revision completa de todas las FK ni el escenario financiero integral. Se conserva la caja abierta y obligacion sintetica: no hay permiso para completar/revertir esos datos al cerrar el diagnostico.

Cloud21348:ordenly=true/workers0,16:13:53.425Z. Local:stop.requested16:15:29.607Z ystop.complete16:15:31.671Z. Sin listeners propios5470/5468/5218/8038/5297 al verificar. SQL3322 compartido permanece disponible, identidad11.4.14/recovery0 confirmada; no se detuvo. Scope financiero efimero termino con la excepcion y salida del proceso, sin habilitar escritorHTTP ni autoridad ordinaria.

## Presupuesto final y recursos protegidos

Censo conservador propio1.601.015.808bytes. Incluyendo maxima estimacion de guarda durante el intento: **1.616.547.840bytes**, bajo2.147.483.648; remanente **530.935.808bytes (506.34MiB)**. Libre final10.807.504.896bytes; minimo observado10.793.660.416 (10.052GiB).571muestras relevantes,0rechazos. Las cantidades incluyen todos los intentos,15fixtures,paquetes,perfiles,logs,archivos y reservas; no se desconto recuperacion externa ni se reinicio contabilidad. Informes finales agregan solo unos KiB y quedan en la reserva existente; medir de nuevo antes de cualquier futura autorizacion pesada.

26 originales protegidos verificados al final:24 en su ruta y2 punteros legitimamente sustituidos(budget/coordinator) contra las copias previas SHA. Se conserva el primer chequeo que comparo el puntero coordinador vivo y reporto diferencia esperada; el original archivado coincide. No hubo perdida de evidencia. Principal3323/Louis/XAMPP/original3318/respaldos/Windows no intervenidos ni consultadosSQL; caches npm/A4 conservadas; cambioB2 del usuario intacto.

## Pendiente antes de proponer otro intento

Bajo nueva autorizacion: alinear TODOS los consumidores de parada, incluidoPHP financiero y el transporte de contexto en lab-financial.mjs (su entorno aislado no hereda automaticamente intento8). Identificar la se?al por el intento/fixture registrado, sin rutas arbitrarias ni omitir guardas. Probar ligeros: se?al actual detiene; se?al historica conservada no se confunde; entorno aislado propaga contexto validado. Revalidar900s/5s,identidad,permisos y hashes. No implementar estos cambios ni probar otra integracion ahora. El presupuesto remanente NO autoriza noveno intento.

## Evidencia

`.runtime/b4-final-20261226/`: attempt8-prerequisites.json, attempt8-preserved-root-files.json, artifacts-attempt7-before8/, coordinator-attempt7.private.json,coordinator.private.json, integrated-attempt8.private.log, attempt8-read-only.json, attempt8-diagnosis.json, budget-after-attempt8.json, budget-after-attempt8-first-check.json, stop.json ystop-attempt8.json, resultadosJSON ycapturasCloud/Local/Localoffline. Intercambio:.runtime/b4-exchange-083de2d25cdbc93e/; paquete:.runtime/local-server/e21d2e21-ff0c-456b-8007-7e68f64af8d2/. Todo conservado; sin nueva publicacion estable.

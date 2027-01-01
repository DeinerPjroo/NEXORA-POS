31/12/2026 /83547469 resultado: alpha.5/B4abierto7/26. ACOnline+identidad3322 verificados. UNICA preparacionba9c46c2: Local125/128+DML/contrato,Cloud125/128+DML/contrato aprobados;5lecturasPHPgeneracion coherente(max173.4538ms),codigo reutilizado/estado nuevo yTLSFirefoxLocal aprobado. STOP INVENTORY_STALE:checkpoint682 02:30:25.938Z ->35.969Z,edad10031>10000ms; reserved=false durante refresco completo trasFirefox. Continuitylease rechazado secundario;no ajustar limites.2fixtures nuevos retenidos/34serie/0pedidosventaspagos/2cuentasSQLrevocadas confirmadas/PowerRequestreleased/procesospropios0/puertos cerrados. Integral10AUSENTE/NOejecutado,CloudFirefoxNOiniciado;sin reintento. Reserva400MiBfallida retenida integra;acumulado4023877632/global4026531840/saldo2654208;highwater117067776. B2usuariointacto/excluido,protegidosnointervenidos. Detener antesotra correccion/preparacion/integral;noalpha6/B5/merge. Ver docs/PHASE6_B4_FINAL_PREPARATION_83547469_RESULTS.md.

# 6-B4: perfil final autorizado, pendiente de corriente

31/12/2026, base `1d1c3b8`, rama `wip/offline-license-b4-0481`. Se mantiene **0.48.0-alpha.5**, B4 abierto, **7/26 (26,92 %)**.

## Estado real

La autorización `83547469` permite un máximo global de **4.026.531.840 bytes** y una cuota conjunta de **419.430.400 bytes**, desde el piso autenticado **3.604.447.232**. Incluye vinculación, una preparación y un integral 10, evidencia, drenaje y publicación. Se encadena el contador existente al predecesor cerrado, conservando todas las reservas históricas.

El primer preflight real de energía devolvió **`SUPERVISOR_AC_REQUIRED`: Windows PowerLineStatus `Offline`**. Se detuvo antes de ejecutar la identidad SQL. Se solicitó conectar el equipo a corriente y confirmar; no se asume que el paso del tiempo modifica esa condición.

**Cero conexiones SQL, esquemas, migraciones, cuentas temporales, procesos Cloud/Local, perfiles Firefox o PowerRequest.** No se ha creado contexto de preparación, consumido su marcador ni el del integral 10. La autorización sigue pendiente de ejecución; no se requiere otra autorización comercial para continuar cuando se satisfaga AC.

## Vinculación implementada

- Perfil explícito `83547469-integral10`, aprobación `83547469`, coordinación 10, piso/cap/global exactos y lease `integration-83547469`. Los consumidores Node y PHP conservan los controles de identidad, HMAC, revisión/digest, high-water y reserva.
- Nuevos selectores del orquestador existente: `node scripts/b4-attempt10-prepare.mjs --check-final-83547469`, después **una sola vez** `--prepare-final-83547469`. La primera opción no crea fixtures ni consume el marcador. Solo ejecutar tras confirmar AC y validar las guardas reales.
- Si la preparación aprueba, ejecutar **una sola vez** `node scripts/b4-final-stabilize.mjs --attempt=10-final-83547469`. El runner exige el sello nuevo y conserva el marcador global integral 10 existente, que continúa ausente.
- Nombres propios `attempt10-preparation-83547469-consumed.json` y `attempt10-prepared-83547469.json`; no se reabren o modifican los marcadores históricos.
- Instalador enlazado a la reutilización del artefacto aprobado; sin copia ni cambio de ACL del artefacto. Solo un futuro estado/identidad nuevos mediante los componentes existentes.
- Sellos de fuentes actualizados por componente. La evidencia de 24 regresiones se verifica contra la base aprobada `1d1c3b8`; los cambios de perfil se comprueban por separado. No se afirma que un hash anterior siga describiendo un archivo modificado.
- La cuota incluye lo ya observado en este mismo lease. El preflight admite `observado + remanente`, sin reiniciar el contador ni exigir erróneamente una nueva reserva de 400 MiB sobre lo ya contabilizado.

No hay otro supervisor, contador, empaquetador o fallback. Permanecen monitor 100 ms, inventario 5 s, frescura 10 s, lectura 4/500 ms, tolerancia 5 s y ventanas 600/720/900 s. El presupuesto completo conserva las partidas Firefox/compartidas y reserva DDL de 96 MiB.

## Comprobaciones dirigidas

**15 comprobaciones aprobadas, sin SQL**: 3 de Node, 11 de PHP y 1 de admisión del lease abierto. Cubren piso nuevo, rechazo del piso anterior, lectura del perfil nuevo, rechazo independiente de aprobación/lease/piso/cuota/global/coordinación anteriores, DDL provider/migrator y rechazo de aprobación o tipo DDL indebidos.

Durante la vinculación, una comprobación detectó que el prefijo nuevo había quedado incluido también en la rama del piso histórico: `approvedHistory()` devolvía `3179102208` en lugar de rechazarlo. Se corrigió exclusivamente esa condición y se conservó el primer diagnóstico. No se llegó a preparación/SQL.

La comparación de evidencia con `git show` detectó después una diferencia LF/CRLF: SHA Git `7e1e8db1…` frente al SHA físico aprobado `2d39c4c2…`. Se verificó que la representación CRLF exacta produce el hash aprobado; no se ignoró el hash ni se atribuyó a cambios funcionales. Se conservan las evidencias originales. Los 14 casos del perfil fueron capturados correctamente y la admisión adicional dio el caso 15; no se repitieron las 24 regresiones, las 31 anteriores, los 10.139 hashes ni pruebas generales.

`scripts/check-b4-final-profile.mjs` usa solo registros unitarios de archivos con identificador inválido para el runtime real; no puede autorizar SQL, HTTP operativo o finanzas. No sustituye la aceptación integral. `prerequisites-83547469-revision2.json` deriva de la evidencia inicial conservada y enlaza la modificación acotada de admisión; el código real verifica todos los hashes antes de preparar.

## Contabilidad abierta, sin confundir reserva con consumo

| Concepto | Bytes |
| --- | ---: |
| Piso cerrado autenticado | 3.604.447.232 |
| Cuota activa reservada, preparación/integral todavía pendientes | 419.430.400 |
| High-water conservador actual del lease, incluida reserva de seguridad | 23.068.672 |
| Acumulado piso + high-water | 3.627.515.904 |
| Remanente dentro de la cuota activa | 396.361.728 |
| Total comprometido piso + cuota completa | 4.023.877.632 |
| Máximo global autorizado | 4.026.531.840 |
| Saldo global no reservado | 2.654.208 |

Los 22 MiB observados son una cota conservadora que incluye 20 MiB de seguridad y 2 MiB de preparación/vinculación; **no son 22 MiB de archivos creados**. La cuota sigue abierta para la única preparación autorizada. No se descuenta la reserva fallida histórica de 250 MiB ni se suma el saldo de ninguna tarea cerrada. La publicación pertenece a la misma cuota; no es una reserva adicional.

## Continuación durable

1. Confirmación de corriente del usuario; comprobar de nuevo `requirePowerOnline()` y espacio inicial 9 GiB/mínimo 8 GiB. Si falla, detenerse sin crear contexto o fixture.
2. Reutilizar **la misma cuota abierta** señalada por `.runtime/b4-final-20261226/final-integration-budget-83547469.private.json`; no crear otra admisión ni ejecutar de nuevo los tests ya sellados sin cambios que los invaliden.
3. Ejecutar `--check-final-83547469`, comprobando sellos/artefacto/puertos. La identidad autenticada de 3322 se verifica antes de crear fixtures; si el iniciador seguro requiere intervención administrativa, solicitarla sin desactivar protecciones.
4. Una preparación Local y Cloud, máximo dos fixtures, y después integral 10 solo si sus prerrequisitos y el sello aprueban. No reutilizar Local histórico operativamente.
5. Ante fallo real conservar primera excepción, drenar procesos propios y revocar cuentas nuevas; no ejecutar otra preparación/integral automáticamente. Publicar alpha.6/cerrar B4 únicamente si todo aprueba.

Evidencias privadas bajo `final-integration-83547469`: cabecera/diario enlazados, `admission.json`, `AC-preflight-block.json`, primer fallo dirigido, registros unitarios, `prerequisites-83547469.json` y su revisión 2. No hay servicios propios que drenar ni PowerRequest que liberar en este punto.

Principal 3323, Louis Pizza, original 3318, XAMPP, respaldos y esquemas/operaciones anteriores no intervenidos. Cambio del usuario en B2 intacto y excluido del commit. No B5, sincronización, autoridad productiva, operación offline de Louis Pizza ni merge con main.

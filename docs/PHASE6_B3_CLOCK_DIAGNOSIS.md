# 6-B3: diagnóstico de reloj y validación final

25 diciembre 2026 — **6-B3 COMPLETED en alcance experimental**, versión 0.47.0-alpha.7. Alcance exclusivo de laboratorio MariaDB 3322. Sin cambios del reloj Windows, W32Time, firewall, confianza raíz, 3323, Louis Pizza ni XAMPP.

## Dos problemas distintos

**Identidad de arranque inestable, defecto confirmado.** `systemBoot()` usaba literalmente `Win32_OperatingSystem.LastBootUpTime`. Durante el mismo arranque físico, la lectura conservada pasó de `2026-12-24T14:37:45.5000000Z` a `2026-12-24T14:37:49.1620470Z`. `recoverBoot()` comparaba las cadenas y generaba otro UUID al reiniciar el servicio. El evento System/Microsoft-Windows-Kernel-General 12, registro 144463, conservó `StartTime=2026-12-24T14:37:45.5000000Z`.

La corrección utiliza ese campo del evento de arranque. No redondea CIM ni aumenta una tolerancia para decidir identidades. Si falta el evento o es inválido, el inicio falla de forma cerrada. Prueba dirigida reproduce la rotación con ambos valores CIM y conserva el UUID con la fuente corregida. Las pruebas existentes siguen diferenciando arranques distintos y rechazando registros alterados.

**Diferencia UTC/monotónico, condición de seguridad real.** Corregir la identidad no elimina el desfase de la referencia temporal. Muestra directa del laboratorio del 25dic a las 10:00:24 UTC:

| Dato | Valor |
|---|---:|
| UTC observado, segundos Unix | 1798192824 |
| Ancla UTC persistida | 1798150018 |
| Último UTC aceptado | 1798150072 |
| Ancla monotónica, nanosegundos | 26956891616600 |
| Monotónico observado, nanosegundos | 69769625180000 |
| Segundos UTC transcurridos | 42806 |
| Segundos monotónicos transcurridos | 42812.7335634 |
| UTC esperado por la fórmula vigente | 1798192830 |
| Observado menos esperado | **−6 segundos** |

Fórmula: `anchor_wall + intdiv(tick - anchor_tick, 1000000000)`. La condición exacta de esta muestra fue `abs(1798192824 - 1798192830) > 5`. Boot distinto, UTC menor que último aceptado y monotónico menor que ancla eran falsos. Se conservó el límite de cinco segundos. Las unidades son segundos enteros y nanosegundos enteros de 64 bits; las cifras observadas no desbordan PHP/SQL. La zona horaria no cambia el timestamp Unix.

Esto demuestra una divergencia respecto al **ancla**, no que el reloj actual esté seis segundos equivocado frente a UTC. Stripchart de solo lectura contra time.windows.com, 25dic 11:47 Colombia: −21.1878, −60.0061, −37.6581, −22.3048 y −40.6658 milisegundos. No se ejecutó sincronización ni se alteró el reloj.

## Cronología y límite de la evidencia histórica

- Cuarentena inicial: 24dic16:32:39 Colombia, después del reinicio Windows real. El arranque anterior estaba fechado 11dic.
- Revalidación del propietario ficticio con contraseña/MFA: 24dic17:06:58; referencia persistida corresponde al nuevo UUID. El reloj llegó a aceptar solicitudes hasta 17:07:52. No hubo extensión de grants.
- Windows registra ajuste RTC de −1312 ms alrededor de 25dic00:48:42Z, suspensión desde 00:48:39.609Z y reanudación 09:48:25.359Z, otra suspensión/reanudación breve y ajustes RTC de +62469 ms y de svchost de +3661 ms alrededor de 09:50Z.
- Segunda cuarentena: 25dic04:52:17 Colombia, después de las reanudaciones. La referencia previa quedó persistida y ya no coincidía con la relación UTC/monotónico medida.
- Reiniciar después el proceso con CIM cambiante añadió otra rotación de UUID, independiente de la divergencia de seis segundos.

El evento original de cuarentena guardaba solo tipo y fecha: **no es posible recuperar el tick y desfase exactos del instante inicial de 04:52:17**. La muestra de 10:00:24Z sí tiene valores completos. Los eventos Windows acreditan las suspensiones y correcciones; no permiten asignar con precisión qué fracción del desfase residual procede de cada ajuste. No se afirma una deriva constante ni que NTP esté mal. No se atribuye a concurrencia o a conversiones sin evidencia.

## Cambios conservadores

- Captura única UTC/monotónico por evaluación, bajo el lock existente. Mismo límite y mismas causas de rechazo.
- Evidencia estructurada al producirse una nueva cuarentena: motivo, boot anterior/actual, valores esperados/observados, anclas y diferencia. Se registra después del commit independiente de cuarentena; sin contraseñas, PIN, cookies ni factores.
- La cuarentena sigue persistiendo frente a rollback de autorización y reinicios de procesos. No se limpia automáticamente porque NTP parezca correcto.
- Revisión temporal CLI acotada al fixture registrado 3322, con contraseña, MFA de un uso, UUID/replay y boot esperado. Inicializar un fixture nuevo exige que aún no tenga reloj; no sirve para reiniciar un reloj sano. Revisar una cuarentena existente exige estado previo, referencias correctas y ausencia de retroceso UTC. Sin endpoint HTTP ni activación de operaciones reales.

Pruebas puras: caso observado sigue bloqueado antes/después; límites ±5/6, retrocesos y doce horas consistentes. Ninguna prueba cambia el reloj Windows. La observación en vivo se registra por separado: un periodo estable no certifica suspensiones futuras ni autoriza ignorar ajustes legítimos mayores que la política.

## Recuperación de la interrupción y contexto nuevo

No había un ejecutor de validación duplicado. La auditoría no contiene el UUID del intento interrumpido; la revisión no confirmó su transacción. Las cuatro autorizaciones originales coinciden por UUID, revisión, vencimiento y revocación con el checkpoint. Cero ventas y pagos en el fixture.

El lease del piloto `1507d37e-5553-467b-93f5-2f25d587b62f` venció el 25dic13:27:25Z. Se drenó y revocó su cuenta SQL; base, certificados, checkpoint, referencias y cuarentena se conservaron. No se amplió ni reactivó.

La autorización adicional aprobada utiliza otra instalación: `3a274b92-8413-4362-9a39-91db4d580a28`, marcador privado independiente `local-identity-final-pilot.private.json`, solo 3322. Datos ficticios y DML limitado. La evidencia incluye revisión contraseña/MFA, rechazos negativos, permisos mínimos, vinculación sintética, HTTPS/WSS real con CA propia y bloqueo de HTTP saliente Laravel. Esto no equivale a desconexión física de Internet ni a pruebas en otro teléfono.

## Aceptación final ejecutada

| Criterio | Evidencia real |
|---|---|
| Reinicio Windows detectado con la fuente corregida | Checkpoint anterior con arranque 11dic; evento inmutable 24dic14:37:45.500Z, posterior al checkpoint 24dic13:45:30.880Z. No hubo otro reinicio Windows. |
| Contraseña/MFA | Revalidación post-OS original conservada. En el contexto nuevo: contraseña y factor incorrectos rechazados, factor válido aceptado, replay exacto y reinicialización de reloj sano rechazada. |
| Nueva autorización independiente | Grant `57b64cf4-2222-4a1f-9345-c694880eb37e`, revisión inicial 1, permiso único `orders.view`, vencimiento original 25dic13:00:15 Colombia. Sin extensiones. |
| Acceso y permisos | Login local, `auth/me=200`, productos=403 y ruta Cloud=404. HTTP saliente Laravel bloqueado; no se afirma aislamiento global de red. |
| HTTPS/WSS | Peticiones HTTPS y heartbeat WSS reales con CA verificada, sin excepciones TLS. CA estable durante los dos reinicios de servicio. |
| Observación temporal | 609.0342838 segundos, 28 muestras, variación relativa máxima UTC/monotónico 0.7165 ms. Comprobación directa PHP: esperado 1798218611, observado 1798218612, diferencia +1 s por granularidad entera; cuarentena=0. |
| Reinicio de servicio autorizado | Conservó UUID `df831485-4ced-4fd8-a4ad-fb94ab240633`, reloj, login local y WSS. Sin otro arranque Windows ni cambio de referencias manual. |
| Revocación nueva | HTTP403 y WSS cerrado4003. Segundo reinicio de servicio conserva el rechazo incluso tras login válido; revisión final2/revoked_at presente. |
| Autorizaciones antiguas | Cuatro registros originales idénticos al checkpoint por UUID/revisión/vencimiento/revocación. Se reutilizan los rechazos previos comprobados; cuenta del piloto vencido eliminada. Su cuarentena sigue1, no fue limpiada. |
| Cierre | Runtime drenado, cuentas SQL propias de ambos pilotos=0, cero ventas/pagos del contexto nuevo, cero transacciones/conexiones ajenas antes de apagar3322 por SHUTDOWN. Cero listeners3322/5208/8028/5298/5448. |
| Nexora habitual | Frontend5174 y health backend8001 responden HTTP200 después del cierre. No se ejecutaron consultas, migraciones ni escrituras SQL en3323 en este incremento. |

Pruebas dirigidas adicionales: Node2 casos de arranque; PHP2 casos/12 aserciones temporales; sintaxis y formato de archivos afectados. Sin suites generales, nuevos builds React, capturas ni repetición del piloto físico Samsung. Los fallos intermedios no se declaran aprobados: guard de lectura exigía `DATABASE()` y modo de esquema correctos, comparación de filas se normalizó por UUID/clave y un rechazo de revisión correspondió a UUIDs distintos producidos por la antigua fuente CIM. Las evidencias finales son las indicadas en esta tabla.

Evidencias privadas retenidas: `clock-root-cause-observed.private.json`, `clock-investigation-windows-events.private.json`, `interrupted-recovery-proof.private.json`, `native-reboot-proof.private.json`, `final-validation.private.json` y `final-closure-proof.private.json`, además de certificados, manifiestos, SQL y checkpoint previos. No se publican claves, cookies, contraseñas ni factores. No se afirma restauración nueva del SQL de checkpoint.

## Dependencias y límites

El cierre corresponde a identidad/autenticación **experimental de desarrollo**, no a activación offline comercial ni certificación de producción. La identidad deja de depender de CIM; la diferencia UTC/monotónico permanece protegida por el mismo límite. Una corrección futura que exceda la política debe volver a bloquearse y revisarse con factores válidos. Diez minutos estables no prueban cualquier suspensión, carga o red futura.

Vigencias comerciales definitivas, autoridad/aprovisionamiento remoto y entrega de revocaciones dependen de6-B4/B5/6-C. La pérdida de todos los factores sigue requiriendo verificación externa autorizada, sin bypass local. Se conserva el alcance físico Samsung/Chrome previamente aceptado para6-B2; no se extiende a iPhone ni a otras redes. **Detener antes de6-B4 y de fusionar main. No activar offline en Louis Pizza.**

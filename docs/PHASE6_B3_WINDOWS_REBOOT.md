25dic2026 /0.47.0-alpha.7:6-B3 COMPLETED en alcance experimental. Resultado vigente y limitaciones: [diagnostico y cierre](PHASE6_B3_CLOCK_DIAGNOSIS.md). Pilotos cerrados y3322 apagado; instrucciones inferiores son historia, no reactivar leases ni ejecutar el coordinador antiguo. No6-B4/merge/offlineLouis.

# 6-B3: validación mediante reinicio real de Windows

24 de diciembre de 2026 — 0.47.0-alpha.6, preparación completada; reinicio y validación posterior **pendientes**. 6-B2 aceptado exclusivamente en Samsung S25 Ultra/Chrome. No cerrar 6-B3, fusionar main, iniciar 6-B4 ni activar offline en Louis Pizza.

## Punto durable

- Instalación experimental: `1507d37e-5553-467b-93f5-2f25d587b62f`.
- Carpeta privada: `.runtime/local-server/1507d37e-5553-467b-93f5-2f25d587b62f`.
- Base exclusiva 3322: `nexora_test_dea8adba53d70cd4`; cero ventas y pagos.
- Checkpoint: `reboot-checkpoint.private.json`; SHA-256 `700bb2d9820f9d61f6b7881ba83187cec6e0b925f19095d541d3afbcdd7c9714`.
- Respaldo lógico: `reboot-before.sql`, 343644 bytes; SHA-256 `79b335c71eded58d966ab30a0d5feeedbcd25d84a8dc35ca8c309b687d5b46e6`. Archivo y hash comprobados; no se afirma restauración de este respaldo.
- CA pública: `CD:D8:E9:CB:50:68:0A:DE:6B:2C:16:A8:93:25:71:B9:FE:99:AF:27:7A:6D:F7:0C:C9:BD:6F:E3:A6:A2:FB:11`. Claves privadas DPAPI conservadas, sin instalar confianza automáticamente.
- Lease de laboratorio hasta 25dic2026 13:27:25 UTC. No es una autorización comercial offline. Los grants originales de una hora vencen antes, aproximadamente 24dic 14:38 UTC (09:38 Colombia): no prorrogarlos para aprobar la prueba.

No publicar archivos privados de esta carpeta, credenciales, cookies, factores MFA ni SQL. Las versiones anteriores del checkpoint se conservan: se reforzó la evidencia de arranque y se corrigió la caché de comprobación del drenaje durante la preparación, sin cambiar los plazos ni datos de autorización.

## Comprobaciones previas ejecutadas

HTTPS con CA propia y heartbeat WSS reales; propietario con MFA y empleados ficticios autorizado, revocado y vencido naturalmente. Recuperación asistida real revoca la autorización y sesión anteriores; nueva autorización explícita permanece diferenciada. Rechazo de revocado/vencido comprobado. Credenciales locales protegidas y hashes de doce tablas registrados. Bloqueo de HTTP saliente Laravel durante el escenario, sin afirmar aislamiento global de red. Sin modificar el reloj.

Intento de continuar antes de un reinicio real rechazado. El guard inicial del evaluador rechazó correctamente un contexto runtime distinto; se reutilizó la comprobación estricta del lease runtime, sin debilitar las protecciones compartidas. Sintaxis Node/PHP/PowerShell y formato dirigidos aprobados; no suites generales ni compilación React por rutina.

Principal 3323 comprobada solo lectura: recovery=0, 116 migraciones, **2712 ventas y 2921 pagos**; once tablas/95200 filas conservan los hashes originales. Sin migraciones experimentales ni escrituras operativas principales.

Los pilotos B2 y B3 terminaron ordenadamente; cuenta del piloto B2 cerrada, cuenta del escenario B3 conservada para continuar. Prueba posterior al drenaje confirma los doce hashes y credenciales. Ambas instancias privadas 3322/3323 tenían cero transacciones InnoDB activas y se apagaron por SHUTDOWN normal. Puertos de ambas y runtimes comprobados sin listeners. XAMPP 3308 permanece intacto y requiere cierre manual por el usuario antes de reiniciar. No se ejecutó reinicio de Windows ni terminación forzada de MariaDB.

## Antes de reiniciar

1. Guardar archivos y trabajo abierto en Visual Studio Code.
2. Detener manualmente MySQL desde el panel XAMPP; el agente no está autorizado a intervenir esa instancia. Cerrar normalmente las terminales de desarrollo Nexora que sigan abiertas.
3. Confirmar al agente que todo está listo. Esperar su última comprobación antes del reinicio manual normal de Windows. No usar apagado forzado.

## Después de encender: continuar desde Visual Studio Code

Abrir `C:\xampp\htdocs\NEXORA POS`, conservar la misma cuenta Windows y esta rama experimental. Informar al agente: «Windows ya reinició; continúa la prueba 6-B3 desde docs/PHASE6_B3_WINDOWS_REBOOT.md».

El agente ejecutará en PowerShell:

```powershell
cd "C:\xampp\htdocs\NEXORA POS"
node scripts/local-reboot.mjs inspect
```

El coordinador verifica arranque real posterior al checkpoint, identidad, archivos fijados y respaldo antes de arrancar 3322/3323 con sus iniciadores existentes, backend 8001, frontend 5174 y runtime experimental HTTPS 5448. No restaura Capture 5198 automáticamente. No duplicar procesos ni crear un piloto nuevo. Nexora debe responder en http://127.0.0.1:5174/.

La inspección debe comprobar persistencia antes de las solicitudes HTTP, registrar la cuarentena de reloj/arranque (423) y rechazar o expirar las sesiones anteriores. **Detenerse aquí y pedir al usuario comprobar y confirmar la fecha/hora reales.** No anclar automáticamente ni evadir la cuarentena.

Solo tras confirmación explícita de fecha/hora:

```powershell
node scripts/local-reboot.mjs revalidate --time-confirmed
```

La revalidación requiere propietario ficticio, contraseña y factor MFA existente; registra recibo durable, sin ampliar autorizaciones. Comprueba autorización local vigente, rechazo de revocados y vencidos, credenciales, HTTPS/WSS y ausencia de consultas Cloud obligatorias dentro del escenario. Una sesión anterior puede estar vencida por su límite de 15 minutos; no equivale a pérdida de credenciales. Si el grant autorizado ya venció, conservar su rechazo y acordar una nueva autorización explícita, sin reescribir el original ni declarar aprobado ese caso.

## Condiciones de parada y cierre

Si faltan archivos, cambian hashes/CA/identidad, vence el lease, aparecen procesos ajenos o difieren los conteos principales: detenerse, conservar evidencias y no recrear ni reparar automáticamente. Mantener originales 3318, 3323, XAMPP y respaldos. El punto durable permite diagnosticar sin limpiar datos.

Tras resultados reales, verificar criterios oficiales y dependencias de los documentos B3 existentes, actualizar continuidad y publicar en la rama experimental. No declarar cierre por haber preparado el mecanismo. Windows, sesión/arranque y revalidación posteriores siguen **NO ejecutados** en esta entrega.

## Inspeccion posterior real, 24dic2026

Reinicio real Windows y UUID de arranque distintos comprobados; checkpoint, fuentes fijadas, respaldo, identidad y CA intactos. Runtime listo; doce hashes persistentes y credenciales iguales. Cuarentena real423/quarantined1; las tres sesiones anteriores devuelven401. Evidencia privada reboot-after-inspection.private.json. Revalidacion NO ejecutada: esperar confirmacion humana fecha/hora. Los plazos originales no se prorrogan.

El coordinador agoto timeout pese a que los iniciadores SQL/web finalizaron con status0/readiness; los servicios quedaron activos. Se completo la inspeccion por etapas, con las mismas comprobaciones de hashes/arranque antes del cliente --inspect-reboot, sin modificar fuentes fijadas ni checkpoint. Correccion del problema de espera del lanzador pendiente; no afirmar causa unica ni cierre6-B3. Cambio existente en PHASE6_B2_LOCAL_NETWORK.md ajeno a este incremento conservado.

## Revalidacion explicita confirmada

Usuario confirma24dic2026 17:05Colombia; Windows17:05:45-05 coincide. Password+MFA del propietario ficticio revalidan el nuevo boot, sin ampliar plazos. Los doce hashes fueron comprobados antes de revalidar y las credenciales permanecen. Grants originales autorizado/revocado/vencido ahora403: transcurrieron sus ventanas originales, no fallo de persistencia ni autorizaciones revividas. Evidencia reboot-expired-grants-proof.private.json. Falta nueva autorizacion explicita de laboratorio para comprobar acceso actualmente autorizado/WSS; no declarar B3cerrado. Principal posterior sololectura recovery0/2712ventas2921pagos/116migraciones/11hashes95200filas intactos.

# Recuperacion operativa y cierre 6-A4

22 diciembre 2026 · version 0.44.0. La autorizacion expresa cubre retirar solo `working10` y promover una instancia independiente MariaDB 11.4 tras comprobar espacio e integridad. No autoriza 6-B1.

## Retirada y espacio

El 18 diciembre se retiro exclusivamente `.runtime/recovery3318-20261218/working10`, apagada y sin proceso asociado. Sus datos estaban conservados en el SQL recuperado, la restauracion 3322 y el original protegido. Se conservaron configuracion, logs, manifiesto SHA256 de sus 412 archivos y evidencias en `.runtime/cleanup2-20261218/working10-evidence`. Se liberaron 952.184.832 bytes observados; quedaron 8,049 GiB. No se retiro ninguna otra instancia.

Al continuar el 22 diciembre habia mas de 23 GiB disponibles. Paso el presupuesto de 4 GiB de restauracion mas 1 GiB de margen, con minimo inicial de 8 GiB. El espacio puede variar por actividad del equipo; la diferencia adicional no se atribuye a limpiezas de esta tarea.

## Instancia principal nueva

- MariaDB oficial **11.4.14**, binario privado ya evaluado en 6-A2, sin nueva descarga ni instalacion global.
- Puerto **3323**, solo `127.0.0.1`; raiz `.runtime/main11-3323-20261222`, datadir nuevo `data`, configuracion `my.ini` y logs propios.
- Base `nexora_pos`; credenciales SQL nuevas privadas. Cuenta de aplicacion limitada a SELECT/INSERT/UPDATE/DELETE sobre esa base; administracion separada.
- Restauracion logica de `recovered-current.sql`, SHA256 `01d789e29eb7acd8d853558b6e9e4752b00e364bf646f5368726a1b2c3c28118`. No se copiaron archivos internos 10.4 a 11.4.
- `backend/.env`, identidad fija e iniciador operativo actualizados exclusivamente a 3323. APP_KEY, usuarios de Nexora, contrasenas, permisos y contratos conservados.
- 115 migraciones aplicadas, ninguna pendiente del nucleo. La migracion experimental 113 sigue fuera del nucleo; no se aplico a la principal.

## Integridad comprobada

Antes de acceso aplicativo, los hashes y conteos de las **152 tablas / 646.943 registros** coincidieron exactamente con la restauracion protegida. CHECK correcto, **417 FK / cero huerfanos**. El apagado SQL limpio, reinicio normal y segunda comparacion completa conservaron todos los hashes. Autenticacion correcta y contrasena incorrecta rechazada.

| Concepto recuperado | Resultado |
| --- | ---: |
| Pedidos | 2.726 |
| Ventas | 2.712 |
| Pagos | 2.921 |
| Total documentado y pagos | 253.133.500 COP |
| Devoluciones | 84 / 84.000 COP |
| Neto despues de devoluciones | 253.049.500 COP |
| Propinas asignadas / devueltas | 2.022.000 / 2.000 COP |
| Ultimo cobro conservado | 17 diciembre 2026, 11:54:04, fecha SQL |
| Movimientos de inventario | 40.516 |
| Compras / proveedores / clientes | 90 / 12 / 500 |
| Cajas cerradas / abiertas | 32 / 1 |

Se verificaron bytes y SHA256 de los **590 comprobantes privados**; cero adjuntos de soporte registrados. Original 3318: 412 archivos SHA256 sin cambios. SQL y ZIP originales integros; las 36 tablas de identidad 6-A3 y las 152 tablas recuperadas del laboratorio 3322 siguen iguales. Configuracion y binario protegidos de XAMPP sin cambios. No nuevas ventas, migraciones ni pruebas destructivas sobre la principal. El login normal modifica solamente su estado aplicativo de autenticacion/auditoria cuando corresponde; no se afirma inmovilidad de todas las tablas despues de navegar.

## Uso y operaciones

Verificacion dirigida: tres pruebas puras de identidad (60 aserciones) rechazan puertos/datadirs protegidos y conservan el aislamiento del laboratorio; Pint, sintaxis PHP, AST PowerShell y diff comprobados. Chrome con credenciales normales existentes verifico Terminal, Admin/Analytics, entrada independiente de Cloud y pagina publica, sin errores JavaScript. Desde los controles reales de Analytics se genero y visualizo el reporte del 15 noviembre al 17 diciembre: 2.712 ventas, total253.133.500, devoluciones84.000, neto253.049.500, saldo0; coincide con SQL. La ruta existente `/ventas` tambien se verifico.

El primer recorrido agoto la espera inicial de Admin; el helper de espera se corrigio (un intento uso una API inexistente de expect y no se conto como aprobado). El primer helper de ventas apunto a `/admin/ventas`, que no existe; se corrigio a `/ventas`. Solo los recorridos finales satisfactorios constituyen evidencia. No se modificaron las interfaces para adaptar las pruebas. Tras verificar pantallas se completo otro apagado/reinicio mediante los scripts operativos definitivos, manteniendo importes y conteos financieros.

Abrir **http://127.0.0.1:5174/**. Desde la raiz del proyecto:

```powershell
.\scripts\nexora-database.ps1 status
.\scripts\nexora-database.ps1 start
.\scripts\dev-backend.cmd
.\scripts\dev-frontend.cmd
```

El iniciador reutiliza la instancia verificada, rechaza procesos ambiguos, otro datadir, recovery o puertos ajenos; nunca arranca el original 3318. Para apagar solo la instancia privada: `.\scripts\nexora-database.ps1 stop`, despues de terminar operaciones de caja y peticiones. No cerrar el proceso a la fuerza.

En **Admin → Nexora Analytics → Ventas por periodo**, elegir **15 noviembre a 17 diciembre 2026**, sucursal principal; aplicar periodo y preparar reporte. Para solo el lote mensual: 15 noviembre a 14 diciembre. El total general incluye operaciones previas y el cobro posterior, no solamente los 2.700 pedidos simulados.

## Reversion y limites

Copias privadas de la configuracion anterior en `main11-3323-20261222/backend-before.private.env` y `credentials-before.private.json`; original, SQL, ZIP y laboratorio conservados. Si hay un problema: detener escrituras y guardar respaldo logico actual antes de intervenir; detener 3323 mediante SHUTDOWN con identidad comprobada. No activar automaticamente el original averiado ni restaurar un backup antiguo sobre datos nuevos. Revertir codigo/configuracion requiere un destino sano comprobado y preservar las operaciones posteriores. No ejecutar `down`, fresh, wipe ni intercambiar datadirs entre versiones.

La causa APPCRASH anterior no esta determinada. Arranque/reinicio y funcionamiento verificados acotadamente, no garantia indefinida. Electron preferente aprobado; la evaluacion 6-A4 no equivale a producto Desktop distribuido. Firma, actualizaciones, hardware fisico, TLS/MFA de produccion, Sync, Mobile y offline conservan sus limites anteriores. **6-B1 no iniciado.**

Comprobacion final del iniciador HTTP: se detecto espera residual en el proceso PHP8001 anterior. Se verifico su cadena PHP/cmd/servidor y se reinicio exclusivamente ese backend con `--no-reload`; XAMPP y SQL permanecieron intactos. Tras disponibilidad, el marcador de identidad del proyecto y `/up` respondieron correctamente, al igual que frontend5174. No se aumento el timeout de la guarda ni se omitio la comprobacion de identidad.

Evidencias privadas: `.runtime/main11-3323-20261222`, `.runtime/main11-ui.private.json`, `.runtime/main11-reports.private.json`. Nunca publicar credenciales, dumps ni comprobantes.

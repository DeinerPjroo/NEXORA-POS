# Prueba fisica de Nexora Capture - Louis Pizza

Validacion fisica confirmada por el usuario el15/12/2026, Samsung S25 Ultra con Google Chrome: QR temporal independiente, toma de fotos, correccion de recarga, envio/recepcion automatica, telefono vinculado, registro directo, aprobacion y rechazo. PAY16 cerrado en ese alcance. No se proporcionaron versiones de navegador/Android ni se probo un iPhone fisico; iPhone es pendiente externo. Las secciones de pruebas anteriores conservan evidencia historica, sustituida por esta confirmacion para el estado actual.

## Recarga al volver de la camara - 15/12/2026

El usuario informa funcionamiento general y recarga intermitente al aceptar la foto, tanto con QR como telefono vinculado. Desde0.35.10, `npm run capture --prefix frontend` compila la aplicacion y sirve una vista estable en5198, sin cliente de recarga de Vite. No cambia la sincronizacion de pedidos/fotos ni el backend. Conserva builds en `.runtime/capture-web` sin eliminarlos. Al actualizar codigo, reiniciar SOLO Capture para recompilar cuando no haya fotos en proceso; no aplica cambios automaticamente a una captura abierta.

Aplicado y verificado en la instalacion actual. Para probarlo en el Samsung: cerrar la pestana Capture anterior; generar/escanear un QR temporal nuevo. Para telefono vinculado, volver a abrir `/captura-vinculada` conservando su cookie, o vincular de nuevo si expiro. Tomar, aceptar y enviar una foto en cada modo. Falta confirmar fisicamente que la recarga no vuelve a ocurrir; el cambio elimina un mecanismo concreto de recarga, no acredita comportamiento de la camara/Android bajo cualquier condicion.

Regresion automatizada:2 casos sobre bundle estable, cambian de pestana y pasan offline/online manteniendo foto y documento (`timeOrigin`), luego envian a caja y completan cobro en fixtures aislados. Configuracion reproducible: `npm.cmd run test:e2e --prefix frontend -- --config=playwright.capture-stable.config.ts payments-capture-qr.spec.ts payments-capture-devices.spec.ts`. API8011, builds E2E separados, sin tocar3318 ni servicios compartidos.

## Aceptacion automatizada del 14/12/2026

Aprobados5 recorridos Chromium y4 WebKit, mas carrera SQL3320 de aprobacion/rechazo/replay (1 caso/14 aserciones). Incluye QR temporal, carga de imagen JPEG generada, recepcion automatica, telefono vinculado, cobro directo, acceso con credenciales sin plaza POS, aprobacion/rechazo desde interfaz movil y conservacion de comprobantes. Se repitieron solo casos afectados por correcciones del transporte/selectores de prueba. No se cambiaron reglas de negocio ni seguridad de cookies.

WebKit en Windows usa contexto movil y origen HTTP privado real del proxy temporal E2E5197; no es Safari en un iPhone fisico. La interceptacion de Playwright alteraba multipart y omitia cookies; el nuevo transporte conserva bytes y cabeceras. Destino fijo5199, API8011 y SQLite E2E dedicado; no utiliza Capture5198 ni la base3318. El proxy requiere bandera E2E, verifica identidad e IP local y rechaza puerto ocupado sin detener servicios. No cambia firewall.

Para repetir SOLO cuando sea necesario, desde la raiz del proyecto:

```powershell
$env:PLAYWRIGHT_BROWSERS_PATH = Join-Path (Get-Location) '.runtime/playwright-browsers'
npx.cmd --prefix frontend playwright install webkit
$env:NEXORA_E2E_REVERB = '1'
npm.cmd run test:e2e --prefix frontend -- --config=playwright.capture-webkit.config.ts payments-capture-qr.spec.ts payments-capture-devices.spec.ts payments-verification.spec.ts
```

La IP de este entorno de pruebas es192.168.1.4. Si no pertenece al equipo, el proxy se niega a iniciar; no modifica la red. Estos resultados no sustituyen el escaneo optico ni el uso de camaras fisicas. El reporte fisico de Samsung/Chrome sigue limitado a vinculacion y toma de foto; envio, recepcion y decisiones reales siguen sin confirmacion del usuario.

## Configuracion actual

- Louis Pizza, empresa 1: DEMO Cloud oculto, anual sin cobro, del 14/12/2026 al 14/12/2027. Conserva los modulos anteriores.
- Comprobantes: 100 MiB. Telefonos Capture vigentes: 2. No se asigno el plan a otros restaurantes.
- Transferencia: comprobante opcional; carga, QR temporal y telefono vinculado habilitados. Verificacion opcional: permite registro directo o solicitud previa. La referencia sigue siendo obligatoria.
- Caja PC: http://127.0.0.1:5174/pos . Capture WiFi: http://192.168.1.4:5198 . Backend privado: 127.0.0.1:8001 . Reverb de caja: 127.0.0.1:8085.
- Los QR Capture no usan localhost. No son los QR bancarios de las cuentas receptoras.
- Reverb queda privado al PC. La cola del telefono tiene actualizacion automatica de respaldo cada 5 s; la recepcion en caja comprueba tambien cada 2 s. Mantener el navegador del telefono abierto.

## Iniciar despues de reiniciar Windows

Desde PowerShell, en `C:\xampp\htdocs\NEXORA POS`, usa una terminal para cada servicio que no este ya iniciado:

```powershell
.\scripts\dev-backend.cmd
```

```powershell
npm run dev --prefix frontend
```

```powershell
npm run capture --prefix frontend
```

Opcional para avisos inmediatos en caja, en otra terminal:

```powershell
cd backend
C:\xampp\php\php.exe artisan reverb:start --host=127.0.0.1 --port=8085
```

Desde0.35.8, `dev-backend.cmd` reconoce el backend existente de este mismo proyecto y termina sin iniciar otro servidor. Si el puerto pertenece a otro proyecto o no permite validar su identidad, se detiene sin intervenirlo. La comprobacion de identidad solo existe en desarrollo local.

El iniciador del backend comprueba/inicia exclusivamente la instancia privada 3318. XAMPP 3308 no sustituye esa instancia. No lanzar un segundo backend o Reverb si sus servicios ya estan funcionando. Los iniciadores de frontend y Capture reconocen su instancia existente.

## Probar QR temporal desde el Samsung

1. Conecta PC y Samsung al mismo WiFi. En el telefono abre http://192.168.1.4:5198/captura-vinculada para comprobar que carga Capture; sin vinculo puede indicar falta de autorizacion.
2. En el PC inicia sesion con el administrador de Louis Pizza, entra a Terminal, abre su caja si hace falta y prepara un pedido de prueba identificable. Usa un pedido propio de prueba, no una cuenta real de un cliente.
3. Pulsa Cobrar y elige Transferencia. Revisa importe, cuenta receptora opcional y referencia de prueba. Deben aparecer Adjuntar comprobante, Foto desde el telefono (QR), Foto con telefono vinculado y Enviar a verificacion antes de cobrar.
4. Pulsa Foto desde el telefono (QR), luego Generar QR temporal. Escanea ESTE QR de la instalacion actual con la camara del Samsung; abre el enlace en su navegador.
5. Elige Foto del comprobante, toma una fotografia de prueba y pulsa Enviar fotografia a caja. Los formatos admitidos son JPG/PNG/WebP.
6. Espera Foto recibida en el telefono y la miniatura Comprobante recibido en caja, sin recargar el PC. El QR dura 5 minutos y permite una fotografia; si vence, genera otro.
7. La fotografia no registra un pago. Decide entre registro directo y verificacion segun el apartado siguiente.

## Probar telefono vinculado

1. En el cobro de un pedido de prueba, elige Transferencia y Foto con telefono vinculado.
2. Pulsa Vincular telefono a la caja, elige la vigencia y Generar QR para vincular.
3. Escanea el QR desde el Samsung, escribe Samsung S25 Ultra y pulsa Vincular a la caja. Usa siempre el mismo navegador del telefono para conservar ese vinculo. No requiere credenciales empresariales para fotografiar y no concede permisos de cobro ni aprobacion.
4. En el PC selecciona ese telefono y pulsa Solicitar fotografia a este telefono.
5. En el Samsung manten abierto Capture, abre la solicitud de la cola, toca Fotografiar comprobante y Enviar esta fotografia. La foto debe llegar automaticamente a la solicitud correspondiente del PC.
6. Repite con otro pedido si quieres comprobar la cola, usando una captura nueva para cada contexto. No cambies importe/metodo/pedido despues de generar una solicitud: cancela y crea otra si cambian.
7. Al terminar revoca el telefono desde caja. El vinculo tambien vence por su vigencia, cierre de caja o fin de la autorizacion original; no es una sesion empresarial.

## Registro directo o verificacion

- Directo: deja desmarcado Enviar a verificacion antes de cobrar y pulsa Confirmar pago manual. Esto SI registra el pago en la base de desarrollo.
- Con verificacion: marca la casilla y pulsa Enviar a verificacion. Hasta aprobar no hay pago ni ingreso. Puedes volver a otros pedidos.
- En Admin, abre Ventas > Verificacion de pagos (`/ventas/verificaciones`). Revisa el comprobante y aprueba o rechaza con la cuenta autorizada.
- Para aprobar desde el Samsung usa Abrir en telefono en ese centro, escanea su QR e inicia sesion con tus credenciales individuales. Este acceso es distinto del QR de fotografias y respeta autenticacion/MFA/permisos.
- Aprobar registra el pago una sola vez. Rechazar libera la reserva para corregir o cobrar de otra manera. Una imagen o aprobacion manual no constituye confirmacion bancaria.
- Para exigir siempre la revision: Admin > Metodos de pago > Transferencia > Verificacion antes de cobrar = Obligatoria. Comprobantes privados se configura por separado como opcional/obligatorio. Cambia estas reglas antes de crear solicitudes, no durante una verificacion pendiente.

## Si algo no aparece

- Recarga la terminal tras el cambio de configuracion y entra con el administrador de Louis. Los empleados necesitan sus permisos de comprobantes, cobro y solicitud de verificacion; aprobar/rechazar requiere permisos separados.
- Si el telefono no carga 192.168.1.4:5198, comprueba el mismo WiFi y que el PC conserve esa IP. No se modifico el firewall. Un bloqueo de red debe diagnosticarse antes de autorizar cambios.
- Si cambia la IP WiFi, actualizar exclusivamente NEXORA_CAPTURE_URL y el origen exacto de Capture en SANCTUM_STATEFUL_DOMAINS del backend, conservando los demas origenes; reiniciar solo los servicios afectados.
- No borrar comprobantes ni vinculos directamente de MariaDB. Las pruebas SQL automatizadas usan exclusivamente el motor independiente 3320; no ejecutar migrate:fresh, seeds ni tests sobre 3318.

La preparacion conserva respaldo previo, auditoria Cloud y de metodos, configuracion anterior privada y conteos financieros. No se generaron pedidos, ventas ni pagos de preparacion en Louis. Los pedidos que registres manualmente al probar si permanecen como operaciones de desarrollo.

Correccion de compatibilidad LAN: UUID v4 con fuente criptografica getRandomValues cuando randomUUID no existe en HTTP privado. Sin Math.random ni cambios de seguridad del navegador. El enlace antiguo /capture/device redirige a /captura-vinculada. Referencia: [Web Cryptography Level 2](https://www.w3.org/TR/webcrypto-2/).

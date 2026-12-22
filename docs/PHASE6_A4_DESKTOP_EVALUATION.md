22dic2026: propuesta working10 autorizada y ejecutada; promocion independiente3323 verificada, Nexora operativo y cierre6-A4. [Resultado vigente](MAIN11_PROMOTION_20261222.md). No6-B1. El contenido inferior conserva la historia anterior.

18dic2026: propietario aprueba Electron preferente. Recuperacion aislada verificada; promocion operativa pendiente, sin cierre estable ni6-B1. [Informe de infraestructura](INFRASTRUCTURE_RECOVERY_20261218.md).

# 6-A4 - evaluacion Electron / Tauri

18 diciembre 2026 - 0.44.0-alpha.1 - **evaluacion experimental; cierre estable bloqueado por infraestructura**. Base estable anterior: 0.43.0 / aab773e. No se inicia 6-B1.

## Alcance y resultado

Ambos prototipos ejecutan la misma compilacion de los componentes React reales de Nexora, con azul oficial #1769CB, y el mismo kernel Laravel. No se reconstruyeron pedidos, pagos ni cocina. Servidores exclusivos: HTTP5204 y Laravel8024; SQLite nueva `.runtime/a4/data.sqlite`, datos claramente ficticios. No conectan con Louis Pizza ni MariaDB. Se reutiliza la autenticacion normal, CSRF y servicios financieros existentes.

Resultado de lectura final: integridad SQLite OK, cero infracciones FK, 40 productos, 12 mesas, 4 pedidos, 2 ventas y 2 pagos. Ambos clientes completaron cocina, teclado virtual, pedido de recogida, cobro y recibo de 36.000 COP por venta. El script combinado inicial de Electron fallo despues de esos pasos por una asercion CSP incorrecta; no se declara aprobado ese script completo. Seguridad se comprobo posteriormente con un script servido real y pruebas separadas, sin repetir los pagos.

## Entorno reproducible y dependencias

Windows11 Pro build26200, un monitor logico1536x864/escala125%; Node24.10.0/npm11.6.1. Electron45.8.1; TauriCLI/crate2.13.1, runtime-wry2.14.0/Wry0.58.2; WebView2 instalado159.0.4402.55. Rust1.100.1, MSVC existente14.52.37025 y SDK privado10.0.26100.9457. NSIS3.13. React/Vite actuales del repositorio; Vite8.3.8. Cargo.lock, package-lock y toolchain-lock fijan versiones y procedencia.

Herramientas descargadas de npm oficial, static.rust-lang.org, NuGet oficial y releases oficiales Tauri/NSIS. Rust contrastado SHA256, SDK con SHA512 del catalogo, NSIS con SHA1 oficial y SHA256 registrado; Electron usa checksums oficiales del instalador local. Rutas, fuentes y hashes: [toolchain-lock](https://github.com/DeinerPjroo/NEXORA-POS/blob/wip/desktop-a4-evaluation-0440/experiments/desktop-a4/toolchain-lock.json). No se ejecuto rustup ni se instalaron herramientas, servicios, PATH, certificados o firewall globales. MSVC y WebView2 ya existian. Dependencias, perfiles, caches, salidas y logs permanecen en `.runtime/a4`.

Espacio disponible inicial9,69GiB; final3,63GiB. No se elimino ningun respaldo, esquema, instancia ni artefacto fallido. Falta margen para nuevas compilaciones grandes: comprobar espacio antes de continuar. El laboratorio no es un instalador autonomo para clientes y contiene rutas locales especificas.

## Mediciones reales

Tres ejecuciones secuenciales por distribucion portable final, con perfiles y caches conservados. Medianas; depuracion instrumental habilitada solo durante medicion. No son pruebas de arranque frio tras reinicio del sistema. Memoria incluye arbol de procesos cliente, excluye Laravel/servidor; RSS puede contar paginas compartidas varias veces.

| Medida                                  |         Electron |           Tauri |
| --------------------------------------- | ---------------: | --------------: |
| Documento listo                         |            791ms |           993ms |
| Terminal con datos lista                |         12.980ms |        15.402ms |
| Modal de impresoras                     |          1.434ms |         1.441ms |
| RSS en reposo                           |        433,55MiB |       489,46MiB |
| Memoria privada comprometida            |        289,63MiB |       401,79MiB |
| CPU de reposo, equivalente de un nucleo |            3,28% |           8,56% |
| Procesos                                |                4 |               7 |
| Directorio distribuible                 | 377.004.641bytes | 10.359.920bytes |
| Instalador EXE experimental             | 158.675.953bytes |  3.044.085bytes |

La disponibilidad de la terminal incluye multiples solicitudes al servidor PHP de desarrollo; no representa unicamente tiempo del motor grafico. Tauri depende de WebView2 preinstalado, cuyo tamano no esta incluido. Evidencia numerica: [results.json](../experiments/desktop-a4/results.json).

Interaccion durante aproximadamente122s: Electron58 cambios de categoria, CPU21,09% de un nucleo y RSS+11,08MiB; Tauri57 cambios, CPU18,59% y RSS-80,82MiB. No demuestra estabilidad de una jornada ni ausencia de fugas. No se afirma superioridad universal de rendimiento.

## Seguridad, integracion y experiencia

Electron: sandbox/contextIsolation activos, nodeIntegration desactivado, puente limitado a info/impresoras con validacion de ventana/frame/origen. Tauri: sin plugins, comandos nativos ni capacidades concedidas. Ambos: origen fijo, navegacion externa y ventanas emergentes denegadas; Node/process no accesibles desde la pagina; CSP por cabecera bloquea codigo evaluado desde script web real. No se evalua CSP mediante la consola privilegiada de Playwright.

Se verificaron cookies HttpOnly, solicitud cross-site sin CSRF rechazada419, trafico legitimo admitido hasta validador422, archivo privado no expuesto, impresion con origen ajeno403 y recuperacion HTTP tras desconexion simulada. WebSocket echo local respondio dos veces tras reconectar: **no prueba Reverb, Sync ni transporte de operaciones**. No se implemento cola financiera offline ni reenvio de escrituras.

Ambos usan diseno responsive sin desborde horizontal en1024x600,1366x768 y1920x1080 mediante viewport emulado. No hubo pantalla tactil fisica, varios monitores fisicos, Windows10 ni otra GPU. Fullscreen HTML funciono en Tauri y en la ultima ejecucion empaquetada Electron; inicialmente Electron oculto no lo activo. Kiosk nativo Electron se activo/restauro unicamente desde el controlador de prueba: salida administrativa segura del producto aun no implementada.

MFA del nucleo se conserva, pero no se configuro ni ejecuto un desafio MFA en el fixture. HTTPS/WSS, certificados LAN confiables, descubrimiento LAN, almacen de claves, actualizaciones firmadas y recuperacion tras fallo de energia quedan sin validar. No se desactivaron protecciones para simular esas capacidades.

## Impresion y distribucion

Se enumeraron2 impresoras de Windows sin enviar trabajos. Generados4 PDF del recibo React real a58/80mm nominales: ancho PDF58,25/80,095mm por redondeo del motor. Textos acentuados/logotipo se conservan en las vistas nativas capturadas; no se afirma fidelidad termica fisica. Electron usa printToPDF; Tauri usa CDP instrumental, **no un adaptador Rust de impresion distribuible**.

Simulacion ESC/POS cerrada: recibo/comanda/cajon, formatos58/80, imagen raster y secuencia QR, UUID/replay exacto, conflicto rechazado, sin comandos arbitrarios. Tres pruebas Node aprobadas. `file_generated` significa archivo generado: no ACK del spooler ni impresion fisica. Codificacion WPC1252 aproximada y QR no escaneados fisicamente; USB/Ethernet/WiFi, corte y cajon requieren pruebas por modelo. Preferencia local de impresora preparada; persistencia entre sesiones no validada especificamente.

Ambos EXE NSIS fueron compilados, **no firmados, instalados ni desinstalados**. Hashes/tamanos en results.json. Instalacion por usuario y desinstalador con lista explicita de archivos propios; SQLite/perfiles fuera del paquete. Conservacion de datos en desinstalacion revisada estaticamente, no probada instalando. MSI no generado. Primeros empaquetados agotaron timeout; parciales conservados, compilacion final verificada con salida0. Helper amplio el limite a600s; no se recompilo solo por ese ajuste.

Electron incorpora Chromium y simplifica impresion nativa y mantenimiento JavaScript; aumenta tamano y exige actualizar su runtime regularmente. Tauri reduce mucho la distribucion y limita capacidades, pero requiere Rust y gestionar compatibilidad WebView2. Ninguno tiene updater comercial ni firma configurados. Licencias del framework: Electron MIT, Tauri MIT/Apache2; revisar avisos de terceros y terminos SDK/distribucion. Certificado y servicio de firma requieren cotizacion; no se inventan costos. Windows10 general termino soporte14oct2025: ediciones/ESU requieren politica expresa; no se certifica compatibilidad desde este equipo.

## Matriz y recomendacion provisional

Puntuacion1..5, juicio tecnico acotado a este laboratorio; no certificacion. Mismos pesos para ambos.

| Criterio                         | Peso | Electron | Tauri |
| -------------------------------- | ---: | -------: | ----: |
| Seguridad                        |  20% |        4 |     4 |
| Impresion                        |  20% |        4 |     3 |
| Compatibilidad con nucleo actual |  15% |        5 |     5 |
| Estabilidad demostrada           |  15% |        3 |     3 |
| Rendimiento observado            |  10% |        4 |   3,5 |
| Instalacion y actualizacion      |  10% |        3 |   3,5 |
| Mantenimiento del equipo actual  |  10% |        4 |   3,5 |
| Total ponderado                  | 100% |     3,90 |  3,65 |

**Propuesta: Electron para evaluar6-B1**, por integracion JavaScript, API de impresion nativa y resultados locales; Tauri sigue siendo alternativa viable y mucho mas pequena. Ambos compilaron: no se penaliza Tauri por ausencia inicial de herramientas. Estabilidad recibe3 en ambos por prueba corta; impresion Tauri3 porque PDF depende del instrumento CDP; actualizacion de ambos pendiente. Aprobacion del propietario aun necesaria.

Modalidades futuras A/B/C deben mantener el cliente fino y una unica autoridad de escritura del nucleo, sin conexion SQL desde renderer. Este experimento no selecciona licencia offline/perpetua, Sync ni motor de servidor definitivo.

## Bloqueo real de infraestructura

Al retomar el18dic,3318 no escuchaba. Un unico arranque normal con script protegido produjo APPCRASH de mysqld10.4.32 PID7636, excepcion0x80000003/offset0x643842, despues de recuperacion redo y antes de ready-for-connections. No se atribuye causa ni se afirma perdida/integridad actual de datos.3321 rechazo arranque por proceso ambiguo; no se eludio la guarda.3322 seguia activo. HTTP5174/8001 `/up`200 no acredita conexion con3318.

No hubo pruebas SQL, migraciones ni reparaciones sobre3318/3321/3320/3322 enA4, ni modificacion de XAMPP3308/3306, Louis Pizza, respaldos o datadirs. El intento normal3318 puede escribir sus propios logs de recuperacion; no se afirma identidad byte a byte posterior. Se conservaron logs y todos los originales. No reinicios repetidos, force_recovery, skip-grants, cambios de motor ni borrados. **La disponibilidad principal requerida no se ha verificado;6-A4 no se declara entrega estable.**

## Reproduccion y siguiente paso

Fuentes: `experiments/desktop-a4`. Con las herramientas privadas y frontend/node_modules existentes: `node experiments/desktop-a4/prepare.mjs`; compilar snapshot con Vite usando `.runtime/a4/vite.config.mjs` y loader nativo; iniciar `node experiments/desktop-a4/backend.mjs` y `node experiments/desktop-a4/server.mjs` en terminales independientes; abrir `node experiments/desktop-a4/run.mjs electron` o `tauri`. Backend solo migra SQLite nueva y conserva la creada. La contrasena ficticia aleatoria permanece en archivo privado, no en este informe. `build-tauri.ps1` usa MSVC existente y SDK/Rust privados; no instalar globalmente para reproducir. No ejecutar nuevamente generadores operativos sobre el fixture para comparar lecturas.

Antes6-B1: recuperacion segura de3318 en alcance separado, disponibilidad/integridad comprobadas, y aprobacion expresa de tecnologia. Propuesta concreta6-B1: envoltorio cliente fino Electron con origen permitido/configuracion validada, perfiles privados, bloqueo y salida administrativa, acceso al nucleo existente y contrato de impresion separado; sin Sync/offline ni cambios de motor. Definir firma/updates y probar hardware despues, no anunciarlo implementado.

## Capturas y referencias primarias

[Electron - terminal real ficticia](screenshots/phase6-a4/electron-terminal.png) - [Tauri - misma terminal](screenshots/phase6-a4/tauri-terminal.png).

[Seguridad Electron](https://www.electronjs.org/docs/latest/tutorial/security), [impresion Electron](https://www.electronjs.org/docs/latest/api/web-contents), [actualizacion Electron](https://www.electronjs.org/docs/latest/tutorial/updates), [capacidades Tauri](https://v2.tauri.app/security/capabilities/), [prerrequisitos](https://v2.tauri.app/start/prerequisites/), [instalador Windows](https://v2.tauri.app/distribute/windows-installer/), [updater Tauri](https://v2.tauri.app/plugin/updater/), [SDK oficial](https://www.nuget.org/packages/Microsoft.Windows.SDK.CPP/), [soporte Windows](https://learn.microsoft.com/windows/release-health/release-information). Capacidades documentadas pendientes se distinguen de las ejecutadas arriba.

Verificaciones finales: sintaxis Node de todos los scripts, sintaxis PHP seed/verificacion, AST PowerShell, JSON y formato Prettier aprobados; tres pruebas dirigidas de impresion aprobadas. No suites generales ni nuevas pruebas MariaDB.

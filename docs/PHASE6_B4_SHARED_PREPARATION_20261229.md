# 6-B4: orquestador compartido, simulacion aprobada y parada real EPERM

29/12/2026. Base `4568524`, rama `wip/offline-license-b4-0481`, autorizacion `fa3ebd0b`. **0.48.0-alpha.5 y 6-B4 abierto.** No se ejecuto el recorrido integral10 ni se consumio su marcador. No se repitio la preparacion.

## Cambios y simulacion

`runPreparationFlow` es el unico orquestador utilizado por la preparacion real y la simulacion. Comparte orden, decisiones, validadores Local/Cloud, exigencia de128 checkpoints distintos por fixture, validacion del paquete/identidad/APP_KEY, TLS, Firefox, presupuesto y cierre. Las operaciones externas se proporcionan mediante adaptadores. El fixture Cloud tiene contrato propio y nunca se admite como instalacion Local. No se modificaron migraciones de negocio, finanzas ni guardas del instalador.

**26 escenarios simulados aprobados**: recorrido completo Local/Cloud/propietario/entrada/paquete/TLS/Firefox/recursos/presupuesto/sello; repositorio ausente, migracion duplicada, leaseCloud incorrecto/revocado, nombreSQL incorrecto, presupuesto insuficiente, interfaz ausente, APP_KEY/TLS invalidos, fallos externos, STOP y errores secundarios de revocacion/cierre. Se uso el generador PHP real y los validadores existentes; las operaciones SQL, paquete y red fueron adaptadores controlados. La simulacion no creo esquemas/cuentas/paquetes/HTTPS ni un sello real: `ready=false`, `execution_kind=simulation`; el runner real exige `execution_kind=real` y256checkpoints. El marcador integral permanecio ausente.

Evidencia `.runtime/b4-flow-simulation-8bef2792-fddf-4815-b1fc-63dca9bb65a0/result.json`. Tres controles nuevos de contexto Node/PHP/cierre sinSQL aprobados en `.runtime/b4-attempt10-5fe2ab4e-3f3c-4ec9-b550-b662496f8ebc/result.json`. Cuatro fuentes reutilizables comprobadas contra el sello anterior: generador/proveedor, repositorio, contrato e instalador. Las evidencias48+4,256DDL, monitor y reproduccionesCloud anteriores se conservan; no se reejecutaron suites generales ni loginCloud.

**Limite de la simulacion:** valida el recorrido y los contratos, pero no demostro el comportamiento concurrente de la E/S nativa del monitor con lectores PHP. No convierte las operaciones externas simuladas en resultados reales. Esa cobertura faltante importa para el bloqueo descrito abajo.

## Unica preparacion real y error primario

Contexto **`bc813aae-4a15-48da-86d4-aa27abbd7106`**, cerrado; directorio `.runtime/b4-attempt10-bc813aae-4a15-48da-86d4-aa27abbd7106`. Puntero `attempt10-preparation-fa3e-consumed.json` retenido, sin reabrir contextos anteriores. Preflight autentico MariaDB11.4.14/3322/recovery0 y puertos libres. Prevision197.857.280bytes<209.715.200, paquete estimado82.513.920bytes/10.128archivos; no se copio durante la estimacion.

- Local **`nexora_test_671fc4bc88346345`**:125migraciones/140,642s; **128checkpoints** (1repositorio+125migraciones+2proveedor), DML y contratoLocal aprobados antes de iniciarCloud. Manifiesto finalready/cuenta revocada. Cero pedidos/ventas/pagos/caja/usuarios o sesionesCloud.
- Cloud **`nexora_test_613e576e017eee88`**: solo slot y manifiesto de intencion; **el esquema no existe**, no hubo migraciones ni cuenta creada. El manifiesto siguemigrating/cuenta revocada; no se convierte retroactivamente enready.
- SELECT final SOLO3322 confirma **cero filas de ambas cuentas previstas en mysql.global_priv**, esquemaLocal presente yCloud ausente. ContadorB4: **26esquemas retenidos** (25anteriores+1nuevo), mas metadatosCloud; no27.

**Error primario conservado:** `EPERM`, claseError, registrado por el coordinador a **2026-12-30T04:37:41.615Z /29dic23:37:41 Colombia**, sin unidadDDL activa. `ddl/first-failure.json` y `storage-failure.json` preceden a la cancelacion PHP. Ultima medicion aprobada04:37:40.972Z:free41.354.956.800,owned25.522.176,adicional46.493.696, muy inferior200MiB. No se demostro un limite excedido.

**Error secundario:** PHP `Attempt10 stopped` al registrar el manifiestoCloud, antes deCREATE DATABASE/CREATE USER; el proceso devuelve fallo y el wrapper informa `Preparation step failed: prepare-cloud`. Ese texto NO es la causa primaria ni un fallo de loginCloud.

La evidencia original no registra syscall, archivo, destino ni stack deEPERM: **operacion exacta y causa raiz pendientes**. Una carrera de reemplazo/lectura o un bloqueo externo son hipotesis, no conclusiones. No se atribuye a Windows, PHP, antivirus o rename sin prueba. No se amplio una tolerancia, ignoro archivo ni reintento una operacion para obtener aprobacion.

Tras detenerse se mejoro SOLO observabilidad/propagacion: fases del coordinador, syscall, rol/hash de rutas y frames sanitizados; el error primario del supervisor tiene prioridad sobre la cancelacion del hijo. **Cuatro controles con error inyectado** aprobados en `.runtime/b4-io-diagnostics-ce6902bd-7382-422f-be2e-8c22365dbb36/result.json`; **no reproducen ni resuelven elEPERM real**. Los originales no fueron sobrescritos. La simulacion anterior no se repitio ni su sello se reescribio despues de instrumentar.

429mediciones completas/1.372muestrasfisicas (853con reservaDDL). Paquete/CA/Firefox/propietario y serviciosCloud/Local no se iniciaron. Todos los criterios HTTPS/MFA/paneles/licencias/finanzas/recibos/reinicio siguen sin ejecutarse en esta preparacion. Los procesos propios terminaron; se conserva3322 compartido. No se intervinieron3323/Louis/XAMPP/3318/respaldos/reloj/firewall/Windows.

## Presupuesto y continuidad

Piso conservador **2.123.702.272bytes**, sin reiniciar historial ni descontar reservas. `final-budget-fa3e.json` incluye tambien el manifiestoCloud no registrado: propiedad redondeada25.583.616,auxiliares/fuentes118.784,reserva20.971.520,high-water46.518.272; adicional final **46.673.920 (44,51MiB)**. Acumulado **2.170.376.192**, remanente **513.978.368 (490,17MiB)** bajo2.684.354.560. Publicacion cubierta por la reserva existente; ninguna limpieza. Los tamaños son redondeados a4KiB; espacio libre de statfs real.

Libre al cierre **41.351.335.936bytes /38,51GiB**; minimo del monitor41.354.936.320, ambos sobre8GiB. B2usuario conservado/excluido delcommit, SHA256 `9bbb679adf77a25711aac9e2b9bc913697a6939c46cf4914d075aab6217f7e86`.

Siguiente paso propuesto: diagnostico dirigido **sinSQL** de las mismas operaciones de E/S del monitor con procesos lectores PHP y captura de operacion/rutas, antes de autorizar otra preparacion. No ejecutar automaticamente otro contexto SQL ni intento integral. No alpha.6, cierreB4, 6-B5, sincronizacion, autoridad financiera productiva ni mergeconmain.

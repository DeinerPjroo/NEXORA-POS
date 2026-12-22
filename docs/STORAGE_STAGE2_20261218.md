22dic2026: propuesta working10 autorizada y ejecutada; promocion independiente3323 verificada, Nexora operativo y cierre6-A4. [Resultado vigente](MAIN11_PROMOTION_20261222.md). No6-B1. El contenido inferior conserva la historia anterior.

# Segunda depuracion y recuperacion operativa - 18 diciembre2026

0.44.0-alpha.4, rama WIP. Autorizacion6d1039e4 desde819d1bd. Se reutilizo la auditoria; no se repitieron suites generales ni se crearon instancias permanentes. La promocion11.4 esta autorizada CONDICIONALMENTE a espacio>=8GiB y verificaciones satisfactorias; no requiere otra aprobacion de promocion si se cumplen. Las retiradas de directorios completos siguen necesitando propuesta especifica.

## Resultado ejecutado

| Medida                                     |                          Resultado |
| ------------------------------------------ | ---------------------------------: |
| Espacio libre inicial observado            |                           6.602GiB |
| SQL derivado duplicado retirado            |                           0,407GiB |
| Cache WebKit local regenerable retirado    |                           0,175GiB |
| Suma de deltas de limpieza medidos         |                           0.583GiB |
| Espacio libre final observado              |                           7.170GiB |
| Historicos SQL adicionales eliminados      |                                  0 |
| Pruebas nuevas de retencion                |                  1caso/5aserciones |
| Esquema de esa prueba                      | Creado y eliminado automaticamente |
| Carpetas del catalogo anterior conservadas |                                699 |
| Instancias completas eliminadas            |                                  0 |

El libre global puede variar por actividad del sistema y manifiestos; no se atribuye toda variacion a esta limpieza. El esquema efimero nuevo no formaba parte de las699carpetas historicas y no deja una instancia permanente. Las rutas completas, hashes y recibos permanecen privados en.runtime/cleanup2-20261218.

### Duplicado naranja permitido

Un derived.sql generado para restauracion experimental6-A2 coincide SHA256 con otro archivo independiente, de inode distinto. Ambos archivos estaban sin cambios respecto a la auditoria y cuentan con registros anteriores de restauracion correcta del mismo hash,150conteos originales/11hashes de negocio/cero huerfanos. Se retiro un archivo, conservando la otra copia, el SQL original y todos los logs/resultados de ambos intentos. No es un archivo interno del datadirSQL ni el respaldo recuperado mas reciente; no pertenece a la investigacionAPPCRASH activa.

Se comprobaron hash, acceso exclusivo, ubicacion fuera de data y ausencia de procesos que lo referencien antes de eliminar. No se considero que nombres iguales bastaran para identificar duplicados.

### WebKit local

El cache privado del proyecto tenia un unico propietario registrado: el playwright-core de frontend, con revisionWebKit2388 coincidente con la dependencia instalada. No habia procesos usandolo; no contiene perfiles operativos. Los resultados de pruebas y fuentes permanecen. Se regenera con el CLI instalado y PLAYWRIGHT_BROWSERS_PATH privado, sin instalar dependencias globales. No se descargo nada durante esta limpieza.

Cache npm global, navegadores globales, perfiles con preferencias y archivos de respaldo sin origen resuelto se conservaron: no se demostro que eliminar todos cumpliera los criterios de exclusividad/ausencia de datos unicos. Los archivos oficialesSDK/Rust restantes se mantienen como insumos para no obligar a descargarlos repetidamente despues de haber retirado sus extracciones.

## Retencion comprobada con el flujo real

Se ejecuto solo FoundationTest::test_company_can_only_update_whitelisted_preferences en el3322 existente. Resultado1/5; sin ventas ni pagos. Su manifiesto registra exit0, lease cerrado, cuenta revocada, huella de estructura/datos y deleted_at. El runner elimino por SQL el esquema aleatorio al finalizar; la comprobacion de limpieza no se simulo. Se conservaron resultados/manifiesto/recibo. Esto verifica el hook3322 que antes estaba pendiente de ensayo; no se afirma ensayo equivalente nuevo de3321 apagada.

Antes y despues:152tablas/646943filas de la restauracion protegida coinciden por hash y36tablas de identidad permanecen iguales.412archivos originales y SHA del SQL recuperado/ZIP intactos. No se modifico la conexion operativa, XAMPP, permisos comerciales, comprobantes ni datos deLouis. No se crearon ventas para demostrar funcionamiento.

## Instancias y copias: necesidad actual, mayor a menor

Las cifras de historicos reutilizan el inventario anterior, sin nueva auditoria extensa. Inventario individual completo de esta revision: instance-proposals.private.csv, con ruta exacta, tamano, finalidad, dependencias, unicidad, evidencia, regeneracion, respaldo y consecuencias.

| Familia/directorio relativo                         |   GiB | Decision actual                                                                                   |
| --------------------------------------------------- | ----: | ------------------------------------------------------------------------------------------------- |
| recovery3319                                        | 2,954 | Varias imagenes antiguas; no todas son duplicados exactos. Requiere propuesta/archivado           |
| sql-test3320-recovery-20261216-9f3fb7b0             | 2,149 | Copia reparada no equivalente al original; conservar evidencia de reparacion/privilegios          |
| sql-test3320                                        | 2,143 | Fuente original del incidente y esquemas aun no todos reproducibles; no iniciar solo para limpiar |
| recovery3318-20261218/working10                     | 0,886 | Copia recuperada sana y apagada; propuesta minima especifica de retirada, no autorizada aun       |
| sql-test3321-official-20261216                      | 0,642 | Perfil normal de pruebas con dependencias de codigo; no sustituir sin migracion dirigida          |
| diagnose3318-20261213-172333                        | 0,327 | Estado diagnostico anterior, unicidad aun no descartada                                           |
| sql-test3320-diagnostic-20261216                    | 0,210 | Diagnostico offline; no arrancar solo para eliminar                                               |
| sql-test3320-isolated-20261216                      | 0,210 | Sustituto experimental que fallo; retener evidencia antes de proponer retirada                    |
| verify3319-20261213-232047-4f4c38                   | 0,189 | Intento de recuperacion anterior; no es principalactual                                           |
| sql-test3321-official-20261216-before-console-check | 0,120 | Estado de startup anterior; revisar al cerrar investigacion                                       |

No necesitamos todos como servicios permanentes. Conservar temporalmente una fuente forense no implica mantenerla en ejecucion ni generar otra instancia por incremento. Las copias no necesarias pueden archivarse/retirarse tras una decision especifica y preservar estados realmente unicos, no por su edad.

### Comparacion dirigida de recuperaciones antiguas

work-data de recovery3319 y su clean-data independiente tienen15332archivos cada uno:15327coincidenSHA256. Difieren5archivos: Aria log/control, buffer pool, redo eibdata1. No se borraron ni mezclaron esos archivos. Aunque los archivos por tabla coincidan, el estado compartido no permite declarar las imagenes completas equivalentes ni certificar toda su recuperabilidadSQL. Deben conservarse como imagenes coherentes hasta una retirada/archivado autorizado.

El3320 original y la copia reparada presentan2rutas solo en original y16solo en copia; la evidencia anterior documenta perdida de una fila declarada de privilegios al reparar la copia. No se promociona ni trata como sustituto completo. No se repitio la reparacion ni se arranco el original.

## Propuesta minima concreta y bloqueo de promocion

[Propuesta especifica](STORAGE_STAGE2_PROPOSAL_20261218.md): retirar exclusivamente la copia apagada working10 de0,886GiB, despues de guardar sus pequenos logs/configuracion fuera del directorio. No retirar el directorio padre recovery3318 ni su SQL/ZIP ni el original3318 ni la restauracion11.4. La copia mantiene metadatos de la auditoria y sus datos operativos ya coinciden con las copias recuperadas verificadas.

Esto llevaria el libre aproximadamente a8,05-8,07GiB, sujeto a nueva medicion. Se solicito autorizacion especifica de esa retirada, porque el adjunto reserva los directorios de datos completos para una propuesta previa. No se interpreta el permiso para duplicados no internos como permiso para borrar datadirs. Si no se autoriza, conservar y asignar otro volumen para archivado de historicos.

La meta15-20GiB no se alcanza con los archivos eliminables ya demostrados. La lista reducida privada permite decidir sobre imagenes completas; no se propone borrar respaldos unicos ni fuentes forenses sin conservar sus evidencias. No se generaron nuevas copias pesadas enC para justificar eliminaciones.

Al cerrar esta revision el espacio sigue por debajo8GiB: **no se preparo una nueva instancia operativa, no se cambio backend.env y no se convirtio3322 en principal**. La autorizacion de promocion permanece valida cuando se cumpla el presupuesto real, incluyendo temporales/respaldos/logs/crecimiento/reserva. No afirmar que Nexora operativo se ha recuperado:3318 sigue apagada y el servicio de datos principal no ha sido sustituido. Las comprobacionesUI de Cloud/Admin/Terminal se realizaran despues de promover; no se marcan aprobadas ahora.

## Infraestructura objetivo

1. Principal11.4LTS en instancia independiente nueva, preferentemente3323 si sigue libre, con restauracion logica de152tablas y sin migracion6-A3.
2. Una sola instancia de pruebas compatible: reutilizar3322 mediante sus perfiles opt-in y esquemas temporales controlados. La prueba actual demuestra su limpieza. No cambiar ni retirar3321 hoy:15referencias de dependencia de perfil normal y11de perfil3322 fueron identificadas sin reauditar funciones.
3. Recuperacion solo durante incidentes, offline el resto; conservar respaldos verificados y una imagen de origen mientras dure el caso. No multiplicar permanentemente servidores por incremento.
4. XAMPP3308/3306 independiente, sin cambios de binarios/configuracion/servicios.

Una transicion formal del perfil normal de pruebas debe reutilizar los guards existentes, mantener denegaciones de operativas y ejecutar solo validaciones dirigidas afectadas. No se implemento esa transicion ni el servidor6-B1. No se modificaron las protecciones generales deAGENTS; solo se actualiza el estado real y la autorizacion condicional.

## Evidencia y pendientes

Plan/recibos de archivos, comparacion de5diferencias, prueba1/5 y manifestos de integridad se conservaron privadamente. No se publican credenciales, inventarios completos, SQL ni respaldos. La rama sigueWIP; no merge ni forcepush.6-A4 mantiene la evaluacion y Electron preferente aprobados, pero no se cierra como entrega operativa mientras no se restablezca el principal.6-B1 no iniciado.

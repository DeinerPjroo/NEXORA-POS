# Propuesta espec?fica de archivos ? preparaci?n de cierre6-B4

26dic2026. Base0.48.0-alpha.5/7a9a7c1. Auditor?a de solo lectura sobre archivos auditados; solo se escriben estos informes. **Nada eliminado, comprimido, trasladado o ejecutado. No permiso de limpieza.**

13 archivos examinados; **9 candidatos expresos y4 excluidos**; estimaci?n asignada total307.602MiB (0.3004GiB). Duplicados con fuente local conservada:5.062MiB; cach?s de descarga condicionadas:302.539MiB. No sumar el tama?o de las fuentes conservadas. Los9 candidatos tienen una sola referencia y no atraviesan rutas reparse. Los4 excluidos C01?C04 resuelven al mismo archivo f?sico del frontend mediante una junction; su ahorro es0 y no deben eliminarse.

Manifiesto completo con bytes exactos, asignaci?n NTFS, SHA256 ?ntegro, fuente, dependencias, metadatos y riesgo: [STORAGE_EXACT_CANDIDATES_20261226.json](STORAGE_EXACT_CANDIDATES_20261226.json). La asignaci?n se consult? con FILE_STANDARD_INFO/AllocationSize; no garantiza liberaci?n final por efectos de snapshots/actividad ajena.

## Identificaci?n de los9 candidatos

| ID | Ruta absoluta | L?gico MiB | Asignado MiB | SHA256 |
| --- | --- | ---: | ---: | --- |
| C05 | `C:\xampp\htdocs\NEXORA POS\.runtime\local-server\4d14e4f1-2441-41ed-8e54-4213c4e60c4e\backend\vendor\laravel\pint\builds\pint` | 3.636 | 3.637 | `0468895b063816b7f8bcc2f6a7fa3e992a225c8e94dfe69c23615083567fd046` |
| C06 | `C:\xampp\htdocs\NEXORA POS\.runtime\local-server\4d14e4f1-2441-41ed-8e54-4213c4e60c4e\backend\vendor\fakerphp\faker\src\Faker\Provider\nl_BE\Text.php` | 0.963 | 0.965 | `5b3700cb568273ee253a1ab83044a6d32013700f782e8a7fa6a3f36a000b3e9c` |
| A01 | `C:\xampp\htdocs\NEXORA POS\.runtime\a4\microsoft.windows.sdk.cpp.nupkg` | 153.194 | 153.195 | `1c8b332abba402808880ddba4d70e663f834ded44cf4771a2c191e9485e7cdcd` |
| A02 | `C:\xampp\htdocs\NEXORA POS\.runtime\a4\microsoft.windows.sdk.cpp.x64.nupkg` | 50.541 | 50.543 | `52bd17c63d3b6d268f385c358f34d0eb595b9c1deb3273855abd2ec5c095d132` |
| A03 | `C:\xampp\htdocs\NEXORA POS\.runtime\a4\rustc.tar.xz` | 74.218 | 74.219 | `89d7f3846c892f5c025dfbb8b9a0291895cf51c80441b9e9e4a1139b7218ea6c` |
| A04 | `C:\xampp\htdocs\NEXORA POS\.runtime\a4\rust-std.tar.xz` | 22.324 | 22.324 | `d0c5ef973943cc926f5d57716ffbaec82f94f30557da4607a668ba9b09b922a6` |
| A05 | `C:\xampp\htdocs\NEXORA POS\.runtime\a4\nsis.zip` | 2.254 | 2.258 | `ba63dffc4410ee89193e1cb5a41989991bd77c61068da17e3156d136b7b0b3d8` |
| E01 | `C:\xampp\htdocs\NEXORA POS\.runtime\a4\tauri-pos-1.png` | 0.230 | 0.230 | `57d2f6dfa883a066c826db9caa42c0b5fea59c5c5a1816d5d38657ea065e2fd6` |
| E02 | `C:\xampp\htdocs\NEXORA POS\.runtime\a4\tauri-pos-2.png` | 0.230 | 0.230 | `57d2f6dfa883a066c826db9caa42c0b5fea59c5c5a1816d5d38657ea065e2fd6` |

## Dependencias, uso, regeneraci?n y conservaci?n

**C01?C04 excluidos, no autorizables como limpieza de copias.** La ruta `C:\xampp\htdocs\NEXORA POS\.runtime\a4\client\node_modules` es una junction. Los cuatro archivos auditados de Rolldown, LightningCSS y TypeScript son el mismo archivo f?sico que el hom?logo de `frontend/node_modules`, no duplicados independientes. Se conservan rutas/hashes completos en `excluded_files` del JSON. **No eliminar archivos a trav?s de esa junction ni tocarla.** La estimaci?n inicial provisional353MiB se corrige a307.602MiB tras comprobar identidad f?sica; los tama?os l?gicos de recorridos anteriores pueden contar destinos enlazados m?s de una vez.

**C05?C06: c?digo de un runtime cerrado.** Copia alpha.3 `4d14e4f1-2441-41ed-8e54-4213c4e60c4e`, fixture `nexora_test_4ed72a5567fdd817`: salida0 y cuenta revocada seg?n manifiesto persistido, sin supervisor.lock. Los hashes coinciden con el paquete original y con las fuentes independientes en `backend/vendor/`. Conservar todo el resto del runtime, paquete/manifiesto/Composer lock, DPAPI, CA, diarios, checkpoints, ambiente y recibos. Retirar cualquiera invalidar?a la verificaci?n ?ntegra del paquete hasta restaurarlo exactamente; no editar el manifiesto para ocultar ausencias. Riesgo medio condicionado.

**A01?A05: paquetes descargados de herramientas, no respaldos SQL.** Fuentes oficiales/versiones/hashes anotadas en JSON. NuGet conserva y coincide con SHA512 registrado; Rust/NSIS coinciden con SHA256 registrado. Se preservan herramientas extra?das y todos los manifiestos/proveniencias; no se han descargado otra vez ni se garantiza disponibilidad futura. Solo considerar si se acepta esa dependencia externa. Riesgo medio.

**E01?E02: duplicados de contenido de capturas hist?ricas.** Ambos son id?nticos por SHA256 a `C:\xampp\htdocs\NEXORA POS\.runtime\a4\tauri-pos-0.png`, que se conserva. Antes de una retirada se deben conservar las asociaciones nombre/mtime/hash y los informes de mediciones; una nueva ejecuci?n no reproduce el hecho hist?rico. Riesgo bajo?medio condicionado.

## Comprobaciones y exclusiones

Los9 candidatos permitieron apertura de lectura exclusiva al observarlos; no hubo listeners en5218/8038/5297/5468 ni5204/8024. Esto y los locks/lease no sustituyen identificar todos los procesos: cinco procesos node/php no expusieron su ruta/argumentos mediante CIM. **No se certifica ausencia absoluta de uso.** Antes de borrar habr?a que revalidar identidad, hashes, enlaces, fuente conservada y cierre con una sesi?n que pueda identificar procesos. No se cerr? ning?n proceso.

Se inspeccionaron cuatro carpetas expl?citas de artefactos PAY16:22 PNG,6ZIP,6MD y4JSON; no se encontraron PNG duplicados entre ellas. Se conservan todas las trazas, informes y capturas ?nicas. Los directorios A4 cache/tmp no aportaron archivos grandes acreditados como seguros; no se propone borrarlos ni retirar directorios completos. No se ha acreditado ning?n temporal propio adicional libre de dependencias.

Excluidos: todas las bases/fixtures, `.runtime/backups`, original3318, principal3323, Louis Pizza, XAMPP, identidades, certificados, diarios, checkpoints, EXE/PDF ?nicos de evaluaci?n y temporales ajenos. No se accedi? a pagefile/hiberfil ni se cambiaron servicios/configuraci?n de Windows.

La lista es una propuesta revisable, no un script ni selecci?n por prefijo. Ninguna eliminaci?n queda autorizada por aprobar otro incremento. Ejecutar solamente una eventual lista expl?cita aprobada y revalidada.

## Sello de la lista propuesta

SHA256 del JSON de esta propuesta: `575b71decc42618a822df6a71c2682b079c00de2f02767ed8c270c2616096df5`. Solo identifica estos9 candidatos y sus4 exclusiones; no concede autorizaci?n ni sustituye revalidaci?n de uso/fuentes/hashes antes de ejecutar.

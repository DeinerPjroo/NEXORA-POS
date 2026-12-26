# Propuesta separada de limpieza — pendiente de autorización

No ejecutada. No constituye lista de borrado ni permiso para hacerlo. Las mediciones son lógicas, no espacio recuperable garantizado. Antes de cualquier propuesta ejecutable se requieren rutas individuales, identidad, estado apagado, hashes/copias verificadas, dependencia y evidencia única conservada. No barridos por prefijo.

| Candidato | Tamaño observado | Riesgo / conservación | Propuesta |
| --- | ---: | --- | --- |
| Artefactos históricos de navegador PAY16 | Aproximadamente0.05GiB entre grupos principales | Medio; conservar fallos, capturas y evidencia no regenerable | Revisar archivos concretos y política; ahorro pequeño |
| `frontend/dist` | Aproximadamente0.0018GiB | Bajo si el servidor no lo usa y puede regenerarse | Ahorro insignificante; no retirado |
| `backend/storage/logs` | Aproximadamente0.0177GiB | Alto mientras haya investigaciones activas | Conservar; no truncar registros |
| `.runtime/a4` | 1.064GiB total | Alto; contiene binarios comparados, instaladores y evidencia | Separar caché regenerable de resultados firmados/hashes; no retirar directorio completo |
| Copias de backend de runtimes locales | 1.162GiB total de runtimes, no todo recuperable | Alto; CA, DPAPI, diario, leases y checkpoints únicos | Podría retirarse solo código regenerable de instalaciones cerradas tras inventario individual; conservar identidad completa |
| Fixtures recientes de3322 | Parte del laboratorio5.390GiB; total elegible no acreditado | Alto; éxitos/fallos y evidencia B3/B4 protegidos por autorización vigente | Ningún DROP sin nueva lista específica y autorización |
| Cuatro copias grandes recuperación/A3 en3322 | Aproximadamente2.64GiB | Muy alto; preservan restauración/mapas; no se acreditó ausencia de información única | Conservar; no candidatas actuales |
| SQL A3 y derivado | Aproximadamente0.816GiB | Muy alto; respaldos y restauraciones | Conservar; no compresión ni traslado autorizados |
| Respaldos, original3318, principal3323 y copias diagnósticas | Varios GiB | Protegidos expresamente | Excluidos |
| Temporal del usuario | 4.701GiB | Ajeno/compartido; desconocidos procesos propietarios | Fuera del permiso de limpieza de Nexora; no intervenir |
| Pagefile/hibernación | 28.99GiB aproximados | Infraestructura Windows | Excluidos; no desactivar ni reducir |

No se promete recuperar8GiB ni una cifra exacta. La prioridad segura es conservar evidencias y evitar nuevas copias completas. Autorizar una eventual limpieza requiere una propuesta posterior de archivos concretos comprobados, no aprobar en bloque estas categorías.

# Almacenamiento — 26 diciembre 2026

Alcance `6e54a857`: inventario de solo lectura previo a pruebas SQL nuevas. No DROP/TRUNCATE/OPTIMIZE, compresión, traslado ni eliminación. No SQL sobre3323. Se consultaron metadatos de archivos, no contenido privado ajeno. Tamaños lógicos; no equivalen necesariamente a bloques asignados, ni constituyen una instantánea atómica.

## Medición y diferencia histórica

Inventario completo utilizable:400685 archivos, proyecto24.113GiB, `.runtime` aproximadamente23.75GiB. Frontend0.169GiB, backend0.096GiB, Git0.089GiB, documentación0.008GiB. Una primera enumeración PowerShell fue lenta y entregó salida tabular incompleta; se sustituyó por una pasada Python de memoria acotada, sin cambios de archivos. No debe interpretarse la diferencia entre ambas enumeraciones como crecimiento demostrado.

| Grupo | GiB lógicos |
| --- | ---: |
| Laboratorio11.4/3322 | 5.390 |
| Respaldos `.runtime/backups` | 4.048 |
| Recuperación3319 | 2.954 |
| Copia diagnóstico3320-recovery | 2.149 |
| Original3320 | 2.143 |
| Runtimes locales | 1.162 |
| Evaluación A4 / compilaciones | 1.064 |
| Verificación3319-233043 | 0.898 |
| Principal3323 | 0.827 |
| Pruebas3321 oficial | 0.642 |
| Recuperación3318 | 0.477 |
| Binario MariaDB11.4 | 0.385 |
| Diagnóstico3318 | 0.327 |
| Binario MariaDB10.4 | 0.285 |

En3322 se conservan cuatro conjuntos históricos grandes: `nexora_test_94f4ea8adf4efceb`677.21MiB, `nexora_test_1f2fd151d912dfe8`677.11MiB, `nexora_eval_recovery_20261218`676.10MiB y `nexora_test_9a9ffed1aff9fe52`676.10MiB. Son copias de recuperación/identidad, no fixtures descartables acreditados. Sus `audit_logs.ibd` individuales424MiB tienen metadatos del17–18dic, no prueban crecimiento reciente. No se abrieron ni modificaron.

Otros tamaños3322: respaldo A3 `a3-backup-c36299d1/identities.sql`418.06MiB, `restore-768a8da4/derived.sql`417.25MiB, esquema interno `mysql`151.48MiB, `ibdata1`140MiB, redo96MiB. En3322+runtimes locales: `.ibd`4335.75MiB, `.sql`836.20MiB, `.php`914.02MiB por copias de backend, `.log`5.23MiB. Hay aproximadamente veinte copias locales de backend de50–51MiB cada una; incluyen identidad/evidencia propia y no son duplicados íntegros demostrados. Aria y otros archivos internos quedan dentro del inventario de sus instancias: no existe un baseline por archivo que demuestre su crecimiento en este intervalo. Nunca eliminar archivos internos individualmente.

Consulta detallada durante el incremento:101 manifiestos de ejecución3322 (60 con salida0,28 fallidos y13 incompletos); **no equivale a101 esquemas activos ni elegibles para borrar**. Recuento de `.runtime`:1373 logs/0.0112GiB,724 PNG/0.0162GiB,15 ZIP/0.3191GiB,63 SQL/4.0999GiB,22 `.err`,33 certificados públicos y47 `.jws`; las categorías se solapan con los grupos anteriores y no deben sumarse de nuevo. Logs de backend0.0177GiB; build frontend0.0018GiB, caché `.vite` local vacía al consultar. Runtime23.8142GiB en esta lectura posterior, que ya incluye fixtures/evidencia nuevos. Las marcas temporales e inventarios no demuestran ausencia de datos únicos.

Comparación: auditoría18dic26.076GiB/proyecto y25.710GiB/runtime; valores actuales menores, con cambios autorizados y trabajo posterior entre mediciones. Alpha.3 registró18.52GiB libres, alpha.4 empezó10.79 y terminó9.49. Al iniciar esta auditoría8.949GiB libres. Metadatos modificados desde25dic suman aproximadamente0.945GiB en3322 y0.010GiB en runtimes; **fecha de modificación no demuestra bytes añadidos**, ni permite reconstruir la diferencia de7.73GiB.

Consumidores externos observables: `C:/pagefile.sys`22.853GiB, `hiberfil.sys`6.137GiB, `swapfile.sys`0.016GiB y temporal del usuario4.701GiB. No existe medición anterior de estos archivos en el informe vigente; no se atribuye causalidad exclusiva a pagefile, MariaDB ni Nexora. No se cambian memoria virtual, hibernación, temporales ajenos ni configuraciones Windows. Los tamaños del proyecto y el espacio libre global miden cosas diferentes; falta un baseline de bloques/consumidores externos para una atribución exacta.

## Presupuesto del incremento

Sin nuevas instancias ni copias completas de runtimes. Un fixture SQL pequeño dirigido, presupuesto conservador1GiB y build/navegador menores a0.1GiB, mantiene margen aproximado7.85GiB desde la lectura inicial. Los fixtures recientes pequeños se conservan, incluidas cuentas temporales revocadas y resultados. No repetir suites financieras o integración runtime completa. Medir otra vez después; si el libre cae por debajo del margen previsto, detener pruebas pesadas. Frontend y documentación no requieren limpieza previa.

Propuesta separada: [STORAGE_CLEANUP_PROPOSAL_20261226.md](STORAGE_CLEANUP_PROPOSAL_20261226.md). Ningún candidato se considera autorizado por este informe.

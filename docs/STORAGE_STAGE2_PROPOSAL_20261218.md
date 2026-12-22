22dic2026: propuesta working10 autorizada y ejecutada; promocion independiente3323 verificada, Nexora operativo y cierre6-A4. [Resultado vigente](MAIN11_PROMOTION_20261222.md). No6-B1. El contenido inferior conserva la historia anterior.

# Segunda depuracion: propuesta especifica minima

18 diciembre2026. La autorizacion6d1039e4 permite duplicados no internos y limpieza experimental verificada; no autoriza retirar instancias completas sin propuesta especifica. No se han debilitado las protecciones generales.

Se eliminaron solo un derived.sql duplicado con otra copia independiente y previamente restaurada y el cache WebKit local exclusivo del proyecto. Espacio libre aproximado7,18GiB, inferior al minimo8GiB de la promocion condicional ya autorizada. No se inicio la instancia operativa11.4 ni se cambio la conexion.

## Opcion minima propuesta: requiere autorizacion especifica

Retirar UNICAMENTE la copia completa de trabajo10.4 apagada en `.runtime/recovery3318-20261218/working10`, aproximadamente0,886GiB. Su configuracion usa3323 pero no hay proceso sobre ella. Esto liberaria aproximadamente8,06GiB en total, sujeto a nueva medicion antes de actuar.

Antes de retirarla se conservarian fuera de ese directorio sus pequenos logs, configuracion y evidencia de arranque/apagado/reinicio. No se copiaria otra imagen pesada. Sus tablas operativas se compararon por hash con la restauracion11.4; todos sus archivos mantienen los tamanos/fechas de la auditoria. Su informacion operativa esta en el SQL recuperado verificado, en la restauracion11.4 y en el origen protegido. No es la instancia original3318.

Permanecen INTACTOS: `.runtime/verify3319-20261213-233043-43d855`, `recovered-current.sql`, `original-preserved.zip`, la restauracion actual11.4, los mapas6-A3 y3321/3322/XAMPP. No se propone retirar el directorio padre recovery3318 ni sus respaldos. La causa originalAPPCRASH sigue sin confirmarse; se conservan el minidump y todos los archivos originales del incidente.

La autorizacion solicitada debe cubrir expresamente retirar esta copia completa, incluido su datadir propio, nunca borrar archivos individuales de una instancia activa ni reutilizar ibdata/redo entre versiones. Tras retirarla, solo se iniciaria la promocion11.4 previamente autorizada si la nueva medicion sigue >=8GiB y el presupuesto real de destino, temporales, respaldos, logs y crecimiento deja margen suficiente.

## Alternativa conservadora

Mantener tambien esta copia10.4 y asignar otro volumen autorizado para archivado de historicos. No hay permiso para borrar originales ni estados unicos. La meta15-20GiB requiere decisiones adicionales sobre directorios completos, no seguir borrando caches utiles o respaldos por antiguedad.

# Sitio comercial · 0.40.0

## Acceso y configuración

- Público: `/`, `/sitio`, `/comercial`, `/planes`, `/explorar`, `/demostracion` y `/legal/{privacidad,terminos,tratamiento}`. La autenticación empresarial continúa en `/ingresar`; Cloud conserva `/cloud`.
- Propietario Cloud: `/cloud/sitio-web` permite editar identidad, contenido, orden/visibilidad, soluciones, preguntas frecuentes, canales, SEO, legales y selección de planes. Guardar no publica. La vista previa incluye versiones anteriores; publicar exige revisión, motivo y confirmación. Cada comando conserva un recibo y una versión en CloudAuditLog.
- `/cloud/prospectos`: consulta y seguimiento manual. Crear empresa exige prospecto calificado, permiso empresarial de Cloud, credenciales explícitas y confirmación; reutiliza RegisterCompany, sin contratar ni cobrar automáticamente.
- Permisos específicos: `cloud.website.view/edit/publish` y `cloud.leads.view/manage`, inicialmente exclusivos del propietario Cloud. No confieren permisos de restaurante ni cambian licencias.

El azul oficial **#1769CB** procede de `environment.css` y `terminal.css` de Terminal. Se centraliza para el sitio en `frontend/src/styles/brand.css`; Terminal no fue modificado. Las siete demostraciones utilizan datos ficticios locales, identificados como tales, sin consultar pedidos, ventas o empleados de restaurantes.

## Publicación comercial real

1. Revisar los contenidos desde Cloud y definir los canales comerciales verdaderos. WhatsApp solo aparece con un número válido.
2. Incorporar textos legales aprobados de privacidad y tratamiento. Hasta publicarlos, el formulario permanece deshabilitado. Los documentos sintéticos utilizados en E2E nunca se publican en la base principal.
3. Seleccionar planes activos y visibles del catálogo existente; elegir destacado si corresponde. Se excluyen DEMO e internos. No hay precios inventados: sin planes autorizados se ofrece cotización. Se muestran mensual/anual cuando estén definidos. La licencia permanente se consulta comercialmente; el catálogo actual no ofrece un motor de licencia perpetua.
4. Previsualizar, guardar y publicar. Las revisiones anteriores permanecen consultables. La reversión funcional consiste en guardar un nuevo borrador con el contenido aprobado y publicarlo; no borrar historia ni tablas.
5. Definir URL HTTPS oficial y habilitar indexación únicamente al preparar el despliegue. No se ha inventado ni configurado un dominio.

Identidad permite logotipo, favicon e imagen social mediante URLs públicas HTTPS validadas o recursos locales permitidos. No existe un cargador arbitrario de archivos comerciales. Los textos admiten contenido plano validado, sin HTML/JavaScript. Las promociones se expresan mediante textos y condiciones del catálogo existente; no alteran contratos ni derechos comerciales.

## Privacidad y formularios

API pública cerrada: `GET /api/v1/public/website`, `GET /api/v1/public/inquiry-challenge`, `POST /api/v1/public/inquiries`. No devuelve contratos, excepciones, suscripciones, datos operativos ni identificadores privados de planes excluidos.

Solicitud: desafío cifrado con propósito, duración máxima 30 minutos y espera mínima 2 segundos; consentimiento ligado al hash de los textos publicados, honeypot, límites por IP/correo, UUID y deduplicación diaria. Los datos de contacto se cifran con la clave de aplicación. Preservar esa clave y respaldarla según el procedimiento privado vigente: cambiarla sin migrar el cifrado impide recuperar contactos. No se envían comunicaciones externas. El seguimiento y la conversión son manuales y auditados.

## Despliegue y SEO

`npm run build` en frontend genera los recursos. Laravel puede entregar HTML inicial con contenido publicado, metadatos, Open Graph y JSON-LD; `/comercial` permite comprobar esa entrega. En producción `/` y las rutas públicas se sirven por Laravel, con recursos compilados bajo `/assets/`. El servidor web debe apuntar a `backend/public` o usar una integración equivalente que conserve este HTML; servir únicamente el index estático de Vite no sustituye la entrega SEO.

Las rutas privadas reciben `noindex,nofollow`; la autenticación y autorización siguen protegiendo sus APIs. Robots y sitemap se generan desde la URL/indexación publicadas; sin URL oficial, robots bloquea indexación y sitemap no inventa enlaces. Desarrollo continúa con Vite y su proxy propio. No se modificaron XAMPP, servicios globales ni infraestructura pública.

## Verificación y límites

Pruebas dirigidas SQL únicamente en MariaDB privado 3321: exposición pública, planes excluidos, permisos, cifrado, consentimiento, spam, borrador/publicación/historial, concurrencia e idempotencia de solicitudes, publicación y conversión. Navegadores Chromium y WebKit con tamaños escritorio/tablet/móvil; flujo Cloud completo en Chromium, sin errores de página. No equivalen a pruebas físicas de Android/iPhone. Capturas locales: `.runtime/website-chromium-desktop.png` y `.runtime/website-chromium-mobile.png`.

Migración112 aditiva aplicada en 3318 tras respaldo SQL/SHA256 comprobado: 152 tablas, 417 FK, 115 migraciones, recovery0, nuevas tablas vacías/CHECK OK y todos los conteos anteriores intactos salvo migrations+1. Respaldo `nexora_pos-20261216-183408-35e2d0ee.sql`; no se afirma restauración de este archivo concreto. No hay pruebas SQL ni contenido/legales/prospectos sintéticos introducidos en 3318. Louis Pizza, contratos, instancias anteriores y respaldos permanecen conservados.

5-H y 5-LEADS están implementados; 5-CONFIG cubre la configuración comercial pública permitida. La estabilización general de Cloud sigue siendo un bloque separado; no anuncia Desktop, aplicaciones nativas, offline, DIAN ni procesamiento bancario automático.

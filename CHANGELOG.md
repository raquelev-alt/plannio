# Registro de cambios

## Sin publicar · 28 dic 2026 · Funciones reales

### Agregado
- **Conexiones** con la autorización oficial de Meta, Google, TikTok y LinkedIn, elección de cuentas, renovación, revocación, seis estados y enlace para que conecte el cliente.
- **Publicación real** por API, con las etapas programada, enviada y confirmada, enlace a la red, intentos y errores.
- **Análisis con IA** con Claude u OpenAI, en cola, solo con métricas reales, historial, consumo y límites por plan y por marca.
- **Fotos y videos**: JPG, PNG, WEBP, MP4, MOV y WEBM, con progreso, miniatura, duración y reproductor.
- **SmartLinks, Hashtags, Competidores, Meta Ads y Google Ads**.
- **Bandeja** con comentarios de Facebook, Instagram y YouTube y reseñas de Google Business, y **alertas** automáticas.
- **Consola, Integraciones**: carga y verificación de credenciales.

### Cambiado
- Los planes se leen del servidor en cada visita. Contratar deja una solicitud: ya no se muestra un pago simulado.
- Los conectores y la IA falsos quedan solo para las pruebas automáticas.
- El límite de ingresos cuenta solo los intentos fallidos.

### Corregido
- «No pudimos cargar los planes», subida de videos grandes, visitas de los SmartLinks, inicio del rol técnico, cuenta sin agencia, ícono del sitio y prueba de salud de Docker.

## Sin publicar · 26 dic 2026 · Dirección visual en toda la plataforma

### Agregado
- **Bandeja** (`/app/bandeja`): conversaciones por marca, estado y tipo; responder, asignar, cerrar y reabrir. Funciona con conversaciones DEMO: las respuestas no salen a las redes y la pantalla lo avisa.
- **Reportes** en la agencia y en el portal: resultados del periodo comparados con el anterior, alcance por red, mejores publicaciones y tabla por marca. Se imprime o guarda en PDF desde el navegador.
- **Campañas** (`/app/campanas`): crear, editar y ver el avance.
- Marcas: editar desde la pantalla, ver archivadas y administrar empresas cliente.
- Biblioteca: arrastrar archivos, buscar, filtrar por tipo, ver el detalle, descargar y crear una publicación con el archivo.
- Tareas: editar, asignar y eliminar. Usuarios: buscar y cambiar rol y acceso por marca.
- API: `/reports/overview`, `/inbox/*` y periodo en el resumen y las métricas. Sin cambios de esquema.
- `DemoModulesSeeder`: conversaciones y diseños de ejemplo. Solo agrega.

### Rediseñado
- **Página pública:** el producto se muestra en movimiento y el recorrido de un mes avanza al bajar. El movimiento se puede pausar y se apaga si el equipo pide menos movimiento.
- **Nueva publicación:** página completa en cuatro pasos (contenido, adaptar por red, programación y confirmación) con la vista previa siempre al lado.
- Resumen, conexiones, configuración, plan, análisis con IA, bienvenida, perfil, portal del cliente, ingreso y consola con la misma jerarquía.
- Los estilos comunes de los módulos viven en `web/app/modulos.css` y los del sitio público en `web/app/sitio.css`.

## Sin publicar · 26 dic 2026 · Calendario editorial

### Agregado
- Calendario con vistas de mes, semana, día y lista según el prototipo v16; filtros por marca, cliente, red, campaña y estado; «+» en cada celda; tarjetas con logotipo de la red, miniatura, hora y estado; arrastrar para reprogramar; actualización automática.
- Panel lateral con historial, resultados, aprobación, comentarios y acciones según permisos. Reprogramar sin arrastrar, para teclado y celular.
- Editor completo para crear y editar: varios archivos con orden, texto y hora por red, formatos, botón de Google Business, opciones de TikTok, campaña, repetición, mejor horario (DEMO), adaptación con IA (DEMO) y vista previa en móvil y escritorio.
- Fechas comerciales en el calendario e importación desde CSV con revisión por fila y «Deshacer».
- API: `/calendar/dates`, `/campaigns`, `/brands/{id}/best-times`, `/content/adapt`, `/content/{id}/remind`, `/content/import/*`. Sin cambios de esquema.
- `DemoCalendarSeeder`: datos de ejemplo del calendario. Solo agrega.

### Rediseñado (segunda revisión visual, el usuario la vio y le agradó)
- Calendario: un solo tablero con navegación, filtros, resumen por estado con cifras y cuadrícula. Tarjetas con hora, estado, título en dos líneas, marca, redes y diseño; en la semana manda el diseño y en el día la tarjeta ocupa todo el ancho.
- Celular: el mes completo cabe en pantalla y debajo aparece la agenda del día elegido. La semana es una lista por día.
- Menú lateral: pie de usuario fijo, un icono distinto por sección y la marca «Pronto» en los módulos sin construir.
- Panel lateral, editor y fechas comerciales con la misma jerarquía. «Aprobar» pasó a las acciones rápidas del panel.
- El botón «Nueva publicación» del encabezado del calendario se retiró porque repetía el de la barra superior.
- Los estilos del calendario viven en `web/app/calendario.css`.

### Corregido
- Una publicación podía quedar en «Publicando» para siempre o no salir después de editarla; se publicaba sin guardar el resultado; se publicaba de agencias suspendidas o marcas archivadas.
- Editar una publicación aprobada conservaba la aprobación anterior. Ahora la anula.
- «Deshacer» una cancelación devolvía siempre a borrador. Ahora devuelve el estado anterior.
- Duplicar a otras marcas perdía las redes. Ahora usa las que la marca destino tiene conectadas.
- El límite de 120 peticiones por minuto se alcanzaba navegando rápido y también impedía guardar. Ahora hay 300 lecturas y 120 cambios por minuto por persona, y las miniaturas llevan su propio límite. El mensaje está en español.

### Cambiado
- El formulario corto de `/app/publicar` se reemplazó por el editor completo. Conserva todo lo que hacía.

## 0.1.0 · 15 dic 2026 · Base funcional

### Agregado
- Monorepositorio `api/` (Laravel 12) y `web/` (Next.js App Router + TypeScript).
- `database/schema_acceso.sql`: funciones de identidad, sesiones, eventos de seguridad y auditoría de la consola, con sus pruebas (`pruebas_acceso.sql`). El esquema del kit no se modificó.
- Acceso: ingreso, verificación en dos pasos, recuperación, registro de agencia, invitaciones, sesiones, elección de agencia (ACC-01 a ACC-06).
- Autorización por rol, permiso y marca; aislamiento por agencia con RLS (FUN-03, USR-04).
- Agencia: resumen, marcas, panel de marca, publicar, calendario, cola de reintentos, biblioteca, tareas, conexiones, accesos por vencer, usuarios, configuración, plan, perfil, glosario, análisis con IA.
- Portal del cliente con barra inferior en celular; aprobar y pedir cambios.
- Consola: agencias, planes, cupones, solicitudes, reclamaciones, equipo y roles, integraciones, sitio, páginas, políticas, agenda, CRM, métricas, auditoría.
- Sitio público según el prototipo v16: inicio, precios, compra en 3 pasos (pago DEMO), demostración con horarios reales, Libro de Reclamaciones, legales, cookies, boletín, chatbot, sitemap, robots, llms.txt y JSON-LD.
- Seeder idempotente de la agencia demo y 12 cuentas demo; comandos `plannio:demo-reset` y `plannio:demo-accounts`.
- Outbox del CRM con reintentos e id único.
- Pruebas: 117 Pest, 43 Playwright con axe-core, 3 juegos de pruebas SQL.
- Contenedores (Docker Compose, Nginx, Caddy), CI y documentación.

### Corregido en el código del kit
- `TokenVault`: los valores cifrados ahora se guardan bien en columnas `bytea`.
- `PublishVariantJob`: ya no falla al manejar excepciones sin `httpStatus`.
- `ConnectionController`: reescrito como API JSON (el original dependía de vistas que no venían).

### Sin ejecutar ni verificar
- Contenedores, CI, script de PowerShell e instalación de dependencias desde Packagist. Ver `docs/informe-de-avance.md`, sección 3.

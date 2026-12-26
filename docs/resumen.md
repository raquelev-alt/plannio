# Plannio — gestor de redes sociales, ads e IA

Producto propio de GRUPO DE SOLUCIONES CREATIVAS, similar a Metricool, para gestionar las marcas propias y las de clientes (publicación y ads). Luego se ofrecerá a otras agencias. Antes se llamaba Willay (renombrado a Plannio el 01-11-2026).

## Documentos
- Análisis de competencia: https://claude.ai/artifact/AxBTSm1rw56eoy1gnmvw3C
- Alcance del MVP: https://claude.ai/artifact/SMTMDJH8SJz5uQ4rYu4Xbi
- Prototipo navegable completo (v16, 01-11-2026; ventana de salida con guía, cupón o demo enviada al CRM; única referencia visual para el equipo; sitio 100 % administrable (textos, imágenes, empresa, redes, casos de éxito ocultos), políticas con versiones, métricas del sitio (contador propio y GA4), chatbot que agenda demos y pasa a WhatsApp, conexión con el CRM; sitio de venta, agenda de demos propia con horarios reales y sincronización opcional con Google Calendar/Meet, página de confirmación, páginas administrables con bloques, SEO por página, sitemap, robots y SEO para IA (robots de IA, llms.txt, JSON-LD), blog de WordPress con filtro por categorías, suscripciones con doble confirmación y boletines, secuencias automáticas con diagrama (correo, WhatsApp, SMS de respaldo, aviso interno), plantillas y proveedores de correo (Elastic Email, SMTP, SES, Brevo), WhatsApp y SMS; además del sitio de venta plannio.pe con videos, módulos, precios, compra en 3 pasos, demostración y contacto, WhatsApp, testimonios, otros productos, blog, legales con versiones, cookies y Libro de Reclamaciones; consola con 6 roles de plataforma (incluido Superadministrador), planes y precios, cupones, editor de la página pública con logo editable, solicitudes y reclamaciones; fases 1 a 4 de la auditoría + diseñador de reportes y destinatarios + funciones de Metricool que faltaban: competidores, SmartLinks, hashtags, campañas, preguntas a la IA, tablero de tareas, revisores externos, importación CSV, duplicar a marcas, Drive/Adobe Express, hilos y etiqueta de IA, más redes, Looker Studio, exportación y app instalable): https://claude.ai/artifact/S1Nvwq1e2n9uLWS1yZzw9C — entra por inicio de sesión; incluye registro, bienvenida, marcas, panel de marca, publicar, calendario con panel de detalle, bandeja, biblioteca, cola, reportes, IA, ads, conexiones, accesos, usuarios y permisos, configuración y marca blanca, plan y facturación, perfil, notificaciones, búsqueda, portal del cliente (con barra inferior en celular), consola del operador (agencias, integraciones) y páginas 404/sin permiso. Reportes: plantillas, diseñador con 13 bloques arrastrables, vista previa, envío con nota, destinatarios administrados por la agencia y por el cliente, mensaje del correo, historial de envíos, reporte puntual, enlace para compartir y reporte en pantalla en el portal. Pasa axe (WCAG 2.2 AA) en 69 vistas y en las pestañas y ventanas de la consola.
- Auditoría del prototipo: https://claude.ai/artifact/QmE1NK6MiZvZCjZWdza8T4
- Estilos (colores, letras, medidas): plannio/estilos.md
- Backlog de desarrollo para Jira: plannio/backlog-desarrollo.md + plannio/jira_desarrollo.csv (29 épicas, 166 historias, 461 subtareas; sin tiempos ni personas; cada historia con instrucción para Claude) y plannio/CLAUDE.md (reglas para el repositorio)
- Guía de trámites de acceso: https://claude.ai/artifact/4UDPsYiFLv3TwucbdDrgqG
- Documentos para trámites (ficha, política de privacidad, términos, eliminación de datos, justificación de permisos, guiones de video; borradores legales para revisión de abogado): https://claude.ai/artifact/Q7Aruun6zrpoDnqZpW68eN
- Backlog de trámites: plannio/backlog-tramites.md (9 épicas, 67 tareas, 9 olas: dominio plannio.pe, Meta, WhatsApp y SMS, Google con Calendar y Search Console, TikTok, LinkedIn, Canva y legal; CSV para Jira: plannio/jira_tramites.csv)
- Kit de desarrollo: plannio/kit-desarrollo.md (código base entregado como plannio-kit.zip)
- Modelo de datos: plannio/modelo-de-datos.md · esquema: plannio/database/schema.sql · pruebas: plannio/database/pruebas_aislamiento.sql · datos de prueba: plannio/database/datos_prueba.sql (núcleo de 76 tablas + plannio/database/schema_ampliacion.sql con 84 más = 160 tablas, 89 de agencia con RLS; pruebas en pruebas_aislamiento.sql y pruebas_ampliacion.sql; validado en PostgreSQL 16; roles plannio_app y plannio_platform)

## Decisiones
- Nombre: Plannio (01-11-2026; antes Willay).
- Estilos (detalle en estilos.md; la única referencia visual es el prototipo v16) — índigo #3B5BFD como color de acción, texto slate #0F172A, lienzo #F8F9FA, bordes #E2E8F0, estados verde #10B981 / ámbar #F59E0B / rojo #EF4444; Plus Jakarta Sans y JetBrains Mono para cifras; esquinas de 10 px; solo modo claro; menú lateral de 240 px. #94A3B8 nunca para texto.
- Formatos es-PE: punto decimal y coma para miles (12,345.6 · S/ 1,250.00).
- Dominio (01-11-2026): plannio.pe (sitio de venta), app.plannio.pe (aplicación y retornos OAuth), <agencia>.plannio.pe (portal del cliente), plannio.pe/l/<marca> (SmartLinks), blog.plannio.pe (WordPress, lo crea el cliente). Antes se usaba gestiones.intelectalab.com: hay que actualizar las direcciones de retorno en Meta, Google, TikTok y LinkedIn y repetir la verificación de marca de Google. Correos: ventas@, soporte@ y privacidad@plannio.pe.
- Logo: provisional; el definitivo se sube desde la consola (Página pública › Portada y logo).
- Plataformas: Facebook, Instagram, LinkedIn, TikTok, YouTube, Google Business Profile, Meta Ads, Google Ads, TikTok Ads, GA4; Search Console en etapa 3.
- Etapas: 1) medir, reportar y publicar; 2) operación de Meta Ads y Google Ads; 3) Search Console y apertura a otras agencias.
- Conexiones: directas con cada red desde el inicio; NO se usa API unificada. Modo prueba hasta aprobar trámites; producción cargando credenciales en «Integraciones».
- Cola de reintentos en la base: 1, 3, 9, 27, 81 min, máximo 5 intentos. Topes: YouTube 100 subidas/día en el proyecto, TikTok ~15 por cuenta y día.
- Accesos que vencen: condicional `admin_action_required` + motivo, gestionada por el área administrativa.
- TikTok: opciones obligatorias en el editor.
- IA: Claude y ChatGPT; 4 análisis manuales por marca y mes; precios de prueba.
- Datos personales: titular de los datos de sus usuarios y encargado de los datos que las agencias conectan (Ley 29733, DS 016-2024-JUS).
- Tecnología: Laravel 12 / PHP 8.4, PostgreSQL 17, Redis 8, Next.js. Datos cada 4 horas.
- Infraestructura (01-11-2026): primero VPS, luego arquitectura cloud; todo en contenedores y sin estado local.
- PDF de reportes con Gotenberg en el propio servidor; correo con Elastic Email (cuenta del usuario), una cuenta de plataforma para todas las agencias, remitente con nombre de la agencia y dominio propio en plan Pro, bajas gestionadas por agencia.
- Precios: Inicial S/ 99 (3 marcas, 2 usuarios), Agencia S/ 299 (10, 5), Pro S/ 599 (25, ilimitados, marca blanca con dominio propio), marca adicional S/ 20.
- Funciones tipo Metricool agregadas al alcance (01-11-2026): competidores, SmartLinks, hashtags, campañas, preguntas a la IA, tareas, revisores externos, CSV, duplicar a marcas, Drive/Adobe, hilos, etiqueta IA, X/Threads/Pinterest/Bluesky/Twitch (etapa 3), Looker Studio, exportación y app instalable.
- Bandeja de mensajes agregada al alcance (01-11-2026): requiere ampliar el esquema y pedir permisos adicionales a Meta y Google.
- Diseñador de reportes y administración de destinatarios agregados al alcance (01-11-2026): el cliente puede agregar o quitar a sus propios destinatarios (máximo 10 por marca) y la agencia recibe aviso.

- Sitio de venta y consola de plataforma agregados (01-11-2026): épicas WEB y PLA. Testimonios solo reales con autorización; sin cifras ni calificaciones inventadas.

- Marketing de la plataforma (01-11-2026): sitio de venta según el prototipo; secuencias solo para el superadmin; canales correo, WhatsApp (API oficial), SMS de respaldo y aviso interno; agenda propia con Google Calendar/Meet opcional; correo con proveedor intercambiable (Elastic Email recomendado). Épicas CMS, MKT y MSG.

- CRM y sitio (01-11-2026): el seguimiento de interesados lo hace el CRM de la empresa; Plannio captura, agenda y envía eventos. Chatbot responde, ofrece demo y pasa a WhatsApp. Casos de éxito preparados pero ocultos. Métricas con contador propio y Google Analytics. Épica CRM.

## Pendientes
- Acordar con el equipo del CRM los campos y eventos de la conexión.
- Elegir proveedor de SMS y número de WhatsApp Business de la plataforma (trámites TRA-MSG); decidir robots de IA de entrenamiento.
- Llenar en la consola: videos de YouTube, testimonios reales, otros productos, número de WhatsApp, dirección fiscal y logo definitivo.
- Decidir límites por plan de competidores, hashtags y preguntas a la IA; fuentes de datos de competidores por red; plan de la API de X.
- Decidir pasarela de pago, proveedor de facturación electrónica (OSE/PSE), almacenamiento en la nube y herramienta de errores.
- Revisión legal de los textos (TRA-LEG-01).
- Implementar las llamadas reales de cada red cuando avance su trámite.

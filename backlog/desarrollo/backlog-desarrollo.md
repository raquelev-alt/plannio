# Plannio · backlog de desarrollo (Jira)

Backlog completo para que el equipo construya Plannio con Claude. **No incluye estimaciones de tiempo ni cantidad de personas**: el equipo las define en Jira.

## Qué contiene

- **29 épicas, 166 historias y 461 subtareas** en `plannio-jira-desarrollo.csv`.
- Cada historia trae: historia de usuario, pantalla de referencia del prototipo v16, qué incluye, tablas de `schema.sql`, reglas de negocio, criterios de aceptación (Dado / cuando / entonces), **una instrucción lista para pegar en Claude** y la definición de terminado.
- Cada historia tiene subtareas de API, pantalla y pruebas (o una por red en los conectores).
- Etiquetas para filtrar: `etapa-1`, `etapa-2`, `etapa-3`, `backend`, `frontend`, `seguridad`, `integraciones`, `ia`, `comercial`, `nuevo-alcance`, entre otras.
- `CLAUDE.md`: reglas del proyecto para poner en la raíz del repositorio; Claude las lee en cada sesión.

## Cómo importar en Jira

1. En Jira: **Configuración → Sistema → Importación externa → CSV** (o, en un proyecto, **Importar incidencias desde CSV**).
2. Sube `plannio-jira-desarrollo.csv`, codificación **UTF-8**, delimitador coma.
3. Relaciona las columnas: `Issue Id` → Id. de incidencia, `Parent Id` → Id. principal, `Issue Type` → Tipo, `Summary` → Resumen, `Description` → Descripción, `Priority` → Prioridad, `Labels` → Etiquetas, `Epic Name` → Nombre de épica (solo si tu Jira lo pide).
4. Si tu Jira está en español, relaciona los tipos: Epic → Épica, Story → Historia, Sub-task → Subtarea.
5. Las descripciones usan el formato de texto de Jira (títulos `h3.`, listas y bloque `noformat` para la instrucción de Claude).

## Cómo trabajar con Claude

1. Pon `CLAUDE.md` en la raíz del repositorio junto con `api/database/schema.sql` y los documentos del kit.
2. Toma una historia, copia el bloque «Instrucción para Claude» y pégalo en Claude.
3. Claude primero propone un plan; apruébalo o corrígelo.
4. Claude escribe las pruebas de los criterios de aceptación y luego el código.
5. Revisa el pull request (uno por historia, con la clave en el título) y muévela a «Hecho» cuando cumpla la definición de terminado.

## Orden sugerido (por dependencias, no por tiempo)

| Ola | Épicas | Por qué en este orden |
|---|---|---|
| 1 | FUN, ACC, USR, MAR | Sin base, acceso, permisos y marcas no se puede construir lo demás |
| 2 | CON, MET, PUB | El núcleo: conectar, medir y publicar |
| 3 | APR, POR, MED, REP | El valor para el cliente: aprobaciones, portal, medios y reportes |
| 4 | NOT, CFG, FAC, OPE, INB, WEB, PLA, MSG, CRM | Lo necesario para vender Plannio a otras agencias: sitio plannio.pe, compra en línea, legales, Libro de Reclamaciones y consola con roles |
| 5 | CMS, MKT, CRE, EQP | Lo que hace a Plannio competir con Metricool: competidores, SmartLinks, campañas, IA y trabajo en equipo |
| Etapa 3 | EXT | Más redes, Looker Studio, exportación y aplicación instalable |
| Transversal | CAL, SEG | Se aplican en cada historia; sus historias propias cierran los huecos |
| Etapa 2 | ADS (promocionar y negativas) | Requiere los trámites de operación de anuncios |

## Base de datos completa

Todo lo que piden las historias ya está en la base de datos entregada:

- `database/schema.sql`: el núcleo (76 tablas).
- `database/schema_ampliacion.sql`: todo lo agregado después (84 tablas más y cambios a tablas existentes): verificación en dos pasos, bienvenida, avisos, comprobantes, bandeja, plantillas y enlaces de reportes, competidores, SmartLinks, hashtags, campañas, preguntas a la IA, tareas, revisores externos, hilos, claves de API, avisos push, consola (personal y roles, historial de precios, cupones), sitio (empresa, contenido, imágenes, casos de éxito, páginas, redirecciones, SEO, blog), interesados, documentos legales con versiones y aceptaciones, cookies, Libro de Reclamaciones, agenda de demos, secuencias, plantillas de mensajes, suscriptores y boletines, correo/WhatsApp/SMS, métricas del sitio, chatbot, ventana de salida y CRM.
- `database/pruebas_ampliacion.sql`: pruebas de lo nuevo (aislamiento, solo inserción, citas sin cruces, correlativo del Libro de Reclamaciones, documentos legales inmutables, último Superadministrador, consentimiento, outbox del CRM).

Orden de carga: `schema.sql` → `schema_ampliacion.sql` → `pruebas_aislamiento.sql` → `pruebas_ampliacion.sql` → `datos_prueba.sql`. Total: **160 tablas**. Las migraciones de Laravel se escriben a partir de los dos archivos de esquema.

## Decisiones tomadas

- **Infraestructura:** primero un VPS y luego una arquitectura cloud, como los demás sistemas. Todo en contenedores y sin estado local (FUN-07).
- **PDF de reportes:** Gotenberg en el propio servidor, como contenedor interno (REP-07).
- **Correo:** Elastic Email con una sola cuenta de la plataforma para todas las agencias; remitente con el nombre de la agencia y, en el plan Pro, con su dominio verificado; webhooks para envíos, aperturas, clics, rebotes y bajas; bajas gestionadas por agencia (FUN-08).

- **Dominio:** plannio.pe (sitio de venta), app.plannio.pe (aplicación y retornos OAuth), <agencia>.plannio.pe (portal del cliente), plannio.pe/l/<marca> (SmartLinks) y blog.plannio.pe (WordPress aparte) (WEB-01).

- **Referencia visual:** solo el prototipo v16. Los estilos (colores, letras, medidas) están resumidos en `docs/estilos.md`. No hay archivos de diseño aparte que seguir (CMS-01).
- **Secuencias:** solo para el superadmin y el personal de la plataforma; canales correo, WhatsApp (API oficial de Meta), SMS de respaldo y aviso interno al equipo (MKT).
- **Agenda:** propia de Plannio (fuente principal); Google Calendar y Meet se sincronizan por asesor de forma opcional (MKT-01 a MKT-03).
- **CRM:** el seguimiento de interesados lo hace el CRM de la empresa. Plannio captura (formularios, chatbot, boletín, compras), agenda demos y envía eventos con su origen (CRM-01).
- **Chatbot:** responde con las fuentes del sitio, ofrece agendar demo y pasa a WhatsApp (CMS).
- **Métricas del sitio:** contador propio sin cookies y Google Analytics 4, a elegir en el panel (CMS).
- **Ventana de salida:** guía, cupón o demo para quien está por irse; cada contacto va al boletín y al CRM (CMS).
- **Casos de éxito:** sección preparada pero oculta hasta tener casos reales (CMS).
- **Correo de la plataforma:** proveedor intercambiable (Elastic Email recomendado; SMTP, Amazon SES o Brevo) con flujos separados de servicio y marketing (MSG-01).

## Decisiones abiertas

- Límites por plan de las funciones nuevas: competidores por marca (propuesta: 10), hashtags seguidos, preguntas a la IA por mes.
- Fuente de datos de competidores en TikTok, Threads y YouTube (según lo que permita cada API) y permisos de Meta para competidores y hashtags en los trámites.
- Plan de pago de la API de X antes de implementar su conector (EXT-01).

- Pasarela de pago para el cobro recurrente (FAC-04).
- Proveedor de facturación electrónica OSE/PSE (FAC-05).
- Proveedor de almacenamiento en la nube (en el VPS se usa MinIO).
- Herramienta de captura de errores (FUN-09).
- Textos legales definitivos: los del prototipo son borradores para revisión de un abogado (WEB-13).
- Herramienta anti-robots de los formularios (Cloudflare Turnstile o reCAPTCHA) (WEB-05).
- Contrato de la API entre Plannio y el CRM (campos y eventos), a acordar con el equipo del CRM (CRM-01).
- Proveedor de SMS (Twilio, Infobip u otro) y número de WhatsApp Business de la plataforma (MSG-03, MSG-04).
- Permitir o no los robots de IA de entrenamiento (GPTBot, ClaudeBot, Google-Extended…) (CMS-05).
- Trámites: ver `backlog/tramites` (dominio plannio.pe, WhatsApp y SMS, Google Calendar, Search Console, permisos de la bandeja y legal de marketing ya incluidos).
- La bandeja de mensajes es alcance nuevo: requiere pedir permisos adicionales a Meta (mensajes de páginas e Instagram) y Google (reseñas) y actualizar el backlog de trámites.

## Lista de historias

## FUN · Fundaciones técnicas

Dejar listo el esqueleto sobre el que se construye todo: repositorios, entornos, multi-agencia con RLS, autenticación de la API, sistema de diseño en código y pruebas automáticas.

> Toma como base el kit de desarrollo entregado: Laravel 12 / PHP 8.4, PostgreSQL 17 con RLS por agencia, Redis 8 y Next.js para las pantallas. Se despliega primero en un VPS y luego en una arquitectura cloud: todo en contenedores y sin estado local. PDF con Gotenberg; correo con Elastic Email (cuenta única de la plataforma, multiagencia). El esquema manda: database/schema.sql (76 tablas).

| Clave | Historia | Pantalla | Prioridad |
|---|---|---|---|
| FUN-01 | Crear el monorepositorio con API Laravel y aplicación Next.js | — | Highest |
| FUN-02 | Integración continua con pruebas, análisis y accesibilidad | — | Highest |
| FUN-03 | Middleware de agencia (RLS) en cada petición y en cada job | — | Highest |
| FUN-04 | Autenticación de la API y sesión de la web | #login | Highest |
| FUN-05 | Sistema de diseño en código (tokens y componentes base) | todas | Highest |
| FUN-06 | Formatos de Perú: números, moneda, fechas y zona horaria | todas | High |
| FUN-07 | Despliegue en VPS listo para migrar a la nube | — | High |
| FUN-08 | Correo transaccional multiagencia con Elastic Email | #integraciones (operador), #configuracion (Pro) | Highest |
| FUN-09 | Observabilidad: registros, errores y salud de colas | — | Medium |

## ACC · Acceso y cuentas

Que una agencia pueda crear su cuenta e ingresar de forma segura.

> Pantallas: #login, #registro, #recuperar, #restablecer. Incluye verificación en dos pasos (users.mfa_enabled).

| Clave | Historia | Pantalla | Prioridad |
|---|---|---|---|
| ACC-01 | Inicio de sesión con correo y contraseña | #login | Highest |
| ACC-02 | Verificación en dos pasos al ingresar | #login (paso 2) | High |
| ACC-03 | Recuperar y restablecer la contraseña | #recuperar, #restablecer | High |
| ACC-04 | Registro de una agencia nueva en 3 pasos | #registro | Highest |
| ACC-05 | Confirmación del correo y aceptación de invitaciones | correo → #restablecer | High |
| ACC-06 | Cerrar sesión y administrar sesiones abiertas | menú de usuario, #perfil | Medium |

## ONB · Bienvenida guiada

Que una agencia nueva quede lista para trabajar en minutos.

> Pantalla #bienvenida: 4 pasos con progreso, se puede omitir y retomar.

| Clave | Historia | Pantalla | Prioridad |
|---|---|---|---|
| ONB-01 | Recorrido de bienvenida en 4 pasos con progreso | #bienvenida | High |
| ONB-02 | Paso 1: logo y color de la agencia con vista previa | #bienvenida (paso 1) | Medium |
| ONB-03 | Paso 2: crear la primera marca | #bienvenida (paso 2) | Medium |
| ONB-04 | Paso 3: conectar redes o enviar el enlace al cliente | #bienvenida (paso 3) | Medium |
| ONB-05 | Paso 4: invitar al equipo y al cliente | #bienvenida (paso 4) | Medium |

## USR · Usuarios, roles y permisos

Controlar quién entra y qué puede hacer cada persona en cada marca.

> Pantalla #usuarios con pestañas Equipo, Usuarios de clientes y Roles y permisos. 6 roles base (system_roles) y 21 permisos (permissions).

| Clave | Historia | Pantalla | Prioridad |
|---|---|---|---|
| USR-01 | Lista del equipo y de usuarios de clientes | #usuarios | High |
| USR-02 | Invitar y editar personas con rol y marcas | #usuarios (modal Invitar persona) | Highest |
| USR-03 | Matriz de roles y permisos y roles propios | #usuarios (Roles y permisos) | Medium |
| USR-04 | Autorización en la API por permiso y por marca | — | Highest |

## MAR · Marcas y clientes

Gestionar las marcas, que son la unidad de trabajo, cobro y reporte.

> Pantallas #marcas (tarjetas) y #resumen (tabla). Marca sin cliente = marca propia de la agencia.

| Clave | Historia | Pantalla | Prioridad |
|---|---|---|---|
| MAR-01 | Vista de marcas en tarjetas | #marcas | High |
| MAR-02 | Crear, editar y archivar marcas | #marcas (Agregar marca) | High |
| MAR-03 | Empresas cliente | #marcas | Medium |
| MAR-04 | Grupos de hashtags por marca | #publicar | Low |

## CON · Conexiones con redes y accesos

Conectar las cuentas de cada marca y mantenerlas activas.

> Gran parte ya está en el kit (ConnectionController, TokenVault, CheckTokenExpiryJob). Falta llevarlo a las pantallas del prototipo: #conexiones, #conectar, #accesos, #integraciones.

| Clave | Historia | Pantalla | Prioridad |
|---|---|---|---|
| CON-01 | Pantalla de conexiones por marca | #conexiones | Highest |
| CON-02 | Enlace para que el cliente conecte sus cuentas | #conexiones → #conectar | High |
| CON-03 | Bandeja de accesos por vencer | #accesos | High |
| CON-04 | Implementar los conectores reales por red | #integraciones | High |

## MET · Métricas, panel y alertas

Mostrar el rendimiento de todas las marcas con datos confiables.

> Sincronización cada 4 horas con recarga de los últimos 3 días por los retrasos de cada red. Pantallas #resumen, #marca, #glosario.

| Clave | Historia | Pantalla | Prioridad |
|---|---|---|---|
| MET-01 | Sincronización de métricas cada 4 horas | — | Highest |
| MET-02 | Resumen de la agencia con pendientes del día | #resumen | Highest |
| MET-03 | Panel de la marca | #marca | Highest |
| MET-04 | Mapa de calor de la mejor hora para publicar | #marca (Mejor hora para publicar) | Medium |
| MET-05 | Glosario de métricas y ayuda en cada indicador | #glosario | Medium |
| MET-06 | Alertas automáticas | #resumen (Alertas), #configuracion (Avisos y alertas) | High |

## PUB · Publicación y calendario

Crear, programar y seguir publicaciones en 6 redes.

> Pantallas #publicar, #calendario, panel lateral de detalle y #cola. La cola de reintentos y el despachador ya están en el kit.

| Clave | Historia | Pantalla | Prioridad |
|---|---|---|---|
| PUB-01 | Editor de publicaciones multired | #publicar | Highest |
| PUB-02 | Vista previa por red y dispositivo | #publicar (Vista previa) | High |
| PUB-03 | Opciones obligatorias de TikTok | #publicar (Opciones de TikTok) | High |
| PUB-04 | Calendario mes, semana y lista con arrastrar | #calendario | Highest |
| PUB-05 | Panel lateral con el detalle de la publicación | #calendario (clic en una publicación) | Highest |
| PUB-06 | Duplicar y cancelar con «Deshacer» | panel lateral | Medium |
| PUB-07 | Cola de publicación y reintentos (interfaz) | #cola | High |

## APR · Aprobaciones del cliente

Que el cliente apruebe o pida cambios de forma simple.

> Pantalla #portal-aprobar del portal del cliente y el bloque de aprobación del panel lateral.

| Clave | Historia | Pantalla | Prioridad |
|---|---|---|---|
| APR-01 | Aprobar publicaciones desde el portal | #portal-aprobar | Highest |
| APR-02 | Pedir cambios con motivo y comentario | #portal-aprobar (Pedir cambios) | High |
| APR-03 | Recordatorios y vencimiento de aprobaciones | panel lateral | High |

## MED · Biblioteca de medios

Guardar y reutilizar imágenes, videos y plantillas de cada marca.

> Pantalla #biblioteca. Almacenamiento compatible con S3 (proveedor por definir; MinIO en desarrollo).

| Clave | Historia | Pantalla | Prioridad |
|---|---|---|---|
| MED-01 | Subir archivos a la biblioteca | #biblioteca | High |
| MED-02 | Explorar, filtrar y buscar medios | #biblioteca | Medium |
| MED-03 | Detalle del archivo, usar, descargar y eliminar | #biblioteca (modal del archivo) | Medium |
| MED-04 | Importar diseños de Canva | #biblioteca (Importar de Canva) | Medium |

## INB · Bandeja de mensajes

Responder comentarios, mensajes y reseñas de todas las marcas en un solo lugar.

> Pantalla #bandeja. Es alcance nuevo respecto al MVP original: requiere ampliar schema.sql (hilos y mensajes) y pedir permisos adicionales a Meta (mensajes de páginas e Instagram) y Google (reseñas). Actualizar el backlog de trámites.

| Clave | Historia | Pantalla | Prioridad |
|---|---|---|---|
| INB-01 | Modelo de datos y sincronización de la bandeja | — | High |
| INB-02 | Lista de conversaciones con filtros | #bandeja | High |
| INB-03 | Responder, asignar y resolver | #bandeja (conversación) | High |
| INB-04 | Sugerencia de respuesta con IA | #bandeja (Sugerir respuesta con IA) | Medium |

## REP · Reportes e IA

Entregar reportes mensuales con marca de la agencia y análisis con IA.

> Pantallas #reportes (Programación, Plantillas, Envíos), #disenador, #ia, #consumo-ia, #portal-reportes y #portal-reporte. Incluye el diseñador de plantillas con bloques, la administración de destinatarios por la agencia y por el cliente, y el historial de envíos. AnalysisService y AiQuota ya están en el kit.

| Clave | Historia | Pantalla | Prioridad |
|---|---|---|---|
| REP-01 | Programación y envío de reportes | #reportes (pestaña Programación) | High |
| REP-02 | PDF del reporte con marca de la agencia | #reportes (Vista previa) | High |
| REP-03 | Análisis con IA y consumo | #ia, #consumo-ia | High |
| REP-04 | Plantillas de reporte | #reportes (pestaña Plantillas) | High |
| REP-05 | Diseñador de reportes con bloques para arrastrar | #disenador | High |
| REP-06 | Ajustes de cada bloque | #disenador (columna de ajustes) | Medium |
| REP-07 | Motor único para dibujar el reporte (pantalla, vista previa y PDF) | #disenador, #portal-reporte | High |
| REP-08 | Destinatarios de cada marca | #reportes (botón de destinatarios) | Highest |
| REP-09 | Mensaje del correo y forma de entrega | #reportes (destinatarios → Mensaje del correo) | High |
| REP-10 | Enviar ahora con nota de la agencia | #reportes (Enviar ahora) | High |
| REP-11 | Historial de envíos por destinatario y reenvío | #reportes (pestaña Envíos) | Medium |
| REP-12 | Reporte puntual por rango libre | #reportes (Reporte puntual) | Medium |
| REP-13 | Enlace para compartir el reporte | #reportes, #portal-reporte (Compartir) | Medium |
| REP-14 | El cliente ve el reporte en pantalla | #portal-reporte | High |
| REP-15 | El cliente administra quién recibe sus reportes | #portal-reportes (Quién los recibe) | High |

## ADS · Anuncios (Meta Ads y Google Ads)

Medir los anuncios en la etapa 1 y operarlos en la etapa 2.

> Pantallas #meta-ads y #google-ads. En etapa 1 son de solo lectura; la operación queda para la etapa 2.

| Clave | Historia | Pantalla | Prioridad |
|---|---|---|---|
| ADS-01 | Campañas en solo lectura | #marca (Campañas), #meta-ads, #google-ads | High |
| ADS-02 | Promocionar una publicación (etapa 2) | #meta-ads (Promocionar) | Low |
| ADS-03 | Palabras clave y negativas sugeridas (etapa 2) | #google-ads | Low |

## POR · Portal del cliente

Que el cliente vea sus resultados y apruebe desde cualquier dispositivo.

> Rol cliente: #portal, #portal-reportes, #portal-aprobar, #conectar, #glosario. En celular usa una barra inferior.

| Clave | Historia | Pantalla | Prioridad |
|---|---|---|---|
| POR-01 | Resumen del cliente | #portal | Highest |
| POR-02 | Reportes del cliente | #portal-reportes | Medium |
| POR-03 | Portal en el celular con barra inferior | #portal (390 px) | High |

## CFG · Configuración y marca blanca

Que la agencia ponga su marca en el portal, los reportes y los correos.

> Pantalla #configuracion: Datos de la agencia, Marca blanca, Avisos y alertas. Dominio propio y remitente: plan Pro.

| Clave | Historia | Pantalla | Prioridad |
|---|---|---|---|
| CFG-01 | Datos de la agencia | #configuracion (Datos de la agencia) | Medium |
| CFG-02 | Logo, color y nombre visible con vista previa | #configuracion (Marca blanca) | High |
| CFG-03 | Dominio propio y correo de la agencia (plan Pro) | #configuracion (Dominio propio y correo) | Medium |
| CFG-04 | Reglas de alertas de la agencia | #configuracion (Avisos y alertas) | Medium |

## FAC · Planes y facturación

Cobrar la suscripción, aplicar límites de plan y emitir comprobantes.

> Pantalla #facturacion. Precios: Inicial S/ 99 (3 marcas, 2 usuarios), Agencia S/ 299 (10, 5), Pro S/ 599 (25, ilimitados, marca blanca); marca adicional S/ 20; precios sin IGV. Decisiones abiertas: pasarela de pago y proveedor de facturación electrónica (OSE/PSE).

| Clave | Historia | Pantalla | Prioridad |
|---|---|---|---|
| FAC-01 | Plan actual y uso del mes | #facturacion | High |
| FAC-02 | Aplicar los límites del plan en todo el sistema | — | Highest |
| FAC-03 | Cambiar de plan y agregar marcas adicionales | #facturacion (Cambia de plan) | High |
| FAC-04 | Cobro recurrente y método de pago | #facturacion (Método de pago) | High |
| FAC-05 | Comprobantes electrónicos (SUNAT) | #facturacion (Comprobantes) | High |
| FAC-06 | Cancelar la suscripción | #facturacion (Cancelar suscripción) | Medium |

## NOT · Notificaciones, búsqueda y perfil

Herramientas transversales para moverse rápido y estar al tanto.

> Campana de la barra superior, búsqueda global con Ctrl+K y #perfil.

| Clave | Historia | Pantalla | Prioridad |
|---|---|---|---|
| NOT-01 | Centro de notificaciones | campana de la barra superior | High |
| NOT-02 | Avisos por correo según preferencias | #perfil (Avisos) | Medium |
| NOT-03 | Búsqueda global | barra superior (Ctrl+K) | Medium |
| NOT-04 | Mi perfil | #perfil | Medium |

## OPE · Consola del operador de Plannio

Que GRUPO DE SOLUCIONES CREATIVAS administre las agencias y las integraciones.

> Rol operador: #agencias e #integraciones. Usa el rol de base plannio_platform; no ve contenido ni métricas de las agencias.

| Clave | Historia | Pantalla | Prioridad |
|---|---|---|---|
| OPE-01 | Lista de agencias con plan, uso y pagos | #agencias | Medium |
| OPE-02 | Suspender y reactivar agencias | #agencias (Ver) | Medium |
| OPE-03 | Panel de integraciones y trámites (completar) | #integraciones | High |

## CRE · Crecimiento y competencia

Dar a las agencias herramientas para ganar clientes: competidores, SmartLinks, hashtags, campañas y preguntas a la IA.

> Funciones que tiene Metricool y que se agregaron el 01-11-2026. Pantallas #competidores, #smartlinks, #hashtags, #campanas y el panel «Preguntar a la IA». Requieren tablas nuevas y, en algunos casos, permisos adicionales en los trámites con cada red.

| Clave | Historia | Pantalla | Prioridad |
|---|---|---|---|
| CRE-01 | Competidores: agregar y comparar cuentas | #competidores | High |
| CRE-02 | Mejores publicaciones de la competencia | #competidores (Lo que mejor les funcionó) | Medium |
| CRE-03 | SmartLinks: página de enlaces para la biografía | #smartlinks | High |
| CRE-04 | Estadísticas de SmartLinks | #smartlinks (indicadores) | Medium |
| CRE-05 | Seguimiento de hashtags | #hashtags | Medium |
| CRE-06 | Campañas: resultados agrupados de varias redes | #campanas | Medium |
| CRE-07 | Preguntar a la IA sobre los datos | botón «Preguntar a la IA» en #resumen, #marca, #competidores, #campanas y #hashtags | High |

## EQP · Trabajo en equipo y productividad

Que el equipo de la agencia se organice y publique más rápido.

> Pantalla #tareas, revisores externos y duplicar a otras marcas en el panel lateral, importación CSV en #calendario, importar de Google Drive y Adobe Express en #biblioteca, hilos y etiqueta de IA en #publicar.

| Clave | Historia | Pantalla | Prioridad |
|---|---|---|---|
| EQP-01 | Tablero de tareas del equipo | #tareas | High |
| EQP-02 | Contador de mis tareas y avisos de vencimiento | menú lateral (Tareas) | Low |
| EQP-03 | Revisores externos que solo comentan | panel lateral de la publicación (Revisores externos) | Medium |
| EQP-04 | Programación masiva desde Excel o CSV | #calendario (Importar CSV) | Medium |
| EQP-05 | Duplicar una publicación a otras marcas | panel lateral (A otras marcas) | Low |
| EQP-06 | Importar desde Google Drive y Adobe Express | #biblioteca (Importar de…) | Low |
| EQP-07 | Hilos y etiqueta de contenido generado con IA | #publicar (Opciones adicionales) | Low |

## EXT · Más redes, datos y celular

Ampliar las redes, abrir los datos a otras herramientas y llevar Plannio al celular.

> Nuevas redes en #conexiones (X, Threads, Pinterest, Bluesky, Twitch), conectores de datos en #configuracion (Looker Studio y exportación) y aplicación instalable.

| Clave | Historia | Pantalla | Prioridad |
|---|---|---|---|
| EXT-01 | Conectar X, Threads, Pinterest, Bluesky y Twitch | #conexiones (Más redes) | Low |
| EXT-02 | Conector de Looker Studio | #configuracion (Conectores de datos) | Low |
| EXT-03 | Exportar datos a Excel y CSV | #configuracion (Exportar datos) | Low |
| EXT-04 | Aplicación instalable con avisos en el celular | #perfil (Plannio en tu celular), aviso en el portal móvil | Medium |

## WEB · Sitio público plannio.pe y venta en línea

Vender Plannio en línea en plannio.pe: página de inicio, precios, compra, demostración, contacto y cumplimiento legal en Perú.

> Pantallas #inicio, #precios, #comprar, #legal-*, #libro-reclamaciones y #bienvenida del prototipo v16. Dominios: plannio.pe (sitio de venta), app.plannio.pe (aplicación y retornos de OAuth), <agencia>.plannio.pe (portal del cliente), plannio.pe/l/<marca> (SmartLinks) y blog.plannio.pe (WordPress, fuera de este repositorio). Todo el contenido editable sale de la tabla site_content que administra la consola (épica PLA). Decisiones abiertas: pasarela de pago y proveedor de facturación electrónica.

| Clave | Historia | Pantalla | Prioridad |
|---|---|---|---|
| WEB-01 | Dominios plannio.pe y certificados | Todas (dominio) | Highest |
| WEB-02 | Página de inicio de venta | #inicio | Highest |
| WEB-03 | Sección de módulos con vista por módulo | #inicio (Módulos) | High |
| WEB-04 | Videos de presentación | #inicio (Videos) | Medium |
| WEB-05 | Formulario de demostración y contacto | #inicio (Demostración) | High |
| WEB-06 | Botón flotante de WhatsApp | Todas las páginas públicas | Medium |
| WEB-07 | Testimonios reales | #inicio (Testimonios) | Medium |
| WEB-08 | Otros productos de la empresa | #inicio (Otros productos) | Low |
| WEB-09 | Blog en WordPress enlazado | #inicio (Blog), menú y pie | Medium |
| WEB-10 | Logo del sitio editable | #pagina-publica (Portada y logo) | Medium |
| WEB-11 | Página de precios y comparación de planes | #precios | Highest |
| WEB-12 | Compra en línea en 3 pasos | #comprar y #bienvenida | Highest |
| WEB-13 | Documentos legales con versiones | #legal-terminos, #legal-privacidad, #legal-cookies, #legal-reembolsos, #legal-uso-aceptable, #legal-tratamiento-datos, #legal-eliminar-datos | High |
| WEB-14 | Aviso y preferencias de cookies | Todas las páginas públicas (aviso inferior) | High |
| WEB-15 | Libro de Reclamaciones virtual | #libro-reclamaciones | Highest |

## PLA · Consola de la plataforma: roles, venta y atención

Que el equipo de Grupo de Soluciones Creativas administre planes, cupones, la página pública, solicitudes y reclamaciones con roles separados.

> Pantallas del rol Operador en el prototipo v16: #agencias, #reclamaciones, #integraciones, #planes, #cupones, #pagina-publica, #solicitudes, #equipo-plataforma. Usa el rol de base de datos plannio_platform. Roles: Superadministrador (todo, para cuando una sola persona lleva la plataforma), Soporte, Finanzas, Comercial, Integraciones técnicas y Auditor (solo lectura).

| Clave | Historia | Pantalla | Prioridad |
|---|---|---|---|
| PLA-01 | Roles del personal de la plataforma | #equipo-plataforma | Highest |
| PLA-02 | Administrar planes y precios | #planes | High |
| PLA-03 | Cupones de descuento | #cupones | Medium |
| PLA-04 | Editor de la página de inicio (todo administrable) | #pagina-publica | High |
| PLA-05 | Solicitudes capturadas y su envío al CRM | #solicitudes | Medium |
| PLA-06 | Gestión del Libro de Reclamaciones | #reclamaciones | High |

## CMS · Sitio administrable, SEO y SEO para IA

Que el equipo comercial cree páginas, cuide el SEO y controle cómo aparece Plannio en Google y en asistentes de IA, sin programar.

> Pantallas del prototipo v16: #paginas, #pagina-editor, #seo, #blog-config y las páginas públicas #p-<dirección>. La referencia visual es solo el prototipo v16 (sin afirmaciones no comprobables como «líder» o «certificado»). Todas las tablas de esta épica son de plataforma (sin tenant_id) y solo se escriben con el rol plannio_platform.

| Clave | Historia | Pantalla | Prioridad |
|---|---|---|---|
| CMS-01 | Diseño del sitio público según el prototipo v16 | #inicio, #precios, #comprar, legales, #libro-reclamaciones | Highest |
| CMS-02 | Páginas con bloques | #paginas y #pagina-editor | High |
| CMS-03 | SEO por página y general | #seo (General, Por página) y panel SEO del editor | High |
| CMS-04 | Mapa del sitio y robots.txt automáticos | #seo (Mapa del sitio y robots) | High |
| CMS-05 | SEO para IA: robots, llms.txt y resumen | #seo (SEO para IA) | Medium |
| CMS-06 | Datos estructurados (JSON-LD) | #seo (Datos estructurados) | Medium |
| CMS-07 | Blog de WordPress con filtro de contenido | #blog-config y sección Blog de #inicio | Medium |
| CMS-08 | Políticas de la empresa con versiones | #politicas | High |
| CMS-09 | Casos de éxito (sección oculta hasta activarla) | #pagina-publica (Casos de éxito, Secciones visibles) y sección Casos de éxito de #inicio | Low |
| CMS-10 | Métricas básicas del sitio | #metricas | Medium |
| CMS-11 | Ventana de salida (exit-intent) | #salida y ventana sobre las páginas públicas | Medium |
| CMS-12 | Chatbot con IA en el sitio | Botón «¿Te ayudo?» en todas las páginas públicas y #chatbot | High |

## MKT · Agenda de demos, secuencias y boletines

Convertir visitantes en clientes con citas reales, mensajes automáticos por correo, WhatsApp y SMS, y boletines.

> Solo para el superadmin y el personal de la plataforma (no para las agencias). Pantallas del prototipo v16: #agenda, #secuencias, #secuencia, #plantillas, #boletines, públicas #demo-confirmada, #boletin-confirmado, #preferencias-correo. Los envíos usan la épica MSG.

| Clave | Historia | Pantalla | Prioridad |
|---|---|---|---|
| MKT-01 | Agenda de demostraciones propia | #agenda (Calendario, Horarios y reglas) | Highest |
| MKT-02 | Reserva de demo con horarios reales | #inicio (Demostración) y #demo-confirmada | Highest |
| MKT-03 | Sincronización con Google Calendar y Meet | #agenda (Google Calendar) | High |
| MKT-04 | Editor visual de secuencias | #secuencias y #secuencia | Highest |
| MKT-05 | Plantillas de correo, WhatsApp y SMS | #plantillas | High |
| MKT-06 | Suscriptores con doble confirmación | Pie de páginas públicas, #boletin-confirmado, #preferencias-correo, #boletines (Suscriptores, Formulario) | High |
| MKT-07 | Boletines y listas | #boletines (Listas y segmentos, Boletines) | Medium |

## MSG · Correo, WhatsApp y SMS de la plataforma

Enviar los mensajes de la plataforma por el proveedor que elija GRUPO DE SOLUCIONES CREATIVAS, con buena entrega y registro.

> Pantalla #mensajeria del prototipo v16. Es el correo de la plataforma (ventas, demos, secuencias y boletines). Los correos de las agencias a sus clientes siguen por FUN-08 (Elastic Email multiagencia). Todo pasa por interfaces: MailProvider, WhatsAppProvider y SmsProvider.

| Clave | Historia | Pantalla | Prioridad |
|---|---|---|---|
| MSG-01 | Proveedor de correo intercambiable | #mensajeria (Correo) | Highest |
| MSG-02 | Dominio de envío y eventos del proveedor | #mensajeria (Correo) | High |
| MSG-03 | WhatsApp Business Cloud API | #mensajeria (WhatsApp) | High |
| MSG-04 | SMS de respaldo | #mensajeria (SMS) | Medium |
| MSG-05 | Avisos internos y registro de envíos | #mensajeria (Avisos internos, Registro de envíos) | Medium |

## CRM · Conexión con el CRM

Que cada interesado capturado en plannio.pe llegue al CRM de la empresa, donde se hace el seguimiento comercial.

> Decisión del 01-11-2026: el seguimiento de interesados lo hace el CRM que GRUPO DE SOLUCIONES CREATIVAS está construyendo. Plannio solo captura (formularios, chatbot, boletín, compras), agenda demos y envía eventos. Pantallas: #crm y #solicitudes del prototipo v16. Coordinar con el equipo del CRM el contrato de la API (campos y eventos).

| Clave | Historia | Pantalla | Prioridad |
|---|---|---|---|
| CRM-01 | Envío de eventos al CRM | #crm | Highest |
| CRM-02 | Clientes cerrados desde el CRM | #crm (Recibir del CRM) y #metricas (embudo) | Medium |

## CAL · Calidad, accesibilidad y estados

Que el producto se sienta profesional en cada momento.

> Basado en la auditoría del prototipo: estados vacío/carga/error, accesibilidad WCAG 2.2 AA y celular.

| Clave | Historia | Pantalla | Prioridad |
|---|---|---|---|
| CAL-01 | Estados vacío, carga y error en cada módulo | todas | High |
| CAL-02 | Páginas 404 y sin permiso | #no-encontrado, #sin-permiso | Medium |
| CAL-03 | Accesibilidad WCAG 2.2 AA en todas las pantallas | todas | High |
| CAL-04 | Diseño adaptable a celular y tableta | todas (390 px, 768 px) | Medium |

## SEG · Seguridad y cumplimiento

Proteger los datos de las agencias y sus clientes según la Ley 29733.

> Plannio es titular de los datos de sus usuarios y encargado de los datos que las agencias conectan (Ley 29733, DS 016-2024-JUS).

| Clave | Historia | Pantalla | Prioridad |
|---|---|---|---|
| SEG-01 | Auditoría de acciones de negocio | — | Medium |
| SEG-02 | Eliminación de datos y desconexión de redes | /eliminar-datos | High |
| SEG-03 | Protección de la API y copias de seguridad | — | Medium |

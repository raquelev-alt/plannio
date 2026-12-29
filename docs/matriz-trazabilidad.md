# Matriz de trazabilidad · resumen

Generada por `scripts/generar-matriz.py` desde el backlog oficial. El detalle por historia (pantalla v16, API, tablas, pruebas y nota) está en
`docs/matriz-trazabilidad.csv` (166 historias) y `docs/matriz-tramites.csv` (67 trámites).

## Cómo leer los estados

| Estado | Significa |
|---|---|
| Probado | Los criterios de aceptación de la historia están cubiertos por pruebas automáticas que pasan. |
| Implementado | Funciona de punta a punta, pero algún criterio no tiene prueba automática o difiere en un detalle (ver nota). |
| En desarrollo | Hay una parte hecha; faltan criterios de la historia. |
| Bloqueado por empresa/API | Depende de un trámite, una credencial o una decisión pendiente. |
| Pendiente | Sin implementar. |

## Historias de desarrollo (166)

| Estado | Historias | % |
|---|---:|---:|
| Probado | 31 | 18.7 % |
| Implementado | 36 | 21.7 % |
| En desarrollo | 47 | 28.3 % |
| Bloqueado por empresa/API | 27 | 16.3 % |
| Pendiente | 25 | 15.1 % |

Criterios de aceptación del backlog: **221**. En historias con estado «Probado»: **42** (19.0 %).
Este es el único porcentaje que se puede afirmar con evidencia; no equivale a un avance global del producto.

## Por épica

| Épica | Probado | Implementado | En desarrollo | Bloqueado por empresa/API | Pendiente | Total |
|---|---:|---:|---:|---:|---:|---:|
| Fundaciones técnicas | 0 | 5 | 3 | 0 | 1 | 9 |
| Acceso y cuentas | 3 | 2 | 1 | 0 | 0 | 6 |
| Bienvenida guiada | 0 | 0 | 5 | 0 | 0 | 5 |
| Usuarios, roles y permisos | 2 | 1 | 1 | 0 | 0 | 4 |
| Marcas y clientes | 0 | 0 | 4 | 0 | 0 | 4 |
| Conexiones con redes y accesos | 0 | 3 | 0 | 1 | 0 | 4 |
| Métricas, panel y alertas | 0 | 1 | 4 | 1 | 0 | 6 |
| Publicación y calendario | 6 | 1 | 0 | 0 | 0 | 7 |
| Aprobaciones del cliente | 1 | 1 | 1 | 0 | 0 | 3 |
| Biblioteca de medios | 0 | 1 | 2 | 1 | 0 | 4 |
| Bandeja de mensajes | 0 | 2 | 0 | 2 | 0 | 4 |
| Reportes e IA | 0 | 1 | 2 | 0 | 12 | 15 |
| Anuncios (Meta Ads y Google Ads) | 0 | 0 | 0 | 3 | 0 | 3 |
| Portal del cliente | 1 | 0 | 2 | 0 | 0 | 3 |
| Configuración y marca blanca | 0 | 1 | 2 | 1 | 0 | 4 |
| Planes y facturación | 1 | 0 | 1 | 4 | 0 | 6 |
| Notificaciones, búsqueda y perfil | 0 | 2 | 1 | 0 | 1 | 4 |
| Consola del operador de Plannio | 2 | 1 | 0 | 0 | 0 | 3 |
| Crecimiento y competencia | 2 | 2 | 1 | 2 | 0 | 7 |
| Trabajo en equipo y productividad | 2 | 0 | 3 | 1 | 1 | 7 |
| Más redes, datos y celular | 0 | 0 | 0 | 1 | 3 | 4 |
| Sitio público plannio.pe y venta en línea | 5 | 4 | 2 | 3 | 1 | 15 |
| Consola de la plataforma: roles, venta y atención | 1 | 4 | 1 | 0 | 0 | 6 |
| Sitio administrable, SEO y SEO para IA | 3 | 0 | 6 | 1 | 2 | 12 |
| Agenda de demos, secuencias y boletines | 0 | 2 | 1 | 1 | 3 | 7 |
| Correo, WhatsApp y SMS de la plataforma | 0 | 0 | 1 | 3 | 1 | 5 |
| Conexión con el CRM | 0 | 0 | 0 | 2 | 0 | 2 |
| Calidad, accesibilidad y estados | 2 | 1 | 1 | 0 | 0 | 4 |
| Seguridad y cumplimiento | 0 | 1 | 2 | 0 | 0 | 3 |

## Trámites (67)

| Estado | Tareas |
|---|---:|
| Bloqueado por empresa/API | 66 |
| En desarrollo | 1 |

## Historias por estado

### Probado (31)

- **ACC-01** Inicio de sesión con correo y contraseña
- **ACC-02** Verificación en dos pasos al ingresar
- **ACC-05** Confirmación del correo y aceptación de invitaciones
- **USR-01** Lista del equipo y de usuarios de clientes
- **USR-02** Invitar y editar personas con rol y marcas — El límite del plan responde con mensaje (no con un modal propio).
- **PUB-01** Editor de publicaciones multired — Contador en rojo y bloqueo por red; envío a aprobación con aviso al cliente. Canva queda pendiente de credenciales (MED-04).
- **PUB-02** Vista previa por red y dispositivo — Móvil y escritorio por red, con el corte «… más» de cada una y el botón de Google Business. Son representaciones de Plannio, no la vista oficial de cada red.
- **PUB-03** Opciones obligatorias de TikTok
- **PUB-04** Calendario mes, semana y lista con arrastrar — Mes, semana, día y lista; filtros por marca, cliente, red, campaña y estado; se actualiza sola cada 30 segundos.
- **PUB-05** Panel lateral con el detalle de la publicación — Historial, recordatorio y resultados. Las métricas son DEMO hasta conectar las redes (MET-01).
- **PUB-06** Duplicar y cancelar con «Deshacer» — «Deshacer» devuelve el estado que tenía antes.
- **APR-02** Pedir cambios con motivo y comentario
- **POR-03** Portal en el celular con barra inferior — Barra inferior fija en 390 px, sin desplazamiento horizontal.
- **FAC-02** Aplicar los límites del plan en todo el sistema
- **OPE-02** Suspender y reactivar agencias
- **OPE-03** Panel de integraciones y trámites (completar)
- **CRE-03** SmartLinks: página de enlaces para la biografía
- **CRE-04** Estadísticas de SmartLinks — Visitas, visitantes y clics por botón.
- **EQP-04** Programación masiva desde Excel o CSV — CSV de hasta 200 filas. Un archivo .xlsx se guarda antes como CSV desde Excel.
- **EQP-05** Duplicar una publicación a otras marcas — Copia solo las redes que la marca destino tiene conectadas.
- **WEB-03** Sección de módulos con vista por módulo
- **WEB-05** Formulario de demostración y contacto
- **WEB-07** Testimonios reales — Sin testimonios cargados: la sección no existe.
- **WEB-11** Página de precios y comparación de planes — S/ 99, S/ 299 y S/ 599; marca adicional S/ 20.
- **WEB-15** Libro de Reclamaciones virtual
- **PLA-01** Roles del personal de la plataforma — Las cuentas demo quedan exentas de la verificación en dos pasos obligatoria.
- **CMS-01** Diseño del sitio público según el prototipo v16
- **CMS-05** SEO para IA: robots, llms.txt y resumen
- **CMS-06** Datos estructurados (JSON-LD)
- **CAL-03** Accesibilidad WCAG 2.2 AA en todas las pantallas — axe-core sin violaciones serias o críticas en las pantallas probadas.
- **CAL-04** Diseño adaptable a celular y tableta — 390, 768 y 1440 px.

### Implementado (36)

- **FUN-01** Crear el monorepositorio con API Laravel y aplicación Next.js — Monorepositorio api/ + web/. Docker Compose probado con PostgreSQL, Redis, MinIO, colas y web. La imagen oficial de la API no se pudo construir en el entorno de desarrollo (red bloqueada): se probó con una equivalente.
- **FUN-03** Middleware de agencia (RLS) en cada petición y en cada job — 404 entre agencias y contexto obligatorio probados. La resolución por subdominio está implementada sin prueba automática.
- **FUN-04** Autenticación de la API y sesión de la web — 5 intentos en 15 min probado. El regreso a la ruta pedida funciona pero no tiene prueba.
- **FUN-05** Sistema de diseño en código (tokens y componentes base) — Tokens y componentes del prototipo v16. axe sin violaciones serias en las pantallas probadas.
- **FUN-06** Formatos de Perú: números, moneda, fechas y zona horaria — Formatos es-PE y zona America/Lima. Sin pruebas unitarias propias.
- **ACC-03** Recuperar y restablecer la contraseña — API probada. Las pantallas no tienen prueba E2E; falta el botón «pedir otro enlace» en el aviso de vencimiento.
- **ACC-06** Cerrar sesión y administrar sesiones abiertas — Falta la confirmación previa al cerrar sesión.
- **USR-04** Autorización en la API por permiso y por marca — CONFLICTO: la historia pide 403 al diseñador que publica, pero el esquema le da «content.schedule». Manda el esquema: recibe 403 solo en marcas no asignadas. Ver decisión DA-13.
- **CON-01** Pantalla de conexiones por marca — OAuth oficial con state, PKCE donde aplica, elección de cuentas y tokens cifrados. Sin verificar contra las redes: faltan credenciales.
- **CON-02** Enlace para que el cliente conecte sus cuentas — El cliente abre su enlace y conecta. Sin verificar contra las redes.
- **CON-03** Bandeja de accesos por vencer
- **MET-06** Alertas automáticas — Alcance, costo por resultado, conexiones, publicación destacada y fechas comerciales. Faltan gasto en palabras clave y Search Console.
- **PUB-07** Cola de publicación y reintentos (interfaz) — Reintentos 1, 3, 9, 27 y 81 min, máximo 5.
- **APR-01** Aprobar publicaciones desde el portal — El contador del menú se actualiza al recargar, no al instante.
- **MED-01** Subir archivos a la biblioteca — JPG, PNG, WEBP, MP4, MOV y WEBM con contenido verificado, miniatura y duración.
- **INB-02** Lista de conversaciones con filtros
- **INB-03** Responder, asignar y resolver — La respuesta se guarda solo cuando la red la confirma. Sin verificar contra las redes.
- **REP-03** Análisis con IA y consumo — Claude u OpenAI por API, en cola, con uso y límites. Sin verificar con una clave real.
- **CFG-01** Datos de la agencia
- **NOT-01** Centro de notificaciones
- **NOT-03** Búsqueda global — Marcas y publicaciones. Las campañas dependen de CRE-06.
- **OPE-01** Lista de agencias con plan, uso y pagos — Sin ingreso mensual ni pagos vencidos: dependen de la facturación.
- **CRE-01** Competidores: agregar y comparar cuentas — Cifras propias registradas a mano o, en Instagram, por la API oficial (requiere credenciales). No se extraen datos por otros medios.
- **CRE-05** Seguimiento de hashtags — Uso y resultados de los hashtags propios. Sin tendencias externas: ninguna API oficial contratada las entrega.
- **WEB-02** Página de inicio de venta — Portada del prototipo v16. Sin desplazamiento en 390 px (probado). Los bloques sin contenido real no se muestran.
- **WEB-06** Botón flotante de WhatsApp — Solo aparece con un número real y activo. El número oficial es una decisión abierta.
- **WEB-08** Otros productos de la empresa — Oculto hasta que la empresa cargue productos reales.
- **WEB-14** Aviso y preferencias de cookies — No se carga ningún script de medición de terceros.
- **PLA-02** Administrar planes y precios — El efecto en renovaciones depende de la facturación (bloqueada).
- **PLA-03** Cupones de descuento — El canje real depende del pago.
- **PLA-05** Solicitudes capturadas y su envío al CRM — Sin estados comerciales: solo el estado del envío al CRM.
- **PLA-06** Gestión del Libro de Reclamaciones — Plazo en rojo solo cuando ya venció (falta el aviso a 2 días).
- **MKT-02** Reserva de demo con horarios reales — Sin doble reserva (probado). Falta cancelar o reprogramar desde la confirmación.
- **MKT-06** Suscriptores con doble confirmación — Doble confirmación y prueba del consentimiento.
- **CAL-01** Estados vacío, carga y error en cada módulo — Carga, vacío y error con «Reintentar» en todas las pantallas hechas.
- **SEG-01** Auditoría de acciones de negocio

### En desarrollo (47)

- **FUN-02** Integración continua con pruebas, análisis y accesibilidad — Flujo de CI escrito; no se ha ejecutado en GitHub.
- **FUN-07** Despliegue en VPS listo para migrar a la nube — Contenedores probados en local. Despliegue en VPS con dominio y certificado sin ejecutar.
- **FUN-08** Correo transaccional multiagencia con Elastic Email — Proveedor de correo abstraído. Falta Elastic Email real, id de mensaje por agencia, rebotes y bajas.
- **ACC-04** Registro de una agencia nueva en 3 pasos — Registro en 3 pasos funcionando. Faltan el RUC y la dirección (slug) elegidos por la persona, con sus mensajes.
- **ONB-01** Recorrido de bienvenida en 4 pasos con progreso — Recorrido de 4 pasos con progreso guardado; falta la tarjeta del resumen y el control de pasos omitidos.
- **ONB-02** Paso 1: logo y color de la agencia con vista previa — Color y nombre con vista previa; falta subir el logo.
- **ONB-03** Paso 2: crear la primera marca — Enlaza a la pantalla de marcas.
- **ONB-04** Paso 3: conectar redes o enviar el enlace al cliente — Enlaza a Conexiones.
- **ONB-05** Paso 4: invitar al equipo y al cliente — Enlaza a Usuarios.
- **USR-03** Matriz de roles y permisos y roles propios — Matriz de roles y permisos visible. Faltan los roles propios.
- **MAR-01** Vista de marcas en tarjetas — Tarjetas con estado y conteos. Falta el estado «Atención» por alerta crítica y la tendencia.
- **MAR-02** Crear, editar y archivar marcas — Crear y archivar con «Deshacer». Editar desde la pantalla, con aviso si otra persona la cambió antes. Vista de archivadas.
- **MAR-03** Empresas cliente — Pestaña «Clientes» en Marcas: crear, editar y eliminar.
- **MAR-04** Grupos de hashtags por marca — Se crean y se usan desde el editor. Falta editarlos y borrarlos en pantalla.
- **MET-02** Resumen de la agencia con pendientes del día — Pendientes del día e indicadores. Periodo de 7, 14, 30 o 90 días con comparación. Falta el filtro del calendario.
- **MET-03** Panel de la marca — Indicadores, serie diaria y desglose por red. Incluye las publicaciones con mejor resultado. Falta el filtro por red.
- **MET-04** Mapa de calor de la mejor hora para publicar — El editor propone el mejor horario con datos DEMO. Falta el mapa de calor en la pantalla de la marca.
- **MET-05** Glosario de métricas y ayuda en cada indicador — Glosario completo. Falta el «?» en cada indicador.
- **APR-03** Recordatorios y vencimiento de aprobaciones — Recordatorio manual hecho y probado. Faltan el recordatorio automático de 24 h y el aviso cuando llega la hora sin aprobación.
- **MED-02** Explorar, filtrar y buscar medios — Filtro por marca y tipo, y búsqueda por nombre.
- **MED-03** Detalle del archivo, usar, descargar y eliminar — Detalle con sus usos, descarga, «Crear publicación» y eliminar con «Deshacer»; no se elimina si está en uso.
- **REP-01** Programación y envío de reportes — Reporte del periodo en pantalla y para imprimir o guardar en PDF desde el navegador. Faltan los reportes guardados, su programación y el envío.
- **REP-14** El cliente ve el reporte en pantalla — El cliente ve sus resultados en pantalla. Faltan los reportes enviados por la agencia.
- **POR-01** Resumen del cliente — El cliente solo ve sus marcas (probado), con lo que espera su respuesta y sus próximas publicaciones. Falta el selector de marca.
- **POR-02** Reportes del cliente — Resultados del periodo en pantalla y para imprimir. Faltan los reportes enviados por la agencia (REP).
- **CFG-02** Logo, color y nombre visible con vista previa — Color y nombre con vista previa. Falta el logo y aplicar el color en el portal.
- **CFG-04** Reglas de alertas de la agencia — Se activan o apagan. No hay motor de alertas (MET-06).
- **FAC-01** Plan actual y uso del mes — Plan y uso del mes. Falta el medidor en ámbar.
- **NOT-04** Mi perfil — Datos, contraseña, dos pasos y sesiones. Falta el cambio de correo con confirmación.
- **CRE-06** Campañas: resultados agrupados de varias redes — Las campañas se crean desde el editor y filtran el calendario. Pantalla con avance, edición y estado. Faltan sus resultados agrupados.
- **EQP-01** Tablero de tareas del equipo — Tablero con arrastrar y «Mis tareas». Crear, editar, asignar y eliminar. Falta «Deshacer» al mover.
- **EQP-02** Contador de mis tareas y avisos de vencimiento — Contador de mis tareas. Falta el aviso diario de vencimiento.
- **EQP-07** Hilos y etiqueta de contenido generado con IA — Etiqueta de IA guardada y visible. Faltan los hilos.
- **WEB-04** Videos de presentación — La sección aparece cuando la empresa cargue direcciones reales de video. Falta el reproductor.
- **WEB-13** Documentos legales con versiones — Documentos versionados y congelados al publicar. Falta exigir la nueva aceptación al ingresar. Textos: borradores.
- **PLA-04** Editor de la página de inicio (todo administrable) — Franja, WhatsApp, preguntas frecuentes y datos de la empresa, con versiones. Faltan textos de secciones, imágenes, logo y videos.
- **CMS-02** Páginas con bloques — API y página pública (/p/<dirección>). Faltan el editor visual y las redirecciones 301.
- **CMS-04** Mapa del sitio y robots.txt automáticos — Automáticos. Los robots de IA se controlan por variable de entorno, no desde la consola.
- **CMS-08** Políticas de la empresa con versiones — Versiones con congelado. Falta el editor en pantalla y la nueva aceptación.
- **CMS-10** Métricas básicas del sitio — Contador propio. GA4 espera el identificador de la empresa.
- **CMS-11** Ventana de salida (exit-intent) — Componente listo, pero la oferta por defecto es una guía en PDF que no existe: no se muestra.
- **CMS-12** Chatbot con IA en el sitio — Responde solo con preguntas frecuentes y planes; si no sabe, deriva. Faltan WhatsApp, agendar desde el chat y los ajustes.
- **MKT-01** Agenda de demostraciones propia — Asesores, citas y estados. Faltan los bloqueos en pantalla y las secuencias.
- **MSG-01** Proveedor de correo intercambiable — Interfaz y envío por el «mailer» configurado. Faltan los adaptadores propios y el panel.
- **CAL-02** Páginas 404 y sin permiso — 404 y sin permiso. Falta «Pedir acceso».
- **SEG-02** Eliminación de datos y desconexión de redes — Al desconectar se borran las credenciales. Falta la respuesta a la solicitud de eliminación de Meta.
- **SEG-03** Protección de la API y copias de seguridad — Límites, cabeceras y CORS. Faltan las copias de seguridad y su prueba de restauración.

### Bloqueado por empresa/API (27)

- **CON-04** Implementar los conectores reales por red — Conectores reales escritos según la documentación oficial y probados con respuestas documentadas. La verificación real espera credenciales y trámites (TRA-META, TRA-GOO, TRA-TTK, TRA-LIN).
- **MET-01** Sincronización de métricas cada 4 horas — Implementado. Sin verificar contra las redes: faltan credenciales.
- **MED-04** Importar diseños de Canva — Requiere la integración de Canva aprobada (TRA-CAN).
- **INB-01** Modelo de datos y sincronización de la bandeja — Comentarios de Facebook, Instagram y YouTube y reseñas de Google Business. Sin verificar contra las redes. Mensajes directos sin implementar.
- **INB-04** Sugerencia de respuesta con IA — Requiere IA real (decisión abierta).
- **ADS-01** Campañas en solo lectura — Implementado, con crear en pausa, activar, pausar y presupuesto. Sin verificar: faltan credenciales y permisos.
- **ADS-02** Promocionar una publicación (etapa 2) — Etapa 2.
- **ADS-03** Palabras clave y negativas sugeridas (etapa 2) — Etapa 2.
- **CFG-03** Dominio propio y correo de la agencia (plan Pro) — Dominio propio y correo de la agencia: requiere DNS y dominio de envío (TRA-DOM).
- **FAC-03** Cambiar de plan y agregar marcas adicionales — Pasarela de pago sin definir.
- **FAC-04** Cobro recurrente y método de pago — Pasarela de pago sin definir.
- **FAC-05** Comprobantes electrónicos (SUNAT) — Proveedor OSE/PSE sin definir.
- **FAC-06** Cancelar la suscripción — Depende de FAC-04.
- **CRE-02** Mejores publicaciones de la competencia — Depende de CRE-01.
- **CRE-07** Preguntar a la IA sobre los datos — Límites de preguntas a la IA sin definir; requiere IA real.
- **EQP-06** Importar desde Google Drive y Adobe Express — Requiere las integraciones de Google Drive y Adobe Express.
- **EXT-01** Conectar X, Threads, Pinterest, Bluesky y Twitch — Etapa 3. El plan de pago de la API de X es una decisión abierta.
- **WEB-01** Dominios plannio.pe y certificados — Dominios y certificados: trámite TRA-DOM.
- **WEB-09** Blog en WordPress enlazado — Requiere el WordPress de la empresa en su subdominio.
- **WEB-12** Compra en línea en 3 pasos — Contratar crea la agencia en prueba y una solicitud para el equipo comercial, sin simular pagos. El cobro espera la pasarela.
- **CMS-07** Blog de WordPress con filtro de contenido — Requiere el WordPress de la empresa.
- **MKT-03** Sincronización con Google Calendar y Meet — Requiere la verificación OAuth de Google.
- **MSG-02** Dominio de envío y eventos del proveedor — Dominio de envío sin configurar.
- **MSG-03** WhatsApp Business Cloud API — Número oficial de WhatsApp sin definir.
- **MSG-04** SMS de respaldo — Proveedor de SMS sin definir.
- **CRM-01** Envío de eventos al CRM — Outbox, id único, firma HMAC y reintentos implementados. El envío real espera el contrato con el equipo del CRM.
- **CRM-02** Clientes cerrados desde el CRM — Depende del contrato con el CRM.

### Pendiente (25)

- **FUN-09** Observabilidad: registros, errores y salud de colas — Solo el registro por defecto de Laravel. La herramienta de errores es una decisión abierta.
- **REP-02** PDF del reporte con marca de la agencia — Reportes sin implementar (el PDF necesita Gotenberg en contenedor).
- **REP-04** Plantillas de reporte — Reportes sin implementar (el PDF necesita Gotenberg en contenedor).
- **REP-05** Diseñador de reportes con bloques para arrastrar — Reportes sin implementar (el PDF necesita Gotenberg en contenedor).
- **REP-06** Ajustes de cada bloque — Reportes sin implementar (el PDF necesita Gotenberg en contenedor).
- **REP-07** Motor único para dibujar el reporte (pantalla, vista previa y PDF) — Reportes sin implementar (el PDF necesita Gotenberg en contenedor).
- **REP-08** Destinatarios de cada marca — Reportes sin implementar (el PDF necesita Gotenberg en contenedor).
- **REP-09** Mensaje del correo y forma de entrega — Reportes sin implementar (el PDF necesita Gotenberg en contenedor).
- **REP-10** Enviar ahora con nota de la agencia — Reportes sin implementar (el PDF necesita Gotenberg en contenedor).
- **REP-11** Historial de envíos por destinatario y reenvío — Reportes sin implementar (el PDF necesita Gotenberg en contenedor).
- **REP-12** Reporte puntual por rango libre — Reportes sin implementar (el PDF necesita Gotenberg en contenedor).
- **REP-13** Enlace para compartir el reporte — Reportes sin implementar (el PDF necesita Gotenberg en contenedor).
- **REP-15** El cliente administra quién recibe sus reportes — Reportes sin implementar (el PDF necesita Gotenberg en contenedor).
- **NOT-02** Avisos por correo según preferencias
- **EQP-03** Revisores externos que solo comentan
- **EXT-02** Conector de Looker Studio — Etapa 3.
- **EXT-03** Exportar datos a Excel y CSV — Etapa 3.
- **EXT-04** Aplicación instalable con avisos en el celular — Etapa 3.
- **WEB-10** Logo del sitio editable
- **CMS-03** SEO por página y general
- **CMS-09** Casos de éxito (sección oculta hasta activarla) — La API solo publica casos autorizados; falta la pantalla.
- **MKT-04** Editor visual de secuencias
- **MKT-05** Plantillas de correo, WhatsApp y SMS
- **MKT-07** Boletines y listas
- **MSG-05** Avisos internos y registro de envíos

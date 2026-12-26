# Genera el backlog de trámites de Plannio (Markdown + CSV para importar en Jira).
import csv, re
A, D, L = "administracion", "desarrollo", "legal"
EPICS = [
 ("TRA-BAS","Base común: datos de la empresa, correos, web y versión de prueba","Highest",
  "Todo lo que piden todas las plataformas antes de aceptar una solicitud. Sin esta épica ninguna revisión puede enviarse.",
  [("BAS-01","Completar la ficha «Datos para formularios»","Highest",A,[],
    ["Todos los campos «Por definir» de la pestaña Datos para formularios tienen valor",
     "La razón social y la dirección se copiaron tal como figuran en la Ficha RUC",
     "El teléfono es el mismo que se publicará en la web"]),
   ("BAS-02","Reunir los documentos de la empresa en PDF","Highest",A,[],
    ["Ficha RUC de SUNAT vigente","Comprobante de dirección o teléfono a nombre de la empresa (recibo de servicio o estado de cuenta)",
     "Partida registral de SUNARP como respaldo","Los tres guardados en la carpeta compartida de trámites"]),
   ("BAS-03","Crear los correos con dominio plannio.pe","Highest",A,["DOM-01"],
    ["Existen hola@, ventas@, soporte@, privacidad@ y revisor@ con dominio plannio.pe (no Gmail)",
     "Todos reciben correo y alguien responsable los revisa"]),
   ("BAS-04","Publicar la web pública de Plannio en plannio.pe","Highest",D,["BAS-01","DOM-02"],
    ["La página de inicio explica qué hace Plannio; no es solo una pantalla de inicio de sesión",
     "Muestra razón social, dirección y teléfono idénticos a la ficha",
     "Tiene enlaces visibles (sin abrir menús) a privacidad, términos y eliminación de datos",
     "Responde con HTTPS y código 200 desde fuera del Perú"]),
   ("BAS-05","Publicar la versión de prueba con el usuario revisor","Highest",D,["BAS-03"],
    ["revisor@plannio.pe entra a la agencia demo con las 5 marcas y datos de prueba",
     "Conexiones, editor de publicación, panel y reportes funcionan en modo prueba",
     "El usuario revisor no ve datos de clientes reales"]),
   ("BAS-06","Preparar el logo de Plannio de 1024 × 1024","High",A,[],
    ["PNG cuadrado de 1024 × 1024 px","Sin logos ni nombres de Meta, Google, TikTok, LinkedIn ni Canva"]),
   ("BAS-07","Traducir al inglés las pantallas que aparecen en los videos","High",D,["BAS-05"],
    ["Conexiones, editor de publicación, opciones de TikTok, panel de la marca y reportes tienen versión en inglés",
     "El idioma se cambia desde el perfil del usuario revisor"]),
   ("BAS-08","Crear las cuentas de prueba en cada red","Highest",A,[],
    ["Página de Facebook con cuenta profesional de Instagram vinculada","Canal de YouTube y cuenta de Google Ads de prueba",
     "Ficha de Google Business (si es nueva, anotar la fecha: la API pide 60 días de verificada)",
     "Cuenta de TikTok, página de empresa en LinkedIn y cuenta de Canva",
     "Ninguna es de un cliente real"]),
  ]),
 ("TRA-DOM","Dominio plannio.pe y correo de la plataforma","Highest",
  "Plannio deja el dominio provisional gestiones.intelectalab.com y pasa a plannio.pe. Todas las plataformas deben conocer el dominio final antes de las revisiones.",
  [("DOM-01","Confirmar el registro de plannio.pe a nombre de la empresa","Highest",A,[],
    ["El dominio figura en el registro .pe (Red Científica Peruana) a nombre de GRUPO DE SOLUCIONES CREATIVAS","Renovación automática activada y fecha de vencimiento anotada","Acceso al DNS con verificación en dos pasos"]),
   ("DOM-02","Configurar DNS y certificados","Highest",D,["DOM-01"],
    ["Registros para plannio.pe y www (sitio), app.plannio.pe (aplicación y API), *.plannio.pe (portales de agencia) y blog.plannio.pe (WordPress)",
     "Certificados TLS automáticos, incluido el comodín","www redirige a plannio.pe y http a https"]),
   ("DOM-03","Autenticar plannio.pe en Elastic Email","Highest",D,["DOM-02"],
    ["Registros SPF y DKIM publicados y verificados en Elastic Email","DMARC publicado (empezar con p=none e informes a un buzón de la empresa)",
     "Dominio de seguimiento propio (por ejemplo, mail.plannio.pe) configurado","Flujos separados de servicio y de marketing creados"]),
   ("DOM-04","Cambiar las direcciones de retorno al dominio final","Highest",D,["DOM-02"],
    ["Meta, Google, TikTok, LinkedIn y Canva usan https://app.plannio.pe/… como dirección de retorno y dominio de la app",
     "Política de privacidad, términos y eliminación de datos apuntan a plannio.pe en cada app",
     "Si ya se había verificado la marca de Google con el dominio provisional, se repite la verificación con plannio.pe"]),
   ("DOM-05","Redirigir el dominio provisional","Medium",D,["DOM-02"],
    ["gestiones.intelectalab.com redirige con 301 a plannio.pe (y la app provisional a app.plannio.pe)","Las cuentas de prueba ya conectadas se reconectan con el dominio final"]),
  ]),
 ("TRA-LEG","Legal y datos personales (Ley 29733)","Highest",
  "Textos legales revisados por un abogado, banco de datos inscrito ante la Autoridad Nacional de Protección de Datos Personales y acuerdos con agencias.",
  [("LEG-01","Revisión legal de la política de privacidad, los términos y la página de eliminación","Highest",L,["BAS-01","LEG-03"],
    ["Un abogado especialista en datos personales revisó las tres pestañas del documento",
     "Se completaron los textos entre corchetes: plazos, proveedores, países y garantías",
     "La frase de Uso Limitado de Google queda igual en la versión publicada"]),
   ("LEG-02","Publicar las páginas de privacidad, términos y eliminación de datos","Highest",D,["LEG-01","BAS-04"],
    ["/privacidad, /terminos y /eliminar-datos responden con HTTPS y código 200",
     "Están enlazadas desde la página de inicio y desde la pantalla de conexión",
     "La fecha de «Última actualización» coincide con la publicación"]),
   ("LEG-03","Definir los proveedores que tratan datos y sus países","Highest",A,[],
    ["Lista de proveedores: alojamiento, correo, inteligencia artificial (Anthropic y OpenAI) y almacenamiento de archivos",
     "País donde guarda o procesa datos cada uno","Garantía usada para la transferencia fuera del Perú, definida con el abogado"]),
   ("LEG-04","Inscribir el banco de datos de usuarios de Plannio ante la Autoridad Nacional de Protección de Datos Personales","High",A,["LEG-01","LEG-03"],
    ["Inscripción hecha en la plataforma virtual de la Autoridad, con finalidad, tipos de datos, transferencias al extranjero y medidas de seguridad coherentes con la política",
     "Constancia y código del banco guardados","El código se agregó a la sección 12 de la política publicada"]),
   ("LEG-05","Modelo de acuerdo de encargo de tratamiento con las agencias","High",L,["LEG-01"],
    ["Documento que deja a la agencia como responsable y a Plannio como encargado de los datos de sus clientes",
     "Se acepta al contratar un plan (casilla en el alta o anexo del contrato)"]),
   ("LEG-06","Confirmar que Anthropic y OpenAI no entrenan con los datos enviados","High",A,["LEG-03"],
    ["Copia de las condiciones vigentes de cada proveedor guardada","La sección 4 de la política refleja lo confirmado"]),
   ("LEG-07","Procedimiento de incidentes de seguridad","Medium",L,["LEG-01"],
    ["Pasos y responsables para avisar a la Autoridad en 48 horas desde que se conoce un incidente relevante",
     "Plantilla de aviso a los afectados"]),
   ("LEG-08","Inscribir el banco de datos de interesados y suscriptores","High",A,["LEG-04"],
    ["Banco de datos de prospectos (formularios, chatbot, ventana de salida, agenda de demos) y suscriptores del boletín inscrito ante la Autoridad Nacional de Protección de Datos Personales",
     "Finalidades: responder consultas, agendar demostraciones, enviar el boletín y seguimiento comercial en el CRM","Constancia guardada y código agregado a la política"]),
   ("LEG-09","Revisar los consentimientos de marketing y el Libro de Reclamaciones virtual","High",L,["LEG-01"],
    ["Textos de las casillas de privacidad, boletín y WhatsApp revisados (libres, expresos e informados; nunca marcadas por defecto)",
     "Hoja de reclamación virtual con los campos mínimos, constancia por correo y plazo de respuesta de 15 días hábiles",
     "Aviso del chatbot como asistente automático y uso de la cookie funcional de la ventana de salida incluidos en las políticas"]),
  ]),
 ("TRA-META","Meta: Facebook, Instagram y Meta Ads","Highest",
  "Verificación del negocio, app con acceso avanzado y Tech Provider. Es el trámite más largo y el que más pesa.",
  [("META-01","Crear o revisar el portafolio comercial de la empresa","Highest",A,["BAS-01"],
    ["Portafolio con el nombre legal exacto, la web y el teléfono de la ficha","Al menos dos administradores con verificación en dos pasos"]),
   ("META-02","Enviar la verificación del negocio","Highest",A,["META-01","BAS-02","BAS-04"],
    ["Solicitud enviada desde Centro de seguridad con la Ficha RUC y el comprobante de dirección",
     "Se anotó en el panel Integraciones el estado «En revisión» y la fecha","Si Meta pide otro documento, se responde en menos de 2 días hábiles"]),
   ("META-07","Crear la app de Meta y configurarla","Highest",D,["LEG-02","BAS-06"],
    ["App conectada al portafolio con casos de uso: Páginas, Instagram con inicio de sesión de Facebook y Marketing API",
     "Configurados: ícono, URLs de privacidad, términos y eliminación de datos, dirección de retorno /conexiones/callback/meta",
     "Marcada como Tech Provider","El client ID y el secreto se cargaron en el panel Integraciones (modo prueba)"]),
   ("META-05","Hacer al menos una llamada exitosa por permiso","Highest",D,["META-07","BAS-08"],
    ["Con las cuentas de prueba, cada permiso de la pestaña Justificación tiene una llamada exitosa en los últimos 30 días",
     "Hecho al menos 2 días antes de enviar la revisión (Meta tarda en registrarlas)"]),
   ("META-03","Grabar un video por permiso","Highest",D,["META-07","BAS-05","BAS-07"],
    ["Videos según la pestaña Guiones de video: 1080p, sin audio, con subtítulos, interfaz en inglés",
     "Cada video muestra al usuario dando el permiso y el uso real de los datos"]),
   ("META-04","Enviar la revisión de la app","Highest",A,["META-02","META-03","META-05"],
    ["Descripción distinta por permiso, copiada de la pestaña Justificación de permisos",
     "Instrucciones y usuario revisor para entrar a la versión de prueba","Estado registrado en el panel Integraciones"]),
   ("META-08","Pasar Meta a producción en el panel Integraciones","High",A,["META-04"],
    ["Revisión aprobada para todos los permisos de la etapa 1","Versión de la API cargada y fecha de revisión anotada",
     "Una marca real conectada y sus métricas visibles"]),
   ("META-06","Recibir el aviso automático de Meta cuando alguien quita el acceso","Medium",D,["META-07"],
    ["Callback de eliminación de datos configurado y probado","Al recibir el aviso, Plannio borra los datos de esa cuenta y enciende la condicional administrativa"]),
   ("META-09","Etapa 2: nivel Full de la Marketing API y permiso ads_management","Low",A,["META-08"],
    ["500 llamadas en 15 días y menos de 15 % de errores","Revisión de ads_management aprobada"]),
   ("META-11","Permisos de la bandeja de mensajes","Medium",D,["META-08"],
    ["Permisos agregados a la app: pages_messaging, pages_read_user_content, instagram_manage_messages e instagram_manage_comments",
     "Una llamada exitosa por permiso con las cuentas de prueba y un video por permiso según la pestaña Guiones de video",
     "Revisión enviada y aprobada; la bandeja se habilita en el panel Integraciones solo después"]),
   ("META-10","Revisión anual de uso de datos","Low",A,["META-08"],
    ["Fecha de vencimiento anotada en el calendario del área","Revisión completada antes de que venza"]),
  ]),
 ("TRA-GOO","Google: Cloud, GA4, YouTube, Google Business y Google Ads","Highest",
  "Un proyecto de Google Cloud con su verificación cubre todos los productos de Google. Google Ads ya no usa token de desarrollador.",
  [("GOO-01","Crear el proyecto de Google Cloud de Plannio con facturación activa","Highest",A,[],
    ["Proyecto creado con la cuenta de la empresa","Facturación activa (no en prueba gratuita)","Propietarios y editores con correos de la empresa"]),
   ("GOO-05","Confirmar la clasificación de cada permiso","Highest",D,["GOO-01"],
    ["En «Acceso a datos» se anotó si analytics.readonly, youtube, business.manage y webmasters.readonly son sensibles o restringidos",
     "Si alguno es restringido, se avisa: exige una evaluación de seguridad anual con costo"]),
   ("GOO-02","Verificar el dominio y la marca de la app","Highest",D,["GOO-01","LEG-02","BAS-04","BAS-06"],
    ["plannio.pe verificado en Search Console (propiedad de dominio por DNS)","Pantalla de consentimiento externa y en producción con nombre, logo, inicio y privacidad en el mismo dominio",
     "Verificación de marca aprobada y publicada antes de 7 días"]),
   ("GOO-04","Grabar el video de demostración de Google","Highest",D,["GOO-02","BAS-05","BAS-07"],
    ["Video en inglés según la pestaña Guiones de video, con el ID de cliente visible en la barra de direcciones","Subido a YouTube como «no listado»"]),
   ("GOO-03","Enviar la verificación de permisos sensibles","Highest",A,["GOO-04","GOO-05"],
    ["Justificación por permiso copiada de la pestaña Justificación de permisos","Enlace del video incluido","Estado registrado en el panel Integraciones"]),
   ("GOO-07","Crear la cuenta de administrador (MCC) de Google Ads","High",A,[],
    ["Cuenta de administrador creada con la cuenta de la empresa","Su número cargado en el panel Integraciones (login_customer_id)"]),
   ("GOO-06","Habilitar la Google Ads API y pedir el nivel Basic","High",D,["GOO-02","GOO-07"],
    ["API habilitada en el proyecto (nivel Test)","Nivel Basic solicitado desde la página de la Google Ads API en la consola y aprobado",
     "Una llamada al mes como mínimo para que el acceso no se revoque a los 90 días"]),
   ("GOO-08","Pedir acceso a la API de Google Business Profile","High",A,["GOO-01","BAS-08"],
    ["Perfil verificado con más de 60 días y con sitio web identificado","Formulario «Application for Basic API Access» enviado con el número del proyecto, desde un correo administrador del perfil"]),
   ("GOO-09","Confirmar la cuota de Google Business","Medium",D,["GOO-08"],
    ["La cuota del proyecto pasó de 0 a 300 consultas por minuto","Se registró la fecha de aprobación"]),
   ("GOO-10","Pasar Google a producción en el panel Integraciones","High",A,["GOO-03","GOO-06"],
    ["Verificación de permisos aprobada","Una marca real con GA4, YouTube y Google Ads conectada y con datos"]),
   ("GOO-11","Etapa 2: nivel Standard de Google Ads y funcionalidad mínima","Low",A,["GOO-10"],
    ["Revisión de la funcionalidad mínima exigida para herramientas de gestión","Solicitud de Standard enviada con acceso de demostración"]),
   ("GOO-13","Agregar los permisos de Google Calendar para la agenda de demos","High",D,["GOO-05"],
    ["Google Calendar API habilitada en el mismo proyecto",
     "Permisos agregados en «Acceso a datos»: crear eventos con enlace de Meet en el calendario del asesor y leer su disponibilidad (libre/ocupado); anotado si Google los clasifica como sensibles",
     "Incluidos en el video de demostración (GOO-04) y en la verificación de permisos sensibles (GOO-03)",
     "Dirección de retorno https://app.plannio.pe/oauth/google-calendar/callback registrada"]),
   ("GOO-14","Search Console y Google Analytics de plannio.pe","High",A,["DOM-02","GOO-01"],
    ["Propiedad de dominio plannio.pe verificada por DNS en Search Console y sitemap https://plannio.pe/sitemap.xml enviado",
     "Propiedad de GA4 creada para plannio.pe; su ID (G-…) cargado en Consola › SEO e IA",
     "La cuenta de servicio de Plannio tiene permiso de lectura en la propiedad (para el panel de métricas)"]),
   ("GOO-12","YouTube: pedir más cuota cuando haga falta","Low",A,["GOO-10"],
    ["Se pide cuando las subidas superen el 80 % de las 100 diarias por una semana","Formulario de auditoría y ampliación de cuota enviado"]),
  ]),
 ("TRA-MSG","WhatsApp y SMS de la plataforma","High",
  "Número oficial de WhatsApp de Plannio para confirmaciones, recordatorios y avisos al equipo, y proveedor de SMS de respaldo.",
  [("WA-01","Conseguir un número dedicado para WhatsApp de Plannio","High",A,[],
    ["Número que no esté usado en la app de WhatsApp ni en WhatsApp Business del celular","Puede recibir un SMS o llamada para la verificación","Anotado en Datos para formularios"]),
   ("WA-02","Crear la cuenta de WhatsApp Business (WABA) en el portafolio de Meta","High",A,["META-02","WA-01"],
    ["WABA creada dentro del portafolio verificado de la empresa","Método de pago agregado en el WhatsApp Manager","Dos administradores con verificación en dos pasos"]),
   ("WA-03","Registrar el número y el nombre visible","High",A,["WA-02"],
    ["Número verificado y registrado en la WABA","Nombre visible «Plannio» aprobado por Meta","Foto de perfil y descripción con la web plannio.pe"]),
   ("WA-04","Conectar la API de WhatsApp a Plannio","High",D,["WA-03","META-07"],
    ["Producto WhatsApp agregado a la app de Meta","Usuario del sistema con token permanente y permisos whatsapp_business_messaging y whatsapp_business_management",
     "ID de la WABA, ID del número y token cargados en Consola › Correo y mensajería › WhatsApp",
     "Webhook https://app.plannio.pe/webhooks/whatsapp verificado y suscrito a messages y message_template_status_update"]),
   ("WA-05","Enviar las plantillas a aprobación de Meta","High",A,["WA-04"],
    ["pln_demo_confirmacion, pln_demo_15m y pln_aviso_asesor enviadas desde Consola › Plantillas","Categoría Utilidad e idioma es_PE","Las tres aprobadas antes de activar la secuencia de demo"]),
   ("WA-06","Subir el límite de mensajes cuando haga falta","Low",A,["WA-05"],
    ["Calidad del número en «Alta»","Se pide el siguiente nivel cuando el envío diario supere el 80 % del límite durante una semana"]),
   ("SMS-01","Contratar el proveedor de SMS y registrar el remitente","Medium",A,[],
    ["Proveedor elegido (Twilio, Infobip u otro) con cobertura en los operadores del Perú","Remitente o número de envío registrado según las reglas del proveedor para Perú","Saldo inicial cargado y alerta de saldo bajo"]),
   ("SMS-02","Conectar el SMS a Plannio","Medium",D,["SMS-01"],
    ["Credenciales cargadas en Consola › Correo y mensajería › SMS","SMS de prueba recibido en un número de cada operador principal","El paso «SMS de respaldo» de la secuencia de demo probado"]),
  ]),
 ("TRA-TTK","TikTok: publicación y anuncios","High",
  "Revisión de la app y auditoría de publicación directa. Sin auditoría, lo publicado queda privado.",
  [("TTK-01","Crear la app en TikTok for Developers","High",D,["LEG-02","BAS-04"],
    ["Productos: Login Kit, Content Posting API y Display API, con los permisos de la pestaña Justificación",
     "Dirección de retorno /conexiones/callback/tiktok y dominio verificado","Client key y secreto cargados en el panel Integraciones"]),
   ("TTK-02","Grabar los videos de TikTok en el entorno de prueba","High",D,["TTK-01","BAS-05"],
    ["Entre 1 y 5 videos de máximo 50 MB según la pestaña Guiones de video","Muestran la sección «Opciones de TikTok» completa"]),
   ("TTK-03","Enviar la revisión de la app de TikTok","High",A,["TTK-02"],
    ["Web completa, política y términos visibles","Estado registrado en el panel Integraciones"]),
   ("TTK-04","Enviar la auditoría de publicación directa","High",A,["TTK-03"],
    ["Formulario con la estimación de cuentas que publicarán por día","Al aprobarse, se marca en el panel y el editor deja de avisar que se publicará en privado"]),
   ("TTK-05","Registrarse como desarrollador en TikTok API for Business","Medium",A,["BAS-04"],
    ["App de anuncios creada con su URL de autorización","Estado registrado en el panel Integraciones"]),
  ]),
 ("TRA-LIN","LinkedIn: páginas de empresa","High",
  "Community Management API. Si LinkedIn rechaza la solicitud, no se puede volver a postular con la misma app: revisar todo antes de enviar.",
  [("LIN-01","Crear la página de LinkedIn de la empresa","High",A,["BAS-01"],
    ["Página con nombre legal, web y dirección de la ficha","Un súper administrador con correo de la empresa"]),
   ("LIN-02","Solicitar la Community Management API, nivel Development","High",A,["LIN-01","LEG-02","BAS-03"],
    ["App nueva sin otros productos, sin «Linked», «In» ni logos de LinkedIn en el nombre",
     "Nombre legal, dirección, web, política de privacidad y correo empresarial verificado",
     "El súper administrador de la página verificó la solicitud","Caso de uso copiado de la pestaña Justificación de permisos"]),
   ("LIN-04","Solicitar el nivel Standard","Medium",D,["LIN-02","BAS-05"],
    ["Integración completa con datos de prueba","Videos narrados y descargables por caso de uso (gestión y analítica de la página)"]),
   ("LIN-05","Etapa 2: Advertising API","Low",A,["LIN-04"],["Solicitud enviada desde la misma página verificada"]),
  ]),
 ("TRA-CAN","Canva: integración para importar diseños","Medium",
  "Integración pública de Canva Connect. No se edita mientras está en revisión.",
  [("CAN-01","Crear la integración pública de Canva","Medium",D,["LEG-02"],
    ["App «Public» creada (no se puede cambiar después)","Permisos de lectura y exportación de diseños y dirección de retorno /conexiones/callback/canva",
     "Alojamiento de pago, no gratuito"]),
   ("CAN-02","Probar y enviar la integración a revisión","Medium",A,["CAN-01","BAS-05"],
    ["Probado con usuario nuevo y existente de Canva","Credenciales de prueba, video y cuestionario entregados en el ticket de Canva"]),
   ("CAN-03","Pasar Canva a producción en el panel Integraciones","Medium",A,["CAN-02"],["Un diseño real importado en una publicación"]),
  ]),
]
DOC_URL = "https://claude.ai/artifact/Q7Aruun6zrpoDnqZpW68eN"
GUIDE_URL = "https://claude.ai/artifact/4UDPsYiFLv3TwucbdDrgqG"
AREA = {A: "Administración", D: "Desarrollo", L: "Legal"}
keys = {f"TRA-{t[0]}" for e in EPICS for t in e[4]}
for e in EPICS:
    for t in e[4]:
        for d in t[4]:
            assert f"TRA-{d}" in keys, d
n_tasks = sum(len(e[4]) for e in EPICS)
by_area = {}
for e in EPICS:
    for t in e[4]:
        by_area[t[3]] = by_area.get(t[3], 0) + 1

md = ["# Backlog · Trámites de acceso de Plannio", "",
      "Sin tiempos, puntos ni sprints. El orden lo dan las dependencias: una tarea se empieza cuando las de «Depende de» están cerradas.", "",
      f"**{len(EPICS)} épicas · {n_tasks} tareas** ({by_area[A]} de administración, {by_area[D]} de desarrollo, {by_area[L]} legales). Importar en Jira: `jira_tramites.csv`.", "",
      f"Documentos: [Documentos para trámites]({DOC_URL}) · [Guía de trámites]({GUIDE_URL}).", "",
      "| Épica | Título | Prioridad | Tareas |", "|---|---|---|---|"]
for e in EPICS:
    md.append(f"| {e[0]} | {e[1]} | {e[2]} | {len(e[4])} |")
deps = {t[0]: t[4] for e in EPICS for t in e[4]}
wave = {}
def w(k):
    if k not in wave: wave[k] = 1 + max([w(d) for d in deps[k]] or [0])
    return wave[k]
for k in deps: w(k)
nw = max(wave.values())
md += ["", "## Por dónde empezar", "",
       f"Las tareas se ordenan en {nw} olas: cada ola puede empezar cuando terminaron sus dependencias. Las de una misma ola avanzan en paralelo.", "",
       "| Ola | Tareas |", "|---|---|"]
for i in range(1, nw + 1):
    md.append(f"| {i} | " + ", ".join(sorted("TRA-" + k for k in deps if wave[k] == i)) + " |")
md.append("")
rows = []
for e in EPICS:
    md += [f"## {e[0]} · {e[1]}", "", e[3], "", f"- **Prioridad:** {e[2]}", "",
           "| Clave | Resumen | Área | Prioridad | Depende de |", "|---|---|---|---|---|"]
    for t in e[4]:
        md.append(f"| TRA-{t[0]} | {t[1]} | {AREA[t[3]]} | {t[2]} | {', '.join('TRA-'+d for d in t[4])} |")
    md.append("")
    rows.append({"Issue Id": e[0], "Issue Type": "Epic", "Summary": f"{e[0]} · {e[1]}", "Description": e[3],
                 "Priority": e[2], "Labels": "plannio tramites", "Parent": "", "Blocked by": ""})
    for t in e[4]:
        k = f"TRA-{t[0]}"
        md += [f"### {k} · {t[1]}", "", f"*{AREA[t[3]]} · Prioridad {t[2]}*", "", "**Criterios de aceptación**", ""]
        md += [f"- {c}" for c in t[5]]
        if t[4]:
            md += ["", f"**Depende de:** {', '.join('TRA-'+d for d in t[4])}"]
        md.append("")
        desc = "Criterios de aceptación:\n" + "\n".join(f"- {c}" for c in t[5])
        if t[4]:
            desc += "\n\nDepende de: " + ", ".join("TRA-" + d for d in t[4])
        desc += f"\n\nDocumentos: {DOC_URL}"
        rows.append({"Issue Id": k, "Issue Type": "Task", "Summary": f"{k} · {t[1]}", "Description": desc,
                     "Priority": t[2], "Labels": f"plannio tramites {t[3]}", "Parent": e[0],
                     "Blocked by": " ".join("TRA-" + d for d in t[4])})
md += ["## Cómo importar en Jira", "",
       "1. Jira > Configuración del sistema > Importación externa > CSV, y elegir `jira_tramites.csv` (UTF-8, separado por comas).",
       "2. Asignar las columnas: «Issue Id» → Issue Id; «Issue Type» → Tipo; «Summary» → Resumen; «Description» → Descripción; «Priority» → Prioridad; «Labels» → Etiquetas (separadas por espacio); «Parent» → Principal (épica); «Blocked by» → enlace «is blocked by».",
       f"3. Importar primero en un proyecto de prueba y revisar que las {len(EPICS)} épicas tengan sus tareas.",
       "4. Asignar responsables y fechas dentro de Jira; el backlog no los trae a propósito.", ""]
import os
HERE = os.path.dirname(os.path.abspath(__file__))
open(os.path.join(HERE, "backlog-tramites.md"), "w", encoding="utf-8").write("\n".join(md))
with open(os.path.join(HERE, "jira_tramites.csv"), "w", newline="", encoding="utf-8") as f:
    w = csv.DictWriter(f, fieldnames=list(rows[0].keys()))
    w.writeheader(); w.writerows(rows)
print(n_tasks, "tareas;", by_area, "; sin dependencias:", [t[0] for e in EPICS for t in e[4] if not t[4]])

# Backlog · Trámites de acceso de Plannio

Sin tiempos, puntos ni sprints. El orden lo dan las dependencias: una tarea se empieza cuando las de «Depende de» están cerradas.

**9 épicas · 67 tareas** (38 de administración, 25 de desarrollo, 4 legales). Importar en Jira: `jira_tramites.csv`.

Documentos: [Documentos para trámites](https://claude.ai/artifact/Q7Aruun6zrpoDnqZpW68eN) · [Guía de trámites](https://claude.ai/artifact/4UDPsYiFLv3TwucbdDrgqG).

| Épica | Título | Prioridad | Tareas |
|---|---|---|---|
| TRA-BAS | Base común: datos de la empresa, correos, web y versión de prueba | Highest | 8 |
| TRA-DOM | Dominio plannio.pe y correo de la plataforma | Highest | 5 |
| TRA-LEG | Legal y datos personales (Ley 29733) | Highest | 9 |
| TRA-META | Meta: Facebook, Instagram y Meta Ads | Highest | 11 |
| TRA-GOO | Google: Cloud, GA4, YouTube, Google Business y Google Ads | Highest | 14 |
| TRA-MSG | WhatsApp y SMS de la plataforma | High | 8 |
| TRA-TTK | TikTok: publicación y anuncios | High | 5 |
| TRA-LIN | LinkedIn: páginas de empresa | High | 4 |
| TRA-CAN | Canva: integración para importar diseños | Medium | 3 |

## Por dónde empezar

Las tareas se ordenan en 9 olas: cada ola puede empezar cuando terminaron sus dependencias. Las de una misma ola avanzan en paralelo.

| Ola | Tareas |
|---|---|
| 1 | TRA-BAS-01, TRA-BAS-02, TRA-BAS-06, TRA-BAS-08, TRA-DOM-01, TRA-GOO-01, TRA-GOO-07, TRA-LEG-03, TRA-SMS-01, TRA-WA-01 |
| 2 | TRA-BAS-03, TRA-DOM-02, TRA-GOO-05, TRA-GOO-08, TRA-LEG-01, TRA-LEG-06, TRA-LIN-01, TRA-META-01, TRA-SMS-02 |
| 3 | TRA-BAS-04, TRA-BAS-05, TRA-DOM-03, TRA-DOM-04, TRA-DOM-05, TRA-GOO-09, TRA-GOO-13, TRA-GOO-14, TRA-LEG-04, TRA-LEG-05, TRA-LEG-07, TRA-LEG-09 |
| 4 | TRA-BAS-07, TRA-LEG-02, TRA-LEG-08, TRA-META-02, TRA-TTK-05 |
| 5 | TRA-CAN-01, TRA-GOO-02, TRA-LIN-02, TRA-META-07, TRA-TTK-01, TRA-WA-02 |
| 6 | TRA-CAN-02, TRA-GOO-04, TRA-GOO-06, TRA-LIN-04, TRA-META-03, TRA-META-05, TRA-META-06, TRA-TTK-02, TRA-WA-03 |
| 7 | TRA-CAN-03, TRA-GOO-03, TRA-LIN-05, TRA-META-04, TRA-TTK-03, TRA-WA-04 |
| 8 | TRA-GOO-10, TRA-META-08, TRA-TTK-04, TRA-WA-05 |
| 9 | TRA-GOO-11, TRA-GOO-12, TRA-META-09, TRA-META-10, TRA-META-11, TRA-WA-06 |

## TRA-BAS · Base común: datos de la empresa, correos, web y versión de prueba

Todo lo que piden todas las plataformas antes de aceptar una solicitud. Sin esta épica ninguna revisión puede enviarse.

- **Prioridad:** Highest

| Clave | Resumen | Área | Prioridad | Depende de |
|---|---|---|---|---|
| TRA-BAS-01 | Completar la ficha «Datos para formularios» | Administración | Highest |  |
| TRA-BAS-02 | Reunir los documentos de la empresa en PDF | Administración | Highest |  |
| TRA-BAS-03 | Crear los correos con dominio plannio.pe | Administración | Highest | TRA-DOM-01 |
| TRA-BAS-04 | Publicar la web pública de Plannio en plannio.pe | Desarrollo | Highest | TRA-BAS-01, TRA-DOM-02 |
| TRA-BAS-05 | Publicar la versión de prueba con el usuario revisor | Desarrollo | Highest | TRA-BAS-03 |
| TRA-BAS-06 | Preparar el logo de Plannio de 1024 × 1024 | Administración | High |  |
| TRA-BAS-07 | Traducir al inglés las pantallas que aparecen en los videos | Desarrollo | High | TRA-BAS-05 |
| TRA-BAS-08 | Crear las cuentas de prueba en cada red | Administración | Highest |  |

### TRA-BAS-01 · Completar la ficha «Datos para formularios»

*Administración · Prioridad Highest*

**Criterios de aceptación**

- Todos los campos «Por definir» de la pestaña Datos para formularios tienen valor
- La razón social y la dirección se copiaron tal como figuran en la Ficha RUC
- El teléfono es el mismo que se publicará en la web

### TRA-BAS-02 · Reunir los documentos de la empresa en PDF

*Administración · Prioridad Highest*

**Criterios de aceptación**

- Ficha RUC de SUNAT vigente
- Comprobante de dirección o teléfono a nombre de la empresa (recibo de servicio o estado de cuenta)
- Partida registral de SUNARP como respaldo
- Los tres guardados en la carpeta compartida de trámites

### TRA-BAS-03 · Crear los correos con dominio plannio.pe

*Administración · Prioridad Highest*

**Criterios de aceptación**

- Existen hola@, ventas@, soporte@, privacidad@ y revisor@ con dominio plannio.pe (no Gmail)
- Todos reciben correo y alguien responsable los revisa

**Depende de:** TRA-DOM-01

### TRA-BAS-04 · Publicar la web pública de Plannio en plannio.pe

*Desarrollo · Prioridad Highest*

**Criterios de aceptación**

- La página de inicio explica qué hace Plannio; no es solo una pantalla de inicio de sesión
- Muestra razón social, dirección y teléfono idénticos a la ficha
- Tiene enlaces visibles (sin abrir menús) a privacidad, términos y eliminación de datos
- Responde con HTTPS y código 200 desde fuera del Perú

**Depende de:** TRA-BAS-01, TRA-DOM-02

### TRA-BAS-05 · Publicar la versión de prueba con el usuario revisor

*Desarrollo · Prioridad Highest*

**Criterios de aceptación**

- revisor@plannio.pe entra a la agencia demo con las 5 marcas y datos de prueba
- Conexiones, editor de publicación, panel y reportes funcionan en modo prueba
- El usuario revisor no ve datos de clientes reales

**Depende de:** TRA-BAS-03

### TRA-BAS-06 · Preparar el logo de Plannio de 1024 × 1024

*Administración · Prioridad High*

**Criterios de aceptación**

- PNG cuadrado de 1024 × 1024 px
- Sin logos ni nombres de Meta, Google, TikTok, LinkedIn ni Canva

### TRA-BAS-07 · Traducir al inglés las pantallas que aparecen en los videos

*Desarrollo · Prioridad High*

**Criterios de aceptación**

- Conexiones, editor de publicación, opciones de TikTok, panel de la marca y reportes tienen versión en inglés
- El idioma se cambia desde el perfil del usuario revisor

**Depende de:** TRA-BAS-05

### TRA-BAS-08 · Crear las cuentas de prueba en cada red

*Administración · Prioridad Highest*

**Criterios de aceptación**

- Página de Facebook con cuenta profesional de Instagram vinculada
- Canal de YouTube y cuenta de Google Ads de prueba
- Ficha de Google Business (si es nueva, anotar la fecha: la API pide 60 días de verificada)
- Cuenta de TikTok, página de empresa en LinkedIn y cuenta de Canva
- Ninguna es de un cliente real

## TRA-DOM · Dominio plannio.pe y correo de la plataforma

Plannio deja el dominio provisional gestiones.intelectalab.com y pasa a plannio.pe. Todas las plataformas deben conocer el dominio final antes de las revisiones.

- **Prioridad:** Highest

| Clave | Resumen | Área | Prioridad | Depende de |
|---|---|---|---|---|
| TRA-DOM-01 | Confirmar el registro de plannio.pe a nombre de la empresa | Administración | Highest |  |
| TRA-DOM-02 | Configurar DNS y certificados | Desarrollo | Highest | TRA-DOM-01 |
| TRA-DOM-03 | Autenticar plannio.pe en Elastic Email | Desarrollo | Highest | TRA-DOM-02 |
| TRA-DOM-04 | Cambiar las direcciones de retorno al dominio final | Desarrollo | Highest | TRA-DOM-02 |
| TRA-DOM-05 | Redirigir el dominio provisional | Desarrollo | Medium | TRA-DOM-02 |

### TRA-DOM-01 · Confirmar el registro de plannio.pe a nombre de la empresa

*Administración · Prioridad Highest*

**Criterios de aceptación**

- El dominio figura en el registro .pe (Red Científica Peruana) a nombre de GRUPO DE SOLUCIONES CREATIVAS
- Renovación automática activada y fecha de vencimiento anotada
- Acceso al DNS con verificación en dos pasos

### TRA-DOM-02 · Configurar DNS y certificados

*Desarrollo · Prioridad Highest*

**Criterios de aceptación**

- Registros para plannio.pe y www (sitio), app.plannio.pe (aplicación y API), *.plannio.pe (portales de agencia) y blog.plannio.pe (WordPress)
- Certificados TLS automáticos, incluido el comodín
- www redirige a plannio.pe y http a https

**Depende de:** TRA-DOM-01

### TRA-DOM-03 · Autenticar plannio.pe en Elastic Email

*Desarrollo · Prioridad Highest*

**Criterios de aceptación**

- Registros SPF y DKIM publicados y verificados en Elastic Email
- DMARC publicado (empezar con p=none e informes a un buzón de la empresa)
- Dominio de seguimiento propio (por ejemplo, mail.plannio.pe) configurado
- Flujos separados de servicio y de marketing creados

**Depende de:** TRA-DOM-02

### TRA-DOM-04 · Cambiar las direcciones de retorno al dominio final

*Desarrollo · Prioridad Highest*

**Criterios de aceptación**

- Meta, Google, TikTok, LinkedIn y Canva usan https://app.plannio.pe/… como dirección de retorno y dominio de la app
- Política de privacidad, términos y eliminación de datos apuntan a plannio.pe en cada app
- Si ya se había verificado la marca de Google con el dominio provisional, se repite la verificación con plannio.pe

**Depende de:** TRA-DOM-02

### TRA-DOM-05 · Redirigir el dominio provisional

*Desarrollo · Prioridad Medium*

**Criterios de aceptación**

- gestiones.intelectalab.com redirige con 301 a plannio.pe (y la app provisional a app.plannio.pe)
- Las cuentas de prueba ya conectadas se reconectan con el dominio final

**Depende de:** TRA-DOM-02

## TRA-LEG · Legal y datos personales (Ley 29733)

Textos legales revisados por un abogado, banco de datos inscrito ante la Autoridad Nacional de Protección de Datos Personales y acuerdos con agencias.

- **Prioridad:** Highest

| Clave | Resumen | Área | Prioridad | Depende de |
|---|---|---|---|---|
| TRA-LEG-01 | Revisión legal de la política de privacidad, los términos y la página de eliminación | Legal | Highest | TRA-BAS-01, TRA-LEG-03 |
| TRA-LEG-02 | Publicar las páginas de privacidad, términos y eliminación de datos | Desarrollo | Highest | TRA-LEG-01, TRA-BAS-04 |
| TRA-LEG-03 | Definir los proveedores que tratan datos y sus países | Administración | Highest |  |
| TRA-LEG-04 | Inscribir el banco de datos de usuarios de Plannio ante la Autoridad Nacional de Protección de Datos Personales | Administración | High | TRA-LEG-01, TRA-LEG-03 |
| TRA-LEG-05 | Modelo de acuerdo de encargo de tratamiento con las agencias | Legal | High | TRA-LEG-01 |
| TRA-LEG-06 | Confirmar que Anthropic y OpenAI no entrenan con los datos enviados | Administración | High | TRA-LEG-03 |
| TRA-LEG-07 | Procedimiento de incidentes de seguridad | Legal | Medium | TRA-LEG-01 |
| TRA-LEG-08 | Inscribir el banco de datos de interesados y suscriptores | Administración | High | TRA-LEG-04 |
| TRA-LEG-09 | Revisar los consentimientos de marketing y el Libro de Reclamaciones virtual | Legal | High | TRA-LEG-01 |

### TRA-LEG-01 · Revisión legal de la política de privacidad, los términos y la página de eliminación

*Legal · Prioridad Highest*

**Criterios de aceptación**

- Un abogado especialista en datos personales revisó las tres pestañas del documento
- Se completaron los textos entre corchetes: plazos, proveedores, países y garantías
- La frase de Uso Limitado de Google queda igual en la versión publicada

**Depende de:** TRA-BAS-01, TRA-LEG-03

### TRA-LEG-02 · Publicar las páginas de privacidad, términos y eliminación de datos

*Desarrollo · Prioridad Highest*

**Criterios de aceptación**

- /privacidad, /terminos y /eliminar-datos responden con HTTPS y código 200
- Están enlazadas desde la página de inicio y desde la pantalla de conexión
- La fecha de «Última actualización» coincide con la publicación

**Depende de:** TRA-LEG-01, TRA-BAS-04

### TRA-LEG-03 · Definir los proveedores que tratan datos y sus países

*Administración · Prioridad Highest*

**Criterios de aceptación**

- Lista de proveedores: alojamiento, correo, inteligencia artificial (Anthropic y OpenAI) y almacenamiento de archivos
- País donde guarda o procesa datos cada uno
- Garantía usada para la transferencia fuera del Perú, definida con el abogado

### TRA-LEG-04 · Inscribir el banco de datos de usuarios de Plannio ante la Autoridad Nacional de Protección de Datos Personales

*Administración · Prioridad High*

**Criterios de aceptación**

- Inscripción hecha en la plataforma virtual de la Autoridad, con finalidad, tipos de datos, transferencias al extranjero y medidas de seguridad coherentes con la política
- Constancia y código del banco guardados
- El código se agregó a la sección 12 de la política publicada

**Depende de:** TRA-LEG-01, TRA-LEG-03

### TRA-LEG-05 · Modelo de acuerdo de encargo de tratamiento con las agencias

*Legal · Prioridad High*

**Criterios de aceptación**

- Documento que deja a la agencia como responsable y a Plannio como encargado de los datos de sus clientes
- Se acepta al contratar un plan (casilla en el alta o anexo del contrato)

**Depende de:** TRA-LEG-01

### TRA-LEG-06 · Confirmar que Anthropic y OpenAI no entrenan con los datos enviados

*Administración · Prioridad High*

**Criterios de aceptación**

- Copia de las condiciones vigentes de cada proveedor guardada
- La sección 4 de la política refleja lo confirmado

**Depende de:** TRA-LEG-03

### TRA-LEG-07 · Procedimiento de incidentes de seguridad

*Legal · Prioridad Medium*

**Criterios de aceptación**

- Pasos y responsables para avisar a la Autoridad en 48 horas desde que se conoce un incidente relevante
- Plantilla de aviso a los afectados

**Depende de:** TRA-LEG-01

### TRA-LEG-08 · Inscribir el banco de datos de interesados y suscriptores

*Administración · Prioridad High*

**Criterios de aceptación**

- Banco de datos de prospectos (formularios, chatbot, ventana de salida, agenda de demos) y suscriptores del boletín inscrito ante la Autoridad Nacional de Protección de Datos Personales
- Finalidades: responder consultas, agendar demostraciones, enviar el boletín y seguimiento comercial en el CRM
- Constancia guardada y código agregado a la política

**Depende de:** TRA-LEG-04

### TRA-LEG-09 · Revisar los consentimientos de marketing y el Libro de Reclamaciones virtual

*Legal · Prioridad High*

**Criterios de aceptación**

- Textos de las casillas de privacidad, boletín y WhatsApp revisados (libres, expresos e informados; nunca marcadas por defecto)
- Hoja de reclamación virtual con los campos mínimos, constancia por correo y plazo de respuesta de 15 días hábiles
- Aviso del chatbot como asistente automático y uso de la cookie funcional de la ventana de salida incluidos en las políticas

**Depende de:** TRA-LEG-01

## TRA-META · Meta: Facebook, Instagram y Meta Ads

Verificación del negocio, app con acceso avanzado y Tech Provider. Es el trámite más largo y el que más pesa.

- **Prioridad:** Highest

| Clave | Resumen | Área | Prioridad | Depende de |
|---|---|---|---|---|
| TRA-META-01 | Crear o revisar el portafolio comercial de la empresa | Administración | Highest | TRA-BAS-01 |
| TRA-META-02 | Enviar la verificación del negocio | Administración | Highest | TRA-META-01, TRA-BAS-02, TRA-BAS-04 |
| TRA-META-07 | Crear la app de Meta y configurarla | Desarrollo | Highest | TRA-LEG-02, TRA-BAS-06 |
| TRA-META-05 | Hacer al menos una llamada exitosa por permiso | Desarrollo | Highest | TRA-META-07, TRA-BAS-08 |
| TRA-META-03 | Grabar un video por permiso | Desarrollo | Highest | TRA-META-07, TRA-BAS-05, TRA-BAS-07 |
| TRA-META-04 | Enviar la revisión de la app | Administración | Highest | TRA-META-02, TRA-META-03, TRA-META-05 |
| TRA-META-08 | Pasar Meta a producción en el panel Integraciones | Administración | High | TRA-META-04 |
| TRA-META-06 | Recibir el aviso automático de Meta cuando alguien quita el acceso | Desarrollo | Medium | TRA-META-07 |
| TRA-META-09 | Etapa 2: nivel Full de la Marketing API y permiso ads_management | Administración | Low | TRA-META-08 |
| TRA-META-11 | Permisos de la bandeja de mensajes | Desarrollo | Medium | TRA-META-08 |
| TRA-META-10 | Revisión anual de uso de datos | Administración | Low | TRA-META-08 |

### TRA-META-01 · Crear o revisar el portafolio comercial de la empresa

*Administración · Prioridad Highest*

**Criterios de aceptación**

- Portafolio con el nombre legal exacto, la web y el teléfono de la ficha
- Al menos dos administradores con verificación en dos pasos

**Depende de:** TRA-BAS-01

### TRA-META-02 · Enviar la verificación del negocio

*Administración · Prioridad Highest*

**Criterios de aceptación**

- Solicitud enviada desde Centro de seguridad con la Ficha RUC y el comprobante de dirección
- Se anotó en el panel Integraciones el estado «En revisión» y la fecha
- Si Meta pide otro documento, se responde en menos de 2 días hábiles

**Depende de:** TRA-META-01, TRA-BAS-02, TRA-BAS-04

### TRA-META-07 · Crear la app de Meta y configurarla

*Desarrollo · Prioridad Highest*

**Criterios de aceptación**

- App conectada al portafolio con casos de uso: Páginas, Instagram con inicio de sesión de Facebook y Marketing API
- Configurados: ícono, URLs de privacidad, términos y eliminación de datos, dirección de retorno /conexiones/callback/meta
- Marcada como Tech Provider
- El client ID y el secreto se cargaron en el panel Integraciones (modo prueba)

**Depende de:** TRA-LEG-02, TRA-BAS-06

### TRA-META-05 · Hacer al menos una llamada exitosa por permiso

*Desarrollo · Prioridad Highest*

**Criterios de aceptación**

- Con las cuentas de prueba, cada permiso de la pestaña Justificación tiene una llamada exitosa en los últimos 30 días
- Hecho al menos 2 días antes de enviar la revisión (Meta tarda en registrarlas)

**Depende de:** TRA-META-07, TRA-BAS-08

### TRA-META-03 · Grabar un video por permiso

*Desarrollo · Prioridad Highest*

**Criterios de aceptación**

- Videos según la pestaña Guiones de video: 1080p, sin audio, con subtítulos, interfaz en inglés
- Cada video muestra al usuario dando el permiso y el uso real de los datos

**Depende de:** TRA-META-07, TRA-BAS-05, TRA-BAS-07

### TRA-META-04 · Enviar la revisión de la app

*Administración · Prioridad Highest*

**Criterios de aceptación**

- Descripción distinta por permiso, copiada de la pestaña Justificación de permisos
- Instrucciones y usuario revisor para entrar a la versión de prueba
- Estado registrado en el panel Integraciones

**Depende de:** TRA-META-02, TRA-META-03, TRA-META-05

### TRA-META-08 · Pasar Meta a producción en el panel Integraciones

*Administración · Prioridad High*

**Criterios de aceptación**

- Revisión aprobada para todos los permisos de la etapa 1
- Versión de la API cargada y fecha de revisión anotada
- Una marca real conectada y sus métricas visibles

**Depende de:** TRA-META-04

### TRA-META-06 · Recibir el aviso automático de Meta cuando alguien quita el acceso

*Desarrollo · Prioridad Medium*

**Criterios de aceptación**

- Callback de eliminación de datos configurado y probado
- Al recibir el aviso, Plannio borra los datos de esa cuenta y enciende la condicional administrativa

**Depende de:** TRA-META-07

### TRA-META-09 · Etapa 2: nivel Full de la Marketing API y permiso ads_management

*Administración · Prioridad Low*

**Criterios de aceptación**

- 500 llamadas en 15 días y menos de 15 % de errores
- Revisión de ads_management aprobada

**Depende de:** TRA-META-08

### TRA-META-11 · Permisos de la bandeja de mensajes

*Desarrollo · Prioridad Medium*

**Criterios de aceptación**

- Permisos agregados a la app: pages_messaging, pages_read_user_content, instagram_manage_messages e instagram_manage_comments
- Una llamada exitosa por permiso con las cuentas de prueba y un video por permiso según la pestaña Guiones de video
- Revisión enviada y aprobada; la bandeja se habilita en el panel Integraciones solo después

**Depende de:** TRA-META-08

### TRA-META-10 · Revisión anual de uso de datos

*Administración · Prioridad Low*

**Criterios de aceptación**

- Fecha de vencimiento anotada en el calendario del área
- Revisión completada antes de que venza

**Depende de:** TRA-META-08

## TRA-GOO · Google: Cloud, GA4, YouTube, Google Business y Google Ads

Un proyecto de Google Cloud con su verificación cubre todos los productos de Google. Google Ads ya no usa token de desarrollador.

- **Prioridad:** Highest

| Clave | Resumen | Área | Prioridad | Depende de |
|---|---|---|---|---|
| TRA-GOO-01 | Crear el proyecto de Google Cloud de Plannio con facturación activa | Administración | Highest |  |
| TRA-GOO-05 | Confirmar la clasificación de cada permiso | Desarrollo | Highest | TRA-GOO-01 |
| TRA-GOO-02 | Verificar el dominio y la marca de la app | Desarrollo | Highest | TRA-GOO-01, TRA-LEG-02, TRA-BAS-04, TRA-BAS-06 |
| TRA-GOO-04 | Grabar el video de demostración de Google | Desarrollo | Highest | TRA-GOO-02, TRA-BAS-05, TRA-BAS-07 |
| TRA-GOO-03 | Enviar la verificación de permisos sensibles | Administración | Highest | TRA-GOO-04, TRA-GOO-05 |
| TRA-GOO-07 | Crear la cuenta de administrador (MCC) de Google Ads | Administración | High |  |
| TRA-GOO-06 | Habilitar la Google Ads API y pedir el nivel Basic | Desarrollo | High | TRA-GOO-02, TRA-GOO-07 |
| TRA-GOO-08 | Pedir acceso a la API de Google Business Profile | Administración | High | TRA-GOO-01, TRA-BAS-08 |
| TRA-GOO-09 | Confirmar la cuota de Google Business | Desarrollo | Medium | TRA-GOO-08 |
| TRA-GOO-10 | Pasar Google a producción en el panel Integraciones | Administración | High | TRA-GOO-03, TRA-GOO-06 |
| TRA-GOO-11 | Etapa 2: nivel Standard de Google Ads y funcionalidad mínima | Administración | Low | TRA-GOO-10 |
| TRA-GOO-13 | Agregar los permisos de Google Calendar para la agenda de demos | Desarrollo | High | TRA-GOO-05 |
| TRA-GOO-14 | Search Console y Google Analytics de plannio.pe | Administración | High | TRA-DOM-02, TRA-GOO-01 |
| TRA-GOO-12 | YouTube: pedir más cuota cuando haga falta | Administración | Low | TRA-GOO-10 |

### TRA-GOO-01 · Crear el proyecto de Google Cloud de Plannio con facturación activa

*Administración · Prioridad Highest*

**Criterios de aceptación**

- Proyecto creado con la cuenta de la empresa
- Facturación activa (no en prueba gratuita)
- Propietarios y editores con correos de la empresa

### TRA-GOO-05 · Confirmar la clasificación de cada permiso

*Desarrollo · Prioridad Highest*

**Criterios de aceptación**

- En «Acceso a datos» se anotó si analytics.readonly, youtube, business.manage y webmasters.readonly son sensibles o restringidos
- Si alguno es restringido, se avisa: exige una evaluación de seguridad anual con costo

**Depende de:** TRA-GOO-01

### TRA-GOO-02 · Verificar el dominio y la marca de la app

*Desarrollo · Prioridad Highest*

**Criterios de aceptación**

- plannio.pe verificado en Search Console (propiedad de dominio por DNS)
- Pantalla de consentimiento externa y en producción con nombre, logo, inicio y privacidad en el mismo dominio
- Verificación de marca aprobada y publicada antes de 7 días

**Depende de:** TRA-GOO-01, TRA-LEG-02, TRA-BAS-04, TRA-BAS-06

### TRA-GOO-04 · Grabar el video de demostración de Google

*Desarrollo · Prioridad Highest*

**Criterios de aceptación**

- Video en inglés según la pestaña Guiones de video, con el ID de cliente visible en la barra de direcciones
- Subido a YouTube como «no listado»

**Depende de:** TRA-GOO-02, TRA-BAS-05, TRA-BAS-07

### TRA-GOO-03 · Enviar la verificación de permisos sensibles

*Administración · Prioridad Highest*

**Criterios de aceptación**

- Justificación por permiso copiada de la pestaña Justificación de permisos
- Enlace del video incluido
- Estado registrado en el panel Integraciones

**Depende de:** TRA-GOO-04, TRA-GOO-05

### TRA-GOO-07 · Crear la cuenta de administrador (MCC) de Google Ads

*Administración · Prioridad High*

**Criterios de aceptación**

- Cuenta de administrador creada con la cuenta de la empresa
- Su número cargado en el panel Integraciones (login_customer_id)

### TRA-GOO-06 · Habilitar la Google Ads API y pedir el nivel Basic

*Desarrollo · Prioridad High*

**Criterios de aceptación**

- API habilitada en el proyecto (nivel Test)
- Nivel Basic solicitado desde la página de la Google Ads API en la consola y aprobado
- Una llamada al mes como mínimo para que el acceso no se revoque a los 90 días

**Depende de:** TRA-GOO-02, TRA-GOO-07

### TRA-GOO-08 · Pedir acceso a la API de Google Business Profile

*Administración · Prioridad High*

**Criterios de aceptación**

- Perfil verificado con más de 60 días y con sitio web identificado
- Formulario «Application for Basic API Access» enviado con el número del proyecto, desde un correo administrador del perfil

**Depende de:** TRA-GOO-01, TRA-BAS-08

### TRA-GOO-09 · Confirmar la cuota de Google Business

*Desarrollo · Prioridad Medium*

**Criterios de aceptación**

- La cuota del proyecto pasó de 0 a 300 consultas por minuto
- Se registró la fecha de aprobación

**Depende de:** TRA-GOO-08

### TRA-GOO-10 · Pasar Google a producción en el panel Integraciones

*Administración · Prioridad High*

**Criterios de aceptación**

- Verificación de permisos aprobada
- Una marca real con GA4, YouTube y Google Ads conectada y con datos

**Depende de:** TRA-GOO-03, TRA-GOO-06

### TRA-GOO-11 · Etapa 2: nivel Standard de Google Ads y funcionalidad mínima

*Administración · Prioridad Low*

**Criterios de aceptación**

- Revisión de la funcionalidad mínima exigida para herramientas de gestión
- Solicitud de Standard enviada con acceso de demostración

**Depende de:** TRA-GOO-10

### TRA-GOO-13 · Agregar los permisos de Google Calendar para la agenda de demos

*Desarrollo · Prioridad High*

**Criterios de aceptación**

- Google Calendar API habilitada en el mismo proyecto
- Permisos agregados en «Acceso a datos»: crear eventos con enlace de Meet en el calendario del asesor y leer su disponibilidad (libre/ocupado); anotado si Google los clasifica como sensibles
- Incluidos en el video de demostración (GOO-04) y en la verificación de permisos sensibles (GOO-03)
- Dirección de retorno https://app.plannio.pe/oauth/google-calendar/callback registrada

**Depende de:** TRA-GOO-05

### TRA-GOO-14 · Search Console y Google Analytics de plannio.pe

*Administración · Prioridad High*

**Criterios de aceptación**

- Propiedad de dominio plannio.pe verificada por DNS en Search Console y sitemap https://plannio.pe/sitemap.xml enviado
- Propiedad de GA4 creada para plannio.pe; su ID (G-…) cargado en Consola › SEO e IA
- La cuenta de servicio de Plannio tiene permiso de lectura en la propiedad (para el panel de métricas)

**Depende de:** TRA-DOM-02, TRA-GOO-01

### TRA-GOO-12 · YouTube: pedir más cuota cuando haga falta

*Administración · Prioridad Low*

**Criterios de aceptación**

- Se pide cuando las subidas superen el 80 % de las 100 diarias por una semana
- Formulario de auditoría y ampliación de cuota enviado

**Depende de:** TRA-GOO-10

## TRA-MSG · WhatsApp y SMS de la plataforma

Número oficial de WhatsApp de Plannio para confirmaciones, recordatorios y avisos al equipo, y proveedor de SMS de respaldo.

- **Prioridad:** High

| Clave | Resumen | Área | Prioridad | Depende de |
|---|---|---|---|---|
| TRA-WA-01 | Conseguir un número dedicado para WhatsApp de Plannio | Administración | High |  |
| TRA-WA-02 | Crear la cuenta de WhatsApp Business (WABA) en el portafolio de Meta | Administración | High | TRA-META-02, TRA-WA-01 |
| TRA-WA-03 | Registrar el número y el nombre visible | Administración | High | TRA-WA-02 |
| TRA-WA-04 | Conectar la API de WhatsApp a Plannio | Desarrollo | High | TRA-WA-03, TRA-META-07 |
| TRA-WA-05 | Enviar las plantillas a aprobación de Meta | Administración | High | TRA-WA-04 |
| TRA-WA-06 | Subir el límite de mensajes cuando haga falta | Administración | Low | TRA-WA-05 |
| TRA-SMS-01 | Contratar el proveedor de SMS y registrar el remitente | Administración | Medium |  |
| TRA-SMS-02 | Conectar el SMS a Plannio | Desarrollo | Medium | TRA-SMS-01 |

### TRA-WA-01 · Conseguir un número dedicado para WhatsApp de Plannio

*Administración · Prioridad High*

**Criterios de aceptación**

- Número que no esté usado en la app de WhatsApp ni en WhatsApp Business del celular
- Puede recibir un SMS o llamada para la verificación
- Anotado en Datos para formularios

### TRA-WA-02 · Crear la cuenta de WhatsApp Business (WABA) en el portafolio de Meta

*Administración · Prioridad High*

**Criterios de aceptación**

- WABA creada dentro del portafolio verificado de la empresa
- Método de pago agregado en el WhatsApp Manager
- Dos administradores con verificación en dos pasos

**Depende de:** TRA-META-02, TRA-WA-01

### TRA-WA-03 · Registrar el número y el nombre visible

*Administración · Prioridad High*

**Criterios de aceptación**

- Número verificado y registrado en la WABA
- Nombre visible «Plannio» aprobado por Meta
- Foto de perfil y descripción con la web plannio.pe

**Depende de:** TRA-WA-02

### TRA-WA-04 · Conectar la API de WhatsApp a Plannio

*Desarrollo · Prioridad High*

**Criterios de aceptación**

- Producto WhatsApp agregado a la app de Meta
- Usuario del sistema con token permanente y permisos whatsapp_business_messaging y whatsapp_business_management
- ID de la WABA, ID del número y token cargados en Consola › Correo y mensajería › WhatsApp
- Webhook https://app.plannio.pe/webhooks/whatsapp verificado y suscrito a messages y message_template_status_update

**Depende de:** TRA-WA-03, TRA-META-07

### TRA-WA-05 · Enviar las plantillas a aprobación de Meta

*Administración · Prioridad High*

**Criterios de aceptación**

- pln_demo_confirmacion, pln_demo_15m y pln_aviso_asesor enviadas desde Consola › Plantillas
- Categoría Utilidad e idioma es_PE
- Las tres aprobadas antes de activar la secuencia de demo

**Depende de:** TRA-WA-04

### TRA-WA-06 · Subir el límite de mensajes cuando haga falta

*Administración · Prioridad Low*

**Criterios de aceptación**

- Calidad del número en «Alta»
- Se pide el siguiente nivel cuando el envío diario supere el 80 % del límite durante una semana

**Depende de:** TRA-WA-05

### TRA-SMS-01 · Contratar el proveedor de SMS y registrar el remitente

*Administración · Prioridad Medium*

**Criterios de aceptación**

- Proveedor elegido (Twilio, Infobip u otro) con cobertura en los operadores del Perú
- Remitente o número de envío registrado según las reglas del proveedor para Perú
- Saldo inicial cargado y alerta de saldo bajo

### TRA-SMS-02 · Conectar el SMS a Plannio

*Desarrollo · Prioridad Medium*

**Criterios de aceptación**

- Credenciales cargadas en Consola › Correo y mensajería › SMS
- SMS de prueba recibido en un número de cada operador principal
- El paso «SMS de respaldo» de la secuencia de demo probado

**Depende de:** TRA-SMS-01

## TRA-TTK · TikTok: publicación y anuncios

Revisión de la app y auditoría de publicación directa. Sin auditoría, lo publicado queda privado.

- **Prioridad:** High

| Clave | Resumen | Área | Prioridad | Depende de |
|---|---|---|---|---|
| TRA-TTK-01 | Crear la app en TikTok for Developers | Desarrollo | High | TRA-LEG-02, TRA-BAS-04 |
| TRA-TTK-02 | Grabar los videos de TikTok en el entorno de prueba | Desarrollo | High | TRA-TTK-01, TRA-BAS-05 |
| TRA-TTK-03 | Enviar la revisión de la app de TikTok | Administración | High | TRA-TTK-02 |
| TRA-TTK-04 | Enviar la auditoría de publicación directa | Administración | High | TRA-TTK-03 |
| TRA-TTK-05 | Registrarse como desarrollador en TikTok API for Business | Administración | Medium | TRA-BAS-04 |

### TRA-TTK-01 · Crear la app en TikTok for Developers

*Desarrollo · Prioridad High*

**Criterios de aceptación**

- Productos: Login Kit, Content Posting API y Display API, con los permisos de la pestaña Justificación
- Dirección de retorno /conexiones/callback/tiktok y dominio verificado
- Client key y secreto cargados en el panel Integraciones

**Depende de:** TRA-LEG-02, TRA-BAS-04

### TRA-TTK-02 · Grabar los videos de TikTok en el entorno de prueba

*Desarrollo · Prioridad High*

**Criterios de aceptación**

- Entre 1 y 5 videos de máximo 50 MB según la pestaña Guiones de video
- Muestran la sección «Opciones de TikTok» completa

**Depende de:** TRA-TTK-01, TRA-BAS-05

### TRA-TTK-03 · Enviar la revisión de la app de TikTok

*Administración · Prioridad High*

**Criterios de aceptación**

- Web completa, política y términos visibles
- Estado registrado en el panel Integraciones

**Depende de:** TRA-TTK-02

### TRA-TTK-04 · Enviar la auditoría de publicación directa

*Administración · Prioridad High*

**Criterios de aceptación**

- Formulario con la estimación de cuentas que publicarán por día
- Al aprobarse, se marca en el panel y el editor deja de avisar que se publicará en privado

**Depende de:** TRA-TTK-03

### TRA-TTK-05 · Registrarse como desarrollador en TikTok API for Business

*Administración · Prioridad Medium*

**Criterios de aceptación**

- App de anuncios creada con su URL de autorización
- Estado registrado en el panel Integraciones

**Depende de:** TRA-BAS-04

## TRA-LIN · LinkedIn: páginas de empresa

Community Management API. Si LinkedIn rechaza la solicitud, no se puede volver a postular con la misma app: revisar todo antes de enviar.

- **Prioridad:** High

| Clave | Resumen | Área | Prioridad | Depende de |
|---|---|---|---|---|
| TRA-LIN-01 | Crear la página de LinkedIn de la empresa | Administración | High | TRA-BAS-01 |
| TRA-LIN-02 | Solicitar la Community Management API, nivel Development | Administración | High | TRA-LIN-01, TRA-LEG-02, TRA-BAS-03 |
| TRA-LIN-04 | Solicitar el nivel Standard | Desarrollo | Medium | TRA-LIN-02, TRA-BAS-05 |
| TRA-LIN-05 | Etapa 2: Advertising API | Administración | Low | TRA-LIN-04 |

### TRA-LIN-01 · Crear la página de LinkedIn de la empresa

*Administración · Prioridad High*

**Criterios de aceptación**

- Página con nombre legal, web y dirección de la ficha
- Un súper administrador con correo de la empresa

**Depende de:** TRA-BAS-01

### TRA-LIN-02 · Solicitar la Community Management API, nivel Development

*Administración · Prioridad High*

**Criterios de aceptación**

- App nueva sin otros productos, sin «Linked», «In» ni logos de LinkedIn en el nombre
- Nombre legal, dirección, web, política de privacidad y correo empresarial verificado
- El súper administrador de la página verificó la solicitud
- Caso de uso copiado de la pestaña Justificación de permisos

**Depende de:** TRA-LIN-01, TRA-LEG-02, TRA-BAS-03

### TRA-LIN-04 · Solicitar el nivel Standard

*Desarrollo · Prioridad Medium*

**Criterios de aceptación**

- Integración completa con datos de prueba
- Videos narrados y descargables por caso de uso (gestión y analítica de la página)

**Depende de:** TRA-LIN-02, TRA-BAS-05

### TRA-LIN-05 · Etapa 2: Advertising API

*Administración · Prioridad Low*

**Criterios de aceptación**

- Solicitud enviada desde la misma página verificada

**Depende de:** TRA-LIN-04

## TRA-CAN · Canva: integración para importar diseños

Integración pública de Canva Connect. No se edita mientras está en revisión.

- **Prioridad:** Medium

| Clave | Resumen | Área | Prioridad | Depende de |
|---|---|---|---|---|
| TRA-CAN-01 | Crear la integración pública de Canva | Desarrollo | Medium | TRA-LEG-02 |
| TRA-CAN-02 | Probar y enviar la integración a revisión | Administración | Medium | TRA-CAN-01, TRA-BAS-05 |
| TRA-CAN-03 | Pasar Canva a producción en el panel Integraciones | Administración | Medium | TRA-CAN-02 |

### TRA-CAN-01 · Crear la integración pública de Canva

*Desarrollo · Prioridad Medium*

**Criterios de aceptación**

- App «Public» creada (no se puede cambiar después)
- Permisos de lectura y exportación de diseños y dirección de retorno /conexiones/callback/canva
- Alojamiento de pago, no gratuito

**Depende de:** TRA-LEG-02

### TRA-CAN-02 · Probar y enviar la integración a revisión

*Administración · Prioridad Medium*

**Criterios de aceptación**

- Probado con usuario nuevo y existente de Canva
- Credenciales de prueba, video y cuestionario entregados en el ticket de Canva

**Depende de:** TRA-CAN-01, TRA-BAS-05

### TRA-CAN-03 · Pasar Canva a producción en el panel Integraciones

*Administración · Prioridad Medium*

**Criterios de aceptación**

- Un diseño real importado en una publicación

**Depende de:** TRA-CAN-02

## Cómo importar en Jira

1. Jira > Configuración del sistema > Importación externa > CSV, y elegir `jira_tramites.csv` (UTF-8, separado por comas).
2. Asignar las columnas: «Issue Id» → Issue Id; «Issue Type» → Tipo; «Summary» → Resumen; «Description» → Descripción; «Priority» → Prioridad; «Labels» → Etiquetas (separadas por espacio); «Parent» → Principal (épica); «Blocked by» → enlace «is blocked by».
3. Importar primero en un proyecto de prueba y revisar que las 9 épicas tengan sus tareas.
4. Asignar responsables y fechas dentro de Jira; el backlog no los trae a propósito.

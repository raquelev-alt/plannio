# Guía de credenciales

Qué clave falta, dónde se consigue, dónde se carga y qué permiso debe aprobar cada proveedor. Revisado en diciembre de 2026.

**Dónde se cargan.** En la Consola, en **Integraciones** (ingresa el superadministrador). Se guardan cifradas, no se vuelven a mostrar y el botón «Verificar» llama al proveedor de verdad. También se pueden poner en el `.env` del servidor. Si están en los dos sitios, vale lo de la Consola. Nunca van en el repositorio, en un chat ni en un correo.

**Tener la clave no es tener la cuenta conectada, y una cuenta conectada no siempre puede publicar.** Son tres pasos: 1) registrar la aplicación de Plannio en el proveedor, 2) que cada cliente autorice su cuenta con «Conectar», 3) que el proveedor apruebe los permisos.

## Lo más rápido para la presentación

1. **IA: una sola clave.** Claude (`ANTHROPIC_API_KEY`, en platform.claude.com) u OpenAI (`OPENAI_API_KEY`, en platform.openai.com). No necesita trámites: con saldo en la cuenta funciona al momento. El modelo por defecto de Claude, `claude-opus-5-6`, exige que la organización acepte 30 días de retención de datos; si no, escribe otro en `AI_MODEL`.
2. **Facebook e Instagram en modo de desarrollo.** Una app de Meta conecta sin revisión las cuentas de las personas que tengan un rol en la app. Sirve para una demostración con una página propia.
3. **YouTube en modo de prueba.** Google deja entrar a los usuarios de prueba que registres. Los videos quedan privados hasta que Google audite el proyecto.

El análisis con IA necesita métricas reales: con cuentas de ejemplo solamente, lo indica en la pantalla.

## Dirección de retorno

Regístrala igual, letra por letra: `PLANNIO_APP_URL` + `/conexiones/callback/` + `meta`, `google`, `tiktok` o `linkedin`.
En local: `http://localhost:8080/conexiones/callback/meta`. La Consola muestra la tuya con un botón para copiar. TikTok solo acepta `https`.

## Dirección pública para las fotos y los videos

`PLANNIO_MEDIA_PUBLIC_URL` debe ser una dirección `https` abierta a internet que llegue a esta API. Instagram, las fotos de TikTok y Google Business descargan el archivo desde ahí. **Con `localhost` esas publicaciones no se pueden enviar.** Facebook, YouTube, LinkedIn y los videos de TikTok no la necesitan, porque Plannio les sube el archivo.

## Meta: Facebook, Instagram y Meta Ads

Variables: `META_CLIENT_ID`, `META_CLIENT_SECRET`. Portal: <https://developers.facebook.com/apps/>

1. Crea una app de tipo Empresa y agrega «Inicio de sesión con Facebook para empresas».
2. Pega la dirección de retorno en «URI de redireccionamiento de OAuth válidos».
3. Copia el identificador y la clave secreta desde Configuración, Básica.

| Para | Permisos |
|---|---|
| Facebook | `pages_show_list`, `pages_read_engagement`, `read_insights`, `pages_manage_posts`, `business_management` |
| Instagram (cuenta profesional vinculada a una página) | `instagram_basic`, `instagram_manage_insights`, `instagram_content_publish` |
| Bandeja | `pages_read_user_content`, `pages_manage_engagement`, `instagram_manage_comments` |
| Meta Ads | `ads_read`, `ads_management` |

Aprobaciones: verificación del negocio y revisión de la app con acceso avanzado para cada permiso. Hasta entonces solo conectan personas con un rol en la app.

## Google: YouTube, Google Business Profile, Google Ads y Analytics

Variables: `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`. Portal: <https://console.cloud.google.com/apis/credentials>

1. Crea un proyecto y activa YouTube Data API v3, YouTube Analytics API, las API de Business Profile y Google Ads API.
2. Configura la pantalla de consentimiento y crea un ID de cliente OAuth de tipo «Aplicación web».
3. Pega la dirección de retorno en «URI de redireccionamiento autorizados».

| Para | Permisos |
|---|---|
| YouTube | `youtube.readonly`, `youtube.upload`, `yt-analytics.readonly` y, para los comentarios, `youtube.force-ssl` |
| Google Business Profile | `business.manage` |
| Google Ads | `adwords` |
| Analytics | `analytics.readonly` |

Aprobaciones: verificación de la app por permisos sensibles; auditoría de YouTube (sin ella los videos quedan privados); formulario de acceso a la API de Business Profile (hasta su aprobación la cuota es 0); nivel de acceso del proyecto en Google Ads.

## TikTok

Variables: `TIKTOK_CLIENT_KEY`, `TIKTOK_CLIENT_SECRET`. Portal: <https://developers.tiktok.com/apps/>

1. Crea una app con Login Kit y Content Posting API con publicación directa.
2. Registra la dirección de retorno (`https`).
3. Verifica el dominio de `PLANNIO_MEDIA_PUBLIC_URL` para publicar fotos.

Permisos: `user.info.basic`, `user.info.profile`, `user.info.stats`, `video.list`, `video.publish`.
Aprobaciones: revisión de la app y auditoría de Content Posting API. Sin la auditoría TikTok publica solo como «Solo yo», y Plannio lo muestra así.

## LinkedIn

Variables: `LINKEDIN_CLIENT_ID`, `LINKEDIN_CLIENT_SECRET`. Portal: <https://www.linkedin.com/developers/apps>

1. Crea una app asociada a una página de empresa verificada.
2. Solicita el producto Community Management API.
3. Pega la dirección de retorno en Auth, «Authorized redirect URLs».

Permisos: `rw_organization_admin`, `r_organization_social`, `w_organization_social`.
Aprobaciones: Community Management API, primero nivel de desarrollo y luego estándar.

## Otras cuentas que decide la empresa

- **Correo real:** `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD` y `MAIL_FROM_ADDRESS`. Sin ellas, en local los correos se ven en Mailpit y no llegan a nadie.
- **Pasarela de pagos y comprobantes electrónicos:** sin proveedor elegido. Contratar un plan crea la agencia en prueba y una solicitud para el equipo comercial; no se cobra ni se simula un cobro.

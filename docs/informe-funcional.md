# Informe de Plannio funcional

28 de diciembre de 2026. Rama `mejoras-plannio`.

**Resultado: 86 % construido y probado, 61 % funcionando hoy sin claves externas.** No se llega al 90 % real y verificable que pediste, porque ninguna red social ni la IA se han podido probar con el proveedor: no hay credenciales cargadas. El código que las llama está escrito según la documentación oficial y sus pruebas usan respuestas con ese formato, lo que no equivale a una verificación real.

## Qué necesito de ti

| Para | Clave | Trámite |
|---|---|---|
| Análisis con IA | `ANTHROPIC_API_KEY` **o** `OPENAI_API_KEY` | Ninguno; la cuenta debe tener saldo |
| Facebook, Instagram, Meta Ads | `META_CLIENT_ID`, `META_CLIENT_SECRET` | Con cuentas de personas que tengan un rol en la app funciona sin revisión |
| YouTube, Google Business, Google Ads | `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET` | Usuarios de prueba sin revisión; Business Profile y Google Ads piden aprobación |
| TikTok | `TIKTOK_CLIENT_KEY`, `TIKTOK_CLIENT_SECRET` | Revisión y auditoría; sin ella publica solo en privado |
| LinkedIn | `LINKEDIN_CLIENT_ID`, `LINKEDIN_CLIENT_SECRET` | Aprobación de Community Management API |
| Fotos en Instagram, TikTok y Google Business | `PLANNIO_MEDIA_PUBLIC_URL` | Una dirección `https` pública; `localhost` no sirve |

Se cargan en la Consola, en Integraciones. No las envíes por el chat. Los pasos están en `docs/guia-de-credenciales.md`.

## 1. Funcionalidades implementadas

- **IA:** análisis con Claude u OpenAI, en cola, con historial por marca y periodo, consumo, límites por plan y por marca, y manejo de clave inválida, límites, demora y respuesta incorrecta. Sin métricas reales no genera nada.
- **Conexiones:** autorización oficial de seis redes, elección de cuentas, tokens cifrados, renovación, desconexión, revocación y los seis estados que pediste.
- **Nueva publicación:** seis formatos de foto y video, varios archivos, progreso, miniatura, duración y reproductor. El envío distingue programada, enviada y confirmada por la red, con identificador, enlace, intentos y error.
- **Precios:** los tres planes y la marca adicional se leen del servidor. Los botones llevan a un registro real, sin pago simulado.
- **Pauta y crecimiento:** Meta Ads, Google Ads, Competidores, Hashtags y SmartLinks.
- **Bandeja y alertas:** comentarios, reseñas y respuestas por API; cinco tipos de alerta.
- **Consola, Integraciones:** carga cifrada y verificación de cada clave.

## 2. Archivos backend modificados

- `api/`: .dockerignore (nuevo), .env.example, Dockerfile
- `api/app/Ai/`: AiException.php (nuevo), AiResult.php, AiSettings.php (nuevo), AnalysisService.php, Completion.php (nuevo), FakeAiProvider.php, MetricsSnapshot.php (nuevo), NoMetricsException.php (nuevo)
- `api/app/Ai/Contracts/`: AiProvider.php
- `api/app/Ai/Jobs/`: AnalyzeBrandJob.php (nuevo)
- `api/app/Ai/Providers/`: AnthropicProvider.php (nuevo), HttpAiProvider.php (nuevo), OpenAiProvider.php (nuevo)
- `api/app/Connections/`: OAuthFlow.php (nuevo)
- `api/app/Connections/Jobs/`: CheckTokenExpiryJob.php
- `api/app/Console/Commands/`: StorageSetup.php (nuevo)
- `api/app/Growth/`: CompetitorSync.php (nuevo)
- `api/app/Http/Controllers/`: AuthController.php
- `api/app/Http/Controllers/Agency/`: AdsController.php (nuevo), CalendarController.php, ConnectionController.php, ContentController.php, GrowthController.php (nuevo), InboxController.php, InsightController.php, SettingsController.php, SmartLinkController.php (nuevo), WorkController.php
- `api/app/Http/Controllers/Console/`: ConsoleController.php, IntegrationController.php (nuevo)
- `api/app/Http/Controllers/Site/`: PublicConnectController.php (nuevo), PublicMediaController.php (nuevo), PublicSmartLinkController.php (nuevo), SiteController.php
- `api/app/Integrations/`: ConnectorRegistry.php, IntegrationSettings.php (nuevo), Requirements.php (nuevo)
- `api/app/Integrations/Contracts/`: AdsConnector.php (nuevo), InboxConnector.php (nuevo), PlatformConnector.php
- `api/app/Integrations/Data/`: ExternalAccount.php, ExternalConversation.php (nuevo), ExternalPost.php (nuevo), OAuthTokens.php, PublishRequest.php, PublishResult.php, PublishStatus.php (nuevo)
- `api/app/Integrations/Exceptions/`: PermissionException.php (nuevo), UnconfirmedPublishException.php (nuevo)
- `api/app/Integrations/Fake/`: FakeConnector.php
- `api/app/Integrations/Platforms/`: AbstractOAuthConnector.php, CanvaConnector.php, GoogleConnector.php, LinkedInConnector.php, MetaConnector.php, TikTokConnector.php
- `api/app/Media/`: FileResponse.php (nuevo), MediaFile.php (nuevo), MediaTools.php (nuevo), PublicMedia.php (nuevo)
- `api/app/Providers/`: AppServiceProvider.php
- `api/app/Publishing/`: MediaRules.php (nuevo), Readiness.php (nuevo)
- `api/app/Publishing/Jobs/`: ConfirmPublicationJob.php (nuevo), DispatchDuePublicationsJob.php, PublishVariantJob.php
- `api/app/Support/`: DataOrigin.php (nuevo), Leads.php (nuevo), MediaStore.php, Notify.php, RemoteFile.php, TokenVault.php
- `api/app/Sync/Jobs/`: EvaluateAlertsJob.php (nuevo), SyncAccountJob.php (nuevo), SyncAllAccountsJob.php (nuevo), SyncAllInboxesJob.php (nuevo), SyncCompetitorsJob.php (nuevo), SyncInboxJob.php (nuevo)
- `api/bootstrap/`: app.php
- `api/config/`: horizon.php, plannio.php, queue.php
- `api/docker/`: plannio.ini (nuevo)
- `api/routes/`: api.php, console.php
- `api/tests/`: Pest.php
- `api/tests/Feature/`: AccesoTest.php, BandejaYAlertasTest.php (nuevo), CalendarioReglasTest.php, ConexionesTest.php (nuevo), ConsolaTest.php, CrecimientoTest.php (nuevo), IaTest.php (nuevo), MediosTest.php (nuevo), PublicacionesTest.php, RolesAgenciaTest.php
- `api/tests/kit/`: run.php

## 3. Archivos frontend modificados

- `web/`: .dockerignore (nuevo), Dockerfile, next.config.ts
- `web/app/`: icon.svg (nuevo), layout.tsx, modulos.css, robots.ts, sitemap.ts
- `web/app/(auth)/elegir-agencia/`: page.tsx
- `web/app/(auth)/registro/`: page.tsx
- `web/app/(site)/`: page.tsx
- `web/app/(site)/comprar/`: page.tsx
- `web/app/(site)/legal/[doc]/`: page.tsx
- `web/app/(site)/libro-de-reclamaciones/`: page.tsx
- `web/app/(site)/p/[...slug]/`: page.tsx
- `web/app/(site)/precios/`: page.tsx
- `web/app/app/`: layout.tsx
- `web/app/app/bandeja/`: page.tsx
- `web/app/app/biblioteca/`: page.tsx
- `web/app/app/competidores/`: page.tsx (nuevo)
- `web/app/app/conexiones/`: page.tsx
- `web/app/app/configuracion/`: page.tsx
- `web/app/app/facturacion/`: page.tsx
- `web/app/app/google-ads/`: page.tsx (nuevo)
- `web/app/app/hashtags/`: page.tsx (nuevo)
- `web/app/app/ia/`: page.tsx
- `web/app/app/marcas/[id]/`: page.tsx
- `web/app/app/meta-ads/`: page.tsx (nuevo)
- `web/app/app/pendiente/[modulo]/`: page.tsx (eliminado)
- `web/app/app/resumen/`: page.tsx
- `web/app/app/smartlinks/`: page.tsx (nuevo)
- `web/app/conectar/[token]/`: page.tsx (nuevo)
- `web/app/conexiones/callback/[group]/`: page.tsx (nuevo)
- `web/app/consola/`: layout.tsx
- `web/app/consola/integraciones/`: page.tsx
- `web/app/consola/paginas/`: page.tsx
- `web/app/l/[slug]/`: beacon.tsx (nuevo), page.tsx (nuevo)
- `web/app/llms.txt/`: route.ts
- `web/app/portal/aprobar/`: page.tsx
- `web/app/portal/resumen/`: page.tsx
- `web/components/`: ads.tsx (nuevo), charts.tsx, connect.tsx (nuevo), content-detail.tsx, media-ui.tsx (nuevo), report.tsx, session.tsx, shell.tsx, ui.tsx
- `web/components/calendar/`: card.tsx
- `web/components/composer/`: editor.tsx, media.tsx, model.ts, preview.tsx
- `web/components/site/`: plans-retry.tsx (nuevo), sections.tsx, signup.tsx
- `web/components/site/gen/`: modules.tsx
- `web/e2e/`: aplicacion.spec.ts, calendario.spec.ts, crecimiento.spec.ts (nuevo), modulos.spec.ts, sitio-publico.spec.ts
- `web/e2e/archivos/`: falsa.jpg (nuevo), foto.jpg (nuevo), foto.png (nuevo), foto.webp (nuevo), video.mov (nuevo), video.mp4 (nuevo), video.webm (nuevo)
- `web/lib/`: connections.ts (nuevo), format.ts, site-server.ts (nuevo), site.ts, upload.ts (nuevo)

## 4. Cambios en la base de datos

Todo está en `database/schema_integraciones.sql`: solo agrega y se puede repetir. El esquema original no cambió y no se borró ningún dato.

- **Tablas nuevas:** `publish_events` (historial de cada envío), `ai_provider_settings`, `ai_brand_limits` y `competitor_notes`.
- **Columnas nuevas** en `content_variants`, `social_accounts`, `platform_integrations`, `ai_analyses`, `smartlinks`, `smartlink_buttons`, `smartlink_events`, `competitor_accounts`, `competitor_metrics_daily`, `inbox_messages` e `inbox_threads`.
- **Índices** para no duplicar mensajes ni alertas abiertas.

## 5. Variables de entorno

- **IA:** `AI_PROVIDER`, `AI_MODEL`, `AI_TIMEOUT`, `ANTHROPIC_API_KEY`, `OPENAI_API_KEY`.
- **Redes:** las de la tabla de arriba, más `META_API_VERSION`, `GOOGLE_ADS_API_VERSION`, `GOOGLE_ADS_LOGIN_CUSTOMER_ID` y `LINKEDIN_API_VERSION`, opcionales.
- **Archivos y enlaces:** `PLANNIO_MEDIA_MAX_MB`, `PLANNIO_MEDIA_PUBLIC_URL`, `PLANNIO_SMARTLINKS_URL`.
- **Pagos:** `PLANNIO_PAYMENTS_MODE=off`.

Si tu `.env` ya existe, compáralo con el nuevo `.env.example`. En una variable vacía no dejes un comentario en la misma línea, porque Docker lo toma como valor.

## 6. Pruebas ejecutadas

| Prueba | Resultado |
|---|---|
| Servidor (unidad, integración, API, permisos, ingreso, colas, precios) | 209 de 209 |
| Lógica base | 39 de 39 |
| Base de datos: aislamiento entre agencias, ampliación y acceso | Pasan |
| Navegador en computadora, 1440 px | 61 pruebas pasan |
| Navegador en tableta y celular, con accesibilidad | 28 pasan (14 y 14) |
| Recorrido de todas las pantallas con los 12 roles y el sitio público | Sin errores 500 ni enlaces rotos |
| Análisis de código y compilación | Sin errores |
| Docker: PostgreSQL, Redis, MinIO, correo local, colas, programador, API y web | Activos; páginas y planes responden 200 |

En la corrida completa de escritorio falló una prueba, la de arrastrar en el calendario: la tapaban tarjetas de corridas anteriores. La corregí y pasó seis veces seguidas. La imagen de la API para Docker se probó con una equivalente, porque la red de mi entorno bloquea los paquetes de la oficial.

## 7. Verificadas con servicios reales

PostgreSQL, Redis, el almacén de archivos S3 (MinIO) y el procesamiento de video. **Ningún proveedor externo:** ni redes, ni IA, ni correo a destinatarios reales, ni pagos.

## 8. Implementadas que esperan credenciales

Las seis redes, el envío real de publicaciones, la lectura de métricas, la Bandeja, Meta Ads, Google Ads, la lectura de competidores en Instagram y el análisis con IA.

## 9. Permisos y aprobaciones pendientes

- **Meta:** verificación del negocio y acceso avanzado para cada permiso.
- **Google:** verificación de la app, auditoría de YouTube, acceso a Business Profile y nivel de acceso en Google Ads.
- **TikTok:** revisión de la app y auditoría de publicación.
- **LinkedIn:** Community Management API.

## 10. Lo que no quedó resuelto

- **Los cambios no están en GitHub.** La cuenta conectada solo puede leer el repositorio.
- **No implementado:** mensajes directos, comentarios de LinkedIn y TikTok, Canva, carrusel en PDF de LinkedIn, ofertas y eventos de Google Business, reportes programados y su diseñador, pasarela de pagos y comprobantes, y logo y dominio propio de cada agencia.
- **Consola:** faltan blog, SEO, chatbot, secuencias, plantillas, boletines, mensajería y el editor visual de páginas. Se quitaron del menú.
- **Sin ejecutar:** la construcción de la imagen oficial de la API, la integración continua en GitHub y el despliegue en un servidor.

## 11. Porcentaje por módulo

Es mi estimación, no una medición. «Construido» es lo escrito y con pruebas. «Hoy» es lo comprobado de punta a punta sin claves externas.

| Módulo | Peso | Construido | Hoy | Clasificación |
|---|---:|---:|---:|---|
| Conexiones (6 redes) | 14 | 92 % | 30 % | Implementada, pendiente de credenciales |
| Nueva publicación y envío a redes | 14 | 90 % | 60 % | Implementada, pendiente de credenciales |
| Análisis con IA | 10 | 95 % | 25 % | Implementada, pendiente de credenciales |
| Calendario | 8 | 98 % | 98 % | Real y verificada |
| Bandeja | 6 | 75 % | 30 % | Implementada, pendiente de credenciales |
| Precios y registro | 5 | 95 % | 95 % | Real y verificada |
| Marcas y clientes | 5 | 90 % | 90 % | Real y verificada |
| Reportes | 5 | 60 % | 60 % | Parcial |
| Equipo, roles y permisos | 5 | 92 % | 92 % | Real y verificada |
| Portal del cliente y aprobaciones | 5 | 95 % | 95 % | Real y verificada |
| Consola de la plataforma | 5 | 70 % | 70 % | Parcial |
| Resumen y alertas | 4 | 90 % | 80 % | Real y verificada |
| Biblioteca | 4 | 90 % | 90 % | Real y verificada |
| SmartLinks | 4 | 95 % | 95 % | Real y verificada |
| Meta Ads | 4 | 85 % | 15 % | Implementada, pendiente de credenciales |
| Google Ads | 4 | 80 % | 15 % | Implementada, pendiente de credenciales |
| Facturación | 4 | 40 % | 40 % | Parcial |
| Competidores | 3 | 85 % | 70 % | Parcial |
| Hashtags | 3 | 90 % | 90 % | Real y verificada |
| Configuración | 3 | 65 % | 65 % | Parcial |
| Tareas | 2 | 90 % | 90 % | Real y verificada |

Clasificados como no implementados: los puntos de la sección 10.

## 12. Porcentaje global ponderado

**86 % construido y 61 % funcionando hoy.** El segundo sube a medida que se cargan claves y se comprueba cada red. La IA es lo más rápido de activar, pero necesita al menos una cuenta con métricas reales para generar un análisis.

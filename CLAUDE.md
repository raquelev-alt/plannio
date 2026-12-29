# Plannio · reglas para Claude

Plannio es un SaaS para agencias de marketing (similar a Metricool): gestiona redes sociales, anuncios, reportes con IA y un portal para los clientes de la agencia. Producto de GRUPO DE SOLUCIONES CREATIVAS (Perú).

## Fuentes de verdad (en este orden)
1. `api/database/schema.sql` + `api/database/schema_ampliacion.sql` — modelo de datos completo (160 tablas). Si algo choca con otro documento, manda el esquema.
2. Prototipo navegable Plannio v16 — cómo se ve y se comporta cada pantalla (ruta indicada en cada historia de Jira).
3. La historia de Jira que estás trabajando: alcance, reglas y criterios de aceptación.
4. `docs/kit-desarrollo.md` y `docs/modelo-de-datos.md`.

## Tecnología
- `api/`: Laravel 12, PHP 8.4, PostgreSQL 17, Redis 8, Laravel Horizon, Sanctum (SPA). Pruebas con Pest.
- `web/`: Next.js con TypeScript (App Router). Pruebas de extremo a extremo con Playwright + axe-core.
- Almacenamiento de archivos compatible con S3 (MinIO en desarrollo y en el VPS).
- PDF de reportes con **Gotenberg** (contenedor interno, no expuesto a internet).
- Correo con **Elastic Email** en producción (una cuenta de la plataforma para todas las agencias; Mailpit en desarrollo). Guarda el id de mensaje con `tenant_id`; las bajas las gestiona Plannio por agencia y marca.
- Dominios: plannio.pe (sitio de venta), app.plannio.pe (aplicación y OAuth), <agencia>.plannio.pe (portal), plannio.pe/l/ (SmartLinks), blog.plannio.pe (WordPress, fuera del repositorio). Nunca escribas un dominio en el código: usa variables de entorno.
- Mensajería de la plataforma por interfaces: `MailProvider` (Elastic Email, SMTP, Amazon SES, Brevo), `WhatsAppProvider` (Cloud API de Meta) y `SmsProvider`. Nunca llames a un proveedor directamente desde un controlador.
- CRM: el seguimiento comercial vive en el CRM de la empresa. Plannio envía eventos con patrón outbox (`crm_outbox`), reintentos e id único por evento. No construyas estados de seguimiento comercial en Plannio.
- Chatbot: responde solo con las fuentes configuradas (preguntas frecuentes, planes, páginas, blog); nunca inventa precios ni funciones.
- Secuencias: motor en cola (Horizon) con trabajos programados e idempotentes por paso; las definiciones publicadas son inmutables (`flow_versions`).
- Despliegue: primero VPS, luego nube. Todo en contenedores, sin estado local, configuración solo por variables de entorno.

## Reglas que nunca se rompen
- **Multi-agencia con RLS.** Toda tabla de agencia tiene `tenant_id`. Cada transacción fija `SET LOCAL app.tenant_id` (usa `TenantContext`). Los jobs reciben `tenant_id` y lo fijan. Las tablas de plataforma (sin `tenant_id`) solo las usa el rol `plannio_platform`. Nunca uses `plannio_platform` salvo en la consola del operador, el sitio público (planes, contenido, solicitudes, reclamaciones, agenda, chatbot, boletín), el despachador de publicaciones y la revisión de accesos.
- **Claves foráneas compuestas** `(tenant_id, x_id)`: no las simplifiques.
- **Tablas de solo inserción** (`audit_events`, `connection_events`, `publish_attempts`, `report_deliveries`, `ad_actions`, `ai_text_generations`, `flow_step_runs`, `consent_log`, `newsletter_sends`, `mail_events`, `wa_messages`, `sms_messages`, `crm_inbound_events`, `smartlink_events`, `ai_messages`, `legal_acceptances`, `plan_price_history`, `site_content_versions`, `cookie_consents`, `flow_versions`): nunca UPDATE ni DELETE.
- **Secretos cifrados** con `TokenVault`; nunca en registros ni respuestas de la API.
- **IA sobre datos**: la IA solo consulta mediante funciones de lectura controladas que respetan RLS y `brand_members`; nunca SQL libre.
- **Conectores**: todo el sistema habla con `PlatformConnector`; nunca llames a una red directamente desde un controlador o una pantalla. `FakeConnector` y la IA falsa solo se usan en `APP_ENV=testing`: en cualquier otro entorno, si falta una clave se explica (`NotConfiguredException`) y nunca se simula. Una publicación es «Publicada» solo cuando la red lo confirma (`ConfirmPublicationJob`). Las cuentas de ejemplo se reconocen con `DataOrigin`.
- **Autorización** en la API con policies (permiso del rol + acceso a la marca en `brand_members`). Ocultar botones en la web no reemplaza esto.
- **Concurrencia**: `brands` y `content_items` usan `lock_version`.
- **Cambios de esquema**: `schema.sql` no se toca; lo nuevo va en `schema_integraciones.sql`, solo aditivo e idempotente. Si una historia necesita tablas nuevas, agrégalas con `tenant_id`, RLS, `UNIQUE (tenant_id, id)` y claves compuestas, y amplía `pruebas_aislamiento.sql` o `pruebas_ampliacion.sql`.

## Interfaz
- Todo en español de Perú. Formatos es-PE: `12,345.6`, `S/ 1,250.00`, `12 nov 2026`, horas en la zona de la marca (por defecto `America/Lima`); en la base, UTC.
- La única referencia visual es el prototipo v16. Los estilos están en `docs/estilos.md`: acción `#3B5BFD`, texto `#0F172A`, secundarios `#475569` y `#64748B`, lienzo `#F8F9FA`, bordes `#E2E8F0`; Plus Jakarta Sans y JetBrains Mono para cifras; esquinas de 10 px; solo modo claro. No uses otros archivos de diseño.
- Hojas de estilo, en orden: `prototipo.css` (v16, no se edita) → `calendario.css` → `modulos.css` → `sitio.css` (público). Antes de crear una clase o animación, busca su nombre en las cuatro: comparten espacio.
- Piezas comunes: `components/kit.tsx` (periodo, indicadores, paneles, pestañas), `components/charts.tsx` (gráficos con teclado y tabla) y `components/report.tsx`.
- `#94A3B8` nunca para texto (contraste insuficiente).
- Cada pantalla tiene estados de carga (esqueleto), vacío (ilustración + acción) y error (mensaje + «Reintentar»).
- Acciones destructivas o reversibles muestran un aviso con «Deshacer».
- Accesibilidad WCAG 2.2 AA: etiquetas en campos, foco visible, botones de solo icono con `aria-label`, modales con foco atrapado y cierre con Escape.
- Debe funcionar en 390 px sin desplazamiento horizontal.
- Sitio público: igual que en el prototipo v16; prohibido publicar cifras, calificaciones, testimonios o sellos que no sean reales y comprobables.
- Marketing: solo a quien dio su consentimiento (guardar prueba en `consent_log`), enlace de baja en todo correo de marketing, envíos de marketing entre 8:00 y 21:00 hora de Lima.

## Cómo trabajar cada historia
1. Lee la historia completa de Jira y la pantalla del prototipo.
2. Propón un plan (archivos a crear o cambiar, migraciones, endpoints, componentes) y espera aprobación.
3. Escribe primero las pruebas de los criterios de aceptación.
4. Implementa hasta que pasen. Incluye una prueba de aislamiento entre agencias si tocas datos.
5. Corre `composer lint`, `composer stan`, `composer test`, `npm run lint`, `npm run test:e2e`.
6. Resume qué cambiaste, qué decisiones tomaste y qué quedó pendiente. Un pull request por historia, con la clave (por ejemplo `PUB-05`) en el título.

## Decisiones abiertas (no las tomes por tu cuenta: pregunta)
- Pasarela de pago para el cobro recurrente.
- Proveedor de facturación electrónica (OSE/PSE) para SUNAT.
- Proveedor de almacenamiento de archivos en la nube.
- Herramienta de captura de errores.
- Textos legales definitivos (los del prototipo son borradores) y herramienta anti-robots de los formularios públicos.
- Proveedor de SMS, número de WhatsApp de la plataforma y política para robots de IA de entrenamiento.
- Contrato de la API con el CRM (campos y eventos).
- Permisos adicionales de Meta y Google para la bandeja de mensajes (requieren ampliar los trámites).
- Límites por plan de competidores, hashtags y preguntas a la IA; fuentes de datos de competidores por red; plan de pago de la API de X.

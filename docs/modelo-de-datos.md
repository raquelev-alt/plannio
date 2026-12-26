# 01 · Modelo de datos

Plannio · kit de desarrollo. Describe `database/schema.sql` (núcleo) y, en la sección final, `database/schema_ampliacion.sql` (todo lo agregado hasta el prototipo v16): principios, el esquema en números y, por fase, cada tabla con su propósito, columnas clave y reglas. El esquema es la referencia; si este documento y `schema.sql` discrepan, manda `schema.sql`.

Archivos relacionados:

| Archivo | Contenido |
|---|---|
| `database/schema.sql` | Esquema completo de las fases 0 a 6, catálogos (planes, plataformas, formatos, métricas, fechas comerciales, permisos, roles) y funciones de apoyo |
| `database/pruebas_aislamiento.sql` | Pruebas con aserciones: claves foráneas compuestas, RLS forzado, aislamiento entre agencias, solo inserción, formatos por red, cuota de IA, condicional administrativa, reintentos, opciones de TikTok, secretos de integraciones |
| `database/schema_ampliacion.sql` | Ampliación: 84 tablas más y cambios a tablas existentes (se carga después de `schema.sql`) |
| `database/pruebas_ampliacion.sql` | Pruebas de la ampliación: aislamiento, solo inserción, citas sin cruces, Libro de Reclamaciones, documentos legales inmutables, último Superadministrador, consentimiento y outbox del CRM |
| `database/datos_prueba.sql` | Agencia demo con 5 marcas, cuentas en modo prueba, 90 días de métricas, campañas, GA4, calendario, cola de reintentos y consumo de IA |

## 1. El esquema en números

Conteos obtenidos del catálogo de PostgreSQL 16.15 después de cargar `schema.sql` en una base vacía (actualizados el 31-10-2026); no son estimaciones. El proyecto usará PostgreSQL 17; el esquema no usa nada exclusivo de la 16.

| Medida | Cantidad |
|---|---:|
| Tablas | 76 |
| Tablas de agencia (con `tenant_id`, RLS activado y forzado, política `tenant_isolation`) | 61 |
| Tablas de plataforma (sin RLS) | 15 |
| Claves foráneas | 179 |
| — compuestas `(tenant_id, x_id)` | 101 |
| Restricciones `CHECK` | 111 |
| Índices | 182 |
| Triggers | 40 |
| Columnas | 753 |
| Tablas de solo inserción | 6 |
| Permisos en el catálogo | 21 |
| Roles de sistema | 6 |
| Métricas definidas | 34 |
| Fechas comerciales y feriados de Perú | 18 |

Tablas por fase:

| Fase | Dominio | Etapa del producto | Tablas |
|---:|---|---|---:|
| 0 | Cimientos: agencias, planes, usuarios, roles, archivos, auditoría | 1 | 17 |
| 1 | Marcas y clientes | 1 | 4 |
| 2 | Conexiones con plataformas | 1 | 14 |
| 3 | Métricas y alertas | 1 (Search Console: 3) | 15 |
| 4 | Publicación | 1 | 11 |
| 5 | Reportes e IA | 1 | 8 |
| 6 | Operación de ads | 2 | 7 |

## 2. Principios

### 2.1 Multi-agencia en esquema compartido

Mismo patrón que Ayni HR y los demás SaaS:

- Una agencia es una fila de `tenants`. Toda tabla de agencia lleva `tenant_id uuid NOT NULL`.
- **RLS activado y forzado** en cada tabla de agencia, con la misma política:

```sql
CREATE POLICY tenant_isolation ON <tabla>
  USING      (tenant_id = current_tenant_id())
  WITH CHECK (tenant_id = current_tenant_id());
-- current_tenant_id() = NULLIF(current_setting('app.tenant_id', true), '')::uuid
```

- La aplicación fija la agencia al abrir cada transacción: `SET LOCAL app.tenant_id = '<uuid>'`. Sin ese valor la política devuelve cero filas y no lanza error; el middleware de Laravel sí debe lanzar excepción si falta.
- **Claves foráneas compuestas.** Cada tabla de agencia tiene `UNIQUE (tenant_id, id)` y las referencias son `FOREIGN KEY (tenant_id, x_id) REFERENCES x (tenant_id, id)`. Una fila no puede apuntar a otra agencia aunque falle el código.
- **Roles de base de datos.** `plannio_app` (sin `BYPASSRLS`) para la API y los trabajadores de cola; `plannio_platform` (`BYPASSRLS`) para la consola del operador y la creación de agencias. `plannio_app` solo lee los catálogos de plataforma y ve su agencia por la vista `current_tenant`; resuelve el subdominio o dominio propio con `resolve_tenant_id(host)`.
- Las RLS, los triggers y los permisos se aplican en un bloque final que recorre el catálogo: una tabla nueva con `tenant_id` queda protegida sin escribir su política a mano.

### 2.2 Agencia, cliente, marca y cuenta

```mermaid
erDiagram
  tenants ||--o{ clients : "atiende a"
  tenants ||--o{ brands : "gestiona"
  clients |o--o{ brands : "dueño de"
  brands ||--o{ social_accounts : "conecta"
  social_accounts ||--|| account_credentials : "guarda"
  brands ||--o{ brand_members : "asigna"
  memberships ||--o{ brand_members : "trabaja o ve"
  users ||--o{ memberships : "pertenece a"
```

- `clients` es la empresa cliente; `brands` es la marca, la unidad de trabajo, de cobro y de reporte. Una marca sin cliente es una **marca propia** de la agencia.
- `memberships` une a un usuario con una agencia y un rol. El mismo usuario puede pertenecer a varias agencias. Los usuarios del cliente también son memberships, con un rol de audiencia `client`.
- `brand_members` define qué marcas ve o trabaja cada membership (`manage`, `publish`, `view`, `approve`).
- `social_accounts` es una cuenta conectada (Instagram, Meta Ads, GA4...). Decisión del 31-10-2026: **todas las conexiones son directas** con la API oficial de cada red (`provider_code = 'direct'`); no se usa API unificada.
- `social_accounts.admin_action_required` + `admin_action_reason` es la **condicional de acción administrativa**: la enciende el job de revisión de accesos cuando un acceso vence o se revoca y no se puede renovar solo.

### 2.3 Publicación

```mermaid
erDiagram
  content_items ||--o{ content_item_media : "usa"
  media_assets ||--o{ content_item_media : "aparece en"
  content_items ||--o{ content_variants : "se publica como"
  social_accounts ||--o{ content_variants : "en la cuenta"
  content_variants ||--o{ publish_attempts : "intenta"
  content_variants |o--o| external_posts : "resulta en"
  content_items ||--o| content_recurrences : "se repite"
  content_items ||--o{ approval_requests : "pide aprobación"
  approval_requests ||--o{ approval_comments : "comentarios"
```

- `content_items` es lo que el equipo arma una vez: texto base, primer comentario, diseños, si requiere aprobación y si todas las redes salen a la misma hora.
- `content_variants` es una fila por cuenta: texto propio (nulo = usa el texto base), formato, botón de Google Business, **fecha y hora propias** y estado. Así se cubren «misma fecha para todas» y «fecha distinta por red».
- El formato se valida contra `platform_formats` con una clave foránea `(platform_code, format)`: un short de YouTube no se puede programar en Instagram.
- `scheduled_at` va en UTC; la interfaz convierte con la zona de la marca (`brands.timezone`, por defecto `America/Lima`). El índice `content_variants_due` es el que lee el despachador de publicaciones.
- `publish_attempts` registra cada intento con una `idempotency_key`, para que un reintento no publique dos veces.
- **Cola de reintentos en la base**: `content_variants.status = 'retrying'`, `attempts`, `max_attempts` (5) y `next_retry_at`. El despachador lee los índices `content_variants_due` y `content_variants_retry_due` cada minuto.
- `content_variant_tiktok_options` guarda lo que TikTok exige en la pantalla de publicación (privacidad sin valor por defecto, comentarios/dúos/stitch, contenido comercial, consentimiento).
- Arrastrar en el calendario es actualizar `scheduled_at` de las variantes de esa publicación.

### 2.4 Métricas

- Las métricas diarias se guardan en tablas angostas (`account_metrics_daily`, `post_metrics_daily`) con clave `(tenant_id, cuenta o post, fecha, métrica)`. Una métrica nueva es una fila en `metric_definitions`, no una columna.
- `metric_definitions.common_code` agrupa métricas equivalentes de distintas redes (`reach`, `followers`, `clicks`...) para el panel general y los reportes.
- Ads y GA4 tienen tablas anchas propias (`ad_metrics_daily`, `ga4_traffic_daily`, `gads_keyword_daily`) porque siempre se consultan juntas sus columnas.
- La sincronización hace *upsert* por la clave natural: correr dos veces el mismo día no duplica datos.
- **Rango de fechas libre**: todas las tablas diarias tienen la fecha en la clave, así que cualquier rango y su periodo anterior se consultan con el mismo índice.

### 2.5 Registros de solo inserción

Protegidos por el trigger `reject_mutation` (SQLSTATE `WL001`) y sin privilegios de `UPDATE`/`DELETE` para `plannio_app`: `audit_events`, `connection_events`, `publish_attempts`, `report_deliveries`, `ad_actions`, `ai_text_generations`.

### 2.6 Datos sensibles

- Tokens de acceso y secretos de las integraciones van en columnas `_enc` (`bytea`), cifradas por la aplicación antes de guardar: `account_credentials`, `design_tool_connections` y `platform_integrations`. La base nunca ve el token en claro.
- La aplicación lee la configuración de cada API por la vista `integration_settings` (sin secretos) y los secretos solo por la función `integration_secrets()`.
- Las credenciales están en una tabla aparte de `social_accounts` para que las pantallas de conexiones no las carguen.

### 2.7 Convenciones de columnas

| Elemento | Convención |
|---|---|
| Clave primaria | `id uuid DEFAULT gen_random_uuid()`; las tablas diarias usan clave natural |
| Estados y tipos cerrados | `text` + `CHECK (col IN (...))`, valores en inglés; nunca `ENUM` |
| Fechas | `…_at` es `timestamptz`; `…_on` es `date` |
| Dinero | `numeric(14,2)` con columna de moneda `char(3)` en la misma tabla |
| Marcas estándar | `created_at`, `updated_at` (trigger); `deleted_at` en lo que va a papelera; `lock_version` en `brands` y `content_items` |
| Borrado lógico | Índices únicos parciales (`WHERE deleted_at IS NULL`) |
| Concurrencia optimista | `UPDATE … WHERE id = ? AND lock_version = ?`; el trigger suma 1. Cero filas = otro usuario editó primero |
| Referencias polimórficas | `subject_type` + `subject_id` sin clave foránea, solo en auditoría, alertas y recomendaciones de IA |

## 3. Cómo cargar y comprobar

```bash
createdb plannio
psql -v ON_ERROR_STOP=1 -d plannio -f database/schema.sql
psql -v ON_ERROR_STOP=1 -d plannio -f database/pruebas_aislamiento.sql   # termina en «TODAS LAS PRUEBAS PASARON»
psql -v ON_ERROR_STOP=1 -d plannio -f database/datos_prueba.sql          # termina en «DATOS DE PRUEBA CARGADOS»
```

Las pruebas corren como `plannio_app` dentro de una transacción que se revierte. Comprueban: claves foráneas compuestas, RLS forzado en todas las tablas de agencia, que una agencia no ve ni escribe datos de otra, que no se puede referenciar una marca ajena conociendo su id, que sin agencia fijada no se ve nada, que el historial de conexión no se modifica, que un formato inválido para la red se rechaza, el `lock_version` y la cuenta de la cuota de IA.

## 4. Fase 0 · Cimientos

| Tabla | Para qué | Columnas clave | Reglas |
|---|---|---|---|
| `plans` [P] | Planes comerciales | `price_monthly`, `included_brands`, `extra_brand_price`, `max_users`, `ai_analyses_per_brand`, `includes_ads_operation`, `includes_white_label` | Precios validados: Inicial S/ 99 (3 marcas, 2 usuarios), Agencia S/ 299 (10, 5), Pro S/ 599 (25, ilimitados); marca adicional S/ 20 |
| `tenants` [P] | Agencias | `name`, `legal_name`, `tax_id` (RUC), `slug`, `status`, `timezone` | `slug` único (subdominio); RUC de 11 dígitos |
| `subscriptions` [P] | Plan vigente e historial | `plan_code`, `status`, `extra_brands`, `period_start/end` | Una sola suscripción vigente por agencia (índice parcial) |
| `users` [P] | Personas que inician sesión | `email`, `name`, `password_hash`, `mfa_enabled` | Correo único sin distinguir mayúsculas |
| `permissions` [P] | Catálogo de 21 permisos | `code`, `module` | |
| `system_roles` [P], `system_role_permissions` [P] | 6 roles base: dueño, administrador, analista, diseñador, cliente lector, cliente aprobador | `audience` (agency/client) | Se copian a cada agencia con `seed_tenant_defaults` |
| `roles`, `role_permissions` | Roles de la agencia (copia editable + propios) | `code`, `is_system` | |
| `memberships` | Usuario dentro de una agencia | `user_id`, `role_id`, `status` | Un usuario una vez por agencia |
| `invitations` | Invitaciones a personal o clientes | `email`, `role_id`, `brand_ids`, `token_hash`, `expires_at` | Se guarda la huella del token, no el token |
| `tenant_branding` | Logo y colores en panel, portal y PDF; dominio propio y remitente (marca blanca, etapa 3) | `display_name`, `logo_file_id`, `primary_color`, `custom_domain`, `sender_email` | Dominio propio único entre agencias |
| `tenant_usage_counters` | Uso mensual (marcas activas, análisis de IA, publicaciones, almacenamiento) | `metric`, `period_month`, `value` | Para límites de plan y facturación |
| `files` | Archivos: logos, subidas, diseños de Canva, PDF de reportes | `disk`, `path`, `mime_type`, `size_bytes`, `source` | |
| `audit_events` | Auditoría de negocio | `actor_id`, `action`, `subject_type/id`, `before`, `after` | Solo inserción |
| `notifications` | Avisos en la aplicación | `kind`, `title`, `link`, `read_at` | |
| `outbox_events` | Eventos para la cola (publicar, sincronizar, generar reporte) | `event_type`, `payload`, `available_at`, `processed_at` | |

`seed_tenant_defaults(tenant)` copia roles y permisos y crea las reglas de alerta por defecto. Es idempotente.

## 5. Fase 1 · Marcas y clientes

| Tabla | Para qué | Columnas clave | Reglas |
|---|---|---|---|
| `clients` | Empresa cliente | `name`, `tax_id`, `contact_*` | Borrado lógico |
| `brands` | Marca: unidad de trabajo, cobro y reporte | `client_id` (nulo = marca propia), `name`, `slug`, `color`, `timezone`, `status` | `lock_version`; `slug` único por agencia |
| `brand_members` | Quién trabaja o ve cada marca | `membership_id`, `access`, `receives_reports` | |
| `hashtag_sets` | Hashtags guardados por marca | `name`, `tags[]` | Máximo 60 por grupo |

## 6. Fase 2 · Conexiones

| Tabla | Para qué | Columnas clave | Reglas |
|---|---|---|---|
| `platforms` [P] | 12 plataformas (6 redes, 3 de ads, GA4, Search Console, Canva) | `kind`, `supports_publish`, `stage`, `text_limit` | El límite de caracteres alimenta el contador del editor |
| `connection_providers` [P] | Solo `direct` (sin API unificada) | | Se mantiene para no atar el código a un proveedor |
| `platform_formats` [P] | 16 formatos válidos por red | `platform_code`, `format`, `name` | Valida `content_variants.format` |
| `platform_access_applications` [P] | Seguimiento de los trámites de acceso directo de Plannio | `application_kind`, `status`, `next_step` | Pantalla «Trámites» del operador |
| `platform_integrations` [P] | Campos de cada API, listos para llenar: client ID, secreto cifrado, versión de API y fecha de revisión, dirección de retorno, permisos, topes diarios, estado del trámite y modo | `environment`, `use_fake_connector`, `client_secret_enc`, `api_version`, `redirect_uri`, `scopes[]`, `project_daily_publish_limit`, `account_daily_publish_limit`, `access_status`, `restriction_note` | No puede estar en producción con el conector de prueba; direcciones de retorno en gestiones.intelectalab.com |
| `social_accounts` | Cuenta conectada de una marca | `platform_code`, `external_account_id`, `status`, `token_expires_at`, `last_synced_at`, `admin_action_required`, `admin_action_reason`, `admin_action_since` | Única por plataforma e id externo; la condicional exige motivo; índices de vencimiento y de acción administrativa |
| `account_credentials` | Tokens de acceso | `access_token_enc`, `refresh_token_enc`, `scopes`, `expires_at` | **Sensible**, cifrado por la aplicación |
| `connection_requests` | Enlace enviado al cliente para conectar sus cuentas | `platform_codes[]`, `sent_to_email`, `token_hash`, `expires_at` | |
| `connection_events` | Historial: conectada, renovada, por vencer, vencida, revocada, aviso administrativo | `event`, `detail` | Solo inserción |
| `design_tool_connections` | Conexión a Canva por usuario | `external_user_id`, tokens `_enc` | **Sensible** |
| `sync_runs` | Cada ejecución de sincronización | `kind`, `status`, `range_start/end`, `rows_upserted`, `cursor` | Base para el monitoreo de «varias veces al día» |
| `ad_accounts` | Cuentas publicitarias | `external_id`, `currency`, `timezone` | |
| `ga4_properties` | Propiedades de GA4 | `property_id`, `conversion_events[]` | |
| `sc_sites` | Sitios de Search Console (etapa 3) | `site_url` | |

## 7. Fase 3 · Métricas y alertas

| Tabla | Para qué | Columnas clave | Reglas |
|---|---|---|---|
| `metric_definitions` [P] | 34 métricas con nombre en español y código común | `platform_code`, `common_code`, `unit`, `level`, `description`, `comparability_note`, `data_delay_hours` | Alimenta el glosario y los «?» del panel |
| `account_metrics_daily` | Métricas diarias de cuenta (incluye llamadas y rutas de Google Business) | `metric_on`, `metric_code`, `value` | Clave natural; *upsert* |
| `external_posts` | Publicaciones en las redes, hechas o no desde Plannio | `external_post_id`, `content_variant_id`, `published_at`, `format` | Enlaza la variante con su resultado |
| `post_metrics_daily` | Métricas por publicación | `metric_on`, `metric_code`, `value` | Ranking de «mejores publicaciones» |
| `gbp_reviews` | Reseñas de Google Business | `rating`, `comment`, `reply_text` | |
| `audience_activity` | Actividad de la audiencia por día y hora | `weekday`, `hour`, `score` | Base del botón «Usar mejor horario» |
| `ad_campaigns`, `ad_sets`, `ads` | Espejo de la estructura de anuncios | `external_id`, `status`, presupuestos, `targeting` | Estados tal como los da la plataforma |
| `ad_metrics_daily` | Inversión y resultados diarios | `level`, `spend`, `currency`, `impressions`, `clicks`, `results`, `result_type`, `conversions` | Un `CHECK` exige los ids que corresponden al nivel |
| `ga4_traffic_daily` | Visitas y conversiones por canal | `channel_group`, `source_medium`, `sessions`, `conversions` | |
| `sc_search_daily`, `sc_issues` | Búsquedas y alertas de Search Console (etapa 3) | `query`, `page`, `clicks`, `impressions`; `kind` (indexación, seguridad, sitemap) | |
| `alert_rules` | Reglas por agencia o marca | `kind`, `threshold`, `window_days`, `channel` | Reglas por defecto creadas al dar de alta la agencia |
| `alerts` | Alertas generadas | `severity` (positiva, info, advertencia, crítica), `title`, `detail` | Índice de alertas abiertas |

## 8. Fase 4 · Publicación

| Tabla | Para qué | Columnas clave | Reglas |
|---|---|---|---|
| `media_assets` | Diseños importados de Canva o subidos | `source`, `canva_design_id`, `kind`, medidas, `duration_seconds` | Si viene de Canva, guarda el id del diseño |
| `commercial_dates` [P] | 18 fechas comerciales y feriados de Perú | `kind`, `date_on`, `is_date_confirmed`, `idea_hint`, `notify_days_before` | Cyber Wow sin fecha confirmada (solo mes) |
| `custom_dates` | Fechas propias de la agencia o marca | `date_on`, `repeats_yearly` | |
| `content_items` | Publicación armada una vez | `base_text`, `first_comment`, `status`, `schedule_mode`, `same_schedule`, `approval_required` | `lock_version`; puede vincularse a una fecha comercial |
| `content_item_media` | Diseños de la publicación, en orden | `position` | Hasta 20 (carrusel) |
| `content_variants` | Una fila por cuenta: texto propio, formato, botón, fecha, estado y reintentos | `text_override`, `format`, `cta_type`, `scheduled_at`, `status`, `attempts`, `max_attempts`, `next_retry_at` | Formato válido para la red; programada exige fecha; reintentando exige próxima fecha |
| `content_variant_tiktok_options` | Opciones exigidas por TikTok | `creator_nickname`, `privacy_level`, `allow_comment/duet/stitch`, `is_commercial`, `commercial_your_brand`, `commercial_branded_content`, `consent_confirmed_at` | Contenido de marca no puede ser privado; comercial exige tipo |
| `content_recurrences` | Repetición semanal o mensual | `frequency`, `every_n`, `by_weekday[]`, `by_monthday`, `local_time`, `until_on` | |
| `publish_attempts` | Intentos de publicación | `attempt_no`, `idempotency_key`, `outcome`, `http_status`, `duration_ms`, `error_*` | Solo inserción |
| `approval_requests` | Pedido de aprobación al cliente | `status`, `decided_by`, `decided_at` | Una sola pendiente por publicación |
| `approval_comments` | Conversación de la aprobación | `body` | |

Estados de `content_items`: `draft` → `pending_approval` → (`changes_requested` ↺) → `scheduled` → `publishing` → `published` / `partially_published` / `failed`; `cancelled` desde cualquiera antes de publicar.

## 9. Fase 5 · Reportes e IA

| Tabla | Para qué | Columnas clave | Reglas |
|---|---|---|---|
| `report_schedules` | Programación por marca | `frequency`, `send_day`, `sections[]`, `compare_previous` | Secciones: redes, ads, GA4, IA, Search Console, publicaciones, reseñas |
| `report_recipients` | Destinatarios | `email` | |
| `reports` | Cada reporte generado (programado o por rango libre) | `period_start/end`, `status`, `file_id`, `ai_analysis_id` | Listo o enviado exige PDF |
| `report_deliveries` | Envíos por correo | `outcome`, `provider_message_id` | Solo inserción |
| `ai_model_prices` [P] | Precio por millón de tokens de cada modelo | `input_usd_per_mtok`, `output_usd_per_mtok`, `valid_from`, `is_test_data` | Filas iniciales son datos de prueba |
| `ai_analyses` | Análisis con IA | `model_provider` (Claude u OpenAI), `model_name`, periodo, `summary`, `worked`, `not_worked`, tokens y costo | Cuota de 4 por marca y mes: `ai_analyses_used(marca, mes)` |
| `ai_recommendations` | Recomendaciones de cada análisis | `kind`, `stage_required`, `status` | Las que requieren operar ads quedan con `stage_required = 2` |
| `ai_text_generations` | Uso de IA para textos (adaptar a cada red, ideas) | `purpose`, tokens | Solo inserción; no cuenta para la cuota de análisis |

## 10. Fase 6 · Operación de ads (etapa 2)

| Tabla | Para qué | Columnas clave | Reglas |
|---|---|---|---|
| `audiences` | Biblioteca de públicos por marca | `kind`, `targeting`, `external_audience_id` | `ad_sets.audience_id` la referencia |
| `promotions` | Promocionar una publicación orgánica | `objective`, `budget_total`, fechas, `status`, `ai_recommendation_id` | Guarda si vino de una recomendación |
| `gads_keywords`, `gads_keyword_daily` | Palabras clave y rendimiento diario | `keyword_text`, `match_type`; `cost`, `conversions` | |
| `gads_search_terms` | Búsquedas reales por periodo | `term`, `clicks`, `cost`, `conversions` | |
| `negative_keyword_suggestions` | Negativas sugeridas por la IA | `term`, `reason`, `status` | Una sugerencia abierta por término |
| `ad_actions` | Acciones hechas desde Plannio sobre anuncios | `action`, `payload`, `outcome` | Solo inserción |

## 11. Tablas que no existen a propósito

- **Colas, caché y sesiones**: viven en Redis.
- **Calendario**: se arma desde `content_variants`, `commercial_dates` y `custom_dates`.
- **Mejor horario**: se calcula de `audience_activity`; no se guarda una sugerencia fija.
- **Totales del panel** (alcance del mes, inversión): se calculan de las tablas diarias; si hace falta rapidez, se agregan vistas materializadas, no columnas de total.

## 12. Decisiones por confirmar

1. **Particionado de las tablas diarias.** Con muchas marcas, `account_metrics_daily`, `post_metrics_daily` y `ad_metrics_daily` crecerán rápido. Propuesta: particionar por mes en producción cuando superen unos millones de filas.
2. **Retención de métricas.** ¿Cuántos meses se guardan? Propuesta: 25 meses, para comparar con el mismo mes del año anterior.
3. **Lectura de `users` por la aplicación.** `plannio_app` necesita leer `users` para iniciar sesión; conviene limitarlo con una función de búsqueda por correo en lugar de `SELECT` directo.
4. **Fechas comerciales.** Las 18 cargadas deben revisarse cada año; Cyber Wow se confirma cuando se anuncie.
5. **Moneda.** Los planes se cobran en soles; las cuentas de anuncios pueden estar en dólares. Los reportes muestran la moneda de cada cuenta, sin convertir.


## Ampliación (schema_ampliacion.sql)

Se carga después de `schema.sql`. Con ambos archivos, el catálogo de PostgreSQL 16 da (01-11-2026): **160 tablas**, **89 tablas de agencia** con RLS activado y forzado, **20 tablas de solo inserción**, 286 claves foráneas y 3 vistas.

**Cambios a tablas existentes:** `users` (secreto TOTP cifrado y códigos de respaldo), `tenants` (paso de bienvenida), `plans` (meses gratis del anual, visible, destacado único, límites y funciones), `content_items.ai_generated`, `report_recipients` (origen agencia/cliente, estado, quién lo agregó), `report_deliveries.recipient_id`, `report_schedules.template_id`, `reports` (plantilla y nota de la agencia) y más proveedores en `design_tool_connections`.

**Tablas de agencia nuevas (con `tenant_id`, RLS y claves compuestas):**

| Grupo | Tablas |
|---|---|
| Cuenta y avisos | `notification_preferences`, `push_subscriptions`, `tenant_api_keys` |
| Facturación | `invoices` (boleta, factura y nota de crédito; total = subtotal + IGV), `coupon_redemptions` (un cupón una vez por agencia), `legal_acceptances` (solo inserción) |
| Bandeja | `inbox_threads`, `inbox_messages` |
| Reportes | `report_templates` (una por defecto), `report_template_blocks`, `report_email_settings`, `report_share_links` |
| Crecimiento | `competitor_accounts`, `competitor_metrics_daily`, `competitor_posts`, `smartlinks` (dirección única en la plataforma), `smartlink_buttons`, `smartlink_events` (solo inserción), `tracked_hashtags`, `hashtag_metrics_daily`, `hashtag_top_posts`, `campaigns`, `campaign_items` (exactamente un contenido o un anuncio), `ai_conversations`, `ai_messages` (solo inserción) |
| Equipo | `tasks` (con `lock_version`), `external_reviewers`, `content_thread_parts` (hasta 10 partes) |

**Tablas de plataforma nuevas (sin `tenant_id`, solo `plannio_platform`; la aplicación de agencia no las ve, salvo `coupons` y `legal_documents` en lectura):**

| Grupo | Tablas y reglas |
|---|---|
| Consola | `platform_staff` (trigger: siempre queda un Superadministrador activo), `platform_role_permissions`, `plan_price_history` (solo inserción), `coupons` |
| Sitio | `company_profile` (una fila; RUC 10/20), `site_content` y `site_content_versions` (historial), `site_images`, `success_cases` (autorización con fecha), `pages`, `page_blocks`, `redirects`, `seo_settings` (formatos de GA4 y píxel), `blog_settings`, `blog_categories`, `blog_excluded_tags`, `blog_posts_cache` |
| Legal | `legal_documents` (versión publicada inmutable por trigger), `cookie_consents` (solo inserción), `complaints` y `complaint_counters` (correlativo por año sin saltos `AAAA-000001`, apoderado si es menor, respuesta mínima de 20 caracteres, no se borran antes de 2 años) |
| Interesados | `leads` (tipo demo, consulta, chatbot o ventana de salida; UTM; consentimiento; estado del envío al CRM) |
| Agenda | `advisors`, `advisor_blocks`, `advisor_google_connections` (tokens cifrados), `agenda_settings`, `demo_bookings` (restricción de exclusión: un asesor no tiene dos citas activas que se crucen) |
| Secuencias y plantillas | `flows`, `flow_versions` (inmutables), `flow_enrollments` (una inscripción activa por persona y versión), `flow_step_runs` (solo inserción, clave de idempotencia), `message_templates`, `wa_template_status` |
| Boletín | `subscriber_lists`, `subscribers` (activo solo si confirmó), `list_memberships`, `consent_log` (solo inserción), `newsletters`, `newsletter_sends` (solo inserción) |
| Mensajería | `platform_mail_settings`, `mail_events`, `platform_whatsapp_settings`, `wa_messages`, `platform_sms_settings`, `sms_messages`, `internal_alert_settings` (los registros de envíos son de solo inserción) |
| Métricas | `site_pageviews_daily`, `site_events_daily` (agregados por día, sin datos personales) |
| Chatbot y ventana de salida | `chatbot_settings`, `chat_conversations`, `chat_messages` (se borran a los 6 meses), `exit_popup_settings` (cupón o guía obligatorios según la oferta), `exit_popup_events_daily` |
| CRM | `crm_settings` (credenciales cifradas; vista `crm_status` sin secretos), `crm_outbox` (patrón outbox, `event_id` único, hasta 5 intentos), `crm_inbound_events` (solo inserción) |

Datos iniciales que carga la ampliación: perfil de la empresa, permisos de los 6 roles de plataforma, SEO, blog, agenda, listas del boletín, proveedores de mensajería, chatbot, ventana de salida, CRM (apagado) y las 3 secuencias en borrador.

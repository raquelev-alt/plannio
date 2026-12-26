-- =====================================================================
-- Plannio · esquema de base de datos (PostgreSQL 16+)
-- Gestor de redes sociales, ads e IA para agencias. Multi-agencia en
-- esquema compartido con RLS forzado y claves foráneas compuestas.
-- Referencia para escribir las migraciones de Laravel; no se ejecuta
-- en producción tal cual.
-- =====================================================================
SET client_min_messages = warning;
CREATE EXTENSION IF NOT EXISTS pgcrypto;

DO $$ BEGIN
  IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'plannio_app') THEN
    CREATE ROLE plannio_app NOLOGIN NOBYPASSRLS;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'plannio_platform') THEN
    CREATE ROLE plannio_platform NOLOGIN BYPASSRLS;
  END IF;
END $$;

-- ---------------------------------------------------------------------
-- Funciones comunes
-- ---------------------------------------------------------------------
CREATE OR REPLACE FUNCTION set_updated_at() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN NEW.updated_at := now(); RETURN NEW; END $$;

CREATE OR REPLACE FUNCTION bump_lock_version() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN NEW.lock_version := OLD.lock_version + 1; RETURN NEW; END $$;

-- Tablas de solo inserción: cualquier UPDATE/DELETE/TRUNCATE falla con WL001
CREATE OR REPLACE FUNCTION reject_mutation() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
  RAISE EXCEPTION 'La tabla % es de solo inserción', TG_TABLE_NAME USING ERRCODE = 'WL001';
END $$;

CREATE OR REPLACE FUNCTION current_tenant_id() RETURNS uuid LANGUAGE sql STABLE AS $$
  SELECT NULLIF(current_setting('app.tenant_id', true), '')::uuid
$$;

-- =====================================================================
-- FASE 0 · CIMIENTOS (plataforma, agencias, usuarios, permisos)
-- =====================================================================

-- [P] Planes comerciales (precios validados el 31-10-2026)
CREATE TABLE plans (
  code                    text PRIMARY KEY,
  name                    text NOT NULL,
  price_monthly           numeric(14,2) NOT NULL CHECK (price_monthly >= 0),
  currency                char(3) NOT NULL DEFAULT 'PEN',
  included_brands         integer NOT NULL CHECK (included_brands > 0),
  extra_brand_price       numeric(14,2) NOT NULL DEFAULT 20,
  max_users               integer CHECK (max_users IS NULL OR max_users > 0),  -- nulo = ilimitados
  ai_analyses_per_brand   integer NOT NULL DEFAULT 4,
  includes_ads_operation  boolean NOT NULL DEFAULT false,                      -- etapa 2
  includes_white_label    boolean NOT NULL DEFAULT false,                      -- etapa 3
  is_active               boolean NOT NULL DEFAULT true,
  created_at              timestamptz NOT NULL DEFAULT now(),
  updated_at              timestamptz NOT NULL DEFAULT now()
);

-- [P] Agencias (organizaciones). Cada agencia es un tenant.
CREATE TABLE tenants (
  id           uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  name         text NOT NULL,
  legal_name   text,
  tax_id       varchar(11) CHECK (tax_id IS NULL OR tax_id ~ '^[0-9]{11}$'),   -- RUC
  slug         text NOT NULL UNIQUE CHECK (slug ~ '^[a-z0-9-]{3,40}$'),
  status       text NOT NULL DEFAULT 'trial' CHECK (status IN ('trial','active','past_due','suspended','cancelled')),
  country      char(2) NOT NULL DEFAULT 'PE',
  timezone     text NOT NULL DEFAULT 'America/Lima',
  locale       text NOT NULL DEFAULT 'es-PE',
  created_at   timestamptz NOT NULL DEFAULT now(),
  updated_at   timestamptz NOT NULL DEFAULT now()
);

-- [P] Suscripción vigente e historial de cada agencia
CREATE TABLE subscriptions (
  id             uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id      uuid NOT NULL REFERENCES tenants(id),
  plan_code      text NOT NULL REFERENCES plans(code),
  status         text NOT NULL CHECK (status IN ('trialing','active','past_due','cancelled','expired')),
  extra_brands   integer NOT NULL DEFAULT 0 CHECK (extra_brands >= 0),
  period_start   date NOT NULL,
  period_end     date NOT NULL CHECK (period_end >= period_start),
  trial_ends_at  timestamptz,
  cancelled_at   timestamptz,
  created_at     timestamptz NOT NULL DEFAULT now(),
  updated_at     timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX ON subscriptions (tenant_id, period_end DESC);
CREATE UNIQUE INDEX subscriptions_one_current ON subscriptions (tenant_id) WHERE status IN ('trialing','active','past_due');

-- [P] Usuarios (una persona puede pertenecer a varias agencias)
CREATE TABLE users (
  id                 uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  email              text NOT NULL,
  name               text NOT NULL,
  password_hash      text,                       -- nulo si entra solo con proveedor externo
  phone              text,
  locale             text NOT NULL DEFAULT 'es-PE',
  is_platform_admin  boolean NOT NULL DEFAULT false,
  mfa_enabled        boolean NOT NULL DEFAULT false,
  email_verified_at  timestamptz,
  last_login_at      timestamptz,
  created_at         timestamptz NOT NULL DEFAULT now(),
  updated_at         timestamptz NOT NULL DEFAULT now(),
  deleted_at         timestamptz
);
CREATE UNIQUE INDEX users_email_unique ON users (lower(email)) WHERE deleted_at IS NULL;

-- [P] Catálogo de permisos
CREATE TABLE permissions (
  code         text PRIMARY KEY,
  module       text NOT NULL,
  description  text NOT NULL
);

-- [P] Roles de sistema que se copian a cada agencia
CREATE TABLE system_roles (
  code         text PRIMARY KEY,
  name         text NOT NULL,
  audience     text NOT NULL CHECK (audience IN ('agency','client')),
  description  text NOT NULL
);
CREATE TABLE system_role_permissions (
  role_code        text NOT NULL REFERENCES system_roles(code),
  permission_code  text NOT NULL REFERENCES permissions(code),
  PRIMARY KEY (role_code, permission_code)
);

-- Roles de la agencia (copia editable de los de sistema + propios)
CREATE TABLE roles (
  id          uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id   uuid NOT NULL REFERENCES tenants(id),
  code        text NOT NULL,
  name        text NOT NULL,
  audience    text NOT NULL CHECK (audience IN ('agency','client')),
  is_system   boolean NOT NULL DEFAULT false,
  created_at  timestamptz NOT NULL DEFAULT now(),
  updated_at  timestamptz NOT NULL DEFAULT now(),
  UNIQUE (tenant_id, id),
  UNIQUE (tenant_id, code)
);
CREATE TABLE role_permissions (
  tenant_id        uuid NOT NULL REFERENCES tenants(id),
  role_id          uuid NOT NULL,
  permission_code  text NOT NULL REFERENCES permissions(code),
  PRIMARY KEY (tenant_id, role_id, permission_code),
  FOREIGN KEY (tenant_id, role_id) REFERENCES roles (tenant_id, id) ON DELETE CASCADE
);

-- Pertenencia de un usuario a una agencia (personal o usuario de cliente)
CREATE TABLE memberships (
  id           uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id    uuid NOT NULL REFERENCES tenants(id),
  user_id      uuid NOT NULL REFERENCES users(id),
  role_id      uuid NOT NULL,
  status       text NOT NULL DEFAULT 'active' CHECK (status IN ('invited','active','disabled')),
  joined_at    timestamptz,
  created_at   timestamptz NOT NULL DEFAULT now(),
  updated_at   timestamptz NOT NULL DEFAULT now(),
  UNIQUE (tenant_id, id),
  UNIQUE (tenant_id, user_id),
  FOREIGN KEY (tenant_id, role_id) REFERENCES roles (tenant_id, id)
);
CREATE INDEX ON memberships (user_id);

-- Invitaciones por correo (personal de la agencia o usuarios del cliente)
CREATE TABLE invitations (
  id                  uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id           uuid NOT NULL REFERENCES tenants(id),
  email               text NOT NULL,
  role_id             uuid NOT NULL,
  brand_ids           uuid[] NOT NULL DEFAULT '{}',   -- marcas a las que tendrá acceso
  token_hash          text NOT NULL UNIQUE,
  invited_by          uuid NOT NULL,
  expires_at          timestamptz NOT NULL,
  accepted_at         timestamptz,
  revoked_at          timestamptz,
  created_at          timestamptz NOT NULL DEFAULT now(),
  UNIQUE (tenant_id, id),
  FOREIGN KEY (tenant_id, role_id) REFERENCES roles (tenant_id, id),
  FOREIGN KEY (tenant_id, invited_by) REFERENCES memberships (tenant_id, id)
);

-- Identidad visual de la agencia: logo y colores en panel, portal y reportes;
-- dominio propio y remitente solo con marca blanca (etapa 3)
CREATE TABLE tenant_branding (
  id                   uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id            uuid NOT NULL REFERENCES tenants(id),
  display_name         text NOT NULL,
  logo_file_id         uuid,
  primary_color        char(7) CHECK (primary_color IS NULL OR primary_color ~ '^#[0-9A-Fa-f]{6}$'),
  report_footer        text,
  custom_domain        text,
  domain_verified_at   timestamptz,
  sender_email         text,
  sender_verified_at   timestamptz,
  created_at           timestamptz NOT NULL DEFAULT now(),
  updated_at           timestamptz NOT NULL DEFAULT now(),
  UNIQUE (tenant_id, id),
  UNIQUE (tenant_id)
);
CREATE UNIQUE INDEX tenant_branding_domain ON tenant_branding (lower(custom_domain)) WHERE custom_domain IS NOT NULL;

-- Contadores de uso por mes (marcas activas, análisis de IA, publicaciones, almacenamiento)
CREATE TABLE tenant_usage_counters (
  tenant_id     uuid NOT NULL REFERENCES tenants(id),
  metric        text NOT NULL CHECK (metric IN ('active_brands','ai_analyses','ai_text_generations','posts_published','storage_mb','api_calls')),
  period_month  date NOT NULL CHECK (extract(day FROM period_month) = 1),
  value         bigint NOT NULL DEFAULT 0 CHECK (value >= 0),
  updated_at    timestamptz NOT NULL DEFAULT now(),
  PRIMARY KEY (tenant_id, metric, period_month)
);

-- Archivos (logos, subidas, PDF de reportes, diseños importados)
CREATE TABLE files (
  id            uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id     uuid NOT NULL REFERENCES tenants(id),
  disk          text NOT NULL DEFAULT 's3',
  path          text NOT NULL,
  original_name text NOT NULL,
  mime_type     text NOT NULL,
  size_bytes    bigint NOT NULL CHECK (size_bytes >= 0),
  checksum_sha256 char(64),
  source        text NOT NULL CHECK (source IN ('upload','canva','generated','imported')),
  uploaded_by   uuid,
  created_at    timestamptz NOT NULL DEFAULT now(),
  deleted_at    timestamptz,
  UNIQUE (tenant_id, id),
  FOREIGN KEY (tenant_id, uploaded_by) REFERENCES memberships (tenant_id, id)
);
ALTER TABLE tenant_branding ADD FOREIGN KEY (tenant_id, logo_file_id) REFERENCES files (tenant_id, id);

-- Auditoría de negocio (solo inserción)
CREATE TABLE audit_events (
  id             uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id      uuid NOT NULL REFERENCES tenants(id),
  actor_id       uuid,                      -- membership; nulo = sistema
  action         text NOT NULL,             -- p. ej. content.approved, connection.revoked
  subject_type   text NOT NULL,
  subject_id     uuid,
  before         jsonb,
  after          jsonb,
  ip             inet,
  occurred_at    timestamptz NOT NULL DEFAULT now(),
  UNIQUE (tenant_id, id),
  FOREIGN KEY (tenant_id, actor_id) REFERENCES memberships (tenant_id, id)
);
CREATE INDEX ON audit_events (tenant_id, subject_type, subject_id);
CREATE INDEX ON audit_events (tenant_id, occurred_at DESC);

-- Notificaciones en la aplicación
CREATE TABLE notifications (
  id             uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id      uuid NOT NULL REFERENCES tenants(id),
  membership_id  uuid NOT NULL,
  kind           text NOT NULL,             -- approval_requested, connection_expiring, report_sent...
  title          text NOT NULL,
  body           text,
  link           text,
  read_at        timestamptz,
  created_at     timestamptz NOT NULL DEFAULT now(),
  UNIQUE (tenant_id, id),
  FOREIGN KEY (tenant_id, membership_id) REFERENCES memberships (tenant_id, id) ON DELETE CASCADE
);
CREATE INDEX ON notifications (tenant_id, membership_id) WHERE read_at IS NULL;

-- Outbox de eventos para los trabajadores de cola
CREATE TABLE outbox_events (
  id            uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id     uuid NOT NULL REFERENCES tenants(id),
  event_type    text NOT NULL,
  payload       jsonb NOT NULL,
  available_at  timestamptz NOT NULL DEFAULT now(),
  processed_at  timestamptz,
  attempts      integer NOT NULL DEFAULT 0,
  last_error    text,
  created_at    timestamptz NOT NULL DEFAULT now(),
  UNIQUE (tenant_id, id)
);
CREATE INDEX outbox_pending ON outbox_events (available_at) WHERE processed_at IS NULL;

-- =====================================================================
-- FASE 1 · MARCAS Y CLIENTES
-- =====================================================================

-- Empresa cliente de la agencia (una empresa puede tener varias marcas)
CREATE TABLE clients (
  id             uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id      uuid NOT NULL REFERENCES tenants(id),
  name           text NOT NULL,
  legal_name     text,
  tax_id         varchar(11) CHECK (tax_id IS NULL OR tax_id ~ '^[0-9]{11}$'),
  contact_name   text,
  contact_email  text,
  contact_phone  text,
  notes          text,
  created_at     timestamptz NOT NULL DEFAULT now(),
  updated_at     timestamptz NOT NULL DEFAULT now(),
  deleted_at     timestamptz,
  UNIQUE (tenant_id, id)
);

-- Marca: unidad de trabajo, de cobro y de reporte. Sin cliente = marca propia de la agencia.
CREATE TABLE brands (
  id              uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id       uuid NOT NULL REFERENCES tenants(id),
  client_id       uuid,
  name            text NOT NULL,
  slug            text NOT NULL CHECK (slug ~ '^[a-z0-9-]{2,60}$'),
  sector          text,
  logo_file_id    uuid,
  color           char(7) CHECK (color IS NULL OR color ~ '^#[0-9A-Fa-f]{6}$'),
  timezone        text NOT NULL DEFAULT 'America/Lima',
  status          text NOT NULL DEFAULT 'active' CHECK (status IN ('active','paused','archived')),
  lock_version    integer NOT NULL DEFAULT 0,
  created_at      timestamptz NOT NULL DEFAULT now(),
  updated_at      timestamptz NOT NULL DEFAULT now(),
  deleted_at      timestamptz,
  UNIQUE (tenant_id, id),
  FOREIGN KEY (tenant_id, client_id) REFERENCES clients (tenant_id, id),
  FOREIGN KEY (tenant_id, logo_file_id) REFERENCES files (tenant_id, id)
);
CREATE UNIQUE INDEX brands_slug_unique ON brands (tenant_id, slug) WHERE deleted_at IS NULL;
CREATE INDEX ON brands (tenant_id, client_id);

-- Quién trabaja o ve cada marca (personal asignado y usuarios del cliente)
CREATE TABLE brand_members (
  tenant_id      uuid NOT NULL REFERENCES tenants(id),
  brand_id       uuid NOT NULL,
  membership_id  uuid NOT NULL,
  access         text NOT NULL CHECK (access IN ('manage','publish','view','approve')),
  receives_reports boolean NOT NULL DEFAULT false,
  created_at     timestamptz NOT NULL DEFAULT now(),
  PRIMARY KEY (tenant_id, brand_id, membership_id),
  FOREIGN KEY (tenant_id, brand_id) REFERENCES brands (tenant_id, id) ON DELETE CASCADE,
  FOREIGN KEY (tenant_id, membership_id) REFERENCES memberships (tenant_id, id) ON DELETE CASCADE
);
CREATE INDEX ON brand_members (tenant_id, membership_id);

-- Hashtags guardados por marca
CREATE TABLE hashtag_sets (
  id          uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id   uuid NOT NULL REFERENCES tenants(id),
  brand_id    uuid NOT NULL,
  name        text NOT NULL,
  tags        text[] NOT NULL CHECK (cardinality(tags) BETWEEN 1 AND 60),
  created_at  timestamptz NOT NULL DEFAULT now(),
  updated_at  timestamptz NOT NULL DEFAULT now(),
  UNIQUE (tenant_id, id),
  FOREIGN KEY (tenant_id, brand_id) REFERENCES brands (tenant_id, id) ON DELETE CASCADE
);

-- =====================================================================
-- FASE 2 · CONEXIONES
-- =====================================================================

-- [P] Plataformas soportadas
CREATE TABLE platforms (
  code              text PRIMARY KEY,
  name              text NOT NULL,
  kind              text NOT NULL CHECK (kind IN ('social','ads','analytics','design')),
  supports_publish  boolean NOT NULL,
  supports_metrics  boolean NOT NULL,
  stage             smallint NOT NULL CHECK (stage IN (1,2,3)),
  text_limit        integer                       -- límite de caracteres del texto
);

-- [P] Forma de conexión. Decisión 31-10-2026: solo conexión directa con cada plataforma.
-- La tabla se mantiene para no atar el código a un único proveedor.
CREATE TABLE connection_providers (
  code   text PRIMARY KEY,
  name   text NOT NULL
);

-- [P] Formatos de publicación válidos por plataforma
CREATE TABLE platform_formats (
  platform_code  text NOT NULL REFERENCES platforms(code),
  format         text NOT NULL CHECK (format IN ('feed','carousel','reel','story','tiktok_video','yt_short','yt_video','gbp_update','gbp_offer','gbp_event','li_post','li_carousel')),
  name           text NOT NULL,
  PRIMARY KEY (platform_code, format)
);

-- [P] Trámites de acceso directo de Plannio ante cada plataforma (los gestiona el operador de la plataforma)
CREATE TABLE platform_access_applications (
  id                uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  platform_code     text NOT NULL REFERENCES platforms(code),
  application_kind  text NOT NULL,          -- business_verification, app_review, developer_token, oauth_verification, api_access_form, audit
  status            text NOT NULL DEFAULT 'not_started' CHECK (status IN ('not_started','preparing','submitted','in_review','approved','rejected')),
  submitted_on      date,
  decided_on        date,
  next_step         text,
  notes             text,
  created_at        timestamptz NOT NULL DEFAULT now(),
  updated_at        timestamptz NOT NULL DEFAULT now(),
  UNIQUE (platform_code, application_kind)
);

-- [P] Credenciales y parámetros de cada API (los llena el operador desde el panel «Integraciones»).
-- Campos listos aunque el trámite no esté aprobado: el sistema funciona en modo prueba con el conector falso.
CREATE TABLE platform_integrations (
  platform_code            text PRIMARY KEY REFERENCES platforms(code),
  environment              text NOT NULL DEFAULT 'test' CHECK (environment IN ('test','production')),
  is_enabled               boolean NOT NULL DEFAULT false,
  use_fake_connector       boolean NOT NULL DEFAULT true,   -- datos de prueba hasta tener credenciales
  client_id                text,
  client_secret_enc        bytea,                           -- SENSIBLE
  extra_settings           jsonb NOT NULL DEFAULT '{}',     -- p. ej. login_customer_id de Google Ads (no secretos)
  extra_secrets_enc        bytea,                           -- SENSIBLE · otros secretos
  api_version              text,                            -- versión vigente; revisar en api_version_review_on
  api_version_review_on    date,
  api_base_url             text,
  redirect_uri             text,
  scopes                   text[] NOT NULL DEFAULT '{}',
  project_daily_publish_limit  integer,                     -- p. ej. YouTube: 100 subidas por día en todo el proyecto
  account_daily_publish_limit  integer,                     -- p. ej. TikTok: unas 15 por cuenta y día
  requests_per_minute      integer,
  access_status            text NOT NULL DEFAULT 'not_requested'
                           CHECK (access_status IN ('not_requested','testing','in_review','approved','restricted')),
  restriction_note         text,                            -- p. ej. TikTok sin auditoría: publica en privado
  updated_by               uuid REFERENCES users(id),
  created_at               timestamptz NOT NULL DEFAULT now(),
  updated_at               timestamptz NOT NULL DEFAULT now(),
  CHECK (NOT (environment = 'production' AND use_fake_connector))
);

-- Cuenta conectada de una marca en una plataforma
CREATE TABLE social_accounts (
  id                    uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id             uuid NOT NULL REFERENCES tenants(id),
  brand_id              uuid NOT NULL,
  platform_code         text NOT NULL REFERENCES platforms(code),
  provider_code         text NOT NULL DEFAULT 'direct' REFERENCES connection_providers(code),
  external_account_id   text NOT NULL,
  display_name          text NOT NULL,
  handle                text,
  status                text NOT NULL DEFAULT 'connected' CHECK (status IN ('pending','connected','expiring','expired','revoked','error')),
  connected_by          uuid,                -- membership que autorizó (puede ser usuario del cliente)
  connected_at          timestamptz,
  token_expires_at      timestamptz,
  last_synced_at        timestamptz,
  last_error            text,
  -- Condicional de vencimiento: la marca el job de revisión de tokens; la gestiona el área administrativa
  admin_action_required boolean NOT NULL DEFAULT false,
  admin_action_reason   text CHECK (admin_action_reason IS NULL OR admin_action_reason IN ('token_expiring','token_expired','permission_revoked','platform_restriction','sync_failing')),
  admin_action_since    timestamptz,
  created_at            timestamptz NOT NULL DEFAULT now(),
  updated_at            timestamptz NOT NULL DEFAULT now(),
  deleted_at            timestamptz,
  UNIQUE (tenant_id, id),
  CHECK (admin_action_required = (admin_action_reason IS NOT NULL)),
  FOREIGN KEY (tenant_id, brand_id) REFERENCES brands (tenant_id, id),
  FOREIGN KEY (tenant_id, connected_by) REFERENCES memberships (tenant_id, id)
);
CREATE UNIQUE INDEX social_accounts_unique ON social_accounts (tenant_id, platform_code, external_account_id) WHERE deleted_at IS NULL;
CREATE INDEX ON social_accounts (tenant_id, brand_id);
CREATE INDEX social_accounts_admin_action ON social_accounts (tenant_id, admin_action_since) WHERE admin_action_required;
CREATE INDEX social_accounts_expiring ON social_accounts (token_expires_at) WHERE deleted_at IS NULL AND status IN ('connected','expiring');

-- Credenciales cifradas por la aplicación (SENSIBLE)
CREATE TABLE account_credentials (
  id                    uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id             uuid NOT NULL REFERENCES tenants(id),
  social_account_id     uuid NOT NULL,
  access_token_enc      bytea,               -- SENSIBLE
  refresh_token_enc     bytea,               -- SENSIBLE
  scopes                text[] NOT NULL DEFAULT '{}',
  expires_at            timestamptz,
  rotated_at            timestamptz,
  created_at            timestamptz NOT NULL DEFAULT now(),
  updated_at            timestamptz NOT NULL DEFAULT now(),
  UNIQUE (tenant_id, id),
  UNIQUE (tenant_id, social_account_id),
  FOREIGN KEY (tenant_id, social_account_id) REFERENCES social_accounts (tenant_id, id) ON DELETE CASCADE
);

-- Enlace que se envía al cliente para que conecte sus cuentas
CREATE TABLE connection_requests (
  id                   uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id            uuid NOT NULL REFERENCES tenants(id),
  brand_id             uuid NOT NULL,
  platform_codes       text[] NOT NULL CHECK (cardinality(platform_codes) > 0),
  sent_to_email        text NOT NULL,
  token_hash           text NOT NULL UNIQUE,
  requested_by         uuid NOT NULL,
  expires_at           timestamptz NOT NULL,
  completed_at         timestamptz,
  created_at           timestamptz NOT NULL DEFAULT now(),
  UNIQUE (tenant_id, id),
  FOREIGN KEY (tenant_id, brand_id) REFERENCES brands (tenant_id, id),
  FOREIGN KEY (tenant_id, requested_by) REFERENCES memberships (tenant_id, id)
);

-- Historial de la conexión (solo inserción)
CREATE TABLE connection_events (
  id                 uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id          uuid NOT NULL REFERENCES tenants(id),
  social_account_id  uuid NOT NULL,
  event              text NOT NULL CHECK (event IN ('connected','refreshed','expiring_notice','expired','revoked','error','reconnected','admin_notified')),
  detail             text,
  occurred_at        timestamptz NOT NULL DEFAULT now(),
  UNIQUE (tenant_id, id),
  FOREIGN KEY (tenant_id, social_account_id) REFERENCES social_accounts (tenant_id, id)
);
CREATE INDEX ON connection_events (tenant_id, social_account_id, occurred_at DESC);

-- Conexión de diseño (Canva) por usuario de la agencia
CREATE TABLE design_tool_connections (
  id                  uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id           uuid NOT NULL REFERENCES tenants(id),
  membership_id       uuid NOT NULL,
  provider            text NOT NULL DEFAULT 'canva' CHECK (provider IN ('canva')),
  external_user_id    text NOT NULL,
  access_token_enc    bytea,                 -- SENSIBLE
  refresh_token_enc   bytea,                 -- SENSIBLE
  expires_at          timestamptz,
  status              text NOT NULL DEFAULT 'connected' CHECK (status IN ('connected','expired','revoked')),
  created_at          timestamptz NOT NULL DEFAULT now(),
  updated_at          timestamptz NOT NULL DEFAULT now(),
  UNIQUE (tenant_id, id),
  UNIQUE (tenant_id, membership_id, provider),
  FOREIGN KEY (tenant_id, membership_id) REFERENCES memberships (tenant_id, id) ON DELETE CASCADE
);

-- Ejecuciones de sincronización (varias veces al día)
CREATE TABLE sync_runs (
  id                 uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id          uuid NOT NULL REFERENCES tenants(id),
  social_account_id  uuid NOT NULL,
  kind               text NOT NULL CHECK (kind IN ('account_metrics','posts','post_metrics','ads','ga4','search_console','reviews','audience_activity')),
  status             text NOT NULL DEFAULT 'queued' CHECK (status IN ('queued','running','succeeded','partial','failed')),
  range_start        date,
  range_end          date,
  rows_upserted      integer NOT NULL DEFAULT 0,
  cursor             jsonb,
  error              text,
  started_at         timestamptz,
  finished_at        timestamptz,
  created_at         timestamptz NOT NULL DEFAULT now(),
  UNIQUE (tenant_id, id),
  FOREIGN KEY (tenant_id, social_account_id) REFERENCES social_accounts (tenant_id, id)
);
CREATE INDEX ON sync_runs (tenant_id, social_account_id, created_at DESC);

-- Cuentas publicitarias (Meta Ads, Google Ads, TikTok Ads)
CREATE TABLE ad_accounts (
  id                 uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id          uuid NOT NULL REFERENCES tenants(id),
  brand_id           uuid NOT NULL,
  social_account_id  uuid NOT NULL,
  external_id        text NOT NULL,
  name               text NOT NULL,
  currency           char(3) NOT NULL,
  timezone           text,
  created_at         timestamptz NOT NULL DEFAULT now(),
  updated_at         timestamptz NOT NULL DEFAULT now(),
  UNIQUE (tenant_id, id),
  UNIQUE (tenant_id, social_account_id, external_id),
  FOREIGN KEY (tenant_id, brand_id) REFERENCES brands (tenant_id, id),
  FOREIGN KEY (tenant_id, social_account_id) REFERENCES social_accounts (tenant_id, id)
);

-- Propiedades de Google Analytics 4
CREATE TABLE ga4_properties (
  id                 uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id          uuid NOT NULL REFERENCES tenants(id),
  brand_id           uuid NOT NULL,
  social_account_id  uuid NOT NULL,
  property_id        text NOT NULL,
  name               text NOT NULL,
  conversion_events  text[] NOT NULL DEFAULT '{}',
  created_at         timestamptz NOT NULL DEFAULT now(),
  updated_at         timestamptz NOT NULL DEFAULT now(),
  UNIQUE (tenant_id, id),
  UNIQUE (tenant_id, property_id),
  FOREIGN KEY (tenant_id, brand_id) REFERENCES brands (tenant_id, id),
  FOREIGN KEY (tenant_id, social_account_id) REFERENCES social_accounts (tenant_id, id)
);

-- Sitios de Search Console (etapa 3)
CREATE TABLE sc_sites (
  id                 uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id          uuid NOT NULL REFERENCES tenants(id),
  brand_id           uuid NOT NULL,
  social_account_id  uuid NOT NULL,
  site_url           text NOT NULL,
  created_at         timestamptz NOT NULL DEFAULT now(),
  UNIQUE (tenant_id, id),
  UNIQUE (tenant_id, site_url),
  FOREIGN KEY (tenant_id, brand_id) REFERENCES brands (tenant_id, id),
  FOREIGN KEY (tenant_id, social_account_id) REFERENCES social_accounts (tenant_id, id)
);

-- =====================================================================
-- FASE 3 · MÉTRICAS Y ALERTAS
-- =====================================================================

-- [P] Definición de métricas con nombre común para comparar entre redes
CREATE TABLE metric_definitions (
  code           text PRIMARY KEY,                 -- p. ej. ig.reach, gbp.calls
  platform_code  text NOT NULL REFERENCES platforms(code),
  common_code    text NOT NULL,                    -- followers, reach, impressions, interactions, clicks, video_views, calls...
  name           text NOT NULL,
  unit           text NOT NULL CHECK (unit IN ('count','currency','percent','seconds')),
  level          text NOT NULL CHECK (level IN ('account','post')),
  description    text,                             -- qué mide, en palabras del cliente
  comparability_note text,                         -- por qué no se compara tal cual con otras redes
  data_delay_hours smallint NOT NULL DEFAULT 24    -- retraso típico con que la red entrega el dato
);

-- Métricas diarias de cuenta (seguidores, alcance, vistas de ficha, llamadas...)
CREATE TABLE account_metrics_daily (
  tenant_id          uuid NOT NULL REFERENCES tenants(id),
  social_account_id  uuid NOT NULL,
  metric_on          date NOT NULL,
  metric_code        text NOT NULL REFERENCES metric_definitions(code),
  value              numeric(18,4) NOT NULL,
  synced_at          timestamptz NOT NULL DEFAULT now(),
  PRIMARY KEY (tenant_id, social_account_id, metric_on, metric_code),
  FOREIGN KEY (tenant_id, social_account_id) REFERENCES social_accounts (tenant_id, id)
);

-- Publicaciones presentes en las redes (publicadas por Plannio o fuera de él)
CREATE TABLE external_posts (
  id                 uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id          uuid NOT NULL REFERENCES tenants(id),
  social_account_id  uuid NOT NULL,
  external_post_id   text NOT NULL,
  content_variant_id uuid,                          -- si se publicó desde Plannio
  permalink          text,
  published_at       timestamptz NOT NULL,
  format             text,
  caption_excerpt    text,
  thumbnail_url      text,
  created_at         timestamptz NOT NULL DEFAULT now(),
  updated_at         timestamptz NOT NULL DEFAULT now(),
  UNIQUE (tenant_id, id),
  UNIQUE (tenant_id, social_account_id, external_post_id),
  FOREIGN KEY (tenant_id, social_account_id) REFERENCES social_accounts (tenant_id, id)
);
CREATE INDEX ON external_posts (tenant_id, social_account_id, published_at DESC);

-- Métricas diarias por publicación
CREATE TABLE post_metrics_daily (
  tenant_id         uuid NOT NULL REFERENCES tenants(id),
  external_post_id  uuid NOT NULL,
  metric_on         date NOT NULL,
  metric_code       text NOT NULL REFERENCES metric_definitions(code),
  value             numeric(18,4) NOT NULL,
  synced_at         timestamptz NOT NULL DEFAULT now(),
  PRIMARY KEY (tenant_id, external_post_id, metric_on, metric_code),
  FOREIGN KEY (tenant_id, external_post_id) REFERENCES external_posts (tenant_id, id) ON DELETE CASCADE
);

-- Reseñas de Google Business
CREATE TABLE gbp_reviews (
  id                  uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id           uuid NOT NULL REFERENCES tenants(id),
  social_account_id   uuid NOT NULL,
  external_review_id  text NOT NULL,
  rating              smallint NOT NULL CHECK (rating BETWEEN 1 AND 5),
  comment             text,
  reviewer_name       text,
  reviewed_at         timestamptz NOT NULL,
  reply_text          text,
  replied_at          timestamptz,
  created_at          timestamptz NOT NULL DEFAULT now(),
  UNIQUE (tenant_id, id),
  UNIQUE (tenant_id, social_account_id, external_review_id),
  FOREIGN KEY (tenant_id, social_account_id) REFERENCES social_accounts (tenant_id, id)
);

-- Actividad de la audiencia por día y hora (base del «mejor horario» de la IA)
CREATE TABLE audience_activity (
  tenant_id          uuid NOT NULL REFERENCES tenants(id),
  social_account_id  uuid NOT NULL,
  weekday            smallint NOT NULL CHECK (weekday BETWEEN 1 AND 7),   -- 1 = lunes
  hour               smallint NOT NULL CHECK (hour BETWEEN 0 AND 23),
  score              numeric(6,4) NOT NULL CHECK (score >= 0),
  computed_at        timestamptz NOT NULL DEFAULT now(),
  PRIMARY KEY (tenant_id, social_account_id, weekday, hour),
  FOREIGN KEY (tenant_id, social_account_id) REFERENCES social_accounts (tenant_id, id) ON DELETE CASCADE
);

-- Campañas, conjuntos y anuncios (espejo de la plataforma)
CREATE TABLE ad_campaigns (
  id               uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id        uuid NOT NULL REFERENCES tenants(id),
  ad_account_id    uuid NOT NULL,
  external_id      text NOT NULL,
  name             text NOT NULL,
  objective        text,
  status           text NOT NULL,            -- estado tal como lo informa la plataforma
  daily_budget     numeric(14,2),
  lifetime_budget  numeric(14,2),
  currency         char(3) NOT NULL,
  start_on         date,
  end_on           date,
  synced_at        timestamptz NOT NULL DEFAULT now(),
  UNIQUE (tenant_id, id),
  UNIQUE (tenant_id, ad_account_id, external_id),
  FOREIGN KEY (tenant_id, ad_account_id) REFERENCES ad_accounts (tenant_id, id)
);
CREATE TABLE ad_sets (
  id               uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id        uuid NOT NULL REFERENCES tenants(id),
  ad_campaign_id   uuid NOT NULL,
  external_id      text NOT NULL,
  name             text NOT NULL,
  status           text NOT NULL,
  audience_id      uuid,                      -- público de la biblioteca (etapa 2)
  targeting        jsonb,
  synced_at        timestamptz NOT NULL DEFAULT now(),
  UNIQUE (tenant_id, id),
  UNIQUE (tenant_id, ad_campaign_id, external_id),
  FOREIGN KEY (tenant_id, ad_campaign_id) REFERENCES ad_campaigns (tenant_id, id) ON DELETE CASCADE
);
CREATE TABLE ads (
  id                uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id         uuid NOT NULL REFERENCES tenants(id),
  ad_set_id         uuid NOT NULL,
  external_id       text NOT NULL,
  name              text NOT NULL,
  status            text NOT NULL,
  external_post_id  uuid,                     -- si promociona una publicación orgánica
  synced_at         timestamptz NOT NULL DEFAULT now(),
  UNIQUE (tenant_id, id),
  UNIQUE (tenant_id, ad_set_id, external_id),
  FOREIGN KEY (tenant_id, ad_set_id) REFERENCES ad_sets (tenant_id, id) ON DELETE CASCADE,
  FOREIGN KEY (tenant_id, external_post_id) REFERENCES external_posts (tenant_id, id)
);

-- Métricas diarias de ads (nivel campaña, conjunto o anuncio)
CREATE TABLE ad_metrics_daily (
  id                uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id         uuid NOT NULL REFERENCES tenants(id),
  level             text NOT NULL CHECK (level IN ('campaign','ad_set','ad')),
  ad_campaign_id    uuid NOT NULL,
  ad_set_id         uuid,
  ad_id             uuid,
  metric_on         date NOT NULL,
  spend             numeric(14,2) NOT NULL DEFAULT 0,
  currency          char(3) NOT NULL,
  impressions       bigint NOT NULL DEFAULT 0,
  reach             bigint,
  clicks            bigint NOT NULL DEFAULT 0,
  results           numeric(14,2),
  result_type       text,                     -- messages, leads, calls, purchases...
  conversions       numeric(14,2),
  conversion_value  numeric(14,2),
  synced_at         timestamptz NOT NULL DEFAULT now(),
  UNIQUE (tenant_id, id),
  CHECK ((level = 'campaign' AND ad_set_id IS NULL AND ad_id IS NULL)
      OR (level = 'ad_set' AND ad_set_id IS NOT NULL AND ad_id IS NULL)
      OR (level = 'ad' AND ad_set_id IS NOT NULL AND ad_id IS NOT NULL)),
  FOREIGN KEY (tenant_id, ad_campaign_id) REFERENCES ad_campaigns (tenant_id, id) ON DELETE CASCADE,
  FOREIGN KEY (tenant_id, ad_set_id) REFERENCES ad_sets (tenant_id, id) ON DELETE CASCADE,
  FOREIGN KEY (tenant_id, ad_id) REFERENCES ads (tenant_id, id) ON DELETE CASCADE
);
CREATE UNIQUE INDEX ad_metrics_daily_unique ON ad_metrics_daily
  (tenant_id, ad_campaign_id, COALESCE(ad_set_id, '00000000-0000-0000-0000-000000000000'::uuid),
   COALESCE(ad_id, '00000000-0000-0000-0000-000000000000'::uuid), metric_on);

-- Tráfico web por canal (GA4)
CREATE TABLE ga4_traffic_daily (
  tenant_id         uuid NOT NULL REFERENCES tenants(id),
  ga4_property_id   uuid NOT NULL,
  metric_on         date NOT NULL,
  channel_group     text NOT NULL,            -- Organic Social, Paid Social, Paid Search, Organic Search, Direct...
  source_medium     text NOT NULL DEFAULT '(all)',
  sessions          bigint NOT NULL DEFAULT 0,
  users             bigint NOT NULL DEFAULT 0,
  conversions       numeric(14,2) NOT NULL DEFAULT 0,
  conversion_value  numeric(14,2),
  synced_at         timestamptz NOT NULL DEFAULT now(),
  PRIMARY KEY (tenant_id, ga4_property_id, metric_on, channel_group, source_medium),
  FOREIGN KEY (tenant_id, ga4_property_id) REFERENCES ga4_properties (tenant_id, id) ON DELETE CASCADE
);

-- Search Console: búsquedas y alertas (etapa 3)
CREATE TABLE sc_search_daily (
  tenant_id     uuid NOT NULL REFERENCES tenants(id),
  sc_site_id    uuid NOT NULL,
  metric_on     date NOT NULL,
  query         text NOT NULL,
  page          text NOT NULL,
  clicks        bigint NOT NULL DEFAULT 0,
  impressions   bigint NOT NULL DEFAULT 0,
  position      numeric(6,2),
  PRIMARY KEY (tenant_id, sc_site_id, metric_on, query, page),
  FOREIGN KEY (tenant_id, sc_site_id) REFERENCES sc_sites (tenant_id, id) ON DELETE CASCADE
);
CREATE TABLE sc_issues (
  id           uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id    uuid NOT NULL REFERENCES tenants(id),
  sc_site_id   uuid NOT NULL,
  kind         text NOT NULL CHECK (kind IN ('indexing','security','sitemap','manual_action')),
  detail       text NOT NULL,
  detected_at  timestamptz NOT NULL DEFAULT now(),
  resolved_at  timestamptz,
  UNIQUE (tenant_id, id),
  FOREIGN KEY (tenant_id, sc_site_id) REFERENCES sc_sites (tenant_id, id) ON DELETE CASCADE
);

-- Reglas de alerta (por agencia o por marca) y alertas generadas
CREATE TABLE alert_rules (
  id           uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id    uuid NOT NULL REFERENCES tenants(id),
  brand_id     uuid,                          -- nulo = todas las marcas
  kind         text NOT NULL CHECK (kind IN ('reach_drop','cost_per_result_spike','connection_expiring','keyword_waste','post_outperform','commercial_date','sc_issue')),
  threshold    numeric(10,2),                 -- % o monto según el tipo
  window_days  smallint NOT NULL DEFAULT 7 CHECK (window_days BETWEEN 1 AND 90),
  channel      text NOT NULL DEFAULT 'in_app' CHECK (channel IN ('in_app','email','both')),
  is_active    boolean NOT NULL DEFAULT true,
  created_at   timestamptz NOT NULL DEFAULT now(),
  updated_at   timestamptz NOT NULL DEFAULT now(),
  UNIQUE (tenant_id, id),
  FOREIGN KEY (tenant_id, brand_id) REFERENCES brands (tenant_id, id) ON DELETE CASCADE
);
CREATE TABLE alerts (
  id             uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id      uuid NOT NULL REFERENCES tenants(id),
  brand_id       uuid NOT NULL,
  alert_rule_id  uuid,
  kind           text NOT NULL,
  severity       text NOT NULL CHECK (severity IN ('positive','info','warning','critical')),
  title          text NOT NULL,
  detail         text,
  subject_type   text,
  subject_id     uuid,
  opened_at      timestamptz NOT NULL DEFAULT now(),
  resolved_at    timestamptz,
  dismissed_by   uuid,
  UNIQUE (tenant_id, id),
  FOREIGN KEY (tenant_id, brand_id) REFERENCES brands (tenant_id, id) ON DELETE CASCADE,
  FOREIGN KEY (tenant_id, alert_rule_id) REFERENCES alert_rules (tenant_id, id) ON DELETE SET NULL (alert_rule_id),
  FOREIGN KEY (tenant_id, dismissed_by) REFERENCES memberships (tenant_id, id)
);
CREATE INDEX alerts_open ON alerts (tenant_id, brand_id) WHERE resolved_at IS NULL;

-- =====================================================================
-- FASE 4 · PUBLICACIÓN (etapa 1)
-- =====================================================================

-- Diseños e imágenes/videos disponibles para publicar
CREATE TABLE media_assets (
  id                uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id         uuid NOT NULL REFERENCES tenants(id),
  brand_id          uuid NOT NULL,
  file_id           uuid NOT NULL,
  source            text NOT NULL CHECK (source IN ('canva','upload')),
  canva_design_id   text,
  canva_page        smallint,
  name              text NOT NULL,
  kind              text NOT NULL CHECK (kind IN ('image','video')),
  width             integer,
  height            integer,
  duration_seconds  numeric(8,2),
  created_by        uuid,
  created_at        timestamptz NOT NULL DEFAULT now(),
  deleted_at        timestamptz,
  UNIQUE (tenant_id, id),
  CHECK (source <> 'canva' OR canva_design_id IS NOT NULL),
  FOREIGN KEY (tenant_id, brand_id) REFERENCES brands (tenant_id, id),
  FOREIGN KEY (tenant_id, file_id) REFERENCES files (tenant_id, id),
  FOREIGN KEY (tenant_id, created_by) REFERENCES memberships (tenant_id, id)
);
CREATE INDEX ON media_assets (tenant_id, brand_id, created_at DESC);

-- [P] Fechas comerciales y feriados (Perú)
CREATE TABLE commercial_dates (
  id                  uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  country             char(2) NOT NULL DEFAULT 'PE',
  name                text NOT NULL,
  kind                text NOT NULL CHECK (kind IN ('holiday','commercial')),
  date_on             date,                   -- nulo si la fecha aún no se anuncia
  month_hint          smallint CHECK (month_hint BETWEEN 1 AND 12),
  is_date_confirmed   boolean NOT NULL DEFAULT true,
  idea_hint           text,
  notify_days_before  smallint NOT NULL DEFAULT 15,
  CHECK (date_on IS NOT NULL OR (month_hint IS NOT NULL AND NOT is_date_confirmed))
);
CREATE UNIQUE INDEX commercial_dates_unique ON commercial_dates (country, name, COALESCE(date_on, make_date(2000, month_hint, 1)));

-- Fechas propias de la agencia o de una marca (aniversario, lanzamiento)
CREATE TABLE custom_dates (
  id                  uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id           uuid NOT NULL REFERENCES tenants(id),
  brand_id            uuid,
  name                text NOT NULL,
  date_on             date NOT NULL,
  repeats_yearly      boolean NOT NULL DEFAULT false,
  notify_days_before  smallint NOT NULL DEFAULT 15,
  created_at          timestamptz NOT NULL DEFAULT now(),
  UNIQUE (tenant_id, id),
  FOREIGN KEY (tenant_id, brand_id) REFERENCES brands (tenant_id, id) ON DELETE CASCADE
);

-- Publicación: lo que el equipo arma una vez (texto base, diseño, aprobación)
CREATE TABLE content_items (
  id                  uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id           uuid NOT NULL REFERENCES tenants(id),
  brand_id            uuid NOT NULL,
  title               text NOT NULL,
  base_text           text NOT NULL DEFAULT '',
  first_comment       text,
  status              text NOT NULL DEFAULT 'draft' CHECK (status IN ('draft','pending_approval','changes_requested','scheduled','publishing','published','partially_published','failed','cancelled')),
  schedule_mode       text NOT NULL DEFAULT 'scheduled' CHECK (schedule_mode IN ('now','scheduled','draft')),
  same_schedule       boolean NOT NULL DEFAULT true,
  approval_required   boolean NOT NULL DEFAULT false,
  commercial_date_id  uuid REFERENCES commercial_dates(id),
  custom_date_id      uuid,
  created_by          uuid NOT NULL,
  lock_version        integer NOT NULL DEFAULT 0,
  created_at          timestamptz NOT NULL DEFAULT now(),
  updated_at          timestamptz NOT NULL DEFAULT now(),
  deleted_at          timestamptz,
  UNIQUE (tenant_id, id),
  FOREIGN KEY (tenant_id, brand_id) REFERENCES brands (tenant_id, id),
  FOREIGN KEY (tenant_id, custom_date_id) REFERENCES custom_dates (tenant_id, id),
  FOREIGN KEY (tenant_id, created_by) REFERENCES memberships (tenant_id, id)
);
CREATE INDEX ON content_items (tenant_id, brand_id, status) WHERE deleted_at IS NULL;

-- Diseños de la publicación (uno o varios para carrusel)
CREATE TABLE content_item_media (
  tenant_id        uuid NOT NULL REFERENCES tenants(id),
  content_item_id  uuid NOT NULL,
  media_asset_id   uuid NOT NULL,
  position         smallint NOT NULL CHECK (position BETWEEN 1 AND 20),
  PRIMARY KEY (tenant_id, content_item_id, position),
  UNIQUE (tenant_id, content_item_id, media_asset_id),
  FOREIGN KEY (tenant_id, content_item_id) REFERENCES content_items (tenant_id, id) ON DELETE CASCADE,
  FOREIGN KEY (tenant_id, media_asset_id) REFERENCES media_assets (tenant_id, id)
);

-- Variante por red: texto propio, formato, fecha y estado en cada cuenta
CREATE TABLE content_variants (
  id                 uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id          uuid NOT NULL REFERENCES tenants(id),
  content_item_id    uuid NOT NULL,
  social_account_id  uuid NOT NULL,
  platform_code      text NOT NULL,
  format             text NOT NULL,
  text_override      text,                    -- nulo = usa el texto base
  cta_type           text CHECK (cta_type IS NULL OR cta_type IN ('book','call','learn_more','order','sign_up','get_offer')),
  cta_url            text,
  scheduled_at       timestamptz,             -- en UTC; la vista convierte a la zona de la marca
  status             text NOT NULL DEFAULT 'draft' CHECK (status IN ('draft','scheduled','publishing','retrying','published','failed','cancelled')),
  attempts           smallint NOT NULL DEFAULT 0 CHECK (attempts >= 0),
  max_attempts       smallint NOT NULL DEFAULT 5 CHECK (max_attempts BETWEEN 1 AND 10),
  next_retry_at      timestamptz,
  published_at       timestamptz,
  external_post_ref  uuid,                    -- publicación resultante en external_posts
  last_error         text,
  created_at         timestamptz NOT NULL DEFAULT now(),
  updated_at         timestamptz NOT NULL DEFAULT now(),
  UNIQUE (tenant_id, id),
  UNIQUE (tenant_id, content_item_id, social_account_id),
  CHECK (status <> 'scheduled' OR scheduled_at IS NOT NULL),
  CHECK (status <> 'retrying' OR next_retry_at IS NOT NULL),
  CHECK (attempts <= max_attempts),
  FOREIGN KEY (tenant_id, content_item_id) REFERENCES content_items (tenant_id, id) ON DELETE CASCADE,
  FOREIGN KEY (tenant_id, social_account_id) REFERENCES social_accounts (tenant_id, id),
  FOREIGN KEY (platform_code, format) REFERENCES platform_formats (platform_code, format),
  FOREIGN KEY (tenant_id, external_post_ref) REFERENCES external_posts (tenant_id, id)
);
CREATE INDEX content_variants_due ON content_variants (scheduled_at) WHERE status = 'scheduled';
CREATE INDEX content_variants_retry_due ON content_variants (next_retry_at) WHERE status = 'retrying';

-- Opciones que TikTok exige en la pantalla de publicación (guías de publicación de TikTok)
CREATE TABLE content_variant_tiktok_options (
  tenant_id            uuid NOT NULL REFERENCES tenants(id),
  content_variant_id   uuid NOT NULL,
  creator_nickname     text NOT NULL,                     -- consultado a TikTok y mostrado antes de publicar
  privacy_level        text NOT NULL CHECK (privacy_level IN ('PUBLIC_TO_EVERYONE','MUTUAL_FOLLOW_FRIENDS','FOLLOWER_OF_CREATOR','SELF_ONLY')),
  allow_comment        boolean NOT NULL DEFAULT false,    -- apagado por defecto
  allow_duet           boolean NOT NULL DEFAULT false,
  allow_stitch         boolean NOT NULL DEFAULT false,
  is_commercial        boolean NOT NULL DEFAULT false,
  commercial_your_brand    boolean NOT NULL DEFAULT false,
  commercial_branded_content boolean NOT NULL DEFAULT false,
  consent_confirmed_at timestamptz NOT NULL,              -- aceptó la declaración antes de publicar
  consent_by           uuid NOT NULL,
  PRIMARY KEY (tenant_id, content_variant_id),
  CHECK (NOT is_commercial OR commercial_your_brand OR commercial_branded_content),
  CHECK (NOT commercial_branded_content OR privacy_level <> 'SELF_ONLY'),
  FOREIGN KEY (tenant_id, content_variant_id) REFERENCES content_variants (tenant_id, id) ON DELETE CASCADE,
  FOREIGN KEY (tenant_id, consent_by) REFERENCES memberships (tenant_id, id)
);
CREATE INDEX ON content_variants (tenant_id, social_account_id, scheduled_at);
ALTER TABLE external_posts ADD FOREIGN KEY (tenant_id, content_variant_id) REFERENCES content_variants (tenant_id, id) ON DELETE SET NULL (content_variant_id);

-- Repetición semanal o mensual de una publicación
CREATE TABLE content_recurrences (
  id               uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id        uuid NOT NULL REFERENCES tenants(id),
  content_item_id  uuid NOT NULL,
  frequency        text NOT NULL CHECK (frequency IN ('weekly','monthly')),
  every_n          smallint NOT NULL DEFAULT 1 CHECK (every_n BETWEEN 1 AND 12),
  by_weekday       smallint[] CHECK (by_weekday IS NULL OR by_weekday <@ ARRAY[1,2,3,4,5,6,7]::smallint[]),
  by_monthday      smallint CHECK (by_monthday IS NULL OR by_monthday BETWEEN 1 AND 31),
  local_time       time NOT NULL,
  until_on         date,
  next_run_at      timestamptz,
  is_active        boolean NOT NULL DEFAULT true,
  created_at       timestamptz NOT NULL DEFAULT now(),
  updated_at       timestamptz NOT NULL DEFAULT now(),
  UNIQUE (tenant_id, id),
  UNIQUE (tenant_id, content_item_id),
  CHECK ((frequency = 'weekly' AND by_weekday IS NOT NULL) OR (frequency = 'monthly' AND by_monthday IS NOT NULL)),
  FOREIGN KEY (tenant_id, content_item_id) REFERENCES content_items (tenant_id, id) ON DELETE CASCADE
);

-- Intentos de publicación ante la plataforma (solo inserción)
CREATE TABLE publish_attempts (
  id                  uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id           uuid NOT NULL REFERENCES tenants(id),
  content_variant_id  uuid NOT NULL,
  attempt_no          smallint NOT NULL CHECK (attempt_no >= 1),
  http_status         smallint,
  duration_ms         integer,
  provider_code       text NOT NULL REFERENCES connection_providers(code),
  idempotency_key     text NOT NULL,
  outcome             text NOT NULL CHECK (outcome IN ('success','retryable_error','fatal_error')),
  external_post_id    text,
  error_code          text,
  error_message       text,
  attempted_at        timestamptz NOT NULL DEFAULT now(),
  UNIQUE (tenant_id, id),
  UNIQUE (tenant_id, content_variant_id, attempt_no),
  FOREIGN KEY (tenant_id, content_variant_id) REFERENCES content_variants (tenant_id, id)
);

-- Aprobación del cliente
CREATE TABLE approval_requests (
  id               uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id        uuid NOT NULL REFERENCES tenants(id),
  content_item_id  uuid NOT NULL,
  requested_by     uuid NOT NULL,
  status           text NOT NULL DEFAULT 'pending' CHECK (status IN ('pending','approved','changes_requested','cancelled')),
  requested_at     timestamptz NOT NULL DEFAULT now(),
  decided_at       timestamptz,
  decided_by       uuid,
  UNIQUE (tenant_id, id),
  CHECK ((status IN ('approved','changes_requested')) = (decided_at IS NOT NULL AND decided_by IS NOT NULL)),
  FOREIGN KEY (tenant_id, content_item_id) REFERENCES content_items (tenant_id, id) ON DELETE CASCADE,
  FOREIGN KEY (tenant_id, requested_by) REFERENCES memberships (tenant_id, id),
  FOREIGN KEY (tenant_id, decided_by) REFERENCES memberships (tenant_id, id)
);
CREATE UNIQUE INDEX approval_one_pending ON approval_requests (tenant_id, content_item_id) WHERE status = 'pending';

CREATE TABLE approval_comments (
  id                   uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id            uuid NOT NULL REFERENCES tenants(id),
  approval_request_id  uuid NOT NULL,
  author_id            uuid NOT NULL,
  body                 text NOT NULL CHECK (length(body) BETWEEN 1 AND 4000),
  created_at           timestamptz NOT NULL DEFAULT now(),
  UNIQUE (tenant_id, id),
  FOREIGN KEY (tenant_id, approval_request_id) REFERENCES approval_requests (tenant_id, id) ON DELETE CASCADE,
  FOREIGN KEY (tenant_id, author_id) REFERENCES memberships (tenant_id, id)
);

-- =====================================================================
-- FASE 5 · REPORTES E IA
-- =====================================================================

CREATE TABLE report_schedules (
  id                uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id         uuid NOT NULL REFERENCES tenants(id),
  brand_id          uuid NOT NULL,
  frequency         text NOT NULL DEFAULT 'monthly' CHECK (frequency IN ('weekly','monthly')),
  send_day          smallint NOT NULL CHECK (send_day BETWEEN 1 AND 28),  -- día del mes o 1-7 si es semanal
  send_time         time NOT NULL DEFAULT '08:00',
  sections          text[] NOT NULL DEFAULT ARRAY['social','ads','ga4','ai']
                    CHECK (sections <@ ARRAY['social','ads','ga4','ai','search_console','posts','reviews']),
  compare_previous  boolean NOT NULL DEFAULT true,
  is_active         boolean NOT NULL DEFAULT true,
  next_run_on       date,
  created_at        timestamptz NOT NULL DEFAULT now(),
  updated_at        timestamptz NOT NULL DEFAULT now(),
  UNIQUE (tenant_id, id),
  FOREIGN KEY (tenant_id, brand_id) REFERENCES brands (tenant_id, id) ON DELETE CASCADE
);

CREATE TABLE report_recipients (
  id                  uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id           uuid NOT NULL REFERENCES tenants(id),
  report_schedule_id  uuid NOT NULL,
  email               text NOT NULL,
  name                text,
  UNIQUE (tenant_id, id),
  UNIQUE (tenant_id, report_schedule_id, email),
  FOREIGN KEY (tenant_id, report_schedule_id) REFERENCES report_schedules (tenant_id, id) ON DELETE CASCADE
);

-- [P] Precio por millón de tokens de cada modelo (para calcular el costo de la IA).
-- Las filas iniciales son DATOS DE PRUEBA: reemplazar por los precios vigentes de cada proveedor.
CREATE TABLE ai_model_prices (
  id                   uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  model_provider       text NOT NULL CHECK (model_provider IN ('anthropic','openai')),
  model_name           text NOT NULL,
  input_usd_per_mtok   numeric(10,4) NOT NULL CHECK (input_usd_per_mtok >= 0),
  output_usd_per_mtok  numeric(10,4) NOT NULL CHECK (output_usd_per_mtok >= 0),
  valid_from           date NOT NULL,
  is_test_data         boolean NOT NULL DEFAULT false,
  UNIQUE (model_provider, model_name, valid_from)
);

CREATE TABLE ai_analyses (
  id               uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id        uuid NOT NULL REFERENCES tenants(id),
  brand_id         uuid NOT NULL,
  requested_by     uuid,                       -- nulo = automático (reporte)
  trigger_source   text NOT NULL CHECK (trigger_source IN ('manual','report','weekly_ads')),
  model_provider   text NOT NULL CHECK (model_provider IN ('anthropic','openai')),
  model_name       text NOT NULL,
  period_start     date NOT NULL,
  period_end       date NOT NULL CHECK (period_end >= period_start),
  status           text NOT NULL DEFAULT 'queued' CHECK (status IN ('queued','running','succeeded','failed')),
  summary          text,
  worked           jsonb,                      -- lista de hallazgos positivos
  not_worked       jsonb,
  input_tokens     integer,
  output_tokens    integer,
  cost_usd         numeric(10,4),
  counts_to_quota  boolean NOT NULL DEFAULT true,
  error            text,
  created_at       timestamptz NOT NULL DEFAULT now(),
  completed_at     timestamptz,
  UNIQUE (tenant_id, id),
  FOREIGN KEY (tenant_id, brand_id) REFERENCES brands (tenant_id, id),
  FOREIGN KEY (tenant_id, requested_by) REFERENCES memberships (tenant_id, id)
);
-- Cuota: 4 análisis por marca y mes (se cuenta con este índice)
CREATE INDEX ai_analyses_quota ON ai_analyses (tenant_id, brand_id, created_at) WHERE counts_to_quota AND status <> 'failed';

CREATE TABLE ai_recommendations (
  id              uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id       uuid NOT NULL REFERENCES tenants(id),
  ai_analysis_id  uuid NOT NULL,
  kind            text NOT NULL CHECK (kind IN ('promote_post','adjust_audience','pause_keyword','add_negative','change_budget','content_idea','best_time','fix_tracking')),
  title           text NOT NULL,
  detail          text NOT NULL,
  subject_type    text,
  subject_id      uuid,
  stage_required  smallint NOT NULL DEFAULT 1 CHECK (stage_required IN (1,2)),  -- 2 = la acción requiere operar ads
  status          text NOT NULL DEFAULT 'open' CHECK (status IN ('open','applied','dismissed')),
  decided_by      uuid,
  decided_at      timestamptz,
  UNIQUE (tenant_id, id),
  FOREIGN KEY (tenant_id, ai_analysis_id) REFERENCES ai_analyses (tenant_id, id) ON DELETE CASCADE,
  FOREIGN KEY (tenant_id, decided_by) REFERENCES memberships (tenant_id, id)
);

-- Uso de IA para textos (adaptar a cada red, ideas) · solo inserción
CREATE TABLE ai_text_generations (
  id               uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id        uuid NOT NULL REFERENCES tenants(id),
  membership_id    uuid NOT NULL,
  content_item_id  uuid,
  purpose          text NOT NULL CHECK (purpose IN ('adapt_per_network','caption','commercial_date_idea','best_time_explanation')),
  model_provider   text NOT NULL CHECK (model_provider IN ('anthropic','openai')),
  model_name       text NOT NULL,
  input_tokens     integer NOT NULL DEFAULT 0,
  output_tokens    integer NOT NULL DEFAULT 0,
  created_at       timestamptz NOT NULL DEFAULT now(),
  UNIQUE (tenant_id, id),
  FOREIGN KEY (tenant_id, membership_id) REFERENCES memberships (tenant_id, id),
  FOREIGN KEY (tenant_id, content_item_id) REFERENCES content_items (tenant_id, id) ON DELETE SET NULL (content_item_id)
);

CREATE TABLE reports (
  id                  uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id           uuid NOT NULL REFERENCES tenants(id),
  brand_id            uuid NOT NULL,
  report_schedule_id  uuid,                   -- nulo = reporte manual con rango libre
  period_start        date NOT NULL,
  period_end          date NOT NULL CHECK (period_end >= period_start),
  compare_previous    boolean NOT NULL DEFAULT true,
  sections            text[] NOT NULL,
  status              text NOT NULL DEFAULT 'queued' CHECK (status IN ('queued','generating','ready','sent','failed')),
  file_id             uuid,
  ai_analysis_id      uuid,
  generated_at        timestamptz,
  sent_at             timestamptz,
  error               text,
  created_at          timestamptz NOT NULL DEFAULT now(),
  UNIQUE (tenant_id, id),
  CHECK (status NOT IN ('ready','sent') OR file_id IS NOT NULL),
  FOREIGN KEY (tenant_id, brand_id) REFERENCES brands (tenant_id, id),
  FOREIGN KEY (tenant_id, report_schedule_id) REFERENCES report_schedules (tenant_id, id) ON DELETE SET NULL (report_schedule_id),
  FOREIGN KEY (tenant_id, file_id) REFERENCES files (tenant_id, id),
  FOREIGN KEY (tenant_id, ai_analysis_id) REFERENCES ai_analyses (tenant_id, id)
);
CREATE INDEX ON reports (tenant_id, brand_id, period_end DESC);

-- Envíos de cada reporte (solo inserción)
CREATE TABLE report_deliveries (
  id                   uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id            uuid NOT NULL REFERENCES tenants(id),
  report_id            uuid NOT NULL,
  email                text NOT NULL,
  outcome              text NOT NULL CHECK (outcome IN ('sent','bounced','failed')),
  provider_message_id  text,
  occurred_at          timestamptz NOT NULL DEFAULT now(),
  UNIQUE (tenant_id, id),
  FOREIGN KEY (tenant_id, report_id) REFERENCES reports (tenant_id, id)
);

-- =====================================================================
-- FASE 6 · OPERACIÓN DE ADS (etapa 2)
-- =====================================================================

-- Biblioteca de públicos por marca
CREATE TABLE audiences (
  id                    uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id             uuid NOT NULL REFERENCES tenants(id),
  brand_id              uuid NOT NULL,
  ad_account_id         uuid NOT NULL,
  name                  text NOT NULL,
  description           text,
  kind                  text NOT NULL CHECK (kind IN ('saved','custom','lookalike')),
  targeting             jsonb NOT NULL,        -- edades, zonas, intereses, como los acepte la plataforma
  external_audience_id  text,
  created_by            uuid,
  created_at            timestamptz NOT NULL DEFAULT now(),
  updated_at            timestamptz NOT NULL DEFAULT now(),
  deleted_at            timestamptz,
  UNIQUE (tenant_id, id),
  FOREIGN KEY (tenant_id, brand_id) REFERENCES brands (tenant_id, id),
  FOREIGN KEY (tenant_id, ad_account_id) REFERENCES ad_accounts (tenant_id, id),
  FOREIGN KEY (tenant_id, created_by) REFERENCES memberships (tenant_id, id)
);
ALTER TABLE ad_sets ADD FOREIGN KEY (tenant_id, audience_id) REFERENCES audiences (tenant_id, id) ON DELETE SET NULL (audience_id);

-- Promoción de una publicación orgánica desde Plannio
CREATE TABLE promotions (
  id                uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id         uuid NOT NULL REFERENCES tenants(id),
  brand_id          uuid NOT NULL,
  ad_account_id     uuid NOT NULL,
  external_post_id  uuid NOT NULL,
  audience_id       uuid,
  objective         text NOT NULL CHECK (objective IN ('messages','reach','traffic','leads','engagement')),
  budget_total      numeric(14,2) NOT NULL CHECK (budget_total > 0),
  currency          char(3) NOT NULL,
  start_on          date NOT NULL,
  end_on            date NOT NULL CHECK (end_on >= start_on),
  status            text NOT NULL DEFAULT 'draft' CHECK (status IN ('draft','submitted','active','paused','completed','rejected','failed')),
  ad_campaign_id    uuid,
  ai_recommendation_id uuid,
  created_by        uuid NOT NULL,
  created_at        timestamptz NOT NULL DEFAULT now(),
  updated_at        timestamptz NOT NULL DEFAULT now(),
  UNIQUE (tenant_id, id),
  FOREIGN KEY (tenant_id, brand_id) REFERENCES brands (tenant_id, id),
  FOREIGN KEY (tenant_id, ad_account_id) REFERENCES ad_accounts (tenant_id, id),
  FOREIGN KEY (tenant_id, external_post_id) REFERENCES external_posts (tenant_id, id),
  FOREIGN KEY (tenant_id, audience_id) REFERENCES audiences (tenant_id, id),
  FOREIGN KEY (tenant_id, ad_campaign_id) REFERENCES ad_campaigns (tenant_id, id),
  FOREIGN KEY (tenant_id, ai_recommendation_id) REFERENCES ai_recommendations (tenant_id, id),
  FOREIGN KEY (tenant_id, created_by) REFERENCES memberships (tenant_id, id)
);

-- Palabras clave de Google Ads y su rendimiento diario
CREATE TABLE gads_keywords (
  id              uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id       uuid NOT NULL REFERENCES tenants(id),
  ad_campaign_id  uuid NOT NULL,
  external_id     text NOT NULL,
  ad_group_name   text NOT NULL,
  keyword_text    text NOT NULL,
  match_type      text NOT NULL CHECK (match_type IN ('exact','phrase','broad')),
  status          text NOT NULL,
  synced_at       timestamptz NOT NULL DEFAULT now(),
  UNIQUE (tenant_id, id),
  UNIQUE (tenant_id, ad_campaign_id, external_id),
  FOREIGN KEY (tenant_id, ad_campaign_id) REFERENCES ad_campaigns (tenant_id, id) ON DELETE CASCADE
);
CREATE TABLE gads_keyword_daily (
  tenant_id         uuid NOT NULL REFERENCES tenants(id),
  gads_keyword_id   uuid NOT NULL,
  metric_on         date NOT NULL,
  cost              numeric(14,2) NOT NULL DEFAULT 0,
  clicks            bigint NOT NULL DEFAULT 0,
  impressions       bigint NOT NULL DEFAULT 0,
  conversions       numeric(14,2) NOT NULL DEFAULT 0,
  PRIMARY KEY (tenant_id, gads_keyword_id, metric_on),
  FOREIGN KEY (tenant_id, gads_keyword_id) REFERENCES gads_keywords (tenant_id, id) ON DELETE CASCADE
);

-- Búsquedas reales que activaron anuncios (por periodo)
CREATE TABLE gads_search_terms (
  id              uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id       uuid NOT NULL REFERENCES tenants(id),
  ad_campaign_id  uuid NOT NULL,
  term            text NOT NULL,
  period_start    date NOT NULL,
  period_end      date NOT NULL CHECK (period_end >= period_start),
  clicks          bigint NOT NULL DEFAULT 0,
  cost            numeric(14,2) NOT NULL DEFAULT 0,
  conversions     numeric(14,2) NOT NULL DEFAULT 0,
  UNIQUE (tenant_id, id),
  UNIQUE (tenant_id, ad_campaign_id, term, period_start, period_end),
  FOREIGN KEY (tenant_id, ad_campaign_id) REFERENCES ad_campaigns (tenant_id, id) ON DELETE CASCADE
);

-- Palabras negativas sugeridas por la IA
CREATE TABLE negative_keyword_suggestions (
  id              uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id       uuid NOT NULL REFERENCES tenants(id),
  ad_campaign_id  uuid NOT NULL,
  ai_analysis_id  uuid,
  term            text NOT NULL,
  reason          text NOT NULL,
  status          text NOT NULL DEFAULT 'suggested' CHECK (status IN ('suggested','added','dismissed')),
  decided_by      uuid,
  decided_at      timestamptz,
  UNIQUE (tenant_id, id),
  FOREIGN KEY (tenant_id, ad_campaign_id) REFERENCES ad_campaigns (tenant_id, id) ON DELETE CASCADE,
  FOREIGN KEY (tenant_id, ai_analysis_id) REFERENCES ai_analyses (tenant_id, id) ON DELETE SET NULL (ai_analysis_id),
  FOREIGN KEY (tenant_id, decided_by) REFERENCES memberships (tenant_id, id)
);
CREATE UNIQUE INDEX negative_suggestion_open ON negative_keyword_suggestions (tenant_id, ad_campaign_id, lower(term)) WHERE status = 'suggested';

-- Acciones ejecutadas sobre anuncios desde Plannio (solo inserción)
CREATE TABLE ad_actions (
  id                   uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id            uuid NOT NULL REFERENCES tenants(id),
  ad_account_id        uuid NOT NULL,
  membership_id        uuid NOT NULL,
  action               text NOT NULL CHECK (action IN ('pause','activate','change_budget','add_negative','pause_keyword','create_ad','promote_post')),
  subject_type         text NOT NULL,
  subject_external_id  text,
  payload              jsonb NOT NULL DEFAULT '{}',
  outcome              text NOT NULL CHECK (outcome IN ('success','error')),
  error                text,
  acted_at             timestamptz NOT NULL DEFAULT now(),
  UNIQUE (tenant_id, id),
  FOREIGN KEY (tenant_id, ad_account_id) REFERENCES ad_accounts (tenant_id, id),
  FOREIGN KEY (tenant_id, membership_id) REFERENCES memberships (tenant_id, id)
);

-- =====================================================================
-- RLS, TRIGGERS Y PERMISOS (se aplican por catálogo, no tabla por tabla)
-- =====================================================================
DO $$
DECLARE
  t text;
  platform_tables text[] := ARRAY['plans','tenants','subscriptions','users','permissions','system_roles',
    'system_role_permissions','platforms','connection_providers','platform_formats',
    'platform_access_applications','platform_integrations','metric_definitions','commercial_dates','ai_model_prices'];
  append_only text[] := ARRAY['audit_events','connection_events','publish_attempts','report_deliveries',
    'ad_actions','ai_text_generations'];
BEGIN
  FOR t IN SELECT table_name FROM information_schema.columns
           WHERE table_schema = 'public' AND column_name = 'tenant_id'
             AND table_name <> ALL (platform_tables)
           GROUP BY table_name
  LOOP
    EXECUTE format('ALTER TABLE %I ENABLE ROW LEVEL SECURITY', t);
    EXECUTE format('ALTER TABLE %I FORCE ROW LEVEL SECURITY', t);
    EXECUTE format('CREATE POLICY tenant_isolation ON %I USING (tenant_id = current_tenant_id()) WITH CHECK (tenant_id = current_tenant_id())', t);
    IF t = ANY (append_only) THEN
      EXECUTE format('GRANT SELECT, INSERT ON %I TO plannio_app', t);
    ELSE
      EXECUTE format('GRANT SELECT, INSERT, UPDATE, DELETE ON %I TO plannio_app', t);
    END IF;
  END LOOP;

  FOREACH t IN ARRAY append_only LOOP
    EXECUTE format('CREATE TRIGGER %I BEFORE UPDATE OR DELETE ON %I FOR EACH ROW EXECUTE FUNCTION reject_mutation()', t || '_no_mutation', t);
    EXECUTE format('CREATE TRIGGER %I BEFORE TRUNCATE ON %I FOR EACH STATEMENT EXECUTE FUNCTION reject_mutation()', t || '_no_truncate', t);
  END LOOP;

  FOR t IN SELECT table_name FROM information_schema.columns
           WHERE table_schema = 'public' AND column_name = 'updated_at' GROUP BY table_name
  LOOP
    EXECUTE format('CREATE TRIGGER %I BEFORE UPDATE ON %I FOR EACH ROW EXECUTE FUNCTION set_updated_at()', t || '_updated_at', t);
  END LOOP;

  FOR t IN SELECT table_name FROM information_schema.columns
           WHERE table_schema = 'public' AND column_name = 'lock_version' GROUP BY table_name
  LOOP
    EXECUTE format('CREATE TRIGGER %I BEFORE UPDATE ON %I FOR EACH ROW EXECUTE FUNCTION bump_lock_version()', t || '_lock_version', t);
  END LOOP;

  -- Catálogos de plataforma: la aplicación solo los lee (no ve tenants, planes ni suscripciones de otros)
  GRANT SELECT ON plans, permissions, system_roles, system_role_permissions, platforms,
                  connection_providers, platform_formats, metric_definitions, commercial_dates, ai_model_prices TO plannio_app;
  -- platform_integrations: la aplicación lee la configuración sin los secretos (vista integration_settings)
  GRANT SELECT ON users TO plannio_app;   -- la API resuelve usuarios por correo al iniciar sesión
  GRANT ALL ON ALL TABLES IN SCHEMA public TO plannio_platform;
  EXECUTE 'REVOKE UPDATE, DELETE, TRUNCATE ON audit_events, connection_events, publish_attempts, report_deliveries, ad_actions, ai_text_generations FROM plannio_platform';
END $$;

-- La agencia activa, visible para la aplicación sin acceso a la tabla de tenants
CREATE VIEW current_tenant WITH (security_barrier) AS
  SELECT t.id, t.name, t.slug, t.status, t.country, t.timezone, t.locale
  FROM tenants t WHERE t.id = current_tenant_id();
CREATE OR REPLACE FUNCTION current_tenant_row() RETURNS SETOF current_tenant
  LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$ SELECT * FROM current_tenant $$;
GRANT EXECUTE ON FUNCTION current_tenant_row() TO plannio_app;

-- Resuelve la agencia por subdominio o dominio propio (antes de fijar app.tenant_id)
CREATE OR REPLACE FUNCTION resolve_tenant_id(host text) RETURNS uuid
  LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
  SELECT COALESCE(
    (SELECT b.tenant_id FROM tenant_branding b WHERE lower(b.custom_domain) = lower(host) AND b.domain_verified_at IS NOT NULL),
    (SELECT t.id FROM tenants t WHERE t.slug = split_part(lower(host), '.', 1) AND t.status <> 'cancelled'))
$$;
GRANT EXECUTE ON FUNCTION resolve_tenant_id(text) TO plannio_app;

-- Análisis de IA usados por una marca en el mes de una fecha
CREATE OR REPLACE FUNCTION ai_analyses_used(p_brand uuid, p_month date) RETURNS integer
  LANGUAGE sql STABLE AS $$
  SELECT count(*)::int FROM ai_analyses
  WHERE tenant_id = current_tenant_id() AND brand_id = p_brand
    AND counts_to_quota AND status <> 'failed'
    AND created_at >= date_trunc('month', p_month) AND created_at < date_trunc('month', p_month) + interval '1 month'
$$;
GRANT EXECUTE ON FUNCTION ai_analyses_used(uuid, date) TO plannio_app;

-- =====================================================================
-- CATÁLOGOS
-- =====================================================================
INSERT INTO plans (code, name, price_monthly, included_brands, extra_brand_price, max_users, ai_analyses_per_brand, includes_ads_operation, includes_white_label) VALUES
  ('inicial', 'Inicial', 99,  3, 20, 2,    4, false, false),
  ('agencia', 'Agencia', 299, 10, 20, 5,   4, true,  false),
  ('pro',     'Pro',     599, 25, 20, NULL, 4, true,  true);

INSERT INTO connection_providers (code, name) VALUES
  ('direct',  'Conexión directa con la plataforma');

INSERT INTO platforms (code, name, kind, supports_publish, supports_metrics, stage, text_limit) VALUES
  ('facebook',        'Facebook',              'social',    true,  true, 1, 63206),
  ('instagram',       'Instagram',             'social',    true,  true, 1, 2200),
  ('linkedin',        'LinkedIn',              'social',    true,  true, 1, 3000),
  ('tiktok',          'TikTok',                'social',    true,  true, 1, 2200),
  ('youtube',         'YouTube',               'social',    true,  true, 1, 5000),
  ('google_business', 'Google Business Profile','social',   true,  true, 1, 1500),
  ('meta_ads',        'Meta Ads',              'ads',       false, true, 1, NULL),
  ('google_ads',      'Google Ads',            'ads',       false, true, 1, NULL),
  ('tiktok_ads',      'TikTok Ads',            'ads',       false, true, 1, NULL),
  ('ga4',             'Google Analytics 4',    'analytics', false, true, 1, NULL),
  ('search_console',  'Google Search Console', 'analytics', false, true, 3, NULL),
  ('canva',           'Canva',                 'design',    false, false, 1, NULL);

INSERT INTO platform_formats (platform_code, format, name) VALUES
  ('instagram','feed','Post de feed'),('instagram','carousel','Carrusel'),('instagram','reel','Reel'),('instagram','story','Historia'),
  ('facebook','feed','Post de feed'),('facebook','carousel','Carrusel'),('facebook','reel','Reel'),('facebook','story','Historia'),
  ('linkedin','li_post','Publicación'),('linkedin','li_carousel','Carrusel (documento)'),
  ('tiktok','tiktok_video','Video de TikTok'),
  ('youtube','yt_short','Short de YouTube'),('youtube','yt_video','Video de YouTube'),
  ('google_business','gbp_update','Novedad'),('google_business','gbp_offer','Oferta'),('google_business','gbp_event','Evento');

INSERT INTO metric_definitions (code, platform_code, common_code, name, unit, level) VALUES
  ('fb.followers','facebook','followers','Seguidores','count','account'),
  ('fb.reach','facebook','reach','Alcance','count','account'),
  ('fb.impressions','facebook','impressions','Impresiones','count','account'),
  ('fb.interactions','facebook','interactions','Interacciones','count','account'),
  ('fb.link_clicks','facebook','clicks','Clics','count','account'),
  ('fb.post_reach','facebook','reach','Alcance de la publicación','count','post'),
  ('fb.post_interactions','facebook','interactions','Interacciones de la publicación','count','post'),
  ('ig.followers','instagram','followers','Seguidores','count','account'),
  ('ig.reach','instagram','reach','Alcance','count','account'),
  ('ig.profile_views','instagram','profile_views','Visitas al perfil','count','account'),
  ('ig.website_clicks','instagram','clicks','Clics al sitio web','count','account'),
  ('ig.post_reach','instagram','reach','Alcance de la publicación','count','post'),
  ('ig.post_interactions','instagram','interactions','Interacciones de la publicación','count','post'),
  ('ig.post_saves','instagram','saves','Guardados','count','post'),
  ('ig.video_views','instagram','video_views','Reproducciones','count','post'),
  ('li.followers','linkedin','followers','Seguidores','count','account'),
  ('li.impressions','linkedin','impressions','Impresiones','count','account'),
  ('li.interactions','linkedin','interactions','Interacciones','count','account'),
  ('li.clicks','linkedin','clicks','Clics','count','account'),
  ('li.post_impressions','linkedin','impressions','Impresiones de la publicación','count','post'),
  ('tt.followers','tiktok','followers','Seguidores','count','account'),
  ('tt.video_views','tiktok','video_views','Vistas','count','account'),
  ('tt.interactions','tiktok','interactions','Interacciones','count','account'),
  ('tt.post_views','tiktok','video_views','Vistas del video','count','post'),
  ('tt.post_watch_time','tiktok','watch_time','Tiempo de reproducción','seconds','post'),
  ('yt.subscribers','youtube','followers','Suscriptores','count','account'),
  ('yt.views','youtube','video_views','Vistas','count','account'),
  ('yt.watch_time','youtube','watch_time','Tiempo de visualización','seconds','account'),
  ('yt.post_views','youtube','video_views','Vistas del video','count','post'),
  ('gbp.profile_views','google_business','profile_views','Vistas de la ficha','count','account'),
  ('gbp.calls','google_business','calls','Llamadas','count','account'),
  ('gbp.directions','google_business','directions','Solicitudes de ruta','count','account'),
  ('gbp.website_clicks','google_business','clicks','Clics al sitio web','count','account'),
  ('gbp.new_reviews','google_business','reviews','Reseñas nuevas','count','account');

INSERT INTO commercial_dates (name, kind, date_on, month_hint, is_date_confirmed, idea_hint) VALUES
  ('Día de Todos los Santos', 'holiday',    '2026-11-01', NULL, true,  'Aviso de horario de atención en Google Business y redes.'),
  ('Black Friday',            'commercial', '2026-11-27', NULL, true,  'Ofertas por tiempo limitado: anunciar la víspera y recordar el mismo día.'),
  ('Cyber Monday',            'commercial', '2026-11-30', NULL, true,  'Descuentos exclusivos en la web.'),
  ('Cyber Wow',               'commercial', NULL,         11,   false, 'Preparar ofertas con anticipación; confirmar fechas cuando se anuncien.'),
  ('Inmaculada Concepción',   'holiday',    '2026-12-08', NULL, true,  'Aviso de horario por feriado.'),
  ('Batalla de Ayacucho',     'holiday',    '2026-12-09', NULL, true,  'Aviso de horario por feriado.'),
  ('Navidad',                 'commercial', '2026-12-25', NULL, true,  'Campaña de regalos y saludos; empezar tres semanas antes.'),
  ('Año Nuevo',               'holiday',    '2027-01-01', NULL, true,  'Saludo y resumen del año.'),
  ('Día de San Valentín',     'commercial', '2027-02-14', NULL, true,  'Promociones para parejas y amigos.'),
  ('Semana Santa',            'holiday',    '2027-03-25', NULL, true,  'Jueves y Viernes Santo: horarios y contenido de temporada.'),
  ('Día del Trabajo',         'holiday',    '2027-05-01', NULL, true,  'Saludo a trabajadores y aviso de horario.'),
  ('Día de la Madre',         'commercial', '2027-05-09', NULL, true,  'Campaña principal del primer semestre; empezar tres semanas antes.'),
  ('Día del Padre',           'commercial', '2027-06-20', NULL, true,  'Regalos y experiencias; empezar dos semanas antes.'),
  ('San Pedro y San Pablo',   'holiday',    '2027-06-29', NULL, true,  'Aviso de horario por feriado.'),
  ('Fiestas Patrias',         'commercial', '2027-07-28', NULL, true,  'Campaña patriótica y ofertas de gratificación.'),
  ('Santa Rosa de Lima',      'holiday',    '2027-08-30', NULL, true,  'Aviso de horario por feriado.'),
  ('Combate de Angamos',      'holiday',    '2027-10-08', NULL, true,  'Aviso de horario por feriado.'),
  ('Día de la Canción Criolla','commercial','2027-10-31', NULL, true,  'Contenido de música criolla y promociones temáticas.');

INSERT INTO permissions (code, module, description) VALUES
  ('agency.settings.manage','agencia','Configurar la agencia, marca blanca y facturación'),
  ('users.manage','agencia','Invitar y administrar usuarios y roles'),
  ('brands.manage','marcas','Crear, editar y archivar marcas y clientes'),
  ('brands.view','marcas','Ver las marcas asignadas'),
  ('connections.manage','conexiones','Conectar, reconectar y desconectar cuentas'),
  ('connections.request','conexiones','Enviar enlaces de conexión al cliente'),
  ('metrics.view','metricas','Ver métricas de redes, ads y GA4'),
  ('alerts.manage','metricas','Configurar y cerrar alertas'),
  ('content.create','publicacion','Crear y editar publicaciones'),
  ('content.schedule','publicacion','Programar y publicar'),
  ('content.delete','publicacion','Eliminar publicaciones'),
  ('content.approve','publicacion','Aprobar o pedir cambios'),
  ('media.import','publicacion','Importar desde Canva y subir archivos'),
  ('reports.view','reportes','Ver y descargar reportes'),
  ('reports.manage','reportes','Programar y enviar reportes'),
  ('ai.analyze','ia','Generar análisis con IA'),
  ('ai.text','ia','Adaptar textos con IA'),
  ('ads.view','ads','Ver campañas y públicos'),
  ('ads.operate','ads','Promocionar, pausar, cambiar presupuestos y palabras clave'),
  ('audiences.manage','ads','Administrar la biblioteca de públicos'),
  ('audit.view','agencia','Ver la auditoría');

INSERT INTO system_roles (code, name, audience, description) VALUES
  ('owner',      'Dueño de la agencia',        'agency', 'Acceso total, incluida la facturación'),
  ('admin',      'Administrador',              'agency', 'Gestiona marcas, usuarios y conexiones'),
  ('analyst',    'Analista / trafficker',      'agency', 'Métricas, IA, reportes y operación de ads'),
  ('designer',   'Diseñador / community manager','agency','Crea y programa publicaciones'),
  ('client_viewer',  'Cliente (solo lectura)', 'client', 'Ve su panel y sus reportes'),
  ('client_approver','Cliente (aprobador)',    'client', 'Ve su panel, sus reportes y aprueba publicaciones');

INSERT INTO system_role_permissions (role_code, permission_code)
SELECT 'owner', code FROM permissions;
INSERT INTO system_role_permissions (role_code, permission_code)
SELECT 'admin', code FROM permissions WHERE code <> 'agency.settings.manage';
INSERT INTO system_role_permissions (role_code, permission_code) VALUES
  ('analyst','brands.view'),('analyst','metrics.view'),('analyst','alerts.manage'),('analyst','reports.view'),('analyst','reports.manage'),
  ('analyst','ai.analyze'),('analyst','ai.text'),('analyst','ads.view'),('analyst','ads.operate'),('analyst','audiences.manage'),
  ('analyst','connections.request'),('analyst','content.create'),('analyst','content.schedule'),
  ('designer','brands.view'),('designer','metrics.view'),('designer','content.create'),('designer','content.schedule'),
  ('designer','media.import'),('designer','ai.text'),('designer','reports.view'),
  ('client_viewer','brands.view'),('client_viewer','metrics.view'),('client_viewer','reports.view'),
  ('client_approver','brands.view'),('client_approver','metrics.view'),('client_approver','reports.view'),('client_approver','content.approve');

-- Copia roles y permisos de sistema a una agencia nueva. Idempotente.
CREATE OR REPLACE FUNCTION seed_tenant_defaults(p_tenant uuid) RETURNS void
  LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
BEGIN
  PERFORM set_config('app.tenant_id', p_tenant::text, true);
  INSERT INTO roles (tenant_id, code, name, audience, is_system)
  SELECT p_tenant, code, name, audience, true FROM system_roles
  ON CONFLICT (tenant_id, code) DO NOTHING;
  INSERT INTO role_permissions (tenant_id, role_id, permission_code)
  SELECT p_tenant, r.id, srp.permission_code
  FROM roles r JOIN system_role_permissions srp ON srp.role_code = r.code
  WHERE r.tenant_id = p_tenant AND r.is_system
  ON CONFLICT DO NOTHING;
  INSERT INTO alert_rules (tenant_id, kind, threshold, window_days, channel)
  SELECT p_tenant, k, th, 7, 'in_app' FROM (VALUES
    ('reach_drop', 20.0), ('cost_per_result_spike', 25.0), ('connection_expiring', NULL::numeric),
    ('keyword_waste', 100.0), ('post_outperform', 200.0), ('commercial_date', NULL)) v(k, th)
  WHERE NOT EXISTS (SELECT 1 FROM alert_rules a WHERE a.tenant_id = p_tenant AND a.brand_id IS NULL AND a.kind = v.k);
END $$;
GRANT EXECUTE ON FUNCTION seed_tenant_defaults(uuid) TO plannio_platform;

GRANT SELECT ON current_tenant TO plannio_app;
GRANT ALL ON current_tenant TO plannio_platform;

-- =====================================================================
-- INTEGRACIONES: lectura sin secretos para la aplicación
-- =====================================================================
CREATE VIEW integration_settings WITH (security_barrier) AS
  SELECT platform_code, environment, is_enabled, use_fake_connector, client_id, extra_settings,
         api_version, api_version_review_on, api_base_url, redirect_uri, scopes,
         project_daily_publish_limit, account_daily_publish_limit, requests_per_minute,
         access_status, restriction_note
  FROM platform_integrations;
GRANT SELECT ON integration_settings TO plannio_app;

-- Los secretos cifrados se entregan solo por esta función (la aplicación los descifra con su llave)
CREATE OR REPLACE FUNCTION integration_secrets(p_platform text)
  RETURNS TABLE (client_secret_enc bytea, extra_secrets_enc bytea)
  LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
  SELECT client_secret_enc, extra_secrets_enc FROM platform_integrations
  WHERE platform_code = p_platform AND is_enabled
$$;
REVOKE ALL ON FUNCTION integration_secrets(text) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION integration_secrets(text) TO plannio_app;
GRANT ALL ON platform_integrations, ai_model_prices, content_variant_tiktok_options TO plannio_platform;
GRANT ALL ON integration_settings TO plannio_platform;

-- Campos listos por plataforma (dominio provisional gestiones.intelectalab.com).
-- api_version queda vacía a propósito: se completa con la versión vigente al implementar.
INSERT INTO platform_integrations (platform_code, redirect_uri, scopes, project_daily_publish_limit, account_daily_publish_limit, restriction_note) VALUES
  ('facebook',        'https://gestiones.intelectalab.com/conexiones/callback/meta', ARRAY['pages_show_list','pages_read_engagement','read_insights','pages_manage_posts','business_management'], NULL, NULL, NULL),
  ('instagram',       'https://gestiones.intelectalab.com/conexiones/callback/meta', ARRAY['instagram_basic','instagram_manage_insights','instagram_content_publish'], NULL, NULL, 'Se conecta con inicio de sesión de Facebook (la variante con inicio de sesión de Instagram no da acceso a anuncios).'),
  ('meta_ads',        'https://gestiones.intelectalab.com/conexiones/callback/meta', ARRAY['ads_read','business_management'], NULL, NULL, 'ads_management se agrega en la etapa 2.'),
  ('google_ads',      'https://gestiones.intelectalab.com/conexiones/callback/google', ARRAY['https://www.googleapis.com/auth/adwords'], NULL, NULL, 'Nivel de acceso ligado al proyecto de Google Cloud; ya no hay token de desarrollador.'),
  ('ga4',             'https://gestiones.intelectalab.com/conexiones/callback/google', ARRAY['https://www.googleapis.com/auth/analytics.readonly'], NULL, NULL, NULL),
  ('search_console',  'https://gestiones.intelectalab.com/conexiones/callback/google', ARRAY['https://www.googleapis.com/auth/webmasters.readonly'], NULL, NULL, 'Etapa 3.'),
  ('youtube',         'https://gestiones.intelectalab.com/conexiones/callback/google', ARRAY['https://www.googleapis.com/auth/youtube.upload','https://www.googleapis.com/auth/youtube.readonly'], 100, NULL, 'Cuota por defecto: 100 subidas por día en todo el proyecto.'),
  ('google_business', 'https://gestiones.intelectalab.com/conexiones/callback/google', ARRAY['https://www.googleapis.com/auth/business.manage'], NULL, NULL, 'Sin aprobación del formulario la cuota es 0 y las llamadas devuelven error 429.'),
  ('tiktok',          'https://gestiones.intelectalab.com/conexiones/callback/tiktok', ARRAY['user.info.basic','user.info.profile','user.info.stats','video.list','video.upload','video.publish'], NULL, 15, 'Sin auditoría de publicación directa, lo publicado queda privado y solo 5 usuarios pueden publicar por día.'),
  ('tiktok_ads',      'https://gestiones.intelectalab.com/conexiones/callback/tiktok-ads', ARRAY[]::text[], NULL, NULL, 'Portal separado: TikTok API for Business.'),
  ('linkedin',        'https://gestiones.intelectalab.com/conexiones/callback/linkedin', ARRAY['r_organization_social','w_organization_social','rw_organization_admin','r_organization_followers'], NULL, NULL, 'Nivel Development: 500 llamadas por app cada 24 horas. Datos de actividad social: máximo 48 horas guardados.'),
  ('canva',           'https://gestiones.intelectalab.com/conexiones/callback/canva', ARRAY['design:meta:read','design:content:read','asset:read'], NULL, NULL, 'Integración pública; no se edita mientras está en revisión.');

-- Precios de prueba (NO son precios reales: reemplazar antes de producción)
INSERT INTO ai_model_prices (model_provider, model_name, input_usd_per_mtok, output_usd_per_mtok, valid_from, is_test_data) VALUES
  ('anthropic', 'claude-modelo-de-prueba', 3.0000, 15.0000, '2026-10-01', true),
  ('openai',    'gpt-modelo-de-prueba',    2.5000, 10.0000, '2026-10-01', true);

-- Explicación de cada métrica para el cliente (glosario) y retraso típico estimado
UPDATE metric_definitions SET description = CASE common_code
  WHEN 'followers'     THEN 'Personas que siguen la cuenta al cierre del día.'
  WHEN 'reach'         THEN 'Personas distintas que vieron el contenido al menos una vez.'
  WHEN 'impressions'   THEN 'Veces que se mostró el contenido; una misma persona puede sumar varias.'
  WHEN 'interactions'  THEN 'Acciones sobre el contenido: reacciones, comentarios, compartidos y guardados.'
  WHEN 'clicks'        THEN 'Clics hacia el sitio web u otros enlaces de la cuenta.'
  WHEN 'video_views'   THEN 'Reproducciones de los videos.'
  WHEN 'watch_time'    THEN 'Tiempo total que se reprodujeron los videos.'
  WHEN 'profile_views' THEN 'Visitas al perfil o a la ficha.'
  WHEN 'saves'         THEN 'Veces que alguien guardó la publicación para verla después.'
  WHEN 'calls'         THEN 'Llamadas hechas desde el botón de la ficha de Google.'
  WHEN 'directions'    THEN 'Personas que pidieron la ruta para llegar al local.'
  WHEN 'reviews'       THEN 'Reseñas nuevas recibidas en Google.'
END,
comparability_note = CASE common_code
  WHEN 'followers'     THEN 'En YouTube se llaman suscriptores. Una persona puede seguir la marca en varias redes: los seguidores no se suman como personas únicas.'
  WHEN 'reach'         THEN 'Cada red calcula las personas únicas por su cuenta: no se puede sumar el alcance de varias redes, porque la misma persona se contaría más de una vez. El total del panel es una suma de referencia, no personas únicas.'
  WHEN 'impressions'   THEN 'Siempre es igual o mayor que el alcance. Meta viene reemplazando «impresiones» por «visualizaciones» en sus estadísticas; confirmar el nombre vigente al implementar.'
  WHEN 'interactions'  THEN 'Cada red incluye acciones distintas: LinkedIn puede sumar clics y TikTok no tiene guardados en todas sus métricas. Comparar la tendencia de cada red, no el número entre redes.'
  WHEN 'clicks'        THEN 'En Instagram los enlaces del texto no son clicables: solo cuenta el enlace del perfil.'
  WHEN 'video_views'   THEN 'Cada red exige un tiempo mínimo distinto para contar una vista: no comparar vistas de TikTok con vistas de YouTube.'
  WHEN 'watch_time'    THEN 'Se informa en segundos y luego se muestra en horas y minutos.'
  ELSE NULL
END;
UPDATE metric_definitions SET data_delay_hours = CASE platform_code
  WHEN 'facebook' THEN 24 WHEN 'instagram' THEN 24 WHEN 'linkedin' THEN 48
  WHEN 'tiktok' THEN 48 WHEN 'youtube' THEN 48 WHEN 'google_business' THEN 72 ELSE 24 END;

-- Recalcula el estado de una publicación a partir de sus variantes (la llama PublishVariantJob)
CREATE OR REPLACE FUNCTION refresh_content_item_status(p_item uuid) RETURNS void
  LANGUAGE plpgsql AS $$
DECLARE total int; pub int; failed int; pending int;
BEGIN
  SELECT count(*), count(*) FILTER (WHERE status = 'published'), count(*) FILTER (WHERE status = 'failed'),
         count(*) FILTER (WHERE status IN ('scheduled','publishing','retrying'))
    INTO total, pub, failed, pending
  FROM content_variants WHERE content_item_id = p_item AND status <> 'cancelled';
  IF total = 0 OR pending > 0 THEN
    UPDATE content_items SET status = CASE WHEN pending > 0 AND pub + failed > 0 THEN 'publishing' ELSE status END WHERE id = p_item;
  ELSIF pub = total THEN
    UPDATE content_items SET status = 'published' WHERE id = p_item;
  ELSIF pub > 0 THEN
    UPDATE content_items SET status = 'partially_published' WHERE id = p_item;
  ELSE
    UPDATE content_items SET status = 'failed' WHERE id = p_item;
  END IF;
END $$;
GRANT EXECUTE ON FUNCTION refresh_content_item_status(uuid) TO plannio_app;

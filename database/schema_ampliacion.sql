-- =====================================================================
-- Plannio · ampliación del esquema (prototipo v16)
-- Se ejecuta DESPUÉS de schema.sql. Agrega todo lo que se sumó al
-- alcance después del esquema base: seguridad de cuentas, bandeja,
-- reportes con plantillas, crecimiento, equipo, extensiones, facturación,
-- sitio público, consola, marketing, mensajería, chatbot y CRM.
-- Mismas reglas: tablas de agencia con tenant_id, RLS forzado y claves
-- foráneas compuestas; tablas de plataforma sin tenant_id, solo para
-- plannio_platform; tablas de solo inserción protegidas por trigger.
-- =====================================================================
SET client_min_messages = warning;
CREATE EXTENSION IF NOT EXISTS btree_gist;

-- ---------------------------------------------------------------------
-- 1. Cambios a tablas existentes
-- ---------------------------------------------------------------------
ALTER TABLE users   ADD COLUMN mfa_secret_enc bytea,                       -- SENSIBLE (ACC-02)
                    ADD COLUMN mfa_recovery_hashes text[];
ALTER TABLE tenants ADD COLUMN onboarding_step smallint NOT NULL DEFAULT 1 CHECK (onboarding_step BETWEEN 1 AND 5),  -- ONB-01
                    ADD COLUMN onboarding_done_at timestamptz;
ALTER TABLE plans   ADD COLUMN annual_free_months smallint NOT NULL DEFAULT 2 CHECK (annual_free_months BETWEEN 0 AND 6),
                    ADD COLUMN is_visible boolean NOT NULL DEFAULT true,
                    ADD COLUMN is_featured boolean NOT NULL DEFAULT false,
                    ADD COLUMN limits jsonb NOT NULL DEFAULT '{}'::jsonb,     -- competidores, hashtags, IA, almacenamiento
                    ADD COLUMN flags jsonb NOT NULL DEFAULT '{}'::jsonb;      -- bandeja, marca blanca, looker, smartlinks
CREATE UNIQUE INDEX plans_one_featured ON plans ((true)) WHERE is_featured;
ALTER TABLE content_items ADD COLUMN ai_generated boolean NOT NULL DEFAULT false;          -- EQP-07
ALTER TABLE report_recipients ADD COLUMN source text NOT NULL DEFAULT 'agency' CHECK (source IN ('agency','client')),  -- REP-08
                              ADD COLUMN status text NOT NULL DEFAULT 'active' CHECK (status IN ('active','unsubscribed','bounced')),
                              ADD COLUMN added_by uuid,
                              ADD COLUMN created_at timestamptz NOT NULL DEFAULT now(),
                              ADD FOREIGN KEY (tenant_id, added_by) REFERENCES memberships (tenant_id, id);
ALTER TABLE report_deliveries ADD COLUMN recipient_id uuid,
                              ADD FOREIGN KEY (tenant_id, recipient_id) REFERENCES report_recipients (tenant_id, id);   -- REP-11
DO $$ DECLARE c text; BEGIN   -- EQP-06: más proveedores de diseño
  SELECT conname INTO c FROM pg_constraint WHERE conrelid = 'design_tool_connections'::regclass AND contype = 'c' AND pg_get_constraintdef(oid) LIKE '%provider%';
  IF c IS NOT NULL THEN EXECUTE format('ALTER TABLE design_tool_connections DROP CONSTRAINT %I', c); END IF;
END $$;
ALTER TABLE design_tool_connections ADD CHECK (provider IN ('canva','google_drive','adobe_express'));

-- =====================================================================
-- 2. TABLAS DE AGENCIA (tenant_id + RLS)
-- =====================================================================
-- Avisos por persona (NOT-02)
CREATE TABLE notification_preferences (
  id             uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id      uuid NOT NULL REFERENCES tenants(id),
  membership_id  uuid NOT NULL,
  event          text NOT NULL,                       -- approval_requested, publish_failed, access_expiring, report_sent, inbox_message…
  channel        text NOT NULL CHECK (channel IN ('in_app','email','push')),
  enabled        boolean NOT NULL DEFAULT true,
  UNIQUE (tenant_id, id),
  UNIQUE (tenant_id, membership_id, event, channel),
  FOREIGN KEY (tenant_id, membership_id) REFERENCES memberships (tenant_id, id) ON DELETE CASCADE
);
-- Comprobantes electrónicos (FAC-05). Proveedor OSE/PSE: decisión abierta.
CREATE TABLE invoices (
  id               uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id        uuid NOT NULL REFERENCES tenants(id),
  subscription_id  uuid REFERENCES subscriptions(id),
  doc_type         text NOT NULL CHECK (doc_type IN ('boleta','factura','nota_credito')),
  series           varchar(4) NOT NULL,
  number           integer NOT NULL CHECK (number > 0),
  customer_doc     text NOT NULL,                     -- DNI o RUC
  customer_name    text NOT NULL,
  subtotal         numeric(14,2) NOT NULL CHECK (subtotal >= 0),
  igv              numeric(14,2) NOT NULL CHECK (igv >= 0),
  total            numeric(14,2) NOT NULL CHECK (total = subtotal + igv),
  currency         char(3) NOT NULL DEFAULT 'PEN',
  status           text NOT NULL DEFAULT 'pending' CHECK (status IN ('pending','accepted','observed','rejected','voided')),
  provider_ref     text,
  pdf_file_id      uuid,
  xml_file_id      uuid,
  issued_at        timestamptz NOT NULL DEFAULT now(),
  UNIQUE (tenant_id, id),
  UNIQUE (doc_type, series, number),
  FOREIGN KEY (tenant_id, pdf_file_id) REFERENCES files (tenant_id, id),
  FOREIGN KEY (tenant_id, xml_file_id) REFERENCES files (tenant_id, id)
);
-- Bandeja unificada (INB)
CREATE TABLE inbox_threads (
  id                  uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id           uuid NOT NULL REFERENCES tenants(id),
  brand_id            uuid NOT NULL,
  social_account_id   uuid NOT NULL,
  kind                text NOT NULL CHECK (kind IN ('comment','direct_message','review')),
  external_thread_id  text NOT NULL,
  contact_name        text,
  status              text NOT NULL DEFAULT 'open' CHECK (status IN ('open','pending','closed')),
  assigned_to         uuid,
  last_message_at     timestamptz,
  created_at          timestamptz NOT NULL DEFAULT now(),
  updated_at          timestamptz NOT NULL DEFAULT now(),
  UNIQUE (tenant_id, id),
  UNIQUE (tenant_id, social_account_id, external_thread_id),
  FOREIGN KEY (tenant_id, brand_id) REFERENCES brands (tenant_id, id),
  FOREIGN KEY (tenant_id, social_account_id) REFERENCES social_accounts (tenant_id, id),
  FOREIGN KEY (tenant_id, assigned_to) REFERENCES memberships (tenant_id, id)
);
CREATE TABLE inbox_messages (
  id            uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id     uuid NOT NULL REFERENCES tenants(id),
  thread_id     uuid NOT NULL,
  direction     text NOT NULL CHECK (direction IN ('in','out')),
  body          text NOT NULL,
  external_id   text,
  sent_by       uuid,                                 -- membership si es respuesta
  created_at    timestamptz NOT NULL DEFAULT now(),
  UNIQUE (tenant_id, id),
  CHECK (direction = 'in' OR sent_by IS NOT NULL),
  FOREIGN KEY (tenant_id, thread_id) REFERENCES inbox_threads (tenant_id, id) ON DELETE CASCADE,
  FOREIGN KEY (tenant_id, sent_by) REFERENCES memberships (tenant_id, id)
);
-- Reportes con plantillas (REP)
CREATE TABLE report_templates (
  id          uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id   uuid NOT NULL REFERENCES tenants(id),
  name        text NOT NULL,
  is_default  boolean NOT NULL DEFAULT false,
  created_by  uuid,
  created_at  timestamptz NOT NULL DEFAULT now(),
  updated_at  timestamptz NOT NULL DEFAULT now(),
  UNIQUE (tenant_id, id),
  FOREIGN KEY (tenant_id, created_by) REFERENCES memberships (tenant_id, id)
);
CREATE UNIQUE INDEX report_templates_one_default ON report_templates (tenant_id) WHERE is_default;
CREATE TABLE report_template_blocks (
  id           uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id    uuid NOT NULL REFERENCES tenants(id),
  template_id  uuid NOT NULL,
  position     smallint NOT NULL CHECK (position >= 0),
  block_type   text NOT NULL CHECK (block_type IN ('cover','kpis','chart','top_posts','ads','ga4','search_console','reviews','competitors','ai_summary','agency_note','text','divider')),
  config       jsonb NOT NULL DEFAULT '{}'::jsonb,
  UNIQUE (tenant_id, id),
  UNIQUE (tenant_id, template_id, position) DEFERRABLE INITIALLY DEFERRED,
  FOREIGN KEY (tenant_id, template_id) REFERENCES report_templates (tenant_id, id) ON DELETE CASCADE
);
ALTER TABLE report_schedules ADD COLUMN template_id uuid, ADD FOREIGN KEY (tenant_id, template_id) REFERENCES report_templates (tenant_id, id);
ALTER TABLE reports ADD COLUMN template_id uuid, ADD COLUMN agency_note text,
                    ADD FOREIGN KEY (tenant_id, template_id) REFERENCES report_templates (tenant_id, id);
CREATE TABLE report_email_settings (
  id            uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id     uuid NOT NULL REFERENCES tenants(id),
  brand_id      uuid,                                 -- nulo = valor por defecto de la agencia
  subject       text NOT NULL,
  body          text NOT NULL,
  sender_name   text NOT NULL,
  reply_to      text,
  updated_at    timestamptz NOT NULL DEFAULT now(),
  UNIQUE (tenant_id, id),
  FOREIGN KEY (tenant_id, brand_id) REFERENCES brands (tenant_id, id) ON DELETE CASCADE
);
CREATE UNIQUE INDEX report_email_settings_scope ON report_email_settings (tenant_id, coalesce(brand_id, '00000000-0000-0000-0000-000000000000'::uuid));
CREATE TABLE report_share_links (
  id          uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id   uuid NOT NULL REFERENCES tenants(id),
  report_id   uuid NOT NULL,
  token_hash  text NOT NULL UNIQUE,
  expires_at  timestamptz,
  revoked_at  timestamptz,
  views       integer NOT NULL DEFAULT 0,
  created_at  timestamptz NOT NULL DEFAULT now(),
  UNIQUE (tenant_id, id),
  FOREIGN KEY (tenant_id, report_id) REFERENCES reports (tenant_id, id) ON DELETE CASCADE
);
-- Competidores (CRE-01/02)
CREATE TABLE competitor_accounts (
  id             uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id      uuid NOT NULL REFERENCES tenants(id),
  brand_id       uuid NOT NULL,
  platform_code  text NOT NULL REFERENCES platforms(code),
  handle         text NOT NULL,
  external_id    text,
  display_name   text,
  status         text NOT NULL DEFAULT 'active' CHECK (status IN ('active','not_found','paused')),
  created_at     timestamptz NOT NULL DEFAULT now(),
  updated_at     timestamptz NOT NULL DEFAULT now(),
  UNIQUE (tenant_id, id),
  UNIQUE (tenant_id, brand_id, platform_code, handle),
  FOREIGN KEY (tenant_id, brand_id) REFERENCES brands (tenant_id, id) ON DELETE CASCADE
);
CREATE TABLE competitor_metrics_daily (
  tenant_id      uuid NOT NULL REFERENCES tenants(id),
  competitor_id  uuid NOT NULL,
  day            date NOT NULL,
  followers      integer,
  posts          integer,
  interactions   integer,
  PRIMARY KEY (tenant_id, competitor_id, day),
  FOREIGN KEY (tenant_id, competitor_id) REFERENCES competitor_accounts (tenant_id, id) ON DELETE CASCADE
);
CREATE TABLE competitor_posts (
  id                uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id         uuid NOT NULL REFERENCES tenants(id),
  competitor_id     uuid NOT NULL,
  external_post_id  text NOT NULL,
  permalink         text NOT NULL,
  thumbnail_url     text,                              -- solo la miniatura que entrega la API
  caption           text,
  posted_at         timestamptz,
  interactions      integer,
  UNIQUE (tenant_id, id),
  UNIQUE (tenant_id, competitor_id, external_post_id),
  FOREIGN KEY (tenant_id, competitor_id) REFERENCES competitor_accounts (tenant_id, id) ON DELETE CASCADE
);
-- SmartLinks (CRE-03/04). La dirección plannio.pe/l/<slug> es única en toda la plataforma.
CREATE TABLE smartlinks (
  id          uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id   uuid NOT NULL REFERENCES tenants(id),
  brand_id    uuid NOT NULL,
  slug        text NOT NULL UNIQUE CHECK (slug ~ '^[a-z0-9-]{3,40}$'),
  title       text NOT NULL,
  theme       jsonb NOT NULL DEFAULT '{}'::jsonb,
  status      text NOT NULL DEFAULT 'published' CHECK (status IN ('draft','published')),
  created_at  timestamptz NOT NULL DEFAULT now(),
  updated_at  timestamptz NOT NULL DEFAULT now(),
  UNIQUE (tenant_id, id),
  FOREIGN KEY (tenant_id, brand_id) REFERENCES brands (tenant_id, id) ON DELETE CASCADE
);
CREATE TABLE smartlink_buttons (
  id            uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id     uuid NOT NULL REFERENCES tenants(id),
  smartlink_id  uuid NOT NULL,
  position      smallint NOT NULL,
  label         text NOT NULL,
  url           text NOT NULL CHECK (url ~ '^(https://|mailto:|tel:)'),
  UNIQUE (tenant_id, id),
  FOREIGN KEY (tenant_id, smartlink_id) REFERENCES smartlinks (tenant_id, id) ON DELETE CASCADE
);
CREATE TABLE smartlink_events (
  id            bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id     uuid NOT NULL REFERENCES tenants(id),
  smartlink_id  uuid NOT NULL,
  button_id     uuid,
  kind          text NOT NULL CHECK (kind IN ('view','click')),
  referrer      text,
  country       char(2),
  occurred_at   timestamptz NOT NULL DEFAULT now(),
  UNIQUE (tenant_id, id),
  CHECK (kind = 'view' OR button_id IS NOT NULL),
  FOREIGN KEY (tenant_id, smartlink_id) REFERENCES smartlinks (tenant_id, id),
  FOREIGN KEY (tenant_id, button_id) REFERENCES smartlink_buttons (tenant_id, id)
);
-- Hashtags (CRE-05)
CREATE TABLE tracked_hashtags (
  id             uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id      uuid NOT NULL REFERENCES tenants(id),
  brand_id       uuid NOT NULL,
  hashtag        text NOT NULL CHECK (hashtag ~ '^[[:alnum:]_]{2,60}$'),   -- sin #
  platform_code  text NOT NULL REFERENCES platforms(code),
  created_at     timestamptz NOT NULL DEFAULT now(),
  UNIQUE (tenant_id, id),
  UNIQUE (tenant_id, brand_id, platform_code, hashtag),
  FOREIGN KEY (tenant_id, brand_id) REFERENCES brands (tenant_id, id) ON DELETE CASCADE
);
CREATE TABLE hashtag_metrics_daily (
  tenant_id   uuid NOT NULL REFERENCES tenants(id),
  hashtag_id  uuid NOT NULL,
  day         date NOT NULL,
  posts       integer,
  reach_est   integer,
  PRIMARY KEY (tenant_id, hashtag_id, day),
  FOREIGN KEY (tenant_id, hashtag_id) REFERENCES tracked_hashtags (tenant_id, id) ON DELETE CASCADE
);
CREATE TABLE hashtag_top_posts (
  id                uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id         uuid NOT NULL REFERENCES tenants(id),
  hashtag_id        uuid NOT NULL,
  external_post_id  text NOT NULL,
  permalink         text NOT NULL,
  interactions      integer,
  captured_on       date NOT NULL,
  UNIQUE (tenant_id, id),
  UNIQUE (tenant_id, hashtag_id, external_post_id, captured_on),
  FOREIGN KEY (tenant_id, hashtag_id) REFERENCES tracked_hashtags (tenant_id, id) ON DELETE CASCADE
);
-- Campañas (CRE-06)
CREATE TABLE campaigns (
  id          uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id   uuid NOT NULL REFERENCES tenants(id),
  brand_id    uuid NOT NULL,
  name        text NOT NULL,
  objective   text,
  starts_on   date NOT NULL,
  ends_on     date NOT NULL CHECK (ends_on >= starts_on),
  budget      numeric(14,2) CHECK (budget IS NULL OR budget >= 0),
  color       char(7) CHECK (color IS NULL OR color ~ '^#[0-9A-Fa-f]{6}$'),
  status      text NOT NULL DEFAULT 'planned' CHECK (status IN ('planned','active','finished')),
  created_at  timestamptz NOT NULL DEFAULT now(),
  updated_at  timestamptz NOT NULL DEFAULT now(),
  UNIQUE (tenant_id, id),
  FOREIGN KEY (tenant_id, brand_id) REFERENCES brands (tenant_id, id) ON DELETE CASCADE
);
CREATE TABLE campaign_items (
  id               uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id        uuid NOT NULL REFERENCES tenants(id),
  campaign_id      uuid NOT NULL,
  content_item_id  uuid,
  ad_campaign_id   uuid,
  UNIQUE (tenant_id, id),
  CHECK (num_nonnulls(content_item_id, ad_campaign_id) = 1),
  FOREIGN KEY (tenant_id, campaign_id) REFERENCES campaigns (tenant_id, id) ON DELETE CASCADE,
  FOREIGN KEY (tenant_id, content_item_id) REFERENCES content_items (tenant_id, id),
  FOREIGN KEY (tenant_id, ad_campaign_id) REFERENCES ad_campaigns (tenant_id, id)
);
-- Preguntas a la IA (CRE-07)
CREATE TABLE ai_conversations (
  id             uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id      uuid NOT NULL REFERENCES tenants(id),
  brand_id       uuid NOT NULL,
  membership_id  uuid NOT NULL,
  title          text,
  created_at     timestamptz NOT NULL DEFAULT now(),
  UNIQUE (tenant_id, id),
  FOREIGN KEY (tenant_id, brand_id) REFERENCES brands (tenant_id, id) ON DELETE CASCADE,
  FOREIGN KEY (tenant_id, membership_id) REFERENCES memberships (tenant_id, id)
);
CREATE TABLE ai_messages (
  id               bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id        uuid NOT NULL REFERENCES tenants(id),
  conversation_id  uuid NOT NULL,
  role             text NOT NULL CHECK (role IN ('user','assistant')),
  content          text NOT NULL,
  model            text,
  tokens_in        integer,
  tokens_out       integer,
  created_at       timestamptz NOT NULL DEFAULT now(),
  UNIQUE (tenant_id, id),
  FOREIGN KEY (tenant_id, conversation_id) REFERENCES ai_conversations (tenant_id, id)
);
-- Equipo (EQP)
CREATE TABLE tasks (
  id               uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id        uuid NOT NULL REFERENCES tenants(id),
  brand_id         uuid,
  title            text NOT NULL,
  description      text,
  status           text NOT NULL DEFAULT 'todo' CHECK (status IN ('todo','doing','review','done')),
  assignee_id      uuid,
  due_on           date,
  content_item_id  uuid,
  position         integer NOT NULL DEFAULT 0,
  created_by       uuid NOT NULL,
  lock_version     integer NOT NULL DEFAULT 0,
  created_at       timestamptz NOT NULL DEFAULT now(),
  updated_at       timestamptz NOT NULL DEFAULT now(),
  UNIQUE (tenant_id, id),
  FOREIGN KEY (tenant_id, brand_id) REFERENCES brands (tenant_id, id),
  FOREIGN KEY (tenant_id, assignee_id) REFERENCES memberships (tenant_id, id),
  FOREIGN KEY (tenant_id, content_item_id) REFERENCES content_items (tenant_id, id),
  FOREIGN KEY (tenant_id, created_by) REFERENCES memberships (tenant_id, id)
);
CREATE TABLE external_reviewers (
  id          uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id   uuid NOT NULL REFERENCES tenants(id),
  brand_id    uuid NOT NULL,
  name        text NOT NULL,
  email       text NOT NULL,
  token_hash  text NOT NULL UNIQUE,
  expires_at  timestamptz NOT NULL,
  revoked_at  timestamptz,
  created_at  timestamptz NOT NULL DEFAULT now(),
  UNIQUE (tenant_id, id),
  FOREIGN KEY (tenant_id, brand_id) REFERENCES brands (tenant_id, id) ON DELETE CASCADE
);
CREATE TABLE content_thread_parts (
  id                  uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id           uuid NOT NULL REFERENCES tenants(id),
  content_variant_id  uuid NOT NULL,
  position            smallint NOT NULL CHECK (position BETWEEN 1 AND 10),
  body                text NOT NULL,
  UNIQUE (tenant_id, id),
  UNIQUE (tenant_id, content_variant_id, position),
  FOREIGN KEY (tenant_id, content_variant_id) REFERENCES content_variants (tenant_id, id) ON DELETE CASCADE
);
-- Extensiones (EXT)
CREATE TABLE tenant_api_keys (
  id            uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id     uuid NOT NULL REFERENCES tenants(id),
  name          text NOT NULL,
  key_prefix    varchar(12) NOT NULL,
  key_hash      text NOT NULL UNIQUE,                 -- nunca la clave en claro
  scopes        text[] NOT NULL DEFAULT ARRAY['read'],
  last_used_at  timestamptz,
  revoked_at    timestamptz,
  created_by    uuid NOT NULL,
  created_at    timestamptz NOT NULL DEFAULT now(),
  UNIQUE (tenant_id, id),
  CHECK (scopes <@ ARRAY['read']),
  FOREIGN KEY (tenant_id, created_by) REFERENCES memberships (tenant_id, id)
);
CREATE TABLE push_subscriptions (
  id             uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id      uuid NOT NULL REFERENCES tenants(id),
  membership_id  uuid NOT NULL,
  endpoint       text NOT NULL UNIQUE,
  p256dh         text NOT NULL,
  auth           text NOT NULL,
  user_agent     text,
  created_at     timestamptz NOT NULL DEFAULT now(),
  UNIQUE (tenant_id, id),
  FOREIGN KEY (tenant_id, membership_id) REFERENCES memberships (tenant_id, id) ON DELETE CASCADE
);

-- =====================================================================
-- 3. TABLAS DE PLATAFORMA (sin tenant_id; solo plannio_platform)
-- =====================================================================
-- Consola: personal y roles (PLA-01)
CREATE TABLE platform_staff (
  user_id     uuid PRIMARY KEY REFERENCES users(id),
  role        text NOT NULL CHECK (role IN ('super','soporte','finanzas','comercial','tecnico','auditor')),
  status      text NOT NULL DEFAULT 'invited' CHECK (status IN ('invited','active','disabled')),
  invited_at  timestamptz NOT NULL DEFAULT now(),
  updated_at  timestamptz NOT NULL DEFAULT now()
);
CREATE TABLE platform_role_permissions (
  role        text NOT NULL CHECK (role IN ('super','soporte','finanzas','comercial','tecnico','auditor')),
  permission  text NOT NULL,
  PRIMARY KEY (role, permission)
);
CREATE OR REPLACE FUNCTION keep_one_superadmin() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
  IF (TG_OP = 'DELETE' OR NEW.role <> 'super' OR NEW.status <> 'active') AND OLD.role = 'super' AND OLD.status = 'active'
     AND NOT EXISTS (SELECT 1 FROM platform_staff WHERE role = 'super' AND status = 'active' AND user_id <> OLD.user_id) THEN
    RAISE EXCEPTION 'Debe quedar al menos un Superadministrador activo' USING ERRCODE = 'WL002';
  END IF;
  RETURN COALESCE(NEW, OLD);
END $$;
CREATE TRIGGER platform_staff_one_super BEFORE UPDATE OR DELETE ON platform_staff FOR EACH ROW EXECUTE FUNCTION keep_one_superadmin();
-- Precios y cupones (PLA-02/03)
CREATE TABLE plan_price_history (
  id          bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  plan_code   text NOT NULL REFERENCES plans(code),
  field       text NOT NULL,
  old_value   text,
  new_value   text,
  applies_to  text NOT NULL CHECK (applies_to IN ('new_only','all_subscriptions')),
  notice_sent_at timestamptz,                         -- aviso de 30 días si aplica a vigentes
  changed_by  uuid NOT NULL REFERENCES users(id),
  changed_at  timestamptz NOT NULL DEFAULT now()
);
CREATE TABLE coupons (
  id           uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  code         text NOT NULL UNIQUE CHECK (code ~ '^[A-Z0-9]{4,20}$'),
  percent_off  smallint NOT NULL CHECK (percent_off BETWEEN 1 AND 100),
  months       smallint NOT NULL DEFAULT 1 CHECK (months BETWEEN 1 AND 12),
  max_uses     integer NOT NULL CHECK (max_uses > 0),
  used_count   integer NOT NULL DEFAULT 0 CHECK (used_count >= 0),
  valid_until  date NOT NULL,
  is_active    boolean NOT NULL DEFAULT true,
  created_at   timestamptz NOT NULL DEFAULT now(),
  updated_at   timestamptz NOT NULL DEFAULT now(),
  CHECK (used_count <= max_uses)
);
-- Canje de cupón: pertenece a la agencia que compró (tabla de agencia)
CREATE TABLE coupon_redemptions (
  id               uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id        uuid NOT NULL REFERENCES tenants(id),
  coupon_id        uuid NOT NULL REFERENCES coupons(id),
  subscription_id  uuid REFERENCES subscriptions(id),
  amount_off       numeric(14,2) NOT NULL CHECK (amount_off >= 0),
  redeemed_at      timestamptz NOT NULL DEFAULT now(),
  UNIQUE (tenant_id, id),
  UNIQUE (tenant_id, coupon_id)                       -- un mismo cupón una sola vez por agencia
);
-- Datos de la empresa, contenido e imágenes del sitio (WEB-02, CMS-01)
CREATE TABLE company_profile (
  id             smallint PRIMARY KEY DEFAULT 1 CHECK (id = 1),
  legal_name     text NOT NULL,
  ruc            varchar(11) NOT NULL CHECK (ruc ~ '^(10|20)[0-9]{9}$'),
  trade_name     text NOT NULL,
  address        text,
  phone          text,
  email_sales    text NOT NULL,
  email_support  text NOT NULL,
  email_privacy  text NOT NULL,
  domain         text NOT NULL,
  social         jsonb NOT NULL DEFAULT '{}'::jsonb,  -- facebook, instagram, linkedin, tiktok, youtube
  updated_at     timestamptz NOT NULL DEFAULT now()
);
CREATE TABLE site_content (
  key           text PRIMARY KEY,                     -- title, subtitle, promo, featured_plan, sections, texts, whatsapp, videos, testimonials, products, faq, logo
  value         jsonb NOT NULL,
  version       integer NOT NULL DEFAULT 1,
  published_by  uuid REFERENCES users(id),
  published_at  timestamptz NOT NULL DEFAULT now()
);
CREATE TABLE site_content_versions (
  id            bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  key           text NOT NULL,
  version       integer NOT NULL,
  value         jsonb NOT NULL,
  published_by  uuid REFERENCES users(id),
  published_at  timestamptz NOT NULL DEFAULT now(),
  UNIQUE (key, version)
);
CREATE TABLE site_images (
  key         text PRIMARY KEY,                       -- hero, og, portal, module:<id>, case:<id>
  file_path   text NOT NULL,                          -- ruta en el almacenamiento S3
  alt         text NOT NULL DEFAULT '',
  width       integer,
  height      integer,
  updated_at  timestamptz NOT NULL DEFAULT now()
);
CREATE TABLE success_cases (
  id             uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  position       smallint NOT NULL DEFAULT 0,
  client_name    text NOT NULL,
  sector         text,
  challenge      text NOT NULL,
  solution       text NOT NULL,
  results        jsonb NOT NULL DEFAULT '[]'::jsonb,  -- [{"valor":"…","indicador":"…"}]
  quote          text,
  image_path     text,
  authorized     boolean NOT NULL DEFAULT false,
  authorized_at  timestamptz,
  updated_at     timestamptz NOT NULL DEFAULT now(),
  CHECK (authorized = (authorized_at IS NOT NULL))
);
-- Páginas, redirecciones y SEO (CMS-02..06)
CREATE TABLE pages (
  id          uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  slug        text NOT NULL UNIQUE CHECK (slug = '' OR slug ~ '^[a-z0-9]+(-[a-z0-9]+)*(/[a-z0-9-]+)*$'),
  title       text NOT NULL,
  kind        text NOT NULL CHECK (kind IN ('system','blocks')),
  status      text NOT NULL DEFAULT 'draft' CHECK (status IN ('draft','published')),
  in_menu     boolean NOT NULL DEFAULT false,
  in_footer   boolean NOT NULL DEFAULT false,
  seo         jsonb NOT NULL DEFAULT '{}'::jsonb,     -- title, description, indexable, og_image
  version     integer NOT NULL DEFAULT 1,
  updated_by  uuid REFERENCES users(id),
  updated_at  timestamptz NOT NULL DEFAULT now()
);
CREATE TABLE page_blocks (
  id          uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  page_id     uuid NOT NULL REFERENCES pages(id) ON DELETE CASCADE,
  position    smallint NOT NULL,
  block_type  text NOT NULL CHECK (block_type IN ('hero','text','imgtext','features','cta','faq','blog','newsletter','demo')),
  data        jsonb NOT NULL DEFAULT '{}'::jsonb,
  UNIQUE (page_id, position) DEFERRABLE INITIALLY DEFERRED
);
CREATE TABLE redirects (
  from_path   text PRIMARY KEY,
  to_path     text NOT NULL,
  code        smallint NOT NULL DEFAULT 301 CHECK (code IN (301,302)),
  created_at  timestamptz NOT NULL DEFAULT now(),
  CHECK (from_path <> to_path)
);
CREATE TABLE seo_settings (
  id                   smallint PRIMARY KEY DEFAULT 1 CHECK (id = 1),
  site_name            text NOT NULL,
  title_template       text NOT NULL CHECK (title_template LIKE '%{página}%'),
  default_description  text NOT NULL,
  og_image_path        text,
  indexable            boolean NOT NULL DEFAULT true,
  gsc_verification     text,
  bing_verification    text,
  ga4_id               text CHECK (ga4_id IS NULL OR ga4_id ~ '^G-[A-Z0-9]{6,12}$'),
  meta_pixel_id        text CHECK (meta_pixel_id IS NULL OR meta_pixel_id ~ '^[0-9]{10,20}$'),
  ai_bots              jsonb NOT NULL DEFAULT '{}'::jsonb,   -- {"GPTBot":false,"OAI-SearchBot":true,…}
  ai_summary           text NOT NULL DEFAULT '',
  updated_at           timestamptz NOT NULL DEFAULT now()
);
-- Blog de WordPress (CMS-07)
CREATE TABLE blog_settings (
  id            smallint PRIMARY KEY DEFAULT 1 CHECK (id = 1),
  base_url      text NOT NULL CHECK (base_url ~ '^https://'),
  home_count    smallint NOT NULL DEFAULT 3 CHECK (home_count IN (3,6)),
  order_mode    text NOT NULL DEFAULT 'recent' CHECK (order_mode IN ('recent','sticky_first','oldest')),
  show_filters  boolean NOT NULL DEFAULT true,
  show_on       text[] NOT NULL DEFAULT ARRAY['home','pages','newsletter'],
  status        text NOT NULL DEFAULT 'ok' CHECK (status IN ('ok','error')),
  last_sync_at  timestamptz,
  updated_at    timestamptz NOT NULL DEFAULT now()
);
CREATE TABLE blog_categories (
  wp_id       integer PRIMARY KEY,
  name        text NOT NULL,
  slug        text NOT NULL UNIQUE,
  post_count  integer NOT NULL DEFAULT 0,
  is_visible  boolean NOT NULL DEFAULT true
);
CREATE TABLE blog_excluded_tags (tag text PRIMARY KEY);
CREATE TABLE blog_posts_cache (
  wp_id           integer PRIMARY KEY,
  title           text NOT NULL,
  excerpt         text,
  image_url       text,
  category_wp_id  integer REFERENCES blog_categories(wp_id),
  tags            text[] NOT NULL DEFAULT '{}',
  url             text NOT NULL,
  published_at    timestamptz NOT NULL,
  read_minutes    smallint,
  is_sticky       boolean NOT NULL DEFAULT false,
  cached_at       timestamptz NOT NULL DEFAULT now()
);
-- Interesados capturados en el sitio (WEB-05, CRM)
CREATE TABLE leads (
  id                uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  code              text NOT NULL UNIQUE,              -- L-0001
  kind              text NOT NULL CHECK (kind IN ('demo','contact','chatbot','exit_popup')),
  name              text,
  company           text,
  email             text NOT NULL,
  phone             text,
  brands_range      text,
  message           text,
  offer             text,                              -- oferta aceptada en la ventana de salida
  utm_source        text,
  utm_medium        text,
  utm_campaign      text,
  landing_page      text,
  marketing_opt_in  boolean NOT NULL DEFAULT false,
  consent_at        timestamptz NOT NULL,
  consent_ip        inet,
  crm_status        text NOT NULL DEFAULT 'pending' CHECK (crm_status IN ('pending','sent','retrying','failed','disabled')),
  crm_id            text,
  created_at        timestamptz NOT NULL DEFAULT now(),
  updated_at        timestamptz NOT NULL DEFAULT now()
);
-- Documentos legales con versiones, aceptaciones y cookies (WEB-13/14, CMS)
CREATE TABLE legal_documents (
  doc_key                text NOT NULL CHECK (doc_key IN ('terminos','privacidad','cookies','reembolsos','uso-aceptable','tratamiento-datos','eliminar-datos')),
  version                text NOT NULL CHECK (version ~ '^[0-9]+\.[0-9]+$'),
  title                  text NOT NULL,
  sections               jsonb NOT NULL,              -- [{"titulo":"…","texto":"… {razon_social} …"}]
  status                 text NOT NULL DEFAULT 'draft' CHECK (status IN ('draft','published')),
  effective_from         date,
  requires_reacceptance  boolean NOT NULL DEFAULT false,
  note                   text,
  author_id              uuid REFERENCES users(id),
  created_at             timestamptz NOT NULL DEFAULT now(),
  PRIMARY KEY (doc_key, version),
  CHECK (status = 'draft' OR effective_from IS NOT NULL)
);
CREATE OR REPLACE FUNCTION legal_published_is_frozen() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
  IF OLD.status = 'published' THEN RAISE EXCEPTION 'Una versión publicada no se modifica: crea una nueva' USING ERRCODE = 'WL001'; END IF;
  RETURN COALESCE(NEW, OLD);
END $$;
CREATE TRIGGER legal_documents_frozen BEFORE UPDATE OR DELETE ON legal_documents FOR EACH ROW EXECUTE FUNCTION legal_published_is_frozen();
CREATE TABLE legal_acceptances (                      -- de agencia: qué aceptó cada persona
  id           uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id    uuid NOT NULL REFERENCES tenants(id),
  user_id      uuid NOT NULL REFERENCES users(id),
  doc_key      text NOT NULL,
  version      text NOT NULL,
  accepted_at  timestamptz NOT NULL DEFAULT now(),
  ip           inet,
  UNIQUE (tenant_id, id),
  UNIQUE (tenant_id, user_id, doc_key, version),
  FOREIGN KEY (doc_key, version) REFERENCES legal_documents (doc_key, version)
);
CREATE TABLE cookie_consents (
  id              bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  anon_id         uuid NOT NULL,
  categories      text[] NOT NULL CHECK (categories <@ ARRAY['necessary','measurement','advertising']),
  policy_version  text NOT NULL,
  created_at      timestamptz NOT NULL DEFAULT now()
);
-- Libro de Reclamaciones (WEB-15, PLA-06). Correlativo por año sin saltos.
CREATE TABLE complaint_counters (year smallint PRIMARY KEY, last_seq integer NOT NULL DEFAULT 0);
CREATE TABLE complaints (
  id              uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  year            smallint NOT NULL,
  seq             integer NOT NULL,
  number          text GENERATED ALWAYS AS (year::text || '-' || lpad(seq::text, 6, '0')) STORED UNIQUE,
  kind            text NOT NULL CHECK (kind IN ('reclamo','queja')),
  consumer_name   text NOT NULL,
  doc_type        text NOT NULL CHECK (doc_type IN ('DNI','CE','Pasaporte','RUC')),
  doc_number      text NOT NULL,
  address         text NOT NULL,
  email           text NOT NULL,
  phone           text,
  is_minor        boolean NOT NULL DEFAULT false,
  guardian_name   text,
  guardian_doc    text,
  good_type       text NOT NULL CHECK (good_type IN ('producto','servicio')),
  good_desc       text NOT NULL,
  amount          numeric(14,2),
  detail          text NOT NULL,
  request         text NOT NULL,
  status          text NOT NULL DEFAULT 'pending' CHECK (status IN ('pending','answered')),
  due_on          date NOT NULL,                       -- 15 días hábiles
  response        text CHECK (response IS NULL OR length(response) >= 20),
  responded_at    timestamptz,
  responded_by    uuid REFERENCES users(id),
  created_at      timestamptz NOT NULL DEFAULT now(),
  UNIQUE (year, seq),
  CHECK (NOT is_minor OR (guardian_name IS NOT NULL AND guardian_doc IS NOT NULL)),
  CHECK ((status = 'answered') = (response IS NOT NULL AND responded_at IS NOT NULL))
);
CREATE OR REPLACE FUNCTION next_complaint_seq() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
  INSERT INTO complaint_counters (year, last_seq) VALUES (NEW.year, 1)
  ON CONFLICT (year) DO UPDATE SET last_seq = complaint_counters.last_seq + 1
  RETURNING last_seq INTO NEW.seq;
  RETURN NEW;
END $$;
CREATE TRIGGER complaints_seq BEFORE INSERT ON complaints FOR EACH ROW EXECUTE FUNCTION next_complaint_seq();
CREATE OR REPLACE FUNCTION complaints_no_delete() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN RAISE EXCEPTION 'Las hojas de reclamación se conservan al menos 2 años' USING ERRCODE = 'WL001'; END $$;
CREATE TRIGGER complaints_keep BEFORE DELETE ON complaints FOR EACH ROW WHEN (OLD.created_at > now() - interval '2 years') EXECUTE FUNCTION complaints_no_delete();
-- Agenda de demostraciones (MKT-01..03)
CREATE TABLE advisors (
  id          uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  user_id     uuid NOT NULL UNIQUE REFERENCES users(id),
  color       char(7) NOT NULL CHECK (color ~ '^#[0-9A-Fa-f]{6}$'),
  weekdays    smallint[] NOT NULL DEFAULT ARRAY[1,2,3,4,5]::smallint[] CHECK (weekdays <@ ARRAY[0,1,2,3,4,5,6]::smallint[]),
  start_time  time NOT NULL DEFAULT '09:00',
  end_time    time NOT NULL DEFAULT '18:00',
  is_active   boolean NOT NULL DEFAULT true,
  whatsapp    text,
  updated_at  timestamptz NOT NULL DEFAULT now(),
  CHECK (end_time > start_time)
);
CREATE TABLE advisor_blocks (
  id          uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  advisor_id  uuid NOT NULL REFERENCES advisors(id) ON DELETE CASCADE,
  during      tstzrange NOT NULL CHECK (NOT isempty(during)),
  reason      text NOT NULL DEFAULT 'Bloqueado'
);
CREATE TABLE advisor_google_connections (
  advisor_id         uuid PRIMARY KEY REFERENCES advisors(id) ON DELETE CASCADE,
  google_email       text NOT NULL,
  access_token_enc   bytea,                           -- SENSIBLE
  refresh_token_enc  bytea,                           -- SENSIBLE
  expires_at         timestamptz,
  calendar_id        text NOT NULL DEFAULT 'primary',
  watch_channel_id   text,
  watch_expires_at   timestamptz,
  status             text NOT NULL DEFAULT 'connected' CHECK (status IN ('connected','expired','revoked')),
  updated_at         timestamptz NOT NULL DEFAULT now()
);
CREATE TABLE agenda_settings (
  id                     smallint PRIMARY KEY DEFAULT 1 CHECK (id = 1),
  duration_min           smallint NOT NULL DEFAULT 30 CHECK (duration_min IN (30,45,60)),
  buffer_min             smallint NOT NULL DEFAULT 10 CHECK (buffer_min IN (0,10,15,30)),
  min_notice_hours       smallint NOT NULL DEFAULT 2,
  max_days_ahead         smallint NOT NULL DEFAULT 14,
  assignment             text NOT NULL DEFAULT 'round_robin' CHECK (assignment IN ('round_robin','least_loaded')),
  auto_meet              boolean NOT NULL DEFAULT true,
  timezone               text NOT NULL DEFAULT 'America/Lima',
  last_assigned_advisor  uuid REFERENCES advisors(id),
  updated_at             timestamptz NOT NULL DEFAULT now()
);
CREATE TABLE demo_bookings (
  id               uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  code             text NOT NULL UNIQUE,              -- PLN-0001
  lead_id          uuid NOT NULL REFERENCES leads(id),
  advisor_id       uuid NOT NULL REFERENCES advisors(id),
  during           tstzrange NOT NULL CHECK (NOT isempty(during)),
  status           text NOT NULL DEFAULT 'confirmed' CHECK (status IN ('confirmed','attended','no_show','cancelled')),
  source           text NOT NULL CHECK (source IN ('form','chatbot','manual')),
  meeting_url      text,
  google_event_id  text,
  manage_token_hash text NOT NULL UNIQUE,              -- enlace firmado para reprogramar o cancelar
  notes            text,
  created_at       timestamptz NOT NULL DEFAULT now(),
  updated_at       timestamptz NOT NULL DEFAULT now(),
  -- Un asesor no puede tener dos citas activas que se crucen
  EXCLUDE USING gist (advisor_id WITH =, during WITH &&) WHERE (status <> 'cancelled')
);
-- Secuencias (MKT-04)
CREATE TABLE flows (
  id               uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  key              text NOT NULL UNIQUE,
  name             text NOT NULL,
  trigger_event    text NOT NULL CHECK (trigger_event IN ('demo_booked','contact_sent','subscription_confirmed','purchase_paid','agency_inactive_14d','plan_expiring_7d','tag_added')),
  status           text NOT NULL DEFAULT 'draft' CHECK (status IN ('draft','active','paused')),
  current_version  integer,
  updated_at       timestamptz NOT NULL DEFAULT now()
);
CREATE TABLE flow_versions (
  id            uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  flow_id       uuid NOT NULL REFERENCES flows(id),
  version       integer NOT NULL CHECK (version > 0),
  definition    jsonb NOT NULL,                       -- árbol de pasos: email, whatsapp(+sms), sms, alert, wait, condition, list, crm, end
  published_by  uuid NOT NULL REFERENCES users(id),
  published_at  timestamptz NOT NULL DEFAULT now(),
  UNIQUE (flow_id, version)
);
CREATE TABLE flow_enrollments (
  id               uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  flow_version_id  uuid NOT NULL REFERENCES flow_versions(id),
  subject_email    text NOT NULL,
  subject_ref      text,                              -- código de lead, cita o agencia
  current_step     text NOT NULL,
  status           text NOT NULL DEFAULT 'active' CHECK (status IN ('active','completed','exited')),
  next_wake_at     timestamptz,
  created_at       timestamptz NOT NULL DEFAULT now(),
  updated_at       timestamptz NOT NULL DEFAULT now()
);
CREATE UNIQUE INDEX flow_enrollments_one_active ON flow_enrollments (flow_version_id, subject_email) WHERE status = 'active';
CREATE INDEX flow_enrollments_wake ON flow_enrollments (next_wake_at) WHERE status = 'active';
CREATE TABLE flow_step_runs (
  id             bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  enrollment_id  uuid NOT NULL REFERENCES flow_enrollments(id),
  step_id        text NOT NULL,
  idempotency_key text NOT NULL UNIQUE,
  outcome        text NOT NULL CHECK (outcome IN ('sent','delivered','failed','fallback_sms','waited','branch_yes','branch_no','crm_sent','skipped')),
  detail         jsonb NOT NULL DEFAULT '{}'::jsonb,
  ran_at         timestamptz NOT NULL DEFAULT now()
);
-- Plantillas (MKT-05)
CREATE TABLE message_templates (
  id          uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  channel     text NOT NULL CHECK (channel IN ('email','whatsapp','sms')),
  code        text NOT NULL,
  name        text NOT NULL,
  kind        text NOT NULL DEFAULT 'transactional' CHECK (kind IN ('transactional','marketing')),
  content     jsonb NOT NULL,                         -- correo: asunto, vista previa, título, cuerpo, botón; WhatsApp: cuerpo, variables, botones; SMS: cuerpo
  version     integer NOT NULL DEFAULT 1,
  updated_at  timestamptz NOT NULL DEFAULT now(),
  UNIQUE (channel, code),
  CHECK (channel <> 'whatsapp' OR code ~ '^[a-z0-9_]{3,60}$')
);
CREATE TABLE wa_template_status (
  template_id       uuid PRIMARY KEY REFERENCES message_templates(id) ON DELETE CASCADE,
  meta_status       text NOT NULL DEFAULT 'draft' CHECK (meta_status IN ('draft','in_review','approved','rejected','paused')),
  category          text NOT NULL CHECK (category IN ('utility','marketing','authentication')),
  language          text NOT NULL DEFAULT 'es_PE',
  rejection_reason  text,
  updated_at        timestamptz NOT NULL DEFAULT now()
);
-- Suscriptores y boletines (MKT-06/07)
CREATE TABLE subscriber_lists (
  id           uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  key          text NOT NULL UNIQUE,
  name         text NOT NULL,
  description  text
);
CREATE TABLE subscribers (
  id            uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  email         text NOT NULL UNIQUE CHECK (email = lower(email)),
  name          text,
  status        text NOT NULL DEFAULT 'pending' CHECK (status IN ('pending','active','unsubscribed','bounced')),
  source        text NOT NULL,                        -- pie, bloque, demo, chatbot, ventana de salida, importación, manual
  confirmed_at  timestamptz,
  created_at    timestamptz NOT NULL DEFAULT now(),
  updated_at    timestamptz NOT NULL DEFAULT now(),
  CHECK (status <> 'active' OR confirmed_at IS NOT NULL)
);
CREATE TABLE list_memberships (
  subscriber_id  uuid NOT NULL REFERENCES subscribers(id) ON DELETE CASCADE,
  list_id        uuid NOT NULL REFERENCES subscriber_lists(id) ON DELETE CASCADE,
  added_at       timestamptz NOT NULL DEFAULT now(),
  PRIMARY KEY (subscriber_id, list_id)
);
CREATE TABLE consent_log (                            -- prueba del consentimiento (Ley 29733)
  id             bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  subject_email  text NOT NULL,
  purpose        text NOT NULL CHECK (purpose IN ('privacy','newsletter','whatsapp','contact')),
  granted        boolean NOT NULL,
  text_shown     text NOT NULL,
  source         text NOT NULL,
  ip             inet,
  created_at     timestamptz NOT NULL DEFAULT now()
);
CREATE TABLE newsletters (
  id             uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  code           text NOT NULL UNIQUE,
  subject        text NOT NULL,
  list_id        uuid NOT NULL REFERENCES subscriber_lists(id),
  content        jsonb NOT NULL,                      -- introducción, incluir artículos del blog, botón
  status         text NOT NULL DEFAULT 'draft' CHECK (status IN ('draft','scheduled','sending','sent')),
  scheduled_for  timestamptz,
  sent_at        timestamptz,
  created_by     uuid REFERENCES users(id),
  updated_at     timestamptz NOT NULL DEFAULT now(),
  CHECK (status <> 'scheduled' OR scheduled_for IS NOT NULL)
);
CREATE TABLE newsletter_sends (
  id                   bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  newsletter_id        uuid NOT NULL REFERENCES newsletters(id),
  subscriber_id        uuid NOT NULL REFERENCES subscribers(id),
  provider_message_id  text,
  sent_at              timestamptz NOT NULL DEFAULT now(),
  UNIQUE (newsletter_id, subscriber_id)
);
-- Proveedores de correo, WhatsApp y SMS de la plataforma (MSG)
CREATE TABLE platform_mail_settings (
  id               smallint PRIMARY KEY DEFAULT 1 CHECK (id = 1),
  provider         text NOT NULL DEFAULT 'elastic_email' CHECK (provider IN ('elastic_email','smtp','amazon_ses','brevo')),
  credentials_enc  bytea,                             -- SENSIBLE
  from_address     text NOT NULL,
  reply_to         text,
  split_streams    boolean NOT NULL DEFAULT true,
  updated_at       timestamptz NOT NULL DEFAULT now()
);
CREATE TABLE mail_events (
  id                   bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  provider             text NOT NULL,
  provider_message_id  text NOT NULL,
  stream               text NOT NULL CHECK (stream IN ('transactional','marketing')),
  event                text NOT NULL CHECK (event IN ('sent','delivered','opened','clicked','bounced','complained','unsubscribed')),
  recipient            text NOT NULL,
  template_code        text,
  occurred_at          timestamptz NOT NULL,
  payload              jsonb NOT NULL DEFAULT '{}'::jsonb
);
CREATE TABLE platform_whatsapp_settings (
  id               smallint PRIMARY KEY DEFAULT 1 CHECK (id = 1),
  is_enabled       boolean NOT NULL DEFAULT false,
  waba_id          text CHECK (waba_id IS NULL OR waba_id ~ '^[0-9]{10,20}$'),
  phone_number_id  text CHECK (phone_number_id IS NULL OR phone_number_id ~ '^[0-9]{10,20}$'),
  display_number   text,
  display_name     text,
  token_enc        bytea,                             -- SENSIBLE
  verify_token     text,
  quality          text,
  messaging_tier   text,
  updated_at       timestamptz NOT NULL DEFAULT now()
);
CREATE TABLE wa_messages (
  id             bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  to_number      text NOT NULL,
  template_code  text NOT NULL,
  wa_message_id  text,
  status         text NOT NULL CHECK (status IN ('sent','delivered','read','failed')),
  occurred_at    timestamptz NOT NULL DEFAULT now()
);
CREATE TABLE platform_sms_settings (
  id               smallint PRIMARY KEY DEFAULT 1 CHECK (id = 1),
  is_enabled       boolean NOT NULL DEFAULT false,
  provider         text NOT NULL DEFAULT 'twilio' CHECK (provider IN ('twilio','infobip','other')),
  sender           text,
  credentials_enc  bytea,                             -- SENSIBLE
  updated_at       timestamptz NOT NULL DEFAULT now()
);
CREATE TABLE sms_messages (
  id             bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  to_number      text NOT NULL,
  template_code  text NOT NULL,
  provider_id    text,
  segments       smallint NOT NULL DEFAULT 1,
  status         text NOT NULL CHECK (status IN ('sent','delivered','failed')),
  occurred_at    timestamptz NOT NULL DEFAULT now()
);
CREATE TABLE internal_alert_settings (
  id          smallint PRIMARY KEY DEFAULT 1 CHECK (id = 1),
  channel     text NOT NULL DEFAULT 'whatsapp' CHECK (channel IN ('whatsapp','email')),
  copy_to     text,
  updated_at  timestamptz NOT NULL DEFAULT now()
);
-- Métricas del sitio sin datos personales (CMS: métricas)
CREATE TABLE site_pageviews_daily (
  day       date NOT NULL,
  path      text NOT NULL,
  source    text NOT NULL DEFAULT 'direct',
  campaign  text NOT NULL DEFAULT '',
  views     integer NOT NULL DEFAULT 0 CHECK (views >= 0),
  uniques   integer NOT NULL DEFAULT 0 CHECK (uniques >= 0 AND uniques <= views),
  PRIMARY KEY (day, path, source, campaign)
);
CREATE TABLE site_events_daily (
  day       date NOT NULL,
  kind      text NOT NULL CHECK (kind IN ('pricing_view','form_started','demo_booked','purchase_started','purchase_paid','subscribed','chat_started','exit_popup_converted','client_won')),
  path      text NOT NULL DEFAULT '',
  source    text NOT NULL DEFAULT 'direct',
  campaign  text NOT NULL DEFAULT '',
  count     integer NOT NULL DEFAULT 0 CHECK (count >= 0),
  PRIMARY KEY (day, kind, path, source, campaign)
);
-- Chatbot (CMS: chatbot)
CREATE TABLE chatbot_settings (
  id              smallint PRIMARY KEY DEFAULT 1 CHECK (id = 1),
  is_enabled      boolean NOT NULL DEFAULT true,
  name            text NOT NULL,
  greeting        text NOT NULL,
  instructions    text NOT NULL DEFAULT '',
  blocked_topics  text NOT NULL DEFAULT '',
  sources         text[] NOT NULL DEFAULT ARRAY['faq','plans','pages'] CHECK (sources <@ ARRAY['faq','plans','pages','blog'] AND cardinality(sources) > 0),
  handoff_after   smallint NOT NULL DEFAULT 2 CHECK (handoff_after BETWEEN 1 AND 3),
  max_messages    smallint NOT NULL DEFAULT 20 CHECK (max_messages BETWEEN 5 AND 50),
  updated_at      timestamptz NOT NULL DEFAULT now()
);
CREATE TABLE chat_conversations (
  id           uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  code         text NOT NULL UNIQUE,                  -- C-0001
  lead_id      uuid REFERENCES leads(id),
  outcome      text NOT NULL DEFAULT 'answered' CHECK (outcome IN ('demo_booked','whatsapp','left_contact','answered','unresolved')),
  topic        text,
  source_page  text,
  utm          jsonb NOT NULL DEFAULT '{}'::jsonb,
  started_at   timestamptz NOT NULL DEFAULT now(),
  ended_at     timestamptz
);
CREATE TABLE chat_messages (                          -- se borran a los 6 meses (no es de solo inserción)
  id               bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  conversation_id  uuid NOT NULL REFERENCES chat_conversations(id) ON DELETE CASCADE,
  role             text NOT NULL CHECK (role IN ('visitor','bot')),
  content          text NOT NULL,
  created_at       timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX chat_messages_retention ON chat_messages (created_at);
-- Ventana de salida (CMS: ventana de salida)
CREATE TABLE exit_popup_settings (
  id               smallint PRIMARY KEY DEFAULT 1 CHECK (id = 1),
  is_enabled       boolean NOT NULL DEFAULT true,
  offer            text NOT NULL DEFAULT 'guide' CHECK (offer IN ('guide','coupon','demo')),
  title            text NOT NULL,
  body             text NOT NULL,
  button_text      text NOT NULL,
  dismiss_text     text NOT NULL,
  guide_path       text,
  coupon_id        uuid REFERENCES coupons(id),
  ask_whatsapp     boolean NOT NULL DEFAULT false,
  list_id          uuid REFERENCES subscriber_lists(id),
  pages            text[] NOT NULL DEFAULT ARRAY['home','pricing','pages'] CHECK (pages <@ ARRAY['home','pricing','pages','legal','checkout']),
  min_seconds      smallint NOT NULL DEFAULT 8 CHECK (min_seconds BETWEEN 0 AND 120),
  frequency_days   smallint NOT NULL DEFAULT 7 CHECK (frequency_days BETWEEN 1 AND 90),
  on_mobile        boolean NOT NULL DEFAULT true,
  updated_at       timestamptz NOT NULL DEFAULT now(),
  CHECK (offer <> 'guide' OR guide_path IS NOT NULL),
  CHECK (offer <> 'coupon' OR coupon_id IS NOT NULL)
);
CREATE TABLE exit_popup_events_daily (
  day        date NOT NULL,
  path       text NOT NULL,
  offer      text NOT NULL,
  shown      integer NOT NULL DEFAULT 0,
  closed     integer NOT NULL DEFAULT 0,
  converted  integer NOT NULL DEFAULT 0,
  PRIMARY KEY (day, path, offer),
  CHECK (converted + closed <= shown)
);
-- Conexión con el CRM (CRM-01/02). Patrón outbox.
CREATE TABLE crm_settings (
  id            smallint PRIMARY KEY DEFAULT 1 CHECK (id = 1),
  is_enabled    boolean NOT NULL DEFAULT false,
  name          text NOT NULL DEFAULT 'CRM',
  mode          text NOT NULL DEFAULT 'api' CHECK (mode IN ('api','webhook')),
  base_url      text CHECK (base_url IS NULL OR base_url ~ '^https://'),
  token_enc     bytea,                                -- SENSIBLE
  webhook_url   text CHECK (webhook_url IS NULL OR webhook_url ~ '^https://'),
  secret_enc    bytea,                                -- SENSIBLE (HMAC-SHA256)
  events        text[] NOT NULL DEFAULT ARRAY['lead.creado','demo.agendada','demo.actualizada','demo.asistencia','suscriptor.actualizado','compra.iniciada','compra.pagada','chatbot.conversacion','plan.cancelado'],
  field_map     jsonb NOT NULL DEFAULT '{}'::jsonb,
  receive_back  boolean NOT NULL DEFAULT true,
  updated_at    timestamptz NOT NULL DEFAULT now()
);
CREATE TABLE crm_outbox (
  id                  bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  event_id            uuid NOT NULL UNIQUE DEFAULT gen_random_uuid(),   -- idempotencia en el CRM
  event               text NOT NULL,
  payload             jsonb NOT NULL,
  status              text NOT NULL DEFAULT 'pending' CHECK (status IN ('pending','sent','retrying','failed')),
  attempts            smallint NOT NULL DEFAULT 0 CHECK (attempts BETWEEN 0 AND 5),
  next_attempt_at     timestamptz NOT NULL DEFAULT now(),
  last_response_code  smallint,
  last_error          text,
  created_at          timestamptz NOT NULL DEFAULT now(),
  sent_at             timestamptz,
  CHECK ((status = 'sent') = (sent_at IS NOT NULL))
);
CREATE INDEX crm_outbox_due ON crm_outbox (next_attempt_at) WHERE status IN ('pending','retrying');
CREATE TABLE crm_inbound_events (
  id           bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  event        text NOT NULL CHECK (event IN ('interesado.convertido','interesado.descartado')),
  external_id  text NOT NULL,
  lead_email   text,
  payload      jsonb NOT NULL,
  received_at  timestamptz NOT NULL DEFAULT now(),
  UNIQUE (event, external_id)
);

-- =====================================================================
-- 4. RLS, TRIGGERS Y PERMISOS de lo agregado
-- =====================================================================
DO $$
DECLARE
  t text;
  new_tenant text[] := ARRAY['notification_preferences','invoices','inbox_threads','inbox_messages','report_templates',
    'report_template_blocks','report_email_settings','report_share_links','competitor_accounts','competitor_metrics_daily',
    'competitor_posts','smartlinks','smartlink_buttons','smartlink_events','tracked_hashtags','hashtag_metrics_daily',
    'hashtag_top_posts','campaigns','campaign_items','ai_conversations','ai_messages','tasks','external_reviewers',
    'content_thread_parts','tenant_api_keys','push_subscriptions','coupon_redemptions','legal_acceptances'];
  new_platform text[] := ARRAY['platform_staff','platform_role_permissions','plan_price_history','coupons','company_profile',
    'site_content','site_content_versions','site_images','success_cases','pages','page_blocks','redirects','seo_settings',
    'blog_settings','blog_categories','blog_excluded_tags','blog_posts_cache','leads','legal_documents','cookie_consents',
    'complaint_counters','complaints','advisors','advisor_blocks','advisor_google_connections','agenda_settings','demo_bookings',
    'flows','flow_versions','flow_enrollments','flow_step_runs','message_templates','wa_template_status','subscriber_lists',
    'subscribers','list_memberships','consent_log','newsletters','newsletter_sends','platform_mail_settings','mail_events',
    'platform_whatsapp_settings','wa_messages','platform_sms_settings','sms_messages','internal_alert_settings',
    'site_pageviews_daily','site_events_daily','chatbot_settings','chat_conversations','chat_messages','exit_popup_settings',
    'exit_popup_events_daily','crm_settings','crm_outbox','crm_inbound_events'];
  append_only text[] := ARRAY['smartlink_events','ai_messages','legal_acceptances','plan_price_history','site_content_versions',
    'cookie_consents','flow_versions','flow_step_runs','consent_log','newsletter_sends','mail_events','wa_messages','sms_messages',
    'crm_inbound_events'];
BEGIN
  FOREACH t IN ARRAY new_tenant LOOP
    EXECUTE format('ALTER TABLE %I ENABLE ROW LEVEL SECURITY', t);
    EXECUTE format('ALTER TABLE %I FORCE ROW LEVEL SECURITY', t);
    EXECUTE format('CREATE POLICY tenant_isolation ON %I USING (tenant_id = current_tenant_id()) WITH CHECK (tenant_id = current_tenant_id())', t);
    IF t = ANY (append_only) THEN
      EXECUTE format('GRANT SELECT, INSERT ON %I TO plannio_app', t);
    ELSE
      EXECUTE format('GRANT SELECT, INSERT, UPDATE, DELETE ON %I TO plannio_app', t);
    END IF;
  END LOOP;
  FOREACH t IN ARRAY new_platform LOOP
    EXECUTE format('REVOKE ALL ON %I FROM plannio_app', t);
    EXECUTE format('GRANT ALL ON %I TO plannio_platform', t);
  END LOOP;
  FOREACH t IN ARRAY new_tenant LOOP EXECUTE format('GRANT ALL ON %I TO plannio_platform', t); END LOOP;
  GRANT SELECT ON coupons TO plannio_app;                     -- la agencia valida su cupón al pagar
  GRANT SELECT ON legal_documents TO plannio_app;            -- para mostrar y aceptar la versión vigente
  GRANT USAGE ON ALL SEQUENCES IN SCHEMA public TO plannio_app, plannio_platform;
  FOREACH t IN ARRAY append_only LOOP
    EXECUTE format('CREATE TRIGGER %I BEFORE UPDATE OR DELETE ON %I FOR EACH ROW EXECUTE FUNCTION reject_mutation()', t || '_no_mutation', t);
    EXECUTE format('CREATE TRIGGER %I BEFORE TRUNCATE ON %I FOR EACH STATEMENT EXECUTE FUNCTION reject_mutation()', t || '_no_truncate', t);
    EXECUTE format('REVOKE UPDATE, DELETE, TRUNCATE ON %I FROM plannio_platform', t);
  END LOOP;
  FOR t IN SELECT c.table_name FROM information_schema.columns c
           WHERE c.table_schema = 'public' AND c.column_name = 'updated_at'
             AND (c.table_name = ANY (new_tenant) OR c.table_name = ANY (new_platform))
             AND NOT EXISTS (SELECT 1 FROM pg_trigger g WHERE g.tgname = c.table_name || '_updated_at')
  LOOP
    EXECUTE format('CREATE TRIGGER %I BEFORE UPDATE ON %I FOR EACH ROW EXECUTE FUNCTION set_updated_at()', t || '_updated_at', t);
  END LOOP;
  IF NOT EXISTS (SELECT 1 FROM pg_trigger WHERE tgname = 'tasks_lock_version') THEN
    CREATE TRIGGER tasks_lock_version BEFORE UPDATE ON tasks FOR EACH ROW EXECUTE FUNCTION bump_lock_version();
  END IF;
END $$;

-- Vista sin secretos para la aplicación: estado de la conexión con el CRM
CREATE VIEW crm_status AS SELECT is_enabled, name, mode, receive_back FROM crm_settings;
GRANT SELECT ON crm_status TO plannio_platform;

-- =====================================================================
-- 5. Datos iniciales de plataforma
-- =====================================================================
INSERT INTO company_profile (legal_name, ruc, trade_name, address, email_sales, email_support, email_privacy, domain)
VALUES ('GRUPO DE SOLUCIONES CREATIVAS', '20607431117', 'Plannio', NULL, 'ventas@plannio.pe', 'soporte@plannio.pe', 'privacidad@plannio.pe', 'plannio.pe');
INSERT INTO platform_role_permissions (role, permission) VALUES
  ('super','*'),
  ('soporte','agencies.view'),('soporte','complaints.view'),('soporte','complaints.answer'),('soporte','leads.view'),('soporte','agenda.view'),('soporte','chatbot.view'),
  ('finanzas','agencies.view'),('finanzas','agencies.suspend'),('finanzas','plans.view'),('finanzas','coupons.manage'),('finanzas','metrics.view'),
  ('comercial','agencies.view'),('comercial','plans.view'),('comercial','plans.edit'),('comercial','coupons.manage'),('comercial','site.edit'),('comercial','pages.edit'),
  ('comercial','seo.edit'),('comercial','blog.edit'),('comercial','chatbot.edit'),('comercial','exit_popup.edit'),('comercial','leads.view'),('comercial','agenda.manage'),
  ('comercial','flows.edit'),('comercial','templates.edit'),('comercial','newsletters.send'),('comercial','metrics.view'),
  ('tecnico','integrations.manage'),('tecnico','messaging.manage'),('tecnico','crm.manage'),('tecnico','seo.edit'),
  ('auditor','*.view');
INSERT INTO seo_settings (site_name, title_template, default_description)
VALUES ('Plannio', '{página} · Plannio', 'Gestor de redes sociales para agencias en Perú: publica, aprueba con tus clientes y entrega reportes con tu logo.');
INSERT INTO blog_settings (base_url) VALUES ('https://blog.plannio.pe');
INSERT INTO agenda_settings DEFAULT VALUES;
INSERT INTO subscriber_lists (key, name, description) VALUES
  ('novedades','Novedades de Plannio','Boletín quincenal con ideas y novedades del producto.'),
  ('interesados','Agencias interesadas','Personas que pidieron una demostración o escribieron a ventas.'),
  ('clientes','Clientes de Plannio','Dueños y administradores de agencias con plan activo.');
INSERT INTO platform_mail_settings (from_address, reply_to) VALUES ('Plannio <hola@plannio.pe>', 'ventas@plannio.pe');
INSERT INTO platform_whatsapp_settings DEFAULT VALUES;
INSERT INTO platform_sms_settings DEFAULT VALUES;
INSERT INTO internal_alert_settings DEFAULT VALUES;
INSERT INTO chatbot_settings (name, greeting) VALUES ('Asistente de Plannio', 'Hola, soy el asistente de Plannio. Te ayudo con planes, funciones y facturación, o te agendo una demostración.');
INSERT INTO exit_popup_settings (offer, title, body, button_text, dismiss_text, guide_path, list_id)
SELECT 'guide', 'Antes de irte: llévate la guía gratis', '«10 plantillas de reportes para agencias» en PDF.', 'Enviarme la guía', 'No, gracias',
       'sitio/guia-10-plantillas-de-reportes.pdf', id FROM subscriber_lists WHERE key = 'novedades';
INSERT INTO crm_settings DEFAULT VALUES;
INSERT INTO flows (key, name, trigger_event, status) VALUES
  ('demo','Embudo de demostración','demo_booked','draft'),
  ('bienvenida','Bienvenida al boletín','subscription_confirmed','draft'),
  ('onboarding','Bienvenida a agencia nueva','purchase_paid','draft');

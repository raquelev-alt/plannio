-- =====================================================================
-- Plannio · integraciones reales (ADICIÓN al kit)
-- Se ejecuta DESPUÉS de schema.sql, schema_ampliacion.sql y schema_acceso.sql.
-- Idempotente y solo aditivo: agrega columnas, tablas y funciones. No borra,
-- no renombra y no cambia datos existentes; se puede volver a ejecutar sobre
-- una base con información.
-- =====================================================================
SET client_min_messages = warning;

-- ---------------------------------------------------------------------
-- 1. Publicación: distinguir «enviada» de «confirmada por la red»
--    status sigue en 'publishing' mientras la red procesa; solo pasa a
--    'published' cuando la red confirma.
-- ---------------------------------------------------------------------
ALTER TABLE content_variants ADD COLUMN IF NOT EXISTS submitted_at     timestamptz;  -- la red aceptó la publicación
ALTER TABLE content_variants ADD COLUMN IF NOT EXISTS confirmed_at     timestamptz;  -- la red confirmó que está publicada
ALTER TABLE content_variants ADD COLUMN IF NOT EXISTS platform_ref     text;         -- identificador del envío (publish_id, contenedor, video…)
ALTER TABLE content_variants ADD COLUMN IF NOT EXISTS platform_status  text;         -- último estado textual informado por la red
ALTER TABLE content_variants ADD COLUMN IF NOT EXISTS confirm_checks   smallint NOT NULL DEFAULT 0;
ALTER TABLE content_variants ADD COLUMN IF NOT EXISTS next_check_at    timestamptz;
ALTER TABLE content_variants ADD COLUMN IF NOT EXISTS is_private       boolean NOT NULL DEFAULT false;  -- la red lo publicó en privado (p. ej. TikTok sin auditoría)
CREATE INDEX IF NOT EXISTS content_variants_confirm_due ON content_variants (next_check_at) WHERE status = 'publishing' AND submitted_at IS NOT NULL;

-- Bitácora de cada envío (solo inserción). publish_attempts guarda el resultado final de cada intento.
CREATE TABLE IF NOT EXISTS publish_events (
  id                  bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id           uuid NOT NULL REFERENCES tenants(id),
  content_variant_id  uuid NOT NULL,
  attempt_no          smallint NOT NULL,
  event               text NOT NULL CHECK (event IN ('requested','submitted','checked','confirmed','rejected','error','unconfirmed')),
  platform_ref        text,
  detail              text,
  occurred_at         timestamptz NOT NULL DEFAULT now(),
  FOREIGN KEY (tenant_id, content_variant_id) REFERENCES content_variants (tenant_id, id)
);
CREATE INDEX IF NOT EXISTS publish_events_variant_idx ON publish_events (tenant_id, content_variant_id, occurred_at);

-- ---------------------------------------------------------------------
-- 2. Conexiones
-- ---------------------------------------------------------------------
ALTER TABLE social_accounts ADD COLUMN IF NOT EXISTS meta jsonb NOT NULL DEFAULT '{}'::jsonb;     -- datos no sensibles: página asociada, foto, administrador de anuncios…
ALTER TABLE platform_integrations ADD COLUMN IF NOT EXISTS last_verified_at   timestamptz;
ALTER TABLE platform_integrations ADD COLUMN IF NOT EXISTS last_verify_ok     boolean;
ALTER TABLE platform_integrations ADD COLUMN IF NOT EXISTS last_verify_detail text;

-- Enlace para el cliente: busca la solicitud por la huella del enlace (sin sesión).
CREATE OR REPLACE FUNCTION connection_request_by_hash(p_hash text)
RETURNS TABLE (id uuid, tenant_id uuid, tenant_name text, brand_id uuid, brand_name text, platform_codes text[], requested_by uuid, expires_at timestamptz, completed_at timestamptz)
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
  SELECT r.id, r.tenant_id, COALESCE(tb.display_name, t.name), r.brand_id, b.name, r.platform_codes, r.requested_by, r.expires_at, r.completed_at
  FROM connection_requests r JOIN tenants t ON t.id = r.tenant_id JOIN brands b ON b.tenant_id = r.tenant_id AND b.id = r.brand_id
  LEFT JOIN tenant_branding tb ON tb.tenant_id = t.id
  WHERE r.token_hash = p_hash AND t.status NOT IN ('suspended','cancelled') AND b.deleted_at IS NULL
$$;
REVOKE ALL ON FUNCTION connection_request_by_hash(text) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION connection_request_by_hash(text) TO plannio_app, plannio_platform;

-- ---------------------------------------------------------------------
-- 3. Inteligencia artificial
-- ---------------------------------------------------------------------
-- Clave y modelo por proveedor (los carga la consola). La clave se guarda cifrada.
CREATE TABLE IF NOT EXISTS ai_provider_settings (
  provider            text PRIMARY KEY CHECK (provider IN ('anthropic','openai')),
  is_active           boolean NOT NULL DEFAULT false,
  model               text,
  api_key_enc         bytea,                       -- SENSIBLE
  key_hint            text,                        -- últimos 4 caracteres, para reconocerla
  timeout_seconds     smallint CHECK (timeout_seconds BETWEEN 10 AND 600),
  last_verified_at    timestamptz,
  last_verify_ok      boolean,
  last_verify_detail  text,
  updated_by          uuid REFERENCES users(id),
  updated_at          timestamptz NOT NULL DEFAULT now()
);
CREATE UNIQUE INDEX IF NOT EXISTS ai_provider_one_active ON ai_provider_settings ((true)) WHERE is_active;
INSERT INTO ai_provider_settings (provider) VALUES ('anthropic'), ('openai') ON CONFLICT DO NOTHING;

-- La aplicación recibe la clave cifrada solo por esta función (la descifra con su propia llave).
CREATE OR REPLACE FUNCTION ai_provider_config()
RETURNS TABLE (provider text, is_active boolean, model text, api_key_enc bytea, timeout_seconds smallint, last_verified_at timestamptz, last_verify_ok boolean)
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
  SELECT provider, is_active, model, api_key_enc, timeout_seconds, last_verified_at, last_verify_ok FROM ai_provider_settings
$$;
REVOKE ALL ON FUNCTION ai_provider_config() FROM PUBLIC;
GRANT EXECUTE ON FUNCTION ai_provider_config() TO plannio_app, plannio_platform;

ALTER TABLE ai_analyses ADD COLUMN IF NOT EXISTS metrics          jsonb;   -- métricas enviadas al modelo (foto del momento)
ALTER TABLE ai_analyses ADD COLUMN IF NOT EXISTS relevant_metrics jsonb;   -- «metricas_relevantes» devueltas por el modelo
ALTER TABLE ai_analyses ADD COLUMN IF NOT EXISTS actions          jsonb;   -- «que_conviene_hacer»
ALTER TABLE ai_analyses ADD COLUMN IF NOT EXISTS data_origin      text;    -- real · demo · mixto
ALTER TABLE ai_analyses ADD COLUMN IF NOT EXISTS error_code       text;
ALTER TABLE ai_analyses ADD COLUMN IF NOT EXISTS request_ref      text;    -- identificador de la llamada en el proveedor
ALTER TABLE ai_analyses ADD COLUMN IF NOT EXISTS duration_ms      integer;

-- Límite mensual propio de una marca (si no hay fila, vale el del plan).
CREATE TABLE IF NOT EXISTS ai_brand_limits (
  tenant_id      uuid NOT NULL REFERENCES tenants(id),
  brand_id       uuid NOT NULL,
  monthly_limit  smallint NOT NULL CHECK (monthly_limit BETWEEN 0 AND 200),
  updated_by     uuid,
  updated_at     timestamptz NOT NULL DEFAULT now(),
  PRIMARY KEY (tenant_id, brand_id),
  FOREIGN KEY (tenant_id, brand_id) REFERENCES brands (tenant_id, id) ON DELETE CASCADE,
  FOREIGN KEY (tenant_id, updated_by) REFERENCES memberships (tenant_id, id)
);

-- Precios publicados por cada proveedor en diciembre de 2026 (USD por millón de tokens).
INSERT INTO ai_model_prices (model_provider, model_name, input_usd_per_mtok, output_usd_per_mtok, valid_from, is_test_data) VALUES
  ('anthropic', 'claude-opus-5-6',   4.0000, 20.0000, '2026-12-01', false),
  ('anthropic', 'claude-sonnet-5-6', 2.0000, 10.0000, '2026-12-01', false),
  ('anthropic', 'claude-haiku-5-5',  0.1000,  0.5000, '2026-12-01', false),
  ('openai',    'gpt-6.3-astra',     8.0000, 40.0000, '2026-12-11', false),
  ('openai',    'gpt-6.2-sol',       2.0000, 10.0000, '2026-12-01', false),
  ('openai',    'gpt-6-luna',        0.1000,  0.5000, '2026-12-01', false)
ON CONFLICT (model_provider, model_name, valid_from) DO NOTHING;

-- Métricas que las redes entregan hoy y que el catálogo inicial no tenía.
INSERT INTO metric_definitions (code, platform_code, common_code, name, unit, level, description, comparability_note) VALUES
  ('ig.views','instagram','impressions','Visualizaciones','count','account','Veces que se mostró el contenido; una misma persona puede sumar varias.','Meta reemplazó «impresiones» por «visualizaciones».'),
  ('ig.interactions','instagram','interactions','Interacciones','count','account','Me gusta, comentarios, guardados y compartidos.',NULL),
  ('ig.post_views','instagram','impressions','Visualizaciones de la publicación','count','post','Veces que se mostró la publicación.',NULL),
  ('fb.post_views','facebook','impressions','Visualizaciones de la publicación','count','post','Veces que se mostró la publicación.',NULL),
  ('fb.post_clicks','facebook','clicks','Clics en la publicación','count','post','Clics sobre la publicación.',NULL),
  ('li.reach','linkedin','reach','Alcance','count','account','Personas distintas que vieron el contenido.',NULL),
  ('li.post_reach','linkedin','reach','Alcance de la publicación','count','post','Personas distintas que vieron la publicación.',NULL),
  ('li.post_interactions','linkedin','interactions','Interacciones de la publicación','count','post','Reacciones, comentarios y compartidos.',NULL),
  ('li.post_clicks','linkedin','clicks','Clics en la publicación','count','post','Clics sobre la publicación.',NULL),
  ('tt.post_interactions','tiktok','interactions','Interacciones del video','count','post','Me gusta, comentarios y compartidos.',NULL),
  ('yt.interactions','youtube','interactions','Interacciones','count','account','Me gusta, comentarios y compartidos.',NULL),
  ('yt.post_interactions','youtube','interactions','Interacciones del video','count','post','Me gusta y comentarios.',NULL)
ON CONFLICT (code) DO NOTHING;

-- ---------------------------------------------------------------------
-- 4. Crecimiento
-- ---------------------------------------------------------------------
ALTER TABLE smartlinks        ADD COLUMN IF NOT EXISTS campaign_id uuid;
ALTER TABLE smartlinks        ADD COLUMN IF NOT EXISTS mode        text NOT NULL DEFAULT 'page';     -- page · redirect
ALTER TABLE smartlinks        ADD COLUMN IF NOT EXISTS description text;
ALTER TABLE smartlinks        ADD COLUMN IF NOT EXISTS deleted_at  timestamptz;
ALTER TABLE smartlink_buttons ADD COLUMN IF NOT EXISTS archived_at timestamptz;                      -- un botón con clics no se borra: conserva su historial
ALTER TABLE smartlink_events  ADD COLUMN IF NOT EXISTS visitor_hash text;                            -- huella diaria anónima (sin IP) para contar visitantes únicos
CREATE INDEX IF NOT EXISTS smartlink_events_link_idx ON smartlink_events (tenant_id, smartlink_id, occurred_at DESC);
DO $$ BEGIN
  IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'smartlinks_mode_check') THEN
    ALTER TABLE smartlinks ADD CONSTRAINT smartlinks_mode_check CHECK (mode IN ('page','redirect'));
  END IF;
  IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'smartlinks_campaign_fk') THEN
    ALTER TABLE smartlinks ADD CONSTRAINT smartlinks_campaign_fk FOREIGN KEY (tenant_id, campaign_id) REFERENCES campaigns (tenant_id, id) ON DELETE SET NULL (campaign_id);
  END IF;
END $$;

ALTER TABLE competitor_accounts      ADD COLUMN IF NOT EXISTS profile_url    text;
ALTER TABLE competitor_accounts      ADD COLUMN IF NOT EXISTS last_synced_at timestamptz;
ALTER TABLE competitor_accounts      ADD COLUMN IF NOT EXISTS last_error     text;
ALTER TABLE competitor_metrics_daily ADD COLUMN IF NOT EXISTS source         text NOT NULL DEFAULT 'api';   -- api · manual
CREATE TABLE IF NOT EXISTS competitor_notes (
  id             uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id      uuid NOT NULL REFERENCES tenants(id),
  competitor_id  uuid NOT NULL,
  author_id      uuid,
  body           text NOT NULL CHECK (length(body) BETWEEN 1 AND 2000),
  created_at     timestamptz NOT NULL DEFAULT now(),
  UNIQUE (tenant_id, id),
  FOREIGN KEY (tenant_id, competitor_id) REFERENCES competitor_accounts (tenant_id, id) ON DELETE CASCADE,
  FOREIGN KEY (tenant_id, author_id) REFERENCES memberships (tenant_id, id)
);
CREATE INDEX IF NOT EXISTS competitor_notes_idx ON competitor_notes (tenant_id, competitor_id, created_at DESC);

-- ---------------------------------------------------------------------
-- 5. Aislamiento por agencia, permisos y solo-inserción de las tablas nuevas
-- ---------------------------------------------------------------------
DO $$
DECLARE t text;
BEGIN
  FOREACH t IN ARRAY ARRAY['publish_events','ai_brand_limits','competitor_notes'] LOOP
    EXECUTE format('ALTER TABLE %I ENABLE ROW LEVEL SECURITY', t);
    EXECUTE format('ALTER TABLE %I FORCE ROW LEVEL SECURITY', t);
    IF NOT EXISTS (SELECT 1 FROM pg_policies WHERE tablename = t AND policyname = 'tenant_isolation') THEN
      EXECUTE format('CREATE POLICY tenant_isolation ON %I USING (tenant_id = current_tenant_id()) WITH CHECK (tenant_id = current_tenant_id())', t);
    END IF;
  END LOOP;
  IF NOT EXISTS (SELECT 1 FROM pg_trigger WHERE tgname = 'publish_events_no_mutation') THEN
    CREATE TRIGGER publish_events_no_mutation BEFORE UPDATE OR DELETE ON publish_events FOR EACH ROW EXECUTE FUNCTION reject_mutation();
    CREATE TRIGGER publish_events_no_truncate BEFORE TRUNCATE ON publish_events FOR EACH STATEMENT EXECUTE FUNCTION reject_mutation();
  END IF;
END $$;
REVOKE ALL ON ai_provider_settings FROM PUBLIC, plannio_app;
GRANT SELECT, INSERT, UPDATE ON ai_provider_settings TO plannio_platform;
GRANT SELECT, INSERT ON publish_events TO plannio_app, plannio_platform;
GRANT SELECT, INSERT, UPDATE, DELETE ON ai_brand_limits, competitor_notes TO plannio_app, plannio_platform;
GRANT USAGE ON ALL SEQUENCES IN SCHEMA public TO plannio_app, plannio_platform;

-- La consola comprueba las credenciales de cada proveedor: necesita leer (cifrado) lo mismo que la aplicación.
GRANT EXECUTE ON FUNCTION integration_secrets(text) TO plannio_platform;

-- ---------------------------------------------------------------------
-- Bandeja: comentarios y reseñas reales de las redes
-- ---------------------------------------------------------------------
ALTER TABLE inbox_messages ADD COLUMN IF NOT EXISTS author_name text;                    -- otra persona que participa en la conversación
ALTER TABLE inbox_threads  ADD COLUMN IF NOT EXISTS permalink   text;
ALTER TABLE inbox_threads  ADD COLUMN IF NOT EXISTS network_reply_id   text;             -- última respuesta que la marca escribió directamente en la red
ALTER TABLE inbox_threads  ADD COLUMN IF NOT EXISTS network_reply_body text;
ALTER TABLE inbox_threads  ADD COLUMN IF NOT EXISTS network_reply_at   timestamptz;
ALTER TABLE social_accounts ADD COLUMN IF NOT EXISTS inbox_synced_at   timestamptz;
CREATE UNIQUE INDEX IF NOT EXISTS inbox_messages_external ON inbox_messages (tenant_id, thread_id, external_id) WHERE external_id IS NOT NULL;
CREATE UNIQUE INDEX IF NOT EXISTS alerts_one_open ON alerts (tenant_id, brand_id, kind, subject_id) NULLS NOT DISTINCT WHERE resolved_at IS NULL AND alert_rule_id IS NOT NULL;

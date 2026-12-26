-- Pruebas de aislamiento e integridad de Plannio. Termina en «TODAS LAS PRUEBAS PASARON».
\set ON_ERROR_STOP on
SET client_min_messages = warning;
BEGIN;

-- 1. Toda clave foránea entre dos tablas de agencia es compuesta (tenant_id, x)
DO $$
DECLARE bad text;
BEGIN
  SELECT string_agg(c.conrelid::regclass || ' -> ' || c.confrelid::regclass, ', ') INTO bad
  FROM pg_constraint c
  WHERE c.contype = 'f'
    AND EXISTS (SELECT 1 FROM pg_attribute a WHERE a.attrelid = c.conrelid AND a.attname = 'tenant_id')
    AND EXISTS (SELECT 1 FROM pg_attribute a WHERE a.attrelid = c.confrelid AND a.attname = 'tenant_id')
    AND c.confrelid <> 'tenants'::regclass
    AND c.confrelid::regclass::text NOT IN ('subscriptions')
    AND NOT (SELECT bool_or(a.attname = 'tenant_id') FROM pg_attribute a WHERE a.attrelid = c.conrelid AND a.attnum = ANY (c.conkey));
  IF bad IS NOT NULL THEN RAISE EXCEPTION 'FK no compuesta: %', bad; END IF;
END $$;

-- 2. Toda tabla con tenant_id (salvo las de plataforma) tiene RLS activado y forzado
DO $$
DECLARE bad text;
BEGIN
  SELECT string_agg(c.relname, ', ') INTO bad
  FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace
  WHERE n.nspname = 'public' AND c.relkind = 'r'
    AND EXISTS (SELECT 1 FROM pg_attribute a WHERE a.attrelid = c.oid AND a.attname = 'tenant_id')
    AND c.relname NOT IN ('subscriptions')
    AND NOT (c.relrowsecurity AND c.relforcerowsecurity);
  IF bad IS NOT NULL THEN RAISE EXCEPTION 'Tabla sin RLS forzado: %', bad; END IF;
END $$;

-- Datos de dos agencias (como plataforma)
INSERT INTO tenants (id, name, slug) VALUES
  ('11111111-1111-1111-1111-111111111111', 'Agencia A', 'agencia-a'),
  ('22222222-2222-2222-2222-222222222222', 'Agencia B', 'agencia-b');
INSERT INTO users (id, email, name) VALUES
  ('aaaaaaaa-0000-0000-0000-000000000001', 'a@a.pe', 'Usuario A'),
  ('bbbbbbbb-0000-0000-0000-000000000001', 'b@b.pe', 'Usuario B');
SELECT seed_tenant_defaults('11111111-1111-1111-1111-111111111111');
SELECT seed_tenant_defaults('22222222-2222-2222-2222-222222222222');
SELECT seed_tenant_defaults('22222222-2222-2222-2222-222222222222');  -- idempotente

GRANT plannio_app TO CURRENT_USER;
SET ROLE plannio_app;

-- Agencia A
SELECT set_config('app.tenant_id', '11111111-1111-1111-1111-111111111111', true);
INSERT INTO memberships (id, tenant_id, user_id, role_id, status)
SELECT 'aaaaaaaa-1111-0000-0000-000000000001', current_tenant_id(), 'aaaaaaaa-0000-0000-0000-000000000001', id, 'active' FROM roles WHERE code = 'owner';
INSERT INTO brands (id, tenant_id, name, slug) VALUES ('aaaaaaaa-2222-0000-0000-000000000001', current_tenant_id(), 'Café Tunki', 'cafe-tunki');
INSERT INTO social_accounts (id, tenant_id, brand_id, platform_code, provider_code, external_account_id, display_name)
VALUES ('aaaaaaaa-3333-0000-0000-000000000001', current_tenant_id(), 'aaaaaaaa-2222-0000-0000-000000000001', 'instagram', 'direct', 'ig-123', 'cafetunki');
INSERT INTO content_items (id, tenant_id, brand_id, title, base_text, created_by)
VALUES ('aaaaaaaa-4444-0000-0000-000000000001', current_tenant_id(), 'aaaaaaaa-2222-0000-0000-000000000001', 'Brunch', 'Texto', 'aaaaaaaa-1111-0000-0000-000000000001');
INSERT INTO content_variants (tenant_id, content_item_id, social_account_id, platform_code, format, scheduled_at, status)
VALUES (current_tenant_id(), 'aaaaaaaa-4444-0000-0000-000000000001', 'aaaaaaaa-3333-0000-0000-000000000001', 'instagram', 'reel', now() + interval '1 day', 'scheduled');
INSERT INTO connection_events (tenant_id, social_account_id, event) VALUES (current_tenant_id(), 'aaaaaaaa-3333-0000-0000-000000000001', 'connected');

-- 3. Formato inválido para la red: rechazado
INSERT INTO content_items (id, tenant_id, brand_id, title, created_by)
VALUES ('aaaaaaaa-4444-0000-0000-000000000002', current_tenant_id(), 'aaaaaaaa-2222-0000-0000-000000000001', 'Otra', 'aaaaaaaa-1111-0000-0000-000000000001');
DO $$ BEGIN
  INSERT INTO content_variants (tenant_id, content_item_id, social_account_id, platform_code, format)
  VALUES (current_tenant_id(), 'aaaaaaaa-4444-0000-0000-000000000002', 'aaaaaaaa-3333-0000-0000-000000000001', 'instagram', 'yt_short');
  RAISE EXCEPTION 'FALLA: aceptó un formato de YouTube en Instagram';
EXCEPTION WHEN foreign_key_violation THEN NULL; END $$;

-- 4. Solo inserción: no se puede modificar el historial de conexión
DO $$ BEGIN
  UPDATE connection_events SET detail = 'x';
  RAISE EXCEPTION 'FALLA: se modificó connection_events';
EXCEPTION WHEN insufficient_privilege OR sqlstate 'WL001' THEN NULL; END $$;

-- 5. lock_version sube al editar
UPDATE brands SET sector = 'Cafetería' WHERE id = 'aaaaaaaa-2222-0000-0000-000000000001';
DO $$ BEGIN
  IF (SELECT lock_version FROM brands WHERE id = 'aaaaaaaa-2222-0000-0000-000000000001') <> 1 THEN RAISE EXCEPTION 'FALLA: lock_version'; END IF;
END $$;

-- Agencia B
SELECT set_config('app.tenant_id', '22222222-2222-2222-2222-222222222222', true);

-- 6. B no ve nada de A
DO $$ BEGIN
  IF (SELECT count(*) FROM brands) <> 0 OR (SELECT count(*) FROM content_variants) <> 0 OR (SELECT count(*) FROM social_accounts) <> 0 THEN
    RAISE EXCEPTION 'FALLA: la agencia B ve datos de A';
  END IF;
END $$;

-- 7. B no puede insertar filas a nombre de A
DO $$ BEGIN
  INSERT INTO brands (tenant_id, name, slug) VALUES ('11111111-1111-1111-1111-111111111111', 'Intrusa', 'intrusa');
  RAISE EXCEPTION 'FALLA: B insertó en A';
EXCEPTION WHEN insufficient_privilege THEN NULL; END $$;

-- 8. B no puede apuntar a una marca de A aunque conozca su id
INSERT INTO memberships (id, tenant_id, user_id, role_id, status)
SELECT 'bbbbbbbb-1111-0000-0000-000000000001', current_tenant_id(), 'bbbbbbbb-0000-0000-0000-000000000001', id, 'active' FROM roles WHERE code = 'owner';
DO $$ BEGIN
  INSERT INTO content_items (tenant_id, brand_id, title, created_by)
  VALUES (current_tenant_id(), 'aaaaaaaa-2222-0000-0000-000000000001', 'Cruzada', 'bbbbbbbb-1111-0000-0000-000000000001');
  RAISE EXCEPTION 'FALLA: referencia cruzada aceptada';
EXCEPTION WHEN foreign_key_violation THEN NULL; END $$;

-- 9. Sin agencia fijada no se ve nada y no hay error
SELECT set_config('app.tenant_id', '', true);
DO $$ BEGIN
  IF (SELECT count(*) FROM roles) <> 0 THEN RAISE EXCEPTION 'FALLA: sin agencia se ven filas'; END IF;
END $$;

-- 10. Cuota de IA
SELECT set_config('app.tenant_id', '11111111-1111-1111-1111-111111111111', true);
INSERT INTO ai_analyses (tenant_id, brand_id, trigger_source, model_provider, model_name, period_start, period_end, status)
SELECT current_tenant_id(), 'aaaaaaaa-2222-0000-0000-000000000001', 'manual', 'anthropic', 'claude', current_date - 30, current_date, 'succeeded'
FROM generate_series(1,3);
DO $$ BEGIN
  IF ai_analyses_used('aaaaaaaa-2222-0000-0000-000000000001', current_date) <> 3 THEN RAISE EXCEPTION 'FALLA: cuota de IA'; END IF;
END $$;

-- 11. Condicional de acción administrativa: no puede quedar marcada sin motivo
DO $$ BEGIN
  UPDATE social_accounts SET admin_action_required = true WHERE id = 'aaaaaaaa-3333-0000-0000-000000000001';
  RAISE EXCEPTION 'FALLA: acción administrativa sin motivo';
EXCEPTION WHEN check_violation THEN NULL; END $$;
UPDATE social_accounts SET admin_action_required = true, admin_action_reason = 'token_expiring', admin_action_since = now(), status = 'expiring'
WHERE id = 'aaaaaaaa-3333-0000-0000-000000000001';

-- 12. Reintento sin fecha: rechazado
DO $$ BEGIN
  UPDATE content_variants SET status = 'retrying', next_retry_at = NULL WHERE content_item_id = 'aaaaaaaa-4444-0000-0000-000000000001';
  RAISE EXCEPTION 'FALLA: reintento sin fecha';
EXCEPTION WHEN check_violation THEN NULL; END $$;

-- 13. TikTok: contenido de marca no puede ser privado; comentarios apagados por defecto
DO $$ BEGIN
  INSERT INTO content_variant_tiktok_options (tenant_id, content_variant_id, creator_nickname, privacy_level, is_commercial, commercial_branded_content, consent_confirmed_at, consent_by)
  SELECT current_tenant_id(), id, 'cafetunki', 'SELF_ONLY', true, true, now(), 'aaaaaaaa-1111-0000-0000-000000000001' FROM content_variants LIMIT 1;
  RAISE EXCEPTION 'FALLA: contenido de marca privado aceptado';
EXCEPTION WHEN check_violation THEN NULL; END $$;

-- 14. La aplicación ve la configuración de integraciones pero no los secretos
DO $$ BEGIN
  IF (SELECT count(*) FROM integration_settings) < 12 THEN RAISE EXCEPTION 'FALLA: integration_settings'; END IF;
  PERFORM 1 FROM platform_integrations;
  RAISE EXCEPTION 'FALLA: la aplicación lee platform_integrations';
EXCEPTION WHEN insufficient_privilege THEN NULL; END $$;

RESET ROLE;
ROLLBACK;
\echo TODAS LAS PRUEBAS PASARON

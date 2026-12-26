-- =====================================================================
-- Plannio · acceso, sesiones y registros de seguridad (ADICIÓN al kit)
-- Se ejecuta DESPUÉS de schema.sql y schema_ampliacion.sql. Idempotente.
--
-- Por qué existe: el esquema del kit da a plannio_app solo SELECT sobre
-- «users» y no trae tablas para sesiones, restablecer contraseña, eventos
-- de seguridad ni auditoría de la consola. Para cumplir ACC-01..06 y PLA-01
-- sin usar el rol plannio_platform fuera de la consola (regla de CLAUDE.md),
-- la API escribe la identidad únicamente mediante funciones SECURITY DEFINER
-- acotadas. No se modifica ninguna tabla ni política del kit.
-- Ver docs/decisiones-tecnicas.md (DT-01, DT-02, DT-03).
-- =====================================================================
SET client_min_messages = warning;

-- ---------------------------------------------------------------------
-- 1. Tablas de infraestructura (de plataforma: sin tenant_id)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS sessions (              -- ACC-06 (sesiones abiertas)
  id             varchar(255) PRIMARY KEY,
  user_id        uuid REFERENCES users(id),
  ip_address     varchar(45),
  user_agent     text,
  payload        text NOT NULL,
  last_activity  integer NOT NULL
);
CREATE INDEX IF NOT EXISTS sessions_user_id_idx ON sessions (user_id);
CREATE INDEX IF NOT EXISTS sessions_last_activity_idx ON sessions (last_activity);

CREATE TABLE IF NOT EXISTS password_reset_tokens ( -- ACC-03 (solo la huella del token)
  email       text PRIMARY KEY,
  token       text NOT NULL,
  created_at  timestamptz
);

CREATE TABLE IF NOT EXISTS failed_jobs (
  id          bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  uuid        varchar(255) NOT NULL UNIQUE,
  connection  text NOT NULL,
  queue       text NOT NULL,
  payload     text NOT NULL,
  exception   text NOT NULL,
  failed_at   timestamptz NOT NULL DEFAULT now()
);

-- Eventos de seguridad previos a elegir agencia (ingresos, bloqueos, MFA, sesiones). Solo inserción.
CREATE TABLE IF NOT EXISTS security_events (
  id           bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  user_id      uuid REFERENCES users(id),
  email_hash   char(64),                           -- huella del correo intentado; nunca el correo ni la contraseña
  event        text NOT NULL CHECK (event IN ('login_ok','login_failed','login_locked','logout','mfa_enabled','mfa_disabled',
                 'mfa_failed','password_reset_requested','password_changed','session_revoked','email_verified',
                 'agency_selected','invitation_accepted','agency_registered','demo_password_reset')),
  ip           inet,
  user_agent   text,
  detail       jsonb NOT NULL DEFAULT '{}'::jsonb,
  occurred_at  timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX IF NOT EXISTS security_events_user_idx ON security_events (user_id, occurred_at DESC);

-- Auditoría de la consola (PLA-01). audit_events exige tenant_id, así que la consola usa esta tabla. Solo inserción.
CREATE TABLE IF NOT EXISTS platform_audit_events (
  id            bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  actor_id      uuid NOT NULL REFERENCES users(id),
  actor_role    text NOT NULL,
  action        text NOT NULL,
  subject_type  text NOT NULL,
  subject_id    text,
  before        jsonb,
  after         jsonb,
  ip            inet,
  occurred_at   timestamptz NOT NULL DEFAULT now()
);

DO $$
DECLARE t text;
BEGIN
  FOREACH t IN ARRAY ARRAY['security_events','platform_audit_events'] LOOP
    IF NOT EXISTS (SELECT 1 FROM pg_trigger WHERE tgname = t || '_no_mutation') THEN
      EXECUTE format('CREATE TRIGGER %I BEFORE UPDATE OR DELETE ON %I FOR EACH ROW EXECUTE FUNCTION reject_mutation()', t || '_no_mutation', t);
      EXECUTE format('CREATE TRIGGER %I BEFORE TRUNCATE ON %I FOR EACH STATEMENT EXECUTE FUNCTION reject_mutation()', t || '_no_truncate', t);
    END IF;
  END LOOP;
END $$;

REVOKE ALL ON sessions, password_reset_tokens, failed_jobs, security_events, platform_audit_events FROM PUBLIC;
GRANT SELECT, INSERT, UPDATE, DELETE ON sessions, password_reset_tokens TO plannio_app, plannio_platform;
GRANT SELECT, INSERT, DELETE ON failed_jobs TO plannio_app, plannio_platform;
GRANT INSERT ON security_events TO plannio_app;
GRANT SELECT, INSERT ON security_events, platform_audit_events TO plannio_platform;
GRANT USAGE ON ALL SEQUENCES IN SCHEMA public TO plannio_app, plannio_platform;

-- ---------------------------------------------------------------------
-- 2. Funciones de identidad (SECURITY DEFINER, alcance mínimo)
-- ---------------------------------------------------------------------

-- Agencias de una persona, para elegir agencia tras ingresar (ACC-01). No expone datos de otras personas.
CREATE OR REPLACE FUNCTION auth_memberships(p_user uuid)
RETURNS TABLE (tenant_id uuid, tenant_name text, tenant_slug text, tenant_status text, display_name text,
               membership_id uuid, role_code text, role_name text, audience text, membership_status text)
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
  SELECT t.id, t.name, t.slug, t.status, COALESCE(b.display_name, t.name), m.id, r.code, r.name, r.audience, m.status
  FROM memberships m
  JOIN tenants t ON t.id = m.tenant_id
  JOIN roles r ON r.tenant_id = m.tenant_id AND r.id = m.role_id
  LEFT JOIN tenant_branding b ON b.tenant_id = t.id
  WHERE m.user_id = p_user AND m.status = 'active' AND t.status <> 'cancelled'
  ORDER BY t.name
$$;

-- Rol de plataforma de una persona (PLA-01). Nulo si no es personal de la plataforma.
CREATE OR REPLACE FUNCTION auth_staff(p_user uuid)
RETURNS TABLE (role text, status text)
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
  SELECT s.role, s.status FROM platform_staff s WHERE s.user_id = p_user
$$;

CREATE OR REPLACE FUNCTION auth_staff_permissions(p_role text)
RETURNS SETOF text
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
  SELECT permission FROM platform_role_permissions WHERE role = p_role
$$;

CREATE OR REPLACE FUNCTION auth_record_login(p_user uuid) RETURNS void
LANGUAGE sql SECURITY DEFINER SET search_path = public AS $$
  UPDATE users SET last_login_at = now() WHERE id = p_user AND deleted_at IS NULL
$$;

-- Solo acepta huellas bcrypt o Argon2: una contraseña en texto plano no puede llegar a la tabla.
CREATE OR REPLACE FUNCTION auth_set_password(p_user uuid, p_hash text) RETURNS void
LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
BEGIN
  IF p_hash !~ '^\$(2y|2b|argon2id|argon2i)\$' THEN
    RAISE EXCEPTION 'La contraseña debe llegar como huella bcrypt o Argon2' USING ERRCODE = 'WL010';
  END IF;
  UPDATE users SET password_hash = p_hash WHERE id = p_user AND deleted_at IS NULL;
END $$;

CREATE OR REPLACE FUNCTION auth_set_mfa(p_user uuid, p_enabled boolean, p_secret bytea, p_recovery text[]) RETURNS void
LANGUAGE sql SECURITY DEFINER SET search_path = public AS $$
  UPDATE users SET mfa_enabled = p_enabled,
                   mfa_secret_enc = CASE WHEN p_enabled OR p_secret IS NOT NULL THEN p_secret ELSE NULL END,
                   mfa_recovery_hashes = CASE WHEN p_enabled THEN p_recovery ELSE NULL END
  WHERE id = p_user AND deleted_at IS NULL
$$;

CREATE OR REPLACE FUNCTION auth_mark_email_verified(p_user uuid) RETURNS void
LANGUAGE sql SECURITY DEFINER SET search_path = public AS $$
  UPDATE users SET email_verified_at = COALESCE(email_verified_at, now()) WHERE id = p_user AND deleted_at IS NULL
$$;

CREATE OR REPLACE FUNCTION auth_update_profile(p_user uuid, p_name text, p_phone text) RETURNS void
LANGUAGE sql SECURITY DEFINER SET search_path = public AS $$
  UPDATE users SET name = p_name, phone = NULLIF(p_phone, '') WHERE id = p_user AND deleted_at IS NULL
$$;

-- Registro de una agencia nueva (ACC-04): agencia + periodo de prueba + roles + persona dueña, en una transacción.
CREATE OR REPLACE FUNCTION auth_register_agency(p_agency text, p_slug text, p_name text, p_email text, p_hash text, p_plan text)
RETURNS TABLE (tenant_id uuid, user_id uuid, membership_id uuid)
LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
DECLARE v_tenant uuid; v_user uuid; v_membership uuid; v_prev text := current_setting('app.tenant_id', true);
BEGIN
  IF p_hash !~ '^\$(2y|2b|argon2id|argon2i)\$' THEN
    RAISE EXCEPTION 'La contraseña debe llegar como huella bcrypt o Argon2' USING ERRCODE = 'WL010';
  END IF;
  IF EXISTS (SELECT 1 FROM users WHERE lower(email) = lower(p_email) AND deleted_at IS NULL) THEN
    RAISE EXCEPTION 'El correo ya está registrado' USING ERRCODE = 'WL011';
  END IF;
  IF NOT EXISTS (SELECT 1 FROM plans WHERE code = p_plan AND is_active) THEN
    RAISE EXCEPTION 'Plan no disponible' USING ERRCODE = 'WL012';
  END IF;
  INSERT INTO tenants (name, slug, status) VALUES (p_agency, p_slug, 'trial') RETURNING id INTO v_tenant;
  INSERT INTO subscriptions (tenant_id, plan_code, status, period_start, period_end, trial_ends_at)
  VALUES (v_tenant, p_plan, 'trialing', current_date, current_date + 14, now() + interval '14 days');
  PERFORM seed_tenant_defaults(v_tenant);
  PERFORM set_config('app.tenant_id', v_tenant::text, true);
  INSERT INTO users (email, name, password_hash) VALUES (lower(p_email), p_name, p_hash) RETURNING id INTO v_user;
  INSERT INTO memberships (tenant_id, user_id, role_id, status, joined_at)
  SELECT v_tenant, v_user, r.id, 'active', now() FROM roles r WHERE r.tenant_id = v_tenant AND r.code = 'owner'
  RETURNING id INTO v_membership;
  INSERT INTO tenant_branding (tenant_id, display_name) VALUES (v_tenant, p_agency);
  PERFORM set_config('app.tenant_id', COALESCE(v_prev, ''), true);
  RETURN QUERY SELECT v_tenant, v_user, v_membership;
END $$;

-- Datos de una invitación por la huella de su token (ACC-05), antes de tener agencia fijada.
CREATE OR REPLACE FUNCTION auth_invitation(p_token_hash text)
RETURNS TABLE (tenant_id uuid, agency text, email text, role_name text, user_exists boolean)
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
  SELECT i.tenant_id, COALESCE(b.display_name, t.name), i.email, r.name,
         EXISTS (SELECT 1 FROM users u WHERE lower(u.email) = lower(i.email) AND u.deleted_at IS NULL)
  FROM invitations i
  JOIN tenants t ON t.id = i.tenant_id
  JOIN roles r ON r.tenant_id = i.tenant_id AND r.id = i.role_id
  LEFT JOIN tenant_branding b ON b.tenant_id = i.tenant_id
  WHERE i.token_hash = p_token_hash AND i.accepted_at IS NULL AND i.revoked_at IS NULL AND i.expires_at > now()
$$;

-- Acepta la invitación: crea la persona si no existe, su pertenencia y sus marcas. Un solo uso.
CREATE OR REPLACE FUNCTION auth_accept_invitation(p_token_hash text, p_name text, p_hash text)
RETURNS TABLE (tenant_id uuid, user_id uuid, membership_id uuid)
LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
DECLARE inv invitations%ROWTYPE; v_user uuid; v_membership uuid; v_aud text; v_access text; v_prev text := current_setting('app.tenant_id', true);
BEGIN
  SELECT * INTO inv FROM invitations i
  WHERE i.token_hash = p_token_hash AND i.accepted_at IS NULL AND i.revoked_at IS NULL AND i.expires_at > now()
  FOR UPDATE;
  IF NOT FOUND THEN
    RAISE EXCEPTION 'La invitación venció o ya se usó' USING ERRCODE = 'WL013';
  END IF;
  SELECT u.id INTO v_user FROM users u WHERE lower(u.email) = lower(inv.email) AND u.deleted_at IS NULL;
  IF v_user IS NULL THEN
    IF p_hash IS NULL OR p_hash !~ '^\$(2y|2b|argon2id|argon2i)\$' THEN
      RAISE EXCEPTION 'La contraseña debe llegar como huella bcrypt o Argon2' USING ERRCODE = 'WL010';
    END IF;
    INSERT INTO users (email, name, password_hash, email_verified_at)
    VALUES (lower(inv.email), p_name, p_hash, now()) RETURNING id INTO v_user;
  ELSE
    UPDATE users SET email_verified_at = COALESCE(email_verified_at, now()) WHERE id = v_user;
  END IF;
  PERFORM set_config('app.tenant_id', inv.tenant_id::text, true);
  INSERT INTO memberships (tenant_id, user_id, role_id, status, joined_at)
  VALUES (inv.tenant_id, v_user, inv.role_id, 'active', now())
  ON CONFLICT ON CONSTRAINT memberships_tenant_id_user_id_key
  DO UPDATE SET role_id = EXCLUDED.role_id, status = 'active', joined_at = COALESCE(memberships.joined_at, now())
  RETURNING id INTO v_membership;
  SELECT r.audience, CASE r.code WHEN 'client_approver' THEN 'approve' WHEN 'client_viewer' THEN 'view'
                                 WHEN 'designer' THEN 'publish' ELSE 'manage' END
    INTO v_aud, v_access FROM roles r WHERE r.tenant_id = inv.tenant_id AND r.id = inv.role_id;
  INSERT INTO brand_members (tenant_id, brand_id, membership_id, access)
  SELECT inv.tenant_id, b.id, v_membership, v_access FROM brands b
  WHERE b.tenant_id = inv.tenant_id AND b.id = ANY (inv.brand_ids) AND b.deleted_at IS NULL
  ON CONFLICT DO NOTHING;
  UPDATE invitations SET accepted_at = now() WHERE id = inv.id;
  PERFORM set_config('app.tenant_id', COALESCE(v_prev, ''), true);
  RETURN QUERY SELECT inv.tenant_id, v_user, v_membership;
END $$;

DO $$
DECLARE f text;
BEGIN
  FOREACH f IN ARRAY ARRAY['auth_memberships(uuid)','auth_staff(uuid)','auth_staff_permissions(text)','auth_record_login(uuid)',
    'auth_set_password(uuid,text)','auth_set_mfa(uuid,boolean,bytea,text[])','auth_mark_email_verified(uuid)',
    'auth_update_profile(uuid,text,text)','auth_register_agency(text,text,text,text,text,text)','auth_invitation(text)',
    'auth_accept_invitation(text,text,text)'] LOOP
    EXECUTE format('REVOKE ALL ON FUNCTION %s FROM PUBLIC', f);
    EXECUTE format('GRANT EXECUTE ON FUNCTION %s TO plannio_app, plannio_platform', f);
  END LOOP;
END $$;

-- ---------------------------------------------------------------------
-- 3. Agencia activa: lectura del plan y edición de sus propios datos
--    (plannio_app no ve «tenants» ni «subscriptions»; todo se limita a current_tenant_id())
-- ---------------------------------------------------------------------
CREATE OR REPLACE FUNCTION current_subscription()
RETURNS TABLE (plan_code text, plan_name text, status text, price_monthly numeric, currency char(3), included_brands integer,
               extra_brands integer, extra_brand_price numeric, max_users integer, ai_analyses_per_brand integer,
               includes_white_label boolean, includes_ads_operation boolean, period_start date, period_end date,
               trial_ends_at timestamptz, cancelled_at timestamptz)
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
  SELECT p.code, p.name, s.status, p.price_monthly, p.currency, p.included_brands, s.extra_brands, p.extra_brand_price,
         p.max_users, p.ai_analyses_per_brand, p.includes_white_label, p.includes_ads_operation,
         s.period_start, s.period_end, s.trial_ends_at, s.cancelled_at
  FROM subscriptions s JOIN plans p ON p.code = s.plan_code
  WHERE s.tenant_id = current_tenant_id() AND s.status IN ('trialing','active','past_due')
$$;

CREATE OR REPLACE FUNCTION current_tenant_profile()
RETURNS TABLE (id uuid, name text, legal_name text, tax_id varchar, slug text, status text, timezone text,
               onboarding_step smallint, onboarding_done_at timestamptz)
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
  SELECT t.id, t.name, t.legal_name, t.tax_id, t.slug, t.status, t.timezone, t.onboarding_step, t.onboarding_done_at
  FROM tenants t WHERE t.id = current_tenant_id()
$$;

CREATE OR REPLACE FUNCTION tenant_update_profile(p_name text, p_legal_name text, p_tax_id text, p_timezone text) RETURNS void
LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
BEGIN
  IF current_tenant_id() IS NULL THEN RAISE EXCEPTION 'Sin agencia fijada' USING ERRCODE = 'WL020'; END IF;
  UPDATE tenants SET name = p_name, legal_name = NULLIF(p_legal_name, ''), tax_id = NULLIF(p_tax_id, ''),
                     timezone = COALESCE(NULLIF(p_timezone, ''), timezone)
  WHERE id = current_tenant_id();
END $$;

CREATE OR REPLACE FUNCTION tenant_set_onboarding(p_step smallint) RETURNS void
LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
BEGIN
  IF current_tenant_id() IS NULL THEN RAISE EXCEPTION 'Sin agencia fijada' USING ERRCODE = 'WL020'; END IF;
  UPDATE tenants SET onboarding_step = p_step,
                     onboarding_done_at = CASE WHEN p_step = 5 THEN COALESCE(onboarding_done_at, now()) ELSE onboarding_done_at END
  WHERE id = current_tenant_id();
END $$;

-- Nombre y correo de las personas de la agencia activa (lista de equipo). «users» ya es legible por plannio_app;
-- esta función evita exponer personas de otras agencias en los listados.
CREATE OR REPLACE FUNCTION tenant_people()
RETURNS TABLE (membership_id uuid, user_id uuid, name text, email text, role_id uuid, role_code text, role_name text,
               audience text, status text, mfa_enabled boolean, last_login_at timestamptz, joined_at timestamptz)
LANGUAGE sql STABLE SET search_path = public AS $$
  SELECT m.id, u.id, u.name, u.email, r.id, r.code, r.name, r.audience, m.status, u.mfa_enabled, u.last_login_at, m.joined_at
  FROM memberships m JOIN users u ON u.id = m.user_id JOIN roles r ON r.tenant_id = m.tenant_id AND r.id = m.role_id
  WHERE m.tenant_id = current_tenant_id()
$$;

DO $$
DECLARE f text;
BEGIN
  FOREACH f IN ARRAY ARRAY['current_subscription()','current_tenant_profile()','tenant_update_profile(text,text,text,text)',
    'tenant_set_onboarding(smallint)','tenant_people()'] LOOP
    EXECUTE format('REVOKE ALL ON FUNCTION %s FROM PUBLIC', f);
    EXECUTE format('GRANT EXECUTE ON FUNCTION %s TO plannio_app, plannio_platform', f);
  END LOOP;
END $$;

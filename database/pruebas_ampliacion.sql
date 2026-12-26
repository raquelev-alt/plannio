-- Pruebas de schema_ampliacion.sql. Ejecutar después de schema.sql y schema_ampliacion.sql.
-- Termina en «PRUEBAS DE LA AMPLIACIÓN PASARON». No deja datos (ROLLBACK).
\set ON_ERROR_STOP on
SET client_min_messages = warning;
BEGIN;

-- Datos base como plataforma
INSERT INTO tenants (id, name, slug) VALUES
  ('31111111-1111-1111-1111-111111111111', 'Agencia X', 'agencia-x'),
  ('32222222-2222-2222-2222-222222222222', 'Agencia Y', 'agencia-y');
INSERT INTO users (id, email, name) VALUES
  ('3aaaaaaa-0000-0000-0000-000000000001', 'x@x.pe', 'Usuario X'),
  ('3bbbbbbb-0000-0000-0000-000000000001', 'y@y.pe', 'Usuario Y'),
  ('3ccccccc-0000-0000-0000-000000000001', 'super@plannio.pe', 'Super');
SELECT seed_tenant_defaults('31111111-1111-1111-1111-111111111111');
SELECT seed_tenant_defaults('32222222-2222-2222-2222-222222222222');

GRANT plannio_app TO CURRENT_USER;
SET ROLE plannio_app;

-- Agencia X crea datos de las funciones nuevas
SELECT set_config('app.tenant_id', '31111111-1111-1111-1111-111111111111', true);
INSERT INTO memberships (id, tenant_id, user_id, role_id, status)
SELECT '3aaaaaaa-1111-0000-0000-000000000001', current_tenant_id(), '3aaaaaaa-0000-0000-0000-000000000001', id, 'active' FROM roles WHERE code = 'owner';
INSERT INTO brands (id, tenant_id, name, slug) VALUES ('3aaaaaaa-2222-0000-0000-000000000001', current_tenant_id(), 'Marca X', 'marca-x');
INSERT INTO competitor_accounts (id, tenant_id, brand_id, platform_code, handle) VALUES ('3aaaaaaa-5555-0000-0000-000000000001', current_tenant_id(), '3aaaaaaa-2222-0000-0000-000000000001', 'instagram', 'rival');
INSERT INTO tasks (tenant_id, title, created_by) VALUES (current_tenant_id(), 'Armar parrilla', '3aaaaaaa-1111-0000-0000-000000000001');
INSERT INTO smartlinks (id, tenant_id, brand_id, slug, title) VALUES ('3aaaaaaa-6666-0000-0000-000000000001', current_tenant_id(), '3aaaaaaa-2222-0000-0000-000000000001', 'marca-x', 'Marca X');
INSERT INTO smartlink_events (tenant_id, smartlink_id, kind) VALUES (current_tenant_id(), '3aaaaaaa-6666-0000-0000-000000000001', 'view');

-- 1. Solo inserción: los eventos de SmartLinks no se modifican
DO $$ BEGIN
  UPDATE smartlink_events SET kind = 'click';
  RAISE EXCEPTION 'FALLA: se modificó smartlink_events';
EXCEPTION WHEN insufficient_privilege OR sqlstate 'WL001' THEN NULL; END $$;

-- 2. Una campaña apunta a exactamente un contenido o un anuncio
INSERT INTO campaigns (id, tenant_id, brand_id, name, starts_on, ends_on) VALUES ('3aaaaaaa-7777-0000-0000-000000000001', current_tenant_id(), '3aaaaaaa-2222-0000-0000-000000000001', 'Navidad', '2026-12-01', '2026-12-31');
DO $$ BEGIN
  INSERT INTO campaign_items (tenant_id, campaign_id) VALUES (current_tenant_id(), '3aaaaaaa-7777-0000-0000-000000000001');
  RAISE EXCEPTION 'FALLA: elemento de campaña vacío aceptado';
EXCEPTION WHEN check_violation THEN NULL; END $$;

-- 3. La aplicación no ve tablas de plataforma con datos personales ni secretos
DO $$ BEGIN PERFORM 1 FROM leads; RAISE EXCEPTION 'FALLA: la aplicación lee leads';
EXCEPTION WHEN insufficient_privilege THEN NULL; END $$;
DO $$ BEGIN PERFORM 1 FROM subscribers; RAISE EXCEPTION 'FALLA: la aplicación lee subscribers';
EXCEPTION WHEN insufficient_privilege THEN NULL; END $$;
DO $$ BEGIN PERFORM 1 FROM crm_settings; RAISE EXCEPTION 'FALLA: la aplicación lee crm_settings';
EXCEPTION WHEN insufficient_privilege THEN NULL; END $$;
DO $$ BEGIN IF (SELECT count(*) FROM coupons) < 0 THEN NULL; END IF; END $$;   -- sí puede leer cupones

-- 4. Agencia Y no ve nada de la agencia X
SELECT set_config('app.tenant_id', '32222222-2222-2222-2222-222222222222', true);
DO $$ BEGIN
  IF (SELECT count(*) FROM competitor_accounts) + (SELECT count(*) FROM tasks) + (SELECT count(*) FROM smartlinks) + (SELECT count(*) FROM smartlink_events) <> 0 THEN
    RAISE EXCEPTION 'FALLA: la agencia Y ve datos de X';
  END IF;
END $$;
DO $$ BEGIN
  INSERT INTO tracked_hashtags (tenant_id, brand_id, hashtag, platform_code) VALUES (current_tenant_id(), '3aaaaaaa-2222-0000-0000-000000000001', 'navidad', 'instagram');
  RAISE EXCEPTION 'FALLA: Y usó una marca de X';
EXCEPTION WHEN foreign_key_violation THEN NULL; END $$;
DO $$ BEGIN
  INSERT INTO tasks (tenant_id, title, created_by) VALUES ('31111111-1111-1111-1111-111111111111', 'intruso', '3aaaaaaa-1111-0000-0000-000000000001');
  RAISE EXCEPTION 'FALLA: Y escribió en X';
EXCEPTION WHEN insufficient_privilege THEN NULL; END $$;

RESET ROLE;

-- 5. Agenda: un asesor no puede tener dos citas que se crucen; una cancelada libera el horario
INSERT INTO advisors (id, user_id, color) VALUES ('3ddddddd-0000-0000-0000-000000000001', '3ccccccc-0000-0000-0000-000000000001', '#3B5BFD');
INSERT INTO leads (id, code, kind, email, consent_at) VALUES ('3eeeeeee-0000-0000-0000-000000000001', 'L-9001', 'demo', 'a@agencia.pe', now()),
                                                         ('3eeeeeee-0000-0000-0000-000000000002', 'L-9002', 'demo', 'b@agencia.pe', now());
INSERT INTO demo_bookings (code, lead_id, advisor_id, during, source, manage_token_hash)
VALUES ('PLN-9001', '3eeeeeee-0000-0000-0000-000000000001', '3ddddddd-0000-0000-0000-000000000001', tstzrange('2026-11-04 15:00+00', '2026-11-04 15:30+00'), 'form', 'h1');
DO $$ BEGIN
  INSERT INTO demo_bookings (code, lead_id, advisor_id, during, source, manage_token_hash)
  VALUES ('PLN-9002', '3eeeeeee-0000-0000-0000-000000000002', '3ddddddd-0000-0000-0000-000000000001', tstzrange('2026-11-04 15:15+00', '2026-11-04 15:45+00'), 'chatbot', 'h2');
  RAISE EXCEPTION 'FALLA: dos citas cruzadas para el mismo asesor';
EXCEPTION WHEN exclusion_violation THEN NULL; END $$;
UPDATE demo_bookings SET status = 'cancelled' WHERE code = 'PLN-9001';
INSERT INTO demo_bookings (code, lead_id, advisor_id, during, source, manage_token_hash)
VALUES ('PLN-9002', '3eeeeeee-0000-0000-0000-000000000002', '3ddddddd-0000-0000-0000-000000000001', tstzrange('2026-11-04 15:15+00', '2026-11-04 15:45+00'), 'chatbot', 'h2');

-- 6. Libro de Reclamaciones: correlativo sin saltos, datos del apoderado si es menor, no se borra
INSERT INTO complaints (year, kind, consumer_name, doc_type, doc_number, address, email, good_type, good_desc, detail, request, due_on)
VALUES (2099, 'reclamo', 'Ana', 'DNI', '12345678', 'Av. Lima 1', 'ana@correo.pe', 'servicio', 'Plan Inicial', 'Detalle', 'Pedido', '2099-01-21'),
       (2099, 'queja',   'Luis','DNI', '87654321', 'Av. Lima 2', 'luis@correo.pe','servicio', 'Plan Agencia', 'Detalle', 'Pedido', '2099-01-21');
DO $$ BEGIN
  IF (SELECT string_agg(number, ',' ORDER BY number) FROM complaints WHERE year = 2099) <> '2099-000001,2099-000002' THEN
    RAISE EXCEPTION 'FALLA: correlativo del Libro de Reclamaciones';
  END IF;
END $$;
DO $$ BEGIN
  INSERT INTO complaints (year, kind, consumer_name, doc_type, doc_number, address, email, is_minor, good_type, good_desc, detail, request, due_on)
  VALUES (2099, 'reclamo', 'Niño', 'DNI', '11111111', 'Av. 3', 'n@correo.pe', true, 'servicio', 'X', 'D', 'P', '2099-01-21');
  RAISE EXCEPTION 'FALLA: menor sin apoderado aceptado';
EXCEPTION WHEN check_violation THEN NULL; END $$;
DO $$ BEGIN
  DELETE FROM complaints WHERE year = 2099;
  RAISE EXCEPTION 'FALLA: se borró una hoja de reclamación';
EXCEPTION WHEN sqlstate 'WL001' THEN NULL; END $$;
DO $$ BEGIN
  UPDATE complaints SET status = 'answered', response = 'corta', responded_at = now() WHERE year = 2099 AND seq = 1;
  RAISE EXCEPTION 'FALLA: respuesta de menos de 20 caracteres aceptada';
EXCEPTION WHEN check_violation THEN NULL; END $$;

-- 7. Una versión publicada de un documento legal no se modifica
INSERT INTO legal_documents (doc_key, version, title, sections, status, effective_from)
VALUES ('privacidad', '9.0', 'Política de privacidad', '[{"titulo":"1","texto":"{razon_social}"}]', 'published', '2099-01-01');
DO $$ BEGIN
  UPDATE legal_documents SET title = 'Otro' WHERE doc_key = 'privacidad' AND version = '9.0';
  RAISE EXCEPTION 'FALLA: se editó una versión publicada';
EXCEPTION WHEN sqlstate 'WL001' THEN NULL; END $$;

-- 8. Siempre queda al menos un Superadministrador activo
INSERT INTO platform_staff (user_id, role, status) VALUES ('3ccccccc-0000-0000-0000-000000000001', 'super', 'active');
DO $$ BEGIN
  UPDATE platform_staff SET role = 'soporte' WHERE user_id = '3ccccccc-0000-0000-0000-000000000001';
  RAISE EXCEPTION 'FALLA: se quitó el último Superadministrador';
EXCEPTION WHEN sqlstate 'WL002' THEN NULL; END $$;

-- 9. Suscriptor activo solo con confirmación; consentimiento de solo inserción
DO $$ BEGIN
  INSERT INTO subscribers (email, status, source) VALUES ('sin-confirmar@agencia.pe', 'active', 'pie');
  RAISE EXCEPTION 'FALLA: suscriptor activo sin confirmar';
EXCEPTION WHEN check_violation THEN NULL; END $$;
INSERT INTO consent_log (subject_email, purpose, granted, text_shown, source) VALUES ('a@agencia.pe', 'newsletter', true, 'Acepto…', 'pie');
DO $$ BEGIN
  UPDATE consent_log SET granted = false;
  RAISE EXCEPTION 'FALLA: se modificó el registro de consentimiento';
EXCEPTION WHEN sqlstate 'WL001' THEN NULL; END $$;

-- 10. CRM: un evento enviado lleva fecha; el id del evento es único (idempotencia)
DO $$ BEGIN
  INSERT INTO crm_outbox (event, payload, status) VALUES ('lead.creado', '{}', 'sent');
  RAISE EXCEPTION 'FALLA: evento «enviado» sin fecha';
EXCEPTION WHEN check_violation THEN NULL; END $$;
INSERT INTO crm_outbox (event_id, event, payload) VALUES ('3fffffff-0000-0000-0000-000000000001', 'lead.creado', '{}');
DO $$ BEGIN
  INSERT INTO crm_outbox (event_id, event, payload) VALUES ('3fffffff-0000-0000-0000-000000000001', 'lead.creado', '{}');
  RAISE EXCEPTION 'FALLA: evento duplicado en el outbox';
EXCEPTION WHEN unique_violation THEN NULL; END $$;

-- 11. Ventana de salida con cupón exige el cupón; secuencias: versiones publicadas inmutables
DO $$ BEGIN
  UPDATE exit_popup_settings SET offer = 'coupon', coupon_id = NULL;
  RAISE EXCEPTION 'FALLA: oferta de cupón sin cupón';
EXCEPTION WHEN check_violation THEN NULL; END $$;
INSERT INTO flow_versions (flow_id, version, definition, published_by)
SELECT id, 1, '{"pasos":[]}', '3ccccccc-0000-0000-0000-000000000001' FROM flows WHERE key = 'demo';
DO $$ BEGIN
  UPDATE flow_versions SET definition = '{}';
  RAISE EXCEPTION 'FALLA: se modificó una versión publicada de secuencia';
EXCEPTION WHEN sqlstate 'WL001' THEN NULL; END $$;

-- 12. Solo un plan destacado
UPDATE plans SET is_featured = false;
DO $$ BEGIN
  UPDATE plans SET is_featured = true;
  IF (SELECT count(*) FROM plans) > 1 THEN RAISE EXCEPTION 'FALLA: más de un plan destacado'; END IF;
EXCEPTION WHEN unique_violation THEN NULL; END $$;

ROLLBACK;
\echo PRUEBAS DE LA AMPLIACIÓN PASARON

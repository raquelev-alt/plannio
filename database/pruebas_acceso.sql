-- Pruebas de la adición de acceso (schema_acceso.sql). Termina en «PRUEBAS DE ACCESO PASARON».
\set ON_ERROR_STOP on
SET client_min_messages = warning;
BEGIN;

INSERT INTO tenants (id, name, slug) VALUES
  ('41111111-1111-1111-1111-111111111111', 'Acceso A', 'acceso-a'),
  ('42222222-2222-2222-2222-222222222222', 'Acceso B', 'acceso-b');
INSERT INTO subscriptions (tenant_id, plan_code, status, period_start, period_end)
VALUES ('41111111-1111-1111-1111-111111111111', 'inicial', 'active', current_date, current_date + 30),
       ('42222222-2222-2222-2222-222222222222', 'pro', 'active', current_date, current_date + 30);
SELECT seed_tenant_defaults('41111111-1111-1111-1111-111111111111');
SELECT seed_tenant_defaults('42222222-2222-2222-2222-222222222222');
INSERT INTO users (id, email, name) VALUES
  ('4a000000-0000-0000-0000-000000000001', 'uno@acceso.test', 'Uno'),
  ('4b000000-0000-0000-0000-000000000001', 'dos@acceso.test', 'Dos');
SELECT set_config('app.tenant_id', '41111111-1111-1111-1111-111111111111', true);
INSERT INTO memberships (id, tenant_id, user_id, role_id, status, joined_at)
SELECT '4c000000-0000-0000-0000-000000000001', tenant_id, '4a000000-0000-0000-0000-000000000001', id, 'active', now()
FROM roles WHERE tenant_id = '41111111-1111-1111-1111-111111111111' AND code = 'owner';
INSERT INTO brands (id, tenant_id, name, slug) VALUES ('4d000000-0000-0000-0000-000000000001', '41111111-1111-1111-1111-111111111111', 'Marca A', 'marca-a');
INSERT INTO invitations (tenant_id, email, role_id, brand_ids, token_hash, invited_by, expires_at)
SELECT '41111111-1111-1111-1111-111111111111', 'nueva@acceso.test', id, ARRAY['4d000000-0000-0000-0000-000000000001']::uuid[],
       'huella-invitacion', '4c000000-0000-0000-0000-000000000001', now() + interval '7 days'
FROM roles WHERE tenant_id = '41111111-1111-1111-1111-111111111111' AND code = 'client_approver';
SELECT set_config('app.tenant_id', '42222222-2222-2222-2222-222222222222', true);
INSERT INTO memberships (tenant_id, user_id, role_id, status, joined_at)
SELECT tenant_id, '4b000000-0000-0000-0000-000000000001', id, 'active', now()
FROM roles WHERE tenant_id = '42222222-2222-2222-2222-222222222222' AND code = 'owner';
SELECT set_config('app.tenant_id', '', true);

SET ROLE plannio_app;

-- 1. La aplicación no puede escribir «users» directamente ni leer agencias o suscripciones
DO $$ BEGIN
  BEGIN UPDATE users SET name = 'x' WHERE id = '4a000000-0000-0000-0000-000000000001'; RAISE EXCEPTION 'FALLA: plannio_app actualizó users';
  EXCEPTION WHEN insufficient_privilege THEN NULL; END;
  BEGIN PERFORM 1 FROM tenants; RAISE EXCEPTION 'FALLA: plannio_app leyó tenants';
  EXCEPTION WHEN insufficient_privilege THEN NULL; END;
  BEGIN PERFORM 1 FROM subscriptions; RAISE EXCEPTION 'FALLA: plannio_app leyó subscriptions';
  EXCEPTION WHEN insufficient_privilege THEN NULL; END;
  BEGIN PERFORM 1 FROM platform_staff; RAISE EXCEPTION 'FALLA: plannio_app leyó platform_staff';
  EXCEPTION WHEN insufficient_privilege THEN NULL; END;
  BEGIN PERFORM 1 FROM security_events; RAISE EXCEPTION 'FALLA: plannio_app leyó security_events';
  EXCEPTION WHEN insufficient_privilege THEN NULL; END;
END $$;

-- 2. Una contraseña en texto plano nunca llega a la tabla
DO $$ BEGIN
  BEGIN PERFORM auth_set_password('4a000000-0000-0000-0000-000000000001', 'texto-plano-de-prueba'); RAISE EXCEPTION 'FALLA: aceptó texto plano';
  EXCEPTION WHEN sqlstate 'WL010' THEN NULL; END;
  PERFORM auth_set_password('4a000000-0000-0000-0000-000000000001', '$2y$12$abcdefghijklmnopqrstuuJ8Cq1mVQyW0tXkq3mC0b1wqk6yQ9d1e');
  IF (SELECT password_hash FROM users WHERE id = '4a000000-0000-0000-0000-000000000001') NOT LIKE '$2y$%' THEN
    RAISE EXCEPTION 'FALLA: no guardó la huella';
  END IF;
END $$;

-- 3. auth_memberships solo devuelve las agencias de esa persona
DO $$ DECLARE n int; BEGIN
  SELECT count(*) INTO n FROM auth_memberships('4a000000-0000-0000-0000-000000000001');
  IF n <> 1 THEN RAISE EXCEPTION 'FALLA: se esperaba 1 agencia y llegaron %', n; END IF;
  IF EXISTS (SELECT 1 FROM auth_memberships('4a000000-0000-0000-0000-000000000001') WHERE tenant_slug = 'acceso-b') THEN
    RAISE EXCEPTION 'FALLA: ve una agencia ajena';
  END IF;
END $$;

-- 4. Sin agencia fijada no hay datos; con agencia A no se ve la B
DO $$ DECLARE n int; BEGIN
  SELECT count(*) INTO n FROM memberships; IF n <> 0 THEN RAISE EXCEPTION 'FALLA: memberships visibles sin agencia'; END IF;
  SELECT count(*) INTO n FROM current_subscription(); IF n <> 0 THEN RAISE EXCEPTION 'FALLA: plan visible sin agencia'; END IF;
  PERFORM set_config('app.tenant_id', '41111111-1111-1111-1111-111111111111', true);
  IF (SELECT plan_code FROM current_subscription()) <> 'inicial' THEN RAISE EXCEPTION 'FALLA: plan de A'; END IF;
  SELECT count(*) INTO n FROM tenant_people(); IF n <> 1 THEN RAISE EXCEPTION 'FALLA: equipo de A = %', n; END IF;
  PERFORM tenant_update_profile('Acceso A editada', NULL, NULL, NULL);
  PERFORM set_config('app.tenant_id', '', true);
  BEGIN PERFORM tenant_update_profile('x', NULL, NULL, NULL); RAISE EXCEPTION 'FALLA: editó sin agencia';
  EXCEPTION WHEN sqlstate 'WL020' THEN NULL; END;
END $$;

-- 5. Invitación: un solo uso, crea persona + pertenencia + acceso a la marca indicada
DO $$ DECLARE r record; n int; BEGIN
  IF (SELECT agency FROM auth_invitation('huella-invitacion')) IS NULL THEN RAISE EXCEPTION 'FALLA: invitación no visible'; END IF;
  SELECT * INTO r FROM auth_accept_invitation('huella-invitacion', 'Nueva Persona', '$2y$12$abcdefghijklmnopqrstuuJ8Cq1mVQyW0tXkq3mC0b1wqk6yQ9d1e');
  PERFORM set_config('app.tenant_id', '41111111-1111-1111-1111-111111111111', true);
  SELECT count(*) INTO n FROM brand_members WHERE membership_id = r.membership_id AND access = 'approve';
  IF n <> 1 THEN RAISE EXCEPTION 'FALLA: acceso a marca = %', n; END IF;
  PERFORM set_config('app.tenant_id', '', true);
  BEGIN PERFORM auth_accept_invitation('huella-invitacion', 'Otra', '$2y$12$abcdefghijklmnopqrstuuJ8Cq1mVQyW0tXkq3mC0b1wqk6yQ9d1e');
    RAISE EXCEPTION 'FALLA: la invitación se usó dos veces';
  EXCEPTION WHEN sqlstate 'WL013' THEN NULL; END;
END $$;

-- 6. Registro de agencia: rechaza correo repetido y deja la agencia en prueba con su dueño
DO $$ DECLARE r record; BEGIN
  SELECT * INTO r FROM auth_register_agency('Agencia Nueva', 'agencia-nueva', 'Dueña', 'duena@acceso.test',
    '$2y$12$abcdefghijklmnopqrstuuJ8Cq1mVQyW0tXkq3mC0b1wqk6yQ9d1e', 'inicial');
  IF (SELECT role_code FROM auth_memberships(r.user_id)) <> 'owner' THEN RAISE EXCEPTION 'FALLA: el registro no dejó dueño'; END IF;
  BEGIN PERFORM auth_register_agency('Otra', 'otra-agencia', 'X', 'duena@acceso.test',
    '$2y$12$abcdefghijklmnopqrstuuJ8Cq1mVQyW0tXkq3mC0b1wqk6yQ9d1e', 'inicial'); RAISE EXCEPTION 'FALLA: correo repetido';
  EXCEPTION WHEN sqlstate 'WL011' THEN NULL; END;
END $$;

-- 7. Los eventos de seguridad son de solo inserción
INSERT INTO security_events (event, email_hash) VALUES ('login_failed', repeat('a', 64));
RESET ROLE;
DO $$ BEGIN
  BEGIN UPDATE security_events SET event = 'login_ok'; RAISE EXCEPTION 'FALLA: security_events se pudo modificar';
  EXCEPTION WHEN sqlstate 'WL001' THEN NULL; END;
  BEGIN DELETE FROM platform_audit_events; EXCEPTION WHEN sqlstate 'WL001' THEN NULL; END;
END $$;

ROLLBACK;
\echo PRUEBAS DE ACCESO PASARON

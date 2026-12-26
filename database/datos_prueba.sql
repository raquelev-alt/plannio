-- =====================================================================
-- Plannio · DATOS DE PRUEBA (no usar en producción)
-- Una agencia demo con 5 marcas, cuentas conectadas en modo prueba, 90 días de métricas,
-- campañas, GA4, calendario de publicaciones, cola de reintentos, consumo de IA
-- y una cuenta con la condicional de acceso por vencer encendida.
-- Cargar después de schema.sql:  psql -d plannio -f database/datos_prueba.sql
-- =====================================================================
\set ON_ERROR_STOP on
BEGIN;
SET LOCAL client_min_messages = warning;

INSERT INTO tenants (id, name, legal_name, tax_id, slug, status)
VALUES ('d0000000-0000-0000-0000-000000000001', 'Agencia Demo', 'GRUPO DE SOLUCIONES CREATIVAS (demo)', '20607431117', 'demo', 'active');
INSERT INTO subscriptions (tenant_id, plan_code, status, period_start, period_end)
VALUES ('d0000000-0000-0000-0000-000000000001', 'agencia', 'active', date_trunc('month', current_date), (date_trunc('month', current_date) + interval '1 month - 1 day')::date);
SELECT seed_tenant_defaults('d0000000-0000-0000-0000-000000000001');
SELECT set_config('app.tenant_id', 'd0000000-0000-0000-0000-000000000001', true);

INSERT INTO users (id, email, name) VALUES
  ('d1000000-0000-0000-0000-000000000001', 'admin@demo.plannio.test',     'Administración Demo'),
  ('d1000000-0000-0000-0000-000000000002', 'trafficker@demo.plannio.test','Ana Analista'),
  ('d1000000-0000-0000-0000-000000000003', 'disenador@demo.plannio.test', 'Diego Diseñador'),
  ('d1000000-0000-0000-0000-000000000004', 'cliente@cafetunki.test',     'Carla (Café Tunki)');

INSERT INTO memberships (id, tenant_id, user_id, role_id, status, joined_at)
SELECT m.id::uuid, 'd0000000-0000-0000-0000-000000000001', m.uid::uuid, r.id, 'active', now()
FROM (VALUES ('d2000000-0000-0000-0000-000000000001','d1000000-0000-0000-0000-000000000001','owner'),
             ('d2000000-0000-0000-0000-000000000002','d1000000-0000-0000-0000-000000000002','analyst'),
             ('d2000000-0000-0000-0000-000000000003','d1000000-0000-0000-0000-000000000003','designer'),
             ('d2000000-0000-0000-0000-000000000004','d1000000-0000-0000-0000-000000000004','client_approver')) m(id, uid, role)
JOIN roles r ON r.tenant_id = 'd0000000-0000-0000-0000-000000000001' AND r.code = m.role;

INSERT INTO tenant_branding (tenant_id, display_name, primary_color) VALUES ('d0000000-0000-0000-0000-000000000001', 'Tu Agencia', '#B4234A');

INSERT INTO clients (id, tenant_id, name, contact_name, contact_email) VALUES
  ('d3000000-0000-0000-0000-000000000001', 'd0000000-0000-0000-0000-000000000001', 'Inversiones Tunki SAC', 'Carla', 'cliente@cafetunki.test'),
  ('d3000000-0000-0000-0000-000000000002', 'd0000000-0000-0000-0000-000000000001', 'Clínica Sonríe EIRL', 'Dr. Ruiz', 'contacto@sonrie.test');

INSERT INTO brands (id, tenant_id, client_id, name, slug, sector, color) VALUES
  ('d4000000-0000-0000-0000-000000000001', 'd0000000-0000-0000-0000-000000000001', 'd3000000-0000-0000-0000-000000000001', 'Café Tunki',             'cafe-tunki', 'Cafetería · 3 locales', '#7A4B2A'),
  ('d4000000-0000-0000-0000-000000000002', 'd0000000-0000-0000-0000-000000000001', 'd3000000-0000-0000-0000-000000000002', 'Clínica Sonríe',         'clinica-sonrie', 'Odontología', '#0F7A8A'),
  ('d4000000-0000-0000-0000-000000000003', 'd0000000-0000-0000-0000-000000000001', NULL, 'Ferretería El Maestro',  'el-maestro', 'Retail · Lima Norte', '#C2410C'),
  ('d4000000-0000-0000-0000-000000000004', 'd0000000-0000-0000-0000-000000000001', NULL, 'Inmobiliaria Pachacámac','pachacamac', 'Proyectos de vivienda', '#3F4A8A'),
  ('d4000000-0000-0000-0000-000000000005', 'd0000000-0000-0000-0000-000000000001', NULL, 'Academia Nova',          'academia-nova', 'Preuniversitaria', '#6B2FA0');

INSERT INTO brand_members (tenant_id, brand_id, membership_id, access, receives_reports)
SELECT 'd0000000-0000-0000-0000-000000000001', b.id, m.id, a.access, a.rep
FROM brands b CROSS JOIN (VALUES ('d2000000-0000-0000-0000-000000000002'::uuid,'manage',false),('d2000000-0000-0000-0000-000000000003'::uuid,'publish',false)) a(mid, access, rep)
JOIN memberships m ON m.id = a.mid;
INSERT INTO brand_members (tenant_id, brand_id, membership_id, access, receives_reports)
VALUES ('d0000000-0000-0000-0000-000000000001', 'd4000000-0000-0000-0000-000000000001', 'd2000000-0000-0000-0000-000000000004', 'approve', true);

INSERT INTO hashtag_sets (tenant_id, brand_id, name, tags) VALUES
  ('d0000000-0000-0000-0000-000000000001', 'd4000000-0000-0000-0000-000000000001', 'Principales', ARRAY['#CaféDeEspecialidad','#Miraflores','#BrunchLima','#CaféPeruano']),
  ('d0000000-0000-0000-0000-000000000001', 'd4000000-0000-0000-0000-000000000005', 'Admisión', ARRAY['#Preuniversitaria','#AdmisiónUNI','#SanMarcos']);

-- Cuentas conectadas (modo prueba). Plataformas por marca como en el prototipo.
INSERT INTO social_accounts (tenant_id, brand_id, platform_code, external_account_id, display_name, handle, status, connected_at, token_expires_at, last_synced_at)
SELECT 'd0000000-0000-0000-0000-000000000001', b.id, p, p || '-' || b.slug, b.name, '@' || replace(b.slug, '-', ''), 'connected',
       now() - interval '40 days', now() + interval '50 days', now() - interval '2 hours'
FROM brands b
JOIN LATERAL unnest(CASE b.slug
  WHEN 'cafe-tunki'     THEN ARRAY['facebook','instagram','tiktok','google_business','meta_ads','google_ads','ga4']
  WHEN 'clinica-sonrie' THEN ARRAY['facebook','instagram','google_business','youtube','meta_ads','google_ads','ga4']
  WHEN 'el-maestro'     THEN ARRAY['facebook','instagram','tiktok','google_business','meta_ads','google_ads','ga4']
  WHEN 'pachacamac'     THEN ARRAY['facebook','instagram','linkedin','youtube','meta_ads','google_ads','ga4']
  ELSE ARRAY['facebook','instagram','tiktok','youtube','linkedin','meta_ads','ga4'] END) p ON true;

-- Condicional encendida: Google Business de Clínica Sonríe vence en 5 días y no tiene refresh
UPDATE social_accounts SET status = 'expiring', token_expires_at = now() + interval '5 days',
  admin_action_required = true, admin_action_reason = 'token_expiring', admin_action_since = now() - interval '1 day'
WHERE platform_code = 'google_business' AND external_account_id = 'google_business-clinica-sonrie';
INSERT INTO connection_events (tenant_id, social_account_id, event, detail)
SELECT tenant_id, id, unnest(ARRAY['connected','expiring_notice','admin_notified']), 'Datos de prueba' FROM social_accounts
WHERE external_account_id = 'google_business-clinica-sonrie';

-- 90 días de métricas de cuenta (valores estables por cuenta, métrica y día)
INSERT INTO account_metrics_daily (tenant_id, social_account_id, metric_on, metric_code, value)
SELECT sa.tenant_id, sa.id, d::date, md.code,
       CASE md.common_code
         WHEN 'followers' THEN 3000 + abs(hashtext(sa.id::text)) % 30000 + (d::date - (current_date - 90)) * (5 + abs(hashtext(md.code)) % 20)
         ELSE greatest(0, (abs(hashtext(sa.id::text || md.code)) % 4000 + 200) * (0.7 + (abs(hashtext(sa.id::text || md.code || d::date::text)) % 60) / 100.0))::numeric(18,0)
       END
FROM social_accounts sa
JOIN metric_definitions md ON md.platform_code = sa.platform_code AND md.level = 'account'
CROSS JOIN generate_series(current_date - 90, current_date - 1, interval '1 day') d;

-- Publicaciones existentes y sus métricas
INSERT INTO external_posts (tenant_id, social_account_id, external_post_id, published_at, format, caption_excerpt)
SELECT sa.tenant_id, sa.id, sa.platform_code || '-post-' || n, now() - (n * 3 || ' days')::interval,
       CASE sa.platform_code WHEN 'tiktok' THEN 'tiktok_video' WHEN 'youtube' THEN 'yt_short' WHEN 'google_business' THEN 'gbp_update' WHEN 'linkedin' THEN 'li_post' ELSE (ARRAY['feed','reel','carousel'])[1 + n % 3] END,
       'Publicación de prueba ' || n || ' de ' || b.name
FROM social_accounts sa JOIN brands b ON b.id = sa.brand_id
CROSS JOIN generate_series(1, 8) n
WHERE sa.platform_code IN ('facebook','instagram','tiktok','youtube','linkedin','google_business');
INSERT INTO post_metrics_daily (tenant_id, external_post_id, metric_on, metric_code, value)
SELECT ep.tenant_id, ep.id, ep.published_at::date, md.code, abs(hashtext(ep.id::text || md.code)) % 20000 + 100
FROM external_posts ep JOIN social_accounts sa ON sa.id = ep.social_account_id
JOIN metric_definitions md ON md.platform_code = sa.platform_code AND md.level = 'post';

-- Ads: cuentas, campañas y 60 días de métricas
INSERT INTO ad_accounts (tenant_id, brand_id, social_account_id, external_id, name, currency)
SELECT tenant_id, brand_id, id, external_account_id, display_name || ' · Ads', 'PEN' FROM social_accounts WHERE platform_code IN ('meta_ads','google_ads');
INSERT INTO ad_campaigns (tenant_id, ad_account_id, external_id, name, objective, status, daily_budget, currency, start_on)
SELECT aa.tenant_id, aa.id, aa.external_id || '-c' || n,
       CASE WHEN aa.external_id LIKE 'google%' THEN (ARRAY['Búsqueda: marca','Búsqueda: servicios'])[n] ELSE (ARRAY['Mensajes WhatsApp','Alcance local'])[n] END,
       CASE WHEN aa.external_id LIKE 'google%' THEN 'search' ELSE (ARRAY['messages','reach'])[n] END, 'ACTIVE', 20 + n * 15, 'PEN', current_date - 60
FROM ad_accounts aa CROSS JOIN generate_series(1, 2) n;
INSERT INTO ad_metrics_daily (tenant_id, level, ad_campaign_id, metric_on, spend, currency, impressions, reach, clicks, results, result_type, conversions)
SELECT c.tenant_id, 'campaign', c.id, d::date,
       round(c.daily_budget * (0.8 + (abs(hashtext(c.id::text || d::text)) % 40) / 100.0), 2), 'PEN',
       3000 + abs(hashtext(c.id::text || d::text)) % 9000, 2000 + abs(hashtext(c.id::text || d::text || 'r')) % 6000,
       40 + abs(hashtext(c.id::text || d::text || 'c')) % 200,
       2 + abs(hashtext(c.id::text || d::text || 'x')) % 9,
       CASE WHEN c.objective = 'search' THEN 'calls' WHEN c.objective = 'messages' THEN 'messages' ELSE 'reach' END,
       abs(hashtext(c.id::text || d::text || 'v')) % 5
FROM ad_campaigns c CROSS JOIN generate_series(current_date - 60, current_date - 1, interval '1 day') d;

-- GA4
INSERT INTO ga4_properties (tenant_id, brand_id, social_account_id, property_id, name, conversion_events)
SELECT tenant_id, brand_id, id, 'properties/' || abs(hashtext(id::text)), display_name || ' (web)', ARRAY['generate_lead','click_whatsapp'] FROM social_accounts WHERE platform_code = 'ga4';
INSERT INTO ga4_traffic_daily (tenant_id, ga4_property_id, metric_on, channel_group, sessions, users, conversions)
SELECT g.tenant_id, g.id, d::date, ch, 20 + abs(hashtext(g.id::text || ch || d::text)) % 300, 15 + abs(hashtext(g.id::text || ch || d::text || 'u')) % 250,
       abs(hashtext(g.id::text || ch || d::text || 'k')) % 12
FROM ga4_properties g
CROSS JOIN unnest(ARRAY['Organic Social','Paid Social','Paid Search','Organic Search','Direct']) ch
CROSS JOIN generate_series(current_date - 60, current_date - 1, interval '1 day') d;

-- Actividad de la audiencia (mejor horario)
INSERT INTO audience_activity (tenant_id, social_account_id, weekday, hour, score)
SELECT sa.tenant_id, sa.id, wd, h, round((CASE WHEN h BETWEEN 19 AND 21 THEN 0.8 WHEN h BETWEEN 12 AND 13 THEN 0.6 ELSE 0.15 END
       + (abs(hashtext(sa.id::text || wd || '-' || h)) % 20) / 100.0)::numeric, 4)
FROM social_accounts sa CROSS JOIN generate_series(1, 7) wd CROSS JOIN generate_series(0, 23) h
WHERE sa.platform_code IN ('facebook','instagram','tiktok','linkedin','youtube');

-- Calendario: publicaciones en distintos estados, incluida la cola de reintentos
INSERT INTO content_items (id, tenant_id, brand_id, title, base_text, status, approval_required, created_by) VALUES
  ('d5000000-0000-0000-0000-000000000001','d0000000-0000-0000-0000-000000000001','d4000000-0000-0000-0000-000000000001','Brunch del domingo','Este domingo te esperamos con nuestro brunch especial.','scheduled',true,'d2000000-0000-0000-0000-000000000003'),
  ('d5000000-0000-0000-0000-000000000002','d0000000-0000-0000-0000-000000000001','d4000000-0000-0000-0000-000000000002','Promo 2x1 limpieza dental','Agenda tu limpieza dental 2x1 este mes.','pending_approval',true,'d2000000-0000-0000-0000-000000000003'),
  ('d5000000-0000-0000-0000-000000000003','d0000000-0000-0000-0000-000000000001','d4000000-0000-0000-0000-000000000003','Tip: cómo elegir taladro','Tres claves para elegir tu taladro.','publishing',false,'d2000000-0000-0000-0000-000000000003'),
  ('d5000000-0000-0000-0000-000000000004','d0000000-0000-0000-0000-000000000001','d4000000-0000-0000-0000-000000000005','Simulacro gratuito','Inscríbete al simulacro gratuito del sábado.','failed',false,'d2000000-0000-0000-0000-000000000003'),
  ('d5000000-0000-0000-0000-000000000005','d0000000-0000-0000-0000-000000000001','d4000000-0000-0000-0000-000000000004','Recorrido depa piloto','Conoce el departamento piloto de Torre Lurín.','published',false,'d2000000-0000-0000-0000-000000000003');

INSERT INTO content_variants (tenant_id, content_item_id, social_account_id, platform_code, format, scheduled_at, status, attempts, next_retry_at, last_error, published_at)
SELECT 'd0000000-0000-0000-0000-000000000001', v.item::uuid, sa.id, sa.platform_code, v.fmt, now() + v.at::interval, v.st, v.att,
       CASE WHEN v.st = 'retrying' THEN now() + interval '9 minutes' END, v.err, CASE WHEN v.st = 'published' THEN now() - interval '2 days' END
FROM (VALUES
  ('d5000000-0000-0000-0000-000000000001','cafe-tunki','instagram','feed','2 days','scheduled',0,NULL),
  ('d5000000-0000-0000-0000-000000000001','cafe-tunki','facebook','feed','2 days','scheduled',0,NULL),
  ('d5000000-0000-0000-0000-000000000002','clinica-sonrie','instagram','feed','3 days','draft',0,NULL),
  ('d5000000-0000-0000-0000-000000000003','el-maestro','tiktok','tiktok_video','-20 minutes','retrying',2,'La plataforma respondió 503 (simulado).'),
  ('d5000000-0000-0000-0000-000000000003','el-maestro','facebook','reel','-20 minutes','published',1,NULL),
  ('d5000000-0000-0000-0000-000000000004','academia-nova','tiktok','tiktok_video','-1 day','failed',1,'El acceso venció (simulado).'),
  ('d5000000-0000-0000-0000-000000000005','pachacamac','youtube','yt_short','-2 days','published',1,NULL)
) v(item, slug, plat, fmt, at, st, att, err)
JOIN brands b ON b.slug = v.slug JOIN social_accounts sa ON sa.brand_id = b.id AND sa.platform_code = v.plat;

INSERT INTO content_variant_tiktok_options (tenant_id, content_variant_id, creator_nickname, privacy_level, allow_comment, is_commercial, commercial_your_brand, consent_confirmed_at, consent_by)
SELECT cv.tenant_id, cv.id, sa.handle, 'PUBLIC_TO_EVERYONE', true, true, true, now() - interval '1 day', 'd2000000-0000-0000-0000-000000000003'
FROM content_variants cv JOIN social_accounts sa ON sa.id = cv.social_account_id WHERE cv.platform_code = 'tiktok';

INSERT INTO publish_attempts (tenant_id, content_variant_id, attempt_no, provider_code, idempotency_key, outcome, external_post_id, error_code, error_message, http_status, duration_ms, attempted_at)
SELECT cv.tenant_id, cv.id, a.n, 'direct', cv.id || ':' || a.n, a.outcome, a.post, a.code, a.msg, a.http, 400 + a.n * 120, now() - (a.ago || ' minutes')::interval
FROM content_variants cv
JOIN LATERAL (VALUES
  (1, CASE WHEN cv.status IN ('published') THEN 'success' WHEN cv.status = 'failed' THEN 'fatal_error' ELSE 'retryable_error' END,
      CASE WHEN cv.status = 'published' THEN 'fake-post-' || left(md5(cv.id::text), 12) END,
      CASE WHEN cv.status = 'retrying' THEN 'RetryableException' WHEN cv.status = 'failed' THEN 'TokenExpiredException' END,
      cv.last_error, CASE WHEN cv.status = 'retrying' THEN 503 END, 20),
  (2, 'retryable_error', NULL, 'RetryableException', cv.last_error, 503, 12)
) a(n, outcome, post, code, msg, http, ago) ON a.n <= cv.attempts
WHERE cv.attempts > 0;

INSERT INTO approval_requests (tenant_id, content_item_id, requested_by, status)
VALUES ('d0000000-0000-0000-0000-000000000001','d5000000-0000-0000-0000-000000000002','d2000000-0000-0000-0000-000000000003','pending');

-- IA: análisis del mes con tokens y costo (precios de prueba)
INSERT INTO ai_analyses (tenant_id, brand_id, requested_by, trigger_source, model_provider, model_name, period_start, period_end, status,
                         summary, worked, not_worked, input_tokens, output_tokens, cost_usd, created_at, completed_at)
SELECT 'd0000000-0000-0000-0000-000000000001', b.id, 'd2000000-0000-0000-0000-000000000002', 'manual',
       CASE WHEN n % 2 = 0 THEN 'openai' ELSE 'anthropic' END,
       CASE WHEN n % 2 = 0 THEN 'gpt-modelo-de-prueba' ELSE 'claude-modelo-de-prueba' END,
       date_trunc('month', current_date)::date, current_date, 'succeeded',
       b.name || ': análisis de prueba ' || n || '.', '["Los videos cortos rinden mejor."]', '["Fotos con texto largo."]',
       1800 + n * 140, 600 + n * 30,
       round(((1800 + n * 140) * CASE WHEN n % 2 = 0 THEN 2.5 ELSE 3.0 END + (600 + n * 30) * CASE WHEN n % 2 = 0 THEN 10.0 ELSE 15.0 END) / 1000000.0, 4),
       date_trunc('month', now()) + (n || ' days')::interval, date_trunc('month', now()) + (n || ' days')::interval + interval '20 seconds'
FROM brands b CROSS JOIN generate_series(1, (abs(hashtext(b.slug)) % 4) + 1) n;
INSERT INTO ai_recommendations (tenant_id, ai_analysis_id, kind, title, detail, stage_required)
SELECT tenant_id, id, 'best_time', 'Publicar entre 19:00 y 21:00', 'Es la franja con más actividad de la audiencia.', 1 FROM ai_analyses;
INSERT INTO ai_text_generations (tenant_id, membership_id, purpose, model_provider, model_name, input_tokens, output_tokens, created_at)
SELECT 'd0000000-0000-0000-0000-000000000001', 'd2000000-0000-0000-0000-000000000003', 'adapt_per_network', 'anthropic', 'claude-modelo-de-prueba',
       350 + n * 7, 420 + n * 5, now() - (n || ' hours')::interval
FROM generate_series(1, 40) n;
INSERT INTO tenant_usage_counters (tenant_id, metric, period_month, value)
SELECT 'd0000000-0000-0000-0000-000000000001', 'ai_analyses', date_trunc('month', current_date)::date, count(*) FROM ai_analyses;

-- Reportes programados
INSERT INTO report_schedules (tenant_id, brand_id, send_day, next_run_on)
SELECT tenant_id, id, 2 + (abs(hashtext(slug)) % 5), (date_trunc('month', current_date) + interval '1 month' + ((abs(hashtext(slug)) % 5) + 1 || ' days')::interval)::date FROM brands;
INSERT INTO report_recipients (tenant_id, report_schedule_id, email, name)
SELECT rs.tenant_id, rs.id, 'cliente@' || b.slug || '.test', 'Cliente ' || b.name FROM report_schedules rs JOIN brands b ON b.id = rs.brand_id;

-- Integraciones en modo prueba (el operador cambia a producción al aprobarse cada trámite)
RESET app.tenant_id;
UPDATE platform_integrations SET is_enabled = true, use_fake_connector = true, access_status = 'testing';

COMMIT;
\echo DATOS DE PRUEBA CARGADOS

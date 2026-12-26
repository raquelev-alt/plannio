<?php

namespace App\Http\Controllers\Console;

use App\Http\Controllers\Controller;
use App\Messaging\MailProvider;
use App\Support\TokenVault;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Consola de la plataforma (OPE-01..03, PLA-01..06, CMS, MKT-01, CRM). Usa SOLO la conexión «platform».
 * Cada ruta exige un permiso del rol de plataforma (middleware staff:<permiso>).
 * La consola ve datos agregados de las agencias (plan, uso, estado), nunca sus publicaciones ni métricas.
 */
final class ConsoleController extends Controller
{
    // ---- OPE-01/02 Agencias ---------------------------------------------------------------
    public function agencies(): JsonResponse
    {
        return response()->json(['data' => $this->platform()->select("SELECT t.id, t.name, t.slug, t.status, t.created_at, s.plan_code, s.status AS subscription_status, s.period_end,
              (SELECT count(*) FROM brands b WHERE b.tenant_id = t.id AND b.deleted_at IS NULL AND b.status <> 'archived') AS brands,
              (SELECT count(*) FROM memberships m WHERE m.tenant_id = t.id AND m.status = 'active') AS users
            FROM tenants t LEFT JOIN subscriptions s ON s.tenant_id = t.id AND s.status IN ('trialing','active','past_due') ORDER BY t.created_at DESC LIMIT 500")]);
    }

    public function agencyStatus(Request $request, string $tenant): JsonResponse
    {
        $d = $request->validate(['action' => ['required', 'in:suspend,reactivate'], 'reason' => ['required_if:action,suspend', 'nullable', 'string', 'min:5', 'max:300']], ['reason.required_if' => 'Indica el motivo de la suspensión.']);
        $db = $this->platform();
        $t = $db->selectOne('SELECT id, status FROM tenants WHERE id = ?', [self::uuidOr404($tenant)]);
        abort_if($t === null, 404, 'No encontramos esta agencia.');
        abort_if($t->status === 'cancelled', 422, 'Una agencia cancelada no se puede cambiar desde aquí.');
        $new = $d['action'] === 'suspend' ? 'suspended' : 'active';
        $db->update('UPDATE tenants SET status = ? WHERE id = ?', [$new, $t->id]);
        $this->staff()->audit('agency.'.$d['action'], 'tenant', $t->id, ['status' => $t->status], ['status' => $new, 'reason' => $d['reason'] ?? null]);

        return response()->json(['ok' => true, 'status' => $new]);
    }

    // ---- PLA-02 Planes y precios ------------------------------------------------------------
    public function plans(): JsonResponse
    {
        $db = $this->platform();

        return response()->json(['data' => $db->select('SELECT code, name, price_monthly, currency, included_brands, extra_brand_price, max_users, ai_analyses_per_brand, includes_white_label,
              includes_ads_operation, annual_free_months, is_visible, is_featured, is_active,
              (SELECT count(*) FROM subscriptions s WHERE s.plan_code = plans.code AND s.status IN (\'trialing\',\'active\',\'past_due\')) AS subscriptions FROM plans ORDER BY price_monthly'),
            'history' => $db->select('SELECT h.plan_code, h.field, h.old_value, h.new_value, h.applies_to, h.changed_at, u.name AS changed_by FROM plan_price_history h JOIN users u ON u.id = h.changed_by ORDER BY h.changed_at DESC LIMIT 50')]);
    }

    public function updatePlan(Request $request, string $code): JsonResponse
    {
        $d = $request->validate([
            'price_monthly' => ['required', 'numeric', 'min:0', 'max:99999'], 'included_brands' => ['required', 'integer', 'min:1', 'max:1000'],
            'extra_brand_price' => ['required', 'numeric', 'min:0', 'max:9999'], 'max_users' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'is_visible' => ['required', 'boolean'], 'applies_to' => ['required', 'in:new_only,all_subscriptions'],
        ]);
        $db = $this->platform();
        $before = $db->selectOne('SELECT price_monthly, included_brands, extra_brand_price, max_users, is_visible FROM plans WHERE code = ?', [$code]);
        abort_if($before === null, 404, 'No encontramos este plan.');
        $db->transaction(function () use ($db, $d, $before, $code, $request) {
            foreach (['price_monthly', 'included_brands', 'extra_brand_price', 'max_users'] as $f) {
                $old = $before->$f === null ? null : (string) (float) $before->$f;
                $new = ($d[$f] ?? null) === null ? null : (string) (float) $d[$f];
                if ($old !== $new) {
                    $db->insert('INSERT INTO plan_price_history (plan_code, field, old_value, new_value, applies_to, changed_by) VALUES (?,?,?,?,?,?)', [$code, $f, $old, $new, $d['applies_to'], $request->user()->id]);
                }
            }
            $db->update('UPDATE plans SET price_monthly = ?, included_brands = ?, extra_brand_price = ?, max_users = ?, is_visible = ? WHERE code = ?',
                [$d['price_monthly'], $d['included_brands'], $d['extra_brand_price'], $d['max_users'] ?? null, $d['is_visible'] ? 'true' : 'false', $code]);
        });
        $this->staff()->audit('plan.updated', 'plan', $code, $before, $d);

        return response()->json(['ok' => true]);
    }

    // ---- PLA-03 Cupones ---------------------------------------------------------------------
    public function coupons(): JsonResponse
    {
        return response()->json(['data' => $this->platform()->select('SELECT id, code, percent_off, months, max_uses, used_count, valid_until, is_active FROM coupons ORDER BY created_at DESC')]);
    }

    public function storeCoupon(Request $request): JsonResponse
    {
        $d = $request->validate(['code' => ['required', 'regex:/^[A-Z0-9]{4,20}$/'], 'percent_off' => ['required', 'integer', 'between:1,100'], 'months' => ['required', 'integer', 'between:1,12'],
            'max_uses' => ['required', 'integer', 'min:1', 'max:100000'], 'valid_until' => ['required', 'date', 'after_or_equal:today']], ['code.regex' => 'Usa de 4 a 20 letras mayúsculas o números.']);
        $row = $this->platform()->selectOne('INSERT INTO coupons (code, percent_off, months, max_uses, valid_until) VALUES (?,?,?,?,?) RETURNING id, code', [$d['code'], $d['percent_off'], $d['months'], $d['max_uses'], $d['valid_until']]);
        $this->staff()->audit('coupon.created', 'coupon', $row->id, null, $d);

        return response()->json($row, 201);
    }

    public function toggleCoupon(Request $request, string $coupon): JsonResponse
    {
        $d = $request->validate(['is_active' => ['required', 'boolean']]);
        $n = $this->platform()->update('UPDATE coupons SET is_active = ? WHERE id = ?', [$d['is_active'] ? 'true' : 'false', self::uuidOr404($coupon)]);
        abort_if($n === 0, 404, 'No encontramos este cupón.');
        $this->staff()->audit('coupon.toggled', 'coupon', $coupon, null, $d);

        return response()->json(['ok' => true]);
    }

    // ---- PLA-05 Solicitudes y CRM -----------------------------------------------------------
    public function leads(): JsonResponse
    {
        return response()->json(['data' => $this->platform()->select('SELECT id, code, kind, name, company, email, phone, brands_range, message, utm_source, utm_campaign, marketing_opt_in, crm_status, created_at FROM leads ORDER BY created_at DESC LIMIT 300'),
            'note' => 'El seguimiento comercial se hace en el CRM de la empresa. Aquí solo se ve lo capturado y el estado del envío.']);
    }

    public function crm(): JsonResponse
    {
        $db = $this->platform();

        return response()->json(['settings' => $db->selectOne('SELECT is_enabled, name, mode, base_url, webhook_url, events, receive_back, (token_enc IS NOT NULL) AS has_token, (secret_enc IS NOT NULL) AS has_secret FROM crm_settings WHERE id = 1'),
            'outbox' => $db->select('SELECT id, event_id, event, status, attempts, next_attempt_at, last_response_code, created_at, sent_at FROM crm_outbox ORDER BY id DESC LIMIT 100'),
            'blocked' => 'El contrato de la API (campos y eventos) está pendiente de coordinación con el equipo del CRM.']);
    }

    public function updateCrm(Request $request, TokenVault $vault): JsonResponse
    {
        $d = $request->validate(['is_enabled' => ['required', 'boolean'], 'name' => ['required', 'string', 'max:60'], 'mode' => ['required', 'in:api,webhook'],
            'base_url' => ['nullable', 'url:https'], 'webhook_url' => ['nullable', 'url:https'], 'token' => ['nullable', 'string', 'max:500'], 'secret' => ['nullable', 'string', 'max:500']]);
        $db = $this->platform();
        $db->update('UPDATE crm_settings SET is_enabled = ?, name = ?, mode = ?, base_url = ?, webhook_url = ? WHERE id = 1', [$d['is_enabled'] ? 'true' : 'false', $d['name'], $d['mode'], $d['base_url'] ?? null, $d['webhook_url'] ?? null]);
        foreach (['token' => 'token_enc', 'secret' => 'secret_enc'] as $in => $col) {
            if (! empty($d[$in])) {
                $db->update("UPDATE crm_settings SET $col = decode(?, 'base64') WHERE id = 1", [base64_encode($vault->encrypt($d[$in]))]);
            }
        }
        // En la auditoría nunca se guardan el token ni el secreto.
        $this->staff()->audit('crm.updated', 'crm_settings', '1', null, ['is_enabled' => $d['is_enabled'], 'mode' => $d['mode'], 'token_changed' => ! empty($d['token']), 'secret_changed' => ! empty($d['secret'])]);

        return response()->json(['ok' => true]);
    }

    // ---- PLA-06 Libro de Reclamaciones ------------------------------------------------------
    public function complaints(): JsonResponse
    {
        return response()->json(['data' => $this->platform()->select('SELECT id, number, kind, consumer_name, doc_type, doc_number, email, phone, good_type, good_desc, amount, detail, request, status, due_on, response, responded_at, created_at,
            (status = \'pending\' AND due_on < current_date) AS overdue FROM complaints ORDER BY created_at DESC LIMIT 300')]);
    }

    public function answerComplaint(Request $request, string $complaint, MailProvider $mail): JsonResponse
    {
        $d = $request->validate(['response' => ['required', 'string', 'min:20', 'max:6000']], ['response.min' => 'La respuesta debe tener al menos 20 caracteres.']);
        $db = $this->platform();
        $c = $db->selectOne('SELECT id, number, email, status FROM complaints WHERE id = ?', [self::uuidOr404($complaint)]);
        abort_if($c === null, 404, 'No encontramos esta hoja de reclamación.');
        abort_if($c->status === 'answered', 422, 'Esta reclamación ya fue respondida.');
        $db->update("UPDATE complaints SET status = 'answered', response = ?, responded_at = now(), responded_by = ? WHERE id = ?", [$d['response'], $request->user()->id, $c->id]);
        $mail->send($c->email, "Respuesta a tu reclamación N.° {$c->number}", $d['response']);
        $this->staff()->audit('complaint.answered', 'complaint', $c->id);

        return response()->json(['ok' => true]);
    }

    // ---- PLA-01 Equipo y roles de la plataforma ---------------------------------------------
    public function team(): JsonResponse
    {
        $db = $this->platform();
        $matrix = [];
        foreach ($db->select('SELECT role, permission FROM platform_role_permissions ORDER BY role, permission') as $r) {
            $matrix[$r->role][] = $r->permission;
        }

        return response()->json(['data' => $db->select('SELECT s.user_id, u.name, u.email, s.role, s.status, u.mfa_enabled, u.last_login_at FROM platform_staff s JOIN users u ON u.id = s.user_id ORDER BY s.role, u.name'), 'matrix' => $matrix]);
    }

    public function inviteStaff(Request $request, MailProvider $mail): JsonResponse
    {
        $d = $request->validate(['name' => ['required', 'string', 'min:2', 'max:80'], 'email' => ['required', 'email:rfc'], 'role' => ['required', 'in:super,soporte,finanzas,comercial,tecnico,auditor']]);
        $db = $this->platform();
        $email = mb_strtolower($d['email']);
        $user = $db->selectOne('SELECT id FROM users WHERE lower(email) = ? AND deleted_at IS NULL', [$email]);
        // La persona define su contraseña con un enlace de un solo uso: nadie le asigna una.
        $userId = $user->id ?? $db->selectOne('INSERT INTO users (email, name) VALUES (?, ?) RETURNING id', [$email, $d['name']])->id;
        abort_if($db->selectOne('SELECT 1 AS x FROM platform_staff WHERE user_id = ?', [$userId]) !== null, 422, 'Esta persona ya es parte del equipo de la plataforma.');
        $db->insert("INSERT INTO platform_staff (user_id, role, status) VALUES (?, ?, 'invited')", [$userId, $d['role']]);
        $token = Str::random(64);
        $db->statement('INSERT INTO password_reset_tokens (email, token, created_at) VALUES (?, ?, now()) ON CONFLICT (email) DO UPDATE SET token = EXCLUDED.token, created_at = now()', [$email, hash('sha256', $token)]);
        $mail->send($email, 'Te invitaron a la consola de Plannio', 'Define tu contraseña (vence en 60 minutos): '.rtrim((string) config('plannio.urls.app'), '/').'/restablecer?token='.$token.'&email='.urlencode($email)."\nLa verificación en dos pasos es obligatoria para el equipo de la plataforma.");
        $this->staff()->audit('staff.invited', 'platform_staff', $userId, null, ['role' => $d['role']]);

        return response()->json(['user_id' => $userId], 201);
    }

    public function updateStaff(Request $request, string $user): JsonResponse
    {
        $d = $request->validate(['role' => ['required', 'in:super,soporte,finanzas,comercial,tecnico,auditor'], 'status' => ['required', 'in:invited,active,disabled']]);
        $db = $this->platform();
        $before = $db->selectOne('SELECT role, status FROM platform_staff WHERE user_id = ?', [self::uuidOr404($user)]);
        abort_if($before === null, 404, 'No encontramos a esta persona.');
        try {
            $db->update('UPDATE platform_staff SET role = ?, status = ? WHERE user_id = ?', [$d['role'], $d['status'], $user]);
        } catch (\Illuminate\Database\QueryException $e) {
            if (($e->errorInfo[0] ?? '') === 'WL002') {
                return response()->json(['message' => 'Debe quedar al menos un Superadministrador'], 422);
            }
            throw $e;
        }
        $this->staff()->audit('staff.updated', 'platform_staff', $user, $before, $d);

        return response()->json(['ok' => true]);
    }

    // ---- OPE-03 Integraciones ---------------------------------------------------------------
    public function integrations(): JsonResponse
    {
        $db = $this->platform();

        // Nunca se devuelven secretos: solo si hay uno guardado.
        return response()->json(['data' => $db->select('SELECT i.platform_code, p.name, p.kind, p.stage, i.environment, i.is_enabled, i.use_fake_connector, i.client_id, i.api_version, i.api_version_review_on,
              i.redirect_uri, i.scopes, i.project_daily_publish_limit, i.account_daily_publish_limit, i.access_status, i.restriction_note, (i.client_secret_enc IS NOT NULL) AS has_secret
            FROM platform_integrations i JOIN platforms p ON p.code = i.platform_code ORDER BY p.stage, p.name'),
            'applications' => $db->select('SELECT platform_code, application_kind, status, submitted_on, decided_on, next_step FROM platform_access_applications ORDER BY platform_code'),
            'force_fake' => (bool) config('plannio.force_fake_connectors')]);
    }

    public function updateIntegration(Request $request, string $platform, TokenVault $vault): JsonResponse
    {
        $d = $request->validate(['client_id' => ['nullable', 'string', 'max:200'], 'client_secret' => ['nullable', 'string', 'max:500'], 'api_version' => ['nullable', 'string', 'max:20'],
            'redirect_uri' => ['nullable', 'url'], 'is_enabled' => ['required', 'boolean'], 'environment' => ['required', 'in:test,production'], 'use_fake_connector' => ['required', 'boolean'],
            'access_status' => ['required', 'in:not_requested,testing,in_review,approved,restricted']]);
        $db = $this->platform();
        $cur = $db->selectOne('SELECT platform_code, (client_secret_enc IS NOT NULL) AS has_secret FROM platform_integrations WHERE platform_code = ?', [$platform]);
        abort_if($cur === null, 404, 'No encontramos esta integración.');
        // No se pasa a producción ni se apaga el conector de prueba sin trámite aprobado y credenciales completas.
        $real = $d['environment'] === 'production' || ! $d['use_fake_connector'];
        if ($real) {
            abort_if($d['access_status'] !== 'approved', 422, 'El trámite de acceso debe estar aprobado antes de usar datos reales.');
            abort_if(empty($d['client_id']) || (! $cur->has_secret && empty($d['client_secret'])), 422, 'Faltan las credenciales (ID y secreto) de la aplicación.');
            abort_if($d['environment'] === 'production' && $d['use_fake_connector'], 422, 'Producción no puede usar el conector de prueba.');
        }
        $db->update('UPDATE platform_integrations SET client_id = ?, api_version = ?, redirect_uri = ?, is_enabled = ?, environment = ?, use_fake_connector = ?, access_status = ?, updated_by = ? WHERE platform_code = ?',
            [$d['client_id'] ?? null, $d['api_version'] ?? null, $d['redirect_uri'] ?? null, $d['is_enabled'] ? 'true' : 'false', $d['environment'], $d['use_fake_connector'] ? 'true' : 'false', $d['access_status'], $request->user()->id, $platform]);
        if (! empty($d['client_secret'])) {
            $db->update("UPDATE platform_integrations SET client_secret_enc = decode(?, 'base64') WHERE platform_code = ?", [base64_encode($vault->encrypt($d['client_secret'])), $platform]);
        }
        unset($d['client_secret']);
        $this->staff()->audit('integration.updated', 'platform_integration', $platform, null, $d);

        return response()->json(['ok' => true]);
    }

    // ---- PLA-04 / CMS Contenido del sitio (versionado) ---------------------------------------
    public function siteContent(): JsonResponse
    {
        $db = $this->platform();
        $rows = $db->select('SELECT key, value, version, published_at FROM site_content ORDER BY key');
        foreach ($rows as $r) {
            $r->value = json_decode($r->value);
        }
        $company = $db->selectOne('SELECT * FROM company_profile WHERE id = 1');

        return response()->json(['content' => $rows, 'company' => $company, 'cases' => $db->select('SELECT id, client_name, sector, authorized, position FROM success_cases ORDER BY position')]);
    }

    public function saveSiteContent(Request $request, string $key): JsonResponse
    {
        abort_unless(in_array($key, ['title', 'subtitle', 'promo', 'featured_plan', 'sections', 'texts', 'whatsapp', 'videos', 'testimonials', 'products', 'faq', 'logo'], true), 404, 'Clave de contenido desconocida.');
        $d = $request->validate(['value' => ['present']]);
        $json = json_encode($d['value'], JSON_UNESCAPED_UNICODE);
        abort_if($json === false || strlen($json) > 200000, 422, 'El contenido es demasiado grande.');
        // Testimonios: solo con autorización declarada de cada cliente (prohibido publicar testimonios no reales).
        if ($key === 'testimonials') {
            foreach ((array) $d['value'] as $t) {
                abort_unless(is_array($t) && ($t['autorizado'] ?? false) === true, 422, 'Cada testimonio debe estar autorizado por el cliente antes de publicarse.');
            }
        }
        $db = $this->platform();
        $version = $db->transaction(function () use ($db, $key, $json, $request) {
            $v = (int) ($db->selectOne('SELECT version FROM site_content WHERE key = ? FOR UPDATE', [$key])->version ?? 0) + 1;
            $db->statement('INSERT INTO site_content (key, value, version, published_by, published_at) VALUES (?, ?::jsonb, ?, ?, now())
                ON CONFLICT (key) DO UPDATE SET value = EXCLUDED.value, version = EXCLUDED.version, published_by = EXCLUDED.published_by, published_at = now()', [$key, $json, $v, $request->user()->id]);
            $db->insert('INSERT INTO site_content_versions (key, version, value, published_by) VALUES (?, ?, ?::jsonb, ?)', [$key, $v, $json, $request->user()->id]);

            return $v;
        });
        $this->staff()->audit('site.content_published', 'site_content', $key, null, ['version' => $version]);

        return response()->json(['ok' => true, 'version' => $version]);
    }

    public function saveCompany(Request $request): JsonResponse
    {
        $d = $request->validate(['legal_name' => ['required', 'string', 'max:160'], 'ruc' => ['required', 'regex:/^(10|20)[0-9]{9}$/'], 'trade_name' => ['required', 'string', 'max:80'],
            'address' => ['nullable', 'string', 'max:200'], 'phone' => ['nullable', 'string', 'max:20'], 'email_sales' => ['required', 'email'], 'email_support' => ['required', 'email'], 'email_privacy' => ['required', 'email']]);
        $this->platform()->update('UPDATE company_profile SET legal_name=?, ruc=?, trade_name=?, address=?, phone=?, email_sales=?, email_support=?, email_privacy=? WHERE id = 1',
            [$d['legal_name'], $d['ruc'], $d['trade_name'], $d['address'] ?? null, $d['phone'] ?? null, $d['email_sales'], $d['email_support'], $d['email_privacy']]);
        $this->staff()->audit('site.company_updated', 'company_profile', '1', null, $d);

        return response()->json(['ok' => true]);
    }

    // ---- CMS-02 Páginas con bloques -----------------------------------------------------------
    public function pages(): JsonResponse
    {
        return response()->json(['data' => $this->platform()->select('SELECT id, slug, title, kind, status, in_menu, in_footer, version, updated_at FROM pages ORDER BY title')]);
    }

    public function savePage(Request $request, ?string $page = null): JsonResponse
    {
        $d = $request->validate([
            'slug' => ['required', 'string', 'max:120', 'regex:#^[a-z0-9]+(-[a-z0-9]+)*(/[a-z0-9-]+)*$#'], 'title' => ['required', 'string', 'max:120'], 'status' => ['required', 'in:draft,published'],
            'in_menu' => ['sometimes', 'boolean'], 'in_footer' => ['sometimes', 'boolean'], 'seo' => ['sometimes', 'array'],
            'blocks' => ['present', 'array', 'max:30'], 'blocks.*.block_type' => ['required', 'in:hero,text,imgtext,features,cta,faq,blog,newsletter,demo'], 'blocks.*.data' => ['present', 'array'],
        ], ['slug.regex' => 'Usa minúsculas, números y guiones.']);
        $db = $this->platform();
        $id = $db->transaction(function () use ($db, $d, $page, $request) {
            $args = [$d['slug'], $d['title'], $d['status'], ($d['in_menu'] ?? false) ? 'true' : 'false', ($d['in_footer'] ?? false) ? 'true' : 'false', json_encode($d['seo'] ?? new \stdClass), $request->user()->id];
            if ($page === null) {
                $id = $db->selectOne("INSERT INTO pages (slug, title, kind, status, in_menu, in_footer, seo, updated_by) VALUES (?,?,'blocks',?,?,?,?::jsonb,?) RETURNING id", $args)->id;
            } else {
                $id = self::uuidOr404($page);
                $n = $db->update("UPDATE pages SET slug=?, title=?, status=?, in_menu=?, in_footer=?, seo=?::jsonb, updated_by=?, version = version + 1, updated_at = now() WHERE id = ? AND kind = 'blocks'", array_merge($args, [$id]));
                abort_if($n === 0, 404, 'No encontramos esta página.');
                $db->delete('DELETE FROM page_blocks WHERE page_id = ?', [$id]);
            }
            foreach ($d['blocks'] as $i => $b) {
                $db->insert('INSERT INTO page_blocks (page_id, position, block_type, data) VALUES (?,?,?,?::jsonb)', [$id, $i + 1, $b['block_type'], json_encode($b['data'], JSON_UNESCAPED_UNICODE)]);
            }

            return $id;
        });
        $this->staff()->audit($page === null ? 'page.created' : 'page.updated', 'page', $id, null, ['slug' => $d['slug'], 'status' => $d['status']]);

        return response()->json(['id' => $id], $page === null ? 201 : 200);
    }

    // ---- CMS-08 Documentos legales con versiones ------------------------------------------------
    public function legal(): JsonResponse
    {
        return response()->json(['data' => $this->platform()->select('SELECT doc_key, version, title, status, effective_from, requires_reacceptance, note, created_at FROM legal_documents ORDER BY doc_key, created_at DESC'),
            'warning' => 'Los textos legales del prototipo son borradores: un abogado debe revisarlos (Ley 29733 y DS 016-2024-JUS) antes de publicar.']);
    }

    public function saveLegal(Request $request): JsonResponse
    {
        $d = $request->validate(['doc_key' => ['required', 'in:terminos,privacidad,cookies,reembolsos,uso-aceptable,tratamiento-datos,eliminar-datos'], 'version' => ['required', 'regex:/^[0-9]+\.[0-9]+$/'],
            'title' => ['required', 'string', 'max:160'], 'sections' => ['required', 'array', 'min:1', 'max:60'], 'sections.*.titulo' => ['required', 'string', 'max:200'], 'sections.*.texto' => ['required', 'string', 'max:20000'],
            'publish' => ['required', 'boolean'], 'effective_from' => ['required_if:publish,true', 'nullable', 'date'], 'requires_reacceptance' => ['sometimes', 'boolean'], 'note' => ['nullable', 'string', 'max:500']]);
        // Una versión publicada queda congelada por la base: los cambios siempre crean una versión nueva.
        $this->platform()->statement('INSERT INTO legal_documents (doc_key, version, title, sections, status, effective_from, requires_reacceptance, note, author_id) VALUES (?,?,?,?::jsonb,?,?,?,?,?)
            ON CONFLICT (doc_key, version) DO UPDATE SET title = EXCLUDED.title, sections = EXCLUDED.sections, status = EXCLUDED.status, effective_from = EXCLUDED.effective_from,
              requires_reacceptance = EXCLUDED.requires_reacceptance, note = EXCLUDED.note',
            [$d['doc_key'], $d['version'], $d['title'], json_encode($d['sections'], JSON_UNESCAPED_UNICODE), $d['publish'] ? 'published' : 'draft', $d['effective_from'] ?? null,
                ($d['requires_reacceptance'] ?? false) ? 'true' : 'false', $d['note'] ?? null, $request->user()->id]);
        $this->staff()->audit($d['publish'] ? 'legal.published' : 'legal.draft_saved', 'legal_document', $d['doc_key'].'@'.$d['version']);

        return response()->json(['ok' => true], 201);
    }

    // ---- MKT-01 Agenda de demostraciones ---------------------------------------------------------
    public function agenda(): JsonResponse
    {
        $db = $this->platform();

        return response()->json(['settings' => $db->selectOne('SELECT duration_min, buffer_min, min_notice_hours, max_days_ahead, assignment, auto_meet, timezone FROM agenda_settings WHERE id = 1'),
            'advisors' => $db->select('SELECT a.id, u.name, u.email, a.color, a.weekdays, a.start_time, a.end_time, a.is_active, (g.advisor_id IS NOT NULL) AS google_connected
                FROM advisors a JOIN users u ON u.id = a.user_id LEFT JOIN advisor_google_connections g ON g.advisor_id = a.id ORDER BY u.name'),
            'bookings' => $db->select('SELECT b.id, b.code, lower(b.during) AS start_at, upper(b.during) AS end_at, b.status, b.source, l.name AS lead_name, l.company, l.email, u.name AS advisor
                FROM demo_bookings b JOIN leads l ON l.id = b.lead_id JOIN advisors a ON a.id = b.advisor_id JOIN users u ON u.id = a.user_id ORDER BY lower(b.during) DESC LIMIT 200'),
            'google' => ['blocked' => true, 'note' => 'La sincronización con Google Calendar y Meet requiere la verificación OAuth de Google (trámite pendiente).']]);
    }

    public function bookingStatus(Request $request, string $booking): JsonResponse
    {
        $d = $request->validate(['status' => ['required', 'in:confirmed,attended,no_show,cancelled']]);
        $db = $this->platform();
        $b = $db->selectOne('UPDATE demo_bookings SET status = ? WHERE id = ? RETURNING code', [$d['status'], self::uuidOr404($booking)]);
        abort_if($b === null, 404, 'No encontramos esta cita.');
        \App\Support\CrmOutbox::push(in_array($d['status'], ['attended', 'no_show'], true) ? 'demo.asistencia' : 'demo.actualizada', ['codigo' => $b->code, 'estado' => $d['status']]);
        $this->staff()->audit('booking.status', 'demo_booking', $booking, null, $d);

        return response()->json(['ok' => true]);
    }

    // ---- CMS-10 Métricas del sitio y auditoría ----------------------------------------------------
    public function siteMetrics(): JsonResponse
    {
        $db = $this->platform();

        return response()->json(['pageviews' => $db->select('SELECT day, sum(views)::int AS views, sum(uniques)::int AS uniques FROM site_pageviews_daily WHERE day >= current_date - 30 GROUP BY day ORDER BY day'),
            'top_pages' => $db->select('SELECT path, sum(views)::int AS views FROM site_pageviews_daily WHERE day >= current_date - 30 GROUP BY path ORDER BY 2 DESC LIMIT 10'),
            'events' => $db->select('SELECT kind, sum(count)::int AS total FROM site_events_daily WHERE day >= current_date - 30 GROUP BY kind ORDER BY 2 DESC'),
            'ga4' => ['blocked' => true, 'note' => 'GA4 se activa cuando la empresa entregue el identificador de medición y el visitante acepte cookies de medición.']]);
    }

    public function audit(): JsonResponse
    {
        return response()->json(['data' => $this->platform()->select('SELECT e.id, e.action, e.subject_type, e.subject_id, e.actor_role, e.occurred_at, u.name AS actor FROM platform_audit_events e JOIN users u ON u.id = e.actor_id ORDER BY e.id DESC LIMIT 300')]);
    }
}

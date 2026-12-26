<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Support\CrmOutbox;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Sitio público plannio.pe (WEB-02..15, CMS-02..12, MKT-02/06). Usa la conexión de plataforma, permitida por CLAUDE.md
 * para planes, contenido, solicitudes, reclamaciones, agenda, chatbot y boletín. Solo expone contenido publicado.
 */
final class SiteController extends Controller
{
    public function site(): JsonResponse
    {
        $db = $this->platform();
        $content = [];
        foreach ($db->select('SELECT key, value FROM site_content') as $r) {
            $content[$r->key] = json_decode($r->value);
        }
        $company = $db->selectOne('SELECT legal_name, ruc, trade_name, address, phone, email_sales, email_support, email_privacy, social FROM company_profile WHERE id = 1');
        if ($company) {
            $company->social = json_decode((string) $company->social);
        }
        $cases = $db->select('SELECT client_name, sector, challenge, solution, results, quote FROM success_cases WHERE authorized ORDER BY position');
        foreach ($cases as $c) {
            $c->results = json_decode((string) $c->results);
        }
        $legal = $db->select("SELECT DISTINCT ON (doc_key) doc_key, title, version FROM legal_documents WHERE status = 'published' AND effective_from <= current_date ORDER BY doc_key, effective_from DESC");

        return response()->json([
            'company' => $company, 'content' => (object) $content,
            'plans' => $db->select('SELECT code, name, price_monthly, currency, included_brands, extra_brand_price, max_users, ai_analyses_per_brand, includes_white_label,
                includes_ads_operation, annual_free_months, is_featured FROM plans WHERE is_active AND is_visible ORDER BY price_monthly'),
            'seo' => $db->selectOne('SELECT site_name, title_template, default_description FROM seo_settings LIMIT 1'),
            'menu' => $db->select("SELECT slug, title, in_menu, in_footer FROM pages WHERE status = 'published' AND (in_menu OR in_footer) ORDER BY title"),
            // Casos y testimonios: solo los autorizados por el cliente. Si no hay, la sección no se muestra.
            'success_cases' => $cases, 'legal' => $legal,
            'chatbot' => $db->selectOne('SELECT is_enabled, name, greeting FROM chatbot_settings WHERE id = 1'),
            'exit_popup' => $db->selectOne('SELECT is_enabled, offer, title, body, button_text, dismiss_text FROM exit_popup_settings WHERE id = 1'),
            'blog_url' => config('plannio.urls.blog'), 'app_url' => config('plannio.urls.app'),
            'payments_mode' => config('plannio.payments.mode'),
        ])->header('Cache-Control', 'public, max-age=60');
    }

    public function page(string $slug): JsonResponse
    {
        abort_unless(preg_match('#^[a-z0-9]+(-[a-z0-9]+)*(/[a-z0-9-]+)*$#', $slug) === 1, 404);
        $db = $this->platform();
        $p = $db->selectOne("SELECT id, slug, title, seo FROM pages WHERE slug = ? AND status = 'published' AND kind = 'blocks'", [$slug]);
        abort_if($p === null, 404, 'No encontramos esta página.');
        $blocks = $db->select('SELECT block_type, data FROM page_blocks WHERE page_id = ? ORDER BY position', [$p->id]);
        foreach ($blocks as $b) {
            $b->data = json_decode($b->data);
        }

        return response()->json(['slug' => $p->slug, 'title' => $p->title, 'seo' => json_decode($p->seo), 'blocks' => $blocks]);
    }

    /** CMS-04/05: rutas publicadas para sitemap.xml, robots.txt y llms.txt (los genera la web). */
    public function sitemap(): JsonResponse
    {
        $db = $this->platform();

        return response()->json([
            'pages' => $db->select("SELECT slug, title, updated_at, seo FROM pages WHERE status = 'published' AND kind = 'blocks'"),
            'legal' => $db->select("SELECT DISTINCT doc_key FROM legal_documents WHERE status = 'published'"),
            'seo' => $db->selectOne('SELECT * FROM seo_settings LIMIT 1'),
        ]);
    }

    public function legal(string $doc): JsonResponse
    {
        $db = $this->platform();
        $d = $db->selectOne("SELECT doc_key, version, title, sections, effective_from FROM legal_documents WHERE doc_key = ? AND status = 'published' AND effective_from <= current_date ORDER BY effective_from DESC LIMIT 1", [$doc]);
        abort_if($d === null, 404, 'Este documento aún no está publicado.');
        $c = $db->selectOne('SELECT legal_name, ruc, address, email_privacy, email_support FROM company_profile WHERE id = 1');
        $sections = json_decode($d->sections, true) ?: [];
        foreach ($sections as &$s) {
            $s['texto'] = strtr((string) ($s['texto'] ?? ''), ['{razon_social}' => $c->legal_name ?? '', '{ruc}' => $c->ruc ?? '', '{domicilio}' => $c->address ?? '', '{correo_privacidad}' => $c->email_privacy ?? '', '{correo_soporte}' => $c->email_support ?? '']);
        }
        $d->sections = $sections;
        $d->versions = $db->select("SELECT version, effective_from FROM legal_documents WHERE doc_key = ? AND status = 'published' ORDER BY effective_from DESC", [$doc]);

        return response()->json($d);
    }

    /** WEB-05: solicitud de demostración o contacto. Guarda el consentimiento y avisa al CRM por outbox. */
    public function lead(Request $request): JsonResponse
    {
        $d = $request->validate([
            'kind' => ['required', 'in:demo,contact'], 'name' => ['required', 'string', 'min:2', 'max:80'], 'company' => ['nullable', 'string', 'max:120'],
            'email' => ['required', 'email:rfc', 'max:254'], 'phone' => ['nullable', 'string', 'max:20', 'regex:/^[0-9+ ()-]*$/'],
            'brands_range' => ['nullable', 'in:1-3,4-10,11-25,26+'], 'message' => ['nullable', 'string', 'max:2000'],
            'privacy' => ['accepted'], 'marketing_opt_in' => ['sometimes', 'boolean'],
            'utm_source' => ['nullable', 'string', 'max:80'], 'utm_medium' => ['nullable', 'string', 'max:80'], 'utm_campaign' => ['nullable', 'string', 'max:80'], 'landing_page' => ['nullable', 'string', 'max:200'],
            'website' => ['prohibited'],   // campo trampa para robots (el anti-robots definitivo es una decisión abierta)
        ], ['privacy.accepted' => 'Debes aceptar la política de privacidad.', 'email.email' => 'Escribe un correo válido', 'name.required' => 'Escribe tu nombre.']);
        $lead = $this->createLead($d, $request);

        return response()->json(['code' => $lead->code], 201);
    }

    /** @param array<string,mixed> $d */
    private function createLead(array $d, Request $request): object
    {
        $db = $this->platform();

        return $db->transaction(function () use ($db, $d, $request) {
            $db->statement("SELECT pg_advisory_xact_lock(hashtext('plannio.leads.code'))");
            $n = (int) $db->selectOne("SELECT coalesce(max(substring(code from 3)::int), 0) + 1 AS n FROM leads WHERE code ~ '^L-[0-9]+$'")->n;
            $lead = $db->selectOne('INSERT INTO leads (code, kind, name, company, email, phone, brands_range, message, utm_source, utm_medium, utm_campaign, landing_page, marketing_opt_in, consent_at, consent_ip)
                VALUES (?,?,?,?,lower(?),?,?,?,?,?,?,?,?, now(), ?::inet) RETURNING id, code', ['L-'.str_pad((string) $n, 4, '0', STR_PAD_LEFT), $d['kind'], $d['name'], $d['company'] ?? null, $d['email'],
                $d['phone'] ?? null, $d['brands_range'] ?? null, $d['message'] ?? null, $d['utm_source'] ?? null, $d['utm_medium'] ?? null, $d['utm_campaign'] ?? null, $d['landing_page'] ?? null,
                ($d['marketing_opt_in'] ?? false) ? 'true' : 'false', $request->ip()]);
            $db->insert("INSERT INTO consent_log (subject_email, purpose, granted, text_shown, source, ip) VALUES (lower(?), 'privacy', true, ?, ?, ?::inet)",
                [$d['email'], 'Acepto la política de privacidad de Plannio.', 'formulario:'.$d['kind'], $request->ip()]);
            if ($d['marketing_opt_in'] ?? false) {
                $db->insert("INSERT INTO consent_log (subject_email, purpose, granted, text_shown, source, ip) VALUES (lower(?), 'newsletter', true, ?, ?, ?::inet)",
                    [$d['email'], 'Quiero recibir novedades de Plannio por correo.', 'formulario:'.$d['kind'], $request->ip()]);
            }
            $db->statement("INSERT INTO site_events_daily (day, kind, source, count) VALUES (current_date, 'form_started', ?, 1)
                ON CONFLICT (day, kind, path, source, campaign) DO UPDATE SET count = site_events_daily.count + 1", [$d['utm_source'] ?? 'direct']);
            CrmOutbox::push('lead.creado', ['codigo' => $lead->code, 'tipo' => $d['kind'], 'nombre' => $d['name'], 'empresa' => $d['company'] ?? null, 'correo' => mb_strtolower($d['email']),
                'telefono' => $d['phone'] ?? null, 'marcas' => $d['brands_range'] ?? null, 'utm' => array_filter(['source' => $d['utm_source'] ?? null, 'medium' => $d['utm_medium'] ?? null, 'campaign' => $d['utm_campaign'] ?? null])]);

            return $lead;
        });
    }

    /** MKT-02: horarios reales libres según asesores activos, bloqueos y citas existentes. */
    public function demoSlots(): JsonResponse
    {
        return response()->json(['data' => $this->slots(), 'timezone' => $this->platform()->selectOne('SELECT timezone FROM agenda_settings WHERE id = 1')->timezone ?? 'America/Lima']);
    }

    /** @return list<array{start:string,end:string,advisors:list<string>}> */
    private function slots(): array
    {
        $db = $this->platform();
        $s = $db->selectOne('SELECT * FROM agenda_settings WHERE id = 1');
        if ($s === null) {
            return [];
        }
        $rows = $db->select("
            WITH cfg AS (SELECT make_interval(mins => ?::int) AS dur, make_interval(mins => ?::int) AS buf, ?::text AS tz),
            days AS (SELECT generate_series(current_date, current_date + ?::int, interval '1 day')::date AS d),
            cand AS (
              SELECT a.id AS advisor_id, ((d.d + a.start_time + k.k * (cfg.dur + cfg.buf)) AT TIME ZONE cfg.tz) AS s, cfg.dur, cfg.buf
              FROM advisors a CROSS JOIN cfg CROSS JOIN days d
              CROSS JOIN LATERAL generate_series(0, floor(extract(epoch FROM (a.end_time - a.start_time - cfg.dur)) / extract(epoch FROM (cfg.dur + cfg.buf)))::int) AS k(k)
              WHERE a.is_active AND extract(dow FROM d.d)::smallint = ANY (a.weekdays)
            )
            SELECT c.s AS start_at, c.s + c.dur AS end_at, array_agg(c.advisor_id) AS advisors
            FROM cand c
            WHERE c.s >= now() + make_interval(hours => ?::int)
              AND NOT EXISTS (SELECT 1 FROM demo_bookings b WHERE b.advisor_id = c.advisor_id AND b.status <> 'cancelled' AND b.during && tstzrange(c.s - c.buf, c.s + c.dur + c.buf))
              AND NOT EXISTS (SELECT 1 FROM advisor_blocks k WHERE k.advisor_id = c.advisor_id AND k.during && tstzrange(c.s, c.s + c.dur))
            GROUP BY c.s, c.dur ORDER BY c.s LIMIT 400",
            [$s->duration_min, $s->buffer_min, $s->timezone, $s->max_days_ahead, $s->min_notice_hours]);

        return array_map(fn ($r) => ['start' => date(DATE_ATOM, strtotime($r->start_at)), 'end' => date(DATE_ATOM, strtotime($r->end_at)),
            'advisors' => array_values(array_filter(explode(',', trim($r->advisors, '{}'))))], $rows);
    }

    public function bookDemo(Request $request): JsonResponse
    {
        $d = $request->validate([
            'start' => ['required', 'date'], 'name' => ['required', 'string', 'min:2', 'max:80'], 'company' => ['nullable', 'string', 'max:120'],
            'email' => ['required', 'email:rfc'], 'phone' => ['nullable', 'string', 'max:20', 'regex:/^[0-9+ ()-]*$/'], 'brands_range' => ['nullable', 'in:1-3,4-10,11-25,26+'],
            'privacy' => ['accepted'], 'marketing_opt_in' => ['sometimes', 'boolean'], 'website' => ['prohibited'],
        ], ['privacy.accepted' => 'Debes aceptar la política de privacidad.', 'email.email' => 'Escribe un correo válido']);
        $start = strtotime($d['start']);
        $slot = collect($this->slots())->first(fn ($s) => strtotime($s['start']) === $start);
        abort_if($slot === null, 422, 'Ese horario ya no está disponible. Elige otro.');
        $db = $this->platform();
        $lead = $this->createLead(['kind' => 'demo'] + $d, $request);
        $token = Str::random(48);

        return $db->transaction(function () use ($db, $slot, $lead, $token, $d) {
            $db->statement("SELECT pg_advisory_xact_lock(hashtext('plannio.bookings.code'))");
            // Reparto por turnos entre los asesores libres en ese horario.
            $last = $db->selectOne('SELECT last_assigned_advisor FROM agenda_settings WHERE id = 1')->last_assigned_advisor;
            $advisors = $slot['advisors'];
            sort($advisors);
            $advisor = $advisors[0];
            foreach ($advisors as $a) {
                if ($last !== null && strcmp($a, $last) > 0) {
                    $advisor = $a;
                    break;
                }
            }
            $n = (int) $db->selectOne("SELECT coalesce(max(substring(code from 5)::int), 0) + 1 AS n FROM demo_bookings WHERE code ~ '^PLN-[0-9]+$'")->n;
            try {
                $b = $db->selectOne("INSERT INTO demo_bookings (code, lead_id, advisor_id, during, source, manage_token_hash) VALUES (?,?,?, tstzrange(?::timestamptz, ?::timestamptz), 'form', ?) RETURNING code",
                    ['PLN-'.str_pad((string) $n, 4, '0', STR_PAD_LEFT), $lead->id, $advisor, $slot['start'], $slot['end'], hash('sha256', $token)]);
            } catch (\Illuminate\Database\QueryException $e) {
                abort(422, 'Ese horario se acaba de ocupar. Elige otro.');
            }
            $db->update('UPDATE agenda_settings SET last_assigned_advisor = ? WHERE id = 1', [$advisor]);
            $db->statement("INSERT INTO site_events_daily (day, kind, count) VALUES (current_date, 'demo_booked', 1)
                ON CONFLICT (day, kind, path, source, campaign) DO UPDATE SET count = site_events_daily.count + 1");
            CrmOutbox::push('demo.agendada', ['codigo' => $b->code, 'lead' => $lead->code, 'correo' => mb_strtolower($d['email']), 'inicio' => $slot['start'], 'fin' => $slot['end']]);

            // Google Calendar/Meet es opcional (MKT-03) y requiere credenciales aprobadas: sin ellas no se promete enlace de reunión.
            return response()->json(['code' => $b->code, 'start' => $slot['start'], 'end' => $slot['end'], 'meeting_url' => null, 'manage_token' => $token], 201);
        });
    }

    /** WEB-15: Libro de Reclamaciones. Correlativo por año sin saltos (lo asigna la base) y plazo de 15 días hábiles. */
    public function complaint(Request $request): JsonResponse
    {
        $d = $request->validate([
            'kind' => ['required', 'in:reclamo,queja'], 'consumer_name' => ['required', 'string', 'min:3', 'max:120'],
            'doc_type' => ['required', 'in:DNI,CE,Pasaporte,RUC'], 'doc_number' => ['required', 'string', 'min:6', 'max:15', 'regex:/^[A-Za-z0-9]+$/'],
            'address' => ['required', 'string', 'min:5', 'max:200'], 'email' => ['required', 'email:rfc'], 'phone' => ['nullable', 'string', 'max:20'],
            'is_minor' => ['sometimes', 'boolean'], 'guardian_name' => ['required_if:is_minor,true', 'nullable', 'string', 'max:120'], 'guardian_doc' => ['required_if:is_minor,true', 'nullable', 'string', 'max:15'],
            'good_type' => ['required', 'in:producto,servicio'], 'good_desc' => ['required', 'string', 'min:3', 'max:300'], 'amount' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'detail' => ['required', 'string', 'min:10', 'max:4000'], 'request' => ['required', 'string', 'min:5', 'max:2000'], 'confirm' => ['accepted'], 'website' => ['prohibited'],
        ], ['confirm.accepted' => 'Confirma que los datos son correctos.', 'email.email' => 'Escribe un correo válido', 'guardian_name.required_if' => 'Indica los datos del padre, madre o tutor.', 'guardian_doc.required_if' => 'Indica el documento del padre, madre o tutor.']);
        $db = $this->platform();
        $due = $db->selectOne("SELECT d::date AS due FROM (SELECT d, row_number() OVER (ORDER BY d) AS n FROM generate_series(current_date + 1, current_date + 40, interval '1 day') d WHERE extract(isodow FROM d) < 6) x WHERE n = 15")->due;
        $row = $db->selectOne('INSERT INTO complaints (year, kind, consumer_name, doc_type, doc_number, address, email, phone, is_minor, guardian_name, guardian_doc, good_type, good_desc, amount, detail, request, due_on)
            VALUES (extract(year FROM now())::smallint,?,?,?,?,?,lower(?),?,?,?,?,?,?,?,?,?,?) RETURNING number, due_on, created_at',
            [$d['kind'], $d['consumer_name'], $d['doc_type'], $d['doc_number'], $d['address'], $d['email'], $d['phone'] ?? null, ($d['is_minor'] ?? false) ? 'true' : 'false',
                $d['guardian_name'] ?? null, $d['guardian_doc'] ?? null, $d['good_type'], $d['good_desc'], $d['amount'] ?? null, $d['detail'], $d['request'], $due]);

        return response()->json(['number' => $row->number, 'due_on' => $row->due_on, 'created_at' => $row->created_at], 201);
    }

    /** WEB-14: registro del consentimiento de cookies (anónimo). */
    public function cookies(Request $request): JsonResponse
    {
        $d = $request->validate(['anon_id' => ['required', 'uuid'], 'categories' => ['required', 'array'], 'categories.*' => ['in:necessary,measurement,advertising'], 'policy_version' => ['required', 'string', 'max:10']]);
        $cats = array_values(array_unique(array_merge(['necessary'], $d['categories'])));
        $this->platform()->insert('INSERT INTO cookie_consents (anon_id, categories, policy_version) VALUES (?, ?::text[], ?)', [$d['anon_id'], '{'.implode(',', $cats).'}', $d['policy_version']]);

        return response()->json(['ok' => true], 201);
    }

    /** MKT-06: alta al boletín con doble confirmación; queda «pendiente» hasta confirmar por correo. */
    public function subscribe(Request $request, \App\Messaging\MailProvider $mail): JsonResponse
    {
        $d = $request->validate(['email' => ['required', 'email:rfc'], 'consent' => ['accepted'], 'source' => ['nullable', 'in:pie,bloque,ventana de salida'], 'website' => ['prohibited']],
            ['consent.accepted' => 'Marca la casilla para recibir el boletín.', 'email.email' => 'Escribe un correo válido']);
        $db = $this->platform();
        $email = mb_strtolower($d['email']);
        $sub = $db->selectOne('INSERT INTO subscribers (email, source) VALUES (?, ?) ON CONFLICT (email) DO UPDATE SET updated_at = now() RETURNING id, status', [$email, $d['source'] ?? 'pie']);
        $db->insert("INSERT INTO consent_log (subject_email, purpose, granted, text_shown, source, ip) VALUES (?, 'newsletter', true, ?, ?, ?::inet)", [$email, 'Quiero recibir el boletín de Plannio.', $d['source'] ?? 'pie', $request->ip()]);
        $db->statement("INSERT INTO list_memberships (subscriber_id, list_id) SELECT ?, id FROM subscriber_lists WHERE key = 'novedades' ON CONFLICT DO NOTHING", [$sub->id]);
        if ($sub->status === 'pending') {
            $sig = hash_hmac('sha256', 'sub|'.$sub->id, (string) config('app.key'));
            $mail->send($email, 'Confirma tu suscripción a Plannio', "Confirma tu correo para recibir el boletín:\n".rtrim((string) config('plannio.urls.site'), '/')."/boletin/confirmar?id={$sub->id}&s=$sig\n\nSi no lo pediste, ignora este mensaje.");
        }

        // Misma respuesta exista o no el correo.
        return response()->json(['message' => 'Revisa tu correo para confirmar la suscripción.'], 201);
    }

    public function confirmSubscription(Request $request): JsonResponse
    {
        $d = $request->validate(['id' => ['required', 'uuid'], 's' => ['required', 'string']]);
        abort_unless(hash_equals(hash_hmac('sha256', 'sub|'.$d['id'], (string) config('app.key')), $d['s']), 422, 'El enlace no es válido.');
        $this->platform()->update("UPDATE subscribers SET status = 'active', confirmed_at = coalesce(confirmed_at, now()) WHERE id = ? AND status = 'pending'", [$d['id']]);

        return response()->json(['ok' => true]);
    }

    public function unsubscribe(Request $request): JsonResponse
    {
        $d = $request->validate(['id' => ['required', 'uuid'], 's' => ['required', 'string']]);
        abort_unless(hash_equals(hash_hmac('sha256', 'sub|'.$d['id'], (string) config('app.key')), $d['s']), 422, 'El enlace no es válido.');
        $db = $this->platform();
        $row = $db->selectOne("UPDATE subscribers SET status = 'unsubscribed' WHERE id = ? RETURNING email", [$d['id']]);
        if ($row) {
            $db->insert("INSERT INTO consent_log (subject_email, purpose, granted, text_shown, source, ip) VALUES (?, 'newsletter', false, 'Baja del boletín', 'enlace de baja', ?::inet)", [$row->email, $request->ip()]);
        }

        return response()->json(['ok' => true]);
    }

    /** CMS-10: contador propio de visitas, sin cookies ni datos personales. */
    public function pageview(Request $request): JsonResponse
    {
        $d = $request->validate(['path' => ['required', 'string', 'max:200', 'regex:#^/[A-Za-z0-9/_-]*$#'], 'source' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9._-]*$/'], 'campaign' => ['nullable', 'string', 'max:60', 'regex:/^[A-Za-z0-9._-]*$/'], 'unique' => ['sometimes', 'boolean']]);
        $u = ($d['unique'] ?? false) ? 1 : 0;
        $this->platform()->statement('INSERT INTO site_pageviews_daily (day, path, source, campaign, views, uniques) VALUES (current_date, ?, ?, ?, 1, ?)
            ON CONFLICT (day, path, source, campaign) DO UPDATE SET views = site_pageviews_daily.views + 1, uniques = site_pageviews_daily.uniques + EXCLUDED.uniques',
            [$d['path'], ($d['source'] ?? '') ?: 'direct', $d['campaign'] ?? '', $u]);

        return response()->json(['ok' => true]);
    }

    /**
     * CMS-12: chatbot. Responde SOLO con contenido aprobado (preguntas frecuentes publicadas y planes vigentes).
     * No genera texto libre: si no encuentra respuesta, lo dice y ofrece demostración o contacto. Nunca inventa precios ni funciones.
     */
    public function chat(Request $request): JsonResponse
    {
        $d = $request->validate(['message' => ['required', 'string', 'min:2', 'max:500']]);
        $db = $this->platform();
        $cfg = $db->selectOne('SELECT is_enabled, sources FROM chatbot_settings WHERE id = 1');
        abort_if($cfg === null || ! $cfg->is_enabled, 404, 'El asistente no está disponible.');
        $q = self::norm($d['message']);
        $words = array_values(array_filter(explode(' ', $q), fn ($w) => mb_strlen($w) > 3));
        $best = null;
        $score = 0;
        if (str_contains((string) $cfg->sources, 'faq')) {
            $faq = json_decode((string) ($db->selectOne("SELECT value FROM site_content WHERE key = 'faq'")->value ?? '[]'), true) ?: [];
            foreach ($faq as $f) {
                $hay = self::norm(($f['pregunta'] ?? '').' '.($f['respuesta'] ?? ''));
                $s = count(array_filter($words, fn ($w) => str_contains($hay, $w)));
                if ($s > $score) {
                    $score = $s;
                    $best = ['answer' => (string) ($f['respuesta'] ?? ''), 'source' => 'Preguntas frecuentes: '.($f['pregunta'] ?? '')];
                }
            }
        }
        if (str_contains((string) $cfg->sources, 'plans') && preg_match('/precio|plan|cuesta|costo|tarifa|soles/u', $q)) {
            $plans = $db->select('SELECT name, price_monthly, included_brands, max_users FROM plans WHERE is_active AND is_visible ORDER BY price_monthly');
            $txt = implode(' ', array_map(fn ($p) => "{$p->name}: S/ ".number_format((float) $p->price_monthly, 0).' al mes, '.$p->included_brands.' marcas, '.($p->max_users === null ? 'usuarios ilimitados' : $p->max_users.' usuarios').'.', $plans));
            $best = ['answer' => 'Estos son los planes vigentes. '.$txt.' Precios en soles, no incluyen IGV.', 'source' => 'Planes publicados'];
            $score = 99;
        }
        if ($best === null || $score < 1) {
            return response()->json(['answer' => 'No tengo esa respuesta en la información publicada. Puedo agendarte una demostración o puedes escribirnos por el formulario de contacto.', 'source' => null, 'handoff' => true]);
        }

        return response()->json($best + ['handoff' => false]);
    }

    /** PLA-03 (lado público): valida un cupón sin revelar sus límites. */
    public function coupon(Request $request): JsonResponse
    {
        $d = $request->validate(['code' => ['required', 'string', 'regex:/^[A-Za-z0-9]{4,20}$/']]);
        $c = $this->platform()->selectOne('SELECT code, percent_off, months FROM coupons WHERE code = upper(?) AND is_active AND valid_until >= current_date AND used_count < max_uses', [$d['code']]);
        abort_if($c === null, 422, 'El cupón no es válido o ya venció.');

        return response()->json($c);
    }

    private static function norm(string $s): string
    {
        $s = mb_strtolower($s);
        $s = strtr($s, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);

        return trim((string) preg_replace('/[^a-z0-9 ]+/', ' ', $s));
    }
}

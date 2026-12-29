<?php

namespace App\Http\Controllers\Agency;

use App\Http\Controllers\Controller;
use App\Support\Audit;
use App\Support\PlanLimits;
use App\Sync\Jobs\EvaluateAlertsJob;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** CFG-01/02/04, FAC-01, ONB-01, SEG-01 · Configuración, marca blanca, plan, bienvenida y auditoría. */
final class SettingsController extends Controller
{
    public function show(): JsonResponse
    {
        $this->need('agency.settings.manage');

        return response()->json(['agency' => DB::selectOne('SELECT * FROM current_tenant_profile()'),
            'branding' => DB::selectOne('SELECT display_name, primary_color, report_footer, custom_domain, domain_verified_at, sender_email, sender_verified_at FROM tenant_branding LIMIT 1'),
            'alert_rules' => DB::select("SELECT id, kind, threshold::float AS threshold, window_days, is_active FROM alert_rules WHERE brand_id IS NULL AND kind IN ('".implode("','", EvaluateAlertsJob::KINDS)."') ORDER BY kind")]);
    }

    public function update(Request $request): JsonResponse
    {
        $this->need('agency.settings.manage');
        $d = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:80'], 'legal_name' => ['nullable', 'string', 'max:160'],
            'tax_id' => ['nullable', 'regex:/^[0-9]{11}$/'], 'timezone' => ['nullable', 'timezone:all'],
        ], ['tax_id.regex' => 'El RUC debe tener 11 dígitos.']);
        DB::statement('SELECT tenant_update_profile(?,?,?,?)', [$d['name'], $d['legal_name'] ?? '', $d['tax_id'] ?? '', $d['timezone'] ?? '']);
        Audit::log('agency.updated', 'tenant', $this->access()->tenantId, null, $d);

        return response()->json(['ok' => true]);
    }

    public function branding(Request $request): JsonResponse
    {
        $this->need('agency.settings.manage');
        $d = $request->validate(['display_name' => ['required', 'string', 'min:2', 'max:60'], 'primary_color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'], 'report_footer' => ['nullable', 'string', 'max:300']]);
        DB::statement('INSERT INTO tenant_branding (tenant_id, display_name, primary_color, report_footer) VALUES (?,?,?,?)
            ON CONFLICT (tenant_id) DO UPDATE SET display_name = EXCLUDED.display_name, primary_color = EXCLUDED.primary_color, report_footer = EXCLUDED.report_footer',
            [$this->access()->tenantId, $d['display_name'], $d['primary_color'] ?? null, $d['report_footer'] ?? null]);
        Audit::log('agency.branding_updated', 'tenant', $this->access()->tenantId, null, $d);

        return response()->json(['ok' => true]);
    }

    public function alertRule(Request $request, string $rule): JsonResponse
    {
        $this->need('alerts.manage');
        $d = $request->validate(['threshold' => ['nullable', 'numeric', 'min:0', 'max:100000'], 'is_active' => ['required', 'boolean']]);
        $n = DB::update('UPDATE alert_rules SET threshold = ?, is_active = ? WHERE id = ?', [$d['threshold'] ?? null, $d['is_active'] ? 'true' : 'false', self::uuidOr404($rule)]);
        abort_if($n === 0, 404, 'No encontramos esta regla.');

        return response()->json(['ok' => true]);
    }

    /** Cierra una alerta: no vuelve a abrirse por el mismo motivo durante el periodo de la regla. */
    public function dismissAlert(string $alert): JsonResponse
    {
        $this->need('alerts.manage');
        $a = DB::selectOne('SELECT id, brand_id FROM alerts WHERE id = ? AND resolved_at IS NULL', [self::uuidOr404($alert)]);
        abort_if($a === null, 404, 'Esta alerta ya está cerrada.');
        $this->needBrand('alerts.manage', $a->brand_id);
        DB::update('UPDATE alerts SET resolved_at = now(), dismissed_by = ? WHERE id = ?', [$this->access()->membershipId, $a->id]);

        return response()->json(['ok' => true]);
    }

    /** FAC-01: plan actual y uso del mes. Los cobros y comprobantes dependen de decisiones abiertas (pasarela y OSE/PSE). */
    public function billing(): JsonResponse
    {
        $this->need('agency.settings.manage');
        $s = PlanLimits::subscription();

        return response()->json([
            'subscription' => $s,
            'usage' => [
                'brands' => (int) DB::selectOne("SELECT count(*) AS n FROM brands WHERE deleted_at IS NULL AND status <> 'archived'")->n,
                'users' => (int) DB::selectOne("SELECT count(*) AS n FROM tenant_people() WHERE audience = 'agency' AND status <> 'disabled'")->n,
                'ai_analyses' => (int) DB::selectOne("SELECT count(*) AS n FROM ai_analyses WHERE counts_to_quota AND status <> 'failed' AND created_at >= date_trunc('month', now())")->n,
            ],
            'plans' => DB::select('SELECT code, name, price_monthly, included_brands, extra_brand_price, max_users, includes_white_label FROM plans WHERE is_active ORDER BY price_monthly'),
            'invoices' => DB::select('SELECT id, doc_type, series, number, total, currency, status, issued_at FROM invoices ORDER BY issued_at DESC LIMIT 24'),
            'payments' => ['mode' => config('plannio.payments.mode'), 'blocked' => true,
                'note' => 'El pago se coordina con el equipo comercial de Plannio. Elige un plan y envía la solicitud: te contactan para el pago y el comprobante. Tu plan cambia cuando se confirma.'],
        ]);
    }

    /** Solicitud de cambio de plan o de marcas adicionales. No cobra ni cambia el plan: avisa al equipo comercial. */
    public function requestPlan(Request $request): JsonResponse
    {
        $this->need('agency.settings.manage');
        $d = $request->validate(['plan' => ['required', 'string', 'exists:plans,code'], 'extra_brands' => ['nullable', 'integer', 'between:0,100'], 'message' => ['nullable', 'string', 'max:500']]);
        $plan = DB::selectOne('SELECT name, price_monthly, extra_brand_price FROM plans WHERE code = ? AND is_active', [$d['plan']]);
        abort_if($plan === null, 422, 'Ese plan no está disponible.');
        $tenant = app('tenant');
        $extra = (int) ($d['extra_brands'] ?? 0);
        $lead = \App\Support\Leads::create(['kind' => 'contact', 'name' => $request->user()->name, 'company' => $tenant->name, 'email' => $request->user()->email,
            'message' => "Solicitud de plan: {$plan->name} (S/ {$plan->price_monthly} al mes)".($extra > 0 ? " y $extra marcas adicionales (S/ {$plan->extra_brand_price} cada una)" : '').'. '.($d['message'] ?? ''),
            'landing_page' => '/app/facturacion'], $request);
        Audit::log('billing.plan_requested', 'plan', null, null, ['plan' => $d['plan'], 'extra_brands' => $extra, 'code' => $lead->code]);

        return response()->json(['code' => $lead->code], 201);
    }

    public function onboarding(Request $request): JsonResponse
    {
        $this->need('agency.settings.manage');
        $d = $request->validate(['step' => ['required', 'integer', 'between:1,5']]);
        DB::statement('SELECT tenant_set_onboarding(?::smallint)', [$d['step']]);

        return response()->json(['ok' => true]);
    }

    public function audit(Request $request): JsonResponse
    {
        $this->need('audit.view');

        return response()->json(['data' => DB::select('SELECT ae.id, ae.action, ae.subject_type, ae.subject_id, ae.occurred_at, p.name AS actor
            FROM audit_events ae LEFT JOIN tenant_people() p ON p.membership_id = ae.actor_id ORDER BY ae.occurred_at DESC LIMIT 200')]);
    }
}

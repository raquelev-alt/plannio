<?php

namespace App\Http\Controllers\Agency;

use App\Http\Controllers\Controller;
use App\Integrations\ConnectorRegistry;
use App\Integrations\Contracts\AdsConnector;
use App\Integrations\Data\OAuthTokens;
use App\Integrations\IntegrationSettings;
use App\Support\Audit;
use App\Support\DataOrigin;
use App\Support\TenantContext;
use App\Support\TokenVault;
use App\Sync\Jobs\SyncAccountJob;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** ADS-01..03 · Campañas de Meta Ads y Google Ads: lectura, creación en pausa, activar, pausar y presupuesto. Todo cambio pasa por la API oficial. */
final class AdsController extends Controller
{
    private const PLATFORMS = ['meta_ads', 'google_ads'];

    public function __construct(private readonly ConnectorRegistry $registry, private readonly TokenVault $vault, private readonly IntegrationSettings $integrations) {}

    public function index(Request $request, string $platform): JsonResponse
    {
        abort_unless(in_array($platform, self::PLATFORMS, true), 404, 'Plataforma desconocida.');
        $this->need('ads.view');
        $q = $request->validate(['brand_id' => ['nullable', 'uuid'], 'days' => ['nullable', 'in:7,14,30,90']]);
        $days = (int) ($q['days'] ?? 30);
        [$where, $args] = $this->access()->brandFilter('aa.brand_id');
        if (! empty($q['brand_id'])) {
            $this->needBrand('ads.view', $q['brand_id']);
            [$where, $args] = ['aa.brand_id = ?', [$q['brand_id']]];
        }
        $base = 'FROM ad_accounts aa JOIN social_accounts sa ON sa.id = aa.social_account_id AND sa.deleted_at IS NULL AND sa.platform_code = ? JOIN brands b ON b.id = aa.brand_id AND b.deleted_at IS NULL';
        $accounts = DB::select('SELECT aa.id, aa.brand_id, b.name AS brand_name, aa.name, aa.currency, sa.id AS social_account_id, sa.handle, sa.status, sa.last_synced_at, sa.last_error, '.DataOrigin::SAMPLE." AS is_sample, cr.scopes
            $base LEFT JOIN account_credentials cr ON cr.social_account_id = sa.id WHERE $where ORDER BY b.name, aa.name", [$platform, ...$args]);
        $plan = $this->planOperates();
        foreach ($accounts as $a) {
            $a->missing = $a->is_sample ? [] : IntegrationSettings::missing($platform, TokenVault::scopes($a->scopes));
            $a->can_operate = $plan && ! $a->is_sample && array_filter($a->missing, fn ($m) => $m['kind'] === 'publish') === [] && $this->access()->canBrand('ads.operate', $a->brand_id, 'work');
            unset($a->scopes);
        }
        $campaigns = DB::select("SELECT c.id, c.ad_account_id, aa.brand_id, b.name AS brand_name, c.name, c.objective, c.status, c.daily_budget::float AS daily_budget, c.lifetime_budget::float AS lifetime_budget, c.currency, c.start_on, c.end_on, c.synced_at,
              coalesce(m.spend, 0)::float AS spend, coalesce(m.impressions, 0)::bigint AS impressions, coalesce(m.clicks, 0)::bigint AS clicks, m.conversions::float AS conversions, m.value::float AS conversion_value
            $base JOIN ad_campaigns c ON c.ad_account_id = aa.id LEFT JOIN LATERAL (SELECT sum(spend) AS spend, sum(impressions) AS impressions, sum(clicks) AS clicks, sum(coalesce(conversions, results)) AS conversions, sum(conversion_value) AS value
                FROM ad_metrics_daily x WHERE x.ad_campaign_id = c.id AND x.level = 'campaign' AND x.metric_on > current_date - ?::int) m ON true
            WHERE $where ORDER BY m.spend DESC NULLS LAST, c.name", [$platform, $days, ...$args]);
        // Por moneda: sumar soles con dólares no significa nada.
        $totals = DB::select("SELECT x.currency, sum(x.spend)::float AS spend, sum(x.impressions)::bigint AS impressions, sum(x.clicks)::bigint AS clicks, sum(coalesce(x.conversions, x.results))::float AS conversions
            $base JOIN ad_campaigns c ON c.ad_account_id = aa.id JOIN ad_metrics_daily x ON x.ad_campaign_id = c.id AND x.level = 'campaign' WHERE $where AND x.metric_on > current_date - ?::int GROUP BY x.currency ORDER BY 2 DESC", [$platform, ...$args, $days]);
        $series = DB::select("SELECT x.metric_on AS day, x.currency, sum(x.spend)::float AS spend, sum(x.clicks)::bigint AS clicks $base JOIN ad_campaigns c ON c.ad_account_id = aa.id JOIN ad_metrics_daily x ON x.ad_campaign_id = c.id AND x.level = 'campaign'
            WHERE $where AND x.metric_on > current_date - ?::int GROUP BY 1, 2 ORDER BY 1", [$platform, ...$args, $days]);
        $c = $this->registry->forcesFake() ? null : $this->registry->for($platform, $this->integrations->for($platform));

        return response()->json(['days' => $days, 'accounts' => $accounts, 'campaigns' => $campaigns, 'totals' => $totals, 'series' => $series, 'objectives' => $c instanceof AdsConnector ? $c->objectives() : [], 'plan_operates' => $plan,
            'configured' => $this->registry->isLive($platform, $this->integrations->for($platform)), 'demo_data' => array_filter($accounts, fn ($a) => $a->is_sample) !== [],
            'actions' => DB::select("SELECT x.id, x.action, x.outcome, x.error, x.payload->>'name' AS campaign, x.acted_at, p.name AS author $base JOIN ad_actions x ON x.ad_account_id = aa.id LEFT JOIN tenant_people() p ON p.membership_id = x.membership_id WHERE $where ORDER BY x.acted_at DESC LIMIT 10", [$platform, ...$args])]);
    }

    public function sync(string $account): JsonResponse
    {
        $a = $this->account($account, 'ads.view', 'view');
        $tenant = $this->access()->tenantId;
        TenantContext::afterCommitting(fn () => SyncAccountJob::dispatch($tenant, $a->social_account_id, true)->onQueue('sync'));

        return response()->json(['ok' => true, 'message' => 'Estamos pidiendo las campañas a la plataforma. Puede tardar unos minutos.']);
    }

    /** Crea la campaña siempre en pausa: nunca empieza a gastar sola. */
    public function store(Request $request, string $account): JsonResponse
    {
        $a = $this->account($account);
        $c = $this->connector($a);
        $d = $request->validate(['name' => ['required', 'string', 'min:3', 'max:200'], 'objective' => ['required', 'in:'.implode(',', array_keys($c->objectives()))], 'daily_budget' => ['required', 'numeric', 'between:1,1000000']],
            ['name.required' => 'Ponle un nombre a la campaña.', 'daily_budget.between' => 'El presupuesto diario debe ser mayor que 0.']);
        $data = ['name' => $d['name'], 'objective' => $d['objective'], 'daily_budget' => round((float) $d['daily_budget'], 2)];

        return $this->act($a, 'create_ad', null, $data, function (OAuthTokens $t, array $meta) use ($c, $a, $data) {
            $id = $c->createCampaign($t, $a->external_id, $data, $meta);
            DB::insert("INSERT INTO ad_campaigns (tenant_id, ad_account_id, external_id, name, objective, status, daily_budget, currency) VALUES (?,?,?,?,?,'PAUSED',?,?) ON CONFLICT (tenant_id, ad_account_id, external_id) DO NOTHING",
                [$this->access()->tenantId, $a->id, $id, $data['name'], $data['objective'], $data['daily_budget'], $a->currency]);

            return 'Campaña creada en pausa. Completa sus anuncios y públicos en la plataforma antes de activarla.';
        }, 201);
    }

    public function update(Request $request, string $campaign): JsonResponse
    {
        $x = DB::selectOne('SELECT id, ad_account_id, external_id, name, status, daily_budget FROM ad_campaigns WHERE id = ?', [self::uuidOr404($campaign)]);
        abort_if($x === null, 404, 'No encontramos esta campaña.');
        $a = $this->account($x->ad_account_id);
        $c = $this->connector($a);
        $d = $request->validate(['active' => ['required_without:daily_budget', 'boolean'], 'daily_budget' => ['required_without:active', 'numeric', 'between:1,1000000']], ['daily_budget.between' => 'El presupuesto diario debe ser mayor que 0.']);
        if (isset($d['daily_budget'])) {
            abort_if($x->daily_budget === null, 422, 'Esta campaña define su presupuesto en los conjuntos de anuncios. Cámbialo en la plataforma.');
            $amount = round((float) $d['daily_budget'], 2);

            return $this->act($a, 'change_budget', $x->external_id, ['name' => $x->name, 'from' => (float) $x->daily_budget, 'to' => $amount], function (OAuthTokens $t, array $meta) use ($c, $a, $x, $amount) {
                $c->setDailyBudget($t, $a->external_id, $x->external_id, $amount, $meta);
                DB::update('UPDATE ad_campaigns SET daily_budget = ? WHERE id = ?', [$amount, $x->id]);

                return 'Presupuesto actualizado en la plataforma.';
            });
        }
        $active = (bool) $d['active'];

        return $this->act($a, $active ? 'activate' : 'pause', $x->external_id, ['name' => $x->name], function (OAuthTokens $t, array $meta) use ($c, $a, $x, $active) {
            $c->setCampaignStatus($t, $a->external_id, $x->external_id, $active, $meta);
            DB::update('UPDATE ad_campaigns SET status = ? WHERE id = ?', [$active ? ($a->platform_code === 'google_ads' ? 'ENABLED' : 'ACTIVE') : 'PAUSED', $x->id]);

            return $active ? 'Campaña activada en la plataforma. Desde ahora puede gastar presupuesto.' : 'Campaña en pausa en la plataforma.';
        });
    }

    private function planOperates(): bool
    {
        return (bool) (DB::selectOne('SELECT includes_ads_operation AS x FROM current_subscription()')->x ?? false);
    }

    private function account(string $id, string $permission = 'ads.operate', string $level = 'work'): object
    {
        $a = DB::selectOne('SELECT aa.id, aa.brand_id, aa.external_id, aa.currency, aa.social_account_id, sa.platform_code, sa.meta, sa.display_name, '.DataOrigin::SAMPLE.' AS is_sample FROM ad_accounts aa JOIN social_accounts sa ON sa.id = aa.social_account_id AND sa.deleted_at IS NULL WHERE aa.id = ?', [self::uuidOr404($id)]);
        abort_if($a === null, 404, 'No encontramos esta cuenta publicitaria.');
        $this->needBrand($permission, $a->brand_id, $level);
        abort_if($a->is_sample, 422, "«{$a->display_name}» es una cuenta de ejemplo. Conecta la cuenta publicitaria real para operarla.");
        abort_if($permission === 'ads.operate' && ! $this->planOperates(), 422, 'Tu plan permite ver las campañas, pero no operarlas. Cambia de plan en Plan y facturación.');

        return $a;
    }

    private function connector(object $a): AdsConnector
    {
        $c = $this->registry->for($a->platform_code, $this->integrations->for($a->platform_code));
        abort_unless($c instanceof AdsConnector, 422, 'Esta plataforma no permite operar campañas.');

        return $c;
    }

    /**
     * Ejecuta el cambio en la plataforma y deja constancia, también cuando falla.
     *
     * @param  array<string,mixed>  $payload
     * @param  Closure(OAuthTokens,array<string,mixed>):string  $do
     */
    private function act(object $a, string $action, ?string $external, array $payload, Closure $do, int $status = 200): JsonResponse
    {
        $error = null;
        $message = '';
        try {
            $connector = $this->registry->for($a->platform_code, $this->integrations->for($a->platform_code));
            $message = $do($this->vault->freshTokens($a->social_account_id, $this->access()->tenantId, $connector), ['currency' => trim($a->currency)] + (json_decode($a->meta ?? '{}', true) ?: []));
        } catch (\RuntimeException $e) {
            $error = $e->getMessage();
        }
        DB::insert("INSERT INTO ad_actions (tenant_id, ad_account_id, membership_id, action, subject_type, subject_external_id, payload, outcome, error) VALUES (?,?,?,?,'campaign',?,?::jsonb,?,?)",
            [$this->access()->tenantId, $a->id, $this->access()->membershipId, $action, $external, json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), $error === null ? 'success' : 'error', $error === null ? null : mb_substr($error, 0, 500)]);
        Audit::log("ads.$action", 'ad_account', $a->id, null, $payload + ['ok' => $error === null]);

        return $error === null ? response()->json(['ok' => true, 'message' => $message], $status) : response()->json(['message' => $error, 'code' => 'platform_error'], 422);
    }
}

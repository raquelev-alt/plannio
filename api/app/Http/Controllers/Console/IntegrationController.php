<?php

namespace App\Http\Controllers\Console;

use App\Ai\AiSettings;
use App\Http\Controllers\Controller;
use App\Integrations\ConnectorRegistry;
use App\Integrations\IntegrationSettings;
use App\Integrations\Requirements;
use App\Support\TokenVault;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** OPE-03 · Credenciales de cada proveedor. Los secretos entran cifrados y nunca vuelven a salir: solo se informa si existen. */
final class IntegrationController extends Controller
{
    public function __construct(private readonly IntegrationSettings $integrations, private readonly ConnectorRegistry $registry, private readonly TokenVault $vault, private readonly AiSettings $ai) {}

    public function index(): JsonResponse
    {
        $db = $this->platform();
        $rows = array_column($db->select('SELECT i.platform_code, p.name, i.is_enabled, i.client_id, i.redirect_uri, i.access_status, i.project_daily_publish_limit, i.account_daily_publish_limit, i.api_version_review_on,
              i.last_verified_at, i.last_verify_ok, i.last_verify_detail, (SELECT count(*) FROM social_accounts sa JOIN account_credentials ac ON ac.social_account_id = sa.id
                WHERE sa.platform_code = i.platform_code AND sa.deleted_at IS NULL AND NOT (\'fake\' = ANY (ac.scopes))) AS accounts
            FROM platform_integrations i JOIN platforms p ON p.code = i.platform_code'), null, 'platform_code');
        $groups = [];
        foreach (IntegrationSettings::GROUPS as $g => $platforms) {
            $s = $this->integrations->for($platforms[0], $db);
            $networks = [];
            foreach ($platforms as $p) {
                $r = $rows[$p] ?? null;
                if ($r === null) {
                    continue;
                }
                $networks[] = ['platform' => $p, 'name' => $r->name, 'is_enabled' => $r->is_enabled, 'access_status' => $r->access_status, 'accounts' => (int) $r->accounts,
                    'project_daily_publish_limit' => $r->project_daily_publish_limit, 'account_daily_publish_limit' => $r->account_daily_publish_limit,
                    'permissions' => array_map(fn ($scope, $d) => ['scope' => $scope, 'label' => $d[0], 'kind' => $d[1]], array_keys(IntegrationSettings::PERMISSIONS[$p]), IntegrationSettings::PERMISSIONS[$p])];
            }
            $first = $rows[$platforms[0]] ?? null;
            $groups[] = ['group' => $g, 'networks' => $networks, 'configured' => $this->registry->isLive($platforms[0], $s), 'source' => $s['source'], 'client_id' => $s['client_id'], 'has_secret' => ! empty($s['client_secret']),
                'api_version' => $s['api_version'], 'redirect_uri' => $s['redirect_uri'], 'default_redirect_uri' => IntegrationSettings::redirectUri($g), 'extra_settings' => $s['extra_settings'],
                'last_verified_at' => $first?->last_verified_at, 'last_verify_ok' => $first?->last_verify_ok, 'last_verify_detail' => $first?->last_verify_detail] + Requirements::for($g);
        }

        return response()->json(['groups' => $groups, 'ai' => $this->ai->overview($db), 'media_public_url' => config('plannio.urls.media'), 'demo' => $this->registry->forcesFake()]);
    }

    /** Guarda la aplicación del proveedor en todas sus redes. */
    public function update(Request $request, string $group): JsonResponse
    {
        abort_unless(isset(IntegrationSettings::GROUPS[$group]), 404, 'No encontramos este proveedor.');
        $d = $request->validate(['client_id' => ['nullable', 'string', 'max:200'], 'client_secret' => ['nullable', 'string', 'max:500'], 'api_version' => ['nullable', 'string', 'max:20', 'regex:/^[A-Za-z0-9.]+$/'],
            'redirect_uri' => ['nullable', 'url:http,https', 'max:300'], 'login_customer_id' => ['nullable', 'string', 'regex:/^[\d-]{10,12}$/'],
            'networks' => ['sometimes', 'array'], 'networks.*.platform' => ['required', 'in:'.implode(',', IntegrationSettings::GROUPS[$group])], 'networks.*.is_enabled' => ['required', 'boolean'],
            'networks.*.access_status' => ['required', 'in:not_requested,testing,in_review,approved,restricted']], ['login_customer_id.regex' => 'El identificador de la cuenta administradora tiene 10 dígitos.', 'api_version.regex' => 'La versión solo lleva letras, números y puntos.']);
        $db = $this->platform();
        $db->transaction(function () use ($db, $group, $d, $request) {
            foreach (IntegrationSettings::GROUPS[$group] as $p) {
                $db->update('UPDATE platform_integrations SET client_id = ?, api_version = ?, redirect_uri = ?, use_fake_connector = false, last_verified_at = NULL, last_verify_ok = NULL, last_verify_detail = NULL, updated_by = ? WHERE platform_code = ?',
                    [trim((string) ($d['client_id'] ?? '')) ?: null, $d['api_version'] ?? null, $d['redirect_uri'] ?? null, $request->user()->id, $p]);
                if (! empty($d['client_secret'])) {
                    $db->update("UPDATE platform_integrations SET client_secret_enc = decode(?, 'base64') WHERE platform_code = ?", [base64_encode($this->vault->encrypt(trim($d['client_secret']))), $p]);
                }
            }
            if ($group === 'google') {
                $db->update("UPDATE platform_integrations SET extra_settings = COALESCE(extra_settings, '{}'::jsonb) || ?::jsonb WHERE platform_code = 'google_ads'",
                    [json_encode(['login_customer_id' => str_replace('-', '', (string) ($d['login_customer_id'] ?? '')) ?: null])]);
            }
            foreach ($d['networks'] ?? [] as $n) {
                $db->update('UPDATE platform_integrations SET is_enabled = ?, access_status = ? WHERE platform_code = ?', [$n['is_enabled'] ? 'true' : 'false', $n['access_status'], $n['platform']]);
            }
        });
        $this->staff()->audit('integration.updated', 'platform_integration', $group, null, ['secret_changed' => ! empty($d['client_secret'])] + array_diff_key($d, ['client_secret' => 1]));

        return response()->json(['ok' => true]);
    }

    /** Consulta a la propia red si reconoce la aplicación. */
    public function verify(string $group): JsonResponse
    {
        abort_unless(isset(IntegrationSettings::GROUPS[$group]), 404, 'No encontramos este proveedor.');
        $db = $this->platform();
        $first = IntegrationSettings::GROUPS[$group][0];
        try {
            $r = $this->registry->for($first, $this->integrations->for($first, $db))->verifyCredentials();
        } catch (\Illuminate\Http\Client\ConnectionException) {
            $r = ['ok' => false, 'detail' => 'No pudimos conectar con el proveedor desde este servidor. Revisa la salida a Internet.'];
        } catch (\Throwable $e) {
            $r = ['ok' => false, 'detail' => $e->getMessage()];
        }
        foreach (IntegrationSettings::GROUPS[$group] as $p) {
            $db->update('UPDATE platform_integrations SET last_verified_at = now(), last_verify_ok = ?, last_verify_detail = ? WHERE platform_code = ?', [$r['ok'] ? 'true' : 'false', mb_substr($r['detail'], 0, 500), $p]);
        }
        $this->staff()->audit('integration.verified', 'platform_integration', $group, null, ['ok' => $r['ok']]);

        return response()->json($r);
    }

    public function updateAi(Request $request, string $provider): JsonResponse
    {
        abort_unless(in_array($provider, AiSettings::PROVIDERS, true), 404, 'Proveedor de IA desconocido.');
        $d = $request->validate(['api_key' => ['nullable', 'string', 'min:20', 'max:300'], 'model' => ['nullable', 'string', 'max:80', 'regex:/^[A-Za-z0-9._:-]+$/'], 'timeout_seconds' => ['nullable', 'integer', 'between:10,600'], 'is_active' => ['required', 'boolean']],
            ['api_key.min' => 'Esa clave parece incompleta. Cópiala de nuevo.', 'model.regex' => 'El nombre del modelo no lleva espacios.']);
        $this->ai->save($this->platform(), $provider, $d, $request->user()->id);
        $this->staff()->audit('ai_provider.updated', 'ai_provider', $provider, null, ['key_changed' => ! empty($d['api_key'])] + array_diff_key($d, ['api_key' => 1]));

        return response()->json(['ok' => true]);
    }

    public function verifyAi(string $provider): JsonResponse
    {
        abort_unless(in_array($provider, AiSettings::PROVIDERS, true), 404, 'Proveedor de IA desconocido.');
        $r = $this->ai->verify($this->platform(), $provider);
        $this->staff()->audit('ai_provider.verified', 'ai_provider', $provider, null, ['ok' => $r['ok']]);

        return response()->json($r);
    }
}

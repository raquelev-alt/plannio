<?php

namespace App\Http\Controllers\Site;

use App\Connections\OAuthFlow;
use App\Http\Controllers\Controller;
use App\Integrations\ConnectorRegistry;
use App\Integrations\IntegrationSettings;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** CON-02 · El cliente conecta sus propias cuentas desde un enlace seguro, sin usuario ni contraseña en Plannio. */
final class PublicConnectController extends Controller
{
    public function __construct(private readonly OAuthFlow $flow) {}

    public function show(string $token, ConnectorRegistry $registry, IntegrationSettings $integrations): JsonResponse
    {
        $r = $this->find($token);

        return TenantContext::run($r->tenant_id, function () use ($r, $registry, $integrations) {
            $names = array_column(DB::select('SELECT code, name FROM platforms'), 'name', 'code');
            $connected = DB::select('SELECT platform_code, display_name FROM social_accounts WHERE brand_id = ? AND deleted_at IS NULL AND connected_at > (SELECT created_at FROM connection_requests WHERE id = ?)', [$r->brand_id, $r->id]);

            return response()->json(['agency' => $r->tenant_name, 'brand' => $r->brand_name, 'expires_at' => $r->expires_at, 'connected' => $connected,
                'networks' => array_map(fn ($p) => ['platform' => $p, 'name' => $names[$p] ?? $p, 'group' => IntegrationSettings::groupOf($p), 'configured' => $registry->isLive($p, $integrations->for($p)),
                    'permissions' => array_values(array_map(fn ($d) => ['label' => $d[0], 'kind' => $d[1]], IntegrationSettings::PERMISSIONS[$p] ?? []))], $r->platforms)]);
        });
    }

    public function start(Request $request, string $token): JsonResponse
    {
        $r = $this->find($token);
        $d = $request->validate(['platform' => ['required', 'string', 'in:'.implode(',', $r->platforms)]]);

        try {
            return TenantContext::run($r->tenant_id, fn () => response()->json($this->flow->start($r->tenant_id, $r->brand_id, $r->requested_by, 'link:'.$r->id, (string) IntegrationSettings::groupOf($d['platform']), [$d['platform']])));
        } catch (\RuntimeException $e) {
            return response()->json(['message' => 'La agencia todavía no terminó de configurar esta red. Avísale para que la active.', 'code' => 'not_configured'], 422);
        }
    }

    public function complete(Request $request, string $token): JsonResponse
    {
        $r = $this->find($token);
        $d = $request->validate(['state' => ['required', 'string', 'size:40'], 'code' => ['required', 'string', 'max:4000']], ['state.*' => 'Este intento de conexión no es válido o ya venció. Vuelve a empezar desde Plannio.', 'code.*' => 'La red no entregó la autorización. Vuelve a intentarlo.']);
        $ctx = $this->flow->claim($d['state'], 'link:'.$r->id);

        try {
            return TenantContext::run($r->tenant_id, fn () => response()->json($this->flow->exchange($ctx, $d['code'])));
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => 'authorization_failed'], 422);
        }
    }

    public function select(Request $request, string $token): JsonResponse
    {
        $r = $this->find($token);
        $d = $request->validate(['pending' => ['required', 'string', 'size:40'], 'accounts' => ['required', 'array', 'min:1', 'max:100'], 'accounts.*' => ['string', 'max:300']]);

        return TenantContext::run($r->tenant_id, function () use ($r, $d) {
            $out = $this->flow->save($d['pending'], 'link:'.$r->id, $d['accounts']);
            DB::update('UPDATE connection_requests SET completed_at = COALESCE(completed_at, now()) WHERE id = ?', [$r->id]);

            return response()->json(['connected' => $out['connected']], 201);
        });
    }

    private function find(string $token): object
    {
        $r = preg_match('/^[A-Za-z0-9]{48}$/', $token) ? DB::selectOne('SELECT * FROM connection_request_by_hash(?)', [hash('sha256', $token)]) : null;
        abort_if($r === null, 404, 'Este enlace no es válido. Pide uno nuevo a tu agencia.');
        abort_if(strtotime($r->expires_at) < time(), 410, 'Este enlace venció. Pide uno nuevo a tu agencia.');
        $r->platforms = explode(',', trim($r->platform_codes, '{}'));

        return $r;
    }
}

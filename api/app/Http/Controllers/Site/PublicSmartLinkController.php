<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/** Enlace público /l/<dirección>: muestra los botones o redirige, y cuenta visitas y clics sin guardar la IP. */
final class PublicSmartLinkController extends Controller
{
    private const BOTS = '/bot|crawl|spider|slurp|facebookexternalhit|whatsapp|telegram|preview|curl|wget|python|headless|monitor/i';

    public function show(string $slug): JsonResponse
    {
        $s = $this->find($slug);

        return response()->json(['title' => $s->title, 'description' => $s->description, 'mode' => $s->mode, 'brand' => $s->brand_name, 'color' => $s->brand_color,
            'buttons' => array_map(fn ($b) => ['id' => $b->id, 'label' => $b->label, 'kind' => explode(':', $b->url)[0]], $this->buttons($s))]);
    }

    public function view(Request $request, string $slug): Response
    {
        $this->record($request, $this->find($slug), 'view', null);

        return response()->noContent();
    }

    public function go(Request $request, string $slug, ?string $button = null): RedirectResponse
    {
        $s = $this->find($slug);
        $buttons = $this->buttons($s);
        $b = $button === null ? ($buttons[0] ?? null) : (array_values(array_filter($buttons, fn ($x) => $x->id === $button))[0] ?? null);
        abort_if($b === null, 404, 'Este enlace ya no está disponible.');
        $this->record($request, $s, 'click', $b->id);
        $url = $b->url;
        if ((json_decode($s->theme, true)['utm'] ?? false) && str_starts_with($url, 'https://') && ! str_contains($url, 'utm_')) {
            [$base, $hash] = array_pad(explode('#', $url, 2), 2, null);
            $url = $base.(str_contains($base, '?') ? '&' : '?').http_build_query(['utm_source' => 'plannio', 'utm_medium' => 'smartlink', 'utm_campaign' => $s->slug]).($hash === null ? '' : "#$hash");
        }

        return redirect()->away($url, 302, ['Cache-Control' => 'no-store', 'Referrer-Policy' => 'strict-origin-when-cross-origin']);
    }

    private function find(string $slug): object
    {
        $s = preg_match('/^[a-z0-9-]{3,40}$/', $slug) ? $this->platform()->selectOne("SELECT s.id, s.tenant_id, s.slug, s.title, s.description, s.mode, s.theme, b.name AS brand_name, b.color AS brand_color FROM smartlinks s JOIN brands b ON b.id = s.brand_id JOIN tenants t ON t.id = s.tenant_id
            WHERE s.slug = ? AND s.status = 'published' AND s.deleted_at IS NULL AND b.deleted_at IS NULL AND b.status = 'active' AND t.status NOT IN ('suspended','cancelled')", [$slug]) : null;
        abort_if($s === null, 404, 'Este enlace ya no está disponible.');

        return $s;
    }

    /** @return list<object> */
    private function buttons(object $s): array
    {
        return $this->platform()->select('SELECT id, label, url FROM smartlink_buttons WHERE smartlink_id = ? AND archived_at IS NULL ORDER BY position', [$s->id]);
    }

    private function record(Request $request, object $s, string $kind, ?string $button): void
    {
        $agent = (string) $request->userAgent();
        if ($agent === '' || preg_match(self::BOTS, $agent)) {
            return;
        }
        $ref = parse_url((string) ($request->input('ref') ?: $request->headers->get('referer')), PHP_URL_HOST);
        $own = array_map(fn ($u) => parse_url((string) $u, PHP_URL_HOST), [config('plannio.urls.app'), config('plannio.urls.site'), config('plannio.urls.smartlinks')]);
        // Huella que cambia cada día: distingue visitantes sin permitir seguirlos ni recuperar su IP.
        $visitor = substr(hash_hmac('sha256', now()->toDateString().'|'.$request->ip().'|'.$agent, (string) config('app.key')), 0, 32);
        TenantContext::run($s->tenant_id, fn () => DB::insert('INSERT INTO smartlink_events (tenant_id, smartlink_id, button_id, kind, referrer, visitor_hash) VALUES (?,?,?,?,?,?)',
            [$s->tenant_id, $s->id, $button, $kind, is_string($ref) && ! in_array($ref, $own, true) ? mb_substr($ref, 0, 200) : null, $visitor]));
    }
}

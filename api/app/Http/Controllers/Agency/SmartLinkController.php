<?php

namespace App\Http\Controllers\Agency;

use App\Http\Controllers\Controller;
use App\Support\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** CRE-03/04 · Enlaces públicos por marca, con clics reales. */
final class SmartLinkController extends Controller
{
    private function open(): void
    {
        $this->need('brands.view');
        abort_if($this->access()->isClient(), 403, 'No tienes permiso para esta sección.');
    }

    public function index(Request $request): JsonResponse
    {
        $this->open();
        $q = $request->validate(['brand_id' => ['nullable', 'uuid'], 'days' => ['nullable', 'in:7,14,30,90']]);
        [$where, $args] = $this->access()->brandFilter('s.brand_id');
        if (! empty($q['brand_id'])) {
            $where .= ' AND s.brand_id = ?';
            $args[] = $q['brand_id'];
        }
        $days = (int) ($q['days'] ?? 30);
        $rows = DB::select("SELECT s.id, s.brand_id, b.name AS brand_name, b.color AS brand_color, s.slug, s.title, s.description, s.mode, s.status, s.campaign_id, cp.name AS campaign_name, s.created_at,
              (SELECT count(*) FROM smartlink_buttons x WHERE x.smartlink_id = s.id AND x.archived_at IS NULL)::int AS buttons,
              (SELECT x.url FROM smartlink_buttons x WHERE x.smartlink_id = s.id AND x.archived_at IS NULL ORDER BY x.position LIMIT 1) AS first_url,
              count(e.id) FILTER (WHERE e.kind = 'view')::int AS views, count(e.id) FILTER (WHERE e.kind = 'click')::int AS clicks, count(DISTINCT e.visitor_hash)::int AS visitors
            FROM smartlinks s JOIN brands b ON b.id = s.brand_id LEFT JOIN campaigns cp ON cp.id = s.campaign_id
              LEFT JOIN smartlink_events e ON e.smartlink_id = s.id AND e.occurred_at >= now() - make_interval(days => ?::int)
            WHERE s.deleted_at IS NULL AND b.deleted_at IS NULL AND $where GROUP BY s.id, b.name, b.color, cp.name ORDER BY s.created_at DESC", [$days, ...$args]);

        return response()->json(['data' => $rows, 'base_url' => config('plannio.urls.smartlinks'), 'days' => $days]);
    }

    public function show(Request $request, string $link): JsonResponse
    {
        $this->open();
        $s = $this->find($link);
        $days = (int) ($request->validate(['days' => ['nullable', 'in:7,14,30,90']])['days'] ?? 30);
        $s->theme = json_decode($s->theme);
        $s->items = DB::select("SELECT x.id, x.label, x.url, x.position, x.archived_at IS NOT NULL AS archived, count(e.id)::int AS clicks FROM smartlink_buttons x
              LEFT JOIN smartlink_events e ON e.button_id = x.id AND e.kind = 'click' AND e.occurred_at >= now() - make_interval(days => ?::int)
            WHERE x.smartlink_id = ? GROUP BY x.id ORDER BY x.archived_at NULLS FIRST, x.position", [$days, $s->id]);
        $s->items = array_values(array_filter($s->items, fn ($i) => ! $i->archived || $i->clicks > 0));
        $tz = DB::selectOne('SELECT timezone FROM brands WHERE id = ?', [$s->brand_id])->timezone;
        $s->series = DB::select("SELECT d::date AS day, count(e.id) FILTER (WHERE e.kind = 'view')::int AS views, count(e.id) FILTER (WHERE e.kind = 'click')::int AS clicks
            FROM generate_series((now() AT TIME ZONE ?)::date - (?::int - 1), (now() AT TIME ZONE ?)::date, interval '1 day') d LEFT JOIN smartlink_events e ON e.smartlink_id = ? AND (e.occurred_at AT TIME ZONE ?)::date = d::date GROUP BY 1 ORDER BY 1", [$tz, $days, $tz, $s->id, $tz]);
        $s->referrers = DB::select("SELECT coalesce(referrer, 'Directo') AS source, count(*)::int AS n FROM smartlink_events WHERE smartlink_id = ? AND occurred_at >= now() - make_interval(days => ?::int) GROUP BY 1 ORDER BY 2 DESC LIMIT 6", [$s->id, $days]);
        $s->totals = DB::selectOne("SELECT count(*) FILTER (WHERE kind = 'view')::int AS views, count(*) FILTER (WHERE kind = 'click')::int AS clicks, count(DISTINCT visitor_hash)::int AS visitors FROM smartlink_events WHERE smartlink_id = ? AND occurred_at >= now() - make_interval(days => ?::int)", [$s->id, $days]);
        $s->base_url = config('plannio.urls.smartlinks');
        $s->can_edit = $this->access()->canBrand('content.create', $s->brand_id, 'work');

        return response()->json($s);
    }

    public function store(Request $request): JsonResponse
    {
        $d = $this->validated($request);
        $this->needBrand('content.create', $d['brand_id'], 'work');
        $this->campaign($d);
        $slug = $d['slug'] ?? '';
        if ($slug === '') {
            $slug = trim(mb_substr(Str::slug($d['title']), 0, 30), '-');
            $slug = (mb_strlen($slug) < 3 ? 'enlace' : $slug).'-'.strtolower(Str::random(5));
        }
        $row = DB::selectOne('INSERT INTO smartlinks (tenant_id, brand_id, slug, title, description, mode, status, campaign_id, theme) VALUES (?,?,?,?,?,?,?,?,?::jsonb) ON CONFLICT (slug) DO NOTHING RETURNING id',
            [$this->access()->tenantId, $d['brand_id'], $slug, $d['title'], $d['description'] ?? null, $d['mode'], $d['status'], $d['campaign_id'] ?? null, json_encode(['utm' => (bool) ($d['utm'] ?? false)])]);
        abort_if($row === null, 422, "La dirección «{$slug}» ya está en uso. Prueba con otra.");
        $this->saveButtons($row->id, $d['buttons']);
        Audit::log('smartlink.created', 'smartlink', $row->id, null, ['slug' => $slug]);

        return response()->json(['id' => $row->id, 'slug' => $slug], 201);
    }

    public function update(Request $request, string $link): JsonResponse
    {
        $s = $this->find($link);
        $this->needBrand('content.create', $s->brand_id, 'work');
        $d = $this->validated($request, $s->brand_id);
        $this->campaign($d);
        $slug = ($d['slug'] ?? '') ?: $s->slug;
        // La dirección es única en toda la plataforma, también frente a otras agencias.
        abort_if($slug !== $s->slug && $this->platform()->selectOne('SELECT 1 AS x FROM smartlinks WHERE slug = ?', [$slug]) !== null, 422, "La dirección «{$slug}» ya está en uso. Prueba con otra.");
        DB::update('UPDATE smartlinks SET slug = ?, title = ?, description = ?, mode = ?, status = ?, campaign_id = ?, theme = theme || ?::jsonb WHERE id = ?',
            [$slug, $d['title'], $d['description'] ?? null, $d['mode'], $d['status'], $d['campaign_id'] ?? null, json_encode(['utm' => (bool) ($d['utm'] ?? false)]), $s->id]);
        $this->saveButtons($s->id, $d['buttons']);
        Audit::log('smartlink.updated', 'smartlink', $s->id, ['slug' => $s->slug, 'status' => $s->status], ['slug' => $slug, 'status' => $d['status']]);

        return response()->json(['ok' => true, 'slug' => $slug]);
    }

    public function setStatus(Request $request, string $link): JsonResponse
    {
        $s = $this->find($link);
        $this->needBrand('content.create', $s->brand_id, 'work');
        $status = $request->validate(['active' => ['required', 'boolean']])['active'] ? 'published' : 'draft';
        DB::update('UPDATE smartlinks SET status = ? WHERE id = ?', [$status, $s->id]);
        Audit::log('smartlink.status', 'smartlink', $s->id, ['status' => $s->status], ['status' => $status]);

        return response()->json(['ok' => true, 'status' => $status]);
    }

    /** Se retira, pero sus clics se conservan y la dirección no se reutiliza. */
    public function destroy(string $link): JsonResponse
    {
        $s = $this->find($link);
        $this->needBrand('content.create', $s->brand_id, 'work');
        DB::update("UPDATE smartlinks SET deleted_at = now(), status = 'draft' WHERE id = ?", [$s->id]);
        Audit::log('smartlink.deleted', 'smartlink', $s->id, ['slug' => $s->slug]);

        return response()->json(['ok' => true]);
    }

    private function find(string $id): object
    {
        $s = DB::selectOne('SELECT s.*, b.name AS brand_name, b.color AS brand_color FROM smartlinks s JOIN brands b ON b.id = s.brand_id WHERE s.id = ? AND s.deleted_at IS NULL', [self::uuidOr404($id)]);
        abort_if($s === null, 404, 'No encontramos este enlace.');
        $this->needBrand('brands.view', $s->brand_id);

        return $s;
    }

    /** @return array<string,mixed> */
    private function validated(Request $request, ?string $brandId = null): array
    {
        return $request->validate(['brand_id' => [$brandId ? 'exclude' : 'required', 'uuid'], 'title' => ['required', 'string', 'min:2', 'max:120'], 'description' => ['nullable', 'string', 'max:300'],
            'slug' => ['nullable', 'string', 'regex:/^[a-z0-9-]{3,40}$/'], 'mode' => ['required', 'in:page,redirect'], 'status' => ['required', 'in:draft,published'], 'campaign_id' => ['nullable', 'uuid'], 'utm' => ['sometimes', 'boolean'],
            'buttons' => ['required', 'array', 'min:1', 'max:20'], 'buttons.*.id' => ['nullable', 'uuid'], 'buttons.*.label' => ['required', 'string', 'max:80'], 'buttons.*.url' => ['required', 'string', 'max:1000', 'regex:~^(https://[^\s/]+\.[^\s]+|mailto:[^\s@]+@[^\s]+|tel:\+?[\d\s-]{5,20})$~i']],
            ['title.required' => 'Ponle un nombre al enlace.', 'slug.regex' => 'La dirección lleva de 3 a 40 letras minúsculas, números o guiones.', 'buttons.required' => 'Agrega al menos un destino.', 'buttons.*.url.regex' => 'El destino debe empezar con https://, mailto: o tel:', 'buttons.*.url.required' => 'Escribe el destino.', 'buttons.*.label.required' => 'Escribe el texto del botón.'])
            + ($brandId ? ['brand_id' => $brandId] : []);
    }

    /** @param array<string,mixed> $d */
    private function campaign(array $d): void
    {
        abort_if(! empty($d['campaign_id']) && DB::selectOne('SELECT 1 AS x FROM campaigns WHERE id = ? AND brand_id = ?', [$d['campaign_id'], $d['brand_id']]) === null, 422, 'La campaña no pertenece a esta marca.');
    }

    /** @param list<array{id?:?string,label:string,url:string}> $buttons */
    private function saveButtons(string $linkId, array $buttons): void
    {
        $keep = [];
        foreach (array_values($buttons) as $i => $b) {
            $url = trim($b['url']);
            $n = empty($b['id']) ? 0 : DB::update('UPDATE smartlink_buttons SET label = ?, url = ?, position = ?, archived_at = NULL WHERE id = ? AND smartlink_id = ?', [$b['label'], $url, $i + 1, $b['id'], $linkId]);
            $keep[] = $n > 0 ? $b['id'] : DB::selectOne('INSERT INTO smartlink_buttons (tenant_id, smartlink_id, position, label, url) VALUES (?,?,?,?,?) RETURNING id', [$this->access()->tenantId, $linkId, $i + 1, $b['label'], $url])->id;
        }
        // Un botón quitado se archiva: así no se pierde de dónde vinieron sus clics.
        DB::update('UPDATE smartlink_buttons SET archived_at = now() WHERE smartlink_id = ? AND archived_at IS NULL AND id NOT IN ('.implode(',', array_fill(0, count($keep), '?')).')', [$linkId, ...$keep]);
    }
}

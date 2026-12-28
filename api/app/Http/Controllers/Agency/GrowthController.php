<?php

namespace App\Http\Controllers\Agency;

use App\Growth\CompetitorSync;
use App\Http\Controllers\Controller;
use App\Support\Audit;
use App\Support\DataOrigin;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** CRE-01/02/05 · Competidores (solo datos de API oficial o cargados a mano) y hashtags de las publicaciones propias. */
final class GrowthController extends Controller
{
    /** Usos mínimos de un hashtag para hablar de su rendimiento. */
    private const MIN_USES = 3;

    /** Perfil público de cada red, para abrirlo desde la ficha. */
    private const PROFILES = ['instagram' => 'https://www.instagram.com/%s/', 'facebook' => 'https://www.facebook.com/%s', 'tiktok' => 'https://www.tiktok.com/@%s', 'youtube' => 'https://www.youtube.com/@%s', 'linkedin' => 'https://www.linkedin.com/company/%s'];

    private function open(): void
    {
        $this->need('metrics.view');
        abort_if($this->access()->isClient(), 403, 'No tienes permiso para esta sección.');
    }

    // ---- Hashtags -----------------------------------------------------------------------
    public function hashtags(Request $request): JsonResponse
    {
        $this->open();
        $q = $request->validate(['brand_id' => ['required', 'uuid'], 'days' => ['nullable', 'in:30,90,180,365']]);
        $this->needBrand('metrics.view', $q['brand_id']);
        $days = (int) ($q['days'] ?? 90);
        $posts = DB::select("SELECT ep.id, sa.platform_code, ep.published_at, concat_ws(' ', coalesce(ep.caption_excerpt, cv.text_override, ci.base_text), ci.first_comment) AS text, v.interactions, v.reach
            FROM external_posts ep JOIN social_accounts sa ON sa.id = ep.social_account_id LEFT JOIN content_variants cv ON cv.id = ep.content_variant_id LEFT JOIN content_items ci ON ci.id = cv.content_item_id
              LEFT JOIN LATERAL (SELECT max(l.value) FILTER (WHERE l.common_code = 'interactions')::float AS interactions, max(l.value) FILTER (WHERE l.common_code = 'reach')::float AS reach
                FROM (SELECT DISTINCT ON (pm.metric_code) md.common_code, pm.value FROM post_metrics_daily pm JOIN metric_definitions md ON md.code = pm.metric_code WHERE pm.external_post_id = ep.id ORDER BY pm.metric_code, pm.metric_on DESC) l) v ON true
            WHERE sa.brand_id = ? AND sa.deleted_at IS NULL AND ep.published_at >= now() - make_interval(days => ?::int)", [$q['brand_id'], $days]);
        // Lo que aún no sale (borradores y programadas) cuenta como uso previsto, no como resultado.
        $planned = DB::select("SELECT DISTINCT ci.id, concat_ws(' ', ci.base_text, cv.text_override, ci.first_comment) AS text FROM content_items ci LEFT JOIN content_variants cv ON cv.content_item_id = ci.id
            WHERE ci.brand_id = ? AND ci.deleted_at IS NULL AND ci.status IN ('draft','pending_approval','changes_requested','scheduled')", [$q['brand_id']]);
        $tags = [];
        $pairs = [];
        $all = [];
        foreach ($posts as $p) {
            $found = self::extract((string) $p->text);
            if ($p->interactions !== null) {
                $all[] = $p->interactions;
            }
            foreach ($found as $key => $label) {
                $t = $tags[$key] ?? self::emptyTag($label);
                $t['uses']++;
                $t['last_used'] = max((string) $t['last_used'], (string) $p->published_at);
                $t['platforms'][$p->platform_code] = true;
                foreach (['interactions', 'reach'] as $m) {
                    if ($p->{$m} !== null) {
                        $t[$m][] = (float) $p->{$m};
                    }
                }
                $tags[$key] = $t;
            }
            $keys = array_keys($found);
            sort($keys);
            foreach ($keys as $i => $a) {
                foreach (array_slice($keys, $i + 1) as $b) {
                    $pairs["$a $b"] = ($pairs["$a $b"] ?? 0) + 1;
                }
            }
        }
        $drafts = [];
        foreach ($planned as $p) {
            foreach (self::extract((string) $p->text) as $key => $label) {
                $drafts[$p->id.$key] ??= [$key, $label];
            }
        }
        foreach ($drafts as [$key, $label]) {
            $tags[$key] ??= self::emptyTag($label);
            $tags[$key]['planned']++;
        }
        $avg = fn (array $v) => $v === [] ? null : round(array_sum($v) / count($v), 1);
        $base = $avg($all);
        $labels = array_map(fn ($t) => $t['tag'], $tags);
        $rows = array_values(array_map(function ($t) use ($avg, $base) {
            $i = $avg($t['interactions']);
            $enough = count($t['interactions']) >= self::MIN_USES;

            return ['tag' => $t['tag'], 'uses' => $t['uses'], 'planned' => $t['planned'], 'last_used' => $t['last_used'], 'platforms' => array_keys($t['platforms']), 'enough_data' => $enough,
                'avg_interactions' => $enough ? $i : null, 'avg_reach' => $enough ? $avg($t['reach']) : null, 'vs_average' => $enough && $base > 0 ? round(($i - $base) / $base * 100, 1) : null];
        }, $tags));
        usort($rows, fn ($a, $b) => [$b['uses'], $b['planned']] <=> [$a['uses'], $a['planned']]);
        arsort($pairs);
        $groups = [];
        foreach (array_slice(array_filter($pairs, fn ($n) => $n >= 2), 0, 8, true) as $k => $n) {
            [$a, $b] = explode(' ', $k);
            $groups[] = ['tags' => [$labels[$a], $labels[$b]], 'uses' => $n];
        }

        return response()->json(['data' => array_slice($rows, 0, 100), 'groups' => $groups, 'posts' => count($posts), 'measured' => count($all), 'average_interactions' => $base, 'min_uses' => self::MIN_USES, 'days' => $days,
            'collections' => array_map(function (object $c): object {
                $c->tags = BrandController::arr($c->tags);

                return $c;
            }, DB::select('SELECT id, name, tags, updated_at FROM hashtag_sets WHERE brand_id = ? ORDER BY name', [$q['brand_id']])),
            'demo_data' => DataOrigin::hasSamples('sa.brand_id = ?', [$q['brand_id']]), 'can_edit' => $this->access()->canBrand('content.create', $q['brand_id'], 'work')]);
    }

    /** @return array{tag:string,uses:int,planned:int,last_used:?string,platforms:array<string,bool>,interactions:list<float>,reach:list<float>} */
    private static function emptyTag(string $label): array
    {
        return ['tag' => $label, 'uses' => 0, 'planned' => 0, 'last_used' => null, 'platforms' => [], 'interactions' => [], 'reach' => []];
    }

    /** @return array<string,string> clave en minúsculas => como se escribió, sin repetir */
    public static function extract(string $text): array
    {
        preg_match_all('/(?<![\p{L}\p{N}_&\/])#([\p{L}\p{N}_]*\p{L}[\p{L}\p{N}_]*)/u', $text, $m);
        $out = [];
        foreach ($m[1] as $t) {
            $out[mb_strtolower($t)] ??= '#'.$t;
        }

        return $out;
    }

    public function updateCollection(Request $request, string $set): JsonResponse
    {
        $s = $this->collection($set);
        $d = $request->validate(['name' => ['required', 'string', 'max:60'], 'tags' => ['required', 'array', 'min:1', 'max:60'], 'tags.*' => ['string', 'regex:/^#[\p{L}\p{N}_]{1,80}$/u']], ['tags.*.regex' => 'Cada hashtag empieza con # y no lleva espacios.']);
        DB::update('UPDATE hashtag_sets SET name = ?, tags = ?::text[] WHERE id = ?', [$d['name'], '{'.implode(',', array_unique($d['tags'])).'}', $s->id]);
        Audit::log('hashtag_set.updated', 'hashtag_set', $s->id, ['name' => $s->name], ['name' => $d['name'], 'tags' => count($d['tags'])]);

        return response()->json(['ok' => true]);
    }

    public function destroyCollection(string $set): JsonResponse
    {
        $s = $this->collection($set);
        DB::delete('DELETE FROM hashtag_sets WHERE id = ?', [$s->id]);
        Audit::log('hashtag_set.deleted', 'hashtag_set', $s->id, ['name' => $s->name]);

        return response()->json(['ok' => true]);
    }

    private function collection(string $id): object
    {
        $s = DB::selectOne('SELECT id, brand_id, name FROM hashtag_sets WHERE id = ?', [self::uuidOr404($id)]);
        abort_if($s === null, 404, 'No encontramos esta colección.');
        $this->needBrand('content.create', $s->brand_id, 'work');

        return $s;
    }

    // ---- Competidores -------------------------------------------------------------------
    public function competitors(Request $request, CompetitorSync $sync): JsonResponse
    {
        $this->open();
        $q = $request->validate(['brand_id' => ['required', 'uuid'], 'days' => ['nullable', 'in:30,90,180,365']]);
        $brand = $q['brand_id'];
        $this->needBrand('metrics.view', $brand);
        $days = (int) ($q['days'] ?? 90);
        $rows = DB::select('SELECT c.id, c.platform_code, p.name AS platform_name, c.handle, c.display_name, c.profile_url, c.status, c.last_synced_at, c.last_error, c.created_at,
              l.day AS measured_on, l.followers, l.posts, l.interactions, l.source, f.followers AS first_followers, f.day AS first_on, (SELECT count(*) FROM competitor_notes n WHERE n.competitor_id = c.id)::int AS notes
            FROM competitor_accounts c JOIN platforms p ON p.code = c.platform_code
              LEFT JOIN LATERAL (SELECT * FROM competitor_metrics_daily m WHERE m.competitor_id = c.id ORDER BY m.day DESC LIMIT 1) l ON true
              LEFT JOIN LATERAL (SELECT * FROM competitor_metrics_daily m WHERE m.competitor_id = c.id AND m.followers IS NOT NULL AND m.day >= current_date - ?::int ORDER BY m.day LIMIT 1) f ON true
            WHERE c.brand_id = ? ORDER BY p.name, l.followers DESC NULLS LAST', [$days, $brand]);
        foreach ($rows as $r) {
            $r->growth = $r->first_followers > 0 && $r->first_on < $r->measured_on ? round(($r->followers - $r->first_followers) / $r->first_followers * 100, 1) : null;
            $r->api_available = $r->platform_code === 'instagram';
        }
        // La marca propia, medida igual: último dato de seguidores e interacciones de publicaciones de 30 días.
        $own = DB::select("SELECT sa.id, sa.platform_code, sa.display_name, sa.handle, (SELECT amd.value FROM account_metrics_daily amd JOIN metric_definitions md ON md.code = amd.metric_code AND md.common_code = 'followers' WHERE amd.social_account_id = sa.id ORDER BY amd.metric_on DESC LIMIT 1)::float AS followers,
              (SELECT count(*) FROM external_posts ep WHERE ep.social_account_id = sa.id AND ep.published_at >= now() - interval '30 days')::int AS posts_30d,
              (SELECT sum(x.v) FROM (SELECT DISTINCT ON (ep.id) pm.value AS v FROM external_posts ep JOIN post_metrics_daily pm ON pm.external_post_id = ep.id JOIN metric_definitions md ON md.code = pm.metric_code AND md.common_code = 'interactions'
                 WHERE ep.social_account_id = sa.id AND ep.published_at >= now() - interval '30 days' ORDER BY ep.id, pm.metric_on DESC) x)::float AS interactions_30d
            FROM social_accounts sa JOIN platforms p ON p.code = sa.platform_code AND p.kind = 'social' WHERE sa.brand_id = ? AND sa.deleted_at IS NULL ORDER BY sa.platform_code", [$brand]);
        $series = DB::select('SELECT m.competitor_id, m.day, m.followers, m.source FROM competitor_metrics_daily m JOIN competitor_accounts c ON c.id = m.competitor_id WHERE c.brand_id = ? AND m.day >= current_date - ?::int AND m.followers IS NOT NULL ORDER BY m.day', [$brand, $days]);

        return response()->json(['data' => $rows, 'own' => $own, 'series' => $series, 'days' => $days, 'demo_data' => DataOrigin::hasSamples('sa.brand_id = ?', [$brand]), 'api' => $sync->availability($brand),
            'can_edit' => $this->access()->canBrand('content.create', $brand, 'work')]);
    }

    public function storeCompetitor(Request $request, CompetitorSync $sync): JsonResponse
    {
        $d = $request->validate(['brand_id' => ['required', 'uuid'], 'platform_code' => ['required', 'in:'.implode(',', array_keys(self::PROFILES))], 'handle' => ['required', 'string', 'max:200'], 'display_name' => ['nullable', 'string', 'max:120']],
            ['handle.required' => 'Escribe el usuario o pega el enlace del perfil.']);
        $this->needBrand('content.create', $d['brand_id'], 'work');
        [$handle, $url] = self::profile($d['platform_code'], $d['handle']);
        $row = DB::selectOne('INSERT INTO competitor_accounts (tenant_id, brand_id, platform_code, handle, display_name, profile_url) VALUES (?,?,?,?,?,?) ON CONFLICT (tenant_id, brand_id, platform_code, handle) DO NOTHING RETURNING id',
            [$this->access()->tenantId, $d['brand_id'], $d['platform_code'], $handle, $d['display_name'] ?? null, $url]);
        abort_if($row === null, 422, 'Ese competidor ya está registrado en esta marca.');
        Audit::log('competitor.created', 'competitor', $row->id, null, ['platform' => $d['platform_code'], 'handle' => $handle]);
        $message = $d['platform_code'] === 'instagram' ? $sync->run($row->id) : null;

        return response()->json(['id' => $row->id, 'message' => $message], 201);
    }

    /** Acepta «@usuario» o el enlace del perfil. @return array{0:string,1:string} */
    public static function profile(string $platform, string $input): array
    {
        $input = trim($input);
        if (preg_match('~^(https?://)?(?:[\w-]+\.)*(instagram\.com|facebook\.com|tiktok\.com|youtube\.com|linkedin\.com)/(.+)$~i', $input, $m)) {
            abort_unless(str_starts_with(strtolower($m[2]), $platform), 422, 'Ese enlace es de otra red.');
            $path = array_values(array_filter(explode('/', (string) strtok($m[3], '?#'))));
            $input = ($path[0] ?? '') === 'company' ? ($path[1] ?? '') : ($path[0] ?? '');
        }
        $handle = ltrim($input, '@');
        abort_unless((bool) preg_match('/^[\p{L}\p{N}._-]{2,100}$/u', $handle), 422, 'Escribe el usuario tal como aparece en la red, por ejemplo @cafeteria.');

        return [strtolower($handle), sprintf(self::PROFILES[$platform], rawurlencode($handle))];
    }

    public function competitor(string $competitor): JsonResponse
    {
        $this->open();
        $c = $this->rival($competitor, 'metrics.view', 'view');

        return response()->json(['id' => $c->id, 'handle' => $c->handle, 'platform_code' => $c->platform_code, 'display_name' => $c->display_name, 'profile_url' => $c->profile_url, 'last_synced_at' => $c->last_synced_at, 'last_error' => $c->last_error,
            'metrics' => DB::select('SELECT day, followers, posts, interactions, source FROM competitor_metrics_daily WHERE competitor_id = ? ORDER BY day DESC LIMIT 180', [$c->id]),
            'posts' => DB::select('SELECT id, permalink, thumbnail_url, caption, posted_at, interactions FROM competitor_posts WHERE competitor_id = ? ORDER BY interactions DESC NULLS LAST LIMIT 12', [$c->id]),
            'notes' => DB::select('SELECT n.id, n.body, n.created_at, p.name AS author FROM competitor_notes n LEFT JOIN tenant_people() p ON p.membership_id = n.author_id WHERE n.competitor_id = ? ORDER BY n.created_at DESC', [$c->id]),
            'can_edit' => $this->access()->canBrand('content.create', $c->brand_id, 'work')]);
    }

    public function syncCompetitor(string $competitor, CompetitorSync $sync): JsonResponse
    {
        $c = $this->rival($competitor);
        $error = $sync->run($c->id);

        return $error === null ? response()->json(['ok' => true]) : response()->json(['message' => $error], 422);
    }

    /** Datos que la persona leyó en el perfil público. Quedan marcados como carga manual. */
    public function competitorMetrics(Request $request, string $competitor): JsonResponse
    {
        $c = $this->rival($competitor);
        $d = $request->validate(['day' => ['required', 'date_format:Y-m-d', 'before_or_equal:tomorrow'], 'followers' => ['required', 'integer', 'between:0,2000000000'], 'posts' => ['nullable', 'integer', 'between:0,10000000'], 'interactions' => ['nullable', 'integer', 'between:0,2000000000']],
            ['followers.required' => 'Escribe los seguidores que muestra el perfil.', 'day.before_or_equal' => 'La fecha no puede ser futura.']);
        DB::insert("INSERT INTO competitor_metrics_daily (tenant_id, competitor_id, day, followers, posts, interactions, source) VALUES (?,?,?,?,?,?,'manual')
            ON CONFLICT (tenant_id, competitor_id, day) DO UPDATE SET followers = EXCLUDED.followers, posts = EXCLUDED.posts, interactions = EXCLUDED.interactions, source = 'manual'", [$this->access()->tenantId, $c->id, $d['day'], $d['followers'], $d['posts'] ?? null, $d['interactions'] ?? null]);
        Audit::log('competitor.metrics_added', 'competitor', $c->id, null, $d);

        return response()->json(['ok' => true], 201);
    }

    public function competitorNote(Request $request, string $competitor): JsonResponse
    {
        $c = $this->rival($competitor);
        $body = $request->validate(['body' => ['required', 'string', 'max:2000']], ['body.required' => 'Escribe la observación.'])['body'];
        $id = DB::selectOne('INSERT INTO competitor_notes (tenant_id, competitor_id, author_id, body) VALUES (?,?,?,?) RETURNING id', [$this->access()->tenantId, $c->id, $this->access()->membershipId, $body])->id;

        return response()->json(['id' => $id], 201);
    }

    public function destroyCompetitor(string $competitor): JsonResponse
    {
        $c = $this->rival($competitor);
        DB::delete('DELETE FROM competitor_accounts WHERE id = ?', [$c->id]);
        Audit::log('competitor.deleted', 'competitor', $c->id, ['handle' => $c->handle, 'platform' => $c->platform_code]);

        return response()->json(['ok' => true]);
    }

    private function rival(string $id, string $permission = 'content.create', string $level = 'work'): object
    {
        $c = DB::selectOne('SELECT * FROM competitor_accounts WHERE id = ?', [self::uuidOr404($id)]);
        abort_if($c === null, 404, 'No encontramos este competidor.');
        $this->needBrand($permission, $c->brand_id, $level);

        return $c;
    }
}

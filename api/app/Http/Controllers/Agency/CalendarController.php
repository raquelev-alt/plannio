<?php

namespace App\Http\Controllers\Agency;

use App\Ai\AiException;
use App\Ai\Contracts\AiProvider;
use App\Http\Controllers\Controller;
use App\Integrations\Exceptions\NotConfiguredException;
use App\Publishing\CsvImport;
use App\Support\Audit;
use App\Support\DataOrigin;
use App\Support\MediaStore;
use App\Support\RemoteFile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** PUB-01/04, EQP-04, CRE-06 (asignación) · Datos que acompañan al calendario: fechas, campañas, mejor horario, IA y archivo CSV. */
final class CalendarController extends Controller
{
    /** Fechas comerciales del país y fechas propias de la agencia o de sus marcas, con las que aún no se confirman. */
    public function dates(Request $request): JsonResponse
    {
        $this->need('brands.view');
        $q = $request->validate(['from' => ['required', 'date_format:Y-m-d'], 'to' => ['required', 'date_format:Y-m-d', 'after:from'], 'brand_id' => ['nullable', 'uuid']]);
        [$where, $args] = $this->access()->brandFilter('cd.brand_id');
        $brand = '';
        if (! empty($q['brand_id'])) {
            $brand = ' AND (cd.brand_id IS NULL OR cd.brand_id = ?)';
            $args[] = $q['brand_id'];
        }
        // Las fechas propias que se repiten cada año se llevan al año del rango (el 29 de febrero pasa al 28).
        $rows = DB::select("SELECT id, name, kind, date_on, idea_hint, notify_days_before, 'commercial' AS source FROM commercial_dates
              WHERE country = 'PE' AND is_date_confirmed AND date_on >= ?::date AND date_on < ?::date
            UNION ALL
            SELECT cd.id, cd.name, 'custom', d.on_date, NULL, cd.notify_days_before, 'custom' FROM custom_dates cd
              CROSS JOIN LATERAL (SELECT CASE WHEN cd.repeats_yearly THEN (cd.date_on + make_interval(years => y.y - extract(year FROM cd.date_on)::int))::date ELSE cd.date_on END AS on_date
                FROM generate_series(extract(year FROM ?::date)::int, CASE WHEN cd.repeats_yearly THEN extract(year FROM ?::date)::int ELSE extract(year FROM ?::date)::int END) AS y(y)) d
              WHERE d.on_date >= ?::date AND d.on_date < ?::date AND (cd.brand_id IS NULL OR $where)$brand
            ORDER BY date_on, name", [$q['from'], $q['to'], $q['from'], $q['to'], $q['from'], $q['from'], $q['to'], ...$args]);

        return response()->json(['data' => $rows, 'unconfirmed' => DB::select("SELECT id, name, kind, month_hint, idea_hint FROM commercial_dates WHERE country = 'PE' AND NOT is_date_confirmed ORDER BY month_hint")]);
    }

    public function campaigns(Request $request): JsonResponse
    {
        $this->need('brands.view');
        $q = $request->validate(['brand_id' => ['nullable', 'uuid']]);
        [$where, $args] = $this->access()->brandFilter('cp.brand_id');
        if (! empty($q['brand_id'])) {
            $where .= ' AND cp.brand_id = ?';
            $args[] = $q['brand_id'];
        }

        return response()->json(['data' => DB::select("SELECT cp.id, cp.brand_id, b.name AS brand_name, cp.name, cp.objective, cp.starts_on, cp.ends_on, cp.color, cp.status,
              count(ci.id)::int AS items, (count(ci.id) FILTER (WHERE ci.status = 'published'))::int AS published, (count(ci.id) FILTER (WHERE ci.status = 'scheduled'))::int AS scheduled,
              (count(ci.id) FILTER (WHERE ci.status IN ('pending_approval','changes_requested')))::int AS waiting
            FROM campaigns cp JOIN brands b ON b.id = cp.brand_id LEFT JOIN campaign_items x ON x.campaign_id = cp.id LEFT JOIN content_items ci ON ci.id = x.content_item_id AND ci.deleted_at IS NULL WHERE b.deleted_at IS NULL AND $where GROUP BY cp.id, b.name ORDER BY cp.starts_on DESC, cp.name", $args)]);
    }

    /** Alta rápida desde el editor; la pantalla completa de campañas es CRE-06. */
    public function storeCampaign(Request $request): JsonResponse
    {
        $d = $request->validate(['brand_id' => ['required', 'uuid'], 'name' => ['required', 'string', 'min:2', 'max:120'], 'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'], 'color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/']],
            ['ends_on.after_or_equal' => 'La campaña no puede terminar antes de empezar.', 'name.required' => 'Ponle un nombre a la campaña.']);
        $this->needBrand('content.create', $d['brand_id'], 'work');
        $row = DB::selectOne("INSERT INTO campaigns (tenant_id, brand_id, name, starts_on, ends_on, color, status) VALUES (?,?,?,?::date,?::date,?, CASE WHEN ?::date <= current_date THEN 'active' ELSE 'planned' END)
            RETURNING id, brand_id, name, starts_on, ends_on, color, status", [$this->access()->tenantId, $d['brand_id'], $d['name'], $d['starts_on'], $d['ends_on'], $d['color'] ?? null, $d['starts_on']]);
        Audit::log('campaign.created', 'campaign', $row->id, null, ['name' => $row->name]);

        return response()->json($row, 201);
    }

    public function updateCampaign(Request $request, string $campaign): JsonResponse
    {
        $this->need('content.create');
        $before = DB::selectOne('SELECT id, brand_id, name, status FROM campaigns WHERE id = ?', [self::uuidOr404($campaign)]);
        abort_if($before === null, 404, 'No encontramos esta campaña.');
        $this->needBrand('content.create', $before->brand_id, 'work');
        $d = $request->validate(['name' => ['required', 'string', 'min:2', 'max:120'], 'objective' => ['nullable', 'string', 'max:300'], 'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'], 'color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'], 'status' => ['required', 'in:planned,active,finished']],
            ['ends_on.after_or_equal' => 'La campaña no puede terminar antes de empezar.', 'name.required' => 'Ponle un nombre a la campaña.']);
        $row = DB::selectOne('UPDATE campaigns SET name = ?, objective = ?, starts_on = ?::date, ends_on = ?::date, color = ?, status = ?, updated_at = now() WHERE id = ?
            RETURNING id, brand_id, name, objective, starts_on, ends_on, color, status', [$d['name'], $d['objective'] ?? null, $d['starts_on'], $d['ends_on'], $d['color'] ?? null, $d['status'], $before->id]);
        Audit::log('campaign.updated', 'campaign', $row->id, ['name' => $before->name, 'status' => $before->status], ['name' => $row->name, 'status' => $row->status]);

        return response()->json($row);
    }

    /** Horas con más actividad de la audiencia, sumando las redes de la marca. */
    public function bestTimes(string $brand): JsonResponse
    {
        $this->needBrand('brands.view', $brand);
        $rows = DB::select('SELECT aa.weekday, aa.hour, avg(aa.score)::float AS score FROM audience_activity aa JOIN social_accounts sa ON sa.id = aa.social_account_id
            WHERE sa.brand_id = ? AND sa.deleted_at IS NULL GROUP BY aa.weekday, aa.hour ORDER BY score DESC, aa.weekday, aa.hour LIMIT 3', [$brand]);

        return response()->json(['data' => $rows, 'demo' => DataOrigin::hasSamples('sa.brand_id = ?', [$brand])]);
    }

    /** «Adaptar con IA a cada red». Devuelve los textos para revisarlos; no guarda la publicación. */
    public function adapt(Request $request): JsonResponse
    {
        $d = $request->validate(['brand_id' => ['required', 'uuid'], 'text' => ['required', 'string', 'min:2', 'max:10000'], 'platforms' => ['required', 'array', 'min:1', 'max:6'], 'platforms.*' => ['string', 'max:40']],
            ['text.required' => 'Escribe primero el texto base para que la IA lo adapte.']);
        $this->needBrand('content.create', $d['brand_id'], 'work');
        $in = implode(',', array_fill(0, count($d['platforms']), '?'));
        $limits = array_column(DB::select("SELECT code, text_limit FROM platforms WHERE supports_publish AND text_limit IS NOT NULL AND code IN ($in)", $d['platforms']), 'text_limit', 'code');
        abort_if($limits === [], 422, 'Elige al menos una red.');
        $tags = array_column(DB::select('SELECT DISTINCT unnest(tags) AS t FROM hashtag_sets WHERE brand_id = ? LIMIT 10', [$d['brand_id']]), 't');
        try {
            $ai = app(AiProvider::class);
            $r = $ai->adapt($d['text'], $limits, DB::selectOne('SELECT name FROM brands WHERE id = ?', [$d['brand_id']])->name, $tags);
        } catch (NotConfiguredException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => 'ai_not_configured'], 422);
        } catch (AiException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => 'ai_'.$e->reason], 422);
        }
        DB::insert("INSERT INTO ai_text_generations (tenant_id, membership_id, purpose, model_provider, model_name, input_tokens, output_tokens) VALUES (?,?,'adapt_per_network',?,?,?,?)",
            [$this->access()->tenantId, $this->access()->membershipId, $ai->provider(), $ai->model(), $r['inputTokens'], $r['outputTokens']]);

        return response()->json(['texts' => $r['texts'], 'demo' => (bool) config('plannio.ai.fake')]);
    }

    public function previewImport(Request $request): JsonResponse
    {
        $rows = $this->csvRows($request);

        return response()->json(['rows' => $rows, 'valid' => count(array_filter($rows, fn ($r) => $r['error'] === null))]);
    }

    /** EQP-04: importa solo las filas válidas. El archivo se vuelve a revisar aquí: la vista previa no se da por buena. */
    public function import(Request $request, RemoteFile $remote): JsonResponse
    {
        $draft = $request->validate(['as_draft' => ['required', 'boolean']])['as_draft'];
        $ids = [];
        $errors = [];
        foreach ($this->csvRows($request) as $r) {
            if ($r['error'] !== null) {
                $errors[] = ['row' => $r['row'], 'error' => $r['error']];

                continue;
            }
            // TikTok exige aceptar su declaración: siempre entra como borrador.
            $schedule = ! $draft && $r['platform'] !== 'tiktok' && $this->access()->canBrand('content.schedule', $r['brand_id'], 'work');
            $file = null;
            if ($r['link'] !== '') {
                try {
                    abort_unless($this->access()->canBrand('media.import', $r['brand_id'], 'work'), 403, 'No tienes permiso para subir archivos');
                    $file = $remote->fetch($r['link']);
                } catch (\RuntimeException $e) {
                    $errors[] = ['row' => $r['row'], 'error' => $e->getMessage()];

                    continue;
                }
            }
            $status = $schedule ? 'scheduled' : 'draft';
            $id = DB::selectOne('INSERT INTO content_items (tenant_id, brand_id, title, base_text, status, schedule_mode, created_by) VALUES (?,?,?,?,?,?,?) RETURNING id',
                [$this->access()->tenantId, $r['brand_id'], mb_substr((string) strtok($r['text'], "\n"), 0, 80), $r['text'], $status, $status, $this->access()->membershipId])->id;
            DB::insert('INSERT INTO content_variants (tenant_id, content_item_id, social_account_id, platform_code, format, scheduled_at, status) VALUES (?,?,?,?,?,?::timestamptz,?)',
                [$this->access()->tenantId, $id, $r['account_id'], $r['platform'], $r['format'], $r['scheduled_at'], $status]);
            if ($file !== null) {
                $asset = MediaStore::save($file, $r['brand_id'], $this->access()->membershipId);
                DB::insert('INSERT INTO content_item_media (tenant_id, content_item_id, media_asset_id, position) VALUES (?,?,?,1)', [$this->access()->tenantId, $id, $asset->id]);
            }
            Audit::log('content.imported', 'content_item', $id, null, ['title' => mb_substr($r['text'], 0, 80)]);
            $ids[] = $id;
        }

        return response()->json(['ids' => $ids, 'errors' => $errors], 201);
    }

    /** «Deshacer» de la importación: solo quien importó, durante la primera hora y si aún no se publicó. */
    public function undoImport(Request $request): JsonResponse
    {
        $ids = array_values(array_unique($request->validate(['ids' => ['required', 'array', 'min:1', 'max:'.CsvImport::MAX_ROWS], 'ids.*' => ['uuid']])['ids']));
        $in = implode(',', array_fill(0, count($ids), '?'));
        $rows = DB::select("SELECT ci.id FROM content_items ci WHERE ci.id IN ($in) AND ci.deleted_at IS NULL AND ci.status IN ('draft','scheduled')
            AND EXISTS (SELECT 1 FROM audit_events ae WHERE ae.subject_id = ci.id AND ae.action = 'content.imported' AND ae.actor_id = ? AND ae.occurred_at > now() - interval '1 hour')", [...$ids, $this->access()->membershipId]);
        abort_if($rows === [], 422, 'Esta importación ya no se puede deshacer.');
        foreach ($rows as $r) {
            DB::update("UPDATE content_variants SET status = 'cancelled' WHERE content_item_id = ?", [$r->id]);
            DB::update("UPDATE content_items SET status = 'cancelled', deleted_at = now() WHERE id = ?", [$r->id]);
            Audit::log('content.import_undone', 'content_item', $r->id);
        }

        return response()->json(['ok' => true, 'removed' => count($rows)]);
    }

    /** @return list<array<string,mixed>> */
    private function csvRows(Request $request): array
    {
        $this->need('content.create');
        $csv = $request->validate(['csv' => ['required', 'string', 'max:500000']], ['csv.required' => 'El archivo está vacío.'])['csv'];

        return (new CsvImport($this->access()))->parse($csv);
    }
}

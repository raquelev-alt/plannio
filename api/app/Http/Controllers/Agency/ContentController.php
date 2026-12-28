<?php

namespace App\Http\Controllers\Agency;

use App\Http\Controllers\Controller;
use App\Integrations\ConnectorRegistry;
use App\Messaging\MailProvider;
use App\Publishing\ContentCopier;
use App\Publishing\Jobs\PublishVariantJob;
use App\Publishing\MediaRules;
use App\Publishing\Readiness;
use App\Publishing\Recurrence;
use App\Support\Audit;
use App\Support\DataOrigin;
use App\Support\Notify;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** PUB-01..07, APR-01..02, EQP-05 · Publicaciones, calendario, cola de reintentos y aprobaciones. */
final class ContentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->need('brands.view');
        $q = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date'], 'brand_id' => ['nullable', 'uuid'], 'client_id' => ['nullable', 'uuid'],
            'campaign_id' => ['nullable', 'uuid'], 'platform' => ['nullable', 'string', 'max:40'], 'status' => ['nullable', 'string', 'max:200'], 'undated' => ['nullable', 'boolean']]);
        [$where, $args] = $this->access()->brandFilter('ci.brand_id');
        $sql = "SELECT ci.id, ci.brand_id, b.name AS brand_name, b.color AS brand_color, b.timezone, b.client_id, c.name AS client_name, ci.title, ci.base_text, ci.status, ci.approval_required,
              ci.ai_generated, ci.lock_version, ci.created_at, camp.id AS campaign_id, camp.name AS campaign_name, camp.color AS campaign_color, cr.frequency AS repeats,
              (SELECT min(cv.scheduled_at) FROM content_variants cv WHERE cv.content_item_id = ci.id) AS scheduled_at,
              (SELECT json_build_object('id', ma.id, 'kind', ma.kind, 'name', ma.name) FROM content_item_media cim JOIN media_assets ma ON ma.id = cim.media_asset_id
                 WHERE cim.content_item_id = ci.id AND ma.deleted_at IS NULL ORDER BY cim.position LIMIT 1) AS thumb,
              (SELECT coalesce(json_agg(json_build_object('id', cv.id, 'platform', cv.platform_code, 'format', cv.format, 'status', cv.status,
                 'scheduled_at', cv.scheduled_at, 'attempts', cv.attempts) ORDER BY cv.platform_code), '[]'::json)
                 FROM content_variants cv WHERE cv.content_item_id = ci.id) AS variants
            FROM content_items ci JOIN brands b ON b.id = ci.brand_id LEFT JOIN clients c ON c.id = b.client_id
              LEFT JOIN LATERAL (SELECT cp.id, cp.name, cp.color FROM campaign_items cit JOIN campaigns cp ON cp.id = cit.campaign_id WHERE cit.content_item_id = ci.id ORDER BY cp.starts_on LIMIT 1) camp ON true
              LEFT JOIN content_recurrences cr ON cr.content_item_id = ci.id AND cr.is_active
            WHERE ci.deleted_at IS NULL AND $where";
        foreach (['brand_id' => 'ci.brand_id = ?', 'client_id' => 'b.client_id = ?', 'campaign_id' => 'EXISTS (SELECT 1 FROM campaign_items x WHERE x.content_item_id = ci.id AND x.campaign_id = ?)',
            'platform' => 'EXISTS (SELECT 1 FROM content_variants x WHERE x.content_item_id = ci.id AND x.platform_code = ?)'] as $key => $condition) {
            if (! empty($q[$key])) {
                $sql .= " AND $condition";
                $args[] = $q[$key];
            }
        }
        if (! empty($q['status'])) {
            $statuses = explode(',', $q['status']);
            $sql .= ' AND ci.status IN ('.implode(',', array_fill(0, count($statuses), '?')).')';
            array_push($args, ...$statuses);
        }
        if (! empty($q['from']) && ! empty($q['to'])) {
            // Sin «undated», los borradores sin fecha se ubican por el día en que se crearon.
            $undated = $request->boolean('undated');
            $sql .= ' AND (EXISTS (SELECT 1 FROM content_variants cv WHERE cv.content_item_id = ci.id AND cv.scheduled_at >= ?::timestamptz AND cv.scheduled_at < ?::timestamptz)
                       OR (NOT EXISTS (SELECT 1 FROM content_variants cv WHERE cv.content_item_id = ci.id AND cv.scheduled_at IS NOT NULL)'
                .($undated ? '))' : ' AND ci.created_at >= ?::timestamptz AND ci.created_at < ?::timestamptz))');
            array_push($args, $q['from'], $q['to'], ...($undated ? [] : [$q['from'], $q['to']]));
        }
        // El cliente solo ve lo que ya se le presentó o está en marcha (nunca borradores internos).
        if ($this->access()->isClient()) {
            $sql .= " AND ci.status NOT IN ('draft','cancelled')";
        }
        $rows = DB::select($sql.' ORDER BY scheduled_at NULLS LAST, ci.created_at DESC LIMIT 1000', $args);
        foreach ($rows as $r) {
            $r->variants = json_decode($r->variants);
            $r->thumb = $r->thumb === null ? null : json_decode($r->thumb);
            $r->can = $this->abilities($r);
        }

        return response()->json(['data' => $rows]);
    }

    public function show(string $content, Readiness $readiness): JsonResponse
    {
        $item = $this->item($content);
        Gate::authorize('content.view', [$item]);
        $client = $this->access()->isClient();
        abort_if($client && in_array($item->status, ['draft', 'cancelled'], true), 404, 'No encontramos esta publicación.');
        $can = $this->abilities($item);
        $brand = DB::selectOne('SELECT b.name AS brand_name, b.color AS brand_color, b.timezone, c.name AS client_name FROM brands b LEFT JOIN clients c ON c.id = b.client_id WHERE b.id = ?', [$item->brand_id]);
        foreach ((array) $brand as $k => $v) {
            $item->{$k} = $v;
        }
        $item->campaign = DB::selectOne('SELECT cp.id, cp.name, cp.color FROM campaign_items cit JOIN campaigns cp ON cp.id = cit.campaign_id WHERE cit.content_item_id = ? ORDER BY cp.starts_on LIMIT 1', [$item->id]);
        $item->recurrence = DB::selectOne('SELECT frequency, every_n, until_on FROM content_recurrences WHERE content_item_id = ? AND is_active', [$item->id]);
        $item->variants = DB::select('SELECT cv.id, cv.social_account_id, cv.platform_code, cv.format, pf.name AS format_name, cv.text_override, cv.cta_type, cv.cta_url, cv.scheduled_at, cv.status, cv.attempts,
              cv.max_attempts, cv.next_retry_at, cv.published_at, cv.last_error, sa.display_name AS account_name, sa.handle, ep.permalink, ep.external_post_id,
              cv.submitted_at, cv.confirmed_at, cv.platform_status, cv.is_private, cv.next_check_at,
              (SELECT to_json(o) FROM (SELECT privacy_level, allow_comment, allow_duet, allow_stitch, commercial_your_brand, commercial_branded_content, true AS consent
                 FROM content_variant_tiktok_options WHERE content_variant_id = cv.id) o) AS tiktok
            FROM content_variants cv JOIN social_accounts sa ON sa.id = cv.social_account_id JOIN platform_formats pf ON pf.platform_code = cv.platform_code AND pf.format = cv.format
              LEFT JOIN external_posts ep ON ep.id = cv.external_post_ref
            WHERE cv.content_item_id = ? ORDER BY cv.platform_code', [$item->id]);
        $photos = self::hasPhotos($item->id);
        foreach ($item->variants as $v) {
            // Una publicación hecha con el conector de prueba nunca se presenta como real.
            $v->is_demo = $v->external_post_id !== null && str_starts_with($v->external_post_id, 'fake-');
            if ($v->is_demo) {
                $v->permalink = null;
            }
            $v->tiktok = $v->tiktok === null ? null : json_decode($v->tiktok);
            $v->stage = self::stage($v);
            // Lo que impediría publicar hoy. Se avisa antes de la hora programada, no cuando ya falló.
            $v->blocker = $client || in_array($v->status, ['published', 'cancelled'], true) ? null : $readiness->blocker($v->social_account_id, $photos);
            if ($client) {
                unset($v->last_error, $v->platform_status);
            } else {
                $v->events = DB::select('SELECT attempt_no, event, detail, occurred_at AS at FROM publish_events WHERE content_variant_id = ? ORDER BY occurred_at DESC, id DESC LIMIT 30', [$v->id]);
            }
        }
        $item->media = DB::select('SELECT ma.id, ma.name, ma.kind, ma.width, ma.height, ma.duration_seconds::float AS duration, f.mime_type, f.size_bytes, cim.position FROM content_item_media cim JOIN media_assets ma ON ma.id = cim.media_asset_id JOIN files f ON f.id = ma.file_id
            WHERE cim.content_item_id = ? AND ma.deleted_at IS NULL ORDER BY cim.position', [$item->id]);
        $item->approval = DB::selectOne("SELECT ar.id, ar.status, ar.requested_at, ar.decided_at, p.name AS decided_by_name,
              EXISTS (SELECT 1 FROM audit_events ae WHERE ae.subject_id = ar.content_item_id AND ae.action = 'content.approval_reminded' AND ae.after->>'approval_id' = ar.id::text) AS reminded
            FROM approval_requests ar LEFT JOIN tenant_people() p ON p.membership_id = ar.decided_by WHERE ar.content_item_id = ? ORDER BY ar.requested_at DESC LIMIT 1", [$item->id]);
        $can['remind'] = $can['remind'] && $item->approval !== null && ! $item->approval->reminded;
        $item->can = $can;
        $item->comments = $item->approval === null ? [] : DB::select('SELECT ac.id, ac.body, ac.created_at, p.name AS author, p.audience
            FROM approval_comments ac JOIN approval_requests ar ON ar.id = ac.approval_request_id JOIN tenant_people() p ON p.membership_id = ac.author_id
            WHERE ar.content_item_id = ? ORDER BY ac.created_at', [$item->id]);
        $item->history = $this->history($item->id, $client);
        $item->results = $this->results($item->id);
        if (! $client) {
            $item->attempts = DB::select('SELECT pa.content_variant_id, cv.platform_code, pa.attempt_no, pa.outcome, pa.error_message, pa.attempted_at FROM publish_attempts pa
                JOIN content_variants cv ON cv.id = pa.content_variant_id WHERE cv.content_item_id = ? ORDER BY pa.attempted_at', [$item->id]);
        }

        return response()->json($item);
    }

    /**
     * PUB-05: quién hizo qué y cuándo. El cliente solo ve los pasos de la aprobación y la publicación.
     *
     * @return list<object>
     */
    private function history(string $itemId, bool $client): array
    {
        $rows = DB::select("SELECT ae.action, ae.occurred_at AS at, p.name AS actor, ae.before, ae.after FROM audit_events ae LEFT JOIN tenant_people() p ON p.membership_id = ae.actor_id
              WHERE ae.subject_type = 'content_item' AND ae.subject_id = ?
            UNION ALL
            SELECT 'variant.submitted', cv.submitted_at, NULL, NULL, jsonb_build_object('platform', cv.platform_code) FROM content_variants cv WHERE cv.content_item_id = ? AND cv.submitted_at IS NOT NULL AND (cv.published_at IS NULL OR cv.published_at > cv.submitted_at)
            UNION ALL
            SELECT 'variant.published', cv.published_at, NULL, NULL, jsonb_build_object('platform', cv.platform_code) FROM content_variants cv WHERE cv.content_item_id = ? AND cv.published_at IS NOT NULL
            ORDER BY 2", [$itemId, $itemId, $itemId]);
        if ($client) {
            $rows = array_values(array_filter($rows, fn ($r) => in_array($r->action, ['content.approval_requested', 'content.approved', 'content.changes_requested', 'variant.published'], true)));
        }
        foreach ($rows as $r) {
            $before = json_decode($r->before ?? 'null', true) ?: [];
            $after = json_decode($r->after ?? 'null', true) ?: [];
            // Solo lo que se muestra: nunca el detalle interno de la auditoría.
            $r->detail = ['from' => $before['scheduled_at'] ?? null, 'to' => $after['scheduled_at'] ?? null, 'platform' => $after['platform'] ?? null];
            unset($r->before, $r->after);
        }

        return $rows;
    }

    /**
     * PUB-05: último dato de cada métrica por red. Las que la red no entrega van en null, nunca en cero.
     *
     * @return array{totals:array<string,float|null>,updated_on:string,demo:bool}|null
     */
    private function results(string $itemId): ?array
    {
        $rows = DB::select('SELECT DISTINCT ON (ep.id, pm.metric_code) md.common_code, pm.value::float AS value, pm.metric_on
            FROM content_variants cv JOIN external_posts ep ON ep.content_variant_id = cv.id OR ep.id = cv.external_post_ref
            JOIN post_metrics_daily pm ON pm.external_post_id = ep.id JOIN metric_definitions md ON md.code = pm.metric_code
            WHERE cv.content_item_id = ? ORDER BY ep.id, pm.metric_code, pm.metric_on DESC', [$itemId]);
        if ($rows === []) {
            return null;
        }
        $totals = array_fill_keys(['reach', 'interactions', 'clicks', 'saves'], null);
        foreach ($rows as $r) {
            if (array_key_exists((string) $r->common_code, $totals)) {
                $totals[$r->common_code] = ($totals[$r->common_code] ?? 0) + $r->value;
            }
        }

        return ['totals' => $totals, 'updated_on' => max(array_column($rows, 'metric_on')), 'demo' => DataOrigin::hasSamples('sa.id IN (SELECT social_account_id FROM content_variants WHERE content_item_id = ?)', [$itemId])];
    }

    /**
     * Lo que esta persona puede hacer con esta publicación en su estado actual. La interfaz lo muestra; cada acción lo vuelve a validar.
     *
     * @return array<string,bool>
     */
    private function abilities(object $item): array
    {
        $edit = Gate::allows('content.edit', [$item]);
        $schedule = Gate::allows('content.schedule', [$item]);
        $open = ! in_array($item->status, ['publishing', 'published', 'partially_published', 'cancelled'], true);

        return [
            'edit' => $edit && $open,
            'move' => $schedule && in_array($item->status, ['draft', 'scheduled', 'pending_approval', 'changes_requested'], true),
            'schedule' => $schedule && $item->status === 'draft',
            'cancel' => $schedule && $open,
            'delete' => $open && Gate::allows('content.delete', [$item]),
            'duplicate' => $edit,
            'request_approval' => $edit && in_array($item->status, ['draft', 'changes_requested'], true),
            'remind' => $edit && $item->status === 'pending_approval',
            'decide' => $item->status === 'pending_approval' && Gate::allows('content.decide', [$item]),
            'restore' => $item->status === 'cancelled' && $schedule,
        ];
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);
        $this->needBrand('content.create', $data['brand_id'], 'work');
        $id = DB::selectOne('INSERT INTO content_items (tenant_id, brand_id, title, base_text, first_comment, approval_required, schedule_mode, created_by, ai_generated)
            VALUES (?,?,?,?,?,?,?,?,?) RETURNING id', [$this->access()->tenantId, $data['brand_id'], $data['title'], $data['base_text'] ?? '', $data['first_comment'] ?? null,
            ($data['approval_required'] ?? false) ? 'true' : 'false', 'draft', $this->access()->membershipId, ($data['ai_generated'] ?? false) ? 'true' : 'false'])->id;
        $this->syncVariants($id, $data);
        $this->syncExtras($id, $data);
        Audit::log('content.created', 'content_item', $id, null, ['title' => $data['title']]);

        return response()->json($this->item($id), 201);
    }

    public function update(Request $request, string $content): JsonResponse
    {
        $item = $this->item($content);
        Gate::authorize('content.edit', [$item]);
        abort_if(in_array($item->status, ['publishing', 'published', 'partially_published'], true), 422, 'Una publicación ya publicada no se puede editar.');
        $data = $this->validated($request, $item->brand_id) + $request->validate(['lock_version' => ['required', 'integer']]);
        $approval = (bool) ($data['approval_required'] ?? $item->approval_required);
        $requests = DB::selectOne("SELECT count(*) AS n, count(*) FILTER (WHERE status IN ('pending','approved')) AS live FROM approval_requests WHERE content_item_id = ?", [$item->id]);
        // Una vez pedida la aprobación, solo quien aprueba contenido puede dispensarla.
        abort_if($item->approval_required && ! $approval && $requests->n > 0 && ! $this->access()->canBrand('content.approve', $item->brand_id, 'manage'), 422,
            'La aprobación del cliente ya se pidió. Solo un administrador puede quitarla.');
        $n = DB::update('UPDATE content_items SET title = ?, base_text = ?, first_comment = ?, approval_required = ?, ai_generated = ? WHERE id = ? AND lock_version = ?',
            [$data['title'], $data['base_text'] ?? '', $data['first_comment'] ?? null, self::b($approval),
                self::b($data['ai_generated'] ?? $item->ai_generated), $item->id, $data['lock_version']]);
        abort_if($n === 0, 409, 'Otra persona cambió esta publicación. Recarga para ver la versión actual.');
        $this->syncVariants($item->id, $data);
        $this->syncExtras($item->id, $data);
        // Lo aprobado es exactamente lo que se publica: cualquier edición anula la aprobación pendiente o concedida, aunque esté en borrador.
        if ($requests->live > 0) {
            $this->voidApproval($item->id);
        }
        if ($item->status === 'scheduled' && ! $approval) {
            // Sigue programada: las redes editadas conservan su lugar en la cola de publicación.
            $this->assertFutureDates($item->id);
            $this->assertPublishable($item);
            DB::update("UPDATE content_variants SET status = 'scheduled' WHERE content_item_id = ? AND status = 'draft'", [$item->id]);
        } elseif ($item->status !== 'draft') {
            DB::update("UPDATE content_variants SET status = 'draft', next_retry_at = NULL WHERE content_item_id = ? AND status IN ('scheduled','retrying','failed')", [$item->id]);
            DB::update("UPDATE content_items SET status = 'draft' WHERE id = ?", [$item->id]);
        }
        Audit::log('content.updated', 'content_item', $item->id);

        return response()->json($this->item($item->id));
    }

    /**
     * PUB-04: mover en el calendario (arrastrar). La fecha recibida es la de la primera red; las demás conservan
     * su diferencia de días y horas, calculada en la zona horaria de la marca.
     */
    public function move(Request $request, string $content): JsonResponse
    {
        $item = $this->item($content);
        Gate::authorize('content.schedule', [$item]);
        $data = $request->validate(['scheduled_at' => ['required', 'date', 'after:now']], ['scheduled_at.after' => 'Elige una fecha y hora futuras.']);
        abort_unless(in_array($item->status, ['draft', 'scheduled', 'pending_approval', 'changes_requested'], true), 422, 'Esta publicación ya no se puede mover.');
        $before = DB::selectOne('SELECT min(scheduled_at) AS at FROM content_variants WHERE content_item_id = ?', [$item->id])->at;
        DB::update("UPDATE content_variants cv SET scheduled_at = coalesce(
                ((cv.scheduled_at AT TIME ZONE b.timezone) + ((?::timestamptz AT TIME ZONE b.timezone) - (?::timestamptz AT TIME ZONE b.timezone))) AT TIME ZONE b.timezone, ?::timestamptz)
            FROM brands b WHERE b.id = ? AND cv.content_item_id = ? AND cv.status IN ('draft','scheduled')", [$data['scheduled_at'], $before, $data['scheduled_at'], $item->brand_id, $item->id]);
        if ($before !== null) {
            DB::update("UPDATE content_recurrences cr SET next_run_at = cr.next_run_at + (?::timestamptz - ?::timestamptz),
                  by_weekday = CASE WHEN cr.frequency = 'weekly' THEN ARRAY[extract(isodow FROM ?::timestamptz AT TIME ZONE b.timezone)::smallint] END,
                  by_monthday = CASE WHEN cr.frequency = 'monthly' THEN extract(day FROM ?::timestamptz AT TIME ZONE b.timezone)::smallint END, local_time = (?::timestamptz AT TIME ZONE b.timezone)::time
                FROM brands b WHERE b.id = ? AND cr.content_item_id = ?", [$data['scheduled_at'], $before, $data['scheduled_at'], $data['scheduled_at'], $data['scheduled_at'], $item->brand_id, $item->id]);
        }
        DB::update('UPDATE content_items SET updated_at = now() WHERE id = ?', [$item->id]);   // sube lock_version: avisa a quien esté editando
        Audit::log('content.moved', 'content_item', $item->id, ['scheduled_at' => $before], $data);

        return response()->json(['ok' => true, 'previous_at' => $before]);
    }

    public function schedule(string $content): JsonResponse
    {
        $item = $this->item($content);
        Gate::authorize('content.schedule', [$item]);
        abort_unless(in_array($item->status, ['draft', 'scheduled'], true), 422, 'Esta publicación no se puede programar en su estado actual.');
        $this->assertApproved($item);
        $this->assertFutureDates($item->id);
        $this->assertPublishable($item);
        DB::update("UPDATE content_variants SET status = 'scheduled' WHERE content_item_id = ? AND status = 'draft'", [$item->id]);
        DB::update("UPDATE content_items SET status = 'scheduled', schedule_mode = 'scheduled' WHERE id = ?", [$item->id]);
        Audit::log('content.scheduled', 'content_item', $item->id);

        return response()->json($this->item($item->id));
    }

    /** Encola el envío a cada red. «Publicada» solo aparece cuando la red confirma. */
    public function publishNow(string $content, ConnectorRegistry $registry, Readiness $readiness): JsonResponse
    {
        $item = $this->item($content);
        Gate::authorize('content.schedule', [$item]);
        abort_unless(in_array($item->status, ['draft', 'scheduled'], true), 422, 'Esta publicación no se puede publicar en su estado actual.');
        $this->assertApproved($item);
        $variants = DB::select("SELECT id, social_account_id FROM content_variants WHERE content_item_id = ? AND status IN ('draft','scheduled')", [$item->id]);
        abort_if($variants === [], 422, 'Agrega al menos una red antes de publicar.');
        $this->assertPublishable($item);
        $photos = self::hasPhotos($item->id);
        $blockers = array_values(array_filter(array_map(fn ($v) => $readiness->blocker($v->social_account_id, $photos), $variants)));
        // Si ninguna red puede publicar no se intenta: la publicación queda como estaba y se explica qué falta.
        if (count($blockers) === count($variants)) {
            return response()->json(['message' => implode(' ', array_unique(array_column($blockers, 'message'))), 'code' => $blockers[0]['code'], 'blockers' => $blockers], 422);
        }
        DB::update("UPDATE content_variants SET status = 'scheduled', scheduled_at = now() WHERE content_item_id = ? AND status IN ('draft','scheduled')", [$item->id]);
        DB::update("UPDATE content_items SET status = 'publishing', schedule_mode = 'now' WHERE id = ?", [$item->id]);
        $demo = $registry->forcesFake();
        Audit::log('content.published_now', 'content_item', $item->id, null, ['demo' => $demo]);
        // La llamada a cada red ocurre con todo lo anterior ya guardado, nunca dentro de una transacción abierta.
        TenantContext::afterCommitting(function () use ($variants) {
            foreach ($variants as $v) {
                PublishVariantJob::dispatch($this->access()->tenantId, $v->id)->onQueue('publishing');
            }
        });
        $fresh = $this->item($item->id);

        return response()->json(['item' => $fresh, 'demo' => $demo, 'message' => match ($fresh->status) {
            'published' => $demo ? 'Prueba automática: no se publicó en ninguna red.' : 'Publicada: la red confirmó la publicación.',
            'partially_published' => 'Se publicó en algunas redes. Revisa las que fallaron.',
            'failed' => 'No se pudo publicar. Revisa el motivo en cada red.',
            default => 'Enviando a las redes. Te mostraremos cuando cada una confirme.',
        }]);
    }

    public function cancel(string $content): JsonResponse
    {
        $item = $this->item($content);
        Gate::authorize('content.schedule', [$item]);
        abort_if(in_array($item->status, ['published', 'publishing', 'partially_published', 'cancelled'], true), 422, 'Esta publicación ya no se puede cancelar.');
        $before = $this->snapshot($item);
        $this->cancelPending($item->id);
        DB::update("UPDATE content_items SET status = 'cancelled' WHERE id = ?", [$item->id]);
        Audit::log('content.cancelled', 'content_item', $item->id, $before);

        return response()->json(['ok' => true, 'undo' => "/content/{$item->id}/restore"]);
    }

    /** «Deshacer» de cancelar o eliminar: devuelve el estado anterior de la publicación, de cada red y de la aprobación. */
    public function restore(string $content): JsonResponse
    {
        $item = $this->item($content, true);
        Gate::authorize($item->deleted_at !== null ? 'content.delete' : 'content.schedule', [$item]);
        abort_unless($item->status === 'cancelled' || $item->deleted_at !== null, 422, 'No hay nada que deshacer.');
        $event = DB::selectOne("SELECT before FROM audit_events WHERE subject_type = 'content_item' AND subject_id = ? AND action IN ('content.cancelled','content.deleted')
            ORDER BY occurred_at DESC LIMIT 1", [$item->id]);
        $before = json_decode($event->before ?? '{}', true) ?: [];
        $status = $before['status'] ?? 'draft';
        $variants = DB::select("SELECT id, scheduled_at FROM content_variants WHERE content_item_id = ? AND status = 'cancelled'", [$item->id]);
        $late = array_filter($variants, fn ($v) => $v->scheduled_at === null || strtotime($v->scheduled_at) <= time()) !== [];
        // Si la hora ya pasó no se reprograma sola: saldría de inmediato.
        if ($status === 'scheduled' && $late) {
            $status = 'draft';
        }
        foreach ($variants as $v) {
            $was = $before['variants'][$v->id] ?? 'draft';
            // Un reintento interrumpido no se retoma solo: queda en la cola como fallido.
            $was = match (true) {
                $was === 'retrying' => 'failed', $was === 'scheduled' && $status === 'draft' => 'draft', default => $was
            };
            DB::update('UPDATE content_variants SET status = ? WHERE id = ?', [$was, $v->id]);
        }
        if (isset($before['approval_id'])) {
            DB::update("UPDATE approval_requests SET status = 'pending' WHERE id = ? AND status = 'cancelled'", [$before['approval_id']]);
        }
        DB::update('UPDATE content_items SET status = ?, deleted_at = NULL WHERE id = ?', [$status, $item->id]);
        Audit::log('content.restored', 'content_item', $item->id, null, ['status' => $status]);

        return response()->json(['ok' => true, 'status' => $status]);
    }

    public function destroy(string $content): JsonResponse
    {
        $item = $this->item($content);
        Gate::authorize('content.delete', [$item]);
        abort_if(in_array($item->status, ['published', 'publishing', 'partially_published'], true), 422, 'Una publicación ya publicada no se elimina desde Plannio.');
        $before = $this->snapshot($item);
        $this->cancelPending($item->id);
        DB::update("UPDATE content_items SET status = 'cancelled', deleted_at = now() WHERE id = ?", [$item->id]);
        Audit::log('content.deleted', 'content_item', $item->id, $before + ['title' => $item->title]);

        return response()->json(['ok' => true, 'undo' => "/content/{$item->id}/restore"]);
    }

    /**
     * PUB-06: duplicar en la misma marca crea un borrador una semana después, con textos, archivos y opciones por red.
     * EQP-05: hacia otras marcas conserva fecha y texto, usa las cuentas de cada marca y avisa las redes que no tiene conectadas.
     */
    public function duplicate(Request $request, string $content, ContentCopier $copier): JsonResponse
    {
        $item = $this->item($content);
        Gate::authorize('content.view', [$item]);
        $data = $request->validate(['brand_ids' => ['sometimes', 'array', 'min:1', 'max:25'], 'brand_ids.*' => ['uuid']]);
        $created = [];
        $skipped = [];
        foreach (array_unique($data['brand_ids'] ?? [$item->brand_id]) as $brandId) {
            $this->needBrand('content.create', $brandId, 'work');
            $brand = DB::selectOne('SELECT name, timezone FROM brands WHERE id = ?', [$brandId]);
            $copy = $copier->copy($item, $brandId, $this->access()->membershipId, mb_substr($item->title, 0, 192).' (copia)',
                $brandId === $item->brand_id ? fn (?string $at) => self::nextWeek($at, $brand->timezone) : fn (?string $at) => $at);
            $created[] = $copy['id'];
            foreach ($copy['skipped'] as $platform) {
                $skipped[] = ['brand_id' => $brandId, 'brand_name' => $brand->name, 'platform' => $platform];
            }
            Audit::log('content.duplicated', 'content_item', $copy['id'], null, ['from' => $item->id]);
        }

        return response()->json(['ids' => $created, 'skipped' => $skipped], 201);
    }

    /** Siete días después a la misma hora local; si aún queda en el pasado, avanza semana a semana. */
    private static function nextWeek(?string $at, string $timezone): ?string
    {
        if ($at === null) {
            return null;
        }
        $d = (new \DateTimeImmutable($at))->setTimezone(new \DateTimeZone($timezone));
        do {
            $d = $d->modify('+7 days');
        } while ($d <= new \DateTimeImmutable);

        return $d->format(DATE_ATOM);
    }

    // ---- APR-01/02 Aprobaciones ---------------------------------------------------------
    public function requestApproval(string $content): JsonResponse
    {
        $item = $this->item($content);
        Gate::authorize('content.edit', [$item]);
        abort_unless(in_array($item->status, ['draft', 'changes_requested'], true), 422, 'Solo se envían a aprobación los borradores.');
        abort_if(DB::selectOne('SELECT 1 AS x FROM content_variants WHERE content_item_id = ?', [$item->id]) === null, 422, 'Agrega al menos una red antes de pedir aprobación.');
        DB::update("UPDATE approval_requests SET status = 'cancelled' WHERE content_item_id = ? AND status = 'pending'", [$item->id]);
        $id = DB::selectOne('INSERT INTO approval_requests (tenant_id, content_item_id, requested_by) VALUES (?,?,?) RETURNING id',
            [$this->access()->tenantId, $item->id, $this->access()->membershipId])->id;
        DB::update("UPDATE content_items SET status = 'pending_approval', approval_required = true WHERE id = ?", [$item->id]);
        Notify::brand($item->brand_id, ['approve'], 'approval_requested', 'Tienes una publicación por aprobar', $item->title, '/portal/aprobar');
        Audit::log('content.approval_requested', 'content_item', $item->id);

        return response()->json(['approval_id' => $id], 201);
    }

    /** PUB-05: recordatorio por correo a los clientes aprobadores de la marca, una sola vez por solicitud. */
    public function remind(string $content, MailProvider $mail): JsonResponse
    {
        $item = $this->item($content);
        Gate::authorize('content.edit', [$item]);
        $ar = DB::selectOne("SELECT id FROM approval_requests WHERE content_item_id = ? AND status = 'pending' FOR UPDATE", [$item->id]);
        abort_if($ar === null, 422, 'Esta publicación no está esperando aprobación.');
        abort_if(DB::selectOne("SELECT 1 AS x FROM audit_events WHERE subject_id = ? AND action = 'content.approval_reminded' AND after->>'approval_id' = ?", [$item->id, $ar->id]) !== null, 422, 'El recordatorio ya se envió.');
        $people = DB::select("SELECT p.name, p.email FROM brand_members bm JOIN tenant_people() p ON p.membership_id = bm.membership_id WHERE bm.brand_id = ? AND bm.access = 'approve' AND p.status = 'active'", [$item->brand_id]);
        abort_if($people === [], 422, 'Esta marca no tiene un cliente que apruebe. Invítalo desde Equipo.');
        $brand = DB::selectOne('SELECT name FROM brands WHERE id = ?', [$item->brand_id])->name;
        $url = rtrim((string) config('plannio.urls.app'), '/').'/portal/aprobar';
        try {
            foreach ($people as $p) {
                $mail->send($p->email, "$brand: tienes una publicación por aprobar", "Hola, {$p->name}:\n\nLa publicación «{$item->title}» de $brand espera tu aprobación.\n\nRevísala aquí: $url\n", $this->access()->tenantId);
            }
        } catch (\Throwable $e) {
            report($e);
            abort(502, 'No pudimos enviar el correo. Inténtalo de nuevo en unos minutos.');
        }
        Notify::brand($item->brand_id, ['approve'], 'approval_reminder', 'Recordatorio: tienes una publicación por aprobar', $item->title, '/portal/aprobar');
        Audit::log('content.approval_reminded', 'content_item', $item->id, null, ['approval_id' => $ar->id]);

        return response()->json(['ok' => true, 'sent' => count($people)]);
    }

    public function pendingApprovals(): JsonResponse
    {
        $this->need('brands.view');
        [$where, $args] = $this->access()->brandFilter('ci.brand_id');
        $rows = DB::select("SELECT ar.id AS approval_id, ci.id, ci.brand_id, b.name AS brand_name, b.color AS brand_color, ci.title, ci.base_text, ar.requested_at,
              (SELECT min(cv.scheduled_at) FROM content_variants cv WHERE cv.content_item_id = ci.id) AS scheduled_at,
              (SELECT coalesce(json_agg(DISTINCT cv.platform_code), '[]'::json) FROM content_variants cv WHERE cv.content_item_id = ci.id) AS platforms,
              (SELECT coalesce(json_agg(json_build_object('id', ma.id, 'kind', ma.kind, 'name', ma.name) ORDER BY cim.position), '[]'::json)
                 FROM content_item_media cim JOIN media_assets ma ON ma.id = cim.media_asset_id AND ma.deleted_at IS NULL WHERE cim.content_item_id = ci.id) AS media
            FROM approval_requests ar JOIN content_items ci ON ci.id = ar.content_item_id JOIN brands b ON b.id = ci.brand_id
            WHERE ar.status = 'pending' AND ci.deleted_at IS NULL AND $where ORDER BY ar.requested_at", $args);
        foreach ($rows as $r) {
            $r->platforms = json_decode($r->platforms);
            $r->media = json_decode($r->media);
            $r->can_decide = Gate::allows('content.decide', [$r]);
        }

        return response()->json(['data' => $rows]);
    }

    public function approve(string $content): JsonResponse
    {
        $item = $this->item($content);
        Gate::authorize('content.decide', [$item]);
        $ar = DB::selectOne("SELECT id, requested_by FROM approval_requests WHERE content_item_id = ? AND status = 'pending' FOR UPDATE", [$item->id]);
        abort_if($ar === null, 422, 'Esta publicación no está pendiente de aprobación.');
        DB::update("UPDATE approval_requests SET status = 'approved', decided_at = now(), decided_by = ? WHERE id = ?", [$this->access()->membershipId, $ar->id]);
        $future = (int) DB::selectOne('SELECT count(*) AS n FROM content_variants WHERE content_item_id = ? AND scheduled_at > now()', [$item->id])->n;
        $total = (int) DB::selectOne('SELECT count(*) AS n FROM content_variants WHERE content_item_id = ?', [$item->id])->n;
        if ($total > 0 && $future === $total) {
            DB::update("UPDATE content_variants SET status = 'scheduled' WHERE content_item_id = ? AND status = 'draft'", [$item->id]);
            DB::update("UPDATE content_items SET status = 'scheduled' WHERE id = ?", [$item->id]);
        } else {
            DB::update("UPDATE content_items SET status = 'draft' WHERE id = ?", [$item->id]);   // aprobada, falta fecha
        }
        Notify::membership($ar->requested_by, 'content_approved', 'El cliente aprobó una publicación', $item->title, '/app/calendario');
        Audit::log('content.approved', 'content_item', $item->id);

        return response()->json(['ok' => true, 'status' => DB::selectOne('SELECT status FROM content_items WHERE id = ?', [$item->id])->status]);
    }

    public function requestChanges(Request $request, string $content): JsonResponse
    {
        $item = $this->item($content);
        Gate::authorize('content.decide', [$item]);
        $data = $request->validate(['comment' => ['required', 'string', 'min:3', 'max:4000']], ['comment.required' => 'Cuéntale a la agencia qué cambiar.', 'comment.min' => 'Cuéntale a la agencia qué cambiar.']);
        $ar = DB::selectOne("SELECT id, requested_by FROM approval_requests WHERE content_item_id = ? AND status = 'pending' FOR UPDATE", [$item->id]);
        abort_if($ar === null, 422, 'Esta publicación no está pendiente de aprobación.');
        DB::update("UPDATE approval_requests SET status = 'changes_requested', decided_at = now(), decided_by = ? WHERE id = ?", [$this->access()->membershipId, $ar->id]);
        DB::insert('INSERT INTO approval_comments (tenant_id, approval_request_id, author_id, body) VALUES (?,?,?,?)', [$this->access()->tenantId, $ar->id, $this->access()->membershipId, $data['comment']]);
        DB::update("UPDATE content_items SET status = 'changes_requested' WHERE id = ?", [$item->id]);
        Notify::membership($ar->requested_by, 'changes_requested', 'El cliente pidió cambios', $item->title, '/app/calendario');
        Audit::log('content.changes_requested', 'content_item', $item->id);

        return response()->json(['ok' => true]);
    }

    public function comment(Request $request, string $content): JsonResponse
    {
        $item = $this->item($content);
        Gate::authorize('content.view', [$item]);
        $data = $request->validate(['body' => ['required', 'string', 'min:1', 'max:4000']]);
        $ar = DB::selectOne('SELECT id FROM approval_requests WHERE content_item_id = ? ORDER BY requested_at DESC LIMIT 1', [$item->id]);
        abort_if($ar === null, 422, 'Los comentarios se abren al pedir la aprobación del cliente.');
        DB::insert('INSERT INTO approval_comments (tenant_id, approval_request_id, author_id, body) VALUES (?,?,?,?)', [$this->access()->tenantId, $ar->id, $this->access()->membershipId, $data['body']]);

        return response()->json(['ok' => true], 201);
    }

    // ---- PUB-07 Cola de publicación y reintentos ----------------------------------------
    public function queue(): JsonResponse
    {
        $this->need('content.schedule');
        [$where, $args] = $this->access()->brandFilter('ci.brand_id');
        $rows = DB::select("SELECT cv.id, cv.content_item_id, ci.title, b.name AS brand_name, cv.platform_code, cv.status, cv.attempts, cv.max_attempts,
              cv.next_retry_at, cv.scheduled_at, cv.last_error, cv.submitted_at, cv.platform_status
            FROM content_variants cv JOIN content_items ci ON ci.id = cv.content_item_id JOIN brands b ON b.id = ci.brand_id
            WHERE cv.status IN ('retrying','failed','publishing') AND ci.deleted_at IS NULL AND $where
            ORDER BY (cv.status = 'failed') DESC, cv.next_retry_at NULLS LAST LIMIT 200", $args);

        return response()->json(['data' => $rows, 'retry_minutes' => [1, 3, 9, 27, 81], 'max_attempts' => (int) config('plannio.publishing.max_attempts')]);
    }

    public function retry(string $variant, Readiness $readiness): JsonResponse
    {
        $v = DB::selectOne('SELECT cv.id, cv.status, cv.attempts, cv.max_attempts, cv.social_account_id, ci.id AS item_id, ci.brand_id FROM content_variants cv JOIN content_items ci ON ci.id = cv.content_item_id WHERE cv.id = ?', [self::uuidOr404($variant)]);
        abort_if($v === null, 404, 'No encontramos esta publicación.');
        Gate::authorize('content.schedule', [$v]);
        abort_unless(in_array($v->status, ['failed', 'retrying'], true), 422, 'Esta publicación no está en la cola de reintentos.');
        // Reintento manual: concede un intento más (los automáticos siguen limitados a 5; la base admite hasta 10 en total).
        abort_if($v->attempts >= 10, 422, 'Esta publicación agotó sus intentos. Duplícala para volver a publicarla.');
        $blocker = $readiness->blocker($v->social_account_id);
        abort_if($blocker !== null, 422, $blocker['message'] ?? '');
        DB::update("UPDATE content_variants SET status = 'retrying', max_attempts = greatest(max_attempts, least(attempts + 1, 10)), next_retry_at = now(), last_error = NULL, submitted_at = NULL, platform_ref = NULL, platform_status = NULL, next_check_at = NULL WHERE id = ?", [$v->id]);
        DB::update("UPDATE content_items SET status = 'publishing' WHERE id = ?", [$v->item_id]);
        Audit::log('content.retry_requested', 'content_variant', $v->id);
        TenantContext::afterCommitting(fn () => PublishVariantJob::dispatch($this->access()->tenantId, $v->id)->onQueue('publishing'));

        return response()->json(['ok' => true]);
    }

    // -------------------------------------------------------------------------------------
    private function item(string $id, bool $withDeleted = false): object
    {
        $row = DB::selectOne('SELECT * FROM content_items WHERE id = ?'.($withDeleted ? '' : ' AND deleted_at IS NULL'), [self::uuidOr404($id)]);
        abort_if($row === null, 404, 'No encontramos esta publicación.');

        return $row;
    }

    /** @return array{status:string,variants:array<string,string>,approval_id?:string} lo necesario para deshacer */
    private function snapshot(object $item): array
    {
        $approval = DB::selectOne("SELECT id FROM approval_requests WHERE content_item_id = ? AND status = 'pending'", [$item->id]);

        return ['status' => $item->status, 'variants' => array_column(DB::select('SELECT id, status FROM content_variants WHERE content_item_id = ?', [$item->id]), 'status', 'id')]
            + ($approval === null ? [] : ['approval_id' => $approval->id]);
    }

    private function cancelPending(string $itemId): void
    {
        DB::update("UPDATE content_variants SET status = 'cancelled', next_retry_at = NULL WHERE content_item_id = ? AND status <> 'published'", [$itemId]);
        DB::update("UPDATE approval_requests SET status = 'cancelled' WHERE content_item_id = ? AND status = 'pending'", [$itemId]);
    }

    /**
     * Deja sin efecto la aprobación. La decisión del cliente no se borra: queda en el historial y una solicitud
     * anulada posterior indica que el contenido cambió y hay que volver a pedirla.
     */
    private function voidApproval(string $itemId): void
    {
        if (DB::update("UPDATE approval_requests SET status = 'cancelled' WHERE content_item_id = ? AND status = 'pending'", [$itemId]) === 0) {
            DB::insert("INSERT INTO approval_requests (tenant_id, content_item_id, requested_by, status) VALUES (?,?,?,'cancelled')", [$this->access()->tenantId, $itemId, $this->access()->membershipId]);
        }
    }

    private function assertFutureDates(string $itemId): void
    {
        $variants = DB::select("SELECT scheduled_at FROM content_variants WHERE content_item_id = ? AND status <> 'cancelled'", [$itemId]);
        abort_if($variants === [], 422, 'Agrega al menos una red antes de programar.');
        foreach ($variants as $v) {
            abort_if($v->scheduled_at === null || strtotime($v->scheduled_at) <= time(), 422, 'Todas las redes necesitan fecha y hora futuras.');
        }
    }

    /** programada → en proceso → enviada → confirmada: cuatro momentos distintos que la persona ve por separado. */
    private static function stage(object $v): string
    {
        return match (true) {
            $v->status === 'published' => 'confirmed',
            $v->status === 'publishing' && $v->submitted_at !== null => 'submitted',
            $v->status === 'publishing' => 'sending',
            default => $v->status,
        };
    }

    /** Última revisión antes de programar o publicar: cuenta vigente, longitud del texto y opciones obligatorias. */
    private function assertPublishable(object $item): void
    {
        $media = DB::select('SELECT ma.kind, f.size_bytes, ma.duration_seconds::float AS duration FROM content_item_media cim JOIN media_assets ma ON ma.id = cim.media_asset_id JOIN files f ON f.id = ma.file_id
            WHERE cim.content_item_id = ? AND ma.deleted_at IS NULL', [$item->id]);
        foreach (DB::select("SELECT cv.platform_code, cv.format, p.name AS platform_name, p.text_limit, coalesce(cv.text_override, ci.base_text) AS text, sa.deleted_at AS account_gone,
              EXISTS (SELECT 1 FROM content_variant_tiktok_options o WHERE o.content_variant_id = cv.id) AS tiktok_ready
            FROM content_variants cv JOIN content_items ci ON ci.id = cv.content_item_id JOIN platforms p ON p.code = cv.platform_code JOIN social_accounts sa ON sa.id = cv.social_account_id
            WHERE cv.content_item_id = ? AND cv.status IN ('draft','scheduled')", [$item->id]) as $v) {
            abort_if($v->account_gone !== null, 422, "La cuenta de {$v->platform_name} ya no está conectada. Edita la publicación y elige otra.");
            abort_if($v->text_limit !== null && mb_strlen((string) $v->text) > $v->text_limit, 422, "El texto supera el límite de {$v->text_limit} caracteres de {$v->platform_name}.");
            abort_if($v->platform_code === 'tiktok' && ! $v->tiktok_ready, 422, 'Completa la privacidad y la declaración de TikTok antes de programar.');
            $problem = MediaRules::problem($v->platform_code, $v->format, $media, (string) $v->text);
            abort_if($problem !== null, 422, "{$v->platform_name}: $problem");
        }
    }

    private static function hasPhotos(string $itemId): bool
    {
        return DB::selectOne("SELECT 1 AS x FROM content_item_media cim JOIN media_assets ma ON ma.id = cim.media_asset_id WHERE cim.content_item_id = ? AND ma.kind = 'image' AND ma.deleted_at IS NULL LIMIT 1", [$itemId]) !== null;
    }

    private function assertApproved(object $item): void
    {
        if (! $item->approval_required) {
            return;
        }
        $last = DB::selectOne('SELECT status FROM approval_requests WHERE content_item_id = ? ORDER BY requested_at DESC LIMIT 1', [$item->id]);
        abort_if($last === null || $last->status !== 'approved', 422, 'Esta publicación necesita la aprobación del cliente antes de programarse.');
    }

    /** @return array<string,mixed> */
    private function validated(Request $request, ?string $brandId = null): array
    {
        return $request->validate([
            'brand_id' => [$brandId ? 'sometimes' : 'required', 'uuid'],
            'title' => ['required', 'string', 'min:2', 'max:200'], 'base_text' => ['nullable', 'string', 'max:10000'],
            'first_comment' => ['nullable', 'string', 'max:2200'], 'approval_required' => ['sometimes', 'boolean'], 'ai_generated' => ['sometimes', 'boolean'],
            'variants' => ['sometimes', 'array', 'max:20'],
            'variants.*.social_account_id' => ['required', 'uuid'], 'variants.*.format' => ['required', 'string', 'max:30'],
            'variants.*.text_override' => ['nullable', 'string', 'max:10000'], 'variants.*.scheduled_at' => ['nullable', 'date'],
            'variants.*.cta_type' => ['nullable', 'in:book,call,learn_more,order,sign_up,get_offer'], 'variants.*.cta_url' => ['nullable', 'url:https,http', 'max:500'],
            'variants.*.tiktok' => ['sometimes', 'nullable', 'array'],
            'variants.*.tiktok.privacy_level' => ['required_with:variants.*.tiktok', 'in:PUBLIC_TO_EVERYONE,MUTUAL_FOLLOW_FRIENDS,FOLLOWER_OF_CREATOR,SELF_ONLY'],
            'variants.*.tiktok.allow_comment' => ['sometimes', 'boolean'], 'variants.*.tiktok.allow_duet' => ['sometimes', 'boolean'], 'variants.*.tiktok.allow_stitch' => ['sometimes', 'boolean'],
            'variants.*.tiktok.commercial_your_brand' => ['sometimes', 'boolean'], 'variants.*.tiktok.commercial_branded_content' => ['sometimes', 'boolean'],
            'variants.*.tiktok.consent' => ['sometimes', 'boolean'],
            'same_schedule' => ['sometimes', 'boolean'], 'commercial_date_id' => ['sometimes', 'nullable', 'uuid'], 'campaign_id' => ['sometimes', 'nullable', 'uuid'],
            'recurrence' => ['sometimes', 'nullable', 'array'], 'recurrence.frequency' => ['required_with:recurrence', 'in:weekly,monthly'], 'recurrence.until_on' => ['nullable', 'date'],
            'media_asset_ids' => ['sometimes', 'array', 'max:20'], 'media_asset_ids.*' => ['uuid'],
        ], ['title.required' => 'Ponle un título a la publicación.', 'variants.*.tiktok.privacy_level.required_with' => 'Elige quién puede ver el video de TikTok.']);
    }

    /** @param array<string,mixed> $data */
    private function syncVariants(string $itemId, array $data): void
    {
        $item = DB::selectOne('SELECT brand_id FROM content_items WHERE id = ?', [$itemId]);
        if (array_key_exists('variants', $data)) {
            // Las redes que se quitan se borran, salvo que ya tengan intentos registrados: esas quedan canceladas con su historial.
            $keep = array_column($data['variants'], 'social_account_id');
            foreach (DB::select('SELECT cv.id, cv.social_account_id, EXISTS (SELECT 1 FROM publish_attempts pa WHERE pa.content_variant_id = cv.id) AS tried FROM content_variants cv WHERE cv.content_item_id = ?', [$itemId]) as $old) {
                if (! in_array($old->social_account_id, $keep, true)) {
                    DB::statement($old->tried ? "UPDATE content_variants SET status = 'cancelled', next_retry_at = NULL WHERE id = ?" : 'DELETE FROM content_variants WHERE id = ?', [$old->id]);
                }
            }
            foreach ($data['variants'] as $v) {
                // La cuenta debe ser de la misma marca: no se publica en cuentas de otra marca.
                $acc = DB::selectOne('SELECT sa.id, sa.platform_code, sa.display_name, p.text_limit, p.supports_publish FROM social_accounts sa JOIN platforms p ON p.code = sa.platform_code
                    WHERE sa.id = ? AND sa.brand_id = ? AND sa.deleted_at IS NULL', [$v['social_account_id'], $item->brand_id]);
                abort_if($acc === null, 422, 'Alguna cuenta elegida no pertenece a esta marca.');
                abort_unless($acc->supports_publish, 422, "{$acc->display_name}: esta red no admite publicaciones.");
                abort_if(DB::selectOne('SELECT 1 AS x FROM platform_formats WHERE platform_code = ? AND format = ?', [$acc->platform_code, $v['format']]) === null, 422, 'El formato elegido no existe en esa red.');
                $text = $v['text_override'] ?? ($data['base_text'] ?? '');
                abort_if($acc->text_limit !== null && mb_strlen((string) $text) > $acc->text_limit, 422, "El texto supera el límite de {$acc->text_limit} caracteres de {$acc->platform_code}.");
                abort_if(! empty($v['cta_type']) && $acc->platform_code !== 'google_business', 422, 'El botón solo existe en Google Business.');
                abort_if(! empty($v['cta_type']) && $v['cta_type'] !== 'call' && empty($v['cta_url']), 422, 'Agrega el enlace del botón de Google.');
                abort_if($acc->platform_code === 'tiktok' && empty($v['tiktok']), 422, 'TikTok exige elegir la privacidad y aceptar su declaración.');
                $vid = DB::selectOne("INSERT INTO content_variants (tenant_id, content_item_id, social_account_id, platform_code, format, text_override, cta_type, cta_url, scheduled_at, status)
                    VALUES (?,?,?,?,?,?,?,?,?::timestamptz,'draft')
                    ON CONFLICT (tenant_id, content_item_id, social_account_id) DO UPDATE SET format = EXCLUDED.format, text_override = EXCLUDED.text_override, cta_type = EXCLUDED.cta_type, cta_url = EXCLUDED.cta_url, scheduled_at = EXCLUDED.scheduled_at,
                      status = 'draft', next_retry_at = NULL, last_error = NULL, max_attempts = least(10, greatest(5, content_variants.attempts + 5))
                    RETURNING id", [$this->access()->tenantId, $itemId, $acc->id, $acc->platform_code, $v['format'], $v['text_override'] ?? null,
                    $v['cta_type'] ?? null, empty($v['cta_type']) ? null : ($v['cta_url'] ?? null), $v['scheduled_at'] ?? null])->id;
                DB::delete('DELETE FROM content_variant_tiktok_options WHERE content_variant_id = ?', [$vid]);
                if ($acc->platform_code === 'tiktok') {
                    $t = $v['tiktok'];
                    abort_unless(($t['consent'] ?? false) === true, 422, 'Debes aceptar la declaración de TikTok antes de publicar.');
                    $branded = (bool) ($t['commercial_branded_content'] ?? false);
                    $own = (bool) ($t['commercial_your_brand'] ?? false);
                    abort_if($branded && $t['privacy_level'] === 'SELF_ONLY', 422, 'El contenido de marca no puede publicarse en privado en TikTok.');
                    DB::insert('INSERT INTO content_variant_tiktok_options (tenant_id, content_variant_id, creator_nickname, privacy_level, allow_comment, allow_duet, allow_stitch,
                        is_commercial, commercial_your_brand, commercial_branded_content, consent_confirmed_at, consent_by) VALUES (?,?,?,?,?,?,?,?,?,?,now(),?)',
                        [$this->access()->tenantId, $vid, $acc->display_name, $t['privacy_level'], self::b($t['allow_comment'] ?? false), self::b($t['allow_duet'] ?? false),
                            self::b($t['allow_stitch'] ?? false), self::b($branded || $own), self::b($own), self::b($branded), $this->access()->membershipId]);
                }
            }
        }
        if (array_key_exists('media_asset_ids', $data)) {
            DB::delete('DELETE FROM content_item_media WHERE content_item_id = ?', [$itemId]);
            foreach (array_values(array_unique($data['media_asset_ids'])) as $i => $mid) {
                abort_if(DB::selectOne('SELECT 1 AS x FROM media_assets WHERE id = ? AND brand_id = ? AND deleted_at IS NULL', [$mid, $item->brand_id]) === null, 422, 'Algún archivo no pertenece a esta marca.');
                DB::insert('INSERT INTO content_item_media (tenant_id, content_item_id, media_asset_id, position) VALUES (?,?,?,?)', [$this->access()->tenantId, $itemId, $mid, $i + 1]);
            }
        }
    }

    /**
     * Campaña, fecha comercial, misma hora para todas las redes y repetición. Solo cambia lo que se envía.
     *
     * @param  array<string,mixed>  $data
     */
    private function syncExtras(string $itemId, array $data): void
    {
        $item = DB::selectOne('SELECT ci.brand_id, b.timezone FROM content_items ci JOIN brands b ON b.id = ci.brand_id WHERE ci.id = ?', [$itemId]);
        if (array_key_exists('same_schedule', $data)) {
            DB::update('UPDATE content_items SET same_schedule = ? WHERE id = ?', [self::b($data['same_schedule']), $itemId]);
        }
        if (array_key_exists('commercial_date_id', $data)) {
            abort_if($data['commercial_date_id'] !== null && DB::selectOne('SELECT 1 AS x FROM commercial_dates WHERE id = ?', [$data['commercial_date_id']]) === null, 422, 'No encontramos esa fecha comercial.');
            DB::update('UPDATE content_items SET commercial_date_id = ? WHERE id = ?', [$data['commercial_date_id'], $itemId]);
        }
        if (array_key_exists('campaign_id', $data)) {
            DB::delete('DELETE FROM campaign_items WHERE content_item_id = ?', [$itemId]);
            if ($data['campaign_id'] !== null) {
                abort_if(DB::selectOne('SELECT 1 AS x FROM campaigns WHERE id = ? AND brand_id = ?', [$data['campaign_id'], $item->brand_id]) === null, 422, 'La campaña no pertenece a esta marca.');
                DB::insert('INSERT INTO campaign_items (tenant_id, campaign_id, content_item_id) VALUES (?,?,?)', [$this->access()->tenantId, $data['campaign_id'], $itemId]);
            }
        }
        if (array_key_exists('recurrence', $data)) {
            DB::delete('DELETE FROM content_recurrences WHERE content_item_id = ?', [$itemId]);
            $first = DB::selectOne('SELECT min(scheduled_at) AS at FROM content_variants WHERE content_item_id = ?', [$itemId])->at;
            if ($data['recurrence'] !== null && $first !== null) {
                $at = (new \DateTimeImmutable($first))->setTimezone(new \DateTimeZone($item->timezone));
                $frequency = $data['recurrence']['frequency'];
                $weekly = $frequency === 'weekly';
                DB::insert('INSERT INTO content_recurrences (tenant_id, content_item_id, frequency, by_weekday, by_monthday, local_time, until_on, next_run_at) VALUES (?,?,?,?::smallint[],?,?,?,?::timestamptz)', [
                    $this->access()->tenantId, $itemId, $frequency, $weekly ? '{'.$at->format('N').'}' : null, $weekly ? null : (int) $at->format('j'), $at->format('H:i'),
                    $data['recurrence']['until_on'] ?? null, Recurrence::next($at, $frequency)->format(DATE_ATOM)]);
            }
        }
    }

    private static function b(mixed $v): string
    {
        return $v ? 'true' : 'false';
    }
}

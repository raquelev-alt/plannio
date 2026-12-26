<?php

namespace App\Http\Controllers\Agency;

use App\Http\Controllers\Controller;
use App\Integrations\ConnectorRegistry;
use App\Publishing\Jobs\PublishVariantJob;
use App\Support\Audit;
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
        $q = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date'], 'brand_id' => ['nullable', 'uuid'], 'status' => ['nullable', 'string', 'max:40']]);
        [$where, $args] = $this->access()->brandFilter('ci.brand_id');
        $sql = "SELECT ci.id, ci.brand_id, b.name AS brand_name, b.color AS brand_color, b.timezone, ci.title, ci.base_text, ci.status, ci.approval_required,
              ci.ai_generated, ci.lock_version, ci.created_at,
              (SELECT min(cv.scheduled_at) FROM content_variants cv WHERE cv.content_item_id = ci.id) AS scheduled_at,
              (SELECT coalesce(json_agg(json_build_object('id', cv.id, 'platform', cv.platform_code, 'format', cv.format, 'status', cv.status,
                 'scheduled_at', cv.scheduled_at, 'attempts', cv.attempts) ORDER BY cv.platform_code), '[]'::json)
                 FROM content_variants cv WHERE cv.content_item_id = ci.id) AS variants
            FROM content_items ci JOIN brands b ON b.id = ci.brand_id
            WHERE ci.deleted_at IS NULL AND $where";
        if (! empty($q['brand_id'])) {
            $sql .= ' AND ci.brand_id = ?';
            $args[] = $q['brand_id'];
        }
        if (! empty($q['status'])) {
            $sql .= ' AND ci.status = ?';
            $args[] = $q['status'];
        }
        if (! empty($q['from']) && ! empty($q['to'])) {
            $sql .= ' AND (EXISTS (SELECT 1 FROM content_variants cv WHERE cv.content_item_id = ci.id AND cv.scheduled_at >= ?::timestamptz AND cv.scheduled_at < ?::timestamptz)
                       OR (NOT EXISTS (SELECT 1 FROM content_variants cv WHERE cv.content_item_id = ci.id AND cv.scheduled_at IS NOT NULL) AND ci.created_at >= ?::timestamptz AND ci.created_at < ?::timestamptz))';
            array_push($args, $q['from'], $q['to'], $q['from'], $q['to']);
        }
        // El cliente solo ve lo que ya se le presentó o está en marcha (nunca borradores internos).
        if ($this->access()->isClient()) {
            $sql .= " AND ci.status NOT IN ('draft','cancelled')";
        }
        $rows = DB::select($sql.' ORDER BY scheduled_at NULLS LAST, ci.created_at DESC LIMIT 500', $args);
        foreach ($rows as $r) {
            $r->variants = json_decode($r->variants);
        }

        return response()->json(['data' => $rows]);
    }

    public function show(string $content, ConnectorRegistry $registry): JsonResponse
    {
        $item = $this->item($content);
        Gate::authorize('content.view', [$item]);
        abort_if($this->access()->isClient() && in_array($item->status, ['draft', 'cancelled'], true), 404, 'No encontramos esta publicación.');
        $item->variants = DB::select('SELECT cv.id, cv.social_account_id, cv.platform_code, cv.format, cv.text_override, cv.scheduled_at, cv.status, cv.attempts,
              cv.max_attempts, cv.next_retry_at, cv.published_at, cv.last_error, sa.display_name AS account_name, ep.permalink, ep.external_post_id
            FROM content_variants cv JOIN social_accounts sa ON sa.id = cv.social_account_id LEFT JOIN external_posts ep ON ep.id = cv.external_post_ref
            WHERE cv.content_item_id = ? ORDER BY cv.platform_code', [$item->id]);
        foreach ($item->variants as $v) {
            // Una publicación hecha con el conector de prueba nunca se presenta como real.
            $v->is_demo = $v->external_post_id !== null && str_starts_with($v->external_post_id, 'fake-');
            if ($v->is_demo) {
                $v->permalink = null;
            }
            unset($v->external_post_id);
        }
        $item->media = DB::select('SELECT ma.id, ma.name, ma.kind, cim.position FROM content_item_media cim JOIN media_assets ma ON ma.id = cim.media_asset_id WHERE cim.content_item_id = ? ORDER BY cim.position', [$item->id]);
        $item->approval = DB::selectOne('SELECT ar.id, ar.status, ar.requested_at, ar.decided_at, p.name AS decided_by_name
            FROM approval_requests ar LEFT JOIN tenant_people() p ON p.membership_id = ar.decided_by WHERE ar.content_item_id = ? ORDER BY ar.requested_at DESC LIMIT 1', [$item->id]);
        $item->comments = $item->approval === null ? [] : DB::select('SELECT ac.id, ac.body, ac.created_at, p.name AS author, p.audience
            FROM approval_comments ac JOIN approval_requests ar ON ar.id = ac.approval_request_id JOIN tenant_people() p ON p.membership_id = ac.author_id
            WHERE ar.content_item_id = ? ORDER BY ac.created_at', [$item->id]);
        if (! $this->access()->isClient()) {
            $item->attempts = DB::select('SELECT pa.content_variant_id, pa.attempt_no, pa.outcome, pa.error_message, pa.attempted_at FROM publish_attempts pa
                JOIN content_variants cv ON cv.id = pa.content_variant_id WHERE cv.content_item_id = ? ORDER BY pa.attempted_at', [$item->id]);
        }

        return response()->json($item);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);
        $this->needBrand('content.create', $data['brand_id'], 'work');
        $id = DB::selectOne('INSERT INTO content_items (tenant_id, brand_id, title, base_text, first_comment, approval_required, schedule_mode, created_by, ai_generated)
            VALUES (?,?,?,?,?,?,?,?,?) RETURNING id', [$this->access()->tenantId, $data['brand_id'], $data['title'], $data['base_text'] ?? '', $data['first_comment'] ?? null,
            ($data['approval_required'] ?? false) ? 'true' : 'false', 'draft', $this->access()->membershipId, ($data['ai_generated'] ?? false) ? 'true' : 'false'])->id;
        $this->syncVariants($id, $data);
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

    public function publishNow(string $content, ConnectorRegistry $registry): JsonResponse
    {
        $item = $this->item($content);
        Gate::authorize('content.schedule', [$item]);
        abort_unless(in_array($item->status, ['draft', 'scheduled'], true), 422, 'Esta publicación no se puede publicar en su estado actual.');
        $this->assertApproved($item);
        $variants = DB::select("SELECT id, platform_code FROM content_variants WHERE content_item_id = ? AND status IN ('draft','scheduled')", [$item->id]);
        abort_if($variants === [], 422, 'Agrega al menos una red antes de publicar.');
        $this->assertPublishable($item);
        DB::update("UPDATE content_variants SET status = 'scheduled', scheduled_at = now() WHERE content_item_id = ? AND status IN ('draft','scheduled')", [$item->id]);
        DB::update("UPDATE content_items SET status = 'publishing', schedule_mode = 'now' WHERE id = ?", [$item->id]);
        $demo = false;
        foreach ($variants as $v) {
            $settings = (array) DB::selectOne('SELECT * FROM integration_settings WHERE platform_code = ?', [$v->platform_code]);
            $demo = $demo || ! $registry->isLive($v->platform_code, $settings);
        }
        Audit::log('content.published_now', 'content_item', $item->id, null, ['demo' => $demo]);
        // La llamada a cada red ocurre con todo lo anterior ya guardado, nunca dentro de una transacción abierta.
        TenantContext::afterCommitting(function () use ($variants) {
            foreach ($variants as $v) {
                PublishVariantJob::dispatchSync($this->access()->tenantId, $v->id);
            }
        });

        $fresh = $this->item($item->id);
        $ok = in_array($fresh->status, ['published', 'partially_published'], true);

        return response()->json(['item' => $fresh, 'demo' => $demo, 'message' => ! $ok
            ? 'No se pudo publicar en todas las redes. Revisa la cola de reintentos.'
            : ($demo ? 'DEMO: publicación simulada con el conector de prueba. No se publicó en ninguna red.' : 'Publicación enviada.')]);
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
    public function duplicate(Request $request, string $content): JsonResponse
    {
        $item = $this->item($content);
        Gate::authorize('content.view', [$item]);
        $data = $request->validate(['brand_ids' => ['sometimes', 'array', 'min:1', 'max:25'], 'brand_ids.*' => ['uuid']]);
        $variants = DB::select('SELECT cv.id, cv.social_account_id, cv.platform_code, cv.format, cv.text_override, cv.cta_type, cv.cta_url, cv.scheduled_at,
              cv.scheduled_at + make_interval(weeks => 1 + greatest(0, floor(extract(epoch FROM now() - cv.scheduled_at) / 604800)::int)) AS next_week
            FROM content_variants cv WHERE cv.content_item_id = ?', [$item->id]);
        $created = [];
        $skipped = [];
        foreach (array_unique($data['brand_ids'] ?? [$item->brand_id]) as $brandId) {
            $this->needBrand('content.create', $brandId, 'work');
            $same = $brandId === $item->brand_id;
            $id = DB::selectOne("INSERT INTO content_items (tenant_id, brand_id, title, base_text, first_comment, approval_required, schedule_mode, same_schedule, commercial_date_id, created_by, ai_generated)
                VALUES (?,?,?,?,?,?,'draft',?,?,?,?) RETURNING id", [$this->access()->tenantId, $brandId, mb_substr($item->title, 0, 192).' (copia)', $item->base_text, $item->first_comment,
                self::b($item->approval_required), self::b($item->same_schedule), $item->commercial_date_id, $this->access()->membershipId, self::b($item->ai_generated)])->id;
            foreach ($variants as $v) {
                $account = $same ? $v->social_account_id : (DB::selectOne("SELECT id FROM social_accounts WHERE brand_id = ? AND platform_code = ? AND deleted_at IS NULL AND status IN ('connected','expiring')
                    ORDER BY created_at LIMIT 1", [$brandId, $v->platform_code])->id ?? null);
                if ($account === null) {
                    $skipped[] = ['brand_id' => $brandId, 'brand_name' => DB::selectOne('SELECT name FROM brands WHERE id = ?', [$brandId])->name, 'platform' => $v->platform_code];

                    continue;
                }
                $new = DB::selectOne("INSERT INTO content_variants (tenant_id, content_item_id, social_account_id, platform_code, format, text_override, cta_type, cta_url, scheduled_at, status)
                    VALUES (?,?,?,?,?,?,?,?,?::timestamptz,'draft') ON CONFLICT (tenant_id, content_item_id, social_account_id) DO NOTHING RETURNING id", [$this->access()->tenantId, $id, $account, $v->platform_code, $v->format,
                    $v->text_override, $v->cta_type, $v->cta_url, $same ? $v->next_week : $v->scheduled_at]);
                // El consentimiento de TikTok vale para una cuenta: en otra marca se vuelve a pedir antes de programar.
                if ($same && $new !== null && $v->platform_code === 'tiktok') {
                    DB::insert('INSERT INTO content_variant_tiktok_options (tenant_id, content_variant_id, creator_nickname, privacy_level, allow_comment, allow_duet, allow_stitch, is_commercial,
                          commercial_your_brand, commercial_branded_content, consent_confirmed_at, consent_by)
                        SELECT tenant_id, ?, creator_nickname, privacy_level, allow_comment, allow_duet, allow_stitch, is_commercial, commercial_your_brand, commercial_branded_content, consent_confirmed_at, consent_by
                        FROM content_variant_tiktok_options WHERE content_variant_id = ?', [$new->id, $v->id]);
                }
            }
            $this->copyMedia($item, $id, $brandId);
            $created[] = $id;
            Audit::log('content.duplicated', 'content_item', $id, null, ['from' => $item->id]);
        }

        return response()->json(['ids' => $created, 'skipped' => $skipped], 201);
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

    public function pendingApprovals(): JsonResponse
    {
        $this->need('brands.view');
        [$where, $args] = $this->access()->brandFilter('ci.brand_id');
        $rows = DB::select("SELECT ar.id AS approval_id, ci.id, ci.brand_id, b.name AS brand_name, b.color AS brand_color, ci.title, ci.base_text, ar.requested_at,
              (SELECT min(cv.scheduled_at) FROM content_variants cv WHERE cv.content_item_id = ci.id) AS scheduled_at,
              (SELECT coalesce(json_agg(DISTINCT cv.platform_code), '[]'::json) FROM content_variants cv WHERE cv.content_item_id = ci.id) AS platforms
            FROM approval_requests ar JOIN content_items ci ON ci.id = ar.content_item_id JOIN brands b ON b.id = ci.brand_id
            WHERE ar.status = 'pending' AND ci.deleted_at IS NULL AND $where ORDER BY ar.requested_at", $args);
        foreach ($rows as $r) {
            $r->platforms = json_decode($r->platforms);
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
              cv.next_retry_at, cv.scheduled_at, cv.last_error
            FROM content_variants cv JOIN content_items ci ON ci.id = cv.content_item_id JOIN brands b ON b.id = ci.brand_id
            WHERE cv.status IN ('retrying','failed','publishing') AND ci.deleted_at IS NULL AND $where
            ORDER BY (cv.status = 'failed') DESC, cv.next_retry_at NULLS LAST LIMIT 200", $args);

        return response()->json(['data' => $rows, 'retry_minutes' => [1, 3, 9, 27, 81], 'max_attempts' => (int) config('plannio.publishing.max_attempts')]);
    }

    public function retry(string $variant): JsonResponse
    {
        $v = DB::selectOne('SELECT cv.id, cv.status, cv.attempts, cv.max_attempts, ci.id AS item_id, ci.brand_id FROM content_variants cv JOIN content_items ci ON ci.id = cv.content_item_id WHERE cv.id = ?', [self::uuidOr404($variant)]);
        abort_if($v === null, 404, 'No encontramos esta publicación.');
        Gate::authorize('content.schedule', [$v]);
        abort_unless(in_array($v->status, ['failed', 'retrying'], true), 422, 'Esta publicación no está en la cola de reintentos.');
        // Reintento manual: concede un intento más (los automáticos siguen limitados a 5; la base admite hasta 10 en total).
        abort_if($v->attempts >= 10, 422, 'Esta publicación agotó sus intentos. Duplícala para volver a publicarla.');
        DB::update("UPDATE content_variants SET status = 'retrying', max_attempts = greatest(max_attempts, least(attempts + 1, 10)), next_retry_at = now(), last_error = NULL WHERE id = ?", [$v->id]);
        DB::update("UPDATE content_items SET status = 'publishing' WHERE id = ?", [$v->item_id]);
        Audit::log('content.retry_requested', 'content_variant', $v->id);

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

    /** Copia los archivos. Hacia otra marca se crea la entrada en su biblioteca con el mismo archivo. */
    private function copyMedia(object $item, string $newId, string $brandId): void
    {
        $media = DB::select('SELECT ma.*, cim.position FROM content_item_media cim JOIN media_assets ma ON ma.id = cim.media_asset_id WHERE cim.content_item_id = ? AND ma.deleted_at IS NULL ORDER BY cim.position', [$item->id]);
        foreach ($media as $m) {
            $asset = $brandId === $item->brand_id ? $m->id : (DB::selectOne('SELECT id FROM media_assets WHERE brand_id = ? AND file_id = ? AND deleted_at IS NULL LIMIT 1', [$brandId, $m->file_id])->id
                ?? DB::selectOne('INSERT INTO media_assets (tenant_id, brand_id, file_id, source, canva_design_id, canva_page, name, kind, width, height, duration_seconds, created_by)
                    VALUES (?,?,?,?,?,?,?,?,?,?,?,?) RETURNING id', [$this->access()->tenantId, $brandId, $m->file_id, $m->source, $m->canva_design_id, $m->canva_page, $m->name, $m->kind, $m->width, $m->height,
                    $m->duration_seconds, $this->access()->membershipId])->id);
            DB::insert('INSERT INTO content_item_media (tenant_id, content_item_id, media_asset_id, position) VALUES (?,?,?,?)', [$this->access()->tenantId, $newId, $asset, $m->position]);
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

    /** Última revisión antes de programar o publicar: cuenta vigente, longitud del texto y opciones obligatorias. */
    private function assertPublishable(object $item): void
    {
        foreach (DB::select("SELECT cv.platform_code, p.name AS platform_name, p.text_limit, coalesce(cv.text_override, ci.base_text) AS text, sa.deleted_at AS account_gone,
              EXISTS (SELECT 1 FROM content_variant_tiktok_options o WHERE o.content_variant_id = cv.id) AS tiktok_ready
            FROM content_variants cv JOIN content_items ci ON ci.id = cv.content_item_id JOIN platforms p ON p.code = cv.platform_code JOIN social_accounts sa ON sa.id = cv.social_account_id
            WHERE cv.content_item_id = ? AND cv.status IN ('draft','scheduled')", [$item->id]) as $v) {
            abort_if($v->account_gone !== null, 422, "La cuenta de {$v->platform_name} ya no está conectada. Edita la publicación y elige otra.");
            abort_if($v->text_limit !== null && mb_strlen((string) $v->text) > $v->text_limit, 422, "El texto supera el límite de {$v->text_limit} caracteres de {$v->platform_name}.");
            abort_if($v->platform_code === 'tiktok' && ! $v->tiktok_ready, 422, 'Completa la privacidad y la declaración de TikTok antes de programar.');
        }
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
            'variants.*.tiktok' => ['sometimes', 'array'],
            'variants.*.tiktok.privacy_level' => ['required_with:variants.*.tiktok', 'in:PUBLIC_TO_EVERYONE,MUTUAL_FOLLOW_FRIENDS,FOLLOWER_OF_CREATOR,SELF_ONLY'],
            'variants.*.tiktok.allow_comment' => ['sometimes', 'boolean'], 'variants.*.tiktok.allow_duet' => ['sometimes', 'boolean'], 'variants.*.tiktok.allow_stitch' => ['sometimes', 'boolean'],
            'variants.*.tiktok.commercial_your_brand' => ['sometimes', 'boolean'], 'variants.*.tiktok.commercial_branded_content' => ['sometimes', 'boolean'],
            'variants.*.tiktok.consent' => ['sometimes', 'boolean'],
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
                abort_if($acc->platform_code === 'tiktok' && empty($v['tiktok']), 422, 'TikTok exige elegir la privacidad y aceptar su declaración.');
                $vid = DB::selectOne("INSERT INTO content_variants (tenant_id, content_item_id, social_account_id, platform_code, format, text_override, scheduled_at, status)
                    VALUES (?,?,?,?,?,?,?::timestamptz,'draft')
                    ON CONFLICT (tenant_id, content_item_id, social_account_id) DO UPDATE SET format = EXCLUDED.format, text_override = EXCLUDED.text_override, scheduled_at = EXCLUDED.scheduled_at,
                      status = 'draft', next_retry_at = NULL, last_error = NULL, max_attempts = least(10, greatest(5, content_variants.attempts + 5))
                    RETURNING id", [$this->access()->tenantId, $itemId, $acc->id, $acc->platform_code, $v['format'], $v['text_override'] ?? null, $v['scheduled_at'] ?? null])->id;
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

    private static function b(mixed $v): string
    {
        return $v ? 'true' : 'false';
    }
}

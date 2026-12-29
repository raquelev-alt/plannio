<?php

namespace App\Sync\Jobs;

use App\Integrations\ConnectorRegistry;
use App\Integrations\Contracts\InboxConnector;
use App\Integrations\Data\ExternalConversation;
use App\Integrations\IntegrationSettings;
use App\Support\Notify;
use App\Support\TenantContext;
use App\Support\TokenVault;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\DB;

/** INB-01 · Trae los comentarios y reseñas de una cuenta autorizada. Solo agrega: nunca borra ni reescribe lo ya guardado. */
final class SyncInboxJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, Queueable;

    public int $tries = 1;

    public int $timeout = 180;

    public int $uniqueFor = 600;

    public function __construct(public readonly string $tenantId, public readonly string $accountId) {}

    public function uniqueId(): string
    {
        return $this->accountId;
    }

    public function handle(ConnectorRegistry $registry, TokenVault $vault, IntegrationSettings $integrations): void
    {
        $ctx = TenantContext::run($this->tenantId, function () use ($registry, $vault, $integrations) {
            $a = DB::selectOne("SELECT sa.id, sa.tenant_id, sa.brand_id, sa.platform_code, sa.external_account_id, sa.display_name, sa.meta, sa.inbox_synced_at, array_to_json(ac.scopes) AS scopes FROM social_accounts sa
                JOIN account_credentials ac ON ac.social_account_id = sa.id WHERE sa.id = ? AND sa.deleted_at IS NULL AND NOT ('fake' = ANY (ac.scopes))", [$this->accountId]);
            $c = $a === null ? null : $registry->for($a->platform_code, $integrations->for($a->platform_code));
            if (! $c instanceof InboxConnector || $c->inboxScopes() === null || array_diff($c->inboxScopes(), json_decode($a->scopes, true) ?: []) !== []) {
                return null;                                      // sin el permiso, la Bandeja ya explica qué falta
            }

            return [$a, $c, $vault->freshTokens($a->id, $a->tenant_id, $c)];
        });
        if ($ctx === null) {
            return;
        }
        [$a, $c, $tokens] = $ctx;
        $at = now();
        $error = null;
        $new = 0;
        try {
            $found = $c->conversations($tokens, $a->external_account_id, json_decode($a->meta, true) ?: []);
            $new = TenantContext::run($this->tenantId, fn () => array_sum(array_map(fn ($x) => $this->store($a, $x), $found)));
        } catch (\Throwable $e) {
            $error = mb_substr($e->getMessage(), 0, 500);
        }
        TenantContext::run($this->tenantId, function () use ($a, $at, $error, $new) {
            DB::insert("INSERT INTO sync_runs (tenant_id, social_account_id, kind, status, range_start, range_end, rows_upserted, error, started_at, finished_at) VALUES (?,?,'reviews',?,current_date,current_date,?,?,?,now())",
                [$a->tenant_id, $a->id, $error === null ? 'succeeded' : 'failed', $new, $error, $at]);
            if ($error !== null) {
                return;
            }
            DB::update('UPDATE social_accounts SET inbox_synced_at = now() WHERE id = ?', [$a->id]);
            if ($new > 0 && $a->inbox_synced_at !== null) {        // la primera carga trae historial: no se avisa
                Notify::team($a->brand_id, 'inbox_message', $new === 1 ? 'Tienes un mensaje nuevo' : "Tienes $new mensajes nuevos", $a->display_name, '/app/bandeja');
            }
        });
    }

    /** @return int mensajes nuevos de otras personas */
    private function store(object $a, ExternalConversation $x): int
    {
        $last = $x->messages[count($x->messages) - 1]['at'];
        $id = DB::selectOne('INSERT INTO inbox_threads (tenant_id, brand_id, social_account_id, kind, external_thread_id, contact_name, permalink, last_message_at) VALUES (?,?,?,?,?,?,?,?)
            ON CONFLICT (tenant_id, social_account_id, external_thread_id) DO UPDATE SET contact_name = COALESCE(EXCLUDED.contact_name, inbox_threads.contact_name), permalink = COALESCE(EXCLUDED.permalink, inbox_threads.permalink) RETURNING id',
            [$a->tenant_id, $a->brand_id, $a->id, $x->kind, $x->id, $x->contact, $x->permalink, $last->format(DATE_ATOM)])->id;
        $new = 0;
        foreach ($x->messages as $m) {
            $new += DB::affectingStatement("INSERT INTO inbox_messages (tenant_id, thread_id, direction, body, external_id, author_name, created_at) VALUES (?,?,'in',?,?,?,?) ON CONFLICT (tenant_id, thread_id, external_id) WHERE external_id IS NOT NULL DO NOTHING",
                [$a->tenant_id, $id, mb_substr($m['body'], 0, 8000), $m['id'], $m['author'] === ltrim((string) $x->contact, '@') ? null : $m['author'], $m['at']->format(DATE_ATOM)]);
        }
        $r = $x->brandReply;
        $ours = $r !== null && DB::selectOne("SELECT 1 AS x FROM inbox_messages WHERE thread_id = ? AND direction = 'out' AND external_id = ?", [$id, $r['id']]) !== null;
        if ($r !== null && ! $ours) {
            DB::update('UPDATE inbox_threads SET network_reply_id = ?, network_reply_body = ?, network_reply_at = ? WHERE id = ?', [$r['id'], $r['body'], $r['at']->format(DATE_ATOM), $id]);
        }
        // Un mensaje nuevo abre la conversación; si la marca ya contestó después en la red, queda como respondida.
        if ($new > 0) {
            DB::update('UPDATE inbox_threads SET status = ?, last_message_at = ?, updated_at = now() WHERE id = ?', [$r !== null && $r['at'] >= $last ? 'pending' : 'open', max($last, $r['at'] ?? $last)->format(DATE_ATOM), $id]);
        } elseif ($r !== null && $r['at'] >= $last) {
            DB::update("UPDATE inbox_threads SET status = 'pending', last_message_at = GREATEST(last_message_at, ?::timestamptz), updated_at = now() WHERE id = ? AND status = 'open' AND last_message_at < ?::timestamptz", [$r['at']->format(DATE_ATOM), $id, $r['at']->format(DATE_ATOM)]);
        }
        if ($x->rating !== null) {
            DB::insert('INSERT INTO gbp_reviews (tenant_id, social_account_id, external_review_id, rating, comment, reviewer_name, reviewed_at, reply_text, replied_at) VALUES (?,?,?,?,?,?,?,?,?)
                ON CONFLICT (tenant_id, social_account_id, external_review_id) DO UPDATE SET rating = EXCLUDED.rating, comment = EXCLUDED.comment, reply_text = EXCLUDED.reply_text, replied_at = EXCLUDED.replied_at',
                [$a->tenant_id, $a->id, $x->id, $x->rating, $x->messages[0]['body'], $x->contact, $x->messages[0]['at']->format(DATE_ATOM), $r['body'] ?? null, isset($r['at']) ? $r['at']->format(DATE_ATOM) : null]);
        }

        return $new;
    }
}

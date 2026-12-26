<?php

namespace App\Publishing\Jobs;

use App\Integrations\ConnectorRegistry;
use App\Integrations\Data\PublishRequest;
use App\Integrations\Data\PublishResult;
use App\Integrations\Exceptions\RateLimitedException;
use App\Publishing\PlatformRateLimiter;
use App\Publishing\RetryDecision;
use App\Publishing\RetryPolicy;
use App\Support\TenantContext;
use App\Support\TokenVault;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Publica UNA variante (una red) de una publicación.
 *
 * La cola de reintentos vive en la base, no en Laravel: el job hace un solo intento y,
 * si falla, guarda status = 'retrying' y next_retry_at. DispatchDuePublicationsJob lo
 * vuelve a encolar cuando llega la hora. Así un reinicio de Redis no pierde publicaciones
 * y el calendario muestra el estado real («Reintentando a las 10:42»).
 */
final class PublishVariantJob implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;          // los reintentos los decide RetryPolicy
    public int $timeout = 120;

    public function __construct(public readonly string $tenantId, public readonly string $variantId) {}

    public function uniqueId(): string
    {
        return $this->variantId;   // nunca dos jobs de la misma variante a la vez
    }

    /**
     * Tres pasos separados: 1) tomar la variante y guardarlo, 2) llamar a la red sin transacción abierta,
     * 3) guardar el resultado. Si el proceso muere entre 2 y 3, la variante queda en «publishing» y nadie la
     * vuelve a publicar: DispatchDuePublicationsJob la marca para revisión en vez de arriesgar un duplicado.
     */
    public function handle(ConnectorRegistry $registry, RetryPolicy $policy, PlatformRateLimiter $limiter, TokenVault $vault): void
    {
        $v = TenantContext::run($this->tenantId, fn () => $this->claim($limiter));
        if ($v === null) {
            return;
        }
        $started = microtime(true);
        $result = null;
        $error = null;
        try {
            [$connector, $tokens, $publish] = TenantContext::run($this->tenantId, fn () => $this->prepare($v, $registry, $vault));
            $result = $connector->publish($tokens, $publish);
        } catch (\Throwable $e) {
            $error = $e;
        }

        try {
            TenantContext::run($this->tenantId, fn () => $error === null
                ? $this->recordSuccess($v, $result, $started)
                : $this->recordFailure($v, $error, $policy->decide($error, $v->attempt_no), $started));
        } catch (\Throwable $e) {
            Log::critical('No se pudo guardar el resultado de una publicación', ['variant' => $v->id, 'published' => $error === null, 'external_post_id' => $result?->externalPostId]);
            throw $e;
        }
    }

    /** Toma la variante con bloqueo. Devuelve null si ya no corresponde publicarla o si hay que esperar cupo. */
    private function claim(PlatformRateLimiter $limiter): ?object
    {
        $tenant = DB::selectOne('SELECT status FROM current_tenant_row()');
        if ($tenant === null || in_array($tenant->status, ['suspended', 'cancelled'], true)) {
            return null;
        }
        $v = DB::selectOne(<<<SQL
            SELECT cv.*, ci.base_text, ci.first_comment, sa.external_account_id
            FROM content_variants cv
            JOIN content_items ci ON ci.tenant_id = cv.tenant_id AND ci.id = cv.content_item_id
            JOIN brands b ON b.tenant_id = ci.tenant_id AND b.id = ci.brand_id
            JOIN social_accounts sa ON sa.tenant_id = cv.tenant_id AND sa.id = cv.social_account_id
            WHERE cv.id = ? AND cv.status IN ('scheduled','retrying')
              AND ci.deleted_at IS NULL AND b.deleted_at IS NULL AND b.status <> 'archived'
            FOR UPDATE OF cv SKIP LOCKED
        SQL, [$this->variantId]);
        if (!$v) {
            return null;
        }
        $limits = DB::selectOne('SELECT project_daily_publish_limit, account_daily_publish_limit FROM integration_settings WHERE platform_code = ?', [$v->platform_code]);
        try {
            $limiter->reserve($v->platform_code, $v->external_account_id, $limits->project_daily_publish_limit ?? null, $limits->account_daily_publish_limit ?? null, new \DateTimeImmutable());
        } catch (RateLimitedException $e) {
            // Tope propio: no se llamó a la red, así que no gasta un intento. Espera a que se renueve el cupo.
            DB::update("UPDATE content_variants SET status = 'retrying', next_retry_at = now() + make_interval(secs => ?), last_error = ? WHERE id = ?",
                [(int) $e->retryAfterSeconds, mb_substr($e->getMessage(), 0, 500), $v->id]);
            return null;
        }
        $v->attempt_no = $v->attempts + 1;
        DB::update("UPDATE content_variants SET status = 'publishing', attempts = ?, next_retry_at = NULL WHERE id = ?", [$v->attempt_no, $v->id]);
        return $v;
    }

    /** @return array{0:\App\Integrations\Contracts\PlatformConnector,1:\App\Integrations\Data\OAuthTokens,2:PublishRequest} */
    private function prepare(object $v, ConnectorRegistry $registry, TokenVault $vault): array
    {
        $settings = (array) DB::selectOne('SELECT * FROM integration_settings WHERE platform_code = ?', [$v->platform_code]);
        $settings += $vault->integrationSecrets($v->platform_code);
        return [$registry->for($v->platform_code, $settings), $vault->tokensFor($v->social_account_id), new PublishRequest(
            idempotencyKey: $this->key($v),
            externalAccountId: $v->external_account_id,
            format: $v->format,
            text: $v->text_override ?? $v->base_text,
            mediaUrls: $this->mediaUrls($v->content_item_id),
            firstComment: $v->first_comment,
            ctaType: $v->cta_type,
            ctaUrl: $v->cta_url,
            platformOptions: $this->platformOptions($v),
        )];
    }

    private function recordSuccess(object $v, PublishResult $result, float $started): void
    {
        $this->recordAttempt($v, $v->attempt_no, $this->key($v), 'success', $result->externalPostId, null, null, $started);
        $postId = DB::selectOne(<<<SQL
            INSERT INTO external_posts (tenant_id, social_account_id, external_post_id, content_variant_id, permalink, published_at, format)
            VALUES (?, ?, ?, ?, ?, now(), ?)
            ON CONFLICT (tenant_id, social_account_id, external_post_id) DO UPDATE SET content_variant_id = EXCLUDED.content_variant_id
            RETURNING id
        SQL, [$v->tenant_id, $v->social_account_id, $result->externalPostId, $v->id, $result->permalink, $v->format])->id;
        DB::update("UPDATE content_variants SET status = 'published', published_at = now(), next_retry_at = NULL, last_error = NULL, external_post_ref = ? WHERE id = ?", [$postId, $v->id]);
        DB::select('SELECT refresh_content_item_status(?)', [$v->content_item_id]);
    }

    private function recordFailure(object $v, \Throwable $e, RetryDecision $decision, float $started): void
    {
        $this->recordAttempt($v, $v->attempt_no, $this->key($v), $decision->retry ? 'retryable_error' : 'fatal_error', null, class_basename($e), $e->getMessage(), $started,
            property_exists($e, 'httpStatus') ? $e->httpStatus : null);
        DB::update('UPDATE content_variants SET status = ?, next_retry_at = ?, last_error = ? WHERE id = ?', [
            $decision->variantStatus,
            $decision->retry ? now()->addSeconds($decision->delaySeconds) : null,
            mb_substr($e->getMessage(), 0, 500),
            $v->id,
        ]);
        if ($decision->requiresAdminAction) {
            DB::update(<<<SQL
                UPDATE social_accounts SET admin_action_required = true,
                  admin_action_reason = ?, admin_action_since = COALESCE(admin_action_since, now()),
                  status = CASE WHEN ? = 'token_expired' THEN 'expired' ELSE status END
                WHERE id = ?
            SQL, [$decision->reason === 'token_expired' ? 'token_expired' : 'platform_restriction', $decision->reason, $v->social_account_id]);
        }
        DB::select('SELECT refresh_content_item_status(?)', [$v->content_item_id]);
    }

    private function key(object $v): string
    {
        return $v->id . ':' . $v->attempt_no;
    }

    private function recordAttempt(object $v, int $no, string $key, string $outcome, ?string $postId, ?string $code, ?string $msg, float $started, ?int $http = null): void
    {
        DB::insert(<<<SQL
            INSERT INTO publish_attempts (tenant_id, content_variant_id, attempt_no, provider_code, idempotency_key, outcome,
              external_post_id, error_code, error_message, http_status, duration_ms)
            VALUES (?, ?, ?, 'direct', ?, ?, ?, ?, ?, ?, ?)
        SQL, [$v->tenant_id, $v->id, $no, $key, $outcome, $postId, $code, $msg ? mb_substr($msg, 0, 1000) : null, $http, (int) ((microtime(true) - $started) * 1000)]);
    }

    private function mediaUrls(string $contentItemId): array
    {
        return array_map(fn ($r) => \App\Support\FileUrls::signed($r->file_id), DB::select(<<<SQL
            SELECT ma.file_id FROM content_item_media cim
            JOIN media_assets ma ON ma.tenant_id = cim.tenant_id AND ma.id = cim.media_asset_id
            WHERE cim.content_item_id = ? ORDER BY cim.position
        SQL, [$contentItemId]));
    }

    private function platformOptions(object $v): array
    {
        if ($v->platform_code !== 'tiktok') {
            return [];
        }
        $o = DB::selectOne('SELECT * FROM content_variant_tiktok_options WHERE content_variant_id = ?', [$v->id]);
        if (!$o) {
            throw new \App\Integrations\Exceptions\FatalPublishException('Faltan las opciones obligatorias de TikTok (privacidad y consentimiento).', 'tiktok');
        }
        return [
            'privacy_level' => $o->privacy_level,
            'disable_comment' => !$o->allow_comment,
            'disable_duet' => !$o->allow_duet,
            'disable_stitch' => !$o->allow_stitch,
            'brand_content_toggle' => (bool) $o->commercial_branded_content,
            'brand_organic_toggle' => (bool) $o->commercial_your_brand,
        ];
    }
}

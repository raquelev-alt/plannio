<?php

namespace App\Publishing\Jobs;

use App\Integrations\ConnectorRegistry;
use App\Integrations\Data\PublishStatus;
use App\Integrations\Exceptions\FatalPublishException;
use App\Integrations\Exceptions\TokenExpiredException;
use App\Integrations\IntegrationSettings;
use App\Support\TenantContext;
use App\Support\TokenVault;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\DB;

/** Pregunta a la red por una publicación enviada. Solo su respuesta afirmativa la pasa a «Publicada». */
final class ConfirmPublicationJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, Queueable;

    public int $tries = 1;

    public int $timeout = 300;

    /** Espera antes de la siguiente consulta, en segundos. */
    private const WAITS = [30, 60, 60, 120, 300, 600, 900, 1800];

    public function __construct(public readonly string $tenantId, public readonly string $variantId) {}

    public function uniqueId(): string
    {
        return $this->variantId;
    }

    public function handle(ConnectorRegistry $registry, TokenVault $vault, IntegrationSettings $integrations): void
    {
        $v = TenantContext::run($this->tenantId, function () {
            $v = DB::selectOne("SELECT cv.*, ci.base_text, sa.external_account_id, sa.meta AS account_meta FROM content_variants cv JOIN content_items ci ON ci.id = cv.content_item_id
                JOIN social_accounts sa ON sa.id = cv.social_account_id WHERE cv.id = ? AND cv.status = 'publishing' AND cv.submitted_at IS NOT NULL FOR UPDATE OF cv SKIP LOCKED", [$this->variantId]);
            if ($v !== null) {
                // Se aparta antes de llamar: si el proceso se corta, no se repite de inmediato.
                DB::update("UPDATE content_variants SET confirm_checks = confirm_checks + 1, next_check_at = now() + interval '10 minutes' WHERE id = ?", [$v->id]);
            }

            return $v;
        });
        if ($v === null) {
            return;
        }
        $started = microtime(true);
        $error = null;
        try {
            [$connector, $tokens] = TenantContext::run($this->tenantId, function () use ($registry, $vault, $integrations, $v) {
                $c = $registry->for($v->platform_code, $integrations->for($v->platform_code));

                return [$c, $vault->freshTokens($v->social_account_id, $v->tenant_id, $c)];
            });
            $status = $connector->checkPublication($tokens, $v->external_account_id, (string) $v->platform_ref, json_decode($v->account_meta ?? '{}', true) ?: []);
        } catch (FatalPublishException|TokenExpiredException $e) {
            $error = $e;
            $status = PublishStatus::rejected($e->getMessage());
        } catch (\Throwable $e) {
            $status = PublishStatus::processing('No pudimos consultar el estado: '.$e->getMessage());
        }

        TenantContext::run($this->tenantId, function () use ($v, $status, $error, $started) {
            if ($status->state === 'confirmed') {
                PublishVariantJob::recordPublished($v, (string) $status->externalPostId, $status->permalink, $status->isPrivate, $started);

                return;
            }
            if ($status->state === 'rejected') {
                PublishVariantJob::event($v, 'rejected', $v->platform_ref, $status->detail);
                PublishVariantJob::recordAttempt($v, 'fatal_error', null, $error === null ? 'rejected' : class_basename($error), $status->detail, $started);
                DB::update("UPDATE content_variants SET status = 'failed', next_check_at = NULL, platform_status = ?, last_error = ? WHERE id = ?", [$status->detail, mb_substr((string) $status->detail, 0, 500), $v->id]);
                DB::select('SELECT refresh_content_item_status(?)', [$v->content_item_id]);

                return;
            }
            $wait = self::WAITS[min((int) $v->confirm_checks, count(self::WAITS) - 1)];
            DB::update('UPDATE content_variants SET platform_status = ?, platform_ref = COALESCE(?, platform_ref), next_check_at = now() + make_interval(secs => ?) WHERE id = ?',
                [mb_substr((string) $status->detail, 0, 500), $status->ref, $wait, $v->id]);
            if ($status->detail !== $v->platform_status || $status->ref !== null) {
                PublishVariantJob::event($v, 'checked', $status->ref ?? $v->platform_ref, $status->detail);
            }
        });
    }
}

<?php

namespace App\Connections\Jobs;

use App\Connections\TokenExpiryEvaluator;
use App\Integrations\ConnectorRegistry;
use App\Integrations\Exceptions\TokenExpiredException;
use App\Integrations\IntegrationSettings;
use App\Support\TenantContext;
use App\Support\TokenVault;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\DB;

/**
 * Corre cada 6 horas. Por cada cuenta conectada:
 *  1. Evalúa la fecha de vencimiento.
 *  2. Si se puede, renueva el token sola.
 *  3. Si no, enciende la condicional admin_action_required con su motivo y registra el evento.
 * Avisar al cliente y hacer seguimiento es tarea del área administrativa (bandeja «Accesos por vencer»).
 */
final class CheckTokenExpiryJob implements ShouldQueue
{
    use Dispatchable, Queueable;

    public function handle(TokenExpiryEvaluator $evaluator, ConnectorRegistry $registry, TokenVault $vault, IntegrationSettings $integrations): void
    {
        $accounts = DB::connection('platform')->select(<<<SQL
            SELECT sa.id, sa.tenant_id, sa.platform_code, sa.status, sa.token_expires_at, sa.admin_action_required,
                   (ac.refresh_token_enc IS NOT NULL) AS has_refresh
            FROM social_accounts sa
            LEFT JOIN account_credentials ac ON ac.tenant_id = sa.tenant_id AND ac.social_account_id = sa.id
            WHERE sa.deleted_at IS NULL AND sa.status IN ('connected','expiring','expired')
              AND (? OR NOT ('fake' = ANY (COALESCE(ac.scopes, '{}'))))
        SQL, [$registry->forcesFake() ? 'true' : 'false']);

        foreach ($accounts as $a) {
            $now = new \DateTimeImmutable();
            $expires = $a->token_expires_at ? new \DateTimeImmutable($a->token_expires_at) : null;
            $result = $evaluator->evaluate($expires, $now, (bool) $a->has_refresh);
            $refreshFailed = false;

            if ($result->tryRefresh) {
                try {
                    // Los accesos están protegidos por agencia: se leen y se guardan dentro de su contexto.
                    $tokens = TenantContext::run($a->tenant_id, function () use ($a, $registry, $vault, $integrations) {
                        $new = $registry->for($a->platform_code, $integrations->for($a->platform_code))->refresh($vault->tokensFor($a->id));
                        $vault->store($a->id, $a->tenant_id, $new);

                        return $new;
                    });
                    $this->event($a, 'refreshed');
                    $result = $evaluator->evaluate($tokens->reauthorizeAt(), $now, true);
                } catch (TokenExpiredException) {
                    $refreshFailed = true;
                } catch (\Throwable) {
                    $refreshFailed = true;   // se reintenta en la próxima pasada
                }
                if ($refreshFailed) {
                    $result = $evaluator->evaluate($expires, $now, (bool) $a->has_refresh, lastRefreshFailed: true);
                }
            }

            DB::connection('platform')->update(<<<SQL
                UPDATE social_accounts SET status = ?, admin_action_required = ?, admin_action_reason = ?,
                  admin_action_since = CASE WHEN ? THEN COALESCE(admin_action_since, now()) ELSE NULL END
                WHERE id = ?
            SQL, [$result->status, $result->adminActionRequired, $result->reason, $result->adminActionRequired, $a->id]);

            if ($result->adminActionRequired && !$a->admin_action_required) {
                $this->event($a, $result->status === 'expired' ? 'expired' : 'expiring_notice');
                $this->event($a, 'admin_notified');
            }
        }
    }

    private function event(object $a, string $event): void
    {
        DB::connection('platform')->insert('INSERT INTO connection_events (tenant_id, social_account_id, event) VALUES (?, ?, ?)', [$a->tenant_id, $a->id, $event]);
    }
}

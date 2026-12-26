<?php

namespace App\Jobs;

use App\Support\TokenVault;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * CRM-01 · Envía los eventos pendientes de crm_outbox. Idempotente (cabecera Idempotency-Key = event_id),
 * firmado con HMAC-SHA256 y con reintentos a 1, 3, 9, 27 y 81 minutos (máximo 5).
 * Si el CRM no está configurado o activado, los eventos quedan en cola: no se pierden.
 */
final class DispatchCrmOutboxJob implements ShouldQueue
{
    use Dispatchable, Queueable;

    public const BACKOFF_MINUTES = [1, 3, 9, 27, 81];

    public function handle(TokenVault $vault): void
    {
        $db = DB::connection('platform');
        $cfg = $db->selectOne("SELECT is_enabled, mode, base_url, webhook_url, encode(token_enc, 'base64') AS token, encode(secret_enc, 'base64') AS secret FROM crm_settings WHERE id = 1");
        $url = $cfg === null ? null : ($cfg->mode === 'webhook' ? $cfg->webhook_url : ($cfg->base_url ? rtrim($cfg->base_url, '/').'/eventos' : null));
        if ($cfg === null || ! $cfg->is_enabled || $url === null) {
            return;
        }
        $token = $cfg->token ? $vault->decrypt(base64_decode($cfg->token)) : null;
        $secret = $cfg->secret ? $vault->decrypt(base64_decode($cfg->secret)) : null;

        foreach ($db->select("SELECT id, event_id, event, payload, attempts FROM crm_outbox WHERE status IN ('pending','retrying') AND next_attempt_at <= now() ORDER BY id LIMIT 100") as $e) {
            $body = json_encode(['id' => $e->event_id, 'evento' => $e->event, 'datos' => json_decode($e->payload)], JSON_UNESCAPED_UNICODE);
            $headers = ['Idempotency-Key' => $e->event_id, 'Content-Type' => 'application/json'];
            if ($secret !== null) {
                $headers['X-Plannio-Signature'] = 'sha256='.hash_hmac('sha256', (string) $body, $secret);
            }
            $attempt = $e->attempts + 1;
            try {
                $req = Http::timeout(10)->withHeaders($headers);
                $res = ($token !== null ? $req->withToken($token) : $req)->withBody((string) $body, 'application/json')->post($url);
                $code = $res->status();
                $ok = $res->successful();
                $error = $ok ? null : 'El CRM respondió '.$code;
            } catch (\Throwable $ex) {
                [$ok, $code, $error] = [false, null, 'Sin respuesta del CRM'];
            }
            [$status, $next] = self::next($ok, $attempt);
            $db->update("UPDATE crm_outbox SET status = ?, attempts = ?, last_response_code = ?, last_error = ?, sent_at = CASE WHEN ? = 'sent' THEN now() ELSE NULL END,
                next_attempt_at = now() + make_interval(mins => ?::int) WHERE id = ?", [$status, $attempt, $code, $error, $status, $next, $e->id]);
        }
    }

    /** @return array{0:string,1:int} estado y minutos hasta el siguiente intento */
    public static function next(bool $ok, int $attempt): array
    {
        if ($ok) {
            return ['sent', 0];
        }

        return $attempt >= count(self::BACKOFF_MINUTES) ? ['failed', 0] : ['retrying', self::BACKOFF_MINUTES[$attempt - 1]];
    }
}

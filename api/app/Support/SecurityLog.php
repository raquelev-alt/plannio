<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/** Eventos de seguridad (security_events). Nunca guarda contraseñas, códigos ni el correo intentado en claro. */
final class SecurityLog
{
    /** @param array<string,mixed> $detail */
    public static function record(string $event, ?string $userId = null, ?string $email = null, array $detail = []): void
    {
        try {
            DB::insert('INSERT INTO security_events (user_id, email_hash, event, ip, user_agent, detail) VALUES (?,?,?,?,?,?)', [
                $userId, $email === null ? null : hash('sha256', mb_strtolower(trim($email))), $event,
                request()->ip(), mb_substr((string) request()->userAgent(), 0, 300), json_encode($detail),
            ]);
        } catch (\Throwable $e) {
            Log::warning('No se pudo registrar el evento de seguridad', ['event' => $event]);
        }
    }
}

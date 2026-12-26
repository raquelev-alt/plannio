<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * CRM-01 · Plannio no hace seguimiento comercial: solo deja el evento en crm_outbox (patrón outbox).
 * event_id único = idempotencia en el CRM. El despacho (reintentos 1, 3, 9, 27 y 81 min, máx. 5) lo hace DispatchCrmOutboxJob.
 * El contrato definitivo (campos y eventos) está pendiente de coordinación con el equipo del CRM.
 */
final class CrmOutbox
{
    /** @param array<string,mixed> $payload */
    public static function push(string $event, array $payload): void
    {
        $db = DB::connection('platform');
        $s = $db->selectOne('SELECT is_enabled, events FROM crm_settings WHERE id = 1');
        if ($s !== null && ! str_contains((string) $s->events, $event)) {
            return;   // evento no suscrito en la configuración
        }
        $db->insert('INSERT INTO crm_outbox (event, payload) VALUES (?, ?)', [$event, json_encode($payload, JSON_UNESCAPED_UNICODE)]);
    }
}

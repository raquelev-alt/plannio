<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/** FAC-02 · Límites del plan vigente de la agencia activa. */
final class PlanLimits
{
    public static function subscription(): ?object
    {
        return DB::selectOne('SELECT * FROM current_subscription()');
    }

    public static function assertCanAddBrand(): void
    {
        $s = self::subscription();
        abort_if($s === null, 402, 'Tu agencia no tiene un plan activo.');
        $used = (int) DB::selectOne("SELECT count(*) AS n FROM brands WHERE deleted_at IS NULL AND status <> 'archived'")->n;
        $limit = (int) $s->included_brands + (int) $s->extra_brands;
        abort_if($used >= $limit, 422, "Tu plan {$s->plan_name} incluye {$limit} marcas. Archiva una o agrega marcas adicionales en Plan y facturación.");
    }

    public static function assertCanAddUser(string $audience): void
    {
        if ($audience !== 'agency') {
            return;   // los usuarios del cliente no cuentan para el límite del plan
        }
        $s = self::subscription();
        abort_if($s === null, 402, 'Tu agencia no tiene un plan activo.');
        if ($s->max_users === null) {
            return;
        }
        $used = (int) DB::selectOne("SELECT count(*) AS n FROM memberships m JOIN roles r ON r.tenant_id = m.tenant_id AND r.id = m.role_id
            WHERE r.audience = 'agency' AND m.status <> 'disabled'")->n;
        $pending = (int) DB::selectOne("SELECT count(*) AS n FROM invitations i JOIN roles r ON r.tenant_id = i.tenant_id AND r.id = i.role_id
            WHERE r.audience = 'agency' AND i.accepted_at IS NULL AND i.revoked_at IS NULL AND i.expires_at > now()")->n;
        abort_if($used + $pending >= (int) $s->max_users, 422, "Tu plan {$s->plan_name} incluye {$s->max_users} usuarios. Cambia de plan para invitar a más personas.");
    }
}

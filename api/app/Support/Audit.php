<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/** SEG-01 · Auditoría de acciones de negocio de la agencia (audit_events, solo inserción). */
final class Audit
{
    public static function log(string $action, string $subjectType, ?string $subjectId = null, mixed $before = null, mixed $after = null): void
    {
        $access = app()->bound(Access::class) ? app(Access::class) : null;
        DB::insert(
            'INSERT INTO audit_events (tenant_id, actor_id, action, subject_type, subject_id, before, after, ip) VALUES (?,?,?,?,?,?,?,?)',
            [TenantContext::requireId(), $access?->membershipId, $action, $subjectType, $subjectId,
                $before === null ? null : json_encode($before), $after === null ? null : json_encode($after), request()->ip()]);
    }
}

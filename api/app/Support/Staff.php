<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/** Personal de la plataforma (super, soporte, finanzas, comercial, tecnico, auditor) y sus permisos. */
final class Staff
{
    /** @param list<string> $permissions */
    public function __construct(public readonly string $userId, public readonly string $role, public readonly array $permissions) {}

    public static function load(string $userId): ?self
    {
        $row = DB::selectOne('SELECT role, status FROM auth_staff(?)', [$userId]);
        if ($row === null || $row->status !== 'active') {
            return null;
        }
        $perms = array_column(DB::select('SELECT auth_staff_permissions(?) AS p', [$row->role]), 'p');

        return new self($userId, $row->role, $perms);
    }

    public function can(string $permission): bool
    {
        if (in_array('*', $this->permissions, true) || in_array($permission, $this->permissions, true)) {
            return true;
        }
        // El auditor lee todo y no cambia nada.
        if (str_ends_with($permission, '.view') && in_array('*.view', $this->permissions, true)) {
            return true;
        }
        // Quien puede editar o gestionar un área también puede verla.
        if (str_ends_with($permission, '.view')) {
            $area = substr($permission, 0, -5);
            foreach ($this->permissions as $p) {
                if (str_starts_with($p, $area.'.')) {
                    return true;
                }
            }
        }

        return false;
    }

    public function audit(string $action, string $subjectType, ?string $subjectId = null, mixed $before = null, mixed $after = null): void
    {
        DB::connection('platform')->insert(
            'INSERT INTO platform_audit_events (actor_id, actor_role, action, subject_type, subject_id, before, after, ip) VALUES (?,?,?,?,?,?,?,?)',
            [$this->userId, $this->role, $action, $subjectType, $subjectId,
                $before === null ? null : json_encode($before), $after === null ? null : json_encode($after), request()->ip()]);
    }
}

<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/** NOT-01 · Avisos dentro de la aplicación para personas de la agencia activa. */
final class Notify
{
    public static function membership(string $membershipId, string $kind, string $title, ?string $body = null, ?string $link = null): void
    {
        DB::insert('INSERT INTO notifications (tenant_id, membership_id, kind, title, body, link) VALUES (?,?,?,?,?,?)',
            [TenantContext::requireId(), $membershipId, $kind, $title, $body, $link]);
    }

    /** Avisa a quienes tienen cierto nivel de acceso a la marca (p. ej. clientes aprobadores). */
    public static function brand(string $brandId, array $levels, string $kind, string $title, ?string $body = null, ?string $link = null, ?string $except = null): void
    {
        $in = implode(',', array_fill(0, count($levels), '?'));
        $rows = DB::select("SELECT bm.membership_id FROM brand_members bm JOIN memberships m ON m.id = bm.membership_id
            WHERE bm.brand_id = ? AND bm.access IN ($in) AND m.status = 'active'", array_merge([$brandId], $levels));
        foreach ($rows as $r) {
            if ($r->membership_id !== $except) {
                self::membership($r->membership_id, $kind, $title, $body, $link);
            }
        }
    }

    /** Avisa al equipo que trabaja la marca: quienes la tienen asignada y quienes administran todas. */
    public static function team(string $brandId, string $kind, string $title, ?string $body = null, ?string $link = null): void
    {
        foreach (DB::select("SELECT m.id FROM memberships m JOIN roles r ON r.id = m.role_id WHERE m.status = 'active' AND r.audience = 'agency'
            AND (EXISTS (SELECT 1 FROM brand_members bm WHERE bm.membership_id = m.id AND bm.brand_id = ? AND bm.access IN ('manage','publish'))
              OR EXISTS (SELECT 1 FROM role_permissions rp WHERE rp.role_id = r.id AND rp.permission_code = 'brands.manage'))", [$brandId]) as $m) {
            self::membership($m->id, $kind, $title, $body, $link);
        }
    }
}

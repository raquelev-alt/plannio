<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Lo que la persona puede hacer en la agencia activa: permisos de su rol + marcas a las que accede.
 * Regla (USR-04): una acción sobre una marca exige el permiso del rol Y acceso a esa marca.
 * Quien tiene «brands.manage» administra todas las marcas; el resto, solo las de brand_members.
 */
final class Access
{
    /** Niveles de brand_members que permiten cada tipo de acción. */
    private const LEVELS = [
        'view' => ['manage', 'publish', 'view', 'approve'],
        'work' => ['manage', 'publish'],
        'manage' => ['manage'],
        'approve' => ['approve'],
    ];

    /**
     * @param  list<string>  $permissions
     * @param  array<string,string>  $brands  brand_id => access
     */
    public function __construct(
        public readonly string $tenantId,
        public readonly string $membershipId,
        public readonly string $userId,
        public readonly string $roleCode,
        public readonly string $roleName,
        public readonly string $audience,
        public readonly array $permissions,
        public readonly array $brands,
    ) {}

    public static function load(string $tenantId, string $userId): ?self
    {
        $m = DB::selectOne(
            "SELECT m.id, r.id AS role_id, r.code, r.name, r.audience FROM memberships m
             JOIN roles r ON r.tenant_id = m.tenant_id AND r.id = m.role_id
             WHERE m.user_id = ? AND m.status = 'active'", [$userId]);
        if ($m === null) {
            return null;
        }
        $perms = array_column(DB::select('SELECT permission_code FROM role_permissions WHERE role_id = ?', [$m->role_id]), 'permission_code');
        $brands = [];
        foreach (DB::select('SELECT brand_id, access FROM brand_members WHERE membership_id = ?', [$m->id]) as $b) {
            $brands[$b->brand_id] = $b->access;
        }

        return new self($tenantId, $m->id, $userId, $m->code, $m->name, $m->audience, $perms, $brands);
    }

    public function can(string $permission): bool
    {
        return in_array($permission, $this->permissions, true);
    }

    public function allBrands(): bool
    {
        return $this->can('brands.manage');
    }

    public function isClient(): bool
    {
        return $this->audience === 'client';
    }

    /** ¿Tiene el permiso y además acceso a la marca con el nivel necesario? */
    public function canBrand(string $permission, string $brandId, string $level = 'view'): bool
    {
        if (! $this->can($permission)) {
            return false;
        }
        if ($this->allBrands()) {
            return true;
        }

        return isset($this->brands[$brandId]) && in_array($this->brands[$brandId], self::LEVELS[$level], true);
    }

    /** Marcas visibles: null = todas las de la agencia. @return list<string>|null */
    public function visibleBrandIds(): ?array
    {
        return $this->allBrands() ? null : array_keys($this->brands);
    }

    /** Fragmento SQL para limitar por marca. @return array{0:string,1:list<string>} */
    public function brandFilter(string $column): array
    {
        $ids = $this->visibleBrandIds();
        if ($ids === null) {
            return ['TRUE', []];
        }
        if ($ids === []) {
            return ['FALSE', []];
        }

        return [$column.' IN ('.implode(',', array_fill(0, count($ids), '?')).')', $ids];
    }
}

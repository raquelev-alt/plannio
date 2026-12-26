<?php

namespace App\Policies;

use App\Models\User;
use App\Support\Access;

/** USR-04 · Permiso del rol y, cuando hay marca, acceso a esa marca (brand_members). */
final class AgencyPolicy
{
    public function permission(User $user, string $permission): bool
    {
        return $this->access()?->can($permission) ?? false;
    }

    public function brand(User $user, string $permission, string $brandId, string $level = 'view'): bool
    {
        return $this->access()?->canBrand($permission, $brandId, $level) ?? false;
    }

    private function access(): ?Access
    {
        return app()->bound(Access::class) ? app(Access::class) : null;
    }
}

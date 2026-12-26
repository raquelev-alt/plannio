<?php

namespace App\Policies;

use App\Models\User;
use App\Support\Access;

/** Publicaciones: cada acción combina el permiso del rol con el acceso a la marca de la publicación. */
final class ContentPolicy
{
    public function view(User $user, object $item): bool
    {
        return $this->access()?->canBrand('brands.view', $item->brand_id, 'view') ?? false;
    }

    public function edit(User $user, object $item): bool
    {
        return $this->access()?->canBrand('content.create', $item->brand_id, 'work') ?? false;
    }

    /** Programar o publicar. Si la publicación exige aprobación del cliente, primero debe estar aprobada. */
    public function schedule(User $user, object $item): bool
    {
        return $this->access()?->canBrand('content.schedule', $item->brand_id, 'work') ?? false;
    }

    public function delete(User $user, object $item): bool
    {
        return $this->access()?->canBrand('content.delete', $item->brand_id, 'work') ?? false;
    }

    /** Aprobar o pedir cambios: cliente aprobador de la marca, o personal con content.approve y gestión de la marca. */
    public function decide(User $user, object $item): bool
    {
        $a = $this->access();
        if ($a === null || ! $a->can('content.approve')) {
            return false;
        }

        return $a->isClient() ? $a->canBrand('content.approve', $item->brand_id, 'approve') : $a->canBrand('content.approve', $item->brand_id, 'manage');
    }

    private function access(): ?Access
    {
        return app()->bound(Access::class) ? app(Access::class) : null;
    }
}

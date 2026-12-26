<?php

namespace App\Http\Controllers;

use App\Support\Access;
use App\Support\Staff;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

abstract class Controller
{
    protected function access(): Access
    {
        return app(Access::class);
    }

    protected function staff(): Staff
    {
        return app(Staff::class);
    }

    protected function need(string $permission): void
    {
        Gate::authorize('agency.permission', [$permission]);
    }

    protected function needBrand(string $permission, string $brandId, string $level = 'view'): void
    {
        // 404 si la marca no existe en esta agencia (RLS ya impide ver las de otras): no se revela su existencia.
        if (! self::isUuid($brandId) || DB::selectOne('SELECT 1 AS x FROM brands WHERE id = ? AND deleted_at IS NULL', [$brandId]) === null) {
            abort(404, 'No encontramos esta marca.');
        }
        Gate::authorize('agency.brand', [$permission, $brandId, $level]);
    }

    protected static function isUuid(?string $v): bool
    {
        return is_string($v) && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $v) === 1;
    }

    protected static function uuidOr404(?string $v): string
    {
        abort_unless(self::isUuid($v), 404, 'No encontramos lo que buscas.');

        return (string) $v;
    }

    /** Conexión de plataforma: solo consola y sitio público. */
    protected function platform(): \Illuminate\Database\ConnectionInterface
    {
        return DB::connection('platform');
    }
}

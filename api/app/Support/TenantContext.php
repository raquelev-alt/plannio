<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Fija la agencia activa en la transacción (SET LOCAL app.tenant_id) para que RLS filtre.
 * El middleware HTTP «tenant» la fija en cada petición; los jobs, con run().
 * Si no hay agencia fijada, RLS no devuelve filas: la API falla de forma segura.
 */
final class TenantContext
{
    private static ?string $current = null;

    public static function run(string $tenantId, callable $fn): mixed
    {
        if (! preg_match('/^[0-9a-f-]{36}$/', $tenantId)) {
            throw new \InvalidArgumentException('tenant_id inválido');
        }
        $previous = self::$current;

        try {
            return DB::transaction(function () use ($tenantId, $fn) {
                DB::select("SELECT set_config('app.tenant_id', ?, true)", [$tenantId]);
                self::$current = $tenantId;

                return $fn();
            });
        } finally {
            self::$current = $previous;
            if ($previous !== null && DB::transactionLevel() > 0) {
                DB::select("SELECT set_config('app.tenant_id', ?, true)", [$previous]);
            }
        }
    }

    /**
     * Guarda lo hecho hasta ahora en la petición, ejecuta $fn sin transacción abierta y abre otra para continuar.
     * Para llamadas externas que no se pueden deshacer (publicar en una red): si algo falla después, lo ya guardado
     * sigue contando la verdad.
     */
    public static function afterCommitting(callable $fn): void
    {
        $tenant = self::requireId();
        if (DB::transactionLevel() !== 1) {
            throw new \LogicException('afterCommitting solo se usa en el nivel superior de la petición.');
        }
        DB::commit();
        try {
            $fn();
        } finally {
            DB::beginTransaction();
            DB::select("SELECT set_config('app.tenant_id', ?, true)", [$tenant]);
        }
    }

    public static function id(): ?string
    {
        return self::$current;
    }

    public static function requireId(): string
    {
        return self::$current ?? throw new \LogicException('No hay agencia fijada en esta operación.');
    }
}

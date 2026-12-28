<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/** De dónde salen los datos que se muestran: de cuentas autorizadas de verdad o de las cuentas de ejemplo. */
final class DataOrigin
{
    /** Condición SQL sobre «sa»: la cuenta no tiene una autorización real. */
    public const SAMPLE = "NOT EXISTS (SELECT 1 FROM account_credentials ac WHERE ac.social_account_id = sa.id AND NOT ('fake' = ANY (ac.scopes)))";

    /**
     * @param  string  $where  condición sobre social_accounts sa
     * @param  list<mixed>  $args
     * @return 'real'|'demo'|'mixto'|null null si no hay cuentas
     */
    public static function of(string $where, array $args): ?string
    {
        $r = DB::selectOne('SELECT count(*) FILTER (WHERE '.self::SAMPLE.') AS demo, count(*) AS total FROM social_accounts sa WHERE sa.deleted_at IS NULL AND '.$where, $args);

        return (int) $r->total === 0 ? null : ((int) $r->demo === 0 ? 'real' : ((int) $r->demo === (int) $r->total ? 'demo' : 'mixto'));
    }

    /** @param list<mixed> $args */
    public static function hasSamples(string $where, array $args): bool
    {
        return in_array(self::of($where, $args), ['demo', 'mixto'], true);
    }
}

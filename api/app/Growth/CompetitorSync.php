<?php

namespace App\Growth;

use App\Integrations\ConnectorRegistry;
use App\Integrations\IntegrationSettings;
use App\Integrations\Platforms\MetaConnector;
use App\Support\DataOrigin;
use App\Support\TokenVault;
use Illuminate\Support\Facades\DB;

/** Datos públicos de un competidor por Business Discovery, la única vía oficial. Las demás redes no ofrecen datos de cuentas ajenas. */
final class CompetitorSync
{
    public function __construct(private readonly ConnectorRegistry $registry, private readonly TokenVault $vault, private readonly IntegrationSettings $integrations) {}

    /** @return array{instagram:bool,message:string} */
    public function availability(string $brandId): array
    {
        $ok = $this->account($brandId) !== null;

        return ['instagram' => $ok, 'message' => $ok ? 'Los perfiles profesionales de Instagram se actualizan solos cada día.'
            : 'Para actualizar perfiles de Instagram automáticamente, conecta el Instagram real de esta marca. Mientras tanto puedes registrar los datos a mano.'];
    }

    private function account(string $brandId): ?object
    {
        return DB::selectOne("SELECT sa.id, sa.tenant_id, sa.external_account_id FROM social_accounts sa WHERE sa.brand_id = ? AND sa.platform_code = 'instagram' AND sa.deleted_at IS NULL AND sa.status IN ('connected','expiring') AND NOT ".DataOrigin::SAMPLE.' LIMIT 1', [$brandId]);
    }

    /** @return string|null motivo si no se pudo actualizar */
    public function run(string $competitorId): ?string
    {
        $c = DB::selectOne('SELECT * FROM competitor_accounts WHERE id = ?', [$competitorId]);
        if ($c === null || $c->platform_code !== 'instagram') {
            return 'Esta red no entrega datos de otras cuentas. Registra los datos a mano desde su perfil público.';
        }
        $a = $this->account($c->brand_id);
        $connector = $this->registry->for('instagram', $this->integrations->for('instagram'));
        if ($a === null || ! $connector instanceof MetaConnector) {
            return $this->availability($c->brand_id)['message'];
        }
        try {
            $d = $connector->discover($this->vault->freshTokens($a->id, $a->tenant_id, $connector), $a->external_account_id, $c->handle);
        } catch (\RuntimeException $e) {
            DB::update('UPDATE competitor_accounts SET last_error = ? WHERE id = ?', [mb_substr($e->getMessage(), 0, 500), $c->id]);

            return $e->getMessage();
        }
        if ($d === null) {
            $why = 'Instagram no encontró ese usuario o no es una cuenta profesional (Empresa o Creador).';
            DB::update("UPDATE competitor_accounts SET status = 'not_found', last_error = ? WHERE id = ?", [$why, $c->id]);

            return $why;
        }
        $sum = null;
        foreach ($d['media'] as $m) {
            $n = isset($m['like_count']) || isset($m['comments_count']) ? (int) ($m['like_count'] ?? 0) + (int) ($m['comments_count'] ?? 0) : null;   // la cuenta puede ocultar sus «me gusta»
            if ($n !== null && strtotime((string) $m['timestamp']) >= strtotime('-30 days')) {
                $sum = ($sum ?? 0) + $n;
            }
            DB::insert('INSERT INTO competitor_posts (tenant_id, competitor_id, external_post_id, permalink, thumbnail_url, caption, posted_at, interactions) VALUES (?,?,?,?,?,?,?,?)
                ON CONFLICT (tenant_id, competitor_id, external_post_id) DO UPDATE SET thumbnail_url = EXCLUDED.thumbnail_url, caption = EXCLUDED.caption, interactions = EXCLUDED.interactions',
                [$c->tenant_id, $c->id, (string) $m['id'], (string) ($m['permalink'] ?? $c->profile_url), $m['thumbnail_url'] ?? (($m['media_type'] ?? '') === 'IMAGE' ? $m['media_url'] ?? null : null), isset($m['caption']) ? mb_substr($m['caption'], 0, 1000) : null, $m['timestamp'] ?? null, $n]);
        }
        DB::insert("INSERT INTO competitor_metrics_daily (tenant_id, competitor_id, day, followers, posts, interactions, source) VALUES (?,?,current_date,?,?,?,'api')
            ON CONFLICT (tenant_id, competitor_id, day) DO UPDATE SET followers = EXCLUDED.followers, posts = EXCLUDED.posts, interactions = EXCLUDED.interactions, source = 'api'", [$c->tenant_id, $c->id, $d['followers'], $d['posts'], $sum]);
        DB::update("UPDATE competitor_accounts SET external_id = ?, display_name = COALESCE(?, display_name), status = 'active', last_synced_at = now(), last_error = NULL WHERE id = ?", [$d['id'], $d['name'], $c->id]);

        return null;
    }
}

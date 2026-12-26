<?php

namespace App\Publishing;

use App\Support\TenantContext;
use Closure;
use Illuminate\Support\Facades\DB;

/** PUB-06 / EQP-05 / repeticiones · Copia una publicación con sus textos, opciones por red y archivos. */
final class ContentCopier
{
    /**
     * @param  Closure(?string):?string  $date  fecha de cada red en la copia
     * @return array{id:string,skipped:list<string>} publicación nueva y redes que la marca de destino no tiene conectadas
     */
    public function copy(object $item, string $brandId, string $membershipId, string $title, Closure $date): array
    {
        $tenant = TenantContext::requireId();
        $same = $brandId === $item->brand_id;
        $id = DB::selectOne("INSERT INTO content_items (tenant_id, brand_id, title, base_text, first_comment, approval_required, schedule_mode, same_schedule, commercial_date_id, created_by, ai_generated)
            VALUES (?,?,?,?,?,?,'draft',?,?,?,?) RETURNING id", [$tenant, $brandId, $title, $item->base_text, $item->first_comment, $item->approval_required ? 'true' : 'false',
            $item->same_schedule ? 'true' : 'false', $item->commercial_date_id, $membershipId, $item->ai_generated ? 'true' : 'false'])->id;
        $skipped = [];
        foreach (DB::select('SELECT id, social_account_id, platform_code, format, text_override, cta_type, cta_url, scheduled_at FROM content_variants WHERE content_item_id = ? ORDER BY platform_code', [$item->id]) as $v) {
            $account = $same ? $v->social_account_id : (DB::selectOne("SELECT id FROM social_accounts WHERE brand_id = ? AND platform_code = ? AND deleted_at IS NULL AND status IN ('connected','expiring')
                ORDER BY created_at LIMIT 1", [$brandId, $v->platform_code])->id ?? null);
            if ($account === null) {
                $skipped[] = $v->platform_code;

                continue;
            }
            $new = DB::selectOne("INSERT INTO content_variants (tenant_id, content_item_id, social_account_id, platform_code, format, text_override, cta_type, cta_url, scheduled_at, status)
                VALUES (?,?,?,?,?,?,?,?,?::timestamptz,'draft') ON CONFLICT (tenant_id, content_item_id, social_account_id) DO NOTHING RETURNING id",
                [$tenant, $id, $account, $v->platform_code, $v->format, $v->text_override, $v->cta_type, $v->cta_url, $date($v->scheduled_at)]);
            // El consentimiento de TikTok vale para una cuenta: en otra marca se vuelve a pedir antes de programar.
            if ($same && $new !== null && $v->platform_code === 'tiktok') {
                DB::insert('INSERT INTO content_variant_tiktok_options (tenant_id, content_variant_id, creator_nickname, privacy_level, allow_comment, allow_duet, allow_stitch, is_commercial,
                      commercial_your_brand, commercial_branded_content, consent_confirmed_at, consent_by)
                    SELECT tenant_id, ?, creator_nickname, privacy_level, allow_comment, allow_duet, allow_stitch, is_commercial, commercial_your_brand, commercial_branded_content, consent_confirmed_at, consent_by
                    FROM content_variant_tiktok_options WHERE content_variant_id = ?', [$new->id, $v->id]);
            }
        }
        if ($same) {
            DB::insert('INSERT INTO campaign_items (tenant_id, campaign_id, content_item_id) SELECT tenant_id, campaign_id, ? FROM campaign_items WHERE content_item_id = ?', [$id, $item->id]);
        }
        $this->media($item, $id, $brandId, $membershipId);

        return ['id' => $id, 'skipped' => $skipped];
    }

    /** Hacia otra marca se crea la entrada en su biblioteca con el mismo archivo. */
    private function media(object $item, string $newId, string $brandId, string $membershipId): void
    {
        $tenant = TenantContext::requireId();
        $media = DB::select('SELECT ma.*, cim.position FROM content_item_media cim JOIN media_assets ma ON ma.id = cim.media_asset_id WHERE cim.content_item_id = ? AND ma.deleted_at IS NULL ORDER BY cim.position', [$item->id]);
        foreach ($media as $m) {
            $asset = $brandId === $item->brand_id ? $m->id : (DB::selectOne('SELECT id FROM media_assets WHERE brand_id = ? AND file_id = ? AND deleted_at IS NULL LIMIT 1', [$brandId, $m->file_id])->id
                ?? DB::selectOne('INSERT INTO media_assets (tenant_id, brand_id, file_id, source, canva_design_id, canva_page, name, kind, width, height, duration_seconds, created_by)
                    VALUES (?,?,?,?,?,?,?,?,?,?,?,?) RETURNING id', [$tenant, $brandId, $m->file_id, $m->source, $m->canva_design_id, $m->canva_page, $m->name, $m->kind, $m->width, $m->height,
                    $m->duration_seconds, $membershipId])->id);
            DB::insert('INSERT INTO content_item_media (tenant_id, content_item_id, media_asset_id, position) VALUES (?,?,?,?)', [$tenant, $newId, $asset, $m->position]);
        }
    }
}

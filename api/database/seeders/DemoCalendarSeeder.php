<?php

namespace Database\Seeders;

use App\Support\TenantContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Datos de ejemplo del calendario editorial (PUB-04): diseños, dos campañas, publicaciones en todos los estados, una que se repite
 * y resultados DEMO. Solo agrega: no cambia ni borra lo que ya existe. Idempotente: si la primera campaña de ejemplo ya está, no hace nada.
 * Los diseños de demo/*.jpg son las ilustraciones del prototipo v16, no fotos ni piezas de clientes reales.
 */
final class DemoCalendarSeeder extends Seeder
{
    private const CAMPAIGN = 'd9000000-0000-0000-0000-000000000001';

    private const BRANDS = ['cafe-tunki' => 1, 'clinica-sonrie' => 2, 'el-maestro' => 3, 'pachacamac' => 4, 'academia-nova' => 5];

    /** título, marca, diseño, estado, cuándo (hora de Lima), redes => formato, campaña */
    private const ITEMS = [
        ['Barista invitado', 'cafe-tunki', 'cafe-tunki-3', 'published', '-9 days 19:00', ['instagram' => 'feed', 'facebook' => 'feed'], 1],
        ['Horario por feriado', 'el-maestro', 'el-maestro', 'published', '-7 days 10:00', ['facebook' => 'feed'], null],
        ['Resultados del simulacro', 'academia-nova', 'academia-nova', 'published', '-4 days 18:00', ['instagram' => 'feed', 'linkedin' => 'li_post'], null],
        ['Antes y después: ortodoncia', 'clinica-sonrie', 'clinica-sonrie', 'published', '-3 days 12:30', ['instagram' => 'feed'], 2],
        ['Método V60 en casa', 'cafe-tunki', 'cafe-tunki-3', 'scheduled', '+2 days 09:00', ['instagram' => 'feed'], 1],
        ['Avance de obra de diciembre', 'pachacamac', 'pachacamac', 'draft', '+4 days 19:00', ['linkedin' => 'li_post'], null],
        ['Oferta de pinturas', 'el-maestro', 'el-maestro', 'scheduled', '+6 days 13:00', ['google_business' => 'gbp_offer', 'facebook' => 'feed'], null],
        ['Frase motivadora del lunes', 'academia-nova', 'academia-nova', 'scheduled', '+7 days 09:00', ['instagram' => 'feed'], null],
        ['5 mitos de los brackets', 'clinica-sonrie', 'clinica-sonrie', 'changes_requested', '+8 days 17:00', ['facebook' => 'carousel'], 2],
        ['Cata de cafés del norte', 'cafe-tunki', 'cafe-tunki-2', 'pending_approval', '+9 days 11:00', ['google_business' => 'gbp_event', 'instagram' => 'feed'], 1],
        ['Vista desde el piso 12', 'pachacamac', 'pachacamac', 'scheduled', '+10 days 19:00', ['instagram' => 'feed', 'facebook' => 'feed'], null],
    ];

    /** Diseño de las publicaciones que ya crean datos_prueba.sql y DemoSeeder, cuando todavía no tienen ninguno. */
    private const ART = ['Brunch del sábado' => 'cafe-tunki-1', 'Brunch del domingo' => 'cafe-tunki-1', 'Espresso de origen Quillabamba' => 'cafe-tunki-2', 'Promo 2x1 limpieza dental' => 'clinica-sonrie',
        'Tip: cómo elegir taladro' => 'el-maestro', 'Recorrido depa piloto' => 'pachacamac', 'Simulacro gratuito' => 'academia-nova'];

    public function run(): void
    {
        DemoSeeder::guard();
        TenantContext::run(DemoSeeder::TENANT, function () {
            $t = DemoSeeder::TENANT;
            if (DB::selectOne('SELECT 1 AS x FROM campaigns WHERE id = ?', [self::CAMPAIGN]) !== null) {
                return;
            }
            $by = DB::selectOne("SELECT id FROM memberships WHERE user_id = 'd1000000-0000-0000-0000-000000000003'")->id;
            $media = [];
            foreach ((array) glob(__DIR__.'/demo/*.jpg') as $file) {
                $name = basename((string) $file, '.jpg');
                $slug = (string) preg_replace('/-\d+$/', '', $name);
                $media[$name] = $this->media((string) $file, $name, $this->brand($slug), $by);
            }
            $campaigns = [1 => self::CAMPAIGN, 2 => 'd9000000-0000-0000-0000-000000000002'];
            DB::insert("INSERT INTO campaigns (id, tenant_id, brand_id, name, starts_on, ends_on, color, status) VALUES
                (?, ?, ?, 'Verano con café', current_date - 10, current_date + 20, '#7A4B2A', 'active'), (?, ?, ?, 'Sonrisas de fin de año', current_date - 5, current_date + 15, '#0F7A8A', 'active')",
                [$campaigns[1], $t, $this->brand('cafe-tunki'), $campaigns[2], $t, $this->brand('clinica-sonrie')]);

            foreach (self::ART as $title => $art) {
                DB::insert('INSERT INTO content_item_media (tenant_id, content_item_id, media_asset_id, position)
                    SELECT ci.tenant_id, ci.id, ?, 1 FROM content_items ci WHERE ci.title = ? AND ci.brand_id = (SELECT brand_id FROM media_assets WHERE id = ?)
                      AND NOT EXISTS (SELECT 1 FROM content_item_media m WHERE m.content_item_id = ci.id)', [$media[$art], $title, $media[$art]]);
            }
            foreach (self::ITEMS as [$title, $slug, $art, $status, $when, $nets, $campaign]) {
                $id = $this->item($title, $this->brand($slug), $status, new \DateTimeImmutable($when, new \DateTimeZone('America/Lima')), $nets, $by);
                DB::insert('INSERT INTO content_item_media (tenant_id, content_item_id, media_asset_id, position) VALUES (?,?,?,1)', [$t, $id, $media[$art]]);
                if ($campaign !== null) {
                    DB::insert('INSERT INTO campaign_items (tenant_id, campaign_id, content_item_id) VALUES (?,?,?)', [$t, $campaigns[$campaign], $id]);
                }
            }
        });
    }

    private function brand(string $slug): string
    {
        return 'd4000000-0000-0000-0000-00000000000'.self::BRANDS[$slug];
    }

    private function media(string $file, string $name, string $brand, string $by): string
    {
        $t = DemoSeeder::TENANT;
        $disk = (string) config('filesystems.default');
        $path = "agencias/$t/marcas/$brand/".Str::uuid().'.jpg';
        $bytes = (string) file_get_contents($file);
        Storage::disk($disk)->put($path, $bytes);
        $id = DB::selectOne("INSERT INTO files (tenant_id, disk, path, original_name, mime_type, size_bytes, checksum_sha256, source, uploaded_by) VALUES (?,?,?,?,'image/jpeg',?,?,'generated',?) RETURNING id",
            [$t, $disk, $path, $name.'.jpg', strlen($bytes), hash('sha256', $bytes), $by])->id;

        return DB::selectOne("INSERT INTO media_assets (tenant_id, brand_id, file_id, source, name, kind, width, height, created_by) VALUES (?,?,?,'upload',?,'image',640,640,?) RETURNING id", [$t, $brand, $id, 'DEMO '.$name, $by])->id;
    }

    /** @param array<string,string> $nets */
    private function item(string $title, string $brand, string $status, \DateTimeImmutable $at, array $nets, string $by): string
    {
        $t = DemoSeeder::TENANT;
        $when = $at->format(DATE_ATOM);
        $created = $at->modify('-6 days')->format(DATE_ATOM);
        if ($at->modify('-6 days') > new \DateTimeImmutable) {
            $created = now()->subHour()->toAtomString();
        }
        $approval = in_array($status, ['pending_approval', 'changes_requested'], true);
        $id = DB::selectOne('INSERT INTO content_items (tenant_id, brand_id, title, base_text, status, approval_required, created_by, created_at) VALUES (?,?,?,?,?,?,?,?::timestamptz) RETURNING id',
            [$t, $brand, $title, $title.'. Texto de ejemplo para la demostración del calendario.', $status, $approval ? 'true' : 'false', $by, $created])->id;
        $log = fn (string $action, string $on) => DB::insert("INSERT INTO audit_events (tenant_id, actor_id, action, subject_type, subject_id, occurred_at) VALUES (?,?,?,'content_item',?,?::timestamptz)", [$t, $by, $action, $id, $on]);
        $log('content.created', $created);
        foreach ($nets as $net => $format) {
            $account = DB::selectOne('SELECT id FROM social_accounts WHERE brand_id = ? AND platform_code = ? ORDER BY connected_at LIMIT 1', [$brand, $net])->id;
            $variant = DB::selectOne('INSERT INTO content_variants (tenant_id, content_item_id, social_account_id, platform_code, format, scheduled_at, status, published_at) VALUES (?,?,?,?,?,?::timestamptz,?,?::timestamptz) RETURNING id',
                [$t, $id, $account, $net, $format, $when, ['scheduled' => 'scheduled', 'published' => 'published'][$status] ?? 'draft', $status === 'published' ? $when : null])->id;
            if ($status === 'published') {
                $this->results($variant, $account, $net, $format, $when);
            }
        }
        if ($approval) {
            $request = DB::selectOne('INSERT INTO approval_requests (tenant_id, content_item_id, requested_by, requested_at) VALUES (?,?,?,?::timestamptz) RETURNING id', [$t, $id, $by, now()->subMinutes(40)->toAtomString()])->id;
            $log('content.approval_requested', now()->subMinutes(40)->toAtomString());
            if ($status === 'changes_requested') {
                DB::update("UPDATE approval_requests SET status = 'changes_requested', decided_at = now(), decided_by = ? WHERE id = ?", [$by, $request]);
                DB::insert("INSERT INTO approval_comments (tenant_id, approval_request_id, author_id, body) VALUES (?,?,?,'Por favor cambien el mito 3: usemos el dato de la última campaña.')", [$t, $request, $by]);
                $log('content.changes_requested', now()->subMinutes(10)->toAtomString());
            }
        }
        if ($title === 'Frase motivadora del lunes') {
            DB::insert("INSERT INTO content_recurrences (tenant_id, content_item_id, frequency, by_weekday, local_time, next_run_at) VALUES (?,?,'weekly',?::smallint[],?,?::timestamptz)",
                [$t, $id, '{'.$at->format('N').'}', $at->format('H:i'), $at->modify('+7 days')->format(DATE_ATOM)]);
        }

        return $id;
    }

    /** Métricas DEMO de lo ya publicado. La interfaz las rotula como datos de prueba. */
    private function results(string $variant, string $account, string $net, string $format, string $when): void
    {
        $t = DemoSeeder::TENANT;
        $post = DB::selectOne('INSERT INTO external_posts (tenant_id, social_account_id, external_post_id, content_variant_id, published_at, format) VALUES (?,?,?,?,?::timestamptz,?) RETURNING id', [$t, $account, 'demo-cal-'.$variant, $variant, $when, $format])->id;
        DB::update('UPDATE content_variants SET external_post_ref = ? WHERE id = ?', [$post, $variant]);
        $values = ['instagram' => ['ig.post_reach' => 4820, 'ig.post_interactions' => 312, 'ig.post_saves' => 41], 'facebook' => ['fb.post_reach' => 2950, 'fb.post_interactions' => 128]][$net] ?? [];
        foreach ($values as $code => $value) {
            DB::insert('INSERT INTO post_metrics_daily (tenant_id, external_post_id, metric_on, metric_code, value) VALUES (?,?,current_date,?,?)', [$t, $post, $code, $value]);
        }
    }
}

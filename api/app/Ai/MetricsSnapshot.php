<?php

namespace App\Ai;

use App\Support\DataOrigin;
use Illuminate\Support\Facades\DB;

/**
 * Foto de las métricas de una marca en un periodo: es lo único que recibe la IA. Todo sale de la base (datos entregados por las redes);
 * lo que falta se enumera en «no_disponible» para que no se invente.
 */
final class MetricsSnapshot
{
    private const LABELS = ['reach' => 'Alcance', 'impressions' => 'Visualizaciones', 'interactions' => 'Interacciones', 'clicks' => 'Clics', 'video_views' => 'Reproducciones', 'followers' => 'Seguidores',
        'profile_views' => 'Visitas al perfil', 'calls' => 'Llamadas', 'directions' => 'Solicitudes de ruta'];

    /** Mínimo de publicaciones para comparar formatos u horarios. */
    private const MIN_POSTS = 6;

    /** @return array<string,mixed>|null null si no hay ningún dato en el periodo */
    public static function build(string $brandId, \DateTimeImmutable $from, \DateTimeImmutable $to, bool $samples): ?array
    {
        $scope = 'sa.brand_id = ? AND sa.deleted_at IS NULL'.($samples ? '' : ' AND NOT '.DataOrigin::SAMPLE);
        $accounts = DB::select("SELECT sa.id, sa.platform_code, p.name, sa.display_name FROM social_accounts sa JOIN platforms p ON p.code = sa.platform_code WHERE $scope AND p.kind = 'social' ORDER BY p.name", [$brandId]);
        $days = $from->diff($to)->days + 1;
        $prev = $from->modify("-$days days");
        [$f, $t, $p0, $p1] = [$from->format('Y-m-d'), $to->format('Y-m-d'), $prev->format('Y-m-d'), $from->modify('-1 day')->format('Y-m-d')];
        $rows = DB::select("SELECT sa.platform_code, p.name AS platform, md.common_code,
              sum(amd.value) FILTER (WHERE amd.metric_on BETWEEN ? AND ?)::float AS cur, sum(amd.value) FILTER (WHERE amd.metric_on BETWEEN ? AND ?)::float AS prev
            FROM account_metrics_daily amd JOIN metric_definitions md ON md.code = amd.metric_code JOIN social_accounts sa ON sa.id = amd.social_account_id JOIN platforms p ON p.code = sa.platform_code
            WHERE $scope AND md.common_code IN ('reach','impressions','interactions','clicks','video_views','profile_views','calls','directions') AND amd.metric_on BETWEEN ? AND ?
            GROUP BY sa.platform_code, p.name, md.common_code ORDER BY p.name, md.common_code", [$f, $t, $p0, $p1, $brandId, $p0, $t]);
        $indicators = [];
        foreach ($rows as $r) {
            if ($r->cur !== null) {
                $indicators[] = self::indicator("{$r->platform_code}.{$r->common_code}", (self::LABELS[$r->common_code] ?? $r->common_code)." en {$r->platform}", $r->cur, $r->prev);
            }
        }
        foreach (DB::select("SELECT x.platform_code, x.platform, sum(x.last) AS cur, sum(x.first) AS prev, min(x.first_on) AS first_on FROM (
              SELECT sa.platform_code, p.name AS platform, sa.id, (array_agg(amd.value ORDER BY amd.metric_on DESC))[1]::float AS last, (array_agg(amd.value ORDER BY amd.metric_on))[1]::float AS first, min(amd.metric_on) AS first_on, count(*) AS n
              FROM account_metrics_daily amd JOIN metric_definitions md ON md.code = amd.metric_code JOIN social_accounts sa ON sa.id = amd.social_account_id JOIN platforms p ON p.code = sa.platform_code
              WHERE $scope AND md.common_code = 'followers' AND amd.metric_on BETWEEN ? AND ? GROUP BY sa.platform_code, p.name, sa.id) x GROUP BY x.platform_code, x.platform", [$brandId, $f, $t]) as $r) {
            // En seguidores se compara el inicio y el final del periodo, no la suma de días.
            $indicators[] = self::indicator("{$r->platform_code}.followers", "Seguidores en {$r->platform}", $r->cur, $r->first_on < $t ? $r->prev : null);
        }
        $posts = self::posts($scope, $brandId, $f, $t);
        if ($indicators === [] && $posts === []) {
            return null;
        }
        $formats = self::formats($posts);
        foreach ($formats as $k => $v) {
            foreach (['alcance_promedio' => 'Alcance promedio', 'interacciones_promedio' => 'Interacciones promedio'] as $m => $label) {
                if ($v[$m] !== null) {
                    $indicators[] = self::indicator("formato.$k.$m", "$label de ".($k === 'videos' ? 'los videos' : 'las fotos y carruseles'), $v[$m], null);
                }
            }
        }
        $byInteraction = array_values(array_filter($posts, fn ($p) => $p->interactions !== null));
        usort($byInteraction, fn ($a, $b) => $b->interactions <=> $a->interactions);
        $show = fn ($p) => ['red' => $p->platform, 'formato' => $p->format, 'texto' => mb_substr((string) $p->title, 0, 160), 'publicada' => substr((string) $p->local_at, 0, 16), 'alcance' => $p->reach, 'visualizaciones' => $p->views, 'interacciones' => $p->interactions];
        $times = self::times($scope, $brandId);
        $missing = [];
        $have = array_unique(array_column($rows, 'platform_code'));
        foreach ($accounts as $a) {
            if (! in_array($a->platform_code, $have, true)) {
                $missing[] = "Métricas diarias de {$a->name} en el periodo";
            }
        }
        if (count($posts) < self::MIN_POSTS) {
            $missing[] = 'Comparación entre fotos y videos: hay menos de '.self::MIN_POSTS.' publicaciones medidas';
        }
        if ($times === []) {
            $missing[] = 'Mejores horarios: no hay suficientes publicaciones medidas en los últimos 90 días';
        }
        if (array_filter($rows, fn ($r) => $r->prev !== null) === []) {
            $missing[] = 'Periodo anterior: no hay datos para comparar';
        }

        return ['periodo' => ['desde' => $f, 'hasta' => $t, 'dias' => $days], 'origen' => $samples ? (DataOrigin::of('sa.brand_id = ?', [$brandId]) ?? 'demo') : 'real', 'redes' => array_values(array_unique(array_column($accounts, 'name'))), 'indicadores' => $indicators,
            'evolucion_semanal' => self::weekly($scope, $brandId, $f, $t), 'publicaciones_medidas' => count($posts), 'formatos' => $formats, 'mejores_horarios' => $times,
            'mejores_publicaciones' => array_map($show, array_slice($byInteraction, 0, 5)), 'publicaciones_mas_bajas' => count($byInteraction) >= self::MIN_POSTS ? array_map($show, array_slice(array_reverse($byInteraction), 0, 3)) : [], 'no_disponible' => $missing];
    }

    /** @return array{clave:string,nombre:string,valor:float,anterior:?float,variacion_pct:?float} */
    private static function indicator(string $key, string $label, float $cur, ?float $prev): array
    {
        return ['clave' => $key, 'nombre' => $label, 'valor' => round($cur, 1), 'anterior' => $prev === null ? null : round($prev, 1), 'variacion_pct' => $prev !== null && $prev > 0 ? round(($cur - $prev) / $prev * 100, 1) : null];
    }

    /** @return list<object> publicaciones del periodo con su último valor acumulado */
    private static function posts(string $scope, string $brandId, string $from, string $to): array
    {
        return DB::select("SELECT p.name AS platform, ep.format, coalesce(ci.title, ep.caption_excerpt, 'Sin texto') AS title, ep.published_at AT TIME ZONE b.timezone AS local_at, v.reach, v.interactions, v.views
            FROM external_posts ep JOIN social_accounts sa ON sa.id = ep.social_account_id JOIN brands b ON b.id = sa.brand_id JOIN platforms p ON p.code = sa.platform_code
              LEFT JOIN content_variants cv ON cv.id = ep.content_variant_id LEFT JOIN content_items ci ON ci.id = cv.content_item_id ".self::LAST."
            WHERE $scope AND (ep.published_at AT TIME ZONE b.timezone)::date BETWEEN ? AND ? AND coalesce(v.reach, v.interactions, v.views) IS NOT NULL ORDER BY ep.published_at DESC LIMIT 300", [$brandId, $from, $to]);
    }

    private const LAST = "JOIN LATERAL (SELECT max(l.value) FILTER (WHERE l.common_code = 'reach')::float AS reach, max(l.value) FILTER (WHERE l.common_code = 'interactions')::float AS interactions,
        max(l.value) FILTER (WHERE l.common_code IN ('video_views','impressions'))::float AS views FROM (SELECT DISTINCT ON (pm.metric_code) md.common_code, pm.value FROM post_metrics_daily pm
        JOIN metric_definitions md ON md.code = pm.metric_code WHERE pm.external_post_id = ep.id ORDER BY pm.metric_code, pm.metric_on DESC) l) v ON true";

    /** @param list<object> $posts @return array<string,array{publicaciones:int,alcance_promedio:?float,interacciones_promedio:?float}> */
    private static function formats(array $posts): array
    {
        if (count($posts) < self::MIN_POSTS) {
            return [];
        }
        $groups = [];
        foreach ($posts as $p) {
            $f = (string) $p->format;
            $g = match (true) {
                in_array($f, ['reel', 'video', 'tiktok_video', 'yt_short', 'yt_video'], true) => 'videos',
                in_array($f, ['image', 'carousel', 'feed', 'li_post', 'li_carousel', 'gbp_update', 'gbp_offer', 'gbp_event', 'story'], true) => 'fotos',
                default => null,
            };
            if ($g !== null) {
                $groups[$g][] = $p;
            }
        }
        $avg = function (array $rows, string $k): ?float {
            $v = array_filter(array_column($rows, $k), fn ($x) => $x !== null);

            return $v === [] ? null : round(array_sum($v) / count($v), 1);
        };

        return array_map(fn ($g) => ['publicaciones' => count($g), 'alcance_promedio' => $avg($g, 'reach'), 'interacciones_promedio' => $avg($g, 'interactions')], $groups);
    }

    /**
     * Franjas de dos horas con mejores interacciones en los últimos 90 días, en la hora de la marca.
     *
     * @return list<array{dia:string,franja:string,publicaciones:int,interacciones_promedio:float}>
     */
    public static function times(string $scope, string $brandId): array
    {
        $rows = DB::select("SELECT extract(isodow FROM ep.published_at AT TIME ZONE b.timezone)::int AS dow, (floor(extract(hour FROM ep.published_at AT TIME ZONE b.timezone) / 2) * 2)::int AS h,
              count(*)::int AS n, avg(v.interactions)::float AS avg, sum(count(*)) OVER ()::int AS total
            FROM external_posts ep JOIN social_accounts sa ON sa.id = ep.social_account_id JOIN brands b ON b.id = sa.brand_id ".self::LAST."
            WHERE $scope AND ep.published_at >= now() - interval '90 days' AND v.interactions IS NOT NULL GROUP BY 1, 2 ORDER BY 4 DESC", [$brandId]);
        if ($rows === [] || $rows[0]->total < 8) {
            return [];
        }
        $names = [1 => 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado', 'domingo'];

        return array_values(array_map(fn ($r) => ['dia' => $names[$r->dow], 'franja' => sprintf('%02d:00 a %02d:00', $r->h, $r->h + 2), 'publicaciones' => $r->n, 'interacciones_promedio' => round($r->avg, 1)],
            array_slice(array_filter($rows, fn ($r) => $r->n >= 2), 0, 5)));
    }

    /** @return list<object> */
    private static function weekly(string $scope, string $brandId, string $from, string $to): array
    {
        return DB::select("SELECT min(amd.metric_on)::text AS semana, sum(amd.value) FILTER (WHERE md.common_code = 'reach')::float AS alcance, sum(amd.value) FILTER (WHERE md.common_code = 'interactions')::float AS interacciones,
              sum(amd.value) FILTER (WHERE md.common_code IN ('impressions','video_views'))::float AS visualizaciones
            FROM account_metrics_daily amd JOIN metric_definitions md ON md.code = amd.metric_code JOIN social_accounts sa ON sa.id = amd.social_account_id
            WHERE $scope AND amd.metric_on BETWEEN ? AND ? GROUP BY (amd.metric_on - ?::date) / 7 ORDER BY 1", [$brandId, $from, $to, $from]);
    }
}

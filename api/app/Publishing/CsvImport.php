<?php

namespace App\Publishing;

use App\Support\Access;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** EQP-04 · Lee y revisa el archivo CSV de publicaciones. No guarda nada: solo dice qué filas sirven y por qué no las demás. */
final class CsvImport
{
    public const COLUMNS = ['fecha', 'hora', 'marca', 'red', 'formato', 'texto', 'enlace del archivo'];

    public const MAX_ROWS = 200;

    private const NETWORKS = ['instagram' => 'instagram', 'facebook' => 'facebook', 'linkedin' => 'linkedin', 'tiktok' => 'tiktok', 'youtube' => 'youtube',
        'google' => 'google_business', 'google business' => 'google_business', 'google business profile' => 'google_business'];

    /** Nombres habituales de cada formato, además del código y el nombre oficial. */
    private const FORMATS = ['post' => ['feed', 'li_post', 'gbp_update'], 'publicacion' => ['feed', 'li_post', 'gbp_update'], 'carrusel' => ['carousel', 'li_carousel'], 'historia' => ['story'],
        'video' => ['tiktok_video', 'yt_video', 'reel'], 'short' => ['yt_short'], 'novedad' => ['gbp_update'], 'oferta' => ['gbp_offer'], 'evento' => ['gbp_event']];

    public function __construct(private readonly Access $access) {}

    /** @return list<array<string,mixed>> filas con «row» (línea del archivo) y «error» (null si está lista) */
    public function parse(string $csv): array
    {
        $csv = (string) preg_replace('/^\xEF\xBB\xBF/', '', $csv);
        if (! mb_check_encoding($csv, 'UTF-8')) {
            $csv = mb_convert_encoding($csv, 'UTF-8', 'Windows-1252');   // Excel en español suele guardar así
        }
        $sep = substr_count((string) strtok($csv, "\n"), ';') > substr_count((string) strtok($csv, "\n"), ',') ? ';' : ',';
        $h = fopen('php://temp', 'r+');
        fwrite($h, $csv);
        rewind($h);
        $head = array_map(fn ($c) => self::norm((string) $c), fgetcsv($h, null, $sep, '"', '') ?: []);
        $missing = array_diff(array_slice(self::COLUMNS, 0, 6), $head);
        abort_if($missing !== [], 422, 'Al archivo le faltan columnas: '.implode(', ', $missing).'. Descarga la plantilla y vuelve a intentarlo.');
        [$where, $args] = $this->access->brandFilter('b.id');
        $brands = DB::select("SELECT b.id, b.name, b.slug, b.timezone FROM brands b WHERE b.deleted_at IS NULL AND b.status <> 'archived' AND $where", $args);
        $formats = DB::select('SELECT platform_code, format, name FROM platform_formats');
        $rows = [];
        $line = 1;
        while (($cells = fgetcsv($h, null, $sep, '"', '')) !== false) {
            $line++;
            if ($cells === [null] || trim(implode('', $cells)) === '') {
                continue;
            }
            abort_if(count($rows) >= self::MAX_ROWS, 422, 'El archivo tiene más de '.self::MAX_ROWS.' filas. Divídelo en partes.');
            $c = [];
            foreach ($head as $i => $name) {
                $c[$name] = trim((string) ($cells[$i] ?? ''));
            }
            $rows[] = ['row' => $line] + $this->check($c, $brands, $formats);
        }
        fclose($h);

        return $rows;
    }

    /**
     * @param  array<string,string>  $c
     * @param  array<object>  $brands
     * @param  array<object>  $formats
     * @return array<string,mixed>
     */
    private function check(array $c, array $brands, array $formats): array
    {
        $out = ['date' => $c['fecha'], 'time' => $c['hora'], 'brand' => $c['marca'], 'network' => $c['red'], 'format_label' => $c['formato'], 'text' => $c['texto'],
            'link' => $c['enlace del archivo'] ?? '', 'error' => null];
        $fail = fn (string $why) => ['error' => $why] + $out;

        $date = null;
        foreach (['Y-m-d', 'd/m/Y'] as $f) {
            $d = DateTimeImmutable::createFromFormat('!'.$f, $c['fecha']);
            if ($d !== false && $d->format($f) === $c['fecha']) {
                $date = $d->format('Y-m-d');
            }
        }
        if ($date === null) {
            return $fail('Fecha inválida');
        }
        if (preg_match('/^([01]?\d|2[0-3]):[0-5]\d$/', $c['hora']) !== 1) {
            return $fail('Hora inválida');
        }
        $brand = null;
        foreach ($brands as $b) {
            if (in_array(self::norm($c['marca']), [self::norm($b->name), $b->slug], true)) {
                $brand = $b;
            }
        }
        if ($brand === null) {
            return $fail('Marca no encontrada');
        }
        if (! $this->access->canBrand('content.create', $brand->id, 'work')) {
            return $fail('No tienes permiso en esta marca');
        }
        $platform = self::NETWORKS[self::norm($c['red'])] ?? null;
        if ($platform === null) {
            return $fail('Red no válida');
        }
        $account = DB::selectOne("SELECT sa.id, p.text_limit FROM social_accounts sa JOIN platforms p ON p.code = sa.platform_code WHERE sa.brand_id = ? AND sa.platform_code = ? AND sa.deleted_at IS NULL
            AND sa.status IN ('connected','expiring') ORDER BY sa.created_at LIMIT 1", [$brand->id, $platform]);
        if ($account === null) {
            return $fail('Red no conectada');
        }
        $wanted = self::norm($c['formato']);
        $format = null;
        foreach ($formats as $f) {
            if ($f->platform_code === $platform && $format === null && ($f->format === $wanted || self::norm($f->name) === $wanted || in_array($f->format, self::FORMATS[$wanted] ?? [], true))) {
                $format = $f->format;
            }
        }
        if ($format === null) {
            return $fail('Formato no válido');
        }
        $at = new DateTimeImmutable("$date {$c['hora']}", new DateTimeZone($brand->timezone));
        if ($at <= new DateTimeImmutable) {
            return $fail('La fecha ya pasó');
        }
        if ($c['texto'] === '') {
            return $fail('Falta el texto');
        }
        if ($account->text_limit !== null && mb_strlen($c['texto']) > $account->text_limit) {
            return $fail("El texto supera los {$account->text_limit} caracteres");
        }
        if ($out['link'] !== '' && ! str_starts_with($out['link'], 'https://')) {
            return $fail('El enlace debe empezar con https://');
        }

        return ['brand_id' => $brand->id, 'brand' => $brand->name, 'platform' => $platform, 'account_id' => $account->id, 'format' => $format, 'scheduled_at' => $at->format(DATE_ATOM)] + $out;
    }

    private static function norm(string $s): string
    {
        return trim((string) preg_replace('/\s+/', ' ', Str::lower(Str::ascii($s))));
    }
}

<?php

namespace App\Media;

/** Direcciones firmadas y temporales para que una red descargue un archivo. No dependen del dominio, así funcionan detrás de un proxy o túnel. */
final class PublicMedia
{
    public static function path(string $tenantId, string $fileId, ?string $variant, string $ext, int $minutes = 180): string
    {
        $exp = now()->addMinutes($minutes)->timestamp;

        return "/api/public/media/$tenantId/$fileId.$ext?".http_build_query(['v' => $variant ?? '', 'e' => $exp, 's' => self::sign($tenantId, $fileId, $variant ?? '', $exp)]);
    }

    public static function valid(string $tenantId, string $fileId, string $variant, int $exp, string $sig): bool
    {
        return $exp >= now()->timestamp && hash_equals(self::sign($tenantId, $fileId, $variant, $exp), $sig);
    }

    private static function sign(string $tenantId, string $fileId, string $variant, int $exp): string
    {
        return hash_hmac('sha256', "media|$tenantId|$fileId|$variant|$exp", (string) config('app.key'));
    }
}

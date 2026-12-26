<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** URL temporal firmada para que la red descargue el archivo al publicar. */
final class FileUrls
{
    public static function signed(string $fileId, int $minutes = 60): string
    {
        $f = DB::selectOne('SELECT disk, path FROM files WHERE id = ?', [$fileId]) ?? throw new \RuntimeException('Archivo no encontrado');
        return Storage::disk($f->disk)->temporaryUrl($f->path, now()->addMinutes($minutes));
    }
}

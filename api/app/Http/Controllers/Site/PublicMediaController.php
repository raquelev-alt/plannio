<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Media\FileResponse;
use App\Media\MediaFile;
use App\Media\PublicMedia;
use App\Support\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/** Archivo temporal y firmado para que Instagram, TikTok o Google lo descarguen al publicar. */
final class PublicMediaController extends Controller
{
    public function show(Request $request, string $tenant, string $file, string $ext): Response
    {
        $variant = (string) $request->query('v', '');
        abort_unless(in_array($variant, ['', 'jpg', 'mp4'], true) && self::isUuid($tenant) && self::isUuid($file)
            && PublicMedia::valid($tenant, $file, $variant, (int) $request->query('e'), (string) $request->query('s')), 403, 'Dirección vencida o no válida.');
        $f = TenantContext::run($tenant, fn () => DB::selectOne('SELECT id, disk, path, mime_type, size_bytes FROM files WHERE id = ? AND deleted_at IS NULL', [$file]));
        abort_if($f === null, 404, 'No encontramos este archivo.');
        if ($variant === '') {
            return FileResponse::make($request, $f->disk, $f->path, $f->mime_type, 'private, max-age=600');
        }
        $derived = preg_replace('/\.\w+$/', '', $f->path).".red.$variant";
        if (! Storage::disk($f->disk)->exists($derived)) {
            $m = new MediaFile($tenant, $f->id, $f->disk, $f->path, $f->mime_type, (int) $f->size_bytes);
            Storage::disk($f->disk)->writeStream($derived, fopen($m->localPath($variant), 'rb'));
        }

        return FileResponse::make($request, $f->disk, $derived, $variant === 'jpg' ? 'image/jpeg' : 'video/mp4', 'private, max-age=600');
    }
}

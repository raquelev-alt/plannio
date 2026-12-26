<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** MED-01 · Guarda un archivo ya validado en la biblioteca de una marca. */
final class MediaStore
{
    public const MIMES = ['image/jpeg', 'image/png', 'image/webp', 'video/mp4', 'video/quicktime'];

    public const MAX_BYTES = 51200 * 1024;

    /** @return object{id:string,name:string,kind:string} */
    public static function save(UploadedFile $file, string $brandId, string $membershipId): object
    {
        $tenant = TenantContext::requireId();
        $mime = (string) $file->getMimeType();
        $kind = str_starts_with($mime, 'video/') ? 'video' : 'image';
        $disk = (string) config('filesystems.default');
        $path = "agencias/$tenant/marcas/$brandId/".Str::uuid().'.'.($file->guessExtension() ?: 'bin');
        Storage::disk($disk)->put($path, (string) file_get_contents($file->getRealPath()));
        [$w, $h] = $kind === 'image' ? (@getimagesize($file->getRealPath()) ?: [null, null]) : [null, null];
        $fileId = DB::selectOne("INSERT INTO files (tenant_id, disk, path, original_name, mime_type, size_bytes, checksum_sha256, source, uploaded_by) VALUES (?,?,?,?,?,?,?,'upload',?) RETURNING id",
            [$tenant, $disk, $path, mb_substr($file->getClientOriginalName(), 0, 200), $mime, $file->getSize(), hash_file('sha256', $file->getRealPath()), $membershipId])->id;

        return DB::selectOne("INSERT INTO media_assets (tenant_id, brand_id, file_id, source, name, kind, width, height, created_by) VALUES (?,?,?,'upload',?,?,?,?,?) RETURNING id, name, kind",
            [$tenant, $brandId, $fileId, mb_substr(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME), 0, 120) ?: 'Archivo', $kind, $w, $h, $membershipId]);
    }
}

<?php

namespace App\Support;

use App\Media\MediaTools;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** MED-01 · Guarda un archivo ya validado en la biblioteca de una marca. */
final class MediaStore
{
    /** Tipo real del archivo => extensión con la que se guarda. */
    public const TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'video/mp4' => 'mp4', 'video/quicktime' => 'mov', 'video/webm' => 'webm'];

    public const EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp', 'mp4', 'mov', 'webm'];

    /** Tope de los archivos que se importan desde un enlace. */
    public const REMOTE_MAX_BYTES = 51200 * 1024;

    /** @param array{width?:int|null,height?:int|null,duration?:float|null} $client medidas leídas por el navegador; solo se usan si el servidor no puede leerlas */
    public static function save(UploadedFile $file, string $brandId, string $membershipId, array $client = []): object
    {
        $tenant = TenantContext::requireId();
        $mime = self::mime($file);
        $kind = str_starts_with($mime, 'video/') ? 'video' : 'image';
        $real = (string) $file->getRealPath();
        if ($kind === 'image') {
            $size = @getimagesize($real);
            // Un archivo dañado o con la extensión cambiada no se guarda.
            abort_if($size === false, 422, 'La imagen está dañada o no se puede leer. Expórtala de nuevo y vuelve a subirla.');
            [$w, $h, $duration] = [$size[0], $size[1], null];
        } else {
            $p = MediaTools::probe($real);
            [$w, $h, $duration] = [$p['width'] ?? $client['width'] ?? null, $p['height'] ?? $client['height'] ?? null, $p['duration'] ?? $client['duration'] ?? null];
        }
        $disk = (string) config('filesystems.default');
        $path = "agencias/$tenant/marcas/$brandId/".Str::uuid().'.'.self::TYPES[$mime];
        $in = fopen($real, 'rb');
        try {
            // Por partes: un video de 200 MB no pasa entero por la memoria.
            $ok = Storage::disk($disk)->writeStream($path, $in);
        } catch (\Throwable $e) {
            report($e);
            $ok = false;
        } finally {
            if (is_resource($in)) {
                fclose($in);
            }
        }
        abort_unless($ok, 503, 'No pudimos guardar el archivo en el almacén. Comprueba que el servicio de archivos esté encendido y vuelve a intentarlo.');
        $fileId = DB::selectOne("INSERT INTO files (tenant_id, disk, path, original_name, mime_type, size_bytes, checksum_sha256, source, uploaded_by) VALUES (?,?,?,?,?,?,?,'upload',?) RETURNING id",
            [$tenant, $disk, $path, mb_substr($file->getClientOriginalName(), 0, 200), $mime, $file->getSize(), hash_file('sha256', $real), $membershipId])->id;

        return DB::selectOne("INSERT INTO media_assets (tenant_id, brand_id, file_id, source, name, kind, width, height, duration_seconds, created_by) VALUES (?,?,?,'upload',?,?,?,?,?,?)
            RETURNING id, name, kind, width, height, duration_seconds::float AS duration, ?::text AS mime_type, ?::bigint AS size_bytes",
            [$tenant, $brandId, $fileId, mb_substr(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME), 0, 120) ?: 'Archivo', $kind, $w, $h, $duration, $membershipId, $mime, $file->getSize()]);
    }

    /** Tipo según el contenido. Algunos MOV y WebM se detectan con nombres equivalentes. */
    public static function mime(UploadedFile $file): string
    {
        $mime = (string) $file->getMimeType();

        return ['video/x-matroska' => 'video/webm', 'audio/webm' => 'video/webm', 'video/x-m4v' => 'video/mp4', 'image/pjpeg' => 'image/jpeg'][$mime] ?? $mime;
    }
}

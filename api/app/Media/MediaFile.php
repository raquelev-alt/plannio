<?php

namespace App\Media;

use App\Integrations\Exceptions\FatalPublishException;
use Illuminate\Support\Facades\Storage;

/** Archivo de una publicación, listo para enviarse a una red: por sus bytes o por una dirección pública temporal. */
final class MediaFile
{
    /** @var array<string,string> copias locales por variante; se borran al terminar */
    private array $local = [];

    public function __construct(
        public readonly string $tenantId,
        public readonly string $fileId,
        public readonly string $disk,
        public readonly string $path,
        public readonly string $mime,
        public readonly int $size,
        public readonly string $name = '',
        public readonly ?int $width = null,
        public readonly ?int $height = null,
        public readonly ?float $duration = null,
    ) {}

    public function isVideo(): bool
    {
        return str_starts_with($this->mime, 'video/');
    }

    /** ¿Ya está en el formato pedido? */
    private function needs(?string $variant): bool
    {
        return match ($variant) {
            'jpg' => $this->mime !== 'image/jpeg',
            'mp4' => $this->mime !== 'video/mp4',
            default => false,
        };
    }

    /** Copia en disco local (convertida si hace falta), para enviarla por sus bytes. */
    public function localPath(?string $variant = null): string
    {
        $key = $this->needs($variant) ? (string) $variant : 'original';
        if (isset($this->local[$key]) && is_file($this->local[$key])) {
            return $this->local[$key];
        }
        if ($key !== 'original') {
            $to = tempnam(sys_get_temp_dir(), 'pln').'.'.$variant;
            MediaTools::convert($this->localPath(), $to, (string) $variant);

            return $this->local[$key] = $to;
        }
        $in = Storage::disk($this->disk)->readStream($this->path) ?? throw new FatalPublishException("No encontramos el archivo «{$this->name}» en el almacén. Vuelve a subirlo.");
        $to = (string) tempnam(sys_get_temp_dir(), 'pln');
        $out = fopen($to, 'wb');
        stream_copy_to_stream($in, $out);
        fclose($out);
        fclose($in);

        return $this->local[$key] = $to;
    }

    /** Dirección pública configurada, o null si este servidor no es accesible desde Internet (por ejemplo, localhost). */
    public static function publicBase(): ?string
    {
        $base = rtrim((string) config('plannio.urls.media'), '/');
        $host = (string) parse_url($base, PHP_URL_HOST);
        $private = filter_var($host, FILTER_VALIDATE_IP) !== false && filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;

        return parse_url($base, PHP_URL_SCHEME) !== 'https' || $host === 'localhost' || str_ends_with($host, '.localhost') || $private ? null : $base;
    }

    public static function needsPublicBase(string $network): string
    {
        return "$network descarga la foto desde Internet y este servidor no tiene una dirección pública. Quien administra debe definir PLANNIO_MEDIA_PUBLIC_URL con una dirección https.";
    }

    /** Dirección temporal que la red puede descargar. Falla con una explicación si el servidor no es accesible desde Internet. */
    public function publicUrl(string $network, ?string $variant = null): string
    {
        $base = self::publicBase() ?? throw new FatalPublishException(self::needsPublicBase($network));

        return $base.PublicMedia::path($this->tenantId, $this->fileId, $this->needs($variant) ? $variant : null, $this->extension($variant));
    }

    private function extension(?string $variant): string
    {
        return $this->needs($variant) ? (string) $variant : (['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'video/mp4' => 'mp4', 'video/quicktime' => 'mov', 'video/webm' => 'webm'][$this->mime] ?? 'bin');
    }

    public function __destruct()
    {
        foreach ($this->local as $p) {
            @unlink($p);
        }
    }
}

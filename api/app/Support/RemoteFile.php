<?php

namespace App\Support;

use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * EQP-04 · Descarga el archivo enlazado en una importación. El enlace lo escribe una persona, así que solo se aceptan
 * direcciones públicas por https: se resuelve el nombre, se rechazan redes internas, se fija esa IP para la conexión
 * (no puede cambiar entre la revisión y la descarga) y no se siguen redirecciones.
 */
final class RemoteFile
{
    /** @param (Closure(string):list<string>)|null $resolver */
    public function __construct(private readonly ?Closure $resolver = null) {}

    public function fetch(string $url): UploadedFile
    {
        $parts = parse_url($url);
        $host = strtolower((string) ($parts['host'] ?? ''));
        if (($parts['scheme'] ?? '') !== 'https' || $host === '' || isset($parts['user']) || (isset($parts['port']) && $parts['port'] !== 443)) {
            throw new RuntimeException('El enlace debe empezar con https://');
        }
        $ips = $this->resolver ? ($this->resolver)($host) : (gethostbynamel($host) ?: []);
        if ($ips === []) {
            throw new RuntimeException('No encontramos el servidor del enlace');
        }
        foreach ($ips as $ip) {
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false || str_starts_with($ip, '100.')) {
                throw new RuntimeException('El enlace no es público');
            }
        }
        $tmp = (string) tempnam(sys_get_temp_dir(), 'imp');
        register_shutdown_function(static fn () => is_file($tmp) && unlink($tmp));
        try {
            $r = Http::timeout(30)->connectTimeout(5)->withOptions([
                'allow_redirects' => false, 'proxy' => '',
                'curl' => [CURLOPT_RESOLVE => ["$host:443:{$ips[0]}"]],
                'progress' => function ($total, $done) {
                    if (max($total, $done) > MediaStore::REMOTE_MAX_BYTES) {
                        throw new RuntimeException('El archivo supera los 50 MB');
                    }
                },
            ])->get($url);
        } catch (\Throwable $e) {
            throw new RuntimeException(str_contains($e->getMessage(), '50 MB') ? 'El archivo supera los 50 MB' : 'No pudimos descargar el archivo', 0, $e);
        }
        if (! $r->ok()) {
            throw new RuntimeException('El enlace no entrega el archivo directamente');
        }
        file_put_contents($tmp, $r->body());
        $file = new UploadedFile($tmp, basename((string) ($parts['path'] ?? '')) ?: 'archivo', null, null, true);
        // Se valida por el contenido real, no por lo que diga el servidor.
        if (! isset(MediaStore::TYPES[MediaStore::mime($file)])) {
            throw new RuntimeException('El enlace no es una imagen o video admitido');
        }

        return $file;
    }
}

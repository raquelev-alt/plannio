<?php

namespace App\Media;

use Symfony\Component\Process\Process;

/** Lee y convierte archivos con ffmpeg. Si el servidor no lo tiene, lo dice en vez de fallar en silencio. */
final class MediaTools
{
    /** @return array{width:?int,height:?int,duration:?float} */
    public static function probe(string $path): array
    {
        $p = self::run([(string) config('plannio.media.ffprobe'), '-v', 'error', '-select_streams', 'v:0', '-show_entries', 'stream=width,height,duration:stream_tags=rotate:format=duration', '-of', 'json', $path], 30);
        $j = $p === null ? [] : (json_decode($p, true) ?: []);
        $s = $j['streams'][0] ?? [];
        $d = $s['duration'] ?? $j['format']['duration'] ?? null;

        return ['width' => isset($s['width']) ? (int) $s['width'] : null, 'height' => isset($s['height']) ? (int) $s['height'] : null, 'duration' => is_numeric($d) ? round((float) $d, 2) : null];
    }

    /** Convierte a JPEG (Instagram solo acepta ese formato) o a MP4 H.264/AAC (lo que aceptan todas las redes). */
    public static function convert(string $from, string $to, string $variant): void
    {
        $args = match ($variant) {
            'jpg' => ['-i', $from, '-frames:v', '1', '-vf', 'format=yuvj420p', '-q:v', '2', $to],
            'mp4' => ['-i', $from, '-c:v', 'libx264', '-preset', 'veryfast', '-crf', '21', '-pix_fmt', 'yuv420p', '-vf', 'scale=trunc(iw/2)*2:trunc(ih/2)*2', '-c:a', 'aac', '-b:a', '160k', '-movflags', '+faststart', $to],
            default => throw new \InvalidArgumentException("Formato desconocido: $variant"),
        };
        if (self::run([(string) config('plannio.media.ffmpeg'), '-y', '-v', 'error', ...$args], 540) === null || ! is_file($to) || filesize($to) === 0) {
            throw new \RuntimeException('No pudimos convertir el archivo al formato que pide la red. Comprueba que el servidor tenga ffmpeg.');
        }
    }

    /** @param list<string> $cmd */
    private static function run(array $cmd, int $timeout): ?string
    {
        try {
            $p = new Process($cmd, null, null, null, $timeout);
            $p->run();

            return $p->isSuccessful() ? $p->getOutput() : null;
        } catch (\Throwable) {
            return null;
        }
    }
}

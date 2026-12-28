<?php

namespace App\Media;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Entrega un archivo del almacén por partes y con «Range»: sin eso, Safari no reproduce videos y no se puede adelantar. */
final class FileResponse
{
    public static function make(Request $request, string $disk, string $path, string $mime, string $cache): Response
    {
        $fs = Storage::disk($disk);
        abort_unless($fs->exists($path), 404, 'No encontramos este archivo.');
        $size = $fs->size($path);
        $headers = ['Content-Type' => $mime, 'Accept-Ranges' => 'bytes', 'Cache-Control' => $cache, 'Content-Security-Policy' => "default-src 'none'; media-src 'self'; style-src 'unsafe-inline'", 'X-Content-Type-Options' => 'nosniff', 'ETag' => '"'.md5($path.$size).'"'];
        if ($request->headers->get('If-None-Match') === $headers['ETag']) {
            return response('', 304, $headers);
        }
        [$from, $to, $status] = [0, $size - 1, 200];
        if (preg_match('/^bytes=(\d*)-(\d*)$/', (string) $request->headers->get('Range'), $m) && $m[1].$m[2] !== '') {
            $from = $m[1] === '' ? max(0, $size - (int) $m[2]) : (int) $m[1];
            $to = $m[1] === '' || $m[2] === '' ? $size - 1 : min((int) $m[2], $size - 1);
            if ($from > $to || $from >= $size) {
                return response('', 416, ['Content-Range' => "bytes */$size"]);
            }
            $status = 206;
            $headers['Content-Range'] = "bytes $from-$to/$size";
        }
        $length = $to - $from + 1;

        return new StreamedResponse(function () use ($fs, $path, $from, $length) {
            $in = $fs->readStream($path);
            if ($in === null) {
                return;
            }
            // Un flujo remoto no siempre permite saltar: si no puede, se lee y se descarta hasta el inicio pedido.
            if ($from > 0 && ! (stream_get_meta_data($in)['seekable'] && fseek($in, $from) === 0)) {
                for ($skip = $from; $skip > 0 && ! feof($in);) {
                    $skip -= strlen((string) fread($in, min(65536, $skip)));
                }
            }
            for ($left = $length; $left > 0 && ! feof($in) && connection_status() === CONNECTION_NORMAL;) {
                $chunk = (string) fread($in, min(65536, $left));
                $left -= strlen($chunk);
                echo $chunk;
                flush();
            }
            fclose($in);
        }, $status, $headers + ['Content-Length' => (string) $length]);
    }
}

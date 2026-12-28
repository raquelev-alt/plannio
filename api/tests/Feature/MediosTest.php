<?php

use App\Media\PublicMedia;
use App\Publishing\MediaRules;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/** Video real de dos segundos generado con ffmpeg. */
function clip(string $ext): string
{
    $out = sys_get_temp_dir().'/plannio-prueba-'.bin2hex(random_bytes(4)).".$ext";
    $codec = $ext === 'webm' ? '-c:v libvpx -b:v 200k' : '-c:v libx264 -pix_fmt yuv420p';
    exec("ffmpeg -v error -y -f lavfi -i testsrc=duration=2:size=320x240:rate=10 $codec ".escapeshellarg($out), $o, $code);
    if ($code !== 0) {
        test()->markTestSkipped('ffmpeg no está instalado en este equipo.');
    }

    return $out;
}

it('MED-01 sube fotos y videos de verdad: tipo, medidas y duración salen del archivo', function (string $ext, string $mime) {
    Storage::fake('local');
    $a = agency();
    $path = clip($ext);
    $r = as_($a, 'designer')->post('/api/media', ['brand_id' => $a['brands'][0], 'file' => new UploadedFile($path, "video.$ext", $mime, null, true)], ['Accept' => 'application/json'])->assertCreated();
    expect($r->json('kind'))->toBe('video')->and($r->json('mime_type'))->toBe($mime)->and($r->json('width'))->toBe(320)->and(round((float) $r->json('duration')))->toBe(2.0);
    $url = '/api/media/'.$r->json('id').'/file';
    // El reproductor pide el video por partes.
    $part = as_($a, 'designer')->get($url, ['Range' => 'bytes=0-99'])->assertStatus(206)->assertHeader('Content-Type', $mime)->assertHeader('Content-Length', '100');
    expect($part->headers->get('Content-Range'))->toBe('bytes 0-99/'.filesize($path))->and($part->streamedContent())->toBe(substr((string) file_get_contents($path), 0, 100));
    expect(as_($a, 'designer')->get($url)->assertOk()->streamedContent())->toBe((string) file_get_contents($path));
    unlink($path);
})->with([['mp4', 'video/mp4'], ['mov', 'video/quicktime'], ['webm', 'video/webm']]);

it('MED-01 rechaza una imagen dañada y un archivo más grande que el límite, con un mensaje claro', function () {
    Storage::fake('local');
    config(['plannio.media.max_mb' => 1]);
    $a = agency();
    $up = fn (UploadedFile $f) => as_($a, 'designer')->post('/api/media', ['brand_id' => $a['brands'][0], 'file' => $f], ['Accept' => 'application/json'])->assertStatus(422)->json('message');
    $tmp = tempnam(sys_get_temp_dir(), 'up');
    file_put_contents($tmp, "\x89PNG\r\n\x1a\n\0\0\0\rIHDR");
    expect($up(new UploadedFile($tmp, 'rota.png', 'image/png', null, true)))->toMatch('/dañada|no es un formato admitido/')
        ->and($up(UploadedFile::fake()->create('grande.jpg', 2048, 'image/jpeg')))->toContain('supera los 1 MB');
});

it('MED-01 la dirección temporal para las redes está firmada, vence y no abre otros archivos', function () {
    Storage::fake('local');
    $a = agency();
    $id = as_($a, 'designer')->post('/api/media', ['brand_id' => $a['brands'][0], 'file' => UploadedFile::fake()->image('f.png', 30, 30)], ['Accept' => 'application/json'])->json('id');
    $file = row('SELECT file_id AS id FROM media_assets WHERE id = ?', [$id])->id;
    app('auth')->forgetGuards();
    $this->flushSession();
    $url = PublicMedia::path($a['tenant'], $file, null, 'png', 10);
    $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/png');
    $this->get(str_replace("$file.png", '00000000-0000-0000-0000-000000000000.png', $url))->assertForbidden();
    // Instagram solo recibe JPG: el PNG se convierte al entregarlo.
    $jpg = $this->get(PublicMedia::path($a['tenant'], $file, 'jpg', 'jpg', 10))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    expect(substr($jpg->streamedContent(), 0, 2))->toBe("\xFF\xD8");
    $this->travel(11)->minutes();
    $this->get($url)->assertForbidden();
});

it('PUB-02 cada red revisa sus archivos antes de programar', function () {
    $f = fn (string $kind, ?float $s = null) => (object) ['kind' => $kind, 'size_bytes' => 1000, 'duration' => $s];
    expect(MediaRules::problem('instagram', 'feed', [], 'x'))->toContain('al menos una foto')->and(MediaRules::problem('instagram', 'reel', [$f('image')], 'x'))->toContain('un solo video')
        ->and(MediaRules::problem('instagram', 'feed', [$f('image')], 'x'))->toBeNull()->and(MediaRules::problem('youtube', 'yt_short', [$f('video', 200)], 'x'))->toContain('3 minutos')
        ->and(MediaRules::problem('tiktok', 'tiktok_video', [], 'x'))->not->toBeNull()->and(MediaRules::problem('facebook', 'feed', [], ''))->not->toBeNull()->and(MediaRules::problem('facebook', 'feed', [], 'Hola'))->toBeNull();
    $a = agency();
    $id = draft($a, 0, 'designer', ['media_asset_ids' => []]);
    as_($a, 'designer')->postJson("/api/content/$id/schedule")->assertStatus(422)->assertJsonPath('message', 'Instagram: necesita al menos una foto o un video.');
});

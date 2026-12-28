<?php

namespace App\Integrations\Platforms;

use App\Integrations\Data\ExternalAccount;
use App\Integrations\Data\ExternalPost;
use App\Integrations\Data\MetricPoint;
use App\Integrations\Data\OAuthTokens;
use App\Integrations\Data\PublishRequest;
use App\Integrations\Data\PublishResult;
use App\Integrations\Data\PublishStatus;
use App\Integrations\Exceptions\FatalPublishException;
use App\Integrations\Exceptions\PermissionException;
use App\Integrations\Exceptions\RateLimitedException;
use App\Integrations\Exceptions\RetryableException;
use App\Integrations\Exceptions\TokenExpiredException;
use App\Media\MediaFile;
use Illuminate\Http\Client\Response;

/**
 * TikTok for Developers (contenido orgánico). Los anuncios usan otro portal (TikTok API for Business).
 * Al publicar se respetan las opciones de content_variant_tiktok_options.
 */
final class TikTokConnector extends AbstractOAuthConnector
{
    private const API = 'https://open.tiktokapis.com/v2/';

    private const REASONS = [
        'duration_check_failed' => 'la duración del video no es válida para esta cuenta', 'file_format_check_failed' => 'el formato del archivo no es compatible',
        'frame_rate_check_failed' => 'los cuadros por segundo del video no son compatibles', 'picture_size_check_failed' => 'el tamaño de la imagen no es compatible',
        'photo_pull_failed' => 'TikTok no pudo descargar la foto', 'video_pull_failed' => 'TikTok no pudo descargar el video', 'auth_removed' => 'la persona retiró el permiso',
        'spam_risk' => 'TikTok la marcó como riesgo de spam', 'spam_risk_text' => 'TikTok marcó el texto como riesgo de spam', 'spam_risk_too_many_posts' => 'la cuenta llegó al máximo diario de publicaciones por API',
        'spam_risk_user_banned_from_posting' => 'TikTok bloqueó las publicaciones de esta cuenta', 'publish_cancelled' => 'el envío se canceló', 'internal' => 'TikTok tuvo un error interno',
    ];

    protected function label(): string
    {
        return 'TikTok';
    }

    protected function authorizeEndpoint(): string
    {
        return 'https://www.tiktok.com/v2/auth/authorize/';
    }

    protected function authorizeParams(string $state, array $scopes): array
    {
        return [
            'client_key' => $this->settings['client_id'],
            'redirect_uri' => $this->settings['redirect_uri'],
            'state' => $state,
            'response_type' => 'code',
            'scope' => implode(',', $scopes),
            'disable_auto_auth' => 1,       // muestra siempre qué cuenta se está autorizando
        ];
    }

    public function exchangeCode(string $code): OAuthTokens
    {
        return $this->token(['grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => $this->requireSetting('redirect_uri')]);
    }

    public function refresh(OAuthTokens $tokens): OAuthTokens
    {
        if ($tokens->refreshToken === null) {
            throw new TokenExpiredException('TikTok no entregó un permiso renovable. Vuelve a conectar la cuenta.');
        }

        return $this->token(['grant_type' => 'refresh_token', 'refresh_token' => $tokens->refreshToken]);
    }

    /** @param array<string,string> $params */
    private function token(array $params): OAuthTokens
    {
        $t = $this->send(fn () => $this->http()->asForm()->post(self::API.'oauth/token/', ['client_key' => $this->requireSetting('client_id'), 'client_secret' => $this->requireSetting('client_secret')] + $params))->json();

        return new OAuthTokens((string) $t['access_token'], $t['refresh_token'] ?? null, self::inSeconds($t['expires_in'] ?? 86400), self::scopeList($t['scope'] ?? ''), self::inSeconds($t['refresh_expires_in'] ?? null));
    }

    public function revoke(OAuthTokens $tokens): void
    {
        $this->http()->asForm()->post(self::API.'oauth/revoke/', ['client_key' => $this->requireSetting('client_id'), 'client_secret' => $this->requireSetting('client_secret'), 'token' => $tokens->accessToken]);
    }

    public function verifyCredentials(): array
    {
        try {
            $this->send(fn () => $this->http()->asForm()->post(self::API.'oauth/token/', ['client_key' => $this->requireSetting('client_id'), 'client_secret' => $this->requireSetting('client_secret'), 'grant_type' => 'client_credentials']));

            return ['ok' => true, 'detail' => 'TikTok reconoció la aplicación y su secreto.'];
        } catch (\Throwable $e) {
            return ['ok' => false, 'detail' => $e->getMessage()];
        }
    }

    public function listAccounts(OAuthTokens $tokens): array
    {
        $u = $this->user($tokens, 'open_id,display_name,avatar_url,username');

        return [new ExternalAccount('tiktok', (string) $u['open_id'], (string) ($u['display_name'] ?? 'Cuenta de TikTok'), isset($u['username']) ? '@'.$u['username'] : null, null, null, ['username' => $u['username'] ?? null], $u['avatar_url'] ?? null)];
    }

    /** @return array<string,mixed> */
    private function user(OAuthTokens $t, string $fields): array
    {
        return $this->send(fn () => $this->http($t->accessToken)->get(self::API.'user/info/', ['fields' => $fields]))->json('data.user') ?? [];
    }

    public function supportsPublishing(): bool
    {
        return $this->platform === 'tiktok';
    }

    /**
     * Lo que TikTok permite hoy a la cuenta: se consulta antes de publicar, como piden sus reglas.
     *
     * @return array{nickname:string,privacy:list<string>,comment_disabled:bool,duet_disabled:bool,stitch_disabled:bool,max_seconds:int}
     */
    public function creatorInfo(OAuthTokens $t): array
    {
        $d = $this->send(fn () => $this->http($t->accessToken)->withBody('{}', 'application/json; charset=UTF-8')->post(self::API.'post/publish/creator_info/query/'))->json('data') ?? [];

        return ['nickname' => (string) ($d['creator_nickname'] ?? ''), 'privacy' => array_values($d['privacy_level_options'] ?? []), 'comment_disabled' => (bool) ($d['comment_disabled'] ?? false),
            'duet_disabled' => (bool) ($d['duet_disabled'] ?? false), 'stitch_disabled' => (bool) ($d['stitch_disabled'] ?? false), 'max_seconds' => (int) ($d['max_video_post_duration_sec'] ?? 600)];
    }

    public function publish(OAuthTokens $tokens, PublishRequest $request): PublishResult
    {
        $o = $request->platformOptions;
        $info = $this->creatorInfo($tokens);
        $privacy = (string) ($o['privacy_level'] ?? '');
        if (! in_array($privacy, $info['privacy'], true)) {
            throw new FatalPublishException('TikTok no permite hoy esa privacidad para esta cuenta. Opciones disponibles: '.implode(', ', $info['privacy']).'.', 'tiktok');
        }
        $common = ['privacy_level' => $privacy, 'disable_comment' => (bool) ($o['disable_comment'] ?? true) || $info['comment_disabled'],
            'brand_content_toggle' => (bool) ($o['brand_content_toggle'] ?? false), 'brand_organic_toggle' => (bool) ($o['brand_organic_toggle'] ?? false)];
        $video = $request->videos()[0] ?? null;
        if ($video === null) {
            return $this->publishPhotos($tokens, $request, $common);
        }
        if ($video->duration !== null && $video->duration > $info['max_seconds']) {
            throw new FatalPublishException("Esta cuenta de TikTok admite videos de hasta {$info['max_seconds']} segundos.", 'tiktok');
        }
        $path = $video->localPath();
        $size = (int) filesize($path);
        [$chunk, $count] = self::chunks($size);
        $r = $this->send(fn () => $this->json($tokens)->post(self::API.'post/publish/video/init/', [
            'post_info' => $common + ['title' => mb_substr($request->text, 0, 2200), 'disable_duet' => (bool) ($o['disable_duet'] ?? true) || $info['duet_disabled'], 'disable_stitch' => (bool) ($o['disable_stitch'] ?? true) || $info['stitch_disabled']],
            'source_info' => ['source' => 'FILE_UPLOAD', 'video_size' => $size, 'chunk_size' => $chunk, 'total_chunk_count' => $count]]));
        $url = (string) $r->json('data.upload_url');
        $h = fopen($path, 'rb');
        for ($i = 0; $i < $count; $i++) {
            $from = $i * $chunk;
            $len = $i === $count - 1 ? $size - $from : $chunk;
            $body = (string) stream_get_contents($h, $len, $from);
            $this->send(fn () => $this->http(null, 300)->withHeaders(['Content-Range' => "bytes $from-".($from + $len - 1)."/$size"])->withBody($body, $video->mime)->put($url), $i === $count - 1);
        }
        fclose($h);

        return PublishResult::submitted((string) $r->json('data.publish_id'), 'TikTok recibió el video y lo está procesando.');
    }

    /** Partes de 5 a 64 MB; la última lleva el resto. @return array{0:int,1:int} */
    public static function chunks(int $size): array
    {
        $part = 20 * 1024 * 1024;

        return $size <= $part ? [$size, 1] : [$part, intdiv($size, $part)];
    }

    /** @param array<string,mixed> $common */
    private function publishPhotos(OAuthTokens $t, PublishRequest $q, array $common): PublishResult
    {
        if ($q->images() === []) {
            throw new FatalPublishException('TikTok necesita un video o al menos una foto.', 'tiktok');
        }
        $r = $this->send(fn () => $this->json($t)->post(self::API.'post/publish/content/init/', [
            'post_info' => $common + ['title' => self::firstLine($q->text, 90), 'description' => mb_substr($q->text, 0, 4000), 'auto_add_music' => true],
            'source_info' => ['source' => 'PULL_FROM_URL', 'photo_cover_index' => 0, 'photo_images' => array_map(fn (MediaFile $m) => $m->publicUrl('TikTok', 'jpg'), array_slice($q->images(), 0, 35))],
            'post_mode' => 'DIRECT_POST', 'media_type' => 'PHOTO']), true);

        return PublishResult::submitted((string) $r->json('data.publish_id'), 'TikTok está descargando las fotos.');
    }

    private function json(OAuthTokens $t): \Illuminate\Http\Client\PendingRequest
    {
        return $this->http($t->accessToken)->contentType('application/json; charset=UTF-8');
    }

    public function checkPublication(OAuthTokens $tokens, string $externalAccountId, string $ref, array $accountMeta = []): PublishStatus
    {
        $d = $this->send(fn () => $this->json($tokens)->post(self::API.'post/publish/status/fetch/', ['publish_id' => $ref]))->json('data') ?? [];
        if (($d['status'] ?? null) === 'FAILED') {
            $why = (string) ($d['fail_reason'] ?? '');

            return PublishStatus::rejected('TikTok no la publicó: '.(self::REASONS[$why] ?? $why).'.');
        }
        if (($d['status'] ?? null) !== 'PUBLISH_COMPLETE') {
            return PublishStatus::processing('TikTok está procesando el contenido.');
        }
        // TikTok escribe así el nombre del campo. Solo llega cuando la publicación es pública y pasó su revisión.
        $id = $d['publicaly_available_post_id'][0] ?? null;
        $user = $accountMeta['username'] ?? null;

        return PublishStatus::confirmed((string) ($id ?? $ref), $id !== null && $user ? "https://www.tiktok.com/@$user/video/$id" : null, $id === null);
    }

    public function fetchAccountMetrics(OAuthTokens $tokens, string $externalAccountId, \DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        $n = $this->user($tokens, 'follower_count')['follower_count'] ?? null;   // TikTok solo entrega el total de hoy, no el historial

        return is_numeric($n) ? [new MetricPoint('tt.followers', new \DateTimeImmutable('today'), (float) $n)] : [];
    }

    public function fetchPosts(OAuthTokens $tokens, string $externalAccountId, \DateTimeImmutable $since, array $accountMeta = []): array
    {
        $out = [];
        $cursor = null;
        do {
            $d = $this->send(fn () => $this->json($tokens)->post(self::API.'video/list/?fields=id,title,video_description,create_time,cover_image_url,share_url,view_count,like_count,comment_count,share_count',
                ['max_count' => 20] + ($cursor !== null ? ['cursor' => $cursor] : [])))->json('data') ?? [];
            foreach ($d['videos'] ?? [] as $v) {
                $at = (new \DateTimeImmutable)->setTimestamp((int) $v['create_time']);
                if ($at < $since) {
                    return $out;
                }
                $out[] = new ExternalPost((string) $v['id'], $at, 'video', $v['share_url'] ?? null, $v['video_description'] ?? $v['title'] ?? null, $v['cover_image_url'] ?? null,
                    ['tt.post_views' => (float) ($v['view_count'] ?? 0), 'tt.post_interactions' => (float) (($v['like_count'] ?? 0) + ($v['comment_count'] ?? 0) + ($v['share_count'] ?? 0))]);
            }
            $cursor = $d['cursor'] ?? null;
        } while (($d['has_more'] ?? false) && count($out) < 100);

        return $out;
    }

    protected function isError(Response $r): bool
    {
        $e = $r->json('error');

        return is_string($e) ? $e !== '' : (is_array($e) && ($e['code'] ?? 'ok') !== 'ok');
    }

    protected function toException(Response $r): \Throwable
    {
        $code = is_array($r->json('error')) ? (string) ($r->json('error.code') ?? '') : (string) $r->json('error');
        $msg = $this->errorMessage($r);

        return match (true) {
            in_array($code, ['access_token_invalid', 'invalid_grant'], true) => new TokenExpiredException('TikTok ya no acepta el acceso guardado. Vuelve a conectar la cuenta.'),
            $code === 'scope_not_authorized' => new PermissionException('TikTok indica que falta un permiso. Vuelve a conectar la cuenta y acepta todos los permisos.', 'tiktok', $r->status()),
            $code === 'unaudited_client_can_only_post_to_private_accounts' => new PermissionException('La aplicación de TikTok aún no pasó la auditoría de publicación: solo puede publicar en cuentas privadas y como «Solo yo». Quien administra debe solicitar la auditoría.', 'tiktok', $r->status()),
            $code === 'url_ownership_unverified' => new PermissionException('TikTok exige verificar el dominio de PLANNIO_MEDIA_PUBLIC_URL en su portal antes de descargar fotos.', 'tiktok', $r->status()),
            in_array($code, ['rate_limit_exceeded', 'spam_risk_too_many_posts', 'reached_active_user_cap'], true) => new RateLimitedException('TikTok alcanzó un límite de publicaciones. '.$msg, $code === 'rate_limit_exceeded' ? 60 : 7200),
            $r->serverError() => new RetryableException('TikTok no está disponible.', $r->status()),
            $r->successful() || $code !== '' => new FatalPublishException("TikTok rechazó la solicitud. $msg", 'tiktok', $r->status()),
            default => parent::toException($r),
        };
    }
}

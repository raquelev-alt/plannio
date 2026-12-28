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
use App\Integrations\Exceptions\TokenExpiredException;
use App\Media\MediaFile;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;

/** Páginas de empresa con la Community Management API. La versión se envía en cada llamada (encabezado Linkedin-Version). */
final class LinkedInConnector extends AbstractOAuthConnector
{
    private const REST = 'https://api.linkedin.com/rest/';

    protected function label(): string
    {
        return 'LinkedIn';
    }

    protected function authorizeEndpoint(): string
    {
        return 'https://www.linkedin.com/oauth/v2/authorization';
    }

    protected function authorizeParams(string $state, array $scopes): array
    {
        return [
            'response_type' => 'code',
            'client_id' => $this->settings['client_id'],
            'redirect_uri' => $this->settings['redirect_uri'],
            'state' => $state,
            'scope' => implode(' ', $scopes),
        ];
    }

    private function rest(OAuthTokens $t, int $timeout = 60): PendingRequest
    {
        return $this->http($t->accessToken, $timeout)->withHeaders(['Linkedin-Version' => $this->requireSetting('api_version'), 'X-Restli-Protocol-Version' => '2.0.0']);
    }

    public function exchangeCode(string $code): OAuthTokens
    {
        return $this->token(['grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => $this->requireSetting('redirect_uri')]);
    }

    public function refresh(OAuthTokens $tokens): OAuthTokens
    {
        if ($tokens->refreshToken === null) {
            throw new TokenExpiredException('LinkedIn no entregó un permiso renovable a esta aplicación. Vuelve a conectar la cuenta.');
        }

        return $this->token(['grant_type' => 'refresh_token', 'refresh_token' => $tokens->refreshToken], $tokens);
    }

    /** @param array<string,string> $params */
    private function token(array $params, ?OAuthTokens $previous = null): OAuthTokens
    {
        $t = $this->send(fn () => $this->http()->asForm()->post('https://www.linkedin.com/oauth/v2/accessToken', ['client_id' => $this->requireSetting('client_id'), 'client_secret' => $this->requireSetting('client_secret')] + $params))->json();

        return new OAuthTokens((string) $t['access_token'], $t['refresh_token'] ?? $previous?->refreshToken, self::inSeconds($t['expires_in'] ?? null), self::scopeList($t['scope'] ?? '') ?: ($previous->scopes ?? []), self::inSeconds($t['refresh_token_expires_in'] ?? null));
    }

    public function verifyCredentials(): array
    {
        // Igual que Google: con un código inexistente, LinkedIn distingue entre «código inválido» y «aplicación inválida».
        $r = $this->http()->asForm()->post('https://www.linkedin.com/oauth/v2/accessToken', ['client_id' => $this->requireSetting('client_id'), 'client_secret' => $this->requireSetting('client_secret'),
            'grant_type' => 'authorization_code', 'code' => 'verificacion-plannio', 'redirect_uri' => $this->requireSetting('redirect_uri')]);
        $e = (string) $r->json('error');

        return $e === 'invalid_client' || $r->status() === 401
            ? ['ok' => false, 'detail' => 'LinkedIn no reconoce el ID o el secreto de la aplicación.']
            : ['ok' => in_array($e, ['invalid_request', 'invalid_grant'], true), 'detail' => 'LinkedIn respondió: '.mb_substr((string) ($r->json('error_description') ?? $e), 0, 200)];
    }

    public function listAccounts(OAuthTokens $tokens): array
    {
        $out = [];
        $r = $this->send(fn () => $this->rest($tokens)->get(self::REST.'organizationAcls', ['q' => 'roleAssignee', 'role' => 'ADMINISTRATOR', 'state' => 'APPROVED', 'count' => 100]));
        foreach ($r->json('elements') ?? [] as $e) {
            $urn = (string) ($e['organization'] ?? $e['organizationTarget'] ?? '');
            $id = substr($urn, (int) strrpos($urn, ':') + 1);
            $o = $this->send(fn () => $this->rest($tokens)->get(self::REST."organizations/$id"))->json();
            $out[] = new ExternalAccount('linkedin', $urn, (string) ($o['localizedName'] ?? "Página $id"), isset($o['vanityName']) ? '@'.$o['vanityName'] : null);
        }

        return $out;
    }

    public function supportsPublishing(): bool
    {
        return $this->platform === 'linkedin';
    }

    public function publish(OAuthTokens $tokens, PublishRequest $request): PublishResult
    {
        $video = $request->videos()[0] ?? null;
        if ($video !== null) {
            if (count($request->media) > 1) {
                throw new FatalPublishException('LinkedIn no mezcla un video con otros archivos en la misma publicación.', 'linkedin');
            }

            return PublishResult::submitted('video:'.json_encode(['urn' => $this->uploadVideo($tokens, $request->externalAccountId, $video), 'text' => $request->text, 'title' => $request->title], JSON_UNESCAPED_UNICODE),
                'LinkedIn recibió el video y lo está procesando.');
        }
        $images = array_map(fn (MediaFile $m) => $this->uploadImage($tokens, $request->externalAccountId, $m), array_slice($request->images(), 0, 20));
        $content = match (true) {
            count($images) === 1 => ['media' => ['id' => $images[0]]],
            count($images) > 1 => ['multiImage' => ['images' => array_map(fn ($i) => ['id' => $i], $images)]],
            $request->ctaUrl !== null => ['article' => ['source' => $request->ctaUrl, 'title' => self::firstLine($request->title ?: $request->text, 200)]],
            default => null,
        };
        $urn = $this->createPost($tokens, $request->externalAccountId, $request->text, $content);

        return new PublishResult($urn, "https://www.linkedin.com/feed/update/$urn");
    }

    /** @param array<string,mixed>|null $content */
    private function createPost(OAuthTokens $t, string $author, string $text, ?array $content): string
    {
        $r = $this->send(fn () => $this->rest($t)->post(self::REST.'posts', array_filter(['author' => $author, 'commentary' => self::escape($text), 'visibility' => 'PUBLIC',
            'distribution' => ['feedDistribution' => 'MAIN_FEED', 'targetEntities' => [], 'thirdPartyDistributionChannels' => []], 'content' => $content, 'lifecycleState' => 'PUBLISHED'], fn ($v) => $v !== null)
            + ['isReshareDisabledByAuthor' => false]), true);

        return $r->header('x-restli-id') ?: throw new FatalPublishException('LinkedIn no devolvió el identificador de la publicación. Revisa la página antes de reintentar.', 'linkedin');
    }

    /** El texto de LinkedIn usa un formato propio: sus signos reservados se escriben con barra invertida. Los hashtags se dejan tal cual. */
    public static function escape(string $text): string
    {
        return (string) preg_replace('/[\\\\|{}@\[\]()<>*_~]/', '\\\\$0', $text);
    }

    private function uploadImage(OAuthTokens $t, string $owner, MediaFile $m): string
    {
        $v = $this->send(fn () => $this->rest($t)->post(self::REST.'images?action=initializeUpload', ['initializeUploadRequest' => ['owner' => $owner]]))->json('value');
        $path = $m->localPath($m->mime === 'image/webp' ? 'jpg' : null);   // LinkedIn acepta JPG, PNG y GIF
        $this->send(fn () => $this->http($t->accessToken, 180)->withBody(\GuzzleHttp\Psr7\Utils::streamFor(fopen($path, 'rb')), 'application/octet-stream')->put((string) $v['uploadUrl']));

        return (string) $v['image'];
    }

    private function uploadVideo(OAuthTokens $t, string $owner, MediaFile $m): string
    {
        $path = $m->localPath('mp4');
        $v = $this->send(fn () => $this->rest($t)->post(self::REST.'videos?action=initializeUpload', ['initializeUploadRequest' => ['owner' => $owner, 'fileSizeBytes' => filesize($path), 'uploadCaptions' => false, 'uploadThumbnail' => false]]))->json('value');
        $parts = [];
        $h = fopen($path, 'rb');
        foreach ($v['uploadInstructions'] as $i) {
            $body = (string) stream_get_contents($h, $i['lastByte'] - $i['firstByte'] + 1, $i['firstByte']);
            $parts[] = trim($this->send(fn () => $this->http(null, 300)->withBody($body, 'application/octet-stream')->put((string) $i['uploadUrl']))->header('ETag'), '"');
        }
        fclose($h);
        $this->send(fn () => $this->rest($t)->post(self::REST.'videos?action=finalizeUpload', ['finalizeUploadRequest' => ['video' => $v['video'], 'uploadToken' => $v['uploadToken'] ?? '', 'uploadedPartIds' => $parts]]));

        return (string) $v['video'];
    }

    public function checkPublication(OAuthTokens $tokens, string $externalAccountId, string $ref, array $accountMeta = []): PublishStatus
    {
        /** @var array{urn:string,text:string,title:?string} $d */
        $d = json_decode(substr($ref, 6), true);
        $r = $this->send(fn () => $this->rest($tokens)->get(self::REST.'videos/'.rawurlencode($d['urn'])));
        if ($r->json('status') === 'PROCESSING_FAILED') {
            return PublishStatus::rejected('LinkedIn no pudo procesar el video. '.$r->json('processingFailureReason'));
        }
        if ($r->json('status') !== 'AVAILABLE') {
            return PublishStatus::processing('LinkedIn está procesando el video.');
        }
        $urn = $this->createPost($tokens, $externalAccountId, $d['text'], ['media' => ['id' => $d['urn'], 'title' => self::firstLine($d['title'] ?: $d['text'], 200)]]);

        return PublishStatus::confirmed($urn, "https://www.linkedin.com/feed/update/$urn");
    }

    public function fetchAccountMetrics(OAuthTokens $tokens, string $externalAccountId, \DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        $out = [];
        $urn = rawurlencode($externalAccountId);
        $n = $this->send(fn () => $this->http($tokens->accessToken)->get("https://api.linkedin.com/v2/networkSizes/$externalAccountId?edgeType=CompanyFollowedByMember"))->json('firstDegreeSize');
        if (is_numeric($n)) {
            $out[] = new MetricPoint('li.followers', new \DateTimeImmutable('today'), (float) $n);
        }
        $range = '(timeRange:(start:'.($from->getTimestamp() * 1000).',end:'.($to->modify('+1 day')->getTimestamp() * 1000).'),timeGranularityType:DAY)';
        foreach ($this->send(fn () => $this->rest($tokens)->get(self::REST."organizationalEntityShareStatistics?q=organizationalEntity&organizationalEntity=$urn&timeIntervals=$range"))->json('elements') ?? [] as $e) {
            $day = (new \DateTimeImmutable('@'.intdiv((int) $e['timeRange']['start'], 1000)));
            $s = $e['totalShareStatistics'] ?? [];
            foreach (['li.impressions' => $s['impressionCount'] ?? null, 'li.reach' => $s['uniqueImpressionsCount'] ?? $s['uniqueImpressionsCounts'] ?? null, 'li.clicks' => $s['clickCount'] ?? null,
                'li.interactions' => isset($s['likeCount']) ? $s['likeCount'] + ($s['commentCount'] ?? 0) + ($s['shareCount'] ?? 0) : null] as $code => $v) {
                if ($v !== null) {
                    $out[] = new MetricPoint($code, $day, (float) $v);
                }
            }
        }

        return $out;
    }

    public function fetchPosts(OAuthTokens $tokens, string $externalAccountId, \DateTimeImmutable $since, array $accountMeta = []): array
    {
        $author = rawurlencode($externalAccountId);
        $posts = array_filter($this->send(fn () => $this->rest($tokens)->withHeaders(['X-RestLi-Method' => 'FINDER'])->get(self::REST."posts?author=$author&q=author&count=50&sortBy=CREATED"))->json('elements') ?? [],
            fn ($p) => ($p['publishedAt'] ?? 0) >= $since->getTimestamp() * 1000);
        $stats = [];
        foreach (['share' => 'shares', 'ugcPost' => 'ugcPosts'] as $type => $param) {
            $urns = array_map(fn ($p) => rawurlencode($p['id']), array_filter($posts, fn ($p) => str_contains((string) $p['id'], ":$type:")));
            if ($urns === []) {
                continue;
            }
            foreach ($this->send(fn () => $this->rest($tokens)->get(self::REST."organizationalEntityShareStatistics?q=organizationalEntity&organizationalEntity=$author&$param=List(".implode(',', $urns).')'))->json('elements') ?? [] as $e) {
                $stats[(string) ($e[$type] ?? '')] = $e['totalShareStatistics'] ?? [];
            }
        }
        $out = [];
        foreach ($posts as $p) {
            $s = $stats[$p['id']] ?? [];   // LinkedIn omite las publicaciones sin actividad
            $m = ['li.post_impressions' => (float) ($s['impressionCount'] ?? 0), 'li.post_clicks' => (float) ($s['clickCount'] ?? 0), 'li.post_interactions' => (float) (($s['likeCount'] ?? 0) + ($s['commentCount'] ?? 0) + ($s['shareCount'] ?? 0))];
            $reach = $s['uniqueImpressionsCount'] ?? $s['uniqueImpressionsCounts'] ?? null;
            $media = (string) ($p['content']['media']['id'] ?? '');
            $out[] = new ExternalPost((string) $p['id'], new \DateTimeImmutable('@'.intdiv((int) $p['publishedAt'], 1000)), match (true) {
                str_contains($media, ':video:') => 'video', isset($p['content']['multiImage']) => 'carousel', $media !== '' => 'image', default => 'text'
            }, 'https://www.linkedin.com/feed/update/'.$p['id'], $p['commentary'] ?? null, null, $reach === null ? $m : $m + ['li.post_reach' => (float) $reach]);
        }

        return $out;
    }

    protected function toException(Response $r): \Throwable
    {
        return $r->json('error') === 'invalid_grant' || $r->json('code') === 'REVOKED_ACCESS_TOKEN'
            ? new TokenExpiredException('LinkedIn ya no acepta el acceso guardado. Vuelve a conectar la cuenta.') : parent::toException($r);
    }
}

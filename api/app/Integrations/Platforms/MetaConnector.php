<?php

namespace App\Integrations\Platforms;

use App\Integrations\Contracts\AdsConnector;
use App\Integrations\Contracts\InboxConnector;
use App\Integrations\Data\ExternalAccount;
use App\Integrations\Data\ExternalConversation;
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

/** Facebook, Instagram (con inicio de sesión de Facebook) y Meta Ads comparten app y autorización. Graph API v26.0. */
final class MetaConnector extends AbstractOAuthConnector implements AdsConnector, InboxConnector
{
    protected function label(): string
    {
        return ['facebook' => 'Facebook', 'instagram' => 'Instagram', 'meta_ads' => 'Meta Ads'][$this->platform] ?? 'Meta';
    }

    private function version(): string
    {
        return $this->requireSetting('api_version');
    }

    private function graph(string $path): string
    {
        return 'https://graph.facebook.com/'.$this->version().'/'.ltrim($path, '/');
    }

    protected function authorizeEndpoint(): string
    {
        return "https://www.facebook.com/{$this->version()}/dialog/oauth";
    }

    protected function authorizeParams(string $state, array $scopes): array
    {
        return [
            'client_id' => $this->settings['client_id'],
            'redirect_uri' => $this->settings['redirect_uri'],
            'state' => $state,
            'response_type' => 'code',
            'scope' => implode(',', $scopes),
            'auth_type' => 'rerequest',      // vuelve a pedir los permisos que la persona haya rechazado antes
        ];
    }

    // ---------------------------------------------------------------- Autorización

    public function exchangeCode(string $code): OAuthTokens
    {
        $short = $this->token(['redirect_uri' => $this->requireSetting('redirect_uri'), 'code' => $code]);

        // El acceso inicial dura una o dos horas: se cambia por uno de larga duración (unos 60 días).
        return $this->describe($this->token(['grant_type' => 'fb_exchange_token', 'fb_exchange_token' => (string) $short['access_token']]));
    }

    public function refresh(OAuthTokens $tokens): OAuthTokens
    {
        return $this->describe($this->token(['grant_type' => 'fb_exchange_token', 'fb_exchange_token' => $tokens->accessToken]));
    }

    /** @param array<string,string> $params @return array<string,mixed> */
    private function token(array $params): array
    {
        return $this->send(fn () => $this->http()->asForm()->post($this->graph('oauth/access_token'),
            ['client_id' => $this->requireSetting('client_id'), 'client_secret' => $this->requireSetting('client_secret')] + $params))->json();
    }

    /** Completa el acceso con los permisos que la persona aceptó y la fecha real en que habrá que renovarlo. @param array<string,mixed> $t */
    private function describe(array $t): OAuthTokens
    {
        $access = (string) $t['access_token'];
        $perms = $this->send(fn () => $this->http($access)->get($this->graph('me/permissions')))->json('data') ?? [];
        $scopes = array_values(array_map(fn ($p) => (string) $p['permission'], array_filter($perms, fn ($p) => ($p['status'] ?? '') === 'granted')));

        return new OAuthTokens($access, null, self::inSeconds($t['expires_in'] ?? null) ?? new \DateTimeImmutable('+60 days'), $scopes);
    }

    public function revoke(OAuthTokens $tokens): void
    {
        // Quitar el permiso en Meta afecta a todas las páginas de la persona, así que aquí solo se borra el acceso guardado.
    }

    public function verifyCredentials(): array
    {
        try {
            $this->send(fn () => $this->http()->asForm()->post($this->graph('oauth/access_token'), ['client_id' => $this->requireSetting('client_id'),
                'client_secret' => $this->requireSetting('client_secret'), 'grant_type' => 'client_credentials']));

            return ['ok' => true, 'detail' => 'Meta reconoció la aplicación y su secreto.'];
        } catch (\Throwable $e) {
            return ['ok' => false, 'detail' => $e->getMessage()];
        }
    }

    public function listAccounts(OAuthTokens $tokens): array
    {
        if ($this->platform === 'meta_ads') {
            return array_map(fn ($a) => new ExternalAccount('meta_ads', (string) $a['id'], (string) ($a['name'] ?? $a['id']), null, (string) $a['currency'], null,
                ['timezone' => $a['timezone_name'] ?? null, 'account_status' => $a['account_status'] ?? null]),
                $this->pages($tokens, 'me/adaccounts', ['fields' => 'id,name,currency,timezone_name,account_status']));
        }
        $fields = 'id,name,username,access_token,tasks,picture{url},instagram_business_account{id,username,name,profile_picture_url}';
        $out = [];
        foreach ($this->pages($tokens, 'me/accounts', ['fields' => $fields]) as $p) {
            // El acceso de cada página sirve mientras dure la autorización de la persona.
            $page = isset($p['access_token']) ? new OAuthTokens((string) $p['access_token'], null, $tokens->expiresAt, $tokens->scopes) : $tokens;
            if ($this->platform === 'facebook') {
                $out[] = new ExternalAccount('facebook', (string) $p['id'], (string) $p['name'], isset($p['username']) ? '@'.$p['username'] : null, null, $page,
                    ['can_publish' => in_array('CREATE_CONTENT', $p['tasks'] ?? [], true)], $p['picture']['data']['url'] ?? null);
            } elseif (isset($p['instagram_business_account']['id'])) {
                $ig = $p['instagram_business_account'];
                $out[] = new ExternalAccount('instagram', (string) $ig['id'], (string) ($ig['name'] ?? $ig['username'] ?? $p['name']), isset($ig['username']) ? '@'.$ig['username'] : null, null, $page,
                    ['page_id' => (string) $p['id'], 'page_name' => (string) $p['name']], $ig['profile_picture_url'] ?? null);
            }
        }

        return $out;
    }

    /** @param array<string,mixed> $query @return list<array<string,mixed>> */
    private function pages(OAuthTokens $tokens, string $path, array $query, int $max = 500): array
    {
        $out = [];
        $after = null;
        do {
            $r = $this->send(fn () => $this->http($tokens->accessToken)->get($this->graph($path), $query + ['limit' => 100] + ($after ? ['after' => $after] : [])));
            array_push($out, ...($r->json('data') ?? []));
            $after = $r->json('paging.next') !== null ? $r->json('paging.cursors.after') : null;
        } while ($after !== null && count($out) < $max);

        return $out;
    }

    // ---------------------------------------------------------------- Publicación

    public function supportsPublishing(): bool
    {
        return in_array($this->platform, ['facebook', 'instagram'], true);
    }

    public function publish(OAuthTokens $tokens, PublishRequest $request): PublishResult
    {
        return $this->platform === 'instagram' ? $this->publishInstagram($tokens, $request) : $this->publishFacebook($tokens, $request);
    }

    private function publishFacebook(OAuthTokens $t, PublishRequest $q): PublishResult
    {
        $page = $q->externalAccountId;
        $video = $q->videos()[0] ?? null;
        $images = $q->images();
        if ($q->format === 'story') {
            if ($video !== null) {
                return $this->facebookVideoSession($t, $page, 'video_stories', $video, []);
            }
            $img = $images[0] ?? throw new FatalPublishException('Una historia necesita una foto o un video.', 'facebook');
            $r = $this->send(fn () => $this->http($t->accessToken)->post($this->graph("$page/photo_stories"), ['photo_id' => $this->uploadPhoto($t, $page, $img)]), true);

            return $this->facebookResult($t, (string) ($r->json('post_id') ?? $r->json('id')));
        }
        if ($video !== null) {
            if (count($q->media) > 1) {
                throw new FatalPublishException('Facebook no mezcla un video con otros archivos en la misma publicación.', 'facebook');
            }
            if ($q->format === 'reel') {
                return $this->facebookVideoSession($t, $page, 'video_reels', $video, ['video_state' => 'PUBLISHED', 'description' => $q->text]);
            }
            $r = $this->send(fn () => $this->http($t->accessToken, 540)->attach('source', fopen($video->localPath('mp4'), 'rb'), 'video.mp4')
                ->post('https://graph-video.facebook.com/'.$this->version()."/$page/videos", ['description' => $q->text]), true);

            return PublishResult::submitted('video:'.$r->json('id'), 'Facebook recibió el video y lo está procesando.');
        }
        if (count($images) === 1) {
            $r = $this->send(fn () => $this->http($t->accessToken, 180)->attach('source', fopen($images[0]->localPath(), 'rb'), basename($images[0]->path))
                ->post($this->graph("$page/photos"), ['caption' => $q->text]), true);

            return $this->facebookResult($t, (string) ($r->json('post_id') ?? $r->json('id')));
        }
        $body = array_filter(['message' => $q->text, 'link' => $images === [] ? $q->ctaUrl : null]);
        foreach ($images as $i => $img) {
            $body["attached_media[$i]"] = json_encode(['media_fbid' => $this->uploadPhoto($t, $page, $img)]);
        }
        $r = $this->send(fn () => $this->http($t->accessToken)->asForm()->post($this->graph("$page/feed"), $body), true);

        return $this->facebookResult($t, (string) $r->json('id'));
    }

    private function uploadPhoto(OAuthTokens $t, string $page, MediaFile $img): string
    {
        return (string) $this->send(fn () => $this->http($t->accessToken, 180)->attach('source', fopen($img->localPath(), 'rb'), basename($img->path))
            ->post($this->graph("$page/photos"), ['published' => 'false']))->json('id');
    }

    /** Reels e historias en video: abrir sesión, enviar los bytes y publicar. @param array<string,string> $finish */
    private function facebookVideoSession(OAuthTokens $t, string $page, string $edge, MediaFile $video, array $finish): PublishResult
    {
        $start = $this->send(fn () => $this->http($t->accessToken)->post($this->graph("$page/$edge"), ['upload_phase' => 'start']));
        $id = (string) $start->json('video_id');
        $this->rupload($t, (string) ($start->json('upload_url') ?? 'https://rupload.facebook.com/video-upload/'.$this->version()."/$id"), $video);
        $this->send(fn () => $this->http($t->accessToken)->post($this->graph("$page/$edge"), ['upload_phase' => 'finish', 'video_id' => $id] + $finish), true);

        return PublishResult::submitted("video:$id", 'Facebook recibió el video y lo está procesando.');
    }

    private function rupload(OAuthTokens $t, string $url, MediaFile $video): void
    {
        $path = $video->localPath('mp4');
        $this->send(fn () => $this->http(null, 540)->withHeaders(['Authorization' => 'OAuth '.$t->accessToken, 'offset' => '0', 'file_size' => (string) filesize($path)])
            ->withBody(\GuzzleHttp\Psr7\Utils::streamFor(fopen($path, 'rb')), 'application/octet-stream')->post($url));
    }

    private function facebookResult(OAuthTokens $t, string $id): PublishResult
    {
        // La red ya devolvió el identificador: está publicada. El enlace es un dato adicional.
        try {
            $link = $this->send(fn () => $this->http($t->accessToken)->get($this->graph($id), ['fields' => 'permalink_url']))->json('permalink_url');
        } catch (\Throwable) {
            $link = null;
        }

        return new PublishResult($id, is_string($link) ? $link : "https://www.facebook.com/$id");
    }

    private function publishInstagram(OAuthTokens $t, PublishRequest $q): PublishResult
    {
        $ig = $q->externalAccountId;
        if ($q->media === []) {
            throw new FatalPublishException('Instagram no publica solo texto: agrega una foto o un video.', 'instagram');
        }
        if (count($q->media) > 1 && $q->format !== 'story') {
            if (count($q->media) > 10) {
                throw new FatalPublishException('Instagram admite hasta 10 archivos por carrusel.', 'instagram');
            }
            $children = array_map(fn (MediaFile $m) => $this->container($t, $ig, $m, ['is_carousel_item' => 'true'] + ($m->isVideo() ? ['media_type' => 'VIDEO'] : [])), $q->media);

            return $this->settle($t, $ig, 'children:'.json_encode(['ids' => $children, 'caption' => $q->text], JSON_UNESCAPED_UNICODE));
        }
        $m = $q->media[0];
        $type = $q->format === 'story' ? ['media_type' => 'STORIES'] : ($m->isVideo() ? ['media_type' => 'REELS', 'share_to_feed' => 'true'] : []);

        return $this->settle($t, $ig, 'container:'.$this->container($t, $ig, $m, $type + ($q->format === 'story' ? [] : ['caption' => $q->text])));
    }

    /** @param array<string,string> $params */
    private function container(OAuthTokens $t, string $ig, MediaFile $m, array $params): string
    {
        // Los videos se envían por sus bytes; las fotos solo se aceptan por dirección pública y en JPEG.
        $params += $m->isVideo() ? ['upload_type' => 'resumable'] : ['image_url' => $m->publicUrl('Instagram', 'jpg')];
        $r = $this->send(fn () => $this->http($t->accessToken)->post($this->graph("$ig/media"), $params));
        $id = (string) $r->json('id');
        if ($m->isVideo()) {
            $this->rupload($t, (string) ($r->json('uri') ?? "https://rupload.facebook.com/ig-api-upload/{$this->version()}/$id"), $m);
        }

        return $id;
    }

    /** Las fotos suelen estar listas en segundos: se espera un momento y, si no, sigue la cola de confirmación. */
    private function settle(OAuthTokens $t, string $ig, string $ref): PublishResult
    {
        for ($i = 0; $i < 4; $i++) {
            $s = $this->checkPublication($t, $ig, $ref);
            if ($s->state === 'confirmed') {
                return new PublishResult((string) $s->externalPostId, $s->permalink);
            }
            if ($s->state === 'rejected') {
                throw new FatalPublishException((string) $s->detail, 'instagram');
            }
            $ref = $s->ref ?? $ref;
            \Illuminate\Support\Sleep::for(2)->seconds();
        }

        return PublishResult::submitted($ref, 'Instagram está procesando el contenido.');
    }

    public function checkPublication(OAuthTokens $tokens, string $externalAccountId, string $ref, array $accountMeta = []): PublishStatus
    {
        [$kind, $value] = explode(':', $ref, 2) + [1 => ''];

        return match ($kind) {
            'video' => $this->checkFacebookVideo($tokens, $value),
            'children' => $this->checkChildren($tokens, $externalAccountId, $value),
            'container' => $this->checkContainer($tokens, $externalAccountId, $value),
            default => PublishStatus::rejected('Referencia de envío desconocida.'),
        };
    }

    private function checkFacebookVideo(OAuthTokens $t, string $id): PublishStatus
    {
        $r = $this->send(fn () => $this->http($t->accessToken)->get($this->graph($id), ['fields' => 'status,permalink_url,post_id']));
        $status = $r->json('status.video_status');
        if (in_array($status, ['error', 'expired', 'upload_failed'], true)) {
            return PublishStatus::rejected('Facebook no pudo procesar el video. '.($r->json('status.processing_phase.errors.0.message') ?? $r->json('status.publishing_phase.errors.0.message') ?? ''));
        }
        if ($status !== 'ready' || ! in_array($r->json('status.publishing_phase.status') ?? 'complete', ['complete', 'published'], true)) {
            return PublishStatus::processing('Facebook está procesando el video.');
        }
        $link = $r->json('permalink_url');

        return PublishStatus::confirmed((string) ($r->json('post_id') ?? $id), is_string($link) ? (str_starts_with($link, 'http') ? $link : "https://www.facebook.com$link") : "https://www.facebook.com/$id");
    }

    private function checkChildren(OAuthTokens $t, string $ig, string $json): PublishStatus
    {
        /** @var array{ids:list<string>,caption:string} $d */
        $d = json_decode($json, true);
        foreach ($d['ids'] as $id) {
            $r = $this->send(fn () => $this->http($t->accessToken)->get($this->graph($id), ['fields' => 'status_code,status']));
            if (in_array($r->json('status_code'), ['ERROR', 'EXPIRED'], true)) {
                return PublishStatus::rejected('Instagram no aceptó uno de los archivos del carrusel. '.$r->json('status'));
            }
            if ($r->json('status_code') !== 'FINISHED') {
                return PublishStatus::processing('Instagram está procesando el carrusel.');
            }
        }
        $parent = (string) $this->send(fn () => $this->http($t->accessToken)->post($this->graph("$ig/media"),
            ['media_type' => 'CAROUSEL', 'children' => implode(',', $d['ids']), 'caption' => $d['caption']]))->json('id');

        return PublishStatus::processing('Instagram está armando el carrusel.', "container:$parent");
    }

    private function checkContainer(OAuthTokens $t, string $ig, string $id): PublishStatus
    {
        $r = $this->send(fn () => $this->http($t->accessToken)->get($this->graph($id), ['fields' => 'status_code,status']));
        $code = $r->json('status_code');
        if ($code === 'ERROR' || $code === 'EXPIRED') {
            return PublishStatus::rejected('Instagram no aceptó el archivo. '.$r->json('status'));
        }
        if ($code === 'PUBLISHED') {
            // Ya salió en un paso anterior cuyo resultado no se alcanzó a guardar: se busca la más reciente.
            $m = $this->send(fn () => $this->http($t->accessToken)->get($this->graph("$ig/media"), ['fields' => 'id,permalink', 'limit' => 1]))->json('data.0');

            return PublishStatus::confirmed((string) ($m['id'] ?? $id), $m['permalink'] ?? null);
        }
        if ($code !== 'FINISHED') {
            return PublishStatus::processing('Instagram está procesando el archivo.');
        }
        $post = (string) $this->send(fn () => $this->http($t->accessToken)->post($this->graph("$ig/media_publish"), ['creation_id' => $id]), true)->json('id');
        try {
            $link = $this->send(fn () => $this->http($t->accessToken)->get($this->graph($post), ['fields' => 'permalink']))->json('permalink');
        } catch (\Throwable) {
            $link = null;
        }

        return PublishStatus::confirmed($post, is_string($link) ? $link : null);
    }

    /** Primer comentario de una publicación ya confirmada. */
    public function comment(OAuthTokens $tokens, string $postId, string $text): void
    {
        $this->send(fn () => $this->http($tokens->accessToken)->post($this->graph("$postId/comments"), ['message' => $text]), true);
    }

    // ---------------------------------------------------------------- Métricas

    public function fetchAccountMetrics(OAuthTokens $tokens, string $externalAccountId, \DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        return $this->platform === 'instagram' ? $this->instagramMetrics($tokens, $externalAccountId, $from, $to) : $this->facebookMetrics($tokens, $externalAccountId, $from, $to);
    }

    /** @return list<MetricPoint> */
    private function facebookMetrics(OAuthTokens $t, string $page, \DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        $out = [];
        $followers = $this->send(fn () => $this->http($t->accessToken)->get($this->graph($page), ['fields' => 'followers_count']))->json('followers_count');
        if (is_numeric($followers)) {
            $out[] = new MetricPoint('fb.followers', new \DateTimeImmutable('today'), (float) $followers);
        }
        foreach (['page_total_media_view_unique' => 'fb.reach', 'page_media_view' => 'fb.impressions', 'page_post_engagements' => 'fb.interactions'] as $metric => $code) {
            foreach ($this->insights($t, $page, ['metric' => $metric, 'period' => 'day', 'since' => $from->format('Y-m-d'), 'until' => $to->modify('+1 day')->format('Y-m-d')])[$metric] ?? [] as $v) {
                // end_time marca el final del día medido.
                $out[] = new MetricPoint($code, (new \DateTimeImmutable((string) $v['end_time']))->modify('-1 day'), (float) $v['value']);
            }
        }

        return $out;
    }

    /** @return list<MetricPoint> */
    private function instagramMetrics(OAuthTokens $t, string $ig, \DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        $out = [];
        $followers = $this->send(fn () => $this->http($t->accessToken)->get($this->graph($ig), ['fields' => 'followers_count']))->json('followers_count');
        if (is_numeric($followers)) {
            $out[] = new MetricPoint('ig.followers', new \DateTimeImmutable('today'), (float) $followers);
        }
        for ($start = $from; $start <= $to; $start = $start->modify('+30 days')) {
            $end = min($start->modify('+29 days'), $to);
            foreach ($this->insights($t, $ig, ['metric' => 'reach', 'period' => 'day', 'since' => $start->getTimestamp(), 'until' => $end->modify('+1 day')->getTimestamp()])['reach'] ?? [] as $v) {
                $out[] = new MetricPoint('ig.reach', (new \DateTimeImmutable((string) $v['end_time']))->modify('-1 day'), (float) $v['value']);
            }
        }
        // Estas dos solo se entregan como total del rango: se piden día por día.
        for ($d = $from; $d <= $to; $d = $d->modify('+1 day')) {
            $r = $this->tolerant(fn () => $this->http($t->accessToken)->get($this->graph("$ig/insights"), ['metric' => 'views,total_interactions', 'metric_type' => 'total_value', 'period' => 'day',
                'since' => $d->getTimestamp(), 'until' => $d->modify('+1 day')->getTimestamp()]));
            foreach ($r?->json('data') ?? [] as $m) {
                $code = ['views' => 'ig.views', 'total_interactions' => 'ig.interactions'][$m['name']] ?? null;
                if ($code !== null && isset($m['total_value']['value'])) {
                    $out[] = new MetricPoint($code, $d, (float) $m['total_value']['value']);
                }
            }
        }

        return $out;
    }

    /** @param array<string,mixed> $query @return array<string,list<array{value:mixed,end_time:string}>> */
    private function insights(OAuthTokens $t, string $node, array $query): array
    {
        $out = [];
        foreach ($this->tolerant(fn () => $this->http($t->accessToken)->get($this->graph("$node/insights"), $query))?->json('data') ?? [] as $m) {
            $out[$m['name']] = array_values(array_filter($m['values'] ?? [], fn ($v) => is_numeric($v['value'] ?? null)));
        }

        return $out;
    }

    /** Una métrica que la red no entrega para esta cuenta no detiene las demás; un acceso vencido o un límite, sí. @param \Closure():Response $call */
    private function tolerant(\Closure $call): ?Response
    {
        try {
            return $this->send($call);
        } catch (FatalPublishException) {
            return null;
        }
    }

    public function fetchPosts(OAuthTokens $tokens, string $externalAccountId, \DateTimeImmutable $since, array $accountMeta = []): array
    {
        return $this->platform === 'instagram' ? $this->instagramPosts($tokens, $externalAccountId, $since) : $this->facebookPosts($tokens, $externalAccountId, $since);
    }

    // ---------------------------------------------------------------- Bandeja

    public function inboxScopes(): ?array
    {
        return ['facebook' => ['pages_read_user_content', 'pages_manage_engagement'], 'instagram' => ['instagram_manage_comments']][$this->platform] ?? null;
    }

    /** Comentarios de las 25 publicaciones más recientes, con sus respuestas. */
    public function conversations(OAuthTokens $tokens, string $accountId, array $meta = []): array
    {
        $ig = $this->platform === 'instagram';
        [$edge, $fields] = $ig
            ? ['media', 'id,permalink,comments.limit(50){id,text,username,timestamp,from,replies.limit(50){id,text,username,timestamp,from}}']
            : ['published_posts', 'id,permalink_url,comments.filter(toplevel).order(reverse_chronological).limit(50){id,message,from,created_time,permalink_url,comments.limit(50){id,message,from,created_time}}'];
        $r = $this->send(fn () => $this->http($tokens->accessToken)->get($this->graph("$accountId/$edge"), ['fields' => $fields, 'limit' => 25]));
        $out = [];
        foreach ($r->json('data') ?? [] as $post) {
            foreach ($post['comments']['data'] ?? [] as $c) {
                $in = [];
                $mine = null;
                $replies = $c[$ig ? 'replies' : 'comments']['data'] ?? [];
                foreach ([$c, ...$replies] as $m) {
                    $body = trim((string) ($m[$ig ? 'text' : 'message'] ?? ''));
                    $at = new \DateTimeImmutable((string) $m[$ig ? 'timestamp' : 'created_time']);
                    if ((string) ($m['from']['id'] ?? '') === $accountId) {
                        $mine = $mine === null || $at > $mine['at'] ? ['id' => (string) $m['id'], 'body' => $body, 'at' => $at] : $mine;
                    } elseif ($body !== '') {
                        $in[] = ['id' => (string) $m['id'], 'body' => $body, 'at' => $at, 'author' => $m['from']['name'] ?? $m['from']['username'] ?? $m['username'] ?? null];
                    }
                }
                if ($in !== [] && $in[0]['id'] === (string) $c['id']) {       // lo que inicia la propia marca no es una conversación por atender
                    usort($in, fn ($a, $b) => $a['at'] <=> $b['at']);
                    $out[] = new ExternalConversation((string) $c['id'], 'comment', $in[0]['author'] !== null && $ig ? '@'.$in[0]['author'] : $in[0]['author'], $in, $mine, null, $c['permalink_url'] ?? $post['permalink_url'] ?? $post['permalink'] ?? null);
                }
            }
        }

        return $out;
    }

    public function reply(OAuthTokens $tokens, string $accountId, string $conversationId, string $text): ?string
    {
        $edge = $this->platform === 'instagram' ? 'replies' : 'comments';

        return (string) $this->send(fn () => $this->http($tokens->accessToken)->asForm()->post($this->graph("$conversationId/$edge"), ['message' => $text]), true)->json('id') ?: null;
    }

    /** @return list<ExternalPost> */
    private function facebookPosts(OAuthTokens $t, string $page, \DateTimeImmutable $since): array
    {
        $rows = $this->pages($t, "$page/published_posts", ['since' => $since->getTimestamp(), 'limit' => 50,
            'fields' => 'id,message,permalink_url,created_time,full_picture,attachments{media_type,subattachments.limit(1){media_type}},shares,reactions.limit(0).summary(true),comments.limit(0).summary(true)'], 100);
        $out = [];
        foreach ($rows as $p) {
            $m = ['fb.post_interactions' => (float) (($p['reactions']['summary']['total_count'] ?? 0) + ($p['comments']['summary']['total_count'] ?? 0) + ($p['shares']['count'] ?? 0))];
            foreach (['post_total_media_view_unique' => 'fb.post_reach', 'post_media_view' => 'fb.post_views', 'post_clicks' => 'fb.post_clicks'] as $metric => $code) {
                $v = $this->insights($t, (string) $p['id'], ['metric' => $metric, 'period' => 'lifetime'])[$metric][0]['value'] ?? null;
                if ($v !== null) {
                    $m[$code] = (float) $v;
                }
            }
            $type = $p['attachments']['data'][0]['media_type'] ?? null;
            $out[] = new ExternalPost((string) $p['id'], new \DateTimeImmutable((string) $p['created_time']), match ($type) {
                'video' => 'video', 'album' => 'carousel', 'photo' => 'image', default => 'text'
            }, $p['permalink_url'] ?? null, $p['message'] ?? null, $p['full_picture'] ?? null, $m);
        }

        return $out;
    }

    /** @return list<ExternalPost> */
    private function instagramPosts(OAuthTokens $t, string $ig, \DateTimeImmutable $since): array
    {
        $rows = $this->pages($t, "$ig/media", ['since' => $since->getTimestamp(), 'limit' => 50, 'fields' => 'id,caption,media_type,media_product_type,permalink,thumbnail_url,media_url,timestamp,like_count,comments_count'], 100);
        $out = [];
        foreach ($rows as $p) {
            $at = new \DateTimeImmutable((string) $p['timestamp']);
            if ($at < $since) {
                continue;
            }
            $m = ['ig.post_interactions' => (float) (($p['like_count'] ?? 0) + ($p['comments_count'] ?? 0))];
            foreach ($this->insights($t, (string) $p['id'], ['metric' => 'reach,views,saved,total_interactions']) as $name => $values) {
                $code = ['reach' => 'ig.post_reach', 'views' => 'ig.post_views', 'saved' => 'ig.post_saves', 'total_interactions' => 'ig.post_interactions'][$name] ?? null;
                if ($code !== null && isset($values[0])) {
                    $m[$code] = (float) $values[0]['value'];
                }
            }
            $format = ($p['media_product_type'] ?? '') === 'REELS' ? 'reel' : (['IMAGE' => 'image', 'VIDEO' => 'video', 'CAROUSEL_ALBUM' => 'carousel'][$p['media_type'] ?? ''] ?? 'image');
            $out[] = new ExternalPost((string) $p['id'], $at, $format, $p['permalink'] ?? null, $p['caption'] ?? null, $p['thumbnail_url'] ?? (($p['media_type'] ?? '') === 'IMAGE' ? $p['media_url'] ?? null : null), $m);
        }

        return $out;
    }

    /**
     * Perfil público de otra cuenta profesional de Instagram (Business Discovery). No usa scraping.
     *
     * @return array{id:string,name:?string,username:string,followers:int,posts:int,media:list<array<string,mixed>>}|null null si no existe o no es una cuenta profesional
     */
    public function discover(OAuthTokens $tokens, string $ownIgId, string $username): ?array
    {
        $u = preg_replace('/[^A-Za-z0-9._]/', '', $username);
        $fields = "business_discovery.username($u){id,name,username,followers_count,media_count,media.limit(25){id,caption,permalink,media_type,media_url,thumbnail_url,timestamp,like_count,comments_count}}";
        try {
            $d = $this->send(fn () => $this->http($tokens->accessToken)->get($this->graph($ownIgId), ['fields' => $fields]))->json('business_discovery');
        } catch (PermissionException $e) {
            throw $e;
        } catch (FatalPublishException) {
            return null;
        }

        return is_array($d) ? ['id' => (string) $d['id'], 'name' => $d['name'] ?? null, 'username' => (string) $d['username'], 'followers' => (int) ($d['followers_count'] ?? 0),
            'posts' => (int) ($d['media_count'] ?? 0), 'media' => $d['media']['data'] ?? []] : null;
    }

    // ---------------------------------------------------------------- Meta Ads

    public function objectives(): array
    {
        return ['OUTCOME_AWARENESS' => 'Reconocimiento', 'OUTCOME_TRAFFIC' => 'Tráfico', 'OUTCOME_ENGAGEMENT' => 'Interacción', 'OUTCOME_LEADS' => 'Clientes potenciales', 'OUTCOME_SALES' => 'Ventas'];
    }

    public function campaigns(OAuthTokens $tokens, string $accountId, array $meta = []): array
    {
        $div = self::minorUnits((string) ($meta['currency'] ?? 'PEN'));

        return array_map(fn ($c) => ['external_id' => (string) $c['id'], 'name' => (string) $c['name'], 'objective' => $c['objective'] ?? null, 'status' => (string) ($c['effective_status'] ?? $c['status']),
            'daily_budget' => isset($c['daily_budget']) ? (float) $c['daily_budget'] / $div : null, 'lifetime_budget' => isset($c['lifetime_budget']) ? (float) $c['lifetime_budget'] / $div : null,
            'start_on' => isset($c['start_time']) ? substr((string) $c['start_time'], 0, 10) : null, 'end_on' => isset($c['stop_time']) ? substr((string) $c['stop_time'], 0, 10) : null],
            $this->pages($tokens, "$accountId/campaigns", ['fields' => 'id,name,objective,status,effective_status,daily_budget,lifetime_budget,start_time,stop_time']));
    }

    public function campaignMetrics(OAuthTokens $tokens, string $accountId, \DateTimeImmutable $from, \DateTimeImmutable $to, array $meta = []): array
    {
        $rows = $this->pages($tokens, "$accountId/insights", ['level' => 'campaign', 'time_increment' => 1, 'fields' => 'campaign_id,spend,impressions,reach,clicks,actions,action_values',
            'time_range' => json_encode(['since' => $from->format('Y-m-d'), 'until' => $to->format('Y-m-d')])], 5000);

        return array_map(fn ($r) => ['campaign_id' => (string) $r['campaign_id'], 'day' => (string) $r['date_start'], 'spend' => (float) ($r['spend'] ?? 0), 'impressions' => (int) ($r['impressions'] ?? 0),
            'reach' => isset($r['reach']) ? (int) $r['reach'] : null, 'clicks' => (int) ($r['clicks'] ?? 0), 'conversions' => self::conversions($r['actions'] ?? []), 'conversion_value' => self::conversions($r['action_values'] ?? [])], $rows);
    }

    /** Compras, clientes potenciales, registros y conversaciones. Nulo si la red no informó ninguna. @param list<array{action_type:string,value:string}> $actions */
    private static function conversions(array $actions): ?float
    {
        $sum = null;
        foreach ($actions as $a) {
            if (in_array($a['action_type'], ['purchase', 'lead', 'complete_registration', 'onsite_conversion.messaging_conversation_started_7d'], true)) {
                $sum = ($sum ?? 0) + (float) $a['value'];
            }
        }

        return $sum;
    }

    public function setCampaignStatus(OAuthTokens $tokens, string $accountId, string $campaignId, bool $active, array $meta = []): void
    {
        $this->send(fn () => $this->http($tokens->accessToken)->post($this->graph($campaignId), ['status' => $active ? 'ACTIVE' : 'PAUSED']));
    }

    public function setDailyBudget(OAuthTokens $tokens, string $accountId, string $campaignId, float $amount, array $meta = []): void
    {
        $this->send(fn () => $this->http($tokens->accessToken)->post($this->graph($campaignId), ['daily_budget' => (int) round($amount * self::minorUnits((string) ($meta['currency'] ?? 'PEN')))]));
    }

    public function createCampaign(OAuthTokens $tokens, string $accountId, array $data, array $meta = []): string
    {
        return (string) $this->send(fn () => $this->http($tokens->accessToken)->post($this->graph("$accountId/campaigns"), ['name' => $data['name'], 'objective' => $data['objective'], 'status' => 'PAUSED',
            'special_ad_categories' => [], 'daily_budget' => (int) round($data['daily_budget'] * self::minorUnits((string) ($meta['currency'] ?? 'PEN'))), 'bid_strategy' => 'LOWEST_COST_WITHOUT_CAP']), true)->json('id');
    }

    /** Meta recibe los presupuestos en la unidad mínima de la moneda; algunas no tienen céntimos. */
    private static function minorUnits(string $currency): int
    {
        return in_array($currency, ['CLP', 'COP', 'CRC', 'HUF', 'ISK', 'IDR', 'JPY', 'KRW', 'PYG', 'TWD', 'VND'], true) ? 1 : 100;
    }

    // ---------------------------------------------------------------- Errores

    protected function toException(Response $r): \Throwable
    {
        $code = (int) $r->json('error.code');
        $msg = $this->errorMessage($r);

        return match (true) {
            $code === 190 || $code === 102 => new TokenExpiredException($this->label().' ya no acepta el acceso guardado (venció o se retiró el permiso). Vuelve a conectar la cuenta.'),
            in_array($code, [4, 17, 32, 341, 613], true) || ($code >= 80000 && $code <= 80014) => new RateLimitedException($this->label().' alcanzó su límite de solicitudes. '.$msg, null),
            $code === 10 || $code === 3 || ($code >= 200 && $code <= 299) => new PermissionException($this->label().' indica que falta un permiso. '.$msg.' Revisa que la aplicación de Meta tenga ese permiso aprobado y que la persona lo haya aceptado.', $this->platform, $r->status()),
            $r->json('error.is_transient') === true || in_array($code, [1, 2], true) || $r->serverError() => new RetryableException($this->label().' tuvo un error temporal. '.$msg, $r->status()),
            default => new FatalPublishException($this->label().' rechazó la solicitud. '.$msg, $this->platform, $r->status()),
        };
    }

    protected function errorMessage(Response $r): string
    {
        $user = $r->json('error.error_user_msg');

        return is_string($user) && $user !== '' ? 'Respuesta de la red: '.mb_substr($user, 0, 300) : parent::errorMessage($r);
    }
}

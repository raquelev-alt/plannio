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
use App\Integrations\Exceptions\TokenExpiredException;
use Illuminate\Http\Client\Response;

/** YouTube, Google Business Profile, Google Ads y GA4 usan el mismo OAuth de Google. */
final class GoogleConnector extends AbstractOAuthConnector implements AdsConnector, InboxConnector
{
    private const TOKEN = 'https://oauth2.googleapis.com/token';

    private const YT = 'https://www.googleapis.com/youtube/v3/';

    private const GBP_CTA = ['book' => 'BOOK', 'call' => 'CALL', 'learn_more' => 'LEARN_MORE', 'order' => 'ORDER', 'sign_up' => 'SIGN_UP', 'get_offer' => 'LEARN_MORE'];

    protected function label(): string
    {
        return ['youtube' => 'YouTube', 'google_business' => 'Google Business Profile', 'google_ads' => 'Google Ads', 'ga4' => 'Google Analytics'][$this->platform] ?? 'Google';
    }

    protected function authorizeEndpoint(): string
    {
        return 'https://accounts.google.com/o/oauth2/v2/auth';
    }

    protected function authorizeParams(string $state, array $scopes): array
    {
        return [
            'client_id' => $this->settings['client_id'],
            'redirect_uri' => $this->settings['redirect_uri'],
            'state' => $state,
            'response_type' => 'code',
            'scope' => implode(' ', $scopes),
            'access_type' => 'offline',          // necesario para recibir refresh token
            'prompt' => 'consent',
            'include_granted_scopes' => 'true',
        ];
    }

    // ---------------------------------------------------------------- Autorización

    public function exchangeCode(string $code): OAuthTokens
    {
        return $this->tokens($this->send(fn () => $this->http()->asForm()->post(self::TOKEN, ['client_id' => $this->requireSetting('client_id'), 'client_secret' => $this->requireSetting('client_secret'),
            'code' => $code, 'grant_type' => 'authorization_code', 'redirect_uri' => $this->requireSetting('redirect_uri')]))->json());
    }

    public function refresh(OAuthTokens $tokens): OAuthTokens
    {
        if ($tokens->refreshToken === null) {
            throw new TokenExpiredException('Google no entregó un permiso renovable. Vuelve a conectar la cuenta.');
        }
        $t = $this->send(fn () => $this->http()->asForm()->post(self::TOKEN, ['client_id' => $this->requireSetting('client_id'), 'client_secret' => $this->requireSetting('client_secret'),
            'refresh_token' => $tokens->refreshToken, 'grant_type' => 'refresh_token']))->json();

        return $this->tokens($t + ['refresh_token' => $tokens->refreshToken, 'scope' => implode(' ', $tokens->scopes)]);
    }

    /** @param array<string,mixed> $t */
    private function tokens(array $t): OAuthTokens
    {
        return new OAuthTokens((string) $t['access_token'], $t['refresh_token'] ?? null, self::inSeconds($t['expires_in'] ?? 3600), self::scopeList($t['scope'] ?? ''), self::inSeconds($t['refresh_token_expires_in'] ?? null));
    }

    public function revoke(OAuthTokens $tokens): void
    {
        $this->http()->asForm()->post('https://oauth2.googleapis.com/revoke', ['token' => $tokens->refreshToken ?? $tokens->accessToken]);
    }

    public function verifyCredentials(): array
    {
        // Google no tiene una llamada solo para la aplicación: se envía un código inexistente. «invalid_grant» significa que reconoció el ID y el secreto.
        $r = $this->http()->asForm()->post(self::TOKEN, ['client_id' => $this->requireSetting('client_id'), 'client_secret' => $this->requireSetting('client_secret'),
            'code' => 'verificacion-plannio', 'grant_type' => 'authorization_code', 'redirect_uri' => $this->requireSetting('redirect_uri')]);
        $e = $r->json('error');

        return match ($e) {
            'invalid_grant' => ['ok' => true, 'detail' => 'Google reconoció el ID, el secreto y la dirección de retorno.'],
            'redirect_uri_mismatch' => ['ok' => false, 'detail' => 'El ID y el secreto son correctos, pero la dirección de retorno no está registrada en Google Cloud.'],
            'invalid_client', 'unauthorized_client' => ['ok' => false, 'detail' => 'Google no reconoce el ID o el secreto de la aplicación.'],
            default => ['ok' => false, 'detail' => 'Google respondió: '.(is_string($e) ? $e : 'HTTP '.$r->status())],
        };
    }

    public function listAccounts(OAuthTokens $tokens): array
    {
        return match ($this->platform) {
            'youtube' => $this->channels($tokens),
            'google_business' => $this->locations($tokens),
            'google_ads' => $this->customers($tokens),
            'ga4' => $this->properties($tokens),
            default => [],
        };
    }

    /** @return list<ExternalAccount> */
    private function channels(OAuthTokens $t): array
    {
        $r = $this->send(fn () => $this->http($t->accessToken)->get(self::YT.'channels', ['part' => 'snippet,contentDetails', 'mine' => 'true', 'maxResults' => 50]));

        return array_map(fn ($c) => new ExternalAccount('youtube', (string) $c['id'], (string) $c['snippet']['title'], $c['snippet']['customUrl'] ?? null, null, null,
            ['uploads' => $c['contentDetails']['relatedPlaylists']['uploads'] ?? null], $c['snippet']['thumbnails']['default']['url'] ?? null), $r->json('items') ?? []);
    }

    /** @return list<ExternalAccount> */
    private function locations(OAuthTokens $t): array
    {
        $out = [];
        $accounts = $this->send(fn () => $this->http($t->accessToken)->get('https://mybusinessaccountmanagement.googleapis.com/v1/accounts'))->json('accounts') ?? [];
        foreach ($accounts as $a) {
            $next = null;
            do {
                $r = $this->send(fn () => $this->http($t->accessToken)->get("https://mybusinessbusinessinformation.googleapis.com/v1/{$a['name']}/locations",
                    array_filter(['readMask' => 'name,title,storefrontAddress,metadata', 'pageSize' => 100, 'pageToken' => $next])));
                foreach ($r->json('locations') ?? [] as $l) {
                    $out[] = new ExternalAccount('google_business', $a['name'].'/'.$l['name'], (string) $l['title'], implode(', ', $l['storefrontAddress']['addressLines'] ?? []) ?: null, null, null,
                        ['can_publish' => (bool) ($l['metadata']['canOperateLocalPost'] ?? true), 'maps_url' => $l['metadata']['mapsUri'] ?? null]);
                }
                $next = $r->json('nextPageToken');
            } while (is_string($next) && $next !== '' && count($out) < 500);
        }

        return $out;
    }

    /** @return list<ExternalAccount> */
    private function properties(OAuthTokens $t): array
    {
        $out = [];
        foreach ($this->send(fn () => $this->http($t->accessToken)->get('https://analyticsadmin.googleapis.com/v1beta/accountSummaries', ['pageSize' => 200]))->json('accountSummaries') ?? [] as $a) {
            foreach ($a['propertySummaries'] ?? [] as $p) {
                $out[] = new ExternalAccount('ga4', (string) $p['property'], (string) $p['displayName'], $a['displayName'] ?? null);
            }
        }

        return $out;
    }

    // ---------------------------------------------------------------- Publicación

    public function supportsPublishing(): bool
    {
        return in_array($this->platform, ['youtube', 'google_business'], true);
    }

    public function publish(OAuthTokens $tokens, PublishRequest $request): PublishResult
    {
        return $this->platform === 'youtube' ? $this->publishYouTube($tokens, $request) : $this->publishBusiness($tokens, $request);
    }

    private function publishYouTube(OAuthTokens $t, PublishRequest $q): PublishResult
    {
        $video = $q->videos()[0] ?? throw new FatalPublishException('YouTube solo publica videos: agrega uno.', 'youtube');
        $path = $video->localPath();
        $size = (int) filesize($path);
        $title = str_replace(['<', '>'], '', self::firstLine($q->title ?: $q->text, 100));
        $session = $this->send(fn () => $this->http($t->accessToken)->withHeaders(['X-Upload-Content-Length' => (string) $size, 'X-Upload-Content-Type' => $video->mime])
            ->post('https://www.googleapis.com/upload/youtube/v3/videos?uploadType=resumable&part=snippet,status', [
                'snippet' => ['title' => $title, 'description' => str_replace(['<', '>'], '', $q->text), 'categoryId' => '22'],
                'status' => ['privacyStatus' => $q->platformOptions['privacy'] ?? 'public', 'selfDeclaredMadeForKids' => false]]));
        $r = $this->send(fn () => $this->http($t->accessToken, 540)->withBody(\GuzzleHttp\Psr7\Utils::streamFor(fopen($path, 'rb')), $video->mime)->put($session->header('Location')), true);

        return PublishResult::submitted((string) $r->json('id'), 'YouTube recibió el video y lo está procesando.');
    }

    private function publishBusiness(OAuthTokens $t, PublishRequest $q): PublishResult
    {
        if ($q->format !== 'gbp_update') {
            throw new FatalPublishException('Las ofertas y los eventos de Google necesitan fechas de inicio y fin que Plannio todavía no pide. Usa el formato «Novedad».', 'google_business');
        }
        if ($q->videos() !== []) {
            throw new FatalPublishException('Google Business Profile solo acepta fotos en sus publicaciones.', 'google_business');
        }
        $body = ['languageCode' => 'es-419', 'summary' => $q->text, 'topicType' => 'STANDARD'];
        if ($q->images() !== []) {
            $body['media'] = [['mediaFormat' => 'PHOTO', 'sourceUrl' => $q->images()[0]->publicUrl('Google Business Profile', 'jpg')]];
        }
        if ($q->ctaType !== null) {
            $type = self::GBP_CTA[$q->ctaType] ?? 'LEARN_MORE';
            $body['callToAction'] = array_filter(['actionType' => $type, 'url' => $type === 'CALL' ? null : $q->ctaUrl]);
        }
        $r = $this->send(fn () => $this->http($t->accessToken)->post("https://mybusiness.googleapis.com/v4/{$q->externalAccountId}/localPosts", $body), true);

        return $r->json('state') === 'LIVE'
            ? new PublishResult((string) $r->json('name'), $r->json('searchUrl'))
            : PublishResult::submitted((string) $r->json('name'), 'Google recibió la publicación y la está revisando.');
    }

    public function checkPublication(OAuthTokens $tokens, string $externalAccountId, string $ref, array $accountMeta = []): PublishStatus
    {
        if ($this->platform === 'google_business') {
            $r = $this->send(fn () => $this->http($tokens->accessToken)->get("https://mybusiness.googleapis.com/v4/$ref"));

            return match ($r->json('state')) {
                'LIVE' => PublishStatus::confirmed($ref, $r->json('searchUrl')),
                'REJECTED' => PublishStatus::rejected('Google rechazó la publicación por sus políticas de contenido.'),
                default => PublishStatus::processing('Google está revisando la publicación.'),
            };
        }
        $v = $this->send(fn () => $this->http($tokens->accessToken)->get(self::YT.'videos', ['part' => 'status,processingDetails', 'id' => $ref]))->json('items.0');
        if ($v === null) {
            return PublishStatus::rejected('El video ya no existe en YouTube.');
        }
        $why = $v['status']['failureReason'] ?? $v['status']['rejectionReason'] ?? '';

        return match ($v['status']['uploadStatus'] ?? null) {
            'processed' => PublishStatus::confirmed($ref, "https://www.youtube.com/watch?v=$ref", ($v['status']['privacyStatus'] ?? 'public') !== 'public'),
            'failed', 'rejected', 'deleted' => PublishStatus::rejected("YouTube no publicó el video ($why)."),
            default => PublishStatus::processing('YouTube está procesando el video.'),
        };
    }

    // ---------------------------------------------------------------- Métricas

    public function fetchAccountMetrics(OAuthTokens $tokens, string $externalAccountId, \DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        return match ($this->platform) {
            'youtube' => $this->youTubeMetrics($tokens, $externalAccountId, $from, $to),
            'google_business' => $this->businessMetrics($tokens, $externalAccountId, $from, $to),
            default => [],
        };
    }

    /** @return list<MetricPoint> */
    private function youTubeMetrics(OAuthTokens $t, string $channel, \DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        $out = [];
        $s = $this->send(fn () => $this->http($t->accessToken)->get(self::YT.'channels', ['part' => 'statistics', 'id' => $channel]))->json('items.0.statistics');
        if (isset($s['subscriberCount']) && ! ($s['hiddenSubscriberCount'] ?? false)) {
            $out[] = new MetricPoint('yt.subscribers', new \DateTimeImmutable('today'), (float) $s['subscriberCount']);
        }
        $r = $this->send(fn () => $this->http($t->accessToken)->get('https://youtubeanalytics.googleapis.com/v2/reports', ['ids' => "channel==$channel", 'startDate' => $from->format('Y-m-d'), 'endDate' => $to->format('Y-m-d'),
            'metrics' => 'views,estimatedMinutesWatched,likes,comments,shares', 'dimensions' => 'day']));
        foreach ($r->json('rows') ?? [] as [$day, $views, $minutes, $likes, $comments, $shares]) {
            $d = new \DateTimeImmutable((string) $day);
            array_push($out, new MetricPoint('yt.views', $d, (float) $views), new MetricPoint('yt.watch_time', $d, (float) $minutes * 60), new MetricPoint('yt.interactions', $d, (float) ($likes + $comments + $shares)));
        }

        return $out;
    }

    /** @return list<MetricPoint> */
    private function businessMetrics(OAuthTokens $t, string $account, \DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        $location = 'locations/'.basename($account);
        $codes = ['BUSINESS_IMPRESSIONS_DESKTOP_MAPS' => 'gbp.profile_views', 'BUSINESS_IMPRESSIONS_DESKTOP_SEARCH' => 'gbp.profile_views', 'BUSINESS_IMPRESSIONS_MOBILE_MAPS' => 'gbp.profile_views',
            'BUSINESS_IMPRESSIONS_MOBILE_SEARCH' => 'gbp.profile_views', 'CALL_CLICKS' => 'gbp.calls', 'BUSINESS_DIRECTION_REQUESTS' => 'gbp.directions', 'WEBSITE_CLICKS' => 'gbp.website_clicks'];
        $q = implode('&', array_map(fn ($m) => "dailyMetrics=$m", array_keys($codes)));
        foreach (['start' => $from, 'end' => $to] as $k => $d) {
            $q .= "&dailyRange.{$k}_date.year={$d->format('Y')}&dailyRange.{$k}_date.month={$d->format('n')}&dailyRange.{$k}_date.day={$d->format('j')}";
        }
        $sum = [];
        foreach ($this->send(fn () => $this->http($t->accessToken)->get("https://businessprofileperformance.googleapis.com/v1/$location:fetchMultiDailyMetricsTimeSeries?$q"))->json('multiDailyMetricTimeSeries') ?? [] as $multi) {
            foreach ($multi['dailyMetricTimeSeries'] ?? [] as $serie) {
                foreach ($serie['timeSeries']['datedValues'] ?? [] as $v) {
                    $day = sprintf('%04d-%02d-%02d', $v['date']['year'], $v['date']['month'], $v['date']['day']);
                    $code = $codes[$serie['dailyMetric']] ?? null;
                    if ($code !== null) {
                        $sum[$code][$day] = ($sum[$code][$day] ?? 0) + (float) ($v['value'] ?? 0);
                    }
                }
            }
        }
        $out = [];
        foreach ($sum as $code => $days) {
            foreach ($days as $day => $value) {
                $out[] = new MetricPoint($code, new \DateTimeImmutable($day), $value);
            }
        }

        return $out;
    }

    public function fetchPosts(OAuthTokens $tokens, string $externalAccountId, \DateTimeImmutable $since, array $accountMeta = []): array
    {
        if ($this->platform !== 'youtube') {
            return [];
        }
        $uploads = $accountMeta['uploads'] ?? $this->send(fn () => $this->http($tokens->accessToken)->get(self::YT.'channels', ['part' => 'contentDetails', 'id' => $externalAccountId]))->json('items.0.contentDetails.relatedPlaylists.uploads');
        if (! is_string($uploads)) {
            return [];
        }
        $ids = array_column(array_column($this->send(fn () => $this->http($tokens->accessToken)->get(self::YT.'playlistItems', ['part' => 'contentDetails', 'playlistId' => $uploads, 'maxResults' => 50]))->json('items') ?? [], 'contentDetails'), 'videoId');
        if ($ids === []) {
            return [];
        }
        $out = [];
        foreach ($this->send(fn () => $this->http($tokens->accessToken)->get(self::YT.'videos', ['part' => 'snippet,statistics', 'id' => implode(',', $ids)]))->json('items') ?? [] as $v) {
            $at = new \DateTimeImmutable((string) $v['snippet']['publishedAt']);
            if ($at >= $since) {
                $out[] = new ExternalPost((string) $v['id'], $at, 'video', 'https://www.youtube.com/watch?v='.$v['id'], (string) $v['snippet']['title'], $v['snippet']['thumbnails']['medium']['url'] ?? null,
                    ['yt.post_views' => (float) ($v['statistics']['viewCount'] ?? 0), 'yt.post_interactions' => (float) (($v['statistics']['likeCount'] ?? 0) + ($v['statistics']['commentCount'] ?? 0))]);
            }
        }

        return $out;
    }

    // ---------------------------------------------------------------- Bandeja

    public function inboxScopes(): ?array
    {
        return ['youtube' => ['https://www.googleapis.com/auth/youtube.force-ssl'], 'google_business' => ['https://www.googleapis.com/auth/business.manage']][$this->platform] ?? null;
    }

    public function conversations(OAuthTokens $tokens, string $accountId, array $meta = []): array
    {
        return $this->platform === 'youtube' ? $this->videoComments($tokens, $accountId) : $this->reviews($tokens, $accountId);
    }

    /** @return list<ExternalConversation> */
    private function videoComments(OAuthTokens $t, string $channel): array
    {
        $r = $this->send(fn () => $this->http($t->accessToken)->get(self::YT.'commentThreads', ['part' => 'snippet,replies', 'allThreadsRelatedToChannelId' => $channel, 'order' => 'time', 'maxResults' => 100, 'textFormat' => 'plainText']));
        $out = [];
        foreach ($r->json('items') ?? [] as $th) {
            $top = $th['snippet']['topLevelComment'];
            $in = [];
            $mine = null;
            foreach ([$top, ...($th['replies']['comments'] ?? [])] as $c) {
                $s = $c['snippet'];
                $at = new \DateTimeImmutable((string) $s['publishedAt']);
                $body = (string) ($s['textOriginal'] ?? $s['textDisplay'] ?? '');
                if (($s['authorChannelId']['value'] ?? null) === $channel) {
                    $mine = $mine === null || $at > $mine['at'] ? ['id' => (string) $c['id'], 'body' => $body, 'at' => $at] : $mine;
                } else {
                    $in[] = ['id' => (string) $c['id'], 'body' => $body, 'at' => $at, 'author' => $s['authorDisplayName'] ?? null];
                }
            }
            if ($in !== [] && ($top['snippet']['authorChannelId']['value'] ?? null) !== $channel) {
                usort($in, fn ($a, $b) => $a['at'] <=> $b['at']);
                $video = $th['snippet']['videoId'] ?? null;
                $out[] = new ExternalConversation((string) $top['id'], 'comment', $in[0]['author'], $in, $mine, null, $video === null ? null : "https://www.youtube.com/watch?v=$video&lc={$top['id']}");
            }
        }

        return $out;
    }

    /** @return list<ExternalConversation> */
    private function reviews(OAuthTokens $t, string $location): array
    {
        $r = $this->send(fn () => $this->http($t->accessToken)->get("https://mybusiness.googleapis.com/v4/$location/reviews", ['pageSize' => 50, 'orderBy' => 'updateTime desc']));
        $out = [];
        foreach ($r->json('reviews') ?? [] as $v) {
            $stars = ['ONE' => 1, 'TWO' => 2, 'THREE' => 3, 'FOUR' => 4, 'FIVE' => 5][$v['starRating'] ?? ''] ?? null;
            if ($stars === null) {
                continue;
            }
            $name = $v['reviewer']['displayName'] ?? null;
            $re = $v['reviewReply'] ?? null;
            $out[] = new ExternalConversation((string) $v['name'], 'review', $name,
                [['id' => (string) $v['reviewId'], 'body' => trim((string) ($v['comment'] ?? '')) ?: 'Dejó una calificación sin comentario.', 'at' => new \DateTimeImmutable((string) $v['createTime']), 'author' => $name]],
                $re === null ? null : ['id' => 'respuesta:'.$v['reviewId'], 'body' => (string) $re['comment'], 'at' => new \DateTimeImmutable((string) ($re['updateTime'] ?? $v['updateTime']))], $stars);
        }

        return $out;
    }

    public function reply(OAuthTokens $tokens, string $accountId, string $conversationId, string $text): ?string
    {
        if ($this->platform === 'google_business') {
            $this->send(fn () => $this->http($tokens->accessToken)->put("https://mybusiness.googleapis.com/v4/$conversationId/reply", ['comment' => $text]), true);

            return 'respuesta:'.basename($conversationId);
        }

        return (string) $this->send(fn () => $this->http($tokens->accessToken)->post(self::YT.'comments?part=snippet', ['snippet' => ['parentId' => $conversationId, 'textOriginal' => $text]]), true)->json('id') ?: null;
    }

    // ---------------------------------------------------------------- Google Ads (desde septiembre de 2026 no usa token de desarrollador)

    private function ads(string $path): string
    {
        return 'https://googleads.googleapis.com/'.$this->requireSetting('api_version').'/'.$path;
    }

    /** @param array<string,mixed> $meta */
    private function adsHttp(OAuthTokens $t, array $meta): \Illuminate\Http\Client\PendingRequest
    {
        $login = $meta['login_customer_id'] ?? $this->settings['extra_settings']['login_customer_id'] ?? null;

        return $this->http($t->accessToken)->withHeaders($login ? ['login-customer-id' => (string) $login] : []);
    }

    /** @param array<string,mixed> $meta @return list<array<string,mixed>> */
    private function gaql(OAuthTokens $t, string $customer, string $query, array $meta): array
    {
        $rows = [];
        foreach ($this->send(fn () => $this->adsHttp($t, $meta)->post($this->ads("customers/$customer/googleAds:searchStream"), ['query' => $query]))->json() ?? [] as $batch) {
            array_push($rows, ...($batch['results'] ?? []));
        }

        return $rows;
    }

    /** @return list<ExternalAccount> */
    private function customers(OAuthTokens $t): array
    {
        $out = [];
        $q = 'SELECT customer_client.id, customer_client.descriptive_name, customer_client.currency_code, customer_client.time_zone, customer_client.manager FROM customer_client WHERE customer_client.status = \'ENABLED\'';
        foreach ($this->send(fn () => $this->http($t->accessToken)->get($this->ads('customers:listAccessibleCustomers')))->json('resourceNames') ?? [] as $name) {
            $root = basename((string) $name);
            try {
                $rows = $this->gaql($t, $root, $q, ['login_customer_id' => $root]);
            } catch (PermissionException|FatalPublishException) {
                continue;   // cuenta cancelada o sin acceso
            }
            foreach ($rows as $r) {
                $c = $r['customerClient'];
                if (! ($c['manager'] ?? false)) {
                    $id = (string) $c['id'];
                    $out[$id] ??= new ExternalAccount('google_ads', $id, (string) ($c['descriptiveName'] ?? "Cuenta $id"), preg_replace('/(\d{3})(\d{3})(\d{4})/', '$1-$2-$3', $id), (string) $c['currencyCode'], null,
                        ['login_customer_id' => $root, 'timezone' => $c['timeZone'] ?? null]);
                }
            }
        }

        return array_values($out);
    }

    public function objectives(): array
    {
        return ['SEARCH' => 'Búsqueda', 'DISPLAY' => 'Red de Display'];
    }

    public function campaigns(OAuthTokens $tokens, string $accountId, array $meta = []): array
    {
        return array_map(fn ($r) => ['external_id' => (string) $r['campaign']['id'], 'name' => (string) $r['campaign']['name'], 'objective' => $r['campaign']['advertisingChannelType'] ?? null, 'status' => (string) $r['campaign']['status'],
            'daily_budget' => isset($r['campaignBudget']['amountMicros']) ? (float) $r['campaignBudget']['amountMicros'] / 1e6 : null, 'lifetime_budget' => null,
            'start_on' => isset($r['campaign']['startDateTime']) ? substr((string) $r['campaign']['startDateTime'], 0, 10) : null, 'end_on' => isset($r['campaign']['endDateTime']) ? substr((string) $r['campaign']['endDateTime'], 0, 10) : null],
            $this->gaql($tokens, $accountId, "SELECT campaign.id, campaign.name, campaign.status, campaign.advertising_channel_type, campaign.start_date_time, campaign.end_date_time, campaign_budget.amount_micros FROM campaign WHERE campaign.status != 'REMOVED'", $meta));
    }

    public function campaignMetrics(OAuthTokens $tokens, string $accountId, \DateTimeImmutable $from, \DateTimeImmutable $to, array $meta = []): array
    {
        return array_map(fn ($r) => ['campaign_id' => (string) $r['campaign']['id'], 'day' => (string) $r['segments']['date'], 'spend' => (float) ($r['metrics']['costMicros'] ?? 0) / 1e6, 'impressions' => (int) ($r['metrics']['impressions'] ?? 0),
            'reach' => null, 'clicks' => (int) ($r['metrics']['clicks'] ?? 0), 'conversions' => isset($r['metrics']['conversions']) ? (float) $r['metrics']['conversions'] : null,
            'conversion_value' => isset($r['metrics']['conversionsValue']) ? (float) $r['metrics']['conversionsValue'] : null],
            $this->gaql($tokens, $accountId, "SELECT campaign.id, segments.date, metrics.cost_micros, metrics.impressions, metrics.clicks, metrics.conversions, metrics.conversions_value FROM campaign WHERE segments.date BETWEEN '{$from->format('Y-m-d')}' AND '{$to->format('Y-m-d')}'", $meta));
    }

    public function setCampaignStatus(OAuthTokens $tokens, string $accountId, string $campaignId, bool $active, array $meta = []): void
    {
        $this->mutate($tokens, $accountId, 'campaigns', ['update' => ['resourceName' => "customers/$accountId/campaigns/$campaignId", 'status' => $active ? 'ENABLED' : 'PAUSED'], 'updateMask' => 'status'], $meta);
    }

    public function setDailyBudget(OAuthTokens $tokens, string $accountId, string $campaignId, float $amount, array $meta = []): void
    {
        $rows = $this->gaql($tokens, $accountId, 'SELECT campaign_budget.resource_name FROM campaign WHERE campaign.id = '.(int) $campaignId, $meta);
        $budget = $rows[0]['campaignBudget']['resourceName'] ?? throw new FatalPublishException('No encontramos el presupuesto de esta campaña en Google Ads.', 'google_ads');
        $this->mutate($tokens, $accountId, 'campaignBudgets', ['update' => ['resourceName' => $budget, 'amountMicros' => (string) (int) round($amount * 1e6)], 'updateMask' => 'amountMicros'], $meta);
    }

    public function createCampaign(OAuthTokens $tokens, string $accountId, array $data, array $meta = []): string
    {
        $budget = $this->mutate($tokens, $accountId, 'campaignBudgets', ['create' => ['name' => $data['name'].' · '.now()->format('YmdHis'), 'amountMicros' => (string) (int) round($data['daily_budget'] * 1e6), 'deliveryMethod' => 'STANDARD', 'explicitlyShared' => false]], $meta);
        $search = $data['objective'] === 'SEARCH';

        return basename($this->mutate($tokens, $accountId, 'campaigns', ['create' => ['name' => $data['name'], 'advertisingChannelType' => $data['objective'], 'status' => 'PAUSED', 'campaignBudget' => $budget, 'manualCpc' => new \stdClass,
            'containsEuPoliticalAdvertising' => 'DOES_NOT_CONTAIN_EU_POLITICAL_ADVERTISING',
            'networkSettings' => ['targetGoogleSearch' => $search, 'targetSearchNetwork' => $search, 'targetContentNetwork' => ! $search, 'targetPartnerSearchNetwork' => false]]], $meta));
    }

    /** @param array<string,mixed> $operation @param array<string,mixed> $meta */
    private function mutate(OAuthTokens $t, string $customer, string $resource, array $operation, array $meta): string
    {
        return (string) $this->send(fn () => $this->adsHttp($t, $meta)->post($this->ads("customers/$customer/$resource:mutate"), ['operations' => [$operation]]), true)->json('results.0.resourceName');
    }

    // ---------------------------------------------------------------- Errores

    protected function toException(Response $r): \Throwable
    {
        if ($r->json('error') === 'invalid_grant') {
            return new TokenExpiredException('Google ya no acepta el permiso guardado (venció o se retiró). Vuelve a conectar la cuenta.');
        }
        $body = $r->body();
        if (str_contains($body, 'quotaExceeded') || str_contains($body, 'uploadLimitExceeded')) {
            return new \App\Integrations\Exceptions\RateLimitedException($this->label().' alcanzó la cuota diaria del proyecto. Se reintenta cuando se renueve.', 7200);
        }
        if (str_contains($body, 'CLOUD_PROJECT_NOT_APPROVED_FOR_PRODUCTION')) {
            return new PermissionException('El proyecto de Google Cloud solo tiene acceso de prueba a Google Ads. Quien administra debe subir el nivel de acceso a Explorer o Basic.', 'google_ads', $r->status());
        }
        if ($r->status() === 429 && $this->platform === 'google_business') {
            return new PermissionException('Google Business Profile tiene cuota 0 hasta que Google apruebe el formulario de acceso a la API del proyecto.', 'google_business', 429);
        }

        return parent::toException($r);
    }

    protected function errorMessage(Response $r): string
    {
        $detail = $r->json('0.error.details.0.errors.0.message') ?? $r->json('error.details.0.errors.0.message') ?? $r->json('0.error.message');

        return is_string($detail) ? 'Respuesta de la red: '.mb_substr($detail, 0, 300) : parent::errorMessage($r);
    }
}

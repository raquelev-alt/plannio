<?php

namespace App\Integrations\Fake;

use App\Integrations\Contracts\PlatformConnector;
use App\Integrations\Data\ExternalAccount;
use App\Integrations\Data\MetricPoint;
use App\Integrations\Data\OAuthTokens;
use App\Integrations\Data\PublishRequest;
use App\Integrations\Data\PublishResult;
use App\Integrations\Data\PublishStatus;
use App\Integrations\Exceptions\FatalPublishException;
use App\Integrations\Exceptions\RateLimitedException;
use App\Integrations\Exceptions\RetryableException;
use App\Integrations\Exceptions\TokenExpiredException;

/**
 * Conector de prueba: responde como una plataforma real, con datos estables
 * (el mismo id de cuenta y la misma fecha dan siempre el mismo número).
 * Solo lo entregan las pruebas automáticas (APP_ENV=testing). La aplicación nunca lo usa en lugar de una red real.
 *
 * Para probar la cola de reintentos, PublishRequest::platformOptions['_fake_scenario'] acepta:
 *   ok · temporary_error · rate_limited · token_expired · fatal
 * y '_fake_fail_times' (cuántas veces falla antes de funcionar; por defecto 2).
 */
final class FakeConnector implements PlatformConnector
{
    /** Métricas de cuenta que genera cada plataforma (códigos de metric_definitions). */
    private const ACCOUNT_METRICS = [
        'facebook'        => ['fb.followers' => [4000, 30000], 'fb.reach' => [800, 9000], 'fb.impressions' => [1500, 16000], 'fb.interactions' => [40, 900], 'fb.link_clicks' => [5, 200]],
        'instagram'       => ['ig.followers' => [3000, 40000], 'ig.reach' => [900, 12000], 'ig.profile_views' => [30, 700], 'ig.website_clicks' => [2, 120]],
        'linkedin'        => ['li.followers' => [500, 6000], 'li.impressions' => [200, 4000], 'li.interactions' => [5, 200], 'li.clicks' => [3, 150]],
        'tiktok'          => ['tt.followers' => [1000, 50000], 'tt.video_views' => [2000, 60000], 'tt.interactions' => [100, 5000]],
        'youtube'         => ['yt.subscribers' => [200, 9000], 'yt.views' => [100, 5000], 'yt.watch_time' => [3600, 90000]],
        'google_business' => ['gbp.profile_views' => [80, 900], 'gbp.calls' => [2, 30], 'gbp.directions' => [3, 50], 'gbp.website_clicks' => [2, 40], 'gbp.new_reviews' => [0, 3]],
    ];

    /** @var array<string,int> fallos ya simulados por clave de idempotencia (memoria del proceso) */
    private static array $failures = [];

    public function __construct(private readonly string $platform) {}

    public function platform(): string
    {
        return $this->platform;
    }

    public function authorizationUrl(string $state, array $scopes): string
    {
        // Lleva directo al callback, como si el usuario hubiera aceptado.
        return '/conexiones/callback/fake?' . http_build_query(['platform' => $this->platform, 'state' => $state, 'code' => 'fake-code-' . $this->platform]);
    }

    public function exchangeCode(string $code): OAuthTokens
    {
        return new OAuthTokens('fake-access-' . sha1($code), 'fake-refresh-' . sha1($code), new \DateTimeImmutable('+60 days'), ['fake']);
    }

    public function refresh(OAuthTokens $tokens): OAuthTokens
    {
        if (str_contains($tokens->accessToken, 'revoked')) {
            throw new TokenExpiredException('El cliente revocó el acceso (simulado).');
        }
        return new OAuthTokens($tokens->accessToken, $tokens->refreshToken, new \DateTimeImmutable('+60 days'), $tokens->scopes);
    }

    public function listAccounts(OAuthTokens $tokens): array
    {
        $names = ['facebook' => 'Página', 'instagram' => 'Perfil de Instagram', 'linkedin' => 'Página de empresa', 'tiktok' => 'Cuenta de TikTok',
                  'youtube' => 'Canal', 'google_business' => 'Ficha de Google', 'meta_ads' => 'Cuenta publicitaria', 'google_ads' => 'Cuenta de Google Ads',
                  'tiktok_ads' => 'Cuenta de TikTok Ads', 'ga4' => 'Propiedad GA4', 'search_console' => 'Sitio', 'canva' => 'Equipo de Canva'];
        $label = $names[$this->platform] ?? 'Cuenta';
        $currency = in_array($this->platform, ['meta_ads', 'google_ads', 'tiktok_ads'], true) ? 'PEN' : null;
        return [
            new ExternalAccount($this->platform, $this->platform . '-demo-1', "$label de prueba 1", '@demo1', $currency),
            new ExternalAccount($this->platform, $this->platform . '-demo-2', "$label de prueba 2", '@demo2', $currency),
        ];
    }

    public function fetchAccountMetrics(OAuthTokens $tokens, string $externalAccountId, \DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        $points = [];
        foreach (self::ACCOUNT_METRICS[$this->platform] ?? [] as $code => [$min, $max]) {
            for ($d = $from; $d <= $to; $d = $d->modify('+1 day')) {
                $points[] = new MetricPoint($code, $d, self::stableValue("$externalAccountId|$code|" . $d->format('Y-m-d'), $min, $max));
            }
        }
        return $points;
    }

    public function publish(OAuthTokens $tokens, PublishRequest $request): PublishResult
    {
        if (!$this->supportsPublishing()) {
            throw new FatalPublishException("{$this->platform} no permite publicar.", $this->platform);
        }
        $scenario = $request->platformOptions['_fake_scenario'] ?? 'ok';
        $failTimes = (int) ($request->platformOptions['_fake_fail_times'] ?? 2);
        $key = $request->idempotencyKey;
        $failed = self::$failures[$key] ?? 0;

        if (!in_array($scenario, ['ok', 'processing'], true) && $failed < $failTimes) {
            self::$failures[$key] = $failed + 1;
            match ($scenario) {
                'temporary_error' => throw new RetryableException('La plataforma respondió 503 (simulado).', 503),
                'rate_limited'    => throw new RateLimitedException('Demasiadas solicitudes (simulado).', 120),
                'token_expired'   => throw new TokenExpiredException('El acceso venció (simulado).'),
                'fatal'           => throw new FatalPublishException('Formato no admitido por la red (simulado).', $this->platform, 400),
                default           => null,
            };
        }
        if (in_array($scenario, ['token_expired', 'fatal'], true)) {
            // Estos escenarios nunca se arreglan solos.
            throw $scenario === 'fatal'
                ? new FatalPublishException('Formato no admitido por la red (simulado).', $this->platform, 400)
                : new TokenExpiredException('El acceso venció (simulado).');
        }
        $private = $this->platform === 'tiktok' && ($request->platformOptions['privacy_level'] ?? null) === 'SELF_ONLY';
        $id = substr(sha1($key), 0, 16);
        if ($scenario === 'processing') {
            return PublishResult::submitted("fake-ref-$id");
        }
        return new PublishResult("fake-post-$id", "https://example.invalid/{$this->platform}/$id", $private);
    }

    /** Respuestas para las pruebas del paso «enviada → confirmada». */
    public static ?PublishStatus $nextStatus = null;

    public function checkPublication(OAuthTokens $tokens, string $externalAccountId, string $ref, array $accountMeta = []): PublishStatus
    {
        return self::$nextStatus ?? PublishStatus::confirmed('fake-post-'.substr($ref, 9), 'https://example.invalid/'.$this->platform.'/'.substr($ref, 9));
    }

    public function fetchPosts(OAuthTokens $tokens, string $externalAccountId, \DateTimeImmutable $since, array $accountMeta = []): array
    {
        return [];
    }

    public function revoke(OAuthTokens $tokens): void {}

    public function verifyCredentials(): array
    {
        return ['ok' => false, 'detail' => 'Conector de pruebas automáticas.'];
    }

    public function supportsPublishing(): bool
    {
        return in_array($this->platform, ['facebook', 'instagram', 'linkedin', 'tiktok', 'youtube', 'google_business'], true);
    }

    /** Valor estable entre min y max a partir de una semilla de texto. */
    public static function stableValue(string $seed, int $min, int $max): float
    {
        $n = hexdec(substr(hash('crc32b', $seed), 0, 7)) / 0xFFFFFFF;
        return (float) round($min + $n * ($max - $min));
    }

    /** Solo para pruebas: limpia la memoria de fallos simulados. */
    public static function reset(): void
    {
        self::$failures = [];
        self::$nextStatus = null;
    }
}

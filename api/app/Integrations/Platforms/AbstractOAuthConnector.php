<?php

namespace App\Integrations\Platforms;

use App\Integrations\Contracts\PlatformConnector;
use App\Integrations\Data\OAuthTokens;
use App\Integrations\Data\PublishRequest;
use App\Integrations\Data\PublishResult;
use App\Integrations\Data\PublishStatus;
use App\Integrations\Exceptions\FatalPublishException;
use App\Integrations\Exceptions\NotConfiguredException;
use App\Integrations\Exceptions\PermissionException;
use App\Integrations\Exceptions\RateLimitedException;
use App\Integrations\Exceptions\RetryableException;
use App\Integrations\Exceptions\TokenExpiredException;
use App\Integrations\Exceptions\UnconfirmedPublishException;
use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Base de los conectores reales. Todas las llamadas pasan por send(), que traduce los errores de cada red a las excepciones
 * que entiende RetryPolicy. Los tokens viajan siempre en encabezados y ningún mensaje de error incluye la dirección llamada.
 *
 * $settings viene de IntegrationSettings (consola o .env):
 *   client_id, client_secret, redirect_uri, api_version, scopes, extra_settings
 */
abstract class AbstractOAuthConnector implements PlatformConnector
{
    public function __construct(protected readonly string $platform, protected readonly array $settings) {}

    public function platform(): string
    {
        return $this->platform;
    }

    abstract protected function authorizeEndpoint(): string;

    /** Parámetros propios de la plataforma en la URL de autorización. */
    abstract protected function authorizeParams(string $state, array $scopes): array;

    /** Nombre de la red para los mensajes. */
    abstract protected function label(): string;

    public function authorizationUrl(string $state, array $scopes): string
    {
        $this->requireSetting('client_id');
        $this->requireSetting('redirect_uri');
        return $this->authorizeEndpoint() . '?' . http_build_query($this->authorizeParams($state, $scopes), '', '&', PHP_QUERY_RFC3986);
    }

    public function fetchAccountMetrics(OAuthTokens $tokens, string $externalAccountId, \DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        return [];
    }

    public function fetchPosts(OAuthTokens $tokens, string $externalAccountId, \DateTimeImmutable $since, array $accountMeta = []): array
    {
        return [];
    }

    public function publish(OAuthTokens $tokens, PublishRequest $request): PublishResult
    {
        throw new FatalPublishException($this->label().' no permite publicar.', $this->platform);
    }

    public function checkPublication(OAuthTokens $tokens, string $externalAccountId, string $ref, array $accountMeta = []): PublishStatus
    {
        return PublishStatus::rejected('Esta red no informa el estado de un envío.');
    }

    public function revoke(OAuthTokens $tokens): void {}

    public function supportsPublishing(): bool
    {
        return false;
    }

    protected function requireSetting(string $key): string
    {
        $value = $this->settings[$key] ?? null;
        if ($value === null || $value === '') {
            $names = ['client_id' => 'el ID de la aplicación', 'client_secret' => 'el secreto de la aplicación', 'redirect_uri' => 'la dirección de retorno', 'api_version' => 'la versión de la API'];
            throw new NotConfiguredException('Falta '.($names[$key] ?? $key).' de '.$this->label().'. Quien administra debe cargarlo en la Consola, en Integraciones.');
        }
        return (string) $value;
    }

    protected function http(?string $token = null, int $timeout = 60): PendingRequest
    {
        $r = Http::timeout($timeout)->connectTimeout(10)->acceptJson();

        return $token === null ? $r : $r->withToken($token);
    }

    /**
     * Ejecuta la llamada y traduce el resultado.
     *
     * @param  Closure():Response  $call
     * @param  bool  $commits  la llamada publica de verdad: si la red no contesta, no se sabe si salió y no se repite sola
     */
    protected function send(Closure $call, bool $commits = false): Response
    {
        try {
            $r = $call();
        } catch (ConnectionException) {
            throw $commits
                ? new UnconfirmedPublishException($this->label().' no contestó a tiempo. Revisa la cuenta en la red antes de reintentar, para no publicar dos veces.', $this->platform)
                : new RetryableException('No pudimos conectar con '.$this->label().'.');
        }
        if ($r->successful() && ! $this->isError($r)) {
            return $r;
        }
        if ($r->serverError() && $commits) {
            throw new UnconfirmedPublishException($this->label()." respondió con un error interno ({$r->status()}). Revisa la cuenta en la red antes de reintentar.", $this->platform, $r->status());
        }
        throw $this->toException($r);
    }

    /** Algunas redes devuelven errores con HTTP 200. */
    protected function isError(Response $r): bool
    {
        return false;
    }

    protected function toException(Response $r): \Throwable
    {
        $msg = $this->errorMessage($r);

        return match (true) {
            $r->status() === 401 => new TokenExpiredException($this->label().' rechazó el acceso guardado. Vuelve a conectar la cuenta. '.$msg),
            $r->status() === 429 => new RateLimitedException($this->label().' pidió esperar. '.$msg, is_numeric($r->header('Retry-After')) ? (int) $r->header('Retry-After') : null),
            $r->status() === 403 => new PermissionException($this->label().' no dio permiso. '.$msg, $this->platform, 403),
            $r->serverError() => new RetryableException($this->label()." no está disponible ({$r->status()}). $msg", $r->status()),
            default => new FatalPublishException($this->label()." rechazó la solicitud. $msg", $this->platform, $r->status()),
        };
    }

    /** Mensaje que entrega la red, sin datos sensibles. */
    protected function errorMessage(Response $r): string
    {
        $j = $r->json();
        $m = is_array($j) ? ($j['error']['message'] ?? $j['error_description'] ?? $j['message'] ?? (is_string($j['error'] ?? null) ? $j['error'] : null)) : null;

        return is_string($m) && $m !== '' ? 'Respuesta de la red: '.mb_substr($m, 0, 300) : 'La red no dio más detalles.';
    }

    /** @return array<int,string> */
    protected static function scopeList(mixed $scope): array
    {
        return is_string($scope) ? array_values(array_filter(preg_split('/[\s,]+/', $scope) ?: [])) : [];
    }

    protected static function inSeconds(mixed $seconds): ?\DateTimeImmutable
    {
        return is_numeric($seconds) && (int) $seconds > 0 ? new \DateTimeImmutable('+'.(int) $seconds.' seconds') : null;
    }

    protected static function firstLine(string $text, int $max): string
    {
        $line = trim((string) strtok($text, "\n"));

        return mb_substr($line === '' ? 'Publicación' : $line, 0, $max);
    }
}

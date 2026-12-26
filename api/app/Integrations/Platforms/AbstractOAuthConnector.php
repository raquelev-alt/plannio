<?php

namespace App\Integrations\Platforms;

use App\Integrations\Contracts\PlatformConnector;
use App\Integrations\Data\OAuthTokens;
use App\Integrations\Data\PublishRequest;
use App\Integrations\Data\PublishResult;
use App\Integrations\Exceptions\NotConfiguredException;

/**
 * Base de los conectores reales. Ya arma la URL de autorización con los parámetros
 * de cada plataforma; el resto de métodos queda marcado para implementar cuando el
 * trámite esté aprobado. Mientras tanto ConnectorRegistry entrega el FakeConnector.
 *
 * $settings viene de la vista integration_settings + secretos descifrados:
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

    public function authorizationUrl(string $state, array $scopes): string
    {
        $this->requireSetting('client_id');
        $this->requireSetting('redirect_uri');
        return $this->authorizeEndpoint() . '?' . http_build_query($this->authorizeParams($state, $scopes), '', '&', PHP_QUERY_RFC3986);
    }

    public function exchangeCode(string $code): OAuthTokens
    {
        throw $this->pending('exchangeCode');
    }

    public function refresh(OAuthTokens $tokens): OAuthTokens
    {
        throw $this->pending('refresh');
    }

    public function listAccounts(OAuthTokens $tokens): array
    {
        throw $this->pending('listAccounts');
    }

    public function fetchAccountMetrics(OAuthTokens $tokens, string $externalAccountId, \DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        throw $this->pending('fetchAccountMetrics');
    }

    public function publish(OAuthTokens $tokens, PublishRequest $request): PublishResult
    {
        throw $this->pending('publish');
    }

    public function supportsPublishing(): bool
    {
        return false;
    }

    protected function requireSetting(string $key): string
    {
        $value = $this->settings[$key] ?? null;
        if ($value === null || $value === '') {
            throw new NotConfiguredException("Falta «{$key}» de {$this->platform} en el panel Integraciones.");
        }
        return (string) $value;
    }

    protected function pending(string $method): NotConfiguredException
    {
        return new NotConfiguredException("{$this->platform}: {$method}() se implementa al aprobarse el trámite (ver guía de trámites).");
    }
}

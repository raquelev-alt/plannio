<?php

namespace App\Integrations\Contracts;

use App\Integrations\Data\ExternalAccount;
use App\Integrations\Data\MetricPoint;
use App\Integrations\Data\OAuthTokens;
use App\Integrations\Data\PublishRequest;
use App\Integrations\Data\PublishResult;

/**
 * Contrato único para todas las plataformas. Las pantallas, jobs y reportes
 * solo hablan con esta interfaz: cambiar una implementación (falsa → real)
 * no toca el resto del sistema.
 */
interface PlatformConnector
{
    /** Código de plataforma (tabla platforms): instagram, google_ads, tiktok… */
    public function platform(): string;

    /** URL a la que se envía al usuario para que autorice. $state protege contra CSRF. */
    public function authorizationUrl(string $state, array $scopes): string;

    /** Cambia el código recibido en el callback por tokens. */
    public function exchangeCode(string $code): OAuthTokens;

    /** Renueva tokens antes de que venzan. Lanza TokenExpiredException si ya no se puede. */
    public function refresh(OAuthTokens $tokens): OAuthTokens;

    /** Cuentas que el usuario autorizó (páginas, perfiles, cuentas publicitarias, propiedades GA4…). @return ExternalAccount[] */
    public function listAccounts(OAuthTokens $tokens): array;

    /** Métricas diarias de una cuenta entre dos fechas (inclusive). @return MetricPoint[] */
    public function fetchAccountMetrics(OAuthTokens $tokens, string $externalAccountId, \DateTimeImmutable $from, \DateTimeImmutable $to): array;

    /**
     * Publica. Debe ser idempotente por $request->idempotencyKey.
     * Lanza RetryableException, RateLimitedException, TokenExpiredException o FatalPublishException.
     */
    public function publish(OAuthTokens $tokens, PublishRequest $request): PublishResult;

    /** true si la plataforma permite publicar (GA4, Ads y Canva no). */
    public function supportsPublishing(): bool;
}

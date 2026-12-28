<?php

namespace App\Integrations;

use App\Integrations\Contracts\PlatformConnector;
use App\Integrations\Exceptions\NotConfiguredException;
use App\Integrations\Fake\FakeConnector;
use App\Integrations\Platforms\CanvaConnector;
use App\Integrations\Platforms\GoogleConnector;
use App\Integrations\Platforms\LinkedInConnector;
use App\Integrations\Platforms\MetaConnector;
use App\Integrations\Platforms\TikTokConnector;

/**
 * Entrega el conector oficial de cada plataforma. Si faltan credenciales, el conector lo dice (NotConfiguredException):
 * nunca se reemplaza una red real por datos simulados. $forceFake solo se activa en las pruebas automáticas.
 */
final class ConnectorRegistry
{
    private const MAP = [
        'facebook' => MetaConnector::class, 'instagram' => MetaConnector::class, 'meta_ads' => MetaConnector::class,
        'ga4' => GoogleConnector::class, 'youtube' => GoogleConnector::class, 'google_business' => GoogleConnector::class,
        'google_ads' => GoogleConnector::class, 'search_console' => GoogleConnector::class,
        'tiktok' => TikTokConnector::class,
        'linkedin' => LinkedInConnector::class,
        'canva' => CanvaConnector::class,
    ];

    public function __construct(private readonly bool $forceFake = false) {}

    /** @param array $settings fila de integration_settings + secretos descifrados */
    public function for(string $platform, array $settings): PlatformConnector
    {
        if ($this->forceFake && (isset(self::MAP[$platform]) || $platform === 'tiktok_ads')) {
            return new FakeConnector($platform);
        }
        if (!isset(self::MAP[$platform])) {
            throw new NotConfiguredException("Plannio todavía no se conecta con «{$platform}».");
        }
        $class = self::MAP[$platform];
        return new $class($platform, $settings);
    }

    /** true si la plataforma tiene las credenciales oficiales cargadas y puede pedir autorizaciones. */
    public function isLive(string $platform, array $settings): bool
    {
        return !$this->forceFake && isset(self::MAP[$platform]) && ($settings['is_enabled'] ?? true) && !empty($settings['client_id']) && (!empty($settings['client_secret']) || !empty($settings['has_secret']));
    }

    public function forcesFake(): bool
    {
        return $this->forceFake;
    }
}

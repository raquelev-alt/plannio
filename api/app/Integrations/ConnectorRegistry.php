<?php

namespace App\Integrations;

use App\Integrations\Contracts\PlatformConnector;
use App\Integrations\Fake\FakeConnector;
use App\Integrations\Platforms\CanvaConnector;
use App\Integrations\Platforms\GoogleConnector;
use App\Integrations\Platforms\LinkedInConnector;
use App\Integrations\Platforms\MetaConnector;
use App\Integrations\Platforms\TikTokConnector;

/**
 * Entrega el conector de cada plataforma. Regla única:
 * si la integración está en modo de prueba (o se fuerza por .env), devuelve el FakeConnector.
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
        if (!isset(self::MAP[$platform]) && $platform !== 'tiktok_ads') {
            throw new \InvalidArgumentException("Plataforma desconocida: $platform");
        }
        if ($this->forceFake || ($settings['use_fake_connector'] ?? true) || !isset(self::MAP[$platform])) {
            return new FakeConnector($platform);
        }
        $class = self::MAP[$platform];
        return new $class($platform, $settings);
    }

    /** true si la plataforma ya funciona con datos reales. */
    public function isLive(string $platform, array $settings): bool
    {
        return !($this->for($platform, $settings) instanceof FakeConnector);
    }
}

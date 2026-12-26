<?php

namespace App\Integrations\Platforms;

/**
 * TikTok for Developers (contenido orgánico). Los anuncios usan otro portal (TikTok API for Business).
 * Al publicar se deben respetar las opciones de content_variant_tiktok_options.
 */
final class TikTokConnector extends AbstractOAuthConnector
{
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
        ];
    }

    public function supportsPublishing(): bool
    {
        return $this->platform === 'tiktok';
    }
}

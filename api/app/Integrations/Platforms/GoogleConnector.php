<?php

namespace App\Integrations\Platforms;

/** GA4, YouTube, Google Business, Google Ads y Search Console usan el mismo OAuth de Google. */
final class GoogleConnector extends AbstractOAuthConnector
{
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

    public function supportsPublishing(): bool
    {
        return in_array($this->platform, ['youtube', 'google_business'], true);
    }
}

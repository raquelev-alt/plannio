<?php

namespace App\Integrations\Platforms;

/** LinkedIn Community Management API. La versión de la API se envía en cada llamada (encabezado LinkedIn-Version). */
final class LinkedInConnector extends AbstractOAuthConnector
{
    protected function authorizeEndpoint(): string
    {
        return 'https://www.linkedin.com/oauth/v2/authorization';
    }

    protected function authorizeParams(string $state, array $scopes): array
    {
        return [
            'response_type' => 'code',
            'client_id' => $this->settings['client_id'],
            'redirect_uri' => $this->settings['redirect_uri'],
            'state' => $state,
            'scope' => implode(' ', $scopes),
        ];
    }

    public function supportsPublishing(): bool
    {
        return $this->platform === 'linkedin';
    }
}

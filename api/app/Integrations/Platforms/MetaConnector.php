<?php

namespace App\Integrations\Platforms;

/** Facebook, Instagram (con inicio de sesión de Facebook) y Meta Ads comparten app y autorización. */
final class MetaConnector extends AbstractOAuthConnector
{
    protected function authorizeEndpoint(): string
    {
        $version = $this->requireSetting('api_version');   // p. ej. «vNN.0»; se actualiza desde el panel
        return "https://www.facebook.com/{$version}/dialog/oauth";
    }

    protected function authorizeParams(string $state, array $scopes): array
    {
        return [
            'client_id' => $this->settings['client_id'],
            'redirect_uri' => $this->settings['redirect_uri'],
            'state' => $state,
            'response_type' => 'code',
            'scope' => implode(',', $scopes),
        ];
    }

    public function supportsPublishing(): bool
    {
        return in_array($this->platform, ['facebook', 'instagram'], true);
    }
}

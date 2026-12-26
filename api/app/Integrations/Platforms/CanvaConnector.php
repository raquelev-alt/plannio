<?php

namespace App\Integrations\Platforms;

/** Canva Connect: autorización con PKCE (code_challenge S256). No publica; importa diseños. */
final class CanvaConnector extends AbstractOAuthConnector
{
    private ?string $codeChallenge = null;

    public function withPkce(string $codeChallenge): self
    {
        $clone = clone $this;
        $clone->codeChallenge = $codeChallenge;
        return $clone;
    }

    protected function authorizeEndpoint(): string
    {
        return 'https://www.canva.com/api/oauth/authorize';
    }

    protected function authorizeParams(string $state, array $scopes): array
    {
        if ($this->codeChallenge === null) {
            throw new \LogicException('Canva exige PKCE: llama primero a withPkce().');
        }
        return [
            'code_challenge' => $this->codeChallenge,
            'code_challenge_method' => 'S256',
            'scope' => implode(' ', $scopes),
            'response_type' => 'code',
            'client_id' => $this->settings['client_id'],
            'redirect_uri' => $this->settings['redirect_uri'],
            'state' => $state,
        ];
    }
}

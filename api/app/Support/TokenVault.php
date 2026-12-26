<?php

namespace App\Support;

use App\Integrations\Data\OAuthTokens;
use Illuminate\Support\Facades\DB;

/**
 * Guarda y lee tokens cifrados (columnas *_enc). Usa una llave propia (PLANNIO_TOKEN_KEY),
 * distinta de APP_KEY, para poder rotarla sin afectar sesiones.
 */
final class TokenVault
{
    public function __construct(private readonly string $key) {}

    public function tokensFor(string $socialAccountId, ?string $tenantId = null): OAuthTokens
    {
        $row = DB::selectOne('SELECT access_token_enc, refresh_token_enc, expires_at, scopes FROM account_credentials WHERE social_account_id = ?', [$socialAccountId])
            ?? throw new \RuntimeException('La cuenta no tiene credenciales guardadas.');
        return new OAuthTokens(
            $this->decrypt($row->access_token_enc),
            $row->refresh_token_enc ? $this->decrypt($row->refresh_token_enc) : null,
            $row->expires_at ? new \DateTimeImmutable($row->expires_at) : null,
            $row->scopes ? explode(',', trim($row->scopes, '{}')) : [],
        );
    }

    public function store(string $socialAccountId, string $tenantId, OAuthTokens $t): void
    {
        DB::statement(<<<SQL
            INSERT INTO account_credentials (tenant_id, social_account_id, access_token_enc, refresh_token_enc, scopes, expires_at, rotated_at)
            VALUES (?, ?, decode(?, 'base64'), decode(?, 'base64'), ?, ?, now())
            ON CONFLICT (tenant_id, social_account_id) DO UPDATE SET access_token_enc = EXCLUDED.access_token_enc,
              refresh_token_enc = COALESCE(EXCLUDED.refresh_token_enc, account_credentials.refresh_token_enc),
              scopes = EXCLUDED.scopes, expires_at = EXCLUDED.expires_at, rotated_at = now()
        SQL, [$tenantId, $socialAccountId, base64_encode($this->encrypt($t->accessToken)), $t->refreshToken ? base64_encode($this->encrypt($t->refreshToken)) : null,
              '{' . implode(',', $t->scopes) . '}', $t->expiresAt?->format(DATE_ATOM)]);
        DB::update('UPDATE social_accounts SET token_expires_at = ? WHERE id = ?', [$t->expiresAt?->format(DATE_ATOM), $socialAccountId]);
    }

    /** @return array{client_secret?:string, extra_secrets?:array} */
    public function integrationSecrets(string $platform): array
    {
        $row = DB::selectOne('SELECT * FROM integration_secrets(?)', [$platform]);
        if (!$row) {
            return [];
        }
        return array_filter([
            'client_secret' => $row->client_secret_enc ? $this->decrypt($row->client_secret_enc) : null,
            'extra_secrets' => $row->extra_secrets_enc ? json_decode($this->decrypt($row->extra_secrets_enc), true) : null,
        ]);
    }

    public function encrypt(string $plain): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        return $nonce . sodium_crypto_secretbox($plain, $nonce, $this->binaryKey());
    }

    public function decrypt(mixed $cipher): string
    {
        $cipher = is_resource($cipher) ? stream_get_contents($cipher) : $cipher;
        $nonce = substr($cipher, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $plain = sodium_crypto_secretbox_open(substr($cipher, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $nonce, $this->binaryKey());
        if ($plain === false) {
            throw new \RuntimeException('No se pudo descifrar: llave incorrecta o dato alterado.');
        }
        return $plain;
    }

    private function binaryKey(): string
    {
        $k = base64_decode($this->key, true);
        if ($k === false || strlen($k) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
            throw new \RuntimeException('PLANNIO_TOKEN_KEY debe ser 32 bytes en base64 (php -r "echo base64_encode(random_bytes(32));").');
        }
        return $k;
    }
}

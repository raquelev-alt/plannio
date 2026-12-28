<?php

namespace App\Support;

use App\Integrations\Contracts\PlatformConnector;
use App\Integrations\Data\OAuthTokens;
use App\Integrations\Exceptions\TokenExpiredException;
use Illuminate\Database\ConnectionInterface;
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
            ?? throw new TokenExpiredException('Esta cuenta no tiene un acceso guardado. Conéctala con la red para poder publicar y ver métricas.');
        return new OAuthTokens(
            $this->decrypt($row->access_token_enc),
            $row->refresh_token_enc ? $this->decrypt($row->refresh_token_enc) : null,
            $row->expires_at ? new \DateTimeImmutable($row->expires_at) : null,
            self::scopes($row->scopes),
        );
    }

    /** @return list<string> */
    public static function scopes(?string $array): array
    {
        return array_values(array_filter(array_map(fn ($s) => trim($s, '"'), explode(',', trim((string) $array, '{}')))));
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
        // Lo que se muestra es cuándo alguien tendrá que volver a autorizar, no los accesos de una hora que se renuevan solos.
        DB::update('UPDATE social_accounts SET token_expires_at = ? WHERE id = ?', [$t->reauthorizeAt()?->format(DATE_ATOM), $socialAccountId]);
    }

    /** Acceso listo para usar: si está por vencer y se puede renovar, lo renueva y lo guarda antes de entregarlo. */
    public function freshTokens(string $socialAccountId, string $tenantId, PlatformConnector $connector): OAuthTokens
    {
        $t = $this->tokensFor($socialAccountId);
        if ($t->refreshToken === null || $t->expiresAt === null || $t->expiresAt->getTimestamp() > time() + 300) {
            return $t;
        }
        $new = $connector->refresh($t);
        // Algunas redes solo informan una vez hasta cuándo se puede renovar: se conserva la fecha ya guardada.
        if ($new->refreshExpiresAt === null) {
            $known = DB::selectOne('SELECT token_expires_at FROM social_accounts WHERE id = ?', [$socialAccountId])?->token_expires_at;
            $new = new OAuthTokens($new->accessToken, $new->refreshToken, $new->expiresAt, $new->scopes, $known !== null ? new \DateTimeImmutable($known) : null);
        }
        $this->store($socialAccountId, $tenantId, $new);

        return $new;
    }

    /** @return array{client_secret?:string, extra_secrets?:array} */
    public function integrationSecrets(string $platform, ?ConnectionInterface $db = null): array
    {
        $row = ($db ?? DB::connection())->selectOne('SELECT * FROM integration_secrets(?)', [$platform]);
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

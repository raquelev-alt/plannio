<?php

namespace App\Support;

use PragmaRX\Google2FA\Google2FA;

/** ACC-02 · Verificación en dos pasos (TOTP). El secreto se guarda cifrado con TokenVault. */
final class Totp
{
    private Google2FA $g;

    public function __construct(private readonly TokenVault $vault)
    {
        $this->g = new Google2FA;
    }

    public function newSecret(): string
    {
        return $this->g->generateSecretKey(32);
    }

    public function uri(string $email, string $secret): string
    {
        return $this->g->getQRCodeUrl((string) config('app.name', 'Plannio'), $email, $secret);
    }

    public function verify(string $secret, string $code): bool
    {
        return (bool) $this->g->verifyKey($secret, preg_replace('/\D/', '', $code) ?? '', 1);
    }

    public function now(string $secret): string
    {
        return $this->g->getCurrentOtp($secret);
    }

    public function seal(string $secret): string
    {
        return $this->vault->encrypt($secret);
    }

    public function open(mixed $cipher): string
    {
        return $this->vault->decrypt($cipher);
    }
}

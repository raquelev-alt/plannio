<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Foundation\Auth\User as Authenticatable;

/**
 * Persona. La tabla «users» es de plataforma: la API solo la LEE (GRANT SELECT a plannio_app).
 * Toda escritura pasa por las funciones auth_* de schema_acceso.sql (ver App\Support\Identity).
 *
 * @property string $id
 * @property string $email
 * @property string $name
 * @property string|null $password_hash
 * @property string|null $phone
 * @property bool $mfa_enabled
 * @property mixed $mfa_secret_enc
 * @property string|null $mfa_recovery_hashes
 * @property \Illuminate\Support\Carbon|null $email_verified_at
 * @property \Illuminate\Support\Carbon|null $last_login_at
 */
final class User extends Authenticatable
{
    use HasUuids;

    protected $table = 'users';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = ['*'];

    protected $hidden = ['password_hash', 'mfa_secret_enc', 'mfa_recovery_hashes'];

    protected function casts(): array
    {
        return ['mfa_enabled' => 'boolean', 'email_verified_at' => 'datetime', 'last_login_at' => 'datetime'];
    }

    public function getAuthPasswordName(): string
    {
        return 'password_hash';
    }

    public function getAuthPassword(): string
    {
        return (string) $this->password_hash;
    }

    // Sin «recordarme» por token en la tabla: la duración la da la sesión.
    public function getRememberTokenName(): string
    {
        return '';
    }

    /** El modelo es de solo lectura: evita cualquier UPDATE accidental sobre «users». */
    public function save(array $options = []): bool
    {
        return true;
    }
}

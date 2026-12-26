<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/** Escrituras de identidad: siempre por las funciones auth_* (schema_acceso.sql), nunca UPDATE directo a «users». */
final class Identity
{
    public static function findByEmail(string $email): ?User
    {
        return User::query()->whereRaw('lower(email) = ?', [mb_strtolower(trim($email))])->whereNull('deleted_at')->first();
    }

    /** @return list<object> */
    public static function memberships(string $userId): array
    {
        return DB::select('SELECT * FROM auth_memberships(?)', [$userId]);
    }

    public static function setPassword(string $userId, string $plain): void
    {
        // La contraseña solo viaja como huella (Hash::make); la función de la base rechaza cualquier otra cosa.
        DB::statement('SELECT auth_set_password(?, ?)', [$userId, Hash::make($plain)]);
    }

    /** @param list<string>|null $recoveryHashes */
    public static function setMfa(string $userId, bool $enabled, ?string $sealedSecret, ?array $recoveryHashes): void
    {
        DB::statement("SELECT auth_set_mfa(?, ?, decode(?, 'base64'), ?::text[])", [
            $userId, $enabled ? 'true' : 'false', $sealedSecret === null ? null : base64_encode($sealedSecret),
            $recoveryHashes === null ? null : '{'.implode(',', $recoveryHashes).'}',
        ]);
    }

    public static function mfaSecret(User $user, Totp $totp): ?string
    {
        $raw = DB::selectOne("SELECT encode(mfa_secret_enc, 'base64') AS s FROM users WHERE id = ?", [$user->id])->s ?? null;

        return $raw ? $totp->open(base64_decode($raw)) : null;
    }
}

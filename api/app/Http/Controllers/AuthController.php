<?php

namespace App\Http\Controllers;

use App\Messaging\MailProvider;
use App\Models\User;
use App\Support\Access;
use App\Support\Identity;
use App\Support\SecurityLog;
use App\Support\Staff;
use App\Support\TenantContext;
use App\Support\Totp;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

/** ACC-01..06 · Acceso, verificación en dos pasos, recuperación, registro, invitaciones y sesiones. */
final class AuthController extends Controller
{
    private const GENERIC = 'Correo o contraseña incorrectos';

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate(
            ['email' => ['required', 'email:rfc', 'max:254'], 'password' => ['required', 'string', 'max:200'], 'remember' => ['sometimes', 'boolean']],
            ['email.email' => 'Escribe un correo válido', 'email.required' => 'Escribe un correo válido', 'password.required' => 'Escribe tu contraseña']);

        $user = Identity::findByEmail($data['email']);
        // Se compara siempre contra una huella (real o de relleno) para no revelar si el correo existe por el tiempo de respuesta.
        $hash = $user?->password_hash ?: '$2y$12$Qm6kR7xk0wYb1cZk3n8m3uQ6mK0m4Jm3kq6m9s8k1nJ2r1o0b9y8W';
        $ok = Hash::check($data['password'], $hash) && $user !== null && $user->password_hash !== null;
        if ($ok && self::isDemoEmail($user->email) && ! self::demoEnabled()) {
            $ok = false;
        }
        if (! $ok) {
            SecurityLog::record('login_failed', $user?->id, $data['email']);

            return response()->json(['message' => self::GENERIC, 'errors' => ['email' => [self::GENERIC]]], 422);
        }

        if ($user->mfa_enabled) {
            $request->session()->put('mfa_pending', ['user_id' => $user->id, 'until' => now()->addMinutes(10)->timestamp, 'remember' => (bool) ($data['remember'] ?? false)]);

            return response()->json(['mfa_required' => true]);
        }

        return $this->complete($request, $user, (bool) ($data['remember'] ?? false));
    }

    public function mfa(Request $request, Totp $totp): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:40']]);
        $pending = $request->session()->get('mfa_pending');
        if (! is_array($pending) || $pending['until'] < now()->timestamp) {
            return response()->json(['message' => 'La verificación venció. Ingresa de nuevo.'], 422);
        }
        $user = User::query()->find($pending['user_id']);
        abort_if($user === null, 422, 'La verificación venció. Ingresa de nuevo.');

        $secret = Identity::mfaSecret($user, $totp);
        $valid = $secret !== null && $totp->verify($secret, $data['code']);
        if (! $valid) {
            // Código de respaldo: de un solo uso (se quita de la lista al usarlo).
            $hashes = self::pgArray($user->mfa_recovery_hashes);
            foreach ($hashes as $i => $h) {
                if (Hash::check(trim($data['code']), $h)) {
                    unset($hashes[$i]);
                    Identity::setMfa($user->id, true, $totp->seal((string) $secret), array_values($hashes));
                    $valid = true;
                    break;
                }
            }
        }
        if (! $valid) {
            SecurityLog::record('mfa_failed', $user->id);

            return response()->json(['message' => 'El código no es correcto.', 'errors' => ['code' => ['El código no es correcto.']]], 422);
        }
        $request->session()->forget('mfa_pending');

        return $this->complete($request, $user, (bool) $pending['remember']);
    }

    private function complete(Request $request, User $user, bool $remember): JsonResponse
    {
        Auth::guard('web')->login($user);
        $request->session()->regenerate();
        $request->session()->put('remember', $remember);
        DB::statement('SELECT auth_record_login(?)', [$user->id]);
        $memberships = Identity::memberships($user->id);
        if (count($memberships) === 1) {
            $request->session()->put('tenant_id', $memberships[0]->tenant_id);
        }
        SecurityLog::record('login_ok', $user->id);

        return response()->json($this->payload($request, $user));
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json($this->payload($request, $request->user()));
    }

    public function selectAgency(Request $request): JsonResponse
    {
        $data = $request->validate(['tenant_id' => ['required', 'uuid']]);
        $user = $request->user();
        $match = collect(Identity::memberships($user->id))->firstWhere('tenant_id', $data['tenant_id']);
        // La agencia elegida debe ser una de las suyas: nunca se confía en el id que envía el navegador.
        abort_if($match === null, 403, 'No tienes acceso a esta agencia.');
        $request->session()->put('tenant_id', $match->tenant_id);
        SecurityLog::record('agency_selected', $user->id, null, ['tenant_id' => $match->tenant_id]);

        return response()->json($this->payload($request, $user));
    }

    public function logout(Request $request): JsonResponse
    {
        SecurityLog::record('logout', $request->user()?->id);
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['ok' => true]);
    }

    // ---- ACC-04 Registro de agencia -------------------------------------------------
    public function register(Request $request, MailProvider $mail): JsonResponse
    {
        $data = $request->validate([
            'agency' => ['required', 'string', 'min:2', 'max:80'],
            'name' => ['required', 'string', 'min:2', 'max:80'],
            'email' => ['required', 'email:rfc', 'max:254'],
            'password' => ['required', 'string', Password::min(10)->letters()->numbers()],
            'plan' => ['required', 'in:inicial,agencia,pro'],
            'accept_terms' => ['accepted'],
            'contract' => ['sometimes', 'boolean'], 'phone' => ['nullable', 'string', 'max:20', 'regex:/^[0-9+ ()-]*$/'], 'coupon' => ['nullable', 'string', 'max:40'],
        ], ['accept_terms.accepted' => 'Debes aceptar los términos y la política de privacidad.', 'email.email' => 'Escribe un correo válido']);

        $slug = Str::limit(Str::slug($data['agency']), 34, '') ?: 'agencia';
        $slug = strlen($slug) < 3 ? $slug.'-pe' : $slug;
        $slug .= '-'.Str::lower(Str::random(4));
        try {
            $row = DB::selectOne('SELECT * FROM auth_register_agency(?,?,?,?,?,?)',
                [$data['agency'], $slug, $data['name'], $data['email'], Hash::make($data['password']), $data['plan']]);
        } catch (\Illuminate\Database\QueryException $e) {
            if (($e->errorInfo[0] ?? '') === 'WL011') {
                // No se confirma que el correo exista: misma respuesta que un registro correcto.
                return response()->json(['ok' => true, 'verify_email' => true], 201);
            }
            throw $e;
        }
        $this->acceptLegal($row->tenant_id, $row->user_id, $request);
        SecurityLog::record('agency_registered', $row->user_id, null, ['tenant_id' => $row->tenant_id]);
        $this->sendVerification($mail, $row->user_id, $data['email']);
        if ($data['contract'] ?? false) {
            // Contratación: no se cobra en línea. Queda una solicitud real para que el equipo comercial coordine el pago y el comprobante.
            $plan = DB::selectOne('SELECT name, price_monthly FROM plans WHERE code = ?', [$data['plan']]);
            \App\Support\Leads::create(['kind' => 'contact', 'name' => $data['name'], 'company' => $data['agency'], 'email' => $data['email'], 'phone' => $data['phone'] ?? null,
                'message' => "Solicitud de contratación: plan {$plan->name} (S/ {$plan->price_monthly} al mes)".(empty($data['coupon']) ? '' : ". Cupón {$data['coupon']}").". Agencia $slug.",
                'landing_page' => '/comprar'], $request);
        }

        return response()->json(['ok' => true, 'verify_email' => true], 201);
    }

    private function acceptLegal(string $tenantId, string $userId, Request $request): void
    {
        TenantContext::run($tenantId, function () use ($tenantId, $userId, $request) {
            DB::insert("INSERT INTO legal_acceptances (tenant_id, user_id, doc_key, version, ip)
                SELECT ?, ?, d.doc_key, d.version, ?::inet FROM legal_documents d
                WHERE d.status = 'published' AND d.doc_key IN ('terminos','privacidad')
                  AND d.effective_from = (SELECT max(effective_from) FROM legal_documents x WHERE x.doc_key = d.doc_key AND x.status = 'published')
                ON CONFLICT DO NOTHING", [$tenantId, $userId, $request->ip()]);
        });
    }

    private function sendVerification(MailProvider $mail, string $userId, string $email): void
    {
        $exp = now()->addHours(48)->timestamp;
        $sig = hash_hmac('sha256', $userId.'|'.$exp, (string) config('app.key'));
        $url = rtrim((string) config('plannio.urls.app'), '/')."/verificar?u=$userId&e=$exp&s=$sig";
        $mail->send($email, 'Confirma tu correo en Plannio', "Hola,\n\nConfirma tu correo para empezar a usar Plannio:\n$url\n\nEl enlace vence en 48 horas.");
    }

    public function verifyEmail(Request $request): JsonResponse
    {
        $d = $request->validate(['u' => ['required', 'uuid'], 'e' => ['required', 'integer'], 's' => ['required', 'string']]);
        $ok = hash_equals(hash_hmac('sha256', $d['u'].'|'.$d['e'], (string) config('app.key')), $d['s']) && (int) $d['e'] >= now()->timestamp;
        abort_unless($ok, 422, 'El enlace venció o no es válido. Pide uno nuevo.');
        DB::statement('SELECT auth_mark_email_verified(?)', [$d['u']]);
        SecurityLog::record('email_verified', $d['u']);

        return response()->json(['ok' => true]);
    }

    // ---- ACC-03 Recuperar y restablecer ---------------------------------------------
    public function forgot(Request $request, MailProvider $mail): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'email:rfc']], ['email.email' => 'Escribe un correo válido']);
        $user = Identity::findByEmail($data['email']);
        if ($user !== null && ! (self::isDemoEmail($user->email) && ! self::demoEnabled())) {
            $token = Str::random(64);
            DB::statement('INSERT INTO password_reset_tokens (email, token, created_at) VALUES (?, ?, now())
                ON CONFLICT (email) DO UPDATE SET token = EXCLUDED.token, created_at = now()', [mb_strtolower($user->email), hash('sha256', $token)]);
            $url = rtrim((string) config('plannio.urls.app'), '/').'/restablecer?token='.$token.'&email='.urlencode($user->email);
            $mail->send($user->email, 'Restablece tu contraseña de Plannio', "Para crear una contraseña nueva abre este enlace (vence en 60 minutos):\n$url\n\nSi no lo pediste, ignora este correo.");
            SecurityLog::record('password_reset_requested', $user->id);
        }

        // Respuesta idéntica exista o no el correo.
        return response()->json(['message' => 'Si el correo está registrado, te enviamos un enlace para restablecer la contraseña.']);
    }

    public function reset(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email:rfc'], 'token' => ['required', 'string', 'size:64'],
            'password' => ['required', 'string', 'confirmed', Password::min(10)->letters()->numbers()],
        ]);
        $row = DB::selectOne("SELECT token FROM password_reset_tokens WHERE email = ? AND created_at > now() - interval '60 minutes'", [mb_strtolower($data['email'])]);
        $user = Identity::findByEmail($data['email']);
        if ($row === null || $user === null || ! hash_equals($row->token, hash('sha256', $data['token']))) {
            return response()->json(['message' => 'El enlace venció o ya se usó. Pide uno nuevo.'], 422);
        }
        Identity::setPassword($user->id, $data['password']);
        DB::delete('DELETE FROM password_reset_tokens WHERE email = ?', [mb_strtolower($data['email'])]);
        DB::delete('DELETE FROM sessions WHERE user_id = ?', [$user->id]);   // cierra todas las sesiones abiertas
        SecurityLog::record('password_changed', $user->id, null, ['via' => 'reset']);

        return response()->json(['ok' => true]);
    }

    // ---- ACC-05 Invitaciones ----------------------------------------------------------
    public function invitation(string $token): JsonResponse
    {
        $inv = DB::selectOne('SELECT agency, email, role_name, user_exists FROM auth_invitation(?)', [hash('sha256', $token)]);
        abort_if($inv === null, 410, 'La invitación venció o ya se usó. Pide una nueva a tu agencia.');

        return response()->json($inv);
    }

    public function acceptInvitation(Request $request, string $token): JsonResponse
    {
        $hash = hash('sha256', $token);
        $inv = DB::selectOne('SELECT user_exists FROM auth_invitation(?)', [$hash]);
        abort_if($inv === null, 410, 'La invitación venció o ya se usó. Pide una nueva a tu agencia.');
        $rules = $inv->user_exists ? [] : [
            'name' => ['required', 'string', 'min:2', 'max:80'],
            'password' => ['required', 'string', 'confirmed', Password::min(10)->letters()->numbers()],
        ];
        $data = $request->validate($rules);
        $row = DB::selectOne('SELECT * FROM auth_accept_invitation(?, ?, ?)',
            [$hash, $data['name'] ?? '', isset($data['password']) ? Hash::make($data['password']) : null]);
        SecurityLog::record('invitation_accepted', $row->user_id, null, ['tenant_id' => $row->tenant_id]);

        return response()->json(['ok' => true]);
    }

    // ---- ACC-06 Sesiones abiertas -----------------------------------------------------
    public function sessions(Request $request): JsonResponse
    {
        $rows = DB::select('SELECT id, ip_address, user_agent, last_activity FROM sessions WHERE user_id = ? ORDER BY last_activity DESC', [$request->user()->id]);
        $current = $request->session()->getId();

        return response()->json(['data' => array_map(fn ($s) => [
            'id' => hash('sha256', $s->id),                 // nunca se devuelve el identificador real de la sesión
            'ip' => $s->ip_address, 'user_agent' => $s->user_agent,
            'last_activity' => date(DATE_ATOM, (int) $s->last_activity), 'current' => $s->id === $current,
        ], $rows)]);
    }

    public function revokeSession(Request $request, string $id): JsonResponse
    {
        $current = $request->session()->getId();
        foreach (DB::select('SELECT id FROM sessions WHERE user_id = ?', [$request->user()->id]) as $s) {
            if (hash_equals(hash('sha256', $s->id), $id) && $s->id !== $current) {
                DB::delete('DELETE FROM sessions WHERE id = ?', [$s->id]);
                SecurityLog::record('session_revoked', $request->user()->id);

                return response()->json(['ok' => true]);
            }
        }
        abort(404, 'No encontramos esa sesión.');
    }

    public function revokeOtherSessions(Request $request): JsonResponse
    {
        $n = DB::delete('DELETE FROM sessions WHERE user_id = ? AND id <> ?', [$request->user()->id, $request->session()->getId()]);
        SecurityLog::record('session_revoked', $request->user()->id, null, ['count' => $n]);

        return response()->json(['ok' => true, 'closed' => $n]);
    }

    // ---- ACC-02 Verificación en dos pasos (activar / desactivar) ------------------------
    public function mfaSetup(Request $request, Totp $totp): JsonResponse
    {
        $user = $request->user();
        abort_if($user->mfa_enabled, 409, 'La verificación en dos pasos ya está activa.');
        $secret = $totp->newSecret();
        Identity::setMfa($user->id, false, $totp->seal($secret), null);

        // El secreto solo se muestra en este paso para registrarlo en la aplicación de códigos.
        return response()->json(['secret' => $secret, 'otpauth_url' => $totp->uri($user->email, $secret)]);
    }

    public function mfaEnable(Request $request, Totp $totp): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:10']]);
        $user = $request->user();
        $secret = Identity::mfaSecret($user, $totp);
        if ($secret === null || ! $totp->verify($secret, $data['code'])) {
            return response()->json(['message' => 'El código no es correcto.', 'errors' => ['code' => ['El código no es correcto.']]], 422);
        }
        $codes = array_map(fn () => Str::upper(Str::random(5).'-'.Str::random(5)), range(1, 8));
        Identity::setMfa($user->id, true, $totp->seal($secret), array_map(fn ($c) => Hash::make($c), $codes));
        SecurityLog::record('mfa_enabled', $user->id);

        return response()->json(['ok' => true, 'recovery_codes' => $codes]);   // se muestran una sola vez
    }

    public function mfaDisable(Request $request): JsonResponse
    {
        $data = $request->validate(['password' => ['required', 'string']]);
        $user = $request->user();
        if (! Hash::check($data['password'], $user->getAuthPassword())) {
            return response()->json(['message' => 'La contraseña no es correcta.', 'errors' => ['password' => ['La contraseña no es correcta.']]], 422);
        }
        abort_if(Staff::load($user->id) !== null, 422, 'El personal de la plataforma debe mantener la verificación en dos pasos.');
        Identity::setMfa($user->id, false, null, null);
        SecurityLog::record('mfa_disabled', $user->id);

        return response()->json(['ok' => true]);
    }

    // ---- NOT-04 Mi perfil -------------------------------------------------------------
    public function updateProfile(Request $request): JsonResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'min:2', 'max:80'], 'phone' => ['nullable', 'string', 'max:20', 'regex:/^[0-9+ ()-]*$/']]);
        DB::statement('SELECT auth_update_profile(?, ?, ?)', [$request->user()->id, $data['name'], $data['phone'] ?? '']);

        return response()->json(['ok' => true]);
    }

    public function changePassword(Request $request): JsonResponse
    {
        $data = $request->validate(['current_password' => ['required', 'string'], 'password' => ['required', 'string', 'confirmed', Password::min(10)->letters()->numbers()]]);
        $user = $request->user();
        if (! Hash::check($data['current_password'], $user->getAuthPassword())) {
            return response()->json(['message' => 'La contraseña actual no es correcta.', 'errors' => ['current_password' => ['La contraseña actual no es correcta.']]], 422);
        }
        Identity::setPassword($user->id, $data['password']);
        DB::delete('DELETE FROM sessions WHERE user_id = ? AND id <> ?', [$user->id, $request->session()->getId()]);
        SecurityLog::record('password_changed', $user->id, null, ['via' => 'profile']);

        return response()->json(['ok' => true]);
    }

    // -------------------------------------------------------------------------------------
    /** @return array<string,mixed> */
    private function payload(Request $request, User $user): array
    {
        $user = $user->fresh() ?? $user;
        $memberships = Identity::memberships($user->id);
        $tenantId = $request->session()->get('tenant_id');
        $staff = Staff::load($user->id);
        $current = null;
        $m = collect($memberships)->firstWhere('tenant_id', $tenantId);
        if ($m !== null) {
            $current = TenantContext::run($m->tenant_id, function () use ($m, $user) {
                $access = Access::load($m->tenant_id, $user->id);
                $profile = DB::selectOne('SELECT * FROM current_tenant_profile()');
                $brand = DB::selectOne('SELECT display_name, primary_color FROM tenant_branding LIMIT 1');

                return $access === null ? null : [
                    'tenant_id' => $m->tenant_id, 'name' => $brand->display_name ?? $m->tenant_name, 'slug' => $m->tenant_slug,
                    'status' => $m->tenant_status, 'primary_color' => $brand->primary_color ?? null,
                    'membership_id' => $access->membershipId, 'role' => $access->roleCode, 'role_name' => $access->roleName,
                    'audience' => $access->audience, 'permissions' => $access->permissions,
                    'all_brands' => $access->allBrands(), 'brand_access' => (object) $access->brands,
                    'onboarding_step' => $profile->onboarding_step ?? 5, 'onboarding_done' => ($profile->onboarding_done_at ?? null) !== null,
                ];
            });
        }

        return [
            'user' => ['id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'phone' => $user->phone,
                'mfa_enabled' => (bool) $user->mfa_enabled, 'email_verified' => $user->email_verified_at !== null],
            'agencies' => array_map(fn ($x) => ['tenant_id' => $x->tenant_id, 'name' => $x->display_name, 'role' => $x->role_code, 'role_name' => $x->role_name, 'audience' => $x->audience], $memberships),
            'current' => $current,
            'staff' => $staff === null ? null : ['role' => $staff->role, 'permissions' => $staff->permissions],
            'home' => $current !== null ? ($current['audience'] === 'client' ? '/portal' : '/app/resumen')
                : ($staff !== null ? self::consoleHome($staff) : '/elegir-agencia'),
            'demo' => ['connectors' => (bool) config('plannio.force_fake_connectors'), 'ai' => (bool) config('plannio.ai.fake'),
                'payments' => config('plannio.payments.mode') === 'demo', 'accounts' => self::demoEnabled()],
        ];
    }

    public static function isDemoEmail(string $email): bool
    {
        return str_ends_with(mb_strtolower($email), '@demo.plannio.test');
    }

    public static function demoEnabled(): bool
    {
        return (bool) config('plannio.demo.accounts_enabled') && in_array(app()->environment(), (array) config('plannio.demo.allowed_envs'), true);
    }

    /** @return list<string> */
    private static function pgArray(?string $raw): array
    {
        $raw = trim((string) $raw, '{}');

        return $raw === '' ? [] : array_map(fn ($s) => trim($s, '"'), explode(',', $raw));
    }

    /** Primera sección de la consola que el rol puede ver: el técnico, por ejemplo, no ve las agencias. */
    private static function consoleHome(Staff $staff): string
    {
        foreach (['agencies.view' => 'agencias', 'integrations.view' => 'integraciones', 'leads.view' => 'solicitudes', 'site.view' => 'sitio', 'audit.view' => 'auditoria'] as $permission => $page) {
            if ($staff->can($permission)) {
                return '/consola/'.$page;
            }
        }

        return '/consola/agencias';
    }
}

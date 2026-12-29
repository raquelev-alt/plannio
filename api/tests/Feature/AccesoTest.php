<?php

use App\Support\Totp;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;

// ACC-01 ------------------------------------------------------------------------------------
it('ACC-01 rechaza un correo mal escrito con «Escribe un correo válido»', function () {
    $this->postJson('/api/auth/login', ['email' => 'no-es-correo', 'password' => 'x'])
        ->assertStatus(422)->assertJsonPath('errors.email.0', 'Escribe un correo válido');
});

it('ACC-01 responde el mismo mensaje genérico exista o no el correo', function () {
    $a = $this->postJson('/api/auth/login', ['email' => 'admin@demo.plannio.test', 'password' => 'incorrecta']);
    $b = $this->postJson('/api/auth/login', ['email' => 'nadie-'.uniqid().'@ejemplo.test', 'password' => 'incorrecta']);
    $a->assertStatus(422)->assertJsonPath('message', 'Correo o contraseña incorrectos');
    expect($b->json())->toBe($a->json());
});

it('ACC-01 lleva a cada persona a su inicio según su rol', function (string $email, string $home) {
    $this->postJson('/api/auth/login', ['email' => $email, 'password' => demoPassword()])->assertOk()->assertJsonPath('home', $home);
})->with([
    ['admin@demo.plannio.test', '/app/resumen'],
    ['cliente.aprobador@demo.plannio.test', '/portal'],
    ['superadmin@demo.plannio.test', '/consola/agencias'],
    ['tecnico@demo.plannio.test', '/consola/integraciones'],
]);

it('ACC-01 no distingue mayúsculas en el correo y nunca devuelve la huella', function () {
    $r = $this->postJson('/api/auth/login', ['email' => 'ADMIN@Demo.Plannio.Test', 'password' => demoPassword()])->assertOk();
    expect(json_encode($r->json()))->not->toContain('$2y$')->not->toContain('password')->not->toContain('mfa_secret');
});

it('ACC-01 pide elegir agencia cuando la persona pertenece a varias y no acepta una ajena', function () {
    $a = agency();
    $b = agency();
    $c = agency();
    $user = $a['users']['owner'];
    DB::connection('platform')->transaction(function () use ($b, $user) {
        DB::connection('platform')->statement("SELECT set_config('app.tenant_id', ?, true)", [$b['tenant']]);
        DB::connection('platform')->insert("INSERT INTO memberships (tenant_id, user_id, role_id, status, joined_at) SELECT ?, ?, id, 'active', now() FROM roles WHERE tenant_id = ? AND code = 'designer'", [$b['tenant'], $user->id, $b['tenant']]);
    });
    $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'Clave-de-prueba-1'])
        ->assertOk()->assertJsonPath('home', '/elegir-agencia')->assertJsonPath('current', null)->assertJsonCount(2, 'agencies');
    $this->getJson('/api/brands')->assertStatus(409)->assertJsonPath('code', 'agency_required');
    $this->postJson('/api/auth/select-agency', ['tenant_id' => $c['tenant']])->assertForbidden();
    $this->postJson('/api/auth/select-agency', ['tenant_id' => $b['tenant']])->assertOk()->assertJsonPath('current.role', 'designer');
});

it('FUN-04 tras 5 intentos fallidos responde «Demasiados intentos, espera 15 minutos»', function () {
    $email = 'fuerza-'.uniqid().'@ejemplo.test';
    foreach (range(1, 5) as $i) {
        $this->postJson('/api/auth/login', ['email' => $email, 'password' => 'x'])->assertStatus(422);
    }
    $this->postJson('/api/auth/login', ['email' => $email, 'password' => 'x'])->assertStatus(429)->assertJsonPath('message', 'Demasiados intentos, espera 15 minutos');
});

it('FUN-04 ingresar bien varias veces no bloquea la cuenta, y el aviso de intentos llega igual sin modo de depuración', function () {
    config(['app.debug' => false]);
    $email = agency()['users']['owner']->email;
    foreach (range(1, 7) as $i) {
        $this->postJson('/api/auth/login', ['email' => $email, 'password' => 'Clave-de-prueba-1'])->assertOk();
    }
    foreach (range(1, 5) as $i) {
        $this->postJson('/api/auth/login', ['email' => $email, 'password' => 'mala'])->assertStatus(422);
    }
    $this->postJson('/api/auth/login', ['email' => $email, 'password' => 'mala'])->assertStatus(429)->assertJsonPath('message', 'Demasiados intentos, espera 15 minutos');
});

it('FUN-01 la API responde en /api/health', function () {
    $this->getJson('/api/health')->assertOk()->assertJsonPath('status', 'ok');
});

// Cuentas demo ---------------------------------------------------------------------------------
it('las doce cuentas demo entran con la contraseña documentada y tienen el rol esperado', function (string $email, array $acc) {
    [$id, , $role, $staffRole] = $acc;
    $r = $this->postJson('/api/auth/login', ['email' => $email, 'password' => demoPassword()])->assertOk();
    expect($r->json('current.role'))->toBe($role)->and($r->json('staff.role'))->toBe($staffRole);
})->with(fn () => array_map(fn ($e, $a) => [$e, $a], array_keys(DemoSeeder::ACCOUNTS), DemoSeeder::ACCOUNTS));

it('guarda las contraseñas demo solo como huella, nunca en texto plano', function () {
    $rows = DB::connection('platform')->select("SELECT email, password_hash FROM users WHERE email LIKE '%@demo.plannio.test' AND password_hash IS NOT NULL");
    expect(count($rows))->toBeGreaterThanOrEqual(12);
    foreach ($rows as $r) {
        expect($r->password_hash)->toMatch('/^\$(2y|argon2id)\$/')->not->toContain(demoPassword())
            ->and(Hash::check(demoPassword(), $r->password_hash))->toBeTrue();
    }
    // Ninguna columna de texto de users contiene la contraseña.
    $plain = DB::connection('platform')->selectOne('SELECT count(*) AS n FROM users u WHERE to_jsonb(u)::text LIKE ?', ['%'.demoPassword().'%'])->n;
    expect((int) $plain)->toBe(0);
});

it('la base rechaza guardar una contraseña sin huella', function () {
    $u = agency()['users']['owner'];
    expect(fn () => DB::statement('SELECT auth_set_password(?, ?)', [$u->id, demoPassword()]))->toThrow(Illuminate\Database\QueryException::class);
});

it('el seeder demo se bloquea en producción y con la bandera apagada', function () {
    config(['plannio.demo.accounts_enabled' => false]);
    expect(fn () => DemoSeeder::guard())->toThrow(RuntimeException::class);
    config(['plannio.demo.accounts_enabled' => true]);
    app()->detectEnvironment(fn () => 'production');
    expect(fn () => DemoSeeder::guard())->toThrow(RuntimeException::class);
    app()->detectEnvironment(fn () => 'testing');
});

it('con las cuentas demo apagadas nadie entra con ellas', function () {
    config(['plannio.demo.accounts_enabled' => false]);
    $this->postJson('/api/auth/login', ['email' => 'admin@demo.plannio.test', 'password' => demoPassword()])
        ->assertStatus(422)->assertJsonPath('message', 'Correo o contraseña incorrectos');
});

it('TRA-BAS-05 el revisor existe sin contraseña y no entra con la contraseña compartida', function () {
    $r = DB::connection('platform')->selectOne("SELECT password_hash FROM users WHERE email = 'revisor@plannio.pe'");
    expect($r)->not->toBeNull()->and($r->password_hash)->toBeNull();
    $this->postJson('/api/auth/login', ['email' => 'revisor@plannio.pe', 'password' => demoPassword()])->assertStatus(422);
});

it('datos_prueba.sql sigue intacto: usuarios, roles y marcas originales', function () {
    $db = DB::connection('platform');
    $rows = $db->select('SELECT u.email, r.code FROM memberships m JOIN users u ON u.id = m.user_id JOIN roles r ON r.id = m.role_id WHERE m.tenant_id = ? ORDER BY u.email', [DemoSeeder::TENANT]);
    $map = array_column($rows, 'code', 'email');
    expect($map['admin@demo.plannio.test'])->toBe('owner')->and($map['trafficker@demo.plannio.test'])->toBe('analyst')
        ->and($map['disenador@demo.plannio.test'])->toBe('designer')->and($map['cliente@cafetunki.test'])->toBe('client_approver');
    expect((int) $db->selectOne('SELECT count(*) AS n FROM brands WHERE tenant_id = ?', [DemoSeeder::TENANT])->n)->toBe(5);
    expect((int) $db->selectOne("SELECT count(*) AS n FROM brand_members WHERE tenant_id = ? AND membership_id = 'd2000000-0000-0000-0000-000000000004'", [DemoSeeder::TENANT])->n)->toBe(1);
});

// ACC-02 ------------------------------------------------------------------------------------
it('ACC-02 con verificación en dos pasos pide el código y acepta uno de respaldo una sola vez', function () {
    $user = agency()['users']['owner'];
    $this->actingAs($user);
    $secret = $this->postJson('/api/mfa/setup')->assertOk()->json('secret');
    $totp = app(Totp::class);
    $this->postJson('/api/mfa/enable', ['code' => '000000'])->assertStatus(422);
    $codes = $this->postJson('/api/mfa/enable', ['code' => $totp->now($secret)])->assertOk()->json('recovery_codes');
    expect($codes)->toHaveCount(8);
    $this->postJson('/api/auth/logout')->assertOk();
    $this->app['auth']->forgetGuards();

    $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'Clave-de-prueba-1'])->assertOk()->assertJsonPath('mfa_required', true);
    $this->getJson('/api/me')->assertUnauthorized();                       // aún no hay sesión
    $this->postJson('/api/auth/mfa', ['code' => '123456'])->assertStatus(422);
    $this->postJson('/api/auth/mfa', ['code' => $codes[0]])->assertOk()->assertJsonPath('user.mfa_enabled', true);
    $this->postJson('/api/auth/logout');
    $this->app['auth']->forgetGuards();
    $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'Clave-de-prueba-1'])->assertOk();
    $this->postJson('/api/auth/mfa', ['code' => $codes[0]])->assertStatus(422); // el código de respaldo ya se usó
    // El secreto se guarda cifrado, no en claro.
    $raw = DB::connection('platform')->selectOne("SELECT encode(mfa_secret_enc, 'escape') AS s FROM users WHERE id = ?", [$user->id])->s;
    expect($raw)->not->toContain($secret);
});

// ACC-03 ------------------------------------------------------------------------------------
it('ACC-03 restablece la contraseña con un enlace de un solo uso y cierra las sesiones', function () {
    Mail::fake();
    $user = agency()['users']['admin'];
    $msg = 'Si el correo está registrado, te enviamos un enlace para restablecer la contraseña.';
    $this->postJson('/api/auth/forgot', ['email' => 'nadie-'.uniqid().'@ejemplo.test'])->assertOk()->assertJsonPath('message', $msg);
    $this->postJson('/api/auth/forgot', ['email' => $user->email])->assertOk()->assertJsonPath('message', $msg);
    $stored = DB::selectOne('SELECT token FROM password_reset_tokens WHERE email = ?', [$user->email])->token;
    expect(strlen($stored))->toBe(64);                                     // solo la huella sha256
    $this->postJson('/api/auth/reset', ['email' => $user->email, 'token' => str_repeat('a', 64), 'password' => 'Nueva-clave-2026', 'password_confirmation' => 'Nueva-clave-2026'])->assertStatus(422);

    $token = str_repeat('b', 64);
    DB::update('UPDATE password_reset_tokens SET token = ? WHERE email = ?', [hash('sha256', $token), $user->email]);
    $this->postJson('/api/auth/reset', ['email' => $user->email, 'token' => $token, 'password' => 'corta', 'password_confirmation' => 'corta'])->assertStatus(422);
    $this->postJson('/api/auth/reset', ['email' => $user->email, 'token' => $token, 'password' => 'Nueva-clave-2026', 'password_confirmation' => 'Nueva-clave-2026'])->assertOk();
    $this->postJson('/api/auth/reset', ['email' => $user->email, 'token' => $token, 'password' => 'Otra-clave-2026', 'password_confirmation' => 'Otra-clave-2026'])->assertStatus(422);
    $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'Nueva-clave-2026'])->assertOk();
});

// ACC-04 / ACC-05 -----------------------------------------------------------------------------
it('ACC-04 registra una agencia en prueba con su dueño y no revela correos ya registrados', function () {
    Mail::fake();
    $email = 'duena-'.uniqid().'@ejemplo.test';
    $body = ['agency' => 'Estudio Nuevo', 'name' => 'Dueña Nueva', 'email' => $email, 'password' => 'Clave-segura-2026', 'plan' => 'inicial', 'accept_terms' => true];
    $this->postJson('/api/auth/register', ['accept_terms' => false] + $body)->assertStatus(422);
    $this->postJson('/api/auth/register', $body)->assertCreated();
    $this->postJson('/api/auth/register', $body)->assertCreated();          // misma respuesta: no revela que ya existe
    expect((int) DB::connection('platform')->selectOne('SELECT count(*) AS n FROM users WHERE email = ?', [$email])->n)->toBe(1);
    $this->postJson('/api/auth/login', ['email' => $email, 'password' => 'Clave-segura-2026'])->assertOk()
        ->assertJsonPath('current.role', 'owner')->assertJsonPath('current.onboarding_step', 1);
    $this->getJson('/api/billing')->assertOk()->assertJsonPath('subscription.plan_code', 'inicial')->assertJsonPath('subscription.status', 'trialing');
});

it('ACC-05 una invitación da el rol y solo las marcas indicadas, y se usa una vez', function () {
    Mail::fake();
    $a = agency();
    $email = 'invitada-'.uniqid().'@ejemplo.test';
    $role = DB::connection('platform')->selectOne("SELECT id FROM roles WHERE tenant_id = ? AND code = 'client_approver'", [$a['tenant']])->id;
    $url = as_($a, 'admin')->postJson('/api/team/invitations', ['email' => $email, 'role_id' => $role, 'brand_ids' => [$a['brands'][1]]])->assertCreated()->json('accept_url');
    $token = basename($url);
    $this->app['auth']->forgetGuards();
    $this->flushSession();
    $this->getJson("/api/auth/invitations/$token")->assertOk()->assertJsonPath('email', $email)->assertJsonPath('user_exists', false);
    $this->postJson("/api/auth/invitations/$token/accept", ['name' => 'Invitada', 'password' => 'Clave-segura-2026', 'password_confirmation' => 'Clave-segura-2026'])->assertOk();
    $this->postJson("/api/auth/invitations/$token/accept", ['name' => 'Otra', 'password' => 'Clave-segura-2026', 'password_confirmation' => 'Clave-segura-2026'])->assertStatus(410);
    $this->postJson('/api/auth/login', ['email' => $email, 'password' => 'Clave-segura-2026'])->assertOk()->assertJsonPath('home', '/portal');
    $ids = array_column($this->getJson('/api/brands')->assertOk()->json('data'), 'id');
    expect($ids)->toBe([$a['brands'][1]]);
});

// ACC-06 ------------------------------------------------------------------------------------
it('ACC-06 lista las sesiones abiertas sin exponer su identificador y permite cerrarlas', function () {
    $user = agency()['users']['owner'];
    DB::insert('INSERT INTO sessions (id, user_id, ip_address, user_agent, payload, last_activity) VALUES (?, ?, ?, ?, ?, ?)', ['otra-'.uniqid(), $user->id, '10.0.0.9', 'Otro navegador', 'x', time() - 60]);
    $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'Clave-de-prueba-1'])->assertOk();
    $list = $this->getJson('/api/sessions')->assertOk()->json('data');
    $other = collect($list)->firstWhere('user_agent', 'Otro navegador');
    expect($other)->not->toBeNull()->and($other['id'])->toHaveLength(64)->not->toStartWith('otra-');
    $this->deleteJson('/api/sessions/'.$other['id'])->assertOk();
    expect((int) DB::selectOne("SELECT count(*) AS n FROM sessions WHERE user_id = ? AND id LIKE 'otra-%'", [$user->id])->n)->toBe(0);
});

it('registra los eventos de seguridad sin guardar el correo ni la contraseña', function () {
    $email = 'evento-'.uniqid().'@ejemplo.test';
    $this->postJson('/api/auth/login', ['email' => $email, 'password' => 'secreto-que-no-debe-guardarse']);
    $row = DB::connection('platform')->selectOne("SELECT * FROM security_events WHERE email_hash = ? AND event = 'login_failed'", [hash('sha256', $email)]);
    expect($row)->not->toBeNull()->and(json_encode($row))->not->toContain($email)->not->toContain('secreto-que-no-debe-guardarse');
    expect(fn () => DB::connection('platform')->update('UPDATE security_events SET event = \'login_ok\' WHERE id = ?', [$row->id]))->toThrow(Illuminate\Database\QueryException::class);
});

it('ACC-01 quien ya no pertenece a ninguna agencia llega a una pantalla que lo explica', function () {
    $a = agency();
    DB::connection('platform')->update("UPDATE memberships SET status = 'disabled' WHERE id = ?", [$a['memberships']['designer']]);
    as_($a, 'designer')->getJson('/api/me')->assertOk()->assertJsonPath('home', '/elegir-agencia')->assertJsonPath('agencies', []);
});

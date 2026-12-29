<?php

use App\Connections\Jobs\CheckTokenExpiryJob;
use App\Jobs\DispatchCrmOutboxJob;
use App\Publishing\Jobs\DispatchDuePublicationsJob;
use App\Publishing\Jobs\GenerateRecurringContentJob;
use App\Support\SecurityLog;
use App\Sync\Jobs\EvaluateAlertsJob;
use App\Sync\Jobs\SyncAllAccountsJob;
use App\Sync\Jobs\SyncAllInboxesJob;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Schedule::job(new DispatchDuePublicationsJob)->everyMinute()->withoutOverlapping();
Schedule::job(new GenerateRecurringContentJob)->hourly()->withoutOverlapping();
Schedule::job(new CheckTokenExpiryJob)->everySixHours()->withoutOverlapping();
Schedule::job(new DispatchCrmOutboxJob)->everyMinute()->withoutOverlapping();
Schedule::job(new SyncAllInboxesJob)->everyFifteenMinutes()->withoutOverlapping();
Schedule::job(new EvaluateAlertsJob)->hourly()->withoutOverlapping();
Schedule::job(new SyncAllAccountsJob)->everyFourHours()->withoutOverlapping();

// Restablece las contraseñas de las cuentas demo (solo huella). Bloqueado en producción.
Artisan::command('plannio:demo-reset', function () {
    DemoSeeder::guard();
    $hash = DemoSeeder::passwordHash();
    $db = DB::connection('platform');
    foreach (array_keys(DemoSeeder::ACCOUNTS) as $email) {
        $db->update('UPDATE users SET password_hash = ? WHERE lower(email) = ?', [$hash, $email]);
        $db->delete('DELETE FROM sessions WHERE user_id = (SELECT id FROM users WHERE lower(email) = ?)', [$email]);
    }
    SecurityLog::record('demo_password_reset', null, null, ['accounts' => count(DemoSeeder::ACCOUNTS)]);
    $this->info('Contraseñas demo restablecidas ('.count(DemoSeeder::ACCOUNTS).' cuentas). La contraseña es la de PLANNIO_DEMO_PASSWORD; no se muestra ni se guarda en claro.');
})->purpose('Restablece las contraseñas de las cuentas demo');

// Muestra las cuentas demo y su rol (nunca la contraseña).
Artisan::command('plannio:demo-accounts', function () {
    $this->table(['Correo', 'Rol de agencia', 'Rol de plataforma'], array_map(fn ($e, $a) => [$e, $a[2] ?? '—', $a[3] ?? '—'], array_keys(DemoSeeder::ACCOUNTS), DemoSeeder::ACCOUNTS));
})->purpose('Lista las cuentas demo');

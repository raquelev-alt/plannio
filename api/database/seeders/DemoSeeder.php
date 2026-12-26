<?php

namespace Database\Seeders;

use App\Http\Controllers\AuthController;
use App\Integrations\Data\OAuthTokens;
use App\Support\TenantContext;
use App\Support\TokenVault;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Agencia demo y cuentas de demostración. Idempotente: se puede ejecutar las veces que haga falta.
 *   php artisan db:seed            (o php artisan plannio:demo-reset para restablecer solo las contraseñas)
 *
 * SEGURIDAD
 *  - Solo corre con PLANNIO_DEMO_ACCOUNTS_ENABLED=true y APP_ENV local/testing/staging. En producción se bloquea.
 *  - La contraseña viene de PLANNIO_DEMO_PASSWORD (entorno) y se guarda SOLO como huella (Hash::make). No está en el código ni en SQL.
 *  - revisor@plannio.pe (TRA-BAS-05) se crea SIN contraseña: debe definirla por invitación o restablecimiento con su correo real.
 */
final class DemoSeeder extends Seeder
{
    public const TENANT = 'd0000000-0000-0000-0000-000000000001';

    /** correo => [id, nombre, rol de agencia|null, rol de plataforma|null, acceso a marcas] */
    public const ACCOUNTS = [
        'admin@demo.plannio.test' => ['d1000000-0000-0000-0000-000000000001', 'Administración Demo', 'owner', null, null],
        'administrador@demo.plannio.test' => ['d1000000-0000-0000-0000-000000000011', 'Andrea Administradora', 'admin', null, null],
        'analista@demo.plannio.test' => ['d1000000-0000-0000-0000-000000000012', 'Ana Analista', 'analyst', null, 'manage:all'],
        'disenador@demo.plannio.test' => ['d1000000-0000-0000-0000-000000000003', 'Diego Diseñador', 'designer', null, 'publish:all'],
        'cliente.lector@demo.plannio.test' => ['d1000000-0000-0000-0000-000000000014', 'Lucía (cliente, lectura)', 'client_viewer', null, 'view:cafe-tunki'],
        'cliente.aprobador@demo.plannio.test' => ['d1000000-0000-0000-0000-000000000015', 'Carlos (cliente, aprobador)', 'client_approver', null, 'approve:cafe-tunki'],
        'superadmin@demo.plannio.test' => ['d1000000-0000-0000-0000-000000000021', 'Sofía Superadministradora', null, 'super', null],
        'soporte@demo.plannio.test' => ['d1000000-0000-0000-0000-000000000022', 'Samuel Soporte', null, 'soporte', null],
        'finanzas@demo.plannio.test' => ['d1000000-0000-0000-0000-000000000023', 'Fiorella Finanzas', null, 'finanzas', null],
        'comercial@demo.plannio.test' => ['d1000000-0000-0000-0000-000000000024', 'Camila Comercial', null, 'comercial', null],
        'tecnico@demo.plannio.test' => ['d1000000-0000-0000-0000-000000000025', 'Tomás Técnico', null, 'tecnico', null],
        'auditor@demo.plannio.test' => ['d1000000-0000-0000-0000-000000000026', 'Aurora Auditora', null, 'auditor', null],
    ];

    public function run(): void
    {
        self::guard();
        $db = DB::connection('platform');

        if ($db->selectOne('SELECT 1 AS x FROM tenants WHERE id = ?', [self::TENANT]) === null) {
            $sql = (string) file_get_contents(rtrim((string) config('plannio.sql_path'), '/').'/datos_prueba.sql');
            $db->unprepared((string) preg_replace('/^\\\\.*$/m', '', $sql));   // quita metacomandos de psql
        }

        $hash = self::passwordHash();
        $db->transaction(function () use ($db, $hash) {
            $db->statement("SELECT set_config('app.tenant_id', ?, true)", [self::TENANT]);
            foreach (self::ACCOUNTS as $email => [$id, $name, $role, $staff, $brands]) {
                $db->statement('INSERT INTO users (id, email, name, password_hash, email_verified_at) VALUES (?,?,?,?, now())
                    ON CONFLICT (id) DO UPDATE SET password_hash = EXCLUDED.password_hash, email_verified_at = coalesce(users.email_verified_at, now())',
                    [$id, $email, $name, $hash]);
                if ($role !== null) {
                    $db->statement("INSERT INTO memberships (tenant_id, user_id, role_id, status, joined_at)
                        SELECT ?, ?, r.id, 'active', now() FROM roles r WHERE r.tenant_id = ? AND r.code = ?
                        ON CONFLICT (tenant_id, user_id) DO NOTHING", [self::TENANT, $id, self::TENANT, $role]);
                    if ($brands !== null) {
                        [$access, $which] = explode(':', $brands);
                        $db->statement('INSERT INTO brand_members (tenant_id, brand_id, membership_id, access, receives_reports)
                            SELECT b.tenant_id, b.id, m.id, ?, ? FROM brands b JOIN memberships m ON m.tenant_id = b.tenant_id AND m.user_id = ?
                            WHERE b.tenant_id = ? AND (? = \'all\' OR b.slug = ?) ON CONFLICT DO NOTHING',
                            [$access, in_array($access, ['view', 'approve'], true) ? 'true' : 'false', $id, self::TENANT, $which, $which]);
                    }
                }
                if ($staff !== null) {
                    $db->statement("INSERT INTO platform_staff (user_id, role, status) VALUES (?, ?, 'active') ON CONFLICT (user_id) DO NOTHING", [$id, $staff]);
                }
            }
            // TRA-BAS-05: usuario revisor, sin contraseña. Entra a la agencia demo cuando la empresa valide su buzón real.
            $db->statement("INSERT INTO users (id, email, name) VALUES ('d1000000-0000-0000-0000-000000000030', 'revisor@plannio.pe', 'Revisor de plataformas') ON CONFLICT (id) DO NOTHING");
            $db->statement("INSERT INTO memberships (tenant_id, user_id, role_id, status, joined_at)
                SELECT ?, 'd1000000-0000-0000-0000-000000000030', r.id, 'active', now() FROM roles r WHERE r.tenant_id = ? AND r.code = 'admin'
                ON CONFLICT (tenant_id, user_id) DO NOTHING", [self::TENANT, self::TENANT]);
        });

        $this->demoWork();
        $this->platformContent($db);
    }

    /** Credenciales de prueba cifradas y trabajo de ejemplo (publicaciones, aprobación pendiente, tareas, alertas). */
    private function demoWork(): void
    {
        $vault = app(TokenVault::class);
        TenantContext::run(self::TENANT, function () use ($vault) {
            $t = self::TENANT;
            foreach (DB::connection('platform')->select('SELECT sa.id FROM social_accounts sa WHERE sa.tenant_id = ? AND NOT EXISTS (SELECT 1 FROM account_credentials ac WHERE ac.social_account_id = sa.id)', [$t]) as $a) {
                $vault->store($a->id, $t, new OAuthTokens('fake-access-demo', 'fake-refresh-demo', new \DateTimeImmutable('+50 days'), ['fake']));
            }
        });
        $db = DB::connection('platform');
        $db->transaction(function () use ($db) {
            $t = self::TENANT;
            $db->statement("SELECT set_config('app.tenant_id', ?, true)", [$t]);
            if ($db->selectOne("SELECT 1 AS x FROM content_items WHERE tenant_id = ? AND title = 'Brunch del sábado'", [$t]) !== null) {
                return;
            }
            $designer = $db->selectOne("SELECT id FROM memberships WHERE tenant_id = ? AND user_id = 'd1000000-0000-0000-0000-000000000003'", [$t])->id;
            $brand = 'd4000000-0000-0000-0000-000000000001';
            $acc = fn (string $p) => $db->selectOne('SELECT id FROM social_accounts WHERE tenant_id = ? AND brand_id = ? AND platform_code = ?', [$t, $brand, $p])->id;
            $items = [
                ['Brunch del sábado', 'Este sábado, brunch con café de especialidad en nuestros tres locales. Reserva tu mesa.', 'pending_approval', '+3 days 10:00'],
                ['Espresso de origen Quillabamba', 'Conoce el nuevo espresso de origen Quillabamba: notas de cacao y panela.', 'scheduled', '+1 day 18:00'],
                ['5 cafeterías para trabajar', 'Cinco rincones para trabajar con buen café y buen wifi.', 'draft', '+5 days 17:30'],
            ];
            foreach ($items as [$title, $text, $status, $when]) {
                $id = $db->selectOne('INSERT INTO content_items (tenant_id, brand_id, title, base_text, status, approval_required, created_by) VALUES (?,?,?,?,?,?,?) RETURNING id',
                    [$t, $brand, $title, $text, $status, $status === 'pending_approval' ? 'true' : 'false', $designer])->id;
                foreach (['instagram' => 'feed', 'facebook' => 'feed'] as $p => $f) {
                    $db->insert('INSERT INTO content_variants (tenant_id, content_item_id, social_account_id, platform_code, format, scheduled_at, status) VALUES (?,?,?,?,?, ?::timestamptz, ?)',
                        [$t, $id, $acc($p), $p, $f, (new \DateTimeImmutable($when, new \DateTimeZone('America/Lima')))->format(DATE_ATOM), $status === 'scheduled' ? 'scheduled' : 'draft']);
                }
                if ($status === 'pending_approval') {
                    $db->insert('INSERT INTO approval_requests (tenant_id, content_item_id, requested_by) VALUES (?,?,?)', [$t, $id, $designer]);
                }
            }
            $db->insert("INSERT INTO tasks (tenant_id, brand_id, title, status, assignee_id, due_on, position, created_by) VALUES
                (?, ?, 'Preparar parrilla de la próxima semana', 'todo', ?, current_date + 2, 1, ?),
                (?, ?, 'Editar reel del espresso', 'doing', ?, current_date + 1, 1, ?),
                (?, NULL, 'Revisar accesos por vencer', 'review', NULL, current_date + 4, 1, ?)",
                [$t, $brand, $designer, $designer, $t, $brand, $designer, $designer, $t, $designer]);
            $db->insert("INSERT INTO alerts (tenant_id, brand_id, kind, severity, title, detail) VALUES
                (?, 'd4000000-0000-0000-0000-000000000002', 'connection_expiring', 'warning', 'La conexión de Google Business vence en 5 días', 'El cliente debe volver a autorizar el acceso'),
                (?, ?, 'post_outperform', 'positive', 'Un reel superó 3 veces el alcance promedio', 'Candidato para promocionar')", [$t, $t, $brand]);
        });
    }

    /** Contenido de plataforma para la demo: preguntas frecuentes, borradores legales del prototipo y un asesor para la agenda. */
    private function platformContent(\Illuminate\Database\ConnectionInterface $db): void
    {
        $data = json_decode((string) file_get_contents(__DIR__.'/contenido_prototipo.json'), true);
        $super = 'd1000000-0000-0000-0000-000000000021';
        if ($db->selectOne("SELECT 1 AS x FROM site_content WHERE key = 'faq'") === null) {
            $json = json_encode($data['faq'], JSON_UNESCAPED_UNICODE);
            $db->insert("INSERT INTO site_content (key, value, published_by) VALUES ('faq', ?::jsonb, ?)", [$json, $super]);
            $db->insert("INSERT INTO site_content_versions (key, version, value, published_by) VALUES ('faq', 1, ?::jsonb, ?)", [$json, $super]);
        }
        // Textos legales: son los BORRADORES del prototipo, publicados como versión 0.1 solo para la demo. Requieren revisión de un abogado.
        foreach ($data['legal'] as $key => $doc) {
            $db->statement("INSERT INTO legal_documents (doc_key, version, title, sections, status, effective_from, note, author_id)
                VALUES (?, '0.1', ?, ?::jsonb, 'published', current_date, 'BORRADOR del prototipo v16. Pendiente de revisión legal.', ?) ON CONFLICT DO NOTHING",
                [$key, $doc['title'], json_encode($doc['sections'], JSON_UNESCAPED_UNICODE), $super]);
        }
        $db->statement("INSERT INTO advisors (user_id, color) VALUES ('d1000000-0000-0000-0000-000000000024', '#3B5BFD') ON CONFLICT (user_id) DO NOTHING");
    }

    public static function guard(): void
    {
        if (app()->environment('production') || ! AuthController::demoEnabled()) {
            throw new \RuntimeException('Las cuentas demo solo se cargan con PLANNIO_DEMO_ACCOUNTS_ENABLED=true y APP_ENV local, testing o staging. Nunca en producción.');
        }
    }

    public static function passwordHash(): string
    {
        $plain = (string) config('plannio.demo.password');
        if (strlen($plain) < 8) {
            throw new \RuntimeException('Define PLANNIO_DEMO_PASSWORD (mínimo 8 caracteres) en el entorno.');
        }

        return Hash::make($plain);
    }
}

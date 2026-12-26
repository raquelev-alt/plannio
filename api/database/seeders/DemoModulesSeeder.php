<?php

namespace Database\Seeders;

use App\Support\TenantContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Datos de ejemplo de la bandeja (INB-02) y diseños para la biblioteca (MED-02). Personas y mensajes inventados.
 * Solo agrega: no cambia ni borra lo que ya existe. Idempotente: si la primera conversación de ejemplo ya está, no hace nada.
 */
final class DemoModulesSeeder extends Seeder
{
    /** marca, red, tipo, contacto, estado, hace cuántas horas, estrellas, mensajes ('<' recibido, '>' enviado) */
    private const THREADS = [
        [1, 'instagram', 'comment', 'Rosa Medina', 'open', 1, null, ['<¿El brunch del sábado es con reserva o por orden de llegada?']],
        [1, 'facebook', 'direct_message', 'Jorge Paredes', 'open', 3, null, ['<Hola, quiero pedir 20 cafés para una reunión el martes en San Isidro.', '>Hola, Jorge. ¡Claro! ¿A qué hora los necesitas?', '<A las 8:30 de la mañana. ¿Emiten factura?']],
        [1, 'google_business', 'review', 'Lucía Campos', 'open', 20, 4, ['<Muy buen café y atención amable. Los fines de semana se llena y la espera es larga.']],
        [2, 'instagram', 'direct_message', 'Mónica Salas', 'open', 5, null, ['<Buenas tardes, ¿la limpieza dental incluye evaluación?']],
        [2, 'google_business', 'review', 'Raúl Benites', 'pending', 28, 5, ['<Me explicaron todo el tratamiento antes de empezar. Recomendados.', '>Gracias, Raúl. Nos alegra que te hayas sentido en confianza.']],
        [3, 'facebook', 'comment', 'César Huamán', 'open', 7, null, ['<¿Tienen brocas para concreto de 1/2 pulgada en el local de Ate?']],
        [3, 'facebook', 'direct_message', 'Elena Quispe', 'closed', 50, null, ['<¿A qué hora cierran los domingos?', '>Hola, Elena. Los domingos atendemos hasta la 1:00 p. m.', '<Perfecto, gracias.']],
        [4, 'instagram', 'comment', 'Andrea Lozano', 'pending', 9, null, ['<¿Desde qué precio están los departamentos de dos dormitorios?', '>Hola, Andrea. Te enviamos la información por mensaje directo.']],
        [5, 'instagram', 'direct_message', 'Kevin Rojas', 'open', 2, null, ['<¿El simulacro gratuito es presencial o virtual?']],
    ];

    /** Diseños ilustrados propios: archivo => marca, nombre */
    private const ART = ['brunch' => [1, 'Brunch del sábado'], 'cafe' => [1, 'Café de Quillabamba'], 'verano' => [1, 'Verano 2x1'], 'dental' => [2, 'Sonríe sin miedo'], 'obra' => [3, 'Repara en casa'], 'depa' => [4, 'Vive frente al parque'], 'curso' => [5, 'Simulacro gratis']];

    public function run(): void
    {
        DemoSeeder::guard();
        TenantContext::run(DemoSeeder::TENANT, function () {
            if (DB::selectOne("SELECT 1 AS x FROM inbox_threads WHERE external_thread_id = 'demo-inbox-0'") !== null) {
                return;
            }
            $t = DemoSeeder::TENANT;
            $by = DB::selectOne("SELECT id FROM memberships WHERE user_id = 'd1000000-0000-0000-0000-000000000003'")->id;
            foreach (self::THREADS as $i => [$n, $net, $kind, $name, $status, $hours, $stars, $messages]) {
                $brand = 'd4000000-0000-0000-0000-00000000000'.$n;
                $account = DB::selectOne('SELECT id FROM social_accounts WHERE brand_id = ? AND platform_code = ? ORDER BY connected_at LIMIT 1', [$brand, $net]);
                if ($account === null) {
                    continue;
                }
                $last = now()->subHours($hours);
                $id = DB::selectOne('INSERT INTO inbox_threads (tenant_id, brand_id, social_account_id, kind, external_thread_id, contact_name, status, last_message_at, created_at) VALUES (?,?,?,?,?,?,?,?::timestamptz,?::timestamptz) RETURNING id',
                    [$t, $brand, $account->id, $kind, 'demo-inbox-'.$i, $name, $status, $last->toAtomString(), $last->toAtomString()])->id;
                foreach ($messages as $k => $m) {
                    $out = $m[0] === '>';
                    DB::insert('INSERT INTO inbox_messages (tenant_id, thread_id, direction, body, sent_by, created_at) VALUES (?,?,?,?,?,?::timestamptz)',
                        [$t, $id, $out ? 'out' : 'in', substr($m, 1), $out ? $by : null, $last->copy()->subMinutes((count($messages) - 1 - $k) * 12)->toAtomString()]);
                }
                if ($stars !== null) {
                    DB::insert('INSERT INTO gbp_reviews (tenant_id, social_account_id, external_review_id, rating, comment, reviewer_name, reviewed_at) VALUES (?,?,?,?,?,?,?::timestamptz)',
                        [$t, $account->id, 'demo-inbox-'.$i, $stars, substr($messages[0], 1), $name, $last->toAtomString()]);
                }
            }
            foreach (self::ART as $file => [$n, $name]) {
                $this->media(__DIR__."/demo/biblioteca/$file.webp", 'd4000000-0000-0000-0000-00000000000'.$n, $name, $by);
            }
        });
    }

    private function media(string $file, string $brand, string $name, string $by): void
    {
        $t = DemoSeeder::TENANT;
        $disk = (string) config('filesystems.default');
        $path = "agencias/$t/marcas/$brand/".Str::uuid().'.webp';
        $bytes = (string) file_get_contents($file);
        Storage::disk($disk)->put($path, $bytes);
        $id = DB::selectOne("INSERT INTO files (tenant_id, disk, path, original_name, mime_type, size_bytes, checksum_sha256, source, uploaded_by) VALUES (?,?,?,?,'image/webp',?,?,'generated',?) RETURNING id",
            [$t, $disk, $path, $name.'.webp', strlen($bytes), hash('sha256', $bytes), $by])->id;
        DB::insert("INSERT INTO media_assets (tenant_id, brand_id, file_id, source, name, kind, width, height, created_by) VALUES (?,?,?,'upload',?,'image',560,560,?)", [$t, $brand, $id, 'DEMO '.$name, $by]);
    }
}

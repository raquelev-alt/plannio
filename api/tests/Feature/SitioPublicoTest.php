<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

it('WEB-11 el sitio publica los tres planes con los precios definidos y sin datos internos', function () {
    $r = $this->getJson('/api/public/site')->assertOk();
    $plans = collect($r->json('plans'))->keyBy('code');
    expect((float) $plans['inicial']['price_monthly'])->toBe(99.0)->and((float) $plans['agencia']['price_monthly'])->toBe(299.0)->and((float) $plans['pro']['price_monthly'])->toBe(599.0)
        ->and($plans['inicial']['included_brands'])->toBe(3)->and($plans['agencia']['included_brands'])->toBe(10)->and($plans['pro']['included_brands'])->toBe(25)
        ->and($plans['pro']['max_users'])->toBeNull()->and((float) $plans['agencia']['extra_brand_price'])->toBe(20.0);
    expect($r->json('company.legal_name'))->toBe('GRUPO DE SOLUCIONES CREATIVAS');
    // Sin testimonios ni casos autorizados, el sitio no muestra ninguno.
    expect($r->json('success_cases'))->toBe([])->and($r->json('content.testimonials'))->toBeNull();
});

it('WEB-05 una solicitud guarda el consentimiento y deja un evento para el CRM (sin seguimiento en Plannio)', function () {
    $email = 'interesada-'.uniqid().'@agencia.test';
    $body = ['kind' => 'demo', 'name' => 'Rosa Quispe', 'company' => 'Agencia Quispe', 'email' => $email, 'brands_range' => '4-10', 'privacy' => true, 'marketing_opt_in' => true, 'utm_source' => 'google'];
    $this->postJson('/api/public/leads', ['privacy' => false] + $body)->assertStatus(422)->assertJsonPath('errors.privacy.0', 'Debes aceptar la política de privacidad.');
    $this->postJson('/api/public/leads', $body + ['website' => 'http://spam.test'])->assertStatus(422);   // campo trampa
    $code = $this->postJson('/api/public/leads', $body)->assertCreated()->json('code');
    expect($code)->toMatch('/^L-\d{4,}$/');
    $db = DB::connection('platform');
    expect((int) $db->selectOne('SELECT count(*) AS n FROM consent_log WHERE subject_email = ?', [$email])->n)->toBe(2);
    $ev = $db->selectOne("SELECT event, event_id, status, payload FROM crm_outbox WHERE payload->>'codigo' = ? AND event = 'lead.creado'", [$code]);
    expect($ev->status)->toBe('pending')->and($ev->event_id)->toMatch('/^[0-9a-f-]{36}$/');
    // La tabla de solicitudes no tiene estados de seguimiento comercial: solo el estado del envío al CRM.
    $cols = array_column($db->select("SELECT column_name FROM information_schema.columns WHERE table_name = 'leads'"), 'column_name');
    expect($cols)->toContain('crm_status')->not->toContain('stage')->not->toContain('pipeline_status');
    // La conexión de la API de agencia no puede leer solicitudes.
    expect(fn () => DB::select('SELECT 1 FROM leads'))->toThrow(Illuminate\Database\QueryException::class);
});

it('WEB-15 el Libro de Reclamaciones asigna correlativo por año sin saltos y exige datos del tutor si es menor', function () {
    $a = $this->postJson('/api/public/complaints', complaintBody())->assertCreated();
    $b = $this->postJson('/api/public/complaints', complaintBody(['kind' => 'queja']))->assertCreated();
    [$ya, $na] = explode('-', $a->json('number'));
    [$yb, $nb] = explode('-', $b->json('number'));
    expect($ya)->toBe(date('Y'))->and((int) $nb)->toBe((int) $na + 1)->and(strlen($na))->toBe(6);
    expect(strtotime($a->json('due_on')))->toBeGreaterThan(strtotime('+19 days'));   // 15 días hábiles
    $this->postJson('/api/public/complaints', complaintBody(['is_minor' => true]))->assertStatus(422)->assertJsonPath('errors.guardian_name.0', 'Indica los datos del padre, madre o tutor.');
    $this->postJson('/api/public/complaints', complaintBody(['confirm' => false]))->assertStatus(422);
});

it('MKT-02 la agenda ofrece horarios reales y no permite reservar dos veces el mismo', function () {
    $db = DB::connection('platform');
    $db->update("UPDATE advisors SET is_active = (user_id = 'd1000000-0000-0000-0000-000000000024')");
    $slots = $this->getJson('/api/public/demo-slots')->assertOk()->json('data');
    expect($slots)->not->toBeEmpty();
    foreach (array_slice($slots, 0, 30) as $s) {
        $lima = (new DateTimeImmutable($s['start']))->setTimezone(new DateTimeZone('America/Lima'));
        expect((int) $lima->format('N'))->toBeLessThan(6)->and((int) $lima->format('G'))->toBeGreaterThanOrEqual(9)->and((int) $lima->format('G'))->toBeLessThan(18);
        expect(strtotime($s['start']))->toBeGreaterThan(time() + 2 * 3600 - 60);
    }
    $slot = $slots[intdiv(count($slots), 2)]['start'];
    $body = ['start' => $slot, 'name' => 'Luis Ramos', 'email' => 'luis-'.uniqid().'@agencia.test', 'privacy' => true];
    $r = $this->postJson('/api/public/demo-bookings', $body)->assertCreated();
    expect($r->json('code'))->toMatch('/^PLN-\d{4,}$/')->and($r->json('meeting_url'))->toBeNull();
    $this->postJson('/api/public/demo-bookings', ['email' => 'otra-'.uniqid().'@agencia.test'] + $body)->assertStatus(422)->assertJsonPath('message', 'Ese horario ya no está disponible. Elige otro.');
    expect(array_column($this->getJson('/api/public/demo-slots')->json('data'), 'start'))->not->toContain($slot);
    expect($db->selectOne("SELECT 1 AS x FROM crm_outbox WHERE event = 'demo.agendada' AND payload->>'codigo' = ?", [$r->json('code')]))->not->toBeNull();
    $db->update("UPDATE demo_bookings SET status = 'cancelled' WHERE code = ?", [$r->json('code')]);
});

it('CMS-12 el chatbot solo responde con contenido aprobado y no inventa', function () {
    $r = $this->postJson('/api/public/chat', ['message' => '¿Cuánto cuesta el plan?'])->assertOk();
    expect($r->json('answer'))->toContain('S/ 99')->toContain('S/ 299')->toContain('S/ 599')->and($r->json('source'))->toBe('Planes publicados');
    $faq = $this->postJson('/api/public/chat', ['message' => '¿Puedo cancelar cuando quiera?'])->assertOk();
    expect($faq->json('source'))->toStartWith('Preguntas frecuentes')->and($faq->json('handoff'))->toBeFalse();
    $this->postJson('/api/public/chat', ['message' => '¿Tienen integración con Snapchat y WeChat?'])->assertOk()->assertJsonPath('source', null)->assertJsonPath('handoff', true);
});

it('MKT-06 el boletín usa doble confirmación y guarda la prueba del consentimiento', function () {
    Mail::fake();
    $email = 'boletin-'.uniqid().'@ejemplo.test';
    $this->postJson('/api/public/subscribe', ['email' => $email])->assertStatus(422);
    $this->postJson('/api/public/subscribe', ['email' => $email, 'consent' => true])->assertCreated();
    $db = DB::connection('platform');
    $sub = $db->selectOne('SELECT id, status FROM subscribers WHERE email = ?', [$email]);
    expect($sub->status)->toBe('pending');
    $this->postJson('/api/public/subscribe/confirm', ['id' => $sub->id, 's' => 'firma-falsa'])->assertStatus(422);
    $sig = hash_hmac('sha256', 'sub|'.$sub->id, config('app.key'));
    $this->postJson('/api/public/subscribe/confirm', ['id' => $sub->id, 's' => $sig])->assertOk();
    expect($db->selectOne('SELECT status FROM subscribers WHERE id = ?', [$sub->id])->status)->toBe('active');
    $this->postJson('/api/public/unsubscribe', ['id' => $sub->id, 's' => $sig])->assertOk();
    expect($db->select('SELECT granted FROM consent_log WHERE subject_email = ? ORDER BY id', [$email]))->toHaveCount(2);
});

it('WEB-13/14 documentos legales versionados (borradores marcados) y consentimiento de cookies', function () {
    $doc = $this->getJson('/api/public/legal/privacidad')->assertOk();
    expect($doc->json('version'))->toBe('0.1')->and($doc->json('sections'))->not->toBeEmpty();
    $this->getJson('/api/public/legal/no-existe')->assertNotFound();
    // Una versión publicada queda congelada: cambiarla exige una versión nueva.
    expect(fn () => DB::connection('platform')->update("UPDATE legal_documents SET title = 'x' WHERE doc_key = 'privacidad' AND version = '0.1'"))->toThrow(Illuminate\Database\QueryException::class);
    $this->postJson('/api/public/cookies', ['anon_id' => (string) Illuminate\Support\Str::uuid(), 'categories' => ['measurement'], 'policy_version' => '0.1'])->assertCreated();
    $this->postJson('/api/public/cookies', ['anon_id' => 'x', 'categories' => ['otra'], 'policy_version' => '0.1'])->assertStatus(422);
});

it('CMS-02 una página con bloques solo es pública cuando está publicada', function () {
    $slug = 'pagina-'.strtolower(Illuminate\Support\Str::random(8));
    $body = ['slug' => $slug, 'title' => 'Para agencias', 'status' => 'draft', 'blocks' => [['block_type' => 'hero', 'data' => ['titulo' => 'Hola']], ['block_type' => 'cta', 'data' => ['texto' => 'Agenda']]]];
    $id = staff('comercial')->postJson('/api/console/pages', $body)->assertCreated()->json('id');
    app('auth')->forgetGuards();
    $this->getJson("/api/public/pages/$slug")->assertNotFound();
    staff('comercial')->putJson("/api/console/pages/$id", ['status' => 'published'] + $body)->assertOk();
    app('auth')->forgetGuards();
    $this->getJson("/api/public/pages/$slug")->assertOk()->assertJsonPath('blocks.0.block_type', 'hero')->assertJsonCount(2, 'blocks');
    staff('comercial')->postJson('/api/console/pages', ['blocks' => [['block_type' => 'script', 'data' => []]]] + $body)->assertStatus(422);
});

it('las respuestas llevan cabeceras de seguridad, CORS restringido y la marca de modo DEMO', function () {
    $r = $this->getJson('/api/public/site');
    $r->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('X-Frame-Options', 'DENY')->assertHeader('X-Plannio-Demo', '1');
    $ok = $this->withHeader('Origin', 'http://localhost:3000')->getJson('/api/public/site');
    expect($ok->headers->get('Access-Control-Allow-Origin'))->toBe('http://localhost:3000');
    $bad = $this->withHeader('Origin', 'https://sitio-ajeno.test')->getJson('/api/public/site');
    expect($bad->headers->get('Access-Control-Allow-Origin'))->not->toBe('https://sitio-ajeno.test')->not->toBe('*');   // nunca refleja un origen ajeno
    // Un error interno no filtra SQL ni rutas del servidor.
    config(['app.debug' => false]);
    $err = $this->getJson('/api/public/pages/'.str_repeat('a', 5).'/%00');
    expect(json_encode($err->json()))->not->toContain('SQLSTATE')->not->toContain('/home/');
});

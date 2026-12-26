<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;

/*
 | PLA-01 · Seis roles de plataforma con permisos distintos, validados en la API de la consola.
 | Orden de columnas: super, soporte, finanzas, comercial, tecnico, auditor.
 */
const STAFF = ['super', 'soporte', 'finanzas', 'comercial', 'tecnico', 'auditor'];

dataset('consola', [
    'ver agencias' => ['GET', '/api/console/agencies', [], [200, 200, 200, 200, 403, 200]],
    'ver planes' => ['GET', '/api/console/plans', [], [200, 403, 200, 200, 403, 200]],
    'editar plan' => ['PUT', '/api/console/plans/no-existe', ['price_monthly' => 1, 'included_brands' => 1, 'extra_brand_price' => 1, 'is_visible' => true, 'applies_to' => 'new_only'], [404, 403, 403, 404, 403, 403]],
    'ver cupones' => ['GET', '/api/console/coupons', [], [200, 403, 200, 200, 403, 200]],
    'crear cupón' => ['POST', '/api/console/coupons', [], [422, 403, 422, 422, 403, 403]],
    'ver solicitudes' => ['GET', '/api/console/leads', [], [200, 200, 403, 200, 403, 200]],
    'ver reclamaciones' => ['GET', '/api/console/complaints', [], [200, 200, 403, 403, 403, 200]],
    'responder reclamación' => ['POST', '/api/console/complaints/00000000-0000-0000-0000-000000000000/answer', ['response' => 'Respuesta de al menos veinte caracteres.'], [404, 404, 403, 403, 403, 403]],
    'ver equipo de plataforma' => ['GET', '/api/console/team', [], [200, 403, 403, 403, 403, 200]],
    'invitar al equipo' => ['POST', '/api/console/team', [], [422, 403, 403, 403, 403, 403]],
    'ver integraciones' => ['GET', '/api/console/integrations', [], [200, 403, 403, 403, 200, 200]],
    'editar integración' => ['PUT', '/api/console/integrations/no-existe', ['is_enabled' => false, 'environment' => 'test', 'use_fake_connector' => true, 'access_status' => 'testing'], [404, 403, 403, 403, 404, 403]],
    'ver contenido del sitio' => ['GET', '/api/console/site', [], [200, 403, 403, 200, 403, 200]],
    'publicar contenido del sitio' => ['PUT', '/api/console/site/content/no-existe', ['value' => 'x'], [404, 403, 403, 404, 403, 403]],
    'ver agenda' => ['GET', '/api/console/agenda', [], [200, 200, 403, 200, 403, 200]],
    'ver conexión con el CRM' => ['GET', '/api/console/crm', [], [200, 403, 403, 403, 200, 200]],
    'suspender agencia' => ['POST', '/api/console/agencies/00000000-0000-0000-0000-000000000000/status', ['action' => 'reactivate'], [404, 403, 404, 403, 403, 403]],
    'métricas del sitio' => ['GET', '/api/console/site-metrics', [], [200, 403, 200, 200, 403, 200]],
    'auditoría de la consola' => ['GET', '/api/console/audit', [], [200, 403, 403, 403, 403, 200]],
]);

it('aplica la matriz de permisos de la consola por rol', function (string $method, string $path, array $body, array $expected) {
    foreach (STAFF as $i => $role) {
        expect(staff($role)->json($method, $path, $body)->status())->toBe($expected[$i], "$role → $method $path");
    }
})->with('consola');

it('los seis roles de plataforma obtienen resultados distintos entre sí', function () {
    $rows = [[200, 200, 200, 200, 403, 200], [200, 403, 200, 200, 403, 200], [404, 403, 403, 404, 403, 403], [200, 200, 403, 403, 403, 200], [200, 403, 403, 403, 200, 200], [404, 403, 404, 403, 403, 403]];
    $sig = array_map(fn ($i) => implode(',', array_column($rows, $i)), array_keys(STAFF));
    expect(array_unique($sig))->toHaveCount(6);
});

it('PLA-01 «Debe quedar al menos un Superadministrador»', function () {
    $db = DB::connection('platform');
    $others = $db->select("SELECT user_id FROM platform_staff WHERE role = 'super' AND status = 'active' AND user_id <> 'd1000000-0000-0000-0000-000000000021'");
    foreach ($others as $o) {
        $db->update("UPDATE platform_staff SET role = 'auditor' WHERE user_id = ?", [$o->user_id]);
    }
    staff('super')->putJson('/api/console/team/d1000000-0000-0000-0000-000000000021', ['role' => 'soporte', 'status' => 'active'])
        ->assertStatus(422)->assertJsonPath('message', 'Debe quedar al menos un Superadministrador');
    staff('super')->putJson('/api/console/team/d1000000-0000-0000-0000-000000000021', ['role' => 'super', 'status' => 'disabled'])->assertStatus(422);
});

it('PLA-01 «Dado el rol Soporte, cuando llamo a la API de planes, entonces recibo 403»', function () {
    staff('soporte')->getJson('/api/console/plans')->assertForbidden();
});

it('el auditor lee todo y no puede cambiar nada', function () {
    $writes = [['PUT', '/api/console/plans/inicial'], ['POST', '/api/console/coupons'], ['PUT', '/api/console/integrations/facebook'], ['PUT', '/api/console/site/company'],
        ['POST', '/api/console/pages'], ['POST', '/api/console/legal'], ['PUT', '/api/console/crm'], ['POST', '/api/console/team']];
    foreach ($writes as [$m, $p]) {
        expect(staff('auditor')->json($m, $p, [])->status())->toBe(403, "$m $p");
    }
});

it('el personal de una agencia no entra a la consola, y el de la plataforma no entra a datos de agencias', function () {
    $a = agency();
    as_($a, 'owner')->getJson('/api/console/agencies')->assertForbidden();
    as_($a, 'owner')->getJson('/api/console/plans')->assertForbidden();
    // El superadministrador no es miembro de ninguna agencia: la API de agencia le exige elegir una y no puede forzarla.
    staff('super')->getJson('/api/brands')->assertStatus(409);
    staff('super')->withSession(['tenant_id' => $a['tenant']])->getJson('/api/brands')->assertForbidden();
    staff('super')->postJson('/api/auth/select-agency', ['tenant_id' => $a['tenant']])->assertForbidden();
    // La consola solo ve datos agregados de la agencia.
    $row = collect(staff('soporte')->getJson('/api/console/agencies')->json('data'))->firstWhere('id', $a['tenant']);
    expect(array_keys($row))->toEqualCanonicalizing(['id', 'name', 'slug', 'status', 'created_at', 'plan_code', 'subscription_status', 'period_end', 'brands', 'users']);
});

it('el personal real (no demo) necesita verificación en dos pasos para entrar a la consola', function () {
    $db = DB::connection('platform');
    $id = $db->selectOne('INSERT INTO users (email, name, password_hash) VALUES (?, ?, ?) RETURNING id', ['personal-'.uniqid().'@plannio-real.test', 'Personal real', Hash::make('Clave-segura-2026')])->id;
    $db->insert("INSERT INTO platform_staff (user_id, role, status) VALUES (?, 'soporte', 'active')", [$id]);
    $this->actingAs(App\Models\User::query()->findOrFail($id))->getJson('/api/console/agencies')->assertForbidden()->assertJsonPath('code', 'mfa_setup_required');
});

it('OPE-02 suspender exige motivo, bloquea a la agencia y queda en la auditoría de la consola', function () {
    $a = agency();
    staff('finanzas')->postJson("/api/console/agencies/{$a['tenant']}/status", ['action' => 'suspend'])->assertStatus(422);
    staff('finanzas')->postJson("/api/console/agencies/{$a['tenant']}/status", ['action' => 'suspend', 'reason' => 'Pago vencido hace 30 días'])->assertOk()->assertJsonPath('status', 'suspended');
    as_($a, 'owner')->getJson('/api/brands')->assertForbidden()->assertJsonPath('code', 'agency_suspended');
    staff('finanzas')->postJson("/api/console/agencies/{$a['tenant']}/status", ['action' => 'reactivate'])->assertOk();
    as_($a, 'owner')->getJson('/api/brands')->assertOk();
    $audit = staff('auditor')->getJson('/api/console/audit')->assertOk()->json('data');
    expect(collect($audit)->where('subject_id', $a['tenant'])->pluck('action')->all())->toContain('agency.suspend', 'agency.reactivate');
});

it('PLA-02 cambiar un precio deja historial y los planes mantienen los valores definidos', function () {
    $plans = collect(staff('finanzas')->getJson('/api/console/plans')->json('data'))->keyBy('code');
    expect([(float) $plans['inicial']['price_monthly'], $plans['inicial']['included_brands'], $plans['inicial']['max_users']])->toBe([99.0, 3, 2])
        ->and([(float) $plans['agencia']['price_monthly'], $plans['agencia']['included_brands'], $plans['agencia']['max_users']])->toBe([299.0, 10, 5])
        ->and([(float) $plans['pro']['price_monthly'], $plans['pro']['included_brands'], $plans['pro']['max_users']])->toBe([599.0, 25, null])
        ->and((float) $plans['pro']['extra_brand_price'])->toBe(20.0)->and($plans['pro']['includes_white_label'])->toBeTrue();
    $body = ['price_monthly' => 109, 'included_brands' => 3, 'extra_brand_price' => 20, 'max_users' => 2, 'is_visible' => true, 'applies_to' => 'new_only'];
    staff('comercial')->putJson('/api/console/plans/inicial', $body)->assertOk();
    $h = staff('comercial')->getJson('/api/console/plans')->json('history.0');
    expect($h['plan_code'])->toBe('inicial')->and($h['field'])->toBe('price_monthly')->and((float) $h['new_value'])->toBe(109.0);
    staff('comercial')->putJson('/api/console/plans/inicial', ['price_monthly' => 99] + $body)->assertOk();   // se restaura el precio definido
});

it('OPE-03 las integraciones nunca devuelven secretos y no pasan a real sin trámite aprobado', function () {
    $base = ['client_id' => 'id-de-prueba', 'client_secret' => 'secreto-super-privado', 'is_enabled' => true, 'environment' => 'test', 'use_fake_connector' => true, 'access_status' => 'in_review'];
    staff('tecnico')->putJson('/api/console/integrations/linkedin', $base)->assertOk();
    $list = staff('tecnico')->getJson('/api/console/integrations')->assertOk();
    $li = collect($list->json('data'))->firstWhere('platform_code', 'linkedin');
    expect($li['has_secret'])->toBeTrue()->and(json_encode($list->json()))->not->toContain('secreto-super-privado')->not->toContain('client_secret_enc');
    $raw = DB::connection('platform')->selectOne("SELECT encode(client_secret_enc, 'escape') AS s FROM platform_integrations WHERE platform_code = 'linkedin'")->s;
    expect($raw)->not->toContain('secreto-super-privado');
    expect(json_encode(staff('auditor')->getJson('/api/console/audit')->json()))->not->toContain('secreto-super-privado');
    staff('tecnico')->putJson('/api/console/integrations/linkedin', ['use_fake_connector' => false] + $base)->assertStatus(422)->assertJsonPath('message', 'El trámite de acceso debe estar aprobado antes de usar datos reales.');
    staff('tecnico')->putJson('/api/console/integrations/linkedin', ['environment' => 'production', 'access_status' => 'approved'] + $base)->assertStatus(422);
});

it('PLA-04 el contenido del sitio se versiona y los testimonios exigen autorización', function () {
    $v1 = staff('comercial')->putJson('/api/console/site/content/title', ['value' => 'Título de prueba'])->assertOk()->json('version');
    $v2 = staff('comercial')->putJson('/api/console/site/content/title', ['value' => 'Todas las marcas de tu agencia, en un solo lugar.'])->assertOk()->json('version');
    expect($v2)->toBe($v1 + 1);
    expect((int) DB::connection('platform')->selectOne("SELECT count(*) AS n FROM site_content_versions WHERE key = 'title'")->n)->toBeGreaterThanOrEqual(2);
    staff('comercial')->putJson('/api/console/site/content/testimonials', ['value' => [['texto' => 'Excelente', 'nombre' => 'Inventado']]])
        ->assertStatus(422)->assertJsonPath('message', 'Cada testimonio debe estar autorizado por el cliente antes de publicarse.');
    staff('soporte')->putJson('/api/console/site/content/title', ['value' => 'x'])->assertForbidden();
});

it('PLA-06 responder una reclamación exige 20 caracteres y no se responde dos veces', function () {
    Mail::fake();
    $num = $this->postJson('/api/public/complaints', complaintBody())->assertCreated()->json('number');
    $id = collect(staff('soporte')->getJson('/api/console/complaints')->json('data'))->firstWhere('number', $num)['id'];
    staff('soporte')->postJson("/api/console/complaints/$id/answer", ['response' => 'corta'])->assertStatus(422);
    staff('soporte')->postJson("/api/console/complaints/$id/answer", ['response' => 'Revisamos tu caso y aplicamos la corrección solicitada.'])->assertOk();
    staff('soporte')->postJson("/api/console/complaints/$id/answer", ['response' => 'Segunda respuesta que no debería guardarse.'])->assertStatus(422);
});

function complaintBody(array $extra = []): array
{
    return $extra + ['kind' => 'reclamo', 'consumer_name' => 'María Pérez', 'doc_type' => 'DNI', 'doc_number' => '45678912', 'address' => 'Av. Arequipa 123, Lima',
        'email' => 'maria@ejemplo.test', 'good_type' => 'servicio', 'good_desc' => 'Plan Agencia', 'detail' => 'No pude programar publicaciones durante dos días.',
        'request' => 'Solicito la devolución proporcional.', 'confirm' => true];
}

<?php

use Illuminate\Support\Facades\DB;

/*
 | USR-04 · Los seis perfiles de agencia y cliente tienen accesos realmente distintos, validados en la API.
 | Matriz: [método, ruta, cuerpo] => códigos esperados por rol, en el orden de ROLES:
 | owner, admin, analyst, designer, client_viewer, client_approver.
 */
dataset('matriz', [
    'ver equipo' => ['GET', '/api/team', [], [200, 200, 403, 403, 403, 403]],
    'ver roles y permisos' => ['GET', '/api/team/roles', [], [200, 200, 403, 403, 403, 403]],
    'plan y facturación (solo dueño)' => ['GET', '/api/billing', [], [200, 403, 403, 403, 403, 403]],
    'configuración de la agencia (solo dueño)' => ['GET', '/api/settings', [], [200, 403, 403, 403, 403, 403]],
    'auditoría' => ['GET', '/api/audit', [], [200, 200, 403, 403, 403, 403]],
    'crear marca' => ['POST', '/api/brands', ['name' => 'Marca nueva'], [201, 201, 403, 403, 403, 403]],
    'empresas cliente' => ['GET', '/api/clients', [], [200, 200, 403, 403, 403, 403]],
    'ver marcas' => ['GET', '/api/brands', [], [200, 200, 200, 200, 200, 200]],
    'métricas de la marca 1' => ['GET', '/api/brands/{b0}/metrics', [], [200, 200, 200, 200, 200, 200]],
    'crear publicación en la marca 1' => ['POST', '/api/content', ['brand_id' => '{b0}', 'title' => 'Publicación'], [201, 201, 201, 201, 403, 403]],
    'cola de reintentos' => ['GET', '/api/queue', [], [200, 200, 200, 200, 403, 403]],
    'tablero de tareas' => ['GET', '/api/tasks', [], [200, 200, 200, 200, 403, 403]],
    'análisis con IA' => ['POST', '/api/brands/{b0}/analyses', [], [201, 201, 201, 403, 403, 403]],
    'accesos por vencer' => ['GET', '/api/connections/expiring', [], [200, 200, 200, 403, 403, 403]],
    'iniciar conexión de redes' => ['POST', '/api/brands/{b0}/connections/meta/start', [], [200, 200, 403, 403, 403, 403]],
    'enviar enlace de conexión al cliente' => ['POST', '/api/brands/{b0}/connection-requests', ['email' => 'c@ejemplo.test', 'platforms' => ['facebook']], [201, 201, 201, 403, 403, 403]],
    'invitar personas' => ['POST', '/api/team/invitations', ['email' => 'x', 'role_id' => 'x'], [422, 422, 403, 403, 403, 403]],
    'reglas de alertas' => ['PUT', '/api/settings/alert-rules/00000000-0000-0000-0000-000000000000', ['is_active' => true], [404, 404, 404, 403, 403, 403]],
]);

it('aplica la matriz de permisos por rol', function (string $method, string $path, array $body, array $expected) {
    $a = agency('pro');
    metrics($a);
    foreach (ROLES as $i => $role) {
        $swap = fn ($v) => is_string($v) ? str_replace('{b0}', $a['brands'][0], $v) : $v;
        $res = as_($a, $role)->json($method, $swap($path), array_map($swap, $body));
        expect($res->status())->toBe($expected[$i], "$role → $method $path");
        $this->app['auth']->forgetGuards();
    }
})->with('matriz');

it('la matriz distingue a los seis roles entre sí', function () {
    // Con las filas de arriba, ningún par de roles obtiene exactamente las mismas respuestas.
    $rows = [[200, 200, 403, 403, 403, 403], [200, 403, 403, 403, 403, 403], [201, 201, 201, 201, 403, 403], [201, 201, 201, 403, 403, 403]];
    $sig = [];
    foreach (ROLES as $i => $r) {
        $sig[$r] = implode(',', array_column($rows, $i));
    }
    // Lector y aprobador se distinguen por la aprobación (prueba siguiente); el resto, por esta matriz.
    expect(array_unique([$sig['owner'], $sig['admin'], $sig['analyst'], $sig['designer'], $sig['client_viewer']]))->toHaveCount(5);
});

it('APR-01 solo el cliente aprobador de la marca aprueba; el lector y el diseñador reciben 403', function () {
    $a = agency();
    $id = draft($a);
    as_($a, 'designer')->postJson("/api/content/$id/request-approval")->assertCreated();
    as_($a, 'client_viewer')->postJson("/api/content/$id/approve")->assertForbidden();
    as_($a, 'designer')->postJson("/api/content/$id/approve")->assertForbidden();
    as_($a, 'client_viewer')->getJson('/api/approvals')->assertOk()->assertJsonPath('data.0.can_decide', false);
    as_($a, 'client_approver')->getJson('/api/approvals')->assertOk()->assertJsonPath('data.0.can_decide', true);
    as_($a, 'client_approver')->postJson("/api/content/$id/approve")->assertOk()->assertJsonPath('status', 'scheduled');
});

it('el permiso del rol no basta: también hace falta acceso a la marca (brand_members)', function () {
    $a = agency();
    // Se le quita al diseñador la marca 2: conserva content.create pero ya no puede usarla.
    DB::connection('platform')->delete('DELETE FROM brand_members WHERE membership_id = ? AND brand_id = ?', [$a['memberships']['designer'], $a['brands'][1]]);
    $inBrand2 = draft($a, 1, 'admin');
    as_($a, 'designer')->postJson('/api/content', ['brand_id' => $a['brands'][1], 'title' => 'No debería'])->assertForbidden();
    as_($a, 'designer')->getJson("/api/content/$inBrand2")->assertForbidden();
    as_($a, 'designer')->postJson("/api/content/$inBrand2/publish-now")->assertForbidden();   // USR-04: publicar directo por la API
    as_($a, 'designer')->getJson("/api/brands/{$a['brands'][1]}")->assertForbidden();
    $ids = array_column(as_($a, 'designer')->getJson('/api/brands')->json('data'), 'id');
    expect($ids)->toBe([$a['brands'][0]]);
    $titles = array_column(as_($a, 'designer')->getJson('/api/content')->json('data'), 'id');
    expect($titles)->not->toContain($inBrand2);
});

it('el nivel de acceso importa: con acceso «view» no se crea contenido aunque el rol lo permita', function () {
    $a = agency();
    DB::connection('platform')->update("UPDATE brand_members SET access = 'view' WHERE membership_id = ?", [$a['memberships']['designer']]);
    as_($a, 'designer')->getJson("/api/brands/{$a['brands'][0]}")->assertOk();
    as_($a, 'designer')->postJson('/api/content', ['brand_id' => $a['brands'][0], 'title' => 'No debería'])->assertForbidden();
});

it('POR-01 el cliente solo ve sus marcas y nunca los borradores internos', function () {
    $a = agency();
    $draft = draft($a);
    $other = draft($a, 1, 'admin');
    foreach (['client_viewer', 'client_approver'] as $role) {
        $c = as_($a, $role);
        expect(array_column($c->getJson('/api/brands')->json('data'), 'id'))->toBe([$a['brands'][0]]);
        $c->getJson("/api/brands/{$a['brands'][1]}")->assertForbidden();
        $c->getJson("/api/brands/{$a['brands'][1]}/metrics")->assertForbidden();
        $c->getJson("/api/content/$draft")->assertNotFound();           // borrador interno
        $c->getJson("/api/content/$other")->assertForbidden();          // marca no asignada
        expect($c->getJson('/api/content')->json('data'))->toBe([]);
        expect(array_column($c->getJson('/api/summary')->assertOk()->json('brands'), 'id'))->toBe([$a['brands'][0]]);
        $c->getJson('/api/search?q=Publicaci')->assertOk()->assertJsonCount(0, 'content');
    }
    as_($a, 'designer')->postJson("/api/content/$draft/request-approval")->assertCreated();
    as_($a, 'client_viewer')->getJson("/api/content/$draft")->assertOk()->assertJsonMissingPath('attempts');
});

it('USR-02 solo el dueño invita o cambia a otro dueño y la agencia conserva al menos uno', function () {
    $a = agency('pro');
    $owner = DB::connection('platform')->selectOne("SELECT id FROM roles WHERE tenant_id = ? AND code = 'owner'", [$a['tenant']])->id;
    $designer = DB::connection('platform')->selectOne("SELECT id FROM roles WHERE tenant_id = ? AND code = 'designer'", [$a['tenant']])->id;
    as_($a, 'admin')->postJson('/api/team/invitations', ['email' => 'otro@ejemplo.test', 'role_id' => $owner])->assertForbidden();
    as_($a, 'admin')->putJson('/api/team/'.$a['memberships']['owner'], ['role_id' => $designer])->assertForbidden();
    as_($a, 'owner')->putJson('/api/team/'.$a['memberships']['owner'], ['role_id' => $designer])->assertStatus(422)->assertJsonPath('message', 'La agencia debe conservar al menos un dueño activo.');
    as_($a, 'admin')->putJson('/api/team/'.$a['memberships']['designer'], ['status' => 'disabled'])->assertOk();
    as_($a, 'designer')->getJson('/api/brands')->assertForbidden();        // desactivado: pierde el acceso de inmediato
});

it('FAC-02 respeta los límites del plan (marcas y usuarios)', function () {
    $a = agency('inicial');                                              // 3 marcas, 2 usuarios; la agencia de prueba ya tiene 2 marcas y 4 personas
    as_($a, 'owner')->postJson('/api/brands', ['name' => 'Tercera'])->assertCreated();
    as_($a, 'owner')->postJson('/api/brands', ['name' => 'Cuarta'])->assertStatus(422)->assertJsonFragment(['message' => 'Tu plan Inicial incluye 3 marcas. Archiva una o agrega marcas adicionales en Plan y facturación.']);
    $role = DB::connection('platform')->selectOne("SELECT id FROM roles WHERE tenant_id = ? AND code = 'designer'", [$a['tenant']])->id;
    as_($a, 'owner')->postJson('/api/team/invitations', ['email' => 'mas@ejemplo.test', 'role_id' => $role])->assertStatus(422);
    $client = DB::connection('platform')->selectOne("SELECT id FROM roles WHERE tenant_id = ? AND code = 'client_viewer'", [$a['tenant']])->id;
    Illuminate\Support\Facades\Mail::fake();
    as_($a, 'owner')->postJson('/api/team/invitations', ['email' => 'cliente@ejemplo.test', 'role_id' => $client, 'brand_ids' => [$a['brands'][0]]])->assertCreated();
});

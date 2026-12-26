<?php

use App\Support\TenantContext;
use Illuminate\Support\Facades\DB;

/* FUN-03 · Una agencia no puede consultar ni cambiar datos de otra (RLS + contexto de agencia). */

it('una agencia no ve ni toca marcas, publicaciones, tareas ni personas de otra', function () {
    $a = agency();
    $b = agency();
    $contentB = draft($b, 0, 'owner');
    $taskB = as_($b, 'owner')->postJson('/api/tasks', ['title' => 'Tarea de B'])->assertCreated()->json('id');
    $this->app['auth']->forgetGuards();

    $me = as_($a, 'owner');
    expect(array_column($me->getJson('/api/brands')->json('data'), 'id'))->toEqualCanonicalizing($a['brands']);
    $me->getJson("/api/brands/{$b['brands'][0]}")->assertNotFound();
    $me->putJson("/api/brands/{$b['brands'][0]}", ['name' => 'Robada', 'lock_version' => 0])->assertNotFound();
    $me->getJson("/api/brands/{$b['brands'][0]}/metrics")->assertNotFound();
    $me->getJson("/api/brands/{$b['brands'][0]}/connections")->assertNotFound();
    $me->getJson("/api/content/$contentB")->assertNotFound();
    $me->postJson("/api/content/$contentB/publish-now")->assertNotFound();
    $me->deleteJson("/api/content/$contentB")->assertNotFound();
    $me->putJson("/api/tasks/$taskB", ['title' => 'x', 'lock_version' => 0])->assertNotFound();
    $me->putJson('/api/team/'.$b['memberships']['designer'], ['status' => 'disabled'])->assertNotFound();
    // No se puede crear contenido propio apuntando a una marca o cuenta ajena.
    $me->postJson('/api/content', ['brand_id' => $b['brands'][0], 'title' => 'Cruzada'])->assertNotFound();
    $me->postJson('/api/content', ['brand_id' => $a['brands'][0], 'title' => 'Cruzada', 'variants' => [['social_account_id' => $b['accounts'][0], 'format' => 'feed']]])->assertStatus(422);
    $emails = array_column($me->getJson('/api/team')->json('people'), 'email');
    expect(array_filter($emails, fn ($e) => str_contains($e, explode('@', $b['users']['owner']->email)[1])))->toBe([]);
    // Nada cambió en B.
    expect(DB::connection('platform')->selectOne('SELECT name FROM brands WHERE id = ?', [$b['brands'][0]])->name)->toBe('Marca uno');
});

it('no acepta una agencia ajena aunque se fuerce en la sesión', function () {
    $a = agency();
    $b = agency();
    $this->actingAs($a['users']['owner'])->withSession(['tenant_id' => $b['tenant']])->getJson('/api/brands')
        ->assertForbidden()->assertJsonPath('message', 'No tienes acceso a esta agencia.');
});

it('sin agencia elegida la API se niega a responder', function () {
    $a = agency();
    $this->actingAs($a['users']['owner'])->getJson('/api/brands')->assertStatus(409)->assertJsonPath('code', 'agency_required');
    $this->app['auth']->forgetGuards();
    $this->flushSession();
    $this->getJson('/api/brands')->assertUnauthorized();
});

it('la conexión de la API respeta RLS: sin contexto no hay filas y con contexto solo las propias', function () {
    $a = agency();
    $b = agency();
    expect(DB::connection()->getConfig('username'))->toBe('plannio_api');
    expect((bool) DB::selectOne('SELECT rolbypassrls AS x FROM pg_roles WHERE rolname = current_user')->x)->toBeFalse();
    expect((bool) DB::selectOne("SELECT pg_has_role(current_user, 'plannio_platform', 'member') AS x")->x)->toBeFalse();
    foreach (['brands', 'memberships', 'content_items', 'social_accounts', 'audit_events', 'tasks', 'account_credentials'] as $t) {
        expect((int) DB::selectOne("SELECT count(*) AS n FROM $t")->n)->toBe(0, "$t sin agencia fijada");
    }
    TenantContext::run($a['tenant'], function () use ($a, $b) {
        expect(array_column(DB::select('SELECT id FROM brands'), 'id'))->toEqualCanonicalizing($a['brands']);
        // WITH CHECK: no se puede insertar ni mover filas a otra agencia.
        expect(fn () => DB::insert('INSERT INTO brands (tenant_id, name, slug) VALUES (?, ?, ?)', [$b['tenant'], 'Intrusa', 'intrusa']))->toThrow(Illuminate\Database\QueryException::class);
    });
    TenantContext::run($a['tenant'], function () use ($b) {
        expect(DB::update('UPDATE brands SET name = ? WHERE id = ?', ['Robada', $b['brands'][0]]))->toBe(0);
    });
    expect(fn () => DB::select('SELECT * FROM tenants'))->toThrow(Illuminate\Database\QueryException::class);
    expect(fn () => DB::select('SELECT * FROM leads'))->toThrow(Illuminate\Database\QueryException::class);
    expect(fn () => DB::select('SELECT * FROM platform_integrations'))->toThrow(Illuminate\Database\QueryException::class);
});

it('el contexto de agencia no se filtra de una operación a la siguiente', function () {
    $a = agency();
    TenantContext::run($a['tenant'], fn () => expect(TenantContext::id())->toBe($a['tenant']));
    expect(TenantContext::id())->toBeNull();
    expect(DB::selectOne("SELECT current_setting('app.tenant_id', true) AS v")->v)->toBeIn([null, '']);
    expect(fn () => TenantContext::run("x' OR '1'='1", fn () => null))->toThrow(InvalidArgumentException::class);
});

it('una agencia suspendida deja de operar', function () {
    $a = agency();
    DB::connection('platform')->update("UPDATE tenants SET status = 'suspended' WHERE id = ?", [$a['tenant']]);
    as_($a, 'owner')->getJson('/api/brands')->assertForbidden()->assertJsonPath('code', 'agency_suspended');
});

it('SEG-01 la auditoría es de solo inserción y queda en la agencia correcta', function () {
    $a = agency();
    $b = agency();
    as_($a, 'owner')->postJson('/api/brands', ['name' => 'Auditada'])->assertCreated();
    $rows = as_($a, 'owner')->getJson('/api/audit')->assertOk()->json('data');
    expect(array_column($rows, 'action'))->toContain('brand.created');
    $this->app['auth']->forgetGuards();
    expect(array_column(as_($b, 'owner')->getJson('/api/audit')->json('data'), 'action'))->not->toContain('brand.created');
    TenantContext::run($a['tenant'], function () {
        expect(fn () => DB::update("UPDATE audit_events SET action = 'x'"))->toThrow(Illuminate\Database\QueryException::class);
    });
    TenantContext::run($a['tenant'], function () {
        expect(fn () => DB::delete('DELETE FROM audit_events'))->toThrow(Illuminate\Database\QueryException::class);
    });
});

it('las búsquedas tratan la entrada como texto, no como SQL', function () {
    $a = agency();
    as_($a, 'owner')->getJson('/api/search?q='.urlencode("' OR 1=1; DROP TABLE brands;--"))->assertOk()->assertJsonCount(0, 'brands');
    as_($a, 'owner')->getJson('/api/search?q='.urlencode('%%'))->assertOk()->assertJsonCount(0, 'brands');
    as_($a, 'owner')->getJson('/api/brands/'.urlencode("1' OR '1'='1"))->assertNotFound();
    expect((int) DB::connection('platform')->selectOne('SELECT count(*) AS n FROM brands WHERE tenant_id = ?', [$a['tenant']])->n)->toBe(2);
});

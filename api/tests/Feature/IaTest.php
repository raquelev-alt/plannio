<?php

use App\Ai\AnalysisService;
use App\Ai\Jobs\AnalyzeBrandJob;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

/* Contrato con las APIs de Claude y OpenAI según su documentación. No llaman a los servicios reales. */

const AI_JSON = ['resumen' => 'El alcance bajó frente al periodo anterior.', 'lo_que_funciono' => [['titulo' => 'Interacciones estables', 'detalle' => 'Se mantuvieron.']], 'lo_que_no_funciono' => [],
    'que_conviene_hacer' => [['titulo' => 'Publicar tres veces por semana', 'detalle' => 'Mantén el ritmo.', 'prioridad' => 'alta', 'tipo' => 'content_idea']], 'metricas_relevantes' => [['clave' => 'instagram.reach', 'lectura' => 'Es la que más cambió.']]];

function claude(array $json = AI_JSON, string $stop = 'end_turn'): array
{
    return ['id' => 'msg_1', 'model' => 'claude-opus-5-6', 'stop_reason' => $stop, 'content' => [['type' => 'thinking', 'thinking' => ''], ['type' => 'text', 'text' => json_encode($json)]], 'usage' => ['input_tokens' => 3000, 'output_tokens' => 1000]];
}

function ai_brand(string $provider = 'anthropic'): array
{
    config(['plannio.ai.fake' => false, 'plannio.ai.provider' => $provider, "plannio.ai.keys.$provider" => 'sk-clave-secreta-de-prueba-123456', 'plannio.ai.model' => null]);
    Http::preventStrayRequests();
    $a = agency();
    authorize_account($a, $a['accounts'][0], 'instagram');
    metrics($a);

    return $a;
}

it('IA-02 analiza con Claude, guarda la estructura acordada, el modelo, los tokens y el costo', function () {
    Http::fake(['api.anthropic.com/v1/messages' => Http::response(claude(), 200, ['request-id' => 'req_9'])]);
    $a = ai_brand();
    $b = $a['brands'][0];
    as_($a, 'analyst')->postJson("/api/brands/$b/analyses", ['days' => 14])->assertCreated();
    $r = as_($a, 'analyst')->getJson("/api/brands/$b/analyses")->assertOk()->assertJsonPath('data.0.status', 'succeeded')->assertJsonPath('data.0.data_origin', 'real')->assertJsonPath('ai.ready', true);
    $x = $r->json('data.0.resultado');
    expect(array_keys($x))->toBe(['resumen', 'lo_que_funciono', 'lo_que_no_funciono', 'que_conviene_hacer', 'metricas_relevantes', 'modelo_utilizado', 'periodo_analizado'])
        ->and($x['modelo_utilizado'])->toBe('claude-opus-5-6')->and($r->json('data.0.input_tokens'))->toBe(3000)->and((float) $r->json('data.0.cost_usd'))->toBe(0.032);
    // La cifra la pone Plannio desde la base: 14 días de 101 a 114.
    expect((float) $x['metricas_relevantes'][0]['valor'])->toBe((float) array_sum(range(101, 114)));
    expect($r->getContent())->not->toContain('sk-clave-secreta');
    Http::assertSent(function ($q) {
        $d = $q->data();

        return $q->hasHeader('x-api-key', 'sk-clave-secreta-de-prueba-123456') && $d['output_config']['format']['type'] === 'json_schema' && ! isset($d['temperature']) && str_contains($d['messages'][0]['content'], 'indicadores') && ! str_contains($q->body(), 'token-de-la-red');
    });
    // El cliente ve el análisis, no el consumo ni el proveedor.
    $c = as_($a, 'client_viewer')->getJson("/api/brands/$b/analyses")->assertOk()->json('data.0');
    expect($c)->not->toHaveKey('cost_usd')->not->toHaveKey('input_tokens');
});

it('IA-02 también analiza con OpenAI', function () {
    Http::fake(['api.openai.com/v1/responses' => Http::response(['id' => 'resp_1', 'status' => 'completed', 'model' => 'gpt-6.2-sol', 'output' => [['type' => 'reasoning'], ['type' => 'message', 'content' => [['type' => 'output_text', 'text' => json_encode(AI_JSON)]]]], 'usage' => ['input_tokens' => 10, 'output_tokens' => 5]])]);
    $a = ai_brand('openai');
    as_($a, 'analyst')->postJson("/api/brands/{$a['brands'][0]}/analyses")->assertCreated();
    as_($a, 'analyst')->getJson("/api/brands/{$a['brands'][0]}/analyses")->assertJsonPath('data.0.status', 'succeeded')->assertJsonPath('data.0.resultado.modelo_utilizado', 'gpt-6.2-sol');
});

it('IA-02 los errores del proveedor se explican, no gastan cupo y no guardan un análisis inventado', function (array $responses, string $code, string $text) {
    $seq = Http::sequence();
    foreach ($responses as [$body, $status]) {
        $seq->push($body, $status);
    }
    Http::fake(['api.anthropic.com/*' => $seq]);
    $a = ai_brand();
    $b = $a['brands'][0];
    as_($a, 'analyst')->postJson("/api/brands/$b/analyses")->assertCreated();
    $r = as_($a, 'analyst')->getJson("/api/brands/$b/analyses")->assertJsonPath('data.0.status', 'failed')->assertJsonPath('data.0.error_code', $code)->assertJsonPath('data.0.resultado', null)->assertJsonPath('quota.used', 0);
    expect($r->json('data.0.error'))->toContain($text);
})->with([
    'clave rechazada' => [[[['error' => ['type' => 'authentication_error', 'message' => 'invalid x-api-key']], 401]], 'auth', 'no aceptó la clave'],
    'sin saldo' => [[[['error' => ['type' => 'invalid_request_error', 'message' => 'Your credit balance is too low']], 400]], 'quota', 'saldo'],
    'límite de uso' => [array_fill(0, 3, [['error' => ['type' => 'rate_limit_error', 'message' => 'slow down']], 429]), 'rate_limit', 'demasiadas solicitudes'],
    'respuesta incompleta' => [array_fill(0, 2, [['stop_reason' => 'end_turn', 'content' => [['type' => 'text', 'text' => '{"resumen":"x"}']]], 200]), 'invalid_response', 'estructura esperada'],
    'cortada por longitud' => [array_fill(0, 2, [['stop_reason' => 'max_tokens', 'content' => []], 200]), 'invalid_response', 'longitud'],
]);

it('IA-02 reintenta una falla pasajera del proveedor', function () {
    Http::fake(['api.anthropic.com/*' => Http::sequence()->push(['error' => ['type' => 'overloaded_error', 'message' => 'x']], 529)->push(claude())]);
    $a = ai_brand();
    as_($a, 'analyst')->postJson("/api/brands/{$a['brands'][0]}/analyses")->assertCreated();
    as_($a, 'analyst')->getJson("/api/brands/{$a['brands'][0]}/analyses")->assertJsonPath('data.0.status', 'succeeded')->assertJsonPath('quota.used', 1);
});

it('IA-02 sin clave o sin métricas reales lo dice; los datos de ejemplo solo se usan si se piden y quedan marcados', function () {
    Http::fake(['api.anthropic.com/*' => Http::response(claude())]);
    config(['plannio.ai.fake' => false, 'plannio.ai.keys.anthropic' => null, 'plannio.ai.keys.openai' => null]);
    $a = agency();
    metrics($a);                                             // cuenta sin autorización: datos de ejemplo
    $url = "/api/brands/{$a['brands'][0]}/analyses";
    as_($a, 'analyst')->postJson($url)->assertStatus(422)->assertJsonPath('code', 'ai_not_configured');
    config(['plannio.ai.keys.anthropic' => 'sk-clave-secreta-de-prueba-123456']);
    as_($a, 'analyst')->postJson($url)->assertStatus(422)->assertJsonPath('code', 'no_metrics');
    as_($a, 'analyst')->postJson($url, ['include_samples' => true])->assertCreated();
    as_($a, 'analyst')->getJson($url)->assertJsonPath('data.0.data_origin', 'demo');
});

it('IA-03 el trabajo va a la cola, respeta el límite propio de la marca y cierra los que quedaron a medias', function () {
    Queue::fake();
    $a = ai_brand();
    $b = $a['brands'][0];
    as_($a, 'analyst')->putJson("/api/brands/$b/ai-limit", ['monthly_limit' => 1])->assertForbidden();
    as_($a, 'owner')->putJson("/api/brands/$b/ai-limit", ['monthly_limit' => 9])->assertStatus(422);
    as_($a, 'owner')->putJson("/api/brands/$b/ai-limit", ['monthly_limit' => 1])->assertOk()->assertJsonPath('quota.limit', 1)->assertJsonPath('quota.source', 'marca');
    as_($a, 'analyst')->postJson("/api/brands/$b/analyses")->assertCreated()->assertJsonPath('status', 'queued');
    Queue::assertPushedOn('ai', AnalyzeBrandJob::class);
    as_($a, 'analyst')->postJson("/api/brands/$b/analyses")->assertStatus(422)->assertJsonPath('code', 'quota_exceeded');
    DB::connection('platform')->update("UPDATE ai_analyses SET created_at = now() - interval '1 hour' WHERE tenant_id = ?", [$a['tenant']]);
    as_($a, 'analyst')->getJson("/api/brands/$b/analyses")->assertJsonPath('data.0.status', 'failed')->assertJsonPath('data.0.error_code', 'interrupted')->assertJsonPath('quota.used', 0);
    expect(AnalysisService::cost('anthropic', 'claude-opus-5-6', 1_000_000, 0))->toBe(4.0);
});

it('FUN-01 una nota escrita junto a una variable vacía no cuenta como clave', function () {
    foreach (['.env.example', 'api/.env.example', 'web/.env.example'] as $f) {
        expect(file_get_contents(base_path('../'.$f)))->not->toMatch('/^[A-Z_0-9]+=[ \t]+#/m');
    }
    $_SERVER['ANTHROPIC_API_KEY'] = $_ENV['ANTHROPIC_API_KEY'] = '# https://platform.claude.com';
    try {
        expect((require config_path('plannio.php'))['ai']['keys']['anthropic'])->toBeNull();
    } finally {
        unset($_SERVER['ANTHROPIC_API_KEY'], $_ENV['ANTHROPIC_API_KEY']);
    }
});

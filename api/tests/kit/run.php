<?php
// Pruebas de la lógica que no depende de Laravel. Ejecutar:  php tests/run.php
declare(strict_types=1);

spl_autoload_register(function (string $class) {
    $file = __DIR__ . '/../../app/' . str_replace(['App\\', '\\'], ['', '/'], $class) . '.php';
    if (is_file($file)) require $file;
});

use App\Ai\AiCostCalculator;
use App\Ai\AiQuota;
use App\Ai\FakeAiProvider;
use App\Connections\TokenExpiryEvaluator;
use App\Integrations\ConnectorRegistry;
use App\Integrations\Data\OAuthTokens;
use App\Integrations\Data\PublishRequest;
use App\Integrations\Exceptions\FatalPublishException;
use App\Integrations\Exceptions\NotConfiguredException;
use App\Integrations\Exceptions\RateLimitedException;
use App\Integrations\Exceptions\RetryableException;
use App\Integrations\Exceptions\TokenExpiredException;
use App\Integrations\Fake\FakeConnector;
use App\Integrations\Platforms\CanvaConnector;
use App\Integrations\Platforms\GoogleConnector;
use App\Publishing\InMemoryCounterStore;
use App\Publishing\PlatformRateLimiter;
use App\Publishing\RetryPolicy;

$passed = 0; $failed = 0;
function check(string $name, bool $ok): void {
    global $passed, $failed;
    if ($ok) { $passed++; echo "  ✓ $name\n"; } else { $failed++; echo "  ✗ $name\n"; }
}
function throws(callable $fn, string $class): bool {
    try { $fn(); } catch (Throwable $e) { return $e instanceof $class; }
    return false;
}

echo "Cola de reintentos\n";
$p = new RetryPolicy(random: fn () => 0.5);   // sin variación para comprobar los valores exactos
check('espera 1 min, 3, 9, 27, 81', [$p->backoff(1), $p->backoff(2), $p->backoff(3), $p->backoff(4), $p->backoff(5)] === [60, 180, 540, 1620, 4860]);
check('tope de 2 horas', $p->backoff(9) === 7200);
$d = $p->decide(new RetryableException('503', 503), 1);
check('error temporal → reintenta en 60 s', $d->retry && $d->delaySeconds === 60 && $d->variantStatus === 'retrying');
$d = $p->decide(new RateLimitedException('429', 300), 2);
check('la red pide esperar 300 s → respeta su espera', $d->retry && $d->delaySeconds === 300 && $d->reason === 'rate_limited');
$d = $p->decide(new RetryableException('503'), 5);
check('al 5.º intento → falla definitiva', !$d->retry && $d->variantStatus === 'failed' && $d->reason === 'max_attempts');
$d = $p->decide(new TokenExpiredException('x'), 1);
check('acceso vencido → no reintenta y pide acción administrativa', !$d->retry && $d->requiresAdminAction && $d->reason === 'token_expired');
$d = $p->decide(new FatalPublishException('x'), 1);
check('error definitivo → no reintenta', !$d->retry && !$d->requiresAdminAction);
$d = $p->decide(new NotConfiguredException('x'), 1);
check('integración sin configurar → no reintenta', !$d->retry && $d->reason === 'not_configured');
$jit = new RetryPolicy();
$ok = true; for ($i = 0; $i < 200; $i++) { $b = $jit->backoff(2); $ok = $ok && $b >= 144 && $b <= 216; }
check('variación aleatoria dentro de ±20 %', $ok);

echo "Topes diarios por red\n";
$lim = new PlatformRateLimiter(new InMemoryCounterStore());
$now = new DateTimeImmutable('2026-11-02 15:00:00', new DateTimeZone('UTC'));
for ($i = 0; $i < 15; $i++) $lim->reserve('tiktok', 'acc-1', null, 15, $now);
check('TikTok: la publicación 16 de la cuenta se frena', throws(fn () => $lim->reserve('tiktok', 'acc-1', null, 15, $now), RateLimitedException::class));
check('TikTok: otra cuenta sigue publicando', !throws(fn () => $lim->reserve('tiktok', 'acc-2', null, 15, $now), RateLimitedException::class));
try { $lim->reserve('tiktok', 'acc-1', null, 15, $now); } catch (RateLimitedException $e) { check('espera hasta el día siguiente (9 h)', $e->retryAfterSeconds === 9 * 3600); }
$yt = new PlatformRateLimiter(new InMemoryCounterStore());
for ($i = 0; $i < 100; $i++) $yt->reserve('youtube', "c$i", 100, null, $now);
check('YouTube: subida 101 del proyecto se frena', throws(fn () => $yt->reserve('youtube', 'c-x', 100, null, $now), RateLimitedException::class));

echo "Accesos que vencen (condicional administrativa)\n";
$ev = new TokenExpiryEvaluator(7);
$now = new DateTimeImmutable('2026-11-02 10:00:00');
$r = $ev->evaluate(new DateTimeImmutable('2026-12-20'), $now, true);
check('vence en 47 días → conectada', $r->status === 'connected' && !$r->adminActionRequired);
$r = $ev->evaluate(new DateTimeImmutable('2026-11-06'), $now, true);
check('vence en 3 días con renovación → intenta renovar sola, sin alerta', $r->status === 'expiring' && $r->tryRefresh && !$r->adminActionRequired);
$r = $ev->evaluate(new DateTimeImmutable('2026-11-06'), $now, false);
check('vence en 3 días sin renovación → condicional encendida', $r->adminActionRequired && $r->reason === 'token_expiring');
$r = $ev->evaluate(new DateTimeImmutable('2026-11-06'), $now, true, lastRefreshFailed: true);
check('falló la renovación → condicional encendida', $r->adminActionRequired && !$r->tryRefresh);
$r = $ev->evaluate(new DateTimeImmutable('2026-11-01'), $now, false);
check('ya venció → expirada', $r->status === 'expired' && $r->reason === 'token_expired');
$r = $ev->evaluate(null, $now, false, revoked: true);
check('el cliente revocó → acción administrativa', $r->status === 'revoked' && $r->reason === 'permission_revoked');

echo "Costo y cuota de IA (precios de prueba)\n";
$calc = new AiCostCalculator(['anthropic/claude-modelo-de-prueba' => ['input' => 3.0, 'output' => 15.0]]);
check('1.940 tokens de entrada + 630 de salida = US$ 0,0153', $calc->cost('anthropic', 'claude-modelo-de-prueba', 1940, 630) === 0.0153);
check('modelo sin precio → error claro', throws(fn () => $calc->cost('openai', 'x', 1, 1), InvalidArgumentException::class));
$q = new AiQuota(4);
check('3 usados → queda 1', $q->remaining(3) === 1 && $q->canRun(3));
check('4 usados → no puede', !$q->canRun(4));
check('análisis automático del reporte no cuenta', $q->canRun(4, countsToQuota: false));
check('se renueva el 1 del mes siguiente', $q->renewsOn(new DateTimeImmutable('2026-10-31 22:00'))->format('Y-m-d') === '2026-11-01');
$ai = (new FakeAiProvider())->analyze(['indicadores' => [['clave' => 'reach', 'valor' => 1250]]], 'Café Tunki', 'octubre');
check('IA de prueba devuelve análisis con tokens', str_contains($ai->summary, 'Café Tunki') && $ai->inputTokens > 0 && $ai->relevantMetrics[0]['key'] === 'reach' && count($ai->recommendations) === 1);

echo "Conectores\n";
$reg = new ConnectorRegistry(forceFake: false);
check('una marca de prueba guardada en la base nunca reemplaza al conector oficial', $reg->for('instagram', ['use_fake_connector' => true]) instanceof App\Integrations\Platforms\MetaConnector);
check('modo real → conector de Meta', $reg->for('instagram', ['use_fake_connector' => false]) instanceof App\Integrations\Platforms\MetaConnector);
check('.env fuerza datos de prueba', (new ConnectorRegistry(true))->for('ga4', ['use_fake_connector' => false]) instanceof FakeConnector);
$fake = new FakeConnector('instagram');
$t = new OAuthTokens('a', 'r', null);
$m1 = $fake->fetchAccountMetrics($t, 'ig-1', new DateTimeImmutable('2026-10-01'), new DateTimeImmutable('2026-10-07'));
$m2 = $fake->fetchAccountMetrics($t, 'ig-1', new DateTimeImmutable('2026-10-01'), new DateTimeImmutable('2026-10-07'));
check('datos de prueba estables (4 métricas × 7 días)', count($m1) === 28 && $m1 == $m2);
FakeConnector::reset();
$req = new PublishRequest('var-1:1', 'ig-1', 'feed', 'Hola', platformOptions: ['_fake_scenario' => 'temporary_error', '_fake_fail_times' => 2]);
check('simula 2 fallos temporales…', throws(fn () => $fake->publish($t, $req), RetryableException::class) && throws(fn () => $fake->publish($t, $req), RetryableException::class));
check('…y luego publica', str_starts_with($fake->publish($t, $req)->externalPostId, 'fake-post-'));
check('GA4 no publica', throws(fn () => (new FakeConnector('ga4'))->publish($t, $req), FatalPublishException::class));
$tt = (new FakeConnector('tiktok'))->publish($t, new PublishRequest('v:1', 'tt', 'tiktok_video', 'x', platformOptions: ['privacy_level' => 'SELF_ONLY']));
check('TikTok privado queda marcado como privado', $tt->isPrivate);

$g = new GoogleConnector('ga4', ['client_id' => 'abc.apps.googleusercontent.com', 'redirect_uri' => 'https://gestiones.intelectalab.com/conexiones/callback/google']);
$url = $g->authorizationUrl('st4te', ['https://www.googleapis.com/auth/analytics.readonly']);
parse_str(parse_url($url, PHP_URL_QUERY), $qs);
check('Google: URL con offline, consentimiento y dominio provisional', str_starts_with($url, 'https://accounts.google.com/o/oauth2/v2/auth?') && $qs['access_type'] === 'offline' && $qs['redirect_uri'] === 'https://gestiones.intelectalab.com/conexiones/callback/google');
check('Meta sin versión de API → «falta configurar»', throws(fn () => $reg->for('facebook', ['use_fake_connector' => false, 'client_id' => '1', 'redirect_uri' => 'x'])->authorizationUrl('s', []), NotConfiguredException::class));
$meta = $reg->for('facebook', ['use_fake_connector' => false, 'client_id' => '1', 'redirect_uri' => 'https://x', 'api_version' => 'vNN.0']);
check('Meta con versión → URL con permisos separados por coma', str_contains($meta->authorizationUrl('s', ['a', 'b']), 'vNN.0/dialog/oauth') && str_contains($meta->authorizationUrl('s', ['a', 'b']), 'scope=a%2Cb'));
check('una red que Plannio no conecta → mensaje claro', throws(fn () => $reg->for('red_inexistente', []), NotConfiguredException::class));
$canva = new CanvaConnector('canva', ['client_id' => 'c', 'redirect_uri' => 'https://x']);
check('Canva exige PKCE', throws(fn () => $canva->authorizationUrl('s', []), LogicException::class) && str_contains($canva->withPkce('chal')->authorizationUrl('s', []), 'code_challenge_method=S256'));

echo "\n$passed pruebas pasaron, $failed fallaron\n";
exit($failed === 0 ? 0 : 1);

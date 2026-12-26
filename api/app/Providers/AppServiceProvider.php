<?php

namespace App\Providers;

use App\Ai\AiQuota;
use App\Ai\Contracts\AiProvider;
use App\Ai\FakeAiProvider;
use App\Integrations\ConnectorRegistry;
use App\Integrations\Exceptions\NotConfiguredException;
use App\Policies\AgencyPolicy;
use App\Policies\ContentPolicy;
use App\Publishing\CacheCounterStore;
use App\Publishing\CounterStore;
use App\Publishing\RetryPolicy;
use App\Support\TokenVault;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

final class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(TokenVault::class, fn () => new TokenVault((string) config('plannio.token_key')));
        $this->app->singleton(ConnectorRegistry::class, fn () => new ConnectorRegistry((bool) config('plannio.force_fake_connectors')));
        $this->app->singleton(CounterStore::class, CacheCounterStore::class);
        $this->app->bind(\App\Messaging\MailProvider::class, \App\Messaging\LaravelMailProvider::class);
        $this->app->singleton(AiQuota::class, fn () => new AiQuota((int) config('plannio.ai.analyses_per_brand_per_month')));
        $this->app->singleton(RetryPolicy::class, fn () => new RetryPolicy(
            (int) config('plannio.publishing.max_attempts'), (int) config('plannio.publishing.base_delay_seconds'),
            (int) config('plannio.publishing.multiplier'), (int) config('plannio.publishing.max_delay_seconds'),
            (float) config('plannio.publishing.jitter_ratio')));
        $this->app->bind(AiProvider::class, function () {
            if (config('plannio.ai.fake')) {
                return new FakeAiProvider;
            }
            // El proveedor real (Claude / ChatGPT) se implementa cuando la empresa defina claves y política de uso (decisión abierta).
            throw new NotConfiguredException('La IA real aún no está configurada. Activa PLANNIO_AI_FAKE=true fuera de producción.');
        });
    }

    public function boot(): void
    {
        // Producción nunca arranca con conectores o IA de prueba, ni con cuentas demo.
        if ($this->app->environment('production')) {
            if (config('plannio.force_fake_connectors') || config('plannio.ai.fake') || config('plannio.demo.accounts_enabled')) {
                throw new \RuntimeException('Producción no admite PLANNIO_FORCE_FAKE_CONNECTORS, PLANNIO_AI_FAKE ni PLANNIO_DEMO_ACCOUNTS_ENABLED.');
            }
        }

        // Abrir una pantalla hace unas diez lecturas: con un solo límite de 120, diez pantallas en un minuto bloqueaban también guardar.
        RateLimiter::for('api', fn (Request $r) => $r->isMethodSafe() ? Limit::perMinute(300)->by('leer:'.($r->user()?->id ?: $r->ip())) : Limit::perMinute(120)->by('escribir:'.($r->user()?->id ?: $r->ip())));
        RateLimiter::for('media', fn (Request $r) => Limit::perMinute(900)->by('media:'.($r->user()?->id ?: $r->ip())));
        // FUN-04: 5 intentos fallidos en 15 minutos para un mismo correo e IP.
        $max = (int) config('plannio.login_max_attempts', 5);
        RateLimiter::for('login', fn (Request $r) => [
            Limit::perMinutes(15, $max)->by('login:'.hash('sha256', mb_strtolower((string) $r->input('email'))).'|'.$r->ip())
                ->response(fn () => response()->json(['message' => 'Demasiados intentos, espera 15 minutos'], 429)),
            Limit::perMinutes(15, $max * 10)->by('login-ip:'.$r->ip()),
        ]);
        RateLimiter::for('public-forms', fn (Request $r) => Limit::perMinute(10)->by('form:'.$r->ip()));
        RateLimiter::for('public-read', fn (Request $r) => Limit::perMinute(240)->by('pub:'.$r->ip()));

        Gate::define('agency.permission', [AgencyPolicy::class, 'permission']);
        Gate::define('agency.brand', [AgencyPolicy::class, 'brand']);
        Gate::define('content.view', [ContentPolicy::class, 'view']);
        Gate::define('content.edit', [ContentPolicy::class, 'edit']);
        Gate::define('content.schedule', [ContentPolicy::class, 'schedule']);
        Gate::define('content.delete', [ContentPolicy::class, 'delete']);
        Gate::define('content.decide', [ContentPolicy::class, 'decide']);
    }
}

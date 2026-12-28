<?php

namespace App\Ai;

use App\Ai\Contracts\AiProvider;
use App\Ai\Providers\AnthropicProvider;
use App\Ai\Providers\OpenAiProvider;
use App\Integrations\Exceptions\NotConfiguredException;
use App\Support\TokenVault;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;

/** Proveedor, modelo y clave de la IA: primero lo guardado en la consola (cifrado) y, si no hay, lo del .env. */
final class AiSettings
{
    public const PROVIDERS = ['anthropic', 'openai'];

    public function __construct(private readonly TokenVault $vault) {}

    /** @return array<string,array{provider:string,active:bool,key:?string,source:?string,model:string,timeout:int,verified_at:?string,verified_ok:?bool}> */
    private function all(?ConnectionInterface $db = null): array
    {
        $rows = array_column(($db ?? DB::connection())->select('SELECT * FROM ai_provider_config()'), null, 'provider');
        $out = [];
        foreach (self::PROVIDERS as $p) {
            $r = $rows[$p] ?? null;
            $stored = $r?->api_key_enc !== null ? $this->vault->decrypt($r->api_key_enc) : null;
            $env = config("plannio.ai.keys.$p");
            $envModel = config('plannio.ai.provider') === $p ? config('plannio.ai.model') : null;
            $out[$p] = ['provider' => $p, 'active' => (bool) ($r->is_active ?? false), 'key' => $stored ?? $env, 'source' => $stored !== null ? 'consola' : ($env ? 'env' : null),
                'model' => (string) (($r->model ?? null) ?: $envModel ?: config("plannio.ai.default_models.$p")), 'timeout' => (int) (($r->timeout_seconds ?? null) ?: config('plannio.ai.timeout')),
                'verified_at' => $r->last_verified_at ?? null, 'verified_ok' => $r->last_verify_ok ?? null];
        }

        return $out;
    }

    /** @return array{provider:string,key:string,model:string,timeout:int,verified_at:?string,verified_ok:?bool}|null */
    public function active(?ConnectionInterface $db = null): ?array
    {
        $all = $this->all($db);
        $chosen = array_values(array_filter($all, fn ($a) => $a['active']))[0] ?? $all[(string) config('plannio.ai.provider')] ?? array_values(array_filter($all, fn ($a) => $a['key'] !== null))[0] ?? null;

        return $chosen === null || $chosen['key'] === null ? null : $chosen;
    }

    public function make(): AiProvider
    {
        if (config('plannio.ai.fake')) {
            return new FakeAiProvider;
        }
        $a = $this->active() ?? throw new NotConfiguredException('La IA todavía no tiene una clave. Quien administra la plataforma debe cargar una de Claude o de OpenAI en la Consola, en Integraciones, o definir ANTHROPIC_API_KEY u OPENAI_API_KEY en el servidor.');

        return self::build($a);
    }

    /** @param array{provider:string,key:string,model:string,timeout:int,...} $a */
    private static function build(array $a): AiProvider
    {
        $effort = (string) config('plannio.ai.effort');

        return $a['provider'] === 'openai' ? new OpenAiProvider($a['key'], $a['model'], $a['timeout'], $effort) : new AnthropicProvider($a['key'], $a['model'], $a['timeout'], $effort);
    }

    /** Estado para las pantallas de la agencia: nunca incluye la clave. @return array{ready:bool,provider:?string,model:?string,verified_at:?string,verified_ok:?bool} */
    public function status(): array
    {
        if (config('plannio.ai.fake')) {
            return ['ready' => true, 'provider' => 'anthropic', 'model' => 'prueba-automatica', 'verified_at' => null, 'verified_ok' => null];
        }
        $a = $this->active();

        return ['ready' => $a !== null, 'provider' => $a['provider'] ?? null, 'model' => $a['model'] ?? null, 'verified_at' => $a['verified_at'] ?? null, 'verified_ok' => $a['verified_ok'] ?? null];
    }

    /** @return list<array<string,mixed>> */
    public function overview(ConnectionInterface $db): array
    {
        $rows = array_column($db->select('SELECT provider, key_hint, timeout_seconds, last_verify_detail FROM ai_provider_settings'), null, 'provider');
        $active = $this->active($db)['provider'] ?? null;

        return array_values(array_map(fn ($a) => ['provider' => $a['provider'], 'name' => $a['provider'] === 'openai' ? 'OpenAI' : 'Claude (Anthropic)', 'is_active' => $a['provider'] === $active, 'has_key' => $a['key'] !== null,
            'source' => $a['source'], 'key_hint' => $a['source'] === 'consola' ? ($rows[$a['provider']]->key_hint ?? null) : null, 'model' => $a['model'], 'models' => config("plannio.ai.models.{$a['provider']}"), 'timeout_seconds' => $a['timeout'],
            'last_verified_at' => $a['verified_at'], 'last_verify_ok' => $a['verified_ok'], 'last_verify_detail' => $rows[$a['provider']]->last_verify_detail ?? null,
            'key_url' => $a['provider'] === 'openai' ? 'https://platform.openai.com/api-keys' : 'https://platform.claude.com/settings/keys'], $this->all($db)));
    }

    /** @param array<string,mixed> $d */
    public function save(ConnectionInterface $db, string $provider, array $d, string $userId): void
    {
        $db->transaction(function () use ($db, $provider, $d, $userId) {
            if ($d['is_active']) {
                $db->update('UPDATE ai_provider_settings SET is_active = false WHERE provider <> ?', [$provider]);
            }
            $db->update('UPDATE ai_provider_settings SET is_active = ?, model = ?, timeout_seconds = ?, updated_by = ?, updated_at = now(), last_verified_at = NULL, last_verify_ok = NULL, last_verify_detail = NULL WHERE provider = ?',
                [$d['is_active'] ? 'true' : 'false', ($d['model'] ?? null) ?: null, $d['timeout_seconds'] ?? null, $userId, $provider]);
            if (! empty($d['api_key'])) {
                $key = trim($d['api_key']);
                $db->update("UPDATE ai_provider_settings SET api_key_enc = decode(?, 'base64'), key_hint = ? WHERE provider = ?", [base64_encode($this->vault->encrypt($key)), substr($key, -4), $provider]);
            }
        });
    }

    /** @return array{ok:bool,detail:string} */
    public function verify(ConnectionInterface $db, string $provider): array
    {
        $a = $this->all($db)[$provider];
        if ($a['key'] === null) {
            return ['ok' => false, 'detail' => 'Primero guarda la clave.'];
        }
        $r = self::build(['key' => $a['key']] + $a)->verify();
        $db->update('UPDATE ai_provider_settings SET last_verified_at = now(), last_verify_ok = ?, last_verify_detail = ? WHERE provider = ?', [$r['ok'] ? 'true' : 'false', mb_substr($r['detail'], 0, 500), $provider]);

        return $r;
    }
}

<?php

namespace App\Ai\Providers;

use App\Ai\AiException;
use App\Ai\Completion;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/** Claude por la Messages API, con salida estructurada. */
final class AnthropicProvider extends HttpAiProvider
{
    private const API = 'https://api.anthropic.com/v1/';

    public function provider(): string
    {
        return 'anthropic';
    }

    protected function label(): string
    {
        return 'Claude';
    }

    private function http(int $timeout): PendingRequest
    {
        return Http::withHeaders(['x-api-key' => $this->apiKey, 'anthropic-version' => '2026-10-21'])->timeout($timeout)->connectTimeout(10)->acceptJson();
    }

    protected function complete(string $system, string $user, array $schema, string $schemaName, int $maxTokens): Completion
    {
        $r = $this->send(fn () => $this->http($this->timeout)->post(self::API.'messages', [
            'model' => $this->model, 'max_tokens' => $maxTokens, 'system' => $system, 'messages' => [['role' => 'user', 'content' => $user]],
            'output_config' => ['effort' => $this->effort, 'format' => ['type' => 'json_schema', 'schema' => $schema]],
        ]));
        $stop = $r->json('stop_reason');
        if ($stop === 'refusal') {
            throw new AiException('refused', 'Claude no quiso responder a esta solicitud. Revisa los textos de las publicaciones y vuelve a intentarlo.');
        }
        if ($stop !== 'end_turn') {
            throw $this->invalid($stop === 'max_tokens' ? 'quedó incompleta por su longitud' : 'motivo: '.(is_string($stop) ? $stop : 'desconocido'));
        }
        $text = implode('', array_map(fn ($b) => ($b['type'] ?? '') === 'text' ? (string) $b['text'] : '', $r->json('content') ?? []));
        $u = $r->json('usage') ?? [];

        return new Completion($this->decode($text), (int) ($u['input_tokens'] ?? 0) + (int) ($u['cache_creation_input_tokens'] ?? 0) + (int) ($u['cache_read_input_tokens'] ?? 0), (int) ($u['output_tokens'] ?? 0),
            (string) ($r->json('model') ?? $this->model), $r->header('request-id') ?: $r->json('id'));
    }

    public function verify(): array
    {
        return $this->check(fn () => $this->http(20)->get(self::API.'models/'.rawurlencode($this->model)));
    }
}

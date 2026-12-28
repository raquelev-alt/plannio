<?php

namespace App\Ai\Providers;

use App\Ai\AiException;
use App\Ai\Completion;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/** OpenAI por la Responses API, con salida estructurada. */
final class OpenAiProvider extends HttpAiProvider
{
    private const API = 'https://api.openai.com/v1/';

    public function provider(): string
    {
        return 'openai';
    }

    protected function label(): string
    {
        return 'OpenAI';
    }

    private function http(int $timeout): PendingRequest
    {
        return Http::withToken($this->apiKey)->timeout($timeout)->connectTimeout(10)->acceptJson();
    }

    protected function complete(string $system, string $user, array $schema, string $schemaName, int $maxTokens): Completion
    {
        $r = $this->send(fn () => $this->http($this->timeout)->post(self::API.'responses', [
            'model' => $this->model, 'max_output_tokens' => $maxTokens, 'store' => false,
            'input' => [['role' => 'developer', 'content' => $system], ['role' => 'user', 'content' => $user]],
            'text' => ['format' => ['type' => 'json_schema', 'name' => $schemaName, 'schema' => $schema, 'strict' => true]],
        ]));
        if ($r->json('status') !== 'completed') {
            throw $this->invalid('quedó incompleta: '.(string) ($r->json('incomplete_details.reason') ?? $r->json('status') ?? 'sin motivo'));
        }
        $text = '';
        foreach ($r->json('output') ?? [] as $o) {
            foreach (($o['type'] ?? '') === 'message' ? ($o['content'] ?? []) : [] as $part) {
                if (($part['type'] ?? '') === 'refusal') {
                    throw new AiException('refused', 'OpenAI no quiso responder a esta solicitud. Revisa los textos de las publicaciones y vuelve a intentarlo.');
                }
                $text .= ($part['type'] ?? '') === 'output_text' ? (string) $part['text'] : '';
            }
        }

        return new Completion($this->decode($text), (int) $r->json('usage.input_tokens'), (int) $r->json('usage.output_tokens'), (string) ($r->json('model') ?? $this->model), $r->header('x-request-id') ?: $r->json('id'));
    }

    public function verify(): array
    {
        return $this->check(fn () => $this->http(20)->get(self::API.'models/'.rawurlencode($this->model)));
    }
}

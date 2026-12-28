<?php

namespace App\Ai;

use App\Ai\Contracts\AiProvider;

/** IA de las pruebas automáticas (APP_ENV=testing). La aplicación nunca la usa: sin clave real, avisa que falta configurarla. */
final class FakeAiProvider implements AiProvider
{
    public function __construct(private readonly string $provider = 'anthropic', private readonly string $model = 'claude-modelo-de-prueba') {}

    public function provider(): string
    {
        return $this->provider;
    }

    public function model(): string
    {
        return $this->model;
    }

    public function analyze(array $snapshot, string $brandName, string $periodLabel): AiResult
    {
        $keys = array_column($snapshot['indicadores'] ?? [], 'clave');

        return new AiResult(
            summary: "Respuesta de prueba para $brandName, $periodLabel.",
            worked: [['title' => 'Punto de prueba', 'detail' => 'Solo existe en las pruebas automáticas.']],
            notWorked: [],
            recommendations: [['kind' => 'content_idea', 'title' => 'Acción de prueba', 'detail' => 'Solo existe en las pruebas automáticas.', 'priority' => 'alta']],
            relevantMetrics: array_map(fn ($k) => ['key' => $k, 'reading' => 'Lectura de prueba.'], array_slice($keys, 0, 3)),
            inputTokens: 1800, outputTokens: 650, model: $this->model,
        );
    }

    public function verify(): array
    {
        return ['ok' => true, 'detail' => 'Proveedor de pruebas automáticas.'];
    }

    /** Mismas reglas de adaptación del prototipo v16; no llama a ningún servicio. */
    public function adapt(string $text, array $limits, string $brandName, array $hashtags): array
    {
        $first = preg_split('/(?<=[.!?])\s/u', $text)[0] ?? $text;
        $tags = fn (int $n) => $hashtags === [] ? '' : implode(' ', array_slice($hashtags, 0, $n));
        $out = [];
        foreach ($limits as $network => $limit) {
            [$body, $end] = match ($network) {
                'instagram' => [$text, $tags(4) === '' ? '' : "\n\n" . $tags(4)],
                'facebook' => [$text, "\n\nEscríbenos para más información."],
                'linkedin' => ["Novedades de $brandName: $text", ''],
                'tiktok' => [$first, $tags(2) === '' ? '' : ' ' . $tags(2)],
                'youtube' => [mb_substr($first, 0, 95), ''],
                default => [mb_substr($text, 0, 300), ''],
            };
            $out[$network] = mb_substr($body, 0, $limit - mb_strlen($end)) . $end;
        }
        return ['texts' => $out, 'inputTokens' => 200 + intdiv(mb_strlen($text), 4), 'outputTokens' => intdiv(array_sum(array_map('mb_strlen', $out)), 4)];
    }
}

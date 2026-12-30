<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class DataduniaAiService
{
    private string $apiHost;
    private string $apiKey;

    /** @var array<int, string> */
    private array $models;

    public function __construct()
    {
        $this->apiHost = rtrim((string) config('services.datadunia.api_host', 'https://h-ai-n.datadunia.com/api/v1'), '/');
        $this->apiKey = KunciApi::nilai('datadunia');
        $this->models = array_values(array_unique(array_filter([
            (string) config('services.datadunia.default_model', 'deepseek-v4.1-flash-combo'),
            ...array_map('trim', explode(',', (string) config('services.datadunia.fallback_models', ''))),
        ])));
    }

    public function isConfigured(): bool
    {
        return $this->apiHost !== '' && $this->apiKey !== '';
    }

    /**
     * Kirim percakapan ke Datadunia OpenAI-compatible API dan minta balasan JSON terstruktur.
     *
     * @param  array<int, array{role: string, text: string}>  $messages
     * @return array<string, mixed>
     */
    public function generateJson(string $systemPrompt, array $messages, int $maxTokens = 2000): array
    {
        if (!$this->isConfigured()) {
            throw new RuntimeException('DATADUNIA_API_KEY belum dikonfigurasi.');
        }

        $chatMessages = array_merge(
            [['role' => 'system', 'content' => $systemPrompt . "\n\nBalas HANYA dengan objek JSON valid berisi field \"answer\" (string) dan \"screener_query\" (string)."]],
            array_map(fn (array $m) => [
                'role' => $m['role'] === 'assistant' ? 'assistant' : 'user',
                'content' => $m['text'],
            ], $messages)
        );

        $endpoint = $this->apiHost . '/chat/completions';
        $response = null;
        $lastStatus = 0;
        $usedModel = $this->models[0] ?? 'gemini-3.8-flash-combo';

        foreach ($this->models as $model) {
            $usedModel = $model;
            $payload = [
                'model' => $model,
                'messages' => $chatMessages,
                'temperature' => 0.4,
                'max_tokens' => $maxTokens,
                'response_format' => ['type' => 'json_object'],
            ];

            try {
                $response = Http::timeout(35)
                    ->withToken($this->apiKey)
                    ->post($endpoint, $payload);
            } catch (\Illuminate\Http\Client\ConnectionException $e) {
                Log::warning("Datadunia AI timeout ({$model})");
                $lastStatus = 504;
                $response = null;
                continue;
            }

            if ($response->successful()) {
                break;
            }

            $lastStatus = $response->status();
            Log::warning('Datadunia AI error', [
                'model' => $model,
                'status' => $lastStatus,
                'body' => KunciApi::untukLog($response->body(), $this->apiKey, 300),
            ]);

            if (!in_array($lastStatus, [400, 404, 429, 500, 502, 503, 504], true)) {
                break;
            }
            $response = null;
        }

        if (!$response || $response->failed()) {
            throw new RuntimeException(in_array($lastStatus, [429, 503], true) ? 'rate_limited' : 'Datadunia AI error ' . $lastStatus);
        }

        $content = trim((string) $response->json('choices.0.message.content', ''));
        $content = preg_replace('/^```(?:json)?\s*|\s*```$/i', '', $content);
        $decoded = json_decode((string) $content, true);

        if (!is_array($decoded)) {
            Log::warning('Datadunia AI invalid JSON', ['raw' => KunciApi::untukLog((string) $content, $this->apiKey, 400)]);
            throw new RuntimeException('Respon Datadunia AI tidak valid.');
        }

        $usage = $response->json('usage', []);
        $promptTokens = (int) ($usage['prompt_tokens'] ?? 0);
        $completionTokens = (int) ($usage['completion_tokens'] ?? 0);
        $totalTokens = (int) ($usage['total_tokens'] ?? ($promptTokens + $completionTokens));

        $decoded['_meta'] = [
            'provider' => 'datadunia',
            'model' => (string) ($response->json('model') ?: $usedModel),
            'prompt_tokens' => $promptTokens,
            'completion_tokens' => $completionTokens,
            'total_tokens' => $totalTokens,
        ];

        return $decoded;
    }
}

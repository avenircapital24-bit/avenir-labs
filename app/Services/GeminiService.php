<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class GeminiService
{
    private const ENDPOINT = 'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent';

    private string $apiKey;
    /** @var array<int, string> */
    private array $models;

    public function __construct()
    {
        $this->apiKey = KunciApi::nilai('gemini');
        $this->models = array_values(array_unique(array_filter([
            (string) config('services.gemini.default_model', 'gemini-3.8-flash'),
            ...array_map('trim', explode(',', (string) config('services.gemini.fallback_models', ''))),
        ])));
    }

    public function isConfigured(): bool
    {
        return $this->apiKey !== '';
    }

    /**
     * Kirim percakapan ke Gemini dan minta balasan JSON terstruktur.
     *
     * @param  array<int, array{role: string, text: string}>  $messages
     * @return array<string, mixed>
     */
    public function generateJson(string $systemPrompt, array $messages, array $schema, int $maxTokens = 1200, int $timeout = 25, float $temperature = 0.4, bool $satuModel = false): array
    {
        if (!$this->isConfigured()) {
            throw new RuntimeException('GEMINI_API_KEY belum dikonfigurasi.');
        }

        $contents = array_map(fn (array $m) => [
            'role' => $m['role'] === 'assistant' ? 'model' : 'user',
            'parts' => [['text' => $m['text']]],
        ], $messages);

        $payload = [
            'systemInstruction' => ['parts' => [['text' => $systemPrompt]]],
            'contents' => $contents,
            'generationConfig' => [
                'temperature' => $temperature,
                'maxOutputTokens' => $maxTokens,
                'responseMimeType' => 'application/json',
                'responseSchema' => $schema,
            ],
        ];

        // Coba model utama, lalu fallback bila overload (503/500/429) atau timeout.
        $response = null;
        $lastStatus = 0;
        $usedModel = $this->models[0] ?? 'gemini-3.8-flash';
        foreach ($satuModel ? array_slice($this->models, 0, 1) : $this->models as $model) {
            $usedModel = $model;
            try {
                $response = Http::timeout($timeout)
                    ->withHeaders(['x-goog-api-key' => $this->apiKey])
                    ->post(sprintf(self::ENDPOINT, $model), $payload);
            } catch (\Illuminate\Http\Client\ConnectionException $e) {
                Log::warning("Gemini timeout ({$model})");
                $lastStatus = 504;
                $response = null;
                continue;
            }
            if ($response->successful()) {
                break;
            }
            $lastStatus = $response->status();
            Log::warning('Gemini API error', ['model' => $model, 'status' => $lastStatus, 'body' => KunciApi::untukLog($response->body(), $this->apiKey, 300)]);
            if (!in_array($lastStatus, [429, 500, 503], true)) {
                break;
            }
            $response = null;
        }

        if (!$response || $response->failed()) {
            throw new RuntimeException(in_array($lastStatus, [429, 503], true) ? 'rate_limited' : 'Gemini API error ' . $lastStatus);
        }

        $text = collect($response->json('candidates.0.content.parts', []))
            ->pluck('text')
            ->filter()
            ->implode('');

        $decoded = json_decode($text, true);
        if (!is_array($decoded)) {
            throw new RuntimeException('Balasan Gemini bukan JSON valid.');
        }

        $promptTokens = (int) $response->json('usageMetadata.promptTokenCount', 0);
        $completionTokens = (int) $response->json('usageMetadata.candidatesTokenCount', 0);
        $totalTokens = (int) $response->json('usageMetadata.totalTokenCount', $promptTokens + $completionTokens);

        $decoded['_usage'] = $totalTokens;
        $decoded['_meta'] = [
            'provider' => 'gemini',
            'model' => $usedModel,
            'prompt_tokens' => $promptTokens,
            'completion_tokens' => $completionTokens,
            'total_tokens' => $totalTokens,
        ];

        return $decoded;
    }
}


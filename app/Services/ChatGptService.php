<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use App\Models\Setting;
use App\Services\Ai\CatatanAi;
use Illuminate\Http\Client\ConnectionException;

class ChatGptService
{
    protected string $apiKey;
    protected string $defaultModel;

    public function __construct()
    {
        $this->apiKey = KunciApi::nilai('chatgpt');
        $this->defaultModel = (string) (Setting::getValue('chatgpt_default_model') ?: config('services.chatgpt.default_model', 'gpt-5.5'));
    }

    /**
     * Generate structured JSON using ChatGPT.
     * 
     * @param string $systemPrompt
     * @param string $userPrompt
     * @param array $options
     * @return array|null
     */
    public function generateStructuredJson(string $systemPrompt, string $userPrompt, array $options = []): ?array
    {
        $model = $options['model'] ?? $this->defaultModel;
        $mulai = microtime(true);

        try {
            $r = $this->callApi($model, $systemPrompt, $userPrompt);
            $u = $r['raw_response']['usage'] ?? [];
            CatatanAi::tulis($options['fitur'] ?? 'riset', 'openai', $model, $mulai, ['masuk' => (int) ($u['prompt_tokens'] ?? 0), 'keluar' => (int) ($u['completion_tokens'] ?? 0)], $r['structured_json'] ? null : CatatanAi::TAK_TERBACA);

            return $r;
        } catch (\Exception $e) {
            CatatanAi::tulis($options['fitur'] ?? 'riset', 'openai', $model, $mulai, [], CatatanAi::sebab($e instanceof ConnectionException ? 0 : ($e->getCode() ?: 500)));
            Log::error("ChatGPT model ({$model}) failed: " . KunciApi::untukLog($e->getMessage(), $this->apiKey));
        }

        return null;
    }

    protected function callApi(string $model, string $systemPrompt, string $userPrompt): array
    {
        $response = Http::timeout(120)->withHeaders([
            'Authorization' => 'Bearer ' . $this->apiKey,
        ])->post('https://api.openai.com/v1/chat/completions', [
            'model' => $model,
            'response_format' => ['type' => 'json_object'],
            'messages' => [
                ['role' => 'system', 'content' => $systemPrompt],
                ['role' => 'user', 'content' => $userPrompt],
            ]
        ]);

        if ($response->failed()) {
            throw new \Exception("ChatGPT API error: " . KunciApi::untukLog($response->body(), $this->apiKey), $response->status());
        }

        $result = $response->json();
        
        $content = $result['choices'][0]['message']['content'] ?? '{}';
        
        return [
            'model_used' => $model,
            'structured_json' => json_decode($content, true) ?: [],
            'raw_response' => $result
        ];
    }
}

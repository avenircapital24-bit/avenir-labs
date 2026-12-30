<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use App\Models\Setting;

class OpenRouterService
{
    protected string $apiKey;
    protected string $defaultModel;
    protected string $fallbackModel;

    public function __construct()
    {
        $this->apiKey = (string) (Setting::getValue('openrouter_api_key') ?: config('services.openrouter.api_key', ''));
        $this->defaultModel = Setting::getValue('openrouter_default_model') ?: config('services.openrouter.default_model', 'anthropic/claude-3.5-sonnet-20241022');
        $this->fallbackModel = Setting::getValue('openrouter_fallback_model') ?: config('services.openrouter.fallback_model', 'openai/gpt-4o');
    }

    /**
     * Generate research draft using OpenRouter.
     * Tries default model first, if it fails, falls back to fallback model.
     * 
     * @param string $systemPrompt
     * @param string $userPrompt
     * @param array $options
     * @return array|null
     */
    public function generateStructuredJson(string $systemPrompt, string $userPrompt, array $options = []): ?array
    {
        $model = $options['model'] ?? $this->defaultModel;

        try {
            return $this->callApi($model, $systemPrompt, $userPrompt);
        } catch (\Exception $e) {
            Log::warning("OpenRouter primary model ({$model}) failed: " . $e->getMessage());
            
            // Attempt fallback if we weren't already using it
            if ($model !== $this->fallbackModel) {
                Log::info("Attempting OpenRouter fallback model: {$this->fallbackModel}");
                try {
                    return $this->callApi($this->fallbackModel, $systemPrompt, $userPrompt);
                } catch (\Exception $e2) {
                    Log::error("OpenRouter fallback model ({$this->fallbackModel}) failed: " . $e2->getMessage());
                }
            }
        }

        return null;
    }

    protected function callApi(string $model, string $systemPrompt, string $userPrompt): array
    {
        $response = Http::timeout(120)->withHeaders([
            'Authorization' => 'Bearer ' . $this->apiKey,
            'HTTP-Referer' => config('app.url'),
            'X-Title' => 'Avenir Research',
        ])->post('https://openrouter.ai/api/v1/chat/completions', [
            'model' => $model,
            'response_format' => ['type' => 'json_object'],
            'messages' => [
                ['role' => 'system', 'content' => $systemPrompt],
                ['role' => 'user', 'content' => $userPrompt],
            ]
        ]);

        if ($response->failed()) {
            throw new \Exception("OpenRouter API error: " . $response->body());
        }

        $result = $response->json();
        
        $content = $result['choices'][0]['message']['content'] ?? '{}';
        
        return [
            'model_used' => $model,
            'structured_json' => json_decode($content, true) ?: [],
            'raw_response' => $result
        ];
    }

    public function isConfigured(): bool
    {
        return trim($this->apiKey) !== '';
    }

    /**
     * Satu panggilan ke satu model, tanpa model cadangan, dan jawabannya dikembalikan apa adanya.
     * $tambahan ikut ke badan permintaan, misalnya max_tokens, reasoning, atau provider.
     *
     * @return array{isi: string, model: string, masuk: int, keluar: int, biaya: ?float, selesai: ?string}
     */
    public function tanya(string $model, string $systemPrompt, string $userPrompt, array $tambahan = [], int $timeout = 90): array
    {
        $response = Http::connectTimeout(10)->timeout($timeout)->withHeaders([
            'Authorization' => 'Bearer ' . $this->apiKey,
            'HTTP-Referer' => config('app.url'),
            'X-Title' => 'Avenir Research',
        ])->post('https://openrouter.ai/api/v1/chat/completions', $tambahan + [
            'model' => $model,
            'response_format' => ['type' => 'json_object'],
            'messages' => [
                ['role' => 'system', 'content' => $systemPrompt],
                ['role' => 'user', 'content' => $userPrompt],
            ],
        ])->throw();

        $r = $response->json() ?? [];

        return [
            'isi' => (string) ($r['choices'][0]['message']['content'] ?? ''),
            'model' => (string) ($r['model'] ?? $model),
            'masuk' => (int) ($r['usage']['prompt_tokens'] ?? 0),
            'keluar' => (int) ($r['usage']['completion_tokens'] ?? 0),
            'biaya' => isset($r['usage']['cost']) ? (float) $r['usage']['cost'] : null,
            'selesai' => $r['choices'][0]['finish_reason'] ?? null,
        ];
    }

    /**
     * Satu panggilan ke satu model dengan riwayat dan alat, dibaca selagi ditulis. Tanpa model cadangan dan tanpa ulangan.
     * $teks menerima potongan jawabannya, $mintaAlat dipanggil sekali waktu model mulai meminta alat.
     * ConnectionException berarti jawabannya putus di tengah, jadi panggilannya mungkin tetap ditagih.
     *
     * @return array{isi: string, alat: list<array{id: string, nama: string, argumen: string}>, model: string, masuk: int, keluar: int, biaya: ?float, selesai: string}
     */
    public function alir(string $model, array $pesan, array $alat, callable $teks, callable $mintaAlat, array $tambahan = [], int $timeout = 45): array
    {
        $batas = microtime(true) + $timeout;
        $r = Http::connectTimeout(8)->timeout($timeout)->withOptions(['stream' => true, 'read_timeout' => 15])->withHeaders([
            'Authorization' => 'Bearer ' . $this->apiKey,
            'HTTP-Referer' => config('app.url'),
            'X-Title' => 'Avenir Research',
        ])->post($this->alamat(), $tambahan + ['model' => $model, 'messages' => $pesan, 'tools' => $alat, 'stream' => true, 'usage' => ['include' => true]]);
        if ($r->failed()) {
            throw new RequestException($r);
        }

        $h = ['isi' => '', 'alat' => [], 'model' => $model, 'masuk' => 0, 'keluar' => 0, 'biaya' => null, 'selesai' => null];
        $badan = $r->toPsrResponse()->getBody();
        if ($badan->isSeekable()) {
            $badan->rewind();
        }
        $sisa = '';
        while (! $badan->eof()) {
            // Minta satu huruf dulu: baca 4096 sekaligus menunggu sampai penuh, jadi jawabannya tidak mengalir
            try {
                $x = $badan->read(max(1, min(8192, (int) $badan->getMetadata('unread_bytes'))));
            } catch (\RuntimeException) {
                throw new ConnectionException('OpenRouter diam terlalu lama');
            }
            if (microtime(true) > $batas || ($badan->getMetadata('timed_out') ?? false)) {
                throw new ConnectionException('Jawaban OpenRouter terlalu lama');
            }
            $x === '' ? usleep(5000) : $sisa .= $x;
            $baris = explode("\n", $sisa);
            $sisa = array_pop($baris);
            foreach ($baris as $b) {
                // Baris yang diawali titik dua cuma penanda bahwa sambungannya masih hidup
                if (! str_starts_with($b, 'data:') || ! is_array($d = json_decode(trim(substr($b, 5)), true))) {
                    continue;
                }
                if (isset($d['error'])) {
                    throw new ConnectionException('OpenRouter berhenti di tengah jawaban');
                }
                if (isset($d['usage'])) {
                    $h = ['masuk' => (int) ($d['usage']['prompt_tokens'] ?? 0), 'keluar' => (int) ($d['usage']['completion_tokens'] ?? 0), 'biaya' => isset($d['usage']['cost']) ? (float) $d['usage']['cost'] : null] + $h;
                }
                $h['model'] = (string) ($d['model'] ?? $h['model']);
                $h['selesai'] = $d['choices'][0]['finish_reason'] ?? $h['selesai'];
                $delta = $d['choices'][0]['delta'] ?? [];
                foreach ($delta['tool_calls'] ?? [] as $t) {
                    if (! $h['alat']) {
                        $mintaAlat();
                    }
                    $i = (int) ($t['index'] ?? 0);
                    $h['alat'][$i] ??= ['id' => '', 'nama' => '', 'argumen' => ''];
                    $h['alat'][$i]['id'] = ($t['id'] ?? '') ?: $h['alat'][$i]['id'];
                    $h['alat'][$i]['nama'] .= $t['function']['name'] ?? '';
                    $h['alat'][$i]['argumen'] .= $t['function']['arguments'] ?? '';
                }
                if (is_string($delta['content'] ?? null) && $delta['content'] !== '') {
                    $h['isi'] .= $delta['content'];
                    $teks($delta['content']);
                }
            }
        }
        if ($h['selesai'] === null || $h['selesai'] === 'error') {
            throw new ConnectionException('Jawaban OpenRouter putus');
        }

        return ['alat' => array_values($h['alat'])] + $h;
    }

    protected function alamat(): string
    {
        return 'https://openrouter.ai/api/v1/chat/completions';
    }
}

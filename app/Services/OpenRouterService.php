<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use App\Models\Setting;
use App\Services\Ai\CatatanAi;
use App\Services\Ai\FiturAi;
use Illuminate\Database\QueryException;

class OpenRouterService
{
    protected string $apiKey;
    protected string $defaultModel;
    protected string $fallbackModel;

    public function __construct()
    {
        $this->apiKey = self::bersihkan(Setting::where('key', 'openrouter_api_key')->value('value')) ?: self::bersihkan(config('services.openrouter.api_key'));
        $this->defaultModel = FiturAi::bawaan('utama');
        $this->fallbackModel = FiturAi::bawaan('cadangan');
    }

    /** Kunci dibaca langsung dari tabelnya, bukan dari cache, supaya yang baru disimpan langsung dipakai. Spasi, tanda kutip, dan kata Bearer yang ikut tertempel dibuang. */
    public static function bersihkan(?string $x): string
    {
        return preg_replace(['/^\W*bearer\s+/i', '/[^\x21-\x7E]|["\']/'], '', (string) $x);
    }

    /** Bentuk kunci yang benar, sesudah dibersihkan */
    public static function bentukBenar(string $x): bool
    {
        return preg_match('/^sk-or-[A-Za-z0-9_-]{20,200}$/D', $x) === 1;
    }

    /** false kalau database-nya menolak. Pesan aslinya tidak diteruskan ke mana pun, karena memuat nilai yang disimpan. */
    public static function simpanKunci(string $x): bool
    {
        try {
            Setting::setValue('openrouter_api_key', $x);

            return true;
        } catch (QueryException $e) {
            Log::error('Setelan AI gagal disimpan', ['kode' => (string) $e->getCode()]);

            return false;
        }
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
            return $this->panggil($model, $systemPrompt, $userPrompt, $options);
        } catch (\Exception $e) {
            Log::warning("OpenRouter primary model ({$model}) failed: " . $e->getMessage());
            
            // Attempt fallback if we weren't already using it
            if ($model !== $this->fallbackModel) {
                Log::info("Attempting OpenRouter fallback model: {$this->fallbackModel}");
                try {
                    return $this->panggil($this->fallbackModel, $systemPrompt, $userPrompt, $options);
                } catch (\Exception $e2) {
                    Log::error("OpenRouter fallback model ({$this->fallbackModel}) failed: " . $e2->getMessage());
                }
            }
        }

        return null;
    }

    /** Tiap panggilan dicatat sendiri, termasuk yang gagal lalu diteruskan ke model cadangan. $options['fitur'] nama fiturnya di catatan. */
    private function panggil(string $model, string $systemPrompt, string $userPrompt, array $options): array
    {
        $mulai = microtime(true);
        $h = [];
        $sebab = CatatanAi::sebab(0);
        try {
            $r = $this->callApi($model, $systemPrompt, $userPrompt);
            $u = $r['raw_response']['usage'] ?? [];
            $h = ['masuk' => (int) ($u['prompt_tokens'] ?? 0), 'keluar' => (int) ($u['completion_tokens'] ?? 0), 'biaya' => isset($u['cost']) ? (float) $u['cost'] : null];
            $sebab = $r['structured_json'] ? null : CatatanAi::TAK_TERBACA;

            return $r;
        } catch (\Exception $e) {
            $sebab = $e instanceof ConnectionException ? CatatanAi::sebab(0) : CatatanAi::sebab($e->getCode() ?: 500);
            throw $e;
        } finally {
            CatatanAi::tulis($options['fitur'] ?? 'lainnya', 'openrouter', $model, $mulai, $h, $sebab);
        }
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
            ],
            'usage' => ['include' => true],
        ]);

        if ($response->failed()) {
            throw new \Exception("OpenRouter API error: " . $response->body(), $response->status());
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
     * Mencoba kuncinya lewat alamat info kunci OpenRouter, jadi tidak ada model yang dipanggil dan tidak ada biaya.
     *
     * @return array{ok: bool, pesan: string}
     */
    public function cekKunci(): array
    {
        if (! $this->isConfigured()) {
            return ['ok' => false, 'pesan' => 'Kuncinya belum diisi.'];
        }
        try {
            $r = Http::connectTimeout(5)->timeout(12)->withToken($this->apiKey)->acceptJson()->get('https://openrouter.ai/api/v1/key');
        } catch (ConnectionException) {
            return ['ok' => false, 'pesan' => 'OpenRouter belum menjawab. Coba lagi sebentar lagi.'];
        }
        $d = $r->json('data');
        $sisa = array_filter([$d['limit_remaining'] ?? null, $d['effective_budget']['remaining_usd'] ?? null], is_numeric(...));

        return match (true) {
            in_array($r->status(), [401, 403], true) => ['ok' => false, 'pesan' => 'Kuncinya ditolak OpenRouter. Salin ulang dari openrouter.ai, lalu ganti di sini.'],
            $r->status() === 402 => ['ok' => false, 'pesan' => 'Kuncinya benar, tapi saldo OpenRouter-nya habis.'],
            ! $r->successful() || ! is_array($d) => ['ok' => false, 'pesan' => 'OpenRouter sedang bermasalah. Coba lagi sebentar lagi.'],
            (bool) ($d['is_management_key'] ?? false) => ['ok' => false, 'pesan' => 'Ini kunci pengelola akun, jadi nggak bisa dipakai buat AI. Buat API key biasa di openrouter.ai.'],
            $sisa && min($sisa) <= 0 => ['ok' => false, 'pesan' => 'Kuncinya benar, tapi batas pemakaiannya sudah habis. Naikkan batasnya di openrouter.ai.'],
            (bool) ($d['is_free_tier'] ?? false) => ['ok' => false, 'pesan' => 'Kuncinya benar, tapi akun OpenRouter-nya belum pernah diisi saldo.'],
            default => ['ok' => true, 'pesan' => 'Tersambung.'.($sisa ? ' Sisa batas pemakaiannya US$'.number_format(min($sisa), 2, ',', '.').'.' : '').' Saldo akunnya cuma bisa dilihat di openrouter.ai.'],
        };
    }

    /**
     * Pemakaian menurut OpenRouter sendiri. Saldo akun cuma dijawab untuk kunci pengelola, jadi biasanya kosong. Label kuncinya tidak ikut diambil.
     *
     * @return array{pesan: ?string, hari?: ?float, bulan?: ?float, batas?: ?float, sisa?: ?float, saldo?: ?float}
     */
    public function pemakaian(): array
    {
        if (! $this->isConfigured()) {
            return ['pesan' => 'Kunci OpenRouter belum diisi.'];
        }
        $minta = fn (string $ke) => rescue(fn () => Http::connectTimeout(5)->timeout(10)->withToken($this->apiKey)->acceptJson()->get("https://openrouter.ai/api/v1/$ke"), null, false);
        $r = $minta('key');
        $d = $r?->successful() ? $r->json('data') : null;
        if (! is_array($d)) {
            return ['pesan' => in_array($r?->status(), [401, 403], true) ? 'Kuncinya ditolak OpenRouter.' : 'OpenRouter belum menjawab. Coba lagi sebentar lagi.'];
        }
        $angka = fn ($x) => is_numeric($x) ? (float) $x : null;
        $s = $minta('credits');
        $s = $s?->successful() ? $s->json('data') : null;
        $isi = $angka($s['total_credits'] ?? null);

        return ['pesan' => null, 'hari' => $angka($d['usage_daily'] ?? null), 'bulan' => $angka($d['usage_monthly'] ?? null), 'batas' => $angka($d['limit'] ?? null), 'sisa' => $angka($d['limit_remaining'] ?? null),
            'saldo' => $isi === null ? null : $isi - (float) $angka($s['total_usage'] ?? 0)];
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

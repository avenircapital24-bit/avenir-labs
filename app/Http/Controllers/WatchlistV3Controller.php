<?php

namespace App\Http\Controllers;

use App\Models\AiUsageLog;
use App\Services\DataduniaAiService;
use App\Services\GeminiService;
use App\Services\WatchlistV3\WatchlistStore;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

/** Data halaman Technical Labs yang sudah dihitung di server. Aksesnya sama dengan halamannya: auth, verified, premium:watchlist. */
class WatchlistV3Controller extends Controller
{
    public function __construct(private WatchlistStore $store) {}

    public static function tesisSegera(): bool
    {
        return (bool) config('services.watchlist.tesis_coming_soon');
    }

    public static function props(?array $meta): array
    {
        $segera = self::tesisSegera();
        if ($segera) {
            unset($meta['kalibrasi'], $meta['tanggalTesis']);
        }

        return ['meta' => $meta, 'tesisSegera' => $segera, 'analisAi' => (bool) config('services.watchlist.analis_ai')];
    }

    public function data(Request $request, string $bagian): Response
    {
        return $this->kirim($request, $bagian);
    }

    public function harian(Request $request, string $jenis, string $tanggal): Response
    {
        abort_if($jenis === 'tesis' && self::tesisSegera(), 404);

        return $this->kirim($request, "$jenis/$tanggal");
    }

    public function saham(string $symbol): JsonResponse
    {
        $meta = $this->store->meta();
        abort_unless($meta !== null, 404);
        $kode = strtoupper($symbol);
        $isi = Cache::remember("watchlist-v3:{$meta['versi']}:$kode", 21600, fn () => $this->store->saham($kode, $meta['days']) ?? false);
        abort_unless($isi, 404);

        return response()->json($isi)->header('Cache-Control', 'private, max-age=600');
    }

    private function kirim(Request $request, string $nama): Response
    {
        $berkas = $this->store->baca($nama);
        abort_unless($berkas !== null, 404);
        [$isi, $etag] = $berkas;

        $respons = response('', 200, ['Content-Type' => 'application/json', 'Cache-Control' => 'private, no-cache', 'Vary' => 'Accept-Encoding']);
        $respons->setEtag($etag, true);
        if ($respons->isNotModified($request)) {
            return $respons;
        }

        return in_array('gzip', $request->getEncodings(), true)
            ? $respons->setContent($isi)->header('Content-Encoding', 'gzip')
            : $respons->setContent(gzdecode($isi));
    }

    /**
     * Analis AI di tab AI Screener. Tiap pertanyaan memakai layanan AI berbayar, jadi mati sampai dinyalakan lewat WATCHLIST_ANALIS_AI.
     * Konteks ringkas (ringkasan pasar dan kandidat teratas) dikirim halaman supaya hemat token.
     */
    public function analis(Request $request, DataduniaAiService $datadunia, GeminiService $gemini): JsonResponse
    {
        abort_unless(config('services.watchlist.analis_ai'), 404);
        $validated = $request->validate([
            'question' => ['required', 'string', 'max:1200'],
            'context' => ['nullable', 'array'],
            'context.as_of' => ['nullable', 'string', 'max:20'],
            'context.summary' => ['nullable', 'array'],
            'context.current_query' => ['nullable', 'string', 'max:700'],
            'context.rows' => ['nullable', 'array', 'max:40'],
            'context.examples' => ['nullable', 'array', 'max:20'],
            'history' => ['nullable', 'array', 'max:8'],
            'history.*.role' => ['required_with:history', 'in:user,assistant'],
            'history.*.text' => ['required_with:history', 'string', 'max:4000'],
        ]);

        @set_time_limit(90);

        $useDatadunia = $datadunia->isConfigured();
        if (!$useDatadunia && !$gemini->isConfigured()) {
            return response()->json(['message' => 'Analis AI belum dikonfigurasi di server.'], 503);
        }

        $limiterKey = 'watchlist-ai-assist:' . $request->user()->id . ':' . now()->toDateString();
        $limit = (int) config($useDatadunia ? 'services.datadunia.daily_limit' : 'services.gemini.daily_limit', 20);
        if (RateLimiter::tooManyAttempts($limiterKey, $limit)) {
            try {
                AiUsageLog::create([
                    'user_id' => $request->user()?->id,
                    'feature' => 'ai_screener',
                    'provider' => $useDatadunia ? 'datadunia' : 'gemini',
                    'model' => (string) config($useDatadunia ? 'services.datadunia.default_model' : 'services.gemini.default_model', '-'),
                    'question' => $validated['question'],
                    'status' => 'rate_limited',
                ]);
            } catch (Throwable $ignore) {}

            return response()->json(['message' => "Batas {$limit} pertanyaan Analis AI per hari sudah tercapai. Coba lagi besok."], 429);
        }
        $context = $validated['context'] ?? [];
        $examples = implode("\n", array_map(fn ($e) => '- ' . (is_string($e) ? $e : json_encode($e, JSON_UNESCAPED_UNICODE)), $context['examples'] ?? []));

        $system = <<<PROMPT
Anda adalah "Analis AI Avenir", analis saham Bursa Efek Indonesia. Jawab dalam Bahasa Indonesia yang ringkas, jelas, dan profesional.
Aturan:
- Gunakan HANYA data konteks snapshot yang diberikan. Jangan mengarang angka. Jika data tidak cukup, katakan terus terang.
- Sebut kode saham 4 huruf kapital (contoh: BBCA) agar bisa diklik pengguna.
- Bukan rekomendasi beli/jual; Skor AI (ai_prob) adalah probabilitas historis mengungguli pasar 5 sesi.
- Jika pengguna meminta mencari/menyaring saham, isi "screener_query" dengan kalimat kriteria bahasa Indonesia yang dipahami pengurai lokal, meniru gaya contoh berikut (operator <, >, <=, >=, kata "di bawah"/"di atas"/"minimal"):
{$examples}
- Jika tidak perlu menyaring, isi "screener_query" dengan string kosong.
- Singkatan uang di "answer" dan "screener_query": jt = juta, B = miliar, T = triliun (Rp5 miliar ditulis Rp5 B, Rp150 juta ditulis Rp150 jt). Jangan memakai M.
- "answer" boleh memakai **tebal** dan daftar "- " singkat. Maksimal ~180 kata.
PROMPT;

        $contextText = 'KONTEKS SNAPSHOT ' . ($context['as_of'] ?? '-') . ":\n"
            . 'Ringkasan pasar: ' . json_encode($context['summary'] ?? [], JSON_UNESCAPED_UNICODE) . "\n"
            . 'Kriteria screener aktif: ' . ($context['current_query'] ?? '-') . "\n"
            . 'Kandidat teratas hasil screener (maks 40): ' . json_encode($context['rows'] ?? [], JSON_UNESCAPED_UNICODE);

        $messages = [['role' => 'user', 'text' => $contextText], ['role' => 'assistant', 'text' => '{"answer":"Konteks diterima.","screener_query":""}']];
        foreach ($validated['history'] ?? [] as $h) {
            $messages[] = ['role' => $h['role'], 'text' => $h['text']];
        }
        $messages[] = ['role' => 'user', 'text' => $validated['question']];

        $schema = [
            'type' => 'OBJECT',
            'properties' => [
                'answer' => ['type' => 'STRING'],
                'screener_query' => ['type' => 'STRING'],
            ],
            'required' => ['answer', 'screener_query'],
        ];

        $startedAt = microtime(true);
        try {
            $result = $useDatadunia
                ? $datadunia->generateJson($system, $messages)
                : $gemini->generateJson($system, $messages, $schema);
        } catch (Throwable $e) {
            $rate = $e->getMessage() === 'rate_limited';
            $latencyMs = (int) round((microtime(true) - $startedAt) * 1000);
            try {
                AiUsageLog::create([
                    'user_id' => $request->user()?->id,
                    'feature' => 'ai_screener',
                    'provider' => $useDatadunia ? 'datadunia' : 'gemini',
                    'model' => (string) config($useDatadunia ? 'services.datadunia.default_model' : 'services.gemini.default_model', '-'),
                    'question' => $validated['question'],
                    'answer' => mb_substr($e->getMessage(), 0, 500),
                    'status' => $rate ? 'rate_limited' : 'error',
                    'latency_ms' => $latencyMs,
                ]);
            } catch (Throwable $ignore) {}

            return response()->json([
                'message' => $rate ? 'Kuota Analis AI sedang penuh. Coba lagi sebentar lagi.' : 'Analis AI sedang tidak tersedia. Gunakan kotak kriteria di atas.',
            ], $rate ? 429 : 502);
        }

        $latencyMs = (int) round((microtime(true) - $startedAt) * 1000);
        $meta = $result['_meta'] ?? [];
        $answer = (string) ($result['answer'] ?? '');
        $screenerQuery = trim((string) ($result['screener_query'] ?? ''));

        try {
            AiUsageLog::create([
                'user_id' => $request->user()?->id,
                'feature' => 'ai_screener',
                'provider' => (string) ($meta['provider'] ?? ($useDatadunia ? 'datadunia' : 'gemini')),
                'model' => (string) ($meta['model'] ?? config($useDatadunia ? 'services.datadunia.default_model' : 'services.gemini.default_model', '-')),
                'prompt_tokens' => (int) ($meta['prompt_tokens'] ?? 0),
                'completion_tokens' => (int) ($meta['completion_tokens'] ?? 0),
                'total_tokens' => (int) ($meta['total_tokens'] ?? 0),
                'question' => $validated['question'],
                'answer' => $answer,
                'screener_query' => $screenerQuery !== '' ? mb_substr($screenerQuery, 0, 700) : null,
                'status' => 'ok',
                'latency_ms' => $latencyMs,
            ]);
        } catch (Throwable $ignore) {}

        RateLimiter::hit($limiterKey, 86400);

        return response()->json([
            'answer' => $answer,
            'screener_query' => $screenerQuery,
            'remaining' => max(0, $limit - RateLimiter::attempts($limiterKey)),
        ]);
    }
}

<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;

class InvezgoApiService
{
    protected string $apiKey;
    protected string $baseUrl;
    protected int $lastResponseStatus = 200;
    protected int $consecutive429Count = 0;
    protected int $consecutive401Count = 0;

    public function __construct()
    {
        $this->apiKey  = (string)config('services.invezgo.api_key', env('INVEZGO_API_KEY', ''));
        $this->baseUrl = rtrim((string)config('services.invezgo.base_url', env('INVEZGO_BASE_URL', 'https://api.invezgo.com')), '/');
    }

    public function getLastResponseStatus(): int
    {
        return $this->lastResponseStatus;
    }

    public function getConsecutive429Count(): int
    {
        return $this->consecutive429Count;
    }

    public function getConsecutive401Count(): int
    {
        return $this->consecutive401Count;
    }

    public function resetConsecutive429Count(): void
    {
        $this->consecutive429Count = 0;
    }

    public function resetConsecutive401Count(): void
    {
        $this->consecutive401Count = 0;
    }

    /**
     * Ambil data broker summary untuk single emiten pada tanggal tertentu atau rentang tanggal.
     *
     * Endpoint: GET /analysis/summary/stock/{code}?from=YYYY-MM-DD&to=YYYY-MM-DD&investor=all&market=RG
     *
     * @param string $symbol Kode emiten (e.g. BBCA, BMSR)
     * @param string $fromDate Format YYYY-MM-DD
     * @param string $toDate Format YYYY-MM-DD (jika sama dengan $fromDate berarti 1 hari)
     * @param string $investor Filter investor: all, f, d (default: all)
     * @param string $market Jenis pasar: RG, NG, TN (default: RG)
     * @return array Array of normalized rows ready for broker_summaries table
     */
    public function fetchBrokerSummary(
        string $symbol,
        string $fromDate,
        string $toDate,
        string $investor = 'all',
        string $market = 'RG'
    ): array {
        $cleanSymbol = strtoupper(trim(str_replace(['.JK', '.jk'], '', $symbol)));
        if (empty($cleanSymbol) || empty($this->apiKey)) {
            return [];
        }

        $marketStr = strtoupper(trim($market));

        // Invezgo API backend: Pasar Reguler ('RG') menggunakan 1 token per request.
        // Jika diset 'ALL' atau kosong, prioritaskan pasar Reguler ('RG') demi efisiensi kuota token.
        if ($marketStr === 'ALL' || empty($marketStr)) {
            $marketStr = 'RG';
        }

        $url = "{$this->baseUrl}/analysis/summary/stock/{$cleanSymbol}";

        try {
            $response = Http::withToken($this->apiKey)
                ->timeout(20)
                ->retry(
                    2,
                    500,
                    fn($exception) => !($exception instanceof \Illuminate\Http\Client\RequestException && $exception->response?->status() === 401),
                    throw: false
                )
                ->get($url, [
                    'from'     => $fromDate,
                    'to'       => $toDate,
                    'investor' => $investor,
                    'market'   => $marketStr,
                ]);

            // Log API request to api_sync_logs for quota tracking
            try {
                \Illuminate\Support\Facades\DB::table('api_sync_logs')->insert([
                    'provider'     => 'invezgo',
                    'endpoint'     => "/analysis/summary/stock/{$cleanSymbol}",
                    'status'       => $response->successful() ? 'success' : ($response->status() === 204 ? 'no_data' : 'error'),
                    'credits_used' => 1,
                    'started_at'   => now(),
                    'completed_at' => now(),
                    'created_at'   => now(),
                    'updated_at'   => now(),
                ]);
            } catch (\Throwable $logEx) {}

            $this->lastResponseStatus = $response->status();

            if ($response->status() === 204) {
                // Hari libur / weekend / no trading data
                $this->consecutive429Count = 0;
                $this->consecutive401Count = 0;
                return [];
            }

            if ($response->successful()) {
                $this->consecutive429Count = 0;
                $this->consecutive401Count = 0;
                $data = $response->json();
                if (!is_array($data)) {
                    return [];
                }

                $rows = [];
                foreach ($data as $item) {
                    $brokerCode = strtoupper(trim($item['code'] ?? ''));
                    if (empty($brokerCode)) {
                        continue;
                    }

                    // Invezgo buy_volume & sell_volume dalam satuan lembar saham -> konversi ke lot (/ 100)
                    $buyVolLembar  = (float)($item['buy_volume'] ?? 0);
                    $sellVolLembar = (float)($item['sell_volume'] ?? 0);

                    $rows[] = [
                        'kode'        => $cleanSymbol,
                        'date'        => $fromDate,
                        'broker_code' => $brokerCode,
                        'market'      => $marketStr,
                        'buy_value'   => (float)($item['buy_value'] ?? 0),
                        'buy_lot'     => round($buyVolLembar / 100, 2),
                        'buy_freq'    => (int)($item['buy_freq'] ?? 0),
                        'buy_avg'     => isset($item['buy_avg']) && $item['buy_avg'] !== null && $item['buy_avg'] !== '' ? round((float)$item['buy_avg'], 2) : null,
                        'sell_value'  => (float)($item['sell_value'] ?? 0),
                        'sell_lot'    => round($sellVolLembar / 100, 2),
                        'sell_freq'   => (int)($item['sell_freq'] ?? 0),
                        'sell_avg'    => isset($item['sell_avg']) && $item['sell_avg'] !== null && $item['sell_avg'] !== '' ? round((float)$item['sell_avg'], 2) : null,
                    ];
                }

                return $rows;
            }

            if ($response->status() === 401) {
                $this->consecutive401Count++;
                Log::warning("InvezgoApiService: Unauthorized / Session expired (401) for {$cleanSymbol}. Consecutive 401: {$this->consecutive401Count}");
            } elseif ($response->status() === 429) {
                $this->consecutive429Count++;
                Log::warning("InvezgoApiService: Quota / Rate limit exceeded (429) for {$cleanSymbol}. Consecutive 429: {$this->consecutive429Count}");
            } else {
                Log::error("InvezgoApiService error [{$response->status()}] for {$cleanSymbol}: " . $response->body());
            }

            return [];

        } catch (\Throwable $e) {
            Log::error("InvezgoApiService exception for {$cleanSymbol}: " . $e->getMessage());
            return [];
        }
    }
}

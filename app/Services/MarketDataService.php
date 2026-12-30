<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class MarketDataService
{
    protected $apiKey;
    protected $apiHost;

    public function __construct()
    {
        $this->apiKey = KunciApi::nilai('rapidapi');
        $this->apiHost = env('RAPIDAPI_HOST', 'yahoo-finance166.p.rapidapi.com');
    }

    /**
     * Fetch quotes and intraday chart data for a given list of symbols.
     * 
     * @param array $symbols Example: ['BBRI.JK', '^JKSE', 'IDR=X']
     * @return array
     */
    public function getQuotes(array $symbols)
    {
        $results = [];
        
        try {
            // Using Http::pool to fetch all symbols concurrently from Yahoo Finance Public API
            $responses = \Illuminate\Support\Facades\Http::pool(function (\Illuminate\Http\Client\Pool $pool) use ($symbols) {
                foreach ($symbols as $sym) {
                    $pool->as($sym)->withHeaders([
                        'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36',
                    ])->get("https://query2.finance.yahoo.com/v8/finance/chart/" . urlencode($sym));
                }
            });

            foreach ($responses as $sym => $response) {
                if ($response instanceof \Illuminate\Http\Client\Response && $response->successful()) {
                    $data = $response->json();
                    $meta = $data['chart']['result'][0]['meta'] ?? null;
                    if ($meta) {
                        $price = $meta['regularMarketPrice'] ?? 0;
                        $prevClose = $meta['chartPreviousClose'] ?? $price;
                        $change = $price - $prevClose;
                        $changePercent = $prevClose != 0 ? ($change / $prevClose) * 100 : 0;
                        
                        // Extract intraday data points
                        $closes = $data['chart']['result'][0]['indicators']['quote'][0]['close'] ?? [];
                        
                        $chartPoints = [];
                        foreach ($closes as $c) {
                            if ($c !== null) {
                                $chartPoints[] = round($c, 2);
                            }
                        }
                        
                        // Subsample to max ~60 points to keep payload small
                        $subsampled = [];
                        if (count($chartPoints) > 0) {
                            $step = max(1, floor(count($chartPoints) / 60));
                            for ($i = 0; $i < count($chartPoints); $i += $step) {
                                $subsampled[] = $chartPoints[$i];
                            }
                        }
                        
                        $results[$sym] = [
                            'symbol' => $sym,
                            'price' => $price,
                            'prevClose' => $prevClose,
                            'change' => round($change, 2),
                            'changePercent' => round($changePercent, 2),
                            'name' => $meta['shortName'] ?? str_replace('.JK', '', $sym),
                            'chartData' => $subsampled,
                        ];
                        continue;
                    }
                }
                
                // Static fallback if specific symbol fails
                $results[$sym] = [
                    'symbol' => $sym,
                    'price' => 0,
                    'prevClose' => 0,
                    'change' => 0,
                    'changePercent' => 0,
                    'name' => str_replace('.JK', '', $sym),
                    'chartData' => [],
                ];
            }
        } catch (\Exception $e) {
            Log::error('Exception in Yahoo Finance Public API: ' . $e->getMessage());
            // Hardcode base defaults if everything fails
            foreach ($symbols as $sym) {
                $results[$sym] = [
                    'symbol' => $sym,
                    'price' => 0,
                    'prevClose' => 0,
                    'change' => 0,
                    'changePercent' => 0,
                    'name' => str_replace('.JK', '', $sym),
                    'chartData' => [],
                ];
            }
        }

        // Apply specific naming overrides for market summary
        if (isset($results['^JKSE'])) $results['^JKSE']['name'] = 'IHSG';
        if (isset($results['IDR=X'])) $results['IDR=X']['name'] = 'USD/IDR';
        if (isset($results['GC=F'])) $results['GC=F']['name'] = 'Gold';
        if (isset($results['BZ=F'])) $results['BZ=F']['name'] = 'Oil';

        return $results;
    }

    /**
     * Fetch historical OHLC data for a specific symbol and timeframe.
     */
    public function getHistoricalData($symbol, $range = '1D', bool $dailyImport = false)
    {
        // Auto-format symbol for IDX stocks if needed
        $cleanSymbol = strtoupper(trim($symbol));
        if (in_array($cleanSymbol, ['IHSG', 'JKSE', '^JKSE', 'COMPOSITE', 'IDX:COMPOSITE'], true)) {
            $formattedSymbol = '^JKSE';
        } elseif (!str_contains($cleanSymbol, '.') && !str_contains($cleanSymbol, '^') && !str_contains($cleanSymbol, '=')) {
            $formattedSymbol = $cleanSymbol . '.JK';
        } else {
            $formattedSymbol = $cleanSymbol;
        }

        // Map UI range to Yahoo API interval
        $intervalMap = [
            '1D' => '5m',
            '1W' => '15m',
            '1M' => '1d',
            '3M' => '1d',
            '6M' => '1d',
            'YTD' => '1d',
            '1Y' => '1d',
            '3Y' => '1wk',
            '5Y' => '1wk',
        ];
        
        // Map UI range to Yahoo API range
        $yahooRangeMap = [
            '1D' => '1d',
            '1W' => '5d',
            '1M' => '1mo',
            '3M' => '3mo',
            '6M' => '6mo',
            'YTD' => 'ytd',
            '1Y' => '1y',
            '3Y' => '3y',
            '5Y' => '5y',
        ];

        $interval = $dailyImport ? '1d' : ($intervalMap[$range] ?? '1d');
        $yahooRange = $yahooRangeMap[$range] ?? '1mo';

        $startedAt = now();

        // 1. Try Yahoo Finance Public Query API
        try {
            $endpointUrl = "https://query2.finance.yahoo.com/v8/finance/chart/" . urlencode($formattedSymbol);
            $response = \Illuminate\Support\Facades\Http::withHeaders([
                'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36',
            ])->timeout(8)->get($endpointUrl, [
                'range' => $yahooRange,
                'interval' => $interval,
            ]);

            if ($response->successful()) {
                $payload = $response->json();
                if ($dailyImport && data_get($payload, 'chart.result.0.meta.dataGranularity') !== '1d') {
                    return ['points' => [], 'prevClose' => 0];
                }
                $volumeMultiplier = ($formattedSymbol === '^JKSE') ? 100 : 1;
                $parsed = $this->parseYahooChartResponse($payload, $volumeMultiplier);
                if (!empty($parsed['points'])) {
                    $this->logApiSync('yahoo_finance', $formattedSymbol, 'success', 0, "Fetch chart intraday/history ($range) OK");
                    return $parsed;
                } else {
                    $this->logApiSync('yahoo_finance', $formattedSymbol, 'warning', 0, "Respons JSON Yahoo Finance Public kosong/tanpa data points");
                }
            } else {
                $this->logApiSync('yahoo_finance', $formattedSymbol, 'error', 0, "HTTP " . $response->status() . " dari Yahoo Finance Public");
            }
        } catch (\Exception $e) {
            Log::warning("Public Yahoo Query failed for $formattedSymbol: " . $e->getMessage());
            $this->logApiSync('yahoo_finance', $formattedSymbol, 'error', 0, "Public Yahoo Query Exception: " . $e->getMessage());
        }

        // 2. Fallback to RapidAPI Yahoo Finance if API Key is configured
        if (!$dailyImport && !empty($this->apiKey)) {
            try {
                $rapidEndpoint = "https://{$this->apiHost}/api/stock/get-histories?symbol=" . urlencode($formattedSymbol);
                $rapidResponse = \Illuminate\Support\Facades\Http::withHeaders([
                    'X-RapidAPI-Key' => $this->apiKey,
                    'X-RapidAPI-Host' => $this->apiHost,
                    'User-Agent' => 'Mozilla/5.0',
                ])->timeout(10)->get("https://{$this->apiHost}/api/stock/get-histories", [
                    'symbol' => $formattedSymbol,
                    'region' => 'ID',
                ]);

                if ($rapidResponse->successful()) {
                    $volumeMultiplier = ($formattedSymbol === '^JKSE') ? 100 : 1;
                    $parsed = $this->parseYahooChartResponse($rapidResponse->json(), $volumeMultiplier);
                    if (!empty($parsed['points'])) {
                        $this->logApiSync('rapidapi_yahoo', $formattedSymbol, 'success', 1, "Fetch RapidAPI Yahoo Finance ($range) OK");
                        return $parsed;
                    } else {
                        $this->logApiSync('rapidapi_yahoo', $formattedSymbol, 'warning', 1, "Data RapidAPI Yahoo Finance kosong untuk {$formattedSymbol}");
                    }
                } else {
                    $this->logApiSync('rapidapi_yahoo', $formattedSymbol, 'error', 0, "RapidAPI HTTP " . $rapidResponse->status() . ": " . KunciApi::untukLog($rapidResponse->body(), $this->apiKey, 150));
                }
            } catch (\Exception $e) {
                Log::error("RapidAPI Yahoo Finance failed for $formattedSymbol: " . KunciApi::untukLog($e->getMessage(), $this->apiKey));
                $this->logApiSync('rapidapi_yahoo', $formattedSymbol, 'error', 0, "RapidAPI Exception: " . KunciApi::untukLog($e->getMessage(), $this->apiKey));
            }
        }

        return [
            'points' => [],
            'prevClose' => 0
        ];
    }

    /**
     * Helper to log API sync requests into api_sync_logs table.
     */
    protected function logApiSync(string $provider, string $endpoint, string $status, int $credits = 0, ?string $errorMessage = null)
    {
        try {
            \Illuminate\Support\Facades\DB::table('api_sync_logs')->insert([
                'provider'      => $provider,
                'endpoint'      => $endpoint,
                'status'        => $status,
                'credits_used'  => $credits,
                'started_at'    => now(),
                'completed_at'  => now(),
                'error_message' => $errorMessage,
                'created_at'    => now(),
                'updated_at'    => now(),
            ]);
        } catch (\Throwable $e) {
            Log::warning("Failed to write ApiSyncLog: " . KunciApi::untukLog($e->getMessage(), $this->apiKey));
        }
    }

    /**
     * Helper to parse standard Yahoo Finance chart JSON response structure.
     */
    protected function parseYahooChartResponse($data, int $volumeMultiplier = 1)
    {
        $result = $data['chart']['result'][0] ?? null;
        if (!$result) {
            return ['points' => [], 'prevClose' => 0];
        }

        $quote = $result['indicators']['quote'][0] ?? [];
        $closes = $quote['close'] ?? [];
        $opens = $quote['open'] ?? [];
        $highs = $quote['high'] ?? [];
        $lows = $quote['low'] ?? [];
        $volumes = $quote['volume'] ?? [];
        $timestamps = $result['timestamp'] ?? [];
        
        $meta = $result['meta'] ?? [];
        $prevClose = $meta['chartPreviousClose'] ?? ($closes[0] ?? 0);

        $points = [];
        foreach ($closes as $i => $c) {
            if ($c !== null) {
                $points[] = [
                    'time' => $timestamps[$i] ?? null,
                    'open' => round($opens[$i] ?? $c, 2),
                    'high' => round($highs[$i] ?? $c, 2),
                    'low' => round($lows[$i] ?? $c, 2),
                    'close' => round($c, 2),
                    'volume' => (int) round((float) ($volumes[$i] ?? 0)) * $volumeMultiplier,
                ];
            }
        }

        // Subsample if there are more than 1500 data points for performance
        if (count($points) > 1500) {
            $step = max(1, floor(count($points) / 300));
            $subsampled = [];
            for ($i = 0; $i < count($points); $i += $step) {
                $subsampled[] = $points[$i];
            }
            $points = $subsampled;
        }

        return [
            'points' => $points,
            'prevClose' => $prevClose,
        ];
    }
}

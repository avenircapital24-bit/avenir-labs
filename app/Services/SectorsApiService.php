<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Http\Client\Pool;
use App\Models\ApiSyncLog;
use App\Models\MarketSnapshot;
use Carbon\Carbon;

class SectorsApiService
{
    protected array $apiKeys = [];
    protected int $currentKeyIndex = 0;
    protected string $baseUrl = 'https://api.sectors.app/v2';

    public function __construct()
    {
        $keys = [
            KunciApi::nilai('sectors'),
            KunciApi::nilai('sectors_2'),
            KunciApi::nilai('sectors_3'),
        ];
        // Filter out empty keys
        $this->apiKeys = array_values(array_filter($keys));
        
        if (empty($this->apiKeys)) {
            Log::warning('SectorsApiService: No API keys configured.');
        }
    }

    protected function headers(): array
    {
        $key = $this->apiKeys[$this->currentKeyIndex] ?? '';
        return ['Authorization' => $key];
    }

    /** Balasan Sectors bisa menyebut kunci yang dikirim. */
    private function aman(?string $pesan): ?string
    {
        return KunciApi::untukLog($pesan, $this->apiKeys);
    }

    protected function rotateKey(): bool
    {
        if ($this->currentKeyIndex < count($this->apiKeys) - 1) {
            $this->currentKeyIndex++;
            Log::info("SectorsApiService: Rotating to API Key index {$this->currentKeyIndex}");
            return true;
        }
        return false;
    }

    protected function isLimitExceeded(?\Illuminate\Http\Client\Response $response): bool
    {
        if (!$response) return false;
        return $response->status() === 429 || str_contains($response->body(), 'monthly_limit_exceeded');
    }

    protected function executeWithRotation(\Closure $requestCallback)
    {
        $attempts = 0;
        $maxAttempts = max(1, count($this->apiKeys));

        while ($attempts < $maxAttempts) {
            $attempts++;
            $response = $requestCallback();
            
            if (is_array($response)) {
                $limitExceeded = false;
                foreach ($response as $res) {
                    if ($this->isLimitExceeded($res)) {
                        $limitExceeded = true;
                        break;
                    }
                }
                if ($limitExceeded) {
                    if (!$this->rotateKey()) {
                        Log::warning("SectorsApiService: All API keys exhausted.");
                        return null;
                    }
                    continue;
                }
                return $response;
            }
            
            if ($this->isLimitExceeded($response)) {
                if (!$this->rotateKey()) {
                    Log::warning("SectorsApiService: All API keys exhausted.");
                    return null;
                }
                continue;
            }
            
            return $response;
        }

        Log::warning("Sectors API Limit Exceeded after {$maxAttempts} attempts.");
        return null;
    }

    /**
     * Fetch index daily prices for IHSG, LQ45, IDX30.
     * Returns array of formatted snapshot rows ready for upsert.
     */
    public function fetchIndexSnapshots(): array
    {
        $start = now()->subDays(45)->format('Y-m-d');
        $end   = now()->format('Y-m-d');

        $indices = [
            'ihsg'  => 'IHSG',
            'lq45'  => 'LQ45',
            'idx30' => 'IDX30',
        ];

        $results = [];
        $creditsUsed = 0;
        $startedAt = now();

        try {
            $responses = $this->executeWithRotation(function () use ($indices, $start, $end) {
                return Http::pool(function (Pool $pool) use ($indices, $start, $end) {
                    foreach ($indices as $code => $label) {
                        $pool->as($code)
                            ->withHeaders($this->headers())
                            ->timeout(10)
                            ->get("{$this->baseUrl}/index-daily/{$code}/", [
                                'start' => $start,
                                'end'   => $end,
                            ]);
                    }
                });
            });

            foreach ($indices as $code => $label) {
                $response = $responses[$code] ?? null;

                if ($response && $response->successful()) {
                    $data = $response->json();
                    $creditsUsed++;

                    if (!is_array($data) || count($data) < 2) {
                        continue;
                    }

                    // Build sparkline from last 30 data points
                    $sparkline = array_map(fn($r) => $r['price'], $data);

                    $latest   = $data[count($data) - 1];
                    $previous = $data[count($data) - 2];

                    $price     = (float) ($latest['price'] ?? 0);
                    $prevPrice = (float) ($previous['price'] ?? $price);
                    $changeAbs = $price - $prevPrice;
                    $changePct = $prevPrice > 0 ? (($price - $prevPrice) / $prevPrice) * 100 : 0;

                    // YTD: hitung dari harga awal tahun jika ada
                    $ytdPct = null;
                    $currentYear = now()->year;
                    $ytdEntry = collect($data)->first(
                        fn($r) => str_starts_with($r['date'], (string) $currentYear)
                    );
                    if ($ytdEntry) {
                        $ytdBase = (float) $ytdEntry['price'];
                        $ytdPct  = $ytdBase > 0 ? (($price - $ytdBase) / $ytdBase) * 100 : null;
                    }

                    $results[] = [
                        'date'             => $latest['date'],
                        'symbol_or_metric' => $label,
                        'value'            => $price,
                        'change_abs'       => $changeAbs,
                        'change_pct'       => $changePct,
                        'ytd_pct'          => $ytdPct,
                        'sparkline_json'   => $sparkline, // raw array — model cast handles json_encode
                        'source'           => 'sectors_api',
                        'last_sync'        => now(),
                    ];
                } else {
                    Log::warning("SectorsApiService: failed to fetch index [{$code}]", [
                        'status' => $response?->status(),
                        'body'   => $this->aman($response?->body()),
                    ]);
                }
            }
        } catch (\Throwable $e) {
            Log::error('SectorsApiService::fetchIndexSnapshots exception: ' . $this->aman($e->getMessage()));
            $this->logSync('index_daily', 'failed', $creditsUsed, $startedAt, $e->getMessage());
            throw $e;
        }

        $this->logSync('index_daily', 'success', $creditsUsed, $startedAt);

        return $results;
    }

    public function fetchSectorIndices(): array
    {
        $start = now()->subDays(2)->format('Y-m-d');
        $end   = now()->format('Y-m-d');

        // Map IDX sector codes to human readable names expected by DeskBrief
        $indices = [
            'idxfinance' => 'Banking',
            'idxtechno'  => 'Technology',
            'idxhealth'  => 'Healthcare',
            'idxprop'    => 'Property',
            'idxenergy'  => 'Energy',
            'idxbasic'   => 'Basic Materials',
            'idxcycli'   => 'Cons. Discretionary',
            'idxnoncyc'  => 'Cons. Staples',
            'idxtrans'   => 'Transportation',
            'idxindust'  => 'Industrial',
            'idxinfra'   => 'Infrastructure',
        ];

        $results = [];
        $creditsUsed = 0;
        $startedAt = now();

        try {
            $responses = $this->executeWithRotation(function () use ($indices, $start, $end) {
                return Http::pool(function (Pool $pool) use ($indices, $start, $end) {
                    foreach (array_keys($indices) as $code) {
                        $pool->as($code)
                            ->withHeaders($this->headers())
                            ->timeout(10)
                            ->get("{$this->baseUrl}/index-daily/{$code}/", [
                                'start' => $start,
                                'end'   => $end,
                            ]);
                    }
                });
            });

            foreach ($indices as $code => $label) {
                $response = $responses[$code] ?? null;

                if ($response && $response->successful()) {
                    $data = $response->json();
                    $creditsUsed++;

                    if (!is_array($data) || count($data) < 2) {
                        continue;
                    }

                    $latest   = $data[count($data) - 1];
                    $previous = $data[count($data) - 2];

                    $price     = (float) ($latest['price'] ?? 0);
                    $prevPrice = (float) ($previous['price'] ?? $price);
                    $changePct = $prevPrice > 0 ? (($price - $prevPrice) / $prevPrice) * 100 : 0;

                    $results[] = [
                        'date'   => $latest['date'],
                        'sector' => $label,
                        'return_1d' => round($changePct, 2),
                    ];
                } else {
                    Log::warning("SectorsApiService: failed to fetch sector index [{$code}]", [
                        'status' => $response?->status(),
                        'body'   => $this->aman($response?->body()),
                    ]);
                }
            }
        } catch (\Throwable $e) {
            Log::error('SectorsApiService::fetchSectorIndices exception: ' . $this->aman($e->getMessage()));
            $this->logSync('sector_daily', 'failed', $creditsUsed, $startedAt, $e->getMessage());
            throw $e;
        }

        $this->logSync('sector_daily', 'success', $creditsUsed, $startedAt);

        return $results;
    }

    /**
     * Fetch top gainers & losers for today (1d period).
     * Returns ['gainers' => [...], 'losers' => [...]]
     */
    public function fetchTopMovers(): array
    {
        $startedAt = now();

        try {
            // Endpoint: GET /v2/companies/top-changes/
            // Response structure: { top_gainers: { 1d: [...] }, top_losers: { 1d: [...] } }
            $response = $this->executeWithRotation(function () {
                return Http::withHeaders($this->headers())
                    ->timeout(10)
                    ->get("{$this->baseUrl}/companies/top-changes/", [
                        'classifications' => 'top_gainers,top_losers',
                    ]);
            });

            if ($response && $response->successful()) {
                $this->logSync('top_changes', 'success', 1, $startedAt);
                $data = $response->json();

                // Parse nested structure: { top_gainers: { 1d: [{symbol, price_change, ...}] } }
                $gainers = $data['top_gainers']['1d'] ?? [];
                $losers  = $data['top_losers']['1d']  ?? [];

                // Normalize field: price_change is decimal (0.05 = 5%), convert to pct
                $normalize = function (array $items): array {
                    return array_map(function ($item) {
                        return [
                            'symbol'     => str_replace('.JK', '', $item['symbol'] ?? ''),
                            'name'       => $item['name'] ?? '',
                            'price_pct'  => round(($item['price_change'] ?? 0) * 100, 2),
                            'last_close' => $item['last_close_price'] ?? null,
                        ];
                    }, $items);
                };

                return [
                    'gainers' => array_slice($normalize($gainers), 0, 20),
                    'losers'  => array_slice($normalize($losers),  0, 20),
                ];
            }

            $this->logSync('top_changes', 'failed', 0, $startedAt, $response ? $response->body() : 'Null response');
        } catch (\Throwable $e) {
            Log::error('SectorsApiService::fetchTopMovers exception: ' . $this->aman($e->getMessage()));
            $this->logSync('top_changes', 'failed', 1, $startedAt, $e->getMessage());
            throw $e;
        }

        return ['gainers' => [], 'losers' => []];
    }

    /**
     * Fetch most traded stocks for today.
     */
    public function fetchMostTraded(): array
    {
        $startedAt = now();
        $today     = now()->format('Y-m-d');

        try {
            $response = $this->executeWithRotation(function () use ($today) {
                return Http::withHeaders($this->headers())
                    ->timeout(10)
                    ->get("{$this->baseUrl}/most-traded/", [
                        'start' => $today,
                        'end'   => $today,
                    ]);
            });

            if ($response && $response->successful()) {
                $this->logSync('most_traded', 'success', 1, $startedAt);
                $data = $response->json();

                // API returns keyed by date
                $dayData = $data[$today] ?? (is_array($data) ? array_values($data)[0] ?? [] : []);
                return array_slice($dayData, 0, 10);
            }

            $this->logSync('most_traded', 'failed', 0, $startedAt, $response ? $response->body() : 'Null response');
        } catch (\Throwable $e) {
            Log::error('SectorsApiService::fetchMostTraded exception: ' . $this->aman($e->getMessage()));
            $this->logSync('most_traded', 'failed', 1, $startedAt, $e->getMessage());
            throw $e;
        }

        return [];
    }

    /**
     * Fetch top brokers for a specific date and criteria.
     */
    public function fetchTopBrokers(?string $date = null, string $metric = 'net', string $origin = 'all', string $cohort = 'all', int $nBrokers = 200): array
    {
        $params = [
            'metric' => $metric,
            'origin' => $origin,
            'cohort' => $cohort,
            'n_brokers' => $nBrokers,
        ];
        if ($date) {
            $params['date'] = $date;
        }
        try {
            $response = $this->executeWithRotation(function () use ($params) {
                return Http::withHeaders($this->headers())
                    ->timeout(10)
                    ->get("{$this->baseUrl}/brokers/top/", $params);
            });
            
            if ($response && $response->successful()) {
                $data = $response->json();
                if (isset($data['results']) && is_array($data['results'])) return $data['results'];
                if (isset($data['data']) && is_array($data['data'])) return $data['data'];
                if (is_array($data)) return $data;
            }
        } catch (\Throwable $e) {
            Log::error('fetchTopBrokers exception: ' . $this->aman($e->getMessage()));
        }
        return [];
    }

    /**
     * Fetch companies universe.
     */
    public function fetchCompaniesUniverse(string $indexName = 'LQ45', int $limit = 200): array
    {
        $params = [
            'where' => "indices in ['{$indexName}']",
            'order_by' => '-market_cap',
            'limit' => $limit,
        ];
        try {
            $response = $this->executeWithRotation(function () use ($params) {
                return Http::withHeaders($this->headers())
                    ->timeout(15)
                    ->get("{$this->baseUrl}/companies/", $params);
            });
            
            if ($response && $response->successful()) {
                $data = $response->json();
                if (isset($data['results']) && is_array($data['results'])) return $data['results'];
                if (isset($data['data']) && is_array($data['data'])) return $data['data'];
                if (is_array($data) && count($data) > 0 && !isset($data['results'])) return $data;
            }
        } catch (\Throwable $e) {
            Log::error('fetchCompaniesUniverse exception: ' . $this->aman($e->getMessage()));
        }
        return [];
    }

    /**
     * Fetch full company report (including financials, historical_financials, historical_financial_ratio) for a ticker symbol.
     */
    public function fetchCompanyReport(string $symbol): array
    {
        $startedAt = now();
        $cleanSymbol = strtoupper(str_replace('.JK', '', trim($symbol)));

        try {
            $response = $this->executeWithRotation(function () use ($cleanSymbol) {
                return Http::withHeaders($this->headers())
                    ->timeout(15)
                    ->get("{$this->baseUrl}/company/report/{$cleanSymbol}/");
            });

            if ($response && $response->successful()) {
                $this->logSync('company_report', 'success', 1, $startedAt);
                return $response->json() ?? [];
            }

            $this->logSync('company_report', 'failed', 0, $startedAt, $response ? $response->body() : 'Null response / limit exceeded');
        } catch (\Throwable $e) {
            Log::error("SectorsApiService::fetchCompanyReport exception for {$cleanSymbol}: " . $this->aman($e->getMessage()));
            $this->logSync('company_report', 'failed', 1, $startedAt, $e->getMessage());
        }

        return [];
    }

    /**
     * Fetch quarterly financials for a ticker symbol.
     */
    public function fetchCompanyQuarterlyFinancials(string $symbol, int $nQuarters = 20): array
    {
        $startedAt = now();
        $cleanSymbol = strtoupper(str_replace('.JK', '', trim($symbol)));

        try {
            $response = $this->executeWithRotation(function () use ($cleanSymbol, $nQuarters) {
                return Http::withHeaders($this->headers())
                    ->timeout(15)
                    ->get("{$this->baseUrl}/financials/quarterly/{$cleanSymbol}/", [
                        'n_quarters' => $nQuarters,
                    ]);
            });

            if ($response && $response->successful()) {
                $this->logSync('company_quarterly_financials', 'success', 1, $startedAt);
                return $response->json() ?? [];
            }

            $this->logSync('company_quarterly_financials', 'failed', 0, $startedAt, $response ? $response->body() : 'Null response / limit exceeded');
        } catch (\Throwable $e) {
            Log::error("SectorsApiService::fetchCompanyQuarterlyFinancials exception for {$cleanSymbol}: " . $this->aman($e->getMessage()));
            $this->logSync('company_quarterly_financials', 'failed', 1, $startedAt, $e->getMessage());
        }

        return [];
    }

    /**
     * Fetch 5-year financials (Annual & Quarterly) for a ticker symbol and persist to emiten_financials & master_stocks.
     */
    public function syncCompanyFinancials(string $symbol): int
    {
        $cleanSymbol = strtoupper(str_replace('.JK', '', trim($symbol)));
        $savedCount = 0;

        // 1. Annual Financials (via company report)
        $report = $this->fetchCompanyReport($cleanSymbol);
        if (!empty($report) && isset($report['financials'])) {
            $finObj = $report['financials'];
            $historicalFin = $finObj['historical_financials'] ?? [];
            $historicalEps = collect($finObj['historical_eps'] ?? [])->keyBy('year');

            foreach ($historicalFin as $row) {
                $year = isset($row['year']) ? (int) $row['year'] : null;
                if (!$year) continue;

                $eps = $historicalEps->get((string)$year)['eps'] ?? null;
                if ($eps === null && !empty($row['outstanding_shares']) && isset($row['earnings'])) {
                    $eps = (float)$row['earnings'] / (float)$row['outstanding_shares'];
                }

                $bvps = $row['bvps'] ?? (!empty($row['outstanding_shares']) && !empty($row['total_equity'])
                    ? ((float)$row['total_equity'] / (float)$row['outstanding_shares'])
                    : null);

                \Illuminate\Support\Facades\DB::table('emiten_financials')->updateOrInsert(
                    [
                        'kode'        => $cleanSymbol,
                        'period_type' => 'Annual',
                        'period'      => 'FY',
                        'year'        => $year,
                    ],
                    [
                        'quarter'              => null,
                        'currency'             => 'IDR',
                        'unit'                 => 'billion',
                        'revenue'              => $row['revenue'] ?? null,
                        'gross_profit'         => $row['gross_profit'] ?? null,
                        'operating_profit'     => $row['operating_pnl'] ?? $row['ebit'] ?? null,
                        'ebitda'               => $row['ebitda'] ?? null,
                        'profit_before_tax'    => $row['earnings_before_tax'] ?? null,
                        'net_profit'           => $row['earnings'] ?? null,
                        'net_profit_parent'    => $row['earnings_parent'] ?? $row['net_profit_parent'] ?? null,
                        'eps'                  => $eps,
                        'total_assets'         => $row['total_assets'] ?? null,
                        'cash_and_equivalents' => $row['cash_and_equivalents'] ?? $row['cash_only'] ?? null,
                        'inventory'            => $row['inventory'] ?? null,
                        'total_liabilities'    => $row['total_liabilities'] ?? null,
                        'interest_bearing_debt'=> $row['interest_bearing_debt'] ?? $row['debt'] ?? null,
                        'total_equity'         => $row['total_equity'] ?? null,
                        'bvps'                 => $bvps,
                        'operating_cash_flow'  => $row['operating_cash_flow'] ?? null,
                        'investing_cash_flow'  => $row['investing_cash_flow'] ?? null,
                        'financing_cash_flow'  => $row['financing_cash_flow'] ?? null,
                        'capex'                => $row['capex'] ?? null,
                        'free_cash_flow'       => $row['free_cash_flow'] ?? null,
                        'shares_outstanding'   => $row['outstanding_shares'] ?? null,
                        'validation_status'    => 'Validated',
                        'data_source'          => 'api',
                        'updated_at'           => now(),
                    ]
                );
                $savedCount++;
            }

            // Update master_stocks with latest available metrics if present
            $latestFin = collect($historicalFin)->sortByDesc('year')->first();
            $latestEps = $latestFin ? ($historicalEps->get((string)($latestFin['year'] ?? ''))['eps'] ?? null) : null;
            $latestBvps = ($latestFin && !empty($latestFin['outstanding_shares']) && !empty($latestFin['total_equity']))
                ? ((float)$latestFin['total_equity'] / (float)$latestFin['outstanding_shares'])
                : null;

            $updateData = ['updated_at' => now()];
            if ($latestEps !== null) $updateData['eps'] = $latestEps;
            if ($latestBvps !== null) $updateData['book_value'] = $latestBvps;
            if (isset($report['overview']['sub_industry'])) $updateData['sub_industry'] = $report['overview']['sub_industry'];
            if (isset($report['overview']['sector'])) $updateData['sector'] = $report['overview']['sector'];

            \Illuminate\Support\Facades\DB::table('master_stocks')
                ->where('code', $cleanSymbol)
                ->update($updateData);
        }

        $fallbackShares = null;
        if (isset($report['overview']) && is_array($report['overview'])) {
            $mCap = (float)($report['overview']['market_cap'] ?? 0);
            $cPrice = (float)($report['overview']['last_close_price'] ?? 0);
            if ($mCap > 0 && $cPrice > 0) {
                $fallbackShares = round($mCap / $cPrice);
            }
        }

        // 2. Quarterly Financials (last 20 quarters / 5 years)
        $quarterlyData = $this->fetchCompanyQuarterlyFinancials($cleanSymbol, 20);
        if (is_array($quarterlyData)) {
            foreach ($quarterlyData as $qRow) {
                if (empty($qRow['date'])) continue;

                $dateObj = \Carbon\Carbon::parse($qRow['date']);
                $year = $dateObj->year;
                $month = $dateObj->month;

                // Determine quarter code (Q1, Q2, Q3, Q4)
                if ($month <= 3) {
                    $qCode = 'Q1';
                } elseif ($month <= 6) {
                    $qCode = 'Q2';
                } elseif ($month <= 9) {
                    $qCode = 'Q3';
                } else {
                    $qCode = 'Q4';
                }

                $shares = $qRow['outstanding_shares'] ?? $qRow['total_shares'] ?? $fallbackShares;

                $netProfit = $qRow['earnings'] ?? null;
                $minorities = $qRow['minorities'] ?? 0;
                $netProfitParent = $netProfit !== null ? ($netProfit - $minorities) : ($qRow['earnings_parent'] ?? $qRow['net_profit_parent'] ?? null);

                $qBvps = $qRow['bvps'] ?? (!empty($shares) && !empty($qRow['total_equity'])
                    ? ((float)$qRow['total_equity'] / (float)$shares)
                    : null);

                $qEps = $qRow['eps'] ?? (!empty($shares) && $netProfitParent !== null
                    ? ((float)$netProfitParent / (float)$shares)
                    : null);

                $capex = $qRow['capital_expenditure'] ?? $qRow['capex'] ?? null;

                \Illuminate\Support\Facades\DB::table('emiten_financials')->updateOrInsert(
                    [
                        'kode'        => $cleanSymbol,
                        'period_type' => 'Quarterly',
                        'period'      => $qCode,
                        'year'        => $year,
                    ],
                    [
                        'quarter'              => $qCode,
                        'currency'             => 'IDR',
                        'unit'                 => 'billion',
                        'revenue'              => $qRow['revenue'] ?? null,
                        'gross_profit'         => $qRow['gross_profit'] ?? null,
                        'operating_profit'     => $qRow['operating_pnl'] ?? $qRow['ebit'] ?? null,
                        'ebitda'               => $qRow['ebitda'] ?? null,
                        'profit_before_tax'    => $qRow['earnings_before_tax'] ?? null,
                        'net_profit'           => $netProfit,
                        'net_profit_parent'    => $netProfitParent,
                        'eps'                  => $qEps,
                        'total_assets'         => $qRow['total_assets'] ?? null,
                        'cash_and_equivalents' => $qRow['cash_and_short_term_investments'] ?? $qRow['cash_only'] ?? null,
                        'inventory'            => $qRow['inventory'] ?? null,
                        'total_liabilities'    => $qRow['total_liabilities'] ?? null,
                        'interest_bearing_debt'=> $qRow['total_debt'] ?? $qRow['interest_bearing_debt'] ?? $qRow['debt'] ?? null,
                        'total_equity'         => $qRow['total_equity'] ?? null,
                        'bvps'                 => $qBvps,
                        'operating_cash_flow'  => $qRow['operating_cash_flow'] ?? null,
                        'investing_cash_flow'  => $qRow['investing_cash_flow'] ?? null,
                        'financing_cash_flow'  => $qRow['financing_cash_flow'] ?? null,
                        'capex'                => $capex,
                        'free_cash_flow'       => $qRow['free_cash_flow'] ?? null,
                        'shares_outstanding'   => $shares,
                        'validation_status'    => 'Validated',
                        'data_source'          => 'api',
                        'updated_at'           => now(),
                    ]
                );
                $savedCount++;
            }
        }

        return $savedCount;
    }

    /**
     * Persist index snapshots to market_snapshots table.
     */
    public function persistIndexSnapshots(array $snapshots): void
    {
        foreach ($snapshots as $snap) {
            MarketSnapshot::updateOrCreate(
                [
                    'date'             => $snap['date'],
                    'symbol_or_metric' => $snap['symbol_or_metric'],
                ],
                [
                    'value'          => $snap['value'],
                    'change_abs'     => $snap['change_abs'],
                    'change_pct'     => $snap['change_pct'],
                    'sparkline_json' => $snap['sparkline_json'],
                    'source'         => $snap['source'],
                    'last_sync'      => $snap['last_sync'],
                ]
            );
        }
    }

    /**
     * Fetch real-time intraday candlestick chart from RapidAPI Yahoo Finance.
     */
    public function fetchYFinanceRealtimeChart(string $symbol, string $interval = '5m', string $range = '1d'): array
    {
        $symbol = strtoupper(trim($symbol));
        if ($symbol === 'IHSG' || $symbol === 'COMPOSITE' || $symbol === '^JKSE') {
            $yahooSymbol = '^JKSE';
        } else {
            $cleanCode = str_replace('.JK', '', $symbol);
            $yahooSymbol = "{$cleanCode}.JK";
        }

        $cacheKey = "yfinance_chart_{$yahooSymbol}_{$interval}_{$range}";
        return Cache::store('file')->remember($cacheKey, 60, function () use ($yahooSymbol, $interval, $range) {
            $rapidKey = KunciApi::nilai('rapidapi') ?: env('RAPIDAPI_KEY', 'db7e3835eemsh2a8fb993c9736ebp1662b6jsn2867b91b073f');
            $rapidHost = config('services.rapidapi.host') ?: env('RAPIDAPI_HOST', 'yahoo-finance166.p.rapidapi.com');

            try {
                $response = Http::withHeaders([
                    'x-rapidapi-key'  => $rapidKey,
                    'x-rapidapi-host' => $rapidHost,
                ])->timeout(10)->get("https://{$rapidHost}/api/stock/get-chart", [
                    'symbol'   => $yahooSymbol,
                    'interval' => $interval,
                    'range'    => $range,
                    'region'   => 'ID',
                ]);

                if ($response->successful()) {
                    $json = $response->json();
                    $result = $json['chart']['result'][0] ?? null;
                    if ($result) {
                        $meta = $result['meta'] ?? [];
                        $timestamps = $result['timestamp'] ?? [];
                        $quotes = $result['indicators']['quote'][0] ?? [];

                        $opens = $quotes['open'] ?? [];
                        $highs = $quotes['high'] ?? [];
                        $lows = $quotes['low'] ?? [];
                        $closes = $quotes['close'] ?? [];
                        $volumes = $quotes['volume'] ?? [];

                        $candles = [];
                        for ($i = 0; $i < count($timestamps); $i++) {
                            if (isset($closes[$i]) && $closes[$i] !== null) {
                                $candles[] = [
                                    't' => $timestamps[$i],
                                    'time' => date('H:i', $timestamps[$i]),
                                    'o' => round((float)($opens[$i] ?? $closes[$i]), 2),
                                    'h' => round((float)($highs[$i] ?? $closes[$i]), 2),
                                    'l' => round((float)($lows[$i] ?? $closes[$i]), 2),
                                    'c' => round((float)$closes[$i], 2),
                                    'v' => (int)($volumes[$i] ?? 0),
                                ];
                            }
                        }

                        return [
                            'success'             => true,
                            'symbol'              => $meta['symbol'] ?? $yahooSymbol,
                            'regularMarketPrice'  => $meta['regularMarketPrice'] ?? (count($candles) ? $candles[count($candles)-1]['c'] : null),
                            'previousClose'       => $meta['chartPreviousClose'] ?? $meta['previousClose'] ?? null,
                            'currency'            => $meta['currency'] ?? 'IDR',
                            'exchangeTimezoneName'=> $meta['exchangeTimezoneName'] ?? 'Asia/Jakarta',
                            'candles'             => $candles,
                            'is_realtime'         => true,
                            'fetched_at'          => now()->toIso8601String(),
                        ];
                    }
                }
            } catch (\Throwable $e) {
                Log::error("fetchYFinanceRealtimeChart exception for {$yahooSymbol}: " . KunciApi::untukLog($e->getMessage(), $rapidKey));
            }

            return ['success' => false, 'symbol' => $yahooSymbol, 'candles' => []];
        });
    }

    /**
     * Fetch broker summary for a specific stock/emiten from Sectors API.
     *
     * Endpoint: GET /v2/broker-summary/{symbol}/?start=YYYY-MM-DD&end=YYYY-MM-DD
     * Max window per request: 14 days (API constraint).
     * Auto-chunks date range if > 14 days.
     *
     * @param  string $symbol  Kode emiten (e.g. "ACES"), WITHOUT ".JK" suffix
     * @param  string $start   Start date (YYYY-MM-DD)
     * @param  string $end     End date (YYYY-MM-DD)
     * @return array  Flat array of rows ready for broker_summaries upsert:
     *                [['kode'=>'ACES','date'=>'...','broker_code'=>'YP','buy_value'=>..., ...], ...]
     */
    public function fetchBrokerSummaryBySymbol(string $symbol, string $start, string $end): array
    {
        $symbol = strtoupper(trim($symbol));
        $startCarbon = Carbon::parse($start);
        $endCarbon   = Carbon::parse($end);

        // API accepts max 14-day windows — chunk the range
        $chunks = [];
        $cursor = $startCarbon->copy();
        while ($cursor->lte($endCarbon)) {
            $chunkEnd = $cursor->copy()->addDays(13); // 14-day window inclusive
            if ($chunkEnd->gt($endCarbon)) {
                $chunkEnd = $endCarbon->copy();
            }
            $chunks[] = [$cursor->toDateString(), $chunkEnd->toDateString()];
            $cursor->addDays(14);
        }

        $allRows = [];

        foreach ($chunks as [$chunkStart, $chunkEnd]) {
            $apiSymbol = "{$symbol}.JK";
            $startedAt = now();

            try {
                $response = $this->executeWithRotation(function () use ($apiSymbol, $chunkStart, $chunkEnd) {
                    return Http::withHeaders($this->headers())
                        ->timeout(15)
                        ->get("{$this->baseUrl}/broker-summary/{$apiSymbol}/", [
                            'start' => $chunkStart,
                            'end'   => $chunkEnd,
                        ]);
                });

                if (!$response || !$response->successful()) {
                    $errBody = $response ? $this->aman($response->body()) : 'no response';
                    Log::warning("fetchBrokerSummaryBySymbol [{$symbol}] {$chunkStart}→{$chunkEnd}: HTTP error — {$errBody}");
                    $this->logSync("broker-summary/{$symbol}", 'error', 1, $startedAt, $errBody);
                    continue;
                }

                $body = $response->json();
                // Response shape: { "symbol": "ACES.JK", "start": "...", "end": "...", "data": [ { "date": "...", "summary": [...] } ] }
                $dataByDate = $body['data'] ?? [];

                foreach ($dataByDate as $dayEntry) {
                    $date    = $dayEntry['date'] ?? null;
                    $summary = $dayEntry['summary'] ?? [];
                    if (!$date || !is_array($summary)) continue;

                    foreach ($summary as $broker) {
                        $allRows[] = [
                            'kode'       => $symbol,
                            'date'       => $date,
                            'broker_code'=> $broker['broker_code'] ?? '',
                            'buy_value'  => $broker['bval']  ?? 0,
                            'buy_lot'    => $broker['blot']  ?? 0,
                            'buy_freq'   => $broker['bfreq'] ?? 0,
                            'buy_avg'    => $broker['bavg_per_share'] ?? null,
                            'sell_value' => $broker['sval']  ?? 0,
                            'sell_lot'   => $broker['slot']  ?? 0,
                            'sell_freq'  => $broker['sfreq'] ?? 0,
                            'sell_avg'   => $broker['savg_per_share'] ?? null,
                        ];
                    }
                }

                $this->logSync("broker-summary/{$symbol}", 'success', 1, $startedAt);

            } catch (\Throwable $e) {
                Log::error("fetchBrokerSummaryBySymbol [{$symbol}] exception: " . $this->aman($e->getMessage()));
                $this->logSync("broker-summary/{$symbol}", 'error', 0, $startedAt, $e->getMessage());
            }
        }

        return $allRows;
    }

    /**
     * Log API call to api_sync_logs table.
     */
    protected function logSync(
        string $endpoint,
        string $status,
        int $credits,
        Carbon $startedAt,
        ?string $error = null
    ): void {
        try {
            ApiSyncLog::create([
                'provider'      => 'sectors_app',
                'endpoint'      => $endpoint,
                'status'        => $status,
                'credits_used'  => $credits,
                'started_at'    => $startedAt,
                'completed_at'  => now(),
                'error_message' => $this->aman($error),
            ]);
        } catch (\Throwable $e) {
            Log::error('SectorsApiService::logSync failed: ' . $this->aman($e->getMessage()));
        }
    }
}

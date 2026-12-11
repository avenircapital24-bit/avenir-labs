<?php

namespace App\Console\Commands;

use App\Models\MarketSnapshot;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SyncCommoditiesDaily extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'commodities:sync-daily {--date= : Target date (YYYY-MM-DD), defaults to today WIB}';

    /**
     * The console command description.
     */
    protected $description = 'Fetch daily GOLD (GC=F) and BRENT (BZ=F) prices from Yahoo Finance and store into market_snapshots';

    public function handle(): int
    {
        $targetDate = $this->option('date') ?: now()->timezone('Asia/Jakarta')->toDateString();

        $targets = [
            'GOLD'  => 'GC=F',
            'BRENT' => 'BZ=F',
        ];

        $hasError = false;

        foreach ($targets as $symbol => $yahooTicker) {
            try {
                $url = 'https://query2.finance.yahoo.com/v8/finance/chart/' . urlencode($yahooTicker);
                $response = Http::timeout(15)
                    ->withHeaders([
                        'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36',
                    ])
                    ->get($url, [
                        'range'    => '3mo',
                        'interval' => '1d',
                    ]);

                if (!$response->successful()) {
                    $this->error("{$symbol} ({$yahooTicker}) HTTP {$response->status()}");
                    Log::warning("SyncCommoditiesDaily Yahoo failed for {$symbol}", [
                        'status' => $response->status(),
                    ]);
                    $hasError = true;
                    continue;
                }

                $result = $response->json()['chart']['result'][0] ?? null;
                $timestamps = $result['timestamp'] ?? [];
                $closes = $result['indicators']['quote'][0]['close'] ?? [];

                $dailyPoints = [];
                foreach ($timestamps as $i => $ts) {
                    $close = $closes[$i] ?? null;
                    if ($close === null || (float) $close <= 0) {
                        continue;
                    }
                    $candleDate = Carbon::createFromTimestamp((int) $ts, 'Asia/Jakarta')->toDateString();
                    if ($candleDate <= $targetDate) {
                        $dailyPoints[$candleDate] = round((float) $close, 2);
                    }
                }

                if (empty($dailyPoints)) {
                    $this->warn("{$symbol} ({$yahooTicker}) returned no valid daily candles <= {$targetDate}.");
                    $hasError = true;
                    continue;
                }

                ksort($dailyPoints);
                $dates = array_keys($dailyPoints);
                $latestDate = end($dates);
                $price = $dailyPoints[$latestDate];

                // Previous valid trading day from Yahoo daily series (guaranteed valid & recent)
                $prevPrice = count($dates) >= 2 ? $dailyPoints[$dates[count($dates) - 2]] : 0.0;

                // Fallback to DB previous day within 7 days if Yahoo only returned 1 candle
                if ($prevPrice <= 0) {
                    $minPrevDate = Carbon::parse($latestDate)->subDays(7)->toDateString();
                    $prevSnap = MarketSnapshot::where('symbol_or_metric', $symbol)
                        ->where('value', '>', 0)
                        ->whereDate('date', '<', $latestDate)
                        ->whereDate('date', '>=', $minPrevDate)
                        ->orderBy('date', 'desc')
                        ->orderBy('id', 'desc')
                        ->first();
                    $prevPrice = ($prevSnap && (float) $prevSnap->value > 0) ? (float) $prevSnap->value : 0.0;
                }

                $changeAbs = $prevPrice > 0 ? round($price - $prevPrice, 2) : 0.0;
                $changePct = $prevPrice > 0 ? round(($changeAbs / $prevPrice) * 100, 2) : 0.0;

                $sparkline = array_values(array_slice($dailyPoints, -60));

                MarketSnapshot::updateOrCreate(
                    ['date' => $latestDate, 'symbol_or_metric' => $symbol],
                    [
                        'value'          => $price,
                        'change_abs'     => $changeAbs,
                        'change_pct'     => $changePct,
                        'sparkline_json' => $sparkline,
                        'last_sync'      => now(),
                        'source'         => 'yahoo_finance',
                    ]
                );

                $this->info("{$symbol} ({$latestDate}): {$price} ({$changePct}%)");
            } catch (\Throwable $e) {
                $this->error("{$symbol} exception: {$e->getMessage()}");
                Log::error("SyncCommoditiesDaily Yahoo exception for {$symbol}: " . $e->getMessage());
                $hasError = true;
            }
        }

        return $hasError ? self::FAILURE : self::SUCCESS;
    }
}

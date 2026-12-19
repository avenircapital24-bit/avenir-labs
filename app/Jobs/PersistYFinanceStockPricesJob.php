<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;

class PersistYFinanceStockPricesJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected string $symbol;
    protected array $points;

    /**
     * Create a new job instance.
     *
     * @param string $symbol
     * @param array $points OHLC points with keys: time, open, high, low, close
     */
    public function __construct(string $symbol, array $points)
    {
        $this->symbol = strtoupper(trim(str_replace('.JK', '', $symbol)));
        $this->points = $points;
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        if (empty($this->symbol) || empty($this->points)) {
            return;
        }

        try {
            $now = now();
            $upsertData = [];

            $existingLastPrices = DB::table('stock_prices')
                ->where('kode', $this->symbol)
                ->pluck('last_price', 'date')
                ->all();

            $points = $this->points;
            usort($points, static fn (array $a, array $b): int => ((int) ($a['time'] ?? 0)) <=> ((int) ($b['time'] ?? 0)));
            $prevClose = 0.0;

            foreach ($points as $p) {
                if (empty($p['time']) || empty($p['close'])) {
                    continue;
                }

                $dateStr = Carbon::createFromTimestamp((int) $p['time'], 'Asia/Jakarta')->toDateString();
                $openVal = (float) ($p['open'] ?? $p['close']);
                $closeVal = (float) $p['close'];
                $existingPrev = (float) ($existingLastPrices[$dateStr] ?? 0);
                $lastPrice = $existingPrev > 0 ? $existingPrev : ($prevClose > 0 ? $prevClose : $openVal);

                $upsertData[] = [
                    'kode'       => $this->symbol,
                    'date'       => $dateStr,
                    'open'       => $openVal,
                    'high'       => (float)($p['high'] ?? $p['close']),
                    'low'        => (float)($p['low'] ?? $p['close']),
                    'close'      => $closeVal,
                    'last_price' => $lastPrice,
                    'source'     => 'yfinance',
                    'price_type' => 'close',
                    'created_at' => $now,
                    'updated_at' => $now,
                ];

                $prevClose = $closeVal;
            }

            if (!empty($upsertData)) {
                // Chunk to prevent large SQL queries
                $chunks = array_chunk($upsertData, 200);
                foreach ($chunks as $chunk) {
                    DB::table('stock_prices')->upsert(
                        $chunk,
                        ['kode', 'date'],
                        ['open', 'high', 'low', 'close', 'last_price', 'source', 'updated_at']
                    );
                }
            }
        } catch (\Exception $e) {
            Log::error("Failed to persist YFinance stock prices for {$this->symbol}: " . $e->getMessage());
        }
    }
}

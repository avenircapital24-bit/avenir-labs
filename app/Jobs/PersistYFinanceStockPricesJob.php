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

            foreach ($this->points as $p) {
                if (empty($p['time']) || empty($p['close'])) {
                    continue;
                }

                $dateStr = Carbon::createFromTimestamp((int) $p['time'], 'Asia/Jakarta')->toDateString();

                $upsertData[] = [
                    'kode'       => $this->symbol,
                    'date'       => $dateStr,
                    'open'       => (float)($p['open'] ?? $p['close']),
                    'high'       => (float)($p['high'] ?? $p['close']),
                    'low'        => (float)($p['low'] ?? $p['close']),
                    'close'      => (float)$p['close'],
                    'last_price' => (float)($p['open'] ?? $p['close']),
                    'source'     => 'yfinance',
                    'price_type' => 'close',
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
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

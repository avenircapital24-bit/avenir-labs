<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use App\Models\MarketSnapshot;
use Carbon\Carbon;

#[Signature('sectors:fetch-ihsg {--start= : Start date YYYY-MM-DD (default: 365 days ago)} {--end= : End date YYYY-MM-DD (default: today)}')]
#[Description('Fetch IHSG closing prices from Sectors API (with IHSG.json fallback) and clean invalid weekend rows')]
class FetchSectorsIhsgCommand extends Command
{
    public function handle()
    {
        $start = $this->option('start')
            ? Carbon::parse($this->option('start'))->format('Y-m-d')
            : today()->subDays(365)->format('Y-m-d');
        $end = $this->option('end')
            ? Carbon::parse($this->option('end'))->format('Y-m-d')
            : today()->format('Y-m-d');

        $this->info("Syncing IHSG snapshots for {$start} to {$end}...");

        // 1. Clean invalid weekend rows (Sat/Sun) in the target range for IHSG and all foreign_flow_excel metrics
        $deletedWeekends = MarketSnapshot::whereBetween('date', [$start, $end])
            ->whereRaw('DAYOFWEEK(date) IN (1, 7)')
            ->where(function ($q) {
                $q->where('symbol_or_metric', 'IHSG')
                  ->orWhere('source', 'foreign_flow_excel');
            })
            ->delete();

        if ($deletedWeekends > 0) {
            $this->info("Removed {$deletedWeekends} invalid weekend snapshot row(s) in {$start}..{$end}.");
        }

        // 2. Fetch IHSG daily records from Sectors API (primary)
        $records = [];
        $source = 'sectors_api';
        $apiKey = env('SECTOR_API_KEY');

        if (!empty($apiKey)) {
            $url = "https://api.sectors.app/v2/index-daily/ihsg/?start={$start}&end={$end}";
            try {
                $response = Http::timeout(20)->withHeaders([
                    'Authorization' => $apiKey
                ])->get($url);

                if ($response->successful()) {
                    $json = $response->json();
                    if (is_array($json) && !empty($json)) {
                        foreach ($json as $row) {
                            if (empty($row['date']) || !isset($row['price'])) {
                                continue;
                            }
                            $d = Carbon::parse($row['date'])->format('Y-m-d');
                            $p = (float) $row['price'];
                            if ($p > 0 && !Carbon::parse($d)->isWeekend()) {
                                $records[$d] = $p;
                            }
                        }
                    } else {
                        $this->warn("Sectors API returned empty data for {$start}..{$end}. Falling back to IHSG.json...");
                    }
                } else {
                    $this->warn("Sectors API failed (HTTP {$response->status()}). Falling back to IHSG.json...");
                }
            } catch (\Throwable $e) {
                $this->warn("Sectors API exception: {$e->getMessage()}. Falling back to IHSG.json...");
            }
        } else {
            $this->warn("SECTOR_API_KEY is not defined in .env. Falling back to IHSG.json...");
        }

        // 3. Fallback to storage/app/terminal/terminal-data/IHSG.json if Sectors API failed or returned empty
        if (empty($records)) {
            $fallbackPath = storage_path('app/terminal/terminal-data/IHSG.json');
            if (!is_file($fallbackPath)) {
                $this->error("Fallback file not found: {$fallbackPath}");
                return Command::FAILURE;
            }

            $decoded = json_decode((string) file_get_contents($fallbackPath), true);
            $dates = $decoded['RISKDATA']['dates'] ?? [];
            $closes = $decoded['RISKDATA']['close'] ?? [];

            foreach ($dates as $i => $rawDate) {
                $d = substr((string) $rawDate, 0, 10);
                if ($d < $start || $d > $end) {
                    continue;
                }
                $p = (float) ($closes[$i] ?? 0);
                if ($p > 0 && !Carbon::parse($d)->isWeekend()) {
                    $records[$d] = $p;
                }
            }
            $source = 'ihsg_json_fallback';
        }

        if (empty($records)) {
            $this->warn("No IHSG data available for {$start}..{$end}.");
            return Command::SUCCESS;
        }

        ksort($records);

        // Fetch previous trading day's close before $start for accurate first-day change calculation
        $prevSnap = MarketSnapshot::where('symbol_or_metric', 'IHSG')
            ->where('date', '<', $start)
            ->whereNotNull('value')
            ->where('value', '>', 0)
            ->orderBy('date', 'desc')
            ->first();

        $prevPrice = $prevSnap ? (float) $prevSnap->value : null;
        $lastDate = null;
        $lastPrice = null;

        foreach ($records as $date => $price) {
            $changeAbs = $prevPrice !== null ? round($price - $prevPrice, 4) : 0;
            $changePct = ($prevPrice !== null && $prevPrice > 0) ? round(($price - $prevPrice) / $prevPrice * 100, 4) : 0;

            MarketSnapshot::updateOrCreate(
                ['date' => $date, 'symbol_or_metric' => 'IHSG'],
                [
                    'value' => $price,
                    'change_abs' => $changeAbs,
                    'change_pct' => $changePct,
                    'source' => $source
                ]
            );

            $prevPrice = $price;
            $lastDate = $date;
            $lastPrice = $price;
        }

        // 4. Clear Desk Brief IHSG history cache
        $latestSnapDate = MarketSnapshot::where('symbol_or_metric', 'IHSG')->max('date');
        $cacheDates = array_unique(array_filter([
            today()->toDateString(),
            $end,
            $lastDate,
            $latestSnapDate ? Carbon::parse($latestSnapDate)->toDateString() : null,
        ]));

        foreach ($cacheDates as $cd) {
            Cache::forget("ihsg_history_{$cd}_v4");
        }

        $this->info("Latest synced IHSG ({$source}): Date={$lastDate}, Price={$lastPrice}");
        $this->info("Saved " . count($records) . " IHSG records to market_snapshots and cleared ihsg_history cache.");
        return Command::SUCCESS;
    }
}

<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use App\Models\MarketSnapshot;
use Carbon\Carbon;

#[Signature('sectors:fetch-ihsg')]
#[Description('Fetch the latest IHSG closing price from Sectors API')]
class FetchSectorsIhsgCommand extends Command
{
    public function handle()
    {
        $this->info("Fetching IHSG data from Sectors.app...");

        $apiKey = env('SECTOR_API_KEY');
        if (empty($apiKey)) {
            $this->error("SECTOR_API_KEY is not defined in .env");
            return Command::FAILURE;
        }

        // We fetch the last 365 days to ensure full history is synced
        $start = today()->subDays(365)->format('Y-m-d');
        $end = today()->format('Y-m-d');
        
        $url = "https://api.sectors.app/v2/index-daily/ihsg/?start={$start}&end={$end}";
        
        $response = Http::withHeaders([
            'Authorization' => $apiKey
        ])->get($url);

        if (!$response->successful()) {
            $this->error("Failed to fetch data. Status: " . $response->status());
            $this->error($response->body());
            return Command::FAILURE;
        }

        $data = $response->json();
        
        if (!is_array($data) || empty($data)) {
            $this->warn("No data returned from API for the given date range.");
            return Command::SUCCESS;
        }

        // Sort data ascending by date
        usort($data, fn($a, $b) => strcmp($a['date'], $b['date']));

        foreach ($data as $idx => $record) {
            $date = Carbon::parse($record['date'])->format('Y-m-d');
            $price = (float)$record['price'];

            $prevPrice = isset($data[$idx - 1]) ? (float)$data[$idx - 1]['price'] : null;
            $changeAbs = $prevPrice !== null ? round($price - $prevPrice, 4) : 0;
            $changePct = ($prevPrice !== null && $prevPrice > 0) ? round(($price - $prevPrice) / $prevPrice * 100, 4) : 0;

            MarketSnapshot::updateOrCreate(
                ['date' => $date, 'symbol_or_metric' => 'IHSG'],
                [
                    'value' => $price,
                    'change_abs' => $changeAbs,
                    'change_pct' => $changePct,
                    'source' => 'sectors_api'
                ]
            );
        }

        $latestRecord = end($data);
        $this->info("Latest IHSG Data: Date={$latestRecord['date']}, Price={$latestRecord['price']}");
        $this->info("Saved " . count($data) . " IHSG records to market_snapshots successfully.");
        return Command::SUCCESS;
    }
}

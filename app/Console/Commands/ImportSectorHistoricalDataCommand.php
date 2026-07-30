<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class ImportSectorHistoricalDataCommand extends Command
{
    protected $signature = 'deskbrief:import-sector-history {--path= : Path to folder containing sector historical CSV files}';

    protected $description = 'Import official IDX sectoral historical price data from CSV files into sector_prices table';

    protected array $sectorMapping = [
        'IDX_Basic_Materials'       => ['code' => 'IDXBASIC',   'name' => 'Basic Materials'],
        'IDX_Consumer_Cyclical'     => ['code' => 'IDXCYCLIC',  'name' => 'Consumer Cyclicals'],
        'IDX_Consumer_Non-Cyclicals'=> ['code' => 'IDXNONCYC', 'name' => 'Consumer Non-Cyclicals'],
        'IDX_Energy'                => ['code' => 'IDXENERGY',  'name' => 'Energy'],
        'IDX_Finance'               => ['code' => 'IDXFINANCE', 'name' => 'Financials'],
        'IDX_Healthcare'            => ['code' => 'IDXHEALTH',  'name' => 'Healthcare'],
        'IDX_Industrials'           => ['code' => 'IDXINDUST',  'name' => 'Industrials'],
        'IDX_Infrastructure'        => ['code' => 'IDXINFRA',   'name' => 'Infrastructures'],
        'IDX_Technology'            => ['code' => 'IDXTECH',    'name' => 'Technology'],
        'IDX_Transportation'        => ['code' => 'IDXTRANS',   'name' => 'Transportation & Logistic'],
        'IDX_Property'              => ['code' => 'IDXPROPERT', 'name' => 'Properties & Real Estate'],
        'IDX_Properties'            => ['code' => 'IDXPROPERT', 'name' => 'Properties & Real Estate'],
    ];

    public function handle(): int
    {
        $folderPath = $this->option('path') ?: base_path('docs/PRD/300726');

        if (!is_dir($folderPath)) {
            $this->error("Directory not found: {$folderPath}");
            return 1;
        }

        $files = glob($folderPath . '/*.csv');
        if (empty($files)) {
            $this->warn("No CSV files found in {$folderPath}");
            return 0;
        }

        $this->info("Found " . count($files) . " CSV file(s) in {$folderPath}");

        $totalInserted = 0;

        foreach ($files as $filePath) {
            $filename = basename($filePath);
            $matchedSector = $this->resolveSector($filename);

            if (!$matchedSector) {
                $this->warn("Skipping unknown sector file: {$filename}");
                continue;
            }

            $count = $this->processCsvFile($filePath, $matchedSector['code'], $matchedSector['name']);
            $this->info("Imported {$count} records for sector: {$matchedSector['name']} ({$filename})");
            $totalInserted += $count;
        }

        $this->info("Total {$totalInserted} sectoral price records imported/updated successfully.");

        return 0;
    }

    private function resolveSector(string $filename): ?array
    {
        foreach ($this->sectorMapping as $key => $meta) {
            if (stripos($filename, $key) !== false) {
                return $meta;
            }
        }
        return null;
    }

    private function processCsvFile(string $filePath, string $sectorCode, string $sectorName): int
    {
        $handle = fopen($filePath, 'r');
        if (!$handle) {
            return 0;
        }

        // Read header
        $header = fgetcsv($handle);
        if (!$header) {
            fclose($handle);
            return 0;
        }

        $rowsToInsert = [];
        $now = Carbon::now();

        while (($data = fgetcsv($handle)) !== false) {
            if (count($data) < 2 || empty($data[0])) {
                continue;
            }

            $rawDate  = trim($data[0]);
            $rawClose = $data[1] ?? '0';
            $rawOpen  = $data[2] ?? null;
            $rawHigh  = $data[3] ?? null;
            $rawLow   = $data[4] ?? null;
            $rawVol   = $data[5] ?? null;
            $rawPct   = $data[6] ?? null;

            $dateStr = $this->parseIndonesianDate($rawDate);
            if (!$dateStr) {
                continue;
            }

            $closeVal = $this->parseIndonesianNumber($rawClose);
            $openVal  = $rawOpen !== null ? $this->parseIndonesianNumber($rawOpen) : null;
            $highVal  = $rawHigh !== null ? $this->parseIndonesianNumber($rawHigh) : null;
            $lowVal   = $rawLow !== null ? $this->parseIndonesianNumber($rawLow) : null;
            $volVal   = $rawVol !== null ? $this->parseVolumeNumber($rawVol) : null;
            $pctVal   = $rawPct !== null ? $this->parsePercentageNumber($rawPct) : null;

            $rowsToInsert[] = [
                'date'        => $dateStr,
                'sector_code' => $sectorCode,
                'sector_name' => $sectorName,
                'close'       => $closeVal,
                'open'        => $openVal,
                'high'        => $highVal,
                'low'         => $lowVal,
                'volume'      => $volVal,
                'change_pct'  => $pctVal,
                'source'      => 'investing_csv',
                'created_at'  => $now,
                'updated_at'  => $now,
            ];
        }

        fclose($handle);

        if (!empty($rowsToInsert)) {
            // Upsert in chunks of 500
            foreach (array_chunk($rowsToInsert, 500) as $chunk) {
                DB::table('sector_prices')->upsert(
                    $chunk,
                    ['date', 'sector_name'],
                    ['sector_code', 'close', 'open', 'high', 'low', 'volume', 'change_pct', 'source', 'updated_at']
                );
            }
        }

        return count($rowsToInsert);
    }

    private function parseIndonesianDate(string $rawDate): ?string
    {
        $rawDate = str_replace('"', '', trim($rawDate));
        // Expecting format "DD/MM/YY" e.g. "30/07/26"
        $parts = explode('/', $rawDate);
        if (count($parts) === 3) {
            $day = str_pad($parts[0], 2, '0', STR_PAD_LEFT);
            $month = str_pad($parts[1], 2, '0', STR_PAD_LEFT);
            $year = $parts[2];
            if (strlen($year) === 2) {
                $year = '20' . $year;
            }
            return "{$year}-{$month}-{$day}";
        }

        try {
            return Carbon::parse($rawDate)->format('Y-m-d');
        } catch (\Exception $e) {
            return null;
        }
    }

    private function parseIndonesianNumber(string $val): float
    {
        $val = str_replace(['"', ' '], '', trim($val));
        // Replace thousand separator '.' with empty, and decimal ',' with '.'
        $val = str_replace('.', '', $val);
        $val = str_replace(',', '.', $val);
        return (float) $val;
    }

    private function parseVolumeNumber(string $val): float
    {
        $val = str_replace(['"', ' '], '', trim($val));
        $val = str_replace('.', '', $val);
        $val = str_replace(',', '.', $val);

        $multiplier = 1.0;
        if (stripos($val, 'B') !== false) {
            $multiplier = 1000000000.0;
            $val = str_ireplace('B', '', $val);
        } elseif (stripos($val, 'M') !== false) {
            $multiplier = 1000000.0;
            $val = str_ireplace('M', '', $val);
        } elseif (stripos($val, 'K') !== false) {
            $multiplier = 1000.0;
            $val = str_ireplace('K', '', $val);
        }

        return (float) $val * $multiplier;
    }

    private function parsePercentageNumber(string $val): float
    {
        $val = str_replace(['"', '%', ' '], '', trim($val));
        $val = str_replace('.', '', $val);
        $val = str_replace(',', '.', $val);
        return (float) $val;
    }
}

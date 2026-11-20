<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ImportIndustryRatiosCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'industry-ratios:import {--file= : Absolute or relative path to Summary Financial Ratio by Industry Excel file}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Import industry financial ratios benchmark Excel to industry_financial_ratios and master_stocks tables.';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $fileParam = $this->option('file');

        if (!$fileParam) {
            $defaultDownloads = '/home/hasan/Downloads/Summary Financial Ratio by Industry - Jul 2026.xlsx';
            $defaultStorage = storage_path('app/Summary_Financial_Ratio_by_Industry_Jul_2026.xlsx');

            if (file_exists($defaultDownloads)) {
                $fileParam = $defaultDownloads;
            } elseif (file_exists($defaultStorage)) {
                $fileParam = $defaultStorage;
            } else {
                $this->error("File path not specified and default file not found.");
                $this->info("Usage: php artisan industry-ratios:import --file=\"/path/to/Summary Financial Ratio by Industry - Jul 2026.xlsx\"");
                return Command::FAILURE;
            }
        }

        if (!file_exists($fileParam)) {
            $this->error("File does not exist at: {$fileParam}");
            return Command::FAILURE;
        }

        $this->info("Importing industry financial ratios from: {$fileParam}");

        $scriptPath = base_path('scripts/import_financial_ratios.py');
        $cmd = "python3 -W ignore " . escapeshellarg($scriptPath) . " " . escapeshellarg($fileParam) . " industry_ratios";

        $output = shell_exec($cmd . ' 2>&1');
        if (!$output) {
            $this->error("Python script returned empty output.");
            return Command::FAILURE;
        }

        $jsonStart = strpos($output, '{');
        $jsonEnd = strrpos($output, '}');
        if ($jsonStart !== false && $jsonEnd !== false && $jsonEnd >= $jsonStart) {
            $cleanJson = substr($output, $jsonStart, $jsonEnd - $jsonStart + 1);
            $res = json_decode($cleanJson, true);
        } else {
            $res = json_decode($output, true);
        }

        if (!$res || ($res['status'] ?? '') !== 'success') {
            $this->error("Parsing failed: " . ($res['message'] ?? substr($output, 0, 300)));
            return Command::FAILURE;
        }

        $records = $res['records'] ?? [];
        if (empty($records)) {
            $this->warn("No records found in Excel file.");
            return Command::SUCCESS;
        }

        $now = now();
        $upsertedCount = 0;

        foreach ($records as $r) {
            $sectorName = trim($r['sector'] ?? '');
            if (empty($sectorName)) continue;

            DB::table('industry_financial_ratios')->updateOrInsert(
                ['sector' => $sectorName],
                [
                    'avg_eps'    => $r['avg_eps'],
                    'avg_bvps'   => $r['avg_bvps'],
                    'avg_per'    => $r['avg_per'],
                    'avg_pbv'    => $r['avg_pbv'],
                    'avg_der'    => $r['avg_der'],
                    'updated_at' => $now,
                ]
            );
            $upsertedCount++;

            // Extract letter code if present (e.g. 'A. Energy' -> 'A', 'A1. Oil...' -> 'A1')
            $codeMatch = null;
            if (preg_match('/^([A-K][0-9]?)\.\s*(.*)/i', $sectorName, $m)) {
                $codeMatch = strtoupper($m[1]);
                $cleanName = trim($m[2]);
            } else {
                $cleanName = $sectorName;
            }

            // Update master_stocks sector averages matching sector name, sub_industry name, or sub_industry_code
            $query = DB::table('master_stocks');
            if ($codeMatch) {
                $query->where('sub_industry_code', 'LIKE', "{$codeMatch}%")
                      ->orWhere('sector', 'LIKE', "%{$cleanName}%")
                      ->orWhere('sub_industry', 'LIKE', "%{$cleanName}%");
            } else {
                $query->where('sector', 'LIKE', "%{$cleanName}%")
                      ->orWhere('sub_industry', 'LIKE', "%{$cleanName}%");
            }

            $query->update([
                'avg_eps'  => $r['avg_eps'],
                'avg_bvps' => $r['avg_bvps'],
                'avg_per'  => $r['avg_per'],
                'avg_pbv'  => $r['avg_pbv'],
                'avg_der'  => $r['avg_der'],
            ]);
        }

        $this->info("Successfully imported {$upsertedCount} industry ratio benchmarks into industry_financial_ratios and updated master_stocks averages.");
        return Command::SUCCESS;
    }
}

<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\FinancialRatioUpload;
use App\Services\IdxFinancialParserService;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;

class ReparseXBRLBreakdowns extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'terminal:reparse-xbrl {--only-empty : Skip emiten/laporan yang rev_segments-nya sudah terisi} {--ticker= : Reparse spesifik ticker tertentu (misal --ticker=ICBP)}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Reparse uploaded XBRL files to extract new breakdown columns (selling_expenses, rev_segments, dll)';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $onlyEmpty = $this->option('only-empty');
        $targetTicker = strtoupper(trim((string)$this->option('ticker')));

        $this->info("Fetching XBRL uploads from database...");
        
        $query = FinancialRatioUpload::where('status', 'completed')
            ->whereIn('upload_type', ['laporan_keuangan', 'auto', 'idx_xbrl']);

        if (!empty($targetTicker)) {
            $query->where('filename', 'LIKE', "%-{$targetTicker}.xlsx");
        }

        $uploads = $query->get();

        if ($uploads->isEmpty()) {
            $this->warn("No matching XBRL files found in database.");
            return;
        }

        $this->info("Found {$uploads->count()} files. Starting re-parsing process...");

        $parser = new IdxFinancialParserService();
        $bar = $this->output->createProgressBar(count($uploads));
        
        $successCount = 0;
        $failCount = 0;
        $skippedCount = 0;

        foreach ($uploads as $upload) {
            if ($onlyEmpty) {
                // Extract ticker, year, quarter from filename
                if (preg_match('/FinancialStatement-(\d{4})-(III|IV|II|I|1|2|3|4|TAHUNAN|FY)-([A-Z0-9]+)\.xlsx/i', $upload->filename, $m)) {
                    $year = (int)$m[1];
                    $qRaw = strtoupper($m[2]);
                    $ticker = strtoupper($m[3]);
                    $qMap = ['I' => 'Q1', '1' => 'Q1', 'II' => 'Q2', '2' => 'Q2', 'III' => 'Q3', '3' => 'Q3', 'IV' => 'Q4', '4' => 'Q4', 'TAHUNAN' => 'Q4', 'FY' => 'Q4'];
                    $quarter = $qMap[$qRaw] ?? 'Q1';

                    $hasData = DB::table('emiten_financials')
                        ->where('kode', $ticker)
                        ->where('year', $year)
                        ->where('quarter', $quarter)
                        ->whereNotNull('rev_segments')
                        ->where('rev_segments', '!=', '[]')
                        ->where('rev_segments', '!=', 'null')
                        ->exists();

                    if ($hasData) {
                        $skippedCount++;
                        $bar->advance();
                        continue;
                    }
                }
            }

            $path = $upload->file_path; 
            $fullPath = Storage::disk('local')->path($path);
            
            if (file_exists($fullPath)) {
                try {
                    $res = $parser->parseAndStore($fullPath, $upload->filename);
                    if ($res['status'] === 'success') {
                        $successCount++;
                    } else {
                        $this->warn("\nFailed to parse {$upload->filename}: " . ($res['message'] ?? ''));
                        $failCount++;
                    }
                } catch (\Throwable $e) {
                    $this->error("\nError on {$upload->filename}: " . $e->getMessage());
                    $failCount++;
                }
            } else {
                $this->error("\nFile not found on disk: {$fullPath}");
                $failCount++;
            }
            $bar->advance();
        }
        
        $bar->finish();
        
        $this->info("\n\nReparsing complete. Success: {$successCount}, Skipped: {$skippedCount}, Failed: {$failCount}.");
        $this->info("Now running terminal:build-data to update JSON output...");
        
        $this->call('terminal:build-data');
        
        $this->info("All done! New columns are now populated.");
    }
}

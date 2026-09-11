<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\FinancialRatioUpload;
use App\Services\IdxFinancialParserService;
use Illuminate\Support\Facades\Storage;

class ReparseXBRLBreakdowns extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'terminal:reparse-xbrl';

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
        $this->info("Fetching XBRL uploads from database...");
        
        // Ambil semua upload berstatus completed yang berhubungan dengan laporan keuangan
        $uploads = FinancialRatioUpload::where('status', 'completed')
            ->whereIn('upload_type', ['laporan_keuangan', 'auto', 'idx_xbrl'])
            ->get();

        if ($uploads->isEmpty()) {
            $this->warn("No XBRL files found in database.");
            return;
        }

        $this->info("Found {$uploads->count()} files. Starting re-parsing process...");

        $parser = new IdxFinancialParserService();
        $bar = $this->output->createProgressBar(count($uploads));
        
        $successCount = 0;
        $failCount = 0;

        foreach ($uploads as $upload) {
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
        
        $this->info("\n\nReparsing complete. Success: {$successCount}, Failed: {$failCount}.");
        $this->info("Now running terminal:build-data to update JSON output...");
        
        $this->call('terminal:build-data');
        
        $this->info("All done! New columns are now populated.");
    }
}

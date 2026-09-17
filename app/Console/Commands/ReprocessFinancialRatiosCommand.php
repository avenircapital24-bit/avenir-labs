<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use App\Models\FinancialRatioUpload;
use App\Models\EmitenFinancial;

class ReprocessFinancialRatiosCommand extends Command
{
    protected $signature = 'financial:reprocess-stored-files {--ticker= : Opsional, hanya proses file yang mengandung kode emiten ini di nama filenya}';
    protected $description = 'Reprocess all stored financial ratio excel files to apply new column mappings (like depreciation, ebitda).';

    public function handle()
    {
        ini_set('memory_limit', '-1');
        $this->info("Starting reprocessing of stored financial ratio files...");

        $ticker = strtoupper(trim((string)$this->option('ticker')));
        $query = FinancialRatioUpload::whereNotNull('file_path');
        if ($ticker) {
            $query->where('filename', 'like', "%{$ticker}%");
        }
        $files = $query->get();
        
        if ($files->isEmpty() && $ticker) {
            $this->warn("No stored financial ratio files matching filename '%{$ticker}%'. Processing all stored files for {$ticker}...");
            $files = FinancialRatioUpload::whereNotNull('file_path')->get();
        }

        if ($files->isEmpty()) {
            $this->warn("No stored financial ratio files found in database.");
            return self::SUCCESS;
        }

        $this->info("Found " . $files->count() . " stored files. Reprocessing...");

        $successCount = 0;
        foreach ($files as $dbUpload) {
            $fullPath = Storage::disk('local')->path($dbUpload->file_path);
            if (!File::exists($fullPath)) {
                $this->warn("File missing on disk: " . $fullPath);
                continue;
            }
            
            $file = new \Illuminate\Http\UploadedFile(
                $fullPath,
                $dbUpload->filename,
                \Illuminate\Support\Facades\File::mimeType($fullPath),
                null,
                true
            );
            
            $request = new \Illuminate\Http\Request();
            $request->files->set('files', [$file]);
            $request->merge(['upload_type' => $dbUpload->type ?? 'laporan_keuangan']);
            
            try {
                $controller = app(\App\Http\Controllers\Admin\FinancialRatioUploadController::class);
                $response = $controller->store($request);
                $this->info("Processed: " . $dbUpload->filename);
                $successCount++;
            } catch (\Exception $e) {
                $this->error("Failed processing " . $dbUpload->filename . ": " . $e->getMessage());
            }

            if (function_exists('gc_collect_cycles')) {
                gc_collect_cycles();
            }
        }

        $this->info("Completed reprocessing {$successCount} files.");
        $this->info("Rebuilding terminal data...");
        $buildParams = [];
        $tickerOpt = strtoupper(trim($this->option('ticker') ?? ''));
        if (!empty($tickerOpt)) {
            $buildParams['--ticker'] = $tickerOpt;
        }
        \Illuminate\Support\Facades\Artisan::call('terminal:build-data', $buildParams);
        $this->info("Done!");
        
        return self::SUCCESS;
    }
}

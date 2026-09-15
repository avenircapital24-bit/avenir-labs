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
        $this->info("Starting reprocessing of stored financial ratio files...");

        $ticker = $this->option('ticker');
        $query = FinancialRatioUpload::whereNotNull('file_path');
        if ($ticker) {
            $query->where('filename', 'like', "%{$ticker}%");
        }
        $files = $query->get();
        
        if ($files->isEmpty()) {
            $this->warn("No stored financial ratio files found in database.");
            return self::SUCCESS;
        }

        $this->info("Found " . $files->count() . " stored files. Reprocessing...");

        // Fake request to re-use controller logic, but it's too complex to mock Request file.
        // Let's just instantiate the controller and call a refactored method... wait, the logic is in store().
        // Instead of duplicating 300 lines of complex controller logic, we can just simulate a Request upload!
        
        // Actually, simulating an UploadedFile is easy in Laravel.
        $successCount = 0;
        foreach ($files as $dbUpload) {
            $fullPath = Storage::disk('local')->path($dbUpload->file_path);
            if (!File::exists($fullPath)) {
                $this->warn("File missing on disk: " . $fullPath);
                continue;
            }
            
            // To avoid rewriting 300 lines of complex import logic, we simulate a Request.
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
        }

        $this->info("Completed reprocessing {$successCount} files.");
        $this->info("Rebuilding terminal data...");
        \Illuminate\Support\Facades\Artisan::call('terminal:build-data');
        $this->info("Done!");
        
        return self::SUCCESS;
    }
}

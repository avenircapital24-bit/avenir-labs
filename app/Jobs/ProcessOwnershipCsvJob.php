<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class ProcessOwnershipCsvJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $timeout = 600;

    protected $snapshotId;
    protected $daily5pctPath;
    protected $monthlyTypePath;
    protected $monthlyClassificationPath;
    protected $monthly1pctPath;

    public function __construct($snapshotId, $daily5pctPath, $monthlyTypePath, $monthlyClassificationPath, $monthly1pctPath)
    {
        $this->snapshotId = $snapshotId;
        $this->daily5pctPath = $daily5pctPath;
        $this->monthlyTypePath = $monthlyTypePath;
        $this->monthlyClassificationPath = $monthlyClassificationPath;
        $this->monthly1pctPath = $monthly1pctPath;
    }

    private function resolveFilePath(?string $path, array $patterns): string
    {
        if ($path && file_exists(storage_path('app/private/' . $path))) {
            return storage_path('app/private/' . $path);
        }

        $allFiles = [];
        foreach ($patterns as $pattern) {
            $files = glob(storage_path('app/private/ownership_excel/' . $pattern));
            if ($files) {
                $allFiles = array_merge($allFiles, $files);
            }
        }

        if (count($allFiles) > 0) {
            usort($allFiles, function ($a, $b) {
                return filemtime($b) - filemtime($a);
            });
            return $allFiles[0];
        }

        return 'none';
    }

    public function handle(): void
    {
        Log::info("ProcessOwnershipCsvJob started for snapshot {$this->snapshotId}");

        $snapshot = DB::table('ownership_snapshots')->find($this->snapshotId);
        if (!$snapshot) {
            Log::error("Snapshot {$this->snapshotId} not found.");
            return;
        }

        $daily5pctFile = 'none';
        if ($this->daily5pctPath) {
            $paths = explode('|', $this->daily5pctPath);
            $resolvedPaths = [];
            foreach ($paths as $p) {
                $res = $this->resolveFilePath($p, ['*daily_5pct*', '*lima-persen*']);
                if ($res !== 'none') {
                    $resolvedPaths[] = $res;
                }
            }
            if (count($resolvedPaths) > 0) {
                $daily5pctFile = implode('|', $resolvedPaths);
            }
        }
        if ($daily5pctFile === 'none') {
            $allDaily1 = glob(storage_path('app/private/ownership_excel/*daily_5pct*')) ?: [];
            $allDaily2 = glob(storage_path('app/private/ownership_excel/*lima-persen*')) ?: [];
            $allDaily = array_values(array_unique(array_merge($allDaily1, $allDaily2)));
            if (count($allDaily) > 0) {
                $daily5pctFile = implode('|', $allDaily);
            } else {
                $daily5pctFile = $this->resolveFilePath(null, ['*daily_5pct*', '*lima-persen*']);
            }
        }
        $monthlyTypeFile = $this->resolveFilePath($this->monthlyTypePath, ['*monthly_type*', '*tipe*']);
        $monthlyClassificationFile = $this->resolveFilePath($this->monthlyClassificationPath, ['*monthly_class*', '*klasifikasi*']);
        $monthly1pctFile = $this->resolveFilePath($this->monthly1pctPath, ['*monthly_1pct*', '*satu-persen*']);
        
        $brokers = \App\Models\Broker::pluck('name', 'code')->toArray();
        $brokersFile = storage_path('app/private/temp_brokers_' . uniqid() . '.json');
        file_put_contents($brokersFile, json_encode(['byCode' => $brokers]));

        $masterStocks = \App\Models\MasterStock::toMap();
        $masterStocksFile = storage_path('app/private/temp_master_stocks_' . uniqid() . '.json');
        file_put_contents($masterStocksFile, json_encode(['byCode' => $masterStocks]));

        $scriptPath = base_path('scripts/build_ownership_excel.py');
        $command = "python3 " . escapeshellarg($scriptPath) . " " . escapeshellarg($daily5pctFile) . " " . escapeshellarg($monthlyTypeFile) . " " . escapeshellarg($monthlyClassificationFile) . " " . escapeshellarg($monthly1pctFile) . " " . escapeshellarg($brokersFile) . " " . escapeshellarg($masterStocksFile);
        
        Log::info("Running command: $command");
        $output = shell_exec($command);

        if (!$output) {
            Log::error("Python script returned no output.");
            @unlink($brokersFile);
            @unlink($masterStocksFile);
            return;
        }

        $result = json_decode($output, true);
        if (!$result || !isset($result['status']) || $result['status'] !== 'success') {
            Log::error("Python script failed. Output: " . substr($output, 0, 500));
            @unlink($brokersFile);
            @unlink($masterStocksFile);
            return;
        }

        // Split JSON into Core and History
        $historyData = [
            'insiderData' => $result['insiderData'] ?? null,
            'monthlyData' => $result['monthlyData'] ?? null,
        ];
        
        unset($result['insiderData']);
        unset($result['monthlyData']);

        $coreJson = json_encode($result);
        $historyJson = json_encode($historyData);

        // Save JSON files
        $jsonFileName = 'ownership_data_' . $snapshot->id . '.json';
        $historyFileName = 'ownership_history_' . $snapshot->id . '.json';
        
        Storage::disk('public')->put('ownership_data/' . $jsonFileName, $coreJson);
        Storage::disk('public')->put('ownership_data/' . $historyFileName, $historyJson);
        
        // Update snapshot to point to this JSON
        DB::table('ownership_snapshots')
            ->where('id', $this->snapshotId)
            ->update([
                'file_path' => 'ownership_data/' . $jsonFileName,
                'updated_at' => now(),
            ]);

        Log::info("Successfully built JSON for snapshot {$this->snapshotId}");
        try {
            \Artisan::call('ownership:enrich-values');
        } catch (\Throwable $e) {
            Log::warning("ownership:enrich-values skipped: " . $e->getMessage());
        }
        @unlink($brokersFile);
        @unlink($masterStocksFile);
    }
}

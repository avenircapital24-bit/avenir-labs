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

    public $timeout = 1800;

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

        // Carry over previously ingested Laporan IDX disclosures & controller audits from prior ownership_data_*.json
        $existingCoreFiles = glob(storage_path('app/public/ownership_data/ownership_data_*.json')) ?: [];
        usort($existingCoreFiles, function ($a, $b) {
            preg_match('/ownership_data_(\d+)\.json/', $a, $ma);
            preg_match('/ownership_data_(\d+)\.json/', $b, $mb);
            return ((int) ($mb[1] ?? 0)) - ((int) ($ma[1] ?? 0));
        });

        if (!isset($result['changes']) || !is_array($result['changes'])) {
            $result['changes'] = [];
        }
        if (!isset($result['audits']) || !is_array($result['audits'])) {
            $result['audits'] = [];
        }

        $seenChangeKeys = [];
        foreach ($result['changes'] as $c) {
            $k = implode('|', [
                $c['date'] ?? '',
                $c['ticker'] ?? '',
                $c['investor'] ?? '',
                $c['direction'] ?? '',
                (string) ($c['latestShares'] ?? ''),
            ]);
            $seenChangeKeys[$k] = true;
        }

        $carriedIdxChanges = [];
        foreach ($existingCoreFiles as $prevFile) {
            $prevData = @json_decode(@file_get_contents($prevFile), true);
            if (!is_array($prevData)) continue;

            foreach ($prevData['changes'] ?? [] as $c) {
                if (($c['source'] ?? '') !== 'Laporan IDX' && empty($c['pdfUrl'])) continue;
                $k = implode('|', [
                    $c['date'] ?? '',
                    $c['ticker'] ?? '',
                    $c['investor'] ?? '',
                    $c['direction'] ?? '',
                    (string) ($c['latestShares'] ?? ''),
                ]);
                if (!isset($seenChangeKeys[$k])) {
                    $seenChangeKeys[$k] = true;
                    $carriedIdxChanges[] = $c;
                }
            }

            foreach ($prevData['audits'] ?? [] as $ek => $aud) {
                if (!empty($aud['pdfLink']) && empty($result['audits'][$ek]['pdfLink'])) {
                    if (!isset($result['audits'][$ek])) {
                        $result['audits'][$ek] = $aud;
                    } else {
                        $result['audits'][$ek]['pdfLink'] = $aud['pdfLink'];
                        if (empty($result['audits'][$ek]['ubo']) && !empty($aud['ubo'])) {
                            $result['audits'][$ek]['ubo'] = $aud['ubo'];
                        }
                    }
                }
            }
        }

        if (!empty($carriedIdxChanges)) {
            $result['changes'] = array_merge($carriedIdxChanges, $result['changes']);
        }

        // Also inject carried-over Laporan IDX into the latest snapshot of insiderData
        if (!empty($carriedIdxChanges) && isset($result['insiderData']['snapshots']) && is_array($result['insiderData']['snapshots']) && count($result['insiderData']['snapshots']) > 0) {
            $lastIdx = count($result['insiderData']['snapshots']) - 1;
            $latestSnap = &$result['insiderData']['snapshots'][$lastIdx];
            if (!isset($latestSnap['issuers']) || !is_array($latestSnap['issuers'])) {
                $latestSnap['issuers'] = [];
            }
            foreach ($carriedIdxChanges as $c) {
                $tkr = strtoupper(trim((string) ($c['ticker'] ?? '')));
                if (!$tkr) continue;
                if (!isset($latestSnap['issuers'][$tkr])) {
                    $latestSnap['issuers'][$tkr] = [];
                }
                $reporter = $c['investor'] ?? 'Pengendali / Direksi';
                $sharesAfter = $c['latestShares'] ?? null;
                $pdfUrl = $c['pdfUrl'] ?? null;
                $exists = false;
                foreach ($latestSnap['issuers'][$tkr] as $exH) {
                    if (($exH['investor'] ?? '') === $reporter && (string) ($exH['sharesNow'] ?? '') === (string) $sharesAfter && ($exH['pdfUrl'] ?? '') === $pdfUrl) {
                        $exists = true;
                        break;
                    }
                }
                if (!$exists) {
                    $act = strtoupper((string) ($c['direction'] ?? 'BUY'));
                    $delta = (float) ($c['deltaShares'] ?? $c['magnitude'] ?? 0);
                    $latestSnap['issuers'][$tkr][] = [
                        'investor' => $reporter,
                        'sharesNow' => $sharesAfter,
                        'sharesPrev' => $c['prevShares'] ?? null,
                        'change' => ($act === 'SELL' ? -1 : 1) * abs($delta),
                        'pctNow' => $c['latestPct'] ?? null,
                        'pctPrev' => $c['prevPct'] ?? null,
                        'source' => 'Laporan IDX',
                        'lf' => $c['localForeign'] ?? 'L',
                        'type' => $c['position'] ?? 'Pengendali / Direksi',
                        'purpose' => $c['purpose'] ?? null,
                        'avgPrice' => $c['avgPrice'] ?? null,
                        'totalValue' => $c['totalValue'] ?? null,
                        'pdfUrl' => $pdfUrl,
                    ];
                }
            }
            unset($latestSnap);
        }

        // Split JSON into Core and History
        $historyData = [
            'insiderData' => $result['insiderData'] ?? null,
            'monthlyData' => $result['monthlyData'] ?? null,
        ];
        
        unset($result['insiderData']);
        unset($result['monthlyData']);

        $coreJson = json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $historyJson = json_encode($historyData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        // Save JSON files
        $jsonFileName = 'ownership_data_' . $snapshot->id . '.json';
        $historyFileName = 'ownership_history_' . $snapshot->id . '.json';
        
        Storage::disk('public')->put('ownership_data/' . $jsonFileName, $coreJson);
        Storage::disk('public')->put('ownership_data/' . $historyFileName, $historyJson);
        @chmod(Storage::disk('public')->path('ownership_data/' . $jsonFileName), 0664);
        @chmod(Storage::disk('public')->path('ownership_data/' . $historyFileName), 0664);
        
        // Update snapshot to point to this JSON
        DB::table('ownership_snapshots')
            ->where('id', $this->snapshotId)
            ->update([
                'file_path' => 'ownership_data/' . $jsonFileName,
                'updated_at' => now(),
            ]);

        // Re-apply Master Konglomerasi if present so new KSEI snapshots preserve conglomerate chains
        $kongloExcelPath = storage_path('app/private/ownership_excel/Master_Konglomerasi.xlsx');
        if (is_file($kongloExcelPath)) {
            $kongloScript = base_path('scripts/build_konglo_data.py');
            $dataDir = storage_path('app/public/ownership_data');
            $kCmd = 'python3 ' . escapeshellarg($kongloScript) . ' ' . escapeshellarg($kongloExcelPath) . ' --data-dir=' . escapeshellarg($dataDir);
            @shell_exec($kCmd);
        }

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

<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;

class ReingestIdxPdfCommand extends Command
{
    protected $signature = 'ownership:reingest-idx';
    protected $description = 'Re-parse all stored IDX PDFs and re-inject them into latest ownership_data and ownership_history JSON';

    public function handle(): int
    {
        $this->info("Scanning storage/app/public/idx_pdfs for PDF files...");
        $pdfDir = storage_path('app/public/idx_pdfs');
        if (!is_dir($pdfDir)) {
            $this->error("Directory {$pdfDir} does not exist.");
            return self::FAILURE;
        }

        $pdfFiles = glob($pdfDir . '/*.pdf') ?: [];
        $this->info("Found " . count($pdfFiles) . " PDF files.");
        if (empty($pdfFiles)) {
            return self::SUCCESS;
        }

        $dir = storage_path('app/public/ownership_data');
        $coreFiles = glob($dir . '/ownership_data_*.json');
        if (empty($coreFiles)) {
            $this->error("No ownership_data_*.json found.");
            return self::FAILURE;
        }

        usort($coreFiles, function ($a, $b) {
            preg_match('/ownership_data_(\d+)\.json/', $a, $ma);
            preg_match('/ownership_data_(\d+)\.json/', $b, $mb);
            return ((int) ($mb[1] ?? 0)) - ((int) ($ma[1] ?? 0));
        });

        $latestCoreFile = $coreFiles[0];
        $coreData = json_decode(file_get_contents($latestCoreFile), true);
        if (!$coreData) {
            $this->error("Failed to decode {$latestCoreFile}");
            return self::FAILURE;
        }

        preg_match('/ownership_data_(\d+)\.json/', $latestCoreFile, $m);
        $snapshotId = isset($m[1]) ? (int)$m[1] : null;
        $historyFile = $snapshotId ? ($dir . '/ownership_history_' . $snapshotId . '.json') : null;
        $historyData = ($historyFile && file_exists($historyFile)) ? json_decode(file_get_contents($historyFile), true) : null;

        if (!isset($coreData['audits'])) $coreData['audits'] = [];
        if (!isset($coreData['changes'])) $coreData['changes'] = [];

        $pdfArgs = [];
        foreach ($pdfFiles as $fullPath) {
            $fileName = basename($fullPath);
            $publicUrl = '/storage/idx_pdfs/' . $fileName;
            $pdfArgs[] = escapeshellarg($fullPath . '::' . $publicUrl);
        }

        $this->info("Parsing " . count($pdfArgs) . " PDFs with scripts/parse_idx_pdf.py...");
        $scriptPath = base_path('scripts/parse_idx_pdf.py');
        $allItems = [];
        foreach (array_chunk($pdfArgs, 20) as $chunk) {
            $cmd = "python3 " . escapeshellarg($scriptPath) . " " . implode(' ', $chunk);
            $out = shell_exec($cmd);
            $res = json_decode((string) $out, true);
            if ($res && isset($res['items']) && is_array($res['items'])) {
                foreach ($res['items'] as $item) {
                    $allItems[] = $item;
                }
            }
        }

        $this->info("Successfully parsed " . count($allItems) . " items. Ingesting into JSON...");
        $ingestedCount = 0;
        foreach ($allItems as $item) {
            if (($item['status'] ?? '') !== 'success') continue;
            $ticker = strtoupper(trim($item['ticker'] ?? ''));
            if (!$ticker) continue;

            $entityKey = 'E:' . $ticker;
            $reporter = trim($item['reporter_name'] ?? '');
            $sharesAfter = $item['shares_after'] ?? null;
            $pctAfter = $item['pct_after'] ?? null;
            $deltaShares = $item['delta_shares'] ?? 0;
            $deltaPct = $item['delta_pct'] ?? null;
            $action = strtoupper($item['action'] ?? 'BUY');
            $pdfUrl = $item['pdf_url'] ?? null;
            $date = $item['date'] ?? date('d-M-Y');
            $position = $item['position'] ?? 'Pengendali / Direksi';

            $isController = !empty($item['is_controller']);
            $isCorporate = (bool) preg_match('/^(PT|CV|UD|Yayasan|Koperasi|Limited|Ltd|Corp|Inc)/i', $reporter);

            if (!isset($coreData['audits'][$entityKey])) {
                $coreData['audits'][$entityKey] = [
                    'ticker' => $ticker,
                    'issuer' => $ticker,
                    'ubo' => $isController ? $reporter : '',
                    'controller' => [
                        'name' => $isController ? $reporter : '',
                        'pct' => $isController ? ($pctAfter ?? 50) : null,
                        'type' => $position
                    ],
                    'pdfLink' => $pdfUrl,
                    'pengendaliLangsung' => $isController ? ($reporter . ($pctAfter ? " ({$pctAfter}%)" : '')) : '',
                    'statusEkstraksi' => 'Berhasil'
                ];
            } elseif ($isController) {
                if ($pdfUrl) $coreData['audits'][$entityKey]['pdfLink'] = $pdfUrl;
                if ($reporter) {
                    $coreData['audits'][$entityKey]['ubo'] = $reporter;
                    $coreData['audits'][$entityKey]['controller']['name'] = $reporter;
                    if ($pctAfter) $coreData['audits'][$entityKey]['controller']['pct'] = $pctAfter;
                    if ($position) $coreData['audits'][$entityKey]['controller']['type'] = $position;
                    $coreData['audits'][$entityKey]['pengendaliLangsung'] = $reporter . ($pctAfter ? " ({$pctAfter}%)" : '');
                }
                $coreData['audits'][$entityKey]['statusEkstraksi'] = 'Berhasil';
            }

            $changeEntry = [
                'from' => ($isCorporate ? 'C:' : 'I:') . ($reporter ?: 'IDX-REPORTER'),
                'to' => $entityKey,
                'investor' => $reporter ?: 'Pengendali / Direksi',
                'ticker' => $ticker,
                'issuer' => $ticker,
                'direction' => $action,
                'latestPct' => $pctAfter,
                'prevPct' => $item['pct_before'] ?? null,
                'deltaPct' => $deltaPct,
                'latestShares' => $sharesAfter,
                'prevShares' => $item['shares_before'] ?? null,
                'deltaShares' => $deltaShares,
                'magnitude' => $deltaShares,
                'localForeign' => 'L',
                'classification' => $isCorporate ? 'Corporate' : 'Individual',
                'isGovernment' => false,
                'source' => 'Laporan IDX',
                'pdfUrl' => $pdfUrl,
                'date' => $date,
                'avgPrice' => $item['avg_price'] ?? null,
                'totalValue' => $item['total_value'] ?? null,
                'purpose' => !empty($item['purpose']) ? $item['purpose'] : null,
                'position' => $position
            ];

            $alreadyInChanges = false;
            foreach ($coreData['changes'] as $existing) {
                if (($existing['source'] ?? '') === 'Laporan IDX' &&
                    ($existing['ticker'] ?? '') === $ticker &&
                    ($existing['investor'] ?? '') === $reporter &&
                    ($existing['pdfUrl'] ?? '') === $pdfUrl &&
                    (string)($existing['latestShares'] ?? '') === (string)$sharesAfter) {
                    $alreadyInChanges = true;
                    break;
                }
            }
            if (!$alreadyInChanges) {
                array_unshift($coreData['changes'], $changeEntry);
                $ingestedCount++;
            }

            if ($historyData && isset($historyData['insiderData']['snapshots']) && count($historyData['insiderData']['snapshots']) > 0) {
                $lastSnapIdx = count($historyData['insiderData']['snapshots']) - 1;
                $firstSnap = &$historyData['insiderData']['snapshots'][$lastSnapIdx];
                if (!isset($firstSnap['issuers'][$ticker])) {
                    $firstSnap['issuers'][$ticker] = [];
                }
                $alreadyInHistory = false;
                foreach ($firstSnap['issuers'][$ticker] as $exH) {
                    if (($exH['source'] ?? '') === 'Laporan IDX' &&
                        ($exH['investor'] ?? '') === $reporter &&
                        ($exH['pdfUrl'] ?? '') === $pdfUrl &&
                        (string)($exH['sharesNow'] ?? '') === (string)$sharesAfter) {
                        $alreadyInHistory = true;
                        break;
                    }
                }
                if (!$alreadyInHistory) {
                    $firstSnap['issuers'][$ticker][] = [
                        'investor' => $reporter,
                        'sharesNow' => $sharesAfter,
                        'sharesPrev' => $item['shares_before'] ?? null,
                        'change' => ($action === 'BUY' ? 1 : -1) * $deltaShares,
                        'pctNow' => $pctAfter,
                        'pctPrev' => $item['pct_before'] ?? null,
                        'source' => 'Laporan IDX',
                        'lf' => 'L',
                        'type' => $position,
                        'purpose' => !empty($item['purpose']) ? $item['purpose'] : null,
                        'avgPrice' => $item['avg_price'] ?? null,
                        'totalValue' => $item['total_value'] ?? null,
                        'pdfUrl' => $pdfUrl
                    ];
                }
            }
        }

        $writeAtomic = function (string $targetPath, string $content) {
            $tmp = $targetPath . '.tmp_' . uniqid();
            file_put_contents($tmp, $content);
            @chmod($tmp, 0664);
            rename($tmp, $targetPath);
        };

        $writeAtomic($latestCoreFile, json_encode($coreData));
        if ($historyFile && $historyData) {
            $writeAtomic($historyFile, json_encode($historyData));
        }

        $this->info("Ingested {$ingestedCount} new IDX disclosures into Snapshot #{$snapshotId}.");

        $this->info("Running ownership:enrich-values...");
        \Artisan::call('ownership:enrich-values');
        $this->info("Enrichment done!");

        return self::SUCCESS;
    }
}

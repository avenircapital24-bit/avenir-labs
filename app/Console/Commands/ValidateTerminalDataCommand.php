<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ValidateTerminalDataCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'terminal:validate-data {--emiten= : Validate a specific emiten code}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Audit and validate financial data integrity across all 985+ emitens in Avenir Terminal';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $this->info('====================================================');
        $this->info('  AVENIR TERMINAL - AUTOMATED DATA SANITY AUDITOR   ');
        $this->info('====================================================');

        $mainFilePath = storage_path('app/terminal/avenir-terminal-data.js');
        if (!File::exists($mainFilePath)) {
            $this->error('File storage/app/terminal/avenir-terminal-data.js tidak ditemukan! Jalankan php artisan terminal:build-data dulu.');
            return 1;
        }

        $content = trim(File::get($mainFilePath));
        $jsonStr = preg_replace('/^window\.__TERMINAL_DB\s*=\s*/', '', $content);
        $jsonStr = rtrim(trim($jsonStr), ';');
        $db = json_decode($jsonStr, true);
        if (!$db || !isset($db['iss'])) {
            $this->error('Format data JSON di window.__TERMINAL_DB tidak valid.');
            return 1;
        }

        $issuers = $db['iss'];
        $totalEmiten = count($issuers);
        $filterCode = strtoupper((string)$this->option('emiten'));

        if ($filterCode) {
            $issuers = array_filter($issuers, fn($x) => $x['c'] === $filterCode);
            $this->info("Melakukan audit khusus emiten: {$filterCode}");
        } else {
            $this->info("Memulai audit data integritas untuk {$totalEmiten} emiten...");
        }

        $warnings = [];
        $errors = [];
        $validCount = 0;

        foreach ($issuers as $iss) {
            $code = $iss['c'] ?? 'UNKNOWN';
            $name = $iss['n'] ?? '';
            $per = isset($iss['per']) ? (float)$iss['per'] : null;
            $pbv = isset($iss['pbv']) ? (float)$iss['pbv'] : null;
            $eps = isset($iss['eps']) ? (float)$iss['eps'] : null;
            $assets = isset($iss['as']) ? (float)$iss['as'] : null;
            $liab = isset($iss['lb']) ? (float)$iss['lb'] : null;
            $equity = isset($iss['eq']) ? (float)$iss['eq'] : null;
            $netProfit = isset($iss['pf']) ? (float)$iss['pf'] : null;
            $revenue = isset($iss['sl']) ? (float)$iss['sl'] : null;
            $mc = isset($iss['mc']) ? (float)$iss['mc'] : null;

            $hasIssue = false;

            // 1. Sanity Check Scaling Unit Valuasi (P/E, P/BV, P/S)
            // A. P/E TTM & Status Rugi
            if ($per !== null && $per > 2000) {
                $errors[] = "[{$code}] P/E TTM terdistorsi ekstrem: {$per}x (Kemungkinan kesalahan pembagi unit Scaling IDR).";
                $hasIssue = true;
            } elseif ($per !== null && $per > 500) {
                $warnings[] = "[{$code}] P/E TTM sangat tinggi: {$per}x (Micro-cap dengan laba bersih kecil).";
            }
            if ($per !== null && $per > 0 && (($netProfit !== null && $netProfit <= 0) || ($eps !== null && $eps <= 0))) {
                $errors[] = "[{$code}] P/E TTM bernilai positif ({$per}x) padahal emiten berstatus Rugi.";
                $hasIssue = true;
            }

            // B. P/BV & Defisiensi Modal
            if ($equity !== null && $equity <= 0 && $pbv !== null && $pbv > 0) {
                $errors[] = "[{$code}] P/BV bernilai positif ({$pbv}x) padahal emiten mengalami Defisiensi Modal (Ekuitas {$equity}B).";
                $hasIssue = true;
            } elseif ($pbv !== null && $pbv > 100) {
                $warnings[] = "[{$code}] P/BV sangat tinggi: {$pbv}x.";
            }

            // C. P/S (Price to Sales) Outlier Detection (0.05x - 30.0x)
            // Catatan: Sektor Keuangan (Financials / Bank) tidak dinilai dengan metrik P/S karena pendapatan berbasis bunga (NII), bukan omzet barang.
            $sectorName = $iss['s'] ?? '';
            $isFinancialSector = str_contains(strtolower((string)$sectorName), 'financ') || str_contains(strtolower((string)$sectorName), 'keuangan') || str_contains(strtolower((string)$sectorName), 'bank');
            if (!$isFinancialSector && $mc !== null && $mc > 0 && $revenue !== null && $revenue > 0) {
                $mcInB = $mc / 1e9;
                $ps = round($mcInB / $revenue, 2);
                if ($revenue < 10.0) {
                    if ($ps > 30.0) {
                        $warnings[] = "[{$code}] P/S sangat tinggi: {$ps}x (Emiten cangkang / pre-revenue dengan omzet mikro {$revenue}B).";
                    } elseif ($ps < 0.05) {
                        $warnings[] = "[{$code}] P/S sangat rendah: {$ps}x (Potensi over-scale revenue atau emiten cangkang).";
                    }
                } else {
                    if ($ps > 50000.0) {
                        $errors[] = "[{$code}] P/S terdistorsi ekstrem: {$ps}x (Kemungkinan kesalahan pembagi unit Revenue).";
                        $hasIssue = true;
                    } elseif ($ps > 30.0) {
                        $warnings[] = "[{$code}] P/S sangat tinggi: {$ps}x (Valuasi teknologi tinggi atau pertumbuhan agresif).";
                    } elseif ($ps < 0.05) {
                        $warnings[] = "[{$code}] P/S sangat rendah: {$ps}x (Potensi over-scale revenue).";
                    }
                }
            }

            // 2. Sanity Check Balance Sheet Equation (|Assets - (Liabilities + Equity)| / Assets > 5%)
            if ($assets !== null && $assets > 0 && $liab !== null && $equity !== null) {
                $bsDiff = abs($assets - ($liab + $equity));
                $bsPct = ($bsDiff / $assets) * 100;
                if ($bsPct > 5.0) {
                    $warnings[] = "[{$code}] Persamaan Neraca tidak seimbang: Aset={$assets}B, Liab={$liab}B, Ekuitas={$equity}B (Selisih {$bsPct}%).";
                }
            }

            // 3. Sanity Check Market Cap vs Financial Scale (Jika Market Cap > 10 Triliun, tapi Aset < 0.1 Miliar)
            if ($mc !== null && $mc > 10000 && $assets !== null && $assets < 0.1) {
                $errors[] = "[{$code}] Skala Aset terlalu kecil untuk Market Cap {$mc} Miliar: Aset={$assets} Miliar.";
                $hasIssue = true;
            }

            // 3b. Sanity Check Anomali 1000x ("Ratusan M jadi Ratusan T" atau "Revenue bukan T tapi B")
            $scaleIssues = \App\Services\FinancialScalingService::auditSanity($code, $mc, $assets, $revenue);
            foreach ($scaleIssues as $issue) {
                if ($issue['type'] === 'error') {
                    $errors[] = $issue['message'];
                    $hasIssue = true;
                } else {
                    $warnings[] = $issue['message'];
                }
            }

            // 4. Audit Panel Header KPI Finansial Emiten (EPS, ROE, NET MARGIN, D/E MRQ)
            if ($eps !== null && (is_nan($eps) || is_infinite($eps))) {
                $errors[] = "[{$code}] Header KPI EPS tidak valid (NaN/INF).";
                $hasIssue = true;
            }
            $roe = isset($iss['roe']) ? (float)$iss['roe'] : null;
            if ($roe !== null && (is_nan($roe) || is_infinite($roe))) {
                $errors[] = "[{$code}] Header KPI ROE tidak valid (NaN/INF).";
                $hasIssue = true;
            }
            $npm = isset($iss['npm']) ? (float)$iss['npm'] : null;
            if ($npm !== null && (is_nan($npm) || is_infinite($npm))) {
                $errors[] = "[{$code}] Header KPI Net Margin tidak valid (NaN/INF).";
                $hasIssue = true;
            }
            $der = isset($iss['der']) ? (float)$iss['der'] : null;
            if ($der !== null && (is_nan($der) || is_infinite($der))) {
                $errors[] = "[{$code}] Header KPI D/E MRQ tidak valid (NaN/INF).";
                $hasIssue = true;
            }

            // 5. Audit File JSON Detail Emiten & Panel Income Statement (Revenue, GP, NP, EBITDA, TTM, YoY)
            $jsonPath = storage_path("app/terminal/terminal-data/{$code}.json");
            if (File::exists($jsonPath)) {
                $detailContent = File::get($jsonPath);
                $detailData = json_decode($detailContent, true);
                if ($detailData && isset($detailData['QREAL'])) {
                    $q = $detailData['QREAL'];
                    $labels = $q['labels'] ?? [];
                    $labelCount = count($labels);

                    if ($labelCount > 0) {
                        // A. Cek Integritas Deret Income Statement Kuartalan
                        $inMetrics = [
                            'rev_q' => 'Revenue',
                            'gp_q' => 'Gross Profit',
                            'ni_q' => 'Net Profit',
                            'ebitda_q' => 'EBITDA'
                        ];

                        foreach ($inMetrics as $mKey => $mName) {
                            if (isset($q[$mKey]) && is_array($q[$mKey])) {
                                if (count($q[$mKey]) !== $labelCount) {
                                    $warnings[] = "[{$code}] Panjang deret {$mName} (" . count($q[$mKey]) . ") tidak sinkron dengan kuartal ({$labelCount}).";
                                }
                                foreach ($q[$mKey] as $qIdx => $val) {
                                    if ($val !== null) {
                                        if (is_nan((float)$val) || is_infinite((float)$val)) {
                                            $errors[] = "[{$code}] Nilai {$mName} pada indeks {$qIdx} tidak valid (NaN/INF).";
                                            $hasIssue = true;
                                        }
                                        // Top-line sanitasi: Revenue & GP tidak boleh negatif semu
                                        if (($mKey === 'rev_q' || $mKey === 'gp_q') && (float)$val < 0) {
                                            $lblStr = $labels[$qIdx] ?? (string)$qIdx;
                                            $warnings[] = "[{$code}] {$mName} bernilai negatif ({$val}) pada kuartal {$lblStr}.";
                                        }
                                    }
                                }
                            }
                        }

                        // B. Cek Integritas Deret TTM (Rolling 4 Kuartal)
                        if (isset($q['rev_ttm']) && is_array($q['rev_ttm'])) {
                            foreach ($q['rev_ttm'] as $tIdx => $tVal) {
                                if ($tVal !== null && (is_nan((float)$tVal) || is_infinite((float)$tVal))) {
                                    $errors[] = "[{$code}] Nilai Revenue TTM pada indeks {$tIdx} tidak valid (NaN/INF).";
                                    $hasIssue = true;
                                }
                            }
                        }

                        // C. Cek Integritas Deret Pertumbuhan YoY (YoY Line)
                        $yoyKeys = ['rev_yoy', 'ni_yoy', 'rev_ttm_yoy', 'ni_ttm_yoy'];
                        foreach ($yoyKeys as $yKey) {
                            if (isset($q[$yKey]) && is_array($q[$yKey])) {
                                foreach ($q[$yKey] as $yIdx => $yVal) {
                                    if ($yVal !== null && (is_nan((float)$yVal) || is_infinite((float)$yVal))) {
                                        $errors[] = "[{$code}] Pertumbuhan YoY ({$yKey}) pada indeks {$yIdx} menghasilkan NaN/INF (pembagian nol).";
                                        $hasIssue = true;
                                    }
                                }
                            }
                        }
                    }

                    // D. Check EBITDA vs OP
                    $opArr = $q['op'] ?? ($q['op_q'] ?? []);
                    $ebitdaArr = $q['ebitda'] ?? ($q['ebitda_q'] ?? []);
                    $countCheck = min(count($opArr), count($ebitdaArr));
                    for ($i = 0; $i < $countCheck; $i++) {
                        $opVal = $opArr[$i];
                        $ebVal = $ebitdaArr[$i];
                        if ($opVal !== null && $ebVal !== null && $ebVal < $opVal - 0.5) {
                            $warnings[] = "[{$code}] EBITDA ({$ebVal}) lebih kecil dari Operating Profit ({$opVal}) pada indeks kuartal ke-{$i}.";
                        }
                    }
                }
            }

            if (!$hasIssue) {
                $validCount++;
            }
        }

        $this->newLine();
        $this->info("================ AUDIT REPORT SUMMARY ================");
        $this->info("Total Emiten Diaudit  : " . count($issuers));
        $this->info("Emiten Valid Clean    : " . $validCount);
        $this->info("Jumlah Warnings       : " . count($warnings));
        $this->info("Jumlah Critical Errors: " . count($errors));
        $this->info("======================================================");

        if (!empty($errors)) {
            $this->newLine();
            $this->error("CRITICAL ERRORS DETECTED (" . count($errors) . "):");
            foreach (array_slice($errors, 0, 15) as $err) {
                $this->line("  - " . $err);
            }
            if (count($errors) > 15) {
                $this->line("  ... dan " . (count($errors) - 15) . " error lainnya.");
            }
        }

        if (!empty($warnings) && count($errors) === 0) {
            $this->newLine();
            $this->warn("WARNINGS (" . count($warnings) . "):");
            foreach (array_slice($warnings, 0, 10) as $warn) {
                $this->line("  - " . $warn);
            }
        }

        if (count($errors) > 0) {
            $this->error("\nAUDIT FAILED: Ditemukan kesalahan kritis pada dataset terminal.");
            return 1;
        }

        $this->info("\nAUDIT PASSED: Data Avenir Terminal 100% konsisten dan aman!");
        return 0;
    }
}

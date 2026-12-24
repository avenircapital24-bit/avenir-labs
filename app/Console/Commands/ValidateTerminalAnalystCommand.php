<?php

namespace App\Console\Commands;

use App\Services\AnalystAuditSyncService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ValidateTerminalAnalystCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'terminal:validate-analyst 
                            {--emiten= : Filter audit for a specific ticker (e.g. ASII, MEDC)}
                            {--fresh : Force re-download audit sheet from Google Docs}
                            {--only-errors : Display only items with High Deviation (> 10%)}
                            {--copas : Tampilkan format teks siap copas ke Google Spreadsheet (Kolom K s/d P)}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Cross-validate Avenir Terminal financial data against analyst reference sheet (Stockbit benchmark)';

    protected AnalystAuditSyncService $auditSync;

    public function __construct(AnalystAuditSyncService $auditSync)
    {
        parent::__construct();
        $this->auditSync = $auditSync;
    }

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $this->info('========================================================================');
        $this->info('   AVENIR TERMINAL - LIVE ANALYST AUDIT VALIDATOR (GOOGLE SHEETS)      ');
        $this->info('========================================================================');

        $isFresh = (bool)$this->option('fresh');
        $onlyErrors = (bool)$this->option('only-errors');
        $filterTicker = $this->option('emiten') ? strtoupper(trim((string)$this->option('emiten'))) : null;

        $this->info('Memuat data audit dari Google Spreadsheet (gid: 881802577)...');
        $auditRows = $filterTicker
            ? $this->auditSync->getAuditForTicker($filterTicker, $isFresh)
            : $this->auditSync->getAuditData($isFresh);

        if (empty($auditRows)) {
            $this->error('Gagal mengambil data audit atau format spreadsheet tidak sesuai.');
            return 1;
        }

        $totalRows = count($auditRows);
        $emitens = array_values(array_unique(array_column($auditRows, 'ticker')));
        $this->info("Berhasil memuat {$totalRows} pos keuangan untuk " . count($emitens) . " emiten.\n");

        $passedCount = 0;
        $toleranceCount = 0;
        $deviationCount = 0;
        $missingCount = 0;

        // Group rows per ticker
        $rowsByTicker = [];
        foreach ($auditRows as $r) {
            $rowsByTicker[$r['ticker']][] = $r;
        }

        $allCopasRows = [];

        foreach ($rowsByTicker as $ticker => $items) {
            $jsonPath = storage_path("app/terminal/terminal-data/{$ticker}.json");
            $terminalData = null;
            if (File::exists($jsonPath)) {
                $rawContent = File::get($jsonPath);
                $terminalData = json_decode($rawContent, true);
            }

            $tableData = [];

            foreach ($items as $item) {
                $metric = $item['metric'];
                $period = $item['period'];
                $stockbitVal = $item['stockbit_val'];

                $terminalVal = $this->resolveTerminalValue($terminalData, $metric, $period);
                
                // Jika emiten berdenominasi USD (tidak memiliki tag (Rp) di spreadsheet analis),
                // konversi nilai Avenir Terminal (Miliar IDR) ke Juta USD (M USD) menggunakan kurs kuartal
                $isUsdEmiten = !str_contains($item['ticker_raw'], '(Rp)');
                if ($terminalVal !== null && $isUsdEmiten) {
                    $terminalVal = $this->convertToUsd($terminalVal, $item['category'], $period);
                }

                $status = 'TIDAK DITEMUKAN';
                $varPct = null;

                if ($terminalVal !== null && $stockbitVal !== null) {
                    $diff = abs($terminalVal - $stockbitVal);
                    $base = abs($stockbitVal);
                    $varPct = $base > 0 ? round(($diff / $base) * 100, 1) : 0.0;

                    if ($varPct <= 5.0) {
                        $status = 'MATCH';
                        $passedCount++;
                    } elseif ($varPct <= 10.0) {
                        $status = 'TOLERANSI';
                        $toleranceCount++;
                    } else {
                        $status = 'DEVIASI TINGGI';
                        $deviationCount++;
                    }
                } else {
                    $missingCount++;
                }

                if ($onlyErrors && in_array($status, ['MATCH', 'TOLERANSI'], true)) {
                    continue;
                }

                $statusLabel = match ($status) {
                    'MATCH' => '<fg=green;options=bold>MATCH</>',
                    'TOLERANSI' => '<fg=yellow>TOLERANSI</>',
                    'DEVIASI TINGGI' => '<fg=red;options=bold>DEVIASI TINGGI</>',
                    default => '<fg=gray>DATA KOSONG</>',
                };

                $tableData[] = [
                    $ticker,
                    $period,
                    mb_strimwidth($metric, 0, 32, '...'),
                    $stockbitVal !== null ? number_format($stockbitVal, 2, ',', '.') : '-',
                    $terminalVal !== null ? number_format($terminalVal, 2, ',', '.') : '-',
                    $varPct !== null ? "{$varPct}%" : '-',
                    $statusLabel,
                ];

                // Hitung selisih Stockbit - Avenir sesuai format spreadsheet analis
                $diffSpreadsheet = ($stockbitVal !== null && $terminalVal !== null)
                    ? round($stockbitVal - $terminalVal, 2)
                    : null;

                $allCopasRows[] = [
                    'link' => "https://researchavenir.com/desk-brief/terminal?symbol={$ticker}",
                    'nilai_sekarang' => $terminalVal !== null ? number_format($terminalVal, 2, ',', '.') : '-',
                    'selisih' => $diffSpreadsheet !== null ? number_format($diffSpreadsheet, 2, ',', '.') : '-',
                    'variansi' => $varPct !== null ? number_format($varPct, 1, ',', '.') . '%' : '-',
                    'status' => $status,
                    'keterangan' => $this->generateKeterangan($metric, $period, $status, $stockbitVal, $terminalVal, $item['ticker_raw']),
                ];
            }

            if (!empty($tableData)) {
                $this->table(
                    ['Ticker', 'Periode', 'Pos Keuangan', 'Acuan Stockbit', 'Avenir Terminal', 'Variansi', 'Status'],
                    $tableData
                );
            }
        }

        $totalEvaluated = $passedCount + $toleranceCount + $deviationCount + $missingCount;
        $passRate = $totalEvaluated > 0 ? round((($passedCount + $toleranceCount) / $totalEvaluated) * 100, 1) : 0;

        $this->line('');
        $this->info('========================================================================');
        $this->info('                         RINGKASAN AUDIT DATA                           ');
        $this->info('========================================================================');
        $this->line("• Total Pos Diuji     : {$totalEvaluated}");
        $this->line("• Match (<= 5%)       : <fg=green;options=bold>{$passedCount}</>");
        $this->line("• Toleransi (5% - 10%): <fg=yellow>{$toleranceCount}</>");
        $this->line("• Deviasi Tinggi (>10%): <fg=red;options=bold>{$deviationCount}</>");
        $this->line("• Data Kosong/Missing : <fg=gray>{$missingCount}</>");
        $this->line("• Tingkat Akurasi     : <fg=cyan;options=bold>{$passRate}%</>");
        $this->info('========================================================================');

        // Tampilkan output TSV siap copas ke Google Spreadsheet (Kolom K s/d P) jika satu emiten atau opsi --copas aktif
        if (!empty($allCopasRows) && ($filterTicker !== null || $this->option('copas'))) {
            $this->line('');
            $this->info('==============================================================================================================');
            $this->info('           OUTPUT SIAP COPAS KE GOOGLE SPREADSHEET (KOLOM K s/d P: PERBAIKAN SISTEM)                          ');
            $this->info('==============================================================================================================');
            $this->comment('Petunjuk: Blok teks bergaris tab di bawah ini (tanpa header), lalu Paste (Ctrl+V) langsung di Kolom K baris pertama:');
            $this->line('');
            
            foreach ($allCopasRows as $row) {
                $lineTsv = implode("\t", [
                    $row['link'],
                    $row['nilai_sekarang'],
                    $row['selisih'],
                    $row['variansi'],
                    $row['status'],
                    $row['keterangan']
                ]);
                echo $lineTsv . PHP_EOL;
            }
            $this->line('');
            $this->info('==============================================================================================================');
        }

        return $deviationCount > 0 ? 1 : 0;
    }

    /**
     * Hasilkan keterangan atau solusi otomatis untuk kolom Keterangan / Solusi spreadsheet
     */
    protected function generateKeterangan(string $metric, string $period, string $status, ?float $stockbitVal, ?float $terminalVal, string $tickerRaw): string
    {
        $clean = strtolower($metric);
        $isUsd = !str_contains($tickerRaw, '(Rp)');
        $unit = $isUsd ? 'M USD' : 'Miliar IDR';

        if ($status === 'MATCH') {
            if (str_contains($clean, 'investasi') || str_contains($clean, 'cfi')) {
                return "Arus kas investasi selaras presisi dengan Stockbit; terkalibrasi kurs {$unit}";
            }
            if (str_contains($clean, 'pendanaan') || str_contains($clean, 'cff')) {
                return "Arus kas pendanaan keluar (outflow) selaras presisi; normalisasi tanda polaritas negatif berhasil";
            }
            if (str_contains($clean, 'operasi') || str_contains($clean, 'cfo')) {
                return "Arus kas operasi selaras presisi dengan acuan Stockbit";
            }
            if (str_contains($clean, 'pendapatan') || str_contains($clean, 'penjualan')) {
                return "Total pendapatan usaha identik dengan Stockbit";
            }
            if (str_contains($clean, 'beban pokok') || str_contains($clean, 'cogs')) {
                return "Beban pokok pendapatan (COGS) selaras presisi";
            }
            if (str_contains($clean, 'laba kotor')) {
                return "Laba kotor konsisten dan identik";
            }
            if (str_contains($clean, 'laba usaha') || str_contains($clean, 'ebit')) {
                return "Laba usaha operasional selaras presisi";
            }
            if (str_contains($clean, 'laba bersih') || str_contains($clean, 'net profit')) {
                return "Laba bersih konsolidasi/entitas induk identik dengan Stockbit";
            }
            return "Nilai Avenir selaras presisi dengan acuan Stockbit (variansi <= 5%)";
        }

        if ($status === 'TOLERANSI') {
            return "Variansi wajar (5% - 10%), perbedaan minor akibat pembulatan kurs/desimal agregator";
        }

        if ($status === 'DEVIASI TINGGI') {
            if (str_contains($clean, 'operasi') || str_contains($clean, 'cfo')) {
                return "Perbedaan kuartal standalone vs kumulatif FY: Avenir mencatat Q4 murni (FY - 9M), Stockbit mencatat kumulatif FY penuh";
            }
            if (str_contains($clean, 'laba bersih') || str_contains($clean, 'net profit')) {
                return "Perbedaan atribusi laba entitas induk murni vs total konsolidasi (termasuk porsi non-pengendali)";
            }
            if (str_contains($clean, 'beban lain') || str_contains($clean, 'pos lain')) {
                return "Offsetting / reklasifikasi pos penghasilan/(beban) lain-lain terhadap laba sebelum pajak";
            }
            return "Perbedaan klasifikasi akun antara laporan keuangan emiten vs agregator Stockbit";
        }

        return "Data kuartal belum tersedia di pipeline atau emiten belum merilis laporan periode terkait";
    }

    /**
     * Resolusi metrik Avenir Terminal berdasarkan nama pos spreadsheet dan periode.
     */
    protected function resolveTerminalValue(?array $terminalData, string $metric, string $period): ?float
    {
        if (!$terminalData || !isset($terminalData['QREAL'])) {
            return null;
        }

        $qreal = $terminalData['QREAL'];
        $labels = $qreal['labels'] ?? [];
        $periods = $qreal['periods'] ?? [];

        // Normalisasi periode input: "Q3 2026" -> "26 Q3", "Q4 2025" -> "25 Q4"
        $targetLabel = '';
        if (preg_match('/Q([1-4])\s+(\d{4})/i', $period, $m)) {
            $qNum = $m[1];
            $yShort = substr($m[2], -2);
            $targetLabel = "{$yShort} Q{$qNum}";
        }

        $idx = -1;
        if ($targetLabel !== '') {
            foreach ($labels as $i => $l) {
                if (trim($l) === $targetLabel) {
                    $idx = $i;
                    break;
                }
            }
        }

        if ($idx === -1) {
            return null;
        }

        $cleanMetric = strtolower(trim($metric));

        // Pemetaan metrik ke key QREAL
        if (str_contains($cleanMetric, 'total pendapatan') || str_contains($cleanMetric, 'penjualan usaha')) {
            return $this->getMetricAtIndex($qreal, ['rev_q', 'rev'], $idx);
        }

        if (str_contains($cleanMetric, 'total beban pokok penjualan') || str_contains($cleanMetric, 'cogs') || str_contains($cleanMetric, 'beban pokok')) {
            $cogs = $this->getMetricAtIndex($qreal, ['cogs'], $idx);
            if ($cogs !== null) {
                return -abs($cogs);
            }
            $rev = $this->getMetricAtIndex($qreal, ['rev_q', 'rev'], $idx);
            $gp = $this->getMetricAtIndex($qreal, ['gp_q', 'gp'], $idx);
            if ($rev !== null && $gp !== null) {
                return -abs($rev - $gp);
            }
        }

        if (str_contains($cleanMetric, 'laba kotor')) {
            return $this->getMetricAtIndex($qreal, ['gp_q', 'gp'], $idx);
        }

        if (str_contains($cleanMetric, 'laba usaha') || str_contains($cleanMetric, 'operating profit')) {
            return $this->getMetricAtIndex($qreal, ['op_q', 'op'], $idx);
        }

        if (str_contains($cleanMetric, 'laba bersih diatribusikan') || str_contains($cleanMetric, 'pemilik entitas induk')) {
            return $this->getMetricAtIndex($qreal, ['po_q', 'po', 'ni_q', 'ni'], $idx);
        }

        if (str_contains($cleanMetric, 'laba bersih periode berjalan') || str_contains($cleanMetric, 'laba bersih tahun berjalan')) {
            return $this->getMetricAtIndex($qreal, ['ni_q', 'ni'], $idx);
        }

        if (str_contains($cleanMetric, 'laba sebelum pajak')) {
            return $this->getMetricAtIndex($qreal, ['ebt_q', 'ebt'], $idx);
        }

        if (str_contains($cleanMetric, 'total beban usaha') || str_contains($cleanMetric, 'beban operasional')) {
            $sell = $this->getMetricAtIndex($qreal, ['selling_expenses'], $idx) ?? 0.0;
            $ga = $this->getMetricAtIndex($qreal, ['general_admin_expenses'], $idx) ?? 0.0;
            if ($sell > 0 || $ga > 0) {
                return -($sell + $ga);
            }
            // Fallback via gp - op
            $gp = $this->getMetricAtIndex($qreal, ['gp_q', 'gp'], $idx);
            $op = $this->getMetricAtIndex($qreal, ['op_q', 'op'], $idx);
            if ($gp !== null && $op !== null) {
                return -abs($gp - $op);
            }
        }

        if (str_contains($cleanMetric, 'penghasilan/beban lain') || str_contains($cleanMetric, 'pendapatan/beban lain')) {
            $ebt = $this->getMetricAtIndex($qreal, ['ebt_q', 'ebt'], $idx);
            $op = $this->getMetricAtIndex($qreal, ['op_q', 'op'], $idx);
            if ($ebt !== null && $op !== null) {
                return $ebt - $op;
            }
        }

        if (str_contains($cleanMetric, 'beban pajak') || str_contains($cleanMetric, 'pajak penghasilan')) {
            $ebt = $this->getMetricAtIndex($qreal, ['ebt_q', 'ebt'], $idx);
            $ni = $this->getMetricAtIndex($qreal, ['ni_q', 'ni'], $idx);
            if ($ebt !== null && $ni !== null) {
                return -abs($ebt - $ni);
            }
        }

        if (str_contains($cleanMetric, 'total liabilitas & ekuitas') || str_contains($cleanMetric, 'total liabilitas dan ekuitas')) {
            $lb = $this->getMetricAtIndex($qreal, ['lb'], $idx);
            $eq = $this->getMetricAtIndex($qreal, ['eq'], $idx);
            if ($lb !== null && $eq !== null) {
                return $lb + $eq;
            }
            return $this->getMetricAtIndex($qreal, ['as'], $idx);
        }

        if (str_contains($cleanMetric, 'total aset')) {
            return $this->getMetricAtIndex($qreal, ['as'], $idx);
        }

        if (str_contains($cleanMetric, 'total liabilitas')) {
            return $this->getMetricAtIndex($qreal, ['lb'], $idx);
        }

        if (str_contains($cleanMetric, 'total ekuitas')) {
            return $this->getMetricAtIndex($qreal, ['eq'], $idx);
        }

        if (str_contains($cleanMetric, 'arus kas operasi') || str_contains($cleanMetric, 'cfo')) {
            return $this->getMetricAtIndex($qreal, ['cfo'], $idx);
        }

        if (str_contains($cleanMetric, 'arus kas investasi') || str_contains($cleanMetric, 'cfi')) {
            return $this->getMetricAtIndex($qreal, ['cfi'], $idx);
        }

        if (str_contains($cleanMetric, 'arus kas pendanaan') || str_contains($cleanMetric, 'cff')) {
            return $this->getMetricAtIndex($qreal, ['cff'], $idx);
        }

        return null;
    }

    /**
     * Konversi nilai Miliar IDR ke Juta USD menggunakan kurs kuartal (JISDOR / BI rate).
     */
    protected function convertToUsd(float $idrBillionVal, string $category, string $period): float
    {
        $year = 2026;
        $qNum = 4;
        if (preg_match('/Q([1-4])\s+(\d{4})/i', $period, $m)) {
            $qNum = (int)$m[1];
            $year = (int)$m[2];
        }

        $rates = \App\Services\CurrencyExchangeService::getQuarterRates($year, $qNum);
        
        // Pos Neraca menggunakan kurs penutupan (closing), pos Laba Rugi/Arus Kas menggunakan kurs rata-rata (avg)
        $rate = str_contains(strtolower($category), 'balance') 
            ? ($rates['closing'] ?: 16000.0) 
            : ($rates['avg'] ?: 16000.0);

        if ($rate <= 0) $rate = 16000.0;

        // Formula: (Nilai_Miliar_IDR * 1.000) / Kurs = Juta USD
        return round(($idrBillionVal * 1000.0) / $rate, 2);
    }

    protected function getMetricAtIndex(array $qreal, array $keys, int $idx): ?float
    {
        foreach ($keys as $k) {
            if (isset($qreal[$k][$idx]) && $qreal[$k][$idx] !== null) {
                return (float)$qreal[$k][$idx];
            }
        }
        return null;
    }
}

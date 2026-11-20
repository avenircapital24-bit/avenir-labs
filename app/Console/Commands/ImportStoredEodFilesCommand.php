<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Carbon\Carbon;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use Maatwebsite\Excel\Facades\Excel;

class ImportStoredEodFilesCommand extends Command
{
    protected $signature = 'eod:import-stored-files';
    protected $description = 'Meng-import semua file Excel Ringkasan Saham fisik yang tersimpan di storage/app/private ke tabel stock_prices dan foreign_flow_daily';

    public function handle(): int
    {
        $directories = [
            storage_path('app/private/ringkasan_saham'),
            storage_path('app/private/eod-uploads'),
            storage_path('app/ringkasan_saham'),
            storage_path('app/eod-uploads'),
            storage_path('app/public/eod-uploads'),
        ];

        $files = [];
        foreach ($directories as $dir) {
            if (File::exists($dir)) {
                $files = array_merge($files, File::glob($dir . '/*.xlsx'), File::glob($dir . '/*.xls'));
            }
        }

        if (empty($files)) {
            $this->warn("Tidak ditemukan file Excel di direktori storage/app/private.");
            return self::SUCCESS;
        }

        $this->info("Menemukan " . count($files) . " file Excel. Memulai import data...");

        $importedDates = [];

        foreach ($files as $file) {
            $filename = basename($file);
            try {
                $rows = Excel::toArray(new \stdClass(), $file)[0] ?? [];
                if (count($rows) < 2) continue;

                $header = array_map('trim', $rows[0]);
                $codeIdx  = array_search('Kode Saham', $header);
                $dateIdx  = array_search('Tanggal Perdagangan Terakhir', $header);
                $prevIdx  = array_search('Sebelumnya', $header);
                $openIdx  = array_search('Open Price', $header);
                $highIdx  = array_search('Tertinggi', $header);
                $lowIdx   = array_search('Terendah', $header);
                $closeIdx = array_search('Penutupan', $header);
                $volIdx   = array_search('Volume', $header);
                $valIdx   = array_search('Nilai', $header);
                $freqIdx  = array_search('Frekuensi', $header);
                $lsIdx    = array_search('Listed Shares', $header);
                $fSellIdx = array_search('Foreign Sell', $header);
                $fBuyIdx  = array_search('Foreign Buy', $header);

                if ($codeIdx === false || $closeIdx === false) {
                    // Fallback jika header menggunakan format lain
                    $codeIdx  = array_search('stock_code', $header);
                    $closeIdx = array_search('close', $header);
                    if ($codeIdx === false || $closeIdx === false) continue;
                }

                $priceUpserts = [];
                $flowUpserts  = [];
                $detectedDate = null;

                // Coba ambil tanggal dari eod_uploads database jika file tersimpan dengan nama acak
                $dbUpload = DB::table('eod_uploads')
                    ->where('filepath', 'like', "%{$filename}%")
                    ->orWhere('filename', $filename)
                    ->first();
                if ($dbUpload && $dbUpload->trading_date) {
                    $detectedDate = $dbUpload->trading_date;
                }

                // Coba ekstrak tanggal YYYYMMDD dari nama file jika ada
                if (!$detectedDate && preg_match('/\d{8}/', $filename, $m)) {
                    $dStr = $m[0];
                    $y = (int)substr($dStr, 0, 4);
                    if ($y >= 2020 && $y <= 2030) {
                        $detectedDate = substr($dStr, 0, 4) . '-' . substr($dStr, 4, 2) . '-' . substr($dStr, 6, 2);
                    }
                }

                for ($i = 1; $i < count($rows); $i++) {
                    $row = $rows[$i];
                    $kode = trim($row[$codeIdx] ?? '');
                    if (empty($kode) || strlen($kode) > 6) continue;

                    $rawDate = $dateIdx !== false ? ($row[$dateIdx] ?? null) : null;
                    if ($rawDate && !$detectedDate) {
                        try {
                            if (is_numeric($rawDate)) {
                                $detectedDate = Carbon::instance(ExcelDate::excelToDateTimeObject($rawDate))->toDateString();
                            } else {
                                $detectedDate = Carbon::parse($rawDate)->toDateString();
                            }
                        } catch (\Throwable $t) {}
                    }

                    $close   = (float)($row[$closeIdx] ?? 0);
                    $prev    = $prevIdx !== false && (float)($row[$prevIdx] ?? 0) > 0 ? (float)$row[$prevIdx] : $close;
                    $rawOpen = $openIdx !== false ? (float)($row[$openIdx] ?? 0) : 0;
                    $rawHigh = $highIdx !== false ? (float)($row[$highIdx] ?? 0) : 0;
                    $rawLow  = $lowIdx !== false ? (float)($row[$lowIdx] ?? 0) : 0;

                    $open = $rawOpen > 0 ? $rawOpen : ($prev > 0 ? $prev : $close);
                    $high = $rawHigh > 0 ? max($rawHigh, $close, $open) : max($close, $open);
                    $low  = $rawLow > 0 ? min($rawLow, $close, $open) : min($close, $open);
                    $vol   = $volIdx !== false ? (int)($row[$volIdx] ?? 0) : 0;
                    $val   = $valIdx !== false ? (float)($row[$valIdx] ?? 0) : 0;
                    $freq  = $freqIdx !== false ? (int)($row[$freqIdx] ?? 0) : 0;
                    $ls    = $lsIdx !== false ? (int)($row[$lsIdx] ?? 0) : 0;
                    $fBuy  = $fBuyIdx !== false ? (int)($row[$fBuyIdx] ?? 0) : 0;
                    $fSell = $fSellIdx !== false ? (int)($row[$fSellIdx] ?? 0) : 0;
                    $fNet  = $fBuy - $fSell;

                    $priceUpserts[$kode] = [
                        'kode'          => $kode,
                        'open'          => $open,
                        'high'          => $high,
                        'low'           => $low,
                        'close'         => $close,
                        'last_price'    => $prev,
                        'volume'        => $vol,
                        'value'         => $val,
                        'frequency'     => $freq,
                        'listed_shares' => $ls,
                        'foreign_buy'   => $fBuy,
                        'foreign_sell'  => $fSell,
                        'foreign_net'   => $fNet,
                        'source'        => 'ringkasan_saham',
                        'price_type'    => 'close',
                    ];

                    if ($fBuy > 0 || $fSell > 0) {
                        $flowUpserts[$kode] = [
                            'kode'         => $kode,
                            'foreign_buy'  => $fBuy,
                            'foreign_sell' => $fSell,
                            'source'       => 'ringkasan_saham',
                        ];
                    }
                }

                if ($detectedDate && !empty($priceUpserts)) {
                    $importedDates[$detectedDate] = count($priceUpserts);
                    foreach ($priceUpserts as $row) {
                        $row['date'] = $detectedDate;
                        DB::table('stock_prices')->updateOrInsert(
                            ['kode' => $row['kode'], 'date' => $detectedDate],
                            $row
                        );
                    }
                    foreach ($flowUpserts as $row) {
                        $row['date'] = $detectedDate;
                        DB::table('foreign_flow_daily')->updateOrInsert(
                            ['kode' => $row['kode'], 'date' => $detectedDate],
                            $row
                        );
                    }

                    // Synchronize status in eod_uploads table
                    DB::table('eod_uploads')
                        ->where('trading_date', $detectedDate)
                        ->orWhere('filename', $filename)
                        ->update([
                            'status' => 'completed',
                            'processed_rows' => count($priceUpserts),
                            'updated_at' => now(),
                        ]);

                    $this->info("  ✓ {$filename} -> {$detectedDate} (" . count($priceUpserts) . " emiten)");
                }
            } catch (\Throwable $e) {
                $this->warn("  ❌ Error {$filename}: " . $e->getMessage());
            }
        }

        $this->info("Import Selesai. Total tanggal berhasil di-import: " . count($importedDates));
        
        $this->info("Menyinkronkan data terbaru ke Avenir Terminal...");
        \Illuminate\Support\Facades\Artisan::call('terminal:build-data');

        return self::SUCCESS;
    }
}

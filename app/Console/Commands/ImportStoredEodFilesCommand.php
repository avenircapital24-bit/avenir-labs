<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Carbon\Carbon;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use Maatwebsite\Excel\Facades\Excel;
use App\Services\Harga\TulisHargaEod;

class ImportStoredEodFilesCommand extends Command
{
    protected $signature = 'eod:import-stored-files 
                                {--since= : Hanya proses file dengan tanggal trading >= YYYY-MM-DD (default 7 hari terakhir)}
                                {--tanpa-terminal : Jangan menyusun ulang data Terminal sesudahnya}';
    protected $description = 'Meng-import file Excel Ringkasan Saham 7 hari terakhir (atau sejak --since) yang tersimpan di storage/app/private ke tabel stock_prices dan foreign_flow_daily';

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

        $sinceDate = $this->option('since') ? Carbon::parse($this->option('since'))->toDateString() : TulisHargaEod::sejak();
        $importedDates = [];

        foreach ($files as $file) {
            $filename = basename($file);
            try {
                $detectedDate = null;

                // Coba ambil tanggal dari eod_uploads database jika file tersimpan dengan nama acak
                $dbUpload = DB::table('eod_uploads')
                    ->where('file_path', 'like', "%{$filename}%")
                    ->orWhere('filename', $filename)
                    ->first();
                if ($dbUpload && $dbUpload->trading_date) {
                    $detectedDate = Carbon::parse($dbUpload->trading_date)->toDateString();
                }

                // Coba ekstrak tanggal YYYYMMDD dari nama file jika ada
                if (!$detectedDate && preg_match('/\d{8}/', $filename, $m)) {
                    $dStr = $m[0];
                    $y = (int)substr($dStr, 0, 4);
                    if ($y >= 2020 && $y <= 2030) {
                        $detectedDate = substr($dStr, 0, 4) . '-' . substr($dStr, 4, 2) . '-' . substr($dStr, 6, 2);
                    }
                }

                // Berkas lama dilewati sebelum dibuka. Tanpa tanggal, berkas yang disimpan sebelum batas pasti juga lama.
                if (($detectedDate ?? date('Y-m-d', filemtime($file))) < $sinceDate) continue;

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
                for ($i = 1; $i < count($rows); $i++) {
                    $row = $rows[$i];
                    $kode = trim($row[$codeIdx] ?? '');
                    if (empty($kode) || strlen($kode) > 6) continue;

                    $rawDate = $dateIdx !== false ? ($row[$dateIdx] ?? null) : null;
                    if ($rawDate && !$detectedDate) {
                        try {
                            if (is_numeric($rawDate)) {
                                $detectedDate = Carbon::instance(ExcelDate::excelToDateTimeObject($rawDate))->toDateString();
                            } elseif (preg_match('/(\d{1,2})\s+([A-Za-z]+)\s+(\d{4})/', (string)$rawDate, $m)) {
                                $months = ['Jan'=>'01','Feb'=>'02','Mar'=>'03','Apr'=>'04','Mei'=>'05','Jun'=>'06','Jul'=>'07','Agu'=>'08','Agt'=>'08','Sep'=>'09','Okt'=>'10','Nov'=>'11','Des'=>'12'];
                                $monthNum = $months[substr($m[2], 0, 3)] ?? '01';
                                $detectedDate = $m[3] . '-' . $monthNum . '-' . str_pad($m[1], 2, '0', STR_PAD_LEFT);
                            } else {
                                $detectedDate = Carbon::parse($rawDate)->toDateString();
                            }
                        } catch (\Throwable $t) {}
                    }

                    if ($detectedDate && $detectedDate < $sinceDate) {
                        break;
                    }

                    // Kolom yang tidak ada atau kosong di berkas tetap null, bukan 0
                    $angka = fn($idx) => $idx !== false && is_numeric($row[$idx] ?? null) ? (float)$row[$idx] : null;

                    $close   = (float)($row[$closeIdx] ?? 0);
                    $prev    = $prevIdx !== false && (float)($row[$prevIdx] ?? 0) > 0 ? (float)$row[$prevIdx] : null;
                    $rawOpen = $openIdx !== false ? (float)($row[$openIdx] ?? 0) : 0;
                    $rawHigh = $highIdx !== false ? (float)($row[$highIdx] ?? 0) : 0;
                    $rawLow  = $lowIdx !== false ? (float)($row[$lowIdx] ?? 0) : 0;

                    ['open' => $open, 'high' => $high, 'low' => $low] = \App\Imports\StockSummaryImport::normalizeOhlc($rawOpen, $rawHigh, $rawLow);
                    $vol = $angka($volIdx);
                    $val = $angka($valIdx);
                    $freq = $angka($freqIdx);
                    $ls = $angka($lsIdx);
                    $fBuy = $angka($fBuyIdx);
                    $fSell = $angka($fSellIdx);
                    $fNet  = $fBuy !== null && $fSell !== null ? $fBuy - $fSell : null;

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
                            'foreign_buy'  => $fBuy ?? 0,
                            'foreign_sell' => $fSell ?? 0,
                            'source'       => 'ringkasan_saham',
                        ];
                    }
                }

                if ($detectedDate && !empty($priceUpserts)) {
                    $hasil = app(TulisHargaEod::class)->simpan($detectedDate, $priceUpserts, $flowUpserts);

                    // Synchronize status in eod_uploads table
                    DB::table('eod_uploads')
                        ->where('trading_date', $detectedDate)
                        ->orWhere('filename', $filename)
                        ->update([
                            'status' => 'completed',
                            'processed_rows' => count($priceUpserts),
                            'updated_at' => now(),
                        ]);

                    $importedDates[$detectedDate] = $hasil['ditulis'];
                    $this->info("  ✓ {$filename} -> {$detectedDate} ({$hasil['ditulis']} emiten ditulis, " . count($hasil['dipertahankan']) . " dipertahankan karena penutupannya beda)");
                    if ($hasil['dipertahankan']) {
                        $this->line('    dipertahankan: ' . implode(', ', array_slice($hasil['dipertahankan'], 0, 20)));
                    }
                }
            } catch (\Throwable $e) {
                $this->warn("  ❌ Error {$filename}: " . $e->getMessage());
            }
        }

        $this->info("Import Selesai. Total tanggal berhasil di-import: " . count($importedDates));
        
        if ($this->option('tanpa-terminal')) {
            return self::SUCCESS;
        }

        $this->info("Menyinkronkan data terbaru ke Avenir Terminal...");
        $terminalExit = \Illuminate\Support\Facades\Artisan::call('terminal:build-data');
        if ($terminalExit === 2) {
            $this->warn("Data P/E sektor Terminal memakai hasil lama (skrip cache gagal). Hubungi admin bila berulang.");
        }

        return self::SUCCESS;
    }
}

<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use App\Models\EodUpload;
use PhpOffice\PhpSpreadsheet\IOFactory;
use App\Models\StockPrice;
use Carbon\Carbon;

class ReprocessMissingEodCommand extends Command
{
    protected $signature = 'eod:reprocess-missing {--month= : Bulan spesifik YYYY-MM, kosong=semua bulan yang hilang}';
    protected $description = 'Reprocess file EOD yang sudah terupload tapi data-nya kosong di stock_prices (sync, bypass queue)';

    public function handle()
    {
        ini_set('memory_limit', '-1');

        // Temukan bulan yang ada di eod_uploads tapi kosong di stock_prices
        $uploadMonths = DB::table('eod_uploads')
            ->selectRaw("DATE_FORMAT(trading_date, '%Y-%m') as ym")
            ->distinct()->pluck('ym')->toArray();

        $spMonths = DB::table('stock_prices')
            ->selectRaw("DATE_FORMAT(date, '%Y-%m') as ym")
            ->distinct()->pluck('ym')->toArray();

        $missingMonths = array_diff($uploadMonths, $spMonths);
        sort($missingMonths);

        if ($specificMonth = $this->option('month')) {
            $missingMonths = array_filter($missingMonths, fn($m) => $m === $specificMonth);
        }

        if (empty($missingMonths)) {
            $this->info('✅ Tidak ada bulan yang kosong di stock_prices. Semua data sudah lengkap.');
            return 0;
        }

        $this->info('Bulan yang perlu direprocess: ' . implode(', ', $missingMonths));
        $this->info('Total: ' . count($missingMonths) . ' bulan');
        $this->newLine();

        $totalInserted = 0;
        $totalFailed = 0;

        foreach ($missingMonths as $ym) {
            $uploads = EodUpload::where('trading_date', 'like', "$ym%")
                ->orderBy('trading_date')
                ->get();

            $this->info("📅 Memproses bulan $ym (" . count($uploads) . " file)...");

            foreach ($uploads as $upload) {
                if (!$upload->file_path || !Storage::disk('public')->exists($upload->file_path)) {
                    $this->warn("  ⚠️  File tidak ada: {$upload->filename}");
                    $totalFailed++;
                    continue;
                }

                try {
                    $fullPath = Storage::disk('public')->path($upload->file_path);
                    $spreadsheet = IOFactory::load($fullPath);
                    $sheet = $spreadsheet->getActiveSheet();
                    $rows = $sheet->toArray(null, true, true, false);

                    // Ambil header dari baris pertama, normalize
                    $rawHeaders = array_shift($rows);
                    $headers = array_map(fn($h) => strtolower(trim(str_replace([' ', '-', '/'], '_', (string)$h))), $rawHeaders);

                    $inserted = 0;
                    foreach ($rows as $row) {
                        $mapped = array_combine($headers, $row);
                        $kode = $mapped['kode_saham'] ?? $mapped['stock_code'] ?? $mapped['kode'] ?? null;
                        $dateRaw = $mapped['tanggal_perdagangan_terakhir'] ?? $mapped['last_trading_date'] ?? $mapped['date'] ?? null;

                        if (empty($kode) || empty($dateRaw)) continue;

                        $kode = strtoupper(trim((string)$kode));

                        // Parse tanggal
                        try {
                            if (is_numeric($dateRaw)) {
                                $tradingDate = \Carbon\Carbon::instance(\PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject($dateRaw));
                            } elseif (preg_match('/(\d{1,2})\s+([A-Za-z]+)\s+(\d{4})/', (string)$dateRaw, $m)) {
                                $months = ['Jan'=>'01','Feb'=>'02','Mar'=>'03','Apr'=>'04','Mei'=>'05','Jun'=>'06','Jul'=>'07','Agu'=>'08','Agt'=>'08','Sep'=>'09','Okt'=>'10','Nov'=>'11','Des'=>'12'];
                                $monthStr = substr($m[2], 0, 3);
                                $monthNum = $months[$monthStr] ?? '01';
                                $dayStr = str_pad($m[1], 2, '0', STR_PAD_LEFT);
                                $tradingDate = \Carbon\Carbon::parse("{$m[3]}-{$monthNum}-{$dayStr}");
                            } else {
                                $tradingDate = \Carbon\Carbon::parse($dateRaw);
                            }
                        } catch (\Exception $e) {
                            $tradingDate = \Carbon\Carbon::parse($upload->trading_date);
                        }

                        $close = (float)($mapped['penutupan'] ?? $mapped['close'] ?? $mapped['last_price'] ?? 0);
                        $prev  = (float)($mapped['sebelumnya'] ?? $mapped['previous_price'] ?? $close);
                        $open  = (float)($mapped['open_price'] ?? $mapped['open'] ?? 0);
                        $high  = (float)($mapped['tertinggi'] ?? $mapped['high'] ?? 0);
                        $low   = (float)($mapped['terendah'] ?? $mapped['low'] ?? 0);

                        $finalOpen = $open > 0 ? $open : ($prev > 0 ? $prev : $close);
                        $finalHigh = $high > 0 ? max($high, $close, $finalOpen) : max($close, $finalOpen);
                        $finalLow  = $low  > 0 ? min($low, $close, $finalOpen)  : min($close, $finalOpen);

                        $fBuy  = (float)($mapped['foreign_buy'] ?? 0);
                        $fSell = (float)($mapped['foreign_sell'] ?? 0);

                        if ($close <= 0) continue;

                        StockPrice::updateOrCreate(
                            ['kode' => $kode, 'date' => $tradingDate->format('Y-m-d')],
                            [
                                'open' => $finalOpen, 'high' => $finalHigh, 'low' => $finalLow,
                                'close' => $close, 'last_price' => $prev,
                                'volume' => $mapped['volume'] ?? 0,
                                'value'  => $mapped['nilai'] ?? $mapped['value'] ?? 0,
                                'frequency' => $mapped['frekuensi'] ?? $mapped['frequency'] ?? 0,
                                'foreign_buy'  => $fBuy, 'foreign_sell' => $fSell,
                                'foreign_net'  => $fBuy - $fSell,
                                'listed_shares' => $mapped['listed_shares'] ?? 0,
                                'source' => 'excel_eod',
                                'price_type' => 'close',
                            ]
                        );
                        $inserted++;
                    }

                    $upload->update(['status' => 'completed', 'processed_rows' => $inserted]);
                    $totalInserted += $inserted;
                    $this->line("  ✅ {$upload->filename}: $inserted rows");

                } catch (\Throwable $e) {
                    $this->error("  ❌ {$upload->filename}: " . $e->getMessage());
                    $totalFailed++;
                }

                // Bebaskan memory
                gc_collect_cycles();
            }

            $this->newLine();
        }

        $this->info("🎉 Selesai! Total inserted: $totalInserted rows, Gagal: $totalFailed file");
        $this->info("⚙️  Menjalankan terminal:build-data...");
        \Illuminate\Support\Facades\Artisan::call('terminal:build-data');
        $this->info("✅ Terminal data diperbarui!");
        return 0;
    }
}

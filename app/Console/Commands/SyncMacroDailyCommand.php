<?php

namespace App\Console\Commands;

use App\Models\MacroSeries;
use App\Services\Makro\CatatanTarik;
use App\Services\Makro\SumberFred;
use App\Services\Makro\SumberResmi;
use Illuminate\Console\Command;

class SyncMacroDailyCommand extends Command
{
    protected $signature = 'macro:sync-daily {--history=30 : Jumlah observasi historis FRED yang diambil}';
    protected $description = 'Sinkronisasi data makro: sumber resmi (BI, US Treasury, New York Fed, BLS, BPS), lalu FRED untuk seri pemerintah AS lainnya';

    public function handle(): int
    {
        $historyLimit = max(2, (int) $this->option('history'));

        $this->info('Memulai sinkronisasi seri makro harian...');

        // 1. Sumber resmi. Yang gagal dilewati, angka lamanya tetap tampil.
        $resmi = SumberResmi::tarik();
        foreach ($resmi as $nama => $n) {
            $this->line("  {$nama}: ".(is_int($n) ? "{$n} baris baru" : $n));
        }

        // SBN dan CDS diisi tangan lewat Admin, Data Makro, karena belum ada sumber otomatis yang izinnya jelas untuk situs berbayar.
        // Bila JISDOR gagal, kurs terakhir tetap tampil dengan tanggalnya, tidak diganti kurs dari sumber lain.

        // Tandai seri domestik harian yang sumber API-nya belum tersedia/belum stabil (tanpa dummy)
        $unavailableDomestic = [
            'sbn_2y' => ['label' => 'SBN 2 Tahun', 'unit' => '%', 'optional' => false, 'note' => 'Data belum tersedia (menunggu sumber stabil)'],
            'cds_5y' => ['label' => 'CDS Indonesia 5 Tahun', 'unit' => 'bp', 'optional' => true, 'note' => 'Data belum tersedia (seri opsional)'],
            'indonia' => ['label' => 'INDONIA', 'unit' => '%', 'optional' => true, 'note' => 'Data belum tersedia (sumber BI belum stabil)'],
        ];
        foreach ($unavailableDomestic as $sKey => $meta) {
            $hasExisting = MacroSeries::where('series_key', $sKey)->exists();
            if (!$hasExisting) {
                MacroSeries::updateOrCreate(
                    ['series_key' => $sKey, 'as_of_date' => null],
                    [
                        'label' => $meta['label'],
                        'region' => 'domestik',
                        'frequency' => 'daily',
                        'unit' => $meta['unit'],
                        'period_label' => null,
                        'value' => null,
                        'source' => 'Belum tersedia',
                        'status' => 'unavailable',
                        'is_optional' => $meta['optional'],
                        'notes' => $meta['note'],
                    ]
                );
                $this->line("  [UNAVAILABLE] {$meta['label']} ({$sKey}) -> ditandai Data belum tersedia");
            }
        }

        // 2. FRED untuk seri pemerintah AS yang belum ditarik langsung. Imbal hasil UST ikut dari sini hanya bila US Treasury gagal.
        $fred = SumberFred::tarik(! is_int($resmi['US Treasury']), $historyLimit);
        $this->line('  FRED: '.(is_int($fred) ? "{$fred} baris baru" : $fred));

        CatatanTarik::simpan($resmi + ['FRED' => $fred]);
        $this->info('Sinkronisasi makro harian selesai.');
        return self::SUCCESS;
    }
}

<?php

namespace App\Console\Commands;

use App\Models\MacroSeries;
use App\Services\Makro\CatatanTarik;
use App\Services\Makro\SumberResmi;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SyncMacroDailyCommand extends Command
{
    protected $signature = 'macro:sync-daily {--history=30 : Jumlah observasi historis FRED yang diambil}';
    protected $description = 'Sinkronisasi data makro: sumber resmi (BI, US Treasury, New York Fed, BLS, BPS), lalu TradingView dan FRED untuk seri yang belum punya sumber resmi';

    public function handle(): int
    {
        $historyLimit = max(2, (int) $this->option('history'));

        $this->info('Memulai sinkronisasi seri makro harian...');

        // 1. Sumber resmi. Yang gagal dilewati, angka lamanya tetap tampil.
        $resmi = SumberResmi::tarik();
        foreach ($resmi as $nama => $n) {
            $this->line("  {$nama}: ".(is_int($n) ? "{$n} baris baru" : $n));
        }

        // 2. TradingView Global Scanner untuk SBN 5Y dan 10Y, ditambah USD/IDR bila JISDOR gagal ditarik.
        // Angkanya dicatat pada hari kerja terakhir menurut JISDOR, jadi hari libur tidak melahirkan baris baru.
        $kurs = is_int($resmi['JISDOR']) ? MacroSeries::where('series_key', 'usdidr')->where('source', 'like', '%JISDOR%')->max('as_of_date') : null;
        $jam = now()->timezone('Asia/Jakarta');
        $hariKerja = $kurs ? substr((string) $kurs, 0, 10) : $jam->toDateString();
        // Sesi hari itu harus sudah selesai dan sesi berikutnya belum mulai. Tanpa JISDOR, hanya hari kerja sesudah pukul 17.00.
        $sudahTutup = $hariKerja === $jam->toDateString() ? $jam->isWeekday() && $jam->hour >= 17 : $jam->isWeekend() || $jam->hour < 9 || $jam->hour >= 17;
        $tvMap = [
            'TVC:ID05Y' => ['key' => 'sbn_5y', 'label' => 'SBN 5 Tahun', 'unit' => '%', 'optional' => false],
            'TVC:ID10Y' => ['key' => 'sbn_10y', 'label' => 'SBN 10 Tahun', 'unit' => '%', 'optional' => false],
            'FX_IDC:USDIDR' => ['key' => 'usdidr', 'label' => 'USD/IDR', 'unit' => 'IDR', 'optional' => false],
        ];

        if ($kurs) {
            unset($tvMap['FX_IDC:USDIDR']);
        }

        $tvFetchedKeys = [];
        // Tetap null bila pasar belum tutup, supaya hasil penarikan kemarin sore tidak tertutup penarikan pagi.
        $tv = null;
        try {
            if (! $sudahTutup) {
                throw new \RuntimeException('pasar belum tutup, SBN tidak diambil');
            }
            $tv = 'gagal: tidak ada angka yang terbaca';
            $res = Http::timeout(12)
                ->withHeaders(['User-Agent' => 'Mozilla/5.0'])
                ->post('https://scanner.tradingview.com/global/scan', [
                    'symbols' => ['tickers' => array_keys($tvMap)],
                    'columns' => ['name', 'close', 'change'],
                ]);

            if ($res->successful()) {
                $rows = $res->json('data', []);
                foreach ($rows as $row) {
                    $sym = $row['s'] ?? null;
                    $vals = $row['d'] ?? [];
                    if (!$sym || !isset($tvMap[$sym]) || !isset($vals[1]) || !is_numeric($vals[1])) {
                        continue;
                    }
                    $meta = $tvMap[$sym];
                    $close = (float) $vals[1];
                    $prev = MacroSeries::where('series_key', $meta['key'])
                        ->whereDate('as_of_date', '<', $hariKerja)
                        ->orderByDesc('as_of_date')
                        ->value('value');

                    $tv = is_int($tv) ? $tv : 0;
                    if (MacroSeries::where('series_key', $meta['key'])->whereDate('as_of_date', $hariKerja)->where(fn ($q) => $q->whereNotNull('updated_by')->orWhere('source', 'not like', 'TradingView%'))->exists()) {
                        continue;
                    }

                    $baris = MacroSeries::updateOrCreate(
                        ['series_key' => $meta['key'], 'as_of_date' => $hariKerja],
                        [
                            'label' => $meta['label'],
                            'region' => 'domestik',
                            'frequency' => 'daily',
                            'unit' => $meta['unit'],
                            'period_label' => $hariKerja,
                            'value' => $close,
                            'previous_value' => $prev,
                            'source' => 'TradingView EOD',
                            'status' => 'live',
                            'is_optional' => $meta['optional'],
                            'notes' => null,
                        ]
                    );
                    $tvFetchedKeys[] = $meta['key'];
                    $tv += (int) ($baris->wasRecentlyCreated || $baris->wasChanged('value'));
                    $this->line("  [OK] {$meta['label']} ({$meta['key']}): {$close} {$meta['unit']} ({$hariKerja})");
                }
            } else {
                $tv = 'gagal: HTTP '.$res->status();
                Log::warning('MacroSync: TradingView HTTP ' . $res->status());
                $this->warn('TradingView gagal HTTP ' . $res->status());
            }
        } catch (\Throwable $e) {
            $tv = $sudahTutup ? 'gagal: '.$e->getMessage() : null;
            Log::warning('MacroSync TradingView error: ' . $e->getMessage());
            $this->warn('TradingView error: ' . $e->getMessage());
        }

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

        // 3. FRED API untuk VIX, Broad Dollar, dan WTI. Imbal hasil UST ikut dari sini hanya bila US Treasury gagal ditarik.
        $fredKey = (string) config('services.fred.key');
        if ($fredKey === '') {
            CatatanTarik::simpan($resmi + ($tv === null ? [] : ['TradingView' => $tv]) + ['FRED' => 'dilewati, FRED_API_KEY belum diisi']);
            $this->warn('FRED_API_KEY belum dikonfigurasi di .env — seri global dilewati.');
            return self::SUCCESS;
        }

        $fredMap = [
            'DGS3MO' => ['key' => 'ust_3m', 'label' => 'UST 3M Yield', 'unit' => '%'],
            'DGS2' => ['key' => 'ust_2y', 'label' => 'UST 2Y Yield', 'unit' => '%'],
            'DGS5' => ['key' => 'ust_5y', 'label' => 'UST 5Y Yield', 'unit' => '%'],
            'DGS10' => ['key' => 'ust_10y', 'label' => 'UST 10Y Yield', 'unit' => '%'],
            'DGS30' => ['key' => 'ust_30y', 'label' => 'UST 30Y Yield', 'unit' => '%'],
            'VIXCLS' => ['key' => 'vix', 'label' => 'CBOE VIX Index', 'unit' => 'pts'],
            'T10Y2Y' => ['key' => 't10y2y', 'label' => 'US 10Y-2Y Spread', 'unit' => '%'],
            'DTWEXBGS' => ['key' => 'dxy_broad', 'label' => 'Broad Dollar Index', 'unit' => 'pts'],
            'DCOILWTICO' => ['key' => 'wti', 'label' => 'WTI Crude Oil', 'unit' => 'US$/bbl'],
        ];

        if (is_int($resmi['US Treasury'])) {
            $fredMap = array_filter($fredMap, fn ($m) => ! str_starts_with($m['key'], 'ust_') && $m['key'] !== 't10y2y');
        }

        $fred = 0;
        $fredGagal = [];
        foreach ($fredMap as $seriesId => $meta) {
            $fredGagal[$seriesId] = $meta['label'];
            try {
                $res = Http::timeout(12)->get('https://api.stlouisfed.org/fred/series/observations', [
                    'series_id' => $seriesId,
                    'api_key' => $fredKey,
                    'file_type' => 'json',
                    'sort_order' => 'desc',
                    'limit' => $historyLimit,
                ]);

                if (!$res->successful()) {
                    $this->warn("  [WARN] FRED {$seriesId} HTTP " . $res->status());
                    continue;
                }

                $obs = collect($res->json('observations', []))
                    ->filter(fn ($o) => isset($o['value']) && $o['value'] !== '.' && is_numeric($o['value']))
                    ->values();

                if ($obs->isEmpty()) {
                    $this->warn("  [WARN] FRED {$seriesId} kosong");
                    continue;
                }

                // Simpan histori dari terlama ke terbaru supaya previous_value akurat
                $sorted = $obs->sortBy('date')->values();
                $prevVal = null;
                foreach ($sorted as $item) {
                    $val = (float) $item['value'];
                    $dateStr = (string) $item['date'];
                    $baris = MacroSeries::updateOrCreate(
                        ['series_key' => $meta['key'], 'as_of_date' => $dateStr],
                        [
                            'label' => $meta['label'],
                            'region' => 'global',
                            'frequency' => 'daily',
                            'unit' => $meta['unit'],
                            'period_label' => $dateStr,
                            'value' => $val,
                            'previous_value' => $prevVal,
                            'source' => "FRED ({$seriesId})",
                            'status' => 'live',
                            'is_optional' => false,
                            'notes' => null,
                        ]
                    );
                    $prevVal = $val;
                    $fred += (int) ($baris->wasRecentlyCreated || $baris->wasChanged('value'));
                }

                unset($fredGagal[$seriesId]);
                $latest = $sorted->last();
                $this->line("  [OK] {$meta['label']} ({$seriesId}): {$latest['value']} {$meta['unit']} ({$latest['date']})");
            } catch (\Throwable $e) {
                Log::warning("MacroSync FRED {$seriesId} error: " . $e->getMessage());
                $this->warn("  [ERR] FRED {$seriesId}: " . $e->getMessage());
            }
        }

        CatatanTarik::simpan($resmi + ($tv === null ? [] : ['TradingView' => $tv]) + ['FRED' => $fredGagal ? 'gagal: '.implode(', ', $fredGagal) : $fred]);
        $this->info('Sinkronisasi makro harian selesai.');
        return self::SUCCESS;
    }
}

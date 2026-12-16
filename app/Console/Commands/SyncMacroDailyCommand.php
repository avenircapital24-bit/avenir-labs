<?php

namespace App\Console\Commands;

use App\Models\MacroSeries;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SyncMacroDailyCommand extends Command
{
    protected $signature = 'macro:sync-daily {--history=30 : Jumlah observasi historis FRED yang diambil}';
    protected $description = 'Sinkronisasi data makro harian dari TradingView Scanner (domestik) dan FRED API (global) tanpa data dummy';

    public function handle(): int
    {
        $today = now()->toDateString();
        $historyLimit = max(2, (int) $this->option('history'));

        $this->info('Memulai sinkronisasi seri makro harian...');

        // 1. TradingView Global Scanner untuk Domestik (SBN 5Y, SBN 10Y, USD/IDR)
        $tvMap = [
            'TVC:ID05Y' => ['key' => 'sbn_5y', 'label' => 'SBN 5 Tahun', 'unit' => '%', 'optional' => false],
            'TVC:ID10Y' => ['key' => 'sbn_10y', 'label' => 'SBN 10 Tahun', 'unit' => '%', 'optional' => false],
            'FX_IDC:USDIDR' => ['key' => 'usdidr', 'label' => 'USD/IDR', 'unit' => 'IDR', 'optional' => false],
        ];

        $tvFetchedKeys = [];
        try {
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
                        ->where('as_of_date', '<', $today)
                        ->orderByDesc('as_of_date')
                        ->value('value');

                    MacroSeries::updateOrCreate(
                        ['series_key' => $meta['key'], 'as_of_date' => $today],
                        [
                            'label' => $meta['label'],
                            'region' => 'domestik',
                            'frequency' => 'daily',
                            'unit' => $meta['unit'],
                            'period_label' => $today,
                            'value' => $close,
                            'previous_value' => $prev,
                            'source' => 'TradingView EOD',
                            'status' => 'live',
                            'is_optional' => $meta['optional'],
                            'notes' => null,
                        ]
                    );
                    $tvFetchedKeys[] = $meta['key'];
                    $this->line("  [OK] {$meta['label']} ({$meta['key']}): {$close} {$meta['unit']} ({$today})");
                }
            } else {
                Log::warning('MacroSync: TradingView HTTP ' . $res->status());
                $this->warn('TradingView gagal HTTP ' . $res->status());
            }
        } catch (\Throwable $e) {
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

        // 2. FRED API untuk Global Harian (UST 3M-30Y, VIX, T10Y2Y, Broad Dollar, WTI)
        $fredKey = (string) config('services.fred.key');
        if ($fredKey === '') {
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

        foreach ($fredMap as $seriesId => $meta) {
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
                    MacroSeries::updateOrCreate(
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
                }

                $latest = $sorted->last();
                $this->line("  [OK] {$meta['label']} ({$seriesId}): {$latest['value']} {$meta['unit']} ({$latest['date']})");
            } catch (\Throwable $e) {
                Log::warning("MacroSync FRED {$seriesId} error: " . $e->getMessage());
                $this->warn("  [ERR] FRED {$seriesId}: " . $e->getMessage());
            }
        }

        $this->info('Sinkronisasi makro harian selesai.');
        return self::SUCCESS;
    }
}

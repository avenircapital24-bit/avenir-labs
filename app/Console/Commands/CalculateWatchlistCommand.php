<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;

class CalculateWatchlistCommand extends Command
{
    /**
     * Nama dan tanda tangan dari console command.
     *
     * @var string
     */
    protected $signature = 'watchlist:calculate';

    /**
     * Deskripsi console command.
     *
     * @var string
     */
    protected $description = 'Menjalankan Python Engine untuk mengkalkulasi 29 Screener Watchlist Harian & mengisi DB outcome';

    /**
     * Jalankan console command. Hasil di sini masih dipakai Order Desk, rekap konsensus, dan halaman lama.
     * Halaman Technical Labs diantrekan sesudahnya, berhasil atau tidak, dan dikerjakan penjadwal begitu server lengang.
     */
    public function handle()
    {
        try {
            return $this->hitung();
        } finally {
            app(\App\Services\WatchlistV3\WatchlistStore::class)->antre();
        }
    }

    private function hitung(): int
    {
        $this->info('Membangun dataset _UNI dari database stock_prices...');
        $this->buildDynamicUniJson();

        $this->info('Menjalankan Watchlist Screener Engine (Single-source JS Definitions)...');

        $scriptPath = base_path('scripts/build_watchlist_trading.mjs');
        $process = new Process(['node', $scriptPath]);
        $process->setTimeout(300);
        $process->run();

        if (!$process->isSuccessful()) {
            $this->error('Gagal menjalankan Watchlist Engine: ' . $process->getErrorOutput());
            return 1;
        }

        $this->info($process->getOutput());

        // Sinkronisasi data dari JSON ke database screener_outcome & market_outcome
        $jsonPath = storage_path('app/watchlist_latest.json');
        if (File::exists($jsonPath)) {
            $data = json_decode(File::get($jsonPath), true);

            // Update trade_date & next_session dari database stock_prices jika ada tanggal EOD yang lebih baru
            $latestDbDate = DB::table('stock_prices')->max('date');
            if ($latestDbDate) {
                $dateStr = substr((string)$latestDbDate, 0, 10);
                $data['trade_date'] = $dateStr;
                
                $dt = \Carbon\Carbon::parse($dateStr);
                $nextDt = $dt->copy()->addDay();
                while ($nextDt->isWeekend()) {
                    $nextDt->addDay();
                }
                $data['next_session'] = $nextDt->format('Y-m-d');

                // Ambil semua harga EOD terbaru dari stock_prices untuk pencocokan cepat
                $latestPrices = DB::table('stock_prices')
                    ->whereDate('date', $dateStr)
                    ->get()
                    ->keyBy('kode');

                // Update trade_date, close, dan chg_1d pada setiap stock item di seluruh screener
                foreach (['sections', 'fundamental_sections'] as $secKey) {
                    if (isset($data[$secKey]) && is_array($data[$secKey])) {
                        for ($i = 0; $i < count($data[$secKey]); $i++) {
                            for ($j = 0; $j < count($data[$secKey][$i]['screeners'] ?? []); $j++) {
                                for ($k = 0; $k < count($data[$secKey][$i]['screeners'][$j]['stocks'] ?? []); $k++) {
                                    $data[$secKey][$i]['screeners'][$j]['stocks'][$k]['trade_date'] = $dateStr;
                                    $sym = $data[$secKey][$i]['screeners'][$j]['stocks'][$k]['symbol'] ?? null;
                                    if ($sym) {
                                        $sp = $latestPrices->get($sym);
                                        if ($sp) {
                                            if ($sp->close > 0) {
                                                $data[$secKey][$i]['screeners'][$j]['stocks'][$k]['close'] = (float)$sp->close;
                                                $data[$secKey][$i]['screeners'][$j]['stocks'][$k]['price'] = (float)$sp->close;
                                            }
                                            if ($sp->last_price > 0 && $sp->close > 0) {
                                                $data[$secKey][$i]['screeners'][$j]['stocks'][$k]['chg_1d'] = round((($sp->close - $sp->last_price) / $sp->last_price) * 100, 2);
                                            } elseif ($sp->open > 0 && $sp->close > 0) {
                                                $data[$secKey][$i]['screeners'][$j]['stocks'][$k]['chg_1d'] = round((($sp->close - $sp->open) / $sp->open) * 100, 2);
                                            } elseif (isset($sp->change_pct)) {
                                                $data[$secKey][$i]['screeners'][$j]['stocks'][$k]['chg_1d'] = round((float)$sp->change_pct, 2);
                                            }
                                        }
                                    }
                                }
                            }
                        }
                    }
                }

                File::put($jsonPath, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
            }

            $this->syncDatabaseOutcomes($data);
        }

        $this->info('Kalkulasi Watchlist Screener & sinkronisasi Database selesai!');
        return 0;
    }

    /**
     * Memasukkan data saham hasil saringan ke tabel screener_outcome & market_outcome
     */
    private function syncDatabaseOutcomes(array $data)
    {
        $tradeDate = $data['trade_date'] ?? date('Y-m-d');
        $sections = array_merge($data['sections'] ?? [], $data['fundamental_sections'] ?? []);

        $screenerRecords = [];
        $marketSymbols = [];
        $now = now();

        foreach ($sections as $sec) {
            foreach ($sec['screeners'] ?? [] as $sc) {
                $screenerId = $sc['id'] ?? 'screener';
                foreach ($sc['stocks'] ?? [] as $st) {
                    $symbol = strtoupper($st['symbol']);
                    $marketSymbols[$symbol] = true;

                    // Horizon 1, 3, dan 5 hari bursa
                    foreach ([1, 3, 5] as $hz) {
                        $screenerRecords[] = [
                            'trade_date'  => $tradeDate,
                            'screener_id' => substr($screenerId, 0, 50),
                            'symbol'      => $symbol,
                            'horizon'     => $hz,
                            'ret_pct'     => null,
                            'is_win'      => null,
                            'created_at'  => $now,
                            'updated_at'  => $now,
                        ];
                    }
                }
            }
        }

        // Insert or Ignore ke screener_outcome
        if (!empty($screenerRecords)) {
            foreach (array_chunk($screenerRecords, 100) as $chunk) {
                DB::table('screener_outcome')->insertOrIgnore($chunk);
            }
            $this->info('Tabel screener_outcome berhasil diisi dengan ' . count($screenerRecords) . ' record!');
        }

        // Insert or Ignore ke market_outcome
        $marketRecords = [];
        foreach (array_keys($marketSymbols) as $symbol) {
            foreach ([1, 3, 5] as $hz) {
                $marketRecords[] = [
                    'trade_date' => $tradeDate,
                    'symbol'     => $symbol,
                    'horizon'    => $hz,
                    'ret_pct'    => null,
                    'is_win'     => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        if (!empty($marketRecords)) {
            foreach (array_chunk($marketRecords, 100) as $chunk) {
                DB::table('market_outcome')->insertOrIgnore($chunk);
            }
            $this->info('Tabel market_outcome berhasil diisi dengan ' . count($marketRecords) . ' record!');
        }
    }

    /**
     * Membangun dataset _UNI secara dinamis dari database stock_prices & master_stocks
     */
    private function buildDynamicUniJson(): string
    {
        $dates = DB::table('stock_prices')
            ->select('date')
            ->distinct()
            ->orderBy('date', 'desc')
            ->limit(70)
            ->pluck('date')
            ->reverse()
            ->values()
            ->map(fn($d) => substr((string)$d, 0, 10))
            ->toArray();

        if (empty($dates)) {
            return '';
        }

        $masterStocks = DB::table('master_stocks')->select('code', 'name')->get()->keyBy('code');

        $pricesRaw = DB::table('stock_prices')
            ->whereIn('date', $dates)
            ->get()
            ->groupBy('kode');

        $eData = [];
        foreach ($pricesRaw as $code => $rows) {
            $stockMaster = $masterStocks->get($code);
            $name = $stockMaster ? $stockMaster->name : $code;

            $byDate = $rows->keyBy(function ($r) {
                return substr((string)$r->date, 0, 10);
            });

            $c = []; $o = []; $h = []; $l = [];
            $v = []; $val = []; $f = []; $bo = []; $fn = [];
            $lastC = null; $lastLs = 1000000000;

            // Open, High, dan Low hanya dari berkas bursa. Yang kosong dibiarkan kosong, termasuk di hari tanpa transaksi, karena angka pengganti
            // memunculkan sinyal yang tidak pernah terjadi. Penutupan diteruskan dari hari terakhir untuk rata-rata bergerak.
            foreach ($dates as $dStr) {
                $p = $byDate->get($dStr);
                if ($p && $p->close > 0) {
                    $lastC = (float)$p->close;
                    $tinggi = $p->high > 0 ? (float)$p->high : null;
                    $rendah = $p->low > 0 ? (float)$p->low : null;
                    if ($p->listed_shares > 0) {
                        $lastLs = (float)$p->listed_shares;
                    }
                    $c[] = $lastC; $h[] = $tinggi; $l[] = $rendah;
                    $o[] = $p->open > 0 ? (float)$p->open : null;
                    $v[] = $p->volume ? round((float)$p->volume / 1000, 2) : 0;
                    $val[] = $p->value ? round((float)$p->value / 1e6, 2) : 0;
                    $f[] = $p->frequency ? (int)$p->frequency : 0;
                    $bo[] = $tinggi && $rendah && $tinggi > $rendah ? round((($lastC - $rendah) / ($tinggi - $rendah) * 2 - 1) * 100, 1) : null;
                    $fn[] = $p->foreign_net !== null ? (float)$p->foreign_net : 0;
                } else {
                    $c[] = $lastC;
                    $o[] = $h[] = $l[] = $bo[] = null;
                    $v[] = 0; $val[] = 0; $f[] = 0; $fn[] = 0;
                }
            }

            // Backward fill if initial days had null price
            $firstVal = null;
            foreach ($c as $x) {
                if ($x !== null && $x > 0) {
                    $firstVal = $x;
                    break;
                }
            }
            if ($firstVal !== null) {
                for ($idx = 0; $idx < count($c); $idx++) {
                    if ($c[$idx] === null) {
                        $c[$idx] = $firstVal;
                    }
                }
            }

            $eData[$code] = [
                'n' => $name,
                'c' => $c, 'o' => $o, 'h' => $h, 'l' => $l,
                'v' => $v, 'val' => $val, 'f' => $f, 'bo' => $bo, 'fn' => $fn,
                'ls' => $lastLs, 'ts' => $lastLs,
            ];
        }

        $uniData = [
            'days' => $dates,
            'e' => $eData,
        ];

        $uniPath = storage_path('app/uni_dynamic.json');
        File::put($uniPath, json_encode($uniData, JSON_UNESCAPED_SLASHES));
        $this->info('Berhasil membuat storage/app/uni_dynamic.json dengan ' . count($dates) . ' tanggal & ' . count($eData) . ' emiten!');
        return $uniPath;
    }
}

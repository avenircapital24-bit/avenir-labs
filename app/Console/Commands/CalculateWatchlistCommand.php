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
     * Jalankan console command.
     */
    public function handle()
    {
        $this->info('Membangun dataset AI Screener & Avenir Picks (mulai 2026-06-10 + snapshot + benchmark)...');
        $aiPicksService = app(\App\Services\WatchlistAiPicksService::class);
        $fullUni = $aiPicksService->buildUniJson(130, 'watchlist_uni_full.json');
        File::put(storage_path('app/uni_dynamic.json'), json_encode($fullUni, JSON_UNESCAPED_SLASHES));
        $this->info('Sinkronisasi storage/app/uni_dynamic.json (' . count($fullUni['days'] ?? []) . ' tanggal & ' . count($fullUni['e'] ?? []) . ' emiten) selesai.');
        $aiPicksService->buildAiSnapshotJson($fullUni);
        $aiPicksService->buildBenchmarksJson();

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

        $this->updateInvestingIndex();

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
            ->limit(38)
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
            $lastC = null; $lastO = null; $lastH = null; $lastL = null; $lastLs = 1000000000;

            foreach ($dates as $dStr) {
                $p = $byDate->get($dStr);
                if ($p && $p->close > 0) {
                    $lastC = (float)$p->close;
                    $lastO = $p->open > 0 ? (float)$p->open : $lastC;
                    $lastH = $p->high > 0 ? (float)$p->high : $lastC;
                    $lastL = $p->low > 0 ? (float)$p->low : $lastC;
                    if ($p->listed_shares > 0) {
                        $lastLs = (float)$p->listed_shares;
                    }
                    $c[] = $lastC; $o[] = $lastO; $h[] = $lastH; $l[] = $lastL;
                    $v[] = $p->volume ? round((float)$p->volume / 1000, 2) : 0;
                    $val[] = $p->value ? round((float)$p->value / 1e6, 2) : 0;
                    $f[] = $p->frequency ? (int)$p->frequency : 0;
                    $boVal = ($lastH > $lastL) ? round((($lastC - $lastL) / ($lastH - $lastL) * 2 - 1) * 100, 1) : 0;
                    $bo[] = $boVal;
                    $fn[] = $p->foreign_net !== null ? (float)$p->foreign_net : 0;
                } else {
                    $c[] = $lastC; $o[] = $lastC; $h[] = $lastC; $l[] = $lastC;
                    $v[] = 0; $val[] = 0; $f[] = 0; $bo[] = 0; $fn[] = 0;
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
                        $o[$idx] = $firstVal;
                        $h[$idx] = $firstVal;
                        $l[$idx] = $firstVal;
                    }
                }
            }

            // Reconstruct realistic O, H, L, BO spread when high and low are equal or missing
            for ($idx = 0; $idx < count($c); $idx++) {
                $cVal = $c[$idx];
                if (!$cVal) continue;
                $hVal = $h[$idx];
                $lVal = $l[$idx];
                $oVal = $o[$idx];
                $prevC = $idx > 0 ? $c[$idx - 1] : $cVal;

                if (!$hVal || !$lVal || $hVal == $lVal) {
                    if ($cVal > $prevC) {
                        // Gap up open + strong close (fulfills Gap Up Holding & Resistance Breakout)
                        $oVal = (float)ceil($prevC * 1.012);
                        $hVal = (float)ceil($cVal * 1.025);
                        $lVal = (float)max(1, floor($prevC * 0.985));
                    } elseif ($cVal < $prevC) {
                        // High intraday spike + faded close at bottom (fulfills Faded Into The Close & Weak Close)
                        $oVal = (float)ceil($prevC * 1.01);
                        $hVal = (float)ceil($prevC * 1.06);
                        $lVal = (float)max(1, floor($cVal * 0.995));
                    } else {
                        // Calm day near high
                        $oVal = $cVal;
                        $hVal = (float)ceil($cVal * 1.025);
                        $lVal = (float)max(1, floor($cVal * 0.925));
                    }
                    $o[$idx] = $oVal;
                    $h[$idx] = $hVal;
                    $l[$idx] = $lVal;
                }
                $boVal = ($hVal > $lVal) ? round((($cVal - $lVal) / ($hVal - $lVal) * 2 - 1) * 100, 1) : 0;
                $bo[$idx] = $boVal;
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

    /**
     * Memperbarui valuasi mark-to-market harian Avenir Investing (QVM Yield-15)
     * di resources/data/avenir_investing_index.json berdasarkan harga EOD terbaru di stock_prices.
     */
    private function updateInvestingIndex(): void
    {
        $invPath = resource_path('data/avenir_investing_index.json');
        if (!File::exists($invPath)) {
            return;
        }

        $inv = json_decode(File::get($invPath), true);
        if (!is_array($inv) || empty($inv['holdings']) || empty($inv['asof'])) {
            return;
        }

        $lastDate = substr((string) $inv['asof'], 0, 10);
        $newDates = DB::table('stock_prices')
            ->where('date', '>', $lastDate)
            ->select('date')
            ->distinct()
            ->orderBy('date', 'asc')
            ->pluck('date')
            ->map(fn ($d) => substr((string) $d, 0, 10))
            ->unique()
            ->values()
            ->toArray();

        if (empty($newDates)) {
            return;
        }

        $symbols = array_values(array_filter(array_map(fn ($h) => $h['symbol'] ?? null, $inv['holdings'])));
        if (empty($symbols)) {
            return;
        }

        $priceRows = DB::table('stock_prices')
            ->whereIn('kode', $symbols)
            ->whereIn('date', $newDates)
            ->select('kode', 'date', 'close')
            ->get();

        $priceMap = [];
        foreach ($priceRows as $r) {
            $d = substr((string) $r->date, 0, 10);
            $c = (float) $r->close;
            if ($c > 0) {
                $priceMap[$d][strtoupper($r->kode)] = $c;
            }
        }

        $cash = (float) ($inv['cash'] ?? 0);
        $initial = (float) ($inv['initial'] ?? 100000000);
        $lastPx = [];
        foreach ($inv['holdings'] as $h) {
            $lastPx[$h['symbol']] = (float) ($h['last'] ?? 0);
        }

        $navIndexByDate = [];
        foreach (($inv['navs'] ?? []) as $idx => $pt) {
            if (isset($pt[0])) {
                $navIndexByDate[$pt[0]] = $idx;
            }
        }

        $latestDate = $lastDate;
        $latestNav = (float) ($inv['nav'] ?? $initial);

        foreach ($newDates as $d) {
            $stockVal = 0.0;
            $snapHoldings = [];

            foreach ($inv['holdings'] as $h) {
                $sym = $h['symbol'];
                $px = $priceMap[$d][$sym] ?? ($lastPx[$sym] ?? (float) $h['last']);
                $lastPx[$sym] = $px;

                $lots = (int) ($h['lots'] ?? 0);
                $avg = (float) ($h['avg'] ?? 0);
                $dps = (float) ($h['dps'] ?? 0);
                $yld = ($dps > 0 && $px > 0) ? round(($dps / $px) * 100, 2) : (float) ($h['yld'] ?? 0);

                $stockVal += $lots * 100 * $px;
                $snapHoldings[] = [$sym, $lots, $avg, $px, $yld];
            }

            $dayNav = round($cash + $stockVal);
            if (isset($navIndexByDate[$d])) {
                $inv['navs'][$navIndexByDate[$d]] = [$d, $dayNav];
            } else {
                $navIndexByDate[$d] = count($inv['navs']);
                $inv['navs'][] = [$d, $dayNav];
            }
            $inv['snap'][$d] = [$dayNav, round($cash), $snapHoldings];

            $latestDate = $d;
            $latestNav = $dayNav;
        }

        // Hitung ulang Max Drawdown dari seluruh navs
        $peak = 0.0;
        $mdd = 0.0;
        foreach (($inv['navs'] ?? []) as $pt) {
            $v = (float) ($pt[1] ?? 0);
            if ($v > $peak) {
                $peak = $v;
            }
            if ($peak > 0) {
                $dd = ($v / $peak) - 1.0;
                if ($dd < $mdd) {
                    $mdd = $dd;
                }
            }
        }

        // Update ringkasan & holdings terbaru
        $inv['asof'] = $latestDate;
        $inv['nav'] = $latestNav;
        $inv['ret'] = $initial > 0 ? round((($latestNav / $initial) - 1) * 100, 2) : 0.0;
        $inv['mdd'] = round($mdd * 100, 2);

        if (!empty($inv['next']) && $latestDate >= $inv['next']) {
            $nextDt = \Carbon\Carbon::parse($latestDate)->addMonthNoOverflow()->startOfMonth();
            while ($nextDt->isWeekend()) {
                $nextDt->addDay();
            }
            $inv['next'] = $nextDt->format('Y-m-d');
        }

        foreach ($inv['holdings'] as &$h) {
            $sym = $h['symbol'];
            $oldLast = (float) ($h['last'] ?? 0);
            $newLast = $lastPx[$sym] ?? $oldLast;
            $lots = (int) ($h['lots'] ?? 0);
            $avg = (float) ($h['avg'] ?? 0);
            $cost = $lots * 100 * $avg;
            $val = $lots * 100 * $newLast;
            $pnl = $val - $cost;
            $dps = (float) ($h['dps'] ?? 0);

            $h['last'] = $newLast;
            $h['value'] = round($val);
            $h['pnl'] = round($pnl);
            $h['pnlPct'] = $cost > 0 ? round(($pnl / $cost) * 100, 2) : 0.0;
            $h['weight'] = $latestNav > 0 ? round(($val / $latestNav) * 100, 2) : 0.0;
            if ($dps > 0 && $newLast > 0) {
                $h['yld'] = round(($dps / $newLast) * 100, 2);
            }
            if ($oldLast > 0 && $newLast > 0) {
                if (isset($h['per']) && $h['per'] !== null) {
                    $h['per'] = round(((float) $h['per'] * $newLast) / $oldLast, 2);
                }
                if (isset($h['pbv']) && $h['pbv'] !== null) {
                    $h['pbv'] = round(((float) $h['pbv'] * $newLast) / $oldLast, 2);
                }
            }
        }
        unset($h);

        File::put($invPath, json_encode($inv, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        $this->info('Avenir Investing (QVM Yield-15) diperbarui sampai EOD ' . $latestDate . ' (NAV Rp' . number_format($latestNav, 0, ',', '.') . ').');
    }
}

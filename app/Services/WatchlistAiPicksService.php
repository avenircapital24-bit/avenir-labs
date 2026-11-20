<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

class WatchlistAiPicksService
{
    /**
     * Bangun dataset _UNI penuh (default 130 hari bursa) dari stock_prices & master_stocks.
     */
    public function buildUniJson(int $limitDays = 130, string $filename = 'watchlist_uni_full.json'): array
    {
        $dates = DB::table('stock_prices')
            ->select('date')
            ->distinct()
            ->orderBy('date', 'desc')
            ->limit($limitDays)
            ->pluck('date')
            ->reverse()
            ->values()
            ->map(fn($d) => substr((string)$d, 0, 10))
            ->toArray();

        if (empty($dates)) {
            return ['days' => [], 'e' => []];
        }

        $masterStocks = DB::table('master_stocks')
            ->select('code', 'name')
            ->get()
            ->keyBy('code');

        $pricesRaw = DB::table('stock_prices')
            ->whereIn('date', $dates)
            ->get()
            ->groupBy('kode');

        $eData = [];
        foreach ($pricesRaw as $code => $rows) {
            $stockMaster = $masterStocks->get($code);
            $name = $stockMaster ? $stockMaster->name : $code;
            $byDate = $rows->keyBy(fn($r) => substr((string)$r->date, 0, 10));

            $c = []; $o = []; $h = []; $l = [];
            $v = []; $val = []; $f = []; $bo = []; $fn = [];
            $lastC = null; $lastLs = 1000000000;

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
                    $bo[] = ($lastH > $lastL) ? round((($lastC - $lastL) / ($lastH - $lastL) * 2 - 1) * 100, 1) : 0;
                    $fn[] = $p->foreign_net !== null ? (float)$p->foreign_net : 0;
                } else {
                    $c[] = $lastC; $o[] = $lastC; $h[] = $lastC; $l[] = $lastC;
                    $v[] = 0; $val[] = 0; $f[] = 0; $bo[] = 0; $fn[] = 0;
                }
            }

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
                        $c[$idx] = $firstVal; $o[$idx] = $firstVal;
                        $h[$idx] = $firstVal; $l[$idx] = $firstVal;
                    }
                }
            }

            for ($idx = 0; $idx < count($c); $idx++) {
                $cVal = $c[$idx];
                if (!$cVal) continue;
                $hVal = $h[$idx];
                $lVal = $l[$idx];
                $prevC = $idx > 0 ? $c[$idx - 1] : $cVal;

                if (!$hVal || !$lVal || $hVal == $lVal) {
                    if ($cVal > $prevC) {
                        $o[$idx] = (float)ceil($prevC * 1.012);
                        $h[$idx] = (float)ceil($cVal * 1.025);
                        $l[$idx] = (float)max(1, floor($prevC * 0.985));
                    } elseif ($cVal < $prevC) {
                        $o[$idx] = (float)ceil($prevC * 1.01);
                        $h[$idx] = (float)ceil($prevC * 1.06);
                        $l[$idx] = (float)max(1, floor($cVal * 0.995));
                    } else {
                        $o[$idx] = $cVal;
                        $h[$idx] = (float)ceil($cVal * 1.025);
                        $l[$idx] = (float)max(1, floor($cVal * 0.925));
                    }
                    $hVal = $h[$idx];
                    $lVal = $l[$idx];
                }
                $bo[$idx] = ($hVal > $lVal) ? round((($cVal - $lVal) / ($hVal - $lVal) * 2 - 1) * 100, 1) : 0;
            }

            $eData[$code] = [
                'n' => $name,
                'c' => $c, 'o' => $o, 'h' => $h, 'l' => $l,
                'v' => $v, 'val' => $val, 'f' => $f, 'bo' => $bo, 'fn' => $fn,
                'ls' => $lastLs, 'ts' => $lastLs,
            ];
        }

        $uniData = ['days' => $dates, 'e' => $eData];
        File::put(storage_path("app/{$filename}"), json_encode($uniData, JSON_UNESCAPED_SLASHES));
        return $uniData;
    }

    /**
     * Bangun snapshot AVENIR_SCREEN_DATA untuk AI Screener dari _UNI + master_stocks + emiten_financials.
     */
    public function buildAiSnapshotJson(array $uniData): array
    {
        $days = $uniData['days'] ?? [];
        $eMap = $uniData['e'] ?? [];
        $nDays = count($days);
        $asOf = $nDays ? $days[$nDays - 1] : date('Y-m-d');

        $masters = DB::table('master_stocks')
            ->select('code', 'name', 'sector', 'sub_industry', 'is_sharia', 'fs_date', 'eps', 'book_value', 'roe')
            ->get()
            ->keyBy('code');

        // Ambil 2 laporan keuangan terakhir per emiten untuk pertumbuhan YoY & NPM
        $finRows = DB::table('emiten_financials')
            ->select('kode', 'period', 'year', 'quarter', 'currency', 'revenue', 'net_profit_parent', 'total_equity', 'interest_bearing_debt')
            ->orderBy('year', 'desc')
            ->orderBy('period', 'desc')
            ->get()
            ->groupBy('kode');

        $stocks = [];
        $lastIdx = $nDays - 1;

        foreach ($eMap as $sym => $d) {
            if ($lastIdx < 0) continue;
            $c = $d['c']; $h = $d['h']; $l = $d['l'];
            $v = $d['v']; $val = $d['val']; $f = $d['f']; $fn = $d['fn'];
            $price = $c[$lastIdx] ?? null;
            if (!$price || $price <= 0) continue;

            $prevPrice = $lastIdx > 0 ? ($c[$lastIdx - 1] ?? null) : null;
            $chgPct = ($prevPrice && $prevPrice > 0) ? round(($price / $prevPrice - 1) * 100, 4) : 0.0;
            $volShares = ($v[$lastIdx] ?? 0) * 1000;
            $tradedVal = ($val[$lastIdx] ?? 0) * 1e6;
            $freq = (float)($f[$lastIdx] ?? 0);
            $ls = (float)($d['ls'] ?? 0);
            $mcap = $ls > 0 ? round($price * $ls, 0) : null;

            $chart = array_slice($c, max(0, $lastIdx - 19), 20);

            $ret = function (int $back) use ($c, $lastIdx, $price) {
                $idx = $lastIdx - $back;
                if ($idx < 0 || !($c[$idx] > 0)) return null;
                return round(($price / $c[$idx] - 1) * 100, 4);
            };

            $w63 = array_values(array_filter(array_slice($c, max(0, $lastIdx - 62), 63), fn($x) => $x > 0));
            $range63 = (count($w63) >= 10 && min($w63) > 0) ? round((max($w63) / min($w63) - 1) * 100, 4) : null;

            // 20-day averages (prior 20 sessions)
            $vPrev20 = array_values(array_filter(array_slice($v, max(0, $lastIdx - 20), 20), fn($x) => $x > 0));
            $fPrev20 = array_values(array_filter(array_slice($f, max(0, $lastIdx - 20), 20), fn($x) => $x > 0));
            $avgV20 = count($vPrev20) ? array_sum($vPrev20) / count($vPrev20) : 0;
            $avgF20 = count($fPrev20) ? array_sum($fPrev20) / count($fPrev20) : 0;

            $volRatio = $avgV20 > 0 ? round(($v[$lastIdx] ?? 0) / $avgV20, 4) : null;
            $freqRatio = $avgF20 > 0 ? round($freq / $avgF20, 4) : null;
            $lotsPerTrade = ($freq > 0 && $volShares > 0) ? round($volShares / $freq / 100, 4) : null;
            $aggLpt = (count($vPrev20) && array_sum($fPrev20) > 0) ? (array_sum($vPrev20) * 1000 / array_sum($fPrev20) / 100) : 0;
            $lotRatio = ($lotsPerTrade !== null && $aggLpt > 0) ? round($lotsPerTrade / $aggLpt, 4) : null;

            $w20 = array_values(array_filter(array_slice($c, max(0, $lastIdx - 19), 20), fn($x) => $x > 0));
            $w60 = array_values(array_filter(array_slice($c, max(0, $lastIdx - 59), 60), fn($x) => $x > 0));
            $ma20 = count($w20) >= 15 ? array_sum($w20) / count($w20) : null;
            $ma60 = count($w60) >= 40 ? array_sum($w60) / count($w60) : null;
            $ma20Gap = $ma20 ? round(($price / $ma20 - 1) * 100, 6) : null;
            $ma60Gap = $ma60 ? round(($price / $ma60 - 1) * 100, 6) : null;
            $maTrend = ($ma20 && $ma60) ? round(($ma20 / $ma60 - 1) * 100, 6) : null;

            $obv20 = 0.0;
            $ad20 = 0.0;
            for ($k = max(1, $lastIdx - 19); $k <= $lastIdx; $k++) {
                $vk = ($v[$k] ?? 0) * 1000;
                $ck = $c[$k] ?? 0;
                $cp = $c[$k - 1] ?? 0;
                if ($ck > $cp) $obv20 += $vk;
                elseif ($ck < $cp) $obv20 -= $vk;
                $hk = $h[$k] ?? 0;
                $lk = $l[$k] ?? 0;
                if ($hk > $lk && $vk > 0) {
                    $ad20 += ((($ck - $lk) - ($hk - $ck)) / ($hk - $lk)) * $vk;
                }
            }

            $fn5 = 0.0; $v5 = 0.0;
            for ($k = max(0, $lastIdx - 4); $k <= $lastIdx; $k++) {
                $fn5 += (float)($fn[$k] ?? 0);
                $v5 += ($v[$k] ?? 0) * 1000;
            }
            $fn20 = 0.0;
            for ($k = max(0, $lastIdx - 19); $k <= $lastIdx; $k++) {
                $fn20 += (float)($fn[$k] ?? 0);
            }
            $foreignPct5 = $v5 > 0 ? round(($fn5 / $v5) * 100, 4) : null;

            $ms = $masters->get($sym);
            $eps = $ms && $ms->eps > 0 ? (float)$ms->eps : null;
            $bvps = $ms && $ms->book_value > 0 ? (float)$ms->book_value : null;
            $pe = $eps ? round($price / $eps, 6) : null;
            $pbv = $bvps ? round($price / $bvps, 6) : null;
            $roe = $ms && $ms->roe !== null ? round((float)$ms->roe, 4) : null;

            $fins = $finRows->get($sym);
            $latestFin = $fins ? $fins->first() : null;
            $sector = $ms->sector ?? 'Other';
            $isFin = ($sector === 'Financials');

            $npmTtm = null;
            $der = null;
            $profitGrowth = null;
            if ($latestFin) {
                if (!$isFin && $latestFin->revenue > 0 && $latestFin->net_profit_parent !== null) {
                    $npmTtm = round(((float)$latestFin->net_profit_parent / (float)$latestFin->revenue) * 100, 6);
                }
                if (!$isFin && $latestFin->total_equity > 0 && $latestFin->interest_bearing_debt !== null) {
                    $der = round((float)$latestFin->interest_bearing_debt / (float)$latestFin->total_equity, 4);
                }
                if ($fins->count() >= 2) {
                    $sameQ = $fins->first(fn($r) => $r->year == ($latestFin->year - 1) && $r->quarter === $latestFin->quarter && $r->currency === $latestFin->currency);
                    if ($sameQ && $sameQ->net_profit_parent > 0 && $latestFin->net_profit_parent !== null) {
                        $profitGrowth = round((((float)$latestFin->net_profit_parent / (float)$sameQ->net_profit_parent) - 1) * 100, 6);
                    }
                }
            }

            $stocks[] = [
                'symbol' => $sym,
                'name' => $ms->name ?? $d['n'] ?? $sym,
                'sector' => $sector,
                'sub_industry' => $ms->sub_industry ?? '',
                'is_sharia' => (int)($ms->is_sharia ?? 0),
                'price' => $price,
                'change_pct' => $chgPct,
                'volume' => $volShares,
                'traded_value' => $tradedVal,
                'market_cap' => $mcap,
                'frequency' => $freq,
                'chart' => $chart,
                'return5' => $ret(5),
                'return20' => $ret(20),
                'return63' => $ret(63),
                'range63' => $range63,
                'volume_ratio' => $volRatio,
                'frequency_ratio' => $freqRatio,
                'lots_per_trade' => $lotsPerTrade,
                'lot_ratio' => $lotRatio,
                'ma20_gap' => $ma20Gap,
                'ma60_gap' => $ma60Gap,
                'ma_trend' => $maTrend,
                'obv_delta20' => round($obv20, 0),
                'ad_delta20' => round($ad20, 0),
                'foreign_net5_shares' => round($fn5, 0),
                'foreign_net20_shares' => round($fn20, 0),
                'foreign_pct5' => $foreignPct5,
                'pe' => $pe,
                'pbv' => $pbv,
                'roe' => $roe,
                'profit_growth' => $profitGrowth,
                'profit_growth_ttm' => $profitGrowth,
                'revenue_growth' => null,
                'npm_ttm' => $npmTtm,
                'der' => $der,
                'ratio_period' => $ms->fs_date ?? ($latestFin->period ?? null),
                'report_period' => $latestFin->period ?? ($ms->fs_date ?? null),
                'notes' => [],
            ];
        }

        $coverage = [];
        if (count($stocks)) {
            $keys = array_keys($stocks[0]);
            foreach ($keys as $k) {
                if (in_array($k, ['chart', 'notes'])) continue;
                $coverage[$k] = count(array_filter($stocks, fn($s) => $s[$k] !== null));
            }
        }

        $snapshot = [
            'as_of' => $asOf,
            'retrieved_on' => date('Y-m-d'),
            'source' => 'Avenir Research ID',
            'stocks' => $stocks,
            'coverage' => $coverage,
        ];

        File::put(storage_path('app/watchlist_ai_snapshot.json'), json_encode($snapshot, JSON_UNESCAPED_SLASHES));
        return $snapshot;
    }

    /**
     * Bangun data benchmark IHSG & LQ45 dari baseline + market_snapshots terbaru.
     */
    public function buildBenchmarksJson(): array
    {
        $benchPath = storage_path('app/watchlist_benchmarks.json');
        $baselinePath = storage_path('app/watchlist_benchmarks_baseline.json');
        if (!File::exists($baselinePath)) {
            $baselinePath = resource_path('data/watchlist_benchmarks_baseline.json');
        }
        $bench = ['ihsg' => ['d' => [], 'c' => []], 'lq45' => ['d' => [], 'c' => []]];

        if (File::exists($baselinePath)) {
            $loaded = json_decode(File::get($baselinePath), true);
            if (is_array($loaded) && isset($loaded['ihsg'], $loaded['lq45'])) {
                $bench = $loaded;
            }
        } elseif (File::exists($benchPath)) {
            $loaded = json_decode(File::get($benchPath), true);
            if (is_array($loaded) && isset($loaded['ihsg'], $loaded['lq45'])) {
                $bench = $loaded;
            }
        }

        // Extend with any newer market_snapshots dates
        if (\Illuminate\Support\Facades\Schema::hasTable('market_snapshots')) {
            foreach (['ihsg' => 'IHSG', 'lq45' => 'LQ45'] as $key => $sym) {
                $lastDate = end($bench[$key]['d']) ?: '2026-01-01';
                $rows = DB::table('market_snapshots')
                    ->where('symbol_or_metric', $sym)
                    ->where('date', '>', $lastDate)
                    ->orderBy('date', 'asc')
                    ->get(['date', 'value']);
                foreach ($rows as $r) {
                    $px = (float)($r->value ?? 0);
                    $dStr = substr((string)$r->date, 0, 10);
                    if ($px > 0 && $dStr && !in_array($dStr, $bench[$key]['d'], true)) {
                        $bench[$key]['d'][] = $dStr;
                        $bench[$key]['c'][] = $px;
                    }
                }
            }
        }

        // Extend with foreign flow v2 from market_stance_daily if available
        if (\Illuminate\Support\Facades\Schema::hasTable('market_stance_daily')) {
            $stanceRows = DB::table('market_stance_daily')
                ->whereNotNull('flow_momentum_v2_score')
                ->orderBy('date', 'asc')
                ->get(['date', 'flow_momentum_v2_score']);
            if (!isset($bench['flow_v2'])) {
                $bench['flow_v2'] = [];
            }
            foreach ($stanceRows as $sr) {
                $dStr = substr((string)$sr->date, 0, 10);
                if ($dStr && $sr->flow_momentum_v2_score !== null) {
                    $bench['flow_v2'][$dStr] = (float)$sr->flow_momentum_v2_score;
                }
            }
        }

        File::put($benchPath, json_encode($bench, JSON_UNESCAPED_SLASHES));
        return $bench;
    }
}

<?php

namespace App\Services;

use App\Models\OrderDeskConfig;
use App\Models\OrderDeskOrder;
use App\Models\OrderDeskPlan;
use Illuminate\Support\Facades\File;

class OrderDeskService
{
    public const VALID_PFS = ['picks', 'invest'];

    public function getOrInitConfig(string $pf): OrderDeskConfig
    {
        $pf = in_array($pf, self::VALID_PFS, true) ? $pf : 'picks';
        return OrderDeskConfig::firstOrCreate(
            ['pf' => $pf],
            [
                'modal' => 100000000,
                'buy_fee' => 0.15,
                'sell_fee' => 0.25,
                'cap' => $pf === 'invest' ? 10 : 20,
                'seed' => null,
            ]
        );
    }

    public function beiTick(float $px): int
    {
        if ($px < 200) return 1;
        if ($px < 500) return 2;
        if ($px < 2000) return 5;
        if ($px < 5000) return 10;
        return 25;
    }

    public function roundBei(float $px): float
    {
        if ($px <= 0) return 0;
        $t = $this->beiTick($px);
        return max($t, round($px / $t) * $t);
    }

    public function isValidBeiTick(float $px): bool
    {
        if ($px <= 0) return false;
        $t = $this->beiTick($px);
        return abs(fmod($px, $t)) < 1e-6 || abs(fmod($px, $t) - $t) < 1e-6;
    }

    public function loadUni(): array
    {
        $path = storage_path('app/watchlist_uni_full.json');
        if (!File::exists($path)) {
            return ['days' => [], 'e' => []];
        }
        $data = json_decode(File::get($path), true);
        return is_array($data) ? $data : ['days' => [], 'e' => []];
    }

    public function getInvestingIndex(): ?array
    {
        $runtimePath = storage_path('app/avenir_investing_index.json');
        $uniPath = storage_path('app/watchlist_uni_full.json');

        if (File::exists($runtimePath)) {
            $data = json_decode(File::get($runtimePath), true);
            $uniMtime = File::exists($uniPath) ? File::lastModified($uniPath) : 0;
            if (is_array($data) && File::lastModified($runtimePath) >= $uniMtime) {
                return $data;
            }
        }

        return $this->syncInvestingIndex();
    }

    /**
     * Sinkronisasi valuasi mark-to-market harian Avenir Investing (QVM Yield-15)
     * ke storage/app/avenir_investing_index.json mengikuti harga EOD terbaru di watchlist_uni_full.json.
     */
    public function syncInvestingIndex(?array $fullUni = null): ?array
    {
        $runtimePath = storage_path('app/avenir_investing_index.json');
        $basePath = resource_path('data/avenir_investing_index.json');
        $srcPath = File::exists($runtimePath) ? $runtimePath : $basePath;

        if (!File::exists($srcPath)) {
            return null;
        }

        $inv = json_decode(File::get($srcPath), true);
        if (!is_array($inv) || empty($inv['holdings']) || empty($inv['asof'])) {
            return null;
        }

        $uni = $fullUni ?? $this->loadUni();
        $days = $uni['days'] ?? [];
        $emitenMap = $uni['e'] ?? [];

        $lastDate = substr((string) $inv['asof'], 0, 10);
        $newDayIndices = [];
        foreach ($days as $idx => $d) {
            $dStr = substr((string) $d, 0, 10);
            if ($dStr > $lastDate) {
                $newDayIndices[$dStr] = $idx;
            }
        }

        if (empty($newDayIndices)) {
            if (!File::exists($runtimePath)) {
                File::put($runtimePath, json_encode($inv, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
            }
            return $inv;
        }

        $cash = (float) ($inv['cash'] ?? 0);
        $initial = (float) ($inv['initial'] ?? 100000000);
        $lastPx = [];
        foreach ($inv['holdings'] as $h) {
            $lastPx[strtoupper((string) $h['symbol'])] = (float) ($h['last'] ?? 0);
        }

        $navIndexByDate = [];
        foreach (($inv['navs'] ?? []) as $idx => $pt) {
            if (isset($pt[0])) {
                $navIndexByDate[$pt[0]] = $idx;
            }
        }

        $latestDate = $lastDate;
        $latestNav = (float) ($inv['nav'] ?? $initial);

        foreach ($newDayIndices as $d => $dayIdx) {
            $stockVal = 0.0;
            $snapHoldings = [];

            foreach ($inv['holdings'] as $h) {
                $sym = strtoupper((string) $h['symbol']);
                $rawClose = $emitenMap[$sym]['c'][$dayIdx] ?? null;
                $px = ($rawClose !== null && (float) $rawClose > 0)
                    ? (float) $rawClose
                    : ($lastPx[$sym] ?? (float) $h['last']);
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
            $sym = strtoupper((string) $h['symbol']);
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

        File::put($runtimePath, json_encode($inv, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        return $inv;
    }

    public function formatOrder(OrderDeskOrder $o): array
    {
        return [
            'id' => $o->id,
            'pf' => $o->pf,
            'side' => $o->side,
            's' => $o->s,
            'type' => $o->type,
            'px' => (float) $o->px,
            'lot' => (int) $o->lot,
            'sl' => $o->sl !== null ? (float) $o->sl : null,
            'tp' => $o->tp !== null ? (float) $o->tp : null,
            'date' => (string) $o->date,
            'signal' => (string) $o->signal,
            'src' => (string) $o->src,
            'note' => $o->note,
            'status' => $o->status,
            'fillPx' => $o->fill_px !== null ? (float) $o->fill_px : null,
            'fillLot' => $o->fill_lot !== null ? (int) $o->fill_lot : null,
            'fillDate' => $o->fill_date ? (string) $o->fill_date : null,
            'created' => $o->created_iso,
        ];
    }

    public function formatConfig(OrderDeskConfig $c): array
    {
        return [
            'pf' => $c->pf,
            'modal' => (float) $c->modal,
            'buyFee' => (float) $c->buy_fee,
            'sellFee' => (float) $c->sell_fee,
            'cap' => (float) $c->cap,
            'seed' => $c->seed,
        ];
    }

    private function closeAt(array $uni, string $sym, ?string $date): ?float
    {
        $days = $uni['days'] ?? [];
        $e = $uni['e'][$sym] ?? null;
        if (!$e || empty($days) || empty($e['c'])) {
            return null;
        }
        $idx = count($days) - 1;
        if ($date !== null) {
            $pos = array_search($date, $days, true);
            if ($pos !== false) {
                $idx = (int) $pos;
            } else {
                $idx = -1;
                foreach ($days as $i => $d) {
                    if ($d <= $date) $idx = $i;
                    else break;
                }
            }
        }
        for ($k = $idx; $k >= 0; $k--) {
            $c = $e['c'][$k] ?? null;
            if ($c !== null && (float) $c > 0) {
                return (float) $c;
            }
        }
        return null;
    }

    /**
     * F2: Hitung ulang portofolio gabungan dari seed + order terisi (status = isi).
     */
    public function computePortfolio(string $pf, ?string $asof = null): array
    {
        $cfg = $this->getOrInitConfig($pf);
        $uni = $this->loadUni();
        $days = $uni['days'] ?? [];
        $latestDay = !empty($days) ? end($days) : now('Asia/Jakarta')->format('Y-m-d');
        $asofDate = $asof ?: $latestDay;

        $seed = $cfg->seed;
        $modal = (float) $cfg->modal;
        $buyFee = (float) $cfg->buy_fee / 100.0;
        $sellFee = (float) $cfg->sell_fee / 100.0;

        $orders = OrderDeskOrder::where('pf', $pf)
            ->orderByRaw('COALESCE(fill_date, date) ASC')
            ->orderBy('created_iso', 'asc')
            ->get();

        $filledOrders = $orders->filter(fn ($o) => $o->status === 'isi' && ($o->fill_date ?: $o->date) <= $asofDate);
        $pendingOrders = $orders->filter(fn ($o) => $o->status === 'antre');

        $state = $this->simulateState($seed, $modal, $buyFee, $sellFee, $filledOrders, $asofDate);

        $pendingBuyLock = 0.0;
        $pendingSellLots = [];
        foreach ($pendingOrders as $o) {
            if ($o->side === 'B') {
                $pendingBuyLock += ((int) $o->lot * 100 * (float) $o->px) * (1 + $buyFee);
            } else {
                $pendingSellLots[$o->s] = ($pendingSellLots[$o->s] ?? 0) + (int) $o->lot;
            }
        }

        $holdings = [];
        $stockValTotal = 0.0;
        $floatingTotal = 0.0;
        foreach ($state['hold'] as $sym => $h) {
            if ($h['q'] <= 0) continue;
            $avg = $h['cost'] / $h['q'];
            $last = $this->closeAt($uni, $sym, $asofDate) ?? $avg;
            $val = $h['q'] * $last;
            $pl = $val - $h['cost'];
            $plPct = $h['cost'] > 0 ? ($pl / $h['cost']) * 100 : 0.0;
            $stockValTotal += $val;
            $floatingTotal += $pl;
            $holdings[] = [
                's' => $sym,
                'q' => (int) $h['q'],
                'lot' => (int) floor($h['q'] / 100),
                'avg' => round($avg, 2),
                'last' => round($last, 2),
                'cost' => round($h['cost'], 2),
                'value' => round($val, 2),
                'pl' => round($pl, 2),
                'plPct' => round($plPct, 2),
                'sl' => $h['sl'],
                'tp' => $h['tp'],
                'since' => $h['first'],
            ];
        }

        $nav = $state['cash'] + $stockValTotal;
        foreach ($holdings as &$item) {
            $item['weight'] = $nav > 0 ? round(($item['value'] / $nav) * 100, 2) : 0.0;
        }
        unset($item);

        usort($holdings, fn ($a, $b) => $b['value'] <=> $a['value']);

        $freeCash = max(0.0, $state['cash'] - $pendingBuyLock);
        $equityPct = $nav > 0 ? round(($stockValTotal / $nav) * 100, 2) : 0.0;

        // Seri NAV harian untuk grafik
        $navSeries = [];
        if ($seed && !empty($seed['navs'])) {
            foreach ($seed['navs'] as $pt) {
                if (is_array($pt) && count($pt) >= 2 && $pt[0] <= $asofDate) {
                    $navSeries[] = [(string) $pt[0], round((float) $pt[1], 2)];
                }
            }
        }
        $seedDate = $seed['date'] ?? null;
        if ($seed) {
            foreach ($days as $d) {
                if ($d > $asofDate) break;
                if ($seedDate && $d <= $seedDate) continue;
                $dayOrders = $filledOrders->filter(fn ($o) => ($o->fill_date ?: $o->date) <= $d);
                $dayState = $this->simulateState($seed, $modal, $buyFee, $sellFee, $dayOrders, $d);
                $dayStockVal = 0.0;
                foreach ($dayState['hold'] as $sym => $h) {
                    if ($h['q'] <= 0) continue;
                    $avg = $h['cost'] / $h['q'];
                    $px = $this->closeAt($uni, $sym, $d) ?? $avg;
                    $dayStockVal += $h['q'] * $px;
                }
                $navSeries[] = [$d, round($dayState['cash'] + $dayStockVal, 2)];
            }
            $lastIdx = count($navSeries) - 1;
            if ($lastIdx >= 0 && $navSeries[$lastIdx][0] === $asofDate) {
                $navSeries[$lastIdx][1] = round($nav, 2);
            } elseif ($lastIdx < 0 || $navSeries[$lastIdx][0] < $asofDate) {
                $navSeries[] = [$asofDate, round($nav, 2)];
            }
        }

        return [
            'pf' => $pf,
            'seeded' => $seed !== null,
            'seed' => $seed,
            'asof' => $asofDate,
            'modal' => $modal,
            'buyFee' => (float) $cfg->buy_fee,
            'sellFee' => (float) $cfg->sell_fee,
            'cap' => (float) $cfg->cap,
            'nav' => round($nav, 2),
            'cash' => round($state['cash'], 2),
            'freeCash' => round($freeCash, 2),
            'equityPct' => $equityPct,
            'realized' => round($state['realized'], 2),
            'floating' => round($floatingTotal, 2),
            'holdings' => $holdings,
            'realizedList' => array_reverse($state['realizedList']),
            'pendingSellLots' => $pendingSellLots,
            'navSeries' => $navSeries,
        ];
    }

    private function simulateState(?array $seed, float $modal, float $buyFee, float $sellFee, $filledOrders, string $asofDate): array
    {
        $cash = $seed ? (float) ($seed['cash'] ?? 0) : $modal;
        $hold = [];
        if ($seed && !empty($seed['hold'])) {
            foreach ($seed['hold'] as $h) {
                $sym = strtoupper((string) ($h['s'] ?? ''));
                if (!$sym || ($h['q'] ?? 0) <= 0) continue;
                $hold[$sym] = [
                    'q' => (int) $h['q'],
                    'cost' => (float) $h['cost'],
                    'sl' => isset($h['sl']) ? (float) $h['sl'] : null,
                    'tp' => isset($h['tp']) ? (float) $h['tp'] : null,
                    'first' => $h['first'] ?? ($seed['date'] ?? $asofDate),
                ];
            }
        }

        $realized = 0.0;
        $realizedList = [];

        foreach ($filledOrders as $o) {
            $fillLot = (int) ($o->fill_lot ?: $o->lot);
            $fillPx = (float) ($o->fill_px ?: $o->px);
            $fillDate = (string) ($o->fill_date ?: $o->date);
            $qOrder = $fillLot * 100;
            $val = $qOrder * $fillPx;
            $sym = strtoupper((string) $o->s);

            if ($o->side === 'B') {
                $totalCost = $val * (1 + $buyFee);
                $cash -= $totalCost;
                if (!isset($hold[$sym])) {
                    $hold[$sym] = [
                        'q' => 0,
                        'cost' => 0.0,
                        'sl' => $o->sl !== null ? (float) $o->sl : null,
                        'tp' => $o->tp !== null ? (float) $o->tp : null,
                        'first' => $fillDate,
                    ];
                }
                $hold[$sym]['q'] += $qOrder;
                $hold[$sym]['cost'] += $totalCost;
                if ($o->sl !== null) $hold[$sym]['sl'] = (float) $o->sl;
                if ($o->tp !== null) $hold[$sym]['tp'] = (float) $o->tp;
            } else {
                if (!isset($hold[$sym]) || $hold[$sym]['q'] <= 0) continue;
                $qSold = min($qOrder, $hold[$sym]['q']);
                $vSold = $qSold * $fillPx;
                $netProceeds = $vSold * (1 - $sellFee);
                $avg = $hold[$sym]['cost'] / $hold[$sym]['q'];
                $costSold = $avg * $qSold;
                $pnl = $netProceeds - $costSold;
                $pnlPct = $costSold > 0 ? ($pnl / $costSold) * 100 : 0.0;

                $cash += $netProceeds;
                $realized += $pnl;
                $hold[$sym]['cost'] -= $costSold;
                $hold[$sym]['q'] -= $qSold;

                $realizedList[] = [
                    'date' => $fillDate,
                    's' => $sym,
                    'lot' => (int) floor($qSold / 100),
                    'avg' => round($avg, 2),
                    'px' => round($fillPx, 2),
                    'pnl' => round($pnl, 2),
                    'pnlPct' => round($pnlPct, 2),
                    'full' => $hold[$sym]['q'] <= 0,
                    'src' => $o->src,
                ];

                if ($hold[$sym]['q'] <= 0) {
                    unset($hold[$sym]);
                }
            }
        }

        return [
            'cash' => $cash,
            'hold' => $hold,
            'realized' => $realized,
            'realizedList' => $realizedList,
        ];
    }
}


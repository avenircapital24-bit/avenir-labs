<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use App\Models\MasterStock;
use App\Models\EmitenFinancial;
use App\Models\StockPrice;

class BuildTerminalDataCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'terminal:build-data';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Rebuild dataset Avenir Terminal dari tabel database emiten_financials dan stock_prices';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $this->info('Memulai generasi dataset Avenir Terminal dari Database...');

        $dataPath = public_path('js/avenir-terminal-data.js');

        // 1. Sync universe ticker dari stock_prices ke master_stocks jika ada yang belum terdaftar
        $existingMasterCodes = DB::table('master_stocks')->whereNotNull('code')->pluck('code')->toArray();
        $missingCodes = DB::table('stock_prices')
            ->whereNotNull('kode')
            ->whereNotIn('kode', $existingMasterCodes)
            ->distinct()
            ->pluck('kode');

        if ($missingCodes->isNotEmpty()) {
            $insertBatch = [];
            $now = now();
            foreach ($missingCodes as $mCode) {
                $codeClean = strtoupper(trim($mCode));
                if (!empty($codeClean)) {
                    $insertBatch[] = [
                        'code' => $codeClean,
                        'name' => $codeClean,
                        'sector' => 'General',
                        'sub_industry' => 'General',
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
            }
            if (!empty($insertBatch)) {
                DB::table('master_stocks')->insertOrIgnore($insertBatch);
            }
        }

        $masterStocks = MasterStock::whereNotNull('code')
            ->orderBy('code')
            ->get();

        $tickers = $masterStocks->pluck('code')->toArray();
        $this->info('Jumlah master emiten: ' . count($tickers));

        // 2. Query data keuangan dari emiten_financials
        $financialsRaw = EmitenFinancial::whereIn('kode', $tickers)
            ->where('period_type', 'Quarterly')
            ->orderBy('year', 'asc')
            ->orderBy('quarter', 'asc')
            ->get()
            ->groupBy('kode');

        $qrealData = [];

        foreach ($masterStocks as $stock) {
            $code = $stock->code;
            $items = $financialsRaw->get($code, collect());

            // Tentukan 8 kuartal terakhir yang tersedia
            $recent = $items->take(-8)->values();
            if ($recent->count() === 0) {
                continue;
            }

            $labels = [];
            $periods = [];
            $rev = [];
            $op = [];
            $ni = [];
            $po = [];
            $as = [];
            $lb = [];
            $eq = [];
            $cfo = [];
            $cfi = [];
            $cff = [];
            $epsArr = [];
            $bvpsArr = [];
            $npmArr = [];
            $roeArr = [];
            $roaArr = [];
            $derArr = [];
            $perArr = [];
            $pbvArr = [];
            $pxArr = [];

            // Hitung perkiraan lembar saham (Shares Count) dari MasterStock jika tersedia
            $shares = null;
            if ($stock->book_value > 0 && $stock->total_equity > 0) {
                $shares = (float)$stock->total_equity / (float)$stock->book_value;
            } elseif ($stock->eps > 0 && $stock->net_profit > 0) {
                $shares = (float)$stock->net_profit / (float)$stock->eps;
            }

            foreach ($recent as $f) {
                $yShort = substr((string)$f->year, -2);
                $qStr = $f->quarter ?: 'Q1';
                $labels[] = "{$yShort} {$qStr}";

                $m = '03';
                if ($qStr === 'Q2') $m = '06';
                elseif ($qStr === 'Q3') $m = '09';
                elseif ($qStr === 'Q4') $m = '12';
                $lastDay = ($m === '03' || $m === '12') ? '31' : '30';
                $periods[] = "{$f->year}-{$m}-{$lastDay}";

                $toB = function ($val) {
                    if ($val === null) return 0;
                    $f = (float)$val;
                    return abs($f) > 1e6 ? round($f / 1e9, 2) : round($f, 2);
                };

                $revVal = $f->revenue !== null ? (float)$f->revenue : 0;
                $opVal = $f->operating_profit !== null ? (float)$f->operating_profit : 0;
                $niVal = $f->net_profit !== null ? (float)$f->net_profit : 0;
                $poVal = $f->net_profit_parent !== null ? (float)$f->net_profit_parent : $niVal;

                $asVal = $f->total_assets !== null ? (float)$f->total_assets : 0;
                $lbVal = $f->total_liabilities !== null ? (float)$f->total_liabilities : 0;
                $eqVal = $f->total_equity !== null ? (float)$f->total_equity : 0;

                // Konversi angka IDR Full ke Miliar IDR (atau pertahankan jika sudah Miliar)
                $rev[] = $toB($revVal);
                $op[] = $toB($opVal);
                $ni[] = $toB($niVal);
                $po[] = $toB($poVal);

                $as[] = $toB($asVal);
                $lb[] = $toB($lbVal);
                $eq[] = $toB($eqVal);

                $cfo[] = $toB($f->operating_cash_flow);
                $cfi[] = $toB($f->investing_cash_flow);
                $cff[] = $toB($f->financing_cash_flow);

                // Hitung / Derive EPS & BVPS jika null di data kuartalan Sectors API
                $epsVal = $f->eps !== null ? (float)$f->eps : 0;
                if ($epsVal == 0 && $shares > 0 && $poVal != 0) {
                    $epsVal = round($poVal / $shares, 2);
                }
                if ($epsVal == 0 && $stock->eps > 0) {
                    $epsVal = (float)$stock->eps;
                }

                $bvpsVal = $f->bvps !== null ? (float)$f->bvps : 0;
                if ($bvpsVal == 0 && $shares > 0 && $eqVal > 0) {
                    $bvpsVal = round($eqVal / $shares, 2);
                }
                if ($bvpsVal == 0 && $stock->book_value > 0) {
                    $bvpsVal = (float)$stock->book_value;
                }

                $epsArr[] = $epsVal;
                $bvpsArr[] = $bvpsVal;

                // Hitung Rasio Finansial Kuartalan
                $npmArr[] = $revVal > 0 ? round(($niVal / $revVal) * 100, 2) : 0;
                $roeArr[] = $eqVal > 0 ? round(($niVal / $eqVal) * 100, 2) : 0;
                $roaArr[] = $asVal > 0 ? round(($niVal / $asVal) * 100, 2) : 0;
                $derArr[] = $eqVal > 0 ? round($lbVal / $eqVal, 3) : 0;
                $perArr[] = $f->per ? round((float)$f->per, 2) : null;
                $pbvArr[] = $f->pbv ? round((float)$f->pbv, 2) : null;
                $pxArr[] = $f->price ? (float)$f->price : 0;
            }

            // Hitung Akumulasi TTM (4 Kuartal Terakhir) sesuai spesifikasi Client
            $revTtm = [];
            $opTtm = [];
            $niTtm = [];
            $cfoTtm = [];
            $cfiTtm = [];
            $cffTtm = [];
            $npmTtm = [];

            $nRev = count($rev);
            for ($i = 0; $i < $nRev; $i++) {
                if ($i < 3) {
                    $rSum = array_sum(array_slice($rev, 0, $i + 1));
                    $niSum = array_sum(array_slice($ni, 0, $i + 1));
                    $revTtm[] = round($rSum, 2);
                    $opTtm[] = round(array_sum(array_slice($op, 0, $i + 1)), 2);
                    $niTtm[] = round($niSum, 2);
                    $cfoTtm[] = round(array_sum(array_slice($cfo, 0, $i + 1)), 2);
                    $cfiTtm[] = round(array_sum(array_slice($cfi, 0, $i + 1)), 2);
                    $cffTtm[] = round(array_sum(array_slice($cff, 0, $i + 1)), 2);
                    $npmTtm[] = $rSum > 0 ? round(($niSum / $rSum) * 100, 2) : 0;
                } else {
                    $rSum = array_sum(array_slice($rev, $i - 3, 4));
                    $niSum = array_sum(array_slice($ni, $i - 3, 4));
                    $revTtm[] = round($rSum, 2);
                    $opTtm[] = round(array_sum(array_slice($op, $i - 3, 4)), 2);
                    $niTtm[] = round($niSum, 2);
                    $cfoTtm[] = round(array_sum(array_slice($cfo, $i - 3, 4)), 2);
                    $cfiTtm[] = round(array_sum(array_slice($cfi, $i - 3, 4)), 2);
                    $cffTtm[] = round(array_sum(array_slice($cff, $i - 3, 4)), 2);
                    $npmTtm[] = $rSum > 0 ? round(($niSum / $rSum) * 100, 2) : 0;
                }
            }

            // Derive PER & PBV dari harga terbaru jika null
            $latestPrice = $latestPriceMap[$code] ?? null;
            for ($i = 0; $i < count($epsArr); $i++) {
                if ($perArr[$i] === null && $latestPrice > 0) {
                    $ttmEps = ($shares > 0 && isset($niTtm[$i])) ? round(($niTtm[$i] * 1e9) / $shares, 2) : $epsArr[$i];
                    if ($ttmEps <= 0 && $epsArr[$i] > 0) $ttmEps = $epsArr[$i];
                    if ($ttmEps > 0) {
                        $perArr[$i] = round($latestPrice / $ttmEps, 2);
                    }
                }
                if ($pbvArr[$i] === null && $latestPrice > 0 && $bvpsArr[$i] > 0) {
                    $pbvArr[$i] = round($latestPrice / $bvpsArr[$i], 2);
                }
                if ($pxArr[$i] == 0 && $latestPrice > 0) {
                    $pxArr[$i] = (float)$latestPrice;
                }
            }

            $qrealData[$code] = [
                'labels' => $labels,
                'periods' => $periods,
                'rev' => $rev,
                'op' => $op,
                'ni' => $ni,
                'po' => $po,
                'as' => $as,
                'lb' => $lb,
                'eq' => $eq,
                'cfo' => $cfo,
                'cfi' => $cfi,
                'cff' => $cff,
                'rev_ttm' => $revTtm,
                'op_ttm' => $opTtm,
                'ni_ttm' => $niTtm,
                'cfo_ttm' => $cfoTtm,
                'cfi_ttm' => $cfiTtm,
                'cff_ttm' => $cffTtm,
                'eps' => $epsArr,
                'bvps' => $bvpsArr,
                'npm' => $npmArr,
                'roe' => $roeArr,
                'roa' => $roaArr,
                'der' => $derArr,
                'per' => $perArr,
                'pbv' => $pbvArr,
                'px' => $pxArr,
                'npm_ttm' => $npmTtm,
                'priceHistFull' => true,
            ];
        }

        // 3. Query tanggal EOD & deret harga harian dari stock_prices untuk RISKDATA
        $this->info('Mengambil data harga harian dari stock_prices...');
        $minDate = date('Y-m-d', strtotime('-3 years'));
        $allStockPrices = StockPrice::select('kode', 'date', 'close', 'open', 'high', 'low', 'volume')
            ->where('date', '>=', $minDate)
            ->whereNotNull('close')
            ->orderBy('date', 'asc')
            ->get()
            ->groupBy('kode');

        $riskDataMap = [];
        $latestPriceMap = [];
        $allDates = [];

        foreach ($allStockPrices as $code => $prices) {
            $dates = [];
            $close = [];
            $open = [];
            $high = [];
            $low = [];
            $vol = [];

            foreach ($prices as $p) {
                $dStr = substr((string)$p->date, 0, 10);
                $cVal = (float)$p->close;
                if ($cVal <= 0) continue;

                $oVal = (float)$p->open;
                $hVal = (float)$p->high;
                $lVal = (float)$p->low;

                $finalOpen = $oVal > 0 ? $oVal : $cVal;
                $finalHigh = $hVal > 0 ? max($hVal, $cVal, $finalOpen) : max($cVal, $finalOpen);
                $finalLow = $lVal > 0 ? min($lVal, $cVal, $finalOpen) : min($cVal, $finalOpen);

                $dates[] = $dStr;
                $allDates[$dStr] = true;
                $close[] = $cVal;
                $open[] = $finalOpen;
                $high[] = $finalHigh;
                $low[] = $finalLow;
                $vol[] = $p->volume ? (float)$p->volume : 0;
            }

            if (count($close) > 0) {
                $latestPriceMap[$code] = end($close);
                $riskDataMap[$code] = [
                    'ticker' => $code,
                    'dates' => $dates,
                    'close' => $close,
                    'open' => $open,
                    'high' => $high,
                    'low' => $low,
                    'vol' => $vol,
                    'is_dummy' => false,
                ];
            }
        }

        $dates = array_keys($allDates);
        sort($dates);
        $maxDate = end($dates) ?: '2026-08-10';
        $this->info("Tanggal EOD terbaru di stock_prices: {$maxDate} (Total emiten ber-harga: " . count($riskDataMap) . ")");

        // 4. Ekspor seluruh master emiten ke iss dengan atribut profil lengkap dari database
        $issList = $masterStocks->map(function ($s) use ($latestPriceMap, $qrealData) {
            $code = $s->code;
            $q = $qrealData[$code] ?? null;

            $px = $latestPriceMap[$code] ?? ($q['px'][count($q['px'] ?? []) - 1] ?? null);
            $eps = $s->eps !== null ? (float)$s->eps : ($q['eps'][count($q['eps'] ?? []) - 1] ?? null);
            $bv = $s->book_value !== null ? (float)$s->book_value : ($q['bvps'][count($q['bvps'] ?? []) - 1] ?? null);
            $roe = $s->roe !== null ? (float)$s->roe : ($q['roe'][count($q['roe'] ?? []) - 1] ?? null);
            $per = $q['per'][count($q['per'] ?? []) - 1] ?? null;
            $pbv = $q['pbv'][count($q['pbv'] ?? []) - 1] ?? null;
            $der = $q['der'][count($q['der'] ?? []) - 1] ?? null;
            $roa = $q['roa'][count($q['roa'] ?? []) - 1] ?? null;
            $npm = $q['npm_ttm'][count($q['npm_ttm'] ?? []) - 1] ?? null;
            $as = $q['as'][count($q['as'] ?? []) - 1] ?? null;
            $lb = $q['lb'][count($q['lb'] ?? []) - 1] ?? null;
            $eq = $q['eq'][count($q['eq'] ?? []) - 1] ?? null;
            $sl = $q['rev_ttm'][count($q['rev_ttm'] ?? []) - 1] ?? null;
            $pf = $q['ni_ttm'][count($q['ni_ttm'] ?? []) - 1] ?? null;

            $mc = null;
            if ($px > 0 && $bv > 0 && $eq > 0) {
                $mc = round(($px / $bv) * $eq);
            }

            $rgw = null;
            $egw = null;
            if (isset($q['rev']) && count($q['rev']) >= 2) {
                $revArr = $q['rev'];
                $prev = $revArr[max(0, count($revArr) - 5)] ?? $revArr[0];
                $lastRev = end($revArr);
                $rgw = $prev != 0 ? round((($lastRev - $prev) / abs($prev)) * 100, 2) : 0;
            }
            if (isset($q['ni']) && count($q['ni']) >= 2) {
                $niArr = $q['ni'];
                $prev = $niArr[max(0, count($niArr) - 5)] ?? $niArr[0];
                $lastNi = end($niArr);
                $egw = $prev != 0 ? round((($lastNi - $prev) / abs($prev)) * 100, 2) : 0;
            }

            $fd = $s->fs_date ?: '03/31/2026';
            if (isset($q['periods']) && count($q['periods']) > 0) {
                $pStr = end($q['periods']);
                $parts = explode('-', $pStr);
                if (count($parts) === 3) {
                    $fd = "{$parts[1]}/{$parts[2]}/{$parts[0]}";
                }
            }

            return [
                'c' => $code,
                'n' => $s->name ?: $code,
                's' => $s->sector ?: 'General',
                'si' => $s->sub_industry ?: ($s->sector ?: 'General'),
                'sh' => $s->is_sharia ? 'S' : 'N',
                'px' => $px,
                'fd' => $fd,
                'eps' => $eps,
                'bv' => $bv,
                'roe' => $roe,
                'roa' => $roa,
                'per' => $per,
                'pbv' => $pbv,
                'der' => $der,
                'npm' => $npm,
                'as' => $as,
                'lb' => $lb,
                'eq' => $eq,
                'sl' => $sl,
                'pf' => $pf,
                'mc' => $mc,
                'rgw' => $rgw,
                'egw' => $egw,
                'cs' => $roe !== null ? round(min(99, max(1, $roe * 3.5)), 1) : 50,
                'rk' => 1,
            ];
        })->values()->toArray();

        // Hitung peringkat (rank rk) berdasarkan kapitalisasi pasar (mc)
        $rankList = $issList;
        usort($rankList, function($a, $b) {
            return ($b['mc'] ?? 0) <=> ($a['mc'] ?? 0);
        });
        $rankMap = [];
        foreach ($rankList as $idx => $item) {
            $rankMap[$item['c']] = $idx + 1;
        }
        foreach ($issList as &$item) {
            $item['rk'] = $rankMap[$item['c']] ?? 1;
        }
        unset($item);

        $payload = [
            'iss' => $issList,
            'QREAL' => $qrealData,
            'RISKDATA' => $riskDataMap,
            'DATES' => $dates,
            'updated_at' => date('Y-m-d H:i:s'),
        ];

        $jsContent = "window.__TERMINAL_DB = " . json_encode($payload, JSON_UNESCAPED_SLASHES) . ";\n";
        file_put_contents($dataPath, $jsContent);

        $this->info('Berhasil menyinkronkan data emiten_financials & stock_prices ke public/js/avenir-terminal-data.js!');

        return 0;
    }
}

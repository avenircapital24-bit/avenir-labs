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

        // 1. Ambil data master saham (universe)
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

                $revVal = $f->revenue ? (float)$f->revenue : 0;
                $opVal = $f->operating_profit ? (float)$f->operating_profit : 0;
                $niVal = $f->net_profit ? (float)$f->net_profit : 0;
                $poVal = $f->net_profit_parent ? (float)$f->net_profit_parent : $niVal;

                $asVal = $f->total_assets ? (float)$f->total_assets : 0;
                $lbVal = $f->total_liabilities ? (float)$f->total_liabilities : 0;
                $eqVal = $f->total_equity ? (float)$f->total_equity : 0;

                // Konversi angka IDR Full ke Miliar IDR
                $rev[] = round($revVal / 1e9, 2);
                $op[] = round($opVal / 1e9, 2);
                $ni[] = round($niVal / 1e9, 2);
                $po[] = round($poVal / 1e9, 2);

                $as[] = round($asVal / 1e9, 2);
                $lb[] = round($lbVal / 1e9, 2);
                $eq[] = round($eqVal / 1e9, 2);

                $cfo[] = $f->operating_cash_flow ? round((float)$f->operating_cash_flow / 1e9, 2) : 0;
                $cfi[] = $f->investing_cash_flow ? round((float)$f->investing_cash_flow / 1e9, 2) : 0;
                $cff[] = $f->financing_cash_flow ? round((float)$f->financing_cash_flow / 1e9, 2) : 0;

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

        // 4. Ekspor seluruh 959 master emiten ke iss
        $issList = $masterStocks->map(function ($s) use ($latestPriceMap) {
            $code = $s->code;
            return [
                'c' => $code,
                'n' => $s->name ?: $code,
                's' => $s->sector ?: 'General',
                'si' => $s->sub_industry ?: ($s->sector ?: 'General'),
                'px' => $latestPriceMap[$code] ?? null,
                'fd' => $s->fs_date ?: '03/31/2026',
                'eps' => $s->eps !== null ? (float)$s->eps : null,
                'bv' => $s->book_value !== null ? (float)$s->book_value : null,
                'roe' => $s->roe !== null ? (float)$s->roe : null,
            ];
        })->values()->toArray();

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

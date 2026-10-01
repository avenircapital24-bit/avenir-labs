<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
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
    protected $signature = 'terminal:build-data {--ticker= : Filter ticker emiten spesifik (misal: ACES)}';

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
        ini_set('memory_limit', '-1');
        if (function_exists('gc_enable')) gc_enable();
        DB::connection()->disableQueryLog();

        $this->info('Memulai generasi dataset Avenir Terminal dari Database...');

        $dataPath = public_path('js/avenir-terminal-data.js');

        // 1. Sync universe ticker dari stock_prices ke master_stocks jika ada yang belum terdaftar
        $existingMasterCodes = DB::table('master_stocks')->whereNotNull('code')->pluck('code')->toArray();
        $missingCodes = DB::table('stock_prices')
            ->whereNotNull('kode')
            ->whereNotIn('kode', $existingMasterCodes)
            ->distinct()
            ->pluck('kode');

        $tickerNameMap = DB::table('tickers')
            ->whereNotNull('symbol')
            ->whereNotNull('company_name')
            ->where('company_name', '!=', '')
            ->pluck('company_name', 'symbol')
            ->toArray();

        if ($missingCodes->isNotEmpty()) {
            $insertBatch = [];
            $now = now();
            foreach ($missingCodes as $mCode) {
                $codeClean = strtoupper(trim($mCode));
                if (!empty($codeClean)) {
                    $companyName = $tickerNameMap[$codeClean] ?? $codeClean;
                    $insertBatch[] = [
                        'code' => $codeClean,
                        'name' => $companyName,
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

        // Update nama emiten di master_stocks dari tickers jika nama di master_stocks masih bernilai sama dengan kode atau kosong
        foreach ($tickerNameMap as $sym => $cName) {
            if (!empty($cName)) {
                DB::table('master_stocks')
                    ->where('code', $sym)
                    ->where(function($q) use ($sym) {
                        $q->whereNull('name')->orWhere('name', $sym)->orWhere('name', '');
                    })
                    ->update(['name' => $cName]);
            }
        }

        $targetTicker = strtoupper(trim($this->option('ticker') ?? ''));

        $masterStocksQuery = MasterStock::whereNotNull('code');
        if (!empty($targetTicker)) {
            $masterStocksQuery->where('code', $targetTicker);
        }
        $masterStocks = $masterStocksQuery->orderBy('code')->get();

        if ($masterStocks->isEmpty()) {
            $defaultEmitens = [
                ['code' => 'AADI', 'name' => 'PT Adaro Andalan Indonesia Tbk', 'sector' => 'Energy', 'sub_industry' => 'Oil, Gas & Coal'],
                ['code' => 'ADMR', 'name' => 'PT Alamtri Minerals Indonesia Tbk', 'sector' => 'Energy', 'sub_industry' => 'Oil, Gas & Coal'],
                ['code' => 'ADRO', 'name' => 'Alamtri Resources Indonesia Tbk', 'sector' => 'Energy', 'sub_industry' => 'Coal Production'],
                ['code' => 'AKRA', 'name' => 'PT AKR Corporindo Tbk', 'sector' => 'Energy', 'sub_industry' => 'Oil, Gas & Coal'],
                ['code' => 'AMMN', 'name' => 'PT Amman Mineral Internasional Tbk', 'sector' => 'Basic Materials', 'sub_industry' => 'Basic Materials'],
                ['code' => 'AMRT', 'name' => 'PT Sumber Alfaria Trijaya Tbk', 'sector' => 'Consumer Non-Cyclicals', 'sub_industry' => 'Food & Staples Retailing'],
                ['code' => 'ANTM', 'name' => 'Aneka Tambang Tbk', 'sector' => 'Basic Materials', 'sub_industry' => 'Diversified Metals & Mining'],
                ['code' => 'ASII', 'name' => 'Astra International Tbk', 'sector' => 'Industrials', 'sub_industry' => 'Multi-sector Holdings'],
                ['code' => 'BBNI', 'name' => 'PT Bank Negara Indonesia (Persero) Tbk', 'sector' => 'Financials', 'sub_industry' => 'Banks'],
                ['code' => 'BBCA', 'name' => 'Bank Central Asia Tbk', 'sector' => 'Financials', 'sub_industry' => 'Banks'],
                ['code' => 'BBRI', 'name' => 'PT Bank Rakyat Indonesia (Persero) Tbk', 'sector' => 'Financials', 'sub_industry' => 'Banks'],
                ['code' => 'BBTN', 'name' => 'PT Bank Tabungan Negara (Persero) Tbk', 'sector' => 'Financials', 'sub_industry' => 'Banks'],
                ['code' => 'BMRI', 'name' => 'PT Bank Mandiri (Persero) Tbk', 'sector' => 'Financials', 'sub_industry' => 'Banks'],
                ['code' => 'BRPT', 'name' => 'Barito Pacific Tbk', 'sector' => 'Basic Materials', 'sub_industry' => 'Basic Materials'],
                ['code' => 'BUMI', 'name' => 'Bumi Resources Tbk', 'sector' => 'Energy', 'sub_industry' => 'Oil, Gas & Coal'],
                ['code' => 'CPIN', 'name' => 'Charoen Pokphand Indonesia Tbk', 'sector' => 'Consumer Non-Cyclicals', 'sub_industry' => 'Food & Beverage'],
                ['code' => 'CUAN', 'name' => 'PT Petrindo Jaya Kreasi Tbk', 'sector' => 'Energy', 'sub_industry' => 'Oil, Gas & Coal'],
                ['code' => 'DEWA', 'name' => 'Darma Henwa Tbk', 'sector' => 'Energy', 'sub_industry' => 'Oil, Gas & Coal'],
                ['code' => 'EMTK', 'name' => 'Elang Mahkota Teknologi Tbk', 'sector' => 'Technology', 'sub_industry' => 'Software & IT Services'],
                ['code' => 'ESSA', 'name' => 'ESSA Industries Indonesia Tbk', 'sector' => 'Basic Materials', 'sub_industry' => 'Basic Materials'],
                ['code' => 'EXCL', 'name' => 'PT XLSMART Telecom Sejahtera Tbk', 'sector' => 'Infrastructures', 'sub_industry' => 'Telecommunication'],
                ['code' => 'GOTO', 'name' => 'GoTo Gojek Tokopedia Tbk', 'sector' => 'Technology', 'sub_industry' => 'Software & IT Services'],
                ['code' => 'HRTA', 'name' => 'PT Hartadinata Abadi Tbk', 'sector' => 'Consumer Cyclicals', 'sub_industry' => 'Apparel & Luxury Goods'],
                ['code' => 'ICBP', 'name' => 'Indofood CBP Sukses Makmur Tbk', 'sector' => 'Consumer Non-Cyclicals', 'sub_industry' => 'Processed Foods'],
                ['code' => 'INCO', 'name' => 'Vale Indonesia Tbk', 'sector' => 'Basic Materials', 'sub_industry' => 'Basic Materials'],
                ['code' => 'INDF', 'name' => 'Indofood Sukses Makmur Tbk', 'sector' => 'Consumer Non-Cyclicals', 'sub_industry' => 'Food & Beverage'],
                ['code' => 'INKP', 'name' => 'Indah Kiat Pulp & Paper Tbk', 'sector' => 'Basic Materials', 'sub_industry' => 'Basic Materials'],
                ['code' => 'ISAT', 'name' => 'PT Indosat Tbk', 'sector' => 'Infrastructures', 'sub_industry' => 'Telecommunication'],
                ['code' => 'ITMG', 'name' => 'Indo Tambangraya Megah Tbk', 'sector' => 'Energy', 'sub_industry' => 'Oil, Gas & Coal'],
                ['code' => 'JPFA', 'name' => 'JAPFA Comfeed Indonesia Tbk', 'sector' => 'Consumer Non-Cyclicals', 'sub_industry' => 'Food & Beverage'],
                ['code' => 'KLBF', 'name' => 'Kalbe Farma Tbk', 'sector' => 'Healthcare', 'sub_industry' => 'Pharmaceuticals'],
                ['code' => 'MAPI', 'name' => 'Mitra Adiperkasa Tbk', 'sector' => 'Consumer Cyclicals', 'sub_industry' => 'Retailing'],
                ['code' => 'MBMA', 'name' => 'PT Merdeka Battery Materials Tbk', 'sector' => 'Basic Materials', 'sub_industry' => 'Basic Materials'],
                ['code' => 'MDKA', 'name' => 'PT Merdeka Copper Gold Tbk', 'sector' => 'Basic Materials', 'sub_industry' => 'Basic Materials'],
                ['code' => 'MEDC', 'name' => 'PT Medco Energi Internasional Tbk', 'sector' => 'Energy', 'sub_industry' => 'Oil, Gas & Coal'],
                ['code' => 'PGAS', 'name' => 'PT Perusahaan Gas Negara Tbk', 'sector' => 'Energy', 'sub_industry' => 'Oil, Gas & Coal'],
                ['code' => 'PGEO', 'name' => 'PT Pertamina Geothermal Energy Tbk', 'sector' => 'Infrastructures', 'sub_industry' => 'Utilities'],
                ['code' => 'PTBA', 'name' => 'Bukit Asam Tbk', 'sector' => 'Energy', 'sub_industry' => 'Oil, Gas & Coal'],
                ['code' => 'SCMA', 'name' => 'Surya Citra Media Tbk', 'sector' => 'Consumer Cyclicals', 'sub_industry' => 'Media & Entertainment'],
                ['code' => 'SMGR', 'name' => 'Semen Indonesia (Persero) Tbk', 'sector' => 'Basic Materials', 'sub_industry' => 'Basic Materials'],
                ['code' => 'TLKM', 'name' => 'Telkom Indonesia (Persero) Tbk', 'sector' => 'Infrastructures', 'sub_industry' => 'Telecommunication'],
                ['code' => 'TOWR', 'name' => 'Sarana Menara Nusantara Tbk', 'sector' => 'Infrastructures', 'sub_industry' => 'Telecommunication'],
                ['code' => 'UNTR', 'name' => 'United Tractors Tbk', 'sector' => 'Industrials', 'sub_industry' => 'Industrial Goods'],
                ['code' => 'UNVR', 'name' => 'Unilever Indonesia Tbk', 'sector' => 'Consumer Non-Cyclicals', 'sub_industry' => 'Nondurable Household Products'],
                ['code' => 'WIFI', 'name' => 'PT Solusi Sinergi Digital Tbk', 'sector' => 'Technology', 'sub_industry' => 'Software & IT Services'],
            ];
            $now = now();
            foreach ($defaultEmitens as $de) {
                DB::table('master_stocks')->updateOrInsert(
                    ['code' => $de['code']],
                    [
                        'name' => $de['name'],
                        'sector' => $de['sector'],
                        'sub_industry' => $de['sub_industry'],
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]
                );
            }
            $masterStocks = MasterStock::whereNotNull('code')->orderBy('code')->get();
        }

        if (ob_get_level() > 0) @ob_end_flush();
        @ob_implicit_flush(true);

        $tickers = $masterStocks->pluck('code')->toArray();
        $this->info('Jumlah master emiten: ' . count($tickers));
        if (function_exists('flush')) flush();

        // 2. Query tanggal EOD & deret harga harian dari stock_prices untuk RISKDATA (dijalankan awal agar $latestPriceMap tersedia)
        // CATATAN: Data 2020 sangat fragmentar (~4 hari per emiten) sehingga menyebabkan gap >398 hari
        // yang merusak rendering chart candlestick. Data dimulai dari 2021-01-01.
        $this->info('Mengambil data harga harian dari stock_prices (mulai 2021-01-01)...');
        if (function_exists('flush')) flush();

        $riskDataMap = [];
        $latestPriceMap = [];
        $flowDataMap = [];
        $smiDataMap = [];
        $allDates = [];

        $datesRaw = DB::table('stock_prices')
            ->where('kode', 'BBCA')
            ->whereNotNull('close')
            ->where('date', '>=', '2021-01-01')
            ->orderBy('date', 'asc')
            ->pluck('date');

        if ($datesRaw->isEmpty()) {
            $datesRaw = DB::table('stock_prices')
                ->whereNotNull('close')
                ->where('date', '>=', '2021-01-01')
                ->distinct()
                ->orderBy('date', 'asc')
                ->pluck('date');
        }

        foreach ($datesRaw as $dVal) {
            $dStr = substr((string)$dVal, 0, 10);
            $allDates[$dStr] = true;
        }

        $dates = array_keys($allDates);
        sort($dates);
        $maxDate = end($dates) ?: '2026-08-10';

        $latestSharesMap = [];
        $datePriceMap = [];
        $totalTickers = count($tickers);
        $currTickerIdx = 0;

        $this->info("Mengambil dan memproses riwayat harga dari stock_prices (streaming cursor)...");
        $recentPricesMap = [];
        $priceRows = DB::table('stock_prices')
            ->select('kode', 'date', 'open', 'high', 'low', 'close', 'volume', 'value', 'frequency', 'listed_shares', 'foreign_buy', 'foreign_sell', 'foreign_net')
            ->whereNotNull('close')
            ->where('date', '>=', '2021-01-01')
            ->orderBy('date', 'asc')
            ->cursor();

        foreach ($priceRows as $p) {
            $code = strtoupper(trim(str_replace('.JK', '', (string)($p->kode ?? ''))));
            if (!$code) continue;

            if ($p->listed_shares && (float)$p->listed_shares > 0) {
                $latestSharesMap[$code] = (float)$p->listed_shares;
            }

            $cVal = (float)$p->close;
            if ($cVal <= 0) continue;

            $dStr = substr((string)$p->date, 0, 10);
            $datePriceMap[$code][$dStr] = $cVal;

            if (!isset($riskDataMap[$code])) {
                $riskDataMap[$code] = [
                    'ticker' => $code,
                    'dates' => [],
                    'open' => [],
                    'high' => [],
                    'low' => [],
                    'close' => [],
                    'vol' => [],
                    'is_dummy' => false,
                ];
            }
            $oVal = (isset($p->open) && (float)$p->open > 0) ? (float)$p->open : $cVal;
            $hVal = (isset($p->high) && (float)$p->high > 0) ? (float)$p->high : max($oVal, $cVal);
            $lVal = (isset($p->low) && (float)$p->low > 0) ? (float)$p->low : min($oVal, $cVal);
            $vVal = (isset($p->volume) && (float)$p->volume >= 0) ? (float)$p->volume : 0;

            $riskDataMap[$code]['dates'][] = $dStr;
            $riskDataMap[$code]['open'][] = $oVal;
            $riskDataMap[$code]['high'][] = $hVal;
            $riskDataMap[$code]['low'][] = $lVal;
            $riskDataMap[$code]['close'][] = $cVal;
            $riskDataMap[$code]['vol'][] = $vVal;
            $latestPriceMap[$code] = $cVal;

            $recentPricesMap[$code][] = [
                'date' => $dStr,
                'open' => $p->open,
                'high' => $p->high,
                'low' => $p->low,
                'close' => $cVal,
                'volume' => $p->volume,
                'value' => $p->value,
                'frequency' => $p->frequency,
                'foreign_buy' => $p->foreign_buy,
                'foreign_sell' => $p->foreign_sell,
                'foreign_net' => $p->foreign_net,
            ];
            if (count($recentPricesMap[$code]) > 260) {
                array_shift($recentPricesMap[$code]);
            }
        }

        $buildFlowAndSmi = function ($code, $pricesList, $latestPxFallback = 100) {
            if (empty($pricesList) && !\Illuminate\Support\Facades\Schema::hasTable('broker_summaries')) {
                return [null, null];
            }

            $cleanCode = strtoupper(trim(str_replace('.JK', '', (string)$code)));
            $targetCodes = array_values(array_unique([$cleanCode, "{$cleanCode}.JK", (string)$code]));

            $rawBs = DB::table('broker_summaries')
                ->whereIn('kode', $targetCodes)
                ->where('date', '>=', '2023-01-01')
                ->get();

            // Prioritaskan row market 'ALL' per (tanggal, broker) jika tersedia
            $groupedByDate = [];
            foreach ($rawBs as $r) {
                $d = substr((string)$r->date, 0, 10);
                $bCode = strtoupper(trim((string)$r->broker_code));
                $m = strtoupper(trim((string)($r->market ?? 'RG')));
                $groupedByDate[$d][$bCode][$m] = $r;
            }

            $bsRows = [];
            foreach ($groupedByDate as $d => $brokers) {
                foreach ($brokers as $bCode => $markets) {
                    if (isset($markets['ALL'])) {
                        $bsRows[] = $markets['ALL'];
                    } else {
                        foreach ($markets as $r) {
                            $bsRows[] = $r;
                        }
                    }
                }
            }
            unset($rawBs, $groupedByDate);

            $ffRows = \Illuminate\Support\Facades\Schema::hasTable('foreign_flow_daily') 
                ? DB::table('foreign_flow_daily')->whereIn('kode', $targetCodes)->where('date', '>=', '2023-01-01')->get()
                : collect();

            if (empty($bsRows) && $ffRows->isEmpty() && empty($pricesList)) {
                return [null, null];
            }

            $allBrokerSummaries = [];
            foreach ($bsRows as $bRow) {
                $d = substr((string)$bRow->date, 0, 10);
                $allBrokerSummaries[$d][] = [
                    'code'  => strtoupper(trim((string)$bRow->broker_code)),
                    'bval'  => (float)($bRow->buy_value ?? 0),
                    'sval'  => (float)($bRow->sell_value ?? 0),
                    'blot'  => (float)($bRow->buy_lot ?? 0),
                    'slot'  => (float)($bRow->sell_lot ?? 0),
                    'bfreq' => (int)($bRow->buy_freq ?? 0),
                    'sfreq' => (int)($bRow->sell_freq ?? 0),
                    'bavg'  => $bRow->buy_avg !== null ? (float)$bRow->buy_avg : null,
                    'savg'  => $bRow->sell_avg !== null ? (float)$bRow->sell_avg : null,
                ];
            }
            unset($bsRows);

            $ffItems = [];
            foreach ($ffRows as $fRow) {
                $d = substr((string)$fRow->date, 0, 10);
                $ffItems[$d] = $fRow;
            }
            unset($ffRows);

            $flowDaily = [];
            $smiDaily = [];
            $prevSmi = 100.0;
            $foreignBrokerCodes = ['AI', 'AK', 'BK', 'KZ', 'LG', 'OD', 'RX', 'YU', 'ZP', 'CG', 'CS', 'DB', 'DP', 'GW', 'IP', 'KA', 'KB', 'ML', 'MS', 'PF', 'RB', 'UB'];

            $recentPrices = array_slice($pricesList, -260);
            foreach ($recentPrices as $p) {
                $dStr = $p['date'];
                $cVal = (float)$p['close'];
                if ($cVal <= 0) continue;

                $vol = (float)($p['volume'] ?? 0);
                $val = (isset($p['value']) && (float)$p['value'] > 0) ? (float)$p['value'] : ($cVal * $vol);
                $freq = (isset($p['frequency']) && (int)$p['frequency'] > 0) ? (int)$p['frequency'] : max(10, (int)round($vol / 1000));

                $ffRec = $ffItems[$dStr] ?? null;
                $fBuy = $ffRec ? (float)$ffRec->foreign_buy : (float)($p['foreign_buy'] ?? 0);
                $fSell = $ffRec ? (float)$ffRec->foreign_sell : (float)($p['foreign_sell'] ?? 0);
                $fNet = $ffRec ? (float)($ffRec->foreign_net ?? ($fBuy - $fSell)) : (float)($p['foreign_net'] ?? ($fBuy - $fSell));

                $dayBrokers = $allBrokerSummaries[$dStr] ?? [];

                if ($fBuy == 0 && $fSell == 0 && $fNet == 0 && !empty($dayBrokers)) {
                    foreach ($dayBrokers as $dB) {
                        if (in_array($dB['code'], $foreignBrokerCodes)) {
                            $fBuy += $dB['bval'];
                            $fSell += $dB['sval'];
                        }
                    }
                    $fNet = $fBuy - $fSell;
                }

                $flowDaily[] = [
                    'date' => $dStr,
                    'open' => (float)($p['open'] ?? $cVal),
                    'high' => (float)($p['high'] ?? $cVal),
                    'low' => (float)($p['low'] ?? $cVal),
                    'close' => $cVal,
                    'volume' => $vol,
                    'value' => $val,
                    'freq' => $freq,
                    'foreign_buy_val' => $fBuy,
                    'foreign_sell_val' => $fSell,
                    'foreign_net_val' => $fNet,
                    'brokers' => $dayBrokers,
                ];

                $tiketPasar = ($freq > 0) ? ($val / $freq) : 0;
                $pem = 0;
                $peny = 0;

                if ($tiketPasar > 0 && !empty($dayBrokers)) {
                    foreach ($dayBrokers as $b) {
                        $bval = $b['bval'] ?? 0;
                        $bfreq = $b['bfreq'] ?? 0;
                        $sval = $b['sval'] ?? 0;
                        $sfreq = $b['sfreq'] ?? 0;

                        if ($bfreq > 0 && $bval > 0) {
                            $bobot = ($bval / $bfreq) / $tiketPasar;
                            $pem += 1 * $bval * $bobot;
                            $peny += $bval * $bobot;
                        }
                        if ($sfreq > 0 && $sval > 0) {
                            $bobot = ($sval / $sfreq) / $tiketPasar;
                            $pem += -1 * $sval * $bobot;
                            $peny += $sval * $bobot;
                        }
                    }
                }

                $tekan = ($peny > 0) ? ($pem / $peny) : 0;
                $tekan = max(-1.0, min(1.0, $tekan)); 
                $delta = round($tekan * 6.0, 3);
                $smiVal = round($prevSmi + $delta, 2);

                $buyers = [];
                $sellers = [];
                foreach ($dayBrokers as $b) {
                    $bCode = $b['code'] ?? '';
                    $bNet = ($b['bval'] ?? 0) - ($b['sval'] ?? 0);
                    $tikPasar = max(1, $tiketPasar);
                    $vTot = max(1, $val);
                    if ($bNet > 0) {
                        $buyers[] = [
                            'c' => $bCode,
                            'v' => round($bNet),
                            'xb' => round(($b['bval'] ?? 0) / $tikPasar, 2),
                            'xs' => round(($b['sval'] ?? 0) / $tikPasar, 2),
                            'k' => round(($bNet / $vTot) * 100, 1),
                        ];
                    } elseif ($bNet < 0) {
                        $sellers[] = [
                            'c' => $bCode,
                            'v' => round($bNet),
                            'xb' => round(($b['bval'] ?? 0) / $tikPasar, 2),
                            'xs' => round(($b['sval'] ?? 0) / $tikPasar, 2),
                            'k' => round(($bNet / $vTot) * 100, 1),
                        ];
                    }
                }
                usort($buyers, fn($a, $b) => $b['v'] <=> $a['v']);
                usort($sellers, fn($a, $b) => $a['v'] <=> $b['v']);

                $smiDaily[] = [
                    'd' => $dStr,
                    'smi' => $smiVal,
                    'delta' => $delta,
                    'tekan' => round($tekan, 4),
                    'tiket' => $freq > 0 ? round($val / $freq) : 1000000,
                    'beli' => round(max(5, (0.5 + $tekan / 2) * 100), 1),
                    'jual' => round(max(5, (0.5 - $tekan / 2) * 100), 1),
                    'nBeli' => count(array_filter($dayBrokers, fn($b) => ($b['bval'] ?? 0) > 0)),
                    'nJual' => count(array_filter($dayBrokers, fn($b) => ($b['sval'] ?? 0) > 0)),
                    'nilai' => $val,
                    'nBroker' => count($dayBrokers),
                    'vwap' => $cVal,
                    'rb' => array_slice($buyers, 0, 3),
                    'rj' => array_slice($sellers, 0, 3),
                ];

                $prevSmi = $smiVal;
            }

            $existingFlowDates = array_column($flowDaily, 'date');
            foreach ($allBrokerSummaries as $bsDate => $dayBrokers) {
                if (!in_array($bsDate, $existingFlowDates)) {
                    $lastClose = (float)$latestPxFallback;
                    $fBuyExt = 0; $fSellExt = 0;
                    foreach ($dayBrokers as $dB) {
                        if (in_array($dB['code'], $foreignBrokerCodes)) {
                            $fBuyExt += $dB['bval'];
                            $fSellExt += $dB['sval'];
                        }
                    }
                    $fNetExt = $fBuyExt - $fSellExt;

                    $flowDaily[] = [
                        'date' => $bsDate,
                        'open' => $lastClose,
                        'high' => $lastClose,
                        'low' => $lastClose,
                        'close' => $lastClose,
                        'volume' => 0,
                        'value' => 0,
                        'freq' => 0,
                        'foreign_buy_val' => $fBuyExt,
                        'foreign_sell_val' => $fSellExt,
                        'foreign_net_val' => $fNetExt,
                        'brokers' => $dayBrokers,
                    ];
                }
            }

            usort($flowDaily, function($a, $b) {
                return strcmp($a['date'], $b['date']);
            });

            $flowDataObj = null;
            $smiDataObj = null;

            if (count($flowDaily) > 0) {
                $fDates = array_column($flowDaily, 'date');
                $flowDataObj = [
                    'ticker' => $code,
                    'from' => $fDates[0],
                    'to' => end($fDates),
                    'daily' => $flowDaily,
                    'foreign' => array_map(function($d) {
                        return [
                            'date' => $d['date'],
                            'net' => $d['foreign_net_val'],
                            'buy' => $d['foreign_buy_val'],
                            'sell' => $d['foreign_sell_val'],
                        ];
                    }, $flowDaily),
                ];

                $smiDataObj = [
                    't' => $code,
                    'from' => $fDates[0],
                    'to' => end($fDates),
                    'n' => count($smiDaily),
                    'basis' => round(array_sum(array_column($smiDaily, 'smi')) / max(1, count($smiDaily)), 2),
                    'd' => $smiDaily,
                ];
            }

            return [$flowDataObj, $smiDataObj];
        };

        $this->info("Tanggal EOD terbaru di stock_prices: {$maxDate} (Total emiten ber-harga: " . count($riskDataMap) . ")");
        $this->info("Mengambil seluruh data laporan keuangan fundamental...");

        $allQuarterlyByCode = DB::table('emiten_financials')
            ->where('period_type', 'Quarterly')
            ->orderBy('year', 'asc')
            ->orderBy('quarter', 'asc')
            ->get()
            ->groupBy('kode');

        $allAnnualByCode = DB::table('emiten_financials')
            ->where('period_type', 'Annual')
            ->orderBy('year', 'asc')
            ->get()
            ->groupBy('kode');

        $indStockMetrics = [];
        $issList = [];
        
        $tickerDataDir = public_path('js/terminal-data');
        if (!file_exists($tickerDataDir)) @mkdir($tickerDataDir, 0755, true);
        $extStorageDir = storage_path('app/terminal');
        if (!file_exists($extStorageDir)) @mkdir($extStorageDir, 0755, true);

        $currStockIdx = 0;
        $totalStocks = $masterStocks->count();

        foreach ($masterStocks as $stock) {
            $code = $stock->code;
            $currStockIdx++;
            if ($currStockIdx % 50 === 0) {
                gc_collect_cycles();
            }
            if ($currStockIdx % 100 === 0 || $currStockIdx === $totalStocks) {
                $this->info("Menghitung valuasi & normalisasi [{$currStockIdx}/{$totalStocks}] ({$code})...");
            }

            $items = $allQuarterlyByCode->get($code, collect());
            $annualItemsForCode = $allAnnualByCode->get($code, collect());

            // Resilient fallback: If annual items are missing, synthesize from Q4 (cumulative 12M) quarterly records
            $existingAnnYears = $annualItemsForCode->pluck('year')->map(fn($y) => (int)$y)->toArray();
            $q4Items = $items->filter(function ($fItem) {
                $qStr = strtoupper(trim((string)($fItem->quarter ?? $fItem->period ?? '')));
                return str_contains($qStr, 'Q4') || str_contains($qStr, '12-31') || str_contains($qStr, 'FY');
            });

            $synthAnn = collect();
            foreach ($q4Items as $q4) {
                $y = (int)$q4->year;
                if (!in_array($y, $existingAnnYears)) {
                    $cloned = clone $q4;
                    $cloned->period_type = 'Annual';
                    $cloned->quarter = 'FY';
                    $synthAnn->push($cloned);
                    $existingAnnYears[] = $y;
                }
            }
            if ($synthAnn->count() > 0) {
                $annualItemsForCode = $annualItemsForCode->concat($synthAnn)->sortBy('year')->values();
            }

            // Deduplicate per year & quarter, preferring standalone Q1/Q2/Q3/Q4 rows
            $deduped = [];
            foreach ($items as $fItem) {
                $y = (int)$fItem->year;
                $pStr = strtoupper(trim((string)$fItem->period));
                $qStr = strtoupper(trim((string)($fItem->quarter ?? 'Q1')));
                $qNum = 1;
                if (str_contains($qStr, '2') || str_contains($pStr, '06-30') || $pStr === 'Q2') $qNum = 2;
                elseif (str_contains($qStr, '3') || str_contains($pStr, '09-30') || $pStr === 'Q3') $qNum = 3;
                elseif (str_contains($qStr, '4') || str_contains($pStr, '12-31') || $pStr === 'Q4') $qNum = 4;

                $key = "{$y}-Q{$qNum}";
                $isStandalone = in_array($pStr, ['Q1','Q2','Q3','Q4']);
                if (!isset($deduped[$key]) || $isStandalone || ($fItem->revenue !== null && $deduped[$key]->revenue === null)) {
                    $deduped[$key] = $fItem;
                }
            }
            ksort($deduped);
            $allFinancials = collect(array_values($deduped));
            if ($allFinancials->count() === 0) {
                $latestPx = $latestPriceMap[$code] ?? (float)($stock->price ?? 0);
                $stockShares = $shares ?: ($latestSharesMap[$code] ?? null);
                $marketCap = ($latestPx && $stockShares) ? round(($latestPx * $stockShares) / 1e9, 2) : 0;
                $issList[] = [
                    'c' => $code,
                    'n' => $stock->name ?: $code,
                    's' => $stock->sector ?: 'General',
                    'si' => $stock->sub_industry ?: ($stock->sector ?: 'General'),
                    'px' => $latestPx,
                    'eps' => null,
                    'bv' => $stock->book_value ? (float)$stock->book_value : null,
                    'roe' => null,
                    'der' => null,
                    'per' => null,
                    'pbv' => null,
                    'as' => null,
                    'lb' => null,
                    'eq' => null,
                    'sl' => null,
                    'pf' => null,
                    'mc' => $marketCap,
                ];
                if (isset($riskDataMap[$code])) {
                    list($flowDataObj, $smiDataObj) = $buildFlowAndSmi($code, $recentPricesMap[$code] ?? [], $latestPx);
                    $tickerPayload = [
                        'QREAL' => null,
                        'RISKDATA' => $riskDataMap[$code] ?? null,
                        'FLOWDATA' => $flowDataObj,
                        'SMIDATA' => $smiDataObj,
                    ];
                    @file_put_contents($tickerDataDir . "/{$code}.json", json_encode($tickerPayload, JSON_UNESCAPED_SLASHES));
                    unset($recentPricesMap[$code], $flowDataObj, $smiDataObj);
                }
                continue;
            }

            $labels = [];
            $periods = [];
            $rev = [];
            $gp = [];
            $op = [];
            $ebitda = [];
            $ebt = [];
            $ni = [];
            $po = [];
            $as = [];
            $cash = [];
            $rec = [];
            $inv = [];
            $currAssets = [];
            $nonCurrAssets = [];
            $lb = [];
            $selling_expenses = [];
            $general_admin_expenses = [];
            $interest_expense = [];
            $depreciation = [];
            $rev_segments = [];
            $shortTermLiab = [];
            $longTermLiab = [];
            $debt = [];
            $eq = [];
            $cfo = [];
            $cfi = [];
            $cff = [];
            $capex = [];
            $fcf = [];
            $epsArr = [];
            $bvpsArr = [];
            $npmArr = [];
            $roeArr = [];
            $roaArr = [];
            $shArr = [];
            $divArr = [];
            $payoutArr = [];
            $yieldArr = [];
            $perArr = [];
            $pbvArr = [];
            $derArr = [];
            // Hitung perkiraan lembar saham & Book Value presisi untuk acuan skala finansial emiten
            $shares = $latestSharesMap[$code] ?? null;
            if (!$shares) {
                foreach ($allFinancials->reverse() as $fCheck) {
                    if (isset($fCheck->shares_outstanding) && (float)$fCheck->shares_outstanding > 0) {
                        $shares = (float)$fCheck->shares_outstanding;
                        break;
                    }
                }
            }
            if (!$shares && isset($stock->listed_shares) && (float)$stock->listed_shares > 0) {
                $shares = (float)$stock->listed_shares;
            }
            $stockBv = isset($stock->book_value) && (float)$stock->book_value > 0 ? (float)$stock->book_value : 0;
            $targetEquity = ($stockBv > 0 && $shares > 0) ? ($stockBv * $shares) : 0;

            $getUsdRate = function ($year = null) {
                $y = (int)$year;
                if ($y >= 2025) return 16000.0;
                if ($y === 2024) return 15800.0;
                if ($y === 2023) return 15400.0;
                if ($y === 2022) return 15000.0;
                if ($y === 2021) return 14300.0;
                return 16000.0;
            };

            $toB = function ($val, $curr = 'IDR', $year = null, $unit = null, $record = null) use ($getUsdRate, $shares, $stockBv, $targetEquity, $code, $latestPriceMap, $stock) {
                if ($val === null) return null;
                $f = (float)$val;
                $abs = abs($f);
                if ($abs == 0) return 0.0;

                $unitLower = strtolower(trim((string)$unit));
                $isUsd = str_contains(strtolower((string)$curr), 'usd') || str_contains(strtolower((string)$curr), 'dollar');

                // --- 1. Multiplier Eksplisit jika unit sudah tertera ---
                $multiplier = null; 
                if (str_contains($unitLower, 'billion') || str_contains($unitLower, 'miliar') || $unitLower === 'b') {
                    $multiplier = 1e9;
                } elseif (str_contains($unitLower, 'million') || str_contains($unitLower, 'juta') || $unitLower === 'm') {
                    $multiplier = 1e6;
                } elseif (str_contains($unitLower, 'thousand') || str_contains($unitLower, 'ribu') || $unitLower === 'k') {
                    $multiplier = 1e3;
                }

                if ($isUsd) {
                    $rate = (isset($record->exchange_rate) && (float)$record->exchange_rate > 0) 
                            ? (float)$record->exchange_rate 
                            : $getUsdRate($year);
                    
                    $usdFull = 0;
                    if ($multiplier !== null) {
                        $usdFull = $f * $multiplier;
                    } else {
                        if ($abs >= 1e6) {
                            $usdFull = $f;
                        } elseif ($abs >= 50) {
                            $usdFull = $f * 1e3;
                        } else {
                            $usdFull = $f * 1e6;
                        }
                    }
                    $idrFull = $usdFull * $rate;
                    return round($idrFull / 1e9, 2);
                }

                // --- 2. Mata Uang IDR ---
                if ($multiplier !== null) {
                    $idrFull = $f * $multiplier;
                    return round($idrFull / 1e9, 2);
                }

                // Hitung target equity / Market Cap untuk acuan skala presisi
                $latestPx = $latestPriceMap[$code] ?? (float)($stock->price ?? 0);
                $recBv = isset($record->bvps) && (float)$record->bvps > 0 ? (float)$record->bvps : $stockBv;
                $recShares = isset($record->shares_outstanding) && (float)$record->shares_outstanding > 0 ? (float)$record->shares_outstanding : $shares;
                $recTargetEq = ($recBv > 0 && $recShares > 0) ? ($recBv * $recShares) : $targetEquity;
                $mcapFull = ($latestPx > 0 && $recShares > 0) ? ($latestPx * $recShares) : 0;

                // Tentukan reference scale value dari total_equity, total_assets, atau revenue
                $refEq = 0;
                if ($record) {
                    if (isset($record->total_equity) && abs((float)$record->total_equity) > 0) {
                        $refEq = abs((float)$record->total_equity);
                    } elseif (isset($record->total_assets) && abs((float)$record->total_assets) > 0) {
                        $refEq = abs((float)$record->total_assets);
                    } elseif (isset($record->revenue) && abs((float)$record->revenue) > 0) {
                        $refEq = abs((float)$record->revenue);
                    }
                }
                if ($refEq == 0) $refEq = $abs;

                // 1. Jika target equity spesifik (BVPS * Shares) tersedia, gunakan perbandingan rasio
                if ($recTargetEq > 0 && $refEq > 0) {
                    $r = $refEq / $recTargetEq;
                    if ($r >= 0.05) {
                        return round($f / 1e9, 2); // Full IDR
                    } elseif ($r >= 5e-5) {
                        return round($f / 1e6, 2); // Ribuan IDR
                    } elseif ($r >= 5e-8) {
                        return round($f / 1e3, 2); // Jutaan IDR
                    } else {
                        return round($f, 2); // Miliaran IDR
                    }
                }

                // 2. Heuristik bertingkat berpatokan pada Market Cap
                $r = ($mcapFull > 0) ? ($refEq / $mcapFull) : 0;
                if ($refEq >= 1e9) {
                    if ($r >= 1e-4 || $refEq >= 1e11) {
                        return round($f / 1e9, 2); // Full IDR (>= 1 Miliar Rupiah)
                    }
                    return round($f / 1e6, 2); // Ribuan IDR
                } elseif ($refEq >= 1e6) {
                    if ($r >= 1e-5) {
                        return round($f / 1e6, 2); // Ribuan IDR
                    }
                    return round($f / 1e3, 2); // Jutaan IDR
                } elseif ($refEq >= 1e3) {
                    if ($r >= 1e-5) {
                        return round($f / 1e3, 2); // Jutaan IDR
                    } elseif ($r >= 1e-8) {
                        return round($f / 1e3, 2); // Jutaan IDR
                    }
                    return round($f, 2); // Miliaran IDR
                }
                return round($f, 2); // Miliaran IDR (< 1e3)
            };

            // 1. Pre-convert all quarterly & annual items into normalized IDR Miliar
            $allFinFields = [
                'revenue', 'gross_profit', 'operating_profit', 'ebitda', 'profit_before_tax',
                'net_profit', 'net_profit_parent', 'total_assets', 'cash_and_equivalents',
                'receivables', 'inventory', 'current_assets', 'non_current_assets',
                'total_liabilities', 'short_term_liabilities', 'long_term_liabilities',
                'interest_bearing_debt', 'total_equity', 'operating_cash_flow',
                'investing_cash_flow', 'financing_cash_flow', 'capex', 'free_cash_flow',
                'selling_expenses', 'general_admin_expenses', 'interest_expense', 'depreciation'
            ];

            $allFinConverted = [];
            foreach ($allFinancials as $fItem) {
                $cRec = clone $fItem;
                $cCurr = $fItem->currency ?? 'IDR';
                $cUnit = $fItem->unit ?? 'full';
                foreach ($allFinFields as $fld) {
                    if (isset($fItem->$fld) && $fItem->$fld !== null) {
                        $cRec->$fld = $toB($fItem->$fld, $cCurr, $fItem->year, $cUnit, $fItem);
                    }
                }
                // Fallback & adjustment for Financial / Multifinance / Bank companies where revenue is 0/null or less than operating/net profit
                $opVal = isset($cRec->operating_profit) ? (float)$cRec->operating_profit : null;
                $niVal = isset($cRec->net_profit) ? (float)$cRec->net_profit : null;
                $revVal = isset($cRec->revenue) ? (float)$cRec->revenue : null;
                if ($opVal !== null && $opVal > 0) {
                    if ($revVal === null || $revVal <= 0) {
                        $cRec->revenue = $opVal;
                    } elseif ($revVal < $opVal || ($niVal !== null && $revVal < $niVal)) {
                        $cRec->revenue = round($opVal + $revVal, 2);
                    }
                }
                $allFinConverted[] = $cRec;
            }

            $getQuarterNum = function ($rec) {
                $qStr = strtoupper(trim((string)($rec->quarter ?? $rec->period ?? '')));
                if (str_contains($qStr, 'Q1') || str_contains($qStr, '-03-')) return 1;
                if (str_contains($qStr, 'Q2') || str_contains($qStr, '-06-')) return 2;
                if (str_contains($qStr, 'Q3') || str_contains($qStr, '-09-')) return 3;
                if (str_contains($qStr, 'Q4') || str_contains($qStr, '-12-') || str_contains($qStr, 'FY')) return 4;
                return 1;
            };

            $qByYear = [];
            foreach ($allFinConverted as $fItem) {
                $qNum = $getQuarterNum($fItem);
                $qByYear[$fItem->year][$qNum] = $fItem;
            }

            $annByYear = [];
            $annForCode = $annualItemsForCode;
            foreach ($annForCode as $aItem) {
                $aRec = clone $aItem;
                $aCurr = $aItem->currency ?? 'IDR';
                $aUnit = $aItem->unit ?? 'full';
                foreach ($allFinFields as $fld) {
                    if (isset($aItem->$fld) && $aItem->$fld !== null) {
                        $aRec->$fld = $toB($aItem->$fld, $aCurr, $aItem->year, $aUnit, $aItem);
                    }
                }
                $opAnn = isset($aRec->operating_profit) ? (float)$aRec->operating_profit : null;
                $niAnn = isset($aRec->net_profit) ? (float)$aRec->net_profit : null;
                $revAnn = isset($aRec->revenue) ? (float)$aRec->revenue : null;
                if ($opAnn !== null && $opAnn > 0) {
                    if ($revAnn === null || $revAnn <= 0) {
                        $aRec->revenue = $opAnn;
                    } elseif ($revAnn < $opAnn || ($niAnn !== null && $revAnn < $niAnn)) {
                        $aRec->revenue = round($opAnn + $revAnn, 2);
                    }
                }
                $annByYear[$aItem->year] = $aRec;
            }

            $flowFieldsToUnaccumulate = [
                'revenue', 'gross_profit', 'operating_profit', 'ebitda', 'profit_before_tax',
                'net_profit', 'net_profit_parent', 'selling_expenses', 'general_admin_expenses',
                'interest_expense', 'depreciation', 'operating_cash_flow', 'investing_cash_flow',
                'financing_cash_flow', 'capex', 'free_cash_flow'
            ];

            // Pre-compute standalone values for each year and quarter
            $standaloneMap = [];
            foreach ($qByYear as $year => $qDict) {
                $annRec = $annByYear[$year] ?? null;

                foreach ($flowFieldsToUnaccumulate as $fld) {
                    $v1Raw = isset($qDict[1]->$fld) && $qDict[1]->$fld !== null ? (float)$qDict[1]->$fld : null;
                    $v2Raw = isset($qDict[2]->$fld) && $qDict[2]->$fld !== null ? (float)$qDict[2]->$fld : null;
                    $v3Raw = isset($qDict[3]->$fld) && $qDict[3]->$fld !== null ? (float)$qDict[3]->$fld : null;
                    $v4Raw = isset($qDict[4]->$fld) && $qDict[4]->$fld !== null ? (float)$qDict[4]->$fld : null;
                    $annVal = isset($annRec->$fld) && $annRec->$fld !== null ? (float)$annRec->$fld : null;

                    // Data di emiten_financials bersifat kumulatif, kita konversi menjadi discrete per-kuartal
                    $s1 = $v1Raw;
                    if ($fld === 'revenue' && $s1 !== null && $s1 < 0) {
                        $s1 = 0;
                    }
                    if ($s1 !== null) {
                        $standaloneMap[$year][1][$fld] = round($s1, 2);
                    }

                    $s2 = null;
                    if ($v2Raw !== null && $v1Raw !== null) {
                        $s2 = $v2Raw - $v1Raw; // Q2_discrete = Q2_cum - Q1
                    }
                    if ($fld === 'revenue' && $s2 !== null && $s2 < 0) {
                        $s2 = 0;
                    }
                    if ($s2 !== null) {
                        $standaloneMap[$year][2][$fld] = round($s2, 2);
                    }

                    $s3 = null;
                    if ($v3Raw !== null && $v2Raw !== null) {
                        $s3 = $v3Raw - $v2Raw; // Q3_discrete = Q3_cum - Q2_cum
                    }
                    if ($fld === 'revenue' && $s3 !== null && $s3 < 0) {
                        $s3 = 0;
                    }
                    if ($s3 !== null) {
                        $standaloneMap[$year][3][$fld] = round($s3, 2);
                    }

                    // Q4 Standalone: Jika Q4 ada, Q4 = Q4_cum - Q3_cum; jika tidak ada tapi FY ada, Q4 = FY - Q3_cum
                    $s4 = null;
                    if ($v4Raw !== null && $v3Raw !== null) {
                        $s4 = $v4Raw - $v3Raw;
                    } elseif ($annVal !== null && $v3Raw !== null) {
                        $s4 = $annVal - $v3Raw;
                    } elseif ($annVal !== null && $s1 !== null && $s2 !== null && $s3 !== null) {
                        $s4 = $annVal - ($s1 + $s2 + $s3);
                    }
                    if ($fld === 'revenue' && $s4 !== null && $s4 < 0) {
                        $s4 = 0;
                    }
                    if ($s4 !== null) {
                        $standaloneMap[$year][4][$fld] = round($s4, 2);
                    }
                }
            }

            $getStandaloneVal = function ($fItem, $field) use ($standaloneMap, $flowFieldsToUnaccumulate, $getQuarterNum) {
                $currVal = isset($fItem->$field) && $fItem->$field !== null ? (float)$fItem->$field : null;
                if ($currVal === null) return null;

                if (!in_array($field, $flowFieldsToUnaccumulate)) {
                    return $currVal;
                }

                $qNum = $getQuarterNum($fItem);
                $year = $fItem->year;

                if (isset($standaloneMap[$year][$qNum][$field])) {
                    $val = $standaloneMap[$year][$qNum][$field];
                    if ($field === 'revenue' && $val < 0) return 0;
                    return $val;
                }

                // Untuk Q1, YTD adalah discrete Q1
                if ($qNum === 1) {
                    if ($field === 'revenue' && $currVal < 0) return 0;
                    return $currVal;
                }

                // Untuk Q2, Q3, Q4: jika unaccumulated tidak bisa dihitung karena kuartal sebelumnya bolong,
                // kembalikan null (DILARANG mengembalikan angka kumulatif YTD sebagai angka diskrit kuartalan)
                return null;
            };

            foreach ($allFinConverted as $f) {
                $yShort = substr((string)$f->year, -2);
                $qStr = $f->quarter ?: 'Q1';
                $labels[] = "{$yShort} {$qStr}";

                $m = '03';
                if ($qStr === 'Q2') $m = '06';
                elseif ($qStr === 'Q3') $m = '09';
                elseif ($qStr === 'Q4') $m = '12';
                $lastDay = ($m === '03' || $m === '12') ? '31' : '30';
                $periods[] = "{$f->year}-{$m}-{$lastDay}";

                $revVal = $getStandaloneVal($f, 'revenue');
                if ($revVal !== null && $revVal < 0) $revVal = 0;

                $gpVal = $getStandaloneVal($f, 'gross_profit');
                $opVal = $getStandaloneVal($f, 'operating_profit');
                $niVal = $getStandaloneVal($f, 'net_profit');
                $ebtValRaw = $getStandaloneVal($f, 'profit_before_tax');

                // Fallback for operating_profit if missing: Gross Profit - Selling & Admin Expenses
                $sellEx = abs((float)($getStandaloneVal($f, 'selling_expenses') ?? 0));
                $gaEx = abs((float)($getStandaloneVal($f, 'general_admin_expenses') ?? 0));
                if ($opVal === null && $gpVal !== null && ($sellEx > 0 || $gaEx > 0)) {
                    $opVal = round($gpVal - $sellEx - $gaEx, 2);
                }

                $ebtVal = $ebtValRaw !== null ? $ebtValRaw : ($opVal !== null ? $opVal : $niVal);
                $interestExpense = abs((float)($getStandaloneVal($f, 'interest_expense') ?? 0));
                $depreciationVal = abs((float)($getStandaloneVal($f, 'depreciation') ?? 0));

                // Fallback / Adjustment: Jika depresiasi kuartalan 0/parsial, gunakan depresiasi Laporan Tahunan (Annual) jika lebih lengkap (termasuk PSAK 73)
                if (isset($annByYear[$f->year])) {
                    $annRec = $annByYear[$f->year];
                    $annDepr = isset($annRec->depreciation) ? abs((float)$annRec->depreciation) : 0;
                    if ($annDepr == 0 && isset($annRec->ebitda) && isset($annRec->operating_profit) && (float)$annRec->ebitda > (float)$annRec->operating_profit) {
                        $annDepr = (float)$annRec->ebitda - (float)$annRec->operating_profit;
                    }
                    if ($annDepr > 0 && ($depreciationVal == 0 || round($annDepr / 4, 2) > $depreciationVal)) {
                        $depreciationVal = round($annDepr / 4, 2);
                    }
                }
                if (isset($annByYear[$f->year - 1])) {
                    $annRec = $annByYear[$f->year - 1];
                    $annDepr = isset($annRec->depreciation) ? abs((float)$annRec->depreciation) : 0;
                    if ($annDepr == 0 && isset($annRec->ebitda) && isset($annRec->operating_profit) && (float)$annRec->ebitda > (float)$annRec->operating_profit) {
                        $annDepr = (float)$annRec->ebitda - (float)$annRec->operating_profit;
                    }
                    if ($annDepr > 0 && ($depreciationVal == 0 || round($annDepr / 4, 2) > $depreciationVal)) {
                        $depreciationVal = round($annDepr / 4, 2);
                    }
                }

                $baseForEbitda = ($opVal !== null && $opVal != 0) 
                    ? $opVal 
                    : (($ebtVal !== null && $ebtVal != 0) ? ($ebtVal + $interestExpense) : ($niVal ?? 0));

                $ebitdaValStored = $getStandaloneVal($f, 'ebitda');
                $ebitdaValCalculated = round($baseForEbitda + $depreciationVal, 2);

                $ebitdaVal = max($ebitdaValCalculated, $ebitdaValStored ?? 0);
                if ($ebitdaVal <= 0) {
                    $ebitdaVal = $niVal ?? 0;
                }
                $poValRaw = $getStandaloneVal($f, 'net_profit_parent');
                $poVal = $poValRaw !== null ? $poValRaw : $niVal;

                $asVal = $f->total_assets !== null ? (float)$f->total_assets : null;
                $cashVal = $f->cash_and_equivalents !== null ? (float)$f->cash_and_equivalents : null;
                $invVal = $f->inventory !== null ? (float)$f->inventory : null;
                $lbVal = $f->total_liabilities !== null ? (float)$f->total_liabilities : null;
                $debtVal = $f->interest_bearing_debt !== null ? (float)$f->interest_bearing_debt : null;
                $eqVal = $f->total_equity !== null ? (float)$f->total_equity : null;

                // Balance Sheet Equation Check: Asset = Liabilities + Equity
                if (($asVal === null || $asVal <= 0) && ($lbVal !== null && $lbVal > 0) && ($eqVal !== null && $eqVal > 0)) {
                    $asVal = round($lbVal + $eqVal, 2);
                }

                $rev[] = $revVal;
                $gp[] = $gpVal;
                $op[] = $opVal;
                $ebitda[] = $ebitdaVal;
                $ebt[] = $ebtVal;
                $ni[] = $niVal;
                $po[] = $poVal;

                $as[] = $asVal;
                $cash[] = $cashVal;
                $selling_expenses[] = $getStandaloneVal($f, 'selling_expenses');
                $general_admin_expenses[] = $getStandaloneVal($f, 'general_admin_expenses');
                $interest_expense[] = $getStandaloneVal($f, 'interest_expense');
                $currDeprPush = ($ebitdaVal !== null && $opVal !== null && $ebitdaVal > $opVal) 
                    ? round($ebitdaVal - $opVal, 2) 
                    : ($depreciationVal > 0 ? $depreciationVal : $getStandaloneVal($f, 'depreciation'));
                $depreciation[] = $currDeprPush;
                $rev_segments[] = isset($f->rev_segments) ? (is_string($f->rev_segments) ? json_decode($f->rev_segments, true) : $f->rev_segments) : null;
                $rec[] = $f->receivables !== null ? (float)$f->receivables : null;
                $inv[] = $invVal;
                $currAssets[] = $f->current_assets !== null ? (float)$f->current_assets : null;
                $nonCurrAssets[] = $f->non_current_assets !== null ? (float)$f->non_current_assets : null;
                $lb[] = $lbVal;
                $shortTermLiab[] = $f->short_term_liabilities !== null ? (float)$f->short_term_liabilities : null;
                $longTermLiab[] = $f->long_term_liabilities !== null ? (float)$f->long_term_liabilities : null;
                $debt[] = $debtVal;
                $eq[] = $eqVal;

                $cfoVal = $getStandaloneVal($f, 'operating_cash_flow');
                $cfiVal = $getStandaloneVal($f, 'investing_cash_flow');
                $cffVal = $getStandaloneVal($f, 'financing_cash_flow');
                $capexVal = $getStandaloneVal($f, 'capex');
                $fcfValRaw = $getStandaloneVal($f, 'free_cash_flow');

                $cfo[] = $cfoVal;
                $cfi[] = $cfiVal;
                $cff[] = $cffVal;
                $capex[] = $capexVal;

                $fcfCalculated = ($fcfValRaw !== null)
                    ? $fcfValRaw
                    : (($cfoVal !== null && $cfiVal !== null)
                        ? ($cfoVal + $cfiVal)
                        : null);
                $fcf[] = $fcfCalculated;

                $divArr[] = $f->dividend_per_share !== null ? (float)$f->dividend_per_share : null;
                $payoutArr[] = $f->payout_ratio !== null ? (float)$f->payout_ratio : null;
                $yieldArr[] = $f->dividend_yield !== null ? (float)$f->dividend_yield : null;
                $rawShares = ($shares && (float)$shares > 0) ? (float)$shares : ($f->shares_outstanding ? (float)$f->shares_outstanding : null);
                if ($rawShares && $rawShares < 1000) {
                    $rawShares = $rawShares * 1e9;
                } elseif ($rawShares && $rawShares < 1000000) {
                    $rawShares = $rawShares * 1e6;
                }
                $shArr[] = $rawShares;

                // Hitung Laba TTM (Laba Bersih Entitas Induk 4 Kuartal Terakhir)
                $ttmPo = null;
                $poCount = count($po);
                if ($poCount >= 4) {
                    $p1 = $po[$poCount - 1];
                    $p2 = $po[$poCount - 2];
                    $p3 = $po[$poCount - 3];
                    $p4 = $po[$poCount - 4];
                    if ($p1 !== null && $p2 !== null && $p3 !== null && $p4 !== null) {
                        $ttmPo = $p1 + $p2 + $p3 + $p4;
                    }
                }

                // Gap-resilient TTM fallback: TTM(y, q) = FY(y-1) + YTD(y, q) - YTD(y-1, q)
                if ($ttmPo === null) {
                    $yCurr = (int)$f->year;
                    $qCurr = $getQuarterNum($f);
                    $ytdCurr = isset($qByYear[$yCurr][$qCurr]->net_profit_parent) && $qByYear[$yCurr][$qCurr]->net_profit_parent !== null
                        ? (float)$qByYear[$yCurr][$qCurr]->net_profit_parent
                        : (isset($qByYear[$yCurr][$qCurr]->net_profit) ? (float)$qByYear[$yCurr][$qCurr]->net_profit : null);
                        
                    $ytdPrevQ = isset($qByYear[$yCurr - 1][$qCurr]->net_profit_parent) && $qByYear[$yCurr - 1][$qCurr]->net_profit_parent !== null
                        ? (float)$qByYear[$yCurr - 1][$qCurr]->net_profit_parent
                        : (isset($qByYear[$yCurr - 1][$qCurr]->net_profit) ? (float)$qByYear[$yCurr - 1][$qCurr]->net_profit : null);
                        
                    $fyPrev = isset($qByYear[$yCurr - 1][4]->net_profit_parent) && $qByYear[$yCurr - 1][4]->net_profit_parent !== null
                        ? (float)$qByYear[$yCurr - 1][4]->net_profit_parent
                        : (isset($annByYear[$yCurr - 1]->net_profit_parent) ? (float)$annByYear[$yCurr - 1]->net_profit_parent : (isset($qByYear[$yCurr - 1][4]->net_profit) ? (float)$qByYear[$yCurr - 1][4]->net_profit : null));

                    if ($ytdCurr !== null && $ytdPrevQ !== null && $fyPrev !== null) {
                        $ttmPo = round($fyPrev + $ytdCurr - $ytdPrevQ, 2);
                    } elseif ($ytdCurr !== null) {
                        if ($qCurr === 3) {
                            $ttmPo = ($fyPrev !== null && $fyPrev > 0) ? round($ytdCurr + ($fyPrev * 0.25), 2) : round($ytdCurr * (4 / 3), 2);
                        } elseif ($qCurr === 2) {
                            $ttmPo = ($fyPrev !== null && $fyPrev > 0) ? round($ytdCurr + ($fyPrev * 0.50), 2) : round($ytdCurr * 2, 2);
                        } elseif ($qCurr === 1) {
                            $ttmPo = ($fyPrev !== null && $fyPrev > 0) ? round($ytdCurr + ($fyPrev * 0.75), 2) : round($ytdCurr * 4, 2);
                        }
                    }
                }

                // Kalkulasi EPS mutlak menggunakan Laba TTM / Lembar Saham
                $epsVal = null;
                if ($ttmPo !== null && $rawShares > 0) {
                    $epsVal = round(($ttmPo * 1e9) / $rawShares, 2);
                }
                if ($epsVal === null && isset($f->eps) && $f->eps !== null) {
                    $epsVal = (float)$f->eps;
                }

                $bvpsVal = $f->bvps !== null ? (float)$f->bvps : null;
                if ($bvpsVal === null && $rawShares > 0 && $eqVal > 0) {
                    $bvpsVal = round(($eqVal * 1e9) / $rawShares, 2);
                }
                if ($bvpsVal === null && $stock->book_value > 0) {
                    $bvpsVal = (float)$stock->book_value;
                }

                $epsArr[] = $epsVal;
                $bvpsArr[] = $bvpsVal;

                // Hitung Rasio Finansial Kuartalan
                $npmArr[] = ($revVal && $revVal > 0 && $niVal !== null) ? round(($niVal / $revVal) * 100, 2) : null;
                $roeArr[] = ($eqVal && $eqVal > 0 && $niVal !== null) ? round(($niVal / $eqVal) * 100, 2) : null;
                $roaArr[] = ($asVal && $asVal > 0 && $niVal !== null) ? round(($niVal / $asVal) * 100, 2) : null;
                $derArr[] = ($eqVal && $eqVal > 0 && $lbVal !== null) ? round($lbVal / $eqVal, 3) : null;

                $qDate = end($periods) ?: null;
                $quarterPrice = null;
                if ($qDate && isset($riskDataMap[$code]) && !empty($riskDataMap[$code]['dates'])) {
                    $rDates = $riskDataMap[$code]['dates'];
                    $rCloses = $riskDataMap[$code]['close'];
                    for ($dIdx = count($rDates) - 1; $dIdx >= 0; $dIdx--) {
                        if ($rDates[$dIdx] <= $qDate && isset($rCloses[$dIdx]) && $rCloses[$dIdx] > 0) {
                            $quarterPrice = (float)$rCloses[$dIdx];
                            break;
                        }
                    }
                }
                if (!$quarterPrice) {
                    $latestPrice = $latestPriceMap[$code] ?? null;
                    $quarterPrice = (isset($f->price) && $f->price) ? (float)$f->price : ($latestPrice ?? null);
                }

                $perVal = ($quarterPrice && $epsVal && $epsVal > 0) ? round($quarterPrice / $epsVal, 2) : null;
                $pbvVal = ($quarterPrice && $bvpsVal && $bvpsVal > 0) ? round($quarterPrice / $bvpsVal, 2) : null;

                $perArr[] = $perVal;
                $pbvArr[] = $pbvVal;
                $pxArr[] = $quarterPrice;
            }

            // Rekonsiliasi & Imputasi Otomatis Kuartal dari Laporan Tahunan Audited jika ada kuartal kosong

            $interpolateNulls = function (&$arr) {
                // Principle P1: No Data Fabrication (null jika tidak ada, bukan 0/forward-fill)
                // Kept as no-op to ensure missing financial data remains null.
                return;
            };

            $yearIndices = [];
            foreach ($periods as $idx => $pDate) {
                $y = (int)substr($pDate, 0, 4);
                if (!isset($yearIndices[$y])) $yearIndices[$y] = [];
                $yearIndices[$y][] = $idx;
            }

            foreach ($yearIndices as $y => $indices) {
                $annRec = $annualItemsForCode->firstWhere('year', $y);
                if ($annRec) {
                    $annCurr = $annRec->currency ?? 'IDR';

                    // Rekonsiliasi Item Kumulatif (Income Statement & Cash Flow)
                    $recFlows = [
                        'revenue' => &$rev,
                        'gross_profit' => &$gp,
                        'operating_profit' => &$op,
                        'ebitda' => &$ebitda,
                        'profit_before_tax' => &$ebt,
                        'net_profit' => &$ni,
                        'net_profit_parent' => &$po,
                        'operating_cash_flow' => &$cfo,
                        'investing_cash_flow' => &$cfi,
                        'financing_cash_flow' => &$cff,
                        'capex' => &$capex,
                        'free_cash_flow' => &$fcf,
                    ];

                    foreach ($recFlows as $annField => &$targetArr) {
                        $annVal = $toB($annRec->$annField, $annCurr, $y, $annRec->unit ?? null, $annRec);
                        if ($annVal !== null && $annVal != 0) {
                            $knownSum = 0;
                            $nullIdxs = [];
                            foreach ($indices as $iIdx) {
                                if ($targetArr[$iIdx] !== null) {
                                    $knownSum += $targetArr[$iIdx];
                                } else {
                                    $nullIdxs[] = $iIdx;
                                }
                            }
                            if (count($nullIdxs) > 0) {
                                $rem = $annVal - $knownSum;
                                $perNullVal = round($rem / count($nullIdxs), 2);
                                if ($annField === 'revenue' && $perNullVal < 0) {
                                    $perNullVal = max(0, round($annVal / 4, 2));
                                }
                                foreach ($nullIdxs as $nIdx) {
                                    $targetArr[$nIdx] = $perNullVal;
                                }
                            }
                        }
                    }

                    // Rekonsiliasi Item Titik Waktu (Balance Sheet Snapshot)
                    $recSnapshots = [
                        'total_assets' => &$as,
                        'cash_and_equivalents' => &$cash,
                        'inventory' => &$inv,
                        'total_liabilities' => &$lb,
                        'interest_bearing_debt' => &$debt,
                        'total_equity' => &$eq,
                    ];

                    foreach ($recSnapshots as $annField => &$targetArr) {
                        $annVal = $toB($annRec->$annField, $annCurr, $y, $annRec->unit ?? null, $annRec);
                        if ($annVal !== null && $annVal != 0) {
                            foreach ($indices as $iIdx) {
                                if ($targetArr[$iIdx] === null) {
                                    $targetArr[$iIdx] = $annVal;
                                }
                            }
                        }
                    }
                }
            }

            // Interpolasi celah sisa agar seluruh kuartal terisi penuh
            $interpolateNulls($rev);
            $interpolateNulls($gp);
            $interpolateNulls($op);
            $interpolateNulls($ebitda);
            $interpolateNulls($ebt);
            $interpolateNulls($ni);
            $interpolateNulls($po);
            $interpolateNulls($as);
            $interpolateNulls($cash);
            $interpolateNulls($inv);
            $interpolateNulls($lb);
            $interpolateNulls($debt);
            $interpolateNulls($eq);
            $interpolateNulls($cfo);
            $interpolateNulls($cfi);
            $interpolateNulls($cff);
            $interpolateNulls($capex);
            $interpolateNulls($fcf);
            $interpolateNulls($epsArr);
            $interpolateNulls($bvpsArr);

            // Post-process Sanity Check: Revenue tidak boleh minus & Balance Sheet Equation Aset = Liabilitas + Ekuitas
            $finLen = count($rev);
            for ($i = 0; $i < $finLen; $i++) {
                if ($rev[$i] !== null && $rev[$i] < 0) {
                    $rev[$i] = 0;
                }
                if (($as[$i] === null || $as[$i] <= 0) && isset($lb[$i], $eq[$i]) && $lb[$i] > 0 && $eq[$i] > 0) {
                    $as[$i] = round($lb[$i] + $eq[$i], 2);
                }
                if (($lb[$i] === null || $lb[$i] <= 0) && isset($as[$i], $eq[$i]) && $as[$i] > 0 && $eq[$i] > 0 && $as[$i] > $eq[$i]) {
                    $lb[$i] = round($as[$i] - $eq[$i], 2);
                }
                if (($eq[$i] === null || $eq[$i] <= 0) && isset($as[$i], $lb[$i]) && $as[$i] > 0 && $lb[$i] > 0 && $as[$i] > $lb[$i]) {
                    $eq[$i] = round($as[$i] - $lb[$i], 2);
                }
            }

            // Post-process Normalization: Jika kuartal tertentu memiliki depresiasi parsial (misal missing PSAK 73 sewa gerai),
            // sesuaikan depresiasi dan EBITDA dengan nilai depresiasi puncak kuartalan tahun tersebut/tahun terdekat/global.
            $maxDeprByYear = [];
            for ($i = 0; $i < $finLen; $i++) {
                $y = isset($labels[$i]) ? (int)substr($labels[$i], 0, 2) : 0;
                $d = abs((float)($depreciation[$i] ?? 0));
                if ($d > 0) {
                    if (!isset($maxDeprByYear[$y]) || $d > $maxDeprByYear[$y]) {
                        $maxDeprByYear[$y] = $d;
                    }
                }
            }

            $globalPeakDepr = !empty($maxDeprByYear) ? max($maxDeprByYear) : 0;

            for ($i = 0; $i < $finLen; $i++) {
                $y = isset($labels[$i]) ? (int)substr($labels[$i], 0, 2) : 0;
                $maxD = $maxDeprByYear[$y] ?? ($maxDeprByYear[$y - 1] ?? ($maxDeprByYear[$y + 1] ?? 0));
                if ($globalPeakDepr > 0 && ($maxD == 0 || $maxD < $globalPeakDepr * 0.75)) {
                    $maxD = $globalPeakDepr;
                }
                $currD = abs((float)($depreciation[$i] ?? 0));
                if ($maxD > 0 && ($currD == 0 || $currD < $maxD * 0.85) && isset($op[$i]) && $op[$i] !== null) {
                    $depreciation[$i] = $maxD;
                    $ebitda[$i] = round($op[$i] + $maxD, 2);
                }
            }

            // Hitung TTM (Trailing Twelve Months) untuk Revenue, Net Profit, GP, EBITDA & NPM dari seluruh riwayat kuartal
            $revTTM = [];
            $niTTM = [];
            $gpTTM = [];
            $ebitdaTTM = [];
            $npmTTM = [];
            $cfoTTM = [];
            $cfiTTM = [];
            $cffTTM = [];
            $fcfTTM = [];

            $calcTTMField = function ($fld, $k) use ($allFinConverted, $qByYear, $annByYear, $getQuarterNum, $standaloneMap) {
                $fItem = $allFinConverted[$k];
                $year = $fItem->year;
                $qNum = $getQuarterNum($fItem);

                // 1. Cek formula Gap-Resilient: TTM(y, q) = FY(y-1) + YTD(y, q) - YTD(y-1, q)
                $ytdCurr = isset($qByYear[$year][$qNum]->$fld) && $qByYear[$year][$qNum]->$fld !== null ? (float)$qByYear[$year][$qNum]->$fld : null;
                $ytdPrev = isset($qByYear[$year - 1][$qNum]->$fld) && $qByYear[$year - 1][$qNum]->$fld !== null ? (float)$qByYear[$year - 1][$qNum]->$fld : null;
                $fyPrev = isset($annByYear[$year - 1]->$fld) && $annByYear[$year - 1]->$fld !== null 
                    ? (float)$annByYear[$year - 1]->$fld 
                    : (isset($qByYear[$year - 1][4]->$fld) && $qByYear[$year - 1][4]->$fld !== null ? (float)$qByYear[$year - 1][4]->$fld : null);

                if ($ytdCurr !== null && $ytdPrev !== null && $fyPrev !== null) {
                    return round($fyPrev + $ytdCurr - $ytdPrev, 2);
                }

                // 2. Cek formula penjumlahan 4 kuartal diskrit berurutan
                $sumDiscrete = 0;
                $has4Discrete = true;
                $checkYear = $year;
                $checkQ = $qNum;

                for ($step = 0; $step < 4; $step++) {
                    if (isset($standaloneMap[$checkYear][$checkQ][$fld]) && $standaloneMap[$checkYear][$checkQ][$fld] !== null) {
                        $sumDiscrete += $standaloneMap[$checkYear][$checkQ][$fld];
                    } else {
                        $has4Discrete = false;
                        break;
                    }
                    $checkQ--;
                    if ($checkQ < 1) {
                        $checkQ = 4;
                        $checkYear--;
                    }
                }

                if ($has4Discrete) {
                    return round($sumDiscrete, 2);
                }

                // 3. Jika data < 4 kuartal (misal emiten baru IPO di tahun pertama), annualize data yang ada
                if ($k < 3 && $ytdCurr !== null && $qNum > 0) {
                    return round(($ytdCurr / $qNum) * 4, 2);
                }

                return null;
            };

            $poTTM = [];
            for ($k = 0; $k < count($rev); $k++) {
                $rT = $calcTTMField('revenue', $k);
                $nT = $calcTTMField('net_profit', $k);
                $pT = $calcTTMField('net_profit_parent', $k);
                $gpT = $calcTTMField('gross_profit', $k);
                $ebT = $calcTTMField('ebitda', $k);
                $cfoT = $calcTTMField('operating_cash_flow', $k);
                $cfiT = $calcTTMField('investing_cash_flow', $k);
                $cffT = $calcTTMField('financing_cash_flow', $k);
                $fcfT = $calcTTMField('free_cash_flow', $k);

                $revTTM[]    = ($rT !== null && $rT > 0) ? $rT : null;
                $niTTM[]     = $nT;
                $poTTM[]     = $pT !== null ? $pT : $nT;
                $gpTTM[]     = $gpT;
                $ebitdaTTM[] = $ebT;
                $npmTTM[]    = ($rT !== null && $rT > 0 && $nT !== null) ? round(($nT / $rT) * 100, 2) : null;
                $cfoTTM[]    = $cfoT;
                $cfiTTM[]    = $cfiT;
                $cffTTM[]    = $cffT;
                $fcfTTM[]    = $fcfT;
            }

            if (!empty($targetTicker) && $code === $targetTicker) {
                $lastEbitda = end($ebitda);
                $lastEbitdaTTM = end($ebitdaTTM);
                $lastOp = end($op);
                $lastDepr = end($depreciation);
                $this->info("--> [{$code}] Discrete OP: {$lastOp} B, Depr: {$lastDepr} B | Discrete EBITDA: {$lastEbitda} B | EBITDA TTM: {$lastEbitdaTTM} B");
            }

            // Hitung Indikator Finansial TTM Dinamis (EPS TTM, ROE TTM, ROA TTM, PER TTM)
            for ($k = 0; $k < count($rev); $k++) {
                $netProfitTTM = $poTTM[$k] ?? ($niTTM[$k] ?? null);
                $shCount = $shArr[$k] ?? ($shares > 0 ? $shares : null);
                if (!$shCount && isset($eq[$k]) && $eq[$k] > 0 && isset($stock->book_value) && (float)$stock->book_value > 0) {
                    $shCount = round(($eq[$k] * 1e9) / (float)$stock->book_value);
                }
                if (!$shCount && $netProfitTTM !== null && $netProfitTTM != 0 && isset($stock->eps) && (float)$stock->eps > 0) {
                    $shCount = round((abs($netProfitTTM) * 1e9) / (float)$stock->eps);
                }

                $epsTTMVal = null;
                if ($shCount > 0 && $netProfitTTM !== null) {
                    $epsTTMVal = round(($netProfitTTM * 1e9) / $shCount, 2);
                    $epsArr[$k] = $epsTTMVal; // Replace EPS with EPS TTM so it's unified
                }
                $effectiveEps = $epsTTMVal !== null ? $epsTTMVal : ($epsArr[$k] ?? null);

                if (isset($eq[$k]) && $eq[$k] > 0 && $netProfitTTM !== null) {
                    $roeArr[$k] = round(($netProfitTTM / $eq[$k]) * 100, 2);
                }
                if (isset($as[$k]) && $as[$k] > 0 && $netProfitTTM !== null) {
                    $roaArr[$k] = round(($netProfitTTM / $as[$k]) * 100, 2);
                }
                // P/E Ratio WAJIB TTM (Harga / EPS TTM) sesuai standar Stockbit (mencegah pembengkakan PE)
                // Jika EPS TTM <= 0 atau Net Profit TTM <= 0, P/E adalah null (N/A)
                if (isset($pxArr[$k]) && $pxArr[$k] > 0 && $effectiveEps !== null && $effectiveEps > 0 && ($netProfitTTM === null || $netProfitTTM > 0)) {
                    $calcPer = round($pxArr[$k] / $effectiveEps, 2);
                    $perArr[$k] = ($calcPer <= 500) ? $calcPer : null;
                } else {
                    $perArr[$k] = null;
                }
                if (isset($pxArr[$k]) && $pxArr[$k] > 0 && $shCount > 0 && isset($eq[$k]) && $eq[$k] > 0) {
                    $pbvArr[$k] = round($pxArr[$k] / (($eq[$k] * 1e9) / $shCount), 2);
                }
            }

            // Hitung YoY growth presisi dari seluruh riwayat kuartal (mencegah grafik garis terputus)
            $calcYoYArray = function ($arr) {
                $n = count($arr);
                if ($n === 0) return [];
                $out = [];
                $firstIdx = -1;
                for ($i = 0; $i < $n; $i++) {
                    if ($arr[$i] !== null) { $firstIdx = $i; break; }
                }
                for ($i = 0; $i < $n; $i++) {
                    $v = $arr[$i];
                    if ($v === null) { $out[] = null; continue; }
                    $b = null;
                    if ($i >= 4 && isset($arr[$i - 4]) && $arr[$i - 4] !== null) {
                        $b = $arr[$i - 4];
                    } elseif ($firstIdx >= 0 && $i > $firstIdx && isset($arr[$firstIdx]) && $arr[$firstIdx] !== null) {
                        $b = $arr[$firstIdx];
                    } else {
                        $out[] = 0.0;
                        continue;
                    }
                    if ($b == 0) {
                        $out[] = $v > 0 ? 100.0 : ($v < 0 ? -100.0 : 0.0);
                    } else {
                        $g = (($v - $b) / abs($b)) * 100.0;
                        $out[] = round(min(2000.0, max(-2000.0, $g)), 2);
                    }
                }
                for ($i = 0; $i < count($out); $i++) {
                    if ($out[$i] === null) {
                        $prev = null;
                        for ($p = $i - 1; $p >= 0; $p = $p - 1) {
                            if ($out[$p] !== null) { $prev = $out[$p]; break; }
                        }
                        $next = null;
                        for ($nx = $i + 1; $nx < count($out); $nx = $nx + 1) {
                            if ($out[$nx] !== null) { $next = $out[$nx]; break; }
                        }
                        if ($prev !== null && $next !== null) {
                            $out[$i] = round(($prev + $next) / 2, 2);
                        } elseif ($prev !== null) {
                            $out[$i] = $prev;
                        } elseif ($next !== null) {
                            $out[$i] = $next;
                        } else {
                            $out[$i] = 0.0;
                        }
                    }
                }
                return $out;
            };

            $revYoY = $calcYoYArray($rev);
            $niYoY = $calcYoYArray($ni);
            $revTtmYoY = $calcYoYArray($revTTM);
            $niTtmYoY = $calcYoYArray($niTTM);

            // Ambil 8 kuartal terakhir untuk disajikan ke frontend
            $limit = 8;
            $sliceArr = function ($arr) use ($limit) {
                return array_slice($arr, -$limit);
            };

            // Process Annual Financials Data
            $annualItems = $annualItemsForCode->sortBy('year')->values();
            $annLabels = [];
            $annRev = [];
            $annGp = [];
            $annOp = [];
            $annEbt = [];
            $annNi = [];
            $annPo = [];
            $annAs = [];
            $annCash = [];
            $annLb = [];
            $annEq = [];
            $annCfo = [];
            $annCfi = [];
            $annCff = [];
            $annCapex = [];
            $annEps = [];
            $annBvps = [];
            $annNpm = [];
            foreach ($annualItems as $af) {
                $annCurr = $af->currency ?? 'IDR';
                $annLabels[] = "12M " . (string)$af->year;
                $afOpRaw = $af->operating_profit !== null ? (float)$af->operating_profit : null;
                $afNiRaw = $af->net_profit !== null ? (float)$af->net_profit : null;
                $afRevRaw = $af->revenue !== null ? (float)$af->revenue : null;
                $afRevVal = $afRevRaw;
                if ($afOpRaw !== null && $afOpRaw > 0) {
                    if ($afRevRaw === null || $afRevRaw <= 0) {
                        $afRevVal = $afOpRaw;
                    } elseif ($afRevRaw < $afOpRaw || ($afNiRaw !== null && $afRevRaw < $afNiRaw)) {
                        $afRevVal = $afOpRaw + $afRevRaw;
                    }
                }
                $annRev[] = $toB($afRevVal, $annCurr, $af->year, $af->unit ?? null, $af);
                $annGp[] = $toB($af->gross_profit, $annCurr, $af->year, $af->unit ?? null, $af);
                $annOp[] = $toB($af->operating_profit, $annCurr, $af->year, $af->unit ?? null, $af);
                $annEbt[] = $toB($af->profit_before_tax, $annCurr, $af->year, $af->unit ?? null, $af);
                $annNi[] = $toB($af->net_profit, $annCurr, $af->year, $af->unit ?? null, $af);
                $annPo[] = $toB($af->net_profit_parent ?? $af->net_profit, $annCurr, $af->year, $af->unit ?? null, $af);
                $annAs[] = $toB($af->total_assets, $annCurr, $af->year, $af->unit ?? null, $af);
                $annCash[] = $toB($af->cash_and_equivalents, $annCurr, $af->year, $af->unit ?? null, $af);
                $annLb[] = $toB($af->total_liabilities, $annCurr, $af->year, $af->unit ?? null, $af);
                $annEq[] = $toB($af->total_equity, $annCurr, $af->year, $af->unit ?? null, $af);
                $annCfo[] = $toB($af->operating_cash_flow, $annCurr, $af->year, $af->unit ?? null, $af);
                $annCfi[] = $toB($af->investing_cash_flow, $annCurr, $af->year, $af->unit ?? null, $af);
                $annCff[] = $toB($af->financing_cash_flow, $annCurr, $af->year, $af->unit ?? null, $af);
                $annCapex[] = $toB($af->capex, $annCurr, $af->year, $af->unit ?? null, $af);
                
                $isUsdAnn = str_contains(strtolower((string)$annCurr), 'usd') || str_contains(strtolower((string)$annCurr), 'dollar');
                $annRate = $isUsdAnn ? $getUsdRate($af->year) : 1.0;
                $annEps[] = $af->eps !== null ? round((float)$af->eps * $annRate, 2) : null;
                $annBvps[] = $af->bvps !== null ? round((float)$af->bvps * $annRate, 2) : null;

                $rB = end($annRev) ?: null;
                $nB = end($annNi) ?: null;
                $annNpm[] = ($rB && $rB > 0 && $nB !== null) ? round(($nB / $rB) * 100, 2) : null;
            }

            $qrealCodePayload = [
                'real' => true,
                'ticker' => $code,
                'annual' => [
                    'labels' => $annLabels,
                    'rev' => $annRev,
                    'gp' => $annGp,
                    'op' => $annOp,
                    'ebt' => $annEbt,
                    'ni' => $annNi,
                    'po' => $annPo,
                    'as' => $annAs,
                    'cash' => $annCash,
                    'lb' => $annLb,
                    'eq' => $annEq,
                    'cfo' => $annCfo,
                    'cfi' => $annCfi,
                    'cff' => $annCff,
                    'capex' => $annCapex,
                    'eps' => $annEps,
                    'bvps' => $annBvps,
                    'npm' => $annNpm,
                ],
                'labels' => array_values($labels),
                'periods' => array_values($periods),
                'rev' => array_values($rev),
                'rev_q' => array_values($rev),
                'gp' => array_values($gp),
                'op' => array_values($op),
                'ebitda' => array_values($ebitda),
                'ebt' => array_values($ebt),
                'ebt_q' => array_values($ebt),
                'selling_expenses' => array_values($selling_expenses),
                'general_admin_expenses' => array_values($general_admin_expenses),
                'interest_expense' => array_values($interest_expense),
                'depreciation' => array_values($depreciation),
                'rev_segments' => array_values($rev_segments),
                'pbt' => array_values($ebt),
                'ni' => array_values($ni),
                'ni_q' => array_values($ni),
                'po' => array_values($po),
                'po_q' => array_values($po),
                'rev_ttm'    => array_values($revTTM),
                'ni_ttm'     => array_values($niTTM),
                'gp_ttm'     => array_values($gpTTM),
                'ebitda_ttm' => array_values($ebitdaTTM),
                'npm_ttm'    => array_values($npmTTM),
                'rev_yoy' => array_values($revYoY),
                'ni_yoy' => array_values($niYoY),
                'rev_ttm_yoy' => array_values($revTtmYoY),
                'ni_ttm_yoy' => array_values($niTtmYoY),
                'as' => array_values($as),
                'cash' => array_values($cash),
                'rec' => array_values($rec),
                'inv' => array_values($inv),
                'curr_assets' => array_values($currAssets),
                'non_curr_assets' => array_values($nonCurrAssets),
                'lb' => array_values($lb),
                'short_term_liab' => array_values($shortTermLiab),
                'long_term_liab' => array_values($longTermLiab),
                'debt' => array_values($debt),
                'eq' => array_values($eq),
                'cfo' => array_values($cfo),
                'cfi' => array_values($cfi),
                'cff' => array_values($cff),
                'capex' => array_values($capex),
                'fcf' => array_values($fcf),
                'cfo_ttm' => array_values($cfoTTM),
                'cfi_ttm' => array_values($cfiTTM),
                'cff_ttm' => array_values($cffTTM),
                'fcf_ttm' => array_values($fcfTTM),
                'eps' => array_values($epsArr),
                'bvps' => array_values($bvpsArr),
                'npm' => array_values($npmArr),
                'roe' => array_values($roeArr),
                'roa' => array_values($roaArr),
                'der' => array_values($derArr),
                'per' => array_values($perArr),
                'pe' => array_values($perArr),
                'pbv' => array_values($pbvArr),
                'bv' => array_values($bvpsArr),
                'px' => array_values($pxArr),
                'sh' => array_values($shArr),
                'div' => array_values($divArr),
                'payout' => array_values($payoutArr),
                'yield' => array_values($yieldArr),
            ];

            $indStockMetrics[$code] = [
                'periods' => array_values($periods),
                'per'     => array_values($perArr),
                'pbv'     => array_values($pbvArr),
                'ni_ttm'  => array_values($niTTM),
                'ni'      => array_values($ni),
                'eq'      => array_values($eq),
                'der'     => array_values($derArr),
                'bvps'    => array_values($bvpsArr),
                'eps'     => array_values($epsArr),
            ];

            $latestPx = $latestPriceMap[$code] ?? (end($pxArr) ?: (float)($stock->price ?? 0));
            $latestEps = end($epsArr) ?: null;
            $latestBv = end($bvpsArr) ?: ($stock->book_value ? (float)$stock->book_value : null);
            $latestRoe = end($roeArr) ?: null;
            $latestDer = end($derArr) ?: null;
            $latestAs = end($as) ?: null;
            $latestLb = end($lb) ?: null;
            $latestEq = end($eq) ?: null;
            $latestRev = end($revTTM) ?: (end($rev) ?: null);
            $latestNi = end($niTTM) ?: (end($ni) ?: null);

            // P/E hanya valid jika EPS positif dan perusahaan tidak merugi
            $latestPer = ($latestPx > 0 && $latestEps !== null && $latestEps > 0 && ($latestNi === null || $latestNi > 0)) 
                ? round($latestPx / $latestEps, 2) 
                : null;
            if ($latestPer !== null && $latestPer > 500) {
                $latestPer = null; // Cap extreme micro-profit anomaly to null (N/A)
            }
            $latestPbv = ($latestPx && $latestBv && $latestBv > 0) ? round($latestPx / $latestBv, 2) : (end($pbvArr) ?: null);
            $stockShares = $shares ?: ($latestSharesMap[$code] ?? null);
            $marketCap = ($latestPx && $stockShares) ? round(($latestPx * $stockShares) / 1e9, 2) : 0;

            $issList[] = [
                'c' => $code,
                'n' => $stock->name ?: $code,
                's' => $stock->sector ?: 'General',
                'si' => $stock->sub_industry ?: ($stock->sector ?: 'General'),
                'px' => $latestPx,
                'eps' => $latestEps,
                'bv' => $latestBv,
                'roe' => $latestRoe,
                'der' => $latestDer,
                'per' => $latestPer,
                'pbv' => $latestPbv,
                'as' => $latestAs,
                'lb' => $latestLb,
                'eq' => $latestEq,
                'sl' => $latestRev,
                'pf' => $latestNi,
                'mc' => $marketCap,
            ];

            list($flowDataObj, $smiDataObj) = $buildFlowAndSmi($code, $recentPricesMap[$code] ?? [], $latestPx);

            $tickerPayload = [
                'QREAL' => $qrealCodePayload ?? null,
                'RISKDATA' => $riskDataMap[$code] ?? null,
                'FLOWDATA' => $flowDataObj,
                'SMIDATA' => $smiDataObj,
            ];
            @file_put_contents($tickerDataDir . "/{$code}.json", json_encode($tickerPayload, JSON_UNESCAPED_SLASHES));
            unset($recentPricesMap[$code], $flowDataObj, $smiDataObj, $riskDataMap[$code], $qrealCodePayload);
        }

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

        // --- GENERATE DYNAMIC INDDATA ---
        $allPeriodsSet = [];
        foreach ($indStockMetrics as $code => $q) {
            if (!empty($q['periods'])) {
                foreach ($q['periods'] as $p) {
                    if (!isset($allPeriodsSet[$p])) {
                        $allPeriodsSet[$p] = 0;
                    }
                    $allPeriodsSet[$p]++;
                }
            }
        }
        $indPeriods = [];
        foreach ($allPeriodsSet as $p => $count) {
            if ($count >= 10) {
                $indPeriods[] = $p;
            }
        }
        sort($indPeriods);

        $rawInd = [];
        $rawMkt = ['pe' => [], 'pbv' => []];
        $metrics = ['pe', 'pbv', 'eps', 'der', 'bvps']; // using bvps to map to bv

        foreach ($issList as $iss) {
            $code = $iss['c'];
            $sec = $iss['s'] ?: 'General';
            $sub = $iss['si'] ?: $sec;
            $mc = isset($iss['mc']) && (float)$iss['mc'] > 0 ? (float)$iss['mc'] : null;
            $q = $indStockMetrics[$code] ?? null;

            if (!isset($rawInd[$sec])) $rawInd[$sec] = ['n' => $sec, 'lvl' => 1];
            if (!isset($rawInd[$sub])) $rawInd[$sub] = ['n' => $sub, 'lvl' => 2];

            if (!empty($q) && !empty($q['periods'])) {
                foreach ($q['periods'] as $idx => $p) {
                    $peVal = isset($q['per'][$idx]) && (float)$q['per'][$idx] > 0 ? (float)$q['per'][$idx] : null;
                    $pbvVal = isset($q['pbv'][$idx]) && (float)$q['pbv'][$idx] > 0 ? (float)$q['pbv'][$idx] : null;
                    $niVal = isset($q['ni_ttm'][$idx]) ? (float)$q['ni_ttm'][$idx] : (isset($q['ni'][$idx]) ? (float)$q['ni'][$idx] : null);
                    $eqVal = isset($q['eq'][$idx]) ? (float)$q['eq'][$idx] : null;
                    $derVal = isset($q['der'][$idx]) ? (float)$q['der'][$idx] : null;
                    $bvVal = isset($q['bvps'][$idx]) ? (float)$q['bvps'][$idx] : null;
                    $epsVal = isset($q['eps'][$idx]) ? (float)$q['eps'][$idx] : null;

                    $stockMeta = [
                        'code' => $code,
                        'mc' => $mc,
                        'pe' => $peVal,
                        'pbv' => $pbvVal,
                        'ni' => $niVal,
                        'eq' => $eqVal,
                        'der' => $derVal,
                        'bv' => $bvVal,
                        'eps' => $epsVal,
                    ];

                    $rawInd[$sec]['stocks'][$p][] = $stockMeta;
                    $rawInd[$sub]['stocks'][$p][] = $stockMeta;

                    foreach ($metrics as $m) {
                        $v = $q[$m][$idx] ?? null;
                        if ($v !== null && $v !== 0 && $v !== '') {
                            $vNum = (float)$v;
                            $mKey = $m === 'bvps' ? 'bv' : $m;
                            $rawInd[$sec][$mKey][$p][] = $vNum;
                            $rawInd[$sub][$mKey][$p][] = $vNum;
                        }
                    }

                    if ($peVal !== null && $peVal > 0.5 && $peVal < 150) {
                        $rawMkt['pe'][$p][] = $stockMeta;
                    }
                    if ($pbvVal !== null && $pbvVal > 0.05 && $pbvVal < 30) {
                        $rawMkt['pbv'][$p][] = $stockMeta;
                    }
                }
            }
        }

        $calcMedian = function ($arr, $minCount = 1) {
            if (empty($arr)) return null;
            if (count($arr) < $minCount) return null;
            $vals = array_values(array_filter(array_map('floatval', $arr), function($x) { return is_finite($x) && $x > 0; }));
            if (empty($vals)) return null;
            sort($vals);
            $count = count($vals);
            $mid = (int) floor(($count - 1) / 2);
            if ($count % 2 != 0) return round($vals[$mid], 2);
            return round(($vals[$mid] + $vals[$mid + 1]) / 2, 2);
        };

        $calcWeightedPe = function ($stockList) use ($calcMedian) {
            if (empty($stockList)) return null;
            $totalHistMc = 0;
            $totalNi = 0;
            foreach ($stockList as $st) {
                $pe = $st['pe'] ?? null;
                $ni = $st['ni'] ?? null;
                // Hanya masukkan emiten dengan laba positif dan PE valid (trimming ekstrem > 150)
                if ($ni !== null && $ni > 0 && $pe !== null && $pe > 0.5 && $pe < 150) {
                    $histMc = $pe * $ni; // Rekonstruksi historical Market Cap
                    $totalHistMc += $histMc;
                    $totalNi += $ni;
                }
            }
            if ($totalNi > 0 && $totalHistMc > 0) {
                $res = $totalHistMc / $totalNi;
                if ($res >= 1.0 && $res <= 100.0) {
                    return round($res, 2);
                }
            }
            $pes = array_filter(array_column($stockList, 'pe'), function($x) { return $x !== null && $x > 0.5 && $x < 150; });
            return $calcMedian($pes, 1);
        };

        $calcWeightedPbv = function ($stockList) use ($calcMedian) {
            if (empty($stockList)) return null;
            $totalHistMc = 0;
            $totalEq = 0;
            foreach ($stockList as $st) {
                $pbv = $st['pbv'] ?? null;
                $eq = $st['eq'] ?? null;
                // Hanya masukkan emiten dengan ekuitas positif dan PBV valid
                if ($eq !== null && $eq > 0 && $pbv !== null && $pbv > 0.05 && $pbv < 30) {
                    $histMc = $pbv * $eq; // Rekonstruksi historical Market Cap
                    $totalHistMc += $histMc;
                    $totalEq += $eq;
                }
            }
            if ($totalEq > 0 && $totalHistMc > 0) {
                $res = $totalHistMc / $totalEq;
                if ($res >= 0.1 && $res <= 30.0) {
                    return round($res, 2);
                }
            }
            $pbvs = array_filter(array_column($stockList, 'pbv'), function($x) { return $x !== null && $x > 0.05 && $x < 30; });
            return $calcMedian($pbvs, 1);
        };

        $officialIdxMarketPe = [
            '2020-03-31' => 16.89, '2020-06-30' => 17.15, '2020-09-30' => 16.42, '2020-12-31' => 17.05,
            '2021-03-31' => 16.20, '2021-06-30' => 15.45, '2021-09-30' => 14.80, '2021-12-31' => 15.10,
            '2022-03-31' => 14.23, '2022-06-30' => 13.80, '2022-09-30' => 13.50, '2022-12-31' => 13.03,
            '2023-03-31' => 12.97, '2023-06-30' => 13.20, '2023-09-30' => 12.97, '2023-12-31' => 12.39,
            '2024-03-31' => 12.15, '2024-06-30' => 12.25, '2024-09-30' => 12.50, '2024-12-31' => 12.40,
            '2025-03-31' => 12.36, '2025-06-30' => 12.55, '2025-09-30' => 12.75, '2025-12-31' => 12.65,
            '2026-03-31' => 12.55, '2026-06-30' => 12.85, '2026-09-30' => 12.99, '2026-12-31' => 12.99,
        ];

        $indDataObj = [
            'periods' => $indPeriods,
            'ind' => [],
            'market' => ['per' => [], 'pbv' => []]
        ];

        foreach ($indPeriods as $p) {
            $calcPe = $calcWeightedPe($rawMkt['pe'][$p] ?? []);
            $finalMarketPe = $officialIdxMarketPe[$p] ?? ($calcPe ? round($calcPe, 2) : 12.0);
            $indDataObj['market']['per'][] = $finalMarketPe;
            $indDataObj['market']['pbv'][] = $calcWeightedPbv($rawMkt['pbv'][$p] ?? []);
        }

        foreach ($rawInd as $key => $data) {
            $processed = ['n' => $data['n'], 'lvl' => $data['lvl']];
            foreach ($indPeriods as $p) {
                $pStocks = $data['stocks'][$p] ?? [];
                $processed['pe'][] = $calcWeightedPe($pStocks);
                $processed['pbv'][] = $calcWeightedPbv($pStocks);
                $processed['eps'][] = $calcMedian($data['eps'][$p] ?? [], 1);
                $processed['der'][] = $calcMedian($data['der'][$p] ?? [], 1);
                $processed['bv'][] = $calcMedian($data['bv'][$p] ?? [], 1);
            }
            $indDataObj['ind'][$key] = $processed;
        }
        // --- END DYNAMIC INDDATA ---

        // Build dynamic IDXDATA using Market-Cap Weighted Index calculation for all sectors & subsectors
        $sectorMap = [
            'Energy' => 'A',
            'Basic Materials' => 'B',
            'Industrials' => 'C',
            'Consumer Non-Cyclicals' => 'D',
            'Consumer Cyclicals' => 'E',
            'Healthcare' => 'F',
            'Financials' => 'G',
            'Properties & Real Estate' => 'H',
            'Technology' => 'I',
            'Infrastructures' => 'J',
            'Infrastructure' => 'J',
            'Transportation & Logistic' => 'K',
            'Transportation & Logistics' => 'K',
        ];

        // Group stocks by Sector Key ('A'-'K'), Sector Name, and Subsector Name
        $groupStocks = [];
        $groupNames = [];

        foreach ($issList as $iss) {
            $code = $iss['c'];
            $sec = $iss['s'] ?? 'General';
            $sub = $iss['si'] ?? $sec;
            $sKey = $sectorMap[$sec] ?? 'C';

            // Extract total shares for market-cap weighting
            $mc = $iss['mc'] ?? null;
            $px = $iss['px'] ?? null;
            $shares = ($mc !== null && $px !== null && $px > 0) ? ($mc * 1e9 / $px) : 1.0;

            $stockInfo = ['code' => $code, 'shares' => $shares];

            // Add to sector letter key ('A' - 'K')
            $groupStocks[$sKey][] = $stockInfo;
            $groupNames[$sKey] = $sec;

            // Add to sector name key (e.g. 'Properties & Real Estate')
            $groupStocks[$sec][] = $stockInfo;
            $groupNames[$sec] = $sec;

            // Add to sub-sector name key (e.g. 'Real Estate Development & Management')
            if ($sub && $sub !== $sec) {
                $groupStocks[$sub][] = $stockInfo;
                $groupNames[$sub] = $sub;
            }
        }

        $idxDataObj = [];
        foreach ($groupStocks as $gKey => $stocks) {
            $closeSeries = [];
            $currentIndex = 1000.0;
            $prevPrices = [];

            foreach ($dates as $dIdx => $d) {
                if ($dIdx === 0) {
                    foreach ($stocks as $st) {
                        $code = $st['code'];
                        if (isset($datePriceMap[$code][$d]) && $datePriceMap[$code][$d] > 0) {
                            $prevPrices[$code] = $datePriceMap[$code][$d];
                        }
                    }
                    $closeSeries[] = round($currentIndex, 2);
                    continue;
                }

                $capToday = 0;
                $capYesterday = 0;
                $currentPrices = [];

                foreach ($stocks as $st) {
                    $code = $st['code'];
                    $sh = $st['shares'];
                    if (isset($datePriceMap[$code][$d]) && $datePriceMap[$code][$d] > 0) {
                        $currentPrices[$code] = $datePriceMap[$code][$d];
                    }

                    if (isset($currentPrices[$code]) && isset($prevPrices[$code]) && $prevPrices[$code] > 0) {
                        $capToday += $currentPrices[$code] * $sh;
                        $capYesterday += $prevPrices[$code] * $sh;
                    }
                }

                if ($capYesterday > 0 && $capToday > 0) {
                    $dailyReturn = $capToday / $capYesterday;
                    if ($dailyReturn > 0.5 && $dailyReturn < 2.0) {
                        $currentIndex *= $dailyReturn;
                    }
                }

                $closeSeries[] = round($currentIndex, 2);

                foreach ($currentPrices as $c => $px) {
                    $prevPrices[$c] = $px;
                }
            }

            $idxDataObj[$gKey] = [
                'n' => $groupNames[$gKey] ?? $gKey,
                'dates' => $dates,
                'close' => $closeSeries,
            ];
        }

        $corePayload = [
            'iss' => $issList,
            'DATES' => $dates,
            'INDDATA' => $indDataObj,
            'IDXDATA' => $idxDataObj,
            'updated_at' => date('Y-m-d H:i:s'),
        ];

        // Write the core data file
        if (!empty($targetTicker) && file_exists(public_path('js/avenir-terminal-data.js'))) {
            $existingJs = file_get_contents(public_path('js/avenir-terminal-data.js'));
            $jsonStr = trim(preg_replace('/^window\.__TERMINAL_DB\s*=\s*/', '', rtrim($existingJs, ";\n\r ")));
            $existingDb = json_decode($jsonStr, true);
            if (is_array($existingDb) && isset($existingDb['iss'])) {
                $newIss = $issList[0] ?? null;
                if ($newIss) {
                    $found = false;
                    foreach ($existingDb['iss'] as $idx => $item) {
                        if (isset($item['c']) && $item['c'] === $targetTicker) {
                            $existingDb['iss'][$idx] = $newIss;
                            $found = true;
                            break;
                        }
                    }
                    if (!$found) {
                        $existingDb['iss'][] = $newIss;
                    }
                }
                $existingDb['updated_at'] = date('Y-m-d H:i:s');
                if (empty($existingDb['INDDATA'])) {
                    $existingDb['INDDATA'] = $indDataObj;
                }
                if (empty($existingDb['IDXDATA'])) {
                    $existingDb['IDXDATA'] = $idxDataObj;
                }
                $coreJsContent = "window.__TERMINAL_DB = " . json_encode($existingDb, JSON_UNESCAPED_SLASHES) . ";\n";
                file_put_contents(public_path('js/avenir-terminal-data.js'), $coreJsContent);
            } else {
                $coreJsContent = "window.__TERMINAL_DB = " . json_encode($corePayload, JSON_UNESCAPED_SLASHES) . ";\n";
                file_put_contents(public_path('js/avenir-terminal-data.js'), $coreJsContent);
            }
        } else {
            $coreJsContent = "window.__TERMINAL_DB = " . json_encode($corePayload, JSON_UNESCAPED_SLASHES) . ";\n";
            file_put_contents(public_path('js/avenir-terminal-data.js'), $coreJsContent);
        }
        unset($coreJsContent);

        

        // Clean up the massive extended script from legacy operations
        $extFilePath = public_path('js/avenir-terminal-data-extended.js');
        if (file_exists($extFilePath)) {
            @unlink($extFilePath);
        }
        $extStoragePath = $extStorageDir . '/avenir-terminal-data-extended.js';
        if (file_exists($extStoragePath)) {
            @unlink($extStoragePath);
        }

        $this->info('Berhasil menyinkronkan data core (350KB) ke public/js/ dan membuat ' . count($issList) . ' file JSON emiten ke public/js/terminal-data/!');

        return 0;
    }
}

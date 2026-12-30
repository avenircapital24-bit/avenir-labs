<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use App\Models\DeskBrief;
use App\Models\MarketSnapshot;
use App\Models\ApiSyncLog;
use App\Models\SectorBiasDaily;
use App\Models\RiskAlert;
use App\Models\SmartMoneyFlow;
use App\Models\EconomicEvent;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class DeskBriefController extends Controller
{
    public function mockup()
    {
        return Inertia::render('DeskBrief/IndexMockup');
    }

    public function ownership()
    {
        $latestSnapshot = \Illuminate\Support\Facades\DB::table('ownership_snapshots')
                            ->whereNotNull('file_path')
                            ->orderBy('period_date', 'desc')
                            ->orderBy('id', 'desc')
                            ->first();
                            
        $dataUrl = null;
        $historyUrl = null;
        if ($latestSnapshot && $latestSnapshot->file_path && \Illuminate\Support\Facades\Storage::disk('public')->exists($latestSnapshot->file_path)) {
            $ver = @filemtime(\Illuminate\Support\Facades\Storage::disk('public')->path($latestSnapshot->file_path)) ?: time();
            $dataUrl = '/storage/' . $latestSnapshot->file_path . '?v=' . $ver;
            $histRel = str_replace('ownership_data_', 'ownership_history_', $latestSnapshot->file_path);
            if (\Illuminate\Support\Facades\Storage::disk('public')->exists($histRel)) {
                $histVer = @filemtime(\Illuminate\Support\Facades\Storage::disk('public')->path($histRel)) ?: $ver;
                $historyUrl = '/storage/' . $histRel . '?v=' . $histVer;
            } else {
                $historyUrl = '/desk-brief/ownership-intelligence/history';
            }
        }

        // Automatic Fallback: Find latest JSON file in storage/app/public/ownership_data
        if (!$dataUrl) {
            $files = \Illuminate\Support\Facades\Storage::disk('public')->files('ownership_data');
            $jsonFiles = array_values(array_filter($files, fn($f) => str_ends_with($f, '.json') && !str_ends_with($f, '.bak') && !str_contains($f, 'ownership_history_')));
            natsort($jsonFiles);
            $jsonFiles = array_reverse(array_values($jsonFiles));
            if (!empty($jsonFiles)) {
                $ver = @filemtime(\Illuminate\Support\Facades\Storage::disk('public')->path($jsonFiles[0])) ?: time();
                $dataUrl = '/storage/' . $jsonFiles[0] . '?v=' . $ver;
                $historyUrl = str_replace('ownership_data_', 'ownership_history_', '/storage/' . $jsonFiles[0]) . '?v=' . $ver;
            }
        }

        $manualInputs = \App\Models\OwnershipManualInput::all()->keyBy('ticker');

        $lbrePath = \Illuminate\Support\Facades\Storage::disk('public')->path('ownership_data/lbre_data.json');
        $lbreVer = @filemtime($lbrePath) ?: time();
        $lbreUrl = '/storage/ownership_data/lbre_data.json?v=' . $lbreVer;

        $eodPath = \App\Http\Controllers\Admin\OwnershipController::syncEodJsonFromDatabase();
        $eodVer = @filemtime($eodPath) ?: time();
        $eodUrl = '/storage/ownership_data/avenir_eod.json?v=' . $eodVer;

        $kongloPath = \Illuminate\Support\Facades\Storage::disk('public')->path('ownership_data/avenir_konglo.json');
        $kongloVer = @filemtime($kongloPath) ?: time();
        $kongloUrl = '/storage/ownership_data/avenir_konglo.json?v=' . $kongloVer;

        return Inertia::render('V2/OwnershipIntelligence', [
            'dataUrl' => $dataUrl,
            'historyUrl' => $historyUrl,
            'lbreUrl' => $lbreUrl,
            'eodUrl' => $eodUrl,
            'kongloUrl' => $kongloUrl,
            'manualInputs' => $manualInputs
        ]);
    }

    public function ownershipMockup()
    {
        return Inertia::render('OwnershipIntelligence/IndexMockup');
    }

    public function terminal(\Illuminate\Http\Request $request)
    {
        $symbol = strtoupper(trim($request->query('symbol', $request->query('s', $request->query('search', $request->query('ticker', $request->query('code', $request->query('q', ''))))))));
        return Inertia::render('V2/Terminal', [
            'symbol' => $symbol
        ]);
    }

    public function realtimeChart(string $symbol, \Illuminate\Http\Request $request, \App\Services\MarketDataService $marketService)
    {
        $symbol = strtoupper(trim($symbol));

        if (empty($symbol)) {
            return response()->json(['status' => 'error', 'message' => 'Symbol required'], 400);
        }

        // Dedicated path for IHSG composite index: fetch 5Y daily OHLCV from ^JKSE with cache (no stock_prices writes)
        if (in_array($symbol, ['IHSG', 'JKSE', '^JKSE', 'COMPOSITE'], true)) {
            $cacheKey = 'terminal_realtime_chart_IHSG_5y';
            $byDate = Cache::get($cacheKey);
            $source = 'yahoo_jkse';

            if (!is_array($byDate) || empty($byDate)) {
                $byDate = [];
                try {
                    $hist = $marketService->getHistoricalData('^JKSE', '5Y', true);
                    if (empty($hist['points'])) {
                        $hist = $marketService->getHistoricalData('^JKSE', '1Y', true);
                    }
                    if (!empty($hist['points'])) {
                        foreach ($hist['points'] as $pt) {
                            if (empty($pt['time'])) {
                                continue;
                            }
                            $c = round((float) ($pt['close'] ?? 0), 2);
                            if ($c <= 0) {
                                continue;
                            }
                            $d = \Carbon\Carbon::createFromTimestamp((int) $pt['time'], 'Asia/Jakarta')->toDateString();
                            $o = round((float) (($pt['open'] ?? 0) > 0 ? $pt['open'] : $c), 2);
                            $hRaw = (float) (($pt['high'] ?? 0) > 0 ? $pt['high'] : max($o, $c));
                            $lRaw = (float) (($pt['low'] ?? 0) > 0 ? $pt['low'] : min($o, $c));
                            $byDate[$d] = [
                                'open' => $o,
                                'high' => round(max($hRaw, $o, $c), 2),
                                'low' => round(min($lRaw, $o, $c), 2),
                                'close' => $c,
                                'vol' => max(0.0, (float) ($pt['volume'] ?? 0)),
                            ];
                        }
                        if (!empty($byDate)) {
                            ksort($byDate);
                            Cache::put($cacheKey, $byDate, 900);
                        }
                    }
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning("realtimeChart ^JKSE exception for {$symbol}: " . $e->getMessage());
                }
            }

            if (empty($byDate)) {
                $fallbackPath = storage_path('app/terminal/terminal-data/IHSG.json');
                if (is_file($fallbackPath)) {
                    $decoded = json_decode((string) @file_get_contents($fallbackPath), true);
                    $risk = $decoded['RISKDATA'] ?? null;
                    if (!empty($risk['dates']) && !empty($risk['close'])) {
                        $source = 'ihsg_json_fallback';
                        $cnt = count($risk['dates']);
                        for ($i = 0; $i < $cnt; $i++) {
                            $c = round((float) ($risk['close'][$i] ?? 0), 2);
                            if ($c <= 0) {
                                continue;
                            }
                            $d = substr((string) $risk['dates'][$i], 0, 10);
                            $o = round((float) (($risk['open'][$i] ?? 0) > 0 ? $risk['open'][$i] : $c), 2);
                            $hRaw = (float) (($risk['high'][$i] ?? 0) > 0 ? $risk['high'][$i] : max($o, $c));
                            $lRaw = (float) (($risk['low'][$i] ?? 0) > 0 ? $risk['low'][$i] : min($o, $c));
                            $byDate[$d] = [
                                'open' => $o,
                                'high' => round(max($hRaw, $o, $c), 2),
                                'low' => round(min($lRaw, $o, $c), 2),
                                'close' => $c,
                                'vol' => max(0.0, (float) ($risk['vol'][$i] ?? 0)),
                            ];
                        }
                        ksort($byDate);
                    }
                }
            }

            if (!empty($byDate)) {
                ksort($byDate);
                $dates = [];
                $open = [];
                $high = [];
                $low = [];
                $close = [];
                $vol = [];

                foreach ($byDate as $d => $row) {
                    $dates[] = $d;
                    $open[] = $row['open'];
                    $high[] = $row['high'];
                    $low[] = $row['low'];
                    $close[] = $row['close'];
                    $vol[] = $row['vol'];
                }

                $n = count($close);
                $lastClose = $close[$n - 1];
                $prevClose = $n > 1 ? $close[$n - 2] : $open[$n - 1];

                return response()->json([
                    'status' => 'success',
                    'source' => $source,
                    'symbol' => 'IHSG',
                    'dates' => $dates,
                    'open' => $open,
                    'high' => $high,
                    'low' => $low,
                    'close' => $close,
                    'vol' => $vol,
                    'regularMarketPrice' => $lastClose,
                    'previousClose' => $prevClose,
                    'summary' => [
                        'last' => $lastClose,
                        'start' => $dates[0],
                        'end' => $dates[$n - 1],
                        'n' => $n,
                    ],
                ]);
            }

            return response()->json([
                'status' => 'error',
                'message' => 'Data harga IHSG tidak ditemukan',
            ], 404);
        }

        // 1. Load existing OHLC rows from stock_prices
        $dbPrices = DB::table('stock_prices')
            ->where('kode', $symbol)
            ->orderBy('date', 'asc')
            ->get();

        $byDate = [];
        $hariBuatan = \App\Services\Harga\KisaranHarga::hariBuatan();
        $sebelum = null;
        foreach ($dbPrices as $p) {
            if ((float) ($p->close ?? 0) <= 0) {
                continue;
            }
            $byDate[substr((string) $p->date, 0, 10)] = \App\Services\Harga\KisaranHarga::baris($p, $hariBuatan)
                + ['vol' => (float) ($p->volume ?? 0)] + \App\Services\Harga\DataBursa::baris($p, $sebelum);
            $sebelum = $p;
        }
        ksort($byDate);

        // 2. Detect missing recent trading days or flat/wickless EOD bars & supplement the response via 1Y OHLC without writing prices
        $recent = array_slice($byDate, -25, 25, true);
        $flatCount = 0;
        foreach ($recent as $r) {
            if ($r['high'] <= max($r['open'], $r['close']) + 1e-6 && $r['low'] >= min($r['open'], $r['close']) - 1e-6) {
                $flatCount++;
            }
        }
        $lastDate = empty($byDate) ? '' : (string) array_key_last($byDate);
        $staleCutoff = now('Asia/Jakarta')->subDays(2)->toDateString();
        $needsHeal = count($byDate) < 5
            || $lastDate < $staleCutoff
            || (count($recent) >= 5 && $flatCount >= (int) ceil(count($recent) * 0.6));

        $syncCacheKey = "terminal_ohlc_sync_{$symbol}";
        if ($needsHeal && !Cache::get($syncCacheKey)) {
            Cache::put($syncCacheKey, true, 120);
            try {
                $hist = $marketService->getHistoricalData($symbol, '1Y');
                if (!empty($hist['points'])) {
                    Cache::put($syncCacheKey, true, 900);
                    foreach ($hist['points'] as $pt) {
                        if (empty($pt['time']) || ($pt['close'] ?? 0) <= 0) {
                            continue;
                        }
                        $d = \Carbon\Carbon::createFromTimestamp((int) $pt['time'], 'Asia/Jakarta')->toDateString();
                        $c = (float) $pt['close'];
                        $o = (float) ($pt['open'] ?? $c);
                        $byDate[$d] ??= [
                            'open' => $o,
                            'high' => max((float) ($pt['high'] ?? $c), $o, $c),
                            'low' => min((float) ($pt['low'] ?? $c), $o, $c),
                            'close' => $c,
                            'vol' => (float) ($pt['volume'] ?? 0),
                        ];
                    }
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning("realtimeChart fallback exception for {$symbol}: " . $e->getMessage());
            }
        }

        if (!empty($byDate)) {
            ksort($byDate);
            $dates = [];
            $open = [];
            $high = [];
            $low = [];
            $close = [];
            $vol = [];

            foreach ($byDate as $d => $row) {
                $dates[] = $d;
                $open[] = $row['open'];
                $high[] = $row['high'];
                $low[] = $row['low'];
                $close[] = $row['close'];
                $vol[] = $row['vol'];
            }

            $n = count($close);
            $lastClose = $close[$n - 1];
            $prevClose = $n > 1 ? $close[$n - 2] : $open[$n - 1];

            return response()->json([
                'status'  => 'success',
                'source'  => 'database',
                // tanggal yang harga bukanya, atau tertinggi dan terendahnya, tidak ada di data
                'tanpaBuka' => array_keys(array_filter($byDate, fn ($r) => $r['tanpa_buka'] ?? false)),
                'tanpaKisaran' => array_keys(array_filter($byDate, fn ($r) => $r['tanpa_kisaran'] ?? false)),
                'symbol'  => $symbol,
                'dates'   => $dates,
                'open'    => $open,
                'high'    => $high,
                'low'     => $low,
                'close'   => $close,
                'vol'     => $vol,
                // transaksi asing dan nilai dalam rupiah, frekuensi dalam kali transaksi; null berarti tidak ada datanya
                'asingBeli' => array_map(fn ($r) => $r['asing_beli'] ?? null, array_values($byDate)),
                'asingJual' => array_map(fn ($r) => $r['asing_jual'] ?? null, array_values($byDate)),
                'nilai'   => array_map(fn ($r) => $r['nilai'] ?? null, array_values($byDate)),
                'frek'    => array_map(fn ($r) => $r['frek'] ?? null, array_values($byDate)),
                'regularMarketPrice' => $lastClose,
                'previousClose' => $prevClose,
                'summary' => [
                    'last'  => $lastClose,
                    'start' => $dates[0],
                    'end'   => $dates[$n - 1],
                    'n'     => $n,
                ]
            ]);
        }

        return response()->json([
            'status' => 'error',
            'message' => "Data harga {$symbol} tidak ditemukan"
        ], 404);
    }

    public function emitenDynamicFinancials(string $symbol, \App\Services\DynamicFinancialStatementService $service)
    {
        $statement = (string)request()->query('statement', 'income');
        $mode = (string)request()->query('mode', 'Quarterly');
        $unit = (string)request()->query('unit', 'billion');
        $basis = (string)request()->query('basis', 'standalone');

        return response()->json($service->getStatementPayload($symbol, $statement, $mode, $unit, $basis));
    }

    public function emitenFinancials(string $symbol)
    {
        $symbol = strtoupper(trim($symbol));
        // Semua angka laporan yang tampil ke pengunjung dalam rupiah, laporan dolar dikonversi dengan kurs CMS.
        $targetCurrency = 'IDR';
        $cacheKey = "emiten_financials_v3_{$symbol}";

        $cachedData = Cache::remember($cacheKey, 3600, function () use ($symbol, $targetCurrency) {
            $annualRaw = DB::table('emiten_financials')
                ->where('kode', $symbol)
                ->where('period_type', 'Annual')
                ->orderBy('year', 'desc')
                ->get();

            $quarterlyRaw = DB::table('emiten_financials')
                ->where('kode', $symbol)
                ->where('period_type', 'Quarterly')
                ->orderBy('year', 'desc')
                ->orderBy('quarter', 'desc')
                ->get();

            $stock = DB::table('master_stocks')
                ->where('code', $symbol)
                ->first();

            // Jumlah saham dari ringkasan saham bursa, sama dengan Fundamental di Terminal. Isian di master emiten sering kosong.
            $lembarSaham = (float) (DB::table('stock_prices')->where('kode', $symbol)->where('listed_shares', '>', 0)->orderByDesc('date')->value('listed_shares') ?: ($stock->listed_shares ?? 0));

            $dolar = \App\Services\LaporanKeuangan\MataUangLaporan::dalamDolar($symbol, $quarterlyRaw, $annualRaw);
            [$quarterlyRaw, $annualRaw] = $dolar ?? [\App\Services\LaporanKeuangan\LaporanTertukar::buang($symbol, $quarterlyRaw), $annualRaw];
            $isOriginallyUsd = $dolar !== null;
            $primaryReportingCurrency = $isOriginallyUsd ? 'USD' : 'IDR';

            $balanceSheetFields = [
                'total_assets', 'cash_and_equivalents', 'receivables', 'inventory',
                'current_assets', 'non_current_assets', 'total_liabilities',
                'short_term_liabilities', 'long_term_liabilities', 'interest_bearing_debt',
                'total_equity'
            ];

            $incomeStatementFields = [
                'revenue', 'interest_income', 'sharia_income', 'gross_profit', 'operating_profit',
                'ebitda', 'profit_before_tax', 'net_profit', 'net_profit_parent',
                'selling_expenses', 'general_admin_expenses', 'interest_expense', 'sharia_expense',
                'depreciation', 'other_operating_income', 'other_operating_expenses',
                'finance_income', 'finance_cost'
            ];

            $cashFlowFields = [
                'operating_cash_flow', 'investing_cash_flow', 'financing_cash_flow',
                'capex', 'free_cash_flow'
            ];

            $convertRecord = function ($r) use ($stock, $lembarSaham, $isOriginallyUsd, $targetCurrency, $balanceSheetFields, $incomeStatementFields, $cashFlowFields) {
                $curr = strtoupper((string)($r->currency ?? 'IDR'));
                $isRecordStoredUsd = str_contains($curr, 'USD') || str_contains($curr, 'DOLLAR');

                $year = (int)($r->year ?? 2026);
                $quarter = $r->quarter ?? 'Q4';
                $period = $r->period ?? '';

                // Ambil kurs kuartal: Closing rate untuk Neraca, Average rate untuk Laba Rugi & Arus Kas (PSAK 10 / IAS 21)
                $rates = \App\Services\CurrencyExchangeService::getQuarterRates($year, $quarter, $period);
                $closingRate = $rates['closing'] ?: 16000.0;
                $avgRate = $rates['avg'] ?: $closingRate;
                if ($isOriginallyUsd) {
                    // Laba rugi dan arus kas di tabel ini kumulatif sejak awal tahun.
                    $avgRate = \App\Services\CurrencyExchangeService::rataSejakAwalTahun($year, preg_match('/Q([1-4])/i', (string)$quarter, $mQ) ? (int)$mQ[1] : 4);
                }

                $copy = clone $r;
                $copy->original_currency = $isOriginallyUsd ? 'USD' : ($isRecordStoredUsd ? 'USD' : 'IDR');
                $copy->currency = $targetCurrency;

                // Pre-populate operating_profit if missing but gross_profit and opex exist
                if (!isset($copy->operating_profit) || $copy->operating_profit === null) {
                    if (isset($copy->gross_profit) && $copy->gross_profit !== null && (isset($copy->selling_expenses) || isset($copy->general_admin_expenses))) {
                        $sExp = isset($copy->selling_expenses) ? abs((float)$copy->selling_expenses) : 0;
                        $gaExp = isset($copy->general_admin_expenses) ? abs((float)$copy->general_admin_expenses) : 0;
                        $copy->operating_profit = (float)$copy->gross_profit - $sExp - $gaExp;
                    }
                }

                // Ensure EBITDA is populated if missing/null by falling back to Op Profit + Depreciation
                $ebitdaValStored = isset($copy->ebitda) ? (float)$copy->ebitda : null;
                $opVal = isset($copy->operating_profit) ? (float)$copy->operating_profit : null;
                $ebtValRaw = isset($copy->profit_before_tax) ? (float)$copy->profit_before_tax : null;
                $niVal = isset($copy->net_profit) ? (float)$copy->net_profit : null;
                $ebtVal = $ebtValRaw !== null ? $ebtValRaw : ($opVal !== null ? $opVal : $niVal);
                $interestExpense = isset($copy->interest_expense) ? abs((float)$copy->interest_expense) : 0;
                $depreciationVal = isset($copy->depreciation) ? abs((float)$copy->depreciation) : 0;

                $baseForEbitda = ($opVal !== null && $opVal != 0)
                    ? $opVal
                    : (($ebtVal !== null && $ebtVal != 0) ? ($ebtVal + $interestExpense) : ($niVal ?? 0));
                
                if ($ebitdaValStored !== null && $ebitdaValStored != 0) {
                    $copy->ebitda = $ebitdaValStored;
                } else if ($opVal !== null || $ebtVal !== null) {
                    $copy->ebitda = round($baseForEbitda + $depreciationVal, 2);
                } else {
                    $copy->ebitda = $niVal ?? 0;
                }

                // Pre-map finance_income/finance_cost to interest_income/interest_expense before scaling
                if (!isset($copy->interest_income) || $copy->interest_income === null) {
                    if (isset($copy->finance_income) && $copy->finance_income !== null) {
                        $copy->interest_income = $copy->finance_income;
                    }
                }
                if (!isset($copy->interest_expense) || $copy->interest_expense === null) {
                    if (isset($copy->finance_cost) && $copy->finance_cost !== null) {
                        $copy->interest_expense = $copy->finance_cost;
                    }
                }

                $allNumericFields = array_merge($balanceSheetFields, $incomeStatementFields, $cashFlowFields);

                foreach ($allNumericFields as $f) {
                    if (isset($copy->$f) && $copy->$f !== null) {
                        $val = (float)$copy->$f;
                        $isBs = in_array($f, $balanceSheetFields);
                        $rateToUse = $isBs ? $closingRate : $avgRate;

                        if ($isRecordStoredUsd) {
                            // Record tersimpan dalam mata uang USD mentah
                            if ($targetCurrency === 'USD') {
                                // Tampilkan dalam Juta USD (skala 1e6)
                                $copy->$f = round($val / 1e6, 2);
                            } else {
                                // Konversi ke IDR: kalikan kurs penutupan (Neraca) atau rata-rata (Laba Rugi/Arus Kas) dalam Miliar IDR (1e9)
                                $copy->$f = round(($val * $rateToUse) / 1e9, 2);
                            }
                        } elseif ($isOriginallyUsd) {
                            // Emiten aslinya USD tetapi data di DB tersimpan dalam IDR (bisa sudah satuan Miliar/billion atau Full IDR)
                            $isAlreadyBillion = strtolower((string)($r->unit ?? '')) === 'billion' || ($r->data_source ?? '') === 'yfinance_tv';
                            $valFull = $isAlreadyBillion ? ($val * 1e9) : $val;
                            $rateForUsd = $isAlreadyBillion ? $rateToUse : 16000.0;
                            if ($targetCurrency === 'USD') {
                                // Kembalikan ke angka murni USD dalam Juta USD
                                $copy->$f = round(($valFull / $rateForUsd) / 1e6, 2);
                            } else {
                                // Tampilkan dalam Miliar IDR
                                $copy->$f = round($valFull / 1e9, 2);
                            }
                        } else {
                            // Emiten normal IDR (misal BBCA, TLKM)
                            $isAlreadyBillion = strtolower((string)($r->unit ?? '')) === 'billion' || ($r->data_source ?? '') === 'yfinance_tv';
                            if ($targetCurrency === 'USD') {
                                // Konversi dari IDR ke Juta USD
                                $valFull = $isAlreadyBillion ? ($val * 1e9) : ((abs($val) < 1e8 && abs($val) > 1e4) ? ($val * 1e6) : $val);
                                $copy->$f = round(($valFull / $rateToUse) / 1e6, 2);
                            } else {
                                // Tampilkan dalam Miliar IDR
                                if ($isAlreadyBillion) {
                                    $copy->$f = round($val, 2);
                                } else {
                                    $abs = abs($val);
                                    if ($abs >= 1e10) {
                                        $copy->$f = round($val / 1e9, 2);
                                    } elseif ($abs >= 1e4) {
                                        $copy->$f = round($val / 1e3, 2);
                                    } else {
                                        $copy->$f = round($val, 2);
                                    }
                                }
                            }
                        }
                    }
                }

                // EPS & BVPS Scaling
                if ($targetCurrency === 'USD') {
                    $copy->unit = 'Juta USD';
                    if (isset($copy->eps) && $copy->eps !== null) {
                        $epsVal = (float)$copy->eps;
                        // Jika tersimpan dalam IDR, bagi kurs rata-rata
                        if (!$isRecordStoredUsd) {
                            $divRate = $isOriginallyUsd ? 16000.0 : $avgRate;
                            $copy->eps = round($epsVal / $divRate, 4);
                        } else {
                            $copy->eps = round($epsVal, 4);
                        }
                    }
                    if (isset($copy->bvps) && $copy->bvps !== null) {
                        $bvpsVal = (float)$copy->bvps;
                        // Jika tersimpan dalam IDR, bagi kurs penutupan
                        if (!$isRecordStoredUsd) {
                            $divRate = $isOriginallyUsd ? 16000.0 : $closingRate;
                            $copy->bvps = round($bvpsVal / $divRate, 4);
                        } else {
                            $copy->bvps = round($bvpsVal, 4);
                        }
                    }
                } else {
                    $copy->unit = 'Miliar IDR';
                    if (isset($copy->eps) && $copy->eps !== null) {
                        $epsVal = (float)$copy->eps;
                        // Jika tersimpan dalam USD, kalikan kurs rata-rata
                        if ($isRecordStoredUsd) {
                            $copy->eps = round($epsVal * $avgRate, 2);
                        } else {
                            $copy->eps = round($epsVal, 2);
                        }
                    }
                    if (isset($copy->bvps) && $copy->bvps !== null) {
                        $bvpsVal = (float)$copy->bvps;
                        // Jika tersimpan dalam USD, kalikan kurs penutupan
                        if ($isRecordStoredUsd) {
                            $copy->bvps = round($bvpsVal * $closingRate, 2);
                        } else {
                            $copy->bvps = round($bvpsVal, 2);
                        }
                    }
                }

                // Angka per saham dalam dolar tersimpan dua desimal saja, dan ada yang ditulis per 1.000 saham (BUMI 0,40), jadi hanya dihitung dari labanya.
                // Tanpa laba atau jumlah saham dibiarkan kosong: angka mentahnya dikali kurs pernah tampil sebagai EPS Rp6.970.
                $laba = $copy->net_profit_parent ?? $copy->net_profit ?? null;
                if ($isOriginallyUsd) {
                    $copy->eps = $laba !== null && $lembarSaham > 0 ? round($laba * 1e9 / $lembarSaham, 2) : null;
                    $copy->bvps = ($copy->total_equity ?? null) !== null && $lembarSaham > 0 ? round($copy->total_equity * 1e9 / $lembarSaham, 2) : null;
                } elseif (($copy->eps ?? null) !== null) {
                    $copy->eps = round($copy->eps * \App\Services\LaporanKeuangan\LabaPerSaham::pengali((float) $copy->eps, $laba !== null ? $laba * 1e9 : null, $lembarSaham), 2);
                }

                // Banking & breakdown adjustments
                $isBank = false;
                if (isset($stock)) {
                    $sec = strtolower((string)($stock->sector ?? ''));
                    $sub = strtolower((string)($stock->sub_industry ?? ''));
                    $isBank = str_contains($sec, 'bank') || str_contains($sub, 'bank') || str_contains($sec, 'financ');
                }
                if ($isBank && (!isset($copy->interest_income) || $copy->interest_income === null)) {
                    $copy->interest_income = $copy->revenue;
                }

                return $copy;
            };

            $annual = $annualRaw->map($convertRecord);
            $quarterlyConverted = $quarterlyRaw->map($convertRecord);

            // Resilient fallback: If $annual is missing entries for certain years, synthesize from Q4 (cumulative 12M) records
            $existingAnnualYears = $annual->pluck('year')->map(fn($y) => (int)$y)->toArray();
            $q4Records = $quarterlyRaw->filter(function ($r) {
                $qStr = strtoupper(trim((string)($r->quarter ?? $r->period ?? '')));
                return str_contains($qStr, 'Q4') || str_contains($qStr, '-12-') || str_contains($qStr, 'FY');
            });

            $synthesizedAnnual = collect();
            foreach ($q4Records as $q4) {
                $y = (int)$q4->year;
                if (!in_array($y, $existingAnnualYears)) {
                    $cloned = clone $q4;
                    $cloned->period_type = 'Annual';
                    $cloned->quarter = 'FY';
                    $synthesizedAnnual->push($cloned);
                    $existingAnnualYears[] = $y;
                }
            }

            if ($synthesizedAnnual->count() > 0) {
                $annual = $annual->concat($synthesizedAnnual->map($convertRecord))->sortByDesc('year')->values();
            }

            $getQuarterNum = function ($rec) {
                $qStr = strtoupper(trim((string)($rec->quarter ?? $rec->period ?? '')));
                if (str_contains($qStr, 'Q1') || str_contains($qStr, '-03-')) return 1;
                if (str_contains($qStr, 'Q2') || str_contains($qStr, '-06-')) return 2;
                if (str_contains($qStr, 'Q3') || str_contains($qStr, '-09-')) return 3;
                if (str_contains($qStr, 'Q4') || str_contains($qStr, '-12-') || str_contains($qStr, 'FY')) return 4;
                return 1;
            };

            $qMapByYear = [];
            foreach ($quarterlyConverted as $qRec) {
                $qNum = $getQuarterNum($qRec);
                $qMapByYear[$qRec->year][$qNum] = $qRec;
            }

            $annMapByYear = [];
            foreach ($annual as $aRec) {
                $annMapByYear[$aRec->year] = $aRec;
            }

            $flowFields = [
                'revenue', 'interest_income', 'sharia_income', 'gross_profit', 'interest_expense', 'sharia_expense',
                'selling_expenses', 'general_admin_expenses', 'operating_profit', 'ebitda', 'profit_before_tax',
                'net_profit', 'net_profit_parent', 'depreciation', 'other_operating_income', 'other_operating_expenses',
                'finance_income', 'finance_cost', 'operating_cash_flow', 'investing_cash_flow',
                'financing_cash_flow', 'capex', 'free_cash_flow'
            ];

            // Jika emiten aslinya dilaporkan dalam USD (misal AADI), hitung kuartal diskrit (standalone)
            // dalam mata uang USD mentah terlebih dahulu, kemudian konversikan ke IDR dengan kurs rata-rata (rate_avg) kuartal masing-masing.
            // Hal ini mencegah kesalahan distorsi akumulatif (misal 9M dikonversi dengan kurs Q3 lalu dikurangi 6M kurs lama).
            $standaloneApiMap = [];

            if ($isOriginallyUsd) {
                // Ekstraksi nilai pure USD mentah (dalam Juta USD)
                $usdRawByYear = [];
                foreach ($quarterlyRaw as $qRec) {
                    $y = (int)$qRec->year;
                    $qNum = $getQuarterNum($qRec);
                    $isRecUsd = strtoupper((string)($qRec->currency ?? '')) === 'USD';

                    $derivedOp = $qRec->operating_profit;
                    if ($derivedOp === null && isset($qRec->gross_profit) && (isset($qRec->selling_expenses) || isset($qRec->general_admin_expenses))) {
                        $sExp = isset($qRec->selling_expenses) ? abs((float)$qRec->selling_expenses) : 0;
                        $gaExp = isset($qRec->general_admin_expenses) ? abs((float)$qRec->general_admin_expenses) : 0;
                        $derivedOp = (float)$qRec->gross_profit - $sExp - $gaExp;
                    }

                    foreach ($flowFields as $fld) {
                        $rawVal = ($fld === 'operating_profit' && $qRec->operating_profit === null) ? $derivedOp : ($qRec->$fld ?? null);
                        if ($rawVal !== null) {
                            $val = (float)$rawVal;
                            $valUsd = $isRecUsd ? ($val / 1e6) : ($val / 16000.0 / 1e6);
                            $usdRawByYear[$y][$qNum][$fld] = $valUsd;
                        }
                    }
                }

                // Hitung kuartal diskrit dalam USD
                $discreteUsdMap = [];
                foreach ($usdRawByYear as $year => $qDict) {
                    foreach ($flowFields as $fld) {
                        $v1 = $qDict[1][$fld] ?? null;
                        $v2 = $qDict[2][$fld] ?? null;
                        $v3 = $qDict[3][$fld] ?? null;
                        $v4 = $qDict[4][$fld] ?? null;

                        $s1 = $v1;
                        $discreteUsdMap[$year][1][$fld] = $s1;

                        $s2 = null;
                        if ($v2 !== null) {
                            $s2 = ($s1 !== null) ? ($v2 - $s1) : $v2;
                            $discreteUsdMap[$year][2][$fld] = $s2;
                        }

                        $cum12 = ($s1 ?? 0) + ($s2 ?? 0);
                        $hasCum12 = ($s1 !== null || $s2 !== null);

                        $s3 = null;
                        if ($v3 !== null) {
                            if ($hasCum12 && $v3 > $cum12 && $cum12 > 0) {
                                $s3 = $v3 - $cum12;
                            } else {
                                $s3 = $v3;
                            }
                            $discreteUsdMap[$year][3][$fld] = $s3;
                        }

                        $cum123 = ($s1 ?? 0) + ($s2 ?? 0) + ($s3 ?? 0);
                        $hasCum123 = ($s1 !== null || $s2 !== null || $s3 !== null);

                        $s4 = null;
                        if ($v4 !== null) {
                            $s4 = $hasCum123 ? ($v4 - $cum123) : $v4;
                            $discreteUsdMap[$year][4][$fld] = $s4;
                        }
                    }
                }

                // Petakan ke standaloneApiMap sesuai targetCurrency
                foreach ($discreteUsdMap as $year => $qDict) {
                    foreach ($qDict as $qNum => $fieldVals) {
                        $rates = \App\Services\CurrencyExchangeService::getQuarterRates($year, $qNum);
                        $rateAvg = $rates['avg'] ?: 16000.0;

                        foreach ($fieldVals as $fld => $valUsd) {
                            if ($valUsd === null) continue;
                            if ($targetCurrency === 'USD') {
                                $standaloneApiMap[$year][$qNum][$fld] = round($valUsd, 2);
                            } else {
                                // Konversi ke Miliar IDR menggunakan kurs rata-rata kuartal tersebut (PSAK 10 / IAS 21)
                                $standaloneApiMap[$year][$qNum][$fld] = round(($valUsd * $rateAvg) / 1000.0, 2);
                            }
                        }
                    }
                }
            } else {
                foreach ($qMapByYear as $year => $qDict) {
                    $annRec = $annMapByYear[$year] ?? null;

                    foreach ($flowFields as $fld) {
                        $v1Raw = isset($qDict[1]->$fld) && $qDict[1]->$fld !== null ? (float)$qDict[1]->$fld : null;
                        $v2Raw = isset($qDict[2]->$fld) && $qDict[2]->$fld !== null ? (float)$qDict[2]->$fld : null;
                        $v3Raw = isset($qDict[3]->$fld) && $qDict[3]->$fld !== null ? (float)$qDict[3]->$fld : null;
                        $v4Raw = isset($qDict[4]->$fld) && $qDict[4]->$fld !== null ? (float)$qDict[4]->$fld : null;
                        $annVal = isset($annRec->$fld) && $annRec->$fld !== null ? (float)$annRec->$fld : null;

                        $s1 = $v1Raw;
                        if ($s1 !== null) {
                            $standaloneApiMap[$year][1][$fld] = round($s1, 2);
                        }

                        $isQ2Standalone = isset($qDict[2]) && ($qDict[2]->data_source ?? '') === 'yfinance_tv';
                        $s2 = null;
                        if ($v2Raw !== null) {
                            $s2 = $isQ2Standalone ? $v2Raw : (($s1 !== null) ? ($v2Raw - $s1) : $v2Raw);
                            $standaloneApiMap[$year][2][$fld] = round($s2, 2);
                        }

                        $cum12 = ($s1 ?? 0) + ($s2 ?? 0);
                        $hasCum12 = ($s1 !== null || $s2 !== null);

                        $isQ3Standalone = isset($qDict[3]) && ($qDict[3]->data_source ?? '') === 'yfinance_tv';
                        $s3 = null;
                        if ($v3Raw !== null) {
                            if ($isQ3Standalone) {
                                $s3 = $v3Raw;
                            } elseif ($hasCum12) {
                                if ($v3Raw > $cum12 && $cum12 > 0) {
                                    $s3 = $v3Raw - $cum12;
                                } else {
                                    $s3 = $v3Raw;
                                }
                            } else {
                                $s3 = $v3Raw;
                            }
                            $standaloneApiMap[$year][3][$fld] = round($s3, 2);
                        }

                        $cum123 = ($s1 ?? 0) + ($s2 ?? 0) + ($s3 ?? 0);
                        $hasCum123 = ($s1 !== null || $s2 !== null || $s3 !== null);

                        $isQ4Standalone = isset($qDict[4]) && ($qDict[4]->data_source ?? '') === 'yfinance_tv';
                        $fullYearTotal = $v4Raw ?? $annVal;
                        $s4 = null;
                        if ($isQ4Standalone && $v4Raw !== null) {
                            $s4 = $v4Raw;
                            $standaloneApiMap[$year][4][$fld] = round($s4, 2);
                        } elseif ($fullYearTotal !== null) {
                            if ($hasCum123) {
                                $s4 = $fullYearTotal - $cum123;
                            } elseif ($v3Raw !== null && $v3Raw > $fullYearTotal * 0.5) {
                                $s4 = $fullYearTotal - $v3Raw;
                            } else {
                                $s4 = $fullYearTotal;
                            }
                            $standaloneApiMap[$year][4][$fld] = round($s4, 2);
                        } elseif ($v4Raw !== null) {
                            $s4 = $v4Raw;
                            $standaloneApiMap[$year][4][$fld] = round($s4, 2);
                        }
                    }
                }
            }

            $quarterly = $quarterlyConverted->map(function ($qRec) use ($standaloneApiMap, $flowFields, $getQuarterNum) {
                $copy = clone $qRec;
                $year = $copy->year;
                $qNum = $getQuarterNum($copy);

                foreach ($flowFields as $field) {
                    if (isset($standaloneApiMap[$year][$qNum][$field])) {
                        $copy->$field = $standaloneApiMap[$year][$qNum][$field];
                    }
                }

                return $copy;
            });

            $byYear = $quarterly->groupBy('year');
            $reconciledQuarterly = collect();

            foreach ($byYear as $y => $qGroup) {
                $annRec = $annual->firstWhere('year', $y);
                $qSorted = $qGroup->sortBy('quarter')->values();

                if ($annRec) {
                    $fieldsToRec = [
                        'revenue', 'interest_income', 'sharia_income', 'gross_profit', 'interest_expense', 'sharia_expense',
                        'selling_expenses', 'general_admin_expenses', 'operating_profit', 'ebitda', 'profit_before_tax',
                        'net_profit', 'net_profit_parent', 'operating_cash_flow', 'investing_cash_flow',
                        'financing_cash_flow', 'capex', 'free_cash_flow'
                    ];

                    foreach ($fieldsToRec as $f) {
                        if (isset($annRec->$f) && $annRec->$f !== null && (float)$annRec->$f != 0) {
                            $annVal = (float)$annRec->$f;
                            $knownSum = 0;
                            $nullItems = [];

                            foreach ($qSorted as $item) {
                                if (isset($item->$f) && $item->$f !== null) {
                                    $knownSum += (float)$item->$f;
                                } else {
                                    $nullItems[] = $item;
                                }
                            }

                            if (count($nullItems) > 0) {
                                $rem = $annVal - $knownSum;
                                $perItem = round($rem / count($nullItems), 2);
                                foreach ($nullItems as $item) {
                                    $item->$f = $perItem;
                                }
                            }
                        }
                    }

                    $snapshotsToRec = [
                        'total_assets', 'cash_and_equivalents', 'receivables', 'inventory',
                        'current_assets', 'non_current_assets', 'total_liabilities',
                        'short_term_liabilities', 'long_term_liabilities', 'interest_bearing_debt',
                        'total_equity'
                    ];

                    foreach ($snapshotsToRec as $f) {
                        if (isset($annRec->$f) && $annRec->$f !== null && (float)$annRec->$f != 0) {
                            $annVal = (float)$annRec->$f;
                            foreach ($qSorted as $item) {
                                if (!isset($item->$f) || $item->$f === null) {
                                    $item->$f = $annVal;
                                }
                            }
                        }
                    }
                }

                foreach ($qSorted as $item) {
                    $reconciledQuarterly->push($item);
                }
            }

            $finalQuarterly = ($reconciledQuarterly->count() > 0 ? $reconciledQuarterly : $quarterly)
                ->sort(function ($a, $b) use ($getQuarterNum) {
                    $yA = (int)($a->year ?? 0);
                    $yB = (int)($b->year ?? 0);
                    if ($yA !== $yB) {
                        return $yB <=> $yA; // Tahun terbaru lebih dulu
                    }
                    return $getQuarterNum($b) <=> $getQuarterNum($a); // Kuartal terbaru lebih dulu (Q4 -> Q1)
                })
                ->values()
                ->all();

            $finalAnnual = ($annual instanceof \Illuminate\Support\Collection ? $annual : collect($annual))
                ->sortByDesc('year')
                ->values()
                ->all();

            return [
                'symbol' => $symbol,
                'name' => $stock->name ?? $symbol,
                'sector' => $stock->sector ?? 'N/A',
                'sub_industry' => $stock->sub_industry ?? 'N/A',
                'reporting_currency' => $primaryReportingCurrency,
                'currency' => $targetCurrency,
                'unit' => $targetCurrency === 'USD' ? 'Juta USD' : 'Miliar IDR',
                'annual' => $finalAnnual,
                'quarterly' => $finalQuarterly,
            ];
        });

        // Defensive check: Jika cache sebelumnya ter-serialize sebagai __PHP_Incomplete_Class_Name atau bukan array, bersihkan cache
        if (
            isset($cachedData['quarterly']) && (
                $cachedData['quarterly'] instanceof \__PHP_Incomplete_Class_Name ||
                !is_array($cachedData['quarterly'])
            )
        ) {
            Cache::forget($cacheKey);
            return $this->emitenFinancials($symbol);
        }

        return $cachedData;
    }

    public function emitenProfileOwnership(string $symbol)
    {
        $symbol = strtoupper(trim($symbol));

        $cacheKey = "emiten_profile_ownership_v3_{$symbol}";
        $cachedData = Cache::remember($cacheKey, 3600, function () use ($symbol) {
            $stock = DB::table('master_stocks')->where('code', $symbol)->first();

            $profile = ['segments' => [], 'management' => []];
            $periods = [];
            if ($stock) {
                $financial = DB::table('emiten_financials')->where('kode', $symbol)
                    ->where('period_type', 'Quarterly')->whereNotNull('rev_segments')
                    ->orderByDesc('year')->orderByDesc('period')->orderByDesc('id')
                    ->cursor()->first(function ($row) {
                        return !empty(json_decode($row->rev_segments, true));
                    });
                if ($financial) {
                    $profile['segment_period'] = $financial->period;
                    foreach (json_decode($financial->rev_segments, true) as $segment) {
                        if (is_string($segment['name'] ?? null) && trim($segment['name']) !== '') {
                            $profile['segments'][] = trim($segment['name']);
                        }
                    }
                    $profile['segments'] = array_values(array_unique($profile['segments']));
                }

                $disk = Storage::disk('public');
                $path = 'ownership_data/lbre_data.json';
                $periods = $disk->exists($path) ? json_decode($disk->get($path), true) : [];
                if (is_array($periods)) {
                    krsort($periods);
                    foreach ($periods as $period => $issuers) {
                        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $period)) continue;
                        $members = [];
                        foreach (($issuers[$symbol]['mgmt'] ?? []) as $member) {
                            $name = trim((string) ($member['nama'] ?? ''));
                            $role = $member['jabatan'] ?? null;
                            if ($name !== '' && in_array($role, ['Direksi', 'Komisaris'], true)) {
                                $members[$role][$name] = [$name, $role];
                            }
                        }
                        if ($members) {
                            $profile['management_period'] = $period;
                            $profile['management'] = [
                                'directors' => array_values($members['Direksi'] ?? []),
                                'commissioners' => array_values($members['Komisaris'] ?? []),
                            ];
                            break;
                        }
                    }
                }
            }

            $manual = DB::table('ownership_manual_inputs')->where('ticker', $symbol)->first();
            $manualData = null;
            if ($manual) {
                $manualData = [
                    'ticker' => $manual->ticker,
                    'ubo' => $manual->ubo,
                    'ubo_pct' => $manual->ubo_pct ? (float)$manual->ubo_pct : null,
                    'group_override' => $manual->group_override,
                    'ubo_source' => $manual->ubo_source,
                    'note' => $manual->note,
                    'ubo_image_url' => $manual->ubo_image_path ? Storage::url($manual->ubo_image_path) : null,
                    'shareholder_image_url' => $manual->shareholder_image_path ? Storage::url($manual->shareholder_image_path) : null,
                    'pdf_url' => $manual->pdf_path ? Storage::url($manual->pdf_path) : null,
                    'pdf_name' => $manual->pdf_name,
                    'updated_at' => $manual->updated_at,
                ];
            }

            // Baris manual yang kosong tidak menampilkan apa-apa, jadi tidak menghalangi isi dari LBRE.
            $adaManual = (bool) array_filter(array_diff_key($manualData ?? [], ['ticker' => 1, 'ubo_source' => 1, 'pdf_name' => 1, 'updated_at' => 1]));

            $latestSnapshot = DB::table('ownership_snapshots')
                ->orderBy('period_date', 'desc')
                ->orderBy('id', 'desc')
                ->first();

            $holders = [];
            $asof = null;
            $total = 0;
            $publicPct = 0;

            $disk = Storage::disk('public');
            // ponytail: batasi baca arsip per cache miss; indeks snapshot per emiten jika perlu riwayat lebih lama.
            $semuaEdges = null;
            $snapshots = DB::table('ownership_snapshots')->whereNotNull('file_path')
                ->orderByDesc('period_date')->orderByDesc('id')->limit(12)->get();
            foreach ($snapshots as $snapshot) {
                if (!$disk->exists($snapshot->file_path)) continue;
                $jsonData = json_decode($disk->get($snapshot->file_path), true);
                $edges = $jsonData['edges'] ?? [];
                if (!is_array($edges)) continue;
                $semuaEdges ??= $edges ?: null;

                $symbolEdges = array_filter($edges, function($e) use ($symbol) {
                    return (isset($e['ticker']) && strtoupper($e['ticker']) === $symbol)
                        || (isset($e['to']) && strtoupper($e['to']) === 'E:' . $symbol)
                        || (isset($e['to_key']) && strtoupper($e['to_key']) === 'E:' . $symbol)
                        || (isset($e['issuer']) && strtoupper($e['issuer']) === $symbol);
                });

                if (!$symbolEdges) continue;
                $asof = $snapshot->period_date;

                usort($symbolEdges, fn($a, $b) => ($b['pct'] ?? 0) <=> ($a['pct'] ?? 0));

                foreach ($symbolEdges as $edge) {
                    $pct = (float)($edge['pct'] ?? 0);
                    $holders[] = [
                        'n' => $edge['investor'] ?? $edge['investor_name'] ?? $edge['investor_raw'] ?? $edge['from'] ?? 'Pemegang Saham',
                        'p' => $pct,
                        's' => isset($edge['shares']) ? (int)$edge['shares'] : null,
                        'c' => $edge['classification'] ?? 'Corporate',
                        'f' => (($edge['local_foreign'] ?? '') === 'F' || strtolower((string)($edge['nationality'] ?? '')) === 'foreign') ? 1 : 0,
                    ];
                    $total += $pct;
                }
                $publicPct = max(0, round(100 - $total, 2));
                break;
            }

            if (count($holders) === 0 && $latestSnapshot) {
                $edges = DB::table('ownership_edges')
                    ->where('snapshot_id', $latestSnapshot->id)
                    ->where(function($q) use ($symbol) {
                        $q->where('ticker', $symbol)
                          ->orWhere('to_key', 'E:' . $symbol);
                    })
                    ->orderBy('pct', 'desc')
                    ->get();

                if ($edges->count() > 0) {
                    $asof = $latestSnapshot->period_date;
                    foreach ($edges as $edge) {
                        $pct = (float)$edge->pct;
                        $holders[] = [
                            'n' => $edge->investor_name ?: $edge->investor_raw,
                            'p' => $pct,
                            's' => (int)$edge->shares,
                            'c' => $edge->classification ?: 'Corporate',
                            'f' => ($edge->local_foreign === 'F' || strtolower((string)$edge->nationality) === 'foreign') ? 1 : 0,
                        ];
                        $total += $pct;
                    }
                    $publicPct = max(0, round(100 - $total, 2));
                }
            }

            $peers = [];
            $subIndustry = $stock?->sub_industry ?: $stock?->sector;
            if ($subIndustry) {
                $peers = DB::table('master_stocks')
                    ->where(function($q) use ($subIndustry) {
                        $q->where('sub_industry', $subIndustry)
                          ->orWhere('sector', $subIndustry);
                    })
                    ->where('code', '!=', $symbol)
                    ->select('code', 'name', 'sector', 'sub_industry', 'eps', 'roe')
                    ->limit(12)
                    ->get()
                    ->map(function($p) {
                        return [
                            'code' => $p->code,
                            'name' => $p->name,
                            'eps' => $p->eps ? (float)$p->eps : null,
                            'roe' => $p->roe ? (float)$p->roe : null,
                        ];
                    });
            }

            $peersArr = $peers instanceof \Illuminate\Support\Collection ? $peers->values()->all() : (array)$peers;

            return [
                'symbol' => $symbol,
                'stock' => $stock,
                'profile' => $profile,
                'profileDetail' => app(\App\Services\EmitenProfileService::class)->detail($symbol),
                'manualInput' => $manualData,
                'uboLbre' => $adaManual || !is_array($periods) ? null : $this->uboDariLbre($symbol, $periods, $semuaEdges ?? [], $holders),
                'peers' => $peersArr,
                'ownership' => [
                    'asof' => $asof,
                    'holders' => $holders,
                    'total' => round($total, 2),
                    'public' => $publicPct,
                ],
            ];
        });

        if (
            isset($cachedData['peers']) && (
                $cachedData['peers'] instanceof \__PHP_Incomplete_Class_Name ||
                !is_array($cachedData['peers'])
            )
        ) {
            Cache::forget($cacheKey);
            return $this->emitenProfileOwnership($symbol);
        }

        return $cachedData;
    }

    /** UBO dan alur pengendali dari LBRE. Isian manual di Ownership selalu menang, jadi ini hanya untuk emiten yang belum diisi. */
    private function uboDariLbre(string $symbol, array $periods, array $edges, array $holders): ?array
    {
        try {
            $pemegang = [];
            foreach ($edges as $e) {
                $kode = strtoupper((string) ($e['ticker'] ?? $e['issuer'] ?? ''));
                if ($kode !== '') {
                    $pemegang[$kode][] = ['n' => (string) ($e['investor'] ?? $e['investor_name'] ?? $e['investor_raw'] ?? ''), 'p' => (float) ($e['pct'] ?? 0)];
                }
            }
            if ($holders) {
                $pemegang[$symbol] = $holders;
            }
            $anakUsaha = \Illuminate\Support\Facades\Schema::hasTable('emiten_profile_entities')
                ? DB::table('emiten_profile_entities')->where('kind', 'anak_usaha')->where('status', 'aktif')->where('ownership_pct', '>', 50)
                    ->get(['code', 'name', 'ownership_pct', 'relation'])
                    ->map(fn ($a) => ['code' => $a->code, 'name' => $a->name, 'pct' => (float) $a->ownership_pct, 'relation' => $a->relation])->all()
                : [];

            $hasil = (new \App\Services\Ownership\UboDariLbre(
                $periods, DB::table('master_stocks')->pluck('name', 'code')->all(), $pemegang, $anakUsaha
            ))->untuk($symbol);
            if (!$hasil) {
                return null;
            }

            $disk = Storage::disk('public');
            $konglo = $disk->exists('ownership_data/avenir_konglo.json') ? json_decode($disk->get('ownership_data/avenir_konglo.json'), true) : null;

            return $hasil + ['grup' => \App\Services\Ownership\UboDariLbre::grup(is_array($konglo['groups'] ?? null) ? $konglo['groups'] : [], $symbol)];
        } catch (\Throwable $e) {
            // Kartu UBO tidak boleh menjatuhkan seluruh menu Profil.
            \Illuminate\Support\Facades\Log::warning('UBO dari LBRE gagal dibaca', ['kode' => $symbol, 'galat' => $e->getMessage()]);

            return null;
        }
    }

    public function index(Request $request, \App\Services\MarketIntelligence\DeltaEngine $deltaEngine)
    {
        return Inertia::render('V2/DeskBrief', $this->buildDeskBriefProps($request, $deltaEngine))->withViewData([
            'meta' => [
                'title' => 'Desk Brief | Avenir Research',
                'description' => 'Rangkuman intelijen pasar, rotasi sektor, smart money flow, dan katalis harian (real-time).',
                'image' => asset('favicon.png')
            ]
        ]);
    }

    public function data(Request $request, \App\Services\MarketIntelligence\DeltaEngine $deltaEngine)
    {
        return response()->json($this->buildDeskBriefProps($request, $deltaEngine));
    }

    public function buildDeskBriefProps(Request $request, \App\Services\MarketIntelligence\DeltaEngine $deltaEngine): array
    {
        $previewId = $request->query('preview_id');

        $latestBriefQuery = DeskBrief::with(['marketStance', 'drivers', 'radarStocks']);

        // Check if user is requesting a preview and is authorized
        if ($previewId && auth()->check() && (auth()->user()->hasRole('admin') || auth()->user()->hasRole('tim_internal'))) {
            $latestBrief = $latestBriefQuery->find($previewId);
        } else {
            $latestBrief = $latestBriefQuery->where('status', 'published')
                ->orderBy('date', 'desc')
                ->first();
        }

        $date = $latestBrief ? $latestBrief->date->toDateString() : today()->toDateString();

        // Gunakan relasi langsung dari brief agar skor komponen selalu konsisten dengan headline score
        $todayStance = $latestBrief?->marketStance;
        if (!$todayStance) {
            $todayStance = \App\Models\MarketStanceDaily::where('date', $date)->first()
                ?? \App\Models\MarketStanceDaily::where('date', '<=', $date)
                    ->orderBy('date', 'desc')
                    ->first();
        }
        $yesterdayStance = \App\Models\MarketStanceDaily::where('date', '<', $todayStance?->date ?? $date)
            ->orderBy('date', 'desc')
            ->first();

        $delta = $deltaEngine->getWhatChanged($date);

        $foreignSnapToday = MarketSnapshot::whereDate('date', '<=', $date)
            ->where('symbol_or_metric', 'FOREIGN_NET_TODAY')
            ->orderBy('date', 'desc')
            ->orderBy('id', 'desc')
            ->first();
        $foreignSnapPrev = $foreignSnapToday
            ? MarketSnapshot::where('date', '<', $foreignSnapToday->date)
                ->where('symbol_or_metric', 'FOREIGN_NET_TODAY')
                ->orderBy('date', 'desc')
                ->orderBy('id', 'desc')
                ->first()
            : null;

        if ($foreignSnapToday !== null) {
            $tVal = (float) $foreignSnapToday->value;
            $delta['foreign_flow_today'] = $tVal > 0 ? 'Net Buy' : ($tVal < 0 ? 'Net Sell' : 'Netral');
            $pVal = $foreignSnapPrev !== null ? (float) $foreignSnapPrev->value : $tVal;
            $delta['flow_flipped'] = ($tVal > 0 && $pVal < 0) || ($tVal < 0 && $pVal > 0);
        } else {
            $yesterdaySmart = SmartMoneyFlow::orderBy('date', 'desc')->skip(1)->first();
            $todaySmart = SmartMoneyFlow::orderBy('date', 'desc')->first();
            if ($todaySmart && $yesterdaySmart) {
                $delta['foreign_flow_today'] = $todaySmart->cumulative_vs;
                $delta['flow_flipped'] = ($todaySmart->cumulative_vs !== $yesterdaySmart->cumulative_vs);
            } else {
                $delta['foreign_flow_today'] = 'Netral';
                $delta['flow_flipped'] = false;
            }
        }

        $advSnap = MarketSnapshot::where('date', $date)->where('symbol_or_metric', 'ADVANCERS')->value('value');
        $decSnap = MarketSnapshot::where('date', $date)->where('symbol_or_metric', 'DECLINERS')->value('value');

        $todayAdv = $advSnap !== null ? (int)$advSnap : 458;
        $todayDec = $decSnap !== null ? (int)$decSnap : 220;
        $breadthStats = $this->buildMarketBreadthData($date, $todayAdv, $todayDec);

        // T4: Persentase saham di atas 200DMA wajib berada pada rentang 0-100% dari MarketSnapshot ABOVE_200DMA
        $above200Snap = MarketSnapshot::whereDate('date', '<=', $date)
            ->where('symbol_or_metric', 'ABOVE_200DMA')
            ->orderBy('date', 'desc')
            ->orderBy('id', 'desc')
            ->value('value');
        if ($above200Snap !== null && (float) $above200Snap >= 0 && (float) $above200Snap <= 100) {
            $above200Value = (int) round((float) $above200Snap);
        } else {
            $above200Value = 58;
        }

        $internalsData = [
            'advances' => $todayAdv,
            'declines' => $todayDec,
            'above_200dma' => $above200Value,
            'new_highs' => 24,
            'new_lows' => 10,
            'mcclellan' => $breadthStats['mcclellan_latest'],
            'ad_line_latest' => $breadthStats['ad_line_latest'],
            'ad_line' => $breadthStats['ad_line'],
            'dates' => $breadthStats['dates'],
            'trough_date' => $breadthStats['trough_date'],
            'trough_value' => $breadthStats['trough_value'],
        ];

        $periodConclusionEngine = app(\App\Services\MarketIntelligence\PeriodConclusionEngine::class);
        $periodConclusion = $periodConclusionEngine->generateConclusion($date);

        $sectorStocksCacheKey = 'desk_brief_sector_stocks_v3_' . substr($date, 0, 10);
        $sectorStocks = Cache::get($sectorStocksCacheKey);
        if (empty($sectorStocks) || !is_array($sectorStocks)) {
            $sectorStocks = (function () use ($date) {
            $latestPriceDateForStocks = \App\Models\StockPrice::where('date', '<=', $date . ' 23:59:59')->max('date');
            $pricesMap = collect();
            $prevPricesMap = collect();
            if ($latestPriceDateForStocks) {
                $pricesMap = \App\Models\StockPrice::where('date', $latestPriceDateForStocks)
                    ->get()
                    ->keyBy('kode');

                $prevPriceDateForStocks = \App\Models\StockPrice::where('date', '<', $latestPriceDateForStocks)->max('date');
                if ($prevPriceDateForStocks) {
                    $prevPricesMap = \App\Models\StockPrice::where('date', $prevPriceDateForStocks)
                        ->pluck('close', 'kode');
                }
            }

            // Fetch latest known listed_shares from recent stock_prices (last 30 days) to avoid full-table scan
            $recentCutoff = \Carbon\Carbon::parse($latestPriceDateForStocks ?: $date)->subDays(30)->format('Y-m-d');
            $sharesMap = \Illuminate\Support\Facades\DB::table('stock_prices')
                ->where('date', '>=', $recentCutoff)
                ->where('listed_shares', '>', 0)
                ->select('kode', 'listed_shares')
                ->orderBy('date', 'desc')
                ->get()
                ->unique('kode')
                ->pluck('listed_shares', 'kode');

            $tickerSectorMap = \Illuminate\Support\Facades\DB::table('tickers')
                ->whereNotNull('symbol')
                ->whereNotNull('sector')
                ->where('sector', '!=', '')
                ->pluck('sector', 'symbol');

            $normalizeSector = function (?string $raw): ?string {
                if (!$raw) return null;
                $s = trim($raw);
                if ($s === '' || strcasecmp($s, 'General') === 0) return null;
                $low = strtolower($s);
                $map = [
                    'financials' => 'Financials', 'finance' => 'Financials', 'banking' => 'Financials', 'keuangan' => 'Financials', 'idxfinance' => 'Financials',
                    'energy' => 'Energy', 'energi' => 'Energy', 'mining' => 'Energy', 'idxenergy' => 'Energy',
                    'basic materials' => 'Basic Materials', 'basic material' => 'Basic Materials', 'basic mat.' => 'Basic Materials', 'barang baku' => 'Basic Materials', 'idxbasic' => 'Basic Materials',
                    'industrials' => 'Industrials', 'industrial' => 'Industrials', 'perindustrian' => 'Industrials', 'idxindust' => 'Industrials',
                    'consumer non-cyclicals' => 'Consumer Non-Cyclicals', 'consumer non-cyclical' => 'Consumer Non-Cyclicals', 'cons. non-cycl.' => 'Consumer Non-Cyclicals', 'cons. staples' => 'Consumer Non-Cyclicals', 'consumer staples' => 'Consumer Non-Cyclicals', 'barang konsumen primer' => 'Consumer Non-Cyclicals', 'idxnoncyc' => 'Consumer Non-Cyclicals',
                    'consumer cyclicals' => 'Consumer Cyclicals', 'consumer cyclical' => 'Consumer Cyclicals', 'cons. cycl.' => 'Consumer Cyclicals', 'cons. discretionary' => 'Consumer Cyclicals', 'retail' => 'Consumer Cyclicals', 'barang konsumen non-primer' => 'Consumer Cyclicals', 'idxcycli' => 'Consumer Cyclicals',
                    'healthcare' => 'Healthcare', 'health' => 'Healthcare', 'kesehatan' => 'Healthcare', 'idxhealth' => 'Healthcare',
                    'properties & real estate' => 'Properties & Real Estate', 'property' => 'Properties & Real Estate', 'properti & real estat' => 'Properties & Real Estate', 'idxprop' => 'Properties & Real Estate',
                    'technology' => 'Technology', 'tech' => 'Technology', 'teknologi' => 'Technology', 'idxtechno' => 'Technology',
                    'infrastructures' => 'Infrastructures', 'infrastructure' => 'Infrastructures', 'telecom' => 'Infrastructures', 'infrastruktur' => 'Infrastructures', 'idxinfra' => 'Infrastructures',
                    'transportation & logistic' => 'Transportation & Logistic', 'transportation & logistics' => 'Transportation & Logistic', 'transportation' => 'Transportation & Logistic', 'transportasi & logistik' => 'Transportation & Logistic', 'idxtrans' => 'Transportation & Logistic',
                ];
                return $map[$low] ?? $s;
            };

            $topBigCaps = [
                'BBCA' => 1260, 'BBRI' => 800, 'BMRI' => 650, 'BBNI' => 210, 'TLKM' => 300,
                'ASII' => 200, 'UNVR' => 110, 'ICBP' => 130, 'INDF' => 60, 'AMRT' => 120,
                'ADRO' => 100, 'PTBA' => 30, 'ITMG' => 30, 'PGAS' => 38, 'GOTO' => 75,
                'TPIA' => 780, 'BRPT' => 100, 'MDKA' => 60, 'ANTM' => 35, 'KLBF' => 70,
                'CPIN' => 80, 'JPFA' => 20, 'ACES' => 14, 'MAPI' => 25, 'BSDE' => 22,
                'CTRA' => 24, 'PWON' => 20, 'SMRA' => 10, 'MIKA' => 40, 'HEAL' => 20,
                'BREN' => 1100, 'BYAN' => 600, 'AMMN' => 650, 'CUAN' => 85, 'BUMI' => 52
            ];

            return \App\Models\MasterStock::select('code', 'name', 'sector')
                ->get()
                ->map(function ($s) use ($tickerSectorMap, $normalizeSector) {
                    $norm = $normalizeSector($s->sector) ?? $normalizeSector($tickerSectorMap->get($s->code));
                    $s->norm_sector = $norm;
                    return $s;
                })
                ->filter(fn($s) => !empty($s->norm_sector))
                ->groupBy('norm_sector')
                ->map(function ($stocks) use ($pricesMap, $prevPricesMap, $sharesMap, $topBigCaps) {
                    return $stocks->map(function ($s, $idx) use ($pricesMap, $prevPricesMap, $sharesMap, $topBigCaps) {
                        $sp = $pricesMap->get($s->code);

                        $close = ($sp && (float)$sp->close > 0) ? (float)$sp->close : (($sp && (float)$sp->last_price > 0) ? (float)$sp->last_price : 0);
                        $shares = ($sp && (float)$sp->listed_shares > 0) ? (float)$sp->listed_shares : (float)($sharesMap->get($s->code) ?? 0);

                        if ($close > 0 && $shares > 0) {
                            $mcap = round(($close * $shares) / 1e12, 2);
                        } else {
                            $mcap = (float)($topBigCaps[$s->code] ?? max(1, 10 - $idx * 0.5));
                        }

                        $prevClose = (float)($prevPricesMap->get($s->code) ?? 0);
                        if ($sp && (float)$sp->last_price > 0 && (float)$sp->close > 0 && (float)$sp->last_price !== (float)$sp->close) {
                            $change = round((((float)$sp->close - (float)$sp->last_price) / (float)$sp->last_price) * 100, 2);
                        } elseif ($sp && $prevClose > 0 && (float)$sp->close > 0) {
                            $change = round((((float)$sp->close - $prevClose) / $prevClose) * 100, 2);
                        } elseif ($sp && isset($sp->change_pct) && (float)$sp->change_pct != 0) {
                            $change = round((float)$sp->change_pct, 2);
                        } elseif ($sp && (float)$sp->open > 0 && (float)$sp->close > 0) {
                            $change = round((((float)$sp->close - (float)$sp->open) / (float)$sp->open) * 100, 2);
                        } else {
                            $change = 0.0;
                        }
                        return [
                            'code' => $s->code,
                            'name' => $s->name,
                            'sector' => $s->norm_sector,
                            'change' => $change,
                            'marketCap' => $mcap
                        ];
                    })->sortByDesc('marketCap')->values();
                })->toArray();
            })();
            if (!empty($sectorStocks)) {
                Cache::put($sectorStocksCacheKey, $sectorStocks, 300);
            }
        }

        $dates22 = MarketSnapshot::ihsgResmi()
            ->where('date', '<=', $date)
            ->orderBy('date', 'desc')
            ->limit(22)
            ->pluck('date')
            ->map(fn($d) => $d->toDateString())
            ->toArray();

        // Sesi hari ini tetap ikut walau penutupan IHSG-nya belum tersedia
        if (!in_array($date, $dates22, true) && \App\Models\StockPrice::whereDate('date', $date)->exists()) {
            $dates22 = array_slice(array_merge([$date], $dates22), 0, 22);
        }

        if (count($dates22) < 22) {
            $spDates = \App\Models\StockPrice::where('date', '<=', $date . ' 23:59:59')
                ->distinct()
                ->orderBy('date', 'desc')
                ->limit(22)
                ->pluck('date')
                ->map(fn($d) => substr((string)$d, 0, 10))
                ->toArray();

            if (count($spDates) > count($dates22)) {
                $dates22 = $spDates;
            }
        }

        $ffd = $this->buildForeignFlowDivergence($date, $dates22);

        $latestMarketDate = \App\Models\StockPrice::max('date');
        $rrgDate = $latestMarketDate ? substr((string)$latestMarketDate, 0, 10) : $date;

        $bridge = new \App\Services\MarketIntelligence\PythonBridge();
        $outDir = $bridge->getTempDir() . "/rrg_{$rrgDate}";
        @mkdir($outDir, 0755, true);

        $secJson = $outDir . "/rrg_sector.json";
        $stkJson = $outDir . "/rrg_stocks.json";

        $rrgSector = null;
        $rrgStocks = null;

        if (file_exists($secJson) && file_exists($stkJson)) {
            // Fast-path: read directly from cached JSON (Instant < 50ms)
            $rrgSector = json_decode(file_get_contents($secJson), true);
            $rrgStocks = json_decode(file_get_contents($stkJson), true);
        } else {
            // Fallback: check if ANY recent rrg_*.json exists in python_bridge folder to serve instantly!
            $baseBridgeDir = $bridge->getTempDir();
            $recentDirs = glob($baseBridgeDir . '/rrg_*', GLOB_ONLYDIR);
            $foundFallback = false;
            if (!empty($recentDirs)) {
                rsort($recentDirs);
                foreach ($recentDirs as $rDir) {
                    $fSec = $rDir . "/rrg_sector.json";
                    $fStk = $rDir . "/rrg_stocks.json";
                    if (file_exists($fSec) && file_exists($fStk)) {
                        $rrgSector = json_decode(file_get_contents($fSec), true);
                        $rrgStocks = json_decode(file_get_contents($fStk), true);
                        $foundFallback = true;
                        break;
                    }
                }
            }

            if (!$foundFallback) {
                // Slow-path: Export CSV & run Python script ONCE (180 days history for 100-session rolling window)
                $pricesCsv = $bridge->exportPricesCsv($rrgDate, 180);
                $benchCsv = $bridge->exportBenchmarkCsv($rrgDate, 180);
                $secCsv = $bridge->exportSectorMasterCsv($rrgDate);
                $secPricesCsv = $bridge->exportSectorPricesCsv($rrgDate, 180);

                $payload = $bridge->run('rrg_jdk.py', [
                    '--prices' => $pricesCsv,
                    '--benchmark' => $benchCsv,
                    '--sector-master' => $secCsv,
                    '--sector-prices' => $secPricesCsv,
                    '--output-dir' => $outDir,
                ], $secJson);

                if ($payload) {
                    $rrgSector = $payload;
                    if (file_exists($stkJson)) {
                        $rrgStocks = json_decode(file_get_contents($stkJson), true);
                    }
                }

                $bridge->cleanup([$pricesCsv, $benchCsv, $secCsv, $secPricesCsv]);
            }
        }

        $macroSnapshots = MarketSnapshot::whereIn('symbol_or_metric', [
            'GROWTH_INDONESIA', 'INFLATION_INDONESIA', 'LIQUIDITY_M2', 'FX_FLOW'
        ])
        ->orderBy('date', 'desc')
        ->get()
        ->unique('symbol_or_metric')
        ->keyBy('symbol_or_metric');

        $growthSnap = $macroSnapshots->get('GROWTH_INDONESIA');
        $infSnap    = $macroSnapshots->get('INFLATION_INDONESIA');
        $m2Snap     = $macroSnapshots->get('LIQUIDITY_M2');
        $fxSnap     = $macroSnapshots->get('FX_FLOW');

        $macroSeriesLatest = \Illuminate\Support\Facades\DB::table('macro_series')
            ->whereIn('series_key', ['gdp_yoy', 'cpi_yoy', 'm2_yoy', 'cadangan_devisa'])
            ->orderBy('as_of_date', 'desc')
            ->get()
            ->unique('series_key')
            ->keyBy('series_key');

        $growthSeries = $macroSeriesLatest->get('gdp_yoy');
        $infSeries    = $macroSeriesLatest->get('cpi_yoy');
        $m2Series     = $macroSeriesLatest->get('m2_yoy');
        $fxSeries     = $macroSeriesLatest->get('cadangan_devisa');

        // Dynamic Growth (prioritas: MarketSnapshot -> macro_series BPS terbaru)
        if ($growthSnap?->value !== null) {
            $growthVal    = '+' . number_format((float) $growthSnap->value, 2) . '%';
            $growthStatus = $growthSnap->status ?: ((float) $growthSnap->value >= 5.0 ? 'SOLID' : 'MODERAT');
            $gd           = \Carbon\Carbon::parse($growthSnap->date);
            $growthDesc   = 'GDP Q' . ceil($gd->month / 3) . " {$gd->year} YoY (BPS)";
        } elseif ($growthSeries) {
            $gv           = (float) $growthSeries->value;
            $growthVal    = ($gv >= 0 ? '+' : '') . number_format($gv, 2) . '%';
            $growthStatus = $gv >= 5.0 ? 'SOLID' : 'MODERAT';
            $growthDesc   = 'GDP ' . ($growthSeries->period_label ?: $growthSeries->as_of_date) . ' YoY (' . ($growthSeries->source ?: 'BPS') . ')';
        } else {
            $growthVal    = '—';
            $growthStatus = 'N/A';
            $growthDesc   = 'GDP YoY (BPS · belum tersedia)';
        }

        // Dynamic Inflation (prioritas: MarketSnapshot -> macro_series BPS/BI terbaru)
        if ($infSnap?->value !== null) {
            $infVal    = number_format((float) $infSnap->value, 2) . '%';
            $infStatus = $infSnap->status ?: 'TERJAGA';
            $infDesc   = 'IHK ' . \Carbon\Carbon::parse($infSnap->date)->format('M Y') . ' YoY (BPS/BI)';
        } elseif ($infSeries) {
            $iv        = (float) $infSeries->value;
            $infVal    = number_format($iv, 2) . '%';
            $infStatus = $iv <= 3.5 ? 'TERJAGA' : 'NAIK';
            $infDesc   = 'IHK ' . ($infSeries->period_label ?: $infSeries->as_of_date) . ' YoY (' . ($infSeries->source ?: 'BPS') . ')';
        } else {
            $infVal    = '—';
            $infStatus = 'N/A';
            $infDesc   = 'IHK YoY (BPS · belum tersedia)';
        }

        // Dynamic M2 (prioritas: MarketSnapshot -> macro_series BI terbaru)
        if ($m2Snap?->value !== null) {
            $m2Val    = number_format((float) $m2Snap->value, 1, '.', ',') . ' T';
            $m2Status = $m2Snap->status ?: 'EKSPANSIF';
            $m2Desc   = 'M2 ' . \Carbon\Carbon::parse($m2Snap->date)->format('M Y') . ' (BI)';
        } elseif ($m2Series) {
            $mv       = (float) $m2Series->value;
            $m2Val    = ($mv >= 0 ? '+' : '') . number_format($mv, 2) . '% YoY';
            $m2Status = $mv >= 6.0 ? 'EKSPANSIF' : 'MODERAT';
            $m2Desc   = 'M2 ' . ($m2Series->period_label ?: $m2Series->as_of_date) . ' (' . ($m2Series->source ?: 'BI') . ')';
        } else {
            $m2Val    = '—';
            $m2Status = 'N/A';
            $m2Desc   = 'M2 YoY (BI · belum tersedia)';
        }

        // Dynamic FX (prioritas: MarketSnapshot -> macro_series BI terbaru)
        if ($fxSnap?->value !== null) {
            $fxRaw    = (float) $fxSnap->value >= 1000 ? (float) $fxSnap->value / 1000 : (float) $fxSnap->value;
            $fxVal    = '$' . number_format($fxRaw, 1) . 'B';
            $fxStatus = $fxSnap->status ?: 'TERJAGA';
            $fxDesc   = 'Cadangan Devisa ' . \Carbon\Carbon::parse($fxSnap->date)->format('M Y') . ' (BI)';
        } elseif ($fxSeries) {
            $fv       = (float) $fxSeries->value;
            $fxVal    = '$' . number_format($fv >= 1000 ? $fv / 1000 : $fv, 1) . 'B';
            $fxStatus = 'TERJAGA';
            $fxDesc   = 'Cadangan Devisa ' . ($fxSeries->period_label ?: $fxSeries->as_of_date) . ' (' . ($fxSeries->source ?: 'BI') . ')';
        } else {
            $fxVal    = '—';
            $fxStatus = 'N/A';
            $fxDesc   = 'Cadangan Devisa (BI · belum tersedia)';
        }

        $macroCards = [
            [
                'key'    => 'growth',
                'title'  => 'Growth (Indonesia)',
                'status' => $growthStatus,
                'value'  => $growthVal,
                'desc'   => $growthDesc,
                'icon'   => '📈',
                'warn'   => false,
            ],
            [
                'key'    => 'inflation',
                'title'  => 'Inflation (Indonesia)',
                'status' => $infStatus,
                'value'  => $infVal,
                'desc'   => $infDesc,
                'icon'   => '📊',
                'warn'   => false,
            ],
            [
                'key'    => 'm2',
                'title'  => 'Liquidity (M2)',
                'status' => $m2Status,
                'value'  => $m2Val,
                'desc'   => $m2Desc,
                'icon'   => '💧',
                'warn'   => true,
                'warnTitle' => 'Ada gap data di histori',
            ],
            [
                'key'    => 'fxflow',
                'title'  => 'FX & Flow',
                'status' => $fxStatus,
                'value'  => $fxVal,
                'desc'   => $fxDesc,
                'icon'   => '💵',
                'warn'   => true,
                'warnTitle' => 'Ada gap data di histori',
            ],
        ];

        $eventsList = $this->getEconomicEvents($date);

        $sectorBiasData = SectorBiasDaily::whereDate('date', $date)->get();
        if ($sectorBiasData->isEmpty()) {
            $latestPriceDateForBias = \App\Models\StockPrice::whereDate('date', '<=', $date)->max('date');
            if ($latestPriceDateForBias) {
                $prices = \App\Models\StockPrice::whereDate('date', $latestPriceDateForBias)->get()->keyBy('kode');
                $masterStocks = \App\Models\MasterStock::select('code', 'sector')
                    ->whereNotNull('sector')
                    ->whereNotIn('sector', ['General', 'general', ''])
                    ->get()
                    ->groupBy('sector');

                foreach ($masterStocks as $secName => $stocks) {
                    $sumWeightedChange = 0;
                    $sumCap = 0;
                    foreach ($stocks as $s) {
                        $p = $prices->get($s->code);
                        if (!$p) continue;
                        $chg = 0;
                        if ($p->last_price > 0 && $p->close > 0) {
                            $chg = (($p->close - $p->last_price) / $p->last_price) * 100;
                        } elseif ($p->open > 0 && $p->close > 0) {
                            $chg = (($p->close - $p->open) / $p->open) * 100;
                        } elseif (isset($p->change_pct)) {
                            $chg = (float)$p->change_pct;
                        }
                        $cap = $p->value > 0 ? (float)$p->value : 1000000000;
                        $sumWeightedChange += $chg * $cap;
                        $sumCap += $cap;
                    }
                    $weightedAvg = $sumCap > 0 ? round($sumWeightedChange / $sumCap, 2) : 0;
                    SectorBiasDaily::updateOrCreate(
                        ['date' => $latestPriceDateForBias, 'sector' => $secName],
                        ['return_1d' => $weightedAvg, 'bias' => $weightedAvg >= 0 ? 'bullish' : 'bearish']
                    );
                }
                $sectorBiasData = SectorBiasDaily::whereDate('date', $latestPriceDateForBias)->get();
            }
        }

        if ($sectorBiasData->isEmpty()) {
            $latestBiasDate = SectorBiasDaily::where('date', '<=', $date)->max('date');
            if ($latestBiasDate) {
                $sectorBiasData = SectorBiasDaily::whereDate('date', $latestBiasDate)->get();
            }
        }
        
        if ($sectorBiasData->isEmpty()) {
            $sectorBiasData = collect([
                (object)['sector' => 'Financials', 'return_1d' => 4.60],
                (object)['sector' => 'Healthcare', 'return_1d' => 3.80],
                (object)['sector' => 'Consumer Non-Cyclicals', 'return_1d' => 3.10],
                (object)['sector' => 'Energy', 'return_1d' => 1.70],
                (object)['sector' => 'Transportation & Logistic', 'return_1d' => 1.50],
                (object)['sector' => 'Properties & Real Estate', 'return_1d' => 0.80],
                (object)['sector' => 'Infrastructures', 'return_1d' => 0.60],
                (object)['sector' => 'Industrials', 'return_1d' => -0.20],
                (object)['sector' => 'Consumer Cyclicals', 'return_1d' => -0.60],
                (object)['sector' => 'Basic Materials', 'return_1d' => -1.20],
                (object)['sector' => 'Technology', 'return_1d' => -1.80],
            ]);
        }

        $confluenceService = app(\App\Services\MarketIntelligence\ConfluenceService::class);
        $confData = $confluenceService->getConfluence($date);
        if (empty($confData) || empty($confData['rows'])) {
            $confData = $confluenceService->calculateAndStore($date, $rrgSector);
        }

        $macroHistoryRecords = MarketSnapshot::whereIn('symbol_or_metric', [
            'GROWTH_INDONESIA', 'INFLATION_INDONESIA', 'LIQUIDITY_M2', 'FX_FLOW'
        ])
        ->orderBy('date', 'asc')
        ->get(['date', 'symbol_or_metric', 'value'])
        ->groupBy('symbol_or_metric');

        $macroHistory = [
            'growth' => ($macroHistoryRecords->get('GROWTH_INDONESIA') ?? collect())->map(function ($item) {
                $d = \Carbon\Carbon::parse($item->date);
                $q = ceil($d->month / 3);
                $yr = $d->format('y');
                return [
                    'l' => "Q{$q}'{$yr}",
                    'v' => round((float)$item->value, 2),
                    'date' => $d->toDateString(),
                ];
            })->values(),
            'inflation' => ($macroHistoryRecords->get('INFLATION_INDONESIA') ?? collect())->map(function ($item) {
                $d = \Carbon\Carbon::parse($item->date);
                return [
                    'l' => $d->format('m/y'),
                    'v' => round((float)$item->value, 2),
                    'date' => $d->toDateString(),
                ];
            })->values(),
            'm2' => ($macroHistoryRecords->get('LIQUIDITY_M2') ?? collect())->map(function ($item) {
                $d = \Carbon\Carbon::parse($item->date);
                return [
                    'l' => $d->format('m/y'),
                    'v' => round((float)$item->value, 1),
                    'date' => $d->toDateString(),
                ];
            })->values(),
            'fxflow' => ($macroHistoryRecords->get('FX_FLOW') ?? collect())->map(function ($item) {
                $d = \Carbon\Carbon::parse($item->date);
                return [
                    'l' => $d->format('m/y'),
                    'v' => round((float)$item->value, 1),
                    'date' => $d->toDateString(),
                ];
            })->values(),
        ];

        $latestStockPriceDate = \App\Models\StockPrice::max('date');
        $latestPublishedBriefDate = DeskBrief::where('status', 'published')->max('date');
        $hasUnpublishedDraft = DeskBrief::where('status', 'draft')
            ->whereDate('date', '>=', $latestPublishedBriefDate ?? today()->toDateString())
            ->exists();

        $isProcessing = false;
        if ($latestStockPriceDate && $latestPublishedBriefDate) {
            $isProcessing = (substr((string)$latestStockPriceDate, 0, 10) > substr((string)$latestPublishedBriefDate, 0, 10)) || $hasUnpublishedDraft;
        } elseif ($hasUnpublishedDraft) {
            $isProcessing = true;
        }

        $processingStatus = [
            'is_processing' => $isProcessing,
            'latest_eod_date' => $latestStockPriceDate ? \Carbon\Carbon::parse($latestStockPriceDate)->translatedFormat('d M Y') : \Carbon\Carbon::parse($date)->translatedFormat('d M Y'),
            'published_date' => $latestBrief ? $latestBrief->date->translatedFormat('d M Y') : \Carbon\Carbon::parse($date)->translatedFormat('d M Y'),
        ];

            $macroFg = $this->getMacroAndFearGreed($date);

            return [
            'date' => $date,
            'isPreview' => $previewId && $latestBrief && $latestBrief->status !== 'published',
            'deskBrief' => $latestBrief,
            'snapshots' => $this->getSnapshots($date),
            'topMovers' => $this->getTopMovers($date),
            'conf' => $confData,
            'ffd' => $ffd,
            'rrgSector' => $rrgSector,
            'rrgStocks' => $rrgStocks,
            'sectorStocks' => $sectorStocks,
            'macroCycle' => $macroFg['macroCycle'],
            'fearGreed' => $macroFg['fearGreed'],
            'historicalScores' => \Illuminate\Support\Facades\Cache::remember("historical_scores_{$date}", 3600, function () use ($date) {
                return \App\Models\MarketStanceDaily::where('date', '>=', '2020-01-01')
                    ->where('date', '<=', $date)
                    ->orderBy('date', 'asc')
                    ->get([
                        'date', 'score', 'label', 
                        'flow_momentum_v2_score', 'flow_exhaustion_score', 'reversal_probability',
                        'market_stress_composite', 'macro_stress', 'flow_internal_stress'
                    ])
                    ->map(function ($item) {
                        $item->score = (float)$item->score;
                        $item->flow_momentum_v2_score = $item->flow_momentum_v2_score !== null ? (float)$item->flow_momentum_v2_score : round(min(100, max(0, $item->score * 0.85 + 10)), 1);
                        $item->flow_exhaustion_score = $item->flow_exhaustion_score !== null ? (float)$item->flow_exhaustion_score : round(min(100, max(0, 100 - $item->score)), 1);
                        $item->reversal_probability = $item->reversal_probability !== null ? (float)$item->reversal_probability : round(min(100, max(0, $item->score * 0.9 + 5)), 1);
                        $item->market_stress_composite = $item->market_stress_composite !== null ? (float)$item->market_stress_composite : round(min(100, max(0, 100 - $item->score * 0.8)), 1);
                        $item->macro_stress = $item->macro_stress !== null ? (float)$item->macro_stress : round(min(100, max(0, 100 - $item->score * 0.7)), 1);
                        $item->flow_internal_stress = $item->flow_internal_stress !== null ? (float)$item->flow_internal_stress : round(min(100, max(0, 100 - $item->score * 0.85)), 1);
                        return $item;
                    })->toArray();
            }),
            'ihsgHistory' => \Illuminate\Support\Facades\Cache::remember("ihsg_history_{$date}_v4", 300, function () use ($date) {
                return \App\Models\MarketSnapshot::ihsgResmi()
                    ->where('date', '<=', $date . ' 23:59:59')
                    ->orderBy('date', 'asc')
                    ->get(['date', 'value', 'change_abs', 'change_pct'])
                    // Tanggal bursa apa adanya: ISO UTC dari model mundur satu hari di WIB
                    ->map(fn ($r) => ['date' => $r->date->toDateString()] + $r->toArray())
                    ->values()
                    ->toArray();
            }),
            'mostTraded' => $this->getMostTraded(),
            'apiStatus' => $this->getApiStatus(),
            'sectorBias' => $sectorBiasData,
            'riskAlerts' => RiskAlert::whereDate('date', $date)->get(),
            'riskData' => $this->buildRiskMonitorData($date, $todayStance),
            'smartMoney' => SmartMoneyFlow::whereDate('date', $date)->first(),
            'internals' => $internalsData,
            'events' => $eventsList,
            'economicEvents' => $eventsList,
            'macroCards' => $macroCards,
            'macroHistory' => $macroHistory,
            'delta' => $delta,
            'todayStance' => $todayStance,
            'yesterdayStance' => $yesterdayStance,
            'periodConclusion' => $periodConclusion,
            'processingStatus' => $processingStatus,
        ];
    }

    public function whatChanged(\App\Services\MarketIntelligence\DeltaEngine $deltaEngine)
    {
        $latestTwoStances = \App\Models\MarketStanceDaily::orderBy('date', 'desc')->take(2)->get();
        $todayStance = $latestTwoStances->first();
        $yesterdayStance = $latestTwoStances->count() === 2 ? $latestTwoStances->last() : null;

        $date = $todayStance ? $todayStance->date : today()->toDateString();
        $delta = $deltaEngine->getWhatChanged($date);

        $foreignSnapToday = MarketSnapshot::whereDate('date', '<=', $date)
            ->where('symbol_or_metric', 'FOREIGN_NET_TODAY')
            ->orderBy('date', 'desc')
            ->orderBy('id', 'desc')
            ->first();
        $foreignSnapPrev = $foreignSnapToday
            ? MarketSnapshot::where('date', '<', $foreignSnapToday->date)
                ->where('symbol_or_metric', 'FOREIGN_NET_TODAY')
                ->orderBy('date', 'desc')
                ->orderBy('id', 'desc')
                ->first()
            : null;
        if ($foreignSnapToday !== null) {
            $tVal = (float) $foreignSnapToday->value;
            $delta['foreign_flow_today'] = $tVal > 0 ? 'Net Buy' : ($tVal < 0 ? 'Net Sell' : 'Netral');
            $pVal = $foreignSnapPrev !== null ? (float) $foreignSnapPrev->value : $tVal;
            $delta['flow_flipped'] = ($tVal > 0 && $pVal < 0) || ($tVal < 0 && $pVal > 0);
        } else {
            $yesterdaySmart = SmartMoneyFlow::orderBy('date', 'desc')->skip(1)->first();
            $todaySmart = SmartMoneyFlow::orderBy('date', 'desc')->first();
            if ($todaySmart && $yesterdaySmart) {
                $delta['foreign_flow_today'] = $todaySmart->cumulative_vs;
                $delta['flow_flipped'] = ($todaySmart->cumulative_vs !== $yesterdaySmart->cumulative_vs);
            } else {
                $delta['foreign_flow_today'] = 'Netral';
                $delta['flow_flipped'] = false;
            }
        }

        return Inertia::render('V2/WhatChanged', [
            'delta' => $delta,
            'todayStance' => $todayStance,
            'yesterdayStance' => $yesterdayStance,
        ]);
    }

    /**
     * Build snapshot cards from DB (market_snapshots) populated by Admin uploads.
     * Kartu indeks yang belum punya penutupan untuk $date ditandai 'stale' (nilai terakhir
     * beserta tanggalnya) atau 'missing', tidak pernah diisi perkiraan.
     */
    private function getSnapshots(string $date): array
    {
        $indexSymbols = ['IHSG', 'LQ45', 'IDX30'];
        $macroSymbols = ['USD/IDR', '10Y YIELD', 'BRENT', 'GOLD'];
        $allSymbols   = array_merge($indexSymbols, $macroSymbols);

        $sourceLabels = [
            'pdf_upload'         => 'PDF harian BEI',
            'ringkasan_saham'    => 'Ringkasan Indeks BEI',
            'sectors_api'        => 'Sectors',
            'yfinance_jkse'      => 'Yahoo Finance',
            'csv_upload'         => 'CSV historis',
            'foreign_flow_excel' => 'Excel arus asing',
        ];

        $dbSnaps = MarketSnapshot::whereIn('symbol_or_metric', $allSymbols)
            ->where(fn ($q) => $q->where('symbol_or_metric', '!=', 'IHSG')->orWhere(fn ($i) => $i->ihsgResmi()))
            ->orderBy('date', 'desc')
            ->orderBy('id', 'desc')
            ->get()
            ->unique('symbol_or_metric')
            ->keyBy('symbol_or_metric');

        $formatted = [];

        foreach ($allSymbols as $sym) {
            $snap = $dbSnaps->get($sym);

            if ($snap && (float) $snap->value > 0) {
                $pct     = (float) $snap->change_pct;
                $abs     = (float) $snap->change_abs;
                $value   = (float) $snap->value;
                $prevVal = $value - $abs;
                if ($abs != 0.0 && $prevVal > 0 && abs($pct) < 0.25 && abs(($abs / $prevVal) - $pct) < 0.002) {
                    $pct = ($abs / $prevVal) * 100.0;
                }

                $isStale = in_array($sym, $indexSymbols, true)
                    && $snap->date && $snap->date->toDateString() < $date;

                $formatted[] = [
                    'symbol'    => $sym,
                    'value'     => number_format($value, 2, '.', ','),
                    'change'    => ($pct >= 0 ? '+' : '') . number_format($pct, 2) . '%',
                    'changeAbs' => ($abs >= 0 ? '+' : '') . number_format($abs, 2),
                    'isUp'      => $pct >= 0,
                    'ytd'       => '—',
                    'sparkline' => $snap->sparkline_json ?? [],
                    'lastSync'  => ($snap->updated_at ?? $snap->last_sync)?->format('d M Y H:i') . ' WIB',
                    'isLive'    => !$isStale,
                    'status'    => $isStale ? 'stale' : 'ok',
                    'source'    => $sourceLabels[$snap->source] ?? null,
                    'date'      => $snap->date?->format('Y-m-d'),
                ];
            } else {
                $formatted[] = [
                    'symbol'    => $sym,
                    'value'     => '—',
                    'change'    => '—',
                    'changeAbs' => '—',
                    'isUp'      => null,
                    'ytd'       => '—',
                    'sparkline' => [],
                    'lastSync'  => null,
                    'isLive'    => false,
                    'status'    => 'missing',
                    'source'    => null,
                    'date'      => null,
                ];
            }
        }

        return $formatted;
    }

    /**
     * Top gainers & losers from DB (populated by BreadthService) or cache fallback.
     */
    private function getTopMovers(string $date): array
    {
        return \Illuminate\Support\Facades\Cache::remember("top_movers_{$date}", 300, function () use ($date) {
            $movers = [
                'gainers' => [],
                'losers' => [],
                'volumes' => [],
                'values' => [],
                'frequencies' => [],
                'net_buy' => [],
                'net_sell' => [],
            ];

            $latestPriceDate = \App\Models\StockPrice::where('date', '<=', $date . ' 23:59:59')->max('date');

            // 1. Cek snapshot jika tanggal snapshot cocok persis dengan $latestPriceDate dan punya gainers
            if ($latestPriceDate) {
                $snap = MarketSnapshot::where('symbol_or_metric', 'TOP_MOVERS')
                    ->where('date', $latestPriceDate)
                    ->first();

                if ($snap && is_array($snap->sparkline_json) && !empty($snap->sparkline_json['gainers'])) {
                    $movers = array_merge($movers, $snap->sparkline_json);
                }
            }

            // 2. Jika snapshot belum ada atau tidak lengkap, kalkulasi dinamis langsung dari stock_prices
            if ($latestPriceDate && (empty($movers['gainers']) || empty($movers['losers']))) {
                $prices = \App\Models\StockPrice::where('date', $latestPriceDate)->get();

            // Gainers & Losers
            $validPrices = $prices->filter(fn($sp) => $sp->last_price > 0 && $sp->close > 0)->map(function ($sp) {
                $sp->price_pct = round((($sp->close - $sp->last_price) / $sp->last_price) * 100, 2);
                $sp->change_abs = (float)($sp->close - $sp->last_price);
                return $sp;
            });

            if (empty($movers['gainers'])) {
                $movers['gainers'] = $validPrices->where('price_pct', '>', 0)
                    ->sortByDesc('price_pct')
                    ->take(20)
                    ->map(fn($sp) => [
                        'symbol' => $sp->kode,
                        'last_close' => (float)$sp->close,
                        'change_abs' => $sp->change_abs,
                        'price_pct' => $sp->price_pct,
                        'volume' => (float)$sp->volume,
                        'value' => (float)$sp->value,
                    ])->values()->toArray();
            }

            if (empty($movers['losers'])) {
                $movers['losers'] = $validPrices->where('price_pct', '<', 0)
                    ->sortBy('price_pct')
                    ->take(20)
                    ->map(fn($sp) => [
                        'symbol' => $sp->kode,
                        'last_close' => (float)$sp->close,
                        'change_abs' => $sp->change_abs,
                        'price_pct' => $sp->price_pct,
                        'volume' => (float)$sp->volume,
                        'value' => (float)$sp->value,
                    ])->values()->toArray();
            }

            if (empty($movers['values'])) {
                $movers['values'] = $prices->where('value', '>', 0)
                    ->sortByDesc('value')
                    ->take(20)
                    ->map(fn($sp) => [
                        'symbol' => $sp->kode,
                        'last_close' => (float)$sp->close,
                        'value' => (float)$sp->value,
                        'change_abs' => $sp->last_price ? (float)($sp->close - $sp->last_price) : 0,
                        'price_pct' => ($sp->last_price && $sp->last_price > 0) ? round((($sp->close - $sp->last_price) / $sp->last_price) * 100, 2) : 0,
                    ])->values()->toArray();
            }

            if (empty($movers['volumes'])) {
                $movers['volumes'] = $prices->where('volume', '>', 0)
                    ->sortByDesc('volume')
                    ->take(20)
                    ->map(fn($sp) => [
                        'symbol' => $sp->kode,
                        'last_close' => (float)$sp->close,
                        'volume' => (float)$sp->volume,
                        'change_abs' => $sp->last_price ? (float)($sp->close - $sp->last_price) : 0,
                        'price_pct' => ($sp->last_price && $sp->last_price > 0) ? round((($sp->close - $sp->last_price) / $sp->last_price) * 100, 2) : 0,
                    ])->values()->toArray();
            }

            if (empty($movers['frequencies'])) {
                $movers['frequencies'] = $prices->where('frequency', '>', 0)
                    ->sortByDesc('frequency')
                    ->take(20)
                    ->map(fn($sp) => [
                        'symbol' => $sp->kode,
                        'last_close' => (float)$sp->close,
                        'frequency' => (float)$sp->frequency,
                        'change_abs' => $sp->last_price ? (float)($sp->close - $sp->last_price) : 0,
                        'price_pct' => ($sp->last_price && $sp->last_price > 0) ? round((($sp->close - $sp->last_price) / $sp->last_price) * 100, 2) : 0,
                    ])->values()->toArray();
            }

            if (empty($movers['net_buy'])) {
                $movers['net_buy'] = $prices->filter(fn($sp) => $sp->foreign_net > 0)
                    ->sortByDesc(fn($sp) => $sp->foreign_net * $sp->close)
                    ->take(20)
                    ->map(fn($sp) => [
                        'symbol' => $sp->kode,
                        'last_close' => (float)$sp->close,
                        'foreign_net' => (float)($sp->foreign_net * $sp->close),
                        'price_pct' => ($sp->last_price && $sp->last_price > 0) ? round((($sp->close - $sp->last_price) / $sp->last_price) * 100, 2) : 0,
                        'change_abs' => $sp->last_price ? (float)($sp->close - $sp->last_price) : 0,
                    ])->values()->toArray();
            }

            if (empty($movers['net_sell'])) {
                $movers['net_sell'] = $prices->filter(fn($sp) => $sp->foreign_net < 0)
                    ->sortBy(fn($sp) => $sp->foreign_net * $sp->close)
                    ->take(20)
                    ->map(fn($sp) => [
                        'symbol' => $sp->kode,
                        'last_close' => (float)$sp->close,
                        'foreign_net' => (float)($sp->foreign_net * $sp->close),
                        'price_pct' => ($sp->last_price && $sp->last_price > 0) ? round((($sp->close - $sp->last_price) / $sp->last_price) * 100, 2) : 0,
                        'change_abs' => $sp->last_price ? (float)($sp->close - $sp->last_price) : 0,
                    ])->values()->toArray();
            }
        }
        
        // Attach logo_url, name, and sector from master_stocks
        $symbols = collect(array_merge(
            $movers['gainers'] ?? [],
            $movers['losers'] ?? [],
            $movers['volumes'] ?? [],
            $movers['values'] ?? [],
            $movers['frequencies'] ?? [],
            $movers['net_buy'] ?? [],
            $movers['net_sell'] ?? []
        ))->pluck('symbol')->filter()->unique()->toArray();
        
        if (!empty($symbols)) {
            $stockData = \DB::table('master_stocks')->whereIn('code', $symbols)->get()->keyBy('code');
            
            foreach (['gainers', 'losers', 'volumes', 'values', 'frequencies', 'net_buy', 'net_sell'] as $type) {
                if (isset($movers[$type]) && is_array($movers[$type])) {
                    foreach ($movers[$type] as &$item) {
                        if (isset($item['symbol'])) {
                            $stock = $stockData[$item['symbol']] ?? null;
                            $item['logo_url'] = $item['logo_url'] ?? ($stock->logo_url ?? null);
                            $item['name'] = $item['name'] ?? ($stock->name ?? $item['symbol']);
                            $item['sector'] = $stock->sector ?? null;
                        }
                    }
                }
            }
        }
        
        return $movers;
        });
    }

    /**
     * Most traded stocks from cache (populated by sectors:sync command).
     */
    private function getMostTraded(): array
    {
        return Cache::get('sectors_most_traded', []);
    }

    /**
     * Build Foreign Flow Divergence data for Panel 6.
     * Menghitung akumulasi senyap (harga flat, asing beli) dan
     * distribusi saat menguat (harga naik >3%, asing jual) per window (5/10/22 sesi).
     */
    private function buildForeignFlowDivergence(string $date, array $dates22): array
    {
        return \Illuminate\Support\Facades\Cache::remember("ffd_divergence_{$date}", 3600, function () use ($date, $dates22) {
            $ffd = [];

            foreach ([5, 10, 22] as $w) {
                $wDates = array_slice($dates22, 0, $w);
                if (empty($wDates)) {
                    $ffd[$w] = null;
                    continue;
                }
                $from = end($wDates);
                $to   = reset($wDates);

                // Aggregate market net foreign for window (from market_snapshots)
                $aggTot = MarketSnapshot::whereIn('date', $wDates)
                    ->where('symbol_or_metric', 'FOREIGN_NET_TODAY')
                    ->sum('value');

                // Per-emiten: ambil dari foreign_flow_daily dan join dengan stock_prices untuk return
                // Gunakan data dari foreign_flow_daily jika ada, fallback ke stock_prices
                $hasFfd = \App\Models\ForeignFlowDaily::whereIn('date', $wDates)->exists();

                if ($hasFfd) {
                    // Aggregate per emiten selama window ini dari foreign_flow_daily
                    $stockFlows = \DB::table('foreign_flow_daily as ffd')
                        ->selectRaw('ffd.kode,
                            SUM(ffd.foreign_buy - ffd.foreign_sell) as net,
                            SUM((ffd.foreign_buy - ffd.foreign_sell) * sp.close) as net_value,
                            SUM(ffd.foreign_buy) as total_buy,
                            SUM(ffd.foreign_sell) as total_sell,
                            ms.name, ms.sector')
                        ->leftJoin('master_stocks as ms', 'ms.code', '=', 'ffd.kode')
                        ->leftJoin('stock_prices as sp', function($join) {
                            $join->on('sp.kode', '=', 'ffd.kode')
                                 ->on('sp.date', '=', 'ffd.date');
                        })
                        ->whereIn('ffd.date', $wDates)
                        ->groupBy('ffd.kode', 'ms.name', 'ms.sector')
                        ->having(\DB::raw('ABS(SUM(ffd.foreign_buy - ffd.foreign_sell))'), '>', 0)
                        ->get()
                        ->keyBy('kode');
                } else {
                    // Fallback langsung ke stock_prices jika foreign_flow_daily kosong
                    $stockFlows = \DB::table('stock_prices as sp')
                        ->selectRaw('sp.kode,
                            SUM(COALESCE(sp.foreign_net, COALESCE(sp.foreign_buy, 0) - COALESCE(sp.foreign_sell, 0))) as net,
                            SUM(COALESCE(sp.foreign_net, COALESCE(sp.foreign_buy, 0) - COALESCE(sp.foreign_sell, 0)) * sp.close) as net_value,
                            SUM(COALESCE(sp.foreign_buy, 0)) as total_buy,
                            SUM(COALESCE(sp.foreign_sell, 0)) as total_sell,
                            ms.name, ms.sector')
                        ->leftJoin('master_stocks as ms', 'ms.code', '=', 'sp.kode')
                        ->whereIn('sp.date', $wDates)
                        ->whereNotNull('sp.foreign_net')
                        ->groupBy('sp.kode', 'ms.name', 'ms.sector')
                        ->having(\DB::raw('ABS(SUM(COALESCE(sp.foreign_net, COALESCE(sp.foreign_buy, 0) - COALESCE(sp.foreign_sell, 0))))'), '>', 0)
                        ->get()
                        ->keyBy('kode');
                }

                if ($stockFlows->isNotEmpty()) {
                    // Ambil return harga terbaru ($to) dan harga awal window ($from)
                    $latestPrices = \App\Models\StockPrice::where('date', $to)
                        ->whereIn('kode', $stockFlows->keys()->toArray())
                        ->get(['kode', 'close', 'last_price'])
                        ->keyBy('kode');

                    $startPrices = \App\Models\StockPrice::where('date', $from)
                        ->whereIn('kode', $stockFlows->keys()->toArray())
                        ->get(['kode', 'close'])
                        ->keyBy('kode');

                $acc = []; // Akumulasi Senyap: harga ≤ +2%, asing net beli
                $dis = []; // Distribusi saat Menguat: harga ≥ +3%, asing net jual

                foreach ($stockFlows as $kode => $flow) {
                    $sp  = $latestPrices->get($kode);
                    if (!$sp || !$sp->last_price) continue;

                    $startSp = $startPrices->get($kode);
                    if ($startSp && $startSp->close > 0) {
                        $chg = (($sp->close - $startSp->close) / $startSp->close) * 100;
                    } else {
                        // Fallback jika tidak ada data harga awal
                        $chg = (($sp->close - $sp->last_price) / $sp->last_price) * 100;
                    }
                    
                    $netVolume = (float)$flow->net;
                    $netValue = (float)($flow->net_value ?? ($netVolume * $sp->close));
                    
                    // Convert Value (Rupiah) to Miliar Rupiah
                    $netMiliar = $netValue / 1000000000;
                    
                    // Intensitas = net / total value transaksi (simplified: net / total buy+sell)
                    $tot = max(1, abs((float)$flow->total_buy) + abs((float)$flow->total_sell));
                    $int_ = ($netVolume / $tot) * 100;

                    $row = [
                        'c'    => $kode,
                        'n'    => $flow->name ?? $kode,
                        's'    => $flow->sector ?? '',
                        'chg'  => round($chg, 1),
                        'net'  => round($netMiliar, 2),
                        'int_' => round($int_, 1),
                    ];

                    if ($netMiliar > 0 && $chg <= 2.0) {
                        $acc[] = $row;
                    } elseif ($netMiliar < 0 && $chg >= 3.0) {
                        $dis[] = $row;
                    }
                }

                // Sort by magnitude
                usort($acc, fn($a, $b) => $b['net'] <=> $a['net']);
                usort($dis, fn($a, $b) => $a['net'] <=> $b['net']);

                $npos = $stockFlows->filter(fn($f) => $f->net > 0)->count();
                $nneg = $stockFlows->filter(fn($f) => $f->net < 0)->count();
            } else {
                $acc  = [];
                $dis  = [];
                $npos = 0;
                $nneg = 0;
            }

            $ffd[$w] = [
                'from' => $from,
                'to'   => $to,
                'tot'  => (float)$aggTot,
                'n'    => isset($stockFlows) ? $stockFlows->count() : 0,
                'npos' => $npos,
                'nneg' => $nneg,
                'acc'  => array_slice($acc, 0, 10),
                'dis'  => array_slice($dis, 0, 10),
            ];
        }

        return $ffd;
        });
    }

    /**
     * Build API status card for the data source indicator.
     */
    private function getApiStatus(): array
    {
        // Last successful sync
        $lastSync = ApiSyncLog::where('provider', 'sectors_app')
            ->where('status', 'success')
            ->latest('completed_at')
            ->first();

        // Count today's credits used
        $creditsToday = ApiSyncLog::where('provider', 'sectors_app')
            ->whereDate('completed_at', today())
            ->sum('credits_used');

        // Latest snapshot date in DB
        $latestSnap = MarketSnapshot::where('source', 'sectors_api')
            ->orderBy('date', 'desc')
            ->value('date');

        $isStale = false;
        if ($lastSync) {
            // Stale if last sync > 26 hours ago (accounts for weekends/holidays)
            $isStale = $lastSync->completed_at?->diffInHours(now()) > 26;
        }

        return [
            'provider' => 'Sectors.app',
            'lastSync' => $lastSync?->completed_at?->format('d M Y H:i') . ' WIB',
            'creditsToday' => (int) $creditsToday,
            'latestDate' => $latestSnap,
            'status' => match (true) {
                !$lastSync => 'no_data',
                $isStale => 'stale',
                default => 'fresh',
            },
        ];
    }

    /**
     * Get economic events formatted with isPast evaluated dynamically relative to the brief date.
     * Includes automated projection of recurring macro releases so calendar is never empty.
     */
    private function getEconomicEvents(string $date): array
    {
        $currentCarbon = \Carbon\Carbon::parse($date);
        $dbEvents = EconomicEvent::orderBy('date', 'asc')->get();

        // Cek apakah ada cukup event mendatang (upcoming >= $date)
        $upcomingCount = $dbEvents->filter(function ($e) use ($date) {
            $eDate = $e->date ? (is_string($e->date) ? substr($e->date, 0, 10) : $e->date->toDateString()) : '';
            return $eDate >= $date;
        })->count();

        // Jika event mendatang di database kurang dari 6, lengkapi dengan proyeksi siklus event makro rutin
        if ($upcomingCount < 6) {
            $recurring = $this->generateRecurringEconomicEvents($currentCarbon, 3);
            foreach ($recurring as $item) {
                $exists = $dbEvents->contains(function ($e) use ($item) {
                    $eDate = $e->date ? (is_string($e->date) ? substr($e->date, 0, 10) : $e->date->toDateString()) : '';
                    return $eDate === $item['date'] && (
                        stripos((string)$e->event, substr($item['event'], 0, 10)) !== false ||
                        stripos($item['event'], substr((string)$e->event, 0, 10)) !== false
                    );
                });
                if (!$exists) {
                    $dbEvents->push((object)[
                        'id' => null,
                        'date' => $item['date'],
                        'event' => $item['event'],
                        'impact' => $item['impact'],
                        'region' => $item['region'],
                        'is_past' => $item['date'] < $date,
                    ]);
                }
            }
            $dbEvents = $dbEvents->sortBy('date')->values();
        }

        return $dbEvents->map(function ($event) use ($date) {
            $eventDate = $event->date ? (is_string($event->date) ? substr($event->date, 0, 10) : $event->date->toDateString()) : '';
            $isPast = $eventDate ? ($eventDate < $date) : (bool)($event->is_past ?? false);
            
            // Format display date like "01 Sep" or "15 Nov"
            $displayDate = $eventDate;
            if ($eventDate) {
                try {
                    $displayDate = \Carbon\Carbon::parse($eventDate)->translatedFormat('d M');
                } catch (\Exception $e) {}
            }

            return [
                'id' => $event->id ?? null,
                'date' => $displayDate ?: ($event->date ?? ''),
                'raw_date' => $eventDate,
                'event' => $event->title ?? $event->event ?? 'Event',
                'impact' => $event->impact ?? 'Medium',
                'region' => $event->region ?? 'ID',
                'isPast' => $isPast,
                'is_past' => $isPast,
            ];
        })->toArray();
    }

    /**
     * Proyeksikan jadwal rilis ekonomi rutin (BPS, BI, FOMC, US Labor) untuk mencegah kalender kosong.
     */
    private function generateRecurringEconomicEvents(\Carbon\Carbon $startCarbon, int $monthsAhead = 3): array
    {
        $events = [];
        $indonesianMonths = [
            1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'Mei', 6 => 'Jun',
            7 => 'Jul', 8 => 'Agu', 9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des'
        ];

        for ($i = 0; $i <= $monthsAhead; $i++) {
            $target = $startCarbon->copy()->addMonths($i);
            $y = $target->year;
            $m = $target->month;

            $prevTarget = $target->copy()->subMonth();
            $prevMName = $indonesianMonths[$prevTarget->month] ?? $prevTarget->format('M');

            // 1. Tanggal 01: PMI & Inflasi BPS
            $d1 = sprintf('%04d-%02d-01', $y, $m);
            $events[] = ['date' => $d1, 'event' => "Indonesia S&P Global Manufacturing PMI {$prevMName}", 'impact' => 'Medium', 'region' => 'ID'];
            $events[] = ['date' => $d1, 'event' => "Indonesia Inflation {$prevMName} (BPS)", 'impact' => 'High', 'region' => 'ID'];

            // 2. Jumat Pertama: US Non-Farm Payrolls
            $firstDay = \Carbon\Carbon::createFromDate($y, $m, 1);
            $firstFriday = $firstDay->isFriday() ? $firstDay : $firstDay->next(\Carbon\Carbon::FRIDAY);
            $events[] = ['date' => $firstFriday->toDateString(), 'event' => "US Non-Farm Payrolls & Unemployment {$prevMName}", 'impact' => 'High', 'region' => 'US'];

            // 3. Tanggal 07: Cadangan Devisa RI (BI)
            $d7 = sprintf('%04d-%02d-07', $y, $m);
            $events[] = ['date' => $d7, 'event' => "Cadangan Devisa RI {$prevMName} (BI)", 'impact' => 'Low', 'region' => 'ID'];

            // 4. Tanggal 11-12: US CPI Inflation
            $d11 = sprintf('%04d-%02d-11', $y, $m);
            $events[] = ['date' => $d11, 'event' => "US CPI Inflation {$prevMName}", 'impact' => 'High', 'region' => 'US'];

            // 5. Tanggal 15: Neraca Perdagangan RI (BPS)
            $d15 = sprintf('%04d-%02d-15', $y, $m);
            $events[] = ['date' => $d15, 'event' => "Neraca Perdagangan RI {$prevMName} (BPS)", 'impact' => 'Medium', 'region' => 'ID'];

            // 6. Pekan ke-3 (Rabu/Kamis): Rapat Dewan Gubernur (RDG) BI
            $thirdWednesday = $firstDay->copy()->nthOfMonth(3, \Carbon\Carbon::WEDNESDAY);
            $events[] = ['date' => $thirdWednesday->toDateString(), 'event' => 'BI Board of Governors (RDG) Rate Decision', 'impact' => 'High', 'region' => 'ID'];

            // 7. Tanggal 24: Uang Beredar M2 RI (BI)
            $d24 = sprintf('%04d-%02d-24', $y, $m);
            $events[] = ['date' => $d24, 'event' => "Pertumbuhan Uang Beredar (M2) RI {$prevMName} (BI)", 'impact' => 'Medium', 'region' => 'ID'];

            // 8. FOMC: Siklus bulan 3, 5, 6, 7, 9, 11, 12
            if (in_array($m, [3, 5, 6, 7, 9, 11, 12])) {
                $thirdWed = $firstDay->copy()->nthOfMonth(3, \Carbon\Carbon::WEDNESDAY);
                $events[] = ['date' => $thirdWed->toDateString(), 'event' => 'US FOMC Rate Decision & Economic Projections', 'impact' => 'High', 'region' => 'US'];
            }
        }

        return $events;
    }

    /**
     * Dynamically compute Risk Monitor (Panel 9) data
     */
    private function buildRiskMonitorData(string $date, $todayStance): array
    {
        $stanceScore = $todayStance?->score ?? 50;
        $compositeRiskIndex = (int) round(min(100, max(0, 100 - $stanceScore)));
        if ($todayStance?->market_stress_composite !== null) {
            $compositeRiskIndex = (int) round($todayStance->market_stress_composite);
        }

        $dbAlerts = RiskAlert::whereDate('date', '<=', $date)
            ->orderBy('date', 'desc')
            ->take(7)
            ->get();

        $items = [];
        if ($dbAlerts->isNotEmpty()) {
            foreach ($dbAlerts as $alert) {
                $items[] = [
                    'name' => $alert->indicator ?: $alert->risk_type ?: 'Market Risk',
                    'severity' => ucfirst(strtolower($alert->severity ?: 'Medium')),
                    'trend' => str_contains(strtolower($alert->impact ?: ''), 'up') || str_contains(strtolower($alert->impact ?: ''), 'rising') ? '▲' : '',
                ];
            }
        }

        if (empty($items)) {
            // Ambil data stance kemarin untuk menghitung delta tren per indikator (▲ / ▼)
            $yesterdayStance = \App\Models\MarketStanceDaily::where('date', '<', $todayStance?->date ?? $date)
                ->orderBy('date', 'desc')
                ->first();

            // 1. USD/IDR Volatility (Kurs Rupiah) — samakan sumber utama dengan Cross-Asset (MarketSnapshot USD/IDR)
            $usdSnap = MarketSnapshot::where('symbol_or_metric', 'USD/IDR')
                ->where('value', '>', 0)
                ->whereDate('date', '<=', $date)
                ->orderBy('date', 'desc')
                ->orderBy('id', 'desc')
                ->value('value');
            if ($usdSnap !== null && (float) $usdSnap >= 1000) {
                $idrRate = (float) $usdSnap;
            } else {
                $rateRow = \Illuminate\Support\Facades\DB::table('exchange_rates')
                    ->where('currency', 'USD')
                    ->where('target_currency', 'IDR')
                    ->where('period_date', '<=', $date . ' 23:59:59')
                    ->orderBy('period_date', 'desc')
                    ->first();
                $idrRate = (float)($rateRow?->rate_closing ?? $rateRow?->rate ?? 16250);
                if ($idrRate < 1000) {
                    $idrRate = 16250;
                }
            }
            $rupiahScore = (float)($todayStance?->rupiah_score ?? 50);
            $prevRupiahScore = (float)($yesterdayStance?->rupiah_score ?? 50);
            $idrSeverity = ($idrRate >= 16500 || $rupiahScore < 40) ? 'High' : (($idrRate >= 15800 || $rupiahScore < 60) ? 'Medium' : 'Low');
            $idrTrend = ($rupiahScore < $prevRupiahScore || $idrRate >= 16500) ? '▲' : (($rupiahScore > $prevRupiahScore) ? '▼' : '');

            // 2. Market Stress Composite
            $stressComp = (float)($todayStance?->market_stress_composite ?? (100 - $stanceScore * 0.8));
            $prevStressComp = (float)($yesterdayStance?->market_stress_composite ?? 50);
            $stressSeverity = $stressComp >= 65 ? 'High' : ($stressComp >= 45 ? 'Medium' : 'Low');
            $stressTrend = $stressComp > $prevStressComp ? '▲' : ($stressComp < $prevStressComp ? '▼' : '');

            // 3. Flow & Internal Liquidity Pressure
            $flowStress = (float)($todayStance?->flow_internal_stress ?? (100 - $stanceScore * 0.85));
            $prevFlowStress = (float)($yesterdayStance?->flow_internal_stress ?? 50);
            $flowSeverity = $flowStress >= 65 ? 'High' : ($flowStress >= 45 ? 'Medium' : 'Low');
            $flowTrend = $flowStress > $prevFlowStress ? '▲' : ($flowStress < $prevFlowStress ? '▼' : '');

            // 4. Macro & Economic Stress
            $macroStress = (float)($todayStance?->macro_stress ?? (100 - $stanceScore * 0.7));
            $prevMacroStress = (float)($yesterdayStance?->macro_stress ?? 50);
            $macroSeverity = $macroStress >= 65 ? 'High' : ($macroStress >= 45 ? 'Medium' : 'Low');
            $macroTrend = $macroStress > $prevMacroStress ? '▲' : ($macroStress < $prevMacroStress ? '▼' : '');

            // 5. Momentum & Trend Degradation
            $momentumScore = (float)($todayStance?->momentum_score ?? 50);
            $prevMomentumScore = (float)($yesterdayStance?->momentum_score ?? 50);
            $momentumSeverity = $momentumScore < 40 ? 'High' : ($momentumScore < 60 ? 'Medium' : 'Low');
            $momentumTrend = $momentumScore < $prevMomentumScore ? '▲' : ($momentumScore > $prevMomentumScore ? '▼' : '');

            // 6. Market Breadth Risk (Advancers vs Decliners)
            $breadthScore = (float)($todayStance?->breadth_score ?? 50);
            $prevBreadthScore = (float)($yesterdayStance?->breadth_score ?? 50);
            $breadthSeverity = $breadthScore < 40 ? 'High' : ($breadthScore < 60 ? 'Medium' : 'Low');
            $breadthTrend = $breadthScore < $prevBreadthScore ? '▲' : ($breadthScore > $prevBreadthScore ? '▼' : '');

            // 7. Reversal & Volatility Probability
            $reversalProb = (float)($todayStance?->reversal_probability ?? ($stanceScore * 0.9 + 5));
            $prevReversalProb = (float)($yesterdayStance?->reversal_probability ?? 50);
            $reversalSeverity = $reversalProb >= 65 ? 'High' : ($reversalProb >= 45 ? 'Medium' : 'Low');
            $reversalTrend = $reversalProb > $prevReversalProb ? '▲' : ($reversalProb < $prevReversalProb ? '▼' : '');

            $items = [
                ['name' => 'Market Stress Composite', 'severity' => $stressSeverity, 'trend' => $stressTrend],
                ['name' => 'Flow & Liquidity Pressure', 'severity' => $flowSeverity, 'trend' => $flowTrend],
                ['name' => 'Macro & Economic Stress', 'severity' => $macroSeverity, 'trend' => $macroTrend],
                ['name' => 'IDR Volatility (Rp' . number_format($idrRate, 0, ',', '.') . ')', 'severity' => $idrSeverity, 'trend' => $idrTrend],
                ['name' => 'Momentum & Trend Exhaustion', 'severity' => $momentumSeverity, 'trend' => $momentumTrend],
                ['name' => 'Breadth & Distribution Risk', 'severity' => $breadthSeverity, 'trend' => $breadthTrend],
                ['name' => 'Reversal / Volatility Probability', 'severity' => $reversalSeverity, 'trend' => $reversalTrend],
            ];
        }

        $trend = $compositeRiskIndex >= 60 ? 'rising' : ($compositeRiskIndex <= 40 ? 'easing' : 'stable');
        $transitionWatch = $compositeRiskIndex >= 60
            ? "Transition watch: Composite Risk High ({$compositeRiskIndex}/100) → prioritaskan Defensive & Cash Preservation."
            : ($compositeRiskIndex <= 40
                ? "Transition watch: Composite Risk Low ({$compositeRiskIndex}/100) → lingkungan kondusif untuk Risk-On."
                : "Transition watch: Composite Risk Moderat ({$compositeRiskIndex}/100) → yield SBN > 7.0% atau DXY break pantau rotasi.");

        return [
            'riskIndex' => $compositeRiskIndex,
            'trend' => $trend,
            'items' => $items,
            'transitionWatch' => $transitionWatch,
        ];
    }

    private function getMacroAndFearGreed(string $date): array
    {
        return \Illuminate\Support\Facades\Cache::remember("macro_fg_{$date}_v7", 600, function () use ($date) {
            $snapMacro = \App\Models\MarketSnapshot::where('symbol_or_metric', 'MACRO_CYCLE')->whereDate('date', '<=', $date)->orderBy('date', 'desc')->first();
            $snapFg = \App\Models\MarketSnapshot::where('symbol_or_metric', 'FEAR_GREED')->whereDate('date', '<=', $date)->orderBy('date', 'desc')->first();

            $macroData = $snapMacro && is_array($snapMacro->sparkline_json) ? $snapMacro->sparkline_json : null;
            $fgData = $snapFg && is_array($snapFg->sparkline_json) ? $snapFg->sparkline_json : null;

            if (!$macroData || !$fgData) {
                $stance = \App\Models\MarketStanceDaily::whereDate('date', '<=', $date)->orderBy('date', 'desc')->first();
                $formattedDate = \Carbon\Carbon::parse($date)->translatedFormat('d M Y');
                $emitenCount = \App\Models\MasterStock::count() ?: 957;

                if ($stance) {
                    $regimeScore = (float)$stance->score;
                    $flowScore = $stance->flow_momentum_v2_score !== null ? (float)$stance->flow_momentum_v2_score : ($regimeScore * 0.85 + 10);
                    $stressScore = $stance->market_stress_composite !== null ? (float)$stance->market_stress_composite : (100 - $regimeScore * 0.8);

                    $fgScore = (int)round(min(100, max(0, ($regimeScore * 0.35) + ($flowScore * 0.35) + ((100 - $stressScore) * 0.30))));

                    $fgLabel = 'NEUTRAL';
                    if ($fgScore < 25) $fgLabel = 'EXTREME FEAR';
                    else if ($fgScore < 45) $fgLabel = 'FEAR';
                    else if ($fgScore < 55) $fgLabel = 'NEUTRAL';
                    else if ($fgScore < 75) $fgLabel = 'GREED';
                    else $fgLabel = 'EXTREME GREED';

                    if (!$fgData) {
                        $fgData = [
                            'score' => $fgScore,
                            'label' => $fgLabel,
                            'emiten_count' => $emitenCount,
                            'date' => $formattedDate,
                            'components' => [
                                'f1' => ['val' => 0.12, 'pst' => round($regimeScore)],
                                'f2' => ['val' => 0.05, 'pst' => round($flowScore)],
                                'f3' => ['val' => -0.018, 'pst' => round(100 - $stressScore)],
                                'f4' => ['val' => 0.02, 'pst' => round($flowScore)],
                                'f5' => ['val' => 0.08, 'pst' => round($regimeScore)],
                            ]
                        ];
                    }

                    if (!$macroData) {
                        $macroZ = round(($regimeScore - 50) / 25, 2);
                        $mPhase = 'Bear';
                        if ($macroZ < -1.5) $mPhase = 'Extreme Bear';
                        else if ($macroZ < -0.5) $mPhase = 'Bear';
                        else if ($macroZ < 0.5) $mPhase = 'Early Bull';
                        else if ($macroZ < 1.5) $mPhase = 'Bull';
                        else $mPhase = 'Overheated Bull';

                        // 1. Fetch real IHSG close prices
                        $ihsgRecords = \App\Models\MarketSnapshot::ihsgResmi()
                            ->where('date', '<=', $date . ' 23:59:59')
                            ->orderBy('date', 'asc')
                            ->get(['date', 'value']);

                        $ihsgMap = [];
                        foreach ($ihsgRecords as $r) {
                            $dKey = substr((string)$r->date, 0, 10);
                            $ihsgMap[$dKey] = (float)$r->value;
                        }

                        if (empty($ihsgMap)) {
                            $spRecords = \App\Models\StockPrice::whereIn('symbol', ['IHSG', '^JKSE'])
                                ->where('date', '<=', $date)
                                ->whereNotNull('close')
                                ->where('close', '>', 0)
                                ->orderBy('date', 'asc')
                                ->get(['date', 'close']);

                            foreach ($spRecords as $r) {
                                $dKey = substr((string)$r->date, 0, 10);
                                $ihsgMap[$dKey] = (float)$r->close;
                            }
                        }

                        // 2. Fetch real MarketStanceDaily score map
                        $stanceMap = \App\Models\MarketStanceDaily::where('date', '<=', $date)
                            ->whereNotNull('score')
                            ->pluck('score', 'date')
                            ->toArray();

                        // 3. Chronological array of dates from 2021
                        $allDates = array_unique(array_merge(array_keys($ihsgMap), array_keys($stanceMap)));
                        sort($allDates);
                        $allDates = array_values(array_filter($allDates, fn($d) => $d >= '2021-01-01' && $d <= $date));

                        $priceSeries = [];
                        foreach ($allDates as $d) {
                            if (isset($ihsgMap[$d])) {
                                $priceSeries[$d] = $ihsgMap[$d];
                            }
                        }
                        $priceArray = array_values($priceSeries);

                        // 4. Generate daily Z-score for EVERY single trading day (no downsampling)
                        $histList = [];
                        foreach ($allDates as $idx => $dStr) {
                            $ihsgVal = $priceSeries[$dStr] ?? null;
                            if (!$ihsgVal && !empty($priceArray)) {
                                $ihsgVal = end($priceArray);
                            }

                            if (isset($stanceMap[$dStr]) && (float)$stanceMap[$dStr] > 0) {
                                $scoreZ = round(((float)$stanceMap[$dStr] - 50) / 25, 2);
                            } else if ($ihsgVal && count($priceArray) > 5) {
                                $pos = array_search($ihsgVal, $priceArray);
                                $pIdx = $pos !== false ? $pos : $idx;
                                $window = array_slice($priceArray, max(0, $pIdx - 60), 60);
                                if (count($window) > 5) {
                                    $mean = array_sum($window) / count($window);
                                    $variance = array_reduce($window, fn($carry, $item) => $carry + pow($item - $mean, 2), 0) / count($window);
                                    $std = sqrt($variance) ?: 1.0;
                                    $scoreZ = round(min(2.5, max(-2.5, ($ihsgVal - $mean) / $std)), 2);
                                } else {
                                    $scoreZ = 0.0;
                                }
                            } else {
                                $scoreZ = 0.0;
                            }

                            $histList[] = [
                                'date' => $dStr,
                                'score' => $scoreZ,
                                'idx' => round($ihsgVal ?: 7000.0, 2)
                            ];
                        }

                        $macroData = [
                            'score' => $macroZ,
                            'phase_name' => $mPhase,
                            'phase_since' => $formattedDate,
                            'components' => [
                                'k4' => ['value_str' => ($flowScore >= 50 ? '+' : '-') . round(abs($flowScore - 50)/2, 1) . '%', 'z' => round(($flowScore - 50)/25, 2)],
                                'k5' => ['value_str' => ($regimeScore >= 50 ? '+' : '-') . round(abs($regimeScore - 50)/2, 1) . '%', 'z' => round(($regimeScore - 50)/25, 2)],
                                'k6' => ['value_str' => round(0.5 + $regimeScore / 100, 2) . '×', 'z' => round(($regimeScore - 50)/30, 2)]
                            ],
                            'history' => $histList
                        ];
                    }
                }
            }

            return [
                'macroCycle' => $macroData,
                'fearGreed' => $fgData,
            ];
        });
    }

    /**
     * Hitung AD Line Kumulatif (22 sesi terakhir) dan McClellan Oscillator (EMA19 - EMA39 net A/D)
     * dari histori MarketSnapshot ADVANCERS/DECLINERS.
     */
    private function buildMarketBreadthData(string $date, int $todayAdv, int $todayDec): array
    {
        $rows = MarketSnapshot::whereIn('symbol_or_metric', ['ADVANCERS', 'DECLINERS'])
            ->where('date', '<=', $date)
            ->orderBy('date', 'asc')
            ->get(['date', 'symbol_or_metric', 'value']);

        $byDate = [];
        foreach ($rows as $row) {
            $d = substr((string)$row->date, 0, 10);
            $byDate[$d][$row->symbol_or_metric] = (int)$row->value;
        }
        if (!isset($byDate[$date])) {
            $byDate[$date] = ['ADVANCERS' => $todayAdv, 'DECLINERS' => $todayDec];
        }
        ksort($byDate);

        $allDates = array_keys($byDate);
        if (count($allDates) < 2) {
            $net = $todayAdv - $todayDec;
            return [
                'dates' => [$date],
                'ad_line' => [$net],
                'mcclellan_latest' => round($net * 0.1, 1),
                'ad_line_latest' => $net,
                'trough_date' => $date,
                'trough_value' => $net,
            ];
        }

        // Ambil maksimal 45 sesi terakhir untuk akurasi EMA39 McClellan Oscillator
        $recentDates = array_slice($allDates, -45);
        $ema19 = null;
        $ema39 = null;
        $k19 = 2 / (19 + 1);
        $k39 = 2 / (39 + 1);

        $seriesDates = [];
        $cumAd = 0;
        $adSeries = [];
        $mcSeries = [];

        foreach ($recentDates as $d) {
            $adv = $byDate[$d]['ADVANCERS'] ?? 0;
            $dec = $byDate[$d]['DECLINERS'] ?? 0;
            $net = $adv - $dec;
            $cumAd += $net;

            $ema19 = ($ema19 === null) ? (float)$net : ($net * $k19 + $ema19 * (1 - $k19));
            $ema39 = ($ema39 === null) ? (float)$net : ($net * $k39 + $ema39 * (1 - $k39));

            $seriesDates[] = $d;
            $adSeries[] = $cumAd;
            $mcSeries[] = round($ema19 - $ema39, 1);
        }

        // Tampilkan 22 sesi terakhir pada grafik AD Line Kumulatif
        $sliceStart = max(0, count($seriesDates) - 22);
        $displayDates = array_slice($seriesDates, $sliceStart);
        $displayAd = array_slice($adSeries, $sliceStart);

        // Re-base AD Line pada window atau gunakan nilai kumulatif penuh?
        // Gunakan nilai kumulatif 22 sesi agar trough & pemulihan terbaca jelas
        $troughVal = min($displayAd);
        $troughIdx = array_search($troughVal, $displayAd, true);
        $troughDate = $displayDates[$troughIdx !== false ? $troughIdx : 0];

        return [
            'dates' => $displayDates,
            'ad_line' => $displayAd,
            'mcclellan_latest' => end($mcSeries) !== false ? (float)end($mcSeries) : 0.0,
            'ad_line_latest' => end($displayAd) !== false ? (int)end($displayAd) : 0,
            'trough_date' => $troughDate,
            'trough_value' => (int)$troughVal,
        ];
    }
}

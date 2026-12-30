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
    protected $signature = 'terminal:build-data 
                            {--ticker= : Filter ticker emiten spesifik (misal: ACES)} 
                            {--tab=all : Filter modul/tab spesifik (all, fundamental, risk, flow, core)} 
                            {--force : Paksa rebuild ulang}';

    /** @var array<string, int> kode emiten yang xlsx-nya dalam dolar */
    protected array $pelaporDolar = [];
    private ?array $kolomRingkasan = null;

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Rebuild dataset Avenir Terminal secara modular per-tab dari tabel database emiten_financials, stock_prices, dan broker_summaries';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        ini_set('memory_limit', '-1');
        if (function_exists('gc_enable')) gc_enable();
        DB::connection()->disableQueryLog();

        $targetTab = strtolower(trim($this->option('tab') ?? 'all'));
        $targetTicker = strtoupper(trim($this->option('ticker') ?? ''));

        $this->info("Memulai generasi dataset Avenir Terminal (Modul: [{$targetTab}], Ticker: [" . ($targetTicker ?: 'ALL') . "])...");

        $dataPath = storage_path('app/terminal/avenir-terminal-data.js');
        $tickerDataDir = storage_path('app/terminal/terminal-data');
        if (!file_exists($tickerDataDir)) @mkdir($tickerDataDir, 0755, true);
        $extStorageDir = storage_path('app/terminal');
        if (!file_exists($extStorageDir)) @mkdir($extStorageDir, 0755, true);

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
                $codeClean = strtoupper(trim(str_replace('.JK', '', $mCode)));
                if (empty($codeClean) || str_starts_with($codeClean, '^') || $codeClean === 'IHSG') {
                    continue;
                }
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

        $masterStocksQuery = MasterStock::whereNotNull('code')
            ->where('code', 'not like', '^%')
            ->where('code', '!=', 'IHSG');
        if (!empty($targetTicker)) {
            $masterStocksQuery->where('code', $targetTicker);
        }
        $masterStocks = $masterStocksQuery->orderBy('code')->get();

        if ($masterStocks->isEmpty()) {
            $this->error("Tidak ditemukan data master_stocks untuk ticker [{$targetTicker}]");
            return 1;
        }

        if (ob_get_level() > 0) @ob_end_flush();
        @ob_implicit_flush(true);

        $tickers = $masterStocks->pluck('code')->toArray();
        $this->info('Jumlah master emiten diproses: ' . count($tickers));
        if (function_exists('flush')) flush();

        // 2. Query tanggal EOD & deret harga harian dari stock_prices
        $this->info('Mengambil data harga harian dari stock_prices (mulai 2021-01-01)...');
        if (function_exists('flush')) flush();

        $riskDataMap = [];
        $hariBuatan = \App\Services\Harga\KisaranHarga::hariBuatan();
        $latestPriceMap = [];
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
        $recentPricesMap = [];

        $this->info("Mengambil riwayat harga dari stock_prices (streaming cursor)...");
        $priceQuery = DB::table('stock_prices')
            ->select('kode', 'date', 'open', 'high', 'low', 'close', 'volume', 'value', 'frequency', 'listed_shares', 'foreign_buy', 'foreign_sell', 'foreign_net')
            ->whereNotNull('close')
            ->where('date', '>=', '2021-01-01');

        if (!empty($targetTicker)) {
            $priceQuery->whereIn('kode', [$targetTicker, "{$targetTicker}.JK"]);
        }

        $priceRows = $priceQuery->orderBy('date', 'asc')->cursor();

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
                    'tanpaBuka' => [],
                    'tanpaKisaran' => [],
                    'is_dummy' => false,
                ];
            }
            $harga = \App\Services\Harga\KisaranHarga::baris($p, $hariBuatan);
            $vVal = (isset($p->volume) && (float)$p->volume >= 0) ? (float)$p->volume : 0;

            $riskDataMap[$code]['dates'][] = $dStr;
            $riskDataMap[$code]['open'][] = $harga['open'];
            $riskDataMap[$code]['high'][] = $harga['high'];
            $riskDataMap[$code]['low'][] = $harga['low'];
            $riskDataMap[$code]['close'][] = $cVal;
            $riskDataMap[$code]['vol'][] = $vVal;
            if ($harga['tanpa_buka']) $riskDataMap[$code]['tanpaBuka'][] = $dStr;
            if ($harga['tanpa_kisaran']) $riskDataMap[$code]['tanpaKisaran'][] = $dStr;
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

        $this->info("Tanggal EOD terbaru di stock_prices: {$maxDate} (Total emiten ber-harga: " . count($riskDataMap) . ")");

        // 2b. Bangun dataset IHSG harian dari feed OHLCV resmi ^JKSE (fallback ke IHSG.json non-flat / market_snapshots)
        $ihsgRiskData = null;
        $ihsgLatestPx = null;
        if (empty($targetTicker) || $targetTicker === 'IHSG') {
            $ihsgByDate = [];
            try {
                $marketService = app(\App\Services\MarketDataService::class);
                $jkseHist = $marketService->getHistoricalData('^JKSE', '5Y', true);
                if (!empty($jkseHist['points'])) {
                    foreach ($jkseHist['points'] as $pt) {
                        if (empty($pt['time'])) continue;
                        $cVal = round((float) ($pt['close'] ?? 0), 2);
                        if ($cVal <= 0) continue;
                        $dStr = \Carbon\Carbon::createFromTimestamp((int) $pt['time'], 'Asia/Jakarta')->toDateString();
                        $oVal = round((float) (($pt['open'] ?? 0) > 0 ? $pt['open'] : $cVal), 2);
                        $hRaw = (float) (($pt['high'] ?? 0) > 0 ? $pt['high'] : max($oVal, $cVal));
                        $lRaw = (float) (($pt['low'] ?? 0) > 0 ? $pt['low'] : min($oVal, $cVal));
                        $hVal = round(max($hRaw, $oVal, $cVal), 2);
                        $lVal = round(min($lRaw, $oVal, $cVal), 2);
                        $vVal = max(0.0, (float) ($pt['volume'] ?? 0));
                        $ihsgByDate[$dStr] = [
                            'open' => $oVal,
                            'high' => $hVal,
                            'low' => $lVal,
                            'close' => $cVal,
                            'vol' => $vVal,
                        ];
                    }
                }
            } catch (\Throwable $e) {
                $this->warn('Gagal mengambil OHLCV ^JKSE dari MarketDataService: ' . $e->getMessage());
            }

            if (!empty($ihsgByDate)) {
                ksort($ihsgByDate);
                $ihsgRiskData = ['dates' => [], 'open' => [], 'high' => [], 'low' => [], 'close' => [], 'vol' => []];
                foreach ($ihsgByDate as $dStr => $row) {
                    $ihsgRiskData['dates'][] = $dStr;
                    $ihsgRiskData['open'][] = $row['open'];
                    $ihsgRiskData['high'][] = $row['high'];
                    $ihsgRiskData['low'][] = $row['low'];
                    $ihsgRiskData['close'][] = $row['close'];
                    $ihsgRiskData['vol'][] = $row['vol'];
                    $ihsgLatestPx = $row['close'];
                }
                $this->info('Dataset IHSG berhasil dibangun dari ^JKSE (' . count($ihsgRiskData['dates']) . ' bar).');
            } else {
                // Fallback 1: Pertahankan IHSG.json yang sudah ada jika mayoritas bar tidak flat (O=H=L=C)
                $existingIhsgPath = $tickerDataDir . '/IHSG.json';
                if (file_exists($existingIhsgPath)) {
                    $existingDecoded = json_decode((string) @file_get_contents($existingIhsgPath), true);
                    $existingRisk = $existingDecoded['RISKDATA'] ?? null;
                    if (!empty($existingRisk['dates']) && !empty($existingRisk['close'])) {
                        $totalBars = count($existingRisk['dates']);
                        $flatBars = 0;
                        for ($i = 0; $i < $totalBars; $i++) {
                            $o = $existingRisk['open'][$i] ?? null;
                            $h = $existingRisk['high'][$i] ?? null;
                            $l = $existingRisk['low'][$i] ?? null;
                            $c = $existingRisk['close'][$i] ?? null;
                            if ($o == $h && $h == $l && $l == $c) {
                                $flatBars++;
                            }
                        }
                        if ($totalBars > 0 && ($flatBars / $totalBars) < 0.8) {
                            $ihsgRiskData = $existingRisk;
                            $ihsgLatestPx = (float) end($existingRisk['close']);
                            $this->warn('Fetch ^JKSE gagal; menggunakan ulang IHSG.json non-flat yang sudah ada.');
                        }
                    }
                }

                // Fallback 2: Fallback terakhir ke market_snapshots agar build tidak gagal saat offline
                if (empty($ihsgRiskData['dates'])) {
                    $ihsgRows = \App\Models\MarketSnapshot::ihsgResmi()->toBase()
                        ->where('date', '>=', '2021-01-01')
                        ->orderBy('date', 'asc')
                        ->get(['date', 'value']);

                    if ($ihsgRows->isNotEmpty()) {
                        $volByDate = DB::table('stock_prices')
                            ->select('date', DB::raw('SUM(COALESCE(volume, 0)) as total_vol'))
                            ->where('date', '>=', '2021-01-01')
                            ->groupBy('date')
                            ->pluck('total_vol', 'date')
                            ->toArray();

                        $ihsgRiskData = ['dates' => [], 'open' => [], 'high' => [], 'low' => [], 'close' => [], 'vol' => []];
                        $seenIhsgDates = [];
                        foreach ($ihsgRows as $ir) {
                            $dStr = substr((string) $ir->date, 0, 10);
                            if (isset($seenIhsgDates[$dStr])) continue;
                            $seenIhsgDates[$dStr] = true;
                            $cVal = round((float) $ir->value, 2);
                            if ($cVal <= 0) continue;
                            $ihsgRiskData['dates'][] = $dStr;
                            $ihsgRiskData['open'][] = $cVal;
                            $ihsgRiskData['high'][] = $cVal;
                            $ihsgRiskData['low'][] = $cVal;
                            $ihsgRiskData['close'][] = $cVal;
                            $ihsgRiskData['vol'][] = (float) ($volByDate[$dStr] ?? 0);
                            $ihsgLatestPx = $cVal;
                        }
                        $this->warn('Fetch ^JKSE dan fallback IHSG.json tidak tersedia; menggunakan fallback market_snapshots.');
                    }
                }
            }

            if (!empty($ihsgRiskData['dates']) && in_array($targetTab, ['all', 'risk', 'technical', 'core', 'idx'])) {
                $this->mergeAndSaveTickerData('IHSG', ['RISKDATA' => $ihsgRiskData], $tickerDataDir);
            }
        }

        // 3. Ambil data fundamental jika tab adalah 'all', 'fundamental', atau 'core'
        $allQuarterlyByCode = collect();
        $allAnnualByCode = collect();
        if (in_array($targetTab, ['all', 'fundamental', 'core'])) {
            $this->info("Mengambil seluruh data laporan keuangan fundamental...");
            $qQuery = DB::table('emiten_financials')
                ->where('period_type', 'Quarterly')
                ->orderBy('year', 'asc')
                ->orderBy('quarter', 'asc');
            if (!empty($targetTicker)) {
                $qQuery->whereIn('kode', [$targetTicker, "{$targetTicker}.JK"]);
            }
            $allQuarterlyByCode = $qQuery->get()->groupBy(fn($r) => strtoupper(trim(str_replace('.JK', '', $r->kode))));
            // Baris yang angkanya milik emiten lain dibuang di sini, dan periodenya diteruskan ke hitungan P/E harian yang membaca tabelnya langsung.
            [$allQuarterlyByCode, $this->periodeTertukar] = $this->tanpaTertukar($allQuarterlyByCode);

            $aQuery = DB::table('emiten_financials')
                ->where('period_type', 'Annual')
                ->orderBy('year', 'asc');
            if (!empty($targetTicker)) {
                $aQuery->whereIn('kode', [$targetTicker, "{$targetTicker}.JK"]);
            }
            $allAnnualByCode = $aQuery->get()->groupBy(fn($r) => strtoupper(trim(str_replace('.JK', '', $r->kode))));
        }

        // Pelapor dolar yang ringkasannya masih rupiah semua (BUMI) dikenali dari xlsx-nya.
        if (Schema::hasTable('fs_filings')) {
            $this->pelaporDolar = DB::table('fs_filings')->where('is_current_published', true)->where('currency', 'USD')->distinct()->pluck('kode')->flip()->all();
        }

        $issList = [];
        $indStockMetrics = [];
        $currStockIdx = 0;
        $totalStocks = $masterStocks->count();

        // [SINKRONISASI PYTHON] Membaca cache_eps.json jika ada
        $cacheEpsPath = storage_path('app/cache_eps.json');
        $csvPath = storage_path('app/pe_sektor_harian.csv');
        if (empty($targetTicker) && in_array($targetTab, ['all', 'fundamental'])) {
            $this->siapkanPeHarian($this->epsRupiah($allQuarterlyByCode, $latestSharesMap, $masterStocks) + ($this->periodeTertukar ? ['_lewati' => $this->periodeTertukar] : []), $cacheEpsPath, $csvPath, (bool) $this->option('force'));
        }

        $pythonEpsMap = [];
        if (file_exists($cacheEpsPath)) {
            $this->info("Ditemukan cache_eps.json dari skrip Python. Melakukan sinkronisasi EPS...");
            $pythonEpsMap = json_decode(file_get_contents($cacheEpsPath), true) ?: [];
        }

        $pythonSektorMap = $this->bacaPeHarian($csvPath);

        foreach ($masterStocks as $stock) {
            $code = strtoupper(trim(str_replace('.JK', '', $stock->code)));
            $currStockIdx++;
            if ($currStockIdx % 50 === 0) {
                gc_collect_cycles();
            }
            if ($currStockIdx % 100 === 0 || $currStockIdx === $totalStocks) {
                $this->info("Memproses dataset [{$currStockIdx}/{$totalStocks}] ({$code})...");
            }

            $latestPx = $latestPriceMap[$code] ?? (float)($stock->price ?? 0);
            $stockShares = $latestSharesMap[$code] ?? (isset($stock->listed_shares) ? (float)$stock->listed_shares : null);

            $tabPayload = [];

            // A. MODUL TECHNICAL & RISK (RISKDATA)
            if (in_array($targetTab, ['all', 'risk', 'ta', 'prices'])) {
                $tabPayload['RISKDATA'] = $riskDataMap[$code] ?? null;
            }

            // B. MODUL FLOW & BROKER SUMMARY (FLOWDATA & SMIDATA)
            if (in_array($targetTab, ['all', 'flow', 'fl', 'smartmoney'])) {
                list($flowDataObj, $smiDataObj) = $this->buildFlowDataForStock($code, $recentPricesMap[$code] ?? [], $latestPx);
                $tabPayload['FLOWDATA'] = $flowDataObj;
                $tabPayload['SMIDATA'] = $smiDataObj;
            }

            // C. MODUL FUNDAMENTAL & FINANCIAL RATIOS (QREAL & ISS/INDDATA)
            if (in_array($targetTab, ['all', 'fundamental', 'fa', 'financial', 'fs', 'core'])) {
                $items = $allQuarterlyByCode->get($code, collect());
                $annualItemsForCode = $allAnnualByCode->get($code, collect());

                $qrealCodePayload = $this->buildFundamentalDataForStock(
                    $code,
                    $stock,
                    $items,
                    $annualItemsForCode,
                    $latestPx,
                    $stockShares,
                    $issList,
                    $indStockMetrics,
                    $riskDataMap[$code] ?? null,
                    $pythonEpsMap
                );

                if (in_array($targetTab, ['all', 'fundamental', 'fa', 'financial', 'fs'])) {
                    $tabPayload['QREAL'] = $qrealCodePayload;
                }
            }

            // Simpan pembaruan JSON per-emiten secara terisolasi tanpa merusak tab lain
            if (!empty($tabPayload)) {
                $this->mergeAndSaveTickerData($code, $tabPayload, $tickerDataDir);
            }

            unset($riskDataMap[$code], $recentPricesMap[$code]);
        }

        // 4. GENERATE CORE DATASET (ISS, INDDATA, IDXDATA)
        if (in_array($targetTab, ['all', 'core', 'idx'])) {
            if (!empty($ihsgRiskData['dates']) && $ihsgLatestPx) {
                $issList[] = [
                    'c' => 'IHSG',
                    'n' => 'Indeks Harga Saham Gabungan (IHSG)',
                    's' => 'Indeks',
                    'si' => 'Composite Index',
                    'sic' => null,
                    'px' => $ihsgLatestPx,
                    'sh' => 0,
                    'eps' => null,
                    'bv' => null,
                    'roe' => null,
                    'der' => null,
                    'per' => null,
                    'pbv' => null,
                    'as' => 0,
                    'lb' => 0,
                    'eq' => 0,
                    'sl' => 0,
                    'pf' => 0,
                    'mc' => 0,
                    'is_index' => true,
                ];
            }
            $this->info("Membangun dataset core (ISS, INDDATA, IDXDATA)...");
            $this->buildCoreDataset($issList, $indStockMetrics, $datePriceMap, $dates, $targetTicker, $dataPath, $extStorageDir, $pythonEpsMap, $pythonSektorMap, $ihsgRiskData);
        }

        // Bersihkan file cache legacy
        $extFilePath = public_path('js/avenir-terminal-data-extended.js');
        if (file_exists($extFilePath)) @unlink($extFilePath);
        $extStoragePath = $extStorageDir . '/avenir-terminal-data-extended.js';
        if (file_exists($extStoragePath)) @unlink($extStoragePath);

        $this->info("Berhasil menyelesaikan build dataset Avenir Terminal (Modul: [{$targetTab}])!");

        return 0;
    }

    protected static ?bool $hasBsTable = null;
    protected static ?bool $hasFfTable = null;

    protected function buildFlowDataForStock(string $code, array $pricesList, float $latestPxFallback = 100): array
    {
        if (self::$hasBsTable === null) {
            self::$hasBsTable = Schema::hasTable('broker_summaries');
        }
        if (self::$hasFfTable === null) {
            self::$hasFfTable = Schema::hasTable('foreign_flow_daily');
        }

        if (empty($pricesList) && !self::$hasBsTable) {
            return [null, null];
        }

        $cleanCode = strtoupper(trim(str_replace('.JK', '', (string)$code)));
        $targetCodes = array_values(array_unique([$cleanCode, "{$cleanCode}.JK", (string)$code]));

        $rawBs = self::$hasBsTable 
            ? DB::table('broker_summaries')
                ->whereIn('kode', $targetCodes)
                ->where('date', '>=', '2023-01-01')
                ->get()
            : collect();

        $bsRows = [];
        foreach ($rawBs as $r) {
            $bsRows[] = $r;
        }
        unset($rawBs);

        $ffRows = self::$hasFfTable 
            ? DB::table('foreign_flow_daily')->whereIn('kode', $targetCodes)->where('date', '>=', '2023-01-01')->get()
            : collect();

        if (empty($bsRows) && $ffRows->isEmpty() && empty($pricesList)) {
            return [null, null];
        }

        $allBrokerSummaries = [];
        foreach ($bsRows as $bRow) {
            $d = substr((string)$bRow->date, 0, 10);
            $allBrokerSummaries[$d][] = [
                'code'   => strtoupper(trim((string)$bRow->broker_code)),
                'market' => strtoupper(trim((string)($bRow->market ?? 'RG'))),
                'bval'   => (float)($bRow->buy_value ?? 0),
                'sval'   => (float)($bRow->sell_value ?? 0),
                'blot'   => (float)($bRow->buy_lot ?? 0),
                'slot'   => (float)($bRow->sell_lot ?? 0),
                'bfreq'  => (int)($bRow->buy_freq ?? 0),
                'sfreq'  => (int)($bRow->sell_freq ?? 0),
                'bavg'   => $bRow->buy_avg !== null ? (float)$bRow->buy_avg : null,
                'savg'   => $bRow->sell_avg !== null ? (float)$bRow->sell_avg : null,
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
        
        $foreignBrokerCodes = ['AG','AH','AI','AK','BB','BK','BQ','CP','DP','DR','FS','GI','HD','KK','KZ','RX','TP','XA','YP','YU','ZP','CG','CS','DB','GW','IP','KA','KB','ML','MS','PF','RB','UB'];
        $retailBrokerCodes = ['DD','PP','QA','XC','XL','PD','NI','SQ'];

        $recentPrices = array_slice($pricesList, -260);
        foreach ($recentPrices as $p) {
            $dStr = $p['date'];
            $cVal = (float)$p['close'];
            $vol = (float)($p['volume'] ?? 0);
            $val = (float)($p['value'] ?? ($vol * $cVal * 100));
            $freq = (int)($p['frequency'] ?? 0);

            $fBuy = (float)($p['foreign_buy'] ?? 0);
            $fSell = (float)($p['foreign_sell'] ?? 0);
            $fNet = (float)($p['foreign_net'] ?? ($fBuy - $fSell));

            if (isset($ffItems[$dStr])) {
                $fObj = $ffItems[$dStr];
                $fBuy = (float)($fObj->foreign_buy_value ?? $fBuy);
                $fSell = (float)($fObj->foreign_sell_value ?? $fSell);
                $fNet = (float)($fObj->foreign_net_value ?? ($fBuy - $fSell));
            }

            $dayBrokers = $allBrokerSummaries[$dStr] ?? [];

            $flowDaily[] = [
                'date' => $dStr,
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

        $flowDataObj = null;
        if (!empty($flowDaily)) {
            $fDates = array_column($flowDaily, 'date');
            $flowDataObj = [
                'ticker' => $code,
                'from' => $fDates[0],
                'to' => end($fDates),
                'n' => count($flowDaily),
                'src' => 'Avenir',
                'daily' => $flowDaily,
            ];
        }

        $smiDataObj = null;
        if (!empty($smiDaily)) {
            $fDates = array_column($smiDaily, 'd');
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
    }

    /** @var array<string, list<string>> kode => periode ringkasan yang angkanya milik emiten lain, misalnya "2023-3" */
    protected array $periodeTertukar = [];

    /** @return array{0: \Illuminate\Support\Collection, 1: array<string, list<string>>} baris per kode yang bisa dipakai, dan periode yang dibuang */
    protected function tanpaTertukar(\Illuminate\Support\Collection $perKode): array
    {
        $lewati = [];
        $bersih = $perKode->map(function ($baris, $kode) use (&$lewati) {
            $sisa = \App\Services\LaporanKeuangan\LaporanTertukar::buang((string) $kode, $baris);
            foreach ($sisa === $baris ? [] : $baris->diffUsing($sisa, fn ($a, $b) => $a->id <=> $b->id) as $r) {
                $lewati[$kode][] = (int) $r->year . '-' . (preg_match('/([1-4])\s*$/', (string) $r->quarter, $m) ? $m[1] : 4);
            }

            return $sisa;
        });
        ksort($lewati);

        return [$bersih, $lewati];
    }

    /**
     * EPS kumulatif emiten pelapor dolar dalam rupiah, dari penentu mata uang yang sama dengan Fundamental. Null = periodenya ada tapi angkanya tidak bisa dipastikan.
     *
     * @return array<string, array<string, float|null>> kode => ["2026-3" => EPS]
     */
    protected function epsRupiah($kuartalanPerKode, array $sahamPerKode, iterable $masterStocks): array
    {
        $sahamMaster = [];
        foreach ($masterStocks as $s) {
            $sahamMaster[strtoupper(trim(str_replace('.JK', '', (string) $s->code)))] = (float) ($s->listed_shares ?? 0);
        }
        $hasil = [];
        foreach ($kuartalanPerKode as $kode => $baris) {
            if (!isset($this->pelaporDolar[$kode]) && !$baris->contains(fn ($r) => \App\Services\LaporanKeuangan\MataUangLaporan::dolar($r)) && !\App\Services\LaporanKeuangan\MataUangLaporan::dolarTersembunyi($baris)) {
                continue;
            }
            if (!$dolar = \App\Services\LaporanKeuangan\MataUangLaporan::dalamDolar((string) $kode, $baris)) {
                continue;
            }
            $saham = ($sahamPerKode[$kode] ?? 0) ?: ($sahamMaster[$kode] ?? 0);
            $eps = [];
            foreach ($dolar[0] as $r) {
                if (preg_match('/Q([1-4])/i', (string) $r->quarter, $m)) {
                    $laba = $r->net_profit_parent ?? $r->net_profit ?? null;
                    $eps["{$r->year}-{$m[1]}"] = $laba !== null && $saham > 0 ? round($laba * \App\Services\CurrencyExchangeService::rataSejakAwalTahun((int) $r->year, (int) $m[1]) / $saham, 2) : null;
                }
            }
            $hasil[$kode] = $eps ?: ['0-0' => null];
        }
        ksort($hasil);

        return $hasil;
    }

    /** P/E harian pasar, sektor, dan sub-industri dari CSV hitungan terakhir: jenis => kelompok => tanggal => P/E. */
    protected function bacaPeHarian(string $csvPath): array
    {
        // [SINKRONISASI PYTHON] Prioritaskan output audit terbaru dari generate_pe_series.py (storage/app/pe_output/)
        $pythonSektorMap = [];
        $peIhsgOutCsv = storage_path('app/pe_output/pe_ihsg_harian.csv');
        $peSektorOutCsv = storage_path('app/pe_output/pe_sektor_harian.csv');
        if (file_exists($peIhsgOutCsv) && file_exists($peSektorOutCsv)) {
            $this->info("Ditemukan pe_output/pe_ihsg_harian.csv & pe_sektor_harian.csv. Membaca agregat P/E harian...");
            if (($h = fopen($peIhsgOutCsv, "r")) !== FALSE) {
                $hdr = fgetcsv($h, 2000, ",") ?: [];
                $idxTgl = array_search('tanggal', $hdr);
                $idxPe = array_search('pe_ihsg', $hdr);
                if ($idxTgl !== false && $idxPe !== false) {
                    while (($row = fgetcsv($h, 2000, ",")) !== FALSE) {
                        $tgl = $row[$idxTgl] ?? null;
                        $pe = isset($row[$idxPe]) && is_numeric($row[$idxPe]) ? (float)$row[$idxPe] : null;
                        if ($tgl && $pe !== null) {
                            $pythonSektorMap['pasar']['PASAR'][$tgl] = round($pe, 2);
                        }
                    }
                }
                fclose($h);
            }
            if (($h = fopen($peSektorOutCsv, "r")) !== FALSE) {
                $hdr = fgetcsv($h, 2000, ",") ?: [];
                $idxTgl = array_search('tanggal', $hdr);
                $idxSek = array_search('sektor', $hdr);
                $idxPe = array_search('pe_sektor', $hdr);
                if ($idxTgl !== false && $idxSek !== false && $idxPe !== false) {
                    while (($row = fgetcsv($h, 2000, ",")) !== FALSE) {
                        $tgl = $row[$idxTgl] ?? null;
                        $sek = $row[$idxSek] ?? null;
                        $pe = isset($row[$idxPe]) && is_numeric($row[$idxPe]) ? (float)$row[$idxPe] : null;
                        if ($tgl && $sek && $pe !== null) {
                            $pythonSektorMap['sektor'][$sek][$tgl] = round($pe, 2);
                        }
                    }
                }
                fclose($h);
            }
        } elseif (file_exists($csvPath)) {
            $this->info("Ditemukan pe_sektor_harian.csv dari skrip Python. Membaca agregat sektor...");
            if (($handle = fopen($csvPath, "r")) !== FALSE) {
                fgetcsv($handle, 1000, ","); // skip header
                while (($data = fgetcsv($handle, 1000, ",")) !== FALSE) {
                    if (count($data) >= 4) {
                        $tgl = $data[0];
                        $kelompok = $data[1];
                        $jenis = $data[2]; // 'pasar', 'sektor', 'subindustri'
                        $pe = is_numeric($data[3]) ? (float)$data[3] : null;
                        if ($pe !== null) {
                            $pythonSektorMap[$jenis][$kelompok][$tgl] = round($pe, 2);
                        }
                    }
                }
                fclose($handle);
            }
        }

        return $pythonSektorMap;
    }

    /** Hitung ulang P/E harian pasar, sektor, dan sub-industri, hanya kalau laporan keuangan atau cara hitungnya berubah sejak hitungan terakhir. */
    protected function siapkanPeHarian(array $epsRupiah, string $cacheEpsPath, string $csvPath, bool $paksa): void
    {
        $keadaan = DB::table('emiten_financials')->selectRaw('count(*) as n, max(updated_at) as t')->first();
        $tanda = md5(json_encode(['eps rupiah 2', $epsRupiah, $keadaan->n, $keadaan->t]));
        $berkasTanda = dirname($csvPath) . '/pe_sektor_harian.tanda';
        if (!$paksa && file_exists($cacheEpsPath) && file_exists($csvPath) && @file_get_contents($berkasTanda) === $tanda) {
            return;
        }
        $this->info('Menghitung ulang P/E harian sektor (generate_terminal_cache.py)...');
        $berkasEps = dirname($csvPath) . '/eps_rupiah.json';
        file_put_contents($berkasEps, json_encode((object) $epsRupiah));
        $db = config('database.connections.' . config('database.default'));
        $p = \Illuminate\Support\Facades\Process::timeout(900)->env(['AVENIR_DB_HOST' => $db['host'] ?? '', 'AVENIR_DB_PORT' => (string) ($db['port'] ?? ''), 'AVENIR_DB_USER' => $db['username'] ?? '', 'AVENIR_DB_PASS' => $db['password'] ?? '', 'AVENIR_DB_NAME' => $db['database'] ?? ''])
            ->run(['python3', base_path('scripts/python/generate_terminal_cache.py'), '--eps-rupiah', $berkasEps]);
        if ($p->successful()) {
            file_put_contents($berkasTanda, $tanda);
        } else {
            // Hitungan lama tetap dipakai dan dicoba lagi di build berikutnya.
            $sebab = mb_substr(trim($p->errorOutput()), -300);
            $this->warn("P/E harian sektor gagal dihitung ulang: {$sebab}");
            \Illuminate\Support\Facades\Log::warning("P/E harian sektor gagal dihitung ulang: {$sebab}");
        }
    }

    /**
     * Build Fundamental Statements & Valuation Metrics (QREAL) dataset.
     */
    protected function buildFundamentalDataForStock(
        string $code,
        $stock,
        $items,
        $annualItemsForCode,
        float $latestPx,
        ?float $stockShares,
        array &$issList,
        array &$indStockMetrics,
        ?array $riskDataObj,
        array $pythonEpsMap = []
    ): ?array {
        // Untuk pelapor dolar, mata uang dan satuan mengikuti xlsx-nya, bukan label di ringkasan.
        [$items, $annualItemsForCode] = \App\Services\LaporanKeuangan\MataUangLaporan::luruskan($code, $items, $annualItemsForCode);
        if ($geser = \App\Services\LaporanKeuangan\MataUangLaporan::geser($code)) {
            // Baris tahunan memakai tahun buku xlsx, kuartalannya setahun di depannya (AMOR).
            $annualItemsForCode = $annualItemsForCode->map(function ($r) use ($geser) {
                $r = clone $r;
                $r->year += $geser;

                return $r;
            });
        }

        $angka = \App\Services\LaporanKeuangan\AngkaLaporan::untuk($code);
        $mulaiDagang = $riskDataObj['dates'][0] ?? null;
        if ($items->isEmpty()) {
            // Belum pernah ada di ringkasan, tapi xlsx-nya sudah terbaca (TOWR).
            $this->kolomRingkasan ??= array_fill_keys([...\Illuminate\Support\Facades\Schema::getColumnListing('emiten_financials'), 'price'], null);
            $items = collect(array_values($angka->susulan([], null, $this->kolomRingkasan, $mulaiDagang)));
        }

        // Baris tahunan rupiah milik pelapor dolar memakai kurs lain lagi (ADMR 2025: 16.736) dan sering tanpa laba induk, jadi diganti laporan Q4-nya.
        $dolar = fn ($r) => (bool) preg_match('/usd|dollar/i', (string) ($r->currency ?? ''));
        $pelaporDolar = isset($this->pelaporDolar[$code]) || $items->contains($dolar);
        if ($pelaporDolar) {
            $adaQ4 = $items->filter(fn ($r) => str_contains(strtoupper((string) ($r->quarter ?? '')), 'Q4'))->pluck('year')->map(fn ($y) => (int) $y)->all();
            $annualItemsForCode = $annualItemsForCode->reject(fn ($r) => !$dolar($r) && in_array((int) $r->year, $adaQ4, true))->values();
        }

        // Resilient fallback: Synthesize annual from Q4 if missing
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
                $cloned->salinan_q4 = true;
                $synthAnn->push($cloned);
                $existingAnnYears[] = $y;
            }
        }
        if ($synthAnn->count() > 0) {
            $annualItemsForCode = $annualItemsForCode->concat($synthAnn)->sortBy('year')->values();
        }

        // Deduplicate per year & quarter, selecting the most complete and authoritative row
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
            $score = ($fItem->revenue !== null ? 2 : 0)
                   + ($fItem->gross_profit !== null ? 2 : 0)
                   + ($fItem->operating_profit !== null ? 2 : 0)
                   + ($fItem->net_profit !== null ? 2 : 0)
                   + (!empty($fItem->source_document_id) ? 3 : 0)
                   + (preg_match('/^\d{4}-\d{2}-\d{2}$/', $pStr) ? 2 : 0);

            if (!isset($deduped[$key]) || $score > $deduped[$key]['score']) {
                $deduped[$key] = ['item' => $fItem, 'score' => $score];
            }
        }
        ksort($deduped);
        $allFinancials = collect(array_map(fn($d) => $d['item'], array_values($deduped)));

        if ($allFinancials->count() === 0) {
            $marketCap = ($latestPx && $stockShares) ? round($latestPx * $stockShares, 2) : 0;
            $issList[] = [
                'c' => $code,
                'n' => $stock->name ?: $code,
                's' => $stock->sector ?: 'General',
                'si' => $stock->sub_industry ?: ($stock->sector ?: 'General'),
                'px' => $latestPx,
                'sh' => $stockShares,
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
            return null;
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
        $other_operating_income = [];
        $other_operating_expenses = [];
        $interest_expense = [];
        $share_profit_associate = [];
        $share_profit_jv = [];
        $finance_income = [];
        $other_non_operating_income = [];
        $other_non_operating_expense = [];
        $final_tax_expense = [];
        $depreciation = [];
        $rev_segments = [];
        $rev_lapor = [];
        $pendapatanLapor = $allFinancials->pluck('revenue', 'id');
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
        $epsQArr = [];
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

        // Hitung perkiraan lembar saham & Book Value presisi
        $shares = $stockShares;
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
        $marketCapInBillion = ($latestPx > 0 && $stockShares > 0) ? (($latestPx * $stockShares) / 1e9) : null;
        $stockBv = isset($stock->book_value) && (float)$stock->book_value > 0 ? (float)$stock->book_value : 0;
        $targetEquity = ($stockBv > 0 && $shares > 0) ? ($stockBv * $shares) : 0;
        $targetEquityInBillion = ($targetEquity > 0) ? ($targetEquity / 1e9) : null;
        $expectedCapOrEquity = max($marketCapInBillion ?? 0, $targetEquityInBillion ?? 0) 
            ?: (isset($stock->market_cap) && (float)$stock->market_cap > 0 ? (float)$stock->market_cap : null);

        $usdCount = $allFinancials->filter(function ($item) {
            $c = strtolower(trim((string)($item->currency ?? '')));
            return str_contains($c, 'usd') || str_contains($c, 'dollar');
        })->count();
        $isOriginallyUsd = $usdCount > 0 || $pelaporDolar;

        $populateOperatingProfit = function ($rec) {
            if ((!isset($rec->operating_profit) || $rec->operating_profit === null)
                && isset($rec->gross_profit) && $rec->gross_profit !== null
                && (isset($rec->selling_expenses) || isset($rec->general_admin_expenses))) {
                $sExp = isset($rec->selling_expenses) ? abs((float)$rec->selling_expenses) : 0.0;
                $gaExp = isset($rec->general_admin_expenses) ? abs((float)$rec->general_admin_expenses) : 0.0;
                $rec->operating_profit = (float)$rec->gross_profit - $sExp - $gaExp;
            }
            return $rec;
        };

        // Satuan tiap laporan diputuskan sekali dari semua laporan emiten ini, karena label 'full' di database tidak selalu benar.
        $semuaLaporan = [];
        foreach ([$allFinancials, $annualItemsForCode] as $daftar) {
            foreach ($daftar as $item) $semuaLaporan[spl_object_id($item)] = $item;
        }
        $skalaLaporan = \App\Services\FinancialScalingService::skalaLaporan($semuaLaporan, $expectedCapOrEquity, $marketCapInBillion, $stockShares);

        foreach ($semuaLaporan as $id => $item) {
            if (isset($item->satuan_pasti)) {
                $skalaLaporan[$id] = ['skala' => $dolar($item) ? 1.0 : 1e9, 'ragu' => !$item->satuan_pasti && $skalaLaporan[$id]['ragu']];
            }
        }

        // Pelapor rupiah: satuan tiap baris disambungkan dengan laporan lain dan xlsx-nya, lalu semuanya dijadikan rupiah penuh.
        if (!$isOriginallyUsd) {
            $benar = \App\Services\LaporanKeuangan\SatuanLaporan::luruskan($semuaLaporan, $angka->aset(), $skalaLaporan, $marketCapInBillion, $stockShares ? (float) $stockShares : null, $angka->laba());
            $allFinancials = $allFinancials->map(fn ($r) => $benar[spl_object_id($r)]);
            $annualItemsForCode = $annualItemsForCode->map(fn ($r) => $benar[spl_object_id($r)]);
        }
        if ($isOriginallyUsd) {
            $keDolar = function ($item) use (&$skalaLaporan, $dolar) {
                if ($dolar($item)) return $item;
                $s = $skalaLaporan[spl_object_id($item)];
                $baru = \App\Services\FinancialScalingService::kembalikanDolar($item, $s['skala']);
                $skalaLaporan[spl_object_id($baru)] = ['skala' => null, 'ragu' => $s['ragu']];
                return $baru;
            };
            $allFinancials = $allFinancials->map($keDolar);
            $annualItemsForCode = $annualItemsForCode->map($keDolar);
        }

        // Pos laba rugi yang kosong atau terambil dari baris lain diisi dari xlsx-nya. Semua barisnya di sini sudah satuan penuh dan semata uang.
        $lengkapi = function ($daftar, bool $tahunan) use ($angka, $isOriginallyUsd, &$skalaLaporan) {
            $satuan = $daftar->map(fn ($r) => $isOriginallyUsd ? $skalaLaporan[spl_object_id($r)] : ['skala' => 1e9, 'ragu' => !$r->satuan_pasti])->values();

            return $angka->lengkapi($daftar->values(), $tahunan)->values()->each(function ($r, $i) use ($satuan, &$skalaLaporan) {
                $skalaLaporan[spl_object_id($r)] = $satuan[$i];
            });
        };
        [$kuartalLama, $tahunanLama] = [$allFinancials, $annualItemsForCode]; // tetap dipegang, supaya nomor objeknya tidak dipakai ulang
        $allFinancials = $lengkapi($allFinancials, false);
        $annualItemsForCode = $lengkapi($annualItemsForCode, true);
        // Baris tahunan yang disalin dari 4Q mengikuti 4Q yang sudah dibetulkan.
        $q4Benar = $allFinancials->filter(fn ($r) => str_contains(strtoupper((string) ($r->quarter ?? '')), '4'))->keyBy(fn ($r) => (int) $r->year);
        $annualItemsForCode->each(function ($r) use ($q4Benar) {
            foreach (!empty($r->salinan_q4) && ($q4 = $q4Benar->get((int) $r->year)) ? \App\Services\FinancialScalingService::posUang() : [] as $pos) {
                if (property_exists($r, $pos)) {
                    $r->$pos = $q4->$pos ?? null;
                }
            }
        });

        // Kuartal yang tidak ada di ringkasan diambil dari laporan tahunannya (4Q), lalu xlsx-nya sendiri, lalu kolom pembanding laporan setahun sesudahnya.
        $kunci = fn ($r) => (int) $r->year * 4 + (preg_match('/([1-4])/', (string) ($r->quarter ?? ''), $m) ? (int) $m[1] : 4);
        $ada = $allFinancials->map($kunci)->all();
        $tambahan = [];
        foreach ($annualItemsForCode as $r) {
            $k = (int) $r->year * 4 + 4;
            if (!in_array($k, $ada, true) && $k > min($ada) && $dolar($r) === $isOriginallyUsd && isset($r->revenue, $r->net_profit)) {
                $tambahan[$k] = clone $r;
                [$tambahan[$k]->quarter, $tambahan[$k]->period_type, $tambahan[$k]->period, $tambahan[$k]->data_source] = ['Q4', 'Quarterly', null, 'tahunan'];
                $skalaLaporan[spl_object_id($tambahan[$k])] = $skalaLaporan[spl_object_id($r)];
                $pendapatanLapor[$r->id] = $r->revenue;
            }
        }
        $dariXlsx = $angka->susulan([...$ada, ...array_keys($tambahan)], $isOriginallyUsd, (array) $allFinancials->first(), $mulaiDagang);
        $adaTahunan = $annualItemsForCode->map(fn ($r) => (int) $r->year)->all();
        foreach ($dariXlsx as $k => $r) {
            $skalaLaporan[spl_object_id($r)] = ['skala' => $isOriginallyUsd ? 1.0 : 1e9, 'ragu' => false];
            if ($k % 4 === 0 && !in_array((int) $r->year, $adaTahunan, true)) {
                $setahunPenuh = clone $r;
                [$setahunPenuh->quarter, $setahunPenuh->period_type] = ['FY', 'Annual'];
                $skalaLaporan[spl_object_id($setahunPenuh)] = $skalaLaporan[spl_object_id($r)];
                $annualItemsForCode->push($setahunPenuh);
            }
        }
        $allFinancials = $allFinancials->concat($tambahan)->concat($dariXlsx)->sortBy($kunci)->values();

        $convertRecordFields = function ($item) use ($expectedCapOrEquity, $populateOperatingProfit, $skalaLaporan) {
            return \App\Services\FinancialScalingService::convertRecord($populateOperatingProfit(clone $item), null, $expectedCapOrEquity, $skalaLaporan[spl_object_id($item)]['skala'] ?? null);
        };

        $allFinConverted = [];
        foreach ($allFinancials as $fItem) {
            $allFinConverted[] = $convertRecordFields($fItem);
        }

        $getQuarterNum = function ($f) {
            $qStr = strtoupper(trim((string)($f->quarter ?? 'Q1')));
            $pStr = strtoupper(trim((string)($f->period ?? '')));
            if (str_contains($qStr, '4') || str_contains($pStr, '12-31') || $pStr === 'Q4') return 4;
            if (str_contains($qStr, '3') || str_contains($pStr, '09-30') || $pStr === 'Q3') return 3;
            if (str_contains($qStr, '2') || str_contains($pStr, '06-30') || $pStr === 'Q2') return 2;
            return 1;
        };

        $qByYear = [];
        foreach ($allFinConverted as $f) {
            $qNum = $getQuarterNum($f);
            $qByYear[$f->year][$qNum] = $f;
        }

        // Kuartal sebelum tercatat di bursa tidak ditampilkan, tapi tetap dipakai menghitung selisih: 4Q24 AADI butuh 9M24.
        $bantuan = [];
        foreach (array_keys($qByYear) as $tahun) {
            foreach ([1, 2, 3] as $q) {
                if (!isset($qByYear[$tahun][$q]) && isset($qByYear[$tahun][$q + 1]) && ($r = $angka->bantuan((int) $tahun, $q, $isOriginallyUsd, (array) $allFinancials->first()))) {
                    $bantuan[$tahun][$q] = $r;
                    $skalaLaporan[spl_object_id($r)] = ['skala' => $isOriginallyUsd ? 1.0 : 1e9, 'ragu' => false];
                    $qByYear[$tahun][$q] = \App\Services\FinancialScalingService::convertRecord($populateOperatingProfit(clone $r), null, $expectedCapOrEquity, $isOriginallyUsd ? 1.0 : 1e9);
                }
            }
        }

        $annByYear = [];
        foreach ($annualItemsForCode as $aItem) {
            $annByYear[$aItem->year] = $convertRecordFields($aItem);
        }

        $flowFieldsToUnaccumulate = [
            'revenue', 'gross_profit', 'operating_profit', 'ebitda', 'ebitda_reported', 'profit_before_tax', 
            'net_profit', 'net_profit_parent', 'selling_expenses', 'general_admin_expenses', 
            'other_operating_income', 'other_operating_expenses',
            'interest_expense', 'finance_income', 'finance_cost',
            'share_profit_associate', 'share_profit_jv', 'final_tax_expense',
            'other_non_operating_income', 'other_non_operating_expense',
            'depreciation', 'depreciation_ppe', 'depreciation_rou', 'amortization_intangible', 'depletion', 'da_total',
            'operating_cash_flow', 'investing_cash_flow', 
            'financing_cash_flow', 'capex', 'free_cash_flow'
        ];

        $standaloneMap = [];
        if ($isOriginallyUsd) {
            $qByYearRaw = [];
            foreach ($allFinancials as $fRaw) {
                $qNum = $getQuarterNum($fRaw);
                $qByYearRaw[$fRaw->year][$qNum] = $populateOperatingProfit(clone $fRaw);
                $qByYearRaw[$fRaw->year][$qNum]->skala_laporan = $skalaLaporan[spl_object_id($fRaw)]['skala'] ?? null; // sama dengan neracanya
            }
            foreach ($bantuan as $tahun => $isi) {
                foreach ($isi as $q => $r) {
                    $qByYearRaw[$tahun][$q] = $populateOperatingProfit(clone $r);
                    $qByYearRaw[$tahun][$q]->skala_laporan = 1.0;
                }
            }
            $annByYearRaw = [];
            foreach ($annualItemsForCode as $aRaw) {
                $annByYearRaw[$aRaw->year] = $populateOperatingProfit(clone $aRaw);
                $annByYearRaw[$aRaw->year]->skala_laporan = $skalaLaporan[spl_object_id($aRaw)]['skala'] ?? null; // sama dengan neracanya
            }
            $standaloneMap = \App\Services\FinancialScalingService::buildDiscreteUsdStandaloneMap(
                $qByYearRaw,
                $annByYearRaw,
                $flowFieldsToUnaccumulate,
                $expectedCapOrEquity
            );
        } else {
            foreach ($qByYear as $year => $quarters) {
                // Pre-pass: Resolve missing interim D&A if annual or subsequent YTD D&A is available
                $annDa = isset($annByYear[$year]->da_total) && $annByYear[$year]->da_total !== null
                    ? (float)$annByYear[$year]->da_total
                    : (isset($quarters[4]->da_total) && $quarters[4]->da_total !== null ? (float)$quarters[4]->da_total : null);
                $q3Da = isset($quarters[3]->da_total) && $quarters[3]->da_total !== null ? (float)$quarters[3]->da_total : null;
                $q2Da = isset($quarters[2]->da_total) && $quarters[2]->da_total !== null ? (float)$quarters[2]->da_total : null;
                $q1Da = isset($quarters[1]->da_total) && $quarters[1]->da_total !== null ? (float)$quarters[1]->da_total : null;

                if ($q1Da === null) {
                    if ($q2Da !== null) $q1Da = round($q2Da / 2, 2);
                    elseif ($q3Da !== null) $q1Da = round($q3Da / 3, 2);
                    elseif ($annDa !== null) $q1Da = round($annDa / 4, 2);
                    if ($q1Da !== null && isset($quarters[1])) {
                        $quarters[1]->da_total = $q1Da;
                        $quarters[1]->depreciation = $q1Da;
                    }
                }
                if ($q2Da === null) {
                    if ($q3Da !== null) $q2Da = round(($q3Da / 3) * 2, 2);
                    elseif ($annDa !== null) $q2Da = round(($annDa / 4) * 2, 2);
                    elseif ($q1Da !== null) $q2Da = round($q1Da * 2, 2);
                    if ($q2Da !== null && isset($quarters[2])) {
                        $quarters[2]->da_total = $q2Da;
                        $quarters[2]->depreciation = $q2Da;
                    }
                }
                if ($q3Da === null) {
                    if ($annDa !== null) $q3Da = round(($annDa / 4) * 3, 2);
                    elseif ($q2Da !== null && $q1Da !== null) $q3Da = round($q2Da + ($q2Da - $q1Da), 2);
                    elseif ($q1Da !== null) $q3Da = round($q1Da * 3, 2);
                    if ($q3Da !== null && isset($quarters[3])) {
                        $quarters[3]->da_total = $q3Da;
                        $quarters[3]->depreciation = $q3Da;
                    }
                }
                if (isset($quarters[4]) && ($quarters[4]->da_total === null) && $annDa !== null) {
                    $quarters[4]->da_total = $annDa;
                    $quarters[4]->depreciation = $annDa;
                }

                foreach ($flowFieldsToUnaccumulate as $fld) {
                    $v1Raw = isset($quarters[1]->$fld) && $quarters[1]->$fld !== null ? (float)$quarters[1]->$fld : null;
                    $v2Raw = isset($quarters[2]->$fld) && $quarters[2]->$fld !== null ? (float)$quarters[2]->$fld : null;
                    $v3Raw = isset($quarters[3]->$fld) && $quarters[3]->$fld !== null ? (float)$quarters[3]->$fld : null;
                    $v4Raw = isset($quarters[4]->$fld) && $quarters[4]->$fld !== null ? (float)$quarters[4]->$fld : null;
                    $annVal = isset($annByYear[$year]->$fld) && $annByYear[$year]->$fld !== null ? (float)$annByYear[$year]->$fld : null;

                    // Capex dan FCF tidak ditaksir: kuartal yang laporannya belum terbaca dibiarkan kosong.
                    if (!in_array($fld, \App\Services\FinancialScalingService::TANPA_TAKSIRAN, true)) {
                        if ($v1Raw === null && $v2Raw !== null) $v1Raw = round($v2Raw / 2, 2);
                        elseif ($v1Raw === null && $v3Raw !== null) $v1Raw = round($v3Raw / 3, 2);
                        elseif ($v1Raw === null && ($v4Raw !== null || $annVal !== null)) $v1Raw = round(($v4Raw ?: $annVal) / 4, 2);

                        if ($v2Raw === null && $v3Raw !== null && $v1Raw !== null) $v2Raw = round($v1Raw + ($v3Raw - $v1Raw) / 2, 2);
                        elseif ($v2Raw === null && ($v4Raw !== null || $annVal !== null)) $v2Raw = round((($v4Raw ?: $annVal) / 4) * 2, 2);

                        if ($v3Raw === null && ($v4Raw !== null || $annVal !== null) && $v2Raw !== null) $v3Raw = round($v2Raw + (($v4Raw ?: $annVal) - $v2Raw) / 2, 2);
                    }

                    $s1 = $v1Raw;
                    if ($fld === 'revenue' && $s1 !== null && $s1 < 0) $s1 = 0;
                    if ($s1 !== null) $standaloneMap[$year][1][$fld] = round($s1, 2);

                    $isQ2Standalone = isset($quarters[2]) && ($quarters[2]->data_source ?? '') === 'yfinance_tv';
                    $s2 = null;
                    if ($isQ2Standalone) {
                        $s2 = $v2Raw;
                    } elseif ($v2Raw !== null && $v1Raw !== null) {
                        $s2 = $v2Raw - $v1Raw;
                    }
                    // Pendapatan kumulatif yang turun berarti disajikan ulang atau salah satunya keliru. Kuartalnya tidak diketahui, jadi dikosongkan.
                    if (!$isQ2Standalone && $fld === 'revenue' && $s2 !== null && $s2 < 0) {
                        $s2 = null;
                    }
                    if ($s2 !== null) $standaloneMap[$year][2][$fld] = round($s2, 2);

                    $isQ3Standalone = isset($quarters[3]) && ($quarters[3]->data_source ?? '') === 'yfinance_tv';
                    $s3 = null;
                    if ($isQ3Standalone) {
                        $s3 = $v3Raw;
                    } elseif ($v3Raw !== null && ($isQ2Standalone || $v2Raw !== null)) {
                        $cum6M = $isQ2Standalone ? (($s1 ?? 0) + ($s2 ?? 0)) : $v2Raw;
                        $s3 = $v3Raw - $cum6M;
                    }
                    if (!$isQ3Standalone && $fld === 'revenue' && $s3 !== null && $s3 < 0) {
                        $s3 = null;
                    }
                    if ($s3 !== null) $standaloneMap[$year][3][$fld] = round($s3, 2);

                    $isQ4Standalone = isset($quarters[4]) && ($quarters[4]->data_source ?? '') === 'yfinance_tv';
                    $s4 = null;
                    if ($isQ4Standalone) {
                        $s4 = $v4Raw;
                    } elseif ($v4Raw !== null && $v3Raw !== null) {
                        $s4 = $v4Raw - $v3Raw;
                    } elseif ($annVal !== null && $v3Raw !== null) {
                        $s4 = $annVal - $v3Raw;
                    } elseif ($annVal !== null && $s1 !== null && $s2 !== null && $s3 !== null) {
                        $s4 = $annVal - ($s1 + $s2 + $s3);
                    }

                    if (!$isQ4Standalone && $fld === 'revenue' && $s4 !== null && $s4 < 0) {
                        $s4 = null;
                    }
                    if ($s4 !== null) $standaloneMap[$year][4][$fld] = round($s4, 2);
                }
            }
        }

        // Laba kotor kuartal yang pendapatannya tidak bisa dihitung juga tidak dipakai, karena berasal dari dua laporan yang sama.
        foreach ($standaloneMap as $year => $perKuartal) {
            foreach ($perKuartal as $q => $pos) {
                if (isset($pos['gross_profit']) && !isset($pos['revenue']) && $q > 1 && isset($qByYear[$year][$q]->revenue, $qByYear[$year][$q - 1]->revenue)) {
                    unset($standaloneMap[$year][$q]['gross_profit']);
                }
            }
        }

        $getStandaloneVal = function ($fItem, $field) use (&$standaloneMap, $flowFieldsToUnaccumulate, $getQuarterNum) {
            $qNum = $getQuarterNum($fItem);
            $year = $fItem->year;

            if (isset($standaloneMap[$year][$qNum][$field])) {
                $val = $standaloneMap[$year][$qNum][$field];
                if ($field === 'revenue' && $val < 0) return 0;
                return $val;
            }

            $currVal = isset($fItem->$field) && $fItem->$field !== null ? (float)$fItem->$field : null;
            if ($currVal === null) return null;
            if (!in_array($field, $flowFieldsToUnaccumulate)) return $currVal;

            if ($qNum === 1) {
                if ($field === 'revenue' && $currVal < 0) return 0;
                return $currVal;
            }
            return null;
        };

        // Satu kuartal hanya pasti kalau laporan kumulatif periode itu dan periode sebelumnya sama-sama punya angkanya. Selain itu hasilnya taksiran (lihat di atas) dan
        // tidak dipakai diagram Arus Laba Rugi: 9M26 dibagi tiga bukan 3Q26.
        $dasar = fn (int $tahun, int $q) => $angka->dasar($tahun, $q, !empty($qByYear[$tahun][$q]->dari_pembanding));
        $dasarSama = fn (int $tahun, int $a, int $b) => empty($qByYear[$tahun][$a]->dari_pembanding) && empty($qByYear[$tahun][$b]->dari_pembanding)
            || \App\Services\LaporanKeuangan\AngkaLaporan::dasarSama($dasar($tahun, $a), $dasar($tahun, $b));
        $adaDiLaporan = function (int $tahun, int $q, string $kolom) use ($qByYear, $annByYear, $dasarSama): bool {
            $punya = fn (int $k, string $c) => isset($qByYear[$tahun][$k]->$c) || $k === 4 && isset($annByYear[$tahun]->$c);
            $satuKuartal = $q === 1 || ($qByYear[$tahun][$q]->data_source ?? '') === 'yfinance_tv';
            if ($kolom === 'operating_profit' && !$satuKuartal) {
                // Laba usaha dihitung dari akunnya, jadi dua laporan yang akunnya beda tidak bisa dikurangkan.
                foreach (['selling_expenses', 'general_admin_expenses', 'other_operating_income', 'other_operating_expenses'] as $c) {
                    if ($punya($q, $c) !== $punya($q - 1, $c)) {
                        return false;
                    }
                }
            }

            if (!$punya($q, $kolom) || !$satuKuartal && (!$punya($q - 1, $kolom) || !$dasarSama($tahun, $q, $q - 1))) {
                return false;
            }
            // Selisih yang mustahil dikosongkan di atas.
            $angka = fn (int $k) => (float) ($qByYear[$tahun][$k]->$kolom ?? $annByYear[$tahun]->$kolom ?? 0);

            return $satuKuartal || !($kolom === 'revenue' && $angka($q) < $angka($q - 1));
        };
        // Pendapatan dan laba satu kuartal hanya ditampilkan kalau memang selisih dua laporan. 9M dibagi tiga bukan 3Q.
        foreach ($standaloneMap as $tahun => $perKuartal) {
            foreach (array_keys($perKuartal) as $q) {
                foreach (\App\Services\LaporanKeuangan\AngkaLaporan::POS as $pos) {
                    if (isset($standaloneMap[$tahun][$q][$pos]) && !$adaDiLaporan((int) $tahun, $q, $pos)) {
                        unset($standaloneMap[$tahun][$q][$pos]);
                    }
                }
            }
        }
        $taksiran = [];

        $isBank = strtolower(trim((string)($stock->sub_industry ?? ''))) === 'banks';
        $arusKasBebas = \App\Services\LaporanKeuangan\ArusKasBebas::untuk($code, $isOriginallyUsd ? $items : $allFinancials);
        $kasYtd = array_fill_keys(['cfo', 'cfi', 'cff', 'capex', 'fcf'], []);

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
            $niVal = $getStandaloneVal($f, 'net_profit');
            $ebtValRaw = $getStandaloneVal($f, 'profit_before_tax');

            if ($isBank) {
                $bankFinInc = (float)($getStandaloneVal($f, 'finance_income') ?? 0);
                $bankIntExp = abs((float)($getStandaloneVal($f, 'interest_expense') ?? 0));
                // Pola B bank: revenue hanya terisi sub-akun kecil sementara Pendapatan bunga masuk di finance_income
                if ($bankFinInc > 0 && ($revVal === null || $revVal < $bankFinInc * 0.25)) {
                    $revVal = round($bankFinInc, 2);
                }
                if ($gpVal === null && $revVal !== null && $revVal > 0 && $bankIntExp >= 0) {
                    $gpVal = round($revVal - $bankIntExp, 2);
                }
            }

            // EBITDA Engine V2 Helper Closures
            $asExpense = fn($v) => $v === null ? null : abs((float)$v);
            $asIncome = fn($v) => $v === null ? null : abs((float)$v);
            $asSigned = fn($v) => $v === null ? null : (float)$v;

            // 1. D&A Aggregator
            $daTotal = $getStandaloneVal($f, 'da_total');
            if ($daTotal !== null) {
                $daTotal = abs((float)$daTotal);
            } else {
                $depPpe = $asExpense($getStandaloneVal($f, 'depreciation_ppe'));
                $depRou = $asExpense($getStandaloneVal($f, 'depreciation_rou'));
                $depAmort = $asExpense($getStandaloneVal($f, 'amortization_intangible'));
                $depDepletion = $asExpense($getStandaloneVal($f, 'depletion'));
                $depFallback = $asExpense($getStandaloneVal($f, 'depreciation'));

                $parts = [$depPpe, $depRou, $depAmort, $depDepletion];
                $available = array_filter($parts, fn($v) => $v !== null);
                if (count($available) > 0) {
                    $daTotal = array_sum($available);
                } elseif ($depFallback !== null) {
                    $daTotal = $depFallback;
                } else {
                    $daTotal = null;
                }
            }
            $depreciationVal = $daTotal;

            // 2. Operating EBIT Hierarchy
            // Priority 1: reported operating profit
            $operatingEbit = $asSigned($getStandaloneVal($f, 'operating_profit'));

            // Priority 2: reconstruct from operating lines
            if ($operatingEbit === null) {
                $gpCalc = $asSigned($getStandaloneVal($f, 'gross_profit'));
                $sellCalc = $asExpense($getStandaloneVal($f, 'selling_expenses'));
                $gaCalc = $asExpense($getStandaloneVal($f, 'general_admin_expenses'));
                $opIncCalc = $asIncome($getStandaloneVal($f, 'other_operating_income'));
                $opExpCalc = $asExpense($getStandaloneVal($f, 'other_operating_expenses'));

                $hasOperatingComponents = ($gpCalc !== null && $sellCalc !== null && $gaCalc !== null);
                if ($hasOperatingComponents) {
                    $operatingEbit = $gpCalc - $sellCalc - $gaCalc + ($opIncCalc ?? 0) - ($opExpCalc ?? 0);
                }
            }

            // Priority 3: reconstruct from PBT only when bridge is complete (skip for banks)
            if ($operatingEbit === null && !$isBank) {
                $pbtCalc = $asSigned($getStandaloneVal($f, 'profit_before_tax'));
                $finCostCalc = $asExpense($getStandaloneVal($f, 'finance_cost') ?? $getStandaloneVal($f, 'interest_expense'));
                $finIncCalc = $asIncome($getStandaloneVal($f, 'finance_income'));
                $assocCalc = $asSigned($getStandaloneVal($f, 'share_profit_associate'));
                $jvCalc = $asSigned($getStandaloneVal($f, 'share_profit_jv'));
                $finalTaxCalc = $asExpense($getStandaloneVal($f, 'final_tax_expense'));
                $nonOpIncCalc = $asIncome($getStandaloneVal($f, 'other_non_operating_income'));
                $nonOpExpCalc = $asExpense($getStandaloneVal($f, 'other_non_operating_expense'));

                $completePbtBridge = ($pbtCalc !== null && $finCostCalc !== null);
                if ($completePbtBridge) {
                    $operatingEbit = $pbtCalc + $finCostCalc - ($finIncCalc ?? 0) - ($assocCalc ?? 0) - ($jvCalc ?? 0) + ($finalTaxCalc ?? 0) - ($nonOpIncCalc ?? 0) + ($nonOpExpCalc ?? 0);
                }
            }

            $opVal = $operatingEbit !== null ? round($operatingEbit, 2) : null;
            $ebtVal = $ebtValRaw !== null ? round($ebtValRaw, 2) : ($opVal !== null ? $opVal : $niVal);

            // 3. EBITDA Calculation (Normalized)
            $ebitdaCalculated = ($operatingEbit !== null && $daTotal !== null)
                ? round($operatingEbit + $daTotal, 2)
                : ($operatingEbit !== null ? round($operatingEbit, 2) : null);
            $ebitdaReported = $asSigned($getStandaloneVal($f, 'ebitda_reported') ?? $getStandaloneVal($f, 'ebitda'));

            // Calculated standardized EBITDA first; reported only as fallback.
            $ebitdaNormalized = $ebitdaCalculated !== null ? $ebitdaCalculated : $ebitdaReported;
            $ebitdaVal = $ebitdaNormalized;
            if ($ebitdaVal !== null) {
                $qNum = $getQuarterNum($f);
                $standaloneMap[$f->year][$qNum]['ebitda'] = $ebitdaVal;
            }

            // Akun rinci: angka laporan (nol juga angka) atau null kalau tidak diketahui
            $pasti = fn (string $kolom, float $v) => $adaDiLaporan((int) $f->year, $getQuarterNum($f), $kolom) ? round($v, 2) : null;
            $taksiran[] = array_values(array_filter(['revenue', 'gross_profit', 'operating_profit', 'profit_before_tax', 'net_profit', 'net_profit_parent'], fn ($k) => $getStandaloneVal($f, $k) !== null && !$adaDiLaporan((int) $f->year, $getQuarterNum($f), $k)));
            $sellEx = abs((float)($getStandaloneVal($f, 'selling_expenses') ?? 0));
            $gaEx = abs((float)($getStandaloneVal($f, 'general_admin_expenses') ?? 0));
            $otherOpIncVal = abs((float)($getStandaloneVal($f, 'other_operating_income') ?? 0));
            $otherOpExpVal = abs((float)($getStandaloneVal($f, 'other_operating_expenses') ?? 0));
            $interestExpense = abs((float)($getStandaloneVal($f, 'interest_expense') ?? 0));
            if ($isBank && $interestExpense <= 0 && $gpVal !== null && $revVal !== null && $revVal > $gpVal) {
                $interestExpense = round($revVal - $gpVal, 2);
            }
            $assocVal = (float)($getStandaloneVal($f, 'share_profit_associate') ?? 0);
            $jvVal = (float)($getStandaloneVal($f, 'share_profit_jv') ?? 0);
            $finIncVal = $isBank ? 0.0 : (float)($getStandaloneVal($f, 'finance_income') ?? 0);
            $nonOpIncVal = abs((float)($getStandaloneVal($f, 'other_non_operating_income') ?? 0));
            $nonOpExpVal = abs((float)($getStandaloneVal($f, 'other_non_operating_expense') ?? 0));
            $finalTaxVal = abs((float)($getStandaloneVal($f, 'final_tax_expense') ?? 0));

            $poValRaw = $getStandaloneVal($f, 'net_profit_parent');
            $poVal = $poValRaw !== null ? $poValRaw : $niVal;

            $asVal = $f->total_assets !== null ? (float)$f->total_assets : null;
            $cashVal = $f->cash_and_equivalents !== null ? (float)$f->cash_and_equivalents : null;
            $invVal = $f->inventory !== null ? (float)$f->inventory : null;
            $lbVal = $f->total_liabilities !== null ? (float)$f->total_liabilities : null;
            $debtVal = $f->interest_bearing_debt !== null ? (float)$f->interest_bearing_debt : null;
            $eqVal = $f->total_equity !== null ? (float)$f->total_equity : null;

            if (($asVal === null || $asVal <= 0) && ($lbVal !== null && $lbVal > 0) && ($eqVal !== null && $eqVal > 0)) {
                $asVal = round($lbVal + $eqVal, 2);
            }

            $cfoVal = $getStandaloneVal($f, 'operating_cash_flow');
            $cfiVal = $getStandaloneVal($f, 'investing_cash_flow');
            $cffVal = $getStandaloneVal($f, 'financing_cash_flow');
            // Capex dan FCF selalu berpasangan dari laporan yang sama. Aturan sumbernya ada di ArusKasBebas.
            $bebas = $arusKasBebas->kuartal((int) $f->year, $getQuarterNum($f));
            $capexVal = $bebas ? round($bebas['capex'] / 1e9, 2) : null;
            $fcfVal = $bebas ? round($bebas['fcf'] / 1e9, 2) : null;
            $sejakAwal = $arusKasBebas->sejakAwalTahun((int) $f->year, $getQuarterNum($f));
            foreach ($kasYtd as $nama => $_) {
                $kasYtd[$nama][] = isset($sejakAwal[$nama]) ? round($sejakAwal[$nama] / 1e9, 2) : null;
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
            $rec[] = (isset($f->accounts_receivable) && $f->accounts_receivable !== null) ? (float)$f->accounts_receivable : ((isset($f->receivables) && $f->receivables !== null) ? (float)$f->receivables : null);
            $inv[] = $invVal;
            $currAssets[] = (isset($f->current_assets) && $f->current_assets !== null) ? (float)$f->current_assets : null;
            $nonCurrAssets[] = (isset($f->non_current_assets) && $f->non_current_assets !== null) ? (float)$f->non_current_assets : null;
            $lb[] = $lbVal;
            $selling_expenses[] = $pasti('selling_expenses', $sellEx);
            $general_admin_expenses[] = $pasti('general_admin_expenses', $gaEx);
            $other_operating_income[] = $pasti('other_operating_income', $otherOpIncVal);
            $other_operating_expenses[] = $pasti('other_operating_expenses', $otherOpExpVal);
            $interest_expense[] = $pasti('interest_expense', $interestExpense) ?? ($isBank && $adaDiLaporan((int) $f->year, $getQuarterNum($f), 'gross_profit') && $interestExpense > 0 ? $interestExpense : null);
            $share_profit_associate[] = $pasti('share_profit_associate', $assocVal);
            $share_profit_jv[] = $pasti('share_profit_jv', $jvVal);
            $finance_income[] = $isBank ? null : $pasti('finance_income', $finIncVal);
            $other_non_operating_income[] = $pasti('other_non_operating_income', $nonOpIncVal);
            $other_non_operating_expense[] = $pasti('other_non_operating_expense', $nonOpExpVal);
            $final_tax_expense[] = $pasti('final_tax_expense', $finalTaxVal);
            $depreciation[] = $depreciationVal;
            $rawSegs = !empty($f->rev_segments)
                ? (is_string($f->rev_segments) ? json_decode($f->rev_segments, true) : (array)$f->rev_segments)
                : [];
            $rev_segments[] = is_array($rawSegs) ? $this->normalizeRevSegmentsForBuild($rawSegs, (float) ($pendapatanLapor[$f->id] ?? 0)) : [];
            // Pendapatan kumulatif dalam mata uang laporannya, untuk mencocokkan jumlah segmen di Sankey (angka lainnya sudah dirupiahkan)
            $rev_lapor[] = $isOriginallyUsd && isset($pendapatanLapor[$f->id]) ? (float) $pendapatanLapor[$f->id] : null;
            $shortTermLiab[] = (isset($f->short_term_liabilities) && $f->short_term_liabilities !== null) ? (float)$f->short_term_liabilities : null;
            $longTermLiab[] = (isset($f->long_term_liabilities) && $f->long_term_liabilities !== null) ? (float)$f->long_term_liabilities : null;
            $debt[] = $debtVal;
            $eq[] = $eqVal;
            $cfo[] = $cfoVal;
            $cfi[] = $cfiVal;
            $cff[] = $cffVal;
            $capex[] = $capexVal;
            $fcf[] = $fcfVal;

            $rawShares = $shares;
            if (isset($f->shares_outstanding) && (float)$f->shares_outstanding > 0) {
                $rawShares = (float)$f->shares_outstanding;
            }
            $shArr[] = $rawShares;

            $bvpsVal = (isset($f->bvps) && $f->bvps !== null) ? (float)$f->bvps : null;
            // Sama dengan EPS: nilai buku yang jauh dari ekuitas dibagi saham (AADI 1Q26 sudah rupiah tapi barisnya dolar) dihitung dari ekuitasnya.
            if ($bvpsVal && $rawShares > 0 && $eqVal && ($hitung = $eqVal * 1e9 / $rawShares) && ($bvpsVal / $hitung > 30 || $bvpsVal / $hitung < 1 / 30)) {
                $bvpsVal = null;
            }
            if ($bvpsVal === null && $rawShares > 0 && $eqVal) {
                $bvpsVal = round(($eqVal * 1e9) / $rawShares, 2);
            }
            // Nilai buku di data saham milik laporan terbaru, bukan kuartal lama yang ekuitasnya tidak diketahui atau minus.
            if ($bvpsVal === null && $eqVal === null && $f === end($allFinConverted) && isset($stock->book_value) && (float)$stock->book_value > 0) {
                $bvpsVal = (float)$stock->book_value;
            }
            $bvpsArr[] = $bvpsVal;

            $npmArr[] = ($revVal && $revVal > 0 && $niVal !== null) ? round(($niVal / $revVal) * 100, 2) : null;
            $roeArr[] = ($eqVal && $eqVal > 0 && $niVal !== null) ? round(($niVal / $eqVal) * 100, 2) : null;
            $roaArr[] = ($asVal && $asVal > 0 && $niVal !== null) ? round(($niVal / $asVal) * 100, 2) : null;
            $derArr[] = ($eqVal && $eqVal > 0 && $lbVal !== null) ? round($lbVal / $eqVal, 3) : null;

            $qDate = end($periods) ?: null;
            $quarterPrice = null;
            if ($qDate && $riskDataObj && !empty($riskDataObj['dates'])) {
                $rDates = $riskDataObj['dates'];
                $rCloses = $riskDataObj['close'];
                for ($dIdx = count($rDates) - 1; $dIdx >= 0; $dIdx--) {
                    if ($rDates[$dIdx] <= $qDate && isset($rCloses[$dIdx]) && $rCloses[$dIdx] > 0) {
                        $quarterPrice = (float)$rCloses[$dIdx];
                        break;
                    }
                }
            }
            if (!$quarterPrice) {
                $quarterPrice = (isset($f->price) && $f->price) ? (float)$f->price : ($latestPx ?: null);
            }
            $pxArr[] = $quarterPrice;
        }

        // TTM Calculations
        $revTTM = []; $niTTM = []; $poTTM = []; $gpTTM = []; $ebitdaTTM = []; $npmTTM = [];
        $cfoTTM = []; $cfiTTM = []; $cffTTM = []; $fcfTTM = []; $capexTTM = [];

        // Kumulatif satu periode dalam miliar rupiah: ringkasannya dulu, lalu xlsx (termasuk kolom tahun sebelumnya di laporan setahun sesudahnya).
        $kumulatif = function (string $fld, int $tahun, int $q) use ($qByYear, $annByYear, $angka, $arusKasBebas): ?float {
            $r = $qByYear[$tahun][$q] ?? null;
            // Pendapatan ringkasan yang jauh lebih kecil dari kuartal sebelumnya di tahun itu bukan angka sejak awal tahun (EXCL 4Q23).
            $turun = fn (object $r) => $fld === 'revenue' && $q > 1 && empty($r->dari_xlsx) && isset($qByYear[$tahun][$q - 1]->revenue) && $r->revenue < $qByYear[$tahun][$q - 1]->revenue * 0.9;
            if (isset($r->$fld) && ($r->data_source ?? '') !== 'yfinance_tv' && !$turun($r)) {
                return (float) $r->$fld;
            }
            if ($q === 4 && isset($annByYear[$tahun]->$fld) && !$turun($annByYear[$tahun])) {
                return (float) $annByYear[$tahun]->$fld;
            }
            $kas = ['operating_cash_flow' => 'cfo', 'investing_cash_flow' => 'cfi', 'financing_cash_flow' => 'cff'][$fld] ?? null;
            $v = $kas ? ($arusKasBebas->sejakAwalTahun($tahun, $q)[$kas] ?? null)
                : (in_array($fld, \App\Services\LaporanKeuangan\AngkaLaporan::POS, true) ? $angka->rupiah($fld, $tahun, $q) : null);

            return $v === null ? null : round($v / 1e9, 2);
        };

        $calcTTMField = function ($fld, $k) use ($allFinConverted, $getQuarterNum, $standaloneMap, $adaDiLaporan, $kumulatif, $qByYear, $annByYear, $angka, $dasarSama) {
            $tahun = (int) $allFinConverted[$k]->year;
            $q = $getQuarterNum($allFinConverted[$k]);

            // Jumlah empat kuartal, supaya sama dengan grafik per kuartal. Kuartal hasil taksiran tidak ikut dijumlahkan.
            $jumlah = 0.0;
            for ($n = $tahun * 4 + $q - 1, $langkah = 0; $langkah < 4; $n--, $langkah++) {
                [$t, $kq] = [intdiv($n, 4), $n % 4 + 1];
                $v = $standaloneMap[$t][$kq][$fld] ?? null;
                if ($v === null || $fld !== 'ebitda' && !$adaDiLaporan($t, $kq, $fld)) {
                    $jumlah = null;
                    break;
                }
                $jumlah += (float) $v;
            }
            if ($jumlah !== null) return round($jumlah, 2);
            if ($fld === 'ebitda') return null;

            // Setahun lalu + sejak awal tahun ini - periode yang sama tahun lalu. Laporan 4Q sudah setahun penuh. Tidak ada yang disetahunkan dari satu kuartal.
            $kini = $kumulatif($fld, $tahun, $q);
            if ($q === 4 || $kini === null) return $kini;
            $setahun = $kumulatif($fld, $tahun - 1, 4);
            $lalu = $kumulatif($fld, $tahun - 1, $q);
            if ($setahun === null || $lalu === null || $fld === 'revenue' && $setahun < $lalu) return null;
            if (!$dasarSama($tahun - 1, 4, $q) || !isset($qByYear[$tahun - 1][4]->$fld) && !isset($annByYear[$tahun - 1]->$fld) && !$angka->sedasar($tahun, $q)) return null;

            return round($setahun + $kini - $lalu, 2);
        };

        for ($k = 0; $k < count($rev); $k++) {
            $rT = $calcTTMField('revenue', $k);
            $nT = $calcTTMField('net_profit', $k);
            $pT = $calcTTMField('net_profit_parent', $k) ?: $nT;
            $gpT = $calcTTMField('gross_profit', $k);
            $ebT = $calcTTMField('ebitda', $k);
            $cfoT = $calcTTMField('operating_cash_flow', $k);
            $cfiT = $calcTTMField('investing_cash_flow', $k);
            $cffT = $calcTTMField('financing_cash_flow', $k);
            $bebasT = $arusKasBebas->ttm((int) $allFinConverted[$k]->year, $getQuarterNum($allFinConverted[$k]));
            $fcfT = $bebasT ? round($bebasT['fcf'] / 1e9, 2) : null;

            $revTTM[]    = ($rT !== null && $rT > 0) ? $rT : null;
            $niTTM[]     = $nT;
            $poTTM[]     = $pT;
            $gpTTM[]     = $gpT;
            $ebitdaTTM[] = $ebT;
            $npmTTM[]    = ($rT !== null && $rT > 0 && $nT !== null) ? round(($nT / $rT) * 100, 2) : null;
            $cfoTTM[]    = $cfoT;
            $cfiTTM[]    = $cfiT;
            $cffTTM[]    = $cffT;
            $fcfTTM[]    = $fcfT;
            $capexTTM[]  = $bebasT ? round($bebasT['capex'] / 1e9, 2) : null;
        }

        // Hitung Indikator Finansial Dinamis: Unified EPS TTM & Discrete EPS
        for ($k = 0; $k < count($rev); $k++) {
            $fCurr = $allFinConverted[$k] ?? null;
            $netProfitTTM = $poTTM[$k] ?? ($niTTM[$k] ?? null);
            if ($netProfitTTM === null && count($rev) < 4) {
                // Emiten yang baru tercatat belum punya empat kuartal. P/E dan EPS-nya disetahunkan dari laporan terakhirnya, angka TTM lainnya tetap kosong.
                $sejakAwal = $kumulatif('net_profit_parent', (int) $fCurr->year, $getQuarterNum($fCurr)) ?? $kumulatif('net_profit', (int) $fCurr->year, $getQuarterNum($fCurr));
                $netProfitTTM = $sejakAwal === null ? null : round($sejakAwal / $getQuarterNum($fCurr) * 4, 2);
            }
            $discreteNetProfit = $po[$k] ?? ($ni[$k] ?? null);
            $shCount = $shArr[$k] ?? ($shares > 0 ? $shares : null);
            if (!$shCount && isset($eq[$k]) && $eq[$k] > 0 && isset($stock->book_value) && (float)$stock->book_value > 0) {
                $shCount = round(($eq[$k] * 1e9) / (float)$stock->book_value);
            }

            // 1. EPS TTM Utama: Trailing 12-Month Net Profit dibagi Jumlah Saham Beredar
            // Standar baku pasar modal / Stockbit: TTM adalah akumulasi 4 kuartal berjalan.
            // DILARANG mengalikan EPS kuartal tunggal dengan faktor statis (4x/2x/1.33x) karena di Q4 sering berisi EPS 1 kuartal
            // yang menyebabkan lonjakan hiperbola dan jurang cliff-jump patah vertikal (Pasal 27 .cursorrules).
            $qNum = $fCurr ? $getQuarterNum($fCurr) : 1;
            $qRateAvg = (float)(\App\Services\CurrencyExchangeService::getQuarterRates((int)($fCurr->year ?? 2026), $qNum)['avg'] ?: 16000.0);

            if ($shCount > 0 && $netProfitTTM !== null) {
                $epsTTMVal = round(($netProfitTTM * 1e9) / $shCount, 2);
            } else {
                $rawEps = (isset($fCurr->eps) && $fCurr->eps !== null && is_numeric($fCurr->eps)) && ($shCount <= 0 || count($rev) < 4) ? (float)$fCurr->eps : null;
                if ($rawEps !== null && empty($fCurr->is_usd_converted) && isset($fCurr->currency) && str_contains(strtolower((string)$fCurr->currency), 'usd')) {
                    $rawEps = round($rawEps * $qRateAvg, 4);
                }
                $isAnnual = isset($fCurr->period_type) && strtolower((string)$fCurr->period_type) === 'annual';
                $annualFactor = $isAnnual ? 1.0 : ($qNum === 2 ? 2.0 : ($qNum === 3 ? (4.0 / 3.0) : ($qNum === 4 ? 1.0 : 4.0)));
                $epsTTMVal = $rawEps !== null ? round($rawEps * $annualFactor, 2) : null;
            }

            // 2. Discrete EPS per kuartal (jika USD, selisihkan dalam USD mentah dulu lalu kalikan rate_avg kuartal tersebut)
            $rawFinCurr = $allFinancials[$k] ?? null;
            // Baris sebelumnya bisa dua kuartal di belakang (emiten yang hanya melapor 2Q dan 4Q), jadi kuartalnya ikut dicocokkan.
            $berurutan = $k > 0 && isset($allFinConverted[$k - 1]) && (int) $allFinConverted[$k - 1]->year === (int) $fCurr->year && $getQuarterNum($allFinConverted[$k - 1]) === $qNum - 1;
            $rawFinPrev = $berurutan ? $allFinancials[$k - 1] : null;
            $rawEpsUsdCurr = ($isOriginallyUsd && $rawFinCurr && isset($rawFinCurr->eps) && is_numeric($rawFinCurr->eps)) ? (float)$rawFinCurr->eps : null;
            if ($rawEpsUsdCurr !== null && !str_contains(strtolower((string)($rawFinCurr->currency ?? '')), 'usd')) {
                $rawEpsUsdCurr = $rawEpsUsdCurr / 16000.0;
            }

            if ($isOriginallyUsd && $rawEpsUsdCurr !== null) {
                $rawEpsUsdPrev = ($rawFinPrev && isset($rawFinPrev->eps) && is_numeric($rawFinPrev->eps)) ? (float)$rawFinPrev->eps : null;
                if ($rawEpsUsdPrev !== null && !str_contains(strtolower((string)($rawFinPrev->currency ?? '')), 'usd')) {
                    $rawEpsUsdPrev = $rawEpsUsdPrev / 16000.0;
                }
                $discUsdEps = ($qNum === 1 || $rawEpsUsdPrev === null)
                    ? ($qNum > 1 ? null : $rawEpsUsdCurr) // tanpa laporan kuartal sebelumnya, satu kuartalnya tidak diketahui
                    : ($rawEpsUsdCurr - $rawEpsUsdPrev);
                $epsQVal = $discUsdEps === null ? null : round($discUsdEps * $qRateAvg, 2);
            } else {
                $rawEpsDiscrete = (isset($fCurr->eps) && $fCurr->eps !== null && is_numeric($fCurr->eps)) ? (float)$fCurr->eps : null;
                if ($rawEpsDiscrete !== null && empty($fCurr->is_usd_converted) && isset($fCurr->currency) && str_contains(strtolower((string)$fCurr->currency), 'usd')) {
                    $rawEpsDiscrete = round($rawEpsDiscrete * $qRateAvg, 4);
                }

                if ($rawEpsDiscrete !== null) {
                    $prevQuarterRawEps = null;
                    if ($berurutan) {
                        $prevItem = $allFinConverted[$k - 1];
                        if (isset($prevItem->eps) && $prevItem->eps !== null && is_numeric($prevItem->eps)) {
                            $pEps = (float)$prevItem->eps;
                            if (empty($prevItem->is_usd_converted) && isset($prevItem->currency) && str_contains(strtolower((string)$prevItem->currency), 'usd')) {
                                $prevQNum = $getQuarterNum($prevItem);
                                $prevAvg = (float)(\App\Services\CurrencyExchangeService::getQuarterRates((int)($prevItem->year ?? 2026), $prevQNum)['avg'] ?: 16000.0);
                                $pEps = round($pEps * $prevAvg, 4);
                            }
                            $prevQuarterRawEps = $pEps;
                        }
                    }

                    if ($qNum === 1 || $prevQuarterRawEps === null) {
                        $epsQVal = $qNum > 1 ? ($shCount > 0 && $discreteNetProfit !== null ? round($discreteNetProfit * 1e9 / $shCount, 2) : null) : $rawEpsDiscrete;
                    } else {
                        $epsQVal = round($rawEpsDiscrete - $prevQuarterRawEps, 2);
                    }
                } else {
                    $epsQVal = ($shCount > 0 && $discreteNetProfit !== null) ? round(($discreteNetProfit * 1e9) / $shCount, 2) : null;
                }
            }

            $epsArr[$k] = $epsTTMVal;
            // Laba per saham laporan dolar tersimpan dua desimal (US$0,0078 jadi 0,01), jadi dihitung dari labanya.
            if ($isOriginallyUsd && $shCount > 0 && $discreteNetProfit !== null) {
                $epsQVal = round(($discreteNetProfit * 1e9) / $shCount, 2);
            }
            if ($epsQVal !== null && $discreteNetProfit !== null) {
                $epsQVal = round($epsQVal * \App\Services\LaporanKeuangan\LabaPerSaham::pengali((float) $epsQVal, $discreteNetProfit * 1e9, (float) $shCount), 2);
            }
            // Laba per saham yang tertulis ada yang satuannya lain atau bukan laba per saham. Yang bedanya puluhan kali dari laba dibagi saham dihitung dari labanya.
            if ($epsQVal && $discreteNetProfit && $shCount > 0 && ($hitung = $discreteNetProfit * 1e9 / $shCount) && max(abs($epsQVal / $hitung), abs($hitung / $epsQVal)) > 30) {
                $epsQVal = round($hitung, 2);
            }
            $epsQArr[$k] = $epsQVal;

            if (isset($eq[$k]) && $eq[$k] > 0 && $netProfitTTM !== null) {
                $roeArr[$k] = round(($netProfitTTM / $eq[$k]) * 100, 2);
            } else {
                $roeArr[$k] = null;
            }
            if (isset($as[$k]) && $as[$k] > 0 && $netProfitTTM !== null) {
                $roaArr[$k] = round(($netProfitTTM / $as[$k]) * 100, 2);
            } else {
                $roaArr[$k] = null;
            }

            // P/E Ratio WAJIB TTM (Harga / EPS TTM), jika laba negatif hitung P/E negatif riilnya (Pasal 18 .cursorrules)
            if ($netProfitTTM !== null && $netProfitTTM < 0 && $shCount > 0) {
                $calcEpsForPe = ($netProfitTTM * 1e9) / $shCount;
            } elseif ($netProfitTTM && $shCount > 0) {
                $calcEpsForPe = ($netProfitTTM * 1e9) / $shCount; // EPS yang ditampilkan dibulatkan dua desimal, terlalu kasar untuk laba tipis
            } elseif ($epsTTMVal !== null && $epsTTMVal != 0) {
                $calcEpsForPe = $epsTTMVal;
            } else {
                $calcEpsForPe = count($rev) < 4 && $epsQVal ? $epsQVal * 4 : null;
            }
            if (isset($pxArr[$k]) && $pxArr[$k] > 0 && $calcEpsForPe !== null && $calcEpsForPe != 0) {
                $calcPer = round($pxArr[$k] / $calcEpsForPe, 2);
                $perArr[$k] = (abs($calcPer) <= 500) ? $calcPer : null;
            } else {
                $perArr[$k] = null;
            }

            if (isset($pxArr[$k]) && $pxArr[$k] > 0 && $shCount > 0 && isset($eq[$k]) && $eq[$k] > 0) {
                $pbvArr[$k] = round($pxArr[$k] / (($eq[$k] * 1e9) / $shCount), 2);
            } else {
                $pbvArr[$k] = null;
            }

            // Satuan laporannya tidak bisa dipastikan: rasio harganya dikosongkan, bukan ditebak. P/E memakai empat kuartal, jadi keempatnya harus pasti.
            $ragu = fn ($n) => $n >= 0 && !empty($skalaLaporan[spl_object_id($allFinancials[$n])]['ragu']);
            if ($ragu($k)) {
                $pbvArr[$k] = $bvpsArr[$k] = null;
            }
            if ($ragu($k) || $ragu($k - 1) || $ragu($k - 2) || $ragu($k - 3)) {
                $perArr[$k] = $epsArr[$k] = null;
            }
        }

        // Process Annual Financials Data
        $annualItems = $annualItemsForCode->sortBy('year')->values();
        $annLabels = []; $annRev = []; $annGp = []; $annOp = []; $annEbt = []; $annNi = []; $annPo = [];
        $annAs = []; $annCash = []; $annLb = []; $annEq = []; $annCfo = []; $annCfi = []; $annCff = [];
        $annCapex = []; $annEps = []; $annBvps = []; $annNpm = [];

        foreach ($annualItems as $afRaw) {
            $af = $convertRecordFields($afRaw);
            $annLabels[] = "FY " . substr((string)$af->year, -2);
            $annCurr = $af->currency ?? 'IDR';
            $annRates = \App\Services\CurrencyExchangeService::getQuarterRates((int)$af->year, 4);
            $needsUsdAnnConv = empty($af->is_usd_converted) && str_contains(strtolower((string)$annCurr), 'usd');
            $annAvgRate = $needsUsdAnnConv ? (float)($annRates['avg'] ?: 16000.0) : 1.0;
            $annClosingRate = $needsUsdAnnConv ? (float)($annRates['closing'] ?: 16000.0) : 1.0;

            $annRev[] = $af->revenue;
            $annGp[] = $af->gross_profit;
            $annOp[] = $af->operating_profit;
            $annEbt[] = $af->profit_before_tax;
            $annNi[] = $af->net_profit;
            $annPo[] = $af->net_profit_parent ?: end($annNi);
            $annAs[] = $af->total_assets;
            $annCash[] = $af->cash_and_equivalents;
            $annLb[] = $af->total_liabilities;
            $annEq[] = $af->total_equity;
            $annCfo[] = $af->operating_cash_flow;
            $annCfi[] = $af->investing_cash_flow;
            $annCff[] = $af->financing_cash_flow;
            $annCapex[] = ($bebasA = $arusKasBebas->tahunan((int) $af->year)) ? round($bebasA['capex'] / 1e9, 2) : null;
            $annEps[] = $isOriginallyUsd && $shares > 0 && end($annPo) !== null ? round(end($annPo) * 1e9 / $shares, 2)
                : ((isset($af->eps) && $af->eps !== null) ? round((float)$af->eps * $annAvgRate * \App\Services\LaporanKeuangan\LabaPerSaham::pengali((float)$af->eps * $annAvgRate, end($annPo) === null ? null : end($annPo) * 1e9, (float)$shares), 2) : null);
            $annBvps[] = (isset($af->bvps) && $af->bvps !== null) ? round((float)$af->bvps * $annClosingRate, 2) : null;

            $rB = end($annRev) ?: null;
            $nB = end($annNi) ?: null;
            $annNpm[] = ($rB && $rB > 0 && $nB !== null) ? round(($nB / $rB) * 100, 2) : null;
        }

        // Empat kuartal pertama tidak punya pembanding di riwayatnya, jadi YoY-nya memakai kolom tahun sebelumnya di laporan.
        $setahunLalu = [];
        foreach (['rev' => 'revenue', 'gp' => 'gross_profit', 'ni' => 'net_profit', 'po' => 'net_profit_parent'] as $nama => $fld) {
            foreach (array_slice($allFinConverted, 0, 4) as $k => $f) {
                [$t, $q] = [(int) $f->year - 1, $getQuarterNum($f)];
                $satu = $angka->kuartal($fld, $t, $q);
                $setahunLalu["{$nama}_q"][$k] = $satu === null ? null : round($satu / 1e9, 2);
                $setahunLalu["{$nama}_ttm"][$k] = $q === 4 ? $kumulatif($fld, $t, 4) : null;
            }
        }

        // Kuartal tanpa pendapatan dan sebabnya, untuk keterangan di kartu. Terisi sendiri begitu laporannya terbaca.
        $kosong = [];
        $belumTercatat = fn (int $t, int $q) => $mulaiDagang && sprintf('%d-%02d-31', $t, $q * 3) < $mulaiDagang;
        $urut = array_map(fn ($f) => (int) $f->year * 4 + $getQuarterNum($f) - 1, $allFinConverted);
        for ($n = min($urut); $n <= max($urut); $n++) {
            [$t, $q] = [intdiv($n, 4), $n % 4 + 1];
            $k = array_search($n, $urut, true);
            if ($k !== false && $rev[$k] !== null) {
                continue;
            }
            $f = $k === false ? null : $allFinConverted[$k];
            $kini = $f ? $f->revenue ?? $kumulatif('revenue', $t, $q) : null;
            $kosong[] = [sprintf('%02d Q%d', $t % 100, $q), match (true) {
                $belumTercatat($t, $q) => 'belum tercatat di bursa',
                !$f => 'laporannya belum ada',
                !empty($f->satu_kuartal), $q > 1 && $kini !== null && $kumulatif('revenue', $t, $q - 1) > $kini => 'pendapatan sejak awal tahunnya lebih kecil dari kuartal sebelumnya, jadi tidak bisa diselisihkan',
                !empty($f->salah_baris) => 'pendapatan yang tersimpan milik baris lain, laporan aslinya belum terbaca',
                $kini === null => 'pendapatannya tidak ada di laporan',
                $q > 1 && $kumulatif('revenue', $t, $q - 1) !== null && !$dasarSama($t, $q, $q - 1) => 'laporannya disajikan ulang, jadi tidak bisa diselisihkan',
                $belumTercatat($t, $q - 1) => 'laporan ' . ($q - 1) . 'Q' . sprintf('%02d', $t % 100) . ' tidak ada karena belum tercatat di bursa',
                in_array($n - 1, $urut, true) => 'pendapatan ' . ($q - 1) . 'Q' . sprintf('%02d', $t % 100) . ' belum terbaca',
                default => 'laporan ' . ($q - 1) . 'Q' . sprintf('%02d', $t % 100) . ' belum ada',
            }];
        }

        $qrealCodePayload = [
            'real' => true,
            'ttm_pasti' => true, // tidak ada TTM yang disetahunkan, jadi tiga kuartal pertama juga boleh ditampilkan
            'setahun_lalu' => $setahunLalu,
            'kosong' => $kosong,
            'ticker' => $code,
            'currency' => $isOriginallyUsd ? 'USD' : 'IDR',
            'report_currency' => $isOriginallyUsd ? 'USD' : 'IDR',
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
            'gp_q' => array_values($gp),
            'op' => array_values($op),
            'op_q' => array_values($op),
            'ebitda' => array_values($ebitda),
            'ebitda_q' => array_values($ebitda),
            'ebt' => array_values($ebt),
            'ebt_q' => array_values($ebt),
            'selling_expenses' => array_values($selling_expenses),
            'general_admin_expenses' => array_values($general_admin_expenses),
            'other_operating_income' => array_values($other_operating_income),
            'other_operating_expenses' => array_values($other_operating_expenses),
            'interest_expense' => array_values($interest_expense),
            'share_profit_associate' => array_values($share_profit_associate),
            'share_profit_jv' => array_values($share_profit_jv),
            'finance_income' => array_values($finance_income),
            'other_non_operating_income' => array_values($other_non_operating_income),
            'other_non_operating_expense' => array_values($other_non_operating_expense),
            'final_tax_expense' => array_values($final_tax_expense),
            'taksiran' => array_values($taksiran),
            'depreciation' => array_values($depreciation),
            'rev_segments' => array_values($rev_segments),
            'rev_lapor' => $isOriginallyUsd ? $rev_lapor : [],
            'pbt' => array_values($ebt),
            'ni' => array_values($ni),
            'ni_q' => array_values($ni),
            'po' => array_values($po),
            'po_q' => array_values($po),
            'rev_ttm'    => array_values($revTTM),
            'ni_ttm'     => array_values($niTTM),
            'po_ttm'     => array_values($poTTM),
            'gp_ttm'     => array_values($gpTTM),
            'ebitda_ttm' => array_values($ebitdaTTM),
            'npm_ttm'    => array_values($npmTTM),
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
            'capex_ttm' => array_values($capexTTM),
            'kas_ytd' => $kasYtd, // sejak awal tahun, langsung dari laporan arus kasnya
            'eps' => array_values($epsArr),
            'eps_ttm' => array_values($epsArr),
            'eps_q' => array_values($epsQArr),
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
            'rev_ttm' => array_values($revTTM),
            'px'      => array_values($pxArr),
            'sh'      => array_values($shArr),
        ];

        $latestEps = end($epsArr) ?: null;
        $labaAkhir = end($poTTM) ?: (end($niTTM) ?: null);
        $sahamAkhir = end($shArr) ?: $shares;
        $epsUntukPer = end($epsArr) !== false && end($epsArr) !== null && $labaAkhir && $sahamAkhir > 0 ? $labaAkhir * 1e9 / $sahamAkhir : $latestEps;

        // Python EPS data is now injected directly into the core payload (PYTHON_EPS) for daily mapping in JS

        $latestBv = end($bvpsArr) ?: ($stock->book_value ? (float)$stock->book_value : null);
        $latestRoe = end($roeArr) ?: null;
        $latestDer = end($derArr) ?: null;
        $latestAs = end($as) ?: null;
        $latestLb = end($lb) ?: null;
        $latestEq = end($eq) ?: null;
        $latestRev = end($revTTM) ?: (end($rev) ?: null);
        $latestPo = end($poTTM);
        $latestNiTtm = end($niTTM);
        $latestNiQ = end($ni);
        $latestNi = ($latestPo !== false && $latestPo !== null)
            ? $latestPo
            : (($latestNiTtm !== false && $latestNiTtm !== null) ? $latestNiTtm : (($latestNiQ !== false) ? $latestNiQ : null));

        // P/E TTM Emiten: hitung riil apa adanya (positif maupun negatif untuk emiten rugi sesuai Pasal 18 .cursorrules)
        $latestPer = ($latestPx > 0 && $epsUntukPer !== null && $epsUntukPer != 0)
            ? round($latestPx / $epsUntukPer, 2)
            : null;
        if ($latestPer !== null && abs($latestPer) > 500) {
            $latestPer = null;
        }
        $isDeficiency = ($latestEq !== null && $latestEq <= 0) || ($latestBv !== null && $latestBv <= 0);
        $latestPbv = (!$isDeficiency && $latestPx && $latestBv && $latestBv > 0) ? round($latestPx / $latestBv, 2) : null;
        $marketCap = ($latestPx && $shares) ? round($latestPx * $shares, 2) : 0;

        $issList[] = [
            'c' => $code,
            'n' => $stock->name ?: $code,
            's' => $stock->sector ?: 'General',
            'si' => $stock->sub_industry ?: ($stock->sector ?: 'General'),
            'sic' => $stock->sub_industry_code ?: null,
            'px' => $latestPx,
            'sh' => $shares,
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

        return $qrealCodePayload;
    }

    /**
     * Merge tab payload into existing ticker json without corrupting other tabs.
     */
    protected function mergeAndSaveTickerData(string $code, array $tabPayload, string $tickerDataDir): void
    {
        $filePath = $tickerDataDir . "/{$code}.json";
        $existing = [];
        if (file_exists($filePath)) {
            $raw = @file_get_contents($filePath);
            if ($raw) {
                $decoded = json_decode($raw, true);
                if (is_array($decoded)) {
                    $existing = $decoded;
                }
            }
        }

        $merged = [
            'QREAL' => array_key_exists('QREAL', $tabPayload) ? $tabPayload['QREAL'] : ($existing['QREAL'] ?? null),
            'RISKDATA' => array_key_exists('RISKDATA', $tabPayload) ? $tabPayload['RISKDATA'] : ($existing['RISKDATA'] ?? null),
            'FLOWDATA' => array_key_exists('FLOWDATA', $tabPayload) ? $tabPayload['FLOWDATA'] : ($existing['FLOWDATA'] ?? null),
            'SMIDATA' => array_key_exists('SMIDATA', $tabPayload) ? $tabPayload['SMIDATA'] : ($existing['SMIDATA'] ?? null),
        ];

        // Diganti utuh lewat rename, supaya pemakai yang sedang memuat tidak menerima berkas setengah jadi.
        $isi = json_encode($merged, JSON_UNESCAPED_SLASHES);
        $sementara = "{$filePath}.tmp." . getmypid();
        if ($isi === false || @file_put_contents($sementara, $isi) !== strlen($isi) || !@rename($sementara, $filePath)) {
            @unlink($sementara);
            $this->warn("Data {$code} tidak bisa ditulis, yang lama dibiarkan.");
        }
    }

    /**
     * Rasio kuartalan pasar, sektor, dan sub-sektor (INDDATA) dari rasio tiap emitennya.
     *
     * @param array<string, array> $indStockMetrics kode => deret periods, per, pbv, eps, dst.
     */
    protected function rasioIndustri(array $issList, array $indStockMetrics, array $pythonSektorMap = []): array
    {
        $allPeriodsSet = [];
        foreach ($indStockMetrics as $code => $q) {
            if (!empty($q['periods'])) {
                foreach ($q['periods'] as $p) {
                    if (!isset($allPeriodsSet[$p])) $allPeriodsSet[$p] = 0;
                    $allPeriodsSet[$p]++;
                }
            }
        }
        $indPeriods = [];
        foreach ($allPeriodsSet as $p => $count) {
            if ($count >= 10) $indPeriods[] = $p;
        }
        sort($indPeriods);

        $rawInd = [];
        $rawMkt = ['pe' => [], 'pbv' => []];
        $metrics = ['pe', 'pbv', 'eps', 'der', 'bvps'];

        foreach ($issList as $iss) {
            $code = $iss['c'];
            $sec = ($iss['s'] ?? null) ?: 'General';
            $sub = ($iss['si'] ?? null) ?: $sec;
            $subCode = $iss['sic'] ?? null;
            $mc = isset($iss['mc']) && (float)$iss['mc'] > 0 ? (float)$iss['mc'] : null;
            $q = $indStockMetrics[$code] ?? null;

            if (!isset($rawInd[$sec])) $rawInd[$sec] = ['n' => $sec, 'lvl' => 1];
            if (!isset($rawInd[$sub])) $rawInd[$sub] = ['n' => $sub, 'lvl' => 2];
            if ($subCode && !isset($rawInd[$subCode])) $rawInd[$subCode] = ['n' => $sub, 'lvl' => 2];

            if (!empty($q) && !empty($q['periods'])) {
                foreach ($q['periods'] as $idx => $p) {
                    $peVal = isset($q['per'][$idx]) && (float)$q['per'][$idx] > 0 ? (float)$q['per'][$idx] : null;
                    $pbvVal = isset($q['pbv'][$idx]) && (float)$q['pbv'][$idx] > 0 ? (float)$q['pbv'][$idx] : null;
                    $niVal = isset($q['ni_ttm'][$idx]) ? (float)$q['ni_ttm'][$idx] : (isset($q['ni'][$idx]) ? (float)$q['ni'][$idx] : null);
                    $eqVal = isset($q['eq'][$idx]) ? (float)$q['eq'][$idx] : null;
                    $derVal = isset($q['der'][$idx]) ? (float)$q['der'][$idx] : null;
                    $bvVal = isset($q['bvps'][$idx]) ? (float)$q['bvps'][$idx] : null;
                    $epsVal = isset($q['eps'][$idx]) ? (float)$q['eps'][$idx] : null;

                    $revVal = isset($q['rev_ttm'][$idx]) && (float)$q['rev_ttm'][$idx] > 0 ? (float)$q['rev_ttm'][$idx] : null;
                    $pxVal = isset($q['px'][$idx]) && (float)$q['px'][$idx] > 0 ? (float)$q['px'][$idx] : null;
                    $shVal = isset($q['sh'][$idx]) && (float)$q['sh'][$idx] > 0 ? (float)$q['sh'][$idx] : null;
                    $psVal = ($pxVal && $shVal && $revVal && $revVal > 0) ? round(($pxVal * $shVal) / ($revVal * 1e9), 2) : null;

                    $stockMeta = [
                        'code' => $code,
                        'mc' => $mc,
                        'pe' => $peVal,
                        'pbv' => $pbvVal,
                        'ps' => $psVal,
                        'ni' => $niVal,
                        'eq' => $eqVal,
                        'der' => $derVal,
                        'bv' => $bvVal,
                        'eps' => $epsVal,
                    ];

                    $rawInd[$sec]['stocks'][$p][] = $stockMeta;
                    $rawInd[$sub]['stocks'][$p][] = $stockMeta;
                    if ($subCode) $rawInd[$subCode]['stocks'][$p][] = $stockMeta;

                    foreach ($metrics as $m) {
                        $v = $q[$m][$idx] ?? null;
                        if ($v !== null && $v !== 0 && $v !== '') {
                            $vNum = (float)$v;
                            $mKey = $m === 'bvps' ? 'bv' : $m;
                            $rawInd[$sec][$mKey][$p][] = $vNum;
                            $rawInd[$sub][$mKey][$p][] = $vNum;
                            if ($subCode) $rawInd[$subCode][$mKey][$p][] = $vNum;
                        }
                    }

                    if ($peVal !== null && $peVal > 0.5 && $peVal < 150) {
                        $rawMkt['pe'][$p][] = $stockMeta;
                    }
                    if ($pbvVal !== null && $pbvVal > 0.05 && $pbvVal < 30) {
                        $rawMkt['pbv'][$p][] = $stockMeta;
                    }
                    if ($psVal !== null && $psVal > 0.05 && $psVal < 30) {
                        $rawMkt['ps'][$p][] = $stockMeta;
                    }
                }
            }
        }

        $calcMedian = function ($arr, $minCount = 1) {
            if (empty($arr) || count($arr) < $minCount) return null;
            $vals = array_values(array_filter(array_map('floatval', $arr), fn($x) => is_finite($x) && $x > 0));
            if (empty($vals)) return null;
            sort($vals);
            $count = count($vals);
            $mid = (int) floor(($count - 1) / 2);
            return $count % 2 != 0 ? round($vals[$mid], 2) : round(($vals[$mid] + $vals[$mid + 1]) / 2, 2);
        };

        // Standard Institutional Method: Free Float / Market Cap Weighted Aggregate & Median Fallback
        $calcWeightedPe = function ($stockList) use ($calcMedian) {
            if (empty($stockList)) return null;
            $totalMc = 0.0;
            $totalProfit = 0.0;
            $hasProfit = false;
            foreach ($stockList as $stk) {
                $mc = $stk['mc'] ?? null;
                $eps = $stk['eps'] ?? null;
                $pe = $stk['pe'] ?? null;
                // P/E di bawah 0,5 berarti satuan labanya salah. Satu emiten besar seperti itu cukup untuk menyeret seluruh sub-sektornya (Coal Production 1,41).
                if ($mc && $mc > 0 && $pe && $pe > 0.5 && $pe <= 300) {
                    $profit = $mc / $pe;
                    $totalMc += $mc;
                    $totalProfit += $profit;
                    $hasProfit = true;
                }
            }
            if ($hasProfit && $totalProfit > 0) {
                return round($totalMc / $totalProfit, 2);
            }
            $pes = array_filter(array_column($stockList, 'pe'), fn($x) => $x !== null && $x >= 1.0 && $x <= 300.0);
            return $calcMedian($pes, 1);
        };

        // Standard Institutional Method: Free Float / Market Cap Weighted EPS (mencakup seluruh konstituen termasuk emiten rugi)
        $calcWeightedEps = function ($stockList) use ($calcMedian) {
            if (empty($stockList)) return null;
            $totalProfit = 0.0;
            $totalShares = 0.0;
            $valid = false;
            foreach ($stockList as $stk) {
                $eps = $stk['eps'] ?? null;
                $mc = $stk['mc'] ?? null;
                $pe = $stk['pe'] ?? null;
                if ($eps !== null && is_finite($eps)) {
                    // Estimasi shares dari MC / Close atau langsung hitung agregat
                    $denom = ($pe && $pe != 0 && $eps != 0) ? abs($pe * $eps) : 0;
                    $shares = ($mc && $mc > 0 && $denom > 0) ? ($mc / $denom) : ($mc ? $mc / 1000 : 1);
                    $totalProfit += ($eps * $shares);
                    $totalShares += $shares;
                    $valid = true;
                }
            }
            if ($valid && $totalShares > 0) {
                return round($totalProfit / $totalShares, 2);
            }
            return $calcMedian(array_column($stockList, 'eps'), 1);
        };

        $calcWeightedPbv = function ($stockList) use ($calcMedian) {
            if (empty($stockList)) return null;
            $pbvs = array_filter(array_column($stockList, 'pbv'), fn($x) => $x !== null && $x > 0.05 && $x < 30);
            return $calcMedian($pbvs, 1);
        };

        $calcWeightedPs = function ($stockList) use ($calcMedian) {
            if (empty($stockList)) return null;
            $pss = array_filter(array_column($stockList, 'ps'), fn($x) => $x !== null && $x > 0.05 && $x < 30);
            return $calcMedian($pss, 1);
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
            'market' => ['per' => [], 'pbv' => [], 'ps' => []]
        ];

        foreach ($indPeriods as $p) {
            $calcPe = $calcWeightedPe($rawMkt['pe'][$p] ?? []);
            $finalMarketPe = $officialIdxMarketPe[$p] ?? ($calcPe ? round($calcPe, 2) : 12.0);
            
            // [SINKRONISASI PYTHON] Override Market PE dari pe_sektor_harian.csv
            $monthKey = substr($p, 0, 7);
            if (isset($pythonSektorMap['pasar']['PASAR'])) {
                // Cari data tanggal terdekat di bulan ini, atau fallback ke tanggal terdekat sebelumnya
                $availDates = array_keys($pythonSektorMap['pasar']['PASAR']);
                sort($availDates);
                $foundPe = null;
                foreach ($availDates as $d) {
                    if ($d <= $p) $foundPe = $pythonSektorMap['pasar']['PASAR'][$d];
                }
                if ($foundPe !== null) $finalMarketPe = $foundPe;
            }

            $indDataObj['market']['per'][] = $finalMarketPe;
            $indDataObj['market']['pbv'][] = $calcWeightedPbv($rawMkt['pbv'][$p] ?? []);
            $indDataObj['market']['ps'][] = $calcWeightedPs($rawMkt['ps'][$p] ?? []);
        }

        foreach ($rawInd as $key => $data) {
            $processed = ['n' => $data['n'], 'lvl' => $data['lvl']];
            foreach ($indPeriods as $p) {
                $pStocks = $data['stocks'][$p] ?? [];
                
                $finalIndPe = $calcWeightedPe($pStocks);
                // [SINKRONISASI PYTHON] Override Sector & Sub-Industry PE dari pe_sektor_harian.csv
                $dict = $pythonSektorMap['sektor'][$key] 
                     ?? ($pythonSektorMap['subindustri'][$key] 
                     ?? ($pythonSektorMap['sektor'][ucwords(strtolower($key))] 
                     ?? ($pythonSektorMap['subindustri'][ucwords(strtolower($key))] ?? null)));
                if ($dict) {
                    $availDates = array_keys($dict);
                    sort($availDates);
                    $foundPe = null;
                    foreach ($availDates as $d) {
                        if ($d <= $p) $foundPe = $dict[$d];
                    }
                    if ($foundPe !== null) $finalIndPe = $foundPe;
                }

                $processed['pe'][] = $finalIndPe;
                $processed['pbv'][] = $calcWeightedPbv($pStocks);
                $processed['ps'][] = $calcWeightedPs($pStocks);
                $processed['eps'][] = $calcWeightedEps($pStocks);
                $processed['der'][] = $calcMedian($data['der'][$p] ?? [], 1);
                $processed['bv'][] = $calcMedian($data['bv'][$p] ?? [], 1);
            }
            $indDataObj['ind'][$key] = $processed;
            $indDataObj['ind'][strtoupper($key)] = $processed;
        }

        return $indDataObj;
    }

    /**
     * Build Core Dataset (ISS, INDDATA, IDXDATA) and write avenir-terminal-data.js.
     */
    protected function buildCoreDataset(
        array $issList,
        array $indStockMetrics,
        array $datePriceMap,
        array $dates,
        ?string $targetTicker,
        string $dataPath,
        string $extStorageDir,
        array $pythonEpsMap = [],
        array $pythonSektorMap = [],
        ?array $ihsgRiskData = null
    ): void {
        $rankList = $issList;
        usort($rankList, fn($a, $b) => ($b['mc'] ?? 0) <=> ($a['mc'] ?? 0));
        $rankMap = [];
        foreach ($rankList as $idx => $item) {
            $rankMap[$item['c']] = $idx + 1;
        }
        foreach ($issList as &$item) {
            $item['rk'] = $rankMap[$item['c']] ?? 1;
        }
        unset($item);

        $indDataObj = $this->rasioIndustri($issList, $indStockMetrics, $pythonSektorMap);

        // Sector Indexing
        $sectorMap = [
            'Energy' => 'A', 'Basic Materials' => 'B', 'Industrials' => 'C', 'Consumer Non-Cyclicals' => 'D',
            'Consumer Cyclicals' => 'E', 'Healthcare' => 'F', 'Financials' => 'G', 'Properties & Real Estate' => 'H',
            'Technology' => 'I', 'Infrastructures' => 'J', 'Infrastructure' => 'J',
            'Transportation & Logistic' => 'K', 'Transportation & Logistics' => 'K',
        ];

        $groupStocks = [];
        $groupNames = [];
        foreach ($issList as $iss) {
            $code = $iss['c'];
            $sec = $iss['s'] ?? 'General';
            $sub = $iss['si'] ?? $sec;
            $sKey = $sectorMap[$sec] ?? 'C';

            $mc = $iss['mc'] ?? null;
            $px = $iss['px'] ?? null;
            $sh = $iss['sh'] ?? (($mc !== null && $px !== null && $px > 0) ? ($mc / $px) : 1.0);
            if ($sh <= 0) $sh = 1.0;
            $eps = $iss['eps'] ?? null;
            $stockInfo = ['code' => $code, 'shares' => $sh, 'eps' => $eps];

            $groupStocks[$sKey][] = $stockInfo;
            $groupNames[$sKey] = $sec;
            $groupStocks[$sec][] = $stockInfo;
            $groupNames[$sec] = $sec;

            if ($sub && $sub !== $sec) {
                $groupStocks[$sub][] = $stockInfo;
                $groupNames[$sub] = $sub;
            }
        }

        $idxDataObj = [];
        if (!empty($ihsgRiskData['dates'])) {
            $idxDataObj['IHSG'] = [
                'n' => 'IHSG · Composite',
                'dates' => $ihsgRiskData['dates'],
                'open' => $ihsgRiskData['open'],
                'high' => $ihsgRiskData['high'],
                'low' => $ihsgRiskData['low'],
                'close' => $ihsgRiskData['close'],
                'vol' => $ihsgRiskData['vol'],
            ];
        }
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

        // [PE DAILY TERPISAH] P/E harian pasar/sektor/subindustri langsung dari pe_sektor_harian.csv,
        // disejajarkan dengan $dates (forward-fill).
        $peDaily = ['dates' => array_values($dates), 'pasar' => [], 'sektor' => [], 'subindustri' => []];
        foreach ($pythonSektorMap as $jenis => $groups) {
            if (!isset($peDaily[$jenis])) continue;
            foreach ($groups as $kelompok => $byDate) {
                $series = [];
                $last = null;
                foreach ($dates as $d) {
                    $k = substr((string)$d, 0, 10);
                    if (isset($byDate[$k])) {
                        $last = round((float)$byDate[$k], 2);
                    }
                    $series[] = $last;
                }
                $peDaily[$jenis][$kelompok] = $series;
            }
        }

        // [PBV DAILY TERPISAH] P/BV harian pasar & sektor dari generate_pbv_series.py (storage/app/pbv_output/)
        $pbvDaily = ['dates' => array_values($dates), 'pasar' => [], 'sektor' => []];
        $pbvMap = [];
        $pbvIhsgCsv = storage_path('app/pbv_output/pbv_ihsg_harian.csv');
        $pbvSektorCsv = storage_path('app/pbv_output/pbv_sektor_harian.csv');
        if (file_exists($pbvIhsgCsv) && ($h = fopen($pbvIhsgCsv, "r")) !== FALSE) {
            $hdr = fgetcsv($h, 2000, ",") ?: [];
            $iTgl = array_search('tanggal', $hdr);
            $iPbv = array_search('pbv_ihsg', $hdr);
            if ($iTgl !== false && $iPbv !== false) {
                while (($r = fgetcsv($h, 2000, ",")) !== FALSE) {
                    $tgl = $r[$iTgl] ?? null;
                    $val = isset($r[$iPbv]) && is_numeric($r[$iPbv]) ? (float)$r[$iPbv] : null;
                    if ($tgl && $val !== null) $pbvMap['pasar']['PASAR'][$tgl] = round($val, 2);
                }
            }
            fclose($h);
        }
        if (file_exists($pbvSektorCsv) && ($h = fopen($pbvSektorCsv, "r")) !== FALSE) {
            $hdr = fgetcsv($h, 2000, ",") ?: [];
            $iTgl = array_search('tanggal', $hdr);
            $iSek = array_search('sektor', $hdr);
            $iPbv = array_search('pbv_sektor', $hdr);
            if ($iTgl !== false && $iSek !== false && $iPbv !== false) {
                while (($r = fgetcsv($h, 2000, ",")) !== FALSE) {
                    $tgl = $r[$iTgl] ?? null;
                    $sek = $r[$iSek] ?? null;
                    $val = isset($r[$iPbv]) && is_numeric($r[$iPbv]) ? (float)$r[$iPbv] : null;
                    if ($tgl && $sek && $val !== null) $pbvMap['sektor'][$sek][$tgl] = round($val, 2);
                }
            }
            fclose($h);
        }
        foreach ($pbvMap as $jenis => $groups) {
            foreach ($groups as $kelompok => $byDate) {
                $series = [];
                $last = null;
                foreach ($dates as $d) {
                    $k = substr((string)$d, 0, 10);
                    if (isset($byDate[$k])) $last = round((float)$byDate[$k], 2);
                    $series[] = $last;
                }
                $pbvDaily[$jenis][$kelompok] = $series;
            }
        }

        // [PS DAILY TERPISAH] P/S harian pasar & sektor dari generate_ps_series.py (storage/app/ps_output/)
        $psDaily = ['dates' => array_values($dates), 'pasar' => [], 'sektor' => []];
        $psMap = [];
        $psIhsgCsv = storage_path('app/ps_output/ps_ihsg_harian.csv');
        $psSektorCsv = storage_path('app/ps_output/ps_sektor_harian.csv');
        if (file_exists($psIhsgCsv) && ($h = fopen($psIhsgCsv, "r")) !== FALSE) {
            $hdr = fgetcsv($h, 2000, ",") ?: [];
            $iTgl = array_search('tanggal', $hdr);
            $iPs = array_search('ps_ihsg', $hdr);
            if ($iTgl !== false && $iPs !== false) {
                while (($r = fgetcsv($h, 2000, ",")) !== FALSE) {
                    $tgl = $r[$iTgl] ?? null;
                    $val = isset($r[$iPs]) && is_numeric($r[$iPs]) ? (float)$r[$iPs] : null;
                    if ($tgl && $val !== null) $psMap['pasar']['PASAR'][$tgl] = round($val, 2);
                }
            }
            fclose($h);
        }
        if (file_exists($psSektorCsv) && ($h = fopen($psSektorCsv, "r")) !== FALSE) {
            $hdr = fgetcsv($h, 2000, ",") ?: [];
            $iTgl = array_search('tanggal', $hdr);
            $iSek = array_search('sektor', $hdr);
            $iPs = array_search('ps_sektor', $hdr);
            if ($iTgl !== false && $iSek !== false && $iPs !== false) {
                while (($r = fgetcsv($h, 2000, ",")) !== FALSE) {
                    $tgl = $r[$iTgl] ?? null;
                    $sek = $r[$iSek] ?? null;
                    $val = isset($r[$iPs]) && is_numeric($r[$iPs]) ? (float)$r[$iPs] : null;
                    if ($tgl && $sek && $val !== null) $psMap['sektor'][$sek][$tgl] = round($val, 2);
                }
            }
            fclose($h);
        }
        foreach ($psMap as $jenis => $groups) {
            foreach ($groups as $kelompok => $byDate) {
                $series = [];
                $last = null;
                foreach ($dates as $d) {
                    $k = substr((string)$d, 0, 10);
                    if (isset($byDate[$k])) $last = round((float)$byDate[$k], 2);
                    $series[] = $last;
                }
                $psDaily[$jenis][$kelompok] = $series;
            }
        }

        // Fallback / Kelengkapan Otomatis: Gunakan data Python jika ada, dan chain-link pergerakan harian dari stock_prices untuk tanggal terbaru setelah CSV
        $calcFfDailyPe = function (array $stocks, array $existingByDate = []) use ($dates, $datePriceMap) {
            $series = [];
            $last = null;
            $lastPhpPe = null;
            $hasCsv = !empty($existingByDate);
            foreach ($dates as $d) {
                $k = substr((string)$d, 0, 10);
                $totKap = 0.0;
                $totLaba = 0.0;
                foreach ($stocks as $st) {
                    $c = $st['code'];
                    $px = $datePriceMap[$c][$d] ?? null;
                    $eps = $st['eps'] ?? null;
                    $sh = $st['shares'] ?? 0;
                    if ($px !== null && $px > 0 && $sh > 0 && $eps !== null && $eps > 0) {
                        $totKap += ($px * $sh);
                        $totLaba += ($eps * $sh);
                    }
                }
                $phpPe = ($totLaba > 0) ? ($totKap / $totLaba) : null;
                if ($phpPe !== null && ($phpPe <= 0 || $phpPe > 300)) {
                    $phpPe = null;
                }

                if (isset($existingByDate[$k])) {
                    $last = round((float)$existingByDate[$k], 2);
                    if ($phpPe !== null) {
                        $lastPhpPe = $phpPe;
                    }
                    $series[] = $last;
                    continue;
                }

                if ($phpPe !== null) {
                    if ($hasCsv && $last !== null && $lastPhpPe !== null && $lastPhpPe > 0) {
                        $last = round($last * ($phpPe / $lastPhpPe), 2);
                    } elseif (!$hasCsv) {
                        $last = round($phpPe, 2);
                    }
                    $lastPhpPe = $phpPe;
                }
                $series[] = $last;
            }
            return $series;
        };

        $allStocksForMarket = [];
        foreach ($issList as $iss) {
            $sh = $iss['sh'] ?? (($iss['mc'] && $iss['px']) ? ($iss['mc'] / $iss['px']) : 1.0);
            $allStocksForMarket[] = ['code' => $iss['c'], 'shares' => $sh, 'eps' => $iss['eps'] ?? null];
        }
        $peDaily['pasar']['PASAR'] = $calcFfDailyPe($allStocksForMarket, $pythonSektorMap['pasar']['PASAR'] ?? []);

        foreach ($groupStocks as $gKey => $stocks) {
            $isSector = isset($sectorMap[$gKey]) || in_array($gKey, array_values($sectorMap)) || in_array($gKey, array_keys($sectorMap));
            $jenisKey = $isSector ? 'sektor' : 'subindustri';
            $peDaily[$jenisKey][$gKey] = $calcFfDailyPe($stocks, $pythonSektorMap[$jenisKey][$gKey] ?? []);
        }

        $corePayload = [
            'iss' => $issList,
            'PE_DAILY' => $peDaily,
            'PBV_DAILY' => $pbvDaily,
            'PS_DAILY' => $psDaily,
            'DATES' => $dates,
            'INDDATA' => $indDataObj,
            'IDXDATA' => $idxDataObj,
            'PYTHON_EPS' => $pythonEpsMap,
            'updated_at' => date('Y-m-d H:i:s'),
        ];

        if (!empty($targetTicker) && file_exists($dataPath)) {
            $existingJs = @file_get_contents($dataPath);
            $jsonStr = trim(preg_replace('/^window\.__TERMINAL_DB\s*=\s*/', '', rtrim((string)$existingJs, ";\n\r ")));
            $existingDb = json_decode($jsonStr, true);
            // Proteksi krusial: jangan pernah overwrite seluruh file dengan single-ticker jika file existing gagal di-decode atau < 100 emiten
            if (is_array($existingDb) && isset($existingDb['iss']) && count($existingDb['iss']) >= 100) {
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
                    if (!$found) $existingDb['iss'][] = $newIss;
                }
                // Pastikan PYTHON_EPS disuntikkan bahkan saat update single ticker
                if (!empty($pythonEpsMap)) {
                    $existingDb['PYTHON_EPS'] = array_merge($existingDb['PYTHON_EPS'] ?? [], $pythonEpsMap);
                }
                if (!empty($peDaily)) {
                    $existingDb['PE_DAILY'] = $peDaily;
                }
                if (!empty($pbvDaily['pasar']) || !empty($pbvDaily['sektor'])) {
                    $existingDb['PBV_DAILY'] = $pbvDaily;
                }
                if (!empty($psDaily['pasar']) || !empty($psDaily['sektor'])) {
                    $existingDb['PS_DAILY'] = $psDaily;
                }
                $existingDb['updated_at'] = date('Y-m-d H:i:s');
                $coreJsContent = "window.__TERMINAL_DB = " . json_encode($existingDb, JSON_UNESCAPED_SLASHES) . ";\n";
                
                // Tulis secara atomic via temporary file + rename agar aman dari race condition multi-queue
                $tempPath = $dataPath . '.tmp.' . uniqid((string)getmypid(), true);
                if (@file_put_contents($tempPath, $coreJsContent, LOCK_EX) !== false) {
                    @rename($tempPath, $dataPath);
                } else {
                    @file_put_contents($dataPath, $coreJsContent, LOCK_EX);
                }
            } else {
                $this->warn("PERINGATAN: File {$dataPath} tidak terbaca atau jumlah emiten < 100 saat update single ticker [{$targetTicker}]. Penulisan core dibatalkan demi menjaga keutuhan seluruh emiten.");
            }
        } elseif (empty($targetTicker)) {
            $coreJsContent = "window.__TERMINAL_DB = " . json_encode($corePayload, JSON_UNESCAPED_SLASHES) . ";\n";
            // Tulis secara atomic via temporary file + rename
            $tempPath = $dataPath . '.tmp.' . uniqid((string)getmypid(), true);
            if (@file_put_contents($tempPath, $coreJsContent, LOCK_EX) !== false) {
                @rename($tempPath, $dataPath);
            } else {
                @file_put_contents($dataPath, $coreJsContent, LOCK_EX);
            }
        }
    }

    /**
     * Universal Category Normalization untuk rev_segments sebelum agregasi TTM:
     * case-insensitive, trim, hapus tanda kurung kosong/tanda baca berlebih,
     * normalisasi jamak/sinonim umum, dan gabungkan duplikat per kuartal.
     */
    private function normalizeRevSegmentsForBuild(array $rawSegs, float $pendapatan = 0): array
    {
        $parentRe = '/^(tipe pendapatan|type of revenue|jumlah pendapatan|total revenue|total|jumlah|subtotal|penjualan dan pendapatan usaha|sales and revenue)$/i';
        $subRe = '/^(pendapatan dari produk|pendapatan dari jasa|pendapatan produk|pendapatan jasa|revenue from products|revenue from services|total produk|total jasa|jumlah produk|jumlah jasa)$/i';
        $semantic = [
            'ethanol' => 'etanol',
            'carbon dioxide' => 'karbon dioksida',
            'fertilizer' => 'pupuk',
            'fertilizers' => 'pupuk',
            'others' => 'lainnya',
            'other' => 'lainnya',
            'lain lain' => 'lainnya',
            'lain-lain' => 'lainnya',
            'coal' => 'batubara',
            'coal sales' => 'penjualan batubara',
            'logistics' => 'logistik',
            'gold' => 'emas',
            'nickel ore' => 'bijih nikel',
            'ferronickel' => 'feronikel',
        ];
        $displayMap = [
            'etanol' => 'Etanol',
            'karbon dioksida' => 'Karbon dioksida',
            'pupuk' => 'Pupuk',
            'lainnya' => 'Lainnya',
            'batubara' => 'Batubara',
            'penjualan batubara' => 'Penjualan batubara',
            'logistik' => 'Logistik',
            'emas' => 'Emas',
            'bijih nikel' => 'Bijih nikel',
            'feronikel' => 'Feronikel',
        ];

        $hasLeaf = false;
        foreach ($rawSegs as $s) {
            $nm = trim((string)($s['name'] ?? $s['label'] ?? ''));
            $val = (float)($s['value'] ?? $s['val'] ?? 0);
            if ($nm !== '' && $val > 0 && !preg_match($parentRe, $nm) && !preg_match($subRe, $nm)) {
                $hasLeaf = true;
                break;
            }
        }

        // "Pendapatan jasa" bisa induk dari baris lain, bisa juga jenis tersendiri. Kalau semua barisnya dijumlahkan sama dengan pendapatan, tidak ada yang induk.
        if ($hasLeaf && $pendapatan > 0) {
            $jumlah = 0.0;
            foreach ($rawSegs as $s) {
                $val = (float)($s['value'] ?? $s['val'] ?? 0);
                $jumlah += $val > 0 && !preg_match($parentRe, trim((string)($s['name'] ?? $s['label'] ?? ''))) ? $val : 0;
            }
            $hasLeaf = abs($jumlah / $pendapatan - 1) > 0.01;
        }

        $grouped = [];
        foreach ($rawSegs as $s) {
            $rawName = trim((string)($s['name'] ?? $s['label'] ?? ''));
            $val = (float)($s['value'] ?? $s['val'] ?? 0);
            if ($rawName === '' || $val <= 0) {
                continue;
            }
            if (preg_match($parentRe, $rawName)) {
                continue;
            }
            if ($hasLeaf && preg_match($subRe, $rawName)) {
                continue;
            }

            // Bersihkan tanda kurung kosong "()" / "[]", spasi ganda, & tanda baca tepi
            $cleanLabel = preg_replace('/\(\s*\)|\[\s*\]/u', ' ', $rawName);
            $cleanLabel = preg_replace('/\s+/u', ' ', trim((string)$cleanLabel, " \t\n\r\0\x0B.,;:-"));
            if ($cleanLabel === '') {
                continue;
            }

            $key = mb_strtolower($cleanLabel, 'UTF-8');
            $key = preg_replace('/\bservices\b/u', 'service', $key);
            $key = preg_replace('/\bproducts\b/u', 'product', $key);
            $key = preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $key);
            $key = preg_replace('/\s+/u', ' ', trim((string)$key));
            if (isset($semantic[$key])) {
                $key = $semantic[$key];
            }

            $pretty = $displayMap[$key] ?? $cleanLabel;
            if (!isset($grouped[$key])) {
                $grouped[$key] = ['name' => $pretty, 'value' => 0.0];
            } else {
                // Pilih label dengan kapitalisasi yang lebih baik jika ada
                if (preg_match('/[A-Z]/', $pretty) && !preg_match('/^[a-z\s]+$/', $pretty)) {
                    $grouped[$key]['name'] = $pretty;
                }
            }
            $grouped[$key]['value'] += $val;
        }

        return array_values($grouped);
    }
}

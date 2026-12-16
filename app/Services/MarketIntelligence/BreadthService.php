<?php

namespace App\Services\MarketIntelligence;

use App\Models\MarketSnapshot;

/**
 * BreadthService: Runs market_breadth.py and sector_rotation.py
 * against uploaded Ringkasan Saham file. Stores results in market_snapshots.
 */
class BreadthService
{
    public function __construct(private PythonBridge $bridge) {}

    /**
     * Calculate and store Market Breadth + Sector Rotation scores
     * from a Ringkasan Saham Excel file.
     *
     * @param string $date       Trading date (Y-m-d)
     * @param string $excelPath  Absolute path to Ringkasan Saham .xlsx
     * @param string $masterPath Absolute path to Financial Data masterlist .xlsx
     */
    public function calculateAndStore(string $date, string $excelPath, string $masterPath = '', string $indexFullPath = ''): array
    {
        $tempDir = $this->bridge->getTempDir();
        $results = [];

        // ---- 1. Market Breadth ----------------------------------------
        $mbOutDir  = $tempDir . "/mb_{$date}";
        @mkdir($mbOutDir, 0755, true);
        $mbJson = $mbOutDir . '/latest_market_breadth_score.json';

        $mbPayload = $this->bridge->run('market_breadth.py', [
            '--input'      => $excelPath,
            '--output-dir' => $mbOutDir,
        ], $mbJson);

        if ($mbPayload) {
            $score = (int) ($mbPayload['market_breadth_score'] ?? 0);
            MarketSnapshot::updateOrCreate(
                ['date' => $date, 'symbol_or_metric' => 'BREADTH_SCORE'],
                ['value' => $score, 'source' => 'ringkasan_saham']
            );
            MarketSnapshot::updateOrCreate(
                ['date' => $date, 'symbol_or_metric' => 'MB_SCORE'],
                ['value' => $score, 'source' => 'ringkasan_saham']
            );
            // Sub-scores for transparency
            foreach (['ad_score','strong_movers_score','mcap_breadth_score','value_breadth_score','active_participation_score'] as $k) {
                if (isset($mbPayload[$k])) {
                    MarketSnapshot::updateOrCreate(
                        ['date' => $date, 'symbol_or_metric' => 'MB_' . strtoupper($k)],
                        ['value' => $mbPayload[$k], 'source' => 'ringkasan_saham']
                    );
                }
            }
            // Advancers / Decliners / Stable from detailed breadth
            if (isset($mbPayload['advancers'])) {
                MarketSnapshot::updateOrCreate(
                    ['date' => $date, 'symbol_or_metric' => 'ADVANCERS'],
                    ['value' => $mbPayload['advancers'], 'source' => 'ringkasan_saham']
                );
            }
            if (isset($mbPayload['decliners'])) {
                MarketSnapshot::updateOrCreate(
                    ['date' => $date, 'symbol_or_metric' => 'DECLINERS'],
                    ['value' => $mbPayload['decliners'], 'source' => 'ringkasan_saham']
                );
            }
            if (isset($mbPayload['stable'])) {
                MarketSnapshot::updateOrCreate(
                    ['date' => $date, 'symbol_or_metric' => 'STABLE'],
                    ['value' => $mbPayload['stable'], 'source' => 'ringkasan_saham']
                );
            }
            
            // Extract Top Movers from market_breadth_stock_detail.csv
            $mbCsvPath = $mbOutDir . '/market_breadth_stock_detail.csv';
            if (file_exists($mbCsvPath)) {
                $stocks         = [];
                $priceUpserts   = [];
                $flowUpserts    = [];

                if (($handle = fopen($mbCsvPath, 'r')) !== false) {
                    $header = fgetcsv($handle);
                    while (($row = fgetcsv($handle)) !== false) {
                        $data = array_combine($header, $row);
                        if (isset($data['symbol']) && isset($data['return_pct'])) {
                            $pct      = (float)$data['return_pct'] * 100;
                            $fBuy     = (float)($data['foreign_buy']  ?? 0);
                            $fSell    = (float)($data['foreign_sell'] ?? 0);
                            $fNet     = isset($data['foreign_net']) && $data['foreign_net'] !== ''
                                        ? (float)$data['foreign_net']
                                        : ($fBuy - $fSell);

                            $closeVal = (float)($data['close']    ?? 0);
                            $prevVal  = (float)($data['previous'] ?? 0);
                            $rawOpen  = isset($data['open']) && (float)$data['open'] > 0 ? (float)$data['open'] : (isset($data['open_price']) && (float)$data['open_price'] > 0 ? (float)$data['open_price'] : 0);
                            $openVal  = $rawOpen > 0 ? $rawOpen : ($prevVal > 0 ? $prevVal : $closeVal);
                            $rawHigh  = isset($data['high']) && (float)$data['high'] > 0 ? (float)$data['high'] : 0;
                            $highVal  = $rawHigh > 0 ? max($rawHigh, $openVal, $closeVal) : max($openVal, $closeVal);
                            $rawLow   = isset($data['low']) && (float)$data['low'] > 0 ? (float)$data['low'] : 0;
                            $lowVal   = $rawLow > 0 ? min($rawLow, $openVal, $closeVal) : min($openVal, $closeVal);

                            // Add to bulk upserts for stock_prices (now including open, high, low, foreign columns)
                            $priceUpserts[] = [
                                'kode'         => $data['symbol'],
                                'date'         => $date,
                                'open'         => $openVal,
                                'high'         => $highVal,
                                'low'          => $lowVal,
                                'close'        => $closeVal,
                                'last_price'   => $prevVal,
                                'volume'       => (int)($data['volume']     ?? 0),
                                'value'        => (float)($data['trading_value'] ?? 0),
                                'frequency'    => (int)($data['frequency']  ?? 0),
                                'listed_shares'=> isset($data['listed_shares']) ? (int)$data['listed_shares'] : null,
                                'foreign_buy'  => $fBuy  > 0 ? (int)$fBuy  : null,
                                'foreign_sell' => $fSell > 0 ? (int)$fSell : null,
                                'foreign_net'  => ($fBuy > 0 || $fSell > 0) ? (int)$fNet : null,
                                'source'       => 'ringkasan_saham',
                                'price_type'   => 'close',
                            ];

                            // Add to foreign_flow_daily if we have real flow data
                            if ($fBuy > 0 || $fSell > 0) {
                                $flowUpserts[] = [
                                    'date'         => $date,
                                    'kode'         => $data['symbol'],
                                    'foreign_buy'  => $fBuy,
                                    'foreign_sell' => $fSell,
                                    'source'       => 'ringkasan_saham',
                                ];
                            }

                            // Ensure realistic constraints for valid movers
                            if ($pct > -100 && $pct < 500) {
                                $stocks[] = [
                                    'symbol'        => $data['symbol'],
                                    'price_pct'     => round($pct, 2),
                                    'last_close'    => (float)($data['close'] ?? 0),
                                    'change_abs'    => (float)($data['close'] ?? 0) - (float)($data['previous'] ?? 0),
                                    'flow_confirmed'=> true,
                                    'trading_value' => (float)($data['trading_value'] ?? 0),
                                    'volume'        => (float)($data['volume']        ?? 0),
                                    'frequency'     => (float)($data['frequency']     ?? 0),
                                    'foreign_net'   => $fNet,
                                    'foreign_buy'   => $fBuy,
                                    'foreign_sell'  => $fSell,
                                ];
                            }
                        }
                    }
                    fclose($handle);
                }

                // Bulk upsert to stock_prices
                if (!empty($priceUpserts)) {
                    \App\Models\StockPrice::upsert(
                        $priceUpserts,
                        ['kode', 'date'],
                        ['open', 'high', 'low', 'close', 'last_price', 'volume', 'value', 'frequency', 'listed_shares',
                         'foreign_buy', 'foreign_sell', 'foreign_net', 'source', 'price_type']
                    );
                }

                // Bulk upsert to foreign_flow_daily
                if (!empty($flowUpserts)) {
                    \App\Models\ForeignFlowDaily::upsert(
                        $flowUpserts,
                        ['date', 'kode'],
                        ['foreign_buy', 'foreign_sell', 'source']
                    );
                }
                
                usort($stocks, fn($a, $b) => $b['price_pct'] <=> $a['price_pct']);
                $gainers = array_filter($stocks, fn($s) => $s['price_pct'] > 0);
                $gainers = array_slice($gainers, 0, 20);
                
                usort($stocks, fn($a, $b) => $a['price_pct'] <=> $b['price_pct']);
                $losers = array_filter($stocks, fn($s) => $s['price_pct'] < 0);
                $losers = array_slice($losers, 0, 20);

                usort($stocks, fn($a, $b) => $b['volume'] <=> $a['volume']);
                $volumes = array_slice($stocks, 0, 20);

                usort($stocks, fn($a, $b) => $b['trading_value'] <=> $a['trading_value']);
                $values = array_slice($stocks, 0, 20);

                usort($stocks, fn($a, $b) => $b['frequency'] <=> $a['frequency']);
                $frequencies = array_slice($stocks, 0, 20);

                usort($stocks, fn($a, $b) => (($b['foreign_net'] ?? 0) * ($b['last_close'] ?? $b['close'] ?? 0)) <=> (($a['foreign_net'] ?? 0) * ($a['last_close'] ?? $a['close'] ?? 0)));
                $netBuy = array_filter($stocks, fn($s) => ($s['foreign_net'] ?? 0) > 0);
                $netBuy = array_slice($netBuy, 0, 20);
                $netBuy = array_map(function($s) {
                    $s['foreign_net'] = ($s['foreign_net'] ?? 0) * ($s['last_close'] ?? $s['close'] ?? 0);
                    return $s;
                }, $netBuy);

                usort($stocks, fn($a, $b) => (($a['foreign_net'] ?? 0) * ($a['last_close'] ?? $a['close'] ?? 0)) <=> (($b['foreign_net'] ?? 0) * ($b['last_close'] ?? $b['close'] ?? 0)));
                $netSell = array_filter($stocks, fn($s) => ($s['foreign_net'] ?? 0) < 0);
                $netSell = array_slice($netSell, 0, 20);
                $netSell = array_map(function($s) {
                    $s['foreign_net'] = ($s['foreign_net'] ?? 0) * ($s['last_close'] ?? $s['close'] ?? 0);
                    return $s;
                }, $netSell);
                
                $topMoversPayload = [
                    'gainers'     => array_values($gainers),
                    'losers'      => array_values($losers),
                    'volumes'     => array_values($volumes),
                    'values'      => array_values($values),
                    'frequencies' => array_values($frequencies),
                    'net_buy'     => array_values($netBuy),
                    'net_sell'    => array_values($netSell),
                    'date'        => $date,
                    'universe'    => count($stocks),
                ];
                
                MarketSnapshot::updateOrCreate(
                    ['date' => $date, 'symbol_or_metric' => 'TOP_MOVERS'],
                    ['value' => 0, 'sparkline_json' => $topMoversPayload, 'source' => 'ringkasan_saham']
                );

                \Illuminate\Support\Facades\Log::info("[BreadthService] TOP_MOVERS saved for {$date}: "
                    . count($netBuy) . " net_buy, " . count($netSell) . " net_sell, "
                    . count($gainers) . " gainers, " . count($losers) . " losers");
            }

            $results['market_breadth'] = $mbPayload;
        }

        // ---- 2. Sector Rotation (uses pre-built sector_master.csv) ---------
        $sectorMasterCsv = storage_path('app/sector_master.csv');
        if (file_exists($sectorMasterCsv)) {
            $srOutDir = $tempDir . "/sr_{$date}";
            @mkdir($srOutDir, 0755, true);
            $srJson = $srOutDir . '/latest_sector_rotation_score.json';
            $srPayload = $this->bridge->run('sector_rotation.py', [
                '--stocks'        => $excelPath,
                '--sector-master' => $sectorMasterCsv,
                '--output-dir'    => $srOutDir,
            ], $srJson);

            if ($srPayload) {
                $score = (int) ($srPayload['sector_rotation_score'] ?? 0);
                MarketSnapshot::updateOrCreate(
                    ['date' => $date, 'symbol_or_metric' => 'SR_SCORE'],
                    ['value' => $score, 'source' => 'ringkasan_saham']
                );
                $results['sector_rotation'] = $srPayload;
            }
        }

        // ---- 3. Extract/Calculate IHSG, LQ45, IDX30 & % > 200DMA ----------
        $this->syncIhsgSnapshot($date, $indexFullPath);
        $this->syncAbove200DmaSnapshot($date);

        return $results;
    }

    /**
     * Extract IHSG (COMPOSITE), LQ45, and IDX30 index data from uploaded index_summary file
     */
    private function syncIhsgSnapshot(string $date, string $indexFullPath = ''): void
    {
        $close = null;
        $prev  = null;
        $changeAbs = null;
        $changePct = null;
        $extraIndices = [];

        if ($indexFullPath && file_exists($indexFullPath)) {
            try {
                $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($indexFullPath);
                $sheet = $spreadsheet->getActiveSheet();
                $highestRow = min(100, $sheet->getHighestRow());
                for ($r = 1; $r <= $highestRow; $r++) {
                    $code = strtoupper(trim((string)$sheet->getCell("B{$r}")->getValue()));
                    if ($code === 'COMPOSITE' || $code === 'IHSG') {
                        $prev  = (float)$sheet->getCell("E{$r}")->getValue();
                        $close = (float)$sheet->getCell("K{$r}")->getValue();
                        if ($close <= 0) {
                            $close = (float)$sheet->getCell("G{$r}")->getValue();
                        }
                        if ($close <= 0) {
                            $close = (float)$sheet->getCell("D{$r}")->getValue();
                        }
                        $changeAbs = (float)$sheet->getCell("H{$r}")->getValue();
                    } elseif (in_array($code, ['LQ45', 'IDX30'], true)) {
                        $idxPrev  = (float)$sheet->getCell("E{$r}")->getValue();
                        $idxClose = (float)$sheet->getCell("K{$r}")->getValue();
                        if ($idxClose <= 0) {
                            $idxClose = (float)$sheet->getCell("G{$r}")->getValue();
                        }
                        if ($idxClose <= 0) {
                            $idxClose = (float)$sheet->getCell("D{$r}")->getValue();
                        }
                        $idxChgAbs = (float)$sheet->getCell("H{$r}")->getValue();
                        if ($idxClose > 0) {
                            $extraIndices[$code] = [
                                'prev' => $idxPrev,
                                'close' => $idxClose,
                                'change_abs' => $idxChgAbs,
                            ];
                        }
                    }
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning("[BreadthService] Could not parse index_summary: " . $e->getMessage());
            }
        }

        foreach ($extraIndices as $sym => $idxData) {
            $prevSnap = MarketSnapshot::where('symbol_or_metric', $sym)
                ->whereDate('date', '<', $date)
                ->orderBy('date', 'desc')
                ->first();
            $idxClose = $idxData['close'];
            $idxPrev  = $idxData['prev'];
            $idxAbs   = $idxData['change_abs'];
            $idxPct   = 0.0;
            if ($idxPrev > 0) {
                $idxAbs = $idxClose - $idxPrev;
                $idxPct = ($idxAbs / $idxPrev) * 100;
            } elseif ($prevSnap && $prevSnap->value > 0) {
                $idxAbs = $idxClose - (float)$prevSnap->value;
                $idxPct = ($idxAbs / (float)$prevSnap->value) * 100;
            }

            $idxSpark = ($prevSnap && is_array($prevSnap->sparkline_json)) ? $prevSnap->sparkline_json : [];
            $idxSpark[] = (float)$idxClose;
            if (count($idxSpark) > 60) {
                $idxSpark = array_slice($idxSpark, -60);
            }

            MarketSnapshot::updateOrCreate(
                ['date' => $date, 'symbol_or_metric' => $sym],
                [
                    'value'          => $idxClose,
                    'change_abs'     => $idxAbs,
                    'change_pct'     => $idxPct,
                    'sparkline_json' => $idxSpark,
                    'source'         => 'ringkasan_saham',
                ]
            );
        }

        $prevIhsg = MarketSnapshot::where('symbol_or_metric', 'IHSG')
            ->whereDate('date', '<', $date)
            ->orderBy('date', 'desc')
            ->first();

        if ($close === null || $close <= 0) {
            $existingSnap = MarketSnapshot::where('symbol_or_metric', 'IHSG')->whereDate('date', $date)->first();
            if ($existingSnap && $existingSnap->value > 0) {
                $close = (float)$existingSnap->value;
                $changeAbs = (float)$existingSnap->change_abs;
                $changePct = (float)$existingSnap->change_pct;
            } elseif ($prevIhsg && $prevIhsg->value > 0) {
                $avgRet = \App\Models\SectorBiasDaily::whereDate('date', $date)->avg('return_1d') ?? 0;
                $close = round((float)$prevIhsg->value * (1 + ((float)$avgRet / 100)), 2);
                $changeAbs = round($close - (float)$prevIhsg->value, 2);
                $changePct = round((float)$avgRet, 4);
            }
        } else {
            if ($prev > 0) {
                $changeAbs = $close - $prev;
                $changePct = ($changeAbs / $prev) * 100;
            } elseif ($prevIhsg && $prevIhsg->value > 0) {
                $changeAbs = $close - (float)$prevIhsg->value;
                $changePct = ($changeAbs / (float)$prevIhsg->value) * 100;
            }
        }

        if ($close > 0) {
            $sparkline = [];
            if ($prevIhsg && is_array($prevIhsg->sparkline_json)) {
                $sparkline = $prevIhsg->sparkline_json;
            }
            $sparkline[] = (float)$close;
            if (count($sparkline) > 60) {
                $sparkline = array_slice($sparkline, -60);
            }

            MarketSnapshot::updateOrCreate(
                ['date' => $date, 'symbol_or_metric' => 'IHSG'],
                [
                    'value'          => $close,
                    'change_abs'     => $changeAbs ?? 0,
                    'change_pct'     => $changePct ?? 0,
                    'sparkline_json' => $sparkline,
                    'source'         => 'ringkasan_saham'
                ]
            );
        }
    }

    /**
     * Calculate % of stocks closing above their 200DMA from stock_prices and store ABOVE_200DMA snapshot.
     */
    private function syncAbove200DmaSnapshot(string $date): void
    {
        try {
            $dates = \Illuminate\Support\Facades\DB::table('stock_prices')
                ->whereDate('date', '<=', $date)
                ->selectRaw('DISTINCT DATE(date) as d')
                ->orderBy('d', 'desc')
                ->limit(200)
                ->pluck('d');

            if ($dates->count() < 20) {
                return;
            }

            $minDate = $dates->last();
            $todayCloses = \Illuminate\Support\Facades\DB::table('stock_prices')
                ->whereDate('date', $date)
                ->where('close', '>', 0)
                ->pluck('close', 'kode');

            if ($todayCloses->isEmpty()) {
                return;
            }

            $smaRows = \Illuminate\Support\Facades\DB::table('stock_prices')
                ->whereDate('date', '>=', $minDate)
                ->whereDate('date', '<=', $date)
                ->where('close', '>', 0)
                ->groupBy('kode')
                ->selectRaw('kode, AVG(close) as sma200, COUNT(*) as cnt')
                ->get();

            $total = 0;
            $above = 0;
            foreach ($smaRows as $row) {
                if ((int)$row->cnt < 20 || !isset($todayCloses[$row->kode])) {
                    continue;
                }
                $total++;
                if ((float)$todayCloses[$row->kode] > (float)$row->sma200) {
                    $above++;
                }
            }

            if ($total > 0) {
                $pct = (int) round(($above / $total) * 100);
                MarketSnapshot::updateOrCreate(
                    ['date' => $date, 'symbol_or_metric' => 'ABOVE_200DMA'],
                    ['value' => $pct, 'source' => 'ringkasan_saham']
                );
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning("[BreadthService] Could not compute ABOVE_200DMA: " . $e->getMessage());
        }
    }
}

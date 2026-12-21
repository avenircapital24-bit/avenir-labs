<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DeskBrief;
use Illuminate\Http\Request;
use Inertia\Inertia;

class DeskBriefController extends Controller
{
    public function index()
    {
        $deskBriefs = DeskBrief::with(['analyst', 'marketStance'])->orderBy('date', 'desc')
            ->orderBy('id', 'desc')
            ->paginate(10);
            
        return Inertia::render('Admin/DeskBrief/Index', [
            'deskBriefs' => $deskBriefs
        ]);
    }

    public function edit($id)
    {
        $deskBrief = DeskBrief::with('marketStance')->findOrFail($id);
        
        return Inertia::render('Admin/DeskBrief/Edit', [
            'deskBrief' => $deskBrief
        ]);
    }

    public function update(Request $request, $id)
    {
        $request->validate([
            'title' => 'nullable|string|max:255',
            'market_read' => 'nullable|string',
            'so_what' => 'nullable|string',
            'what_to_do' => 'nullable|string',
            'momentum_score' => 'nullable|numeric|min:0|max:100',
            'breadth_score' => 'nullable|numeric|min:0|max:100',
            'foreign_score' => 'nullable|numeric|min:0|max:100',
            'sector_score' => 'nullable|numeric|min:0|max:100',
            'rupiah_score' => 'nullable|numeric|min:0|max:100',
            'flow_momentum_v2_score' => 'nullable|numeric|min:0|max:100',
            'flow_exhaustion_score' => 'nullable|numeric|min:0|max:100',
            'reversal_probability' => 'nullable|numeric|min:0|max:100',
            'market_stress_composite' => 'nullable|numeric|min:0|max:100',
            'macro_stress' => 'nullable|numeric|min:0|max:100',
            'flow_internal_stress' => 'nullable|numeric|min:0|max:100',
        ]);

        $deskBrief = DeskBrief::findOrFail($id);
        $soWhat = $request->so_what;

        if ($deskBrief->market_stance_id && $request->has('momentum_score')) {
            $stance = \App\Models\MarketStanceDaily::find($deskBrief->market_stance_id);
            if ($stance) {
                $stance->momentum_score = $request->momentum_score;
                $stance->breadth_score = $request->breadth_score;
                $stance->foreign_score = $request->foreign_score;
                $stance->sector_score = $request->sector_score;
                $stance->rupiah_score = $request->rupiah_score;

                if ($request->has('flow_momentum_v2_score')) $stance->flow_momentum_v2_score = $request->flow_momentum_v2_score;
                if ($request->has('flow_exhaustion_score')) $stance->flow_exhaustion_score = $request->flow_exhaustion_score;
                if ($request->has('reversal_probability')) $stance->reversal_probability = $request->reversal_probability;
                if ($request->has('market_stress_composite')) $stance->market_stress_composite = $request->market_stress_composite;
                if ($request->has('macro_stress')) $stance->macro_stress = $request->macro_stress;
                if ($request->has('flow_internal_stress')) $stance->flow_internal_stress = $request->flow_internal_stress;
                
                // Recalculate Total Score
                $totalScore = ($request->momentum_score * 0.3) +
                              ($request->breadth_score * 0.25) +
                              ($request->foreign_score * 0.2) +
                              ($request->sector_score * 0.15) +
                              ($request->rupiah_score * 0.1);
                              
                $newScore = (int) round($totalScore);
                $stance->score = $newScore;

                if ($newScore >= 75) $label = 'Risk-On Accumulation';
                elseif ($newScore >= 65) $label = 'Constructive Rotation';
                elseif ($newScore >= 55) $label = 'Neutral Rotation';
                elseif ($newScore >= 45) $label = 'Defensive Neutral';
                elseif ($newScore >= 35) $label = 'Risk-Off';
                else $label = 'Stress / Risk-Off Pressure';

                $stance->label = $label;
                $stance->save();

                // Auto-replace any hardcoded score in so_what text (e.g., "Regime score 63/100" -> "Regime score 60/100")
                if ($soWhat) {
                    $soWhat = preg_replace('/Regime score \d+\/100/i', "Regime score {$newScore}/100", $soWhat);
                    $soWhat = preg_replace('/Skor \d+\/100/i', "Skor {$newScore}/100", $soWhat);
                    $soWhat = preg_replace('/score \d+\/100/i', "score {$newScore}/100", $soWhat);
                }
            }
        }

        $deskBrief->update([
            'title' => $request->title,
            'market_read' => $request->market_read,
            'so_what' => $soWhat,
            'what_to_do' => $request->what_to_do,
        ]);

        return redirect()->route('admin.desk-brief.index')->with('success', 'Desk Brief updated successfully.');
    }

    public function destroy($id)
    {
        $deskBrief = DeskBrief::findOrFail($id);
        
        if ($deskBrief->market_stance_id) {
            \App\Models\MarketStanceDaily::where('id', $deskBrief->market_stance_id)->delete();
        }
        
        $deskBrief->delete();

        return redirect()->route('admin.desk-brief.index')->with('success', 'Desk Brief deleted successfully.');
    }

    public function publish($id)
    {
        $deskBrief = DeskBrief::findOrFail($id);
        
        $deskBrief->update([
            'status' => 'published',
            'published_at' => now(),
            'analyst_id' => auth()->id()
        ]);

        \Illuminate\Support\Facades\Cache::flush();

        return redirect()->route('admin.desk-brief.index')->with('success', 'Desk Brief published successfully.');
    }

    public function runTester(Request $request)
    {
        $request->validate([
            'date' => 'required|date'
        ]);
        
        $date = \Carbon\Carbon::parse($request->date)->toDateString();
        
        $scoringEngine = app(\App\Services\MarketIntelligence\ScoringEngine::class);
        
        try {
            $pythonResult = $scoringEngine->runPythonScoring($date);
            $scores = $pythonResult['scores'];
            $payloads = $pythonResult['payloads'];
            
            $finalScore = $scoringEngine->calculateFinalRegimeScore($scores);
            $regime = $scoringEngine->classifyMarketRegime($scores, $finalScore);
            
            $marketData = [
                'close' => $payloads['price_trend']['close'] ?? 0,
                'ma20' => $payloads['price_trend']['ma20'] ?? 0,
                'ma60' => $payloads['price_trend']['ma60'] ?? 0,
                'ret_5d' => $payloads['price_trend']['ret_5d'] ?? 0,
                'ret_20d' => $payloads['price_trend']['ret_20d'] ?? 0,
                'drawdown_20d' => $payloads['price_trend']['drawdown_20d'] ?? 0,
                
                // Get breadth from snapshot if python payload is not available
                'advancers' => \App\Models\MarketSnapshot::where('symbol_or_metric', 'ADVANCERS')->whereDate('date', '<=', $date)->orderBy('date', 'desc')->value('value') ?? 0,
                'decliners' => \App\Models\MarketSnapshot::where('symbol_or_metric', 'DECLINERS')->whereDate('date', '<=', $date)->orderBy('date', 'desc')->value('value') ?? 0,
                
                'foreign_net_5d' => $payloads['flow']['foreign_net_5d'] ?? 0,
                'institutional_net_5d' => $payloads['flow']['institutional_net_5d'] ?? 0,
            ];
            
        } catch (\Exception $e) {
            return response()->json([
                'error' => true,
                'message' => $e->getMessage(),
            ], 400);
        }
        
        return response()->json([
            'date' => $date,
            'latest_available_date' => $date,
            'raw_data' => $marketData,
            'scores' => $scores,
            'final_score' => $finalScore,
            'regime' => $regime,
        ]);
    }

    public function uploadPdf(Request $request)
    {
        @set_time_limit(300);
        @ini_set('memory_limit', '512M');
        $request->validate([
            'pdf_file' => 'required|file|mimes:pdf|max:10240'
        ]);

        try {
            $path = $request->file('pdf_file')->store('idx_pdfs', 'local');
            $fullPath = \Illuminate\Support\Facades\Storage::disk('local')->path($path);

            $scriptPath = base_path('scripts/python/parse_idx_pdf.py');
            
            $process = new \Symfony\Component\Process\Process(['python3', $scriptPath, $fullPath]);
            $process->run();

            if (!$process->isSuccessful()) {
                throw new \Exception('Python Script Error: ' . ($process->getErrorOutput() ?: 'Command failed without error output.'));
            }

            $output = $process->getOutput();
            $parsed = json_decode($output, true);

            if (!$parsed || isset($parsed['error'])) {
                return back()->withErrors(['pdf_file' => 'Gagal memproses PDF: ' . ($parsed['error'] ?? 'Output bukan JSON yang valid. Output: ' . substr($output, 0, 100))]);
            }

            $date = \Carbon\Carbon::parse($parsed['date'])->toDateString();

            // Insert to MarketSnapshots
            $metrics = [
                'IHSG' => [
                    'value' => $parsed['ihsg_close'] ?? 0,
                    'change_abs' => $parsed['ihsg_change_abs'] ?? 0,
                    'change_pct' => $parsed['ihsg_change_pct'] ?? 0
                ],
                'VALUE_TRADED_BN_IDR' => [
                    'value' => $parsed['value_traded_bn_idr'] ?? 0
                ],
                'FOREIGN_NET_TODAY' => [
                    'value' => $parsed['foreign_net_today'] ?? 0
                ],
                'ADVANCERS' => [
                    'value' => $parsed['advancers'] ?? 0
                ],
                'DECLINERS' => [
                    'value' => $parsed['decliners'] ?? 0
                ],
                'STABLE' => [
                    'value' => $parsed['stable'] ?? 0
                ],
                'BREADTH_SCORE' => [
                    'value' => $parsed['breadth_score_pdf'] ?? $parsed['breadth_score'] ?? 0
                ]
            ];

            $pdfComponentKeys = [
                'PT_SCORE' => 'pt_score_pdf',
                'MB_SCORE' => 'breadth_score_pdf',
                'FLOW_SCORE' => 'flow_score_pdf',
                'SR_SCORE' => 'sr_score_pdf',
                'VS_SCORE' => 'vs_score_pdf'
            ];

            foreach ($pdfComponentKeys as $dbKey => $parsedKey) {
                if (isset($parsed[$parsedKey])) {
                    $metrics[$dbKey] = ['value' => $parsed[$parsedKey]];
                }
            }

            foreach (['LQ45' => 'lq45', 'IDX30' => 'idx30'] as $sym => $prefix) {
                if (!empty($parsed["{$prefix}_close"]) && (float) $parsed["{$prefix}_close"] > 0) {
                    $val = (float) $parsed["{$prefix}_close"];
                    $pct = (float) ($parsed["{$prefix}_change_pct"] ?? 0);
                    $prevVal = ($pct != -100.0) ? ($val / (1 + ($pct / 100))) : $val;
                    $metrics[$sym] = [
                        'value' => $val,
                        'change_abs' => round($val - $prevVal, 2),
                        'change_pct' => $pct,
                    ];
                }
            }

            if (!empty($parsed['usdidr_bi']) && (float) $parsed['usdidr_bi'] > 0) {
                $fxVal = (float) $parsed['usdidr_bi'];
                $prevFx = \App\Models\MarketSnapshot::where('symbol_or_metric', 'USD/IDR')
                    ->whereDate('date', '<', $date)
                    ->orderBy('date', 'desc')
                    ->first();
                $fxAbs = ($prevFx && (float) $prevFx->value > 0) ? round($fxVal - (float) $prevFx->value, 2) : 0;
                $fxPct = ($prevFx && (float) $prevFx->value > 0) ? round(($fxAbs / (float) $prevFx->value) * 100, 2) : 0;
                $metrics['USD/IDR'] = [
                    'value' => $fxVal,
                    'change_abs' => $fxAbs,
                    'change_pct' => $fxPct,
                ];
            }

            foreach ($metrics as $metric => $data) {
                $existing = \App\Models\MarketSnapshot::where('date', $date)
                            ->where('symbol_or_metric', $metric)
                            ->first();
                // Skip overwriting if score was already populated by Excel/Macro or Live API engines (except IHSG metric from official PDF)
                if ($metric !== 'IHSG' && $existing && in_array($existing->source, ['ringkasan_saham', 'foreign_flow', 'data_makro', 'manual_excel', 'api_live'])) {
                    continue;
                }

                if (in_array($metric, ['IHSG', 'LQ45', 'IDX30', 'USD/IDR']) && isset($data['value']) && $data['value'] > 0) {
                    $prevSnap = \App\Models\MarketSnapshot::where('symbol_or_metric', $metric)
                        ->whereDate('date', '<', $date)
                        ->orderBy('date', 'desc')
                        ->first();
                    $sparkline = ($prevSnap && is_array($prevSnap->sparkline_json)) ? $prevSnap->sparkline_json : [];
                    $sparkline[] = (float)$data['value'];
                    if (count($sparkline) > 60) $sparkline = array_slice($sparkline, -60);
                    $data['sparkline_json'] = $sparkline;
                }

                \App\Models\MarketSnapshot::updateOrCreate(
                    ['date' => $date, 'symbol_or_metric' => $metric],
                    array_merge($data, ['source' => 'pdf_upload'])
                );
            }

            // Insert to SectorBiasDaily
            if (isset($parsed['sectors']) && is_array($parsed['sectors'])) {
                foreach ($parsed['sectors'] as $sectorName => $return1d) {
                    \App\Models\SectorBiasDaily::updateOrCreate(
                        ['date' => $date, 'sector' => $sectorName],
                        ['return_1d' => $return1d, 'bias' => 'neutral']
                    );
                }
            }

            // Generate Draft automatically
            \Illuminate\Support\Facades\Artisan::call('deskbrief:draft', [
                'date' => $date,
                '--force' => true
            ]);

            \Illuminate\Support\Facades\Cache::flush();

            return back()->with('success', 'PDF berhasil diupload, data di-ekstrak, dan Draft berhasil dibuat untuk tanggal ' . $date);

        } catch (\Exception $e) {
            return back()->withErrors(['pdf_file' => 'Terjadi kesalahan sistem: ' . $e->getMessage()]);
        }
    }

    public function uploadIhsgCsv(Request $request)
    {
        @set_time_limit(300);
        @ini_set('memory_limit', '512M');
        $request->validate([
            'csv_file' => 'required|file|mimes:csv,txt|max:10240'
        ]);

        try {
            $path = $request->file('csv_file')->store('ihsg_csvs', 'local');
            $fullPath = \Illuminate\Support\Facades\Storage::disk('local')->path($path);

            $scriptPath = base_path('scripts/python/ihsg_price_trend.py');
            
            $process = new \Symfony\Component\Process\Process(['python3', $scriptPath, $fullPath]);
            $process->run();

            if (!$process->isSuccessful()) {
                throw new \Exception('Python Script Error: ' . ($process->getErrorOutput() ?: 'Command failed without error output.'));
            }

            $output = $process->getOutput();
            $parsed = json_decode($output, true);

            if (!$parsed || isset($parsed['error'])) {
                return back()->withErrors(['csv_file' => 'Gagal memproses CSV: ' . ($parsed['error'] ?? 'Output bukan JSON yang valid.')]);
            }
            
            $history = $parsed['history'] ?? (isset($parsed['date']) ? [$parsed] : []);
            $latest = $parsed['latest'] ?? $parsed;

            foreach ($history as $dataItem) {
                if (!isset($dataItem['date'])) continue;
                $itemDate = \Carbon\Carbon::parse($dataItem['date'])->toDateString();

                // Overwrite MarketSnapshot for IHSG
                if (isset($dataItem['prices_60d'])) {
                    \App\Models\MarketSnapshot::updateOrCreate(
                        ['date' => $itemDate, 'symbol_or_metric' => 'IHSG'],
                        [
                            'value' => $dataItem['close'],
                            'change_abs' => $dataItem['change_abs'],
                            'change_pct' => $dataItem['change_pct'],
                            'sparkline_json' => $dataItem['prices_60d'],
                            'source' => 'csv_upload'
                        ]
                    );
                }

                $metrics = [
                    'OPEN' => $dataItem['open'] ?? 0,
                    'HIGH' => $dataItem['high'] ?? 0,
                    'LOW' => $dataItem['low'] ?? 0,
                    'VOLATILITY_PERCENTILE' => $dataItem['volatility_percentile'] ?? null
                ];

                foreach ($metrics as $metricName => $metricValue) {
                    if ($metricValue !== null) {
                        \App\Models\MarketSnapshot::updateOrCreate(
                            ['date' => $itemDate, 'symbol_or_metric' => $metricName],
                            [
                                'value' => $metricValue,
                                'source' => 'csv_upload'
                            ]
                        );
                    }
                }

                // Update Momentum and Volatility Scores in MarketStanceDaily
                $stance = \App\Models\MarketStanceDaily::whereDate('date', $itemDate)->first();
                if ($stance) {
                    $stance->momentum_score = $dataItem['score'] ?? $stance->momentum_score;
                    if (isset($dataItem['volatility_score'])) {
                        $stance->rupiah_score = $dataItem['volatility_score'];
                    }
                    
                    // Recalculate Total Score
                    $totalScore = ($stance->momentum_score * 0.3) +
                                  ($stance->breadth_score * 0.25) +
                                  ($stance->foreign_score * 0.2) +
                                  ($stance->sector_score * 0.15) +
                                  ($stance->rupiah_score * 0.1);
                                  
                    $stance->score = round($totalScore);
                    $stance->save();
                }
                // DO NOT generate draft for historical data as it causes 504 Gateway Timeout
                // Drafts should only be generated for the latest day, or triggered manually/by PDF upload
            }

            $date = \Carbon\Carbon::parse($latest['date'])->toDateString();

            // Return the summary to be displayed on the frontend
            return back()->with('ihsg_trend_summary', $latest)->with('success', 'CSV historis berhasil diproses dan database hingga tanggal ' . $date . ' telah diperbarui.');

        } catch (\Exception $e) {
            return back()->withErrors(['csv_file' => 'Terjadi kesalahan sistem: ' . $e->getMessage()]);
        }
    }

    public function uploadMasterlist(Request $request)
    {
        @set_time_limit(300);
        @ini_set('memory_limit', '512M');
        $request->validate([
            'excel_file' => 'required|file|max:51200'
        ]);

        $extension = strtolower($request->file('excel_file')->getClientOriginalExtension());
        if (!in_array($extension, ['xlsx', 'xls', 'csv'])) {
            return back()->withErrors(['excel_file' => 'File harus berupa Excel (.xlsx atau .xls) atau CSV']);
        }

        try {
            $path     = $request->file('excel_file')->store('masterlist', 'local');
            $fullPath = \Illuminate\Support\Facades\Storage::disk('local')->path($path);

            \Maatwebsite\Excel\Facades\Excel::import(new \App\Imports\MasterStockImport, $fullPath);

            // Record MASTERLIST_PATH so findLatestMasterlist can find it
            \App\Models\MarketSnapshot::updateOrCreate(
                ['date' => today()->toDateString(), 'symbol_or_metric' => 'MASTERLIST_PATH'],
                ['source' => $fullPath]
            );

            // Regenerate sector_master.csv for Python sector_rotation.py
            $this->rebuildSectorMasterCsv($fullPath);

            // Clear snapshot cache & recalculate Signal Confluence for Panel 5
            \App\Models\MarketSnapshot::where('symbol_or_metric', 'SIGNAL_CONFLUENCE')->delete();
            $latestDate = \App\Models\StockPrice::max('date') ?? today()->toDateString();
            $rrgSector = \App\Models\MarketSnapshot::where('symbol_or_metric', 'RRG_SECTOR')->whereDate('date', '<=', $latestDate)->orderBy('date', 'desc')->value('sparkline_json');
            
            app(\App\Services\MarketIntelligence\ConfluenceService::class)->calculateAndStore($latestDate, is_array($rrgSector) ? $rrgSector : null);

            \Illuminate\Support\Facades\Cache::flush();
            return back()->with('success', 'Masterlist Saham & Data Keuangan (Financial Data and Ratio) berhasil diupdate!');
        } catch (\Exception $e) {
            return back()->withErrors(['excel_file' => 'Gagal mengupload Masterlist: ' . $e->getMessage()]);
        }
    }

    /**
     * Build sector_master.csv from Financial Data Excel for Python sector_rotation.py
     */
    private function rebuildSectorMasterCsv(string $xlsxPath): void
    {
        $script = <<<PYTHON
import openpyxl, csv, sys
wb = openpyxl.load_workbook(sys.argv[1], data_only=True)
ws = wb.active
out = sys.argv[2]
with open(out, 'w', newline='') as f:
    w = csv.writer(f)
    w.writerow(['code','sector'])
    for row in ws.iter_rows(min_row=6, values_only=True):
        code   = row[5]
        sector = row[2]
        if code and sector and str(code).strip() not in ['None','']:
            w.writerow([str(code).strip().upper(), str(sector).strip()])
PYTHON;

        $tmpScript = storage_path('app/rebuild_sector_master.py');
        file_put_contents($tmpScript, $script);
        $outCsv = storage_path('app/sector_master.csv');
        shell_exec("python3 " . escapeshellarg($tmpScript) . " " . escapeshellarg($xlsxPath) . " " . escapeshellarg($outCsv) . " 2>&1");
        @unlink($tmpScript);
    }



    public function uploadForeignFlow(Request $request)
    {
        @set_time_limit(300);
        @ini_set('memory_limit', '512M');
        $request->validate([
            // Memperlonggar validasi mimes karena terkadang file .xlsx dari OS/Browser tertentu 
            // dibaca sebagai application/zip atau application/octet-stream oleh server.
            'foreign_flow' => 'required|file|max:51200',
            'date'         => 'required|date'
        ]);

        $extension = $request->file('foreign_flow')->getClientOriginalExtension();
        if (!in_array(strtolower($extension), ['xlsx', 'xls'])) {
            return back()->withErrors(['foreign_flow' => 'File harus berupa Excel (.xlsx atau .xls)']);
        }

        try {
            $path     = $request->file('foreign_flow')->store('foreign_flow', 'local');
            $fullPath = \Illuminate\Support\Facades\Storage::disk('local')->path($path);
            $date     = \Carbon\Carbon::parse($request->date)->toDateString();

            $bridge = new \App\Services\MarketIntelligence\PythonBridge();
            $tempDir = $bridge->getTempDir();
            $outJson = $tempDir . "/ff_{$date}.json";
            
            $payload = $bridge->run('parse_foreign_flow.py', [
                '--input' => $fullPath,
                '--date'  => $date,
                '--output'=> $outJson
            ], $outJson);

            if (empty($payload)) {
                return back()->withErrors(['foreign_flow' => 'Gagal memproses Data Foreign Flow.']);
            }
            
            if (isset($payload['error'])) {
                return back()->withErrors(['foreign_flow' => $payload['error']]);
            }

            // payload is now a dictionary of { date_string => { FOREIGN_NET_TODAY, OPEN, HIGH, LOW, PRICE, VALUE_TRADED_BN_IDR } }
            // To properly calculate change and sparklines, we should sort the dates
            ksort($payload);
            
            $sparkline = [];
            $lastIhsg = null;

            foreach ($payload as $d => $metrics) {
                foreach ($metrics as $metric => $val) {
                    if ($metric === 'PRICE') {
                        $ihsg = \App\Models\MarketSnapshot::firstOrNew([
                            'date' => $d, 'symbol_or_metric' => 'IHSG'
                        ]);
                        $ihsg->value = $val;
                        
                        // Because we're iterating in chronological order, $lastIhsg is the previous trading day's data
                        if (!$lastIhsg) {
                            $lastIhsg = \App\Models\MarketSnapshot::where('symbol_or_metric', 'IHSG')
                                ->whereDate('date', '<', $d)
                                ->orderBy('date', 'desc')
                                ->first();
                            if ($lastIhsg && is_array($lastIhsg->sparkline_json)) {
                                $sparkline = $lastIhsg->sparkline_json;
                            }
                        }

                        if ($lastIhsg) {
                            $prevVal = (float) ($lastIhsg->value ?? $lastIhsg['value'] ?? 0);
                            $ihsg->change_abs = $ihsg->value - $prevVal;
                            $ihsg->change_pct = $prevVal > 0 ? (($ihsg->change_abs / $prevVal) * 100) : 0;
                        }
                        
                        $sparkline[] = (float) $ihsg->value;
                        if (count($sparkline) > 30) {
                            $sparkline = array_slice($sparkline, -30);
                        }
                        $ihsg->sparkline_json = $sparkline;
                        $ihsg->source = 'foreign_flow_excel';
                        $ihsg->save();
                        
                        $lastIhsg = $ihsg;
                    } else {
                        \App\Models\MarketSnapshot::updateOrCreate(
                            ['date' => $d, 'symbol_or_metric' => $metric],
                            ['value' => $val, 'source' => 'foreign_flow_excel']
                        );
                    }
                }
            }

            // Automatically calculate rolling scores and update MarketStanceDaily for all historical dates
            $calcScript = base_path('scripts/python/run_calculations.py');
            if (!file_exists($calcScript)) {
                $calcScript = base_path('prd-testing/desk-brief/run_calculations.py');
            }
            if (file_exists($calcScript)) {
                $process = new \Symfony\Component\Process\Process(['python3', $calcScript]);
                $process->run();
                if ($process->isSuccessful()) {
                    \Illuminate\Support\Facades\Artisan::call('deskbrief:import-scores');
                }
            }

            // Generate Draft automatically
            \Illuminate\Support\Facades\Artisan::call('deskbrief:draft', [
                'date' => $date,
                '--force' => true
            ]);

            \Illuminate\Support\Facades\Cache::flush();

            // Dispatch background queue job to rebuild watchlist & terminal dataset asynchronously
            try {
                \App\Jobs\RebuildTerminalDataJob::dispatch('foreign_flow_upload');
            } catch (\Exception $e) {
                \Illuminate\Support\Facades\Log::warning('Terminal rebuild queue warning: ' . $e->getMessage());
            }

            return back()->with('success', 'Data Foreign Flow berhasil diupload & Draft otomatis diperbarui.');
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error($e);
            return back()->withErrors(['foreign_flow' => 'Terjadi kesalahan: ' . $e->getMessage()]);
        }
    }

    public function uploadRingkasanSaham(Request $request)
    {
        @set_time_limit(300);
        @ini_set('memory_limit', '512M');
        $request->validate([
            'ringkasan_saham' => 'required|file|mimes:xlsx,xls,csv|max:51200',
            'index_summary'   => 'nullable|file|mimes:xlsx,xls,csv|max:51200',
            'date'            => 'required|date'
        ]);

        try {
            $path     = $request->file('ringkasan_saham')->store('ringkasan_saham', 'local');
            $fullPath = \Illuminate\Support\Facades\Storage::disk('local')->path($path);

            $indexFullPath = '';
            if ($request->hasFile('index_summary')) {
                $indexPath = $request->file('index_summary')->store('index_summary', 'local');
                $indexFullPath = \Illuminate\Support\Facades\Storage::disk('local')->path($indexPath);
            }

            $date     = \Carbon\Carbon::parse($request->date)->toDateString();

            // Find the latest uploaded masterlist (Financial Data) for sector mapping
            $masterPath = $this->findLatestMasterlist();

            // Clear Python bridge cache (so Panel 7 RRG and Python scripts recalculate fresh)
            \Illuminate\Support\Facades\Artisan::call('python:clear-cache');

            // Run Python market_breadth.py + sector_rotation.py via BreadthService
            $breadthService = new \App\Services\MarketIntelligence\BreadthService(
                new \App\Services\MarketIntelligence\PythonBridge()
            );
            $results = $breadthService->calculateAndStore($date, $fullPath, $masterPath, $indexFullPath);

            if (empty($results)) {
                return back()->withErrors(['ringkasan_saham' => 'Gagal memproses Ringkasan Saham: Data tidak valid atau Python script gagal.']);
            }

            // Recalculate and store weighted SectorBiasDaily for all 11 sectors
            $this->recalculateSectorBiasForDate($date);

            // Recalculate Signal Confluence for Panel 5
            try {
                app(\App\Services\MarketIntelligence\ConfluenceService::class)->calculateAndStore($date);
            } catch (\Exception $e) {
                \Illuminate\Support\Facades\Log::warning("Signal Confluence recalculation warning: " . $e->getMessage());
            }

            $mbPayload = $results['market_breadth'] ?? [];
            $srPayload = $results['sector_rotation'] ?? [];

            // Also update MarketStanceDaily breadth_score so dashboard reflects immediately
            $stance = \App\Models\MarketStanceDaily::firstOrNew(['date' => $date]);
            $stance->label          = $stance->label          ?? 'Unknown';
            $stance->momentum_score = $stance->momentum_score ?? 50;
            $stance->foreign_score  = $stance->foreign_score  ?? 50;
            $stance->sector_score   = isset($srPayload['sector_rotation_score']) ? (int)$srPayload['sector_rotation_score'] : ($stance->sector_score ?? 50);
            $stance->rupiah_score   = $stance->rupiah_score   ?? 50;
            $stance->breadth_score  = isset($mbPayload['market_breadth_score']) ? (int)$mbPayload['market_breadth_score'] : ($stance->breadth_score ?? 50);

            $totalScore = ($stance->momentum_score * 0.30) +
                          ($stance->breadth_score  * 0.25) +
                          ($stance->foreign_score  * 0.20) +
                          ($stance->sector_score   * 0.15) +
                          ($stance->rupiah_score   * 0.10);
            $stance->score = round($totalScore);
            $stance->save();

            $summary = array_merge($mbPayload, [
                'sector_rotation_score' => $srPayload['sector_rotation_score'] ?? null,
                'sector_rotation_label' => $srPayload['sector_rotation_label'] ?? null,
            ]);

            // Rebuild Foreign Flow Divergence & Sparklines
            try {
                \Illuminate\Support\Facades\Artisan::call('deskbrief:rebuild-foreign-flow', ['--date' => $date]);
            } catch (\Exception $e) {
                \Illuminate\Support\Facades\Log::warning('Rebuild Foreign Flow warning: ' . $e->getMessage());
            }

            // Generate Draft automatically
            \Illuminate\Support\Facades\Artisan::call('deskbrief:draft', [
                'date' => $date,
                '--force' => true
            ]);

            // Clear all application cache so DeskBrief frontend updates immediately
            \Illuminate\Support\Facades\Cache::flush();

            // Dispatch background queue job to rebuild watchlist & terminal dataset asynchronously
            try {
                \App\Jobs\RebuildTerminalDataJob::dispatch('ringkasan_saham_upload');
            } catch (\Exception $e) {
                \Illuminate\Support\Facades\Log::warning('Terminal rebuild queue warning: ' . $e->getMessage());
            }

            return back()
                ->with('market_breadth_summary', $summary)
                ->with('success', 'File Ringkasan Saham berhasil diproses & Draft otomatis diperbarui.');

        } catch (\Exception $e) {
            return back()->withErrors(['ringkasan_saham' => 'Terjadi kesalahan sistem: ' . $e->getMessage()]);
        }
    }

    /**
     * Import Investing.com historical CSV for USD/IDR or 10Y YIELD if header matches.
     */
    private function importInvestingCsv(\Illuminate\Http\UploadedFile $file): ?string
    {
        $handle = fopen($file->getRealPath(), 'r');
        if ($handle === false) {
            return null;
        }

        // Skip UTF-8 BOM before fgetcsv so opening quote on first column is parsed as enclosure
        $bom = fread($handle, 3);
        if ($bom !== "\xEF\xBB\xBF") {
            rewind($handle);
        }

        $header = fgetcsv($handle);
        if (!$header || count($header) < 6) {
            fclose($handle);
            return null;
        }

        // Strip any remaining BOM/quotes/whitespace and normalize header labels
        $normHeader = array_map(
            fn($h) => strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $h), " \t\n\r\0\x0B\"'")),
            $header
        );

        $isBondCsv = ($normHeader[0] === 'date' && $normHeader[1] === 'price');
        $isFxIdCsv = ($normHeader[0] === 'tanggal' && $normHeader[1] === 'terakhir');

        if (!$isBondCsv && !$isFxIdCsv) {
            fclose($handle);
            return null;
        }

        $symbol = $isBondCsv ? '10Y YIELD' : 'USD/IDR';
        $pctIdx = count($normHeader) - 1;
        $rows = [];

        while (($row = fgetcsv($handle)) !== false && count($rows) < 65) {
            if (count($row) < 6) {
                continue;
            }
            $dateRaw = trim((string) $row[0]);
            $dt = \DateTime::createFromFormat($isBondCsv ? 'm/d/Y' : 'd/m/Y', $dateRaw);
            if (!$dt) {
                continue;
            }

            if ($isBondCsv) {
                $price = (float) str_replace(',', '', trim((string) $row[1]));
                $pct   = (float) str_replace(['%', ','], ['', ''], trim((string) $row[$pctIdx]));
            } else {
                $price = (float) str_replace(['.', ','], ['', '.'], trim((string) $row[1]));
                $pct   = (float) str_replace(['%', '.', ','], ['', '', '.'], trim((string) $row[$pctIdx]));
            }

            if ($price <= 0) {
                continue;
            }

            $rows[] = [
                'date'  => $dt->format('Y-m-d'),
                'price' => $price,
                'pct'   => $pct,
            ];
        }
        fclose($handle);

        if (empty($rows)) {
            return null;
        }

        // Sort newest-first so index 0 is latest and index 1 is previous trading day
        usort($rows, fn($a, $b) => strcmp($b['date'], $a['date']));

        $latest = $rows[0];
        $prev   = $rows[1] ?? null;
        $precision = $isBondCsv ? 3 : 2;
        $changeAbs = $prev ? round($latest['price'] - $prev['price'], $precision) : 0.0;
        $sparkline = array_map(fn($r) => $r['price'], array_reverse(array_slice($rows, 0, 60)));

        \App\Models\MarketSnapshot::updateOrCreate(
            ['date' => $latest['date'], 'symbol_or_metric' => $symbol],
            [
                'value'          => $latest['price'],
                'change_abs'     => $changeAbs,
                'change_pct'     => $latest['pct'],
                'sparkline_json' => $sparkline,
                'last_sync'      => now(),
                'source'         => 'data_makro',
            ]
        );

        // If a newer pdf_upload row exists (e.g. 2026-12-11) with 0% change, recalculate its change & sparkline against this CSV's latest close
        if ($symbol === 'USD/IDR') {
            $newerSnaps = \App\Models\MarketSnapshot::where('symbol_or_metric', 'USD/IDR')
                ->whereDate('date', '>', $latest['date'])
                ->orderBy('date', 'asc')
                ->get();
            $prevClose = $latest['price'];
            $runningSpark = $sparkline;
            foreach ($newerSnaps as $ns) {
                $curVal = (float) $ns->value;
                if ($curVal > 0 && $prevClose > 0) {
                    $nsAbs = round($curVal - $prevClose, 2);
                    $nsPct = round(($nsAbs / $prevClose) * 100, 2);
                    $runningSpark[] = $curVal;
                    if (count($runningSpark) > 60) {
                        $runningSpark = array_slice($runningSpark, -60);
                    }
                    $ns->update([
                        'change_abs'     => $nsAbs,
                        'change_pct'     => $nsPct,
                        'sparkline_json' => $runningSpark,
                    ]);
                    $prevClose = $curVal;
                }
            }
        }

        return "Berhasil memproses CSV {$symbol}: {$latest['date']} = {$latest['price']} ({$latest['pct']}%).";
    }

    public function uploadDataMakro(Request $request)
    {
        @set_time_limit(300);
        @ini_set('memory_limit', '512M');
        $request->validate([
            'file_makro' => 'required|file|mimes:xlsx,xls,csv|max:20480',
        ]);

        try {
            $file = $request->file('file_makro');
            if (strtolower((string) $file->getClientOriginalExtension()) === 'csv') {
                $csvMsg = $this->importInvestingCsv($file);
                if ($csvMsg !== null) {
                    \Illuminate\Support\Facades\Cache::flush();
                    return back()->with('success', $csvMsg);
                }
            }

            $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($file->getRealPath());
            $sheet = $spreadsheet->getActiveSheet();

            $count = 0;
            $highestRow = $sheet->getHighestRow();
            $rawRows = [];
            $m2Amounts = [];

            for ($r = 4; $r <= $highestRow; $r++) {
                $cellA = $sheet->getCell("A{$r}");
                $valA = $cellA->getValue();
                if (!$valA) continue;

                $dt = null;
                $isExcelDate = \PhpOffice\PhpSpreadsheet\Shared\Date::isDateTime($cellA);
                if ($isExcelDate) {
                    $dt = \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject($valA);
                } else {
                    try {
                        $dt = \Carbon\Carbon::parse($valA);
                    } catch (\Exception $e) {
                        continue;
                    }
                }

                if (!$dt) continue;

                $year = (int)$dt->format('Y');
                $month = (int)$dt->format('m');

                // Tolak tahun tidak masuk akal atau tanggal masa depan di atas bulan berjalan
                if ($year < 2000 || $year > (int) now()->year + 1) {
                    continue;
                }

                $parsedDate = sprintf('%04d-%02d-%02d', $year, $month, 1);
                if ($parsedDate > now()->endOfMonth()->toDateString()) {
                    continue;
                }

                $gdpVal = $sheet->getCell("B{$r}")->getValue();
                $infVal = $sheet->getCell("C{$r}")->getValue();
                $m2Val  = $sheet->getCell("D{$r}")->getValue();
                $fxVal  = $sheet->getCell("E{$r}")->getValue();

                $cleanM2 = null;
                if ($m2Val !== null && $m2Val !== '') {
                    if (is_numeric($m2Val)) {
                        $cleanM2 = (float)$m2Val;
                    } else {
                        $s = str_replace('.', '', (string)$m2Val);
                        $s = str_replace(',', '.', $s);
                        if (is_numeric($s)) {
                            $cleanM2 = (float)$s;
                        }
                    }
                }

                // Fix typo in historical data if present (959.53 -> 9595.30 for 2025-06-01)
                if ($parsedDate === '2025-06-01' && $cleanM2 && $cleanM2 < 2000) {
                    $cleanM2 = 9595.30;
                }

                if ($cleanM2 !== null) {
                    $m2Amounts[$parsedDate] = $cleanM2;
                }

                $rawRows[$parsedDate] = [
                    'gdp' => $gdpVal,
                    'inf' => $infVal,
                    'm2'  => $cleanM2,
                    'fx'  => $fxVal,
                ];
            }

            ksort($rawRows);
            ksort($m2Amounts);

            if (empty($rawRows)) {
                return back()->with('error', 'Tidak ada baris tanggal makro yang valid di file yang diunggah.');
            }

            // Validasi kewajaran skala M2 (dalam triliun rupiah, seharusnya > 1000 T) agar file non-makro tidak menimpa data makro
            if (!empty($m2Amounts) && max($m2Amounts) < 100) {
                return back()->with('error', 'Format/isi file tidak sesuai template Makro (nilai M2 terlalu kecil). Pastikan file berisi kolom GDP, IHK, M2 (Triliun), dan Cadangan Devisa.');
            }

            // Clean up previous macro upload records to purge old corrupt dates
            \App\Models\MarketSnapshot::whereIn('symbol_or_metric', [
                'GROWTH_INDONESIA', 'INFLATION_INDONESIA', 'LIQUIDITY_M2', 'FX_FLOW'
            ])->where('source', 'excel_macro_upload')->delete();

            $prevInf = null;

            foreach ($rawRows as $parsedDate => $d) {
                // Col B: GDP Growth YoY
                if ($d['gdp'] !== null && $d['gdp'] !== '') {
                    $cleanGdp = str_replace(['%', ','], ['', '.'], (string)$d['gdp']);
                    if (is_numeric($cleanGdp)) {
                        $v = (float)$cleanGdp;
                        $v = ($v > 0 && $v < 1) ? $v * 100 : $v;
                        $status = $v >= 5.0 ? 'SOLID' : 'MODERAT';
                        \App\Models\MarketSnapshot::updateOrCreate(
                            ['date' => $parsedDate, 'symbol_or_metric' => 'GROWTH_INDONESIA'],
                            ['value' => round($v, 2), 'status' => $status, 'source' => 'excel_macro_upload']
                        );
                        $count++;
                    }
                }

                // Col C: Inflation Rate YoY
                if ($d['inf'] !== null && $d['inf'] !== '') {
                    $cleanInf = str_replace(['%', ','], ['', '.'], (string)$d['inf']);
                    if (is_numeric($cleanInf)) {
                        $v = (float)$cleanInf;
                        $v = ($v > 0 && $v < 1) ? $v * 100 : $v;
                        $v = round($v, 2);
                        $status = 'NAIK';
                        if ($prevInf !== null) {
                            if ($v < $prevInf) $status = 'TURUN';
                            elseif ($v == $prevInf) $status = 'STABIL';
                        }
                        $prevInf = $v;
                        \App\Models\MarketSnapshot::updateOrCreate(
                            ['date' => $parsedDate, 'symbol_or_metric' => 'INFLATION_INDONESIA'],
                            ['value' => $v, 'status' => $status, 'source' => 'excel_macro_upload']
                        );
                        $count++;
                    }
                }

                // Col D: M2 Liquidity (Amount in Trillion IDR)
                if ($d['m2'] !== null && $d['m2'] !== '') {
                    $valM2 = (float)$d['m2'];
                    $status = 'EKSPANSIF';
                    \App\Models\MarketSnapshot::updateOrCreate(
                        ['date' => $parsedDate, 'symbol_or_metric' => 'LIQUIDITY_M2'],
                        ['value' => round($valM2, 1), 'status' => $status, 'source' => 'excel_macro_upload']
                    );
                    $count++;
                }

                // Col E: FX & Flow
                if ($d['fx'] !== null && $d['fx'] !== '') {
                    $cleanFx = preg_replace('/[^0-9.]/', '', (string)$d['fx']);
                    if (is_numeric($cleanFx) && (float)$cleanFx > 0) {
                        $v = (float)$cleanFx;
                        if ($v >= 1000) {
                            $v = round($v / 1000, 1);
                        }
                        $status = $v >= 140 ? 'TERJAGA' : 'WASPADA';
                        \App\Models\MarketSnapshot::updateOrCreate(
                            ['date' => $parsedDate, 'symbol_or_metric' => 'FX_FLOW'],
                            ['value' => $v, 'status' => $status, 'source' => 'excel_macro_upload']
                        );
                        $count++;
                    }
                }
            }

            \Illuminate\Support\Facades\Cache::flush();
            return back()->with('success', "Data Makro berhasil di-import ($count record diperbarui).");
        } catch (\Exception $e) {
            return back()->withErrors(['file_makro' => 'Gagal membaca file Excel Makro: ' . $e->getMessage()]);
        }
    }

    /**
     * Find the latest uploaded Financial Data masterlist for sector mapping.
     */
    private function findLatestMasterlist(): string
    {
        $latest = \App\Models\MarketSnapshot::where('symbol_or_metric', 'MASTERLIST_PATH')
            ->orderBy('date', 'desc')
            ->first();

        if ($latest && !empty($latest->source) && file_exists($latest->source)) {
            return $latest->source;
        }

        // Search repository docs for default masterlist files
        $candidates = [
            base_path('docs/PRD/avenir-terminal/Financial Data and Ratio - May 2026.xlsx'),
            base_path('docs/PRD/ownership/Ownership_Mapping-4.xlsx'),
            base_path('docs/PRD/ownership/Ownership_Mapping-3.xlsx'),
        ];
        foreach ($candidates as $file) {
            if (file_exists($file)) {
                return $file;
            }
        }

        // Fallback: scan storage masterlist uploads
        $files = glob(storage_path('app/private/masterlist/*.xlsx')) 
            ?: (glob(storage_path('app/masterlist/*.xlsx')) ?: []);
        if ($files) {
            usort($files, function ($a, $b) {
                return filemtime($b) - filemtime($a);
            });
            return $files[0];
        }

        return '';
    }

    /**
     * Recalculate and store Market Cap weighted SectorBiasDaily for all 11 sectors
     */
    private function recalculateSectorBiasForDate(string $date): void
    {
        $prices = \App\Models\StockPrice::whereDate('date', $date)->get()->keyBy('kode');
        if ($prices->isEmpty()) return;

        $masterStocks = \App\Models\MasterStock::select('code', 'sector')->get()->groupBy('sector');

        foreach ($masterStocks as $secName => $stocks) {
            $sumChg = 0;
            $cnt = 0;
            foreach ($stocks as $s) {
                $p = $prices->get($s->code);
                if (!$p || $p->close <= 0 || $p->last_price <= 0) continue;
                $chg = (($p->close - $p->last_price) / $p->last_price) * 100;
                if ($chg == 0) continue;
                $sumChg += $chg;
                $cnt++;
            }
            $avg = $cnt > 0 ? round($sumChg / $cnt, 2) : 0;
            \App\Models\SectorBiasDaily::updateOrCreate(
                ['date' => $date, 'sector' => $secName],
                ['return_1d' => $avg, 'bias' => $avg >= 0 ? 'bullish' : 'bearish']
            );
        }
    }
}

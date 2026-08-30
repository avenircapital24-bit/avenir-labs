<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\FinancialRatioUpload;
use App\Services\SectorsApiService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Artisan;
use Inertia\Inertia;

class FinancialRatioUploadController extends Controller
{
    public function index(Request $request)
    {
        $activeTab = $request->query('active_tab', 'ratios');

        $query = FinancialRatioUpload::with('user')->orderBy('created_at', 'desc');

        if ($activeTab === 'ratios') {
            if ($request->filled('search')) {
                $search = $request->search;
                $query->where(function ($q) use ($search) {
                    $q->where('filename', 'like', "%{$search}%")
                      ->orWhere('status', 'like', "%{$search}%")
                      ->orWhere('upload_type', 'like', "%{$search}%");
                });
            }

            if ($request->filled('status') && $request->status !== 'all') {
                $query->where('status', $request->status);
            }

            if ($request->filled('upload_type') && $request->upload_type !== 'all') {
                $type = $request->upload_type;
                if ($type === 'laporan_keuangan') {
                    $query->whereIn('upload_type', ['laporan_keuangan', 'idx_xbrl']);
                } elseif ($type === 'summary_financial_ratio') {
                    $query->whereIn('upload_type', ['summary_financial_ratio', 'industry_ratios']);
                } else {
                    $query->where('upload_type', $type);
                }
            }
        }

        $uploads = $query->paginate(20, ['*'], 'page')->withQueryString();

        $stats = [
            'total_uploads'  => FinancialRatioUpload::count(),
            'total_records'  => FinancialRatioUpload::where('status', 'completed')->sum('total_records'),
            'total_emitens'  => DB::table('emiten_financials')->distinct('kode')->count('kode'),
        ];

        // Sectors API Emiten Data
        $sectorsStats = [
            'total_stocks' => DB::table('master_stocks')->count(),
            'synced_stocks' => DB::table('master_stocks')
                ->whereExists(function($q) {
                    $q->select(DB::raw(1))
                      ->from('emiten_financials')
                      ->whereColumn('emiten_financials.kode', 'master_stocks.code');
                })->count(),
            'total_credits' => (int) DB::table('api_sync_logs')
                ->where('provider', 'sectors_app')
                ->sum('credits_used'),
        ];
        $sectorsStats['unsynced_stocks'] = max(0, $sectorsStats['total_stocks'] - $sectorsStats['synced_stocks']);

        $sectorsQuery = DB::table('master_stocks')
            ->select(
                'master_stocks.code',
                'master_stocks.name',
                'master_stocks.sector',
                'master_stocks.sub_industry',
                'master_stocks.logo_url',
                'master_stocks.eps',
                'master_stocks.book_value',
                'master_stocks.roe',
                'master_stocks.updated_at',
                DB::raw("(SELECT COUNT(*) FROM emiten_financials WHERE emiten_financials.kode = master_stocks.code AND period_type = 'Annual') as annual_count"),
                DB::raw("(SELECT COUNT(*) FROM emiten_financials WHERE emiten_financials.kode = master_stocks.code AND period_type = 'Quarterly') as quarterly_count"),
                DB::raw("(SELECT MAX(updated_at) FROM emiten_financials WHERE emiten_financials.kode = master_stocks.code) as last_synced_at")
            );

        if ($activeTab === 'sectors') {
            if ($request->filled('search')) {
                $search = $request->search;
                $sectorsQuery->where(function($q) use ($search) {
                    $q->where('master_stocks.code', 'like', "%{$search}%")
                      ->orWhere('master_stocks.name', 'like', "%{$search}%");
                });
            }

            if ($request->filled('sector') && $request->sector !== 'all') {
                $sectorsQuery->where('master_stocks.sector', $request->sector);
            }

            if ($request->filled('sync_status') && $request->sync_status !== 'all') {
                if ($request->sync_status === 'synced') {
                    $sectorsQuery->whereExists(function($q) {
                        $q->select(DB::raw(1))
                          ->from('emiten_financials')
                          ->whereColumn('emiten_financials.kode', 'master_stocks.code');
                    });
                } elseif ($request->sync_status === 'unsynced') {
                    $sectorsQuery->whereNotExists(function($q) {
                        $q->select(DB::raw(1))
                          ->from('emiten_financials')
                          ->whereColumn('emiten_financials.kode', 'master_stocks.code');
                    });
                }
            }
        }

        $sectorsEmitens = $sectorsQuery->orderBy('master_stocks.code', 'asc')
            ->paginate(15, ['*'], 'sectors_page')
            ->withQueryString();

        $sectorList = DB::table('master_stocks')
            ->whereNotNull('sector')
            ->distinct()
            ->pluck('sector')
            ->sort()
            ->values();

        return Inertia::render('Admin/FinancialRatios/Index', [
            'uploads' => $uploads,
            'stats'   => $stats,
            'active_tab' => $activeTab,
            'filters' => [
                'search' => $request->search ?? '',
                'status' => $request->status ?? 'all',
                'upload_type' => $request->upload_type ?? 'all',
                'sector' => $request->sector ?? 'all',
                'sync_status' => $request->sync_status ?? 'all',
            ],
            'sectors_data' => [
                'stats' => $sectorsStats,
                'emitens' => $sectorsEmitens,
                'sector_list' => $sectorList,
            ],
        ]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'files'       => 'required|array',
            'files.*'     => [
                'required',
                'file',
                'max:51200',
                function ($attribute, $value, $fail) {
                    $ext = strtolower($value->getClientOriginalExtension());
                    if (!in_array($ext, ['xlsx', 'xls', 'csv'])) {
                        $fail("File '{$value->getClientOriginalName()}' harus berformat .xlsx, .xls, atau .csv.");
                    }
                }
            ],
            'upload_type' => 'nullable|string|in:auto,laporan_keuangan,summary_financial_ratio,financial_ratios,industry_ratios',
        ]);

        $files = $request->file('files');
        $uploadTypeInput = $request->input('upload_type', 'auto');
        $processedCount = 0;
        $failedFiles = [];

        foreach ($files as $file) {
            $filename = $file->getClientOriginalName();
            $path = $file->store('financial-ratios-uploads', 'local');
            $fullPath = Storage::disk('local')->path($path);

            $initialType = in_array($uploadTypeInput, ['laporan_keuangan', 'auto']) ? 'laporan_keuangan' : ($uploadTypeInput === 'summary_financial_ratio' ? 'summary_financial_ratio' : $uploadTypeInput);

            $upload = FinancialRatioUpload::create([
                'user_id'     => auth()->id(),
                'filename'    => $filename,
                'file_path'   => $path,
                'upload_type' => $initialType,
                'status'      => 'processing',
            ]);

            try {
                // Try XBRL parser if upload_type is auto, laporan_keuangan, or filename indicates Financial Statement
                if ($uploadTypeInput === 'laporan_keuangan' || $uploadTypeInput === 'auto' || stripos($filename, 'FinancialStatement') !== false || stripos($filename, 'Financial') !== false) {
                    $idxParser = new \App\Services\IdxFinancialParserService();
                    $parseResult = $idxParser->parseAndStore($fullPath, $filename);
                    if ($parseResult['status'] === 'success') {
                        $upload->update([
                            'status'        => 'completed',
                            'upload_type'   => 'laporan_keuangan',
                            'total_records' => 1,
                            'log_message'   => "Berhasil memproses Laporan Keuangan XBRL IDX emiten {$parseResult['ticker']} ({$parseResult['year']} {$parseResult['quarter']}).",
                        ]);
                        $processedCount++;
                        continue;
                    } else {
                        Log::warning("IdxFinancialParserService fallback to standard import for {$filename}: " . ($parseResult['message'] ?? 'Unknown error'));
                        if ($uploadTypeInput === 'laporan_keuangan') {
                            throw new \Exception("Gagal membaca Laporan Keuangan XBRL: " . ($parseResult['message'] ?? 'Format file tidak sesuai'));
                        }
                    }
                }

                $scriptPath = base_path('scripts/import_financial_ratios.py');
                $pyTypeParam = ($uploadTypeInput === 'summary_financial_ratio' || $uploadTypeInput === 'industry_ratios') ? 'industry_ratios' : 'financial_ratios';
                $cmd = "python3 -W ignore " . escapeshellarg($scriptPath) . " " . escapeshellarg($fullPath) . " " . escapeshellarg($pyTypeParam);
                $output = shell_exec($cmd . ' 2>&1');

                if (!$output) {
                    throw new \Exception('Python script returned empty output.');
                }

                $jsonStart = strpos($output, '{');
                $jsonEnd = strrpos($output, '}');
                if ($jsonStart !== false && $jsonEnd !== false && $jsonEnd >= $jsonStart) {
                    $cleanJson = substr($output, $jsonStart, $jsonEnd - $jsonStart + 1);
                    $res = json_decode($cleanJson, true);
                } else {
                    $res = json_decode($output, true);
                }

                if (!$res || ($res['status'] ?? '') !== 'success') {
                    throw new \Exception('Parse error: ' . ($res['message'] ?? substr($output, 0, 300)));
                }

                $records = $res['records'] ?? [];
                $actualType = $res['upload_type'] ?? $uploadTypeInput;
                $now = now();
                $upserted = 0;

                if ($actualType === 'industry_ratios') {
                    foreach ($records as $r) {
                        if (!empty($r['sector'])) {
                            DB::table('industry_financial_ratios')->updateOrInsert(
                                ['sector' => $r['sector']],
                                [
                                    'avg_eps'    => $r['avg_eps'],
                                    'avg_bvps'   => $r['avg_bvps'],
                                    'avg_per'    => $r['avg_per'],
                                    'avg_pbv'    => $r['avg_pbv'],
                                    'avg_der'    => $r['avg_der'],
                                    'updated_at' => $now,
                                ]
                            );
                            DB::table('master_stocks')
                                ->where('sector', $r['sector'])
                                ->orWhere('sub_industry', $r['sector'])
                                ->update([
                                    'avg_eps'    => $r['avg_eps'],
                                    'avg_bvps'   => $r['avg_bvps'],
                                    'avg_per'    => $r['avg_per'],
                                    'avg_pbv'    => $r['avg_pbv'],
                                    'avg_der'    => $r['avg_der'],
                                    'updated_at' => $now,
                                ]);
                            $upserted++;
                        }
                    }
                } else {
                    $chunks = array_chunk($records, 150);
                    foreach ($chunks as $chunk) {
                        foreach ($chunk as $r) {
                            // 1. Update master_stocks
                            $masterUpdate = [
                                'name'              => $r['name'],
                                'sector'            => $r['sector'],
                                'sub_industry_code' => $r['sub_industry_code'],
                                'sub_industry'      => $r['sub_industry'],
                                'is_sharia'         => $r['is_sharia'],
                                'fs_date'           => $r['fs_date'],
                                'fiscal_year_end'   => $r['fiscal_year_end'],
                                'updated_at'        => $now,
                            ];
                            if (isset($r['eps']) && $r['eps'] !== null) $masterUpdate['eps'] = $r['eps'];
                            if (isset($r['bvps']) && $r['bvps'] !== null) $masterUpdate['book_value'] = $r['bvps'];
                            if (isset($r['roe']) && $r['roe'] !== null) $masterUpdate['roe'] = $r['roe'];

                            DB::table('master_stocks')->updateOrInsert(
                                ['code' => $r['code']],
                                $masterUpdate
                            );

                            // 2. Upsert into emiten_financials
                            DB::table('emiten_financials')->updateOrInsert(
                                [
                                    'kode'        => $r['code'],
                                    'year'        => 2026,
                                    'period_type' => 'Quarterly',
                                    'period'      => 'Q1',
                                ],
                                [
                                    'quarter'           => 'Q1',
                                    'total_assets'      => $r['total_assets'],
                                    'total_liabilities' => $r['total_liabilities'],
                                    'total_equity'      => $r['total_equity'],
                                    'revenue'           => $r['revenue'],
                                    'operating_profit'  => $r['ebt'] ?? null,
                                    'net_profit'        => $r['net_profit'],
                                    'net_profit_parent' => $r['net_profit_parent'],
                                    'eps'               => $r['eps'],
                                    'bvps'              => $r['bvps'],
                                    'payout_ratio'      => null,
                                    'validation_status' => 'Validated',
                                    'updated_at'        => $now,
                                ]
                            );
                            $upserted++;
                        }
                    }
                }

                $upload->update([
                    'status'        => 'completed',
                    'upload_type'   => $actualType,
                    'total_records' => $upserted,
                    'log_message'   => "Berhasil memproses {$upserted} record data rasio keuangan.",
                ]);

                $processedCount++;
            } catch (\Exception $e) {
                Log::error("Financial ratios upload error for {$filename}: " . $e->getMessage());
                $upload->update([
                    'status'      => 'failed',
                    'log_message' => $e->getMessage(),
                ]);
                $failedFiles[] = $filename . ' (' . $e->getMessage() . ')';
            }
        }

        // Rebuild Avenir Terminal dataset automatically if uploads succeeded
        if ($processedCount > 0) {
            try {
                \Illuminate\Support\Facades\Artisan::call('terminal:build-data');
            } catch (\Exception $ex) {
                Log::warning("Failed to automatically rebuild terminal data: " . $ex->getMessage());
            }
        }

        if (count($failedFiles) > 0) {
            return back()->with('success', "{$processedCount} file berhasil diproses. " . count($failedFiles) . " file gagal: " . implode('; ', $failedFiles));
        }

        return back()->with('success', "{$processedCount} file rasio keuangan berhasil diunggah dan di-import ke database.");
    }

    public function destroy($id)
    {
        $upload = FinancialRatioUpload::findOrFail($id);

        if (Storage::disk('local')->exists($upload->file_path)) {
            Storage::disk('local')->delete($upload->file_path);
        }

        $upload->delete();

        return back()->with('success', 'Riwayat upload rasio keuangan berhasil dihapus.');
    }

    /**
     * Return detail data keuangan dan log penarikan API Sectors untuk 1 emiten.
     */
    public function sectorsEmitenDetail(string $code)
    {
        $cleanSymbol = strtoupper(trim($code));

        $stock = DB::table('master_stocks')->where('code', $cleanSymbol)->first();
        if (!$stock) {
            return response()->json(['message' => 'Emiten tidak ditemukan'], 404);
        }

        $annualFinancials = DB::table('emiten_financials')
            ->where('kode', $cleanSymbol)
            ->where('period_type', 'Annual')
            ->orderBy('year', 'desc')
            ->get();

        $quarterlyFinancials = DB::table('emiten_financials')
            ->where('kode', $cleanSymbol)
            ->where('period_type', 'Quarterly')
            ->orderBy('year', 'desc')
            ->orderBy('quarter', 'desc')
            ->get();

        $logs = DB::table('api_sync_logs')
            ->whereIn('provider', ['sectors_app', 'rapidapi_yahoo', 'yahoo_finance'])
            ->where('endpoint', 'like', "%{$cleanSymbol}%")
            ->orderBy('id', 'desc')
            ->take(15)
            ->get();

        return response()->json([
            'stock' => $stock,
            'annual_financials' => $annualFinancials,
            'quarterly_financials' => $quarterlyFinancials,
            'logs' => $logs,
        ]);
    }

    /**
     * Trigger sync data keuangan dari Sectors API (Single Ticker atau Batch Missing Only).
     */
    public function syncSectorsEmiten(Request $request, SectorsApiService $sectorsService)
    {
        $type = $request->input('type', 'single');

        if ($type === 'single') {
            $code = strtoupper(trim($request->input('ticker', '')));
            if (empty($code)) {
                return back()->with('error', 'Kode ticker emiten wajib diisi.');
            }

            try {
                $count = $sectorsService->syncCompanyFinancials($code);
                if ($count > 0) {
                    try {
                        Artisan::call('terminal:build-data');
                    } catch (\Throwable $t) {
                        Log::error("Failed to build terminal data after sync {$code}: " . $t->getMessage());
                    }
                    return back()->with('success', "Berhasil sync data keuangan 5 tahun untuk emiten {$code} ({$count} data laporan diperbarui) & dataset Avenir Terminal telah diperbarui!");
                }
                return back()->with('error', "Gagal menarik data keuangan untuk {$code} atau data tidak ditemukan di API Sectors.");
            } catch (\Throwable $e) {
                Log::error("syncSectorsEmiten error for {$code}: " . $e->getMessage());
                return back()->with('error', "Error sync {$code}: " . $e->getMessage());
            }
        }

        if ($type === 'batch_missing') {
            $limit = (int) $request->input('limit', 50);
            try {
                Artisan::call('sectors:sync-financials', [
                    '--only-missing' => true,
                    '--limit' => $limit,
                ]);
                try {
                    Artisan::call('terminal:build-data');
                } catch (\Throwable $t) {}
                $output = Artisan::output();
                return back()->with('success', "Proses Batch Sync Hemat Token selesai & dataset Avenir Terminal diperbarui! Output: " . trim($output));
            } catch (\Throwable $e) {
                Log::error("syncSectorsEmiten batch error: " . $e->getMessage());
                return back()->with('error', "Error batch sync: " . $e->getMessage());
            }
        }

        return back()->with('error', 'Tipe sync tidak valid.');
    }
}

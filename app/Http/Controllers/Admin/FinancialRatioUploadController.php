<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\RebuildTerminalDataJob;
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

        $query = FinancialRatioUpload::with('user')->orderBy('updated_at', 'desc');

        $searchedEmitenInfo = null;
        if ($activeTab === 'ratios') {
            if ($request->filled('search')) {
                $search = trim($request->search);
                $query->where(function ($q) use ($search) {
                    $q->where('filename', 'like', "%{$search}%")
                      ->orWhere('status', 'like', "%{$search}%")
                      ->orWhere('upload_type', 'like', "%{$search}%");
                });

                // Cek apakah kata pencarian cocok dengan ticker saham di database emiten_financials
                $possibleTicker = strtoupper($search);
                if (preg_match('/^[A-Z0-9]{4,5}$/', $possibleTicker)) {
                    $finCount = DB::table('emiten_financials')->where('kode', $possibleTicker)->count();
                    $masterStock = DB::table('master_stocks')->where('code', $possibleTicker)->first();
                    if ($finCount > 0 || $masterStock) {
                        $quarters = DB::table('emiten_financials')
                            ->where('kode', $possibleTicker)
                            ->select('year', 'quarter', 'period', 'updated_at')
                            ->orderBy('year', 'desc')
                            ->orderBy('period', 'desc')
                            ->take(8)
                            ->get();
                        $searchedEmitenInfo = [
                            'code' => $possibleTicker,
                            'name' => $masterStock->name ?? $possibleTicker,
                            'total_records' => $finCount,
                            'sample_quarters' => $quarters,
                        ];
                    }
                }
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
            'total_failed'   => FinancialRatioUpload::where('status', 'failed')->count(),
        ];

        // ----------------------------------------------------
        // MATRIKS KELENGKAPAN KUARTAL EMITEN (TAB 1 SUB-TAB)
        // ----------------------------------------------------
        $matrixQuery = DB::table('master_stocks')->select('code', 'name');
        if ($request->filled('matrix_search')) {
            $mSearch = trim($request->matrix_search);
            $matrixQuery->where(function($q) use ($mSearch) {
                $q->where('code', 'like', "%{$mSearch}%")
                  ->orWhere('name', 'like', "%{$mSearch}%");
            });
        }
        $matrixEmitens = $matrixQuery->orderBy('code', 'asc')->paginate(20, ['*'], 'matrix_page')->withQueryString();

        $matrixCodes = collect($matrixEmitens->items())->pluck('code')->map(function($c) {
            return strtoupper(trim($c));
        })->toArray();

        // Target tahun & kuartal sesuai database real: 2022 s/d 2026 (Q1, Q2, Q3, Q4)
        $years = [2022, 2023, 2024, 2025, 2026];
        $quarters = ['Q1', 'Q2', 'Q3', 'Q4'];

        $finMatrixRecords = DB::table('emiten_financials')
            ->select('kode', 'year', 'quarter', 'period_type', 'period')
            ->whereIn('kode', $matrixCodes)
            ->whereIn('year', $years)
            ->get();

        $matrixData = [];
        foreach ($matrixEmitens->items() as $emiten) {
            $code = strtoupper(trim($emiten->code));
            $row = [
                'code' => $code,
                'name' => $emiten->name,
                'years' => [],
                'completed_count' => 0,
                'total_count' => count($years) * count($quarters),
            ];

            foreach ($years as $y) {
                $row['years'][$y] = [];
                foreach ($quarters as $q) {
                    $row['years'][$y][$q] = false;
                }
            }

            $matrixData[$code] = $row;
        }

        foreach ($finMatrixRecords as $r) {
            $c = strtoupper(trim($r->kode));
            $y = (int)$r->year;
            if (!isset($matrixData[$c]) || !isset($matrixData[$c]['years'][$y])) {
                continue;
            }

            $qStr = strtoupper(trim((string)($r->quarter ?? '')));
            $pStr = strtoupper(trim((string)($r->period ?? '')));

            $qInt = (int)$r->quarter;
            $detectedQ = null;
            if ($qInt >= 1 && $qInt <= 4) {
                $detectedQ = "Q{$qInt}";
            } elseif (preg_match('/Q([1-4])/i', $qStr, $m)) {
                $detectedQ = "Q{$m[1]}";
            } elseif (preg_match('/Q([1-4])/i', $pStr, $m)) {
                $detectedQ = "Q{$m[1]}";
            } elseif (str_contains($pStr, '-03-')) {
                $detectedQ = 'Q1';
            } elseif (str_contains($pStr, '-06-')) {
                $detectedQ = 'Q2';
            } elseif (str_contains($pStr, '-09-')) {
                $detectedQ = 'Q3';
            } elseif (str_contains($pStr, '-12-') || strtolower((string)($r->period_type ?? '')) === 'annual') {
                $detectedQ = 'Q4';
            }

            if ($detectedQ && isset($matrixData[$c]['years'][$y][$detectedQ])) {
                if (!$matrixData[$c]['years'][$y][$detectedQ]) {
                    $matrixData[$c]['years'][$y][$detectedQ] = true;
                    $matrixData[$c]['completed_count']++;
                }
            }
        }

        // Susun paginated matrix result
        $quarterMatrix = [
            'years' => $years,
            'quarters' => $quarters,
            'data' => array_values($matrixData),
            'pagination' => [
                'current_page' => $matrixEmitens->currentPage(),
                'last_page' => $matrixEmitens->lastPage(),
                'per_page' => $matrixEmitens->perPage(),
                'total' => $matrixEmitens->total(),
                'links' => $matrixEmitens->linkCollection()->toArray(),
            ]
        ];

        // ----------------------------------------------------
        // TAB 2: AUDIT DATABASE KEUANGAN EMITEN (LAZY LOAD)
        // ----------------------------------------------------
        $dbAuditData = [
            'stats' => [
                'total_emitens' => 0,
                'complete_emitens' => 0,
                'incomplete_emitens' => 0,
                'empty_emitens' => 0,
                'total_db_records' => 0,
            ],
            'emitens' => [
                'data' => [],
                'links' => [],
                'total' => 0,
                'current_page' => 1,
                'last_page' => 1,
                'per_page' => 15,
            ],
        ];

        if ($activeTab === 'db_audit') {
            $finGrouped = DB::table('emiten_financials')
                ->select('kode', 'year', 'quarter', 'period_type', 'period', 'updated_at')
                ->where('year', '>=', 2022)
                ->where('year', '<=', 2026)
                ->get()
                ->groupBy(function ($item) {
                    return strtoupper(trim($item->kode));
                });

            $finAllStats = DB::table('emiten_financials')
                ->select('kode', DB::raw('COUNT(*) as total_records'), DB::raw('MAX(updated_at) as last_updated'))
                ->groupBy('kode')
                ->get()
                ->keyBy(function ($item) {
                    return strtoupper(trim($item->kode));
                });

            $auditQuery = DB::table('master_stocks')
                ->select('code', 'name', 'sector', 'sub_industry', 'logo_url');

            if ($request->filled('search')) {
                $search = $request->search;
                $auditQuery->where(function($q) use ($search) {
                    $q->where('code', 'like', "%{$search}%")
                      ->orWhere('name', 'like', "%{$search}%");
                });
            }

            if ($request->filled('sector') && $request->sector !== 'all') {
                $auditQuery->where('sector', $request->sector);
            }

            $auditRawList = $auditQuery->orderBy('code', 'asc')->get();

            $auditCompleteCount = 0;
            $auditIncompleteCount = 0;
            $auditEmptyCount = 0;

            $auditedEmitens = $auditRawList->map(function ($s) use ($finGrouped, $finAllStats, &$auditCompleteCount, &$auditIncompleteCount, &$auditEmptyCount) {
                $code = strtoupper(trim($s->code));
                $records = $finGrouped->get($code, collect());
                $stat = $finAllStats->get($code);

                $baseline = [];
                for ($y = 2022; $y <= 2026; $y++) {
                    $maxQ = ($y === 2026) ? 2 : 4;
                    for ($q = 1; $q <= $maxQ; $q++) {
                        $key = "{$y}-Q{$q}";
                        $baseline[$key] = [
                            'key' => $key,
                            'label' => "{$y} Q{$q}",
                            'exists' => false,
                        ];
                    }
                }

                $foundCount = 0;
                foreach ($records as $r) {
                    $y = (int)$r->year;
                    $qStr = strtoupper(trim((string)($r->quarter ?? '')));
                    $pStr = strtoupper(trim((string)($r->period ?? '')));

                    $q = (int)$r->quarter;
                    if ($q < 1 || $q > 4) {
                        if (preg_match('/Q([1-4])/i', $qStr, $m)) {
                            $q = (int)$m[1];
                        } elseif (preg_match('/Q([1-4])/i', $pStr, $m)) {
                            $q = (int)$m[1];
                        } elseif (str_contains($pStr, '-03-')) {
                            $q = 1;
                        } elseif (str_contains($pStr, '-06-')) {
                            $q = 2;
                        } elseif (str_contains($pStr, '-09-')) {
                            $q = 3;
                        } elseif (str_contains($pStr, '-12-') || strtolower((string)($r->period_type ?? '')) === 'annual') {
                            $q = 4;
                        }
                    }
                    if ($y >= 2022 && $y <= 2026 && $q >= 1 && $q <= 4) {
                        $key = "{$y}-Q{$q}";
                        if (isset($baseline[$key]) && !$baseline[$key]['exists']) {
                            $baseline[$key]['exists'] = true;
                            $foundCount++;
                        }
                    }
                }

                $status = $foundCount === 0 ? 'empty' : ($foundCount >= 18 ? 'complete' : 'incomplete');

                if ($status === 'complete') $auditCompleteCount++;
                elseif ($status === 'incomplete') $auditIncompleteCount++;
                else $auditEmptyCount++;

                $missing = [];
                foreach ($baseline as $b) {
                    if (!$b['exists']) $missing[] = $b['label'];
                }

                $s->found_count = $foundCount;
                $s->total_expected = 18;
                $s->status = $status;
                $s->missing_periods = $missing;
                $s->total_db_records = $stat ? (int)$stat->total_records : 0;
                $s->last_updated_at = $stat ? $stat->last_updated : null;

                return $s;
            });

            if ($request->filled('audit_status') && $request->audit_status !== 'all') {
                $statusFilterVal = $request->audit_status;
                $auditedEmitens = $auditedEmitens->filter(function ($item) use ($statusFilterVal) {
                    return $item->status === $statusFilterVal;
                })->values();
            }

            $perPage = 15;
            $page = (int)($request->db_audit_page ?? 1);
            $totalAudited = $auditedEmitens->count();
            $slicedAudited = $auditedEmitens->slice(($page - 1) * $perPage, $perPage)->values();

            $dbAuditPaginated = new \Illuminate\Pagination\LengthAwarePaginator(
                $slicedAudited,
                $totalAudited,
                $perPage,
                $page,
                ['path' => route('admin.financial-ratios.index'), 'pageName' => 'db_audit_page']
            );
            $dbAuditPaginated->withQueryString();

            $dbAuditData = [
                'stats' => [
                    'total_emitens' => $auditRawList->count(),
                    'complete_emitens' => $auditCompleteCount,
                    'incomplete_emitens' => $auditIncompleteCount,
                    'empty_emitens' => $auditEmptyCount,
                    'total_db_records' => (int)DB::table('emiten_financials')->count(),
                ],
                'emitens' => $dbAuditPaginated,
            ];
        }

        // ----------------------------------------------------
        // TAB 3: SECTORS API EMITEN DATA (LAZY LOAD)
        // ----------------------------------------------------
        $sectorsData = [
            'stats' => [
                'total_stocks' => 0,
                'synced_stocks' => 0,
                'unsynced_stocks' => 0,
                'total_credits' => 0,
            ],
            'emitens' => [
                'data' => [],
                'links' => [],
                'total' => 0,
                'current_page' => 1,
                'last_page' => 1,
                'per_page' => 15,
            ],
            'sector_list' => [],
        ];

        if ($activeTab === 'sectors') {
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

            $sectorsEmitens = $sectorsQuery->orderBy('master_stocks.code', 'asc')
                ->paginate(15, ['*'], 'sectors_page')
                ->withQueryString();

            $sectorList = DB::table('master_stocks')
                ->whereNotNull('sector')
                ->distinct()
                ->pluck('sector')
                ->sort()
                ->values();

            $sectorsData = [
                'stats' => $sectorsStats,
                'emitens' => $sectorsEmitens,
                'sector_list' => $sectorList,
            ];
        }

        return Inertia::render('Admin/FinancialRatios/Index', [
            'uploads' => $uploads,
            'quarter_matrix' => $quarterMatrix,
            'stats'   => $stats,
            'active_tab' => $activeTab,
            'filters' => [
                'search' => $request->search ?? '',
                'matrix_search' => $request->matrix_search ?? '',
                'history_sub_tab' => $request->history_sub_tab ?? 'files',
                'status' => $request->status ?? 'all',
                'upload_type' => $request->upload_type ?? 'all',
                'sector' => $request->sector ?? 'all',
                'sync_status' => $request->sync_status ?? 'all',
                'audit_status' => $request->audit_status ?? 'all',
            ],
            'db_audit_data' => $dbAuditData,
            'sectors_data' => $sectorsData,
            'searched_emiten_info' => $searchedEmitenInfo,
        ]);
    }

    public function store(Request $request)
    {
        // Pastikan proses parsing XBRL/Python tidak kena timeout PHP & batas memori cukup
        if (function_exists('set_time_limit')) {
            @set_time_limit(300);
        }
        @ini_set('max_execution_time', '300');
        @ini_set('memory_limit', '1024M');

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

            // Update record riwayat jika file dengan nama sama sudah ada (tanpa menghapus file fisik di server)
            $upload = FinancialRatioUpload::updateOrCreate(
                ['filename' => $filename],
                [
                    'user_id'     => auth()->id(),
                    'file_path'   => $path,
                    'upload_type' => $initialType,
                    'status'      => 'processing',
                ]
            );

            try {
                // Dispatch job for background processing
                \App\Jobs\ProcessFinancialRatioUploadJob::dispatch(
                    $upload->id, 
                    $fullPath, 
                    $filename, 
                    $uploadTypeInput
                );
                $processedCount++;
            } catch (\Exception $e) {
                Log::error("Financial ratios dispatch error for {$filename}: " . $e->getMessage());
                $upload->update([
                    'status'      => 'failed',
                    'log_message' => "Gagal dispatch job: " . $e->getMessage(),
                ]);
                $failedFiles[] = $filename . ' (Dispatch error)';
            }
        }

        if (count($failedFiles) > 0) {
            return back()->with('success', "{$processedCount} file berhasil diproses. " . count($failedFiles) . " file gagal: " . implode('; ', $failedFiles));
        }

        return back()->with('success', "{$processedCount} file rasio keuangan berhasil diunggah dan sedang diproses di background. Silakan refresh halaman ini beberapa saat lagi untuk melihat hasilnya.");
    }

    /**
     * Memproses ulang file yang gagal (jika fisik filenya masih ada).
     */
    public function retry($id)
    {
        $upload = FinancialRatioUpload::findOrFail($id);

        if ($upload->status !== 'failed') {
            return back()->with('error', 'Hanya file dengan status failed yang bisa diproses ulang.');
        }

        if (!$upload->file_path || !\Illuminate\Support\Facades\Storage::disk('local')->exists($upload->file_path)) {
            return back()->with('error', 'File fisik sudah tidak ditemukan di server. Silakan upload ulang secara manual dari komputer Anda.');
        }

        $fullPath = \Illuminate\Support\Facades\Storage::disk('local')->path($upload->file_path);

        $upload->update([
            'status' => 'processing',
            'log_message' => 'Mencoba memproses ulang file...',
        ]);

        try {
            \App\Jobs\ProcessFinancialRatioUploadJob::dispatch(
                $upload->id, 
                $fullPath, 
                $upload->filename, 
                $upload->upload_type
            );
            return back()->with('success', 'File berhasil dijadwalkan ulang untuk diproses di background.');
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error("Retry dispatch error for {$upload->filename}: " . $e->getMessage());
            $upload->update([
                'status' => 'failed',
                'log_message' => 'Gagal retry dispatch: ' . $e->getMessage(),
            ]);
            return back()->with('error', 'Gagal menjadwalkan proses ulang: ' . $e->getMessage());
        }
    }

    /**
     * Memproses ulang SEMUA file yang berstatus failed di background.
     */
    public function retryAllFailed()
    {
        $failedUploads = FinancialRatioUpload::where('status', 'failed')->get();
        $dispatched = 0;
        $missingFiles = 0;

        foreach ($failedUploads as $upload) {
            if (!$upload->file_path || !Storage::disk('local')->exists($upload->file_path)) {
                $missingFiles++;
                continue;
            }

            $fullPath = Storage::disk('local')->path($upload->file_path);

            $upload->update([
                'status' => 'processing',
                'log_message' => 'Mencoba memproses ulang file...',
            ]);

            try {
                \App\Jobs\ProcessFinancialRatioUploadJob::dispatch(
                    $upload->id, 
                    $fullPath, 
                    $upload->filename, 
                    $upload->upload_type
                );
                $dispatched++;
            } catch (\Exception $e) {
                Log::error("Batch retry dispatch error for {$upload->filename}: " . $e->getMessage());
            }
        }

        if ($dispatched === 0 && $missingFiles > 0) {
            return back()->with('error', "{$missingFiles} file fisik tidak ditemukan di server.");
        }

        return back()->with('success', "{$dispatched} file gagal berhasil dijadwalkan ulang untuk diproses di background.");
    }

    /**
     * Export Excel Rekap Data Laporan Keuangan Missing / Belum Lengkap untuk 985 Emiten IDX.
     */
    public function exportMissing()
    {
        $stocks = DB::table('master_stocks')->select('code', 'name', 'sector', 'sub_industry')->orderBy('code')->get();
        $financials = DB::table('emiten_financials')
            ->select('kode', 'year', 'quarter', 'period')
            ->where('year', '>=', 2022)
            ->where('year', '<=', 2026)
            ->get()
            ->groupBy(function($item) { return strtoupper(trim($item->kode)); });

        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();

        // Sheet 1: Rekap Status Emiten
        $sheet1 = $spreadsheet->getActiveSheet();
        $sheet1->setTitle('Rekap Status Emiten');
        $headers1 = ['No', 'Kode Emiten', 'Nama Emiten', 'Sektor', 'Sub Industri', 'Status Data', 'Kuartal Terisi (dari 18)', 'Kuartal Kurang', 'Detail Kuartal Yang Belum Ada'];
        $col = 'A';
        foreach ($headers1 as $h) { $sheet1->setCellValue($col . '1', $h); $col++; }

        // Sheet 2: Checklist File Perlu Upload
        $sheet2 = $spreadsheet->createSheet();
        $sheet2->setTitle('Checklist File Perlu Upload');
        $headers2 = ['No', 'Kode Emiten', 'Nama Emiten', 'Tahun', 'Kuartal', 'Format Periode IDX', 'Rekomendasi Nama File Upload'];
        $col = 'A';
        foreach ($headers2 as $h) { $sheet2->setCellValue($col . '1', $h); $col++; }

        $row1 = 2; $row2 = 2; $no1 = 1; $no2 = 1;

        foreach ($stocks as $s) {
            $code = strtoupper(trim($s->code));
            $records = $financials->get($code, collect());
            $existingQuarters = [];
            foreach ($records as $r) {
                $y = (int)$r->year;
                $q = (int)$r->quarter;
                if ($q < 1 || $q > 4) {
                    if (preg_match('/Q([1-4])/i', (string)$r->quarter, $m)) $q = (int)$m[1];
                    elseif (preg_match('/Q([1-4])/i', (string)$r->period, $m)) $q = (int)$m[1];
                }
                if ($q >= 1 && $q <= 4) {
                    $existingQuarters["{$y}-Q{$q}"] = true;
                }
            }

            $missingQuarters = [];
            for ($y = 2022; $y <= 2026; $y++) {
                $maxQ = ($y === 2026) ? 2 : 4;
                for ($q = 1; $q <= $maxQ; $q++) {
                    $key = "{$y}-Q{$q}";
                    if (!isset($existingQuarters[$key])) {
                        $roman = ['I', 'II', 'III', 'Tahunan'][$q - 1];
                        $qLabel = ['Q1', 'Q2', 'Q3', 'Q4 (Tahunan)'][$q - 1];
                        $filename = "FinancialStatement-{$y}-{$roman}-{$code}.xlsx";

                        $missingQuarters[] = "{$y} Q{$q}";

                        $sheet2->setCellValue('A' . $row2, $no2++);
                        $sheet2->setCellValue('B' . $row2, $code);
                        $sheet2->setCellValue('C' . $row2, $s->name);
                        $sheet2->setCellValue('D' . $row2, $y);
                        $sheet2->setCellValue('E' . $row2, $qLabel);
                        $sheet2->setCellValue('F' . $row2, $roman);
                        $sheet2->setCellValue('G' . $row2, $filename);
                        $row2++;
                    }
                }
            }

            $filledCount = count($existingQuarters);
            $missingCount = count($missingQuarters);
            $status = 'Lengkap (18/18)';
            if ($filledCount === 0) $status = 'Kosong (0/18)';
            elseif ($missingCount > 0) $status = "Belum Lengkap ({$filledCount}/18)";

            $sheet1->setCellValue('A' . $row1, $no1++);
            $sheet1->setCellValue('B' . $row1, $code);
            $sheet1->setCellValue('C' . $row1, $s->name);
            $sheet1->setCellValue('D' . $row1, $s->sector ?? '-');
            $sheet1->setCellValue('E' . $row1, $s->sub_industry ?? '-');
            $sheet1->setCellValue('F' . $row1, $status);
            $sheet1->setCellValue('G' . $row1, $filledCount);
            $sheet1->setCellValue('H' . $row1, $missingCount);
            $sheet1->setCellValue('I' . $row1, implode(', ', $missingQuarters));
            $row1++;
        }

        foreach (range('A', 'I') as $c) $sheet1->getColumnDimension($c)->setAutoSize(true);
        foreach (range('A', 'G') as $c) $sheet2->getColumnDimension($c)->setAutoSize(true);

        $fileName = 'Audit_Laporan_Keuangan_Missing_Avenir_' . date('Ymd_His') . '.xlsx';
        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
        
        return response()->streamDownload(function() use ($writer) {
            $writer->save('php://output');
        }, $fileName, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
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
            'annual_financials' => $this->normalizeAndDeduplicateFinancials($annualFinancials, 'Annual'),
            'quarterly_financials' => $this->normalizeAndDeduplicateFinancials($quarterlyFinancials, 'Quarterly'),
            'logs' => $logs,
        ]);
    }

    /**
     * Normalisasi nominal angka ke Full IDR dan hilangkan duplikasi periode kuartal/tahun.
     */
    private function normalizeAndDeduplicateFinancials($records, string $type = 'Quarterly')
    {
        if (empty($records) || (is_object($records) && $records->isEmpty())) {
            return [];
        }

        $getUsdRate = function ($year, $quarter = null, $period = null) {
            return \App\Services\FinancialScalingService::getHistoricalUsdRate((int)$year, $quarter, $period);
        };

        $fields = [
            'revenue', 'gross_profit', 'operating_profit', 'ebitda', 'profit_before_tax',
            'net_profit', 'net_profit_parent', 'total_assets', 'cash_and_equivalents',
            'receivables', 'inventory', 'current_assets', 'non_current_assets',
            'total_liabilities', 'short_term_liabilities', 'long_term_liabilities',
            'interest_bearing_debt', 'total_equity', 'operating_cash_flow',
            'investing_cash_flow', 'financing_cash_flow', 'capex', 'free_cash_flow',
            'depreciation', 'interest_expense'
        ];

        $grouped = [];

        foreach ($records as $r) {
            $year = $r->year ?? (isset($r->period) && strlen($r->period) >= 4 ? substr($r->period, 0, 4) : '2026');
            $p = strtoupper(trim((string)($r->period ?? $r->quarter ?? '')));

            if ($type === 'Annual') {
                $q = 'FY';
            } else {
                $q = 'Q1';
                if (str_contains($p, 'Q1') || str_contains($p, '-03-')) $q = 'Q1';
                elseif (str_contains($p, 'Q2') || str_contains($p, '-06-')) $q = 'Q2';
                elseif (str_contains($p, 'Q3') || str_contains($p, '-09-')) $q = 'Q3';
                elseif (str_contains($p, 'Q4') || str_contains($p, '-12-') || str_contains($p, 'FY')) $q = 'Q4';
            }

            $key = "{$year}_{$q}";

            $curr = strtolower((string)($r->currency ?? 'IDR'));
            $isUsd = str_contains($curr, 'usd') || str_contains($curr, 'dollar');
            $unit = strtolower((string)($r->unit ?? ''));

            $score = 0;
            if (!$isUsd) $score += 20;
            if ($unit === 'billion' || $unit === 'trillion') $score += 15;
            if (!empty($r->quarter)) $score += 10;
            if (isset($r->revenue) && (float)$r->revenue > 1e6) $score += 10;

            if (!isset($grouped[$key]) || $score > $grouped[$key]['score']) {
                $grouped[$key] = [
                    'record' => $r,
                    'year' => $year,
                    'quarter' => $q,
                    'score' => $score
                ];
            }
        }

        $result = [];

        foreach ($grouped as $item) {
            $r = clone $item['record'];
            $year = $item['year'];
            $q = $item['quarter'];

            $r->period = $q;
            if ($type === 'Quarterly') {
                $r->quarter = $q;
            }

            $curr = strtolower((string)($r->currency ?? 'IDR'));
            $isUsd = str_contains($curr, 'usd') || str_contains($curr, 'dollar');
            $unit = strtolower((string)($r->unit ?? ''));
            $rate = $isUsd ? $getUsdRate($year) : 1.0;

            foreach ($fields as $f) {
                if (isset($r->$f) && $r->$f !== null && $r->$f !== '') {
                    $num = (float)$r->$f;
                    if ($num == 0) {
                        $r->$f = 0;
                        continue;
                    }
                    $abs = abs($num);

                    if ($isUsd) {
                        if ($abs < 1e6) {
                            $fullUsd = $num * 1e6;
                        } else {
                            $fullUsd = $num;
                        }
                        $r->$f = round($fullUsd * $rate);
                    } else {
                        if ($unit === 'billion') {
                            $r->$f = ($abs < 1e8) ? round($num * 1e9) : round($num);
                        } elseif ($unit === 'million') {
                            $r->$f = ($abs < 1e8) ? round($num * 1e6) : round($num);
                        } elseif ($abs < 1e4 && $abs > 0) {
                            $r->$f = round($num * 1e9);
                        } elseif ($abs >= 1e4 && $abs < 1e8) {
                            $r->$f = round($num * 1e6);
                        } else {
                            $r->$f = round($num);
                        }
                    }
                }
            }

            $kode = strtoupper(trim($r->kode ?? $r->symbol ?? ''));
            if (!empty($kode) && !isset($masterSharesMap[$kode])) {
                $mStock = \Illuminate\Support\Facades\DB::table('master_stocks')->where('code', $kode)->first();
                $sCount = (float)($mStock?->shares_outstanding ?? 0);
                if ($sCount <= 0 && !empty($mStock?->market_cap) && !empty($mStock?->last_price) && (float)$mStock->last_price > 0) {
                    $sCount = round((float)$mStock->market_cap / (float)$mStock->last_price);
                }
                $masterSharesMap[$kode] = $sCount > 0 ? $sCount : null;
            }

            $shares = (isset($r->shares_outstanding) && (float)$r->shares_outstanding > 0)
                ? (float)$r->shares_outstanding
                : ($masterSharesMap[$kode] ?? null);

            if ($shares) {
                $r->shares_outstanding = $shares;
            }

            if (isset($r->eps) && $r->eps !== null && $r->eps !== '' && (float)$r->eps != 0) {
                $r->eps = round((float)$r->eps * ($isUsd ? $rate : 1.0), 2);
            } elseif (!empty($r->shares_outstanding) && (float)$r->shares_outstanding > 0 && (isset($r->net_profit_parent) || isset($r->net_profit))) {
                $netP = (float)($r->net_profit_parent ?? $r->net_profit);
                $r->eps = round($netP / (float)$r->shares_outstanding, 2);
            }

            if (isset($r->bvps) && $r->bvps !== null && $r->bvps !== '' && (float)$r->bvps != 0) {
                $r->bvps = round((float)$r->bvps * ($isUsd ? $rate : 1.0), 2);
            } elseif (!empty($r->shares_outstanding) && (float)$r->shares_outstanding > 0 && !empty($r->total_equity)) {
                $r->bvps = round((float)$r->total_equity / (float)$r->shares_outstanding, 2);
            }

            $r->currency = 'IDR';
            $r->unit = 'full';

            $result[] = $r;
        }

        usort($result, function ($a, $b) use ($type) {
            if ($a->year != $b->year) return (int)$b->year <=> (int)$a->year;
            if ($type === 'Quarterly') {
                return strcmp((string)$b->quarter, (string)$a->quarter);
            }
            return 0;
        });

        return $result;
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
                if ($request->wantsJson() || $request->ajax()) {
                    return response()->json(['success' => false, 'message' => 'Kode ticker emiten wajib diisi.'], 400);
                }
                return back()->with('error', 'Kode ticker emiten wajib diisi.');
            }

            try {
                $count = $sectorsService->syncCompanyFinancials($code);
                if ($count > 0) {
                    RebuildTerminalDataJob::dispatch("sectors_sync_{$code}");
                    if ($request->wantsJson() || $request->ajax()) {
                        $detailRes = $this->sectorsEmitenDetail($code);
                        return response()->json([
                            'success' => true,
                            'message' => "Berhasil sync data keuangan 5 tahun untuk emiten {$code} ({$count} data laporan diperbarui)!",
                            'detail' => $detailRes->getData(),
                        ]);
                    }
                    return back()->with('success', "Berhasil sync data keuangan 5 tahun untuk emiten {$code} ({$count} data laporan diperbarui) & dataset Avenir Terminal telah diperbarui!");
                }
                if ($request->wantsJson() || $request->ajax()) {
                    return response()->json(['success' => false, 'message' => "Gagal menarik data atau data tidak ditemukan di API Sectors."], 404);
                }
                return back()->with('error', "Gagal menarik data keuangan untuk {$code} atau data tidak ditemukan di API Sectors.");
            } catch (\Throwable $e) {
                Log::error("syncSectorsEmiten error for {$code}: " . $e->getMessage());
                if ($request->wantsJson() || $request->ajax()) {
                    return response()->json(['success' => false, 'message' => "Error sync: " . $e->getMessage()], 500);
                }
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
                RebuildTerminalDataJob::dispatch('sectors_sync_batch');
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

<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\EodUpload;
use App\Imports\StockSummaryImport;
use Maatwebsite\Excel\Facades\Excel;
use App\Services\SectorsApiService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;

class EodUploadController extends Controller
{
    public function index(Request $request)
    {
        $activeTab = $request->query('active_tab', 'eod');

        // EOD Uploads Query
        $eodQuery = EodUpload::with('user')->orderBy('created_at', 'desc');

        if ($activeTab === 'eod') {
            if ($request->filled('search')) {
                $search = $request->search;
                $eodQuery->where(function($q) use ($search) {
                    $q->where('filename', 'like', "%{$search}%")
                      ->orWhere('status', 'like', "%{$search}%")
                      ->orWhere('trading_date', 'like', "%{$search}%");
                });
            }

            if ($request->filled('status') && $request->status !== 'all') {
                $eodQuery->where('status', $request->status);
            }
        }

        $uploads = $eodQuery->paginate(10, ['*'], 'page')->withQueryString();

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

        return inertia('Admin/EodUpload/Index', [
            'uploads' => $uploads,
            'active_tab' => $activeTab,
            'filters' => [
                'search' => $request->search ?? '',
                'status' => $request->status ?? 'all',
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
            'files' => 'required|array',
            'files.*' => 'required|mimes:xlsx,xls,csv|max:10240',
        ]);

        $files = $request->file('files');
        $processedCount = 0;
        $failedFiles = [];

        foreach ($files as $file) {
            $filename = $file->getClientOriginalName();
            
            // Extract date YYYYMMDD from filename
            if (preg_match('/\d{8}/', $filename, $matches)) {
                $dateString = $matches[0];
                // Convert YYYYMMDD to Y-m-d
                $tradingDate = substr($dateString, 0, 4) . '-' . substr($dateString, 4, 2) . '-' . substr($dateString, 6, 2);
            } else {
                $failedFiles[] = $filename . ' (Tidak ada format tanggal YYYYMMDD pada nama file)';
                continue;
            }
            
            $path = $file->store('eod-uploads');

            $upload = EodUpload::create([
                'user_id' => auth()->id(),
                'filename' => $filename,
                'file_path' => $path,
                'trading_date' => $tradingDate,
                'status' => 'processing',
            ]);

            Excel::import(new StockSummaryImport($upload), $path);
            $processedCount++;
        }

        if (count($failedFiles) > 0) {
            return back()->with('success', "$processedCount file sedang diproses. Gagal memproses " . count($failedFiles) . " file: " . implode(', ', $failedFiles));
        }

        return back()->with('success', "$processedCount file EOD berhasil diunggah dan sedang diproses di latar belakang.");
    }

    public function update(Request $request, $id)
    {
        $upload = EodUpload::findOrFail($id);

        if (!auth()->user()->hasRole('admin') && $upload->user_id !== auth()->id()) {
            abort(403, 'Unauthorized action.');
        }

        $request->validate([
            'trading_date' => 'required|date',
            'status' => 'required|string|in:pending,processing,completed,failed',
        ]);

        $upload->update([
            'trading_date' => $request->trading_date,
            'status' => $request->status,
        ]);

        return back()->with('success', 'Data riwayat EOD Upload berhasil diperbarui.');
    }

    public function destroy($id)
    {
        $upload = EodUpload::findOrFail($id);

        if (!auth()->user()->hasRole('admin') && $upload->user_id !== auth()->id()) {
            abort(403, 'Unauthorized action.');
        }

        if ($upload->file_path && Storage::exists($upload->file_path)) {
            Storage::delete($upload->file_path);
        }

        $upload->delete();

        return back()->with('success', 'Riwayat upload EOD berhasil dihapus.');
    }

    public function bulkDestroy(Request $request)
    {
        $request->validate([
            'ids' => 'required|array',
            'ids.*' => 'exists:eod_uploads,id',
        ]);

        $query = EodUpload::whereIn('id', $request->ids);
        if (!auth()->user()->hasRole('admin')) {
            $query->where('user_id', auth()->id());
        }
        $uploads = $query->get();

        foreach ($uploads as $upload) {
            if ($upload->file_path && Storage::exists($upload->file_path)) {
                Storage::delete($upload->file_path);
            }
            $upload->delete();
        }

        return back()->with('success', count($uploads) . ' riwayat upload EOD berhasil dihapus.');
    }

    public function reprocess($id)
    {
        $upload = EodUpload::findOrFail($id);

        if (!auth()->user()->hasRole('admin') && $upload->user_id !== auth()->id()) {
            abort(403, 'Unauthorized action.');
        }

        if (!$upload->file_path || !Storage::exists($upload->file_path)) {
            return back()->with('error', 'File fisik Excel tidak ditemukan di server.');
        }

        $upload->update([
            'status' => 'processing',
            'error_message' => null,
            'processed_rows' => 0,
        ]);

        Excel::import(new StockSummaryImport($upload), $upload->file_path);

        return back()->with('success', 'Proses ulang file EOD berhasil dijalankan.');
    }

    /**
     * Trigger manual kalkulasi 29 Screener Watchlist dari Admin Panel
     */
    public function recalculateWatchlist()
    {
        try {
            \Illuminate\Support\Facades\Artisan::call('watchlist:calculate');
            return back()->with('success', 'Kalkulasi 29 Screener Watchlist berhasil diperbarui!');
        } catch (\Throwable $e) {
            return back()->with('error', 'Gagal memproses Watchlist: ' . $e->getMessage());
        }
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
            ->where('provider', 'sectors_app')
            ->where('endpoint', 'like', "%{$cleanSymbol}%")
            ->orderBy('id', 'desc')
            ->take(10)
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
                        if (function_exists('exec')) {
                            @exec('php ' . base_path('artisan') . ' terminal:build-data > /dev/null 2>&1 &');
                        } else {
                            Artisan::call('terminal:build-data');
                        }
                    } catch (\Throwable $t) {
                        Log::error("Failed to build terminal data after sync {$code}: " . $t->getMessage());
                    }
                    return back()->with('success', "Berhasil sync data keuangan 5 tahun untuk emiten {$code} ({$count} data laporan diperbarui). Dataset Avenir Terminal sedang diperbarui di background.");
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
                    if (function_exists('exec')) {
                        @exec('php ' . base_path('artisan') . ' terminal:build-data > /dev/null 2>&1 &');
                    } else {
                        Artisan::call('terminal:build-data');
                    }
                } catch (\Throwable $t) {}
                $output = Artisan::output();
                return back()->with('success', "Proses Batch Sync Hemat Token selesai! Output: " . trim($output));
            } catch (\Throwable $e) {
                Log::error("syncSectorsEmiten batch error: " . $e->getMessage());
                return back()->with('error', "Error batch sync: " . $e->getMessage());
            }
        }

        return back()->with('error', 'Tipe sync tidak valid.');
    }
}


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
use Illuminate\Support\Facades\Storage;

class EodUploadController extends Controller
{
    public function index(Request $request)
    {
        $activeTab = $request->query('active_tab', 'eod');
        if ($activeTab === 'sectors') {
            $activeTab = 'api';
        }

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

        // Stats & Data Completeness Audit summary
        $totalStocks = DB::table('master_stocks')->count();
        $hasOwnershipTable = DB::getSchemaBuilder()->hasTable('ownership_data');

        $stocksWithEod = DB::table('master_stocks')
            ->whereExists(function($q) {
                $q->select(DB::raw(1))
                  ->from('stock_prices')
                  ->whereColumn('stock_prices.kode', 'master_stocks.code');
            })->count();

        $syncedStocks = DB::table('master_stocks')
            ->whereExists(function($q) {
                $q->select(DB::raw(1))
                  ->from('emiten_financials')
                  ->whereColumn('emiten_financials.kode', 'master_stocks.code');
            })->count();

        $stocksWithOwnership = DB::table('master_stocks')
            ->where(function($query) {
                if (DB::getSchemaBuilder()->hasTable('ownership_entities')) {
                    $query->orWhereExists(function($q) {
                        $q->select(DB::raw(1))
                          ->from('ownership_entities')
                          ->whereColumn('ownership_entities.ticker', 'master_stocks.code');
                    });
                }
                if (DB::getSchemaBuilder()->hasTable('ownership_manual_inputs')) {
                    $query->orWhereExists(function($q) {
                        $q->select(DB::raw(1))
                          ->from('ownership_manual_inputs')
                          ->whereColumn('ownership_manual_inputs.ticker', 'master_stocks.code');
                    });
                }
                if (DB::getSchemaBuilder()->hasTable('ownership_snapshots')) {
                    $query->orWhereExists(function($q) {
                        $q->select(DB::raw(1))
                          ->from('ownership_snapshots')
                          ->whereNotNull('file_path');
                    });
                }
            })->count();

        $completeStocks = DB::table('master_stocks')
            ->whereExists(function($q) {
                $q->select(DB::raw(1))
                  ->from('stock_prices')
                  ->whereColumn('stock_prices.kode', 'master_stocks.code');
            })
            ->whereExists(function($q) {
                $q->select(DB::raw(1))
                  ->from('emiten_financials')
                  ->whereColumn('emiten_financials.kode', 'master_stocks.code');
            })->count();

        $totalPricesRows = DB::table('stock_prices')->count();
        $totalCredits = (int) DB::table('api_sync_logs')
            ->where('provider', 'sectors_app')
            ->sum('credits_used');

        $sectorsStats = [
            'total_stocks' => $totalStocks,
            'stocks_with_eod' => $stocksWithEod,
            'synced_stocks' => $syncedStocks,
            'stocks_with_ownership' => $stocksWithOwnership,
            'complete_stocks' => $completeStocks,
            'incomplete_stocks' => max(0, $totalStocks - $completeStocks),
            'unsynced_stocks' => max(0, $totalStocks - $syncedStocks),
            'total_prices_rows' => $totalPricesRows,
            'total_credits' => $totalCredits,
        ];

        $selects = [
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
            DB::raw("(SELECT MAX(updated_at) FROM emiten_financials WHERE emiten_financials.kode = master_stocks.code) as last_synced_at"),
            DB::raw("(SELECT MAX(date) FROM stock_prices WHERE stock_prices.kode = master_stocks.code) as last_eod_date"),
            DB::raw("(SELECT COUNT(*) FROM stock_prices WHERE stock_prices.kode = master_stocks.code) as eod_rows_count"),
            DB::raw("(SELECT MAX(period) FROM emiten_financials WHERE emiten_financials.kode = master_stocks.code) as last_financial_period"),
            DB::raw("(SELECT (SELECT COUNT(*) FROM ownership_entities WHERE ownership_entities.ticker = master_stocks.code) + (SELECT COUNT(*) FROM ownership_manual_inputs WHERE ownership_manual_inputs.ticker = master_stocks.code) + (SELECT COUNT(*) FROM ownership_snapshots WHERE file_path IS NOT NULL LIMIT 1)) as ownership_count"),
            DB::raw("(SELECT MAX(period_date) FROM ownership_snapshots WHERE file_path IS NOT NULL) as last_ownership_date")
        ];

        $sectorsQuery = DB::table('master_stocks')->select($selects);

        if ($activeTab === 'excel' || $activeTab === 'api') {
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

            if ($request->filled('data_status') && $request->data_status !== 'all') {
                $ds = $request->data_status;
                if ($ds === 'complete') {
                    $sectorsQuery->whereExists(function($q) {
                        $q->select(DB::raw(1))->from('stock_prices')->whereColumn('stock_prices.kode', 'master_stocks.code');
                    })->whereExists(function($q) {
                        $q->select(DB::raw(1))->from('emiten_financials')->whereColumn('emiten_financials.kode', 'master_stocks.code');
                    });
                } elseif ($ds === 'missing_eod') {
                    $sectorsQuery->whereNotExists(function($q) {
                        $q->select(DB::raw(1))->from('stock_prices')->whereColumn('stock_prices.kode', 'master_stocks.code');
                    });
                } elseif ($ds === 'missing_financials') {
                    $sectorsQuery->whereNotExists(function($q) {
                        $q->select(DB::raw(1))->from('emiten_financials')->whereColumn('emiten_financials.kode', 'master_stocks.code');
                    });
                } elseif ($ds === 'missing_ownership' && $hasOwnershipTable) {
                    $sectorsQuery->whereNotExists(function($q) {
                        $q->select(DB::raw(1))->from('ownership_data')->whereColumn('ownership_data.kode', 'master_stocks.code');
                    });
                } elseif ($ds === 'incomplete') {
                    $sectorsQuery->where(function($q) use ($hasOwnershipTable) {
                        $q->whereNotExists(function($q2) {
                            $q2->select(DB::raw(1))->from('stock_prices')->whereColumn('stock_prices.kode', 'master_stocks.code');
                        })
                        ->orWhereNotExists(function($q2) {
                            $q2->select(DB::raw(1))->from('emiten_financials')->whereColumn('emiten_financials.kode', 'master_stocks.code');
                        });
                        if ($hasOwnershipTable) {
                            $q->orWhereNotExists(function($q2) {
                                $q2->select(DB::raw(1))->from('ownership_data')->whereColumn('ownership_data.kode', 'master_stocks.code');
                            });
                        }
                    });
                }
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

        // ----------------------------------------------------
        // TAB 3: BROKER SUMMARY (EMITEN-BASED AGGREGATION)
        // ----------------------------------------------------
        $totalMasterStocks = DB::table('master_stocks')->count();
        $brokerDaysSub = DB::table('broker_summaries')
            ->select('kode', DB::raw('COUNT(DISTINCT date) as days'))
            ->groupBy('kode');

        $brokerStatsRaw = DB::table('master_stocks')
            ->leftJoinSub($brokerDaysSub, 'b_days', function($join) {
                $join->on('master_stocks.code', '=', 'b_days.kode');
            })
            ->selectRaw('
                COUNT(*) as total_stocks,
                COUNT(CASE WHEN b_days.days >= 200 THEN 1 END) as complete_stocks,
                COUNT(CASE WHEN b_days.days > 0 AND b_days.days < 200 THEN 1 END) as partial_stocks,
                COUNT(CASE WHEN b_days.days IS NULL OR b_days.days = 0 THEN 1 END) as empty_stocks
            ')
            ->first();

        $invezgoLogUsed = (int) DB::table('api_sync_logs')
            ->where('provider', 'invezgo')
            ->whereMonth('created_at', now()->month)
            ->whereYear('created_at', now()->year)
            ->sum('credits_used');

        $invezgoUsedThisMonth = $invezgoLogUsed;

        // Fallback: hitung data bursa berdasarkan tanggal transaksi (date) di bulan berjalan
        if ($invezgoUsedThisMonth === 0) {
            $invezgoUsedThisMonth = (int) DB::table('broker_summaries')
                ->where('date', '>=', now()->startOfMonth()->toDateString())
                ->where('date', '<=', now()->endOfMonth()->toDateString())
                ->select('kode', 'date')
                ->distinct()
                ->count();
        }

        $invezgoMonthlyLimit = 30000;
        $invezgoRemaining    = max(0, $invezgoMonthlyLimit - $invezgoUsedThisMonth);

        $brokerStats = [
            'total_stocks' => (int)($brokerStatsRaw->total_stocks ?? $totalMasterStocks),
            'complete_stocks' => (int)($brokerStatsRaw->complete_stocks ?? 0),
            'partial_stocks' => (int)($brokerStatsRaw->partial_stocks ?? 0),
            'empty_stocks' => (int)($brokerStatsRaw->empty_stocks ?? 0),
            'total_rows' => (int)DB::table('broker_summaries')->count(),
            'all_market_rows' => (int)DB::table('broker_summaries')->count(),
            'rg_market_rows'  => (int)DB::table('broker_summaries')->where(function($q) { $q->where('market', 'RG')->orWhereNull('market')->orWhere('market', ''); })->count(),
            'ng_market_rows'  => (int)DB::table('broker_summaries')->where('market', 'NG')->count(),
            'tn_market_rows'  => (int)DB::table('broker_summaries')->where('market', 'TN')->count(),
            'invezgo_used_this_month' => $invezgoUsedThisMonth,
            'invezgo_monthly_limit'    => $invezgoMonthlyLimit,
            'invezgo_remaining'        => $invezgoRemaining,
        ];

        $brokerAggSub = DB::table('broker_summaries')
            ->select(
                'kode',
                DB::raw('COUNT(DISTINCT date) as trading_days'),
                DB::raw('COUNT(*) as total_rows'),
                DB::raw('MIN(date) as min_date'),
                DB::raw('MAX(date) as max_date'),
                DB::raw('SUM(buy_value) as total_buy_val'),
                DB::raw('SUM(sell_value) as total_sell_val'),
                DB::raw('MAX(updated_at) as last_updated')
            )
            ->groupBy('kode');

        $brokerQuery = DB::table('master_stocks')
            ->leftJoinSub($brokerAggSub, 'bs', function($join) {
                $join->on('master_stocks.code', '=', 'bs.kode');
            })
            ->select(
                'master_stocks.code',
                'master_stocks.name as stock_name',
                'master_stocks.sector as stock_sector',
                'master_stocks.sub_industry',
                'master_stocks.logo_url',
                DB::raw('COALESCE(bs.trading_days, 0) as trading_days'),
                DB::raw('COALESCE(bs.total_rows, 0) as total_rows'),
                'bs.min_date',
                'bs.max_date',
                DB::raw('COALESCE(bs.total_buy_val, 0) as total_buy_val'),
                DB::raw('COALESCE(bs.total_sell_val, 0) as total_sell_val'),
                'bs.last_updated',
                DB::raw("CASE 
                    WHEN COALESCE(bs.trading_days, 0) >= 200 THEN 'complete'
                    WHEN COALESCE(bs.trading_days, 0) > 0 THEN 'partial'
                    ELSE 'empty'
                END as status_kelengkapan")
            );

        if ($activeTab === 'broker') {
            if ($request->filled('search')) {
                $bSearch = $request->search;
                $brokerQuery->where(function($q) use ($bSearch) {
                    $q->where('master_stocks.code', 'like', "%{$bSearch}%")
                      ->orWhere('master_stocks.name', 'like', "%{$bSearch}%");
                });
            }

            if ($request->filled('sector') && $request->sector !== 'all') {
                $brokerQuery->where('master_stocks.sector', $request->sector);
            }

            if ($request->filled('broker_status') && $request->broker_status !== 'all') {
                if ($request->broker_status === 'complete') {
                    $brokerQuery->whereRaw('COALESCE(bs.trading_days, 0) >= 200');
                } elseif ($request->broker_status === 'partial') {
                    $brokerQuery->whereRaw('COALESCE(bs.trading_days, 0) > 0 AND COALESCE(bs.trading_days, 0) < 200');
                } elseif ($request->broker_status === 'empty') {
                    $brokerQuery->whereRaw('COALESCE(bs.trading_days, 0) = 0');
                }
            }
        }

        $brokerQuery->orderByDesc('trading_days')->orderBy('master_stocks.code', 'asc');
        $brokerEmitens = $brokerQuery->paginate(15, ['*'], 'broker_page')->withQueryString();

        if ($activeTab === 'broker' && $brokerEmitens->currentPage() > $brokerEmitens->lastPage() && $brokerEmitens->lastPage() > 0) {
            return redirect()->route('admin.eod-uploads.index', array_merge($request->query(), ['broker_page' => 1]));
        }

        return inertia('Admin/EodUpload/Index', [
            'uploads' => $uploads,
            'active_tab' => $activeTab,
            'filters' => [
                'search' => $request->search ?? '',
                'status' => $request->status ?? 'all',
                'sector' => $request->sector ?? 'all',
                'sync_status' => $request->sync_status ?? 'all',
                'data_status' => $request->data_status ?? 'all',
                'broker_status' => $request->broker_status ?? 'all',
            ],
            'sectors_data' => [
                'stats' => $sectorsStats,
                'emitens' => $sectorsEmitens,
                'sector_list' => $sectorList,
            ],
            'broker_data' => $brokerEmitens,
            'broker_stats' => $brokerStats,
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

        // Details of EOD prices collected from Excel imports
        $eodPricesQuery = DB::table('stock_prices')->where('kode', $cleanSymbol);
        $eodCount = $eodPricesQuery->count();
        $latestTradingDate = $eodPricesQuery->max('date');
        $earliestTradingDate = $eodPricesQuery->min('date');
        $recentEodPrices = DB::table('stock_prices')
            ->where('kode', $cleanSymbol)
            ->orderBy('date', 'desc')
            ->take(15)
            ->get(['date', 'open', 'high', 'low', 'close', 'volume', 'value', 'foreign_buy', 'foreign_sell', 'foreign_net', 'source']);

        // Details of Ownership data collected from KSEI Excel imports
        $ownershipCount = 0;
        $latestOwnershipDate = null;

        if (DB::getSchemaBuilder()->hasTable('ownership_entities')) {
            $ownershipCount += DB::table('ownership_entities')->where('ticker', $cleanSymbol)->count();
        }
        if (DB::getSchemaBuilder()->hasTable('ownership_manual_inputs')) {
            $ownershipCount += DB::table('ownership_manual_inputs')->where('ticker', $cleanSymbol)->count();
        }
        if (DB::getSchemaBuilder()->hasTable('ownership_data')) {
            $ownershipCount += DB::table('ownership_data')->where('kode', $cleanSymbol)->count();
        }

        $latestSnapshot = DB::table('ownership_snapshots')
            ->whereNotNull('file_path')
            ->orderBy('id', 'desc')
            ->first();

        if ($latestSnapshot) {
            $latestOwnershipDate = $latestSnapshot->period_date ?? $latestSnapshot->created_at;
            if ($ownershipCount === 0 && \Illuminate\Support\Facades\Storage::disk('public')->exists($latestSnapshot->file_path)) {
                try {
                    $jsonContent = \Illuminate\Support\Facades\Storage::disk('public')->get($latestSnapshot->file_path);
                    $json = json_decode($jsonContent, true);
                    if (isset($json['audits']["E:{$cleanSymbol}"]) || isset($json['insiderData']['snapshots'][0]['issuers'][$cleanSymbol])) {
                        $ownershipCount = 1;
                    }
                } catch (\Throwable $t) {}
            }
        }

        // Applied frontend pages mapping for clear user-friendly explanation
        $appliedPages = [
            [
                'name' => 'Avenir Terminal (FA & FS)',
                'route_path' => '/desk-brief/terminal?emiten=' . $cleanSymbol,
                'badge' => 'Terminal Modul FA, FS, TA, TX, FL',
                'description' => 'Kartu Nilai Intrinsik DCF/DDM, Grafik Laba Rugi, Neraca, Arus Kas (CFO/CFI/CFF), Deret Candlestick, & Regular Foreign Flow.',
                'status' => 'Active',
            ],
            [
                'name' => 'Watchlist Intelligence',
                'route_path' => '/watchlist',
                'badge' => '29 Screener Otomatis',
                'description' => 'Disupply langsung untuk kalkulasi 29 screener otomatis (Spike Volume, Net Foreign Accumulation, PER/PBV Valuation, 52-W Range).',
                'status' => 'Active',
            ],
            [
                'name' => 'Desk Brief Intelligence',
                'route_path' => '/desk-brief',
                'badge' => 'Panel 4, 5, 6 & 7 (RRG)',
                'description' => 'Memberikan basis masukan untuk Siklus Makro (Panel 4b), Confluence Signal (Panel 5), dan Sector Rotation RRG (Panel 7).',
                'status' => 'Active',
            ],
            [
                'name' => 'Ownership Intelligence',
                'route_path' => '/desk-brief/ownership-intelligence',
                'badge' => 'Visualisasi Jaringan KSEI',
                'description' => 'Menyajikan struktur pemegang saham ≥5%, kepemilikan lokal vs asing, dan diagram jaringan kepemilikan institusi.',
                'status' => 'Active',
            ],
        ];

        $missingComponents = [];
        if ($eodCount === 0) $missingComponents[] = 'EOD Stock Summary Excel';
        if (($annualFinancials->count() + $quarterlyFinancials->count()) === 0) $missingComponents[] = 'Laporan Keuangan (XBRL)';
        if ($ownershipCount === 0) $missingComponents[] = 'Data Kepemilikan KSEI';

        $auditSummary = [
            'is_eod_complete' => $eodCount > 0,
            'is_financial_complete' => ($annualFinancials->count() + $quarterlyFinancials->count()) > 0,
            'is_ownership_complete' => $ownershipCount > 0,
            'is_overall_complete' => count($missingComponents) === 0,
            'missing_components' => $missingComponents,
            'status_label' => count($missingComponents) === 0 ? 'LENGKAP' : (count($missingComponents) === 3 ? 'KOSONG' : 'PARSIAL / KURANG DATA'),
        ];

        return response()->json([
            'stock' => $stock,
            'audit_summary' => $auditSummary,
            'annual_financials' => $this->normalizeAndDeduplicateFinancials($annualFinancials, 'Annual'),
            'quarterly_financials' => $this->normalizeAndDeduplicateFinancials($quarterlyFinancials, 'Quarterly'),
            'eod_summary' => [
                'total_rows' => $eodCount,
                'latest_date' => $latestTradingDate,
                'earliest_date' => $earliestTradingDate,
                'recent_prices' => $recentEodPrices,
            ],
            'ownership_summary' => [
                'total_rows' => $ownershipCount,
                'latest_date' => $latestOwnershipDate,
            ],
            'applied_frontend_pages' => $appliedPages,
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

        $getUsdRate = function ($year) {
            $y = (int)$year;
            if ($y >= 2025) return 16000.0;
            if ($y === 2024) return 15800.0;
            if ($y === 2023) return 15400.0;
            if ($y === 2022) return 15000.0;
            return 14500.0;
        };

        $fields = [
            'revenue', 'gross_profit', 'operating_profit', 'ebitda', 'profit_before_tax',
            'net_profit', 'net_profit_parent', 'total_assets', 'cash_and_equivalents',
            'receivables', 'inventory', 'current_assets', 'non_current_assets',
            'total_liabilities', 'short_term_liabilities', 'long_term_liabilities',
            'interest_bearing_debt', 'total_equity', 'operating_cash_flow',
            'investing_cash_flow', 'financing_cash_flow', 'capex', 'free_cash_flow'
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
                        if ($abs < 1e6 && $abs > 50) {
                            $fullUsd = $num * 1e3;
                        } elseif ($abs <= 50) {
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
                        } elseif ($abs < 1e6 && $abs >= 100) {
                            $r->$f = round($num * 1e9);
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

    /**
     * Upload Data Kepemilikan KSEI (.txt / .csv / .xlsx) secara langsung dari Pusat Koleksi Data
     */
    public function uploadKseiFile(Request $request)
    {
        $request->validate([
            'ksei_file' => 'required|file',
            'period_date' => 'nullable|date',
        ]);

        try {
            $file = $request->file('ksei_file');
            $originalName = $file->getClientOriginalName();
            $timePrefix = time();
            
            $path = $file->storeAs('ownership_excel', 'ksei_direct_' . $timePrefix . '_' . $originalName, 'local');

            $snapshotId = DB::table('ownership_snapshots')->insertGetId([
                'period_date' => $request->period_date ?: date('Y-m-d'),
                'snapshot_type' => 'Direct Upload KSEI',
                'files_summary' => 'Direct KSEI Upload: ' . $originalName,
                'file_path' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            \App\Jobs\ProcessOwnershipCsvJob::dispatch($snapshotId, $path, $path, null, null);

            return back()->with('success', "File Kepemilikan KSEI ($originalName) berhasil diunggah! Sistem sedang memproses data di latar belakang.");
        } catch (\Throwable $e) {
            Log::error("Error uploading KSEI file in EodUploadController: " . $e->getMessage());
            return back()->withErrors(['message' => 'Gagal mengunggah file KSEI: ' . $e->getMessage()]);
        }
    }

    /**
     * Rebuild dataset Avenir Terminal & Watchlist dari Database secara manual oleh Admin
     */
    public function rebuildTerminalDataset(Request $request)
    {
        try {
            ini_set('memory_limit', '-1');
            set_time_limit(300);

            Artisan::call('terminal:build-data');
            
            try {
                Artisan::call('watchlist:calculate');
            } catch (\Throwable $wErr) {
                Log::warning("Rebuild Watchlist in rebuildTerminalDataset warning: " . $wErr->getMessage());
            }

            return back()->with('success', 'Dataset Avenir Terminal & Watchlist Screener berhasil dibangun ulang 100% dari Database Excel!');
        } catch (\Throwable $e) {
            Log::error("rebuildTerminalDataset error: " . $e->getMessage());
            return back()->with('error', 'Gagal membangun ulang dataset Terminal: ' . $e->getMessage());
        }
    }

    /**
     * Upload File Excel Broker Summary (Tab FLOW)
     */
    public function uploadBrokerSummary(Request $request)
    {
        $request->validate([
            'file' => 'required|file|mimes:xlsx,xls,csv|max:51200',
            'date' => 'nullable|date',
            'market' => 'nullable|in:RG,NG,TN',
        ]);

        try {
            $file = $request->file('file');
            $defaultDate = $request->input('date');
            $defaultMarket = $request->input('market', 'RG');

            \Maatwebsite\Excel\Facades\Excel::import(new \App\Imports\BrokerSummaryImport($defaultDate, $defaultMarket), $file);

            try {
                Artisan::call('terminal:build-data');
            } catch (\Throwable $tErr) {
                Log::warning("Rebuild Terminal Dataset error after broker summary upload: " . $tErr->getMessage());
            }

            return back()->with('success', 'File Broker Summary berhasil di-import & dataset terminal diperbarui!');
        } catch (\Throwable $e) {
            Log::error("uploadBrokerSummary error: " . $e->getMessage());
            return back()->with('error', 'Gagal mengimpor file Broker Summary: ' . $e->getMessage());
        }
    }

    /**
     * Get detail broker summary records for a ticker & date (for Modal View)
     */
    public function brokerSummaryDetail(string $code, string $date)
    {
        $cleanSymbol = strtoupper(trim($code));
        $cleanDate = substr(trim($date), 0, 10);

        $stock = DB::table('master_stocks')->where('code', $cleanSymbol)->first();

        $records = DB::table('broker_summaries')
            ->where('kode', $cleanSymbol)
            ->where('date', $cleanDate)
            ->orderBy('buy_value', 'desc')
            ->orderBy('sell_value', 'desc')
            ->get();

        $buyers = [];
        $sellers = [];

        foreach ($records as $r) {
            $bVal = (float)$r->buy_value;
            $sVal = (float)$r->sell_value;
            $bLot = (float)$r->buy_lot;
            $sLot = (float)$r->sell_lot;

            if ($bVal > 0 || $bLot > 0) {
                $buyers[] = [
                    'code' => $r->broker_code,
                    'val' => $bVal,
                    'lot' => $bLot,
                    'freq' => (int)$r->buy_freq,
                    'avg' => $r->buy_avg ? (float)$r->buy_avg : ($bLot > 0 ? $bVal / ($bLot * 100) : null),
                ];
            }

            if ($sVal > 0 || $sLot > 0) {
                $sellers[] = [
                    'code' => $r->broker_code,
                    'val' => $sVal,
                    'lot' => $sLot,
                    'freq' => (int)$r->sell_freq,
                    'avg' => $r->sell_avg ? (float)$r->sell_avg : ($sLot > 0 ? $sVal / ($sLot * 100) : null),
                ];
            }
        }

        usort($buyers, fn($a, $b) => $b['val'] <=> $a['val']);
        usort($sellers, fn($a, $b) => $b['val'] <=> $a['val']);

        return response()->json([
            'kode' => $cleanSymbol,
            'name' => $stock->name ?? $cleanSymbol,
            'sector' => $stock->sector ?? 'Umum',
            'date' => $cleanDate,
            'buyers' => $buyers,
            'sellers' => $sellers,
            'raw_records' => $records,
        ]);
    }

    /**
     * Get detail broker summary aggregation & trading date history for an emiten (for Modal View)
     */
    public function brokerEmitenDetail(string $code)
    {
        $cleanSymbol = strtoupper(trim($code));
        $stock = DB::table('master_stocks')->where('code', $cleanSymbol)->first();

        if (!$stock) {
            return response()->json(['error' => 'Emiten tidak ditemukan'], 404);
        }

        $history = DB::table('broker_summaries')
            ->where('kode', $cleanSymbol)
            ->select(
                'date',
                DB::raw('COUNT(DISTINCT broker_code) as total_brokers'),
                DB::raw('SUM(buy_value) as total_buy_val'),
                DB::raw('SUM(sell_value) as total_sell_val'),
                DB::raw('SUM(buy_lot) as total_buy_lot'),
                DB::raw('SUM(sell_lot) as total_sell_lot'),
                DB::raw('MAX(updated_at) as last_updated')
            )
            ->groupBy('date')
            ->orderBy('date', 'desc')
            ->get();

        $stats = [
            'trading_days' => count($history),
            'total_rows' => (int)DB::table('broker_summaries')->where('kode', $cleanSymbol)->count(),
            'min_date' => $history->min('date'),
            'max_date' => $history->max('date'),
            'total_buy_val' => (float)$history->sum('total_buy_val'),
            'total_sell_val' => (float)$history->sum('total_sell_val'),
            'status_kelengkapan' => count($history) >= 200 ? 'complete' : (count($history) > 0 ? 'partial' : 'empty'),
        ];

        return response()->json([
            'emiten' => [
                'code' => $stock->code,
                'name' => $stock->name ?? $stock->code,
                'sector' => $stock->sector ?? 'General',
                'sub_industry' => $stock->sub_industry ?? 'General',
                'logo_url' => $stock->logo_url ?? null,
            ],
            'stats' => $stats,
            'history' => $history,
        ]);
    }

    /**
     * Delete broker summary records for a ticker & date (or all dates)
     */
    public function brokerSummaryDelete(Request $request)
    {
        $request->validate([
            'kode' => 'required|string',
            'date' => 'required|string',
        ]);

        $cleanSymbol = strtoupper(trim($request->kode));
        $dateParam = trim($request->date);

        if ($dateParam === 'all') {
            DB::table('broker_summaries')
                ->where('kode', $cleanSymbol)
                ->delete();
            $msg = "Seluruh data Broker Summary {$cleanSymbol} berhasil dihapus.";
        } else {
            $cleanDate = substr($dateParam, 0, 10);
            DB::table('broker_summaries')
                ->where('kode', $cleanSymbol)
                ->where('date', $cleanDate)
                ->delete();
            $msg = "Data Broker Summary {$cleanSymbol} tanggal {$cleanDate} berhasil dihapus.";
        }

        try {
            Artisan::call('terminal:build-data', ['--ticker' => $cleanSymbol]);
        } catch (\Throwable $e) {}

        return back()->with('success', $msg);
    }

    /**
     * Estimasi kebutuhan token untuk Sync Broker Summary
     */
    public function estimateBrokerTokens(Request $request)
    {
        $tickerInput = strtoupper(trim($request->input('ticker', '')));
        $market = strtoupper(trim($request->input('market', 'RG')));
        if ($market === 'ALL' || empty($market)) {
            $market = 'RG';
        }
        $start = $request->input('start') ?: \Carbon\Carbon::yesterday()->toDateString();
        $end = $request->input('end') ?: ($request->input('start') ? \Carbon\Carbon::today()->toDateString() : \Carbon\Carbon::yesterday()->toDateString());
        $fresh = filter_var($request->input('fresh', false), FILTER_VALIDATE_BOOLEAN);

        $period = \Carbon\CarbonPeriod::create($start, $end);
        $rawDates = [];
        foreach ($period as $dt) {
            if (!$dt->isWeekend()) {
                $rawDates[] = $dt->toDateString();
            }
        }
        if (empty($rawDates)) {
            $rawDates = [$start];
        }

        $validDates = [];
        foreach ($rawDates as $dStr) {
            $hasEodRecords = DB::table('stock_prices')->where('date', $dStr)->exists();
            $hasTrading    = DB::table('stock_prices')->where('date', $dStr)->where('volume', '>', 0)->exists();
            
            if ($hasEodRecords && !$hasTrading && \Carbon\Carbon::parse($dStr)->isPast() && $dStr !== \Carbon\Carbon::today()->toDateString()) {
                continue;
            }
            $validDates[] = $dStr;
        }

        if (empty($validDates)) {
            $validDates = $rawDates;
        }

        $userTickers = [];
        if (!empty($tickerInput)) {
            $userTickers = array_filter(array_map('strtoupper', array_map('trim', explode(',', $tickerInput))));
        }

        $allMasterTickers = DB::table('master_stocks')->pluck('code')->toArray();

        $tasks = [];
        foreach ($validDates as $dStr) {
            $tradedQuery = DB::table('stock_prices')->where('date', $dStr)->where('volume', '>', 0);
            if (!empty($userTickers)) {
                $tradedQuery->whereIn('kode', $userTickers);
            }
            $tradedTickersOnDate = $tradedQuery->distinct()->pluck('kode')->toArray();

            if (empty($tradedTickersOnDate)) {
                $tradedTickersOnDate = !empty($userTickers) ? $userTickers : $allMasterTickers;
            }

            foreach ($tradedTickersOnDate as $code) {
                if (str_contains($code, '-W') || str_contains($code, '.WS') || in_array($code, ['IHSG', 'COMPOSITE', 'NQ100'])) {
                    continue;
                }
                $tasks[] = ['code' => $code, 'date' => $dStr];
            }
        }

        $existingSet = [];
        if (!$fresh && count($tasks) > 0) {
            $allDates = array_unique(array_column($tasks, 'date'));
            $allCodes = array_unique(array_column($tasks, 'code'));
            
            $existingRows = DB::table('broker_summaries')
                ->whereIn('date', $allDates)
                ->whereIn('kode', $allCodes);
                
            if ($market !== 'ALL') {
                $existingRows->where('market', $market);
            } else {
                $existingRows->whereIn('market', ['RG', 'NG', 'TN', 'ALL']);
            }
            
            $existingData = $existingRows->select('kode', 'date')->distinct()->get();
            foreach ($existingData as $row) {
                $existingSet[$row->kode . '|' . $row->date] = true;
            }
        }

        $tokensNeeded = 0;
        foreach ($tasks as $task) {
            $key = $task['code'] . '|' . $task['date'];
            if ($fresh || !isset($existingSet[$key])) {
                $tokensNeeded++;
            }
        }

        $costPerReq = 1;
        $totalCost = $tokensNeeded * $costPerReq;

        $invezgoLogUsed = (int) DB::table('api_sync_logs')
            ->where('provider', 'invezgo')
            ->whereMonth('created_at', now()->month)
            ->whereYear('created_at', now()->year)
            ->sum('credits_used');

        $invezgoMonthlyLimit = 30000;
        $invezgoRemaining    = max(0, $invezgoMonthlyLimit - $invezgoLogUsed);

        return response()->json([
            'total_tasks' => count($tasks),
            'missing_tasks' => $tokensNeeded,
            'cost_per_task' => $costPerReq,
            'total_token_cost' => $totalCost,
            'token_remaining' => $invezgoRemaining
        ]);
    }
    /**
     * Sync Broker Summary dari Invezgo API (trigger via Admin Panel Tab 3).
     * Menjalankan broker:sync-from-invezgo Artisan command secara synchronous
     * untuk ticker spesifik, atau queue background untuk semua emiten.
     */
    public function syncBrokerFromApi(Request $request)
    {
        $request->validate([
            'ticker' => 'nullable|string|max:10',
            'date'   => 'nullable|date',
            'start'  => 'nullable|date',
            'end'    => 'nullable|date',
            'market' => 'nullable|string|in:ALL,RG,NG,TN',
            'fresh'  => 'nullable|boolean',
        ]);

        $ticker = strtoupper(trim($request->input('ticker', '')));
        $date   = $request->input('date');
        $start  = $request->input('start');
        $end    = $request->input('end');
        $market = strtoupper(trim($request->input('market', 'RG')));
        if ($market === 'ALL' || empty($market)) {
            $market = 'RG';
        }
        $fresh  = (bool) $request->input('fresh', false);

        // Tentukan date range
        if ($date) {
            $start = $date;
            $end   = $date;
        } elseif (!$start) {
            $start = \Carbon\Carbon::yesterday()->toDateString();
            $end   = \Carbon\Carbon::yesterday()->toDateString();
        } elseif (!$end) {
            $end = \Carbon\Carbon::today()->toDateString();
        }

        // Untuk single ticker → jalankan langsung (sync, cepat)
        if ($ticker) {
            try {
                $args = ['--ticker' => $ticker, '--start' => $start, '--end' => $end, '--market' => $market];
                if ($fresh) $args['--fresh'] = true;

                Artisan::call('broker:sync-from-invezgo', $args);
                $output = Artisan::output();

                return back()->with('success', "✅ Sync broker summary {$ticker} [Market: {$market}] ({$start} → {$end}) selesai.\n\n" . $output);
            } catch (\Throwable $e) {
                Log::error("syncBrokerFromApi [{$ticker}] error: " . $e->getMessage());
                return back()->with('error', "Gagal sync broker {$ticker}: " . $e->getMessage());
            }
        }

        // Untuk semua emiten → trigger via nohup di background
        $freshFlag = $fresh ? ' --fresh' : '';
        $artisanPath = base_path('artisan');
        $logPath     = storage_path('logs/broker-sync.log');
        $cmd = "nohup php {$artisanPath} broker:sync-from-invezgo --start={$start} --end={$end} --market={$market}{$freshFlag} >> {$logPath} 2>&1 &";
        exec($cmd);

        return back()->with('success', "🚀 Sync broker summary untuk SEMUA emiten [Market: {$market}] ({$start} → {$end}) via Invezgo API berjalan di background. Cek log di storage/logs/broker-sync.log.");
    }
}



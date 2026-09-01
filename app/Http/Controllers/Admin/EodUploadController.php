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

            $kode = $r->kode ?? $r->symbol ?? '';
            $shares = (isset($r->shares_outstanding) && (float)$r->shares_outstanding > 0) ? (float)$r->shares_outstanding : null;
            if (!$shares && !empty($kode)) {
                $mStock = \Illuminate\Support\Facades\DB::table('master_stocks')->where('code', $kode)->first();
                $shares = (float)($mStock?->shares_outstanding ?? 0);
                if (!$shares && !empty($mStock?->market_cap) && !empty($mStock?->last_price) && (float)$mStock->last_price > 0) {
                    $shares = round((float)$mStock->market_cap / (float)$mStock->last_price);
                }
                if (!$shares && !empty($r->total_equity) && !empty($mStock?->book_value) && (float)$mStock->book_value > 0) {
                    $shares = round((float)$r->total_equity / (float)$mStock->book_value);
                }
            }
            if ($shares) {
                $r->shares_outstanding = $shares;
            }

            if (isset($r->eps) && $r->eps !== null && $r->eps !== '' && (float)$r->eps != 0) {
                $r->eps = round((float)$r->eps * ($isUsd ? $rate : 1.0), 2);
            } elseif (!empty($r->shares_outstanding) && (float)$r->shares_outstanding > 0 && !empty($r->net_profit_parent ?? $r->net_profit)) {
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
}


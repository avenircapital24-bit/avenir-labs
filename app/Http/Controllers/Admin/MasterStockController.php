<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Http;

class MasterStockController extends Controller
{
    /**
     * Halaman admin untuk manage master_stocks.
     */
    public function index()
    {
        $stocksRaw = DB::table('master_stocks')
            ->select('code', 'name', 'sector', 'sub_industry_code', 'sub_industry', 'is_sharia', 'logo_url', 'fiscal_year_end', 'fs_date')
            ->orderBy('sector')
            ->orderBy('code')
            ->get();

        // 1. Fetch latest EOD date and count per ticker
        $eodStats = DB::table('stock_prices')
            ->select('kode', DB::raw('MAX(date) as latest_eod'), DB::raw('COUNT(*) as total_eod'))
            ->groupBy('kode')
            ->get()
            ->keyBy('kode');

        $latestGlobalEod = DB::table('stock_prices')->max('date') ?: date('Y-m-d');

        // 2. Fetch financial records count per ticker
        $financialStats = DB::table('emiten_financials')
            ->select('kode', DB::raw('COUNT(*) as total_fin'), DB::raw('MAX(year) as max_year'))
            ->groupBy('kode')
            ->get()
            ->keyBy(function ($item) {
                return strtoupper(trim($item->kode));
            });

        // 3. Fetch latest financial record metrics per ticker for table preview
        $latestFinSub = DB::table('emiten_financials')
            ->select('kode', DB::raw('MAX(id) as max_id'))
            ->groupBy('kode');

        $latestFinRecords = DB::table('emiten_financials as ef')
            ->joinSub($latestFinSub, 'latest', function ($join) {
                $join->on('ef.kode', '=', 'latest.kode')
                     ->on('ef.id', '=', 'latest.max_id');
            })
            ->select('ef.kode', 'ef.year', 'ef.quarter', 'ef.period', 'ef.period_type', 'ef.currency', 'ef.unit', 'ef.revenue', 'ef.net_profit', 'ef.net_profit_parent', 'ef.total_assets', 'ef.total_equity', 'ef.operating_cash_flow', 'ef.eps', 'ef.bvps')
            ->get()
            ->keyBy(function ($item) {
                return strtoupper(trim($item->kode));
            });

        $totalEmitens = $stocksRaw->count();
        $withEod = 0;
        $upToDateEod = 0;
        $withFinancials = 0;
        $completeFinancials = 0;
        $incompleteFinancials = 0;
        $needsFinancials = 0;
        $staleOrMissingEod = 0;

        // Fetch financial records grouped by ticker for Q1 2022 - Q2 2026 completeness audit
        $finGrouped = DB::table('emiten_financials')
            ->select('kode', 'year', 'quarter', 'period_type', 'period')
            ->where('year', '>=', 2022)
            ->where('year', '<=', 2026)
            ->get()
            ->groupBy(function ($item) {
                return strtoupper(trim($item->kode));
            });

        $stocks = $stocksRaw->map(function ($s) use (
            $eodStats,
            $financialStats,
            $latestFinRecords,
            $latestGlobalEod,
            $finGrouped,
            &$withEod,
            &$upToDateEod,
            &$withFinancials,
            &$completeFinancials,
            &$incompleteFinancials,
            &$needsFinancials,
            &$staleOrMissingEod
        ) {
            $code = strtoupper(trim($s->code));
            $eod = $eodStats->get($code);
            $fin = $financialStats->get($code);
            $latestFin = $latestFinRecords->get($code);

            $latestEodDate = $eod ? substr((string)$eod->latest_eod, 0, 10) : null;
            $eodCount = $eod ? (int)$eod->total_eod : 0;
            $finCount = $fin ? (int)$fin->total_fin : 0;
            $maxFinYear = $fin ? (int)$fin->max_year : null;

            // Audit Q1 2022 - Q2 2026 baseline (18 periods total)
            $stockFin = $finGrouped->get($code, collect());
            $foundKeys = [];
            foreach ($stockFin as $r) {
                $y = (int)$r->year;
                $q = (int)$r->quarter;
                if (($q === 0 || $q === null) && strtolower((string)$r->period_type) === 'annual') {
                    $q = 4;
                }
                if ($q < 1 || $q > 4) {
                    if (preg_match('/Q([1-4])/i', (string)$r->period, $m)) {
                        $q = (int)$m[1];
                    }
                }
                if ($y >= 2022 && $y <= 2026 && $q >= 1 && $q <= 4) {
                    $maxQ = ($y === 2026) ? 2 : 4;
                    if ($y < 2026 || $q <= $maxQ) {
                        $foundKeys["{$y}-Q{$q}"] = true;
                    }
                }
            }
            $finQCount = count($foundKeys);
            $finExpectedCount = 18;

            if ($eodCount > 0) {
                $withEod++;
            }
            if ($finCount > 0) {
                $withFinancials++;
            }

            if ($finQCount >= 18) {
                $finStatus = 'complete';
                $completeFinancials++;
            } elseif ($finQCount > 0) {
                $finStatus = 'incomplete';
                $incompleteFinancials++;
            } else {
                $finStatus = 'needs_financials';
                $needsFinancials++;
            }

            // Determine EOD status
            $isEodUpToDate = $latestEodDate && (strtotime($latestGlobalEod) - strtotime($latestEodDate) <= 7 * 86400);

            if ($isEodUpToDate) {
                $upToDateEod++;
            }

            if (!$latestEodDate || !$isEodUpToDate) {
                $staleOrMissingEod++;
            }

            $s->latest_eod = $latestEodDate;
            $s->eod_count = $eodCount;
            $s->fin_count = $finCount;
            $s->fin_q_count = $finQCount;
            $s->fin_expected_count = $finExpectedCount;
            $s->max_fin_year = $maxFinYear;
            $s->completeness_status = $finStatus;
            $s->is_eod_stale = !$latestEodDate || !$isEodUpToDate;
            $s->latest_fin = $latestFin ? [
                'year' => $latestFin->year,
                'quarter' => $latestFin->quarter,
                'period' => $latestFin->period,
                'period_type' => $latestFin->period_type,
                'currency' => $latestFin->currency,
                'revenue' => $latestFin->revenue !== null ? (float)$latestFin->revenue : null,
                'net_profit' => $latestFin->net_profit !== null ? (float)$latestFin->net_profit : null,
                'net_profit_parent' => $latestFin->net_profit_parent !== null ? (float)$latestFin->net_profit_parent : null,
                'total_assets' => $latestFin->total_assets !== null ? (float)$latestFin->total_assets : null,
                'total_equity' => $latestFin->total_equity !== null ? (float)$latestFin->total_equity : null,
                'operating_cash_flow' => $latestFin->operating_cash_flow !== null ? (float)$latestFin->operating_cash_flow : null,
                'eps' => $latestFin->eps !== null ? (float)$latestFin->eps : null,
                'bvps' => $latestFin->bvps !== null ? (float)$latestFin->bvps : null,
            ] : null;

            return $s;
        });

        $stats = [
            'total'                 => $totalEmitens,
            'with_eod'              => $withEod,
            'latest_global_eod'     => $latestGlobalEod,
            'up_to_date_eod'        => $upToDateEod,
            'with_financials'       => $withFinancials,
            'complete_financials'   => $completeFinancials,
            'incomplete_financials' => $incompleteFinancials,
            'needs_financials'      => $needsFinancials,
            'stale_or_missing_eod'  => $staleOrMissingEod,
            'sectors' => DB::table('master_stocks')
                            ->select('sector', DB::raw('COUNT(*) as total'))
                            ->whereNotNull('sector')
                            ->groupBy('sector')
                            ->orderBy('total', 'desc')
                            ->get(),
        ];

        return inertia('Admin/MasterStock/Index', compact('stocks', 'stats'));
    }

    /**
     * Import master_stocks dari Financial Data Excel.
     * Pakai Python script untuk parsing, lalu upsert ke DB.
     */
    public function import(Request $request)
    {
        $request->validate([
            'file' => 'required|file|mimes:xlsx,xls|max:20480',
        ]);

        try {
            $path = $request->file('file')->store('temp_master_stock', 'local');
            $fullPath = \Illuminate\Support\Facades\Storage::disk('local')->path($path);

            $scriptPath = base_path('scripts/import_master_stocks.py');
            $command = escapeshellcmd("python3 " . escapeshellarg($scriptPath) . " " . escapeshellarg($fullPath));

            $output = shell_exec($command . ' 2>&1');

            if (!$output) {
                throw new \Exception('Python script returned no output.');
            }

            $result = json_decode($output, true);

            if (!$result || ($result['status'] ?? '') !== 'success') {
                throw new \Exception('Parse error: ' . ($result['message'] ?? substr($output, 0, 300)));
            }

            $records = $result['records'] ?? [];
            $now = now();
            $upserted = 0;

            // Batch upsert
            $chunks = array_chunk($records, 200);
            foreach ($chunks as $chunk) {
                foreach ($chunk as $r) {
                    DB::table('master_stocks')->updateOrInsert(
                        ['code' => $r['code']],
                        [
                            'name'              => $r['name'],
                            'sector'            => $r['sector'],
                            'sub_industry_code' => $r['sub_industry_code'],
                            'sub_industry'      => $r['sub_industry'],
                            'is_sharia'         => $r['is_sharia'],
                            'fs_date'           => $r['fs_date'],
                            'fiscal_year_end'   => $r['fiscal_year_end'],
                            'updated_at'        => $now,
                        ]
                    );
                    $upserted++;
                }
            }

            // Cleanup temp file
            Storage::disk('local')->delete($path);

            Log::info("MasterStock import: {$upserted} records upserted from Excel.");

            return back()->with('success', "Berhasil import {$upserted} emiten dari Excel. Sektoral: " . json_encode($result['sectors']));

        } catch (\Exception $e) {
            Log::error('MasterStock import error: ' . $e->getMessage());
            return back()->withErrors(['message' => 'Import gagal: ' . $e->getMessage()]);
        }
    }

    /**
     * Resolve logo URL untuk emiten dari Stockbit API/CDN (publik).
     * Endpoint IDX di-block oleh Cloudflare untuk hotlinking.
     * Logo: https://assets.stockbit.com/logos/companies/{TICKER}.png
     */
    public function syncLogos()
    {
        $stocks = DB::table('master_stocks')
            ->whereNull('logo_url')
            ->orWhere('logo_url', 'like', '%idx.co.id%') // Update also if previously IDX
            ->pluck('code');

        $updated = 0;
        foreach ($stocks as $code) {
            // Stockbit public CDN (No Cloudflare hotlink protection)
            $logoUrl = "https://assets.stockbit.com/logos/companies/{$code}.png";

            // Check if URL is valid (optional — bisa skip untuk hemat request)
            // Langsung set saja, handle 404 di frontend dengan fallback
            DB::table('master_stocks')
                ->where('code', $code)
                ->update([
                    'logo_url'   => $logoUrl,
                    'updated_at' => now(),
                ]);
            $updated++;
        }

        return back()->with('success', "Sync logo selesai: {$updated} emiten diupdate.");
    }

    /**
     * API endpoint: return master_stocks as JSON (for internal use).
     * Dipakai oleh ownership, desk-brief, dll yang butuh data sektor.
     */
    public function apiList(Request $request)
    {
        $query = DB::table('master_stocks')
            ->where('code', 'not like', '^%')
            ->where('code', '!=', 'IHSG')
            ->select(
                'code', 'name', 'sector', 'sub_industry_code', 'sub_industry',
                'is_sharia', 'logo_url', 'fiscal_year_end', 'fs_date'
            );

        if ($sector = $request->query('sector')) {
            $query->where('sector', $sector);
        }
        if ($codes = $request->query('codes')) {
            $query->whereIn('code', explode(',', $codes));
        }

        return response()->json($query->orderBy('code')->get()->keyBy('code'));
    }

    /**
     * Update satu record emiten.
     */
    public function update(Request $request, string $code)
    {
        $data = $request->validate([
            'name'              => 'nullable|string|max:255',
            'sector'            => 'nullable|string|max:100',
            'sub_industry_code' => 'nullable|string|max:10',
            'sub_industry'      => 'nullable|string|max:255',
            'is_sharia'         => 'boolean',
            'logo_url'          => 'nullable|url|max:500',
            'fs_date'           => 'nullable|string|max:20',
            'fiscal_year_end'   => 'nullable|string|max:10',
        ]);

        $updated = DB::table('master_stocks')
            ->where('code', $code)
            ->update(array_merge($data, ['updated_at' => now()]));

        if (!$updated) {
            return back()->withErrors(['message' => "Kode {$code} tidak ditemukan."]);
        }

        return back()->with('success', "Emiten {$code} berhasil diperbarui.");
    }

    /**
     * Hapus satu record emiten.
     */
    public function destroy(string $code)
    {
        DB::table('master_stocks')->where('code', $code)->delete();

        return back()->with('success', "Emiten {$code} berhasil dihapus.");
    }

    /**
     * Trigger sync data keuangan emiten (5 tahun) dari Sectors API.
     */
    public function syncFinancials(Request $request, \App\Services\SectorsApiService $sectorsService)
    {
        $code = strtoupper(trim($request->input('code', '')));
        
        if (!empty($code)) {
            try {
                $count = $sectorsService->syncCompanyFinancials($code);
                if ($count > 0) {
                    return back()->with('success', "Berhasil sync data keuangan 5 tahun untuk emiten {$code} ({$count} tahun laporan).");
                }
                return back()->withErrors(['message' => "Gagal menarik data keuangan untuk {$code} atau data tidak ditemukan."]);
            } catch (\Exception $e) {
                Log::error("syncFinancials error for {$code}: " . $e->getMessage());
                return back()->withErrors(['message' => "Error sync {$code}: " . $e->getMessage()]);
            }
        }

        // Mass sync in background / batch
        try {
            \Illuminate\Support\Facades\Artisan::call('sectors:sync-financials', ['--limit' => 50]);
            $output = \Illuminate\Support\Facades\Artisan::output();
            return back()->with('success', "Sync data keuangan batch (50 emiten) diproses: " . trim($output));
        } catch (\Exception $e) {
            Log::error("syncFinancials batch error: " . $e->getMessage());
            return back()->withErrors(['message' => "Error sync batch: " . $e->getMessage()]);
        }
    }

    /**
     * Get multi-year financial statement records for a ticker modal.
     */
    public function getFinancialHistory(string $code)
    {
        $code = strtoupper(trim($code));
        $records = DB::table('emiten_financials')
            ->where('kode', $code)
            ->orderBy('year', 'desc')
            ->orderBy('period', 'desc')
            ->get();

        $audit = self::auditStockFinancialCompleteness($code, $records);

        $logs = DB::table('api_sync_logs')
            ->whereIn('provider', ['sectors_app', 'rapidapi_yahoo', 'yahoo_finance'])
            ->where('endpoint', 'like', "%{$code}%")
            ->orderBy('id', 'desc')
            ->take(15)
            ->get();

        return response()->json([
            'status'  => 'success',
            'code'    => $code,
            'records' => $records,
            'audit'   => $audit,
            'logs'    => $logs,
        ]);
    }

    /**
     * Helper audit kelengkapan 18 kuartal (Q1 2022 - Q2 2026) per emiten.
     */
    public static function auditStockFinancialCompleteness(string $code, $records = null): array
    {
        if ($records === null) {
            $records = DB::table('emiten_financials')
                ->where('kode', strtoupper(trim($code)))
                ->where('year', '>=', 2022)
                ->where('year', '<=', 2026)
                ->get();
        }

        $baseline = [];
        for ($y = 2022; $y <= 2026; $y++) {
            $maxQ = ($y === 2026) ? 2 : 4;
            for ($q = 1; $q <= $maxQ; $q++) {
                $key = "{$y}-Q{$q}";
                $baseline[$key] = [
                    'key' => $key,
                    'year' => $y,
                    'quarter' => $q,
                    'label' => "{$y} Q{$q}",
                    'exists' => false,
                ];
            }
        }

        $foundCount = 0;
        foreach ($records as $r) {
            $y = (int)$r->year;
            $q = (int)$r->quarter;
            if (($q === 0 || $q === null) && strtolower((string)($r->period_type ?? '')) === 'annual') {
                $q = 4;
            }
            if ($q < 1 || $q > 4) {
                if (preg_match('/Q([1-4])/i', (string)($r->period ?? ''), $m)) {
                    $q = (int)$m[1];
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

        $totalExpected = count($baseline);
        $missingPeriods = [];
        foreach ($baseline as $b) {
            if (!$b['exists']) {
                $missingPeriods[] = $b['label'];
            }
        }

        return [
            'found_count' => $foundCount,
            'total_expected' => $totalExpected,
            'is_complete' => $foundCount >= $totalExpected,
            'status' => $foundCount === 0 ? 'empty' : ($foundCount >= $totalExpected ? 'complete' : 'incomplete'),
            'missing_periods' => $missingPeriods,
            'details' => array_values($baseline),
        ];
    }
}


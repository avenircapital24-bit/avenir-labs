<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;

class WatchlistRecapController extends Controller
{
    /**
     * Path to the consensus trades cache file.
     */
    protected function getTradesFilePath(): string
    {
        return storage_path('app/watchlist_consensus_trades.json');
    }

    /**
     * Load trades data, triggering build script if missing.
     */
    protected function getTradesData(): array
    {
        $path = $this->getTradesFilePath();
        if (!File::exists($path)) {
            $scriptPath = base_path('scripts/build_watchlist_recap.mjs');
            if (File::exists($scriptPath)) {
                @shell_exec('node ' . escapeshellarg($scriptPath) . ' 2>&1');
            }
        }

        if (File::exists($path)) {
            $json = json_decode(File::get($path), true);
            return $json['trades'] ?? [];
        }

        return [];
    }

    /**
     * Display the consensus recap table and metrics.
     */
    public function index(Request $request)
    {
        $allTrades = $this->getTradesData();

        // Filters with sensible defaults
        $preset = $request->query('preset', 'utama'); // 'utama', 'kedua', 'all'
        $status = $request->query('status', 'all');
        $search = strtolower(trim((string)$request->query('search', '')));
        $dateFrom = $request->query('date_from');
        $dateTo = $request->query('date_to');

        // Apply filters
        $filtered = array_filter($allTrades, function ($t) use ($preset, $status, $search, $dateFrom, $dateTo) {
            // Preset filtering
            if ($preset === 'utama') {
                if ($t['score'] < 4 || $t['warn_count'] > 2) return false;
            } elseif ($preset === 'kedua') {
                if ($t['score'] != 3) return false;
            }

            // Status filtering
            if ($status !== 'all' && strcasecmp($t['status'] ?? '', $status) !== 0) {
                return false;
            }

            // Search filtering (symbol or name)
            if ($search !== '') {
                $sym = strtolower($t['symbol'] ?? '');
                $name = strtolower($t['name'] ?? '');
                if (!str_contains($sym, $search) && !str_contains($name, $search)) {
                    return false;
                }
            }

            // Date filtering
            if ($dateFrom && ($t['signal_date'] ?? '') < $dateFrom) return false;
            if ($dateTo && ($t['signal_date'] ?? '') > $dateTo) return false;

            return true;
        });

        // Re-index array
        $filtered = array_values($filtered);

        // Metrics calculation
        $total = count($filtered);
        $wins = 0;
        $losses = 0;
        $sumRet = 0;
        $tp1 = 0;
        $tp2 = 0;
        $sl = 0;
        $timeout = 0;
        $active = 0;

        foreach ($filtered as $t) {
            $ret = $t['return_pct'];
            $st = $t['status'] ?? '';

            if ($ret !== null) {
                if ($ret > 0) $wins++;
                elseif ($ret < 0) $losses++;
                $sumRet += $ret;
            }

            if ($st === 'TP 1') $tp1++;
            elseif ($st === 'TP 2') $tp2++;
            elseif ($st === 'Stop Loss') $sl++;
            elseif ($st === 'Time-Out') $timeout++;
            elseif ($st === 'Active' || $st === 'Pending Entry') $active++;
        }

        $completedTrades = $wins + $losses;
        $winRate = $completedTrades > 0 ? round(($wins / $completedTrades) * 100, 1) : 0;
        $avgReturn = $total > 0 ? round($sumRet / $total, 2) : 0;

        // Pagination
        $perPage = 25;
        $page = max(1, (int)$request->query('page', 1));
        $offset = ($page - 1) * $perPage;
        $paginatedTrades = array_slice($filtered, $offset, $perPage);
        $totalPages = (int)ceil($total / $perPage);

        return Inertia::render('Admin/WatchlistRecap/Index', [
            'trades' => $paginatedTrades,
            'metrics' => [
                'total' => $total,
                'wins' => $wins,
                'losses' => $losses,
                'win_rate' => $winRate,
                'avg_return' => $avgReturn,
                'tp1' => $tp1,
                'tp2' => $tp2,
                'sl' => $sl,
                'timeout' => $timeout,
                'active' => $active,
            ],
            'pagination' => [
                'current_page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'total_pages' => $totalPages,
            ],
            'filters' => [
                'preset' => $preset,
                'status' => $status,
                'search' => $request->query('search', ''),
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
            ]
        ]);
    }

    /**
     * Export the filtered recap as CSV file.
     */
    public function exportCsv(Request $request): StreamedResponse
    {
        $allTrades = $this->getTradesData();

        $preset = $request->query('preset', 'utama');
        $status = $request->query('status', 'all');
        $search = strtolower(trim((string)$request->query('search', '')));
        $dateFrom = $request->query('date_from');
        $dateTo = $request->query('date_to');

        $filtered = array_filter($allTrades, function ($t) use ($preset, $status, $search, $dateFrom, $dateTo) {
            if ($preset === 'utama') {
                if ($t['score'] < 4 || $t['warn_count'] > 2) return false;
            } elseif ($preset === 'kedua') {
                if ($t['score'] != 3) return false;
            }

            if ($status !== 'all' && strcasecmp($t['status'] ?? '', $status) !== 0) {
                return false;
            }

            if ($search !== '') {
                $sym = strtolower($t['symbol'] ?? '');
                $name = strtolower($t['name'] ?? '');
                if (!str_contains($sym, $search) && !str_contains($name, $search)) {
                    return false;
                }
            }

            if ($dateFrom && ($t['signal_date'] ?? '') < $dateFrom) return false;
            if ($dateTo && ($t['signal_date'] ?? '') > $dateTo) return false;

            return true;
        });

        $filename = 'rekap_konsensus_' . $preset . '_' . date('Ymd_His') . '.csv';

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            'Pragma' => 'no-cache',
            'Cache-Control' => 'must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0',
        ];

        return response()->stream(function () use ($filtered) {
            $handle = fopen('php://output', 'w');

            // UTF-8 BOM for Microsoft Excel compatibility
            fprintf($handle, chr(0xEF).chr(0xBB).chr(0xBF));

            // Header Row
            fputcsv($handle, [
                'Tanggal Sinyal',
                'Ticker',
                'Nama Perusahaan',
                'Poin Bersih',
                'Screener Positif',
                'Peringatan',
                'Harga Masuk (Rp)',
                'Tanggal Masuk',
                'Target 1 (Rp)',
                'Target 2 (Rp)',
                'Stop Loss (Rp)',
                'Status Eksekusi',
                'Harga Keluar (Rp)',
                'Tanggal Keluar',
                'Durasi Sesi',
                'Return (%)',
            ]);

            foreach ($filtered as $t) {
                fputcsv($handle, [
                    $t['signal_date'] ?? '',
                    $t['symbol'] ?? '',
                    $t['name'] ?? '',
                    $t['score'] ?? '',
                    $t['pos_count'] ?? '',
                    $t['warn_count'] ?? '',
                    $t['entry_price'] ? round($t['entry_price'], 2) : '',
                    $t['entry_date'] ?? '',
                    $t['tp1'] ? round($t['tp1'], 2) : '',
                    $t['tp2'] ? round($t['tp2'], 2) : '',
                    $t['stop_loss'] ? round($t['stop_loss'], 2) : '',
                    $t['status'] ?? '',
                    $t['exit_price'] ? round($t['exit_price'], 2) : '',
                    $t['exit_date'] ?? '',
                    $t['hold_sesi'] ?? '',
                    $t['return_pct'] !== null ? number_format($t['return_pct'], 2, ',', '.') . '%' : '',
                ]);
            }

            fclose($handle);
        }, 200, $headers);
    }
}

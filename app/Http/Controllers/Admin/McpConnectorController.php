<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Carbon\Carbon;

class McpConnectorController extends Controller
{
    private array $sektors = [
        'A' => 'Energi',
        'B' => 'Barang Baku',
        'C' => 'Perindustrian',
        'D' => 'Konsumen Primer',
        'E' => 'Konsumen Nonprimer',
        'F' => 'Kesehatan',
        'G' => 'Keuangan',
        'H' => 'Properti & Real Estat',
        'I' => 'Teknologi',
        'J' => 'Infrastruktur',
        'K' => 'Transportasi & Logistik',
        '*' => 'Seluruh Pasar / IHSG',
    ];

    public function index(Request $request)
    {
        // Statistik kelengkapan data EOD & Free Float
        $totalPrices = DB::table('stock_prices')->count();
        $pricesWithFf = DB::table('stock_prices')->whereNotNull('weight_for_index')->where('weight_for_index', '>', 0)->count();
        $earliestDate = DB::table('stock_prices')->min('date');
        $latestDate = DB::table('stock_prices')->max('date');

        // Path script MCP & Python executable
        $mcpScriptPath = base_path('scripts/mcp/avenir_mcp_server.py');
        $pythonExec = file_exists(base_path('scripts/mcp/venv/bin/python3')) 
            ? base_path('scripts/mcp/venv/bin/python3') 
            : 'python3';

        // Contoh JSON Config untuk Claude Desktop
        $claudeConfig = [
            'mcpServers' => [
                'avenir-terminal' => [
                    'command' => $pythonExec,
                    'args' => [$mcpScriptPath],
                    'env' => [
                        'DB_HOST' => env('DB_HOST', '127.0.0.1'),
                        'DB_PORT' => (string) env('DB_PORT', '3306'),
                        'DB_DATABASE' => env('DB_DATABASE', 'db_avenir_live'),
                        'DB_USERNAME' => env('DB_USERNAME', 'root'),
                        'DB_PASSWORD' => env('DB_PASSWORD', ''),
                    ]
                ]
            ]
        ];

        return Inertia::render('Admin/McpConnector/Index', [
            'stats' => [
                'total_prices' => $totalPrices,
                'prices_with_ff' => $pricesWithFf,
                'earliest_date' => $earliestDate,
                'latest_date' => $latestDate,
            ],
            'sektors' => $this->sektors,
            'claudeConfigJson' => json_encode($claudeConfig, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
            'mcpScriptPath' => $mcpScriptPath,
        ]);
    }

    public function calculateSector(Request $request)
    {
        $request->validate([
            'sector_code' => 'required|string',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date',
            'cap' => 'nullable|numeric|min:0.01|max:1.0',
            'base_value' => 'nullable|numeric|min:1',
        ]);

        $sectorCode = $request->sector_code;
        $cap = (float) ($request->cap ?? 0.09);
        $baseValue = (float) ($request->base_value ?? 100.0);

        $startDate = $request->start_date ?? DB::table('stock_prices')->min('date');
        $endDate = $request->end_date ?? DB::table('stock_prices')->max('date');

        if (!$startDate || !$endDate) {
            return response()->json([
                'status' => 'error',
                'message' => 'Tidak ada data harga saham di database.'
            ], 422);
        }

        // Ambil data harga saham dalam rentang tanggal
        $query = DB::table('stock_prices as sp')
            ->leftJoin('master_stocks as ms', 'ms.code', '=', 'sp.kode')
            ->whereBetween('sp.date', [$startDate, $endDate])
            ->where('sp.close', '>', 0)
            ->where('sp.last_price', '>', 0)
            ->select([
                'sp.date',
                'sp.kode',
                'sp.close',
                'sp.last_price as prev',
                DB::raw('COALESCE(sp.weight_for_index, sp.listed_shares, 1) as ff'),
                DB::raw('COALESCE(sp.sector_code, "") as sector_code'),
                'ms.sector'
            ])
            ->orderBy('sp.date', 'asc')
            ->orderBy('sp.kode', 'asc');

        $rows = $query->get();

        if ($rows->isEmpty()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Tidak ada data transaksi pada rentang tanggal yang dipilih.'
            ], 404);
        }

        // Kelompokkan per tanggal
        $days = [];
        foreach ($rows as $r) {
            $tgl = (string) $r->date;
            $days[$tgl][] = [
                'kode' => $r->kode,
                'sektor' => $r->sector_code ?: 'X',
                'tutup' => (float) $r->close,
                'lalu' => (float) $r->prev,
                'ff' => (float) ($r->ff > 0 ? $r->ff : 1),
            ];
        }

        $adj = null;
        $currentPeriod = null;
        $yesterdayStocks = [];
        $indexSeries = [];
        $currentLevel = $baseValue;

        foreach ($days as $tglStr => $cons) {
            $tgl = Carbon::parse($tglStr);
            $hargaLalu = [];
            foreach ($cons as $c) {
                $hargaLalu[$c['kode']] = $c['lalu'];
            }

            // Evaluasi mayor BEI: Feb, Mei, Agu, Nov sejak Mei 2024
            $isEval = ($tgl->year >= 2024 && $tgl->month >= 5) 
                ? in_array($tgl->month, [2, 5, 8, 11])
                : in_array($tgl->month, [2, 8]);

            $periodKey = $tgl->format('Y-m');
            if ($adj === null || ($isEval && $currentPeriod !== $periodKey)) {
                $adj = $this->calculateAdjShares($cons, $hargaLalu, $cap);
                $currentPeriod = $periodKey;
            }

            $eligible = !empty($yesterdayStocks) 
                ? array_filter($cons, fn($k) => isset($yesterdayStocks[$k['kode']]))
                : $cons;

            if ($sectorCode !== '*') {
                $eligibleSec = array_filter($eligible, fn($k) => strtoupper($k['sektor']) === strtoupper($sectorCode));
            } else {
                $eligibleSec = $eligible;
            }

            $sumKini = 0.0;
            $sumLalu = 0.0;
            foreach ($eligibleSec as $x) {
                $shares = $adj[$x['kode']] ?? $x['ff'];
                $sumKini += $shares * $x['tutup'];
                $sumLalu += $shares * $x['lalu'];
            }

            $rDaily = ($sumLalu > 0) ? ($sumKini / $sumLalu - 1.0) : 0.0;
            $currentLevel *= (1.0 + $rDaily);

            $indexSeries[] = [
                'tanggal' => $tglStr,
                'jumlah_emiten' => count($eligibleSec),
                'return_harian_pct' => round($rDaily * 100, 4),
                'nilai_indeks' => round($currentLevel, 4),
            ];

            $yesterdayStocks = array_flip(array_column($cons, 'kode'));
        }

        // Ambil data pembobotan konstituen pada tanggal terakhir
        $latestDateStr = array_key_last($days);
        $latestCons = $days[$latestDateStr] ?? [];
        if ($sectorCode !== '*') {
            $latestCons = array_filter($latestCons, fn($k) => strtoupper($k['sektor']) === strtoupper($sectorCode));
        }

        $priceMap = [];
        $rawMc = [];
        foreach ($latestCons as $c) {
            $priceMap[$c['kode']] = $c['tutup'];
            $rawMc[$c['kode']] = $c['tutup'] * $c['ff'];
        }
        $totRawMc = array_sum($rawMc) ?: 1.0;

        $latestAdj = $this->calculateAdjShares($latestCons, $priceMap, $cap);
        $adjMc = [];
        foreach ($latestAdj as $k => $shares) {
            $adjMc[$k] = $shares * ($priceMap[$k] ?? 0);
        }
        $totAdjMc = array_sum($adjMc) ?: 1.0;

        $constituents = [];
        foreach ($latestCons as $c) {
            $k = $c['kode'];
            $rawW = (($rawMc[$k] ?? 0) / $totRawMc) * 100;
            $adjW = (($adjMc[$k] ?? 0) / $totAdjMc) * 100;

            $constituents[] = [
                'kode' => $k,
                'harga' => $priceMap[$k] ?? 0,
                'free_float_shares' => (int) $c['ff'],
                'adj_shares' => $latestAdj[$k] ?? 0,
                'bobot_murni_pct' => round($rawW, 2),
                'bobot_terkoreksi_pct' => round($adjW, 2),
                'is_capped' => ($adjW < $rawW && $rawW > ($cap * 100 - 0.5)),
            ];
        }

        usort($constituents, fn($a, $b) => $b['bobot_terkoreksi_pct'] <=> $a['bobot_terkoreksi_pct']);

        $finalIndex = !empty($indexSeries) ? end($indexSeries)['nilai_indeks'] : $baseValue;
        $totalReturn = round((($finalIndex / $baseValue) - 1) * 100, 2);

        return response()->json([
            'status' => 'success',
            'sektor_nama' => $this->sektors[$sectorCode] ?? $sectorCode,
            'sector_code' => $sectorCode,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'total_hari' => count($indexSeries),
            'nilai_akhir' => $finalIndex,
            'total_return_pct' => $totalReturn,
            'series' => $indexSeries,
            'constituents' => array_slice($constituents, 0, 30),
        ]);
    }

    private function calculateAdjShares(array $constituents, array $priceMap, float $cap = 0.09): array
    {
        $mc = [];
        foreach ($constituents as $c) {
            $k = $c['kode'];
            $p = $priceMap[$k] ?? 0;
            $ff = $c['ff'] ?? 1;
            if ($p > 0 && $ff > 0) {
                $mc[$k] = $p * $ff;
            }
        }

        if (empty($mc) || array_sum($mc) <= 0) {
            $res = [];
            foreach ($constituents as $c) {
                $res[$c['kode']] = (int) ($c['ff'] ?? 1);
            }
            return $res;
        }

        $tercap = [];
        for ($iter = 0; $iter < 200; $iter++) {
            $total = array_sum($mc);
            if ($total <= 0) break;

            $violators = [];
            foreach ($mc as $k => $v) {
                if (!isset($tercap[$k]) && ($v / $total) > ($cap + 1e-12)) {
                    $violators[] = $k;
                }
            }

            if (empty($violators)) break;

            foreach ($violators as $v) {
                $tercap[$v] = true;
            }

            $n = count($tercap);
            if (1 - $n * $cap <= 0) break;

            for ($inner = 0; $inner < 100; $inner++) {
                $freeMc = 0;
                foreach ($mc as $k => $v) {
                    if (!isset($tercap[$k])) $freeMc += $v;
                }
                if ($freeMc <= 0) break;

                $target = ($cap / (1 - $n * $cap)) * $freeMc;
                $shift = 0;
                foreach ($tercap as $k => $_) {
                    $shift = max($shift, abs($mc[$k] - $target));
                    $mc[$k] = $target;
                }
                if ($shift < 1e-9) break;
            }
        }

        $adj = [];
        foreach ($mc as $k => $v) {
            $p = $priceMap[$k] ?? 1;
            $adj[$k] = max(1, (int) round($v / ($p > 0 ? $p : 1)));
        }

        return $adj;
    }
}

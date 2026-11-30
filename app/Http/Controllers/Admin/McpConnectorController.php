<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Carbon\Carbon;

class McpConnectorController extends Controller
{
    public const SECTOR_MAP = [
        'A' => ['Energy', 'Energi'],
        'B' => ['Basic Materials', 'Barang Baku'],
        'C' => ['Industrials', 'Perindustrian'],
        'D' => ['Consumer Non-Cyclicals', 'Barang Konsumen Primer', 'Konsumen Primer'],
        'E' => ['Consumer Cyclicals', 'Barang Konsumen Non-Primer', 'Konsumen Nonprimer', 'Konsumen Non-Primer'],
        'F' => ['Healthcare', 'Kesehatan'],
        'G' => ['Financials', 'Keuangan'],
        'H' => ['Properties & Real Estate', 'Properties and Real Estate', 'Properti & Real Estat', 'Properti'],
        'I' => ['Technology', 'Teknologi'],
        'J' => ['Infrastructures', 'Infrastruktur'],
        'K' => ['Transportation & Logistic', 'Transportation & Logistics', 'Transportasi & Logistik'],
    ];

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

        // Token MCP untuk autentikasi aman
        $mcpToken = env('MCP_SECRET_KEY') ?: 'avenir-mcp-pool-secret-2026';

        // URL SSE Remote untuk Claude Web Connector
        $sseUrl = url('/api/mcp/sse') . ($mcpToken ? "?token={$mcpToken}" : '');

        // Contoh JSON Config untuk Claude Desktop (Local stdio)
        $claudeConfig = [
            'mcpServers' => [
                'avenir-knowledge-pool' => [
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

        // JSON Config untuk Remote MCP (Claude Web / Cursor / AI Agent via SSE)
        $remoteClaudeConfig = [
            'mcpServers' => [
                'avenir-knowledge-pool' => [
                    'url' => url('/api/mcp/sse'),
                    'headers' => [
                        'Authorization' => "Bearer {$mcpToken}"
                    ]
                ]
            ]
        ];

        // Statistik Pool Riset & Artikel
        $poolStats = [
            'total_researches' => DB::table('research')->count(),
            'total_articles' => \Illuminate\Support\Facades\Schema::hasTable('articles') ? DB::table('articles')->count() : 0,
            'total_news' => \Illuminate\Support\Facades\Schema::hasTable('news') ? DB::table('news')->count() : 0,
        ];

        // Daftar emiten untuk selector
        $stocks = DB::table('master_stocks')
            ->select('code', 'name', 'sector', 'sub_industry')
            ->orderBy('code', 'asc')
            ->get();

        return Inertia::render('Admin/McpConnector/Index', [
            'stats' => [
                'total_prices' => $totalPrices,
                'prices_with_ff' => $pricesWithFf,
                'earliest_date' => $earliestDate,
                'latest_date' => $latestDate,
            ],
            'poolStats' => $poolStats,
            'mcpToken' => $mcpToken,
            'sektors' => $this->sektors,
            'stocks' => $stocks,
            'sseUrl' => $sseUrl,
            'claudeConfigJson' => json_encode($claudeConfig, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
            'remoteClaudeConfigJson' => json_encode($remoteClaudeConfig, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
            'mcpScriptPath' => $mcpScriptPath,
        ]);
    }

    public function peDistribution(Request $request)
    {
        $ticker = strtoupper(trim($request->ticker ?? 'AADI'));
        $level = $request->level ?? 'sub';
        $date = $request->date ?? DB::table('stock_prices')->max('date');

        $focusStock = DB::table('master_stocks')->where('code', $ticker)->first();
        if (!$focusStock) {
            return response()->json([
                'status' => 'error',
                'message' => "Emiten {$ticker} tidak ditemukan di master stock."
            ], 404);
        }

        $subIndustry = $focusStock->sub_industry ?: $focusStock->sector;
        $sectorName = $focusStock->sector;

        $query = DB::table('master_stocks as ms')
            ->leftJoin('stock_prices as sp', function ($join) use ($date) {
                $join->on('sp.kode', '=', 'ms.code')
                     ->where('sp.date', '=', $date);
            })
            ->leftJoin('emiten_financials as ef', function ($join) {
                $join->on('ef.kode', '=', 'ms.code')
                     ->whereRaw('ef.id = (SELECT id FROM emiten_financials WHERE kode = ms.code ORDER BY `year` DESC, `period` DESC LIMIT 1)');
            });

        if ($level === 'sektor' || empty($subIndustry)) {
            $query->where('ms.sector', $sectorName);
            $groupName = "Sektor {$sectorName}";
        } else {
            $query->where('ms.sub_industry', $subIndustry);
            $groupName = "Sub-Industri {$subIndustry}";
        }

        $rows = $query->select([
            'ms.code as kode',
            'ms.name as company_name',
            'ms.sector',
            'ms.sub_industry',
            'sp.close',
            DB::raw('COALESCE(sp.listed_shares, 1) as listed_shares'),
            DB::raw('COALESCE(ef.eps, 0) as eps'),
            'ef.year',
            'ef.period'
        ])->get();

        $semua = [];
        $berlaba = [];
        $rugi = [];

        foreach ($rows as $r) {
            $close = (float) ($r->close > 0 ? $r->close : 0);
            $eps = (float) ($r->eps != 0 ? $r->eps : 0);
            $listed = (float) ($r->listed_shares > 0 ? $r->listed_shares : 1);
            $mcTriliun = ($close * $listed) / 1e12;

            if ($close > 0 && $eps > 0) {
                $pe = $close / $eps;
                $item = [
                    'kode' => $r->kode,
                    'nama' => $r->company_name,
                    'harga' => $close,
                    'eps' => $eps,
                    'pe' => round($pe, 2),
                    'market_cap_triliun' => round($mcTriliun, 2),
                    'status' => 'Berlaba'
                ];
                $berlaba[] = $item;
                $semua[] = $item;
            } else {
                $item = [
                    'kode' => $r->kode,
                    'nama' => $r->company_name,
                    'harga' => $close,
                    'eps' => $eps,
                    'pe' => null,
                    'market_cap_triliun' => round($mcTriliun, 2),
                    'status' => 'Merugi / Data EPS Kosong'
                ];
                $rugi[] = $item;
                $semua[] = $item;
            }
        }

        usort($berlaba, fn($a, $b) => $a['pe'] <=> $b['pe']);

        $peList = array_column($berlaba, 'pe');
        $medianIndustri = count($peList) > 0 ? $this->calculateMedian($peList) : 0.0;

        $peFokus = null;
        $peringkat = null;
        foreach ($berlaba as $idx => $b) {
            if ($b['kode'] === $ticker) {
                $peFokus = $b['pe'];
                $peringkat = $idx + 1;
                break;
            }
        }

        return response()->json([
            'status' => 'success',
            'emiten_fokus' => $ticker,
            'grup' => $groupName,
            'tanggal' => $date,
            'pe_fokus' => $peFokus,
            'median_industri' => round($medianIndustri, 2),
            'peringkat_termurah' => $peringkat ? "{$peringkat} dari " . count($berlaba) . " emiten berlaba" : "Merugi/Tidak memiliki P/E positif",
            'total_emiten' => count($semua),
            'jumlah_berlaba' => count($berlaba),
            'jumlah_merugi' => count($rugi),
            'emiten_berlaba' => $berlaba,
            'emiten_merugi' => $rugi
        ]);
    }

    public function calculateSector(Request $request)
    {
        $sectorCode = $request->sector_code ?? '*';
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

        $query = DB::table('stock_prices as sp')
            ->leftJoin('master_stocks as ms', 'ms.code', '=', 'sp.kode')
            ->whereBetween('sp.date', [$startDate, $endDate])
            ->where('sp.close', '>', 0)
            ->where('sp.last_price', '>', 0);

        if ($sectorCode !== '*') {
            $keywords = self::SECTOR_MAP[$sectorCode] ?? [];
            $query->where(function ($q) use ($sectorCode, $keywords) {
                $q->where('sp.sector_code', $sectorCode);
                foreach ($keywords as $kw) {
                    $q->orWhere('ms.sector', 'LIKE', "%{$kw}%");
                }
            });
        }

        $rows = $query->select([
            'sp.date',
            'sp.kode',
            'sp.close',
            'sp.last_price as prev',
            DB::raw('COALESCE(sp.weight_for_index, sp.listed_shares, 1) as ff'),
            DB::raw('COALESCE(sp.sector_code, "") as sector_code'),
            'ms.sector'
        ])
        ->orderBy('sp.date', 'asc')
        ->orderBy('sp.kode', 'asc')
        ->get();

        if ($rows->isEmpty()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Tidak ada data transaksi pada rentang tanggal yang dipilih.'
            ], 404);
        }

        $days = [];
        foreach ($rows as $r) {
            $tgl = (string) $r->date;
            $sec = $this->resolveSectorCode($r->sector_code, $r->sector);
            $days[$tgl][] = [
                'kode' => $r->kode,
                'sektor' => $sec,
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

            $sumKini = 0.0;
            $sumLalu = 0.0;
            foreach ($eligible as $x) {
                $shares = $adj[$x['kode']] ?? $x['ff'];
                $sumKini += $shares * $x['tutup'];
                $sumLalu += $shares * $x['lalu'];
            }

            $rDaily = ($sumLalu > 0) ? ($sumKini / $sumLalu - 1.0) : 0.0;
            $currentLevel *= (1.0 + $rDaily);

            $indexSeries[] = [
                'tanggal' => $tglStr,
                'jumlah_emiten' => count($eligible),
                'return_harian_pct' => round($rDaily * 100, 4),
                'nilai_indeks' => round($currentLevel, 4),
            ];

            $yesterdayStocks = array_flip(array_column($cons, 'kode'));
        }

        $latestDateStr = array_key_last($days);
        $latestCons = $days[$latestDateStr] ?? [];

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

    private function calculateMedian(array $arr): float
    {
        sort($arr);
        $count = count($arr);
        if ($count === 0) return 0.0;
        $mid = (int) floor($count / 2);
        if ($count % 2 === 0) {
            return ($arr[$mid - 1] + $arr[$mid]) / 2.0;
        }
        return (float) $arr[$mid];
    }

    private function resolveSectorCode(?string $dbSectorCode, ?string $dbSectorName): string
    {
        if (!empty($dbSectorCode)) {
            return strtoupper(trim($dbSectorCode));
        }

        if (empty($dbSectorName)) {
            return 'X';
        }

        $secUpper = strtoupper(trim($dbSectorName));
        foreach (self::SECTOR_MAP as $code => $keywords) {
            foreach ($keywords as $kw) {
                if (stripos($secUpper, strtoupper($kw)) !== false) {
                    return $code;
                }
            }
        }

        return 'X';
    }
}

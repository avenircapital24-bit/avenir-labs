<?php

namespace App\Services\MarketIntelligence;

use App\Models\MarketSnapshot;
use App\Models\StockPrice;
use App\Models\MasterStock;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ConfluenceService
{
    public function __construct(private PythonBridge $bridge) {}

    /**
     * Calculates Signal Confluence payload for a given date using sector_confluence.py
     * and saves it to market_snapshots table with symbol_or_metric = 'SIGNAL_CONFLUENCE'.
     */
    public function calculateAndStore(string $date, ?array $rrgSectorJson = null): array
    {
        $prices = StockPrice::where('date', '<=', $date . ' 23:59:59')
            ->orderBy('date', 'desc')
            ->limit(25 * 900)
            ->get(['kode as code', 'date', 'close', 'volume', 'value', 'frequency']);

        if ($prices->isEmpty()) {
            return [];
        }

        $master = MasterStock::all(['code', 'name', 'sector', 'eps', 'book_value', 'roe', 'fs_date']);

        $latestPriceDateForFlow = \App\Models\StockPrice::whereNotNull('foreign_net')
            ->where('foreign_net', '!=', 0)
            ->where('date', '<=', $date . ' 23:59:59')
            ->max('date');

        // Fallback: ambil dari foreign_flow_daily jika stock_prices belum punya data foreign
        $flowSource = 'stock_prices';
        $foreignNets = collect();

        if ($latestPriceDateForFlow) {
            $foreignNets = \App\Models\StockPrice::where('date', $latestPriceDateForFlow)
                ->whereNotNull('foreign_net')
                ->get(['kode as code', 'foreign_net'])
                ->keyBy('code');
        }

        if ($foreignNets->isEmpty()) {
            $latestFlowDate = \App\Models\ForeignFlowDaily::where('date', '<=', $date . ' 23:59:59')->max('date');
            if ($latestFlowDate) {
                $foreignNets = \App\Models\ForeignFlowDaily::where('date', $latestFlowDate)
                    ->get(['kode as code', DB::raw('(foreign_buy - foreign_sell) as foreign_net')])
                    ->keyBy('code');
                $flowSource = 'foreign_flow_daily';
            }
        }

        $stockPricesArray = $prices->map(function ($p) use ($foreignNets) {
            $fnet = $foreignNets->get($p->code);
            return [
                'code'        => $p->code,
                'date'        => substr((string)$p->date, 0, 10),
                'close'       => (float)$p->close,
                'volume'      => (int)$p->volume,
                'value'       => (float)$p->value,
                'frequency'   => (int)$p->frequency,
                'foreign_net' => $fnet ? (float)$fnet->foreign_net : 0,
            ];
        })->toArray();

        $masterStocksArray = $master->map(function ($m) {
            return [
                'code' => $m->code,
                'name' => $m->name,
                'sector' => $m->sector,
                'eps' => $m->eps !== null ? (float)$m->eps : null,
                'book_value' => $m->book_value !== null ? (float)$m->book_value : null,
                'roe' => $m->roe !== null ? (float)$m->roe : null,
                'fs_date' => $m->fs_date,
            ];
        })->toArray();

        $ihsgSnapshots = MarketSnapshot::where('symbol_or_metric', 'IHSG')
            ->where('date', '<=', $date . ' 23:59:59')
            ->orderBy('date', 'desc')
            ->limit(25)
            ->get(['date', 'value'])
            ->map(fn($r) => ['date' => substr((string)$r->date, 0, 10), 'close' => (float)$r->value])
            ->toArray();

        $sectorPrices = [];
        if (\Illuminate\Support\Facades\Schema::hasTable('sector_prices')) {
            $sectorPrices = DB::table('sector_prices')
                ->where('date', '<=', $date . ' 23:59:59')
                ->orderBy('date', 'desc')
                ->limit(25 * 11)
                ->get(['date', 'sector_code', 'sector_name', 'close', 'change_pct'])
                ->map(fn($r) => [
                    'date' => substr((string)$r->date, 0, 10),
                    'sector' => $r->sector_name,
                    'code' => $r->sector_code,
                    'close' => (float)$r->close,
                    'change_pct' => (float)$r->change_pct,
                ])
                ->toArray();
        }

        $inputData = [
            'date'           => $date,
            'stock_prices'   => $stockPricesArray,
            'master_stocks'  => $masterStocksArray,
            'ihsg'           => $ihsgSnapshots,
            'sector_prices'  => $sectorPrices,
            'rrg_sector'     => $rrgSectorJson,
        ];

        $jsonFile = $this->bridge->getTempDir() . "/confluence_in_{$date}.json";
        file_put_contents($jsonFile, json_encode($inputData, JSON_PRETTY_PRINT));

        $cmd = "python3 " . escapeshellarg($this->bridge->getScriptPath('sector_confluence.py')) . " " . escapeshellarg($jsonFile);
        $output = shell_exec($cmd);
        @unlink($jsonFile);

        if ($output) {
            $result = json_decode($output, true);

            if ($result && is_array($result)) {
                MarketSnapshot::updateOrCreate(
                    ['date' => $date, 'symbol_or_metric' => 'SIGNAL_CONFLUENCE'],
                    [
                        'sparkline_json' => $result,
                        'source' => 'confluence_engine'
                    ]
                );
                return $result;
            }
        } else {
            Log::error("[ConfluenceService] Failed executing python confluence script", ['cmd' => $cmd, 'output' => $output]);
        }

        return [];
    }

    /**
     * Fetch saved Signal Confluence data for a date.
     */
    public function getConfluence(string $date): array
    {
        $snap = MarketSnapshot::where('symbol_or_metric', 'SIGNAL_CONFLUENCE')
            ->where('date', '<=', $date . ' 23:59:59')
            ->orderBy('date', 'desc')
            ->first();

        if (!$snap) {
            $snap = MarketSnapshot::where('symbol_or_metric', 'SIGNAL_CONFLUENCE')
                ->orderBy('date', 'desc')
                ->first();
        }

        if ($snap && is_array($snap->sparkline_json) && !empty($snap->sparkline_json['rows'])) {
            $hasValidSignals = false;
            foreach ($snap->sparkline_json['rows'] as $r) {
                if (isset($r['flow']['sig']) && $r['flow']['sig'] !== 0) {
                    $hasValidSignals = true;
                    break;
                }
            }
            if ($hasValidSignals) {
                return $snap->sparkline_json;
            }
        }

        return [];
    }
}

<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StockHistoricalController extends Controller
{
    /**
     * Single ticker historical price data (used by market chart).
     */
    public function show($code)
    {
        $prices = DB::table('stock_prices')
            ->where('kode', strtoupper($code))
            ->orderBy('date', 'asc')
            ->get(['date', 'close as value', 'open', 'high', 'low', 'last_price', 'volume', 'foreign_net'])
            ->map(function ($p) {
                $close = (float) ($p->value ?? 0);
                $prev  = (float) ($p->last_price ?? 0);
                $oVal  = (float) ($p->open ?? 0);
                $hVal  = (float) ($p->high ?? 0);
                $lVal  = (float) ($p->low ?? 0);

                $open = $oVal > 0 ? $oVal : ($prev > 0 ? $prev : $close);
                $high = $hVal > 0 ? max($hVal, $close, $open) : max($close, $open);
                $low  = $lVal > 0 ? min($lVal, $close, $open) : min($close, $open);

                return [
                    'date' => $p->date,
                    'value' => $close,
                    'open' => $open,
                    'high' => $high,
                    'low' => $low,
                    'volume' => (int) ($p->volume ?? 0),
                    'foreign_net' => (float) ($p->foreign_net ?? 0),
                ];
            });
            
        return response()->json($prices);
    }

    /**
     * Get Ringkasan Saham EOD history from local database.
     * Query Params:
     * - symbol / kode: (optional, e.g. BBCA)
     * - days: (optional, default 130, max 500)
     */
    public function index(Request $request)
    {
        $symbol = strtoupper($request->query('symbol', $request->query('kode', '')));
        $days = (int) $request->query('days', 130);
        if ($days <= 0) $days = 130;
        if ($days > 500) $days = 500;

        $query = DB::table('stock_prices');

        if ($symbol) {
            $query->where('kode', $symbol);
        }

        $records = $query->orderBy('date', 'desc')
            ->take($days * ($symbol ? 1 : 10))
            ->get();

        return response()->json([
            'status' => 'success',
            'symbol' => $symbol ?: 'ALL',
            'days_requested' => $days,
            'total_records' => $records->count(),
            'data' => $records,
        ]);
    }

    /**
     * Get 130-day time series structured specifically for RRG (Relative Rotation Graph) processing.
     * Query Params:
     * - days: (optional, default 130, max 365)
     * - symbols: (optional, comma-separated e.g. BBCA,BBRI,BMRI,TLKM,ASII)
     */
    public function rrg(Request $request)
    {
        $days = (int) $request->query('days', 130);
        if ($days <= 0) $days = 130;
        if ($days > 365) $days = 365;

        $symbolsInput = $request->query('symbols', '');
        $symbols = array_filter(array_map('trim', explode(',', strtoupper($symbolsInput))));

        if (empty($symbols)) {
            // Default top liquid & major market cap tickers for RRG matrix
            $symbols = [
                'BBCA', 'BBRI', 'BMRI', 'BBNI', 'AMMN', 'BREN', 'TLKM', 'ASII', 
                'UNTR', 'TPIA', 'INDF', 'ICBP', 'GOTO', 'CPIN', 'ADRO', 'PGAS', 
                'BRPT', 'KLBF', 'INKP', 'MEDC'
            ];
        }

        // Fetch distinct latest dates from database
        $dates = DB::table('stock_prices')
            ->select('date')
            ->distinct()
            ->orderBy('date', 'desc')
            ->take($days)
            ->pluck('date')
            ->sort()
            ->values()
            ->all();

        if (empty($dates)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Tidak ada data harga saham di database.'
            ], 404);
        }

        $minDate = $dates[0];
        $maxDate = end($dates);

        // Fetch prices for selected symbols
        $rows = DB::table('stock_prices')
            ->whereIn('kode', $symbols)
            ->whereBetween('date', [$minDate, $maxDate])
            ->orderBy('date', 'asc')
            ->get(['kode', 'date', 'open', 'high', 'low', 'close', 'volume', 'value', 'foreign_net']);

        $grouped = [];
        foreach ($symbols as $sym) {
            $grouped[$sym] = [];
        }

        foreach ($rows as $row) {
            $close = (float) $row->close;
            $oVal  = (float) $row->open;
            $hVal  = (float) $row->high;
            $lVal  = (float) $row->low;

            $open = $oVal > 0 ? $oVal : $close;
            $high = $hVal > 0 ? max($hVal, $close, $open) : max($close, $open);
            $low  = $lVal > 0 ? min($lVal, $close, $open) : min($close, $open);

            $grouped[$row->kode][] = [
                'date' => $row->date,
                'close' => $close,
                'open' => $open,
                'high' => $high,
                'low' => $low,
                'volume' => (int) $row->volume,
                'foreign_net' => (float) $row->foreign_net,
            ];
        }

        return response()->json([
            'status' => 'success',
            'days' => count($dates),
            'date_range' => [
                'start' => $minDate,
                'end' => $maxDate,
            ],
            'symbols' => array_keys($grouped),
            'data' => $grouped
        ]);
    }
}

<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use App\Models\Ticker;

class EmitenHubController extends Controller
{
    public function index(Request $request)
    {
        $query = Ticker::query();

        if ($request->search) {
            $query->where(function($q) use ($request) {
                $q->where('symbol', 'like', '%' . $request->search . '%')
                  ->orWhere('company_name', 'like', '%' . $request->search . '%');
            });
        }

        if ($request->sector) {
            $query->where('sector', $request->sector);
        }

        // Other filters (Market Cap, PER, Growth, Yield, Papan, Index) are not in DB yet.
        // We will pass them back to the frontend to keep the state.
        
        $tickers = $query->paginate(24)->withQueryString();

        // Get unique sectors for the dropdown
        $sectors = Ticker::whereNotNull('sector')->distinct()->pluck('sector');

        return Inertia::render('V2/EmitenHub/Index', [
            'tickers' => $tickers,
            'sectors' => $sectors,
            'filters' => $request->only([
                'search', 'sector', 'market_cap', 'per', 'growth', 'yield', 'papan', 'index_board'
            ]),
            'sectorApiKey' => config('services.sectors.key')
        ]);
    }

    public function show($symbol)
    {
        $ticker = Ticker::with([
            'documents' => function($q) { $q->latest()->take(10); },
            'financials' => function($q) { $q->latest('year')->latest('quarter')->take(10); },
            'bankMetrics' => function($q) { $q->latest('year')->latest('quarter')->take(10); },
        ])->where('symbol', strtoupper($symbol))->firstOrFail();

        $articles = $ticker->articles()->where('status', 'published')->latest()->take(5)->get();
        $disclosures = $ticker->disclosures()->with('kiBrief')->latest('date')->take(5)->get();

        $realtimePrice = $ticker->current_price ?? rand(1000, 10000);

        $isWatchlisted = false;
        if (auth()->check()) {
            $isWatchlisted = \App\Models\Watchlist::where('user_id', auth()->id())
                ->where('ticker_id', $ticker->id)
                ->exists();
        }

        return Inertia::render('V2/EmitenHub/Show', [
            'ticker' => $ticker,
            'articles' => $articles,
            'disclosures' => $disclosures,
            'realtimePrice' => $realtimePrice,
            'isWatchlisted' => $isWatchlisted,
        ]);
    }
    
    public function tickers()
    {
        $tickers = \Illuminate\Support\Facades\Cache::remember('market_tickers_db_v2', 300, function () {
            $symbols = ['BBCA', 'BBRI', 'BMRI', 'AMMN', 'BREN', 'TLKM', 'ASII', 'UNTR', 'TPIA', 'INDF'];

            $masterLogos = \Illuminate\Support\Facades\DB::table('master_stocks')
                ->whereIn('code', $symbols)
                ->pluck('logo_url', 'code');

            $results = [];

            foreach ($symbols as $symbol) {
                $rows = \Illuminate\Support\Facades\DB::table('stock_prices')
                    ->where('kode', $symbol)
                    ->orderBy('date', 'desc')
                    ->take(2)
                    ->get();

                $logoUrl = $masterLogos[$symbol] ?? ("https://assets.stockbit.com/logos/companies/" . $symbol . ".png");

                if ($rows->count() >= 2) {
                    $price = (float) $rows[0]->close;
                    $prevPrice = (float) $rows[1]->close;

                    $changePercent = 0;
                    if ($prevPrice > 0) {
                        $changePercent = (($price - $prevPrice) / $prevPrice) * 100;
                    }

                    $results[] = [
                        'symbol' => $symbol,
                        'price' => number_format($price, 0, ',', '.'),
                        'change' => ($changePercent > 0 ? '+' : '') . number_format($changePercent, 2) . '%',
                        'isUp' => $changePercent >= 0,
                        'logo_url' => $logoUrl,
                        'category' => 'stock'
                    ];
                } elseif ($rows->count() === 1) {
                    $price = (float) $rows[0]->close;
                    $results[] = [
                        'symbol' => $symbol,
                        'price' => number_format($price, 0, ',', '.'),
                        'change' => '0.00%',
                        'isUp' => true,
                        'logo_url' => $logoUrl,
                        'category' => 'stock'
                    ];
                }
            }

            return $results;
        });

        return response()->json($tickers);
    }
}

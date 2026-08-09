<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Inertia\Inertia;
use Inertia\Response;
use App\Models\Ticker;
use App\Models\Watchlist as UserWatchlistModel;

class WatchlistController extends Controller
{
    /**
     * Tampilkan Market Intelligence Watchlist Screener Harian (29 Strategi)
     * URL: /desk-brief/watchlist
     */
    public function index(): Response
    {
        $jsonPath = storage_path('app/watchlist_latest.json');
        
        $data = null;
        if (File::exists($jsonPath)) {
            $data = json_decode(File::get($jsonPath), true);
        }

        if (!$data) {
            $data = $this->getMockWatchlistData();
        }

        return Inertia::render('Watchlist/Index', [
            'watchlist' => $data,
        ]);
    }

    /**
     * Tampilkan Personal Watchlist pengguna terautentikasi (Saham Favorit)
     * URL: /watchlist
     */
    public function myWatchlist(): Response
    {
        $user = auth()->user();
        $watchlists = $user ? $user->watchlists()->with('ticker')->latest()->get() : [];

        return Inertia::render('Watchlist/Personal', [
            'watchlists' => $watchlists,
        ]);
    }

    /**
     * Toggle simpan/hapus saham dari Personal Watchlist user
     */
    public function toggle(Request $request, $tickerId)
    {
        $user = auth()->user();
        if (!$user) {
            return redirect()->route('login');
        }

        $ticker = Ticker::findOrFail($tickerId);

        $exists = UserWatchlistModel::where('user_id', $user->id)->where('ticker_id', $ticker->id)->first();

        if ($exists) {
            $exists->delete();
            return back()->with('success', $ticker->symbol . ' dihapus dari Watchlist pribadi.');
        } else {
            UserWatchlistModel::create([
                'user_id' => $user->id,
                'ticker_id' => $ticker->id,
            ]);
            return back()->with('success', $ticker->symbol . ' ditambahkan ke Watchlist pribadi.');
        }
    }

    /**
     * Endpoint API Internal modal detail saham (GET /api/watchlist/stock/{symbol})
     */
    public function showStock(string $symbol, Request $request)
    {
        $cleanSymbol = strtoupper(trim($symbol));
        $jsonPath = storage_path('app/watchlist_latest.json');

        $data = null;
        if (File::exists($jsonPath)) {
            $data = json_decode(File::get($jsonPath), true);
        }
        if (!$data) {
            $data = $this->getMockWatchlistData();
        }

        $stockDetail = null;
        $matchedScreeners = [];

        $sections = $data['sections'] ?? [];
        foreach ($sections as $sec) {
            foreach ($sec['screeners'] as $sc) {
                foreach ($sc['stocks'] as $st) {
                    if ($st['symbol'] === $cleanSymbol) {
                        if (!$stockDetail) {
                            $stockDetail = $st;
                        }
                        $matchedScreeners[] = [
                            'id'         => $sc['id'],
                            'name'       => $sc['name'],
                            'section'    => $sec['name'],
                            'tier'       => $sc['tier'],
                            'is_warning' => $sc['is_warning'] ?? false,
                        ];
                    }
                }
            }
        }

        if (!$stockDetail) {
            return response()->json(['message' => 'Saham tidak ditemukan dalam watchlist'], 404);
        }

        return response()->json([
            'symbol'        => $cleanSymbol,
            'name'          => $stockDetail['name'] ?? $cleanSymbol,
            'trade_date'    => $data['trade_date'] ?? date('Y-m-d'),
            'close'         => $stockDetail['close'] ?? 0,
            'chg_1d'        => $stockDetail['chg_1d'] ?? 0,
            'confirmations' => count($matchedScreeners),
            'metrics'       => [
                'dist_ma5'            => $stockDetail['dist_ma5'] ?? 0,
                'dist_ma20'           => $stockDetail['dist_ma20'] ?? 0,
                'vol_ratio_20'        => $stockDetail['vol_ratio_20'] ?? 0,
                'value'               => $stockDetail['value'] ?? 0,
                'high_20d'            => $stockDetail['high_20d'] ?? 0,
                'dist_high_20d'       => $stockDetail['dist_high_20d'] ?? 0,
                'low_20d'             => $stockDetail['low_20d'] ?? 0,
                'dist_low_20d'        => $stockDetail['dist_low_20d'] ?? 0,
                'bid_offer_imbalance' => rand(-50, 99),
                'foreign_net_5d'      => rand(-10, 50),
                'freq_trend'          => rand(1, 5),
                'market_cap_t'        => round(($stockDetail['value'] ?? 100000000) / 1000000, 2),
            ],
            'matched' => $matchedScreeners,
        ]);
    }

    private function getMockWatchlistData(): array
    {
        return [
            'trade_date' => '2026-08-07',
            'next_session' => '2026-08-10',
            'universe_size' => 957,
            'screened_count' => 215,
            'advancing_count' => 125,
            'sections' => [
                [
                    'id' => 'flow',
                    'name' => 'Aliran Dana',
                    'subtitle' => 'tekanan order, arus asing, dan perputaran saham beredar',
                    'screeners' => [
                        [
                            'id' => 'bid_pressure_foreign_inflow',
                            'name' => 'Bid Pressure + Foreign Inflow',
                            'tier' => 1,
                            'is_warning' => false,
                            'description' => 'Antrean beli jauh melebihi antrean jual, didorong oleh net buy asing yang signifikan dalam 5 hari bursa terakhir.',
                            'stocks' => [
                                [
                                    'symbol' => 'TMPO',
                                    'name' => 'Tempo Intimedia Tbk.',
                                    'close' => 149,
                                    'chg_1d' => -6.29,
                                    'dist_ma5' => 3.94,
                                    'dist_ma20' => 28.91,
                                    'vol_ratio_20' => 5.71,
                                    'value' => 25400000000,
                                    'high_20d' => 159,
                                    'dist_high_20d' => -6.29,
                                    'low_20d' => 102,
                                    'dist_low_20d' => 46.08,
                                    'confirmations' => 3,
                                ],
                                [
                                    'symbol' => 'DSSA',
                                    'name' => 'Dian Swastatika Sentosa Tbk',
                                    'close' => 975,
                                    'chg_1d' => 0.52,
                                    'dist_ma5' => 8.8,
                                    'dist_ma20' => 13.9,
                                    'vol_ratio_20' => 2.7,
                                    'value' => 1299400000000,
                                    'high_20d' => 975,
                                    'dist_high_20d' => 0.0,
                                    'low_20d' => 800,
                                    'dist_low_20d' => 21.9,
                                    'confirmations' => 11,
                                ],
                                [
                                    'symbol' => 'ADMR',
                                    'name' => 'Alamtri Minerals Indonesia Tbk.',
                                    'close' => 1620,
                                    'chg_1d' => 1.57,
                                    'dist_ma5' => 1.9,
                                    'dist_ma20' => 7.5,
                                    'vol_ratio_20' => 1.2,
                                    'value' => 34488000000,
                                    'high_20d' => 1655,
                                    'dist_high_20d' => -2.1,
                                    'low_20d' => 1440,
                                    'dist_low_20d' => 12.5,
                                    'confirmations' => 5,
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }
}

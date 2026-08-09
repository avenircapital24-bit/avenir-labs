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

        $allSections = array_merge($data['sections'] ?? [], $data['fundamental_sections'] ?? []);
        foreach ($allSections as $sec) {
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
            
            // Trading Sections (4 Kategori)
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
                                ['symbol' => 'TMPO', 'name' => 'Tempo Intimedia Tbk.', 'close' => 149, 'chg_1d' => -6.29, 'dist_ma5' => 3.94, 'dist_ma20' => 28.91, 'vol_ratio_20' => 5.71, 'value' => 25400000000, 'high_20d' => 159, 'dist_high_20d' => -6.29, 'low_20d' => 102, 'dist_low_20d' => 46.08, 'confirmations' => 3],
                                ['symbol' => 'DSSA', 'name' => 'Dian Swastatika Sentosa Tbk', 'close' => 975, 'chg_1d' => 0.52, 'dist_ma5' => 8.8, 'dist_ma20' => 13.9, 'vol_ratio_20' => 2.7, 'value' => 1299400000000, 'high_20d' => 975, 'dist_high_20d' => 0.0, 'low_20d' => 800, 'dist_low_20d' => 21.9, 'confirmations' => 11],
                                ['symbol' => 'ADMR', 'name' => 'Alamtri Minerals Indonesia Tbk.', 'close' => 1620, 'chg_1d' => 1.57, 'dist_ma5' => 1.9, 'dist_ma20' => 7.5, 'vol_ratio_20' => 1.2, 'value' => 34488000000, 'high_20d' => 1655, 'dist_high_20d' => -2.1, 'low_20d' => 1440, 'dist_low_20d' => 12.5, 'confirmations' => 5],
                            ],
                        ],
                    ],
                ],
                [
                    'id' => 'breakout',
                    'name' => 'Penembusan Resisten & Momentum',
                    'subtitle' => 'saham bergerak mendekati atau menembus titik tertinggi',
                    'screeners' => [
                        [
                            'id' => 'resistance_breakout_volume',
                            'name' => 'Resistance Breakout on Volume',
                            'tier' => 1,
                            'is_warning' => false,
                            'description' => 'Harga berhasil menembus resisten 20 hari diikuti dengan lonjakan volume di atas rata-rata.',
                            'stocks' => [
                                ['symbol' => 'DOOH', 'name' => 'Era Media Sejahtera Tbk.', 'close' => 270, 'chg_1d' => -1.5, 'dist_ma5' => 4.2, 'dist_ma20' => 12.1, 'vol_ratio_20' => 3.4, 'value' => 45000000000, 'high_20d' => 270, 'dist_high_20d' => 0.0, 'low_20d' => 210, 'dist_low_20d' => 28.5, 'confirmations' => 4],
                                ['symbol' => 'IATA', 'name' => 'MNC Energy Investments Tbk.', 'close' => 115, 'chg_1d' => -1.7, 'dist_ma5' => 2.1, 'dist_ma20' => 9.4, 'vol_ratio_20' => 2.8, 'value' => 18000000000, 'high_20d' => 118, 'dist_high_20d' => -2.5, 'low_20d' => 95, 'dist_low_20d' => 21.0, 'confirmations' => 5],
                            ],
                        ],
                    ],
                ],
                [
                    'id' => 'setup',
                    'name' => 'Retracement & Konsolidasi',
                    'subtitle' => 'setup teknikal awal sebelum konfirmasi arah',
                    'screeners' => [
                        [
                            'id' => 'calm_day_near_high',
                            'name' => 'Calm Day Near High',
                            'tier' => 2,
                            'is_warning' => false,
                            'description' => 'Saham konsolidasi dengan volatilitas rendah dekat harga tertinggi (pullback sehat).',
                            'stocks' => [
                                ['symbol' => 'BUVA', 'name' => 'Bukit Uluwatu Villa Tbk.', 'close' => 785, 'chg_1d' => -1.3, 'dist_ma5' => 1.1, 'dist_ma20' => 5.4, 'vol_ratio_20' => 0.9, 'value' => 12000000000, 'high_20d' => 800, 'dist_high_20d' => -1.8, 'low_20d' => 710, 'dist_low_20d' => 10.5, 'confirmations' => 3],
                                ['symbol' => 'SOCI', 'name' => 'Soechi Lines Tbk.', 'close' => 505, 'chg_1d' => 0.0, 'dist_ma5' => 0.5, 'dist_ma20' => 4.2, 'vol_ratio_20' => 0.8, 'value' => 8900000000, 'high_20d' => 515, 'dist_high_20d' => -1.9, 'low_20d' => 470, 'dist_low_20d' => 7.4, 'confirmations' => 4],
                            ],
                        ],
                    ],
                ],
                [
                    'id' => 'caution',
                    'name' => 'Perlu Kehati-hatian',
                    'subtitle' => 'sinyal distorsi atau tekanan jual yang perlu diwaspadai',
                    'screeners' => [
                        [
                            'id' => 'heavy_selling_pressure',
                            'name' => 'Heavy Offer Imbalance & Distribution',
                            'tier' => 3,
                            'is_warning' => true,
                            'description' => 'Antrean jual melimpah diiringi distribusi asing dan penurunan tajam di bawah MA20.',
                            'stocks' => [
                                ['symbol' => 'FUTR', 'name' => 'Futura Energi Global Tbk.', 'close' => 350, 'chg_1d' => -2.2, 'dist_ma5' => -3.1, 'dist_ma20' => -8.5, 'vol_ratio_20' => 1.8, 'value' => 15000000000, 'high_20d' => 390, 'dist_high_20d' => -10.2, 'low_20d' => 340, 'dist_low_20d' => 2.9, 'confirmations' => 3],
                                ['symbol' => 'KAQI', 'name' => 'Jantra Grupo Indonesia Tbk.', 'close' => 97, 'chg_1d' => 1.0, 'dist_ma5' => -1.2, 'dist_ma20' => -4.1, 'vol_ratio_20' => 1.1, 'value' => 7200000000, 'high_20d' => 105, 'dist_high_20d' => -7.6, 'low_20d' => 90, 'dist_low_20d' => 7.7, 'confirmations' => 3],
                            ],
                        ],
                    ],
                ],
            ],

            // Fundamental Investing Sections (3 Kategori)
            'fundamental_sections' => [
                [
                    'id' => 'growth',
                    'name' => 'Pertumbuhan',
                    'subtitle' => 'laba dan pendapatan yang tumbuh cepat dengan pengembalian modal tinggi',
                    'screeners' => [
                        [
                            'id' => 'compounding_earnings_growth',
                            'name' => 'Compounding Earnings Growth',
                            'tier' => 1,
                            'is_warning' => false,
                            'description' => 'Laba per saham tumbuh di atas 20% dibanding setahun lalu dan rata-rata di atas 20% per tahun selama tiga tahun, dengan ROE > 15%.',
                            'stocks' => [
                                ['symbol' => 'DSSA', 'name' => 'Dian Swastatika Sentosa Tbk', 'close' => 975, 'chg_1d' => 0.52, 'dist_ma5' => 8.8, 'dist_ma20' => 13.9, 'vol_ratio_20' => 2.7, 'value' => 1299400000000, 'high_20d' => 975, 'dist_high_20d' => 0.0, 'low_20d' => 800, 'dist_low_20d' => 21.9, 'confirmations' => 11],
                                ['symbol' => 'ADMR', 'name' => 'Alamtri Minerals Indonesia Tbk.', 'close' => 1620, 'chg_1d' => 1.57, 'dist_ma5' => 1.9, 'dist_ma20' => 7.5, 'vol_ratio_20' => 1.2, 'value' => 34488000000, 'high_20d' => 1655, 'dist_high_20d' => -2.1, 'low_20d' => 1440, 'dist_low_20d' => 12.5, 'confirmations' => 5],
                            ],
                        ],
                    ],
                ],
                [
                    'id' => 'value',
                    'name' => 'Nilai & Kualitas',
                    'subtitle' => 'kriteria mazhab investor klasik',
                    'screeners' => [
                        [
                            'id' => 'defensive_value_screen',
                            'name' => 'Defensive Value Screen',
                            'tier' => 2,
                            'is_warning' => false,
                            'description' => 'Harga murah terhadap laba dan nilai buku (PER ≤ 15, PBV ≤ 1.5), utang tidak berlebihan (DER ≤ 1), dan laba tetap positif.',
                            'stocks' => [
                                ['symbol' => 'TMPO', 'name' => 'Tempo Intimedia Tbk.', 'close' => 149, 'chg_1d' => -6.29, 'dist_ma5' => 3.94, 'dist_ma20' => 28.91, 'vol_ratio_20' => 5.71, 'value' => 25400000000, 'high_20d' => 159, 'dist_high_20d' => -6.29, 'low_20d' => 102, 'dist_low_20d' => 46.08, 'confirmations' => 3],
                                ['symbol' => 'SOCI', 'name' => 'Soechi Lines Tbk.', 'close' => 505, 'chg_1d' => 0.0, 'dist_ma5' => 0.5, 'dist_ma20' => 4.2, 'vol_ratio_20' => 0.8, 'value' => 8900000000, 'high_20d' => 515, 'dist_high_20d' => -1.9, 'low_20d' => 470, 'dist_low_20d' => 7.4, 'confirmations' => 4],
                            ],
                        ],
                    ],
                ],
                [
                    'id' => 'fwarn',
                    'name' => 'Perlu Kehati-hatian',
                    'subtitle' => 'laporan keuangan yang menunjukkan tekanan',
                    'screeners' => [
                        [
                            'id' => 'earnings_without_cash',
                            'name' => 'Earnings Without Cash',
                            'tier' => 3,
                            'is_warning' => true,
                            'description' => 'Laba bersih tercatat positif namun arus kas operasinya jauh lebih kecil atau negatif.',
                            'stocks' => [
                                ['symbol' => 'FUTR', 'name' => 'Futura Energi Global Tbk.', 'close' => 350, 'chg_1d' => -2.2, 'dist_ma5' => -3.1, 'dist_ma20' => -8.5, 'vol_ratio_20' => 1.8, 'value' => 15000000000, 'high_20d' => 390, 'dist_high_20d' => -10.2, 'low_20d' => 340, 'dist_low_20d' => 2.9, 'confirmations' => 3],
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }
}

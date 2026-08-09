<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Inertia\Inertia;
use Inertia\Response;

class WatchlistController extends Controller
{
    /**
     * Tampilkan halaman utama Watchlist
     */
    public function index(): Response
    {
        $jsonPath = storage_path('app/watchlist_latest.json');
        
        $data = null;
        if (File::exists($jsonPath)) {
            $data = json_decode(File::get($jsonPath), true);
        }

        // Jika cache belum tersedia, muat mock data bawaan dari PRD
        if (!$data) {
            $data = $this->getMockWatchlistData();
        }

        return Inertia::render('Watchlist/Index', [
            'watchlist' => $data,
        ]);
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

        // Cari saham di universe / sections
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

    /**
     * Data mock bawaan dari PRD Avenir Watchlist
     */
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
                        [
                            'id' => 'high_turnover_bid_pressure',
                            'name' => 'High Turnover + Bid Pressure',
                            'tier' => 1,
                            'is_warning' => false,
                            'description' => 'Nilai transaksi melampaui rata-rata 20 hari disertai akumulasi dominan antrean beli.',
                            'stocks' => [
                                [
                                    'symbol' => 'BBCA',
                                    'name' => 'Bank Central Asia Tbk.',
                                    'close' => 10250,
                                    'chg_1d' => 1.48,
                                    'dist_ma5' => 1.2,
                                    'dist_ma20' => 3.1,
                                    'vol_ratio_20' => 1.8,
                                    'value' => 850000000000,
                                    'high_20d' => 10300,
                                    'dist_high_20d' => -0.48,
                                    'low_20d' => 9800,
                                    'dist_low_20d' => 4.59,
                                    'confirmations' => 4,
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
                            ],
                        ],
                    ],
                ],
                [
                    'id' => 'breakout',
                    'name' => 'Breakout',
                    'subtitle' => 'penembusan titik resisten dan lonjakan harga ber volume tinggi',
                    'screeners' => [
                        [
                            'id' => 'volatile_resistance_breakout',
                            'name' => 'Volatile Resistance Breakout',
                            'tier' => 1,
                            'is_warning' => false,
                            'description' => 'Harga berhasil menembus tertinggi 20 hari diiringi lonjakan volume signifikan.',
                            'stocks' => [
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
                            ],
                        ],
                    ],
                ],
                [
                    'id' => 'caution',
                    'name' => 'Perlu Kehati-hatian',
                    'subtitle' => 'sinyal kelelahan tren, overbought, dan kenaikan tanpa dukungan volume',
                    'screeners' => [
                        [
                            'id' => 'crowded_advance',
                            'name' => 'Crowded Advance',
                            'tier' => 3,
                            'is_warning' => true,
                            'description' => 'Kenaikan beruntun tanpa koreksi sehat, indikasi risiko aksi profit taking.',
                            'stocks' => [
                                [
                                    'symbol' => 'AGAR',
                                    'name' => 'Asia Sejahtera Mina Tbk.',
                                    'close' => 1000,
                                    'chg_1d' => 9.89,
                                    'dist_ma5' => 22.4,
                                    'dist_ma20' => 85.2,
                                    'vol_ratio_20' => 12.5,
                                    'value' => 314000000,
                                    'high_20d' => 1000,
                                    'dist_high_20d' => 0.0,
                                    'low_20d' => 208,
                                    'dist_low_20d' => 380.7,
                                    'confirmations' => 6,
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }
}

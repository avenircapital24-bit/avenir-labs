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
            'trade_date'      => '2026-08-12',
            'next_session'    => '2026-08-13',
            'universe_size'   => 957,
            'screened_count'  => 215,
            'advancing_count' => 125,
            'track_days'      => 41,
            'track_from'      => '17 Jun 2026',

            // Konsensus trading: skor bersih >= +3
            'consensus' => [
                'active' => [
                    [
                        'symbol'            => 'DSSA',
                        'name'              => 'Dian Swastatika Sentosa Tbk',
                        'close'             => 975,
                        'chg_1d'            => 0.52,
                        'net_score'         => 5,
                        'entry_date'        => '2026-08-10',
                        'entry_days'        => 2,
                        'entry_ret'         => 1.04,
                        'matched_screeners' => ['Bid Pressure + Foreign Inflow', 'Resistance Breakout on Volume', 'MA Crossover Buy Signal'],
                        'warning_count'     => 0,
                    ],
                    [
                        'symbol'            => 'ADMR',
                        'name'              => 'Alamtri Minerals Indonesia Tbk.',
                        'close'             => 1615,
                        'chg_1d'            => 2.86,
                        'net_score'         => 4,
                        'entry_date'        => '2026-08-11',
                        'entry_days'        => 1,
                        'entry_ret'         => 2.86,
                        'matched_screeners' => ['MA Crossover Buy Signal', 'Bid Pressure + Foreign Inflow'],
                        'warning_count'     => 0,
                    ],
                    [
                        'symbol'            => 'HRTA',
                        'name'              => 'Hartadinata Abadi Tbk.',
                        'close'             => 2180,
                        'chg_1d'            => 1.39,
                        'net_score'         => 3,
                        'entry_date'        => '2026-08-10',
                        'entry_days'        => 2,
                        'entry_ret'         => -0.91,
                        'matched_screeners' => ['Calm Day Near High', 'Resistance Breakout on Volume'],
                        'warning_count'     => 1,
                    ],
                ],
                'removed' => [
                    [
                        'symbol'            => 'BUVA',
                        'name'              => 'Bukit Uluwatu Villa Tbk.',
                        'close'             => 770,
                        'chg_1d'            => -1.9,
                        'net_score'         => 3,
                        'entry_date'        => '2026-08-07',
                        'entry_days'        => 4,
                        'entry_ret'         => -2.5,
                        'matched_screeners' => ['Calm Day Near High'],
                        'warning_count'     => 0,
                    ],
                ],
            ],

            // Trading Sections (3 Kategori: buy / wait / avoid)
            'sections' => [
                [
                    'id'       => 'buy',
                    'badge'    => 'menarik',
                    'name'     => 'Layak Ditelusuri',
                    'subtitle' => 'memenuhi setidaknya satu strategi utama dengan konfirmasi volume dan arah',
                    'screeners' => [
                        [
                            'id'           => 'bid_pressure_foreign_inflow',
                            'name'         => 'Bid Pressure + Foreign Inflow',
                            'mech'         => 'Aliran dana',
                            'tier'         => 1,
                            'is_warning'   => false,
                            'description'  => 'Antrean beli jauh melebihi antrean jual, didorong oleh net buy asing yang signifikan dalam 5 hari bursa terakhir. Kombinasi ini menunjukkan akumulasi terkoordinasi dari pelaku institusional.',
                            'rules'        => ['Antrean beli > 0', 'Asing net buy 5h > 0%', 'Nilai transaksi >= 3M'],
                            'track_record' => ['win5' => 68, 'market5' => 51, 'excess' => 17, 'n' => 128],
                            'stocks' => [
                                ['symbol' => 'DSSA', 'name' => 'Dian Swastatika Sentosa Tbk', 'close' => 975, 'chg_1d' => 0.52, 'dist_ma5' => 8.8, 'dist_ma20' => 13.9, 'vol_ratio_20' => 2.7, 'value' => 1299400000000, 'bid_offer' => 45.2, 'foreign_5d' => 12.4, 'net_score' => 5],
                                ['symbol' => 'ADMR', 'name' => 'Alamtri Minerals Indonesia Tbk.', 'close' => 1615, 'chg_1d' => 2.86, 'dist_ma5' => 2.8, 'dist_ma20' => 8.2, 'vol_ratio_20' => 1.6, 'value' => 35528000000, 'bid_offer' => 32.1, 'foreign_5d' => 8.1, 'net_score' => 4],
                                ['symbol' => 'AGII', 'name' => 'Samator Indo Gas Tbk.', 'close' => 2900, 'chg_1d' => 0.35, 'dist_ma5' => 1.2, 'dist_ma20' => 5.4, 'vol_ratio_20' => 1.4, 'value' => 24900000000, 'bid_offer' => 28.9, 'foreign_5d' => 5.2, 'net_score' => 3],
                            ],
                        ],
                        [
                            'id'           => 'resistance_breakout_volume',
                            'name'         => 'Resistance Breakout on Volume',
                            'mech'         => 'Penembusan',
                            'tier'         => 1,
                            'is_warning'   => false,
                            'description'  => 'Harga berhasil menembus resisten puncak 20 hari dengan margin lebih dari 3%, disertai lonjakan volume di atas rata-rata.',
                            'rules'        => ['Harga > resisten CSA x 1.03', 'Volume > rata-rata 20h'],
                            'track_record' => ['win5' => 72, 'market5' => 51, 'excess' => 21, 'n' => 94],
                            'stocks' => [
                                ['symbol' => 'HRTA', 'name' => 'Hartadinata Abadi Tbk.', 'close' => 2180, 'chg_1d' => 1.39, 'dist_ma5' => 3.1, 'dist_ma20' => 9.7, 'vol_ratio_20' => 3.2, 'value' => 18600000000, 'bid_offer' => 22.1, 'foreign_5d' => 2.1, 'net_score' => 3],
                                ['symbol' => 'ACES', 'name' => 'Aspirasi Hidup Indonesia Tbk.', 'close' => 360, 'chg_1d' => 0.0, 'dist_ma5' => 1.8, 'dist_ma20' => 3.4, 'vol_ratio_20' => 1.1, 'value' => 11686000000, 'bid_offer' => -66.1, 'foreign_5d' => -3.5, 'net_score' => 2],
                            ],
                        ],
                        [
                            'id'           => 'ma_crossover_buy',
                            'name'         => 'MA Crossover Buy Signal',
                            'mech'         => 'Tren',
                            'tier'         => 1,
                            'is_warning'   => false,
                            'description'  => 'MA5 baru saja melewati MA20 dari bawah (golden cross), menandai awal potensi tren naik baru.',
                            'rules'        => ['MA5 baru potong MA20 dari bawah', 'MA5 naik & MA10 naik'],
                            'track_record' => ['win5' => 65, 'market5' => 51, 'excess' => 14, 'n' => 77],
                            'stocks' => [
                                ['symbol' => 'ADMR', 'name' => 'Alamtri Minerals Indonesia Tbk.', 'close' => 1615, 'chg_1d' => 2.86, 'dist_ma5' => 2.8, 'dist_ma20' => 8.2, 'vol_ratio_20' => 1.6, 'value' => 35528000000, 'bid_offer' => 32.1, 'foreign_5d' => 8.1, 'net_score' => 4],
                            ],
                        ],
                    ],
                ],
                [
                    'id'       => 'wait',
                    'badge'    => 'tunggu',
                    'name'     => 'Pantau Dulu',
                    'subtitle' => 'punya ciri menarik tapi belum ada konfirmasi arah yang kuat',
                    'screeners' => [
                        [
                            'id'           => 'calm_day_near_high',
                            'name'         => 'Calm Day Near High',
                            'mech'         => 'Konsolidasi',
                            'tier'         => 2,
                            'is_warning'   => false,
                            'description'  => 'Saham konsolidasi dengan volatilitas rendah di dekat puncak 20 hari. Pullback sehat setelah kenaikan — menunggu konfirmasi arah berikutnya.',
                            'rules'        => ['Harga dalam 5% dari puncak 20h', 'Volatilitas 20h rendah', 'Volume < rata-rata'],
                            'track_record' => ['win5' => 58, 'market5' => 51, 'excess' => 7, 'n' => 112],
                            'stocks' => [
                                ['symbol' => 'BUVA', 'name' => 'Bukit Uluwatu Villa Tbk.', 'close' => 785, 'chg_1d' => -1.3, 'dist_ma5' => 1.1, 'dist_ma20' => 5.4, 'vol_ratio_20' => 0.9, 'value' => 12000000000, 'bid_offer' => 15.2, 'foreign_5d' => 1.1, 'net_score' => 2],
                                ['symbol' => 'SOCI', 'name' => 'Soechi Lines Tbk.', 'close' => 505, 'chg_1d' => 0.0, 'dist_ma5' => 0.5, 'dist_ma20' => 4.2, 'vol_ratio_20' => 0.8, 'value' => 8900000000, 'bid_offer' => 8.4, 'foreign_5d' => 0.5, 'net_score' => 2],
                            ],
                        ],
                        [
                            'id'           => 'retracement_to_ma5',
                            'name'         => 'Retracement to MA5',
                            'mech'         => 'Retracement',
                            'tier'         => 2,
                            'is_warning'   => false,
                            'description'  => 'Harga menyentuh kembali MA5 dalam tren naik (MA5 > MA10 > MA20). Entry retracement klasik — tunggu konfirmasi penutupan di atas MA5.',
                            'rules'        => ['MA5 > MA10 > MA20', 'Harga menyentuh MA5', 'Tren naik 10h'],
                            'track_record' => ['win5' => 60, 'market5' => 51, 'excess' => 9, 'n' => 88],
                            'stocks' => [
                                ['symbol' => 'AADI', 'name' => 'Adaro Andalan Indonesia Tbk.', 'close' => 9350, 'chg_1d' => 0.81, 'dist_ma5' => 0.8, 'dist_ma20' => 4.2, 'vol_ratio_20' => 1.1, 'value' => 46719000000, 'bid_offer' => -99.6, 'foreign_5d' => -2.5, 'net_score' => 1],
                            ],
                        ],
                    ],
                ],
                [
                    'id'       => 'avoid',
                    'badge'    => 'hindari',
                    'name'     => 'Perlu Kehati-hatian',
                    'subtitle' => 'sinyal tekanan jual, distribusi, atau distorsi yang perlu diwaspadai',
                    'screeners' => [
                        [
                            'id'           => 'heavy_offer_distribution',
                            'name'         => 'Heavy Offer Imbalance & Distribution',
                            'mech'         => 'Tekanan jual',
                            'tier'         => 3,
                            'is_warning'   => true,
                            'description'  => 'Antrean jual melimpah diiringi distribusi asing dan penurunan di bawah MA20. Pola ini sering mendahului pelemahan lebih lanjut.',
                            'rules'        => ['Antrean jual dominan < -30%', 'Asing net sell 5h', 'Harga < MA20'],
                            'track_record' => ['win5' => 34, 'market5' => 51, 'excess' => -17, 'n' => 64],
                            'stocks' => [
                                ['symbol' => 'FUTR', 'name' => 'Futura Energi Global Tbk.', 'close' => 350, 'chg_1d' => -2.2, 'dist_ma5' => -3.1, 'dist_ma20' => -8.5, 'vol_ratio_20' => 1.8, 'value' => 15000000000, 'bid_offer' => -45.2, 'foreign_5d' => -8.4, 'net_score' => -2],
                                ['symbol' => 'KAQI', 'name' => 'Jantra Grupo Indonesia Tbk.', 'close' => 97, 'chg_1d' => 1.0, 'dist_ma5' => -1.2, 'dist_ma20' => -4.1, 'vol_ratio_20' => 1.1, 'value' => 7200000000, 'bid_offer' => -28.9, 'foreign_5d' => -3.1, 'net_score' => -1],
                            ],
                        ],
                        [
                            'id'           => 'breakdown_below_support',
                            'name'         => 'Breakdown Below Support',
                            'mech'         => 'Penembusan bawah',
                            'tier'         => 3,
                            'is_warning'   => true,
                            'description'  => 'Harga menembus support CSA lebih dari 3% ke bawah.',
                            'rules'        => ['Harga < support CSA x 0.97', 'Tren turun (lower highs & lows)'],
                            'track_record' => ['win5' => 31, 'market5' => 51, 'excess' => -20, 'n' => 48],
                            'stocks' => [
                                ['symbol' => 'ADHI', 'name' => 'Adhi Karya (Persero) Tbk.', 'close' => 144, 'chg_1d' => 0.0, 'dist_ma5' => -2.4, 'dist_ma20' => -9.1, 'vol_ratio_20' => 1.3, 'value' => 1604000000, 'bid_offer' => -93.7, 'foreign_5d' => -3.2, 'net_score' => -2],
                            ],
                        ],
                    ],
                ],
            ],

            // Fundamental / Investing Sections (4 Kategori: fgrow / fqual / fval / fwarn)
            'fundamental_sections' => [
                [
                    'id'       => 'fgrow',
                    'badge'    => 'menarik',
                    'name'     => 'Pertumbuhan Konsisten',
                    'subtitle' => 'laba dan pendapatan tumbuh cepat dengan pengembalian modal tinggi',
                    'screeners' => [
                        [
                            'id'           => 'compounding_earnings_growth',
                            'name'         => 'Compounding Earnings Growth',
                            'mech'         => 'Pertumbuhan',
                            'tier'         => 1,
                            'is_warning'   => false,
                            'description'  => 'Laba per saham tumbuh lebih dari 20% dibanding setahun lalu dan rata-rata lebih dari 20% per tahun selama tiga tahun, dengan ROE di atas 15%.',
                            'rules'        => ['EPS YoY > 20%', 'EPS CAGR 3 tahun > 20%', 'ROE >= 15%'],
                            'track_record' => null,
                            'stocks' => [
                                ['symbol' => 'HRTA', 'name' => 'Hartadinata Abadi Tbk.', 'close' => 2180, 'chg_1d' => 1.39, 'value' => 18600000000, 'roe' => 30.29, 'per' => 10.26, 'pbv' => 3.11, 'der' => 2.9, 'eps_yoy' => 36.5, 'eps_cagr3' => 22.4, 'period' => 'Q4 2025', 'net_score' => 4],
                                ['symbol' => 'DSSA', 'name' => 'Dian Swastatika Sentosa Tbk', 'close' => 975, 'chg_1d' => 0.52, 'value' => 1299400000000, 'roe' => 36.0, 'per' => 2.6, 'pbv' => 0.93, 'der' => 0.78, 'eps_yoy' => 25.1, 'eps_cagr3' => 28.3, 'period' => 'Q4 2025', 'net_score' => 5],
                                ['symbol' => 'ADMR', 'name' => 'Alamtri Minerals Indonesia Tbk.', 'close' => 1615, 'chg_1d' => 2.86, 'value' => 35528000000, 'roe' => 15.79, 'per' => 17.83, 'pbv' => 2.82, 'der' => 0.68, 'eps_yoy' => 21.2, 'eps_cagr3' => 24.1, 'period' => 'Q4 2025', 'net_score' => 4],
                            ],
                        ],
                        [
                            'id'           => 'high_roe_quality_growth',
                            'name'         => 'High ROE Quality Growth',
                            'mech'         => 'Kualitas modal',
                            'tier'         => 1,
                            'is_warning'   => false,
                            'description'  => 'ROE sangat tinggi dan stabil. Pertumbuhan pendapatan dua digit membuktikan skala bisnis.',
                            'rules'        => ['ROE (TTM) >= 20%', 'Pendapatan YoY >= 10%', 'D/E <= 1,5 (non-keuangan)'],
                            'track_record' => null,
                            'stocks' => [
                                ['symbol' => 'BBCA', 'name' => 'Bank Central Asia Tbk.', 'close' => 6450, 'chg_1d' => -0.31, 'value' => 1586828000000, 'roe' => 20.43, 'per' => 13.82, 'pbv' => 2.82, 'der' => 4.6, 'eps_yoy' => 5.2, 'eps_cagr3' => 12.8, 'period' => 'Q4 2025', 'net_score' => 3],
                                ['symbol' => 'BMRI', 'name' => 'Bank Mandiri (Persero) Tbk.', 'close' => 4720, 'chg_1d' => 0.43, 'value' => 2829948000000, 'roe' => 17.19, 'per' => 7.83, 'pbv' => 1.35, 'der' => 6.76, 'eps_yoy' => 2.2, 'eps_cagr3' => 8.4, 'period' => 'Q4 2025', 'net_score' => 2],
                            ],
                        ],
                    ],
                ],
                [
                    'id'       => 'fqual',
                    'badge'    => 'menarik',
                    'name'     => 'Kualitas Laba',
                    'subtitle' => 'laba didukung arus kas nyata, tidak bergantung pada akrual',
                    'screeners' => [
                        [
                            'id'           => 'quality_high_yield',
                            'name'         => 'Quality High Yield',
                            'mech'         => 'Kualitas + Nilai',
                            'tier'         => 1,
                            'is_warning'   => false,
                            'description'  => 'Marjin bersih tinggi dan konversi laba ke kas sangat sehat.',
                            'rules'        => ['ROE >= 15%', 'Marjin bersih >= 12%', 'Kas operasi >= 1x laba bersih', 'D/E <= 1,5 (non-keuangan)'],
                            'track_record' => null,
                            'stocks' => [
                                ['symbol' => 'ESSA', 'name' => 'Surya Esa Perkasa Tbk.', 'close' => 710, 'chg_1d' => -0.28, 'value' => 10850000000, 'roe' => 6.9, 'npm' => 27.5, 'cash_conv' => 1.4, 'der' => 0.11, 'per' => 18.09, 'period' => 'Q4 2025', 'net_score' => 2],
                                ['symbol' => 'AALI', 'name' => 'Astra Agro Lestari Tbk.', 'close' => 7175, 'chg_1d' => -0.35, 'value' => 6534000000, 'roe' => 12.4, 'npm' => 14.2, 'cash_conv' => 1.2, 'der' => 0.56, 'per' => 9.8, 'period' => 'Q4 2025', 'net_score' => 2],
                            ],
                        ],
                    ],
                ],
                [
                    'id'       => 'fval',
                    'badge'    => 'tunggu',
                    'name'     => 'Nilai',
                    'subtitle' => 'dihargai murah relatif terhadap kualitas fundamentalnya',
                    'screeners' => [
                        [
                            'id'           => 'defensive_value_screen',
                            'name'         => 'Defensive Value Screen',
                            'mech'         => 'Nilai',
                            'tier'         => 2,
                            'is_warning'   => false,
                            'description'  => 'Harga murah terhadap laba dan nilai buku, utang tidak berlebihan, dan laba tetap positif. Klasik Benjamin Graham.',
                            'rules'        => ['PER <= 15', 'PBV <= 1,5', 'D/E <= 1 (non-keuangan)', 'Laba bersih (TTM) > 0'],
                            'track_record' => null,
                            'stocks' => [
                                ['symbol' => 'ADRO', 'name' => 'Alamtri Resources Indonesia Tbk.', 'close' => 2520, 'chg_1d' => -0.39, 'value' => 44140000000, 'roe' => 8.95, 'per' => 10.09, 'pbv' => 0.9, 'der' => 0.36, 'npm' => 8.5, 'period' => 'Q4 2025', 'net_score' => 2],
                                ['symbol' => 'INDF', 'name' => 'Indofood Sukses Makmur Tbk.', 'close' => 6350, 'chg_1d' => 0.0, 'value' => 79496000000, 'roe' => 8.89, 'per' => 5.22, 'pbv' => 0.46, 'der' => 0.81, 'npm' => 9.2, 'period' => 'Q4 2025', 'net_score' => 2],
                            ],
                        ],
                        [
                            'id'           => 'cheap_high_return_capital',
                            'name'         => 'Cheap High Return on Capital',
                            'mech'         => 'Nilai',
                            'tier'         => 2,
                            'is_warning'   => false,
                            'description'  => 'Pengembalian tinggi atas modal yang dipakai, namun dihargai murah terhadap laba operasinya.',
                            'rules'        => ['EV/EBIT <= 12', 'ROIC (TTM) >= 15%'],
                            'track_record' => null,
                            'stocks' => [
                                ['symbol' => 'AADI', 'name' => 'Adaro Andalan Indonesia Tbk.', 'close' => 9350, 'chg_1d' => 0.81, 'value' => 46719000000, 'roe' => 20.83, 'per' => 6.88, 'pbv' => 1.43, 'der' => 0.56, 'npm' => 15.8, 'period' => 'Q4 2025', 'net_score' => 3],
                            ],
                        ],
                    ],
                ],
                [
                    'id'       => 'fwarn',
                    'badge'    => 'hindari',
                    'name'     => 'Perlu Kehati-hatian',
                    'subtitle' => 'laporan keuangan yang menunjukkan tekanan',
                    'screeners' => [
                        [
                            'id'           => 'earnings_without_cash',
                            'name'         => 'Earnings Without Cash',
                            'mech'         => 'Kualitas laba',
                            'tier'         => 3,
                            'is_warning'   => true,
                            'description'  => 'Laba bersih tercatat positif namun arus kas operasinya jauh lebih kecil, bahkan negatif.',
                            'rules'        => ['Laba bersih (TTM) > 0', 'Kas operasi < 0,5 x laba bersih'],
                            'track_record' => null,
                            'stocks' => [
                                ['symbol' => 'AGAR', 'name' => 'Asia Sejahtera Mina Tbk.', 'close' => 1030, 'chg_1d' => -14.87, 'value' => 5464000000, 'roe' => null, 'per' => null, 'pbv' => null, 'der' => null, 'npm' => null, 'period' => 'Q4 2025', 'net_score' => -1],
                            ],
                        ],
                        [
                            'id'           => 'heavy_balance_sheet',
                            'name'         => 'Heavy Balance Sheet',
                            'mech'         => 'Struktur modal',
                            'tier'         => 3,
                            'is_warning'   => true,
                            'description'  => 'Liabilitas lebih dari dua kali ekuitas dengan pengembalian ekuitas yang tidak memadai. Emiten sektor keuangan dikecualikan.',
                            'rules'        => ['Bukan sektor keuangan', 'D/E > 2', 'ROE < 20%'],
                            'track_record' => null,
                            'stocks' => [
                                ['symbol' => 'GOTO', 'name' => 'GoTo Gojek Tokopedia Tbk.', 'close' => 51, 'chg_1d' => -1.92, 'value' => 45757600000, 'roe' => -4.13, 'per' => null, 'pbv' => 2.03, 'der' => 0.59, 'npm' => null, 'period' => 'Q4 2025', 'net_score' => -2],
                                ['symbol' => 'CUAN', 'name' => 'Petrindo Jaya Kreasi Tbk.', 'close' => 1060, 'chg_1d' => -1.85, 'value' => 112420000000, 'roe' => 21.48, 'per' => 52.77, 'pbv' => 11.34, 'der' => 3.3, 'npm' => 12.1, 'period' => 'Q4 2025', 'net_score' => -1],
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }
}

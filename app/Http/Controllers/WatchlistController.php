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
    public function index(Request $request): Response
    {
        // ?lama=1 membuka halaman sebelumnya, untuk membandingkan atau bila versi baru bermasalah.
        if (\App\Services\WatchlistV3\WatchlistStore::dipakai() && ! $request->boolean('lama')) {
            return Inertia::render('V2/WatchlistV3', WatchlistV3Controller::props(app(\App\Services\WatchlistV3\WatchlistStore::class)->meta()));
        }

        $jsonPath = storage_path('app/watchlist_latest.json');
        $requestedDate = $request->query('date');
        $mtime = File::exists($jsonPath) ? File::lastModified($jsonPath) : 0;
        $cacheKey = "watchlist_processed_v2_{$mtime}_" . ($requestedDate ?? 'latest');

        $data = \Illuminate\Support\Facades\Cache::remember($cacheKey, 3600, function () use ($jsonPath, $requestedDate) {
            $data = null;
            if (File::exists($jsonPath)) {
                $data = json_decode(File::get($jsonPath), true);
            }

            if (!$data) {
                $data = $this->getMockWatchlistData();
            }

            $history = $data['history'] ?? [];

            if ($requestedDate && isset($data['history'][$requestedDate])) {
                $historyData = $data['history'][$requestedDate];
                $historyData['days'] = $data['days'] ?? array_keys($data['history'] ?? []);
                $data = $historyData;
            }

            // Hapus kamus history raksasa agar payload Inertia ringan (<300 KB) & lolos limit history.state Firefox
            unset($data['history']);

            $this->ensureConsensusData($data);
            $this->ensureKinerjaKonsensusData($data, $history);
            $this->attachLogosToWatchlist($data);

            return $data;
        });

        $tesisFlag = config('services.watchlist.tesis_coming_soon');
        $tesisComingSoon = $tesisFlag !== null
            ? filter_var($tesisFlag, FILTER_VALIDATE_BOOLEAN)
            : app()->environment('production');

        return Inertia::render('V2/Watchlist', [
            'watchlist' => $data,
            'tesisComingSoon' => $tesisComingSoon,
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

        return Inertia::render('V2/PersonalWatchlist', [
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

        // Cari data konsensus jika ada
        $consensusInfo = null;
        if (isset($data['consensus']['active'])) {
            foreach ($data['consensus']['active'] as $c) {
                if ($c['symbol'] === $cleanSymbol) {
                    $consensusInfo = $c;
                    break;
                }
            }
        }

        // Hitung atau ambil levels data
        $close = $stockDetail['close'] ?? 0;
        $atr = $stockDetail['atr'] ?? $stockDetail['metrics']['atr_pct'] ?? 3.5;
        $distMa5 = $stockDetail['dist_ma5'] ?? $stockDetail['metrics']['dist_ma5'] ?? 1.5;
        $ma5 = $close / (1 + ($distMa5 / 100));

        $bawah = ($distMa5 > 0 && $ma5 > 0) ? $ma5 : $close * 0.99;
        $atas  = $close;

        $status = $distMa5 > 7 ? 'melar' : (($distMa5 >= 0 && $distMa5 <= 3) ? 'ideal' : 'wajar');
        $levels = $consensusInfo['levels'] ?? [
            'dari'     => round(min($bawah, $atas)),
            'sampai'   => round(max($bawah, $atas)),
            'tp1'      => round($close * (1 + 1.5 * $atr / 100)),
            'tp2'      => round($close * (1 + 3.0 * $atr / 100)),
            'batas'    => round($close * (1 - 1.5 * $atr / 100)),
            'resisten' => $stockDetail['high_20d'] ?? round($close * 1.05),
            'status'   => $status,
            'atr'      => $atr,
        ];

        $dbLogo = \DB::table('master_stocks')->where('code', $cleanSymbol)->value('logo_url');
        $logoUrl = $stockDetail['logo_url'] ?? ($dbLogo ?: "https://assets.stockbit.com/logos/companies/{$cleanSymbol}.png");

        return response()->json([
            'symbol'        => $cleanSymbol,
            'name'          => $stockDetail['name'] ?? $cleanSymbol,
            'logo_url'      => $logoUrl,
            'trade_date'    => $data['trade_date'] ?? date('Y-m-d'),
            'close'         => $close,
            'chg_1d'        => $stockDetail['chg_1d'] ?? 0,
            'net_score'     => $stockDetail['net_score'] ?? count($matchedScreeners),
            'confirmations' => count($matchedScreeners),
            'entry'         => $consensusInfo ? [
                'date' => $consensusInfo['entry_date'] ?? '2026-08-10',
                'days' => $consensusInfo['entry_days'] ?? 2,
                'ret'  => $consensusInfo['entry_ret'] ?? 1.04,
            ] : null,
            'levels'        => $levels,
            'metrics'       => [
                'dist_ma5'      => $distMa5,
                'dist_ma20'     => $stockDetail['dist_ma20'] ?? $stockDetail['metrics']['dist_ma20'] ?? 4.2,
                'vol_ratio_20'  => $stockDetail['vol_ratio_20'] ?? $stockDetail['metrics']['vol_ratio_20'] ?? 1.2,
                'value'         => $stockDetail['value'] ?? $stockDetail['metrics']['value'] ?? 15000000000,
                'r5_pct'        => $stockDetail['r5'] ?? $stockDetail['metrics']['r5_pct'] ?? 2.5,
                'atr_pct'       => $atr,
                'bid_offer'     => $stockDetail['bid_offer'] ?? $stockDetail['metrics']['bid_offer'] ?? 25.4,
                'foreign_5d'    => $stockDetail['foreign_5d'] ?? $stockDetail['metrics']['foreign_5d'] ?? 5.2,
                'freq_trend'    => $stockDetail['freq_trend'] ?? $stockDetail['metrics']['freq_trend'] ?? 0.12,
                'cls_pos'       => $stockDetail['cls_pos'] ?? $stockDetail['metrics']['cls_pos'] ?? 75,
                'turnover'      => $stockDetail['turnover'] ?? $stockDetail['metrics']['turnover'] ?? 0.85,
                'mcap_t'        => $stockDetail['mcap_t'] ?? $stockDetail['metrics']['mcap_t'] ?? 4.5,
            ],
            'matched' => $matchedScreeners,
        ]);
    }

    private function getMockWatchlistData(): array
    {
        return [
            'trade_date'      => '2026-08-12',
            'next_session'    => '2026-08-13',
            'days'            => ['2026-07-27', '2026-07-28', '2026-07-29', '2026-07-30', '2026-07-31', '2026-08-03', '2026-08-04', '2026-08-05', '2026-08-06', '2026-08-07', '2026-08-10', '2026-08-11', '2026-08-12'],
            'universe_size'   => 957,
            'screened_count'  => 215,
            'advancing_count' => 125,
            'track_days'      => 41,
            'track_from'      => '17 Jun 2026',

            // Konsensus trading v8: skor bersih >= +3 + data levels (Area entri, TP1, TP2, Batas risiko)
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
                        'matched_screeners' => ['Quiet Volume Strong Close', 'Bid Pressure + Foreign Inflow', 'Resistance Breakout on Volume'],
                        'warning_count'     => 0,
                        'levels'            => [
                            'dari'     => 965,
                            'sampai'   => 975,
                            'tp1'      => 1035,
                            'tp2'      => 1095,
                            'batas'    => 915,
                            'resisten' => 975,
                            'status'   => 'ideal', // 'ideal' | 'wajar' | 'melar'
                        ],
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
                        'matched_screeners' => ['Wide Range Quiet Frequency', 'Resistance Breakout on Volume', 'Bid Pressure + Foreign Inflow'],
                        'warning_count'     => 0,
                        'levels'            => [
                            'dari'     => 1570,
                            'sampai'   => 1615,
                            'tp1'      => 1710,
                            'tp2'      => 1810,
                            'batas'    => 1520,
                            'resisten' => 1655,
                            'status'   => 'ideal',
                        ],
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
                        'matched_screeners' => ['Calm Day Near High', 'Volatile Resistance Breakout'],
                        'warning_count'     => 1,
                        'levels'            => [
                            'dari'     => 2115,
                            'sampai'   => 2180,
                            'tp1'      => 2310,
                            'tp2'      => 2440,
                            'batas'    => 2050,
                            'resisten' => 2220,
                            'status'   => 'wajar',
                        ],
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

            // Trading Sections v8 (4 Kategori: hit / buy / wait / avoid)
            'sections' => [
                [
                    'id'       => 'hit',
                    'badge'    => 'menarik',
                    'name'     => 'Peluang Kenaikan Tertinggi',
                    'subtitle' => 'disusun khusus untuk memaksimalkan peluang kenaikan di atas 2% dalam lima hari bursa',
                    'screeners' => [
                        [
                            'id'           => 'quiet_volume_strong_close',
                            'name'         => 'Quiet Volume Strong Close',
                            'mech'         => 'Peluang naik',
                            'tier'         => 1,
                            'is_warning'   => false,
                            'description'  => 'Saham bergejolak yang ditutup di bagian atas rentang hariannya, namun volumenya justru di bawah rata-rata. Kenaikan yang tidak disertai keramaian menyisakan ruang untuk lanjut.',
                            'rules'        => ['Volume < rata-rata', 'ATR > 4%', 'Penutupan > 60% rentang harian', 'Nilai transaksi >= 3M'],
                            'track_record' => ['win5' => 63, 'market5' => 51, 'excess' => 12, 'n' => 84],
                            'stocks'       => [
                                ['symbol' => 'DSSA', 'name' => 'Dian Swastatika Sentosa Tbk', 'close' => 975, 'chg_1d' => 0.52, 'dist_ma5' => 8.8, 'dist_ma20' => 13.9, 'vol_ratio_20' => 0.8, 'value' => 1299400000000, 'bid_offer' => 45.2, 'foreign_5d' => 12.4, 'net_score' => 5],
                            ],
                        ],
                        [
                            'id'           => 'wide_range_quiet_frequency',
                            'name'         => 'Wide Range Quiet Frequency',
                            'mech'         => 'Peluang naik',
                            'tier'         => 1,
                            'is_warning'   => false,
                            'description'  => 'Rentang pergerakan 10 hari lebar, frekuensi transaksi di bawah rata-rata, dan penutupan di bagian atas rentang harian. Peluang naik lebih dari 2% dalam lima hari: 70%.',
                            'rules'        => ['Rasio frekuensi < 1.0', 'Rentang 10 hari > 15%', 'Penutupan > 60% rentang harian', 'Nilai >= 3M'],
                            'track_record' => ['win5' => 70, 'market5' => 51, 'excess' => 19, 'n' => 62],
                            'stocks'       => [
                                ['symbol' => 'ADMR', 'name' => 'Alamtri Minerals Indonesia Tbk.', 'close' => 1615, 'chg_1d' => 2.86, 'dist_ma5' => 2.8, 'dist_ma20' => 8.2, 'vol_ratio_20' => 0.9, 'value' => 35528000000, 'bid_offer' => 32.1, 'foreign_5d' => 8.1, 'net_score' => 4],
                            ],
                        ],
                        [
                            'id'           => 'calm_day_near_high',
                            'name'         => 'Calm Day Near High',
                            'mech'         => 'Peluang naik',
                            'tier'         => 1,
                            'is_warning'   => false,
                            'description'  => 'Bergejolak, menempel di puncak 20 hari, tetapi hari ini bergerak tenang. Ini formula dengan peluang tertinggi untuk kenaikan lebih dari 2% keesokan harinya: 45% (dua kali lipat acuan).',
                            'rules'        => ['Perubahan hari ini < 2%', 'ATR > 4%', 'Jarak ke puncak 20h > -1%', 'Nilai >= 3M'],
                            'track_record' => ['win5' => 68, 'market5' => 51, 'excess' => 17, 'n' => 112],
                            'stocks'       => [
                                ['symbol' => 'HRTA', 'name' => 'Hartadinata Abadi Tbk.', 'close' => 2180, 'chg_1d' => 1.39, 'dist_ma5' => 3.1, 'dist_ma20' => 9.7, 'vol_ratio_20' => 0.7, 'value' => 18600000000, 'bid_offer' => 22.1, 'foreign_5d' => 2.1, 'net_score' => 3],
                                ['symbol' => 'BUVA', 'name' => 'Bukit Uluwatu Villa Tbk.', 'close' => 785, 'chg_1d' => -1.3, 'dist_ma5' => 1.1, 'dist_ma20' => 5.4, 'vol_ratio_20' => 0.9, 'value' => 12000000000, 'bid_offer' => 15.2, 'foreign_5d' => 1.1, 'net_score' => 2],
                            ],
                        ],
                    ],
                ],
                [
                    'id'       => 'buy',
                    'badge'    => 'menarik',
                    'name'     => 'Layak Ditelusuri',
                    'subtitle' => 'kondisinya terukur lebih baik daripada rata-rata pasar di dua periode pengujian terpisah',
                    'screeners' => [
                        [
                            'id'           => 'resistance_breakout_volume',
                            'name'         => 'Resistance Breakout on Volume',
                            'mech'         => 'Breakout',
                            'tier'         => 1,
                            'is_warning'   => false,
                            'description'  => 'Menembus resisten lebih dari 3% disertai volume di atas rata-rata. Penembusan yang diikuti volume menunjukkan permintaan nyata.',
                            'rules'        => ['Harga > resisten 20h x 1.03', 'Volume > 1,5x rata-rata 20h', 'Nilai >= 3M'],
                            'track_record' => ['win5' => 72, 'market5' => 51, 'excess' => 21, 'n' => 94],
                            'stocks'       => [
                                ['symbol' => 'DSSA', 'name' => 'Dian Swastatika Sentosa Tbk', 'close' => 975, 'chg_1d' => 0.52, 'dist_ma5' => 8.8, 'dist_ma20' => 13.9, 'vol_ratio_20' => 2.7, 'value' => 1299400000000, 'bid_offer' => 45.2, 'foreign_5d' => 12.4, 'net_score' => 5],
                                ['symbol' => 'HRTA', 'name' => 'Hartadinata Abadi Tbk.', 'close' => 2180, 'chg_1d' => 1.39, 'dist_ma5' => 3.1, 'dist_ma20' => 9.7, 'vol_ratio_20' => 3.2, 'value' => 18600000000, 'bid_offer' => 22.1, 'foreign_5d' => 2.1, 'net_score' => 3],
                            ],
                        ],
                        [
                            'id'           => 'bid_pressure_foreign_inflow',
                            'name'         => 'Bid Pressure + Foreign Inflow',
                            'mech'         => 'Aliran dana',
                            'tier'         => 1,
                            'is_warning'   => false,
                            'description'  => 'Antrean beli jauh melebihi antrean jual di penutupan, asing mencatat net buy sepekan, dan kapitalisasi masih di bawah Rp 5 triliun.',
                            'rules'        => ['Antrean beli > 25%', 'Asing net buy 5h > 0%', 'Kapitalisasi < Rp 5T', 'Nilai >= 3M'],
                            'track_record' => ['win5' => 68, 'market5' => 51, 'excess' => 17, 'n' => 128],
                            'stocks'       => [
                                ['symbol' => 'ADMR', 'name' => 'Alamtri Minerals Indonesia Tbk.', 'close' => 1615, 'chg_1d' => 2.86, 'dist_ma5' => 2.8, 'dist_ma20' => 8.2, 'vol_ratio_20' => 1.6, 'value' => 35528000000, 'bid_offer' => 32.1, 'foreign_5d' => 8.1, 'net_score' => 4],
                                ['symbol' => 'AGII', 'name' => 'Samator Indo Gas Tbk.', 'close' => 2900, 'chg_1d' => 0.35, 'dist_ma5' => 1.2, 'dist_ma20' => 5.4, 'vol_ratio_20' => 1.4, 'value' => 24900000000, 'bid_offer' => 28.9, 'foreign_5d' => 5.2, 'net_score' => 3],
                            ],
                        ],
                        [
                            'id'           => 'frequency_dry_up_weakness',
                            'name'         => 'Frequency Dry Up on Weakness',
                            'mech'         => 'Kejenuhan jual',
                            'tier'         => 1,
                            'is_warning'   => false,
                            'description'  => 'Harga melemah sepekan dan jumlah transaksi mengering lebih dari 20%. Peminat jual menipis, bukan bertambah.',
                            'rules'        => ['Return 5h < -3%', 'Tren frekuensi < -20%', 'Nilai >= 3M'],
                            'track_record' => ['win5' => 65, 'market5' => 51, 'excess' => 14, 'n' => 77],
                            'stocks'       => [
                                ['symbol' => 'ACES', 'name' => 'Aspirasi Hidup Indonesia Tbk.', 'close' => 360, 'chg_1d' => 0.0, 'dist_ma5' => 1.8, 'dist_ma20' => 3.4, 'vol_ratio_20' => 1.1, 'value' => 11686000000, 'bid_offer' => -66.1, 'foreign_5d' => -3.5, 'net_score' => 2],
                            ],
                        ],
                    ],
                ],
                [
                    'id'       => 'wait',
                    'badge'    => 'tunggu',
                    'name'     => 'Pantau Dulu',
                    'subtitle' => 'kondisinya menonjol tetapi hasilnya belum konsisten, atau peluang naik dan turunnya seimbang',
                    'screeners' => [
                        [
                            'id'           => 'volume_buildup_bid_support',
                            'name'         => 'Volume Build-Up with Bid Support',
                            'mech'         => 'Order book',
                            'tier'         => 2,
                            'is_warning'   => false,
                            'description'  => 'Rata-rata volume 5 hari naik >50% dibanding 5 hari sebelumnya DAN antrean beli dominan.',
                            'rules'        => ['Tren volume 10h > 50%', 'Antrean beli > 25%', 'Nilai >= 3M'],
                            'track_record' => ['win5' => 47, 'market5' => 51, 'excess' => -4, 'n' => 92],
                            'stocks'       => [
                                ['symbol' => 'SOCI', 'name' => 'Soechi Lines Tbk.', 'close' => 505, 'chg_1d' => 0.0, 'dist_ma5' => 0.5, 'dist_ma20' => 4.2, 'vol_ratio_20' => 0.8, 'value' => 8900000000, 'bid_offer' => 8.4, 'foreign_5d' => 0.5, 'net_score' => 2],
                            ],
                        ],
                        [
                            'id'           => 'far_above_ma20',
                            'name'         => 'Far Above MA20',
                            'mech'         => 'Momentum',
                            'tier'         => 2,
                            'is_warning'   => false,
                            'description'  => 'Harga >20% di atas MA20. Hasil simetris (peluang naik/turun seimbang). Tunggu konfirmasi arah.',
                            'rules'        => ['Jarak MA20 >= 20%', 'Nilai >= 5M'],
                            'track_record' => ['win5' => 50, 'market5' => 51, 'excess' => -1, 'n' => 68],
                            'stocks'       => [
                                ['symbol' => 'AADI', 'name' => 'Adaro Andalan Indonesia Tbk.', 'close' => 9350, 'chg_1d' => 0.81, 'dist_ma5' => 0.8, 'dist_ma20' => 4.2, 'vol_ratio_20' => 1.1, 'value' => 46719000000, 'bid_offer' => -99.6, 'foreign_5d' => -2.5, 'net_score' => 1],
                            ],
                        ],
                    ],
                ],
                [
                    'id'       => 'avoid',
                    'badge'    => 'hindari',
                    'name'     => 'Sebaiknya Dihindari',
                    'subtitle' => 'terukur berkinerja di bawah rata-rata pasar di dua periode pengujian; ditampilkan agar tidak keliru dikejar',
                    'screeners' => [
                        [
                            'id'           => 'overextended_spike',
                            'name'         => 'Overextended Spike',
                            'mech'         => 'Peringatan',
                            'tier'         => 3,
                            'is_warning'   => true,
                            'description'  => 'Melonjak >4% dengan volume berlipat. Membeli pada pembukaan berikutnya terukur merugi.',
                            'rules'        => ['Perubahan >= 4%', 'Rasio volume >= 2x', 'Nilai >= 5M'],
                            'track_record' => ['win5' => 34, 'market5' => 51, 'excess' => -17, 'n' => 64],
                            'stocks'       => [
                                ['symbol' => 'FUTR', 'name' => 'Futura Energi Global Tbk.', 'close' => 350, 'chg_1d' => -2.2, 'dist_ma5' => -3.1, 'dist_ma20' => -8.5, 'vol_ratio_20' => 1.8, 'value' => 15000000000, 'bid_offer' => -45.2, 'foreign_5d' => -8.4, 'net_score' => -2],
                            ],
                        ],
                        [
                            'id'           => 'oversold_below_ma20',
                            'name'         => 'Oversold Below MA20',
                            'mech'         => 'Pembalikan',
                            'tier'         => 3,
                            'is_warning'   => true,
                            'description'  => 'Tertekan >10% di bawah MA20. Murah bukan berarti akan memantul; kinerja terburuk pada pengujian.',
                            'rules'        => ['Jarak MA20 <= -10%', 'Nilai >= 5M'],
                            'track_record' => ['win5' => 31, 'market5' => 51, 'excess' => -20, 'n' => 48],
                            'stocks'       => [
                                ['symbol' => 'KAQI', 'name' => 'Jantra Grupo Indonesia Tbk.', 'close' => 97, 'chg_1d' => 1.0, 'dist_ma5' => -1.2, 'dist_ma20' => -4.1, 'vol_ratio_20' => 1.1, 'value' => 7200000000, 'bid_offer' => -28.9, 'foreign_5d' => -3.1, 'net_score' => -1],
                                ['symbol' => 'ADHI', 'name' => 'Adhi Karya (Persero) Tbk.', 'close' => 144, 'chg_1d' => 0.0, 'dist_ma5' => -2.4, 'dist_ma20' => -9.1, 'vol_ratio_20' => 1.3, 'value' => 1604000000, 'bid_offer' => -93.7, 'foreign_5d' => -3.2, 'net_score' => -2],
                            ],
                        ],
                    ],
                ],
            ],

            // Fundamental / Investing Sections v8 (3 Kategori: growth / value / fwarn)
            'fundamental_sections' => [
                [
                    'id'       => 'growth',
                    'badge'    => 'menarik',
                    'name'     => 'Pertumbuhan',
                    'subtitle' => 'laba dan pendapatan yang tumbuh cepat dengan pengembalian modal tinggi',
                    'screeners' => [
                        [
                            'id'           => 'compounding_earnings_growth',
                            'name'         => 'Compounding Earnings Growth',
                            'mech'         => 'Pertumbuhan',
                            'tier'         => 1,
                            'is_warning'   => false,
                            'description'  => 'Laba per saham tumbuh lebih dari 20% dibanding setahun lalu dan rata-rata lebih dari 20% per tahun selama tiga tahun, dengan ROE di atas 15%.',
                            'rules'        => ['EPS YoY > 20%', 'EPS CAGR 3 tahun > 20%', 'ROE (TTM) > 15%'],
                            'track_record' => null,
                            'stocks'       => [
                                ['symbol' => 'HRTA', 'name' => 'Hartadinata Abadi Tbk.', 'close' => 2180, 'chg_1d' => 1.39, 'value' => 18600000000, 'roe' => 30.29, 'per' => 10.26, 'pbv' => 3.11, 'der' => 2.9, 'eps_yoy' => 36.5, 'eps_cagr3' => 22.4, 'period' => 'Q4 2025', 'net_score' => 4],
                                ['symbol' => 'DSSA', 'name' => 'Dian Swastatika Sentosa Tbk', 'close' => 975, 'chg_1d' => 0.52, 'value' => 1299400000000, 'roe' => 36.0, 'per' => 2.6, 'pbv' => 0.93, 'der' => 0.78, 'eps_yoy' => 25.1, 'eps_cagr3' => 28.3, 'period' => 'Q4 2025', 'net_score' => 5],
                                ['symbol' => 'ADMR', 'name' => 'Alamtri Minerals Indonesia Tbk.', 'close' => 1615, 'chg_1d' => 2.86, 'value' => 35528000000, 'roe' => 15.79, 'per' => 17.83, 'pbv' => 2.82, 'der' => 0.68, 'eps_yoy' => 21.2, 'eps_cagr3' => 24.1, 'period' => 'Q4 2025', 'net_score' => 4],
                            ],
                        ],
                        [
                            'id'           => 'cash_backed_high_return',
                            'name'         => 'Cash-Backed High Return',
                            'mech'         => 'Kualitas',
                            'tier'         => 1,
                            'is_warning'   => false,
                            'description'  => 'Laba yang benar-benar berubah menjadi kas: arus kas operasi minimal 80% dari laba bersih, FCF positif, utang terkendali.',
                            'rules'        => ['Kas operasi (TTM) > 0,8x laba bersih', 'FCF (TTM) > 0', 'Liabilitas < 5x laba bersih', 'ROE >= 15%', 'ROIC >= 12%', 'Marjin bersih > 20%'],
                            'track_record' => null,
                            'stocks'       => [
                                ['symbol' => 'ESSA', 'name' => 'Surya Esa Perkasa Tbk.', 'close' => 710, 'chg_1d' => -0.28, 'value' => 10850000000, 'roe' => 6.9, 'npm' => 27.5, 'cash_conv' => 1.4, 'der' => 0.11, 'per' => 18.09, 'period' => 'Q4 2025', 'net_score' => 2],
                            ],
                        ],
                        [
                            'id'           => 'mid_cap_growth_fair_value',
                            'name'         => 'Mid Cap Growth at Fair Value',
                            'mech'         => 'Nilai & tumbuh',
                            'tier'         => 1,
                            'is_warning'   => false,
                            'description'  => 'Perusahaan berkapitalisasi menengah yang pendapatannya tumbuh kencang, marjin sehat, dan EV/EBIT <= 20.',
                            'rules'        => ['ROIC (TTM) > 10%', 'Kapitalisasi <= Rp 4T', 'Marjin bersih >= 10%', 'Pendapatan YoY > 25%', 'EV/EBIT <= 20'],
                            'track_record' => null,
                            'stocks'       => [
                                ['symbol' => 'AALI', 'name' => 'Astra Agro Lestari Tbk.', 'close' => 7175, 'chg_1d' => -0.35, 'value' => 6534000000, 'roe' => 12.4, 'npm' => 14.2, 'cash_conv' => 1.2, 'der' => 0.56, 'per' => 9.8, 'period' => 'Q4 2025', 'net_score' => 2],
                            ],
                        ],
                    ],
                ],
                [
                    'id'       => 'value',
                    'badge'    => 'menarik',
                    'name'     => 'Nilai & Kualitas',
                    'subtitle' => 'kriteria mazhab investor klasik',
                    'screeners' => [
                        [
                            'id'           => 'defensive_value_screen',
                            'name'         => 'Defensive Value Screen',
                            'mech'         => 'Nilai',
                            'tier'         => 2,
                            'is_warning'   => false,
                            'description'  => 'Harga murah terhadap laba dan nilai buku, utang tidak berlebihan, dan laba tetap positif. Klasik Benjamin Graham.',
                            'rules'        => ['P/E <= 15', 'P/BV <= 1,5', 'P/E x P/BV <= 22,5', 'D/E <= 1 (non-keuangan)', 'Laba bersih > 0'],
                            'track_record' => null,
                            'stocks'       => [
                                ['symbol' => 'ADRO', 'name' => 'Alamtri Resources Indonesia Tbk.', 'close' => 2520, 'chg_1d' => -0.39, 'value' => 44140000000, 'roe' => 8.95, 'per' => 10.09, 'pbv' => 0.9, 'der' => 0.36, 'npm' => 8.5, 'period' => 'Q4 2025', 'net_score' => 2],
                                ['symbol' => 'INDF', 'name' => 'Indofood Sukses Makmur Tbk.', 'close' => 6350, 'chg_1d' => 0.0, 'value' => 79496000000, 'roe' => 8.89, 'per' => 5.22, 'pbv' => 0.46, 'der' => 0.81, 'npm' => 9.2, 'period' => 'Q4 2025', 'net_score' => 2],
                            ],
                        ],
                        [
                            'id'           => 'durable_return_on_equity',
                            'name'         => 'Durable Return on Equity',
                            'mech'         => 'Kualitas',
                            'tier'         => 2,
                            'is_warning'   => false,
                            'description'  => 'Pengembalian ekuitas tinggi yang bertahan, disertai konversi kas yang baik dan marjin tebal.',
                            'rules'        => ['ROE (TTM) >= 18%', 'Marjin bersih >= 12%', 'Kas operasi >= laba bersih', 'D/E <= 1,5'],
                            'track_record' => null,
                            'stocks'       => [
                                ['symbol' => 'BBCA', 'name' => 'Bank Central Asia Tbk.', 'close' => 6450, 'chg_1d' => -0.31, 'value' => 1586828000000, 'roe' => 20.43, 'per' => 13.82, 'pbv' => 2.82, 'der' => 4.6, 'eps_yoy' => 5.2, 'eps_cagr3' => 12.8, 'period' => 'Q4 2025', 'net_score' => 3],
                            ],
                        ],
                        [
                            'id'           => 'cheap_high_return_capital',
                            'name'         => 'Cheap High Return on Capital',
                            'mech'         => 'Nilai',
                            'tier'         => 2,
                            'is_warning'   => false,
                            'description'  => 'Perusahaan yang menghasilkan pengembalian tinggi atas modal yang dipakai, namun dihargai murah.',
                            'rules'        => ['EV/EBIT <= 12', 'ROIC (TTM) >= 15%'],
                            'track_record' => null,
                            'stocks'       => [
                                ['symbol' => 'AADI', 'name' => 'Adaro Andalan Indonesia Tbk.', 'close' => 9350, 'chg_1d' => 0.81, 'value' => 46719000000, 'roe' => 20.83, 'per' => 6.88, 'pbv' => 1.43, 'der' => 0.56, 'npm' => 15.8, 'period' => 'Q4 2025', 'net_score' => 3],
                            ],
                        ],
                        [
                            'id'           => 'growth_at_reasonable_price',
                            'name'         => 'Growth at Reasonable Price',
                            'mech'         => 'Tumbuh wajar',
                            'tier'         => 2,
                            'is_warning'   => false,
                            'description'  => 'Rasio harga terhadap laba lebih rendah daripada laju pertumbuhan labanya sendiri (PEG <= 1).',
                            'rules'        => ['PEG <= 1', 'Pertumbuhan EPS > 15%', 'D/E <= 1,5'],
                            'track_record' => null,
                            'stocks'       => [
                                ['symbol' => 'BMRI', 'name' => 'Bank Mandiri (Persero) Tbk.', 'close' => 4720, 'chg_1d' => 0.43, 'value' => 2829948000000, 'roe' => 17.19, 'per' => 7.83, 'pbv' => 1.35, 'der' => 6.76, 'eps_yoy' => 2.2, 'eps_cagr3' => 8.4, 'period' => 'Q4 2025', 'net_score' => 2],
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
                            'stocks'       => [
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
                            'stocks'       => [
                                ['symbol' => 'GOTO', 'name' => 'GoTo Gojek Tokopedia Tbk.', 'close' => 51, 'chg_1d' => -1.92, 'value' => 45757600000, 'roe' => -4.13, 'per' => null, 'pbv' => 2.03, 'der' => 0.59, 'npm' => null, 'period' => 'Q4 2025', 'net_score' => -2],
                                ['symbol' => 'CUAN', 'name' => 'Petrindo Jaya Kreasi Tbk.', 'close' => 1060, 'chg_1d' => -1.85, 'value' => 112420000000, 'roe' => 21.48, 'per' => 52.77, 'pbv' => 11.34, 'der' => 3.3, 'npm' => 12.1, 'period' => 'Q4 2025', 'net_score' => -1],
                            ],
                        ],
                        [
                            'id'           => 'shrinking_earnings',
                            'name'         => 'Shrinking Earnings',
                            'mech'         => 'Pertumbuhan',
                            'tier'         => 3,
                            'is_warning'   => true,
                            'description'  => 'Laba per saham turun lebih dari 20% dibanding setahun lalu.',
                            'rules'        => ['EPS YoY < -20%'],
                            'track_record' => null,
                            'stocks'       => [
                                ['symbol' => 'EXCL', 'name' => 'XL Axiata Tbk.', 'close' => 2200, 'chg_1d' => -1.35, 'value' => 35000000000, 'roe' => -14.75, 'per' => null, 'pbv' => 1.79, 'der' => 2.84, 'eps_yoy' => -243.22, 'period' => 'Q4 2025', 'net_score' => -2],
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }

    /**
     * Memastikan key 'net_score' pada setiap saham terhitung dan 'consensus' terisi presisi
     */
    private function ensureConsensusData(array &$data): void
    {
        // Pertahankan struktur konsensus presisi jika sudah dibangun oleh build_watchlist_trading.mjs
        if (!empty($data['consensus']['active4']) || !empty($data['consensus']['active3'])) {
            return;
        }

        // 1. Calculate net_score for trading sections
        $tradingHits = [];
        $tradingDetails = [];
        foreach ($data['sections'] ?? [] as $sec) {
            $isWarnSec = ($sec['badge'] ?? '') === 'hindari';
            foreach ($sec['screeners'] ?? [] as $sc) {
                $isWarnSc = !empty($sc['is_warning']) || $isWarnSec;
                $scName = $sc['name'] ?? 'Screener';
                $stocks = $sc['stocks'] ?? [];
                // Batas top-10 per screener menurut nilai transaksi terbesar (PRD Bagian 4 & 6)
                usort($stocks, function ($a, $b) {
                    $va = (float)($a['value'] ?? $a['metrics']['value'] ?? 0);
                    $vb = (float)($b['value'] ?? $b['metrics']['value'] ?? 0);
                    return $vb <=> $va;
                });
                $top10Stocks = array_slice($stocks, 0, 10);
                foreach ($top10Stocks as $st) {
                    $sym = strtoupper($st['symbol'] ?? '');
                    if (!$sym) continue;

                    if (!isset($tradingHits[$sym])) {
                        $tradingHits[$sym] = ['pos' => 0, 'warn' => 0, 'screeners' => []];
                        $tradingDetails[$sym] = $st;
                    }
                    if ($isWarnSc) {
                        $tradingHits[$sym]['warn']++;
                    } else {
                        $tradingHits[$sym]['pos']++;
                        $tradingHits[$sym]['screeners'][] = $scName;
                    }
                }
            }
        }

        // Attach net_score to trading stock item only if missing
        if (isset($data['sections']) && is_array($data['sections'])) {
            for ($i = 0; $i < count($data['sections']); $i++) {
                for ($j = 0; $j < count($data['sections'][$i]['screeners'] ?? []); $j++) {
                    for ($k = 0; $k < count($data['sections'][$i]['screeners'][$j]['stocks'] ?? []); $k++) {
                        $sym = strtoupper($data['sections'][$i]['screeners'][$j]['stocks'][$k]['symbol'] ?? '');
                        if ($sym && !isset($data['sections'][$i]['screeners'][$j]['stocks'][$k]['net_score']) && isset($tradingHits[$sym])) {
                            $ns = $tradingHits[$sym]['pos'] - $tradingHits[$sym]['warn'];
                            $data['sections'][$i]['screeners'][$j]['stocks'][$k]['net_score'] = $ns;
                        }
                    }
                }
            }
        }

        // 2. Calculate net_score for fundamental investing sections
        $fundHits = [];
        foreach ($data['fundamental_sections'] ?? [] as $sec) {
            $isWarnSec = ($sec['badge'] ?? '') === 'hindari';
            foreach ($sec['screeners'] ?? [] as $sc) {
                $isWarnSc = !empty($sc['is_warning']) || $isWarnSec;
                foreach ($sc['stocks'] ?? [] as $st) {
                    $sym = strtoupper($st['symbol'] ?? '');
                    if (!$sym) continue;
                    if (!isset($fundHits[$sym])) {
                        $fundHits[$sym] = ['pos' => 0, 'warn' => 0];
                    }
                    if ($isWarnSc) {
                        $fundHits[$sym]['warn']++;
                    } else {
                        $fundHits[$sym]['pos']++;
                    }
                }
            }
        }

        // Attach net_score to every fundamental stock item if missing
        if (isset($data['fundamental_sections']) && is_array($data['fundamental_sections'])) {
            for ($i = 0; $i < count($data['fundamental_sections']); $i++) {
                for ($j = 0; $j < count($data['fundamental_sections'][$i]['screeners'] ?? []); $j++) {
                    for ($k = 0; $k < count($data['fundamental_sections'][$i]['screeners'][$j]['stocks'] ?? []); $k++) {
                        $sym = strtoupper($data['fundamental_sections'][$i]['screeners'][$j]['stocks'][$k]['symbol'] ?? '');
                        if ($sym && !isset($data['fundamental_sections'][$i]['screeners'][$j]['stocks'][$k]['net_score']) && isset($fundHits[$sym])) {
                            $ns = $fundHits[$sym]['pos'] - $fundHits[$sym]['warn'];
                            $data['fundamental_sections'][$i]['screeners'][$j]['stocks'][$k]['net_score'] = $ns;
                        }
                    }
                }
            }
        }

        // 3. Build consensus if empty
        if (empty($data['consensus']['active'])) {
            $tradeDate = $data['trade_date'] ?? date('Y-m-d');
            $buildCard = function ($sym, $hitInfo) use ($tradingDetails, $tradeDate) {
                $netScore = $hitInfo['pos'] - $hitInfo['warn'];
                $st = $tradingDetails[$sym];
                $close = (float)($st['close'] ?? $st['price'] ?? 0);
                $distMa5 = (float)($st['dist_ma5'] ?? 1.5);
                $atr = (float)($st['atr'] ?? 3.5);
                $ma5 = $distMa5 != 0 ? ($close / (1 + ($distMa5 / 100))) : ($close * 0.98);

                $bawah = min($close, $ma5);
                $atas = $close;
                $status = $distMa5 > 7 ? 'melar' : (($distMa5 >= 0 && $distMa5 <= 3) ? 'ideal' : 'wajar');

                return [
                    'symbol'            => $sym,
                    'name'              => $st['name'] ?? $sym,
                    'close'             => $close,
                    'chg_1d'            => (float)($st['chg_1d'] ?? 0),
                    'net_score'         => $netScore,
                    'entry_date'        => $tradeDate,
                    'entry_days'        => 1,
                    'entry_ret'         => (float)($st['chg_1d'] ?? 0),
                    'matched_screeners' => array_slice($hitInfo['screeners'], 0, 3),
                    'warning_count'     => $hitInfo['warn'],
                    'levels'            => [
                        'dari'     => round(min($bawah, $atas)),
                        'sampai'   => round(max($bawah, $atas)),
                        'tp1'      => round($close * (1 + 1.5 * $atr / 100)),
                        'tp2'      => round($close * (1 + 3.0 * $atr / 100)),
                        'batas'    => round($close * (1 - 1.5 * $atr / 100)),
                        'resisten' => (float)($st['high_20d'] ?? round($close * 1.05)),
                        'status'   => $status,
                    ],
                ];
            };

            $activeConsensus = [];
            foreach ($tradingHits as $sym => $hitInfo) {
                $netScore = $hitInfo['pos'] - $hitInfo['warn'];
                $st = $tradingDetails[$sym] ?? [];
                // Saringan rentang harian: saham dengan rngPct >= 10% tidak boleh masuk konsensus (PRD Bagian 6 & 12)
                $high = (float)($st['high_20d'] ?? $st['high'] ?? 0);
                $low = (float)($st['low_20d'] ?? $st['low'] ?? 0);
                $rngPct = ($low > 0 && $high >= $low) ? (100 * ($high / $low - 1)) : 0.0;
                if (!empty($st['metrics']['rng_pct'])) {
                    $rngPct = (float)$st['metrics']['rng_pct'];
                }
                $chg1d = abs((float)($st['chg_1d'] ?? $st['chg'] ?? 0));
                if ($rngPct >= 10.0 || $chg1d >= 10.0) {
                    continue;
                }

                if ($netScore >= 3) {
                    $activeConsensus[] = $buildCard($sym, $hitInfo);
                }
            }

            if (empty($activeConsensus)) {
                foreach ($tradingHits as $sym => $hitInfo) {
                    $st = $tradingDetails[$sym] ?? [];
                    $high = (float)($st['high_20d'] ?? $st['high'] ?? 0);
                    $low = (float)($st['low_20d'] ?? $st['low'] ?? 0);
                    $rngPct = ($low > 0 && $high >= $low) ? (100 * ($high / $low - 1)) : 0.0;
                    if (!empty($st['metrics']['rng_pct'])) {
                        $rngPct = (float)$st['metrics']['rng_pct'];
                    }
                    $chg1d = abs((float)($st['chg_1d'] ?? $st['chg'] ?? 0));
                    if ($rngPct >= 10.0 || $chg1d >= 10.0) {
                        continue;
                    }

                    $netScore = $hitInfo['pos'] - $hitInfo['warn'];
                    if ($netScore >= 2) {
                        $activeConsensus[] = $buildCard($sym, $hitInfo);
                    }
                }
            }

            usort($activeConsensus, function ($a, $b) {
                if ($b['net_score'] !== $a['net_score']) {
                    return $b['net_score'] <=> $a['net_score'];
                }
                return $b['close'] <=> $a['close'];
            });

            $active4 = array_values(array_filter($activeConsensus, fn($c) => $c['net_score'] >= 4));
            $active3 = array_values(array_filter($activeConsensus, fn($c) => $c['net_score'] === 3));

            $data['consensus'] = [
                'active'  => array_slice($activeConsensus, 0, 12),
                'active4' => array_slice($active4, 0, 12),
                'active3' => array_slice($active3, 0, 8),
                'removed' => [],
            ];
        }
    }

    /**
     * Hubungkan logo_url dari master_stocks untuk semua emiten pada watchlist
     */
    private function attachLogosToWatchlist(array &$data): void
    {
        $logoMap = [];
        try {
            $logoMap = \Illuminate\Support\Facades\Cache::remember('master_stocks_logo_map', 3600, function () {
                return \DB::table('master_stocks')
                    ->whereNotNull('code')
                    ->pluck('logo_url', 'code')
                    ->toArray();
            });
        } catch (\Throwable $e) {
            // Fallback jika database offline
        }

        $attachLogo = function (array &$stock) use ($logoMap) {
            if (isset($stock['symbol']) && !empty($stock['symbol'])) {
                $sym = strtoupper(trim($stock['symbol']));
                $dbLogo = $logoMap[$sym] ?? null;
                $stock['logo_url'] = $dbLogo ?: "https://assets.stockbit.com/logos/companies/{$sym}.png";
            }
        };

        foreach (['active', 'active4', 'active3', 'removed'] as $k) {
            if (isset($data['consensus'][$k]) && is_array($data['consensus'][$k])) {
                for ($i = 0; $i < count($data['consensus'][$k]); $i++) {
                    $attachLogo($data['consensus'][$k][$i]);
                }
            }
        }

        if (isset($data['sections']) && is_array($data['sections'])) {
            for ($i = 0; $i < count($data['sections']); $i++) {
                for ($j = 0; $j < count($data['sections'][$i]['screeners'] ?? []); $j++) {
                    for ($k = 0; $k < count($data['sections'][$i]['screeners'][$j]['stocks'] ?? []); $k++) {
                        $attachLogo($data['sections'][$i]['screeners'][$j]['stocks'][$k]);
                    }
                }
            }
        }

        if (isset($data['fundamental_sections']) && is_array($data['fundamental_sections'])) {
            for ($i = 0; $i < count($data['fundamental_sections']); $i++) {
                for ($j = 0; $j < count($data['fundamental_sections'][$i]['screeners'] ?? []); $j++) {
                    for ($k = 0; $k < count($data['fundamental_sections'][$i]['screeners'][$j]['stocks'] ?? []); $k++) {
                        $attachLogo($data['fundamental_sections'][$i]['screeners'][$j]['stocks'][$k]);
                    }
                }
            }
        }
    }

    /**
     * Memastikan struktur data kinerja_konsensus terisi dari kalkulasi backtest riil
     */
    private function ensureKinerjaKonsensusData(array &$data, array $history = []): void
    {
        if (isset($data['kinerja_konsensus']) && !empty($data['kinerja_konsensus'])) {
            return;
        }

        $data['kinerja_konsensus'] = app(\App\Services\WatchlistBacktestService::class)->runBacktest($data, $history);
    }

    /**
     * Analis AI (Gemini) untuk tab AI Screener (POST /api/watchlist/ai-assist).
     * Konteks ringkas (ringkasan pasar + kandidat teratas) dikirim dari frontend agar hemat token.
     */
    public function aiAssist(Request $request, \App\Services\DataduniaAiService $datadunia, \App\Services\GeminiService $gemini)
    {
        $validated = $request->validate([
            'question' => ['required', 'string', 'max:1200'],
            'context' => ['nullable', 'array'],
            'context.as_of' => ['nullable', 'string', 'max:20'],
            'context.summary' => ['nullable', 'array'],
            'context.current_query' => ['nullable', 'string', 'max:700'],
            'context.rows' => ['nullable', 'array', 'max:40'],
            'context.examples' => ['nullable', 'array', 'max:20'],
            'history' => ['nullable', 'array', 'max:8'],
            'history.*.role' => ['required_with:history', 'in:user,assistant'],
            'history.*.text' => ['required_with:history', 'string', 'max:4000'],
        ]);

        @set_time_limit(90);

        $useDatadunia = $datadunia->isConfigured();
        if (!$useDatadunia && !$gemini->isConfigured()) {
            return response()->json(['message' => 'Analis AI belum dikonfigurasi di server.'], 503);
        }

        $limiterKey = 'watchlist-ai-assist:' . $request->user()->id . ':' . now()->toDateString();
        $limit = (int) config($useDatadunia ? 'services.datadunia.daily_limit' : 'services.gemini.daily_limit', 20);
        if (\Illuminate\Support\Facades\RateLimiter::tooManyAttempts($limiterKey, $limit)) {
            try {
                \App\Models\AiUsageLog::create([
                    'user_id' => $request->user()?->id,
                    'feature' => 'ai_screener',
                    'provider' => $useDatadunia ? 'datadunia' : 'gemini',
                    'model' => (string) config($useDatadunia ? 'services.datadunia.default_model' : 'services.gemini.default_model', '-'),
                    'question' => $validated['question'],
                    'status' => 'rate_limited',
                ]);
            } catch (\Throwable $ignore) {}

            return response()->json(['message' => "Batas {$limit} pertanyaan Analis AI per hari sudah tercapai. Coba lagi besok."], 429);
        }
        $context = $validated['context'] ?? [];
        $examples = implode("\n", array_map(fn ($e) => '- ' . (is_string($e) ? $e : json_encode($e, JSON_UNESCAPED_UNICODE)), $context['examples'] ?? []));

        $system = <<<PROMPT
Anda adalah "Analis AI Avenir", analis saham Bursa Efek Indonesia. Jawab dalam Bahasa Indonesia yang ringkas, jelas, dan profesional.
Aturan:
- Gunakan HANYA data konteks snapshot yang diberikan. Jangan mengarang angka. Jika data tidak cukup, katakan terus terang.
- Sebut kode saham 4 huruf kapital (contoh: BBCA) agar bisa diklik pengguna.
- Bukan rekomendasi beli/jual; Skor AI (ai_prob) adalah probabilitas historis mengungguli pasar 5 sesi.
- Jika pengguna meminta mencari/menyaring saham, isi "screener_query" dengan kalimat kriteria bahasa Indonesia yang dipahami pengurai lokal, meniru gaya contoh berikut (operator <, >, <=, >=, kata "di bawah"/"di atas"/"minimal"):
{$examples}
- Jika tidak perlu menyaring, isi "screener_query" dengan string kosong.
- Singkatan uang di "answer" dan "screener_query": K = ribu, M = juta, B = miliar, T = triliun (Rp5 miliar ditulis Rp5 B).
- "answer" boleh memakai **tebal** dan daftar "- " singkat. Maksimal ~180 kata.
PROMPT;

        $contextText = 'KONTEKS SNAPSHOT ' . ($context['as_of'] ?? '-') . ":\n"
            . 'Ringkasan pasar: ' . json_encode($context['summary'] ?? [], JSON_UNESCAPED_UNICODE) . "\n"
            . 'Kriteria screener aktif: ' . ($context['current_query'] ?? '-') . "\n"
            . 'Kandidat teratas hasil screener (maks 40): ' . json_encode($context['rows'] ?? [], JSON_UNESCAPED_UNICODE);

        $messages = [['role' => 'user', 'text' => $contextText], ['role' => 'assistant', 'text' => '{"answer":"Konteks diterima.","screener_query":""}']];
        foreach ($validated['history'] ?? [] as $h) {
            $messages[] = ['role' => $h['role'], 'text' => $h['text']];
        }
        $messages[] = ['role' => 'user', 'text' => $validated['question']];

        $schema = [
            'type' => 'OBJECT',
            'properties' => [
                'answer' => ['type' => 'STRING'],
                'screener_query' => ['type' => 'STRING'],
            ],
            'required' => ['answer', 'screener_query'],
        ];

        $startedAt = microtime(true);
        try {
            $result = $useDatadunia
                ? $datadunia->generateJson($system, $messages)
                : $gemini->generateJson($system, $messages, $schema);
        } catch (\Throwable $e) {
            $rate = $e->getMessage() === 'rate_limited';
            $latencyMs = (int) round((microtime(true) - $startedAt) * 1000);
            try {
                \App\Models\AiUsageLog::create([
                    'user_id' => $request->user()?->id,
                    'feature' => 'ai_screener',
                    'provider' => $useDatadunia ? 'datadunia' : 'gemini',
                    'model' => (string) config($useDatadunia ? 'services.datadunia.default_model' : 'services.gemini.default_model', '-'),
                    'question' => $validated['question'],
                    'answer' => mb_substr($e->getMessage(), 0, 500),
                    'status' => $rate ? 'rate_limited' : 'error',
                    'latency_ms' => $latencyMs,
                ]);
            } catch (\Throwable $ignore) {}

            return response()->json([
                'message' => $rate ? 'Kuota Analis AI sedang penuh. Coba lagi sebentar lagi.' : 'Analis AI sedang tidak tersedia. Gunakan kotak kriteria di atas.',
            ], $rate ? 429 : 502);
        }

        $latencyMs = (int) round((microtime(true) - $startedAt) * 1000);
        $meta = $result['_meta'] ?? [];
        $answer = (string) ($result['answer'] ?? '');
        $screenerQuery = trim((string) ($result['screener_query'] ?? ''));

        try {
            \App\Models\AiUsageLog::create([
                'user_id' => $request->user()?->id,
                'feature' => 'ai_screener',
                'provider' => (string) ($meta['provider'] ?? ($useDatadunia ? 'datadunia' : 'gemini')),
                'model' => (string) ($meta['model'] ?? config($useDatadunia ? 'services.datadunia.default_model' : 'services.gemini.default_model', '-')),
                'prompt_tokens' => (int) ($meta['prompt_tokens'] ?? 0),
                'completion_tokens' => (int) ($meta['completion_tokens'] ?? 0),
                'total_tokens' => (int) ($meta['total_tokens'] ?? 0),
                'question' => $validated['question'],
                'answer' => $answer,
                'screener_query' => $screenerQuery !== '' ? mb_substr($screenerQuery, 0, 700) : null,
                'status' => 'ok',
                'latency_ms' => $latencyMs,
            ]);
        } catch (\Throwable $ignore) {}

        \Illuminate\Support\Facades\RateLimiter::hit($limiterKey, 86400);

        return response()->json([
            'answer' => $answer,
            'screener_query' => $screenerQuery,
            'remaining' => max(0, $limit - \Illuminate\Support\Facades\RateLimiter::attempts($limiterKey)),
        ]);
    }

    /**
     * Endpoint API internal untuk tab AI Screener & Avenir Picks (GET /api/watchlist/ai-picks-data)
     */
    public function aiPicksData(Request $request)
    {
        $uniPath = storage_path('app/watchlist_uni_full.json');
        $snapPath = storage_path('app/watchlist_ai_snapshot.json');
        $benchPath = storage_path('app/watchlist_benchmarks.json');
        $uniBaselinePath = storage_path('app/watchlist_history_universe.json');
        $benchBaselinePath = resource_path('data/watchlist_benchmarks_baseline.json');

        $service = app(\App\Services\WatchlistAiPicksService::class);

        $uniStale = File::exists($uniBaselinePath) && (!File::exists($uniPath) || File::lastModified($uniPath) < File::lastModified($uniBaselinePath));
        $benchStale = File::exists($benchBaselinePath) && (!File::exists($benchPath) || File::lastModified($benchPath) < File::lastModified($benchBaselinePath));

        $hasAllCached = !$uniStale && !$benchStale
            && File::exists($uniPath) && File::exists($snapPath) && File::exists($benchPath)
            && File::size($uniPath) > 1000 && File::size($snapPath) > 500 && File::size($benchPath) > 100;

        if ($hasAllCached) {
            $investingIndex = app(\App\Services\OrderDeskService::class)->getInvestingIndex();
            $invRaw = $investingIndex !== null ? json_encode($investingIndex, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : 'null';
            $payload = '{"uni":' . File::get($uniPath)
                . ',"screenData":' . File::get($snapPath)
                . ',"benchmarks":' . File::get($benchPath)
                . ',"investingIndex":' . $invRaw . '}';

            $headers = [
                'Content-Type' => 'application/json; charset=utf-8',
                'Cache-Control' => 'no-cache, must-revalidate',
                'Vary' => 'Accept-Encoding',
            ];

            if (function_exists('gzencode') && str_contains($request->header('Accept-Encoding', ''), 'gzip')) {
                $gz = gzencode($payload, 6);
                if ($gz !== false) {
                    $headers['Content-Encoding'] = 'gzip';
                    $headers['Content-Length'] = (string) strlen($gz);
                    return response($gz, 200, $headers);
                }
            }

            return response($payload, 200, $headers);
        }

        $uni = null;
        if (!$uniStale && File::exists($uniPath)) {
            $uni = json_decode(File::get($uniPath), true);
        }
        if (!is_array($uni) || empty($uni['days']) || empty($uni['e'])) {
            $uni = $service->buildUniJson(130, 'watchlist_uni_full.json');
        }

        $snapshot = null;
        if (!$uniStale && File::exists($snapPath)) {
            $snapshot = json_decode(File::get($snapPath), true);
        }
        if (!is_array($snapshot) || empty($snapshot['stocks'])) {
            $snapshot = $service->buildAiSnapshotJson($uni);
        }

        $bench = null;
        if (!$benchStale && File::exists($benchPath)) {
            $bench = json_decode(File::get($benchPath), true);
        }
        if (!is_array($bench) || empty($bench['ihsg']['d'])) {
            $bench = $service->buildBenchmarksJson();
        }

        $investingIndex = app(\App\Services\OrderDeskService::class)->getInvestingIndex();

        return response()->json([
            'uni' => $uni,
            'screenData' => $snapshot,
            'benchmarks' => $bench,
            'investingIndex' => $investingIndex,
        ]);
    }
}

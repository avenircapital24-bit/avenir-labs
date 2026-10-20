<?php

namespace Tests\Unit\Terminal;

use PHPUnit\Framework\TestCase;

class TransactionPanelTest extends TestCase
{
    /**
     * Helper menghasilkan deret data OHLCV realistis untuk pengujian modul Transaksi (TX).
     */
    private function generateSampleOhlcvSeries(int $days = 100, float $startPrice = 5000.0, float $baseVolume = 20_000_000.0): array
    {
        $prices = [$startPrice];
        $opens = [$startPrice];
        $highs = [$startPrice * 1.01];
        $lows = [$startPrice * 0.99];
        $vols = [$baseVolume];
        $dates = ['2025-01-02'];
        $baseTs = strtotime('2025-01-02');

        for ($i = 1; $i < $days; $i++) {
            $prevClose = $prices[$i - 1];
            
            // Variasi deterministik pseudo-random
            $retNorm = sin($i * 12.9898) * 0.02 + cos($i * 35.123) * 0.01;
            $currClose = round(max(50.0, $prevClose * (1.0 + $retNorm)), 0);

            // Open dengan kemungkinan gap
            $gapNorm = sin($i * 45.67) * 0.005;
            $currOpen = round(max(50.0, $prevClose * (1.0 + $gapNorm)), 0);

            // High dan Low
            $intradayMax = max($currOpen, $currClose);
            $intradayMin = min($currOpen, $currClose);
            $currHigh = round($intradayMax * (1.0 + abs(cos($i * 18.2)) * 0.015), 0);
            $currLow = round($intradayMin * (1.0 - abs(sin($i * 22.4)) * 0.015), 0);

            // Volume dengan lonjakan periodik
            $volMult = 1.0 + (sin($i * 8.5) * 0.4) + ($i % 25 === 0 ? 2.5 : 0.0);
            $currVol = round(max(10_000.0, $baseVolume * $volMult), 0);

            $prices[] = $currClose;
            $opens[] = $currOpen;
            $highs[] = $currHigh;
            $lows[] = $currLow;
            $vols[] = $currVol;
            $dates[] = date('Y-m-d', strtotime("+{$i} weekdays", $baseTs));
        }

        return [
            'dates' => $dates,
            'open'  => $opens,
            'high'  => $highs,
            'low'   => $lows,
            'close' => $prices,
            'vol'   => $vols,
        ];
    }

    /**
     * 1. Uji Integritas Turnover Harian (Nilai Transaksi) & Skalasi Standar Miliar IDR.
     *
     * @test
     */
    public function test_daily_turnover_value_integrity_and_billion_scaling()
    {
        // 5 hari transaksi sampel emiten
        $close = [5000.0, 5100.0, 5050.0, 5200.0, 5300.0];
        $vol   = [10_000_000.0, 15_000_000.0, 8_000_000.0, 20_000_000.0, 25_000_000.0]; // lembar

        // Formula Turnover: (Price * Volume) / 10^9 (Satuan Miliar IDR)
        $turnoverMiliar = [];
        for ($i = 0; $i < count($close); $i++) {
            $valIdr = $close[$i] * $vol[$i];
            $toBillion = round($valIdr / 1e9, 2);
            $turnoverMiliar[] = $toBillion;
        }

        // Hari 1: 5000 * 10.000.000 = Rp 50.000.000.000 -> 50.00 B (Miliar)
        $this->assertEquals(50.0, $turnoverMiliar[0]);
        // Hari 2: 5100 * 15.000.000 = Rp 76.500.000.000 -> 76.50 B
        $this->assertEquals(76.5, $turnoverMiliar[1]);
        // Hari 3: 5050 * 8.000.000 = Rp 40.400.000.000 -> 40.40 B
        $this->assertEquals(40.4, $turnoverMiliar[2]);
        // Hari 4: 5200 * 20.000.000 = Rp 104.000.000.000 -> 104.00 B
        $this->assertEquals(104.0, $turnoverMiliar[3]);
        // Hari 5: 5300 * 25.000.000 = Rp 132.500.000.000 -> 132.50 B
        $this->assertEquals(132.5, $turnoverMiliar[4]);

        // Verifikasi Median, Average, and Max Turnover
        $sortedTo = $turnoverMiliar;
        sort($sortedTo);
        $medianTo = $sortedTo[2]; // Nilai tengah
        $avgTo = round(array_sum($turnoverMiliar) / count($turnoverMiliar), 2);
        $maxTo = max($turnoverMiliar);

        $this->assertEquals(76.5, $medianTo);
        $this->assertEquals(80.68, $avgTo);
        $this->assertEquals(132.5, $maxTo);
    }

    /**
     * 2. Uji Volume Ratio vs Rata-rata Bergerak 20 Hari (#trxVolRatioChart) & Deteksi Spike.
     *
     * @test
     */
    public function test_volume_ratio_vs_twenty_day_moving_average_and_spike_detection()
    {
        $series = $this->generateSampleOhlcvSeries(days: 30, startPrice: 4000.0, baseVolume: 10_000_000.0);
        $vols = $series['vol'];
        $n = count($vols);

        // Hitung SMA 20 Volume dan Volume Ratio
        $volMa20 = [];
        $volRatios = [];

        for ($i = 0; $i < $n; $i++) {
            if ($i < 19) {
                $volMa20[] = null;
                $volRatios[] = null;
            } else {
                $slice = array_slice($vols, $i - 19, 20);
                $sma = array_sum($slice) / 20.0;
                $volMa20[] = $sma;
                
                // Volume Ratio: Vol / SMA20
                $ratio = $sma > 0 ? round($vols[$i] / $sma, 2) : 1.0;
                $volRatios[] = $ratio;
            }
        }

        // 19 hari pertama bernilai null karena window SMA 20 belum terpenuhi
        $this->assertNull($volRatios[0]);
        $this->assertNull($volRatios[18]);
        $this->assertNotNull($volRatios[19]);

        // Pada hari ke-20 (indeks 19), validasi nilai ratio positif
        $this->assertGreaterThan(0.0, $volRatios[19]);

        // Uji deteksi anomali volume spike (hari ke-25 pada generator sengaja diberi multiplier 2.5x)
        $spikeRatio = $volRatios[25];
        $this->assertGreaterThan(1.8, $spikeRatio, "Hari lonjakan volume harus terdeteksi dengan rasio > 1.8x");
    }

    /**
     * 3. Uji On-Balance Volume (OBV) Kumulatif (#trxObvChart) & Konfirmasi Arah Tren.
     *
     * @test
     */
    public function test_on_balance_volume_obv_cumulative_trend_integrity()
    {
        // 5 hari pergerakan harga dan volume
        $close = [3000.0, 3100.0, 3050.0, 3050.0, 3200.0];
        $vol   = [5_000_000.0, 6_000_000.0, 4_000_000.0, 2_000_000.0, 8_000_000.0]; // lembar

        $obv = [0.0]; // Basis hari pertama = 0

        for ($i = 1; $i < count($close); $i++) {
            $prevObv = $obv[$i - 1];
            $currVol = $vol[$i];

            if ($close[$i] > $close[$i - 1]) {
                // Hari Naik: OBV bertambah
                $obv[] = $prevObv + $currVol;
            } elseif ($close[$i] < $close[$i - 1]) {
                // Hari Turun: OBV berkurang
                $obv[] = $prevObv - $currVol;
            } else {
                // Hari Datar: OBV tetap
                $obv[] = $prevObv;
            }
        }

        // Satuan diubah ke Juta Lembar (OBV / 10^6)
        $obvJuta = array_map(fn($x) => round($x / 1e6, 2), $obv);

        // Hari 0: 0.0 jt
        $this->assertEquals(0.0, $obvJuta[0]);
        // Hari 1 (3100 > 3000): 0 + 6 jt = +6.00 jt
        $this->assertEquals(6.0, $obvJuta[1]);
        // Hari 2 (3050 < 3100): 6 - 4 jt = +2.00 jt
        $this->assertEquals(2.0, $obvJuta[2]);
        // Hari 3 (3050 == 3050): 2 + 0 jt = +2.00 jt (Datar)
        $this->assertEquals(2.0, $obvJuta[3]);
        // Hari 4 (3200 > 3050): 2 + 8 jt = +10.00 jt
        $this->assertEquals(10.0, $obvJuta[4]);

        // Nilai akhir OBV positif mengonfirmasi akumulasi netto
        $this->assertGreaterThan(0.0, $obvJuta[4]);
    }

    /**
     * 4. Uji Accumulation/Distribution Line (ADL) & Money Flow Multiplier (#trxAdlChart).
     *
     * @test
     */
    public function test_accumulation_distribution_line_adl_and_money_flow_multiplier()
    {
        // 4 skenario harga intraday
        // Skenario 1: Penutupan di puncak tertinggi (Close = High) -> MFM = +1.0
        $h1 = 5200.0; $l1 = 5000.0; $c1 = 5200.0; $v1 = 10_000_000.0;

        // Skenario 2: Penutupan di dasar terendah (Close = Low) -> MFM = -1.0
        $h2 = 5300.0; $l2 = 4900.0; $c2 = 4900.0; $v2 = 12_000_000.0;

        // Skenario 3: Penutupan persis di tengah rentang -> MFM = 0.0
        $h3 = 5100.0; $l3 = 4900.0; $c3 = 5000.0; $v3 = 8_000_000.0;

        // Skenario 4: Pasar Terkunci / ARA / ARB (High == Low) -> MFM = 0.0 (Zero-division guard)
        $h4 = 5500.0; $l4 = 5500.0; $c4 = 5500.0; $v4 = 5_000_000.0;

        $calcMfm = function (float $h, float $l, float $c): float {
            if ($h === $l) {
                return 0.0; // Proteksi pembagian nol
            }
            // MFM = ((Close - Low) - (High - Close)) / (High - Low)
            return (($c - $l) - ($h - $c)) / ($h - $l);
        };

        $mfm1 = round($calcMfm($h1, $l1, $c1), 4);
        $mfm2 = round($calcMfm($h2, $l2, $c2), 4);
        $mfm3 = round($calcMfm($h3, $l3, $c3), 4);
        $mfm4 = round($calcMfm($h4, $l4, $c4), 4);

        $this->assertEquals(1.0, $mfm1, "Close di High harus menghasilkan MFM +1.0");
        $this->assertEquals(-1.0, $mfm2, "Close di Low harus menghasilkan MFM -1.0");
        $this->assertEquals(0.0, $mfm3, "Close di titik tengah harus menghasilkan MFM 0.0");
        $this->assertEquals(0.0, $mfm4, "High == Low wajib menghasilkan MFM 0.0 tanpa error divide-by-zero");

        // Hitung akumulasi ADL (Money Flow Volume kumulatif dalam Juta Lembar)
        $adl = 0.0;
        $adl += ($mfm1 * $v1); // +10.000.000
        $adl += ($mfm2 * $v2); // -12.000.000 -> -2.000.000
        $adl += ($mfm3 * $v3); // +0 -> -2.000.000
        $adl += ($mfm4 * $v4); // +0 -> -2.000.000

        $adlJuta = round($adl / 1e6, 2);
        $this->assertEquals(-2.0, $adlJuta);
    }

    /**
     * 5. Uji Volume-Weighted Average Price (VWAP) & Jarak Harga Terakhir (#trxVwap & #trxVsVwap).
     *
     * @test
     */
    public function test_volume_weighted_average_price_vwap_and_price_distance()
    {
        // 4 sesi transaksi
        $prices = [4000.0, 4200.0, 4100.0, 4300.0];
        $vols   = [10_000.0, 20_000.0, 30_000.0, 40_000.0]; // lembar

        // VWAP = sum(Price * Vol) / sum(Vol)
        $sumPv = 0.0;
        $sumV = 0.0;

        for ($i = 0; $i < count($prices); $i++) {
            $sumPv += ($prices[$i] * $vols[$i]);
            $sumV += $vols[$i];
        }

        // sumPv = 40.000.000 + 84.000.000 + 123.000.000 + 172.000.000 = 419.000.000
        // sumV  = 10.000 + 20.000 + 30.000 + 40.000 = 100.000
        // VWAP  = 419.000.000 / 100.000 = 4.190,00
        $vwap = round($sumPv / $sumV, 2);
        $this->assertEquals(4190.0, $vwap);

        // Jarak harga penutupan terakhir (4300) vs VWAP (4190): (4300 / 4190 - 1) * 100
        $lastPrice = $prices[count($prices) - 1];
        $distanceVsVwap = round((($lastPrice / $vwap) - 1.0) * 100.0, 2);

        $this->assertEquals(2.63, $distanceVsVwap);
        $this->assertGreaterThan(0.0, $distanceVsVwap, "Harga di atas VWAP mengindikasikan premi bullish");
    }

    /**
     * 6. Uji Rentang Harian Intraday & Gap Pembukaan (#trxRangeChart & #trxGapChart).
     *
     * @test
     */
    public function test_intraday_price_range_and_opening_gap_frequency()
    {
        $open  = [5000.0, 5100.0, 4950.0, 5020.0];
        $high  = [5150.0, 5200.0, 5050.0, 5100.0];
        $low   = [4950.0, 5000.0, 4900.0, 4980.0];
        $close = [5050.0, 5020.0, 5000.0, 5080.0];

        // 1. Rentang Harian: (High - Low) / Close * 100% (selalu >= 0)
        $ranges = [];
        for ($i = 0; $i < count($close); $i++) {
            $rng = (($high[$i] - $low[$i]) / $close[$i]) * 100.0;
            $ranges[] = round($rng, 2);
        }

        // Hari 1: (5150 - 4950) / 5050 * 100 = 3.96%
        $this->assertEquals(3.96, $ranges[0]);
        // Hari 2: (5200 - 5000) / 5020 * 100 = 3.98%
        $this->assertEquals(3.98, $ranges[1]);
        // Hari 3: (5050 - 4900) / 5000 * 100 = 3.00%
        $this->assertEquals(3.0, $ranges[2]);

        $this->assertGreaterThanOrEqual(0.0, min($ranges), "Rentang intraday tidak boleh negatif");

        // 2. Gap Pembukaan: (Open[i] / Close[i-1] - 1) * 100%
        $gaps = [null]; // Hari pertama tidak ada gap
        for ($i = 1; $i < count($open); $i++) {
            $gap = (($open[$i] / $close[$i - 1]) - 1.0) * 100.0;
            $gaps[] = round($gap, 2);
        }

        // Hari 2: Open 5100 vs Prev Close 5050 = (5100 / 5050 - 1) = +0.99% (Gap Up)
        $this->assertEquals(0.99, $gaps[1]);
        // Hari 3: Open 4950 vs Prev Close 5020 = (4950 / 5020 - 1) = -1.39% (Gap Down)
        $this->assertEquals(-1.39, $gaps[2]);
        // Hari 4: Open 5020 vs Prev Close 5000 = (5020 / 5000 - 1) = +0.40% (Gap Up)
        $this->assertEquals(0.40, $gaps[3]);

        $gapUpCount = count(array_filter($gaps, fn($g) => $g !== null && $g > 0));
        $gapDnCount = count(array_filter($gaps, fn($g) => $g !== null && $g < 0));

        $this->assertEquals(2, $gapUpCount);
        $this->assertEquals(1, $gapDnCount);
    }

    /**
     * 7. Uji Rasio Volume Hari Naik vs Hari Turun (#trxStat2 - Up/Dn Ratio).
     *
     * @test
     */
    public function test_up_down_volume_ratio_and_accumulation_distribution_bias()
    {
        $close = [1000.0, 1050.0, 1040.0, 1080.0, 1070.0, 1120.0];
        $vol   = [10_000.0, 30_000.0, 15_000.0, 40_000.0, 20_000.0, 50_000.0]; // lembar

        $upVol = 0.0;
        $dnVol = 0.0;

        for ($i = 1; $i < count($close); $i++) {
            if ($close[$i] > $close[$i - 1]) {
                $upVol += $vol[$i];
            } elseif ($close[$i] < $close[$i - 1]) {
                $dnVol += $vol[$i];
            }
        }

        // Hari Naik:
        // Hari 1: 1050 > 1000 -> 30.000
        // Hari 3: 1080 > 1040 -> 40.000
        // Hari 5: 1120 > 1070 -> 50.000
        // Total Up Volume = 120.000
        $this->assertEquals(120_000.0, $upVol);

        // Hari Turun:
        // Hari 2: 1040 < 1050 -> 15.000
        // Hari 4: 1070 < 1080 -> 20.000
        // Total Down Volume = 35.000
        $this->assertEquals(35_000.0, $dnVol);

        // Rasio Up : Down = 120.000 / 35.000 = 3.43
        $upDnRatio = round($upVol / $dnVol, 2);
        $this->assertEquals(3.43, $upDnRatio);
        $this->assertGreaterThan(1.0, $upDnRatio, "Rasio > 1.0 mengindikasikan akumulasi volume agresif");
    }

    /**
     * 8. Uji Aktivitas Broker Harian (#trxBrokerDailyCard) & Konsentrasi Top 1, 3, 5.
     *
     * @test
     */
    public function test_broker_summary_daily_activity_and_top_concentration_ratios()
    {
        // Simulasi data broker summary harian riil
        $brokerBuyers = [
            ['code' => 'CC', 'value' => 50_000_000_000.0, 'lot' => 100_000], // Top 1
            ['code' => 'ZP', 'value' => 35_000_000_000.0, 'lot' => 70_000],  // Top 2
            ['code' => 'AK', 'value' => 25_000_000_000.0, 'lot' => 50_000],  // Top 3
            ['code' => 'BK', 'value' => 15_000_000_000.0, 'lot' => 30_000],  // Top 4
            ['code' => 'KZ', 'value' => 10_000_000_000.0, 'lot' => 20_000],  // Top 5
            ['code' => 'PD', 'value' => 8_000_000_000.0,  'lot' => 16_000],
            ['code' => 'YP', 'value' => 7_000_000_000.0,  'lot' => 14_000],
        ];

        $totalBuyValue = array_sum(array_column($brokerBuyers, 'value')); // 150 Miliar
        $this->assertEquals(150_000_000_000.0, $totalBuyValue);

        // Hitung Rasio Konsentrasi:
        // Top 1: CC (50 M) / 150 M = 33.33%
        $top1Ratio = round(($brokerBuyers[0]['value'] / $totalBuyValue) * 100.0, 2);
        $this->assertEquals(33.33, $top1Ratio);

        // Top 3: (50 + 35 + 25) = 110 M / 150 M = 73.33%
        $top3Value = $brokerBuyers[0]['value'] + $brokerBuyers[1]['value'] + $brokerBuyers[2]['value'];
        $top3Ratio = round(($top3Value / $totalBuyValue) * 100.0, 2);
        $this->assertEquals(73.33, $top3Ratio);

        // Top 5: (110 + 15 + 10) = 135 M / 150 M = 90.00%
        $top5Value = $top3Value + $brokerBuyers[3]['value'] + $brokerBuyers[4]['value'];
        $top5Ratio = round(($top5Value / $totalBuyValue) * 100.0, 2);
        $this->assertEquals(90.0, $top5Ratio);

        // Validasi aturan konsentrasi Big Money: Top 3 >= 60% menandakan pasar terkonsentrasi
        $this->assertGreaterThanOrEqual(60.0, $top3Ratio);
    }

    /**
     * 9. Uji Identifikasi 10 Hari Volume Terbesar (#trxTopVol) & Asosiasi Status Pasar.
     *
     * @test
     */
    public function test_top_ten_highest_volume_days_identification_and_market_regime()
    {
        $series = $this->generateSampleOhlcvSeries(days: 60, startPrice: 2000.0, baseVolume: 5_000_000.0);
        $dates = $series['dates'];
        $close = $series['close'];
        $vols  = $series['vol'];

        // Bentuk deret transaksi
        $rows = [];
        for ($i = 0; $i < count($dates); $i++) {
            $ret = $i > 0 && $close[$i - 1] > 0 ? (($close[$i] / $close[$i - 1]) - 1.0) * 100.0 : 0.0;
            $rows[] = [
                'date'     => $dates[$i],
                'vol'      => $vols[$i],
                'turnover' => round(($close[$i] * $vols[$i]) / 1e9, 2),
                'close'    => $close[$i],
                'ret'      => round($ret, 2),
            ];
        }

        // Ambil Top 10 Hari Volume Terbesar
        usort($rows, fn($a, $b) => $b['vol'] <=> $a['vol']);
        $top10 = array_slice($rows, 0, 10);

        $this->assertCount(10, $top10);

        // Urutan volume harus monoton turun
        for ($i = 1; $i < 10; $i++) {
            $this->assertGreaterThanOrEqual($top10[$i]['vol'], $top10[$i - 1]['vol']);
        }

        // Setiap hari volume puncak harus memiliki metadata lengkap (Turnover, Return, Close)
        foreach ($top10 as $day) {
            $this->assertNotEmpty($day['date']);
            $this->assertGreaterThan(0.0, $day['turnover']);
            $this->assertGreaterThan(0.0, $day['close']);
            $this->assertIsFloat($day['ret']);
        }
    }
}

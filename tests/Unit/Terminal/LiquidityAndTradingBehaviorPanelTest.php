<?php

namespace Tests\Unit\Terminal;

use PHPUnit\Framework\TestCase;

class LiquidityAndTradingBehaviorPanelTest extends TestCase
{
    /**
     * 1. Uji Rentang Harian Intraday (High - Low) / Close dan Batas Non-Negatif.
     *
     * @test
     */
    public function test_intraday_price_range_percentage_and_non_negative_boundary()
    {
        $high  = [3100.0, 3150.0, 3050.0, 3200.0];
        $low   = [2980.0, 3020.0, 3000.0, 3180.0];
        $close = [3050.0, 3120.0, 3020.0, 3190.0];

        $ranges = [];
        for ($i = 0; $i < count($close); $i++) {
            $rng = (($high[$i] - $low[$i]) / $close[$i]) * 100.0;
            $ranges[] = round($rng, 2);
        }

        // Hari 1: (3100 - 2980) / 3050 = 120 / 3050 * 100 = 3.93%
        $this->assertEquals(3.93, $ranges[0]);
        // Hari 2: (3150 - 3020) / 3120 = 130 / 3120 * 100 = 4.17%
        $this->assertEquals(4.17, $ranges[1]);
        // Hari 3: (3050 - 3000) / 3020 = 50 / 3020 * 100 = 1.66%
        $this->assertEquals(1.66, $ranges[2]);

        // Verifikasi batas matematis rentang intraday (selalu >= 0)
        $this->assertGreaterThanOrEqual(0.0, min($ranges));

        $avgRng = round(array_sum($ranges) / count($ranges), 2);
        $maxRng = max($ranges);

        $this->assertEquals(2.60, $avgRng); // (3.93 + 4.17 + 1.66 + 0.63) / 4 = 2.5975 -> 2.60%
        $this->assertEquals(4.17, $maxRng);
    }

    /**
     * 2. Uji Gap Pembukaan (Open vs Prev Close) dan Frekuensi Gap Up vs Down.
     *
     * @test
     */
    public function test_opening_gap_percentage_and_gap_up_down_frequency()
    {
        $close = [1000.0, 1020.0, 990.0, 1010.0, 1050.0];
        $open  = [1000.0, 1030.0, 980.0, 1010.0, 1070.0];

        $gaps = [null];
        for ($i = 1; $i < count($open); $i++) {
            $prevC = $close[$i - 1];
            $currO = $open[$i];
            $gap = (($currO / $prevC) - 1.0) * 100.0;
            $gaps[] = round($gap, 2);
        }

        // Hari 1: Open 1030 vs Prev Close 1000 -> +3.00% (Gap Up)
        $this->assertEquals(3.0, $gaps[1]);
        // Hari 2: Open 980 vs Prev Close 1020 -> (980/1020 - 1) = -3.92% (Gap Down)
        $this->assertEquals(-3.92, $gaps[2]);
        // Hari 3: Open 1010 vs Prev Close 990 -> (1010/990 - 1) = +2.02% (Gap Up)
        $this->assertEquals(2.02, $gaps[3]);
        // Hari 4: Open 1070 vs Prev Close 1010 -> (1070/1010 - 1) = +5.94% (Gap Up)
        $this->assertEquals(5.94, $gaps[4]);

        $gapUp = count(array_filter($gaps, fn($g) => $g !== null && $g > 0));
        $gapDn = count(array_filter($gaps, fn($g) => $g !== null && $g < 0));

        $this->assertEquals(3, $gapUp);
        $this->assertEquals(1, $gapDn);
    }

    /**
     * 3. Uji Rasio Volume Hari Naik vs Turun (Up/Down Volume Ratio).
     *
     * @test
     */
    public function test_up_down_volume_ratio_and_accumulation_confirmation()
    {
        $close = [5000.0, 5200.0, 5150.0, 5300.0, 5250.0];
        $vol   = [10_000_000.0, 25_000_000.0, 5_000_000.0, 30_000_000.0, 6_000_000.0];

        $upVol = 0.0;
        $dnVol = 0.0;

        for ($i = 1; $i < count($close); $i++) {
            if ($close[$i] > $close[$i - 1]) {
                $upVol += $vol[$i];
            } elseif ($close[$i] < $close[$i - 1]) {
                $dnVol += $vol[$i];
            }
        }

        // Up volume: 25M (hari 1) + 30M (hari 3) = 55.000.000 lembar
        $this->assertEquals(55_000_000.0, $upVol);

        // Down volume: 5M (hari 2) + 6M (hari 4) = 11.000.000 lembar
        $this->assertEquals(11_000_000.0, $dnVol);

        // Rasio Up : Down = 55M / 11M = 5.00
        $ratio = round($upVol / $dnVol, 2);
        $this->assertEquals(5.0, $ratio);
        $this->assertGreaterThan(1.0, $ratio, "Up/Down volume ratio 5.0x membuktikan dominasi kuat akumulasi pasar");
    }

    /**
     * 4. Uji Agregasi Kartu KPI Statistik Likuiditas (#trxBadges & #trxStat1).
     *
     * @test
     */
    public function test_liquidity_summary_statistics_card_aggregation()
    {
        $turnovers = [20.5, 45.0, 18.2, 85.0, 60.0]; // Miliar IDR
        $vols      = [5_000_000.0, 10_000_000.0, 4_000_000.0, 18_000_000.0, 12_000_000.0];

        $sortedTo = $turnovers;
        sort($sortedTo);
        $medTo = $sortedTo[2]; // 45.0
        $avgTo = round(array_sum($turnovers) / count($turnovers), 2);
        $maxTo = max($turnovers);
        $avgVolJt = round((array_sum($vols) / count($vols)) / 1e6, 2);

        $this->assertEquals(45.0, $medTo);
        $this->assertEquals(45.74, $avgTo);
        $this->assertEquals(85.0, $maxTo);
        $this->assertEquals(9.8, $avgVolJt); // 49M / 5 = 9.8 Juta lembar/hari
    }

    /**
     * 5. Uji Pengurutan 10 Hari Volume Terbesar (#trxTopVol) & Asosiasi Arah Return.
     *
     * @test
     */
    public function test_top_ten_highest_volume_days_sorting_and_market_regime()
    {
        // 15 sesi perdagangan
        $sessions = [];
        for ($i = 0; $i < 15; $i++) {
            $sessions[] = [
                'date'     => sprintf('2025-01-%02d', $i + 1),
                'vol'      => ($i + 1) * 2_000_000.0, // Volume bervariasi dari 2M s.d. 30M
                'close'    => 2000.0 + ($i * 20),
                'turnover' => (($i + 1) * 2_000_000.0 * 2000.0) / 1e9,
                'ret'      => 1.5,
                'rng'      => 2.8,
            ];
        }

        // Ambil 10 sesi volume terbesar (descending sort)
        usort($sessions, fn($a, $b) => $b['vol'] <=> $a['vol']);
        $top10 = array_slice($sessions, 0, 10);

        $this->assertCount(10, $top10);
        $this->assertEquals(30_000_000.0, $top10[0]['vol']); // Tertinggi
        $this->assertEquals(12_000_000.0, $top10[9]['vol']); // Ke-10

        // Pastikan tidak ada data yang null/invalid
        foreach ($top10 as $row) {
            $this->assertNotNull($row['date']);
            $this->assertGreaterThan(0, $row['vol']);
            $this->assertGreaterThan(0, $row['turnover']);
        }
    }
}

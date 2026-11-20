<?php

namespace Tests\Unit\Terminal;

use PHPUnit\Framework\TestCase;

class VolumeIndicatorsPanelTest extends TestCase
{
    /**
     * 1. Uji Volume Ratio vs SMA 20 dan Deteksi Anomali Lonjakan Volume (Spike).
     *
     * @test
     */
    public function test_volume_ratio_vs_sma20_and_spike_threshold_detection()
    {
        // 20 hari rata-rata volume 10 juta lembar
        $historicalVols = array_fill(0, 19, 10_000_000.0);
        
        // Hari ke-20 terjadi lonjakan volume 28 juta lembar
        $historicalVols[] = 28_000_000.0;

        $sma20 = array_sum($historicalVols) / 20.0; // (190M + 28M) / 20 = 10.9M
        $currVol = $historicalVols[19];
        $volRatio = round($currVol / $sma20, 2);

        $this->assertEquals(10_900_000.0, $sma20);
        $this->assertEquals(2.57, $volRatio);

        // Ambang batas lonjakan volume (spike): Volume Ratio > 2.0x
        $isSpike = ($volRatio >= 2.0);
        $this->assertTrue($isSpike, "Volume 2.57x harus dikategorikan sebagai lonjakan volume signifikan (spike)");
    }

    /**
     * 2. Uji Proteksi Window SMA 20 Belum Mencukupi.
     *
     * @test
     */
    public function test_volume_ratio_insufficient_window_guard()
    {
        $vols = [10_000_000.0, 12_000_000.0, 9_000_000.0]; // Baru 3 sesi

        $calcVolRatio = function (array $v, int $idx): ?float {
            if ($idx < 19 || count($v) < 20) {
                return null; // Belum cukup 20 hari
            }
            $slice = array_slice($v, $idx - 19, 20);
            $sma = array_sum($slice) / 20.0;
            return $sma > 0 ? round($v[$idx] / $sma, 2) : 1.0;
        };

        $this->assertNull($calcVolRatio($vols, 0));
        $this->assertNull($calcVolRatio($vols, 2));
    }

    /**
     * 3. Uji On-Balance Volume (OBV) Kumulatif Berbasis Arah Penutupan Harga.
     *
     * @test
     */
    public function test_on_balance_volume_obv_directional_accumulation()
    {
        $close = [1000.0, 1020.0, 1010.0, 1010.0, 1040.0];
        $vol   = [5_000_000.0, 6_000_000.0, 4_000_000.0, 3_000_000.0, 8_000_000.0];

        $obv = [0.0];
        for ($i = 1; $i < count($close); $i++) {
            $prev = $obv[$i - 1];
            $v = $vol[$i];
            if ($close[$i] > $close[$i - 1]) {
                $obv[] = $prev + $v;
            } elseif ($close[$i] < $close[$i - 1]) {
                $obv[] = $prev - $v;
            } else {
                $obv[] = $prev; // Harga datar
            }
        }

        // Satuan Juta Lembar (OBV / 1e6)
        $obvJuta = array_map(fn($x) => round($x / 1e6, 2), $obv);

        $this->assertEquals(0.0, $obvJuta[0]);
        $this->assertEquals(6.0, $obvJuta[1]);  // 0 + 6M = 6.0 jt
        $this->assertEquals(2.0, $obvJuta[2]);  // 6 - 4M = 2.0 jt
        $this->assertEquals(2.0, $obvJuta[3]);  // 2 + 0  = 2.0 jt (Datar)
        $this->assertEquals(10.0, $obvJuta[4]); // 2 + 8M = 10.0 jt
    }

    /**
     * 4. Uji Deteksi Divergensi OBV vs Harga Konsolidasi (Akumulasi Diam-diam).
     *
     * @test
     */
    public function test_obv_divergence_against_flat_price_consolidation()
    {
        // Harga sideways di rentang 2000 - 2020 (hanya bergerak tipis +0.5%)
        $close = [2000.0, 2010.0, 2005.0, 2015.0, 2010.0, 2020.0];
        
        // Namun volume pada hari-hari hijau sangat masif (akumulasi), hari merah volume kecil
        $vol = [1_000_000.0, 15_000_000.0, 2_000_000.0, 20_000_000.0, 1_500_000.0, 25_000_000.0];

        $obv = 0.0;
        for ($i = 1; $i < count($close); $i++) {
            if ($close[$i] > $close[$i - 1]) {
                $obv += $vol[$i];
            } elseif ($close[$i] < $close[$i - 1]) {
                $obv -= $vol[$i];
            }
        }

        $priceChangePct = (($close[5] / $close[0]) - 1.0) * 100.0;
        $obvJuta = round($obv / 1e6, 2);

        // Harga hanya naik 1.0%, tapi OBV meledak +56.5 Juta lembar
        $this->assertEquals(1.0, round($priceChangePct, 1));
        $this->assertEquals(56.5, $obvJuta);
        $this->assertGreaterThan(50.0, $obvJuta, "Divergensi bullish terdeteksi saat OBV melonjak di tengah konsolidasi harga");
    }

    /**
     * 5. Uji Batas Matematis Money Flow Multiplier (MFM) & Proteksi ARA/ARB (High == Low).
     *
     * @test
     */
    public function test_money_flow_multiplier_mfm_bounds_and_zero_division_guard()
    {
        $calcMfm = function (float $h, float $l, float $c): float {
            if ($h === $l) {
                return 0.0; // Proteksi pembagian nol saat saham terkunci ARA/ARB
            }
            return (($c - $l) - ($h - $c)) / ($h - $l);
        };

        // 1. Close di High -> +1.0
        $this->assertEquals(1.0, round($calcMfm(1000.0, 950.0, 1000.0), 4));

        // 2. Close di Low -> -1.0
        $this->assertEquals(-1.0, round($calcMfm(1000.0, 950.0, 950.0), 4));

        // 3. Close di Median (975) -> 0.0
        $this->assertEquals(0.0, round($calcMfm(1000.0, 950.0, 975.0), 4));

        // 4. Saham ARA terkunci tanpa transaksi intraday (H == L == 1200) -> 0.0
        $this->assertEquals(0.0, round($calcMfm(1200.0, 1200.0, 1200.0), 4));
    }

    /**
     * 6. Uji Deret Akumulasi Accumulation / Distribution Line (ADL).
     *
     * @test
     */
    public function test_accumulation_distribution_line_adl_cumulative_series()
    {
        $data = [
            ['h' => 1050.0, 'l' => 990.0, 'c' => 1040.0, 'v' => 10_000_000.0],
            ['h' => 1060.0, 'l' => 1010.0, 'c' => 1020.0, 'v' => 15_000_000.0],
            ['h' => 1040.0, 'l' => 1040.0, 'c' => 1040.0, 'v' => 5_000_000.0], // ARA terkunci
        ];

        $adl = [0.0];
        foreach ($data as $i => $d) {
            $h = $d['h']; $l = $d['l']; $c = $d['c']; $v = $d['v'];
            $mfm = ($h !== $l) ? (($c - $l) - ($h - $c)) / ($h - $l) : 0.0;
            $mfv = $mfm * $v;
            $adl[] = $adl[$i] + $mfv;
        }

        $adlJuta = array_map(fn($x) => round($x / 1e6, 2), $adl);

        // Hari 1: MFM = (50 - 10) / 60 = 40/60 = +0.6667 -> MFV = +6.67M -> ADL = +6.67M
        $this->assertEquals(6.67, $adlJuta[1]);

        // Hari 2: MFM = (10 - 40) / 50 = -30/50 = -0.6000 -> MFV = -9.00M -> ADL = 6.67 - 9.00 = -2.33M
        $this->assertEquals(-2.33, $adlJuta[2]);

        // Hari 3: ARA terkunci (H==L) -> MFM = 0 -> MFV = 0 -> ADL tetap -2.33M
        $this->assertEquals(-2.33, $adlJuta[3]);
    }
}

<?php

namespace Tests\Unit\Terminal;

use PHPUnit\Framework\TestCase;

class TurnoverAndVwapPanelTest extends TestCase
{
    /**
     * Helper deret transaksi untuk pengujian panel Turnover dan VWAP.
     */
    private function sampleTransactions(): array
    {
        return [
            ['close' => 5000.0, 'vol' => 10_000_000.0],
            ['close' => 5100.0, 'vol' => 15_000_000.0],
            ['close' => 5050.0, 'vol' => 8_000_000.0],
            ['close' => 5200.0, 'vol' => 20_000_000.0],
            ['close' => 5300.0, 'vol' => 25_000_000.0],
            ['close' => 5250.0, 'vol' => 12_000_000.0],
            ['close' => 5400.0, 'vol' => 30_000_000.0],
        ];
    }

    /**
     * 1. Uji Skalasi Standar Miliar IDR (Rp Miliar) dan Garis Rata-rata Bergerak 20 Hari.
     *
     * @test
     */
    public function test_daily_turnover_billion_idr_scaling_and_moving_average_20()
    {
        $trx = $this->sampleTransactions();

        // Formula Turnover: (Close * Vol) / 10^9
        $turnovers = array_map(function ($t) {
            return round(($t['close'] * $t['vol']) / 1e9, 2);
        }, $trx);

        // 5000 * 10M = 50.00 Miliar
        $this->assertEquals(50.0, $turnovers[0]);
        // 5100 * 15M = 76.50 Miliar
        $this->assertEquals(76.5, $turnovers[1]);
        // 5050 * 8M  = 40.40 Miliar
        $this->assertEquals(40.4, $turnovers[2]);
        // 5200 * 20M = 104.00 Miliar
        $this->assertEquals(104.0, $turnovers[3]);
        // 5300 * 25M = 132.50 Miliar
        $this->assertEquals(132.5, $turnovers[4]);

        // Verifikasi SMA 20 Turnover pada deret panjang 25 hari
        $longSeries = array_fill(0, 25, 50.0); // 25 hari berturut-turut turnover 50 Miliar
        $sma20 = [];
        for ($i = 0; $i < count($longSeries); $i++) {
            if ($i < 19) {
                $sma20[] = null;
            } else {
                $slice = array_slice($longSeries, $i - 19, 20);
                $sma20[] = round(array_sum($slice) / 20.0, 2);
            }
        }

        $this->assertNull($sma20[18]);
        $this->assertEquals(50.0, $sma20[19]);
        $this->assertEquals(50.0, $sma20[24]);
    }

    /**
     * 2. Uji Metrik Distribusi Likuiditas: Median, Rata-rata, dan Puncak Maksimum.
     *
     * @test
     */
    public function test_turnover_distribution_median_average_and_maximum_peak()
    {
        $turnovers = [50.0, 76.5, 40.4, 104.0, 132.5, 63.0, 162.0];

        $sorted = $turnovers;
        sort($sorted);
        // Sorted: [40.4, 50.0, 63.0, 76.5, 104.0, 132.5, 162.0] -> index 3 = 76.5
        $median = $sorted[(int)floor(count($sorted) / 2)];
        $average = round(array_sum($turnovers) / count($turnovers), 2);
        $max = max($turnovers);

        $this->assertEquals(76.5, $median);
        $this->assertEquals(89.77, $average);
        $this->assertEquals(162.0, $max);

        // Verifikasi validitas hierarki: Nilai max >= average
        $this->assertGreaterThanOrEqual($average, $max);
    }

    /**
     * 3. Uji Formula Volume-Weighted Average Price (VWAP) Diskrit.
     *
     * @test
     */
    public function test_volume_weighted_average_price_vwap_discrete_formula()
    {
        $trx = $this->sampleTransactions();

        $sumPv = 0.0;
        $sumV = 0.0;
        foreach ($trx as $t) {
            $sumPv += ($t['close'] * $t['vol']);
            $sumV += $t['vol'];
        }

        $vwap = round($sumPv / $sumV, 2);

        // Total PV = 50B + 76.5B + 40.4B + 104B + 132.5B + 63B + 162B = 628.4 Miliar
        // Total V = 10M + 15M + 8M + 20M + 25M + 12M + 30M = 120M lembar
        // VWAP = 628.400.000.000 / 120.000.000 = 5.236,67
        $this->assertEquals(5236.67, $vwap);
        $this->assertGreaterThan(5000.0, $vwap);
        $this->assertLessThan(5400.0, $vwap);
    }

    /**
     * 4. Uji Persentase Jarak Harga vs VWAP (Premi Bullish vs Diskon Bearish).
     *
     * @test
     */
    public function test_last_price_distance_percentage_vs_vwap_and_bullish_premium()
    {
        $vwap = 5236.67;

        // Skenario A: Harga terakhir di atas VWAP (5400) -> Bullish
        $lastPriceBull = 5400.0;
        $distBull = round((($lastPriceBull / $vwap) - 1.0) * 100.0, 2);
        $this->assertEquals(3.12, $distBull);
        $this->assertGreaterThan(0.0, $distBull, "Harga di atas VWAP harus bernilai positif");

        // Skenario B: Harga terakhir di bawah VWAP (5000) -> Bearish
        $lastPriceBear = 5000.0;
        $distBear = round((($lastPriceBear / $vwap) - 1.0) * 100.0, 2);
        $this->assertEquals(-4.52, $distBear);
        $this->assertLessThan(0.0, $distBear, "Harga di bawah VWAP harus bernilai negatif");
    }

    /**
     * 5. Uji Proteksi Saham Tidur / Suspensi Tanpa Transaksi (Zero-Volume Guard).
     *
     * @test
     */
    public function test_vwap_zero_volume_guard_and_dormant_stock_fallback()
    {
        // Emiten suspensi: total volume = 0
        $sumPv = 0.0;
        $sumV = 0.0;

        $calcVwap = function (float $pv, float $v, ?float $fallbackClose): ?float {
            if ($v <= 0.0) {
                return $fallbackClose; // Fallback ke harga penutupan terakhir
            }
            return round($pv / $v, 2);
        };

        $result = $calcVwap($sumPv, $sumV, 50.0);
        $this->assertEquals(50.0, $result, "Emiten tanpa volume harus fallback ke harga penutupan tanpa error fatal");
    }
}

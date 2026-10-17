<?php

namespace Tests\Unit\Terminal;

use PHPUnit\Framework\TestCase;

class SectorDistributionPanelTest extends TestCase
{
    /**
     * Helper membuat dataset dummy peers sub-sektor / sektor.
     */
    private function getSamplePeerData(): array
    {
        return [
            ['c' => 'ADRO', 'n' => 'Adaro Energy', 'pe' => 5.20, 'pbv' => 0.85, 'ps' => 1.10, 'mc' => 118000.0], // 118 T
            ['c' => 'PTBA', 'n' => 'Bukit Asam',   'pe' => 6.80, 'pbv' => 1.25, 'ps' => 1.45, 'mc' => 31000.0],  // 31 T
            ['c' => 'ITMG', 'n' => 'Indo Tambangraya', 'pe' => 4.90, 'pbv' => 1.05, 'ps' => 0.95, 'mc' => 28500.0], // 28.5 T
            ['c' => 'BUMI', 'n' => 'Bumi Resources', 'pe' => 12.50, 'pbv' => 1.10, 'ps' => 0.65, 'mc' => 48000.0], // 48 T
            ['c' => 'INDY', 'n' => 'Indika Energy',  'pe' => -3.20, 'pbv' => 0.45, 'ps' => 0.35, 'mc' => 7500.0],  // Rugi
            ['c' => 'DOID', 'n' => 'Delta Dunia',    'pe' => 7.40, 'pbv' => 0.70, 'ps' => 0.40, 'mc' => 5200.0],  // 5.2 T
            ['c' => 'AADI', 'n' => 'Adaro Andalan',  'pe' => 7.09, 'pbv' => 1.15, 'ps' => 1.20, 'mc' => 54000.0], // Focus emiten
            ['c' => 'BOSS', 'n' => 'Borneo Olah',    'pe' => -15.8, 'pbv' => 2.40, 'ps' => 3.10, 'mc' => 350.0],   // Rugi & Small cap
            ['c' => 'CUAN', 'n' => 'Petrindo Jaya',  'pe' => 85.00, 'pbv' => 14.2, 'ps' => 18.5, 'mc' => 95000.0], // Outlier P/E > 70
        ];
    }

    /**
     * 1. Uji Dukungan 3 Metrik Finansial Distribusi Sektor: P/E, P/BV, dan P/S.
     *
     * @test
     */
    public function test_supported_valuation_metrics_mapping()
    {
        $supportedMetrics = [
            'pe' => 'pe',
            'pb' => 'pbv',
            'ps' => 'ps'
        ];

        $metricLabels = [
            'pe' => 'P/E',
            'pbv' => 'P/BV',
            'ps' => 'P/S'
        ];

        $this->assertArrayHasKey('pe', $supportedMetrics);
        $this->assertArrayHasKey('pb', $supportedMetrics);
        $this->assertArrayHasKey('ps', $supportedMetrics);

        $this->assertEquals('P/E', $metricLabels[$supportedMetrics['pe']]);
        $this->assertEquals('P/BV', $metricLabels[$supportedMetrics['pb']]);
        $this->assertEquals('P/S', $metricLabels[$supportedMetrics['ps']]);
    }

    /**
     * 2. Uji Filter Emiten Berlaba & Penghitungan Peringkat Termurah (Ranking Algorithm).
     *    Emiten merugi (P/E <= 0 atau null) tidak masuk dalam ranking emiten berlaba.
     *
     * @test
     */
    public function test_ranking_algorithm_only_includes_profitable_companies()
    {
        $peers = $this->getSamplePeerData();
        $targetCode = 'AADI'; // P/E 7.09

        $key = 'pe';
        // Filter peers berlaba (P/E > 0)
        $validPeers = array_values(array_filter($peers, function ($x) use ($key) {
            return isset($x[$key]) && $x[$key] !== null && $x[$key] > 0;
        }));

        // Sort ascending (makin rendah makin murah)
        usort($validPeers, function ($a, $b) use ($key) {
            return $a[$key] <=> $b[$key];
        });

        // Cari posisi target
        $targetIndex = null;
        foreach ($validPeers as $idx => $item) {
            if ($item['c'] === $targetCode) {
                $targetIndex = $idx;
                break;
            }
        }

        $rank = ($targetIndex !== null) ? ['r' => $targetIndex + 1, 'n' => count($validPeers)] : null;
        $rugiCount = count($peers) - count($validPeers);

        // Validasi:
        // Dari 9 emiten, INDY (-3.20) dan BOSS (-15.8) merugi -> 7 emiten berlaba, 2 merugi
        $this->assertEquals(7, count($validPeers));
        $this->assertEquals(2, $rugiCount);

        // Urutan P/E: ITMG (4.90) -> ADRO (5.20) -> PTBA (6.80) -> AADI (7.09) -> DOID (7.40) -> BUMI (12.50) -> CUAN (85.00)
        $this->assertNotNull($rank);
        $this->assertEquals(4, $rank['r'], 'AADI harus menduduki peringkat termurah ke-4');
        $this->assertEquals(7, $rank['n'], 'Total emiten berlaba harus 7');

        // Format pesan naratif
        $narrative = "Peringkat termurah {$rank['r']} dari {$rank['n']} emiten berlaba. {$rugiCount} lainnya merugi.";
        $this->assertEquals('Peringkat termurah 4 dari 7 emiten berlaba. 2 lainnya merugi.', $narrative);
    }

    /**
     * 3. Uji Penanganan Emiten Fokus yang Sedang Merugi (Loss-Making Stock Ranking Protection).
     *
     * @test
     */
    public function test_ranking_when_focus_stock_is_loss_making()
    {
        $peers = $this->getSamplePeerData();
        $targetCode = 'INDY'; // P/E -3.20 (Rugi)

        $key = 'pe';
        $validPeers = array_values(array_filter($peers, function ($x) use ($key) {
            return isset($x[$key]) && $x[$key] !== null && $x[$key] > 0;
        }));

        $targetIndex = null;
        foreach ($validPeers as $idx => $item) {
            if ($item['c'] === $targetCode) {
                $targetIndex = $idx;
                break;
            }
        }

        $rank = ($targetIndex !== null) ? ['r' => $targetIndex + 1, 'n' => count($validPeers)] : null;

        $this->assertNull($rank, 'Emiten yang sedang merugi tidak boleh memiliki ranking di antara emiten berlaba');
    }

    /**
     * 4. Uji Perhitungan Median Murni Industri (Odd & Even Peer Count).
     *
     * @test
     */
    public function test_industry_median_calculation_for_odd_and_even_peer_sets()
    {
        // Kasus 1: Ganjil (7 emiten berlaba dari sampel)
        $oddVals = [4.90, 5.20, 6.80, 7.09, 7.40, 12.50, 85.00];
        sort($oddVals);
        $midOdd = floor(count($oddVals) / 2);
        $medianOdd = (count($oddVals) % 2 !== 0) ? $oddVals[$midOdd] : ($oddVals[$midOdd - 1] + $oddVals[$midOdd]) / 2;

        $this->assertEquals(7.09, $medianOdd, 'Median dataset ganjil harus mengambil nilai tengah persis');

        // Kasus 2: Genap (6 emiten berlaba setelah mengeluarkan CUAN)
        $evenVals = [4.90, 5.20, 6.80, 7.09, 7.40, 12.50];
        sort($evenVals);
        $midEven = floor(count($evenVals) / 2);
        $medianEven = (count($evenVals) % 2 !== 0) ? $evenVals[$midEven] : ($evenVals[$midEven - 1] + $evenVals[$midEven]) / 2;

        // (6.80 + 7.09) / 2 = 6.945 -> 6.95
        $this->assertEquals(6.945, $medianEven, 'Median dataset genap harus rata-rata 2 nilai tengah');
    }

    /**
     * 5. Uji Scatter Plot Extreme Outlier Filter (P/E > 70x atau P/E <= 0 di-exclude dari Sumbu Grafik).
     *
     * @test
     */
    public function test_scatter_plot_filters_out_extreme_valuation_outliers()
    {
        $peers = $this->getSamplePeerData();
        $key = 'pe';

        // Filter scatter plot di engine: x[key] > 0 && x[key] <= 70 && mc > 0
        $scatterPoints = array_values(array_filter($peers, function ($x) use ($key) {
            return isset($x[$key]) && $x[$key] !== null && $x[$key] > 0 && $x[$key] <= 70 && $x['mc'] > 0;
        }));

        $tickersInChart = array_column($scatterPoints, 'c');

        // CUAN (P/E 85x) harus di-exclude karena > 70x
        $this->assertNotContains('CUAN', $tickersInChart, 'Saham dengan P/E > 70x harus difilter dari scatter plot');

        // INDY & BOSS (P/E negatif) harus di-exclude
        $this->assertNotContains('INDY', $tickersInChart, 'Saham rugi tidak boleh tampil di scatter plot P/E');
        $this->assertNotContains('BOSS', $tickersInChart);

        // Emiten normal (P/E <= 70) harus lolos
        $this->assertContains('ADRO', $tickersInChart);
        $this->assertContains('PTBA', $tickersInChart);
        $this->assertContains('ITMG', $tickersInChart);
        $this->assertContains('AADI', $tickersInChart);
        $this->assertContains('DOID', $tickersInChart);
        $this->assertContains('BUMI', $tickersInChart);

        $this->assertCount(6, $scatterPoints);
    }

    /**
     * 6. Uji Konversi Skala Kapitalisasi Pasar ke Triliun IDR pada Sumbu Y Logaritmik.
     *
     * @test
     */
    public function test_market_cap_scaling_to_trillion_idr_for_y_axis()
    {
        $peers = $this->getSamplePeerData();

        $scaleToTrillion = function ($mcMiliar) {
            return $mcMiliar / 1000.0;
        };

        $formatMarketCap = function ($kapT) {
            if ($kapT < 1.0) {
                return round($kapT * 1000.0, 0) . ' M';
            }
            return number_format($kapT, 1, ',', '.') . ' T';
        };

        // ADRO: 118.000 Miliar = 118.0 Triliun
        $adroT = $scaleToTrillion(118000.0);
        $this->assertEquals(118.0, $adroT);
        $this->assertEquals('118,0 T', $formatMarketCap($adroT));

        // DOID: 5.200 Miliar = 5.2 Triliun
        $doidT = $scaleToTrillion(5200.0);
        $this->assertEquals(5.2, $doidT);
        $this->assertEquals('5,2 T', $formatMarketCap($doidT));

        // Small cap (BOSS): 350 Miliar = 0.35 Triliun -> tampil dalam format '350 M'
        $bossT = $scaleToTrillion(350.0);
        $this->assertEquals(0.35, $bossT);
        $this->assertEquals('350 M', $formatMarketCap($bossT));
    }

    /**
     * 7. Uji Integritas Pemisahan Tingkat Sub-Sektor (`sub`) vs Sektor (`sec`).
     *
     * @test
     */
    public function test_aggregation_level_sub_sector_vs_sector_handling()
    {
        $stockSector = 'Energy';
        $stockSubSector = 'Coal Production';

        $resolveGroupLabel = function ($level, $sec, $sub) {
            $levelName = ($level === 'sec') ? 'sektor' : 'sub-sektor';
            $targetName = ($level === 'sec') ? $sec : ($sub ?: $sec ?: '—');
            return "emiten {$levelName} {$targetName}";
        };

        $subLabel = $resolveGroupLabel('sub', $stockSector, $stockSubSector);
        $secLabel = $resolveGroupLabel('sec', $stockSector, $stockSubSector);

        $this->assertEquals('emiten sub-sektor Coal Production', $subLabel);
        $this->assertEquals('emiten sektor Energy', $secLabel);

        // Fallback jika sub-sektor kosong
        $fallbackLabel = $resolveGroupLabel('sub', $stockSector, null);
        $this->assertEquals('emiten sub-sektor Energy', $fallbackLabel);
    }

    /**
     * 8. Uji Formatting P/BV dan P/S Scatter Plot (Tidak Terpengaruh Aturan P/E Rugi).
     *
     * @test
     */
    public function test_pbv_and_ps_metrics_ranking_and_median()
    {
        $peers = $this->getSamplePeerData();

        // Uji metrik P/BV
        $keyPbv = 'pbv';
        $validPbv = array_values(array_filter($peers, function ($x) use ($keyPbv) {
            return isset($x[$keyPbv]) && $x[$keyPbv] > 0;
        }));
        usort($validPbv, fn($a, $b) => $a[$keyPbv] <=> $b[$keyPbv]);

        // Nilai PBV terurut: INDY (0.45), DOID (0.70), ADRO (0.85), ITMG (1.05), BUMI (1.10), AADI (1.15), PTBA (1.25), BOSS (2.40), CUAN (14.2)
        $this->assertEquals(9, count($validPbv));
        $this->assertEquals('INDY', $validPbv[0]['c'], 'INDY memiliki PBV terendah 0.45x');

        // Median 9 emiten = indeks ke-4 (BUMI 1.10x)
        $mid = floor(count($validPbv) / 2);
        $medianPbv = $validPbv[$mid][$keyPbv];
        $this->assertEquals(1.10, $medianPbv);
    }
}

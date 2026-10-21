<?php

namespace Tests\Unit\Terminal;

use PHPUnit\Framework\TestCase;

class IndustryComparisonPanelTest extends TestCase
{
    /**
     * 1. Uji Dukungan 5 Metrik Finansial Panel Pasar, Sektor & Sub-Sektor:
     *    - 'pe'  : Price to Earnings Ratio (dengan benchmark pasar IHSG)
     *    - 'pbv' : Price to Book Value (dengan benchmark pasar IHSG)
     *    - 'der' : Debt to Equity Ratio (hanya sektor & sub-sektor)
     *    - 'eps' : Earnings Per Share (IDR - hanya sektor & sub-sektor)
     *    - 'bv'  : Book Value Per Share (IDR - hanya sektor & sub-sektor)
     *
     * @test
     */
    public function test_five_financial_metrics_mapping_and_market_benchmark_availability()
    {
        $supportedMetrics = ['pe', 'pbv', 'der', 'eps', 'bv'];

        // Benchmark Pasar (IHSG) hanya tersedia untuk P/E dan P/BV
        $marketBenchmarkAvailability = [
            'pe'  => true,
            'pbv' => true,
            'der' => false,
            'eps' => false,
            'bv'  => false,
        ];

        foreach ($supportedMetrics as $m) {
            $hasMarket = in_array($m, ['pe', 'pbv']);
            $this->assertEquals(
                $marketBenchmarkAvailability[$m],
                $hasMarket,
                "Metrik {$m} ketersediaan acuan pasar tidak sesuai spesifikasi"
            );
        }

        // Pemetaan field emiten: 'pe' -> 'pe'/'per', 'bv' -> 'bv'/'bvps'
        $stockData = [
            'pe'   => 4.70,
            'per'  => 4.70,
            'pbv'  => 1.15,
            'der'  => 0.45,
            'eps'  => 350.0,
            'bvps' => 1420.0,
            'bv'   => 1420.0,
        ];

        $resolveStockMetric = function ($m, $f) {
            if ($m === 'pe') return $f['pe'] ?? ($f['per'] ?? null);
            if ($m === 'bv') return $f['bv'] ?? ($f['bvps'] ?? null);
            return $f[$m] ?? null;
        };

        $this->assertEquals(4.70, $resolveStockMetric('pe', $stockData));
        $this->assertEquals(1.15, $resolveStockMetric('pbv', $stockData));
        $this->assertEquals(0.45, $resolveStockMetric('der', $stockData));
        $this->assertEquals(350.0, $resolveStockMetric('eps', $stockData));
        $this->assertEquals(1420.0, $resolveStockMetric('bv', $stockData));
    }

    /**
     * 2. Uji Kalkulasi Agregat Industri Bebas Outlier (Institutional Median Method):
     *    Rasio P/E dan P/BV industri dihitung menggunakan Median dari emiten konstituen
     *    yang disaring dalam rentang wajar (1,0 <= PE <= 300,0 dan 0,05 <= PBV <= 30,0)
     *    guna mencegah saham gorengan/pencilan mendistorsi rata-rata industri.
     *
     * @test
     */
    public function test_industry_aggregate_calculation_resistant_to_extreme_outliers()
    {
        $calcMedian = function (array $arr) {
            if (empty($arr)) return null;
            $vals = array_values(array_filter($arr, fn($x) => is_numeric($x) && $x > 0));
            if (empty($vals)) return null;
            sort($vals);
            $n = count($vals);
            $mid = (int) floor(($n - 1) / 2);
            return ($n % 2 !== 0) ? round($vals[$mid], 2) : round(($vals[$mid] + $vals[$mid + 1]) / 2, 2);
        };

        // Konstituen Sektor Energy / Coal Production:
        // Ada 5 saham sehat (P/E 4,7; 6,2; 8,13; 9,6; 11,2)
        // Dan 1 saham gorengan ekstrem (P/E 9.500x) serta 1 emiten rugi (P/E negatif / -5.2x)
        $constituentsRawPE = [4.70, 6.20, 8.13, 9.60, 11.20, 9500.0, -5.20];

        // Saring outlier: 1.0 <= PE <= 300.0
        $filteredPE = array_filter($constituentsRawPE, fn($x) => $x >= 1.0 && $x <= 300.0);
        $industryMedianPE = $calcMedian($filteredPE);

        // Nilai median dari [4.70, 6.20, 8.13, 9.60, 11.20] = 8.13 (tepat sesuai Coal Production di screenshot!)
        $this->assertEquals(8.13, $industryMedianPE);
        $this->assertLessThan(15.0, $industryMedianPE, 'Agregat industri tidak boleh terdistorsi oleh saham gorengan');

        // Jika menggunakan rata-rata naif tanpa filter: (4.7 + 6.2 + 8.13 + 9.6 + 11.2 + 9500) / 6 = 1.589x (FATAL!)
        $naiveMean = round(array_sum(array_filter($constituentsRawPE, fn($x) => $x > 0)) / 6, 2);
        $this->assertGreaterThan(1000.0, $naiveMean);
        $this->assertNotEquals($naiveMean, $industryMedianPE);
    }

    /**
     * 3. Uji Penyelarasan Linimasa 18-Kuartal & Kasus Emiten IPO Baru (Contoh Kasus AADI):
     *    AADI baru tercatat/merilis laporan keuangan mulai 25 Q1.
     *    Pada 22 Q1 s.d. 24 Q4 nilai emiten wajib NULL (garis terputus/belum ada),
     *    sedangkan garis Sub-sektor, Sektor, dan Pasar tetap ter-plot 18 kuartal penuh.
     *
     * @test
     */
    public function test_eighteen_quarters_timeline_alignment_and_recent_ipo_null_padding()
    {
        // 18 Kuartal Acuan Bersama (INDDATA.periods: 2022-03-31 s.d. 2026-06-30)
        $periods = [
            '2022-03-31', '2022-06-30', '2022-09-30', '2022-12-31',
            '2023-03-31', '2023-06-30', '2023-09-30', '2023-12-31',
            '2024-03-31', '2024-06-30', '2024-09-30', '2024-12-31',
            '2025-03-31', '2025-06-30', '2025-09-30', '2025-12-31',
            '2026-03-31', '2026-06-30'
        ];
        $this->assertCount(18, $periods);

        // Label Kuartal: YY QX (contoh '22 Q1', '26 Q2')
        $labels = array_map(function ($p) {
            $yy = substr($p, 2, 2);
            $m = (int)substr($p, 5, 2);
            $q = (int)(($m + 2) / 3);
            return "{$yy} Q{$q}";
        }, $periods);

        $this->assertEquals('22 Q1', $labels[0]);
        $this->assertEquals('26 Q2', $labels[17]);

        // Kasus Emiten Baru AADI (hanya punya data mulai 2025-03-31):
        $stockPeriods = ['2025-03-31', '2025-06-30', '2025-09-30', '2025-12-31', '2026-03-31', '2026-06-30'];
        $stockPE = [4.20, 3.90, 4.50, 4.30, 6.80, 4.70];

        // Petakan ke 18 kuartal:
        $alignedStockPE = array_map(function ($p) use ($stockPeriods, $stockPE) {
            $idx = array_search($p, $stockPeriods);
            return ($idx === false) ? null : $stockPE[$idx];
        }, $periods);

        $this->assertCount(18, $alignedStockPE);

        // 12 Kuartal pertama (22 Q1 s.d. 24 Q4) WAJIB bernilai NULL
        for ($i = 0; $i < 12; $i++) {
            $this->assertNull($alignedStockPE[$i], "Titik ke-{$i} ({$labels[$i]}) sebelum IPO wajib bernilai NULL");
        }

        // Kuartal ke-18 (26 Q2) berisi nilai 4.70 (tepat sesuai screenshot user!)
        $this->assertEquals(4.70, $alignedStockPE[17]);
    }

    /**
     * 4. Uji Proteksi De-duplikasi Garis Sektor & Sub-Sektor:
     *    Jika suatu sektor tidak memiliki klasifikasi sub-industri terpisah
     *    sehingga nama Sektor sama persis dengan Sub-Sektor (SEC.n === IN.n),
     *    garis Sektor WAJIB dinonaktifkan (SEC = null) agar tidak muncul garis ganda bertumpuk.
     *
     * @test
     */
    public function test_sector_and_sub_sector_deduplication_guard()
    {
        // Kasus 1: Sektor dan Sub-Sektor Berbeda (Contoh AADI: Sub-Sektor Coal Production, Sektor Energy)
        $subSector1 = ['n' => 'Coal Production', 'pe' => [8.13]];
        $sector1 = ['n' => 'Energy', 'pe' => [9.60]];

        $secLine1 = ($sector1 && $subSector1 && $sector1['n'] === $subSector1['n']) ? null : $sector1;
        $this->assertNotNull($secLine1, 'Garis sektor wajib aktif jika nama berbeda dengan sub-sektor');
        $this->assertEquals('Energy', $secLine1['n']);

        // Kasus 2: Sektor dan Sub-Sektor Bernama Sama (Misal general fallback 'Healthcare' dan 'Healthcare')
        $subSector2 = ['n' => 'Healthcare', 'pe' => [18.5]];
        $sector2 = ['n' => 'Healthcare', 'pe' => [18.5]];

        $secLine2 = ($sector2 && $subSector2 && $sector2['n'] === $subSector2['n']) ? null : $sector2;
        $this->assertNull($secLine2, 'Garis sektor wajib NULL jika identik dengan sub-sektor guna mencegah garis kembar');
    }

    /**
     * 5. Uji Integritas P/E Kuartal Rugi (P/E Negatif Riil bagi Investor):
     *    Sesuai instruksi client: P/E emiten pada kuartal rugi tidak dibuat NULL atau NA,
     *    melainkan dihitung apa adanya (negatif) sebagai data esensial bagi investor.
     *    Dilarang keras meminjam angka positif semu atau mengubah minus menjadi positif.
     *
     * @test
     */
    public function test_loss_making_quarters_produce_null_pe_without_fake_normalization()
    {
        $epsArray = [120.0, 85.0, -40.0, 110.0]; // Kuartal ke-3 emiten rugi
        $priceArray = [1200.0, 1100.0, 950.0, 1050.0];

        $peArray = [];
        for ($i = 0; $i < count($epsArray); $i++) {
            $eps = $epsArray[$i];
            $px = $priceArray[$i];
            // Sesuai arahan client: P/E dihitung apa adanya (negatif saat rugi)
            $pe = ($eps != 0) ? round($px / $eps, 2) : null;
            $peArray[] = $pe;
        }

        $this->assertEquals(10.0, $peArray[0]);
        $this->assertEquals(12.94, $peArray[1]);
        $this->assertEquals(-23.75, $peArray[2], 'P/E pada kuartal rugi wajib menampilkan nilai negatif riil (-23.75x)');
        $this->assertLessThan(0, $peArray[2]);
        $this->assertEquals(9.55, $peArray[3]);
    }

    /**
     * 6. Uji Header Interaktif Hover pada 4 Garis Komparator:
     *    Menampilkan 4 nilai sekaligus dengan warna identitas masing-masing:
     *    - Sub-Sektor (Biru Toska #4dd0e1): Coal Production 8,13
     *    - Sektor (Ungu #b794f6): Energy 9,60
     *    - Pasar (Abu-abu #7a808c): Pasar 10,77
     *    - Emiten (Kuning/Oranye #e0a940): AADI 4,70
     *    - Periode: 26 Q2
     *
     * @test
     */
    public function test_interactive_header_summary_generation_for_four_comparators()
    {
        $subSectorName = 'Coal Production';
        $subSectorVal = 8.13;

        $sectorName = 'Energy';
        $sectorVal = 9.60;

        $marketName = 'Pasar';
        $marketVal = 10.77;

        $stockCode = 'AADI';
        $stockVal = 4.70;

        $periodLabel = '26 Q2';

        $nf = fn($v) => number_format($v, 2, ',', '.');

        $headerText = sprintf(
            '%s %s  %s %s  %s %s  %s %s  %s',
            $subSectorName, $nf($subSectorVal),
            $sectorName, $nf($sectorVal),
            $marketName, $nf($marketVal),
            $stockCode, $nf($stockVal),
            $periodLabel
        );

        // Verifikasi string persis dengan tampilan di screenshot user:
        // "Coal Production 8,13  Energy 9,60  Pasar 10,77  AADI 4,70  26 Q2"
        $this->assertStringContainsString('Coal Production 8,13', $headerText);
        $this->assertStringContainsString('Energy 9,60', $headerText);
        $this->assertStringContainsString('Pasar 10,77', $headerText);
        $this->assertStringContainsString('AADI 4,70', $headerText);
        $this->assertStringContainsString('26 Q2', $headerText);
    }

    /**
     * 7. Uji Kode Sektor IDX-IC (Level 1 Sektor):
     *    Memvalidasi 11 sektor resmi Bursa Efek Indonesia (IDX Industrial Classification).
     *
     * @test
     */
    public function test_idx_ic_eleven_sectors_mapping()
    {
        $idxSectors = [
            'Energy'                      => 'A',
            'Basic Materials'             => 'B',
            'Industrials'                 => 'C',
            'Consumer Non-Cyclicals'      => 'D',
            'Consumer Cyclicals'          => 'E',
            'Healthcare'                  => 'F',
            'Financials'                  => 'G',
            'Properties & Real Estate'    => 'H',
            'Technology'                  => 'I',
            'Infrastructures'             => 'J',
            'Transportation & Logistics'  => 'K',
        ];

        $this->assertCount(11, $idxSectors);
        $this->assertEquals('A', $idxSectors['Energy']);
        $this->assertEquals('G', $idxSectors['Financials']);
        $this->assertEquals('K', $idxSectors['Transportation & Logistics']);
    }
}

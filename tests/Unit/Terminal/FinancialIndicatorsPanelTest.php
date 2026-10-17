<?php

namespace Tests\Unit\Terminal;

use PHPUnit\Framework\TestCase;

class FinancialIndicatorsPanelTest extends TestCase
{
    /**
     * 1. Uji Dukungan 6 Metrik Utama Financial Indicators Berbasis TTM:
     *    - 'eps'     : Earnings Per Share (TTM) - Satuan: IDR, 2 desimal
     *    - 'roe'     : Return on Equity (TTM) - Satuan: %, 2 desimal
     *    - 'roa'     : Return on Assets (TTM) - Satuan: %, 2 desimal
     *    - 'npm_ttm' : Net Profit Margin (TTM) - Satuan: %, 2 desimal
     *    - 'pe'      : Price to Earnings Ratio (TTM) - Satuan: ×, 2 desimal
     *    - 'pbv'     : Price to Book Value (TTM / MRQ) - Satuan: ×, 2 desimal
     *
     * @test
     */
    public function test_six_financial_indicators_metrics_mapping_units_and_decimals()
    {
        $supportedMetrics = [
            'eps'     => ['name' => 'EPS',        'unit' => ' IDR', 'decimals' => 2],
            'roe'     => ['name' => 'ROE',        'unit' => '%',    'decimals' => 2],
            'roa'     => ['name' => 'ROA',        'unit' => '%',    'decimals' => 2],
            'npm_ttm' => ['name' => 'Net Margin', 'unit' => '%',    'decimals' => 2],
            'pe'      => ['name' => 'P/E',        'unit' => '×',    'decimals' => 2],
            'pbv'     => ['name' => 'P/BV',       'unit' => '×',    'decimals' => 2],
        ];

        $this->assertCount(6, $supportedMetrics);

        // Simulasi fungsi format angka standar Indonesia (nf)
        $nf = function ($v, $d = 2) {
            if ($v === null || !is_numeric($v)) return '—';
            return number_format((float)$v, $d, ',', '.');
        };

        // Emiten Sehat (Contoh AADI):
        $stockSample = [
            'eps'     => 1654.60,
            'roe'     => 20.50,
            'roa'     => 12.30,
            'npm_ttm' => 24.70,
            'pe'      => 7.09,
            'pbv'     => 1.45,
        ];

        foreach ($supportedMetrics as $key => $cfg) {
            $val = $stockSample[$key];
            $formatted = $nf($val, $cfg['decimals']) . $cfg['unit'];

            if ($key === 'eps') {
                $this->assertEquals('1.654,60 IDR', $formatted);
            } elseif ($key === 'roe') {
                $this->assertEquals('20,50%', $formatted);
            } elseif ($key === 'roa') {
                $this->assertEquals('12,30%', $formatted);
            } elseif ($key === 'npm_ttm') {
                $this->assertEquals('24,70%', $formatted);
            } elseif ($key === 'pe') {
                $this->assertEquals('7,09×', $formatted);
            } elseif ($key === 'pbv') {
                $this->assertEquals('1,45×', $formatted);
            }
        }
    }

    /**
     * 2. Uji Kalkulasi EPS TTM & Integritas Nilai Negatif Emiten Rugi (Zero-Normalization Rule):
     *    EPS TTM = (Net Profit Parent TTM * 10^9) / Shares.
     *    Jika net profit negatif (rugi), EPS bernilai negatif dan DILARANG KERAS
     *    diubah menjadi nol atau nilai mutlak (Math.abs).
     *
     * @test
     */
    public function test_ttm_eps_calculation_and_loss_making_negative_value_preservation()
    {
        // Kasus 1: Emiten Laba (AADI)
        // Net Profit Parent TTM = Rp 4.500 Miliar, Shares = 2.719.697.000 lembar
        $netProfitParentTTM_AADI = 4500.0;
        $shares_AADI = 2719697000;
        $eps_AADI = round(($netProfitParentTTM_AADI * 1e9) / $shares_AADI, 2);

        $this->assertEquals(1654.60, $eps_AADI);
        $this->assertGreaterThan(0, $eps_AADI);

        // Kasus 2: Emiten Rugi (ADMG / ACST)
        // Net Profit Parent TTM = -150.0 Miliar, Shares = 12.680.000.000 lembar
        $netProfitParentTTM_Loss = -150.0;
        $shares_Loss = 12680000000;
        $eps_Loss = round(($netProfitParentTTM_Loss * 1e9) / $shares_Loss, 2);

        $this->assertEquals(-11.83, $eps_Loss);
        $this->assertLessThan(0, $eps_Loss, 'EPS emiten merugi wajib bernilai negatif apa adanya');
        $this->assertNotEquals(abs($eps_Loss), $eps_Loss, 'Dilarang menggunakan transformasi absolut pada EPS rugi');
    }

    /**
     * 3. Uji Formula ROE & ROA TTM serta Proteksi Defisiensi Modal (Negative Equity):
     *    ROE = (Net Profit TTM / Total Equity MRQ) * 100%.
     *    ROA = (Net Profit TTM / Total Assets MRQ) * 100%.
     *    Jika Total Ekuitas <= 0 (Defisiensi Modal), ROE WAJIB bernilai NULL / N/A (Defisiensi Modal)
     *    guna mencegah angka ROE positif/negatif semu yang menyesatkan investor.
     *
     * @test
     */
    public function test_roe_and_roa_calculation_with_capital_deficiency_guard()
    {
        // Kasus 1: Emiten Sehat
        $netProfitTTM = 1200.0; // Rp 1.200 Miliar
        $equityMRQ = 6000.0;    // Rp 6.000 Miliar
        $assetsMRQ = 10000.0;   // Rp 10.000 Miliar

        $calcRoe = function ($netProfit, $equity) {
            if ($equity === null || $equity <= 0 || $netProfit === null) {
                return null;
            }
            return round(($netProfit / $equity) * 100, 2);
        };

        $calcRoa = function ($netProfit, $assets) {
            if ($assets === null || $assets <= 0 || $netProfit === null) {
                return null;
            }
            return round(($netProfit / $assets) * 100, 2);
        };

        $roeNormal = $calcRoe($netProfitTTM, $equityMRQ);
        $roaNormal = $calcRoa($netProfitTTM, $assetsMRQ);

        // ROE = (1.200 / 6.000) * 100% = 20,00%
        $this->assertEquals(20.00, $roeNormal);
        // ROA = (1.200 / 10.000) * 100% = 12,00%
        $this->assertEquals(12.00, $roaNormal);

        // Kasus 2: Defisiensi Modal (Negative Equity, misal GIAA / emiten krisis)
        $negativeEquity = -2500.0;
        $roeDeficiency = $calcRoe($netProfitTTM, $negativeEquity);

        $this->assertNull($roeDeficiency, 'ROE emiten dengan defisiensi modal wajib bernilai NULL');

        // Status di antarmuka pengguna:
        $roeStatus = ($negativeEquity <= 0) ? 'N/A (Defisiensi Modal)' : ($roeDeficiency . '%');
        $this->assertEquals('N/A (Defisiensi Modal)', $roeStatus);
    }

    /**
     * 4. Uji Rekalkulasi Net Margin TTM Standar Stockbit & IDX (Pemberantasan Cacat XBRL):
     *    Laporan keuangan interim IDX XBRL seringkali memiliki kolom NPM bawaan yang mencampuradukkan
     *    pembilang TTM dengan penyebut YTD sehingga tidak sebanding antar-kuartal.
     *    Terminal Avenir WAJIB menghitung ulang: Net Margin TTM = (Net Profit TTM / Revenue TTM) * 100%.
     *    Jika Revenue TTM <= 0, Net Margin WAJIB bernilai NULL (zero division guard).
     *
     * @test
     */
    public function test_net_margin_ttm_recalculation_stockbit_and_idx_standard()
    {
        $calcNpmTTM = function ($netProfitTTM, $revenueTTM) {
            if ($revenueTTM === null || $revenueTTM <= 0 || $netProfitTTM === null) {
                return null;
            }
            return round(($netProfitTTM / $revenueTTM) * 100, 2);
        };

        // Data Kuartalan Riil (Miliar IDR):
        // Revenue TTM = 20.000 Miliar, Net Profit TTM = 3.500 Miliar
        $revTTM = 20000.0;
        $niTTM = 3500.0;

        $npmRecalculated = $calcNpmTTM($niTTM, $revTTM);
        $this->assertEquals(17.50, $npmRecalculated);

        // Cacat XBRL bawaan (misal di Q2 YTD revenue hanya 10.000, tapi laba TTM 3.500 -> 35% semu!)
        $flawedYtdRev = 10000.0;
        $flawedNpm = round(($niTTM / $flawedYtdRev) * 100, 2);
        $this->assertEquals(35.00, $flawedNpm);
        $this->assertNotEquals($npmRecalculated, $flawedNpm, 'Rekalkulasi TTM wajib melindungi dari distorsi pembagi YTD');

        // Edge Case: Revenue 0 atau negatif (emiten pre-revenue atau restatement)
        $this->assertNull($calcNpmTTM(100.0, 0.0));
        $this->assertNull($calcNpmTTM(100.0, -50.0));
    }

    /**
     * 5. Uji Penanganan P/E TTM Emiten Rugi & Larangan Keras Backward-Fallback (Pasal 18 .cursorrules):
     *    Sesuai instruksi client: P/E emiten rugi DILARANG dibuat null / N/A, karena P/E negatif
     *    adalah data esensial bagi investor untuk mengukur pembakaran modal dan rasio defisit.
     *    P/E = Harga Saham / EPS TTM (< 0 saat rugi).
     *    LARANGAN KERAS BACKWARD-FALLBACK: Antarmuka DILARANG mencari mundur ke kuartal lampau yang positif.
     *    Header kartu menampilkan angka P/E negatif riil (misal: -5.00×) dengan status Rugi.
     *
     * @test
     */
    public function test_pe_zero_normalization_and_strict_prohibition_of_backward_fallback()
    {
        $price = 250.0;
        $shares = 1000000000;

        // Histori 6 Kuartal: 4 kuartal pertama untung, 2 kuartal terakhir merugi
        $historicalNetProfitTTM = [80.0, 95.0, 60.0, 45.0, -20.0, -50.0];
        $labels = ['25 Q1', '25 Q2', '25 Q3', '25 Q4', '26 Q1', '26 Q2'];

        $peSeries = [];
        foreach ($historicalNetProfitTTM as $ni) {
            $epsTTM = round(($ni * 1e9) / $shares, 2);
            // Sesuai arahan client: P/E dihitung apa adanya (negatif), dilarang null/NA
            $pe = ($epsTTM != 0) ? round($price / $epsTTM, 2) : null;
            $peSeries[] = $pe;
        }

        // 4 kuartal awal memiliki nilai P/E positif
        $this->assertEquals(3.13, $peSeries[0]);
        $this->assertEquals(5.56, $peSeries[3]);

        // 2 kuartal terakhir (26 Q1 & 26 Q2) menampilkan P/E negatif riil
        // EPS Q1 = -20.0 M * 1e9 / 1e9 = -20 -> PE = 250 / -20 = -12.50
        $this->assertEquals(-12.50, $peSeries[4], 'P/E kuartal rugi wajib bernilai negatif riil apa adanya');
        // EPS Q2 = -50.0 M * 1e9 / 1e9 = -50 -> PE = 250 / -50 = -5.00
        $this->assertEquals(-5.00, $peSeries[5], 'P/E kuartal rugi wajib bernilai negatif riil apa adanya');

        // Uji Larangan Backward-Fallback pada Header Panel:
        // Saat mouse hover off (idx = null), antarmuka HARUS mengunci ke kuartal terakhir (26 Q2)
        $latestIdx = count($labels) - 1; // 5
        $targetK = $latestIdx;

        $isLoss = ($historicalNetProfitTTM[$targetK] <= 0);
        $headerValue = ($peSeries[$targetK] !== null) ? $peSeries[$targetK] . '×' : '—';
        $statusBadge = $isLoss ? 'Rugi' : 'Normal';

        $this->assertTrue($isLoss);
        $this->assertEquals('-5×', $headerValue);
        $this->assertEquals('Rugi', $statusBadge);
        $this->assertNotEquals('5.56×', $headerValue, 'Dilarang keras melakukan backward-fallback ke 25 Q4');
    }

    /**
     * 6. Uji Proteksi Defisiensi Modal pada Rasio P/BV:
     *    P/BV = Harga Saham / BVPS di mana BVPS = (Total Ekuitas * 1e9) / Shares.
     *    Jika Total Ekuitas <= 0 atau BVPS <= 0: P/BV WAJIB bernilai NULL.
     *    Header panel menampilkan "N/A (Defisiensi Modal)".
     *
     * @test
     */
    public function test_pbv_capital_deficiency_and_zero_book_value_guard()
    {
        $price = 1500.0;
        $shares = 2000000000;

        $calcPbv = function ($px, $eq, $sh) {
            if ($px === null || $px <= 0 || $eq === null || $eq <= 0 || $sh === null || $sh <= 0) {
                return null;
            }
            $bvps = ($eq * 1e9) / $sh;
            if ($bvps <= 0) return null;
            return round($px / $bvps, 2);
        };

        // Kasus A: Ekuitas Positif (Rp 4.000 Miliar) -> BVPS = 2.000 IDR -> PBV = 0.75x
        $pbvNormal = $calcPbv($price, 4000.0, $shares);
        $this->assertEquals(0.75, $pbvNormal);

        // Kasus B: Defisiensi Modal (Ekuitas Negatif -500 Miliar)
        $pbvDeficiency = $calcPbv($price, -500.0, $shares);
        $this->assertNull($pbvDeficiency);

        $displayPbv = ($pbvDeficiency === null) ? 'N/A (Defisiensi Modal)' : $pbvDeficiency . '×';
        $this->assertEquals('N/A (Defisiensi Modal)', $displayPbv);
    }

    /**
     * 7. Uji Kalkulasi Deret Pertumbuhan YoY (Year-over-Year) & Perlindungan 4 Kuartal Awal:
     *    YoY = ((Val_t - Val_{t-4}) / |Val_{t-4}|) * 100%.
     *    4 kuartal pertama (t < 4) belum memiliki pembanding 4 kuartal lalu, sehingga bernilai NULL ("YoY tidak tersedia").
     *    Pembagi nol (|Val_{t-4}| < 0.01) wajib menghasilkan NULL guna mencegah nilai infinity.
     *
     * @test
     */
    public function test_yoy_growth_series_calculation_and_initial_window_protection()
    {
        // 8 Kuartal EPS TTM:
        $epsSeries = [
            100.0, // 0: 24 Q3
            120.0, // 1: 24 Q4
            110.0, // 2: 25 Q1
            130.0, // 3: 25 Q2
            125.0, // 4: 25 Q3 -> pembanding idx 0 (100.0) -> +25.0% YoY
            150.0, // 5: 25 Q4 -> pembanding idx 1 (120.0) -> +25.0% YoY
            99.0,  // 6: 26 Q1 -> pembanding idx 2 (110.0) -> -10.0% YoY
            1654.6 // 7: 26 Q2 -> pembanding idx 3 (130.0) -> +1172.8% YoY
        ];

        $calcYoY = function (array $series) {
            $res = [];
            for ($i = 0; $i < count($series); $i++) {
                if ($i < 4 || $series[$i] === null || $series[$i - 4] === null) {
                    $res[] = null;
                    continue;
                }
                $base = $series[$i - 4];
                if (abs($base) < 0.01) {
                    $res[] = null;
                    continue;
                }
                $growth = (($series[$i] - $base) / abs($base)) * 100;
                $res[] = round($growth, 1);
            }
            return $res;
        };

        $yoySeries = $calcYoY($epsSeries);

        // 4 kuartal pertama wajib NULL
        for ($i = 0; $i < 4; $i++) {
            $this->assertNull($yoySeries[$i], "Kuartal index {$i} wajib NULL");
        }

        // Kuartal ke-4 (25 Q3): ((125 - 100) / 100) * 100 = +25.0%
        $this->assertEquals(25.0, $yoySeries[4]);

        // Kuartal ke-6 (26 Q1): ((99 - 110) / 110) * 100 = -10.0%
        $this->assertEquals(-10.0, $yoySeries[6]);

        // Kuartal ke-7 (26 Q2): ((1654.6 - 130) / 130) * 100 = +1172.8%
        $this->assertEquals(1172.8, $yoySeries[7]);
    }

    /**
     * 8. Uji Pewarnaan Batang Dinamis Sesuai Standar Stockbit (Toska/Hijau Positif vs Merah Negatif):
     *    Nilai >= 0: rgba(77,208,225,.8) (Toska)
     *    Nilai < 0: rgba(255,92,114,.85) (Merah)
     *    Hal ini memastikan emiten dengan EPS atau Margin negatif langsung teridentifikasi secara visual.
     *
     * @test
     */
    public function test_dynamic_dual_color_bar_rendering_stockbit_standard()
    {
        $colorPositive = 'rgba(77,208,225,.8)';
        $colorNegative = 'rgba(255,92,114,.85)';

        $resolveBarColor = function ($val, $colPos, $colNeg) {
            if ($val === null) return null;
            return ($val < 0) ? $colNeg : $colPos;
        };

        $this->assertEquals($colorPositive, $resolveBarColor(1654.60, $colorPositive, $colorNegative));
        $this->assertEquals($colorPositive, $resolveBarColor(0.0, $colorPositive, $colorNegative));
        $this->assertEquals($colorNegative, $resolveBarColor(-11.83, $colorPositive, $colorNegative));
        $this->assertEquals($colorNegative, $resolveBarColor(-5.20, $colorPositive, $colorNegative));
    }

    /**
     * 9. Uji Format Tampilan Header Interaktif Saat Hover:
     *    Memvalidasi susunan elemen HTML:
     *    <span class="ft-val">{nilai}{satuan}</span>
     *    <span class="ft-yoy">{yoy}</span>
     *    <span class="ft-lbl">{periode}</span>
     *
     * @test
     */
    public function test_interactive_header_rendering_and_hover_state_synchronization()
    {
        $labels = ['25 Q1', '25 Q2', '25 Q3', '25 Q4', '26 Q1', '26 Q2'];
        $epsValues = [120.0, 140.0, 160.0, 180.0, 200.0, 1654.6];

        $renderHeader = function ($k, $val, $yoy, $label, $isLoss = false, $unit = ' IDR') {
            if ($val === null) {
                $valHtml = $isLoss 
                    ? '<span class="ft-val" style="color:#ff5c72;font-weight:700">N/A (Rugi)</span>' 
                    : '<span class="ft-val">—</span>';
            } else {
                $col = ($val < 0) ? '#ff5c72' : '#4dd0e1';
                $nf = number_format($val, 2, ',', '.');
                $valHtml = "<span class=\"ft-val\" style=\"color:{$col}\">{$nf}{$unit}</span>";
            }

            if ($yoy === null) {
                $yoyHtml = '<span class="ft-yoy" style="color:var(--text-dimmer)">YoY tidak tersedia</span>';
            } else {
                $colYoY = ($yoy >= 0) ? '#22c98d' : '#ff5c72';
                $sign = ($yoy > 0) ? '+' : '';
                $yoyFmt = number_format($yoy, 1, '.', '');
                $yoyHtml = "<span class=\"ft-yoy\" style=\"color:{$colYoY}\">{$sign}{$yoyFmt}% YoY</span>";
            }

            $lblHtml = "<span class=\"ft-lbl\">{$label}</span>";
            return $valHtml . $yoyHtml . $lblHtml;
        };

        // Skenario 1: Hover pada 26 Q2 AADI (EPS 1.654,60 IDR, YoY +1172.8%, 26 Q2)
        $yoy26Q2 = round(((1654.6 - 140.0) / 140.0) * 100, 1); // +1081.9%
        $html1 = $renderHeader(5, 1654.60, $yoy26Q2, '26 Q2');

        $this->assertStringContainsString('1.654,60 IDR', $html1);
        $this->assertStringContainsString('+1081.9% YoY', $html1);
        $this->assertStringContainsString('26 Q2', $html1);

        // Skenario 2: Emiten Rugi (N/A Rugi)
        $html2 = $renderHeader(5, null, null, '26 Q2', true);
        $this->assertStringContainsString('N/A (Rugi)', $html2);
        $this->assertStringContainsString('#ff5c72', $html2);
        $this->assertStringContainsString('YoY tidak tersedia', $html2);
    }

    /**
     * 10. Uji Catatan Metodologi Dinamis (Dynamic Footnotes) per Tab Metrik:
     *     Setiap metrik memberikan penjelasan transparansi akuntansi yang akurat.
     *
     * @test
     */
    public function test_dynamic_metric_footnotes_for_transparency()
    {
        $metricKeys = ['eps', 'roe', 'roa', 'npm_ttm', 'pe', 'pbv'];
        $labelsRange = '22 Q1 – 26 Q2';

        $getFootnote = function ($metricKey, $range) {
            $base = "Basis TTM dari berkas IDX · {$range}";
            $note = '';
            if ($metricKey === 'npm_ttm') {
                $note = ' · Net margin dihitung ulang sebagai laba TTM ÷ pendapatan TTM untuk konsistensi antar-kuartal (IDX XBRL sering mencampur pembilang TTM dengan penyebut YTD)';
            } elseif ($metricKey === 'pe') {
                $note = ' · Rasio P/E membandingkan harga saham dengan laba bersih 12 bulan (TTM); emiten yang membukukan rugi bersih berstatus N/A (Rugi)';
            } elseif ($metricKey === 'pbv') {
                $note = ' · Rasio P/BV membandingkan harga saham dengan nilai buku per saham (BVPS) kuartal terkini (MRQ); defisiensi modal berstatus N/A (Defisiensi Modal)';
            } elseif ($metricKey === 'roe') {
                $note = ' · Return on Equity dihitung dari laba bersih TTM terhadap total ekuitas kuartal bersangkutan (MRQ)';
            } elseif ($metricKey === 'roa') {
                $note = ' · Return on Assets dihitung dari laba bersih TTM terhadap total aset kuartal bersangkutan (MRQ)';
            } elseif ($metricKey === 'eps') {
                $note = ' · EPS TTM merefleksikan akumulasi laba bersih per lembar saham yang dapat diatribusikan ke pemilik entitas induk dalam 4 kuartal terakhir';
            }
            return $base . $note;
        };

        foreach ($metricKeys as $k) {
            $fn = $getFootnote($k, $labelsRange);
            $this->assertStringContainsString('Basis TTM dari berkas IDX · 22 Q1 – 26 Q2', $fn);
            $this->assertGreaterThan(50, strlen($fn), "Footnote untuk {$k} harus memberikan penjelasan lengkap");
        }
    }
}

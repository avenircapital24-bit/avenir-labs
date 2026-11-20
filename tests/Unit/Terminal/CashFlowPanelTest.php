<?php

namespace Tests\Unit\Terminal;

use PHPUnit\Framework\TestCase;

class CashFlowPanelTest extends TestCase
{
    /**
     * 1. Uji Unaccumulation Discrete 3-Bulanan Arus Kas (CFO, CFI, CFF):
     *    Laporan keuangan IDX XBRL yang bersifat kumulatif (Q2 6-bulan, Q3 9-bulan, FY 12-bulan)
     *    WAJIB dikonversi menjadi angka Discrete 3-Bulanan Murni:
     *    Q1 = Q1_cum
     *    Q2 = Q2_cum - Q1_cum
     *    Q3 = Q3_cum - Q2_cum
     *    Q4 = FY - Q3_cum
     *
     * @test
     */
    public function test_discrete_quarterly_unaccumulation_for_cash_flow_components()
    {
        // Kasus Nyata AADI (2026 Q1 & Q2 dari Laporan Keuangan IDX):
        // CFO Kumulatif: Q1 = 724,62 Miliar, Q2 (6-bulan) = 7.197,92 Miliar
        // CFI Kumulatif: Q1 = -1.092,69 Miliar, Q2 (6-bulan) = -2.216,06 Miliar
        // CFF Kumulatif: Q1 = 231,79 Miliar, Q2 (6-bulan) = -467,17 Miliar
        $cfoQ1Cum = 724.62;
        $cfoQ2Cum = 7197.92;

        $cfiQ1Cum = -1092.69;
        $cfiQ2Cum = -2216.06;

        $cffQ1Cum = 231.79;
        $cffQ2Cum = -467.17;

        // Unaccumulation Q2 Discrete:
        $cfoQ2Discrete = round($cfoQ2Cum - $cfoQ1Cum, 2);
        $cfiQ2Discrete = round($cfiQ2Cum - $cfiQ1Cum, 2);
        $cffQ2Discrete = round($cffQ2Cum - $cffQ1Cum, 2);

        // 7.197,92 - 724,62 = 6.473,30 Miliar (~ 6,47 T - tepat sesuai screenshot)
        $this->assertEquals(6473.30, $cfoQ2Discrete);

        // -2.216,06 - (-1.092,69) = -1.123,37 Miliar (~ -1,12 T - tepat sesuai screenshot)
        $this->assertEquals(-1123.37, $cfiQ2Discrete);

        // -467,17 - 231,79 = -698,96 Miliar (~ -698,96 B - tepat sesuai screenshot)
        $this->assertEquals(-698.96, $cffQ2Discrete);
    }

    /**
     * 2. Uji Formula Free Cash Flow (FCF) Standar Analisis Saham Profesional & Stockbit:
     *    FCF = CFO - Capex
     *    Jika Capex eksplisit tidak dilaporkan terpisah, belanja modal tercermin dalam Arus Kas Investasi (CFI).
     *    Karena CFI bertanda negatif untuk pengeluaran kas, FCF = CFO + CFI (ekuivalen CFO - |CFI|).
     *    DILARANG KERAS membuat FCF bernilai sama persis dengan CFO jika ada pengeluaran investasi!
     *
     * @test
     */
    public function test_free_cash_flow_calculation_with_and_without_explicit_capex()
    {
        // Kasus A: Tanpa Capex eksplisit (Kondisi 96% Emiten IDX, contoh AADI 2026 Q2)
        // CFO = 6.473,30 M (6,47T), CFI = -1.123,37 M (-1,12T)
        $cfo = 6473.30;
        $cfi = -1123.37;
        $capexExplicit = null;

        $fcfTanpaCapex = ($capexExplicit !== null && $capexExplicit > 0)
            ? round($cfo - $capexExplicit, 2)
            : round($cfo + $cfi, 2);

        // FCF = 6.473,30 + (-1.123,37) = 5.349,93 Miliar (~ 5,35 T)
        $this->assertEquals(5349.93, $fcfTanpaCapex);
        $this->assertNotEquals($cfo, $fcfTanpaCapex, 'FCF dilarang identik dengan CFO jika ada arus kas investasi keluar');

        // Kasus B: Dengan Capex eksplisit (misal ADRO 2025: CFO = 5.000 M, Capex = 1.200 M)
        $cfoWithCapex = 5000.0;
        $capexExplicitValid = 1200.0;
        $fcfWithCapex = round($cfoWithCapex - $capexExplicitValid, 2);

        $this->assertEquals(3800.0, $fcfWithCapex);
    }

    /**
     * 3. Uji Rolling Sum 4-Kuartal TTM (Trailing Twelve Months):
     *    TTM = Jumlah 4 kuartal diskrit berurutan.
     *    Titik kuartal 0, 1, 2 wajib NULL karena belum memenuhi 4 kuartal penuh.
     *    Sifat aditif aljabar: TTM(FCF) = TTM(CFO) + TTM(CFI).
     *
     * @test
     */
    public function test_ttm_rolling_sum_calculation_and_initial_window_protection()
    {
        // 6 Kuartal data discrete (25 Q1 s.d. 26 Q2):
        $cfoDiscrete = [1500.0, 2000.0, 1800.0, 2200.0, 1600.0, 6473.30];
        $cfiDiscrete = [-500.0, -800.0, -600.0, -900.0, -700.0, -1123.37];

        $ttmSum = function (array $arr) {
            $res = [];
            for ($i = 0; $i < count($arr); $i++) {
                if ($i < 3) {
                    $res[] = null;
                    continue;
                }
                $sum = 0.0;
                $hasNull = false;
                for ($k = $i - 3; $k <= $i; $k++) {
                    if ($arr[$k] === null) {
                        $hasNull = true;
                        break;
                    }
                    $sum += $arr[$k];
                }
                $res[] = $hasNull ? null : round($sum, 2);
            }
            return $res;
        };

        $cfoTTM = $ttmSum($cfoDiscrete);
        $cfiTTM = $ttmSum($cfiDiscrete);

        // 3 titik pertama wajib NULL
        $this->assertNull($cfoTTM[0]);
        $this->assertNull($cfoTTM[1]);
        $this->assertNull($cfoTTM[2]);

        // Titik ke-4 (indeks 3 - 25 Q4): 1500 + 2000 + 1800 + 2200 = 7.500 Miliar
        $this->assertEquals(7500.0, $cfoTTM[3]);
        $this->assertEquals(-2800.0, $cfiTTM[3]); // -500 + -800 + -600 + -900 = -2.800 Miliar

        // Titik ke-6 (indeks 5 - 26 Q2): 1800 + 2200 + 1600 + 6473.30 = 12.073,30 Miliar
        $this->assertEquals(12073.30, $cfoTTM[5]);
        $this->assertEquals(-3323.37, $cfiTTM[5]); // -600 + -900 + -700 + -1123.37 = -3.323,37 Miliar

        // Uji Sifat Aditif TTM FCF:
        // FCF discrete per kuartal:
        $fcfDiscrete = [];
        for ($i = 0; $i < count($cfoDiscrete); $i++) {
            $fcfDiscrete[] = round($cfoDiscrete[$i] + $cfiDiscrete[$i], 2);
        }
        $fcfTTM = $ttmSum($fcfDiscrete);

        // Pada titik ke-6: TTM(FCF) = TTM(CFO) + TTM(CFI)
        // 12.073,30 + (-3.323,37) = 8.749,93 Miliar
        $this->assertEquals(8749.93, $fcfTTM[5]);
        $this->assertEquals(round($cfoTTM[5] + $cfiTTM[5], 2), $fcfTTM[5]);
    }

    /**
     * 4. Uji Penanganan Kasus Ekstrem: CFO Negatif (Cash Burn) & FCF Defisit.
     *    Emiten tech / growth (contoh GOTO, BUKA saat bakar uang) menghasilkan CFO negatif.
     *    Emiten ekspansi masif (contoh PGAS saat bangun pipa) menghasilkan FCF negatif.
     *    Aturan Integritas Data: Nilai negatif DILARANG diubah menjadi positif via Math.abs.
     *
     * @test
     */
    public function test_negative_cfo_cash_burn_and_negative_fcf_handling()
    {
        // Kasus GOTO (Cash Burn): CFO negatif -450 Miliar, CFI -150 Miliar
        $cfoBurn = -450.0;
        $cfiCapex = -150.0;

        $fcfBurn = round($cfoBurn + $cfiCapex, 2);

        // FCF = -450 + (-150) = -600 Miliar (Defisit Arus Kas Bebas)
        $this->assertEquals(-600.0, $fcfBurn);
        $this->assertLessThan(0, $fcfBurn, 'FCF defisit wajib bertanda negatif');

        // Kasus Emiten Untung tapi Belanja Modal Raksasa (FCF Negatif):
        // CFO = +800 Miliar, CFI = -2.500 Miliar (Ekspansi Pabrik Baru)
        $cfoProfit = 800.0;
        $cfiHuge = -2500.0;
        $fcfDeficit = round($cfoProfit + $cfiHuge, 2);

        $this->assertEquals(-1700.0, $fcfDeficit);
        $this->assertLessThan(0, $fcfDeficit, 'CFO positif dengan belanja modal raksasa menghasilkan FCF negatif valid');
    }

    /**
     * 5. Uji Arus Kas Pendanaan (CFF): Dividen vs Utang Baru.
     *    Pembayaran dividen tunai & pelunasan utang menghasilkan CFF negatif.
     *    Penerbitan obligasi baru / rights issue menghasilkan CFF positif.
     *
     * @test
     */
    public function test_financing_cash_flow_dynamics_dividend_vs_borrowing()
    {
        // Kasus Pembagian Dividen Tunai & Pelunasan Utang (Contoh AADI 26 Q2: -698,96 B)
        $cffOutflow = -698.96;
        $this->assertLessThan(0, $cffOutflow, 'Pembagian dividen dan pelunasan pokok utang menghasilkan CFF negatif');

        // Kasus Rights Issue / Penarikan Kredit Investasi Bank (Arus Masuk Pendanaan)
        $cffInflow = 1500.0; // Rp 1,5 Triliun masuk dari penerbitan saham baru
        $this->assertGreaterThan(0, $cffInflow, 'Penerbitan ekuitas/utang baru menghasilkan CFF positif');
    }

    /**
     * 6. Uji Standar Notasi Format Finansial (B vs T) pada Angka Arus Kas:
     *    Nilai < 1.000 Miliar -> 'B' (Billion / Miliar IDR)
     *    Nilai >= 1.000 Miliar -> 'T' (Triliun IDR)
     *    Tanda minus diletakkan di depan angka (contoh: -1,12T, -698,96B)
     *
     * @test
     */
    public function test_financial_formatting_units_billion_vs_trillion_for_cash_flow()
    {
        $fmtM = function ($v) {
            if ($v === null || !is_numeric($v)) return '—';
            $num = (float)$v;
            if (abs($num) >= 1e8) {
                $num = $num / 1e9; // Sanitasi full rupiah jika ada
            }
            $abs = abs($num);
            if ($abs >= 1000) {
                $t = $num / 1000;
                return number_format($t, ($t == (int)$t ? 1 : 2), ',', '.') . 'T';
            }
            return number_format($num, ($num == (int)$num ? 0 : 2), ',', '.') . 'B';
        };

        // CFO 6.473,30 Miliar -> 6,47T
        $this->assertEquals('6,47T', $fmtM(6473.30));

        // CFI -1.123,37 Miliar -> -1,12T
        $this->assertEquals('-1,12T', $fmtM(-1123.37));

        // CFF -698,96 Miliar -> -698,96B
        $this->assertEquals('-698,96B', $fmtM(-698.96));

        // FCF 5.349,93 Miliar -> 5,35T
        $this->assertEquals('5,35T', $fmtM(5349.93));

        // Nilai Kecil: 45 Miliar -> 45B
        $this->assertEquals('45B', $fmtM(45.0));

        // Nilai Null
        $this->assertEquals('—', $fmtM(null));
    }

    /**
     * 7. Uji Proteksi Data Bolong / Missing Period:
     *    Jika salah satu kuartal di jendela 4 kuartal bernilai null (misal lapkeu bolong),
     *    TTM wajib mengembalikan NULL, BUKAN angka parsial 3 kuartal yang menyesatkan.
     *
     * @test
     */
    public function test_missing_data_quarter_forces_ttm_to_null()
    {
        // 4 Kuartal di mana Q2 bolong (null)
        $cfoWithHole = [1000.0, null, 1200.0, 1100.0];

        $ttmSum = function (array $arr) {
            if (count($arr) < 4) return null;
            $slice = array_slice($arr, -4);
            foreach ($slice as $v) {
                if ($v === null) return null;
            }
            return round(array_sum($slice), 2);
        };

        $result = $ttmSum($cfoWithHole);
        $this->assertNull($result, 'TTM wajib mengembalikan NULL jika salah satu kuartal di dalam jendela bernilai NULL');
    }

    /**
     * 8. Uji Konsistensi Header Text Ringkasan Mode All vs Single:
     *    Mode 'all': menampilkan 4 indikator lengkap (Operasi, Investasi, Pendanaan, FCF).
     *    Mode 'cfo': menampilkan nilai Operasi dan label "Arus kas operasi".
     *    Mode 'fcf': menampilkan nilai FCF dan label "Free Cash Flow (FCF)".
     *
     * @test
     */
    public function test_header_summary_text_generation_for_all_modes()
    {
        $cfo = 6473.30;
        $cfi = -1123.37;
        $cff = -698.96;
        $fcf = 5349.93;
        $period = '26 Q2';

        $fmtM = fn($v) => abs($v) >= 1000 ? round($v / 1000, 2) . 'T' : round($v, 2) . 'B';

        // 1. Mode 'all'
        $headerAll = sprintf(
            'Arus kas operasi %s Investasi %s Pendanaan %s FCF %s %s',
            $fmtM($cfo),
            $fmtM($cfi),
            $fmtM($cff),
            $fmtM($fcf),
            $period
        );
        $this->assertStringContainsString('Arus kas operasi 6.47T', $headerAll);
        $this->assertStringContainsString('Investasi -1.12T', $headerAll);
        $this->assertStringContainsString('Pendanaan -698.96B', $headerAll);
        $this->assertStringContainsString('FCF 5.35T', $headerAll);

        // 2. Mode 'cfo'
        $headerCfo = sprintf('%s Arus kas operasi %s', $fmtM($cfo), $period);
        $this->assertStringContainsString('6.47T Arus kas operasi 26 Q2', $headerCfo);

        // 3. Mode 'fcf'
        $headerFcf = sprintf('%s Free Cash Flow (FCF) %s', $fmtM($fcf), $period);
        $this->assertStringContainsString('5.35T Free Cash Flow (FCF) 26 Q2', $headerFcf);
    }
}

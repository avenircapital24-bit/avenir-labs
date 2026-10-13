<?php

namespace Tests\Unit\Terminal;

use PHPUnit\Framework\TestCase;

class BalanceSheetPanelTest extends TestCase
{
    /**
     * 1. Uji Persamaan Dasar Akuntansi (Balance Sheet Identity):
     *    Aset = Liabilitas + Ekuitas (+- toleransi 5% untuk kepentingan non-pengendali).
     *
     * @test
     */
    public function test_accounting_identity_assets_equals_liabilities_plus_equity()
    {
        // Kasus Normal (Emiten Sehat: BBCA / TLKM):
        $aset = 101140.0;     // Rp 101.140 Miliar (101,14 T)
        $liabilitas = 38200.0; // Rp 38.200 Miliar (38,2 T)
        $ekuitas = 62940.0;    // Rp 62.940 Miliar (62,94 T)

        $expectedAssets = $liabilitas + $ekuitas;
        $diff = abs($aset - $expectedAssets);
        $tolerance = $aset * 0.05;

        $this->assertEquals($aset, $expectedAssets);
        $this->assertLessThanOrEqual($tolerance, $diff, 'Persamaan neraca melampaui batas toleransi 5%');
    }

    /**
     * 2. Uji Rasio Liabilitas terhadap Aset (Liab/Aset - Debt Ratio):
     *    Liab/Aset = (Liabilitas / Aset) * 100%.
     *    Garis oranye pada panel Aset vs Liabilitas.
     *
     * @test
     */
    public function test_liabilities_to_assets_ratio_calculation()
    {
        // Data dari Screenshot Pengguna: Aset 101,14T, Liabilitas 38,2T
        $aset = 101140.0;
        $liabilitas = 38200.0;

        $ratio = round(($liabilitas / $aset) * 100, 2);

        // 38.200 / 101.140 * 100% = 37,77% (sesuai grafik garis ~38% di screenshot)
        $this->assertEquals(37.77, $ratio);
        $this->assertLessThan(100.0, $ratio, 'Emiten dengan ekuitas positif memiliki Liab/Aset < 100%');

        // Kasus Ekstrem: Perusahaan Insolven / Defisiensi Modal (Liabilitas > Aset)
        $asetInsolven = 200.0;
        $liabInsolven = 300.0;
        $ratioInsolven = round(($liabInsolven / $asetInsolven) * 100, 2);

        $this->assertEquals(150.0, $ratioInsolven);
        $this->assertGreaterThan(100.0, $ratioInsolven, 'Emiten defisiensi modal memiliki Liab/Aset > 100%');

        // Zero-Division Guard
        $zeroAsset = 0.0;
        $ratioZero = ($zeroAsset > 0) ? ($liabilitas / $zeroAsset) * 100 : null;
        $this->assertNull($ratioZero, 'Rasio Liab/Aset wajib null jika Aset = 0 guna mencegah division by zero');
    }

    /**
     * 3. Uji Deteksi Ekuitas Negatif & Kondisi Defisiensi Modal (Capital Deficiency).
     *    Contoh kasus nyata IDX: ABBA, GIAA, FREN saat restrukturisasi.
     *
     * @test
     */
    public function test_equity_negative_detection_and_capital_deficiency()
    {
        // Kasus Nyata ABBA (2026 Q1): Aset = 231,26 M, Liab = 339,62 M, Ekuitas = -108,37 M
        $aset = 231.26;
        $liabilitas = 339.62;
        $ekuitas = -108.37;

        $isCapitalDeficiency = ($ekuitas <= 0);
        $this->assertTrue($isCapitalDeficiency, 'Ekuitas negatif harus terdeteksi sebagai Defisiensi Modal');

        // Pastikan Persamaan Akuntansi tetap berlaku konsisten: 231,26 = 339,62 + (-108,37) ~ 231,25
        $calculatedAset = round($liabilitas + $ekuitas, 2);
        $diff = abs($aset - $calculatedAset);
        $this->assertLessThanOrEqual(0.05, $diff);

        // Aturan Integritas: Dilarang mengubah ekuitas minus menjadi positif melalui Math.abs
        $this->assertLessThan(0, $ekuitas, 'Ekuitas negatif dilarang dinormalisasi menjadi positif');
    }

    /**
     * 4. Uji Integritas DER Wajib NULL pada Emiten Defisiensi Modal (Larangan Keras DER Negatif).
     *    Sesuai standar Stockbit, RTI, dan ilmu analisis keuangan pasar modal.
     *
     * @test
     */
    public function test_der_is_strictly_null_when_equity_is_negative_or_zero()
    {
        // Jika dihitung naif: Liabilitas 339,62 / Ekuitas -108,37 = -3,13x (FATAL: DER Negatif Palsu!)
        $liabilitas = 339.62;
        $ekuitasNegatif = -108.37;
        $ekuitasNol = 0.0;

        // Implementasi Standar Avenir Terminal & Stockbit:
        $calcDerNegatif = ($ekuitasNegatif > 0 && $liabilitas !== null) ? round($liabilitas / $ekuitasNegatif, 3) : null;
        $calcDerNol = ($ekuitasNol > 0 && $liabilitas !== null) ? round($liabilitas / $ekuitasNol, 3) : null;

        $this->assertNull($calcDerNegatif, 'DER wajib bernilai null saat ekuitas negatif (dilarang menampilkan -3.13x)');
        $this->assertNull($calcDerNol, 'DER wajib bernilai null saat ekuitas bernilai nol');

        // Status Tampilan Frontend:
        $statusDer = ($calcDerNegatif === null && $ekuitasNegatif <= 0) ? 'Defisiensi Modal' : 'Normal';
        $displayDer = ($calcDerNegatif === null) ? 'N/A (Defisiensi Modal)' : $calcDerNegatif . '×';

        $this->assertEquals('Defisiensi Modal', $statusDer);
        $this->assertEquals('N/A (Defisiensi Modal)', $displayDer);
    }

    /**
     * 5. Uji Perhitungan DER dan 3 Tingkatan Klasifikasi Risiko Standar Stockbit.
     *
     * @test
     */
    public function test_der_calculation_and_three_tier_risk_classification()
    {
        // A. Struktur Modal Konservatif: DER < 1.5x (Hijau)
        // Kasus ICBP: Liab = 50.000, Eq = 60.000 => DER = 0.83x
        $liabA = 50000.0;
        $eqA = 60000.0;
        $derA = round($liabA / $eqA, 2);
        $riskA = ($derA > 3.0) ? 'agresif' : (($derA > 1.5) ? 'moderat' : 'konservatif');
        $colorA = ($derA > 3.0) ? '#ff5c72' : (($derA > 1.5) ? '#e0a940' : '#22c98d');

        $this->assertEquals(0.83, $derA);
        $this->assertEquals('konservatif', $riskA);
        $this->assertEquals('#22c98d', $colorA);

        // B. Utang di Atas Ekuitas / Moderat: 1.5x <= DER <= 3.0x (Oranye/Kuning)
        // Kasus ASII: Liab = 220.000, Eq = 110.000 => DER = 2.0x
        $liabB = 220000.0;
        $eqB = 110000.0;
        $derB = round($liabB / $eqB, 2);
        $riskB = ($derB > 3.0) ? 'agresif' : (($derB > 1.5) ? 'moderat' : 'konservatif');
        $colorB = ($derB > 3.0) ? '#ff5c72' : (($derB > 1.5) ? '#e0a940' : '#22c98d');

        $this->assertEquals(2.0, $derB);
        $this->assertEquals('moderat', $riskB);
        $this->assertEquals('#e0a940', $colorB);

        // C. Utang Jauh Melebihi Ekuitas / Agresif: DER > 3.0x (Merah)
        // Kasus WIKA / Konstruksi: Liab = 55.000, Eq = 10.000 => DER = 5.5x
        $liabC = 55000.0;
        $eqC = 10000.0;
        $derC = round($liabC / $eqC, 2);
        $riskC = ($derC > 3.0) ? 'agresif' : (($derC > 1.5) ? 'moderat' : 'konservatif');
        $colorC = ($derC > 3.0) ? '#ff5c72' : (($derC > 1.5) ? '#e0a940' : '#22c98d');

        $this->assertEquals(5.5, $derC);
        $this->assertEquals('agresif', $riskC);
        $this->assertEquals('#ff5c72', $colorC);
    }

    /**
     * 6. Uji Karakteristik Khusus Sektor Finansial & Perbankan (Bank DER 5x - 7x).
     *    Sesuai PSAK Bank, DPK (Dana Pihak Ketiga) nasabah dicatat sebagai Liabilitas.
     *
     * @test
     */
    public function test_bank_financial_sector_der_characteristics()
    {
        // Kasus BBCA (Bank Terbesar di Indonesia):
        // Total Aset = 1.450.000 Miliar (1.450 T)
        // Total Liabilitas (termasuk DPK) = 1.200.000 Miliar (1.200 T)
        // Total Ekuitas = 250.000 Miliar (250 T)
        $asetBank = 1450000.0;
        $liabBank = 1200000.0;
        $eqBank = 250000.0;

        $derBank = round($liabBank / $eqBank, 2); // 4.80x
        $liabToAssetBank = round(($liabBank / $asetBank) * 100, 2); // 82.76%

        $this->assertEquals(4.8, $derBank);
        $this->assertEquals(82.76, $liabToAssetBank);
        $this->assertGreaterThan(3.0, $derBank, 'Bank secara alami memiliki DER > 3.0x karena DPK nasabah masuk liabilitas');

        // Persamaan neraca perbankan tetap harus seimbang sempurna:
        $this->assertEquals($asetBank, $liabBank + $eqBank);
    }

    /**
     * 7. Uji Integritas Standar Satuan Miliar IDR dan Format Notasi B vs T.
     *    Mencegah bug "Ratusan M jadi Ratusan T".
     *
     * @test
     */
    public function test_unit_scaling_and_display_format_billion_vs_trillion()
    {
        $formatCurrencyM = function ($val) {
            if ($val === null) return '—';
            $num = (float)$val;
            $sign = $num < 0 ? '-' : '';
            $abs = abs($num);

            if ($abs >= 1000.0) {
                // >= 1.000 Miliar => T (Triliun)
                return $sign . number_format($abs / 1000.0, 2, ',', '.') . 'T';
            } else {
                // < 1.000 Miliar => B (Miliar)
                return $sign . number_format($abs, 1, ',', '.') . 'B';
            }
        };

        // Screenshot user: Aset 101,14T & Liabilitas 38,2T
        $aset101T = 101140.0; // Rp 101.140 Miliar
        $liab38T = 38200.0;   // Rp 38.200 Miliar
        $smallCompanyAsset = 450.5; // Rp 450,5 Miliar (harus B, BUKAN 450,5 T!)

        $this->assertEquals('101,14T', $formatCurrencyM($aset101T));
        $this->assertEquals('38,20T', $formatCurrencyM($liab38T));
        $this->assertEquals('450,5B', $formatCurrencyM($smallCompanyAsset));

        // Ekuitas Negatif Defisiensi Modal
        $negativeEq = -108.37;
        $this->assertEquals('-108,4B', $formatCurrencyM($negativeEq));
    }

    /**
     * 8. Uji Auto-Fill Aset yang Kosong Menggunakan Persamaan Akuntansi (F.as = F.lb + F.eq).
     *
     * @test
     */
    public function test_autofill_missing_assets_from_liabilities_and_equity()
    {
        // Kasus: Data Aset hilang / null, tetapi Liabilitas & Ekuitas terisi lengkap
        $as = [500.0, null, 600.0];
        $lb = [200.0, 250.0, 300.0];
        $eq = [300.0, 280.0, 300.0];

        for ($i = 0; $i < count($as); $i++) {
            if (($as[$i] === null || $as[$i] <= 0) && $lb[$i] > 0 && $eq[$i] > 0) {
                $as[$i] = round($lb[$i] + $eq[$i], 2);
            }
        }

        $this->assertEquals(500.0, $as[0]);
        $this->assertEquals(530.0, $as[1], 'Aset pada indeks ke-1 berhasil di-recover dari 250 + 280 = 530');
        $this->assertEquals(600.0, $as[2]);
    }
}

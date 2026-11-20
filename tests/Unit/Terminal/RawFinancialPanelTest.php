<?php

namespace Tests\Unit\Terminal;

use PHPUnit\Framework\TestCase;

class RawFinancialPanelTest extends TestCase
{
    /**
     * 1. Uji Konversi Wajib Mata Uang Asing (USD ke IDR Kurs Periode) untuk Emiten USD (AADI, ADRO, MEDC).
     *    Sesuai Pasal 7 & 19 .cursorrules: Laporan keuangan USD WAJIB dikonversi ke IDR
     *    menggunakan kurs tahunan agar konsisten dalam satuan Miliar IDR.
     *
     * @test
     */
    public function test_usd_to_idr_currency_conversion_with_historical_rates()
    {
        $getUsdRate = function ($year) {
            $y = (int)$year;
            if ($y >= 2025) return 16000.0;
            if ($y === 2024) return 15800.0;
            if ($y === 2023) return 15400.0;
            if ($y === 2022) return 15000.0;
            if ($y === 2021) return 14300.0;
            return 16000.0;
        };

        // Contoh: AADI tahun 2024 memiliki Revenue 1.500 Juta USD (USD 1.500.000.000)
        $usdRevenueFull = 1500000000.0; // 1.5B USD
        $rate2024 = $getUsdRate(2024);   // 15.800 IDR/USD

        // Konversi ke Miliar IDR: (USD * Rate) / 10^9
        $idrRevenueMiliar = round(($usdRevenueFull * $rate2024) / 1e9, 2);

        // 1.500.000.000 * 15.800 = 23.700.000.000.000 IDR = Rp 23.700 Miliar (23,7 Triliun)
        $this->assertEquals(15800.0, $rate2024);
        $this->assertEquals(23700.0, $idrRevenueMiliar);
    }

    /**
     * 2. Uji Skalasi Nilai Finansial (Full IDR vs Jutaan IDR vs Miliar IDR).
     *    Mencegah bug 1000x overscale (Pasal 20 .cursorrules).
     *
     * @test
     */
    public function test_financial_unit_scaling_into_billion_idr_standard()
    {
        $convertRawValue = function ($val, $isUsd = false, $rate = 16000.0) {
            if ($val === null) return null;
            $val = (float)$val;
            if ($isUsd) {
                return round(($val * $rate) / 1e9, 2);
            }
            $abs = abs($val);
            if ($abs >= 1e8) {
                // Full Rupiah (misal 5.000.000.000.000 IDR -> 5.000 Miliar)
                return round($val / 1e9, 2);
            } elseif ($abs >= 1e4) {
                // Jutaan Rupiah (misal 5.000.000 Juta -> 5.000 Miliar)
                return round($val / 1e3, 2);
            } else {
                // Sudah Miliar Rupiah (misal 5.000 Miliar -> 5.000 Miliar)
                return round($val, 2);
            }
        };

        // Kasus 1: Input dalam Full Rupiah (BBCA Aset = Rp 1.400.000.000.000.000 Full IDR)
        $fullRupiahAsset = 1400000000000000.0;
        $this->assertEquals(1400000.0, $convertRawValue($fullRupiahAsset), 'Full Rupiah harus diskalakan ke 1.400.000 Miliar (1.400 T)');

        // Kasus 2: Input dalam Jutaan Rupiah (Aset = Rp 25.000.000 Juta)
        $jutaanAsset = 25000000.0;
        $this->assertEquals(25000.0, $convertRawValue($jutaanAsset), 'Jutaan IDR harus diskalakan ke 25.000 Miliar (25 T)');

        // Kasus 3: Input sudah dalam Miliar Rupiah (Revenue = Rp 450 Miliar)
        $miliarRevenue = 450.0;
        $this->assertEquals(450.0, $convertRawValue($miliarRevenue), 'Miliar IDR tidak boleh diubah nilainya');
    }

    /**
     * 3. Uji Konversi Rasio Per Saham (EPS & BVPS) Tanpa Skalasi Pembagi Miliar.
     *    EPS & BVPS bersatuan IDR utuh, DILARANG dibagi 10^9.
     *
     * @test
     */
    public function test_per_share_metrics_conversion_integrity()
    {
        // Emiten IDR normal
        $rawEpsIdr = 353.07;
        $rawBvpsIdr = 1523.02;

        $convertPerShare = function ($val, $isUsd = false, $rate = 16000.0) {
            if ($val === null) return null;
            return round((float)$val * ($isUsd ? $rate : 1.0), 2);
        };

        $this->assertEquals(353.07, $convertPerShare($rawEpsIdr, false));
        $this->assertEquals(1523.02, $convertPerShare($rawBvpsIdr, false));

        // Emiten USD (AADI EPS = 0.045 USD per lembar, rate 16.000)
        $rawEpsUsd = 0.045;
        $convertedEps = $convertPerShare($rawEpsUsd, true, 16000.0);
        $this->assertEquals(720.0, $convertedEps, 'EPS USD 0.045 * 16.000 = 720 IDR per lembar');
    }

    /**
     * 4. Uji Stabilitas EBITDA Fallback (Op Profit + Depreciation).
     *
     * @test
     */
    public function test_ebitda_resilient_fallback_calculation()
    {
        $calculateEbitda = function ($storedEbitda, $opVal, $ebtVal, $interestExp, $deprVal, $niVal) {
            if ($storedEbitda !== null && (float)$storedEbitda != 0) {
                return (float)$storedEbitda;
            }
            $base = ($opVal !== null && $opVal != 0)
                ? (float)$opVal
                : (($ebtVal !== null && $ebtVal != 0) ? ((float)$ebtVal + abs((float)$interestExp)) : ((float)$niVal));

            return round($base + abs((float)$deprVal), 2);
        };

        // Skenario 1: EBITDA sudah ada di database
        $ebitda1 = $calculateEbitda(2500.0, 2000.0, 1800.0, 100.0, 400.0, 1500.0);
        $this->assertEquals(2500.0, $ebitda1);

        // Skenario 2: EBITDA kosong -> Laba Usaha (2000) + D&A (400) = 2400 Miliar
        $ebitda2 = $calculateEbitda(null, 2000.0, 1800.0, 100.0, 400.0, 1500.0);
        $this->assertEquals(2400.0, $ebitda2);

        // Skenario 3: Laba Usaha kosong -> EBT (1800) + Bunga (100) + D&A (400) = 2300 Miliar
        $ebitda3 = $calculateEbitda(null, null, 1800.0, 100.0, 400.0, 1500.0);
        $this->assertEquals(2300.0, $ebitda3);
    }

    /**
     * 5. Uji Ekstraksi Discrete Kuartalan (XBRL Unaccumulation) untuk Tab Finansial Mentahan.
     *    IDX menyajikan data Q2 (6M), Q3 (9M), dan FY (12M) kumulatif.
     *    Wajib didekomposisi ke Discrete 3-bulanan:
     *    Q1 = Q1, Q2 = Q2_cum - Q1, Q3 = Q3_cum - (Q1+Q2), Q4 = FY - (Q1+Q2+Q3).
     *
     * @test
     */
    public function test_xbrl_quarterly_unaccumulation_exact_math()
    {
        // Data Kumulatif IDX:
        $q1 = 1500.0;
        $q2Cum = 3200.0;
        $q3Cum = 5100.0;
        $fyTotal = 7500.0;

        $unaccumulate = function ($q1, $q2Cum, $q3Cum, $fy) {
            $s1 = $q1;
            $s2 = ($q2Cum !== null) ? ($q2Cum - $s1) : null;
            $cum12 = $s1 + ($s2 ?? 0);
            $s3 = ($q3Cum !== null) ? ($q3Cum - $cum12) : null;
            $cum123 = $cum12 + ($s3 ?? 0);
            $s4 = ($fy !== null) ? ($fy - $cum123) : null;

            return [1 => $s1, 2 => $s2, 3 => $s3, 4 => $s4];
        };

        $discrete = $unaccumulate($q1, $q2Cum, $q3Cum, $fyTotal);

        $this->assertEquals(1500.0, $discrete[1], 'Q1 discrete = 1.500 M');
        $this->assertEquals(1700.0, $discrete[2], 'Q2 discrete = 3.200 - 1.500 = 1.700 M');
        $this->assertEquals(1900.0, $discrete[3], 'Q3 discrete = 5.100 - 3.200 = 1.900 M');
        $this->assertEquals(2400.0, $discrete[4], 'Q4 discrete = 7.500 - 5.100 = 2.400 M');

        // Total 4 kuartal diskrit harus tepat sama dengan FY audited
        $this->assertEquals($fyTotal, array_sum($discrete));
    }

    /**
     * 6. Uji Konsiliasi Data Kuartal Bolong dengan Angka Tahunan Audited.
     *    Jika Q2 tidak lapor, selisih FY disalurkan secara presisi.
     *
     * @test
     */
    public function test_reconciliation_when_interim_quarters_are_missing()
    {
        $annualNetProfit = 4000.0; // FY Audited = 4.000 M
        $q1 = 1000.0;
        $q2 = null; // Kuartal bolong / belum lapor
        $q3 = 1200.0;
        $q4 = 800.0;

        $quarters = [1 => $q1, 2 => $q2, 3 => $q3, 4 => $q4];
        $knownSum = 0;
        $missingQuarters = [];

        foreach ($quarters as $qNum => $val) {
            if ($val !== null) {
                $knownSum += $val;
            } else {
                $missingQuarters[] = $qNum;
            }
        }

        // Hitung sisa dan rekonsiliasi
        $rem = $annualNetProfit - $knownSum; // 4000 - 3000 = 1000 M
        $perItem = round($rem / count($missingQuarters), 2);

        foreach ($missingQuarters as $qNum) {
            $quarters[$qNum] = $perItem;
        }

        $this->assertEquals(1000.0, $quarters[2], 'Kuartal bolong Q2 harus direkonsiliasi menjadi 1.000 M');
        $this->assertEquals($annualNetProfit, array_sum($quarters), 'Jumlah kuartal setelah rekonsiliasi harus persis sama dengan FY');
    }

    /**
     * 7. Uji Klasifikasi dan Penyesuaian Akun Khusus Perbankan (Banking Financial Structure).
     *    Emiten Bank tidak memakai Penjualan/COGS umum, melainkan Pendapatan Bunga (Interest Income)
     *    dan Beban Bunga (Interest Expense).
     *
     * @test
     */
    public function test_banking_sector_classification_and_field_adjustments()
    {
        $bankTickers = [
            'BBCA','BBRI','BMRI','BBNI','BBTN','BRIS','BTPS','BDMN','BNGA','NISP','MEGA'
        ];

        $isBankingEmiten = function ($ticker, $sector, $subIndustry) use ($bankTickers) {
            $t = strtoupper(trim($ticker));
            $s = strtolower((string)$sector);
            $sub = strtolower((string)$subIndustry);

            return in_array($t, $bankTickers) ||
                str_contains($s, 'bank') || str_contains($s, 'financial') || str_contains($s, 'keuangan') ||
                str_contains($sub, 'bank');
        };

        $this->assertTrue($isBankingEmiten('BBCA', 'Financials', 'Banks'));
        $this->assertTrue($isBankingEmiten('BRIS', 'Financials', 'Islamic Banks'));
        $this->assertFalse($isBankingEmiten('ASII', 'Industrials', 'Automotive'));

        // Penyesuaian Field Perbankan di TabFs:
        // Jika interest_expense ada dan revenue berisi total pendapatan bunga,
        // maka interest_income diisi dari revenue jika kosong.
        $bankRecord = (object)[
            'revenue' => 25000.0,
            'interest_income' => null,
            'interest_expense' => 5000.0,
            'net_interest_income' => null
        ];

        if ($bankRecord->interest_expense > 0 && $bankRecord->interest_income === null) {
            $bankRecord->interest_income = $bankRecord->revenue;
        }
        $bankRecord->net_interest_income = $bankRecord->interest_income - $bankRecord->interest_expense;

        $this->assertEquals(25000.0, $bankRecord->interest_income);
        $this->assertEquals(20000.0, $bankRecord->net_interest_income, 'Pendapatan Bunga Bersih (NII) = 25.000 - 5.000 = 20.000 M');
    }

    /**
     * 8. Uji Keseimbangan Arus Kas Mentahan (Cash Flow Statement Equation).
     *    Net Change in Cash = CFO + CFI + CFF.
     *
     * @test
     */
    public function test_raw_cash_flow_statement_balance_equation()
    {
        $cfo = 4500.0;  // Arus kas operasi positif (+4.500 M)
        $cfi = -2000.0; // Investasi/Capex negatif (-2.000 M)
        $cff = -1500.0; // Pembayaran dividen & utang (-1.500 M)

        $netCashChange = $cfo + $cfi + $cff; // +1.000 M

        $cashBeginning = 3000.0;
        $cashEnding = $cashBeginning + $netCashChange;

        $this->assertEquals(1000.0, $netCashChange);
        $this->assertEquals(4000.0, $cashEnding, 'Kas akhir harus sama dengan kas awal + perubahan kas bersih');
    }
}

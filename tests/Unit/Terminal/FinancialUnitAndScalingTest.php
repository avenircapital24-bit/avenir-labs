<?php

namespace Tests\Unit\Terminal;

use PHPUnit\Framework\TestCase;
use App\Services\FinancialScalingService;

class FinancialUnitAndScalingTest extends TestCase
{
    /**
     * 1. Uji Normalisasi Satuan Eksplisit ke Miliar IDR.
     *
     * @test
     */
    public function test_explicit_units_normalized_correctly_to_billion_idr()
    {
        // 50 Miliar Rupiah dinyatakan dalam berbagai unit:
        $fullRupiah = 50000000000.0; // 50 Miliar Full Rupiah
        $ribuRupiah = 50000000.0;    // 50.000.000 Ribu Rupiah
        $jutaRupiah = 50000.0;       // 50.000 Juta Rupiah
        $miliarRupiah = 50.0;        // 50 Miliar Rupiah
        $triliunRupiah = 0.05;       // 0.05 Triliun Rupiah

        $scaleFull = FinancialScalingService::determineScaleFactor('full', 'IDR', $fullRupiah);
        $scaleRibu = FinancialScalingService::determineScaleFactor('ribu', 'IDR', $ribuRupiah);
        $scaleJuta = FinancialScalingService::determineScaleFactor('juta', 'IDR', $jutaRupiah);
        $scaleMiliar = FinancialScalingService::determineScaleFactor('miliar', 'IDR', $miliarRupiah);
        $scaleTriliun = FinancialScalingService::determineScaleFactor('triliun', 'IDR', $triliunRupiah);

        $this->assertEquals(50.0, round($fullRupiah / $scaleFull, 2));
        $this->assertEquals(50.0, round($ribuRupiah / $scaleRibu, 2));
        $this->assertEquals(50.0, round($jutaRupiah / $scaleJuta, 2));
        $this->assertEquals(50.0, round($miliarRupiah / $scaleMiliar, 2));
        $this->assertEquals(50.0, round($triliunRupiah / $scaleTriliun, 2));
    }

    /**
     * 2. Uji Kasus Kritis Klien: "Harusnya puluhan/ratusan M jadi puluhan/ratusan T".
     * Mencegah data Full Rupiah Rp 50 M - 99 M salah masuk ke Ribuan (scale 1e6) yang membengkak 1000x.
     *
     * @test
     */
    public function test_mid_cap_full_idr_does_not_overshoot_to_trillions()
    {
        // Emiten dengan Aset Rp 75 Miliar Full Rupiah:
        $rawAssetsFull = 75000000000.0; // 75 Miliar (7.5e10)

        // Tanpa unit eksplisit (unit null / empty)
        $scale = FinancialScalingService::determineScaleFactor(null, 'IDR', $rawAssetsFull, 75.0);

        // Skala yang benar WAJIB 1e9 (Full IDR), BUKAN 1e6 (Ribuan)!
        $this->assertEquals(1e9, $scale, 'Batas heuristik gagal mendeteksi Full Rupiah Rp 75 Miliar');

        $resultBillion = round($rawAssetsFull / $scale, 2);
        $this->assertEquals(75.0, $resultBillion, 'Nilai seharusnya 75 Miliar (75 B), bukan 75.000 Miliar (75 T)');
        $this->assertNotEquals(75000.0, $resultBillion, 'Bug 1000x terdeteksi: 75 Miliar meledak menjadi 75 Triliun!');
    }

    /**
     * 3. Uji Kasus Klien: "Revenue satuannya bukan T mas, tapi B".
     * Formatting display wajib menghasilkan 'B' jika < 1000 Miliar dan 'T' jika >= 1000 Miliar.
     *
     * @test
     */
    public function test_revenue_formatting_produces_b_instead_of_t_for_billion_values()
    {
        $revBillion = 450.0; // Rp 450 Miliar
        $revDisplay = FinancialScalingService::formatDisplay($revBillion);

        // Harus berakhiran 'B' (Billion / Miliar), DILARANG 'T' (Triliun)
        $this->assertStringContainsString('B', $revDisplay);
        $this->assertStringNotContainsString('T', $revDisplay);
        $this->assertEquals('450,00 B', $revDisplay);

        // Kasus Konglomerasi > 1.000 Miliar (misal BBCA / ASII 2.500 Miliar = 2,5 Triliun)
        $revTriliun = 2500.0;
        $revTriliunDisplay = FinancialScalingService::formatDisplay($revTriliun);
        $this->assertStringContainsString('T', $revTriliunDisplay);
        $this->assertEquals('2,50 T', $revTriliunDisplay);
    }

    /**
     * 4. Uji Penanganan Unit Ambigu 'm' / 'M'.
     * Jika angka bernilai puluhan/ratusan (skala wajar emiten), 'm' diakui sebagai Miliar (1.0).
     *
     * @test
     */
    public function test_ambiguous_unit_m_handled_appropriately()
    {
        $reportedVal = 350.0; // 350 (dimaksudkan 350 Miliar oleh pengguna)
        $expectedEquity = 400.0; // Ekspektasi kapitalisasi/ekuitas 400 Miliar

        $scale = FinancialScalingService::determineScaleFactor('m', 'IDR', $reportedVal, $expectedEquity);

        $this->assertEquals(1.0, $scale, "Unit 'm' harus di-resolve sebagai Miliar (1.0) untuk nominal 350");
        $result = $reportedVal / $scale;
        $this->assertEquals(350.0, $result);
    }

    /**
     * 5. Uji Konversi Mata Uang USD ke IDR Miliar (AADI, ADRO, MEDC).
     *
     * @test
     */
    public function test_usd_emiten_converted_to_idr_billion_with_exchange_rate()
    {
        $record = (object)[
            'currency' => 'USD',
            'unit' => null,
            'year' => 2025,
            'revenue' => 1250000000.0, // $1.25 Miliar Full USD
            'total_assets' => 3500000000.0, // $3.5 Miliar Full USD
            'net_profit' => 300000000.0, // $300 Juta Full USD
        ];

        $getUsdRate = fn($year) => 16000.0; // Rp 16.000 / USD
        $converted = FinancialScalingService::convertRecord($record, $getUsdRate);

        // Perhitungan: (1.25e9 * 16.000) / 1e9 = 20.000 Miliar IDR = 20 T IDR
        $this->assertEquals(20000.0, $converted->revenue);
        $this->assertEquals(56000.0, $converted->total_assets);
        $this->assertEquals(4800.0, $converted->net_profit);
        $this->assertEquals('IDR', $converted->currency);
        $this->assertEquals('billion', $converted->unit);
    }

    /**
     * 6. Uji Guardrail Auto-Correction jika Terjadi Overscale 1000x pada Emiten Kecil.
     *
     * @test
     */
    public function test_auto_correction_guardrail_prevents_1000x_inflation_for_small_caps()
    {
        // Emiten dengan Market Cap 500 Miliar IDR
        // Tetapi data mentah total_assets terbagi salah sehingga mencapai 85.000 Miliar (85 Triliun)
        $record = (object)[
            'currency' => 'IDR',
            'unit' => 'ribu', // tertulis ribu
            'total_assets' => 85000000000.0, // padahal angkanya adalah Full Rupiah 85 Miliar!
            'revenue' => 50000000000.0,
        ];

        // Jika salah masuk: 85e9 / 1e6 = 85.000 Miliar (85 T).
        // Dengan guardrail target equity 500 Miliar, nilai dikoreksi 1000x menjadi 85.0 Miliar!
        $converted = FinancialScalingService::convertRecord($record, null, 500.0);

        $this->assertEquals(85.0, $converted->total_assets, 'Guardrail gagal mengoreksi anomali 1000x pada emiten kecil');
    }

    /**
     * 7. Uji Auditor Sanity: Deteksi Anomali Skala 1000x.
     *
     * @test
     */
    public function test_audit_sanity_flags_1000x_distortions()
    {
        // Emiten small-cap "XYZ" memiliki Market Cap 300 Miliar, tapi Aset tercatat 150.000 Miliar (150 Triliun)
        $issues = FinancialScalingService::auditSanity('XYZ', 300.0, 150000.0, 200.0);

        $this->assertNotEmpty($issues);
        $this->assertEquals('SCALE_OVERSHOOT_1000X', $issues[0]['code']);
        $this->assertStringContainsString('Anomali skala 1000x', $issues[0]['message']);

        // Bank Central Asia (BBCA) dengan Aset 1.400.000 Miliar (1.400 Triliun) adalah wajar (tidak boleh di-flag)
        $bbcaIssues = FinancialScalingService::auditSanity('BBCA', 1200000.0, 1400000.0, 100000.0);
        $this->assertEmpty($bbcaIssues, 'BBCA tidak boleh memicu false alarm 1000x');
    }

    /**
     * 8. Uji PSAK 10 / IAS 21 Discrete USD-First:
     * Kuartal diskrit (Q2 = 6M - Q1, Q3 = 9M - 6M) wajib dihitung dalam USD mentah terlebih dahulu,
     * baru dikalikan kurs rata-rata (rate_avg) kuartal masing-masing.
     * Mencegah lonjakan palsu akibat selisih kurs antar kuartal (misal AADI Q3 2026: 25,22 T vs 30,09 T).
     *
     * @test
     */
    public function test_discrete_usd_first_prevents_fx_distortion_across_cumulative_quarters()
    {
        // Simulasi kumulatif USD (Full USD): Q1 = $1.0B, 6M = $2.6B (Q2 diskrit = $1.6B), 9M = $4.1B (Q3 diskrit = $1.5B)
        $qByYearRaw = [
            2026 => [
                1 => (object)[
                    'currency' => 'USD', 'unit' => null, 'year' => 2026, 'quarter' => 'Q1',
                    'revenue' => 1000000000.0, 'gross_profit' => 300000000.0, 'net_profit' => 180000000.0,
                    'total_assets' => 5000000000.0,
                ],
                2 => (object)[
                    'currency' => 'USD', 'unit' => null, 'year' => 2026, 'quarter' => 'Q2',
                    'revenue' => 2600000000.0, 'gross_profit' => 850000000.0, 'net_profit' => 560000000.0,
                    'total_assets' => 5200000000.0,
                ],
                3 => (object)[
                    'currency' => 'USD', 'unit' => null, 'year' => 2026, 'quarter' => 'Q3',
                    'revenue' => 4100000000.0, 'gross_profit' => 1300000000.0, 'net_profit' => 810000000.0,
                    'total_assets' => 5400000000.0,
                ],
            ],
        ];

        $rateResolver = function (int $year, int $q) {
            return match ($q) {
                1 => ['avg' => 16000.0, 'closing' => 16100.0],
                2 => ['avg' => 16300.0, 'closing' => 16400.0],
                3 => ['avg' => 16800.0, 'closing' => 17500.0], // Lonjakan kurs di Q3 tidak boleh mendistorsi akumulasi 6M!
                default => ['avg' => 16500.0, 'closing' => 16600.0],
            };
        };

        $standalone = FinancialScalingService::buildDiscreteUsdStandaloneMap(
            $qByYearRaw,
            [],
            ['revenue', 'gross_profit', 'net_profit'],
            null,
            $rateResolver
        );

        // Q3 diskrit dalam USD = 4.1B - 2.6B = $1.5B -> dikali rate_avg Q3 (16.800) = 25.200 Miliar IDR (25,20 T)
        $this->assertEquals(25200.0, $standalone[2026][3]['revenue']);
        // Jika salah (konversi kumulatif pakai closing rate dulu baru diselisihkan: 4.1*17500 - 2.6*16400 = 29.110 Miliar IDR)
        $this->assertNotEquals(29110.0, $standalone[2026][3]['revenue']);

        // Q2 diskrit dalam USD = 2.6B - 1.0B = $1.6B -> dikali rate_avg Q2 (16.300) = 26.080 Miliar IDR
        $this->assertEquals(26080.0, $standalone[2026][2]['revenue']);
        // Q1 diskrit dalam USD = $1.0B -> dikali rate_avg Q1 (16.000) = 16.000 Miliar IDR
        $this->assertEquals(16000.0, $standalone[2026][1]['revenue']);
        // Net Profit Q3 diskrit = (0.81B - 0.56B) * 16.800 = 4.200 Miliar IDR
        $this->assertEquals(4200.0, $standalone[2026][3]['net_profit']);
    }

    /**
     * 9. Uji Fallback Legacy Record IDR Basis 16.000 pada Emiten Pelapor USD.
     *
     * @test
     */
    public function test_discrete_usd_first_handles_legacy_16k_idr_records_mixed_with_usd()
    {
        $qByYearRaw = [
            2025 => [
                // Record Q1 legacy tersimpan sebagai IDR (sudah dikali 16.000: $1B = 16.000 Miliar Full IDR)
                1 => (object)[
                    'currency' => 'IDR', 'unit' => 'full', 'year' => 2025, 'quarter' => 'Q1',
                    'revenue' => 16000000000000.0, 'total_assets' => 80000000000000.0,
                ],
                // Record Q2 baru tersimpan mentah sebagai USD ($2.2B)
                2 => (object)[
                    'currency' => 'USD', 'unit' => null, 'year' => 2025, 'quarter' => 'Q2',
                    'revenue' => 2200000000.0, 'total_assets' => 5100000000.0,
                ],
            ],
        ];

        $rateResolver = fn(int $y, int $q) => ['avg' => $q === 2 ? 16500.0 : 16000.0, 'closing' => 16500.0];

        $standalone = FinancialScalingService::buildDiscreteUsdStandaloneMap(
            $qByYearRaw,
            [],
            ['revenue'],
            null,
            $rateResolver
        );

        // Q2 diskrit USD = 2.2B - 1.0B = $1.2B * 16.500 = 19.800 Miliar IDR
        $this->assertEquals(19800.0, $standalone[2025][2]['revenue']);
    }
}

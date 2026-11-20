<?php

namespace Tests\Unit\Terminal;

use PHPUnit\Framework\TestCase;

class TopVolumeDaysPanelTest extends TestCase
{
    /**
     * Helper menghasilkan data deret harian dengan volume dan harga realistis.
     */
    private function sampleDailyHistory(): array
    {
        return [
            ['date' => '2026-05-19', 'open' => 8000.0, 'high' => 8300.0, 'low' => 7700.0, 'close' => 7875.0, 'prev_close' => 8050.0, 'vol' => 59_000_000.0],
            ['date' => '2026-01-23', 'open' => 8100.0, 'high' => 8500.0, 'low' => 7980.0, 'close' => 8450.0, 'prev_close' => 7975.0, 'vol' => 60_000_000.0],
            ['date' => '2025-10-09', 'open' => 8200.0, 'high' => 8350.0, 'low' => 7425.0, 'close' => 7650.0, 'prev_close' => 8325.0, 'vol' => 65_000_000.0],
            ['date' => '2025-08-26', 'open' => 6900.0, 'high' => 7350.0, 'low' => 6900.0, 'close' => 7275.0, 'prev_close' => 6825.0, 'vol' => 66_000_000.0],
            ['date' => '2025-06-20', 'open' => 7100.0, 'high' => 7200.0, 'low' => 6950.0, 'close' => 7075.0, 'prev_close' => 7075.0, 'vol' => 67_000_000.0],
            ['date' => '2025-02-20', 'open' => 8000.0, 'high' => 8150.0, 'low' => 7650.0, 'close' => 7650.0, 'prev_close' => 8075.0, 'vol' => 67_500_000.0],
            ['date' => '2024-12-12', 'open' => 9500.0, 'high' => 9750.0, 'low' => 9000.0, 'close' => 9200.0, 'prev_close' => 9600.0, 'vol' => 72_000_000.0],
            ['date' => '2024-12-11', 'open' => 10100.0, 'high' => 10300.0, 'low' => 9425.0, 'close' => 9600.0, 'prev_close' => 10275.0, 'vol' => 100_000_000.0],
            ['date' => '2024-09-15', 'open' => 6500.0, 'high' => 6700.0, 'low' => 6450.0, 'close' => 6650.0, 'prev_close' => 6500.0, 'vol' => 58_000_000.0],
            ['date' => '2024-07-10', 'open' => 6200.0, 'high' => 6400.0, 'low' => 6150.0, 'close' => 6300.0, 'prev_close' => 6200.0, 'vol' => 57_000_000.0],
            // Sesi volume biasa yang tidak boleh masuk top 10
            ['date' => '2024-05-08', 'open' => 6000.0, 'high' => 6100.0, 'low' => 5950.0, 'close' => 6050.0, 'prev_close' => 6000.0, 'vol' => 10_000_000.0],
            ['date' => '2024-03-02', 'open' => 5800.0, 'high' => 5900.0, 'low' => 5750.0, 'close' => 5850.0, 'prev_close' => 5800.0, 'vol' => 8_000_000.0],
        ];
    }

    /**
     * 1. Uji Penyaringan Tepat 10 Volume Tertinggi dari Seluruh Deret Historis.
     *
     * @test
     */
    public function test_top_ten_highest_volume_selection_from_full_series()
    {
        $history = $this->sampleDailyHistory();
        $this->assertGreaterThan(10, count($history), "Deret data harus memiliki lebih dari 10 hari perdagangan");

        // Langkah 1: Urutkan berdasarkan volume terbesar (Descending)
        $byVol = $history;
        usort($byVol, fn($a, $b) => $b['vol'] <=> $a['vol']);

        // Ambil 10 teratas
        $top10 = array_slice($byVol, 0, 10);
        $this->assertCount(10, $top10);

        // Volume terkecil di Top 10 (ke-10) harus 57.000.000
        $this->assertEquals(57_000_000.0, $top10[9]['vol']);

        // Volume terbesar (ke-1) harus 100.000.000
        $this->assertEquals(100_000_000.0, $top10[0]['vol']);

        // Volume reguler (10.000.000 dan 8.000.000) DILARANG masuk Top 10
        $volValues = array_column($top10, 'vol');
        $this->assertNotContains(10_000_000.0, $volValues);
        $this->assertNotContains(8_000_000.0, $volValues);
    }

    /**
     * 2. Uji Urutan Tampilan Kronologis Terbalik (Date Descending) pada Tabel.
     *
     * @test
     */
    public function test_chronological_descending_sort_order()
    {
        $history = $this->sampleDailyHistory();

        // Engine Avenir Terminal:
        // 1. Ambil 10 bar dengan volume tertinggi
        // 2. Sort berdasarkan tanggal descending agar investor melihat kejadian terbaru di atas
        usort($history, fn($a, $b) => $b['vol'] <=> $a['vol']);
        $top10 = array_slice($history, 0, 10);

        usort($top10, fn($a, $b) => strcmp($b['date'], $a['date']));

        // Baris teratas wajib merupakan tanggal paling mutakhir (2026-05-19)
        $this->assertEquals('2026-05-19', $top10[0]['date']);

        // Baris terbawah wajib merupakan tanggal paling lampau di Top 10 (2024-07-10)
        $this->assertEquals('2024-07-10', $top10[9]['date']);

        // Verifikasi urutan tanggal selalu mengecil (monoton turun)
        for ($i = 1; $i < count($top10); $i++) {
            $this->assertGreaterThanOrEqual(
                strtotime($top10[$i]['date']),
                strtotime($top10[$i - 1]['date']),
                "Tanggal baris ke-{$i} harus lebih lampau atau sama dengan baris sebelumnya"
            );
        }
    }

    /**
     * 3. Uji Deduplikasi Tanggal (Pencegahan Tanggal Ganda Akibat Duplikasi Import EOD).
     *
     * @test
     */
    public function test_deduplication_of_dates_in_top_volume_days()
    {
        // Simulasi anomali data di mana tanggal 2026-05-19 muncul ganda akibat duplikasi record EOD
        $rawRecords = [
            ['date' => '2026-05-19', 'vol' => 59_000_000.0, 'close' => 7875.0],
            ['date' => '2026-05-19', 'vol' => 67_000_000.0, 'close' => 8200.0], // Duplikat tanggal!
            ['date' => '2026-01-23', 'vol' => 60_000_000.0, 'close' => 8450.0],
            ['date' => '2025-10-09', 'vol' => 65_000_000.0, 'close' => 7650.0],
        ];

        // Pipeline Sanitasi & Deduplikasi Terminal:
        // Setiap tanggal bursa hanya boleh memiliki 1 record unik (ambil volume/record terbaru atau agregat)
        $uniqueByDate = [];
        foreach ($rawRecords as $rec) {
            $d = $rec['date'];
            if (!isset($uniqueByDate[$d]) || $rec['vol'] > $uniqueByDate[$d]['vol']) {
                $uniqueByDate[$d] = $rec; // Simpan record paling mutakhir / valid
            }
        }

        $deduped = array_values($uniqueByDate);

        // Setelah deduplikasi, tanggal 2026-05-19 HANYA BOLEH MUNCUL 1 KALI
        $dates = array_column($deduped, 'date');
        $this->assertCount(3, $dates);
        $this->assertCount(count(array_unique($dates)), $dates, "Tabel Top Volume DILARANG menampilkan tanggal duplikat");
    }

    /**
     * 4. Uji Kalkulasi Metrik Kolom Tabel: Volume (Jt), Turnover (M), Return (%), Rentang (%).
     *
     * @test
     */
    public function test_table_metrics_calculation_volume_turnover_return_range()
    {
        // Contoh baris: Date 2026-01-23
        $close = 8450.0;
        $prevClose = 7975.0;
        $high = 8500.0;
        $low = 7980.0;
        $vol = 60_000_000.0;

        // 1. Volume (Juta Lembar) -> 60
        $volJt = round($vol / 1e6, 0);
        $this->assertEquals(60.0, $volJt);

        // 2. Turnover (Miliar IDR): (8450 * 60M) / 1e9 = 507.00 Miliar -> round ke integer 507 atau desimal
        $turnoverM = round(($close * $vol) / 1e9, 0);
        $this->assertEquals(507.0, $turnoverM);

        // 3. Return Harian (%): (8450 / 7975 - 1) * 100 = +5.956% -> +5.96%
        $returnPct = round((($close / $prevClose) - 1.0) * 100.0, 2);
        $this->assertEquals(5.96, $returnPct);

        // 4. Rentang Intraday (%): (8500 - 7980) / 8450 * 100 = 520 / 8450 * 100 = 6.1538% -> 6.15%
        $rangePct = round((($high - $low) / $close) * 100.0, 2);
        $this->assertEquals(6.15, $rangePct);
    }

    /**
     * 5. Uji Klasifikasi Indikasi Hari: Akumulasi Besar, Distribusi Besar, atau Absorpsi.
     *
     * @test
     */
    public function test_market_signal_classification_accumulation_vs_distribution()
    {
        $classifyDay = function (float $returnPct, float $rangePct): string {
            if ($returnPct >= 3.0) {
                return 'AKUMULASI MASIF / BREAKOUT';
            } elseif ($returnPct <= -3.0) {
                return 'DISTRIBUSI BESAR / PANIK';
            } elseif (abs($returnPct) < 1.0 && $rangePct >= 3.0) {
                return 'ABSORPSI / PINDAH TANGAN';
            }
            return 'NETRAL / NORMAL';
        };

        // Kenaikan +5.96% dengan volume raksasa -> Akumulasi Masif
        $this->assertEquals('AKUMULASI MASIF / BREAKOUT', $classifyDay(5.96, 6.15));

        // Penurunan -8.11% dengan volume raksasa -> Distribusi Besar
        $this->assertEquals('DISTRIBUSI BESAR / PANIK', $classifyDay(-8.11, 12.09));

        // Return 0.00% tapi rentang 3.53% dan volume raksasa -> Absorpsi / Pindah Tangan
        $this->assertEquals('ABSORPSI / PINDAH TANGAN', $classifyDay(0.00, 3.53));
    }

    /**
     * 6. Uji Proteksi Emiten Baru IPO (Historis Kurang dari 10 Hari).
     *
     * @test
     */
    public function test_insufficient_history_fewer_than_ten_days_guard()
    {
        // Emiten baru IPO baru tercatat 4 hari bursa
        $shortHistory = [
            ['date' => '2026-05-04', 'vol' => 5_000_000.0],
            ['date' => '2026-05-03', 'vol' => 8_000_000.0],
            ['date' => '2026-05-02', 'vol' => 12_000_000.0],
            ['date' => '2026-05-01', 'vol' => 25_000_000.0],
        ];

        $getTopVol = function (array $hist): array {
            usort($hist, fn($a, $b) => $b['vol'] <=> $a['vol']);
            // Mengambil min(count, 10) tanpa error array index out of bounds
            return array_slice($hist, 0, min(10, count($hist)));
        };

        $result = $getTopVol($shortHistory);
        $this->assertCount(4, $result, "Emiten dengan < 10 hari riwayat harus menampilkan seluruh hari yang ada tanpa error");
        $this->assertEquals(25_000_000.0, $result[0]['vol']);
    }
}

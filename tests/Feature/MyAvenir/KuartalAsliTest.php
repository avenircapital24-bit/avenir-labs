<?php

namespace Tests\Feature\MyAvenir;

use App\Services\MyAvenir\DataAvenir;
use App\Services\MyAvenir\KuartalAsli;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Admin\Cms\CmsTestCase;

/** Satuan simpan emiten_financials berganti dari laporan ke laporan walau labelnya selalu 'full'. Angka ANTM, RALS, ESTI, KRAS, dan AADI dari Live, 30 Des 2026. */
class KuartalAsliTest extends CmsTestCase
{
    private const KURS = [2025 => [16637, 16230, 16676, 16716], 2026 => [16965, 17903, 17891, 17900]];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (self::KURS as $tahun => $isi) {
            foreach ($isi as $i => $kurs) {
                DB::table('exchange_rates')->updateOrInsert(['currency' => 'USD', 'target_currency' => 'IDR', 'year' => $tahun, 'quarter' => $i + 1], ['rate' => $kurs, 'rate_closing' => $kurs, 'rate_avg' => $kurs, 'period_date' => "$tahun-01-01"]);
            }
        }
    }

    /**
     * @param  list<array>  $baris  tahun, kuartal, mata uang, pendapatan, laba bersih, aset, liabilitas, ekuitas, laba per saham
     * @return array<string, array{?float, ?float}> pendapatan dan laba bersih per kuartal, dari yang terbaru
     */
    private function kuartal(string $kode, float $harga, float $saham, array $baris): array
    {
        DB::table('master_stocks')->insert(['code' => $kode, 'name' => "PT $kode"]);
        DB::table('stock_prices')->insert(['kode' => $kode, 'date' => '2026-12-29', 'close' => $harga, 'volume' => 1e6, 'listed_shares' => $saham, 'source' => 'ringkasan_saham']);
        foreach ($baris as $b) {
            DB::table('emiten_financials')->insert(array_combine(['year', 'quarter', 'currency', 'revenue', 'net_profit', 'total_assets', 'total_liabilities', 'total_equity', 'eps'], array_pad($b, 9, null))
                + ['kode' => $kode, 'period' => "$b[0] $b[1]", 'period_type' => 'Quarterly', 'unit' => 'full', 'data_source' => 'excel']);
        }

        return collect(app(KuartalAsli::class)->untuk($kode))->mapWithKeys(fn ($r) => [$r->quarter[1].'Q'.substr((string) $r->year, 2) => [$r->revenue, $r->net_profit]])->all();
    }

    /** Pendapatan Rp40 B dengan laba Rp2 B, lalu rugi: dulu tampil sejuta kali lipat */
    public function test_kuartal_kecil_dan_rugi_dalam_rupiah_penuh(): void
    {
        $neraca = [80e9, 30e9, 50e9];
        $x = $this->kuartal('KECL', 100, 1e9, [[2025, 'Q3', 'IDR', 15e9, 9.5e9, ...$neraca, 9.5], [2025, 'Q4', 'IDR', 22e9, 14e9, ...$neraca, 14], [2026, 'Q1', 'IDR', 6e9, -4e9, ...$neraca, -4], [2026, 'Q2', 'IDR', 6.4e9, -4.25e9, ...$neraca, -4.25], [2026, 'Q3', 'IDR', 9e9, 1e9, ...$neraca, 1]]);
        $this->assertEquals(['3Q26' => [2.6, 5.25], '2Q26' => [0.4, -0.25], '1Q26' => [6, -4], '4Q25' => [7, 4.5], '3Q25' => [null, null]], $x);
        $f = app(DataAvenir::class)->fundamental('KECL');
        $this->assertSame(['Rp B', null, -0.25], [$f['satuan'], $f['catatan'], $f['kuartal'][2]['laba_bersih']]);
    }

    /** Tanpa total aset xlsx, laba per saham, atau nilai buku yang wajar, satuannya cuma tebakan, jadi angkanya kosong */
    public function test_tanpa_bukti_satuan_dikosongkan(): void
    {
        $this->assertEquals([null, null], $this->kuartal('KOSO', 500, 1e9, [[2026, 'Q1', 'IDR', 5e8, -2e7]])['1Q26']);
        $this->assertStringContainsString('satuannya belum pasti', app(DataAvenir::class)->fundamental('KOSO')['kosong']);
        // Neracanya ada, tapi harga dibagi nilai bukunya 0,005 dan laba per sahamnya nol
        $this->assertEquals([null, null], $this->kuartal('AMBI', 50, 1e9, [[2026, 'Q1', 'IDR', 5e12, 2e11, 15e12, 5e12, 10e12, 0]])['1Q26']);
        // Nilai buku yang wajar sudah cukup
        $this->assertEquals([5, 0.2], $this->kuartal('BUKU', 50, 1e9, [[2026, 'Q1', 'IDR', 5e9, 2e8, 80e9, 30e9, 50e9]])['1Q26']);
        // Satu laporan tanpa neraca ikut pasti kalau pendapatannya sebanding, dan kosong kalau tidak
        $x = $this->kuartal('SEBA', 100, 1e9, [[2025, 'Q1', 'IDR', 6e9, 1e9, 80e9, 30e9, 50e9, 1], [2026, 'Q1', 'IDR', 7e9, 1e9], [2024, 'Q1', 'IDR', 7e6, 1e6]]);
        $this->assertEquals(['1Q26' => [7, 1], '1Q25' => [6, 1], '1Q24' => [null, null]], $x);
        $this->assertSame('1Q24 dikosongkan karena satuannya belum pasti.', app(DataAvenir::class)->fundamental('SEBA')['catatan']);
        // Laba dibagi laba per saham seperseribu jumlah sahamnya: isinya ribuan
        $this->assertEquals([5000, 200], $this->kuartal('RIBU', 5000, 1e9, [[2026, 'Q1', 'IDR', 5e9, 2e8, null, null, null, 200]])['1Q26']);
        $this->assertNull(app(DataAvenir::class)->fundamental('RIBU')['catatan']);
    }

    public function test_satuan_yang_berganti_dikenali_per_laporan(): void
    {
        // Jutaan, lalu rupiah penuh. 4Q24 berisi satu kuartal, bukan setahun, jadi tidak diselisihkan
        $antm = $this->kuartal('ANTM', 3300, 24.03e9, [
            [2023, 'Q1', 'IDR', 11593348, 1663121, 34933681, 9601587, 25332094, 69.21], [2023, 'Q2', 'IDR', 21661112, 1889757, 36, 12692580, 23676086, 9.43], [2023, 'Q3', 'IDR', 30898980, 2848590, 35500169, 10883398, 24616771, 39.9],
            [2024, 'Q3', 'IDR', 43201125, 2229760, 40983173, 10603677, 30379496, 24.33], [2024, 'Q4', 'IDR', 25991315e6, 1445948e6, 44522645e6, 12323139e6, 32199506e6, 67.52],
        ]);
        $this->assertEquals([[null, null], [null, null], [9237.87, 958.83], [10067.76, 226.64], [11593.35, 1663.12]], array_values($antm));
        // Di 1Q24 cuma pendapatannya yang rupiah penuh
        $rals = $this->kuartal('RALS', 400, 7.096e9, [[2023, 'Q3', 'IDR', 2140173, 254701, 4694238, 1153652, 3540586], [2024, 'Q1', 'IDR', 873867e6, 106817, 5220900, 1556352, 3664548], [2024, 'Q2', 'IDR', 1666024, 247863, 4606760, 1104468, 3502292]]);
        $this->assertEquals([[792.16, 141.05], [873.87, 106.82]], array_slice(array_values($rals), 0, 2));
        // Kebesaran seribu kali, lalu rupiah penuh
        $esti = $this->kuartal('ESTI', 200, 2e9, [[2025, 'Q4', 'IDR', 434914368e6, 18181584e6, 763651312e6, 481631392e6, 282019920e6], [2026, 'Q1', 'IDR', 100947324056, 2689371988, 677671691753, 497051335467, 180620356286], [2026, 'Q3', 'IDR', 374880779546, 1641023233, 686338249429, 510796659338, 175541590091, 0.81]]);
        $this->assertEquals([100.95, 2.69], $esti['1Q26']);
    }

    public function test_emiten_dolar_memakai_kurs_cms(): void
    {
        [$q1, $q2, $q3] = self::KURS[2026];
        // Kurs 4Q26 sudah terisi sebelum kuartalnya selesai. Laporan sampai 3Q26 tidak boleh ikut memakainya.
        DB::table('exchange_rates')->where('year', 2026)->where('quarter', 4)->update(['rate' => 99999, 'rate_closing' => 99999, 'rate_avg' => 99999]);
        $tiga = $this->kuartal('EDOL', 7000, 7.787e9, [[2026, 'Q2', 'USD', 2000e6, 400e6, 6000e6, 2000e6, 4000e6, 0.05], [2026, 'Q3', 'USD', 3000e6, 600e6, 6000e6, 2000e6, 4000e6, 0.077]]);
        $this->assertEqualsWithDelta((3000 * ($q1 + $q2 + $q3) / 3 - 2000 * ($q1 + $q2) / 2) / 1e3, $tiga['3Q26'][0], 0.01);
        $this->assertEqualsWithDelta(4000 * $q3 / 1e3, app(KuartalAsli::class)->untuk('EDOL')[0]->ekuitas, 0.01);
        $aadi = $this->kuartal('AADI', 7000, 7.787e9, [[2026, 'Q1', 'USD', 1044192000, 153768000, 5780540000, 1999310000, 3781230000, 0.02], [2026, 'Q2', 'USD', 2546596000, 524432000, 6321478000, 2387199000, 3934279000, 0.06]]);
        $this->assertEqualsWithDelta([1044.192 * $q1 / 1e3, 153.768 * $q1 / 1e3], $aadi['1Q26'], 0.01);
        $this->assertEqualsWithDelta([(2546.596 * ($q1 + $q2) / 2 - 1044.192 * $q1) / 1e3, (524.432 * ($q1 + $q2) / 2 - 153.768 * $q1) / 1e3], $aadi['2Q26'], 0.01);

        // Kecil dan rugi
        $kecil = $this->kuartal('KDOL', 50, 1e9, [[2026, 'Q1', 'USD', 400000, -150000, 9e6, 3e6, 6e6], [2026, 'Q2', 'USD', 900000, -100000, 9e6, 3e6, 6e6]]);
        $this->assertEqualsWithDelta([[(0.9 * ($q1 + $q2) / 2 - 0.4 * $q1) / 1e3, (-0.1 * ($q1 + $q2) / 2 + 0.15 * $q1) / 1e3], [0.4 * $q1 / 1e3, -0.15 * $q1 / 1e3]], array_values($kecil), 0.01);

        // Ribuan dolar berlabel dolar: laba per saham dan nilai bukunya sama-sama bilang seribu kali kekecilan. Kalau cuma satu yang bilang, dikosongkan
        $ribuan = [[2026, 'Q1', 'USD', 4000000, 500000, 9000000, 3000000, 6000000, 0.1]];
        $this->assertEqualsWithDelta([4000 * $q1 / 1e3, 500 * $q1 / 1e3], $this->kuartal('RDOL', 15000, 5e9, $ribuan)['1Q26'], 0.01);
        $this->assertEquals([null, null], $this->kuartal('SDOL', 5, 5e9, $ribuan)['1Q26']);
        $this->assertEquals([null, null], $this->kuartal('TDOL', 1, 5e9, [[...array_slice($ribuan[0], 0, 8), 0]])['1Q26']);

        // KRAS 3Q26 ribuan dolar tapi tertulis IDR, dan kuartal lamanya sudah dirupiahkan dengan kurs bulat 16.000
        $kras = $this->kuartal('KRAS', 310, 19.35e9, [[2026, 'Q1', 'IDR', 4197808e6, 73024e6, 46566096e6, 34635312e6, 11930784e6], [2026, 'Q2', 'IDR', 9963792e6, 174992e6, 44946880e6, 33237744e6, 11709136e6], [2026, 'Q3', 'IDR', 919777, 83117, 2832878, 2021684, 811194, 0]]);
        $this->assertEqualsWithDelta((919.777 * ($q1 + $q2 + $q3) / 3 - 9963792 / 16000 * ($q1 + $q2) / 2) / 1e3, $kras['3Q26'][0], 0.5);
        $this->assertSame(['Rp B', null], [($f = app(DataAvenir::class)->fundamental('KRAS'))['satuan'], $f['catatan']]);
    }
}

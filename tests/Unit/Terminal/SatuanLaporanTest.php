<?php

namespace Tests\Unit\Terminal;

use App\Services\FinancialScalingService;
use PHPUnit\Framework\TestCase;

/**
 * Label 'full' di database tidak selalu benar. Angkanya dari database Live, laporan kuartalan terbaru per 29 Des 2026:
 * kode => [aset, ekuitas, laba induk, laba per saham, harga, jumlah saham, kuartal].
 */
class SatuanLaporanTest extends TestCase
{
    /** Rupiah penuh, tapi dulu dianggap ribuan karena kapitalisasinya lebih dari sepuluh kali aset. */
    private const PENUH = [
        'BIKE' => [134987692837, 8976949168, -75709981085, -58.51, 3990, 1293916404, 'Q3'],
        'CLAY' => [517252425191, 45316172798, 28808551974, 11.21, 2890, 2570000000, 'Q3'],
        'CYBR' => [469508551968, 304135559768, 22187052616, 1.65, 366, 13488417144, 'Q3'],
        'MKNT' => [1469415910822, 5647996579, 15157885425, 2.76, 32, 1029990000000, 'Q3'],
        'PGUN' => [2526632748293, 2013523077432, 135442576190, 23.61, 6325, 5737848882, 'Q3'],
        'POLU' => [264072518687, 120515664159, 2660257015, 3.55, 5625, 750000000, 'Q3'],
        'RONY' => [83877505571, 8813453778, 1836778060, 1.48, 1045, 1250000000, 'Q3'],
        'SFAN' => [144405336005, 125878428115, -17338529923, -12.75, 1975, 1359934021, 'Q3'],
        'TRIO' => [32843447362, -4174461480837, -35306636742, -1.36, 426, 26007494645, 'Q3'],
        'TRUK' => [51987077517, 37012199633, -3592300391, -8.26, 5500, 435000000, 'Q3'],
    ];

    /** Ribuan rupiah walau berlabel 'full'. Di sebagian baris laba per sahamnya ikut dibagi (AKRA, SMRA) atau menjadi nol (CMNP, JRPT). */
    private const RIBUAN = [
        'AGRO' => [12567550608, 2937271168, 21011177, 0.85, 102, 24493093216, 'Q3'],
        'AKRA' => [38630838453, 16247603424, 2211203456, 0.11, 1240, 20073474600, 'Q3'],
        'APLN' => [24179435534, 14054640946, 216396566, 9.53, 76, 22699326779, 'Q3'],
        'ASRI' => [23257349392, 11735124482, 105812416, 5.39, 91, 19649411888, 'Q3'],
        'BMAS' => [29570316607, 6504809399, -5825823, -0.32, 266, 20767208367, 'Q3'],
        'BUKA' => [24917645821, 24244037377, -885889932, -9.21, 90, 103167090767, 'Q3'],
        'BVIC' => [34950174234, 4437001445, 100967428, 5.48, 68, 18235266754, 'Q3'],
        'CBDK' => [22388369790, 13717440707, 1823910264, 0.32, 2280, 5668944500, 'Q3'],
        'CMNP' => [27728190745, 17214410215, 778311610, 0.00, 1245, 6696354391, 'Q3'],
        'CSAP' => [12937458464, 3900534538, 161350145, 28.00, 240, 5683175151, 'Q3'],
        'DEWA' => [18136812791, 8269998209, 513084233, 13.10, 208, 40687434244, 'Q3'],
        'ERAA' => [31058864920, 11155656300, 1087727014, 69.90, 472, 15950000000, 'Q3'],
        'JRPT' => [15652645734, 11596399295, 1009142994, 0.00, 1150, 12910719100, 'Q3'],
        'KAEF' => [14632869749, 2731403351, -62009706, -0.02, 320, 5566589677, 'Q3'],
        'PANI' => [51101390772, 34156870785, 1941863811, 0.01, 2500, 18189502198, 'Q3'],
        'PLIN' => [13086555872, 11521412300, 420476658, 0.12, 2510, 3550000000, 'Q3'],
        'PNBS' => [19646420506, 2964043841, 73379633, 1.89, 34, 38425504906, 'Q3'],
        'PWON' => [37732081996, 27406217834, 1393460093, 29.00, 314, 48159602400, 'Q3'],
        'SCMA' => [10498693638, 7735643220, 864370146, 13.61, 125, 63564703280, 'Q3'],
        'SMRA' => [42908148744, 16557009584, 404785318, 0.02, 248, 16508568358, 'Q3'],
        'SSMS' => [18707305057, 3611049832, 1586417024, 0.17, 990, 9525000000, 'Q3'],
        'VICO' => [36481687181, 5729040840, 144228820, 0.09, 115, 15217075658, 'Q3'],
        'WIKA' => [49003102054, 50453788, -1534043705, -38.47, 204, 39873063858, 'Q3'],
    ];

    private function laporan(array $v, array $ubah = []): object
    {
        return (object) ($ubah + ['unit' => 'full', 'currency' => 'IDR', 'period_type' => 'Quarterly', 'year' => 2026, 'quarter' => $v[6],
            'total_assets' => $v[0], 'total_equity' => $v[1], 'revenue' => null, 'net_profit' => $v[2], 'net_profit_parent' => $v[2], 'eps' => $v[3]]);
    }

    private function skala(array $v, ?array $laporan = null): array
    {
        $kap = $v[4] * $v[5] / 1e9;

        return FinancialScalingService::skalaLaporan($laporan ?? [$this->laporan($v)], $kap, $kap, $v[5]);
    }

    public function test_rupiah_penuh_tidak_lagi_menjadi_seribu_kali_lipat(): void
    {
        foreach (self::PENUH as $kode => $v) {
            $kap = $v[4] * $v[5] / 1e9;
            $this->assertEquals(1e6, FinancialScalingService::determineScaleFactor('full', 'IDR', $v[0], $kap), "$kode dulu salah");
            $this->assertEquals(1e9, $this->skala($v)[0]['skala'], $kode);
        }
        $pgun = self::PENUH['PGUN'];
        $r = FinancialScalingService::convertRecord($this->laporan($pgun), null, 36291.9, $this->skala($pgun)[0]['skala']);
        $this->assertEquals(2526.63, $r->total_assets);
        $this->assertEquals(135.44, $r->net_profit_parent);
        $this->assertFalse($this->skala($pgun)[0]['ragu']);
    }

    public function test_ribuan_berlabel_full_tetap_ribuan(): void
    {
        foreach (self::RIBUAN as $kode => $v) {
            $this->assertEquals(['skala' => 1e6, 'ragu' => false], $this->skala($v)[0], $kode);
        }
    }

    public function test_jutaan_dan_satuan_lain_tidak_berubah(): void
    {
        // BBCA dan AALI tersimpan dalam jutaan, ASII dalam miliar, semuanya berlabel 'full'
        foreach ([[1660579336, 1e6, 8000, 123275050000], [28000000, 13000, 7000, 1924688333], [514517, 190000, 6000, 40483553140]] as [$aset, $kapital, $harga, $saham]) {
            foreach (['full', 'juta', 'ribu', 'miliar', null] as $unit) {
                $r = $this->laporan([$aset, $aset / 4, $aset / 50, 100, $harga, $saham, 'Q3'], ['unit' => $unit]);
                $this->assertEquals(FinancialScalingService::determineScaleFactor($unit, 'IDR', $aset, $kapital),
                    FinancialScalingService::skalaLaporan([$r], $kapital, $kapital, $saham)[0]['skala'], "$aset $unit");
            }
        }
    }

    public function test_yang_belum_pasti_mengikuti_laporan_lain_atau_dikosongkan(): void
    {
        // MGLV 2Q26: laba per sahamnya kosong
        $mglv = [184043766370, 114233933519, -14105847258, null, 7000, 2162463821, 'Q2'];
        $this->assertEquals(['skala' => 1e9, 'ragu' => true], $this->skala($mglv)[0]);

        $lama = $this->laporan([150000000000, 110000000000, -9000000000, -4.16, 7000, 2162463821, 'Q3'], ['year' => 2025]);
        $this->assertEquals(['skala' => 1e9, 'ragu' => false], $this->skala($mglv, [$lama, $this->laporan($mglv)])[1]);

        // Laporan lain dalam ribuan tidak ikut menentukan, karena asetnya beda seribu kali
        $ribuan = $this->laporan([150000000, 110000000, -9000000, -4.16, 7000, 2162463821, 'Q3'], ['year' => 2025]);
        $this->assertTrue($this->skala($mglv, [$ribuan, $this->laporan($mglv)])[1]['ragu']);
    }

    /**
     * Urutan laporan asli dari database Live. Isinya kuartal, aset mentah dalam miliar, lalu petunjuknya: S penuh, T dibagi, L mahal, R tidak ada.
     * Hasil yang diharapkan: P = rupiah penuh, K = ribuan, ? = belum pasti.
     */
    public function test_laporan_satu_emiten_diputuskan_bersama_dan_ganti_satuan_dikenali(): void
    {
        $kasus = [
            // Satu laporan P/E-nya terlalu besar, tapi asetnya bersambung dengan laporan yang terbukti penuh
            'CLAY' => ['24Q1 561.5R, 24Q2 551.7L, 24Q3 561.2R, 26Q2 514.7R, 26Q3 517.3S', 'PPPPP'],
            'SINI' => ['22Q4 212.1R, 23Q1 207.9L, 23Q3 600.6R, 25Q2 1104R, 25Q3 1358S', 'PPPPP'],
            'PGUN' => ['26Q1 2508R, 26Q2 2425R, 26Q3 2527S', 'PPP'],
            // Satuannya berganti di tengah: aset laporan sebelahnya sekitar seribu kali
            'TUGU' => ['23Q3 23.9L, 23Q4 25138S, 25Q1 30129S, 25Q2 32.6L, 26Q2 29.5L, 26Q3 32912S', 'KPPKKP'],
            'PALM' => ['25Q1 7396S, 25Q3 10.9R, 26Q1 11.5R, 26Q3 9102S', 'PKKP'],
            'GIAA' => ['24Q3 102805S, 24Q4 38.8R, 25Q1 103332S, 25Q4 118906S, 26Q1 120.1L', 'PKPPK'],
            'DEWA' => ['22Q4 8220S, 25Q2 10L, 25Q4 16.7R, 26Q3 18.1T', 'PKKK'],
            // Tetap ribuan
            'WIKA' => ['25Q2 59L, 25Q4 50.1R, 26Q2 48.9L, 26Q3 49T', 'KKKK'],
            'KAEF' => ['25Q3 14.9L, 25Q4 14.2L, 26Q3 14.6L', 'KKK'],
            'SMRA' => ['25Q4 42L, 26Q1 42.5L, 26Q2 42.7R, 26Q3 42.9S', 'KKKK'],
            // Asetnya melompat, tapi bukan seribu kali: tidak ditebak
            'FORU' => ['25Q4 38.6L, 26Q1 33.5R, 26Q2 26.7R, 26Q3 3109S', '???P'],
            'PACK' => ['24Q4 66.9L, 25Q2 70.5R, 25Q4 3000S', '??P'],
        ];
        $petunjuk = ['S' => 'penuh', 'T' => 'dibagi', 'L' => 'mahal', 'R' => null];
        foreach ($kasus as $kode => [$baris, $harus]) {
            $periksa = [];
            foreach (explode(', ', $baris) as $x) {
                preg_match('/^(\d\d)Q(\d) ([\d.]+)([STLR])$/', $x, $m);
                $periksa[] = ['urutan' => (2000 + (int) $m[1]) * 10 + (int) $m[2], 'acuan' => $m[3] * 1e9, 'petunjuk' => $petunjuk[$m[4]]];
            }
            $hasil = FinancialScalingService::putuskanSatuan($periksa);
            ksort($hasil);
            $this->assertEquals($harus, implode('', array_map(fn ($h) => $h[1] ? '?' : ($h[0] ? 'P' : 'K'), $hasil)), $kode);
        }
    }

    public function test_tanpa_harga_atau_jumlah_saham_hasilnya_seperti_dulu(): void
    {
        $r = $this->laporan([2526632748293, 2013523077432, 135442576190, 23.61, 0, 0, 'Q3']);
        $this->assertEquals(['skala' => 1e9, 'ragu' => false], FinancialScalingService::skalaLaporan([$r], null, null, null)[0]);
    }

    /** 9M26 CUAN dan RATU dalam dolar, kuartal sebelumnya tersimpan dalam rupiah penuh. Asetnya dari database Live. */
    public function test_pelapor_dolar_yang_kuartal_lamanya_rupiah(): void
    {
        $kasus = [
            'CUAN' => [36199.0, [[2023, 'Q1', 2158e9], [2023, 'Q4', 3547e9], [2024, 'Q1', 18062e9], [2026, 'Q2', 42370e9]], null],
            'RATU' => [10317.0, [[2024, 'Q4', 834624745800], [2025, 'Q2', 1025e9], [2026, 'Q2', 3708768304000]], 237379246],
        ];
        foreach ($kasus as $kode => [$kap, $rupiah, $dolar]) {
            $laporan = array_map(fn ($x) => $this->laporan([$x[2], null, null, null, 0, 0, $x[1]], ['year' => $x[0], 'revenue' => $x[2] / 10]), $rupiah);
            if ($dolar) {
                $laporan[] = $this->laporan([$dolar, null, null, null, 0, 0, 'Q3'], ['currency' => 'USD', 'revenue' => $dolar / 10]);
            }
            $skala = FinancialScalingService::skalaLaporan($laporan, $kap, $kap, 1e10);
            foreach ($laporan as $i => $r) {
                $usd = $r->currency === 'USD';
                $this->assertEquals(['skala' => $usd ? 1.0 : 1e9, 'ragu' => false], $skala[$i], "$kode $i");
                if ($usd) {
                    continue;
                }
                // Pendapatan per kuartal dan neraca harus bersatuan sama. Pendapatannya sepersepuluh aset, dan Q1 berisi satu kuartal.
                $r->skala_laporan = $skala[$i]['skala'];
                $q = (int) $r->quarter[1];
                $peta = FinancialScalingService::buildDiscreteUsdStandaloneMap([$r->year => [$q => $r]], [], ['revenue'], $kap, fn () => ['avg' => 16000.0]);
                $setahun = array_sum(array_column($peta[$r->year], 'revenue'));
                $this->assertEqualsWithDelta($r->total_assets / 1e10, $setahun, 0.05, "$kode $i arus");
            }
        }
    }

    public function test_arus_pelapor_dolar_memakai_satuan_yang_sama_dengan_neracanya(): void
    {
        $lama = (object) ['currency' => 'IDR', 'unit' => 'full', 'total_assets' => 2158e9, 'revenue' => 400e9, 'skala_laporan' => 1e9];
        $peta = FinancialScalingService::buildDiscreteUsdStandaloneMap([2023 => [1 => $lama]], [], ['revenue'], 36199.0, fn () => ['avg' => 16000.0]);

        $this->assertEqualsWithDelta(400.0, $peta[2023][1]['revenue'], 0.01);
    }

    public function test_baris_rupiah_pelapor_dolar_dikembalikan_dengan_kurs_lamanya(): void
    {
        // Angka ADMR di database Live. Capex-nya dari sumber lain, jadi bukan kelipatan kurs lama.
        $admr = (object) ['year' => 2024, 'quarter' => 'Q1', 'period_type' => 'Quarterly', 'currency' => 'IDR', 'unit' => 'full', 'revenue' => 4337663633400.0, 'net_profit' => 1833540656600.0,
            'total_assets' => 28161151756600.0, 'total_equity' => 18214575892200.0, 'operating_cash_flow' => 2207650844600.0, 'capex' => 1223771983000.0, 'free_cash_flow' => 983878861600.0, 'eps' => 44.85];
        $d = FinancialScalingService::kembalikanDolar($admr, 1e9);
        $this->assertSame(['USD', 'full', 274535673.0, 1782351377.0], [$d->currency, $d->unit, $d->revenue, $d->total_assets]);
        $this->assertGreaterThan(1.0, abs($d->capex - 1223771983000 / 15800));
        $this->assertEqualsWithDelta($d->operating_cash_flow - $d->capex, $d->free_cash_flow, 0.01);

        // Laporan yang memang rupiah: hanya sebagian angkanya kebetulan kelipatan 16.000, jadi semuanya memakai kurs periodenya
        $rupiah = (object) ['year' => 2025, 'quarter' => 'Q4', 'period_type' => 'Quarterly', 'currency' => 'IDR', 'unit' => 'full', 'revenue' => 800000000000.0, 'net_profit' => 81000000000.5, 'total_assets' => 1600000000000.0, 'total_equity' => 700123000001.0];
        $this->assertGreaterThan(1e5, abs(FinancialScalingService::kembalikanDolar($rupiah, 1e9)->total_assets - 1e8));
    }
}

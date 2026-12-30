<?php

namespace Tests\Feature;

use App\Console\Commands\BuildTerminalDataCommand;
use App\Services\DynamicFinancialStatementService;
use App\Services\FinancialScalingService;
use App\Services\LaporanKeuangan\SatuanLaporan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Satuan yang berganti di tengah riwayat, dan TTM dari kolom tahun sebelumnya di laporan. Angka mentahnya dari database Live 30 Des 2026. */
class SatuanDanTtmTest extends TestCase
{
    /** kode => [harga, jumlah saham, [tahun, kuartal, mata uang, pendapatan, laba bersih, laba induk, aset, liabilitas, ekuitas, eps, bvps]] */
    private const MENTAH = [
        'ANTM' => [3300, 24.03e9, [
            [2023, 'Q1', 'IDR', 11593348, 1663121, 1663121, 34933681, 9601587, 25332094, 69.21, 1054.15],
            [2023, 'Q2', 'IDR', 21661112, 1889757, 1889756, 36, 12692580, 23676086, 9.43, 985.24],
            [2023, 'Q3', 'IDR', 30898980, 2848590, 2848589, 35500169, 10883398, 24616771, 39.9, 1024.39],
            [2024, 'Q3', 'IDR', 43201125, 2229760, 2201262, 40983173, 10603677, 30379496, 24.33, 1264.19],
            [2024, 'Q4', 'IDR', 25991315e6, 1445948e6, 1622458e6, 44522645e6, 12323139e6, 32199506e6, 67.52, 1339.93],
        ]],
        'RALS' => [400, 7.096e9, [
            [2023, 'Q3', 'IDR', 2140173, 254701, 254701, 4694238, 1153652, 3540586, null, null],
            [2024, 'Q1', 'IDR', 873867e6, 106817, 106817, 5220900, 1556352, 3664548, null, null],
            [2024, 'Q2', 'IDR', 1666024, 247863, 247863, 4606760, 1104468, 3502292, null, null],
        ]],
        'DCII' => [210000, 2.38e9, [
            [2025, 'Q4', 'IDR', 2540028, 1001946, 1001333, 6648415, 2642880, 4005535, null, null],
            [2026, 'Q3', 'IDR', 2528326, 919879, 919841, 10064511, 5139097, 4925414, 0, null],
        ]],
        'ESTI' => [200, 2.0e9, [
            [2025, 'Q4', 'IDR', 434914368e6, 18181584e6, 18181232e6, 763651312e6, 481631392e6, 282019920e6, null, null],
            [2026, 'Q1', 'IDR', 100947324056, 2689371988, 2689371988, 677671691753, 497051335467, 180620356286, null, null],
            [2026, 'Q3', 'IDR', 374880779546, 1641023233, 1642275617, 686338249429, 510796659338, 175541590091, 0.81, null],
        ]],
        'KRAS' => [310, 19.35e9, [
            [2026, 'Q1', 'IDR', 4197808e6, 73024e6, 41376e6, 46566096e6, 34635312e6, 11930784e6, null, null],
            [2026, 'Q2', 'IDR', 9963792e6, 174992e6, 146784e6, 44946880e6, 33237744e6, 11709136e6, null, null],
            [2026, 'Q3', 'IDR', 919777, 83117, 81253, 2832878, 2021684, 811194, 0, null],
        ]],
        'AADI' => [7000, 7.787e9, [
            [2026, 'Q1', 'USD', 1044192000, 153768000, 143038000, 5780540000, 1999310000, 3781230000, 0.02, 8254.07],
            [2026, 'Q2', 'USD', 2546596000, 524432000, 473765000, 6321478000, 2387199000, 3934279000, 0.06, null],
        ]],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        if (!Schema::hasTable('exchange_rates')) {
            Schema::create('emiten_documents', fn ($t) => $t->id());
            Schema::create('financial_ratio_uploads', function ($t) {
                $t->id();
                $t->string('filename');
            });
            foreach ([...glob(database_path('migrations/*exchange_rates*.php')), ...glob(database_path('migrations/*emiten_financials*.php'))] as $m) {
                (require $m)->up();
            }
        }
        (require database_path('migrations/2026_11_17_090000_create_dynamic_financial_statement_tables.php'))->up();
        foreach ([2025 => [16637, 16230, 16676, 16716], 2026 => [16965, 17903, 17891, 17900]] as $tahun => $isi) {
            foreach ($isi as $i => $kurs) {
                DB::table('exchange_rates')->updateOrInsert(['currency' => 'USD', 'target_currency' => 'IDR', 'year' => $tahun, 'quarter' => $i + 1], ['rate' => $kurs, 'rate_closing' => $kurs, 'rate_avg' => $kurs, 'period_date' => "{$tahun}-01-01"]);
            }
        }
    }

    private function bangun(string $kode, array $baris, float $harga, float $saham, array $tahunan = [], ?array $harga2 = null): array
    {
        $kolom = array_fill_keys([...Schema::getColumnListing('emiten_financials'), 'price'], null);
        $jadi = fn (array $daftar, string $jenis) => collect($daftar)->values()->map(fn ($b, $n) => (object) ($b + ['id' => $n + 1, 'kode' => $kode, 'period_type' => $jenis, 'period' => "{$b['year']} {$b['quarter']}", 'currency' => 'IDR', 'unit' => 'full', 'data_source' => 'excel'] + $kolom));
        $satuan = $isu = [];
        $perintah = app(BuildTerminalDataCommand::class);
        $d = (new \ReflectionMethod($perintah, 'buildFundamentalDataForStock'))->invokeArgs($perintah, [$kode, (object) ['code' => $kode, 'name' => $kode, 'sector' => 'X', 'sub_industry' => 'X', 'sub_industry_code' => null, 'book_value' => null],
            $jadi($baris, 'Quarterly'), $jadi($tahunan, 'Annual'), $harga, $saham, &$isu, &$satuan, $harga2, []]);
        $h = [];
        foreach ($d['labels'] as $i => $l) {
            foreach (['rev', 'rev_ttm', 'gp_ttm', 'ni_q', 'po', 'po_ttm', 'as', 'eps', 'eps_q', 'bvps', 'per', 'pbv', 'cfo_ttm'] as $k) {
                $h[$l][$k] = $d[$k][$i] ?? null;
            }
        }

        return $h + ['_' => $d];
    }

    private function mentah(string $kode): array
    {
        [$harga, $saham, $baris] = self::MENTAH[$kode];

        return $this->bangun($kode, array_map(fn ($b) => array_combine(['year', 'quarter', 'currency', 'revenue', 'net_profit', 'net_profit_parent', 'total_assets', 'total_liabilities', 'total_equity', 'eps', 'bvps'], $b), $baris), $harga, $saham);
    }

    public function test_satuan_yang_berganti_di_tengah_riwayat_diluruskan(): void
    {
        $antm = $this->mentah('ANTM');
        $this->assertSame(36368.67, $antm['23 Q2']['as'], 'aset tertulis 36, dipakai liabilitas ditambah ekuitas');
        $this->assertSame([10067.76, 226.64], [$antm['23 Q2']['rev'], $antm['23 Q2']['po']]);
        $this->assertSame(44522.65, $antm['24 Q4']['as']);

        $this->assertSame([873.87, 5220.9], [($r = $this->mentah('RALS'))['24 Q1']['rev'], $r['24 Q1']['as']]);
        $this->assertSame(792.15, $r['24 Q2']['rev'], '2Q24 tidak lagi ikut dikali seribu');

        $dcii = $this->mentah('DCII');
        $this->assertSame([10064.51, 6648.42], [$dcii['26 Q3']['as'], $dcii['25 Q4']['as']]);
        $this->assertEqualsWithDelta(499.1, $dcii['25 Q4']['per'], 0.1);

        $this->assertSame([763.65, 677.67, 686.34], array_column(array_slice($this->mentah('ESTI'), 0, 3), 'as'));
    }

    public function test_dolar_yang_tertulis_rupiah_dikenali_dari_laporan_sebelahnya(): void
    {
        $kras = $this->mentah('KRAS');
        $this->assertEqualsWithDelta(2832878e3 * 17891 / 1e9, $kras['26 Q3']['as'], 0.01);
        $this->assertSame('USD', $kras['_']['report_currency']);
        $this->assertGreaterThan(1000, $kras['26 Q3']['rev']);
        // ANTM dan ESTI berganti satuan, tapi tetap rupiah
        $this->assertSame(['IDR', 'IDR'], [$this->mentah('ANTM')['_']['report_currency'], $this->mentah('ESTI')['_']['report_currency']]);

        // Isian xlsx-nya juga tertulis IDR: tidak boleh menyeret kuartal lain.
        foreach (self::MENTAH['KRAS'][2] as $b) {
            DB::table('emiten_financials')->insert(['kode' => 'KRAS', 'period_type' => 'Quarterly', 'period' => "{$b[0]} {$b[1]}", 'year' => $b[0], 'quarter' => $b[1], 'currency' => 'IDR', 'unit' => 'full', 'total_assets' => $b[6], 'total_equity' => $b[8]]);
        }
        $this->laporan('KRAS', 2026, 'Q3', 2832878e3, [], 'IDR');
        $this->assertSame([$kras['26 Q1']['as'], $kras['26 Q3']['as']], [($x = $this->mentah('KRAS'))['26 Q1']['as'], $x['26 Q3']['as']]);
        DB::table('emiten_financials')->where('kode', 'KRAS')->delete();
    }

    public function test_satu_kuartal_yang_tersimpan_sebagai_setahun_dikosongkan_lalu_diisi_dari_laporan_tahun_berikutnya(): void
    {
        // ANTM 4Q24 di ringkasan: 25.991.315 juta, padahal 9M24 sudah 43.201.125 juta.
        $kosong = $this->mentah('ANTM');
        $this->assertSame([null, null, null], [$kosong['24 Q4']['rev'], $kosong['24 Q4']['rev_ttm'], $kosong['24 Q4']['per']]);
        $this->assertSame(['24 Q4', 'pendapatan sejak awal tahunnya lebih kecil dari kuartal sebelumnya, jadi tidak bisa diselisihkan'], end($kosong['_']['kosong']));
        $this->assertContains(['23 Q4', 'laporannya belum ada'], $kosong['_']['kosong']);

        $this->laporan('ANTM', 2025, 'FY', 50000000e6, ['penjualan' => [80000000e6, 69192440e6], 'laba' => [7000000e6, 3852818e6], 'induk' => [7000000e6, 3647208e6]]);
        $isi = $this->mentah('ANTM');
        $this->assertSame([69192.44, 25991.31], [$isi['24 Q4']['rev_ttm'], $isi['24 Q4']['rev']]);
        $this->assertSame(3647.21, $isi['24 Q4']['po_ttm']);
    }

    public function test_pendapatan_kumulatif_turun_tidak_ditaksir(): void
    {
        $segmen = fn (float $v) => json_encode(array_fill(0, 3, ['name' => 'Jasa', 'value' => $v]));
        $dasar = ['total_assets' => 200e9, 'total_liabilities' => 50e9, 'total_equity' => 150e9, 'net_profit' => 1e9, 'net_profit_parent' => 1e9];
        $futr = $this->bangun('FUTR', [['year' => 2025, 'quarter' => 'Q3', 'revenue' => 33943018206] + $dasar, ['year' => 2025, 'quarter' => 'Q4', 'revenue' => 32736874438, 'rev_segments' => $segmen(32736874438)] + $dasar], 600, 6.6e9);
        $this->assertSame([null, 32.74], [$futr['25 Q4']['rev'], $futr['25 Q4']['rev_ttm']], 'dulu tampil 98.210.623.280');
        // Tidak ada penjualan di semester kedua: nol, bukan taksiran
        $fimp = $this->bangun('FIMP', [['year' => 2025, 'quarter' => 'Q3', 'revenue' => 4e9] + $dasar, ['year' => 2025, 'quarter' => 'Q4', 'revenue' => 4e9, 'rev_segments' => $segmen(4e9)] + $dasar], 100, 0.4e9);
        $this->assertSame([0.0, 4.0], [$fimp['25 Q4']['rev'], $fimp['25 Q4']['rev_ttm']]);
    }

    public function test_nilai_buku_dan_laba_per_saham_yang_salah_isi_dihitung_dari_laporannya(): void
    {
        $this->assertEqualsWithDelta(3781230000 * 16965 / 7.787e9, $this->mentah('AADI')['26 Q1']['bvps'], 0.02);
        $neraca = ['total_assets' => 43618375317, 'total_liabilities' => 19789193275, 'total_equity' => 23829182042];
        $menn = $this->bangun('MENN', [['year' => 2026, 'quarter' => 'Q1', 'net_profit' => -150e6, 'net_profit_parent' => -140e6, 'eps' => -0.11] + $neraca, ['year' => 2026, 'quarter' => 'Q2', 'net_profit' => -301419553, 'net_profit_parent' => -286652351, 'eps' => -301419553] + $neraca], 80, 1.32e9);
        $this->assertEqualsWithDelta(-0.11, $menn['26 Q2']['eps_q'], 0.01);
    }

    public function test_ttm_kuartal_pertama_dari_kolom_tahun_sebelumnya(): void
    {
        $baris = [];
        foreach ([1 => 100e9, 2 => 220e9, 3 => 330e9, 4 => 460e9] as $q => $v) {
            $baris[] = ['year' => 2022, 'quarter' => "Q{$q}", 'revenue' => $v, 'net_profit' => $v / 10, 'net_profit_parent' => $v / 10, 'total_assets' => 900e9, 'total_liabilities' => 300e9, 'total_equity' => 600e9];
        }
        $tanpa = $this->bangun('TEST', $baris, 1000, 1e9);
        $this->assertSame([null, null, null, 460.0], array_column(array_slice($tanpa, 0, 4), 'rev_ttm'), 'tidak disetahunkan dari satu kuartal');
        $this->assertNull($tanpa['22 Q1']['per']);

        // 2Q22-nya tidak ada
        foreach (['Q1' => [100e9, 80e9], 'Q3' => [330e9, 270e9], 'FY' => [460e9, 400e9]] as $q => [$kini, $lalu]) {
            $this->laporan('TEST', 2022, $q, 900e9, ['penjualan' => [$kini, $lalu], 'laba' => [$kini / 10, $lalu / 10], 'induk' => [$kini / 10, $lalu / 10]], 'IDR', 550e9);
        }
        $isi = $this->bangun('TEST', $baris, 1000, 1e9);
        $this->assertSame([420.0, null, 460.0, 460.0], array_column(array_slice($isi, 0, 4), 'rev_ttm')); // 400 + 100 - 80, dan 400 + 330 - 270
        $this->assertSame([42.0, 23.81], [$isi['22 Q1']['eps'], $isi['22 Q1']['per']]);
        $this->assertTrue($isi['_']['ttm_pasti']);
        $this->assertSame([80.0, null, null, 130.0], $isi['_']['setahun_lalu']['rev_q']);
        $this->assertSame([null, null, null, 400.0], $isi['_']['setahun_lalu']['rev_ttm']);

        // Neraca akhir 2021 di laporan 1Q22 beda dari yang di laporan setahun 2022: disajikan ulang, jadi tidak dicampur.
        DB::table('fs_fact_values')->where('source_cell', 'C9')->where('period_key', '2021-FY')->whereIn('source_line_id', DB::table('fs_source_lines as l')->join('fs_filing_sheets as s', 's.id', '=', 'l.filing_sheet_id')
            ->join('fs_filings as f', 'f.id', '=', 's.filing_id')->where('f.kode', 'TEST')->where('f.quarter', 'Q1')->pluck('l.id'))->update(['normalized_numeric' => 480e9]);
        $this->assertSame([null, null, 460.0, 460.0], array_column(array_slice($this->bangun('TEST', $baris, 1000, 1e9), 0, 4), 'rev_ttm'));
    }

    public function test_kuartal_tanpa_laporan_sebelumnya_diambil_dari_kolom_pembanding_atau_dikosongkan(): void
    {
        $baris = [['year' => 2025, 'quarter' => 'Q3', 'revenue' => 243.6e9, 'net_profit' => 30e9, 'net_profit_parent' => 24e9, 'eps' => 24, 'total_assets' => 900e9, 'total_liabilities' => 300e9, 'total_equity' => 600e9]];
        $tanpa = $this->bangun('ASIX', $baris, 1000, 1e9);
        $this->assertSame([null, null, null], [$tanpa['25 Q3']['rev'], $tanpa['25 Q3']['po'], $tanpa['25 Q3']['eps_q']], '9M dibagi tiga bukan 3Q');
        $this->assertSame([['25 Q3', 'laporan 2Q25 belum ada']], $tanpa['_']['kosong']);
        // Tercatat 10 Juli 2025: laporan 2Q25 memang tidak pernah ada.
        $ipo = $this->bangun('ASIX', $baris, 1000, 1e9, [], ['dates' => ['2025-07-10', '2025-09-30'], 'close' => [900, 1000]]);
        $this->assertSame([['25 Q3', 'laporan 2Q25 tidak ada karena belum tercatat di bursa']], $ipo['_']['kosong']);

        $this->laporan('ASIX', 2026, 'Q2', 950e9, ['penjualan' => [170e9, 162.9e9], 'laba' => [21e9, 20e9], 'induk' => [17e9, 16e9]]);
        $isi = $this->bangun('ASIX', $baris, 1000, 1e9);
        $this->assertSame([80.7, 8.0, 8.0], [$isi['25 Q3']['rev'], $isi['25 Q3']['po'], $isi['25 Q3']['eps_q']]);
        $this->assertSame(['25 Q2', '25 Q3', '26 Q2'], $isi['_']['labels'], 'kuartal penggantinya jadi titik sendiri');
        $this->assertSame([['25 Q2', 'laporan 1Q25 belum ada'], ['25 Q4', 'laporannya belum ada'], ['26 Q1', 'laporannya belum ada'], ['26 Q2', 'laporan 1Q26 belum ada']], $isi['_']['kosong']);
        $this->assertSame([null, 950.0], [$isi['25 Q2']['as'], $isi['26 Q2']['as']], 'neraca kuartalan tidak ada di kolom pembanding');
    }

    /** Tercatat di tengah tahun: kuartal sebelum tercatat tidak ditampilkan, tapi tetap dipakai menghitung selisih dan YoY (AADI 4Q24, ACRO 4Q23). */
    public function test_kuartal_pertama_sesudah_tercatat_dihitung_dari_kolom_pembanding(): void
    {
        $dagang = ['dates' => ['2024-12-05', '2026-12-29'], 'close' => [1000, 1000]];
        foreach (['IDR' => 1, 'USD' => 1 / 16000] as $mataUang => $kali) {
            $kode = "TCT{$mataUang}";
            $laporan = [[2025, 'Q1', [90e9, 80e9], [9e9, 8e9]], [2025, 'Q2', [180e9, 160e9], [18e9, 16e9]], [2025, 'Q3', [270e9, 240e9], [27e9, 24e9]], [2025, 'FY', [378e9, 340e9], [38e9, 34e9]]];
            foreach ($laporan as [$tahun, $q, $jual, $laba]) {
                $this->laporan($kode, $tahun, $q, 900e9 * $kali, ['penjualan' => [$jual[0] * $kali, $jual[1] * $kali], 'laba' => [$laba[0] * $kali, $laba[1] * $kali], 'induk' => [$laba[0] * $kali, $laba[1] * $kali]], $mataUang);
            }
            $baris = fn (int $tahun, string $q, float $jual, float $laba) => ['year' => $tahun, 'quarter' => $q, 'currency' => $mataUang, 'revenue' => $jual * $kali, 'net_profit' => $laba * $kali, 'net_profit_parent' => $laba * $kali, 'total_assets' => 900e9 * $kali, 'total_liabilities' => 300e9 * $kali, 'total_equity' => 600e9 * $kali];
            $ringkasan = [$baris(2025, 'Q1', 90e9, 9e9), $baris(2025, 'Q2', 180e9, 18e9), $baris(2025, 'Q3', 270e9, 27e9), $baris(2025, 'Q4', 378e9, 38e9)];

            // Barisnya hanya ada di kolom pembanding, jadi 4Q24 ditambahkan dan 4Q25 punya pembanding setahun lalu
            $h = $this->bangun($kode, $ringkasan, 1000, 1e9, [], $dagang);
            $this->assertSame(['24 Q4', '25 Q1', '25 Q2', '25 Q3', '25 Q4'], $h['_']['labels'], $mataUang);
            $this->assertNotNull($h['24 Q4']['rev'], $mataUang);
            $this->assertNotNull($h['24 Q4']['po'], $mataUang);
            $this->assertNotContains('24 Q4', array_column($h['_']['kosong'], 0), $mataUang);
            if ($mataUang === 'IDR') {
                $this->assertSame([100.0, 10.0, 108.0], [$h['24 Q4']['rev'], $h['24 Q4']['po'], $h['25 Q4']['rev']]);
            }

            // Barisnya sendiri ada di ringkasan, kuartal sebelumnya hanya di kolom pembanding
            $h = $this->bangun($kode, [$baris(2024, 'Q4', 340e9, 34e9), ...$ringkasan], 1000, 1e9, [], $dagang);
            $this->assertSame('24 Q4', $h['_']['labels'][0], $mataUang);
            $this->assertNotNull($h['24 Q4']['rev'], $mataUang);
        }
    }

    /** Emiten yang hanya melapor 2Q dan 4Q: laba per saham 4Q dikurangi 2Q adalah dua kuartal, jadi dikosongkan sama seperti labanya. */
    public function test_laba_per_saham_kuartal_hanya_dari_laporan_yang_berurutan(): void
    {
        $baris = fn (string $q, float $laba) => ['year' => 2025, 'quarter' => $q, 'revenue' => $laba * 10, 'net_profit' => $laba, 'net_profit_parent' => $laba, 'eps' => $laba / 1e9, 'total_assets' => 900e9, 'total_liabilities' => 300e9, 'total_equity' => 600e9];
        $h = $this->bangun('EPSX', [$baris('Q2', 20e9), $baris('Q4', 50e9)], 1000, 1e9);
        $this->assertSame([null, null], [$h['25 Q4']['po'], $h['25 Q4']['eps_q']]);
        $h = $this->bangun('EPSY', [$baris('Q1', 8e9), $baris('Q2', 20e9), $baris('Q3', 33e9), $baris('Q4', 50e9)], 1000, 1e9);
        $this->assertSame([8.0, 12.0, 13.0, 17.0], array_column(array_slice($h, 0, 4), 'eps_q'));
    }

    /** CDIA 2Q25: baris ringkasannya tertulis rupiah dan isinya bukan laporan itu, padahal xlsx-nya ada. */
    public function test_neraca_mengikuti_xlsx_periode_yang_sama(): void
    {
        $this->laporan('CDIX', 2025, 'Q2', 1393833467, ['penjualan' => [66870123, 47115675], 'laba' => [74364233, 16618052]], 'USD');
        $this->laporan('CDIX', 2025, 'FY', 1743832107, ['penjualan' => [148032595, 102254765], 'laba' => [127788841, 33479379]], 'USD');
        $h = $this->bangun('CDIX', [
            ['year' => 2025, 'quarter' => 'Q2', 'revenue' => 64514464, 'net_profit' => 9892510, 'total_assets' => 168252433, 'total_liabilities' => 76852978, 'total_equity' => 91399455, 'cash_and_equivalents' => 5e7, 'eps' => 2625],
            ['year' => 2025, 'quarter' => 'Q4', 'revenue' => 2368521520000, 'net_profit' => 2044621456000, 'total_assets' => 27901313712000, 'total_liabilities' => 9726322096000, 'total_equity' => 18174991616000, 'cash_and_equivalents' => 2e12],
            ['year' => 2026, 'quarter' => 'Q3', 'currency' => 'USD', 'revenue' => 122008946, 'net_profit' => 32154079, 'total_assets' => 2065960905, 'total_liabilities' => 954476272, 'total_equity' => 1111484633],
        ], 1000, 124e9);
        $this->assertEqualsWithDelta([1393.833467 * 16.230, 1743.832107 * 16.716], [$h['25 Q2']['as'], $h['25 Q4']['as']], 5);
        $cash = array_combine($h['_']['labels'], $h['_']['cash']);
        $this->assertNull($cash['25 Q2'], 'pos yang tidak ada di xlsx tidak dipakai dari baris laporan lain');
        $this->assertNotNull($cash['25 Q4']);
    }

    /** Baris ringkasan yang terisi laporan setahun sebelumnya: selisih asetnya hanya belasan persen, tapi seluruh isinya bukan periode itu. Beda pembulatan tidak kena. */
    public function test_baris_ringkasan_berisi_laporan_setahun_sebelumnya(): void
    {
        $this->laporan('GESX', 2024, 'FY', 302507741513, ['penjualan' => [90e9, 80e9], 'laba' => [9e9, 8e9]]);
        $this->laporan('GESX', 2025, 'FY', 310000000000, ['penjualan' => [95e9, 90e9], 'laba' => [10e9, 9e9]]);
        $h = $this->bangun('GESX', [
            ['year' => 2024, 'quarter' => 'Q4', 'revenue' => 80e9, 'net_profit' => 8e9, 'total_assets' => 349831869426, 'total_liabilities' => 180e9, 'total_equity' => 169e9, 'cash_and_equivalents' => 5e9],
            ['year' => 2025, 'quarter' => 'Q4', 'revenue' => 95e9, 'net_profit' => 10e9, 'total_assets' => 310000400000, 'total_liabilities' => 150e9, 'total_equity' => 160e9, 'cash_and_equivalents' => 7e9],
        ], 1000, 1e9);
        $this->assertEqualsWithDelta(302.51, $h['24 Q4']['as'], 0.01);
        $kas = array_combine($h['_']['labels'], $h['_']['cash']);
        $this->assertNull($kas['24 Q4']);
        $this->assertEqualsWithDelta(7, $kas['25 Q4'], 0.01);
    }

    public function test_pendapatan_dari_baris_lain_dikosongkan_atau_diganti(): void
    {
        // TOSK: pendapatan bunga dan beban bunga terbaca sebagai pendapatan dan laba kotor.
        $baris = [
            ['year' => 2026, 'quarter' => 'Q1', 'revenue' => 4630082, 'gross_profit' => -490430280, 'operating_profit' => -9e9, 'net_profit' => 774100426, 'total_assets' => 205929357919, 'total_liabilities' => 43619832709, 'total_equity' => 162309525210],
            ['year' => 2026, 'quarter' => 'Q3', 'revenue' => 5000000, 'gross_profit' => -500000000, 'operating_profit' => -9e9, 'net_profit' => 1982488015, 'total_assets' => 211366145930, 'total_liabilities' => 49787107916, 'total_equity' => 161579038014],
        ];
        $this->laporan('TOSX', 2026, 'Q3', 211366145930, ['penjualan' => [1197327513670, 1301575000000], 'kotor' => [22963775472, 22742900000], 'laba' => [1982488015, 4817360000]]);
        $h = $this->bangun('TOSX', $baris, 100, 4.4e9);
        $this->assertSame(['26 Q1', 'pendapatan yang tersimpan milik baris lain, laporan aslinya belum terbaca'], $h['_']['kosong'][0]);
        $this->assertSame([null, 0.77], [$h['26 Q1']['rev'], $h['26 Q1']['po']], 'labanya benar, jadi tetap tampil');
        $this->assertNotContains(-9.0, $h['_']['op'], 'laba usaha yang dihitung dari baris keliru ikut dibuang');

        // FMII dan SMRU: penjualannya memang nyaris nol.
        $this->laporan('SMRX', 2026, 'Q3', 613180158136, ['penjualan' => [824865338, 5e9], 'kotor' => [-27358778410, -9e9], 'laba' => [-45719032338, -2e9]]);
        $smru = $this->bangun('SMRX', [['year' => 2026, 'quarter' => 'Q1', 'revenue' => 339150000, 'gross_profit' => -13200520476, 'net_profit' => -14194588117, 'total_assets' => 634268677624, 'total_liabilities' => 647575009254, 'total_equity' => -13306331630]], 50, 12e9);
        $this->assertSame([0.34, -1.11], [$smru['26 Q1']['rev'], $smru['26 Q1']['bvps']], 'ekuitas minus tidak lagi memakai nilai buku dari data saham');
    }

    public function test_tahun_yang_disajikan_ulang_memakai_kolom_pembanding(): void
    {
        // EMTK 3Q23: 9M23 disajikan tanpa usaha yang dilepas, 6M23 belum.
        $neraca = ['total_assets' => 43e12, 'total_liabilities' => 4e12, 'total_equity' => 39e12];
        $baris = [
            ['year' => 2023, 'quarter' => 'Q1', 'revenue' => 3876e9, 'net_profit' => -383e9] + $neraca,
            ['year' => 2023, 'quarter' => 'Q2', 'revenue' => 7754e9, 'net_profit' => -549e9] + $neraca,
            ['year' => 2023, 'quarter' => 'Q3', 'revenue' => 6766e9, 'net_profit' => -250e9] + $neraca,
            ['year' => 2023, 'quarter' => 'Q4', 'revenue' => 9241e9, 'net_profit' => -239e9] + $neraca,
        ];
        $lama = $this->bangun('EMTX', $baris, 500, 61e9);
        $this->assertNull($lama['23 Q3']['rev']);
        $this->laporan('EMTX', 2024, 'Q1', 43e12, ['penjualan' => [2482e9, 2192e9], 'laba' => [268e9, -383e9]]);
        $this->laporan('EMTX', 2024, 'Q2', 43e12, ['penjualan' => [5342e9, 4298e9], 'laba' => [264e9, -549e9]]);
        $baru = $this->bangun('EMTX', $baris, 500, 61e9);
        $this->assertSame([2192.0, 2106.0, 2468.0, 2475.0], array_map(fn ($l) => $baru[$l]['rev'], ['23 Q1', '23 Q2', '23 Q3', '23 Q4']));
        $this->assertSame(9241.0, $baru['23 Q4']['rev_ttm']);
    }

    public function test_emiten_tanpa_ringkasan_dan_tahun_buku_yang_bergeser(): void
    {
        $this->laporan('TOWX', 2026, 'Q1', 80e12, ['penjualan' => [3300e9, 3200e9], 'laba' => [900e9, 850e9]]);
        $this->laporan('TOWX', 2026, 'Q2', 81e12, ['penjualan' => [6700e9, 6500e9], 'laba' => [1800e9, 1700e9]]);
        $towr = $this->bangun('TOWX', [], 600, 51e9);
        $this->assertSame([3300.0, 3400.0, 81000.0], [$towr['26 Q1']['rev'], $towr['26 Q2']['rev'], $towr['26 Q2']['as']]);

        // AMOR: tahun bukunya berakhir Juni. Xlsx menulisnya 2024, ringkasan 2025.
        $baris = [];
        foreach (['Q1' => [58901e6, 376824e6], 'Q2' => [140017e6, 362989e6], 'Q3' => [206248e6, 340132e6]] as $q => [$jual, $aset]) {
            $baris[] = ['kode' => 'AMOX', 'year' => 2025, 'quarter' => $q, 'period_type' => 'Quarterly', 'period' => "2025 {$q}", 'currency' => 'IDR', 'revenue' => $jual, 'net_profit' => $jual / 4, 'total_assets' => $aset, 'total_liabilities' => $aset / 4, 'total_equity' => $aset * 0.75];
            $this->laporan('AMOX', 2024, $q, $aset, ['penjualan' => [$jual, $jual * 1.1], 'laba' => [$jual / 4, $jual / 3.6]]);
        }
        DB::table('emiten_financials')->insert($baris);
        $amor = $this->bangun('AMOX', $baris, 500, 2.2e9);
        $this->assertSame([58.9, 81.12, 66.23], [$amor['25 Q1']['rev'], $amor['25 Q2']['rev'], $amor['25 Q3']['rev']]);
        $this->assertSame(64.79, $amor['24 Q1']['rev'], 'kolom pembandingnya milik tahun buku 2024');
    }

    public function test_aset_yang_melonjak_bukan_ganti_satuan(): void
    {
        // MKNT: diakuisisi di 4Q25, asetnya naik dari 2,5 miliar ke 826 miliar. GLOB: liabilitasnya 390 kali aset.
        $this->laporan('MKNX', 2026, 'Q3', 1469415910822, ['penjualan' => [312699138293, 3688737835], 'laba' => [15158453963, 2676685411]]);
        $h = $this->bangun('MKNX', [
            ['year' => 2025, 'quarter' => 'Q3', 'revenue' => 3688737835, 'net_profit' => 2676685411, 'total_assets' => 2505197586, 'total_liabilities' => 7288337866, 'total_equity' => -4783140280],
            ['year' => 2025, 'quarter' => 'Q4', 'revenue' => 3688737835, 'net_profit' => -1544821279, 'total_assets' => 826092463881, 'total_liabilities' => 833440687610, 'total_equity' => -7348223729],
        ], 50, 5.5e9);
        $this->assertSame([2.51, 826.09], [$h['25 Q3']['as'], $h['25 Q4']['as']]);
        $this->laporan('GLOX', 2026, 'Q3', 3630775762, ['penjualan' => [30241775820, 35000000000], 'laba' => [53257578, 700000000]]);
        $glob = $this->bangun('GLOX', [['year' => 2025, 'quarter' => 'Q1', 'revenue' => 15859837714, 'net_profit' => 267599769, 'total_assets' => 4497603032, 'total_liabilities' => 1100002708250, 'total_equity' => -1095505105218], ['year' => 2025, 'quarter' => 'Q4', 'revenue' => 50607742632, 'net_profit' => -108107460053, 'total_assets' => 3113649579, 'total_liabilities' => 1206365205091, 'total_equity' => -1203251555512],
            ['year' => 2026, 'quarter' => 'Q3', 'revenue' => 30241775820, 'net_profit' => 53257578, 'net_profit_parent' => 53257578, 'total_assets' => 3630775762, 'total_liabilities' => 1206829073696, 'total_equity' => -1203198297934, 'eps' => 0.05]], 50, 1.11e9);
        $this->assertSame([1206.37, -108.11], [$glob['_']['lb'][array_search('25 Q4', $glob['_']['labels'], true)], $glob['25 Q4']['po_ttm']]);
    }

    public function test_pembanding_yang_disajikan_ulang_tidak_mengganti_pendapatan_yang_benar(): void
    {
        // FORU: pembanding 9M25 di laporan 3Q26 sudah memuat anak usaha yang baru diakuisisi, labanya pun lain.
        $isi = fn (int $q, float $p, float $l) => ['year' => 2025, 'quarter' => "Q{$q}", 'revenue' => $p, 'net_profit' => $l, 'total_assets' => 30e9, 'total_liabilities' => 6e9, 'total_equity' => 24e9];
        $this->laporan('FORX', 2026, 'Q3', 900e9, ['penjualan' => [210e9, 159.5e9], 'laba' => [9e9, 7e9]]);
        $h = $this->bangun('FORX', [$isi(1, 18.5e9, 0.7e9), $isi(2, 24.2e9, -0.7e9), $isi(3, 30.2e9, -1.7e9)], 500, 0.5e9);
        $this->assertSame(6.0, $h['25 Q3']['rev']);
    }

    public function test_pendapatan_bank_yang_hanya_sebagian_dikosongkan(): void
    {
        // ARTO: ringkasannya memuat satu pos pendapatan, xlsx-nya semua pos.
        $isi = fn (int $t, int $q, float $p, float $l) => ['year' => $t, 'quarter' => "Q{$q}", 'revenue' => $p, 'net_profit' => $l, 'total_assets' => 41e12, 'total_liabilities' => 32e12, 'total_equity' => 9e12];
        $this->laporan('ARTX', 2026, 'Q3', 42e12, ['penjualan' => [3158e9, 2310e9], 'laba' => [298e9, 199e9]]);
        DB::table('fs_filing_sheets')->where('statement_type', 'income')->update(['sheet_name' => '4312000']);
        DB::table('fs_source_lines')->where('original_label_id', 'Penjualan dan pendapatan usaha')->update(['original_label_id' => 'Pendapatan bunga']);
        $h = $this->bangun('ARTX', [$isi(2025, 3, 322e9, 199e9), $isi(2025, 4, 455e9, 276e9), $isi(2026, 1, 117e9, 86e9), $isi(2026, 2, 203e9, 189e9), $isi(2026, 3, 3158e9, 298e9)], 1500, 13.8e9);
        $this->assertSame([null, null, null], [$h['26 Q1']['rev'], $h['26 Q2']['rev'], $h['26 Q3']['rev']]);
        $this->assertSame(['26 Q3', 'pendapatan 2Q26 belum terbaca'], end($h['_']['kosong']));
        $this->assertSame(109.0, $h['26 Q3']['po']);

        // PNLF: labanya beda karena ringkasan menyimpan laba induk, tapi pendapatan pembandingnya tetap yang benar.
        $h = $this->bangun('ARTX', [$isi(2025, 2, 203e9, 60e9), $isi(2025, 3, 230e9, 120e9), $isi(2025, 4, 3100e9, 276e9)], 1500, 13.8e9);
        $this->assertSame(790.0, $h['25 Q4']['rev'], 'setahun 3.100 dikurangi pembanding 9M25 2.310');
    }

    public function test_ringkasan_bank_yang_hanya_memuat_sebagian_pendapatan_tidak_dicampur_dengan_xlsx(): void
    {
        // AMAR: ringkasannya separuh pendapatan xlsx, tidak cukup jauh untuk ketahuan dari besarnya saja. BANX: ringkasannya sama dengan xlsx, jadi tetap dipakai.
        $isi = fn (int $q, float $p, float $l) => ['year' => 2025, 'quarter' => "Q{$q}", 'revenue' => $p, 'net_profit' => $l, 'total_assets' => 6e12, 'total_liabilities' => 3e12, 'total_equity' => 3e12];
        foreach (['AMAX' => 0.45, 'BANX' => 1] as $kode => $porsi) {
            $this->laporan($kode, 2025, 'Q1', 6e12, ['penjualan' => [340e9, 280e9], 'laba' => [67e9, 49e9]]);
            $this->laporan($kode, 2025, 'Q3', 6e12, ['penjualan' => [1050e9, 890e9], 'laba' => [175e9, 152e9]]);
            DB::table('fs_filing_sheets')->where('statement_type', 'income')->update(['sheet_name' => '4312000']);
            DB::table('fs_source_lines')->where('original_label_id', 'Penjualan dan pendapatan usaha')->update(['original_label_id' => 'Pendapatan bunga']);
            $h = $this->bangun($kode, [$isi(1, 340e9 * $porsi, 67e9), $isi(2, 690e9 * $porsi, 118e9), $isi(3, 1050e9 * $porsi, 175e9)], 200, 18e9);
            $this->assertSame($porsi === 1 ? [340.0, 350.0, 360.0] : [340.0, null, null], [$h['25 Q1']['rev'], $h['25 Q2']['rev'], $h['25 Q3']['rev']], $kode);
        }
    }

    public function test_pendapatan_yang_kosong_diisi_dari_xlsx_dan_ttm_laba_tetap_dihitung(): void
    {
        $baris = [];
        foreach ([[2024, 4, 400e9], [2025, 1, null], [2025, 2, null], [2025, 3, null], [2025, 4, null], [2026, 1, 110e9]] as [$t, $q, $v]) {
            $baris[] = ['year' => $t, 'quarter' => "Q{$q}", 'revenue' => $v, 'net_profit' => 10e9 * $q, 'net_profit_parent' => 10e9 * $q, 'total_assets' => 900e9, 'total_liabilities' => 300e9, 'total_equity' => 600e9];
        }
        $isi = $this->bangun('ASRX', $baris, 1000, 1e9);
        $this->assertSame([null, 40.0], [$isi['25 Q4']['rev_ttm'], $isi['25 Q4']['po_ttm']]);

        $this->laporan('ASRX', 2026, 'Q1', 900e9, ['penjualan' => [110e9, 95e9], 'laba' => [10e9, 10e9], 'induk' => [10e9, 10e9]]);
        $isi = $this->bangun('ASRX', $baris, 1000, 1e9);
        $this->assertSame(95.0, $isi['25 Q1']['rev']);
        $this->assertNull($isi['26 Q1']['rev_ttm'], 'setahun 2025 tetap tidak diketahui');
    }

    public function test_putusan_satuan_yang_sudah_terbukti_tidak_berubah(): void
    {
        $kelas = new \ReflectionClass(\Tests\Unit\Terminal\SatuanLaporanTest::class);
        foreach (['PENUH' => 1, 'RIBUAN' => 1000] as $daftar => $kali) {
            foreach ($kelas->getConstant($daftar) as $kode => $v) {
                $r = [(object) ['unit' => 'full', 'currency' => 'IDR', 'period_type' => 'Quarterly', 'year' => 2026, 'quarter' => $v[6], 'total_assets' => $v[0], 'total_equity' => $v[1], 'net_profit' => $v[2], 'net_profit_parent' => $v[2], 'eps' => $v[3]]];
                $kap = $v[4] * $v[5] / 1e9;
                $h = SatuanLaporan::luruskan($r, [], FinancialScalingService::skalaLaporan($r, $kap, $kap, $v[5]), $kap, $v[5])[0];
                $this->assertEqualsWithDelta($v[0] * $kali, $h->total_assets, 1, $kode);
                $this->assertTrue($h->satuan_pasti, $kode);
            }
        }
    }

    /** @param array<string, array{0: float, 1: float}> $laba kolom berjalan dan pembanding */
    private function laporan(string $kode, int $tahun, string $q, float $aset, array $laba, string $mataUang = 'IDR', ?float $ekuitasLalu = null): void
    {
        $dok = DB::table('fs_source_documents')->insertGetId(['kode' => $kode, 'sha256' => hash('sha256', $kode . $tahun . $q), 'original_filename' => 'x', 'storage_uri' => 'x']);
        $filing = DB::table('fs_filings')->insertGetId(['source_document_id' => $dok, 'kode' => $kode, 'fiscal_year' => $tahun, 'quarter' => $q, 'period_end' => "{$tahun}-12-31", 'currency' => $mataUang, 'raw_scale' => 1, 'is_current_published' => true, 'status' => 'PUBLISHED']);
        $label = ['penjualan' => 'Penjualan dan pendapatan usaha', 'kotor' => 'Jumlah laba bruto', 'laba' => 'Jumlah laba (rugi)', 'induk' => 'Laba (rugi) yang dapat diatribusikan ke entitas induk'];
        $isi = ['balance' => ['Jumlah aset' => [$aset, null], 'Jumlah ekuitas' => [$aset / 2, $ekuitasLalu]], 'income' => array_combine(array_map(fn ($k) => $label[$k], array_keys($laba)), $laba)];
        foreach ($isi as $jenis => $daftar) {
            $lembar = DB::table('fs_filing_sheets')->insertGetId(['filing_id' => $filing, 'statement_type' => $jenis, 'sheet_name' => $jenis === 'balance' ? '1210000' : '1311000', 'worksheet_path' => 'x', 'chosen' => true, 'parse_status' => DynamicFinancialStatementService::PARSER]);
            $n = 0;
            foreach ($daftar as $nama => $nilai) {
                $baris = DB::table('fs_source_lines')->insertGetId(['filing_sheet_id' => $lembar, 'source_row' => 6 + $n, 'source_order' => ++$n, 'original_label_id' => $nama]);
                foreach ($nilai as $banding => $v) {
                    if ($v !== null) {
                        DB::table('fs_fact_values')->insert(['source_line_id' => $baris, 'period_key' => ($tahun - $banding) . '-' . ($banding && $jenis === 'balance' ? 'FY' : $q), 'period_end' => ($tahun - $banding) . '-12-31', 'period_kind' => $jenis === 'balance' ? 'INSTANT' : 'DURATION', 'period_basis' => 'X', 'is_comparative' => (bool) $banding, 'source_cell' => $banding ? 'C9' : 'B9', 'raw_numeric' => $v, 'normalized_numeric' => $v]);
                    }
                }
            }
        }
    }
}

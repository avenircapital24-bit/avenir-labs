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
        $this->assertSame([['25 Q3'], []], [$isi['_']['labels'], $isi['_']['kosong']], 'kuartal penggantinya tidak menambah titik');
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
        $label = ['penjualan' => 'Penjualan dan pendapatan usaha', 'laba' => 'Jumlah laba (rugi)', 'induk' => 'Laba (rugi) yang dapat diatribusikan ke entitas induk'];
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

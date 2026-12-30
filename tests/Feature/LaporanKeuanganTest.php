<?php

namespace Tests\Feature;

use App\Services\DynamicFinancialStatementService;
use App\Services\LaporanKeuangan\PembacaLaporan;
use App\Services\LaporanKeuangan\PengisiLaporan;
use App\Services\LaporanKeuangan\SusunanBaris;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Menu Finansial Terminal: dari xlsx IDX sampai ke angka yang dibaca layar. File ujinya dibuat di sini, bentuknya sama dengan file IDX. */
class LaporanKeuanganTest extends TestCase
{
    private string $folder;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['2026_11_17_090000_create_dynamic_financial_statement_tables', '2026_12_26_120000_create_fs_fill_items_table', '2026_12_26_130000_drop_unused_fs_indexes', '2026_12_30_070000_create_fs_notes_table'] as $m) {
            (require database_path("migrations/{$m}.php"))->up();
        }
        Storage::fake('local');
        $this->folder = sys_get_temp_dir() . '/lapkeu-' . bin2hex(random_bytes(6));
        File::ensureDirectoryExists($this->folder);
        config(['services.laporan_keuangan.folder_proc' => "{$this->folder}/proc"]); // tes tidak bergantung pada proses di mesin ini
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->folder);
        parent::tearDown();
    }

    /** @param array<string, list<array{0:int,1:string,2?:float|null,3?:float|null}>> $lembar indent, nama akun, angka berjalan, angka pembanding */
    private function xlsx(string $nama, array $info, array $lembar): string
    {
        $aman = fn ($s) => htmlspecialchars($s, ENT_XML1);
        $teks = fn ($kol, $n, $s, $gaya = 0) => "<c r=\"{$kol}{$n}\" s=\"{$gaya}\" t=\"inlineStr\"><is><t>{$aman($s)}</t></is></c>";
        $isi = ['1000000' => ''];
        $n = 4;
        foreach ($info as $k => $v) {
            $n++;
            $isi['1000000'] .= "<row r=\"{$n}\">" . $teks('A', $n, $k) . $teks('B', $n, $v) . '</row>';
        }
        foreach ($lembar as $kode => $baris) {
            $isi[$kode] = '<row r="5">' . $teks('A', 5, 'Laporan') . '</row>';
            foreach ($baris as $i => $b) {
                $n = 6 + $i;
                $isi[$kode] .= "<row r=\"{$n}\">" . $teks('A', $n, $b[1], $b[0])
                    . (isset($b[2]) ? "<c r=\"B{$n}\"><v>{$b[2]}</v></c>" : '') . (isset($b[3]) ? "<c r=\"C{$n}\"><v>{$b[3]}</v></c>" : '') . '</row>';
            }
        }
        $jalur = "{$this->folder}/{$nama}";
        $zip = new \ZipArchive();
        $zip->open($jalur, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        $ns = 'xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"';
        $daftar = $kait = '';
        foreach (array_keys($isi) as $i => $kode) {
            $daftar .= '<sheet name="' . $kode . '" sheetId="' . ($i + 1) . '" r:id="rId' . ($i + 1) . '"/>';
            $kait .= '<Relationship Id="rId' . ($i + 1) . '" Type="x" Target="worksheets/sheet' . ($i + 1) . '.xml"/>';
            $zip->addFromString('xl/worksheets/sheet' . ($i + 1) . '.xml', "<worksheet {$ns}><sheetData>{$isi[$kode]}</sheetData></worksheet>");
        }
        $zip->addFromString('xl/workbook.xml', "<workbook {$ns}><sheets>{$daftar}</sheets></workbook>");
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $kait . '</Relationships>');
        $zip->addFromString('xl/styles.xml', "<styleSheet {$ns}><cellXfs>" . implode('', array_map(fn ($i) => "<xf><alignment indent=\"{$i}\"/></xf>", range(0, 6))) . '</cellXfs></styleSheet>');
        // Zip menyimpan jam pembuatan. Dikunci supaya isi yang sama selalu menghasilkan berkas (dan SHA-256) yang sama.
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $zip->setMtimeIndex($i, 1767225600);
        }
        $zip->close();

        return $jalur;
    }

    private function info(int $tahun, string $periode, string $pembulatan = 'Jutaan / In Million', string $mataUang = 'Rupiah / IDR'): array
    {
        [$nama, $akhir] = ['I' => ['Kuartal I / First Quarter', '03-31'], 'II' => ['Kuartal II / Second Quarter', '06-30'], 'Tahunan' => ['Tahunan / Annual', '12-31']][$periode];

        return ['Kode entitas' => 'UJIX', 'Periode penyampaian laporan keuangan' => $nama, 'Tanggal awal periode berjalan' => "{$tahun}-01-01", 'Tanggal akhir periode berjalan' => "{$tahun}-{$akhir}",
            'Mata uang pelaporan' => $mataUang, 'Pembulatan yang digunakan dalam penyajian jumlah dalam laporan keuangan' => $pembulatan];
    }

    private function isiFile(float $x, float $eps = 25, float $kali = 1): array
    {
        return [
            '1210000' => [[1, 'Aset'], [3, 'Aset lancar'], [5, 'Kas dan setara kas', 40 * $x * $kali, 30 * $kali], [5, 'Uang jaminan margin', 10 * $x * $kali], [5, 'Persediaan'], [5, 'Jumlah aset lancar', 50 * $x * $kali, 30 * $kali],
                [3, 'Jumlah aset', 50 * $x * $kali, 30 * $kali], [1, 'Liabilitas dan ekuitas'], [3, 'Liabilitas'], [5, 'Utang usaha', 20 * $x * $kali, 10 * $kali], [4, 'Jumlah liabilitas', 20 * $x * $kali, 10 * $kali],
                [3, 'Ekuitas'], [5, 'Saham biasa', 30 * $x * $kali, 20 * $kali], [4, 'Jumlah ekuitas', 30 * $x * $kali, 20 * $kali], [3, 'Jumlah liabilitas dan ekuitas', 50 * $x * $kali, 30 * $kali]],
            '1312000' => [[1, 'Penjualan dan pendapatan usaha', 100 * $x * $kali, 80 * $kali], [1, 'Beban operasional lainnya'], [3, 'Beban umum dan administrasi', 60 * $x * $kali, 50 * $kali], [3, 'Beban operasional lainnya', 10 * $x * $kali, 10 * $kali],
                [1, 'Jumlah laba (rugi)', 30 * $x * $kali, 20 * $kali], [1, 'Laba (rugi) yang dapat diatribusikan'], [3, 'Laba (rugi) yang dapat diatribusikan ke entitas induk', 30 * $x * $kali, 20 * $kali], [1, 'Laba (rugi) per saham'], [3, 'Laba (rugi) per saham dasar', $eps, 20]],
            '1510000' => [[1, 'Arus kas dari aktivitas operasi'], [3, 'Penerimaan dari pelanggan', 90 * $x * $kali, 70 * $kali], [3, 'Pembayaran kepada pemasok', 55 * $x * $kali, 40 * $kali], [3, 'Jumlah arus kas bersih yang diperoleh dari (digunakan untuk) aktivitas operasi', 35 * $x * $kali, 30 * $kali],
                [1, 'Jumlah kenaikan (penurunan) bersih kas dan setara kas', 35 * $x * $kali, 30 * $kali], [1, 'Kas dan setara kas arus kas, awal periode', 5 * $kali, 0], [1, 'Kas dan setara kas arus kas, akhir periode', (5 + 35 * $x) * $kali, 30 * $kali]],
        ];
    }

    private function masukkan(int $tahun, string $periode, array $isi, ?array $info = null): array
    {
        $nama = "FinancialStatement-{$tahun}-{$periode}-UJIX.xlsx";

        return app(DynamicFinancialStatementService::class)->ingestXlsx($this->xlsx($nama, $info ?? $this->info($tahun, $periode), $isi), $nama, null, true);
    }

    private function baris(string $periode, string $jenis, ?string $mataUang = null): array
    {
        $l = app(PembacaLaporan::class)->ambil('ujix', $periode, $mataUang)['laporan'][$jenis];

        return [array_column($l['periode'], 'label'), array_column($l['baris'], null, 'k'), $l];
    }

    public function test_semua_akun_masuk_dengan_satuan_penuh_dan_akun_kembar_tidak_tertukar(): void
    {
        $this->assertSame('ok', $this->masukkan(2026, 'I', $this->isiFile(1))['status']);
        [$periode, $neraca, $l] = $this->baris('kumulatif', 'balance');
        $this->assertSame(['Mar 2026', 'Des 2025'], $periode);
        $this->assertSame([40e6, 30e6], $neraca['kas_dan_setara_kas']['nilai']);
        $this->assertSame([10e6, null], $neraca['uang_jaminan_margin']['nilai'], 'akun bernama margin tetap uang, bukan persen');
        $this->assertArrayNotHasKey('persediaan', $neraca, 'akun kosong tidak ditampilkan');
        $this->assertSame([50e6, 30e6], $neraca['aset_lancar~j']['nilai'], 'judul membawa jumlahnya saat rincian ditutup');
        $this->assertSame([0, 1, 2], [$neraca['aset~j']['lvl'], $neraca['aset_lancar~j']['lvl'], $neraca['kas_dan_setara_kas']['lvl']]);
        $this->assertSame([], $l['tidak_seimbang']);
        $this->assertSame(['B', 'C'], array_column($l['periode'], 'kolom'), 'periode tanpa file sendiri ditandai dari kolom pembanding');

        [, $laba] = $this->baris('kumulatif', 'income');
        $this->assertSame([10e6, 10e6], $laba['beban_operasional_lainnya']['nilai']);
        $this->assertSame([-70e6, -60e6], $laba['beban_operasional_lainnya~j']['nilai'], 'judul yang namanya sama menjumlahkan rinciannya');
        $this->assertTrue($laba['beban_umum_dan_administrasi']['kurang']);
        $this->assertSame([25.0, 20.0], $laba['laba_rugi_per_saham_dasar']['nilai']);
    }

    public function test_satu_kuartal_adalah_selisih_kumulatif_dan_yang_tidak_bisa_dihitung_disebutkan(): void
    {
        $this->masukkan(2026, 'I', $this->isiFile(1));
        $this->masukkan(2026, 'II', $this->isiFile(3, 75));
        [$periode, $laba, $l] = $this->baris('kuartalan', 'income');
        $this->assertSame(['2Q26', '1Q26', '2Q25', '1Q25'], $periode);
        $this->assertSame([200e6, 100e6, 0.0, 80e6], $laba['penjualan_dan_pendapatan_usaha']['nilai']);
        $this->assertSame(['6M 2026', '3M 2026'], $l['periode'][0]['dari']);

        [, $kas] = $this->baris('kuartalan', 'cashflow');
        $this->assertSame([40e6, 5e6], array_slice($kas['kas_dan_setara_kas_arus_kas_awal_periode']['nilai'], 0, 2), 'kas awal kuartal adalah kas akhir kuartal lalu');
        $this->assertSame([110e6, 40e6], array_slice($kas['kas_dan_setara_kas_arus_kas_akhir_periode']['nilai'], 0, 2));

        DB::table('fs_filings')->where('quarter', 'Q1')->update(['is_current_published' => false, 'updated_at' => now()->addMinute()]);
        [$periode, , $l] = $this->baris('kuartalan', 'income');
        $this->assertSame([], $periode);
        $this->assertSame([['label' => '2Q26', 'butuh' => '1Q26'], ['label' => '2Q25', 'butuh' => '1Q25']], $l['kosong']);
    }

    public function test_akun_yang_hanya_ada_di_satu_laporan_tidak_punya_angka_kuartal(): void
    {
        $this->masukkan(2026, 'I', $this->isiFile(1));
        $this->masukkan(2026, 'II', $this->isiFile(3, 75));
        $baris = fn (string $q, string $kunci) => DB::table('fs_fact_values as v')->join('fs_source_lines as l', 'l.id', '=', 'v.source_line_id')
            ->join('fs_account_identities as i', 'i.id', '=', 'l.account_identity_id')->join('fs_filing_sheets as s', 's.id', '=', 'l.filing_sheet_id')->join('fs_filings as f', 'f.id', '=', 's.filing_id')
            ->where('f.quarter', $q)->where('i.stable_key', $kunci)->where('v.is_comparative', false)->pluck('v.id');
        // Beban umum baru dipisahkan di 6M, penjualan tidak lagi berdiri sendiri di 6M.
        DB::table('fs_fact_values')->whereIn('id', $baris('Q1', 'beban_umum_dan_administrasi'))->delete();
        DB::table('fs_fact_values')->whereIn('id', $baris('Q2', 'penjualan_dan_pendapatan_usaha'))->delete();

        [, $laba] = $this->baris('kuartalan', 'income');
        $this->assertNull($laba['beban_umum_dan_administrasi']['nilai'][0], 'angka enam bulan tidak boleh tampil sebagai 2Q26');
        $this->assertSame('lalu', $laba['beban_umum_dan_administrasi']['tahan'][0]);
        $this->assertNull($laba['penjualan_dan_pendapatan_usaha']['nilai'][0], 'akun yang hilang tidak boleh menjadi angka minus');
        $this->assertSame('kini', $laba['penjualan_dan_pendapatan_usaha']['tahan'][0]);
        $this->assertNotNull($laba['jumlah_laba_rugi']['nilai'][0]);
        $this->assertArrayNotHasKey('tahan', $laba['jumlah_laba_rugi']);

        [, $kumulatif] = $this->baris('kumulatif', 'income');
        $this->assertNotNull($kumulatif['beban_umum_dan_administrasi']['nilai'][0], 'angka sejak awal tahun tetap ada');
    }

    /** Penghasilan komprehensif lain PTRO, ribu dolar: di 3M 2026 hanya selisih kurs yang terisi, di 6M 2026 semuanya. */
    private function denganOci(array $isi, ?float $pasti, ?float $fvoci, ?float $kurs, float $laba): array
    {
        $jumlah = fn (?float ...$v) => array_filter($v, fn ($x) => $x !== null) ? array_sum($v) : null;
        array_splice($isi['1312000'], 5, 0, [[1, 'Pendapatan komprehensif lainnya, setelah pajak'], [3, 'Pendapatan komprehensif lainnya yang tidak akan direklasifikasi ke laba rugi, setelah pajak'],
            [5, 'Pendapatan komprehensif lainnya atas pengukuran kembali kewajiban manfaat pasti, setelah pajak', $pasti], [5, 'Jumlah pendapatan komprehensif lainnya yang tidak akan direklasifikasi ke laba rugi, setelah pajak', $pasti],
            [3, 'Pendapatan komprehensif lainnya yang akan direklasifikasi ke laba rugi, setelah pajak'], [5, 'Keuntungan (kerugian) selisih kurs penjabaran, setelah pajak', $kurs],
            [5, 'Keuntungan (kerugian) yang belum direalisasi atas perubahan nilai wajar aset keuangan melalui penghasilan komprehensif lain, setelah pajak', $fvoci],
            [5, 'Jumlah pendapatan komprehensif lainnya yang akan direklasifikasi ke laba rugi, setelah pajak', $jumlah($kurs, $fvoci)], [3, 'Jumlah pendapatan komprehensif lainnya, setelah pajak', $jumlah($pasti, $kurs, $fvoci)],
            [1, 'Jumlah laba rugi komprehensif', $laba + $jumlah($pasti, $kurs, $fvoci)]]);

        return $isi;
    }

    public function test_akun_kosong_yang_terbukti_nol_di_laporan_sebelumnya_punya_angka_kuartal(): void
    {
        $pasti = 'pendapatan_komprehensif_lainnya_atas_pengukuran_kembali_kewajiban_manfaat_pasti_setelah_pajak';
        $satu = $this->denganOci($this->isiFile(1), null, null, -2127, 30);
        $dua = $this->denganOci($this->isiFile(3, 75), 2964, -3153, -9160, 90);
        array_splice($dua['1510000'], 4, 0, [[1, 'Arus kas dari aktivitas pendanaan'], [3, 'Pembayaran dividen dari aktivitas pendanaan', 20], [3, 'Jumlah arus kas bersih yang diperoleh dari (digunakan untuk) aktivitas pendanaan', -20]]);
        $dua['1510000'][7][2] = 85;
        $dua['1510000'][9][2] = 90;
        $this->masukkan(2026, 'I', $satu);
        $this->masukkan(2026, 'II', $dua);
        [$periode, $laba] = $this->baris('kuartalan', 'income');
        $this->assertSame('2Q26', $periode[0]);
        $this->assertEmpty(array_filter(array_column($laba, 'tahan')), 'semua baris kosongnya terbukti nol dari jumlahnya');
        $jumlah = [];
        foreach ($laba as $k => $r) {
            foreach (['tidak_akan_direklas' => '/^jumlah.*tidak_akan/', 'fvoci' => '/^keuntungan.*nilai_wajar/', 'akan_direklas' => '/^jumlah.*yang_akan/', 'oci' => '/^jumlah_pendapatan_komprehensif_lainnya_setelah/'] as $n => $pola) {
                if (preg_match($pola, $k)) {
                    $jumlah[$n] = $r['nilai'][0];
                }
            }
        }
        $this->assertSame(2964e6, $laba[$pasti]['nilai'][0]);
        $this->assertEquals(['tidak_akan_direklas' => 2964e6, 'fvoci' => -3153e6, 'akan_direklas' => -10186e6, 'oci' => -7222e6], $jumlah);
        [, $kas] = $this->baris('kuartalan', 'cashflow');
        $this->assertSame(20e6, $kas['pembayaran_dividen_dari_aktivitas_pendanaan']['nilai'][0], 'bagian yang kosong seluruhnya terbukti nol dari kenaikan kas');
        $this->assertArrayNotHasKey('tahan', $kas['pembayaran_dividen_dari_aktivitas_pendanaan']);
    }

    public function test_akun_kosong_yang_mungkin_tergabung_di_akun_lain_tetap_tidak_punya_angka_kuartal(): void
    {
        $pasti = 'pendapatan_komprehensif_lainnya_atas_pengukuran_kembali_kewajiban_manfaat_pasti_setelah_pajak';
        // Jumlah di 3M tidak habis dijelaskan baris yang terisi.
        $satu = $this->denganOci($this->isiFile(1), null, null, -2127, 30);
        $satu['1312000'][13][2] = -1127;
        $satu['1312000'][14][2] = 30 - 1127;
        // Premi berdiri sendiri baru di 6M; di 3M mungkin masih di pos lainnya, walau jumlahnya pas.
        array_splice($satu['1312000'], 4, 0, [[1, 'Pendapatan operasional lainnya', 45], [1, 'Jumlah laba (rugi) sebelum pajak penghasilan', 75]]);
        $dua = $this->denganOci($this->isiFile(3, 75), 2964, null, -9160, 90);
        array_splice($dua['1312000'], 4, 0, [[1, 'Pendapatan operasional lainnya', 60], [1, 'Pendapatan dari premi asuransi', 100], [1, 'Jumlah laba (rugi) sebelum pajak penghasilan', 250]]);
        // Akun kas yang berganti nama di antara dua laporan.
        foreach ([['satu', 'Penerimaan bunga', 1], ['dua', 'Penerimaan bunga dan bagi hasil', 3]] as [$n, $nama, $x]) {
            array_splice(${$n}['1510000'], 2, 0, [[3, $nama, 10 * $x]]);
            foreach ([4, 5, 7] as $b) {
                ${$n}['1510000'][$b][2] += 10 * $x;
            }
        }
        $this->masukkan(2026, 'I', $satu);
        $this->masukkan(2026, 'II', $dua);
        [, $laba] = $this->baris('kuartalan', 'income');
        $this->assertSame('lalu', $laba['pendapatan_dari_premi_asuransi']['tahan'][0]);
        $this->assertNull($laba['pendapatan_dari_premi_asuransi']['nilai'][0]);
        $this->assertSame('lalu', $laba[$pasti]['tahan'][0]);
        [, $kas] = $this->baris('kuartalan', 'cashflow');
        $this->assertSame('lalu', $kas['penerimaan_bunga_dan_bagi_hasil']['tahan'][0]);
        $this->assertSame('kini', $kas['penerimaan_bunga']['tahan'][0]);
    }

    /** PTRO: "Pendapatan keuangan" di laporan 3M, "Pendapatan bunga" di laporan berikutnya, untuk akun yang sama. */
    public function test_akun_yang_berganti_nama_dihitung_kuartalnya_kecuali_memang_dua_akun(): void
    {
        $isi = function (float $x, array $akun) {
            $isi = $this->isiFile($x, 25 * $x);
            array_splice($isi['1312000'], 4, 0, array_map(fn ($nama, $v) => [1, $nama, ...(array) $v], array_keys($akun), $akun));

            return $isi;
        };
        $this->masukkan(2026, 'I', $isi(1, ['Pendapatan keuangan' => 502]));
        $this->masukkan(2026, 'II', $isi(3, ['Pendapatan bunga' => 1734]));
        [, $laba] = $this->baris('kuartalan', 'income');
        $this->assertSame([1232e6, null], [$laba['pendapatan_bunga']['nilai'][0], $laba['pendapatan_keuangan']['nilai'][0]]);
        $this->assertSame([null, 502e6], [$laba['pendapatan_bunga']['nilai'][1], $laba['pendapatan_keuangan']['nilai'][1]], 'laporan 3M tetap dengan nama aslinya');
        $this->assertEmpty(array_filter(array_column($laba, 'tahan')));

        // Pernah terisi keduanya di satu laporan: dua akun yang berbeda.
        DB::table('fs_filings')->where('quarter', 'Q2')->update(['is_current_published' => false]);
        $this->masukkan(2026, 'II', $isi(3, ['Pendapatan bunga' => [1734, 40], 'Pendapatan keuangan' => [null, 90]]));
        [, $laba] = $this->baris('kuartalan', 'income');
        $this->assertSame(['lalu', 'kini'], [$laba['pendapatan_bunga']['tahan'][0], $laba['pendapatan_keuangan']['tahan'][0]]);
        $this->assertNull($laba['pendapatan_bunga']['nilai'][0]);
    }

    public function test_akun_yang_hanya_bisa_bertambah_tidak_tampil_minus_saat_isinya_berubah(): void
    {
        $this->masukkan(2026, 'I', $this->isiFile(1));
        $isi = $this->isiFile(3, 75);
        $isi['1312000'][0][2] = 40; // penjualan 6M lebih kecil dari 3M (100)
        $this->masukkan(2026, 'II', $isi);
        [, $laba] = $this->baris('kuartalan', 'income');
        $this->assertNull($laba['penjualan_dan_pendapatan_usaha']['nilai'][0]);
        $this->assertSame('susut', $laba['penjualan_dan_pendapatan_usaha']['tahan'][0]);
        [, $kumulatif] = $this->baris('kumulatif', 'income');
        $this->assertSame(40e6, $kumulatif['penjualan_dan_pendapatan_usaha']['nilai'][0]);

        // Turun sedikit karena koreksi: angkanya tetap tampil.
        $isi['1312000'][0][2] = 99;
        DB::table('fs_filings')->where('quarter', 'Q2')->update(['is_current_published' => false]);
        $this->masukkan(2026, 'II', $isi);
        $this->assertSame(-1e6, $this->baris('kuartalan', 'income')[1]['penjualan_dan_pendapatan_usaha']['nilai'][0]);

        foreach (['Pendapatan dari premi asuransi' => true, 'Beban bunga' => true, 'Pendapatan lainnya' => false, 'Pembayaran dividen dari aktivitas pendanaan' => true, 'Pendapatan (beban) pajak' => false,
            'Pendapatan komprehensif lainnya, setelah pajak' => false, 'Pendapatan transaksi perdagangan' => false, 'Kas dan setara kas arus kas, akhir periode' => false] as $nama => $ya) {
            $this->assertSame($ya, SusunanBaris::hanyaBertambah($nama), $nama);
        }
    }

    public function test_pos_lainnya_yang_menyusut_tetap_tampil_dengan_tanda_termasuk_di_arus_kas(): void
    {
        foreach (['I' => [1, 40], 'II' => [3, 15]] as $q => [$x, $lain]) {
            $isi = $this->isiFile($x);
            array_splice($isi['1510000'], 2, 0, [[3, 'Pendapatan dari transaksi operasional lainnya', $lain]]);
            $this->masukkan(2026, $q, $isi);
        }
        [, $kas] = $this->baris('kuartalan', 'cashflow');
        $r = $kas['pendapatan_dari_transaksi_operasional_lainnya'];
        $this->assertSame(-25e6, $r['nilai'][0], 'angkanya memang turun di filenya, jadi tidak dikosongkan');
        $this->assertSame('susut', $r['waspada'][0][0]['sebab']);
        $this->assertArrayNotHasKey('tahan', $r);
        $this->assertArrayNotHasKey('waspada', $kas['penerimaan_dari_pelanggan']);
        foreach (['Pembayaran beban operasional lainnya' => true, 'Penerimaan (pengeluaran) kas lainnya dari aktivitas operasi' => false, 'Pendapatan komprehensif lainnya' => false, 'Beban bunga' => false] as $nama => $ya) {
            $this->assertSame($ya, SusunanBaris::lainnyaBruto($nama), $nama);
        }
    }

    public function test_arsip_berhenti_di_tengah_dan_dilanjutkan_tanpa_mengulang(): void
    {
        Storage::fake('s3');
        config(['services.laporan_keuangan.folder_drive' => '', 'filesystems.disks.s3.key' => 'uji', 'filesystems.disks.s3.bucket' => 'uji', 'services.laporan_keuangan.sisa_disk_gb' => 0]);
        $zip = new \ZipArchive();
        $zip->open("{$this->folder}/arsip.zip", \ZipArchive::CREATE);
        foreach (['I' => 1, 'II' => 3] as $q => $x) {
            $zip->addFile($this->xlsx("{$q}.xlsx", $this->info(2026, $q), $this->isiFile($x)), "FinancialStatement-2026-{$q}-UJIX.xlsx");
        }
        $zip->close();
        Storage::disk('s3')->put('backups/financial-uploads/arsip.zip', file_get_contents("{$this->folder}/arsip.zip"));
        $pengisi = app(PengisiLaporan::class);
        $pengisi->daftar();

        config(['services.laporan_keuangan.jatah_gb' => 100 / 1024 ** 2]); // cukup untuk satu file saja
        $hasil = $pengisi->kerjakan(20);
        $this->assertStringContainsString('jatahnya', $hasil['berhenti']);
        $this->assertSame([1, 1, '2 masuk antrean, 0 dilewati'], [DB::table('fs_filings')->count(), $hasil['sisa'], DB::table('fs_fill_items')->where('sumber', 'r2')->value('pesan')]);
        $this->assertSame('Q2', DB::table('fs_filings')->value('quarter'), 'yang terbaru dikerjakan dulu');

        config(['services.laporan_keuangan.jatah_gb' => 3]);
        $this->assertSame(1, $pengisi->kerjakan(20)['ok']);
        $this->assertSame([2, ['selesai']], [DB::table('fs_filings')->count(), DB::table('fs_fill_items')->distinct()->pluck('status')->all()]);
    }

    public function test_arsip_yang_lebih_besar_dari_sisa_disk_dibaca_per_file_dan_bisa_diprioritaskan(): void
    {
        Storage::fake('s3');
        config(['services.laporan_keuangan.folder_drive' => '', 'filesystems.disks.s3.key' => 'uji', 'filesystems.disks.s3.bucket' => 'uji', 'services.laporan_keuangan.sisa_disk_gb' => 0]);
        Schema::create('financial_ratio_uploads', function ($t) {
            $t->id();
            $t->string('filename');
            $t->string('file_path');
        });
        $zip = new \ZipArchive();
        $zip->open("{$this->folder}/arsip.zip", \ZipArchive::CREATE);
        // Unggahan kedua untuk 1Q26 adalah revisinya. Satu file disimpan tanpa dikompres.
        foreach ([['FinancialStatement-2026-I-UJIX.xlsx', 'I', 1], ['FinancialStatement-2026-I-UJIX (1).xlsx', 'I', 7], ['FinancialStatement-2025-Tahunan-UJIX.xlsx', 'Tahunan', 2], ['Rasio 2026.xlsx', 'II', 5]] as $i => [$nama, $q, $x]) {
            $acak = str_repeat((string) $i, 40) . ($i === 2 ? '.bin' : '.zip');
            DB::table('financial_ratio_uploads')->insert(['filename' => $nama, 'file_path' => "financial-ratios-uploads/{$acak}"]);
            $zip->addFile($this->xlsx("{$i}.xlsx", $this->info($q === 'Tahunan' ? 2025 : 2026, $q), $this->isiFile($x)), $acak);
            $i === 2 && $zip->setCompressionName($acak, \ZipArchive::CM_STORE);
        }
        $zip->setArchiveComment('cadangan');
        $zip->close();
        $kunci = 'backups/financial-uploads/arsip.zip';
        Storage::disk('s3')->put($kunci, file_get_contents("{$this->folder}/arsip.zip"));
        // Versi lama sudah menyerah: tiga kali gagal karena arsipnya diunduh utuh.
        DB::table('fs_fill_items')->insert(['sumber' => 'r2', 'kunci' => $kunci, 'nama_file' => 'arsip.zip', 'status' => 'gagal', 'percobaan' => 3, 'pesan' => 'Ruang disk tidak cukup untuk membuka arsip.']);
        $pengisi = app(PengisiLaporan::class);
        $this->assertSame(['r2' => 0], $pengisi->daftar(null, 'r2'), 'sumber lain tidak ikut dibaca');

        $this->assertSame(['ok' => 1, 'exists' => 0, 'gagal' => 0, 'sisa' => 3], $pengisi->kerjakan(20, 'LAIN'), 'emiten yang dicari tetap ketemu walau arsipnya belum pernah didaftar');
        $this->assertSame('3 masuk antrean, 1 dilewati', DB::table('fs_fill_items')->where('sumber', 'r2')->value('pesan'));
        $this->assertSame(['ok' => 2, 'exists' => 1, 'gagal' => 0, 'sisa' => 0], $pengisi->kerjakan(20, 'UJIX'));
        [$periode, $laba] = $this->baris('kumulatif', 'income');
        $this->assertSame([['3M 2026', '12M 2025'], [700e6, 200e6]], [array_slice($periode, 0, 2), array_slice($laba['penjualan_dan_pendapatan_usaha']['nilai'], 0, 2)], 'revisi yang dipakai');
        $this->assertStringStartsWith("r2:{$kunci}#", DB::table('fs_source_documents')->value('storage_uri'));
        $pengisi->daftar();
        $this->assertSame(0, $pengisi->sisa(), 'arsipnya tidak didaftar berulang kali');
    }

    public function test_pengisian_mengalah_saat_situs_dibangun_atau_memori_tipis(): void
    {
        $proc = "{$this->folder}/proc";
        File::ensureDirectoryExists("{$proc}/41");
        config(['services.laporan_keuangan.folder_proc' => $proc, 'services.laporan_keuangan.sisa_disk_gb' => 0, 'services.laporan_keuangan.sisa_ram_mb' => 500]);
        $tulis = function (int $mb, string $perintah) use ($proc) {
            file_put_contents("{$proc}/meminfo", "MemTotal: 4000000 kB\nMemAvailable:    " . $mb * 1024 . " kB\n");
            file_put_contents("{$proc}/41/cmdline", str_replace(' ', "\0", $perintah) . "\0");

            return app()->make(PengisiLaporan::class)->alasanBerhenti();
        };
        $this->assertNull($tulis(900, 'php artisan queue:work'));
        $this->assertSame('situs sedang dibangun', $tulis(900, 'node /home/x/node_modules/.bin/vite build'));
        $this->assertSame('situs sedang dibangun', $tulis(900, 'npm ci'));
        $this->assertSame('situs sedang dibangun', $tulis(900, 'php artisan migrate --force'));
        $this->assertNull($tulis(900, 'bash -c echo ' . str_repeat('x', 400) . ' npm ci'));
        $this->assertSame('sisa memori 300 MB, batasnya 500 MB', $tulis(300, 'php artisan queue:work'));
    }

    public function test_pengisian_otomatis_jalan_dengan_jeda_malam_dan_bisa_dimatikan(): void
    {
        $this->assertTrue(config('services.laporan_keuangan.isi_otomatis'));
        $acara = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())->first(fn ($e) => str_contains((string) $e->command, 'fs:isi'));
        foreach (['18:20' => true, '18:25' => false, '19:10' => false, '19:59' => false, '20:05' => true, '02:00' => true] as $jam => $jalan) {
            $this->travelTo(\Illuminate\Support\Carbon::parse("2026-12-30 {$jam}:00", 'Asia/Jakarta'));
            $this->assertSame($jalan, $acara->filtersPass(app()), $jam);
        }
        config(['services.laporan_keuangan.isi_otomatis' => false]);
        $this->assertFalse($acara->filtersPass(app()));
    }

    public function test_periode_terbaru_dikerjakan_dulu_dan_emiten_besar_di_depan(): void
    {
        config(['services.laporan_keuangan.sisa_disk_gb' => 0]);
        Schema::dropIfExists('stock_prices');
        Schema::create('stock_prices', function ($t) {
            $t->string('kode');
            $t->date('date');
            $t->decimal('close', 15, 2)->nullable();
            $t->bigInteger('listed_shares')->nullable();
        });
        DB::table('stock_prices')->insert([['kode' => 'KECL', 'date' => '2026-12-29', 'close' => 50, 'listed_shares' => 1000], ['kode' => 'BSAR', 'date' => '2026-12-29', 'close' => 9000, 'listed_shares' => 123000000000], ['kode' => 'KECL', 'date' => '2026-12-28', 'close' => 9e9, 'listed_shares' => 1000]]);
        foreach ([['KECL', 'II', 8106], ['KECL', 'III', 8107], ['TANP', 'III', 8107], ['BSAR', 'II', 8106], ['BSAR', 'III', 8107]] as [$kode, $q, $urutan]) {
            DB::table('fs_fill_items')->insert(['sumber' => 'unggahan', 'kunci' => "/tidak/ada/{$kode}{$q}", 'nama_file' => "{$kode}-{$q}", 'kode' => $kode, 'urutan' => $urutan]);
        }
        $urut = [];
        app(PengisiLaporan::class)->kerjakan(20, null, function ($s) use (&$urut) {
            preg_match('/^\[gagal\] (\S+)/', $s, $m) && $urut[] = $m[1];
        });
        $this->assertSame(['BSAR-III', 'KECL-III', 'TANP-III', 'BSAR-II', 'KECL-II'], $urut);
    }

    public function test_sumber_yang_putus_tidak_menghabiskan_jatah_mencoba(): void
    {
        config(['services.laporan_keuangan.sisa_disk_gb' => 0]);
        foreach (range(1, 9) as $n) {
            DB::table('fs_fill_items')->insert(['sumber' => 'unggahan', 'kunci' => "/tidak/ada/{$n}", 'nama_file' => "{$n}", 'kode' => 'UJIX', 'urutan' => 1]);
        }
        $hasil = app(PengisiLaporan::class)->kerjakan(20);
        $this->assertSame([5, 4], [$hasil['gagal'], $hasil['sisa']]);
        $this->assertStringContainsString('berturut-turut gagal', $hasil['berhenti']);
    }

    public function test_laporan_lama_dilengkapi_catatannya_tanpa_menyentuh_akunnya(): void
    {
        config(['services.laporan_keuangan.folder_drive' => '', 'filesystems.disks.s3.key' => null, 'services.laporan_keuangan.sisa_disk_gb' => 0]);
        $this->masukkan(2026, 'I', $this->isiFile(1));
        $this->assertSame('tidak ada lembarnya', DB::table('fs_notes')->value('hasil'));
        DB::table('fs_notes')->delete();
        $baris = DB::table('fs_source_lines')->pluck('id')->all();
        $pengisi = app(PengisiLaporan::class);
        $this->assertSame(['catatan' => 1], $pengisi->daftar(null, 'catatan'));
        $this->assertSame(['ok' => 0, 'exists' => 1, 'gagal' => 0, 'sisa' => 0], $pengisi->kerjakan(20));
        $this->assertSame([1, $baris], [DB::table('fs_notes')->count(), DB::table('fs_source_lines')->pluck('id')->all()]);
        $this->assertSame(['catatan' => 0], $pengisi->daftar(null, 'catatan'));
    }

    /** Ubah semua xml di dalam satu xlsx, untuk meniru program lain yang menyimpannya. */
    private function ubah(string $jalur, callable $ganti): string
    {
        $zip = new \ZipArchive();
        $zip->open($jalur);
        foreach (range(0, $zip->numFiles - 1) as $i) {
            $nama = $zip->getNameIndex($i);
            $zip->addFromString($nama, $ganti($zip->getFromName($nama), $nama));
        }
        $zip->close();

        return $jalur;
    }

    /** Berkas bernama emiten lain (UNTR 2Q25 dari berkas CDIA) tidak menggantikan laporan yang benar, dan laporan yang benar bisa masuk sesudahnya. */
    public function test_berkas_emiten_lain_tidak_menggantikan_laporan_yang_benar(): void
    {
        $layanan = app(DynamicFinancialStatementService::class);
        $masuk = fn (string $berkas, array $isi, int $tahun, string $periode, bool $jangan = false) => $layanan->ingestXlsx($this->xlsx($berkas . count($isi) . $tahun . $periode, $this->info($tahun, $periode), $isi), $berkas, null, true, null, $jangan);
        $tayang = fn () => DB::table('fs_filings as f')->join('fs_source_documents as d', 'd.id', '=', 'f.source_document_id')->where('f.is_current_published', true)->where('f.quarter', 'Q2')->pluck('d.original_filename')->all();
        $lain = array_map(fn ($baris) => array_map(fn ($r) => [$r[0], $r[1], ...array_map(fn ($v) => $v * 1.7, array_slice($r, 2))], $baris), $this->isiFile(1.3));
        $this->masukkan(2025, 'I', $this->isiFile(1));

        $salah = $masuk('FinancialStatement-2025-III-CDIA.xlsx', $lain, 2025, 'II');
        $this->assertStringContainsString('sampulnya UJIX', $salah['message'] ?? '');
        $this->assertSame([$salah['filing_id']], \App\Services\LaporanKeuangan\LaporanTertukar::ditahan('UJIX'));
        // Penarik otomatis tidak boleh menimpa yang sudah ada, kecuali yang ada itu ternyata milik emiten lain.
        $masuk('FinancialStatement-2025-II-UJIX.xlsx', $this->isiFile(1.1), 2025, 'II', true);
        $this->assertSame(['FinancialStatement-2025-II-UJIX.xlsx'], $tayang());
        $lain['1210000'][2][2] = 51;
        $masuk('FinancialStatement-2025-III-MYOH.xlsx', $lain, 2025, 'II');
        $this->assertSame(['FinancialStatement-2025-II-UJIX.xlsx'], $tayang());
        // Namanya salah tapi pembandingnya cocok: dipakai.
        $masuk('FinancialStatement-2025-III-SGER.xlsx', $this->isiFile(1.2), 2025, 'II');
        $this->assertSame(['FinancialStatement-2025-III-SGER.xlsx'], $tayang());
    }

    public function test_xlsx_dengan_bentuk_lain_tetap_terbaca_dan_yang_dulu_ditolak_diulang_sekali(): void
    {
        config(['services.laporan_keuangan.folder_drive' => '', 'services.laporan_keuangan.sisa_disk_gb' => 0]);
        $layanan = app(DynamicFinancialStatementService::class);
        $bentuk = [
            'strict' => fn ($x) => str_replace(['http://schemas.openxmlformats.org/spreadsheetml/2006/main', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships'],
                ['http://purl.oclc.org/ooxml/spreadsheetml/main', 'http://purl.oclc.org/ooxml/officeDocument/relationships'], $x),
            'alamat penuh' => fn ($x) => str_replace('Target="worksheets/', 'Target="/xl/worksheets/', $x),
            'spasi di nama' => fn ($x) => preg_replace('/sheet name="(\d+)"/', 'sheet name="$1 "', $x),
            'nama tab diganti' => fn ($x, $nama) => str_ends_with($nama, 'workbook.xml') ? preg_replace('/sheet name="\d(\d+)"/', 'sheet name="Lembar $1"', $x)
                : preg_replace_callback('/<sheetData>/', fn () => '<sheetData><row r="1"><c r="A1" t="inlineStr"><is><t>[' . ['sheet1' => '1000000', 'sheet2' => '1210000', 'sheet3' => '1312000', 'sheet4' => '1510000'][basename($nama, '.xml')] . '] Judul</t></is></c></row>', $x),
        ];
        foreach (array_keys($bentuk) as $i => $nama) {
            $jalur = $this->ubah($this->xlsx("bentuk{$i}.xlsx", $this->info(2020 + $i, 'I'), $this->isiFile(1)), $bentuk[$nama]);
            $this->assertSame('ok', $layanan->ingestXlsx($jalur, 'FinancialStatement-' . (2020 + $i) . '-I-UJIX.xlsx', null, true)['status'], $nama);
        }
        $this->assertSame([100e6, 100e6, 100e6, 100e6, 80e6], array_values(array_filter($this->baris('kumulatif', 'income')[1]['penjualan_dan_pendapatan_usaha']['nilai'])));

        $asing = $this->ubah($this->xlsx('asing.xlsx', $this->info(2026, 'I'), $this->isiFile(1)), fn ($x) => preg_replace('/sheet name="(\d+)"/', 'sheet name="Rasio $1"', $x));
        DB::table('fs_fill_items')->insert(['sumber' => 'unggahan', 'kunci' => $asing, 'nama_file' => 'FinancialStatement-2026-I-UJIX.xlsx', 'kode' => 'UJIX', 'status' => 'gagal', 'percobaan' => 3, 'pesan' => 'Sheet [1000000] metadata not found']);
        app(PengisiLaporan::class)->kerjakan(30);
        app(PengisiLaporan::class)->kerjakan(30);
        $sesudah = DB::table('fs_fill_items')->first();
        $this->assertSame(['gagal', 1], [$sesudah->status, (int) $sesudah->percobaan]);
        $this->assertStringContainsString('Isi filenya: Rasio 1000000, Rasio 1210000', $sesudah->pesan);
    }

    public function test_arsip_rusak_tidak_menghentikan_antrean(): void
    {
        Storage::fake('s3');
        Storage::disk('s3')->put('rusak.zip', 'bukan zip');
        $this->expectExceptionMessage('Arsip zip tidak terbaca.');
        (new \App\Services\LaporanKeuangan\ArsipJauh(Storage::disk('s3'), 'rusak.zip'))->isi();
    }

    public function test_pengisian_berhenti_sendiri_kalau_ruang_server_tidak_cukup(): void
    {
        config(['services.laporan_keuangan.folder_drive' => '', 'filesystems.disks.s3.key' => null]);
        Storage::disk('local')->makeDirectory('financial-ratios-uploads');
        copy($this->xlsx('satu.xlsx', $this->info(2026, 'I'), $this->isiFile(1)), Storage::disk('local')->path('financial-ratios-uploads/FinancialStatement-2026-I-UJIX.xlsx'));
        $pengisi = app(PengisiLaporan::class);
        $pengisi->daftar();

        config(['services.laporan_keuangan.sisa_disk_gb' => 1e9]);
        $hasil = $pengisi->kerjakan(20);
        $this->assertStringContainsString('sisa disk', $hasil['berhenti']);
        $this->assertSame([0, 1], [DB::table('fs_filings')->count(), $hasil['sisa']]);
        $this->withoutMiddleware()->getJson('/api/terminal/laporan-keuangan/UJIX')->assertJson(['ada_xlsx' => false, 'sedang_dimasukkan' => true])->assertJsonMissingPath('catatan_admin');

        config(['services.laporan_keuangan.sisa_disk_gb' => 0]);
        $this->assertSame(1, $pengisi->kerjakan(20)['ok'], 'lanjut sendiri begitu ruangnya ada');
        $this->assertNull($pengisi->sebabBerhenti());
        $this->assertSame('financial-ratios-uploads/FinancialStatement-2026-I-UJIX.xlsx', DB::table('fs_source_documents')->value('storage_uri'), 'unggahan admin tidak disalin dua kali');

        config(['services.laporan_keuangan.jatah_gb' => 0]);
        $this->assertStringContainsString('jatahnya', $pengisi->alasanBerhenti());
    }

    public function test_pembulatan_yang_salah_tulis_dan_laba_per_saham_yang_ikut_dibagi_diluruskan(): void
    {
        // Satu juta saham: laba 30 juta, laba per saham 30.
        $this->masukkan(2025, 'Tahunan', $this->isiFile(1000, 30000, 1e6)); // mengaku jutaan padahal sudah rupiah penuh
        $this->masukkan(2026, 'I', $this->isiFile(1000, 0.03)); // laba per saham ikut dibagi sejuta
        $this->masukkan(2026, 'II', $this->isiFile(2000, 60000));
        [, $laba] = $this->baris('kumulatif', 'income');
        $this->assertSame([200000e6, 100000e6, 100000e6], array_slice($laba['penjualan_dan_pendapatan_usaha']['nilai'], 0, 3));
        $this->assertSame([60000.0, 30000.0, 30000.0], array_slice($laba['laba_rugi_per_saham_dasar']['nilai'], 0, 3));
    }

    public function test_laba_per_saham_yang_ditulis_per_seribu_saham_dicocokkan_dengan_saham_beredar(): void
    {
        Schema::dropIfExists('stock_prices');
        Schema::create('stock_prices', function ($t) {
            $t->string('kode');
            $t->date('date');
            $t->decimal('close', 15, 2)->nullable();
            $t->bigInteger('listed_shares')->nullable();
        });
        $kode = DB::table('fs_filings')->value('kode');
        $this->masukkan(2026, 'II', $this->isiFile(2000, 60000));
        $kode ??= DB::table('fs_filings')->value('kode');
        $eps = function (int $saham) use ($kode) {
            DB::table('stock_prices')->delete();
            DB::table('stock_prices')->insert(['kode' => $kode, 'date' => '2026-12-29', 'close' => 100, 'listed_shares' => $saham]);
            \Illuminate\Support\Facades\Cache::flush();

            return $this->baris('kumulatif', 'income')[1]['laba_rugi_per_saham_dasar']['nilai'][0];
        };
        $laba = $this->baris('kumulatif', 'income')[1]['laba_rugi_yang_dapat_diatribusikan_ke_entitas_induk']['nilai'][0];
        $pas = (int) round($laba / 60000);
        $this->assertSame(60000.0, (float) $eps($pas));
        $this->assertSame(60.0, (float) $eps($pas * 1000));
        $this->assertSame(60000.0, (float) $eps($pas * 40), 'selisih yang bukan kelipatan 1.000 dibiarkan');
    }

    public function test_pengali_laba_per_saham_hanya_untuk_kelipatan_seribu_yang_jelas(): void
    {
        $p = fn (...$x) => \App\Services\LaporanKeuangan\LabaPerSaham::pengali(...$x);
        $this->assertSame(0.001, $p(3625.0, 1.33e12, 371e9), 'BUMI menulisnya per 1.000 saham');
        $this->assertSame(0.001, $p(32684.03, 2.405e12, 371335392068.0), 'BUMI 2021: sahamnya waktu itu seperlima sekarang');
        $this->assertSame(1.0, $p(30.0, 1.0e12, 1.0e12), 'saham bertambah 30 kali masih mungkin');
        $this->assertSame(1.0, $p(0.81, 1.12e9, 1.375e9));
        $this->assertSame(1.0, $p(100.0, 1.0e12, 1.0e9), 'beda 10 kali bisa karena pemecahan saham');
        $this->assertSame(1.0, $p(-5.0, 1.0e12, 1.0e9));
        $this->assertSame(1.0, $p(5.0, null, 1.0e9));
        $this->assertSame(1.0, $p(5.0, 1.0e12, 0.0));
    }

    public function test_sel_kosong_diisi_dari_laporan_berikutnya_hanya_kalau_jumlahnya_pas(): void
    {
        $lama = $this->isiFile(1);
        unset($lama['1210000'][2][2], $lama['1312000'][0][2]); // kas dan penjualan kosong, jumlahnya tetap terisi
        $this->masukkan(2025, 'Tahunan', $lama);
        $baru = $this->isiFile(2);
        $baru['1210000'] = array_map(fn ($b) => isset($b[2]) ? [$b[0], $b[1], $b[2], $b[2] / 2] : $b, $baru['1210000']);
        $baru['1312000'] = array_map(fn ($b) => isset($b[2]) ? [$b[0], $b[1], $b[2], $b[2] / 2] : $b, $baru['1312000']);
        $this->masukkan(2026, 'Tahunan', $baru);
        [, $neraca, $l] = $this->baris('tahunan', 'balance');
        $this->assertSame([80e6, 40e6], array_slice($neraca['kas_dan_setara_kas']['nilai'], 0, 2));
        $this->assertSame('FinancialStatement-2026-Tahunan-UJIX.xlsx', $l['periode'][1]['tambalan']);
        $this->assertArrayNotHasKey('tambalan', $l['periode'][0]);

        // Jumlahnya berbeda di kedua file (disajikan ulang): dibiarkan kosong dan periodenya ditandai tidak pas.
        DB::table('fs_fact_values')->where('is_comparative', true)->where('raw_numeric', 50)->update(['raw_numeric' => 51]);
        DB::table('fs_filings')->update(['updated_at' => now()->addMinute()]);
        [, $neraca, $l] = $this->baris('tahunan', 'balance');
        $this->assertSame([80e6, null], array_slice($neraca['kas_dan_setara_kas']['nilai'], 0, 2));
        $this->assertContains('Jumlah aset lancar', $l['periode'][1]['tidak_pas']);
    }

    public function test_file_yang_sama_tidak_dobel_dan_data_pembaca_lama_tetap_terbaca_lalu_diisi_ulang(): void
    {
        $this->masukkan(2026, 'I', $this->isiFile(1));
        $this->assertSame('exists', $this->masukkan(2026, 'I', $this->isiFile(1))['status']);
        [, $sebelum] = $this->baris('kumulatif', 'income');

        // Bentuk yang ditinggalkan pembaca lama: tanpa pembanding, kunci tanpa pembeda, angka "margin" tidak dikalikan.
        DB::table('fs_fact_values')->where('is_comparative', true)->delete();
        DB::table('fs_source_lines')->update(['account_identity_id' => null, 'parent_line_id' => null]);
        DB::table('fs_filing_sheets')->update(['parse_status' => 'PARSED']);
        DB::table('fs_filings')->update(['updated_at' => now()->addMinute()]);
        [$periode, $lama] = $this->baris('kumulatif', 'income');
        $this->assertSame(['3M 2026'], $periode);
        $this->assertSame(array_map(fn ($r) => $r['nilai'][0], $sebelum), array_map(fn ($r) => $r['nilai'][0], $lama));

        $pengisi = app(PengisiLaporan::class);
        config(['services.laporan_keuangan.folder_drive' => '', 'filesystems.disks.s3.key' => null]);
        $this->assertSame(1, $pengisi->daftar()['dokumen']);
        $this->assertSame(1, $pengisi->kerjakan(20)['ok']);
        $this->assertSame([1, 1, 3], [DB::table('fs_source_documents')->count(), DB::table('fs_filings')->count(), DB::table('fs_filing_sheets')->where('parse_status', 'PARSED_V2')->count()]);
        $this->assertSame(['3M 2026', '3M 2025'], $this->baris('kumulatif', 'income')[0]);
    }

    public function test_pengisian_dari_unggahan_dan_arsip_tidak_menimpa_laporan_yang_sudah_tayang(): void
    {
        Storage::fake('s3');
        config(['services.laporan_keuangan.folder_drive' => '', 'filesystems.disks.s3.key' => 'uji', 'filesystems.disks.s3.bucket' => 'uji']);
        $this->masukkan(2026, 'II', $this->isiFile(3, 75));
        Storage::disk('local')->makeDirectory('financial-ratios-uploads');
        copy($this->xlsx('satu.xlsx', $this->info(2026, 'I'), $this->isiFile(1)), Storage::disk('local')->path('financial-ratios-uploads/FinancialStatement-2026-I-UJIX.xlsx'));
        $zip = new \ZipArchive();
        $zip->open("{$this->folder}/arsip.zip", \ZipArchive::CREATE);
        $zip->addFile($this->xlsx('beda.xlsx', $this->info(2026, 'II'), $this->isiFile(9)), 'aB3dEfGhIjKlMnOpQrStUvWxYz0123456789abcd.xlsx');
        $zip->addFile($this->xlsx('lama.xlsx', $this->info(2025, 'Tahunan'), $this->isiFile(2)), 'zB3dEfGhIjKlMnOpQrStUvWxYz0123456789abcd.xlsx');
        $zip->addFromString('rasio.xlsx', 'bukan laporan');
        $zip->close();
        Storage::disk('s3')->put('backups/financial-uploads/arsip.zip', file_get_contents("{$this->folder}/arsip.zip"));

        $this->artisan('fs:isi', ['--daftar' => true, '--detik' => 30])->assertSuccessful();
        $this->artisan('fs:isi', ['--daftar' => true, '--detik' => 30])->assertSuccessful();

        [$periode, $laba, $l] = $this->baris('kumulatif', 'income');
        $this->assertSame(['6M 2026', '3M 2026', '12M 2025'], array_slice($periode, 0, 3));
        $this->assertSame([300e6, 100e6, 200e6], array_slice($laba['penjualan_dan_pendapatan_usaha']['nilai'], 0, 3), 'angka 2Q26 yang sudah tayang tidak diganti isi arsip');
        $this->assertSame('FinancialStatement-2025-Tahunan-UJIX.xlsx', $l['periode'][2]['file']);
        $this->assertSame(4, DB::table('fs_filings')->count());
        $this->assertSame('2 masuk antrean, 1 dilewati', DB::table('fs_fill_items')->where('sumber', 'r2')->value('pesan'));
        $this->assertSame(['selesai'], DB::table('fs_fill_items')->distinct()->pluck('status')->all());
    }

    public function test_xlsx_yang_disimpan_server_berakhiran_zip_ikut_dimasukkan(): void
    {
        config(['services.laporan_keuangan.folder_drive' => '', 'services.laporan_keuangan.sisa_disk_gb' => 0, 'filesystems.disks.s3.key' => 'x', 'filesystems.disks.s3.bucket' => 'x']);
        Storage::fake('s3');
        Schema::create('financial_ratio_uploads', function ($t) {
            $t->id();
            $t->string('filename');
            $t->string('file_path');
        });
        [$satu, $dua] = ['aB3dEfGhIjKlMnOpQrStUvWxYz0123456789abcd.zip', 'zB3dEfGhIjKlMnOpQrStUvWxYz0123456789abcd.zip'];
        foreach (['I' => $satu, 'II' => $dua] as $q => $nama) {
            DB::table('financial_ratio_uploads')->insert(['filename' => "FinancialStatement-2026-{$q}-UJIX.xlsx", 'file_path' => "financial-ratios-uploads/{$nama}"]);
        }
        // 1Q26 masih di server, 2Q26 sudah dipindah ke arsip yang pernah dibuka versi lama.
        Storage::disk('local')->makeDirectory('financial-ratios-uploads');
        copy($this->xlsx('satu.xlsx', $this->info(2026, 'I'), $this->isiFile(1)), Storage::disk('local')->path("financial-ratios-uploads/{$satu}"));
        $zip = new \ZipArchive();
        $zip->open("{$this->folder}/arsip.zip", \ZipArchive::CREATE);
        $zip->addFile($this->xlsx('dua.xlsx', $this->info(2026, 'II'), $this->isiFile(3)), $dua);
        $zip->addFromString('catatan.txt', 'bukan laporan');
        $zip->close();
        Storage::disk('s3')->put('backups/financial-uploads/arsip.zip', file_get_contents("{$this->folder}/arsip.zip"));
        DB::table('fs_fill_items')->insert(['sumber' => 'r2', 'kunci' => 'backups/financial-uploads/arsip.zip', 'nama_file' => 'arsip.zip', 'status' => 'selesai', 'pesan' => '0 baru, 0 sudah ada, 0 bukan laporan keuangan atau gagal']);

        $pengisi = app(PengisiLaporan::class);
        $pengisi->daftar();
        $pengisi->kerjakan(30);
        $this->assertSame(['6M 2026', '3M 2026'], array_slice($this->baris('kumulatif', 'income')[0], 0, 2));
        $this->assertSame('1 masuk antrean, 1 dilewati', DB::table('fs_fill_items')->where('sumber', 'r2')->value('pesan'));
        $pengisi->daftar();
        $this->assertSame(0, $pengisi->sisa(), 'arsipnya tidak dibuka berulang kali');
    }

    public function test_status_menghitung_laporan_antrean_dan_file_tanpa_mengubah_apa_pun(): void
    {
        config(['services.laporan_keuangan.sisa_disk_gb' => 0]);
        $pengisi = app(PengisiLaporan::class);
        $kosong = ['emiten_tayang' => 0, 'laporan_tayang' => 0, 'mata_uang' => [], 'antrean' => [], 'file_unggahan' => ['semua' => 0, 'laporan_keuangan' => 0], 'terakhir_dikerjakan' => null, 'berhenti' => null];
        $this->assertSame($kosong, $pengisi->ringkas(), 'server yang pengisiannya belum pernah jalan');

        $this->masukkan(2025, 'Tahunan', $this->isiFile(2), $this->info(2025, 'Tahunan', 'Ribuan / In Thousand', 'Dollar Amerika / USD'));
        $this->masukkan(2026, 'I', $this->isiFile(1), $this->info(2026, 'I', 'Ribuan / In Thousand', 'Dollar Amerika / USD'));
        DB::table('fs_fill_items')->insert(['sumber' => 'drive', 'kunci' => 'x', 'nama_file' => 'x', 'kode' => 'LAIN', 'status' => 'menunggu']);
        Storage::disk('local')->makeDirectory('financial-ratios-uploads');
        foreach (['FinancialStatement-2026-I-UJIX.xlsx', 'aB3dEfGhIjKlMnOp.zip', 'catatan.txt'] as $nama) {
            Storage::disk('local')->put("financial-ratios-uploads/{$nama}", 'x');
        }
        $this->artisan('fs:isi', ['--status' => true])->expectsOutputToContain('"emiten_tayang":1,"laporan_tayang":2,"mata_uang":{"USD":1},"antrean":{"drive":{"menunggu":1}},"file_unggahan":{"semua":2,"laporan_keuangan":1}')->assertSuccessful();
        $this->artisan('fs:isi', ['--status' => true, '--kode' => 'lain'])->expectsOutputToContain('"emiten_tayang":0,"laporan_tayang":0,"mata_uang":[],"antrean":{"drive":{"menunggu":1}},"file_unggahan":{"semua":2,"laporan_keuangan":0}')->assertSuccessful();
        $this->assertSame(['menunggu', 0], [DB::table('fs_fill_items')->value('status'), (int) DB::table('fs_fill_items')->value('percobaan')]);
    }

    public function test_dolar_dikonversi_dengan_kurs_penutupan_dan_rata_rata(): void
    {
        $this->masukkan(2026, 'I', $this->isiFile(1), $this->info(2026, 'I', 'Ribuan / In Thousand', 'Dollar Amerika / USD'));
        [, $asli] = $this->baris('kumulatif', 'income');
        [, $rupiah, $l] = $this->baris('kumulatif', 'income', 'IDR');
        $kurs = $l['periode'][0]['kurs'];
        $this->assertSame(100e3, $asli['penjualan_dan_pendapatan_usaha']['nilai'][0]);
        $this->assertEqualsWithDelta(100e3 * $kurs, $rupiah['penjualan_dan_pendapatan_usaha']['nilai'][0], 1);
        $this->assertTrue($l['periode'][0]['kurs_bawaan'], 'tabel kurs belum terisi, jadi kursnya disebut kurs bawaan');
        $this->assertSame([], app(PembacaLaporan::class)->ambil('UJIX', 'kumulatif')['kurs'], 'kurs perkiraan tidak dipakai diagram');
        $this->assertArrayNotHasKey('kurs', app(PembacaLaporan::class)->ambil('UJIX', 'kumulatif', 'IDR'));
    }

    public function test_emiten_tanpa_xlsx_dijawab_apa_adanya_dan_alamatnya_hanya_untuk_pelanggan(): void
    {
        $this->assertSame(['kode' => 'KOSONG', 'ada_xlsx' => false, 'periode' => 'tahunan'], app(PembacaLaporan::class)->ambil('kosong'));
        $this->getJson('/api/terminal/laporan-keuangan/UJIX')->assertUnauthorized();
        $this->assertContains('premium:terminal', app('router')->getRoutes()->getByName('terminal.laporan-keuangan')->gatherMiddleware());

        DB::table('fs_fill_items')->insert(['sumber' => 'drive', 'kunci' => 'x', 'nama_file' => 'x', 'kode' => 'UJIX', 'status' => 'menunggu']);
        $this->withoutMiddleware()->getJson('/api/terminal/laporan-keuangan/ujix')->assertOk()->assertJson(['kode' => 'UJIX', 'ada_xlsx' => false, 'sedang_dimasukkan' => true]);
        $this->masukkan(2026, 'I', $this->isiFile(1));
        $this->getJson('/api/terminal/laporan-keuangan/UJIX?periode=kumulatif&mata_uang=usd')->assertOk()->assertJson(['ada_xlsx' => true, 'mata_uang' => 'USD', 'mata_uang_asli' => 'IDR', 'terakhir' => '1Q26']);
    }

    public function test_baris_pengurang_dikenali_dari_namanya(): void
    {
        foreach (['Beban bunga' => true, 'Pendapatan (beban) pajak' => false, 'Klaim reasuransi' => false, 'Premi reasuransi' => true] as $nama => $ya) {
            $this->assertSame($ya, SusunanBaris::mengurangi('income', $nama), $nama);
        }
        foreach (['Pembayaran pinjaman bank' => true, 'Penerimaan (pengeluaran) kas lainnya dari aktivitas operasi' => false] as $nama => $ya) {
            $this->assertSame($ya, SusunanBaris::mengurangi('cashflow', $nama), $nama);
        }
    }
}

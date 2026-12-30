<?php

namespace Tests\Unit\Terminal;

use App\Services\LaporanKeuangan\RincianPendapatan;
use PHPUnit\Framework\TestCase;

class RincianPendapatanTest extends TestCase
{
    private function jenis(array $baris, float $pendapatan): array
    {
        return RincianPendapatan::susun(['pendapatan_jenis' => ['lembar' => '3617000', 'berjalan' => $baris, 'pembanding' => []]], ['penjualan_dan_pendapatan_usaha' => $pendapatan]);
    }

    public function test_baris_rinci_dipakai_dan_kategorinya_tidak_dihitung_dua_kali(): void
    {
        $r = $this->jenis([[7, 'Pendapatan dari jasa 1', 'Sewa menara', 60], [8, 'Pendapatan dari jasa 2', 'Fiber', 30], [18, 'Pendapatan dari jasa', null, 90], [19, 'Pendapatan dari produk 1', 'Batubara', 10], [30, 'Pendapatan dari produk', null, 10], [31, 'Tipe pendapatan', null, 100]], 100);
        $this->assertSame(['cocok', ['Sewa menara', 'Fiber', 'Batubara'], 100.0], [$r['hasil'], array_column($r['jenis'], 'nama'), $r['total']]);
    }

    public function test_kategori_dipakai_kalau_rinciannya_kosong_atau_tanpa_nama(): void
    {
        $r = $this->jenis([[18, 'Pendapatan dari jasa', null, 40], [19, 'Pendapatan dari produk 1', null, 35], [20, 'Pendapatan dari produk 2', null, 25], [30, 'Pendapatan dari produk', null, 60], [31, 'Tipe pendapatan', null, 100]], 100);
        $this->assertSame(['cocok', [['nama' => 'Pendapatan dari jasa', 'nilai' => 40.0], ['nama' => 'Pendapatan dari produk', 'nilai' => 60.0]]], [$r['hasil'], $r['jenis']]);
    }

    public function test_jumlah_yang_tidak_sama_dan_lembar_kosong_ditandai(): void
    {
        $this->assertSame('jumlahnya beda', $this->jenis([[7, 'Pendapatan dari jasa 1', 'A', 60]], 100)['hasil']);
        $this->assertSame('lembar kosong', $this->jenis([], 100)['hasil']);
        $this->assertSame('tidak ada lembarnya', RincianPendapatan::susun([], ['pendapatan_dari_premi_asuransi' => 5.0])['hasil']);
    }

    public function test_bank_memakai_pendapatan_bunga_menurut_jenis(): void
    {
        $r = RincianPendapatan::susun(['pendapatan_bunga' => ['lembar' => '4631100', 'berjalan' => [[7, 'Kredit yang diberikan', null, 70], [12, 'Lain-lain', null, 20], [13, 'Subjumlah pendapatan bunga', null, 90], [20, 'Lain-lain', null, 10], [21, 'Subjumlah pendapatan syariah', null, 10], [22, 'Jumlah pendapatan bunga dan syariah', null, 100]], 'pembanding' => []]],
            ['pendapatan_bunga' => 90.0, 'pendapatan_pengelolaan_dana_oleh_bank_sebagai_mudharib' => 10.0]);
        $this->assertSame(['cocok', ['Kredit yang diberikan', 'Pendapatan bunga lainnya', 'Pendapatan syariah lainnya']], [$r['hasil'], array_column($r['jenis'], 'nama')]);
    }

    public function test_kolom_pembanding_dicocokkan_dengan_pendapatan_tahun_lalu(): void
    {
        $catatan = ['pendapatan_jenis' => ['lembar' => '3617000', 'berjalan' => [[7, 'Pendapatan dari jasa 1', 'Jasa', 60], [8, 'Pendapatan dari jasa 2', 'Baru', 40]], 'pembanding' => [[7, 'Pendapatan dari jasa 1', 'Jasa', 80]]], 'lain' => ['3999000' => 'Other income']];
        $r = RincianPendapatan::pembanding($catatan, ['penjualan_dan_pendapatan_usaha' => 80.0]);
        $this->assertSame(['cocok', [['nama' => 'Jasa', 'nilai' => 80.0]]], [$r['hasil'], $r['jenis']]);
        $this->assertSame('jumlahnya beda', RincianPendapatan::pembanding($catatan, ['penjualan_dan_pendapatan_usaha' => 100.0])['hasil']);
        $this->assertSame('pendapatan tidak ada', RincianPendapatan::pembanding($catatan, [])['hasil']);
    }
}

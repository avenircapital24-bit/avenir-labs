<?php

namespace Tests\Unit\Services;

use App\Services\Ownership\UboDariLbre;
use PHPUnit\Framework\TestCase;

/** Semua nama di sini karangan. */
class UboDariLbreTest extends TestCase
{
    private static function ubo(string $nama, ?string $lewat, string $persen): array
    {
        return ['nama' => $nama, 'alamat' => 'Jl. Rahasia 1, 3171000000000001', 'langsung' => $lewat ? 'Tidak' : 'Ya', 'pemegangLangsung' => (string) $lewat, 'kepemilikan' => $persen];
    }

    private static function hitung(array $laporan, array $pemegang, string $kode = 'AAAA', array $anak = []): ?array
    {
        $nama = ['AAAA' => 'PT Alfa Karangan Tbk', 'BBBB' => 'PT Beta Karangan Tbk'];

        return (new UboDariLbre($laporan, $nama, $pemegang, $anak))->untuk($kode);
    }

    public function test_porsi_dihitung_per_pemegang_sekali_dan_alamat_tidak_ikut(): void
    {
        $r = self::hitung(['2026-11' => ['AAAA' => ['ubo' => [
            self::ubo('Budi Karangan', 'PT Satu Karangan', '40%'), self::ubo('Citra Karangan', 'PT Satu Karangan', '40%'),
            self::ubo('Budi Karangan', null, '5%'),
        ]]]], ['AAAA' => [['n' => 'SATU KARANGAN PT', 'p' => 40.0], ['n' => 'BUDI KARANGAN', 'p' => 5.0]]]);

        $this->assertSame('2026-11', $r['periode']);
        $this->assertSame(['Budi Karangan', 'Citra Karangan'], array_column($r['ubo'], 'nama'));
        $this->assertEqualsWithDelta(45.0, $r['porsi'], 0.001);
        $this->assertCount(2, $r['jalur']);
        $this->assertStringNotContainsString('Rahasia', json_encode($r));
        $this->assertStringNotContainsString('3171', json_encode($r));
    }

    public function test_rantai_lewat_emiten_induk_disambung_dan_ditandai_simpulan(): void
    {
        $r = self::hitung(['2026-11' => [
            'AAAA' => ['ubo' => [self::ubo('Budi Karangan', 'PT Beta Karangan Tbk', '60%')]],
            'BBBB' => ['ubo' => [self::ubo('Budi Karangan', null, '70%')]],
        ]], ['AAAA' => [['n' => 'BETA KARANGAN TBK, PT', 'p' => 60.0]], 'BBBB' => [['n' => 'BUDI KARANGAN', 'p' => 70.0]]]);

        $this->assertEqualsWithDelta(60.0, $r['porsi'], 0.001, 'porsi kendali tidak dikalikan dan tidak dijumlah berlapis');
        $simpul = $r['jalur'][0]['simpul'];
        $this->assertSame('BBBB', $simpul[0]['kode']);
        $this->assertStringContainsString('BBBB', json_encode($simpul), 'sumber sambungannya disebut');
        $this->assertSame('Budi Karangan', $r['jalur'][0]['ubo'][0]['nama']);
    }

    public function test_angka_yang_tidak_ada_di_daftar_pemegang_tidak_dihitung(): void
    {
        $r = self::hitung(['2026-11' => ['AAAA' => ['ubo' => [self::ubo('Budi Karangan', 'PT Jauh Karangan', '99%')],
            'big' => [['nama' => 'PT Lain Sekali', 'nowPct' => 80.0, 'pengendali' => true, 'afiliasi' => false]]]]],
            ['AAAA' => [['n' => 'LAIN SEKALI PT', 'p' => 80.0]]]);

        $this->assertNull($r['porsi']);
        $this->assertStringContainsString('tidak dihitung', $r['jalur'][0]['catatan']);
        $this->assertEqualsWithDelta(80.0, $r['lepas']['persen'], 0.001);
    }

    public function test_pte_ltd_dan_sdn_bhd_perusahaan_berbeda(): void
    {
        $r = self::hitung(['2026-11' => ['AAAA' => ['ubo' => [
            self::ubo('Budi Karangan', 'Karangan Holdings (Pte) Ltd.', '28,85%'), self::ubo('Budi Karangan', 'Karangan Holdings Sdn Bhd', '28,85%'),
        ]]]], ['AAAA' => [['n' => 'KARANGAN HOLDINGS SDN BHD', 'p' => 28.85], ['n' => 'KARANGAN HOLDINGS PRIVATE LIMITED', 'p' => 28.85]]]);

        $this->assertCount(2, $r['jalur']);
        $this->assertEqualsWithDelta(57.7, $r['porsi'], 0.001);
    }

    public function test_rekening_nasabah_di_broker_tidak_dihitung_seluruh_brokernya(): void
    {
        $r = self::hitung(['2026-11' => ['AAAA' => ['ubo' => [self::ubo('Budi Karangan', 'Broker Karangan Pte Ltd A/C Induk Karangan Pte Ltd', '27,66')]]]],
            ['AAAA' => [['n' => 'BROKER KARANGAN PRIVATE LIMITED', 'p' => 31.51]]]);
        $this->assertNull($r['porsi']);
    }

    public function test_sdn_bhd_tidak_disambung_ke_private_limited_yang_senama(): void
    {
        $laporan = ['2026-11' => ['AAAA' => ['ubo' => [self::ubo('Budi Karangan', 'Karangan Jaya Sdn Bhd', '28,85')]]]];
        $this->assertNull(self::hitung($laporan, ['AAAA' => [['n' => 'KARANGAN JAYA PRIVATE LIMITED', 'p' => 40.0]]])['porsi']);
        // Tanpa bentuk badan, namanya masih boleh dianggap sama.
        $this->assertEqualsWithDelta(28.85, self::hitung($laporan, ['AAAA' => [['n' => 'KARANGAN JAYA', 'p' => 28.85]]])['porsi'], 0.001);
    }

    public function test_ejaan_beda_dengan_porsi_kecil_yang_sama(): void
    {
        $ksei = ['AAAA' => [['n' => 'ADI KARYONO', 'p' => 1.35], ['n' => 'CITRA LAIN', 'p' => 2.4]]];
        $r = self::hitung(['2026-11' => ['AAAA' => ['ubo' => [self::ubo('Adi Kariyono', null, '1,35')]]]], $ksei);
        $this->assertEqualsWithDelta(1.35, $r['porsi'], 0.001);

        $r = self::hitung(['2026-11' => ['AAAA' => ['ubo' => [self::ubo('Dewi Berbeda', null, '1,35')]]]], $ksei);
        $this->assertNull($r['porsi'], 'porsi sama saja tidak cukup');
        $this->assertStringContainsString('tidak ketemu', $r['jalur'][0]['catatan']);
    }

    public function test_isian_rujukan_bukan_nama_orang(): void
    {
        $laporan = ['2026-11' => ['AAAA' => ['ubo' => [self::ubo('Mohon merujuk pada bagian Informasi Lain', null, '-')],
            'big' => [['nama' => 'PT Satu Karangan', 'nowPct' => 75.0, 'pengendali' => true, 'afiliasi' => false]]]]];
        $r = self::hitung($laporan, ['AAAA' => [['n' => 'SATU KARANGAN PT', 'p' => 75.0]]]);

        $this->assertSame([], $r['ubo']);
        $this->assertTrue($r['rujukan']);
        $this->assertSame('pengendali', $r['jalur'][0]['jenis']);
        $this->assertNull(self::hitung(['2026-11' => ['AAAA' => ['ubo' => [self::ubo('Masyarakat', null, '')]]]], []));
        $this->assertNull(self::hitung([], []));
    }

    public function test_grup_hanya_dari_yang_terkendali(): void
    {
        $peta = [['label' => 'Grup Satu', 'issuers' => [['t' => 'AAAA', 'jenis' => 'Terkendali', 'p' => 60]]],
            ['label' => 'Grup Dua', 'issuers' => [['t' => 'AAAA', 'jenis' => 'Minoritas', 'p' => 5]]]];

        $this->assertSame('Grup Satu', UboDariLbre::grup($peta, 'AAAA'));
        $this->assertNull(UboDariLbre::grup($peta, 'BBBB'));
    }
}

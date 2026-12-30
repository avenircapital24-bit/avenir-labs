<?php

namespace Tests\Unit;

use App\Services\Pasar\PemegangBawaan;
use Tests\TestCase;

/** Dites ke berkas KSEI yang ikut di kode, karena kesalahan kolomnya cuma ada di sana */
class PemegangBawaanTest extends TestCase
{
    private function lembar(string $kode): array
    {
        return array_column((new PemegangBawaan)->untuk($kode)['holders'], 's', 'n');
    }

    public function test_dibaca_apa_adanya_dengan_tanggalnya(): void
    {
        $x = (new PemegangBawaan)->untuk('BBCA');
        $this->assertSame('2026-05-29', $x['asof']);
        $this->assertSame(['n' => 'Dwimuria Investama Andalan', 'p' => 54.94, 's' => 67729950000, 'c' => 'Corporate', 'f' => 0], $x['holders'][0]);
        $this->assertSame(1, end($x['holders'])['f']);
        $this->assertNull((new PemegangBawaan)->untuk('ZZZZ'));
    }

    /** "Corporate 79,47%" di SIDO adalah Hotel Candi Baru ditambah saham yang dipegang SIDO sendiri */
    public function test_kolom_yang_bergeser_dikembalikan_ke_pemegangnya(): void
    {
        $this->assertSame(['Hotel Candi Baru' => 23278282442, 'Surono Subekti' => 718313200, 'Industri Jamu Dan Farmasi Sido Muncul' => 564800000, 'Employees Provident Fund Board' => 456088200], $this->lembar('SIDO'));
        $this->assertSame(['Moda Sukses Makmur' => 276303000, 'Satu Satu Sembilan Sukses Makmur' => 244000000, 'Reksa Dana Sucorinvest Sharia Equity Fund' => 16102300], $this->lembar('SCCO'));
        $this->assertCount(6, $this->lembar('CCSI'));
        $this->assertCount(3, $this->lembar('SMAR'));
    }

    public function test_tidak_ada_nama_jenis_dan_jumlah_lembarnya_tetap(): void
    {
        $d = json_decode(file_get_contents(public_path('data/ownership-data.json')), true);
        $jenis = array_filter(array_unique(array_column($d['edges'], 'classification')));
        foreach (['SIDO', 'CCSI', 'SCCO', 'SMAR', 'BBCA', 'TLKM', 'ADRO', 'BANK', 'INPC', 'KLBF'] as $k) {
            $h = (new PemegangBawaan)->untuk($k)['holders'];
            $this->assertSame([], array_intersect(array_column($h, 'n'), $jenis), $k);
            $this->assertSame(array_sum(array_column(array_filter($d['edges'], fn ($e) => $e['ticker'] === $k), 'shares')), array_sum(array_column($h, 's')), $k);
            $this->assertLessThanOrEqual(100.1, array_sum(array_column($h, 'p')), $k);
        }
    }
}

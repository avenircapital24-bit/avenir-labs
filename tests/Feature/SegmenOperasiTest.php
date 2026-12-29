<?php

namespace Tests\Feature;

use App\Services\LaporanKeuangan\SegmenOperasi;
use Tests\TestCase;

class SegmenOperasiTest extends TestCase
{
    public function test_semua_catatan_segmen_punya_sumber_dan_jumlahnya_sama_dengan_konsolidasi(): void
    {
        $semua = json_decode((string) file_get_contents(resource_path('data/segmen-operasi.json')), true);
        $this->assertNotEmpty($semua);
        foreach ($semua as $kode => $daftar) {
            $this->assertCount(count($daftar), SegmenOperasi::untuk($kode), $kode);
        }
        $this->assertSame([], SegmenOperasi::untuk('ZZZZ'));
    }

    public function test_catatan_yang_tidak_pas_atau_tanpa_sumber_ditolak(): void
    {
        $x = ['periode' => '2026-3', 'segmen' => [['nama' => 'A', 'nilai' => 60], ['nama' => 'B', 'nilai' => 50]], 'eliminasi' => -10, 'konsolidasi' => 100, 'sumber' => 'Catatan 1'];
        $this->assertTrue(SegmenOperasi::sah($x));
        $this->assertFalse(SegmenOperasi::sah(['eliminasi' => 0] + $x));
        $this->assertFalse(SegmenOperasi::sah(['sumber' => ''] + $x));
    }
}

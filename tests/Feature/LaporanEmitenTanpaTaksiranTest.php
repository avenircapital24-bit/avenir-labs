<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\Feature\Admin\Cms\CmsTestCase;

/** /api/emiten/{kode}/financials, jalur cadangan Fundamental Terminal: kuartal tanpa laporan kosong, tidak dibagi rata. */
class LaporanEmitenTanpaTaksiranTest extends CmsTestCase
{
    private function isi(array $baris, string $kode = 'UJIA'): array
    {
        foreach ($baris as [$tahun, $q, $isi]) {
            DB::table('emiten_financials')->insert(['kode' => $kode, 'year' => $tahun, 'quarter' => $q ? "Q{$q}" : 'FY', 'period' => $q ? "Q{$q}" : 'FY',
                'period_type' => $q ? 'Quarterly' : 'Annual', 'currency' => 'IDR', 'unit' => 'billion'] + $isi);
        }

        return collect($this->getJson("/api/emiten/{$kode}/financials")->assertOk()->json('quarterly'))->keyBy('quarter')->sortKeys()->all();
    }

    private function kolom(array $r, string $f): array
    {
        return array_map(fn ($x) => $x === null ? null : (float) $x, array_column($r, $f, 'quarter'));
    }

    public function test_laporan_lengkap_diselisihkan(): void
    {
        $r = $this->isi([[2025, 1, ['revenue' => 100, 'net_profit' => -5]], [2025, 2, ['revenue' => 250, 'net_profit' => -12]], [2025, 3, ['revenue' => 430, 'net_profit' => -20]], [2025, 4, ['revenue' => 600, 'net_profit' => -21]]]);
        $this->assertSame(['Q1' => 100.0, 'Q2' => 150.0, 'Q3' => 180.0, 'Q4' => 170.0], $this->kolom($r, 'revenue'));
        $this->assertSame(['Q1' => -5.0, 'Q2' => -7.0, 'Q3' => -8.0, 'Q4' => -1.0], $this->kolom($r, 'net_profit'), 'rugi juga diselisihkan');
        $this->assertSame([null, null, null, null], array_values($this->kolom($r, 'ebitda')), 'tanpa laba usaha dan penyusutan tidak ada EBITDA');
    }

    public function test_kuartal_yang_hilang_tidak_dibagi_rata(): void
    {
        $r = $this->isi([[2025, 2, ['revenue' => 250]], [2025, 3, ['revenue' => 430]], [2025, null, ['revenue' => 600, 'total_equity' => 90]], [2025, 4, ['revenue' => null]]]);
        $this->assertSame(['Q2' => null, 'Q3' => 180.0, 'Q4' => 170.0], $this->kolom($r, 'revenue'));
        $this->assertSame(['Q2' => null, 'Q3' => null, 'Q4' => 90.0], $this->kolom($r, 'total_equity'), 'neraca akhir tahun hanya untuk 4Q');
    }

    public function test_satu_kuartal_kosong_dihitung_dari_angka_setahun(): void
    {
        $r = $this->isi([[2025, 1, ['net_profit' => null]], [2025, 2, ['net_profit' => 5, 'data_source' => 'yfinance_tv']], [2025, 3, ['net_profit' => 6, 'data_source' => 'yfinance_tv']], [2025, 4, ['net_profit' => 7, 'data_source' => 'yfinance_tv']], [2025, null, ['net_profit' => 22]]]);
        $this->assertSame(['Q1' => 4.0, 'Q2' => 5.0, 'Q3' => 6.0, 'Q4' => 7.0], $this->kolom($r, 'net_profit'));
        $r = $this->isi([[2025, 1, ['net_profit' => null]], [2025, 2, ['net_profit' => null]], [2025, 3, ['net_profit' => null]], [2025, 4, ['net_profit' => 22]]], 'UJIB');
        $this->assertSame([null, null, null, null], array_values($this->kolom($r, 'net_profit')));
    }

    public function test_ebitda_dari_laba_usaha_dan_penyusutan(): void
    {
        $r = $this->isi([[2025, 1, ['operating_profit' => 10, 'depreciation' => 3]], [2025, 2, ['operating_profit' => 25, 'depreciation' => null, 'net_profit' => 9]]]);
        $this->assertSame(['Q1' => 13.0, 'Q2' => null], $this->kolom($r, 'ebitda'));
    }

    public function test_emiten_usd(): void
    {
        $usd = ['currency' => 'USD', 'unit' => 'full'];
        $baris = [[2025, 1, $usd + ['revenue' => 100e6, 'operating_profit' => 20e6, 'depreciation' => 5e6]], [2025, 2, $usd + ['revenue' => 230e6, 'operating_profit' => 50e6, 'depreciation' => 11e6]], [2025, 4, $usd + ['revenue' => 500e6]]];
        foreach ($baris as [$tahun, $q, $isi]) {
            DB::table('emiten_financials')->insert(['kode' => 'UJIU', 'year' => $tahun, 'quarter' => "Q{$q}", 'period' => "Q{$q}", 'period_type' => 'Quarterly'] + $isi);
        }
        $r = collect($this->getJson('/api/emiten/UJIU/financials?currency=USD')->assertOk()->json('quarterly'))->keyBy('quarter')->sortKeys()->all();
        $this->assertSame(['Q1' => 100.0, 'Q2' => 130.0, 'Q4' => null], $this->kolom($r, 'revenue'), '4Q tanpa laporan 3Q kosong');
        $this->assertSame(['Q1' => 25.0, 'Q2' => 36.0, 'Q4' => null], $this->kolom($r, 'ebitda'));
    }
}

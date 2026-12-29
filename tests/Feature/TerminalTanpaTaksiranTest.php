<?php

namespace Tests\Feature;

use App\Console\Commands\BuildTerminalDataCommand;
use App\Services\LaporanKeuangan\PembacaLaporan;
use Tests\TestCase;

/** Data Fundamental Terminal: kuartal tanpa laporan kosong, tidak diisi rata-rata atau angka satu kuartal yang disetahunkan. */
class TerminalTanpaTaksiranTest extends TestCase
{
    private function susun(array $baris, array $xlsx = [], ?array $harga = null): array
    {
        $this->mock(PembacaLaporan::class)->shouldReceive('ambil')->andReturn($xlsx);
        $kosong = array_fill_keys(['revenue', 'gross_profit', 'operating_profit', 'net_profit', 'net_profit_parent', 'profit_before_tax', 'da_total', 'depreciation', 'total_assets', 'total_liabilities',
            'total_equity', 'cash_and_equivalents', 'interest_bearing_debt', 'operating_cash_flow', 'investing_cash_flow', 'financing_cash_flow', 'capex', 'free_cash_flow', 'eps', 'bvps', 'price',
            'shares_outstanding', 'receivables', 'inventories', 'source_document_id', 'data_source', 'rev_segments', 'currency', 'unit', 'dividend', 'current_assets', 'non_current_assets',
            'short_term_liabilities', 'long_term_liabilities',
            'accounts_receivable', 'inventory', 'is_usd_converted'], null);
        $item = collect($baris)->map(fn ($b) => (object) ($b + ['quarter' => 'Q' . $b['q'], 'period' => sprintf('%d-%02d-30', $b['year'], $b['q'] * 3), 'period_type' => 'Quarter',
            'total_equity' => 1000.0, 'total_assets' => 2000.0, 'total_liabilities' => 1000.0, 'currency' => 'IDR'] + $kosong));
        $stock = (object) ['name' => 'Uji', 'sector' => 'Energy', 'sub_industry' => null, 'sub_industry_code' => null, 'book_value' => null, 'market_cap' => null, 'listed_shares' => 1e9, 'shares' => 1e9];
        $cmd = $this->app->make(BuildTerminalDataCommand::class);
        $iss = $ind = [];
        $m = new \ReflectionMethod($cmd, 'buildFundamentalDataForStock');
        $args = ['UJIA', $stock, $item, collect(), 1000.0, 1e9, &$iss, &$ind, $harga];

        return [$m->invokeArgs($cmd, $args), $iss[0]];
    }

    private function laba(int $year, int $q, float $kumulatif): array
    {
        return ['year' => $year, 'q' => $q, 'revenue' => $kumulatif * 10, 'net_profit' => $kumulatif, 'net_profit_parent' => $kumulatif, 'eps' => $kumulatif];
    }

    public function test_tiga_kuartal_pertama_tidak_disetahunkan(): void
    {
        [$d, $iss] = $this->susun([$this->laba(2025, 1, 10), $this->laba(2025, 2, 25), $this->laba(2025, 3, 45)]);
        foreach (['rev_ttm', 'ni_ttm', 'po_ttm', 'eps', 'roe', 'roa', 'per', 'rev_yoy', 'ebt'] as $f) {
            $this->assertSame([null, null, null], $d[$f], $f);
        }
        $this->assertEquals([10.0, 15.0, 20.0], $d['ni']);
        $this->assertTrue($d['ttm_asli']);
        $this->assertNull($iss['eps']);
        $this->assertNull($iss['per']);
        $this->assertNull($iss['pf']);
    }

    public function test_setahun_penuh_dan_kuartal_berikutnya_dihitung(): void
    {
        [$d] = $this->susun([$this->laba(2025, 1, 10), $this->laba(2025, 2, 25), $this->laba(2025, 3, 45), $this->laba(2025, 4, 70), $this->laba(2026, 1, 12)]);
        $this->assertEquals([null, null, null, 70.0, 72.0], $d['po_ttm']);
        $this->assertEquals([null, null, null, 7.0, 7.2], $d['roe']);
        $this->assertEquals([null, null, null, null, 20.0], $d['po_yoy']);
    }

    public function test_kuartal_yang_hilang_tidak_dibagi_rata(): void
    {
        // 1Q25 tidak ada: 2Q25 tidak bisa dihitung, tapi angka setahun 2025 tetap ada dari laporan tahunannya
        [$d] = $this->susun([$this->laba(2025, 2, 25), $this->laba(2025, 3, 45), $this->laba(2025, 4, 70)]);
        $this->assertSame(['25 Q2', '25 Q3', '25 Q4'], $d['labels']);
        $this->assertEquals([null, 20.0, 25.0], $d['ni']);
        $this->assertEquals([null, null, 70.0], $d['po_ttm']);
    }

    public function test_xlsx_mengisi_yang_kosong_tanpa_menimpa(): void
    {
        $k = ['2025-3', '2025-2', '2025-1', '2024-4', '2024-3', '2024-2', '2024-1'];
        $xlsx = fn (float $kali) => ['laporan' => ['income' => ['periode' => array_map(fn ($x) => ['kunci' => $x], $k),
            'baris' => [['k' => 'jumlah_laba_rugi_sebelum_pajak_penghasilan', 'nilai' => array_map(fn ($v) => $v * 1e9 * $kali, [26, 19, 13, 9, 9, 9, 9])]],
            'grafik' => ['pendapatan' => array_map(fn ($v) => $v * 1e9 * $kali, [201, 151, 101, 80, 80, 80, 80]), 'laba' => $l = array_map(fn ($v) => $v * 1e9 * $kali, [20, 15, 10, 8, 8, 8, 8]), 'laba_induk' => $l]]]];
        $lama = [$this->laba(2025, 1, 10), $this->laba(2025, 2, 25), $this->laba(2025, 3, 45)];
        [$d] = $this->susun($lama, $xlsx(1));
        $this->assertEquals([34.0, 41.0, 53.0], $d['po_ttm']);
        $this->assertEquals([100.0, 150.0, 200.0], $d['rev'], 'angka yang ada tidak ditimpa');
        $this->assertEquals([13.0, 19.0, 26.0], $d['ebt']);
        $this->assertEquals([25.0, 87.5, 150.0], $d['po_yoy']);
        [$d] = $this->susun($lama, $xlsx(1000));
        $this->assertSame([null, null, null], $d['po_ttm'], 'ukuran yang beda tidak dicampur');
    }

    public function test_ebitda_yang_penyusutannya_dibagi_rata_ditandai(): void
    {
        $b = fn ($q, $da) => $this->laba(2025, $q, 10 * $q) + ['operating_profit' => 20.0 * $q, 'da_total' => $da];
        [$d] = $this->susun([$b(1, null), $b(2, null), $b(3, null), $b(4, 40.0)]);
        $this->assertEquals([30.0, 30.0, 30.0, 30.0], $d['ebitda']);
        $this->assertSame([1, 1, 1, 1], $d['ebitda_taksiran']);
        [$d] = $this->susun([$b(1, 5.0), $b(2, 11.0), $b(3, null), $b(4, 40.0)]);
        $this->assertSame([null, null, 1, 1], $d['ebitda_taksiran']);
        [$d] = $this->susun([$b(1, 5.0), $b(2, 11.0), $b(3, 20.0), $b(4, 40.0)]);
        $this->assertSame([null, null, null, null], $d['ebitda_taksiran']);
        [$d] = $this->susun([$b(1, null), $b(2, null)]);
        $this->assertEquals([20.0, 20.0], $d['ebitda']);
        $this->assertSame([2, 2], $d['ebitda_taksiran'], 'tanpa penyusutan sama sekali');
    }

    public function test_kuartal_tanpa_harga_tidak_memakai_harga_terakhir(): void
    {
        $baris = [$this->laba(2025, 1, 10), $this->laba(2025, 2, 25), $this->laba(2025, 3, 45), $this->laba(2025, 4, 70), $this->laba(2026, 1, 12)];
        [$d, $iss] = $this->susun($baris, [], ['dates' => ['2026-03-30'], 'close' => [720.0]]);
        $this->assertSame([null, null, null, null], array_slice($d['px'], 0, 4));
        $this->assertSame([null, null, null, null], array_slice($d['pbv'], 0, 4));
        $this->assertEquals([null, null, null, null, 10.0], $d['per']);
        $this->assertEquals(0.72, $d['pbv'][4]);
        $this->assertNotNull($iss['per'], 'P/E hari ini tetap memakai harga terakhir');
    }
}

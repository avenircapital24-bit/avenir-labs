<?php

namespace Tests\Feature;

use App\Services\LaporanKeuangan\RincianPendapatan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class RincianPendapatanTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        foreach (['2026_11_17_090000_create_dynamic_financial_statement_tables', '2026_12_30_070000_create_fs_notes_table'] as $m) {
            (require database_path("migrations/{$m}.php"))->up();
        }
        Schema::disableForeignKeyConstraints();
    }

    public function test_satu_file_memberi_rincian_periode_ini_dan_setahun_sebelumnya(): void
    {
        $catatan = ['pendapatan_jenis' => ['lembar' => '1617000', 'berjalan' => [[7, 'Pendapatan dari produk 1', 'Batubara', 3723399], [8, 'Pendapatan dari jasa 1', 'Logistik', 235793]], 'pembanding' => [[7, 'Pendapatan dari produk 1', 'Batubara', 3448282], [8, 'Pendapatan dari jasa 1', 'Logistik', 160846]]]];
        $laporan = DB::table('fs_filings')->insertGetId(['source_document_id' => 1, 'kode' => 'AADI', 'fiscal_year' => 2026, 'quarter' => 'Q3', 'period_end' => '2026-09-30', 'currency' => 'USD', 'raw_scale' => 1000, 'is_current_published' => true]);
        $lembar = DB::table('fs_filing_sheets')->insertGetId(['filing_id' => $laporan, 'statement_type' => 'income', 'sheet_name' => '1311000', 'worksheet_path' => 'x', 'chosen' => true]);
        $akun = DB::table('fs_account_identities')->insertGetId(['kode' => 'AADI', 'statement_type' => 'income', 'stable_key' => 'penjualan_dan_pendapatan_usaha', 'display_label_id' => 'Penjualan dan pendapatan usaha']);
        $isi = fn (string $tabel, array $x) => DB::table($tabel)->insertGetId($x + collect(Schema::getColumns($tabel))->filter(fn ($k) => !$k['nullable'] && $k['default'] === null && !$k['auto_increment'])->mapWithKeys(fn ($k) => [$k['name'] => preg_match('/int|dec|num/i', $k['type']) ? 1 : 'x'])->all());
        $baris = $isi('fs_source_lines', ['filing_sheet_id' => $lembar, 'account_identity_id' => $akun]);
        $isi('fs_fact_values', ['source_line_id' => $baris, 'period_key' => '2026-Q3', 'is_comparative' => false, 'raw_numeric' => 3959192]);
        $isi('fs_fact_values', ['source_line_id' => $baris, 'period_key' => '2025-Q3', 'is_comparative' => true, 'raw_numeric' => 3609128]);
        $r = RincianPendapatan::susun($catatan, ['penjualan_dan_pendapatan_usaha' => 3959192.0]);
        DB::table('fs_notes')->insert(['filing_id' => $laporan, 'isi' => json_encode($catatan), 'daftar_lembar' => '[]', 'hasil' => $r['hasil'], 'rincian' => json_encode($r['jenis']), 'total' => $r['total'], 'pendapatan' => $r['pendapatan']]);

        $hasil = RincianPendapatan::untuk('AADI');
        $this->assertSame([['2026-3', 'laporan'], ['2025-3', 'pembanding']], array_map(fn ($x) => [$x['periode'], $x['asal']], $hasil));
        $this->assertEquals([3959192, 3609128], array_column($hasil, 'total'));
        $this->assertSame(['USD', 'USD'], array_column($hasil, 'mata_uang'));
    }
}

<?php

namespace Tests\Feature;

use App\Services\DynamicFinancialStatementService;
use App\Services\LaporanKeuangan\PembacaLaporan;
use App\Services\LaporanKeuangan\SusunanBaris;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Menu Finansial untuk periode yang xlsx-nya tidak ada: diisi dari emiten_financials. Keadaan tabelnya meniru DKFT, BBCA, dan BUMI di Live 30 Des 2026. */
class FinansialRingkasanTest extends TestCase
{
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
        foreach (['2026_11_17_090000_create_dynamic_financial_statement_tables', '2026_12_30_070000_create_fs_notes_table'] as $m) {
            (require database_path("migrations/{$m}.php"))->up();
        }
        foreach ([2025, 2026] as $tahun) {
            foreach ([1, 2, 3, 4] as $q) {
                DB::table('exchange_rates')->updateOrInsert(['currency' => 'USD', 'target_currency' => 'IDR', 'year' => $tahun, 'quarter' => $q], ['rate' => 16000, 'rate_closing' => 16000, 'rate_avg' => 16000, 'period_date' => "{$tahun}-01-01"]);
            }
        }
    }

    /** @param array<string, list<array{0: string, 1: ?float, 2: ?float}>> $isi jenis => [akun, berjalan, pembanding] dalam miliar (atau juta dolar) */
    private function xlsx(string $kode, int $tahun, string $q, array $isi, string $lembarLaba = '1311000', string $mataUang = 'IDR'): void
    {
        $satuan = $mataUang === 'USD' ? 1e6 : 1e9;
        $dok = DB::table('fs_source_documents')->insertGetId(['kode' => $kode, 'sha256' => hash('sha256', $kode . $tahun . $q), 'original_filename' => "{$kode}-{$tahun}-{$q}.xlsx", 'storage_uri' => 'x']);
        $f = DB::table('fs_filings')->insertGetId(['source_document_id' => $dok, 'kode' => $kode, 'fiscal_year' => $tahun, 'quarter' => $q, 'period_start' => "{$tahun}-01-01", 'period_end' => $tahun . ['Q1' => '-03-31', 'Q2' => '-06-30', 'Q3' => '-09-30', 'FY' => '-12-31'][$q], 'currency' => $mataUang, 'raw_scale' => 1, 'is_current_published' => true, 'status' => 'PUBLISHED']);
        foreach ($isi as $jenis => $baris) {
            $s = DB::table('fs_filing_sheets')->insertGetId(['filing_id' => $f, 'statement_type' => $jenis, 'sheet_name' => ['income' => $lembarLaba, 'balance' => '1210000', 'cashflow' => '1510000'][$jenis], 'worksheet_path' => 'x', 'chosen' => true, 'parse_status' => DynamicFinancialStatementService::PARSER]);
            foreach ($baris as $n => [$nama, $b, $c]) {
                $akun = DB::table('fs_account_identities')->where('kode', $kode)->where('stable_key', SusunanBaris::kunci($nama))->value('id')
                    ?? DB::table('fs_account_identities')->insertGetId(['kode' => $kode, 'statement_type' => $jenis, 'stable_key' => SusunanBaris::kunci($nama), 'display_label_id' => $nama]);
                $l = DB::table('fs_source_lines')->insertGetId(['filing_sheet_id' => $s, 'source_row' => 6 + $n, 'source_order' => $n, 'original_label_id' => $nama, 'line_role' => str_starts_with($nama, 'Jumlah') ? 'TOTAL' : 'DETAIL', 'account_identity_id' => $akun]);
                foreach ([[$b, false, 'B'], [$c, true, 'C']] as [$v, $banding, $sel]) {
                    if ($v !== null) {
                        DB::table('fs_fact_values')->insert(['source_line_id' => $l, 'period_key' => "{$tahun}-{$q}-{$sel}", 'period_end' => "{$tahun}-09-30", 'period_kind' => 'DURATION', 'period_basis' => 'REPORTED_YTD', 'is_comparative' => $banding, 'source_cell' => $sel . (6 + $n), 'raw_numeric' => $v * $satuan, 'normalized_numeric' => $v * $satuan]);
                    }
                }
            }
        }
    }

    /** @param array<string, array<string, ?float>> $periode '2025-Q4' => kolom, dalam miliar; disimpan dalam jutaan kecuali disebut lain */
    private function ringkasan(string $kode, array $periode, float $satuan = 1e3, string $mataUang = 'IDR'): void
    {
        foreach ($periode as $p => $isi) {
            DB::table('emiten_financials')->insert(['kode' => $kode, 'period_type' => 'Quarterly', 'period' => $p, 'year' => substr($p, 0, 4), 'quarter' => substr($p, 5), 'currency' => $mataUang, 'unit' => 'full', 'data_source' => 'excel']
                + array_map(fn ($v) => $v === null ? null : $v * $satuan, $isi));
        }
        Cache::flush();
    }

    /** @return array{0: list<string>, 1: array<string, array>, 2: array} label kolom (diberi ° kalau dari ringkasan), baris, laporan. Angkanya miliar. */
    private function finansial(string $kode, string $periode, string $jenis = 'income'): array
    {
        $l = app(PembacaLaporan::class)->ambil($kode, $periode, 'IDR')['laporan'][$jenis];
        $baris = array_map(fn ($b) => array_map(fn ($v) => $v === null ? null : round($v / 1e9, 6), $b['nilai']), array_column($l['baris'], null, 'nama'));

        return [array_map(fn ($p) => $p['label'] . (($p['ringkasan'] ?? false) ? '°' : ''), $l['periode']), $baris, $l];
    }

    private function dkft(): void
    {
        $this->xlsx('DKFT', 2026, 'Q3', [
            'income' => [['Penjualan dan pendapatan usaha', 1459, 1100], ['Beban pokok penjualan dan pendapatan', 700, 600], ['Jumlah laba bruto', 759, 500], ['Beban penjualan', 59, 50], ['Keuntungan (kerugian) lainnya', -10, 5],
                ['Jumlah laba (rugi) sebelum pajak penghasilan', 690, 455], ['Pendapatan (beban) pajak', -150, -100], ['Jumlah laba (rugi)', 540, 355]],
            'balance' => [['Kas dan setara kas', 300, 250], ['Jumlah aset', 3000, 2800], ['Jumlah liabilitas', 1000, 1100], ['Jumlah ekuitas', 2000, 1700]],
            'cashflow' => [['Jumlah arus kas bersih yang diperoleh dari (digunakan untuk) aktivitas operasi', 600, 400], ['Pembayaran untuk perolehan aset tetap', 90, 80], ['Kas dan setara kas arus kas, akhir periode', 300, 260]],
        ]);
        $this->ringkasan('DKFT', [
            '2024-Q4' => ['revenue' => 1300, 'gross_profit' => 500, 'profit_before_tax' => 420, 'net_profit' => 330, 'selling_expenses' => 60, 'total_assets' => 2500, 'total_liabilities' => 1000, 'total_equity' => 1500, 'operating_cash_flow' => 350, 'capex' => 70],
            '2025-Q3' => ['revenue' => 1100, 'gross_profit' => 500, 'profit_before_tax' => 455, 'net_profit' => 355, 'selling_expenses' => 50, 'total_assets' => 2700, 'total_liabilities' => 1080, 'total_equity' => 1620, 'operating_cash_flow' => 400, 'capex' => 80],
            '2025-Q4' => ['revenue' => 1576, 'gross_profit' => 720, 'profit_before_tax' => 640, 'net_profit' => 500, 'selling_expenses' => 71, 'total_assets' => 2800, 'total_liabilities' => 1100, 'total_equity' => 1700, 'operating_cash_flow' => 560, 'capex' => 110],
            '2026-Q2' => ['revenue' => 900, 'gross_profit' => 470, 'profit_before_tax' => 430, 'net_profit' => 340, 'selling_expenses' => null, 'total_assets' => 2900, 'total_liabilities' => 1050, 'total_equity' => 1850, 'operating_cash_flow' => 380, 'capex' => 60],
            '2026-Q3' => ['revenue' => 1459, 'gross_profit' => 759, 'profit_before_tax' => 690, 'net_profit' => 540, 'selling_expenses' => 59, 'total_assets' => 3000, 'total_liabilities' => 1000, 'total_equity' => 2000, 'operating_cash_flow' => 600, 'capex' => 90],
        ]);
    }

    public function test_dkft_tahunan_terisi_dan_akun_yang_tidak_diketahui_kosong_bukan_nol(): void
    {
        $this->dkft();
        [$kolom, $b, $l] = $this->finansial('DKFT', 'tahunan');
        $this->assertSame(['12M 2025°', '12M 2024°'], $kolom);
        $this->assertEquals([1576, 1300], $b['Penjualan dan pendapatan usaha']);
        $this->assertEquals([856, 800], $b['Beban pokok penjualan dan pendapatan']);
        $this->assertEquals([-140, -90], $b['Pendapatan (beban) pajak']);
        $this->assertEquals([500, 330], $b['Jumlah laba (rugi)']);
        $this->assertArrayNotHasKey('Keuntungan (kerugian) lainnya', $b);
        $this->assertEquals([1576e9, 1300e9], $l['grafik']['pendapatan']);

        [$kolom, $b, $l] = $this->finansial('DKFT', 'tahunan', 'balance');
        $this->assertSame(['Des 2025', 'Des 2024°'], $kolom, 'kolom pembanding xlsx didahulukan');
        $this->assertEquals([[2800, 2500], [250, null]], [$b['Jumlah aset'], $b['Kas dan setara kas']]);
        $this->assertSame([], $l['tidak_seimbang']);

        [$kolom, $b] = $this->finansial('DKFT', 'tahunan', 'cashflow');
        $this->assertSame(['12M 2025°', '12M 2024°'], $kolom);
        $this->assertEquals([110, 70], $b['Pembayaran untuk perolehan aset tetap']);
    }

    public function test_dkft_kuartalan_dari_selisih_kumulatif(): void
    {
        $this->dkft();
        [$kolom, $b, $l] = $this->finansial('DKFT', 'kuartalan');
        $this->assertSame(['3Q26°', '4Q25°'], $kolom, '3Q26 dikurangi 6M26 dari ringkasan; yang pengurangnya tidak ada tidak ditampilkan');
        $this->assertEquals([559, 476], $b['Penjualan dan pendapatan usaha']);
        $this->assertEquals([null, 21], $b['Beban penjualan'], 'kosong di 6M26, jadi bukan 59');
        $this->assertEquals([200, 145], $b['Jumlah laba (rugi)']);
        $this->assertEmpty(array_filter(array_column($l['baris'], 'tahan')), 'bukan akun yang berganti susunan');
        [$kolom, $b] = $this->finansial('DKFT', 'kumulatif');
        $this->assertSame(['9M 2026', '6M 2026°', '12M 2025°', '9M 2025', '12M 2024°'], $kolom);
        $this->assertEquals([-10, null, null, 5, null], $b['Keuntungan (kerugian) lainnya']);
    }

    public function test_diagram_arus_laba_rugi_tetap_dari_xlsx_dan_mendapat_bahan_ttm(): void
    {
        $this->dkft();
        $d = app(PembacaLaporan::class)->ambil('DKFT', 'kumulatif')['laporan'];
        $this->assertSame(['9M 2026', '9M 2025'], array_column($d['income']['periode'], 'label'));
        $ttm = array_column($d['income_ttm']['baris'], null, 'nama');
        $jumlah = fn (string $n) => ($ttm[$n]['nilai'][0] + $ttm[$n]['nilai'][1] - $ttm[$n]['nilai'][2]) / 1e9;
        [, $b] = $this->finansial('DKFT', 'kumulatif');
        foreach (['Penjualan dan pendapatan usaha', 'Jumlah laba bruto', 'Jumlah laba (rugi)'] as $n) {
            $this->assertEqualsWithDelta($b[$n][0] + $b[$n][2] - $b[$n][3], $jumlah($n), 1e-6, "{$n}: diagram dan menu Finansial sama");
        }
    }

    public function test_begitu_xlsx_setahun_penuhnya_masuk_otomatis_dipakai(): void
    {
        $this->dkft();
        $this->finansial('DKFT', 'tahunan');
        $this->xlsx('DKFT', 2025, 'FY', ['income' => [['Penjualan dan pendapatan usaha', 1577, 1300], ['Jumlah laba (rugi) sebelum pajak penghasilan', 641, 420], ['Jumlah laba (rugi)', 501, 330]]]);
        [$kolom, $b] = $this->finansial('DKFT', 'tahunan');
        $this->assertSame(['12M 2025', '12M 2024'], $kolom);
        $this->assertEquals([1577, 1300], $b['Penjualan dan pendapatan usaha']);
        $this->assertArrayNotHasKey('income_ttm', app(PembacaLaporan::class)->ambil('DKFT', 'kumulatif')['laporan']);
    }

    public function test_bank_pendapatan_salah_baris_tidak_dipasang_tapi_laba_dan_periode_yang_benar_tetap(): void
    {
        $this->xlsx('BANK', 2026, 'Q3', ['income' => [['Pendapatan bunga', 75, 74], ['Beban bunga', 11, 10], ['Beban umum dan administrasi', 12, 11], ['Jumlah laba (rugi) sebelum pajak penghasilan', 55, 54], ['Jumlah laba (rugi)', 44, 43]], 'balance' => [['Jumlah aset', 1600, 1586]]], '4312000');
        $this->ringkasan('BANK', [
            '2025-Q4' => ['revenue' => 99, 'gross_profit' => 86, 'interest_expense' => 13, 'net_profit' => 57, 'profit_before_tax' => 71, 'total_assets' => 1586],
            '2026-Q2' => ['revenue' => 0.4, 'gross_profit' => 43, 'interest_expense' => 7, 'net_profit' => 29, 'profit_before_tax' => 36, 'total_assets' => 1590],
            '2026-Q3' => ['revenue' => 0.21, 'gross_profit' => 64, 'interest_expense' => 11, 'net_profit' => 44, 'profit_before_tax' => 55, 'total_assets' => 1600],
            '2025-Q3' => ['revenue' => 74, 'gross_profit' => 64, 'interest_expense' => 10, 'net_profit' => 43, 'profit_before_tax' => 54, 'total_assets' => 1538],
        ]);
        [$kolom, $b] = $this->finansial('BANK', 'kumulatif');
        $this->assertSame(['9M 2026', '6M 2026°', '12M 2025°', '9M 2025'], $kolom);
        $this->assertEquals([75, null, 99, 74], $b['Pendapatan bunga']);
        $this->assertEquals([44, 29, 57, 43], $b['Jumlah laba (rugi)']);
    }

    public function test_pembiayaan_mendapat_jumlah_pos_pendapatan(): void
    {
        $this->xlsx('BFIN', 2026, 'Q3', ['income' => [['Pendapatan dari pembiayaan konsumen', 30, 28], ['Pendapatan administrasi', 5, 4], ['Beban bunga dan keuangan', 6, 7], ['Pendapatan lainnya', 1, 2], ['Jumlah laba (rugi) sebelum pajak penghasilan', 30, 27], ['Jumlah laba (rugi)', 24, 21]], 'balance' => [['Jumlah aset', 250, 240]]], '8322000');
        $this->ringkasan('BFIN', ['2025-Q3' => ['revenue' => 32, 'net_profit' => 21, 'profit_before_tax' => 27, 'finance_cost' => 7, 'total_assets' => 238], '2025-Q4' => ['revenue' => 43, 'net_profit' => 28, 'profit_before_tax' => 36, 'finance_cost' => 9, 'total_assets' => 240]]);
        [, $b, $l] = $this->finansial('BFIN', 'kumulatif');
        $this->assertEquals([35, 43, 32], $b['Jumlah pos pendapatan']);
        $this->assertEquals([35e9, 43e9, 32e9], $l['grafik']['pendapatan']);
        $t = app(PembacaLaporan::class)->ambil('BFIN', 'kumulatif')['laporan']['income_ttm'];
        $this->assertEquals([35e9, 43e9, 32e9], $t['baris'][0]['nilai']);
    }

    public function test_bumi_dolar_dirupiahkan_dengan_kurs_cms(): void
    {
        $this->xlsx('BUMI', 2026, 'Q3', ['income' => [['Penjualan dan pendapatan usaha', 1440, 1100], ['Jumlah laba (rugi) sebelum pajak penghasilan', 90, 70], ['Jumlah laba (rugi)', 60, 50]], 'balance' => [['Jumlah aset', 4805, 4200]]], '1311000', 'USD');
        // 3Q26 di ringkasan berlabel IDR padahal angkanya dolar.
        $this->ringkasan('BUMI', ['2025-Q4' => ['revenue' => 1500, 'net_profit' => 68, 'profit_before_tax' => 95, 'total_assets' => 4200], '2025-Q3' => ['revenue' => 1100, 'net_profit' => 50, 'profit_before_tax' => 70, 'total_assets' => 4300]], 1e6, 'USD');
        $this->ringkasan('BUMI', ['2026-Q3' => ['revenue' => 1440, 'net_profit' => 60, 'profit_before_tax' => 90, 'total_assets' => 4805]], 1e6, 'IDR');
        [$kolom, $b] = $this->finansial('BUMI', 'tahunan');
        $this->assertSame(['12M 2025°'], $kolom);
        $this->assertEqualsWithDelta(1500 * 16, $b['Penjualan dan pendapatan usaha'][0], 0.01);
        $this->assertEqualsWithDelta(68 * 16, $b['Jumlah laba (rugi)'][0], 0.01);
    }

    public function test_emiten_tanpa_xlsx_sama_sekali_tetap_tampil(): void
    {
        $this->ringkasan('NOXL', ['2025-Q3' => ['revenue' => 750, 'gross_profit' => 300, 'profit_before_tax' => 90, 'net_profit' => 70, 'total_assets' => 2000, 'total_liabilities' => 900, 'total_equity' => 1100, 'operating_cash_flow' => 120, 'capex' => 30],
            '2025-Q4' => ['revenue' => 1000, 'gross_profit' => 400, 'profit_before_tax' => 120, 'net_profit' => 95, 'total_assets' => 2100, 'total_liabilities' => 950, 'total_equity' => 1150, 'operating_cash_flow' => 160, 'capex' => 45]], 1e9);
        [$kolom, $b] = $this->finansial('NOXL', 'kuartalan');
        $this->assertSame(['4Q25°'], $kolom);
        $this->assertEquals([250, 150, 100, -5, 25], [$b['Penjualan dan pendapatan usaha'][0], $b['Beban pokok penjualan dan pendapatan'][0], $b['Jumlah laba bruto'][0], $b['Pendapatan (beban) pajak'][0], $b['Jumlah laba (rugi)'][0]]);
        [, $b] = $this->finansial('NOXL', 'tahunan', 'cashflow');
        $this->assertEquals([45], $b['Pembayaran untuk belanja modal (capex)']);
        $j = $this->getJson('/api/terminal/laporan-keuangan/NOXL?periode=tahunan&mata_uang=IDR');
        if ($j->status() === 200) {
            $this->assertFalse($j->json('ada_xlsx'));
            $this->assertSame('4Q25', $j->json('terakhir'));
        }
        $this->assertArrayNotHasKey('laporan', app(PembacaLaporan::class)->ambil('NOXL', 'kumulatif'), 'diagram memakai jalur ringkasannya sendiri');
        $this->assertArrayNotHasKey('laporan', app(PembacaLaporan::class)->ambil('ZZZZ', 'tahunan', 'IDR'));
    }
}

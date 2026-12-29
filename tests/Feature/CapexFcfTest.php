<?php

namespace Tests\Feature;

use App\Services\FinancialScalingService;
use App\Services\LaporanKeuangan\PengisiCapex;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Capex dan FCF di emiten_financials yang diisi dari laporan arus kas yang sudah masuk menu Finansial. */
class CapexFcfTest extends TestCase
{
    private const OPERASI = 'Jumlah arus kas bersih yang diperoleh dari (digunakan untuk) aktivitas operasi';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        (require database_path('migrations/2026_11_17_090000_create_dynamic_financial_statement_tables.php'))->up();
        Schema::dropIfExists('emiten_financials');
        Schema::create('emiten_financials', function ($t) {
            $t->id();
            $t->string('kode');
            $t->string('period_type')->default('Quarterly');
            $t->integer('year');
            $t->string('quarter');
            $t->string('currency')->default('IDR');
            $t->decimal('operating_cash_flow', 20, 2)->nullable();
            $t->decimal('capex', 20, 2)->nullable();
            $t->decimal('free_cash_flow', 20, 2)->nullable();
        });
    }

    /** @param array<string, float|null> $akun nama akun dan angka kumulatifnya */
    private function laporan(string $kode, int $tahun, string $kuartal, array $akun, string $mataUang = 'IDR', string $lembar = '1510000'): void
    {
        $dok = DB::table('fs_source_documents')->insertGetId(['kode' => $kode, 'sha256' => hash('sha256', "{$kode}{$tahun}{$kuartal}"), 'original_filename' => 'x', 'storage_uri' => 'x']);
        $filing = DB::table('fs_filings')->insertGetId(['source_document_id' => $dok, 'kode' => $kode, 'fiscal_year' => $tahun, 'quarter' => $kuartal, 'period_end' => "{$tahun}-12-31", 'currency' => $mataUang, 'is_current_published' => true, 'status' => 'PUBLISHED']);
        $lembarId = DB::table('fs_filing_sheets')->insertGetId(['filing_id' => $filing, 'statement_type' => 'cashflow', 'sheet_name' => $lembar, 'worksheet_path' => 'x', 'chosen' => true]);
        $n = 0;
        foreach ($akun as $nama => $nilai) {
            $baris = DB::table('fs_source_lines')->insertGetId(['filing_sheet_id' => $lembarId, 'source_row' => ++$n, 'source_order' => $n, 'original_label_id' => $nama]);
            DB::table('fs_fact_values')->insert(['source_line_id' => $baris, 'period_key' => "{$tahun}-{$kuartal}", 'period_end' => "{$tahun}-12-31", 'period_kind' => 'DURATION', 'period_basis' => 'REPORTED_YTD', 'source_cell' => "B{$n}", 'raw_numeric' => $nilai, 'normalized_numeric' => $nilai]);
        }
    }

    private function ringkasan(string $kode, int $tahun, string $kuartal, float $operasi, ?float $capex = null, string $mataUang = 'IDR'): int
    {
        return DB::table('emiten_financials')->insertGetId(['kode' => $kode, 'year' => $tahun, 'quarter' => $kuartal, 'currency' => $mataUang, 'operating_cash_flow' => $operasi, 'capex' => $capex]);
    }

    private function hasil(int $id): array
    {
        $b = DB::table('emiten_financials')->find($id);

        return array_map(fn ($v) => $v === null ? null : (float) $v, [$b->capex, $b->free_cash_flow]);
    }

    public function test_capex_memuat_semua_pembelian_aset_produktif_tapi_bukan_akuisisi_dan_penempatan_dana(): void
    {
        $this->laporan('BEEF', 2025, 'Q2', [
            self::OPERASI => 212_907_914_010, 'Pembayaran uang muka pembelian aset tetap' => 88_771_301_896, 'Pembayaran untuk perolehan persediaan hewan ternak produksi' => 68_668_662_867,
            'Pembayaran untuk perolehan aset tetap' => 466_604_250, 'Pembayaran untuk perolehan entitas anak' => 9e12, 'Penerimaan dari penjualan aset tetap' => 575_000_000,
            'Jumlah arus kas bersih yang diperoleh dari (digunakan untuk) aktivitas investasi' => -157_591_964_268,
        ]);
        $id = $this->ringkasan('BEEF', 2025, 'Q2', 212_907_914_010);

        $this->assertSame(1, (new PengisiCapex)->isi(null, false)['terisi']);
        $this->assertSame([null, null], $this->hasil($id), 'mode coba tidak menulis');
        $this->assertSame(1, (new PengisiCapex)->isi()['terisi']);
        $this->assertSame([157_906_569_013.0, 55_001_344_997.0], $this->hasil($id));
        $this->assertSame(0, (new PengisiCapex)->isi()['terisi'], 'aman diulang');
    }

    public function test_satuan_dan_mata_uang_baris_diikuti_dan_periode_yang_beda_tidak_diisi(): void
    {
        $isi = [self::OPERASI => 16_254e9, 'Pembayaran untuk perolehan aset tetap' => -4_127e9];
        $this->laporan('ASII', 2026, 'Q2', $isi);
        $miliar = $this->ringkasan('ASII', 2026, 'Q2', 16_254);
        $this->laporan('ASII', 2025, 'FY', $isi);
        $beda = $this->ringkasan('ASII', 2025, 'Q4', 20_000e9);
        $this->laporan('BRMS', 2024, 'FY', [self::OPERASI => 22_423_275, 'Pembayaran untuk perolehan aset tetap' => 13_543_587], 'USD');
        $rupiah = $this->ringkasan('BRMS', 2024, 'Q4', 354_287_745_000);

        $kembar = $this->ringkasan('ASII', 2026, 'Q2', 16_254e6); // baris kedua untuk kuartal yang sama, skalanya beda

        $hasil = (new PengisiCapex)->isi();

        $this->assertSame(1, $hasil['tidak_cocok']);
        $this->assertSame([4_127.0, 12_127.0], $this->hasil($miliar));
        $this->assertSame([4_127e6, 12_127e6], $this->hasil($kembar));
        $this->assertSame([null, null], $this->hasil($beda));
        $this->assertSame([213_988_674_600.0, 140_299_070_400.0], $this->hasil($rupiah), 'kurs 15.800 yang dulu dipakai');
    }

    public function test_tanpa_akun_pembelian_aset_dan_emiten_keuangan_dibiarkan_kosong(): void
    {
        $this->laporan('KOSO', 2026, 'Q1', [self::OPERASI => 5e9, 'Pembayaran untuk perolehan aset tetap' => null]);
        $kosong = $this->ringkasan('KOSO', 2026, 'Q1', 5e9);
        $this->laporan('BFIN', 2026, 'Q1', [self::OPERASI => 5e9, 'Pembayaran untuk perolehan aset tetap' => 1e9], lembar: '8510000');
        $keuangan = $this->ringkasan('BFIN', 2026, 'Q1', 5e9);

        $hasil = (new PengisiCapex)->isi();

        $this->assertSame([0, 1, 1], [$hasil['terisi'], $hasil['tanpa_akun'], $hasil['keuangan']]);
        $this->assertSame([[null, null], [null, null]], [$this->hasil($kosong), $this->hasil($keuangan)]);
    }

    public function test_satu_tahun_memakai_satu_definisi_sampai_semua_laporannya_ada(): void
    {
        $akun = fn (float $x) => [self::OPERASI => 100e9 * $x, 'Pembayaran untuk perolehan aset tetap' => 10e9 * $x, 'Pembayaran untuk perolehan properti pertambangan' => 5e9 * $x];
        $q1 = $this->ringkasan('AADI', 2025, 'Q1', 100e9);
        $q2 = $this->ringkasan('AADI', 2025, 'Q2', 200e9, 20e9); // dibaca definisi lama, laporannya belum masuk
        $this->laporan('AADI', 2025, 'Q1', $akun(1));
        (new PengisiCapex)->isi(['AADI']);
        $this->assertSame(10e9, $this->hasil($q1)[0]);

        $this->laporan('AADI', 2025, 'Q2', $akun(2));
        (new PengisiCapex)->isi(['AADI']);
        $this->assertSame([15e9, 30e9], [$this->hasil($q1)[0], $this->hasil($q2)[0]]);
        $this->assertSame(170e9, $this->hasil($q2)[1]);
    }

    public function test_capex_dolar_yang_hilang_tidak_ditaksir_dari_kuartal_lain(): void
    {
        $baris = fn (float $operasi, ?float $capex) => (object) ['currency' => 'USD', 'unit' => 'full', 'total_assets' => 5e9, 'operating_cash_flow' => $operasi, 'capex' => $capex];
        $peta = FinancialScalingService::buildDiscreteUsdStandaloneMap([2025 => [2 => $baris(200e6, 40e6), 3 => $baris(300e6, 70e6)]], [], ['operating_cash_flow', 'capex'], null, fn () => ['avg' => 16000.0]);

        $this->assertFalse(isset($peta[2025][1]['capex']) || isset($peta[2025][2]['capex']));
        $this->assertSame(480.0, $peta[2025][3]['capex']);
        $this->assertSame(1600.0, $peta[2025][1]['operating_cash_flow']);
    }

    public function test_fcf_setahun_tidak_ditaksir_dari_sebagian_tahun(): void
    {
        $data = $this->grafik([['quarter' => 'Q3', 'operating_cash_flow' => 300e9, 'capex' => 60e9], ['quarter' => 'Q4', 'operating_cash_flow' => 400e9, 'capex' => 100e9]]);

        $this->assertSame([null, 300.0], $data['fcf_ttm']);
        $this->assertSame([null, 60.0], $data['fcf']); // 4Q saja: (400 - 300) - (100 - 60)
    }

    public function test_fcf_tahunan_tanpa_capex_tidak_dibagi_rata_ke_kuartal(): void
    {
        $data = $this->grafik([['quarter' => 'Q3', 'operating_cash_flow' => 300e9]], [['quarter' => 'FY', 'operating_cash_flow' => 400e9, 'free_cash_flow' => 200e9]]);

        $this->assertSame([[null], [null]], [$data['fcf'], $data['fcf_ttm']]);
    }

    /** Data satu emiten seperti yang ditulis terminal:build-data, dari baris ringkasan 2025. */
    private function grafik(array $kuartal, array $tahunan = []): array
    {
        $kolom = array_fill_keys(['id', 'price', 'revenue', 'gross_profit', 'operating_profit', 'ebitda', 'profit_before_tax', 'net_profit', 'net_profit_parent', 'eps', 'total_assets', 'cash_and_equivalents', 'inventory', 'total_liabilities', 'interest_bearing_debt', 'total_equity', 'bvps', 'operating_cash_flow', 'investing_cash_flow', 'financing_cash_flow', 'capex', 'free_cash_flow', 'dividend_per_share', 'payout_ratio', 'dividend_yield', 'market_cap', 'shares_outstanding', 'free_float', 'source_document_id', 'validation_status', 'receivables', 'current_assets', 'non_current_assets', 'short_term_liabilities', 'long_term_liabilities', 'data_source', 'selling_expenses', 'general_admin_expenses', 'interest_expense', 'depreciation', 'rev_segments', 'other_operating_income', 'other_operating_expenses', 'depreciation_ppe', 'depreciation_rou', 'amortization_intangible', 'depletion', 'da_total', 'ebitda_reported', 'finance_income', 'finance_cost', 'share_profit_associate', 'share_profit_jv', 'final_tax_expense', 'other_non_operating_income', 'other_non_operating_expense'], null);
        $baris = fn (string $jenis) => fn (array $isi) => (object) ($isi + ['kode' => 'ASII', 'period_type' => $jenis, 'period' => '2025 '.$isi['quarter'], 'year' => 2025, 'currency' => 'IDR', 'unit' => 'full', 'revenue' => 900e9, 'net_profit' => 90e9, 'total_assets' => 5e12, 'total_equity' => 2e12] + $kolom);
        $perintah = app(\App\Console\Commands\BuildTerminalDataCommand::class);
        $satuan = $isu = [];

        return (new \ReflectionMethod($perintah, 'buildFundamentalDataForStock'))->invokeArgs($perintah, ['ASII', (object) ['code' => 'ASII', 'name' => 'ASII', 'sector' => 'X', 'sub_industry' => 'X', 'sub_industry_code' => null, 'book_value' => null],
            collect($kuartal)->map($baris('Quarterly')), collect($tahunan)->map($baris('Annual')), 100.0, 4e10, &$isu, &$satuan, null, []]);
    }

    public function test_angka_lama_dicatat_dan_bisa_dikembalikan(): void
    {
        $akun = [self::OPERASI => 100e9, 'Pembayaran untuk perolehan aset tetap' => 10e9, 'Pembayaran untuk perolehan aset takberwujud' => 2e9];
        foreach (['AADI', 'BEEF', 'BYAN'] as $k) {
            $this->laporan($k, 2025, 'Q1', $akun);
        }
        $lama = $this->ringkasan('AADI', 2025, 'Q1', 100e9, 10e9);
        $kosong = $this->ringkasan('BEEF', 2025, 'Q1', 100e9);
        $diunggah = $this->ringkasan('BYAN', 2025, 'Q1', 100e9);
        $hasil = (new PengisiCapex)->isi();
        $this->assertSame([3, 1], [$hasil['terisi'], $hasil['berubah']]);
        $this->assertSame([12e9, 88e9], $this->hasil($lama));
        DB::table('emiten_financials')->where('id', $diunggah)->update(['capex' => 7e9]);

        $this->assertSame(2, (new PengisiCapex)->batalkan());

        $this->assertSame([[10e9, null], [null, null]], [$this->hasil($lama), $this->hasil($kosong)]);
        $this->assertSame(7e9, $this->hasil($diunggah)[0]);
        $this->assertSame(0, (new PengisiCapex)->batalkan());
    }

    public function test_daftar_akun_capex_sama_dengan_pembaca_ringkasan(): void
    {
        preg_match('/AKUN_CAPEX = \((.*?)\n\)/s', (string) file_get_contents(base_path('scripts/parse_idx_xbrl.py')), $m);
        preg_match_all("/'([^']+)'/", $m[1] ?? '', $akun);

        $this->assertSame(PengisiCapex::AKUN, $akun[1]);
    }
}

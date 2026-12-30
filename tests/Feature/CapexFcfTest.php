<?php

namespace Tests\Feature;

use App\Services\FinancialScalingService;
use App\Services\LaporanKeuangan\ArusKasBebas;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Capex dan FCF dihitung saat dibaca dari arus kas xlsx (fs_*). Kolom lama di emiten_financials hanya mengisi periode tanpa xlsx, dan hanya kalau terbukti sama. */
class CapexFcfTest extends TestCase
{
    private const OPERASI = 'Jumlah arus kas bersih yang diperoleh dari (digunakan untuk) aktivitas operasi';
    private const INVESTASI = 'Jumlah arus kas bersih yang diperoleh dari (digunakan untuk) aktivitas investasi';
    private const ASET = 'Pembayaran untuk perolehan aset tetap';

    protected function setUp(): void
    {
        parent::setUp();
        (require database_path('migrations/2026_11_17_090000_create_dynamic_financial_statement_tables.php'))->up();
        Schema::dropIfExists('exchange_rates');
        Schema::create('exchange_rates', function ($t) {
            $t->id();
            $t->string('currency');
            $t->string('target_currency');
            $t->integer('year');
            $t->integer('quarter');
            foreach (['rate', 'rate_closing', 'rate_avg'] as $k) {
                $t->decimal($k, 18, 4)->nullable();
            }
            $t->date('period_date')->nullable();
            $t->string('source')->nullable();
            $t->timestamps();
        });
        Cache::flush();
    }

    /** @param array<string, float|null> $akun nama akun dan angka kumulatifnya */
    private function laporan(string $kode, int $tahun, string $kuartal, array $akun, string $mataUang = 'IDR', string $lembar = '1510000', array $banding = []): void
    {
        $dok = DB::table('fs_source_documents')->insertGetId(['kode' => $kode, 'sha256' => hash('sha256', "{$kode}{$tahun}{$kuartal}"), 'original_filename' => 'x', 'storage_uri' => 'x']);
        $filing = DB::table('fs_filings')->insertGetId(['source_document_id' => $dok, 'kode' => $kode, 'fiscal_year' => $tahun, 'quarter' => $kuartal, 'period_end' => "{$tahun}-12-31", 'currency' => $mataUang, 'is_current_published' => true, 'status' => 'PUBLISHED']);
        $lembarId = DB::table('fs_filing_sheets')->insertGetId(['filing_id' => $filing, 'statement_type' => 'cashflow', 'sheet_name' => $lembar, 'worksheet_path' => 'x', 'chosen' => true, 'parse_status' => \App\Services\DynamicFinancialStatementService::PARSER]);
        $n = 0;
        foreach ($akun as $nama => $nilai) {
            $baris = DB::table('fs_source_lines')->insertGetId(['filing_sheet_id' => $lembarId, 'source_row' => ++$n, 'source_order' => $n, 'original_label_id' => $nama]);
            isset($banding[$nama]) && DB::table('fs_fact_values')->insert(['source_line_id' => $baris, 'period_key' => ($tahun - 1) . "-{$kuartal}", 'is_comparative' => true, 'period_end' => ($tahun - 1) . '-12-31', 'period_kind' => 'DURATION', 'period_basis' => 'REPORTED_YTD', 'source_cell' => "C{$n}", 'raw_numeric' => $banding[$nama], 'normalized_numeric' => $banding[$nama]]);
            DB::table('fs_fact_values')->insert(['source_line_id' => $baris, 'period_key' => "{$tahun}-{$kuartal}", 'period_end' => "{$tahun}-12-31", 'period_kind' => 'DURATION', 'period_basis' => 'REPORTED_YTD', 'source_cell' => "B{$n}", 'raw_numeric' => $nilai, 'normalized_numeric' => $nilai]);
        }
    }

    private function bulat(?array $x): ?array
    {
        return $x ? [round($x['capex'] / 1e9, 2), round($x['fcf'] / 1e9, 2)] : null;
    }

    public function test_capex_memuat_semua_pembelian_aset_produktif_tapi_bukan_akuisisi_dan_penempatan_dana(): void
    {
        $this->laporan('BEEF', 2025, 'Q1', [self::OPERASI => 100e9, self::ASET => 20e9, 'Pembayaran uang muka pembelian aset tetap' => -5e9, 'Pembayaran untuk perolehan aset takberwujud' => 3e9,
            'Pembayaran untuk perolehan entitas anak' => 50e9, 'Pembayaran utang usaha' => 7e9, self::INVESTASI => -80e9]);

        $this->assertSame([28.0, 72.0], $this->bulat(ArusKasBebas::untuk('BEEF')->kuartal(2025, 1)));
    }

    public function test_kuartal_dari_selisih_dan_ttm_dari_kumulatif_termasuk_kolom_pembanding(): void
    {
        $this->laporan('UJIX', 2025, 'FY', [self::OPERASI => 400e9, self::ASET => 100e9]);
        $this->laporan('UJIX', 2026, 'Q2', [self::OPERASI => 260e9, self::ASET => 60e9], banding: [self::OPERASI => 180e9, self::ASET => 40e9]);
        $this->laporan('UJIX', 2026, 'Q3', [self::OPERASI => 330e9, self::ASET => 90e9]);
        $a = ArusKasBebas::untuk('UJIX');

        $this->assertSame([30.0, 40.0], $this->bulat($a->kuartal(2026, 3)));
        $this->assertNull($a->kuartal(2026, 2), '1Q26 belum masuk');
        $this->assertSame([120.0, 360.0], $this->bulat($a->ttm(2026, 2)));
        $this->assertNull($a->ttm(2026, 3), 'kumulatif 9M25 belum ada');
        $this->assertSame([100.0, 300.0], $this->bulat($a->ttm(2025, 4)));
        $this->assertNull(ArusKasBebas::untuk('LAIN')->kuartal(2026, 3));
    }

    public function test_sejak_awal_tahun_langsung_dari_satu_berkas_beserta_pembandingnya(): void
    {
        $dana = 'Jumlah arus kas bersih yang diperoleh dari (digunakan untuk) aktivitas pendanaan';
        $this->laporan('UJIX', 2026, 'Q3', [self::OPERASI => 330e9, self::ASET => 90e9, self::INVESTASI => -120e9, $dana => -50e9], banding: [self::OPERASI => 300e9, self::ASET => 70e9, self::INVESTASI => -80e9]);
        $a = ArusKasBebas::untuk('UJIX');

        $this->assertNull($a->kuartal(2026, 3), '6M26 tidak ada, jadi satu kuartal tidak bisa dihitung');
        $this->assertSame(['cfo' => 330e9, 'cfi' => -120e9, 'cff' => -50e9, 'capex' => 90e9, 'fcf' => 240e9], $a->sejakAwalTahun(2026, 3));
        $this->assertSame(['cfo' => 300e9, 'cfi' => -80e9, 'cff' => null, 'capex' => 70e9, 'fcf' => 230e9], $a->sejakAwalTahun(2025, 3));
        $this->assertNull($a->sejakAwalTahun(2025, 4), 'tidak ada laporannya');

        // Tanpa akun pembelian aset: arus kasnya tetap ada, capexnya tidak dikira nol.
        $this->laporan('KSNG', 2026, 'Q3', [self::OPERASI => 10e9, self::INVESTASI => -4e9]);
        $this->assertSame(['cfo' => 10e9, 'cfi' => -4e9, 'cff' => null, 'capex' => null, 'fcf' => null], ArusKasBebas::untuk('KSNG')->sejakAwalTahun(2026, 3));

        foreach ([1 => 16000, 2 => 16500, 3 => 17000] as $q => $kurs) {
            DB::table('exchange_rates')->insert(['currency' => 'USD', 'target_currency' => 'IDR', 'year' => 2026, 'quarter' => $q, 'rate' => $kurs, 'rate_closing' => $kurs, 'rate_avg' => $kurs, 'source' => 'uji']);
        }
        Cache::flush();
        $this->laporan('DOLR', 2026, 'Q3', [self::OPERASI => 10e6, self::ASET => 4e6], 'USD');
        $this->assertEqualsWithDelta(4e6 * 16500, ArusKasBebas::untuk('DOLR')->sejakAwalTahun(2026, 3)['capex'], 1);
    }

    /** BUMI 9M25: di berkas 3Q25 cuma angka bulat, di kolom pembanding berkas 3Q26 rinci. */
    public function test_pembanding_di_berkas_terbaru_dipakai_kalau_keduanya_ada(): void
    {
        $this->laporan('BUMX', 2025, 'Q3', [self::OPERASI => 100000000, self::INVESTASI => -110000000, self::ASET => 110000000]);
        $this->laporan('BUMX', 2026, 'Q3', [self::OPERASI => 86762588, self::INVESTASI => -233209401, self::ASET => 206490240], banding: [self::OPERASI => 34244806, self::INVESTASI => -80389965, self::ASET => 60749410]);
        $a = ArusKasBebas::untuk('BUMX');
        $this->assertSame([34244806.0, -80389965.0, 60749410.0], array_values(array_intersect_key($a->sejakAwalTahun(2025, 3), ['cfo' => 1, 'cfi' => 1, 'capex' => 1])));

        // Pembandingnya tidak memuat akun capex: capexnya tetap dari berkas aslinya.
        $this->laporan('BUMY', 2025, 'Q3', [self::OPERASI => 50e9, self::INVESTASI => -20e9, self::ASET => 15e9]);
        $this->laporan('BUMY', 2026, 'Q3', [self::OPERASI => 60e9, self::INVESTASI => -30e9], banding: [self::OPERASI => 50e9, self::INVESTASI => -20e9]);
        $this->assertSame(15e9, ArusKasBebas::untuk('BUMY')->sejakAwalTahun(2025, 3)['capex']);
    }

    public function test_dolar_dirupiahkan_dengan_rata_rata_kuartalnya(): void
    {
        foreach ([1 => 16354.6563, 2 => 16515.6452] as $q => $kurs) {
            DB::table('exchange_rates')->insert(['currency' => 'USD', 'target_currency' => 'IDR', 'year' => 2025, 'quarter' => $q, 'rate' => $kurs, 'rate_closing' => $kurs, 'rate_avg' => $kurs, 'source' => 'uji']);
        }
        // Angka AADI 3M25 dan 6M25 dalam dolar
        $this->laporan('AADI', 2025, 'Q1', [self::OPERASI => 326655000, self::ASET => 71318000], 'USD');
        $this->laporan('AADI', 2025, 'Q2', [self::OPERASI => 542224000, self::ASET => 150268000], 'USD');
        $a = ArusKasBebas::untuk('AADI');

        $this->assertSame([1166.38, 4175.95], $this->bulat($a->kuartal(2025, 1)));
        $this->assertSame([round(78950000 * 16515.6452 / 1e9, 2), round(136619000 * 16515.6452 / 1e9, 2)], $this->bulat($a->kuartal(2025, 2)));
    }

    /** @param array<string, array{0: float, 1: ?float}> $isi "2025Q1" => arus kas operasi dan capex kumulatif */
    private function ringkasan(array $isi, string $mataUang = 'USD', float $aset = 6e9, string $sumber = 'excel'): array
    {
        return array_map(fn ($k, $v) => (object) ['year' => (int) substr($k, 0, 4), 'quarter' => substr($k, 4), 'currency' => $mataUang, 'operating_cash_flow' => $v[0], 'capex' => $v[1], 'total_assets' => $aset, 'data_source' => $sumber], array_keys($isi), $isi);
    }

    public function test_aadi_periode_tanpa_xlsx_diisi_ringkasan_yang_terbukti_sama(): void
    {
        // Angka asli AADI dari database Live, dolar penuh.
        $tambang = 'Pembayaran untuk perolehan properti pertambangan';
        $this->laporan('AADI', 2025, 'Q1', [self::OPERASI => 326655e3, self::ASET => 71318e3, $tambang => 4806e3], 'USD', banding: [self::OPERASI => 317633e3, self::ASET => 69010e3, $tambang => 1542e3]);
        $this->laporan('AADI', 2026, 'Q3', [self::OPERASI => 779492e3, self::ASET => 178322e3, $tambang => 1636e3], 'USD', banding: [self::OPERASI => 684895e3, self::ASET => 231904e3, $tambang => 11019e3]);
        $lama = ['2025Q1' => [326655e3, 71318e3], '2025Q2' => [542224e3, 150268e3], '2025Q3' => [684895e3, 231904e3], '2025Q4' => [859242e3, 310890e3], '2026Q1' => [45289e3, 76165e3], '2026Q2' => [449870e3, 124999e3], '2026Q3' => [779492e3, 178322e3]];
        $a = ArusKasBebas::untuk('AADI', $this->ringkasan($lama));
        $kurs = fn ($t, $q) => \App\Services\CurrencyExchangeService::getQuarterRates($t, "Q{$q}")['avg'];

        // 1Q25 seluruhnya dari xlsx, jadi capexnya lengkap. 2Q25 memakai ringkasan, jadi aset tetap saja di dua periodenya.
        $this->assertSame(round(76124e3 * $kurs(2025, 1) / 1e9, 2), $this->bulat($a->kuartal(2025, 1))[0]);
        $this->assertSame([round(78950e3 * $kurs(2025, 2) / 1e9, 2), round(136619e3 * $kurs(2025, 2) / 1e9, 2)], $this->bulat($a->kuartal(2025, 2)));
        foreach ([[2025, 3], [2025, 4], [2026, 1], [2026, 2], [2026, 3]] as [$t, $q]) {
            $this->assertNotNull($a->kuartal($t, $q), "{$q}Q{$t}");
        }
        $this->assertSame(round((178322e3 + 310890e3 - 231904e3) * 16000 / 1e9 / 1000), round($a->ttm(2026, 3)['capex'] / 1e12), 'kira-kira 4 triliun');
        $this->assertNotNull($a->tahunan(2025));

        // Satu saja periode yang berbeda, ringkasannya tidak dipakai sama sekali.
        $this->assertNull(ArusKasBebas::untuk('AADI', $this->ringkasan(['2026Q3' => [779492e3, 99e6]] + $lama))->kuartal(2025, 2));
        $this->assertNull(ArusKasBebas::untuk('AADI', $this->ringkasan($lama, 'USD', 6e9, 'api'))->kuartal(2025, 2));
        $this->assertNull(ArusKasBebas::untuk('AADI', $this->ringkasan(array_slice($lama, 0, 2)))->kuartal(2025, 2), 'yang bisa dibandingkan baru satu periode');
        // Belanja kumulatif yang turun di tengah tahun berarti barisnya angka satu kuartal.
        $b = ArusKasBebas::untuk('AADI', $this->ringkasan(['2025Q2' => [542224e3, 60000e3]] + $lama));
        $this->assertNull($b->kuartal(2025, 2));
        $this->assertNotNull($b->kuartal(2025, 4));
    }

    public function test_akun_kosong_dan_emiten_keuangan_tidak_diisi_angka_perkiraan(): void
    {
        $this->laporan('KSNG', 2025, 'Q1', [self::OPERASI => 10e9, self::INVESTASI => -4e9]);
        $this->laporan('NOLL', 2025, 'Q1', [self::OPERASI => 10e9, self::INVESTASI => 0]);
        $this->laporan('BBCA', 2025, 'Q1', [self::OPERASI => 10e9, self::ASET => 1e9], 'IDR', '4510000');

        $this->assertNull(ArusKasBebas::untuk('KSNG')->kuartal(2025, 1));
        $this->assertSame([0.0, 10.0], $this->bulat(ArusKasBebas::untuk('NOLL')->kuartal(2025, 1)));
        $this->assertNull(ArusKasBebas::untuk('BBCA')->kuartal(2025, 1));
    }

    public function test_terminal_memakai_xlsx_dan_mengabaikan_capex_lama(): void
    {
        $baris = [['quarter' => 'Q3', 'operating_cash_flow' => 300e9, 'capex' => 999e9, 'free_cash_flow' => -1e9], ['quarter' => 'Q4', 'operating_cash_flow' => 400e9, 'capex' => 5e9, 'free_cash_flow' => 7e9]];
        $data = $this->grafik($baris, [['quarter' => 'FY', 'operating_cash_flow' => 400e9, 'free_cash_flow' => 200e9]]);
        $this->assertSame([[null, null], [null, null], [null, null]], [$data['fcf'], $data['fcf_ttm'], $data['capex']]);

        $this->laporan('ASII', 2025, 'Q3', [self::OPERASI => 300e9, self::ASET => 60e9]);
        $this->laporan('ASII', 2025, 'FY', [self::OPERASI => 400e9, self::ASET => 100e9]);
        $data = $this->grafik($baris);
        $this->assertSame([[null, 60.0], [null, 300.0], [null, 40.0], [100.0]], [$data['fcf'], $data['fcf_ttm'], $data['capex'], $data['annual']['capex']]);
        $this->assertSame([null, 100.0], $data['capex_ttm']);
    }

    public function test_capex_dolar_yang_hilang_tidak_ditaksir_dari_kuartal_lain(): void
    {
        $baris = fn (float $operasi, ?float $capex) => (object) ['currency' => 'USD', 'unit' => 'full', 'total_assets' => 5e9, 'operating_cash_flow' => $operasi, 'capex' => $capex];
        $peta = FinancialScalingService::buildDiscreteUsdStandaloneMap([2025 => [2 => $baris(200e6, 40e6), 3 => $baris(300e6, 70e6)]], [], ['operating_cash_flow', 'capex'], null, fn () => ['avg' => 16000.0]);

        $this->assertFalse(isset($peta[2025][1]['capex']) || isset($peta[2025][2]['capex']));
        $this->assertSame(480.0, $peta[2025][3]['capex']);
        $this->assertSame(1600.0, $peta[2025][1]['operating_cash_flow']);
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

    public function test_daftar_akun_capex_sama_dengan_pembaca_ringkasan(): void
    {
        preg_match('/AKUN_CAPEX = \((.*?)\n\)/s', (string) file_get_contents(base_path('scripts/parse_idx_xbrl.py')), $m);
        preg_match_all("/'([^']+)'/", $m[1] ?? '', $akun);

        $this->assertSame(ArusKasBebas::AKUN, $akun[1]);
    }
}

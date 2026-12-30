<?php

namespace Tests\Feature;

use App\Console\Commands\BuildTerminalDataCommand;
use App\Services\DynamicFinancialStatementService;
use App\Services\LaporanKeuangan\MataUangLaporan;
use App\Services\LaporanKeuangan\PembacaLaporan;
use App\Services\LaporanKeuangan\RincianPendapatan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Label mata uang dan satuan yang salah di emiten_financials diluruskan saat dibaca. Bentuk salahnya diambil dari audit database Live 30 Des 2026. */
class MataUangLaporanTest extends TestCase
{
    private const KURS = [2024 => [15871, 16335, 15163, 16191], 2025 => [16637, 16230, 16676, 16716], 2026 => [16965, 17903, 17891]];
    private const PERIODE = ['2024Q3', '2024Q4', '2025Q1', '2025Q2', '2025Q3', '2025Q4', '2026Q1', '2026Q2', '2026Q3'];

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
        (require database_path('migrations/2026_11_17_090000_create_dynamic_financial_statement_tables.php'))->up();
        foreach (self::KURS as $tahun => $isi) {
            foreach ($isi as $i => $kurs) {
                DB::table('exchange_rates')->updateOrInsert(['currency' => 'USD', 'target_currency' => 'IDR', 'year' => $tahun, 'quarter' => $i + 1], ['rate' => $kurs, 'rate_closing' => $kurs, 'rate_avg' => $kurs - 100, 'period_date' => "{$tahun}-01-01"]);
            }
        }
        Cache::flush();
    }

    private function xlsx(string $kode, string $periode, float $aset, string $mataUang = 'USD', int $skala = 1): void
    {
        [$tahun, $q] = [(int) substr($periode, 0, 4), substr($periode, 4)];
        $q = $q === 'Q4' ? 'FY' : $q;
        $dok = DB::table('fs_source_documents')->insertGetId(['kode' => $kode, 'sha256' => hash('sha256', $kode . $periode), 'original_filename' => 'x', 'storage_uri' => 'x']);
        $filing = DB::table('fs_filings')->insertGetId(['source_document_id' => $dok, 'kode' => $kode, 'fiscal_year' => $tahun, 'quarter' => $q, 'period_end' => "{$tahun}-12-31", 'currency' => $mataUang, 'raw_scale' => $skala, 'is_current_published' => true, 'status' => 'PUBLISHED']);
        $lembar = DB::table('fs_filing_sheets')->insertGetId(['filing_id' => $filing, 'statement_type' => 'balance', 'sheet_name' => '1210000', 'worksheet_path' => 'x', 'chosen' => true, 'parse_status' => DynamicFinancialStatementService::PARSER]);
        $baris = DB::table('fs_source_lines')->insertGetId(['filing_sheet_id' => $lembar, 'source_row' => 6, 'source_order' => 1, 'original_label_id' => 'Jumlah aset']);
        DB::table('fs_fact_values')->insert(['source_line_id' => $baris, 'period_key' => "{$tahun}-{$q}", 'period_end' => "{$tahun}-12-31", 'period_kind' => 'INSTANT', 'period_basis' => 'REPORTED_INSTANT', 'source_cell' => 'B6', 'raw_numeric' => $aset / $skala, 'normalized_numeric' => $aset]);
    }

    /** @param array<string, array{0: string, 1: float}> $salah periode => label dan pengali angka dolarnya. Periode lain rupiah dengan kurs lama. */
    private function baris(string $kode, float $asetDolar, array $salah, string $sejak = '2024Q3'): array
    {
        $baris = [];
        foreach (array_filter(self::PERIODE, fn ($p) => $p >= $sejak) as $n => $p) {
            [$mataUang, $kali] = $salah[$p] ?? ['IDR', ['2024' => 15800, '2025' => 16000, '2026' => 16000][substr($p, 0, 4)]];
            $aset = $asetDolar * (1 + $n * 0.01);
            $baris[] = (object) ['id' => $n + 1, 'kode' => $kode, 'period_type' => 'Quarterly', 'period' => $p, 'year' => (int) substr($p, 0, 4), 'quarter' => substr($p, 4), 'currency' => $mataUang, 'unit' => 'full', 'data_source' => 'excel',
                'total_assets' => $aset * $kali, 'revenue' => $aset * 0.3 * $kali];
        }

        return $baris;
    }

    private function dolarAset(object $r): float
    {
        return $r->total_assets / ($r->currency === 'USD' ? 1 : ($r->year === 2024 ? 15800 : 16000));
    }

    public static function emitenBermasalah(): array
    {
        $semua = fn (string $m, float $k, string $dari = '2024Q3') => array_map(fn () => [$m, $k], array_flip(array_filter(self::PERIODE, fn ($p) => $p >= $dari)));
        $rupiahSeribu = fn (array $periode) => array_combine($periode, array_map(fn ($p) => ['IDR', 1000 * (str_starts_with($p, '2024') ? 15800 : 16000)], $periode));

        return [
            // kode => [aset dolar, baris yang salah, skala xlsx 3Q26, ada xlsx]
            'BUMI' => ['BUMI', 4.45e9, ['2026Q3' => ['IDR', 1]], 1],
            'GEMS' => ['GEMS', 1.3e9, ['2026Q3' => ['IDR', 1]], 1],
            'MEDC' => ['MEDC', 8e9, ['2026Q3' => ['IDR', 1]], 1],
            'KKGI' => ['KKGI', 2e8, ['2026Q3' => ['IDR', 1]], 1],
            'PTRO' => ['PTRO', 9e8, ['2026Q3' => ['IDR', 1e-3]], 1000],
            'KRAS' => ['KRAS', 2.9e9, ['2026Q3' => ['IDR', 1e-3]], 1000],
            'INRU' => ['INRU', 4.8e8, ['2026Q1' => ['USD', 1], '2026Q2' => ['IDR', 1e-3], '2026Q3' => ['IDR', 1e-3]], 1000],
            'CDIA' => ['CDIA', 1.1e9, ['2025Q2' => ['IDR', 1]], 1],
            'KARW' => ['KARW', 3.8e7, $rupiahSeribu(array_slice(self::PERIODE, 0, 8)) + ['2026Q3' => ['USD', 1000]], 1],
            'ALMI' => ['ALMI', 4e7, $rupiahSeribu(array_slice(self::PERIODE, 0, 8)) + ['2026Q3' => ['USD', 1000]], 1],
            'SULI' => ['SULI', 4.3e7, $rupiahSeribu(array_slice(self::PERIODE, 0, 8)) + ['2026Q3' => ['USD', 1000]], 1],
            'BOAT' => ['BOAT', 4.2e7, $rupiahSeribu(['2025Q1', '2026Q1']) + ['2026Q3' => ['USD', 1000]], 1],
            'TAMU' => ['TAMU', 3e7, $rupiahSeribu(['2025Q1']) + ['2026Q3' => ['USD', 1000]], 1],
            'PTIS' => ['PTIS', 4e7, ['2026Q3' => ['USD', 1000]], 1],
            'BBRM' => ['BBRM', 3.5e7, $rupiahSeribu(['2024Q3', '2024Q4']), 1],
            'GMFI' => ['GMFI', 4e8, [], 1],
            'AADI, xlsx dan ringkasan sama-sama dolar' => ['AADI', 5.8e9, $semua('USD', 1), 1000],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('emitenBermasalah')]
    public function test_label_dan_satuan_salah_diluruskan_ke_xlsx(string $kode, float $aset, array $salah, int $skala): void
    {
        $this->xlsx($kode, '2026Q3', $aset * 1.08, 'USD', $skala);
        [$hasil] = MataUangLaporan::luruskan($kode, $this->baris($kode, $aset, $salah));

        $this->assertCount(9, $hasil);
        foreach ($hasil as $n => $r) {
            $this->assertEqualsWithDelta($aset * (1 + $n * 0.01), $this->dolarAset($r), $aset * 0.001, "{$kode} {$r->period} {$r->currency}");
            $this->assertEqualsWithDelta(0.3, $r->revenue / $r->total_assets, 1e-6);
        }
    }

    public function test_arci_xlsx_yang_salah_tulis_rupiah_tidak_diikuti(): void
    {
        $baris = $this->baris('ARCI', 1e9, ['2026Q3' => ['USD', 1]]);
        foreach ($baris as $r) {
            DB::table('emiten_financials')->insert(array_diff_key((array) $r, ['id' => 1]));
        }
        $this->xlsx('ARCI', '2026Q3', 1.08e9, 'IDR');
        $this->assertSame(['USD'], array_values(MataUangLaporan::perFiling('ARCI')), 'hanya satu xlsx');
        $this->xlsx('ARCI', '2026Q2', 1.07e9);
        $this->assertSame(['USD', 'USD'], array_values(MataUangLaporan::perFiling('ARCI')));
        [$hasil] = MataUangLaporan::luruskan('ARCI', $baris);
        $this->assertSame(['USD', 1.08e9], [$hasil->last()->currency, (float) $hasil->last()->total_assets]);
        $this->assertSame('IDR', DB::table('fs_filings')->where('quarter', 'Q3')->value('currency'), 'tabelnya tidak diubah');

        // Finansial dan segmen di Arus Laba Rugi memakai penentu yang sama.
        $l = app(PembacaLaporan::class)->ambil('ARCI', 'kumulatif', 'IDR');
        $this->assertSame(['USD', 'IDR'], [$l['mata_uang_asli'], $l['mata_uang']]);
    }

    /** Segmen dan node pendapatannya harus satu mata uang dan satu satuan, supaya dirupiahkan dengan kurs yang sama. */
    #[\PHPUnit\Framework\Attributes\DataProvider('emitenBersegmen')]
    public function test_segmen_memakai_mata_uang_dan_satuan_node_pendapatannya(string $kode, float $aset, float $pendapatan, string $tertulis, int $skala): void
    {
        (require database_path('migrations/2026_12_30_070000_create_fs_notes_table.php'))->up();
        $this->xlsx($kode, '2026Q2', $aset, 'USD', $skala);
        $this->xlsx($kode, '2026Q3', $aset * 1.01, $tertulis, $skala);
        if ($tertulis === 'IDR') {
            DB::table('emiten_financials')->insert(['kode' => $kode, 'period_type' => 'Quarterly', 'period' => 'Q3', 'year' => 2026, 'quarter' => 'Q3', 'currency' => 'USD', 'unit' => 'full', 'total_assets' => $aset * 1.01]);
        }
        $filing = DB::table('fs_filings')->where('kode', $kode)->where('quarter', 'Q3')->value('id');
        $jenis = [['nama' => 'A', 'nilai' => $pendapatan / $skala * 0.6], ['nama' => 'B', 'nilai' => $pendapatan / $skala * 0.4]];
        DB::table('fs_notes')->insert(['filing_id' => $filing, 'isi' => '{}', 'daftar_lembar' => '[]', 'hasil' => 'cocok', 'rincian' => json_encode($jenis), 'total' => $pendapatan / $skala, 'pendapatan' => $pendapatan / $skala]);
        $s = RincianPendapatan::untuk($kode)[0];
        $l = app(PembacaLaporan::class)->ambil($kode, 'kumulatif');

        $this->assertSame(['USD', 'USD'], [$s['mata_uang'], $l['mata_uang']]);
        $this->assertEqualsWithDelta($pendapatan, array_sum(array_column($s['jenis'], 'nilai')) * $s['satuan'], 1);
    }

    public static function emitenBersegmen(): array
    {
        return ['BUMI' => ['BUMI', 4805443957, 1440299701, 'USD', 1], 'KARW' => ['KARW', 3.8e7, 5278389, 'USD', 1], 'ARCI' => ['ARCI', 1.07e9, 459209797, 'IDR', 1], 'AADI' => ['AADI', 6640006e3, 3959192e3, 'USD', 1000]];
    }

    public function test_aset_rusak_dibuang_dan_pertumbuhan_bertahap_dibiarkan(): void
    {
        // GIAA 4Q24 tidak punya bacaan yang bersambung. 1Q26 seperseribu dari seharusnya, jadi bisa dibaca sebagai ribuan.
        $this->xlsx('GIAA', '2026Q3', 7.02e9);
        $baris = $this->baris('GIAA', 6.5e9, ['2026Q1' => ['IDR', 16]]);
        $baris[1]->total_assets = 38828914036;
        [$hasil] = MataUangLaporan::luruskan('GIAA', $baris);
        $this->assertSame(array_values(array_diff(self::PERIODE, ['2024Q4'])), $hasil->pluck('period')->all());
        $this->assertEqualsWithDelta(6.5e9 * 1.06, $this->dolarAset($hasil[5]), 1e3);

        // CUAN: aset 1Q cuma seperduapuluh sekarang, tapi naiknya bertahap.
        $this->xlsx('CUAN', '2026Q3', 1.6e9);
        $baris = $this->baris('CUAN', 1, []);
        foreach ($baris as $n => $r) {
            $r->total_assets = 50e6 * 1.55 ** $n * 16000;
        }
        [$hasil] = MataUangLaporan::luruskan('CUAN', $baris);
        $this->assertSame(array_column($baris, 'total_assets'), $hasil->pluck('total_assets')->all());
        $this->assertSame(['IDR'], $hasil->pluck('currency')->unique()->values()->all());
    }

    public function test_emiten_rupiah_dan_bank_tidak_disentuh(): void
    {
        $this->xlsx('BBCA', '2026Q3', 1641511008e6, 'IDR', 1000000);
        $baris = $this->baris('BBCA', 1e9, ['2026Q3' => ['IDR', 1.6415]]);
        [$hasil] = MataUangLaporan::luruskan('BBCA', $baris);
        foreach ($baris as $n => $r) {
            $this->assertSame($r, $hasil[$n]);
        }
        $this->assertNull(MataUangLaporan::dalamDolar('BBCA', $baris));
    }

    public function test_tanpa_xlsx_dipakai_periode_yang_wajar(): void
    {
        [$hasil] = MataUangLaporan::luruskan('MDKA', $this->baris('MDKA', 5e9, ['2025Q3' => ['USD', 1], '2026Q3' => ['IDR', 1e-3]]));
        foreach ($hasil as $n => $r) {
            $this->assertEqualsWithDelta(5e9 * (1 + $n * 0.01), $this->dolarAset($r), 5e6, $r->period);
        }
    }

    public function test_fundamental_dan_api_bumi_dalam_rupiah_dengan_kurs_cms(): void
    {
        $this->xlsx('BUMI', '2026Q3', 4805443957);
        $kolom = array_fill_keys([...Schema::getColumnListing('emiten_financials'), 'price'], null);
        $baris = array_map(function ($r) use ($kolom) {
            $kali = $r->period === '2026Q3' ? 1 : ($r->year === 2024 ? 15800 : 16000);
            $q = (int) substr($r->quarter, 1);

            return (object) (['revenue' => ($r->period === '2026Q3' ? 1440299701 : 430e6 * $q) * $kali, 'net_profit' => 20e6 * $q * $kali, 'net_profit_parent' => 20e6 * $q * $kali, 'total_assets' => $r->period === '2026Q3' ? 4805443957 : $r->total_assets,
                'total_equity' => 3e9 * $kali, 'total_liabilities' => 1749020000 * $kali, 'validation_status' => 'Validated'] + (array) $r + $kolom);
        }, $this->baris('BUMI', 4.4e9, []));
        $satuan = $isu = [];
        $perintah = app(BuildTerminalDataCommand::class);
        $d = (new \ReflectionMethod($perintah, 'buildFundamentalDataForStock'))->invokeArgs($perintah, ['BUMI', (object) ['code' => 'BUMI', 'name' => 'BUMI', 'sector' => 'X', 'sub_industry' => 'X', 'sub_industry_code' => null, 'book_value' => null],
            collect($baris), collect(), 200.0, 371e9, &$isu, &$satuan, null, []]);
        $this->assertEqualsWithDelta(4805443957 * 17891 / 1e9, end($d['as']), 0.01);
        $this->assertEqualsWithDelta((1440299701 - 860e6) * (17891 - 100) / 1e9, end($d['rev']), 0.01);

        if (!Schema::hasTable('master_stocks')) {
            Schema::create('master_stocks', function ($t) {
                $t->id();
                foreach (['code', 'name', 'sector', 'sub_industry'] as $k) {
                    $t->string($k)->nullable();
                }
                $t->double('listed_shares')->nullable();
            });
        }
        if (!Schema::hasTable('stock_prices')) {
            Schema::create('stock_prices', function ($t) {
                $t->id();
                $t->string('kode');
                $t->date('date');
                $t->double('listed_shares')->nullable();
            });
        }
        DB::table('master_stocks')->insert(['code' => 'BUMI', 'name' => 'BUMI', 'listed_shares' => null] + array_intersect_key(['sector' => 'X', 'sub_industry' => 'X'], array_flip(Schema::getColumnListing('master_stocks'))));
        foreach ($baris as $r) {
            DB::table('emiten_financials')->insert(array_filter(array_diff_key((array) $r, ['id' => 1, 'price' => 1]), fn ($v) => $v !== null) + ['eps' => 0.4]);
        }
        // EPS BUMI tertulis 0,40 dolar per 1.000 saham. Tanpa jumlah saham dikosongkan, bukan 0,40 dikali kurs.
        $this->assertNull($this->getJson('/api/emiten/BUMI/financials')->assertOk()->json('quarterly.0.eps'));
        Cache::flush();
        DB::table('stock_prices')->insert(array_intersect_key(['kode' => 'BUMI', 'date' => '2026-12-29', 'listed_shares' => 371e9, 'close' => 200, 'created_at' => now(), 'updated_at' => now()], array_flip(Schema::getColumnListing('stock_prices'))));
        $j = $this->getJson('/api/emiten/BUMI/financials?currency=USD')->assertOk()->json();
        $this->assertSame(['USD', 'IDR', 'Miliar IDR'], [$j['reporting_currency'], $j['currency'], $j['unit']]);
        $kini = $j['quarterly'][0];
        $this->assertEqualsWithDelta(4805443957 * 17891 / 1e9, $kini['total_assets'], 0.01);
        $this->assertEqualsWithDelta((1440299701 - 860e6) * 17791 / 1e9, $kini['revenue'], 0.5);
        // Baris yang dulu dirupiahkan dengan kurs tetap 16.000 dikembalikan ke dolar, lalu memakai kurs CMS.
        $this->assertEqualsWithDelta(4.4e9 * 1.07 * 17903 / 1e9, $j['quarterly'][1]['total_assets'], 1);
        // Seperti yang tertulis di laporannya: sejak awal tahun, dari laba 9M26 dan kurs rata-rata 1Q26 sampai 3Q26.
        $this->assertEqualsWithDelta(60e6 * ((16965 + 17903 + 17891) / 3 - 100) / 371e9, $kini['eps'], 0.01);
    }
}

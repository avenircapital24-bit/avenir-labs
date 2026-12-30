<?php

namespace Tests\Feature;

use App\Console\Commands\BangunFundamentalSekaliCommand;
use App\Services\DynamicFinancialStatementService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Hitung ulang Fundamental sekali sesudah kode berubah, memakai harga EOD yang sedang tampil. */
class FundamentalSekaliTest extends TestCase
{
    private const KURS = [2025 => [16637, 16230, 16676, 16716], 2026 => [16965, 17903, 17891]];
    private string $folder;

    protected function setUp(): void
    {
        parent::setUp();
        $this->folder = sys_get_temp_dir() . '/sekali-' . bin2hex(random_bytes(6));
        File::ensureDirectoryExists("{$this->folder}/storage/app/terminal/terminal-data");
        $this->app->useStoragePath("{$this->folder}/storage");
        config(['services.laporan_keuangan.folder_proc' => "{$this->folder}/proc"]);
        $this->proc(3000);
        Carbon::setTestNow(Carbon::parse('2026-12-30 09:30', 'Asia/Jakarta'));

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
        if (!Schema::hasTable('master_stocks')) {
            Schema::create('master_stocks', function ($t) {
                $t->id();
                foreach (['code', 'name', 'sector', 'sub_industry', 'sub_industry_code'] as $k) {
                    $t->string($k)->nullable();
                }
                $t->timestamps();
            });
        }
        (require database_path('migrations/2026_11_17_090000_create_dynamic_financial_statement_tables.php'))->up();
        foreach (self::KURS as $tahun => $isi) {
            foreach ($isi as $i => $kurs) {
                DB::table('exchange_rates')->updateOrInsert(['currency' => 'USD', 'target_currency' => 'IDR', 'year' => $tahun, 'quarter' => $i + 1], ['rate' => $kurs, 'rate_closing' => $kurs, 'rate_avg' => $kurs, 'period_date' => "{$tahun}-01-01"]);
            }
        }

        // BUMI 3Q26 di ringkasan tertulis IDR padahal dolar; xlsx-nya dolar.
        foreach (['BUMI' => 'Bumi Resources', 'ASII' => 'Astra'] as $k => $n) {
            DB::table('master_stocks')->insert(['code' => $k, 'name' => $n, 'sector' => 'Energy', 'sub_industry' => 'Coal']);
        }
        foreach (['2025-Q4' => 4.2e9, '2026-Q1' => 4.3e9, '2026-Q2' => 4.4e9, '2026-Q3' => 4.45e9] as $p => $aset) {
            [$tahun, $q] = explode('-', $p);
            $n = (int) $q[1];
            DB::table('emiten_financials')->insert(['kode' => 'BUMI', 'period_type' => 'Quarterly', 'period' => $p, 'year' => $tahun, 'quarter' => $q, 'currency' => $p === '2026-Q3' ? 'IDR' : 'USD', 'unit' => 'full', 'data_source' => 'excel',
                'revenue' => 0.35e9 * $n, 'net_profit' => 0.02e9 * $n, 'net_profit_parent' => 0.02e9 * $n, 'total_assets' => $aset, 'total_liabilities' => $aset * 0.36, 'total_equity' => $aset * 0.64]);
            DB::table('emiten_financials')->insert(['kode' => 'ASII', 'period_type' => 'Quarterly', 'period' => $p, 'year' => $tahun, 'quarter' => $q, 'currency' => 'IDR', 'unit' => 'full', 'data_source' => 'excel',
                'revenue' => 80e12 * $n, 'net_profit' => 8e12 * $n, 'net_profit_parent' => 8e12 * $n, 'total_assets' => 480e12, 'total_liabilities' => 200e12, 'total_equity' => 280e12]);
        }
        $dok = DB::table('fs_source_documents')->insertGetId(['kode' => 'BUMI', 'sha256' => str_repeat('a', 64), 'original_filename' => 'x', 'storage_uri' => 'x']);
        $f = DB::table('fs_filings')->insertGetId(['source_document_id' => $dok, 'kode' => 'BUMI', 'fiscal_year' => 2026, 'quarter' => 'Q3', 'period_end' => '2026-09-30', 'currency' => 'USD', 'raw_scale' => 1, 'is_current_published' => true, 'status' => 'PUBLISHED']);
        $s = DB::table('fs_filing_sheets')->insertGetId(['filing_id' => $f, 'statement_type' => 'balance', 'sheet_name' => '1210000', 'worksheet_path' => 'x', 'chosen' => true, 'parse_status' => DynamicFinancialStatementService::PARSER]);
        $l = DB::table('fs_source_lines')->insertGetId(['filing_sheet_id' => $s, 'source_row' => 6, 'source_order' => 1, 'original_label_id' => 'Jumlah aset']);
        DB::table('fs_fact_values')->insert(['source_line_id' => $l, 'period_key' => '2026-Q3', 'period_end' => '2026-09-30', 'period_kind' => 'INSTANT', 'period_basis' => 'REPORTED_INSTANT', 'source_cell' => 'B6', 'raw_numeric' => 4.45e9, 'normalized_numeric' => 4.45e9]);

        // Yang sedang tampil: EOD 29 Des dengan angka BUMI yang salah.
        $iss = array_map(fn ($i) => ['c' => 'X' . str_pad((string) $i, 3, '0', STR_PAD_LEFT), 'px' => 100, 'as' => 1], range(1, 120));
        foreach (['BUMI' => [220, 371e9], 'ASII' => [6000, 40.5e9]] as $k => [$px, $sh]) {
            $iss[] = ['c' => $k, 'n' => $k, 'px' => $px, 'sh' => $sh, 'as' => 4805440, 'mc' => $px * $sh, 'rk' => 7];
            File::put($this->berkas($k), json_encode(['QREAL' => ['as' => [4805440]], 'RISKDATA' => ['dates' => ['2026-09-30', '2026-12-29'], 'close' => [200, $px]], 'FLOWDATA' => ['n' => 1], 'SMIDATA' => null]));
        }
        File::put($this->inti(), 'window.__TERMINAL_DB = ' . json_encode(['iss' => $iss, 'DATES' => ['2026-12-23', '2026-12-29'], 'INDDATA' => ['tetap' => 1], 'PE_DAILY' => ['tetap' => 1], 'updated_at' => 'lama']) . ";\n");
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        File::deleteDirectory($this->folder);
        parent::tearDown();
    }

    private function berkas(string $kode): string
    {
        return "{$this->folder}/storage/app/terminal/terminal-data/{$kode}.json";
    }

    private function inti(): string
    {
        return "{$this->folder}/storage/app/terminal/avenir-terminal-data.js";
    }

    private function bacaInti(): array
    {
        return json_decode(rtrim(str_replace('window.__TERMINAL_DB = ', '', File::get($this->inti())), ";\n"), true);
    }

    private function proc(int $sisaMb, ?string $perintah = null): void
    {
        File::deleteDirectory("{$this->folder}/proc");
        File::ensureDirectoryExists("{$this->folder}/proc/77");
        File::put("{$this->folder}/proc/meminfo", 'MemAvailable:   ' . $sisaMb * 1024 . " kB\n");
        File::put("{$this->folder}/proc/77/cmdline", str_replace(' ', "\0", $perintah ?? 'php-fpm'));
    }

    public function test_bumi_jadi_benar_dengan_harga_yang_sedang_tampil_dan_hanya_sekali(): void
    {
        $this->assertTrue(BangunFundamentalSekaliCommand::perlu());
        $this->assertSame(0, Artisan::call('terminal:fundamental-sekali'), Artisan::output());

        $isi = json_decode(File::get($this->berkas('BUMI')), true);
        $this->assertEqualsWithDelta(4.45 * 17891, end($isi['QREAL']['as']), 1); // miliar rupiah
        $this->assertSame([200, 220], $isi['RISKDATA']['close']);
        $this->assertSame(['n' => 1], $isi['FLOWDATA']);

        $inti = $this->bacaInti();
        $bumi = array_column($inti['iss'], null, 'c')['BUMI'];
        $this->assertEqualsWithDelta(4.45 * 17891, $bumi['as'], 1);
        $this->assertSame([220, 7, 'Bumi Resources'], [(int) $bumi['px'], $bumi['rk'], $bumi['n']]);
        $this->assertSame(['tetap' => 1], $inti['PE_DAILY']);
        $this->assertArrayNotHasKey('tetap', $inti['INDDATA'], 'rasio sektor ikut dihitung ulang');
        $this->assertCount(122, $inti['iss']);
        $this->assertSame(1, $inti['iss'][0]['as']);

        $this->assertFalse(BangunFundamentalSekaliCommand::perlu());
        $this->assertFalse(BangunFundamentalSekaliCommand::sedangJalan());
        $this->assertSame([], glob("{$this->folder}/storage/app/terminal/{,terminal-data/}*.tmp.*", GLOB_BRACE));
    }

    /** BUMI dengan EPS seribu kali lipat (P/E 0,03) dulu menyeret P/E Coal Production ke 1,41. */
    public function test_satu_emiten_dengan_satuan_salah_tidak_menyeret_sub_sektornya(): void
    {
        $iss = $rasio = [];
        foreach (range(1, 12) as $i) {
            $iss[] = ['c' => "C{$i}", 's' => 'Energy', 'si' => 'Coal Production', 'mc' => $i === 1 ? 9e13 : 1e13];
            $rasio["C{$i}"] = ['periods' => ['2026-06-30', '2026-09-30'], 'per' => [11, $i === 1 ? 0.03 : 10], 'eps' => [20, $i === 1 ? 6970 : 20]];
        }
        $perintah = app(BangunFundamentalSekaliCommand::class);
        $r = (new \ReflectionMethod($perintah, 'rasioIndustri'))->invoke($perintah, $iss, $rasio, []);
        $this->assertEquals([11, 10], $r['ind']['Coal Production']['pe']);
    }

    public function test_mengalah_dan_tidak_mengubah_apa_pun_selama_server_sibuk(): void
    {
        $awal = [File::get($this->inti()), File::get($this->berkas('BUMI'))];
        foreach ([[550, null], [3000, 'node /x/node_modules/.bin/vite build'], [3000, 'php artisan fs:isi --detik=200'], [3000, 'php artisan terminal:build-data']] as [$sisa, $perintah]) {
            $this->proc($sisa, $perintah);
            Artisan::call('terminal:fundamental-sekali');
            $this->assertStringContainsString('Ditunda', Artisan::output());
            $this->assertTrue(BangunFundamentalSekaliCommand::perlu());
        }
        $this->proc(3000);
        Carbon::setTestNow(Carbon::parse('2026-12-30 18:58', 'Asia/Jakarta'));
        $this->assertFalse(BangunFundamentalSekaliCommand::perlu());
        $this->assertSame($awal, [File::get($this->inti()), File::get($this->berkas('BUMI'))]);
    }

    public function test_data_yang_sudah_dibangun_proses_lain_tidak_ditimpa(): void
    {
        $perintah = app(BangunFundamentalSekaliCommand::class);
        (new \ReflectionMethod($perintah, 'simpanInti'))->invoke($perintah, ['sudah' => ['BUMI' => ['c' => 'BUMI', 'px' => 999, 'as' => 5], 'ASII' => ['c' => 'ASII', 'px' => 6000, 'as' => 6]]]);
        $iss = array_column($this->bacaInti()['iss'], null, 'c');
        $this->assertSame([4805440, 6], [$iss['BUMI']['as'], $iss['ASII']['as']]);
    }

    public function test_berhenti_mencoba_kalau_berkali_kali_mati_di_tengah(): void
    {
        File::put("{$this->folder}/storage/app/terminal/fundamental-sekali.json", json_encode(['versi' => BangunFundamentalSekaliCommand::VERSI, 'selesai' => null, 'coba' => 5, 'sudah' => []]));
        $this->assertFalse(BangunFundamentalSekaliCommand::perlu());
        File::put("{$this->folder}/storage/app/terminal/fundamental-sekali.json", json_encode(['versi' => 'lama', 'selesai' => 'x', 'coba' => 5, 'sudah' => 900]));
        $this->assertTrue(BangunFundamentalSekaliCommand::perlu());
    }
}

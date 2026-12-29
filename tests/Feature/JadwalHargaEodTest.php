<?php

namespace Tests\Feature;

use App\Jobs\RebuildTerminalDataJob;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class JadwalHargaEodTest extends TestCase
{
    private string $gudang;

    private string $gudangAsli;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-28 16:45', 'Asia/Jakarta'));
        $this->gudangAsli = $this->app->storagePath();
        $this->gudang = sys_get_temp_dir().'/jadwal-eod-'.uniqid();
        File::makeDirectory($this->gudang.'/app/private/ringkasan_saham', 0755, true);
        File::copyDirectory($this->gudangAsli.'/framework', $this->gudang.'/framework');
        $this->app->useStoragePath($this->gudang);

        Schema::create('stock_prices', function ($t) {
            $t->id();
            $t->string('kode');
            $t->date('date');
            foreach (['open', 'high', 'low', 'close', 'last_price', 'value', 'foreign_buy', 'foreign_sell', 'foreign_net'] as $k) {
                $t->decimal($k, 20, 2)->nullable();
            }
            foreach (['volume', 'frequency', 'listed_shares'] as $k) {
                $t->bigInteger($k)->nullable();
            }
            $t->string('source')->nullable();
            $t->string('price_type')->default('close');
            $t->timestamps();
            $t->unique(['kode', 'date']);
        });
        Schema::create('foreign_flow_daily', function ($t) {
            $t->id();
            $t->date('date');
            $t->string('kode');
            foreach (['foreign_buy', 'foreign_sell'] as $k) {
                $t->decimal($k, 20, 2)->nullable();
            }
            $t->string('source')->nullable();
            $t->timestamps();
        });
        Schema::create('eod_uploads', function ($t) {
            $t->id();
            $t->string('filename');
            $t->string('file_path')->nullable();
            $t->date('trading_date')->nullable();
            $t->string('status')->default('pending');
            $t->integer('processed_rows')->default(0);
            $t->timestamps();
        });
        Schema::create('market_snapshots', function ($t) {
            $t->id();
            $t->date('date');
            $t->string('symbol_or_metric');
            $t->double('value')->nullable();
            $t->string('source')->nullable();
            $t->text('sparkline_json')->nullable();
            $t->timestamps();
        });
    }

    protected function tearDown(): void
    {
        $this->app->useStoragePath($this->gudangAsli);
        File::deleteDirectory($this->gudang);
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function simpan(string $kode, string $tanggal, array $isi): void
    {
        DB::table('stock_prices')->insert($isi + ['kode' => $kode, 'date' => $tanggal, 'open' => null, 'high' => null, 'low' => null, 'source' => 'ringkasan_saham']);
    }

    private function baris(string $kode, string $tanggal): ?object
    {
        return DB::table('stock_prices')->where('kode', $kode)->whereDate('date', $tanggal)->first();
    }

    /** @param array<string, array> $saham kode => [sebelumnya, open, tertinggi, terendah, penutupan, volume] */
    private function berkas(string $tanggal, array $saham): void
    {
        $lembar = new Spreadsheet;
        $isi = [['Kode Saham', 'Sebelumnya', 'Open Price', 'Tertinggi', 'Terendah', 'Penutupan', 'Volume', 'Foreign Buy', 'Foreign Sell']];
        foreach ($saham as $kode => $s) {
            $isi[] = [$kode, ...$s, 500, 200];
        }
        $lembar->getActiveSheet()->fromArray($isi, null, 'A1', true);
        (new Xlsx($lembar))->save($this->gudang.'/app/private/ringkasan_saham/Ringkasan Saham-'.str_replace('-', '', $tanggal).'.xlsx');
    }

    private function csv(string $tanggal, string $isi): void
    {
        File::makeDirectory($map = $this->gudang."/app/python_bridge/mb_$tanggal", 0755, true);
        File::put("$map/market_breadth_stock_detail.csv", $isi);
    }

    public function test_impor_1645_hanya_membaca_tujuh_hari_terakhir(): void
    {
        $this->berkas('2026-12-18', ['AAAA' => [100, 101, 110, 99, 105, 1000]]);
        $this->berkas('2026-12-23', ['AAAA' => [105, 106, 112, 104, 108, 2000]]);

        $this->artisan('eod:import-stored-files', ['--tanpa-terminal' => true])->assertSuccessful();
        $this->assertNull($this->baris('AAAA', '2026-12-18'));
        $this->assertEquals([106, 112, 104, 108, 300], array_map('floatval', [($r = $this->baris('AAAA', '2026-12-23'))->open, $r->high, $r->low, $r->close, $r->foreign_net]));

        $this->artisan('eod:import-stored-files', ['--since' => '2026-12-01', '--tanpa-terminal' => true])->assertSuccessful();
        $this->assertEquals(105, $this->baris('AAAA', '2026-12-18')->close);
    }

    public function test_harga_yang_sudah_disesuaikan_split_tidak_ditimpa(): void
    {
        // Split 1:5: di database sudah 1.000, di berkas bursa masih 5.000
        $this->simpan('SPLT', '2026-12-23', ['open' => 990, 'high' => 1010, 'low' => 980, 'close' => 1000, 'volume' => 5000]);
        $this->simpan('RATA', '2026-12-23', ['open' => 100, 'high' => 105, 'low' => 100, 'close' => 105, 'volume' => 10]);
        $this->simpan('HARI', '2026-12-28', ['open' => 200, 'high' => 210, 'low' => 195, 'close' => 205, 'volume' => 10, 'source' => 'yfinance']);
        $this->berkas('2026-12-23', ['SPLT' => [4900, 4950, 5050, 4900, 5000, 1000], 'RATA' => [100, 101, 110, 99, 105, 1000]]);
        $this->berkas('2026-12-28', ['HARI' => [200, 201, 220, 190, 215, 900]]);

        $this->artisan('eod:import-stored-files', ['--tanpa-terminal' => true])->expectsOutputToContain('1 dipertahankan')->assertSuccessful();

        $s = $this->baris('SPLT', '2026-12-23');
        $this->assertEquals([990, 1010, 980, 1000, 5000], array_map('floatval', [$s->open, $s->high, $s->low, $s->close, $s->volume]));
        $this->assertSame(0, DB::table('foreign_flow_daily')->where('kode', 'SPLT')->count());
        $this->assertEquals([101, 110, 99], array_map('floatval', [($r = $this->baris('RATA', '2026-12-23'))->open, $r->high, $r->low]));
        // Hari ini masih boleh diganti: harga sementara diganti harga penutupan resmi
        $this->assertEquals(215, $this->baris('HARI', '2026-12-28')->close);
    }

    public function test_jadwal_1730_tidak_mengosongkan_harga_dan_melewati_hari_lama(): void
    {
        $this->simpan('BBCA', '2026-12-28', ['open' => 100, 'high' => 110, 'low' => 95, 'close' => 105, 'last_price' => 101, 'volume' => 1000, 'listed_shares' => 777]);
        $this->simpan('SPLT', '2026-12-23', ['open' => 990, 'high' => 1010, 'low' => 980, 'close' => 1000, 'volume' => 5000]);
        $this->simpan('LAMA', '2026-12-10', ['open' => 50, 'high' => 55, 'low' => 45, 'close' => 52, 'volume' => 1]);
        $lama = "symbol,close,previous,return_pct,volume,trading_value,foreign_buy,foreign_sell\n";   // format lama: tanpa open, high, low
        $this->csv('2026-12-28', $lama."BBCA,105,100,0.05,2000,210000,500,200\nBARU,50,49,0.02,10,500,,\n");
        $this->csv('2026-12-23', $lama."SPLT,5000,4900,0.02,1000,5000000,10,5\n");
        $this->csv('2026-12-10', $lama."LAMA,52,51,0.02,999,1,0,0\n");

        $this->artisan('deskbrief:rebuild-foreign-flow --hari=7')->assertSuccessful();

        $b = $this->baris('BBCA', '2026-12-28');
        $this->assertEquals([100, 110, 95, 105, 100, 2000, 777, 300], array_map('floatval', [$b->open, $b->high, $b->low, $b->close, $b->last_price, $b->volume, $b->listed_shares, $b->foreign_net]));
        $this->assertEquals([null, 50], [($n = $this->baris('BARU', '2026-12-28'))->open, (float) $n->close]);
        $this->assertEquals([1000, 5000], array_map('floatval', [($s = $this->baris('SPLT', '2026-12-23'))->close, $s->volume]));
        $this->assertEquals(1, $this->baris('LAMA', '2026-12-10')->volume);
        $this->assertSame(['2026-12-23', '2026-12-28'], DB::table('market_snapshots')->orderBy('date')->pluck('date')->map(fn ($d) => substr($d, 0, 10))->all());
    }

    public function test_impor_desember_sekali_jalan_hanya_di_demo(): void
    {
        Queue::fake();
        $this->simpan('RATA', '2026-12-02', ['open' => 100, 'high' => 105, 'low' => 100, 'close' => 105, 'volume' => 10]);
        $this->berkas('2026-12-02', ['RATA' => [100, 101, 110, 99, 105, 1000]]);
        $this->berkas('2026-11-30', ['RATA' => [100, 101, 110, 99, 105, 1000]]);
        $migrasi = require database_path('migrations/2026_12_26_180000_impor_berkas_desember_demo.php');

        config(['app.url' => 'https://researchavenir.com']);
        $migrasi->up();
        $this->assertEquals(105, $this->baris('RATA', '2026-12-02')->high);

        config(['app.url' => 'https://demo.researchavenir.com', 'queue.default' => 'database']);
        ob_start();
        $migrasi->up();
        $catatan = ob_get_clean();
        $this->assertStringContainsString('2026-12-02 (1 emiten ditulis', $catatan);
        $this->assertEquals(110, $this->baris('RATA', '2026-12-02')->high);
        $this->assertNull($this->baris('RATA', '2026-11-30'));
        Queue::assertPushed(RebuildTerminalDataJob::class, 1);
    }
}

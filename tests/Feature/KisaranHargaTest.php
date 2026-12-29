<?php

namespace Tests\Feature;

use App\Http\Controllers\DeskBriefController;
use App\Imports\StockSummaryImport;
use App\Services\AvenirTerminalFlowService;
use App\Services\Harga\IsiKisaranDemo;
use App\Services\Harga\KisaranHarga;
use App\Services\MarketDataService;
use App\Services\MarketIntelligence\BreadthService;
use App\Services\MarketIntelligence\PythonBridge;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class KisaranHargaTest extends TestCase
{
    private const BERKAS = 'docs/PRD/ringaksansahammei2026/Ringkasan Saham-20260504.xlsx';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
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
    }

    private function harga(string $kode, string $tanggal, ?float $o, ?float $h, ?float $l, float $c, ?float $kemarin = null): void
    {
        DB::table('stock_prices')->insert(['kode' => $kode, 'date' => $tanggal, 'open' => $o, 'high' => $h, 'low' => $l, 'close' => $c,
            'last_price' => $kemarin, 'volume' => 1000, 'value' => $c * 1000, 'updated_at' => '2026-01-01 00:00:00']);
    }

    /** Hari dengan 120 saham lain: `buatan` berarti semuanya tanpa sumbu, seperti unggahan lama. */
    private function ramai(string $tanggal, bool $buatan): void
    {
        DB::table('stock_prices')->insert(array_map(fn ($i) => ['kode' => "Z$i", 'date' => $tanggal, 'open' => 100, 'close' => 105,
            'high' => $buatan ? 105 : 110, 'low' => $buatan ? 100 : 95, 'volume' => 1000, 'value' => 105000], range(1, 120)));
    }

    private function baris(string $kode, string $tanggal): array
    {
        $r = DB::table('stock_prices')->where('kode', $kode)->whereDate('date', $tanggal)->first();

        return array_map(fn ($v) => $v === null ? null : (float) $v, [$r->open, $r->high, $r->low, $r->close]);
    }

    private function grafik(string $kode): array
    {
        $pasar = Mockery::mock(MarketDataService::class);
        $pasar->shouldReceive('getHistoricalData')->andReturn(['points' => []]);

        return app(DeskBriefController::class)->realtimeChart($kode, request(), $pasar)->getData(true);
    }

    public function test_unggahan_admin_menyimpan_harga_buka_tertinggi_dan_terendah(): void
    {
        exec('python3 -c "import pandas, openpyxl" 2>&1', $_, $gagal);
        if ($gagal) {
            $this->markTestSkipped('pandas tidak terpasang');
        }
        foreach (['market_snapshots' => fn ($t) => [$t->id(), $t->date('date'), $t->string('symbol_or_metric'), $t->double('value')->nullable(), $t->string('source')->nullable(), $t->text('sparkline_json')->nullable(), $t->timestamps()],
            'foreign_flow_daily' => fn ($t) => [$t->id(), $t->date('date'), $t->string('kode'), $t->double('foreign_buy')->nullable(), $t->double('foreign_sell')->nullable(), $t->string('source')->nullable(), $t->timestamps(), $t->unique(['date', 'kode'])]] as $tabel => $isi) {
            Schema::create($tabel, function ($t) use ($isi) {
                $isi($t);
            });
        }
        // baris lama buatan ikut dibetulkan saat berkasnya diunggah ulang
        $this->harga('BBCA', '2026-05-04', 5850, 5900, 5850, 5900, 5850);

        try {
            (new BreadthService(new PythonBridge))->calculateAndStore('2026-05-04', base_path(self::BERKAS), '', '');
        } catch (\Throwable) {
            // langkah sesudah harga (rotasi sektor, dan seterusnya) butuh tabel lain yang tidak diuji di sini
        }

        $this->assertSame([5800.0, 5950.0, 5800.0, 5900.0], $this->baris('BBCA', '2026-05-04'));
        $this->assertSame([11000.0, 11125.0, 10850.0, 10975.0], $this->baris('AADI', '2026-05-04'));
        // Open Price kosong di berkas bursa: tetap kosong, tertinggi dan terendahnya tersimpan
        $this->assertSame([null, 42.0, 41.0, 42.0], $this->baris('ABBA', '2026-05-04'));
        $this->assertGreaterThan(900, DB::table('stock_prices')->count());
    }

    public function test_grafik_technical_menandai_hari_tanpa_kisaran(): void
    {
        $this->ramai('2026-09-01', false);
        $this->ramai('2026-09-03', true);
        $this->ramai('2026-12-10', false);
        $this->ramai('2026-12-23', true);
        $this->harga('UJIX', '2026-09-01', 100, 110, 95, 105);
        $this->harga('UJIX', '2026-09-03', 105, 108, 105, 108, 105);   // buatan: buka = penutupan kemarin
        $this->harga('UJIX', '2026-10-05', null, 112, 104, 109);       // harga buka kosong di bursa
        $this->harga('UJIX', '2026-12-10', 109, 112, 109, 112);        // memang tanpa sumbu di hari yang datanya lengkap
        $this->harga('UJIX', '2026-12-22', 112, null, null, 111);
        $this->harga('UJIX', '2026-12-23', 111, 113, 111, 113, 111);

        $j = $this->grafik('UJIX');

        $this->assertSame(['2026-09-03', '2026-12-23'], array_keys(KisaranHarga::hariBuatan()));
        $this->assertSame(['2026-09-03', '2026-10-05', '2026-12-23'], $j['tanpaBuka']);
        $this->assertSame(['2026-09-03', '2026-12-22', '2026-12-23'], $j['tanpaKisaran']);
        $this->assertEquals([110, 108, 112, 112, 112, 113], $j['high']);
        $this->assertEquals([95, 108, 104, 109, 111, 113], $j['low']);
        $this->assertEquals([100, 108, 109, 109, 112, 113], $j['open']);
    }

    public function test_flow_memakai_sumbu_asli_walau_harga_buka_kosong(): void
    {
        $this->ramai('2026-12-23', true);
        $this->harga('UJIX', '2026-10-05', null, 112, 104, 109);
        $this->harga('UJIX', '2026-10-06', 109, 115, 108, 110);
        $this->harga('UJIX', '2026-12-23', 111, 113, 111, 113, 111);

        $h = (new \ReflectionMethod(AvenirTerminalFlowService::class, 'harga'))->invoke(app(AvenirTerminalFlowService::class), 'UJIX');

        $this->assertEquals([0, 109, 0], $h['o']);
        $this->assertEquals([112, 115, 113], $h['h']);
        $this->assertEquals([104, 108, 113], $h['l']);
        $this->assertSame(['2026-12-23'], $h['tanpa']);
    }

    private function salinan(): string
    {
        $berkas = tempnam(sys_get_temp_dir(), 'uni');
        file_put_contents($berkas, json_encode(['uni' => ['days' => ['2026-09-03', '2026-09-04'], 'e' => [
            'AAAA' => ['o' => [102, null], 'h' => [112, 111], 'l' => [101, 103], 'c' => [108, 109]],
            'BELA' => ['o' => [102, 102], 'h' => [112, 112], 'l' => [101, 101], 'c' => [108, 108]],
            'BENR' => ['o' => [102, 102], 'h' => [112, 112], 'l' => [101, 101], 'c' => [108, 108]],
        ]]]));

        return $berkas;
    }

    private function dataDemo(): void
    {
        $this->harga('AAAA', '2026-09-03', 105, 108, 105, 108, 105);
        $this->harga('AAAA', '2026-09-04', 108, 109, 108, 109, 108);
        $this->harga('BELA', '2026-09-03', 26, 27, 26, 27, 26);        // penutupan sudah disesuaikan split
        $this->harga('BENR', '2026-09-03', 103, 115, 100, 108);        // sudah punya sumbu, walau beda dari salinan
        $this->harga('LAIN', '2026-09-03', 50, 51, 50, 51);            // tidak ada di salinan
    }

    public function test_isi_demo_hanya_mengganti_baris_buatan_dan_bisa_dibatalkan(): void
    {
        config(['app.url' => 'https://demo.researchavenir.com']);
        $this->dataDemo();
        $semula = DB::table('stock_prices')->orderBy('id')->get()->toArray();
        $isi = app(IsiKisaranDemo::class);
        $harap = ['diisi' => 2, 'sudah_punya_sumbu' => 1, 'sudah_sama' => 0, 'penutupan_beda' => 1, 'tidak_ada_di_salinan' => 1];

        $this->assertSame($harap, $isi->jalankan(false, $this->salinan()));
        $this->assertEquals($semula, DB::table('stock_prices')->orderBy('id')->get()->toArray());

        $this->assertSame($harap, $isi->jalankan(true, $this->salinan()));
        $this->assertSame([102.0, 112.0, 101.0, 108.0], $this->baris('AAAA', '2026-09-03'));
        $this->assertSame([null, 111.0, 103.0, 109.0], $this->baris('AAAA', '2026-09-04'));
        $r = DB::table('stock_prices')->where('kode', 'AAAA')->first();
        $this->assertSame(['2026-01-01 00:00:00', 105.0, 1000], [$r->updated_at, (float) $r->last_price, (int) $r->volume]);
        $this->assertSame([26.0, 27.0, 26.0, 27.0], $this->baris('BELA', '2026-09-03'));

        // dijalankan lagi tidak mengubah apa-apa dan tidak menimpa cadangan
        $this->assertSame(0, $isi->jalankan(true, $this->salinan())['diisi']);

        // baris yang sesudahnya diunggah ulang tidak ikut dikembalikan
        DB::table('stock_prices')->where('kode', 'AAAA')->whereDate('date', '2026-09-04')->update(['open' => 107]);
        $this->assertSame(1, $isi->batalkan());
        $this->assertSame([105.0, 108.0, 105.0, 108.0], $this->baris('AAAA', '2026-09-03'));
        $this->assertSame([107.0, 111.0, 103.0, 109.0], $this->baris('AAAA', '2026-09-04'));
        $this->assertSame(0, DB::table(IsiKisaranDemo::CADANGAN)->count());
    }

    public function test_di_luar_demo_tidak_ada_yang_berubah(): void
    {
        Queue::fake();
        $this->dataDemo();
        $semula = DB::table('stock_prices')->orderBy('id')->get()->toArray();
        $migrasi = require database_path('migrations/2026_12_26_140000_isi_kisaran_harga_demo.php');

        foreach (['https://researchavenir.com', 'http://localhost', ''] as $alamat) {
            config(['app.url' => $alamat]);
            $migrasi->up();
            $this->artisan('demo:isi-kisaran-harga --tulis')->assertSuccessful();
            try {
                app(IsiKisaranDemo::class)->jalankan();
                $this->fail('Harus ditolak di luar Demo.');
            } catch (RuntimeException) {
            }
        }
        // database Live tetap ditolak walau alamatnya tertulis Demo
        config(['app.url' => 'https://demo.researchavenir.com']);
        $nama = DB::connection()->getDatabaseName();
        DB::connection()->setDatabaseName('db_avenir_live');
        $this->assertFalse(IsiKisaranDemo::diDemo());
        DB::connection()->setDatabaseName($nama);

        $this->assertEquals($semula, DB::table('stock_prices')->orderBy('id')->get()->toArray());
        $this->assertFalse(Schema::hasTable(IsiKisaranDemo::CADANGAN));
        Queue::assertNothingPushed();
    }

    public function test_berkas_lama_di_server_diimpor_dengan_kisaran_aslinya(): void
    {
        $this->assertSame(['open' => null, 'high' => 42.0, 'low' => 41.0], StockSummaryImport::normalizeOhlc(0, 42, 41));
        $this->assertSame(['open' => 5800.0, 'high' => null, 'low' => null], StockSummaryImport::normalizeOhlc(5800, 0, 0));
    }
}

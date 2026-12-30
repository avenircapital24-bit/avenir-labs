<?php

namespace Tests\Feature;

use App\Console\Commands\CalculateWatchlistCommand;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\WatchlistController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/** Harga pembukaan, tertinggi, dan terendah yang kosong tetap kosong, jadi Watchlist tidak menampilkan sinyal dari angka tebakan. */
class WatchlistOpenKosongTest extends TestCase
{
    private string $folder;
    private string $lama;

    protected function setUp(): void
    {
        parent::setUp();
        $this->lama = storage_path();
        $this->folder = sys_get_temp_dir() . '/watchlist-open-' . bin2hex(random_bytes(6));
        $this->app->useStoragePath($this->folder);
        File::ensureDirectoryExists(storage_path('app'));
        Schema::dropIfExists('stock_prices');
        Schema::dropIfExists('master_stocks');
        Schema::create('master_stocks', function ($t) {
            $t->string('code');
            $t->string('name')->nullable();
            $t->string('logo_url')->nullable();
        });
        Schema::create('stock_prices', function ($t) {
            $t->string('kode');
            $t->date('date');
            foreach (['open', 'high', 'low', 'close', 'volume', 'value', 'frequency', 'listed_shares', 'foreign_net'] as $k) {
                $t->double($k)->nullable();
            }
        });
    }

    protected function tearDown(): void
    {
        $this->app->useStoragePath($this->lama);
        File::deleteDirectory($this->folder);
        parent::tearDown();
    }

    /** 40 hari bursa. Hari terakhir naik 5%, bedanya hanya di harga pembukaan dan rentangnya. */
    private function uni(): array
    {
        $akhir = ['ASLI' => ['open' => 1020, 'high' => 1060, 'low' => 1010], 'KOSG' => ['open' => null, 'high' => 1060, 'low' => 1010], 'SATU' => ['open' => null, 'high' => 1050, 'low' => 1050]];
        $hari = [];
        for ($t = strtotime('2026-11-02'); count($hari) < 40; $t += 86400) {
            date('N', $t) < 6 && $hari[] = date('Y-m-d', $t);
        }
        foreach ($akhir as $kode => $ujung) {
            foreach ($hari as $i => $tanggal) {
                $baris = $i === 39 ? $ujung + ['close' => 1050] : ['open' => 1000, 'high' => 1010, 'low' => 990, 'close' => 1000 + $i % 3];
                $kode === 'SATU' && $i === 20 || DB::table('stock_prices')->insert($baris + ['kode' => $kode, 'date' => $tanggal, 'volume' => 20e6, 'value' => 20e9, 'frequency' => 5000, 'listed_shares' => 1e10, 'foreign_net' => 0]);
            }
        }
        $perintah = app(CalculateWatchlistCommand::class);
        $perintah->setOutput(new \Illuminate\Console\OutputStyle(new \Symfony\Component\Console\Input\ArrayInput([]), new \Symfony\Component\Console\Output\NullOutput()));

        return json_decode(File::get((new \ReflectionMethod($perintah, 'buildDynamicUniJson'))->invoke($perintah)), true);
    }

    public function test_harga_kosong_dan_hari_tanpa_transaksi_tidak_diisi_tebakan(): void
    {
        $e = $this->uni()['e'];

        $this->assertEquals([1020, 1060, 1010], [end($e['ASLI']['o']), end($e['ASLI']['h']), end($e['ASLI']['l'])]);
        $this->assertNull(end($e['KOSG']['o']));
        $this->assertEquals([null, 1050, 1050, null], [end($e['SATU']['o']), end($e['SATU']['h']), end($e['SATU']['l']), end($e['SATU']['bo'])], 'satu harga sehari tidak dilebarkan');
        $this->assertSame([null, null, null, null, 0], array_map(fn ($k) => $e['SATU'][$k][20], ['o', 'h', 'l', 'bo', 'v']));
        $this->assertEquals($e['SATU']['c'][19], $e['SATU']['c'][20]);
    }

    public function test_gap_up_holding_hanya_dari_harga_pembukaan_asli(): void
    {
        $this->uni();
        $proses = new Process(['node', base_path('scripts/build_watchlist_trading.mjs'), storage_path('app/uni_dynamic.json'), storage_path('app/watchlist_latest.json')]);
        $proses->mustRun();
        $hasil = json_decode(File::get(storage_path('app/watchlist_latest.json')), true);

        $gap = null;
        $semua = [];
        foreach ($hasil['sections'] as $s) {
            foreach ($s['screeners'] as $x) {
                $x['name'] === 'Gap Up Holding' && $gap = array_column($x['stocks'], 'symbol');
                foreach ($x['stocks'] as $st) {
                    $semua[$st['symbol']] = $st;
                }
            }
        }
        $this->assertSame(['ASLI'], $gap);
        $this->assertArrayHasKey('KOSG', $semua, 'emitennya tetap masuk screener lain');
        $this->assertSame([null, null], [$semua['KOSG']['o'], $semua['KOSG']['gap']]);
    }

    public function test_rincian_saham_tidak_memakai_angka_contoh_saat_datanya_kosong(): void
    {
        $saham = ['symbol' => 'KOSG', 'close' => 1050, 'trade_date' => '2026-12-29', 'atr' => 2.0, 'dist_ma5' => 1.0];
        File::put(storage_path('app/watchlist_latest.json'), json_encode(['trade_date' => '2026-12-29', 'next_session' => '2026-12-30', 'history' => [], 'days' => [],
            'sections' => [['id' => 'hit', 'name' => 'HIT', 'screeners' => [['id' => 'a', 'name' => 'A', 'tier' => 1, 'stocks' => [$saham]]]]],
            'consensus' => ['active' => [$saham + ['entry_ret' => null, 'entry_pending' => true]]]]));
        $d = app(WatchlistController::class)->showStock('KOSG', Request::create('/api/watchlist/stock/KOSG'))->getData(true);

        $this->assertSame([null, null, true], [$d['entry']['ret'], $d['entry']['date'], $d['entry']['pending']]);
        $this->assertSame([null, null, null, null], array_map(fn ($k) => $d['metrics'][$k], ['cls_pos', 'bid_offer', 'turnover', 'mcap_t']));
    }

    public function test_target_harga_di_versi_mesin_pencari_sama_dengan_kartunya(): void
    {
        $tulis = fn ($harga) => preg_replace('/\s+/', ' ', strip_tags(view('partials.crawler-prerender', ['page' => ['component' => 'V2/KatalogDetail', 'props' => ['research' => ['title' => 'T', 'ticker' => 'LHX', 'target_price' => $harga]]]])->render()));

        $this->assertStringContainsString('Target Harga: US$295', $tulis('$295'));
        $this->assertStringContainsString('Target Harga: Rp 4.500', $tulis('4.500'));
        $this->assertStringNotContainsString('Rp 0', $tulis('$295'));
        $this->assertSame('Tidak ada target', HomeController::formatTargetPriceDisplay(null));
    }
}

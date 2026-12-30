<?php

namespace Tests\Feature;

use App\Jobs\PersistYFinanceStockPricesJob;
use App\Services\MarketDataService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ChartReadOnlyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate', ['--path' => [
            'database/migrations/2026_06_14_072122_create_stock_prices_table.php',
            'database/migrations/2026_06_03_012335_create_settings_table.php',
        ]])->assertSuccessful();
        Queue::fake();
        Http::preventStrayRequests();
    }

    private function fixture(string $interval): array
    {
        return ['chart' => ['result' => [[
            'meta' => ['dataGranularity' => $interval],
            'timestamp' => [strtotime('2026-01-05 10:00:00 UTC')],
            'indicators' => ['quote' => [['open' => [98], 'close' => [100], 'high' => [102], 'low' => [97]]]],
        ]]]];
    }

    public function test_guest_charts_never_schedule_price_writes(): void
    {
        Http::fake(['*' => Http::response($this->fixture('1wk'))]);
        foreach (['3Y', '5Y'] as $range) {
            $this->getJson('/api/market-chart/BBCA?range='.$range)->assertOk()->assertJsonPath('points.0.close', 100);
        }
        Queue::assertNotPushed(PersistYFinanceStockPricesJob::class);
        $this->assertDatabaseCount('stock_prices', 0);
    }

    public function test_import_requires_confirmed_daily_data_and_never_replaces_eod(): void
    {
        Http::fake(['*' => Http::sequence()->push($this->fixture('1wk'))->push($this->fixture('1d'))]);
        $service = new MarketDataService;
        $this->assertSame([], $service->getHistoricalData('BBCA', '3Y', true)['points']);
        $points = $service->getHistoricalData('BBCA', '3Y', true)['points'];
        Http::assertSent(fn ($request) => $request['interval'] === '1d');
        (new PersistYFinanceStockPricesJob('BBCA', $points))->handle();
        (new PersistYFinanceStockPricesJob('BBCA', $points, '1wk'))->handle();
        $this->assertDatabaseCount('stock_prices', 0);
        DB::table('stock_prices')->insert(['kode' => 'BBCA', 'date' => '2026-01-05', 'source' => 'excel_eod', 'close' => 125]);
        (new PersistYFinanceStockPricesJob('BBCA', $points, '1d'))->handle();
        $this->assertDatabaseHas('stock_prices', ['kode' => 'BBCA', 'source' => 'excel_eod', 'close' => 125]);
        (new PersistYFinanceStockPricesJob('BBRI', $points, '1d'))->handle();
        $this->assertDatabaseHas('stock_prices', ['kode' => 'BBRI', 'source' => 'yfinance', 'close' => 100]);
    }

    public function test_grafik_terminal_membawa_data_asing_dan_frekuensi_tanpa_menghitung_ganda(): void
    {
        // kolomnya ditambah di sini karena migrasi aslinya memakai perintah khusus MySQL
        \Illuminate\Support\Facades\Schema::table('stock_prices', function ($t) {
            $t->bigInteger('foreign_buy')->nullable();
            $t->bigInteger('foreign_sell')->nullable();
        });
        $baris = fn (string $tgl, array $isi) => DB::table('stock_prices')->insert($isi + ['kode' => 'BBCA', 'date' => $tgl, 'source' => 'excel_eod', 'open' => 100, 'high' => 110, 'low' => 90]);
        $baris('2026-01-05', ['close' => 100, 'volume' => 1000, 'value' => 105000, 'frequency' => 12, 'foreign_buy' => 400, 'foreign_sell' => 100]);
        $baris('2026-01-06', ['close' => 100, 'volume' => 1000, 'value' => 105000, 'frequency' => 12, 'foreign_buy' => 400, 'foreign_sell' => 100]); // salinan hari sebelumnya
        $baris('2026-01-07', ['close' => 102, 'volume' => 2000, 'value' => 0, 'frequency' => 0, 'foreign_buy' => 0, 'foreign_sell' => 50]); // nilai dan frekuensi belum tercatat
        $baris('2026-01-08', ['close' => 103, 'volume' => 500, 'value' => 51000, 'frequency' => 7, 'foreign_buy' => null, 'foreign_sell' => null]);
        $baris('2026-01-09', ['close' => 103, 'volume' => 0, 'value' => 0, 'frequency' => 0, 'foreign_buy' => 0, 'foreign_sell' => 0]); // tidak ada transaksi
        $baris('2026-01-10', ['close' => 104, 'volume' => 900, 'value' => 93000, 'frequency' => 9, 'foreign_buy' => 10, 'foreign_sell' => 10]); // Sabtu
        \Illuminate\Support\Facades\Cache::put('terminal_ohlc_sync_BBCA', true, 60);

        $r = app(\App\Http\Controllers\DeskBriefController::class)->realtimeChart('BBCA', \Illuminate\Http\Request::create('/', 'GET', ['bursa' => 1]), new MarketDataService)->getData(true);
        $this->assertSame([42000, null, 0, null, null, null], $r['asingBeli']);
        $this->assertSame([10500, null, 5100, null, null, null], $r['asingJual']);
        $this->assertSame([105000, null, 204000, 51000, null, null], $r['nilai']);
        $this->assertSame([12, null, null, 7, null, null], $r['frek']);
        $this->assertCount(6, $r['dates']);
        $this->assertArrayNotHasKey('close', $r);
        $harga = app(\App\Http\Controllers\DeskBriefController::class)->realtimeChart('BBCA', request(), new MarketDataService)->getData(true);
        $this->assertSame([1000, 1000, 2000, 500, 0, 900], array_map('intval', $harga['vol']));
        $this->assertSame($r['dates'], $harga['dates']);
        $this->assertArrayNotHasKey('frek', $harga);

        // saham sepi: harga, volume, dan nilainya sama dua hari berturut-turut, tetapi transaksinya berbeda
        DB::table('stock_prices')->where('date', '2026-01-06')->update(['frequency' => 11]);
        $this->assertSame([12, 11], array_slice(\App\Services\Harga\DataBursa::deret('BBCA')['frek'], 0, 2));
    }
}

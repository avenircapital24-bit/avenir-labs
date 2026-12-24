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
}
<?php

namespace Tests\Unit;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Sinkron yang berhasil harus selesai sampai akhir: cache tab Flow dibuang dan ringkasannya tercatat. */
class SinkronBroksumSelesaiTest extends TestCase
{
    use RefreshDatabase;

    public function test_sinkron_yang_berhasil_membuang_cache_flow_dan_mencatat_ringkasan(): void
    {
        config(['services.invezgo.api_key' => 'test-key', 'services.invezgo.base_url' => 'https://api.invezgo.com', 'services.invezgo.monthly_limit' => 30000]);
        Http::preventStrayRequests();
        Http::fake(['https://api.invezgo.com/*' => Http::response([
            ['code' => 'YP', 'buy_volume' => 1000, 'buy_value' => 50000, 'buy_freq' => 2, 'buy_avg' => 50, 'sell_volume' => 0, 'sell_value' => 0, 'sell_freq' => 0, 'sell_avg' => null],
        ])]);
        Mail::fake();
        DB::table('stock_prices')->insert(['kode' => 'ACES', 'date' => '2026-12-07', 'volume' => 1000]);
        Cache::put('avenir_flow_sme_v4_ACES', ['lama' => true], 600);

        $this->artisan('broker:sync-from-invezgo', ['--ticker' => 'ACES', '--date' => '2026-12-07'])->assertSuccessful();

        $this->assertDatabaseHas('broker_summaries', ['kode' => 'ACES', 'date' => '2026-12-07', 'broker_code' => 'YP', 'buy_lot' => 10]);
        $this->assertFalse(Cache::has('avenir_flow_sme_v4_ACES'));
        $this->assertDatabaseHas('api_sync_logs', ['provider' => 'invezgo', 'endpoint' => '/analysis/summary/stock/batch', 'status' => 'success']);
    }
}

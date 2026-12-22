<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class PicksConsensusHistoryTest extends TestCase
{
    public function test_reconstruction_is_separate_and_uses_only_valid_eod_sessions(): void
    {
        $root = sys_get_temp_dir().'/picks-reconstruct-'.bin2hex(random_bytes(8));
        $old = storage_path();
        $this->app->useStoragePath($root);
        try {
            DB::statement('CREATE TABLE stock_prices (id INTEGER PRIMARY KEY, kode TEXT, date TEXT, price_type TEXT, open REAL, high REAL, low REAL, close REAL, last_price REAL, volume REAL, value REAL, frequency INTEGER, foreign_net REAL, listed_shares REAL)');
            config(['app.url' => 'https://demo.researchavenir.com', 'services.picks_mcp.demo_database' => DB::connection()->getDatabaseName()]);
            for ($i = 0; $i < 35; $i++) {
                $date = \Carbon\CarbonImmutable::parse('2025-01-01')->addDays($i)->toDateString();
                DB::table('stock_prices')->insert(['kode' => 'BBCA', 'date' => $date, 'price_type' => 'close', 'open' => 100, 'high' => $i === 33 ? 99 : 105, 'low' => 99, 'close' => 100, 'last_price' => 100, 'volume' => 10000000, 'value' => 3000000000, 'frequency' => 1000, 'foreign_net' => 0, 'listed_shares' => 1000000000]);
            }
            $this->artisan('picks:reconstruct-consensus', ['from' => '2025-01-01', 'to' => '2025-02-04'])->assertSuccessful();
            $dir = storage_path('app/picks-watchlist/reconstructed');
            $index = json_decode(File::get($dir.'/index.json'), true);
            $this->assertCount(14, $index['dates']);
            $this->assertSame('2025-01-22', $index['dates'][0]);
            $this->assertSame(1, $index['provenance']['invalid_ohlc_rows']);
            $this->assertSame('missing', $index['provenance']['bid_offer_method']);
            $this->assertFileExists($dir.'/consensus.csv');
            $this->assertFileDoesNotExist(storage_path('app/watchlist_latest.json'));
            config(['services.picks_mcp.token' => str_repeat('t', 40)]);
            $args = ['from' => '2025-01-01', 'to' => '2025-02-04', 'dataset' => 'reconstructed'];
            $call = function ($arguments) {
                $r = $this->withToken(str_repeat('t', 40))->postJson('https://demo.researchavenir.com/api/mcp/picks', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'get_picks_consensus_history', 'arguments' => $arguments]])->assertOk()->json('result');
                return json_decode($r['content'][0]['text'], true, flags: JSON_THROW_ON_ERROR);
            };
            $first = $call($args);
            $this->assertCount(10, $first['sessions']);
            $this->assertSame(10, $first['next_offset']);
            $last = $call($args + ['offset' => 10]);
            $this->assertCount(4, $last['sessions']);
            $this->assertNull($last['next_offset']);
            $this->assertFalse($last['verified_for_order']);
        } finally {
            $this->app->useStoragePath($old);
            File::deleteDirectory($root);
        }
    }
}
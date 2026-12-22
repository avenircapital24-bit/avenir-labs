<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\PicksMcpController;
use App\Models\OrderDeskConfig;
use App\Models\OrderDeskOrder;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class PicksMcpTest extends TestCase
{
    public function test_queue_and_confirmation_update_demo_ledger_once(): void
    {
        $root = sys_get_temp_dir().'/picks-mcp-'.bin2hex(random_bytes(8));
        $oldStorage = storage_path();
        $this->app->useStoragePath($root);
        try {
            $migration = fn ($name) => require database_path('migrations/'.$name.'.php');
            $migration('2026_11_23_200000_create_order_desk_tables')->up();
            $migration('2026_12_19_220000_add_picks_evidence_to_order_desk_orders')->up();
            $migration('2026_12_21_210000_create_picks_oauth_tables')->up();
            OrderDeskConfig::create(['pf' => 'picks', 'seed' => ['date' => '2026-12-18', 'cash' => 100000000, 'hold' => []]]);
            File::ensureDirectoryExists(storage_path('app/picks-da'));
            File::put(storage_path('app/watchlist_uni_full.json'), json_encode([
                'days' => ['2026-12-18', '2026-12-21'], 'e' => ['BBCA' => ['c' => [100, 105]]],
            ]));
            $token = 'picks_'.str_repeat('a', 64);
            config(['services.picks_mcp.demo_database' => DB::connection()->getDatabaseName(), 'services.picks_mcp.allow_write' => true,
                'services.picks_mcp.owner_id' => 'owner', 'services.picks_mcp.client_id' => 'test', 'services.picks_mcp.client_secret' => str_repeat('s', 32), 'services.picks_mcp.redirect_uri' => 'https://chatgpt.com/test']);
            $binding = (new \ReflectionMethod(\App\Http\Controllers\Api\PicksOAuthController::class, 'binding'))->invoke(null, 'picks:demo picks:demo:order-desk:write');
            $grant = DB::table('picks_oauth_grants')->insertGetId(['owner_id' => 'owner', 'binding' => $binding, 'challenge' => str_repeat('a',43), 'code_expires' => 0]);
            DB::table('picks_oauth_tokens')->insert(['hash' => hash('sha256', $token), 'grant_id' => $grant, 'expires' => strtotime('2026-12-22T00:00:00+07:00')]);
            $dir = storage_path('app/picks-watchlist/demo');
            File::ensureDirectoryExists($dir);
            $card = ['symbol' => 'BBCA', 'close' => 100, 'net_score' => 3];
            File::put($dir.'/index.json', json_encode(['origin' => 'demo', 'snapshot_id' => 'fixture', 'dates' => ['2026-12-18']]));
            File::put($dir.'/2026-12-18.json', json_encode(['trade_date' => '2026-12-18', 'next_session' => '2026-12-21', 'provenance' => ['origin' => 'demo', 'snapshot_id' => 'fixture'], 'consensus' => ['active' => [$card], 'active4' => [], 'active3' => [$card], 'removed' => []]]));
            $this->withToken($token);
            $call = function ($name, $arguments = []) {
                $result = $this->postJson('https://demo.researchavenir.com/api/mcp/picks', [
                    'jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => compact('name', 'arguments'),
                ])->assertOk()->json('result');
                $this->assertArrayNotHasKey('isError', $result, $result['content'][0]['text']);
                return json_decode($result['content'][0]['text'], true, flags: JSON_THROW_ON_ERROR);
            };
            Carbon::setTestNow('2026-12-18T20:00:00+07:00');
            $plan = ['decision_id' => 'AVENIR-DEMO-TEST-20261221-TLKM-01', 'action' => 'buy', 'signal' => '2026-12-18', 'date' => '2026-12-21',
                'ticker' => 'BBCA', 'target_weight' => 2, 'reference_px' => 100, 'reason' => 'Test',
                'entry_low' => 95, 'entry_high' => 100, 'sl' => 90, 'tp' => 115];
            $id = ['decision_id' => $plan['decision_id']];
            $this->assertSame('antre', $call('queue_picks_decision', $plan)['status']);
            $this->assertSame('bp_'.$plan['decision_id'], $call('queue_picks_decision', $plan)['id']);
            $this->assertSame([], $call('get_picks_portfolio')['holdings']);
            $this->assertSame('antre', $call('confirm_picks_entry', $id)['status']);
            $this->assertSame('unavailable', $call('get_investing_watchlist', ['date' => '2026-12-21', 'source' => 'DA'])['status']);

            Carbon::setTestNow('2026-12-21T17:00:00+07:00');
            $path = storage_path('app/picks-da/2026-12-21.json');
            $session = [
                'source' => 'DA', 'source_ref' => 'test-fixture', 'date' => '2026-12-21', 'previous_session' => '2026-12-18',
                'source_timestamp' => '2026-12-21T16:30:00+07:00', 'sections' => ['senyap' => []],
                'investing' => ['source' => 'DA', 'source_ref' => 'test-investing-fixture', 'date' => '2026-12-18',
                    'source_timestamp' => '2026-12-18T16:00:00+07:00', 'candidates' => [['ticker' => 'BBCA', 'screener' => 'Test Investing']]],
                'ohlc' => ['BBCA' => ['open' => 103, 'low' => 94, 'high' => 108, 'close' => 105,
                    'open_timestamp' => '2026-12-21T09:00:00+07:00', 'final' => true]],
            ];
            File::put($path, json_encode($session));
            $this->assertSame('unavailable', $call('get_investing_watchlist', ['date' => '2026-12-21', 'source' => 'DA'])['status']);
            $invalid = $session;
            $invalid['ohlc']['BBCA']['high'] = 99;
            File::put($path, json_encode($invalid));
            $this->assertSame('antre', $call('confirm_picks_entry', $id)['status']);
            $session['investing']['date'] = '2026-12-21';
            $session['investing']['source_timestamp'] = '2026-12-21T16:00:00+07:00';
            File::put($path, json_encode($session));
            $investing = $call('get_investing_watchlist', ['date' => '2026-12-21', 'ticker' => 'bbca', 'source' => 'DA']);
            $this->assertSame('BBCA', $investing['candidates'][0]['ticker']);
            $this->assertSame('2026-12-21T16:00:00+07:00', $investing['source_timestamp']);
            $this->assertSame([], $call('get_picks_watchlist', ['date' => '2026-12-21', 'section' => 'senyap', 'source' => 'DA'])['candidates']);
            $fill = $call('confirm_picks_entry', $id);
            $this->assertSame('isi', $fill['status']);
            $this->assertEquals(100, $fill['fillPx']);
            $this->assertSame($fill, $call('confirm_picks_entry', $id));
            $this->assertSame(1, OrderDeskOrder::count());
            $portfolio = $call('get_picks_portfolio');
            $this->assertSame(200, $portfolio['holdings'][0]['lot']);
            $this->assertEquals(98000000 - 3000, $portfolio['cash']);
            $this->assertEquals($portfolio['cash'] + $portfolio['holdings'][0]['value'], $portfolio['nav']);
        } finally {
            Carbon::setTestNow();
            $this->app->useStoragePath($oldStorage);
            File::deleteDirectory($root);
        }
    }

    public function test_connector_is_demo_only_and_does_not_fall_back_for_missing_sessions(): void
    {
        $token = str_repeat('t', 40);
        config(['services.picks_mcp.token' => $token, 'services.picks_mcp.demo_database' => DB::connection()->getDatabaseName()]);
        $call = ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => [
            'name' => 'get_picks_watchlist', 'arguments' => ['date' => '2000-01-01', 'section' => 'senyap'],
        ]];
        $this->postJson('https://researchavenir.com/api/mcp/picks', $call)->assertNotFound();
        $this->postJson('https://demo.researchavenir.com/api/mcp/picks', $call)->assertUnauthorized();
        $result = $this->withToken($token)->postJson('https://demo.researchavenir.com/api/mcp/picks', $call)
            ->assertOk()->json('result.content.0.text');
        $this->assertSame('unavailable', json_decode($result, true)['status']);
        $this->postJson('https://demo.researchavenir.com/api/mcp/picks', [
            'jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/list',
        ])->assertOk()->assertJsonCount(4, 'result.tools');
        $this->postJson('https://demo.researchavenir.com/api/mcp/picks', [
            'jsonrpc' => '2.0', 'id' => 3, 'method' => 'tools/call',
            'params' => ['name' => 'queue_picks_decision', 'arguments' => []],
        ])->assertOk()->assertJsonPath('result.content.0.text', 'Operasi tulis MCP Picks belum diizinkan.');
        config(['services.picks_mcp.allow_write' => true]);
        $this->postJson('https://demo.researchavenir.com/api/mcp/picks', [
            'jsonrpc' => '2.0', 'id' => 4, 'method' => 'tools/list',
        ])->assertOk()->assertJsonCount(4, 'result.tools');
    }

    public function test_entry_price_requires_proof_and_blocks_ambiguous_bars(): void
    {
        $plan = ['entry_low' => 95, 'entry_high' => 100, 'sl' => 90, 'tp' => 115];
        $bar = ['open' => 98, 'high' => 108, 'low' => 94, 'close' => 105];
        $price = fn (array $overrides) => PicksMcpController::entryPrice($plan, $overrides + $bar)[0];

        $this->assertSame(98.0, $price([]));
        $this->assertSame(100.0, $price(['open' => 103]));
        $this->assertNull($price(['open' => 92, 'low' => 91]));
        $this->assertNull($price(['open' => 103, 'low' => 101]));
        $this->assertNull($price(['low' => 90]));
        $this->assertNull($price(['high' => 115]));
        $this->assertNull($price(['low' => null]));
    }

    public function test_avenir_watchlist_uses_exact_sessions_and_preserves_source(): void
    {
        $root = sys_get_temp_dir().'/picks-watchlist-'.bin2hex(random_bytes(8));
        $oldStorage = storage_path();
        $this->app->useStoragePath($root);
        try {
            File::ensureDirectoryExists(storage_path('app'));
            $date = '2026-12-15';
            $latest = '2026-12-21';
            $stock = ['symbol' => 'BBCA', 'trade_date' => $date, 'net_score' => 4, 'freqr' => 1.5, 'volr20' => 2, 'outcome_next' => 10];
            $card = $stock + ['matched_screeners' => ['One', 'Two', 'Three', 'Four'], 'warning_screeners' => []];
            $section = fn ($id, $stocks) => ['id' => $id, 'screeners' => [['name' => 'Test '.$id, 'stocks' => $stocks]]];
            $snapshot = ['trade_date' => $latest,
                'fundamental_sections' => [$section('growth', [['trade_date' => $latest] + $stock])],
                'history' => [$date => ['trade_date' => $date,
                    'sections' => [$section('senyap', []), $section('hit', [$stock])],
                    'consensus' => ['active' => [$card], 'active4' => [$card], 'active3' => [], 'removed' => []],
                ]],
            ];
            $export = function (string $origin = 'demo') use (&$snapshot) {
                File::put(storage_path('app/watchlist_latest.json'), json_encode($snapshot));
                (new \Symfony\Component\Process\Process(['node', base_path('scripts/export_picks_watchlist.mjs'), storage_path('app/watchlist_latest.json'), storage_path('app/picks-watchlist/'.$origin), $origin]))->mustRun();
            };
            $export();
            // HTTP reads only the bounded session files, never the monolithic source.
            File::delete(storage_path('app/watchlist_latest.json'));
            $token = str_repeat('t', 40);
            config(['services.picks_mcp.token' => $token, 'services.picks_mcp.demo_database' => DB::connection()->getDatabaseName()]);
            $this->withToken($token);
            $this->postJson('https://demo.researchavenir.com/api/mcp/picks', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize'])
                ->assertOk()->assertJsonPath('result.serverInfo.version', '1.2.0');
            $this->postJson('https://demo.researchavenir.com/api/mcp/picks', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])
                ->assertOk()->assertJsonPath('result.tools.0.inputSchema.properties.source.default', 'avenir')
                ->assertJsonPath('result.tools.0.inputSchema.properties.source.enum', ['avenir', 'DA'])
                ->assertJsonPath('result.tools.1.inputSchema.properties.source.default', 'avenir');
            $call = function ($name, $arguments) {
                $result = $this->postJson('https://demo.researchavenir.com/api/mcp/picks', [
                    'jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => compact('name', 'arguments'),
                ])->assertOk()->json('result');
                $this->assertArrayNotHasKey('isError', $result);
                return json_decode($result['content'][0]['text'], true, flags: JSON_THROW_ON_ERROR);
            };
            $trading = fn ($args) => $call('get_picks_watchlist', $args + ['date' => $date]);
            $senyap = $trading(['section' => 'senyap']);
            $this->assertSame('available', $senyap['status']);
            $this->assertSame([], $senyap['candidates']);
            $hit = $trading(['section' => 'hit', 'ticker' => 'bbca']);
            $this->assertSame('avenir', $hit['source']);
            $this->assertFalse($hit['verified_for_order']);
            $this->assertSame('BBCA', $hit['candidates'][0]['ticker']);
            $this->assertArrayNotHasKey('outcome_next', $hit['candidates'][0]);
            $this->assertSame([], $trading(['section' => 'hit', 'ticker' => 'ASII'])['candidates']);
            $this->assertSame(4, $trading(['section' => 'consensus'])['consensus']['active4'][0]['net_score']);
            $audit = $trading(['section' => 'audit', 'ticker' => 'BBCA']);
            $this->assertSame(4, $audit['net_score']);
            $this->assertTrue($audit['contributions_match']);
            $this->assertSame('active4', $audit['membership']);
            $history = $call('get_picks_consensus_history', ['from' => $date, 'to' => $date, 'dataset' => 'archive']);
            $this->assertSame(1, $history['matching_sessions']);
            $this->assertSame('BBCA', $history['sessions'][0]['candidates'][0]['ticker']);
            $this->assertSame('unavailable', $trading(['section' => 'hit', 'date' => '2026-12-14'])['status']);
            $this->assertSame('unavailable', $trading(['section' => 'hit', 'source' => 'DA'])['status']);
            $investing = fn ($date) => $call('get_investing_watchlist', ['source' => 'avenir', 'date' => $date]);
            $this->assertSame('unavailable', $investing($date)['status']);
            $this->assertSame('available', $investing($latest)['status']);
            $this->assertNull($investing($latest)['fundamental_calculation_date']);
            $snapshot['fundamental_sections'][0]['screeners'][0]['stocks'][0]['trade_date'] = $date;
            $export();
            $this->assertSame('unavailable', $investing($latest)['status']);
            config(['services.picks_mcp.watchlist_origin' => 'live_reference']);
            $this->assertSame('unavailable', $trading(['section' => 'hit'])['status']);
            $export('live_reference');
            $this->assertSame('live_reference', $trading(['section' => 'hit'])['origin']);
            $this->assertSame('ohlc_proxy', $trading(['section' => 'hit'])['provenance']['bid_offer_method']);
            $this->assertSame('demo', $investing($latest)['origin']);
            $indexPath = storage_path('app/picks-watchlist/live_reference/index.json');
            $index = json_decode(File::get($indexPath), true);
            $index['snapshot_id'] = str_repeat('0', 64);
            File::put($indexPath, json_encode($index));
            $this->assertSame('snapshot_missing_or_inconsistent', $trading(['section' => 'hit'])['reason']);
        } finally {
            $this->app->useStoragePath($oldStorage);
            File::deleteDirectory($root);
        }
    }
}
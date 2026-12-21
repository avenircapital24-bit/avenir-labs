<?php

namespace Tests\Feature;

use App\Http\Controllers\WatchlistController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class WatchlistHistoricalDateTest extends TestCase
{
    public function test_requested_session_is_used_for_cards_and_stock_detail_without_fallback(): void
    {
        $oldStorage = storage_path();
        $root = sys_get_temp_dir().'/watchlist-date-'.bin2hex(random_bytes(8));
        $this->app->useStoragePath($root);
        try {
            File::ensureDirectoryExists(storage_path('app'));
            DB::statement('CREATE TABLE master_stocks (code VARCHAR(16), logo_url VARCHAR(255))');
            $session = function (string $date, string $next, int $close): array {
                $stock = ['symbol' => 'ACES', 'close' => $close, 'trade_date' => $date, 'net_score' => 4];
                return [
                    'trade_date' => $date, 'next_session' => $next,
                    'sections' => [['id' => 'hit', 'name' => 'HIT', 'screeners' => [['id' => 'test', 'name' => 'Test', 'tier' => 1, 'stocks' => [$stock]]]]],
                    'consensus' => ['active' => [$stock], 'active4' => [$stock], 'active3' => [], 'removed' => []],
                ];
            };
            $old = $session('2026-12-15', '2026-12-16', 372);
            $latest = $session('2026-12-18', '2026-12-21', 376);
            $latest['fundamental_sections'] = $old['sections'];
            $empty = $session('2026-12-16', '2026-12-17', 374);
            $empty['consensus'] = ['active' => [], 'active4' => [], 'active3' => [], 'removed' => []];
            $snapshot = $latest + ['history' => ['2026-12-14' => $latest, '2026-12-15' => $old, '2026-12-16' => $empty, '2026-12-18' => $latest], 'days' => ['2026-12-15', '2026-12-16', '2026-12-18']];
            $snapshot['consensus'] = $old['consensus']; // Root cards differ; exact history takes precedence.
            File::put(storage_path('app/watchlist_latest.json'), json_encode($snapshot));

            $controller = app(WatchlistController::class);
            $page = function (?string $date = null) use ($controller): array {
                $response = $controller->index(Request::create('/desk-brief/watchlist', 'GET', $date === null ? [] : ['date' => $date]));
                return (new \ReflectionProperty($response, 'props'))->getValue($response)['watchlist'];
            };
            $historical = $page('2026-12-15');
            $this->assertSame('2026-12-15', $historical['trade_date']);
            $this->assertSame('2026-12-16', $historical['next_session']);
            $this->assertSame(372, $historical['consensus']['active'][0]['close']);
            $this->assertSame([], $page('2026-12-16')['consensus']['active']);
            $this->assertSame(376, $page()['consensus']['active'][0]['close']);
            $this->assertArrayNotHasKey('fundamental_sections', $page());
            $missing = $page('2026-12-14');
            $this->assertSame('unavailable', $missing['status']);
            $this->assertSame('2026-12-14', $missing['trade_date']);
            $this->assertArrayNotHasKey('consensus', $missing);
            $this->assertSame('unavailable', $page('2026-12-13')['status']);
            $detail = fn ($date) => $controller->showStock('ACES', Request::create('/api/watchlist/stock/ACES', 'GET', ['date' => $date]));
            $this->assertSame(372, $detail('2026-12-15')->getData(true)['close']);
            $this->assertSame('2026-12-15', $detail('2026-12-15')->getData(true)['trade_date']);
            $this->assertSame(376, $detail('2026-12-18')->getData(true)['close']);
            $this->assertSame(404, $detail('2026-12-14')->getStatusCode());
            File::delete(storage_path('app/watchlist_latest.json'));
            $this->assertSame('unavailable', $page()['status']);
            $this->assertSame(404, $detail('2026-12-15')->getStatusCode());
        } finally {
            $this->app->useStoragePath($oldStorage);
            File::deleteDirectory($root);
        }
    }
}
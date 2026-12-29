<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class MarketSyncToDemoTest extends TestCase
{
    use RefreshDatabase;

    private string $srcDir;
    private string $dstDir;
    private string $bakDir;

    protected function setUp(): void
    {
        parent::setUp();
        $base = sys_get_temp_dir() . '/market_sync_test_' . uniqid();
        $this->srcDir = "{$base}/src";
        $this->dstDir = "{$base}/dst";
        $this->bakDir = "{$base}/bak";
        File::ensureDirectoryExists($this->srcDir);
        File::ensureDirectoryExists($this->dstDir);
        File::ensureDirectoryExists($this->bakDir);

        config([
            'services.market_sync.source_connection' => 'sqlite',
            'services.market_sync.source_db' => '',
            'services.market_sync.source_storage' => $this->srcDir,
            'services.market_sync.target_storage' => $this->dstDir,
            'services.market_sync.backup_dir' => $this->bakDir,
            'services.market_sync.min_tickers' => 2,
        ]);
    }

    protected function tearDown(): void
    {
        $root = dirname($this->srcDir);
        if (is_dir($root)) {
            File::deleteDirectory($root);
        }
        parent::tearDown();
    }

    public function test_sync_validates_checksum_prevents_duplicates_and_supports_rollback(): void
    {
        DB::table('stock_prices')->insert([
            ['kode' => 'BBRI', 'date' => '2026-12-28', 'open' => 4000, 'high' => 4100, 'low' => 3950, 'close' => 4050, 'volume' => 1000000, 'created_at' => now(), 'updated_at' => now()],
            ['kode' => 'BBCA', 'date' => '2026-12-28', 'open' => 9800, 'high' => 9900, 'low' => 9750, 'close' => 9850, 'volume' => 500000, 'created_at' => now(), 'updated_at' => now()],
        ]);

        $srcPayload = json_encode([
            'trade_date' => '2026-12-28',
            'universe_size' => 2,
            'screened_count' => 2,
            'consensus' => [
                ['code' => 'BBRI', 'score' => 88],
                ['code' => 'BBCA', 'score' => 85],
            ],
        ]);
        file_put_contents("{$this->srcDir}/watchlist_latest.json", $srcPayload);
        file_put_contents("{$this->dstDir}/watchlist_latest.json", json_encode(['trade_date' => '2026-12-23', 'consensus' => []]));

        $this->artisan('market:sync-to-demo', ['--days' => 7])
            ->assertExitCode(0);

        // Checksum identik, tidak ada duplikasi, konsensus cocok
        $this->assertSame(
            hash_file('sha256', "{$this->srcDir}/watchlist_latest.json"),
            hash_file('sha256', "{$this->dstDir}/watchlist_latest.json")
        );
        $this->assertSame(2, DB::table('stock_prices')->where('date', '2026-12-28')->count());

        // Jalankan sync kedua kali -> tetap 2 (anti-duplikasi)
        $this->artisan('market:sync-to-demo', ['--days' => 7])
            ->assertExitCode(0);
        $this->assertSame(2, DB::table('stock_prices')->where('date', '2026-12-28')->count());

        // Uji rollback ke backup pertama -> file watchlist_latest.json kembali ke 2026-12-23
        $backups = glob("{$this->bakDir}/*", GLOB_ONLYDIR);
        sort($backups);
        $firstTs = basename($backups[0]);

        $this->artisan('market:sync-rollback', ['timestamp' => $firstTs])
            ->assertExitCode(0);

        $restored = json_decode((string) file_get_contents("{$this->dstDir}/watchlist_latest.json"), true);
        $this->assertSame('2026-12-23', $restored['trade_date']);
    }

    public function test_sync_rejects_invalid_source_with_low_ticker_count(): void
    {
        config(['services.market_sync.min_tickers' => 800]);
        DB::table('stock_prices')->insert([
            ['kode' => 'BBRI', 'date' => '2026-12-28', 'open' => 4000, 'high' => 4100, 'low' => 3950, 'close' => 4050, 'volume' => 1000000, 'created_at' => now(), 'updated_at' => now()],
        ]);
        file_put_contents("{$this->srcDir}/watchlist_latest.json", json_encode(['trade_date' => '2026-12-28', 'consensus' => [['code' => 'BBRI']]]));

        $this->artisan('market:sync-to-demo')
            ->assertExitCode(1);
    }
}

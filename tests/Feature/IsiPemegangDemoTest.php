<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Pdo\Mysql;
use Tests\TestCase;

/** Live diganti database kedua. Isinya karangan untuk tes. */
class IsiPemegangDemoTest extends TestCase
{
    use RefreshDatabase;

    private const BERKAS = 'ownership_data/ownership_data_';

    private string $akar;

    protected function setUp(): void
    {
        parent::setUp();
        $this->akar = sys_get_temp_dir().'/isi_pemegang_'.uniqid();
        foreach (['live/public/ownership_data', 'demo/public', 'cadangan'] as $f) {
            File::ensureDirectoryExists("$this->akar/$f");
        }
        touch("$this->akar/sumber.sqlite");
        config([
            'app.url' => 'https://demo.researchavenir.com',
            'services.market_sync.source_storage' => "$this->akar/live", 'services.market_sync.target_storage' => "$this->akar/demo",
            'services.market_sync.backup_dir' => "$this->akar/cadangan",
            'database.connections.isi_demo_sumber' => ['driver' => 'sqlite', 'database' => "$this->akar/sumber.sqlite", 'prefix' => ''],
        ]);
        $this->live()->getConnection()->statement(DB::table('sqlite_master')->where('type', 'table')->where('name', 'ownership_snapshots')->value('sql'));
        DB::table('master_stocks')->insert(['code' => 'AAAA', 'name' => 'Uji A']);
        foreach ([39 => '2026-10-31', 40 => '2026-11-30'] as $id => $t) {
            $this->live()->insert(['id' => $id, 'period_date' => $t, 'file_path' => self::BERKAS."$id.json"]);
            file_put_contents($this->berkas('live', $id), '{"edges":['.$id.']}');
        }
    }

    protected function tearDown(): void
    {
        DB::purge('isi_demo_sumber');
        File::deleteDirectory($this->akar);
        parent::tearDown();
    }

    private function live()
    {
        return DB::connection('isi_demo_sumber')->table('ownership_snapshots');
    }

    private function demo(): array
    {
        return DB::table('ownership_snapshots')->orderBy('id')->pluck('file_path', 'id')->all();
    }

    private function berkas(string $di, int $id): string
    {
        return "$this->akar/$di/public/".self::BERKAS."$id.json";
    }

    public function test_disalin_dari_live_lalu_bisa_dikembalikan(): void
    {
        // Demo punya snapshot 39 dengan berkas lama, dan snapshot 12 yang tidak ada di Live
        DB::table('ownership_snapshots')->insert([['id' => 12, 'period_date' => '2026-09-30', 'file_path' => null], ['id' => 39, 'period_date' => '2026-10-31', 'file_path' => null]]);
        File::ensureDirectoryExists(dirname($this->berkas('demo', 39)));
        file_put_contents($this->berkas('demo', 39), '{"edges":["lama"]}');
        $live = [$this->live()->get()->toJson(), md5_file($this->berkas('live', 40))];
        Cache::put('emiten_profile_ownership_v4_AAAA', ['lama'], 600);

        $this->artisan('pemegang:isi-demo', ['--coba' => true])->expectsOutputToContain('snapshot 2, sudah sama 0, berkas disalin 2, snapshot baru 1, dilewati 0')->expectsOutputToContain('tidak ada yang ditulis')->assertSuccessful();
        $this->assertSame([12 => null, 39 => null], $this->demo());
        $this->assertSame(['lama'], Cache::get('emiten_profile_ownership_v4_AAAA'));
        $this->assertSame([], File::directories("$this->akar/cadangan"));

        $this->artisan('pemegang:isi-demo')->expectsOutputToContain('Isi lama disimpan di pemegang_')->assertSuccessful();
        $this->assertSame([12 => null, 39 => self::BERKAS.'39.json', 40 => self::BERKAS.'40.json'], $this->demo());
        foreach ([39, 40] as $id) {
            $this->assertFileEquals($this->berkas('live', $id), $this->berkas('demo', $id));
        }
        $this->assertNull(Cache::get('emiten_profile_ownership_v4_AAAA'));
        $this->assertSame($live, [$this->live()->get()->toJson(), md5_file($this->berkas('live', 40))], 'Live cuma dibaca');
        $this->artisan('pemegang:isi-demo')->expectsOutputToContain('sudah sama 2')->expectsOutputToContain('Tidak ada yang diganti')->assertSuccessful();

        [$folder] = File::directories("$this->akar/cadangan");
        $this->artisan('pemegang:isi-demo', ['--kembalikan' => basename($folder)])->expectsOutputToContain(': 2')->assertSuccessful();
        $this->assertSame([12 => null, 39 => null], $this->demo());
        $this->assertSame('{"edges":["lama"]}', file_get_contents($this->berkas('demo', 39)));
        $this->assertFileDoesNotExist($this->berkas('demo', 40));
    }

    public function test_snapshot_demo_yang_lain_dan_berkas_aneh_dilewati(): void
    {
        DB::table('ownership_snapshots')->insert(['id' => 40, 'period_date' => '2026-08-31', 'file_path' => null]);
        $this->live()->where('id', 39)->update(['file_path' => 'ownership_data/../../rahasia.json']);
        $this->artisan('pemegang:isi-demo')->expectsOutputToContain('tidak satu pun berkas')->assertFailed();
        $this->assertSame([40 => null], $this->demo());
        $this->assertDirectoryDoesNotExist("$this->akar/demo/public/ownership_data");
    }

    public function test_folder_live_tidak_pernah_jadi_tujuan(): void
    {
        symlink("$this->akar/live/public/ownership_data", "$this->akar/demo/public/ownership_data");
        foreach (["$this->akar/demo", "$this->akar/live", "$this->akar/demo/../live"] as $f) {
            config(['services.market_sync.target_storage' => $f]);
            $this->artisan('pemegang:isi-demo')->expectsOutputToContain('folder tujuannya folder Live')->assertFailed();
        }
        $this->assertSame([], $this->demo());
    }

    public function test_ditolak_di_luar_demo_dan_nama_cadangan_yang_salah(): void
    {
        foreach (['../demo', 'pemegang_20260101_000000'] as $x) {
            $this->artisan('pemegang:isi-demo', ['--kembalikan' => $x])->expectsOutputToContain('tidak ditemukan')->assertFailed();
        }
        config(['app.url' => 'https://researchavenir.com']);
        $this->artisan('pemegang:isi-demo')->expectsOutputToContain('hanya untuk Demo')->assertFailed();
        $this->assertSame([], $this->demo());
    }

    public function test_dua_pengisian_tidak_bersamaan_dan_pesan_database_tidak_ditulis(): void
    {
        $k = fopen(storage_path('framework/cache/isi-pemegang-demo.lock'), 'c');
        flock($k, LOCK_EX);
        $this->artisan('pemegang:isi-demo')->expectsOutputToContain('masih berjalan')->assertFailed();
        fclose($k); // proses yang berhenti melepas kuncinya
        $this->live()->getConnection()->statement('DROP TABLE ownership_snapshots');
        $this->artisan('pemegang:isi-demo')->expectsOutputToContain('database menolak')->doesntExpectOutputToContain('select')->assertFailed();
    }

    public function test_sambungan_live_dikunci_dan_tidak_ikut_pemasangan(): void
    {
        DB::purge('isi_demo_sumber');
        config(['database.connections.isi_demo_sumber' => null, 'services.market_sync.source_db' => 'db_live_uji', 'services.market_sync.source_connection' => 'uji_mysql',
            'database.connections.uji_mysql' => ['driver' => 'mysql', 'host' => '127.0.0.1', 'port' => 1, 'username' => 'x', 'password' => 'x', 'options' => []]]);
        $this->artisan('pemegang:isi-demo')->assertFailed();
        $this->assertStringContainsString('transaction_read_only=1', config('database.connections.isi_demo_sumber.options')[Mysql::ATTR_INIT_COMMAND]);
        foreach (['deploy-demo', 'deploy-live'] as $f) {
            $this->assertStringNotContainsString('isi-demo', file_get_contents(base_path(".github/workflows/$f.yml")));
        }
    }
}

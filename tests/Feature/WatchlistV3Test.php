<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\WatchlistV3\DatasetExporter;
use App\Services\WatchlistV3\WatchlistStore;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Akun palsu dengan atau tanpa akses Watchlist, tanpa menyentuh tabel pengguna. */
class WatchlistV3User extends User
{
    public bool $boleh = true;

    public bool $pengelola = false;

    public function hasAnyRole(...$roles): bool
    {
        return $this->pengelola;
    }

    public function hasAccessTo(string $feature): bool
    {
        return $this->boleh && $feature === 'watchlist';
    }

    public function hasVerifiedEmail(): bool
    {
        return true;
    }
}

class WatchlistV3Test extends TestCase
{
    private string $lama;

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        // Data bersama Inertia dan pencatat kunjungan membaca tabel yang tidak berkaitan dengan tes ini.
        $this->withoutMiddleware([\App\Http\Middleware\HandleInertiaRequests::class, \App\Http\Middleware\TrackWebsiteTraffic::class]);
        $this->lama = storage_path();
        $this->root = sys_get_temp_dir().'/watchlist-v3-'.bin2hex(random_bytes(6));
        File::ensureDirectoryExists($this->root.'/framework/views');
        $this->app->useStoragePath($this->root);
        config(['view.compiled' => $this->root.'/framework/views', 'services.watchlist.versi' => 3, 'services.watchlist.tesis_coming_soon' => false]);
    }

    protected function tearDown(): void
    {
        $this->app->useStoragePath($this->lama);
        File::deleteDirectory($this->root);
        parent::tearDown();
    }

    private function siapkanTabel(bool $antrean = false): void
    {
        Schema::create('stock_prices', function ($t) use ($antrean) {
            $t->string('kode');
            $t->string('date')->index();
            foreach (['open', 'high', 'low', 'close', 'volume', 'value', 'frequency', 'foreign_net', 'listed_shares', ...($antrean ? ['bid_volume', 'offer_volume'] : [])] as $k) {
                $t->double($k)->nullable();
            }
        });
        Schema::create('master_stocks', function ($t) {
            foreach (['code', 'name', 'sector', 'sub_industry', 'fs_date'] as $k) {
                $t->string($k)->nullable();
            }
            foreach (['eps', 'book_value', 'roe', 'is_sharia'] as $k) {
                $t->double($k)->nullable();
            }
        });
        Schema::create('market_snapshots', function ($t) {
            $t->string('symbol_or_metric');
            $t->string('date');
            $t->double('value');
        });
        Schema::create('exchange_rates', function ($t) {
            $t->string('currency');
            $t->string('target_currency');
            $t->integer('year');
            $t->integer('quarter');
            $t->string('period_date');
            $t->double('rate_closing');
            $t->double('rate_avg');
        });
        Schema::create('emiten_financials', function ($t) {
            foreach (['kode', 'currency', 'unit'] as $k) {
                $t->string($k)->nullable();
            }
            foreach (['year', 'quarter'] as $k) {
                $t->integer($k);
            }
            foreach (['revenue', 'profit_before_tax', 'net_profit', 'net_profit_parent', 'total_assets', 'total_liabilities', 'total_equity', 'interest_bearing_debt', 'operating_cash_flow', 'investing_cash_flow', 'shares_outstanding'] as $k) {
                $t->double($k)->nullable();
            }
        });
    }

    /** Harga karangan 320 saham. Tanggal libur berisi salinan hari sebelumnya dengan volume nol. */
    private function isiPasar(int $sesi = 90, ?string $libur = null): array
    {
        mt_srand(11);
        $hari = [];
        for ($d = CarbonImmutable::parse('2026-08-03'); count($hari) < $sesi; $d = $d->addDay()) {
            if (! $d->isWeekend()) {
                $hari[] = $d->toDateString();
            }
        }
        $kode = array_map(fn ($i) => 'A'.chr(65 + intdiv($i, 26) % 26).chr(65 + $i % 26).'X', range(0, 319));
        DB::table('master_stocks')->insert(array_map(fn ($k) => ['code' => $k, 'name' => "Emiten $k <b>Tbk</b>", 'sector' => 'Energy', 'sub_industry' => 'Coal', 'eps' => 100, 'book_value' => 1000, 'roe' => 12, 'is_sharia' => 1, 'fs_date' => '2026-06-30'], $kode));
        $harga = array_fill_keys($kode, 1000.0);
        $baris = [];
        foreach ($hari as $i => $d) {
            foreach ($kode as $k) {
                $o = $harga[$k];
                $c = $d === $libur ? $o : max(60, round($o * (1 + mt_rand(-300, 320) / 10000)));
                $v = $d === $libur ? 0 : mt_rand(1, 9) * 1000000;
                $baris[] = ['kode' => $k, 'date' => $d, 'open' => $o, 'high' => max($o, $c) * 1.01, 'low' => min($o, $c) * 0.99, 'close' => $c, 'volume' => $v, 'value' => $v * $c, 'frequency' => mt_rand(100, 900), 'foreign_net' => mt_rand(-100000, 100000), 'listed_shares' => 1e9];
                $harga[$k] = $c;
            }
            DB::table('market_snapshots')->insert(['symbol_or_metric' => 'IHSG', 'date' => $d, 'value' => 7000 + $i]);
        }
        DB::transaction(function () use ($baris) {
            foreach (array_chunk($baris, 80) as $potong) {
                DB::table('stock_prices')->insert($potong);
            }
        });

        return $hari;
    }

    private function susunPalsu(): void
    {
        $dir = storage_path('app/watchlist-v3/20261223190000-abcd');
        File::ensureDirectoryExists("$dir/hari");
        File::ensureDirectoryExists("$dir/tesis");
        File::put("$dir/meta.json", json_encode(['as_of' => '2026-12-23', 'days' => ['2026-12-22', '2026-12-23'], 'tanggal' => ['2026-12-23'], 'tanggalTesis' => ['2026-12-23'], 'kalibrasi' => ['3' => ['n' => 1]]]));
        foreach (['ai', 'investing', 'picks', 'hari/2026-12-23', 'tesis/2026-12-23'] as $n) {
            File::put("$dir/$n.json.gz", gzencode(json_encode(['isi' => $n])));
        }
        File::put(storage_path('app/watchlist-v3/aktif.json'), json_encode(['versi' => '20261223190000-abcd']));
    }

    private function akun(bool $boleh = true): WatchlistV3User
    {
        $u = new WatchlistV3User;
        $u->forceFill(['id' => 'uji', 'name' => 'Uji', 'email' => 'uji@contoh.test']);
        $u->boleh = $boleh;

        return $u;
    }

    public function test_data_hanya_untuk_akun_dengan_akses_watchlist(): void
    {
        $this->susunPalsu();
        $alamat = ['/api/watchlist/v3/data/ai', '/api/watchlist/v3/data/picks', '/api/watchlist/v3/hari/2026-12-23', '/api/watchlist/v3/tesis/2026-12-23', '/api/watchlist/v3/saham/BBCA'];

        foreach ($alamat as $a) {
            $this->getJson($a)->assertUnauthorized();
        }
        $this->actingAs($this->akun(false));
        foreach ($alamat as $a) {
            $this->get($a)->assertRedirect(route('langganan'));
        }
    }

    public function test_isi_dikirim_terkompresi_dan_tidak_diunduh_ulang(): void
    {
        $this->susunPalsu();
        $this->actingAs($this->akun());

        $polos = $this->get('/api/watchlist/v3/data/ai', ['Accept-Encoding' => 'identity'])->assertOk()->assertHeaderMissing('Content-Encoding');
        $this->assertSame(['isi' => 'ai'], json_decode($polos->getContent(), true));

        $gzip = $this->get('/api/watchlist/v3/data/ai', ['Accept-Encoding' => 'gzip, br'])->assertOk()->assertHeader('Content-Encoding', 'gzip');
        $this->assertSame(['isi' => 'ai'], json_decode(gzdecode($gzip->getContent()), true));
        $this->assertStringContainsString('private', $gzip->headers->get('Cache-Control'));

        $this->get('/api/watchlist/v3/data/ai', ['If-None-Match' => $gzip->headers->get('ETag')])->assertStatus(304);
    }

    public function test_alamat_di_luar_daftar_ditolak(): void
    {
        $this->susunPalsu();
        $this->actingAs($this->akun());

        foreach (['data/meta', 'data/..', 'hari/2026-12-24', 'hari/..%2Fmeta', 'tesis/2020-01-01', 'saham/BBCA1', 'saham/%27OR'] as $a) {
            $this->get("/api/watchlist/v3/$a")->assertNotFound();
        }
    }

    public function test_tesis_mengikuti_sakelar_segera_hadir(): void
    {
        $this->susunPalsu();
        $this->actingAs($this->akun());
        $this->get('/api/watchlist/v3/tesis/2026-12-23')->assertOk();

        config(['services.watchlist.tesis_coming_soon' => true]);
        $this->get('/api/watchlist/v3/tesis/2026-12-23')->assertNotFound();
        $props = \App\Http\Controllers\WatchlistV3Controller::props(app(WatchlistStore::class)->meta());
        $this->assertTrue($props['tesisSegera']);
        $this->assertFalse($props['picksFinal'], 'angka Picks ditandai uji sampai aturannya ditetapkan');
        $this->assertArrayNotHasKey('kalibrasi', $props['meta']);
        $this->assertArrayNotHasKey('tanggalTesis', $props['meta']);
    }

    public function test_hari_libur_akhir_pekan_dan_bulan_indeks_rusak_tidak_dipakai(): void
    {
        $this->siapkanTabel();
        $this->isiPasar(70, '2026-08-17');
        DB::statement("INSERT INTO stock_prices (kode, date, open, high, low, close, volume, value) SELECT kode, '2026-08-08', open, high, low, close, volume, value FROM stock_prices WHERE date = '2026-08-07'");

        $sesi = (new DatasetExporter)->sesi();
        $this->assertNotContains('2026-08-08', $sesi['pakai']);
        $this->assertNotContains('2026-08-17', $sesi['pakai']);
        $this->assertSame(['2026-08-08', '2026-08-17'], array_column($sesi['lewati'], 0));
    }

    public function test_menyusun_halaman_dari_database_sampai_bisa_dibuka(): void
    {
        $this->siapkanTabel();
        $hari = $this->isiPasar();
        // Nilai bertanggal Sabtu berarti tanggal bulan itu tertukar saat impor, jadi satu bulan tidak dipakai.
        DB::table('market_snapshots')->insert(['symbol_or_metric' => 'IHSG', 'date' => '2026-08-08', 'value' => 1]);

        $this->artisan('watchlist:build-v3')->assertSuccessful();
        $this->artisan('watchlist:build-v3')->assertSuccessful();
        $this->artisan('watchlist:build-v3')->assertSuccessful();
        $this->assertCount(2, File::directories(storage_path('app/watchlist-v3')), 'versi aktif dan satu versi sebelumnya');

        $store = app(WatchlistStore::class);
        $meta = $store->meta();
        $this->assertSame(end($hari), $meta['as_of']);
        $this->assertFalse($meta['bidOffer']);
        $this->assertCount(5, $meta['belumDihitung']);
        $this->assertSame(['2026-08'], $meta['data']['ihsgBulanRusak']);

        $isi = json_decode(gzdecode($store->baca('hari/'.end($hari))[0]), true);
        $this->assertNull($isi['kena']['Bid Pressure + Foreign Inflow'], 'tanpa data antrean harus kosong, bukan nol saham');
        $this->assertGreaterThan(250, $isi['lolos']);
        $this->assertSame(0, json_decode(gzdecode($store->baca('ai')[0]), true)['coverage']['bidoffer']);
        $picks = json_decode(gzdecode($store->baca('picks')[0]), true);
        foreach ($picks['titik'] as $p) {
            $aset = $p['cash'] + array_sum(array_map(fn ($a) => $a['qty'] * $a['close'], $p['active']));
            $this->assertEqualsWithDelta($p['nav'], $aset, 200, 'nilai portofolio = kas + posisi');
        }

        $this->actingAs($this->akun());
        $kode = DB::table('master_stocks')->value('code');
        $s = $this->getJson("/api/watchlist/v3/saham/$kode")->assertOk()->json();
        $this->assertCount(count($meta['days']), $s['c']);
        $this->assertEquals(DB::table('stock_prices')->where('kode', $kode)->where('date', end($hari))->value('close'), end($s['c']));
        $this->getJson('/api/watchlist/v3/saham/ZZZZ')->assertNotFound();
    }

    public function test_screener_antrean_hidup_begitu_kolomnya_ada(): void
    {
        $this->siapkanTabel(antrean: true);
        $this->isiPasar(70);
        DB::table('stock_prices')->update(['bid_volume' => 900, 'offer_volume' => 100]);

        app(WatchlistStore::class)->susun(new DatasetExporter);
        $meta = app(WatchlistStore::class)->meta();
        $this->assertTrue($meta['bidOffer']);
        $this->assertSame([], $meta['belumDihitung']);
    }

    public function test_trade_yang_sudah_tercatat_tidak_berubah_saat_data_lama_dibetulkan(): void
    {
        $this->siapkanTabel();
        $hari = $this->isiPasar(85);
        $store = app(WatchlistStore::class);
        $picks = fn () => json_decode(gzdecode($store->baca('picks')[0]), true);
        $sampai = fn (array $p, string $d) => [array_filter($p['titik'], fn ($t) => $t['date'] < $d), array_filter($p['orders'], fn ($o) => $o['date'] < $d)];
        File::ensureDirectoryExists(storage_path('app/watchlist-v3/bahan-20261201000000-sisa'));

        $store->susun(new DatasetExporter);
        $this->assertDirectoryDoesNotExist(storage_path('app/watchlist-v3/bahan-20261201000000-sisa'));
        $awal = $picks();
        $this->assertNotEmpty($awal['orders']);
        $this->assertSame(['versi' => 1, 'disusun' => end($hari)], $awal['catatan']);

        // Data lama dibetulkan: buku yang sudah tercatat tetap, kecuali sesi terakhir yang memang boleh disusul.
        DB::table('market_snapshots')->update(['value' => DB::raw('20000 - value')]);
        DB::table('stock_prices')->where('date', $hari[70])->update(['value' => 1]);
        $store->susun(new DatasetExporter);
        $this->assertEquals($sampai($awal, end($hari)), $sampai($picks(), end($hari)));
        $this->assertSame(1, $picks()['catatan']['versi']);

        // Aturan yang diganti lewat pengaturan membuat versi baru dengan sendirinya.
        config(['services.watchlist.picks.hitung_suspensi' => true]);
        $store->susun(new DatasetExporter);
        $this->assertSame(2, $picks()['catatan']['versi']);
        $this->assertTrue($picks()['aturan']['hitungSuspensi']);

        $this->artisan('watchlist:build-v3', ['--ulang-picks' => true])->assertSuccessful();
        $this->assertSame(3, $picks()['catatan']['versi']);
        $this->assertNotEquals($sampai($awal, end($hari)), $sampai($picks(), end($hari)));
    }

    public function test_buku_yang_rusak_ditolak_dengan_pesan_jelas_dan_bisa_disusun_ulang(): void
    {
        $this->siapkanTabel();
        $this->isiPasar(70);
        $store = app(WatchlistStore::class);
        $store->susun(new DatasetExporter);
        $versi = $store->meta()['versi'];
        File::put(storage_path("app/watchlist-v3/$versi/buku-picks.json.gz"), 'rusak');

        try {
            $store->susun(new DatasetExporter);
            $this->fail('buku yang rusak seharusnya ditolak');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Buku Avenir Picks (buku-picks.json.gz) rusak', $e->getMessage());
        }
        $this->assertSame($versi, $store->meta()['versi']);

        $store->susun(new DatasetExporter, ulangPicks: true);
        $this->assertSame(2, json_decode(gzdecode($store->baca('picks')[0]), true)['catatan']['versi']);
    }

    public function test_dua_hitungan_tidak_berjalan_bersamaan(): void
    {
        $this->susunPalsu();
        $kunci = fopen(storage_path('app/watchlist-v3/kunci'), 'c');
        flock($kunci, LOCK_EX);

        try {
            app(WatchlistStore::class)->susun(new DatasetExporter);
            $this->fail('hitungan kedua seharusnya ditolak');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('masih berjalan', $e->getMessage());
        } finally {
            fclose($kunci);
        }
    }

    public function test_tanpa_pengaturan_versi_baru_hanya_dipakai_di_demo(): void
    {
        $dipakai = function (string $host, mixed $versi) {
            config(['services.watchlist.versi' => $versi]);
            $this->app->instance('request', \Illuminate\Http\Request::create("https://$host/desk-brief/watchlist"));

            return WatchlistStore::dipakai();
        };

        foreach ([null, ''] as $kosong) {
            $this->assertTrue($dipakai('demo.researchavenir.com', $kosong));
            $this->assertFalse($dipakai('researchavenir.com', $kosong));
            $this->assertFalse($dipakai('www.researchavenir.com', $kosong));
        }
        $this->assertFalse($dipakai('demo.researchavenir.com', '2'), 'pengaturan di server menang');
        $this->assertTrue($dipakai('researchavenir.com', '3'));
    }

    public function test_kunjungan_pertama_menyusun_data_sendiri(): void
    {
        $this->siapkanTabel();
        $this->isiPasar();
        $this->getJson('/api/watchlist/v3/keadaan')->assertUnauthorized();
        $this->postJson('/api/watchlist/v3/susun')->assertUnauthorized();
        $this->actingAs($this->akun());
        $this->getJson('/api/watchlist/v3/keadaan')->assertOk()->assertExactJson(['siap' => false, 'berjalan' => false, 'gagal' => null]);

        $this->postJson('/api/watchlist/v3/susun')->assertOk()->assertExactJson(['siap' => true, 'berjalan' => false, 'gagal' => null]);
        $versi = app(WatchlistStore::class)->meta()['versi'];
        $this->postJson('/api/watchlist/v3/susun')->assertOk();
        $this->assertSame($versi, app(WatchlistStore::class)->meta()['versi'], 'yang sudah siap tidak disusun ulang dari halaman');

        config(['services.watchlist.versi' => 2]);
        $this->postJson('/api/watchlist/v3/susun')->assertNotFound();
    }

    public function test_penyusunan_yang_gagal_memberi_kode_dan_pesannya_hanya_untuk_admin(): void
    {
        $this->siapkanTabel();
        $this->actingAs($this->akun());
        $kode = $this->postJson('/api/watchlist/v3/susun')->assertOk()->assertJsonPath('siap', false)->assertJsonMissingPath('gagal.pesan')->json('gagal.kode');
        $this->assertMatchesRegularExpression('/^WL-[0-9A-F]{5}$/', $kode);

        $this->isiPasar();
        $this->postJson('/api/watchlist/v3/susun')->assertJsonPath('siap', false);

        $admin = $this->akun();
        $admin->pengelola = true;
        $this->actingAs($admin);
        $this->assertStringContainsString('belum cukup', $this->getJson('/api/watchlist/v3/keadaan')->json('gagal.pesan'));
        $this->postJson('/api/watchlist/v3/susun')->assertExactJson(['siap' => true, 'berjalan' => false, 'gagal' => null]);
    }

    public function test_penyusunan_yang_sedang_berjalan_tidak_diulang(): void
    {
        File::ensureDirectoryExists(storage_path('app/watchlist-v3'));
        $kunci = fopen(storage_path('app/watchlist-v3/kunci'), 'c');
        flock($kunci, LOCK_EX);
        $this->actingAs($this->akun());
        $this->postJson('/api/watchlist/v3/susun')->assertOk()->assertExactJson(['siap' => false, 'berjalan' => true, 'gagal' => null]);
        fclose($kunci);
        $this->getJson('/api/watchlist/v3/keadaan')->assertJsonPath('berjalan', false);
    }

    public function test_gagal_menyusun_tidak_mengganti_versi_yang_dipakai(): void
    {
        $this->susunPalsu();
        $this->siapkanTabel();

        try {
            app(WatchlistStore::class)->susun(new DatasetExporter);
            $this->fail('riwayat kosong seharusnya ditolak');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('belum cukup', $e->getMessage());
        }
        $this->assertSame('20261223190000-abcd', app(WatchlistStore::class)->meta()['versi']);
        $this->assertCount(1, File::directories(storage_path('app/watchlist-v3')));
    }
}

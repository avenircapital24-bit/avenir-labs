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
        $this->withoutMiddleware([\App\Http\Middleware\HandleInertiaRequests::class, \App\Http\Middleware\TrackWebsiteTraffic::class, \App\Http\Middleware\CheckMaintenanceMode::class]);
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
            foreach (['open', 'high', 'low', 'close', 'volume', 'value', 'frequency', 'foreign_net', 'listed_shares', 'last_price', ...($antrean ? ['bid_volume', 'offer_volume'] : [])] as $k) {
                $t->double($k)->nullable();
            }
        });
        Schema::create('master_stocks', function ($t) {
            foreach (['code', 'name', 'sector', 'sub_industry'] as $k) {
                $t->string($k)->nullable();
            }
            $t->boolean('is_sharia')->nullable();
        });
        Schema::create('market_snapshots', function ($t) {
            $t->string('symbol_or_metric');
            $t->string('date');
            $t->double('value');
        });
        Schema::create('api_sync_logs', function ($t) {
            $t->id();
            foreach (['provider', 'endpoint', 'status', 'error_message'] as $k) {
                $t->text($k)->nullable();
            }
            $t->integer('credits_used')->default(0);
            foreach (['started_at', 'completed_at', 'created_at', 'updated_at'] as $k) {
                $t->dateTime($k)->nullable();
            }
        });
    }

    /** Laporan satu emiten seperti yang ditulis untuk Terminal: miliar rupiah, satu angka per kuartal. */
    private function laporanTerminal(string $kode, array $ubah = []): void
    {
        $periode = ['2025-12-31', '2026-03-31', '2026-06-30', '2026-09-30'];
        $isi = ['periods' => $periode, ...array_map(fn ($x) => array_fill(0, 4, $x), ['rev' => 500, 'ebt' => 125, 'po' => 100, 'cfo' => 90, 'as' => 3000, 'lb' => 1000, 'eq' => 2000, 'debt' => 400, 'rev_ttm' => 2000, 'po_ttm' => 400, 'cfo_ttm' => 360, 'fcf_ttm' => 200, 'sh' => 1, 'eps_ttm' => 400]), ...$ubah];
        File::ensureDirectoryExists(storage_path('app/terminal/terminal-data'));
        File::put(storage_path("app/terminal/terminal-data/$kode.json"), json_encode(['QREAL' => $isi]));
    }

    /** /proc karangan: sisa memori dan perintah yang sedang jalan. */
    private function server(int $sisaMb = 3000, string $perintah = 'bash'): void
    {
        $proc = $this->root.'/proc';
        File::ensureDirectoryExists("$proc/77");
        File::put("$proc/meminfo", 'MemAvailable: '.($sisaMb * 1024)." kB\n");
        File::put("$proc/77/cmdline", str_replace(' ', "\0", $perintah));
        config(['services.laporan_keuangan.folder_proc' => $proc]);
    }

    /** Harga karangan 320 saham. Tanggal libur berisi salinan hari sebelumnya dengan volume nol. */
    private function isiPasar(int $sesi = 90, ?string $libur = null, string $mulai = '2026-08-03'): array
    {
        mt_srand(11);
        $hari = [];
        for ($d = CarbonImmutable::parse($mulai); count($hari) < $sesi; $d = $d->addDay()) {
            if (! $d->isWeekend()) {
                $hari[] = $d->toDateString();
            }
        }
        $kode = array_map(fn ($i) => 'A'.chr(65 + intdiv($i, 26) % 26).chr(65 + $i % 26).'X', range(0, 319));
        DB::table('master_stocks')->insert(array_map(fn ($k) => ['code' => $k, 'name' => "Emiten $k <b>Tbk</b>", 'sector' => 'Energy', 'sub_industry' => 'Coal', 'is_sharia' => 1], $kode));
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
        $alamat = ['/api/watchlist/v3/data/ai', '/api/watchlist/v3/data/picks', '/api/watchlist/v3/data/pola', '/api/watchlist/v3/hari/2026-12-23', '/api/watchlist/v3/tesis/2026-12-23', '/api/watchlist/v3/saham/BBCA'];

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

    public function test_pola_dibaca_dari_hasil_terminal(): void
    {
        $this->susunPalsu();
        $this->actingAs($this->akun());
        $this->get('/api/watchlist/v3/data/pola')->assertNotFound();

        $pola = \App\Console\Commands\SinyalTerminalCommand::pola();
        File::ensureDirectoryExists(dirname($pola));
        File::put($pola, gzencode(json_encode(['terakhir' => '2026-12-23'])));
        $isi = $this->get('/api/watchlist/v3/data/pola', ['Accept-Encoding' => 'identity'])->assertOk();
        $this->assertSame(['terakhir' => '2026-12-23'], json_decode($isi->getContent(), true));
        touch($pola, time() + 60);
        clearstatcache();
        $this->assertNotSame($isi->headers->get('ETag'), $this->get('/api/watchlist/v3/data/pola')->assertOk()->headers->get('ETag'), 'pola baru langsung terbaca tanpa menyusun ulang halaman');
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
        $this->assertFalse($props['analisAi'], 'Analis AI mati sampai dinyalakan di server');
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

    public function test_halaman_lama_tampil_sampai_data_pertama_siap(): void
    {
        $buka = fn (string $a = '') => $this->get("/desk-brief/watchlist$a", ['X-Inertia' => 'true']);
        $buka()->assertRedirect();
        $this->actingAs($this->akun(false));
        $buka()->assertRedirect(route('langganan'));

        $this->actingAs($this->akun());
        $buka()->assertOk()->assertJsonPath('component', 'V2/Watchlist');
        $this->susunPalsu();
        $buka()->assertOk()->assertJsonPath('component', 'V2/WatchlistV3')->assertJsonPath('props.meta.as_of', '2026-12-23');
        $buka('?lama=1')->assertJsonPath('component', 'V2/Watchlist');
        config(['services.watchlist.versi' => 2]);
        $buka()->assertJsonPath('component', 'V2/Watchlist');
    }

    public function test_analis_ai_mati_sampai_dinyalakan(): void
    {
        $this->postJson('/api/watchlist/ai-assist', ['question' => 'uji'])->assertUnauthorized();
        $this->actingAs($this->akun());
        $this->postJson('/api/watchlist/ai-assist', ['question' => 'uji'])->assertNotFound();
        config(['services.watchlist.analis_ai' => true, 'services.datadunia.api_key' => null, 'services.gemini.api_key' => null]);
        $this->postJson('/api/watchlist/ai-assist', ['question' => 'uji'])->assertStatus(503);
    }

    public function test_pengunjung_tidak_bisa_memicu_hitungan(): void
    {
        $this->siapkanTabel();
        $this->isiPasar();
        $this->actingAs($this->akun());
        $this->postJson('/api/watchlist/v3/susun')->assertNotFound();
        $this->get('/desk-brief/watchlist', ['X-Inertia' => 'true'])->assertOk();
        $this->assertNull(app(WatchlistStore::class)->meta());
        $this->assertFileDoesNotExist(storage_path('app/watchlist-v3/antre.json'));
    }

    public function test_antrean_dikerjakan_sekali_saat_server_lengang(): void
    {
        $this->siapkanTabel();
        $this->isiPasar();
        $store = app(WatchlistStore::class);
        $jalan = fn () => $store->otomatis(new DatasetExporter);

        $this->travelTo(CarbonImmutable::parse('2026-12-29 18:55', 'Asia/Jakarta'));
        $this->assertFalse($store->perlu(), 'terminal:build-data mulai 19.00');
        $this->travelTo(CarbonImmutable::parse('2026-12-29 19:20', 'Asia/Jakarta'));
        $this->assertTrue($store->perlu(), 'belum pernah dihitung');

        $this->server(perintah: 'php artisan terminal:build-data');
        $this->assertStringContainsString('Ditunda', $jalan());
        $this->server(sisaMb: 400);
        $this->assertStringContainsString('sisa memori', $jalan());
        $menunggu = DB::table('api_sync_logs')->where(['provider' => 'technical-labs', 'endpoint' => 'menunggu']);
        $this->assertStringContainsString('sisa memori', $menunggu->clone()->value('error_message'), 'sebab menunggu bisa dibaca dari luar server');
        $this->assertNull($store->meta());
        $this->assertTrue($store->perlu(), 'menunggu tidak dihitung sebagai percobaan');

        $this->server(perintah: 'php artisan fs:isi --detik=200'); // pembaca xlsx jalan hampir terus, jadi tidak ditunggu
        $this->assertStringContainsString('Technical Labs', $jalan());
        $this->assertFalse($menunggu->exists());
        $versi = $store->meta()['versi'];
        $this->assertFalse($store->perlu());
        $this->assertSame('Tidak ada yang perlu dihitung.', $jalan());

        $store->antre();
        $store->antre();
        $this->assertTrue($store->perlu());
        $jalan();
        $this->assertNotSame($versi, $store->meta()['versi']);
        $this->assertFalse($store->perlu());

        // Cara menghitung berubah: disusun ulang tanpa menunggu EOD
        $aktif = json_decode(File::get(storage_path('app/watchlist-v3/aktif.json')), true);
        File::put(storage_path('app/watchlist-v3/aktif.json'), json_encode(['kode' => 'lama'] + $aktif));
        $this->assertTrue($store->perlu());
        config(['services.watchlist.versi' => 2]);
        $this->assertFalse($store->perlu());
    }

    public function test_hitungan_yang_gagal_dicoba_lagi_paling_banyak_lima_kali(): void
    {
        $this->siapkanTabel();
        $this->server();
        $store = app(WatchlistStore::class);
        $this->travelTo(CarbonImmutable::parse('2026-12-29 20:00', 'Asia/Jakarta'));
        $coba = function () use ($store) {
            try {
                $store->otomatis(new DatasetExporter);
                $this->fail('riwayat kosong seharusnya gagal');
            } catch (\RuntimeException $e) {
                $this->assertStringContainsString('belum cukup', $e->getMessage());
            }
        };
        for ($i = 0; $i < 5; $i++) {
            $this->assertTrue($store->perlu());
            $coba();
            $this->assertFalse($store->perlu(), 'jeda sepuluh menit');
            $this->travel(11)->minutes();
        }
        $this->assertFalse($store->perlu());
        $this->assertSame(1, DB::table('api_sync_logs')->where(['provider' => 'technical-labs', 'status' => 'error'])->count());
        $store->antre();
        $this->assertTrue($store->perlu(), 'data baru memberi jatah percobaan baru');
    }

    public function test_watchlist_calculate_hanya_mengantrekan(): void
    {
        $this->siapkanTabel();
        try {
            $this->artisan('watchlist:calculate')->run();
        } catch (\Throwable) {
            // mesin lama tidak punya data di tes ini, antreannya tetap harus masuk
        }
        $this->assertFileExists(storage_path('app/watchlist-v3/antre.json'));
        $this->assertNull(app(WatchlistStore::class)->meta());
    }

    public function test_laporan_dari_terminal_split_dan_pembukaan_kosong(): void
    {
        $this->siapkanTabel();
        $hari = $this->isiPasar();
        [$a, $b, $c, $d] = DB::table('master_stocks')->orderBy('code')->limit(4)->pluck('code')->all();
        // $a stock split 1:5 sesudah sesi ke-59: harga dan jumlah saham sebelumnya masih yang lama
        DB::table('stock_prices')->where('kode', $a)->where('date', '<=', $hari[59])->update(['open' => DB::raw('open * 5'), 'high' => DB::raw('high * 5'), 'low' => DB::raw('low * 5'), 'close' => DB::raw('close * 5'), 'volume' => DB::raw('volume / 5'), 'foreign_net' => DB::raw('foreign_net / 5'), 'listed_shares' => 2e8]);
        // $b: berkas bursa menulis harga pembukaan 0
        DB::table('stock_prices')->where('kode', $b)->update(['open' => 0]);
        $this->laporanTerminal($a);
        $this->laporanTerminal($c, ['eps_ttm' => [null, null, null, null]]); // satuan laporannya tidak bisa dipastikan
        $this->laporanTerminal($d, ['po' => array_fill(0, 4, -100), 'po_ttm' => array_fill(0, 4, -400)]);

        $store = app(WatchlistStore::class);
        $store->susun(new DatasetExporter);
        $meta = $store->meta();
        $this->assertSame([$a], $meta['data']['disetarakan']);
        $this->assertSame([$c], $meta['data']['laporanRagu']);

        $harga = $store->saham($a, $meta['days']);
        $asli = DB::table('stock_prices')->where('kode', $a)->orderBy('date')->pluck('close', 'date');
        $this->assertEqualsWithDelta($asli[$meta['days'][0]] / 5, $harga['c'][0], 0.01);
        $this->assertEquals($asli[end($hari)], end($harga['c']));
        $this->assertSame([], array_filter($store->saham($b, $meta['days'])['o']), 'harga pembukaan kosong tidak ditebak');

        $ai = json_decode(gzdecode($store->baca('ai')[0]), true);
        $baris = array_column(array_map(fn ($x) => array_combine($ai['kolom'], $x), $ai['baris']), null, 'symbol');
        $this->assertEqualsWithDelta($baris[$a]['market_cap'] / 400e9, $baris[$a]['pe'], 0.001);
        $this->assertEqualsWithDelta(20, $baris[$a]['roe'], 0.001);
        $this->assertNull($baris[$c]['pe']);
        $this->assertNull($baris[$d]['pe']);
        $this->assertNull($baris[$b]['pe']);

        $catatan = DB::table('api_sync_logs')->where('provider', 'technical-labs')->pluck('error_message', 'endpoint');
        $ringkas = json_decode($catatan['ringkasan'], true);
        $this->assertSame(320, $ringkas['emiten']);
        $this->assertSame(1, $ringkas['jumlahPerSebab']['laporanSatuanRagu']);
        $this->assertSame(317, $ringkas['jumlahPerSebab']['tanpaLaporan']);
        $this->assertSame($b, $catatan['tanpaHargaPembukaan']);
    }

    public function test_uji_dip_jalan_sekali_tanpa_mengubah_avenir_picks(): void
    {
        $this->siapkanTabel();
        $hari = $this->isiPasar(200, mulai: '2024-07-01');
        $this->server();
        $this->travelTo(CarbonImmutable::parse('2026-12-29 20:00', 'Asia/Jakarta'));
        $uji = app(\App\Services\WatchlistV3\UjiDip::class);
        $this->assertFalse($uji->perlu(), 'menunggu Technical Labs selesai dihitung');

        $store = app(WatchlistStore::class);
        $store->otomatis(new DatasetExporter);
        $versi = $store->meta()['versi'];
        $buku = md5_file(storage_path("app/watchlist-v3/$versi/buku-picks.json.gz"));
        $this->assertTrue($uji->perlu());
        $this->assertStringContainsString('Uji dip', $uji->otomatis(new DatasetExporter));
        $this->assertFalse($uji->perlu(), 'sekali jalan');

        $catatan = DB::table('api_sync_logs')->where(['provider' => 'uji-dip', 'status' => 'success'])->pluck('error_message', 'endpoint');
        foreach (['utama', 'besok', 'hariSama', 'tanpaMacd', 'semuaLikuid', 'acak', 'ihsg', 'picks', 'keterangan'] as $k) {
            $this->assertNotNull($catatan[$k] ?? null, $k);
        }
        $ket = json_decode($catatan['keterangan'], true);
        $this->assertSame(['2024-07-01', '2025-01-01', end($hari)], [$ket['riwayatSejak'], $ket['dari'], $ket['sampai']]);
        $picks = json_decode(gzdecode($store->baca('picks')[0]), true);
        $this->assertEqualsWithDelta(end($picks['titik'])['nav'] / 1e6 - 100, json_decode($catatan['picks'], true)['returnPersen'], 0.02);

        $this->assertSame('2025-01-02', config('services.watchlist.picks.riwayat_sejak'));
        $this->assertSame($versi, $store->meta()['versi']);
        $this->assertSame($buku, md5_file(storage_path("app/watchlist-v3/$versi/buku-picks.json.gz")));
        $this->assertCount(1, File::directories(storage_path('app/watchlist-v3')), 'bahan uji dibuang');
        $this->assertSame(1, DB::table('api_sync_logs')->where(['provider' => 'technical-labs', 'endpoint' => 'ringkasan'])->count());
    }

    public function test_uji_pola_jalan_sekali_tanpa_mengubah_avenir_picks(): void
    {
        $this->siapkanTabel();
        $hari = $this->isiPasar(200, mulai: '2024-07-01');
        $this->server();
        $this->travelTo(CarbonImmutable::parse('2026-12-29 20:00', 'Asia/Jakarta'));
        $store = app(WatchlistStore::class);
        $store->otomatis(new DatasetExporter);
        $versi = $store->meta()['versi'];
        $buku = md5_file(storage_path("app/watchlist-v3/$versi/buku-picks.json.gz"));

        $uji = app(\App\Services\WatchlistV3\UjiPola::class);
        $this->assertFalse($uji->perlu(), 'menunggu pola Terminal');
        $pola = \App\Console\Commands\SinyalTerminalCommand::pola();
        File::ensureDirectoryExists(dirname($pola));
        File::put($pola, gzencode(json_encode(['terakhir' => end($hari), 'jenis' => ['fwedge' => ['nama' => 'Falling Wedge', 'arah' => 1]], 'emiten' => (object) []])));
        foreach (['terminal_sinyal_tunda', 'terminal_fundamental_sekali'] as $lain) {
            \Illuminate\Support\Facades\Cache::put($lain, true, 60);
            $this->assertFalse($uji->perlu(), 'menunggu hitungan lain selesai');
            \Illuminate\Support\Facades\Cache::forget($lain);
        }
        $this->assertTrue($uji->perlu());
        $this->assertStringContainsString('Uji pola', $uji->otomatis(new DatasetExporter));
        $this->assertFalse($uji->perlu(), 'sekali jalan');

        $catatan = DB::table('api_sync_logs')->where(['provider' => 'uji-pola', 'status' => 'success'])->pluck('error_message', 'endpoint')->map(fn ($x) => json_decode($x, true));
        $this->assertSame($catatan['tampil']['returnPersen'], $catatan['sekarang']['returnPersen'], 'varian tanpa pola sama dengan yang tampil');
        $this->assertSame([0, 0], [$catatan['utama']['trade'], $catatan['utama']['beli']], 'tanpa pola naik tidak ada yang dibeli');
        $this->assertSame($catatan['sekarang']['beli'], $catatan['tolakTurun']['beli'], 'tanpa pola turun tidak ada yang dilewati');
        $this->assertSame($versi, $store->meta()['versi']);
        $this->assertSame($buku, md5_file(storage_path("app/watchlist-v3/$versi/buku-picks.json.gz")));
        $this->assertCount(1, File::directories(storage_path('app/watchlist-v3')), 'bahan uji dibuang');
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

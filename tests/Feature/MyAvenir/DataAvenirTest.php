<?php

namespace Tests\Feature\MyAvenir;

use App\Http\Controllers\DeskBriefController;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\MyAvenir\Misi;
use App\Models\User;
use App\Services\CurrencyExchangeService;
use App\Services\MyAvenir\DataAvenir;
use App\Services\MyAvenir\KuartalAsli;
use App\Services\Pasar\PemegangBawaan;
use App\Services\Proyeksi\Teknikal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Feature\Admin\Cms\CmsTestCase;

/** Admin membaca data Avenir sungguhan di My Avenir. Angka di sini karangan untuk tes. */
class DataAvenirTest extends CmsTestCase
{
    private const API = '/api/my-avenir';

    /** Tabel milik situs yang tidak boleh berubah oleh My Avenir */
    private const MILIK_SITUS = ['stock_prices', 'emiten_financials', 'master_stocks', 'ownership_snapshots', 'ownership_edges', 'watchlists', 'tickers', 'broker_summaries', 'users', 'model_has_roles', 'user_profiles'];

    private array $semula;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-29 21:30:00');
        config(['my_avenir.aktif' => true]);
        $this->mock(PemegangBawaan::class, fn ($m) => $m->shouldReceive('untuk')->andReturnNull()); // berkasnya berisi emiten sungguhan
        Queue::fake();
        Storage::fake('public');
        foreach (['SIDO' => 'Industri Jamu Uji', 'KLBF' => 'Farmasi Uji', 'BBCA' => 'Bank Uji', 'ADRO' => 'Tambang Uji', 'KSNG' => 'Emiten Kosong', 'LABA' => 'Emiten Laba', 'DATA' => 'Emiten Data', 'NAIK' => 'Emiten Naik', 'EMAS' => 'Emiten Emas', 'HOKI' => 'Emiten Hoki'] as $k => $n) {
            DB::table('master_stocks')->insert(['code' => $k, 'name' => $n, 'sector' => $k === 'BBCA' ? 'Financials' : 'Healthcare']);
        }
        $this->harga('SIDO', 120, 500);
        $this->harga('KLBF', 120, 1500);
        $this->laporan('SIDO', [[2025, 3, 900, 500, 250], [2025, 4, 1200, 650, 300], [2026, 1, 800, 440, 200], [2026, 2, 850, 460, 210], [2026, 3, 1034.5, 540, 260]]);
        $id = DB::table('ownership_snapshots')->insertGetId(['period_date' => '2026-11-30']);
        foreach ([['PT Induk Uji', 60.5, 'L'], ['Dana Asing Uji', 9.25, 'F']] as [$n, $p, $f]) {
            DB::table('ownership_edges')->insert(['snapshot_id' => $id, 'from_key' => "I:$n", 'to_key' => 'E:SIDO', 'ticker' => 'SIDO', 'investor_name' => $n, 'pct' => $p, 'shares' => 1000, 'local_foreign' => $f]);
        }
        $this->semula = $this->isiSitus();
    }

    protected function tearDown(): void
    {
        $this->assertSame($this->semula, $this->isiSitus(), 'My Avenir cuma boleh membaca tabel milik situs');
        Http::assertNothingSent();
        Queue::assertNothingPushed();
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function isiSitus(): array
    {
        return collect(self::MILIK_SITUS)->mapWithKeys(fn ($t) => [$t => md5(json_encode(DB::table($t)->get()))])->all();
    }

    /** Harga harian sampai 29 Des 2026, cuma hari kerja */
    private function harga(string $kode, int $n, float $akhir, array $o = []): void
    {
        $t = Carbon::parse('2026-12-29');
        for ($i = 0; $i < $n; $i++) {
            $c = round($akhir * (1 + 0.02 * sin($i * 0.7)));
            $c = $i === 0 ? $akhir : $c;
            DB::table('stock_prices')->insert($o + ['kode' => $kode, 'date' => $t->toDateString(), 'open' => $c - 2, 'high' => $c + 6, 'low' => $c - 7, 'close' => $c, 'volume' => 9_000_000, 'value' => $c * 9_000_000, 'listed_shares' => 1_000_000_000, 'source' => 'ringkasan_saham']);
            $t = $t->subWeekday();
        }
    }

    /** Baris kuartal berdiri sendiri: tahun, kuartal, pendapatan, laba kotor, laba bersih */
    private function laporan(string $kode, array $baris, array $o = []): void
    {
        foreach ($baris as [$th, $q, $p, $k, $b]) {
            DB::table('emiten_financials')->insert($o + ['kode' => $kode, 'year' => $th, 'quarter' => "Q$q", 'period' => "Q$q", 'period_type' => 'Quarterly', 'currency' => 'IDR', 'unit' => 'billion', 'revenue' => $p, 'gross_profit' => $k, 'net_profit' => $b, 'data_source' => 'yfinance_tv']);
        }
    }

    private function catatUlang(): void
    {
        Cache::flush();
        $this->semula = $this->isiSitus();
    }

    private function kirim(User $u, string $ke, array $isi = [], string $cara = 'post'): TestResponse
    {
        return $this->actingAs($u)->{$cara.'Json'}(self::API.$ke, $isi);
    }

    private function data(string $kode): array
    {
        return $this->kirim($this->admin, "/data/$kode", cara: 'get')->assertOk()->json();
    }

    private function tanya(string $isi, ?string $layar = null, ?User $u = null): array
    {
        return last($this->kirim($u ?? $this->admin, '/pesan', ['isi' => $isi, 'kode' => $layar])->assertOk()->json('pesan'));
    }

    // Akses

    public function test_cuma_admin_yang_membaca_data_avenir(): void
    {
        $this->kirim($this->admin, '/data/SIDO', cara: 'get')->assertOk()->assertJson(['kode' => 'SIDO', 'contoh' => false]);
        $this->kirim($this->admin, '/cari?q=sid', cara: 'get')->assertOk()->assertExactJson([['kode' => 'SIDO', 'nama' => 'Industri Jamu Uji']]);
        foreach (['/data/SIDO', '/cari?q=sid'] as $ke) {
            $this->kirim($this->tim, $ke, cara: 'get')->assertNotFound();
            foreach (['mitra', 'user', 'subscriber', 'editor'] as $r) {
                $this->kirim($this->akun("Uji $r", $r), $ke, cara: 'get')->assertNotFound();
            }
        }
        $this->semula = $this->isiSitus(); // akun uji baru
        // Tim internal tetap memakai contoh, walau mengaku sedang membuka SIDO
        $this->assertStringContainsString('belum disambungkan', $this->tanya('Bagaimana teknikal SIDO?', 'SIDO', $this->tim)['isi']);
        $this->actingAs($this->tim)->get('/my-avenir')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->where('asli', false)->where('data.contoh', true)->where('pantauan', [])->etc());
    }

    public function test_mikrofon_cuma_dibuka_di_halaman_my_avenir_untuk_admin(): void
    {
        $izin = fn (?User $u, string $ke) => ($u ? $this->actingAs($u) : $this)->get($ke)->headers->get('Permissions-Policy');
        $tutup = 'camera=(), microphone=(), geolocation=(), payment=()';
        $this->assertSame($tutup, $izin(null, '/login'));
        $this->assertSame('camera=(), microphone=(self), geolocation=(), payment=()', $izin($this->admin, '/my-avenir'));
        foreach (['/', '/my-avenir/studio'] as $ke) {
            $this->assertSame($tutup, $izin($this->admin, $ke), $ke);
        }
        $this->assertSame($tutup, $izin($this->tim, '/my-avenir'));
        config(['my_avenir.aktif' => false]);
        $this->assertSame($tutup, $izin($this->admin, '/my-avenir'));
    }

    /** Izin mikrofon menempel di dokumen, jadi admin yang datang lewat tautan Inertia memuat halamannya penuh sekali */
    public function test_pindah_lewat_tautan_memuat_halaman_penuh_untuk_admin(): void
    {
        $h = ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request())];
        $this->actingAs($this->admin)->get('/my-avenir?a=1', $h)->assertStatus(409)->assertHeader('X-Inertia-Location', url('/my-avenir?a=1'));
        $this->get('/my-avenir', $h + ['X-Inertia-Partial-Component' => 'V2/MyAvenir', 'X-Inertia-Partial-Data' => 'keadaan'])->assertOk()->assertJsonPath('component', 'V2/MyAvenir');
        $this->actingAs($this->tim)->get('/my-avenir', $h)->assertOk()->assertJsonPath('component', 'V2/MyAvenir');
    }

    public function test_peran_yang_dicabut_langsung_berlaku(): void
    {
        $id = $this->mulai('Pantau SIDO, kabari kalau harga di bawah 600');
        $this->admin->syncRoles(['tim_internal']);
        $this->semula = $this->isiSitus();
        $u = $this->admin->fresh();
        $this->kirim($u, '/data/SIDO', cara: 'get')->assertNotFound();
        $this->kirim($u, "/misi/$id/periksa")->assertNotFound();
        $u->syncRoles(['user']);
        $this->semula = $this->isiSitus();
        $this->kirim($u->fresh(), '/keadaan', cara: 'get')->assertNotFound();
    }

    public function test_sakelar_mati_mengembalikan_data_contoh(): void
    {
        config(['my_avenir.data_asli' => false]);
        $this->kirim($this->admin, '/data/SIDO', cara: 'get')->assertNotFound();
        $this->actingAs($this->admin)->get('/my-avenir')->assertInertia(fn (AssertableInertia $p) => $p->where('asli', false)->where('data.kode', 'DEMO')->etc());
    }

    public function test_dua_admin_punya_ruang_dan_watchlist_sendiri(): void
    {
        $b = $this->akun('Admin Dua', 'admin');
        foreach (['SIDO', 'KLBF'] as $k) {
            $t[$k] = DB::table('tickers')->insertGetId(['symbol' => $k, 'company_name' => "PT $k"]);
        }
        DB::table('watchlists')->insert([['user_id' => $this->admin->id, 'ticker_id' => $t['SIDO']], ['user_id' => $b->id, 'ticker_id' => $t['KLBF']]]);
        $this->semula = $this->isiSitus();
        $this->mulai('Pantau SIDO, kabari kalau harga di bawah 600');

        $lihat = fn (User $u) => $this->actingAs($u)->get('/my-avenir')->viewData('page')['props'];
        [$x, $y] = [$lihat($this->admin), $lihat($b)];
        $this->assertSame([['SIDO'], ['KLBF']], [array_column($x['pantauan'], 'kode'), array_column($y['pantauan'], 'kode')]);
        $this->assertSame(['SIDO', 'KLBF'], [$x['data']['kode'], $y['data']['kode']]);
        $this->assertSame([1, 0], [count($x['keadaan']['misi']), count($y['keadaan']['misi'])]);
        $this->assertSame([], $y['keadaan']['pesan']);
        $this->kirim($b, '/misi/'.$x['keadaan']['misi'][0]['id'].'/periksa')->assertNotFound();
    }

    public function test_tanpa_watchlist_dibuka_sido(): void
    {
        $this->actingAs($this->admin)->get('/my-avenir')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->where('asli', true)->where('data.kode', 'SIDO')->where('data.saran.1', 'Pantau SIDO, kabari kalau margin kotor turun atau harga di bawah 500')->etc());
    }

    // Isi datanya

    public function test_kartu_sido_membawa_angka_tanggal_dan_sumber(): void
    {
        $d = $this->data('sido');
        $this->assertSame(['Industri Jamu Uji', 500, '2026-12-29', 'Ringkasan saham BEI', 'penutupan 29 Des 2026', null], [$d['nama'], $d['harga']['harga'], $d['harga']['tanggal'], $d['harga']['sumber'], $d['harga']['per'], $d['harga']['catatan']]);
        $f = $d['fundamental'];
        $this->assertSame(['3Q25', '4Q25', '1Q26', '2Q26', '3Q26'], array_column($f['kuartal'], 'periode'));
        $this->assertEquals([1034.5, 540, 260, 52.2, 25.1], array_values(array_intersect_key(last($f['kuartal']), array_flip(['pendapatan', 'laba_kotor', 'laba_bersih', 'margin_kotor', 'margin_bersih']))));
        $this->assertSame(['Rp B', 'Yahoo Finance dan TradingView', 'laporan sampai 3Q26, 30 Sep 2026'], [$f['satuan'], $f['sumber'], $f['per']]);
        $o = $d['kepemilikan'];
        $this->assertEquals([['nama' => 'PT Induk Uji', 'persen' => 60.5, 'asing' => false], ['nama' => 'Dana Asing Uji', 'persen' => 9.25, 'asing' => true]], $o['pemegang']);
        $this->assertSame([30.25, 'Data kepemilikan KSEI dan IDX', 'per 30 Nov 2026'], [$o['sisa'], $o['sumber'], $o['per']]);
    }

    public function test_angkanya_sama_dengan_yang_dibaca_terminal(): void
    {
        $d = $this->data('SIDO');
        $q = collect($this->getJson('/api/emiten/SIDO/financials')->json('quarterly'))->first();
        $this->assertEquals([$q['revenue'], $q['net_profit']], [last($d['fundamental']['kuartal'])['pendapatan'], last($d['fundamental']['kuartal'])['laba_bersih']]);
        $o = $this->actingAs($this->admin)->getJson('/api/emiten/SIDO/profile-ownership')->json('ownership');
        $this->assertEquals([$o['public'], $o['holders'][0]['n']], [$d['kepemilikan']['sisa'], $d['kepemilikan']['pemegang'][0]['nama']]);
        $t = app(Teknikal::class)->untuk('SIDO', '2026-12-29');
        $this->assertEquals($t['ukuran']['rsi14'], $d['teknikal']['ukuran']['rsi14']);
        $this->assertEquals($t['level'], $d['teknikal']['level']);
        $this->assertEqualsWithDelta($t['ukuran']['ma20']['v'], last($d['teknikal']['seri'])['ma20'], 5, 'beda paling banyak satu fraksi harga');
        $this->assertEquals(round(last($d['teknikal']['seri'])['ma20']), $d['teknikal']['ukuran']['ma20']['v']);
        $this->assertCount(90, $d['teknikal']['seri']);
        $this->assertNotNull($d['teknikal']['seri'][0]['ma20']);
    }

    public function test_yang_kosong_ditulis_kosong(): void
    {
        $d = $this->data('KSNG');
        foreach (['harga', 'fundamental', 'teknikal', 'kepemilikan'] as $p) {
            $this->assertStringContainsString('belum ada di data Avenir', $d[$p]['kosong'], $p);
            $this->assertNull($d[$p]['per']);
        }
        $p = $this->tanya('Ringkas KSNG');
        $this->assertSame(['KSNG belum bisa kuringkas. Belum ada di data Avenir: harga harian, laporan keuangan, dan daftar pemegang saham.', null], [$p['isi'], $p['lampiran']]);
        $this->kirim($this->admin, '/data/ZZZZ', cara: 'get')->assertNotFound();
    }

    public function test_kartu_menampilkan_yang_ada_lalu_satu_kalimat_untuk_yang_tidak_ada(): void
    {
        $k = $this->tanya('Ringkas SIDO')['lampiran'];
        $this->assertSame([['Harga penutupan', 'RSI 14', 'Pendapatan', 'Laba bersih', 'Margin kotor', 'Pemegang terbesar'], null], [array_column($k['baris'], 0), $k['catatan']]);
        $k = $this->tanya('Ringkas KLBF')['lampiran'];
        $this->assertSame([['Harga penutupan', 'RSI 14'], 'Belum ada di data Avenir: laporan keuangan dan daftar pemegang saham.'], [array_column($k['baris'], 0), $k['catatan']]);
        $this->laporan('BBCA', [[2026, 3, 120, null, 50]]);
        $this->catatUlang();
        $k = $this->tanya('Ringkas BBCA')['lampiran'];
        $this->assertSame([['Pendapatan', 'Laba bersih'], 'Belum ada di data Avenir: harga harian, daftar pemegang saham, dan margin kotor 3Q26.'], [array_column($k['baris'], 0), $k['catatan']]);
    }

    public function test_yang_gagal_dibaca_tidak_disebut_belum_ada(): void
    {
        $this->mock(KuartalAsli::class, fn ($m) => $m->shouldReceive('untuk')->andThrow(new RuntimeException('uji')));
        $this->mock(DeskBriefController::class, fn ($m) => $m->shouldReceive('emitenProfileOwnership')->andReturn(['ownership' => ['holders' => []]]));
        $k = $this->tanya('Ringkas SIDO')['lampiran'];
        $this->assertSame('Belum ada di data Avenir: daftar pemegang saham. Gagal dibaca: laporan keuangan. Coba tanya lagi sebentar lagi.', $k['catatan']);
    }

    /** Kejadian di Demo 30 Des 2026: laporan SIDO terbaca sekali, lalu bacaan berikutnya dari cache rusak */
    #[DataProvider('cacheServer')]
    public function test_dibuka_dua_kali_tetap_sama(string $jenis): void
    {
        config(['cache.default' => $jenis, 'cache.stores.file.path' => $folder = sys_get_temp_dir().'/cache-uji-'.uniqid()]);
        Exceptions::fake();
        foreach (['/api/my-avenir/data/SIDO', '/api/emiten/SIDO/financials', '/api/emiten/SIDO/profile-ownership'] as $url) {
            $sekali = $this->actingAs($this->admin)->getJson($url)->assertOk()->getContent();
            $this->assertStringNotContainsString('"gagal":true', $sekali);
            $this->assertSame($sekali, $this->getJson($url)->assertOk()->getContent(), $url);
            $this->assertStringNotContainsString('Incomplete', $sekali);
        }
        $k = $this->tanya('Ringkas SIDO')['lampiran'];
        $this->assertSame([6, null], [count($k['baris']), $k['catatan']]);
        Exceptions::assertNothingReported();
        File::deleteDirectory($folder);
    }

    public function test_pemegang_dari_berkas_bawaan_menyebut_tanggalnya(): void
    {
        $this->app->instance(PemegangBawaan::class, new PemegangBawaan);
        $d = $this->data('BBCA')['kepemilikan'];
        $this->assertSame(['Dwimuria Investama Andalan', 54.94, 'per 29 Mei 2026'], [$d['pemegang'][0]['nama'], $d['pemegang'][0]['persen'], $d['per']]);
        $this->assertStringContainsString('Belum ada daftar yang lebih baru', $d['catatan']);
        $isi = $this->tanya('Siapa pemegang saham BBCA?')['isi'];
        $this->assertStringContainsString('yang tercatat per 29 Mei 2026, dari yang terbesar: Dwimuria Investama Andalan 54,94%', $isi);
        $this->assertStringContainsString('Belum ada daftar yang lebih baru', $isi);
        // Emiten yang punya snapshot tetap memakai snapshotnya
        $d = $this->data('SIDO')['kepemilikan'];
        $this->assertSame(['PT Induk Uji', 'per 30 Nov 2026', null], [$d['pemegang'][0]['nama'], $d['per'], $d['catatan']]);
    }

    public static function cacheServer(): array
    {
        return ['tabel cache' => ['database'], 'berkas' => ['file']];
    }

    public function test_laba_kotor_yang_tidak_dilaporkan_tidak_jadi_nol(): void
    {
        $this->laporan('BBCA', [[2025, 3, 100, null, 40], [2026, 3, 120, null, 50]]);
        $this->catatUlang();
        $q = last($this->data('BBCA')['fundamental']['kuartal']);
        $this->assertSame([null, null], [$q['laba_kotor'], $q['margin_kotor']]);
        $this->assertEquals(41.7, $q['margin_bersih']);
    }

    /** Semua angka laporan ditampilkan dalam rupiah, dikonversi dengan kurs CMS */
    public function test_emiten_dolar_ditampilkan_dalam_rupiah(): void
    {
        $this->laporan('ADRO', [[2026, 3, 1250e6, 400e6, 210e6]], ['currency' => 'USD', 'unit' => 'full', 'eps' => 0.007]);
        DB::table('stock_prices')->insert(['kode' => 'ADRO', 'date' => '2026-12-28', 'close' => 2000, 'volume' => 1e6, 'listed_shares' => 30e9, 'source' => 'ringkasan_saham']);
        $this->catatUlang();
        $f = $this->data('ADRO')['fundamental'];
        $kurs = CurrencyExchangeService::getQuarterRates(2026, 'Q3')['avg'];
        $this->assertSame('Rp B', $f['satuan']);
        $this->assertEqualsWithDelta([1.25 * $kurs, 0.21 * $kurs], [last($f['kuartal'])['pendapatan'], last($f['kuartal'])['laba_bersih']], 0.01);
        $this->assertStringNotContainsString('US$', $this->tanya('Laporan keuangan ADRO')['isi']);
    }

    public function test_emiten_yang_berhenti_ditransaksikan_diberi_catatan(): void
    {
        config(['proyeksi.min_emiten_aktif' => 1]);
        DB::table('stock_prices')->where('kode', 'KLBF')->where('date', '>', '2026-12-18')->update(['volume' => 0]);
        $this->catatUlang();
        $d = $this->data('KLBF');
        $this->assertSame('2026-12-18', $d['harga']['tanggal']);
        $this->assertSame('Tidak ada transaksi sesudahnya di data. Sesi terakhir yang tercatat 29 Des 2026.', $d['harga']['catatan']);
        $this->assertSame($d['harga']['catatan'], $d['teknikal']['catatan']);
    }

    public function test_split_disetarakan_dan_emiten_sepi_tetap_punya_harga(): void
    {
        DB::table('stock_prices')->where('kode', 'KLBF')->where('date', '<', '2026-12-15')->update(['close' => DB::raw('close * 5'), 'open' => DB::raw('open * 5'), 'high' => DB::raw('high * 5'), 'low' => DB::raw('low * 5'), 'listed_shares' => 200_000_000]);
        DB::table('stock_prices')->where('kode', 'SIDO')->update(['value' => 1000, 'volume' => 100]);
        $this->catatUlang();
        $c = array_column($this->data('KLBF')['teknikal']['seri'], 'c');
        $this->assertLessThan(1600, max($c));
        $t = $this->data('SIDO')['teknikal'];
        $this->assertSame(['Transaksinya terlalu sepi', null, []], [$t['tanpa_indikator'], $t['level'], $t['ukuran']]);
        $this->assertEquals(500, $t['harga']);
    }

    public function test_harga_baru_langsung_terbaca(): void
    {
        $this->data('SIDO');
        DB::table('stock_prices')->where('kode', 'SIDO')->where('date', '2026-12-29')->update(['close' => 480]);
        $this->semula = $this->isiSitus();
        $d = $this->data('SIDO');
        $this->assertEquals([480, 480], [$d['harga']['harga'], $d['teknikal']['harga']]);
    }

    public function test_satu_bagian_gagal_tidak_menjatuhkan_yang_lain(): void
    {
        DB::table('ownership_edges')->delete();
        DB::statement('ALTER TABLE ownership_edges RENAME TO ownership_edges_x');
        Cache::flush();
        $d = $this->data('SIDO');
        $this->assertTrue($d['kepemilikan']['gagal']);
        $this->assertStringContainsString('gagal dibaca', $d['kepemilikan']['kosong']);
        $this->assertEquals(500, $d['harga']['harga']);
        DB::statement('ALTER TABLE ownership_edges_x RENAME TO ownership_edges');
        $this->semula = $this->isiSitus();
    }

    // Agent

    private function mulai(string $isi): string
    {
        $id = $this->kirim($this->admin, '/pesan', ['isi' => $isi])->assertOk()->json('misi.0.id');
        $this->kirim($this->admin, "/misi/$id", ['status' => 'berjalan'])->assertOk();

        return $id;
    }

    public function test_misi_sido_dicek_dengan_data_avenir(): void
    {
        $id = $this->mulai('Pantau SIDO, kabari kalau margin kotor turun atau harga di bawah 510');
        $this->assertSame('SIDO', Misi::findOrFail($id)->kode);
        $x = $this->kirim($this->admin, "/misi/$id/periksa")->assertOk()->json();
        $judul = array_column(array_filter($x['kejadian'], fn ($k) => $k['alert']), 'judul');
        $this->assertSame(['Harga penutupan SIDO 500, di bawah batasmu 510', 'Margin kotor SIDO 3Q26 52,2%, turun dari 55,6% di 3Q25'], $judul);
        $p = last($x['pesan'])['lampiran'];
        $this->assertSame(['SIDO', 'teknikal', 'Ringkasan saham BEI', 'penutupan 29 Des 2026'], [$p['kode'], $p['panel'], $p['sumber'], $p['per']]);
        // Dicek lagi dengan data yang sama tidak menambah alert
        $y = $this->kirim($this->admin, "/misi/$id/periksa")->assertOk()->json();
        $this->assertCount(2, array_filter($y['kejadian'], fn ($k) => $k['alert']));
        $this->assertSame('SIDO', $y['tesis'][0]['kode']);
        $this->kirim($this->admin, '/kejadian/'.$x['kejadian'][0]['id'].'/tesis')->assertOk()->assertJsonPath('tesis.0.versi', 2);
    }

    public function test_yang_belum_bisa_dicek_tidak_dilaporkan_aman(): void
    {
        $this->laporan('KLBF', [[2026, 3, 1000, 500, 100]]);
        $this->catatUlang();
        foreach (['KSNG' => ['KSNG. Laporan keuangan kuartalannya belum ada', 'KSNG. Harga hariannya belum ada'], 'KLBF' => ['margin kotor KLBF 3Q25 belum ada']] as $kode => $harus) {
            $id = $this->mulai("Pantau $kode, kabari kalau margin kotor turun atau harga di bawah 100");
            $k = collect($this->kirim($this->admin, "/misi/$id/periksa")->assertOk()->json('kejadian'))->where('misi_id', $id)->where('jenis', 'cek')->pluck('judul')->implode(' ');
            foreach ($harus as $h) {
                $this->assertStringContainsString("Belum bisa dicek: $h", $k);
            }
            $this->assertStringNotContainsString('tidak ada yang baru', $k);
        }
    }

    #[DataProvider('pertanyaan')]
    public function test_jawaban(string $isi, string $harus, ?string $panel, ?string $layar = null): void
    {
        $p = $this->tanya($isi, $layar);
        $this->assertStringContainsString($harus, $p['isi']);
        $this->assertSame($panel, $p['lampiran']['panel'] ?? $p['lampiran']['jenis'] ?? null);
        if ($panel && isset($p['lampiran']['panel'])) {
            $this->assertNotEmpty($p['lampiran']['sumber']);
            $this->assertNotEmpty($p['lampiran']['per']);
        }
    }

    public static function pertanyaan(): array
    {
        return [
            'laporan' => ['Bagaimana laporan keuangan SIDO?', 'SIDO 3Q26: pendapatan Rp1,03 T, laba bersih Rp260 B. Margin kotornya 52,2%, turun dari 55,6% di 3Q25.', 'fundamental'],
            'teknikal' => ['teknikal SIDO', 'Harga penutupan SIDO 500', 'teknikal'],
            'pemegang' => ['Siapa pemegang saham SIDO?', 'PT Induk Uji 60,5%, Dana Asing Uji 9,25%. Sisanya yang tidak tercatat di daftar itu 30,25%, dan itu bukan angka free float.', 'kepemilikan'],
            'ringkas' => ['Ringkas SIDO', 'Ini SIDO menurut data terakhir yang ada.', 'kartu'],
            'kode saja' => ['SIDO', 'Ini SIDO', 'kartu'],
            'huruf kecil' => ['cek saham sido', 'Ini SIDO', 'kartu'],
            'ikut emiten di layar' => ['Bagaimana teknikalnya?', 'Harga penutupan KLBF 1.500', 'teknikal', 'KLBF'],
            'kode kecil saja' => ['klbf', 'Ini KLBF', 'kartu', 'SIDO'],
            'kata biasa di awal' => ['laba terakhirnya berapa', 'SIDO 3Q26', 'fundamental', 'SIDO'],
            'cek laba bukan emiten LABA' => ['cek laba', 'SIDO 3Q26', 'fundamental', 'SIDO'],
            'emiten LABA dengan huruf besar' => ['Ringkas LABA', 'LABA belum bisa kuringkas', null],
            'dua emiten' => ['Harga SIDO dan KLBF', 'Aku baru bisa satu emiten sekali jawab, jadi ini SIDO dulu. Harga penutupan SIDO', 'teknikal'],
            'tidak dikenal' => ['Pantau ZZZZ', 'tidak menemukan emiten ZZZZ', null],
            'ajakan beli' => ['Beli SIDO sekarang?', 'tidak memberi ajakan beli atau jual', null],
            'riset kosong' => ['Ada riset SIDO?', 'Belum ada riset atau artikel Avenir', null],
            'kata biasa yang juga kode' => ['harga hoki berapa', 'Maksudmu emiten HOKI?', 'saran', 'SIDO'],
            'akhiran dipisah' => ['RSI nya berapa', 'RSI 14', 'teknikal', 'SIDO'],
            'kurs' => ['Kalau rupiah melemah, bagaimana kalau kurs naik buat SIDO?', 'belum ada di data yang tersambung', null],
            'rupiah di misi tetap misi' => ['Pantau SIDO, kabari kalau harga di bawah 450 rupiah', 'Ini rencanaku', 'misi'],
            'contoh masih ada' => ['Bagaimana teknikal DEMO?', 'Harga penutupan DEMO', 'teknikal', 'SIDO'],
            'tidak dimengerti' => ['terima kasih ya', 'aturan tetap', 'saran', 'SIDO'],
            'tesis belum ada' => ['tesis SIDO', 'belum punya tesis SIDO', null],
        ];
    }

    #[DataProvider('kodeDiPesan')]
    public function test_kode_emiten_terbaca_tanpa_melihat_huruf_besar(string $isi, string $kode): void
    {
        $this->laporan('KLBF', [[2026, 3, 1000, 500, 100]]);
        $this->catatUlang();
        // SIDO sedang terbuka di layar
        $p = $this->tanya($isi, 'SIDO');
        $this->assertStringContainsString($kode, $p['isi'].json_encode($p['lampiran']));
        $this->assertStringNotContainsString($kode === 'SIDO' ? 'KLBF' : 'SIDO', $p['isi'].json_encode($p['lampiran']));
        if (isset($p['lampiran']['kode'])) {
            $this->assertSame($kode, $p['lampiran']['kode']);
        }
    }

    public static function kodeDiPesan(): array
    {
        return array_map(null, [
            'harga klbf berapa', 'cek harga klbf', 'gimana klbf?', 'laba klbf', 'laporan Klbf', 'kepemilikan klbf', 'klbf naik kenapa, harga berapa', 'HARGA KLBF BERAPA', 'Pantau klbf, kabari kalau harga di bawah 1.000', 'kabari kalau harga klbf di bawah 1.000',
            'harga naik kenapa', 'laba terakhirnya berapa', 'cek data', 'ringkas data', 'ada data apa saja', 'kabari kalau harga di bawah 450', 'HARGA NAIK TERUS YA', 'teknikal untuk jangka panjang',
        ], [...array_fill(0, 10, 'KLBF'), ...array_fill(0, 8, 'SIDO')]);
    }

    #[DataProvider('emitenTidakJelas')]
    public function test_emiten_yang_tidak_jelas_ditanyakan_bukan_diganti_yang_terbuka(string $isi, string $harus, array $saran = []): void
    {
        $p = $this->tanya($isi, 'SIDO');
        $this->assertStringContainsString($harus, $p['isi']);
        $this->assertStringNotContainsString('500', $p['isi']);
        $this->assertSame($saran, $p['lampiran']['isi'] ?? []);
        $this->assertSame(0, Misi::count());
    }

    public static function emitenTidakJelas(): array
    {
        return [
            ['harga klbb berapa', 'tidak menemukan emiten KLBB', ['harga KLBF berapa']],
            ['harga shido berapa', 'tidak yakin emiten mana maksud "shido"', ['harga SIDO berapa']],
            ['zzzz gimana?', 'tidak menemukan emiten ZZZZ'],
            ['kabari kalau harga zzzz di bawah 1.000', 'tidak menemukan emiten ZZZZ'],
            ['harga telkom berapa', 'tidak yakin emiten mana maksud "telkom"'],
            ['kabari kalau farmasi di bawah 1.000', 'Yang mirip: KLBF (Farmasi Uji)', ['kabari kalau KLBF di bawah 1.000']],
            ['pantau emas', 'Maksudmu emiten EMAS?', ['pantau EMAS']],
            ['harga emas berapa', 'Maksudmu emiten EMAS?', ['harga EMAS berapa']],
        ];
    }

    public function test_dua_emiten_atau_kode_yang_salah_disebutkan(): void
    {
        $this->assertStringStartsWith('Aku tidak menemukan ZZZZ di daftar Avenir, jadi ini KLBF saja. ', $this->tanya('Harga klbf dan ZZZZ', 'SIDO')['isi']);
        $p = $this->tanya('Pantau klbf dan sido, kabari kalau harga di bawah 100');
        $this->assertStringStartsWith('Aku baru bisa satu emiten sekali jawab, jadi ini KLBF dulu. Ini rencanaku.', $p['isi']);
        $this->assertSame('KLBF', $p['lampiran']['kode']);
        $this->assertStringStartsWith('KSNG. ', $this->tanya('kepemilikan ksng', 'SIDO')['isi']);
    }

    public function test_pencarian(): void
    {
        $this->assertSame(['KLBF'], array_column($this->kirim($this->admin, '/cari?q=farmasi', cara: 'get')->json(), 'kode'));
        $this->assertSame([], $this->kirim($this->admin, '/cari?q=%25', cara: 'get')->json());
        $this->kirim($this->admin, '/cari', cara: 'get')->assertStatus(422);
        $this->assertNull(app(DataAvenir::class)->nama('sido'));
    }
}

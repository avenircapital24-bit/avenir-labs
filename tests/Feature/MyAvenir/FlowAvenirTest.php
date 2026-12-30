<?php

namespace Tests\Feature\MyAvenir;

use App\Models\MyAvenir\Kejadian;
use App\Models\MyAvenir\Pesan;
use App\Models\MyAvenir\Tesis;
use App\Models\User;
use App\Services\AvenirTerminalFlowService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use Tests\Feature\Admin\Cms\CmsTestCase;

/** Flow Terminal di My Avenir, dan isi lama akun yang tidak lagi admin. Angka di sini karangan untuk tes. */
class FlowAvenirTest extends CmsTestCase
{
    private const API = '/api/my-avenir';

    private string $semula;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-29 21:30:00');
        config(['my_avenir.aktif' => true]);
        Queue::fake();
        Storage::fake('public');
        foreach (['SIDO' => 'Industri Jamu Uji', 'KLBF' => 'Farmasi Uji'] as $k => $n) {
            DB::table('master_stocks')->insert(['code' => $k, 'name' => $n, 'sector' => 'Healthcare']);
        }
        for ($i = 0, $t = Carbon::parse('2026-12-29'); $i < 60; $i++, $t = $t->subWeekday()) {
            $c = 500 + $i % 7;
            DB::table('stock_prices')->insert(['kode' => 'SIDO', 'date' => $t->toDateString(), 'open' => $c, 'high' => $c + 5, 'low' => $c - 5, 'close' => $c, 'volume' => 9_000_000, 'value' => $c * 9_000_000, 'listed_shares' => 1_000_000_000, 'source' => 'ringkasan_saham']);
            if ($i >= 1 && $i <= 40) { // broker terlambat satu sesi dari harga
                foreach (['AK' => [9e9, 1e9, 90, 10], 'XL' => [1e9, 9e9, 1000, 9000]] as $b => [$beli, $jual, $fb, $fj]) {
                    DB::table('broker_summaries')->insert(['kode' => 'SIDO', 'date' => $t->toDateString(), 'broker_code' => $b, 'buy_value' => $beli, 'sell_value' => $jual, 'buy_lot' => $beli / $c / 100, 'sell_lot' => $jual / $c / 100, 'buy_freq' => $fb, 'sell_freq' => $fj]);
                }
            }
        }
        $this->semula = $this->isiSitus();
    }

    protected function tearDown(): void
    {
        $this->assertSame($this->semula, $this->isiSitus(), 'My Avenir cuma boleh membaca data flow');
        Http::assertNothingSent();
        Queue::assertNothingPushed();
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function isiSitus(): string
    {
        return md5(json_encode(array_map(fn ($t) => DB::table($t)->get(), ['broker_summaries', 'stock_prices', 'master_stocks'])));
    }

    private function kirim(User $u, string $ke, array $isi = [], string $cara = 'post'): TestResponse
    {
        return $this->actingAs($u)->{$cara.'Json'}(self::API.$ke, $isi);
    }

    private function tanya(string $isi, ?string $layar = 'SIDO', ?User $u = null): array
    {
        return last($this->kirim($u ?? $this->admin, '/pesan', ['isi' => $isi, 'kode' => $layar])->assertOk()->json('pesan'));
    }

    private function mulai(string $isi, ?User $u = null): string
    {
        $id = $this->tanya($isi, null, $u)['lampiran']['misi_id'];
        $this->kirim($u ?? $this->admin, "/misi/$id", ['status' => 'berjalan'])->assertOk();

        return $id;
    }

    private function peran(string $r): User
    {
        $this->admin->syncRoles([$r]);

        return $this->admin = $this->admin->fresh();
    }

    public function test_cuma_admin_dan_isinya_sama_dengan_flow_terminal(): void
    {
        $this->kirim($this->tim, '/flow/SIDO', cara: 'get')->assertNotFound();
        $x = $this->kirim($this->admin, '/flow/SIDO', cara: 'get')->assertOk()->assertHeader('Cache-Control', 'no-store, private')->json();
        $t = json_decode(json_encode(app(AvenirTerminalFlowService::class)->getFlowData('SIDO')), true);

        $this->assertSame(['2026-12-28', 'Broker summary Avenir', 'per 28 Des 2026'], [$x['tanggal'], $x['sumber'], $x['per']]);
        $this->assertCount(40, $t['broker']['hari']);
        $this->assertSame(array_slice($t['broker']['hari'], -20), $x['isi']['broker']['hari']);
        foreach (['grup', 'harga'] as $k) {
            $this->assertSame($t[$k], $x['isi'][$k], $k);
        }
        $this->assertSame('Data brokernya belum ada di data Avenir.', $this->kirim($this->admin, '/flow/KLBF', cara: 'get')->assertOk()->json('kosong'));
    }

    #[DataProviderExternal(DataAvenirTest::class, 'cacheServer')]
    public function test_dibuka_dua_kali_tetap_sama(string $jenis): void
    {
        config(['cache.default' => $jenis, 'cache.stores.file.path' => $folder = sys_get_temp_dir().'/cache-uji-'.uniqid()]);
        foreach (['/api/my-avenir/flow/SIDO', '/api/terminal/flow-sme/SIDO', '/api/terminal/flow-sme/KLBF'] as $url) {
            $sekali = $this->actingAs($this->admin)->getJson($url)->assertOk()->getContent();
            $this->assertSame($sekali, $this->getJson($url)->assertOk()->getContent(), $url);
            $this->assertStringNotContainsString('Incomplete', $sekali);
        }
        $this->assertStringContainsString('"registri":{}', $sekali);
        File::deleteDirectory($folder);
    }

    #[DataProvider('soal')]
    public function test_jawaban(string $isi, string $harus, ?string $panel): void
    {
        $x = $this->tanya($isi);
        $this->assertStringContainsString($harus, $x['isi']);
        $this->assertSame($panel, $x['lampiran']['panel'] ?? $x['lampiran']['jenis'] ?? null);
    }

    public static function soal(): array
    {
        return [
            ['Bagaimana flow SIDO?', 'Flow SIDO 28 Des 2026, semua pasar termasuk nego: big money beli bersih Rp8 B (1 broker), broker asing beli bersih Rp8 B, broker ritel jual bersih Rp8 B', 'flow'],
            ['asing jual berapa di sido', 'broker asing beli bersih Rp8 B', 'flow'],
            ['bandarnya akumulasi?', 'big money beli bersih', 'flow'],
            ['Flow KLBF gimana', 'KLBF. Data brokernya belum ada', null],
            ['asing masuk, sebaiknya beli?', 'tidak memberi ajakan', null],
            ['rekomendasi beli SIDO', 'tidak memberi ajakan', null],
            ['Pantau SIDO, kabari kalau big money mulai jual bersih atau asing beli', 'Ini rencanaku', 'misi'],
            ['Pantau SIDO, kabari kalau asing jual bersih di atas 10 miliar', 'Batas flow-nya belum bisa kubaca', null],
            ['Pantau SIDO, kabari kalau smart money berubah', 'Batas flow-nya belum bisa kubaca', null],
        ];
    }

    public function test_misi_flow_dicek_sekali_per_tanggal_data(): void
    {
        $id = $this->mulai('Pantau SIDO, kabari kalau big money jual bersih atau ritel jual bersih');
        $this->assertSame(['Big money jual bersih di sesi terakhir, semua pasar', 'Broker ritel jual bersih di sesi terakhir, semua pasar'], $this->kirim($this->admin, '/keadaan', cara: 'get')->json('misi.0.pemicu'));
        foreach ([1, 2] as $_) {
            $a = collect($this->kirim($this->admin, "/misi/$id/periksa")->assertOk()->json('kejadian'))->where('alert', true);
            $this->assertSame(['Broker ritel SIDO jual bersih Rp8 B'], $a->pluck('judul')->all());
        }
        $id = $this->mulai('Pantau KLBF, kabari kalau big money jual bersih');
        $this->assertStringContainsString('Belum bisa dicek: KLBF. Data brokernya belum ada', json_encode($this->kirim($this->admin, "/misi/$id/periksa")->json('kejadian')));
    }

    private function broker(string $kode, string $broker, ?string $pasar, float $beli, float $jual): void
    {
        DB::table('broker_summaries')->insert(['kode' => $kode, 'date' => '2026-12-28', 'market' => $pasar, 'broker_code' => $broker, 'buy_value' => $beli, 'sell_value' => $jual, 'buy_lot' => $beli / 5e4, 'sell_lot' => $jual / 5e4, 'buy_freq' => $beli ? 5 : 0, 'sell_freq' => $jual ? 5 : 0]);
        $this->semula = $this->isiSitus();
    }

    /** Di pasar reguler asing beli dan ritel jual. Dengan nego dan tunai arahnya berbalik, dan itu yang tampil di panel. */
    public function test_nego_ikut_dihitung_seperti_di_panel(): void
    {
        $this->broker('SIDO', 'BK', 'NG', 0, 50e9);
        $this->broker('SIDO', 'XL', 'NG', 20e9, 0);
        $this->broker('SIDO', 'XL', 'TN', 5e9, 0);
        $x = $this->tanya('Bagaimana flow SIDO?')['isi'];
        $this->assertStringContainsString('broker asing jual bersih Rp42 B, broker ritel beli bersih Rp17 B', $x);
        $this->assertStringContainsString('semua pasar termasuk nego', $x);

        $id = $this->mulai('Pantau SIDO, kabari kalau asing beli bersih, asing jual bersih, ritel beli bersih, atau ritel jual bersih');
        $a = collect($this->kirim($this->admin, "/misi/$id/periksa")->assertOk()->json('kejadian'))->where('alert', true);
        $this->assertEqualsCanonicalizing(['Broker asing SIDO jual bersih Rp42 B', 'Broker ritel SIDO beli bersih Rp17 B'], $a->pluck('judul')->all());
    }

    public function test_hari_yang_cuma_punya_nego_dan_kelompok_tanpa_transaksi(): void
    {
        $this->broker('KLBF', 'CC', 'NG', 0, 9e9);
        $this->assertStringContainsString('broker asing tidak ada transaksi, broker ritel tidak ada transaksi', $this->tanya('Bagaimana flow KLBF?')['isi']);
        $id = $this->mulai('Pantau KLBF, kabari kalau asing jual bersih atau ritel beli bersih');
        $this->assertEmpty(collect($this->kirim($this->admin, "/misi/$id/periksa")->assertOk()->json('kejadian'))->where('alert', true)->all());

        $this->broker('KLBF', 'AK', 'NG', 0, 16.8e9);
        $this->assertStringContainsString('broker asing jual bersih Rp16,8 B, broker ritel tidak ada transaksi', $this->tanya('Bagaimana flow KLBF?')['isi']);
        $this->broker('KLBF', 'XL', 'NG', 4e9, 4e9);
        $this->assertStringContainsString('broker ritel seimbang', $this->tanya('Bagaimana flow KLBF?')['isi']);
    }

    public function test_rata_rata_sama_dengan_garis_di_grafik_terminal(): void
    {
        $c = DB::table('stock_prices')->where('kode', 'SIDO')->orderByDesc('date')->pluck('close');
        $u = $this->kirim($this->admin, '/data/SIDO', cara: 'get')->assertOk()->json('teknikal.ukuran');
        foreach (['ma20' => 20, 'ma50' => 50] as $k => $n) {
            $this->assertEquals(round($c->take($n)->avg()), $u[$k]['v'], $k);
        }
    }

    public function test_isi_lama_disembunyikan_selama_perannya_dicabut_lalu_kembali(): void
    {
        $sido = $this->mulai('Pantau SIDO, kabari kalau harga di bawah 600');
        $this->kirim($this->admin, "/misi/$sido/periksa")->assertOk();
        $makro = $this->mulai('Pantau DEMO, kabari kalau BI Rate di atas 1');
        $this->tanya('Ringkas SIDO');
        $this->tanya('Bagaimana flow SIDO?');
        $kejadian = Kejadian::milik($this->admin)->where('jenis', 'pemicu')->value('id');
        $tesis = Tesis::milik($this->admin)->where('kode', 'SIDO')->value('id');
        $penuh = $this->kirim($this->admin, '/keadaan', cara: 'get')->assertOk()->json();
        $baris = fn () => array_map(fn ($t) => DB::table($t)->where('user_id', $this->admin->id)->count(), ['agen_misi', 'agen_tesis', 'agen_kejadian', 'agen_pesan']);
        $semula = $baris();

        $u = $this->peran('tim_internal');
        $x = $this->kirim($u, '/keadaan', cara: 'get')->assertOk()->json();
        $this->assertSame([[], [], []], [$x['misi'], $x['kejadian'], $x['pesan']]);
        $this->assertSame(['DEMO'], array_column($x['tesis'], 'kode'));
        $this->assertTrue($x['tersembunyi']);
        $this->assertStringNotContainsString('SIDO', json_encode($x));
        foreach (["/misi/$sido/periksa", "/misi/$makro/periksa", "/kejadian/$kejadian/tesis"] as $ke) {
            $this->kirim($u, $ke)->assertNotFound();
        }
        $this->kirim($u, "/misi/$sido", ['status' => 'jeda'])->assertNotFound();
        $this->kirim($u, "/tesis/$tesis", ['versi' => 1, 'alasan' => 'x', 'isi' => ['ringkas' => 'x', 'asumsi' => [], 'risiko' => [], 'batal' => []]])->assertNotFound();
        $this->assertSame($semula, $baris(), 'Isinya tidak dihapus');

        // Yang ditulis sesudahnya terlihat, dan tetap terlihat waktu perannya kembali
        $this->assertStringContainsString('Harga penutupan DEMO', $this->tanya('Bagaimana teknikal DEMO?', null, $u)['isi']);
        $this->assertCount(2, $this->kirim($u, '/keadaan', cara: 'get')->json('pesan'));

        $lagi = $this->kirim($this->peran('admin'), '/keadaan', cara: 'get')->assertOk()->json();
        $this->assertFalse($lagi['tersembunyi']);
        $this->assertSame([$penuh['misi'], $penuh['tesis'], $penuh['kejadian'], $penuh['pesan']], [$lagi['misi'], $lagi['tesis'], $lagi['kejadian'], array_slice($lagi['pesan'], 0, -2)]);
    }

    public function test_tesis_contoh_yang_direvisi_dari_angka_asli_ikut_disembunyikan(): void
    {
        $id = $this->mulai('Pantau DEMO, kabari kalau margin kotor turun');
        $this->kirim($this->admin, "/misi/$id/periksa")->assertOk();
        $k = Kejadian::milik($this->admin)->where('jenis', 'pemicu')->firstOrFail();
        $this->kirim($this->admin, "/kejadian/{$k->id}/tesis")->assertOk();
        $lihat = fn () => $this->kirim($this->admin, '/keadaan', cara: 'get')->json('tesis');
        $this->peran('tim_internal');
        $this->assertCount(1, $lihat(), 'Revisi dari data contoh tetap terlihat');

        DB::table('agen_misi')->where('id', $id)->update(['pemicu' => json_encode([['jenis' => 'makro_atas', 'nilai' => 1, 'seri' => 'bi']])]);
        $this->assertCount(0, $lihat());
        $this->peran('admin');
        $this->assertCount(1, $lihat());
    }

    public function test_akun_yang_tidak_pernah_admin_tidak_berubah(): void
    {
        $this->tanya('Bagaimana laporan keuangan DEMO?', null, $this->tim);
        $x = $this->kirim($this->tim, '/keadaan', cara: 'get')->assertOk()->json();
        $this->assertFalse($x['tersembunyi']);
        $this->assertCount(2, $x['pesan']);
        $this->assertNull(Pesan::milik($this->tim)->first()->lampiran);
        $this->tanya('Ringkas SIDO', null, $this->admin);
        $this->assertStringNotContainsString('"asli"', $this->kirim($this->admin, '/keadaan', cara: 'get')->getContent(), 'Tandanya tidak ikut terkirim');
    }
}

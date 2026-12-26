<?php

namespace Tests\Unit;

use App\Console\Commands\SyncBrokerSummaryFromInvezgoCommand;
use App\Services\AvenirTerminalFlowService;
use Cron\CronExpression;
use Illuminate\Console\Command;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schedule as ScheduleFacade;
use Tests\TestCase;

/** Sinkron broker summary: selesai sampai akhir, hemat token waktu data belum terbit, dan tidak berulang memberi kabar. */
class SinkronBroksumSelesaiTest extends TestCase
{
    use RefreshDatabase;

    public static int $bangun = 0;

    private int $permintaan = 0;

    private int $telegram = 0;

    private string $pesan = '';

    /** Jawaban Invezgo tiruan. Isinya fungsi dari alamat yang diminta. */
    private function jawab(callable $jawab): void
    {
        config(['services.invezgo.api_key' => 'test-key', 'services.invezgo.base_url' => 'https://api.invezgo.com', 'services.invezgo.monthly_limit' => 30000, 'services.telegram.bot_token' => 'uji', 'services.telegram.chat_id' => '-1']);
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Mail::fake();
        Http::fake([
            'https://api.telegram.org/*' => function ($r) {
                $this->telegram++;
                $this->pesan = $r['text'];

                return Http::response(['ok' => true]);
            },
            'https://api.invezgo.com/*' => function ($r) use ($jawab) {
                $this->permintaan++;

                return $jawab($r->url());
            },
        ]);
    }

    private function isi(int $nilai = 50000)
    {
        return Http::response([['code' => 'YP', 'buy_volume' => 1000, 'buy_value' => $nilai, 'buy_freq' => 2, 'buy_avg' => 50]]);
    }

    /** @return string[] */
    private function saham(int $jumlah): array
    {
        $kode = array_map(fn ($i) => 'AA'.chr(65 + intdiv($i, 26)).chr(65 + $i % 26), range(0, $jumlah - 1));
        foreach ($kode as $k) {
            DB::table('stock_prices')->insert(['kode' => $k, 'date' => '2026-12-18', 'volume' => 100]);
        }

        return $kode;
    }

    private function masuk(): int
    {
        return DB::table('broker_summaries')->distinct()->count('kode');
    }

    private function ringkasan(): string
    {
        return DB::table('api_sync_logs')->where('endpoint', 'like', '%/batch')->orderByDesc('id')->value('status');
    }

    /** Pembangunan data Terminal berat dan menulis berkas, jadi di sini cuma dihitung. */
    private function bangunTiruan(): void
    {
        self::$bangun = 0;
        $this->app[Kernel::class]->registerCommand(new class extends Command
        {
            protected $signature = 'terminal:build-data {--tab=}';

            public function handle(): int
            {
                SinkronBroksumSelesaiTest::$bangun++;

                return 0;
            }
        });
    }

    public function test_sinkron_yang_berhasil_selesai_dan_tab_flow_memakai_data_baru(): void
    {
        DB::table('stock_prices')->insert(['kode' => 'ACES', 'date' => '2026-12-07', 'volume' => 1000]);
        $flow = app(AvenirTerminalFlowService::class);
        $this->jawab(fn () => $this->isi(50000));
        $this->artisan('broker:sync-from-invezgo', ['--ticker' => 'ACES', '--date' => '2026-12-07'])->assertSuccessful();
        $this->assertSame(50000, $flow->getFlowData('ACES')['broker']['hari'][0][1][1]);

        $this->travel(2)->seconds();
        $this->jawab(fn () => $this->isi(70000));
        $this->artisan('broker:sync-from-invezgo', ['--ticker' => 'ACES', '--date' => '2026-12-07', '--fresh' => true])->assertSuccessful();
        $this->assertSame(70000, $flow->getFlowData('ACES')['broker']['hari'][0][1][1]);
        $this->assertSame(2, DB::table('api_sync_logs')->where('endpoint', '/analysis/summary/stock/batch')->where('status', 'success')->count());
    }

    public function test_data_belum_terbit_berhenti_bertanya_dan_tetap_dicoba_lagi(): void
    {
        $batas = SyncBrokerSummaryFromInvezgoCommand::BATAS_KOSONG;
        $this->saham($batas + 5);
        $this->jawab(fn () => Http::response(null, 204));
        $this->artisan('broker:sync-from-invezgo', ['--date' => '2026-12-18'])->assertFailed();
        $this->assertSame($batas, $this->permintaan);
        $this->assertSame('no_data', $this->ringkasan());
        $this->assertTrue(SyncBrokerSummaryFromInvezgoCommand::needsSyncForDate('2026-12-18'));

        $this->jawab(fn () => $this->isi());
        $this->artisan('broker:sync-from-invezgo', ['--date' => '2026-12-18'])->assertSuccessful();
        $this->assertSame($batas + 5, DB::table('broker_summaries')->distinct()->count('kode'));
        $this->assertSame('success', $this->ringkasan());
    }

    /** Tarikan yang terputus dilanjutkan sampai habis walau emiten kosongnya jadi berurutan. */
    public function test_tarikan_terputus_dilanjutkan_dan_tidak_macet(): void
    {
        $kode = $this->saham(100);
        $kosong = array_filter($kode, fn ($i) => $i % 4 === 0, ARRAY_FILTER_USE_KEY);
        $jawab = fn ($url) => in_array(basename(parse_url($url, PHP_URL_PATH)), $kosong, true) ? Http::response(null, 204) : $this->isi();
        $this->jawab(fn ($url) => $this->permintaan === 90 ? Http::response([], 429) : $jawab($url));
        $this->artisan('broker:sync-from-invezgo', ['--date' => '2026-12-18'])->assertFailed();
        $this->assertSame('rate_limited', $this->ringkasan());
        $this->assertLessThan(75, $this->masuk());

        $this->jawab($jawab);
        $this->artisan('broker:sync-from-invezgo', ['--date' => '2026-12-18'])->assertFailed();
        $this->assertSame(75, $this->masuk());
        $this->assertSame('incomplete', $this->ringkasan());

        $this->artisan('broker:sync-from-invezgo', ['--ticker' => $kode[0], '--date' => '2026-12-18'])->assertSuccessful();
    }

    /** Jadwal menanyakan emiten kosong tiga kali saja, tarikan manual dan percobaan terakhir menanyakannya lagi. */
    public function test_data_terbit_bertahap_tetap_bisa_dilengkapi(): void
    {
        $kode = $this->saham(100);
        $telat = array_slice($kode, 60);
        $this->jawab(fn ($url) => in_array(basename(parse_url($url, PHP_URL_PATH)), $telat, true) ? Http::response(null, 204) : $this->isi());
        $jadwal = ['--date' => '2026-12-18', '--lewati-kosong' => true, '--kabari-mulai' => '21:30'];
        $minta = function (array $opsi) {
            $sebelum = $this->permintaan;
            Artisan::call('broker:sync-from-invezgo', $opsi);

            return $this->permintaan - $sebelum;
        };
        $this->travelTo(Carbon::parse('2026-12-18 18:30', 'Asia/Jakarta'));
        $this->assertSame([100, 40, 40, 0, 0], array_map(fn () => $minta($jadwal), range(1, 5)));

        // Admin menarik ulang semua emiten: yang masih kosong ditanyakan lagi
        $this->assertSame(40, $minta(['--date' => '2026-12-18']));

        $this->travelTo(Carbon::parse('2026-12-18 21:30:04', 'Asia/Jakarta'));
        $this->assertSame(40, $minta($jadwal));
        $this->assertSame(1, $this->telegram);
        $this->assertStringContainsString('60 dari 100 emiten', $this->pesan);
        $this->assertStringContainsString('sekitar 40 token', $this->pesan);

        $this->jawab(fn () => $this->isi());
        $this->assertSame(40, $minta(['--date' => '2026-12-18']));
        $this->assertSame([100, 'success'], [$this->masuk(), $this->ringkasan()]);
    }

    /** Cron selalu jalan beberapa detik sesudah menitnya, jadi batas jamnya tidak boleh pas 21:30. */
    public function test_percobaan_setengah_sepuluh_malam_benar_jalan(): void
    {
        DB::table('stock_prices')->insert(['kode' => 'ACES', 'date' => '2026-12-28', 'volume' => 100]);
        $jalan = function (string $jam) {
            $this->travelTo(Carbon::parse("2026-12-28 $jam", 'Asia/Jakarta'));
            $this->app->forgetInstance(Schedule::class);
            ScheduleFacade::clearResolvedInstance(Schedule::class);
            require base_path('routes/console.php');
            $e = collect(app(Schedule::class)->events())->first(fn ($e) => str_contains((string) $e->command, 'broker:sync-from-invezgo'));

            return (new CronExpression($e->expression))->isDue(now()->timezone($e->timezone)->toDateTimeString()) && $e->filtersPass($this->app);
        };
        $hasil = [];
        foreach (['18:15:03', '18:30:03', '21:15:03', '21:30:03', '21:45:03'] as $jam) {
            $hasil[$jam] = $jalan($jam);
        }
        $this->assertSame(['18:15:03' => false, '18:30:03' => true, '21:15:03' => true, '21:30:03' => true, '21:45:03' => false], $hasil);
    }

    /** Perintahnya diambil dari jadwal dan dijalankan persis seperti yang ditulis Laravel. */
    public function test_perintah_dari_jadwal_diterima_dan_mengabari_malam_hari(): void
    {
        $jadwal = collect(app(Schedule::class)->events())->first(fn ($e) => str_contains((string) $e->command, 'broker:sync-from-invezgo'));
        $this->assertNotNull($jadwal);
        $perintah = substr($jadwal->command, strpos($jadwal->command, 'broker:sync-from-invezgo'));
        $this->assertStringContainsString('--bangun-ulang', $perintah);
        $tanggal = now()->timezone('Asia/Jakarta')->toDateString();
        $this->assertStringContainsString($tanggal, $perintah);

        $this->bangunTiruan();
        DB::table('stock_prices')->insert(['kode' => 'ACES', 'date' => $tanggal, 'volume' => 100]);
        $this->jawab(fn () => Http::response(null, 204));
        $this->travelTo(Carbon::parse("$tanggal 18:30", 'Asia/Jakarta'));
        $this->assertSame(1, Artisan::call($perintah));
        $this->assertSame([1, 0], [$this->permintaan, $this->telegram]);
        $this->travelTo(Carbon::parse("$tanggal 21:30", 'Asia/Jakarta'));
        $this->assertSame(1, Artisan::call($perintah));
        $this->assertSame([2, 1], [$this->permintaan, $this->telegram]);

        $this->jawab(fn () => $this->isi());
        $this->assertSame(0, Artisan::call($perintah));
        $this->assertSame(1, $this->masuk());
        $this->assertSame(1, self::$bangun);
        $this->assertSame(1, $this->telegram);
    }

    public function test_satu_emiten_galat_tidak_menahan_bangun_ulang(): void
    {
        $this->bangunTiruan();
        $kode = $this->saham(10);
        $this->jawab(fn ($url) => str_contains($url, $kode[3]) ? Http::response([], 500) : $this->isi());
        $this->artisan('broker:sync-from-invezgo', ['--date' => '2026-12-18', '--bangun-ulang' => true])->assertFailed();
        $this->assertSame(9, DB::table('broker_summaries')->distinct()->count('kode'));
        $this->assertSame(1, self::$bangun);

        $this->jawab(fn () => Http::response(null, 204));
        $this->artisan('broker:sync-from-invezgo', ['--date' => '2026-12-18', '--bangun-ulang' => true])->assertSuccessful();
        $this->assertSame(1, self::$bangun);
    }

    public function test_peringatan_yang_sama_sekali_sehari(): void
    {
        $this->saham(3);
        $this->jawab(fn () => Http::response([], 401));
        for ($i = 0; $i < 3; $i++) {
            $this->artisan('broker:sync-from-invezgo', ['--date' => '2026-12-18'])->assertFailed();
        }
        $this->assertSame(3, $this->permintaan);
        $this->assertSame(1, $this->telegram);

        $this->travel(1)->days();
        $this->artisan('broker:sync-from-invezgo', ['--date' => '2026-12-18'])->assertFailed();
        $this->assertSame(2, $this->telegram);
    }
}

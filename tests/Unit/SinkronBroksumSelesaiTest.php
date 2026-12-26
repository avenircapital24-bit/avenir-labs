<?php

namespace Tests\Unit;

use App\Console\Commands\SyncBrokerSummaryFromInvezgoCommand;
use App\Services\AvenirTerminalFlowService;
use Illuminate\Console\Command;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Sinkron broker summary: selesai sampai akhir, hemat token waktu data belum terbit, dan tidak berulang memberi kabar. */
class SinkronBroksumSelesaiTest extends TestCase
{
    use RefreshDatabase;

    public static int $bangun = 0;

    private int $permintaan = 0;

    private int $telegram = 0;

    /** Jawaban Invezgo tiruan. Isinya fungsi dari alamat yang diminta. */
    private function jawab(callable $jawab): void
    {
        config(['services.invezgo.api_key' => 'test-key', 'services.invezgo.base_url' => 'https://api.invezgo.com', 'services.invezgo.monthly_limit' => 30000, 'services.telegram.bot_token' => 'uji', 'services.telegram.chat_id' => '-1']);
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Mail::fake();
        Http::fake([
            'https://api.telegram.org/*' => function () {
                $this->telegram++;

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
        $this->artisan('broker:sync-from-invezgo', ['--date' => '2026-12-18'])->assertSuccessful();
        $this->assertSame($batas, $this->permintaan);
        $this->assertTrue(SyncBrokerSummaryFromInvezgoCommand::needsSyncForDate('2026-12-18'));

        $this->jawab(fn () => $this->isi());
        $this->artisan('broker:sync-from-invezgo', ['--date' => '2026-12-18'])->assertSuccessful();
        $this->assertSame($batas + 5, DB::table('broker_summaries')->distinct()->count('kode'));
    }

    public function test_satu_emiten_galat_tidak_menahan_bangun_ulang(): void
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

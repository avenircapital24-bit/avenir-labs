<?php

namespace Tests\Feature;

use App\Console\Commands\BangunFundamentalSekaliCommand;
use App\Console\Commands\PeriksaDataTerminalCommand;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Pemeriksa angka Fundamental: yang janggal tercatat, yang wajar tidak. */
class PeriksaDataTerminalTest extends TestCase
{
    private const PERIODE = ['2025-09-30', '2025-12-31', '2026-03-31', '2026-06-30', '2026-09-30'];

    private function sehat(array $ganti = []): array
    {
        return ['QREAL' => $ganti + ['periods' => self::PERIODE, 'rev' => [900, 950, 980, 1000, 1010], 'as' => [5000, 5100, 5200, 5300, 5400], 'eps' => [40, 41, 42, 43, 44], 'bvps' => [300, 310, 320, 330, 340],
            'po_ttm' => [40, 41, 42, 43, 44], 'sh' => array_fill(0, 5, 1e9), 'per' => [10, 10, 10, 10, 10], 'pbv' => [1, 1, 1, 1, 1], 'kas_ytd' => ['cfo' => [1, 2, 3, 4, 5], 'capex' => [1, 1, 1, 1, 1]]],
            'RISKDATA' => ['dates' => ['2026-12-28', '2026-12-29']]];
    }

    public function test_yang_wajar_tidak_dicatat_dan_yang_janggal_disebut_kartu_serta_nilainya(): void
    {
        $periksa = fn (array $ganti, ?string $db = '2026-09', string $sektor = 'Energy') => PeriksaDataTerminalCommand::emiten($this->sehat($ganti), ['c' => 'X', 's' => $sektor, 'px' => 100], $db, '2026-12-29');
        $this->assertSame([], $periksa([]));

        // BUMI sebelum dibetulkan: EPS dolar per 1.000 saham dikali kurs.
        $h = $periksa(['eps' => [18, 19, 20, 21, 6970.28], 'per' => [10, 10, 10, 10, 0.03]]);
        $this->assertSame(['satuan', 'eps', 'rasio'], array_keys($h));
        $this->assertStringContainsString('EPS 3Q26 21,00 ke 6.970 (332x)', $h['satuan']);
        $this->assertSame('tampil 6.970, dari laba 44,00', $h['eps']);
        $this->assertSame('P/E 0,03', $h['rasio']);

        $this->assertSame('aset 3Q26 5.300 ke 0,31 (17.097x)', $periksa(['as' => [5000, 5100, 5200, 5300, 0.31]])['satuan']);
        $this->assertSame(['celah' => '1Q26'], $periksa(['rev' => [900, 950, null, 1000, 1010]]));
        $this->assertSame(['ttm' => '3Q26'], $periksa(['po_ttm' => [40, 41, 42, 43, null]]));
        // HOKI: laporan 4Q25 tidak ada, jadi TTM 3Q26 tidak bisa dihitung. Beda dari angka yang hilang saat dihitung.
        $h = $periksa(['periods' => ['2025-06-30', '2025-09-30', '2026-03-31', '2026-06-30', '2026-09-30'], 'po_ttm' => [40, 41, 42, 43, null]]);
        $this->assertSame(['celah' => '4Q25 (laporannya belum ada)', 'ttm' => '3Q26 (4Q25 tidak ada)'], $h);
        $this->assertSame(['celah' => '4Q25 (laporan 3Q25 belum ada)'], $periksa(['rev' => [900, null, 980, 1000, 1010], 'labels' => ['25 Q3', '25 Q4', '26 Q1', '26 Q2', '26 Q3'], 'kosong' => [['25 Q4', 'laporan 3Q25 belum ada']]]));

        // Pendapatan yang memang nyaris nol dipisah, salah satuan tetap tercatat (RALS 1Q24 dan FUTR 4Q25 sebelum dibetulkan).
        $this->assertSame(['nyaris_nol'], array_keys($periksa(['rev' => [900, 950, 980, 1000, 0.8]])));
        $this->assertSame(['satuan'], array_keys($periksa(['rev' => [900, 950, 980, 873867, 1010]])));
        $this->assertSame(['satuan'], array_keys($periksa(['rev' => [900, 98210623280, 980, 1000, 1010]])));
        // EPS yang mendekati nol karena labanya memang nyaris nol
        $this->assertSame(['nyaris_nol'], array_keys($periksa(['eps' => [40, 41, 42, 0.2, 44], 'po_ttm' => [40, 41, 42, 0.2, 44]])));
        $this->assertSame(['satuan'], array_keys($periksa(['eps' => [40, 41, 42, 0.2, 44]])));
        $this->assertSame(['kartu' => 'sampai 2026-09, ringkasan sampai 2026-12'], $periksa([], '2026-12'));
        $tanpaCapex = ['kas_ytd' => ['cfo' => [1, 2, 3, 4, 5], 'capex' => [1, 1, 1, 1, null]]];
        $this->assertSame(['capex' => '3Q26'], $periksa($tanpaCapex));
        $this->assertSame([], $periksa($tanpaCapex, '2026-09', 'Financials'));
        $ind = ['ind' => ['Alternative Energy' => ['n' => 'Alternative Energy', 'pe' => [14.71, 133]]]];
        $this->assertSame([1, 0], [count(PeriksaDataTerminalCommand::subSektor($ind, ['Alternative Energy' => 9])), count(PeriksaDataTerminalCommand::subSektor($ind, ['Alternative Energy' => 1]))]);
        $this->assertSame(['kartu' => 'kosong, ringkasan sampai 2026-09'], PeriksaDataTerminalCommand::emiten([], ['c' => 'X'], '2026-09', null));
    }

    public function test_dicatat_sekali_per_data_baru_dan_menggantikan_yang_lama(): void
    {
        $folder = sys_get_temp_dir() . '/periksa-' . bin2hex(random_bytes(6));
        File::ensureDirectoryExists("{$folder}/storage/app/terminal/terminal-data");
        File::ensureDirectoryExists("{$folder}/proc");
        $this->app->useStoragePath("{$folder}/storage");
        config(['services.laporan_keuangan.folder_proc' => "{$folder}/proc"]);
        if (!Schema::hasTable('api_sync_logs')) {
            Schema::create('api_sync_logs', function ($t) {
                $t->id();
                foreach (['provider', 'endpoint', 'status'] as $k) {
                    $t->string($k);
                }
                $t->integer('credits_used')->default(0);
                $t->timestamp('started_at')->nullable();
                $t->timestamp('completed_at')->nullable();
                $t->text('error_message')->nullable();
                $t->timestamps();
            });
        }
        if (!Schema::hasTable('emiten_financials')) {
            Schema::create('emiten_financials', function ($t) {
                foreach (['kode', 'period_type', 'quarter'] as $k) {
                    $t->string($k);
                }
                $t->integer('year');
                $t->double('total_assets')->nullable();
            });
        }
        DB::table('api_sync_logs')->insert(['provider' => 'lain', 'endpoint' => 'x', 'status' => 'ok']);
        File::put("{$folder}/storage/app/terminal/fundamental-sekali.json", json_encode(['versi' => BangunFundamentalSekaliCommand::VERSI, 'selesai' => 'ya', 'coba' => 0, 'sudah' => 2]));
        File::put("{$folder}/storage/app/terminal/terminal-data/BUMI.json", json_encode($this->sehat(['per' => [10, 10, 10, 10, 0.03]])));
        $inti = "{$folder}/storage/app/terminal/avenir-terminal-data.js";
        File::put($inti, 'window.__TERMINAL_DB = ' . json_encode(['iss' => [['c' => 'BUMI', 's' => 'Energy', 'px' => 220]], 'DATES' => ['2026-12-29'],
            'INDDATA' => ['ind' => ['Coal Production' => ['n' => 'Coal Production', 'pe' => [11.2, 1.41]], 'COAL PRODUCTION' => ['n' => 'Coal Production', 'pe' => [11.2, 1.41]], 'Banks' => ['n' => 'Banks', 'pe' => [10, 11]]]]]) . ";\n");

        $this->assertTrue(PeriksaDataTerminalCommand::perlu());
        $this->assertSame(0, Artisan::call('terminal:periksa-data'), Artisan::output());
        $this->assertFalse(PeriksaDataTerminalCommand::perlu());
        $catatan = fn () => DB::table('api_sync_logs')->where('provider', PeriksaDataTerminalCommand::PROVIDER)->get()->keyBy('endpoint');
        $this->assertStringEndsWith('. Coal Production 11,20 ke 1,41', $catatan()['subsektor']->error_message);
        $this->assertSame(['1', '1', '0'], [$catatan()['subsektor']->status, $catatan()['rasio']->status, $catatan()['satuan']->status]);

        File::put("{$folder}/storage/app/terminal/terminal-data/BUMI.json", json_encode($this->sehat()));
        touch($inti, time() + 60);
        $this->assertTrue(PeriksaDataTerminalCommand::perlu());
        Artisan::call('terminal:periksa-data');
        $this->assertSame([10, '0'], [$catatan()->count(), $catatan()['rasio']->status]);
        $this->assertSame(1, DB::table('api_sync_logs')->where('provider', 'lain')->count());
        File::deleteDirectory($folder);
    }
}

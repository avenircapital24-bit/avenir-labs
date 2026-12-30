<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\DeskBriefController as AdminDeskBriefController;
use App\Http\Controllers\DeskBriefController;
use App\Models\MarketSnapshot;
use App\Services\MarketIntelligence\BreadthService;
use App\Services\MarketIntelligence\ConfluenceService;
use App\Services\MarketIntelligence\DeltaEngine;
use App\Services\MarketIntelligence\PythonBridge;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Regresi bug IT-20261224-004: penutupan IHSG Desk Brief terisi rata-rata sektor saat sumber
 * resmi indeks tidak ada. Data sintetis: sesi terakhir 23 Des 2026, brief untuk 28 Des 2026.
 */
class IhsgTanpaPerkiraanSektorTest extends TestCase
{
    use RefreshDatabase;

    private const LAMA = '2026-12-23';

    private const BARU = '2026-12-28';

    private ?string $pathAsli = null;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Http::fake();
    }

    protected function tearDown(): void
    {
        if ($this->pathAsli !== null) {
            putenv('PATH='.$this->pathAsli);
            $_SERVER['PATH'] = $_ENV['PATH'] = $this->pathAsli;
        }
        parent::tearDown();
    }

    public function test_ringkasan_tanpa_file_indeks_tidak_menulis_perkiraan_sektor(): void
    {
        $this->ihsg(self::LAMA, 5189.21, 'pdf_upload');
        $this->sektorNaik();

        $this->breadth()->calculateAndStore(self::BARU, '/tidak/ada.xlsx');

        $this->assertNull($this->barisIhsg(self::BARU));
    }

    public function test_ringkasan_tanpa_file_indeks_tidak_mengubah_baris_resmi_dan_sumbernya(): void
    {
        $this->ihsg(self::LAMA, 5189.21, 'pdf_upload');
        $this->ihsg(self::BARU, 5205.10, 'pdf_upload');
        $this->sektorNaik();

        $this->breadth()->calculateAndStore(self::BARU, '/tidak/ada.xlsx');

        $baris = $this->barisIhsg(self::BARU);
        $this->assertEquals(5205.10, (float) $baris->value);
        $this->assertSame('pdf_upload', $baris->source);
    }

    /** Kejadian 30 Des 2026: return sektor hari itu baru dihitung sesudah langkah ini, jadi rata-ratanya 0 dan penutupan kemarin tersalin. */
    public function test_unggahan_pertama_sebelum_return_sektor_dihitung_tidak_menyalin_penutupan_kemarin(): void
    {
        $this->ihsg(self::LAMA, 5120.603, 'pdf_upload');

        $this->breadth()->calculateAndStore(self::BARU, '/tidak/ada.xlsx');

        $this->assertNull($this->barisIhsg(self::BARU));
    }

    public function test_pdf_menggantikan_salinan_yang_terlanjur_tertulis(): void
    {
        $this->ihsg(self::LAMA, 5120.603, 'pdf_upload');
        $this->salinan();

        $this->unggahPdf(['date' => self::BARU, 'ihsg_close' => 5151.49, 'ihsg_change_abs' => 30.89, 'ihsg_change_pct' => 0.60]);

        $baris = $this->barisIhsg(self::BARU);
        $this->assertSame([5151.49, 'pdf_upload'], [(float) $baris->value, $baris->source]);
        $this->assertSame([5120.603, 5151.49], array_map('floatval', $baris->sparkline_json));
        $this->assertSame(1, MarketSnapshot::where('symbol_or_metric', 'IHSG')->whereDate('date', self::BARU)->count());
    }

    public function test_salinan_yang_terlanjur_tertulis_tidak_dibaca_halaman_mana_pun(): void
    {
        $this->ihsg('2026-12-22', 5100.00, 'pdf_upload');
        $this->ihsg(self::LAMA, 5120.603, 'pdf_upload');
        $this->salinan();
        $this->briefTerbit();

        $props = $this->props();
        $kartu = $this->kartuIhsg($props);
        $this->assertSame(['5,120.60', self::LAMA, 'stale'], [$kartu['value'], $kartu['date'], $kartu['status']]);
        $this->assertSame(['2026-12-22', self::LAMA], array_column($props['ihsgHistory'], 'date'));

        $panggil = fn (string $kelas, string $metode, ...$isi) => (new \ReflectionMethod($kelas, $metode))->invoke((new \ReflectionClass($kelas))->newInstanceWithoutConstructor(), ...$isi);
        $this->assertSame(['2026-12-22', self::LAMA], array_keys($panggil(\App\Services\Makro\Internasional::class, 'ihsg')), 'Makro global');
        $this->assertSame(['2026-12-22', self::LAMA], array_keys($panggil(\App\Services\Makro\Domestik::class, 'bursa')['ihsg']), 'Makro domestik');
        $this->assertSame(['2026-12-22', self::LAMA], array_column($panggil(\App\Services\WatchlistV3\DatasetExporter::class, 'indeks')['ihsg'], 0), 'Avenir Picks');
        $pembanding = app(\App\Http\Controllers\Api\PembandingReturnController::class)(Request::create('/', 'GET', ['kode' => '']))->getData(true);
        $this->assertSame(['2026-12-22', self::LAMA], $pembanding['ihsg']['t'], 'Return kumulatif Terminal');
        $file = (new PythonBridge)->exportOhlcCsv(self::BARU);
        $csv = file_get_contents($file);
        @unlink($file);
        $this->assertStringNotContainsString(self::BARU, $csv, 'Skor Desk Brief');
    }

    public function test_file_indeks_resmi_tetap_menulis_penutupan_ihsg(): void
    {
        $this->ihsg(self::LAMA, 5189.21, 'pdf_upload');
        $this->sektorNaik();

        $buku = new \PhpOffice\PhpSpreadsheet\Spreadsheet;
        $buku->getActiveSheet()->fromArray([
            ['No', 'Index Code', 'Index Name', 'Highest', 'Previous', 'Lowest', 'Close', 'Change'],
            [1, 'COMPOSITE', 'IHSG', 5210.5, 5189.21, 5180.1, 5200.40, 11.19],
        ]);
        $file = tempnam(sys_get_temp_dir(), 'idx').'.xlsx';
        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($buku))->save($file);

        $this->breadth()->calculateAndStore(self::BARU, '/tidak/ada.xlsx', '', $file);
        @unlink($file);

        $baris = $this->barisIhsg(self::BARU);
        $this->assertEquals(5200.40, (float) $baris->value);
        $this->assertEqualsWithDelta(11.19, (float) $baris->change_abs, 0.001);
        $this->assertSame('ringkasan_saham', $baris->source);
    }

    public function test_kunjungan_halaman_menandai_ihsg_stale_dan_tidak_menulis_baris(): void
    {
        $this->ihsg(self::LAMA, 5189.21, 'pdf_upload');
        $this->sektorNaik();
        $this->briefTerbit();

        $props = $this->props();

        $this->assertNull($this->barisIhsg(self::BARU), 'Membuka halaman tidak boleh menulis IHSG');
        $kartu = $this->kartuIhsg($props);
        $this->assertSame('5,189.21', $kartu['value']);
        $this->assertSame(self::LAMA, $kartu['date']);
        $this->assertSame('stale', $kartu['status']);
        $this->assertFalse($kartu['isLive']);
        $this->assertSame('PDF harian BEI', $kartu['source']);
        $this->assertSame([self::LAMA], array_column($props['ihsgHistory'], 'date'), 'Tanggal grafik harus tanggal bursa');
    }

    public function test_perkiraan_lama_di_database_tidak_dibaca_kartu_dan_grafik(): void
    {
        $this->ihsg(self::LAMA, 5189.21, 'pdf_upload');
        $this->ihsg(self::BARU, 5267.05, 'calculated_auto');
        $this->briefTerbit();

        $props = $this->props();

        $this->assertSame('5,189.21', $this->kartuIhsg($props)['value']);
        $this->assertSame([5189.21], array_map(fn ($r) => (float) $r['value'], $props['ihsgHistory']));
    }

    public function test_ihsg_tidak_ada_sama_sekali_ditandai_missing(): void
    {
        $this->briefTerbit();

        $kartu = $this->kartuIhsg($this->props());

        $this->assertSame('missing', $kartu['status']);
        $this->assertSame('—', $kartu['value']);
    }

    public function test_penutupan_resmi_sesi_brief_tampil_ok(): void
    {
        $this->ihsg(self::LAMA, 5189.21, 'pdf_upload');
        $this->ihsg(self::BARU, 5205.10, 'ringkasan_saham');
        $this->briefTerbit();

        $kartu = $this->kartuIhsg($this->props());

        $this->assertSame(['5,205.10', 'ok', true], [$kartu['value'], $kartu['status'], $kartu['isLive']]);
    }

    public function test_pdf_tanpa_penutupan_ihsg_tidak_menyimpan_nol(): void
    {
        $this->ihsg(self::LAMA, 5189.21, 'pdf_upload');

        $this->unggahPdf(['date' => self::BARU, 'advancers' => 300, 'decliners' => 200]);

        $this->assertNull($this->barisIhsg(self::BARU));
        $this->assertDatabaseHas('market_snapshots', ['symbol_or_metric' => 'ADVANCERS', 'value' => 300]);
    }

    public function test_pdf_dengan_penutupan_ihsg_tetap_tersimpan(): void
    {
        $this->ihsg(self::LAMA, 5189.21, 'pdf_upload');

        $this->unggahPdf(['date' => self::BARU, 'ihsg_close' => 5205.10, 'ihsg_change_abs' => 15.89, 'ihsg_change_pct' => 0.31]);

        $baris = $this->barisIhsg(self::BARU);
        $this->assertEquals(5205.10, (float) $baris->value);
        $this->assertSame('pdf_upload', $baris->source);
    }

    public function test_sesi_tanpa_penutupan_tidak_masuk_skor_sebagai_nol(): void
    {
        $this->ihsg(self::LAMA, 5189.21, 'pdf_upload');
        $this->snapshot(self::BARU, 'FOREIGN_NET_TODAY', -120.5, 'foreign_flow_excel');

        $file = (new PythonBridge)->exportOhlcCsv(self::BARU);
        $csv = file_get_contents($file);
        @unlink($file);

        $this->assertStringContainsString(self::LAMA, $csv);
        $this->assertStringNotContainsString(self::BARU, $csv);
    }

    public function test_momentum_confluence_tanpa_benchmark_tidak_menganggap_ihsg_nol_persen(): void
    {
        // Fungsi ini sengaja tanpa pandas supaya bisa diuji di CI
        $this->assertSame(['abs_' => 8.5, 'rel' => null, 'sig' => 0], $this->momentum('8.5, None, 5000.0'));
        $this->assertSame(['abs_' => 8.5, 'rel' => null, 'sig' => 0], $this->momentum('8.5, 5100.0, None'));
        $this->assertSame(['abs_' => 8.5, 'rel' => 6.5, 'sig' => 1], $this->momentum('8.5, 5100.0, 5000.0'));
        $this->assertSame(-1, $this->momentum('-3.0, 5100.0, 5000.0')['sig']);
    }

    private function momentum(string $argumen): array
    {
        $proses = new \Symfony\Component\Process\Process(['python3', '-c',
            "import json; from confluence_momentum import hitung_momentum; print(json.dumps(hitung_momentum({$argumen})))",
        ], base_path('scripts/python/avenir_regime_engine_py'));
        $proses->mustRun();

        return json_decode($proses->getOutput(), true);
    }

    private function snapshot(string $tanggal, string $metrik, float $nilai, string $sumber, float $ubah = 0): void
    {
        DB::table('market_snapshots')->insert([
            'date' => $tanggal, 'symbol_or_metric' => $metrik, 'value' => $nilai, 'change_abs' => $ubah,
            'change_pct' => 0, 'sparkline_json' => json_encode([$nilai]), 'source' => $sumber,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function ihsg(string $tanggal, float $nilai, string $sumber): void
    {
        $this->snapshot($tanggal, 'IHSG', $nilai, $sumber, 11.5);
    }

    /** Baris seperti id 27490 di Live: penutupan sesi sebelumnya, perubahan 0, bersumber ringkasan saham. */
    private function salinan(): void
    {
        $this->snapshot(self::BARU, 'IHSG', 5120.60, 'ringkasan_saham');
    }

    private function barisIhsg(string $tanggal): ?MarketSnapshot
    {
        return MarketSnapshot::where('symbol_or_metric', 'IHSG')->whereDate('date', $tanggal)->first();
    }

    private function sektorNaik(): void
    {
        foreach (['Energy' => 1.0, 'Financials' => 2.0] as $sektor => $ret) {
            DB::table('sector_bias_daily')->insert(['date' => self::BARU, 'sector' => $sektor, 'return_1d' => $ret, 'bias' => 'neutral']);
        }
    }

    private function breadth(): BreadthService
    {
        $bridge = $this->createStub(PythonBridge::class);
        $bridge->method('getTempDir')->willReturn(sys_get_temp_dir());
        $bridge->method('run')->willReturn([]);

        return new BreadthService($bridge);
    }

    private function briefTerbit(): void
    {
        DB::table('desk_briefs')->insert([
            'date' => self::BARU, 'session_type' => 'EOD', 'status' => 'published', 'title' => 'Uji',
            'published_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function props(): array
    {
        $request = Request::create('/desk-brief');
        $request->headers->set('X-Inertia', 'true');

        return app(DeskBriefController::class)->index($request, app(DeltaEngine::class))
            ->toResponse($request)->getData(true)['props'];
    }

    private function kartuIhsg(array $props): array
    {
        return collect($props['snapshots'])->firstWhere('symbol', 'IHSG') ?? [];
    }

    /** Jalankan uploadPdf dengan parser PDF diganti skrip pengganti yang mengeluarkan $hasil. */
    private function unggahPdf(array $hasil): void
    {
        Storage::fake('local');
        $bin = sys_get_temp_dir().'/ihsg-uji-'.uniqid();
        mkdir($bin);
        file_put_contents($bin.'/python3', "#!/bin/sh\ncat <<'JSON'\n".json_encode($hasil)."\nJSON\n");
        chmod($bin.'/python3', 0755);
        $this->pathAsli = getenv('PATH');
        putenv('PATH='.$bin.':'.$this->pathAsli);
        $_SERVER['PATH'] = $_ENV['PATH'] = $bin.':'.$this->pathAsli;
        Artisan::partialMock()->shouldReceive('call')->andReturn(0);
        $this->mock(ConfluenceService::class)->shouldReceive('calculateAndStore')->andReturn([]);

        $request = Request::create('/admin/desk-brief/upload-pdf', 'POST', [], [], [
            'pdf_file' => UploadedFile::fake()->create('statistik.pdf', 10, 'application/pdf'),
        ]);
        $request->setLaravelSession(app('session.store'));
        app(AdminDeskBriefController::class)->uploadPdf($request);

        unlink($bin.'/python3');
        rmdir($bin);
        $this->assertNull(session('errors'), (string) session('errors')?->first());
    }
}

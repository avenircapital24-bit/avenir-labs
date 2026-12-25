<?php

namespace Tests\Feature\Admin\Cms;

use App\Jobs\ProcessFinancialRatioUploadJob;
use App\Services\SectorsApiService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class MenuRasioTest extends CmsTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Queue::fake();
        config(['services.sectors.key' => null]);
        DB::table('master_stocks')->insert([['code' => 'BBRI', 'name' => 'PT BBRI', 'sector' => 'Financials'], ['code' => 'TLKM', 'name' => null, 'sector' => null]]);
    }

    private function file(array $o = []): int
    {
        Storage::disk('local')->put('financial-ratios-uploads/a.xlsx', 'x');

        return DB::table('financial_ratio_uploads')->insertGetId($o + ['user_id' => $this->admin->id, 'filename' => 'FinancialStatement-2026-II-BBRI.xlsx', 'file_path' => 'financial-ratios-uploads/a.xlsx', 'upload_type' => 'idx_xbrl', 'status' => 'failed', 'total_records' => 0, 'log_message' => 'Rusak', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function unggah(array $isi, ?string $kunci = null)
    {
        return $this->actingAs($this->tim)->post('/admin/cms/tindakan/rasio.upload', $isi + ['jenis' => 'auto', 'kunci' => $kunci ?? Str::random(20)], ['Accept' => 'application/json']);
    }

    public function test_izinnya_sama_dengan_halaman_lama(): void
    {
        $this->getJson('/admin/cms/menu/rasio')->assertUnauthorized();
        $this->actingAs($this->akun('Member', 'subscriber'))->getJson('/admin/cms/menu/rasio')->assertForbidden();
        $this->lakukan('rasio.retryall', [], $this->akun('Member', 'subscriber'))->assertForbidden();
        $this->actingAs($this->tim)->getJson('/admin/cms/menu/rasio')->assertOk();
        $this->actingAs($this->admin)->get('/admin/financial-ratios')->assertRedirect(route('admin.dashboard').'#kelola-rasio');
        $this->get('/admin/financial-ratios?lama=1')->assertOk();
        $this->get('/admin/financial-ratios/export-missing')->assertOk();
    }

    public function test_tabel_kosong_dan_baris_aneh(): void
    {
        $this->actingAs($this->admin)->getJson('/admin/cms/menu/rasio')->assertOk()->assertJson(['rows' => [], 'laporan' => 0, 'belum' => 2, 'jumlah' => ['semua' => 0]]);
        $this->artisan('cache:clear');
        $this->file(['user_id' => null, 'log_message' => null, 'upload_type' => 'entah', 'created_at' => null, 'updated_at' => null]);
        DB::table('emiten_financials')->insert([
            ['kode' => 'BBRI', 'period_type' => 'Annual', 'period' => 'FY', 'year' => 2022, 'quarter' => null], ['kode' => 'BBRI', 'period_type' => 'Quarterly', 'period' => 'Q1', 'year' => 2022, 'quarter' => 'Q1'],
            ['kode' => 'BBRI', 'period_type' => 'Quarterly', 'period' => '2026-06-30', 'year' => 2026, 'quarter' => null], ['kode' => 'BBRI', 'period_type' => 'Quarterly', 'period' => 'Q3', 'year' => 2026, 'quarter' => '3'], ['kode' => 'XXXX', 'period_type' => 'x', 'period' => '?', 'year' => 1999, 'quarter' => null],
        ]);
        $r = $this->getJson('/admin/cms/menu/rasio')->assertOk()->assertJson(['jml' => 18, 'laporan' => 5, 'belum' => 1]);
        $this->assertSame(['1Q22', '2Q26'], [$r->json('periode.0'), $r->json('periode.17')]);
        $this->assertSame('100100000000000001', collect($r->json('emiten'))->firstWhere('kode', 'BBRI')['ada']);
        $this->assertSame('000000000000000000', collect($r->json('emiten'))->firstWhere('kode', 'TLKM')['ada']);
        $this->getJson('/admin/cms/menu/rasio?q=BBRI')->assertOk()->assertJsonCount(1, 'rows');
        $this->getJson('/admin/cms/menu/rasio?sebelum=2030-01-01')->assertOk();
    }

    public function test_unggah_beberapa_file_sekali_jalan(): void
    {
        $f = fn ($n) => UploadedFile::fake()->create($n, 10);
        $this->unggah([])->assertStatus(409);
        $this->unggah(['files' => $f('a.pdf')])->assertStatus(422);
        $this->unggah(['files' => $f('a.xlsx'), 'jenis' => 'ngawur'])->assertStatus(422);
        $satu = $this->unggah(['files' => [$f('a.xlsx'), $f('b.csv')]], 'kunci-rasio')->assertOk()->assertJson(['urung' => false, 'pesan' => '2 file masih diproses']);
        $this->unggah(['files' => [$f('a.xlsx'), $f('b.csv')]], 'kunci-rasio')->assertOk()->assertJson(['ref' => $satu->json('ref')]);
        Queue::assertPushed(ProcessFinancialRatioUploadJob::class, 2);
        $this->assertDatabaseHas('financial_ratio_uploads', ['filename' => 'b.csv', 'user_id' => $this->tim->id, 'status' => 'processing']);
    }

    public function test_proses_ulang(): void
    {
        $gagal = $this->file();
        $hilang = $this->file(['filename' => 'b.xlsx', 'file_path' => 'nggak-ada.xlsx']);
        $beres = $this->file(['filename' => 'c.xlsx', 'status' => 'completed', 'total_records' => 1]);
        $this->lakukan('rasio.retry', ['id' => $beres])->assertStatus(409);
        $this->lakukan('rasio.retry', ['id' => $hilang])->assertStatus(409);
        $this->lakukan('rasio.retry', ['id' => 999])->assertStatus(409);
        $this->lakukan('rasio.retry', ['id' => $gagal], $this->tim)->assertOk()->assertJson(['pesan' => '1 file masih diproses']);
        DB::table('financial_ratio_uploads')->where('id', $gagal)->update(['status' => 'failed']);
        $this->lakukan('rasio.retryall')->assertOk()->assertJson(['gagal' => 1, 'pesan' => '1 file masih diproses, 1 file gagal: Rusak']);
        Queue::assertPushed(ProcessFinancialRatioUploadJob::class, 2);
        DB::table('financial_ratio_uploads')->update(['status' => 'completed']);
        $this->lakukan('rasio.retryall')->assertStatus(409);
    }

    public function test_sync_sectors_butuh_kunci_dan_cuma_jalan_sekali(): void
    {
        $this->lakukan('sectors.sync', ['kode' => 'BBRI'])->assertStatus(409);
        $this->lakukan('sectors.batch')->assertStatus(409);
        config(['services.sectors.key' => 'KUNCI-UJI']);
        $this->assertStringNotContainsString('KUNCI-UJI', $this->getJson('/admin/cms/menu/rasio')->assertOk()->getContent());
        $this->mock(SectorsApiService::class, fn ($m) => $m->shouldReceive('syncCompanyFinancials')->twice()->with('BBRI')->andReturn(3, 0));
        $this->lakukan('sectors.sync', ['kode' => 'ZZZZ'])->assertStatus(422);
        $this->lakukan('sectors.sync', ['kode' => 'BBRI'], $this->tim, 'kunci-sync')->assertOk()->assertJson(['urung' => false]);
        $this->lakukan('sectors.sync', ['kode' => 'BBRI'], $this->tim, 'kunci-sync')->assertOk();
        $this->lakukan('sectors.sync', ['kode' => 'BBRI'])->assertStatus(409);

        Artisan::shouldReceive('call')->once()->with('sectors:sync-financials', ['--only-missing' => true, '--limit' => 50])->andReturnUsing(fn () => DB::table('emiten_financials')->insert(['kode' => 'TLKM', 'period_type' => 'Annual', 'period' => 'FY', 'year' => 2025]) ? 0 : 1);
        Artisan::shouldReceive('output')->andReturn('');
        $this->lakukan('sectors.batch')->assertOk()->assertJson(['pesan' => '1 emiten sekarang punya laporan keuangan']);
    }
}

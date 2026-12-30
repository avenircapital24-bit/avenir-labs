<?php

namespace Tests\Feature\Admin\Cms;

use App\Jobs\ProcessOwnershipCsvJob;
use App\Models\User;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Maatwebsite\Excel\Facades\Excel;

class MenuEodTest extends CmsTestCase
{
    /** Perintah server yang seharusnya berjalan di belakang. Di tes cuma dicatat. */
    public static array $perintah = [];

    protected function setUp(): void
    {
        parent::setUp();
        if (! function_exists('App\Http\Controllers\Admin\exec')) {
            eval('namespace App\Http\Controllers\Admin; function exec(string $c) { \Tests\Feature\Admin\Cms\MenuEodTest::$perintah[] = $c; }');
        }
        self::$perintah = [];
        Storage::fake('local');
        config(['filesystems.default' => 'local', 'services.invezgo.api_key' => 'KUNCI-UJI', 'services.telegram.bot_token' => '', 'services.telegram.chat_id' => '']);
        foreach (['BBRI', 'TLKM'] as $k) {
            DB::table('master_stocks')->insert(['code' => $k, 'name' => "PT $k", 'sector' => 'Financials']);
        }
    }

    private function file(array $o = []): int
    {
        Storage::disk('local')->put('eod-uploads/a.xlsx', 'x');

        return DB::table('eod_uploads')->insertGetId($o + ['user_id' => $this->admin->id, 'filename' => 'Ringkasan Saham-20261222.xlsx', 'file_path' => 'eod-uploads/a.xlsx', 'trading_date' => '2026-12-22', 'status' => 'completed', 'processed_rows' => 900, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function broker(string $kode, string $tgl, string $broker = 'KZ'): void
    {
        DB::table('broker_summaries')->insert(['kode' => $kode, 'date' => $tgl, 'broker_code' => $broker, 'market' => 'RG', 'buy_value' => 1e9, 'buy_lot' => 100, 'sell_value' => 5e8, 'sell_lot' => 50, 'created_at' => now()->subDay(), 'updated_at' => now()->subDay()]);
    }

    private function kirim(string $nama, array $isi, ?User $oleh = null, ?string $kunci = null): TestResponse
    {
        return $this->actingAs($oleh ?? $this->admin)->post('/admin/cms/tindakan/'.$nama, $isi + ['kunci' => $kunci ?? Str::random(20)], ['Accept' => 'application/json']);
    }

    private function excel(string $nama): UploadedFile
    {
        return UploadedFile::fake()->create($nama, 20, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    }

    /** Perintah yang membangun ulang Terminal dan Watchlist berat dan menulis file, jadi cuma dicatat */
    private function tanpaPerintah(?array &$jalan): void
    {
        Artisan::shouldReceive('call')->andReturnUsing(function ($c, $a = []) use (&$jalan) {
            $jalan[] = trim($c.' '.implode(' ', $a));

            return 0;
        });
    }

    public function test_izinnya_sama_dengan_halaman_lama(): void
    {
        $this->getJson('/admin/cms/menu/eod')->assertUnauthorized();
        $this->actingAs($this->akun('Member', 'subscriber'))->getJson('/admin/cms/menu/eod')->assertForbidden();
        $this->lakukan('eod.delete', ['ids' => [1]], $this->akun('Member', 'subscriber'))->assertForbidden();
        $this->actingAs($this->tim)->getJson('/admin/cms/menu/eod')->assertOk();
        $this->actingAs($this->admin)->get('/admin/eod-uploads')->assertRedirect(route('admin.dashboard').'#kelola-eod');
        $this->get('/admin/eod-uploads?lama=1')->assertOk();
    }

    public function test_tabel_kosong_dan_baris_aneh_tetap_terbaca_tanpa_kunci(): void
    {
        DB::table('master_stocks')->delete();
        $this->actingAs($this->admin)->getJson('/admin/cms/menu/eod')->assertOk()->assertJson(['rows' => [], 'emiten' => [], 'harga' => null, 'jumlah' => ['semua' => 0, 'gagal' => 0]]);

        $this->artisan('cache:clear');
        DB::table('master_stocks')->insert([['code' => 'BBRI', 'name' => null, 'sector' => null], ['code' => 'ANEH', 'name' => 'Aneh', 'sector' => 'X']]);
        DB::table('eod_uploads')->insert(['filename' => 'x', 'status' => 'pending']);
        $this->file(['user_id' => null, 'trading_date' => null, 'status' => 'failed', 'processed_rows' => 0, 'error_message' => 'Rusak (Connection: mysql, Host: 10.0.0.1, SQL: insert into rahasia)']);
        DB::table('emiten_financials')->insert([['kode' => 'BBRI', 'period_type' => 'Annual', 'period' => 'FY', 'year' => 2025, 'quarter' => null], ['kode' => 'BBRI', 'period_type' => 'Quarterly', 'period' => '2026-03-31', 'year' => 2026, 'quarter' => null], ['kode' => 'ANEH', 'period_type' => 'x', 'period' => 'entah', 'year' => 2026, 'quarter' => 'z']]);
        DB::table('broker_summaries')->insert(['kode' => 'HILANG', 'date' => '2026-12-22', 'broker_code' => 'KZ', 'market' => '']);
        DB::table('api_sync_logs')->insert(['provider' => 'invezgo', 'endpoint' => '/analysis/summary/stock/BBRI', 'status' => 'success', 'credits_used' => 7, 'created_at' => now()]);
        $r = $this->getJson('/admin/cms/menu/eod')->assertOk()->assertJson(['invezgo' => ['kunci' => true, 'pakai' => 7, 'sisa' => 29993], 'pasar' => ['RG' => 1]]);
        $this->assertSame(['RG' => 1], $this->getJson('/admin/cms/menu/eod')->json('pasar'), 'bacaan kedua dari cache tetap sama');
        $this->assertStringNotContainsString('KUNCI-UJI', $r->getContent());
        $this->assertStringNotContainsString('10.0.0.1', $r->getContent());
        $e = collect($r->json('emiten'))->keyBy('kode');
        $this->assertSame([1, 1, '1Q26', 0], [$e['BBRI']['fy'], $e['BBRI']['q'], $e['BBRI']['per'], $e['BBRI']['eod']]);
        $this->getJson('/admin/cms/menu/eod?q=20261222')->assertOk()->assertJsonCount(1, 'rows');
        $this->getJson('/admin/cms/menu/eod?emiten=BBRI')->assertOk()->assertJson(['kode' => 'BBRI', 'harga' => ['n' => 0], 'tahunan' => [['per' => 'FY25']], 'kuartalan' => [['per' => '1Q26']]]);
        $this->getJson('/admin/cms/menu/eod?emiten=ZZZZ')->assertNotFound();
        $this->getJson('/admin/cms/menu/eod?broker=ZZZZ')->assertNotFound();
        $this->getJson('/admin/cms/menu/eod?broker=BBRI&tanggal=x')->assertNotFound();
    }

    public function test_unggah_stock_summary(): void
    {
        Excel::fake();
        $this->kirim('eod.upload', ['files' => $this->excel('tanpa.xlsx')])->assertStatus(409);
        $this->kirim('eod.upload', ['files' => [$this->excel('a-20261222.xlsx'), $this->excel('b-20261399.xlsx')]])->assertStatus(409);
        $this->kirim('eod.upload', ['files' => UploadedFile::fake()->create('a-20261222.pdf', 5, 'application/pdf')])->assertStatus(422);
        $this->kirim('eod.upload', [])->assertStatus(422);
        $this->assertDatabaseCount('eod_uploads', 0);

        $satu = $this->kirim('eod.upload', ['files' => [$this->excel('a-20261222.xlsx'), $this->excel('b-20261221.xlsx')]], $this->tim, 'kunci-unggah')->assertOk()->assertJson(['urung' => false, 'gagal' => 0, 'pesan' => '2 file masih diproses']);
        $this->assertDatabaseHas('eod_uploads', ['filename' => 'a-20261222.xlsx', 'user_id' => $this->tim->id, 'status' => 'processing']);
        $this->kirim('eod.upload', ['files' => $this->excel('a-20261222.xlsx')], $this->tim, 'kunci-unggah')->assertOk()->assertJson(['ref' => $satu->json('ref')]);
        $this->assertDatabaseCount('eod_uploads', 2);
    }

    public function test_file_yang_gagal_di_tengah_jalan_dilaporkan_apa_adanya(): void
    {
        Excel::shouldReceive('import')->twice()->andReturnUsing(function ($i) {
            $i->upload->update(['status' => 'failed', 'error_message' => 'Isinya rusak (Connection: mysql)']);
            throw new \RuntimeException('Isinya rusak');
        });
        $this->kirim('eod.upload', ['files' => [$this->excel('a-20261222.xlsx'), $this->excel('b-20261221.xlsx')]])->assertOk()->assertJson(['gagal' => 2, 'pesan' => '2 file gagal: Isinya rusak']);
        $this->assertDatabaseCount('eod_uploads', 2);
    }

    public function test_proses_ulang_ubah_dan_hapus(): void
    {
        $id = $this->file();
        $orang = $this->file(['filename' => 'lain-20261221.xlsx', 'file_path' => null]);
        $this->bolakBalik('eod.update', ['id' => $id, 'tanggal' => '2026-12-18', 'status' => 'failed'], 'eod_uploads', ['id' => $id], ['status' => 'failed']);
        $this->lakukan('eod.update', ['id' => $id, 'tanggal' => '2026-12-18', 'status' => 'ngawur'])->assertStatus(422);
        foreach (['eod.update' => ['id' => $id, 'tanggal' => '2026-12-18', 'status' => 'failed'], 'eod.reprocess' => ['id' => $id], 'eod.delete' => ['ids' => [$id]]] as $nama => $isi) {
            $this->lakukan($nama, $isi, $this->tim)->assertForbidden();
        }
        Excel::fake();
        $this->lakukan('eod.reprocess', ['id' => $id])->assertOk()->assertJson(['pesan' => '1 file masih diproses']);
        $this->assertDatabaseHas('eod_uploads', ['id' => $id, 'status' => 'processing', 'processed_rows' => 0]);
        $this->lakukan('eod.reprocess', ['id' => $orang])->assertStatus(409);
        $this->lakukan('eod.reprocess', ['id' => 999])->assertStatus(409);

        $satu = $this->lakukan('eod.delete', ['ids' => [$id, $orang]], null, 'kunci-hapus')->assertOk()->assertJson(['urung' => false]);
        $this->lakukan('eod.delete', ['ids' => [$id, $orang]], null, 'kunci-hapus')->assertOk()->assertJson(['ref' => $satu->json('ref')]);
        $this->lakukan('eod.delete', ['ids' => [$id]])->assertStatus(409);
        $this->assertDatabaseCount('eod_uploads', 0);
        Storage::disk('local')->assertMissing('eod-uploads/a.xlsx');
    }

    public function test_perkiraan_token_dan_ambil_broker_satu_emiten(): void
    {
        $this->broker('BBRI', '2026-12-21');
        $url = '/admin/cms/menu/eod?perkiraan=1&kode=BBRI&dari=2026-12-21&sampai=2026-12-23&pasar=RG';
        $this->actingAs($this->admin)->getJson($url)->assertOk()->assertJson(['target' => 3, 'kosong' => 2, 'token' => 2, 'sisa' => 29999]);
        $this->getJson($url.'&ulang=1')->assertOk()->assertJson(['token' => 3]);
        $this->getJson('/admin/cms/menu/eod?perkiraan=1&dari=2026-12-23&sampai=2026-12-21&pasar=RG')->assertStatus(422)->assertJson(['pesan' => 'Tanggal mulai harus sebelum tanggal akhir.']);

        Http::swap(new Factory);
        Http::fake(['*' => Http::response([['code' => 'BK', 'buy_volume' => 1000, 'buy_value' => 5e6]])]);
        $isi = ['kode' => 'BBRI', 'dari' => '2026-12-21', 'sampai' => '2026-12-23', 'pasar' => 'RG', 'ulang' => false];
        $r = $this->lakukan('broker.sync', $isi, null, 'kunci-broker')->assertOk();
        $this->assertStringStartsWith('2 baris broker BBRI masuk buat 2 hari bursa, memakai 2 token', $r->json('pesan'));
        $this->lakukan('broker.sync', $isi, null, 'kunci-broker')->assertOk();
        Http::assertSentCount(2);
        $this->lakukan('broker.sync', $isi)->assertStatus(409);
        $this->assertDatabaseCount('broker_summaries', 3);
        $this->getJson('/admin/cms/menu/eod?broker=BBRI')->assertOk()->assertJson(['hari' => 3, 'baris' => 3]);
        $this->getJson('/admin/cms/menu/eod?broker=BBRI&tanggal=2026-12-22')->assertOk()->assertJson(['beli' => [['code' => 'BK']], 'jual' => []]);

        Http::swap(new Factory);
        Http::fake(['*' => Http::response(['message' => 'x'], 401)]);
        $this->lakukan('broker.sync', ['ulang' => true] + $isi)->assertOk()->assertJson(['gagal' => 1, 'pesan' => 'Invezgo menolak atau nggak menjawab. Cek kunci atau kuotanya. Nggak ada baris yang masuk, data lama di rentang itu tetap ada']);
        $this->assertDatabaseCount('broker_summaries', 3);
        config(['filesystems.default' => 'local', 'services.invezgo.api_key' => '']);
        $this->lakukan('broker.sync', $isi)->assertStatus(409);
    }

    public function test_ambil_broker_semua_emiten_berjalan_di_belakang(): void
    {
        $isi = ['kode' => '', 'dari' => '2026-12-21', 'sampai' => '2026-12-23', 'pasar' => 'NG', 'ulang' => true];
        $this->lakukan('broker.sync', ['dari' => '2026-12-21; ls'] + $isi)->assertStatus(422);
        $this->lakukan('broker.sync', ['kode' => 'BB$(ls)'] + $isi)->assertStatus(422);
        $this->assertSame([], self::$perintah);
        $this->lakukan('broker.sync', $isi, $this->tim, 'kunci-semua')->assertOk();
        $this->lakukan('broker.sync', $isi, $this->tim, 'kunci-semua')->assertOk();
        $this->assertCount(1, self::$perintah);
        $this->assertStringContainsString('--start=2026-12-21 --end=2026-12-23 --market=NG --fresh', self::$perintah[0]);
        Http::assertNothingSent();
    }

    public function test_hapus_dan_unggah_broker(): void
    {
        foreach (['2026-12-21', '2026-12-22'] as $t) {
            $this->broker('BBRI', $t);
        }
        $this->broker('TLKM', '2026-12-22');
        $this->tanpaPerintah($jalan);
        $this->lakukan('broker.delete', ['kode' => 'BBRI', 'tanggal' => 'kemarin'])->assertStatus(422);
        $this->lakukan('broker.delete', ['kode' => 'BBRI', 'tanggal' => '2026-12-21'])->assertOk()->assertJson(['urung' => false, 'pesan' => '1 baris broker BBRI dihapus']);
        $this->lakukan('broker.delete', ['kode' => 'BBRI', 'tanggal' => '2026-12-21'])->assertStatus(409);
        $this->lakukan('broker.delete', ['kode' => 'BBRI', 'tanggal' => 'all'])->assertOk();
        $this->assertDatabaseCount('broker_summaries', 1);
        $this->assertSame('terminal:build-data BBRI', $jalan[0]);

        $csv = UploadedFile::fake()->createWithContent('stockbit.csv', "Kode,Tanggal,BY,B_Val,B_Lot\nBBRI,2026-12-22,KZ,1.5B,43.8K\n");
        $this->kirim('broker.upload', ['file' => $csv, 'pasar' => 'RG', 'tanggal' => ''])->assertOk()->assertJson(['pesan' => '1 baris broker masuk dari file']);
        $this->assertDatabaseHas('broker_summaries', ['kode' => 'BBRI', 'broker_code' => 'KZ', 'buy_value' => 1500000000]);
        $this->kirim('broker.upload', ['file' => $csv, 'pasar' => 'XX'])->assertStatus(422);
        $this->kirim('broker.upload', ['pasar' => 'RG'])->assertStatus(422);
    }

    public function test_ksei_dan_proses_lanjutan(): void
    {
        Queue::fake();
        config(['queue.default' => 'database']);
        $this->kirim('eod.ksei', ['tanggal' => '2026-12-22'])->assertStatus(422);
        $this->kirim('eod.ksei', ['file' => UploadedFile::fake()->create('Balancepos20261222.txt', 5), 'tanggal' => '2026-12-22'], $this->tim)->assertOk()->assertJson(['pesan' => 'File KSEI diterima, sedang diproses di belakang']);
        $this->assertDatabaseHas('ownership_snapshots', ['snapshot_type' => 'Direct Upload KSEI', 'file_path' => null]);
        Queue::assertPushed(ProcessOwnershipCsvJob::class, 1);

        $this->tanpaPerintah($jalan);
        $this->lakukan('eod.terminal', [], null, 'kunci-terminal')->assertOk()->assertJson(['urung' => false]);
        $this->lakukan('eod.terminal', [], null, 'kunci-terminal')->assertOk();
        $this->lakukan('eod.watchlist')->assertOk();
        $this->assertSame(['terminal:build-data', 'watchlist:calculate', 'watchlist:calculate'], $jalan);
    }

    public function test_kegagalan_proses_lanjutan_sampai_ke_layar(): void
    {
        Artisan::shouldReceive('call')->andThrow(new \RuntimeException('Memori habis'));
        $this->lakukan('eod.watchlist')->assertStatus(409)->assertJson(['pesan' => 'Gagal memproses Watchlist: Memori habis']);
    }
}

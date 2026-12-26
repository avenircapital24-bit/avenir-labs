<?php

namespace Tests\Feature\Admin\Cms;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class MenuDeskBriefTest extends CmsTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Storage::fake('local');
    }

    private function brief(array $o = [], ?array $skor = []): int
    {
        $hari = $o['date'] ?? '2026-12-01';
        $stance = $skor === null ? null : DB::table('market_stance_daily')->insertGetId($skor + ['date' => $hari, 'score' => 50, 'label' => 'Defensive Neutral', 'momentum_score' => 50, 'breadth_score' => 50, 'foreign_score' => 50, 'sector_score' => 50, 'rupiah_score' => 50]);

        return DB::table('desk_briefs')->insertGetId($o + ['date' => $hari, 'session_type' => 'EOD', 'title' => 'Brief uji', 'market_stance_id' => $stance, 'market_read' => '<p>Baca</p>', 'so_what' => 'Regime score 50/100', 'what_to_do' => '<p>Aksi</p>', 'status' => 'draft', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function excel(array $sel): UploadedFile
    {
        $x = new Spreadsheet;
        foreach ($sel as $k => $v) {
            $x->getActiveSheet()->setCellValue($k, $v);
        }
        $p = tempnam(sys_get_temp_dir(), 'uji').'.xlsx';
        (new Xlsx($x))->save($p);

        return new UploadedFile($p, 'Data Makro.xlsx', null, null, true);
    }

    public function test_hanya_admin_dan_tim_internal(): void
    {
        $this->getJson('/admin/cms/menu/deskbrief')->assertUnauthorized();
        $this->actingAs($this->akun('Pembaca', 'subscriber'))->getJson('/admin/cms/menu/deskbrief')->assertForbidden();
        $this->lakukan('brief.publish', ['id' => 1], $this->akun('Pembaca dua', 'subscriber'))->assertForbidden();
        foreach ([$this->admin, $this->tim] as $u) {
            $this->actingAs($u)->getJson('/admin/cms/menu/deskbrief')->assertOk()->assertJson(['rows' => [], 'batas' => null, 'jumlah' => ['semua' => 0, 'terbit' => 0]]);
        }
        $this->lakukan('brief.publish', ['id' => $this->brief()], $this->tim)->assertOk();
    }

    public function test_data_tahan_baris_yang_kosong_dan_dikirim_bertahap(): void
    {
        $kosong = $this->brief(['date' => '2026-01-01', 'title' => null, 'market_read' => null, 'so_what' => null, 'what_to_do' => null], null);
        DB::table('desk_briefs')->where('id', $this->brief(['date' => '2026-01-02'], ['momentum_score' => null, 'breadth_score' => null]))->update(['published_at' => null, 'status' => 'published', 'created_at' => null]);
        DB::table('market_snapshots')->insert(['date' => '2026-01-02', 'symbol_or_metric' => 'MASTERLIST_PATH', 'source' => '/jalur/rahasia/master.xlsx', 'updated_at' => null]);
        DB::table('market_snapshots')->insert(['date' => '2026-01-02', 'symbol_or_metric' => 'LIQUIDITY_M2', 'source' => 'excel_macro_upload', 'updated_at' => now()]);

        $r = $this->actingAs($this->tim)->getJson('/admin/cms/menu/deskbrief')->assertOk();
        $this->assertStringNotContainsString('rahasia', $r->getContent());
        $this->assertSame(1, $r->json('sumber.makro.n'));
        $this->assertNull($r->json('rows.0.m'));
        $this->assertNull($r->json('rows.1.skor'));
        $this->getJson("/admin/cms/menu/deskbrief?id=$kosong")->assertOk()->assertJson(['isi' => ['market_read' => '', 'so_what' => '', 'what_to_do' => '']]);
        $this->getJson('/admin/cms/menu/deskbrief?id=9999')->assertNotFound();

        for ($i = 1; $i <= 65; $i++) {
            $this->brief(['date' => now()->subDays($i)->toDateString()], null);
        }
        $a = $this->getJson('/admin/cms/menu/deskbrief')->assertOk()->json();
        $b = $this->getJson('/admin/cms/menu/deskbrief?sebelum='.$a['batas'])->assertOk()->json();
        $this->assertCount(60, $a['rows']);
        $this->assertNull($b['batas']);
        $this->assertCount(67, array_unique([...array_column($a['rows'], 'id'), ...array_column($b['rows'], 'id')]));
        $this->assertCount(1, $this->getJson('/admin/cms/menu/deskbrief?q='.now()->subDays(3)->toDateString())->json('rows'));
        $this->getJson('/admin/cms/menu/deskbrief?sebelum=ngawur')->assertOk();
    }

    public function test_edit_menghitung_ulang_skor_dan_bisa_dibatalkan(): void
    {
        $id = $this->brief();
        $isi = ['id' => $id, 'title' => 'Judul baru', 'market_read' => '<p>Baru</p>', 'so_what' => 'Regime score 50/100 naik', 'what_to_do' => '', 'momentum_score' => 90, 'breadth_score' => 80, 'foreign_score' => 80, 'sector_score' => 70, 'rupiah_score' => 60, 'macro_stress' => 41.5, 'reversal_probability' => null];
        $awal = (array) DB::table('market_stance_daily')->first();
        $r = $this->lakukan('brief.update', $isi)->assertOk()->assertJson(['urung' => true, 'row' => ['judul' => 'Judul baru', 'skor' => 80, 'label' => 'Risk-On Accumulation', 'mk' => 41.5, 'rp' => null], 'isi' => ['so_what' => 'Regime score 80/100 naik', 'what_to_do' => '']]);
        $this->lakukan('brief.update.undo', ['ref' => $r->json('ref')])->assertOk();
        $this->assertDatabaseHas('desk_briefs', ['id' => $id, 'title' => 'Brief uji', 'so_what' => 'Regime score 50/100']);
        $this->assertEquals(array_diff_key($awal, ['updated_at' => 0]), array_diff_key((array) DB::table('market_stance_daily')->first(), ['updated_at' => 0]));

        $this->lakukan('brief.update', ['momentum_score' => 101] + $isi)->assertStatus(422);
        $this->lakukan('brief.update', ['title' => str_repeat('x', 256)] + $isi)->assertStatus(422);
        $this->lakukan('brief.update', ['id' => 9999] + $isi)->assertStatus(409);
        $tanpa = $this->brief(['date' => '2026-12-02'], null);
        $this->lakukan('brief.update', ['id' => $tanpa] + $isi)->assertOk()->assertJson(['row' => ['skor' => null, 'judul' => 'Judul baru']]);
    }

    public function test_terbit_bisa_dibatalkan_dan_tidak_dua_kali(): void
    {
        $id = $this->brief();
        $r = $this->lakukan('brief.publish', ['id' => $id], null, 'kunci-terbit')->assertOk();
        $this->assertDatabaseHas('desk_briefs', ['id' => $id, 'status' => 'published', 'analyst_id' => $this->admin->id]);
        $this->lakukan('brief.publish', ['id' => $id], null, 'kunci-terbit')->assertOk()->assertJson(['ref' => $r->json('ref')]);
        $this->lakukan('brief.publish', ['id' => $id])->assertStatus(409);
        $this->lakukan('brief.publish.undo', ['ref' => $r->json('ref')])->assertOk();
        $this->assertDatabaseHas('desk_briefs', ['id' => $id, 'status' => 'draft', 'published_at' => null, 'analyst_id' => null]);
    }

    public function test_hapus_ikut_menghapus_skor_harinya(): void
    {
        $id = $this->brief();
        $r = $this->lakukan('deskbrief.delete', ['ids' => [$id]], null, 'kunci-hapus')->assertOk()->assertJson(['urung' => false]);
        $this->assertDatabaseCount('desk_briefs', 0);
        $this->assertDatabaseCount('market_stance_daily', 0);
        $this->lakukan('deskbrief.delete', ['ids' => [$id]], null, 'kunci-hapus')->assertOk();
        $this->lakukan('deskbrief.delete', ['ids' => [$id]])->assertStatus(409);
        $this->lakukan('deskbrief.delete.undo', ['ref' => $r->json('ref')])->assertStatus(409);
    }

    public function test_unggah_makro_mengganti_yang_lama_dan_kunci_sama_tidak_diproses_ulang(): void
    {
        DB::table('market_snapshots')->insert(['date' => '2020-01-01', 'symbol_or_metric' => 'LIQUIDITY_M2', 'value' => 1, 'source' => 'excel_macro_upload']);
        $isi = fn () => ['file' => $this->excel(['A4' => '2026-10-01', 'B4' => 5.04, 'C4' => 2.8, 'D4' => 9600, 'E4' => 150])];
        $this->lakukan('brief.makro', $isi(), null, 'kunci-makro')->assertOk()->assertJson(['urung' => false, 'hasil' => 'Data Makro berhasil di-import (4 record diperbarui).']);
        $this->assertDatabaseMissing('market_snapshots', ['date' => '2020-01-01']);
        $this->assertSame(4, DB::table('market_snapshots')->count());
        DB::table('market_snapshots')->delete();
        $this->lakukan('brief.makro', $isi(), null, 'kunci-makro')->assertOk();
        $this->assertSame(0, DB::table('market_snapshots')->count());
    }

    public function test_unggahan_yang_salah_ditolak(): void
    {
        $teks = UploadedFile::fake()->createWithContent('a.txt', 'x');
        foreach (['ringkasan', 'flow', 'master', 'pdf', 'makro'] as $a) {
            $this->lakukan("brief.$a", ['file' => $teks, 'tanggal' => '2026-12-01'])->assertStatus(422);
            $this->lakukan("brief.$a", ['tanggal' => '2026-12-01'])->assertStatus(422);
        }
        $this->lakukan('brief.ihsg', [])->assertStatus(422);
        $this->lakukan('brief.flow', ['file' => UploadedFile::fake()->create('a.xlsx', 5)])->assertStatus(422);
        /* PDF yang isinya rusak gagal di controller lama. Kuncinya dilepas lagi, jadi bisa diulang. */
        $rusak = fn () => ['file' => UploadedFile::fake()->createWithContent('a.pdf', "%PDF-1.4\nrusak")];
        $this->lakukan('brief.pdf', $rusak(), null, 'kunci-pdf')->assertStatus(409);
        $this->assertDatabaseMissing('cms_actions', ['kunci' => 'kunci-pdf']);
        $this->lakukan('brief.pdf', $rusak(), null, 'kunci-pdf')->assertStatus(409);
    }

    public function test_alamat_lama_membuka_yang_baru(): void
    {
        $id = $this->brief();
        $baru = route('admin.dashboard');
        $this->actingAs($this->tim)->get('/admin/desk-brief')->assertRedirect($baru.'#kelola-deskbrief');
        $this->get("/admin/desk-brief/$id/edit")->assertRedirect($baru.'#kelola-deskbrief-'.$id);
        $this->get('/admin/desk-brief/ngawur/edit')->assertRedirect($baru.'#kelola-deskbrief-0');
        $this->get('/admin/desk-brief?lama=1')->assertOk();
        $this->get("/admin/desk-brief/$id/edit?lama=1")->assertOk();
    }

    public function test_hitung_skor_satu_tanggal_cuma_membaca(): void
    {
        $mesin = \Mockery::mock(\App\Services\MarketIntelligence\ScoringEngine::class);
        $mesin->shouldReceive('runPythonScoring')->once()->with('2026-12-22')->andReturn(['scores' => ['price_trend' => 60], 'payloads' => ['price_trend' => ['close' => 7000]]]);
        $mesin->shouldReceive('runPythonScoring')->once()->with('2026-12-21')->andThrow(new \Exception('Python rahasia'));
        $mesin->shouldReceive('calculateFinalRegimeScore')->andReturn(55);
        $mesin->shouldReceive('classifyMarketRegime')->andReturn('RISK_ON');
        $this->app->instance(\App\Services\MarketIntelligence\ScoringEngine::class, $mesin);
        $n = \DB::table('desk_briefs')->count();
        $this->actingAs($this->tim)->getJson('/admin/cms/menu/deskbrief?simulasi=2026-12-22')->assertOk()->assertJson(['final_score' => 55, 'regime' => 'RISK_ON', 'raw_data' => ['close' => 7000]]);
        $r = $this->getJson('/admin/cms/menu/deskbrief?simulasi=2026-12-21')->assertStatus(422);
        $this->assertStringNotContainsString('rahasia', $r->getContent());
        $this->getJson('/admin/cms/menu/deskbrief?simulasi=ngawur')->assertStatus(422);
        $this->assertSame($n, \DB::table('desk_briefs')->count());
    }
}

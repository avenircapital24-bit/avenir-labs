<?php

namespace Tests\Feature\Admin\Cms;

use App\Jobs\ProcessOwnershipCsvJob;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

class MenuOwnershipTest extends CmsTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        /* Antrean sync menjalankan php artisan di latar belakang, jadi di tes selalu lewat antrean palsu */
        config(['queue.default' => 'database']);
        Queue::fake();
        Storage::fake('local');
        Storage::fake('public');
    }

    private function snapshot(array $o = []): int
    {
        return DB::table('ownership_snapshots')->insertGetId($o + ['period_date' => '2026-12-01', 'snapshot_type' => 'Harian (≥5%)', 'files_summary' => 'Harian 5%: a.xlsx', 'file_path' => null, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function catatan(string $kode, array $o = []): int
    {
        return DB::table('ownership_manual_inputs')->insertGetId($o + ['ticker' => $kode, 'ubo' => 'Orang '.$kode, 'ubo_pct' => 40, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function excel(string $nama = 'a.xlsx'): UploadedFile
    {
        return UploadedFile::fake()->create($nama, 5);
    }

    public function test_hanya_admin_dan_tim_internal(): void
    {
        $this->getJson('/admin/cms/menu/ownership')->assertUnauthorized();
        $luar = $this->akun('Pembaca', 'subscriber');
        $this->actingAs($luar)->getJson('/admin/cms/menu/ownership')->assertForbidden();
        $this->lakukan('snap.delete', ['ids' => [$this->snapshot()]], $luar)->assertForbidden();
        DB::table('ownership_snapshots')->delete();
        foreach ([$this->admin, $this->tim] as $u) {
            $this->actingAs($u)->getJson('/admin/cms/menu/ownership')->assertOk()->assertJson(['rows' => [], 'ubo' => [], 'jumlah' => 0]);
        }
        $this->lakukan('ubo.create', ['kode' => 'AAAA'], $this->tim)->assertOk();
    }

    public function test_data_tahan_baris_kosong_dan_jenisnya_sama_dengan_saringan_lama(): void
    {
        $this->snapshot(['snapshot_type' => null, 'files_summary' => null, 'created_at' => null]);
        $this->snapshot(['snapshot_type' => 'Manual Build', 'files_summary' => 'Auto', 'period_date' => '2026-12-02']);
        $this->snapshot(['snapshot_type' => 'Kombinasi', 'files_summary' => 'Harian 5%: a.xlsx, 1%: satu.xlsx', 'period_date' => '2026-12-03']);
        $this->snapshot(['snapshot_type' => 'Laporan IDX (PDF)', 'files_summary' => 'PDF IDX: LBRE_BBRI.pdf', 'period_date' => '2026-12-04']);
        $this->snapshot(['files_summary' => 'Harian 5%: 1a.xlsx, Harian 5%: b.xlsx', 'period_date' => '2026-12-05']);
        $id = $this->catatan('AAAA', ['ubo' => null, 'ubo_pct' => null, 'created_at' => null, 'updated_at' => null]);

        $r = $this->actingAs($this->tim)->getJson('/admin/cms/menu/ownership')->assertOk();
        $this->assertSame([['harian'], ['registrasi', 'pdf'], ['satu', 'kombinasi'], [], []], array_column($r->json('rows'), 'jenis'));
        $this->assertSame(['id' => (string) $id, 'persen' => null, 'waktu' => null], array_intersect_key($r->json('ubo.0'), ['id' => 0, 'persen' => 0, 'waktu' => 0]));
        $this->assertCount(1, $this->getJson('/admin/cms/menu/ownership?q=LBRE')->json('rows'));
        $this->getJson('/admin/cms/menu/ownership?snap=9999')->assertNotFound();
    }

    public function test_hapus_snapshot_beserta_barisnya(): void
    {
        $id = $this->snapshot();
        DB::table('ownership_edges')->insert(['snapshot_id' => $id, 'from_key' => 'a', 'to_key' => 'b', 'shares' => 1, 'delta_shares' => 0, 'delta_pct' => 0]);
        $this->actingAs($this->admin)->getJson("/admin/cms/menu/ownership?snap=$id")->assertOk()->assertExactJson(['relasi' => 1, 'perubahan' => 0, 'audit' => 0]);
        $r = $this->lakukan('snap.delete', ['ids' => [$id]], null, 'kunci-snap')->assertOk()->assertJson(['urung' => false]);
        $this->assertDatabaseCount('ownership_edges', 0);
        $this->assertDatabaseCount('ownership_snapshots', 0);
        $this->lakukan('snap.delete', ['ids' => [$id]], null, 'kunci-snap')->assertOk()->assertJson(['ref' => $r->json('ref')]);
        $this->lakukan('snap.delete', ['ids' => [$id]])->assertStatus(409);
    }

    public function test_unggah_excel_masuk_antrean_sekali(): void
    {
        $isi = fn () => ['jenis' => 'harian', 'tanggal' => '2026-12-10', 'file' => [$this->excel(), $this->excel('b.xlsx')]];
        $this->lakukan('ownership.upload', $isi(), null, 'kunci-excel')->assertOk()->assertJson(['urung' => false]);
        $this->lakukan('ownership.upload', $isi(), null, 'kunci-excel')->assertOk();
        $this->assertDatabaseCount('ownership_snapshots', 1);
        $this->assertDatabaseHas('ownership_snapshots', ['snapshot_type' => 'Harian (≥5%)', 'files_summary' => 'Harian 5%: a.xlsx, Harian 5%: b.xlsx']);
        Queue::assertPushed(ProcessOwnershipCsvJob::class, 1);

        $this->lakukan('ownership.upload', ['jenis' => 'bulanan', 'tanggal' => '2026-12-11', 'satu' => $this->excel('satu.xlsx')])->assertOk();
        $this->assertDatabaseHas('ownership_snapshots', ['snapshot_type' => 'Bulanan (1%)', 'files_summary' => '1%: satu.xlsx']);
        $this->lakukan('ownership.upload', ['jenis' => 'harian', 'file' => $this->excel('tunggal.xlsx')])->assertOk();
    }

    public function test_unggahan_yang_salah_ditolak(): void
    {
        $this->lakukan('ownership.upload', ['jenis' => 'harian'])->assertStatus(409);
        $this->lakukan('ownership.upload', ['jenis' => 'bulanan'])->assertStatus(409);
        $this->lakukan('ownership.upload', ['jenis' => 'entah', 'file' => $this->excel()])->assertStatus(422);
        $this->lakukan('ownership.upload', ['jenis' => 'harian', 'file' => $this->excel('a.pdf')])->assertStatus(422);
        $this->lakukan('ownership.upload', ['jenis' => 'pdf', 'file' => [$this->excel()]])->assertStatus(422);
        $this->lakukan('ownership.upload', ['jenis' => 'harian', 'file' => array_map(fn ($i) => $this->excel("$i.xlsx"), range(1, 11))])->assertStatus(409);
        $this->assertDatabaseCount('ownership_snapshots', 0);
        Queue::assertNothingPushed();
    }

    public function test_catatan_dibuat_dan_diubah_bisa_dibatalkan(): void
    {
        $isi = ['ubo' => 'Orang Uji', 'persen' => 45.78, 'grup' => 'Grup Uji', 'sumber' => 'Laporan', 'catatan' => '<p>Alur</p>'];
        $this->bolakBalik('ubo.create', ['kode' => ' bbbb '] + $isi, 'ownership_manual_inputs', ['ticker' => 'BBBB'], ['ubo' => 'Orang Uji', 'ubo_pct' => 45.78]);
        $id = $this->catatan('AAAA', ['ubo_image_path' => 'ownership_manual_inputs/lama.png']);
        $this->bolakBalik('ubo.update', ['id' => $id] + $isi, 'ownership_manual_inputs', ['id' => $id], ['ticker' => 'AAAA', 'ubo' => 'Orang Uji', 'group_override' => 'Grup Uji', 'ubo_image_path' => 'ownership_manual_inputs/lama.png']);
        $this->lakukan('ubo.create', ['kode' => 'aaaa'] + $isi)->assertStatus(409);
        $this->lakukan('ubo.create', $isi)->assertStatus(422);
        $this->lakukan('ubo.update', ['id' => $id, 'persen' => 101])->assertStatus(422);
        $this->lakukan('ubo.update', ['id' => 9999] + $isi)->assertStatus(409);
        $this->assertDatabaseHas('ownership_manual_inputs', ['id' => $id, 'ubo' => 'Orang AAAA']);
    }

    public function test_berkas_catatan_diganti_dan_ikut_terhapus(): void
    {
        $r = $this->lakukan('ubo.berkas', ['kode' => 'AAAA', 'ubo' => 'X', 'bagan' => UploadedFile::fake()->createWithContent('b.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='))])->assertOk()->assertJson(['urung' => false]);
        $lama = DB::table('ownership_manual_inputs')->value('ubo_image_path');
        Storage::disk('public')->assertExists($lama);
        $id = $r->json('row.id');
        $this->lakukan('ubo.berkas', ['id' => $id, 'ubo' => 'Y', 'pdf' => UploadedFile::fake()->createWithContent('p.pdf', "%PDF-1.4\n%%EOF")])->assertOk()->assertJson(['row' => ['kode' => 'AAAA', 'ubo' => 'Y', 'pdfNama' => 'p.pdf', 'bagan' => '/storage/'.$lama]]);
        $this->lakukan('ubo.berkas', ['id' => $id, 'bagan' => UploadedFile::fake()->createWithContent('b.txt', 'bukan gambar')])->assertStatus(422);
        $pdf = DB::table('ownership_manual_inputs')->value('pdf_path');
        $this->lakukan('ubo.delete', ['ids' => [$id]])->assertOk()->assertJson(['urung' => false]);
        Storage::disk('public')->assertMissing($lama);
        Storage::disk('public')->assertMissing($pdf);
        $this->assertDatabaseCount('ownership_manual_inputs', 0);
        $this->lakukan('ubo.delete', ['ids' => [$id]])->assertStatus(409);
    }

    public function test_impor_cadangan_bisa_dibatalkan_sekaligus(): void
    {
        $this->catatan('AAAA');
        $json = fn ($x) => ['file' => UploadedFile::fake()->createWithContent('c.json', is_string($x) ? $x : json_encode($x))];
        $r = $this->lakukan('ubo.import', $json(['E:AAAA' => ['ticker' => 'AAAA', 'ubo' => 'Baru', 'uboPct' => 10], 'E:BBBB' => ['ubo' => 'Dua', 'group' => 'G']]))->assertOk()->assertJson(['urung' => true]);
        $this->assertCount(2, $r->json('ubo'));
        $this->assertDatabaseHas('ownership_manual_inputs', ['ticker' => 'AAAA', 'ubo' => 'Baru', 'ubo_pct' => 10]);
        $this->lakukan('ubo.import.undo', ['ref' => $r->json('ref')])->assertOk();
        $this->assertDatabaseCount('ownership_manual_inputs', 1);
        $this->assertDatabaseHas('ownership_manual_inputs', ['ticker' => 'AAAA', 'ubo' => 'Orang AAAA', 'ubo_pct' => 40]);
        foreach (['{rusak', '"teks"', '[]', '{"E:AAAA":"x"}'] as $x) {
            $this->assertContains($this->lakukan('ubo.import', $json($x))->status(), [409, 422]);
        }
        $this->assertDatabaseHas('ownership_manual_inputs', ['ticker' => 'AAAA', 'ubo' => 'Orang AAAA']);
    }

    public function test_alamat_lama_membuka_yang_baru(): void
    {
        $this->actingAs($this->tim)->get('/admin/desk-brief/ownership')->assertRedirect(route('admin.dashboard').'#kelola-ownership');
        $this->get('/admin/desk-brief/ownership?lama=1')->assertOk();
    }
}

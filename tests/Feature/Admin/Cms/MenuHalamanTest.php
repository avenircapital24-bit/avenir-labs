<?php

namespace Tests\Feature\Admin\Cms;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class MenuHalamanTest extends CmsTestCase
{
    private function halaman(array $o = []): int
    {
        return DB::table('pages')->insertGetId($o + ['title' => 'Tentang', 'slug' => 'tentang', 'meta_description' => 'Seo', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function bagian(int $p, string $kunci, $isi, array $o = []): int
    {
        return DB::table('sections')->insertGetId($o + ['page_id' => $p, 'key' => $kunci, 'title' => $kunci, 'content' => is_string($isi) || $isi === null ? $isi : json_encode($isi), 'order' => 0, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_izin(): void
    {
        $id = $this->halaman();
        $this->getJson('/admin/cms/menu/halaman')->assertUnauthorized();
        foreach ([$this->tim, $this->akun('Member', 'subscriber')] as $u) {
            $this->actingAs($u)->getJson('/admin/cms/menu/halaman')->assertForbidden();
            foreach (['page.create', 'page.update', 'page.section', 'page.delete'] as $a) {
                $this->lakukan($a, ['id' => $id, 'nama' => 'x'], $u)->assertForbidden();
            }
        }
        $this->assertSame(1, DB::table('pages')->count());
    }

    public function test_data_kosong_dan_isi_yang_rusak(): void
    {
        $this->actingAs($this->admin)->getJson('/admin/cms/menu/halaman')->assertOk()->assertJsonPath('rows', []);
        $id = $this->halaman(['meta_description' => null, 'created_at' => null, 'updated_at' => null]);
        $this->bagian($id, 'content', '{rusak', ['title' => null]);
        $this->bagian($id, 'hero', null, ['order' => 1]);
        $this->bagian($id, 'teks', '"cuma teks"', ['order' => 2]);
        $this->getJson('/admin/cms/menu/halaman')->assertOk()->assertJsonPath('rows.0.bagian', 3)->assertJsonPath('rows.0.day', null);
        $r = $this->getJson("/admin/cms/menu/halaman?id=$id")->assertOk()->assertJsonPath('bagian.0.mentah', '{rusak')->assertJsonPath('bagian.1.mentah', '')->assertJsonPath('bagian.2.mentah', '"cuma teks"');
        $this->assertStringContainsString('"isi":{}', $r->getContent());
        $this->getJson('/admin/cms/menu/halaman?id=999')->assertNotFound();
    }

    public function test_tambah_halaman_dan_membatalkannya(): void
    {
        $r = $this->lakukan('page.create', ['nama' => 'Syarat & Ketentuan', 'slug' => '', 'seo' => 'x'], null, 'kunci-tambah-1')->assertOk()->assertJson(['urung' => true, 'slug' => 'syarat-ketentuan']);
        $this->lakukan('page.create', ['nama' => 'Syarat & Ketentuan', 'slug' => '', 'seo' => 'x'], null, 'kunci-tambah-1')->assertOk();
        $this->assertDatabaseCount('pages', 1);
        $this->assertDatabaseHas('pages', ['slug' => 'syarat-ketentuan', 'title' => 'Syarat & Ketentuan', 'meta_description' => 'x', 'is_active' => true]);

        $this->lakukan('page.create', ['nama' => 'Lain', 'slug' => 'Syarat Ketentuan'])->assertStatus(422);
        $this->lakukan('page.create', ['nama' => '&&'])->assertStatus(422);
        $this->lakukan('page.create.undo', ['ref' => $r->json('ref')])->assertOk();
        $this->assertDatabaseCount('pages', 0);
    }

    public function test_ubah_halaman(): void
    {
        $id = $this->halaman();
        $this->halaman(['slug' => 'lain']);
        $this->bolakBalik('page.update', ['id' => $id, 'nama' => 'Baru', 'slug' => 'baru', 'seo' => '', 'aktif' => false], 'pages', ['id' => $id], ['title' => 'Baru', 'slug' => 'baru', 'meta_description' => null, 'is_active' => 0]);
        $this->lakukan('page.update', ['id' => $id, 'nama' => 'Baru', 'slug' => 'lain', 'aktif' => true])->assertStatus(422);
        $this->lakukan('page.update', ['id' => 999, 'nama' => 'Baru', 'slug' => 'z', 'aktif' => true])->assertStatus(409);
    }

    public function test_isi_bagian_disimpan_sama_dengan_form_lama(): void
    {
        $id = $this->halaman();
        $isi = ['title' => 'Fitur', 'items' => [['title' => 'A', 'description' => 'é', 'ikon' => 'x']], 'lain' => ['a' => 1]];
        $s = $this->bagian($id, 'features', ['title' => 'Lama']);
        $this->actingAs($this->admin)->put("/admin/pages/$id/sections/$s", ['title' => 'F', 'content' => $isi, 'is_active' => true])->assertRedirect();
        $lama = DB::table('sections')->where('id', $s)->value('content');
        DB::table('sections')->where('id', $s)->update(['content' => '{"title":"Lama"}']);

        $this->bolakBalik('page.section', ['id' => $id, 'bagian' => $s, 'nama' => 'F2', 'isi' => $isi, 'aktif' => false], 'sections', ['id' => $s], ['title' => 'F2', 'content' => $lama, 'is_active' => 0]);

        $this->lakukan('page.section', ['id' => $id, 'bagian' => $s, 'nama' => 'F', 'isi' => 'bukan objek', 'aktif' => true])->assertStatus(422);
        $lain = $this->halaman(['slug' => 'lain']);
        $this->lakukan('page.section', ['id' => $lain, 'bagian' => $s, 'nama' => 'F', 'isi' => ['a' => 1], 'aktif' => true])->assertStatus(409); // bagian milik halaman lain
        $this->assertDatabaseHas('sections', ['id' => $s, 'content' => '{"title":"Lama"}']);
    }

    public function test_hapus_halaman_ikut_bagiannya_dan_tidak_bisa_dibatalkan(): void
    {
        $id = $this->halaman();
        $this->bagian($id, 'hero', ['a' => 1]);
        $r = $this->lakukan('page.delete', ['id' => $id], null, 'kunci-hapus-1')->assertOk()->assertJson(['urung' => false]);
        $this->lakukan('page.delete', ['id' => $id], null, 'kunci-hapus-1')->assertOk();
        $this->assertDatabaseCount('pages', 0)->assertDatabaseCount('sections', 0);
        $this->lakukan('page.delete.undo', ['ref' => $r->json('ref')])->assertStatus(409);
        $this->lakukan('page.delete', ['id' => $id])->assertStatus(409);
    }

    public function test_logo_situs_memakai_aturan_file_yang_sama_dengan_setelan_lama(): void
    {
        Storage::fake('public');
        $unggah = fn ($f) => $this->actingAs($this->admin)->post('/admin/cms/tindakan/setting.update', ['kunci' => uniqid('kunci-'), 'site_logo' => $f], ['Accept' => 'application/json']);
        $r = $unggah(UploadedFile::fake()->image('logo.png'))->assertOk()->assertJson(['urung' => true]);
        $path = DB::table('settings')->where('key', 'site_logo')->value('value');
        $this->assertStringStartsWith('settings/', $path);
        Storage::disk('public')->assertExists($path);
        $this->assertDatabaseHas('settings', ['key' => 'site_logo', 'type' => 'image']);

        $unggah(UploadedFile::fake()->create('logo.pdf', 10, 'application/pdf'))->assertStatus(422);
        $unggah(UploadedFile::fake()->image('besar.png')->size(2049))->assertStatus(422);
        $this->lakukan('setting.update.undo', ['ref' => $r->json('ref')])->assertOk();
        $this->assertDatabaseMissing('settings', ['key' => 'site_logo']);
    }
}

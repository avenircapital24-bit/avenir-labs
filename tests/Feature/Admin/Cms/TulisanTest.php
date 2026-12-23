<?php

namespace Tests\Feature\Admin\Cms;

use App\Models\Article;
use App\Models\Research;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

class TulisanTest extends CmsTestCase
{
    private function simpan(string $jenis, array $isi, ?User $oleh = null): TestResponse
    {
        return $this->actingAs($oleh ?? $this->admin)->postJson('/admin/cms/tulisan/'.$jenis, $isi + ['title' => 'Judul uji', 'content' => '<p>Isi</p>', 'status' => 'draft', 'seo_manual' => '[]'] + ($jenis === 'katalog' ? ['format_type' => 'html'] : []));
    }

    public function test_tulisan_baru_selalu_premium_dan_tulisan_lama_yang_gratis_tetap_gratis(): void
    {
        $this->simpan('artikel', ['status' => 'published', 'is_paid' => false])->assertOk();
        $this->simpan('katalog', ['is_premium' => false])->assertOk();
        $this->assertDatabaseHas('articles', ['title' => 'Judul uji', 'is_paid' => true, 'user_id' => $this->admin->id]);
        $this->assertDatabaseHas('research', ['title' => 'Judul uji', 'is_premium' => true, 'status' => 'draft']);
        $gratis = $this->artikel(['is_paid' => false]);
        $this->simpan('artikel', ['id' => $gratis, 'status' => 'published'])->assertOk();
        $this->assertDatabaseHas('articles', ['id' => $gratis, 'is_paid' => false]);
    }

    public function test_alamat_yang_sudah_tayang_tidak_berubah_dan_penulis_asli_tetap(): void
    {
        $m = $this->mitra('Mitra');
        $id = $this->artikel(['slug' => 'alamat-lama', 'user_id' => $m->id, 'author' => 'Mitra']);
        $this->simpan('artikel', ['id' => $id, 'title' => 'Judul lain', 'slug' => 'judul-lain', 'status' => 'published'])->assertOk();
        $this->assertDatabaseHas('articles', ['id' => $id, 'slug' => 'alamat-lama', 'title' => 'Judul lain', 'user_id' => $m->id, 'author' => 'Mitra']);
        $this->simpan('artikel', ['id' => $id, 'slug' => 'alamat-baru', 'status' => 'published', 'seo_manual' => '["slug"]'])->assertOk();
        $this->assertDatabaseHas('articles', ['id' => $id, 'slug' => 'alamat-baru']);
    }

    public function test_simpanan_dari_dua_orang_tidak_saling_menimpa(): void
    {
        $id = $this->artikel();
        $rev = $this->actingAs($this->admin)->getJson("/admin/cms/tulisan/artikel/$id")->assertOk()->json('baris.rev');
        $this->assertNotEmpty($rev);
        $this->travel(5)->seconds();
        $this->simpan('artikel', ['id' => $id, 'rev' => $rev, 'title' => 'Orang pertama', 'status' => 'published'])->assertOk();
        $this->simpan('artikel', ['id' => $id, 'rev' => $rev, 'title' => 'Orang kedua', 'status' => 'published'], $this->tim)->assertStatus(409);
        $this->assertDatabaseHas('articles', ['id' => $id, 'title' => 'Orang pertama']);
    }

    public function test_tulisan_terjadwal_terbit_sendiri_dan_belum_tampil_sebelumnya(): void
    {
        $a = $this->artikel(['slug' => 'jadwal-a', 'status' => 'scheduled', 'published_at' => now()->addHour()]);
        $r = $this->riset(['slug' => 'jadwal-r', 'status' => 'scheduled', 'scheduled_at' => now()->addHour()]);
        $this->simpan('news', ['title' => 'Berita nanti', 'status' => 'published', 'published_at' => now()->addHour()->toIso8601String()])->assertOk();
        auth()->logout();
        $this->get('/artikel/jadwal-a')->assertNotFound();
        $this->get('/katalog/jadwal-r')->assertNotFound();
        $this->artisan('cms:terbitkan-terjadwal')->assertSuccessful();
        $this->assertDatabaseHas('articles', ['id' => $a, 'status' => 'scheduled']);
        $this->travel(61)->minutes();
        $this->artisan('cms:terbitkan-terjadwal')->assertSuccessful();
        $this->assertDatabaseHas('articles', ['id' => $a, 'status' => 'published']);
        $this->assertDatabaseHas('research', ['id' => $r, 'status' => 'published', 'scheduled_at' => null]);
        $this->assertDatabaseHas('news', ['title' => 'Berita nanti', 'status' => 'published']);
    }

    public function test_riset_yang_belum_terbit_tidak_bisa_dilihat_umum(): void
    {
        $m = $this->mitra('Penulis Riset');
        foreach (['draft', 'pending_approval', 'rejected', 'scheduled'] as $i => $st) {
            $id = $this->riset(['slug' => "rahasia-$i", 'title' => "Riset rahasia $i", 'status' => $st, 'author_id' => $m->id, 'pdf_path' => '/storage/reports/x.pdf', 'date' => now()->toDateString()]);
            auth()->logout();
            $this->get("/katalog/rahasia-$i")->assertNotFound();
            $this->get("/katalog/$id")->assertNotFound();
            $this->actingAs($this->akun("Pembaca $i", 'subscriber'))->get("/katalog/rahasia-$i")->assertNotFound();
            $this->get("/katalog/$id/download")->assertNotFound();
            $this->postJson("/interaction/research/$id/like")->assertNotFound();
            foreach ([$this->admin, $this->tim, $m] as $u) {
                $this->actingAs($u)->get("/katalog/rahasia-$i")->assertOk();
            }
        }
        $this->riset(['title' => 'Riset umum', 'slug' => 'riset-umum']);
        foreach (['/katalog', '/', '/sitemap-main.xml'] as $url) {
            $this->assertStringNotContainsString('rahasia-', $this->get($url)->assertOk()->getContent(), $url);
        }
        $this->get('/katalog')->assertSee('riset-umum');
        $this->get('/sitemap-main.xml')->assertSee('riset-umum');
        $this->get('/katalog/riset-umum')->assertOk();
    }

    public function test_form_lama_bisa_menyimpan_draft_dan_tetap_langsung_terbit_tanpa_status(): void
    {
        $this->actingAs($this->admin)->post('/admin/katalog-riset', ['title' => 'Lama satu', 'status' => 'draft'])->assertSessionHasNoErrors();
        $this->post('/admin/katalog-riset', ['title' => 'Lama dua'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('research', ['title' => 'Lama satu', 'status' => 'draft']);
        $this->assertDatabaseHas('research', ['title' => 'Lama dua', 'status' => 'published']);
    }

    public function test_data_terstruktur_memakai_tanggal_dari_database_kecuali_ditulis_tangan(): void
    {
        $json = json_encode(['@type' => 'Article', 'headline' => 'Dari editor', 'datePublished' => '2020-01-01', 'about' => ['x']]);
        $a = Article::find($this->artikel(['structured_data' => $json, 'seo_manual' => '[]', 'published_at' => '2026-05-01 09:00:00']));
        $s = $a->generateJsonLdSchema();
        $this->assertSame(['Dari editor', ['x']], [$s['headline'], $s['about']]);
        $this->assertStringStartsWith('2026-05-01', $s['datePublished']);
        DB::table('articles')->where('id', $a->id)->update(['seo_manual' => '["structured_data"]']);
        $this->assertSame('2020-01-01', $a->fresh()->generateJsonLdSchema()['datePublished']);
        DB::table('articles')->where('id', $a->id)->update(['seo_manual' => null]);
        $this->assertSame('2020-01-01', $a->fresh()->generateJsonLdSchema()['datePublished']);
        $this->assertSame('Article', Research::find($this->riset())->generateJsonLdSchema()['@type']);
    }
}

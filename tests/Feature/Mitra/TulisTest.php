<?php

namespace Tests\Feature\Mitra;

use App\Mail\MitraArticleApprovalNotification;
use App\Mail\MitraResearchApprovalNotification;
use App\Models\Article;
use App\Models\Research;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Admin\Cms\CmsTestCase;

class TulisTest extends CmsTestCase
{
    private const JENIS = ['artikel' => ['articles', 'user_id', 'is_paid', MitraArticleApprovalNotification::class], 'katalog' => ['research', 'author_id', 'is_premium', MitraResearchApprovalNotification::class]];

    private User $m;

    private User $lain;

    protected function setUp(): void
    {
        parent::setUp();
        $this->m = $this->mitra('Mitra Satu');
        $this->lain = $this->mitra('Mitra Dua');
    }

    private function simpan(string $jenis, array $isi, ?User $oleh = null): TestResponse
    {
        return $this->actingAs($oleh ?? $this->m)->postJson('/mitra/cms/tulisan/'.$jenis, $isi + ['title' => 'Judul uji', 'content' => '<p>Isi</p>', 'status' => 'pending_approval', 'seo_manual' => '[]'] + ($jenis === 'katalog' ? ['format_type' => 'html'] : []));
    }

    private function buat(string $jenis, array $o = []): int
    {
        return $jenis === 'artikel' ? $this->artikel($o + ['user_id' => $this->m->id, 'author' => $this->m->name]) : $this->riset($o + ['author_id' => $this->m->id]);
    }

    public function test_cuma_mitra_yang_bisa_membuka_editor_dan_datanya(): void
    {
        $id = $this->buat('artikel');
        $this->get('/mitra/tulis')->assertRedirect('/login');
        foreach (["/mitra/cms/tulisan/artikel/$id", '/mitra/cms/emiten', '/mitra/cms/cari?q=a', '/mitra/cms/judul?jenis=artikel&title=Judul'] as $url) {
            $this->get($url)->assertUnauthorized()->assertHeader('Content-Type', 'application/json');
        }
        $this->post('/mitra/cms/tulisan/artikel', ['title' => 'x', 'status' => 'draft'])->assertUnauthorized();
        $this->post('/mitra/cms/gambar')->assertUnauthorized();
        foreach ([$this->admin, $this->tim, $this->akun('Pembaca', 'user')] as $u) {
            $this->actingAs($u)->get('/mitra/tulis')->assertForbidden();
            $this->get("/mitra/cms/tulisan/artikel/$id")->assertForbidden();
            $this->post('/mitra/cms/tulisan/artikel', ['title' => 'x', 'status' => 'draft'])->assertForbidden();
            $this->post('/mitra/cms/gambar')->assertForbidden();
        }
        $this->actingAs($this->m)->get('/mitra/tulis')->assertOk();
        $this->getJson("/mitra/cms/tulisan/artikel/$id")->assertOk()->assertJsonPath('baris.id', $id);
        $this->getJson('/mitra/cms/tulisan/artikel/999999')->assertOk()->assertJsonPath('baris', null);
        $this->getJson('/mitra/cms/tulisan/news/1')->assertNotFound();
        $this->postJson('/mitra/cms/tulisan/news', ['title' => 'x', 'status' => 'draft'])->assertNotFound();
        $this->get('/admin/tulis')->assertForbidden();
    }

    public function test_halaman_editor_tidak_membawa_data_orang_lain_atau_bagian_milik_tim(): void
    {
        $h = $this->actingAs($this->m)->get('/mitra/tulis')->assertOk()->getContent();
        foreach ([$this->admin, $this->tim, $this->lain, $this->m] as $u) {
            $this->assertStringNotContainsString($u->email, $h);
            $this->assertStringNotContainsString($u->id, $h);
        }
        foreach ([$this->admin->name, $this->tim->name, $this->lain->name, '/admin/', 'id="a-badge"', 'name="primary_ticker"', 'value="published"', 'value="rejected"', 'id="news"', 'data-akses', '@if', '@unless'] as $x) {
            $this->assertStringNotContainsString($x, $h, $x);
        }
        $this->assertStringContainsString('href="/mitra/dashboard"', $h);

        $a = $this->actingAs($this->admin)->get('/admin/tulis')->assertOk()->getContent();
        foreach (['id="a-badge"', 'name="primary_ticker"', 'value="published"', 'id="news"', 'data-akses', 'href="/admin/dashboard"'] as $x) {
            $this->assertStringContainsString($x, $a, $x);
        }
        $this->assertStringNotContainsString('data-kabar', $a);
        $this->assertStringNotContainsString('mitra', $a);
    }

    public function test_tulisan_orang_lain_ditolak(): void
    {
        foreach (self::JENIS as $jenis => [$tabel, $kolom]) {
            foreach ([$this->lain->id, $this->admin->id, null] as $pemilik) {
                $id = $this->buat($jenis, [$kolom => $pemilik, 'title' => 'Punya orang']);
                $this->actingAs($this->m)->getJson("/mitra/cms/tulisan/$jenis/$id")->assertForbidden();
                $this->simpan($jenis, ['id' => $id, 'title' => 'Diambil'])->assertForbidden();
                $this->assertDatabaseHas($tabel, ['id' => $id, 'title' => 'Punya orang', $kolom => $pemilik, 'status' => 'published']);
            }
            $this->simpan($jenis, ['id' => 999999])->assertNotFound();
        }
        Mail::assertNothingSent();
    }

    public function test_kolom_milik_tim_diabaikan_walau_ikut_dikirim(): void
    {
        $titipan = [
            'user_id' => $this->lain->id, 'author_id' => $this->lain->id, 'author' => 'Orang Lain', 'author_role' => 'Chief Economist',
            'badge' => 'Pilihan Editor', 'is_editor_pick' => true, 'primary_ticker' => 'BBCA', 'is_featured' => true,
            'is_paid' => false, 'is_premium' => false, 'published_at' => now()->addDay()->toDateTimeString(), 'scheduled_at' => now()->addDay()->toDateTimeString(),
            'first_published_at' => '2020-01-01 00:00:00', 'rejection_reason' => 'dihapus', 'pdf_path' => '/storage/reports/x.pdf', 'created_at' => '2020-01-01', 'cover_image_aksi' => 'tetap',
        ];
        foreach (self::JENIS as $jenis => [$tabel, $kolom, $berbayar]) {
            foreach (['published', 'scheduled', 'rejected', 'pending', 'apa saja'] as $n => $status) {
                $id = $this->simpan($jenis, ['title' => "$jenis titipan $n", 'status' => $status] + $titipan)->assertOk()->json('baris.id');
                $r = DB::table($tabel)->find($id);
                $this->assertSame(['pending_approval', $this->m->id, 1], [$r->status, $r->$kolom, (int) $r->$berbayar]);
                $this->assertNull($r->rejection_reason);
                $this->assertNull($r->first_published_at);
                $this->assertStringStartsWith(now()->toDateString(), $r->created_at);
                if ($jenis === 'artikel') {
                    $this->assertSame([$this->m->name, null, null, null], [$r->author, $r->badge, $r->primary_ticker, $r->published_at]);
                    $this->assertEmpty($r->is_editor_pick ?? null);
                } else {
                    $this->assertSame(['Research Partner', null, null], [$r->author_role, $r->scheduled_at, $r->pdf_path]);
                }
            }
        }
        // Yang sudah diisi tim di tulisan lama tetap utuh
        $id = $this->buat('artikel', ['status' => 'pending_approval', 'badge' => 'Hot', 'primary_ticker' => 'BBRI', 'rejection_reason' => 'Catatan tim', 'published_at' => null]);
        $this->simpan('artikel', ['id' => $id] + $titipan)->assertOk()->assertJsonMissingPath('baris.badge')->assertJsonMissingPath('baris.user_id');
        $this->assertDatabaseHas('articles', ['id' => $id, 'badge' => 'Hot', 'primary_ticker' => 'BBRI', 'rejection_reason' => 'Catatan tim', 'user_id' => $this->m->id, 'is_paid' => true, 'published_at' => null]);
        $gratis = $this->buat('artikel', ['is_paid' => false]);
        $this->simpan('artikel', ['id' => $gratis, 'is_paid' => false])->assertOk();
        $this->assertDatabaseHas('articles', ['id' => $gratis, 'is_paid' => true]); // sama seperti form lama
    }

    public function test_draft_lalu_kirim_review_dan_emailnya_sekali_saja(): void
    {
        foreach (self::JENIS as $jenis => [$tabel, , , $surat]) {
            $id = $this->simpan($jenis, ['title' => "Alur $jenis", 'status' => 'draft'])->assertOk()->assertJsonPath('baris.status', 'draft')->json('baris.id');
            Mail::assertNotSent($surat);
            $this->simpan($jenis, ['id' => $id, 'title' => "Alur $jenis"])->assertOk()->assertJsonPath('baris.status', 'pending_approval');
            Mail::assertSent($surat, 1);
            Mail::assertSent($surat, fn ($m) => $m->hasTo($this->admin->email) && $m->hasTo($this->tim->email) && $m->mitraName === $this->m->name && str_ends_with($m->reviewUrl, "/$id/edit"));
            $this->simpan($jenis, ['id' => $id, 'title' => "Alur $jenis diubah"])->assertOk(); // masih antre
            Mail::assertSent($surat, 1);
            DB::table($tabel)->where('id', $id)->update(['status' => 'rejected', 'rejection_reason' => 'Sumbernya kurang']);
            $this->getJson("/mitra/cms/tulisan/$jenis/$id")->assertOk()->assertJsonPath('baris.status', 'rejected')->assertJsonPath('baris.rejection_reason', 'Sumbernya kurang');
            $this->simpan($jenis, ['id' => $id, 'title' => "Alur $jenis dibenerin"])->assertOk();
            Mail::assertSent($surat, 2);
            $this->assertDatabaseHas($tabel, ['id' => $id, 'status' => 'pending_approval', 'title' => "Alur $jenis dibenerin", 'slug' => "alur-$jenis-dibenerin"]);
        }
    }

    public function test_kiriman_yang_datang_dua_kali_tidak_membuat_tulisan_kembar(): void
    {
        foreach (self::JENIS as $jenis => [$tabel, , , $surat]) {
            $kunci = Str::random(32);
            $a = $this->simpan($jenis, ['title' => "Dobel $jenis", 'kunci' => $kunci])->assertOk()->json('baris.id');
            $b = $this->simpan($jenis, ['title' => "Dobel $jenis", 'kunci' => $kunci])->assertOk()->json('baris.id');
            $this->assertSame($a, $b);
            $this->assertDatabaseCount($tabel, 1);
            Mail::assertSent($surat, 1);
            // Kunci milik orang lain bukan jalan masuk ke tulisannya
            $c = $this->simpan($jenis, ['title' => "Punya dua $jenis", 'kunci' => $kunci], $this->lain)->assertOk()->json('baris.id');
            $this->assertNotSame($a, $c);
            // Sudah diproses tim sebelum kiriman kedua datang: tidak ikut turun
            DB::table($tabel)->where('id', $a)->update(['status' => 'published']);
            $this->simpan($jenis, ['title' => 'Terlambat', 'kunci' => $kunci])->assertOk()->assertJsonPath('baris.title', "Dobel $jenis");
            $this->assertDatabaseHas($tabel, ['id' => $a, 'status' => 'published', 'title' => "Dobel $jenis"]);
        }
        $this->simpan('katalog', ['kunci' => $k = Str::random(32)])->assertOk();
        $this->simpan('artikel', ['kunci' => $k])->assertStatus(409);
    }

    public function test_mengubah_yang_sudah_tayang_mengembalikannya_ke_review_dan_alamatnya_tetap(): void
    {
        foreach (self::JENIS as $jenis => [$tabel, , , $surat]) {
            $id = $this->buat($jenis, ['slug' => "tayang-$jenis"]);
            $terbit = DB::table($tabel)->find($id)->published_at ?? null;
            $this->simpan($jenis, ['id' => $id, 'title' => 'Judul baru', 'slug' => 'judul-baru', 'seo_manual' => '["slug"]'])->assertOk()->assertJsonPath('baris.pernah_tayang', true);
            $this->assertDatabaseHas($tabel, ['id' => $id, 'status' => 'pending_approval', 'slug' => "tayang-$jenis", 'title' => 'Judul baru']);
            $this->assertSame($terbit, DB::table($tabel)->find($id)->published_at ?? null);
            Mail::assertSent($surat, 1);
            foreach (['draft', 'rejected', 'pending_approval'] as $status) {
                DB::table($tabel)->where('id', $id)->update(['status' => $status]);
                $this->simpan($jenis, ['id' => $id, 'title' => 'Judul '.$status, 'status' => 'draft', 'slug' => 'lain'])->assertOk();
                $this->assertDatabaseHas($tabel, ['id' => $id, 'slug' => "tayang-$jenis", 'status' => 'draft']);
            }
            auth()->logout();
            $this->get(($jenis === 'artikel' ? '/artikel/' : '/katalog/')."tayang-$jenis")->assertNotFound();
        }
    }

    public function test_jadwal_batal_waktu_tulisannya_diubah_mitra(): void
    {
        $a = $this->buat('artikel', ['status' => 'scheduled', 'published_at' => now()->addDays(3)]);
        $r = $this->buat('katalog', ['status' => 'scheduled', 'scheduled_at' => now()->addDays(3)]);
        $this->actingAs($this->m)->getJson("/mitra/cms/tulisan/artikel/$a")->assertJsonPath('baris.status', 'published')->assertJsonPath('baris.pernah_tayang', false);
        $this->simpan('artikel', ['id' => $a])->assertOk();
        $this->simpan('katalog', ['id' => $r])->assertOk();
        $this->assertDatabaseHas('articles', ['id' => $a, 'status' => 'pending_approval', 'published_at' => null]);
        $this->assertDatabaseHas('research', ['id' => $r, 'status' => 'pending_approval', 'scheduled_at' => null]);
        $this->travel(4)->days();
        $this->artisan('cms:terbitkan-terjadwal')->assertSuccessful();
        $this->assertDatabaseMissing('articles', ['id' => $a, 'status' => 'published']);
    }

    public function test_versi_lama_dan_akun_yang_sudah_berganti_tidak_menimpa(): void
    {
        $id = $this->buat('artikel', ['status' => 'draft', 'published_at' => null]);
        $rev = $this->actingAs($this->m)->getJson("/mitra/cms/tulisan/artikel/$id")->json('baris.rev');
        DB::table('articles')->where('id', $id)->update(['title' => 'Diubah tim']);
        $this->simpan('artikel', ['id' => $id, 'rev' => $rev])->assertStatus(409);
        $this->assertDatabaseHas('articles', ['id' => $id, 'title' => 'Diubah tim']);

        preg_match('/"akun":"(\w+)"/', $this->get('/mitra/tulis')->getContent(), $x);
        $this->simpan('artikel', ['title' => 'Akun benar', 'akun' => $x[1]])->assertOk();
        $this->simpan('artikel', ['title' => 'Akun berganti', 'akun' => $x[1]], $this->lain)->assertStatus(422)->assertJsonStructure(['message']);
        $this->assertDatabaseMissing('articles', ['title' => 'Akun berganti']);
    }

    public function test_isian_yang_salah_ditolak_dengan_penjelasan(): void
    {
        $this->simpan('artikel', ['title' => ''])->assertStatus(422)->assertJsonPath('errors.title.0', 'Judul belum diisi');
        $this->simpan('artikel', ['status' => ''])->assertStatus(422);
        $this->simpan('artikel', ['status' => ['draft']])->assertStatus(422);
        $this->simpan('artikel', ['sentiment' => 'senang'])->assertStatus(422);
        $this->simpan('katalog', ['ticker' => str_repeat('A', 61)])->assertStatus(422);
        $this->simpan('katalog', ['pdf' => UploadedFile::fake()->create('a.txt', 3)])->assertStatus(422);
        $this->actingAs($this->m)->post('/mitra/cms/gambar', ['image' => UploadedFile::fake()->create('a.html', 3)])->assertStatus(422)->assertHeader('Content-Type', 'application/json');
        $this->call('POST', '/mitra/cms/tulisan/artikel', [], [], [], ['HTTP_ACCEPT' => 'application/json', 'CONTENT_LENGTH' => 1 << 40])->assertStatus(413)->assertJsonStructure(['message']);
        $this->assertDatabaseCount('articles', 0);
    }

    public function test_cover_dan_pdf(): void
    {
        $semula = $this->app->storagePath();
        $tmp = sys_get_temp_dir().'/avenir-mitra-'.bin2hex(random_bytes(6));
        $this->app->useStoragePath($tmp);
        config(['filesystems.disks.local.root' => $tmp.'/app/private', 'filesystems.disks.public.root' => $tmp.'/app/public']);
        Storage::forgetDisk(['local', 'public']);
        try {
            $kirim = fn (array $isi) => $this->actingAs($this->m)->post('/mitra/cms/tulisan/katalog', $isi + ['title' => 'Riset berkas', 'status' => 'draft', 'format_type' => 'pdf', 'seo_manual' => '[]'])->assertOk();
            $id = $kirim(['pdf' => UploadedFile::fake()->createWithContent('a.pdf', "%PDF-1.4\n%%EOF"), 'image' => UploadedFile::fake()->image('c.png', 40, 30)])->json('baris.id');
            $r = Research::findOrFail($id);
            $this->assertFileExists("$tmp/app/private/$r->pdf_path");
            $this->assertStringStartsWith('/storage/covers/', $r->image);
            $lama = $tmp.'/app/public/'.Str::after($r->image, '/storage/');
            $this->assertFileExists($lama);
            $kirim(['id' => $id])->assertJsonPath('baris.pdf_path', "/katalog/$id/download#".substr(sha1($r->pdf_path), 0, 8));
            $this->assertSame([$r->pdf_path, $r->image], [$r->fresh()->pdf_path, $r->fresh()->image]);
            $kirim(['id' => $id, 'image' => UploadedFile::fake()->image('d.jpg', 40, 30), 'pdf_aksi' => 'hapus']);
            $this->assertFileDoesNotExist($lama);
            $this->assertNull($r->fresh()->pdf_path);
            $this->assertNotSame($r->image, $r->fresh()->image);
            $this->assertStringStartsWith('/storage/editor-images/', $this->post('/mitra/cms/gambar', ['image' => UploadedFile::fake()->image('e.png', 20, 20)])->assertOk()->json('url'));
        } finally {
            $this->app->useStoragePath($semula);
            File::deleteDirectory($tmp);
        }
    }

    public function test_editor_lama_diarahkan_dan_masih_bisa_dibuka(): void
    {
        $a = $this->buat('artikel');
        $r = $this->buat('katalog');
        $this->actingAs($this->m);
        $versi = (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
        foreach (['articles/create' => 'artikel/baru', "articles/$a/edit" => "artikel/$a", 'researches/create' => 'katalog/baru', "researches/$r/edit" => "katalog/$r"] as $lama => $baru) {
            $this->get('/mitra/'.$lama)->assertRedirect(route('mitra.cms.tulis').'#'.$baru);
            $this->get('/mitra/'.$lama, ['X-Inertia' => 'true', 'X-Inertia-Version' => $versi])->assertStatus(409)->assertHeader('X-Inertia-Location', route('mitra.cms.tulis').'#'.$baru);
            $this->get('/mitra/'.$lama.'?lama=1')->assertOk();
        }
        config(['cms.mitra_baru' => false]);
        $this->get('/mitra/articles/create')->assertOk();
        $this->get('/mitra/tulis')->assertRedirect(route('mitra.articles.create'));
    }

    public function test_form_lama_mitra_tetap_bisa_menyimpan(): void
    {
        $this->actingAs($this->m)->post('/mitra/articles', ['title' => 'Dari form lama', 'status' => 'pending_approval'])->assertRedirect(route('mitra.articles.index'));
        $this->assertDatabaseHas('articles', ['title' => 'Dari form lama', 'status' => 'pending_approval', 'user_id' => $this->m->id]);
        Mail::assertSent(MitraArticleApprovalNotification::class, 1);
        $id = Article::where('title', 'Dari form lama')->value('id');
        $this->getJson("/mitra/cms/tulisan/artikel/$id")->assertOk()->assertJsonPath('baris.pernah_tayang', false);
    }

    public function test_isi_dan_unggahan_mitra_diperiksa_di_semua_jalur_simpan(): void
    {
        Mail::fake();
        $kotor = '<p onclick="a()">Isi</p><script>a()</script><table><tbody><tr><td>1</td></tr></tbody></table>';
        $bersih = '<p>Isi</p><table><tbody><tr><td>1</td></tr></tbody></table>';
        foreach (['artikel' => 'excerpt', 'katalog' => 'subtitle'] as $jenis => $ringkas) {
            [$tabel] = self::JENIS[$jenis];
            $r = $this->simpan($jenis, ['content' => $kotor, $ringkas => 'a<img src=x onerror=a()>b'])->assertOk()->assertJsonPath('baris.content', $bersih)->assertJsonPath('catatan', 'Skrip, CSS, dan konten sematan nggak ikut tersimpan.');
            $id = $r->json('baris.id');
            $this->assertSame([$bersih, 'ab'], array_values((array) DB::table($tabel)->where('id', $id)->first(['content', $ringkas])));
            $this->simpan($jenis, ['id' => $id, 'content' => $bersih])->assertOk()->assertJsonPath('catatan', '')->assertJsonPath('baris.content', $bersih);

            // Form lama yang masih bisa dibuka dengan ?lama=1
            $lama = $jenis === 'artikel' ? 'articles' : 'researches';
            $isi = ['title' => 'Lewat form lama '.$jenis, 'status' => 'draft', 'content' => $kotor, 'format_type' => 'html'];
            $this->actingAs($this->m)->post("/mitra/$lama", $isi)->assertSessionHasNoErrors();
            $x = DB::table($tabel)->where('title', $isi['title'])->first();
            $this->assertSame($bersih, $x->content);
            $this->put("/mitra/$lama/$x->id", ['content' => $kotor.'<p>dua</p>'] + $isi)->assertSessionHasNoErrors();
            $this->assertSame($bersih.'<p>dua</p>', DB::table($tabel)->where('id', $x->id)->value('content'));
        }
    }

    public function test_gambar_base64_dibaca_dari_isinya(): void
    {
        Storage::fake('public');
        $kirim = fn ($s) => $this->actingAs($this->m)->postJson('/mitra/articles/upload-base64-image', ['image_base64' => $s]);
        $g = imagecreatetruecolor(4, 4);
        ob_start();
        imagepng($g);
        $png = base64_encode(ob_get_clean());
        $url = $kirim("data:image/jpeg;base64,$png")->assertOk()->json('url');
        $this->assertStringEndsWith('.png', $url);
        Storage::disk('public')->assertExists(Str::after($url, '/storage/'));
        $kirim('data:image/png;base64,'.base64_encode('<svg onload="a()"></svg>'))->assertStatus(422);
        $kirim('data:image/png;base64,'.base64_encode(base64_decode($png).str_repeat('a', 10 * 1024 * 1024)))->assertStatus(422);
        $kirim('data:image/png;base64,@@@')->assertStatus(400);
        $kirim('data:text/html;base64,'.$png)->assertStatus(400);
        $this->assertCount(1, Storage::disk('public')->allFiles());
    }

    public function test_tulisan_yang_sudah_dinilai_ditandai_terkunci(): void
    {
        foreach (['artikel' => 'a', 'katalog' => 'r'] as $jenis => $j) {
            $id = $this->buat($jenis, ['title' => 'Semula']);
            $this->actingAs($this->m)->getJson("/mitra/cms/tulisan/$jenis/$id")->assertOk()->assertJsonPath('baris.terkunci', false);
            DB::table('honor_nilai')->insert(['jenis' => $j, 'tulisan_id' => $id, 'user_id' => $this->m->id, 'nama_mitra' => 'Mitra Satu', 'judul' => 'Semula', 'diterima_at' => now(), 'aturan_id' => DB::table('honor_aturan')->where('jenis', $j)->value('id'), 'kualitas' => 80, 'status' => 'disetujui']);
            $this->getJson("/mitra/cms/tulisan/$jenis/$id")->assertOk()->assertJsonPath('baris.terkunci', true);
            $this->simpan($jenis, ['id' => $id, 'title' => 'Diubah'])->assertStatus(422);
            $this->assertSame('Semula', DB::table(self::JENIS[$jenis][0])->where('id', $id)->value('title'));
        }
    }
}

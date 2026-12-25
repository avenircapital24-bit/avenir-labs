<?php

namespace Tests\Feature\Mitra;

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use App\Services\Cms\DasborData;
use App\Services\Mitra\Pendapatan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Admin\Cms\CmsTestCase;

class WorkspaceTest extends CmsTestCase
{
    private User $a;

    private User $b;

    protected function setUp(): void
    {
        parent::setUp();
        $this->a = $this->mitra('Mitra A');
        $this->b = $this->mitra('Mitra B Rahasia');
    }

    /** Permintaan dari halaman Inertia yang lama */
    private function inertia(array $h = []): array
    {
        return $h + ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request())];
    }

    private function aksi(string $nama, array $isi, ?User $oleh = null, ?string $kunci = null): TestResponse
    {
        return $this->actingAs($oleh ?? $this->a)->postJson('/mitra/cms/tindakan/'.$nama, $isi + ['kunci' => $kunci ?? Str::random(20)]);
    }

    private function data(?User $u = null): TestResponse
    {
        return $this->actingAs($u ?? $this->a)->getJson('/mitra/cms/data')->assertOk();
    }

    public function test_yang_boleh_membuka_sama_dengan_halaman_lama(): void
    {
        $this->get('/mitra/dashboard')->assertRedirect(route('login'));
        $this->getJson('/mitra/cms/data')->assertUnauthorized();
        $this->postJson('/mitra/cms/tindakan/tulisan.delete')->assertUnauthorized();

        $pelamar = $this->akun('Pelamar', 'user');
        DB::table('partners')->insert(['user_id' => $pelamar->id, 'is_verified' => false, 'created_at' => now(), 'updated_at' => now()]);
        foreach ([$this->admin, $this->tim, $this->akun('Pembaca', 'subscriber'), $pelamar] as $u) {
            foreach (['/mitra/dashboard', '/mitra/dashboard?lama=1', '/mitra/cms/data', '/mitra/articles', '/mitra/profile'] as $url) {
                $this->actingAs($u)->get($url)->assertForbidden();
            }
            $this->aksi('tulisan.delete', ['ids' => ['a1']], $u)->assertForbidden();
        }

        // Mitra yang aksesnya dicabut tetap punya perannya, jadi tetap bisa membuka tulisannya seperti sebelumnya
        $cabut = $this->mitra('Mitra Dicabut', false);
        foreach ([$this->a, $cabut] as $u) {
            $this->actingAs($u)->get('/mitra/dashboard')->assertOk()->assertViewIs('mitra-cms.dashboard');
            $this->actingAs($u)->get('/mitra/dashboard?lama=1')->assertOk()->assertInertia(fn ($p) => $p->component('Mitra/Dashboard'));
        }
        $this->data($cabut)->assertJsonPath('profil.aktif', false);
        $this->data()->assertJsonPath('profil.aktif', true)->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_setelan_mati_mengembalikan_semua_halaman_lama(): void
    {
        config(['cms.mitra_baru' => false]);
        foreach (['/mitra/dashboard' => 'Mitra/Dashboard', '/mitra/articles' => 'Mitra/Articles/Index', '/mitra/researches' => 'Mitra/Researches/Index', '/mitra/profile' => 'Mitra/Profile'] as $url => $hal) {
            $this->actingAs($this->a)->get($url)->assertOk()->assertInertia(fn ($p) => $p->component($hal));
        }
    }

    public function test_alamat_lama_menuju_halaman_baru_dan_lama_1_tetap_membuka_yang_lama(): void
    {
        $this->actingAs($this->a)->get('/dashboard')->assertRedirect(route('mitra.dashboard'));
        foreach (['articles' => ['#tulisan-artikel', 'Mitra/Articles/Index'], 'researches' => ['#tulisan-riset', 'Mitra/Researches/Index'], 'profile' => ['#profil', 'Mitra/Profile']] as $url => [$ke, $hal]) {
            $this->get("/mitra/$url")->assertRedirect(route('mitra.dashboard').$ke);
            $this->get("/mitra/$url", $this->inertia())->assertStatus(409)->assertHeader('X-Inertia-Location', route('mitra.dashboard').$ke);
            $this->get("/mitra/$url?lama=1")->assertOk()->assertInertia(fn ($p) => $p->component($hal));
        }
        // Mencari dan ganti halaman di daftar lama tidak dilempar ke yang baru
        $this->get('/mitra/articles?search=x', $this->inertia(['Referer' => url('/mitra/articles?lama=1')]))->assertOk();
        $this->get('/mitra/dashboard', $this->inertia())->assertStatus(409);
        $this->get('/mitra/articles/create')->assertRedirect(route('mitra.cms.tulis').'#artikel/baru');
        $this->get('/mitra/articles/create?lama=1')->assertOk()->assertInertia(fn ($p) => $p->component('Mitra/Articles/CreateEdit'));
    }

    public function test_pesan_dari_editor_lama_sampai_di_halaman_baru_sekali_saja(): void
    {
        $this->actingAs($this->a)->post('/mitra/articles', ['title' => 'Tulisan baru', 'status' => 'draft'])->assertRedirect(route('mitra.articles.index'));
        $this->get('/mitra/articles', $this->inertia())->assertStatus(409);
        $this->get('/mitra/dashboard')->assertOk()->assertViewHas('cms', fn ($c) => $c['pesan'] === 'Artikel berhasil disimpan sebagai Draft.');
        $this->get('/mitra/dashboard')->assertOk()->assertViewHas('cms', fn ($c) => $c['pesan'] === null);
    }

    public function test_data_cuma_berisi_milik_sendiri(): void
    {
        $sendiri = $this->artikel(['user_id' => $this->a->id, 'title' => 'Punya A', 'status' => 'rejected', 'rejection_reason' => "Baris satu\nBaris dua"]);
        $this->riset(['author_id' => $this->a->id, 'title' => 'Riset A', 'status' => 'pending_approval']);
        $jadwal = $this->riset(['author_id' => $this->a->id, 'status' => 'scheduled', 'scheduled_at' => now()->addDays(2)->setTime(9, 0)]);
        $orang = $this->artikel(['user_id' => $this->b->id, 'title' => 'Judul punya B']);
        $this->riset(['author_id' => $this->b->id, 'title' => 'Riset punya B']);
        $this->artikel(['title' => 'Judul punya tim']);
        DB::table('partners')->where('user_id', $this->b->id)->update(['bank_account_number' => '987654321']);
        foreach ([[$sendiri, null, 3], [$sendiri, $this->admin->id, 2], [$orang, null, 7]] as [$id, $u, $n]) {
            for ($i = 0; $i < $n; $i++) {
                DB::table('article_view_logs')->insert(['article_id' => $id, 'user_id' => $u, 'ip_address' => "10.0.0.$i", 'created_at' => now()]);
            }
        }
        DB::table('article_view_logs')->insert(['article_id' => $sendiri, 'ip_address' => '10.0.1.1', 'created_at' => now()->subDays(500)]);

        $r = $this->data();
        $t = collect($r->json('tulisan'))->keyBy('id');
        $this->assertCount(3, $t);
        $x = $t["a$sendiri"];
        $this->assertSame(['ditolak', "Baris satu\nBaris dua", null, 4], [$x['status'], $x['catatan'], $x['url'], $x['tayang']]);
        $this->assertSame([DasborData::T => 3], $x['hari']);
        $this->assertSame(['jadwal', DasborData::T + 2, '09.00'], [$t["r$jadwal"]['status'], $t["r$jadwal"]['day'], $t["r$jadwal"]['jam']]);

        $isi = $r->getContent().$this->get('/mitra/dashboard')->getContent();
        foreach (['punya B', 'punya tim', 'Rahasia', '987654321', $this->b->email, $this->b->id, $this->admin->email, $this->tim->email, '/admin/'] as $bocor) {
            $this->assertStringNotContainsString($bocor, $isi);
        }
    }

    public function test_tahan_akun_kosong_dan_baris_yang_kolomnya_kosong(): void
    {
        $this->data()->assertJsonPath('tulisan', [])->assertJsonCount(2, 'pendapatan');

        $w = ['created_at' => null, 'updated_at' => null];
        foreach (['published', 'draft', 'pending', 'scheduled', 'rejected', 'entah'] as $s) {
            DB::table('articles')->insert(['user_id' => $this->a->id, 'title' => '', 'slug' => "a-$s", 'author' => '', 'status' => $s] + $w);
            DB::table('research')->insert(['author_id' => $this->a->id, 'title' => 'x', 'slug' => null, 'status' => $s, 'date' => 'bukan tanggal'] + $w);
        }
        DB::table('partners')->where('user_id', $this->a->id)->update(['certification' => null, 'specializations' => null, 'bank_name' => null]);
        $t = collect($this->data()->assertJsonPath('profil.spesialisasi', '')->json('tulisan'));
        $this->assertCount(12, $t);
        $this->assertTrue($t->every(fn ($x) => is_int($x['day']) && $x['judul'] !== '' && in_array($x['status'], ['terbit', 'draft', 'pending', 'jadwal', 'ditolak'])));

        DB::table('partners')->where('user_id', $this->a->id)->delete();
        $this->data()->assertJsonPath('profil', null);
        $this->actingAs($this->a)->get('/mitra/dashboard')->assertOk();
    }

    public function test_menghapus_satu_dan_banyak(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('articles-covers/a.webp', 'x');
        $a = $this->artikel(['user_id' => $this->a->id, 'cover_image' => '/storage/articles-covers/a.webp']);
        $a2 = $this->artikel(['user_id' => $this->a->id]);
        $r = $this->riset(['author_id' => $this->a->id]);
        $satu = $this->aksi('tulisan.delete', ['ids' => ["a$a"]], null, 'kunci-yang-sama')->assertOk();
        $this->assertDatabaseMissing('articles', ['id' => $a]);
        Storage::disk('public')->assertMissing('articles-covers/a.webp');
        $this->aksi('tulisan.delete', ['ids' => ["a$a"]], null, 'kunci-yang-sama')->assertOk()->assertJson(['ref' => $satu->json('ref')]);
        $this->aksi('tulisan.delete', ['ids' => ["a$a"]])->assertStatus(409);

        $this->aksi('tulisan.delete', ['ids' => ["a$a2", "r$r"]])->assertOk();
        $this->assertDatabaseMissing('articles', ['id' => $a2]);
        $this->assertDatabaseMissing('research', ['id' => $r]);
        $this->assertDatabaseCount('activity_logs', 2);
        foreach ([[], ['ids' => []], ['ids' => 'a1'], ['ids' => ['x1']], ['ids' => ['n1']], ['ids' => ['a1 or 1']]] as $isi) {
            $this->aksi('tulisan.delete', $isi)->assertStatus(422);
        }
        $this->aksi('tulisan.delete', ['ids' => ['a1'], 'kunci' => 'x'])->assertStatus(422);
        $this->aksi('tulisan.publish', ['ids' => ['a1']])->assertNotFound();
    }

    public function test_tulisan_orang_lain_ditolak_dan_nggak_ada_yang_ikut_terhapus(): void
    {
        $a = $this->artikel(['user_id' => $this->a->id]);
        $orang = $this->artikel(['user_id' => $this->b->id]);
        $riset = $this->riset(['author_id' => $this->b->id]);
        foreach ([["a$orang"], ["r$riset"], ["a$a", "a$orang"], ["a$a", "r$riset"]] as $ids) {
            $this->aksi('tulisan.delete', ['ids' => $ids])->assertForbidden();
        }
        $this->aksi('artikel.pilihan', ['id' => "a$orang", 'pilihan' => true])->assertForbidden();
        $this->assertDatabaseHas('articles', ['id' => $a]);
        $this->assertDatabaseHas('articles', ['id' => $orang, 'badge' => null]);
        $this->assertDatabaseHas('research', ['id' => $riset]);
        $this->assertDatabaseCount('cms_actions', 0);
    }

    public function test_pilihan_editor_berperilaku_sama_dengan_tombol_lama(): void
    {
        $a = $this->artikel(['user_id' => $this->a->id]);
        $badge = fn () => DB::table('articles')->where('id', $a)->value('badge');
        $this->aksi('artikel.pilihan', ['id' => "a$a", 'pilihan' => true])->assertOk();
        $this->assertSame('Pilihan Editor', $badge());
        // Layar yang ketinggalan tidak membaliknya
        $this->aksi('artikel.pilihan', ['id' => "a$a", 'pilihan' => true])->assertOk();
        $this->assertSame('Pilihan Editor', $badge());
        DB::table('articles')->where('id', $a)->update(['badge' => 'Deep Dive']);
        $this->aksi('artikel.pilihan', ['id' => "a$a", 'pilihan' => false])->assertOk();
        $this->assertNull($badge());
        $this->assertSame('published', DB::table('articles')->where('id', $a)->value('status'));
        $this->aksi('artikel.pilihan', ['id' => 'r1', 'pilihan' => true])->assertStatus(422);
        $this->aksi('artikel.pilihan', ['id' => "a$a"])->assertStatus(422);
        // Rute lama tetap jalan
        $this->actingAs($this->a)->patch("/mitra/articles/$a/toggle-editor-pick")->assertRedirect();
        $this->assertSame('Pilihan Editor', $badge());
    }

    public function test_kartu_pendapatan_memakai_catatan_lama_selama_honor_baru_belum_ada(): void
    {
        if (Pendapatan::honorBaru()) {
            $this->markTestSkipped('Honor per tulisan sudah terpasang, kartunya memakai RekapHonor.');
        }
        $profil = (string) Str::uuid();
        DB::table('partner_profiles')->insert(['id' => $profil, 'user_id' => $this->a->id, 'display_name' => 'Mitra A', 'created_at' => now(), 'updated_at' => now()]);
        foreach ([[now()->startOfMonth(), 150000], [now()->subMonthNoOverflow()->startOfMonth(), 50000]] as [$bulan, $n]) {
            DB::table('partner_payout_periods')->insert(['id' => $p = (string) Str::uuid(), 'period_month' => $bulan->toDateString(), 'created_at' => now(), 'updated_at' => now()]);
            DB::table('partner_payouts')->insert(['id' => (string) Str::uuid(), 'partner_id' => $profil, 'payout_period_id' => $p, 'payout_amount' => $n, 'created_at' => now(), 'updated_at' => now()]);
        }
        $this->data()->assertJsonPath('pendapatan.0.v', 150000)->assertJsonPath('pendapatan.1.v', 200000);
        $this->data($this->b)->assertJsonPath('pendapatan.0.v', 0)->assertJsonPath('pendapatan.1.v', 0);
        $this->get('/mitra/dashboard?lama=1')->assertInertia(fn ($p) => $p->where('monthlyIncome', 0));
        $this->actingAs($this->a)->get('/mitra/dashboard')->assertViewHas('cms', fn ($c) => $c['rute']['honor'] === null);
    }
}

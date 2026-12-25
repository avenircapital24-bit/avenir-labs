<?php

namespace Tests\Feature\Admin\Cms;

use Illuminate\Support\Facades\DB;

class HakAksesTest extends CmsTestCase
{
    public function test_hanya_admin_dan_tim_internal_yang_bisa_membuka(): void
    {
        foreach (['/admin/dashboard', '/admin/tulis', '/admin/cms/data', '/admin/cms/menu/news'] as $url) {
            auth()->logout();
            str_starts_with($url, '/admin/cms/') ? $this->get($url)->assertUnauthorized() : $this->get($url)->assertRedirect(route('login'));
            $this->actingAs($this->akun('Pembaca', 'subscriber'))->get($url)->assertForbidden();
            $this->actingAs($this->mitra('Mitra '.$url))->get($url)->assertForbidden();
            $this->actingAs($this->admin)->get($url)->assertOk();
            $this->actingAs($this->tim)->get($url)->assertOk();
        }
    }

    public function test_tim_internal_tidak_menerima_data_member_dan_pembayaran(): void
    {
        $u = $this->akun('Budi Rahasia', 'subscriber');
        $this->transfer($u);
        $isi = $this->actingAs($this->tim)->getJson('/admin/cms/data')->assertOk()->getContent();
        $this->assertStringNotContainsString('Budi Rahasia', $isi);
        $this->assertStringNotContainsString($u->email, $isi);
        foreach (['members', 'akunLain', 'pendings', 'pool', 'log', 'budget'] as $k) {
            $this->assertArrayNotHasKey($k, json_decode($isi, true));
        }
        foreach (['pembayaran', 'mitra', 'tim', 'emiten', 'kurs', 'setting', 'member', 'emitenisi'] as $menu) {
            $this->getJson('/admin/cms/menu/'.$menu)->assertForbidden();
        }
    }

    public function test_tindakan_khusus_admin_ditolak_buat_tim_internal(): void
    {
        $aksi = ['payment.verify', 'payment.reject', 'member.remind', 'account.update', 'package.update', 'promo.extend', 'promo.keep', 'target.set', 'pool.approve', 'pool.budget', 'emiten.create', 'emiten.update', 'emiten.import', 'emiten.delete', 'rate.create', 'rate.update', 'mitra.approve', 'mitra.revoke', 'mitra.update', 'mitra.delete', 'team.create', 'team.update', 'tim.delete', 'setting.update', 'setting.bank', 'setting.maintenance', 'page.update', 'account.active', 'account.role', 'member.delete', 'emiten.lengkap', 'emiten.kait', 'emiten.ai'];
        foreach ($aksi as $a) {
            $this->lakukan($a, [], $this->tim)->assertForbidden();
            $this->lakukan($a.'.undo', ['ref' => 1], $this->tim)->assertForbidden();
        }
        $this->lakukan('entah.apa')->assertNotFound();
    }

    public function test_tim_internal_cuma_bisa_mengubah_beritanya_sendiri(): void
    {
        $punyaAdmin = $this->berita();
        $sendiri = $this->berita(['author_id' => $this->tim->id]);
        $this->lakukan('news.status', ['ids' => [$punyaAdmin], 'status' => 'draft'], $this->tim)->assertForbidden();
        $this->lakukan('news.delete', ['ids' => [$punyaAdmin]], $this->tim)->assertForbidden();
        $this->actingAs($this->tim)->getJson('/admin/cms/isi/news/'.$punyaAdmin)->assertForbidden();
        $this->lakukan('news.status', ['ids' => [$sendiri], 'status' => 'draft'], $this->tim)->assertOk();
        $isi = ['title' => 'Diubah tim', 'content' => '<p>x</p>', 'status' => 'published', 'seo_manual' => '[]'];
        $this->getJson('/admin/cms/tulisan/news/'.$punyaAdmin)->assertForbidden();
        $this->postJson('/admin/cms/tulisan/news', $isi + ['id' => $punyaAdmin])->assertForbidden();
        $this->getJson('/admin/cms/tulisan/news/'.$sendiri)->assertOk();
        $this->postJson('/admin/cms/tulisan/news', $isi + ['id' => $sendiri])->assertOk();
        $this->assertDatabaseHas('news', ['id' => $sendiri, 'title' => 'Diubah tim']);
        $this->assertDatabaseMissing('news', ['id' => $punyaAdmin, 'title' => 'Diubah tim']);
        $this->assertDatabaseHas('news', ['id' => $punyaAdmin, 'status' => 'published']);
    }

    public function test_tampilan_lama_kembali_kalau_dimatikan(): void
    {
        config(['cms.admin_baru' => false]);
        $this->actingAs($this->admin)->get('/admin/dashboard')->assertOk()->assertInertia(fn ($p) => $p->component('Admin/Dashboard'));
        $this->get('/admin/articles/create')->assertOk();
    }

    public function test_tombol_lama_membuka_editor_baru(): void
    {
        $id = $this->artikel();
        $this->actingAs($this->admin)->get("/admin/articles/$id/edit")->assertRedirect(route('admin.cms.tulis').'#artikel/'.$id);
        $this->get("/admin/articles/$id/edit?lama=1")->assertOk();
        $this->get('/admin/dashboard', ['X-Inertia' => 'true'])->assertStatus(409)->assertHeader('X-Inertia-Location');
    }

    public function test_alamat_admin_lama_membuka_dashboard_baru(): void
    {
        $baru = route('admin.dashboard');
        $tim = ['dashboard-lama' => '', 'articles' => '#kelola-artikel', 'katalog-riset' => '#kelola-katalog', 'news' => '#kelola-news', 'idx-financial-reports' => '#kelola-lapkeu', 'master-stock' => '#kelola-master', 'ai-usage' => '#kelola-ai', 'mcp-connector' => '#kelola-mcp', 'email-blasts' => '#kelola-email'];
        $admin = ['emitens' => '#kelola-emiten', 'payments' => '#kelola-pembayaran', 'packages' => '#member-paket', 'users' => '#member-daftar', 'mitra' => '#kelola-mitra', 'pool' => '#konten-penulis',
            'tim-internal' => '#kelola-tim', 'exchange-rates' => '#kelola-kurs', 'settings' => '#kelola-setting', 'activity-logs' => '#sistem-log', 'ai-logs' => '#kelola-ai-audit', 'pages' => '#kelola-setting-halaman', 'notifications' => '#kelola-notifikasi'];

        foreach ($tim as $lama => $ke) {
            $this->actingAs($this->tim)->get("/admin/$lama")->assertRedirect($baru.$ke);
        }
        $v = $this->actingAs($this->admin)->get('/admin/articles?lama=1')->assertOk()->inertiaPage()['version'];
        foreach ($tim + $admin as $lama => $ke) {
            $this->actingAs($this->admin)->get("/admin/$lama")->assertRedirect($baru.$ke);
            $this->get("/admin/$lama", ['X-Inertia' => 'true', 'X-Inertia-Version' => $v])->assertStatus(409)->assertHeader('X-Inertia-Location', $baru.$ke);
            $this->get("/admin/$lama?lama=1")->assertOk();
        }
        foreach (array_keys($admin) as $lama) {
            $this->actingAs($this->tim)->get("/admin/$lama")->assertForbidden();
        }
    }

    public function test_alamat_rincian_yang_lama_membuka_panel_yang_sama(): void
    {
        $baru = route('admin.dashboard');
        $e = DB::table('tickers')->insertGetId(['symbol' => 'BBRI', 'company_name' => 'BRI', 'sector' => 'Financials', 'created_at' => now(), 'updated_at' => now()]);
        $p = DB::table('pages')->insertGetId(['title' => 'Tentang', 'slug' => 'tentang-uji', 'created_at' => now(), 'updated_at' => now()]);
        [$a, $r, $b] = [$this->artikel(), $this->riset(), $this->berita()];
        $tim = ["articles/$a" => "#kelola-artikel-$a", "katalog-riset/$r" => "#kelola-katalog-$r", "news/$b" => "#kelola-news-$b"];
        $admin = ['emitens/create' => '#kelola-emiten-isibaru', "emitens/$e/edit" => "#kelola-emiten-isi$e", "emitens/$e" => "#kelola-emiten-lihat$e", 'pages/create' => '#kelola-setting-halamanbaru', "pages/$p/edit" => "#kelola-setting-halaman$p", "pages/$p" => "#kelola-setting-halaman$p"];
        foreach ($tim + $admin as $lama => $ke) {
            $this->actingAs($this->admin)->get("/admin/$lama")->assertRedirect($baru.$ke);
        }
        foreach ($tim as $lama => $ke) {
            $this->actingAs($this->tim)->get("/admin/$lama")->assertRedirect($baru.$ke);
        }
        foreach (array_keys($admin) as $lama) {
            $this->actingAs($this->tim)->get("/admin/$lama")->assertForbidden();
        }
        foreach (['emitens/create', "emitens/$e/edit", "pages/$p/edit"] as $lama) {
            $this->actingAs($this->admin)->get("/admin/$lama?lama=1")->assertOk();
        }
    }

    public function test_halaman_lama_yang_sengaja_dibuka_tetap_bisa_dipakai(): void
    {
        $v = $this->actingAs($this->admin)->get('/admin/articles?lama=1')->assertOk()->inertiaPage()['version'];
        $inertia = ['X-Inertia' => 'true', 'X-Inertia-Version' => $v];
        $this->get('/admin/articles?page=2', $inertia + ['referer' => url('/admin/articles?lama=1')])->assertOk();
        $this->get('/admin/articles', $inertia + ['referer' => url('/admin/news?lama=1')])->assertStatus(409);

        config(['cms.admin_baru' => false]);
        $this->get('/admin/articles')->assertOk();
        $this->get('/admin/dashboard-lama')->assertOk();
    }
}

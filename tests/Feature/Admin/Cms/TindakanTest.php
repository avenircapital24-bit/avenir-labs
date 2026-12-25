<?php

namespace Tests\Feature\Admin\Cms;

use App\Models\User;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

class TindakanTest extends CmsTestCase
{
    public function test_menerima_transfer_mengaktifkan_akses_dan_kunci_yang_sama_tidak_diproses_dua_kali(): void
    {
        $u = $this->akun('Member Baru', 'user');
        $id = $this->transfer($u);
        $satu = $this->lakukan('payment.verify', ['id' => $id], null, 'kunci-yang-sama')->assertOk()->assertJson(['urung' => false]);
        $habis = DB::table('user_profiles')->where('user_id', $u->id)->value('subscription_ends_at');
        $this->assertNotNull($habis);
        $this->lakukan('payment.verify', ['id' => $id], null, 'kunci-yang-sama')->assertOk()->assertJson(['ref' => $satu->json('ref')]);
        $this->lakukan('payment.verify', ['id' => $id])->assertStatus(409);
        $this->assertSame($habis, DB::table('user_profiles')->where('user_id', $u->id)->value('subscription_ends_at'));
        $this->assertDatabaseHas('payment_submissions', ['id' => $id, 'status' => 'verified']);
        $this->assertDatabaseHas('activity_logs', ['action' => 'cms.payment.verify', 'user_id' => $this->admin->id]);
        $this->lakukan('payment.verify.undo', ['ref' => $satu->json('ref')])->assertStatus(409);
    }

    public function test_menolak_transfer_wajib_alasan(): void
    {
        $id = $this->transfer($this->akun('Member', 'user'));
        $this->lakukan('payment.reject', ['id' => $id])->assertStatus(422);
        $this->assertDatabaseHas('payment_submissions', ['id' => $id, 'status' => 'pending']);
        $this->lakukan('payment.reject', ['id' => $id, 'alasan' => 'Bukti kabur'])->assertOk();
        $this->assertDatabaseHas('payment_submissions', ['id' => $id, 'status' => 'rejected', 'admin_notes' => 'Bukti kabur']);
    }

    public function test_tindakan_yang_bisa_dibatalkan_kembali_persis_seperti_semula(): void
    {
        $besok = now()->addDay()->toDateString();
        $a = $this->artikel(['status' => 'pending_approval', 'published_at' => null]);
        $r = $this->riset(['status' => 'pending_approval']);
        $terbit = $this->artikel(['badge' => 'Insight']);
        $b = $this->berita();
        $u = $this->akun('Member', 'subscriber', ['phone_number' => '081', 'subscription_ends_at' => now()->addDays(3)]);
        $this->paket('pro_bulan');
        DB::table('master_stocks')->insert(['code' => 'BBRI', 'name' => 'Bank Rakyat', 'sector' => 'Financials']);
        $t = DB::table('tickers')->insertGetId(['symbol' => 'BBRI', 'company_name' => 'BRI', 'sector' => 'Financials', 'created_at' => now(), 'updated_at' => now()]);
        $lap = DB::table('idx_financial_reports')->insertGetId(['ticker' => 'BBRI', 'emiten_name' => 'BRI', 'year' => '2026', 'period' => 'TW3', 'is_read' => false]);
        $this->mitra('Mitra');
        $m = DB::table('partners')->value('id');

        $this->bolakBalik('article.approve', ['id' => "a$a", 'tanggal' => now()->toDateString()], 'articles', ['id' => $a], ['status' => 'published']);
        $this->bolakBalik('article.approve', ['id' => "a$a", 'tanggal' => $besok], 'articles', ['id' => $a], ['status' => 'scheduled', 'published_at' => $besok.' 09:00:00']);
        $this->bolakBalik('article.approve', ['id' => "r$r", 'tanggal' => $besok], 'research', ['id' => $r], ['status' => 'scheduled', 'scheduled_at' => $besok.' 09:00:00']);
        $this->bolakBalik('article.publish', ['id' => "r$r"], 'research', ['id' => $r], ['status' => 'published']);
        $this->bolakBalik('article.quick', ['id' => "a$terbit", 'cat' => 'Makro & Ekonomi', 'lencana' => 'Deep Dive'], 'articles', ['id' => $terbit], ['category' => 'Makro & Ekonomi', 'badge' => 'Deep Dive']);
        $this->bolakBalik('article.quick', ['id' => "r$r", 'kode' => 'tlkm', 'rek' => 'SELL', 'tipe' => 'Equity Research'], 'research', ['id' => $r], ['ticker' => 'TLKM', 'recommendation' => 'SELL']);
        $this->bolakBalik('news.status', ['ids' => [$b], 'status' => 'draft'], 'news', ['id' => $b], ['status' => 'draft']);
        $this->bolakBalik('news.feature', ['id' => $b, 'utama' => true], 'news', ['id' => $b], ['is_featured' => 1]);
        $this->bolakBalik('account.update', ['id' => $u->id, 'hp' => '0899', 'aktif' => true], 'user_profiles', ['user_id' => $u->id], ['phone_number' => '0899']);
        $this->bolakBalik('member.remind', ['ids' => [$u->id]], 'cms_reminders', ['user_id' => $u->id], ['oleh' => $this->admin->id]);
        $this->bolakBalik('package.update', ['id' => 'pro_bulan', 'name' => 'Pro', 'price' => 300000, 'days' => 31, 'off' => 10, 'promo' => $besok, 'tampil' => true], 'subscription_packages', ['id' => 'pro_bulan'], ['name' => 'Pro', 'price' => 300000, 'duration_days' => 31]);
        $this->bolakBalik('promo.extend', ['paket' => ['pro_bulan'], 'sampai' => $besok], 'subscription_packages', ['id' => 'pro_bulan'], ['discount_end_at' => $besok.' 23:59:59']);
        $this->bolakBalik('target.set', ['nilai' => 50000000], 'settings', ['key' => 'cms_target_mrr'], ['value' => '50000000']);
        config(['cms.honor_pedoman' => false]);
        $this->bolakBalik('pool.budget', ['bl' => 1, 'th' => 2027, 'total' => 5000000, 'catatan' => 'x'], 'pool_config', ['period_year' => 2027, 'period_month' => 1], ['pool_budget_idr' => 5000000]);
        $this->bolakBalik('lapkeu.read', ['ids' => [$lap], 'dibaca' => true], 'idx_financial_reports', ['id' => $lap], ['is_read' => 1]);
        $this->bolakBalik('master.update', ['id' => 'BBRI', 'nama' => 'Bank Rakyat Indonesia', 'sektor' => 'Financials', 'sub' => 'Bank'], 'master_stocks', ['code' => 'BBRI'], ['name' => 'Bank Rakyat Indonesia']);
        $this->bolakBalik('emiten.update', ['id' => $t, 'kode' => 'BBRI', 'nama' => 'Bank Rakyat Indonesia', 'sektor' => 'Financials', 'rek' => 'BUY', 'profil' => 'P', 'risiko' => 'R'], 'tickers', ['id' => $t], ['company_name' => 'Bank Rakyat Indonesia', 'recommendation' => 'BUY']);
        $this->bolakBalik('emiten.create', ['kode' => 'TLKM', 'nama' => 'Telkom', 'sektor' => '', 'rek' => '', 'profil' => '', 'risiko' => ''], 'tickers', ['symbol' => 'TLKM'], ['company_name' => 'Telkom']);
        $this->bolakBalik('rate.create', ['k' => 3, 'th' => 2026, 'tutup' => 16500, 'rata' => 16400, 'sumber' => 'Manual (Admin)'], 'exchange_rates', ['year' => 2026, 'quarter' => 3], ['rate_closing' => 16500]);
        $this->bolakBalik('mitra.update', ['id' => $m, 'sertifikasi' => 'CFA', 'spesialis' => 'Energy, Bank', 'link' => '', 'bank' => 'Bank B', 'norek' => '111', 'atasnama' => 'B', 'hp' => '08', 'jabatan' => 'Partner'], 'partners', ['id' => $m], ['certification' => 'CFA', 'bank_account_number' => '111']);
        $this->bolakBalik('setting.update', ['site_name' => 'Nama Baru'], 'settings', ['key' => 'site_name'], ['value' => 'Nama Baru']);
        $this->bolakBalik('setting.bank', ['rekening' => '123456 A.N AVENIR'], 'settings', ['key' => 'bank_account_info'], ['value' => '123456 A.N AVENIR']);
        $this->bolakBalik('setting.maintenance', ['id' => 'maint_home', 'tutup' => true], 'settings', ['key' => 'maint_home'], ['value' => '1']);
    }

    public function test_pembatalan_ditolak_kalau_datanya_sudah_diubah_lagi_atau_milik_orang_lain(): void
    {
        $a = $this->artikel();
        $ref = $this->lakukan('article.quick', ['id' => "a$a", 'cat' => 'Satu', 'lencana' => ''])->json('ref');
        $this->lakukan('article.quick.undo', ['ref' => $ref], $this->tim)->assertStatus(409);
        DB::table('articles')->where('id', $a)->update(['category' => 'Dua']);
        $this->lakukan('article.quick.undo', ['ref' => $ref])->assertStatus(409);
        $this->assertDatabaseHas('articles', ['id' => $a, 'category' => 'Dua']);
    }

    public function test_tulisan_yang_sudah_diproses_tidak_bisa_disetujui_dua_kali(): void
    {
        $a = $this->artikel(['status' => 'pending_approval', 'published_at' => null]);
        $isi = ['id' => "a$a", 'tanggal' => now()->toDateString()];
        $this->lakukan('article.approve', $isi)->assertOk();
        $this->lakukan('article.approve', $isi)->assertStatus(409);
        $this->lakukan('article.return', ['id' => "a$a", 'alasan' => 'x'])->assertStatus(409);
    }

    public function test_batal_jadwal_mengembalikan_status_sesuai_penulisnya(): void
    {
        $m = $this->mitra('Mitra');
        $punyaMitra = $this->artikel(['user_id' => $m->id, 'status' => 'scheduled', 'published_at' => now()->addDays(2)]);
        $punyaAdmin = $this->riset(['status' => 'scheduled', 'scheduled_at' => now()->addDays(2)]);
        $this->lakukan('article.unschedule', ['id' => "a$punyaMitra"])->assertOk()->assertJson(['status' => 'pending']);
        $this->lakukan('article.unschedule', ['id' => "r$punyaAdmin"])->assertOk()->assertJson(['status' => 'draft']);
        $this->assertDatabaseHas('articles', ['id' => $punyaMitra, 'status' => 'pending_approval', 'published_at' => null]);
    }

    public function test_ganti_cover_dari_edit_cepat(): void
    {
        Storage::fake('public');
        $a = $this->artikel(['cover_image' => '/storage/lama.webp']);
        $r = $this->actingAs($this->admin)->post('/admin/cms/tindakan/article.quick', ['kunci' => 'kunci-cover', 'id' => "a$a", 'cat' => 'Edukasi', 'lencana' => '', 'cover' => UploadedFile::fake()->create('c.png', 20, 'image/png')], ['Accept' => 'application/json'])->assertOk();
        $this->assertSame($r->json('cover'), DB::table('articles')->where('id', $a)->value('cover_image'));
        Storage::disk('public')->assertExists(substr($r->json('cover'), 9));
    }

    public function test_menghapus_tulisan_berita_dan_data(): void
    {
        [$a, $r, $b] = [$this->artikel(), $this->riset(), $this->berita()];
        $this->lakukan('artikel.delete', ['ids' => ["r$r"]])->assertStatus(422);
        $this->lakukan('artikel.delete', ['ids' => ["a$a"]])->assertOk()->assertJson(['urung' => false]);
        $this->lakukan('katalog.delete', ['ids' => ["r$r"]])->assertOk();
        $this->lakukan('news.delete', ['ids' => [$b]])->assertOk();
        $this->assertDatabaseMissing('articles', ['id' => $a]);
        $this->assertDatabaseMissing('research', ['id' => $r]);
        $this->assertDatabaseMissing('news', ['id' => $b]);
    }

    public function test_akun_tim_dan_penjagaan_admin_terakhir(): void
    {
        $isi = ['nama' => 'Orang Baru', 'email' => 'Baru@Contoh.test', 'jabatan' => 'Analis', 'peran' => 'tim_internal', 'sandi' => 'rahasia-uji'];
        $id = $this->lakukan('team.create', $isi)->assertOk()->json('id');
        $this->assertTrue(User::find($id)->hasRole('tim_internal'));
        $this->assertDatabaseMissing('activity_logs', ['description' => 'rahasia-uji']);
        $this->lakukan('team.create', $isi)->assertStatus(422)->assertJson(['pesan' => 'Email ini sudah dipakai.']);
        $this->lakukan('team.update', ['id' => $id, 'nama' => 'Orang Lama', 'email' => 'baru@contoh.test', 'jabatan' => '', 'peran' => 'editor'])->assertOk();
        $this->assertSame(['editor'], User::find($id)->getRoleNames()->all());
        $this->lakukan('team.update', ['id' => $this->admin->id, 'nama' => 'A', 'email' => $this->admin->email, 'peran' => 'editor'])->assertStatus(409);
        $this->lakukan('tim.delete', ['ids' => [$this->admin->id]])->assertStatus(409);
        $this->lakukan('team.update', ['id' => $this->akun('Member', 'subscriber')->id, 'nama' => 'A', 'email' => 'a@b.test', 'peran' => 'admin'])->assertNotFound();
        $this->lakukan('tim.delete', ['ids' => [$id]])->assertOk();
        $this->assertDatabaseMissing('users', ['id' => $id]);
    }

    public function test_setelan_lain_dan_kunci_api_tidak_ikut_berubah(): void
    {
        DB::table('settings')->insert(['key' => 'openrouter_api_key', 'value' => 'KUNCI-UJI', 'type' => 'string']);
        $this->lakukan('setting.update', ['openrouter_api_key' => 'x', 'site_name' => 'Baru'])->assertOk();
        $this->assertDatabaseHas('settings', ['key' => 'openrouter_api_key', 'value' => 'KUNCI-UJI']);
        $this->assertStringNotContainsString('KUNCI-UJI', $this->getJson('/admin/cms/menu/setting')->assertOk()->getContent());
    }

    public function test_tandai_semua_laporan_dibaca(): void
    {
        foreach (['BBRI', 'TLKM'] as $k) {
            DB::table('idx_financial_reports')->insert(['ticker' => $k, 'emiten_name' => $k, 'year' => '2026', 'period' => 'TW3', 'is_read' => false]);
        }
        $this->lakukan('lapkeu.readall', [], $this->akun('Pembaca', 'subscriber'))->assertForbidden();
        $this->lakukan('lapkeu.readall', [], $this->tim)->assertOk()->assertJson(['urung' => false]);
        $this->assertDatabaseMissing('idx_financial_reports', ['is_read' => false]);
    }

    public function test_kolom_tambahan_data_induk_cuma_berubah_kalau_dikirim(): void
    {
        DB::table('master_stocks')->insert(['code' => 'BBRI', 'name' => 'Bank Rakyat', 'sector' => 'Financials', 'is_sharia' => true, 'logo_url' => 'https://contoh.test/a.png']);
        $isi = ['id' => 'BBRI', 'nama' => 'Bank Rakyat', 'sektor' => 'Financials', 'sub' => 'Bank'];
        $this->lakukan('master.update', $isi)->assertOk();
        $this->assertDatabaseHas('master_stocks', ['code' => 'BBRI', 'is_sharia' => true, 'logo_url' => 'https://contoh.test/a.png']);
        $this->bolakBalik('master.update', $isi + ['logo' => 'https://contoh.test/b.png', 'syariah' => false, 'subkode' => 'G111', 'tutup' => '12-31', 'lk' => '30-Sep-2026'], 'master_stocks', ['code' => 'BBRI'], ['logo_url' => 'https://contoh.test/b.png', 'is_sharia' => 0, 'sub_industry_code' => 'G111', 'fiscal_year_end' => '12-31']);
        $this->lakukan('master.update', $isi + ['logo' => 'javascript:alert(1)'])->assertStatus(422);
    }

    public function test_mitra_yang_akunnya_sudah_dihapus_cuma_bisa_dilihat(): void
    {
        $id = DB::table('partners')->insertGetId(['user_id' => null, 'certification' => 'CSA', 'is_verified' => false, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($this->admin)->getJson('/admin/cms/menu/mitra')->assertOk()->assertJsonPath('rows.0.yatim', true)->assertJsonPath('rows.0.nama', 'Akun terhapus')->assertJsonPath('rows.0.kunci', '');
        $this->lakukan('mitra.approve', ['id' => $id])->assertStatus(409);
        $this->lakukan('mitra.update', ['id' => $id])->assertStatus(409);
        $this->assertDatabaseHas('partners', ['id' => $id, 'is_verified' => false]);
    }

    public function test_kurs_hari_ini_diminta_terpisah_dan_disimpan_sebentar(): void
    {
        Http::swap(new Factory);
        Http::fake(['api.frankfurter.app/*' => Http::sequence()->push([], 500)->push(['date' => now()->toDateString(), 'rates' => ['IDR' => 16300]])->whenEmpty(Http::response([], 500))]);
        $this->actingAs($this->admin)->getJson('/admin/cms/menu/kurs')->assertOk()->assertJsonMissingPath('kini');
        Http::assertNothingSent();
        $this->getJson('/admin/cms/menu/kurs?kini=1')->assertOk()->assertJsonPath('kini', null);
        $this->getJson('/admin/cms/menu/kurs?kini=1')->assertOk()->assertJsonPath('kini.n', 16300);
        $this->getJson('/admin/cms/menu/kurs?kini=1')->assertOk()->assertJsonPath('kini.n', 16300);
        Http::assertSentCount(2);
        $this->actingAs($this->tim)->getJson('/admin/cms/menu/kurs?kini=1')->assertForbidden();
    }
}

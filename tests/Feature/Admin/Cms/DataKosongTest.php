<?php

namespace Tests\Feature\Admin\Cms;

use App\Services\Cms\DasborData;
use App\Services\Cms\MenuData;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/** Data asli tidak selalu lengkap. Kolom yang boleh kosong harus benar-benar boleh kosong di semua halaman dashboard. */
class DataKosongTest extends CmsTestCase
{
    public function test_dashboard_tetap_terbuka_kalau_akun_mitra_sudah_dihapus(): void
    {
        $m = $this->mitra('Mitra lama');
        $a = $this->artikel(['user_id' => $m->id]);
        DB::table('articles')->where('id', $a)->update(['user_id' => null]);
        DB::table('partners')->where('user_id', $m->id)->update(['user_id' => null]); // yang terjadi waktu akunnya dihapus

        foreach ([$this->admin, $this->tim] as $u) {
            $r = $this->actingAs($u)->getJson('/admin/cms/data')->assertOk();
            $this->assertFalse(collect($r->json('contents'))->firstWhere('id', 'a'.$a)['mitra']);
        }
        $this->actingAs($this->admin)->getJson('/admin/cms/menu/mitra')->assertOk();
    }

    public function test_semua_halaman_tahan_baris_yang_kolomnya_kosong(): void
    {
        $w = ['created_at' => null, 'updated_at' => null];
        $uid = $this->mitra('Mitra')->id;
        foreach (['published', 'draft', 'pending', 'scheduled', 'rejected'] as $s) {
            DB::table('articles')->insert(['title' => 'x', 'slug' => "a-$s", 'author' => '', 'status' => $s] + $w);
            DB::table('research')->insert(['title' => 'x', 'slug' => null, 'status' => $s] + $w);
            DB::table('news')->insert(['title' => 'x', 'slug' => "n-$s", 'status' => $s] + $w);
        }
        DB::table('partners')->insert(['user_id' => null, 'specializations' => null, 'is_verified' => true] + $w);
        foreach (['verified', 'pending', 'rejected'] as $s) {
            DB::table('payment_submissions')->insert(['id' => (string) Str::uuid(), 'user_id' => $uid, 'paket' => 'pro_bulan', 'nominal' => 1000, 'durasi_hari' => 30, 'status' => $s] + $w);
        }
        DB::table('activity_logs')->insert(['action' => 'x', 'user_id' => null, 'description' => null] + $w);
        DB::table('idx_financial_reports')->insert(['ticker' => 'X', 'emiten_name' => 'X', 'period' => 'TW1', 'year' => '2026'] + $w);
        DB::table('tickers')->insert(['symbol' => 'XXXX.JK', 'company_name' => 'X'] + $w);
        DB::table('master_stocks')->insert(['code' => 'XXXX', 'name' => null, 'sector' => null] + $w);

        foreach ([$this->admin, $this->tim] as $u) {
            $this->actingAs($u)->getJson('/admin/cms/data')->assertOk();
        }
        foreach ([...MenuData::TIM, ...MenuData::ADMIN] as $id) {
            $this->actingAs($this->admin)->getJson("/admin/cms/menu/$id")->assertOk();
        }
        foreach (['artikel' => 'articles', 'katalog' => 'research', 'news' => 'news'] as $jenis => $tabel) {
            foreach (DB::table($tabel)->pluck('id') as $id) {
                $this->actingAs($this->admin)->getJson("/admin/cms/isi/$jenis/$id")->assertOk();
                $this->actingAs($this->admin)->getJson("/admin/cms/tulisan/$jenis/$id")->assertOk();
            }
        }
    }

    public function test_kegagalan_server_menunjukkan_tempatnya_ke_admin_saja(): void
    {
        config(['app.debug' => false]);
        Log::spy();
        $this->app->bind(DasborData::class, fn () => throw new \RuntimeException('isi rahasia'));

        $r = $this->actingAs($this->admin)->getJson('/admin/cms/data')->assertStatus(500)->assertJsonStructure(['kode']);
        $this->assertStringNotContainsString('rahasia', $r->getContent());
        $this->actingAs($this->tim)->getJson('/admin/cms/data')->assertStatus(500)->assertJsonMissingPath('kode');
    }

    /** Waktu database putus, akunnya sendiri tidak bisa dibaca. Jawabannya harus tetap JSON biasa. */
    public function test_kegagalan_server_tetap_json_kalau_akun_tidak_bisa_dibaca(): void
    {
        config(['app.debug' => false]);
        Log::spy();
        $sesi = [Auth::guard('web')->getName() => $this->admin->id];
        Schema::rename('users', 'users_x');

        $this->withSession($sesi)->getJson('/admin/cms/data')->assertStatus(500)->assertJsonStructure(['message'])->assertJsonMissingPath('kode');
    }
}

<?php

namespace Tests\Feature\Admin\Cms;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Data karangan dan jalan pintas yang dipakai semua tes dashboard dan editor admin */
abstract class CmsTestCase extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected User $tim;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        Mail::fake();
        Notification::fake();
        foreach (['admin', 'editor', 'mitra', 'subscriber', 'tim_internal', 'user'] as $r) {
            Role::findOrCreate($r, 'web');
        }
        $this->admin = $this->akun('Admin Uji', 'admin');
        $this->tim = $this->akun('Tim Uji', 'tim_internal');
    }

    protected function akun(string $nama, string $peran, array $profil = []): User
    {
        $u = User::factory()->create(['name' => $nama]);
        $u->assignRole($peran);
        DB::table('user_profiles')->updateOrInsert(['user_id' => $u->id], $profil + ['updated_at' => now()]);

        return $u;
    }

    protected function mitra(string $nama, bool $aktif = true): User
    {
        $u = $this->akun($nama, 'mitra', ['position' => 'Research Partner']);
        DB::table('partners')->insert(['user_id' => $u->id, 'certification' => 'CSA', 'specializations' => '["Energy"]', 'bank_name' => 'Bank Uji', 'bank_account_number' => '000', 'bank_account_name' => $nama, 'is_verified' => $aktif, 'created_at' => now()->subYear(), 'updated_at' => now()]);

        return $u;
    }

    protected function artikel(array $o = []): int
    {
        return DB::table('articles')->insertGetId($o + ['user_id' => $this->admin->id, 'title' => 'Artikel '.Str::random(6), 'slug' => 'artikel-'.Str::lower(Str::random(8)), 'category' => 'Edukasi', 'content' => '<p>Isi artikel.</p>', 'author' => 'Penulis', 'status' => 'published', 'published_at' => now()->subDay(), 'is_paid' => true, 'created_at' => now()->subDay(), 'updated_at' => now()->subDay()]);
    }

    protected function riset(array $o = []): int
    {
        return DB::table('research')->insertGetId($o + ['author_id' => $this->admin->id, 'title' => 'Riset '.Str::random(6), 'slug' => 'riset-'.Str::lower(Str::random(8)), 'ticker' => 'BBRI', 'sector' => 'Financials', 'recommendation' => 'BUY', 'content' => '<p>Isi riset.</p>', 'format_type' => 'html', 'is_premium' => true, 'status' => 'published', 'created_at' => now()->subDay(), 'updated_at' => now()->subDay()]);
    }

    protected function berita(array $o = []): int
    {
        return DB::table('news')->insertGetId($o + ['title' => 'Berita '.Str::random(6), 'slug' => 'berita-'.Str::lower(Str::random(8)), 'category' => 'Market', 'content' => '<p>Isi.</p>', 'sentiment' => 'neutral', 'status' => 'published', 'published_at' => now()->subDay(), 'author_id' => $this->admin->id, 'created_at' => now()->subDay(), 'updated_at' => now()->subDay()]);
    }

    protected function paket(string $id = 'pro_bulan', array $o = []): string
    {
        DB::table('subscription_packages')->updateOrInsert(['id' => $id], $o + ['name' => 'Pro Bulanan', 'price' => 249000, 'period_text' => '/ bulan', 'duration_days' => 30, 'special_bg' => false, 'image_path' => '', 'discount_percent' => 0, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    protected function transfer(User $u, array $o = []): string
    {
        $id = (string) Str::uuid();
        DB::table('payment_submissions')->insert($o + ['id' => $id, 'user_id' => $u->id, 'paket' => $this->paket(), 'durasi_hari' => 30, 'nominal' => 249000, 'status' => 'pending', 'submitted_at' => now()->subHours(5), 'user_email' => $u->email, 'user_nama' => $u->name, 'created_at' => now()->subHours(5), 'updated_at' => now()]);

        return $id;
    }

    protected function lakukan(string $nama, array $isi = [], ?User $oleh = null, ?string $kunci = null): TestResponse
    {
        return $this->actingAs($oleh ?? $this->admin)->postJson('/admin/cms/tindakan/'.$nama, $isi + ['kunci' => $kunci ?? Str::random(20), 'catatan_log' => 'Uji '.$nama]);
    }

    /** Menjalankan tindakan, memastikan datanya berubah, lalu membatalkannya dan memastikan datanya kembali persis seperti semula */
    protected function bolakBalik(string $nama, array $isi, string $tabel, array $where, array $harap): void
    {
        $ambil = fn () => ($r = DB::table($tabel)->where($where)->first()) ? collect((array) $r)->except('updated_at')->all() : null;
        $awal = $ambil();
        $r = $this->lakukan($nama, $isi)->assertOk()->assertJson(['urung' => true]);
        foreach ($harap as $k => $v) {
            $this->assertEquals($v, $ambil()[$k] ?? null, "$nama: $k");
        }
        $this->lakukan($nama.'.undo', ['ref' => $r->json('ref')])->assertOk();
        $this->assertEquals($awal, $ambil(), "$nama: belum kembali seperti semula");
        $this->lakukan($nama.'.undo', ['ref' => $r->json('ref')])->assertStatus(409);
    }
}

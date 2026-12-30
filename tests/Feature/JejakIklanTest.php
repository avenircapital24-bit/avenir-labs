<?php

namespace Tests\Feature;

use App\Http\Middleware\CaptureUtmAttribution;
use App\Models\SubscriptionPackage;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Database\Seeders\SubscriptionPackageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Penanda iklan harus bertahan dari halaman masuk sampai bukti bayar terkirim, juga kalau browsernya berganti. */
class JejakIklanTest extends TestCase
{
    use RefreshDatabase;

    private const IKLAN = '?utm_source=instagram&utm_medium=story&utm_campaign=brids_ownership_202612&utm_content=qa_only';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
        $this->seed(SubscriptionPackageSeeder::class);
        Notification::fake();
        Mail::fake();
    }

    public function test_utm_bertahan_dari_iklan_sampai_bukti_bayar(): void
    {
        Storage::fake('public');
        $user = $this->daftarDariIklan();
        $this->actingAs($user)->post('/langganan/trial')->assertSessionHasNoErrors();
        $this->bayar($user);

        $this->assertDatabaseHas('payment_submissions', ['user_id' => $user->id, 'utm_source' => 'instagram', 'utm_medium' => 'story', 'utm_campaign' => 'brids_ownership_202612']);
    }

    /** Link aktivasi sering terbuka di Chrome atau Safari, bukan di browser Instagram tempat orangnya mendaftar. */
    public function test_utm_dari_pendaftaran_dipakai_waktu_bayar_di_browser_lain(): void
    {
        Storage::fake('public');
        $user = $this->daftarDariIklan();
        $this->assertDatabaseHas('user_profiles', ['user_id' => $user->id, 'utm_source' => 'instagram', 'utm_medium' => 'story', 'utm_campaign' => 'brids_ownership_202612']);

        $this->browserBaru();
        $this->bayar($user);
        $this->assertDatabaseHas('payment_submissions', ['user_id' => $user->id, 'utm_campaign' => 'brids_ownership_202612']);
    }

    public function test_catatan_pendaftaran_lebih_dari_30_hari_tidak_dipakai(): void
    {
        Storage::fake('public');
        $user = $this->daftarDariIklan();
        DB::table('user_profiles')->where('user_id', $user->id)->update(['created_at' => now()->subDays(31)]);

        $this->browserBaru();
        $this->bayar($user);
        $this->assertDatabaseHas('payment_submissions', ['user_id' => $user->id, 'utm_campaign' => null]);
    }

    public function test_pendaftaran_tetap_jalan_sebelum_kolomnya_dipasang(): void
    {
        \Illuminate\Support\Facades\Schema::table('user_profiles', fn ($t) => $t->dropIndex('up_utm_campaign_idx'));
        \Illuminate\Support\Facades\Schema::table('user_profiles', fn ($t) => $t->dropColumn(['utm_source', 'utm_medium', 'utm_campaign']));
        Storage::fake('public');
        $user = $this->daftarDariIklan();
        $this->browserBaru();
        $this->bayar($user);
        $this->assertDatabaseHas('payment_submissions', ['user_id' => $user->id]);
    }

    private function daftarDariIklan(): User
    {
        $login = $this->get('/desk-brief/ownership-intelligence'.self::IKLAN)->assertRedirect()->headers->get('Location');
        $this->get($login)->assertOk();
        $this->post('/register', ['name' => 'Uji Buatan', 'email' => 'uji@example.com', 'password' => 'password', 'password_confirmation' => 'password'])->assertSessionHasNoErrors();
        $user = User::where('email', 'uji@example.com')->firstOrFail();
        $user->forceFill(['email_verified_at' => now()])->save();

        return $user->fresh();
    }

    private function browserBaru(): void
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();
    }

    private function bayar(User $user): void
    {
        $this->actingAs($user)->post('/langganan/kirim', [
            'paket' => SubscriptionPackage::where('is_active', true)->firstOrFail()->id,
            'bukti_transfer' => UploadedFile::fake()->image('bukti.jpg'),
        ])->assertSessionHasNoErrors();
    }

    public function test_akun_tanpa_akses_dibawa_ke_halaman_paket_bersama_utm(): void
    {
        $tujuan = $this->actingAs(User::factory()->create())->get('/desk-brief/ownership-intelligence'.self::IKLAN)->headers->get('Location');

        $this->assertSame('/langganan', parse_url($tujuan, PHP_URL_PATH));
        $this->assertStringContainsString('utm_campaign=brids_ownership_202612', $tujuan);
    }
}

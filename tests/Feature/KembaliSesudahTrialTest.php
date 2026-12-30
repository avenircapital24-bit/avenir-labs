<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\CustomVerifyEmailNotification;
use App\Services\Auth\PostAuthRedirect;
use Database\Seeders\RoleAndPermissionSeeder;
use Database\Seeders\SubscriptionPackageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Pengunjung yang mendaftar demi satu halaman premium sampai ke halaman itu begitu trialnya aktif. */
class KembaliSesudahTrialTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
        $this->seed(SubscriptionPackageSeeder::class);
        Notification::fake();
        Mail::fake();
    }

    private function daftar(string $alamat): array
    {
        $this->get($alamat)->assertRedirect();
        $this->post('/register', ['name' => 'Uji Buatan', 'email' => 'uji@example.com', 'password' => 'password', 'password_confirmation' => 'password'])->assertSessionHasNoErrors();
        $user = User::where('email', 'uji@example.com')->firstOrFail();
        $link = null;
        Notification::assertSentTo($user, CustomVerifyEmailNotification::class, function ($n) use ($user, &$link) {
            $link = $n->toMail($user)->viewData['url'];

            return true;
        });

        return [$user, $link];
    }

    public function test_browser_yang_sama(): void
    {
        [, $link] = $this->daftar('/desk-brief/ownership-intelligence?emiten=BUMI');

        $this->get($link)->assertRedirect(PostAuthRedirect::trialActivationUrl(verified: true));
        $this->app['auth']->forgetGuards(); // akun dibaca ulang dari database, seperti permintaan baru
        $this->post('/langganan/trial')->assertRedirect('/desk-brief/ownership-intelligence?emiten=BUMI')->assertSessionHas('ga4_event.name', 'trial_start');
        $this->get('/desk-brief/ownership-intelligence?emiten=BUMI')->assertOk();
    }

    public function test_link_aktivasi_dibuka_di_browser_lain(): void
    {
        [, $link] = $this->daftar('/desk-brief/ownership-intelligence');
        $this->flushSession();
        $this->app['auth']->forgetGuards();

        $this->get($link)->assertRedirect(PostAuthRedirect::trialActivationUrl(verified: true));
        $this->post('/langganan/trial')->assertRedirect('/desk-brief/ownership-intelligence');
    }

    public function test_tanpa_halaman_tujuan_perilakunya_tetap(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->from('/profile')->post('/langganan/trial')->assertRedirect('/profile');
    }

    public function test_tujuan_di_link_yang_diubah_ditolak(): void
    {
        [, $link] = $this->daftar('/desk-brief/ownership-intelligence');
        $this->get(str_replace('ownership-intelligence', 'terminal', $link))->assertForbidden();
    }

    public function test_hanya_halaman_premium_di_situs_ini(): void
    {
        $this->assertSame('/desk-brief/terminal?symbol=BBCA', PostAuthRedirect::halamanPremium('https://situs-lain.test/desk-brief/terminal?symbol=BBCA'));
        foreach (['https://situs-lain.test/', '//situs-lain.test', '/admin', '/desk-brief/ownership-intelligence/data', '', null, ['x']] as $alamat) {
            $this->assertNull(PostAuthRedirect::halamanPremium($alamat));
        }
    }

    public function test_bukti_transfer_yang_ditolak_diberi_alasan(): void
    {
        $user = User::factory()->create();
        $kirim = fn ($file) => $this->actingAs($user)->post('/langganan/kirim', ['paket' => 'plat_bulan', 'bukti_transfer' => $file]);

        $kirim(UploadedFile::fake()->image('besar.jpg')->size(4000))->assertSessionHasErrors(['bukti_transfer' => 'Ukuran bukti transfer melebihi 3 MB. Perkecil dulu atau pakai tangkapan layar.']);
        $kirim(UploadedFile::fake()->create('bukti.pdf', 10, 'application/pdf'))->assertSessionHasErrors(['bukti_transfer' => 'Bukti transfer tidak terbaca sebagai gambar JPG, PNG, atau WEBP. Coba pilih ulang filenya.']);
    }
}

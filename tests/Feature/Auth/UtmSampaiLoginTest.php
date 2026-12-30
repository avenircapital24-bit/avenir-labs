<?php

namespace Tests\Feature\Auth;

use App\Http\Middleware\CaptureUtmAttribution;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class UtmSampaiLoginTest extends TestCase
{
    use RefreshDatabase;

    private const HALAMAN = '/desk-brief/ownership-intelligence';

    private const UTM = [
        'utm_source' => 'instagram',
        'utm_medium' => 'story',
        'utm_campaign' => 'uji_ownership',
        'utm_content' => 'qa_only',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    public function test_utm_ikut_ke_halaman_login_dan_tercatat(): void
    {
        $this->get(self::HALAMAN.'?'.http_build_query(self::UTM))
            ->assertRedirect(route('login', self::UTM));

        $this->get(route('login', self::UTM))
            ->assertOk()
            ->assertCookie(CaptureUtmAttribution::COOKIE_NAME)
            ->assertSessionHas(CaptureUtmAttribution::SESSION_KEY.'.utm_source', 'instagram')
            ->assertSessionHas(CaptureUtmAttribution::SESSION_KEY.'.utm_campaign', 'uji_ownership');
    }

    public function test_utm_masih_ada_sesudah_mendaftar(): void
    {
        Notification::fake();
        $this->get(self::HALAMAN.'?'.http_build_query(self::UTM));
        $this->get(route('login', self::UTM));

        $this->post('/register', [
            'name' => 'Pengunjung Uji',
            'email' => 'uji@example.com',
            'password' => 'password-uji',
            'password_confirmation' => 'password-uji',
        ]);

        $this->assertAuthenticated();
        $this->assertSame('instagram', session(CaptureUtmAttribution::SESSION_KEY)['utm_source'] ?? null);
    }

    public function test_parameter_lain_dan_isi_yang_bukan_teks_tidak_diteruskan(): void
    {
        $this->get(self::HALAMAN.'?utm_source=instagram&utm_medium[]=x&utm_campaign=&pemegang=ABC')
            ->assertRedirect(route('login', ['utm_source' => 'instagram']));

        $this->get(self::HALAMAN)->assertRedirect(route('login'));
    }
}

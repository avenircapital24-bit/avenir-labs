<?php

namespace Tests\Feature;

use App\Models\Partner;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Halaman publik hanya mengirim nama dan foto penulis */
class PublicAuthorFieldsTest extends TestCase
{
    use RefreshDatabase;

    /** Isi karangan, supaya gampang dicari di jawaban server */
    private const PRIVATE_VALUES = [
        'penulis-uji@contoh.test', 'NILAI-G2FA-UJI', 'NILAI-KODE-UJI', 'NILAI-GOOGLE-UJI', 'NILAI-BANK-UJI', 'NILAI-REKENING-UJI', 'NILAI-PEMILIK-UJI', 'google2fa_secret', 'recovery_codes', 'google_id', 'bank_account', 'email_verified_at',
    ];

    private User $author;

    private int $newsId;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        foreach (['mitra', 'admin', 'user'] as $role) {
            Role::findOrCreate($role, 'web');
        }

        $this->author = User::factory()->create(['name' => 'Penulis Uji', 'email' => 'penulis-uji@contoh.test', 'google_id' => 'NILAI-GOOGLE-UJI', 'google2fa_secret' => 'NILAI-G2FA-UJI', 'recovery_codes' => ['NILAI-KODE-UJI'], 'profile_photo_path' => 'https://contoh.test/foto-penulis.png']);
        $this->author->assignRole('mitra');
        Partner::create(['user_id' => $this->author->id, 'certification' => 'CSA', 'specializations' => ['Energy'], 'bank_name' => 'NILAI-BANK-UJI', 'bank_account_number' => 'NILAI-REKENING-UJI', 'bank_account_name' => 'NILAI-PEMILIK-UJI', 'is_verified' => true]);

        $time = ['created_at' => now()->subDay(), 'updated_at' => now()->subDay()];
        DB::table('articles')->insert($time + ['user_id' => $this->author->id, 'title' => 'Artikel uji', 'slug' => 'artikel-uji', 'category' => 'Edukasi', 'badge' => 'Insight', 'content' => '<p>Isi</p>', 'status' => 'published', 'published_at' => now()->subDay()]);
        DB::table('research')->insert($time + ['author_id' => $this->author->id, 'title' => 'Riset uji', 'slug' => 'riset-uji', 'ticker' => 'BBRI', 'sector' => 'Financials', 'content' => '<p>Isi</p>', 'is_premium' => false, 'date' => now()->toDateString()]);
        foreach ([0, 1] as $paid) {
            $this->newsId = DB::table('news')->insertGetId($time + ['author_id' => $this->author->id, 'title' => "Berita uji $paid", 'slug' => "berita-uji-$paid", 'category' => 'Market', 'content' => '<p>Isi berita</p>', 'sentiment' => 'neutral', 'status' => 'published', 'is_paid' => $paid, 'published_at' => now()->subDay()]);
        }
    }

    private function assertNoPrivateValues(string $url): string
    {
        $body = '';
        foreach ([[], ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())]] as $headers) {
            $body = html_entity_decode($this->get($url, $headers)->assertOk()->getContent());
            foreach (self::PRIVATE_VALUES as $value) {
                $this->assertStringNotContainsString($value, $body, "$url memuat $value");
            }
        }

        return $body;
    }

    public function test_guest_pages_only_receive_name_and_photo_of_the_author(): void
    {
        foreach (['/katalog', '/katalog/riset-uji', '/artikel', '/artikel/artikel-uji', '/news', '/news/berita-uji-0', '/news/berita-uji-1'] as $url) {
            $body = $this->assertNoPrivateValues($url);
            $this->assertMatchesRegularExpression('~"author":\{"name":"Penulis Uji","profile_photo_url":"[^"]*foto-penulis\.png"\}~', $body, $url);
        }
    }

    public function test_other_public_pages_and_feeds_hold_no_private_values(): void
    {
        foreach (['/', '/mitra', '/mitra/profil/'.$this->author->id, '/feed', '/rss', '/sitemap-main.xml', '/sitemap-articles.xml', '/sitemap-news.xml', '/tentang', '/langganan'] as $url) {
            $body = html_entity_decode($this->get($url)->assertOk()->getContent());
            foreach (self::PRIVATE_VALUES as $value) {
                $this->assertStringNotContainsString($value, $body, "$url memuat $value");
            }
        }
    }

    public function test_signed_in_reader_does_not_receive_other_peoples_account_data(): void
    {
        $reader = User::factory()->create();
        $reader->assignRole('user');
        DB::table('research_bookmarks')->insert(['user_id' => $reader->id, 'research_id' => DB::table('research')->value('id'), 'created_at' => now(), 'updated_at' => now()]);
        foreach (['/katalog', '/artikel', '/news', '/bookmarks'] as $url) {
            $body = html_entity_decode($this->actingAs($reader)->get($url)->assertOk()->getContent());
            foreach (array_diff(self::PRIVATE_VALUES, ['email_verified_at']) as $value) {
                $this->assertStringNotContainsString($value, $body, "$url memuat $value");
            }
        }
    }

    public function test_sensitive_columns_are_hidden_by_default_but_still_readable_in_code(): void
    {
        $user = User::with('partner')->find($this->author->id);
        foreach (['NILAI-G2FA-UJI', 'NILAI-KODE-UJI', 'NILAI-GOOGLE-UJI', 'NILAI-BANK-UJI', 'NILAI-REKENING-UJI', 'NILAI-PEMILIK-UJI'] as $value) {
            $this->assertStringNotContainsString($value, $user->toJson());
        }
        $this->assertSame('NILAI-G2FA-UJI', $user->google2fa_secret);
        $this->assertSame(['NILAI-KODE-UJI'], $user->recovery_codes);
        $this->assertSame('NILAI-REKENING-UJI', $user->partner->bank_account_number);
    }

    public function test_partner_still_sees_own_bank_account_and_admin_still_sees_it_for_payouts(): void
    {
        $this->actingAs($this->author)->get(route('mitra.profile', ['lama' => 1]))->assertOk()->assertInertia(fn ($page) => $page
            ->where('partner.bank_account_number', 'NILAI-REKENING-UJI')->where('partner.bank_name', 'NILAI-BANK-UJI')->where('user.email', 'penulis-uji@contoh.test'));
        $this->getJson(route('mitra.cms.data'))->assertOk()->assertJsonPath('profil.rekening', 'NILAI-REKENING-UJI')->assertJsonPath('profil.bank', 'NILAI-BANK-UJI');
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin)->get(route('admin.mitra.index', ['lama' => 1]))->assertOk()->assertInertia(fn ($page) => $page->where('mitra.data.0.bank_account_number', 'NILAI-REKENING-UJI'));
    }

    public function test_two_factor_challenge_and_setup_page_still_work(): void
    {
        $google2fa = new \PragmaRX\Google2FA\Google2FA;
        $secret = $google2fa->generateSecretKey();
        $this->author->forceFill(['google2fa_secret' => $secret])->save();

        $this->withSession(['2fa:user:id' => $this->author->id])->get(route('2fa.setup'))->assertOk()
            ->assertInertia(fn ($page) => $page->where('secret', $secret)->where('recoveryCodes', ['NILAI-KODE-UJI']));

        $this->withSession(['2fa:login:id' => $this->author->id])->post(route('2fa.confirm-challenge'), ['code' => $google2fa->getCurrentOtp($secret)])->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($this->author);
    }
}

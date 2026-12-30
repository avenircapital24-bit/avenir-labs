<?php

namespace Tests\Feature;

use App\Models\Research;
use App\Models\User;
use App\Services\ResearchPdf;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PrivateResearchAndTerminalTest extends TestCase
{
    private string $originalStorage;
    private string $temporary;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate', ['--path' => array_map(
            static fn (string $name) => 'database/migrations/'.$name.'.php',
            [
                '0001_01_01_000000_create_users_table',
                '2026_05_26_071241_create_research_table',
                '2026_05_30_134010_create_partners_table',
                '2026_05_30_134010_create_tickers_table',
                '2026_05_30_134010_create_user_profiles_table',
                '2026_05_30_140724_create_research_likes_table',
                '2026_05_30_151259_create_payment_submissions_table',
                '2026_05_30_151259_create_unlocked_research_table',
                '2026_06_03_012334_create_permission_tables',
                '2026_06_03_012335_create_settings_table',
                '2026_06_04_135007_add_slug_to_research_table',
                '2026_06_09_000000_add_author_id_to_research_table',
                '2026_06_16_134944_create_research_comments_table',
                '2026_06_22_201649_add_subscription_ends_at_to_user_profiles_table',
                '2026_06_23_112645_create_app_comments_table',
                '2026_06_23_112645_create_app_likes_table',
                '2026_06_23_112645_create_app_shares_table',
                '2026_07_28_195000_add_format_type_to_research_table',
                '2026_07_28_211000_add_author_role_to_research_and_position_to_user_profiles',
                '2026_09_14_000000_add_subscription_package_id_to_user_profiles_table',
                '2026_08_27_110000_add_status_and_rejection_reason_to_research_table',
            ],
        )])->assertSuccessful();
        Http::fake();
        $this->originalStorage = $this->app->storagePath();
        $this->temporary = sys_get_temp_dir().'/avenir-protected-'.bin2hex(random_bytes(8));
        $this->app->useStoragePath($this->temporary);
        File::ensureDirectoryExists($this->temporary.'/app/public/reports');
        File::ensureDirectoryExists($this->temporary.'/app/terminal/terminal-data');
        Role::findOrCreate('admin', 'web');
        Role::findOrCreate('user', 'web');
    }

    protected function tearDown(): void
    {
        $this->app->useStoragePath($this->originalStorage);
        File::deleteDirectory($this->temporary);
        parent::tearDown();
    }

    public function test_guest_catalogue_has_no_pdf_reference_and_download_requires_access(): void
    {
        $research = Research::create(['title' => 'Riset uji', 'ticker' => 'TEST', 'slug' => 'riset-uji', 'is_premium' => true, 'pdf_path' => '/storage/reports/test-private.pdf']);
        $this->get('/katalog')->assertOk()->assertDontSee('test-private.pdf')->assertInertia(fn ($page) => $page
            ->where('researches.0.has_pdf', true)->missing('researches.0.pdf_path'));
        $this->get(route('katalog.download', $research->id))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->get(route('katalog.download', $research->id))->assertForbidden();
    }

    public function test_admin_can_download_a_private_pdf_without_exposing_its_location(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $research = Research::create(['title' => 'Riset uji', 'slug' => 'riset-uji', 'is_premium' => true, 'pdf_path' => 'reports/private.pdf']);
        File::ensureDirectoryExists($this->temporary.'/app/private/reports');
        $pdf = new \App\Services\AlphaFpdi;
        $pdf->AddPage();
        file_put_contents($this->temporary.'/app/private/reports/private.pdf', $pdf->Output('S'));
        $response = $this->actingAs($admin)->get(route('katalog.download', $research->id))->assertOk();
        $response->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertStringStartsWith('%PDF-', $response->getContent());
    }

    public function test_pdf_migration_is_opt_in_idempotent_and_keeps_free_files(): void
    {
        foreach (['premium' => true, 'free' => false] as $name => $paid) {
            Research::create(['title' => $name, 'slug' => $name, 'is_premium' => $paid, 'pdf_path' => '/storage/reports/'.$name.'.pdf']);
            file_put_contents($this->temporary.'/app/public/reports/'.$name.'.pdf', 'fixture');
        }
        $this->artisan('research:privatize-pdfs')->assertSuccessful();
        $this->assertFileExists($this->temporary.'/app/public/reports/premium.pdf');
        $this->artisan('research:privatize-pdfs', ['--apply' => true])->assertSuccessful();
        $this->assertFileDoesNotExist($this->temporary.'/app/public/reports/premium.pdf');
        $this->assertFileExists($this->temporary.'/app/public/reports/free.pdf');
        $this->assertSame($this->temporary.'/app/private/reports/premium.pdf', ResearchPdf::resolve('/storage/reports/premium.pdf'));
        $this->artisan('research:privatize-pdfs', ['--apply' => true])->assertSuccessful();
        $this->assertNull(ResearchPdf::resolve('/storage/reports/../other.pdf'));
    }

    public function test_shared_reference_stops_migration_before_any_move(): void
    {
        foreach ([true, false] as $paid) {
            Research::create(['title' => 'Test', 'is_premium' => $paid, 'pdf_path' => '/storage/reports/shared.pdf']);
        }
        file_put_contents($this->temporary.'/app/public/reports/shared.pdf', 'fixture');
        $this->artisan('research:privatize-pdfs', ['--apply' => true])->assertFailed();
        $this->assertFileExists($this->temporary.'/app/public/reports/shared.pdf');
    }

    public function test_terminal_assets_require_feature_access_and_paid_data_is_not_cacheable(): void
    {
        file_put_contents($this->temporary.'/app/terminal/avenir-terminal-data.js', 'window.test = true;');
        file_put_contents($this->temporary.'/app/terminal/terminal-data/TEST.json', '{}');
        file_put_contents($this->temporary.'/app/terminal/sinyal.json', '{}');
        $paths = ['/api/terminal/assets/data.js', '/api/terminal/assets/engine.js', '/api/terminal/assets/sinyal.json', '/api/terminal/assets/ticker/TEST.json'];
        foreach ([...$paths, '/api/terminal/flow-sme/TEST'] as $path) {
            $this->getJson($path)->assertUnauthorized();
        }
        $reader = User::factory()->create();
        $reader->assignRole('user');
        foreach ($paths as $path) {
            $this->actingAs($reader)->getJson($path)->assertForbidden();
        }
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        foreach ($paths as $path) {
            $response = $this->actingAs($admin)->get($path)->assertOk();
            if ($path === '/api/terminal/assets/engine.js') {
                continue; // kode program, diuji di bawah
            }
            $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
            $this->assertNull($response->headers->get('ETag'));
        }
        $this->get('/api/terminal/assets/ticker/ABSENT.json')->assertNotFound();
        $this->assertFileDoesNotExist(public_path('js/avenir-terminal-engine.js'));
    }

    public function test_terminal_engine_is_revalidated_with_access_check_and_both_scripts_are_compressed(): void
    {
        $data = 'window.test = "'.str_repeat('angka ', 2000).'";';
        $asal = $this->temporary.'/app/terminal/avenir-terminal-data.js';
        file_put_contents($asal, $data);
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $reader = User::factory()->create();
        $reader->assignRole('user');
        $gzip = ['Accept-Encoding' => 'gzip, br'];
        $isi = fn ($r) => file_get_contents($r->baseResponse->getFile()->getPathname());

        $mesin = $this->actingAs($admin)->get('/api/terminal/assets/engine.js', $gzip)->assertOk()->assertHeader('Content-Encoding', 'gzip');
        $this->assertStringContainsString('private', $mesin->headers->get('Cache-Control'));
        $this->assertStringContainsString('no-cache', $mesin->headers->get('Cache-Control'));
        $this->assertStringNotContainsString('no-store', $mesin->headers->get('Cache-Control'));
        $this->assertSame(file_get_contents(resource_path('js/terminal/avenir-terminal-engine.js')), gzdecode($isi($mesin)));

        $tanda = $gzip + ['If-None-Match' => $mesin->headers->get('ETag')];
        $this->actingAs($admin)->get('/api/terminal/assets/engine.js', $tanda)->assertStatus(304);
        $this->actingAs($admin)->get('/api/terminal/assets/engine.js', ['If-None-Match' => 'W/"lama"'] + $gzip)->assertOk();
        $this->actingAs($reader)->getJson('/api/terminal/assets/engine.js', $tanda)->assertForbidden(); // salinan lama tidak membuka akses

        $padat = $this->actingAs($admin)->get('/api/terminal/assets/data.js', $gzip)->assertOk()->assertHeader('Content-Encoding', 'gzip');
        $this->assertStringContainsString('no-store', $padat->headers->get('Cache-Control'));
        $this->assertSame($data, gzdecode($isi($padat)));
        $polos = $this->actingAs($admin)->get('/api/terminal/assets/data.js', ['Accept-Encoding' => 'identity'])->assertOk()->assertHeaderMissing('Content-Encoding');
        $this->assertSame($data, $isi($polos));

        file_put_contents($asal, 'window.test = 2;');
        touch($asal, time() + 60);
        $this->assertSame('window.test = 2;', gzdecode($isi($this->actingAs($admin)->get('/api/terminal/assets/data.js', $gzip)->assertOk())));
    }
}

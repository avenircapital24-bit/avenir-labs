<?php

namespace Tests\Feature;

use App\Models\Research;
use App\Models\User;
use App\Services\ResearchPdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PrivateResearchAndTerminalTest extends TestCase
{
    use RefreshDatabase;

    private string $originalStorage;
    private string $temporary;

    protected function setUp(): void
    {
        parent::setUp();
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

    public function test_terminal_assets_require_feature_access_and_are_not_cacheable(): void
    {
        file_put_contents($this->temporary.'/app/terminal/avenir-terminal-data.js', 'window.test = true;');
        file_put_contents($this->temporary.'/app/terminal/terminal-data/TEST.json', '{}');
        $paths = ['/api/terminal/assets/data.js', '/api/terminal/assets/engine.js', '/api/terminal/assets/ticker/TEST.json'];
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
            $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        }
        $this->get('/api/terminal/assets/ticker/ABSENT.json')->assertNotFound();
        $this->assertFileDoesNotExist(public_path('js/avenir-terminal-engine.js'));
    }
}
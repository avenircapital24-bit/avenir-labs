<?php

namespace Tests\Feature;

use App\Models\IdxFinancialReport;
use App\Models\User;
use App\Services\Idx\IdxFinancialReportService;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminIdxFinancialReportTest extends TestCase
{
    protected User $adminUser;
    protected User $regularUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('migrate', ['--path' => 'database/migrations/0001_01_01_000000_create_users_table.php']);
        $this->artisan('migrate', ['--path' => 'database/migrations/2026_05_30_134010_create_partners_table.php']);
        $this->artisan('migrate', ['--path' => 'database/migrations/2026_05_30_134010_create_user_profiles_table.php']);
        $this->artisan('migrate', ['--path' => 'database/migrations/2026_05_30_151259_create_payment_submissions_table.php']);
        $this->artisan('migrate', ['--path' => 'database/migrations/2026_06_03_012334_create_permission_tables.php']);
        $this->artisan('migrate', ['--path' => 'database/migrations/2026_06_03_012335_create_settings_table.php']);
        $this->artisan('migrate', ['--path' => 'database/migrations/2026_09_21_012210_create_idx_financial_reports_table.php']);

        Role::findOrCreate('admin', 'web');
        Role::findOrCreate('user', 'web');

        $this->adminUser = User::factory()->create([
            'email' => 'admin.idx@test.id',
            'name' => 'Admin IDX Test',
        ]);
        $this->adminUser->assignRole('admin');

        $this->regularUser = User::factory()->create([
            'email' => 'regular@test.id',
            'name' => 'Regular User',
        ]);
        $this->regularUser->assignRole('user');
    }

    public function test_guest_and_regular_user_cannot_access_idx_reports_page(): void
    {
        $guestResponse = $this->get(route('admin.idx-financial-reports.index'));
        $guestResponse->assertRedirect(route('login'));

        $userResponse = $this->actingAs($this->regularUser)->get(route('admin.idx-financial-reports.index'));
        $userResponse->assertStatus(403);
    }

    public function test_admin_can_view_idx_reports_index_page(): void
    {
        IdxFinancialReport::create([
            'ticker' => 'BBRI',
            'emiten_name' => 'Bank Rakyat Indonesia Tbk',
            'year' => '2026',
            'period' => 'TW1',
            'xlsx_file_name' => 'BBRI.xlsx',
            'xlsx_file_url' => 'https://idx.co.id/BBRI.xlsx',
            'is_read' => false,
        ]);

        $response = $this->actingAs($this->adminUser)->get(route('admin.idx-financial-reports.index', ['lama' => 1]));

        $response->assertStatus(200);
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Admin/IdxFinancialReports/Index')
            ->has('reports.data', 1)
            ->where('reports.data.0.ticker', 'BBRI')
            ->has('stats')
        );
    }

    public function test_admin_can_trigger_manual_fetch(): void
    {
        Http::fake([
            IdxFinancialReportService::IDX_API_URL . '*' => Http::response([
                'Results' => [
                    [
                        'KodeEmiten' => 'ICBP',
                        'NamaEmiten' => 'Indofood CBP Sukses Makmur Tbk',
                        'Tahun' => '2026',
                        'Periode' => 'TW1',
                        'Attachments' => [
                            [
                                'File_Name' => 'ICBP.xlsx',
                                'File_Path' => '/ICBP.xlsx',
                            ]
                        ]
                    ]
                ]
            ], 200),
        ]);

        $response = $this->actingAs($this->adminUser)
            ->post(route('admin.idx-financial-reports.fetch'), ['force' => true]);

        $response->assertRedirect();
        $this->assertEquals(1, IdxFinancialReport::where('ticker', 'ICBP')->count());
    }

    public function test_admin_can_mark_report_as_read_and_mark_all_read(): void
    {
        $report1 = IdxFinancialReport::create([
            'ticker' => 'GOTO',
            'emiten_name' => 'GoTo Gojek Tokopedia Tbk',
            'year' => '2026',
            'period' => 'TW1',
            'is_read' => false,
        ]);

        $report2 = IdxFinancialReport::create([
            'ticker' => 'BUKA',
            'emiten_name' => 'Bukalapak.com Tbk',
            'year' => '2026',
            'period' => 'TW1',
            'is_read' => false,
        ]);

        // Mark 1 as read
        $patchResponse = $this->actingAs($this->adminUser)
            ->patch(route('admin.idx-financial-reports.mark-read', $report1->id));

        $patchResponse->assertRedirect();
        $this->assertTrue($report1->fresh()->is_read);
        $this->assertFalse($report2->fresh()->is_read);

        // Mark all as read
        $markAllResponse = $this->actingAs($this->adminUser)
            ->post(route('admin.idx-financial-reports.mark-all-read'));

        $markAllResponse->assertRedirect();
        $this->assertTrue($report2->fresh()->is_read);
    }

    public function test_admin_can_mark_selected_reports_as_read(): void
    {
        $report1 = IdxFinancialReport::create([
            'ticker' => 'CPIN',
            'emiten_name' => 'Charoen Pokphand Indonesia Tbk',
            'year' => '2026',
            'period' => 'TW1',
            'is_read' => false,
        ]);

        $report2 = IdxFinancialReport::create([
            'ticker' => 'JPFA',
            'emiten_name' => 'Japfa Comfeed Indonesia Tbk',
            'year' => '2026',
            'period' => 'TW1',
            'is_read' => false,
        ]);

        $report3 = IdxFinancialReport::create([
            'ticker' => 'MAIN',
            'emiten_name' => 'Malindo Feedmill Tbk',
            'year' => '2026',
            'period' => 'TW1',
            'is_read' => false,
        ]);

        $response = $this->actingAs($this->adminUser)
            ->post(route('admin.idx-financial-reports.mark-selected-read'), [
                'ids' => [$report1->id, $report3->id],
            ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');
        $this->assertTrue($report1->fresh()->is_read);
        $this->assertFalse($report2->fresh()->is_read);
        $this->assertTrue($report3->fresh()->is_read);
    }

    public function test_admin_mark_selected_validation_fails_on_empty_ids(): void
    {
        $response = $this->actingAs($this->adminUser)
            ->post(route('admin.idx-financial-reports.mark-selected-read'), [
                'ids' => [],
            ]);

        $response->assertSessionHasErrors('ids');
    }

    public function test_admin_fetch_with_no_new_reports_flashes_info(): void
    {
        Http::fake([
            IdxFinancialReportService::IDX_API_URL . '*' => Http::response([
                'Results' => []
            ], 200),
        ]);

        $response = $this->actingAs($this->adminUser)
            ->post(route('admin.idx-financial-reports.fetch'), ['force' => true]);

        $response->assertRedirect();
        $response->assertSessionHas('info');
    }
}

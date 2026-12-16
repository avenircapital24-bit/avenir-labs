<?php

namespace Tests\Feature;

use App\Models\MacroCalendar;
use App\Models\MacroSeries;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class MacroDataPipelineTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Artisan::call('migrate:fresh', ['--path' => 'database/migrations/0001_01_01_000000_create_users_table.php']);
        foreach (glob(database_path('migrations/*permission*.php')) as $permMigration) {
            Artisan::call('migrate', ['--path' => 'database/migrations/' . basename($permMigration)]);
        }
        Artisan::call('migrate', ['--path' => 'database/migrations/2026_05_30_134010_create_partners_table.php']);
        Artisan::call('migrate', ['--path' => 'database/migrations/2026_05_30_134010_create_user_profiles_table.php']);
        Artisan::call('migrate', ['--path' => 'database/migrations/2026_05_30_151259_create_payment_submissions_table.php']);
        Artisan::call('migrate', ['--path' => 'database/migrations/2026_12_16_100000_create_macro_tables.php']);
    }

    public function test_admin_can_upsert_manual_macro_series_with_required_period_and_source(): void
    {
        Role::findOrCreate('admin', 'web');
        $admin = User::factory()->create(['email_verified_at' => now()]);
        $admin->assignRole('admin');

        // Missing period_label & source must fail validation
        $badRes = $this->actingAs($admin)->post('/admin/macro/series', [
            'series_key' => 'bi_rate',
            'label' => 'BI Rate',
            'region' => 'domestik',
            'frequency' => 'monthly',
            'unit' => '%',
            'as_of_date' => '2026-12-16',
            'value' => 6.00,
        ]);
        $badRes->assertSessionHasErrors(['period_label', 'source']);

        // Valid manual entry
        $okRes = $this->actingAs($admin)->post('/admin/macro/series', [
            'series_key' => 'bi_rate',
            'label' => 'BI Rate',
            'region' => 'domestik',
            'frequency' => 'monthly',
            'unit' => '%',
            'period_label' => 'Des 2026',
            'as_of_date' => '2026-12-16',
            'value' => 6.00,
            'previous_value' => 6.00,
            'source' => 'Bank Indonesia',
        ]);
        $okRes->assertRedirect();

        $this->assertDatabaseHas('macro_series', [
            'series_key' => 'bi_rate',
            'period_label' => 'Des 2026',
            'source' => 'Bank Indonesia',
            'status' => 'manual',
        ]);
    }

    public function test_admin_can_manage_catalyst_calendar_and_live_data_marks_unavailable_honestly(): void
    {
        Role::findOrCreate('admin', 'web');
        $admin = User::factory()->create(['email_verified_at' => now()]);
        $admin->assignRole('admin');

        $calRes = $this->actingAs($admin)->post('/admin/macro/calendar', [
            'region' => 'domestik',
            'event_date' => '2026-12-18',
            'time_wib' => '14:30',
            'event_name' => 'RDG BI Rate',
            'period_label' => 'Des 2026',
            'impact' => 'high',
            'forecast' => '6.00%',
            'previous' => '6.00%',
            'source' => 'Bank Indonesia',
        ]);
        $calRes->assertRedirect();
        $this->assertSame(1, MacroCalendar::count());

        MacroSeries::create([
            'series_key' => 'cds_5y',
            'label' => 'CDS Indonesia 5 Tahun',
            'region' => 'domestik',
            'frequency' => 'daily',
            'unit' => 'bp',
            'value' => null,
            'source' => 'Belum tersedia',
            'status' => 'unavailable',
            'is_optional' => true,
        ]);

        $liveRes = $this->actingAs($admin)->getJson('/dashboard-makro/live-data');
        $liveRes->assertOk();
        $liveRes->assertJsonPath('series.cds_5y.status', 'unavailable');
        $liveRes->assertJsonPath('series.cds_5y.value', null);
        $liveRes->assertJsonPath('series.cds_5y.display_value', 'Data belum tersedia');
        $liveRes->assertJsonPath('calendar.0.event_name', 'RDG BI Rate');
    }
}
